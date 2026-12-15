<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { ERRORES_OPERACION } from "@/Utils/sicPresentacion";

const props = defineProps({
    scores: { type: Array, default: () => [] },
    estadoResultado: { type: String, default: null },
    estadoOperacion: { type: String, default: null },
    categoriaError: { type: String, default: null },
    demostrativo: { type: Boolean, default: false },
    ambiente: { type: String, default: null },
    escenarioQa: { type: Object, default: null },
    razonesGenerales: { type: Array, default: () => [] },
    consultaId: { type: [Number, String], default: null },
    indiceSeleccionado: { type: Number, default: null },
});

const emit = defineEmits(["update:indiceSeleccionado"]);

const indiceLocal = ref(0);
const listoParaAnimar = ref(false);

const indiceActivo = computed({
    get: () => {
        const valor = props.indiceSeleccionado ?? indiceLocal.value;
        if (!props.scores.length) return 0;
        return valor >= 0 && valor < props.scores.length ? valor : 0;
    },
    set: (valor) => {
        indiceLocal.value = valor;
        emit("update:indiceSeleccionado", valor);
    },
});

watch(
    () => [props.consultaId, props.scores.length],
    () => {
        indiceLocal.value = 0;
    },
);

onMounted(() => {
    const reducido = window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;
    if (reducido) {
        listoParaAnimar.value = true;
        return;
    }
    requestAnimationFrame(() => {
        listoParaAnimar.value = true;
    });
});

const scoreActivo = computed(() => props.scores[indiceActivo.value] ?? props.scores[0] ?? null);

const estadoEspecial = computed(() => {
    if (props.estadoOperacion === "incierta") {
        return {
            tipo: "incierta",
            severidad: "warn",
            icono: "pi pi-question-circle",
            titulo: "Resultado incierto",
            descripcion:
                "No se pudo confirmar la respuesta del intento. No se reenviará automáticamente; solicita conciliación documentada antes de emitir una nueva consulta.",
        };
    }
    if (props.estadoOperacion === "conciliada_sin_resultado") {
        return {
            tipo: "conciliada",
            severidad: "secondary",
            icono: "pi pi-info-circle",
            titulo: "Conciliada sin resultado acreditable",
            descripcion:
                "Este intento incierto se cerró tras revisión con el proveedor. Conserva su historia y no acredita score para originación.",
        };
    }
    if (["preparada", "enviando"].includes(props.estadoOperacion)) {
        return {
            tipo: "proceso",
            severidad: "info",
            icono: "pi pi-clock",
            titulo: "Consulta en proceso",
            descripcion:
                "El intento sigue en ejecución y esta vista actualizará el resultado almacenado cuando concluya.",
        };
    }
    if (["error", "cancelada"].includes(props.estadoOperacion)) {
        return {
            tipo: "error",
            severidad: "danger",
            icono: "pi pi-times-circle",
            titulo: props.estadoOperacion === "cancelada" ? "Consulta cancelada" : "Error en el resultado",
            descripcion:
                props.estadoOperacion === "cancelada"
                    ? "El envío se canceló antes de contactar al proveedor porque cambiaron los requisitos."
                    : (ERRORES_OPERACION[props.categoriaError] ??
                      "No se recibió un resultado interpretable. Revisa la evidencia conservada del intento."),
        };
    }
    if (props.estadoResultado === "bloqueado") {
        return {
            tipo: "bloqueado",
            severidad: "danger",
            icono: "pi pi-ban",
            titulo: "Resultado bloqueado · requiere revisión",
            descripcion:
                "La respuesta reportó una condición bloqueante (por ejemplo, razón E2). No acredita el requisito SIC para aprobación.",
        };
    }
    if (props.estadoResultado === "sin_score") {
        return {
            tipo: "sin_score",
            severidad: "info",
            icono: "pi pi-minus-circle",
            titulo: "Sin score positivo utilizable",
            descripcion:
                "La respuesta no contiene un puntaje positivo utilizable (por ejemplo, sin historial o puntaje 0 sin bloqueo). Revisa las razones y la política de originación.",
        };
    }
    if (!props.estadoResultado || props.estadoResultado === "formato_desconocido") {
        return {
            tipo: "formato_desconocido",
            severidad: "secondary",
            icono: "pi pi-file",
            titulo: "Sin resultado interpretable",
            descripcion:
                "No hay un score interpretable en este registro. La evidencia original se conserva intacta y no se inventan valores.",
        };
    }
    return null;
});

const usaMedidor = computed(() => {
    if (estadoEspecial.value || !scoreActivo.value || !props.ambiente) return false;
    return Boolean(scoreActivo.value.escala?.documentada && scoreActivo.value.escala?.medidor);
});

// Semicircle geometry: center (130, 134), radius 102, 180 degrees from left (28, 134) to right (232, 134).
const RADIO = 102;
const LONGITUD_ARCO = Math.PI * RADIO;
const RUTA_ARCO = "M 28 134 A 102 102 0 0 1 232 134";

const proporcion = computed(() => {
    if (!usaMedidor.value || !scoreActivo.value) return 0;
    const min = Number(scoreActivo.value.escala.minimo);
    const max = Number(scoreActivo.value.escala.maximo);
    const val = Number(scoreActivo.value.valor);
    if (!Number.isFinite(min) || !Number.isFinite(max) || max <= min || !Number.isFinite(val)) return 0;
    return Math.min(1, Math.max(0, (val - min) / (max - min)));
});

const dashOffset = computed(() => {
    const ratio = listoParaAnimar.value ? proporcion.value : 0;
    return LONGITUD_ARCO * (1 - ratio);
});

const puntoIndicador = computed(() => {
    const ratio = listoParaAnimar.value ? proporcion.value : 0;
    const angulo = Math.PI * (1 - ratio);
    return {
        x: (130 + RADIO * Math.cos(angulo)).toFixed(2),
        y: (134 - RADIO * Math.sin(angulo)).toFixed(2),
    };
});

const bandasDocumentadas = computed(() => {
    if (!usaMedidor.value) return [];
    const bandas = scoreActivo.value?.escala?.bandas;
    if (!Array.isArray(bandas) || !bandas.length) return [];
    const min = Number(scoreActivo.value.escala.minimo);
    const max = Number(scoreActivo.value.escala.maximo);
    const rango = max - min;
    if (rango <= 0) return [];
    return bandas.map((banda) => {
        const inicio = Math.min(1, Math.max(0, (Number(banda.desde) - min) / rango));
        const fin = Math.min(1, Math.max(0, (Number(banda.hasta) - min) / rango));
        const largo = Math.max(0, (fin - inicio) * LONGITUD_ARCO);
        return {
            ...banda,
            dashArray: `${largo.toFixed(2)} ${LONGITUD_ARCO.toFixed(2)}`,
            dashOffset: (-inicio * LONGITUD_ARCO).toFixed(2),
        };
    });
});

const notaOrigenScore = computed(() => {
    if (props.escenarioQa) {
        return "Valor del escenario sintético QA; no describe al cliente del expediente.";
    }
    if (props.demostrativo || !props.ambiente) {
        return "Valor conservado en el registro almacenado.";
    }
    return "Valor informado por Círculo de Crédito en evidencia almacenada.";
});

const razonesVisibles = computed(() => {
    if (estadoEspecial.value) {
        const combinadas = [
            ...(Array.isArray(props.razonesGenerales) ? props.razonesGenerales : []),
            ...props.scores.flatMap((s) => (Array.isArray(s?.razones) ? s.razones : [])),
        ].filter((v) => typeof v === "string" && v.trim() !== "");
        return [...new Set(combinadas)];
    }
    if (props.scores.length > 1) {
        return Array.isArray(scoreActivo.value?.razones) ? scoreActivo.value.razones : [];
    }
    if (scoreActivo.value?.razones?.length) return scoreActivo.value.razones;
    return props.razonesGenerales ?? [];
});

const textoAccesibleMedidor = computed(() => {
    if (!scoreActivo.value || !usaMedidor.value) return "";
    const { minimo, maximo } = scoreActivo.value.escala;
    return `${scoreActivo.value.valor} puntos en escala documentada de ${minimo} a ${maximo} para ${scoreActivo.value.modelo}`;
});
</script>

<template>
    <section class="k-surface k-sic-score-panel" aria-labelledby="sic-score-heading">
        <div class="k-sic-score-head">
            <div class="min-w-0">
                <p class="k-eyebrow">Evaluación del proveedor</p>
                <h2 id="sic-score-heading" class="mt-1 text-lg font-bold">
                    {{ estadoEspecial ? estadoEspecial.titulo : (scoreActivo?.modelo ?? "Score reportado") }}
                </h2>
            </div>

            <div
                v-if="!estadoEspecial && scores.length > 1"
                class="k-sic-score-selector"
                role="group"
                aria-label="Seleccionar modelo de score"
            >
                <button
                    v-for="(item, idx) in scores"
                    :key="`${item.modelo}-${idx}`"
                    type="button"
                    class="k-sic-selector-btn"
                    :aria-pressed="indiceActivo === idx ? 'true' : 'false'"
                    @click="indiceActivo = idx"
                >
                    <span class="k-sic-selector-modelo">{{ item.modelo }}</span>
                    <span class="k-financial k-sic-selector-valor">{{ item.valor }}</span>
                </button>
            </div>
        </div>

        <div class="k-sic-score-body" aria-live="polite">
            <div v-if="estadoEspecial" class="k-sic-estado-especial" :data-tipo="estadoEspecial.tipo">
                <span class="k-sic-estado-icono" aria-hidden="true">
                    <i :class="estadoEspecial.icono" />
                </span>
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <Tag :value="estadoEspecial.titulo" :severity="estadoEspecial.severidad" />
                        <span v-if="scoreActivo?.modelo" class="text-sm text-muted-color">
                            Modelo reportado: <strong class="text-color">{{ scoreActivo.modelo }}</strong>
                        </span>
                        <span v-if="scoreActivo?.valor != null" class="k-financial text-sm text-muted-color">
                            Valor registrado: <strong class="text-color">{{ scoreActivo.valor }}</strong>
                        </span>
                    </div>
                    <p class="text-sm leading-relaxed">{{ estadoEspecial.descripcion }}</p>
                    <div v-if="razonesVisibles.length" class="flex flex-wrap items-center gap-2 pt-1">
                        <span class="text-xs font-semibold uppercase tracking-wide text-muted-color">Razones reportadas:</span>
                        <Tag
                            v-for="(razon, idx) in razonesVisibles"
                            :key="`${razon}-${idx}`"
                            :value="razon"
                            :severity="estadoEspecial.tipo === 'bloqueado' ? 'danger' : 'secondary'"
                        />
                    </div>
                </div>
            </div>

            <div v-else-if="usaMedidor && scoreActivo" class="k-sic-gauge-layout">
                <div
                    class="k-sic-gauge-box"
                    role="meter"
                    :aria-label="`Medidor de ${scoreActivo.modelo}`"
                    :aria-valuemin="scoreActivo.escala.minimo"
                    :aria-valuemax="scoreActivo.escala.maximo"
                    :aria-valuenow="Number(scoreActivo.valor)"
                    :aria-valuetext="textoAccesibleMedidor"
                    data-testid="sic-score-gauge"
                >
                    <svg class="k-sic-gauge-svg" viewBox="0 0 260 156" aria-hidden="true">
                        <path
                            :d="RUTA_ARCO"
                            fill="none"
                            class="k-sic-gauge-track"
                            stroke-width="16"
                            stroke-linecap="round"
                        />
                        <path
                            v-for="(banda, idx) in bandasDocumentadas"
                            :key="idx"
                            :d="RUTA_ARCO"
                            fill="none"
                            :stroke="banda.color"
                            stroke-width="16"
                            stroke-linecap="butt"
                            :stroke-dasharray="banda.dashArray"
                            :stroke-dashoffset="banda.dashOffset"
                        />
                        <path
                            :d="RUTA_ARCO"
                            fill="none"
                            class="k-sic-gauge-fill"
                            stroke-width="16"
                            stroke-linecap="round"
                            :stroke-dasharray="LONGITUD_ARCO.toFixed(2)"
                            :stroke-dashoffset="dashOffset.toFixed(2)"
                        />
                        <circle
                            :cx="puntoIndicador.x"
                            :cy="puntoIndicador.y"
                            r="7"
                            class="k-sic-gauge-dot"
                        />
                    </svg>
                    <div class="k-sic-gauge-center">
                        <p class="k-financial k-sic-gauge-value" data-testid="sic-score-value">
                            {{ scoreActivo.valor }}
                        </p>
                        <p class="k-sic-gauge-model" data-testid="sic-score-model">
                            {{ scoreActivo.modelo }}
                        </p>
                    </div>
                    <div class="k-sic-gauge-bounds" aria-hidden="true">
                        <span class="k-financial">{{ scoreActivo.escala.minimo }}</span>
                        <span class="k-financial">{{ scoreActivo.escala.maximo }}</span>
                    </div>
                </div>

                <div class="k-sic-score-details">
                    <div class="flex flex-wrap items-center gap-2">
                        <Tag :value="scoreActivo.escala.etiqueta" severity="info" />
                        <Tag
                            v-if="scores.length > 1"
                            :value="`Modelo ${indiceActivo + 1} de ${scores.length}`"
                            severity="secondary"
                        />
                    </div>
                    <p class="text-sm leading-relaxed">{{ notaOrigenScore }}</p>
                    <p class="text-sm text-muted-color leading-relaxed">
                        {{ scoreActivo.escala.nota }}
                    </p>
                    <div class="pt-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                            Razones informadas
                        </p>
                        <div v-if="razonesVisibles.length" class="mt-2 flex flex-wrap gap-2">
                            <Tag
                                v-for="(razon, idx) in razonesVisibles"
                                :key="`${razon}-${idx}`"
                                :value="razon"
                                severity="secondary"
                            />
                        </div>
                        <p v-else class="mt-1 text-sm text-muted-color">
                            El proveedor no informó códigos de razón para este puntaje.
                        </p>
                    </div>
                </div>
            </div>

            <div v-else-if="scoreActivo" class="k-sic-unknown-layout" data-testid="sic-score-sin-escala">
                <div class="k-sic-unknown-value-box">
                    <span class="k-eyebrow">Valor reportado</span>
                    <p class="k-financial k-sic-unknown-value" data-testid="sic-score-value">
                        {{ scoreActivo.valor }}
                    </p>
                    <p class="text-sm font-semibold" data-testid="sic-score-model">
                        {{ scoreActivo.modelo }}
                    </p>
                </div>
                <div class="k-sic-score-details">
                    <div class="flex flex-wrap items-center gap-2">
                        <Tag :value="scoreActivo.escala?.etiqueta ?? 'Escala no documentada'" severity="secondary" />
                        <Tag
                            v-if="scores.length > 1"
                            :value="`Modelo ${indiceActivo + 1} de ${scores.length}`"
                            severity="secondary"
                        />
                    </div>
                    <p class="text-sm leading-relaxed">{{ notaOrigenScore }}</p>
                    <p class="text-sm text-muted-color leading-relaxed">
                        {{
                            scoreActivo.escala?.nota ??
                            "Escala no documentada para este modelo. Se presenta el valor y el modelo sin medidor ni bandas inventadas."
                        }}
                    </p>
                    <div class="pt-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                            Razones informadas
                        </p>
                        <div v-if="razonesVisibles.length" class="mt-2 flex flex-wrap gap-2">
                            <Tag
                                v-for="(razon, idx) in razonesVisibles"
                                :key="`${razon}-${idx}`"
                                :value="razon"
                                severity="secondary"
                            />
                        </div>
                        <p v-else class="mt-1 text-sm text-muted-color">
                            El proveedor no informó códigos de razón para este puntaje.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
