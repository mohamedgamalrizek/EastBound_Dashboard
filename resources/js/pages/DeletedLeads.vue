<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import FlowStage from '@/components/FlowStage.vue';
import { purge, restore } from '@/routes/trips/trash';

defineProps<{
    leads: {
        data: {
            id: number;
            name: string;
            website: string | null;
            stage: string;
            owner_name: string | null;
            deleted_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
}>();

const page = usePage();
const can = (permission: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        permission,
    );
const confirming = ref<number | null>(null);
const form = useForm<Record<string, never>>({});
const date = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function perform(action: 'restore' | 'purge', id: number) {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            confirming.value = null;
        },
    };
    if (action === 'restore') form.post(restore.url(id), options);
    else form.delete(purge.url(id), options);
}
</script>

<template>
    <div>
        <Head title="Deleted Leads" />
        <p class="flow-muted">Dashboard / CRM &amp; Leads / Deleted Leads</p>
        <h1>Deleted Leads</h1>
        <p class="flow-info">
            Restore a lead to its original stage, or confirm permanent deletion
            here.
        </p>
        <p v-if="form.errors.lead" class="flow-error" role="alert">
            {{ form.errors.lead }}
        </p>

        <section class="flow-card">
            <FlowDataTable
                :headers="[
                    'Lead',
                    'Website',
                    'Owner',
                    'Stage',
                    'Deleted at',
                    'Actions',
                ]"
                :empty="!leads.data.length"
                message="No deleted leads."
            >
                <tr v-for="lead in leads.data" :key="lead.id">
                    <td>
                        <b>{{ lead.name }}</b>
                        <div class="flow-muted">L-{{ lead.id }}</div>
                    </td>
                    <td>{{ lead.website || '—' }}</td>
                    <td>{{ lead.owner_name || 'Unassigned' }}</td>
                    <td><FlowStage :stage="lead.stage" /></td>
                    <td>{{ date.format(new Date(lead.deleted_at)) }}</td>
                    <td>
                        <div class="trash-actions">
                            <template v-if="confirming === lead.id">
                                <span
                                    >Permanently delete {{ lead.name }}? This
                                    cannot be undone.</span
                                >
                                <button
                                    type="button"
                                    class="flow-button primary"
                                    :disabled="form.processing"
                                    @click="perform('purge', lead.id)"
                                >
                                    Yes, delete permanently
                                </button>
                                <button
                                    type="button"
                                    class="flow-button"
                                    :disabled="form.processing"
                                    @click="
                                        confirming = null;
                                        form.clearErrors();
                                    "
                                >
                                    Cancel
                                </button>
                            </template>
                            <template v-else>
                                <button
                                    v-if="can('trips.trash.restore')"
                                    type="button"
                                    class="flow-button"
                                    :disabled="form.processing"
                                    @click="perform('restore', lead.id)"
                                >
                                    Restore
                                </button>
                                <button
                                    v-if="can('trips.trash.delete_permanently')"
                                    type="button"
                                    class="flow-button"
                                    :disabled="form.processing"
                                    @click="
                                        confirming = lead.id;
                                        form.clearErrors();
                                    "
                                >
                                    Delete permanently
                                </button>
                            </template>
                        </div>
                    </td>
                </tr>
            </FlowDataTable>
            <div v-if="leads.links.length > 3" class="flow-body trash-actions">
                <template v-for="(link, index) in leads.links" :key="index">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="flow-button"
                        :class="{ primary: link.active }"
                    >
                        {{
                            link.label
                                .replaceAll('&laquo;', '‹')
                                .replaceAll('&raquo;', '›')
                        }}
                    </Link>
                </template>
            </div>
        </section>
    </div>
</template>

<style scoped>
.trash-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
</style>
