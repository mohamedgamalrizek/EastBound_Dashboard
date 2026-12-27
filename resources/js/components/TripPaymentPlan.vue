<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, watch } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';
import { dateAfter } from '@/lib/tripProgram';
import { proof, update } from '@/routes/trips';

type Batch = { label: string; amount_cents: number; due: string };
type Payment = Batch & {
    status: string;
    confirmed_at?: string;
    has_proof?: boolean;
    proof_name?: string;
};
const props = defineProps<{
    trip: {
        id: number;
        stage: string;
        price_cents: number;
        order_code: string | null;
        nationality: string | null;
        payments: Payment[] | null;
        payment_revision: string;
        payment_today: string;
    };
    permissions: string[];
}>();
const can = (permission: string) => props.permissions.includes(permission);
const planOpen = computed(() =>
    ['accepted', 'sales_order', 'booked', 'completed'].includes(
        props.trip.stage,
    ),
);
const editable = computed(
    () =>
        planOpen.value &&
        props.trip.stage !== 'completed' &&
        can('trips.payments.update'),
);
const batches = () =>
    (props.trip.payments ?? []).map(({ label, amount_cents, due }) => ({
        label,
        amount_cents,
        due,
    }));
const plan = useForm({
    action: 'plan',
    payment_revision: props.trip.payment_revision,
    payments: batches(),
    removed_payments: [] as number[],
});
const action = useForm({
    action: '',
    payment_revision: props.trip.payment_revision,
    payment: 0,
    proof: null as File | null,
});
function resetPlan() {
    plan.defaults({
        payment_revision: props.trip.payment_revision,
        payments: batches(),
        removed_payments: [],
    });
    plan.reset();
}
watch(
    [() => props.trip.id, () => props.trip.payment_revision],
    resetPlan,
);

const received = computed(() =>
    (props.trip.payments ?? []).reduce(
        (total, payment) =>
            payment.status === 'confirmed'
                ? total + payment.amount_cents
                : total,
        0,
    ),
);
const planned = computed(() =>
    plan.payments.reduce((total, payment) => total + payment.amount_cents, 0),
);
const difference = computed(() => planned.value - props.trip.price_cents);
const valid = computed(() =>
    plan.payments.every(
        (batch) => batch.label.trim() && batch.due && batch.amount_cents > 0,
    ),
);
const busy = computed(() => plan.processing || action.processing);
const paymentActionDisabled = computed(() => busy.value || plan.isDirty);
const requiresNationality = computed(
    () => !props.trip.order_code && !props.trip.nationality?.trim(),
);
const moneyFormat = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});
const money = (cents: number) => moneyFormat.format(cents / 100);
const dueDateFormat = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const paidDateFormat = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    timeZone: 'UTC',
});
function formatDate(
    value: string | undefined,
    format: Intl.DateTimeFormat,
): string {
    const date = Date.parse(value?.slice(0, 10) ?? '');
    return Number.isFinite(date) ? format.format(date) : '—';
}

const remainingPayments = computed(() =>
    (props.trip.payments ?? [])
        .map((payment, index) => ({ payment, index }))
        .filter(({ index }) => !plan.removed_payments.includes(index)),
);
const rows = computed(() =>
    plan.payments.map((batch, index) => {
        const saved = remainingPayments.value[index];
        const payment = saved?.payment;
        const status = payment?.status ?? 'due';
        const overdue =
            status === 'due' &&
            !!batch.due &&
            batch.due < props.trip.payment_today;
        const paid = payment?.confirmed_at
            ? `Paid ${formatDate(payment.confirmed_at, paidDateFormat)}`
            : 'Paid';
        const badge =
            status === 'confirmed'
                ? { label: paid, color: 'green' }
                : status === 'uploaded'
                  ? { label: 'Waiting accounting', color: 'blue' }
                  : overdue
                    ? { label: 'Overdue', color: 'red' }
                    : { label: 'Due', color: 'amber' };

        return {
            batch,
            payment,
            paymentIndex: saved?.index ?? index,
            status,
            badge,
        };
    }),
);

async function savePlan() {
    await nextTick();
    if (busy.value || !plan.isDirty || difference.value !== 0 || !valid.value)
        return;
    action.clearErrors();
    plan.post(update.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: resetPlan,
    });
}
function changeAmount(batch: Batch, event: Event) {
    const amount = (event.target as HTMLInputElement).valueAsNumber;
    batch.amount_cents = Number.isFinite(amount) ? Math.round(amount * 100) : 0;
    savePlan();
}
function addBatch() {
    plan.payments.push({
        label: `Batch ${plan.payments.length + 1}`,
        amount_cents: 0,
        due: dateAfter(props.trip.payment_today, 14),
    });
}
function removeBatch(index: number) {
    if (!editable.value || busy.value || rows.value[index]?.status !== 'due') {
        return;
    }

    const saved = remainingPayments.value[index];
    if (saved) {
        plan.removed_payments.push(saved.index);
    }
    plan.payments.splice(index, 1);
    plan.clearErrors();
    savePlan();
}
function submitPayment(
    name: 'upload' | 'confirm' | 'reject',
    index: number,
    file: File | null = null,
) {
    if (paymentActionDisabled.value) return;
    plan.clearErrors();
    action.action = name;
    action.payment_revision = props.trip.payment_revision;
    action.payment = index;
    action.proof = file;
    action.post(update.url(props.trip.id), {
        preserveScroll: true,
        onFinish: () => {
            action.proof = null;
        },
    });
}
function uploadProof(index: number, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (file) submitPayment('upload', index, file);
}
</script>

<template>
    <section class="flow-card payment-plan">
        <h2>
            4. Payment plan — payment activity
            <span class="hint">Sales uploads proofs · Accounting confirms</span>
        </h2>
        <div v-if="!planOpen || !can('seePlan')" class="flow-body">
            <div class="payment-lock">
                <FlowIcon name="lock" />
                <div>
                    {{
                        !planOpen
                            ? 'Opens when the Sales Rep records that the client accepted the approved quotation.'
                            : 'Customer payments are visible to Sales, Accounting and the GM. Reservation only needs to know the file became a Sales Order.'
                    }}
                </div>
            </div>
        </div>
        <template v-else>
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Batch</th>
                            <th class="payment-amount">Amount</th>
                            <th>Due date</th>
                            <th>Proof</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(
                                { batch, payment, paymentIndex, status, badge },
                                index
                            ) in rows"
                            :key="payment ? paymentIndex : `draft-${index}`"
                        >
                            <td>
                                <input
                                    v-if="editable && status === 'due'"
                                    v-model="batch.label"
                                    aria-label="Batch name"
                                    class="payment-label"
                                    maxlength="100"
                                    :disabled="busy"
                                    @change="savePlan"
                                />
                                <b v-else>{{ batch.label }}</b>
                            </td>
                            <td class="payment-amount">
                                <input
                                    v-if="editable && status === 'due'"
                                    :value="batch.amount_cents / 100"
                                    aria-label="Amount (USD)"
                                    class="payment-value"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    :disabled="busy"
                                    @change="changeAmount(batch, $event)"
                                />
                                <b v-else>{{ money(batch.amount_cents) }}</b>
                            </td>
                            <td>
                                <input
                                    v-if="editable && status === 'due'"
                                    v-model="batch.due"
                                    aria-label="Due date"
                                    class="payment-date"
                                    type="date"
                                    :disabled="busy"
                                    @change="savePlan"
                                />
                                <template v-else>{{
                                    formatDate(batch.due, dueDateFormat)
                                }}</template>
                            </td>
                            <td class="payment-small">
                                <template v-if="payment?.has_proof">
                                    <a
                                        v-if="
                                            can('trips.payments.download_proof')
                                        "
                                        :href="
                                            proof.url({
                                                trip: trip.id,
                                                payment: paymentIndex,
                                            })
                                        "
                                        class="payment-proof"
                                        >📎
                                        {{
                                            payment.proof_name ||
                                            'Payment proof'
                                        }}</a
                                    >
                                    <span v-else
                                        >📎
                                        {{
                                            payment.proof_name ||
                                            'Payment proof'
                                        }}</span
                                    >
                                </template>
                                <span v-else-if="status === 'confirmed'"
                                    >📎 received by accounting</span
                                >
                                <span v-else class="flow-muted">—</span>
                            </td>
                            <td>
                                <span
                                    class="sales-badge payment-badge"
                                    :class="'stage-' + badge.color"
                                    >{{ badge.label }}</span
                                >
                            </td>
                            <td>
                                <div class="payment-actions">
                                    <b
                                        v-if="status === 'confirmed'"
                                        class="payment-complete payment-small"
                                        >✓ Done</b
                                    >
                                    <template
                                        v-else-if="
                                            trip.stage !== 'completed' &&
                                            (can('trips.payments.confirm') ||
                                                (status === 'uploaded' &&
                                                    can(
                                                        'trips.payments.reject',
                                                    )))
                                        "
                                    >
                                        <button
                                            v-if="can('trips.payments.confirm')"
                                            class="flow-button payment-button payment-confirm"
                                            :disabled="paymentActionDisabled || requiresNationality"
                                            :title="
                                                requiresNationality
                                                    ? 'Save nationality in Trip requirements first'
                                                    : trip.order_code
                                                    ? 'Confirms the money arrived'
                                                    : 'Confirms the money arrived and moves the file to Sales Orders'
                                            "
                                            @click="
                                                submitPayment('confirm', paymentIndex)
                                            "
                                        >
                                            ✓ Done
                                        </button>
                                        <button
                                            v-if="
                                                status === 'uploaded' &&
                                                can('trips.payments.reject')
                                            "
                                            class="flow-button payment-button payment-reject"
                                            :disabled="paymentActionDisabled"
                                            @click="
                                                submitPayment('reject', paymentIndex)
                                            "
                                        >
                                            Reject
                                        </button>
                                    </template>
                                    <span
                                        v-else-if="status === 'uploaded'"
                                        class="flow-muted"
                                        >Sent to Accounting</span
                                    >
                                    <label
                                        v-if="can('trips.payments.upload')"
                                        class="flow-button payment-button payment-upload"
                                    >
                                        Upload proof
                                        <input
                                            type="file"
                                            class="payment-file"
                                            accept=".pdf,.png,.jpg,.jpeg"
                                            :aria-label="`Upload proof for ${batch.label}`"
                                            :disabled="
                                                paymentActionDisabled ||
                                                status !== 'due' ||
                                                trip.stage === 'completed'
                                            "
                                            @change="uploadProof(paymentIndex, $event)"
                                        />
                                    </label>
                                    <button
                                        v-if="editable && status === 'due'"
                                        type="button"
                                        class="flow-button payment-button"
                                        :aria-label="`Remove batch: ${batch.label}`"
                                        :disabled="busy"
                                        @click="removeBatch(index)"
                                    >
                                        <FlowIcon name="trash" :size="14" /> Remove
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="payment-total">
                <div class="payment-small">
                    Planned {{ money(planned) }} · Received
                    <b>{{ money(received) }}</b> · Outstanding
                    <b>{{ money(Math.max(0, trip.price_cents - received)) }}</b>
                    <div v-if="difference" class="payment-warning">
                        Plan differs from the selling price by
                        {{ money(difference) }}.
                        <template v-if="plan.removed_payments.length">
                            Adjust the remaining batches to save the plan.
                        </template>
                    </div>
                    <div
                        v-else-if="plan.isDirty && !valid"
                        class="payment-warning"
                    >
                        Complete the batch details before uploading proof.
                    </div>
                    <div
                        v-for="(error, key) in plan.errors"
                        :key="key"
                        class="payment-warning"
                        role="alert"
                    >
                        {{ error }}
                    </div>
                    <div
                        v-for="(error, key) in action.errors"
                        :key="key"
                        class="payment-warning"
                        role="alert"
                    >
                        {{ error }}
                    </div>
                </div>
                <div class="payment-actions">
                    <button
                        v-if="editable"
                        class="flow-button payment-button"
                        :disabled="busy || plan.payments.length >= 30"
                        @click="addBatch"
                    >
                        <FlowIcon name="plus" :size="14" /> Add batch
                    </button>
                    <span class="flow-muted"
                        >Accounting clicks <b>✓ Done</b
                        >{{
                            ' on the Down payment → the file moves to Sales Orders.'
                        }}</span
                    >
                </div>
            </div>
        </template>
    </section>
</template>

<style scoped>
.payment-plan {
    overflow: visible;
}
.payment-plan h2 {
    flex-wrap: wrap;
    font-weight: 700;
}
.payment-plan .flow-table th {
    white-space: nowrap;
}
.payment-plan .flow-table td {
    border-color: #f1f2f5;
    vertical-align: middle;
}
.payment-plan .flow-table .payment-amount {
    text-align: right;
    white-space: nowrap;
}
.payment-plan .payment-label,
.payment-plan .payment-date {
    width: 150px;
}
.payment-plan .payment-value {
    width: 110px;
    text-align: right;
}
.payment-small {
    font-size: 12px;
}
.payment-badge {
    border-radius: 999px;
    text-transform: uppercase;
    white-space: nowrap;
}
.payment-badge.stage-red {
    background: #fee2e2;
    color: #991b1b;
}
.payment-complete {
    color: #166534;
}
.payment-proof:hover {
    text-decoration: underline;
}
.payment-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}
.payment-plan .payment-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.payment-plan .payment-confirm {
    border-color: transparent;
    background: #16a34a;
    color: #fff;
}
.payment-plan .payment-reject {
    border-color: #d1d5db;
    color: #374151;
}
.payment-upload {
    position: relative;
}
.payment-plan .payment-upload:focus-within {
    outline: 2px solid #2563eb;
    outline-offset: 2px;
}
.payment-plan .payment-upload:has(input:disabled) {
    opacity: 0.45;
    cursor: not-allowed;
}
.payment-plan .payment-file {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    opacity: 0;
}
.payment-total {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 20px;
    border-top: 1px solid #eef0f3;
    border-radius: 0 0 12px 12px;
    background: #fafbfc;
}
.payment-warning {
    color: #b91c1c;
    font-size: 11px;
    font-weight: 600;
}
.payment-lock {
    display: flex;
    gap: 12px;
    padding: 14px 16px;
    border: 1px dashed #cbd0d8;
    border-radius: 10px;
    background: #fafafa;
    color: #4b5563;
    font-size: 13px;
}
.payment-lock svg {
    flex: none;
    margin-top: 2px;
    color: #9f1820;
}
</style>
