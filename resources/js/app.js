import { createApp, h } from "vue";
import { createInertiaApp, router } from "@inertiajs/vue3";
import { installUnsavedChangesGuard } from "@/Utils/unsavedChanges";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { ZiggyVue } from "../../vendor/tightenco/ziggy";

import { KronikPreset } from "./theme/kronik";
import PrimeVue from "primevue/config";
import { primeVueLocale } from "./Utils/primeVueLocale";
import Select from "primevue/select";
import { guardPrimeVueSelectOverlay } from "./Utils/primeVueSelectOverlay";
import AnimateOnScroll from "primevue/animateonscroll";

import ConfirmationService from "primevue/confirmationservice";
import ToastService from "primevue/toastservice";
import twemojiDirective from "./Directives/twemoji";
import empresaOperacionDirective from "./Directives/empresaOperacion";

import "./bootstrap";
import "@fontsource-variable/inter";
import "@fontsource-variable/inter/wght-italic.css";
import "@fontsource-variable/caveat";
import "../css/app.css";
import "@sakai-vue/assets/styles.scss";
import "../css/kronik.css";

const appName = import.meta.env.VITE_APP_NAME || "Laravel";
guardPrimeVueSelectOverlay(Select);
installUnsavedChangesGuard(router);

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob("./Pages/**/*.vue"),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(PrimeVue, {
                locale: primeVueLocale,
                theme: {
                    preset: KronikPreset,
                    options: {
                        darkModeSelector: ".app-dark",
                    },
                },
            })
            .use(ConfirmationService)
            .use(ToastService)
            .directive("animateonscroll", AnimateOnScroll)
            .directive("twemoji", twemojiDirective)
            .directive("empresa-operacion", empresaOperacionDirective)
            .mount(el);
    },
    progress: {
        color: "#4B5563",
    },
});
