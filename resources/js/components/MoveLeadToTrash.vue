<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { destroy } from '@/routes/trips';

defineProps<{ leadId: number }>();
const confirming = ref(false);
const form = useForm<Record<string, never>>({});
</script>

<template>
    <div class="lead-delete-actions">
        <button
            v-if="!confirming"
            type="button"
            class="flow-button"
            @click="confirming = true"
        >
            Delete lead
        </button>
        <template v-else>
            <span>Move to Deleted Leads?</span>
            <button
                type="button"
                class="flow-button primary"
                :disabled="form.processing"
                @click="
                    form.delete(destroy.url(leadId), { preserveScroll: true })
                "
            >
                Move to trash
            </button>
            <button
                type="button"
                class="flow-button"
                :disabled="form.processing"
                @click="
                    confirming = false;
                    form.clearErrors();
                "
            >
                Cancel
            </button>
            <p v-if="form.errors.lead" class="flow-error" role="alert">
                {{ form.errors.lead }}
            </p>
        </template>
    </div>
</template>

<style scoped>
.lead-delete-actions {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
}
.lead-delete-actions p {
    width: 100%;
}
</style>
