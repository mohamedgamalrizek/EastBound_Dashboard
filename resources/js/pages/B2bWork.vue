<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { decision } from '@/routes/b2b';
import BookingDocument, {
    type BookingDocumentData,
} from '@/components/BookingDocument.vue';
import FlowGuide from '@/components/FlowGuide.vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import { money } from '@/lib/accounting';
import { b2bDate, daysUntil } from '@/lib/b2b';
import { dateAfter } from '@/lib/tripProgram';
import B2bSalesReview from '@/components/B2bSalesReview.vue';
type Booking = BookingDocumentData & {
    id: number;
    user: { id: number; name: string; payment_terms?: string };
    owner?: { name: string } | null;
    available_credit_cents?: number;
    snapshot: {
        title: string;
        destination: string;
        nights: number;
        supplements?: string[];
    };
    check_in: string;
    adults: number;
    children: number;
    notes: string;
    status: string;
    total_cents: number;
    invoice_code: string | null;
    paid_at: string | null;
    owner_id: number | null;
    sales_approved_by: string | null;
    sales_approved_at: string | null;
    reservation_by: string | null;
    reservation_note: string | null;
    reservation_at: string | null;
    reason: string | null;
    created_at: string;
    pay_due: string | null;
};
const props = defineProps<{
    view: string;
    today: string;
    bookings: Booking[];
    salesPeople: { id: number; name: string }[];
}>();
const page = usePage();
const can = (key: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(key);
const canAssign = computed(() => can('b2b.overview.assign'));
const canConfirm = computed(
    () => can('b2b.reservation.confirm') || can('b2b.reservation.reject'),
);
const tab = ref(props.view === 'reservation' ? 'Reservation' : 'All'),
    query = ref(''),
    owner = ref('All');
const title = computed(() =>
    props.view === 'reservation' ? 'B2B Reservation check' : 'B2B Overview',
);
const stage = (b: Booking) =>
    b.status === 'Pending'
        ? 'New request'
        : b.status === 'Reservation'
          ? 'With Reservation'
          : b.status === 'Rejected'
            ? 'Rejected'
            : b.paid_at
              ? 'Paid'
              : 'Awaiting payment';
const partner = ref<number | ''>('');
const partnerOptions = computed(() => [
    ...new Map(
        props.bookings.map((booking) => [booking.user.id, booking.user.name]),
    ).entries(),
]);
const partnerRows = computed(() =>
    props.bookings.filter(
        (booking) => partner.value === '' || booking.user.id === partner.value,
    ),
);
const tabs = computed(() =>
    props.view === 'reservation'
        ? [
              {
                  key: 'Reservation',
                  label: 'To check',
                  count: props.bookings.filter(
                      (b) => b.status === 'Reservation',
                  ).length,
              },
              { key: 'Done', label: 'Checked', count: null },
          ]
        : [
              'All',
              'New request',
              'With Reservation',
              'Awaiting payment',
              'Paid',
              'Rejected',
          ].map((key) => ({
              key,
              label: key,
              count:
                  key === 'All'
                      ? null
                      : partnerRows.value.filter((b) => stage(b) === key)
                            .length,
          })),
);
const stats = computed(() => [
    {
        label: 'New requests',
        count: partnerRows.value.filter((b) => stage(b) === 'New request')
            .length,
        detail: 'waiting for Sales B2B',
        tone: 'amber',
    },
    {
        label: 'With Reservation',
        count: partnerRows.value.filter((b) => stage(b) === 'With Reservation')
            .length,
        detail: 'checking availability',
        tone: 'purple',
    },
    {
        label: 'Awaiting payment',
        count: partnerRows.value.filter((b) => stage(b) === 'Awaiting payment')
            .length,
        detail: `${money(partnerRows.value.filter((b) => b.status === 'Approved').reduce((sum, b) => sum + b.remaining_cents, 0))} to collect`,
        tone: 'blue',
    },
    {
        label: 'Paid',
        count: partnerRows.value.filter((b) => stage(b) === 'Paid').length,
        detail: `${money(partnerRows.value.filter((b) => b.status === 'Approved').reduce((sum, b) => sum + b.received_cents, 0))} collected`,
        tone: 'green',
    },
]);
const visible = computed(() =>
    partnerRows.value
        .filter(
            (b) =>
                (props.view === 'reservation'
                    ? tab.value === 'Reservation'
                        ? b.status === 'Reservation'
                        : b.status === 'Approved' ||
                          (b.status === 'Rejected' && !!b.reservation_at)
                    : tab.value === 'All' || stage(b) === tab.value) &&
                (owner.value === 'All' || b.owner_id === Number(owner.value)) &&
                `B2B-${b.id} ${b.user.name} ${b.snapshot.title}`
                    .toLowerCase()
                    .includes(query.value.trim().toLowerCase()),
        )
        .sort((a, b) =>
            props.view === 'reservation'
                ? a.check_in.localeCompare(b.check_in)
                : b.id - a.id,
        ),
);
watch(
    () => props.view,
    () => {
        tab.value = props.view === 'reservation' ? 'Reservation' : 'All';
        query.value = '';
        owner.value = 'All';
        partner.value = '';
    },
);
const roleFor = (booking: Booking) => {
    if (booking.status === 'Pending') return 'Sales B2B';
    if (booking.status === 'Reservation') return 'Reservation';
    if (booking.status === 'Approved' && !booking.paid_at) return 'Accounting';
    return '';
};
const nextAction = (booking: Booking) => {
    if (booking.status === 'Pending')
        return booking.tailor_made
            ? 'Price the trip & approve'
            : 'Review & approve';
    if (booking.status === 'Reservation') return 'Check availability & confirm';
    if (booking.status === 'Rejected') return booking.reason || 'Closed';
    if (booking.paid_at) return 'Completed — paid in full';
    return `Collect ${money(booking.remaining_cents)} by ${b2bDate(booking.pay_due)}`;
};
const tones: Record<string, string> = {
    'New request': 'amber',
    'With Reservation': 'purple',
    'Awaiting payment': 'blue',
    Paid: 'green',
    Rejected: 'red',
};
const notes = ref<Record<number, string>>({});
const form = useForm({ action: 'confirm', reservation_note: '', owner_id: 0 });
function act(b: Booking, action: string) {
    form.action = action;
    form.reservation_note = notes.value[b.id] || '';
    form.post(decision.url(b.id), { preserveScroll: true });
}
function assign(b: Booking, e: Event) {
    form.owner_id = Number((e.target as HTMLSelectElement).value);
    act(b, 'assign');
}
const selected = ref<Booking | null>(null),
    documentMode = ref<'details' | 'letter' | 'invoice'>('details');
const reviewing = ref(false);
function open(b: Booking, mode: 'details' | 'letter' | 'invoice' = 'details') {
    selected.value = b;
    documentMode.value = mode;
    reviewing.value = false;
}
</script>
<template>
    <div>
        <Head :title="title" />
        <p class="flow-muted">Dashboard / B2B / {{ title }}</p>
        <div class="sales-heading">
            <div>
                <h1>{{ title }}</h1>
                <p v-if="view === 'overview'" class="flow-muted">
                    Every B2B request in one place — where it is now, who is
                    working on it, who approved it, and its invoice.
                </p>
            </div>
            <div class="filters">
                <select
                    v-if="view === 'overview'"
                    v-model="partner"
                    aria-label="Filter by B2B partner"
                >
                    <option value="">All partners</option>
                    <option
                        v-for="[id, name] in partnerOptions"
                        :key="id"
                        :value="id"
                    >
                        {{ name }}
                    </option>
                </select>
                <FlowGuide workflow="b2b" />
            </div>
        </div>
        <div v-if="view === 'reservation'" class="flow-info">
            B2B bookings confirmed by Sales B2B come here first. Check that the
            hotels and services are available, write what you booked, then
            confirm. Confirming sends the booking to Accounting and gives the
            partner its confirmation letter (PDF).
        </div>
        <div v-if="view === 'overview'" class="work-kpis">
            <article v-for="stat in stats" :key="stat.label">
                <small>{{ stat.label }}</small
                ><b :class="'metric-' + stat.tone">{{ stat.count }}</b
                ><small>{{ stat.detail }}</small>
            </article>
        </div>
        <section v-if="view === 'overview'" class="flow-card">
            <div class="flow-body filters">
                <button
                    v-for="item in tabs"
                    :key="item.key"
                    type="button"
                    class="flow-button"
                    :class="{ primary: tab === item.key }"
                    @click="tab = item.key"
                >
                    {{ item.label
                    }}<template v-if="item.count !== null">
                        ({{ item.count }})</template
                    >
                </button>
                <select v-model="owner" aria-label="Filter by sales owner">
                    <option value="All">All sales owners</option>
                    <option
                        v-for="person in salesPeople"
                        :key="person.id"
                        :value="person.id"
                    >
                        {{ person.name }}
                    </option>
                </select>
                <input
                    v-model="query"
                    placeholder="Search ref, agency, program…"
                    aria-label="Search bookings"
                />
            </div>
        </section>
        <div v-else class="filters">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                class="flow-button"
                :class="{ primary: tab === item.key }"
                @click="tab = item.key"
            >
                {{ item.label
                }}<template v-if="item.count !== null">
                    ({{ item.count }})</template
                >
            </button>
        </div>
        <section class="flow-card">
            <FlowDataTable
                :headers="
                    view === 'reservation'
                        ? [
                              'Ref',
                              'Agency',
                              'Program',
                              'Dates',
                              'Travelers',
                              'Requests',
                              'What you booked · action',
                          ]
                        : [
                              'Ref',
                              'Agency',
                              'Program',
                              'Check-in · pax',
                              'Stage · now with',
                              'Sales owner',
                              'Approvals',
                              'Invoice',
                              'Actions',
                          ]
                "
                :empty="!visible.length"
                message="Nothing here."
                ><tr v-for="b in visible" :key="b.id">
                    <td>
                        <b>B2B-{{ b.id }}</b
                        ><small>sent {{ b.created_at.slice(0, 10) }}</small>
                    </td>
                    <td>
                        <b>{{ b.user.name }}</b>
                        <div v-if="view === 'overview'">
                            <span
                                class="sales-badge"
                                :class="
                                    b.user.payment_terms === 'Credit'
                                        ? 'stage-blue'
                                        : 'stage-gray'
                                "
                                >{{ b.user.payment_terms || 'Cash' }}</span
                            >
                            <small v-if="b.user.payment_terms === 'Credit'"
                                >{{
                                    money(b.available_credit_cents ?? 0)
                                }}
                                left</small
                            >
                        </div>
                    </td>
                    <td>
                        {{ b.snapshot.title }}
                        <span
                            v-if="b.tailor_made"
                            class="sales-badge stage-purple"
                            >Tailor-made</span
                        >
                        <small
                            >{{ b.snapshot.destination }} ·
                            {{ b.snapshot.nights }} nights</small
                        >
                    </td>
                    <td>
                        {{ b2bDate(b.check_in) }}
                        <template v-if="view === 'reservation'">
                            →<br />{{
                                b2bDate(
                                    dateAfter(b.check_in, b.snapshot.nights),
                                )
                            }}</template
                        >
                        <small
                            >in {{ daysUntil(b.check_in, today) }} days</small
                        >
                        <small v-if="view === 'overview'"
                            >{{ b.adults }} ad<template v-if="b.children">
                                · {{ b.children }} ch</template
                            ></small
                        >
                    </td>
                    <template v-if="view === 'reservation'">
                        <td>
                            {{ b.adults }} adults · {{ b.children }} children
                            <small v-if="b.singles"
                                >single × {{ b.singles }}</small
                            >
                            <button
                                type="button"
                                class="text-action"
                                @click="open(b)"
                            >
                                Details
                            </button>
                        </td>
                        <td>
                            <template v-if="b.tailor_made"
                                >{{ b.tailor_made.hotel
                                }}<small>{{
                                    b.tailor_made.services.join(', ')
                                }}</small></template
                            >
                            <div v-if="b.snapshot.supplements?.length">
                                {{ b.snapshot.supplements.join(', ') }}
                            </div>
                            <small v-if="b.notes">{{ b.notes }}</small>
                        </td>
                        <td>
                            <template
                                v-if="b.status === 'Reservation' && canConfirm"
                            >
                                <textarea
                                    v-model="notes[b.id]"
                                    rows="2"
                                    placeholder="Hotels booked, confirmation numbers…"
                                />
                                <div class="filters">
                                    <button
                                        v-if="can('b2b.reservation.confirm')"
                                        class="flow-button confirm-button"
                                        :disabled="form.processing"
                                        @click="act(b, 'confirm')"
                                    >
                                        ✓ Available — confirm</button
                                    ><button
                                        v-if="can('b2b.reservation.reject')"
                                        class="flow-button"
                                        :disabled="form.processing"
                                        @click="act(b, 'unavailable')"
                                    >
                                        Not available
                                    </button>
                                </div></template
                            ><template v-else
                                ><b>{{ b.status }}</b
                                ><small>{{ b.reservation_by }}</small
                                >{{ b.reservation_note
                                }}<button
                                    v-if="b.status === 'Approved'"
                                    class="flow-button"
                                    @click="open(b, 'letter')"
                                >
                                    Confirmation letter (PDF)
                                </button></template
                            >
                        </td></template
                    ><template v-else
                        ><td>
                            <span
                                class="sales-badge"
                                :class="'stage-' + tones[stage(b)]"
                                >{{
                                    b.received_cents &&
                                    stage(b) === 'Awaiting payment'
                                        ? 'Part paid'
                                        : stage(b)
                                }}</span
                            >
                            <div v-if="roleFor(b)">
                                <b v-if="b.status === 'Pending'"
                                    >{{ b.owner?.name || '—' }} · </b
                                >{{ roleFor(b) }}
                            </div>
                            <small>{{ nextAction(b) }}</small>
                        </td>
                        <td>
                            <select
                                v-if="
                                    canAssign &&
                                    ['Pending', 'Reservation'].includes(
                                        b.status,
                                    )
                                "
                                :value="b.owner_id || ''"
                                :disabled="form.processing"
                                @change="assign(b, $event)"
                            >
                                <option value="">Unassigned</option>
                                <option
                                    v-for="p in salesPeople"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.name }}
                                </option></select
                            ><span v-else>{{ b.owner?.name || '—' }}</span>
                        </td>
                        <td>
                            Sales: {{ b.sales_approved_by || '—'
                            }}<small
                                >Reservation:
                                {{ b.reservation_by || '—' }}</small
                            >
                        </td>
                        <td>
                            <template v-if="b.invoice_code">
                                <b>{{ b.invoice_code }}</b>
                                <small
                                    >{{ money(b.total_cents) }} · paid
                                    {{ money(b.received_cents) }}</small
                                >
                                <small v-if="b.remaining_cents"
                                    >{{ money(b.remaining_cents) }} left</small
                                >
                            </template>
                            <template v-else>
                                {{
                                    b.total_cents
                                        ? money(b.total_cents)
                                        : 'To be priced'
                                }}
                                <small>No invoice yet</small>
                            </template>
                        </td>
                        <td>
                            <div class="overview-actions">
                                <button class="flow-button" @click="open(b)">
                                    Details</button
                                ><button
                                    v-if="
                                        b.status === 'Pending' &&
                                        (can('b2b.bookings.approve') ||
                                            can('b2b.bookings.reject'))
                                    "
                                    type="button"
                                    class="flow-button primary"
                                    @click="
                                        open(b);
                                        reviewing = true;
                                    "
                                >
                                    Review</button
                                ><button
                                    v-if="b.invoice_code"
                                    class="flow-button"
                                    @click="open(b, 'invoice')"
                                >
                                    Invoice</button
                                ><button
                                    v-if="b.status === 'Approved'"
                                    class="flow-button"
                                    @click="open(b, 'letter')"
                                >
                                    Letter (PDF)
                                </button>
                            </div>
                        </td></template
                    >
                </tr></FlowDataTable
            >
        </section>
        <p v-for="(e, k) in form.errors" :key="k" class="flow-error">{{ e }}</p>
        <BookingDocument
            v-if="selected"
            :booking="selected"
            :mode="documentMode"
            @close="selected = null"
        >
            <template v-if="reviewing" #after>
                <h3>Approve this request</h3>
                <B2bSalesReview
                    :booking-id="selected.id"
                    :check-in="selected.check_in"
                    :today="today"
                    :tailor-made="!!selected.tailor_made"
                    @saved="selected = null"
                />
            </template>
        </BookingDocument>
    </div>
</template>
<style scoped>
.sales-heading h1,
.sales-heading .filters {
    margin: 0;
}
.overview-actions {
    display: grid;
    gap: 6px;
    min-width: 110px;
}
.overview-actions .flow-button {
    justify-content: center;
}
.flow-button.confirm-button {
    background: #166534;
    border-color: #166534;
    color: white;
}
.filters {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin: 16px 0;
}
.filters input {
    max-width: 280px;
}
.filters select {
    width: auto;
}
.work-kpis {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin: 16px 0;
}
.work-kpis article {
    padding: 18px;
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
}
.work-kpis b {
    display: block;
    font-size: 26px;
}
.metric-amber {
    color: #92400e;
}
.metric-purple {
    color: #5b21b6;
}
.metric-blue {
    color: #1d4ed8;
}
.metric-green {
    color: #166534;
}
.text-action {
    color: #9f1820;
    font-weight: 600;
}
small {
    display: block;
    color: #6b7280;
    font-size: 11px;
}
td {
    font-size: 12px;
}
textarea {
    min-width: 240px;
}
@media (max-width: 800px) {
    .work-kpis {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
