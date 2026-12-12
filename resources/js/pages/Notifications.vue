<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import FlowIcon from '@/components/FlowIcon.vue';
import {
    useInbox,
    inboxCategories,
    categoryIcon,
    relativeTime,
} from '@/composables/useInbox';
const {
    items,
    unread,
    total,
    current,
    last,
    filteredTotal,
    status,
    category,
    loading,
    busy,
    error,
    updated,
    load,
    mark,
    open,
} = useInbox();
</script>
<template>
    <div class="notification-center">
        <Head title="Notifications" />
        <header class="center-heading">
            <div>
                <div class="eyebrow">YOUR WORKSPACE</div>
                <h1>Notifications</h1>
                <p>
                    Keep up with the people, approvals and next steps in your
                    workflow.
                </p>
            </div>
            <button class="flow-button" :disabled="loading" @click="load">
                <FlowIcon name="refresh" />{{
                    loading ? 'Refreshing…' : 'Refresh'
                }}
            </button>
        </header>
        <div class="inbox-stats">
            <article>
                <span class="stat-icon blue"><FlowIcon name="bell" /></span>
                <div>
                    <strong>{{ unread }}</strong><span>Unread updates</span>
                </div>
            </article>
            <article>
                <span class="stat-icon green"><FlowIcon name="check" /></span>
                <div>
                    <strong>{{ total - unread }}</strong
                    ><span>Already reviewed</span>
                </div>
            </article>
            <article>
                <span class="stat-icon purple"><FlowIcon name="grid" /></span>
                <div>
                    <strong>{{ total }}</strong
                    ><span>Visible to your account</span>
                </div>
            </article>
        </div>
        <section class="center-card">
            <div class="center-toolbar">
                <div class="status-tabs" aria-label="Notification status">
                    <button
                        v-for="tab in [
                            { key: 'all', label: 'All activity' },
                            { key: 'unread', label: 'Unread' },
                            { key: 'read', label: 'Read' },
                        ]"
                        :key="tab.key"
                        :class="{ selected: status === tab.key }"
                        :aria-pressed="status === tab.key"
                        @click="status = tab.key"
                    >
                        {{ tab.label
                        }}<span v-if="tab.key === 'unread'">{{ unread }}</span>
                    </button>
                </div>
                <button
                    class="flow-button"
                    :disabled="busy || !unread"
                    @click="mark()"
                >
                    <FlowIcon name="check" />Mark all as read
                </button>
            </div>
            <div class="category-bar">
                <label
                    >Category<select v-model="category">
                        <option value="">All categories</option>
                        <option
                            v-for="entry in inboxCategories"
                            :key="entry.key"
                            :value="entry.key"
                        >
                            {{ entry.label }}
                        </option>
                    </select></label
                ><span
                    >{{ filteredTotal }} updates ·
                    {{ updated ? `Updated ${updated}` : 'Loading' }}</span
                >
            </div>
            <div v-if="error" class="center-error" role="alert">
                {{ error }} <button @click="load">Try again</button>
            </div>
            <div :aria-busy="loading" class="notification-list">
                <div v-if="loading && !items.length" class="empty-state">
                    <FlowIcon name="refresh" :size="30" /><strong
                        >Loading your updates…</strong
                    >
                </div>
                <div v-else-if="!items.length && !error" class="empty-state">
                    <FlowIcon name="bell" :size="38" />
                    <h2>
                        {{
                            status === 'unread'
                                ? "You're all caught up"
                                : 'No notifications here yet'
                        }}
                    </h2>
                    <p>
                        Relevant updates will appear here as your team works.
                        Only records you can access are shown.
                    </p>
                </div>
                <article
                    v-for="item in items"
                    :key="item.id"
                    :class="['notification-row', { unread: !item.read_at }]"
                >
                    <span :class="['event-icon', item.category]"
                        ><FlowIcon
                            :name="categoryIcon(item.category)"
                            :size="21"
                    /></span>
                    <div class="row-content">
                        <div class="row-title">
                            <button :disabled="busy" @click="open(item)">
                                {{ item.title }}</button
                            ><span v-if="!item.read_at" class="new-pill"
                                >New</span
                            ><span :class="['tone', item.tone]">{{
                                {
                                    action: 'Action required',
                                    success: 'Completed',
                                    warning: 'Attention',
                                    info: 'Update',
                                }[item.tone]
                            }}</span>
                        </div>
                        <p>{{ item.body }}</p>
                        <div class="row-meta">
                            <span>{{ item.actor }}</span><span>·</span
                            ><time
                                :datetime="item.created_at"
                                :title="
                                    new Date(item.created_at).toLocaleString()
                                "
                                >{{ relativeTime(item.created_at) }}</time
                            ><span>·</span
                            ><span>{{
                                inboxCategories.find(
                                    (c) => c.key === item.category,
                                )?.label
                            }}</span>
                        </div>
                    </div>
                    <div class="row-actions">
                        <button
                            class="flow-button"
                            :disabled="busy"
                            @click="open(item)"
                        >
                            View details <span>↗</span></button
                        ><button
                            class="read-action"
                            :disabled="busy"
                            @click="mark(item, !item.read_at)"
                        >
                            {{ item.read_at ? 'Mark unread' : 'Mark as read' }}
                        </button>
                    </div>
                </article>
            </div>
            <footer>
                <span
                    >Updates every minute while this tab is active. No external
                    services.</span
                >
                <div class="pagination">
                    <button
                        class="flow-button"
                        :disabled="current <= 1 || loading"
                        @click="current--"
                    >
                        Previous</button
                    ><span>{{ current }} / {{ last }}</span
                    ><button
                        class="flow-button"
                        :disabled="current >= last || loading"
                        @click="current++"
                    >
                        Next
                    </button>
                </div>
            </footer>
        </section>
    </div>
</template>
<style scoped>
.center-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 24px;
}
.eyebrow {
    font-size: 10px;
    letter-spacing: 1.5px;
    color: #64748b;
    font-weight: 700;
}
h1 {
    font-size: 27px;
    font-weight: 750;
    margin: 5px 0;
}
.center-heading p {
    font-size: 13px;
    color: #64748b;
}
.inbox-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.inbox-stats article {
    display: flex;
    gap: 14px;
    align-items: center;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
}
.inbox-stats article div {
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.inbox-stats strong {
    font-size: 26px;
    font-weight: 750;
    line-height: 1.1;
}
.inbox-stats div > span {
    font-size: 11px;
    color: #64748b;
}
.stat-icon {
    padding: 13px;
    border-radius: 12px;
}
.blue {
    background: #dbeafe;
    color: #2563eb;
}
.green {
    background: #dcfce7;
    color: #15803d;
}
.purple {
    background: #ede9fe;
    color: #7c3aed;
}
.center-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    overflow: hidden;
}
.center-toolbar {
    padding: 18px 20px;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
}
.status-tabs {
    display: flex;
    gap: 6px;
}
.status-tabs button {
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 12px;
    color: #64748b;
}
.status-tabs button.selected {
    color: #1d4ed8;
    background: #eff6ff;
    font-weight: 650;
}
.status-tabs span {
    font-size: 10px;
    margin-left: 7px;
    background: #dbeafe;
    border-radius: 20px;
    padding: 2px 5px;
}
.category-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 20px;
    background: #f8fafc;
    border-block: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 11px;
    gap: 12px;
}
.category-bar label {
    display: flex;
    align-items: center;
    gap: 10px;
}
.category-bar select {
    border: 1px solid #dbe3ee;
    border-radius: 7px;
    background: white;
    color: #334155;
    padding: 7px 10px;
}
.notification-row {
    display: flex;
    gap: 15px;
    padding: 22px;
    border-bottom: 1px solid #edf2f7;
    align-items: flex-start;
}
.notification-row.unread {
    background: #f8fbff;
    box-shadow: inset 3px 0 #3b82f6;
}
.event-icon {
    display: flex;
    padding: 12px;
    border-radius: 12px;
    background: #e0f2fe;
    color: #0284c7;
}
.event-icon.finance {
    background: #dcfce7;
    color: #15803d;
}
.event-icon.sales {
    background: #f3e8ff;
    color: #9333ea;
}
.event-icon.operations {
    background: #ffedd5;
    color: #c2410c;
}
.event-icon.b2b {
    background: #ccfbf1;
    color: #0f766e;
}
.event-icon.access {
    background: #ffe4e6;
    color: #be123c;
}
.event-icon.system {
    background: #e2e8f0;
    color: #475569;
}
.row-content {
    flex: 1;
    min-width: 0;
}
.row-title {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}
.row-title button {
    font-size: 13px;
    font-weight: 650;
    text-align: left;
}
.row-title button:hover {
    text-decoration: underline;
}
.new-pill,
.tone {
    font-size: 9px;
    padding: 3px 7px;
    border-radius: 20px;
}
.new-pill {
    background: #dbeafe;
    color: #1d4ed8;
}
.tone {
    background: #f1f5f9;
    color: #64748b;
}
.tone.action {
    background: #ffedd5;
    color: #9a3412;
}
.tone.success {
    background: #dcfce7;
    color: #166534;
}
.tone.warning {
    background: #fef3c7;
    color: #92400e;
}
.row-content > p {
    font-size: 12px;
    color: #64748b;
    margin: 7px 0;
    overflow-wrap: anywhere;
}
.row-meta {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    color: #94a3b8;
    font-size: 10px;
}
.row-actions {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 8px;
}
.read-action {
    font-size: 10px;
    color: #64748b;
}
.empty-state {
    padding: 64px 20px;
    display: flex;
    align-items: center;
    flex-direction: column;
    gap: 14px;
    text-align: center;
    color: #94a3b8;
}
.empty-state h2 {
    font-size: 18px;
    color: #334155;
}
.empty-state p {
    font-size: 12px;
    max-width: 380px;
}
.center-error {
    padding: 15px 20px;
    background: #fef2f2;
    color: #b91c1c;
    font-size: 13px;
}
.center-error button {
    text-decoration: underline;
}
footer {
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    color: #94a3b8;
    font-size: 11px;
}
.pagination {
    display: flex;
    gap: 12px;
    align-items: center;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
@media (max-width: 760px) {
    .inbox-stats {
        gap: 8px;
    }
    .inbox-stats article {
        padding: 12px;
        gap: 8px;
    }
    .stat-icon {
        display: none;
    }
    .center-heading,
    .center-toolbar,
    .category-bar,
    footer {
        align-items: flex-start;
        flex-direction: column;
    }
    .notification-row {
        flex-wrap: wrap;
        padding: 16px;
    }
    .row-actions {
        flex-direction: row;
        align-items: center;
        margin-left: 51px;
    }
    .row-title {
        gap: 6px;
    }
    .status-tabs button {
        padding: 8px;
    }
    .center-heading p {
        line-height: 1.6;
    }
}
</style>
