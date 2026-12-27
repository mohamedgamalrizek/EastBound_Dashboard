<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ outcome?: string | null }>();
const tone = computed(() => {
    const outcome = props.outcome ?? '';
    if (/Ready/.test(outcome)) return 'green';
    if (/No reply|Comparing/.test(outcome)) return 'red';
    if (/changes|thinking|decide/.test(outcome)) return 'amber';
    return 'blue';
});
</script>

<template>
    <span v-if="outcome" class="sales-badge outcome" :class="'stage-' + tone">
        {{ outcome }}
    </span>
</template>

<style scoped>
.outcome {
    border-radius: 999px;
    letter-spacing: 0;
    text-transform: none;
}
</style>
