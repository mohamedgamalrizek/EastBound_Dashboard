<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { decision } from '@/routes/b2b';
import { defaultPaymentDeadline } from '@/lib/b2b';

const props = defineProps<{
    bookingId: number;
    checkIn: string;
    today: string;
    tailorMade: boolean;
}>();
const emit = defineEmits<{ saved: [] }>();
const page = usePage();
const permissions = computed(
    () => (page.props.flow as { permissions: string[] }).permissions,
);
const rejecting = ref(false);
const form = useForm({
    action: 'approve',
    pay_due: defaultPaymentDeadline(props.checkIn, props.today),
    total_cents: 0,
    cost_cents: 0,
    reason: 'Not available on these dates — please contact us',
});
function submit() {
    form.action = rejecting.value ? 'reject' : 'approve';
    form.post(decision.url(props.bookingId), {
        preserveScroll: true,
        onSuccess: () => emit('saved'),
    });
}
</script>

<template>
    <form class="b2b-review" @submit.prevent="submit">
        <template v-if="rejecting">
            <label>
                Reason for rejection
                <textarea
                    v-model="form.reason"
                    rows="2"
                    maxlength="2000"
                    required
                />
            </label>
            <button
                class="flow-button neutral-action"
                type="submit"
                :disabled="form.processing"
            >
                Reject
            </button>
            <button
                class="flow-button"
                type="button"
                :disabled="form.processing"
                @click="rejecting = false"
            >
                Cancel
            </button>
        </template>
        <template v-else>
            <template v-if="permissions.includes('b2b.bookings.approve')">
                <label v-if="tailorMade">
                    Price ($)
                    <input
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                        :value="form.total_cents ? form.total_cents / 100 : ''"
                        @input="
                            form.total_cents = Math.round(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) * 100,
                            )
                        "
                    />
                </label>
                <label v-if="tailorMade" class="internal-cost">
                    Our cost ($)
                    <input
                        type="number"
                        min="0"
                        step="0.01"
                        :value="form.cost_cents / 100"
                        @input="
                            form.cost_cents = Math.round(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) * 100,
                            )
                        "
                    />
                </label>
                <label>
                    Payment deadline
                    <input
                        v-model="form.pay_due"
                        type="date"
                        :min="today"
                        required
                    />
                </label>
                <button
                    type="submit"
                    class="flow-button approve-action"
                    :disabled="form.processing"
                >
                    Approve
                </button>
            </template>
            <button
                v-if="permissions.includes('b2b.bookings.reject')"
                type="button"
                class="flow-button neutral-action"
                :disabled="form.processing"
                @click="
                    rejecting = true;
                    form.clearErrors();
                "
            >
                Reject
            </button>
        </template>
        <p
            v-for="(error, key) in form.errors"
            :key="key"
            class="flow-error"
            role="alert"
        >
            {{ error }}
        </p>
    </form>
</template>

<style scoped>
.b2b-review {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 6px;
}
.b2b-review label {
    display: grid;
    gap: 2px;
    color: #6b7280;
    font-size: 11px;
}
.b2b-review :is(input, textarea) {
    min-width: 100px;
    padding: 7px 9px;
    border: 1px solid #d9dce3;
    border-radius: 8px;
    color: #1f2433;
}
.b2b-review input[type='number'] {
    max-width: 110px;
}
.b2b-review .flow-button {
    min-height: 30px;
    padding: 5px 11px;
}
.b2b-review .approve-action {
    background: #16a34a;
    color: #fff;
    border-color: #16a34a;
}
.b2b-review .neutral-action {
    border-color: #d1d5db;
    color: #374151;
}
.internal-cost input {
    background: #fff7ed;
}
.b2b-review .flow-error {
    flex-basis: 100%;
    color: #b91c1c;
}
</style>
