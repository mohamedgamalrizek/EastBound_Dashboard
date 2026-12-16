<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage, useForm } from '@inertiajs/vue3';
import FlowGuide from '@/components/FlowGuide.vue';
import FlowDataTable from '@/components/FlowDataTable.vue';
import FlowStage from '@/components/FlowStage.vue';
import { show } from '@/routes/trips';
import { index as b2bIndex } from '@/routes/b2b';
import { website as saveWebsite } from '@/routes/insights';
import { index as accountingIndex } from '@/routes/accounting';
import { money } from '@/lib/accounting';
type Trip = {
    program?: {
        status: string;
        cost_cents: number;
        installments: { paid: boolean; due: string; amount_cents: number }[];
    }[];
    payments: { amount_cents: number; confirmed_at: string }[];
    id: number;
    name: string;
    owner_id: number | null;
    owner: { name: string; team: string } | null;
    stage: string;
    source: string;
    website: string;
    price_cents: number;
    cost_cents?: number;
    received_cents: number;
    created_at: string;
    assigned_at: string | null;
    contact_at: string | null;
    quote_at: string | null;
    won_at: string | null;
    approved_by: string | null;
    arrival: string;
    departure: string;
    order_code: string | null;
    services: number;
    booked: number;
};
type Booking = {
    check_in: string;
    payment_terms: string;
    sales_approved_at: string | null;
    sales_approved_by: string | null;
    tailor_made: boolean;
    received_cents: number;
    remaining_cents: number;
    payments: { date: string; amount_cents: number }[];
    id: number;
    agency: string;
    title: string;
    status: string;
    total_cents: number;
    cost_cents?: number;
    created_at: string;
    approved_at: string | null;
    paid_at: string | null;
    owner_id: number | null;
    history: { action: string; by: string; at: string }[];
};
const props = defineProps<{
    websites: string[];
    expenses: { date: string; amount_cents: number }[];
    vendorTransactions: { type: string; amount_cents: number }[];
    benchmarks: Record<
        string,
        {
            rank: number;
            size: number;
            reply: number | null;
            slow: number;
            approval: number | null;
        }
    >;
    view: string;
    trips: Trip[];
    bookings: Booking[];
    people: { id: number; name: string; team: string; role: string }[];
    today: string;
}>();
const page = usePage();
const website = useForm({ name: '' });
const can = (ability: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        ability,
    );
const isB2bProfile = computed(
    () => props.view === 'profile' && page.props.auth.user.role === 'b2bsales',
);
const tab = ref('Overview'),
    period = ref('90'),
    query = ref(''),
    type = ref('All');
const titles: Record<string, string> = {
    company: 'Company Analytics',
    sales: 'Sales Team Analytics',
    profile: 'My Profile',
    requests: 'All Requests',
};
const tabs = computed(() =>
    props.view === 'company'
        ? [
              'Overview',
              'Marketing',
              'Sales funnel',
              'B2B',
              'Operations',
              'Finance',
          ]
        : props.view === 'sales'
          ? ['Direct sales team', 'B2B sales team']
          : [],
);
watch(
    () => props.view,
    () => {
        tab.value = props.view === 'sales' ? 'Direct sales team' : 'Overview';
    },
    { immediate: true },
);
const since = computed(() =>
    period.value === 'all'
        ? ''
        : new Date(Date.parse(props.today) - Number(period.value) * 86400000)
              .toISOString()
              .slice(0, 10),
);
const trips = computed(() =>
    props.trips.filter((t) => t.created_at >= since.value),
);
const bookings = computed(() =>
    props.bookings.filter((b) => b.created_at >= since.value),
);
const won = (t: Trip) => !!t.order_code;
const channel = (t: Trip) =>
    t.website === 'Manual' || t.source?.startsWith('Manual')
        ? 'Manual'
        : /ads|campaign/i.test(t.source || '')
          ? 'Campaign'
          : 'Website';
const average = (values: (number | null)[]) => {
    const rows = values.filter(
        (v): v is number => v !== null && Number.isFinite(v),
    );
    return rows.length ? rows.reduce((a, b) => a + b, 0) / rows.length : null;
};
const minutes = (a: string | null, b: string | null) =>
    a && b ? Math.max(0, (Date.parse(b) - Date.parse(a)) / 60000) : null;
const time = (n: number | null) =>
    n === null
        ? '—'
        : n < 60
          ? Math.round(n) + ' min'
          : (n / 60).toFixed(1) + ' h';
const stats = (rows: Trip[]) => {
    const winners = rows.filter(won);
    return {
        n: rows.length,
        won: winners.length,
        open: rows.filter((t) => !won(t) && t.stage !== 'lost').length,
        lost: rows.filter((t) => t.stage === 'lost').length,
        value: winners.reduce((n, t) => n + t.price_cents, 0),
        pipeline: rows
            .filter((t) => !won(t) && t.stage !== 'lost')
            .reduce((n, t) => n + t.price_cents, 0),
        reply: average(rows.map((t) => minutes(t.assigned_at, t.contact_at))),
        quote: average(rows.map((t) => minutes(t.created_at, t.quote_at))),
        close: average(winners.map((t) => minutes(t.created_at, t.won_at))),
    };
};
const total = computed(() => stats(trips.value));
const winRate = (s: ReturnType<typeof stats>) =>
    s.won + s.lost ? Math.round((s.won / (s.won + s.lost)) * 100) : 0;
const team = computed(() =>
    props.people
        .filter((p) => p.role === 'rep')
        .map((p) => ({
            p,
            s: stats(trips.value.filter((t) => t.owner_id === p.id)),
        }))
        .sort((a, b) => b.s.value - a.s.value),
);
const by = (key: (t: Trip) => string) =>
    Array.from(new Set(trips.value.map(key)))
        .map((name) => ({
            name,
            value: trips.value.filter((t) => key(t) === name).length,
        }))
        .sort((a, b) => b.value - a.value);
const months = computed(() =>
    Array.from(new Set(trips.value.map((t) => t.created_at.slice(0, 7))))
        .sort()
        .slice(-6),
);
const requestRows = computed(() =>
    [
        ...props.trips.map((t) => ({
            ref: 'L-' + t.id,
            type:
                'Direct — ' +
                (channel(t) === 'Manual'
                    ? 'manual lead'
                    : channel(t) === 'Campaign'
                      ? 'campaign'
                      : 'website'),
            name: t.name,
            sub: [t.website, t.source].filter(Boolean).join(' · '),
            stage: t.stage,
            now: !t.owner_id
                ? 'Sales Manager'
                : ['new', 'quotation', 'changes', 'approved'].includes(t.stage)
                  ? 'Sales Rep'
                  : t.stage === 'pending_approval'
                    ? 'Sales Manager'
                    : t.stage === 'sales_order'
                      ? 'Reservation'
                      : ['completed', 'lost'].includes(t.stage)
                        ? 'Completed'
                        : 'Accounting',
            owner: t.owner?.name || 'Unassigned',
            approved: t.approved_by || '—',
            value: t.price_cents,
            url: show.url(t.id),
            date: t.created_at,
        })),
        ...props.bookings.map((b) => ({
            ref: 'B2B-' + b.id,
            type: b.tailor_made ? 'B2B — tailor-made' : 'B2B — package',
            name: b.agency,
            sub: b.title,
            stage: b.status,
            now:
                b.status === 'Pending'
                    ? 'Sales B2B'
                    : b.status === 'Reservation'
                      ? 'Reservation'
                      : b.status === 'Approved' && !b.paid_at
                        ? 'Accounting'
                        : b.status === 'Rejected'
                          ? 'Closed'
                          : 'Completed',
            owner:
                props.people.find((p) => p.id === b.owner_id)?.name ||
                'Unassigned',
            approved:
                b.history
                    .filter((h) => ['approve', 'confirm'].includes(h.action))
                    .map((h) => h.by)
                    .join(' · ') || '—',
            value: b.total_cents,
            url: b2bIndex.url({ query: { view: 'bookings', booking: b.id } }),
            date: b.created_at,
        })),
    ].sort((a, b) => b.date.localeCompare(a.date)),
);
const filtered = computed(() =>
    requestRows.value.filter(
        (r) =>
            (type.value === 'All' || r.type === type.value) &&
            [r.ref, r.name, r.sub, r.owner, r.now]
                .join(' ')
                .toLowerCase()
                .includes(query.value.toLowerCase()),
    ),
);
const approved = computed(() =>
    bookings.value.filter((b) => b.status === 'Approved'),
);
const b2bValue = computed(() =>
    approved.value.reduce((n, b) => n + b.total_cents, 0),
);
const replySlow = (rows: Trip[]) => {
    const v = rows
        .map((t) => minutes(t.assigned_at, t.contact_at))
        .filter((x): x is number => x !== null);
    return v.length
        ? Math.round((v.filter((x) => x > 60).length / v.length) * 100)
        : 0;
};
const approvalTime = (rows: Booking[]) =>
    average(
        rows
            .filter((b) => b.sales_approved_at)
            .map((b) => minutes(b.created_at, b.sales_approved_at)),
    );
const dayTime = (minutes: number | null) =>
    minutes === null
        ? '—'
        : minutes < 1440
          ? 'same day'
          : (minutes / 1440).toFixed(1) + ' days';
const finance = computed(() => {
    const direct = props.trips.filter(won),
        confirmed = props.bookings.filter((b) => b.status === 'Approved');
    const revenue =
        direct.reduce((n, t) => n + t.price_cents, 0) +
        confirmed.reduce((n, b) => n + b.total_cents, 0);
    const gross =
        revenue -
        direct.reduce((n, t) => n + (t.cost_cents || 0), 0) -
        confirmed.reduce((n, b) => n + (b.cost_cents || 0), 0);
    const expenses = props.expenses.reduce((n, e) => n + e.amount_cents, 0);
    const collected =
        props.trips.reduce((n, t) => n + t.received_cents, 0) +
        confirmed.reduce((n, b) => n + b.received_cents, 0);
    const receivable =
        direct.reduce(
            (n, t) => n + Math.max(0, t.price_cents - t.received_cents),
            0,
        ) + confirmed.reduce((n, b) => n + b.remaining_cents, 0);
    const installments = props.trips.flatMap((t) =>
        (t.program || [])
            .filter((l) => l.status === 'booked')
            .flatMap((l) => l.installments || []),
    );
    const payables = installments
        .filter((i) => !i.paid)
        .reduce((n, i) => n + i.amount_cents, 0);
    const overdue = installments.filter((i) => !i.paid && i.due < props.today);
    return {
        revenue,
        gross,
        expenses,
        net: gross - expenses,
        collected,
        receivable,
        payables,
        overdue,
    };
});
const upcoming = computed(() => {
    const end = new Date(Date.parse(props.today) + 30 * 86400000)
        .toISOString()
        .slice(0, 10);
    return [
        ...props.trips
            .filter(
                (t) => won(t) && t.arrival >= props.today && t.arrival <= end,
            )
            .map((t) => ({
                id: 't' + t.id,
                date: t.arrival,
                name: t.name,
                type: 'Direct · ' + t.order_code,
                booked: t.booked + ' / ' + t.services + ' services',
                url: show.url(t.id),
            })),
        ...props.bookings
            .filter(
                (b) =>
                    b.status === 'Approved' &&
                    b.check_in >= props.today &&
                    b.check_in <= end,
            )
            .map((b) => ({
                id: 'b' + b.id,
                date: b.check_in,
                name: b.agency,
                type: 'B2B · B2B-' + b.id,
                booked: 'confirmed by Reservation',
                url: b2bIndex.url({
                    query: { view: 'bookings', booking: b.id },
                }),
            })),
    ].sort((a, b) => a.date.localeCompare(b.date));
});
const cards = computed(() => {
    if (isB2bProfile.value)
        return [
            ['Requests handled', bookings.value.length],
            [
                'Approved',
                bookings.value.filter((b) => b.sales_approved_at).length,
            ],
            ['Confirmed value', money(b2bValue.value)],
            ['Time to approve', dayTime(approvalTime(bookings.value))],
        ];
    if (props.view === 'sales')
        return tab.value === 'B2B sales team'
            ? []
            : [
                  ['Team win rate', winRate(total.value) + '%'],
                  ['Sales value', money(total.value.value)],
                  ['Avg first reply', time(total.value.reply)],
                  ['Open pipeline', money(total.value.pipeline)],
              ];
    if (props.view === 'profile')
        return [
            ['Sales value', money(total.value.value)],
            ['Win rate', winRate(total.value) + '%'],
            ['Won deals', total.value.won],
            ['Open pipeline', money(total.value.pipeline)],
            ['Leads received', total.value.n],
            ['First reply', time(total.value.reply)],
            ['Time to send quotation', time(total.value.quote)],
            ['Days to close', dayTime(total.value.close)],
        ];
    if (tab.value === 'Marketing')
        return [
            ['All leads', trips.value.length],
            ...['Website', 'Campaign', 'Manual'].map((ch, i) => [
                ['From website forms', 'From campaigns', 'Added manually'][i],
                trips.value.filter((t) => channel(t) === ch).length,
            ]),
        ];
    if (tab.value === 'Sales funnel') return [];
    if (tab.value === 'B2B')
        return [
            ['B2B requests', bookings.value.length],
            ['Confirmed', approved.value.length],
            ['Confirmed value', money(b2bValue.value)],
            [
                'Still to collect',
                money(
                    approved.value.reduce((n, b) => n + b.remaining_cents, 0),
                ),
            ],
        ];
    if (tab.value === 'Operations')
        return [
            ['Arrivals in 30 days', upcoming.value.length],
            [
                'Waiting for booking',
                props.trips.filter((t) => t.stage === 'sales_order').length,
            ],
            [
                'B2B availability checks',
                props.bookings.filter((b) => b.status === 'Reservation').length,
            ],
            ['Vendor bills overdue', finance.value.overdue.length],
        ];
    if (tab.value === 'Finance')
        return [
            ['Revenue', money(finance.value.revenue)],
            ['Gross profit', money(finance.value.gross)],
            ['Company expenses', money(finance.value.expenses)],
            ['Net profit', money(finance.value.net)],
        ];
    return [
        ['Leads', total.value.n],
        ['Win rate', winRate(total.value) + '%'],
        ['Sales value', money(total.value.value + b2bValue.value)],
        ['Gross profit', money(finance.value.gross)],
        ['Cash collected', money(finance.value.collected)],
        ['Receivables', money(finance.value.receivable)],
        ['Payables', money(finance.value.payables)],
        ['B2B requests', bookings.value.length],
    ];
});
const agencyRows = computed(() =>
    [...new Set(bookings.value.map((b) => b.agency))].map((name) => {
        const rows = bookings.value.filter((b) => b.agency === name),
            a = rows.filter((b) => b.status === 'Approved');
        return {
            name,
            terms: rows[0]?.payment_terms || 'Cash',
            requests: rows.length,
            confirmed: a.length,
            value: a.reduce((n, b) => n + b.total_cents, 0),
            profit: a.reduce(
                (n, b) => n + b.total_cents - (b.cost_cents || 0),
                0,
            ),
            paid: a.reduce((n, b) => n + b.received_cents, 0),
            remaining: a.reduce((n, b) => n + b.remaining_cents, 0),
        };
    }),
);
const charts = computed(() => {
    if (isB2bProfile.value || ['Operations', 'Finance'].includes(tab.value))
        return [];
    if (props.view === 'sales' && tab.value === 'B2B sales team')
        return [
            {
                title: 'Who approved B2B requests',
                rows: [
                    ...new Set(
                        bookings.value
                            .map((b) => b.sales_approved_by)
                            .filter((n): n is string => !!n),
                    ),
                ].map((name) => ({
                    name,
                    value: bookings.value.filter(
                        (b) => b.sales_approved_by === name,
                    ).length,
                })),
            },
        ];
    if (props.view === 'requests')
        return [
            {
                title: 'By type',
                rows: Array.from(
                    new Set(requestRows.value.map((r) => r.type)),
                ).map((name) => ({
                    name,
                    value: requestRows.value.filter((r) => r.type === name)
                        .length,
                })),
            },
            {
                title: 'Waiting on',
                rows: [
                    'Sales Manager',
                    'Sales Rep',
                    'Accounting',
                    'Reservation',
                    'Sales B2B',
                ].map((name) => ({
                    name,
                    value: requestRows.value.filter((r) => r.now === name)
                        .length,
                })),
            },
        ];
    if (props.view === 'sales')
        return [
            {
                title: 'Sales value by rep',
                rows: team.value.map((x) => ({
                    name: x.p.name,
                    value: x.s.value / 100,
                })),
            },
            {
                title: 'Win rate by rep',
                rows: team.value.map((x) => ({
                    name: x.p.name,
                    value: winRate(x.s),
                })),
            },
            {
                title: 'Average first reply',
                rows: team.value
                    .filter((x) => x.s.reply !== null)
                    .map((x) => ({
                        name: x.p.name,
                        value: Math.round(x.s.reply!),
                    })),
            },
        ];
    if (tab.value === 'Marketing')
        return [
            { title: 'Leads by source', rows: by(channel) },
            {
                title: 'Leads by website',
                rows: props.websites.map((name) => ({
                    name,
                    value: trips.value.filter((t) => t.website === name).length,
                })),
            },
            {
                title: 'Campaign leads per month',
                rows: months.value.map((name) => ({
                    name,
                    value: trips.value.filter(
                        (t) =>
                            channel(t) === 'Campaign' &&
                            t.created_at.startsWith(name),
                    ).length,
                })),
            },
            {
                title: 'Manual leads by how they came',
                rows: by((t) =>
                    channel(t) === 'Manual' ? t.source : '',
                ).filter((r) => r.name),
            },
        ];
    if (tab.value === 'Sales funnel')
        return [
            {
                title: 'Sales funnel — direct clients',
                rows: [
                    { name: 'Leads received', value: trips.value.length },
                    {
                        name: 'Contacted',
                        value: trips.value.filter((t) => t.contact_at).length,
                    },
                    {
                        name: 'Quotation sent',
                        value: trips.value.filter((t) => t.quote_at).length,
                    },
                    {
                        name: 'Won (Sales Order)',
                        value: trips.value.filter(won).length,
                    },
                ],
            },
            {
                title: 'Win rate by team',
                rows: Array.from(
                    new Set(
                        trips.value.map((t) => t.owner?.team || 'Unassigned'),
                    ),
                ).map((name) => ({
                    name,
                    value: winRate(
                        stats(
                            trips.value.filter(
                                (t) => (t.owner?.team || 'Unassigned') === name,
                            ),
                        ),
                    ),
                })),
            },
        ];
    if (tab.value === 'B2B')
        return [
            {
                title: 'Where B2B requests are now',
                rows: ['Pending', 'Reservation', 'Approved', 'Rejected'].map(
                    (name) => ({
                        name,
                        value: bookings.value.filter((b) => b.status === name)
                            .length,
                    }),
                ),
            },
            {
                title: 'Confirmed value by partner',
                rows: Array.from(
                    new Set(bookings.value.map((b) => b.agency)),
                ).map((name) => ({
                    name,
                    value: approved.value
                        .filter((b) => b.agency === name)
                        .reduce((n, b) => n + b.total_cents / 100, 0),
                })),
            },
        ];
    return [
        {
            title:
                props.view === 'profile'
                    ? 'Your sales per month'
                    : 'Leads per month',
            rows: months.value.map((name) => ({
                name,
                value:
                    props.view === 'profile'
                        ? trips.value
                              .filter(
                                  (t) =>
                                      won(t) && t.created_at.startsWith(name),
                              )
                              .reduce((n, t) => n + t.price_cents / 100, 0)
                        : trips.value.filter((t) =>
                              t.created_at.startsWith(name),
                          ).length,
            })),
        },
        {
            title:
                props.view === 'profile'
                    ? 'Your leads by source'
                    : 'Won sales value per month',
            rows:
                props.view === 'profile'
                    ? by(channel)
                    : months.value.map((name) => ({
                          name,
                          value: trips.value
                              .filter(
                                  (t) =>
                                      won(t) && t.created_at.startsWith(name),
                              )
                              .reduce((n, t) => n + t.price_cents / 100, 0),
                      })),
        },
    ];
});
</script>
<template>
    <div class="insights">
        <Head :title="titles[view]" />
        <p class="flow-muted">Dashboard / {{ titles[view] }}</p>
        <div class="sales-heading">
            <div>
                <h1>
                    {{
                        view === 'profile'
                            ? page.props.auth.user.name
                            : titles[view]
                    }}
                </h1>
                <small v-if="view === 'requests'"
                    >Every request in the company — direct clients and B2B —
                    with its stage, who is holding it now and who approved
                    it.</small
                >
            </div>
            <select
                v-if="view !== 'requests'"
                v-model="period"
                aria-label="Period"
            >
                <option value="30">Last 30 days</option>
                <option value="90">Last 90 days</option>
                <option value="365">Last year</option>
                <option value="all">All time</option></select
            ><FlowGuide v-else />
        </div>
        <div v-if="view === 'profile'" class="flow-info">
            Your own results and speed. Only you, your manager, the GM and the
            CEO can see these numbers.
        </div>
        <div v-if="tabs.length" class="tabs">
            <button
                v-for="t in tabs"
                :key="t"
                class="flow-button"
                :class="{ primary: tab === t }"
                @click="tab = t"
            >
                {{ t }}
            </button>
        </div>
        <div v-if="view !== 'requests'" class="metrics">
            <article v-for="(c, i) in cards" :key="i">
                <small>{{ c[0] }}</small><strong>{{ c[1] }}</strong>
            </article>
        </div>
        <section
            v-if="view === 'sales' && tab === 'Direct sales team'"
            class="flow-card"
        >
            <h2>
                Each sales rep<span class="hint">sorted by sales value</span>
            </h2>
            <FlowDataTable
                :headers="[
                    'Sales rep',
                    'Leads',
                    'Open',
                    'Won',
                    'Lost',
                    'Win rate',
                    'Sales value',
                    'Avg deal',
                    'First reply',
                    'Replies over 1 h',
                    'Time to quote',
                    'Days to close',
                ]"
                ><tr v-for="{ p, s } in team" :key="p.id">
                    <td><b>{{ p.name }}</b><small>{{ p.team }}</small></td>
                    <td>{{ s.n }}</td>
                    <td>{{ s.open }}</td>
                    <td>{{ s.won }}</td>
                    <td>{{ s.lost }}</td>
                    <td>{{ winRate(s) }}%</td>
                    <td>{{ money(s.value) }}</td>
                    <td>{{ s.won ? money(s.value / s.won) : '—' }}</td>
                    <td>{{ time(s.reply) }}</td>
                    <td>
                        {{
                            replySlow(trips.filter((t) => t.owner_id === p.id))
                        }}%
                    </td>
                    <td>{{ time(s.quote) }}</td>
                    <td>
                        {{
                            s.close === null
                                ? '—'
                                : Math.round(s.close / 1440) + ' days'
                        }}
                    </td>
                </tr></FlowDataTable
            >
        </section>
        <section
            v-if="view === 'sales' && tab === 'B2B sales team'"
            class="flow-card"
        >
            <h2>B2B sales team</h2>
            <FlowDataTable
                :headers="[
                    'Sales B2B',
                    'Requests',
                    'Waiting',
                    'Approved',
                    'Rejected',
                    'Confirmed',
                    'Confirmed value',
                    'Avg time to approve',
                ]"
                ><tr
                    v-for="p in people.filter((p) =>
                        ['b2bsales', 'b2bmanager'].includes(p.role),
                    )"
                    :key="p.id"
                >
                    <td>{{ p.name }}</td>
                    <td>
                        {{ bookings.filter((b) => b.owner_id === p.id).length }}
                    </td>
                    <td>
                        {{
                            bookings.filter(
                                (b) =>
                                    b.owner_id === p.id &&
                                    b.status === 'Pending',
                            ).length
                        }}
                    </td>
                    <td>
                        {{
                            bookings.filter(
                                (b) =>
                                    b.owner_id === p.id &&
                                    ['Reservation', 'Approved'].includes(
                                        b.status,
                                    ),
                            ).length
                        }}
                    </td>
                    <td>
                        {{
                            bookings.filter(
                                (b) =>
                                    b.owner_id === p.id &&
                                    b.status === 'Rejected',
                            ).length
                        }}
                    </td>
                    <td>
                        {{
                            bookings.filter(
                                (b) =>
                                    b.owner_id === p.id &&
                                    b.status === 'Approved',
                            ).length
                        }}
                    </td>
                    <td>
                        {{
                            money(
                                bookings
                                    .filter(
                                        (b) =>
                                            b.owner_id === p.id &&
                                            b.status === 'Approved',
                                    )
                                    .reduce((n, b) => n + b.total_cents, 0),
                            )
                        }}
                    </td>
                    <td>
                        {{
                            dayTime(
                                approvalTime(
                                    bookings.filter((b) => b.owner_id === p.id),
                                ),
                            )
                        }}
                    </td>
                </tr></FlowDataTable
            >
        </section>
        <div class="chart-grid">
            <section
                v-for="chart in charts"
                :key="chart.title"
                class="flow-card"
            >
                <h2>{{ chart.title }}</h2>
                <div class="flow-body">
                    <div
                        v-for="r in chart.rows"
                        :key="r.name"
                        class="chart-row"
                    >
                        <span>{{ r.name }}</span>
                        <div>
                            <i
                                :style="{
                                    width:
                                        (Math.max(0, r.value) /
                                            Math.max(
                                                1,
                                                ...chart.rows.map(
                                                    (r) => r.value,
                                                ),
                                            )) *
                                            100 +
                                        '%',
                                }"
                            />
                        </div>
                        <b>{{ r.value.toLocaleString() }}</b>
                    </div>
                    <p v-if="!chart.rows.length" class="flow-muted">
                        No data in this period.
                    </p>
                </div>
            </section>
        </div>
        <template v-if="view === 'requests'"
            ><div class="flow-card flow-body filters">
                <select v-model="type">
                    <option>All</option>
                    <option
                        v-for="t in [
                            'Direct — website',
                            'Direct — campaign',
                            'Direct — manual lead',
                            'B2B — package',
                            'B2B — tailor-made',
                        ]"
                        :key="t"
                    >
                        {{ t }}
                    </option></select
                ><input
                    v-model="query"
                    placeholder="Search name, ref, person…"
                /><span>{{ filtered.length }} requests</span>
            </div>
            <section class="flow-card">
                <FlowDataTable
                    :headers="[
                        'Ref',
                        'Type',
                        'Client / agency',
                        'Stage',
                        'Now with',
                        'Owner',
                        'Approved by',
                        'Value',
                        '',
                    ]"
                    :empty="!filtered.length"
                    ><tr v-for="r in filtered" :key="r.ref">
                        <td>
                            <b>{{ r.ref }}</b
                            ><small>{{ r.date.slice(0, 10) }}</small>
                        </td>
                        <td>{{ r.type }}</td>
                        <td><b>{{ r.name }}</b><small>{{ r.sub }}</small></td>
                        <td>
                            <FlowStage
                                v-if="r.ref.startsWith('L-')"
                                :stage="r.stage"
                            /><span v-else>{{ r.stage }}</span>
                        </td>
                        <td>{{ r.now }}</td>
                        <td>{{ r.owner }}</td>
                        <td>{{ r.approved }}</td>
                        <td>{{ money(r.value) }}</td>
                        <td>
                            <Link :href="r.url" class="flow-button">Open</Link>
                        </td>
                    </tr></FlowDataTable
                >
            </section></template
        >
        <section
            v-if="view === 'company' && tab === 'Marketing'"
            class="flow-card"
        >
            <h2>
                Websites<span class="hint">used in the source breakdown</span>
            </h2>
            <div class="flow-body">
                <div class="tabs">
                    <span
                        v-for="name in websites"
                        :key="name"
                        class="sales-badge"
                        >{{ name }}</span
                    >
                </div>
                <form
                    v-if="can('insights.company.create_source')"
                    class="filters"
                    @submit.prevent="
                        website.post(saveWebsite.url(), {
                            preserveScroll: true,
                            onSuccess: () => website.reset(),
                        })
                    "
                >
                    <input
                        v-model="website.name"
                        placeholder="New website name"
                        required
                        maxlength="255"
                    /><button
                        class="flow-button"
                        :disabled="website.processing"
                    >
                        + Add
                    </button>
                    <p class="flow-error">{{ website.errors.name }}</p>
                </form>
            </div>
        </section>
        <section v-if="view === 'company' && tab === 'B2B'" class="flow-card">
            <FlowDataTable
                :headers="[
                    'Partner',
                    'Terms',
                    'Requests',
                    'Confirmed',
                    'Value',
                    'Profit',
                    'Paid',
                    'Remaining',
                ]"
                :empty="!agencyRows.length"
                ><tr v-for="a in agencyRows" :key="a.name">
                    <td><b>{{ a.name }}</b></td>
                    <td>{{ a.terms }}</td>
                    <td>{{ a.requests }}</td>
                    <td>{{ a.confirmed }}</td>
                    <td>{{ money(a.value) }}</td>
                    <td>{{ money(a.profit) }}</td>
                    <td>{{ money(a.paid) }}</td>
                    <td>{{ money(a.remaining) }}</td>
                </tr></FlowDataTable
            >
        </section>
        <section v-if="tab === 'Operations'" class="flow-card">
            <h2>Upcoming arrivals</h2>
            <FlowDataTable
                :headers="['Arrival', 'Client / agency', 'Type', 'Booked']"
                :empty="!upcoming.length"
                message="No arrivals in the next 30 days."
                ><tr v-for="t in upcoming" :key="t.id">
                    <td>{{ t.date }}</td>
                    <td><Link :href="t.url">{{ t.name }}</Link></td>
                    <td>{{ t.type }}</td>
                    <td>{{ t.booked }}</td>
                </tr></FlowDataTable
            >
        </section>
        <div v-if="tab === 'Finance'" class="flow-info">
            The full breakdown — profit by trip, by month, by team, expenses and
            cash flow — is in
            <Link :href="accountingIndex({ query: { view: 'report' } })"
                >Financial Report</Link
            >.
        </div>
        <section v-if="isB2bProfile" class="flow-card">
            <h2>Your B2B requests</h2>
            <div class="flow-body flow-muted">
                Team average time to approve:
                {{
                    dayTime(
                        benchmarks[period]?.approval === null
                            ? null
                            : (benchmarks[period]?.approval || 0) * 1440,
                    )
                }}
            </div>
            <FlowDataTable
                :headers="['Ref', 'Agency', 'Program', 'Stage', 'Value']"
                :empty="!bookings.length"
                ><tr v-for="b in bookings" :key="b.id">
                    <td>
                        <Link
                            :href="
                                b2bIndex({
                                    query: { view: 'bookings', booking: b.id },
                                })
                            "
                            >B2B-{{ b.id }}</Link
                        >
                    </td>
                    <td>{{ b.agency }}</td>
                    <td>
                        {{ b.title
                        }}<small v-if="b.tailor_made">Tailor-made</small>
                    </td>
                    <td>
                        {{
                            b.status === 'Reservation'
                                ? 'With Reservation'
                                : b.status
                        }}
                    </td>
                    <td>{{ b.total_cents ? money(b.total_cents) : '—' }}</td>
                </tr></FlowDataTable
            >
        </section>
        <div v-if="view === 'profile' && !isB2bProfile" class="chart-grid">
            <section class="flow-card">
                <h2>Why your leads were lost</h2>
                <p class="flow-body flow-muted">
                    No lost reasons recorded for this period.
                </p>
            </section>
            <section class="flow-card">
                <h2>Replies slower than 1 hour</h2>
                <div class="flow-body">
                    <strong style="font-size: 32px"
                        >{{ replySlow(trips) }}%</strong
                    >
                    <p class="flow-muted">
                        of your first replies took more than an hour. Team
                        average: {{ benchmarks[period]?.slow || 0 }}%.
                    </p>
                    <p>
                        Sales value: #{{ benchmarks[period]?.rank || 1 }} of
                        {{ benchmarks[period]?.size || 0 }} in the team.
                    </p>
                    <p>
                        Team average first reply:
                        {{ time(benchmarks[period]?.reply ?? null) }}
                    </p>
                </div>
            </section>
        </div>
        <section
            v-if="
                tab === 'Sales funnel' ||
                (view === 'sales' && tab === 'Direct sales team')
            "
            class="flow-card"
        >
            <h2>Why leads were lost</h2>
            <p class="flow-body flow-muted">
                No lost reasons recorded for this period.
            </p>
        </section>
    </div>
</template>
<style scoped>
.metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin: 18px 0;
}
.metrics article {
    padding: 18px;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    background: white;
}
.metrics strong {
    display: block;
    font-size: 26px;
    margin-top: 6px;
}
.insights small {
    display: block;
    color: #6b7280;
    font-size: 12px;
}
.tabs,
.filters {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.filters input {
    max-width: 320px;
}
.filters select,
.sales-heading select {
    width: auto;
}
.chart-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
.chart-row {
    display: flex;
    gap: 12px;
    align-items: center;
    margin: 12px 0;
    font-size: 12px;
}
.chart-row > span {
    width: 160px;
}
.chart-row > div {
    flex: 1;
    background: #f1f5f9;
    height: 14px;
    border-radius: 6px;
}
.chart-row i {
    display: block;
    height: 14px;
    background: #9f1820;
    border-radius: 6px;
}
.chart-row b {
    min-width: 45px;
    text-align: right;
}
.insights td {
    font-size: 12px;
}
@media (max-width: 1000px) {
    .metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .chart-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 600px) {
    .metrics {
        grid-template-columns: 1fr;
    }
}
</style>
