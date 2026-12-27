<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BookingDocument, {
    type BookingDocumentData,
} from '@/components/BookingDocument.vue';
import BookingTravelers, {
    type Traveler,
} from '@/components/BookingTravelers.vue';
import DestinationPicker from '@/components/DestinationPicker.vue';
import TailorMadeRequest from '@/components/TailorMadeRequest.vue';
import SeasonRates, {
    type Rate,
    type Supplement,
} from '@/components/SeasonRates.vue';
import FlowGuide from '@/components/FlowGuide.vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import B2bSalesReview from '@/components/B2bSalesReview.vue';
import B2bPartnerBookings from '@/components/B2bPartnerBookings.vue';
import { b2bDate, daysUntil, seasonTone } from '@/lib/b2b';
import { dateAfter } from '@/lib/tripProgram';
import {
    packageMethod as savePackage,
    book,
    decision,
    partner as savePartner,
    destroyPartner,
    payment as recordPayment,
    receipt,
    packageVisibility,
} from '@/routes/b2b';
type Package = {
    rates: Rate[] | null;
    supplements: Supplement[] | null;
    free_under: number;
    child_max: number;
    id: number;
    title: string;
    language: string;
    destination: string;
    days: number;
    nights: number;
    adult_cents: number;
    child_cents: number;
    adult_cost_cents?: number;
    child_cost_cents?: number;
    highlights: string | null;
    program: string;
    included: string | null;
    active: boolean;
    bookings_count: number;
};
type Booking = BookingDocumentData & {
    received_cents: number;
    remaining_cents: number;
    id: number;
    user: {
        id: number;
        name: string;
        team?: string | null;
        payment_terms?: string;
    };
    owner?: { name: string } | null;
    available_credit_cents?: number;
    sales_approved_at?: string | null;
    sales_approved_by?: string | null;
    snapshot: Package;
    total_cents: number;
    check_in: string;
    adults: number;
    children: number;
    nationality: string;
    notes: string | null;
    status: string;
    reason: string | null;
    pay_due: string | null;
    invoice_code: string | null;
    paid_at: string | null;
    approved_at: string | null;
    created_at: string;
};
type Partner = {
    payment_terms: string;
    credit_limit_cents: number;
    username: string | null;
    id: number;
    name: string;
    email: string;
    team: string | null;
    active: boolean;
    bookings_count: number;
    open_balance: number;
};
const props = defineProps<{
    credentials: { username: string; password: string } | null;
    selectedInvoice: number | null;
    selectedBooking: number | null;
    view: string;
    partner: boolean;
    today: string;
    packages: Package[];
    bookings: Booking[];
    partners: Partner[];
}>();
const page = usePage();
const tailorOpen = ref(false),
    documentMode = ref<'details' | 'invoice' | 'letter'>('details');
const documentBooking = ref<Booking | null>(
    props.bookings.find((b) => b.id === props.selectedBooking) || null,
);
function openDocument(
    b: Booking,
    mode: 'details' | 'invoice' | 'letter' = 'details',
) {
    documentMode.value = mode;
    documentBooking.value = b;
}
watch(
    () => props.selectedBooking,
    (id) => {
        documentBooking.value = props.bookings.find((b) => b.id === id) || null;
    },
);
const can = (ability: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        ability,
    );
const title = computed(() =>
    props.partner
        ? props.view === 'packages'
            ? 'Packages'
            : 'My Bookings'
        : {
              packages: 'B2B Packages',
              bookings: 'B2B Bookings',
              partners: 'B2B Partners',
              collections: 'B2B Collections',
          }[props.view],
);
const money = (c: number) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(c / 100);
const language = ref('All');
const search = ref('');
const tab = ref(
    props.partner || props.view === 'collections' ? 'All' : 'Pending',
);
const selected = ref<Package | null>(null);
const invoice = ref<Booking | null>(
    props.bookings.find((b) => b.id === props.selectedInvoice) || null,
);
watch(
    () => props.view,
    () => {
        tab.value =
            props.partner || props.view === 'collections' ? 'All' : 'Pending';
        invoice.value = null;
    },
);
watch(
    () => props.selectedInvoice,
    (id) => (invoice.value = props.bookings.find((b) => b.id === id) || null),
);
const visiblePackages = computed(() =>
    props.packages.filter(
        (p) =>
            (language.value === 'All' || p.language === language.value) &&
            `${p.title} ${p.destination} ${p.program} ${(p.supplements ?? []).map((supplement) => supplement.name).join(' ')}`
                .toLowerCase()
                .includes(search.value.toLowerCase()),
    ),
);
const visibleBookings = computed(() =>
    props.bookings.filter((b) => tab.value === 'All' || b.status === tab.value),
);
const form = useForm({
    rates: ['Low', 'Shoulder', 'High', 'Peak'].map((season, index): Rate => ({
        season,
        from: dateAfter(props.today, index * 91),
        to: dateAfter(props.today, index * 91 + 90),
        adult_cents: 0,
        child_cents: 0,
        single_cents: 0,
        adult_cost_cents: 0,
        child_cost_cents: 0,
        single_cost_cents: 0,
    })),
    supplements: [] as Supplement[],
    free_under: 2,
    child_max: 11,
    id: null as number | null,
    title: '',
    language: 'English',
    destination: 'Egypt',
    days: 8,
    nights: 7,
    adult_cents: 0,
    child_cents: 0,
    adult_cost_cents: 0,
    child_cost_cents: 0,
    highlights: '',
    program: '',
    included: '',
    active: true,
});
const priceFields = [
    ['adult_cents', 'Price per adult ($)'],
    ['child_cents', 'Price per child ($)'],
    ['adult_cost_cents', 'Our cost per adult ($) — internal'],
    ['child_cost_cents', 'Our cost per child ($) — internal'],
] as const;
function edit(p: Package) {
    form.rates = JSON.parse(JSON.stringify(p.rates || []));
    form.supplements = JSON.parse(JSON.stringify(p.supplements || []));
    form.free_under = p.free_under;
    form.child_max = p.child_max;
    form.clearErrors();
    form.id = p.id;
    form.title = p.title;
    form.language = p.language;
    form.destination = p.destination;
    form.days = p.days;
    form.nights = p.nights;
    form.adult_cents = p.adult_cents;
    form.child_cents = p.child_cents;
    form.adult_cost_cents = p.adult_cost_cents || 0;
    form.child_cost_cents = p.child_cost_cents || 0;
    form.highlights = p.highlights || '';
    form.program = p.program;
    form.included = p.included || '';
    form.active = p.active;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
const request = useForm({
    travelers: [] as Traveler[],
    singles: 0,
    child_ages: [] as number[],
    supplement_ids: [] as number[],
    check_in: '',
    adults: 2,
    children: 0,
    nationality: '',
    notes: '',
});
const deletingPartner = ref<number | null>(null);
const deletePartner = useForm({});
const resetPartner = useForm({ id: 0, reset_password: true });
const agency = useForm({
    payment_terms: 'Cash',
    credit_limit_cents: 0,
    username: '',
    id: null as number | null,
    name: '',
    email: '',
    team: '',
    active: true,
    password: '',
});
function editPartner(p: Partner) {
    agency.payment_terms = p.payment_terms;
    agency.credit_limit_cents = p.credit_limit_cents;
    agency.username = p.username || '';
    agency.id = p.id;
    agency.name = p.name;
    agency.email = p.email;
    agency.team = p.team || '';
    agency.active = p.active;
    agency.password = '';
}
const status = (b: Booking) => {
    if (b.status === 'Rejected') return { label: 'Rejected', tone: 'red' };
    if (b.status === 'Pending')
        return { label: 'Pending approval', tone: 'amber' };
    if (b.status === 'Reservation')
        return { label: 'With Reservation', tone: 'purple' };
    if (b.paid_at)
        return { label: `Paid ${b2bDate(b.paid_at, true)}`, tone: 'green' };
    if (b.received_cents)
        return {
            label: `Part paid · ${money(b.remaining_cents)} left`,
            tone: 'blue',
        };
    return b.pay_due && b.pay_due < props.today
        ? { label: 'Payment overdue', tone: 'red' }
        : { label: 'Confirmed · unpaid', tone: 'blue' };
};
const collectionAgency = ref<number | ''>('');
const agencies = computed(() => [
    ...new Map(
        props.bookings.map((booking) => [booking.user.id, booking.user.name]),
    ).entries(),
]);
const collectionRows = computed(() =>
    props.bookings
        .filter(
            (booking) =>
                collectionAgency.value === '' ||
                booking.user.id === collectionAgency.value,
        )
        .toSorted(
            (a, b) =>
                Number(!!a.paid_at) - Number(!!b.paid_at) ||
                (a.pay_due ?? '').localeCompare(b.pay_due ?? ''),
        ),
);
const partnerBookingRows = computed(() => props.bookings);
function openPartnerDocument(
    booking: BookingDocumentData,
    mode: 'details' | 'invoice' | 'letter',
) {
    const row = props.bookings.find((item) => item.id === booking.id);
    if (row) openDocument(row, mode);
}
const upcomingSeasons = (p: Package) => [
    ...new Set(
        (p.rates ?? [])
            .filter((rate) => rate.to >= props.today)
            .map((rate) => rate.season),
    ),
];
function adultFrom(p: Package): number | null {
    const amounts = (p.rates ?? [])
        .filter((rate) => rate.to >= props.today)
        .map((rate) => rate.adult_cents);
    return p.rates?.length
        ? amounts.length
            ? Math.min(...amounts)
            : null
        : p.adult_cents;
}
const collectionCards = computed(() => {
    const today = props.today;
    const soon = dateAfter(today, 7);
    const open = collectionRows.value.filter(
        (b) => b.status === 'Approved' && !b.paid_at,
    );
    const total = (rows: Booking[]) =>
        money(
            rows.reduce(
                (sum, b) =>
                    sum + (b.paid_at ? b.received_cents : b.remaining_cents),
                0,
            ),
        );
    return [
        ['To collect', total(open)],
        ['Overdue', total(open.filter((b) => b.pay_due && b.pay_due < today))],
        [
            'Due in 7 days',
            total(
                open.filter(
                    (b) => b.pay_due && b.pay_due >= today && b.pay_due <= soon,
                ),
            ),
        ],
        [
            'Collected',
            money(
                collectionRows.value.reduce(
                    (sum, b) => sum + b.received_cents,
                    0,
                ),
            ),
        ],
    ];
});
const collectBookingId = ref<number | null>(null);
const collectBooking = computed(() =>
    props.bookings.find((booking) => booking.id === collectBookingId.value),
);
const paymentForm = useForm({
    amount_cents: 0,
    date: props.today,
    method: 'Bank transfer',
    reference: '',
    receipts: [] as File[],
});

const minCheckIn = dateAfter(
    props.today,
    page.props.system.booking_notice_days,
);
const checkout = computed(() =>
    selected.value && request.check_in
        ? new Date(
              Date.parse(request.check_in) + selected.value.nights * 86400000,
          )
              .toISOString()
              .slice(0, 10)
        : '—',
);
const selectedRate = computed(() =>
    selected.value?.rates?.length
        ? selected.value.rates.find(
              (r) => r.from <= request.check_in && r.to >= request.check_in,
          )
        : selected.value
          ? { ...selected.value, single_cents: 0 }
          : null,
);
const priceLines = computed(() => {
    const r = selectedRate.value;
    const p = selected.value;
    if (!r || !p) return [];
    const adults = Number(request.adults);
    const children = p.rates?.length
        ? request.travelers.filter(
              (t) => t.type === 'Child' && (t.age ?? 0) >= p.free_under,
          ).length
        : Number(request.children);
    const infants = Number(request.children) - children;
    const singles = Number(request.singles);
    const lines = [
        { label: `${adults} × adult`, amount: adults * r.adult_cents },
    ];
    if (children)
        lines.push({
            label: `${children} × child`,
            amount: children * r.child_cents,
        });
    if (infants) lines.push({ label: `${infants} × infant — free`, amount: 0 });
    if (singles)
        lines.push({
            label: `${singles} × single supplement`,
            amount: singles * r.single_cents,
        });
    (p.supplements ?? []).forEach((item, i) => {
        if (item.mandatory || request.supplement_ids.includes(i)) {
            lines.push({
                label: `${item.name} × ${adults + children}`,
                amount: (adults + children) * item.price_cents,
            });
        }
    });
    return lines;
});
const pricePreview = computed(() =>
    selectedRate.value
        ? priceLines.value.reduce((sum, line) => sum + line.amount, 0)
        : null,
);
function selectPackage(p: Package) {
    request.resetAndClearErrors();
    request.check_in = minCheckIn;
    selected.value = p;
}
function sendBooking() {
    if (!selected.value) return;
    request
        .transform((data) => ({
            ...data,
            nationality: data.travelers[0]?.nationality || data.nationality,
            child_ages: data.travelers
                .filter((t) => t.type === 'Child')
                .map((t) => t.age ?? 0),
        }))
        .post(book.url(selected.value.id), {
            onSuccess: () => {
                selected.value = null;
                request.reset();
            },
        });
}
const toggle = useForm({});
function togglePackage(p: Package) {
    toggle
        .transform(() => ({ active: !p.active }))
        .patch(packageVisibility.url(p.id), { preserveScroll: true });
}
</script>
<template>
    <div>
        <Head :title="title" /><TailorMadeRequest
            v-if="tailorOpen"
            :today="today"
            @close="tailorOpen = false"
        /><BookingDocument
            v-if="documentBooking"
            :booking="documentBooking"
            :mode="documentMode"
            @close="documentBooking = null"
        />
        <div
            v-if="collectBooking && can('b2b.collections.collect')"
            class="b2b-overlay"
            @click.self="collectBookingId = null"
        >
            <section
                class="flow-card b2b-modal"
                role="dialog"
                aria-modal="true"
                aria-label="Record a payment"
            >
                <h2>
                    Record a payment
                    <button
                        type="button"
                        class="flow-button"
                        @click="collectBookingId = null"
                    >
                        Close
                    </button>
                </h2>
                <div class="flow-body">
                    <p class="flow-muted">
                        {{ collectBooking.invoice_code }} · B2B-{{
                            collectBooking.id
                        }}
                        · {{ collectBooking.user.name }}
                    </p>
                    <div class="b2b-kpis payment-kpis">
                        <div
                            v-for="[label, value] in [
                                ['Invoice total', collectBooking.total_cents],
                                ['Paid so far', collectBooking.received_cents],
                                ['Remaining', collectBooking.remaining_cents],
                            ]"
                            :key="label"
                        >
                            <small>{{ label }}</small
                            ><strong>{{ money(Number(value)) }}</strong>
                        </div>
                    </div>
                    <template v-if="collectBooking.payments?.length">
                        <h3>Payments received</h3>
                        <FlowDataTable
                            :headers="[
                                'Date',
                                'Method',
                                'Reference',
                                'Amount',
                                'Receipts',
                            ]"
                        >
                            <tr
                                v-for="entry in collectBooking.payments"
                                :key="entry.id"
                            >
                                <td>{{ b2bDate(entry.date) }}</td>
                                <td>{{ entry.method }}</td>
                                <td>{{ entry.reference || '—' }}</td>
                                <td>{{ money(entry.amount_cents) }}</td>
                                <td>
                                    <small
                                        v-for="(
                                            file, position
                                        ) in entry.receipts"
                                        :key="position"
                                    >
                                        <a
                                            v-if="
                                                can(
                                                    'b2b.collections.download_receipt',
                                                )
                                            "
                                            :href="
                                                receipt.url(
                                                    {
                                                        booking:
                                                            collectBooking.id,
                                                        payment: entry.id,
                                                    },
                                                    {
                                                        query: {
                                                            attachment:
                                                                position,
                                                        },
                                                    },
                                                )
                                            "
                                            >{{ file.name }}</a
                                        >
                                        <span v-else>{{ file.name }}</span>
                                    </small>
                                </td>
                            </tr>
                        </FlowDataTable>
                    </template>
                    <p v-if="!collectBooking.remaining_cents" class="flow-info">
                        Paid in full.
                    </p>
                    <form
                        v-else
                        @submit.prevent="
                            paymentForm.post(
                                recordPayment.url(collectBooking.id),
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        paymentForm.resetAndClearErrors(),
                                },
                            )
                        "
                    >
                        <h3>New payment</h3>
                        <div class="flow-form">
                            <label
                                >Amount received now ($)<input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    :max="collectBooking.remaining_cents / 100"
                                    :value="
                                        paymentForm.amount_cents
                                            ? paymentForm.amount_cents / 100
                                            : ''
                                    "
                                    @input="
                                        paymentForm.amount_cents = Math.round(
                                            Number(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            ) * 100,
                                        )
                                    "
                            /></label>
                            <label
                                >Date received<input
                                    v-model="paymentForm.date"
                                    type="date"
                                    :max="today"
                                    required
                            /></label>
                            <label
                                >Method<select v-model="paymentForm.method">
                                    <option>Bank transfer</option>
                                    <option>Cash</option>
                                    <option>Card</option>
                                    <option>Cheque</option>
                                </select></label
                            >
                            <label
                                >Reference (optional)<input
                                    v-model="paymentForm.reference"
                            /></label>
                        </div>
                        <label class="receipt-field"
                            >Receipt / transfer screenshots — you can choose
                            several files
                            <input
                                :key="collectBooking.payments?.length"
                                type="file"
                                accept=".pdf,.png,.jpg,.jpeg"
                                multiple
                                required
                                @change="
                                    paymentForm.receipts = Array.from(
                                        ($event.target as HTMLInputElement)
                                            .files ?? [],
                                    )
                                "
                            />
                        </label>
                        <p
                            v-for="(error, key) in paymentForm.errors"
                            :key="key"
                            class="flow-error"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <div class="collection-actions">
                            <span class="flow-muted"
                                >Remaining after this payment:
                                {{
                                    money(
                                        Math.max(
                                            0,
                                            collectBooking.remaining_cents -
                                                paymentForm.amount_cents,
                                        ),
                                    )
                                }}</span
                            >
                            <button
                                type="submit"
                                class="flow-button b2b-success"
                                :disabled="paymentForm.processing"
                            >
                                Save payment
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
        <div class="no-print">
            <p v-if="!partner" class="flow-muted">
                Dashboard /
                {{ view === 'collections' ? 'Accounting' : 'B2B' }} /
                {{ title }}
            </p>
            <div class="sales-heading">
                <div>
                    <h1>
                        {{ title
                        }}<template
                            v-if="view === 'collections' && collectionAgency"
                        >
                            —
                            {{
                                agencies.find(
                                    ([id]) => id === collectionAgency,
                                )?.[1]
                            }}</template
                        >
                    </h1>
                    <p v-if="partner && view === 'packages'" class="flow-muted">
                        Welcome, {{ page.props.auth.user.name }}. Pick a
                        package, choose the check-in date and the number of
                        travelers, and send your booking. Need something
                        different? Send a tailor-made request.
                    </p>
                </div>
                <div class="b2b-heading-actions">
                    <button
                        v-if="partner && can('partner.packages.create_request')"
                        class="flow-button primary"
                        @click="tailorOpen = true"
                    >
                        ✦ Tailor-made request
                    </button>
                    <select
                        v-if="view === 'collections'"
                        v-model="collectionAgency"
                        aria-label="Filter by agency"
                        style="width: auto"
                    >
                        <option value="">All partners</option>
                        <option
                            v-for="[id, agency] in agencies"
                            :key="id"
                            :value="id"
                        >
                            {{ agency }}
                        </option>
                    </select>
                    <FlowGuide v-if="!partner" workflow="b2b" />
                    <select
                        v-if="view === 'packages' && !partner"
                        v-model="language"
                        style="width: auto"
                    >
                        <option value="All">All languages</option>
                        <option>English</option>
                        <option>Spanish</option>
                        <option>Italian</option>
                        <option>French</option>
                    </select>
                </div>
            </div>
            <div v-if="!partner" class="flow-info">
                {{
                    view === 'packages'
                        ? 'Each package has a rate per season (Low, Shoulder, High, Peak), a single supplement, a child rate with a free age for infants, and optional or mandatory supplements. Selling prices are what partners pay; cost columns are what it costs us and stay internal.'
                        : view === 'collections'
                          ? 'Every B2B booking confirmed by Sales and Reservation lands here with its invoice and the deadline for receiving the money. Click Record payment when money arrives to record an installment and attach the receipts.'
                          : view === 'partners'
                            ? 'Each partner agency gets its own username and password and pays in Cash or on Credit up to a limit. Available shows the credit left after its open bookings.'
                            : 'Booking requests from partner agencies land here. Approve to confirm the price and set the payment deadline — the booking then goes to Reservation to check availability. Once Reservation confirms, the partner gets its confirmation letter and Accounting gets the invoice.'
                }}
            </div>
            <section
                v-if="
                    view === 'packages' &&
                    (form.id
                        ? can('b2b.packages.update')
                        : can('b2b.packages.create'))
                "
                class="flow-card"
            >
                <h2>
                    <FlowIcon name="map" />{{
                        form.id
                            ? 'Edit package PKG-' + form.id
                            : 'Add a package'
                    }}
                </h2>
                <form
                    class="flow-body"
                    @submit.prevent="
                        form
                            .transform((data) =>
                                data.rates.length
                                    ? {
                                          ...data,
                                          adult_cents: Math.min(
                                              ...data.rates.map(
                                                  (r) => r.adult_cents,
                                              ),
                                          ),
                                          child_cents: Math.min(
                                              ...data.rates.map(
                                                  (r) => r.child_cents,
                                              ),
                                          ),
                                      }
                                    : data,
                            )
                            .post(savePackage.url(), {
                                onSuccess: () => form.reset(),
                            })
                    "
                >
                    <div class="flow-form package-form">
                        <label
                            >Title (in the package language)<input
                                v-model="form.title"
                                required
                        /></label>
                        <label
                            >Language<select v-model="form.language">
                                <option>English</option>
                                <option>Spanish</option>
                                <option>Italian</option>
                                <option>French</option>
                            </select></label
                        >
                        <DestinationPicker
                            v-model="form.destination"
                            style="grid-column: 1 / -1"
                        />
                        <label
                            >Days<input
                                v-model.number="form.days"
                                type="number"
                                min="1"
                                required
                        /></label>
                        <label
                            >Nights<input
                                v-model.number="form.nights"
                                type="number"
                                min="0"
                                required
                        /></label>
                        <label
                            >Infants (free) — under age<input
                                v-model.number="form.free_under"
                                type="number"
                                min="0"
                                max="17"
                        /></label>
                        <label
                            >Children — up to age<input
                                v-model.number="form.child_max"
                                type="number"
                                min="1"
                                max="17"
                        /></label>
                        <label
                            >Adults — from age<output>{{
                                Number(form.child_max) + 1
                            }}</output></label
                        >
                        <template v-if="!form.rates.length">
                            <label
                                v-for="[key, label] in priceFields"
                                :key="key"
                                >{{ label }}
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    :value="form[key] / 100"
                                    @input="
                                        form[key] = Math.round(
                                            Number(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            ) * 100,
                                        )
                                    "
                                />
                            </label>
                        </template>
                    </div>
                    <SeasonRates
                        v-model:rates="form.rates"
                        v-model:supplements="form.supplements"
                    />
                    <div class="package-writing">
                        <label
                            >Program — one day per line<textarea
                                v-model="form.program"
                                rows="5"
                                required
                            />
                        </label>
                        <label
                            >Included<textarea
                                v-model="form.included"
                                rows="5"
                            />
                        </label>
                    </div>
                    <label class="booking-supplement"
                        ><input v-model="form.active" type="checkbox" /> Visible
                        to partners</label
                    >
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        class="flow-error"
                    >
                        {{ error }}
                    </p>
                    <div class="sales-actions">
                        <button
                            class="flow-button primary"
                            :disabled="form.processing"
                        >
                            {{
                                form.id ? 'Save changes' : 'Add package'
                            }}</button
                        ><button
                            v-if="form.id"
                            type="button"
                            class="flow-button"
                            @click="form.reset()"
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </section>
            <section v-if="view === 'packages' && !partner" class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Code',
                        'Package',
                        'Language',
                        'Length',
                        'Seasons',
                        'Adult from',
                        'Kids',
                        'Supplements',
                        'Bookings',
                        'Partners see it',
                        '',
                    ]"
                    :empty="!visiblePackages.length"
                    message="No packages yet."
                    ><tr v-for="p in visiblePackages" :key="p.id">
                        <td><b>PKG-{{ p.id }}</b></td>
                        <td>
                            <b>{{ p.title }}</b
                            ><small>{{ p.destination }}</small>
                        </td>
                        <td>
                            <span class="sales-badge">{{ p.language }}</span>
                        </td>
                        <td>{{ p.days }}D / {{ p.nights }}N</td>
                        <td>
                            <span
                                v-for="season in [
                                    ...new Set(
                                        p.rates?.map((rate) => rate.season) ??
                                            [],
                                    ),
                                ]"
                                :key="season"
                                class="sales-badge"
                                :class="'stage-' + seasonTone[season]"
                                >{{ season }}</span
                            >
                        </td>
                        <td>
                            <b>{{
                                adultFrom(p) === null
                                    ? '—'
                                    : money(adultFrom(p)!)
                            }}</b>
                        </td>
                        <td>
                            free under {{ p.free_under }} · child ≤
                            {{ p.child_max }}
                        </td>
                        <td>
                            {{
                                p.supplements
                                    ?.map((item) => item.name)
                                    .join(', ') || '—'
                            }}
                        </td>
                        <td>{{ p.bookings_count }}</td>
                        <td>
                            <button
                                class="flow-button"
                                :disabled="
                                    !can('b2b.packages.update') ||
                                    toggle.processing
                                "
                                @click="togglePackage(p)"
                            >
                                {{ p.active ? '✓ Visible' : 'Hidden' }}
                            </button>
                        </td>
                        <td>
                            <button
                                class="flow-button"
                                v-if="can('b2b.packages.update')"
                                @click="edit(p)"
                            >
                                Edit
                            </button>
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <B2bPartnerBookings
                v-if="partner"
                :bookings="partnerBookingRows"
                :today="today"
                @open="openPartnerDocument"
            >
                <template v-if="view === 'packages'">
                    <section class="flow-card">
                        <div class="flow-body portal-filter">
                            <button
                                v-for="option in [
                                    'All',
                                    'English',
                                    'Spanish',
                                    'Italian',
                                    'French',
                                ]"
                                :key="option"
                                type="button"
                                class="flow-button"
                                :class="{ primary: language === option }"
                                :aria-pressed="language === option"
                                @click="language = option"
                            >
                                {{
                                    option === 'All' ? 'All languages' : option
                                }}
                            </button>
                            <input
                                v-model="search"
                                placeholder="Search destination, city or supplement…"
                                aria-label="Search packages"
                            />
                        </div>
                    </section>
                    <div class="b2b-grid">
                        <section
                            v-for="p in visiblePackages"
                            :key="p.id"
                            class="flow-card portal-package"
                        >
                            <header
                                class="b2b-banner"
                                :class="{
                                    jordan: p.destination === 'Jordan',
                                    egypt: p.destination === 'Egypt',
                                }"
                            >
                                <div>
                                    {{ p.destination }} · {{ p.days }} days /
                                    {{ p.nights }} nights
                                </div>
                                <b>{{ p.title }}</b
                                ><span class="sales-badge">{{
                                    p.language
                                }}</span>
                            </header>
                            <div class="flow-body package-content">
                                <div v-if="p.supplements?.length">
                                    <small>Supplements</small>
                                    <span
                                        v-for="item in p.supplements"
                                        :key="item.name"
                                        class="package-chip"
                                        >{{ item.name }} +{{
                                            money(item.price_cents)
                                        }}</span
                                    >
                                </div>
                                <small v-else>No supplements</small>
                                <small
                                    >{{
                                        upcomingSeasons(p).join(' · ') || '—'
                                    }}
                                    seasons · under {{ p.free_under }} free ·
                                    child up to {{ p.child_max }}</small
                                >
                                <div class="package-footer">
                                    <div>
                                        <small>per adult from</small
                                        ><b>{{
                                            adultFrom(p) === null
                                                ? '—'
                                                : money(adultFrom(p)!)
                                        }}</b
                                        ><small>depends on the season</small>
                                    </div>
                                    <button
                                        type="button"
                                        class="flow-button primary"
                                        @click="selectPackage(p)"
                                    >
                                        View &amp; book
                                    </button>
                                </div>
                            </div>
                        </section>
                    </div>
                    <p v-if="!visiblePackages.length" class="flow-empty">
                        No packages found.
                    </p>
                </template>
            </B2bPartnerBookings>
            <p
                v-for="(e, k) in deletePartner.errors"
                :key="k"
                class="flow-error"
            >
                {{ e }}
            </p>
            <section v-if="view === 'partners'" class="flow-card">
                <h2>
                    <FlowIcon name="brief" />{{
                        agency.id
                            ? 'Edit partner agency'
                            : 'Add a partner agency'
                    }}
                </h2>
                <div v-if="credentials" class="flow-body">
                    <p class="flow-info">
                        <b>Partner credentials</b><br />
                        Username: <b>{{ credentials.username }}</b><br />
                        Temporary password: <b>{{ credentials.password }}</b>
                    </p>
                </div>
                <form
                    v-if="
                        agency.id
                            ? can('b2b.partners.update')
                            : can('b2b.partners.create')
                    "
                    class="flow-body"
                    @submit.prevent="
                        agency.post(savePartner.url(), {
                            onSuccess: () => agency.reset(),
                        })
                    "
                >
                    <div class="flow-form">
                        <label
                            >Agency name<input
                                v-model="agency.name"
                                required /></label
                        ><label
                            >Contact email<input
                                v-model="agency.email"
                                type="email"
                                required /></label
                        ><label>Country<input v-model="agency.team" /></label
                        ><label
                            >Username<input
                                v-model="agency.username"
                                pattern="[a-z0-9_-]+"
                                maxlength="50"
                                placeholder="lowercase, no spaces"
                                autocomplete="off" /></label
                        ><label
                            >{{
                                agency.id
                                    ? 'New password (leave empty to keep current)'
                                    : 'Password (optional)'
                            }}<input
                                type="password"
                                v-model="agency.password"
                                autocomplete="new-password"
                                minlength="12"
                                placeholder="Leave empty to generate a secure one" /></label
                        ><label
                            >Payment terms<select
                                v-model="agency.payment_terms"
                            >
                                <option>Cash</option>
                                <option>Credit</option>
                            </select></label
                        ><label v-if="agency.payment_terms === 'Credit'"
                            >Credit limit ($)<input
                                type="number"
                                min="0.01"
                                step="0.01"
                                :value="agency.credit_limit_cents / 100"
                                @input="
                                    agency.credit_limit_cents = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                "
                                required /></label
                        ><label
                            >Access<select v-model="agency.active">
                                <option :value="true">Active</option>
                                <option :value="false">Deactivated</option>
                            </select></label
                        >
                    </div>
                    <p
                        v-for="(error, key) in agency.errors"
                        :key="key"
                        class="flow-error"
                    >
                        {{ error }}
                    </p>
                    <div class="sales-actions">
                        <button
                            class="flow-button primary"
                            :disabled="agency.processing"
                        >
                            {{ agency.id ? 'Save' : 'Create account' }}</button
                        ><button
                            type="button"
                            class="flow-button"
                            @click="agency.reset()"
                        >
                            Cancel
                        </button>
                    </div>
                </form>
                <div class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>Agency</th>
                                <th>Country</th>
                                <th>Contact</th>
                                <th>Username</th>
                                <th>Password</th>
                                <th>Bookings</th>
                                <th>Terms / credit</th>
                                <th>Open balance</th>
                                <th>Access</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in partners" :key="p.id">
                                <td>{{ p.name }}</td>
                                <td>{{ p.team }}</td>
                                <td>{{ p.email }}</td>
                                <td>{{ p.username || p.email }}</td>
                                <td>••••••••</td>
                                <td>{{ p.bookings_count }}</td>
                                <td>
                                    {{ p.payment_terms
                                    }}<small v-if="p.payment_terms === 'Credit'"
                                        >{{
                                            money(
                                                p.credit_limit_cents -
                                                    p.open_balance,
                                            )
                                        }}
                                        available of
                                        {{ money(p.credit_limit_cents) }}</small
                                    >
                                </td>
                                <td>{{ money(p.open_balance) }}</td>
                                <td>
                                    {{ p.active ? 'Active' : 'Deactivated' }}
                                </td>
                                <td>
                                    <button
                                        class="flow-button"
                                        v-if="can('b2b.partners.update')"
                                        @click="editPartner(p)"
                                    >
                                        Edit</button
                                    ><button
                                        v-if="can('b2b.partners.update')"
                                        type="button"
                                        class="flow-button"
                                        :disabled="resetPartner.processing"
                                        @click="
                                            resetPartner.id = p.id;
                                            resetPartner.post(
                                                savePartner.url(),
                                                { preserveScroll: true },
                                            );
                                        "
                                    >
                                        Reset password</button
                                    ><button
                                        v-if="can('b2b.partners.update')"
                                        class="flow-button"
                                        @click="
                                            editPartner(p);
                                            agency.active = !p.active;
                                            agency.post(savePartner.url(), {
                                                preserveScroll: true,
                                                onSuccess: () => agency.reset(),
                                            });
                                        "
                                    >
                                        {{
                                            p.active ? 'Deactivate' : 'Activate'
                                        }}</button
                                    ><button
                                        v-if="
                                            can('b2b.partners.delete') &&
                                            deletingPartner !== p.id
                                        "
                                        class="flow-button"
                                        @click="deletingPartner = p.id"
                                    >
                                        Delete</button
                                    ><template
                                        v-else-if="can('b2b.partners.delete')"
                                        ><button
                                            class="flow-button"
                                            :disabled="deletePartner.processing"
                                            @click="
                                                deletePartner.delete(
                                                    destroyPartner.url(p.id),
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () =>
                                                            (deletingPartner =
                                                                null),
                                                    },
                                                )
                                            "
                                        >
                                            Yes, delete</button
                                        ><button
                                            class="flow-button"
                                            @click="deletingPartner = null"
                                        >
                                            No
                                        </button></template
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <div v-if="view === 'collections'" class="b2b-kpis">
                <div
                    v-for="[label, value] in collectionCards"
                    :key="label"
                    class="flow-card flow-body"
                >
                    <p class="flow-muted">{{ label }}</p>
                    <strong style="font-size: 26px">{{ value }}</strong>
                </div>
            </div>
            <template v-if="view === 'bookings' && !partner">
                <div class="booking-filters">
                    <button
                        v-for="value in [
                            'Pending',
                            'Reservation',
                            'Approved',
                            'Rejected',
                            'All',
                        ]"
                        :key="value"
                        class="flow-button small-button"
                        :class="{ primary: tab === value }"
                        type="button"
                        @click="tab = value"
                    >
                        {{
                            value === 'Reservation'
                                ? 'With Reservation'
                                : value === 'Approved'
                                  ? 'Confirmed'
                                  : value
                        }}
                        {{
                            value === 'All'
                                ? ''
                                : '(' +
                                  bookings.filter((b) => b.status === value)
                                      .length +
                                  ')'
                        }}
                    </button>
                </div>
                <section class="flow-card">
                    <FlowDataTable
                        :headers="[
                            'Ref',
                            'Agency',
                            'Package',
                            'Check-in',
                            'Travelers',
                            'Total',
                            'Requested',
                            'Status',
                            tab === 'Pending'
                                ? 'Price (tailor-made) · payment deadline · action'
                                : 'Details',
                        ]"
                        :empty="!visibleBookings.length"
                        message="No bookings yet."
                    >
                        <tr v-for="b in visibleBookings" :key="b.id">
                            <td>
                                <b>B2B-{{ b.id }}</b
                                ><small
                                    >owner: {{ b.owner?.name || '—' }}</small
                                >
                            </td>
                            <td>
                                <b>{{ b.user.name }}</b
                                ><small>{{ b.user.team }}</small>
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
                            </td>
                            <td>
                                {{ b.snapshot.title }}
                                <span
                                    v-if="b.tailor_made"
                                    class="sales-badge stage-purple"
                                    >Tailor-made</span
                                >
                                <small
                                    >{{
                                        b.tailor_made
                                            ? b.snapshot.destination
                                            : b.snapshot.language
                                    }}
                                    · {{ b.snapshot.nights }} nights</small
                                >
                            </td>
                            <td>
                                {{ b2bDate(b.check_in)
                                }}<small
                                    >in
                                    {{ daysUntil(b.check_in, today) }}
                                    days</small
                                >
                            </td>
                            <td>
                                {{ b.adults }} ad<template v-if="b.children">
                                    · {{ b.children }} ch</template
                                >
                                <small>{{ b.nationality }}</small
                                ><small v-if="b.notes">“{{ b.notes }}”</small>
                                <button
                                    type="button"
                                    class="text-action"
                                    @click="openDocument(b)"
                                >
                                    Travelers &amp; price
                                </button>
                            </td>
                            <td>
                                <b>{{
                                    b.tailor_made && b.status === 'Pending'
                                        ? 'To price'
                                        : money(b.total_cents)
                                }}</b>
                            </td>
                            <td>{{ b2bDate(b.created_at) }}</td>
                            <td>
                                <span
                                    class="sales-badge"
                                    :class="'stage-' + status(b).tone"
                                    >{{ status(b).label }}</span
                                >
                            </td>
                            <td>
                                <B2bSalesReview
                                    v-if="b.status === 'Pending'"
                                    :booking-id="b.id"
                                    :check-in="b.check_in"
                                    :today="today"
                                    :tailor-made="!!b.tailor_made"
                                />
                                <template
                                    v-else-if="b.status === 'Reservation'"
                                >
                                    Sales ok
                                    {{ b2bDate(b.sales_approved_at, true) }} by
                                    {{ b.sales_approved_by || '—' }}
                                    <small
                                        >Waiting for Reservation · due
                                        {{ b2bDate(b.pay_due) }}</small
                                    >
                                </template>
                                <template v-else-if="b.status === 'Approved'">
                                    <small
                                        >{{ b.invoice_code }} · due
                                        {{ b2bDate(b.pay_due) }}</small
                                    >
                                    <button
                                        type="button"
                                        class="flow-button small-button"
                                        @click="openDocument(b, 'invoice')"
                                    >
                                        Invoice
                                    </button>
                                    <button
                                        type="button"
                                        class="flow-button small-button"
                                        @click="openDocument(b, 'letter')"
                                    >
                                        Letter (PDF)
                                    </button>
                                </template>
                                <small v-else>{{ b.reason }}</small>
                            </td>
                        </tr>
                    </FlowDataTable>
                </section>
            </template>
            <section v-if="view === 'collections'" class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Invoice',
                        'Agency',
                        'Booking',
                        'Check-in',
                        'Total',
                        'Paid',
                        'Remaining',
                        'Deadline',
                        'Status',
                        '',
                    ]"
                    :empty="!collectionRows.length"
                    message="No approved B2B bookings yet."
                >
                    <tr v-for="b in collectionRows" :key="b.id">
                        <td>
                            <b class="text-action">{{ b.invoice_code }}</b
                            ><small>{{ b2bDate(b.approved_at) }}</small>
                        </td>
                        <td><b>{{ b.user.name }}</b></td>
                        <td>
                            B2B-{{ b.id
                            }}<small
                                >{{ b.snapshot.title }} ·
                                {{ b.adults }} ad<template v-if="b.children">
                                    · {{ b.children }} ch</template
                                ></small
                            >
                        </td>
                        <td>{{ b2bDate(b.check_in) }}</td>
                        <td>{{ money(b.total_cents) }}</td>
                        <td class="paid-amount">
                            {{ b.received_cents ? money(b.received_cents) : '—'
                            }}<small v-if="b.payments?.length"
                                >{{ b.payments.length }} payment(s)</small
                            >
                        </td>
                        <td>
                            <b>{{
                                b.paid_at ? '—' : money(b.remaining_cents)
                            }}</b>
                        </td>
                        <td>
                            {{ b2bDate(b.pay_due)
                            }}<small v-if="b.pay_due && !b.paid_at">{{
                                daysUntil(b.pay_due, today) < 0
                                    ? Math.abs(daysUntil(b.pay_due, today)) +
                                      ' days overdue'
                                    : daysUntil(b.pay_due, today) + ' days left'
                            }}</small>
                        </td>
                        <td>
                            <span
                                class="sales-badge"
                                :class="'stage-' + status(b).tone"
                                >{{ status(b).label }}</span
                            >
                        </td>
                        <td class="collection-buttons">
                            <button
                                type="button"
                                class="flow-button small-button"
                                @click="openDocument(b, 'invoice')"
                            >
                                Invoice
                            </button>
                            <button
                                v-if="can('b2b.collections.collect')"
                                type="button"
                                class="flow-button small-button"
                                :class="{ primary: !b.paid_at }"
                                @click="
                                    paymentForm.resetAndClearErrors();
                                    collectBookingId = b.id;
                                "
                            >
                                {{ b.paid_at ? 'Payments' : 'Record payment' }}
                            </button>
                        </td>
                    </tr>
                </FlowDataTable>
            </section>
            <div
                v-if="selected"
                class="b2b-overlay"
                @click.self="selected = null"
            >
                <section
                    class="b2b-modal flow-card"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Package details"
                >
                    <h2>
                        {{ selected.title
                        }}<button
                            class="flow-button"
                            style="margin-left: auto"
                            @click="selected = null"
                        >
                            Close
                        </button>
                    </h2>
                    <div class="flow-body">
                        <p>
                            {{ selected.destination }} ·
                            {{ selected.days }} days /
                            {{ selected.nights }} nights
                        </p>
                        <h3>Program</h3>
                        <ol class="package-program">
                            <li
                                v-for="(day, position) in selected.program
                                    .split('\n')
                                    .filter(Boolean)"
                                :key="position"
                            >
                                {{ day }}
                            </li>
                        </ol>
                        <h3>Included</h3>
                        <p style="white-space: pre-line">
                            {{ selected.included || '—' }}
                        </p>
                        <form v-if="partner" @submit.prevent="sendBooking">
                            <h3>Season rates (per person)</h3>
                            <FlowDataTable
                                v-if="selected.rates?.length"
                                :headers="[
                                    'Season',
                                    'Dates',
                                    'Adult',
                                    'Child ' +
                                        selected.free_under +
                                        '–' +
                                        selected.child_max,
                                    'Single supplement',
                                ]"
                            >
                                <tr
                                    v-for="(
                                        rate, position
                                    ) in selected.rates.filter(
                                        (rate) => rate.to >= today,
                                    )"
                                    :key="position"
                                    :class="{
                                        'active-season': selectedRate === rate,
                                    }"
                                >
                                    <td>
                                        <span
                                            class="sales-badge"
                                            :class="
                                                'stage-' +
                                                seasonTone[rate.season]
                                            "
                                            >{{ rate.season }}</span
                                        >
                                    </td>
                                    <td>
                                        {{ b2bDate(rate.from, true) }} →
                                        {{ b2bDate(rate.to) }}
                                    </td>
                                    <td>{{ money(rate.adult_cents) }}</td>
                                    <td>{{ money(rate.child_cents) }}</td>
                                    <td>{{ money(rate.single_cents) }}</td>
                                </tr>
                            </FlowDataTable>
                            <p v-else class="flow-muted">
                                {{ money(selected.adult_cents) }} / adult ·
                                {{ money(selected.child_cents) }} / child
                            </p>
                            <h3 v-if="selected.supplements?.length">
                                Supplements
                            </h3>
                            <label
                                v-for="(item, i) in selected.supplements"
                                :key="i"
                                class="booking-supplement"
                            >
                                <input
                                    :checked="
                                        item.mandatory ||
                                        request.supplement_ids.includes(i)
                                    "
                                    type="checkbox"
                                    :disabled="item.mandatory"
                                    @change="
                                        request.supplement_ids = (
                                            $event.target as HTMLInputElement
                                        ).checked
                                            ? [...request.supplement_ids, i]
                                            : request.supplement_ids.filter(
                                                  (id) => id !== i,
                                              )
                                    "
                                />
                                {{ item.name }} —
                                <b>{{ money(item.price_cents) }}</b> per person
                                <span
                                    v-if="item.mandatory"
                                    class="sales-badge stage-gray"
                                    >Mandatory</span
                                >
                            </label>
                            <h3>Book this package</h3>
                            <div class="flow-form">
                                <label
                                    >Check-in<input
                                        :min="minCheckIn"
                                        type="date"
                                        v-model="request.check_in"
                                        required
                                /></label>
                                <label
                                    >Check-out<output>{{
                                        b2bDate(checkout)
                                    }}</output></label
                                >
                                <label
                                    >Adults ({{
                                        Number(selected.child_max) + 1
                                    }}+)<input
                                        type="number"
                                        min="1"
                                        max="40"
                                        v-model.number="request.adults"
                                        required
                                /></label>
                                <label
                                    >Children (0–{{ selected.child_max }})<input
                                        type="number"
                                        min="0"
                                        max="20"
                                        v-model.number="request.children"
                                        required
                                /></label>
                                <label
                                    >Single supplement (persons)<input
                                        v-model.number="request.singles"
                                        type="number"
                                        min="0"
                                        :max="request.adults"
                                /></label>
                                <label class="package-notes"
                                    >Notes (optional)<input
                                        v-model="request.notes"
                                        placeholder="e.g. one triple room, connecting rooms"
                                /></label>
                            </div>
                            <BookingTravelers
                                v-model="request.travelers"
                                :adults="Number(request.adults)"
                                :children="Number(request.children)"
                                :child-max="selected.child_max"
                                :free-under="selected.free_under"
                            />
                            <p
                                v-if="selected.rates?.length && !selectedRate"
                                class="flow-error"
                            >
                                No season rate is available for this date.
                            </p>
                            <div v-else class="quote-preview">
                                <div
                                    v-for="line in priceLines"
                                    :key="line.label"
                                    class="quote-line"
                                >
                                    <span>{{ line.label }}</span
                                    ><span>{{ money(line.amount) }}</span>
                                </div>
                                <div class="quote-line quote-total">
                                    <span>Total</span
                                    ><b>{{
                                        pricePreview === null
                                            ? '—'
                                            : money(pricePreview)
                                    }}</b>
                                </div>
                            </div>
                            <p
                                v-for="(error, key) in request.errors"
                                :key="key"
                                class="flow-error"
                            >
                                {{ error }}
                            </p>
                            <button
                                class="flow-button primary"
                                :disabled="
                                    !can('partner.packages.book') ||
                                    request.processing ||
                                    pricePreview === null
                                "
                            >
                                Send booking request
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </div>
        <BookingDocument
            v-if="invoice"
            :booking="invoice"
            mode="invoice"
            @close="invoice = null"
        />
    </div>
</template>
<style scoped>
.b2b-kpis {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}
small {
    display: block;
    color: #6b7280;
    font-size: 11px;
}
.package-form > label:first-child {
    grid-column: span 2;
}
.package-form {
    align-items: start;
}
.package-writing {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 14px;
    margin-top: 16px;
}
.package-writing label {
    display: grid;
    gap: 4px;
    color: #6b7280;
    font-size: 12px;
}
.package-writing textarea {
    color: #1f2433;
}
.flow-form {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
@media (max-width: 1000px) {
    .flow-form,
    .b2b-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    .flow-form,
    .b2b-kpis {
        grid-template-columns: 1fr;
    }
}

.b2b-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}
.sales-heading > div:first-child {
    flex: 1 1 340px;
}
.sales-heading h1 {
    margin: 0;
}
.b2b-heading-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
@media (max-width: 1100px) {
    .b2b-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 720px) {
    .b2b-grid {
        grid-template-columns: 1fr;
    }
}
.b2b-banner {
    background: #7c1117;
    color: white;
    padding: 18px 18px 14px;
    font-size: 12px;
}
.b2b-banner.egypt {
    background: #b45309;
}
.b2b-banner.jordan {
    background: #9f1820;
}
.b2b-banner b {
    display: block;
    font-size: 17px;
    line-height: 1.3;
    margin-top: 2px;
}
.b2b-banner .sales-badge {
    margin-top: 8px;
    background: #ffffff33;
    color: #fff;
}
.portal-package,
.package-content {
    display: flex;
    flex-direction: column;
}
.portal-package {
    margin: 0;
}
.package-content {
    flex: 1;
    gap: 8px;
}
.package-footer,
.collection-actions,
.quote-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}
.package-footer {
    margin-top: auto;
    align-items: end;
}
.package-footer b {
    font-size: 22px;
}
.portal-filter,
.booking-filters {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
}
.portal-filter input {
    flex: 1 1 220px;
    max-width: 320px;
}
.booking-filters {
    margin-bottom: 12px;
}
.package-chip {
    display: inline-block;
    border-radius: 999px;
    background: #f1f5f9;
    font-size: 12px;
    padding: 2px 10px;
    margin: 2px 4px 2px 0;
}
.text-action {
    color: #9f1820;
    font-weight: 600;
}
.paid-amount {
    color: #166534;
}
.collection-buttons {
    white-space: nowrap;
}
.small-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
}
.payment-kpis {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    margin: 12px 0;
}
@media (max-width: 600px) {
    .payment-kpis {
        grid-template-columns: 1fr;
    }
}
.payment-kpis > div {
    border: 1px solid #e8eaef;
    border-radius: 10px;
    padding: 10px;
}
.receipt-field {
    display: block;
    margin: 10px 0;
}
.package-program {
    list-style: decimal;
    padding-inline-start: 20px;
}
.package-program li {
    margin: 3px 0;
}
.active-season,
.quote-preview {
    background: #fdf2f3;
}
.quote-preview {
    border-radius: 10px;
    margin: 16px 0;
    padding: 14px 16px;
}
.quote-total {
    border-top: 1px solid #f6cdd1;
    padding-top: 8px;
    margin-top: 8px;
}
.booking-supplement {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 6px 0;
}
.booking-supplement input {
    width: auto;
}
.package-notes {
    grid-column: span 3;
}
@media (max-width: 1000px) {
    .package-notes {
        grid-column: 1 / -1;
    }
}
.b2b-overlay {
    position: fixed;
    inset: 0;
    background: var(--flow-backdrop);
    z-index: 80;
    display: grid;
    place-items: center;
    padding: 24px;
}
.b2b-modal {
    max-width: 800px;
    width: 100%;
    max-height: 90vh;
    overflow: auto;
}
.b2b-modal > h2 {
    justify-content: space-between;
}
.flow-button.b2b-success {
    background: #166534;
    border-color: #166534;
    color: white;
}
.b2b-modal h3 {
    font-weight: 700;
    margin: 18px 0 8px;
}
.b2b-invoice {
    position: relative;
}
@media print {
    .b2b-invoice {
        border: 0;
    }
}
</style>

<style scoped>
@media (max-width: 600px) {
    .package-form > label {
        grid-column: auto !important;
    }
}
</style>
