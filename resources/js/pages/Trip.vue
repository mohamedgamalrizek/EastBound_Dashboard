<script setup lang="ts">
import CompanyDocumentHeader from '@/components/CompanyDocumentHeader.vue';
import CompanyDocumentFooter from '@/components/CompanyDocumentFooter.vue';
import { copyTripProgram } from '@/lib/tripProgram';
import TripTravelers from '@/components/TripTravelers.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import FlowStage from '@/components/FlowStage.vue';
import { Head, useForm, usePage, Link } from '@inertiajs/vue3';
import { computed, watch, ref, onMounted, onUnmounted } from 'vue';
import { index, update, proof } from '@/routes/trips';
type Line = {
    status?: string;
    vendor?: string;
    cost_cents?: number;
    confirmation?: string;
    bill_code?: string;
    installments?: {
        amount_cents: number;
        due: string;
        paid: boolean;
        paid_at?: string;
    }[];
    kind: string;
    city: string;
    name: string;
    date: string;
    end: string;
    rooms: string;
    pax: number;
    note: string;
};
type Payment = {
    label: string;
    amount_cents: number;
    due: string;
    status: string;
    has_proof?: boolean;
};
type Trip = {
    sla_seconds: number | null;
    travelers: {
        id: string | null;
        name: string;
        relation: string;
        age: number;
        phone: string;
        nationality: string;
        passport_number: string;
        passport_expiry: string;
        notes: string;
        status?: string;
        has_passport?: boolean;
        passport_name?: string;
    }[];
    country: string | null;
    website: string | null;
    source: string | null;
    language: string;
    budget_cents: number;
    budget_label?: string | null;
    source_created_at?: string | null;
    hotel_level: string;
    id: number;
    name: string;
    email: string;
    phone: string;
    destination: string;
    interest: string | null;
    arrival: string;
    departure: string;
    adults: number;
    children: number;
    stage: string;
    owner_id: number | null;
    owner: { name: string; team: string | null } | null;
    price_cents: number;
    program: Line[] | null;
    payments: Payment[] | null;
    notes: string | null;
    manager_note: string | null;
    order_code: string | null;
    invoice_code: string | null;
    customer_code: string | null;
    history: { at: string; by: string; message: string }[];
};
const props = defineProps<{
    trip: Trip;
    hotels: { name: string; city: string; room_categories: string[] }[];
    reps: { id: number; name: string; team: string | null }[];
}>();
const page = usePage();
const permissions = computed(
    () => (page.props.flow as { permissions: string[] }).permissions,
);
const can = (ability: string) => permissions.value.includes(ability);
const editable = computed(
    () =>
        can('editProgram') &&
        ['new', 'quotation', 'changes'].includes(props.trip.stage),
);
const program = useForm({
    action: 'save',
    price_cents: props.trip.price_cents,
    notes: props.trip.notes || '',
    program: copyTripProgram(props.trip.program),
});
const requirements = useForm({
    action: 'requirements',
    destination: props.trip.destination,
    interest: props.trip.interest || '',
    arrival: props.trip.arrival,
    departure: props.trip.departure,
    price_cents: props.trip.price_cents,
    budget_cents: props.trip.budget_cents || 0,
    hotel_level: props.trip.hotel_level,
    notes: props.trip.notes || '',
});
const action = useForm({
    action: '',
    note: '',
    owner_id: props.trip.owner_id || '',
    payment: 0,
    proof: null as File | null,
});
const plan = useForm({
    action: 'plan',
    payments: (props.trip.payments || []).map((p) => ({
        label: p.label,
        amount_cents: p.amount_cents,
        due: p.due,
    })),
});
function run(name: string, payment = 0) {
    action.action = name;
    action.payment = payment;
    action.post(update.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: () => {
            action.proof = null;
        },
    });
}
function add(kind: string) {
    program.program.push({
        kind,
        city: 'Cairo',
        name: '',
        date: props.trip.arrival,
        end: kind === 'hotel' ? props.trip.departure : '',
        rooms: kind === 'hotel' ? '1 × Double Standard' : '',
        pax: props.trip.adults + props.trip.children,
        note: '',
    });
}
function selectProof(event: Event) {
    action.proof = (event.target as HTMLInputElement).files?.[0] || null;
}
const steps = [
    'Lead & Assignment',
    'Trip Program',
    'Manager Approval',
    'Client Accepted',
    'Down Payment Confirmed',
    'Booking & Costs',
    'Vendor Payments',
    'Confirmed Trip',
];
const stages: Record<string, number> = {
    new: 0,
    quotation: 1,
    changes: 1,
    pending_approval: 2,
    approved: 3,
    accepted: 4,
    sales_order: 5,
    booked: 6,
    completed: 8,
};
watch(
    () => props.trip.payments,
    (payments) => {
        plan.payments = (payments || []).map((p) => ({
            label: p.label,
            amount_cents: p.amount_cents,
            due: p.due,
        }));
    },
);
const booking = useForm({
    action: 'book',
    line: 0,
    vendor: '',
    cost_cents: 0,
    confirmation: '',
    due: '',
});
const vendorPay = useForm({ action: 'pay', line: 0, installment: 0 });
const schedule = useForm({
    action: 'installments',
    line: 0,
    installments: [] as { amount_cents: number; due: string }[],
});
function editSchedule(line: number) {
    schedule.line = line;
    schedule.installments = (props.trip.program?.[line].installments || []).map(
        (p) => ({
            amount_cents: p.amount_cents,
            due: p.due,
        }),
    );
}
function payVendor(line: number, installment: number) {
    vendorPay.line = line;
    vendorPay.installment = installment;
    vendorPay.post(update.url(props.trip.id), { preserveScroll: true });
}
const roleHint = computed(() => {
    const role = String(page.props.auth.user.role),
        stage = props.trip.stage;
    if (role === 'rep')
        return editable.value
            ? 'You build the trip program and set the trip price the client pays in Trip requirements. Costs and profit are not shown to you.'
            : stage === 'pending_approval'
              ? 'Read-only until the Sales Manager decides.'
              : stage === 'approved'
                ? 'Export the quotation, send it to the client yourself, then record acceptance.'
                : stage === 'accepted'
                  ? 'Upload the down payment proof — Accounting confirms it.'
                  : 'You see booking status and payments, never vendor costs.';
    if (role === 'manager')
        return !props.trip.owner_id
            ? 'New lead from the website — assign it to a sales rep (the team is suggested by the site language).'
            : stage === 'pending_approval'
              ? 'Approve the program and trip price, or send it back to Sales with a note.'
              : 'You see the program and trip price; costs and profit are hidden.';
    if (role === 'accounting')
        return stage === 'accepted'
            ? 'Verify the uploaded proof. Confirming the down payment creates the Sales Order.'
            : props.trip.order_code
              ? 'Collect customer batches, pay vendors by their due dates, close the trip when it is over.'
              : 'Nothing for you yet — the file reaches you when the client pays.';
    if (role === 'reservation')
        return stage === 'sales_order'
            ? 'Book each service: vendor, net cost (what we pay), confirmation number and vendor payment date.'
            : 'Bookings done — Accounting handles vendor payments.';
    return 'Full visibility. You can also approve quotations.';
});
const elapsed = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => elapsed.value++, 1000);
});
onUnmounted(() => {
    if (timer) clearInterval(timer);
});
watch(
    () => props.trip.sla_seconds,
    () => {
        elapsed.value = 0;
    },
);
const sla = computed(() =>
    Math.max(0, (props.trip.sla_seconds || 0) - elapsed.value),
);
const printQuote = () => window.print();
</script>
<template>
    <div>
        <Head :title="`L-${trip.id} · ${trip.name}`" />
        <p class="flow-muted no-print">
            Dashboard / Files /
            {{
                trip.order_code
                    ? 'Sales Order ' + trip.order_code
                    : 'Lead L-' + trip.id
            }}
        </p>
        <div class="lead-viewing no-print">
            <FlowIcon name="lock" :size="16" /> Signed in as
            <b>{{ page.props.auth.user.name }}</b> —
            {{ roleHint }}
        </div>
        <div class="sales-heading flow-file-heading">
            <h1>
                {{ trip.name }}
                <FlowStage :stage="trip.stage" /><span
                    class="sales-badge"
                    style="background: #f1f5f9; color: #475569"
                    >{{
                        trip.order_code
                            ? 'Order ' + trip.order_code
                            : 'L-' + trip.id
                    }}</span
                ><small
                    class="flow-muted"
                    style="display: block; font-weight: 400; margin-top: 4px"
                    >{{ trip.phone }} · {{ trip.email }} ·
                    {{ trip.country || '—' }} · {{ trip.language }}</small
                >
            </h1>
            <div class="lead-header-meta">
                <div>
                    <label>Owner</label
                    ><template
                        v-if="
                            can('assign') &&
                            ['new', 'quotation', 'changes'].includes(trip.stage)
                        "
                        ><select
                            v-model="action.owner_id"
                            :disabled="action.processing"
                            aria-label="Assign to sales owner"
                            @change="run('assign')"
                        >
                            <option value="" disabled>
                                Assign to sales owner
                            </option>
                            <option
                                v-for="rep in reps"
                                :key="rep.id"
                                :value="rep.id"
                            >
                                {{ rep.name }} · {{ rep.team }}
                            </option>
                        </select></template
                    ><template v-else
                        ><b>{{ trip.owner?.name || 'Unassigned' }}</b
                        ><small>{{ trip.owner?.team || '—' }}</small></template
                    >
                </div>
                <div>
                    <label>Source</label><b>{{ trip.website || '—' }}</b
                    ><small>{{ trip.source || '—' }}</small>
                </div>
                <div>
                    <label>{{
                        trip.stage === 'new'
                            ? 'First response (SLA)'
                            : 'Trip price'
                    }}</label
                    ><b
                        v-if="trip.stage === 'new' && !trip.owner_id"
                        style="color: #b91c1c; font-size: 12px"
                        >Waiting for assignment</b
                    ><b
                        v-else-if="trip.stage === 'new'"
                        :style="{
                            color: sla < 600 ? '#b91c1c' : '#16a34a',
                            fontSize: '18px',
                        }"
                        >{{ String(Math.floor(sla / 60)).padStart(2, '0') }}:{{
                            String(sla % 60).padStart(2, '0')
                        }}
                        left</b
                    ><b v-else style="font-size: 18px"
                        >${{ (trip.price_cents / 100).toLocaleString() }}</b
                    >
                </div>
            </div>
            <button
                v-if="
                    ['approved', 'accepted', 'sales_order'].includes(trip.stage)
                "
                class="flow-button no-print"
                @click="printQuote"
            >
                Export quotation
            </button>
        </div>
        <div class="print-only"><CompanyDocumentHeader /></div>
        <h2 class="print-only">
            {{ page.props.system.company_name }} · Quotation L-{{ trip.id }}
        </h2>
        <div
            v-if="trip.budget_label || trip.source_created_at"
            class="flow-info no-print"
            style="margin-bottom: 16px"
        >
            <span v-if="trip.budget_label"
                >Source budget: <b>{{ trip.budget_label }}</b></span
            ><span v-if="trip.source_created_at" style="margin-left: 18px"
                >Submitted at source: <b>{{ trip.source_created_at }}</b></span
            >
        </div>
        <div class="flow-card no-print">
            <div class="sales-stepper">
                <div
                    v-for="(step, i) in steps"
                    :key="step"
                    class="sales-step"
                    :class="{
                        current: i === stages[trip.stage],
                        done: i < stages[trip.stage],
                    }"
                >
                    <div class="step-dot">
                        {{ i < stages[trip.stage] ? '✓' : i + 1 }}
                    </div>
                    <div class="step-title">{{ step }}</div>
                    <div class="step-owner">
                        {{
                            [
                                'Sales Manager',
                                'Sales Rep',
                                'Sales Manager',
                                'Sales Rep',
                                'Accounting',
                                'Reservation',
                                'Accounting',
                                'Accounting',
                            ][i]
                        }}
                    </div>
                </div>
            </div>
        </div>
        <div
            v-if="trip.manager_note"
            class="flow-card flow-body no-print"
            style="color: #92400e"
        >
            Returned for changes: {{ trip.manager_note }}
        </div>
        <section class="flow-card">
            <h2>
                1. Trip requirements<span class="hint">{{
                    editable
                        ? 'Feeds the quotation and operations automatically'
                        : 'Locked after the quotation is submitted'
                }}</span>
            </h2>
            <form
                class="flow-body"
                @submit.prevent="
                    requirements.post(update.url(trip.id), {
                        preserveScroll: true,
                        onSuccess: () => {
                            program.price_cents = requirements.price_cents;
                            program.notes = requirements.notes;
                        },
                    })
                "
            >
                <div class="lead-requirements">
                    <label
                        >Destination<select
                            v-if="editable"
                            v-model="requirements.destination"
                        >
                            <option>Egypt — Cairo &amp; Luxor</option>
                            <option>Jordan — Amman &amp; Petra</option>
                            <option>Egypt + Jordan (combined)</option>
                            <option>Saudi — AlUla &amp; Riyadh</option>
                            <option
                                v-if="
                                    ![
                                        'Egypt — Cairo & Luxor',
                                        'Jordan — Amman & Petra',
                                        'Egypt + Jordan (combined)',
                                        'Saudi — AlUla & Riyadh',
                                    ].includes(requirements.destination)
                                "
                            >
                                {{ requirements.destination }}
                            </option></select
                        ><b v-else>{{ trip.destination }}</b></label
                    ><label
                        >Arrival<input
                            v-if="editable"
                            v-model="requirements.arrival"
                            type="date"
                        /><b v-else>{{ trip.arrival }}</b></label
                    ><label
                        >Departure<input
                            v-if="editable"
                            v-model="requirements.departure"
                            type="date"
                        /><b v-else>{{ trip.departure }}</b></label
                    ><label
                        >Duration (auto)<b class="lead-auto"
                            >{{
                                Math.round(
                                    (Date.parse(requirements.departure) -
                                        Date.parse(requirements.arrival)) /
                                        86400000,
                                ) + 1
                            }}
                            days /
                            {{
                                Math.round(
                                    (Date.parse(requirements.departure) -
                                        Date.parse(requirements.arrival)) /
                                        86400000,
                                )
                            }}
                            nights</b
                        ></label
                    ><label
                        >Travelers<b class="lead-auto"
                            >{{ trip.adults }} adults ·
                            {{ trip.children }} children</b
                        ></label
                    ><label
                        >Trip price — what the client pays<input
                            v-if="editable"
                            type="number"
                            step="0.01"
                            min="0"
                            :value="requirements.price_cents / 100"
                            @input="
                                requirements.price_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                        /><b v-else>${{ trip.price_cents / 100 }}</b></label
                    ><label
                        >Client budget<input
                            v-if="editable"
                            type="number"
                            step="0.01"
                            min="0"
                            :value="requirements.budget_cents / 100"
                            @input="
                                requirements.budget_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                        /><b v-else>${{ trip.budget_cents / 100 }}</b></label
                    ><label
                        >Hotel level<select
                            v-if="editable"
                            v-model="requirements.hotel_level"
                        >
                            <option>5 Stars Luxury</option>
                            <option>4 Stars Superior</option>
                            <option>Boutique / Nile Cruise</option></select
                        ><b v-else>{{ trip.hotel_level }}</b></label
                    ><label
                        >Interest<input
                            v-if="editable"
                            v-model="requirements.interest"
                            maxlength="255"
                        /><b v-else>{{
                            trip.interest || trip.destination
                        }}</b></label
                    ><label style="grid-column: span 2"
                        >Trip notes &amp; preferences<input
                            v-if="editable"
                            v-model="requirements.notes"
                            placeholder="e.g. honeymoon, wheelchair, early check-in"
                        /><b v-else>{{ trip.notes || '—' }}</b></label
                    >
                </div>
                <p
                    v-for="(error, key) in requirements.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <button
                    v-if="editable"
                    class="flow-button primary"
                    style="margin-top: 14px"
                    :disabled="requirements.processing"
                >
                    Save requirements
                </button>
            </form>
        </section>
        <TripTravelers
            id="travelers"
            :trip-id="trip.id"
            :departure="trip.departure"
            :travelers="trip.travelers || []"
            :editable="
                can('editProgram') &&
                trip.owner_id === page.props.auth.user.id &&
                trip.stage !== 'completed'
            "
            :can-verify="
                ['reservation', 'gm'].includes(
                    String(page.props.auth.user.role),
                ) && can('seeCost') && !page.props.auth.user.read_only && trip.stage !== 'completed'
            "
        />
        <section class="flow-card">
            <h2>3. Quotation — trip program</h2>
            <div v-if="editable" class="flow-body no-print">
                <template v-for="kind in ['hotel', 'activity']" :key="kind"
                    ><h3
                        style="
                            display: flex;
                            gap: 8px;
                            font-weight: 700;
                            margin: 14px 0;
                        "
                    >
                        <FlowIcon
                            :name="kind === 'hotel' ? 'hotel' : 'map'"
                            :size="15"
                        />{{
                            kind === 'hotel'
                                ? 'Hotels — accommodation'
                                : 'Activities'
                        }}
                    </h3>
                    <div class="flow-scroll">
                        <table class="flow-table">
                            <thead>
                                <tr>
                                    <th>City</th>
                                    <th>
                                        {{
                                            kind === 'hotel'
                                                ? 'Hotel'
                                                : 'Activity'
                                        }}
                                    </th>
                                    <th>
                                        {{
                                            kind === 'hotel'
                                                ? 'Check-in'
                                                : 'Date'
                                        }}
                                    </th>
                                    <template v-if="kind === 'hotel'"
                                        ><th>Check-out</th>
                                        <th>Nights</th>
                                        <th>
                                            Rooms — category · type
                                        </th></template
                                    >
                                    <th v-else>Pax</th>
                                    <th>Note</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template
                                    v-for="(line, i) in program.program"
                                    :key="i"
                                    ><tr v-if="line.kind === kind">
                                        <td>
                                            <input
                                                v-model="line.city"
                                                style="min-width: 120px"
                                            />
                                        </td>
                                        <td>
                                            <input
                                                v-model="line.name"
                                                :list="
                                                    kind === 'hotel'
                                                        ? 'catalog-hotels-' + i
                                                        : undefined
                                                "
                                                :placeholder="
                                                    kind === 'hotel'
                                                        ? 'Hotel name'
                                                        : 'Activity / custom service'
                                                "
                                                style="min-width: 210px"
                                            />
                                            <datalist
                                                v-if="kind === 'hotel'"
                                                :id="'catalog-hotels-' + i"
                                            >
                                                <option
                                                    v-for="h in hotels.filter(
                                                        (h) =>
                                                            !line.city ||
                                                            h.city.toLowerCase() ===
                                                                line.city.toLowerCase(),
                                                    )"
                                                    :key="h.name"
                                                    :value="h.name"
                                                />
                                            </datalist>
                                        </td>
                                        <td>
                                            <input
                                                v-model="line.date"
                                                type="date"
                                            />
                                        </td>
                                        <template v-if="kind === 'hotel'"
                                            ><td>
                                                <input
                                                    v-model="line.end"
                                                    type="date"
                                                />
                                            </td>
                                            <td>
                                                {{
                                                    Math.round(
                                                        (Date.parse(line.end) -
                                                            Date.parse(
                                                                line.date,
                                                            )) /
                                                            86400000,
                                                    )
                                                }}
                                            </td>
                                            <td>
                                                <input
                                                    v-model="line.rooms"
                                                    :list="'catalog-rooms-' + i"
                                                    placeholder="Category · type"
                                                    style="min-width: 240px"
                                                />
                                                <datalist
                                                    :id="'catalog-rooms-' + i"
                                                >
                                                    <template
                                                        v-for="category in hotels.find(
                                                            (h) =>
                                                                h.name ===
                                                                line.name,
                                                        )?.room_categories ||
                                                        []"
                                                        :key="category"
                                                        ><option
                                                            v-for="type in [
                                                                'Single',
                                                                'Double',
                                                                'Twin',
                                                                'Triple',
                                                            ]"
                                                            :key="type"
                                                            :value="
                                                                category +
                                                                ' · ' +
                                                                type
                                                            "
                                                    /></template>
                                                </datalist></td
                                        ></template>
                                        <td v-else>
                                            <input
                                                v-model="line.pax"
                                                type="number"
                                                min="1"
                                                style="width: 70px"
                                            />
                                        </td>
                                        <td>
                                            <input
                                                v-model="line.note"
                                                placeholder="Add note"
                                                style="min-width: 140px"
                                            />
                                        </td>
                                        <td>
                                            <button
                                                type="button"
                                                @click="
                                                    program.program.splice(i, 1)
                                                "
                                                aria-label="Remove service"
                                            >
                                                ×
                                            </button>
                                        </td>
                                    </tr></template
                                >
                                <tr
                                    v-if="
                                        !program.program.some(
                                            (line) => line.kind === kind,
                                        )
                                    "
                                >
                                    <td
                                        :colspan="kind === 'hotel' ? 8 : 6"
                                        class="flow-empty"
                                    >
                                        {{
                                            kind === 'hotel'
                                                ? 'No hotels yet.'
                                                : 'No activities yet.'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div></template
                >
                <div class="sales-actions">
                    <button class="flow-button" @click="add('hotel')">
                        <FlowIcon name="plus" :size="14" /> Add hotel</button
                    ><button class="flow-button" @click="add('activity')">
                        Add activity
                    </button>
                </div>
                <div class="flow-form" style="margin-top: 16px">
                    <label
                        >Total trip price (USD)<input
                            :value="program.price_cents / 100"
                            type="number"
                            min="0.01"
                            step="0.01"
                            @input="
                                program.price_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            " /></label
                    ><label
                        >Trip notes<textarea v-model="program.notes" />
                    </label>
                </div>
                <p
                    v-for="(error, key) in program.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <div class="sales-actions">
                    <button
                        class="flow-button primary"
                        :disabled="program.processing"
                        @click="
                            program.post(update.url(trip.id), {
                                preserveScroll: true,
                                onSuccess: () => program.defaults(),
                            })
                        "
                    >
                        Save program</button
                    ><button
                        v-if="['quotation', 'changes'].includes(trip.stage)"
                        class="flow-button"
                        :disabled="action.processing || program.isDirty"
                        @click="run('submit')"
                    >
                        Submit to Sales Manager
                    </button>
                </div>
            </div>
            <div v-else class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>City</th>
                            <th>Service</th>
                            <th>Dates</th>
                            <th>Rooms / travelers</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(line, i) in trip.program" :key="i">
                            <td>{{ line.city }}</td>
                            <td>
                                {{ line.name }}
                                <p class="flow-muted">{{ line.note }}</p>
                            </td>
                            <td>
                                {{ line.date }}
                                {{ line.end ? `→ ${line.end}` : '' }}
                            </td>
                            <td>{{ line.rooms || `${line.pax} travelers` }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="flow-body">
                    <b
                        >Total trip price: ${{
                            (trip.price_cents / 100).toLocaleString()
                        }}</b
                    >
                    <p>{{ trip.notes }}</p>
                </div>
            </div>
        </section>
        <section
            v-if="can('approve') && trip.stage === 'pending_approval'"
            class="flow-card flow-body no-print"
        >
            <label
                >Review note<textarea
                    v-model="action.note"
                    placeholder="Required when returning to sales"
                />
            </label>
            <div class="sales-actions">
                <button
                    class="flow-button primary"
                    :disabled="action.processing"
                    @click="run('approve')"
                >
                    Approve</button
                ><button
                    class="flow-button"
                    :disabled="action.processing"
                    @click="run('return')"
                >
                    Return to Sales
                </button>
            </div>
        </section>
        <button
            v-if="can('clientAccept') && trip.stage === 'approved'"
            class="flow-button primary no-print"
            :disabled="action.processing"
            @click="run('accept')"
        >
            Client accepted
        </button>
        <section
            v-if="!trip.payments?.length || !can('seePlan')"
            class="flow-card"
        >
            <h2>
                4. Payment plan — payment activity<span class="hint"
                    >Sales uploads proofs · Accounting confirms</span
                >
            </h2>
            <div class="flow-body">
                <div class="lead-lock">
                    <FlowIcon name="lock" /><span>{{
                        !trip.payments?.length && !trip.order_code
                            ? 'Opens when the Sales Rep records that the client accepted the approved quotation.'
                            : 'Customer payments are visible to Sales, Accounting and the GM. Reservation only needs to know the file became a Sales Order.'
                    }}</span>
                </div>
            </div>
        </section>
        <section
            v-if="can('seePlan') && trip.payments?.length"
            class="flow-card"
        >
            <h2>
                4. Payment plan — payment activity<span class="hint"
                    >Sales uploads proofs · Accounting confirms</span
                >
            </h2>
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Payment</th>
                            <th>Amount</th>
                            <th>Due</th>
                            <th>Status</th>
                            <th class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(p, i) in trip.payments" :key="i">
                            <td>{{ p.label }}</td>
                            <td>
                                ${{ (p.amount_cents / 100).toLocaleString() }}
                            </td>
                            <td>{{ p.due }}</td>
                            <td>{{ p.status }}</td>
                            <td class="no-print">
                                <a
                                    v-if="p.has_proof"
                                    :href="
                                        proof.url({ trip: trip.id, payment: i })
                                    "
                                    class="flow-button"
                                    >Download proof</a
                                >
                                <div v-if="can('upload') && p.status === 'due'">
                                    <input
                                        type="file"
                                        accept=".pdf,.png,.jpg,.jpeg"
                                        @change="
                                            action.payment = i;
                                            selectProof($event);
                                        "
                                    /><button
                                        class="flow-button"
                                        :disabled="
                                            !action.proof ||
                                            action.processing ||
                                            action.payment !== i
                                        "
                                        @click="run('upload', i)"
                                    >
                                        Upload proof
                                    </button>
                                </div>
                                <div
                                    v-if="
                                        can('confirmPay') &&
                                        p.status === 'uploaded'
                                    "
                                    class="sales-actions"
                                >
                                    <button
                                        class="flow-button primary"
                                        :disabled="action.processing"
                                        @click="run('confirm', i)"
                                    >
                                        ✓ Done</button
                                    ><button
                                        class="flow-button"
                                        :disabled="action.processing"
                                        @click="run('reject', i)"
                                    >
                                        Reject
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="
                    can('editPlan') &&
                    trip.stage === 'accepted' &&
                    trip.payments.every((p) => p.status === 'due')
                "
                class="flow-body no-print"
            >
                <h3>Edit payment plan</h3>
                <div
                    v-for="(p, i) in plan.payments"
                    :key="i"
                    class="flow-form"
                    style="margin: 12px 0"
                >
                    <label>Label<input v-model="p.label" /></label
                    ><label
                        >Amount (USD)<input
                            :value="p.amount_cents / 100"
                            type="number"
                            step="0.01"
                            @input="
                                p.amount_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            " /></label
                    ><label>Due<input v-model="p.due" type="date" /></label
                    ><button
                        class="flow-button"
                        @click="plan.payments.splice(i, 1)"
                    >
                        Remove
                    </button>
                </div>
                <p
                    v-for="(error, key) in plan.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <div class="sales-actions">
                    <button
                        class="flow-button"
                        @click="
                            plan.payments.push({
                                label: 'Additional payment',
                                amount_cents: 0,
                                due: trip.arrival,
                            })
                        "
                    >
                        + Payment</button
                    ><button
                        class="flow-button primary"
                        :disabled="plan.processing"
                        @click="
                            plan.post(update.url(trip.id), {
                                preserveScroll: true,
                            })
                        "
                    >
                        Save payment plan
                    </button>
                </div>
            </div>
        </section>
        <p
            v-for="(error, key) in action.errors"
            :key="key"
            class="flow-error no-print"
        >
            {{ error }}
        </p>
        <section v-if="!trip.order_code" class="flow-card">
            <h2>
                5. Reservation &amp; costing<span class="hint"
                    >Reservation, Accounting &amp; GM — costs are entered after
                    the Sales Order</span
                >
            </h2>
            <div class="flow-body">
                <div class="lead-lock">
                    <FlowIcon name="lock" />Opens automatically once Accounting
                    confirms the down payment and the Sales Order is created. It
                    then appears in the Reservations Queue.
                </div>
            </div>
        </section>
        <section v-if="trip.order_code" class="flow-card no-print">
            <h2>
                5. Reservation &amp; costing<span class="hint"
                    >Reservation, Accounting &amp; GM — costs are entered after
                    the Sales Order</span
                >
            </h2>
            <div v-if="!can('seeCost')" class="flow-body">
                <div class="lead-lock">
                    <FlowIcon name="lock" />Vendors, net costs and margin are
                    visible to Reservation, Accounting and the GM only. You can
                    follow the booking status below.
                </div>
            </div>
            <div class="flow-body">
                <div
                    v-for="(line, i) in trip.program"
                    :key="i"
                    class="flow-card flow-body"
                >
                    <div class="sales-heading">
                        <b>{{ line.name }}</b
                        ><span class="sales-badge">{{
                            line.status === 'booked'
                                ? 'Booked'
                                : 'Pending booking'
                        }}</span>
                    </div>
                    <p v-if="line.confirmation">
                        Confirmation no.: {{ line.confirmation }}
                    </p>
                    <div v-if="can('seeCost') && line.status === 'booked'">
                        <p>
                            {{ line.vendor }} · {{ line.bill_code }} · Net cost:
                            ${{
                                (Number(line.cost_cents) / 100).toLocaleString()
                            }}
                        </p>
                        <table class="flow-table">
                            <thead>
                                <tr>
                                    <th>Amount</th>
                                    <th>Pay by</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(payment, j) in line.installments"
                                    :key="j"
                                >
                                    <td>
                                        ${{
                                            (
                                                payment.amount_cents / 100
                                            ).toLocaleString()
                                        }}
                                    </td>
                                    <td>{{ payment.due }}</td>
                                    <td>{{ payment.paid ? 'Paid' : 'Due' }}</td>
                                    <td>
                                        <button
                                            v-if="
                                                can('payVendor') &&
                                                !payment.paid
                                            "
                                            class="flow-button primary"
                                            :disabled="vendorPay.processing"
                                            @click="payVendor(i, j)"
                                        >
                                            ✓ Pay
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <button
                            v-if="
                                can('payVendor') &&
                                line.installments?.every((p) => !p.paid)
                            "
                            class="flow-button"
                            @click="editSchedule(i)"
                        >
                            Edit installments
                        </button>
                    </div>
                    <button
                        v-if="can('book') && line.status !== 'booked'"
                        class="flow-button"
                        @click="booking.line = i"
                    >
                        Book this service
                    </button>
                </div>
                <form
                    v-if="can('book') && trip.stage === 'sales_order'"
                    @submit.prevent="
                        booking.post(update.url(trip.id), {
                            preserveScroll: true,
                        })
                    "
                >
                    <h3>
                        Book service: {{ trip.program?.[booking.line]?.name }}
                    </h3>
                    <div class="flow-form">
                        <label
                            >Vendor<input
                                v-model="booking.vendor"
                                required /></label
                        ><label
                            >Net cost (USD)<input
                                type="number"
                                step="0.01"
                                min="0.01"
                                :value="booking.cost_cents / 100"
                                @input="
                                    booking.cost_cents = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                "
                                required /></label
                        ><label
                            >Confirmation no.<input
                                v-model="booking.confirmation"
                                required /></label
                        ><label
                            >Pay by<input
                                v-model="booking.due"
                                type="date"
                                required
                        /></label>
                    </div>
                    <p
                        v-for="(error, key) in booking.errors"
                        :key="key"
                        class="flow-error"
                    >
                        {{ error }}
                    </p>
                    <button
                        class="flow-button primary"
                        :disabled="booking.processing"
                    >
                        Confirm booking
                    </button>
                </form>
                <form
                    v-if="can('payVendor') && schedule.installments.length"
                    @submit.prevent="
                        schedule.post(update.url(trip.id), {
                            preserveScroll: true,
                            onSuccess: () => schedule.reset(),
                        })
                    "
                >
                    <h3>Vendor installments</h3>
                    <div
                        v-for="(payment, i) in schedule.installments"
                        :key="i"
                        class="flow-form"
                    >
                        <label
                            >Amount (USD)<input
                                type="number"
                                step="0.01"
                                :value="payment.amount_cents / 100"
                                @input="
                                    payment.amount_cents = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                " /></label
                        ><label
                            >Due<input
                                type="date"
                                v-model="payment.due" /></label
                        ><button
                            type="button"
                            class="flow-button"
                            @click="schedule.installments.splice(i, 1)"
                        >
                            Remove
                        </button>
                    </div>
                    <button
                        type="button"
                        class="flow-button"
                        @click="
                            schedule.installments.push({
                                amount_cents: 0,
                                due: trip.arrival,
                            })
                        "
                    >
                        + Installment</button
                    ><button
                        class="flow-button primary"
                        :disabled="schedule.processing"
                    >
                        Save installments
                    </button>
                    <p
                        v-for="(error, key) in schedule.errors"
                        :key="key"
                        class="flow-error"
                    >
                        {{ error }}
                    </p>
                </form>
                <p
                    v-for="(error, key) in vendorPay.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
            </div>
        </section>
        <section
            v-if="can('close') && trip.stage === 'booked'"
            class="flow-card flow-body no-print"
        >
            <h2>Close trip</h2>
            <p>
                Close after the trip is over and all customer and vendor
                payments are settled.
            </p>
            <button
                class="flow-button primary"
                :disabled="action.processing"
                @click="run('close')"
            >
                Close → Confirmed Trip
            </button>
        </section>
        <section class="flow-card no-print">
            <h2>Follow-ups &amp; activity log</h2>
            <div class="flow-body">
                <div v-if="can('editProgram')">
                    <textarea
                        v-model="action.note"
                        placeholder="Follow-up note"
                    /><button
                        class="flow-button"
                        :disabled="action.processing"
                        @click="run('followup')"
                    >
                        Add follow-up
                    </button>
                </div>
                <p
                    v-for="(entry, i) in [...(trip.history || [])].reverse()"
                    :key="i"
                    style="margin: 14px 0"
                >
                    <b>{{ entry.by }}</b> · {{ entry.message }}<br /><small
                        class="flow-muted"
                        >{{ entry.at }}</small
                    >
                </p>
            </div>
        </section>
        <div class="print-only"><CompanyDocumentFooter /></div>
    </div>
</template>

<style scoped>
.lead-header-meta {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    min-width: min(100%, 440px);
}
.lead-header-meta label {
    display: block;
    font-size: 11px;
    color: #6b7280;
    font-weight: 600;
    margin-bottom: 2px;
}
.lead-header-meta b {
    display: block;
    font-size: 13px;
    font-weight: 600;
}
.lead-header-meta small {
    display: block;
    font-size: 12px;
    color: #6b7280;
}
.lead-lock {
    border: 1px dashed #cbd0d8;
    background: #fafafa;
    border-radius: 10px;
    padding: 14px 16px;
    color: #4b5563;
    display: flex;
    gap: 12px;
    align-items: flex-start;
    font-size: 13px;
}
.lead-lock svg {
    flex: none;
    color: #9f1820;
}
.lead-viewing {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #1f2433;
    color: #e5e7eb;
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 16px;
    font-size: 13px;
    flex-wrap: wrap;
}
.lead-requirements {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.lead-requirements label {
    display: flex;
    flex-direction: column;
    gap: 3px;
    font-size: 11px;
    color: #6b7280;
}
.lead-requirements b {
    font-size: 13px;
    color: #1f2433;
    font-weight: 600;
}
.lead-auto {
    padding: 8px 10px;
    background: #f1f5f9;
    border-radius: 8px;
}
@media (max-width: 900px) {
    .lead-requirements {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
