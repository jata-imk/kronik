<script setup>
import { respaldos } from "./respaldos";
import { computed, ref } from "vue";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";

const props = defineProps({ solicitud: Object, can: Object, responsables: Array });
const form = useForm({ accion: null, respaldos: [], motivo: "", responsable_id: props.solicitud.responsable_id, lock_version: props.solicitud.lock_version });
const opciones = computed(() => [
    ...(props.can.review && props.solicitud.estado === "en_revision" ? [{ label: "Devolver para corrección", value: "devolver" }, { label: "Rechazar solicitud", value: "rechazar" }] : []),
    ...(props.can.review && ["aprobada", "formalizada"].includes(props.solicitud.estado) ? [{ label: "Devolver para nueva revisión (invalida aprobación y firma vigentes)", value: "devolver" }] : []),
    ...(props.can.cancel && ["borrador", "devuelta", "en_revision", "aprobada", "formalizada"].includes(props.solicitud.estado) ? [{ label: "Cancelar solicitud", value: "cancelar" }] : []),
]);
const tituloRef = ref(null);
defineExpose({
    enfocar() {
        if (!tituloRef.value) return false;
        tituloRef.value.focus();
        tituloRef.value.scrollIntoView?.({ block: "start" });
        return true;
    },
});
function guardar() {
    form.lock_version = props.solicitud.lock_version;
    form.post(route("solicitudes.resolver", props.solicitud.id), { preserveScroll: true, onSuccess: () => form.reset("accion", "motivo", "respaldos") });
}
</script>

<template>
    <form v-if="opciones.length" class="space-y-3 rounded border border-surface-200 p-4 dark:border-surface-700" @submit.prevent="guardar">
        <h2 ref="tituloRef" tabindex="-1" class="text-lg font-semibold">Devolución o cierre</h2>
        <div class="flex flex-col gap-1"><label for="sol-accion">Acción</label><Select input-id="sol-accion" aria-label="Acción" v-model="form.accion" :options="opciones" option-label="label" option-value="value" placeholder="Selecciona una acción" /></div>
        <template v-if="form.accion">
            <Message severity="warn" :closable="false">{{ form.accion === "devolver" ? "Se conservará la revisión actual. La corrección deberá enviarse nuevamente a revisión." : "Esta acción cerrará la solicitud y no puede deshacerse desde esta pantalla. No elimina el expediente." }}</Message>
            <div class="flex flex-col gap-1"><label for="sol-motivo">Motivo operativo</label><Textarea id="sol-motivo" v-model="form.motivo" rows="3" minlength="10" maxlength="2000" required aria-describedby="sol-motivo-ayuda" /><p id="sol-motivo-ayuda" class="text-sm">Explica la acción o corrección requerida. Visible para quienes consultan esta solicitud; no incluyas reportes SIC ni detalles reservados de PLD.</p></div>
            <div v-if="form.accion === 'devolver'" class="flex flex-col gap-1"><label for="sol-corrector">Responsable de corregir</label><Select input-id="sol-corrector" aria-label="Responsable de corregir" v-model="form.responsable_id" :options="responsables" option-label="name" option-value="id" filter filter-placeholder="Buscar por nombre" empty-filter-message="No hay responsables con ese nombre." /></div>
            <fieldset v-if="form.accion === 'devolver'" class="space-y-2">
                <legend class="font-semibold">Requisitos adicionales para reenviar (opcionales)</legend>
                <label v-for="(nombre, id) in respaldos" :key="id" class="flex gap-2"><input v-model="form.respaldos" type="checkbox" :value="id" /> {{ nombre }}</label>
                <small>Una participación vigente cubre cada requisito. Para pedir una sustitución o un segundo aval, explica el cambio en el motivo y revísalo al recibir la solicitud.</small>
            </fieldset>
            <Button type="submit" :label="form.accion === 'devolver' ? 'Confirmar devolución' : form.accion === 'rechazar' ? 'Confirmar rechazo' : 'Confirmar cancelación'" severity="warn" :loading="form.processing" />
        </template>
        <Message v-for="(error, key) in form.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
    </form>
</template>
