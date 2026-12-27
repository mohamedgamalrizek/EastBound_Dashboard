<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { PanelLeftClose, PanelLeftOpen, Search, X } from '@lucide/vue';
import { dashboard, logout } from '@/routes';
import { index } from '@/routes/users';
import { index as systemSettingsIndex } from '@/routes/system-settings';
import { index as websiteStudioIndex } from '@/routes/website-studio';
import { index as rolesIndex } from '@/routes/roles';
import { edit as editProfile } from '@/routes/profile';
import { index as deletedLeads } from '@/routes/trips/trash';
import { followups, index as salesIndex } from '@/routes/trips';
import { index as hotelIndex } from '@/routes/hotels';
import { index as accountingIndex } from '@/routes/accounting';
import { index as insightsIndex } from '@/routes/insights';
import { index as notificationsIndex } from '@/routes/notifications';
import { index as b2bIndex, logout as b2bLogout } from '@/routes/b2b';
import NotificationBell from '@/components/NotificationBell.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import {
    SIDEBAR_COOKIE_MAX_AGE,
    SIDEBAR_COOKIE_NAME,
} from '@/components/ui/sidebar/utils';

type SidebarItem = {
    label: string;
    permission: string;
    href: ReturnType<typeof dashboard>;
    icon: string;
    pages: string[];
    view?: string;
};

function viewLink(
    route: (options: { query: { view: string } }) => SidebarItem['href'],
    ...pages: string[]
) {
    return (
        label: string,
        permission: string,
        view: string,
        icon: string,
    ): SidebarItem => ({
        label,
        permission,
        href: route({ query: { view } }),
        icon,
        pages,
        view,
    });
}

const sales = viewLink(salesIndex, 'Sales', 'SalesQueue', 'Customers', 'CustomerProfile');
const accounting = viewLink(accountingIndex, 'Accounting');
const insights = viewLink(insightsIndex, 'Insights');
const b2b = viewLink(b2bIndex, 'B2b', 'B2bWork');

const page = usePage();
const open = ref(false);
const collapsed = ref(page.props.sidebarOpen === false);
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
            canViewFollowUps: boolean;
        },
);
const can = (permission: string) => flow.value.permissions.includes(permission);
const b2bStaff = computed(() =>
    ['b2bmanager', 'b2bsales'].includes(user.value.role),
);
const showNotificationsPage = computed(
    () => !b2bStaff.value && can('notifications.view'),
);
const dashboardIsExecutive = computed(() =>
    ['gm', 'ceo'].includes(user.value.role),
);

const workspaceGroups: { title: string; items: SidebarItem[] }[] = [
    {
        title: 'CRM & Leads',
        items: [
            sales('Assign Leads', 'trips.assign.view', 'assign', 'target'),
            sales('Leads', 'trips.leads.view', 'leads', 'target'),
            {
                label: 'Follow-ups',
                permission: 'trips.leads.view',
                href: followups(),
                icon: 'clock',
                pages: ['FollowUps'],
            },
            sales('Lost Leads', 'trips.lost.view', 'lost', 'target'),
            {
                label: 'Deleted Leads',
                permission: 'trips.trash.view',
                href: deletedLeads(),
                icon: 'trash',
                pages: ['DeletedLeads'],
            },
            sales('Customers', 'trips.customers.view', 'customers', 'check'),
        ],
    },
    {
        title: 'Sales',
        items: [
            sales('Quotations', 'trips.quotations.view', 'quotations', 'file'),
            sales(
                'Pending Approval',
                'trips.approvals.view',
                'approvals',
                'check',
            ),
            sales('Sales Orders', 'trips.orders.view', 'orders', 'clip'),
        ],
    },
    {
        title: 'Operations & Trips',
        items: [
            sales(
                'Reservations Queue',
                'trips.reservations.view',
                'reservations',
                'brief',
            ),
            sales(
                'Confirmed Trips',
                'trips.confirmed.view',
                'confirmed',
                'map',
            ),
            {
                label: 'Hotels & prices',
                permission: 'hotels.view',
                href: hotelIndex(),
                icon: 'hotel',
                pages: ['Hotels'],
            },
        ],
    },
    {
        title: 'B2B',
        items: [
            b2b('B2B Overview', 'b2b.overview.view', 'overview', 'grid'),
            b2b('B2B Bookings', 'b2b.bookings.view', 'bookings', 'check'),
            b2b(
                'B2B Reservation check',
                'b2b.reservation.view',
                'reservation',
                'check',
            ),
            b2b('B2B Packages', 'b2b.packages.view', 'packages', 'map'),
            b2b('B2B Partners', 'b2b.partners.view', 'partners', 'brief'),
            b2b('Packages', 'partner.packages.view', 'packages', 'map'),
            b2b('My Bookings', 'partner.bookings.view', 'bookings', 'check'),
        ],
    },
    {
        title: 'Accounting',
        items: [
            b2b(
                'B2B Collections',
                'b2b.collections.view',
                'collections',
                'card',
            ),
            accounting(
                'Customer Invoices',
                'accounting.invoices.view',
                'invoices',
                'file',
            ),
            sales(
                'Customer Payments',
                'trips.payments.view',
                'payments',
                'card',
            ),
            accounting(
                'Receivables',
                'accounting.receivables.view',
                'receivables',
                'card',
            ),
            accounting(
                'Vendors',
                'accounting.vendors.view',
                'vendors',
                'brief',
            ),
            accounting(
                'Vendor Bills',
                'accounting.bills.view',
                'bills',
                'dollar',
            ),
            accounting(
                'Payables',
                'accounting.payables.view',
                'payables',
                'dollar',
            ),
            accounting(
                'Company Expenses',
                'accounting.expenses.view',
                'expenses',
                'clip',
            ),
            accounting(
                'Financial Report',
                'accounting.report.view',
                'report',
                'grid',
            ),
        ],
    },
];

const query = ref('');
const searchInput = ref<HTMLInputElement | null>(null);
const searchTerms = computed(() =>
    query.value.trim().toLowerCase().split(/\s+/).filter(Boolean),
);

const menu = computed(() => {
    const groups: { title: string; items: SidebarItem[] }[] = [
        {
            title: 'Dashboard',
            items: [
                {
                    label: 'Notifications',
                    permission: 'notifications.view',
                    href: notificationsIndex(),
                    icon: 'bell',
                    pages: ['Notifications'],
                },
                {
                    label: dashboardIsExecutive.value
                        ? 'General Manager Dashboard'
                        : user.value.role === 'b2b'
                          ? 'Partner Portal'
                          : 'My Tasks',
                    permission: 'dashboard.view',
                    href: dashboard(),
                    icon: dashboardIsExecutive.value ? 'home' : 'inbox',
                    pages: ['Dashboard'],
                },
                insights(
                    'My Profile',
                    'insights.profile.view',
                    'profile',
                    'target',
                ),
                insights(
                    'All Requests',
                    'insights.requests.view',
                    'requests',
                    'clip',
                ),
            ],
        },
        {
            title: 'Analytics',
            items: [
                insights(
                    'Company Analytics',
                    'insights.company.view',
                    'company',
                    'grid',
                ),
                insights(
                    'Sales Team Analytics',
                    'insights.sales.view',
                    'sales',
                    'target',
                ),
            ],
        },
        ...workspaceGroups.map((group) => ({
            ...group,
            items: group.items.filter(
                (item) =>
                    item.permission.startsWith('partner.') ===
                    (user.value.role === 'b2b'),
            ),
        })),
        {
            title: 'Account & Access',
            items: [
                {
                    label: 'Users',
                    permission: 'users.view',
                    href: index(),
                    icon: 'lock',
                    pages: ['Users'],
                },
                {
                    label: 'Roles & Permissions',
                    permission: 'roles.view',
                    href: rolesIndex(),
                    icon: 'lock',
                    pages: ['Roles'],
                },
            ],
        },
        {
            title: 'Settings',
            items: [
                {
                    label: 'Website Studio',
                    permission: 'website.view',
                    href: websiteStudioIndex(),
                    icon: 'map',
                    pages: ['WebsiteStudio'],
                },
                {
                    label: 'System Settings',
                    permission: 'system.view',
                    href: systemSettingsIndex(),
                    icon: 'settings',
                    pages: ['SystemSettings'],
                },
            ],
        },
    ];

    return groups
        .map(({ title, items }) => ({
            title,
            items: items.filter((item) => {
                if (
                    !can(item.permission) ||
                    (item.pages.includes('FollowUps') &&
                        !flow.value.canViewFollowUps) ||
                    (item.permission === 'notifications.view' &&
                        !showNotificationsPage.value)
                ) {
                    return false;
                }

                const searchable = `${title} ${item.label}`.toLowerCase();
                return searchTerms.value.every((term) =>
                    searchable.includes(term),
                );
            }),
        }))
        .filter((group) => group.items.length);
});

function isCurrent(item: SidebarItem): boolean {
    return (
        item.pages.includes(page.component) &&
        (item.view === undefined || page.props.view === item.view)
    );
}

function clearSearch(): void {
    query.value = '';
    searchInput.value?.focus();
}

function setCollapsed(value: boolean): void {
    collapsed.value = value;
    if (value) {
        query.value = '';
    }
    document.cookie = `${SIDEBAR_COOKIE_NAME}=${!value}; path=/; max-age=${SIDEBAR_COOKIE_MAX_AGE}`;
}

async function openSidebarSearch(): Promise<void> {
    setCollapsed(false);
    await nextTick();
    searchInput.value?.focus();
}

function selectSidebarItem(): void {
    open.value = false;
    query.value = '';
}
</script>
<template>
    <div class="flow-shell" :class="{ 'sidebar-collapsed': collapsed }">
        <aside id="flow-sidebar" class="flow-sidebar" :class="{ open }">
            <div class="flow-logo">
                <img
                    v-if="page.props.system.logo_url"
                    :src="page.props.system.logo_url"
                    :alt="page.props.system.system_name"
                    class="flow-brand-image"
                /><svg v-else width="26" height="26" viewBox="0 0 24 24">
                    <path
                        d="M5 21V5c0-1.7 1.3-3 3-3h11v3.5H9v4.5h8v3.5H9V21z"
                        fill="#a3161e"
                    />
                </svg>
                <div class="flow-brand-text">
                    <b>{{ page.props.system.system_name }}</b
                    ><small>{{ page.props.system.tagline }}</small>
                </div>
            </div>
            <button
                type="button"
                class="sidebar-compact-search flow-nav"
                aria-label="Expand sidebar and search"
                title="Search menu"
                @click="openSidebarSearch"
            >
                <Search :size="18" aria-hidden="true" />
            </button>
            <div class="flow-sidebar-search" role="search" aria-label="Sidebar">
                <Search
                    :size="16"
                    class="sidebar-search-icon"
                    aria-hidden="true"
                />
                <input
                    ref="searchInput"
                    v-model="query"
                    type="search"
                    aria-label="Search sidebar"
                    aria-controls="flow-sidebar-navigation"
                    placeholder="Search menu…"
                    autocomplete="off"
                    spellcheck="false"
                    @keydown.esc.prevent="clearSearch"
                />
                <button
                    v-if="query"
                    type="button"
                    aria-label="Clear sidebar search"
                    class="sidebar-search-clear"
                    @click="clearSearch"
                >
                    <X :size="15" aria-hidden="true" />
                </button>
            </div>
            <nav id="flow-sidebar-navigation" aria-label="Workspace">
                <template v-for="group in menu" :key="group.title">
                    <div class="flow-section">{{ group.title }}</div>
                    <Link
                        v-for="item in group.items"
                        :key="item.label"
                        :href="item.href"
                        class="flow-nav"
                        :class="{ selected: isCurrent(item) }"
                        :title="item.label"
                        :aria-label="
                            flow.counts?.[item.label]
                                ? `${item.label} (${flow.counts[item.label]})`
                                : item.label
                        "
                        :aria-current="isCurrent(item) ? 'page' : undefined"
                        @click="selectSidebarItem"
                    >
                        <FlowIcon :name="item.icon" />
                        <span class="flow-nav-label">{{ item.label }}</span>
                        <span
                            v-if="flow.counts?.[item.label]"
                            class="nav-count"
                        >
                            {{ flow.counts[item.label] }}
                        </span>
                    </Link>
                </template>
            </nav>
            <p class="sidebar-search-empty" role="status">
                <template v-if="searchTerms.length && !menu.length">
                    No menu items match your search.
                </template>
            </p>
        </aside>
        <div class="flow-main">
            <header class="flow-top">
                <button
                    type="button"
                    class="flow-icon-button desktop-sidebar-toggle"
                    aria-controls="flow-sidebar"
                    :aria-expanded="!collapsed"
                    :aria-label="
                        collapsed ? 'Expand sidebar' : 'Collapse sidebar'
                    "
                    :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    @click="setCollapsed(!collapsed)"
                >
                    <PanelLeftOpen
                        v-if="collapsed"
                        :size="18"
                        aria-hidden="true"
                    />
                    <PanelLeftClose v-else :size="18" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="flow-button mobile-menu"
                    @click="open = !open"
                    aria-label="Toggle menu"
                    aria-controls="flow-sidebar"
                    :aria-expanded="open"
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
                <Link
                    :href="b2bStaff ? b2bLogout() : logout()"
                    as="button"
                    class="flow-button"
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
    --flow-sidebar-width: 250px;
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
    width: var(--flow-sidebar-width);
    background: linear-gradient(180deg, #a3161e, #7c1117);
    color: white;
    position: fixed;
    inset: 0 auto 0 0;
    overflow-y: auto;
    overflow-x: hidden;
    z-index: 40;
}
.flow-logo {
    height: 64px;
    background: #fff;
    padding: 8px 24px;
    color: #a3161e;
    border-bottom: 1px solid #e8eaef;
}
.flow-brand-image {
    max-width: 70px;
    max-height: 42px;
    object-fit: contain;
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
.flow-sidebar-search {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 38px;
    margin: 14px 12px 0;
    padding: 0 9px 0 11px;
    border: 1px solid #ffffff66;
    border-radius: 8px;
    background: #fff;
    color: #a3161e;
}
.flow-sidebar-search:focus-within {
    outline: 2px solid #fff;
    outline-offset: 2px;
}
.flow-sidebar-search .sidebar-search-icon {
    flex: none;
}
.flow-sidebar-search input {
    flex: 1;
    min-width: 0;
    width: 100%;
    padding: 6px 0;
    border: 0;
    outline: none;
    background: transparent;
    color: #1f2433;
    font: inherit;
    font-size: 13px;
}
.flow-sidebar-search input:focus-visible {
    outline: none;
}
.flow-sidebar-search input::placeholder {
    color: #6b7280;
}
.flow-sidebar-search input::-webkit-search-cancel-button {
    appearance: none;
}
.sidebar-search-clear {
    display: grid;
    flex: none;
    width: 24px;
    height: 24px;
    place-items: center;
    border-radius: 5px;
    cursor: pointer;
}
.sidebar-search-clear:hover {
    background: #fbecef;
}
.sidebar-search-empty:not(:empty) {
    padding: 14px 24px;
    color: #fff;
    font-size: 13px;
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
    margin-left: var(--flow-sidebar-width);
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
    max-width: var(--flow-content-max-width, 1480px);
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
.flow-shell .flow-top .mobile-menu {
    display: none;
}
.flow-sidebar .sidebar-compact-search {
    display: none;
}
.desktop-sidebar-toggle {
    cursor: pointer;
}
@media (width > 800px) {
    .flow-shell.sidebar-collapsed {
        --flow-sidebar-width: 68px;
        --flow-content-max-width: none;
    }
    .flow-shell.sidebar-collapsed .flow-logo {
        justify-content: center;
        padding-inline: 8px;
    }
    .sidebar-collapsed .flow-brand-image {
        max-width: 44px;
    }
    .sidebar-collapsed .flow-brand-text,
    .sidebar-collapsed .flow-sidebar-search,
    .sidebar-collapsed .sidebar-search-empty,
    .sidebar-collapsed .flow-nav-label {
        display: none;
    }
    .sidebar-collapsed .flow-sidebar .sidebar-compact-search {
        display: flex;
        margin-top: 12px;
        cursor: pointer;
    }
    .sidebar-collapsed .flow-section {
        height: 1px;
        margin: 8px 18px;
        padding: 0;
        background: #ffffff40;
        font-size: 0;
        overflow: hidden;
    }
    .sidebar-collapsed .flow-nav {
        position: relative;
        justify-content: center;
        min-height: 40px;
        margin-inline: 8px;
        padding-inline: 0;
        width: calc(100% - 16px);
    }
    .sidebar-collapsed .nav-count {
        position: absolute;
        top: 6px;
        right: 8px;
        width: 7px;
        height: 7px;
        padding: 0;
        background: currentColor;
        font-size: 0;
    }
}
@media (width > 800px) and (prefers-reduced-motion: no-preference) {
    .flow-sidebar {
        transition: width 160ms ease;
    }
    .flow-main {
        transition: margin-left 160ms ease;
    }
}
@media (max-width: 800px) {
    .flow-sidebar {
        transform: translateX(-100%);
        visibility: hidden;
    }
    .flow-sidebar.open {
        transform: translateX(0);
        visibility: visible;
        top: 76px;
    }
    .flow-main {
        margin-left: 0;
    }
    .flow-shell .flow-top .mobile-menu {
        display: block;
    }
    .flow-shell .flow-top .desktop-sidebar-toggle {
        display: none;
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
