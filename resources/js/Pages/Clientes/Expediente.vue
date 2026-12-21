<script setup>
import Sociedad from "./Partials/Sociedad.vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { discardMessage } from "@/Utils/unsavedChanges";
import { formatDateOnly } from "@/Utils/date";
import axios from "axios";
import {
    BadgeCheck,
    Download,
    Eye,
    FileArchive,
    FileCheck2,
    FileClock,
    FileText,
    Landmark,
    Link2,
    Pencil,
    Plus,
    ShieldCheck,
    ShieldX,
    Trash2,
    Upload,
    UserRound,
    UsersRound,
    WalletCards,
} from "lucide-vue-next";
import { useConfirm } from "primevue/useconfirm";
import { useToast } from "primevue/usetoast";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";

import DocumentFileInput from "@/Components/Documents/DocumentFileInput.vue";
import DocumentVersionStatus from "@/Components/Documents/DocumentVersionStatus.vue";
import PrivateDocumentViewer from "@/Components/Documents/PrivateDocumentViewer.vue";
import { documentVersionChain } from "@/Composables/documentHistory";
import { useOpcionesRemotas } from "@/Composables/useOpcionesRemotas";
import { useAsyncPolling } from "@/Composables/useAsyncPolling";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";

const props = defineProps({
    politicaDocumental: Object, versionPerfil:String, renovaciones:{type:Array,default:()=>[]},
    pendientes:{type:Array,default:()=>[]}, solicitudId:Number, pendienteElegido:String,
    requisitoPm: Object,
    cliente: { type: Object, required: true },
    sociedad: { type: Object, default: null },
    relaciones: { type: Array, default: () => [] },
    clientesDisponibles: { type: Array, default: () => [] },
    resumen: { type: Object, required: true },
    opciones: { type: Object, required: true },
    can: { type: Object, required: true },
    documentoSolicitud: { type: Object, default: null },
    pestanaInicial: { type: String, default: null },
    volverSolicitud: { type: Object, default: null },
    plantillasDocumentos: { type: Array, default: () => [] },
    documentosGenerados: {
        type: Object,
        default: () => ({ data: [], current_page: 1, per_page: 10, total: 0 }),
    },
});

const toast = useToast();
const page = usePage();
const confirm = useConfirm();
const activeTab = ref(props.documentoSolicitud ? "documentos" : props.pestanaInicial ?? "perfil");
const regresoSolicitud = computed(() => props.documentoSolicitud
    ? { folio: props.documentoSolicitud.folio, url: props.documentoSolicitud.volver_url }
    : props.volverSolicitud);
const viewerVisible = ref(false);
const viewer = ref({ url: "", downloadUrl: "", name: "" });
const contextoTitulo = ref(null);
const contextoError = ref("");
const generationDialog = ref(false);

function razon(cliente) {
    return cliente.datos_fiscales?.tipo_persona === "moral" ? (cliente.datos_fiscales.razon_social || "Razón social pendiente") : "";
}
const nombreCompleto = computed(() => razon(props.cliente) ||
    [
        props.cliente.primer_nombre,
        props.cliente.segundo_nombre,
        props.cliente.apellido_paterno,
        props.cliente.apellido_materno,
    ]
        .filter(Boolean)
        .join(" "),
);

const initials = computed(() =>
    props.sociedad ? nombreCompleto.value.slice(0, 2).toUpperCase() : [props.cliente.primer_nombre, props.cliente.apellido_paterno]
        .filter(Boolean)
        .map((part) => part[0])
        .join("")
        .toUpperCase(),
);

const pendientesDocumentales = computed(()=>props.pendientes.filter(r=>r.tipo!=="perfil"));
const revisionEconomica = computed(()=>props.pendientes.find(r=>r.tipo==="perfil"));
const camposPerfil = {ocupacion:"Ocupación", actividad_economica:"Actividad económica", ingresos_mensuales:"Ingresos", egresos_mensuales:"Egresos", origen_recursos:"Origen de recursos"};
const currentDocuments = computed(() =>
    props.cliente.documentos.filter((documento) => documento.es_actual && (documento.nombre_original || !props.politicaDocumental?.numero || props.documentoSolicitud || pendientesDocumentales.value.some(r=>r.documento===documento.id))),
);

const visibleDocuments = computed(() => {
    const actuales = props.sociedad ? [...currentDocuments.value].sort((a,b) => (a.participacion_id ?? 0) - (b.participacion_id ?? 0)) : currentDocuments.value;
    const contexto = props.documentoSolicitud;
    if (!contexto || actuales.some(esDocumentoContexto)) return actuales;
    const seleccionado = props.cliente.documentos.find(item => item.id === contexto.documento?.id);
    return [seleccionado ?? { ...contexto.documento, tipo: contexto.tipo, estado: contexto.documento?.estado ?? "pendiente" }, ...actuales];
});
function esDocumentoContexto(documento) {
    const contexto = props.documentoSolicitud;
    return !!contexto && (contexto.documento
        ? documento.id === contexto.documento.id
        : !documento.id && documento.tipo === contexto.tipo);
}
function puedeCargarDocumento(documento) {
    if (titular(documento)?.hasta) return false;
    return !!props.can.update && (props.documentoSolicitud
        ? esDocumentoContexto(documento) && !!props.documentoSolicitud.carga_url
        : true);
}
function puedeRevisarDocumento(documento) {
    return !!props.can.update && (props.documentoSolicitud
        ? esDocumentoContexto(documento) && !!props.documentoSolicitud.revision_url
        : ["recibido", "validado"].includes(documento.estado));
}
function vigenciaDocumento(documento) {
    if (!documento.nombre_original) return "";
    if (!documento.vence_en) return "Sin fecha de vencimiento registrada";
    // A calendar date must not move to the previous day in a negative UTC offset.
    const fecha = String(documento.vence_en).slice(0, 10).split("-").reverse().join("/");
    return `${documento.fecha_vencida ? "Venció el" : "Válido hasta el"} ${fecha}`;
}
function siguientePasoDocumento(documento) {
    if (documento.nombre_original && documento.archivo_disponible === false) {
        const aviso = "El archivo registrado no está disponible.";
        return puedeCargarDocumento(documento) ? `${aviso} Puedes sustituirlo.` : aviso;
    }
    if (documento.es_actual === false || (esDocumentoContexto(documento) && !props.documentoSolicitud.revision_vigente)) return "";
    if (documento.fecha_vencida) return "Necesitas sustituirlo por un documento vigente.";
    if (documento.estado === "recibido" && documento.archivo_disponible !== false) return "Falta revisar el archivo y aprobarlo o rechazarlo.";
    return "";
}

const historyFor = (documento) =>
    documentVersionChain(props.cliente.documentos, documento);

const generationOptions = computed(() =>
    props.plantillasDocumentos.flatMap((template) =>
        template.versiones.map((version) => ({
            label: `${template.nombre} · v${version.numero}`,
            value: version.id,
            tipo: template.tipo,
        })),
    ),
);

const selectedGeneration = computed(() =>
    generationOptions.value.find(
        (option) => option.value === generationForm.version_id,
    ),
);

const generationForm = useForm({
    version_id: null,
    garantia_id: null,
    idempotency_key: crypto.randomUUID(),
    confirm_duplicate: false,
});

const generationMatch = ref(null);
const generationCheckLoading = ref(false);
let generationCheckRequest;

function openGeneration() {
    generationForm.defaults({ version_id: null, garantia_id: null, idempotency_key: crypto.randomUUID(), confirm_duplicate: false });
    generationForm.reset();
    generationForm.clearErrors();
    generationMatch.value = null;
    generationDialog.value = true;
}

async function checkExistingGeneration() {
    generationCheckRequest?.abort();
    generationMatch.value = null;
    generationForm.confirm_duplicate = false;
    generationForm.clearErrors("confirm_duplicate", "version_id");

    if (
        !generationDialog.value ||
        !generationForm.version_id ||
        (selectedGeneration.value?.tipo === "garantia" &&
            !generationForm.garantia_id)
    ) {
        generationCheckLoading.value = false;
        return;
    }

    const controller = new AbortController();
    generationCheckRequest = controller;
    generationCheckLoading.value = true;
    try {
        const { data } = await axios.get(
            route("documentos-generados.existing", props.cliente.id),
            {
                params: {
                    version_id: generationForm.version_id,
                    garantia_id: generationForm.garantia_id || undefined,
                },
                signal: controller.signal,
            },
        );
        generationMatch.value = data.documento;
    } catch (error) {
        if (!axios.isCancel(error)) {
            toast.add({
                severity: "error",
                summary: "No se pudo comprobar el historial",
                detail: "Inténtalo nuevamente antes de generar el documento.",
                life: 4000,
            });
        }
    } finally {
        if (generationCheckRequest === controller)
            generationCheckLoading.value = false;
    }
}

watch(
    () => generationForm.version_id,
    () => {
        if (selectedGeneration.value?.tipo !== "garantia")
            generationForm.garantia_id = null;
    },
);

watch(
    () => [
        generationDialog.value,
        generationForm.version_id,
        generationForm.garantia_id,
    ],
    checkExistingGeneration,
);

onBeforeUnmount(() => generationCheckRequest?.abort());

function generateDocument() {
    generationForm.post(route("documentos-generados.store", props.cliente.id), {
        preserveScroll: true,
        onSuccess: () => {
            generationDialog.value = false;
            toast.add({
                severity: "success",
                summary: "Generación solicitada",
                detail: "El PDF se está preparando de forma segura.",
                life: 4000,
            });
            changeGeneratedPage({ page: 0 });
        },
        onError: (errors) =>
            toast.add({
                severity: "error",
                summary: "No se pudo generar",
                detail: Object.values(errors)[0] ?? "Revisa los datos.",
                life: 5000,
            }),
    });
}

const activeGenerationStates = new Set(["pendiente", "procesando"]);
const pendingGenerationIds = computed(() =>
    props.can.read_documents
        ? (props.documentosGenerados.data ?? [])
              .filter((document) => activeGenerationStates.has(document.estado))
              .map((document) => document.id)
        : [],
);
const pendingGenerationKey = computed(() =>
    [...pendingGenerationIds.value].sort().join(","),
);

const documentRefreshProps = ["documentosGenerados", "cliente", "documentoSolicitud", "can", "resumen", "auth", "sociedad",
    "politicaDocumental", "versionPerfil", "renovaciones", "pendientes", "solicitudId", "volverSolicitud", "requisitoPm"];
function reloadGeneratedDocuments() {
    return new Promise((resolve) => {
        router.reload({
            only: documentRefreshProps,
            preserveScroll: true,
            preserveState: true,
            onFinish: resolve,
        });
    });
}

function changeGeneratedPage({ page: indice }) {
    router.get(
        page.url,
        { pestana: "documentos", documentos_page: indice + 1 },
        {
            only: documentRefreshProps,
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

const {
    isPolling: isGenerationPolling,
    timedOut: generationPollingTimedOut,
    lastError: generationPollingError,
    start: startGenerationPolling,
    reset: resetGenerationPolling,
} = useAsyncPolling(
    async () => {
        const ids = pendingGenerationIds.value;
        if (!ids.length) return false;

        const responses = await Promise.all(
            ids.map((id) =>
                axios.get(route("documentos-generados.status", id)),
            ),
        );
        const hasFinished = responses.some(
            ({ data }) => !activeGenerationStates.has(data.estado),
        );

        if (hasFinished) await reloadGeneratedDocuments();

        return pendingGenerationIds.value.length > 0;
    },
    {
        intervalMs: 2000,
        timeoutMs: 90000,
        maxConsecutiveErrors: 3,
        onTimeout: () =>
            toast.add({
                severity: "warn",
                summary: "Seguimiento pausado",
                detail: "La generación puede continuar en segundo plano. Actualiza el estado cuando quieras comprobarla.",
                life: 6500,
            }),
        onError: () =>
            toast.add({
                severity: "error",
                summary: "Sin actualización automática",
                detail: "No fue posible consultar el estado. La generación no fue cancelada.",
                life: 6500,
            }),
    },
);

watch(
    pendingGenerationKey,
    (current, previous) => {
        if (!current) {
            resetGenerationPolling();
            return;
        }

        startGenerationPolling({ restart: current !== previous });
    },
    { immediate: true },
);

async function retryGenerationPolling() {
    await reloadGeneratedDocuments();
    if (pendingGenerationIds.value.length) {
        startGenerationPolling({ restart: true });
    }
}

function openViewer(url, downloadUrl, name) {
    viewer.value = { url, downloadUrl, name };
    viewerVisible.value = true;
}

const candidates = useOpcionesRemotas(() => props.clientesDisponibles, () => route("clientes.expediente.clientes", props.cliente.id), () => linkForm.cliente_vinculado_id);
const candidateOptions = computed(() =>
    candidates.options.value.map((cliente) => ({
        id: cliente.id,
        label: razon(cliente) || [
            cliente.primer_nombre,
            cliente.segundo_nombre,
            cliente.apellido_paterno,
            cliente.apellido_materno,
        ]
            .filter(Boolean)
            .join(" "),
        rfc: cliente.datos_fiscales?.rfc ?? "Sin RFC",
    })),
);

const relatedClientOptions = computed(() => {
    const options = new Map();

    for (const relacion of props.relaciones) {
        const related = relacion.cliente;
        if (!related || options.has(related.id)) continue;

        options.set(related.id, {
            id: related.id,
            label: razon(related) || [
                related.primer_nombre,
                related.segundo_nombre,
                related.apellido_paterno,
                related.apellido_materno,
            ]
                .filter(Boolean)
                .join(" "),
            rfc: related.datos_fiscales?.rfc ?? "Sin RFC",
        });
    }

    return [...options.values()];
});

const datosPerfil = () => ({
    ocupacion: props.cliente.ocupacion ?? "",
    actividad_economica: props.cliente.actividad_economica ?? "",
    ingresos_mensuales: props.cliente.ingresos_mensuales
        ? Number(props.cliente.ingresos_mensuales)
        : null,
    egresos_mensuales: props.cliente.egresos_mensuales
        ? Number(props.cliente.egresos_mensuales)
        : null,
    origen_recursos: props.cliente.origen_recursos ?? "",
});

const profileForm = useForm(datosPerfil());
watch([() => props.cliente.id, () => props.versionPerfil, () => props.can.update], () => {
    profileForm.cancel();
    profileForm.defaults(datosPerfil());
    profileForm.reset();
    profileForm.clearErrors();
});
const declaredFlow = computed(
    () =>
        (profileForm.ingresos_mensuales ?? 0) -
        (profileForm.egresos_mensuales ?? 0),
);

const clases = {
    acta: "Acta constitutiva", poder: "Poder", reforma: "Reforma societaria",
    identificacion: "Identificación oficial", domicilio: "Comprobante de domicilio",
    fiscal: "Constancia fiscal", composicion: "Composición societaria",
    financiero: "Información financiera", otro: "Otro documento",
};
const titular = (doc) => props.sociedad?.participantes.find(p => p.id === doc.participacion_id);
function verEvidencia(doc) {
    openViewer(route("clientes.documentos.view", [props.cliente.id, doc.id]), route("clientes.documentos.download", [props.cliente.id, doc.id]), doc.nombre_original);
}
const documentDialog = ref(false);
let cargaSolicitud = null;
const reviewDialog = ref(false);
const selectedDocument = ref(null);
const documentForm = useForm({
    espera_vacio:false, operacion:null, configuracion:null, fecha_recepcion:null, tipo_institucional:null, participante_id:null,
    tipo: "adicional",
    clase_pm: null,
    participacion_id: null,
    nombre: "",
    archivo: null,
    reemplaza_documento_id: null,
    vence_en: null,
    notas: "",
});
const reviewForm = useForm({ estado: "validado", motivo_rechazo: "" });

const referenceDialog = ref(false);
const editingReference = ref(null);
const referenceDefaults = () => ({
    tipo: "personal",
    nombre: "",
    relacion: "",
    empresa: "",
    puesto: "",
    telefono_codigo_pais: "52",
    telefono: "",
    email: "",
    notas: "",
});
const referenceForm = useForm(referenceDefaults());

const linkDialog = ref(false);
const linkForm = useForm({
    cliente_vinculado_id: null,
    rol: "aval",
    notas: "",
});

const guaranteeDialog = ref(false);
const editingGuarantee = ref(null);
const guaranteeDefaults = () => ({
    propietario_cliente_id: null,
    tipo: "prendaria",
    descripcion: "",
    valor_estimado: null,
    moneda: props.opciones.moneda,
    notas: "",
});
const guaranteeForm = useForm(guaranteeDefaults());

const consentDialog = ref(false);
const consentForm = useForm({ poderes: [],
    medio: "firma_autografa",
    otorgado_en: new Date(),
    vence_en: null,
    evidencia: null,
    notas: "",
});
watch(consentDialog, (visible) => {
    if (!visible) return;
    consentForm.defaults({ poderes: [], medio: "firma_autografa", otorgado_en: new Date(), vence_en: null, evidencia: null, notas: "" });
    consentForm.reset();
    consentForm.clearErrors();
});

const expedienteEditors = {
    document: { dialog: documentDialog, form: documentForm },
    generation: { dialog: generationDialog, form: generationForm },
    review: { dialog: reviewDialog, form: reviewForm },
    reference: { dialog: referenceDialog, form: referenceForm },
    link: { dialog: linkDialog, form: linkForm },
    guarantee: { dialog: guaranteeDialog, form: guaranteeForm },
    consent: { dialog: consentDialog, form: consentForm },
};
function closeEditor(name) {
    const { dialog, form } = expedienteEditors[name];
    if (form.isDirty && !window.confirm(discardMessage)) return;
    form.reset();
    form.clearErrors();
    dialog.value = false;
}

const saveProfile = (confirmar=false) => {
    if (!props.can.update) return;
    profileForm.transform(data=>({...data,confirmar:confirmar===true?1:0,operacion:crypto.randomUUID(),version_perfil:props.versionPerfil,configuracion:props.politicaDocumental?.numero})).patch(
        route("clientes.expediente.perfil.update", props.cliente.id),
        formOptions("Perfil economico actualizado"),
    );
};

const reglaCarga = computed(()=>{
    const tipo=documentForm.tipo_institucional ?? documentForm.clase_pm ?? documentForm.tipo;
    const rol=props.pendientes.find(r=>r.participante && r.participante===documentForm.participante_id)?.titular ?? (tipo==="identificacion"?"representante":props.sociedad?"moral":"fisica");
    return props.politicaDocumental?.requisitos.find(r=>r.tipo===tipo && r.titular===rol);
});
const openDocumentUpload = (documento = null, requisito = null) => {
    if (!props.can.update || (props.documentoSolicitud && (!documento || !puedeCargarDocumento(documento)))) return;
    cargaSolicitud = props.documentoSolicitud;
    selectedDocument.value = documento;
    const especial=requisito?.participante || requisito?.tipo.startsWith("propio_");
    const inicial={ espera_vacio:!!documento && !documento.nombre_original, clase_pm: documento ? documento.clase_pm : props.requisitoPm?.clase ?? null, participacion_id: documento ? documento.participacion_id : props.requisitoPm?.titular ?? null, tipo: props.documentoSolicitud?.tipo ?? documento?.tipo ?? "adicional", nombre: documento?.nombre ?? props.requisitoPm?.nombre ?? "", archivo: null, reemplaza_documento_id: documento?.id ?? null, vence_en: null, notas: "",operacion:crypto.randomUUID(),configuracion:props.politicaDocumental?.numero, fecha_recepcion:null,
        tipo_institucional:documento?.tipo_institucional??null, participante_id:requisito?.participante??null };
    if(requisito && !documento){
        inicial.nombre=props.politicaDocumental.tipos[requisito.tipo];
        inicial.clase_pm=null;
        inicial.participacion_id=null;
        if(especial) inicial.tipo_institucional=requisito.tipo;
        else if(props.sociedad) inicial.clase_pm=requisito.tipo;
        else inicial.tipo=requisito.tipo;
    }
    if(requisito?.tipo === "identificacion" && requisito.participacion && (!documento || documento.clase_pm)){
        inicial.tipo_institucional=null;
        inicial.participante_id=null;
        inicial.clase_pm="identificacion";
        inicial.participacion_id=requisito.participacion;
    }
    documentForm.defaults(inicial);
    documentForm.reset();
    documentForm.clearErrors();
    documentDialog.value = true;
};
const uploadDocument = () => {
    if (!props.can.update) return;
    if (props.documentoSolicitud && (!cargaSolicitud?.carga_url || cargaSolicitud.carga_url !== props.documentoSolicitud.carga_url
        || cargaSolicitud.accion !== props.documentoSolicitud.accion)) return;
    const carga = cargaSolicitud;
    documentForm.transform(data => ({
        ...data,
        solicitud_id: data.tipo_institucional ? props.solicitudId : null,
        fecha_recepcion: formatDateOnly(data.fecha_recepcion),
        vence_en: formatDateOnly(data.vence_en),
        ...(carga ? { accion_documental: carga.accion } : {}),
    }));
    documentForm.post(carga?.carga_url ?? route("clientes.documentos.store", props.cliente.id), {
        ...formOptions("Documento recibido", () => {
            documentDialog.value = false;
            documentForm.reset();
        }),
        onError: errors => {
            if (carga && (carga.carga_url !== props.documentoSolicitud?.carga_url || carga.accion !== props.documentoSolicitud?.accion)) {
                contextoError.value = errors.documento ?? errors.archivo ?? "";
                nextTick(() => contextoTitulo.value?.focus());
            }
        },
        forceFormData: true,
    });
};

const openReview = (documento) => {
    if (!puedeRevisarDocumento(documento)) return;
    selectedDocument.value = documento;
    reviewForm.defaults({ estado: documento.estado === "validado" ? "vencido" : "validado", motivo_rechazo: "" });
    reviewForm.reset();
    reviewForm.clearErrors();
    reviewDialog.value = true;
};

const updateDocumentStatus = () => {
    if (!props.can.update || !selectedDocument.value || !puedeRevisarDocumento(selectedDocument.value)) return;
    const contexto = props.documentoSolicitud;
    if (contexto && (!contexto.revision_url || contexto.documento?.id !== selectedDocument.value?.id)) return;
    reviewForm.patch(
        contexto?.revision_url ?? route("clientes.documentos.estado.update", [
            props.cliente.id,
            selectedDocument.value.id,
        ]),
        {
            ...formOptions("Estado documental actualizado", () => {
                reviewDialog.value = false;
                if (contexto) nextTick(() => contextoTitulo.value?.focus());
            }),
            onError: errors => {
                if (contexto && props.documentoSolicitud?.accion !== "revisar") {
                    contextoError.value = errors.documento ?? errors.estado ?? "";
                    reviewDialog.value = false;
                    reviewForm.reset();
                    nextTick(() => contextoTitulo.value?.focus());
                }
            },
        },
    );
};

watch(
    [() => props.cliente.id, () => props.solicitudId, () => props.documentoSolicitud?.volver_url,
        () => props.documentoSolicitud?.tipo, () => props.documentoSolicitud?.documento?.id,
        () => props.documentoSolicitud?.archivo_disponible],
    async () => {
        viewerVisible.value = false;
        viewer.value = { url: "", downloadUrl: "", name: "" };
        contextoError.value = "";
        cargaSolicitud = null;
        documentDialog.value = false;
        reviewDialog.value = false;
        documentForm.reset();
        documentForm.clearErrors();
        reviewForm.reset();
        reviewForm.clearErrors();
        selectedDocument.value = null;
        activeTab.value = props.documentoSolicitud ? "documentos" : props.pestanaInicial ?? "perfil";
        if (!props.documentoSolicitud) return;
        await nextTick();
        contextoTitulo.value?.focus();
    },
    { immediate: true, flush: "post" },
);

watch(
    [() => props.documentoSolicitud?.carga_url, () => props.documentoSolicitud?.accion, () => props.documentoSolicitud?.revision_url, () => props.can.update],
    ([cargaUrl, accion, revisionUrl, puedeActualizar], [cargaAnterior, accionAnterior, revisionAnterior]) => {
        if (!puedeActualizar || (cargaAnterior && (cargaUrl !== cargaAnterior || accion !== accionAnterior))) {
            cargaSolicitud = null;
            documentDialog.value = false;
            documentForm.reset();
            documentForm.clearErrors();
        }
        if (!puedeActualizar || (revisionAnterior && revisionUrl !== revisionAnterior)) {
            reviewDialog.value = false;
            reviewForm.reset();
            reviewForm.clearErrors();
        }
        if (!documentDialog.value && !reviewDialog.value) selectedDocument.value = null;
    },
);

const openReference = (reference = null) => {
    editingReference.value = reference;
    referenceForm.defaults(referenceDefaults());
    referenceForm.reset();
    referenceForm.clearErrors();
    if (reference) {
        Object.assign(referenceForm, {
            tipo: reference.tipo,
            nombre: reference.nombre,
            relacion: reference.relacion ?? "",
            empresa: reference.empresa ?? "",
            puesto: reference.puesto ?? "",
            telefono_codigo_pais: reference.telefono_codigo_pais ?? "52",
            telefono: reference.telefono,
            email: reference.email ?? "",
            notas: reference.notas ?? "",
        });
    }
    referenceForm.defaults();
    referenceForm.reset();
    referenceDialog.value = true;
};

const saveReference = () => {
    const method = editingReference.value ? "put" : "post";
    const url = editingReference.value
        ? route("clientes.referencias.update", [
              props.cliente.id,
              editingReference.value.id,
          ])
        : route("clientes.referencias.store", props.cliente.id);
    referenceForm[method](
        url,
        formOptions("Referencia guardada", () => {
            referenceDialog.value = false;
        }),
    );
};

const saveLink = () => {
    linkForm.post(
        route("clientes.vinculos.store", props.cliente.id),
        formOptions("Persona vinculada", () => {
            linkDialog.value = false;
            linkForm.reset();
        }),
    );
};

const openGuarantee = (guarantee = null) => {
    editingGuarantee.value = guarantee;
    guaranteeForm.defaults(guaranteeDefaults());
    guaranteeForm.reset();
    guaranteeForm.clearErrors();
    guaranteeForm.moneda = props.opciones.moneda;
    if (guarantee) {
        Object.assign(guaranteeForm, {
            propietario_cliente_id: guarantee.propietario_cliente_id,
            tipo: guarantee.tipo,
            descripcion: guarantee.descripcion,
            valor_estimado: guarantee.valor_estimado
                ? Number(guarantee.valor_estimado)
                : null,
            moneda: guarantee.moneda,
            notas: guarantee.notas ?? "",
        });
    }
    guaranteeForm.defaults();
    guaranteeForm.reset();
    guaranteeDialog.value = true;
};

const saveGuarantee = () => {
    const method = editingGuarantee.value ? "put" : "post";
    const url = editingGuarantee.value
        ? route("clientes.garantias.update", [
              props.cliente.id,
              editingGuarantee.value.id,
          ])
        : route("clientes.garantias.store", props.cliente.id);
    guaranteeForm[method](
        url,
        formOptions("Garantia guardada", () => {
            guaranteeDialog.value = false;
        }),
    );
};

const saveConsent = () => {
    consentForm.post(
        route("clientes.consentimientos-sic.store", props.cliente.id),
        {
            ...formOptions("Consentimiento SIC registrado", () => {
                consentDialog.value = false;
                consentForm.defaults({ medio: "firma_autografa", otorgado_en: new Date(), vence_en: null, evidencia: null, notas: "" });
                consentForm.reset();
            }),
            forceFormData: true,
        },
    );
};

const confirmDelete = (message, url, success) => {
    confirm.require({
        message,
        header: "Confirmar cambio",
        icon: "pi pi-exclamation-triangle",
        rejectLabel: "Cancelar",
        acceptLabel: "Confirmar",
        acceptClass: "p-button-danger",
        accept: () =>
            router.delete(url, {
                preserveScroll: true,
                onSuccess: () => notify(success),
                onError: (errors) =>
                    toast.add({
                        severity: "error",
                        summary: "No se pudo completar el cambio",
                        detail:
                            Object.values(errors)[0] ??
                            "Revise la información e intente nuevamente.",
                        life: 4500,
                    }),
            }),
    });
};

const revokeConsent = (consent) => {
    confirm.require({
        message:
            "El consentimiento quedara revocado y se conservara su evidencia.",
        header: "Revocar consentimiento",
        icon: "pi pi-ban",
        rejectLabel: "Cancelar",
        acceptLabel: "Revocar",
        acceptClass: "p-button-danger",
        accept: () =>
            router.patch(
                route("clientes.consentimientos-sic.revoke", [
                    props.cliente.id,
                    consent.id,
                ]),
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => notify("Consentimiento revocado"),
                },
            ),
    });
};

function formOptions(message, afterSuccess = null) {
    return {
        preserveScroll: true,
        onSuccess: () => {
            notify(message);
            afterSuccess?.();
        },
    };
}

function notify(detail) {
    toast.add({
        severity: "success",
        summary: "Expediente actualizado",
        detail,
        life: 2800,
    });
}

function download(url) {
    window.location.assign(url);
}

function viewRelatedClient(id) {
    router.visit(route("clientes.expediente.show", id));
}

function optionLabel(options, value) {
    return options.find((option) => option.value === value)?.label ?? value;
}

function statusSeverity(status) {
    return {
        pendiente: "secondary",
        recibido: "info",
        validado: "success",
        rechazado: "danger",
        vencido: "warn",
    }[status];
}

function statusIcon(status) {
    return {
        pendiente: "pi pi-clock",
        recibido: "pi pi-inbox",
        validado: "pi pi-check-circle",
        rechazado: "pi pi-times-circle",
        vencido: "pi pi-calendar-times",
    }[status];
}

function formatDate(value) {
    if (!value) return "Sin fecha";
    return new Intl.DateTimeFormat("es-MX", { dateStyle: "medium" }).format(
        new Date(value),
    );
}

function formatCurrency(value, currency = props.opciones.moneda) {
    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency,
    }).format(Number(value ?? 0));
}
</script>

<template>
    <AppLayout :title="`Expediente de ${nombreCompleto}`">
        <ConfirmDialog />

        <div class="dossier-shell">
            <header class="dossier-header">
                <div class="identity-lockup">
                    <div class="identity-mark">{{ initials }}</div>
                    <div class="min-w-0">
                        <p class="eyebrow">Expediente KYC · Cliente #{{ cliente.id }}</p>
                        <h1>{{ nombreCompleto }}</h1>
                        <div v-if="sociedad" class="flex flex-wrap gap-2 items-center my-2">
                            <Tag :severity="sociedad.faltantes.length ? 'warn' : 'info'" :value="sociedad.estado" />
                            <span>Responsable · {{ cliente.sucursal?.nombre }}</span>
                        </div>
                        <div class="identity-meta">
                            <span>{{ cliente.datos_fiscales?.rfc || "RFC pendiente" }}</span>
                            <span>{{ cliente.email }}</span>
                            <span>{{ cliente.telefono }}</span>
                        </div>
                    </div>
                </div>
                <div class="header-actions">
                    <Button
                        v-if="page.props.auth.is_super_admin || (page.props.auth.permissions?.['create-solicitudes'] && page.props.auth.permissions?.['read-solicitudes'])"
                        label="Nueva solicitud"
                        @click="router.visit(route('solicitudes.create', { cliente_id: cliente.id }))"
                    />
                    <Button
                        v-if="page.props.auth.is_super_admin || page.props.auth.permissions?.['create-cotizaciones']"
                        label="Nueva cotización"
                        severity="secondary"
                        outlined
                        @click="router.visit(route('cotizaciones.create', { cliente_id: cliente.id }))"
                    />
                    <Button
                        v-if="page.props.auth.is_super_admin || page.props.auth.permissions?.['read-cotizaciones'] || page.props.auth.permissions?.['create-cotizaciones']"
                        label="Cotizaciones"
                        severity="secondary"
                        outlined
                        @click="router.visit(route('cotizaciones.index', { cliente_id: cliente.id }))"
                    />
                    <Button
                        v-if="can.update"
                        label="Datos generales"
                        severity="contrast"
                        outlined
                        @click="router.visit(route('clientes.edit', cliente.id))"
                    >
                        <template #icon><Pencil :size="17" /></template>
                    </Button>
                    <Button
                        v-if="page.props.auth.is_super_admin || page.props.auth.permissions?.['read-historial-crediticio']"
                        label="Historial SIC"
                        severity="secondary"
                        @click="router.visit(route('clientes.historial-crediticio.show', cliente.id))"
                    >
                        <template #icon><ShieldCheck :size="17" /></template>
                    </Button>
                </div>
            </header>

            <div class="dossier-grid">
                <aside class="dossier-rail">
                    <div class="rail-metric">
                        <div class="metric-heading">
                            <span>Perfil económico</span>
                            <strong>{{ resumen.perfil_completado }} de {{ resumen.perfil_total }} datos</strong>
                        </div>
                        <p v-if="revisionEconomica">{{ revisionEconomica.estado }}</p>
                    </div>
                    <div class="rail-metric">
                        <div class="metric-heading">
                            <span>Pendientes obligatorios</span>
                            <strong>{{ pendientesDocumentales.filter(r=>r.obligatorio&&!r.ok).length }}</strong>
                        </div>

                    </div>
                    <div class="rail-stat-grid">
                        <div><span>Validados</span><strong>{{ resumen.documentos_validados }}</strong></div>
                        <div><span>Referencias</span><strong>{{ cliente.referencias.length }}</strong></div>
                        <div><span>Vinculados</span><strong>{{ cliente.vinculos.length }}</strong></div>
                        <div><span>Garantías</span><strong>{{ cliente.garantias.length }}</strong></div>
                    </div>
                    <nav class="rail-nav" aria-label="Secciones del expediente">
                        <button v-if="sociedad" :aria-current="activeTab === 'sociedad' ? 'true' : undefined" @click="activeTab = 'sociedad'">
                            <Landmark :size="18" /> Constitución y socios
                        </button>
                        <button :aria-current="activeTab === 'perfil' ? 'true' : undefined" @click="activeTab = 'perfil'">
                            <WalletCards :size="18" /> Perfil económico
                        </button>
                        <button :aria-current="activeTab === 'documentos' ? 'true' : undefined" @click="activeTab = 'documentos'">
                            <FileArchive :size="18" /> Documentos
                        </button>
                        <button :aria-current="activeTab === 'referencias' ? 'true' : undefined" @click="activeTab = 'referencias'">
                            <UsersRound :size="18" /> Referencias
                        </button>
                        <button :aria-current="activeTab === 'vinculados' ? 'true' : undefined" @click="activeTab = 'vinculados'">
                            <Link2 :size="18" /> Vinculados
                        </button>
                        <button :aria-current="activeTab === 'garantias' ? 'true' : undefined" @click="activeTab = 'garantias'">
                            <Landmark :size="18" /> Garantías
                        </button>
                        <button :aria-current="activeTab === 'consentimientos' ? 'true' : undefined" @click="activeTab = 'consentimientos'">
                            <ShieldCheck :size="18" /> Consentimiento SIC
                        </button>
                    </nav>
                </aside>

                <main class="dossier-content">
                    <section v-if="regresoSolicitud" class="workspace-section request-return-context flex flex-wrap items-center justify-between gap-3" aria-label="Contexto de la solicitud">
                        <p class="min-w-0">Llegaste desde la solicitud {{ regresoSolicitud.folio }}. Al volver se recalculan sus requisitos.</p>
                        <Link :href="regresoSolicitud.url" class="return-link">Volver a la solicitud</Link>
                    </section>
                    <section v-if="sociedad" class="workspace-section sociedad-section">
                        <div v-if="sociedad.faltantes.length || sociedad.avisos.length" class="grid gap-2">
                            <Message v-if="sociedad.faltantes.length" severity="warn" :closable="false">
                                <strong>Para integrar el expediente</strong>
                                <ul><li v-for="f in sociedad.faltantes" :key="f">{{ f }}</li></ul>
                            </Message>
                            <Message v-if="sociedad.avisos.length" severity="info" :closable="false">{{ sociedad.avisos.join(" · ") }}</Message>
                        </div>
                        <Sociedad v-show="activeTab === 'sociedad'" :key="cliente.id + '-' + can.update" :cliente="cliente" :sociedad="sociedad"
                            :editar="can.update" @documentos="activeTab = 'documentos'" @ver="verEvidencia" />
                    </section>
                    <section v-show="activeTab === 'perfil'" class="workspace-section">
                        <div class="section-heading">
                            <div><p class="section-kicker">Capacidad declarada</p><h2>Perfil económico</h2></div>
                            <div class="flow-balance" :class="{ negative: declaredFlow < 0 }">
                                <span>Flujo mensual</span><strong>{{ formatCurrency(declaredFlow) }}</strong>
                            </div>
                        </div>
                        <p v-if="revisionEconomica" role="status">{{ revisionEconomica.estado }} · {{ revisionEconomica.vence ? "Vigente hasta "+revisionEconomica.vence : "Confirma la información con el titular" }}</p>
                        <p v-if="resumen.perfil_completado<resumen.perfil_total">Sin informar · {{ Object.keys(camposPerfil).filter(k=>(!sociedad || k!=="ocupacion") && (profileForm[k]==null || profileForm[k]==="")).map(k=>camposPerfil[k]).join(", ") }}</p>
                        <details v-if="renovaciones.length"><summary class="cursor-pointer font-semibold">Revisiones económicas · Última confirmación {{ renovaciones[0].confirmada }}</summary>
                            <details v-for="r in renovaciones" :key="r.id" class="k-surface p-3 my-2">
                                <summary class="cursor-pointer">{{ r.confirmada }} · Usuario #{{r.actor_id}} · {{r.vence?"Vigencia hasta "+r.vence:"Sin plazo"}}</summary>
                                <p v-for="(valor,k) in r.datos" :key="k" class="break-words">{{ camposPerfil[k] }} · {{valor ?? "Sin dato"}} <strong v-if="String(valor??'')!==String(cliente[k]??'')"> · Actual {{cliente[k]??"Sin dato"}}</strong></p>
                            </details>
                        </details>
                        <Message v-for="(error,key) in profileForm.errors" :key="key" severity="error">{{error}}</Message>
                        <form class="editor-grid" @submit.prevent="saveProfile(false)">
                            <div v-if="!sociedad" class="field-span-1">
                                <label for="ocupacion">Ocupación</label>
                                <InputText id="ocupacion" :disabled="!can.update" v-model="profileForm.ocupacion" fluid :invalid="!!profileForm.errors.ocupacion" />
                                <Message v-if="profileForm.errors.ocupacion" severity="error" size="small">{{ profileForm.errors.ocupacion }}</Message>
                            </div>
                            <div class="field-span-1">
                                <label for="actividad">Actividad económica</label>
                                <InputText id="actividad" :disabled="!can.update" v-model="profileForm.actividad_economica" fluid :invalid="!!profileForm.errors.actividad_economica" />
                                <Message v-if="profileForm.errors.actividad_economica" severity="error" size="small">{{ profileForm.errors.actividad_economica }}</Message>
                            </div>
                            <div class="field-span-1">
                                <label for="ingresos">Ingresos mensuales</label>
                                <InputNumber input-id="ingresos" :disabled="!can.update" v-model="profileForm.ingresos_mensuales" mode="currency" :currency="opciones.moneda" locale="es-MX" fluid :min="0" />
                            </div>
                            <div class="field-span-1">
                                <label for="egresos">Egresos mensuales</label>
                                <InputNumber input-id="egresos" :disabled="!can.update" v-model="profileForm.egresos_mensuales" mode="currency" :currency="opciones.moneda" locale="es-MX" fluid :min="0" />
                            </div>
                            <div class="field-span-2">
                                <label for="origen">Origen de recursos</label>
                                <Textarea id="origen" :disabled="!can.update" v-model="profileForm.origen_recursos" rows="5" fluid autoResize />
                            </div>
                            <div class="form-actions field-span-2">
                                <Button v-if="can.update && versionPerfil" type="button" :label="profileForm.isDirty?'Guardar y confirmar revisión':'Confirmar sin cambios'" :loading="profileForm.processing" @click="saveProfile(true)" />
                                <Button v-if="can.update" type="submit" label="Guardar perfil" :loading="profileForm.processing" :disabled="!can.update">
                                    <template #icon><BadgeCheck :size="18" /></template>
                                </Button>
                            </div>
                        </form>
                    </section>

                    <section v-show="activeTab === 'documentos'" class="workspace-section">
                        <section v-if="!documentoSolicitud && pendientesDocumentales.length" class="space-y-2">
                            <h3 class="font-semibold">{{ solicitudId?"Requisitos de esta operación":"Requisitos del expediente" }}</h3>
                            <article v-for="(r,i) in pendientesDocumentales" :key="i" class="k-surface rounded-lg p-3 flex flex-wrap justify-between items-center gap-2" :class="{'ring-2 ring-primary':pendienteElegido===r.tipo}">
                                <div><strong>{{r.nombre}}</strong> · {{r.obligatorio?"Obligatorio":"Opcional"}}{{r.producto?" · Producto":""}}
                                    <p>{{r.estado}}{{r.vence?" · "+r.vence:""}} · {{({1:"Desde el envío",2:"Desde la aprobación",3:"Antes del desembolso"})[r.desde] ?? "Solo aviso"}}</p>
                                    <p v-if="!r.ok && !can.update">Solicita la gestión a la sucursal responsable.</p>
                                </div>
                                <template v-if="can.update">
                                    <template v-if="r.estado==='Confirmar para este crédito'">
                                        <Button v-for="id in r.opciones" :key="id" type="button" outlined :label="'Confirmar archivo #'+id" @click="router.post(route('solicitudes.participantes.confirmar',[solicitudId,r.participante,id]),{},{preserveScroll:true})"/>
                                    </template>
                                    <Button v-else-if="r.estado!=='Revisión pendiente'" type="button" :label="r.documento && r.estado!=='Faltante'?'Renovar':'Recibir'" outlined @click="openDocumentUpload(currentDocuments.find(d=>d.id===r.documento),r)"/>
                                </template>
                            </article>
                        </section>
                        <aside v-if="requisitoPm" class="document-request-context">
                            <strong>Requisito de la solicitud · {{ requisitoPm.nombre }}</strong>
                            <p>Revisa los documentos de este titular. Para renovar un archivo usa Sustituir.</p>
                        </aside>
                        <aside v-if="documentoSolicitud" class="document-request-context" aria-label="Requisito documental de la solicitud">
                            <p>El requisito está destacado en la lista.</p>
                            <p v-if="documentoSolicitud.historico" role="status">La versión enlazada fue sustituida. Puedes consultarla; los documentos actuales también aparecen abajo.</p>
                            <p v-else-if="!documentoSolicitud.revision_vigente" role="status">La revisión de origen ya no está activa. Vuelve a la solicitud para consultar sus requisitos actuales.</p>
                            <Link v-if="can.update" :href="documentoSolicitud.expediente_url" class="return-link">Gestionar otros documentos del cliente</Link>
                            <Message v-if="contextoError" severity="error" :closable="false">{{ contextoError }}</Message>
                        </aside>
                        <div class="section-heading">
                            <div><p class="section-kicker">Control documental</p><h2>Documentos del cliente</h2></div>
                            <div class="flex flex-wrap gap-2">
                                <Button v-if="can.generate_document && !documentoSolicitud" label="Generar documento" @click="openGeneration"><template #icon><FileText :size="18" /></template></Button>
                                <Button v-if="!documentoSolicitud && can.update" :label="sociedad ? 'Recibir documento' : 'Documento adicional'" outlined @click="openDocumentUpload()"><template #icon><Plus :size="18" /></template></Button>
                            </div>
                        </div>
                        <div class="document-list">
                            <article v-for="documento in visibleDocuments" :key="documento.id ?? 'requisito-sin-archivo'" class="document-row" :class="{ 'document-row-highlighted': esDocumentoContexto(documento) }" :data-documento-id="documento.id" :aria-label="documento.nombre || optionLabel(opciones.documentos, documento.tipo)">
                                <div class="document-icon" aria-hidden="true"><FileText :size="22" /></div>
                                <div class="document-main">
                                    <div class="document-title-line">
                                        <strong :id="esDocumentoContexto(documento) ? 'documento-solicitud-titulo' : undefined" :ref="el => { if (esDocumentoContexto(documento)) contextoTitulo = el; }" :tabindex="esDocumentoContexto(documento) ? -1 : undefined">{{ documento.nombre || optionLabel(opciones.documentos, documento.tipo) }}</strong>
                                    </div>
                                    <p v-if="documento.tipo_institucional">Archivo #{{documento.id}} · {{documento.rol_titular ?? "Titular"}} {{documento.titular_persona_id?"#"+documento.titular_persona_id:""}}</p>
                                    <p v-else-if="sociedad">{{ titular(documento)?.nombre ?? (documento.clase_pm ? nombreCompleto : 'Registro anterior sin titular confirmado') }} · {{ clases[documento.clase_pm] ?? 'Documento anterior' }} · #{{ documento.id }}</p>
                                    <p v-if="documento.nombre_original">{{ documento.nombre_original }} · {{ formatDate(documento.recibido_en) }}</p>
                                    <p v-else>Sin archivo recibido</p>
                                    <p v-if="vigenciaDocumento(documento)" class="document-validity" :class="{ 'document-expired': documento.fecha_vencida }">{{ vigenciaDocumento(documento) }}</p>
                                    <p v-if="siguientePasoDocumento(documento)">{{ siguientePasoDocumento(documento) }}</p>
                                    <p v-if="documento.motivo_rechazo" class="rejection-copy">{{ documento.motivo_rechazo }}</p>
                                </div>
                                <div class="document-status-column"><Tag class="document-status" :value="optionLabel(opciones.estados_documento, documento.estado)" :severity="statusSeverity(documento.estado)" :icon="statusIcon(documento.estado)" /><span v-if="documento.version" class="version-label">Versión {{ documento.version }}{{ documento.es_actual === false ? ' · Anterior' : '' }}</span></div>
                                <div class="row-actions">
                                    <Button v-if="documento.archivo_disponible" v-tooltip.top="'Ver de forma segura'" text rounded severity="secondary" :aria-label="`Ver ${documento.nombre_original}`" @click="openViewer(route('clientes.documentos.view', [cliente.id, documento.id]), route('clientes.documentos.download', [cliente.id, documento.id]), documento.nombre_original)">
                                        <template #icon><Eye :size="18" /></template>
                                    </Button>
                                    <Button v-if="documento.archivo_disponible" v-tooltip.top="'Descargar'" text rounded severity="secondary" aria-label="Descargar documento" @click="download(route('clientes.documentos.download', [cliente.id, documento.id]))">
                                        <template #icon><Download :size="18" /></template>
                                    </Button>
                                    <Button v-if="puedeRevisarDocumento(documento)" :label="documento.estado === 'validado' ? 'Marcar como vencido' : 'Revisar documento'" outlined @click="openReview(documento)">
                                        <template #icon><FileCheck2 :size="18" /></template>
                                    </Button>
                                    <Button v-if="!documento.titular_persona_id && puedeCargarDocumento(documento)" :label="documento.nombre_original ? 'Sustituir documento' : 'Cargar documento'" outlined @click="openDocumentUpload(documento)">
                                        <template #icon><Upload :size="18" /></template>
                                    </Button>
                                </div>
                                <details v-if="historyFor(documento).length" class="document-history">
                                    <summary><FileClock :size="17" /> Historial ({{ historyFor(documento).length }})</summary>
                                    <div v-for="historical in historyFor(documento)" :key="historical.id" class="history-row">
                                        <div class="min-w-0">
                                            <div class="document-title-line">
                                                <strong>V{{ historical.version }}</strong>
                                                <Tag class="document-status" :value="optionLabel(opciones.estados_documento, historical.estado)" :severity="statusSeverity(historical.estado)" :icon="statusIcon(historical.estado)" />
                                            </div>
                                            <p class="break-all">{{ historical.nombre_original }}</p>
                                            <p>{{ formatDate(historical.recibido_en) }}<span v-if="historical.revisor"> · Revisó {{ historical.revisor.name }}</span><span v-if="historical.revisado_en"> · {{ formatDate(historical.revisado_en) }}</span></p>
                                            <p v-if="vigenciaDocumento(historical)">{{ vigenciaDocumento(historical) }}</p>
                                            <p v-if="historical.motivo_rechazo" class="rejection-copy"><i class="pi pi-exclamation-circle mr-1" />{{ historical.motivo_rechazo }}</p>
                                        </div>
                                        <div class="row-actions">
                                            <Button v-if="historical.nombre_original" v-tooltip.top="'Ver versión'" text rounded severity="secondary" :aria-label="`Ver versión ${historical.version}`" @click="openViewer(route('clientes.documentos.view', [cliente.id, historical.id]), route('clientes.documentos.download', [cliente.id, historical.id]), historical.nombre_original)"><template #icon><Eye :size="17" /></template></Button>
                                            <Button v-if="historical.nombre_original" v-tooltip.top="'Descargar versión'" text rounded severity="secondary" :aria-label="`Descargar versión ${historical.version}`" @click="download(route('clientes.documentos.download', [cliente.id, historical.id]))"><template #icon><Download :size="17" /></template></Button>
                                        </div>
                                    </div>
                                </details>
                            </article>
                        </div>
                        <div class="document-final-section">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><div><p class="section-kicker">Generados por Kronik</p><h3 class="text-lg font-semibold">Documentos finales</h3></div><div class="flex flex-wrap items-center justify-end gap-2"><Tag v-if="isGenerationPolling" value="Actualizando" icon="pi pi-spin pi-spinner" severity="info" /><Tag :value="`${documentosGenerados.total ?? 0} registros`" severity="secondary" /></div></div>
                            <div v-if="generationPollingTimedOut || generationPollingError" class="mb-3 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100"><span>{{ generationPollingTimedOut ? 'La comprobación automática terminó por tiempo. El servidor puede continuar generando el documento.' : 'No fue posible comprobar el estado automáticamente. La generación no fue cancelada.' }}</span><Button label="Actualizar estado" icon="pi pi-refresh" size="small" severity="warn" outlined @click="retryGenerationPolling" /></div>
                            <div v-if="documentosGenerados.data?.length" class="document-list">
                                <article v-for="generated in documentosGenerados.data" :key="generated.id" class="document-row">
                                    <div class="document-icon" aria-hidden="true"><FileText :size="22" /></div>
                                    <div class="document-main"><div class="document-title-line"><strong>{{ generated.version?.plantilla?.nombre }}</strong><DocumentVersionStatus :status="generated.estado" /><span class="version-label">v{{ generated.version?.numero }}</span></div><p>{{ generated.nombre_archivo || 'Archivo en preparación' }} · {{ formatDate(generated.solicitado_en) }}</p><p v-if="generated.error_mensaje" class="rejection-copy">{{ generated.error_mensaje }}</p></div>
                                    <div v-if="generated.estado === 'generado'" class="row-actions"><Button v-if="can.read_documents" v-tooltip.top="'Ver documento final'" text rounded :aria-label="`Ver ${generated.nombre_archivo}`" @click="openViewer(route('documentos-generados.view', generated.id), can.download_documents ? route('documentos-generados.download', generated.id) : '', generated.nombre_archivo)"><template #icon><Eye :size="18" /></template></Button><Button v-if="can.download_documents" v-tooltip.top="'Descargar'" text rounded aria-label="Descargar documento final" @click="download(route('documentos-generados.download', generated.id))"><template #icon><Download :size="18" /></template></Button></div>
                                </article>
                            </div>
                            <div v-else class="empty-state"><FileText :size="30" /><strong>Aún no hay documentos generados</strong><span class="text-sm">Los archivos cargados arriba se conservan sin cambios.</span></div>
                            <Paginator v-if="documentosGenerados.last_page > 1" class="mt-4" :first="(documentosGenerados.current_page - 1) * documentosGenerados.per_page" :rows="documentosGenerados.per_page" :total-records="documentosGenerados.total" @page="changeGeneratedPage" />
                        </div>
                    </section>

                    <section v-show="activeTab === 'referencias'" class="workspace-section">
                        <div class="section-heading">
                            <div><p class="section-kicker">Contactos verificables</p><h2>Referencias</h2></div>
                            <Button label="Agregar referencia" @click="openReference()" :disabled="!can.update"><template #icon><Plus :size="18" /></template></Button>
                        </div>
                        <div v-if="cliente.referencias.length" class="records-table">
                            <div v-for="reference in cliente.referencias" :key="reference.id" class="record-row">
                                <div class="record-symbol"><UserRound :size="20" /></div>
                                <div><strong>{{ reference.nombre }}</strong><p>{{ optionLabel(opciones.referencias, reference.tipo) }} · {{ reference.relacion || reference.empresa }}</p></div>
                                <div class="record-contact"><span v-if="reference.telefono_codigo_pais">+{{ String(reference.telefono_codigo_pais).replace(/^\+/, "") }} </span><span>{{ reference.telefono }}</span><small>{{ reference.email }}</small></div>
                                <div class="row-actions">
                                    <Button v-if="can.update" text rounded @click="openReference(reference)"><template #icon><Pencil :size="17" /></template></Button>
                                    <Button v-if="can.update" text rounded severity="danger" @click="confirmDelete('Se eliminara esta referencia.', route('clientes.referencias.destroy', [cliente.id, reference.id]), 'Referencia eliminada')"><template #icon><Trash2 :size="17" /></template></Button>
                                </div>
                            </div>
                        </div>
                        <div v-else class="empty-state"><UsersRound :size="30" /><strong>Sin referencias</strong></div>
                    </section>

                    <section v-show="activeTab === 'vinculados'" class="workspace-section">
                        <div class="section-heading">
                            <div><p class="section-kicker">Responsabilidad compartida</p><h2>Avales y obligados solidarios</h2></div>
                            <Button label="Vincular cliente" @click="linkDialog = true" :disabled="!can.update"><template #icon><Link2 :size="18" /></template></Button>
                        </div>
                        <div v-if="relaciones.length" class="records-table">
                            <div v-for="link in relaciones" :key="`${link.direccion}-${link.id}`" class="record-row">
                                <div class="record-symbol coral"><Link2 :size="20" /></div>
                                <div>
                                    <button type="button" class="related-client-link" @click="viewRelatedClient(link.cliente.id)">{{ razon(link.cliente) || [link.cliente.primer_nombre, link.cliente.segundo_nombre, link.cliente.apellido_paterno, link.cliente.apellido_materno].filter(Boolean).join(' ') }}</button>
                                    <p>{{ link.cliente.datos_fiscales?.rfc || 'RFC pendiente' }} · {{ link.direccion === 'saliente' ? 'Vinculado desde este expediente' : 'Este cliente está vinculado desde el expediente relacionado' }}</p>
                                </div>
                                <Tag :value="optionLabel(opciones.vinculos, link.rol)" :severity="link.direccion === 'saliente' ? 'contrast' : 'info'" />
                                <div class="row-actions">
                                    <Button text rounded v-tooltip.top="'Ver expediente'" @click="viewRelatedClient(link.cliente.id)"><template #icon><UserRound :size="17" /></template></Button>
                                    <Button v-if="can.update && link.puede_eliminar" text rounded severity="danger" @click="confirmDelete('Se retirara este vinculo del expediente.', route('clientes.vinculos.destroy', [cliente.id, link.id]), 'Vinculo eliminado')"><template #icon><Trash2 :size="17" /></template></Button>
                                </div>
                            </div>
                        </div>
                        <div v-else class="empty-state"><Link2 :size="30" /><strong>Sin personas vinculadas</strong></div>
                    </section>

                    <section v-show="activeTab === 'garantias'" class="workspace-section">
                        <div class="section-heading">
                            <div><p class="section-kicker">Respaldo patrimonial</p><h2>Garantías</h2></div>
                            <Button label="Registrar garantía" @click="openGuarantee()" :disabled="!can.update"><template #icon><Plus :size="18" /></template></Button>
                        </div>
                        <div v-if="cliente.garantias.length" class="guarantee-grid">
                            <article v-for="guarantee in cliente.garantias" :key="guarantee.id" class="guarantee-item">
                                <div class="guarantee-top"><Landmark :size="22" /><Tag :value="optionLabel(opciones.garantias, guarantee.tipo)" severity="warn" /></div>
                                <h3>{{ guarantee.descripcion }}</h3>
                                <strong class="guarantee-value">{{ formatCurrency(guarantee.valor_estimado, guarantee.moneda) }}</strong>
                                <p>Propietario: {{ guarantee.propietario ? razon(guarantee.propietario) || [guarantee.propietario.primer_nombre, guarantee.propietario.apellido_paterno].filter(Boolean).join(' ') : nombreCompleto }}</p>
                                <div class="guarantee-actions">
                                    <Button v-if="can.update" text label="Editar" @click="openGuarantee(guarantee)"><template #icon><Pencil :size="16" /></template></Button>
                                    <Button v-if="can.update" text label="Eliminar" severity="danger" @click="confirmDelete('Se eliminara esta garantia.', route('clientes.garantias.destroy', [cliente.id, guarantee.id]), 'Garantia eliminada')"><template #icon><Trash2 :size="16" /></template></Button>
                                </div>
                            </article>
                        </div>
                        <div v-else class="empty-state"><Landmark :size="30" /><strong>Sin garantías registradas</strong></div>
                    </section>

                    <section v-show="activeTab === 'consentimientos'" class="workspace-section">
                        <div class="section-heading">
                            <div><p class="section-kicker">Trazabilidad de autorización</p><h2>Consentimientos SIC</h2></div>
                            <Button label="Registrar consentimiento" @click="consentDialog = true" :disabled="!can.update"><template #icon><ShieldCheck :size="18" /></template></Button>
                        </div>
                        <div v-if="cliente.consentimientos_sic.length" class="consent-timeline">
                            <article v-for="consent in cliente.consentimientos_sic" :key="consent.id" class="consent-row">
                                <div class="timeline-dot" :class="{ revoked: consent.revocado_en }" aria-hidden="true">
                                    <ShieldX v-if="consent.revocado_en" :size="18" />
                                    <ShieldCheck v-else :size="18" />
                                </div>
                                <div class="consent-copy"><strong>{{ consent.revocado_en ? 'Consentimiento revocado' : 'Consentimiento registrado' }}</strong><p>{{ optionLabel(opciones.medios_consentimiento, consent.medio) }} · {{ formatDate(consent.otorgado_en) }} · {{ consent.registrador.name }}</p><small v-if="consent.vence_en">Vigencia declarada hasta {{ formatDate(consent.vence_en) }}</small></div>
                                <div class="row-actions">
                                    <Button text rounded aria-label="Ver evidencia segura" v-tooltip.top="'Ver evidencia segura'" @click="openViewer(route('clientes.consentimientos-sic.view', [cliente.id, consent.id]), route('clientes.consentimientos-sic.download', [cliente.id, consent.id]), consent.evidencia_nombre_original)"><template #icon><Eye :size="18" /></template></Button>
                                    <Button text rounded aria-label="Descargar evidencia" v-tooltip.top="'Descargar evidencia'" @click="download(route('clientes.consentimientos-sic.download', [cliente.id, consent.id]))"><template #icon><Download :size="18" /></template></Button>
                                    <Button v-if="can.update && !consent.revocado_en" text rounded severity="danger" aria-label="Revocar" v-tooltip.top="'Revocar'" @click="revokeConsent(consent)"><template #icon><Trash2 :size="18" /></template></Button>
                                </div>
                            </article>
                        </div>
                        <div v-else class="empty-state"><ShieldCheck :size="30" /><strong>Sin consentimiento SIC</strong></div>
                    </section>
                </main>
            </div>
        </div>

        <Dialog :visible="documentDialog" @update:visible="visible => !visible && closeEditor('document')" modal :header="(documentoSolicitud ? documentoSolicitud.accion === 'sustituir' : selectedDocument?.nombre_original) ? 'Sustituir documento' : 'Recibir documento'" class="expediente-dialog">
            <form class="dialog-form" @submit.prevent="uploadDocument">
                <p>Sube únicamente un documento que ya revisaste. Al guardarlo quedará aceptado.</p>
                <p v-if="documentForm.tipo_institucional">{{politicaDocumental.tipos[documentForm.tipo_institucional]}}</p>
                <div v-else-if="documentoSolicitud"><p>Tipo de documento</p><p>{{ optionLabel(opciones.documentos, documentoSolicitud.tipo) }}</p></div>
                <template v-else-if="sociedad && (!selectedDocument || selectedDocument.clase_pm)">
                    <label>Clase de documento
                        <Select v-model="documentForm.clase_pm" :options="Object.entries(clases).map(([id, label]) => ({id, label}))"
                            optionLabel="label" optionValue="id" placeholder="Seleccionar clase" fluid :disabled="!!selectedDocument"
                            @change="documentForm.nombre = clases[documentForm.clase_pm]; documentForm.participacion_id = null" />
                    </label>
                    <label>Titular
                        <Select v-model="documentForm.participacion_id" :placeholder="nombreCompleto" showClear fluid
                            :disabled="!!selectedDocument || ['acta', 'reforma'].includes(documentForm.clase_pm)"
                            :options="sociedad.participantes.filter(p => !p.hasta).map(p => ({id:p.id, label:p.nombre + ' · ' + p.rol + ' #' + p.id}))"
                            optionLabel="label" optionValue="id" />
                    </label>
                </template>
                <div v-else><label id="expediente-document-type-label">Tipo</label><Select aria-labelledby="expediente-document-type-label" v-model="documentForm.tipo" :options="opciones.documentos" optionLabel="label" optionValue="value" fluid :disabled="selectedDocument !== null" /></div>
                <div v-if="documentForm.tipo === 'adicional' && !documentForm.tipo_institucional"><label for="expediente-document-name">Nombre del documento</label><InputText id="expediente-document-name" v-model="documentForm.nombre" fluid /></div>
                <div><label for="recepcion-expediente">Recepción · Vacío usa el día de carga</label><DatePicker input-id="recepcion-expediente" v-model="documentForm.fecha_recepcion" dateFormat="dd-mm-yy" showIcon fluid /></div>
                <p v-if="reglaCarga?.modo==='sin'">Sin vencimiento</p>
                <p v-else-if="reglaCarga?.modo==='plazo'">Desde recepción · {{reglaCarga.plazo.cantidad}} {{({dias:"días",meses:"meses",anios:"años"})[reglaCarga.plazo.unidad]}}</p>
                <div v-else><label for="expediente-document-expiry">Fecha de vencimiento</label><DatePicker input-id="expediente-document-expiry" v-model="documentForm.vence_en" dateFormat="dd-mm-yy" showIcon fluid /></div>
                <div><label for="expediente-document-file">Archivo privado</label><DocumentFileInput input-id="expediente-document-file" error-id="expediente-document-file-error" v-model="documentForm.archivo" :error="documentForm.errors.archivo" @clear-error="documentForm.clearErrors('archivo')" /></div>
                <div><label for="expediente-document-notes">Notas</label><Textarea id="expediente-document-notes" v-model="documentForm.notas" rows="3" fluid /></div>
                <Message v-for="error in Object.fromEntries(Object.entries(documentForm.errors).filter(([key]) => key !== 'archivo'))" :key="error" severity="error" size="small">{{ error }}</Message>
                <div class="dialog-actions"><Button type="button" label="Cancelar" text @click="closeEditor('document')" /><Button type="submit" label="Guardar archivo" :disabled="!!sociedad && !selectedDocument && !documentForm.clase_pm && !documentForm.tipo_institucional" :loading="documentForm.processing"><template #icon><Upload :size="17" /></template></Button></div>
            </form>
        </Dialog>

        <Dialog :visible="generationDialog" @update:visible="visible => !visible && closeEditor('generation')" modal header="Generar documento final" class="responsive-dialog">
            <form class="dialog-form" @submit.prevent="generateDocument">
                <Message severity="info" :closable="false">El PDF usará la versión activa exacta y una copia cifrada de los valores utilizados. No representa una firma.</Message>
                <fieldset>
                    <legend class="mb-1 text-sm font-medium">Plantilla activa</legend>
                    <div class="max-h-48 space-y-2 overflow-auto rounded-xl border border-surface-200 p-2 dark:border-surface-700">
                        <label v-for="option in generationOptions" :key="option.value" :for="`generation-template-${option.value}`" class="flex cursor-pointer items-center gap-3 rounded-lg border p-3 transition" :class="generationForm.version_id === option.value ? 'border-primary bg-primary-50 dark:bg-primary-950/30' : 'border-transparent hover:bg-surface-50 dark:hover:bg-surface-800'">
                            <RadioButton v-model="generationForm.version_id" :input-id="`generation-template-${option.value}`" name="generation-template" :value="option.value" class="mr-3 shrink-0" />
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ option.label }}</span>
                        </label>
                        <p v-if="!generationOptions.length" class="p-3 text-sm text-surface-500">No hay plantillas activas</p>
                    </div>
                    <Message v-if="generationForm.errors.version_id" severity="error" size="small">{{ generationForm.errors.version_id }}</Message>
                </fieldset>
                <fieldset v-if="selectedGeneration?.tipo === 'garantia'">
                    <legend class="mb-1 text-sm font-medium">Garantía</legend>
                    <div class="max-h-48 space-y-2 overflow-auto rounded-xl border border-surface-200 p-2 dark:border-surface-700">
                        <label v-for="guarantee in cliente.garantias" :key="guarantee.id" :for="`generation-guarantee-${guarantee.id}`" class="flex cursor-pointer items-center gap-3 rounded-lg border p-3 transition" :class="generationForm.garantia_id === guarantee.id ? 'border-primary bg-primary-50 dark:bg-primary-950/30' : 'border-transparent hover:bg-surface-50 dark:hover:bg-surface-800'">
                            <RadioButton v-model="generationForm.garantia_id" :input-id="`generation-guarantee-${guarantee.id}`" name="generation-guarantee" :value="guarantee.id" class="mr-3 shrink-0" />
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ guarantee.descripcion }}</span>
                        </label>
                        <p v-if="!cliente.garantias.length" class="p-3 text-sm text-surface-500">No hay garantías disponibles</p>
                    </div>
                    <Message v-if="generationForm.errors.garantia_id" severity="error" size="small">{{ generationForm.errors.garantia_id }}</Message>
                </fieldset>
                <div v-if="generationCheckLoading" class="flex items-center gap-2 text-sm text-surface-500" role="status"><i class="pi pi-spin pi-spinner" /> Comprobando generaciones anteriores…</div>
                <Message v-else-if="generationMatch?.bloquea" severity="warn" :closable="false">
                    Ya hay una generación {{ generationMatch.estado }} para esta plantilla y contexto. Espera a que termine antes de solicitar otra.
                </Message>
                <div v-else-if="generationMatch?.estado === 'generado'" class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-800 dark:bg-amber-950/30">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div><strong>Ya existe un PDF equivalente</strong><p class="mt-1 text-surface-600 dark:text-surface-300">{{ generationMatch.nombre_archivo }} · {{ formatDate(generationMatch.generado_en || generationMatch.solicitado_en) }}</p></div>
                        <div class="flex gap-1"><Button v-if="generationMatch.view_url" type="button" label="Ver existente" icon="pi pi-eye" size="small" text @click="openViewer(generationMatch.view_url, generationMatch.download_url || '', generationMatch.nombre_archivo)" /><Button v-if="generationMatch.download_url" type="button" label="Descargar" icon="pi pi-download" size="small" text @click="download(generationMatch.download_url)" /></div>
                    </div>
                    <label for="confirm-duplicate" class="mt-3 !flex cursor-pointer items-start gap-3 !text-sm !font-medium"><Checkbox v-model="generationForm.confirm_duplicate" input-id="confirm-duplicate" binary class="mt-0.5 shrink-0" /><span>Confirmo que deseo crear otra copia trazable.</span></label>
                    <Message v-if="generationForm.errors.confirm_duplicate" severity="error" size="small" class="mt-2">{{ generationForm.errors.confirm_duplicate }}</Message>
                </div>
                <Message v-if="!generationOptions.length" severity="warn" :closable="false">No hay versiones activas disponibles. Activa una plantilla desde el Centro documental.</Message>
                <div class="dialog-actions"><Button type="button" label="Cancelar" text @click="closeEditor('generation')" /><Button v-empresa-operacion="'documentar'" type="submit" :label="generationMatch?.estado === 'generado' ? 'Generar otra copia' : 'Generar PDF'" icon="pi pi-file-pdf" :loading="generationForm.processing" :disabled="generationCheckLoading || generationMatch?.bloquea || (generationMatch?.estado === 'generado' && !generationForm.confirm_duplicate) || !generationOptions.length || !generationForm.version_id || (selectedGeneration?.tipo === 'garantia' && !generationForm.garantia_id)" /></div>
            </form>
        </Dialog>
        <PrivateDocumentViewer v-model:visible="viewerVisible" :url="viewer.url" :download-url="viewer.downloadUrl" :name="viewer.name" />

        <Dialog :visible="reviewDialog" @update:visible="visible => !visible && closeEditor('review')" modal header="Revisión documental" class="expediente-dialog expediente-dialog-narrow">
            <form class="dialog-form" @submit.prevent="updateDocumentStatus">
                <p v-if="selectedDocument?.estado === 'validado'">Este archivo dejará de acreditar el requisito al marcarlo como vencido. Se conservará en el historial.</p>
                <SelectButton v-else aria-label="Estado documental" v-model="reviewForm.estado" :options="[{ label: 'Validar', value: 'validado' }, { label: 'Rechazar', value: 'rechazado' }, { label: 'Vencido', value: 'vencido' }]" optionLabel="label" optionValue="value" :allowEmpty="false" />
                <div v-if="reviewForm.estado === 'rechazado'"><label for="document-rejection-reason">Motivo de rechazo</label><Textarea id="document-rejection-reason" aria-describedby="document-rejection-hint" v-model="reviewForm.motivo_rechazo" rows="4" maxlength="2000" fluid /><small id="document-rejection-hint">Entre 10 y 2000 caracteres.</small></div>
                <Message v-for="error in reviewForm.errors" :key="error" severity="error" size="small">{{ error }}</Message>
                <div class="dialog-actions"><Button type="button" label="Cancelar" text @click="closeEditor('review')" /><Button type="submit" label="Aplicar estado" :loading="reviewForm.processing" /></div>
            </form>
        </Dialog>

        <Dialog :visible="referenceDialog" @update:visible="visible => !visible && closeEditor('reference')" modal :header="editingReference ? 'Editar referencia' : 'Nueva referencia'" class="responsive-dialog">
            <form class="dialog-form two-columns" @submit.prevent="saveReference">
                <div><label>Tipo</label><SelectButton v-model="referenceForm.tipo" :options="opciones.referencias" optionLabel="label" optionValue="value" :allowEmpty="false" /></div>
                <div><label>Nombre</label><InputText v-model="referenceForm.nombre" fluid /></div>
                <div v-if="referenceForm.tipo === 'personal'"><label>Relación</label><InputText v-model="referenceForm.relacion" fluid /></div>
                <template v-else><div><label>Empresa</label><InputText v-model="referenceForm.empresa" fluid /></div><div><label>Puesto</label><InputText v-model="referenceForm.puesto" fluid /></div></template>
                <div><label>Teléfono</label><InputText v-model="referenceForm.telefono" fluid /></div>
                <div><label>Email</label><InputText v-model="referenceForm.email" fluid /></div>
                <div class="full-field"><label>Notas</label><Textarea v-model="referenceForm.notas" rows="3" fluid /></div>
                <Message v-for="error in referenceForm.errors" :key="error" severity="error" size="small" class="full-field">{{ error }}</Message>
                <div class="dialog-actions full-field"><Button type="button" label="Cancelar" text @click="closeEditor('reference')" /><Button type="submit" label="Guardar referencia" :loading="referenceForm.processing" /></div>
            </form>
        </Dialog>

        <Dialog :visible="linkDialog" @update:visible="visible => !visible && closeEditor('link')" modal header="Vincular cliente" class="responsive-dialog narrow-dialog">
            <form class="dialog-form" @submit.prevent="saveLink">
                <div><label>Cliente</label><Select v-model="linkForm.cliente_vinculado_id" :options="candidateOptions" optionLabel="label" optionValue="id" filter @filter="candidates.search" :loading="candidates.loading.value" fluid><template #option="{ option }"><div><strong>{{ option.label }}</strong><small class="block">{{ option.rfc }}</small></div></template></Select></div>
                <Message v-if="candidates.error.value" severity="error">{{ candidates.error.value }}</Message>
                <div><label>Responsabilidad</label><SelectButton v-model="linkForm.rol" :options="opciones.vinculos" optionLabel="label" optionValue="value" :allowEmpty="false" /></div>
                <div><label>Notas</label><Textarea v-model="linkForm.notas" rows="3" fluid /></div>
                <Message v-for="error in linkForm.errors" :key="error" severity="error" size="small">{{ error }}</Message>
                <div class="dialog-actions"><Button type="button" label="Cancelar" text @click="closeEditor('link')" /><Button type="submit" label="Vincular" :loading="linkForm.processing" /></div>
            </form>
        </Dialog>

        <Dialog :visible="guaranteeDialog" @update:visible="visible => !visible && closeEditor('guarantee')" modal :header="editingGuarantee ? 'Editar garantía' : 'Registrar garantía'" class="responsive-dialog">
            <form class="dialog-form two-columns" @submit.prevent="saveGuarantee">
                <div><label>Tipo</label><Select v-model="guaranteeForm.tipo" :options="opciones.garantias" optionLabel="label" optionValue="value" fluid /></div>
                <div><label>Propietario</label><Select v-model="guaranteeForm.propietario_cliente_id" :options="relatedClientOptions" optionLabel="label" optionValue="id" showClear filter placeholder="El cliente titular" fluid /></div>
                <div class="full-field"><label>Descripción</label><InputText v-model="guaranteeForm.descripcion" fluid /></div>
                <div><label>Valor estimado</label><InputNumber v-model="guaranteeForm.valor_estimado" mode="currency" :currency="guaranteeForm.moneda" locale="es-MX" :min="0" fluid /></div>
                <div><label>Moneda</label><InputText v-model="guaranteeForm.moneda" maxlength="3" fluid /></div>
                <div class="full-field"><label>Notas</label><Textarea v-model="guaranteeForm.notas" rows="3" fluid /></div>
                <Message v-for="error in guaranteeForm.errors" :key="error" severity="error" size="small" class="full-field">{{ error }}</Message>
                <div class="dialog-actions full-field"><Button type="button" label="Cancelar" text @click="closeEditor('guarantee')" /><Button type="submit" label="Guardar garantía" :loading="guaranteeForm.processing" /></div>
            </form>
        </Dialog>

        <Dialog :visible="consentDialog" @update:visible="visible => !visible && closeEditor('consent')" modal header="Registrar consentimiento SIC" class="expediente-dialog">
            <form class="dialog-form two-columns" @submit.prevent="saveConsent">
                <div><fieldset v-if="sociedad"><legend>Representantes que firman la autorización SIC</legend><label class="block" v-for="p in sociedad.poderes.filter(x=>x.acreditado)" :key="p.id"><input type="checkbox" v-model="consentForm.poderes" :value="p.id"/> {{ titular(p)?.nombre }} · Poder #{{ p.id }} · {{ p.facultades }}</label></fieldset><label id="expediente-consent-medium-label">Medio</label><Select aria-labelledby="expediente-consent-medium-label" v-model="consentForm.medio" :options="opciones.medios_consentimiento" optionLabel="label" optionValue="value" fluid /></div>
                <div><label for="expediente-consent-granted">Fecha y hora</label><DatePicker input-id="expediente-consent-granted" v-model="consentForm.otorgado_en" dateFormat="dd-mm-yy" showTime hourFormat="24" showIcon fluid /></div>
                <div><label for="expediente-consent-expiry">Vigencia declarada</label><DatePicker input-id="expediente-consent-expiry" v-model="consentForm.vence_en" dateFormat="dd-mm-yy" showIcon fluid /></div>
                <div><label for="expediente-consent-evidencia">Evidencia privada</label><DocumentFileInput input-id="expediente-consent-evidencia" error-id="expediente-consent-evidence-error" v-model="consentForm.evidencia" :error="consentForm.errors.evidencia" @clear-error="consentForm.clearErrors('evidencia')" /></div>
                <div class="full-field"><label for="expediente-consent-notas">Notas</label><Textarea id="expediente-consent-notas" v-model="consentForm.notas" rows="3" fluid /></div>
                <Message v-for="error in Object.fromEntries(Object.entries(consentForm.errors).filter(([key]) => key !== 'evidencia'))" :key="error" severity="error" size="small" class="full-field">{{ error }}</Message>
                <div class="dialog-actions full-field"><Button type="button" label="Cancelar" text @click="closeEditor('consent')" /><Button type="submit" label="Registrar consentimiento" :loading="consentForm.processing"><template #icon><ShieldCheck :size="17" /></template></Button></div>
            </form>
        </Dialog>
    </AppLayout>
</template>

<style scoped>
.dossier-shell { width: 100%; max-width: 100%; background: var(--k-canvas); min-height: calc(100vh - 9rem); color: var(--text-color); }
.dossier-header { background: color-mix(in srgb, var(--p-primary-color) 5%, var(--surface-card)); color: var(--text-color); padding: 1.75rem clamp(1rem, 3vw, 2.75rem); display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; border-bottom: 1px solid var(--surface-border); }
.identity-lockup { display: flex; align-items: center; gap: 1rem; min-width: 0; }
.identity-mark { width: 3.75rem; height: 3.75rem; flex: 0 0 3.75rem; display: grid; place-items: center; background: var(--p-highlight-background); color: var(--p-highlight-color); font-size: 1.15rem; font-weight: 800; border-radius: 6px; }
.eyebrow, .section-kicker { text-transform: uppercase; font-size: .72rem; font-weight: 800; letter-spacing: .08em; color: var(--k-brand); margin: 0 0 .3rem; }
.dossier-header h1 { margin: 0; font-size: clamp(1.45rem, 2vw, 2.15rem); line-height: 1.15; letter-spacing: 0; }
.identity-meta { display: flex; flex-wrap: wrap; gap: .35rem 1rem; color: var(--text-color); font-size: .82rem; margin-top: .55rem; }
.header-actions { display: flex; gap: .65rem; flex-wrap: wrap; justify-content: flex-end; }
.dossier-grid { display: grid; grid-template-columns: minmax(235px, 285px) minmax(0, 1fr); width: 100%; max-width: 1500px; margin: 0 auto; }
.dossier-rail { min-width: 0; padding: 1.5rem 1.25rem; border-right: 1px solid var(--surface-border); background: color-mix(in srgb, var(--p-primary-color) 3%, var(--surface-card)); min-height: calc(100vh - 14rem); }
.rail-metric { padding: .9rem 0; border-bottom: 1px solid var(--surface-border); }
.metric-heading { display: flex; justify-content: space-between; gap: 1rem; align-items: baseline; margin-bottom: .55rem; font-size: .78rem; }
.metric-heading strong { font-size: 1rem; }
.rail-stat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1px; background: var(--surface-border); margin: 1rem 0 1.4rem; border: 1px solid var(--surface-border); }
.rail-stat-grid > div { background: var(--k-canvas); padding: .75rem; display: flex; flex-direction: column; }
.rail-stat-grid span { font-size: .68rem; color: var(--text-color); }
.rail-stat-grid strong { font-size: 1.25rem; }
.rail-nav { display: grid; gap: .25rem; }
.rail-nav button { border: 0; background: transparent; color: var(--text-color); display: flex; align-items: center; gap: .7rem; width: 100%; min-height: 2.75rem; padding: .65rem .75rem; border-left: 3px solid transparent; font-weight: 650; text-align: left; cursor: pointer; }
.rail-nav button:hover { background: var(--surface-hover); }
.rail-nav button[aria-current="true"] { background: var(--surface-hover); font-weight: 800; border-left-color: var(--p-primary-color); }
.dossier-content { min-width: 0; background: var(--surface-card); }
.workspace-section { padding: clamp(1.25rem, 3vw, 2.75rem); min-height: 650px; }
.request-return-context { min-height: 0; }
.dossier-content .sociedad-section { min-height: 0; overflow-wrap: anywhere; }
.dossier-header h1, .identity-meta { overflow-wrap: anywhere; }
.sociedad-section :deep(.p-message) { min-width: 0; }
.sociedad-section :deep(.p-message-content) { min-width: 0; }
.section-heading { display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; padding-bottom: 1.25rem; border-bottom: 2px solid var(--surface-border); margin-bottom: 1.6rem; }
.section-heading h2 { font-size: clamp(1.35rem, 2vw, 1.85rem); margin: 0; letter-spacing: 0; }
.flow-balance { text-align: right; padding-left: 1.25rem; border-left: 3px solid var(--primary-color); }
.flow-balance.negative { border-left-color: var(--k-chart-peligro); }
.flow-balance span { display: block; color: var(--text-color); font-size: .72rem; }
.flow-balance strong { font-size: 1.25rem; }
.editor-grid, .two-columns { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
.editor-grid label, .dialog-form label { display: block; font-size: .78rem; font-weight: 700; margin-bottom: .42rem; color: var(--text-color); }
.field-span-2, .full-field { grid-column: 1 / -1; }
.form-actions, .dialog-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .6rem; padding-top: .5rem; }
.document-list, .records-table, .consent-timeline { border-top: 1px solid var(--surface-border); }
.document-row, .record-row, .consent-row { display: grid; align-items: center; gap: 1rem; border-bottom: 1px solid var(--surface-border); padding: 1rem .25rem; }
.document-row { grid-template-columns: 44px minmax(0, 1fr) 9rem; align-items: start; padding: 1rem; }
.document-row > .row-actions { grid-column: 2 / -1; }
.document-status-column { display: flex; flex-direction: column; align-items: flex-start; gap: .4rem; }
.document-row-highlighted { border: 1px solid var(--p-primary-color); border-radius: .6rem; padding: 1rem; margin: .75rem 0; background: color-mix(in srgb, var(--p-primary-color) 4%, var(--surface-card)); scroll-margin-top: 7rem; }
.document-request-context { padding: 1rem; margin-bottom: 1.5rem; border: 1px solid var(--surface-border); border-radius: .6rem; background: var(--surface-hover); }
.document-request-context p { margin: .25rem 0; }
.document-main .document-expired { font-weight: 750; }
.document-icon, .record-symbol, .timeline-dot { width: 42px; height: 42px; display: grid; place-items: center; background: var(--surface-hover); color: var(--text-color); border-radius: 5px; }
.document-status, .timeline-dot, .record-symbol.coral {
    --expediente-status-accent: var(--p-surface-500);
    background: color-mix(in srgb, var(--expediente-status-accent) 18%, var(--surface-card));
    color: var(--text-color);
}
.document-status.p-tag-info { --expediente-status-accent: var(--p-sky-500); }
.document-status.p-tag-success, .timeline-dot { --expediente-status-accent: var(--p-green-500); }
.document-status.p-tag-danger, .timeline-dot.revoked { --expediente-status-accent: var(--p-red-500); }
.document-status.p-tag-warn, .record-symbol.coral { --expediente-status-accent: var(--p-orange-500); }
.document-title-line { display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
.document-main p, .record-row p, .guarantee-item p, .consent-copy p { margin: .3rem 0 0; color: var(--text-color); font-size: .8rem; }
.document-main .rejection-copy, .rejection-copy { color: var(--text-color); }
.version-label { font-size: .7rem; color: var(--text-color); font-weight: 700; }
.row-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .15rem; }
.document-history { grid-column: 1 / -1; margin-top: .25rem; border: 1px solid var(--surface-border); border-radius: .5rem; background: var(--k-canvas); }
.document-history summary { padding: .7rem .85rem; display: flex; align-items: center; gap: .5rem; cursor: pointer; font-size: .8rem; font-weight: 700; }
.history-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .75rem; align-items: center; padding: .75rem .85rem; border-top: 1px solid var(--surface-border); font-size: .8rem; }
.record-row { grid-template-columns: 44px minmax(0, 1.2fr) minmax(150px, .8fr) auto; }
.record-contact { display: flex; flex-direction: column; font-size: .8rem; }
.record-contact small { color: var(--text-color); }
.related-client-link { border: 0; padding: 0; background: transparent; color: var(--k-brand); font-weight: 750; text-align: left; cursor: pointer; }
.related-client-link:hover { text-decoration: underline; }
.guarantee-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1px; background: var(--surface-border); border: 1px solid var(--surface-border); }
.guarantee-item { background: var(--surface-card); padding: 1.15rem; min-height: 205px; display: flex; flex-direction: column; }
.guarantee-top { display: flex; justify-content: space-between; align-items: center; color: var(--text-color); }
.guarantee-item h3 { font-size: 1rem; margin: 1.15rem 0 .4rem; }
.guarantee-value { font-size: 1.45rem; }
.guarantee-actions { display: flex; justify-content: flex-end; margin-top: auto; }
.consent-row { grid-template-columns: 44px minmax(0, 1fr) auto; position: relative; }
.consent-copy small { color: var(--text-color); }
.empty-state { text-align: center; padding: 1rem; min-height: 260px; display: grid; place-content: center; justify-items: center; gap: .75rem; color: var(--text-color); border: 1px dashed var(--surface-border); }
.dialog-form { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; padding-top: .4rem; }
.dialog-form.two-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); }
:deep(.responsive-dialog) { width: min(680px, calc(100vw - 2rem)); }
:deep(.narrow-dialog) { width: min(520px, calc(100vw - 2rem)); }
:global(.expediente-dialog) { width: min(680px, calc(100vw - 2rem)); }
:global(.expediente-dialog-narrow) { width: min(520px, calc(100vw - 2rem)); }
:deep(.p-progressbar) { height: .42rem; border-radius: 0; background: var(--p-progressbar-background); }

.identity-lockup, .document-main, .history-row, .consent-copy, .document-copy, .rejection-copy {
    overflow-wrap: anywhere;
}
.document-final-section { margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--surface-border); }
.return-link { color: var(--k-brand); text-decoration: underline; }
.rail-nav button:focus-visible, .document-history summary:focus-visible, .return-link:focus-visible,
#documento-solicitud-titulo:focus {
    outline: 2px solid var(--k-brand);
    outline-offset: 2px;
}
.rail-nav button:focus-visible, .document-history summary:focus-visible { outline-offset: -2px; }
.dialog-form small, .dialog-form :deep(.text-surface-500) { color: var(--text-color); }
.editor-grid, .dialog-form {
    --expediente-field-border: color-mix(in srgb, var(--text-color) 65%, var(--surface-card));
}
.editor-grid :deep(.p-inputtext:not(.p-invalid)), .dialog-form :deep(.p-inputtext:not(.p-invalid)) {
    --p-inputtext-border-color: var(--expediente-field-border);
}
.editor-grid :deep(.p-textarea:not(.p-invalid)), .dialog-form :deep(.p-textarea:not(.p-invalid)) {
    --p-textarea-border-color: var(--expediente-field-border);
}
.dialog-form :deep(.p-select:not(.p-invalid):not(.p-disabled)) {
    --p-select-border-color: var(--expediente-field-border);
}
.dossier-shell :deep(.p-button:disabled:not(.p-button-loading)), .editor-grid :deep(.p-inputtext:disabled), .editor-grid :deep(.p-textarea:disabled), .dialog-form :deep(.p-select.p-disabled) {
    opacity: 1;
    color: var(--text-color);
    background: var(--surface-hover);
    border-color: var(--surface-border);
}
.dialog-form :deep(.p-select.p-disabled .p-select-label) { color: var(--text-color); }
.dialog-form :deep(.p-selectbutton) { flex-wrap: wrap; }

@media (max-width: 900px) {
    .dossier-header { align-items: flex-start; flex-direction: column; }
    .header-actions { width: 100%; justify-content: flex-start; }
    .dossier-grid { grid-template-columns: minmax(0, 1fr); }
    .dossier-rail { min-height: auto; border-right: 0; border-bottom: 1px solid var(--surface-border); padding-bottom: .7rem; }
    .rail-stat-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .rail-nav { grid-template-columns: repeat(3, minmax(0, 1fr)); padding-bottom: .3rem; }
    .rail-nav button { min-width: 0; border-left: 0; border-bottom: 3px solid transparent; }
    .rail-nav button[aria-current="true"] { border-left: 0; border-bottom-color: var(--p-primary-color); }
    .workspace-section { min-height: 540px; }
}

@media (max-width: 640px) {
    .rail-nav { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .rail-nav button { min-width: 0; min-height: 3rem; line-height: 1.25; }
    .identity-mark { width: 3rem; height: 3rem; flex-basis: 3rem; }
    .identity-meta { flex-direction: column; gap: .2rem; }
    .header-actions :deep(.p-button) { flex: 1 1 auto; }
    .rail-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .section-heading { align-items: flex-start; flex-direction: column; }
    .section-heading > :deep(.p-button) { width: 100%; }
    .flow-balance { text-align: left; }
    .editor-grid, .dialog-form.two-columns { grid-template-columns: minmax(0, 1fr); }
    .field-span-2, .full-field { grid-column: auto; }
    .document-row { grid-template-columns: 40px minmax(0, 1fr); }
    .document-status-column { grid-column: 2; }
    .document-row .row-actions { grid-column: 1 / -1; justify-content: flex-end; }
    .record-row { grid-template-columns: 40px minmax(0, 1fr) auto; }
    .record-contact { grid-column: 2; }
    .record-row .row-actions { grid-column: 3; grid-row: 1 / span 2; }
    .consent-row { grid-template-columns: 40px minmax(0, 1fr); }
    .consent-row .row-actions { grid-column: 2; justify-content: flex-start; }
}
</style>
