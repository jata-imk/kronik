<script setup>
import { computed } from "vue";

const props = defineProps({
    channels: Array,
    states: Array,
    selected: String,
    form: Object,
    editing: Boolean,
    canManage: Boolean,
    canTest: Boolean,
    smsConfiguration: Object,
});
defineEmits(["select", "edit", "cancel", "save", "toggle", "test"]);
const current = computed(() =>
    props.states.find((item) => item.channel === props.selected),
);
const approvalOptions = [
    { label: "Pendiente de revisión", value: "unverified" },
    { label: "En preparación para pruebas", value: "testing" },
    { label: "Aprobado para este uso", value: "approved" },
    { label: "Uso rechazado", value: "rejected" },
];
const date = (value) =>
    value
        ? new Date(value).toLocaleString("es-MX")
        : "Sin comprobación registrada";
</script>

<template>
    <section class="space-y-5" aria-labelledby="channels-title">
        <div>
            <h2 id="channels-title" class="text-lg font-semibold">
                Prepara tus canales
            </h2>
            <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                Elige un canal para ver qué está listo y qué falta antes de
                usarlo.
            </p>
        </div>
        <div class="grid min-w-0 gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
            <div class="space-y-1" aria-label="Canales disponibles">
                <Button
                    v-for="item in states"
                    :key="item.channel"
                    type="button"
                    text
                    class="!w-full !justify-start !rounded-lg !p-4 !text-left"
                    :class="
                        selected === item.channel
                            ? '!bg-primary-50 dark:!bg-primary-950'
                            : '!text-surface-700 dark:!text-surface-200'
                    "
                    :aria-pressed="selected === item.channel"
                    @click="$emit('select', item.channel)"
                >
                    <span
                        :class="[
                            'pi mt-1 text-lg',
                            {
                                email: 'pi-envelope',
                                sms: 'pi-mobile',
                                whatsapp: 'pi-whatsapp',
                            }[item.channel],
                        ]"
                        aria-hidden="true"
                    />
                    <span class="min-w-0"
                        ><span class="block font-semibold">{{
                            item.label
                        }}</span
                        ><span
                            class="mt-1 block text-xs font-normal text-surface-600 dark:text-surface-300"
                            >{{ item.status }}</span
                        ></span
                    >
                </Button>
            </div>
            <div v-if="current" class="min-w-0 space-y-5">
                <header
                    class="flex flex-wrap items-start justify-between gap-3 border-b border-surface-200 pb-5 dark:border-surface-700"
                >
                    <div>
                        <h3 class="text-xl font-semibold">
                            {{ current.label }}
                        </h3>
                        <p
                            class="mt-2 text-sm text-surface-600 dark:text-surface-300"
                        >
                            {{ current.description }}
                        </p>
                    </div>
                    <Tag :value="current.status" :severity="current.severity" />
                </header>
                <div
                    class="grid gap-x-6 gap-y-4 sm:grid-cols-2"
                    aria-label="Preparación del canal"
                >
                    <div
                        v-for="check in [
                            {
                                label: 'Preparación técnica',
                                ok: current.configured,
                                yes: 'Configuración disponible',
                                no: 'Requiere preparación',
                            },
                            {
                                label: 'Aprobación de uso',
                                ok: current.approved,
                                yes: 'Aprobado para los avisos',
                                no: 'Falta aprobación',
                            },
                            {
                                label: 'Este equipo',
                                ok: current.team_enabled,
                                yes: 'Canal habilitado',
                                no: 'Canal desactivado',
                            },
                            {
                                label: 'Permiso del entorno',
                                ok: current.environment_enabled,
                                yes: 'Permite envíos',
                                no: 'Envíos externos bloqueados',
                            },
                        ]"
                        :key="check.label"
                    >
                        <p
                            class="text-xs text-surface-500 dark:text-surface-400"
                        >
                            {{ check.label }}
                        </p>
                        <p class="mt-1 flex items-center gap-2 text-sm">
                            <i
                                :class="[
                                    'pi',
                                    check.ok
                                        ? 'pi-check-circle text-primary'
                                        : 'pi-minus-circle text-surface-400',
                                ]"
                                aria-hidden="true"
                            />{{ check.ok ? check.yes : check.no }}
                        </p>
                    </div>
                </div>
                <Message
                    v-if="current.blockers.length"
                    severity="warn"
                    :closable="false"
                >
                    <p class="font-medium">Todavía no puede enviar avisos</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                        <li v-for="reason in current.blockers" :key="reason">
                            {{ reason }}
                        </li>
                    </ul>
                </Message>
                <p
                    v-else
                    class="text-sm text-surface-600 dark:text-surface-300"
                >
                    La preparación del canal está completa. Cada aviso también
                    requiere una regla activa y el consentimiento
                    correspondiente.
                </p>
                <div class="flex flex-wrap items-center gap-3" v-if="!editing">
                    <Button
                        v-if="canManage"
                        label="Configurar canal"
                        icon="pi pi-sliders-h"
                        @click="$emit('edit')"
                    />
                    <Button
                        v-if="canTest"
                        label="Ir a Pruebas"
                        severity="secondary"
                        outlined
                        @click="$emit('test')"
                    />
                    <p v-if="!canManage" class="text-sm text-surface-500">
                        Consulta disponible. Solicita al responsable del equipo
                        los cambios necesarios.
                    </p>
                </div>
                <Fieldset
                    :legend="
                        editing
                            ? 'Editar configuración del equipo'
                            : 'Configuración del equipo'
                    "
                    :toggleable="!editing"
                    :collapsed="!editing"
                >
                    <form class="space-y-4" @submit.prevent="$emit('save')">
                        <div class="flex items-center justify-between gap-3">
                            <h4 class="font-semibold">
                                {{
                                    editing
                                        ? "Configurar canal"
                                        : "Configuración del equipo"
                                }}
                            </h4>
                            <Tag
                                :value="editing ? 'Edición' : 'Solo consulta'"
                                severity="secondary"
                            />
                        </div>
                        <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                            <div v-if="selected !== 'sms'" class="grid gap-2">
                                <label for="channel-sender">{{
                                    selected === "email"
                                        ? "Correo remitente"
                                        : "Número de Meta: identificador"
                                }}</label
                                ><InputText
                                    id="channel-sender"
                                    v-model="form.sender"
                                    :readonly="!editing"
                                    :invalid="!!form.errors.sender"
                                    autocomplete="off"
                                /><small
                                    class="text-red-600 dark:text-red-400"
                                    v-if="form.errors.sender"
                                    >{{ form.errors.sender }}</small
                                >
                            </div>
                            <div class="grid gap-2">
                                <label for="channel-approval"
                                    >Aprobación de uso</label
                                ><Select
                                    inputId="channel-approval"
                                    aria-label="Aprobación de uso"
                                    v-model="form.eligibility"
                                    :options="approvalOptions"
                                    optionLabel="label"
                                    optionValue="value"
                                    :disabled="!editing"
                                    :invalid="!!form.errors.eligibility"
                                />
                            </div>
                            <div class="grid gap-2 sm:col-span-2">
                                <label for="channel-reference"
                                    >Referencia de aprobación</label
                                ><InputText
                                    id="channel-reference"
                                    v-model="form.eligibility_reference"
                                    :readonly="!editing"
                                    :invalid="
                                        !!form.errors.eligibility_reference
                                    "
                                    placeholder="Folio o referencia interna"
                                /><small class="text-surface-500"
                                    >Registra la referencia de la autorización
                                    para este uso.</small
                                >
                            </div>
                        </div>
                        <Message
                            v-if="selected === 'sms'"
                            severity="info"
                            :closable="false"
                            data-testid="sms-environment"
                            >El responsable técnico prepara la conexión y el
                            remitente SMS. Aquí solo se configura su uso por el
                            equipo.</Message
                        >
                        <Message
                            v-if="selected === 'email'"
                            severity="info"
                            :closable="false"
                            >Se utiliza el servicio de correo de la financiera.
                            Su preparación técnica corresponde al responsable
                            del sistema.</Message
                        >
                        <Fieldset
                            v-if="selected === 'whatsapp' && editing"
                            legend="Configuración técnica existente de Meta"
                            toggleable
                            collapsed
                        >
                            <p class="mb-3 text-sm">
                                Solo para el responsable técnico. Deja vacío
                                para conservar las credenciales guardadas.
                            </p>
                            <label for="meta-settings" class="mb-2 block"
                                >Configuración del proveedor</label
                            ><Textarea
                                id="meta-settings"
                                v-model="form.secret"
                                rows="3"
                                class="w-full"
                                autocomplete="off"
                            />
                            <small
                                v-if="form.errors.secret"
                                class="text-red-600 dark:text-red-400"
                                >{{ form.errors.secret }}</small
                            >
                        </Fieldset>
                        <Message
                            v-if="Object.keys(form.errors).length"
                            severity="error"
                            :closable="false"
                            >{{ Object.values(form.errors).join(" ") }}</Message
                        >
                        <div v-if="editing" class="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                label="Guardar canal"
                                :loading="form.processing"
                            /><Button
                                type="button"
                                label="Cancelar"
                                severity="secondary"
                                text
                                :disabled="form.processing"
                                @click="$emit('cancel')"
                            />
                        </div>
                    </form>
                </Fieldset>
                <div
                    v-if="canManage && !editing"
                    class="flex flex-wrap items-center gap-3 border-t border-surface-200 pt-4 dark:border-surface-700"
                >
                    <Message
                        v-if="Object.keys(form.errors).length"
                        severity="error"
                        :closable="false"
                    >{{ Object.values(form.errors).join(" ") }}</Message>
                    <Button
                        :label="
                            current.team_enabled
                                ? 'Desactivar canal'
                                : 'Habilitar canal para este equipo'
                        "
                        :severity="
                            current.team_enabled ? 'danger' : 'secondary'
                        "
                        outlined
                        :loading="form.processing"
                        :disabled="
                            !current.team_enabled &&
                            (!current.approved ||
                                !channels.some(
                                    (item) => item.channel === selected,
                                ) ||
                                (selected !== 'email' && !current.configured))
                        "
                        @click="$emit('toggle')"
                    />
                    <p class="max-w-xl text-xs text-surface-500">
                        Habilitar el canal no activa reglas ni cambia los
                        permisos del entorno.
                    </p>
                </div>
                <Fieldset
                    legend="Comprobación y detalles del canal"
                    toggleable
                    collapsed
                >
                    <p class="text-sm">
                        Última comprobación exitosa de conexión:
                        {{ date(current.checked_at) }}.
                    </p>
                    <p class="mt-2 text-sm">
                        {{
                            selected === "email"
                                ? "La prueba de correo comprueba la aceptación por el servidor, no la llegada al buzón."
                                : "Una comprobación correcta describe ese momento; no garantiza conexión permanente ni entrega de mensajes."
                        }}
                    </p>
                    <p v-if="selected === 'sms'" class="mt-2 text-sm">
                        Máximo dos segmentos por aviso. La confirmación externa
                        de entrega permanece pendiente.
                    </p>
                    <a
                        class="mt-3 inline-block text-sm text-primary underline"
                        href="https://github.com/jata-imk/kronik/blob/feat/comunicaciones-notificaciones/docs/how-to/preparar-comunicaciones-vps.md"
                        target="_blank"
                        rel="noopener noreferrer"
                        >Guía para el responsable técnico</a
                    >
                </Fieldset>
            </div>
        </div>
    </section>
</template>
