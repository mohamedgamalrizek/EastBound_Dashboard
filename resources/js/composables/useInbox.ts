import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { feed, update, readAll } from '@/routes/notifications';

export type InboxItem = {
    id: string;
    title: string;
    body: string;
    category: string;
    tone: 'info' | 'action' | 'success' | 'warning';
    actor: string;
    created_at: string;
    read_at: string | null;
    url: string;
};
export const inboxCategories = [
    { key: 'leads', label: 'Leads', icon: 'target' },
    { key: 'sales', label: 'Sales & approvals', icon: 'file' },
    { key: 'finance', label: 'Payments & finance', icon: 'card' },
    { key: 'operations', label: 'Operations', icon: 'brief' },
    { key: 'b2b', label: 'B2B bookings', icon: 'map' },
    { key: 'access', label: 'Users & access', icon: 'lock' },
    { key: 'system', label: 'System', icon: 'settings' },
];
export const categoryIcon = (category: string) =>
    inboxCategories.find((item) => item.key === category)?.icon || 'bell';
export function relativeTime(value: string): string {
    const minutes = Math.max(
        0,
        Math.floor((Date.now() - new Date(value).getTime()) / 60000),
    );
    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 1440) return `${Math.floor(minutes / 60)}h ago`;
    if (minutes < 10080) return `${Math.floor(minutes / 1440)}d ago`;
    return new Date(value).toLocaleDateString();
}
async function request(url: string, body?: Record<string, unknown>) {
    const token = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.slice(11);
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            ...(body
                ? {
                      'Content-Type': 'application/json',
                      'X-Requested-With': 'XMLHttpRequest',
                      ...(token
                          ? { 'X-XSRF-TOKEN': decodeURIComponent(token) }
                          : {}),
                  }
                : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok)
        throw new Error(
            response.status === 404
                ? 'This notification is no longer available to your account.'
                : [401, 403, 419].includes(response.status)
                  ? 'Your access or session changed. Refresh this page to continue.'
                  : 'Unable to update notifications. Please try again.',
        );
    return response.json();
}
export function useInbox(perPage = 20) {
    const page = usePage();
    const items = ref<InboxItem[]>([]),
        unread = ref(0),
        total = ref(0);
    const current = ref(1),
        last = ref(1),
        filteredTotal = ref(0);
    const status = ref('all'),
        category = ref('');
    const loading = ref(false),
        busy = ref(false),
        error = ref(''),
        updated = ref<string | null>(null);
    let timer: ReturnType<typeof setInterval> | undefined;
    let sequence = 0,
        disposed = false;
    const filters = computed(() => ({
        status: status.value,
        category: category.value || undefined,
        page: current.value,
        per_page: perPage,
    }));
    async function load() {
        const run = ++sequence;
        loading.value = true;
        try {
            const data = await request(feed.url({ query: filters.value }));
            if (disposed || run !== sequence) return;
            items.value = data.items.data;
            unread.value = data.unread;
            total.value = data.total;
            last.value = data.items.last_page;
            filteredTotal.value = data.items.total;
            error.value = '';
            updated.value = new Date().toLocaleTimeString([], {
                hour: '2-digit',
                minute: '2-digit',
            });
            if (current.value > last.value) current.value = last.value;
        } catch (err) {
            if (disposed || run !== sequence) return;
            items.value = [];
            unread.value = 0;
            total.value = 0;
            error.value =
                err instanceof Error
                    ? err.message
                    : 'Unable to load notifications.';
        } finally {
            if (run === sequence) loading.value = false;
        }
    }
    async function mark(item?: InboxItem, read = true): Promise<boolean> {
        if (busy.value) return false;
        busy.value = true;
        try {
            await request(
                item ? update.url(item.id) : readAll.url(),
                item ? { read } : {},
            );
            window.dispatchEvent(new Event('flow:inbox-changed'));
            return true;
        } catch (err) {
            error.value =
                err instanceof Error
                    ? err.message
                    : 'Unable to update notification.';
            return false;
        } finally {
            busy.value = false;
        }
    }
    async function open(item: InboxItem) {
        // The redirect endpoint rechecks current permissions before opening the record.
        if (await mark(item)) router.visit(item.url);
    }
    function refreshVisible() {
        if (document.visibilityState === 'visible' && !loading.value)
            void load();
    }
    watch([status, category], () => {
        if (current.value !== 1) current.value = 1;
        else void load();
    });
    watch(current, () => void load());
    watch(
        () => page.url,
        () => void load(),
    );
    onMounted(() => {
        void load();
        timer = setInterval(refreshVisible, 60000);
        window.addEventListener('flow:inbox-changed', load);
        document.addEventListener('visibilitychange', refreshVisible);
    });
    onBeforeUnmount(() => {
        disposed = true;
        sequence++;
        clearInterval(timer);
        window.removeEventListener('flow:inbox-changed', load);
        document.removeEventListener('visibilitychange', refreshVisible);
    });
    return {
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
    };
}
