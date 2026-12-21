<script setup lang="ts">
import { useId } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';

defineProps<{
    title: string;
    gateway: string;
    kind: 'decision' | 'parallel';
    paths: {
        condition: string;
        label: string;
        detail: string;
        tone: 'positive' | 'warning' | 'neutral';
    }[];
}>();

const titleId = useId();
</script>

<template>
    <section
        :aria-labelledby="titleId"
        class="workflow-branches mb-4 rounded-xl border border-border bg-card text-card-foreground"
    >
        <header class="border-b border-border px-5 py-4">
            <h2 :id="titleId" class="text-sm font-semibold">{{ title }}</h2>
        </header>
        <div class="branch-body">
            <div class="branch-gateway" :class="kind">
                <span class="gateway-icon"
                    ><FlowIcon name="share" :size="16"
                /></span>
                <strong>{{ gateway }}</strong>
            </div>
            <ul class="branch-paths">
                <li
                    v-for="path in paths"
                    :key="path.condition"
                    :class="path.tone"
                >
                    <div class="branch-result">
                        <span class="branch-condition">{{
                            path.condition
                        }}</span>
                        <strong>{{ path.label }}</strong>
                        <p>{{ path.detail }}</p>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</template>

<style scoped>
.workflow-branches {
    container-type: inline-size;
    --branch-line: #b9a5a8;
    --branch-accent: #96333f;
    --branch-surface: #f8ebee;
    --branch-positive: #156547;
    --branch-warning: #9a4d12;
}
:global(.dark) .workflow-branches {
    --branch-line: #8e6872;
    --branch-accent: #ffadb9;
    --branch-surface: #4e2731;
    --branch-positive: #86dfb9;
    --branch-warning: #ffc589;
}
.branch-body {
    display: grid;
    justify-items: center;
    padding: 1.15rem 1.25rem 1.25rem;
}
.branch-gateway {
    display: inline-flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.5rem 1rem;
    border: 1px solid var(--branch-line);
    border-radius: 0.65rem;
    background: var(--branch-surface);
    font-size: 0.8125rem;
}
.gateway-icon {
    display: grid;
    width: 1.6rem;
    height: 1.6rem;
    place-items: center;
    border: 1px solid currentColor;
    border-radius: 0.35rem;
    color: var(--branch-accent);
}
.decision .gateway-icon {
    transform: rotate(45deg);
}
.decision .gateway-icon :deep(svg) {
    transform: rotate(-45deg);
}
.branch-paths {
    position: relative;
    display: grid;
    width: 100%;
    max-width: 54rem;
    margin: 0;
    padding: 0.9rem 0 0;
    list-style: none;
}
.branch-paths::before {
    position: absolute;
    inset: 0 50% auto;
    height: 0.9rem;
    border-inline-start: 2px solid var(--branch-line);
    content: '';
}
.branch-paths > li {
    position: relative;
    display: flex;
    justify-content: center;
    padding: 0 0.35rem 0.55rem;
    --path-color: var(--branch-accent);
}
.branch-paths > .positive {
    --path-color: var(--branch-positive);
}
.branch-paths > .warning {
    --path-color: var(--branch-warning);
}
.branch-result {
    display: grid;
    align-content: start;
    gap: 0.25rem;
    width: 100%;
    padding: 0.75rem 0.9rem;
    border: 1px solid var(--border);
    border-inline-start: 3px solid var(--path-color);
    border-radius: 0.6rem;
    background: color-mix(in srgb, var(--muted) 34%, var(--card));
}
.branch-condition {
    color: var(--path-color);
    font-size: 0.6875rem;
    font-weight: 700;
}
.branch-result strong {
    font-size: 0.8125rem;
}
.branch-result p {
    color: var(--muted-foreground);
    font-size: 0.75rem;
    line-height: 1.45;
}
@container (width < 34rem) {
    .branch-paths::before {
        inset-inline: 0.3rem 50%;
        border-block-end: 2px solid var(--branch-line);
        border-inline-start: 0;
        border-inline-end: 2px solid var(--branch-line);
        border-end-end-radius: 0.35rem;
    }
    .branch-paths > li {
        justify-content: start;
        padding-inline: 1.3rem 0;
    }
    .branch-paths > li::before {
        position: absolute;
        inset-block: 0;
        inset-inline-start: 0.3rem;
        border-inline-start: 2px solid var(--branch-line);
        content: '';
    }
    .branch-paths > li::after {
        position: absolute;
        inset-block-start: 1rem;
        inset-inline-start: 0.3rem;
        width: 1rem;
        border-top: 2px solid var(--branch-line);
        content: '';
    }
    .branch-paths > li:last-child::before {
        height: 1rem;
    }
}
@container (min-width: 34rem) {
    .branch-paths {
        grid-auto-columns: minmax(0, 1fr);
        grid-auto-flow: column;
    }
    .branch-paths > li {
        padding-top: 0.9rem;
        padding-bottom: 0;
    }
    .branch-paths > li::before {
        position: absolute;
        inset: 0 0 auto;
        border-top: 2px solid var(--branch-line);
        content: '';
    }
    .branch-paths > li:first-child::before {
        inset-inline-start: 50%;
    }
    .branch-paths > li:last-child::before {
        inset-inline-end: 50%;
    }
    .branch-paths > li::after {
        position: absolute;
        inset: 0 50% auto;
        height: 0.9rem;
        border-inline-start: 2px solid var(--branch-line);
        content: '';
    }
}
</style>
