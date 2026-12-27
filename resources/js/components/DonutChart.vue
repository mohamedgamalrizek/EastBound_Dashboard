<script setup lang="ts">
import { computed, useId } from 'vue';

const props = defineProps<{
    title: string;
    unit: string;
    empty: string;
    slices: { label: string; value: number }[];
    selected?: string | null;
}>();

const emit = defineEmits<{ select: [label: string] }>();
const titleId = useId();
const colors = ['#a3161e', '#b56d19', '#385d87', '#208063', '#82768a'];
const countFormat = new Intl.NumberFormat('en-US');
const proportionFormat = new Intl.NumberFormat('en-US', {
    style: 'percent',
    maximumFractionDigits: 1,
});
const total = computed(() =>
    props.slices.reduce((sum, slice) => sum + slice.value, 0),
);
const legend = computed(() =>
    props.slices.map((slice, index) => ({
        ...slice,
        color: colors[index % colors.length],
        share: total.value ? slice.value / total.value : 0,
    })),
);
const ringBackground = computed(() => {
    let start = 0;
    const stops = legend.value
        .filter((slice) => slice.value > 0)
        .map((slice) => {
            const end = start + slice.share * 100;
            const stop = `${slice.color} ${start}% ${end}%`;
            start = end;
            return stop;
        });

    return stops.length
        ? `conic-gradient(${stops.join(', ')})`
        : 'var(--muted)';
});
</script>

<template>
    <section class="flow-card donut-chart" :aria-labelledby="titleId">
        <h2 :id="titleId">{{ title }}</h2>
        <div class="flow-body donut-content">
            <div class="donut-ring" :style="{ background: ringBackground }">
                <div class="donut-center">
                    <strong>{{ countFormat.format(total) }}</strong>
                    <span>{{ unit }}</span>
                </div>
            </div>
            <div>
                <p v-if="!total" class="donut-empty">{{ empty }}</p>
                <ul class="donut-legend">
                    <li v-for="slice in legend" :key="slice.label">
                        <button
                            type="button"
                            :aria-pressed="selected === slice.label"
                            @click="emit('select', slice.label)"
                        >
                            <span
                                class="donut-key"
                                :style="{ backgroundColor: slice.color }"
                                aria-hidden="true"
                            ></span>
                            <span>{{ slice.label }}</span>
                            <strong>{{
                                countFormat.format(slice.value)
                            }}</strong>
                            <span class="donut-share">{{
                                proportionFormat.format(slice.share)
                            }}</span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>

<style scoped>
.donut-chart {
    container-type: inline-size;
}
.donut-content {
    display: grid;
    gap: 1.25rem;
    align-items: center;
    justify-items: center;
}
.donut-content > div:last-child {
    width: 100%;
}
.donut-ring {
    display: grid;
    place-items: center;
    width: 9rem;
    aspect-ratio: 1;
    border-radius: 50%;
}
.donut-center {
    display: grid;
    place-content: center;
    width: 71%;
    aspect-ratio: 1;
    border-radius: 50%;
    background: white;
    text-align: center;
}
.donut-center strong {
    font-size: 1.5rem;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}
.donut-center span,
.donut-empty,
.donut-share {
    color: #6b7280;
    font-size: 0.75rem;
}
.donut-empty {
    padding: 0.4rem 0.6rem;
}
.donut-legend {
    display: grid;
    gap: 0.2rem;
    list-style: none;
}
.donut-legend button {
    display: grid;
    width: 100%;
    grid-template-columns: auto minmax(0, 1fr) auto 3.5rem;
    align-items: center;
    gap: 0.5rem;
    padding: 0.35rem 0.6rem;
    border: 1px solid transparent;
    border-radius: 0.5rem;
    text-align: start;
    font-size: 0.8125rem;
    cursor: pointer;
}
.donut-legend button:hover,
.donut-legend button[aria-pressed='true'] {
    border-color: #f0d7db;
    background: #fff5f6;
}
.donut-key {
    width: 0.6rem;
    height: 0.6rem;
    border-radius: 50%;
}
.donut-share,
.donut-legend strong {
    text-align: end;
    font-variant-numeric: tabular-nums;
}
@container (min-width: 28rem) {
    .donut-content {
        grid-template-columns: minmax(9rem, 12rem) minmax(0, 29rem);
        justify-content: center;
    }
    .donut-ring {
        width: clamp(9rem, 28cqw, 11rem);
    }
}
</style>
