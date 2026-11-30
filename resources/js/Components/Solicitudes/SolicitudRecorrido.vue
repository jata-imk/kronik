<script setup>
import { Link } from "@inertiajs/vue3";
import { computed, ref } from "vue";

// Module counter instead of useId(): package.json still allows Vue versions before 3.5.
let secuencia = 0;

// Stepper derived on the server (SolicitudRecorridoService); this component only renders it.
const props = defineProps({ recorrido: { type: Object, required: true } });
const emit = defineEmits(["enfocar"]);

const uid = ++secuencia;
const tituloId = `recorrido-titulo-${uid}`;
const pasosId = `recorrido-pasos-${uid}`;
const expandido = ref(false);

// One word per state; color and icon say the same in stages and tracks.
const estados = {
    completada: { texto: "Completada", icono: "pi pi-check" },
    en_curso: { texto: "Actual", icono: null },
    pendiente: { texto: "Pendiente", icono: null },
    devuelta: { texto: "Devuelta", icono: "pi pi-replay" },
    bloqueada: { texto: "Bloqueada", icono: "pi pi-lock" },
    cerrada: { texto: "Cerrada", icono: "pi pi-times" },
    vencida: { texto: "Vencida", icono: "pi pi-calendar-times" },
};
const pistasEstado = {
    cumplido: { texto: "Cumplido", icono: "pi pi-check-circle" },
    pendiente: { texto: "Pendiente", icono: "pi pi-clock" },
    bloqueado: { texto: "Bloqueado", icono: "pi pi-lock" },
    no_aplica: { texto: "No aplica", icono: "pi pi-minus-circle" },
};
const avisos = {
    devolucion: { severity: "warn", icono: "pi pi-replay" },
    bloqueo: { severity: "warn", icono: "pi pi-lock" },
    vencida: { severity: "warn", icono: "pi pi-calendar-times" },
    cierre: { severity: "error", icono: "pi pi-times-circle" },
    info: { severity: "info", icono: "pi pi-info-circle" },
};

const etapas = computed(() => props.recorrido.etapas ?? []);
const indiceActual = computed(() => Math.max(0, etapas.value.findIndex((e) => e.actual)));
const etapaActual = computed(() => etapas.value[indiceActual.value] ?? null);
const actual = computed(() => props.recorrido.actual ?? {});
const aviso = computed(() => (actual.value.aviso ? { ...(avisos[actual.value.aviso.tipo] ?? avisos.info), ...actual.value.aviso } : null));
const pistas = computed(() => props.recorrido.revision?.pistas ?? []);

const marca = (etapa) => estados[etapa.estado]?.icono ?? etapa.icono;
const textoEstado = (etapa) => estados[etapa.estado]?.texto ?? etapa.estado;
const href = (destino) => route(destino.ruta, destino.parametros);
const enfocar = (destino) => emit("enfocar", destino.ancla);
</script>

<template>
    <div class="k-recorrido-contenedor">
        <nav class="k-recorrido" :aria-labelledby="tituloId" :data-expandido="expandido ? 'true' : 'false'">
            <h2 :id="tituloId" class="sr-only">Recorrido de la solicitud</h2>

            <div class="k-recorrido-resumen" :data-estado="etapaActual?.estado">
                <span class="k-recorrido-resumen-marca" aria-hidden="true"><i :class="etapaActual ? marca(etapaActual) : 'pi pi-circle'" /></span>
                <div class="k-recorrido-resumen-copia">
                    <p class="k-recorrido-kicker">Etapa {{ indiceActual + 1 }} de {{ etapas.length }} · {{ etapaActual?.titulo }}</p>
                    <p class="k-recorrido-estado">{{ actual.estado_label }}</p>
                </div>
                <div v-if="actual.accion_principal" class="k-recorrido-accion">
                    <span class="k-recorrido-siguiente-label"><i class="pi pi-bolt" aria-hidden="true" />Siguiente paso</span>
                    <Link v-if="actual.accion_principal.ruta" :href="href(actual.accion_principal)" class="k-recorrido-siguiente">
                        {{ actual.accion_principal.etiqueta }}<i class="pi pi-arrow-right" aria-hidden="true" />
                    </Link>
                    <button v-else type="button" class="k-recorrido-siguiente" @click="enfocar(actual.accion_principal)">
                        {{ actual.accion_principal.etiqueta }}<i class="pi pi-arrow-down" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <Message v-if="aviso" :severity="aviso.severity" size="small" :icon="aviso.icono" class="k-recorrido-aviso" :data-tipo="aviso.tipo">
                {{ aviso.texto }}
                <template v-if="aviso.accion">
                    <Link v-if="aviso.accion.ruta" :href="href(aviso.accion)" class="k-recorrido-enlace">{{ aviso.accion.etiqueta }}</Link>
                    <button v-else type="button" class="k-recorrido-enlace" @click="enfocar(aviso.accion)">{{ aviso.accion.etiqueta }}</button>
                </template>
            </Message>

            <button type="button" class="k-recorrido-toggle" :aria-expanded="expandido ? 'true' : 'false'" :aria-controls="pasosId" @click="expandido = !expandido">
                <span class="k-recorrido-mini" aria-hidden="true"><span v-for="etapa in etapas" :key="etapa.clave" :data-estado="etapa.estado" :data-actual="etapa.actual ? 'true' : 'false'" /></span>
                <span class="k-recorrido-toggle-texto">{{ expandido ? "Ocultar etapas" : `Ver las ${etapas.length} etapas` }}</span>
                <i :class="expandido ? 'pi pi-chevron-up' : 'pi pi-chevron-down'" aria-hidden="true" />
            </button>

            <ol :id="pasosId" class="k-recorrido-pasos" aria-label="Etapas de solicitud a desembolso">
                <li v-for="(etapa, i) in etapas" :key="etapa.clave" class="k-recorrido-paso" :data-estado="etapa.estado" :data-actual="etapa.actual ? 'true' : 'false'">
                    <component
                        :is="etapa.destino ? (etapa.destino.ruta ? Link : 'button') : 'div'"
                        v-bind="etapa.destino?.ruta ? { href: href(etapa.destino) } : etapa.destino ? { type: 'button' } : {}"
                        class="k-recorrido-paso-cuerpo"
                        :class="{ 'k-recorrido-paso-interactivo': etapa.destino }"
                        :aria-current="etapa.actual ? 'step' : undefined"
                        :title="etapa.destino?.etiqueta"
                        @click="etapa.destino && !etapa.destino.ruta ? enfocar(etapa.destino) : undefined"
                    >
                        <span class="k-recorrido-marca" aria-hidden="true"><i :class="marca(etapa)" /></span>
                        <span class="k-recorrido-paso-texto">
                            <span class="sr-only">Etapa {{ i + 1 }} de {{ etapas.length }}:</span>
                            <span class="k-recorrido-paso-titulo">{{ etapa.titulo }}</span>
                            <span class="k-recorrido-paso-estado"><span class="sr-only">, </span>{{ textoEstado(etapa) }}<span v-if="etapa.actual && etapa.estado !== 'en_curso'" class="sr-only">, etapa actual</span></span>
                            <span v-if="etapa.detalle" class="k-recorrido-paso-detalle"><span class="sr-only">. </span>{{ etapa.detalle }}</span>
                            <span v-if="etapa.destino" class="sr-only">. {{ etapa.destino.etiqueta }}</span>
                        </span>
                    </component>
                </li>
            </ol>

            <section v-if="pistas.length" class="k-recorrido-pistas" :aria-labelledby="`${tituloId}-pistas`">
                <h3 :id="`${tituloId}-pistas`" class="k-recorrido-pistas-titulo">Tareas para aprobar</h3>
                <ul>
                    <li v-for="pista in pistas" :key="pista.clave" class="k-recorrido-pista" :data-estado="pista.estado">
                        <span v-tooltip.top="pistasEstado[pista.estado]?.texto" class="k-recorrido-pista-icono">
                            <i :class="pistasEstado[pista.estado]?.icono" aria-hidden="true" />
                            <span class="sr-only">{{ pistasEstado[pista.estado]?.texto }}:</span>
                        </span>
                        <div class="min-w-0">
                            <p class="k-recorrido-pista-titulo">{{ pista.titulo }}</p>
                            <p class="k-recorrido-pista-detalle">{{ pista.detalle }}</p>
                            <template v-if="pista.accion">
                                <Link v-if="pista.accion.ruta" :href="href(pista.accion)" class="k-recorrido-enlace">{{ pista.accion.etiqueta }}</Link>
                                <button v-else type="button" class="k-recorrido-enlace" @click="enfocar(pista.accion)">{{ pista.accion.etiqueta }}</button>
                            </template>
                        </div>
                    </li>
                </ul>
            </section>
        </nav>
    </div>
</template>

<style scoped>
.k-recorrido-contenedor {
    container: recorrido / inline-size;
    width: 100%;
    min-width: 0;
}
/* The band that hosts it (PageHeader) provides surface and padding. */
.k-recorrido {
    --r-ok: var(--p-green-700, #15803d);
    --r-warn: var(--p-amber-700, #b45309);
    --r-danger: var(--p-red-700, #b91c1c);
    --r-neutral: var(--p-surface-500, #64748b);
    --r-line: var(--p-surface-300, #cbd5e1);
    display: grid;
    gap: .75rem;
    color: var(--k-ink);
}
.app-dark .k-recorrido {
    --r-ok: var(--p-green-300, #86efac);
    --r-warn: var(--p-amber-300, #fcd34d);
    --r-danger: var(--p-red-300, #fca5a5);
    --r-neutral: var(--p-surface-400, #94a3b8);
    --r-line: var(--p-surface-600, #475569);
}

/* Current status and main action. */
.k-recorrido-resumen {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: .5rem .7rem;
    align-items: center;
}
.k-recorrido-resumen-marca {
    display: grid;
    place-items: center;
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
    font-size: .85rem;
}
.k-recorrido-resumen:is([data-estado="bloqueada"], [data-estado="vencida"], [data-estado="devuelta"]) .k-recorrido-resumen-marca {
    background: color-mix(in srgb, var(--r-warn), transparent 85%);
    color: var(--r-warn);
    box-shadow: inset 0 0 0 2px var(--r-warn);
}
.k-recorrido-resumen[data-estado="cerrada"] .k-recorrido-resumen-marca {
    background: color-mix(in srgb, var(--r-danger), transparent 88%);
    color: var(--r-danger);
    box-shadow: inset 0 0 0 2px var(--r-danger);
}
.k-recorrido-resumen[data-estado="completada"] .k-recorrido-resumen-marca {
    background: color-mix(in srgb, var(--r-ok), transparent 86%);
    color: var(--r-ok);
    box-shadow: inset 0 0 0 2px var(--r-ok);
}
.k-recorrido-resumen-copia {
    min-width: 0;
}
.k-recorrido-kicker {
    color: var(--k-brand);
    font-size: .7rem;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.k-recorrido-estado {
    font-size: 1rem;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.k-recorrido-accion {
    grid-column: 1 / -1;
}
/* Quickest next step: a compact link with an indicator, not a big button. */
.k-recorrido-accion {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .15rem .5rem;
}
.k-recorrido-siguiente-label {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .1rem .45rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-primary-color), transparent 88%);
    color: var(--k-brand);
    font-size: .7rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.k-recorrido-siguiente-label i {
    font-size: .65rem;
}
.k-recorrido-siguiente {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    min-height: 44px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--k-brand);
    font: inherit;
    font-size: .9rem;
    font-weight: 700;
    text-align: left;
    text-decoration: underline;
    text-decoration-thickness: 1px;
    text-underline-offset: 3px;
    cursor: pointer;
}
.k-recorrido-siguiente:hover {
    text-decoration-thickness: 2px;
}
.k-recorrido-siguiente i {
    font-size: .75rem;
}
.k-recorrido-aviso :deep(.p-message-text) {
    overflow-wrap: anywhere;
}
.k-recorrido-enlace {
    display: inline;
    padding: 0;
    border: 0;
    background: none;
    color: var(--k-brand);
    font: inherit;
    font-weight: 600;
    text-align: left;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}
.k-recorrido-aviso .k-recorrido-enlace {
    margin-left: .25rem;
    color: inherit;
}

/* Mobile-first: collapsible vertical list. */
.k-recorrido-toggle {
    display: flex;
    align-items: center;
    gap: .55rem;
    width: 100%;
    min-height: 44px;
    padding: .5rem .75rem;
    border: 1px solid var(--k-line);
    border-radius: var(--k-radius-control);
    background: var(--k-canvas);
    color: var(--k-ink);
    font-weight: 600;
    cursor: pointer;
}
.k-recorrido-toggle-texto {
    flex: 1;
    text-align: left;
}
.k-recorrido-mini {
    display: inline-flex;
    gap: 3px;
}
.k-recorrido-mini span {
    width: 12px;
    height: 6px;
    border-radius: 999px;
    background: var(--r-line);
}
.k-recorrido-mini span[data-estado="completada"] {
    background: var(--r-ok);
}
.k-recorrido-mini span:is([data-estado="devuelta"], [data-estado="bloqueada"], [data-estado="vencida"]) {
    background: var(--r-warn);
}
.k-recorrido-mini span[data-estado="cerrada"] {
    background: var(--r-danger);
}
.k-recorrido-mini span[data-actual="true"][data-estado="en_curso"] {
    background: var(--p-primary-color);
}
.k-recorrido-mini span[data-actual="true"] {
    width: 20px;
}
.k-recorrido[data-expandido="false"] .k-recorrido-pasos {
    display: none;
}
.k-recorrido-pasos {
    display: grid;
    margin: 0;
    padding: 0;
    list-style: none;
}
.k-recorrido-paso {
    position: relative;
    min-width: 0;
}
.k-recorrido-paso + .k-recorrido-paso::before {
    content: "";
    position: absolute;
    top: -.35rem;
    left: calc(.5rem + .875rem - 1px);
    width: 2px;
    height: .7rem;
    background: var(--r-line);
}
.k-recorrido-paso[data-estado="completada"] + .k-recorrido-paso::before {
    background: var(--r-ok);
}
.k-recorrido-paso-cuerpo {
    display: flex;
    gap: .65rem;
    align-items: center;
    width: 100%;
    min-height: 44px;
    padding: .35rem .5rem;
    border: 0;
    border-radius: .6rem;
    background: none;
    color: inherit;
    font: inherit;
    text-align: left;
    text-decoration: none;
}
.k-recorrido-paso-interactivo {
    cursor: pointer;
}
.k-recorrido-paso-interactivo:hover {
    background: color-mix(in srgb, var(--p-primary-color), transparent 93%);
}
.k-recorrido-paso-interactivo:hover .k-recorrido-paso-titulo {
    text-decoration: underline;
    text-underline-offset: 2px;
}
.k-recorrido-marca {
    display: grid;
    flex: 0 0 auto;
    place-items: center;
    width: 1.75rem;
    height: 1.75rem;
    border: 2px solid var(--r-line);
    border-radius: 999px;
    background: var(--p-content-background, #fff);
    color: var(--r-neutral);
    font-size: .75rem;
}
.k-recorrido-paso[data-estado="completada"] .k-recorrido-marca {
    border-color: var(--r-ok);
    background: color-mix(in srgb, var(--r-ok), transparent 88%);
    color: var(--r-ok);
}
.k-recorrido-paso:is([data-estado="devuelta"], [data-estado="bloqueada"], [data-estado="vencida"]) .k-recorrido-marca {
    border-color: var(--r-warn);
    background: color-mix(in srgb, var(--r-warn), transparent 88%);
    color: var(--r-warn);
}
.k-recorrido-paso[data-estado="cerrada"] .k-recorrido-marca {
    border-color: var(--r-danger);
    background: color-mix(in srgb, var(--r-danger), transparent 90%);
    color: var(--r-danger);
}
/* Primary color is reserved for the current stage in progress. */
.k-recorrido-paso[data-actual="true"][data-estado="en_curso"] .k-recorrido-marca {
    border-color: var(--p-primary-color);
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
}
.k-recorrido-paso[data-actual="true"] .k-recorrido-marca {
    box-shadow: 0 0 0 3px color-mix(in srgb, currentColor, transparent 80%);
}
.k-recorrido-paso-texto {
    display: grid;
    min-width: 0;
}
.k-recorrido-paso-titulo {
    font-size: .8rem;
    font-weight: 600;
    line-height: 1.2;
}
.k-recorrido-paso[data-actual="true"] .k-recorrido-paso-titulo {
    font-weight: 700;
}
.k-recorrido-paso[data-actual="true"][data-estado="en_curso"] .k-recorrido-paso-titulo {
    color: var(--k-brand);
}
.k-recorrido-paso[data-estado="pendiente"]:not([data-actual="true"]) .k-recorrido-paso-titulo {
    color: var(--k-muted);
    font-weight: 500;
}
.k-recorrido-paso-estado {
    color: var(--r-neutral);
    font-size: .7rem;
    font-weight: 600;
}
.k-recorrido-paso[data-estado="completada"] .k-recorrido-paso-estado {
    color: var(--r-ok);
}
.k-recorrido-paso:is([data-estado="devuelta"], [data-estado="bloqueada"], [data-estado="vencida"]) .k-recorrido-paso-estado {
    color: var(--r-warn);
}
.k-recorrido-paso[data-estado="cerrada"] .k-recorrido-paso-estado {
    color: var(--r-danger);
}
.k-recorrido-paso[data-actual="true"][data-estado="en_curso"] .k-recorrido-paso-estado {
    color: var(--k-brand);
}
.k-recorrido-paso-detalle {
    color: var(--k-muted);
    font-size: .7rem;
    overflow-wrap: anywhere;
}

/* Parallel review tracks: the icon carries the status (tooltip + screen-reader text). */
.k-recorrido-pistas {
    padding-top: .75rem;
    border-top: 1px dashed var(--k-line);
}
.k-recorrido-pistas-titulo {
    margin-bottom: .4rem;
    color: var(--k-muted);
    font-size: .7rem;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.k-recorrido-pistas ul {
    display: grid;
    gap: .5rem;
    margin: 0;
    padding: 0;
    list-style: none;
}
.k-recorrido-pista {
    display: flex;
    gap: .6rem;
    align-items: flex-start;
    min-width: 0;
    padding: .6rem .7rem;
    border: 1px solid var(--k-line);
    border-radius: .7rem;
    background: var(--p-content-background, #fff);
    box-shadow: 0 1px 3px rgb(15 23 42 / 6%);
}
.app-dark .k-recorrido-pista {
    box-shadow: 0 1px 3px rgb(0 0 0 / 30%);
}
.k-recorrido-pista-icono {
    display: inline-grid;
    flex: 0 0 auto;
    place-items: center;
    margin-top: .1rem;
    color: var(--r-neutral);
}
.k-recorrido-pista[data-estado="cumplido"] .k-recorrido-pista-icono {
    color: var(--r-ok);
}
.k-recorrido-pista[data-estado="bloqueado"] .k-recorrido-pista-icono {
    color: var(--r-warn);
}
.k-recorrido-pista-titulo {
    font-size: .875rem;
    font-weight: 600;
    line-height: 1.25;
}
.k-recorrido-pista-detalle {
    color: var(--k-muted);
    font-size: .8rem;
    overflow-wrap: anywhere;
}
.k-recorrido-pista .k-recorrido-enlace {
    font-size: .85rem;
}

:is(.k-recorrido-siguiente, .k-recorrido-enlace, .k-recorrido-toggle, .k-recorrido-paso-interactivo):focus-visible {
    outline: 2px solid var(--p-primary-color);
    outline-offset: 2px;
}

/* Tablet and laptop with sidebar: one row of stages, no detail. */
@container recorrido (min-width: 36rem) {
    .k-recorrido-resumen {
        grid-template-columns: minmax(0, 1fr) auto;
    }
    .k-recorrido-resumen-marca,
    .k-recorrido-kicker {
        display: none;
    }
    .k-recorrido-accion {
        grid-column: 2;
        grid-row: 1;
    }
    .k-recorrido-toggle {
        display: none;
    }
    .k-recorrido[data-expandido] .k-recorrido-pasos {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: .15rem;
    }
    .k-recorrido-paso + .k-recorrido-paso::before {
        top: calc(.6rem + 1rem - 1px);
        left: calc(-50% + 1.25rem);
        width: calc(100% - 2.5rem);
        height: 2px;
    }
    .k-recorrido-paso-cuerpo {
        flex-direction: column;
        gap: .35rem;
        padding: .6rem .15rem;
        text-align: center;
    }
    .k-recorrido-paso-titulo {
        font-size: .75rem;
    }
    .k-recorrido-marca {
        width: 2rem;
        height: 2rem;
        font-size: .85rem;
    }
    .k-recorrido-paso-texto {
        justify-items: center;
    }
    .k-recorrido-paso-detalle {
        display: none;
    }
    .k-recorrido-pistas ul {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* Wide desktop: stage detail and four tracks in a row. */
@container recorrido (min-width: 60rem) {
    .k-recorrido-marca {
        width: 2.25rem;
        height: 2.25rem;
        font-size: .9rem;
    }
    .k-recorrido-paso + .k-recorrido-paso::before {
        top: calc(.6rem + 1.125rem - 1px);
        left: calc(-50% + 1.4rem);
        width: calc(100% - 2.8rem);
    }
    .k-recorrido-paso-titulo {
        font-size: .8rem;
    }
    .k-recorrido-paso-detalle {
        display: block;
    }
    .k-recorrido-pistas ul {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

@media (prefers-reduced-motion: no-preference) {
    .k-recorrido-paso-interactivo,
    .k-recorrido-toggle {
        transition: background-color .15s ease;
    }
}
</style>
