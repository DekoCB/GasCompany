<script setup lang="ts">
import { formatMoney, formatQuantity } from '@/lib/format';
import { BarElement, CategoryScale, Chart as ChartJS, Filler, Legend, LinearScale, LineElement, PointElement, Tooltip } from 'chart.js';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Bar, Line } from 'vue-chartjs';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, BarElement, Filler, Tooltip, Legend);

export interface TrendSeries {
    label: string;
    data: (number | null)[];
    type?: 'line' | 'bar';
    color?: string;
    fill?: boolean;
    dashed?: boolean;
}

const props = withDefaults(
    defineProps<{ labels: string[]; series: TrendSeries[]; unit?: 'money' | 'kg' | 'num' | 'pct' | 'price'; stacked?: boolean; height?: number; bar?: boolean }>(),
    { unit: 'num', stacked: false, height: 260, bar: false },
);

const PALETTE = ['#38bdf8', '#f97316', '#22c55e', '#a78bfa', '#f43f5e', '#eab308', '#14b8a6', '#94a3b8'];

// Se redibuja al cambiar claro/oscuro para que los textos y la cuadrícula tengan contraste.
const dark = ref(document.documentElement.classList.contains('dark'));
let observer: MutationObserver | null = null;
onMounted(() => {
    observer = new MutationObserver(() => (dark.value = document.documentElement.classList.contains('dark')));
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});
onBeforeUnmount(() => observer?.disconnect());

const fmt = (v: number) => {
    if (props.unit === 'money') return formatMoney(v);
    if (props.unit === 'price') return formatMoney(v).replace(/(\.\d{2})$/, '$1');
    if (props.unit === 'kg') return `${formatQuantity(v)} kg`;
    if (props.unit === 'pct') return `${v}%`;
    return formatQuantity(v);
};

const shortLabel = (iso: string) => {
    const [y, m, d] = iso.split('-');
    return `${d}/${m}${props.labels.length > 120 ? `/${y.slice(2)}` : ''}`;
};

const isBarOnly = computed(() => props.bar || props.series.every((s) => s.type === 'bar'));

const chartData = computed(() => ({
    labels: props.labels.map(shortLabel),
    datasets: props.series.map((s, i) => {
        const color = s.color ?? PALETTE[i % PALETTE.length];
        const asBar = isBarOnly.value || s.type === 'bar';
        return {
            label: s.label,
            data: s.data,
            borderColor: color,
            backgroundColor: asBar ? color + 'cc' : color + '26',
            borderWidth: 2,
            borderDash: s.dashed ? [6, 4] : [],
            pointRadius: props.labels.length > 45 ? 0 : 2.5,
            pointHoverRadius: 4,
            tension: 0.3,
            spanGaps: true,
            fill: s.fill ?? false,
            borderRadius: asBar ? 3 : 0,
            stack: props.stacked ? 'a' : undefined,
        };
    }),
}));

const options = computed(() => {
    const text = dark.value ? '#a8b3c7' : '#586174';
    const grid = dark.value ? 'rgba(148,163,184,0.14)' : 'rgba(100,116,139,0.18)';
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index' as const, intersect: false },
        plugins: {
            legend: { display: props.series.length > 1, labels: { color: text, boxWidth: 12, usePointStyle: true } },
            tooltip: { callbacks: { label: (c: { dataset: { label?: string }; parsed: { y: number | null } }) => `${c.dataset.label}: ${fmt(Number(c.parsed.y ?? 0))}` } },
        },
        scales: {
            x: { stacked: props.stacked, grid: { display: false }, ticks: { color: text, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
            y: { stacked: props.stacked, grid: { color: grid }, ticks: { color: text, callback: (v: string | number) => fmt(Number(v)) }, beginAtZero: true },
        },
    };
});
</script>

<template>
    <div :style="{ height: `${height}px` }" role="img" :aria-label="series.map((s) => s.label).join(', ')">
        <Bar v-if="isBarOnly" :key="String(dark)" :data="chartData" :options="options as never" />
        <Line v-else :key="String(dark)" :data="chartData" :options="options as never" />
    </div>
</template>
