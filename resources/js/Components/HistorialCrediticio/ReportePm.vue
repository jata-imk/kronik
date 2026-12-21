<script setup>
import { computed, ref, nextTick } from "vue";
const props = defineProps({ resultado: Object, evolucion: Array });
const activa = ref(null);
const titulo = ref(null);
const abrir = async (clave) => {
    activa.value = clave;
    await nextTick();
    titulo.value?.focus();
};
const etiquetas = { ultimos3meses:'Últimos 3 meses', ultimos12meses:'Últimos 12 meses', ultimos24meses:'Últimos 24 meses',mas24meses:'Más de 24 meses',
    empresa: "Empresa y domicilio", financieras: "Créditos financieros", comerciales: "Cuentas comerciales",
    accionistas: "Accionistas", avales: "Avales", consultas: "Consultas institucionales",
    clavePrevenciones: "Prevenciones", declarativas: "Declarativas", calificacionCartera: "Calificación de cartera",
    clavesBanxico: "Claves Banxico", saldoTotal: "Saldo total", vigente: "Monto vigente",
    "29dias": "1–29 días", "59dias": "30–59 días", "89dias": "60–89 días",
    "119dias": "90–119 días", "179dias": "120–179 días", "180MasDias": "180 días o más",
    historia: "Patrón de pagos comunicado por la fuente", atrasoMayor: "Mayor atraso (días)",
    registroImpugnado: "Registro impugnado", pagoEfectivo: "Pago al cierre", cantidad: "Cantidad avalada",
};
const nombre = k => etiquetas[k] ?? k.replace(/([a-z])([A-Z])/g, "$1 $2").replace(/^./, x=>x.toUpperCase());
const estados = { historial:"Con historial", sin_historial:"Sin cuentas reportadas", no_encontrada:"Empresa no encontrada · verifica su identidad en el expediente", insuficiente:"Información insuficiente", error:"Error de consulta" };
const fuente = { 0:"Sin coincidencia",1:"Encontrado",2:"Sistema no disponible",3:"Expediente ambiguo",4:"Sin registro",8:"Reporte extenso" };
const formato = new Intl.NumberFormat("es-MX",{minimumFractionDigits:2, maximumFractionDigits:2});
const dinero = n => n == null ? "Sin dato" : formato.format(n);
const campos = (obj,grupo="") => Object.entries(obj ?? {}).flatMap(([k,v]) =>
    v && typeof v === "object" ? campos(v,grupo+nombre(k)+" · ") : [[grupo+nombre(k),v ?? "Sin dato"]]);
const secciones = computed(()=>props.resultado.secciones??{});
const tramos = ["29dias","59dias","89dias","119dias","179dias","180MasDias"];
const maximo = g => Math.max(1,...tramos.map(k=>Number(g[k]??0)));
</script>

<template>
    <section data-testid="rcc-pm" class="space-y-5">
        <h2 ref="titulo" tabindex="-1" class="text-xl font-semibold">{{ activa ? nombre(activa) : "Reporte empresarial · RCC PM v2" }}</h2>
        <template v-if="activa">
            <Button label="Volver al resumen" icon="pi pi-arrow-left" text @click="abrir(null)" />
            <div class="grid gap-4 xl:grid-cols-2">
                <details v-for="(item,i) in secciones[activa]" :key="i" class="k-surface p-4 min-w-0" :open="secciones[activa].length===1">
                    <summary class="cursor-pointer font-semibold break-words">#{{ i+1 }} · {{ item?.nombreOtorgante || item?.nombre || nombre(activa) }} {{ item?.fechaCierre ? "· Cerrado" : "" }}</summary>
                    <dl class="mt-3 divide-y divide-surface">
                        <div v-for="([campo,valor],j) in campos(item)" :key="j" class="py-2 sm:flex justify-between gap-4">
                            <dt class="text-muted-color">{{ campo }}</dt><dd class="break-all">{{ valor }}</dd>
                        </div>
                    </dl>
                </details>
            </div>
        </template>
        <template v-else>
            <div class="k-surface p-5 space-y-2">
                <strong>{{ estados[resultado.estado] }}</strong>
                <p>{{ resultado.fecha || "Fecha no informada" }} · Folio {{ resultado.folio ?? "Sin dato" }}</p>
                <div v-for="(codigo,i) in resultado.fuentes" :key="i" :class="{'font-bold text-orange-700 dark:text-orange-300':['2','3','8'].includes(codigo)}">
                    {{ i ? "Otra SIC" : "Círculo de Crédito" }} · {{ fuente[codigo] ?? "Sin dato" }}
                </div>
                <p v-for="aviso in resultado.avisos" :key="aviso">{{ aviso }}</p>
            </div>
            <h3 class="font-semibold">Cálculos de Kronik por moneda</h3>
            <p class="text-muted-color">Solo se suman importes informados en las cuentas con moneda. Un dato ausente no equivale a cero.</p>
            <div v-for="(g,moneda) in resultado.monedas" :key="moneda" class="grid gap-4 lg:grid-cols-2">
                <div class="k-surface p-5 space-y-3">
                    <h3 class="font-semibold">{{ moneda }} · {{ g.cuentas }} {{ g.cuentas===1 ? 'cuenta' : 'cuentas' }}</h3>
                    <div v-for="k in ['saldoTotal','vigente','vencido','financieras','comerciales']" :key="k" class="flex justify-between gap-3">
                        <span>{{ nombre(k) }}</span><strong class="k-financial">{{ dinero(g[k]) }}</strong>
                    </div>
                    <div v-if="Number(g.saldoTotal)>0 && g.financieras!=null && g.comerciales!=null" class="flex rounded h-3 overflow-hidden" aria-hidden="true">
                        <div class="bg-primary" :style="{width:100*g.financieras/g.saldoTotal+'%'}"></div><div class="bg-sky-400 grow"></div>
                    </div>
                </div>
                <div class="k-surface p-5 space-y-3">
                    <h3 class="font-semibold">Saldo vencido · {{ moneda }}</h3>
                    <div v-for="k in tramos" :key="k">
                        <div class="flex justify-between text-sm"><span>{{ nombre(k) }}</span><span>{{ dinero(g[k]) }}</span></div>
                        <div class="h-1.5 rounded bg-primary" :style="{width:100*(g[k]??0)/maximo(g)+'%'}"></div>
                    </div>
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <button v-for="(items,k) in secciones" :key="k" type="button" :disabled="!items.length" class="k-surface p-4 flex justify-between text-left gap-2 hover:text-primary" @click="abrir(k)">
                    {{ nombre(k) }} <strong>{{ items.length }} {{ items.length ? "›":"" }}</strong>
                </button>
            </div>
            <div v-for="(periodos,tipo) in resultado.consultasInstitucionales" :key="tipo" class="k-surface p-4">
                <h3>Consultas {{ tipo }}</h3>
                <p v-for="(n,k) in periodos" :key="k">{{ nombre(k) }} · {{ n ?? "Sin dato" }}</p>
            </div>
            <div v-if="evolucion?.length>1" class="k-surface p-5 space-y-3">
                <h3 class="font-semibold">Evolución · saldo total y vencido</h3>
                <div v-for="fila in evolucion" :key="fila.id">
                    <p v-for="(m,k) in fila.monedas" :key="k">{{ fila.fecha }} · {{ k }} · {{ dinero(m.saldoTotal) }} / {{ dinero(m.vencido) }}</p>
                </div>
            </div>
        </template>
    </section>
</template>
