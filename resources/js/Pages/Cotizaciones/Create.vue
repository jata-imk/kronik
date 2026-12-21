<script setup>
import VistaPropuesta from "./VistaPropuesta.vue";
import EmpresaOperacionBanner from "@/Components/EmpresaOperacionBanner.vue";
import PageHeader from "@/Components/PageHeader.vue";
import SimulationTaxSummary from "@/Components/Products/SimulationTaxSummary.vue";
import { condicionesSimulacion } from "@/Composables/condicionesSimulacion";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { Link } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import axios from "axios";
import { computed, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    versiones: { type: Array, default: () => [] },
    plantillas: { type: Array, default: () => [] },
    capacidadesCredito: { type: Object, default: () => ({}) },
    destinatarioInicial: { type: Object, default: null },
    puedeBuscarPersonas: { type: Boolean, default: true },
    antecedente: { type: Object, default: null },
    prefill: { type: Object, default: () => ({}) },
    contexto: { type: Array, default: () => [] },
    sucursalActiva: { type: Object, default: null },
});

const initialVersion =
    props.versiones.find((v) => v.id === props.prefill?.producto_version_id) ??
    (props.prefill?.producto_version_id ? null : props.versiones[0]) ??
    null;

const firstPeriod =
    initialVersion?.capacidades?.opciones?.periodicidades?.[0] ?? null;
const firstMethod =
    initialVersion?.capacidades?.opciones?.metodos_amortizacion?.[0] ?? null;

const selectedVersionId = ref(initialVersion?.id ?? null);
const selectedVersion = computed(
    () => props.versiones.find((v) => v.id === selectedVersionId.value) ?? null,
);

const simForm = ref({
    monto:
        props.prefill?.monto ??
        (initialVersion ? Number(initialVersion.monto_minimo) : 10000),
    periodicidad:
        props.prefill?.periodicidad ?? firstPeriod?.value ?? "mensual",
    plazo: props.prefill?.plazo ?? firstPeriod?.plazo_predeterminado ?? 12,
    metodo: props.prefill?.metodo ?? firstMethod?.value ?? "cuota_nivelada",
    fecha: props.prefill?.fecha ?? "",
    incluir_impuestos: Boolean(props.prefill?.incluir_impuestos ?? false),
    comisiones_opcionales: [...(props.prefill?.comisiones_opcionales ?? [])],
});

const ajustes = ref({ ...(props.prefill?.ajustes ?? {}) });
const plantillaVersionId = ref(
    props.prefill?.documento_plantilla_version_id ?? null,
);

// Recipient state (optional person or freeform display name)
const destinatario = ref(
    props.destinatarioInicial ? { ...props.destinatarioInicial } : null,
);
const modoDestinatario = ref(
    props.destinatarioInicial &&
        (props.destinatarioInicial.persona_id ||
            props.destinatarioInicial.cliente_id ||
            props.destinatarioInicial.captura_comercial_id)
        ? "persona"
        : "libre",
);
const mostrarNombrePdf = ref(
    props.destinatarioInicial?.mostrar_nombre_pdf ??
        Boolean(props.destinatarioInicial?.nombre),
);
const nombreVisiblePdf = ref(props.destinatarioInicial?.nombre ?? "");
const atendioVisiblePdf = ref(props.destinatarioInicial?.atendio ?? "");

const personaQuery = ref("");
const personaResultados = ref([]);
const buscandoPersonas = ref(false);
let personaAbort = null;
let personaTimer = null;

const simulation = ref(null);
const simulationErrors = ref([]);
const simulating = ref(false);
let simAbort = null;
let simRevision = 0;

// Idempotency key resets only when form inputs change, never on double-click of same payload.
const claveCreacion = ref(crypto.randomUUID());
const emitForm = useForm({});

const isConditionalCommission = (cargo) =>
    cargo.momento_cobro !== "inicio" && cargo.momento_cobro !== "cada_pago";
const isSelectableOptionalCommission = (cargo) =>
    !cargo.obligatoria && !isConditionalCommission(cargo);

const periodOptions = computed(
    () => selectedVersion.value?.capacidades?.opciones?.periodicidades ?? [],
);
const methodOptions = computed(
    () =>
        selectedVersion.value?.capacidades?.opciones?.metodos_amortizacion ??
        [],
);
const optionalCommissions = computed(() =>
    (selectedVersion.value?.comisiones ?? []).filter(
        isSelectableOptionalCommission,
    ),
);
const conditionalCommissions = computed(() =>
    (selectedVersion.value?.comisiones ?? []).filter(isConditionalCommission),
);

const camposAjuste = computed(() => {
    if (!selectedVersion.value) return [];
    return [
        {
            clave: "tasa_ordinaria_anual",
            nombre: "Tasa ordinaria anual",
            base: selectedVersion.value.tasa_ordinaria_anual,
            unidad: "%",
            detalle: "Aplica sobre saldo insoluto en curso normal.",
        },
        {
            clave: "tasa_moratoria_anual",
            nombre: "Tasa moratoria anual",
            base: selectedVersion.value.tasa_moratoria_anual,
            unidad: "%",
            detalle: "Informativa; no genera cobros en la tabla base.",
        },
        ...(selectedVersion.value.comisiones ?? []).map((cargo) => ({
            clave: String(cargo.id),
            nombre: `Comisión · ${cargo.concepto?.nombre ?? "Sin nombre"}`,
            base: cargo.importe,
            unidad:
                cargo.tipo_importe === "porcentaje"
                    ? "%"
                    : selectedVersion.value.moneda,
            detalle: isConditionalCommission(cargo)
                ? "Contingente / por evento, sin cargo en la tabla"
                : `${cargo.obligatoria ? "Obligatoria" : "Opcional"} · ${(cargo.modalidad_cobro ?? cargo.momento_cobro).replaceAll("_", " ")}`,
        })),
    ];
});

const fiscalidadIncompletaVersion = computed(() => {
    const fisc = selectedVersion.value?.fiscalidad;
    if (!fisc || !["prueba", "institucional"].includes(fisc.uso)) return true;
    if (!fisc.ordinario || fisc.ordinario.tratamiento === "no_definido")
        return true;
    const seleccionadas = new Set(
        (simForm.value.comisiones_opcionales ?? []).map(Number),
    );
    const comisionesAplicables = (
        selectedVersion.value?.comisiones ?? []
    ).filter(
        (cargo) =>
            !isConditionalCommission(cargo) &&
            (cargo.obligatoria || seleccionadas.has(Number(cargo.id))),
    );
    return comisionesAplicables.some(
        (cargo) =>
            !cargo.fiscalidad ||
            cargo.fiscalidad.tratamiento === "no_definido",
    );
});

watch(fiscalidadIncompletaVersion, (incompleta) => {
    if (incompleta && simForm.value.incluir_impuestos) {
        simForm.value.incluir_impuestos = false;
    }
});

watch(nombreVisiblePdf, (next, prev) => {
    if (!String(prev ?? "").trim() && String(next ?? "").trim()) {
        mostrarNombrePdf.value = true;
    }
});

watch(selectedVersionId, (nextId, prevId) => {
    if (nextId === prevId) return;
    const v = selectedVersion.value;
    ajustes.value = {};
    simulation.value = null;
    simulationErrors.value = [];
    if (!v) return;
    const period = v.capacidades?.opciones?.periodicidades?.[0];
    const method = v.capacidades?.opciones?.metodos_amortizacion?.[0];
    simForm.value.monto = Number(v.monto_minimo);
    simForm.value.periodicidad = period?.value ?? "mensual";
    simForm.value.plazo = period?.plazo_predeterminado ?? 12;
    simForm.value.metodo = method?.value ?? "cuota_nivelada";
    simForm.value.comisiones_opcionales = [];
    if (fiscalidadIncompletaVersion.value) {
        simForm.value.incluir_impuestos = false;
    }
});

watch(
    [
        selectedVersionId,
        plantillaVersionId,
        simForm,
        ajustes,
        modoDestinatario,
        destinatario,
        mostrarNombrePdf,
        nombreVisiblePdf,
        atendioVisiblePdf,
    ],
    () => {
        claveCreacion.value = crypto.randomUUID();
    },
    { deep: true },
);

watch(modoDestinatario, (mode) => {
    if (mode === "libre") {
        destinatario.value = null;
        personaResultados.value = [];
    }
});

const buscarPersonas = () => {
    if (personaTimer) clearTimeout(personaTimer);
    const term = personaQuery.value.trim();
    if (term.length < 2) {
        personaResultados.value = [];
        return;
    }
    personaTimer = setTimeout(async () => {
        if (personaAbort) personaAbort.abort();
        personaAbort = new AbortController();
        buscandoPersonas.value = true;
        try {
            const { data } = await axios.get(route("cotizaciones.personas"), {
                params: { buscar: term },
                signal: personaAbort.signal,
            });
            personaResultados.value = Array.isArray(data) ? data : [];
        } catch (err) {
            if (!axios.isCancel(err)) personaResultados.value = [];
        } finally {
            buscandoPersonas.value = false;
        }
    }, 250);
};

const seleccionarPersona = (item) => {
    destinatario.value = { ...item };
    nombreVisiblePdf.value = item.nombre ?? "";
    atendioVisiblePdf.value = item.atendio ?? "";
    mostrarNombrePdf.value = true;
    personaResultados.value = [];
    personaQuery.value = "";
};

const limpiarPersona = () => {
    destinatario.value = null;
    nombreVisiblePdf.value = "";
    atendioVisiblePdf.value = "";
    mostrarNombrePdf.value = false;
};

const buildCondicionesPayload = () => {
    if (!selectedVersion.value) return undefined;
    const cond = condicionesSimulacion(selectedVersion.value.id, ajustes.value);
    const hasRate =
        "tasa_ordinaria_anual" in cond || "tasa_moratoria_anual" in cond;
    if (!hasRate && cond.comisiones.length === 0) return undefined;
    return cond;
};

const buildScenarioPayload = () => {
    const payload = {
        producto_version_id: selectedVersionId.value,
        monto: String(simForm.value.monto ?? ""),
        periodicidad: simForm.value.periodicidad,
        plazo: Number(simForm.value.plazo),
        metodo: simForm.value.metodo,
        fecha: simForm.value.fecha,
        incluir_impuestos: Boolean(simForm.value.incluir_impuestos),
        comisiones_opcionales: [...(simForm.value.comisiones_opcionales ?? [])],
    };
    const cond = buildCondicionesPayload();
    if (cond) payload.condiciones_personalizadas = cond;
    return payload;
};

const simular = async () => {
    if (!selectedVersion.value) return;
    if (simAbort) simAbort.abort();
    simAbort = new AbortController();
    const rev = ++simRevision;
    simulating.value = true;
    simulationErrors.value = [];
    try {
        const { data } = await axios.post(
            route("cotizaciones.simular"),
            buildScenarioPayload(),
            {
                signal: simAbort.signal,
            },
        );
        if (rev !== simRevision) return;
        simulation.value = data;
    } catch (error) {
        if (axios.isCancel(error) || rev !== simRevision) return;
        simulation.value = null;
        const errors = error?.response?.data?.errors;
        if (errors) {
            simulationErrors.value = Object.values(errors).flat();
        } else {
            simulationErrors.value = [
                error?.response?.data?.message ??
                    "No fue posible calcular la cotización. Revisa las condiciones capturadas.",
            ];
        }
    } finally {
        if (rev === simRevision) simulating.value = false;
    }
};

const datosCotizacion = () => {
    const payload = {
        ...buildScenarioPayload(),
        clave_creacion: claveCreacion.value,
        antecedente_id: props.antecedente?.id ?? null,
        documento_plantilla_version_id: plantillaVersionId.value || null,
        mostrar_nombre_pdf: Boolean(mostrarNombrePdf.value),
        nombre_visible_pdf: nombreVisiblePdf.value?.trim() || null,
        atendio_visible_pdf: atendioVisiblePdf.value?.trim() || null,
        contexto: props.contexto,
    };
    if (modoDestinatario.value === "persona" && destinatario.value) {
        if (destinatario.value.captura_comercial_id) {
            payload.captura_comercial_id =
                destinatario.value.captura_comercial_id;
        } else if (destinatario.value.cliente_id) {
            payload.cliente_id = destinatario.value.cliente_id;
        } else if (destinatario.value.persona_id) {
            payload.persona_id = destinatario.value.persona_id;
        }
    }
    return payload;
};

const oferta = ref(props.prefill?.oferta_dias ?? 30);
const reserva = ref(props.prefill?.reserva_dias ?? "");
const previa = ref(null);
const errores = ref([]);
const ocupado = ref(false);
const propuesta = computed(() => ({
    ...datosCotizacion(),
    anterior_id: props.prefill?.anterior_id ?? null,
    oferta_dias: oferta.value,
    reserva_dias: reserva.value || null,
    incluir_impuestos: true,
}));
let revision = 0;
watch(propuesta, () => {
    revision++;
    previa.value = null;
    errores.value = [];
}, { deep: true, flush: "sync" });

const preparar = async (guardar) => {
    if (ocupado.value || !selectedVersion.value || (guardar && !previa.value)) return;
    const actual = ++revision;
    ocupado.value = true;
    errores.value = [];
    try {
        const { data } = await axios.post(route(guardar ? "propuestas.store" : "propuestas.previa"), {
            ...propuesta.value, huella: previa.value?.huella,
        });
        if (actual !== revision) return;
        if (guardar) window.location.assign(data.url);
        else previa.value = data;
    } catch (error) {
        if (actual !== revision) return;
        previa.value = null;
        errores.value = Object.values(error.response?.data?.errors ?? {}).flat();
        if (!errores.value.length) errores.value = ["No se pudo preparar la oferta. Revisa los permisos y la sucursal."];
    } finally {
        ocupado.value = false;
    }
};
onBeforeUnmount(() => { revision++; });

const emitir = () => {
    if (!selectedVersion.value || emitForm.processing) return;
    const payload = datosCotizacion();
    emitForm
        .transform(() => payload)
        .post(route("cotizaciones.store"), {
            preserveScroll: true,
        });
};

const money = (v) =>
    new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: selectedVersion.value?.moneda || "MXN",
    }).format(Number(v || 0));

onBeforeUnmount(() => {
    if (personaAbort) personaAbort.abort();
    if (simAbort) simAbort.abort();
    if (personaTimer) clearTimeout(personaTimer);
});
</script>

<template>
    <AppLayout title="Nueva cotización">
        <template #card-header>
            <PageHeader
                eyebrow="Operación · Cotizaciones"
                title="Emitir cotización informativa"
                description="Calcula el escenario en el servidor y conserva folio, condiciones efectivas y PDF original privado."
            >
                <template #actions>
                    <Link :href="route('cotizaciones.index')">
                        <Button label="Volver al listado" icon="pi pi-arrow-left" severity="secondary" />
                    </Link>
                </template>
            </PageHeader>
        </template>

        <template #card-content>
            <div class="space-y-6">
                <EmpresaOperacionBanner operacion="documentar" />
                <Message v-if="prefill?.producto_version_id && !selectedVersion" severity="warn">La versión de origen ya no está disponible. Inicia una nueva cotización con una versión vigente.</Message>

                <Message v-if="!sucursalActiva" severity="warn" :closable="false">
                    Selecciona una sucursal activa autorizada antes de emitir una cotización.
                </Message>

                <Message v-if="antecedente" severity="info" :closable="false">
                    Nueva cotización enlazada a la referencia previa
                    <strong>{{ antecedente.folio }}</strong>. El original previo permanece inmutable.
                </Message>

                <Message v-if="!versiones.length" severity="warn" :closable="false">
                    No hay versiones de producto activas y vigentes disponibles para cotizar.
                </Message>

                <div v-else class="space-y-6">
                    <section class="grid gap-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700 md:grid-cols-2">
                        <div class="min-w-0">
                            <label for="cot-producto-version" class="mb-1 block text-sm font-medium">
                                Producto y versión activa *
                            </label>
                            <Select
                                input-id="cot-producto-version"
                                v-model="selectedVersionId"
                                :options="versiones"
                                option-value="id"
                                :option-label="(v) => `${v.producto_nombre} · v${v.numero} (${v.producto_clave})`"
                                class="w-full min-w-0"
                                fluid
                            />
                            <Message v-if="emitForm.errors.producto_version_id" severity="error" size="small">
                                {{ emitForm.errors.producto_version_id }}
                            </Message>
                        </div>

                        <div class="min-w-0">
                            <label for="cot-plantilla" class="mb-1 block text-sm font-medium">
                                Plantilla institucional (opcional)
                            </label>
                            <Select
                                input-id="cot-plantilla"
                                v-model="plantillaVersionId"
                                :options="plantillas"
                                option-value="id"
                                :option-label="(p) => `${p.nombre} · v${p.numero}`"
                                show-clear
                                placeholder="Formato institucional propio de Kronik"
                                class="w-full min-w-0"
                                fluid
                            />
                            <small class="mt-1 block text-xs text-surface-500">
                                Sin plantilla seleccionada se usa el formato propio de Kronik con identidad de Empresa y Sucursal.
                            </small>
                            <Message v-if="emitForm.errors.documento_plantilla_version_id" severity="error" size="small">
                                {{ emitForm.errors.documento_plantilla_version_id }}
                            </Message>
                        </div>
                    </section>

                    <section class="space-y-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-base font-semibold">Destinatario (opcional)</h2>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    size="small"
                                    :severity="modoDestinatario === 'libre' ? 'primary' : 'secondary'"
                                    label="Sin persona / nombre libre"
                                    @click="modoDestinatario = 'libre'"
                                />
                                <Button
                                    v-if="puedeBuscarPersonas || destinatario"
                                    type="button"
                                    size="small"
                                    :severity="modoDestinatario === 'persona' ? 'primary' : 'secondary'"
                                    label="Vincular persona existente"
                                    @click="modoDestinatario = 'persona'"
                                />
                            </div>
                        </div>

                        <p class="text-sm text-surface-600 dark:text-surface-300">
                            Emitir una cotización informativa no crea prospectos ni convierte un prospecto en cliente.
                        </p>

                        <div v-if="modoDestinatario === 'persona'" class="space-y-3">
                            <div v-if="destinatario" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface-50 p-3 dark:bg-surface-800">
                                <div>
                                    <p class="font-medium">{{ destinatario.nombre }}</p>
                                    <p class="text-xs text-surface-500">
                                        {{ destinatario.origen === "cliente" ? "Cliente" : "Prospecto" }}
                                        <span v-if="destinatario.tipo_persona"> · {{ destinatario.tipo_persona === "moral" ? "Persona moral" : "Persona física" }}</span>
                                    </p>
                                </div>
                                <Button type="button" label="Quitar vínculo" icon="pi pi-times" size="small" text severity="danger" @click="limpiarPersona" />
                            </div>
                            <div v-else class="space-y-2">
                                <label for="cot-buscar-persona" class="block text-sm font-medium">
                                    Buscar cliente o prospecto confirmado de la sucursal activa
                                </label>
                                <InputText
                                    id="cot-buscar-persona"
                                    v-model="personaQuery"
                                    placeholder="Escribe al menos 2 letras del nombre o razón social"
                                    fluid
                                    @input="buscarPersonas"
                                />
                                <p v-if="buscandoPersonas" class="text-xs text-surface-500">Buscando…</p>
                                <ul v-if="personaResultados.length" class="divide-y divide-surface-200 rounded-lg border border-surface-200 dark:divide-surface-700 dark:border-surface-700">
                                    <li
                                        v-for="item in personaResultados"
                                        :key="`${item.origen}-${item.persona_id ?? item.cliente_id}`"
                                        class="flex flex-wrap items-center justify-between gap-2 p-2.5 text-sm"
                                    >
                                        <div>
                                            <span class="font-medium">{{ item.nombre }}</span>
                                            <Tag class="ml-2" :value="item.origen === 'cliente' ? 'Cliente' : 'Prospecto'" severity="secondary" />
                                        </div>
                                        <Button type="button" label="Seleccionar" size="small" text @click="seleccionarPersona(item)" />
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="min-w-0">
                                <label for="cot-nombre-visible" class="mb-1 block text-sm font-medium">
                                    Nombre o razón social visible en el PDF (opcional)
                                </label>
                                <InputText
                                    id="cot-nombre-visible"
                                    v-model="nombreVisiblePdf"
                                    maxlength="200"
                                    placeholder="Déjalo vacío para cotización anónima"
                                    fluid
                                />
                            </div>
                            <div class="min-w-0">
                                <label for="cot-atendio-visible" class="mb-1 block text-sm font-medium">
                                    Atención a / contacto comercial (opcional, útil en PM)
                                </label>
                                <InputText
                                    id="cot-atendio-visible"
                                    v-model="atendioVisiblePdf"
                                    maxlength="160"
                                    placeholder="Ej. Lic. Ana Morales"
                                    fluid
                                />
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <Checkbox v-model="mostrarNombrePdf" input-id="cot-mostrar-nombre" binary />
                            <label for="cot-mostrar-nombre" class="text-sm">
                                Mostrar nombre del destinatario en el PDF generado
                            </label>
                        </div>
                    </section>

                    <section class="space-y-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                        <h2 class="text-base font-semibold">Escenario financiero</h2>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <div class="min-w-0">
                                <label for="cot-monto" class="mb-1 block text-sm font-medium">Monto solicitado *</label>
                                <InputNumber
                                    input-id="cot-monto"
                                    v-model="simForm.monto"
                                    mode="currency"
                                    :currency="selectedVersion?.moneda || 'MXN'"
                                    locale="es-MX"
                                    fluid
                                />
                                <Message v-if="emitForm.errors.monto" severity="error" size="small">{{ emitForm.errors.monto }}</Message>
                            </div>
                            <div class="min-w-0">
                                <label for="cot-fecha" class="mb-1 block text-sm font-medium">Fecha estimada *</label>
                                <InputText id="cot-fecha" v-model="simForm.fecha" type="date" fluid />
                                <Message v-if="emitForm.errors.fecha" severity="error" size="small">{{ emitForm.errors.fecha }}</Message>
                            </div>
                            <div class="min-w-0">
                                <label for="cot-periodicidad" class="mb-1 block text-sm font-medium">Periodicidad *</label>
                                <Select
                                    input-id="cot-periodicidad"
                                    v-model="simForm.periodicidad"
                                    :options="periodOptions"
                                    option-label="label"
                                    option-value="value"
                                    class="w-full min-w-0"
                                    fluid
                                />
                            </div>
                            <div class="min-w-0">
                                <label for="cot-plazo" class="mb-1 block text-sm font-medium">Plazo *</label>
                                <InputNumber input-id="cot-plazo" v-model="simForm.plazo" :min="1" :max="600" fluid />
                                <Message v-if="emitForm.errors.plazo" severity="error" size="small">{{ emitForm.errors.plazo }}</Message>
                            </div>
                            <div class="min-w-0">
                                <label for="cot-metodo" class="mb-1 block text-sm font-medium">Método *</label>
                                <Select
                                    input-id="cot-metodo"
                                    v-model="simForm.metodo"
                                    :options="methodOptions"
                                    option-label="label"
                                    option-value="value"
                                    class="w-full min-w-0"
                                    fluid
                                />
                            </div>
                        </div>

                        <div class="rounded-lg border border-primary-200 bg-primary-50 p-3 dark:bg-primary-950/30">
                            <div class="flex items-center gap-2">
                                <Checkbox
                                    v-model="simForm.incluir_impuestos"
                                    input-id="cot-incluir-impuestos"
                                    :disabled="fiscalidadIncompletaVersion"
                                    binary
                                />
                                <label for="cot-incluir-impuestos" class="text-sm font-semibold">
                                    Incluir proyección de impuestos en la cotización
                                </label>
                            </div>
                            <p v-if="fiscalidadIncompletaVersion" class="mt-1 text-xs text-amber-700 dark:text-amber-300">
                                Esta versión del producto tiene fiscalidad sin determinar. La cotización informativa se emitirá anterior a impuestos con el aviso correspondiente.
                            </p>
                            <p v-else class="mt-1 text-xs text-surface-600 dark:text-surface-300">
                                Sin marcar, la cotización se emite anterior a impuestos sin asumir exención ni tasa cero.
                            </p>
                        </div>

                        <div v-if="optionalCommissions.length || conditionalCommissions.length" class="space-y-2">
                            <h3 class="text-sm font-semibold">Comisiones opcionales y contingentes</h3>
                            <div v-if="optionalCommissions.length" class="grid gap-2 md:grid-cols-2">
                                <label
                                    v-for="item in optionalCommissions"
                                    :key="item.id"
                                    :for="`cot-opt-${item.id}`"
                                    class="flex cursor-pointer items-start gap-2 rounded-lg bg-surface-50 p-2.5 text-sm dark:bg-surface-800"
                                >
                                    <Checkbox v-model="simForm.comisiones_opcionales" :input-id="`cot-opt-${item.id}`" :value="item.id" />
                                    <span>
                                        <span class="block font-medium">{{ item.concepto?.nombre ?? "Comisión opcional" }}</span>
                                        <span class="text-xs text-surface-500">
                                            {{ ajustes[String(item.id)]?.trim() || item.importe }}
                                            {{ item.tipo_importe === "porcentaje" ? "%" : selectedVersion?.moneda }}
                                        </span>
                                    </span>
                                </label>
                            </div>
                            <p v-if="conditionalCommissions.length" class="text-xs text-surface-500">
                                Comisiones contingentes (informativas en el PDF, no sumadas en la tabla):
                                {{ conditionalCommissions.map((c) => c.concepto?.nombre ?? "Comisión").join(", ") }}.
                            </p>
                        </div>

                        <div class="space-y-2 border-t border-surface-200 pt-3 dark:border-surface-700">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold">Condiciones efectivas (opcional)</h3>
                                <Button type="button" label="Restablecer ajustes" text size="small" @click="ajustes = {}" />
                            </div>
                            <p class="text-xs text-surface-500">
                                Deja vacío cada campo para conservar el valor base del producto. El PDF imprimirá únicamente las condiciones efectivas cotizadas.
                            </p>
                            <div
                                v-for="campo in camposAjuste"
                                :key="campo.clave"
                                class="grid items-center gap-2 text-sm md:grid-cols-3"
                            >
                                <label :for="`cot-ajuste-${campo.clave}`">
                                    <span class="font-medium">{{ campo.nombre }}</span>
                                    <small class="block text-xs text-surface-500">{{ campo.detalle }}</small>
                                </label>
                                <span class="text-xs text-surface-500">Base: {{ campo.base }} {{ campo.unidad }}</span>
                                <div class="flex items-center gap-2">
                                    <InputText
                                        :id="`cot-ajuste-${campo.clave}`"
                                        v-model="ajustes[campo.clave]"
                                        inputmode="decimal"
                                        :placeholder="`Efectiva ${campo.base}`"
                                        fluid
                                    />
                                    <span class="text-xs">{{ campo.unidad }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-2">
                            <Button
                                type="button"
                                label="Calcular vista previa"
                                icon="pi pi-calculator"
                                severity="secondary"
                                :loading="simulating"
                                @click="simular"
                            />
                            <Button
                                type="button"
                                v-empresa-operacion="'documentar'"
                                label="Emitir cotización y generar PDF"
                                icon="pi pi-file-pdf"
                                :disabled="!sucursalActiva || emitForm.processing"
                                :loading="emitForm.processing"
                                @click="emitir"
                            />
                        </div>

                        <Message v-for="msg in simulationErrors" :key="msg" severity="error" :closable="false">{{ msg }}</Message>
                        <Message v-for="(msg, key) in emitForm.errors" :key="key" severity="error" :closable="false">{{ msg }}</Message>
                    </section>

                    <section v-if="simulation" class="space-y-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                        <h2 class="text-base font-semibold">Vista previa del cálculo del servidor</h2>
                        <SimulationTaxSummary :simulation="simulation" />
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                            <div class="rounded-lg border border-surface-200 p-3 dark:border-surface-700">
                                <p class="text-xs text-surface-500">Saldo financiado</p>
                                <p class="mt-1 font-bold">{{ money(simulation.escenario?.saldo_financiado) }}</p>
                            </div>
                            <div class="rounded-lg border border-surface-200 p-3 dark:border-surface-700">
                                <p class="text-xs text-surface-500">Efectivo entregado</p>
                                <p class="mt-1 font-bold">{{ money(simulation.escenario?.efectivo_entregado) }}</p>
                            </div>
                            <div class="rounded-lg border border-surface-200 p-3 dark:border-surface-700">
                                <p class="text-xs text-surface-500">Intereses</p>
                                <p class="mt-1 font-bold">{{ money(simulation.total_intereses) }}</p>
                            </div>
                            <div class="rounded-lg border border-surface-200 p-3 dark:border-surface-700">
                                <p class="text-xs text-surface-500">Total a pagar</p>
                                <p class="mt-1 font-bold">{{ money(simulation.total_pagar) }}</p>
                            </div>
                            <div class="rounded-lg bg-primary p-3 text-primary-contrast">
                                <p class="text-xs opacity-80">{{ simulation.cat_etiqueta }}</p>
                                <p class="mt-1 font-bold">
                                    {{ simulation.cat_disponible && simulation.cat_visible !== null ? `${simulation.cat_visible}%` : "CAT no disponible" }}
                                </p>
                            </div>
                        </div>
                        <Message :severity="simulation.cat_disponible ? 'info' : 'warn'" :closable="false">
                            {{ simulation.cat_leyenda_visible }}
                        </Message>
                    </section>
                    <section class="space-y-4 rounded-xl border border-primary-300 p-4">
                        <h2 class="text-lg font-semibold">Preparar oferta {{ prefill?.anterior_id ? "desde propuesta #" + prefill.anterior_id : "" }}</h2>
                        <p>Selecciona una persona física o empresa confirmada. Para empresas se requiere una política de evaluación manual. La propuesta siempre incluye la proyección de impuestos.</p>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="grid gap-1">Vigencia de oferta (días)<InputText v-model="oferta" inputmode="numeric" /></label>
                            <label class="grid gap-1">Reserva (días)<InputText v-model="reserva" placeholder="Usar política vigente" inputmode="numeric" /></label>
                        </div>
                        <p class="text-sm text-muted-color">Ambos plazos admiten de 1 a 365 días naturales.</p>
                        <Button type="button" outlined label="Vista previa de oferta" :disabled="!selectedVersion || ocupado" @click="preparar(false)" />
                        <Message v-for="msg in errores" :key="msg" severity="warn">{{ msg }}</Message>
                        <template v-if="previa">
                            <VistaPropuesta :vista="previa.vista" />
                            <Button type="button" label="Guardar propuesta" icon="pi pi-save" :loading="ocupado" @click="preparar(true)" />
                        </template>
                    </section>
                </div>
            </div>
        </template>
    </AppLayout>
</template>
