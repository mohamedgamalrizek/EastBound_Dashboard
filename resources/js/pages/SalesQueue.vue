<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { show, update, proof, store } from '@/routes/trips';
import FlowStage from '@/components/FlowStage.vue';
import FlowGuide from '@/components/FlowGuide.vue';
type Payment = {
    label: string;
    amount_cents: number;
    due: string;
    status: string;
    has_proof: boolean;
    confirmed_at?: string;
};
type Trip = {
    id: number;
    name: string;
    email: string;
    phone: string;
    website: string;
    source: string;
    country: string;
    language: string;
    interest: string;
    destination: string;
    arrival: string | null;
    departure: string | null;
    adults: number;
    children: number;
    stage: string;
    owner: { name: string; team: string } | null;
    price_cents: number;
    cost_cents?: number;
    order_code: string;
    customer_code: string;
    customer_since: string | null;
    created_at: string;
    last_activity: string | null;
    received_cents: number;
    services: number;
    booked: number;
    payments: Payment[];
};
const props = defineProps<{
    view: string;
    trips: {
        data: Trip[];
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    reps: { id: number; name: string; team: string | null }[];
    recent: Trip[];
}>();
const manual = useForm({
    name: '',
    phone: '',
    email: '',
    country: '',
    language: 'English',
    source: 'Phone call',
    interest: '',
    destination: 'Egypt',
    adults: 2,
    children: 0,
    arrival: '',
    departure: '',
    website: 'Manual',
});
const page = usePage();
const can = (p: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(p);
const titles: Record<string, string> = {
    assign: 'Assign Leads',
    customers: 'Customers',
    quotations: 'Quotations',
    approvals: 'Pending Approval',
    orders: 'Sales Orders',
    reservations: 'Reservations Queue',
    confirmed: 'Confirmed Trips',
    payments: 'Customer Payments',
};
const descriptions: Record<string, string> = {
    assign: "Every new lead from the websites lands here first. Pick the sales owner — the team that matches the website language is marked ★. As soon as you assign, the lead appears in that rep's My Tasks and bell, and their response timer starts.",
    customers:
        'A lead becomes a Customer automatically the moment Accounting confirms the first payment — the same moment its Sales Order is created.',
    approvals:
        'When Sales submits a trip program, it appears here for the Sales Manager. Open it to approve or request changes.',
    orders: 'A Sales Order is created automatically when Accounting confirms the down payment.',
    confirmed:
        'When the trip dates are over, every customer payment is confirmed and every vendor is paid, Accounting closes the file. It leaves Sales Orders and is archived here with all its details.',
    payments:
        'Sales reps upload the transfer proof; you confirm it here. Confirming the down payment creates the Sales Order and sends the file to Reservation.',
};
const empty: Record<string, string> = {
    assign: 'All leads are assigned. ✓',
    customers: 'No customers yet.',
    quotations: 'No open quotations.',
    approvals: 'No quotations waiting for approval.',
    orders: 'No sales orders yet.',
    reservations: 'Nothing to book.',
    confirmed: 'No confirmed trips yet.',
    payments: 'No customer payments yet.',
};
const group = computed(() =>
    ['assign', 'customers'].includes(props.view)
        ? 'CRM & Leads'
        : ['reservations', 'confirmed'].includes(props.view)
          ? 'Operations'
          : props.view === 'payments'
            ? 'Accounting'
            : 'Sales',
);
const money = (n: number) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: 2,
    }).format(n / 100);
const date = (s: string | null) =>
    s
        ? new Date(s).toLocaleDateString('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          })
        : '—';
const action = useForm({ action: '', owner_id: 0, payment: 0 });
function assign(t: Trip, event: Event) {
    const id = Number((event.target as HTMLSelectElement).value);
    if (!id) return;
    action.owner_id = id;
    action.action = 'assign';
    action.post(update.url(t.id), { preserveScroll: true });
}
function pay(t: Trip, index: number, kind: string) {
    action.action = kind;
    action.payment = index;
    action.post(update.url(t.id), { preserveScroll: true });
}
const paymentRows = computed(() =>
    props.trips.data
        .flatMap((t) => t.payments.map((p, index) => ({ t, p, index })))
        .sort(
            (a, b) =>
                Number(b.p.status === 'uploaded') -
                    Number(a.p.status === 'uploaded') ||
                a.p.due.localeCompare(b.p.due),
        ),
);
const columns = computed(() =>
    props.view === 'quotations'
        ? ['Customer', 'Travel dates', 'Services', 'Trip price', 'Stage']
        : props.view === 'approvals'
          ? ['Customer', 'Travel dates', 'Services', 'Trip price', 'Submitted']
          : props.view === 'reservations'
            ? [
                  'Order code',
                  'Customer',
                  'Arrival',
                  'Booked',
                  'Trip price',
                  'Net cost',
              ]
            : props.view === 'confirmed'
              ? [
                    'Order code',
                    'Customer',
                    'Travel dates',
                    'Trip price',
                    ...(can('seeCost') ? ['Net cost', 'Margin'] : []),
                    'Customer paid',
                    'Closed',
                ]
              : [
                    'Order code',
                    'Customer',
                    'Travel dates',
                    'Trip price',
                    'Customer paid',
                    'Booked',
                    ...(can('seeCost') ? ['Net cost', 'Margin'] : []),
                    'Stage',
                ],
);
const today = new Date().toISOString().slice(0, 10);
</script>
<template>
    <div>
        <Head :title="titles[view]" />
        <p class="flow-muted">Dashboard / {{ group }} / {{ titles[view] }}</p>
        <div class="sales-heading">
            <h1>{{ titles[view] }}</h1>
            <FlowGuide />
        </div>
        <div v-if="descriptions[view]" class="flow-info">
            {{ descriptions[view] }}
        </div>
        <section
            v-if="view === 'assign' && can('trips.leads.create')"
            class="flow-card"
        >
            <h2>
                Add a lead manually<span class="hint"
                    >phone calls, WhatsApp, referrals… — it is counted as
                    “Manual” in the analytics</span
                >
            </h2>
            <form
                class="flow-body flow-form"
                @submit.prevent="manual.post(store.url())"
            >
                <label>Full name<input v-model="manual.name" required /></label
                ><label>Phone<input v-model="manual.phone" required /></label
                ><label
                    >Email<input
                        v-model="manual.email"
                        type="email"
                        required /></label
                ><label>Country<input v-model="manual.country" /></label
                ><label
                    >Language<select v-model="manual.language">
                        <option
                            v-for="l in [
                                'English',
                                'Spanish',
                                'Italian',
                                'French',
                            ]"
                            :key="l"
                        >
                            {{ l }}
                        </option>
                    </select></label
                ><label
                    >How did the lead come?<select v-model="manual.source">
                        <option
                            v-for="s in [
                                'Phone call',
                                'WhatsApp',
                                'Referral',
                                'Walk-in',
                                'Email',
                                'Trade fair',
                                'Other',
                            ]"
                            :key="s"
                        >
                            {{ s }}
                        </option>
                    </select></label
                ><label
                    >Trip interest<input
                        v-model="manual.interest"
                        placeholder="e.g. Cairo & Nile cruise" /></label
                ><label
                    >Adults<input
                        v-model.number="manual.adults"
                        type="number"
                        min="1"
                        required /></label
                ><label
                    >Arrival<input
                        v-model="manual.arrival"
                        type="date"
                        required /></label
                ><label
                    >Departure<input
                        v-model="manual.departure"
                        type="date"
                        :min="manual.arrival"
                        required /></label
                ><button
                    class="flow-button primary"
                    :disabled="manual.processing"
                >
                    Add lead
                </button>
                <p v-for="(e, k) in manual.errors" :key="k" class="flow-error">
                    {{ e }}
                </p>
            </form>
        </section>
        <section class="flow-card">
            <h2 v-if="view === 'assign'">
                Waiting for assignment<span class="hint"
                    >{{ trips.total }} lead(s)</span
                >
            </h2>
            <div class="flow-scroll">
                <table class="flow-table">
                    <template v-if="view === 'assign'"
                        ><thead>
                            <tr>
                                <th>Lead</th>
                                <th>Website / source</th>
                                <th>Language</th>
                                <th>Trip</th>
                                <th>Travelers</th>
                                <th>Received</th>
                                <th>Assign to sales owner</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in trips.data" :key="t.id">
                                <td>
                                    <Link
                                        :href="show(t.id)"
                                        class="queue-link"
                                        >{{ t.name }}</Link
                                    ><small
                                        >{{ t.phone }} · {{ t.email }}</small
                                    >
                                </td>
                                <td>
                                    {{ t.website }}<small>{{ t.source }}</small>
                                </td>
                                <td>
                                    {{ t.language
                                    }}<small>{{ t.country }}</small>
                                </td>
                                <td>
                                    {{ t.interest || t.destination
                                    }}<small
                                        >{{ date(t.arrival) }} →
                                        {{ date(t.departure) }}</small
                                    >
                                </td>
                                <td>
                                    {{ t.adults }} adults ·
                                    {{ t.children }} children
                                </td>
                                <td>{{ date(t.created_at) }}</td>
                                <td>
                                    <select
                                        :disabled="
                                            action.processing ||
                                            !can('trips.assign.assign')
                                        "
                                        aria-label="Assign to sales owner"
                                        @change="assign(t, $event)"
                                    >
                                        <option value="">
                                            Choose sales owner…
                                        </option>
                                        <option
                                            v-for="r in reps"
                                            :key="r.id"
                                            :value="r.id"
                                        >
                                            {{
                                                r.team
                                                    ?.toLowerCase()
                                                    .includes(
                                                        t.language.toLowerCase(),
                                                    )
                                                    ? '★ '
                                                    : ''
                                            }}{{ r.name }} ·
                                            {{ r.team || 'Sales' }}
                                        </option>
                                    </select>
                                </td>
                            </tr>
                        </tbody></template
                    >
                    <template v-else-if="view === 'customers'"
                        ><thead>
                            <tr>
                                <th>Customer</th>
                                <th>Contact</th>
                                <th>Country / Lang</th>
                                <th>Owner</th>
                                <th>Customer since</th>
                                <th>Sales order</th>
                                <th class="n">Trip value</th>
                                <th class="n">Paid</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in trips.data" :key="t.id">
                                <td>
                                    <b>{{ t.name }}</b
                                    ><small
                                        ><span class="sales-badge stage-won">{{
                                            t.customer_code
                                        }}</span></small
                                    >
                                </td>
                                <td>
                                    {{ t.phone }}<small>{{ t.email }}</small>
                                </td>
                                <td>
                                    {{ t.country
                                    }}<small>{{ t.language }}</small>
                                </td>
                                <td>
                                    {{ t.owner?.name
                                    }}<small>{{ t.owner?.team }}</small>
                                </td>
                                <td>{{ date(t.customer_since) }}</td>
                                <td>
                                    <b class="queue-link">{{ t.order_code }}</b
                                    ><small
                                        ><FlowStage :stage="t.stage"
                                    /></small>
                                </td>
                                <td class="n">{{ money(t.price_cents) }}</td>
                                <td class="n">{{ money(t.received_cents) }}</td>
                                <td>
                                    <Link :href="show(t.id)" class="flow-button"
                                        >Open</Link
                                    >
                                </td>
                            </tr>
                        </tbody></template
                    >
                    <template v-else-if="view === 'payments'"
                        ><thead>
                            <tr>
                                <th>Customer</th>
                                <th>File / Order</th>
                                <th>Batch</th>
                                <th class="n">Amount</th>
                                <th>Due date</th>
                                <th>Proof</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="{ t, p, index } in paymentRows"
                                :key="`${t.id}-${index}`"
                            >
                                <td>
                                    <Link
                                        :href="show(t.id)"
                                        class="queue-link"
                                        >{{ t.name }}</Link
                                    ><small>{{ t.owner?.name }}</small>
                                </td>
                                <td>{{ t.order_code || `L-${t.id}` }}</td>
                                <td>{{ p.label }}</td>
                                <td class="n">{{ money(p.amount_cents) }}</td>
                                <td>
                                    {{ date(p.due)
                                    }}<small
                                        v-if="
                                            p.status !== 'confirmed' &&
                                            p.due < today
                                        "
                                        class="flow-error"
                                        >overdue</small
                                    >
                                </td>
                                <td>
                                    <a
                                        v-if="p.has_proof"
                                        :href="
                                            proof.url({
                                                trip: t.id,
                                                payment: index,
                                            })
                                        "
                                        class="queue-link"
                                        >📎 View proof</a
                                    ><span v-else>—</span>
                                </td>
                                <td>
                                    <span
                                        class="sales-badge"
                                        :class="
                                            p.status === 'confirmed'
                                                ? 'stage-won'
                                                : p.status === 'uploaded'
                                                  ? 'stage-blue'
                                                  : 'stage-amber'
                                        "
                                        >{{
                                            p.status === 'confirmed'
                                                ? 'Paid'
                                                : p.status === 'uploaded'
                                                  ? 'Waiting accounting'
                                                  : p.due < today
                                                    ? 'Overdue'
                                                    : 'Due'
                                        }}</span
                                    >
                                </td>
                                <td>
                                    <template
                                        v-if="
                                            can('trips.payments.confirm') &&
                                            p.status !== 'confirmed'
                                        "
                                        ><button
                                            class="flow-button"
                                            :disabled="action.processing"
                                            @click="pay(t, index, 'confirm')"
                                        >
                                            ✓ Done
                                        </button> <button
                                            v-if="p.status === 'uploaded'"
                                            class="flow-button"
                                            :disabled="action.processing"
                                            @click="pay(t, index, 'reject')"
                                        >
                                            Reject
                                        </button></template
                                    ><span v-else-if="p.status === 'confirmed'"
                                        >✓ Done</span
                                    >
                                </td>
                            </tr>
                        </tbody></template
                    >
                    <template v-else
                        ><thead>
                            <tr>
                                <th v-for="c in columns" :key="c">{{ c }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in trips.data" :key="t.id">
                                <td
                                    v-for="c in columns"
                                    :key="c"
                                    :class="{
                                        n: [
                                            'Trip price',
                                            'Net cost',
                                            'Margin',
                                        ].includes(c),
                                    }"
                                >
                                    <template v-if="c === 'Customer'"
                                        ><b>{{ t.name }}</b
                                        ><small
                                            >L-{{ t.id }} ·
                                            {{
                                                t.owner?.name || 'Unassigned'
                                            }}</small
                                        ></template
                                    ><template v-else-if="c === 'Travel dates'"
                                        >{{ date(t.arrival) }} →
                                        {{ date(t.departure) }}</template
                                    ><template v-else-if="c === 'Order code'"
                                        ><b class="queue-link">{{
                                            t.order_code
                                        }}</b></template
                                    ><template v-else-if="c === 'Trip price'">{{
                                        money(t.price_cents)
                                    }}</template
                                    ><template v-else-if="c === 'Net cost'">{{
                                        money(t.cost_cents || 0)
                                    }}</template
                                    ><template v-else-if="c === 'Margin'">{{
                                        t.price_cents && t.cost_cents
                                            ? (
                                                  ((t.price_cents -
                                                      t.cost_cents) /
                                                      t.price_cents) *
                                                  100
                                              ).toFixed(1) + '%'
                                            : '—'
                                    }}</template
                                    ><template v-else-if="c === 'Services'">{{
                                        t.services
                                    }}</template
                                    ><template v-else-if="c === 'Booked'"
                                        >{{ t.booked }} /
                                        {{ t.services }} services</template
                                    ><template v-else-if="c === 'Customer paid'"
                                        >{{ money(t.received_cents) }} /
                                        {{ money(t.price_cents) }}</template
                                    ><FlowStage
                                        v-else-if="c === 'Stage'"
                                        :stage="t.stage"
                                    /><template v-else-if="c === 'Arrival'">{{
                                        date(t.arrival)
                                    }}</template
                                    ><template v-else>{{
                                        date(t.last_activity)
                                    }}</template>
                                </td>
                                <td>
                                    <Link :href="show(t.id)" class="flow-button"
                                        >Open</Link
                                    >
                                </td>
                            </tr>
                        </tbody></template
                    >
                    <tbody v-if="!trips.data.length">
                        <tr>
                            <td colspan="12" class="flow-empty">
                                {{ empty[view] }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="trips.links.length > 3" class="flow-body sales-heading">
                <Link
                    v-for="(l, i) in trips.links.filter((l) => l.url)"
                    :key="i"
                    :href="l.url!"
                    class="flow-button"
                    :class="{ primary: l.active }"
                    >{{
                        l.label
                            .replaceAll('&laquo;', '‹')
                            .replaceAll('&raquo;', '›')
                    }}</Link
                >
            </div>
        </section>
        <section v-if="view === 'assign' && recent.length" class="flow-card">
            <h2>Recently assigned</h2>
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Lead</th>
                            <th>Sales owner</th>
                            <th>Stage</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in recent" :key="t.id">
                            <td><b>{{ t.name }}</b></td>
                            <td>
                                {{ t.owner?.name
                                }}<small>{{ t.owner?.team }}</small>
                            </td>
                            <td><FlowStage :stage="t.stage" /></td>
                            <td>
                                <Link :href="show(t.id)" class="flow-button"
                                    >Open</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
<style scoped>
small {
    display: block;
    color: #6b7280;
    font-size: 11px;
    margin-top: 3px;
}
.queue-link {
    color: #9f1820;
    font-weight: 600;
}
.n {
    text-align: right;
    white-space: nowrap;
}
.flow-table td {
    font-size: 12px;
}
.flow-info {
    margin-bottom: 14px;
}
</style>
