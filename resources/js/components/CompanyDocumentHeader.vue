<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
const page = usePage();
</script>
<template>
    <div class="company-document-header">
        <img
            v-if="page.props.system.logo_url"
            :src="page.props.system.logo_url"
            :alt="page.props.system.company_name"
        />
        <h2>{{ page.props.system.company_name }}</h2>
        <p>
            {{
                [
                    page.props.system.company_email,
                    page.props.system.company_phone,
                ]
                    .filter(Boolean)
                    .join(' · ')
            }}
        </p>
        <p>{{ page.props.system.company_address }}</p>
        <p>{{ page.props.system.company_website }}</p>
        <small v-if="page.props.system.tax_number"
            >Tax / registration: {{ page.props.system.tax_number }}</small
        >
    </div>
</template>
<style scoped>
.company-document-header img {
    max-width: 180px;
    max-height: 65px;
    object-fit: contain;
    margin-bottom: 10px;
}
.company-document-header h2 {
    font-size: 22px;
    font-weight: 700;
    border: 0;
    padding: 0;
}
.company-document-header p,
.company-document-header small {
    font-size: 12px;
    color: #64748b;
    white-space: pre-line;
}
</style>
