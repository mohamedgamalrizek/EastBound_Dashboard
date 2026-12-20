<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';
import { day, type Installment } from '@/lib/accounting';
import { nightsBetween } from '@/lib/tripProgram';
import { expense, receipt } from '@/routes/accounting';
import { update } from '@/routes/trips';

type VendorBill = {
    kind: string;
    name: string;
    date: string;
    end: string;
    status?: string;
    vendor?: string;
    bill_code?: string;
    cost_cents?: number;
    confirmation?: string;
    due?: string;
    installments?: Installment[];
};
export type TripExpense = {
    id: number;
    date: string;
    description: string;
    vendor: string | null;
    amount_cents: number;
    receipt_name: string | null;
};
const props = defineProps<{
    trip: {
        id: number;
        stage: string;
        order_code: string | null;
        invoice_code: string | null;
        price_cents: number;
        departure: string | null;
        trip_ended: boolean;
        client_paid_in_full: boolean;
        all_paid: boolean;
        payment_today: string;
        program: VendorBill[] | null;
        payments:
            | {
                  label: string;
                  amount_cents: number;
                  due: string;
                  status: string;
              }[]
            | null;
    };
    permissions: string[];
    expenses: TripExpense[];
    vendors: string[];
}>();

const can = (ability: string) => props.permissions.includes(ability);
const seeAccounting = computed(() => can('seeAcc'));
const canViewBills = computed(
    () =>
        seeAccounting.value ||
        (can('seeCost') &&
            (can('accounting.bills.update') || can('accounting.bills.pay'))),
);
const canClose = computed(
    () => props.trip.stage === 'booked' && can('trips.orders.close'),
);
const editable = computed(() =>
    ['sales_order', 'booked'].includes(props.trip.stage),
);

const currency = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});
const money = (cents: number) => currency.format(cents / 100);
const shortDate = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    timeZone: 'UTC',
});
const fullDate = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
function date(value?: string | null, format = fullDate) {
    const timestamp = Date.parse(day(value));
    return Number.isFinite(timestamp) ? format.format(timestamp) : '—';
}
const byDue = (a: { due: string }, b: { due: string }) =>
    (a.due ?? '').localeCompare(b.due ?? '');
const bills = computed(() =>
    (props.trip.program ?? [])
        .map((line, index) => ({ line, index }))
        .filter(({ line }) => line.status === 'booked')
        .map(({ line, index }) => {
            const installments = line.installments ?? [];
            const unpaid = installments
                .map((payment, installment) => ({ ...payment, installment }))
                .filter((payment) => !payment.paid)
                .sort(byDue);
            const amount = Number(line.cost_cents ?? 0);
            const paid = installments.reduce(
                (total, payment) =>
                    payment.paid ? total + Number(payment.amount_cents) : total,
                0,
            );
            const settled = installments.length > 0 && unpaid.length === 0;
            const paidOn = installments
                .map((payment) => payment.paid_at ?? '')
                .sort()
                .at(-1);
            const due = line.due || unpaid[0]?.due || installments[0]?.due;
            const daysLeft = nightsBetween(
                props.trip.payment_today,
                due ?? null,
            );
            const badge = settled
                ? {
                      label: paidOn
                          ? `Paid ${date(paidOn, shortDate)}`
                          : 'Paid',
                      color: 'green',
                  }
                : daysLeft < 0
                  ? { label: 'Overdue', color: 'red' }
                  : paid
                    ? { label: 'Partially paid', color: 'amber' }
                    : { label: 'Unpaid', color: 'gray' };

            const dates =
                line.kind === 'hotel'
                    ? `${date(line.date, shortDate)} → ${date(line.end, shortDate)}`
                    : date(line.date, shortDate);
            return {
                line,
                index,
                installments,
                amount,
                paid,
                settled,
                due,
                daysLeft,
                badge,
                next: unpaid[0],
                dates,
            };
        }),
);
const received = computed(() =>
    (props.trip.payments ?? []).reduce(
        (total, payment) =>
            payment.status === 'confirmed'
                ? total + Number(payment.amount_cents)
                : total,
        0,
    ),
);
const outstanding = computed(() =>
    Math.max(0, props.trip.price_cents - received.value),
);
const pendingPayments = computed(() =>
    (props.trip.payments ?? [])
        .filter((payment) => payment.status !== 'confirmed')
        .sort(byDue),
);
const unbooked = computed(
    () => (props.trip.program?.length ?? 0) - bills.value.length,
);
const unsettled = computed(() => bills.value.filter((bill) => !bill.settled));
const vendorOutstanding = computed(() =>
    unsettled.value.reduce(
        (total, bill) => total + Math.max(0, bill.amount - bill.paid),
        0,
    ),
);
const extraCost = computed(() =>
    props.expenses.reduce((total, item) => total + item.amount_cents, 0),
);
const cost = computed(() =>
    bills.value.reduce((total, bill) => total + bill.amount, extraCost.value),
);
const profit = computed(() => props.trip.price_cents - cost.value);
const margin = computed(() =>
    props.trip.price_cents && cost.value
        ? (profit.value / props.trip.price_cents) * 100
        : 0,
);
const closeReady = computed(() => props.trip.all_paid && props.trip.trip_ended);
const closeReasons = computed(() => {
    const messages = [];
    const count = pendingPayments.value.length;
    if (count) {
        messages.push(
            `${count} customer batch${count > 1 ? 'es' : ''} not confirmed`,
        );
    } else if (!props.trip.client_paid_in_full) {
        messages.push('customer payments are not settled');
    }
    if (unbooked.value) {
        messages.push(
            `${unbooked.value} service${unbooked.value > 1 ? 's' : ''} not booked yet`,
        );
    } else if (!bills.value.length) {
        messages.push('no services have been booked yet');
    }
    if (unsettled.value.length)
        messages.push(
            `${unsettled.value.length} vendor bill${unsettled.value.length > 1 ? 's' : ''} unpaid`,
        );
    if (!props.trip.trip_ended) {
        messages.push(
            props.trip.departure
                ? `the trip ends on ${date(props.trip.departure)}`
                : 'the trip end date is missing',
        );
    }
    return messages.join(' · ');
});

const payment = useForm({ action: 'pay', line: 0, installment: 0 });
const close = useForm({ action: 'close' });
const schedule = useForm({
    action: 'installments',
    line: -1,
    installments: [] as { amount_cents: number; due: string }[],
});
const editingBill = computed(() =>
    bills.value.find((bill) => bill.index === schedule.line),
);
const scheduleBusy = computed(() => payment.processing || schedule.processing);
function toggleSchedule(bill: (typeof bills.value)[number]) {
    if (scheduleBusy.value) return;

    const alreadyOpen = editingBill.value?.index === bill.index;
    schedule.resetAndClearErrors();
    if (alreadyOpen) return;
    schedule.line = bill.index;
    schedule.installments = bill.installments.map(({ amount_cents, due }) => ({
        amount_cents,
        due,
    }));
}
function payVendor(line: number, index: number) {
    if (scheduleBusy.value) return;

    payment.line = line;
    payment.installment = index;
    payment.post(update.url(props.trip.id), { preserveScroll: true });
}
function removeBatch(index: number) {
    // Paid installments must keep their original positions.
    if (editingBill.value?.installments.slice(index).some((item) => item.paid))
        return;
    schedule.installments.splice(index, 1);
}

const extra = useForm({
    trip_id: props.trip.id,
    category: 'Trip extra',
    description: '',
    vendor: '',
    amount_cents: 0,
    date: props.trip.payment_today,
    receipt: null as File | null,
});
const receiptInput = useTemplateRef<HTMLInputElement>('expenseReceipt');
function addExpense() {
    extra.post(expense.url(), {
        preserveScroll: true,
        onSuccess: () => {
            extra.reset();
            if (receiptInput.value) receiptInput.value.value = '';
        },
    });
}
</script>

<template>
    <section class="flow-card trip-accounting no-print">
        <h2>
            6. Accounting — invoice {{ trip.invoice_code ?? '' }}, vendor bills
            &amp; profit
            <span class="hint">Accounting &amp; GM</span>
        </h2>
        <div v-if="!trip.order_code || !canViewBills" class="flow-body">
            <div class="accounting-lock">
                <FlowIcon name="lock" />
                <div>
                    {{
                        !trip.order_code
                            ? 'Opens with the Sales Order.'
                            : 'Visible to Accounting and the GM only.'
                    }}
                </div>
            </div>
        </div>
        <template v-else>
            <div v-if="seeAccounting" class="flow-body accounting-summary">
                <div class="accounting-kpi">
                    <div class="accounting-kpi-label">Customer</div>
                    <div class="accounting-kpi-value">
                        {{ money(received) }}
                    </div>
                    <div class="accounting-muted accounting-small">
                        received of {{ money(trip.price_cents) }} · outstanding
                        {{ money(outstanding) }}
                        <template v-if="pendingPayments[0]"
                            ><br />next: {{ pendingPayments[0].label }}
                            {{ money(pendingPayments[0].amount_cents) }} on
                            {{ date(pendingPayments[0].due) }}</template
                        >
                    </div>
                </div>
                <div class="accounting-kpi">
                    <div class="accounting-kpi-label">Vendors</div>
                    <div class="accounting-kpi-value">
                        {{ money(vendorOutstanding) }}
                    </div>
                    <div class="accounting-muted accounting-small">
                        still to pay · {{ bills.length - unsettled.length }}/{{
                            bills.length
                        }}
                        paid<template v-if="unbooked">
                            · {{ unbooked }} not booked yet</template
                        >
                    </div>
                </div>
                <div class="accounting-kpi">
                    <div class="accounting-kpi-label">Trip profit</div>
                    <div
                        class="accounting-kpi-value"
                        :class="margin < 15 ? 'profit-low' : 'profit-positive'"
                    >
                        {{ money(profit) }}
                    </div>
                    <div class="accounting-muted accounting-small">
                        {{ money(trip.price_cents) }} trip price −
                        {{ money(cost) }} hotels, services<template
                            v-if="extraCost"
                        >
                            &amp; extras</template
                        >
                        · {{ margin.toFixed(1) }}%<template v-if="unbooked">
                            (not all booked yet)</template
                        >
                    </div>
                </div>
            </div>

            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Vendor</th>
                            <th>Service</th>
                            <th class="accounting-number">Amount</th>
                            <th>Pay by</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="bill in bills" :key="bill.index">
                            <tr>
                                <td>
                                    <b>{{ bill.line.vendor }}</b>
                                    <div
                                        class="accounting-muted accounting-small"
                                    >
                                        <button
                                            v-if="
                                                bill.installments.length &&
                                                can('seeCost')
                                            "
                                            class="accounting-bill-link"
                                            :aria-expanded="
                                                schedule.line === bill.index
                                            "
                                            @click="toggleSchedule(bill)"
                                        >
                                            {{
                                                bill.line.bill_code ||
                                                'Payment batches'
                                            }}
                                        </button>
                                        <template v-else>{{
                                            bill.line.bill_code
                                        }}</template>
                                    </div>
                                </td>
                                <td class="accounting-small">
                                    {{ bill.line.name }}
                                    <div class="accounting-muted">
                                        {{ bill.dates }} · conf
                                        {{ bill.line.confirmation }}
                                    </div>
                                </td>
                                <td class="accounting-number">
                                    <b>{{ money(bill.amount) }}</b>
                                    <div
                                        v-if="bill.paid && !bill.settled"
                                        class="accounting-muted accounting-small"
                                    >
                                        {{ money(bill.amount - bill.paid) }}
                                        left
                                    </div>
                                </td>
                                <td class="accounting-small">
                                    <template
                                        v-if="bill.installments.length > 1"
                                        >{{ bill.installments.length }} batches
                                        · </template
                                    >{{ date(bill.due) }}
                                    <div
                                        v-if="
                                            !bill.settled &&
                                            Number.isFinite(bill.daysLeft)
                                        "
                                        :class="
                                            bill.daysLeft < 0
                                                ? 'accounting-warning'
                                                : 'accounting-muted'
                                        "
                                    >
                                        {{
                                            bill.daysLeft < 0
                                                ? `${Math.abs(bill.daysLeft)} days late`
                                                : `${bill.daysLeft} days left`
                                        }}
                                    </div>
                                </td>
                                <td>
                                    <span
                                        class="sales-badge"
                                        :class="'stage-' + bill.badge.color"
                                        >{{ bill.badge.label }}</span
                                    >
                                </td>
                                <td>
                                    <button
                                        v-if="
                                            bill.next &&
                                            editable &&
                                            can('accounting.bills.pay')
                                        "
                                        class="flow-button accounting-button accounting-pay"
                                        :disabled="
                                            scheduleBusy ||
                                            (schedule.line === bill.index &&
                                                schedule.isDirty)
                                        "
                                        @click="
                                            payVendor(
                                                bill.index,
                                                bill.next.installment,
                                            )
                                        "
                                    >
                                        Pay {{ money(bill.next.amount_cents) }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="schedule.line === bill.index">
                                <td colspan="6" class="accounting-schedule">
                                    <form
                                        @submit.prevent="
                                            schedule.post(update.url(trip.id), {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    schedule.reset(),
                                            })
                                        "
                                    >
                                        <b class="accounting-small"
                                            >Payment batches for
                                            {{ bill.line.bill_code }} —
                                            {{ bill.line.vendor }} ·
                                            {{ money(bill.amount) }}</b
                                        >
                                        <table
                                            class="flow-table accounting-batches"
                                        >
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th
                                                        class="accounting-number"
                                                    >
                                                        Amount
                                                    </th>
                                                    <th>Due date</th>
                                                    <th>Status</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="(
                                                        batch, i
                                                    ) in schedule.installments"
                                                    :key="i"
                                                >
                                                    <td>Batch {{ i + 1 }}</td>
                                                    <td
                                                        class="accounting-number"
                                                    >
                                                        <input
                                                            v-if="
                                                                editable &&
                                                                can(
                                                                    'accounting.bills.update',
                                                                ) &&
                                                                !bill
                                                                    .installments[
                                                                    i
                                                                ]?.paid
                                                            "
                                                            :value="
                                                                batch.amount_cents /
                                                                100
                                                            "
                                                            type="number"
                                                            step="0.01"
                                                            min="0.01"
                                                            required
                                                            aria-label="Batch amount (USD)"
                                                            class="batch-amount"
                                                            @input="
                                                                batch.amount_cents =
                                                                    Math.round(
                                                                        Number(
                                                                            (
                                                                                $event.target as HTMLInputElement
                                                                            )
                                                                                .value,
                                                                        ) * 100,
                                                                    )
                                                            "
                                                        />
                                                        <template v-else>{{
                                                            money(
                                                                batch.amount_cents,
                                                            )
                                                        }}</template>
                                                    </td>
                                                    <td>
                                                        <input
                                                            v-if="
                                                                editable &&
                                                                can(
                                                                    'accounting.bills.update',
                                                                ) &&
                                                                !bill
                                                                    .installments[
                                                                    i
                                                                ]?.paid
                                                            "
                                                            v-model="batch.due"
                                                            type="date"
                                                            required
                                                            aria-label="Batch due date"
                                                            class="batch-date"
                                                        />
                                                        <template v-else>{{
                                                            date(batch.due)
                                                        }}</template>
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="sales-badge"
                                                            :class="
                                                                bill
                                                                    .installments[
                                                                    i
                                                                ]?.paid
                                                                    ? 'stage-green'
                                                                    : batch.due <
                                                                        trip.payment_today
                                                                      ? 'stage-red'
                                                                      : 'stage-amber'
                                                            "
                                                            >{{
                                                                bill
                                                                    .installments[
                                                                    i
                                                                ]?.paid
                                                                    ? 'Paid'
                                                                    : batch.due <
                                                                        trip.payment_today
                                                                      ? 'Overdue'
                                                                      : 'Due'
                                                            }}</span
                                                        >
                                                    </td>
                                                    <td>
                                                        <div
                                                            class="accounting-actions"
                                                        >
                                                            <button
                                                                v-if="
                                                                    bill
                                                                        .installments[
                                                                        i
                                                                    ] &&
                                                                    !bill
                                                                        .installments[
                                                                        i
                                                                    ].paid &&
                                                                    editable &&
                                                                    can(
                                                                        'accounting.bills.pay',
                                                                    )
                                                                "
                                                                type="button"
                                                                class="flow-button accounting-button accounting-pay"
                                                                :disabled="
                                                                    scheduleBusy ||
                                                                    schedule.isDirty
                                                                "
                                                                @click="
                                                                    payVendor(
                                                                        bill.index,
                                                                        i,
                                                                    )
                                                                "
                                                            >
                                                                Pay
                                                                {{
                                                                    money(
                                                                        bill
                                                                            .installments[
                                                                            i
                                                                        ]
                                                                            .amount_cents,
                                                                    )
                                                                }}
                                                            </button>
                                                            <button
                                                                v-if="
                                                                    editable &&
                                                                    can(
                                                                        'accounting.bills.update',
                                                                    ) &&
                                                                    schedule
                                                                        .installments
                                                                        .length >
                                                                        1 &&
                                                                    !bill.installments
                                                                        .slice(
                                                                            i,
                                                                        )
                                                                        .some(
                                                                            (
                                                                                item,
                                                                            ) =>
                                                                                item.paid,
                                                                        )
                                                                "
                                                                type="button"
                                                                class="accounting-remove"
                                                                aria-label="Remove batch"
                                                                :disabled="
                                                                    scheduleBusy
                                                                "
                                                                @click="
                                                                    removeBatch(
                                                                        i,
                                                                    )
                                                                "
                                                            >
                                                                ×
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div
                                            class="accounting-actions accounting-schedule-actions"
                                        >
                                            <template
                                                v-if="
                                                    editable &&
                                                    can(
                                                        'accounting.bills.update',
                                                    )
                                                "
                                            >
                                                <button
                                                    type="button"
                                                    class="flow-button accounting-button"
                                                    :disabled="
                                                        scheduleBusy ||
                                                        schedule.installments
                                                            .length >= 30
                                                    "
                                                    @click="
                                                        schedule.installments.push(
                                                            {
                                                                amount_cents: 0,
                                                                due:
                                                                    bill.due ||
                                                                    trip.payment_today,
                                                            },
                                                        )
                                                    "
                                                >
                                                    + Add batch
                                                </button>
                                                <button
                                                    type="submit"
                                                    class="flow-button primary accounting-button"
                                                    :disabled="scheduleBusy"
                                                >
                                                    Save installments
                                                </button>
                                            </template>
                                            <button
                                                type="button"
                                                class="flow-button accounting-button"
                                                :disabled="scheduleBusy"
                                                @click="
                                                    schedule.resetAndClearErrors()
                                                "
                                            >
                                                Close
                                            </button>
                                        </div>
                                        <p
                                            v-for="(
                                                error, key
                                            ) in schedule.errors"
                                            :key="key"
                                            class="flow-error"
                                            role="alert"
                                        >
                                            {{ error }}
                                        </p>
                                    </form>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!bills.length">
                            <td colspan="6" class="accounting-empty">
                                No booked services yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-for="(error, key) in payment.errors"
                :key="key"
                class="flow-body flow-error"
                role="alert"
            >
                {{ error }}
            </p>

            <div v-if="seeAccounting" class="flow-body accounting-extras">
                <div class="accounting-extras-title">
                    <b>Extra trip expenses</b> <span
                        class="accounting-muted accounting-small"
                        >— money paid that was not in the planned costs; it is
                        added to the trip cost and lowers its profit</span
                    >
                </div>
                <div v-if="expenses.length" class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Paid to</th>
                                <th class="accounting-number">Amount</th>
                                <th>Invoice</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in expenses" :key="item.id">
                                <td class="accounting-small">
                                    EX-{{ item.id }}
                                </td>
                                <td class="accounting-small">
                                    {{ date(item.date) }}
                                </td>
                                <td class="accounting-small">
                                    {{ item.description }}
                                </td>
                                <td class="accounting-small">
                                    {{ item.vendor || '—' }}
                                </td>
                                <td class="accounting-number">
                                    <b>{{ money(item.amount_cents) }}</b>
                                </td>
                                <td class="accounting-small">
                                    <a
                                        v-if="
                                            item.receipt_name &&
                                            can(
                                                'accounting.expenses.download_receipt',
                                            )
                                        "
                                        :href="receipt.url(item.id)"
                                        class="accounting-receipt"
                                        >📎 {{ item.receipt_name }}</a
                                    >
                                    <span v-else-if="item.receipt_name"
                                        >📎 {{ item.receipt_name }}</span
                                    >
                                    <span v-else>—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="accounting-muted accounting-small">
                    None so far.
                </div>
                <form
                    v-if="
                        trip.stage !== 'completed' &&
                        can('accounting.expenses.create')
                    "
                    class="accounting-expense-form"
                    @submit.prevent="addExpense"
                >
                    <div>
                        <label for="trip-expense-description"
                            >Description</label
                        >
                        <input
                            id="trip-expense-description"
                            v-model="extra.description"
                            placeholder="e.g. extra transfer — flight delay"
                            maxlength="255"
                            required
                        />
                    </div>
                    <div>
                        <label for="trip-expense-vendor"
                            >Paid to (vendor, optional)</label
                        >
                        <input
                            id="trip-expense-vendor"
                            v-model="extra.vendor"
                            :list="`expense-vendors-${trip.id}`"
                            placeholder="Vendor"
                            maxlength="255"
                        />
                    </div>
                    <div>
                        <label for="trip-expense-amount">Amount ($)</label>
                        <input
                            id="trip-expense-amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            :value="
                                extra.amount_cents
                                    ? extra.amount_cents / 100
                                    : ''
                            "
                            required
                            @input="
                                extra.amount_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                        />
                    </div>
                    <div>
                        <label for="trip-expense-date">Date</label>
                        <input
                            id="trip-expense-date"
                            v-model="extra.date"
                            type="date"
                            :max="trip.payment_today"
                            required
                        />
                    </div>
                    <div class="accounting-expense-receipt">
                        <label for="trip-expense-receipt"
                            >Invoice / receipt</label
                        >
                        <input
                            id="trip-expense-receipt"
                            ref="expenseReceipt"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            @change="
                                extra.receipt =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                        />
                    </div>
                    <div class="accounting-expense-submit">
                        <button
                            type="submit"
                            class="flow-button primary accounting-button"
                            :disabled="extra.processing"
                        >
                            Add extra expense
                        </button>
                    </div>
                    <p
                        v-for="(error, key) in extra.errors"
                        :key="key"
                        class="flow-error accounting-expense-error"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <datalist :id="`expense-vendors-${trip.id}`">
                        <option
                            v-for="vendor in vendors"
                            :key="vendor"
                            :value="vendor"
                        ></option>
                    </datalist>
                </form>
            </div>
        </template>

        <div
            v-if="trip.order_code && (canViewBills || canClose)"
            class="accounting-total"
        >
            <div class="accounting-muted accounting-small">
                <template v-if="trip.stage === 'completed'"
                    >Trip closed.</template
                >
                <template v-else-if="closeReady"
                    >Everything is settled — you can close the trip.</template
                >
                <template v-else
                    ><b>Can't close yet:</b> {{ closeReasons }}.</template
                >
                <p
                    v-for="(error, key) in close.errors"
                    :key="key"
                    class="flow-error"
                    role="alert"
                >
                    {{ error }}
                </p>
            </div>
            <button
                v-if="canClose"
                class="flow-button primary accounting-close"
                :disabled="
                    close.processing ||
                    !closeReady ||
                    extra.processing ||
                    scheduleBusy
                "
                @click="
                    close.post(update.url(trip.id), { preserveScroll: true })
                "
            >
                Close → move to Confirmed Trips
            </button>
        </div>
    </section>
</template>

<style scoped>
.trip-accounting {
    overflow: visible;
}
.trip-accounting h2 {
    flex-wrap: wrap;
    font-weight: 700;
}
.trip-accounting .flow-table th,
.trip-accounting .flow-table .accounting-number {
    white-space: nowrap;
}
.trip-accounting .flow-table .accounting-number {
    text-align: right;
}
.trip-accounting .flow-table td {
    vertical-align: middle;
}
.accounting-small {
    font-size: 12px;
}
.accounting-muted {
    color: #6b7280;
}
.accounting-warning {
    color: #b91c1c;
    font-size: 11px;
    font-weight: 600;
}
.accounting-summary,
.accounting-expense-form {
    display: grid;
    gap: 14px;
}
.accounting-summary {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.accounting-kpi {
    background: #fff;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    padding: 16px 18px;
}
.accounting-kpi-label {
    font-size: 12px;
    color: #6b7280;
    font-weight: 600;
}
.accounting-kpi-value {
    font-size: clamp(20px, 2.2vw, 26px);
    font-weight: 700;
    margin-top: 2px;
}
.profit-low {
    color: #b91c1c;
}
.profit-positive {
    color: #166534;
}
.trip-accounting .sales-badge {
    border-radius: 999px;
    text-transform: uppercase;
    white-space: nowrap;
}
.trip-accounting .stage-gray {
    background: #f1f5f9;
    color: #475569;
}
.trip-accounting .accounting-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.trip-accounting .accounting-pay {
    background: #16a34a;
    border-color: transparent;
    color: #fff;
}
.trip-accounting .accounting-close {
    font-weight: 600;
}
.trip-accounting .primary {
    border-color: transparent;
    box-shadow: 0 4px 12px #9f182040;
}
.trip-accounting .primary:disabled {
    opacity: 0.45;
    box-shadow: none;
}
.trip-accounting .accounting-empty {
    padding: 34px 20px;
    text-align: center;
    color: #6b7280;
}
.accounting-bill-link {
    text-align: left;
}
.accounting-bill-link:hover,
.accounting-receipt:hover {
    text-decoration: underline;
}
.accounting-schedule {
    background: #fafbfc;
}
.accounting-batches {
    margin-top: 8px;
    background: #fff;
    border-radius: 8px;
}
.trip-accounting .batch-amount {
    width: 110px;
    text-align: right;
}
.trip-accounting .batch-date {
    width: 160px;
}
.accounting-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}
.accounting-schedule-actions {
    margin-top: 8px;
}
.accounting-remove {
    padding: 4px 8px;
    color: #9ca3af;
}
.accounting-extras {
    border-top: 1px solid #eef0f3;
}
.accounting-extras-title {
    margin-bottom: 8px;
}
.accounting-expense-form {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    margin-top: 10px;
}
.accounting-expense-form label {
    display: block;
    margin-bottom: 2px;
    color: #6b7280;
    font-size: 11px;
    font-weight: 600;
}
.trip-accounting .accounting-expense-form input {
    padding: 7px 9px;
    font-weight: 400;
}
.accounting-expense-form input::placeholder {
    color: #757575;
}
.accounting-expense-form input[type='number'] {
    text-align: right;
}
.trip-accounting .accounting-expense-form input[type='date'] {
    padding-block: 8px;
}
.accounting-expense-form input[type='file']::file-selector-button {
    all: revert;
}
.accounting-expense-receipt {
    grid-column: span 3;
}
.accounting-expense-submit {
    align-self: end;
}
.accounting-expense-error {
    grid-column: 1 / -1;
}
.accounting-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding: 14px 20px;
    background: #fafbfc;
    border-top: 1px solid #eef0f3;
    border-radius: 0 0 12px 12px;
}
.accounting-lock {
    display: flex;
    gap: 12px;
    padding: 14px 16px;
    border: 1px dashed #cbd0d8;
    border-radius: 10px;
    background: #fafafa;
    color: #4b5563;
    font-size: 13px;
}
.accounting-lock svg {
    flex: none;
    color: #9f1820;
    margin-top: 2px;
}

@media (max-width: 1100px) {
    .accounting-expense-form {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .accounting-expense-receipt {
        grid-column: 1 / -1;
    }
}
@media (max-width: 600px) {
    .accounting-summary,
    .accounting-expense-form {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
