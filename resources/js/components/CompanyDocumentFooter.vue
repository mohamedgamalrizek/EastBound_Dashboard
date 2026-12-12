<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
const page = usePage();
</script>
<template>
    <footer
        v-if="page.props.system.document_footer"
        class="company-document-footer"
    >
        {{ page.props.system.document_footer }}
    </footer>
</template>
<style scoped>
.company-document-footer {
    margin-top: 24px;
    border-top: 1px solid #e5e7eb;
    padding-top: 12px;
    font-size: 11px;
    color: #64748b;
    white-space: pre-line;
    break-inside: avoid;
}
</style>
