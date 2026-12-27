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
import {
    packageMethod as savePackage,
    book,
    decision,
    partner as savePartner,
    destroyPartner,
    payment as recordPayment,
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
    user: { name: string };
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
const review = ref<number | null>(props.selectedBooking);
const visiblePackages = computed(() =>
    props.packages.filter(
        (p) =>
            (language.value === 'All' || p.language === language.value) &&
            `${p.title} ${p.destination}`
                .toLowerCase()
                .includes(search.value.toLowerCase()),
    ),
);
const visibleBookings = computed(() =>
    props.bookings.filter((b) => tab.value === 'All' || b.status === tab.value),
);
const form = useForm({
    rates: [] as Rate[],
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
const action = useForm({
    action: 'approve',
    pay_due: '',
    reason: '',
    total_cents: 0,
    cost_cents: 0,
});
function decide(b: Booking, kind: string) {
    action.action = kind;
    action.post(decision.url(b.id), {
        preserveScroll: true,
        onSuccess: () => {
            review.value = null;
            action.reset();
        },
    });
}
const status = (b: Booking) =>
    b.status === 'Reservation'
        ? 'With Reservation'
        : b.status === 'Rejected'
          ? 'Not confirmed'
          : b.status === 'Pending'
            ? 'Pending approval'
            : b.paid_at
              ? 'Paid'
              : b.pay_due && b.pay_due < new Date().toISOString().slice(0, 10)
                ? 'Payment overdue'
                : 'Approved';
const collectionCards = computed(() => {
    const today = new Date().toISOString().slice(0, 10);
    const soon = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
    const open = props.bookings.filter(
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
            money(props.bookings.reduce((sum, b) => sum + b.received_cents, 0)),
        ],
    ];
});
const collectBooking = ref<Booking | null>(null);
const paymentForm = useForm({
    amount_cents: 0,
    date: new Date().toISOString().slice(0, 10),
    method: 'Bank transfer',
    reference: '',
    receipt: null as File | null,
});

const minCheckIn = new Date(
    Date.now() + page.props.system.booking_notice_days * 86400000,
)
    .toISOString()
    .slice(0, 10);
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
const pricePreview = computed(() => {
    const r = selectedRate.value,
        p = selected.value;
    if (!r || !p) return null;
    const kids = p.rates?.length
        ? request.travelers.filter(
              (t) => t.type === 'Child' && (t.age ?? 0) >= p.free_under,
          ).length
        : Number(request.children);
    return (
        Number(request.adults) * r.adult_cents +
        kids * r.child_cents +
        Number(request.singles) * r.single_cents +
        (p.supplements || []).reduce(
            (n, s, i) =>
                n +
                (s.mandatory || request.supplement_ids.includes(i)
                    ? (Number(request.adults) + kids) * s.price_cents
                    : 0),
            0,
        )
    );
});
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
        .transform(() => ({ ...p, active: !p.active }))
        .post(savePackage.url(), { preserveScroll: true });
}
</script>
<template>
    <div>
        <Head :title="title" /><TailorMadeRequest
            v-if="tailorOpen"
            @close="tailorOpen = false"
        /><BookingDocument
            v-if="documentBooking"
            :booking="documentBooking"
            :mode="documentMode"
            @close="documentBooking = null"
        />
        <section
            v-if="collectBooking && can('b2b.collections.collect')"
            class="flow-card"
        >
            <h2>
                Record payment — {{ collectBooking.invoice_code }}
                <button class="flow-button" @click="collectBooking = null">
                    Close
                </button>
            </h2>
            <form
                class="flow-body flow-form"
                @submit.prevent="
                    paymentForm.post(recordPayment.url(collectBooking.id), {
                        preserveScroll: true,
                        onSuccess: () => {
                            collectBooking = null;
                            paymentForm.reset();
                        },
                    })
                "
            >
                <label
                    >Amount paid ($)<input
                        type="number"
                        min="0.01"
                        step="0.01"
                        :max="collectBooking.remaining_cents / 100"
                        :value="paymentForm.amount_cents / 100"
                        @input="
                            paymentForm.amount_cents = Math.round(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) * 100,
                            )
                        "
                        required /></label
                ><label
                    >Date<input
                        v-model="paymentForm.date"
                        type="date"
                        required /></label
                ><label
                    >Method<select v-model="paymentForm.method">
                        <option>Bank transfer</option>
                        <option>Cash</option>
                        <option>Card</option>
                        <option>Other</option>
                    </select></label
                ><label
                    >Reference<input v-model="paymentForm.reference" /></label
                ><label
                    >Receipt screenshot<input
                        type="file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        required
                        @change="
                            paymentForm.receipt =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] || null
                        " /></label
                ><button
                    class="flow-button primary"
                    :disabled="paymentForm.processing"
                >
                    Record payment
                </button>
                <p
                    v-for="(e, k) in paymentForm.errors"
                    :key="k"
                    class="flow-error"
                >
                    {{ e }}
                </p>
            </form>
        </section>
        <div class="no-print">
            <p class="flow-muted">
                Dashboard /
                {{ view === 'collections' ? 'Accounting' : 'B2B' }} /
                {{ title }}
            </p>
            <div class="sales-heading">
                <h1>{{ title }}</h1>
                <button
                    v-if="partner && can('partner.packages.create_request')"
                    class="flow-button primary"
                    @click="tailorOpen = true"
                >
                    Tailor-made request
                </button>
                <FlowGuide v-if="view !== 'packages'" />
                <select
                    v-if="view === 'packages'"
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
            <div class="flow-info">
                {{
                    partner
                        ? 'Browse our packages and track your agency bookings.'
                        : view === 'packages'
                          ? 'The packages partners see in their portal, grouped by language. Prices per adult and per child are what partners pay; our cost is internal.'
                          : view === 'collections'
                            ? 'Every B2B booking that Sales B2B approves lands here with its invoice and the deadline for receiving the money. Click ✓ Received when the agency’s transfer arrives.'
                            : view === 'partners'
                              ? 'Each partner agency gets its own account and sees only its own bookings.'
                              : 'Review booking requests from partner agencies and set their payment deadlines.'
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
                                required /></label
                        ><label
                            >Language<select v-model="form.language">
                                <option>English</option>
                                <option>Spanish</option>
                                <option>Italian</option>
                                <option>French</option>
                            </select></label
                        ><DestinationPicker
                            v-model="form.destination"
                            style="grid-column: 1/-1"
                        /><label
                            >Days<input
                                v-model="form.days"
                                type="number"
                                min="1" /></label
                        ><label
                            >Nights<input
                                v-model="form.nights"
                                type="number"
                                min="0" /></label
                        ><label v-for="[key, label] in priceFields" :key="key"
                            >{{ label
                            }}<input
                                type="number"
                                min="0"
                                step="0.01"
                                :value="form[key] / 100"
                                @input="
                                    form[key] = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                " /></label
                        ><label
                            >Highlights (comma separated)<input
                                v-model="form.highlights" /></label
                        ><label
                            >Program — one day per line<textarea
                                v-model="form.program"
                                rows="5"
                                required
                            /></label
                        ><label
                            >Included<textarea
                                v-model="form.included"
                                rows="5"
                            /></label
                        ><label
                            >Visible to partners<select v-model="form.active">
                                <option :value="true">Visible</option>
                                <option :value="false">Hidden</option>
                            </select></label
                        >
                    </div>
                    <div class="flow-form">
                        <label
                            >Infants (free) — under age<input
                                v-model.number="form.free_under"
                                type="number"
                                min="0"
                                max="17" /></label
                        ><label
                            >Children — up to age<input
                                v-model.number="form.child_max"
                                type="number"
                                min="1"
                                max="17" /></label
                        ><label
                            >Adults — from age<output>{{
                                Number(form.child_max) + 1
                            }}</output></label
                        >
                    </div>
                    <SeasonRates
                        v-model:rates="form.rates"
                        v-model:supplements="form.supplements"
                    />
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
                        'Adult',
                        'Child',
                        'Margin / adult',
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
                        <td>{{ money(p.adult_cents) }}</td>
                        <td>{{ money(p.child_cents) }}</td>
                        <td>
                            {{
                                p.adult_cents
                                    ? (
                                          ((p.adult_cents -
                                              (p.adult_cost_cents || 0)) /
                                              p.adult_cents) *
                                          100
                                      ).toFixed(0) + '%'
                                    : '—'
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
            <div v-if="view === 'packages' && partner">
                <input
                    v-model="search"
                    placeholder="Search packages…"
                    style="margin-bottom: 16px"
                />
                <div class="b2b-grid">
                    <section
                        v-for="p in visiblePackages"
                        :key="p.id"
                        class="flow-card"
                    >
                        <div class="b2b-banner">
                            <FlowIcon name="map" :size="36" /><span>{{
                                p.destination
                            }}</span>
                        </div>
                        <div class="flow-body">
                            <span class="sales-badge"
                                >{{ p.language }} · {{ p.days }}D /
                                {{ p.nights }}N</span
                            >
                            <h2 style="padding-left: 0">{{ p.title }}</h2>
                            <p class="flow-muted">{{ p.highlights }}</p>
                            <p style="margin-top: 12px">
                                <b>{{ money(p.adult_cents) }}</b> / adult ·
                                {{ money(p.child_cents) }} / child
                            </p>
                            <p
                                v-if="
                                    !partner && can('b2b.packages.view_costs')
                                "
                                class="flow-muted"
                            >
                                PKG-{{ p.id }} ·
                                {{ p.active ? 'Visible' : 'Hidden' }} · Margin /
                                adult:
                                {{
                                    (
                                        ((p.adult_cents -
                                            (p.adult_cost_cents || 0)) /
                                            p.adult_cents) *
                                        100
                                    ).toFixed(1)
                                }}%
                            </p>
                            <div class="sales-actions">
                                <button
                                    class="flow-button primary"
                                    @click="selected = p"
                                >
                                    View &amp; book</button
                                ><button
                                    v-if="can('b2b.packages.update')"
                                    class="flow-button"
                                    @click="edit(p)"
                                >
                                    Edit
                                </button>
                            </div>
                        </div>
                    </section>
                </div>
                <p v-if="!visiblePackages.length" class="flow-empty">
                    No packages found.
                </p>
            </div>
            <div v-if="view === 'partners' && credentials" class="flow-info">
                Login for <b>{{ credentials.username }}</b> — password:
                <b>{{ credentials.password }}</b>. Copy these credentials now;
                this password is shown once.
            </div>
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
                                        Edit / reset password</button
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
            <section
                v-if="
                    ['bookings', 'collections'].includes(view) ||
                    (partner && view === 'packages')
                "
                class="flow-card"
            >
                <h2>
                    <FlowIcon name="check" />{{ title
                    }}<span class="hint">{{ bookings.length }} bookings</span>
                </h2>
                <div v-if="view === 'bookings'" class="flow-body sales-actions">
                    <button
                        v-for="value in [
                            'Pending',
                            'Approved',
                            'Rejected',
                            'All',
                        ]"
                        :key="value"
                        class="flow-button"
                        :class="{ primary: tab === value }"
                        @click="tab = value"
                    >
                        {{ value }}
                        {{
                            value === 'All'
                                ? ''
                                : ' (' +
                                  bookings.filter((b) => b.status === value)
                                      .length +
                                  ')'
                        }}
                    </button>
                </div>
                <FlowDataTable
                    v-if="view === 'collections'"
                    :headers="[
                        'Invoice',
                        'Agency',
                        'Booking',
                        'Check-in',
                        'Amount',
                        'Deadline',
                        'Status',
                        '',
                    ]"
                    :empty="!bookings.length"
                    message="No approved B2B bookings yet."
                    ><tr v-for="b in bookings" :key="b.id">
                        <td>
                            <b>{{ b.invoice_code }}</b
                            ><small>{{ b.approved_at?.slice(0, 10) }}</small>
                        </td>
                        <td><b>{{ b.user.name }}</b></td>
                        <td>
                            B2B-{{ b.id
                            }}<small
                                >{{ b.snapshot.title }} · {{ b.adults }} ad ·
                                {{ b.children }} ch</small
                            >
                        </td>
                        <td>{{ b.check_in }}</td>
                        <td><b>{{ money(b.total_cents) }}</b></td>
                        <td>{{ b.pay_due }}</td>
                        <td>
                            <span class="sales-badge">{{ status(b) }}</span>
                        </td>
                        <td>
                            <button
                                v-if="
                                    can('b2b.collections.collect') && !b.paid_at
                                "
                                class="flow-button primary"
                                :disabled="action.processing"
                                @click="
                                    collectBooking = b;
                                    paymentForm.amount_cents =
                                        b.remaining_cents;
                                "
                            >
                                ✓ Received
                            </button> <button
                                class="flow-button"
                                @click="openDocument(b, 'invoice')"
                            >
                                Invoice
                            </button>
                        </td>
                    </tr></FlowDataTable
                >
                <div v-else class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>Ref</th>
                                <th>Agency</th>
                                <th>Package</th>
                                <th>Check-in</th>
                                <th>Travelers</th>
                                <th>Total</th>
                                <th>Requested</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="b in visibleBookings" :key="b.id">
                                <td>
                                    B2B-{{ b.id }}
                                    <p>{{ b.invoice_code }}</p>
                                    <button
                                        class="flow-button"
                                        @click="openDocument(b)"
                                    >
                                        Details</button
                                    ><button
                                        v-if="b.status === 'Approved'"
                                        class="flow-button"
                                        @click="openDocument(b, 'letter')"
                                    >
                                        Letter (PDF)
                                    </button>
                                </td>
                                <td>{{ b.user.name }}</td>
                                <td>
                                    {{ b.snapshot.title }}
                                    <p class="flow-muted">
                                        {{ b.snapshot.language }}
                                    </p>
                                </td>
                                <td>{{ b.check_in }}</td>
                                <td>
                                    {{ b.adults }} ad · {{ b.children }} ch
                                    <p class="flow-muted">
                                        {{ b.nationality }}
                                    </p>
                                    <p>{{ b.notes }}</p>
                                </td>
                                <td>
                                    {{
                                        b.tailor_made && b.status === 'Pending'
                                            ? 'To be priced'
                                            : money(b.total_cents)
                                    }}<small v-if="b.invoice_code"
                                        >Paid {{ money(b.received_cents) }} ·
                                        {{ money(b.remaining_cents) }}
                                        left</small
                                    >
                                </td>
                                <td>{{ b.created_at?.slice(0, 10) || '—' }}</td>
                                <td>
                                    <span class="sales-badge">{{
                                        status(b)
                                    }}</span>
                                    <p>{{ b.reason }}</p>
                                    <div
                                        v-if="
                                            partner && b.status !== 'Rejected'
                                        "
                                        class="b2b-tracker"
                                    >
                                        <span
                                            v-for="(step, i) in [
                                                'Request sent',
                                                'Confirmed by FLOW',
                                                'Payment',
                                                'Paid',
                                            ]"
                                            :key="step"
                                            :style="{
                                                color:
                                                    b.paid_at ||
                                                    i <
                                                        (b.status === 'Pending'
                                                            ? 1
                                                            : 3)
                                                        ? '#166534'
                                                        : '#6b7280',
                                            }"
                                            >{{ i + 1 }}. {{ step }}</span
                                        >
                                    </div>
                                </td>
                                <td>
                                    <button
                                        v-if="
                                            (can('b2b.bookings.approve') ||
                                                can('b2b.bookings.reject')) &&
                                            b.status === 'Pending'
                                        "
                                        class="flow-button"
                                        @click="review = b.id"
                                    >
                                        Review</button
                                    ><button
                                        v-if="
                                            can('b2b.collections.collect') &&
                                            b.status === 'Approved' &&
                                            !b.paid_at
                                        "
                                        class="flow-button primary"
                                        :disabled="action.processing"
                                        @click="
                                            collectBooking = b;
                                            paymentForm.amount_cents =
                                                b.remaining_cents;
                                        "
                                    >
                                        ✓ Received</button
                                    ><button
                                        v-if="b.invoice_code"
                                        class="flow-button"
                                        @click="openDocument(b, 'invoice')"
                                    >
                                        Invoice
                                    </button>
                                    <div v-if="review === b.id">
                                        <label
                                            >Payment deadline<input
                                                type="date"
                                                v-model="
                                                    action.pay_due
                                                " /></label
                                        ><textarea
                                            v-model="action.reason"
                                            placeholder="Reason for rejection"
                                        /><button
                                            v-if="can('b2b.bookings.approve')"
                                            class="flow-button primary"
                                            :disabled="action.processing"
                                            @click="decide(b, 'approve')"
                                        >
                                            Approve</button
                                        ><button
                                            v-if="can('b2b.bookings.reject')"
                                            class="flow-button"
                                            :disabled="action.processing"
                                            @click="decide(b, 'reject')"
                                        >
                                            Reject
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!visibleBookings.length">
                                <td colspan="9" class="flow-empty">
                                    No bookings yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-for="(error, key) in action.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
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
                        <p style="white-space: pre-line">
                            {{ selected.program }}
                        </p>
                        <h3>Included</h3>
                        <p style="white-space: pre-line">
                            {{ selected.included }}
                        </p>
                        <form v-if="partner" @submit.prevent="sendBooking">
                            <div class="flow-form">
                                <label
                                    >Check-in<input
                                        :min="minCheckIn"
                                        type="date"
                                        v-model="request.check_in"
                                        required /></label
                                ><label
                                    >Adults<input
                                        type="number"
                                        min="1"
                                        v-model="request.adults" /></label
                                ><label
                                    >Children<input
                                        type="number"
                                        min="0"
                                        v-model="request.children" /></label
                                ><label
                                    >Check-out<output>{{
                                        checkout
                                    }}</output></label
                                ><label
                                    >Travelers' nationality<input
                                        v-model="request.nationality"
                                        required /></label
                                ><label
                                    >Notes<textarea v-model="request.notes" />
                                </label>
                            </div>
                            <div class="flow-form">
                                <label
                                    >Single supplement<input
                                        v-model.number="request.singles"
                                        type="number"
                                        min="0"
                                        :max="request.adults"
                                /></label>
                            </div>
                            <label
                                v-for="(s, i) in selected.supplements"
                                :key="i"
                                style="display: flex; gap: 8px; margin: 8px 0"
                                ><input
                                    v-model="request.supplement_ids"
                                    type="checkbox"
                                    :value="i"
                                    :disabled="s.mandatory"
                                    style="width: auto"
                                />{{ s.name }} · {{ money(s.price_cents) }} /
                                person
                                {{ s.mandatory ? '(Mandatory)' : '' }}</label
                            ><BookingTravelers
                                v-model="request.travelers"
                                :adults="Number(request.adults)"
                                :children="Number(request.children)"
                                :child-max="selected.child_max"
                            />
                            <p
                                v-if="selected.rates?.length && !selectedRate"
                                class="flow-error"
                            >
                                No season rate is available for this date.
                            </p>
                            <p>
                                Total:
                                <b>{{
                                    pricePreview === null
                                        ? '—'
                                        : money(pricePreview)
                                }}</b>
                            </p>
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
.package-form > label:first-child,
.package-form > label:nth-child(10),
.package-form > label:nth-child(11),
.package-form > label:nth-child(12) {
    grid-column: span 2;
}
.package-form {
    align-items: start;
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

.b2b-tracker {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 10px;
    margin-top: 8px;
}
.b2b-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 18px;
}
.b2b-banner {
    background: linear-gradient(135deg, #a3161e, #7c1117);
    color: white;
    padding: 28px;
    display: flex;
    gap: 18px;
    align-items: center;
    font-size: 20px;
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
