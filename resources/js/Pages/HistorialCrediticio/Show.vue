<script setup>
import { Link, router } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { computed, nextTick, onUnmounted, ref, watch } from "vue";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import PageHeader from "@/Components/PageHeader.vue";
import SerieFinanciera from "@/Components/Creditos/SerieFinanciera.vue";
import ResumenSic from "@/Components/Creditos/ResumenSic.vue";
import SicScoreGauge from "@/Components/HistorialCrediticio/SicScoreGauge.vue";
import SicSectionCards from "@/Components/HistorialCrediticio/SicSectionCards.vue";
import ReportePm from '@/Components/HistorialCrediticio/ReportePm.vue';
import SicSectionDetail from "@/Components/HistorialCrediticio/SicSectionDetail.vue";
import {
    SECCIONES_CATALOGO,
    estadoConsulta,
    formatearFechaHora,
    normalizarScoresConFallback,
    procedenciaConsulta,
} from "@/Utils/sicPresentacion";

const props = defineProps({
    consulta: { type: Object, required: true },
    escenarioQa: { type: Object, default: null },
    resultado: { type: Object, default: null },
    resumen: { type: Object, default: null },
    eventos: { type: Array, default: () => [] },
    puedeVerExpediente: Boolean,
    puedeConciliar: { type: Boolean, default: false },
    evolucion: { type: Array, default: () => [] },
    evolucionModelo: { type: String, default: null },
    volverSolicitud: { type: Object, default: null },
});

const conciliacion = useForm({ motivo: "", referencia: "", confirmacion_revision: false });
const seccionActiva = ref(null);
const indiceScore = ref(0);
const tarjetaOrigen = ref(null);
const posicionGuardada = ref(0);
const anuncioNavegacion = ref("");
const sectionCardsRef = ref(null);

watch(
    () => props.consulta?.id,
    () => {
        seccionActiva.value = null;
        indiceScore.value = 0;
        tarjetaOrigen.value = null;
        posicionGuardada.value = 0;
        anuncioNavegacion.value = "";
        conciliacion.reset();
        conciliacion.clearErrors();
    },
);

const nombreCliente = computed(() =>
    [props.consulta?.cliente?.primer_nombre, props.consulta?.cliente?.apellido_paterno, props.consulta?.cliente?.apellido_materno]
        .filter(Boolean)
        .join(" "),
);

const estadoMeta = computed(() => estadoConsulta(props.consulta?.estado_operacion ?? props.consulta?.status));
const procedenciaMeta = computed(() => procedenciaConsulta(props.consulta, props.escenarioQa, props.resultado));
const scoresConEscala = computed(() => normalizarScoresConFallback(props.resultado, props.resumen));

const historialHref = computed(() =>
    !props.puedeVerExpediente ? route("clientes.historial-crediticio.index") : props.volverSolicitud
        ? route("clientes.historial-crediticio.show", {
              cliente: props.consulta.cliente.id,
              solicitud: props.volverSolicitud.id,
          })
        : route("clientes.historial-crediticio.show", props.consulta.cliente.id),
);

const itemsSeccionActiva = computed(() => {
    if (!seccionActiva.value) return [];
    const items = props.resultado?.secciones?.[seccionActiva.value];
    return Array.isArray(items) ? items : [];
});

const mostrarTarjetasSecciones = computed(() => {
    if (!props.resultado) return false;
    if (
        ["preparada", "enviando", "incierta", "cancelada", "conciliada_sin_resultado", "error"].includes(
            props.consulta?.estado_operacion,
        )
    ) {
        return false;
    }
    if (props.resultado.estado === "error") return false;
    if (props.resultado.estado === "formato_desconocido") {
        return Object.keys(props.resultado.secciones ?? {}).length > 0;
    }
    return true;
});

const responsable = (evento) =>
    evento.automatico
        ? evento.actor?.name
            ? `Sistema · solicitado por ${evento.actor.name}`
            : "Sistema"
        : (evento.actor?.name ?? "Usuario no disponible");

function abrirSeccion(clave) {
    posicionGuardada.value = typeof window !== "undefined" ? window.scrollY : 0;
    tarjetaOrigen.value = clave;
    seccionActiva.value = clave;
    anuncioNavegacion.value = `Sección abierta: ${SECCIONES_CATALOGO[clave]?.titulo ?? clave}.`;
}

async function volverAlResumen() {
    const origen = tarjetaOrigen.value;
    const scrollY = posicionGuardada.value;
    seccionActiva.value = null;
    anuncioNavegacion.value = "Regresaste al resumen del reporte SIC.";
    await nextTick();
    if (typeof window !== "undefined") {
        window.scrollTo?.({ top: scrollY, behavior: "auto" });
    }
    await nextTick();
    if (origen) {
        sectionCardsRef.value?.enfocarTarjeta(origen);
    }
}

let timer;
watch(
    () => props.consulta?.estado_operacion,
    (value) => {
        clearInterval(timer);
        if (["preparada", "enviando"].includes(value)) {
            timer = setInterval(
                () =>
                    router.reload({
                        only: [
                            "consulta",
                            "escenarioQa",
                            "resultado",
                            "resumen",
                            "eventos",
                            "evolucion",
                            "evolucionModelo",
                            "puedeVerExpediente",
                            "puedeConciliar",
                        ],
                        preserveScroll: true,
                    }),
                5000,
            );
        }
    },
    { immediate: true },
);
onUnmounted(() => clearInterval(timer));
</script>

<template>
    <AppLayout :title="`Consulta SIC #${consulta.id}`">
        <template #card-header>
            <PageHeader
                eyebrow="Operación · Consultas SIC"
                :title="`Consulta #${consulta.id}`"
                :description="`${nombreCliente}${consulta.servicio ? ` · ${consulta.servicio}` : ''}`"
            >
                <template #actions>
                    <Link
                        v-if="volverSolicitud"
                        :href="volverSolicitud.url"
                        class="text-primary underline"
                    >
                        Volver a {{ volverSolicitud.folio }}
                    </Link>
                    <Link
                        v-if="puedeVerExpediente"
                        :href="route('clientes.expediente.show', consulta.cliente.id)"
                        class="text-primary underline"
                    >
                        Expediente del cliente
                    </Link>
                    <Link :href="historialHref" class="k-action-link">
                        {{ puedeVerExpediente ? "Volver al historial" : "Volver a consultas SIC" }}
                    </Link>
                </template>
            </PageHeader>
        </template>

        <template #card-content>
            <div class="k-sic-layout space-y-6 p-4 md:p-6">
                <p class="sr-only" role="status" aria-live="polite">{{ anuncioNavegacion }}</p>

                <section class="k-surface k-sic-meta-strip" aria-label="Resumen de estado y procedencia">
                    <div class="k-sic-meta-tags">
                        <Tag
                            :value="estadoMeta.etiqueta"
                            :severity="estadoMeta.severidad"
                            :icon="estadoMeta.icono"
                            data-testid="sic-estado-tag"
                        />
                        <Tag
                            :value="procedenciaMeta.etiqueta"
                            :severity="procedenciaMeta.severidad"
                            :icon="procedenciaMeta.icono"
                            data-testid="sic-procedencia-tag"
                        />
                        <Tag
                            v-if="escenarioQa"
                            :value="`Escenario · ${escenarioQa.nombre}`"
                            severity="warn"
                            icon="pi pi-tag"
                        />
                    </div>

                    <dl class="k-sic-meta-facts">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Fecha de consulta</dt>
                            <dd class="k-financial mt-0.5 text-sm font-semibold" data-testid="sic-fecha">
                                {{ formatearFechaHora(consulta.fecha_consulta) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Servicio</dt>
                            <dd class="mt-0.5 text-sm font-semibold">
                                {{ consulta.servicio ?? "Servicio no informado" }}
                            </dd>
                        </div>
                        <div v-if="resultado?.folio" class="min-w-0">
                            <dt class="text-xs text-muted-color">Folio del proveedor</dt>
                            <dd class="k-financial mt-0.5 break-all text-sm font-semibold">
                                {{ resultado.folio }}
                            </dd>
                        </div>
                        <div v-if="consulta.sucursal?.nombre" class="min-w-0">
                            <dt class="text-xs text-muted-color">Sucursal original</dt>
                            <dd class="mt-0.5 text-sm font-semibold">
                                {{ consulta.sucursal.nombre }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <div class="space-y-3">
                    <Message v-if="!consulta.ambiente" severity="warn" :closable="false">
                        Este registro se conserva para consulta histórica. Su procedencia no acredita
                        un requisito de aprobación.
                    </Message>
                    <Message v-if="escenarioQa" severity="warn" :closable="false" data-testid="sic-aviso-sintetico">
                        Escenario sintético QA: {{ escenarioQa.nombre }} · versión {{ escenarioQa.version }}.
                        {{
                            escenarioQa.procedencia === "simulacion_interna"
                                ? "Simulación interna, sin petición a CDC."
                                : "Respuesta de CDC sandbox para el caso publicado."
                        }}
                        Este resultado no describe al cliente del expediente.
                    </Message>
                    <Message v-if="resultado?.demostrativo && !escenarioQa" severity="warn" :closable="false">
                        Resultado demostrativo. No acredita un requisito SIC para aprobación.
                    </Message>
                </div>

                <ReportePm v-if="resultado?.pm" :key="consulta.id" :resultado="resultado" :evolucion="evolucion" />
                <SicSectionDetail
                    v-else-if="seccionActiva"
                    :seccion="seccionActiva"
                    :items="itemsSeccionActiva"
                    :resumen="resumen"
                    @volver="volverAlResumen"
                />

                <template v-else>
                    <SicScoreGauge
                        v-model:indice-seleccionado="indiceScore"
                        :scores="scoresConEscala"
                        :estado-resultado="resultado?.estado ?? null"
                        :estado-operacion="consulta.estado_operacion"
                        :categoria-error="resultado?.categoria_error ?? null"
                        :demostrativo="Boolean(resultado?.demostrativo)"
                        :ambiente="consulta.ambiente"
                        :escenario-qa="escenarioQa"
                        :razones-generales="resultado?.razones ?? []"
                        :consulta-id="consulta.id"
                    />

                    <form
                        v-if="puedeConciliar"
                        class="k-surface space-y-4 p-5"
                        @submit.prevent="conciliacion.post(route('consultas-sic.conciliar', consulta.id))"
                    >
                        <h2 class="text-lg font-semibold">Conciliar intento incierto</h2>
                        <p class="text-sm text-muted-color">
                            Revisa el intento con Círculo de Crédito antes de cerrarlo. Esta acción
                            conserva el intento sin acreditar un score y permite preparar una consulta
                            nueva.
                        </p>
                        <div>
                            <label for="sic-conciliar-referencia" class="mb-1 block font-semibold">
                                Referencia de revisión con el proveedor *
                            </label>
                            <InputText
                                id="sic-conciliar-referencia"
                                v-model="conciliacion.referencia"
                                maxlength="100"
                                fluid
                            />
                        </div>
                        <div>
                            <label for="sic-conciliar-motivo" class="mb-1 block font-semibold">
                                Motivo y resultado de la revisión *
                            </label>
                            <Textarea
                                id="sic-conciliar-motivo"
                                v-model="conciliacion.motivo"
                                minlength="20"
                                maxlength="1000"
                                rows="3"
                                fluid
                            />
                        </div>
                        <label class="flex items-start gap-3">
                            <Checkbox v-model="conciliacion.confirmacion_revision" binary />
                            <span class="text-sm">
                                {{
                                    escenarioQa?.procedencia === "simulacion_interna"
                                        ? "Revisé el intento sintético y no hay un resultado acreditable."
                                        : "Revisé el intento con el proveedor y no hay un resultado acreditable."
                                }}
                                No incluyo credenciales en esta captura.
                            </span>
                        </label>
                        <Message
                            v-for="(message, key) in conciliacion.errors"
                            :key="key"
                            severity="error"
                            :closable="false"
                        >
                            {{ message }}
                        </Message>
                        <Button
                            label="Cerrar intento sin resultado"
                            type="submit"
                            :disabled="!conciliacion.confirmacion_revision"
                            :loading="conciliacion.processing"
                        />
                    </form>

                    <SicSectionCards
                        v-if="mostrarTarjetasSecciones"
                        ref="sectionCardsRef"
                        :secciones="resultado?.secciones ?? {}"
                        :secciones-estado="resumen?.secciones_estado ?? {}"
                        :resumen="resumen"
                        @abrir="abrirSeccion"
                    />

                    <SerieFinanciera
                        v-if="evolucion.length > 1"
                        :titulo="evolucionModelo ? `Evolución del modelo · ${evolucionModelo}` : 'Evolución del mismo modelo'"
                        descripcion="Consultas del mismo servicio, modelo y ambiente. No es una evaluación automática de riesgo."
                        :filas="evolucion"
                        :series="[{ clave: 'score', nombre: 'Score informado' }]"
                        :moneda="false"
                    />

                    <ResumenSic :key="consulta.id" :resumen="resumen" :ocultar-conteos="mostrarTarjetasSecciones" />

                    <section class="k-surface p-5" aria-labelledby="sic-actividad-heading">
                        <h2 id="sic-actividad-heading" class="mb-3 text-base font-semibold">
                            Actividad de la consulta
                        </h2>
                        <ol class="space-y-3">
                            <li
                                v-for="e in eventos"
                                :key="e.id"
                                class="flex flex-wrap justify-between gap-2 text-sm"
                            >
                                <span>{{ estadoConsulta(e.estado).etiqueta }} · {{ responsable(e) }}</span>
                                <span class="k-financial text-muted-color">
                                    {{ formatearFechaHora(e.created_at) }}
                                </span>
                            </li>
                        </ol>
                        <p v-if="!eventos.length" class="text-sm text-muted-color">
                            Este histórico no conserva eventos operativos del adaptador nuevo.
                        </p>
                    </section>
                </template>
            </div>
        </template>
    </AppLayout>
</template>
