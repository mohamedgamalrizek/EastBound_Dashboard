<script setup lang="ts">
import { computed } from 'vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import type { BookingDocumentData } from '@/components/BookingDocument.vue';
import { b2bDate, daysUntil } from '@/lib/b2b';
import { money } from '@/lib/accounting';

type Booking = BookingDocumentData & {
    paid_at: string | null;
    reason: string | null;
};
const props = defineProps<{ bookings: Booking[]; today: string }>();
const emit = defineEmits<{
    open: [booking: Booking, mode: 'details' | 'letter' | 'invoice'];
}>();
const outstanding = computed(() =>
    props.bookings.filter(
        (booking) => booking.status === 'Approved' && !booking.paid_at,
    ),
);
const overdue = computed(() =>
    outstanding.value.filter(
        (booking) => booking.pay_due && booking.pay_due < props.today,
    ),
);
const deadline = computed(
    () =>
        outstanding.value
            .flatMap((booking) => (booking.pay_due ? [booking.pay_due] : []))
            .sort()[0],
);
const cards = computed(
    () =>
        [
            [
                'Waiting for our confirmation',
                props.bookings.filter((booking) =>
                    ['Pending', 'Reservation'].includes(booking.status),
                ).length,
            ],
            ['Confirmed — payment still due', outstanding.value.length],
            [
                'Paid',
                props.bookings.filter(
                    (booking) =>
                        booking.status === 'Approved' && booking.paid_at,
                ).length,
            ],
            [
                'Not confirmed',
                props.bookings.filter(
                    (booking) => booking.status === 'Rejected',
                ).length,
            ],
        ] as const,
);
const steps = [
    'Request sent',
    'Confirmed by sales',
    'Confirmed by reservation',
    'Payment',
    'Paid',
];
function stage(booking: Booking) {
    if (booking.status === 'Pending') return 1;
    if (booking.status === 'Reservation') return 2;
    return booking.paid_at ? 5 : 3;
}
function currentLabel(booking: Booking) {
    if (booking.status === 'Pending')
        return booking.tailor_made
            ? 'FLOW is pricing your trip'
            : 'Waiting for sales to confirm';
    if (booking.status === 'Reservation')
        return 'Reservation is checking availability';
    return booking.received_cents
        ? `Part paid — ${money(booking.remaining_cents)} left`
        : 'Waiting for your payment';
}
</script>

<template>
    <div>
        <div
            v-if="outstanding.length"
            class="flow-info payment-banner"
            :class="{ overdue: overdue.length }"
        >
            <div>
                <b
                    >{{ outstanding.length }} confirmed
                    {{
                        outstanding.length === 1 ? 'booking is' : 'bookings are'
                    }}
                    waiting for your payment —
                    {{
                        money(
                            outstanding.reduce(
                                (sum, booking) => sum + booking.remaining_cents,
                                0,
                            ),
                        )
                    }}
                    in total.</b
                >
                {{
                    overdue.length
                        ? `${overdue.length} past the payment deadline.`
                        : deadline
                          ? `Next deadline: ${b2bDate(deadline)}.`
                          : ''
                }}
            </div>
            <a class="flow-button" href="#my-bookings">See bookings</a>
        </div>
        <slot />
        <section id="my-bookings" class="flow-card">
            <h2>
                Your bookings <span class="hint">{{ bookings.length }}</span>
            </h2>
            <div class="flow-body booking-summary">
                <article v-for="[label, count] in cards" :key="label">
                    <small>{{ label }}</small><strong>{{ count }}</strong>
                </article>
            </div>
            <FlowDataTable
                :headers="[
                    'Ref',
                    'Package',
                    'Check-in',
                    'Travelers',
                    'Total',
                    'Paid',
                    'Remaining',
                    'Where is it now',
                    'What happens next',
                    '',
                ]"
                :empty="!bookings.length"
                message="No bookings yet."
            >
                <tr v-for="booking in bookings" :key="booking.id">
                    <td>
                        <b>B2B-{{ booking.id }}</b
                        ><small
                            >sent {{ b2bDate(booking.created_at, true) }}</small
                        >
                    </td>
                    <td>
                        {{ booking.snapshot.title
                        }}<small v-if="booking.tailor_made">Tailor-made</small>
                    </td>
                    <td>{{ b2bDate(booking.check_in) }}</td>
                    <td>
                        {{ booking.adults }} ad<span v-if="booking.children">
                            · {{ booking.children }} ch</span
                        >
                    </td>
                    <td>
                        <b>{{
                            booking.tailor_made && booking.status === 'Pending'
                                ? 'To be quoted'
                                : money(booking.total_cents)
                        }}</b>
                    </td>
                    <td class="paid">
                        {{
                            booking.received_cents
                                ? money(booking.received_cents)
                                : '—'
                        }}
                        <small
                            v-for="payment in booking.payments"
                            :key="payment.id"
                            >{{ b2bDate(payment.date, true) }}:
                            {{ money(payment.amount_cents) }}</small
                        >
                    </td>
                    <td class="balance">
                        <b>{{
                            booking.status !== 'Approved'
                                ? '—'
                                : money(booking.remaining_cents)
                        }}</b>
                    </td>
                    <td class="tracker-cell">
                        <template v-if="booking.status === 'Rejected'">
                            <span class="sales-badge stage-red"
                                >Not confirmed</span
                            ><small>{{ booking.reason }}</small>
                        </template>
                        <ol v-else class="tracking">
                            <li
                                v-for="(label, position) in steps"
                                :key="label"
                                :class="{
                                    completed: position < stage(booking),
                                    current: position === stage(booking),
                                }"
                            >
                                <span>{{
                                    position < stage(booking)
                                        ? '✓'
                                        : position + 1
                                }}</span>
                                {{
                                    position === stage(booking)
                                        ? currentLabel(booking)
                                        : label
                                }}
                            </li>
                        </ol>
                    </td>
                    <td>
                        <template v-if="booking.status === 'Pending'">{{
                            booking.tailor_made
                                ? 'Our team is building and pricing your trip.'
                                : 'Our sales team is reviewing your request.'
                        }}</template>
                        <template v-else-if="booking.status === 'Reservation'"
                            >Price confirmed. Our reservation team is checking
                            hotel and service availability.</template
                        >
                        <template
                            v-else-if="
                                booking.status === 'Approved' &&
                                !booking.paid_at
                            "
                        >
                            <b
                                >Please transfer
                                {{ money(booking.remaining_cents) }}</b
                            >
                            <template v-if="booking.pay_due">
                                by <b>{{ b2bDate(booking.pay_due) }}</b>
                                <small>{{
                                    daysUntil(booking.pay_due, today) < 0
                                        ? `${-daysUntil(booking.pay_due, today)} days late`
                                        : `${daysUntil(booking.pay_due, today)} days left`
                                }}</small>
                            </template>
                        </template>
                        <span v-else-if="booking.paid_at" class="paid"
                            >Paid on {{ b2bDate(booking.paid_at) }}. Your
                            booking is fully confirmed.</span
                        >
                    </td>
                    <td class="booking-actions">
                        <button
                            type="button"
                            class="flow-button"
                            @click="emit('open', booking, 'details')"
                        >
                            Details
                        </button>
                        <template v-if="booking.status === 'Approved'">
                            <button
                                type="button"
                                class="flow-button"
                                @click="emit('open', booking, 'letter')"
                            >
                                Letter (PDF)
                            </button>
                            <button
                                v-if="booking.invoice_code"
                                type="button"
                                class="flow-button"
                                @click="emit('open', booking, 'invoice')"
                            >
                                Invoice
                            </button>
                        </template>
                    </td>
                </tr>
            </FlowDataTable>
        </section>
    </div>
</template>

<style scoped>
.payment-banner {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 16px;
}
.payment-banner.overdue {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #9a3412;
}
#my-bookings {
    margin-top: 18px;
    scroll-margin-top: 72px;
}
.booking-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
}
.booking-summary article {
    padding: 14px 16px;
    border: 1px solid #e8eaef;
    border-radius: 12px;
}
.booking-summary strong {
    display: block;
    font-size: 26px;
}
.booking-summary small,
td small {
    display: block;
    color: #6b7280;
}
td {
    font-size: 12px;
}
.paid {
    color: #166534;
}
.balance {
    color: #92400e;
}
.tracker-cell {
    min-width: 330px;
}
.tracking {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 4px;
    text-align: center;
    color: #6b7280;
    font-size: 10px;
    line-height: 1.25;
}
.tracking li > span {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    margin: 0 auto 4px;
    border-radius: 50%;
    background: #f1f5f9;
    color: #475569;
    font-weight: 700;
}
.tracking .completed > span {
    background: #dcfce7;
    color: #166534;
}
.tracking .current {
    color: #9f1820;
    font-weight: 700;
}
.tracking .current > span {
    background: #9f1820;
    color: #fff;
}
.booking-actions .flow-button {
    display: flex;
    margin-bottom: 4px;
    padding: 5px 11px;
    min-height: 30px;
    white-space: nowrap;
}
</style>
