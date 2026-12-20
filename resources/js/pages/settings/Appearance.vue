<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';

const page = usePage();
const canUpdate = () =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        'account.appearance.update',
    );
</script>

<template>
    <section class="flow-card">
        <Head title="Appearance settings" />
        <h2>Appearance</h2>
        <div v-if="canUpdate()" class="flow-body">
            <AppearanceTabs />
        </div>
    </section>
</template>
