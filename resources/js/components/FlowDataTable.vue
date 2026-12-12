<script setup lang="ts">
defineProps<{ headers: string[]; empty?: boolean; message?: string }>();
</script>
<template>
    <div class="flow-scroll">
        <table class="flow-table">
            <thead>
                <tr>
                    <th v-for="(h, i) in headers" :key="i">{{ h }}</th>
                </tr>
            </thead>
            <tbody>
                <slot />
                <tr v-if="empty">
                    <td :colspan="headers.length" class="flow-empty">
                        {{ message || 'Nothing here.' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
