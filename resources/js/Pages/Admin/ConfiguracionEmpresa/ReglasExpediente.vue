<script setup>
import { computed, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import RequisitosDocumentales from "@/Components/RequisitosDocumentales.vue";
const props = defineProps({ datos: Object, lectura: Boolean });
const origen = props.datos.seleccion ?? props.datos.actual;
const bloqueado = computed(() => props.lectura || !!props.datos.seleccion);
const form = useForm({ ...JSON.parse(JSON.stringify(origen)), nuevos: [], confirmacion: false });
const nombre = ref("");
const revisar = ref(false);
const tipos = computed(() => ({ ...form.tipos, ...Object.fromEntries(form.nuevos.map((n, i) => ["nuevo_" + i, n])) }));
const etapas = {
    aviso: "Solo avisar",
    envio: "Desde el envío",
    aprobacion: "Desde la aprobación",
    desembolso: "Antes del desembolso",
};
const agregar = () => {
    if (bloqueado.value || !nombre.value.trim()) return;
    form.nuevos.push(nombre.value.trim());
    nombre.value = "";
};
function publicar() {
    if (bloqueado.value || !revisar.value || !form.confirmacion || form.processing) return;
    form.post(route("admin.configuracion-empresa.expediente"), { preserveScroll: true, preserveState: "errors" });
}
</script>

<template>
    <details class="k-surface m-4 rounded-xl p-4" :open="!!datos.seleccion">
        <summary class="cursor-pointer text-lg font-semibold">
            Expediente y perfil económico · {{ origen.numero ? "Versión " + origen.numero : "Configuración inicial" }}
        </summary>
        <p class="my-3">
            Aplica en todas las sucursales. La solicitud conserva las reglas generales de su primer envío. Los productos
            pueden añadir requisitos.
        </p>
        <nav class="flex flex-wrap gap-3 mb-4" aria-label="Versiones del expediente">
            <Link
                v-if="datos.seleccion"
                class="underline"
                :href="route('admin.configuracion-empresa.index', { modo: lectura ? 'consulta' : 'edicion' })"
                >Volver a la vigente</Link
            >
            <Link
                v-for="v in datos.historial"
                :key="v.numero"
                class="underline"
                :href="
                    route('admin.configuracion-empresa.index', {
                        expediente_version: v.numero,
                        modo: lectura ? 'consulta' : 'edicion',
                    })
                "
                >v{{ v.numero }} · {{ v.created_at }} · Usuario #{{ v.actor_id }}</Link
            >
        </nav>
        <form class="space-y-5" @submit.prevent="publicar">
            <fieldset :disabled="bloqueado || revisar || form.processing" class="min-w-0 space-y-5">
                <legend class="font-semibold mb-2">Tipos propios</legend>
                <div v-for="(tipo, k) in tipos" :key="k">
                    <label v-if="k.startsWith('propio_')"
                        ><input type="checkbox" v-model="form.retirados" :value="k" /> Retirar {{ tipo }}
                        <span v-if="datos.usos[k]"> · Sigue disponible en {{ datos.usos[k].join(", ") }}</span></label
                    >
                    <span v-if="k.startsWith('nuevo_')">{{ tipo }} · Nuevo</span>
                </div>
                <div v-if="!bloqueado" class="flex flex-wrap gap-2">
                    <InputText
                        v-model="nombre"
                        aria-label="Nombre del nuevo tipo documental"
                        placeholder="Ej. Carta laboral"
                        maxlength="100"
                        @keydown.enter.prevent="agregar"
                    />
                    <Button type="button" label="Añadir tipo" outlined @click="agregar" />
                </div>
                <RequisitosDocumentales
                    v-model="form.requisitos"
                    :tipos="tipos"
                    :retirados="form.retirados"
                    :lectura="bloqueado || revisar"
                />
                <div class="grid gap-4 md:grid-cols-2">
                    <div v-for="rol in ['fisica', 'moral']" :key="rol" class="space-y-2">
                        <label
                            ><input
                                type="checkbox"
                                :checked="!!form[rol]"
                                @change="form[rol] = $event.target.checked ? { cantidad: null, unidad: 'meses' } : null"
                            />
                            Renovación económica · {{ rol === "fisica" ? "Persona física" : "Persona moral" }}</label
                        >
                        <div v-if="form[rol]" class="flex flex-wrap gap-2">
                            <input
                                v-model.number="form[rol].cantidad"
                                type="number"
                                required
                                min="1"
                                class="k-surface w-28 p-2"
                                :aria-label="'Plazo ' + rol"
                            />
                            <select v-model="form[rol].unidad" class="k-surface p-2" :aria-label="'Unidad ' + rol">
                                <option value="dias">Días</option>
                                <option value="meses">Meses</option>
                                <option value="anios">Años</option>
                            </select>
                        </div>
                    </div>
                    <label v-for="campo in ['documental', 'economico']" :key="campo" class="grid gap-2"
                        >{{ campo === "documental" ? "Documentos obligatorios" : "Perfil económico" }}
                        <select class="k-surface p-2" v-model="form[campo]">
                            <option v-for="(t, k) in etapas" :key="k" :value="k">{{ t }}</option>
                        </select>
                    </label>
                    <label class="grid gap-2"
                        >Días de anticipación del aviso general
                        <input
                            v-model.number="form.aviso"
                            type="number"
                            min="0"
                            placeholder="Vacío para desactivar"
                            class="k-surface p-2"
                        />
                    </label>
                </div>
            </fieldset>
            <Message v-for="(error, key) in form.errors" :key="key" severity="error">{{ error }}</Message>
            <template v-if="!bloqueado">
                <Button v-if="!revisar" type="button" label="Revisar cambios" @click="revisar = true" />
                <div v-else class="space-y-3">
                    <p>
                        {{ form.requisitos.length }} requisitos · {{ form.nuevos.length }} tipos nuevos ·
                        {{ form.retirados.length }} retirados. Las fechas anteriores se conservan.
                    </p>
                    <label class="block"
                        ><input type="checkbox" v-model="form.confirmacion" /> Confirmo la publicación de esta
                        configuración institucional</label
                    >
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            outlined
                            label="Corregir"
                            @click="
                                revisar = false;
                                form.confirmacion = false;
                            "
                        /><Button
                            type="submit"
                            :disabled="!form.confirmacion"
                            :loading="form.processing"
                            label="Publicar versión"
                        />
                    </div>
                </div>
            </template>
        </form>
    </details>
</template>
