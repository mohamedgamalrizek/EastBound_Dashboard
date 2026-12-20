<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import FlowIcon from '@/components/FlowIcon.vue';
import { index } from '@/routes/notifications';
import {
    useInbox,
    categoryIcon,
    relativeTime,
    type InboxItem,
} from '@/composables/useInbox';
withDefaults(defineProps<{ showAll?: boolean }>(), { showAll: true });
const { items, unread, loading, busy, error, load, mark, open } = useInbox(8);
const expanded = ref(false),
    root = ref<HTMLElement | null>(null),
    trigger = ref<HTMLButtonElement | null>(null);
onClickOutside(root, () => (expanded.value = false));
function toggle() {
    expanded.value = !expanded.value;
    if (expanded.value) void load();
}
function close() {
    expanded.value = false;
    trigger.value?.focus();
}
async function visit(item: InboxItem) {
    await open(item);
    expanded.value = false;
}
</script>
<template>
    <div ref="root" class="notification-bell" @keydown.esc.stop="close">
        <button
            ref="trigger"
            class="flow-icon-button bell-trigger"
            type="button"
            :aria-expanded="expanded"
            aria-controls="notification-popover"
            :aria-label="`Notifications, ${unread} unread`"
            @click="toggle"
        >
            <FlowIcon name="bell" /><span v-if="unread" class="bell-badge">{{
                unread > 99 ? '99+' : unread
            }}</span>
        </button>
        <section
            v-if="expanded"
            id="notification-popover"
            class="inbox-popover"
            aria-label="Notifications"
        >
            <header>
                <div>
                    <h2>Notifications <span>{{ unread }} new</span></h2>
                    <p>Your workflow, in one place</p>
                </div>
                <button
                    class="icon-action"
                    aria-label="Refresh notifications"
                    :disabled="loading"
                    @click="load"
                >
                    <FlowIcon name="refresh" />
                </button>
            </header>
            <div class="popover-toolbar">
                <span>Latest activity</span
                ><button :disabled="busy || !unread" @click="mark()">
                    Mark all as read
                </button>
            </div>
            <div v-if="error" class="inbox-error" role="alert">{{ error }}</div>
            <div class="popover-items" :aria-busy="loading">
                <p v-if="loading && !items.length" class="inbox-empty">
                    Loading notifications…
                </p>
                <div v-else-if="!items.length && !error" class="inbox-empty">
                    <FlowIcon name="bell" :size="30" /><strong
                        >You're all caught up</strong
                    ><span>Updates for your role will appear here.</span>
                </div>
                <article
                    v-for="item in items"
                    :key="item.id"
                    :class="[
                        'preview-row',
                        item.tone,
                        { unread: !item.read_at },
                    ]"
                >
                    <button
                        class="preview-link"
                        @click="visit(item)"
                        :disabled="busy"
                    >
                        <span :class="['event-icon', item.category]"
                            ><FlowIcon
                                :name="categoryIcon(item.category)" /></span
                        ><span class="preview-copy"
                            ><strong>{{ item.title }}</strong
                            ><span>{{ item.body }}</span
                            ><small
                                >{{ item.actor }} ·
                                {{ relativeTime(item.created_at) }}</small
                            ></span
                        ><span
                            v-if="!item.read_at"
                            class="unread-dot"
                            aria-label="Unread"
                        ></span>
                    </button>
                    <button
                        class="read-toggle"
                        :disabled="busy"
                        @click="mark(item, !item.read_at)"
                    >
                        {{ item.read_at ? 'Mark unread' : 'Mark read' }}
                    </button>
                </article>
            </div>
            <footer>
                <Link v-if="showAll" :href="index()" @click="expanded = false"
                    >View all notifications <span>→</span></Link
                ><small>Internal updates · refreshes every minute</small>
            </footer>
        </section>
    </div>
</template>
<style scoped>
.notification-bell {
    position: relative;
}
.bell-trigger {
    position: relative;
}
.bell-badge {
    position: absolute;
    right: -6px;
    top: -6px;
    background: #dc2626;
    color: #fff;
    border: 2px solid white;
    border-radius: 20px;
    padding: 1px 5px;
    font-size: 10px;
    font-weight: 700;
    min-width: 20px;
    text-align: center;
}
.inbox-popover {
    position: absolute;
    right: 0;
    top: calc(100% + 16px);
    width: 420px;
    max-width: calc(100vw - 24px);
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 18px 55px #0f172a26;
    z-index: 100;
    overflow: hidden;
    color: #0f172a;
}
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 20px;
}
h2 {
    font-size: 16px;
    font-weight: 750;
}
h2 span {
    font-size: 10px;
    background: #dbeafe;
    color: #1d4ed8;
    padding: 4px 7px;
    border-radius: 20px;
    margin-left: 7px;
}
header p,
footer small {
    font-size: 11px;
    color: #64748b;
    margin-top: 4px;
}
.icon-action {
    border: 0;
    background: #f8fafc;
    border-radius: 8px;
    padding: 8px;
    color: #64748b;
}
.popover-toolbar {
    display: flex;
    justify-content: space-between;
    background: #f8fafc;
    border-block: 1px solid #edf2f7;
    padding: 10px 20px;
    font-size: 11px;
    color: #64748b;
}
.popover-toolbar button {
    color: #2563eb;
    font-weight: 600;
}
.popover-items {
    max-height: 420px;
    overflow: auto;
}
.preview-row {
    border-bottom: 1px solid #edf2f7;
    padding: 12px 16px;
}
.preview-row.unread {
    background: #f8fbff;
}
.preview-link {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    text-align: left;
    width: 100%;
}
.preview-copy {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    flex: 1;
}
.preview-copy strong {
    font-size: 12px;
    font-weight: 650;
}
.preview-copy > span {
    font-size: 11px;
    color: #64748b;
    overflow-wrap: anywhere;
}
.preview-copy small {
    font-size: 10px;
    color: #94a3b8;
}
.event-icon {
    display: flex;
    padding: 9px;
    border-radius: 10px;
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
.unread-dot {
    width: 7px;
    height: 7px;
    background: #2563eb;
    border-radius: 50%;
    margin-top: 5px;
    flex-shrink: 0;
}
.read-toggle {
    font-size: 10px;
    margin: 5px 0 0 47px;
    color: #64748b;
}
.inbox-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 35px 18px;
    text-align: center;
    color: #94a3b8;
    font-size: 12px;
}
.inbox-empty strong {
    color: #334155;
}
.inbox-error {
    padding: 12px 18px;
    color: #b91c1c;
    background: #fef2f2;
    font-size: 12px;
}
footer {
    padding: 13px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    border-top: 1px solid #e2e8f0;
}
footer a {
    display: flex;
    justify-content: space-between;
    width: 100%;
    font-size: 12px;
    color: #2563eb;
    font-weight: 650;
}
button:disabled {
    opacity: 0.5;
    cursor: wait;
}
@media (max-width: 600px) {
    .inbox-popover {
        position: fixed;
        right: 12px;
        top: 70px;
        left: 12px;
        width: auto;
    }
    .popover-items {
        max-height: 60vh;
    }
}
</style>
