<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { dashboard, logout, flow as flowMap } from '@/routes';
import { index } from '@/routes/users';
import { index as systemSettingsIndex } from '@/routes/system-settings';
import { index as websiteStudioIndex } from '@/routes/website-studio';
import { index as rolesIndex } from '@/routes/roles';
import { edit as editProfile } from '@/routes/profile';
import { index as deletedLeads } from '@/routes/trips/trash';
import { index as salesIndex } from '@/routes/trips';
const views: Record<string, string> = {
    'Reservations Queue': 'reservations',
    'Confirmed Trips': 'confirmed',
    Leads: 'leads',
    'Lost Leads': 'lost',
    'Assign Leads': 'assign',
    Customers: 'customers',
    Quotations: 'quotations',
    'Pending Approval': 'approvals',
    'Sales Orders': 'orders',
    'Customer Payments': 'payments',
};
import { index as hotelIndex } from '@/routes/hotels';
import { index as accountingIndex } from '@/routes/accounting';
const accountingViews: Record<string, string> = {
    'Customer Invoices': 'invoices',
    Receivables: 'receivables',
    Vendors: 'vendors',
    'Vendor Bills': 'bills',
    Payables: 'payables',
    'Company Expenses': 'expenses',
    'Financial Report': 'report',
};
import { index as insightsIndex } from '@/routes/insights';
import NotificationBell from '@/components/NotificationBell.vue';
import { index as notificationsIndex } from '@/routes/notifications';
import FlowIcon from '@/components/FlowIcon.vue';
const icons: Record<string, string> = {
    'Assign Leads': 'target',
    Leads: 'target',
    'Lost Leads': 'target',
    Customers: 'check',
    Quotations: 'file',
    'Pending Approval': 'check',
    'Sales Orders': 'clip',
    'Reservations Queue': 'brief',
    'Confirmed Trips': 'map',
    'Hotels & prices': 'hotel',
    'B2B Bookings': 'check',
    'B2B Overview': 'grid',
    'B2B Reservation check': 'check',
    'B2B Packages': 'map',
    'B2B Partners': 'brief',
    Packages: 'map',
    'My Bookings': 'check',
    'B2B Collections': 'card',
    'Customer Invoices': 'file',
    'Customer Payments': 'card',
    Receivables: 'card',
    Vendors: 'brief',
    'Vendor Bills': 'dollar',
    Payables: 'dollar',
    'Company Expenses': 'clip',
    'Financial Report': 'grid',
};
import { index as b2bIndex } from '@/routes/b2b';
import { logout as b2bLogout } from '@/routes/b2b';
const b2bViews: Record<string, string> = {
    'B2B Overview': 'overview',
    'B2B Reservation check': 'reservation',
    'B2B Packages': 'packages',
    'B2B Bookings': 'bookings',
    'B2B Partners': 'partners',
    'B2B Collections': 'collections',
    Packages: 'packages',
    'My Bookings': 'bookings',
};
const page = usePage();
const open = ref(false);
const user = computed(
    () =>
        page.props.auth.user as unknown as {
            id: number;
            name: string;
            role: string;
            role_key: string;
            read_only: boolean;
        },
);
const flow = computed(
    () =>
        page.props.flow as {
            roles: Record<string, string>;
            permissions: string[];
            counts: Record<string, number>;
        },
);
const groups = [
    {
        title: 'CRM & Leads',
        items: [
            ['Assign Leads', 'trips.assign.view'],
            ['Leads', 'trips.leads.view'],
            ['Lost Leads', 'trips.lost.view'],
            ['Deleted Leads', 'trips.trash.view'],
            ['Customers', 'trips.customers.view'],
        ],
    },
    {
        title: 'Sales',
        items: [
            ['Quotations', 'trips.quotations.view'],
            ['Pending Approval', 'trips.approvals.view'],
            ['Sales Orders', 'trips.orders.view'],
        ],
    },
    {
        title: 'Operations & Trips',
        items: [
            ['Reservations Queue', 'trips.reservations.view'],
            ['Confirmed Trips', 'trips.confirmed.view'],
            ['Hotels & prices', 'hotels.view'],
        ],
    },
    {
        title: 'B2B',
        items: [
            ['B2B Overview', 'b2b.overview.view'],
            ['B2B Bookings', 'b2b.bookings.view'],
            ['B2B Reservation check', 'b2b.reservation.view'],
            ['B2B Packages', 'b2b.packages.view'],
            ['B2B Partners', 'b2b.partners.view'],
            ['Packages', 'partner.packages.view'],
            ['My Bookings', 'partner.bookings.view'],
        ],
    },
    {
        title: 'Accounting',
        items: [
            ['B2B Collections', 'b2b.collections.view'],
            ['Customer Invoices', 'accounting.invoices.view'],
            ['Customer Payments', 'trips.payments.view'],
            ['Receivables', 'accounting.receivables.view'],
            ['Vendors', 'accounting.vendors.view'],
            ['Vendor Bills', 'accounting.bills.view'],
            ['Payables', 'accounting.payables.view'],
            ['Company Expenses', 'accounting.expenses.view'],
            ['Financial Report', 'accounting.report.view'],
        ],
    },
];
const can = (permission: string) => flow.value.permissions.includes(permission);
const b2bStaff = computed(() =>
    ['b2bmanager', 'b2bsales'].includes(user.value.role),
);
const showNotificationsPage = computed(
    () => !b2bStaff.value && can('notifications.view'),
);
const menu = computed(() =>
    groups
        .map((group) => ({
            ...group,
            items: group.items.filter(
                ([, permission]) =>
                    can(permission) &&
                    (permission.startsWith('partner.')
                        ? user.value.role === 'b2b'
                        : user.value.role !== 'b2b'),
            ),
        }))
        .filter((group) => group.items.length),
);
</script>
<template>
    <div class="flow-shell">
        <aside :class="['flow-sidebar', { open }]">
            <div class="flow-logo">
                <img
                    v-if="page.props.system.logo_url"
                    :src="page.props.system.logo_url"
                    :alt="page.props.system.system_name"
                    style="
                        max-width: 70px;
                        max-height: 42px;
                        object-fit: contain;
                    "
                /><svg v-else width="26" height="26" viewBox="0 0 24 24">
                    <path
                        d="M5 21V5c0-1.7 1.3-3 3-3h11v3.5H9v4.5h8v3.5H9V21z"
                        fill="#a3161e"
                    />
                </svg>
                <div>
                    <b>{{ page.props.system.system_name }}</b
                    ><small>{{ page.props.system.tagline }}</small>
                </div>
            </div>
            <div
                v-if="
                    can('dashboard.view') ||
                    showNotificationsPage ||
                    can('insights.profile.view') ||
                    can('insights.requests.view')
                "
                class="flow-section"
            >
                Dashboard
            </div>
            <Link
                v-if="showNotificationsPage"
                :href="notificationsIndex()"
                class="flow-nav"
                :class="{ selected: page.component === 'Notifications' }"
                ><FlowIcon name="bell" />Notifications</Link
            >
            <Link
                v-if="can('dashboard.view')"
                :href="dashboard()"
                class="flow-nav"
                :class="{ selected: page.component === 'Dashboard' }"
                ><FlowIcon
                    :name="['gm', 'ceo'].includes(user.role) ? 'home' : 'inbox'"
                />
                {{
                    ['gm', 'ceo'].includes(user.role)
                        ? 'General Manager Dashboard'
                        : user.role === 'b2b'
                          ? 'Partner Portal'
                          : 'My Tasks'
                }}</Link
            >
            <Link
                v-if="can('insights.profile.view')"
                :href="insightsIndex({ query: { view: 'profile' } })"
                class="flow-nav"
                :class="{
                    selected:
                        page.component === 'Insights' &&
                        page.props.view === 'profile',
                }"
                ><FlowIcon name="target" />My Profile</Link
            >
            <Link
                v-if="can('insights.requests.view')"
                :href="insightsIndex({ query: { view: 'requests' } })"
                class="flow-nav"
                :class="{
                    selected:
                        page.component === 'Insights' &&
                        page.props.view === 'requests',
                }"
                ><FlowIcon name="clip" />All Requests</Link
            >
            <template
                v-if="
                    can('insights.company.view') || can('insights.sales.view')
                "
                ><div class="flow-section">Analytics</div>
                <Link
                    v-if="can('insights.company.view')"
                    :href="insightsIndex({ query: { view: 'company' } })"
                    class="flow-nav"
                    :class="{
                        selected:
                            page.component === 'Insights' &&
                            page.props.view === 'company',
                    }"
                    ><FlowIcon name="grid" />Company Analytics</Link
                ><Link
                    v-if="can('insights.sales.view')"
                    :href="insightsIndex({ query: { view: 'sales' } })"
                    class="flow-nav"
                    :class="{
                        selected:
                            page.component === 'Insights' &&
                            page.props.view === 'sales',
                    }"
                    ><FlowIcon name="target" />Sales Team Analytics</Link
                ></template
            >
            <template v-for="group in menu" :key="group.title">
                <div class="flow-section">{{ group.title }}</div>
                <template v-for="item in group.items" :key="item[0]">
                    <Link
                        v-if="views[item[0]]"
                        :href="salesIndex({ query: { view: views[item[0]] } })"
                        class="flow-nav"
                        :class="{
                            selected: page.props.view === views[item[0]],
                        }"
                        ><FlowIcon :name="icons[item[0]]" />{{ item[0]
                        }}<span
                            v-if="flow.counts?.[item[0]]"
                            class="nav-count"
                            >{{ flow.counts[item[0]] }}</span
                        ></Link
                    >
                    <Link
                        v-else-if="item[0] === 'Deleted Leads'"
                        :href="deletedLeads()"
                        class="flow-nav"
                        :class="{ selected: page.component === 'DeletedLeads' }"
                        ><FlowIcon name="trash" />{{ item[0] }}</Link
                    >
                    <Link
                        v-else-if="b2bViews[item[0]]"
                        :href="b2bIndex({ query: { view: b2bViews[item[0]] } })"
                        class="flow-nav"
                        :class="{
                            selected:
                                ['B2b', 'B2bWork'].includes(page.component) &&
                                page.props.view === b2bViews[item[0]],
                        }"
                        ><FlowIcon :name="icons[item[0]]" />{{ item[0]
                        }}<span
                            v-if="flow.counts?.[item[0]]"
                            class="nav-count"
                            >{{ flow.counts[item[0]] }}</span
                        ></Link
                    ><Link
                        v-else-if="item[0] === 'Hotels & prices'"
                        :href="hotelIndex()"
                        class="flow-nav"
                        :class="{ selected: page.component === 'Hotels' }"
                        ><FlowIcon :name="icons[item[0]]" />{{ item[0]
                        }}<span
                            v-if="flow.counts?.[item[0]]"
                            class="nav-count"
                            >{{ flow.counts[item[0]] }}</span
                        ></Link
                    >
                    <Link
                        v-else-if="accountingViews[item[0]]"
                        :href="
                            accountingIndex({
                                query: { view: accountingViews[item[0]] },
                            })
                        "
                        class="flow-nav"
                        :class="{
                            selected:
                                page.component === 'Accounting' &&
                                page.props.view === accountingViews[item[0]],
                        }"
                        ><FlowIcon :name="icons[item[0]]" />{{ item[0]
                        }}<span
                            v-if="flow.counts?.[item[0]]"
                            class="nav-count"
                            >{{ flow.counts[item[0]] }}</span
                        ></Link
                    >
                </template>
            </template>
            <template v-if="can('flow.view')"
                ><div class="flow-section">Help</div>
                <Link
                    :href="flowMap()"
                    class="flow-nav"
                    :class="{ selected: page.component === 'FlowMap' }"
                    ><FlowIcon name="share" />Flow &amp; Access Map</Link
                ></template
            >
            <template v-if="can('users.view') || can('roles.view')"
                ><div class="flow-section">Account &amp; Access</div>
                <Link
                    v-if="can('users.view')"
                    :href="index()"
                    class="flow-nav"
                    :class="{ selected: page.component === 'Users' }"
                    ><FlowIcon name="lock" />Users</Link
                ><Link
                    v-if="can('roles.view')"
                    :href="rolesIndex()"
                    class="flow-nav"
                    :class="{ selected: page.component === 'Roles' }"
                    ><FlowIcon name="lock" />Roles &amp; Permissions</Link
                ></template
            >
            <template v-if="can('website.view') || can('system.view')"
                ><div class="flow-section">Settings</div>
                <Link
                    v-if="can('website.view')"
                    :href="websiteStudioIndex()"
                    class="flow-nav"
                    :class="{ selected: page.component === 'WebsiteStudio' }"
                    ><FlowIcon name="map" />Website Studio</Link
                >
                <Link
                    v-if="can('system.view')"
                    :href="systemSettingsIndex()"
                    class="flow-nav"
                    :class="{ selected: page.component === 'SystemSettings' }"
                    ><FlowIcon name="settings" />System Settings</Link
                ></template
            >
        </aside>
        <div class="flow-main">
            <header class="flow-top">
                <button
                    class="flow-button mobile-menu"
                    @click="open = !open"
                    aria-label="Toggle menu"
                >
                    <FlowIcon name="menu" /></button
                ><span class="flow-top-spacer"></span>
                <NotificationBell
                    v-if="can('notifications.view')"
                    :show-all="showNotificationsPage"
                />
                <div class="flow-avatar">
                    {{ user.name.slice(0, 2).toUpperCase() }}
                </div>
                <div>
                    <small>Signed in as</small>
                    <strong>
                        <Link
                            v-if="can('account.profile.view')"
                            :href="editProfile()"
                            class="hover:underline focus-visible:underline"
                            >{{ user.name }}</Link
                        >
                        <template v-else>{{ user.name }}</template>
                    </strong>
                    <small>{{ flow.roles[user.role_key] }}</small>
                </div>
                <Link :href="b2bStaff ? b2bLogout() : logout()" as="button" class="flow-button"
                    >Sign out</Link
                >
            </header>
            <main class="flow-content">
                <div
                    v-if="page.props.system.announcement"
                    class="flow-info"
                    role="status"
                    style="margin-bottom: 16px; white-space: pre-line"
                >
                    {{ page.props.system.announcement }}
                </div>
                <div
                    v-if="user.read_only"
                    class="flow-info"
                    style="margin-bottom: 14px"
                >
                    <b>View only.</b> The CEO account sees every page and every
                    number but cannot change anything.
                </div>
                <slot />
            </main>
        </div>
    </div>
</template>
<style>
.nav-count {
    margin-left: auto;
    padding: 1px 7px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.2);
    font-size: 11px;
    font-weight: 700;
}

.flow-shell {
    font:
        14px/1.5 Poppins,
        'Segoe UI',
        sans-serif;
    color: #1f2433;
    background: #f4f5f8;
    min-height: 100vh;
    color-scheme: light;
}
.flow-sidebar {
    width: 250px;
    background: linear-gradient(180deg, #a3161e, #7c1117);
    color: white;
    position: fixed;
    inset: 0 auto 0 0;
    overflow-y: auto;
    z-index: 40;
}
.flow-logo {
    height: 64px;
    background: #fff;
    padding: 8px 24px;
    color: #a3161e;
    border-bottom: 1px solid #e8eaef;
}
.flow-logo b {
    font-size: 25px;
    font-style: italic;
    letter-spacing: 2px;
}
.flow-logo small {
    display: block;
    font-size: 9px;
    color: #6b7280;
    margin-top: -6px;
}
.flow-section {
    padding: 18px 24px 6px;
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.07em;
    color: #ffffffb8;
}
.flow-nav {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    margin: 2px 12px;
    width: calc(100% - 24px);
    border-radius: 8px;
    font-weight: 600;
    text-align: left;
    font-size: 13px;
}
.flow-nav.selected {
    background: #fff;
    color: #a3161e;
}
.flow-nav.pending {
    opacity: 0.65;
    cursor: not-allowed;
}
.flow-nav small {
    margin-left: auto;
    font-size: 8px;
    font-weight: 400;
}
.flow-main {
    margin-left: 250px;
}
.flow-top {
    height: 76px;
    background: white;
    border-bottom: 1px solid #e8eaef;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 24px;
    position: sticky;
    top: 0;
    z-index: 20;
}
.flow-top-spacer {
    flex: 1;
}
.flow-top strong,
.flow-top small {
    display: block;
}
.flow-top small {
    font-size: 10px;
    color: #6b7280;
}
.flow-avatar {
    background: #a3161e;
    color: white;
    border-radius: 50%;
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    font-weight: 700;
}
.flow-content {
    padding: 24px 28px 70px;
    max-width: 1480px;
}
.flow-content h1 {
    font-size: 22px;
    font-weight: 700;
    margin: 6px 0 18px;
}
.flow-card {
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    margin-bottom: 18px;
    overflow: hidden;
}
.flow-card h2 {
    font-weight: 600;
    font-size: 15px;
    padding: 16px 20px;
    border-bottom: 1px solid #eef0f3;
}
.flow-body {
    padding: 20px;
}
.flow-muted {
    color: #6b7280;
    font-size: 12px;
}
.flow-button {
    border: 1px solid #d1d5db;
    border-radius: 999px;
    padding: 8px 15px;
    font-weight: 600;
    font-size: 12px;
    background: white;
    cursor: pointer;
}
.flow-button.primary {
    background: #9f1820;
    color: white;
    border-color: #9f1820;
}
.flow-button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.flow-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
.flow-form label {
    display: grid;
    gap: 5px;
    font-size: 12px;
    color: #6b7280;
}
.flow-shell input,
.flow-shell select {
    background: white;
    color: #1f2433;
    border: 1px solid #d9dce3;
    border-radius: 8px;
    padding: 8px;
    width: 100%;
}
.flow-error {
    color: #b91c1c;
    font-size: 12px;
}
.flow-table {
    width: 100%;
    border-collapse: collapse;
}
.flow-table th {
    text-align: left;
    font-size: 11px;
    text-transform: uppercase;
    color: #6b7280;
    background: #fafbfc;
    padding: 12px;
}
.flow-table td {
    padding: 12px;
    border-bottom: 1px solid #f1f2f5;
}
.flow-scroll {
    overflow-x: auto;
}
.flow-top .mobile-menu {
    display: none;
}
@media (max-width: 800px) {
    .flow-sidebar {
        transform: translateX(-100%);
    }
    .flow-sidebar.open {
        transform: translateX(0);
        top: 76px;
    }
    .flow-main {
        margin-left: 0;
    }
    .flow-top .mobile-menu {
        display: block;
    }
    .flow-content {
        padding: 20px 16px;
    }
    .flow-form {
        grid-template-columns: 1fr;
    }
}
.sales-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.sales-badge {
    background: #fef3c7;
    color: #92400e;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11px;
    text-transform: uppercase;
    white-space: nowrap;
}
.sales-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 16px;
}
.sales-stepper {
    display: flex;
    overflow-x: auto;
    gap: 10px;
    padding: 20px;
}
.sales-step {
    min-width: 130px;
    font-size: 12px;
    color: #6b7280;
}
.sales-step.current {
    color: #a3161e;
    font-weight: 700;
}
.flow-shell textarea {
    width: 100%;
    border: 1px solid #d9dce3;
    border-radius: 8px;
    padding: 10px;
    background: white;
}
.print-only {
    display: none;
}
@media print {
    .flow-sidebar,
    .flow-top,
    .no-print {
        display: none !important;
    }
    .flow-main {
        margin: 0 !important;
    }
    .print-only {
        display: block;
    }
    .flow-card {
        break-inside: avoid;
    }
}
.flow-icon-button {
    position: relative;
}
.dashboard-bell-count {
    position: absolute;
    top: -6px;
    right: -6px;
    background: #dc2626;
    color: white;
    font-size: 10px;
    font-weight: 700;
    border-radius: 999px;
    min-width: 18px;
    height: 18px;
    display: grid;
    place-items: center;
    padding: 0 4px;
}
</style>
