<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { decision, index } from '@/routes/b2b';
import BookingDocument, {
    type BookingDocumentData,
} from '@/components/BookingDocument.vue';
import FlowGuide from '@/components/FlowGuide.vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import { money } from '@/lib/accounting';
type Booking = BookingDocumentData & {
    id: number;
    user: { name: string };
    snapshot: { title: string; destination: string; nights: number };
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
const visible = computed(() =>
    props.bookings.filter(
        (b) =>
            (partner.value === 'All' || b.user.name === partner.value) &&
            (props.view === 'reservation'
                ? tab.value === 'Reservation'
                    ? b.status === 'Reservation'
                    : !!b.reservation_at
                : tab.value === 'All' || stage(b) === tab.value) &&
            (owner.value === 'All' || b.owner_id === Number(owner.value)) &&
            `${b.id} ${b.user.name} ${b.snapshot.title}`
                .toLowerCase()
                .includes(query.value.toLowerCase()),
    ),
);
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
    documentMode = ref<'details' | 'letter' | 'invoice'>('details'),
    partner = ref('All');
function open(b: Booking, mode: 'details' | 'letter' | 'invoice' = 'details') {
    selected.value = b;
    documentMode.value = mode;
}
</script>
<template>
    <div>
        <Head :title="title" />
        <p class="flow-muted">Dashboard / B2B / {{ title }}</p>
        <div class="sales-heading">
            <h1>{{ title }}</h1>
            <select
                v-if="view === 'overview'"
                v-model="partner"
                aria-label="Filter by B2B partner"
            >
                <option value="All">All partners</option>
                <option
                    v-for="name in [
                        ...new Set(bookings.map((b) => b.user.name)),
                    ]"
                    :key="name"
                >
                    {{ name }}
                </option></select
            ><FlowGuide />
        </div>
        <div class="flow-info">
            {{
                view === 'reservation'
                    ? 'B2B bookings confirmed by Sales B2B come here first. Check that the hotels and services are available, write what you booked, then confirm. Confirming sends the booking to Accounting.'
                    : 'Every B2B request in one place — where it is now, who is working on it, who approved it, and its invoice.'
            }}
        </div>
        <div v-if="view === 'overview'" class="work-kpis">
            <article
                v-for="s in [
                    'New request',
                    'With Reservation',
                    'Awaiting payment',
                    'Paid',
                ]"
                :key="s"
            >
                <small>{{ s }}</small
                ><b>{{ bookings.filter((b) => stage(b) === s).length }}</b>
            </article>
        </div>
        <div class="filters">
            <button
                v-for="t in view === 'reservation'
                    ? ['Reservation', 'Done']
                    : [
                          'All',
                          'New request',
                          'With Reservation',
                          'Awaiting payment',
                          'Paid',
                          'Rejected',
                      ]"
                :key="t"
                class="flow-button"
                :class="{ primary: tab === t }"
                @click="tab = t"
            >
                {{
                    t === 'Reservation'
                        ? 'To check'
                        : t === 'Done'
                          ? 'Checked'
                          : t
                }}</button
            ><select v-if="view === 'overview'" v-model="owner">
                <option value="All">All sales owners</option>
                <option v-for="p in salesPeople" :key="p.id" :value="p.id">
                    {{ p.name }}
                </option></select
            ><input
                v-model="query"
                placeholder="Search ref, agency, program…"
            />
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
                    <td><b>{{ b.user.name }}</b></td>
                    <td>
                        {{ b.snapshot.title
                        }}<small
                            >{{ b.snapshot.destination }} ·
                            {{ b.snapshot.nights }} nights</small
                        >
                    </td>
                    <td>
                        {{ b.check_in
                        }}<small>{{ b.adults }} ad · {{ b.children }} ch</small>
                    </td>
                    <template v-if="view === 'reservation'"
                        ><td>
                            {{ b.adults }} adults · {{ b.children }} children
                            <button class="flow-button" @click="open(b)">
                                Details
                            </button>
                        </td>
                        <td>{{ b.notes || '—' }}</td>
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
                                        class="flow-button primary"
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
                            <span class="sales-badge">{{ stage(b) }}</span
                            ><small>{{
                                b.status === 'Pending'
                                    ? 'Sales B2B'
                                    : b.status === 'Reservation'
                                      ? 'Reservation'
                                      : b.paid_at
                                        ? 'Completed'
                                        : 'Accounting'
                            }}</small>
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
                            ><span v-else>{{
                                salesPeople.find((p) => p.id === b.owner_id)
                                    ?.name || '—'
                            }}</span>
                        </td>
                        <td>
                            Sales: {{ b.sales_approved_by || '—'
                            }}<small
                                >Reservation:
                                {{ b.reservation_by || '—' }}</small
                            >
                        </td>
                        <td>
                            {{ b.invoice_code || 'no invoice yet'
                            }}<small
                                >{{ money(b.total_cents) }} · paid
                                {{ money(b.received_cents)
                                }}<b v-if="b.remaining_cents"
                                    >{{ money(b.remaining_cents) }} left</b
                                ></small
                            >
                        </td>
                        <td>
                            <button class="flow-button" @click="open(b)">
                                Details</button
                            ><Link
                                v-if="b.status === 'Pending' && canAssign"
                                :href="
                                    index({
                                        query: {
                                            view: 'bookings',
                                            booking: b.id,
                                        },
                                    })
                                "
                                class="flow-button"
                                >Review</Link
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
        />
    </div>
</template>
<style scoped>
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
