<script setup lang="ts">
import MoveLeadToTrash from '@/components/MoveLeadToTrash.vue';
import CompanyDocumentHeader from '@/components/CompanyDocumentHeader.vue';
import CompanyDocumentFooter from '@/components/CompanyDocumentFooter.vue';
import QuotationDocument from '@/components/QuotationDocument.vue';
import { copyTripProgram, dateAfter, nightsBetween } from '@/lib/tripProgram';
import { dollars, inputCents, type Hotel, type RoomType } from '@/lib/hotelCatalog';
import '../../css/quotation.css';
import quotationCss from '../../css/quotation.css?raw';
import TripAccounting, { type TripExpense } from '@/components/TripAccounting.vue';
import TripPaymentPlan from '@/components/TripPaymentPlan.vue';
import TripReservation from '@/components/TripReservation.vue';
import TripTravelers from '@/components/TripTravelers.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import FlowStage from '@/components/FlowStage.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch, ref, onMounted, onUnmounted } from 'vue';
import { update } from '@/routes/trips';
type Line = {
    status?: string;
    vendor?: string;
    cost_cents?: number;
    confirmation?: string;
    bill_code?: string;
    due?: string;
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
    room_list?: { category: string; type: string }[];
    hotel_supplements?: string[];
    manual_estimate_cents?: number | null;
    custom_catalog?: boolean;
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
type ItineraryDay = {
    city: string | null;
    title: string | null;
    description: string | null;
    meals: string | null;
};
type Trip = {
    can_delete_lead: boolean;
    itinerary?: ItineraryDay[] | null;
    client_paid_in_full: boolean;
    confirmation_ready: boolean;
    all_paid: boolean;
    trip_ended: boolean;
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
    created_at: string | null;
    name: string;
    email: string;
    phone: string;
    destination: string;
    interest: string | null;
    arrival: string | null;
    departure: string | null;
    adults: number;
    children: number;
    stage: string;
    owner_id: number | null;
    owner: { name: string; team: string | null } | null;
    price_cents: number;
    program: Line[] | null;
    payments: Payment[] | null;
    payment_revision: string;
    payment_today: string;
    notes: string | null;
    manager_note: string | null;
    order_code: string | null;
    invoice_code: string | null;
    customer_code: string | null;
    history: {
        at: string;
        by: string;
        message: string;
        followup?: {
            channel?: string;
            outcome?: string;
            next_date?: string;
            next_step?: string;
        };
        lost?: { reason: string; note?: string };
    }[];
};
const props = defineProps<{
    trip: Trip;
    hotels: (Pick<Hotel, 'name' | 'city' | 'room_categories'> & Partial<Pick<Hotel, 'room_types' | 'rate_periods' | 'supplements'>>)[];
    activities: { name: string; city?: string; country?: string | null; cost_cents?: number }[];
    templates: { id: number; name: string; program: Line[] }[];
    reps: { id: number; name: string; team: string | null }[];
    reservationVendors: string[];
    reservationPartners: string[];
    tripExpenses: TripExpense[];
    accountingVendors: string[];
}>();
const page = usePage();
const permissions = computed(
    () => (page.props.flow as { permissions: string[] }).permissions,
);
const can = (ability: string) => permissions.value.includes(ability);
const bookedLines = computed(() =>
    (props.trip.program || []).filter((line) => line.status === 'booked'),
);
const bookedCostsCents = computed(() =>
    bookedLines.value.reduce(
        (total, line) => total + (line.cost_cents || 0),
        0,
    ),
);
const legacyRoomTypes = [
    { name: 'SGL', capacity: 1 }, { name: 'DBL', capacity: 2 },
    { name: 'TWN', capacity: 2 }, { name: 'TRP', capacity: 3 },
];
const defaultRoomTypes = [
    { name: 'Single', capacity: 1 }, { name: 'Double', capacity: 2 }, { name: 'Triple', capacity: 3 },
];
const roomAliases = new Map([['SGL', 'Single'], ['DBL', 'Double'], ['TRP', 'Triple']]);
function catalogHotel(line: Line) {
    return line.custom_catalog ? undefined : props.hotels.find((hotel) => hotel.name === line.name && hotel.city === line.city);
}
function catalogActivity(line: Line) {
    if (line.custom_catalog) return;
    return props.activities.find((item) => item.name === line.name && (item.city ?? line.city) === line.city);
}
function roomTypes(line: Line): RoomType[] {
    const hotel = catalogHotel(line);
    return hotel ? hotel.room_types ?? defaultRoomTypes : legacyRoomTypes;
}
function roomType(line: Line, name: string): RoomType | undefined {
    const types = roomTypes(line);
    return types.find((type) => type.name === name) ??
        types.find((type) => type.name === roomAliases.get(name)) ??
        legacyRoomTypes.find((type) => type.name === name);
}
function addRoom(line: Line) {
    const category = catalogHotel(line)?.room_categories[0] ?? 'Standard';
    const types = roomTypes(line);
    const type = types.find((room) => room.capacity === 2)?.name ?? types[0]?.name ?? 'DBL';
    line.room_list ??= [];
    line.room_list.push({ category, type });
    syncRoomSummary(line);
}
function removeRoom(line: Line, index: number) {
    line.room_list?.splice(index, 1);
    syncRoomSummary(line);
}
function syncRoomSummary(line: Line) {
    line.rooms = (line.room_list || [])
        .map((room) => `${room.category} · ${room.type}`)
        .join(', ');
}
function totalRoomCapacity(line: Line): number {
    return (line.room_list || []).reduce(
        (total, room) => total + (roomType(line, room.type)?.capacity ?? 0),
        0,
    );
}
function catalogChoices(kind: string) {
    return (kind === 'hotel' ? props.hotels : props.activities).map((item) => ({
        name: item.name,
        city: item.city,
        key: JSON.stringify([item.name, item.city ?? '']),
    }));
}
function selectedCatalogKey(line: Line): string {
    const stored = line.kind === 'hotel' ? catalogHotel(line) : catalogActivity(line);
    return stored ? JSON.stringify([stored.name, stored.city ?? '']) : line.name;
}
function chooseProgramItem(line: Line, kind: string, value: string) {
    line.hotel_supplements = [];
    if (value === '__custom__') {
        line.custom_catalog = true;
        line.name = '';
        return;
    }
    const item = catalogChoices(kind).find((choice) => choice.key === value);
    if (!item) return;
    line.custom_catalog = false;
    line.name = item.name;
    line.city = item.city ?? line.city;
    const categories = catalogHotel(line)?.room_categories;
    if (kind === 'hotel' && categories?.length) {
        const types = roomTypes(line);
        for (const room of line.room_list ?? []) {
            if (!categories.includes(room.category)) room.category = categories[0];
            if (!types.some(({ name }) => name === room.type)) {
                room.type = types.find(({ name }) => name === roomAliases.get(room.type))?.name ??
                    types.find(({ capacity }) => capacity === 2)?.name ?? types[0]?.name ?? room.type;
            }
        }
        syncRoomSummary(line);
    }
}
function toggleSupplement(line: Line, name: string, event: Event) {
    line.hotel_supplements ??= [];
    if ((event.target as HTMLInputElement).checked) {
        line.hotel_supplements.push(name);
    } else {
        line.hotel_supplements = line.hotel_supplements.filter((applied) => applied !== name);
    }
}
function quoteCatalogCost(line: Line) {
    const hotel = catalogHotel(line);
    const activity = line.kind === 'activity' ? catalogActivity(line) : undefined;
    if (line.kind === 'activity') {
        if (activity?.city) return { total: (activity.cost_cents ?? 0) * line.pax, missing: !activity.cost_cents, manual: false, supplements: [] };
        return { total: line.manual_estimate_cents ?? 0, missing: false, manual: true, supplements: [] };
    }
    if (!hotel) return { total: line.manual_estimate_cents ?? 0, missing: false, manual: true, supplements: [] };

    const nights = nightsBetween(line.date, line.end);
    const rooms = line.room_list ?? [];
    const supplements = hotel.supplements ?? [];
    if (!Number.isInteger(nights) || nights < 1 || nights > 3660) {
        return { total: 0, missing: true, manual: false, supplements: [] };
    }
    let total = 0;
    let missing = !rooms.length;
    for (const room of rooms) {
        const type = roomType(line, room.type);
        const periods = hotel.rate_periods?.filter((period) => period.room === room.category) ?? [];
        for (let night = 0; night < nights; night++) {
            const day = dateAfter(line.date, night);
            const rate = type && periods.find((period) =>
                period.ranges.some(({ from, to }) => from && to && from <= day && day <= to),
            )?.rates[type.name];
            if (!rate || !type) missing = true;
            else total += rate * type.capacity;
        }
    }
    const applied = supplements.filter((supplement) => supplement.date
        ? line.date <= supplement.date && supplement.date < line.end
        : line.hotel_supplements?.includes(supplement.name));
    const pax = props.trip.adults + props.trip.children;
    const priced = applied.map((supplement) => {
        const length = supplement.date ? 1 : nights;
        const quantity = {
            pp: pax,
            pp_night: pax * length,
            room_night: rooms.length * length,
            night: length,
        }[supplement.basis ?? 'pp'];
        return { name: supplement.name, cost: quantity * (supplement.cost_cents ?? 0) };
    });
    return { total: total + priced.reduce((sum, item) => sum + item.cost, 0), missing, manual: false, supplements: priced };
}
const editable = computed(
    () =>
        can('trips.quotations.update') &&
        ['new', 'quotation', 'changes'].includes(props.trip.stage),
);
const requirementsEditable = computed(
    () =>
        can('trips.file.update') &&
        ['new', 'quotation', 'changes'].includes(props.trip.stage),
);
const program = useForm({
    action: 'save',
    price_cents: props.trip.price_cents,
    program: copyTripProgram(props.trip.program),
});
const catalogCosts = computed(() => editable.value ? program.program.map(quoteCatalogCost) : []);
const templateForm = useForm({
    action: 'save_template',
    template_name: '',
    program: [] as Line[],
});
const requirements = useForm({
    action: 'requirements',
    destination: props.trip.destination,
    interest: props.trip.interest || '',
    arrival: props.trip.arrival ?? '',
    departure: props.trip.departure ?? '',
    budget_cents: props.trip.budget_cents || 0,
    itinerary: copyTripProgram(props.trip.itinerary),
    hotel_level: props.trip.hotel_level,
    notes: props.trip.notes || '',
});
const action = useForm({
    action: '',
    note: '',
    owner_id: props.trip.owner_id || '',
});
const reviewNote = ref('');
const followup = useForm({
    action: 'followup',
    note: '',
    channel: 'Call',
    outcome: 'Interested — waiting for our quotation',
    next_date: '',
    next_step: '',
});
const lost = useForm({ action: 'lose', reason: 'Price too high', note: '' });
const showLostForm = ref(false);
const followups = computed(() =>
    [...(props.trip.history || [])].reverse().filter((entry) => entry.followup),
);
const latestLost = computed(() =>
    [...(props.trip.history || [])].reverse().find((entry) => entry.lost),
);
const followupOpen = computed(
    () =>
        props.trip.owner_id &&
        [
            'new',
            'quotation',
            'changes',
            'pending_approval',
            'approved',
            'accepted',
            'sales_order',
        ].includes(props.trip.stage),
);
function run(name: string) {
    if (action.processing) return;
    action.action = name;
    action.note = name === 'return' ? reviewNote.value : '';
    action.post(update.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (name === 'return') reviewNote.value = '';
        },
    });
}
function add(kind: string, custom = false) {
    program.program.push({
        kind,
        city: 'Cairo',
        name: '',
        date: props.trip.arrival ?? '',
        end: kind === 'hotel' ? (props.trip.departure ?? '') : '',
        rooms: kind === 'hotel' ? 'Standard · DBL' : '',
        ...(kind === 'hotel'
            ? { room_list: [{ category: 'Standard', type: 'DBL' as const }] }
            : {}),
        pax: props.trip.adults + props.trip.children,
        note: '',
        ...(custom ? { custom_catalog: true } : {}),
    });
}
function useTemplate(template: (typeof props.templates)[number]) {
    const arrival = props.trip.arrival;
    if (!template.program.length || !arrival) return;
    const originalStart = template.program.reduce(
        (earliest, line) => (line.date < earliest ? line.date : earliest),
        template.program[0].date,
    );
    const dayOffset = (date: string) =>
        Math.round((Date.parse(date) - Date.parse(originalStart)) / 86400000);
    program.program = copyTripProgram(template.program).map((line) => ({
        ...line,
        date: new Date(Date.parse(arrival) + dayOffset(line.date) * 86400000)
            .toISOString()
            .slice(0, 10),
        end: line.end
            ? new Date(Date.parse(arrival) + dayOffset(line.end) * 86400000)
                  .toISOString()
                  .slice(0, 10)
            : '',
    }));
}
function saveCurrentAsTemplate() {
    templateForm.template_name = templateForm.template_name.trim();
    templateForm.program = copyTripProgram(program.program);
    templateForm.post(update.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: () => {
            templateForm.reset('template_name');
        },
    });
}
const steps = [
    ['Lead & Assignment', 'Sales Manager'],
    ['Trip Program', 'Sales Rep'],
    ['Manager Approval', 'Sales Manager'],
    ['Client Accepted', 'Sales Rep'],
    ['Down Payment Confirmed', 'Accounting'],
    ['Booking & Costs', 'Reservation'],
    ['Vendor Payments', 'Accounting'],
    ['All Paid · Trip Running', 'Waiting for trip end'],
    ['Confirmed Trip', 'Accounting'],
];
const roleNames = (page.props.flow as { roles: Record<string, string> }).roles;
const roleLabel = computed(
    () =>
        roleNames[String(page.props.auth.user.role_key)] ??
        page.props.auth.user.role,
);
const nights = computed(
    () => nightsBetween(requirements.arrival, requirements.departure),
);
const itinerary = computed(() =>
    requirementsEditable.value
        ? requirements.itinerary
        : (props.trip.itinerary ?? []),
);
function setNights(event: Event) {
    const days = (event.target as HTMLInputElement).valueAsNumber;
    if (Number.isInteger(days) && days > 0 && days <= 365) {
        requirements.departure = dateAfter(requirements.arrival, days);
    }
}
function addDay() {
    requirements.itinerary.push({
        city: '',
        title: '',
        description: '',
        meals: '',
    });
}
function fillDays() {
    for (let offset = 0; offset <= nights.value; offset++) {
        const date = dateAfter(requirements.arrival, offset);
        const hotel = program.program.find(
            (line) =>
                line.kind === 'hotel' && line.date <= date && line.end > date,
        );
        const activities = program.program.filter(
            (line) => line.kind === 'activity' && line.date === date,
        );
        const city = hotel?.city || activities[0]?.city || '';
        requirements.itinerary.push({
            city,
            title:
                offset === 0
                    ? city
                        ? `Arrival in ${city}`
                        : 'Arrival'
                    : offset === nights.value
                      ? 'Departure'
                      : activities[0]?.name || city,
            description: activities
                .map((line) => line.name)
                .filter(Boolean)
                .join(' · '),
            meals: '',
        });
    }
}
function moveDayUp(index: number) {
    const [day] = requirements.itinerary.splice(index, 1);
    requirements.itinerary.splice(index - 1, 0, day);
}
const stages: Record<string, number> = {
    new: 0,
    quotation: 1,
    changes: 1,
    pending_approval: 2,
    approved: 3,
    accepted: 4,
    sales_order: 5,
    booked: 6,
    completed: 9,
    lost: 0,
};
const currentStage = computed(() =>
    props.trip.stage === 'booked' && props.trip.all_paid
        ? 7
        : stages[props.trip.stage],
);
const money = (cents: number) => `$${(cents / 100).toLocaleString()}`;
const roleHint = computed(() => {
    const role = String(page.props.auth.user.role),
        stage = props.trip.stage;
    if (stage === 'lost')
        return 'This lead was marked as lost. A Sales Manager can assign it again.';
    if (role === 'rep')
        return editable.value
            ? 'You build the trip program and set the trip price the client pays in the quotation. Costs and profit are not shown to you.'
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
const documentMode = ref<'quotation' | 'confirmation'>('quotation');
const documentDialog = ref<HTMLDialogElement | null>(null);
const documentContent = ref<HTMLElement | null>(null);
const quotationIssuedAt = computed(
    () =>
        props.trip.history?.findLast(
            (entry) => entry.message === 'Approve completed.',
        )?.at ?? props.trip.created_at,
);
function openDocument(mode: typeof documentMode.value) {
    documentMode.value = mode;
    documentDialog.value?.showModal();
}
function downloadQuotation() {
    if (!documentContent.value) return;
    const documentHtml = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Export quotation</title>
<style>
body { max-width: 900px; margin: 30px auto; }
${quotationCss}
</style>
</head>
<body>${documentContent.value.innerHTML}</body>
</html>`;
    const url = URL.createObjectURL(
        new Blob([documentHtml], { type: 'text/html' }),
    );
    const link = document.createElement('a');
    link.href = url;
    const clientName = props.trip.name
        .replace(/[^\p{L}\p{N}]+/gu, '_')
        .replace(/^_|_$/g, '');
    link.download = `Quotation-L-${props.trip.id}${clientName ? '_' + clientName : ''}.html`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
async function copyQuotation() {
    if (documentContent.value) {
        try {
            await navigator.clipboard.writeText(
                documentContent.value.innerText,
            );
            copyFeedback.value = 'Copied';
        } catch {
            copyFeedback.value = 'Copy unavailable';
        }
    }
}
const copyFeedback = ref('Copy text');
const printDocument = () => window.print();
</script>
<template>
    <div class="trip-file">
        <Head :title="`L-${trip.id} · ${trip.name}`" />
        <p class="flow-muted trip-breadcrumbs no-print">
            Dashboard / Files /
            {{
                trip.order_code
                    ? 'Sales Order ' + trip.order_code
                    : 'Lead L-' + trip.id
            }}
        </p>
        <div class="lead-viewing no-print">
            <FlowIcon name="lock" :size="16" /> Viewing as
            <b>{{ page.props.auth.user.name }} ({{ roleLabel }})</b> —
            {{ roleHint }}
        </div>
        <div class="flow-card lead-overview no-print">
            <div class="sales-heading flow-file-heading">
                <h1>
                    {{ trip.name }}
                    <FlowStage
                        :stage="trip.stage"
                        :all-paid="trip.all_paid"
                    /><span
                        class="sales-badge"
                        style="background: #f1f5f9; color: #475569"
                        >{{
                            trip.order_code
                                ? 'Order ' + trip.order_code
                                : 'L-' + trip.id
                        }}</span
                    ><span
                        v-if="trip.customer_code"
                        class="sales-badge stage-won"
                        >Customer {{ trip.customer_code }}</span
                    ><small
                        class="flow-muted"
                        style="
                            display: block;
                            font-weight: 400;
                            margin-top: 4px;
                        "
                        >{{ trip.phone }} · {{ trip.email }} ·
                        {{ trip.country || '—' }} · {{ trip.language }}</small
                    >
                </h1>
                <div class="lead-header-meta">
                    <div>
                        <label>Owner</label
                        ><template
                            v-if="
                                can('trips.assign.assign') &&
                                ['new', 'quotation', 'changes'].includes(
                                    trip.stage,
                                )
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
                            ><small>{{
                                trip.owner?.team || '—'
                            }}</small></template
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
                            >{{
                                String(Math.floor(sla / 60)).padStart(2, '0')
                            }}:{{ String(sla % 60).padStart(2, '0') }} left</b
                        ><b v-else style="font-size: 18px"
                            >${{ (trip.price_cents / 100).toLocaleString() }}</b
                        >
                    </div>
                    <MoveLeadToTrash v-if="trip.can_delete_lead" :lead-id="trip.id" />
                </div>
            </div>
            <div class="sales-stepper">
                <div
                    v-for="(step, i) in steps"
                    :key="step[0]"
                    class="sales-step"
                    :class="{
                        current: i === currentStage,
                        done: i < currentStage,
                    }"
                >
                    <div class="step-dot">
                        {{ i < currentStage ? '✓' : i + 1 }}
                    </div>
                    <div class="step-title">{{ step[0] }}</div>
                    <div class="step-owner">{{ step[1] }}</div>
                </div>
            </div>
        </div>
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
        <div
            v-if="trip.stage === 'changes' && trip.manager_note"
            class="lead-return-note no-print"
        >
            Returned for changes: {{ trip.manager_note }}
        </div>
        <section class="flow-card">
            <h2>
                1. Trip requirements<span class="hint">{{
                    requirementsEditable
                        ? 'Feeds the quotation and operations automatically'
                        : 'Locked after the quotation is submitted'
                }}</span>
            </h2>
            <form
                class="flow-body"
                @submit.prevent="
                    requirements.post(update.url(trip.id), {
                        preserveScroll: true,
                    })
                "
            >
                <div class="lead-requirements">
                    <label
                        >Destination<select
                            v-if="requirementsEditable"
                            v-model="requirements.destination"
                        >
                            <option value="" disabled>
                                Choose a destination
                            </option>
                            <option>Egypt — Cairo &amp; Luxor</option>
                            <option>Jordan — Amman &amp; Petra</option>
                            <option>Egypt + Jordan (combined)</option>
                            <option>Saudi — AlUla &amp; Riyadh</option>
                            <option
                                v-if="
                                    requirements.destination &&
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
                            v-if="requirementsEditable"
                            v-model="requirements.arrival"
                            type="date"
                        /><b v-else>{{ trip.arrival || '—' }}</b></label
                    ><label
                        >Departure<input
                            v-if="requirementsEditable"
                            v-model="requirements.departure"
                            type="date"
                        /><b v-else>{{ trip.departure || '—' }}</b></label
                    ><label
                        >Duration
                        <span
                            v-if="requirementsEditable"
                            class="duration-input"
                        >
                            <input
                                type="number"
                                min="1"
                                max="365"
                                :value="nights || ''"
                                @change="setNights"
                            />
                            <span
                                >nights
                                <span class="flow-muted"
                                    >=
                                    {{ nights > 0 ? nights + 1 : '—' }}
                                    days</span
                                ></span
                            >
                        </span>
                        <small v-if="requirementsEditable"
                            >Change it and the departure date moves.</small
                        >
                        <b v-else class="lead-auto">{{
                            nights > 0
                                ? `${nights + 1} days / ${nights} nights`
                                : 'Check the dates'
                        }}</b> </label
                    ><label
                        >Travelers<b class="lead-auto"
                            >{{ trip.adults }} adults ·
                            {{ trip.children }} children</b
                        ></label
                    ><label
                        >Trip price — what the client pays
                        <b class="requirements-price">{{
                            (
                                requirementsEditable
                                    ? program.price_cents
                                    : trip.price_cents
                            )
                                ? money(
                                      requirementsEditable
                                          ? program.price_cents
                                          : trip.price_cents,
                                  )
                                : '—'
                        }}</b>
                        <small>Typed by Sales in the quotation</small> </label
                    ><label
                        >Client budget<input
                            v-if="requirementsEditable"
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
                            v-if="requirementsEditable"
                            v-model="requirements.hotel_level"
                        >
                            <option>5 Stars Luxury</option>
                            <option>4 Stars Superior</option>
                            <option>Boutique / Nile Cruise</option></select
                        ><b v-else>{{ trip.hotel_level }}</b></label
                    ><label
                        >Interest<input
                            v-if="requirementsEditable"
                            v-model="requirements.interest"
                            maxlength="255"
                        /><b v-else>{{
                            trip.interest || trip.destination
                        }}</b></label
                    ><label style="grid-column: span 2"
                        >Trip notes &amp; preferences<input
                            v-if="requirementsEditable"
                            v-model="requirements.notes"
                            placeholder="e.g. honeymoon, wheelchair, early check-in"
                        /><b v-else>{{ trip.notes || '—' }}</b></label
                    >
                </div>
                <div class="itinerary-heading">
                    <div>
                        <b
                            ><FlowIcon name="map" :size="15" /> Itinerary — day
                            by day</b
                        >
                        <p class="flow-muted">
                            {{
                                requirementsEditable
                                    ? 'Add, remove or edit days. The client reads this in the quotation.'
                                    : 'What the client reads in the quotation.'
                            }}
                        </p>
                    </div>
                    <div v-if="requirementsEditable" class="sales-actions">
                        <button
                            v-if="
                                !itinerary.length && nights > 0 && nights < 365
                            "
                            type="button"
                            class="flow-button"
                            @click="fillDays"
                        >
                            Create {{ nights + 1 }} days from the trip dates
                        </button>
                        <button
                            type="button"
                            class="flow-button"
                            :disabled="itinerary.length >= 365"
                            @click="addDay"
                        >
                            <FlowIcon name="plus" :size="14" /> Add day
                        </button>
                    </div>
                </div>
                <p
                    v-if="
                        itinerary.length &&
                        nights > 0 &&
                        itinerary.length !== nights + 1
                    "
                    class="flow-error"
                >
                    The itinerary has {{ itinerary.length }} day(s) but the trip
                    is {{ nights + 1 }} days.
                </p>
                <p v-if="!itinerary.length" class="flow-empty">
                    No days yet.{{
                        requirementsEditable
                            ? ' Press “+ Add day” to write the first day.'
                            : ''
                    }}
                </p>
                <div
                    v-for="(day, i) in itinerary"
                    :key="i"
                    class="itinerary-day"
                >
                    <div class="itinerary-number">
                        <b>Day {{ i + 1 }}</b>
                        <p class="flow-muted">
                            {{ dateAfter(requirements.arrival, i) }}
                        </p>
                        <p v-if="!requirementsEditable">{{ day.city }}</p>
                    </div>
                    <div class="itinerary-content">
                        <template v-if="requirementsEditable">
                            <div class="itinerary-fields">
                                <input
                                    v-model="day.city"
                                    placeholder="City"
                                    aria-label="City"
                                />
                                <input
                                    v-model="day.title"
                                    placeholder="Day title, e.g. Arrival in Cairo"
                                    aria-label="Day title"
                                />
                            </div>
                            <textarea
                                v-model="day.description"
                                rows="2"
                                placeholder="What happens this day — transfers, visits, hotel…"
                                aria-label="Day description"
                            />
                            <label class="flow-muted itinerary-meals"
                                >Meals
                                <input
                                    v-model="day.meals"
                                    placeholder="e.g. Breakfast, Dinner"
                            /></label>
                        </template>
                        <template v-else>
                            <b>{{ day.title || '—' }}</b>
                            <p class="itinerary-description">
                                {{ day.description }}
                            </p>
                            <p v-if="day.meals" class="flow-muted">
                                Meals: {{ day.meals }}
                            </p>
                        </template>
                    </div>
                    <div v-if="requirementsEditable" class="itinerary-controls">
                        <button
                            v-if="i"
                            type="button"
                            aria-label="Move day up"
                            @click="moveDayUp(i)"
                        >
                            ↑
                        </button>
                        <button
                            type="button"
                            aria-label="Remove day"
                            @click="requirements.itinerary.splice(i, 1)"
                        >
                            ×
                        </button>
                    </div>
                </div>
                <p
                    v-for="(error, key) in requirements.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <button
                    v-if="requirementsEditable"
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
            :departure="trip.departure ?? ''"
            :travelers="trip.travelers || []"
            :editable="
                can('trips.file.edit_travelers') && trip.stage !== 'completed'
            "
            :can-verify="
                can('trips.file.verify_traveler') && trip.stage !== 'completed'
            "
            :can-upload="
                can('trips.file.upload_passport') && trip.stage !== 'completed'
            "
            :can-download="can('trips.file.download_passport')"
        />
        <section class="flow-card">
            <h2>
                3. Quotation — trip program
                <span v-if="editable" class="hint quote-templates">
                    Quick templates:
                    <button
                        v-for="template in templates"
                        :key="template.id"
                        type="button"
                        class="flow-button"
                        :disabled="!trip.arrival"
                        @click="useTemplate(template)"
                    >
                        {{ template.name }}
                    </button>
                </span>
                <span v-else class="hint">Locked after it is submitted</span>
            </h2>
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
                        <table class="flow-table quotation-table">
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
                                    <th>Cost from price list</th>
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
                                            <template
                                                v-if="
                                                    line.custom_catalog
                                                "
                                            >
                                                <input
                                                    v-model="line.name"
                                                    :placeholder="
                                                        kind === 'hotel'
                                                            ? 'Enter hotel name'
                                                            : 'Enter activity name'
                                                    "
                                                    style="min-width: 210px"
                                                />
                                                <button
                                                    type="button"
                                                    class="flow-button"
                                                    style="margin-top: 4px"
                                                    @click="
                                                        line.custom_catalog = false;
                                                        line.name = '';
                                                    "
                                                >
                                                    Choose from list
                                                </button>
                                            </template>
                                            <select
                                                v-else
                                                :value="selectedCatalogKey(line)"
                                                style="min-width: 210px"
                                                @change="
                                                    chooseProgramItem(
                                                        line,
                                                        kind,
                                                        (
                                                            $event.target as HTMLSelectElement
                                                        ).value,
                                                    )
                                                "
                                            >
                                                <option value="" disabled>
                                                    {{
                                                        kind === 'hotel'
                                                            ? 'Select a hotel'
                                                            : 'Select an activity'
                                                    }}
                                                </option>
                                                <option v-if="line.name && selectedCatalogKey(line) === line.name" :value="line.name">
                                                    {{ line.name }} (existing custom service)
                                                </option>
                                                <option v-for="item in catalogChoices(kind)" :key="item.key" :value="item.key">
                                                    {{ item.name }}{{ item.city ? ' · ' + item.city : '' }}
                                                </option>
                                                <option value="__custom__">
                                                    + Enter manually
                                                </option>
                                            </select>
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
                                                <div
                                                    v-if="
                                                        line.room_list?.length
                                                    "
                                                    class="room-editor"
                                                >
                                                    <div
                                                        v-for="(
                                                            room, roomIndex
                                                        ) in line.room_list"
                                                        :key="roomIndex"
                                                        class="room-row"
                                                    >
                                                        <span
                                                            >R{{
                                                                roomIndex + 1
                                                            }}</span
                                                        >
                                                        <input
                                                            v-model="
                                                                room.category
                                                            "
                                                            :list="
                                                                'catalog-rooms-' +
                                                                i
                                                            "
                                                            placeholder="Category"
                                                            aria-label="Room category"
                                                            @input="
                                                                syncRoomSummary(
                                                                    line,
                                                                )
                                                            "
                                                        />
                                                        <select
                                                            v-model="room.type"
                                                            aria-label="Room type"
                                                            @change="
                                                                syncRoomSummary(
                                                                    line,
                                                                )
                                                            "
                                                        >
                                                            <option v-if="!roomTypes(line).some(({ name }) => name === room.type)" :value="room.type">
                                                                {{ room.type }} · {{ roomType(line, room.type)?.capacity ?? '—' }}
                                                            </option>
                                                            <option v-for="type in roomTypes(line)" :key="type.name" :value="type.name">
                                                                {{ type.name }} · {{ type.capacity }}
                                                            </option>
                                                        </select>
                                                        <button
                                                            v-if="
                                                                line.room_list
                                                                    .length > 1
                                                            "
                                                            type="button"
                                                            aria-label="Remove room"
                                                            @click="
                                                                removeRoom(
                                                                    line,
                                                                    roomIndex,
                                                                )
                                                            "
                                                        >
                                                            ×
                                                        </button>
                                                    </div>
                                                    <p
                                                        v-if="
                                                            totalRoomCapacity(
                                                                line,
                                                            ) < trip.adults
                                                        "
                                                        class="flow-error"
                                                    >
                                                        Rooms fit
                                                        {{
                                                            totalRoomCapacity(
                                                                line,
                                                            )
                                                        }}
                                                        &lt;
                                                        {{ trip.adults }} adults
                                                    </p>
                                                </div>
                                                <input
                                                    v-else
                                                    v-model="line.rooms"
                                                    placeholder="Category · type"
                                                    aria-label="Rooms"
                                                />
                                                <datalist
                                                    :id="'catalog-rooms-' + i"
                                                >
                                                    <option
                                                        v-for="category in hotels.find(
                                                            (hotel) =>
                                                                hotel.name ===
                                                                line.name,
                                                        )?.room_categories ||
                                                        []"
                                                        :key="category"
                                                        :value="category"
                                                    />
                                                </datalist>
                                                <button
                                                    v-if="
                                                        line.room_list?.length
                                                    "
                                                    type="button"
                                                    class="flow-button room-add"
                                                    :disabled="
                                                        line.room_list.length >=
                                                        30
                                                    "
                                                    @click="addRoom(line)"
                                                >
                                                    + Add room
                                                </button>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="flow-button room-add"
                                                    @click="addRoom(line)"
                                                >
                                                    Set room categories
                                                </button>
                                            </td></template
                                        >
                                        <td v-else>
                                            <input
                                                v-model="line.pax"
                                                type="number"
                                                min="1"
                                                style="width: 70px"
                                            />
                                        </td>
                                        <td style="min-width:165px">
                                            <template v-if="catalogCosts[i].manual">
                                                <span class="sales-badge stage-purple">Manual cost</span>
                                                <input :value="line.manual_estimate_cents ? line.manual_estimate_cents / 100 : ''" type="number" min="0" step="0.01" aria-label="Manual service cost" placeholder="Cost $" @input="line.manual_estimate_cents = inputCents($event)" />
                                            </template>
                                            <template v-else>
                                                <label v-for="supplement in (catalogHotel(line)?.supplements ?? []).filter(({ date }) => !date)" :key="supplement.name" style="display:block;font-size:12px">
                                                    <input :checked="line.hotel_supplements?.includes(supplement.name)" type="checkbox" style="width:auto" @change="toggleSupplement(line, supplement.name, $event)" />
                                                    {{ supplement.name }}
                                                </label>
                                                <div v-for="supplement in catalogCosts[i].supplements" :key="supplement.name" class="flow-muted">{{ supplement.name }} · {{ dollars(supplement.cost) }}</div>
                                                <b v-if="catalogCosts[i].missing" class="flow-error">{{ line.kind === 'hotel' ? 'Ask Reservation to add the missing rate' : 'No cost — ask Reservation' }}</b>
                                                <b v-else>{{ dollars(catalogCosts[i].total) }}</b>
                                            </template>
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
                                        :colspan="kind === 'hotel' ? 9 : 7"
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
            </div>
            <template v-else v-for="kind in ['hotel', 'activity']" :key="kind">
                <h3 class="quote-subheading">
                    <FlowIcon
                        :name="kind === 'hotel' ? 'hotel' : 'map'"
                        :size="15"
                    />
                    {{
                        kind === 'hotel'
                            ? 'Hotels — accommodation'
                            : 'Activities'
                    }}
                </h3>
                <div class="flow-scroll">
                    <table class="flow-table quotation-table">
                        <thead>
                            <tr>
                                <th>City</th>
                                <th>
                                    {{
                                        kind === 'hotel' ? 'Hotel' : 'Activity'
                                    }}
                                </th>
                                <th>
                                    {{ kind === 'hotel' ? 'Check-in' : 'Date' }}
                                </th>
                                <template v-if="kind === 'hotel'"
                                    ><th>Check-out</th>
                                    <th>Nights</th>
                                    <th>Rooms — category · type</th></template
                                >
                                <th v-else>Pax</th>
                                <th>Note</th>
                                <th v-if="can('seeCost')">Cost</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(line, i) in (trip.program || []).filter(
                                    (service) => service.kind === kind,
                                )"
                                :key="i"
                            >
                                <td>{{ line.city }}</td>
                                <td><b>{{ line.name }}</b></td>
                                <td>{{ line.date }}</td>
                                <template v-if="kind === 'hotel'"
                                    ><td>{{ line.end }}</td>
                                    <td>
                                        {{
                                            nightsBetween(line.date, line.end)
                                        }}
                                    </td>
                                    <td>{{ line.rooms }}</td></template
                                >
                                <td v-else>{{ line.pax }}</td>
                                <td>{{ line.note || '—' }}</td>
                                <td v-if="can('seeCost')">
                                    {{
                                        line.cost_cents
                                            ? money(line.cost_cents)
                                            : '—'
                                    }}
                                </td>
                            </tr>
                            <tr
                                v-if="
                                    !(trip.program || []).some(
                                        (line) => line.kind === kind,
                                    )
                                "
                            >
                                <td
                                    :colspan="
                                        (kind === 'hotel' ? 7 : 5) +
                                        Number(can('seeCost'))
                                    "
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
                </div>
            </template>
            <div class="trip-total">
                <div>
                    <div
                        v-if="can('seeCost') && trip.order_code"
                        class="trip-small"
                    >
                        Total cost <b>{{ money(bookedCostsCents) }}</b>
                    </div>
                    <label class="trip-price-label"
                        >Trip price — what the client pays (whole trip)
                        <input
                            v-if="editable"
                            class="trip-price-input"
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
                            "
                        />
                        <b v-else class="trip-price-display">{{
                            trip.price_cents
                                ? money(trip.price_cents)
                                : 'Not priced yet'
                        }}</b>
                    </label>
                    <div
                        v-if="can('seeCost') && trip.order_code"
                        class="trip-small"
                    >
                        Profit
                        <b>{{
                            money(trip.price_cents - bookedCostsCents)
                        }}</b> <span class="flow-muted"
                            >= trip price − total cost</span
                        >
                    </div>
                </div>
                <div v-if="editable" class="sales-actions">
                    <button class="flow-button" @click="add('hotel')">
                        <FlowIcon name="plus" :size="14" /> Add hotel
                    </button>
                    <button class="flow-button" @click="add('activity')">
                        <FlowIcon name="plus" :size="14" /> Add activity
                    </button>
                    <button class="flow-button" @click="add('activity', true)">
                        <FlowIcon name="plus" :size="14" /> Custom service
                    </button>
                    <button
                        class="flow-button"
                        :disabled="program.processing || !program.isDirty"
                        @click="
                            program.post(update.url(trip.id), {
                                preserveScroll: true,
                            })
                        "
                    >
                        Save program
                    </button>
                    <button
                        v-if="
                            can('trips.quotations.submit') &&
                            ['quotation', 'changes'].includes(trip.stage)
                        "
                        class="flow-button primary"
                        :disabled="
                            action.processing ||
                            program.processing ||
                            program.isDirty ||
                            requirements.isDirty
                        "
                        @click="run('submit')"
                    >
                        Submit to Sales Manager
                    </button>
                </div>
                <div
                    v-else-if="
                        can('trips.quotations.submit') &&
                        ['quotation', 'changes'].includes(trip.stage)
                    "
                    class="sales-actions"
                >
                    <button
                        class="flow-button primary"
                        :disabled="action.processing"
                        @click="run('submit')"
                    >
                        Submit to Sales Manager
                    </button>
                </div>
                <div
                    v-else-if="
                        trip.stage === 'pending_approval' &&
                        (can('trips.approvals.approve') ||
                            can('trips.approvals.return'))
                    "
                    class="sales-actions"
                >
                    <input
                        v-model="reviewNote"
                        placeholder="Note (required to send it back)"
                        aria-label="Review note"
                    />
                    <button
                        v-if="can('trips.approvals.return')"
                        class="flow-button"
                        :disabled="action.processing || !reviewNote.trim()"
                        @click="run('return')"
                    >
                        Return to Sales
                    </button>
                    <button
                        v-if="can('trips.approvals.approve')"
                        class="flow-button button-green"
                        :disabled="action.processing"
                        @click="run('approve')"
                    >
                        Approve quotation
                    </button>
                </div>
                <span
                    v-else-if="trip.stage === 'pending_approval'"
                    class="flow-muted trip-small"
                    >Waiting for Sales Manager approval.</span
                >
                <div
                    v-else-if="
                        [
                            'approved',
                            'accepted',
                            'sales_order',
                            'booked',
                            'completed',
                        ].includes(trip.stage)
                    "
                    class="sales-actions"
                >
                    <button
                        v-if="can('trips.quotations.export')"
                        class="flow-button"
                        @click="openDocument('quotation')"
                    >
                        Export quotation
                    </button>
                    <button
                        v-if="
                            can('trips.quotations.accept') &&
                            trip.stage === 'approved'
                        "
                        class="flow-button primary"
                        :disabled="action.processing"
                        @click="run('accept')"
                    >
                        Client accepted → create payment plan
                    </button>
                </div>
            </div>
            <div
                v-if="
                    can('trips.quotations.create_template') &&
                    ['new', 'quotation', 'changes'].includes(trip.stage)
                "
                class="trip-total template-footer"
            >
                <p class="flow-muted trip-small">
                    Built your own program? Save it to reuse from Quick
                    templates.
                </p>
                <div class="sales-actions">
                    <input
                        v-model="templateForm.template_name"
                        placeholder="Program name, e.g. Nile Honeymoon 6D"
                        aria-label="Program name"
                    />
                    <button
                        v-if="can('trips.quotations.create_template')"
                        type="button"
                        class="flow-button"
                        :disabled="
                            templateForm.processing ||
                            !program.program.length ||
                            !templateForm.template_name.trim()
                        "
                        @click="saveCurrentAsTemplate"
                    >
                        Save as template
                    </button>
                </div>
            </div>
            <div
                v-if="
                    Object.keys(program.errors).length ||
                    Object.keys(templateForm.errors).length
                "
                class="flow-body"
            >
                <p
                    v-for="(error, key) in program.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <p
                    v-for="(error, key) in templateForm.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
            </div>
        </section>
        <TripPaymentPlan :trip="trip" :permissions="permissions" />
        <p
            v-for="(error, key) in action.errors"
            :key="key"
            class="flow-error no-print"
        >
            {{ error }}
        </p>
        <TripReservation
            :trip="trip"
            :permissions="permissions"
            :vendors="reservationVendors"
            :partners="reservationPartners"
            :hotels="hotels"
            :activities="activities"
            :booked-costs-cents="bookedCostsCents"
            @confirmation="openDocument('confirmation')"
        />
        <TripAccounting
            :trip="trip"
            :permissions="permissions"
            :expenses="tripExpenses"
            :vendors="accountingVendors"
        />
        <section v-if="trip.stage === 'completed'" class="flow-card no-print">
            <h2>
                <FlowIcon name="check" :size="16" /> Confirmed trip — trip
                details <span class="hint">Order {{ trip.order_code }}</span>
            </h2>
            <div class="flow-body completed-summary">
                <div>
                    <b>Quotation</b>
                    <p>
                        {{ trip.program?.length || 0 }} services · selling
                        {{ money(trip.price_cents) }}
                    </p>
                </div>
                <div v-for="kind in ['hotel', 'activity']" :key="kind">
                    <b>{{
                        kind === 'hotel' ? 'Hotel bookings' : 'Activities'
                    }}</b>
                    <p
                        v-for="(line, i) in (trip.program || []).filter(
                            (service) => service.kind === kind,
                        )"
                        :key="i"
                    >
                        {{ line.name }}<br /><span class="flow-muted"
                            >conf {{ line.confirmation || '—' }} · {{ line.date
                            }}{{ line.end ? '–' + line.end : '' }}</span
                        >
                    </p>
                </div>
                <div v-if="can('seePlan')">
                    <b>Invoices &amp; payments</b>
                    <p v-for="(payment, i) in trip.payments" :key="i">
                        {{ payment.label }} {{ money(payment.amount_cents) }}
                    </p>
                </div>
            </div>
        </section>
        <section v-if="trip.stage === 'lost'" class="flow-card no-print">
            <h2>
                Lost lead
                <span v-if="latestLost" class="hint"
                    >{{ latestLost.at }} · by {{ latestLost.by }}</span
                >
            </h2>
            <div class="flow-body">
                <span v-if="latestLost" class="sales-badge stage-red">{{
                    latestLost.lost?.reason
                }}</span>
                <p>{{ latestLost?.lost?.note }}</p>
                <div v-if="can('trips.lost.reopen')" class="sales-actions">
                    <select
                        v-model="action.owner_id"
                        aria-label="Assign again to"
                    >
                        <option value="" disabled>Assign again to…</option>
                        <option
                            v-for="rep in reps"
                            :key="rep.id"
                            :value="rep.id"
                        >
                            {{ rep.name }} · {{ rep.team }}
                        </option>
                    </select>
                    <button
                        class="flow-button"
                        :disabled="!action.owner_id || action.processing"
                        @click="run('reopen')"
                    >
                        Assign again
                    </button>
                </div>
            </div>
        </section>
        <section
            v-if="followupOpen || followups.length"
            class="flow-card no-print"
        >
            <h2>
                Follow-ups — where we are with the client
                <span v-if="followupOpen" class="hint">{{
                    followups[0]?.followup?.next_date
                        ? `Next: ${followups[0].followup.next_step || 'Contact the client'} · ${followups[0].followup.next_date}`
                        : 'No next step planned'
                }}</span>
            </h2>
            <div class="flow-body">
                <form
                    v-if="can('trips.file.create_followup') && followupOpen"
                    class="followup-form lead-requirements"
                    @submit.prevent="
                        followup.post(update.url(trip.id), {
                            preserveScroll: true,
                            onSuccess: () =>
                                followup.reset(
                                    'note',
                                    'next_date',
                                    'next_step',
                                ),
                        })
                    "
                >
                    <label
                        >How
                        <select v-model="followup.channel">
                            <option>Call</option>
                            <option>WhatsApp</option>
                            <option>Email</option>
                            <option>Meeting</option>
                        </select></label
                    >
                    <label class="followup-outcome"
                        >Where we are with the client
                        <select v-model="followup.outcome">
                            <option>
                                Interested — waiting for our quotation
                            </option>
                            <option>Received the quotation — thinking</option>
                            <option>Asked for changes</option>
                            <option>
                                Comparing prices with other companies
                            </option>
                            <option>
                                Waiting for family / group to decide
                            </option>
                            <option>Ready to pay</option>
                            <option>No reply yet</option>
                        </select>
                    </label>
                    <label class="followup-note"
                        >What happened
                        <input
                            v-model="followup.note"
                            required
                            placeholder="e.g. Called her — she wants one night less in Cairo"
                    /></label>
                    <label
                        >Next follow-up
                        <input v-model="followup.next_date" type="date"
                    /></label>
                    <label class="followup-next"
                        >Next step
                        <input
                            v-model="followup.next_step"
                            placeholder="e.g. Send the updated quotation"
                    /></label>
                    <button
                        class="flow-button primary"
                        :disabled="followup.processing || !followup.note.trim()"
                    >
                        Save follow-up
                    </button>
                    <p
                        v-for="(error, key) in followup.errors"
                        :key="key"
                        class="flow-error followup-note"
                    >
                        {{ error }}
                    </p>
                </form>
                <p v-if="!followups.length" class="flow-empty">
                    No follow-ups yet.
                </p>
                <div
                    v-for="(entry, i) in followups"
                    :key="i"
                    class="activity-entry"
                >
                    <div>
                        <span class="flow-muted"
                            >{{ entry.at }} · {{ entry.followup?.channel }} ·
                            {{ entry.by }}</span
                        > <span
                            v-if="entry.followup?.outcome"
                            class="sales-badge stage-blue"
                            >{{ entry.followup.outcome }}</span
                        >
                    </div>
                    <p>{{ entry.message }}</p>
                    <p v-if="entry.followup?.next_date" class="flow-muted">
                        Next:
                        {{ entry.followup.next_step || 'Contact the client' }} —
                        {{ entry.followup.next_date }}
                    </p>
                </div>
                <template
                    v-if="
                        can('trips.lost.mark_lost') &&
                        followupOpen &&
                        !trip.order_code
                    "
                >
                    <button
                        v-if="!showLostForm"
                        class="lost-link"
                        @click="showLostForm = true"
                    >
                        Mark this lead as lost…
                    </button>
                    <form
                        v-else
                        class="followup-form lost-form lead-requirements"
                        @submit.prevent="
                            lost.post(update.url(trip.id), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    showLostForm = false;
                                    lost.reset();
                                },
                            })
                        "
                    >
                        <label
                            >Reason
                            <select v-model="lost.reason">
                                <option>Price too high</option>
                                <option>Booked with another company</option>
                                <option>No reply from client</option>
                                <option>Changed travel plans</option>
                                <option>Budget too low</option>
                                <option>Dates not available</option>
                                <option>Other</option>
                            </select></label
                        >
                        <label class="followup-next"
                            >Details
                            <input
                                v-model="lost.note"
                                placeholder="e.g. Booked with another agency"
                        /></label>
                        <div class="sales-actions">
                            <button
                                class="flow-button primary"
                                :disabled="lost.processing"
                            >
                                Mark as lost</button
                            ><button
                                type="button"
                                class="flow-button"
                                @click="showLostForm = false"
                            >
                                Cancel
                            </button>
                        </div>
                        <p
                            v-for="(error, key) in lost.errors"
                            :key="key"
                            class="flow-error followup-note"
                        >
                            {{ error }}
                        </p>
                    </form>
                </template>
            </div>
        </section>
        <section class="flow-card no-print">
            <h2>
                Activity log
                <span class="hint"
                    >Every hand-over is recorded automatically</span
                >
            </h2>
            <div class="flow-body">
                <p
                    v-for="(entry, i) in [...(trip.history || [])].reverse()"
                    :key="i"
                    class="activity-entry"
                >
                    <span class="flow-muted">{{ entry.at }}</span> ·
                    <b>{{ entry.by }}</b> — {{ entry.message }}
                </p>
            </div>
        </section>
        <dialog
            ref="documentDialog"
            :aria-label="
                documentMode === 'quotation'
                    ? 'Export quotation'
                    : 'Confirmation letter'
            "
            class="trip-document"
            :class="{ 'trip-quotation': documentMode === 'quotation' }"
            @close="copyFeedback = 'Copy text'"
        >
            <header class="trip-document-actions">
                <b>{{
                    documentMode === 'quotation'
                        ? 'Export quotation'
                        : 'Confirmation letter'
                }}</b>
                <div class="sales-actions">
                    <button
                        v-if="documentMode === 'quotation'"
                        class="flow-button"
                        @click="copyQuotation"
                    >
                        {{ copyFeedback }}
                    </button>
                    <button
                        v-if="documentMode === 'quotation'"
                        class="flow-button"
                        @click="downloadQuotation"
                    >
                        Download (.html)
                    </button>
                    <button class="flow-button primary" @click="printDocument">
                        Print / Save PDF
                    </button>
                    <button
                        class="flow-button"
                        @click="documentDialog?.close()"
                    >
                        Close
                    </button>
                </div>
            </header>
            <article
                v-if="documentMode === 'quotation'"
                ref="documentContent"
                class="flow-body"
            >
                <QuotationDocument
                    :trip="trip"
                    :company-name="page.props.system.company_name"
                    :issued-at="quotationIssuedAt"
                />
            </article>
            <article v-else class="flow-body trip-confirmation">
                <CompanyDocumentHeader />
                <h2>Confirmation letter {{ trip.order_code }}</h2>
                <p>{{ trip.name }} · {{ trip.destination }}</p>
                <p>
                    {{ trip.arrival }} → {{ trip.departure }} ·
                    {{ trip.adults }} adults · {{ trip.children }} children
                </p>
                <p v-if="trip.notes">{{ trip.notes }}</p>
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th>City</th>
                            <th>Dates</th>
                            <th>Rooms / travelers</th>
                            <th>Confirmation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(line, i) in trip.program" :key="i">
                            <td>{{ line.name }}</td>
                            <td>{{ line.city }}</td>
                            <td>
                                {{ line.date
                                }}{{ line.end ? ' → ' + line.end : '' }}
                            </td>
                            <td>{{ line.rooms || line.pax }}</td>
                            <td>
                                {{ line.confirmation || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <h3 v-if="trip.travelers?.length">Travelers</h3>
                <p v-if="trip.travelers?.length">
                    {{
                        trip.travelers
                            .map((traveler) => traveler.name)
                            .join(' · ')
                    }}
                </p>
                <h3 v-if="trip.itinerary?.length">Day-by-day itinerary</h3>
                <div
                    v-for="(day, i) in trip.itinerary"
                    :key="i"
                    class="itinerary-day"
                >
                    <div class="itinerary-number">
                        <b>Day {{ i + 1 }}</b>
                        <p>{{ dateAfter(trip.arrival, i) }}</p>
                        <p>{{ day.city }}</p>
                    </div>
                    <div>
                        <b>{{ day.title }}</b>
                        <p class="itinerary-description">
                            {{ day.description }}
                        </p>
                        <p v-if="day.meals">Meals: {{ day.meals }}</p>
                    </div>
                </div>
                <p>
                    <b>Trip price {{ money(trip.price_cents) }}</b
                    > · Paid in full
                </p>
                <CompanyDocumentFooter />
            </article>
        </dialog>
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

.trip-breadcrumbs {
    font-size: 12.5px;
    margin-bottom: 6px;
}
.lead-overview .flow-file-heading {
    border: 0;
}
.lead-overview .sales-stepper {
    border-top: 1px solid #eef0f3;
}
.lead-viewing b {
    color: #fff;
}
.lead-overview h1 .sales-badge {
    margin-left: 8px;
    vertical-align: middle;
}
.lead-return-note {
    padding: 10px 14px;
    margin-bottom: 14px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 10px;
    color: #9a3412;
}
.lead-requirements label {
    font-weight: 600;
}
.lead-requirements label small {
    font-size: 12px;
    font-weight: 400;
}
.lead-auto {
    border: 1px solid #e5e7eb;
}
.lead-requirements .requirements-price {
    font-size: 17px;
}
.duration-input,
.itinerary-fields,
.itinerary-meals {
    display: flex;
    align-items: center;
    gap: 6px;
}
.duration-input input {
    width: 80px;
}
.itinerary-heading {
    border-top: 1px solid #e8eaef;
    margin-top: 18px;
    padding-top: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.itinerary-heading b,
.quote-subheading {
    display: flex;
    align-items: center;
    gap: 8px;
}
.itinerary-heading p,
.trip-small,
.trip-price-label {
    font-size: 12px;
}
.itinerary-heading .sales-actions,
.trip-total .sales-actions,
.trip-document .sales-actions,
td .sales-actions {
    margin-top: 0;
}
.itinerary-day {
    display: flex;
    gap: 16px;
    padding: 12px 0;
    border-bottom: 1px dashed #e5e7eb;
}
.itinerary-day:last-of-type {
    border-bottom: 0;
}
.itinerary-number {
    min-width: 96px;
    border-left: 3px solid #a3161e;
    padding-left: 10px;
    font-size: 12px;
}
.itinerary-content {
    flex: 1;
}
.itinerary-fields input:first-child {
    max-width: 150px;
}
.itinerary-content textarea {
    margin-top: 6px;
    resize: vertical;
}
.itinerary-meals {
    margin-top: 4px;
    font-size: 12px;
}
.itinerary-meals input {
    max-width: 220px;
}
.itinerary-description {
    white-space: pre-line;
}
.itinerary-controls {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.itinerary-controls button {
    color: #6b7280;
    padding: 2px 8px;
}
.room-editor {
    min-width: 200px;
    display: grid;
    gap: 6px;
}
.room-row {
    display: grid;
    grid-template-columns: 22px minmax(80px, 1fr) 78px 22px;
    align-items: center;
    gap: 6px;
}
.room-row span,
.room-row button {
    color: #6b7280;
    font-size: 12px;
}
.room-row button {
    font-size: 18px;
}
.room-add {
    margin-top: 6px;
}
.quote-templates {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    align-items: center;
}
.quote-subheading {
    padding: 18px 20px 6px;
    font-weight: 700;
}
.trip-file .quotation-table td,
.trip-file .quotation-table th {
    padding-inline: 6px;
}
.trip-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 20px;
    background: #fafbfc;
    border-top: 1px solid #eef0f3;
}
.trip-total:last-child {
    border-radius: 0 0 12px 12px;
}
.trip-total .sales-actions input {
    width: 260px;
    max-width: 100%;
}
.trip-price-label {
    display: grid;
    gap: 3px;
    color: #6b7280;
}
.trip-price-display {
    color: #1f2433;
    font-size: 22px;
}
.trip-total .trip-price-input {
    border: 2px solid #a3161e;
    width: 170px;
    font-size: 18px;
    font-weight: 700;
    text-align: right;
}
.trip-total .button-green {
    background: #16a34a;
    border-color: #16a34a;
    color: #fff;
}
.template-footer {
    border-top-style: dashed;
}
.followup-form {
    padding: 10px 12px;
    border: 1px solid #e8eaef;
    border-radius: 10px;
    gap: 8px;
}
.followup-form button,
.followup-form .sales-actions {
    align-self: end;
    margin-top: 0;
}
.followup-outcome {
    grid-column: span 3;
}
.followup-note {
    grid-column: 1 / -1;
}
.followup-next {
    grid-column: span 2;
}
.lost-link {
    display: block;
    margin: 10px 0 0 auto;
    color: #b91c1c;
    font-size: 12px;
    font-weight: 600;
}
.lost-form {
    margin-top: 10px;
    background: #fff7f7;
    border-color: #fecaca;
}
@media (max-width: 900px) {
    .followup-outcome {
        grid-column: 1 / -1;
    }
}
.activity-entry {
    padding: 6px 0;
    border-bottom: 1px solid #f3f4f6;
    font-size: 12px;
}
.completed-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 14px;
    font-size: 12px;
}
.completed-summary > div {
    padding: 12px;
    border: 1px solid #e8eaef;
    border-radius: 10px;
}
.trip-document {
    margin: auto;
    width: min(900px, calc(100% - 24px));
    max-height: 90vh;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    background: #fff;
    color: #1f2433;
}
.trip-document::backdrop {
    background: #1f243380;
}
.trip-quotation {
    width: min(942px, calc(100% - 24px));
}
.trip-document-actions {
    position: sticky;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    background: #fff;
    border-bottom: 1px solid #e8eaef;
    padding: 14px 20px;
}
.trip-document article {
    overflow-x: auto;
}
.trip-confirmation h2 {
    font-size: 22px;
    font-weight: 700;
    margin-top: 10px;
}
.trip-confirmation h3 {
    margin-top: 14px;
    font-weight: 700;
}
.trip-confirmation table {
    margin-block: 12px;
}
@media print {
    .trip-file > :not(.trip-document),
    .trip-document-actions {
        display: none !important;
    }
    .trip-document[open] {
        position: static;
        margin: 0;
        width: 100%;
        max-width: none;
        max-height: none;
        border: 0;
        overflow: visible;
    }
    .trip-document::backdrop {
        display: none;
    }
    .itinerary-day {
        break-inside: avoid;
    }
}
</style>
