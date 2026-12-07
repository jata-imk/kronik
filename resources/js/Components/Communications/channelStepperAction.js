export function resolveChannelCurrentStep(state) {
    if (!state) return "connection";
    if (state.current_step) return state.current_step;
    if (!state.configured) return "connection";
    if (!state.approved) return "approval";
    if (!state.team_enabled) return "team";
    return "delivery";
}

export function isChannelReady(state, steps = null) {
    if (!state) return false;
    if (typeof state.ready === "boolean") return state.ready;
    if (Array.isArray(steps) && steps.length) {
        return steps.every((step) => step.status === "completed");
    }
    return (
        !!state.configured &&
        !!state.approved &&
        !!state.team_enabled &&
        !!state.environment_enabled
    );
}

export function resolveChannelAction({
    state,
    editing = false,
    canManage = false,
    canTest = false,
    canEnable = false,
    canCheck = false,
    hasSender = false,
    processing = false,
    steps = null,
}) {
    if (!state || editing) return null;

    if (isChannelReady(state, steps)) {
        return canTest
            ? {
                  label: "Ir a Pruebas",
                  icon: "pi pi-play",
                  event: "test",
                  severity: "secondary",
                  outlined: true,
                  loading: false,
              }
            : null;
    }

    const currentStepKey = resolveChannelCurrentStep(state);

    if (currentStepKey === "connection") {
        if (!canManage) return null;
        if (state.channel === "sms") {
            return state.approved
                ? null
                : {
                      label: "Configurar canal",
                      icon: "pi pi-sliders-h",
                      event: "edit",
                      severity: undefined,
                      outlined: false,
                      loading: false,
                  };
        }
        if (state.channel === "email" && hasSender && state.approved) {
            return canEnable
                ? {
                      label: "Activar canal en este equipo",
                      icon: "pi pi-power-off",
                      event: "toggle",
                      severity: undefined,
                      outlined: false,
                      loading: processing,
                  }
                : null;
        }
        return {
            label: "Configurar canal",
            icon: "pi pi-sliders-h",
            event: "edit",
            severity: undefined,
            outlined: false,
            loading: false,
        };
    }

    if (currentStepKey === "approval") {
        return canManage
            ? {
                  label: "Configurar canal",
                  icon: "pi pi-sliders-h",
                  event: "edit",
                  severity: undefined,
                  outlined: false,
                  loading: false,
              }
            : null;
    }

    if (currentStepKey === "team") {
        if (!canManage) return null;
        if (canEnable) {
            return {
                label: "Activar canal en este equipo",
                icon: "pi pi-power-off",
                event: "toggle",
                severity: undefined,
                outlined: false,
                loading: processing,
            };
        }
        return {
            label: "Configurar canal",
            icon: "pi pi-sliders-h",
            event: "edit",
            severity: undefined,
            outlined: false,
            loading: false,
        };
    }

    if (currentStepKey === "delivery") {
        return canTest && canCheck
            ? {
                  label: "Comprobar conexión",
                  icon: "pi pi-link",
                  event: "test",
                  severity: "secondary",
                  outlined: true,
                  loading: false,
              }
            : null;
    }

    return null;
}
