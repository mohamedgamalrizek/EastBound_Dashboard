<script setup lang="ts">
import { useId } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';

defineProps<{
    title: string;
    steps: {
        key: string;
        label: string;
        owner: string;
        icon: string;
        count?: number;
    }[];
    selected?: string | null;
}>();

const emit = defineEmits<{ select: [key: string] }>();
const titleId = useId();
</script>

<template>
    <section
        :aria-labelledby="titleId"
        class="workflow-steps mb-4 rounded-xl border border-border bg-card text-card-foreground"
    >
        <header class="border-b border-border px-5 py-4">
            <h2 :id="titleId" class="text-sm font-semibold">{{ title }}</h2>
        </header>
        <ol class="workflow-track">
            <li v-for="step in steps" :key="step.key" class="workflow-item">
                <button
                    type="button"
                    class="workflow-node"
                    :aria-pressed="selected === step.key"
                    @click="emit('select', step.key)"
                >
                    <span class="workflow-icon"
                        ><FlowIcon :name="step.icon" :size="17"
                    /></span>
                    <span class="workflow-label">{{ step.label }}</span>
                    <span class="workflow-owner">{{ step.owner }}</span>
                    <span
                        v-if="step.count !== undefined"
                        class="workflow-count"
                    >
                        {{ step.count }}
                        <small>{{ step.count === 1 ? 'file' : 'files' }}</small>
                    </span>
                </button>
                <span class="workflow-connector" aria-hidden="true"></span>
            </li>
        </ol>
        <div v-if="$slots.default" class="border-t border-border px-5 py-3">
            <slot />
        </div>
    </section>
</template>

<style scoped>
.workflow-steps {
    min-width: 0;
    --workflow-line: #b9a5a8;
    --workflow-accent: #a1202c;
    --workflow-tint: #fbecef;
    --workflow-active: #fff5f6;
}
:global(.dark) .workflow-steps {
    --workflow-line: #8e6872;
    --workflow-accent: #ffadb9;
    --workflow-tint: #4e2731;
    --workflow-active: #3a2029;
}
.workflow-track {
    display: flex;
    margin: 0;
    padding: 1rem 1.25rem;
    overflow-x: auto;
    list-style: none;
    scrollbar-width: thin;
}
.workflow-item {
    display: flex;
    flex: 1 0 9.25rem;
}
.workflow-item:last-child {
    flex-basis: 8rem;
}
.workflow-node {
    display: grid;
    flex: 1;
    grid-template-rows: auto minmax(2.3em, auto) 1fr auto;
    align-items: start;
    gap: 0.35rem;
    min-width: 0;
    padding: 0.75rem;
    border: 1px solid var(--border);
    border-radius: 0.7rem;
    background: color-mix(in srgb, var(--muted) 34%, var(--card));
    text-align: start;
    cursor: pointer;
}
.workflow-node:hover,
.workflow-node[aria-pressed='true'] {
    border-color: var(--workflow-accent);
    background: var(--workflow-active);
}
.workflow-node[aria-pressed='true'] {
    box-shadow: inset 0 2px var(--workflow-accent);
}
.workflow-icon {
    display: grid;
    width: 2rem;
    height: 2rem;
    margin-bottom: 0.25rem;
    place-items: center;
    border-radius: 0.55rem;
    background: var(--workflow-tint);
    color: var(--workflow-accent);
}
.workflow-label {
    font-size: 0.8125rem;
    font-weight: 700;
    line-height: 1.2;
}
.workflow-owner,
.workflow-count small {
    color: var(--muted-foreground);
    font-size: 0.6875rem;
    font-weight: 500;
}
.workflow-count {
    color: var(--workflow-accent);
    font-size: 1.25rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.workflow-connector {
    position: relative;
    flex: 0 0 1.25rem;
    align-self: center;
    border-top: 2px solid var(--workflow-line);
}
.workflow-connector::after {
    position: absolute;
    inset-inline-end: 0.25rem;
    top: -0.25rem;
    width: 0.375rem;
    height: 0.375rem;
    border: solid var(--workflow-line);
    border-width: 2px 2px 0 0;
    transform: rotate(45deg);
    content: '';
}
.workflow-track:dir(rtl) .workflow-connector::after {
    transform: rotate(-135deg);
}
.workflow-item:last-child .workflow-connector {
    display: none;
}
</style>
