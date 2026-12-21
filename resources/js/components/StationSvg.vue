<script setup lang="ts">
import { computed } from 'vue';

// Ilustración de la gasolinera (mañana o noche). Se dibuja en un lienzo de 1600 x 900
// y se ancla abajo para que el suelo siempre quede pegado al borde inferior.
const props = defineProps<{ night: boolean }>();

const p = computed(() =>
    props.night
        ? {
              far: '#1c2947', near: '#14203a', snow: '#3a4d7a', hill: '#0f1a30',
              ground: '#161c2b', line: '#2c3550', slab: '#cfd6e6', stripe: '#ff9a3c', stripe2: '#3d7bff',
              pillar: '#8d97ae', store: '#262f47', storeTop: '#1c2438', glass: '#ffc873', glassEdge: '#0d1424',
              pump: '#3d7bff', pumpTop: '#ff9a3c', screen: '#bfe3ff', sign: '#10192e', signText: '#ffd58a',
              cyl: '#9fb0cc', cage: '#59647f', shadow: 0.5,
          }
        : {
              far: '#9db2cc', near: '#7f98b6', snow: '#ffffff', hill: '#6f8a6a',
              ground: '#4a5160', line: '#f2efe6', slab: '#fbfaf6', stripe: '#f26a1b', stripe2: '#1c5fd6',
              pillar: '#c9ced8', store: '#efe9dc', storeTop: '#d9d2c1', glass: '#a9d2ee', glassEdge: '#4b6a86',
              pump: '#1c5fd6', pumpTop: '#f26a1b', screen: '#d8f0ff', sign: '#ffffff', signText: '#1c5fd6',
              cyl: '#e6e9ef', cage: '#8d97ab', shadow: 0.22,
          },
);
</script>

<template>
    <svg viewBox="0 0 1600 900" preserveAspectRatio="xMidYMax slice" class="size-full" aria-hidden="true">
        <defs>
            <radialGradient id="glow-win" cx="50%" cy="50%" r="50%">
                <stop offset="0" stop-color="#ffb347" stop-opacity=".55" />
                <stop offset="1" stop-color="#ffb347" stop-opacity="0" />
            </radialGradient>
            <linearGradient id="cone" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#ffe3a8" stop-opacity=".65" />
                <stop offset="1" stop-color="#ffe3a8" stop-opacity="0" />
            </linearGradient>
        </defs>

        <!-- Cordillera -->
        <path :fill="p.far" d="M0 640 L0 520 L120 430 L190 480 L300 350 L410 470 L520 400 L640 500 L760 380 L880 480 L980 410 L1100 500 L1220 360 L1330 470 L1450 400 L1600 510 L1600 640 Z" />
        <path v-if="!night" :fill="p.snow" opacity=".9" d="M300 350 L270 392 L296 384 L318 398 L336 384 L350 400 Z M760 380 L735 418 L756 410 L778 424 L798 410 L810 424 Z M1220 360 L1192 402 L1214 394 L1236 408 L1256 394 L1272 410 Z" />
        <path v-else :fill="p.snow" opacity=".55" d="M300 350 L272 390 L296 382 L318 396 L336 382 L350 398 Z M1220 360 L1194 400 L1214 392 L1236 406 L1256 392 L1270 408 Z" />
        <path :fill="p.near" d="M0 640 L0 580 L160 520 L300 580 L470 530 L640 590 L820 540 L1000 600 L1180 545 L1360 595 L1500 550 L1600 590 L1600 660 Z" />
        <path :fill="p.hill" d="M0 660 L0 630 Q400 600 800 640 T1600 625 L1600 700 L0 700 Z" />

        <!-- Suelo -->
        <rect x="0" y="690" width="1600" height="210" :fill="p.ground" />
        <rect x="0" y="690" width="1600" height="6" :fill="p.line" opacity=".35" />
        <g :fill="p.line" opacity=".8">
            <rect x="40" y="820" width="120" height="8" rx="3" />
            <rect x="260" y="820" width="120" height="8" rx="3" />
            <rect x="480" y="820" width="120" height="8" rx="3" />
            <rect x="700" y="820" width="120" height="8" rx="3" />
            <rect x="920" y="820" width="120" height="8" rx="3" />
            <rect x="1140" y="820" width="120" height="8" rx="3" />
            <rect x="1360" y="820" width="120" height="8" rx="3" />
        </g>

        <g transform="translate(70 0)">
        <!-- Marquesina -->
        <g v-if="night">
            <path d="M120 530 L560 530 L660 700 L20 700 Z" fill="url(#cone)" />
        </g>
        <g :fill="p.pillar">
            <rect x="96" y="520" width="26" height="180" />
            <rect x="330" y="520" width="26" height="180" />
            <rect x="570" y="520" width="26" height="180" />
        </g>
        <rect x="20" y="470" width="640" height="58" rx="6" :fill="p.slab" />
        <rect x="20" y="498" width="640" height="12" :fill="p.stripe" />
        <rect x="20" y="510" width="640" height="8" :fill="p.stripe2" />
        <rect x="20" y="470" width="640" height="6" rx="3" fill="#000" opacity=".08" />

        <!-- Surtidores -->
        <g v-for="x in [150, 380, 520]" :key="x">
            <rect :x="x" y="585" width="62" height="115" rx="6" :fill="p.pump" />
            <rect :x="x" y="585" width="62" height="14" rx="6" :fill="p.pumpTop" />
            <rect :x="x + 9" y="608" width="44" height="26" rx="3" :fill="p.screen" />
            <rect :x="x + 9" y="644" width="44" height="6" rx="2" fill="#fff" opacity=".55" />
            <path :d="`M${x + 62} 620 q26 10 20 52`" stroke="#1b2230" stroke-width="5" fill="none" stroke-linecap="round" />
            <rect :x="x - 6" y="696" width="74" height="6" rx="3" fill="#000" :opacity="p.shadow" />
        </g>

        </g>
        <g transform="translate(-110 0)">
        <!-- Tienda -->
        <rect x="940" y="520" width="410" height="180" :fill="p.store" />
        <rect x="920" y="490" width="450" height="40" rx="5" :fill="p.storeTop" />
        <rect x="920" y="520" width="450" height="9" :fill="p.stripe" />
        <rect x="920" y="529" width="450" height="6" :fill="p.stripe2" />
        <g :fill="p.glass" :stroke="p.glassEdge" stroke-width="5">
            <rect x="970" y="560" width="150" height="100" rx="4" />
            <rect x="1140" y="560" width="90" height="140" rx="4" />
            <rect x="1250" y="560" width="70" height="100" rx="4" />
        </g>
        <path d="M1140 560 L1230 700" :stroke="p.glassEdge" stroke-width="3" opacity=".25" />
        <rect x="1000" y="566" width="90" height="8" fill="#fff" :opacity="night ? 0.35 : 0.5" />
        <g v-if="night">
            <ellipse cx="1045" cy="610" rx="150" ry="110" fill="url(#glow-win)" />
            <ellipse cx="1185" cy="640" rx="120" ry="110" fill="url(#glow-win)" />
        </g>
        <text x="1250" y="513" text-anchor="middle" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="26" :fill="night ? '#ffd58a' : '#1c3a6e'" letter-spacing="2">ANDINA GAS</text>

        <!-- Jaula de balones de GLP -->
        <rect x="1366" y="630" width="92" height="70" fill="none" :stroke="p.cage" stroke-width="4" />
        <g :fill="p.cyl">
            <rect v-for="x in [1376, 1403, 1430]" :key="x" :x="x" y="640" width="22" height="58" rx="10" />
        </g>
        <g :fill="p.stripe">
            <rect v-for="x in [1376, 1403, 1430]" :key="x" :x="x" y="660" width="22" height="8" />
        </g>

        <!-- Cartel de precios -->
        <rect x="1524" y="450" width="14" height="250" :fill="p.pillar" />
        <rect x="1470" y="360" width="122" height="150" rx="10" :fill="p.sign" :stroke="p.stripe" stroke-width="5" />
        <text x="1531" y="402" text-anchor="middle" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="22" :fill="p.signText">GLP</text>
        <text x="1531" y="440" text-anchor="middle" font-family="Instrument Sans, sans-serif" font-weight="600" font-size="26" :fill="p.signText">4.60</text>
        <text x="1531" y="476" text-anchor="middle" font-family="Instrument Sans, sans-serif" font-weight="500" font-size="17" :fill="p.signText" opacity=".8">por kg</text>
        <ellipse v-if="night" cx="1531" cy="435" rx="120" ry="130" fill="url(#glow-win)" />
        </g>
    </svg>
</template>
