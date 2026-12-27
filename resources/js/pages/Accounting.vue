<script setup lang="ts">
import CompanyDocumentHeader from '@/components/CompanyDocumentHeader.vue';
import CompanyDocumentFooter from '@/components/CompanyDocumentFooter.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import FlowGuide from '@/components/FlowGuide.vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import FinancialReport from '@/components/FinancialReport.vue';
import { show, update } from '@/routes/trips';
import {
    index as accountingIndex,
    vendor as saveVendor,
    transaction,
    expense as saveExpense,
    destroyExpense,
    destroyVendor,
    receipt,
} from '@/routes/accounting';
import { index as b2bIndex } from '@/routes/b2b';
import { show as showHotel } from '@/routes/hotels';
import {
    money,
    day,
    received,
    cost,
    billPaid,
    aging,
    invoiceStatus,
    ledger,
    type FinanceTrip,
    type Vendor,
    type Transaction,
    type Expense,
    type Booking,
    type Service,
} from '@/lib/accounting';
const props = defineProps<{
    view: string;
    trips: FinanceTrip[];
    vendors: Vendor[];
    transactions: Transaction[];
    expenses: Expense[];
    bookings: Booking[];
    today: string;
    selectedVendorId: number | null;
}>();
const page = usePage();
const can = (p: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(p);
const titles: Record<string, string> = {
    invoices: 'Customer Invoices',
    receivables: 'Receivables',
    vendors: 'Vendors',
    bills: 'Vendor Bills',
    payables: 'Payables',
    expenses: 'Company Expenses',
    report: 'Financial Report',
};
const intros: Record<string, string> = {
    invoices:
        'An invoice is issued and numbered automatically when Accounting confirms the first payment (the same moment the Sales Order is created). Open one to see every detail or download it.',
    receivables:
        'What customers still owe us, by invoice, split by how late each batch is.',
    vendors:
        'Every vendor Reservation books with (hotels, B2B travel agencies, transport, activities) is added here automatically. Open a vendor for its full statement: what we billed, what we paid, and who owes whom.',
    bills: 'A bill is created the moment Reservation books a service. Accounting can split any bill into payment batches with their own due dates, and pays each batch.',
    payables:
        'What we still owe each vendor, split by how late each batch is — and, separately, vendors who owe us money (advances or refunds).',
    expenses:
        'Running costs of the company — salaries, rent, things bought for the office, marketing. Added manually by Accounting only; nothing flows in here automatically.',
};
const date = (s: string | null | undefined) =>
    s
        ? new Date(s).toLocaleDateString('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          })
        : '—';
const categories = [
    'Salaries',
    'Office rent',
    'Office purchases',
    'Marketing',
    'Utilities & internet',
    'Government & licenses',
    'Other',
];
const vendorTypes = [
    'Hotel',
    'B2B Agency',
    'Transport',
    'Activity',
    'Guide',
    'Other',
];
const selectedVendor = ref<number | null>(props.selectedVendorId);
const invoice = ref<FinanceTrip | null>(null);
const openBill = ref<string | null>(null);
const period = ref('all');
const deletion = ref<number | null>(null);
watch(
    () => props.view,
    () => {
        selectedVendor.value = null;
        invoice.value = null;
        openBill.value = null;
        period.value = 'all';
    },
);
const inPeriod = (s: string | null | undefined) =>
    !!s && (period.value === 'all' || day(s).startsWith(period.value));
const periods = computed(() =>
    Array.from(
        new Set(
            [
                ...props.expenses.map((x) => x.date),
                ...props.trips.map((t) => day(t.invoice_date)),
                ...props.bookings.map((b) => day(b.approved_at)),
            ]
                .filter(Boolean)
                .map((d) => d.slice(0, 7)),
        ),
    )
        .sort()
        .reverse(),
);
const bills = computed(() =>
    props.trips
        .flatMap((t) => (t.program || []).map((l, index) => ({ t, l, index })))
        .filter((x) => x.l.status === 'booked')
        .sort(
            (a, b) =>
                Number(billPaid(a.l) >= a.l.cost_cents) -
                    Number(billPaid(b.l) >= b.l.cost_cents) ||
                (
                    a.l.installments.find((i) => !i.paid)?.due || ''
                ).localeCompare(
                    b.l.installments.find((i) => !i.paid)?.due || '',
                ),
        ),
);
const vendors = computed(() =>
    props.vendors
        .map((v) => ({ v, L: ledger(v, props.trips, props.transactions) }))
        .sort((a, b) => b.L.billed - a.L.billed),
);
const current = computed(() =>
    vendors.value.find((x) => x.v.id === selectedVendor.value),
);
const receivables = computed(() =>
    props.trips
        .filter((t) => t.invoice_code && t.price_cents > received(t))
        .map((t) => ({
            t,
            b: aging(
                t.payments.filter((p) => p.status !== 'confirmed'),
                props.today,
            ),
        })),
);
const owe = computed(() => vendors.value.filter((x) => x.L.balance > 0));
const owed = computed(() => vendors.value.filter((x) => x.L.balance < 0));
const outstandingB2b = computed(() => props.bookings.filter((b) => !b.paid_at));
const expenses = computed(() => props.expenses.filter((x) => inPeriod(x.date)));
const expenseTotal = computed(() =>
    expenses.value.reduce((n, x) => n + x.amount_cents, 0),
);
const byCategory = computed(() =>
    categories
        .map((c) => ({
            name: c,
            amount: expenses.value
                .filter((x) => x.category === c)
                .reduce((n, x) => n + x.amount_cents, 0),
        }))
        .filter((c) => c.amount),
);
const ageVendor = (L: ReturnType<typeof ledger>) =>
    aging(
        L.bills.flatMap((x) => x.l.installments.filter((i) => !i.paid)),
        props.today,
    );
const nextVendor = (L: ReturnType<typeof ledger>) =>
    L.bills
        .flatMap((x) => x.l.installments.filter((i) => !i.paid))
        .sort((a, b) => a.due.localeCompare(b.due))[0];
const nextPayment = (t: FinanceTrip) =>
    t.payments
        .filter((p) => p.status !== 'confirmed')
        .sort((a, b) => a.due.localeCompare(b.due))[0];
const statusBill = (l: Service) =>
    billPaid(l) >= l.cost_cents
        ? 'Paid'
        : l.installments.some((i) => !i.paid && i.due < props.today)
          ? 'Overdue'
          : billPaid(l) > 0
            ? 'Partially paid'
            : 'Unpaid';
const balance = (n: number) =>
    n > 0
        ? `We owe ${money(n)}`
        : n < 0
          ? `They owe us ${money(-n)}`
          : 'Settled';
const stats = computed(() => {
    if (props.view === 'invoices')
        return [
            [
                'Invoiced',
                money(props.trips.reduce((n, t) => n + t.price_cents, 0)),
            ],
            [
                'Collected',
                money(props.trips.reduce((n, t) => n + received(t), 0)),
            ],
            [
                'Outstanding',
                money(
                    props.trips.reduce(
                        (n, t) => n + t.price_cents - received(t),
                        0,
                    ),
                ),
            ],
            [
                'Overdue invoices',
                props.trips.filter(
                    (t) => invoiceStatus(t, props.today) === 'Overdue',
                ).length,
            ],
        ];
    if (props.view === 'receivables')
        return [
            [
                'Total receivable',
                money(
                    receivables.value.reduce(
                        (n, r) => n + r.t.price_cents - received(r.t),
                        0,
                    ),
                ),
            ],
            [
                'Not yet due',
                money(receivables.value.reduce((n, r) => n + r.b[0], 0)),
            ],
            [
                '1–30 days late',
                money(receivables.value.reduce((n, r) => n + r.b[1], 0)),
            ],
            [
                'Over 30 days late',
                money(
                    receivables.value.reduce((n, r) => n + r.b[2] + r.b[3], 0),
                ),
            ],
        ];
    if (props.view === 'bills')
        return [
            [
                'Total billed',
                money(bills.value.reduce((n, x) => n + x.l.cost_cents, 0)),
            ],
            ['Paid', money(bills.value.reduce((n, x) => n + billPaid(x.l), 0))],
            [
                'Still to pay',
                money(
                    bills.value.reduce(
                        (n, x) => n + x.l.cost_cents - billPaid(x.l),
                        0,
                    ),
                ),
            ],
            [
                'Overdue bills',
                bills.value.filter((x) => statusBill(x.l) === 'Overdue').length,
            ],
        ];
    if (props.view === 'payables')
        return [
            [
                'We owe vendors',
                money(owe.value.reduce((n, x) => n + x.L.balance, 0)),
            ],
            [
                'Not yet due',
                money(owe.value.reduce((n, x) => n + ageVendor(x.L)[0], 0)),
            ],
            [
                'Overdue',
                money(
                    owe.value.reduce(
                        (n, x) =>
                            n +
                            ageVendor(x.L)
                                .slice(1)
                                .reduce((s, v) => s + v, 0),
                        0,
                    ),
                ),
            ],
            [
                'Vendors owe us',
                money(-owed.value.reduce((n, x) => n + x.L.balance, 0)),
            ],
        ];
    if (current.value && can('accounting.vendors.view_financial'))
        return [
            ['Total billed', money(current.value.L.billed)],
            ['Total paid & credits', money(current.value.L.paid)],
            [
                'Open bills',
                current.value.L.bills.filter(
                    (x) => billPaid(x.l) < x.l.cost_cents,
                ).length,
            ],
            ['Balance', balance(current.value.L.balance)],
        ];
    return [];
});
const deleteVendor = useForm<Record<string, never>>({});
const confirmVendorDelete = ref(false);
const vendorHasTransactions = computed(() =>
    props.transactions.some((entry) => entry.vendor_id === current.value?.v.id),
);
const vendorForm = useForm({
    id: null as number | null,
    name: '',
    type: 'B2B Agency',
    country: '',
    contact: '',
});
function selectVendor(v: Vendor) {
    confirmVendorDelete.value = false;
    deleteVendor.clearErrors();
    selectedVendor.value = v.id;
    Object.assign(vendorForm, {
        id: v.id,
        name: v.name,
        type: v.type,
        country: v.country || '',
        contact: v.contact || '',
    });
}
watch(
    () => props.selectedVendorId,
    (id) => {
        selectedVendor.value = id;
        const vendor = props.vendors.find((v) => v.id === id);
        if (vendor) selectVendor(vendor);
    },
    { immediate: true },
);
function closeVendor() {
    selectedVendor.value = null;
    vendorForm.reset();
    cancelVendorDeletion();
}
function cancelVendorDeletion() {
    confirmVendorDelete.value = false;
    deleteVendor.clearErrors();
}
function removeVendor() {
    if (current.value) {
        deleteVendor.delete(destroyVendor.url(current.value.v.id), {
            onSuccess: closeVendor,
            preserveScroll: true,
        });
    }
}
const tx = useForm({
    type: 'Advance paid to vendor',
    amount_cents: 0,
    date: props.today,
    note: '',
});
const expense = useForm({
    date: props.today,
    category: 'Salaries',
    description: '',
    amount_cents: 0,
    receipt: null as File | null,
});
const extra = useForm({
    trip_id: 0,
    category: 'Trip extra',
    vendor: '',
    description: '',
    date: props.today,
    amount_cents: 0,
    receipt: null as File | null,
});
function addExtra() {
    if (!invoice.value) return;
    const id = invoice.value.id;
    extra.trip_id = id;
    extra.post(saveExpense.url(), {
        preserveScroll: true,
        onSuccess: () => {
            extra.reset();
            invoice.value = props.trips.find((t) => t.id === id) || null;
        },
    });
}
const removal = useForm({});
const payment = useForm({ action: 'pay', line: 0, installment: 0 });
const batches = useForm({
    action: 'installments',
    line: 0,
    installments: [] as { amount_cents: number; due: string }[],
});
function editBill(l: Service, index: number) {
    openBill.value = openBill.value === l.bill_code ? null : l.bill_code;
    batches.line = index;
    batches.installments = l.installments.map((i) => ({
        amount_cents: i.amount_cents,
        due: i.due,
    }));
}
function pay(t: FinanceTrip, index: number, i: number) {
    payment.line = index;
    payment.installment = i;
    payment.post(update.url(t.id), { preserveScroll: true });
}
const exportNode = ref<HTMLElement | null>(null);
function downloadInvoice() {
    if (!exportNode.value || !invoice.value) return;
    const body = exportNode.value.cloneNode(true) as HTMLElement;
    body.querySelectorAll('img').forEach((img) => {
        img.src = new URL(
            img.getAttribute('src') || '',
            window.location.origin,
        ).href;
    });
    body.querySelectorAll('button').forEach((b) => b.remove());
    const url = URL.createObjectURL(
        new Blob(
            [
                '<!doctype html><meta charset="utf-8"><title>Invoice</title><style>body{font:14px Arial;margin:40px;color:#1f2433}table{border-collapse:collapse;width:100%;margin:20px 0}td,th{border:1px solid #ddd;padding:10px;text-align:left}small{display:block}</style>' +
                    body.outerHTML,
            ],
            { type: 'text/html' },
        ),
    );
    const a = document.createElement('a');
    a.href = url;
    a.download = `${invoice.value.invoice_code}.html`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>
<template>
    <div class="accounting-page">
        <Head :title="titles[view]" />
        <p class="flow-muted">
            Dashboard / Accounting / {{ titles[view]
            }}<template v-if="current"> / {{ current.v.name }}</template>
        </p>
        <div class="sales-heading">
            <div>
                <h1>{{ current?.v.name || titles[view] }}</h1>
                <small v-if="current"
                    >{{ current.v.type }} · {{ current.v.country || '—' }} ·
                    {{ current.v.contact || 'no contact yet' }}</small
                >
            </div>
            <div class="actions">
                <select
                    v-if="['expenses', 'report'].includes(view)"
                    v-model="period"
                    aria-label="Period"
                >
                    <option value="all">All periods</option>
                    <option v-for="p in periods" :key="p" :value="p">
                        {{
                            new Date(p + '-01').toLocaleDateString('en-GB', {
                                month: 'long',
                                year: 'numeric',
                            })
                        }}
                    </option></select
                ><button
                    v-if="current"
                    class="flow-button"
                    @click="closeVendor"
                >
                    All vendors</button
                ><FlowGuide v-else-if="view !== 'report'" />
                <Link
                    v-if="
                        view === 'vendors' &&
                        current?.v.catalog_hotel_id &&
                        can('hotels.view')
                    "
                    :href="showHotel(current.v.catalog_hotel_id)"
                    class="flow-button"
                >
                    View hotel &amp; prices
                </Link>
                <template
                    v-if="
                        view === 'vendors' &&
                        current &&
                        can('accounting.vendors.delete') &&
                        !current.v.catalog_hotel_id &&
                        !vendorHasTransactions
                    "
                >
                    <button
                        v-if="!confirmVendorDelete"
                        type="button"
                        class="flow-button"
                        @click="confirmVendorDelete = true"
                    >
                        Delete vendor
                    </button>
                    <template v-else>
                        <span>Permanently delete {{ current.v.name }}?</span>
                        <button
                            type="button"
                            class="flow-button primary"
                            :disabled="deleteVendor.processing"
                            @click="removeVendor"
                        >
                            Delete vendor
                        </button>
                        <button
                            type="button"
                            class="flow-button"
                            :disabled="deleteVendor.processing"
                            @click="cancelVendorDeletion"
                        >
                            Cancel
                        </button>
                    </template>
                </template>
            </div>
        </div>
        <template
            v-if="
                view === 'vendors' &&
                current &&
                can('accounting.vendors.delete')
            "
        >
            <p v-if="current.v.catalog_hotel_id" class="flow-info">
                Remove the linked hotel from Hotels &amp; prices before deleting
                this vendor.
            </p>
            <p v-else-if="vendorHasTransactions" class="flow-info">
                This vendor has accounting records and cannot be deleted.
            </p>
            <p
                v-else-if="deleteVendor.errors.vendor"
                role="alert"
                class="flow-error"
            >
                {{ deleteVendor.errors.vendor }}
            </p>
        </template>
        <div v-if="intros[view] && !current" class="flow-info">
            {{ intros[view] }}
        </div>
        <section
            v-if="
                view === 'vendors' &&
                (vendorForm.id
                    ? can('accounting.vendors.update')
                    : can('accounting.vendors.create'))
            "
            class="flow-card"
        >
            <h2>
                {{ current ? 'Vendor details' : 'Add a vendor'
                }}<span v-if="!current" class="hint"
                    >Or just type a new name when booking — it is created
                    automatically</span
                >
            </h2>
            <form
                class="flow-body form-grid"
                @submit.prevent="
                    vendorForm.post(saveVendor.url(), {
                        preserveScroll: true,
                        onSuccess: () => {
                            if (!current) vendorForm.reset();
                        },
                    })
                "
            >
                <label
                    >Name<input
                        v-model="vendorForm.name"
                        :readonly="!!current"
                        required /></label
                ><label
                    >Type<select v-model="vendorForm.type">
                        <option v-for="t in vendorTypes" :key="t">
                            {{ t }}
                        </option>
                    </select></label
                ><label>Country<input v-model="vendorForm.country" /></label
                ><label
                    >Contact
                    <div class="actions">
                        <input
                            v-model="vendorForm.contact"
                            placeholder="Phone or email"
                        /><button
                            class="flow-button primary"
                            :disabled="vendorForm.processing"
                        >
                            {{ current ? 'Save' : 'Add' }}
                        </button>
                    </div></label
                >
                <p
                    v-for="(e, k) in vendorForm.errors"
                    :key="k"
                    class="flow-error"
                >
                    {{ e }}
                </p>
            </form>
        </section>
        <div v-if="stats.length" class="kpi-grid">
            <article v-for="s in stats" :key="s[0]" class="finance-kpi">
                <small>{{ s[0] }}</small><strong>{{ s[1] }}</strong>
            </article>
        </div>
        <template v-if="view === 'invoices'"
            ><section class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Invoice no.',
                        'Date',
                        'Customer',
                        'Sales order',
                        'Total',
                        'Paid',
                        'Balance',
                        'Next due',
                        'Status',
                        '',
                    ]"
                    :empty="!trips.length"
                    message="No invoices yet."
                    ><tr v-for="t in trips" :key="t.id">
                        <td class="red">{{ t.invoice_code }}</td>
                        <td>{{ date(t.invoice_date) }}</td>
                        <td>
                            <b>{{ t.name }}</b
                            ><small>
                                <template v-if="t.customer_code">{{ t.customer_code }} · </template>
                                {{ t.owner_name }}
                            </small>
                        </td>
                        <td>
                            <Link :href="show(t.id)" class="red"
                                >SO {{ t.order_code }}</Link
                            >
                        </td>
                        <td class="n">{{ money(t.price_cents) }}</td>
                        <td class="n">{{ money(received(t)) }}</td>
                        <td class="n">
                            <b>{{ money(t.price_cents - received(t)) }}</b>
                        </td>
                        <td>
                            {{
                                nextPayment(t)
                                    ? money(nextPayment(t)!.amount_cents) +
                                      ' · ' +
                                      date(nextPayment(t)!.due)
                                    : '—'
                            }}
                        </td>
                        <td>
                            <span
                                class="status"
                                :class="invoiceStatus(t, today)"
                                >{{ invoiceStatus(t, today) }}</span
                            >
                        </td>
                        <td>
                            <button class="flow-button" @click="invoice = t">
                                View
                            </button>
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <section class="flow-card">
                <h2>
                    B2B invoices<span class="hint"
                        >Issued when Sales B2B approves a partner booking</span
                    >
                </h2>
                <FlowDataTable
                    :headers="[
                        'Invoice no.',
                        'Date',
                        'Agency',
                        'Booking',
                        'Total',
                        'Pay by',
                        'Status',
                        '',
                    ]"
                    :empty="!bookings.length"
                    message="None yet."
                    ><tr v-for="b in bookings" :key="b.id">
                        <td class="red">{{ b.invoice_code }}</td>
                        <td>{{ date(b.approved_at) }}</td>
                        <td><b>{{ b.user.name }}</b></td>
                        <td>
                            B2B-{{ b.id }}<small>{{ b.snapshot.title }}</small>
                        </td>
                        <td class="n">{{ money(b.total_cents) }}</td>
                        <td>{{ date(b.pay_due) }}</td>
                        <td>
                            <span
                                class="status"
                                :class="
                                    b.paid_at
                                        ? 'Paid'
                                        : b.pay_due < today
                                          ? 'Overdue'
                                          : 'Unpaid'
                                "
                                >{{
                                    b.paid_at
                                        ? 'Paid'
                                        : b.pay_due < today
                                          ? 'Overdue'
                                          : 'Unpaid'
                                }}</span
                            >
                        </td>
                        <td>
                            <Link
                                :href="
                                    b2bIndex({
                                        query: {
                                            view: 'collections',
                                            invoice: b.id,
                                        },
                                    })
                                "
                                class="flow-button"
                                >View</Link
                            >
                        </td>
                    </tr></FlowDataTable
                >
            </section></template
        >
        <template v-if="view === 'receivables'"
            ><section class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Customer',
                        'Invoice',
                        'Total',
                        'Received',
                        'Outstanding',
                        'Not yet due',
                        '1–30 late',
                        '31–60 late',
                        '60+ late',
                    ]"
                    :empty="!receivables.length"
                    message="Nothing outstanding."
                    ><tr v-for="{ t, b } in receivables" :key="t.id">
                        <td>
                            <Link :href="show(t.id)" class="red">{{
                                t.name
                            }}</Link
                            ><small>{{ t.owner_name }}</small>
                        </td>
                        <td>{{ t.invoice_code }}</td>
                        <td class="n">{{ money(t.price_cents) }}</td>
                        <td class="n">{{ money(received(t)) }}</td>
                        <td class="n">
                            <b>{{ money(t.price_cents - received(t)) }}</b>
                        </td>
                        <td
                            v-for="(v, i) in b"
                            :key="i"
                            class="n"
                            :class="{ late: i > 0 && v > 0 }"
                        >
                            {{ v ? money(v) : '—' }}
                        </td>
                    </tr>
                    <tr v-if="receivables.length" class="total">
                        <td colspan="4">Total</td>
                        <td class="n">
                            {{
                                money(
                                    receivables.reduce(
                                        (n, r) =>
                                            n + r.t.price_cents - received(r.t),
                                        0,
                                    ),
                                )
                            }}
                        </td>
                        <td v-for="i in [0, 1, 2, 3]" :key="i" class="n">
                            {{
                                money(
                                    receivables.reduce((n, r) => n + r.b[i], 0),
                                )
                            }}
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <section class="flow-card">
                <h2>
                    B2B agencies<span class="hint"
                        >From approved B2B bookings</span
                    >
                </h2>
                <FlowDataTable
                    :headers="[
                        'Agency',
                        'Invoice',
                        'Amount',
                        'Deadline',
                        'Status',
                    ]"
                    :empty="!outstandingB2b.length"
                    message="Nothing outstanding."
                    ><tr v-for="b in outstandingB2b" :key="b.id">
                        <td><b>{{ b.user.name }}</b></td>
                        <td>{{ b.invoice_code }}</td>
                        <td class="n">
                            {{ money(b.remaining_cents ?? b.total_cents) }}
                        </td>
                        <td>{{ date(b.pay_due) }}</td>
                        <td>
                            <span
                                class="status"
                                :class="
                                    b.pay_due < today ? 'Overdue' : 'Unpaid'
                                "
                                >{{
                                    b.pay_due < today ? 'Overdue' : 'Unpaid'
                                }}</span
                            >
                        </td>
                    </tr></FlowDataTable
                >
            </section></template
        >
        <template v-if="view === 'vendors'"
            ><section v-if="!current" class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Vendor',
                        'Type',
                        'Country',
                        'Contact',
                        ...(can('accounting.vendors.view_financial')
                            ? ['Trips', 'Billed', 'Paid', 'Balance']
                            : []),
                        '',
                    ]"
                    :empty="!vendors.length"
                    message="No vendors yet."
                    ><tr v-for="{ v, L } in vendors" :key="v.id">
                        <td><b>{{ v.name }}</b></td>
                        <td><span class="status">{{ v.type }}</span></td>
                        <td>{{ v.country || '—' }}</td>
                        <td>{{ v.contact || '—' }}</td>
                        <template
                            v-if="can('accounting.vendors.view_financial')"
                            ><td class="n">{{ L.trips }}</td>
                            <td class="n">{{ money(L.billed) }}</td>
                            <td class="n">{{ money(L.paid) }}</td>
                            <td>
                                <span class="status">{{
                                    balance(L.balance)
                                }}</span>
                            </td></template
                        >
                        <td>
                            <button
                                class="flow-button"
                                @click="selectVendor(v)"
                            >
                                Open
                            </button>
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <template v-else
                ><template v-if="can('accounting.vendors.view_financial')"
                    ><section
                        v-if="can('accounting.vendors.create_transaction')"
                        class="flow-card"
                    >
                        <h2>
                            Record an advance or a refund<span class="hint"
                                >Money we paid in advance, or money the vendor
                                owes us back</span
                            >
                        </h2>
                        <form
                            class="flow-body form-grid"
                            @submit.prevent="
                                tx.post(transaction.url(current.v.id), {
                                    preserveScroll: true,
                                    onSuccess: () => tx.reset(),
                                })
                            "
                        >
                            <label
                                >Type<select v-model="tx.type">
                                    <option>Advance paid to vendor</option>
                                    <option>Refund due from vendor</option>
                                    <option>Refund received from vendor</option>
                                </select></label
                            ><label
                                >Amount ($)<input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    :value="tx.amount_cents / 100"
                                    @input="
                                        tx.amount_cents = Math.round(
                                            Number(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            ) * 100,
                                        )
                                    "
                                    required /></label
                            ><label
                                >Date<input
                                    v-model="tx.date"
                                    type="date"
                                    :max="today"
                                    required /></label
                            ><label
                                >Note
                                <div class="actions">
                                    <input v-model="tx.note" /><button
                                        class="flow-button primary"
                                        :disabled="tx.processing"
                                    >
                                        Add
                                    </button>
                                </div></label
                            >
                            <p
                                v-for="(e, k) in tx.errors"
                                :key="k"
                                class="flow-error"
                            >
                                {{ e }}
                            </p>
                        </form>
                    </section>
                    <section class="flow-card">
                        <h2>
                            Statement<span class="hint"
                                >Positive balance = we owe them · negative =
                                they owe us</span
                            >
                        </h2>
                        <FlowDataTable
                            :headers="[
                                'Date',
                                'Ref',
                                'Description',
                                'Billed (we owe)',
                                'Paid / credit',
                                'Balance',
                            ]"
                            :empty="!current.L.entries.length"
                            message="No transactions yet."
                            ><tr v-for="(e, i) in current.L.entries" :key="i">
                                <td>{{ date(e.date) }}</td>
                                <td>{{ e.ref }}</td>
                                <td>{{ e.description }}</td>
                                <td class="n">
                                    {{ e.billed ? money(e.billed) : '' }}
                                </td>
                                <td class="n">
                                    {{ e.paid ? money(e.paid) : '' }}
                                </td>
                                <td class="n"><b>{{ money(e.balance) }}</b></td>
                            </tr></FlowDataTable
                        >
                    </section></template
                >
                <div v-else class="flow-info">
                    Balances and payments are visible to Accounting and the GM
                    only.
                </div></template
            ></template
        >
        <template v-if="view === 'bills'"
            ><section class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Bill no.',
                        'Vendor',
                        'Service',
                        'Order',
                        'Amount',
                        'Paid',
                        'Payment batches',
                        'Status',
                        '',
                    ]"
                    :empty="!bills.length"
                    message="No bills yet."
                    ><template
                        v-for="{ t, l, index } in bills"
                        :key="l.bill_code"
                        ><tr>
                            <td class="red">{{ l.bill_code }}</td>
                            <td><b>{{ l.vendor }}</b></td>
                            <td>
                                {{ l.name
                                }}<small>conf {{ l.confirmation }}</small>
                            </td>
                            <td>
                                <Link :href="show(t.id)" class="red"
                                    >SO {{ t.order_code }}</Link
                                >
                            </td>
                            <td class="n">{{ money(l.cost_cents) }}</td>
                            <td class="n">{{ money(billPaid(l)) }}</td>
                            <td>
                                <small v-for="(i, k) in l.installments" :key="k"
                                    >{{ money(i.amount_cents) }} ·
                                    {{ date(i.due) }}
                                    <span
                                        :class="{
                                            late: !i.paid && i.due < today,
                                        }"
                                        >{{
                                            i.paid
                                                ? '✓'
                                                : i.due < today
                                                  ? 'late'
                                                  : ''
                                        }}</span
                                    ></small
                                >
                            </td>
                            <td>
                                <span class="status" :class="statusBill(l)">{{
                                    statusBill(l)
                                }}</span>
                            </td>
                            <td>
                                <button
                                    class="flow-button"
                                    @click="editBill(l, index)"
                                >
                                    {{
                                        openBill === l.bill_code
                                            ? 'Close'
                                            : can('accounting.bills.update')
                                              ? 'Batches & pay'
                                              : 'Batches'
                                    }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="openBill === l.bill_code" class="total">
                            <td colspan="9">
                                <b
                                    >Payment batches for {{ l.bill_code }} —
                                    {{ l.vendor }} ·
                                    {{ money(l.cost_cents) }}</b
                                ><FlowDataTable
                                    :headers="[
                                        '#',
                                        'Amount',
                                        'Due date',
                                        'Status',
                                        '',
                                    ]"
                                    ><tr
                                        v-for="(i, k) in l.installments"
                                        :key="k"
                                    >
                                        <td>Batch {{ k + 1 }}</td>
                                        <td>{{ money(i.amount_cents) }}</td>
                                        <td>{{ date(i.due) }}</td>
                                        <td>
                                            {{
                                                i.paid
                                                    ? 'Paid ' + date(i.paid_at)
                                                    : i.due < today
                                                      ? 'Overdue'
                                                      : 'Due'
                                            }}
                                        </td>
                                        <td>
                                            <button
                                                v-if="
                                                    !i.paid &&
                                                    can('accounting.bills.pay')
                                                "
                                                class="flow-button"
                                                :disabled="payment.processing"
                                                @click="pay(t, index, k)"
                                            >
                                                Pay {{ money(i.amount_cents) }}
                                            </button>
                                        </td>
                                    </tr></FlowDataTable
                                >
                                <form
                                    v-if="
                                        can('accounting.bills.update') &&
                                        t.stage !== 'completed'
                                    "
                                    @submit.prevent="
                                        batches.post(update.url(t.id), {
                                            preserveScroll: true,
                                            onSuccess: () => (openBill = null),
                                        })
                                    "
                                >
                                    <div
                                        v-for="(i, k) in batches.installments"
                                        :key="k"
                                        class="actions batch"
                                    >
                                        <span>Batch {{ k + 1 }}</span
                                        ><input
                                            type="number"
                                            :readonly="l.installments[k]?.paid"
                                            min="0.01"
                                            step="0.01"
                                            :value="i.amount_cents / 100"
                                            aria-label="Amount"
                                            @input="
                                                i.amount_cents = Math.round(
                                                    Number(
                                                        (
                                                            $event.target as HTMLInputElement
                                                        ).value,
                                                    ) * 100,
                                                )
                                            "
                                            required
                                        /><input
                                            v-model="i.due"
                                            :readonly="l.installments[k]?.paid"
                                            type="date"
                                            aria-label="Due date"
                                            required
                                        /><button
                                            v-if="
                                                batches.installments.length >
                                                    1 &&
                                                !l.installments
                                                    .slice(k)
                                                    .some((i) => i.paid)
                                            "
                                            type="button"
                                            class="flow-button"
                                            aria-label="Remove batch"
                                            @click="
                                                batches.installments.splice(
                                                    k,
                                                    1,
                                                )
                                            "
                                        >
                                            ×
                                        </button>
                                    </div>
                                    <div class="actions">
                                        <button
                                            type="button"
                                            class="flow-button"
                                            @click="
                                                batches.installments.push({
                                                    amount_cents: 0,
                                                    due: today,
                                                })
                                            "
                                        >
                                            + Add batch</button
                                        ><button
                                            class="flow-button primary"
                                            :disabled="batches.processing"
                                        >
                                            Save batches</button
                                        ><span
                                            :class="
                                                batches.installments.reduce(
                                                    (n, i) =>
                                                        n + i.amount_cents,
                                                    0,
                                                ) === l.cost_cents
                                                    ? 'good'
                                                    : 'late'
                                            "
                                            >{{
                                                batches.installments.reduce(
                                                    (n, i) =>
                                                        n + i.amount_cents,
                                                    0,
                                                ) === l.cost_cents
                                                    ? 'Batches match the bill ✓'
                                                    : 'Batches must add up to ' +
                                                      money(l.cost_cents)
                                            }}</span
                                        >
                                    </div>
                                    <p
                                        v-for="(e, k) in batches.errors"
                                        :key="k"
                                        class="flow-error"
                                    >
                                        {{ e }}
                                    </p>
                                </form>
                            </td>
                        </tr></template
                    ></FlowDataTable
                >
            </section></template
        >
        <template v-if="view === 'payables'"
            ><section class="flow-card">
                <h2>We owe</h2>
                <FlowDataTable
                    :headers="[
                        'Vendor',
                        'Type',
                        'Balance',
                        'Not yet due',
                        '1–30 late',
                        '31–60 late',
                        '60+ late',
                        'Next payment',
                        '',
                    ]"
                    :empty="!owe.length"
                    message="We owe nothing."
                    ><tr v-for="{ v, L } in owe" :key="v.id">
                        <td><b>{{ v.name }}</b></td>
                        <td>{{ v.type }}</td>
                        <td class="n"><b>{{ money(L.balance) }}</b></td>
                        <td
                            v-for="(b, i) in ageVendor(L)"
                            :key="i"
                            class="n"
                            :class="{ late: i > 0 && b > 0 }"
                        >
                            {{ b ? money(b) : '—' }}
                        </td>
                        <td>
                            {{
                                nextVendor(L)
                                    ? money(nextVendor(L)!.amount_cents) +
                                      ' · ' +
                                      date(nextVendor(L)!.due)
                                    : '—'
                            }}
                        </td>
                        <td>
                            <Link
                                :href="
                                    accountingIndex({
                                        query: {
                                            view: 'vendors',
                                            vendor: v.id,
                                        },
                                    })
                                "
                                class="flow-button"
                                >Statement</Link
                            >
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <section class="flow-card">
                <h2>Vendors who owe us</h2>
                <FlowDataTable
                    :headers="[
                        'Vendor',
                        'Type',
                        'They owe us',
                        'Last entry',
                        '',
                    ]"
                    :empty="!owed.length"
                    message="No vendor owes us money."
                    ><tr v-for="{ v, L } in owed" :key="v.id">
                        <td><b>{{ v.name }}</b></td>
                        <td>{{ v.type }}</td>
                        <td class="n">{{ money(-L.balance) }}</td>
                        <td>{{ L.entries.at(-1)?.description }}</td>
                        <td>
                            <Link
                                :href="
                                    accountingIndex({
                                        query: {
                                            view: 'vendors',
                                            vendor: v.id,
                                        },
                                    })
                                "
                                class="flow-button"
                                >Statement</Link
                            >
                        </td>
                    </tr></FlowDataTable
                >
            </section></template
        >
        <template v-if="view === 'expenses'"
            ><section
                v-if="can('accounting.expenses.create')"
                class="flow-card"
            >
                <h2>Add an expense</h2>
                <form
                    class="flow-body form-grid"
                    @submit.prevent="
                        expense.post(saveExpense.url(), {
                            preserveScroll: true,
                            onSuccess: () => expense.reset(),
                        })
                    "
                >
                    <label
                        >Date<input
                            v-model="expense.date"
                            type="date"
                            :max="today"
                            required /></label
                    ><label
                        >Category<select v-model="expense.category">
                            <option v-for="c in categories" :key="c">
                                {{ c }}
                            </option>
                        </select></label
                    ><label
                        >Description<input
                            v-model="expense.description"
                            placeholder="e.g. December salaries — 6 staff"
                            required /></label
                    ><label
                        >Amount ($)<input
                            type="number"
                            min="0.01"
                            step="0.01"
                            :value="expense.amount_cents / 100"
                            @input="
                                expense.amount_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                            required /></label
                    ><label class="span2"
                        >Receipt / invoice (optional)<input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            @change="
                                expense.receipt =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] || null
                            "
                    /></label>
                    <div class="span2">
                        <button
                            class="flow-button primary"
                            :disabled="expense.processing"
                        >
                            Add expense
                        </button>
                    </div>
                    <p
                        v-for="(e, k) in expense.errors"
                        :key="k"
                        class="flow-error"
                    >
                        {{ e }}
                    </p>
                </form>
            </section>
            <div class="finance-grid">
                <section class="flow-card">
                    <h2>
                        By category<span class="hint"
                            >Total {{ money(expenseTotal) }}</span
                        >
                    </h2>
                    <div class="flow-body">
                        <div
                            v-for="c in byCategory"
                            :key="c.name"
                            class="bar-row"
                        >
                            <span>{{ c.name }}</span>
                            <div class="bar">
                                <i
                                    :style="{
                                        width:
                                            (c.amount /
                                                Math.max(
                                                    ...byCategory.map(
                                                        (x) => x.amount,
                                                    ),
                                                    1,
                                                )) *
                                                100 +
                                            '%',
                                    }"
                                />
                            </div>
                            <b>{{ money(c.amount) }}</b>
                        </div>
                        <p v-if="!byCategory.length" class="flow-muted">
                            No expenses in this period.
                        </p>
                    </div>
                </section>
                <section class="flow-card">
                    <FlowDataTable
                        :headers="[
                            'Date',
                            'Category',
                            'Description',
                            'Amount',
                            'Receipt',
                            '',
                        ]"
                        :empty="!expenses.length"
                        message="No expenses."
                        ><tr v-for="x in expenses" :key="x.id">
                            <td>{{ date(x.date) }}</td>
                            <td>
                                <span class="status">{{ x.category }}</span>
                            </td>
                            <td>{{ x.description }}</td>
                            <td class="n">
                                <b>{{ money(x.amount_cents) }}</b>
                            </td>
                            <td>
                                <a
                                    v-if="
                                        x.receipt_name &&
                                        can(
                                            'accounting.expenses.download_receipt',
                                        )
                                    "
                                    :href="receipt.url(x.id)"
                                    class="red"
                                    >📎 {{ x.receipt_name }}</a
                                ><span v-else>—</span>
                            </td>
                            <td v-if="can('accounting.expenses.delete')">
                                <div v-if="deletion === x.id" class="actions">
                                    <button
                                        class="flow-button"
                                        :disabled="removal.processing"
                                        @click="
                                            removal.delete(
                                                destroyExpense.url(x.id),
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        (deletion = null),
                                                },
                                            )
                                        "
                                    >
                                        Yes, delete</button
                                    ><button
                                        class="flow-button"
                                        @click="deletion = null"
                                    >
                                        Cancel
                                    </button>
                                </div>
                                <button
                                    v-else
                                    class="flow-button"
                                    aria-label="Delete expense"
                                    @click="deletion = x.id"
                                >
                                    ×
                                </button>
                            </td>
                            <td v-else></td></tr
                    ></FlowDataTable>
                </section></div
        ></template>
        <FinancialReport
            v-if="view === 'report'"
            :trips="trips"
            :bookings="bookings"
            :expenses="expenses"
            :all-expenses="props.expenses"
            :vendors="vendors"
            :transactions="transactions"
            :period="period"
            :today="today"
        />
        <Teleport to="body"
            ><div
                v-if="invoice"
                class="finance-overlay"
                @click.self="invoice = null"
            >
                <section
                    class="finance-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Customer invoice"
                >
                    <div class="actions">
                        <button
                            v-if="can('accounting.invoices.export')"
                            class="flow-button primary"
                            @click="downloadInvoice"
                        >
                            Download invoice</button
                        ><button class="flow-button" @click="invoice = null">
                            Close
                        </button>
                    </div>
                    <div ref="exportNode">
                        <header class="invoice-heading">
                            <div>
                                <CompanyDocumentHeader />
                                <small>Tax invoice</small>
                            </div>
                            <div>
                                <h2>{{ invoice.invoice_code }}</h2>
                                <small
                                    >Date:
                                    {{ date(invoice.invoice_date) }}</small
                                ><small
                                    >Sales order:
                                    {{ invoice.order_code }}</small
                                ><small
                                    >Status:
                                    {{ invoiceStatus(invoice, today) }}</small
                                >
                            </div>
                        </header>
                        <p>
                            <b>Bill to</b><br />{{ invoice.name }}<template v-if="invoice.customer_code">
                                ({{ invoice.customer_code }})</template
                            ><br />{{ invoice.email }} · {{ invoice.phone
                            }}<br />{{ invoice.country }}
                        </p>
                        <FlowDataTable
                            :headers="['Description', 'Qty', 'Amount']"
                            ><tr>
                                <td>
                                    <b
                                        >Tour package —
                                        {{ invoice.destination }}</b
                                    ><small
                                        >{{ date(invoice.arrival) }} →
                                        {{ date(invoice.departure) }} ·
                                        {{ invoice.adults }} adults ·
                                        {{ invoice.children }} children</small
                                    ><small
                                        v-for="(l, i) in invoice.program"
                                        :key="i"
                                        >{{ l.name }} · {{ l.rooms }}</small
                                    >
                                </td>
                                <td>1</td>
                                <td>{{ money(invoice.price_cents) }}</td>
                            </tr>
                            <tr>
                                <td colspan="2">Total</td>
                                <td>{{ money(invoice.price_cents) }}</td>
                            </tr>
                            <tr>
                                <td colspan="2">Paid</td>
                                <td>{{ money(received(invoice)) }}</td>
                            </tr>
                            <tr>
                                <td colspan="2"><b>Balance due</b></td>
                                <td>
                                    <b>{{
                                        money(
                                            invoice.price_cents -
                                                received(invoice),
                                        )
                                    }}</b>
                                </td>
                            </tr></FlowDataTable
                        >
                        <h3>Payments received</h3>
                        <FlowDataTable
                            :headers="['Batch', 'Date', 'Amount']"
                            :empty="
                                !invoice.payments.some(
                                    (p) => p.status === 'confirmed',
                                )
                            "
                            ><tr
                                v-for="(p, i) in invoice.payments.filter(
                                    (p) => p.status === 'confirmed',
                                )"
                                :key="i"
                            >
                                <td>{{ p.label }}</td>
                                <td>{{ date(p.confirmed_at) }}</td>
                                <td>{{ money(p.amount_cents) }}</td>
                            </tr></FlowDataTable
                        >
                        <h3>Upcoming payments</h3>
                        <FlowDataTable
                            :headers="['Batch', 'Due date', 'Amount']"
                            :empty="
                                !invoice.payments.some(
                                    (p) => p.status !== 'confirmed',
                                )
                            "
                            ><tr
                                v-for="(p, i) in invoice.payments.filter(
                                    (p) => p.status !== 'confirmed',
                                )"
                                :key="i"
                            >
                                <td>{{ p.label }}</td>
                                <td>{{ date(p.due) }}</td>
                                <td>{{ money(p.amount_cents) }}</td>
                            </tr></FlowDataTable
                        >
                        <CompanyDocumentFooter />
                    </div>
                    <section class="flow-card">
                        <h2>Extra trip expenses</h2>
                        <FlowDataTable
                            :headers="[
                                'No.',
                                'Date',
                                'Description',
                                'Paid to',
                                'Amount',
                                'Invoice',
                            ]"
                            :empty="!invoice.extras?.length"
                            message="None so far."
                            ><tr v-for="x in invoice.extras" :key="x.id">
                                <td>EX-{{ x.id }}</td>
                                <td>{{ date(x.date) }}</td>
                                <td>{{ x.description }}</td>
                                <td>{{ x.vendor || '—' }}</td>
                                <td>{{ money(x.amount_cents) }}</td>
                                <td>
                                    <a
                                        v-if="
                                            x.receipt_name &&
                                            can(
                                                'accounting.expenses.download_receipt',
                                            )
                                        "
                                        :href="receipt.url(x.id)"
                                        >📎 {{ x.receipt_name }}</a
                                    ><span v-else>—</span>
                                </td>
                            </tr></FlowDataTable
                        >
                        <form
                            v-if="
                                can('accounting.expenses.create') &&
                                invoice.stage !== 'completed'
                            "
                            class="flow-body form-grid"
                            @submit.prevent="addExtra"
                        >
                            <label
                                >Description<input
                                    v-model="extra.description"
                                    required /></label
                            ><label
                                >Paid to (vendor, optional)<input
                                    v-model="extra.vendor" /></label
                            ><label
                                >Amount ($)<input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    :value="extra.amount_cents / 100"
                                    @input="
                                        extra.amount_cents = Math.round(
                                            Number(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            ) * 100,
                                        )
                                    "
                                    required /></label
                            ><label
                                >Date<input
                                    v-model="extra.date"
                                    type="date"
                                    :max="today"
                                    required /></label
                            ><label class="span2"
                                >Invoice / receipt<input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    @change="
                                        extra.receipt =
                                            ($event.target as HTMLInputElement)
                                                .files?.[0] || null
                                    " /></label
                            ><button
                                class="flow-button primary"
                                :disabled="extra.processing"
                            >
                                Add extra expense
                            </button>
                            <p
                                v-for="(e, k) in extra.errors"
                                :key="k"
                                class="flow-error"
                            >
                                {{ e }}
                            </p>
                        </form>
                    </section>
                </section>
            </div></Teleport
        >
    </div>
</template>
<style>
.accounting-page small,
.finance-dialog small {
    display: block;
    color: #6b7280;
    font-size: 11px;
}
.accounting-page .flow-info {
    margin-bottom: 14px;
}
.actions {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.accounting-page .actions input {
    min-width: 100px;
    flex: 1;
}
.red {
    color: #9f1820;
    font-weight: 600;
}
.n {
    text-align: right;
    white-space: nowrap;
}
.late {
    color: #b91c1c !important;
}
.good {
    color: #166534;
}
.status {
    display: inline-block;
    border-radius: 6px;
    background: #f1f3f6;
    padding: 3px 8px;
    font-size: 11px;
    white-space: nowrap;
}
.status.Paid {
    background: #dcfce7;
    color: #166534;
}
.status.Overdue {
    background: #fee2e2;
    color: #b91c1c;
}
.status.Unpaid {
    color: #6b7280;
}
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin: 18px 0;
}
.finance-kpi {
    padding: 18px;
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
}
.finance-kpi small {
    color: #6b7280;
    display: block;
    font-size: 12px;
}
.finance-kpi strong {
    display: block;
    font-size: 24px;
    margin-top: 6px;
}
.finance-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    align-items: end;
}
.form-grid label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    color: #6b7280;
    font-size: 12px;
}
.span2 {
    grid-column: span 2;
}
.total {
    background: #fafbfc;
}
.accounting-page td,
.finance-dialog td {
    font-size: 12px;
}
.batch {
    margin: 10px 0;
}
.batch input {
    max-width: 190px;
}
.bar-row {
    display: flex;
    gap: 10px;
    align-items: center;
    margin: 10px 0;
    font-size: 12px;
}
.bar-row > span {
    width: 150px;
}
.bar {
    height: 12px;
    background: #f1f5f9;
    border-radius: 6px;
    flex: 1;
}
.bar i {
    display: block;
    background: #9f1820;
    height: 12px;
    border-radius: 6px;
}
.finance-overlay {
    position: fixed;
    inset: 0;
    background: var(--flow-backdrop);
    z-index: 100;
    display: grid;
    place-items: center;
    padding: 24px;
}
.finance-dialog {
    background: white;
    color: #1f2433;
    border-radius: 14px;
    padding: 24px;
    width: min(900px, 100%);
    max-height: 90vh;
    overflow: auto;
    font:
        14px/1.6 Poppins,
        sans-serif;
}
.invoice-heading {
    display: flex;
    justify-content: space-between;
    margin: 24px 0;
}
.finance-dialog h2 {
    font-size: 20px;
    font-weight: 700;
}
.finance-dialog h3 {
    font-weight: 600;
    margin-top: 18px;
}
@media (max-width: 1100px) {
    .form-grid,
    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .finance-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 600px) {
    .form-grid,
    .kpi-grid {
        grid-template-columns: 1fr;
    }
    .span2 {
        grid-column: auto;
    }
}
</style>
