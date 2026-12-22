import 'vue-sonner/style.css';
import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme } from './composables/useAppearance';
import { setUsdRate } from './composables/useCurrency';

const appName = import.meta.env.VITE_APP_NAME || 'Envasadora Andina ERP';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        setUsdRate((props.initialPage.props as { currency?: { usd_rate?: number } }).currency?.usd_rate);
        router.on('navigate', (event) => setUsdRate((event.detail.page.props as { currency?: { usd_rate?: number } }).currency?.usd_rate));
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: 'hsl(221 83% 53%)',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
