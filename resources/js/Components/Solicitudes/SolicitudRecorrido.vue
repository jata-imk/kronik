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

const estados = {
    completada: { texto: "Completada", icono: "pi pi-check" },
    en_curso: { texto: "En curso", icono: null },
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
    devolucion: "pi pi-replay",
    bloqueo: "pi pi-lock",
    vencida: "pi pi-calendar-times",
    cierre: "pi pi-times-circle",
    info: "pi pi-info-circle",
};

const etapas = computed(() => props.recorrido.etapas ?? []);
const indiceActual = computed(() => Math.max(0, etapas.value.findIndex((e) => e.actual)));
const etapaActual = computed(() => etapas.value[indiceActual.value] ?? null);
const actual = computed(() => props.recorrido.actual ?? {});
const revision = computed(() => props.recorrido.revision ?? null);

const marca = (etapa) => estados[etapa.estado]?.icono ?? etapa.icono;
const textoEstado = (etapa) => {
    const texto = estados[etapa.estado]?.texto ?? etapa.estado;
    if (!etapa.actual) return texto;
    return etapa.estado === "en_curso" ? "Etapa actual" : `Etapa actual · ${texto}`;
};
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
                    <p class="k-recorrido-mensaje">{{ actual.mensaje }}</p>
                    <p v-if="actual.quien_resuelve" class="k-recorrido-quien"><i class="pi pi-user" aria-hidden="true" />Quién lo resuelve: {{ actual.quien_resuelve }}</p>
                </div>
                <div v-if="actual.accion_principal" class="k-recorrido-accion">
                    <Link v-if="actual.accion_principal.ruta" :href="href(actual.accion_principal)" class="k-recorrido-boton">
                        {{ actual.accion_principal.etiqueta }}<i class="pi pi-arrow-right" aria-hidden="true" />
                    </Link>
                    <button v-else type="button" class="k-recorrido-boton" @click="enfocar(actual.accion_principal)">
                        {{ actual.accion_principal.etiqueta }}<i class="pi pi-arrow-down" aria-hidden="true" />
                    </button>
                </div>
                <div v-if="actual.aviso" class="k-recorrido-aviso" :data-tipo="actual.aviso.tipo">
                    <i :class="avisos[actual.aviso.tipo] ?? avisos.info" aria-hidden="true" />
                    <p>
                        {{ actual.aviso.texto }}
                        <template v-if="actual.aviso.accion">
                            <Link v-if="actual.aviso.accion.ruta" :href="href(actual.aviso.accion)" class="k-recorrido-enlace">{{ actual.aviso.accion.etiqueta }}</Link>
                            <button v-else type="button" class="k-recorrido-enlace" @click="enfocar(actual.aviso.accion)">{{ actual.aviso.accion.etiqueta }}</button>
                        </template>
                    </p>
                </div>
            </div>

            <button type="button" class="k-recorrido-toggle" :aria-expanded="expandido ? 'true' : 'false'" :aria-controls="pasosId" @click="expandido = !expandido">
                <span class="k-recorrido-mini" aria-hidden="true"><span v-for="etapa in etapas" :key="etapa.clave" :data-estado="etapa.estado" :data-actual="etapa.actual ? 'true' : 'false'" /></span>
                <span>{{ expandido ? "Ocultar etapas" : `Ver las ${etapas.length} etapas` }}</span>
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
                            <span class="k-recorrido-paso-estado"><span class="sr-only">, </span>{{ textoEstado(etapa) }}</span>
                            <span v-if="etapa.detalle" class="k-recorrido-paso-detalle"><span class="sr-only">. </span>{{ etapa.detalle }}</span>
                            <span v-if="etapa.destino" class="sr-only">. {{ etapa.destino.etiqueta }}</span>
                        </span>
                    </component>
                </li>
            </ol>

            <section v-if="revision" class="k-recorrido-pistas" :aria-labelledby="`${tituloId}-pistas`">
                <h3 :id="`${tituloId}-pistas`" class="k-recorrido-pistas-titulo">Revisión {{ revision.numero }} · frentes en paralelo</h3>
                <ul>
                    <li v-for="pista in revision.pistas" :key="pista.clave" class="k-recorrido-pista" :data-estado="pista.estado">
                        <i :class="pistasEstado[pista.estado]?.icono" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="k-recorrido-pista-titulo">{{ pista.titulo }} <span class="k-recorrido-pista-estado">· {{ pistasEstado[pista.estado]?.texto }}</span></p>
                            <p class="k-recorrido-pista-detalle">{{ pista.detalle }}</p>
                            <template v-if="pista.accion">
                                <Link v-if="pista.accion.ruta" :href="href(pista.accion)" class="k-recorrido-enlace">{{ pista.accion.etiqueta }}</Link>
                                <button v-else type="button" class="k-recorrido-enlace" @click="enfocar(pista.accion)">{{ pista.accion.etiqueta }}</button>
                            </template>
                            <p v-else-if="pista.quien_resuelve" class="k-recorrido-pista-quien">Lo resuelve: {{ pista.quien_resuelve }}</p>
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
.k-recorrido {
    --r-ok: var(--p-green-700, #15803d);
    --r-warn: var(--p-amber-700, #b45309);
    --r-danger: var(--p-red-700, #b91c1c);
    --r-muted-line: var(--p-surface-300, #cbd5e1);
    display: grid;
    gap: .9rem;
    padding: 1rem;
    border: 1px solid var(--k-line);
    border-radius: var(--k-radius);
    background: var(--p-content-background, #fff);
    box-shadow: var(--k-shadow-panel);
    color: var(--k-ink);
}
.app-dark .k-recorrido {
    --r-ok: var(--p-green-300, #86efac);
    --r-warn: var(--p-amber-300, #fcd34d);
    --r-danger: var(--p-red-300, #fca5a5);
    --r-muted-line: var(--p-surface-600, #475569);
}

/* Current stage summary: first thing read on every width. */
.k-recorrido-resumen {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: .35rem .85rem;
    align-items: start;
}
.k-recorrido-resumen-marca {
    display: grid;
    place-items: center;
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 999px;
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
    font-size: 1.1rem;
}
.k-recorrido-resumen[data-estado="bloqueada"] .k-recorrido-resumen-marca,
.k-recorrido-resumen[data-estado="vencida"] .k-recorrido-resumen-marca,
.k-recorrido-resumen[data-estado="devuelta"] .k-recorrido-resumen-marca {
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
    font-size: .75rem;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.k-recorrido-estado {
    margin-top: .1rem;
    font-size: 1.15rem;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.k-recorrido-mensaje {
    margin-top: .2rem;
    color: var(--k-muted);
    overflow-wrap: anywhere;
}
.k-recorrido-quien {
    display: flex;
    gap: .4rem;
    align-items: baseline;
    margin-top: .35rem;
    font-size: .9rem;
    font-weight: 600;
}
.k-recorrido-accion {
    grid-column: 1 / -1;
}
.k-recorrido-boton {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .55rem;
    width: 100%;
    min-height: 44px;
    padding: .6rem 1rem;
    border: 0;
    border-radius: var(--k-radius-control);
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
    font-weight: 700;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
}
.k-recorrido-boton:hover {
    background: var(--p-primary-hover-color, var(--p-primary-color));
}
.k-recorrido-aviso {
    grid-column: 1 / -1;
    display: flex;
    gap: .6rem;
    align-items: baseline;
    padding: .7rem .85rem;
    border-left: 4px solid var(--r-warn);
    border-radius: .6rem;
    background: color-mix(in srgb, var(--r-warn), transparent 90%);
    overflow-wrap: anywhere;
}
.k-recorrido-aviso i {
    color: var(--r-warn);
}
.k-recorrido-aviso[data-tipo="cierre"] {
    border-left-color: var(--r-danger);
    background: color-mix(in srgb, var(--r-danger), transparent 91%);
}
.k-recorrido-aviso[data-tipo="cierre"] i {
    color: var(--r-danger);
}
.k-recorrido-aviso[data-tipo="info"] {
    border-left-color: var(--k-line);
    background: var(--k-canvas);
}
.k-recorrido-aviso[data-tipo="info"] i {
    color: var(--k-muted);
}
.k-recorrido-enlace {
    display: inline-flex;
    align-items: center;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--k-brand);
    font-weight: 600;
    text-align: left;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}

/* Mobile-first: collapsible vertical list. */
.k-recorrido-toggle {
    display: flex;
    align-items: center;
    gap: .55rem;
    width: 100%;
    min-height: 44px;
    padding: .55rem .8rem;
    border: 1px solid var(--k-line);
    border-radius: var(--k-radius-control);
    background: var(--k-canvas);
    color: var(--k-ink);
    font-weight: 600;
    cursor: pointer;
}
.k-recorrido-toggle span {
    flex: 1;
    text-align: left;
}
.k-recorrido[data-expandido="false"] .k-recorrido-pasos {
    display: none;
}
.k-recorrido-pasos {
    display: grid;
    gap: 0;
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
    top: -.5rem;
    left: calc(.55rem + 1rem - 1px);
    width: 2px;
    height: 1rem;
    background: var(--r-muted-line);
}
.k-recorrido-paso[data-estado="completada"] + .k-recorrido-paso::before {
    background: var(--r-ok);
}
.k-recorrido-paso-cuerpo {
    display: flex;
    gap: .75rem;
    align-items: flex-start;
    width: 100%;
    min-height: 44px;
    padding: .5rem .55rem;
    border: 0;
    border-radius: .7rem;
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
    width: 2rem;
    height: 2rem;
    border: 2px solid var(--r-muted-line);
    border-radius: 999px;
    background: var(--p-content-background, #fff);
    color: var(--k-muted);
    font-size: .85rem;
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
/* Primary color is reserved for the current stage. */
.k-recorrido-paso[data-actual="true"][data-estado="en_curso"] .k-recorrido-marca {
    border-color: var(--p-primary-color);
    background: var(--p-primary-color);
    color: var(--p-primary-contrast-color);
}
.k-recorrido-paso[data-actual="true"] .k-recorrido-marca {
    box-shadow: 0 0 0 4px color-mix(in srgb, currentColor, transparent 80%);
}
.k-recorrido-paso-texto {
    display: grid;
    min-width: 0;
    gap: .05rem;
    padding-top: .15rem;
}
.k-recorrido-paso-titulo {
    font-weight: 600;
    line-height: 1.25;
    overflow-wrap: break-word;
    hyphens: auto;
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
    color: var(--k-muted);
    font-size: .8rem;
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
    font-size: .8rem;
    overflow-wrap: anywhere;
}

/* Compact progress inside the mobile toggle. */
.k-recorrido-mini {
    display: inline-flex;
    gap: 3px;
}
.k-recorrido-mini span {
    width: 12px;
    height: 6px;
    border-radius: 999px;
    background: var(--r-muted-line);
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

/* Parallel review tracks. */
.k-recorrido-pistas {
    padding-top: .85rem;
    border-top: 1px dashed var(--k-line);
}
.k-recorrido-pistas-titulo {
    margin-bottom: .55rem;
    font-size: .9rem;
    font-weight: 700;
}
.k-recorrido-pistas ul {
    display: grid;
    gap: 0;
    margin: 0;
    padding: 0;
    list-style: none;
}
/* Mobile: compact rows; the stage detail is secondary to the action. */
.k-recorrido-pista {
    display: flex;
    gap: .6rem;
    align-items: flex-start;
    min-width: 0;
    padding: .45rem 0;
}
.k-recorrido-pista + .k-recorrido-pista {
    border-top: 1px solid var(--k-line);
}
.k-recorrido-pista .k-recorrido-pista-detalle {
    display: none;
}
.k-recorrido-pista-quien {
    color: var(--k-muted);
    font-size: .85rem;
}
.k-recorrido-pista > i {
    margin-top: .2rem;
    color: var(--k-muted);
}
.k-recorrido-pista[data-estado="cumplido"] > i,
.k-recorrido-pista[data-estado="cumplido"] .k-recorrido-pista-estado {
    color: var(--r-ok);
}
.k-recorrido-pista:is([data-estado="pendiente"], [data-estado="bloqueado"]) > i,
.k-recorrido-pista:is([data-estado="pendiente"], [data-estado="bloqueado"]) .k-recorrido-pista-estado {
    color: var(--r-warn);
}
.k-recorrido-pista-titulo {
    font-weight: 600;
}
.k-recorrido-pista-estado {
    font-size: .85rem;
    font-weight: 600;
}
.k-recorrido-pista-detalle {
    color: var(--k-muted);
    font-size: .85rem;
    overflow-wrap: anywhere;
}

:is(.k-recorrido-boton, .k-recorrido-enlace, .k-recorrido-toggle, .k-recorrido-paso-interactivo):focus-visible {
    outline: 2px solid var(--p-primary-color);
    outline-offset: 2px;
}

/* Tablet and laptop with sidebar: compact connected row. */
@container recorrido (min-width: 36rem) {
    .k-recorrido {
        padding: 1.1rem 1.25rem;
    }
    .k-recorrido-resumen {
        grid-template-columns: auto minmax(0, 1fr) auto;
    }
    .k-recorrido-accion {
        grid-column: 3;
        grid-row: 1;
        align-self: center;
    }
    .k-recorrido-boton {
        width: auto;
    }
    .k-recorrido-toggle {
        display: none;
    }
    .k-recorrido[data-expandido] .k-recorrido-pasos {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: .25rem;
        padding-top: .25rem;
    }
    .k-recorrido-paso + .k-recorrido-paso::before {
        top: calc(.5rem + 1rem - 1px);
        left: calc(-50% + 1.25rem);
        width: calc(100% - 2.5rem);
        height: 2px;
    }
    .k-recorrido-paso-cuerpo {
        flex-direction: column;
        align-items: center;
        gap: .45rem;
        padding: .5rem .3rem;
        text-align: center;
    }
    .k-recorrido-paso-texto {
        justify-items: center;
        padding-top: 0;
    }
    .k-recorrido-paso-detalle {
        display: none;
    }
    .k-recorrido-pistas ul {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .55rem;
    }
    .k-recorrido-pista {
        padding: .6rem .7rem;
        border: 1px solid var(--k-line);
        border-radius: .7rem;
    }
    .k-recorrido-pista + .k-recorrido-pista {
        border-top: 1px solid var(--k-line);
    }
    .k-recorrido-pista .k-recorrido-pista-detalle {
        display: block;
    }
}

/* Wide desktop: full labels and stage detail. */
@container recorrido (min-width: 60rem) {
    .k-recorrido-marca {
        width: 2.35rem;
        height: 2.35rem;
        font-size: .95rem;
    }
    .k-recorrido-paso + .k-recorrido-paso::before {
        top: calc(.5rem + 1.175rem - 1px);
        left: calc(-50% + 1.45rem);
        width: calc(100% - 2.9rem);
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
    .k-recorrido-boton,
    .k-recorrido-toggle {
        transition: background-color .15s ease;
    }
}
</style>
