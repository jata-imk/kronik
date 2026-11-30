<script setup>
import { computed, ref } from "vue";
import { SECCIONES_CATALOGO } from "@/Utils/sicPresentacion";

const props = defineProps({
    secciones: { type: Object, default: () => ({}) },
    seccionesEstado: { type: Object, default: () => ({}) },
    resumen: { type: Object, default: null },
});

const emit = defineEmits(["abrir"]);

const botones = ref({});

function registrarBoton(clave, el) {
    if (el) {
        botones.value[clave] = el;
    } else {
        delete botones.value[clave];
    }
}

defineExpose({
    enfocarTarjeta(clave) {
        const el = botones.value[clave];
        if (!el) return false;
        el.focus({ preventScroll: true });
        return true;
    },
});

function resolverEstado(clave) {
    const delResumen = props.seccionesEstado?.[clave];
    if (delResumen) return delResumen;
    const presente = Object.prototype.hasOwnProperty.call(props.secciones ?? {}, clave) && Array.isArray(props.secciones[clave]);
    const cantidad = presente ? props.secciones[clave].length : null;
    return {
        presente,
        cantidad,
        estado: !presente ? "ausente" : cantidad === 0 ? "cero_registros" : "con_registros",
    };
}

function pistaSeccion(clave, info) {
    if (info.estado === "ausente") {
        return SECCIONES_CATALOGO[clave]?.descripcionAusente ?? "Sección no incluida en esta consulta.";
    }
    if (info.estado === "cero_registros") {
        return "Reportada con cero registros";
    }
    if (clave === "creditos") {
        const monedas = props.resumen?.monedas ?? [];
        const conVencido = props.resumen?.atraso?.find((a) => a.etiqueta === "Con saldo vencido")?.cantidad ?? 0;
        const partes = [];
        if (monedas.length) {
            partes.push(monedas.length === 1 ? `1 moneda` : `${monedas.length} monedas`);
        }
        partes.push(conVencido > 0 ? `${conVencido} con saldo vencido` : "Sin saldo vencido reportado");
        return partes.join(" · ");
    }
    if (clave === "consultas") {
        const meses = props.resumen?.consultas_meses?.length ?? 0;
        const sinFecha = props.resumen?.consultas_sin_fecha ?? 0;
        if (meses) {
            return sinFecha > 0 ? `${meses} meses con fecha · ${sinFecha} sin fecha` : `Distribuidas en ${meses} ${meses === 1 ? "mes" : "meses"}`;
        }
        return sinFecha > 0 ? `${sinFecha} sin fecha válida` : "Ver detalle almacenado";
    }
    return "Abrir detalle almacenado";
}

const tarjetasPrincipales = computed(() =>
    ["creditos", "domicilios", "consultas"].map((clave) => {
        const meta = SECCIONES_CATALOGO[clave];
        const info = resolverEstado(clave);
        return {
            clave,
            ...meta,
            ...info,
            pista: pistaSeccion(clave, info),
        };
    }),
);

const tarjetasSecundarias = computed(() =>
    ["empleos", "mensajes", "persona", "declaraciones"]
        .map((clave) => {
            const info = resolverEstado(clave);
            if (!info.presente) return null;
            const meta = SECCIONES_CATALOGO[clave];
            return {
                clave,
                ...meta,
                ...info,
                pista: pistaSeccion(clave, info),
            };
        })
        .filter(Boolean),
);
</script>

<template>
    <section class="space-y-4" aria-labelledby="sic-secciones-heading">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 id="sic-secciones-heading" class="text-lg font-bold">Detalle del reporte almacenado</h2>
                <p class="text-sm text-muted-color">
                    Abre cada sección para revisar los registros conservados sin emitir una nueva consulta al proveedor.
                </p>
            </div>
        </div>

        <div class="k-sic-section-grid">
            <template v-for="tarjeta in tarjetasPrincipales" :key="tarjeta.clave">
                <button
                    v-if="tarjeta.presente"
                    :ref="(el) => registrarBoton(tarjeta.clave, el)"
                    type="button"
                    class="k-surface k-sic-section-card"
                    :data-section="tarjeta.clave"
                    :data-estado="tarjeta.estado"
                    @click="emit('abrir', tarjeta.clave)"
                >
                    <div class="k-sic-section-card-top">
                        <span class="k-sic-section-icon" aria-hidden="true">
                            <i :class="tarjeta.icono" />
                        </span>
                        <Tag
                            :value="tarjeta.estado === 'cero_registros' ? '0 registros' : `${tarjeta.cantidad} ${tarjeta.cantidad === 1 ? 'registro' : 'registros'}`"
                            :severity="tarjeta.estado === 'cero_registros' ? 'secondary' : 'info'"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="k-sic-section-title">{{ tarjeta.titulo }}</p>
                        <p class="k-financial k-sic-section-count">{{ tarjeta.cantidad }}</p>
                        <p class="k-sic-section-hint">{{ tarjeta.pista }}</p>
                    </div>
                    <span class="k-sic-section-cta">
                        Abrir {{ tarjeta.tituloCorto.toLowerCase() }}
                        <i class="pi pi-arrow-right" aria-hidden="true" />
                    </span>
                </button>

                <article
                    v-else
                    class="k-surface k-sic-section-card k-sic-section-card-absent"
                    :data-section="tarjeta.clave"
                    data-estado="ausente"
                >
                    <div class="k-sic-section-card-top">
                        <span class="k-sic-section-icon k-sic-section-icon-muted" aria-hidden="true">
                            <i :class="tarjeta.icono" />
                        </span>
                        <Tag value="No informada" severity="secondary" />
                    </div>
                    <div class="min-w-0">
                        <p class="k-sic-section-title">{{ tarjeta.titulo }}</p>
                        <p class="k-sic-section-absent-label">Dato ausente</p>
                        <p class="k-sic-section-hint">{{ tarjeta.pista }}</p>
                    </div>
                </article>
            </template>
        </div>

        <div v-if="tarjetasSecundarias.length" class="space-y-2">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-muted-color">
                Otras secciones conservadas
            </h3>
            <div class="k-sic-secondary-grid">
                <button
                    v-for="tarjeta in tarjetasSecundarias"
                    :key="tarjeta.clave"
                    :ref="(el) => registrarBoton(tarjeta.clave, el)"
                    type="button"
                    class="k-surface k-sic-secondary-card"
                    :data-section="tarjeta.clave"
                    :data-estado="tarjeta.estado"
                    @click="emit('abrir', tarjeta.clave)"
                >
                    <span class="k-sic-section-icon" aria-hidden="true">
                        <i :class="tarjeta.icono" />
                    </span>
                    <span class="min-w-0 flex-1 text-left">
                        <strong class="block text-sm font-semibold">{{ tarjeta.titulo }}</strong>
                        <small class="block text-xs text-muted-color">
                            {{ tarjeta.cantidad === 0 ? "0 registros reportados" : `${tarjeta.cantidad} ${tarjeta.cantidad === 1 ? "registro" : "registros"}` }}
                        </small>
                    </span>
                    <i class="pi pi-chevron-right text-muted-color" aria-hidden="true" />
                </button>
            </div>
        </div>
    </section>
</template>
