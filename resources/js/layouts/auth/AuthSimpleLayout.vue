<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useAppearance } from '@/composables/useAppearance';
import { StationScene } from '@/lib/stationScene';
import { Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, Moon, Sun } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        /** Muestra primero la vista de portada y el formulario aparece al avanzar. */
        hero?: boolean;
    }>(),
    { hero: false },
);

/*
 * Pantalla de acceso en dos estados sobre un modelo 3D de la gasolinera:
 *  1) portada: vista frontal con la palabra gigante detrás de la estación;
 *  2) acceso: la cámara gira a tres cuartos y aparece el formulario.
 * Un giro de rueda, deslizar, una tecla o el botón cambian de estado. Todo se anima con
 * Web Animations (interfaz) y con interpolaciones propias (cámara, letras, hora del día).
 */
const { isDark, updateAppearance } = useAppearance();
const calm = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const stage = ref<HTMLElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);
const night = ref(isDark.value);
const noGl = ref(false);
const pre = ref(props.hero && !calm);
const inS2 = ref(!props.hero);

let scene: StationScene | null = null;
let locked = false;
let k = night.value ? 1 : 0;
const timers: number[] = [];

// ---------------------------------------------------------------- curvas
function bezier(x1: number, y1: number, x2: number, y2: number) {
    const cx = 3 * x1;
    const bx = 3 * (x2 - x1) - cx;
    const ax = 1 - cx - bx;
    const cy = 3 * y1;
    const by = 3 * (y2 - y1) - cy;
    const ay = 1 - cy - by;
    const X = (t: number) => ((ax * t + bx) * t + cx) * t;
    const Y = (t: number) => ((ay * t + by) * t + cy) * t;
    return (x: number) => {
        let t = x;
        for (let i = 0; i < 8; i++) {
            const e = X(t) - x;
            const d = (3 * ax * t + 2 * bx) * t + cx;
            if (Math.abs(e) < 1e-5 || Math.abs(d) < 1e-6) break;
            t -= e / d;
        }
        return Y(Math.min(1, Math.max(0, t)));
    };
}
const QOUT = bezier(0.25, 1, 0.5, 1);
const COUT = bezier(0.33, 1, 0.68, 1);
const CIN = bezier(0.32, 0, 0.67, 0);
const CSS_COUT = 'cubic-bezier(.33,1,.68,1)';
const CSS_CIN = 'cubic-bezier(.32,0,.67,0)';
const inOut = (x: number) => (x < 0.5 ? 4 * x * x * x : 1 - (-2 * x + 2) ** 3 / 2);

// ---------------------------------------------------------------- interpolaciones (3D)
type Tween = { start: number; delay: number; dur: number; ease: (x: number) => number; fn: (v: number) => void; done?: () => void };
const tweens: Tween[] = [];
let tweenRaf = 0;
function tween(delay: number, dur: number, ease: (x: number) => number, fn: (v: number) => void, done?: () => void) {
    tweens.push({ start: performance.now(), delay, dur, ease, fn, done });
    if (!tweenRaf) tweenRaf = requestAnimationFrame(tick);
}
function tick(now: number) {
    for (let i = tweens.length - 1; i >= 0; i--) {
        const t = tweens[i];
        const x = (now - t.start - t.delay) / t.dur;
        if (x < 0) continue;
        t.fn(t.ease(Math.min(1, x)));
        if (x >= 1) {
            tweens.splice(i, 1);
            t.done?.();
        }
    }
    tweenRaf = tweens.length ? requestAnimationFrame(tick) : 0;
}

// ---------------------------------------------------------------- animaciones de interfaz
const anims: Animation[] = [];
function run(el: Element | null | undefined, keyframes: Keyframe[], delay: number, duration: number, easing = 'linear') {
    if (!el) return;
    anims.push(el.animate(keyframes, { fill: 'both', delay, duration, easing }));
}
function clearAnims() {
    anims.forEach((a) => a.cancel());
    anims.length = 0;
}
const q = (sel: string) => Array.from(stage.value?.querySelectorAll(sel) ?? []);

function rise(reverse: boolean): Keyframe[] {
    const kf: Keyframe[] = [];
    for (let i = 0; i <= 54; i++) {
        const t = (i / 54) * 1.8;
        let f = t < 0.47 ? 1 - 1.506 * t : 0.293 * Math.exp(-(t - 0.47) / 0.232);
        if (i === 54) f = 0;
        kf.push({ offset: i / 54, transform: `translateY(${(reverse ? 1 - f : f) * window.innerHeight}px)`, opacity: 1 });
    }
    return kf;
}

type Letter = { o: number; y: number };
function wordTo(delayOf: (i: number) => number, dur: number, ease: (x: number) => number, apply: (l: Letter, v: number) => void) {
    if (!scene) return;
    for (let i = 0; i < 6; i++) tween(delayOf(i), dur, ease, (v) => scene && apply(scene.letters[i], v));
}

function heroIn(base: number) {
    q('.t-in').forEach((el) => run(el, [{ transform: 'translateY(-100%)' }, { transform: 'none' }], base + 390, 950, CSS_COUT));
    q('.b-in').forEach((el) => run(el, [{ transform: 'translateY(100%)' }, { transform: 'none' }], base + 450, 900, CSS_COUT));
    [730, 870, 970, 1000].forEach((d, i) => run(q('.cap-in')[i], [{ transform: 'translateY(100%)' }, { transform: 'none' }], base + d, 220, CSS_COUT));
    run(q('.cue')[0], [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], base + 1100, 400, CSS_COUT);
    // las letras aparecen en el orden 1, 2, 5, 4, 3, 6
    const L = [0, 100, 270, 240, 200, 370];
    wordTo((i) => base + 630 + L[i], 450, COUT, (l, v) => {
        l.o = v;
        l.y = 1.6 * (1 - v);
    });
}

// ---------------------------------------------------------------- transiciones
function go(forward: boolean) {
    if (locked || inS2.value === forward) return;
    locked = true;
    clearAnims();
    const lag = forward ? { t: 0, p: 100, b: 100, c: 150 } : { t: 100, p: 0, b: 0, c: 0 };

    if (forward) {
        run(q('.t-in')[0], [{ transform: 'none' }, { transform: 'translateY(-100%)' }], 0, 280, CSS_CIN);
        run(q('.b-in')[0], [{ transform: 'none' }, { transform: 'translateY(100%)' }], 50, 250, CSS_CIN);
        q('.cap-in').forEach((el, i) => run(el, [{ transform: 'none' }, { transform: 'translateY(100%)' }], i * 20, 260, CSS_CIN));
        run(q('.cue')[0], [{ opacity: 1 }, { opacity: 0 }], 0, 200);
        wordTo((i) => i * 65, 450, CIN, (l, v) => (l.y = v * 46));
        tween(20, 560, CIN, (v) => scene && (scene.moundL = v));
        tween(150, 450, CIN, (v) => scene && (scene.moundR = v));
        tween(300, 1900, COUT, (v) => scene && (scene.cam = v));
        run(q('.s2-title')[0], rise(false), 180 + lag.t, 1800);
        run(q('.s2-text')[0], rise(false), 180 + lag.p, 1800);
        run(q('.s2-back')[0], rise(false), 180 + lag.b, 1800);
        run(q('.card')[0], rise(false), 180 + lag.c, 1800);
    } else {
        inS2.value = false;
        run(q('.s2-title')[0], rise(true), lag.t, 1800);
        run(q('.s2-text')[0], rise(true), lag.p, 1800);
        run(q('.s2-back')[0], rise(true), lag.b, 1800);
        run(q('.card')[0], rise(true), lag.c, 1800);
        tween(200, 1700, COUT, (v) => scene && (scene.cam = 1 - v));
        heroIn(800);
        tween(800, 1700, QOUT, (v) => scene && (scene.moundR = 1 - v));
        tween(840, 1700, QOUT, (v) => scene && (scene.moundL = 1 - v));
    }

    timers.push(
        window.setTimeout(() => {
            inS2.value = forward;
            clearAnims();
            locked = false;
            if (forward) nextTick(() => (document.getElementById('email') as HTMLInputElement | null)?.focus({ preventScroll: true }));
        }, 2300),
    );
}

// ---------------------------------------------------------------- entradas
function onWheel(e: WheelEvent) {
    if ((e.target as Element)?.closest?.('.card')) return;
    e.preventDefault();
    if (!props.hero || Math.abs(e.deltaY) <= 4) return;
    go(e.deltaY > 0);
}
function onKey(e: KeyboardEvent) {
    const el = e.target as HTMLElement;
    if (el && el !== document.body && el !== stage.value) return;
    if (!props.hero) return;
    if (['ArrowDown', 'PageDown', ' '].includes(e.key)) {
        e.preventDefault();
        go(true);
    } else if (['ArrowUp', 'PageUp', 'Escape'].includes(e.key)) {
        e.preventDefault();
        go(false);
    }
}
let touchY = 0;
function onTouchStart(e: TouchEvent) {
    touchY = e.touches[0].clientY;
}
function onTouchMove(e: TouchEvent) {
    if ((e.target as Element)?.closest?.('.card')) return;
    e.preventDefault();
}
function onTouchEnd(e: TouchEvent) {
    if (!props.hero || (e.target as Element)?.closest?.('.card')) return;
    const dy = touchY - e.changedTouches[0].clientY;
    if (Math.abs(dy) > 30) go(dy > 0);
}
function onPointer(e: PointerEvent) {
    if (!scene) return;
    scene.pointer.x = (e.clientX / window.innerWidth - 0.5) * 2;
    scene.pointer.y = (e.clientY / window.innerHeight - 0.5) * -2;
}
function onResize() {
    scene?.resize();
}

// ---------------------------------------------------------------- hora del día
function pick(toNight: boolean) {
    if (toNight === night.value) return;
    night.value = toNight;
    const from = k;
    const to = toNight ? 1 : 0;
    let flipped = false;
    const flip = () => updateAppearance(toNight ? 'dark' : 'light');
    if (calm) {
        k = to;
        if (scene) scene.k = k;
        stage.value?.style.setProperty('--k', String(k));
        flip();
        return;
    }
    tween(0, 1400, inOut, (v) => {
        k = from + (to - from) * v;
        if (scene) scene.k = k;
        stage.value?.style.setProperty('--k', k.toFixed(3));
        if (!flipped && v > 0.5) {
            flipped = true;
            flip();
        }
    });
}

// ---------------------------------------------------------------- ciclo de vida
onMounted(() => {
    stage.value?.style.setProperty('--k', String(k));
    try {
        scene = new StationScene(canvas.value!);
        scene.k = k;
        scene.cam = props.hero ? 0 : 1;
        for (let i = 0; i < 6; i++) scene.letters[i] = { o: props.hero ? 0 : 1, y: props.hero ? 0 : 46 };
        scene.moundL = scene.moundR = props.hero ? (calm ? 0 : 1) : 1;
        if (props.hero && !calm) scene.intro = 0;
    } catch {
        noGl.value = true;
    }

    window.addEventListener('resize', onResize);
    window.addEventListener('wheel', onWheel, { passive: false });
    window.addEventListener('keydown', onKey);
    window.addEventListener('pointermove', onPointer);
    const st = stage.value!;
    st.addEventListener('touchstart', onTouchStart, { passive: true });
    st.addEventListener('touchmove', onTouchMove, { passive: false });
    st.addEventListener('touchend', onTouchEnd, { passive: true });

    if (!props.hero) return;
    if (calm) {
        if (scene) scene.letters.forEach((l) => (l.o = 1));
        pre.value = false;
        return;
    }
    // la entrada arranca cuando la fuente está lista (con un máximo de 2,5 s)
    const t0 = performance.now();
    const start = () => {
        pre.value = false;
        locked = true;
        tween(0, 1350, QOUT, (v) => scene && (scene.intro = v));
        tween(0, 1700, QOUT, (v) => scene && (scene.moundR = 1 - v));
        tween(40, 1700, QOUT, (v) => scene && (scene.moundL = 1 - v));
        requestAnimationFrame(() => {
            run(q('.nav-in')[0], [{ opacity: 0 }, { opacity: 1 }], 100, 400);
            run(q('.mode')[0], [{ opacity: 0 }, { opacity: 1 }], 530, 300);
            heroIn(0);
        });
        timers.push(
            window.setTimeout(() => {
                locked = false;
            }, 1450),
            window.setTimeout(() => clearAnims(), 2300),
        );
    };
    const wait = () => (document.fonts.status === 'loaded' || performance.now() - t0 > 2500 ? start() : requestAnimationFrame(wait));
    wait();
});

onBeforeUnmount(() => {
    scene?.dispose();
    scene = null;
    timers.forEach((t) => clearTimeout(t));
    clearAnims();
    tweens.length = 0;
    cancelAnimationFrame(tweenRaf);
    window.removeEventListener('resize', onResize);
    window.removeEventListener('wheel', onWheel);
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('pointermove', onPointer);
});
</script>

<template>
    <main ref="stage" class="stage" :class="{ pre, 's2-on': inS2, nogl: noGl, hero: props.hero }">
        <canvas ref="canvas" class="gl" aria-hidden="true" />
        <div class="shade" />

        <header class="nav">
            <Link :href="route('home')" class="brand nav-in">
                <AppLogoIcon class="size-[1.6em] fill-current" />
                <span>Envasadora Andina</span>
            </Link>
            <div class="mode" role="group" aria-label="Momento del día">
                <button type="button" :aria-pressed="!night" @click="pick(false)"><Sun class="size-4" /><span>Mañana</span></button>
                <button type="button" :aria-pressed="night" @click="pick(true)"><Moon class="size-4" /><span>Noche</span></button>
            </div>
        </header>

        <!-- Estado 1: portada -->
        <section v-if="props.hero" class="hero-ui" :inert="inS2">
            <h2 class="h-title"><span class="t-in">Energía segura, de la planta a tu hogar.</span></h2>
            <p class="h-body"><span class="b-in">Gas envasado, despachado y cobrado con control total, de punta a punta.</span></p>
            <button type="button" class="cue" @click="go(true)"><span>Ingresar al sistema</span><ArrowDown class="size-4" /></button>
            <div class="caps">
                <div
                    v-for="(c, i) in [['Gas envasado,', 'con seguridad.'], ['Despacho ágil,', 'control total.'], ['Cada balón,', 'trazado.'], ['Del almacén', 'a tu hogar.']]"
                    :key="i"
                    class="cap"
                    :style="{ '--i': i }"
                >
                    <div class="cap-in">
                        <em>0{{ i + 1 }}</em>
                        <span>{{ c[0] }}<br />{{ c[1] }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Estado 2: acceso -->
        <section class="s2" :inert="props.hero && !inS2">
            <div v-if="props.hero" class="scrim" />
            <h1 v-if="props.hero" class="s2-title">Accede a la central de la planta.</h1>
            <p v-if="props.hero" class="s2-text">
                Ventas, almacén, cobranzas y compras en un solo lugar. Cada balón, cada despacho y cada pago quedan registrados con trazabilidad completa.
            </p>
            <button v-if="props.hero" type="button" class="s2-back" @click="go(false)"><ArrowLeft class="size-5" /><span>Volver</span></button>

            <section class="card">
                <div class="mb-6 space-y-1.5 text-center">
                    <h2 class="text-xl font-medium">{{ title }}</h2>
                    <p class="text-sm text-muted-foreground">{{ description }}</p>
                </div>
                <slot />
            </section>
        </section>
    </main>
</template>

<style scoped>
.stage {
    --u: min(calc(100vw / 1440), calc(100vh / 810));
    --k: 1;
    --ink: color-mix(in srgb, #10192a calc((1 - var(--k)) * 100%), #ede3da);
    --soft: color-mix(in srgb, #1a2438 calc((1 - var(--k)) * 100%), rgba(237, 227, 218, 0.86));
    position: fixed;
    inset: 0;
    overflow: hidden;
    background: linear-gradient(#0b1426, #13203f);
    color: var(--ink);
    font-family: 'Instrument Sans', system-ui, sans-serif;
    -webkit-font-smoothing: antialiased;
}
.gl {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
}
.shade {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(rgba(10, 16, 30, calc(0.08 + var(--k) * 0.5)) 0%, rgba(10, 16, 30, 0) 34%, rgba(10, 16, 30, 0) 72%, rgba(10, 16, 30, calc(0.16 + var(--k) * 0.28)) 100%);
}
.pre .nav-in,
.pre .mode,
.pre .hero-ui {
    opacity: 0;
}

/* ---- barra superior */
.nav {
    position: absolute;
    inset: 0 0 auto 0;
    z-index: 5;
    height: calc(86 * var(--u));
    min-height: 56px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 calc(30 * var(--u)) 0 calc(26 * var(--u));
}
.brand {
    display: inline-flex;
    align-items: center;
    gap: 0.5em;
    font-size: max(17px, calc(24 * var(--u)));
    font-weight: 500;
    letter-spacing: -0.025em;
    color: var(--ink);
}
.mode {
    display: inline-grid;
    grid-auto-flow: column;
    gap: 2px;
    padding: 3px;
    border-radius: 999px;
    background: rgba(120, 132, 150, 0.28);
    border: 1px solid rgba(255, 255, 255, 0.22);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
}
.mode button {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: max(32px, calc(38 * var(--u)));
    padding: 0 max(12px, calc(16 * var(--u)));
    border-radius: 999px;
    font-size: max(12px, calc(14 * var(--u)));
    font-weight: 500;
    color: var(--ink);
    cursor: pointer;
    transition:
        background 0.3s,
        color 0.3s;
}
.mode button[aria-pressed='true'] {
    background: linear-gradient(160deg, #fdeccb, #f6b86a 90%);
    color: #2a1a05;
    box-shadow: inset 0 0 12px rgba(255, 255, 255, 0.6);
}
.mode button:focus-visible,
.cue:focus-visible,
.s2-back:focus-visible {
    outline: 2px solid #fff;
    outline-offset: 2px;
}

/* ---- estado 1 */
.hero-ui {
    position: absolute;
    inset: 0;
    pointer-events: none;
    z-index: 3;
}
.hero-ui > * {
    pointer-events: auto;
}
.h-title {
    position: absolute;
    left: calc(38 * var(--u));
    top: calc(93 * var(--u));
    overflow: hidden;
    padding-bottom: 0.08em;
    font-size: calc(43 * var(--u));
    line-height: 1.2;
    font-weight: 500;
    letter-spacing: -0.015em;
    text-transform: uppercase;
    white-space: nowrap;
    color: var(--ink);
}
.t-in,
.b-in {
    display: block;
}
.h-body {
    position: absolute;
    left: calc(1190 * var(--u));
    top: calc(99 * var(--u));
    width: calc(214 * var(--u));
    overflow: hidden;
    font-size: max(12px, calc(12.8 * var(--u)));
    line-height: 1.36;
    color: var(--soft);
}
.cue {
    position: absolute;
    left: 50%;
    bottom: calc(82 * var(--u));
    translate: -50% 0;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    height: max(40px, calc(46 * var(--u)));
    padding: 0 max(18px, calc(24 * var(--u)));
    border-radius: 999px;
    font-size: max(13px, calc(15 * var(--u)));
    font-weight: 500;
    white-space: nowrap;
    background: color-mix(in srgb, #ffffff calc((1 - var(--k)) * 100%), #0d1117);
    color: color-mix(in srgb, #0d1117 calc((1 - var(--k)) * 100%), #fff);
    cursor: pointer;
}
.caps {
    position: absolute;
    inset: auto 0 calc(14 * var(--u)) 0;
    height: calc(40 * var(--u));
    min-height: 36px;
}
.cap {
    position: absolute;
    bottom: 0;
    overflow: hidden;
    left: calc((37 + var(--i) * 376) * var(--u));
}
.cap-in {
    display: flex;
    align-items: center;
    gap: calc(14 * var(--u));
}
.cap-in em {
    font-style: normal;
    font-size: calc(33 * var(--u));
    font-weight: 300;
    line-height: 1;
}
.cap-in span {
    border-left: 1px solid rgba(150, 160, 180, 0.5);
    padding-left: calc(12 * var(--u));
    font-size: max(11px, calc(11.8 * var(--u)));
    line-height: 1.3;
    color: var(--soft);
}

/* ---- estado 2 */
.s2 {
    position: absolute;
    inset: 0;
    z-index: 3;
    pointer-events: none;
}
.s2 > * {
    pointer-events: auto;
}
.stage.hero:not(.s2-on) .s2-title,
.stage.hero:not(.s2-on) .s2-text,
.stage.hero:not(.s2-on) .s2-back,
.stage.hero:not(.s2-on) .card {
    opacity: 0;
}
.stage.hero.s2-on .hero-ui {
    visibility: hidden;
}
.scrim {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(90deg, color-mix(in srgb, rgba(255, 255, 255, 0.5) calc((1 - var(--k)) * 100%), rgba(8, 14, 28, 0.62)) 0%, transparent 58%);
}
.stage.hero:not(.s2-on) .scrim {
    opacity: 0;
}
.s2-title {
    position: absolute;
    left: calc(74 * var(--u));
    top: calc(124 * var(--u));
    width: calc(420 * var(--u));
    font-size: calc(37.7 * var(--u));
    line-height: 1.15;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: -0.01em;
    color: var(--ink);
}
.s2-text {
    position: absolute;
    left: calc(74 * var(--u));
    top: calc(330 * var(--u));
    width: calc(300 * var(--u));
    font-size: max(12px, calc(14.2 * var(--u)));
    line-height: 1.5;
    color: var(--soft);
}
.s2-back {
    position: absolute;
    left: calc(73 * var(--u));
    top: calc(560 * var(--u));
    display: inline-flex;
    align-items: center;
    gap: 10px;
    font-size: max(13px, calc(15 * var(--u)));
    font-weight: 500;
    color: var(--ink);
    cursor: pointer;
}
.card {
    position: absolute;
    left: calc(930 * var(--u));
    top: max(76px, calc(110 * var(--u)));
    width: min(420px, calc(100vw - 32px));
    max-height: calc(100% - max(76px, calc(110 * var(--u))) - 24px);
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 28px 28px 24px;
    border-radius: 20px;
    color: var(--ink);
    border: 1px solid color-mix(in srgb, rgba(255, 255, 255, 0.7) calc((1 - var(--k)) * 100%), rgba(255, 255, 255, 0.14));
    background: color-mix(in srgb, rgba(255, 255, 255, 0.86) calc((1 - var(--k)) * 100%), rgba(10, 18, 36, 0.78));
    -webkit-backdrop-filter: blur(18px);
    backdrop-filter: blur(18px);
    box-shadow: 0 24px 60px -24px rgba(8, 16, 36, 0.55);
}
/* Páginas sin portada (recuperar contraseña…): el formulario va centrado */
.stage:not(.hero) .card {
    left: 50%;
    translate: -50% 0;
}

/* ---- teléfonos y tablets verticales */
@media (max-width: 820px), (max-aspect-ratio: 1/1) {
    .stage {
        --u: calc(100vw / 390);
    }
    .nav {
        padding: 0 16px;
    }
    .mode span {
        display: none;
    }
    .mode button {
        padding: 0 12px;
    }
    .h-title {
        left: 18px;
        right: 18px;
        top: 76px;
        white-space: normal;
        font-size: min(28px, 7vw);
    }
    .h-body {
        left: 18px;
        top: calc(76px + 3 * 1.2 * min(28px, 7vw) + 12px);
        width: min(300px, 66vw);
        font-size: 13px;
    }
    .cue {
        bottom: 128px;
        height: 44px;
        font-size: 14px;
    }
    .caps {
        inset: auto 18px 16px 18px;
        height: auto;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .cap {
        position: static;
    }
    .cap-in em {
        font-size: 22px;
    }
    .cap-in span {
        font-size: 11px;
        padding-left: 10px;
    }
    .s2-title {
        left: 18px;
        top: 76px;
        width: calc(100% - 36px);
        font-size: min(22px, 5.8vw);
    }
    .s2-text {
        display: none;
    }
    .s2-back {
        left: 18px;
        top: auto;
        bottom: 18px;
        font-size: 14px;
    }
    .card {
        left: 50%;
        translate: -50% 0;
        top: calc(76px + 3.4 * min(22px, 5.8vw) + 8px);
        max-height: calc(100% - (76px + 3.4 * min(22px, 5.8vw) + 8px) - 56px);
        padding: 22px 20px 18px;
    }
    .stage:not(.hero) .card {
        top: 84px;
        max-height: calc(100% - 100px);
    }
}
@media (max-height: 520px) and (orientation: landscape) {
    .stage {
        --u: calc(100vh / 470);
    }
    .cue,
    .caps {
        display: none;
    }
    .card {
        padding: 16px 20px;
        left: auto;
        right: 24px;
        top: 60px;
    }
}
</style>
