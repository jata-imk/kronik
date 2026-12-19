<script setup>
import { usePage } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { useToast } from "primevue/usetoast";
import { computed, nextTick, reactive, ref, watch } from "vue";

import FormularioDatosFiscales from "@/Components/FormularioDatosFiscales.vue";
import FormularioDireccion from "@/Components/FormularioDireccion.vue";
import PaisSelect from "@/Components/PaisSelect.vue";
import IntlTelInput from "@components/IntlTelInput.vue";
import MapLibreMap from "@components/MapLibre/MapLibreMap.vue";

import { useDireccionMapConnector } from "@/Composables/MapLibre/useDireccionMapConnector";
import { useTelefonoInternacional } from "@/Composables/useTelefonoInternacional";
import { formatDateOnly, parseDateOnly } from "@/Utils/date";

const toast = useToast();
const page = usePage();
const readOnly = computed(() => Boolean(page.props.readOnly));
const cliente = ref(page.props.cliente);

const formDatosFiscales = reactive({
    tipo_persona: cliente.value?.datos_fiscales?.tipo_persona ?? page.props.titularSolicitud?.tipo_persona ?? "",
    regimen_fiscal_id: cliente.value?.datos_fiscales?.regimen_fiscal_id ?? null,
    curp: cliente.value?.datos_fiscales?.curp ?? "",
    rfc: cliente.value?.datos_fiscales?.rfc ?? "",
    razon_social: cliente.value?.datos_fiscales?.razon_social ?? "",
});

const moral = computed(() => formDatosFiscales.tipo_persona === "moral");
const guardadas = cliente.value?.direcciones ?? [];
const fiscal = guardadas.find((d) => d.tipo === "fiscal");
const operativa = guardadas.find((d) => d.tipo === "personal");
const indice = ref(0);
const version = ref(0);
const incluirOperativa = ref(Boolean(moral.value && operativa));

function direccion(clienteDireccion = {}) {
    return reactive({
        tipo: clienteDireccion.tipo ?? "",
        linea_uno: clienteDireccion.linea_uno ?? "",
        linea_dos: clienteDireccion.linea_dos ?? "",
        linea_tres: clienteDireccion.linea_tres ?? "",
        codigo_postal: clienteDireccion.codigo_postal?.codigo ?? "",
        codigo_postal_id: clienteDireccion.codigo_postal_id ?? null,
        pais_id: clienteDireccion.pais_id ?? null,
        division_admin_uno_id: clienteDireccion.division_admin_uno_id ?? null,
        division_admin_dos_id: clienteDireccion.division_admin_dos_id ?? null,
        division_admin_tres_id: clienteDireccion.division_admin_tres_id ?? null,
        datos_adicionales: clienteDireccion.datos_adicionales ?? null,
        coordenadas: {
            lat: clienteDireccion.coordenadas?.lat ?? 0,
            lng: clienteDireccion.coordenadas?.lng ?? 0,
        },
    });
}
const origenes = [moral.value ? fiscal : guardadas[0], operativa];
const domicilios = origenes.map((d) => direccion(d));
const formDireccion = computed(() => domicilios[indice.value]);
const opciones = origenes.map((d) => {
    const localidad = d?.codigo_postal?.division_administrativa;
    return {
        uno: localidad?.padre?.padre ? [localidad.padre.padre] : [],
        dos: localidad?.padre ? [localidad.padre] : [],
        tres: localidad ? [{ ...localidad, codigoPostalId: d.codigo_postal.id }] : [],
    };
});
function copiarDireccion() {
    if (readOnly.value) return;
    const otro = 1 - indice.value;
    Object.assign(domicilios[otro], JSON.parse(JSON.stringify(formDireccion.value)));
    opciones[otro] = JSON.parse(JSON.stringify(opciones[indice.value]));
    incluirOperativa.value = true;
    indice.value = otro;
    version.value++;
}

const form = useForm({
    nombre_comercial: cliente.value?.nombre_comercial ?? "",
    primer_nombre: cliente.value?.primer_nombre ?? "",
    segundo_nombre: cliente.value?.segundo_nombre ?? "",
    apellido_paterno: cliente.value?.apellido_paterno ?? "",
    apellido_materno: cliente.value?.apellido_materno ?? "",
    fecha_nacimiento: parseDateOnly(cliente.value?.fecha_nacimiento),
    pais_nacimiento_id: cliente.value?.pais_nacimiento_id ?? null,
    email: cliente.value?.email ?? "",
    sexo: cliente.value?.sexo ?? "",
    telefono_codigo_pais: cliente.value?.telefono_codigo_pais ?? "",
    telefono: cliente.value?.telefono ?? "",
    datos_fiscales: { ...formDatosFiscales },
    direcciones: [{ ...formDireccion.value }],
});

const paises = ref(page.props.paises);

const { telefonoInternacional, onChangeNumber: onClienteTelefonoChange } =
    useTelefonoInternacional(form);

const sexos = page.props.sexos;
const fechaHoy = new Date();
const fechaMinimaAdultos = ref(new Date());
fechaMinimaAdultos.value.setFullYear(fechaHoy.getFullYear() - 18);

watch(moral, () => {
    if (readOnly.value) return;
    indice.value = 0;
    form.clearErrors();
    if (moral.value) {
        for (const campo of ["primer_nombre", "segundo_nombre", "apellido_paterno", "apellido_materno", "sexo"]) form[campo] = "";
        form.fecha_nacimiento = form.pais_nacimiento_id = null;
        formDatosFiscales.curp = "";
    } else {
        formDatosFiscales.razon_social = form.nombre_comercial = "";
    }
});
watch(domicilios, () => {
    form.direcciones = domicilios.slice(0, moral.value && incluirOperativa.value ? 2 : 1).map((d) => ({ ...d }));
}, { deep: true });

watch(
    () => formDatosFiscales,
    (newVal) => {
        form.datos_fiscales = { ...newVal };
    },
    { deep: true },
);

const formDireccionErrors = reactive({});
watch(
    () => [form.errors, indice.value],
    () => {
        // Limpiar todo
        for (const k of Object.keys(formDireccionErrors)) {
            delete formDireccionErrors[k];
        }

        // Agregar nuevos
        const newErrors = Object.fromEntries(
            Object.entries(form.errors)
                .filter(([key]) => key.startsWith("direcciones." + indice.value))
                .map(([key, value]) => [
                    key.replace("direcciones." + indice.value + ".", ""),
                    value,
                ]),
        );

        Object.assign(formDireccionErrors, newErrors);
    },
);

const formDatosFiscalesErrors = reactive({});
watch(
    () => form.errors,
    () => {
        // Limpiar todo
        for (const k of Object.keys(formDatosFiscalesErrors)) {
            delete formDatosFiscalesErrors[k];
        }

        // Agregar nuevos
        const newErrors = Object.fromEntries(
            Object.entries(form.errors)
                .filter(([key]) => key.startsWith("datos_fiscales."))
                .map(([key, value]) => [
                    key.replace("datos_fiscales.", ""),
                    value,
                ]),
        );

        Object.assign(formDatosFiscalesErrors, newErrors);
    },
);

const initialLoadFormDatosFiscales = ref({
    tiposPersona: page.props.tiposPersona,
    regimenesFiscales: page.props.regimenesFiscales,
    rfcsGenericosPermitidos: page.props.rfcsGenericosPermitidos,
});

const onSubmit = () => {
    if (readOnly.value) return;
    const updating = page.props.action === "clientes.update";
    form.transform((data) => {
        if (!moral.value) return { ...data, direcciones: [{ ...domicilios[0] }], fecha_nacimiento: formatDateOnly(data.fecha_nacimiento) };
        const { curp, ...fiscales } = formDatosFiscales;
        return {
            nombre_comercial: data.nombre_comercial,
            telefono: data.telefono,
            telefono_codigo_pais: data.telefono_codigo_pais,
            email: data.email,
            datos_fiscales: fiscales,
            direcciones: [
                { ...domicilios[0], tipo: "fiscal" },
                ...(incluirOperativa.value ? [{ ...domicilios[1], tipo: "operativo" }] : []),
            ],
        };
    });
    form[updating ? "patch" : "post"](
        route(
            page.props.action ?? "clientes.store",
            page.props.origenSolicitud ?? (page.props.action === "clientes.store" ? null : cliente.value?.id),
        ),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (updating) {
                    form.defaults(form.data());
                }
                toast.add({
                    severity: "success",
                    summary: updating
                        ? "Cliente actualizado exitosamente"
                        : "Cliente creado exitosamente",
                    life: 3000,
                });
            },
            onError: async (errors) => {
                if (moral.value) indice.value = Object.keys(errors).some((k) => k.startsWith("direcciones.1.")) ? 1 : 0;
                await nextTick();

                const firstInvalidField = document.querySelector(
                    '[aria-invalid="true"]',
                );

                firstInvalidField?.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
                firstInvalidField?.focus();

                toast.add({
                    severity: "error",
                    summary: "No se pudo guardar el cliente",
                    detail: errors.solicitud ?? errors.cliente_id ?? errors.cliente ?? `${Object.keys(errors).length} campo(s) requieren atención.`,
                    life: 5000,
                });
            },
        },
    );
};
</script>

<template>
    <div class="card !p-0 max-w-4xl mx-auto">
        <form
            @submit.prevent="onSubmit"
            class="grid gap-4"
        >
            <Message v-if="page.props.titularSolicitud" severity="info">Completa el expediente de {{ page.props.titularSolicitud.nombre }} para la solicitud seleccionada.</Message>
            <Message v-if="form.errors.solicitud || form.errors.cliente_id" severity="error">{{ form.errors.solicitud || form.errors.cliente_id }}</Message>
            <Fieldset legend="Datos Fiscales" :toggleable="true" :collapsed="false">
                <FormularioDatosFiscales
                    :form="formDatosFiscales"
                    :formErrors="formDatosFiscalesErrors"
                    :bloquearTipo="Boolean(cliente || page.props.origenSolicitud)"
                    :initialLoad="initialLoadFormDatosFiscales"
                    :readOnly="readOnly"
                />
            </Fieldset>

            <Fieldset :legend="moral ? 'Datos de la empresa' : 'Datos Personales'">
                <div v-if="moral" class="mb-4">
                    <label for="nombre_comercial">Nombre comercial (opcional)</label>
                    <InputText id="nombre_comercial" v-model="form.nombre_comercial" :disabled="readOnly" fluid />
                    <Message v-if="form.errors.nombre_comercial" severity="error">{{ form.errors.nombre_comercial }}</Message>
                </div>
                <template v-else>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium mb-1" for="primer_nombre">Primer Nombre</label>
                        <InputText
                            id="primer_nombre" name="primer_nombre"
                            v-model="form.primer_nombre" :disabled="readOnly"
                            fluid :invalid="!!form.errors.primer_nombre " />
                        <Message v-if="form.errors.primer_nombre" severity="error" size="small">
                            {{ form.errors.primer_nombre }}
                        </Message
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1" for="primer_nombre">Segundo Nombre</label>
                        <InputText
                            id="segundo_nombre" name="segundo_nombre"
                            v-model="form.segundo_nombre" :disabled="readOnly"
                            fluid :invalid="!!form.errors.segundo_nombre " />
                        <Message v-if="form.errors.segundo_nombre" severity="error" size="small">
                            {{ form.errors.segundo_nombre }}
                        </Message
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="apellido_paterno">Primer Apellido</label>
                        <InputText
                            id="apellido_paterno" name="apellido_paterno"
                            v-model="form.apellido_paterno" :disabled="readOnly"
                            fluid :invalid="!!form.errors.apellido_paterno " />
                        <Message v-if="form.errors.apellido_paterno" severity="error" size="small">
                            {{ form.errors.apellido_paterno }}
                        </Message
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="apellido_materno">Segundo Apellido</label>
                        <InputText
                            id="apellido_materno" name="apellido_materno"
                            v-model="form.apellido_materno" :disabled="readOnly"
                            fluid :invalid="!!form.errors.apellido_materno " />
                        <Message v-if="form.errors.apellido_materno" severity="error" size="small">
                            {{ form.errors.apellido_materno }}
                        </Message
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="fecha_nacimiento">Fecha de nacimiento</label>
                        <DatePicker
                            id="fecha_nacimiento" name="fecha_nacimiento"
                            v-model="form.fecha_nacimiento" :disabled="readOnly"
                            fluid
                            :maxDate="fechaMinimaAdultos" :invalid="!!form.errors.fecha_nacimiento"
                            dateFormat="dd-mm-yy"
                            showIcon iconDisplay="input" />
                        <Message v-if="form.errors.fecha_nacimiento" severity="error" size="small">
                            {{ form.errors.fecha_nacimiento }}
                        </Message
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="pais_nacimiento_id">País de nacimiento</label>
                        <PaisSelect
                            id="pais_nacimiento_id" name="pais_nacimiento_id"
                            v-model="form.pais_nacimiento_id" :disabled="readOnly"
                            :options="paises"
                            option-value="id"
                            fluid :invalid="!!form.errors.pais_nacimiento_id" >
                        </PaisSelect>
                        <Message v-if="form.errors.pais_nacimiento_id" severity="error" size="small">
                            {{ form.errors.pais_nacimiento_id }}
                        </Message
                        >

                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="sexo">Sexo</label>
                        <Select
                            id="sexo" name="sexo"
                            v-model="form.sexo" :disabled="readOnly"
                            :options="sexos"
                            optionLabel="label"
                            optionValue="value"
                            fluid :invalid="!!form.errors.sexo" />
                        <Message v-if="form.errors.sexo" severity="error" size="small">
                            {{ form.errors.sexo }}
                        </Message
                        >
                    </div>
                </div>

                </template>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium mb-1">Email</label>
                        <InputText
                            id="email" name="email"
                            v-model="form.email" :disabled="readOnly"
                            fluid :invalid="!!form.errors.email" />
                        <Message v-if="form.errors.email" severity="error" size="small">
                            {{ form.errors.email }}
                        </Message
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1" for="telefono">Número de teléfono</label>
                        <IntlTelInput
                            id="telefono" name="telefono"
                            v-model="telefonoInternacional" :disabled="readOnly"
                            emit-e164
                            @change-number="onClienteTelefonoChange"
                            fluid :invalid="!!form.errors.telefono" />
                        <Message v-if="form.errors.telefono" severity="error" size="small">
                            {{ form.errors.telefono }}
                        </Message
                        >
                    </div>
                </div>
            </Fieldset>

            <div v-if="moral" class="flex gap-2 flex-wrap">
                <Button type="button" label="Domicilio fiscal" :outlined="indice !== 0" @click="indice = 0" />
                <Button v-if="!readOnly || incluirOperativa" type="button" :label="incluirOperativa ? 'Domicilio operativo' : 'Añadir domicilio operativo'" :outlined="indice !== 1" @click="incluirOperativa = true; indice = 1" />
                <Button v-if="!readOnly" type="button" text :label="indice ? 'Copiar al fiscal' : 'Copiar al operativo'" @click="copiarDireccion" />
                <Button v-if="!readOnly && incluirOperativa && !operativa" type="button" text label="Omitir operativo" @click="indice = 0; incluirOperativa = false" />
            </div>
            <Message v-if="form.errors.direcciones" severity="error">{{ form.errors.direcciones }}</Message>
            <Fieldset :key="[indice, version, readOnly].join('-')" :legend="moral ? (indice ? 'Domicilio operativo' : 'Domicilio fiscal') : 'Dirección'"  :toggleable="true" :collapsed="false">
                <FormularioDireccion 
                    :form="formDireccion"
                    :formErrors="formDireccionErrors" 
                    :newRecord="!formDireccion.codigo_postal_id"
                    :initialLoad="{ divisionesAdministrativas: opciones[indice] }"
                    @opciones-postales="valores => opciones[indice] = valores"
                    :readOnly="readOnly"
                    :direccionMapConnector="useDireccionMapConnector" />

                <div class="mt-4 w-full h-[400px] sm:h-[300px]">
                    <MapLibreMap />
                </div>
            </Fieldset>

            <Button v-if="!readOnly" v-empresa-operacion="cliente ? 'atender_cartera' : 'capturar'" label="Guardar Cliente" type="submit" :disabled="form.processing" :loading="form.processing" />
        </form>
    </div>
</template>
