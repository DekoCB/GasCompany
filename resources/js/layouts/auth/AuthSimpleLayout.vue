<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import StationSvg from '@/components/StationSvg.vue';
import { useAppearance } from '@/composables/useAppearance';
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps<{
    title?: string;
    description?: string;
}>();

/*
 * Escena de acceso: gasolinera con niebla. Un único reloj (requestAnimationFrame) calcula
 * el hundimiento, la niebla y los colores. El cambio mañana/noche ocurre cuando la niebla
 * cubre la escena, y es también el cambio de tema claro/oscuro de todo el sistema.
 */
const { isDark, updateAppearance } = useAppearance();

const hero = ref<HTMLElement | null>(null);
const fog = ref<HTMLCanvasElement | null>(null);
const night = ref(isDark.value);
const shown = ref(isDark.value); // conjunto visible (se intercambia en el punto más profundo)

const SINK = 240;
const RISE = 820;
const DEPTH = 0.27;
const clamp = (x: number, a = 0, b = 1) => Math.min(b, Math.max(a, x));
const smooth = (a: number, b: number, x: number) => {
    x = clamp((x - a) / (b - a));
    return x * x * (3 - 2 * x);
};

let k = night.value ? 1 : 0;
let from = k;
let target = k;
let start = 0;
let swapped = true;
let animating = false;
let queued: boolean | null = null;
let raf = 0;
let calm = false;

function pick(toNight: boolean) {
    if (toNight === night.value && queued === null) return;
    night.value = toNight;
    if (calm) {
        k = target = toNight ? 1 : 0;
        shown.value = toNight;
        updateAppearance(toNight ? 'dark' : 'light');
        return;
    }
    if (animating) queued = toNight;
    else begin(toNight, performance.now());
}

function begin(toNight: boolean, now: number) {
    target = toNight ? 1 : 0;
    from = k;
    start = now;
    swapped = false;
    animating = true;
}

// ---- niebla (WebGL2) ----
let gl: WebGL2RenderingContext | null = null;
const U: Record<string, WebGLUniformLocation | null> = {};

function initFog() {
    const cv = fog.value;
    if (!cv) return;
    gl = cv.getContext('webgl2', { alpha: true, premultipliedAlpha: true, antialias: false });
    if (!gl) return;
    const vs = `#version 300 es
    void main(){vec2 p=vec2(float((gl_VertexID<<1)&2),float(gl_VertexID&2));gl_Position=vec4(p*2.-1.,0,1);}`;
    const fs = `#version 300 es
    precision highp float;
    uniform vec2 R;uniform float T,S,K;out vec4 O;
    float h(vec2 p){p=fract(p*vec2(123.34,456.21));p+=dot(p,p+45.32);return fract(p.x*p.y);}
    float n(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);
      return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+vec2(1,1)),f.x),f.y);}
    float fbm(vec2 p){float a=.5,s=0.;mat2 m=mat2(1.6,1.2,-1.2,1.6);p=mat2(.8,.6,-.6,.8)*p+5.3;for(int i=0;i<5;i++){s+=a*n(p);p=m*p;a*=.5;}return s;}
    void main(){
      vec2 uv=gl_FragCoord.xy/R;uv.y=1.-uv.y;
      float asp=R.x/R.y;vec2 p=vec2(uv.x*asp,uv.y);
      float t=T*.05;
      vec2 w=vec2(fbm(p*1.3+vec2(t,-t*.6)),fbm(p*1.3+vec2(-t*.8,t)+7.));
      float d=fbm(p*1.9+w*1.7+vec2(t*1.6,-t*1.1+S*.5));
      float e=fbm(p*.9-w+vec2(-t,t*.5)+3.);
      float low=smoothstep(.70,1.04,uv.y+(d-.5)*.34);
      float sx=uv.x+(e-.5)*.28;
      float side=((1.-smoothstep(0.,.2,sx))+smoothstep(.8,1.,sx))*smoothstep(.25,.6,uv.y)*.2;
      float wisps=smoothstep(.5,.78,d)*smoothstep(.22,.5,uv.y)*(1.-smoothstep(.6,.86,uv.y))*.18;
      float rest=clamp(low+side+wisps,0.,1.);
      float front=1.02-S*.68;
      float rise=smoothstep(front-.02,front+.26,uv.y+(d-.5)*.5);
      float haze=S*(.3+.46*d);
      float a=clamp(max(rest,max(rise*.97,haze)),0.,1.);
      vec3 dayA=vec3(.97,.93,.84),dayB=vec3(.79,.78,.71);
      vec3 nitA=vec3(.40,.45,.57),nitB=vec3(.15,.19,.29);
      vec3 c=mix(mix(dayB,dayA,d*1.15),mix(nitB,nitA,d*1.1),K);
      vec2 q=(uv-vec2(.72,.74))*vec2(1.7,2.6);
      c=mix(c,vec3(.86,.55,.27),K*exp(-dot(q,q)*3.2)*.42*(1.-S));
      O=vec4(c*a,a);
    }`;
    const sh = (type: number, src: string) => {
        const o = gl!.createShader(type)!;
        gl!.shaderSource(o, src);
        gl!.compileShader(o);
        return o;
    };
    const pr = gl.createProgram()!;
    gl.attachShader(pr, sh(gl.VERTEX_SHADER, vs));
    gl.attachShader(pr, sh(gl.FRAGMENT_SHADER, fs));
    gl.linkProgram(pr);
    if (!gl.getProgramParameter(pr, gl.LINK_STATUS)) {
        gl = null;
        return;
    }
    gl.useProgram(pr);
    for (const u of ['R', 'T', 'S', 'K']) U[u] = gl.getUniformLocation(pr, u);
}

function resize() {
    const cv = fog.value;
    if (!gl || !cv) return;
    const w = Math.round(Math.min(window.innerWidth, 960));
    const h = Math.max(1, Math.round((w * window.innerHeight) / window.innerWidth));
    if (cv.width !== w || cv.height !== h) {
        cv.width = w;
        cv.height = h;
        gl.viewport(0, 0, w, h);
    }
}

function frame(now: number) {
    const el = hero.value;
    if (!el) return;
    const d = now - start;
    let y = 0;
    let s = 0;
    let dip = 0;
    let k2 = k;
    if (animating) {
        if (d < SINK) {
            const x = d / SINK;
            y = x * x * (3 - 2 * x) * DEPTH;
        } else {
            if (!swapped) {
                swapped = true;
                shown.value = target === 1;
                updateAppearance(target === 1 ? 'dark' : 'light');
            }
            y = Math.pow(1 - clamp((d - SINK) / RISE), 3.4) * DEPTH;
        }
        s = smooth(0, SINK * 0.92, d) * (1 - smooth(SINK + 70, SINK + RISE * 0.92, d));
        dip = smooth(30, 190, d) * (1 - smooth(330, 720, d));
        k = from + (target - from) * smooth(120, 520, d);
        k2 = k;
        if (d >= SINK + RISE) {
            animating = false;
            k = k2 = target;
            y = s = dip = 0;
            if (queued !== null && (queued ? 1 : 0) !== target) {
                const q = queued;
                queued = null;
                begin(q, now);
            } else queued = null;
        }
    }
    const st = el.style;
    st.setProperty('--sink', (y * window.innerHeight).toFixed(1) + 'px');
    st.setProperty('--k', k.toFixed(3));
    st.setProperty('--dip', dip.toFixed(3));
    if (gl && fog.value) {
        gl.uniform2f(U.R, fog.value.width, fog.value.height);
        gl.uniform1f(U.T, now / 1000);
        gl.uniform1f(U.S, s);
        gl.uniform1f(U.K, k);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
}

function loop(t: number) {
    frame(t);
    raf = requestAnimationFrame(loop);
}

onMounted(() => {
    hero.value?.style.setProperty('--k', k.toFixed(0));
    calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    initFog();
    resize();
    window.addEventListener('resize', resize);
    raf = requestAnimationFrame(loop);
});

onBeforeUnmount(() => {
    cancelAnimationFrame(raf);
    window.removeEventListener('resize', resize);
});
</script>

<template>
    <main ref="hero" class="hero">
        <div class="layer sky">
            <div class="sky-day" />
            <div class="sky-night" />
        </div>

        <div class="layer home">
            <div class="set" :class="{ 'is-on': !shown }"><StationSvg :night="false" /></div>
            <div class="set" :class="{ 'is-on': shown }"><StationSvg :night="true" /></div>
        </div>
        <div class="tilt" />
        <canvas ref="fog" class="fog" aria-hidden="true" />

        <div class="ui">
            <header class="bar">
                <Link :href="route('home')" class="brand">
                    <AppLogoIcon class="size-[1.7em] fill-current" />
                    Envasadora Andina
                </Link>
            </header>

            <section class="card">
                <div class="mb-6 space-y-1.5 text-center">
                    <h1 class="text-xl font-medium">{{ title }}</h1>
                    <p class="text-sm text-muted-foreground">{{ description }}</p>
                </div>
                <slot />
            </section>

            <div class="dock">
                <div class="toggle" role="group" aria-label="Momento del día">
                    <button type="button" class="m" :aria-pressed="!night" @click="pick(false)">
                        <b>Mañana</b><small>Tema claro</small>
                    </button>
                    <button type="button" class="n" :aria-pressed="night" @click="pick(true)">
                        <b>Noche</b><small>Tema oscuro</small>
                    </button>
                </div>
                <p class="cap">Gas envasado y distribuido con seguridad,<br /> de la planta a cada hogar.</p>
            </div>
        </div>
    </main>
</template>

<style scoped>
.hero {
    --u: min(calc(100vw / 1600), calc(100vh / 900));
    --k: 1;
    --dip: 0;
    --ink: color-mix(in srgb, #14202f calc((1 - var(--k)) * 100%), #fff);
    --soft: color-mix(in srgb, #1b2736 calc((1 - var(--k)) * 100%), #dfe5ee);
    position: relative;
    height: 100svh;
    min-height: 520px;
    overflow: hidden;
    isolation: isolate;
    background: #0b1426;
    font-family: 'Instrument Sans', system-ui, sans-serif;
}
.layer {
    position: absolute;
    inset: 0;
}
.sky-day,
.sky-night {
    position: absolute;
    inset: -4%;
    filter: blur(calc(7 * var(--u)));
}
.sky-day {
    background:
        radial-gradient(38% 16% at 22% 22%, rgba(255, 255, 255, 0.85), transparent),
        radial-gradient(34% 13% at 74% 14%, rgba(255, 255, 255, 0.75), transparent),
        radial-gradient(30% 12% at 55% 38%, rgba(255, 255, 255, 0.6), transparent),
        linear-gradient(#8fbbe6 0%, #c9def0 50%, #fbe6c8 100%);
}
.sky-night {
    opacity: var(--k);
    background:
        radial-gradient(1.5px 1.5px at 12% 10%, #fff, transparent),
        radial-gradient(1.5px 1.5px at 27% 6%, #fff, transparent),
        radial-gradient(2px 2px at 41% 14%, #fff, transparent),
        radial-gradient(1.5px 1.5px at 62% 8%, #fff, transparent),
        radial-gradient(2px 2px at 78% 12%, #fff, transparent),
        radial-gradient(1.5px 1.5px at 90% 5%, #fff, transparent),
        radial-gradient(40% 18% at 30% 30%, rgba(88, 104, 150, 0.55), transparent),
        radial-gradient(44% 16% at 72% 24%, rgba(96, 86, 140, 0.5), transparent),
        radial-gradient(50% 14% at 50% 50%, rgba(70, 96, 150, 0.45), transparent),
        linear-gradient(#060b1a 0%, #13203f 52%, #34426a 100%);
}
.home {
    will-change: transform;
    transform: translate3d(0, var(--sink, 0px), 0);
}
.set {
    position: absolute;
    inset: 0;
    visibility: hidden;
}
.set.is-on {
    visibility: visible;
}
.tilt {
    position: absolute;
    inset: 0;
    pointer-events: none;
    backdrop-filter: blur(calc(5 * var(--u)));
    -webkit-mask-image: linear-gradient(transparent 80%, #000 96%);
    mask-image: linear-gradient(transparent 80%, #000 96%);
}
.fog {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
}
.ui {
    position: absolute;
    inset: 0;
    z-index: 2;
    display: flex;
    flex-direction: column;
    align-items: center;
    overflow-y: auto;
    padding: 0 16px;
}
.bar {
    width: 100%;
    padding: calc(22 * var(--u)) calc(22 * var(--u)) 0;
    opacity: calc(1 - var(--dip) * 0.8);
}
.brand {
    display: inline-flex;
    align-items: center;
    gap: 0.45em;
    font-size: max(18px, calc(25 * var(--u)));
    font-weight: 500;
    letter-spacing: -0.025em;
    color: var(--ink);
}
.card {
    width: 100%;
    max-width: 400px;
    margin-top: clamp(12px, calc(26 * var(--u)), 40px);
    padding: 28px 28px 24px;
    border-radius: 20px;
    color: var(--ink);
    border: 1px solid color-mix(in srgb, rgba(255, 255, 255, 0.7) calc((1 - var(--k)) * 100%), rgba(255, 255, 255, 0.14));
    background: color-mix(in srgb, rgba(255, 255, 255, 0.82) calc((1 - var(--k)) * 100%), rgba(10, 18, 36, 0.74));
    -webkit-backdrop-filter: blur(18px);
    backdrop-filter: blur(18px);
    box-shadow: 0 24px 60px -24px rgba(8, 16, 36, 0.55);
}
.dock {
    margin-top: auto;
    padding: 20px 0 clamp(16px, calc(34 * var(--u)), 40px);
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.toggle {
    display: grid;
    grid-template-columns: 1fr 1fr;
    width: min(100%, max(340px, calc(480 * var(--u))));
    height: max(64px, calc(80 * var(--u)));
    padding: 2px;
    border-radius: 16px;
    overflow: hidden;
    background: rgba(120, 132, 140, 0.34);
    border: 1px solid rgba(255, 255, 255, 0.2);
    -webkit-backdrop-filter: blur(14px);
    backdrop-filter: blur(14px);
}
.toggle button {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    border-radius: 13px;
    overflow: hidden;
    cursor: pointer;
}
.toggle button::before {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: linear-gradient(160deg, #fdeccb, #f6b86a 90%);
    box-shadow: inset 0 0 18px rgba(255, 255, 255, 0.65);
    opacity: var(--on);
}
.toggle .m {
    --on: calc(1 - var(--k));
}
.toggle .n {
    --on: var(--k);
}
.toggle b,
.toggle small {
    position: relative;
    color: color-mix(in srgb, #2a1a05 calc(var(--on) * 100%), #fff);
}
.toggle b {
    font-size: max(17px, calc(22 * var(--u)));
    font-weight: 500;
}
.toggle small {
    font-size: max(12px, calc(14 * var(--u)));
    opacity: 0.75;
}
.toggle button:focus-visible {
    outline: 2px solid #fff;
    outline-offset: -4px;
}
.cap {
    margin-top: 16px;
    text-align: center;
    font-size: max(13px, calc(16 * var(--u)));
    line-height: 1.3;
    color: var(--soft);
}
@media (max-width: 820px) {
    .hero {
        --u: 1px;
    }
    .cap br {
        display: none;
    }
    .card {
        padding: 22px 20px 20px;
    }
}
</style>
