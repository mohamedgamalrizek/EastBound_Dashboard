<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import FlowStage from '@/components/FlowStage.vue';
import { money } from '@/lib/accounting';
import {
    customerDate,
    type ConfirmedCustomerTrip,
    type CustomerPayment,
    type CustomerSummary,
    type CustomerTrip,
} from '@/lib/customerProfiles';
import { index, show } from '@/routes/trips';
import '../../css/customers.css';

const props = defineProps<{
    customer: CustomerSummary;
    since: string | null;
    confirmedTrips: ConfirmedCustomerTrip[];
    openTrips: CustomerTrip[];
    payments: CustomerPayment[] | null;
    companions: { name: string; passport_number: string | null }[];
    history: {
        trip: string;
        at: string | null;
        by: string | null;
        message: string | null;
        is_followup: boolean;
    }[];
}>();

const timing = computed(() => props.customer.timing);
const stats = computed(() => [
    {
        label: 'Confirmed trips',
        value: props.customer.trip_count,
        detail: `${props.openTrips.length} more in progress`,
    },
    {
        label: 'Total paid',
        value: money(props.customer.total_paid_cents),
        detail: `avg trip ${money(Math.round(props.customer.total_paid_cents / props.customer.trip_count))}`,
        tone: 'positive',
    },
    {
        label: 'Payments on time',
        value: timing.value?.dated_payments
            ? `${timing.value.on_time}/${timing.value.dated_payments}`
            : '—',
        detail: timing.value?.late_payments
            ? `${timing.value.late_payments} late · avg ${timing.value.average_late_days} days late`
            : timing.value?.dated_payments
              ? 'never late'
              : '',
        tone: timing.value?.late_payments ? 'warning' : 'positive',
    },
    {
        label: 'Last trip',
        value: customerDate(props.customer.last_arrival),
        detail: props.customer.last_interest,
    },
]);
const contactDetails = computed(() =>
    [
        props.customer.phone,
        props.customer.email,
        props.customer.country,
        props.customer.language,
        props.since ? `customer since ${customerDate(props.since)}` : null,
    ]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <div class="customer-workspace">
        <Head :title="customer.name + ' · Customer profile'" />
        <p class="customer-breadcrumbs">
            Dashboard / CRM &amp; Leads / Customers / {{ customer.name }}
        </p>
        <header class="customer-heading">
            <div>
                <h1>
                    {{ customer.name }}
                    <span v-if="customer.code" class="sales-badge stage-won">{{
                        customer.code
                    }}</span>
                    <span
                        v-if="customer.trip_count > 1"
                        class="sales-badge stage-purple"
                        >Returning customer</span
                    >
                </h1>
                <p class="flow-muted">{{ contactDetails }}</p>
            </div>
            <Link
                :href="index({ query: { view: 'customers' } })"
                class="flow-button"
                >All customers</Link
            >
        </header>

        <div class="profile-stats">
            <div v-for="stat in stats" :key="stat.label" class="profile-stat">
                <div class="stat-label">{{ stat.label }}</div>
                <div class="stat-value" :class="stat.tone">
                    {{ stat.value }}
                </div>
                <div v-if="stat.detail" class="flow-muted">
                    {{ stat.detail }}
                </div>
            </div>
        </div>

        <section class="flow-card">
            <h2>
                Trips with us <span class="hint">confirmed trips only</span>
            </h2>
            <div class="flow-scroll">
                <table class="flow-table" aria-label="Confirmed trips">
                    <thead>
                        <tr>
                            <th scope="col">Order</th>
                            <th scope="col">Trip</th>
                            <th scope="col">Dates</th>
                            <th scope="col">Travelers</th>
                            <th scope="col" class="amount">Trip price</th>
                            <th scope="col" class="amount">Paid</th>
                            <th scope="col">Closed</th>
                            <th scope="col">Sales rep</th>
                            <th scope="col">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trip in confirmedTrips" :key="trip.id">
                            <td class="order-code">
                                <b>{{ trip.order_code || 'L-' + trip.id }}</b>
                            </td>
                            <td class="small">
                                {{ trip.interest }}
                                <div class="flow-muted">
                                    {{ trip.destination }}
                                </div>
                            </td>
                            <td class="small">
                                {{ customerDate(trip.arrival) }} →
                                {{ customerDate(trip.departure) }}
                            </td>
                            <td class="small">
                                {{ trip.adults }} adults<template
                                    v-if="trip.children"
                                >
                                    · {{ trip.children }} children</template
                                >
                            </td>
                            <td class="amount">
                                {{ money(trip.price_cents) }}
                            </td>
                            <td class="amount">{{ money(trip.paid_cents) }}</td>
                            <td class="small">
                                {{ customerDate(trip.closed_on) }}
                            </td>
                            <td class="small">{{ trip.owner || '—' }}</td>
                            <td>
                                <Link
                                    :href="show(trip.id)"
                                    class="flow-button small-button"
                                    >Open file</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="openTrips.length" class="flow-card">
            <h2>
                In progress now
                <span class="hint">not counted until confirmed</span>
            </h2>
            <div class="flow-scroll">
                <table class="flow-table" aria-label="Trips in progress">
                    <tbody>
                        <tr v-for="trip in openTrips" :key="trip.id">
                            <td class="small">
                                <b>{{ trip.order_code || 'L-' + trip.id }}</b>
                            </td>
                            <td class="small">{{ trip.interest }}</td>
                            <td class="small">
                                {{ customerDate(trip.arrival) }}
                            </td>
                            <td><FlowStage :stage="trip.stage" /></td>
                            <td class="small">{{ trip.owner || '—' }}</td>
                            <td>
                                <Link
                                    :href="show(trip.id)"
                                    class="flow-button small-button"
                                    >Open file</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="profile-details">
            <section v-if="payments" class="flow-card">
                <h2>
                    Payment history
                    <span class="hint"
                        >due date vs. the day Accounting confirmed it</span
                    >
                </h2>
                <div class="flow-scroll">
                    <table class="flow-table" aria-label="Payment history">
                        <thead>
                            <tr>
                                <th scope="col">Order</th>
                                <th scope="col">Batch</th>
                                <th scope="col" class="amount">Amount</th>
                                <th scope="col">Due</th>
                                <th scope="col">Paid</th>
                                <th scope="col">On time?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(payment, position) in payments"
                                :key="position"
                            >
                                <td class="small">{{ payment.order_code }}</td>
                                <td class="small">{{ payment.label }}</td>
                                <td class="amount">
                                    {{ money(payment.amount_cents) }}
                                </td>
                                <td class="small">
                                    {{ customerDate(payment.due) }}
                                </td>
                                <td class="small">
                                    {{ customerDate(payment.paid_on) }}
                                </td>
                                <td>
                                    <span
                                        v-if="payment.days_late === null"
                                        class="flow-muted"
                                        >—</span
                                    >
                                    <span
                                        v-else-if="payment.days_late > 0"
                                        class="sales-badge stage-red"
                                        >{{ payment.days_late }} days late</span
                                    >
                                    <span v-else class="sales-badge stage-green"
                                        >On time</span
                                    >
                                </td>
                            </tr>
                            <tr v-if="!payments.length">
                                <td colspan="6" class="flow-empty">
                                    No confirmed payments yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="flow-card">
                <h2>Travelled with</h2>
                <div class="flow-body">
                    <div
                        v-for="(traveler, position) in companions"
                        :key="position"
                        class="companion small"
                    >
                        <b>{{ traveler.name }}</b>
                        <span
                            v-if="traveler.passport_number"
                            class="flow-muted"
                        >
                            {{ traveler.passport_number }}</span
                        >
                    </div>
                    <p v-if="!companions.length" class="flow-muted">
                        No traveler names saved.
                    </p>
                </div>
            </section>
        </div>

        <section class="flow-card">
            <h2>
                Contact &amp; activity history
                <span class="hint"
                    >follow-ups and every step, from all their trips</span
                >
            </h2>
            <div class="flow-body">
                <div
                    v-for="(entry, position) in history"
                    :key="position"
                    class="history-row small"
                    :class="{ followup: entry.is_followup }"
                >
                    <span class="flow-muted"
                        >{{ customerDate(entry.at)
                        }}<template v-if="entry.at?.includes('T')">
                            {{ entry.at.slice(11, 16) }}</template
                        ></span
                    >
                    · <span class="order-chip">{{ entry.trip }}</span>
                    <b>{{ entry.by }}</b> — {{ entry.message }}
                </div>
                <p v-if="!history.length" class="flow-muted">Nothing yet.</p>
            </div>
        </section>
    </div>
</template>

<style scoped>
.profile-stats,
.profile-details {
    display: grid;
    gap: 14px;
}
.profile-stats {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    margin-bottom: 16px;
}
.profile-details {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}
.profile-stat {
    padding: 14px 16px;
    background: #fff;
    border: 1px solid #e8eaef;
    border-radius: 12px;
}
.stat-label {
    color: #6b7280;
    font-size: 12px;
    font-weight: 600;
}
.stat-value {
    margin-top: 2px;
    font-size: clamp(20px, 2.2vw, 26px);
    font-weight: 700;
}
.positive {
    color: #166534;
}
.warning {
    color: #92400e;
}
.order-code {
    color: #9f1820;
}
.customer-workspace h2 {
    flex-wrap: wrap;
    justify-content: space-between;
}
.companion,
.history-row {
    border-bottom: 1px solid #f3f4f6;
}
.companion {
    padding: 4px 0;
}
.history-row {
    padding: 6px 0;
}
.followup {
    background: #fffbeb;
}
.order-chip {
    display: inline-block;
    margin: 2px 4px 2px 0;
    padding: 2px 10px;
    border-radius: 999px;
    background: #f1f5f9;
    font-size: 12px;
}
@media (max-width: 900px) {
    .profile-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .profile-details {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
