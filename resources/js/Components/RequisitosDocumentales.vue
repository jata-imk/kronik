<script setup>
const props = defineProps({ tipos: Object, retirados: Array, lectura: Boolean, producto: Boolean });
const filas = defineModel({ type: Array, required: true });
const roles = {
    fisica: "Persona física",
    moral: "Empresa",
    representante: "Representante elegido",
    aval: "Aval",
    obligado_solidario: "Obligado solidario",
    aportante: "Aportante",
};
const pf = ["ine", "comprobante_domicilio", "constancia_fiscal", "comprobante_ingresos"];
const disponibles = (r) =>
    Object.entries(props.tipos).filter(
        ([k]) =>
            k === r.tipo ||
            (!props.retirados.includes(k) &&
                (k.startsWith("propio_") ||
                    k.startsWith("nuevo_") ||
                    (r.titular === "fisica"
                        ? pf.includes(k)
                        : r.titular === "moral"
                          ? !pf.includes(k) && k !== "identificacion"
                          : pf.includes(k) || k === "identificacion"))),
    );
function agregar() {
    if (!props.lectura)
        filas.value.push({
            tipo: "",
            titular: "fisica",
            ...(props.producto ? {} : { obligatorio: true, modo: "sin", plazo: null }),
        });
}
</script>
<template>
    <section class="space-y-3">
        <h3 class="font-semibold">
            {{ producto ? "Otros documentos exigidos al aprobar" : "Requisitos por titular" }}
        </h3>
        <p v-if="!filas.length" class="text-sm">Sin requisitos adicionales.</p>
        <fieldset
            v-for="(r, i) in filas"
            :key="i"
            :disabled="lectura"
            class="flex flex-wrap gap-3 items-end min-w-0 border border-surface rounded-lg p-3"
        >
            <label class="grid gap-1 min-w-0"
                >Titular
                <select class="k-surface p-2" v-model="r.titular" @change="r.tipo = ''">
                    <option v-for="(n, k) in roles" :key="k" :value="k">{{ n }}</option>
                </select>
            </label>
            <label class="grid gap-1 min-w-0"
                >Documento
                <select class="k-surface p-2 min-w-0" v-model="r.tipo" required>
                    <option disabled value="">Seleccionar</option>
                    <option v-for="[k, n] in disponibles(r)" :key="k" :value="k">
                        {{ n }}{{ retirados.includes(k) ? " · Retirado" : "" }}
                    </option>
                </select>
            </label>
            <template v-if="!producto">
                <label class="grid gap-1"
                    >Vigencia
                    <select
                        class="k-surface p-2"
                        v-model="r.modo"
                        @change="r.plazo = r.modo === 'plazo' ? { cantidad: null, unidad: 'meses' } : null"
                    >
                        <option v-if="r.modo === 'libre'" value="libre">Fecha opcional anterior</option>
                        <option value="sin">Sin vencimiento</option>
                        <option value="archivo">Fecha del archivo</option>
                        <option value="plazo">Desde recepción</option>
                    </select>
                </label>
                <template v-if="r.plazo">
                    <label class="grid gap-1"
                        >Duración<input
                            class="k-surface p-2 w-24"
                            v-model.number="r.plazo.cantidad"
                            type="number"
                            required
                            min="1"
                    /></label>
                    <label class="grid gap-1"
                        >Unidad<select class="k-surface p-2" v-model="r.plazo.unidad">
                            <option value="dias">Días</option>
                            <option value="meses">Meses</option>
                            <option value="anios">Años</option>
                        </select></label
                    >
                </template>
                <label class="py-2"><input type="checkbox" v-model="r.obligatorio" /> Obligatorio</label>
            </template>
            <Button
                v-if="!lectura"
                type="button"
                text
                label="Quitar"
                severity="secondary"
                @click="filas.splice(i, 1)"
            />
        </fieldset>
        <Button v-if="!lectura" type="button" outlined label="Añadir requisito" @click="agregar" />
    </section>
</template>
