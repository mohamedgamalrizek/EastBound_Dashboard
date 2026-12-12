<script setup lang="ts">
import { computed, ref } from 'vue';
const value = defineModel<string>({ required: true });
const custom = ref('');
const options = ref([
    'Egypt',
    'Jordan',
    'Morocco',
    'Turkey',
    'Dubai',
    'Saudi Arabia',
    'Oman',
]);
const selected = computed(() => value.value.split(' + ').filter(Boolean));
const all = computed(() => [...new Set([...options.value, ...selected.value])]);
function toggle(name: string) {
    value.value = selected.value.includes(name)
        ? selected.value.filter((x) => x !== name).join(' + ')
        : [...selected.value, name].join(' + ');
}
function add() {
    const name = custom.value.trim();
    if (!name) return;
    options.value.push(name);
    if (!selected.value.includes(name)) toggle(name);
    custom.value = '';
}
</script>
<template>
    <div class="destinations">
        <label>Destinations — choose one or more</label>
        <div>
            <button
                v-for="d in all"
                :key="d"
                type="button"
                class="flow-button"
                :class="{ primary: selected.includes(d) }"
                @click="toggle(d)"
            >
                {{ selected.includes(d) ? '✓ ' : '' }}{{ d }}</button
            ><input
                v-model="custom"
                placeholder="New destination, e.g. Oman"
                maxlength="100"
                @keydown.enter.prevent="add"
            /><button type="button" class="flow-button" @click="add">
                + Add destination
            </button>
        </div>
        <small>Shown to partners as: <b>{{ value || '—' }}</b></small>
    </div>
</template>
<style scoped>
.destinations > div {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin: 8px 0;
}
.destinations input {
    width: 210px;
}
small {
    color: #6b7280;
}
</style>
