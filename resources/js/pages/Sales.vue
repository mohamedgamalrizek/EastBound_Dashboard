<script setup lang="ts">
import MoveLeadToTrash from '@/components/MoveLeadToTrash.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import FlowStage from '@/components/FlowStage.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { store, show } from '@/routes/trips';
type Trip = {
    can_delete_lead: boolean;
    email: string;
    phone: string;
    country: string | null;
    website: string | null;
    source: string | null;
    language: string;
    departure: string | null;
    adults: number;
    children: number;
    customer_code: string | null;
    id: number;
    name: string;
    destination: string;
    interest: string | null;
    arrival: string | null;
    stage: string;
    price_cents: number;
    owner: { name: string; team: string | null } | null;
    order_code: string | null;
};
defineProps<{
    trips: {
        data: Trip[];
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    view: string;
}>();
const titles: Record<string, string> = {
    reservations: 'Reservations Queue',
    confirmed: 'Confirmed Trips',
    leads: 'Leads',
    lost: 'Lost Leads',
    assign: 'Assign Leads',
    quotations: 'Quotations',
    approvals: 'Pending Approval',
    orders: 'Sales Orders',
    customers: 'Customers',
    payments: 'Customer Payments',
};
const page = usePage();
const creating = ref(false);
const form = useForm({
    name: '',
    email: '',
    phone: '',
    language: 'English',
    country: '',
    website: '',
    source: '',
    destination: 'Egypt — Cairo & Luxor',
    arrival: '',
    departure: '',
    adults: 2,
    children: 0,
    price_cents: 0,
    budget_cents: 0,
    hotel_level: '5 Stars Luxury',
    interest: '',
    notes: '',
});
const duration = computed(() => {
    if (!form.arrival || !form.departure) return 'Choose arrival and departure';
    const nights = Math.round(
        (Date.parse(form.departure) - Date.parse(form.arrival)) / 86400000,
    );
    return Number.isFinite(nights) && nights > 0
        ? `${nights + 1} days / ${nights} nights`
        : 'Check the dates';
});
</script>
<template>
    <div>
        <Head :title="titles[view]" />
        <p class="flow-muted">Dashboard / {{ titles[view] }}</p>
        <div class="sales-heading">
            <h1>{{ titles[view] }}</h1>
            <button
                v-if="
                    view === 'leads' &&
                    (
                        page.props.flow as { permissions: string[] }
                    ).permissions.includes('trips.leads.create')
                "
                class="flow-button primary"
                @click="creating = !creating"
            >
                + New lead
            </button>
        </div>
        <div
            v-if="view === 'leads' && page.props.auth.user.role === 'rep'"
            class="flow-info"
        >
            Sales reps only see the leads assigned to them. The Sales Manager
            and GM see every team.
        </div>
        <section v-if="creating" class="flow-card">
            <h2>New lead</h2>
            <form class="flow-body" @submit.prevent="form.post(store.url())">
                <div class="flow-form">
                    <label>Name<input v-model="form.name" required /></label
                    ><label
                        >Email<input
                            v-model="form.email"
                            type="email"
                            required /></label
                    ><label>Phone<input v-model="form.phone" required /></label
                    ><label
                        >Language<select v-model="form.language">
                            <option>English</option>
                            <option>Spanish</option>
                            <option>Italian</option>
                            <option>French</option>
                        </select></label
                    ><label>Country<input v-model="form.country" /></label
                    ><label>Website<input v-model="form.website" /></label
                    ><label>Source<input v-model="form.source" /></label>
                </div>
                <h3 class="requirements-heading">Trip requirements</h3>
                <div class="lead-requirements">
                    <label
                        >Destination<select v-model="form.destination" required>
                            <option>Egypt — Cairo &amp; Luxor</option>
                            <option>Jordan — Amman &amp; Petra</option>
                            <option>Egypt + Jordan (combined)</option>
                            <option>Saudi — AlUla &amp; Riyadh</option>
                        </select></label
                    >
                    <label
                        >Arrival<input
                            v-model="form.arrival"
                            type="date"
                            required
                    /></label>
                    <label
                        >Departure<input
                            v-model="form.departure"
                            type="date"
                            :min="form.arrival"
                            required
                    /></label>
                    <label
                        >Duration (auto)<output
                            class="lead-auto"
                            aria-live="polite"
                            >{{ duration }}</output
                        ></label
                    >
                    <fieldset class="lead-travelers">
                        <legend>Travelers</legend>
                        <div class="traveler-inputs">
                            <label
                                >Adults<input
                                    v-model.number="form.adults"
                                    type="number"
                                    min="1"
                                    max="1000"
                                    required
                            /></label>
                            <label
                                >Children<input
                                    v-model.number="form.children"
                                    type="number"
                                    min="0"
                                    max="1000"
                                    required
                            /></label>
                        </div>
                        <span class="flow-muted" aria-live="polite"
                            >{{ form.adults || 0 }} adults ·
                            {{ form.children || 0 }} children</span
                        >
                    </fieldset>
                    <label
                        >Trip price — what the client pays
                        <input
                            type="number"
                            min="0"
                            max="1000000000"
                            step="0.01"
                            :value="form.price_cents / 100"
                            @input="
                                form.price_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                        />
                        <span class="flow-muted">USD · total trip price</span>
                    </label>
                    <label
                        >Client budget
                        <input
                            type="number"
                            min="0"
                            max="1000000000"
                            step="0.01"
                            :value="form.budget_cents / 100"
                            @input="
                                form.budget_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                        />
                        <span class="flow-muted">USD</span>
                    </label>
                    <label
                        >Hotel level<select v-model="form.hotel_level">
                            <option>5 Stars Luxury</option>
                            <option>4 Stars Superior</option>
                            <option>Boutique / Nile Cruise</option>
                        </select></label
                    >
                    <label
                        >Interest<input v-model="form.interest" maxlength="255"
                    /></label>
                    <label class="lead-notes"
                        >Trip notes &amp; preferences
                        <textarea
                            v-model="form.notes"
                            rows="3"
                            maxlength="10000"
                            placeholder="e.g. honeymoon, wheelchair, early check-in"
                        />
                    </label>
                </div>
                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <button
                    class="flow-button primary"
                    :disabled="form.processing"
                    style="margin-top: 16px"
                >
                    Create lead
                </button>
            </form>
        </section>
        <section class="flow-card">
            <h2>
                {{
                    view === 'leads'
                        ? 'All Leads'
                        : view === 'assign'
                          ? 'Waiting for assignment'
                          : titles[view]
                }}<span class="hint">{{ trips.total }} results</span>
            </h2>
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Contact</th>
                            <th>Interest</th>
                            <th>Source</th>
                            <th>Lang / Country</th>
                            <th>Dates</th>
                            <th>Travelers</th>
                            <th class="n">Selling</th>
                            <th>Stage</th>
                            <th>Owner</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trip in trips.data" :key="trip.id">
                            <td>
                                <Link :href="show(trip.id)" class="lead-link">{{
                                    trip.name
                                }}</Link>
                                <div class="flow-muted">{{ trip.phone }}</div>
                                <div class="flow-muted">{{ trip.email }}</div>
                            </td>
                            <td>{{ trip.interest || trip.destination }}</td>
                            <td>
                                Website
                                <div class="lead-link">
                                    {{ trip.website || '—' }}
                                </div>
                                <div class="flow-muted">
                                    {{ trip.source || '—' }}
                                </div>
                            </td>
                            <td>
                                {{ trip.language }}
                                <div class="flow-muted">
                                    {{ trip.country || '—' }}
                                </div>
                            </td>
                            <td>
                                {{ trip.arrival || '—' }} →
                                {{ trip.departure || '—' }}
                                <div
                                    v-if="trip.arrival && trip.departure"
                                    class="flow-muted"
                                >
                                    Nights:
                                    {{
                                        Math.round(
                                            (Date.parse(trip.departure) -
                                                Date.parse(trip.arrival)) /
                                                86400000,
                                        )
                                    }}
                                </div>
                            </td>
                            <td>
                                Adults: {{ trip.adults }}
                                <div class="flow-muted">
                                    Children: {{ trip.children }}
                                </div>
                            </td>
                            <td class="n">
                                {{
                                    trip.price_cents
                                        ? '$' +
                                          (
                                              trip.price_cents / 100
                                          ).toLocaleString()
                                        : '—'
                                }}
                            </td>
                            <td>
                                <template v-if="trip.stage === 'completed'"
                                    ><span class="sales-badge stage-won"
                                        >Won</span
                                    > <span class="sales-badge stage-green"
                                        >Customer</span
                                    ></template
                                ><FlowStage v-else :stage="trip.stage" />
                            </td>
                            <td>
                                {{ trip.owner?.name || 'Unassigned' }}
                                <div class="flow-muted">
                                    {{ trip.owner?.team }}
                                </div>
                            </td>
                            <td>
                                <Link :href="show(trip.id)" class="flow-button"
                                    >Open file</Link
                                >
                                <MoveLeadToTrash v-if="trip.can_delete_lead" :lead-id="trip.id" />
                            </td>
                        </tr>
                        <tr v-if="!trips.data.length">
                            <td colspan="10" class="flow-empty">
                                No leads yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flow-body sales-heading">
                <template v-for="(link, i) in trips.links" :key="i"
                    ><Link
                        v-if="link.url"
                        :href="link.url"
                        class="flow-button"
                        :class="{ primary: link.active }"
                        >{{
                            link.label
                                .replaceAll('&laquo;', '‹')
                                .replaceAll('&raquo;', '›')
                        }}</Link
                    ></template
                >
            </div>
        </section>
    </div>
</template>

<style scoped>
.requirements-heading {
    margin: 24px 0 16px;
    font-weight: 600;
}
.lead-requirements {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}
.lead-requirements label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 12px;
    color: #64748b;
}
.lead-auto {
    padding: 10px 12px;
    border-radius: 8px;
    background: #f8fafc;
    color: #334155;
}
.lead-travelers {
    min-width: 0;
}
.lead-travelers legend {
    font-size: 12px;
    color: #64748b;
    margin-bottom: 6px;
}
.traveler-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 6px;
}
.lead-notes {
    grid-column: 1 / -1;
}
@media (max-width: 1000px) {
    .lead-requirements {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    .lead-requirements {
        grid-template-columns: 1fr;
    }
}

.lead-link {
    color: #9f1820;
    font-weight: 600;
}
.n {
    text-align: right;
    white-space: nowrap;
}
.flow-table td {
    font-size: 12px;
    vertical-align: middle;
}
</style>
