<script setup lang="ts">
import { Head, Link, usePage, useRemember } from '@inertiajs/vue3';
import { computed, unref } from 'vue';
import FlowGuide from '@/components/FlowGuide.vue';
import { money } from '@/lib/accounting';
import {
    customerDate,
    type CustomerSummary,
    type PaymentTiming,
} from '@/lib/customerProfiles';
import { customerProfile } from '@/routes/trips';
import '../../css/customers.css';

const props = defineProps<{ customers: CustomerSummary[] }>();
const page = usePage();
const canViewProfile = computed(() =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        'trips.file.view',
    ),
);
const search = useRemember({ query: '' }, 'Customers');
const rows = computed(() => {
    const query = unref(search).query.trim().toLowerCase();
    return props.customers.filter((customer) =>
        [customer.name, customer.email, customer.phone, customer.code]
            .join(' ')
            .toLowerCase()
            .includes(query),
    );
});

function paymentRating(timing: PaymentTiming) {
    const ratio = timing.on_time / timing.dated_payments;
    if (ratio === 1) return { label: 'Always on time', tone: 'green' };
    if (ratio >= 0.6) return { label: 'Mostly on time', tone: 'amber' };
    return { label: 'Often late', tone: 'red' };
}
</script>

<template>
    <div class="customer-workspace">
        <Head title="Customers" />
        <p class="customer-breadcrumbs">
            Dashboard / CRM &amp; Leads / Customers
        </p>
        <header class="customer-heading">
            <h1>Customers</h1>
            <FlowGuide />
        </header>

        <p class="flow-info customer-info">
            A client appears here only after a trip is <b>confirmed</b>: fully
            paid and closed by Accounting. Each customer has one profile with
            all their trips, payments and contact history. Trips still in
            progress stay in Sales Orders.
        </p>

        <section class="flow-card">
            <div class="flow-body">
                <input
                    v-model="search.query"
                    type="search"
                    class="customer-search"
                    aria-label="Search customers"
                    placeholder="Search name, email, phone or customer code…"
                />
            </div>
        </section>

        <section class="flow-card">
            <div class="flow-scroll">
                <table class="flow-table" aria-label="Customers">
                    <thead>
                        <tr>
                            <th scope="col">Customer</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Country / Lang</th>
                            <th scope="col" class="amount">Trips</th>
                            <th scope="col" class="amount">Total paid</th>
                            <th scope="col">Last trip</th>
                            <th scope="col">Payments</th>
                            <th scope="col">Handled by</th>
                            <th scope="col">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="customer in rows" :key="customer.id">
                            <td>
                                <div><b>{{ customer.name }}</b></div>
                                <div class="customer-badges">
                                    <span
                                        v-if="customer.code"
                                        class="sales-badge stage-won"
                                        >{{ customer.code }}</span
                                    >
                                    <span
                                        v-if="customer.trip_count > 1"
                                        class="sales-badge stage-purple"
                                        >Returning</span
                                    >
                                </div>
                            </td>
                            <td class="small">
                                {{ customer.phone || '—' }}
                                <div class="flow-muted">
                                    {{ customer.email }}
                                </div>
                            </td>
                            <td class="small">
                                {{ customer.country || '—' }}
                                <div class="flow-muted">
                                    {{ customer.language }}
                                </div>
                            </td>
                            <td class="amount">
                                <b>{{ customer.trip_count }}</b>
                            </td>
                            <td class="amount">
                                <b>{{ money(customer.total_paid_cents) }}</b>
                            </td>
                            <td class="small">
                                {{ customerDate(customer.last_arrival) }}
                                <div class="flow-muted">
                                    {{ customer.last_interest }}
                                </div>
                            </td>
                            <td>
                                <template
                                    v-if="customer.timing?.dated_payments"
                                >
                                    <span
                                        class="sales-badge"
                                        :class="
                                            'stage-' +
                                            paymentRating(customer.timing).tone
                                        "
                                    >
                                        {{
                                            paymentRating(customer.timing).label
                                        }}
                                    </span>
                                    <div class="flow-muted">
                                        {{ customer.timing.on_time }}/{{
                                            customer.timing.dated_payments
                                        }}
                                        on time
                                    </div>
                                </template>
                                <span v-else class="flow-muted">—</span>
                            </td>
                            <td class="small">
                                {{ customer.owners.join(', ') || '—' }}
                            </td>
                            <td>
                                <Link
                                    v-if="canViewProfile"
                                    :href="customerProfile(customer.id)"
                                    class="flow-button small-button"
                                >
                                    Profile
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td colspan="9" class="flow-empty">
                                No customers yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>

<style scoped>
.customer-info {
    margin-bottom: 14px;
}
.customer-search {
    max-width: 340px;
}
.customer-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}
.customer-badges:empty {
    display: none;
}
</style>
