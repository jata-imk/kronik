<script setup>
import { computed, ref } from "vue";

let sequence = 0;

const props = defineProps({
    state: { type: Object, required: true },
    editing: Boolean,
    canManage: Boolean,
    canTest: Boolean,
    canEnable: Boolean,
    canCheck: Boolean,
    processing: Boolean,
});

const emit = defineEmits(["edit", "toggle", "test"]);

const uid = ++sequence;
const titleId = `canal-stepper-titulo-${uid}`;
const stepsId = `canal-stepper-pasos-${uid}`;
const expanded = ref(false);

const statusMeta = {
    completed: { label: "Completado", icon: "pi pi-check" },
    current: { label: "Actual", icon: null },
    blocked: { label: "En espera", icon: "pi pi-lock" },
    pending: { label: "Pendiente", icon: null },
};

const fallbackSteps = computed(() => {
    const configured = !!props.state.configured;
    const approved = !!props.state.approved;
    const teamEnabled = !!props.state.team_enabled;
    const deliveryEnabled = !!props.state.environment_enabled;
    const currentKey = !configured
        ? "connection"
        : !approved
          ? "approval"
          : !teamEnabled
            ? "team"
            : "delivery";
    return [
        {
            key: "connection",
            title: "Conexión",
            icon: "pi pi-link",
            status: configured
                ? "completed"
                : props.state.channel === "sms"
                  ? "blocked"
                  : "current",
            current: currentKey === "connection",
            detail: configured ? "Servicio listo" : "Conexión pendiente",
        },
        {
            key: "approval",
            title: "Aprobación",
            icon: "pi pi-verified",
            status: approved
                ? "completed"
                : currentKey === "approval"
                  ? "current"
                  : "pending",
            current: currentKey === "approval",
            detail: approved ? "Aprobado" : "Falta aprobación",
        },
        {
            key: "team",
            title: "Activación",
            icon: "pi pi-power-off",
            status: teamEnabled
                ? "completed"
                : currentKey === "team"
                  ? "current"
                  : "pending",
            current: currentKey === "team",
            detail: teamEnabled
                ? "Activo en este equipo"
                : "Desactivado en este equipo",
        },
        {
            key: "delivery",
            title: "Envíos",
            icon: "pi pi-send",
            status: deliveryEnabled
                ? "completed"
                : currentKey === "delivery"
                  ? "blocked"
                  : "pending",
            current: currentKey === "delivery",
            detail: deliveryEnabled
                ? "Envíos permitidos"
                : "Envíos desactivados",
        },
    ];
});

const steps = computed(() =>
    Array.isArray(props.state.steps) && props.state.steps.length
        ? props.state.steps
        : fallbackSteps.value,
);

const isReady = computed(() =>
    typeof props.state.ready === "boolean"
        ? props.state.ready
        : steps.value.every((step) => step.status === "completed"),
);

const currentIndex = computed(() =>
    Math.max(
        0,
        steps.value.findIndex((step) => step.current),
    ),
);

const currentStep = computed(() => steps.value[currentIndex.value] ?? null);

const currentStepKey = computed(
    () => props.state.current_step ?? currentStep.value?.key ?? "connection",
);

const headline = computed(() => {
    if (props.state.headline) return props.state.headline;
    if (isReady.value) return "Canal listo para enviar avisos";
    return props.state.status || "Preparación pendiente";
});

const summary = computed(() => {
    if (props.state.summary) return props.state.summary;
    if (isReady.value)
        return "La preparación del canal está completa. Cada aviso también requiere una regla activa y la autorización del cliente.";
    return (props.state.blockers ?? [])[0] || "";
});

const primaryAction = computed(() => {
    if (props.editing) return null;
    if (isReady.value) {
        return props.canTest
            ? {
                  label: "Ir a Pruebas",
                  icon: "pi pi-play",
                  event: "test",
                  severity: "secondary",
                  outlined: true,
                  loading: false,
              }
            : null;
    }
    if (currentStepKey.value === "connection") {
        if (!props.canManage) return null;
        if (props.state.channel === "sms" && props.state.approved) return null;
        return {
            label: "Configurar canal",
            icon: "pi pi-sliders-h",
            event: "edit",
            severity: undefined,
            outlined: false,
            loading: false,
        };
    }
    if (currentStepKey.value === "approval") {
        return props.canManage
            ? {
                  label: "Configurar canal",
                  icon: "pi pi-sliders-h",
                  event: "edit",
                  severity: undefined,
                  outlined: false,
                  loading: false,
              }
            : null;
    }
    if (currentStepKey.value === "team") {
        if (!props.canManage) return null;
        if (props.canEnable) {
            return {
                label: "Activar canal en este equipo",
                icon: "pi pi-power-off",
                event: "toggle",
                severity: undefined,
                outlined: false,
                loading: props.processing,
            };
        }
        return {
            label: "Configurar canal",
            icon: "pi pi-sliders-h",
            event: "edit",
            severity: undefined,
            outlined: false,
            loading: false,
        };
    }
    if (currentStepKey.value === "delivery") {
        return props.canTest && props.canCheck
            ? {
                  label: "Comprobar conexión",
                  icon: "pi pi-link",
                  event: "test",
                  severity: "secondary",
                  outlined: true,
                  loading: false,
              }
            : null;
    }
    return null;
});

const summaryState = computed(() =>
    isReady.value ? "completed" : (currentStep.value?.status ?? "current"),
);

const stepIcon = (step) => statusMeta[step.status]?.icon ?? step.icon;
const stepStatusText = (step) => statusMeta[step.status]?.label ?? step.status;
const runAction = () => {
    if (primaryAction.value) emit(primaryAction.value.event);
};
</script>

<template>
    <div class="k-canal-contenedor">
        <nav
            class="k-canal-stepper"
            :aria-labelledby="titleId"
            :data-expandido="expanded ? 'true' : 'false'"
        >
            <h4 :id="titleId" class="sr-only">
                Preparación del canal {{ state.label }}
            </h4>

            <div class="k-canal-resumen" :data-estado="summaryState">
                <span class="k-canal-resumen-marca" aria-hidden="true">
                    <i
                        :class="
                            isReady
                                ? 'pi pi-check'
                                : currentStep
                                  ? stepIcon(currentStep)
                                  : 'pi pi-circle'
                        "
                    />
                </span>
                <div class="k-canal-resumen-copia">
                    <p class="k-canal-kicker">
                        {{
                            isReady
                                ? `${steps.length} de ${steps.length} pasos completos`
                                : `Paso ${currentIndex + 1} de ${steps.length} · ${currentStep?.title}`
                        }}
                    </p>
                    <p class="k-canal-estado">{{ headline }}</p>
                    <p v-if="summary" class="k-canal-resumen-detalle">
                        {{ summary }}
                    </p>
                </div>
                <div v-if="primaryAction" class="k-canal-accion">
                    <span class="k-canal-siguiente-label">
                        <i class="pi pi-bolt" aria-hidden="true" />Siguiente paso
                    </span>
                    <Button
                        type="button"
                        size="small"
                        :label="primaryAction.label"
                        :icon="primaryAction.icon"
                        :severity="primaryAction.severity"
                        :outlined="primaryAction.outlined"
                        :loading="primaryAction.loading"
                        @click="runAction"
                    />
                </div>
            </div>

            <button
                type="button"
                class="k-canal-toggle"
                :aria-expanded="expanded ? 'true' : 'false'"
                :aria-controls="stepsId"
                @click="expanded = !expanded"
            >
                <span class="k-canal-mini" aria-hidden="true">
                    <span
                        v-for="step in steps"
                        :key="step.key"
                        :data-estado="step.status"
                        :data-actual="step.current ? 'true' : 'false'"
                    />
                </span>
                <span class="k-canal-toggle-texto">
                    {{
                        expanded
                            ? "Ocultar pasos"
                            : `Ver los ${steps.length} pasos`
                    }}
                </span>
                <i
                    :class="
                        expanded ? 'pi pi-chevron-up' : 'pi pi-chevron-down'
                    "
                    aria-hidden="true"
                />
            </button>

            <ol
                :id="stepsId"
                class="k-canal-pasos"
                :aria-label="`Pasos de preparación para ${state.label}`"
            >
                <li
                    v-for="(step, i) in steps"
                    :key="step.key"
                    class="k-canal-paso"
                    :data-estado="step.status"
                    :data-actual="step.current ? 'true' : 'false'"
                >
                    <div
                        class="k-canal-paso-cuerpo"
                        :aria-current="step.current ? 'step' : undefined"
                    >
                        <span class="k-canal-marca" aria-hidden="true">
                            <i :class="stepIcon(step)" />
                        </span>
                        <span class="k-canal-paso-texto">
                            <span class="sr-only"
                                >Paso {{ i + 1 }} de {{ steps.length }}:</span
                            >
                            <span class="k-canal-paso-titulo">{{
                                step.title
                            }}</span>
                            <span class="k-canal-paso-estado">
                                <span class="sr-only">, </span
                                >{{ stepStatusText(step) }}
                                <span
                                    v-if="
                                        step.current &&
                                        step.status !== 'current'
                                    "
                                    class="sr-only"
                                    >, paso actual</span
                                >
                            </span>
                            <span
                                v-if="step.detail"
                                class="k-canal-paso-detalle"
                            >
                                <span class="sr-only">. </span
                                >{{ step.detail }}
                            </span>
                        </span>
                    </div>
                </li>
            </ol>

            <p
                v-if="!canManage && !editing"
                class="text-xs text-surface-500 dark:text-surface-400"
            >
                Solo tienes permiso de consulta para este canal.
            </p>
        </nav>
    </div>
</template>

<style scoped>
.k-canal-contenedor {
    container: canal-stepper / inline-size;
    width: 100%;
    min-width: 0;
}

.k-canal-stepper {
    --r-ok: var(--p-green-700, #15803d);
    --r-warn: var(--p-amber-700, #b45309);
    --r-neutral: var(--p-surface-500, #64748b);
    --r-line: var(--p-surface-300, #cbd5e1);
    display: grid;
    gap: 1rem;
    padding: 1rem 1.125rem;
    border: 1px solid var(--k-line, var(--p-surface-200, #e2e8f0));
    border-radius: 0.75rem;
    background: var(--p-content-background, #fff);
    color: var(--k-ink, inherit);
}

.app-dark .k-canal-stepper {
    --r-ok: var(--p-green-300, #86efac);
    --r-warn: var(--p-amber-300, #fcd34d);
    --r-neutral: var(--p-surface-400, #94a3b8);
    --r-line: var(--p-surface-600, #475569);
    border-color: var(--p-surface-700, #334155);
}

.k-canal-resumen {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 0.6rem 0.75rem;
    align-items: start;
}

.k-canal-resumen-marca {
    display: grid;
    place-items: center;
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
    font-size: 0.85rem;
}

.k-canal-resumen[data-estado="blocked"] .k-canal-resumen-marca {
    background: color-mix(in srgb, var(--r-warn), transparent 85%);
    color: var(--r-warn);
    box-shadow: inset 0 0 0 2px var(--r-warn);
}

.k-canal-resumen[data-estado="completed"] .k-canal-resumen-marca {
    background: color-mix(in srgb, var(--r-ok), transparent 86%);
    color: var(--r-ok);
    box-shadow: inset 0 0 0 2px var(--r-ok);
}

.k-canal-resumen-copia {
    min-width: 0;
}

.k-canal-kicker {
    color: var(--k-brand, var(--p-primary-color));
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.k-canal-estado {
    margin-top: 0.1rem;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.k-canal-resumen-detalle {
    margin-top: 0.25rem;
    color: var(--k-muted, var(--p-surface-600, #475569));
    font-size: 0.85rem;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.app-dark .k-canal-resumen-detalle {
    color: var(--p-surface-300, #cbd5e1);
}

.k-canal-accion {
    grid-column: 1 / -1;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.65rem;
}

.k-canal-siguiente-label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.5rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-primary-color), transparent 88%);
    color: var(--k-brand, var(--p-primary-color));
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.k-canal-siguiente-label i {
    font-size: 0.65rem;
}

/* Mobile-first collapsible vertical list */
.k-canal-toggle {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    width: 100%;
    min-height: 44px;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--k-line, var(--p-surface-300, #cbd5e1));
    border-radius: var(--k-radius-control, 0.5rem);
    background: var(--k-canvas, transparent);
    color: inherit;
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
}

.app-dark .k-canal-toggle {
    border-color: var(--p-surface-700, #334155);
}

.k-canal-toggle:focus-visible {
    outline: 2px solid var(--p-primary-color);
    outline-offset: 2px;
}

.k-canal-toggle-texto {
    flex: 1;
    text-align: left;
}

.k-canal-mini {
    display: inline-flex;
    gap: 3px;
}

.k-canal-mini span {
    width: 12px;
    height: 6px;
    border-radius: 999px;
    background: var(--r-line);
}

.k-canal-mini span[data-estado="completed"] {
    background: var(--r-ok);
}

.k-canal-mini span[data-estado="blocked"] {
    background: var(--r-warn);
}

.k-canal-mini span[data-actual="true"][data-estado="current"] {
    background: var(--p-primary-color);
}

.k-canal-mini span[data-actual="true"] {
    width: 20px;
}

.k-canal-stepper[data-expandido="false"] .k-canal-pasos {
    display: none;
}

.k-canal-pasos {
    display: grid;
    margin: 0;
    padding: 0;
    list-style: none;
}

.k-canal-paso {
    position: relative;
    min-width: 0;
}

.k-canal-paso + .k-canal-paso::before {
    content: "";
    position: absolute;
    top: -0.35rem;
    left: calc(0.5rem + 0.875rem - 1px);
    width: 2px;
    height: 0.7rem;
    background: var(--r-line);
}

.k-canal-paso[data-estado="completed"] + .k-canal-paso::before {
    background: var(--r-ok);
}

.k-canal-paso-cuerpo {
    display: flex;
    gap: 0.65rem;
    align-items: center;
    width: 100%;
    min-height: 44px;
    padding: 0.35rem 0.5rem;
    text-align: left;
}

.k-canal-marca {
    display: grid;
    flex: 0 0 auto;
    place-items: center;
    width: 1.75rem;
    height: 1.75rem;
    border: 2px solid var(--r-line);
    border-radius: 999px;
    background: var(--p-content-background, #fff);
    color: var(--r-neutral);
    font-size: 0.75rem;
}

.k-canal-paso[data-estado="completed"] .k-canal-marca {
    border-color: var(--r-ok);
    background: color-mix(in srgb, var(--r-ok), transparent 88%);
    color: var(--r-ok);
}

.k-canal-paso[data-estado="blocked"] .k-canal-marca {
    border-color: var(--r-warn);
    background: color-mix(in srgb, var(--r-warn), transparent 88%);
    color: var(--r-warn);
}

.k-canal-paso[data-actual="true"][data-estado="current"] .k-canal-marca {
    border-color: var(--p-primary-color);
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
}

.k-canal-paso[data-actual="true"] .k-canal-marca {
    box-shadow: 0 0 0 3px color-mix(in srgb, currentColor, transparent 80%);
}

.k-canal-paso-texto {
    display: grid;
    gap: 0.1rem;
    min-width: 0;
}

.k-canal-paso-titulo {
    font-size: 0.85rem;
    font-weight: 600;
    line-height: 1.2;
}

.k-canal-paso[data-actual="true"] .k-canal-paso-titulo {
    font-weight: 700;
}

.k-canal-paso[data-actual="true"][data-estado="current"] .k-canal-paso-titulo {
    color: var(--k-brand, var(--p-primary-color));
}

.k-canal-paso[data-estado="pending"]:not([data-actual="true"])
    .k-canal-paso-titulo {
    color: var(--k-muted, var(--p-surface-500, #64748b));
    font-weight: 500;
}

.k-canal-paso-estado {
    color: var(--r-neutral);
    font-size: 0.72rem;
    font-weight: 600;
}

.k-canal-paso[data-estado="completed"] .k-canal-paso-estado {
    color: var(--r-ok);
}

.k-canal-paso[data-estado="blocked"] .k-canal-paso-estado {
    color: var(--r-warn);
}

.k-canal-paso[data-actual="true"][data-estado="current"] .k-canal-paso-estado {
    color: var(--k-brand, var(--p-primary-color));
}

.k-canal-paso-detalle {
    color: var(--k-muted, var(--p-surface-500, #64748b));
    font-size: 0.75rem;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.app-dark .k-canal-paso-detalle {
    color: var(--p-surface-400, #94a3b8);
}

/* Tablet and desktop: 4 horizontal steps with connectors and concise detail */
@container canal-stepper (min-width: 36rem) {
    .k-canal-resumen {
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
    }

    .k-canal-resumen-marca {
        display: none;
    }

    .k-canal-accion {
        grid-column: 2;
        grid-row: 1;
        flex-direction: column;
        align-items: flex-end;
        gap: 0.35rem;
    }

    .k-canal-toggle {
        display: none;
    }

    .k-canal-stepper[data-expandido] .k-canal-pasos {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.25rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--k-line, var(--p-surface-200, #e2e8f0));
    }

    .app-dark .k-canal-stepper[data-expandido] .k-canal-pasos {
        border-top-color: var(--p-surface-700, #334155);
    }

    .k-canal-paso + .k-canal-paso::before {
        top: calc(0.6rem + 1rem - 1px);
        left: calc(-50% + 1.3rem);
        width: calc(100% - 2.6rem);
        height: 2px;
    }

    .k-canal-paso-cuerpo {
        flex-direction: column;
        gap: 0.4rem;
        padding: 0.6rem 0.25rem 0.25rem;
        text-align: center;
    }

    .k-canal-marca {
        width: 2rem;
        height: 2rem;
        font-size: 0.85rem;
    }

    .k-canal-paso-texto {
        justify-items: center;
    }
}

@media (prefers-reduced-motion: no-preference) {
    .k-canal-toggle {
        transition: background-color 0.15s ease;
    }
}
</style>
