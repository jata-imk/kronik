<script setup>
import { computed } from "vue";
import ChannelEmailFields from "./ChannelEmailFields.vue";
import ChannelStepper from "./ChannelStepper.vue";
import {
    canCheckChannelConnection,
    canEnableChannel,
} from "./channelFormConfig";
import { resolveChannelAction } from "./channelStepperAction";

const props = defineProps({
    channels: Array,
    states: Array,
    emailConfiguration: { type: Object, default: () => ({}) },
    selected: String,
    form: Object,
    editing: Boolean,
    canManage: Boolean,
    canTest: Boolean,
});
defineEmits(["select", "edit", "cancel", "save", "toggle", "test"]);
const current = computed(() =>
    props.states.find((item) => item.channel === props.selected),
);
const channelRecord = computed(() =>
    props.channels.find((item) => item.channel === props.selected),
);
const defaultEmailFromName = computed(
    () => props.emailConfiguration?.default_from_name || "Kronik",
);
const canEnable = computed(() =>
    canEnableChannel(current.value, channelRecord.value),
);
const canCheck = computed(() =>
    canCheckChannelConnection(props.selected, channelRecord.value),
);
const primaryAction = computed(() =>
    resolveChannelAction({
        state: current.value,
        editing: props.editing,
        canManage: props.canManage,
        canTest: props.canTest,
        canEnable: canEnable.value,
        canCheck: canCheck.value,
        processing: props.form.processing,
    }),
);
const stepperOffersEdit = computed(() => primaryAction.value?.event === "edit");
const stepperOffersTest = computed(() => primaryAction.value?.event === "test");
const panelErrors = computed(() =>
    Object.entries(props.form.errors ?? {})
        .filter(([key]) => key !== "team_id")
        .map(([, value]) => value),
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
                            item.icon ||
                                {
                                    email: 'pi-envelope',
                                    sms: 'pi-mobile',
                                    whatsapp: 'pi-whatsapp',
                                }[item.channel] ||
                                'pi-send',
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
                <ChannelStepper
                    :state="current"
                    :editing="editing"
                    :canManage="canManage"
                    :canTest="canTest"
                    :canEnable="canEnable"
                    :canCheck="canCheck"
                    :processing="form.processing"
                    @edit="$emit('edit')"
                    @toggle="$emit('toggle')"
                    @test="$emit('test')"
                />
                <Message
                    v-if="!editing && panelErrors.length"
                    severity="error"
                    :closable="false"
                    >{{ panelErrors.join(" ") }}</Message
                >
                <Fieldset
                    :legend="
                        editing
                            ? 'Editar configuración del equipo'
                            : 'Configuración del equipo'
                    "
                    :toggleable="!editing"
                    :collapsed="!editing"
                >
                    <form
                        class="space-y-4"
                        novalidate
                        @submit.prevent="$emit('save')"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h4 class="font-semibold">
                                {{
                                    editing
                                        ? "Configurar canal"
                                        : "Configuración del equipo"
                                }}
                            </h4>
                            <div class="flex flex-wrap items-center gap-2">
                                <Button
                                    v-if="
                                        canManage &&
                                        !editing &&
                                        !stepperOffersEdit
                                    "
                                    type="button"
                                    label="Editar configuración"
                                    icon="pi pi-sliders-h"
                                    severity="secondary"
                                    outlined
                                    size="small"
                                    @click="$emit('edit')"
                                />
                                <Tag
                                    :value="
                                        editing ? 'Edición' : 'Solo consulta'
                                    "
                                    severity="secondary"
                                />
                            </div>
                        </div>
                        <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                            <ChannelEmailFields
                                v-if="selected === 'email'"
                                v-model:fromName="form.from_name"
                                v-model:replyTo="form.reply_to"
                                :defaultFromName="defaultEmailFromName"
                                :errors="form.errors"
                                :editing="editing"
                            />
                            <div
                                v-if="selected === 'whatsapp'"
                                class="grid gap-2"
                            >
                                <label for="channel-sender"
                                    >Identificador del número de WhatsApp</label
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
                                /><small
                                    class="text-surface-500 dark:text-surface-400"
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
                            >La conexión y el remitente de SMS se configuran
                            fuera de esta pantalla. Aquí solo registras la
                            aprobación y el uso para este equipo.</Message
                        >
                        <Message
                            v-if="selected === 'email'"
                            severity="info"
                            :closable="false"
                            data-testid="email-environment"
                            >La conexión y la dirección institucional de envío
                            se configuran fuera de esta pantalla. Aquí puedes
                            personalizar opcionalmente el nombre visible, el
                            correo para respuestas y la aprobación de este
                            equipo.</Message
                        >
                        <Fieldset
                            v-if="selected === 'whatsapp' && editing"
                            legend="Credenciales de conexión de WhatsApp"
                            toggleable
                            collapsed
                        >
                            <p class="mb-3 text-sm">
                                Deja este campo vacío si deseas conservar la
                                conexión guardada.
                            </p>
                            <label for="meta-settings" class="mb-2 block"
                                >Datos de conexión de WhatsApp</label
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
                            v-if="editing && Object.keys(form.errors).length"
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
                    v-if="canManage && !editing && current.team_enabled"
                    class="flex flex-wrap items-center gap-3 border-t border-surface-200 pt-4 dark:border-surface-700"
                >
                    <Button
                        label="Desactivar canal"
                        severity="danger"
                        outlined
                        :loading="form.processing"
                        @click="$emit('toggle')"
                    />
                    <p
                        class="max-w-xl text-xs text-surface-500 dark:text-surface-400"
                    >
                        Desactivar el canal detiene los avisos pendientes sin
                        borrar la configuración.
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
                                ? "La prueba de correo confirma que el servicio aceptó el mensaje, pero no garantiza que haya llegado a la bandeja de entrada."
                                : "Una comprobación exitosa solo refleja ese momento; no garantiza disponibilidad permanente ni entrega de mensajes."
                        }}
                    </p>
                    <p v-if="selected === 'sms'" class="mt-2 text-sm">
                        Cada aviso SMS admite hasta dos segmentos de texto. La
                        confirmación automática de entrega aún no está
                        disponible.
                    </p>
                    <Button
                        v-if="canTest && !editing && !stepperOffersTest"
                        type="button"
                        label="Ir a Pruebas"
                        text
                        size="small"
                        class="mt-3 !px-0"
                        @click="$emit('test')"
                    />
                </Fieldset>
            </div>
        </div>
    </section>
</template>
