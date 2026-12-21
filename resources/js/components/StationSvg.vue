<script setup lang="ts">
import { computed } from 'vue';

// Estación de servicio propia (marca "Andina Gas"), inspirada en una gasolinera moderna:
// marquesina plana con franja luminosa, isla de surtidores, tienda de cristal, cartel de
// precios alto y una camioneta. Lienzo de 1600 x 900 anclado abajo; mañana o noche.
const props = defineProps<{ night: boolean }>();
const id = computed(() => (props.night ? 'n' : 'd'));

const p = computed(() =>
    props.night
        ? {
              far: '#202f52', near: '#16223f', snow: '#3b4f80', tree: '#0c1527', hill: '#0e182d',
              ground: '#171d2c', ground2: '#101522', line: '#3a4466', curb: '#aab3c8', yellow: '#e6b73c',
              soffit: '#d9dff0', face: '#e9edf7', band: '#1c4fc2', bandText: '#ffffff', accent: '#ff9a3c',
              pillar: '#9aa4bb', pillarShade: '#6b7590', store: '#232c45', roof: '#151c30', mull: '#2f58b8',
              glass: '#ffcf80', glass2: '#ffb85a', pump: '#2a63d8', pumpTop: '#ff9a3c', screen: '#cfeaff',
              pylon: '#0f1830', panel: '#0a1224', led: '#ffc15a', carBody: '#3a4256', carGlass: '#141a2a',
              shadow: 0.55,
          }
        : {
              far: '#a3b6cf', near: '#86a0bd', snow: '#ffffff', tree: '#4f7355', hill: '#6f8f6b',
              ground: '#4d5463', ground2: '#434a58', line: '#f3f0e8', curb: '#e8e6df', yellow: '#f2c230',
              soffit: '#eef0f4', face: '#ffffff', band: '#1c5fd6', bandText: '#ffffff', accent: '#f26a1b',
              pillar: '#d4d8e0', pillarShade: '#aab1bf', store: '#eee8da', roof: '#cfc8b6', mull: '#1c5fd6',
              glass: '#a9d4ef', glass2: '#8fc2e4', pump: '#1c5fd6', pumpTop: '#f26a1b', screen: '#d9f0ff',
              pylon: '#ffffff', panel: '#16213a', led: '#ffd36b', carBody: '#c3c9d4', carGlass: '#5d7790',
              shadow: 0.22,
          },
);

const prices = [
    ['GLP', '4.60'],
    ['DIESEL', '7.85'],
    ['G-90', '6.90'],
    ['G-95', '7.60'],
];
</script>

<template>
    <svg viewBox="0 0 1600 900" preserveAspectRatio="xMidYMax slice" class="size-full" aria-hidden="true">
        <defs>
            <radialGradient :id="`glow-${id}`" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#ffb347" stop-opacity=".6" />
                <stop offset="1" stop-color="#ffb347" stop-opacity="0" />
            </radialGradient>
            <radialGradient :id="`blue-${id}`" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#4d8dff" stop-opacity=".55" />
                <stop offset="1" stop-color="#4d8dff" stop-opacity="0" />
            </radialGradient>
            <linearGradient :id="`cone-${id}`" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#fff0c8" stop-opacity=".7" />
                <stop offset="1" stop-color="#fff0c8" stop-opacity="0" />
            </linearGradient>
            <linearGradient :id="`wet-${id}`" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#ffffff" :stop-opacity="night ? 0.16 : 0.1" />
                <stop offset="1" stop-color="#ffffff" stop-opacity="0" />
            </linearGradient>
        </defs>

        <!-- Cordillera, colinas y arbolado -->
        <path :fill="p.far" d="M0 640 L0 520 L120 430 L190 480 L300 350 L410 470 L520 400 L640 500 L760 380 L880 480 L980 410 L1100 500 L1220 360 L1330 470 L1450 400 L1600 510 L1600 640 Z" />
        <path v-if="!night" :fill="p.snow" opacity=".9" d="M300 350 L270 392 L296 384 L318 398 L336 384 L350 400 Z M760 380 L735 418 L756 410 L778 424 L798 410 L810 424 Z M1220 360 L1192 402 L1214 394 L1236 408 L1256 394 L1272 410 Z" />
        <path v-else :fill="p.snow" opacity=".5" d="M300 350 L272 390 L296 382 L318 396 L336 382 L350 398 Z M1220 360 L1194 400 L1214 392 L1236 406 L1256 392 L1270 408 Z" />
        <path :fill="p.near" d="M0 640 L0 585 L160 530 L300 585 L470 540 L640 592 L820 548 L1000 600 L1180 552 L1360 598 L1500 556 L1600 592 L1600 660 Z" />
        <path :fill="p.hill" d="M0 665 L0 635 Q400 605 800 640 T1600 628 L1600 700 L0 700 Z" />
        <g :fill="p.tree">
            <ellipse cx="40" cy="585" rx="70" ry="60" />
            <ellipse cx="610" cy="595" rx="60" ry="42" />
            <ellipse cx="1560" cy="575" rx="80" ry="68" />
            <ellipse cx="1500" cy="600" rx="60" ry="42" />
        </g>

        <!-- Tienda (fondo) -->
        <rect x="240" y="566" width="1330" height="126" :fill="p.store" />
        <rect x="230" y="548" width="1350" height="22" :fill="p.roof" />
        <rect x="230" y="568" width="1350" height="5" :fill="p.accent" />
        <g>
            <rect x="262" y="590" width="1286" height="92" :fill="p.glass" />
            <rect x="262" y="590" width="1286" height="92" :fill="`url(#wet-${id})`" />
            <g :fill="p.mull">
                <rect v-for="x in [262, 478, 694, 910, 1126, 1342, 1540]" :key="x" :x="x" y="590" width="8" height="92" />
                <rect x="262" y="590" width="1286" height="6" />
            </g>
            <g :fill="p.glass2" opacity=".7">
                <rect v-for="x in [300, 520, 740, 960, 1180, 1400]" :key="x" :x="x" y="610" width="130" height="62" rx="3" />
            </g>
            <rect x="262" y="676" width="1286" height="6" fill="#000" opacity=".12" />
        </g>
        <text x="330" y="566" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="20" letter-spacing="3" :fill="night ? '#ffd58a' : '#1c3a6e'">TIENDA · 24 HORAS</text>
        <g v-if="night">
            <ellipse cx="500" cy="640" rx="260" ry="90" :fill="`url(#glow-${id})`" />
            <ellipse cx="1080" cy="640" rx="320" ry="90" :fill="`url(#glow-${id})`" />
            <ellipse cx="1420" cy="640" rx="200" ry="90" :fill="`url(#glow-${id})`" />
        </g>

        <!-- Suelo -->
        <rect x="0" y="690" width="1600" height="210" :fill="p.ground" />
        <rect x="0" y="780" width="1600" height="120" :fill="p.ground2" opacity=".5" />
        <rect x="0" y="690" width="1600" height="5" :fill="p.line" opacity=".3" />
        <g :fill="p.yellow" opacity=".85">
            <rect x="0" y="742" width="1600" height="4" />
        </g>
        <g :fill="p.line" opacity=".75">
            <rect v-for="x in [60, 330, 600, 870, 1140, 1410]" :key="x" :x="x" y="838" width="150" height="8" rx="3" />
        </g>
        <!-- Paso de cebra -->
        <g :fill="p.line" opacity=".9">
            <path v-for="i in 6" :key="i" :d="`M${40 + i * 62} 860 l46 -32 l30 0 l-46 32 Z`" />
        </g>
        <rect x="0" y="690" width="1600" height="210" :fill="`url(#wet-${id})`" />

        <!-- Isla de surtidores -->
        <g>
            <rect x="420" y="684" width="1100" height="16" rx="3" :fill="p.curb" />
            <rect x="420" y="684" width="1100" height="4" :fill="p.yellow" />
        </g>
        <g v-if="night">
            <path d="M400 512 L1520 512 L1640 700 L280 700 Z" :fill="`url(#cone-${id})`" />
        </g>

        <!-- Marquesina -->
        <g :fill="p.pillar">
            <rect x="560" y="520" width="30" height="170" />
            <rect x="1000" y="520" width="30" height="170" />
            <rect x="1380" y="520" width="30" height="170" />
        </g>
        <g :fill="p.pillarShade">
            <rect x="580" y="520" width="10" height="170" />
            <rect x="1020" y="520" width="10" height="170" />
            <rect x="1400" y="520" width="10" height="170" />
        </g>
        <g :fill="p.accent">
            <rect x="556" y="640" width="38" height="10" />
            <rect x="996" y="640" width="38" height="10" />
            <rect x="1376" y="640" width="38" height="10" />
        </g>
        <path d="M380 508 L1500 508 L1530 526 L350 526 Z" :fill="p.soffit" />
        <rect x="380" y="436" width="1120" height="76" rx="6" :fill="p.face" />
        <rect x="380" y="448" width="1120" height="42" :fill="p.band" />
        <rect x="380" y="490" width="1120" height="6" :fill="p.accent" />
        <text x="1260" y="480" text-anchor="middle" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="34" letter-spacing="5" :fill="p.bandText">ANDINA GAS</text>
        <g v-if="night">
            <rect x="380" y="448" width="1120" height="42" fill="#4d8dff" opacity=".25" />
            <ellipse cx="940" cy="470" rx="620" ry="70" :fill="`url(#blue-${id})`" />
        </g>
        <rect x="380" y="436" width="1120" height="5" rx="2" fill="#000" opacity=".06" />

        <!-- Surtidores -->
        <g v-for="x in [440, 660, 1100, 1220, 1460]" :key="x">
            <rect :x="x" y="582" width="58" height="108" rx="6" :fill="p.pump" />
            <rect :x="x" y="582" width="58" height="13" rx="6" :fill="p.pumpTop" />
            <rect :x="x + 8" y="604" width="42" height="24" rx="3" :fill="p.screen" />
            <rect :x="x + 8" y="638" width="42" height="6" rx="2" fill="#fff" opacity=".55" />
            <path :d="`M${x + 58} 616 q24 8 18 48`" stroke="#1b2230" stroke-width="5" fill="none" stroke-linecap="round" />
            <rect :x="x - 6" y="686" width="70" height="6" rx="3" fill="#000" :opacity="p.shadow" />
        </g>

        <!-- Camioneta -->
        <g transform="translate(1250 628)">
            <ellipse cx="90" cy="68" rx="104" ry="8" fill="#000" :opacity="p.shadow" />
            <path d="M0 52 Q0 30 14 28 L40 24 L62 4 Q66 0 74 0 L132 0 Q142 0 148 10 L164 30 Q180 34 180 52 L180 62 L0 62 Z" :fill="p.carBody" />
            <path d="M52 26 L68 8 L96 8 L96 26 Z M104 8 L132 8 L148 26 L104 26 Z" :fill="p.carGlass" />
            <g fill="#10141f"><circle cx="42" cy="62" r="15" /><circle cx="140" cy="62" r="15" /></g>
            <g :fill="p.curb"><circle cx="42" cy="62" r="7" /><circle cx="140" cy="62" r="7" /></g>
            <rect x="170" y="38" width="10" height="8" rx="3" :fill="night ? '#fff6cf' : '#fff'" />
            <rect x="0" y="38" width="8" height="8" rx="3" fill="#ff4a4a" :opacity="night ? 1 : 0.8" />
            <ellipse v-if="night" cx="188" cy="44" rx="60" ry="24" :fill="`url(#glow-${id})`" />
        </g>

        <!-- Cartel de precios -->
        <g>
            <rect x="196" y="300" width="22" height="392" :fill="p.pillar" />
            <rect x="136" y="170" width="146" height="330" rx="10" :fill="p.pylon" :stroke="p.band" stroke-width="5" />
            <rect x="136" y="170" width="146" height="64" rx="10" :fill="p.band" />
            <circle cx="209" cy="202" r="22" :fill="p.accent" />
            <path d="M209 186 q12 14 0 32 q-14 -8 -6 -20 q3 4 6 -2 q0 -6 0 -10 Z" fill="#fff" />
            <g v-for="(r, i) in prices" :key="r[0]">
                <rect x="148" :y="246 + i * 62" width="122" height="52" rx="6" :fill="p.panel" />
                <text x="160" :y="268 + i * 62" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="12" fill="#fff" opacity=".9" letter-spacing=".5">{{ r[0] }}</text>
                <text x="258" :y="290 + i * 62" text-anchor="end" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="26" :fill="p.led">{{ r[1] }}</text>
            </g>
            <ellipse v-if="night" cx="209" cy="330" rx="140" ry="210" :fill="`url(#glow-${id})`" opacity=".7" />
        </g>
    </svg>
</template>
