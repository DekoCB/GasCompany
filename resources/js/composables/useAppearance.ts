import { computed, onMounted, ref } from 'vue';

export type Appearance = 'light' | 'dark' | 'system';

const STORAGE_KEY = 'appearance';
const isBrowser = typeof window !== 'undefined';

const readStored = (): Appearance => {
    if (!isBrowser) return 'system';
    const v = localStorage.getItem(STORAGE_KEY);
    return v === 'light' || v === 'dark' || v === 'system' ? v : 'system';
};

// Estado compartido por todos los componentes (selector, botón del header, etc.).
const appearance = ref<Appearance>(readStored());
const systemDark = ref(isBrowser ? window.matchMedia('(prefers-color-scheme: dark)').matches : false);
const isDark = computed(() => (appearance.value === 'system' ? systemDark.value : appearance.value === 'dark'));

function apply(animate = false) {
    const root = document.documentElement;
    if (animate) {
        root.classList.add('theme-transition');
        window.setTimeout(() => root.classList.remove('theme-transition'), 250);
    }
    root.classList.toggle('dark', isDark.value);
    root.style.colorScheme = isDark.value ? 'dark' : 'light';
}

export function updateTheme(value: Appearance) {
    appearance.value = value;
    apply();
}

let initialized = false;

export function initializeTheme() {
    if (!isBrowser || initialized) return;
    initialized = true;

    appearance.value = readStored();
    apply();

    // Cambios del sistema operativo (solo importan en modo "system").
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
        systemDark.value = e.matches;
        apply(true);
    });

    // Sincroniza varias pestañas abiertas.
    window.addEventListener('storage', (e) => {
        if (e.key === STORAGE_KEY) {
            appearance.value = readStored();
            apply(true);
        }
    });
}

export function useAppearance() {
    onMounted(initializeTheme);

    function updateAppearance(value: Appearance) {
        appearance.value = value;
        localStorage.setItem(STORAGE_KEY, value);
        apply(true);
    }

    function toggle() {
        updateAppearance(isDark.value ? 'light' : 'dark');
    }

    return { appearance, isDark, updateAppearance, toggle };
}
