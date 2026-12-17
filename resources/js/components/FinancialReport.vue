<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FlowDataTable from './FlowDataTable.vue';
import {
    money,
    bookingPaid,
    bookingRemaining,
    bookingPayments,
    day,
    received,
    cost,
    extrasTotal,
    type FinanceTrip,
    type Expense,
    type Booking,
    type Vendor,
    type Transaction,
    type ledger,
} from '@/lib/accounting';
const props = defineProps<{
    trips: FinanceTrip[];
    bookings: Booking[];
    expenses: Expense[];
    allExpenses: Expense[];
    vendors: { v: Vendor; L: ReturnType<typeof ledger> }[];
    transactions: Transaction[];
    period: string;
    today: string;
}>();
const within = (date: string | null | undefined) =>
    !!date && (props.period === 'all' || day(date).startsWith(props.period));
const data = computed(() => {
    const trips = props.trips.filter((t) => within(t.invoice_date));
    const bookings = props.bookings.filter((b) => within(b.approved_at));
    const direct = trips.reduce((n, t) => n + t.price_cents, 0),
        b2b = bookings.reduce((n, b) => n + b.total_cents, 0),
        services = trips.reduce((n, t) => n + cost(t) - extrasTotal(t), 0),
        b2bCost = bookings.reduce((n, b) => n + b.cost_cents, 0),
        expenses = props.expenses.reduce((n, x) => n + x.amount_cents, 0);
    const extra = trips.reduce((n, t) => n + extrasTotal(t), 0);
    const gross = direct + b2b - services - extra - b2bCost,
        net = gross - expenses;
    const collected =
        props.trips.reduce(
            (n, t) =>
                n +
                t.payments
                    .filter(
                        (p) =>
                            p.status === 'confirmed' && within(p.confirmed_at),
                    )
                    .reduce((s, p) => s + p.amount_cents, 0),
            0,
        ) +
        props.bookings
            .flatMap(bookingPayments)
            .filter((p) => within(p.date))
            .reduce((n, p) => n + p.amount_cents, 0);
    const vendorCash =
        props.trips
            .flatMap((t) => t.program || [])
            .flatMap((l) => l.installments || [])
            .filter((i) => i.paid && within(i.paid_at))
            .reduce((n, i) => n + i.amount_cents, 0) +
        props.trips
            .flatMap((t) => t.extras || [])
            .filter((x) => within(x.date))
            .reduce((n, x) => n + x.amount_cents, 0);
    const advances = props.transactions
        .filter((x) => within(x.date))
        .reduce(
            (n, x) =>
                n +
                (x.type === 'Advance paid to vendor'
                    ? -x.amount_cents
                    : x.type === 'Refund received from vendor'
                      ? x.amount_cents
                      : 0),
            0,
        );
    const cats = Array.from(new Set(props.expenses.map((x) => x.category))).map(
        (name) => ({
            name,
            amount: props.expenses
                .filter((x) => x.category === name)
                .reduce((n, x) => n + x.amount_cents, 0),
        }),
    );
    const group = (key: 'owner_name' | 'website') =>
        Array.from(new Set(trips.map((t) => t[key] || '—')))
            .map((name) => {
                const rows = trips.filter((t) => (t[key] || '—') === name);
                return {
                    name,
                    trips: rows.length,
                    revenue: rows.reduce((n, t) => n + t.price_cents, 0),
                    profit: rows.reduce(
                        (n, t) => n + t.price_cents - cost(t),
                        0,
                    ),
                };
            })
            .sort((a, b) => b.profit - a.profit);
    return {
        trips,
        bookings,
        direct,
        b2b,
        services,
        extra,
        b2bCost,
        expenses,
        gross,
        net,
        collected,
        vendorCash,
        advances,
        cats,
        owners: group('owner_name'),
        sites: group('website'),
    };
});
const months = computed(() =>
    Array.from(
        new Set(
            [
                ...props.trips.map((t) => day(t.invoice_date)),
                ...props.bookings.map((b) => day(b.approved_at)),
                ...props.allExpenses.map((x) => x.date),
            ]
                .filter(Boolean)
                .map((d) => d.slice(0, 7)),
        ),
    )
        .sort()
        .filter((m) => props.period === 'all' || m === props.period)
        .map((month) => {
            const trips = props.trips.filter((t) =>
                    day(t.invoice_date).startsWith(month),
                ),
                bookings = props.bookings.filter((b) =>
                    day(b.approved_at).startsWith(month),
                );
            const revenue =
                    trips.reduce((n, t) => n + t.price_cents, 0) +
                    bookings.reduce((n, b) => n + b.total_cents, 0),
                costs =
                    trips.reduce((n, t) => n + cost(t), 0) +
                    bookings.reduce((n, b) => n + b.cost_cents, 0),
                expenses = props.allExpenses
                    .filter((x) => x.date.startsWith(month))
                    .reduce((n, x) => n + x.amount_cents, 0);
            return {
                month,
                revenue,
                costs,
                expenses,
                net: revenue - costs - expenses,
            };
        }),
);
const maxMonth = computed(() =>
    Math.max(
        1,
        ...months.value.map((m) => Math.max(m.revenue, m.costs + m.expenses)),
    ),
);
const percent = (a: number, b: number) =>
    b ? ((a / b) * 100).toFixed(1) + '%' : '—';
const profitRows = computed(
    () =>
        [
            ['Revenue', data.value.direct + data.value.b2b],
            ['Direct trips (invoiced)', data.value.direct],
            ['B2B packages (approved)', data.value.b2b],
            ['Hotels & services (vendor costs)', -data.value.services],
            ['Extra trip expenses', -data.value.extra],
            ['B2B package costs', -data.value.b2bCost],
            ['Gross profit', data.value.gross],
            ...data.value.cats.map((x) => [x.name, -x.amount]),
            ['Total company expenses', -data.value.expenses],
            ['Net profit', data.value.net],
        ] as [string, number][],
);
const cashRows = computed(
    () =>
        [
            ['Collected from customers', data.value.collected],
            ['Paid to vendors (bills & extras)', -data.value.vendorCash],
            ['Vendor advances (−) / refunds received (+)', data.value.advances],
            ['Company expenses paid', -data.value.expenses],
            [
                'Net cash flow',
                data.value.collected -
                    data.value.vendorCash +
                    data.value.advances -
                    data.value.expenses,
            ],
        ] as [string, number][],
);
const page = usePage();
const canExportReport = computed(() =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        'accounting.report.export',
    ),
);
const report = ref<HTMLElement | null>(null);
function download() {
    if (!report.value) return;
    const url = URL.createObjectURL(
        new Blob(
            [
                '<!doctype html><meta charset="utf-8"><title>FLOW Financial Report</title><style>body{font:13px Arial;margin:30px;color:#1f2433}table{width:100%;border-collapse:collapse;margin:15px 0}td,th{border:1px solid #ddd;padding:8px}.n{text-align:right}small{display:block;color:#666}.kpi-grid{display:flex;gap:30px}strong{font-size:24px}h2{font-size:18px}h3{font-size:16px}</style><h1>FLOW Financial Report</h1>' +
                    report.value.innerHTML,
            ],
            { type: 'text/html' },
        ),
    );
    const a = document.createElement('a');
    a.href = url;
    a.download = `FLOW-Financial-Report-${props.period}.html`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>
<template>
    <div>
        <div class="sales-heading">
            <span></span
            ><button
                v-if="canExportReport"
                class="flow-button primary"
                @click="download"
            >
                Export report
            </button>
        </div>
        <div ref="report">
            <p class="flow-muted">
                Period: <b>{{ period === 'all' ? 'All periods' : period }}</b> ·
                revenue counted on the invoice date (when the Sales Order is
                created) · balances as of {{ today }}
            </p>
            <div class="kpi-grid">
                <article
                    v-for="(s, i) in [
                        ['Revenue', data.direct + data.b2b],
                        ['Gross profit', data.gross],
                        ['Company expenses', data.expenses],
                        ['Net profit', data.net],
                    ]"
                    :key="i"
                    class="finance-kpi"
                >
                    <small>{{ s[0] }}</small
                    ><strong :class="{ late: Number(s[1]) < 0 }">{{
                        money(Number(s[1]))
                    }}</strong
                    ><small v-if="i === 0"
                        >{{ data.trips.length }} direct trips ·
                        {{ data.bookings.length }} B2B</small
                    ><small v-if="i === 1 || i === 3"
                        >margin
                        {{
                            percent(Number(s[1]), data.direct + data.b2b)
                        }}</small
                    >
                </article>
            </div>
            <div class="finance-grid">
                <section class="flow-card">
                    <h2>Profit &amp; loss</h2>
                    <FlowDataTable :headers="['', 'Amount']"
                        ><tr
                            v-for="[label, value] in profitRows"
                            :key="label"
                            :class="{
                                total: [
                                    'Revenue',
                                    'Gross profit',
                                    'Net profit',
                                ].includes(label),
                            }"
                        >
                            <td>{{ label }}</td>
                            <td class="n" :class="{ late: value < 0 }">
                                {{
                                    value < 0
                                        ? '(' + money(-value) + ')'
                                        : money(value)
                                }}
                            </td>
                        </tr></FlowDataTable
                    >
                </section>
                <section class="flow-card">
                    <h2>
                        Cash in &amp; out<span class="hint"
                            >Money that actually moved in the period</span
                        >
                    </h2>
                    <FlowDataTable :headers="['', 'Amount']"
                        ><tr v-for="[label, value] in cashRows" :key="label">
                            <td>{{ label }}</td>
                            <td class="n">
                                {{
                                    value < 0
                                        ? '(' + money(-value) + ')'
                                        : money(value)
                                }}
                            </td>
                        </tr></FlowDataTable
                    >
                    <h2>Balances today</h2>
                    <FlowDataTable :headers="['', 'Amount']"
                        ><tr>
                            <td>Receivables — customers owe us</td>
                            <td class="n">
                                {{
                                    money(
                                        trips.reduce(
                                            (n, t) =>
                                                n +
                                                Math.max(
                                                    0,
                                                    t.price_cents - received(t),
                                                ),
                                            0,
                                        ) +
                                            bookings
                                                .filter((b) => !b.paid_at)
                                                .reduce(
                                                    (n, b) =>
                                                        n + bookingRemaining(b),
                                                    0,
                                                ),
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <td>Payables — we owe vendors</td>
                            <td class="n">
                                {{
                                    money(
                                        vendors.reduce(
                                            (n, x) =>
                                                n + Math.max(0, x.L.balance),
                                            0,
                                        ),
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <td>Vendors owe us (advances / refunds)</td>
                            <td class="n">
                                {{
                                    money(
                                        vendors.reduce(
                                            (n, x) =>
                                                n + Math.max(0, -x.L.balance),
                                            0,
                                        ),
                                    )
                                }}
                            </td>
                        </tr></FlowDataTable
                    >
                </section>
            </div>
            <section class="flow-card">
                <h2>
                    By month<span class="hint"
                        >Revenue vs. trip costs + company expenses</span
                    >
                </h2>
                <div class="flow-body">
                    <div v-for="m in months" :key="m.month" class="month-row">
                        <b>{{
                            new Date(m.month + '-01').toLocaleDateString(
                                'en-GB',
                                { month: 'short', year: 'numeric' },
                            )
                        }}</b>
                        <div>
                            <div
                                class="revenue-bar"
                                :style="{
                                    width: (m.revenue / maxMonth) * 100 + '%',
                                }"
                            ></div>
                            <div
                                class="cost-bar"
                                :style="{
                                    width:
                                        ((m.costs + m.expenses) / maxMonth) *
                                            100 +
                                        '%',
                                }"
                            >
                                <i :style="{ flex: m.costs || 0.0001 }"></i
                                ><i
                                    :style="{
                                        flex: m.expenses || 0.0001,
                                        background: '#f59e0b',
                                    }"
                                ></i>
                            </div>
                        </div>
                        <span class="n" :class="m.net < 0 ? 'late' : 'good'"
                            >net {{ money(m.net) }}</span
                        >
                    </div>
                    <p v-if="!months.length" class="flow-muted">
                        No activity in this period.
                    </p>
                    <small
                        >■ revenue &nbsp;
                        <span class="red">■ trip costs</span> &nbsp;
                        <span style="color: #d97706"
                            >■ company expenses</span
                        ></small
                    >
                </div>
            </section>
            <section class="flow-card">
                <h2>Profit by trip</h2>
                <FlowDataTable
                    :headers="[
                        'Invoice',
                        'Customer',
                        'Sales owner',
                        'Trip price',
                        'Vendor costs',
                        'Extras',
                        'Profit',
                        'Margin',
                        'Collected',
                    ]"
                    :empty="!data.trips.length && !data.bookings.length"
                    message="No trips invoiced in this period."
                    ><tr v-for="t in data.trips" :key="t.id">
                        <td>{{ t.invoice_code }}</td>
                        <td>{{ t.name }}</td>
                        <td>{{ t.owner_name }}</td>
                        <td class="n">{{ money(t.price_cents) }}</td>
                        <td class="n">{{ money(cost(t) - extrasTotal(t)) }}</td>
                        <td>
                            {{ extrasTotal(t) ? money(extrasTotal(t)) : '—' }}
                        </td>
                        <td
                            class="n"
                            :class="
                                t.price_cents - cost(t) < 0 ? 'late' : 'good'
                            "
                        >
                            {{ money(t.price_cents - cost(t)) }}
                        </td>
                        <td class="n">
                            {{
                                percent(t.price_cents - cost(t), t.price_cents)
                            }}
                        </td>
                        <td class="n">{{ money(received(t)) }}</td>
                    </tr>
                    <tr v-for="b in data.bookings" :key="'b' + b.id">
                        <td>{{ b.invoice_code }}</td>
                        <td>
                            {{ b.user.name }} <span class="status">B2B</span>
                        </td>
                        <td>—</td>
                        <td class="n">{{ money(b.total_cents) }}</td>
                        <td class="n">{{ money(b.cost_cents) }}</td>
                        <td>—</td>
                        <td class="n">
                            {{ money(b.total_cents - b.cost_cents) }}
                        </td>
                        <td class="n">
                            {{
                                percent(
                                    b.total_cents - b.cost_cents,
                                    b.total_cents,
                                )
                            }}
                        </td>
                        <td class="n">
                            {{ money(bookingPaid(b)) }}
                        </td>
                    </tr></FlowDataTable
                >
                <p class="flow-body flow-muted">
                    Services not booked yet have no cost, so the profit of a
                    trip still in reservation looks higher than it will be.
                </p>
            </section>
            <div class="report-groups">
                <section
                    v-for="(g, i) in [data.owners, data.sites]"
                    :key="i"
                    class="flow-card"
                >
                    <h2>{{ i === 0 ? 'By sales owner' : 'By website' }}</h2>
                    <FlowDataTable
                        :headers="['', 'Trips', 'Revenue', 'Profit']"
                        :empty="!g.length"
                        ><tr v-for="r in g" :key="r.name">
                            <td>{{ r.name }}</td>
                            <td class="n">{{ r.trips }}</td>
                            <td class="n">{{ money(r.revenue) }}</td>
                            <td class="n"><b>{{ money(r.profit) }}</b></td>
                        </tr></FlowDataTable
                    >
                </section>
                <section class="flow-card">
                    <h2>Top vendors (all time)</h2>
                    <FlowDataTable
                        :headers="['', 'Billed', 'Balance']"
                        :empty="!vendors.some((v) => v.L.billed)"
                        ><tr
                            v-for="{ v, L } in vendors
                                .filter((v) => v.L.billed)
                                .slice(0, 6)"
                            :key="v.id"
                        >
                            <td>{{ v.name }}</td>
                            <td class="n">{{ money(L.billed) }}</td>
                            <td class="n">{{ money(L.balance) }}</td>
                        </tr></FlowDataTable
                    >
                </section>
            </div>
        </div>
    </div>
</template>
<style scoped>
.month-row {
    display: grid;
    grid-template-columns: 110px 1fr 140px;
    gap: 10px;
    align-items: center;
    margin: 12px 0;
    font-size: 12px;
}
.revenue-bar {
    height: 10px;
    background: #1f2433;
    border-radius: 5px;
}
.cost-bar {
    height: 10px;
    display: flex;
    margin-top: 3px;
    border-radius: 5px;
    overflow: hidden;
}
.cost-bar i {
    background: #9f1820;
}
.report-groups {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}
@media (max-width: 1100px) {
    .report-groups {
        grid-template-columns: 1fr;
    }
}
</style>
