<script setup>
import ReglasExpediente from "./ReglasExpediente.vue";
import FieldHelp from "@/Components/FieldHelp.vue";
import PageHeader from "@/Components/PageHeader.vue";
import CodigoPostalAutocomplete from "@/Components/CodigoPostalAutocomplete.vue";
import IntlTelInput from "@/Components/IntlTelInput.vue";
import PaisSelect from "@/Components/PaisSelect.vue";
import { useDireccionCodigoPostal } from "@/Composables/useDireccionCodigoPostal";
import { useTelefonoInternacional } from "@/Composables/useTelefonoInternacional";
import { Link, usePage } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { useToast } from "primevue/usetoast";
import { computed, nextTick, watch } from "vue";

const props = defineProps({
    expediente: Object,
    configurada: Boolean,
    puedeEditar: Boolean,
    modoEmpresa: String,
    configuracion: { type: Object, required: true },
    tiposPersona: { type: Array, default: () => [] },
    regimenesFiscales: { type: Array, default: () => [] },
    paises: { type: Array, default: () => [] },
    zonasHorarias: { type: Array, default: () => [] },
});

const toast = useToast();
const page = usePage();
const readonly = computed(() => props.modoEmpresa !== "edicion" || !props.puedeEditar || !(page.props.auth.is_super_admin || page.props.auth.permissions?.["update-configuracion-empresa"]));
const datos = configuracion => {
const domicilio = configuracion?.domicilio_fiscal ?? {};
return {
    razon_social: configuracion?.razon_social ?? "",
    nombre_comercial: configuracion?.nombre_comercial ?? "",
    tipo_persona: configuracion?.tipo_persona ?? (readonly.value ? null : "moral"),
    rfc: configuracion?.rfc ?? "",
    regimen_fiscal_id: configuracion?.regimen_fiscal_id ?? null,
    domicilio_fiscal: {
        pais_id: domicilio.pais_id ?? null,
        pais_codigo_iso: domicilio.pais_codigo_iso ?? "",
        codigo_postal_id: domicilio.codigo_postal_id ?? null,
        division_admin_uno_id: domicilio.division_admin_uno_id ?? null,
        division_admin_dos_id: domicilio.division_admin_dos_id ?? null,
        division_admin_tres_id: domicilio.division_admin_tres_id ?? null,
        calle: domicilio.calle ?? "",
        numero_exterior: domicilio.numero_exterior ?? "",
        numero_interior: domicilio.numero_interior ?? "",
        colonia: domicilio.colonia ?? "",
        municipio: domicilio.municipio ?? "",
        estado: domicilio.estado ?? "",
        codigo_postal: domicilio.codigo_postal ?? "",
        pais: domicilio.pais ?? "",
    },
    telefono: configuracion?.telefono ?? "",
    email: configuracion?.email ?? "",
    sitio_web: configuracion?.sitio_web ?? "",
    moneda: configuracion?.moneda ?? (readonly.value ? null : "MXN"),
    zona_horaria: configuracion?.zona_horaria ?? (readonly.value ? null : "America/Mexico_City"),
    pais_base: configuracion?.pais_base ?? (readonly.value ? null : "MX"),
    logotipo_path: configuracion?.logotipo_path ?? "",
    parametros_operativos: {
        ...configuracion?.parametros_operativos,
        dias_gracia_default:
            configuracion?.parametros_operativos?.dias_gracia_default ?? null,
        hora_corte_operativo:
            configuracion?.parametros_operativos?.hora_corte_operativo ??
            (readonly.value ? null : "18:00"),
    },
    integraciones: {
        circulo_credito_host:
            configuracion?.integraciones?.circulo_credito_host ?? "",
        circulo_credito_sandbox:
            configuracion?.integraciones?.circulo_credito_sandbox ?? (readonly.value ? null : true),
        circulo_credito_api_key: "",
    },
    estatus: configuracion?.estatus ?? (readonly.value ? null : "borrador"),
};
};
const form = useForm(datos(props.configuracion));

watch([() => props.configuracion, () => readonly.value], () => {
    if (!readonly.value) return;
    form.cancel(); form.defaults(datos(props.configuracion)); form.reset(); form.clearErrors();
});

const estatusOptions = [
    { label: "Borrador", value: "borrador" },
    { label: "Activa", value: "activa" },
    { label: "Suspendida", value: "suspendida" },
];

const regimenesCompatibles = computed(() =>
    (readonly.value ? props.regimenesFiscales : props.regimenesFiscales.filter((regimen) =>
        form.tipo_persona === "fisica" ? regimen.fisica : regimen.moral,
    )),
);

watch(
    () => form.tipo_persona,
    () => {
        if (readonly.value) return;
        if (
            form.regimen_fiscal_id &&
            !regimenesCompatibles.value.some(
                (regimen) => regimen.id === form.regimen_fiscal_id,
            )
        ) {
            form.regimen_fiscal_id = null;
        }
    },
);

watch(
    () => form.rfc,
    (rfc) => {
        if (!readonly.value && typeof rfc === "string") {
            form.rfc = rfc.toUpperCase().trimStart();
        }
    },
);

const {
    localidades,
    aplicarCodigoPostal,
    limpiarUbicacionPostal,
    onLocalidadChange,
} = useDireccionCodigoPostal(() => form.domicilio_fiscal);

const { telefonoInternacional, onChangeNumber: onEmpresaTelefonoChange } =
    useTelefonoInternacional(form, { e164Key: "telefono" });

const submit = () => {
    if (readonly.value) return;
    form.put(route("admin.configuracion-empresa.update"), {
        preserveScroll: true,
        onSuccess: () => {
            form.integraciones.circulo_credito_api_key = "";
            toast.add({
                severity: "success",
                summary: "Configuración actualizada",
                life: 3000,
            });
        },
        onError: async () => {
            await nextTick();
            document.querySelector('[aria-invalid="true"]')?.focus();
        },
    });
};

const error = (field) => form.errors[field];
</script>

<template>
    <AppLayout title="Configuración de empresa">
        <template #card-header>
            <PageHeader eyebrow="Administración · Empresa" title="Configuración de empresa" description="Datos legales y parámetros generales de la organización.">
                <template #actions><Button icon="pi pi-arrow-left" label="Volver" severity="secondary" as="a" :href="route('admin.dashboard')" /></template>
            </PageHeader>
        </template>

        <template #card-content>
            <div class="flex flex-wrap items-center gap-3 p-4"><Message v-if="readonly" severity="info">Consulta · solo lectura.</Message><Message v-if="!configurada" severity="warn">La empresa aún no está configurada. El primer guardado autorizado crea su configuración.</Message><Link v-if="puedeEditar" :href="route('admin.configuracion-empresa.index', {modo: readonly ? 'edicion' : 'consulta'})" class="underline">{{ readonly ? 'Editar configuración' : 'Consultar configuración' }}</Link></div>
            <ReglasExpediente v-if="expediente && configurada" :key="[expediente.actual.numero,expediente.seleccion?.numero,readonly].join('-')" :datos="expediente" :lectura="readonly"/>
            <form v-if="configurada || !readonly" class="p-4 flex flex-col gap-8" @submit.prevent="submit">
                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <h3 class="md:col-span-2 text-lg font-semibold">
                        Datos legales
                    </h3>

                    <div>
                        <div class="flex items-center gap-1"><label for="razon_social" class="block text-sm font-medium mb-1">
                            Razón social
                        </label><FieldHelp title="Razón social" description="Identifica a la entidad en los documentos finales. Debe coincidir con sus datos fiscales." example="Financiera Ejemplo SA de CV" /></div>
                        <InputText :readonly="readonly"
                            id="razon_social"
                            v-model="form.razon_social"
                            :invalid="!!error('razon_social')"
                            fluid
                        />
                        <Message v-if="error('razon_social')" severity="error" size="small">
                            {{ error("razon_social") }}
                        </Message>
                    </div>

                    <div>
                        <label for="nombre_comercial" class="block text-sm font-medium mb-1">
                            Nombre comercial
                        </label>
                        <InputText :readonly="readonly" id="nombre_comercial" v-model="form.nombre_comercial" fluid />
                    </div>

                    <div>
                        <label for="tipo_persona" class="block text-sm font-medium mb-1">
                            Tipo de persona
                        </label>
                        <Select :disabled="readonly"
                            id="tipo_persona"
                            v-model="form.tipo_persona"
                            :options="tiposPersona"
                            option-label="label"
                            option-value="value"
                            :invalid="!!error('tipo_persona')"
                            fluid
                        />
                        <Message v-if="error('tipo_persona')" severity="error" size="small">
                            {{ error("tipo_persona") }}
                        </Message>
                    </div>

                    <div>
                        <div class="flex items-center gap-1"><label for="rfc" class="block text-sm font-medium mb-1">RFC</label><FieldHelp title="RFC de la empresa" description="Se valida con el tipo de persona y es obligatorio para generar documentos finales, aunque la plantilla no lo muestre." example="" /></div>
                        <InputText :readonly="readonly"
                            id="rfc"
                            v-model="form.rfc"
                            :maxlength="form.tipo_persona === 'fisica' ? 13 : 12"
                            :invalid="!!error('rfc')"
                            fluid
                        />
                        <Message v-if="error('rfc')" severity="error" size="small">
                            {{ error("rfc") }}
                        </Message>
                    </div>

                    <div>
                        <label for="regimen_fiscal_id" class="block text-sm font-medium mb-1">
                            Régimen fiscal
                        </label>
                        <Select :disabled="readonly"
                            id="regimen_fiscal_id"
                            v-model="form.regimen_fiscal_id"
                            :options="regimenesCompatibles"
                            option-value="id"
                            :invalid="!!error('regimen_fiscal_id')"
                            filter
                            fluid
                        >
                            <template #option="{ option }">
                                {{ option.clave }} — {{ option.descripcion }}
                            </template>
                            <template #value="{ value, placeholder }">
                                <span v-if="value">
                                    {{ regimenesCompatibles.find((item) => item.id === value)?.clave }}
                                    —
                                    {{ regimenesCompatibles.find((item) => item.id === value)?.descripcion }}
                                </span>
                                <span v-else>{{ placeholder ?? "Seleccione un régimen" }}</span>
                            </template>
                        </Select>
                        <Message v-if="error('regimen_fiscal_id')" severity="error" size="small">
                            {{ error("regimen_fiscal_id") }}
                        </Message>
                    </div>

                    <div>
                        <div class="flex items-center gap-1"><label for="estatus" class="block text-sm font-medium mb-1">Estatus</label><FieldHelp title="Estatus operativo" description="Borrador permite captura y simulaciones. Suspendida detiene la originación y conserva la cobranza. Activa permite avanzar con los permisos y requisitos vigentes." example="" /></div>
                        <Select :disabled="readonly"
                            id="estatus"
                            v-model="form.estatus"
                            :options="estatusOptions"
                            option-label="label"
                            option-value="value"
                            :invalid="!!error('estatus')"
                            fluid
                        />
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <h3 class="md:col-span-3 text-lg font-semibold">Domicilio fiscal</h3>

                    <div>
                        <label for="codigo_postal" class="block text-sm font-medium mb-1">
                            Código postal
                        </label>
                        <InputText v-if="readonly" id="codigo_postal" :model-value="form.domicilio_fiscal.codigo_postal" readonly fluid />
                        <CodigoPostalAutocomplete v-else
                            v-model="form.domicilio_fiscal.codigo_postal"
                            input-id="codigo_postal"
                            :invalid="!!error('domicilio_fiscal.codigo_postal')"
                            @changed="!readonly && limpiarUbicacionPostal()"
                            @confirmed="value => !readonly && aplicarCodigoPostal(value)"
                        />
                        <Message
                            v-if="error('domicilio_fiscal.codigo_postal')"
                            severity="error"
                            size="small"
                        >
                            {{ error("domicilio_fiscal.codigo_postal") }}
                        </Message>
                    </div>

                    <div>
                        <label for="colonia" class="block text-sm font-medium mb-1">Colonia</label>
                        <Select :disabled="readonly"
                            v-if="!readonly && localidades.length"
                            id="colonia"
                            v-model="form.domicilio_fiscal.codigo_postal_id"
                            :options="localidades"
                            option-label="nombre"
                            option-value="codigoPostalId"
                            :invalid="!!(error('domicilio_fiscal.codigo_postal_id') || error('domicilio_fiscal.division_admin_tres_id'))"
                            fluid
                            @change="value => !readonly && onLocalidadChange(value)"
                        />
                        <InputText
                            v-else
                            id="colonia"
                            v-model="form.domicilio_fiscal.colonia"
                            :invalid="!!(error('domicilio_fiscal.codigo_postal_id') || error('domicilio_fiscal.division_admin_tres_id'))"
                            disabled
                            fluid
                        />
                        <Message
                            v-if="error('domicilio_fiscal.codigo_postal_id') || error('domicilio_fiscal.division_admin_tres_id')"
                            severity="error"
                            size="small"
                        >
                            {{ error("domicilio_fiscal.codigo_postal_id") ?? error("domicilio_fiscal.division_admin_tres_id") }}
                        </Message>
                    </div>

                    <div>
                        <label for="municipio" class="block text-sm font-medium mb-1">
                            Municipio o alcaldía
                        </label>
                        <InputText
                            id="municipio"
                            v-model="form.domicilio_fiscal.municipio"
                            disabled
                            fluid
                        />
                    </div>

                    <div>
                        <label for="estado" class="block text-sm font-medium mb-1">Estado</label>
                        <InputText
                            id="estado"
                            v-model="form.domicilio_fiscal.estado"
                            :invalid="!!error('domicilio_fiscal.estado')"
                            disabled
                            fluid
                        />
                        <Message
                            v-if="error('domicilio_fiscal.estado')"
                            severity="error"
                            size="small"
                        >
                            {{ error("domicilio_fiscal.estado") }}
                        </Message>
                    </div>

                    <div class="md:col-span-2">
                        <label for="calle" class="block text-sm font-medium mb-1">Calle</label>
                        <InputText :readonly="readonly"
                            id="calle"
                            v-model="form.domicilio_fiscal.calle"
                            :invalid="!!error('domicilio_fiscal.calle')"
                            fluid
                        />
                        <Message
                            v-if="error('domicilio_fiscal.calle')"
                            severity="error"
                            size="small"
                        >
                            {{ error("domicilio_fiscal.calle") }}
                        </Message>
                    </div>

                    <div>
                        <label for="numero_exterior" class="block text-sm font-medium mb-1">
                            Número exterior
                        </label>
                        <InputText :readonly="readonly"
                            id="numero_exterior"
                            v-model="form.domicilio_fiscal.numero_exterior"
                            fluid
                        />
                    </div>

                    <div>
                        <label for="numero_interior" class="block text-sm font-medium mb-1">
                            Número interior
                        </label>
                        <InputText :readonly="readonly"
                            id="numero_interior"
                            v-model="form.domicilio_fiscal.numero_interior"
                            fluid
                        />
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <h3 class="md:col-span-3 text-lg font-semibold">Operación</h3>

                    <div>
                        <label for="telefono" class="block text-sm font-medium mb-1">Teléfono</label>
                        <InputText v-if="readonly" :model-value="form.telefono" readonly fluid />
                        <IntlTelInput v-else
                            id="telefono"
                            v-model="telefonoInternacional"
                            emit-e164
                            @change-number="value => !readonly && onEmpresaTelefonoChange(value)"
                            :intl-tel-input-options="{
                                initialCountry: form.pais_base.toLowerCase(),
                            }"
                            :invalid="!!error('telefono')"
                            fluid
                        />
                        <Message v-if="error('telefono')" severity="error" size="small">
                            {{ error("telefono") }}
                        </Message>
                    </div>

                    <div>
                        <div class="flex items-center gap-1"><label for="email" class="block text-sm font-medium mb-1">Email</label><FieldHelp title="Correo operativo" description="Es obligatorio para activar la empresa y generar documentos finales. No acredita que el servidor pueda enviar correo." example="operacion@ejemplo.mx" /></div>
                        <InputText :readonly="readonly"
                            id="email"
                            v-model="form.email"
                            :invalid="!!error('email')"
                            fluid
                        />
                        <Message v-if="error('email')" severity="error" size="small">
                            {{ error("email") }}
                        </Message>
                    </div>

                    <div>
                        <label for="sitio_web" class="block text-sm font-medium mb-1">Sitio web</label>
                        <InputText :readonly="readonly"
                            id="sitio_web"
                            v-model="form.sitio_web"
                            placeholder="https://..."
                            fluid
                        />
                    </div>

                    <div>
                        <div class="flex items-center gap-1"><label for="moneda" class="block text-sm font-medium mb-1">Moneda</label><FieldHelp title="Moneda de la empresa" description="Identifica la moneda configurada de la entidad. Cada producto conserva sus propias condiciones; cambiarla no convierte saldos anteriores." example="MXN" /></div>
                        <InputText :readonly="readonly" id="moneda" v-model="form.moneda" maxlength="3" fluid />
                    </div>

                    <div>
                        <div class="flex items-center gap-1"><label for="zona_horaria" class="block text-sm font-medium mb-1">
                            Zona horaria
                        </label><FieldHelp title="Zona horaria" description="Determina la fecha de negocio al simular, validar fechas y registrar operaciones. No modifica las fechas o documentos conservados." example="America/Mexico_City" /></div>
                        <Select :disabled="readonly"
                            id="zona_horaria"
                            v-model="form.zona_horaria"
                            :options="zonasHorarias"
                            option-label="label"
                            option-value="value"
                            :invalid="!!error('zona_horaria')"
                            filter
                            fluid
                        />
                        <Message v-if="error('zona_horaria')" severity="error" size="small">
                            {{ error("zona_horaria") }}
                        </Message>
                    </div>

                    <div>
                        <label for="pais_base" class="block text-sm font-medium mb-1">País base</label>
                        <PaisSelect :disabled="readonly"
                            id="pais_base"
                            v-model="form.pais_base"
                            :options="paises"
                            option-value="codigo_iso"
                            :invalid="!!error('pais_base')"
                            fluid
                        />
                        <Message v-if="error('pais_base')" severity="error" size="small">
                            {{ error("pais_base") }}
                        </Message>
                    </div>

                    <div>
                        <label for="dias_gracia" class="block text-sm font-medium mb-1">
                            Días de gracia predeterminados
                        </label>
                        <InputNumber
                            inputId="dias_gracia"
                            v-model="form.parametros_operativos.dias_gracia_default"
                            :disabled="readonly"
                            :invalid="!!error('parametros_operativos.dias_gracia_default')"
                            :aria-invalid="!!error('parametros_operativos.dias_gracia_default')"
                            :min="0"
                            :max="365"
                            fluid
                        />
                        <small class="text-surface-500">Prellena los días de gracia de mora de nuevos productos y permite ajustarlos en su borrador. Vacío usa 3 días; cero significa sin gracia. No cambia versiones ni créditos existentes.</small>
                        <Message v-if="error('parametros_operativos.dias_gracia_default')" severity="error" size="small">
                            {{ error("parametros_operativos.dias_gracia_default") }}
                        </Message>
                    </div>

                    <div>
                        <label for="hora_corte" class="block text-sm font-medium mb-1">
                            Hora de corte operativo
                        </label>
                        <InputText
                            id="hora_corte"
                            v-model="form.parametros_operativos.hora_corte_operativo"
                            disabled
                            placeholder="18:00"
                            fluid
                        />
                        <small class="text-surface-500">Guardado como referencia; pendiente de aplicación operativa.</small>
                    </div>

                    <div>
                        <label for="logotipo_path" class="block text-sm font-medium mb-1">
                            Ruta del logotipo
                        </label>
                        <InputText
                            id="logotipo_path"
                            v-model="form.logotipo_path"
                            disabled
                            placeholder="/images/logo.png"
                            fluid
                        />
                        <small class="text-surface-500">Guardado como referencia; pendiente de aplicación operativa.</small>
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <h3 class="md:col-span-2 text-lg font-semibold">
                        Integración Círculo de Crédito
                    </h3>

                    <div>
                        <label for="cdc_host" class="block text-sm font-medium mb-1">Host</label>
                        <InputText :readonly="readonly"
                            id="cdc_host"
                            v-model="form.integraciones.circulo_credito_host"
                            placeholder="https://services.circulodecredito.com.mx"
                            fluid
                        />
                    </div>

                    <div>
                        <label for="cdc_key" class="block text-sm font-medium mb-1">API key</label>
                        <InputText :readonly="readonly"
                            id="cdc_key"
                            v-model="form.integraciones.circulo_credito_api_key"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="
                                configuracion.integraciones?.circulo_credito_api_key_configurada
                                    ? 'Ya configurada; llenar sólo para reemplazar'
                                    : 'Capturar API key'
                            "
                            fluid
                        />
                    </div>

                    <div class="flex items-center gap-3">
                        <Checkbox :disabled="readonly"
                            v-model="form.integraciones.circulo_credito_sandbox"
                            input-id="cdc-sandbox"
                            binary
                        />
                        <label for="cdc-sandbox">Usar ambiente sandbox</label>
                    </div>
                </section>

                <div class="flex justify-end border-t border-surface-200 dark:border-surface-700 pt-4">
                    <Button v-if="!readonly"
                        label="Guardar configuración"
                        icon="pi pi-save"
                        type="submit"
                        :loading="form.processing"
                    />
                </div>
            </form>
        </template>
    </AppLayout>
</template>
