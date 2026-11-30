<script setup>
import { computed, nextTick, onMounted, ref, watch } from "vue";
import {
    SECCIONES_CATALOGO,
    esSaldoCero,
    etiquetaCampoSic,
    formatearMontoSic,
    numeroValido,
    unidadMoneda,
    valorCampoSic,
} from "@/Utils/sicPresentacion";

const props = defineProps({
    seccion: { type: String, required: true },
    items: { type: Array, default: () => [] },
    resumen: { type: Object, default: null },
});

const emit = defineEmits(["volver"]);

const cabeceraRef = ref(null);
const encabezadoRef = ref(null);
const primerRegistro = ref(0);
const filasPorPagina = ref(5);
const filtroMoneda = ref("TODAS");

const meta = computed(() => SECCIONES_CATALOGO[props.seccion] ?? {
    titulo: props.seccion,
    tituloCorto: props.seccion,
    icono: "pi pi-list",
    descripcionVacia: "El proveedor no reportó registros en esta sección.",
});

const monedasDisponibles = computed(() => props.resumen?.monedas ?? []);

function monedaDeItem(item) {
    if (typeof item?.claveUnidadMonetaria !== "string") {
        return "Sin moneda informada";
    }
    const limpia = item.claveUnidadMonetaria.trim();
    return limpia !== "" ? limpia : "Sin moneda informada";
}

function textoLimpio(valor) {
    if (valor === null || valor === undefined) return null;
    const texto = String(valor).trim();
    return texto !== "" ? texto : null;
}

function textoO(valor, respaldo) {
    return textoLimpio(valor) ?? respaldo;
}

const itemsNumerados = computed(() =>
    props.items.map((item, indiceOriginal) => ({
        item,
        indiceOriginal,
    })),
);

const itemsFiltrados = computed(() => {
    if (props.seccion !== "creditos" || filtroMoneda.value === "TODAS") {
        return itemsNumerados.value;
    }
    return itemsNumerados.value.filter(({ item }) => monedaDeItem(item) === filtroMoneda.value);
});

const itemsPagina = computed(() =>
    itemsFiltrados.value.slice(primerRegistro.value, primerRegistro.value + filasPorPagina.value),
);

const rangoVisible = computed(() => {
    if (!itemsFiltrados.value.length) return "0 registros";
    const inicio = primerRegistro.value + 1;
    const fin = Math.min(primerRegistro.value + filasPorPagina.value, itemsFiltrados.value.length);
    return `Mostrando ${inicio}–${fin} de ${itemsFiltrados.value.length}`;
});

watch(
    () => [props.seccion, filtroMoneda.value],
    () => {
        primerRegistro.value = 0;
    },
);

watch(
    () => props.seccion,
    async () => {
        filtroMoneda.value = "TODAS";
        await nextTick();
        enfocarEncabezado();
    },
);

onMounted(async () => {
    await nextTick();
    enfocarEncabezado();
});

function enfocarEncabezado() {
    if (!encabezadoRef.value) return;
    const reducido = window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;
    cabeceraRef.value?.scrollIntoView?.({ block: "start", behavior: reducido ? "auto" : "smooth" });
    encabezadoRef.value.focus({ preventScroll: true });
}

function cambiarPagina(event) {
    primerRegistro.value = event.first;
    filasPorPagina.value = event.rows;
    enfocarEncabezado();
}

function estadoSaldo(valor) {
    const n = numeroValido(valor);
    if (n === null) return "ausente";
    if (n === 0) return "cero";
    if (n < 0) return "negativo";
    return "positivo";
}
</script>

<template>
    <section class="space-y-5" aria-labelledby="sic-detalle-titulo" data-testid="sic-section-detail">
        <div ref="cabeceraRef" class="k-surface k-sic-detail-header">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    icon="pi pi-arrow-left"
                    label="Volver al resumen"
                    outlined
                    class="k-sic-back-btn"
                    data-testid="sic-volver-resumen"
                    @click="emit('volver')"
                />
                <span class="text-xs text-muted-color">
                    Lectura sobre resultado almacenado · sin nueva consulta al proveedor
                </span>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="k-sic-section-icon" aria-hidden="true">
                        <i :class="meta.icono" />
                    </span>
                    <div class="min-w-0">
                        <h2
                            id="sic-detalle-titulo"
                            ref="encabezadoRef"
                            tabindex="-1"
                            class="rounded-sm text-xl font-bold"
                        >
                            {{ meta.titulo }}
                        </h2>
                        <p class="text-sm text-muted-color">
                            {{ rangoVisible }}
                        </p>
                    </div>
                </div>
                <Tag
                    :value="items.length === 0 ? '0 registros' : `${items.length} ${items.length === 1 ? 'registro' : 'registros'}`"
                    :severity="items.length === 0 ? 'secondary' : 'info'"
                />
            </div>
        </div>

        <div v-if="seccion === 'creditos' && monedasDisponibles.length" class="space-y-4">
            <div class="k-sic-currency-grid">
                <article
                    v-for="grupo in monedasDisponibles"
                    :key="grupo.moneda"
                    class="k-surface p-4"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-bold">
                            Saldos · {{ unidadMoneda(grupo.moneda) }}
                        </h3>
                        <span class="text-xs text-muted-color">
                            {{ grupo.cuentas.length }} {{ grupo.cuentas.length === 1 ? "cuenta" : "cuentas" }}
                        </span>
                    </div>
                    <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-muted-color">Saldo actual informado</dt>
                            <dd class="k-financial mt-1 flex flex-wrap items-center gap-2 text-lg font-bold">
                                <span>{{ formatearMontoSic(grupo.saldo_actual, grupo.moneda) }}</span>
                                <Tag v-if="grupo.saldo_actual == null" value="Dato ausente" severity="secondary" />
                                <Tag v-else-if="grupo.saldo_actual_cero || esSaldoCero(grupo.saldo_actual)" value="Saldo en cero" severity="info" />
                            </dd>
                            <p class="mt-0.5 text-xs text-muted-color">
                                <span v-if="grupo.saldo_actual == null">
                                    Dato no informado (0 de {{ grupo.cuentas.length }} con dato)
                                </span>
                                <span v-else>{{ grupo.cuentas_con_saldo }} de {{ grupo.cuentas.length }} con dato</span>
                            </p>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-color">Saldo vencido informado</dt>
                            <dd class="k-financial mt-1 flex flex-wrap items-center gap-2 text-lg font-bold">
                                <span>{{ formatearMontoSic(grupo.saldo_vencido, grupo.moneda) }}</span>
                                <Tag v-if="grupo.saldo_vencido == null" value="Dato ausente" severity="secondary" />
                                <Tag v-else-if="grupo.saldo_vencido_cero || esSaldoCero(grupo.saldo_vencido)" value="Saldo en cero" severity="success" />
                            </dd>
                            <p class="mt-0.5 text-xs text-muted-color">
                                <span v-if="grupo.saldo_vencido == null">
                                    Dato no informado (0 de {{ grupo.cuentas.length }} con dato)
                                </span>
                                <span v-else>{{ grupo.cuentas_con_vencido }} de {{ grupo.cuentas.length }} con dato</span>
                            </p>
                        </div>
                    </dl>
                </article>
            </div>

            <div
                v-if="monedasDisponibles.length > 1"
                class="flex flex-wrap items-center gap-2"
                role="group"
                aria-label="Filtrar cuentas por moneda"
            >
                <span class="text-xs font-semibold uppercase tracking-wide text-muted-color">Moneda:</span>
                <button
                    type="button"
                    class="k-sic-filter-chip"
                    :aria-pressed="filtroMoneda === 'TODAS' ? 'true' : 'false'"
                    @click="filtroMoneda = 'TODAS'"
                >
                    Todas ({{ items.length }})
                </button>
                <button
                    v-for="grupo in monedasDisponibles"
                    :key="grupo.moneda"
                    type="button"
                    class="k-sic-filter-chip"
                    :aria-pressed="filtroMoneda === grupo.moneda ? 'true' : 'false'"
                    @click="filtroMoneda = grupo.moneda"
                >
                    {{ unidadMoneda(grupo.moneda) }} ({{ grupo.cuentas.length }})
                </button>
            </div>
        </div>

        <div
            v-if="seccion === 'consultas' && (resumen?.consultas_meses?.length || (resumen?.consultas_sin_fecha ?? 0) > 0)"
            class="k-surface p-4"
            data-testid="sic-consultas-temporal"
        >
            <p class="text-sm font-semibold">Resumen temporal de consultas reportadas</p>
            <p class="mt-1 text-sm text-muted-color">
                <template v-if="resumen?.consultas_meses?.length">
                    {{ resumen.consultas_meses.length }}
                    {{ resumen.consultas_meses.length === 1 ? "mes" : "meses" }} con fecha válida ·
                </template>
                <template v-else>
                    Sin fechas válidas agrupables por mes ·
                </template>
                Registros sin fecha válida:
                <strong class="k-financial text-color">{{ resumen?.consultas_sin_fecha ?? 0 }}</strong>.
            </p>
        </div>

        <div v-if="!itemsFiltrados.length" class="k-surface p-6 text-center space-y-2" data-testid="sic-section-empty">
            <i :class="[meta.icono, 'text-2xl text-muted-color']" aria-hidden="true" />
            <p class="font-semibold">Cero registros reportados</p>
            <p class="text-sm text-muted-color">{{ meta.descripcionVacia }}</p>
        </div>

        <div v-else class="space-y-3">
            <article
                v-for="{ item, indiceOriginal } in itemsPagina"
                :key="`${seccion}-${indiceOriginal}`"
                class="k-surface p-4 md:p-5 space-y-4"
                data-testid="sic-detail-item"
            >
                <template v-if="seccion === 'creditos' && item && typeof item === 'object'">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                                Cuenta {{ indiceOriginal + 1 }}
                                <span v-if="textoLimpio(item.cuentaActual) || textoLimpio(item.numeroCuenta)">
                                    · {{ textoLimpio(item.cuentaActual) ?? textoLimpio(item.numeroCuenta) }}
                                </span>
                            </p>
                            <h3 class="mt-0.5 text-base font-bold break-words">
                                {{ textoO(item.nombreOtorgante, "Otorgante no informado") }}
                            </h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Tag :value="unidadMoneda(item.claveUnidadMonetaria)" severity="secondary" />
                            <Tag
                                v-if="estadoSaldo(item.saldoVencido) === 'positivo'"
                                value="Con saldo vencido"
                                severity="warn"
                            />
                            <Tag
                                v-else-if="estadoSaldo(item.saldoVencido) === 'cero'"
                                value="Saldo vencido en cero"
                                severity="success"
                            />
                            <Tag
                                v-else-if="estadoSaldo(item.saldoVencido) === 'negativo'"
                                value="Saldo vencido negativo"
                                severity="secondary"
                            />
                            <Tag v-else value="Vencido sin dato" severity="secondary" />
                        </div>
                    </div>

                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Saldo actual</dt>
                            <dd class="k-financial mt-1 text-base font-bold">
                                {{ formatearMontoSic(item.saldoActual, item.claveUnidadMonetaria) }}
                            </dd>
                            <p v-if="estadoSaldo(item.saldoActual) === 'cero'" class="text-xs text-muted-color">
                                Saldo reportado en cero
                            </p>
                            <p v-else-if="estadoSaldo(item.saldoActual) === 'ausente'" class="text-xs text-muted-color">
                                Dato no informado
                            </p>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Saldo vencido</dt>
                            <dd class="k-financial mt-1 text-base font-bold">
                                {{ formatearMontoSic(item.saldoVencido, item.claveUnidadMonetaria) }}
                            </dd>
                            <p v-if="estadoSaldo(item.saldoVencido) === 'cero'" class="text-xs text-muted-color">
                                Reportado en cero
                            </p>
                            <p v-else-if="estadoSaldo(item.saldoVencido) === 'ausente'" class="text-xs text-muted-color">
                                Dato no informado
                            </p>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Límite de crédito</dt>
                            <dd class="k-financial mt-1 text-sm font-semibold">
                                {{ formatearMontoSic(item.limiteCredito, item.claveUnidadMonetaria) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-color">Actualización · Tipo</dt>
                            <dd class="mt-1 text-sm">
                                {{ textoO(item.fechaActualizacion, "Sin fecha") }}
                                <span v-if="textoLimpio(item.tipoCredito)"> · {{ textoLimpio(item.tipoCredito) }}</span>
                            </dd>
                        </div>
                    </dl>

                    <details class="k-sic-raw-details">
                        <summary class="cursor-pointer py-1 text-sm font-semibold text-primary">
                            Ver todos los campos reportados
                        </summary>
                        <dl class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div v-for="(v, k) in item" :key="k" class="min-w-0">
                                <dt class="text-xs text-muted-color">{{ etiquetaCampoSic(k) }}</dt>
                                <dd class="mt-0.5 break-words text-sm">{{ valorCampoSic(v) }}</dd>
                            </div>
                        </dl>
                    </details>
                </template>

                <template v-else-if="seccion === 'domicilios' && item && typeof item === 'object'">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                                Domicilio {{ indiceOriginal + 1 }}
                            </p>
                            <h3 class="mt-0.5 text-base font-bold break-words">
                                {{ textoO(item.direccion, "Dirección no informada") }}
                            </h3>
                        </div>
                        <Tag
                            v-if="textoLimpio(item.CP) || textoLimpio(item.cp)"
                            :value="`CP ${textoLimpio(item.CP) ?? textoLimpio(item.cp)}`"
                            severity="secondary"
                        />
                    </div>
                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="(v, k) in item" :key="k" class="min-w-0">
                            <dt class="text-xs text-muted-color">{{ etiquetaCampoSic(k) }}</dt>
                            <dd class="mt-0.5 break-words text-sm">{{ valorCampoSic(v) }}</dd>
                        </div>
                    </dl>
                </template>

                <template v-else-if="seccion === 'consultas' && item && typeof item === 'object'">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                                Consulta {{ indiceOriginal + 1 }}
                                · {{ textoO(item.fechaConsulta, "Sin fecha informada") }}
                            </p>
                            <h3 class="mt-0.5 text-base font-bold break-words">
                                {{ textoO(item.nombreOtorgante, "Otorgante no informado") }}
                            </h3>
                        </div>
                        <Tag v-if="textoLimpio(item.tipoCredito)" :value="textoLimpio(item.tipoCredito)" severity="secondary" />
                    </div>
                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="(v, k) in item" :key="k" class="min-w-0">
                            <dt class="text-xs text-muted-color">{{ etiquetaCampoSic(k) }}</dt>
                            <dd class="mt-0.5 break-words text-sm">{{ valorCampoSic(v) }}</dd>
                        </div>
                    </dl>
                </template>

                <template v-else-if="item && typeof item === 'object'">
                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="(v, k) in item" :key="k" class="min-w-0">
                            <dt class="text-xs text-muted-color">{{ etiquetaCampoSic(k) }}</dt>
                            <dd class="mt-0.5 break-words text-sm">{{ valorCampoSic(v) }}</dd>
                        </div>
                    </dl>
                </template>

                <p v-else class="break-words text-sm">{{ valorCampoSic(item) }}</p>
            </article>
        </div>

        <Paginator
            v-if="itemsFiltrados.length > filasPorPagina || filasPorPagina !== 5"
            :first="primerRegistro"
            :rows="filasPorPagina"
            :total-records="itemsFiltrados.length"
            :rows-per-page-options="[5, 10, 25]"
            aria-label="Paginación de registros del reporte"
            @page="cambiarPagina"
        />

        <div class="flex justify-start pt-2">
            <Button
                type="button"
                icon="pi pi-arrow-left"
                label="Volver al resumen"
                outlined
                class="k-sic-back-btn"
                @click="emit('volver')"
            />
        </div>
    </section>
</template>
