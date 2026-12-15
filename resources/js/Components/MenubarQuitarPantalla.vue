<script setup>
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { useToast } from "primevue/usetoast";
import axios from "axios";

const page = usePage();
const toast = useToast();
const visible = ref(false);
const selected = ref(null);
const screenLabel = ref("");
const form = useForm({ screen: "" });
const canUpdate = computed(() => page.props.menubarAdmin?.canUpdate === true);
const canRead = computed(() => page.props.menubarAdmin?.canRead === true);
const currentScreen = computed(
    () => page.props.menubarAdmin?.currentRouteName ?? "",
);
let controller = null;
let revision = 0;

/** Leaf actions shown under a group: they are what keeps the group visible. */
const acciones = (items) =>
    (items ?? []).flatMap((item) =>
        item.items?.length ? acciones(item.items) : [item.label],
    );
/** Catalog items shown on this screen (groups and actions), labelled with their group path. */
const options = computed(() => {
    const result = [];
    const walk = (items, path) => {
        for (const item of items ?? []) {
            const id = String(item.key ?? "").startsWith("item:")
                ? Number(item.key.slice(5))
                : null;
            const group = item.kind === "group";
            // Listbox exposes the label as the accessible name, so the group marker belongs in it.
            const label =
                [...path, item.label].join(" › ") + (group ? " (grupo)" : "");
            if (id)
                result.push({
                    value: id,
                    label,
                    group,
                    nombre: item.label,
                    acciones: group ? acciones(item.items) : [],
                });
            walk(item.items, id ? [...path, item.label] : path);
        }
    };
    walk(page.props.menubarItems, []);
    return result;
});
const chosen = computed(
    () =>
        options.value.find((option) => option.value === selected.value) ?? null,
);

function reset() {
    revision++;
    controller?.abort();
    controller = null;
    selected.value = null;
    screenLabel.value = "";
    form.clearErrors();
    form.reset();
}
function close() {
    visible.value = false;
    reset();
}
async function loadScreenLabel(current) {
    controller = new AbortController();
    try {
        const { data } = await axios.get(
            route("admin.menubar-items.catalogo"),
            { signal: controller.signal },
        );
        if (current === revision)
            screenLabel.value =
                data.pantallas?.find(
                    (screen) => screen.key === currentScreen.value,
                )?.label ?? "";
    } catch {
        // The technical screen name remains as fallback.
    }
}
function open() {
    if (!canUpdate.value || !currentScreen.value) return;
    reset();
    visible.value = true;
    loadScreenLabel(revision);
}
function submit() {
    if (!chosen.value || chosen.value.group || form.processing) return;
    const current = revision;
    form.screen = currentScreen.value;
    form.delete(
        route("admin.menubar-items.quitar-pantalla", chosen.value.value),
        {
            preserveScroll: true,
            preserveState: true,
            only: [
                "menubarItems",
                "menubarEstado",
                "menubarAdmin",
                "auth",
                "jetstream",
            ],
            onSuccess: (response) => {
                if (current !== revision) return;
                const result = response.props.jetstream?.flash?.menubarPantalla;
                toast.add({
                    severity: "success",
                    summary: "Menú actualizado",
                    detail: result?.message,
                    life: 4000,
                });
                close();
            },
            onError: () => {
                if (current !== revision) return;
                selected.value = null;
                router.reload({
                    only: ["menubarItems", "menubarEstado", "menubarAdmin"],
                });
            },
        },
    );
}
watch(
    () => [
        page.url,
        page.props.contextoOperativo?.team_id,
        page.props.contextoOperativo?.sucursal_id,
        currentScreen.value,
        canUpdate.value,
    ],
    (current, previous) => {
        if (
            visible.value &&
            current.some((value, index) => value !== previous[index])
        )
            close();
    },
);
onBeforeUnmount(reset);
defineExpose({ open, options });
</script>

<template>
    <Dialog v-model:visible="visible" header="Quitar de esta pantalla" modal :draggable="false" :style="{ width: '32rem', maxWidth: '96vw' }"
        :breakpoints="{ '575px': '96vw' }" @hide="reset">
        <form class="flex flex-col gap-3" @submit.prevent="submit">
            <p class="m-0 text-sm">
                Pantalla: <strong data-testid="menubar-quitar-pantalla">{{ screenLabel || currentScreen }}</strong>
            </p>
            <Message severity="warn" :closable="false">
                Este cambio modifica la configuración compartida del menú: el elemento dejará de aparecer en esta pantalla
                para todos los usuarios. Sus otras pantallas no cambian y el elemento no se elimina.
            </Message>
            <label id="menubar-quitar-label" class="text-sm font-medium">Elemento que se quitará</label>
            <Listbox v-model="selected" :options="options" optionLabel="label" optionValue="value" aria-labelledby="menubar-quitar-label"
                listStyle="max-height: 16rem" class="w-full" :disabled="form.processing">
                <template #option="{ option }">
                    <span class="flex items-center gap-2">
                        <i v-if="option.group" class="pi pi-folder text-xs" aria-hidden="true"></i>
                        <span>{{ option.label }}</span>
                    </span>
                </template>
                <template #empty>No hay elementos del menú en esta pantalla.</template>
            </Listbox>
            <Message v-if="chosen?.group" severity="info" :closable="false" data-testid="menubar-quitar-grupo">
                «{{ chosen.nombre }}» es un grupo: aparece en esta pantalla mientras contenga
                elementos asignados aquí ({{ chosen.acciones.map(label => `«${label}»`).join(", ") }}). Quítalos para ocultarlo.
            </Message>
            <Message v-if="form.errors.screen" severity="error" :closable="false" role="alert">{{ form.errors.screen }}</Message>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link v-if="canRead" :href="route('admin.menubar-items.index')" class="k-quitar-enlace text-sm underline">Administrar menú</Link>
                <span v-else></span>
                <div class="flex flex-wrap gap-2">
                    <Button type="button" label="Cancelar" severity="secondary" text class="k-quitar-boton" @click="close" />
                    <Button type="submit" label="Quitar de esta pantalla" severity="danger" class="k-quitar-boton"
                        :disabled="!chosen || chosen.group || form.processing" :loading="form.processing" />
                </div>
            </div>
        </form>
    </Dialog>
</template>

<style scoped>
@media (max-width: 767px), (pointer: coarse) {
    .k-quitar-boton, .k-quitar-enlace { min-height: 44px; }
    .k-quitar-enlace { display: inline-flex; align-items: center; }
}
</style>
