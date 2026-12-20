<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';
import { update } from '@/routes/trips';

type Service = {
    kind: string;
    name: string;
    city: string;
    date: string;
    end: string;
    rooms: string;
    room_list?: { category: string; type: string }[];
    pax: number;
    status?: string;
    vendor?: string;
    cost_cents?: number;
    confirmation?: string;
    due?: string;
    installments?: { due: string; paid: boolean }[];
};
const props = defineProps<{
    trip: {
        id: number;
        stage: string;
        order_code: string | null;
        program: Service[] | null;
        price_cents: number;
        client_paid_in_full: boolean;
        confirmation_ready: boolean;
        payments: { status: string; amount_cents: number }[] | null;
    };
    permissions: string[];
    vendors: string[];
    partners: string[];
    hotels: { name: string; city: string }[];
    activities: { name: string }[];
    bookedCostsCents: number;
}>();
const emit = defineEmits<{ confirmation: [] }>();
const can = (ability: string) => props.permissions.includes(ability);
const seeCost = computed(() => can('seeCost'));
const canBook = computed(
    () =>
        props.trip.stage === 'sales_order' &&
        seeCost.value &&
        can('trips.reservations.book'),
);
const partners = computed(() =>
    props.partners.filter((name) => !props.vendors.includes(name)),
);
const vendorNames = computed(
    () => new Set([...props.vendors, ...partners.value]),
);
const customVendor = '__custom_vendor__';
const selectedVendors = reactive<Record<number, string>>({});

watch(
    () => props.trip.program,
    (program) => {
        program?.forEach((line, index) => {
            selectedVendors[index] ??=
                line.vendor ||
                (vendorNames.value.has(line.name) ? line.name : '');
        });
    },
    { immediate: true },
);

const booking = useForm({
    action: 'book',
    line: -1,
    vendor: '',
    cost_cents: 0,
    confirmation: '',
    due: '',
});
const bookingFormId = (index: number) =>
    `book-trip-${props.trip.id}-service-${index}`;
function book(index: number, event: Event) {
    if (booking.processing) return;

    const fields = new FormData(event.currentTarget as HTMLFormElement);
    booking.line = index;
    booking.vendor = String(
        fields.get('custom_vendor') ?? fields.get('vendor') ?? '',
    );
    booking.cost_cents = Math.round(Number(fields.get('cost')) * 100);
    booking.confirmation = String(fields.get('confirmation') ?? '');
    booking.due = String(fields.get('due') ?? '');
    booking.post(update.url(props.trip.id), { preserveScroll: true });
}

const shortDate = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    timeZone: 'UTC',
});
const fullDate = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
function date(value: string | undefined, format = shortDate): string {
    const timestamp = Date.parse(value ?? '');
    return Number.isFinite(timestamp) ? format.format(timestamp) : '—';
}
const currency = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});
const money = (cents: number) => currency.format(cents / 100);
const roomTypes: Record<string, string> = {
    SGL: 'Single',
    DBL: 'Double',
    TWN: 'Twin',
    TRP: 'Triple',
};
function rooms(line: Service): string {
    if (!line.room_list?.length) return line.rooms || '—';

    const groups = new Map<string, number>();
    for (const room of line.room_list) {
        const description = `${room.category || '—'} ${roomTypes[room.type] ?? room.type}`;
        groups.set(description, (groups.get(description) ?? 0) + 1);
    }
    return Array.from(
        groups,
        ([description, count]) => `${count}× ${description}`,
    ).join(', ');
}

const rows = computed(() => {
    const services = (props.trip.program ?? []).map((line, index) => {
        const hotel = line.kind === 'hotel';
        const dates = hotel
            ? `${date(line.date)} → ${date(line.end)}`
            : date(line.date);
        const custom = hotel
            ? !props.hotels.some(
                  (item) => item.name === line.name && item.city === line.city,
              )
            : !props.activities.some((item) => item.name === line.name);

        return {
            line,
            index,
            dates,
            custom,
            detail: hotel ? rooms(line) : `${line.pax} pax`,
        };
    });

    // Keep the service index from the trip program for booking actions.
    return [
        ...services.filter(({ line }) => line.kind === 'hotel'),
        ...services.filter(({ line }) => line.kind !== 'hotel'),
    ];
});
const profit = computed(() => props.trip.price_cents - props.bookedCostsCents);
const margin = computed(() =>
    props.trip.price_cents ? (profit.value / props.trip.price_cents) * 100 : 0,
);
const confirmationMissing = computed(() => {
    const pending = rows.value.filter(
        ({ line }) => line.status !== 'booked',
    ).length;
    const messages = [];
    if (!props.trip.client_paid_in_full) {
        if (can('seePlan')) {
            const received = (props.trip.payments ?? [])
                .filter((payment) => payment.status === 'confirmed')
                .reduce((total, payment) => total + payment.amount_cents, 0);
            const outstanding = Math.max(0, props.trip.price_cents - received);
            const waiting = props.trip.payments?.some(
                (payment) => payment.status === 'uploaded',
            );
            const message =
                outstanding > 0
                    ? `the client still has to pay ${money(outstanding)}`
                    : 'Accounting still has to confirm the remaining payments';
            messages.push(
                waiting && outstanding > 0
                    ? `${message} (or Accounting has to confirm an uploaded payment)`
                    : message,
            );
        } else {
            messages.push('customer payments still need to be settled');
        }
    }
    if (pending)
        messages.push(
            `Reservation still has to book ${pending} service${pending === 1 ? '' : 's'}`,
        );
    if (!rows.value.length)
        messages.push('no services have been added to the trip');
    return messages.join(' · ');
});
</script>

<template>
    <section class="flow-card reservation-card no-print">
        <h2>
            5. Reservation &amp; costing
            <span class="hint"
                >Reservation, Accounting &amp; GM — costs are entered after the
                Sales Order</span
            >
        </h2>
        <div v-if="!trip.order_code || !seeCost" class="flow-body">
            <div class="reservation-lock">
                <FlowIcon name="lock" />
                <div>
                    {{
                        !trip.order_code
                            ? 'Opens automatically once Accounting confirms the down payment and the Sales Order is created. It then appears in the Reservations Queue.'
                            : 'Vendors, net costs and margin are visible to Reservation, Accounting and the GM only. You can follow the booking status below.'
                    }}
                </div>
            </div>
        </div>
        <template v-if="trip.order_code">
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <template v-if="seeCost">
                                <th>Vendor</th>
                                <th class="reservation-number">
                                    Net cost (we pay)
                                </th>
                                <th>Confirmation no.</th>
                                <th>Pay vendor by</th>
                            </template>
                            <template v-else>
                                <th>Dates</th>
                                <th>Confirmation</th>
                            </template>
                            <th>Status</th>
                            <th v-if="seeCost"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="{
                                line,
                                index,
                                dates,
                                custom,
                                detail,
                            } in rows"
                            :key="index"
                        >
                            <td>
                                <b>{{ line.name }}</b>
                                <template v-if="seeCost">
                                    <span
                                        v-if="custom"
                                        class="sales-badge stage-purple"
                                        title="Added by sales — not in the catalog"
                                        >Custom</span
                                    >
                                    <div class="flow-muted">
                                        {{ dates }} · {{ detail }}
                                    </div>
                                </template>
                            </td>
                            <template
                                v-if="
                                    seeCost &&
                                    canBook &&
                                    line.status !== 'booked'
                                "
                            >
                                <td>
                                    <select
                                        v-model="selectedVendors[index]"
                                        :form="bookingFormId(index)"
                                        name="vendor"
                                        aria-label="Vendor"
                                        class="reservation-vendor"
                                        required
                                    >
                                        <option value="">Choose vendor…</option>
                                        <optgroup label="Vendors">
                                            <option
                                                v-if="
                                                    line.vendor &&
                                                    !vendorNames.has(
                                                        line.vendor,
                                                    )
                                                "
                                                :value="line.vendor"
                                            >
                                                {{ line.vendor }}
                                            </option>
                                            <option
                                                v-for="vendor in vendors"
                                                :key="vendor"
                                                :value="vendor"
                                            >
                                                {{ vendor }}
                                            </option>
                                        </optgroup>
                                        <optgroup
                                            v-if="partners.length"
                                            label="Partner companies (B2B)"
                                        >
                                            <option
                                                v-for="partner in partners"
                                                :key="partner"
                                                :value="partner"
                                            >
                                                {{ partner }}
                                            </option>
                                        </optgroup>
                                        <option :value="customVendor">
                                            Other vendor…
                                        </option>
                                    </select>
                                    <div
                                        class="flow-muted reservation-vendor-help"
                                    >
                                        The hotel itself, or another company
                                        that books it for us
                                    </div>
                                    <input
                                        v-if="
                                            selectedVendors[index] ===
                                            customVendor
                                        "
                                        :form="bookingFormId(index)"
                                        name="custom_vendor"
                                        aria-label="New vendor name"
                                        placeholder="Vendor name"
                                        class="reservation-vendor"
                                        maxlength="255"
                                        required
                                    />
                                </td>
                                <td>
                                    <input
                                        :form="bookingFormId(index)"
                                        name="cost"
                                        aria-label="Net cost (USD)"
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        :value="(line.cost_cents || 0) / 100"
                                        placeholder="0"
                                        class="reservation-cost"
                                        required
                                    />
                                </td>
                                <td>
                                    <input
                                        :form="bookingFormId(index)"
                                        name="confirmation"
                                        aria-label="Confirmation number"
                                        :value="line.confirmation"
                                        placeholder="Hotel conf. no."
                                        maxlength="255"
                                        class="reservation-confirmation"
                                        required
                                    />
                                </td>
                                <td>
                                    <input
                                        :form="bookingFormId(index)"
                                        name="due"
                                        aria-label="Pay vendor by"
                                        type="date"
                                        :value="line.due"
                                        class="reservation-date"
                                        required
                                    />
                                </td>
                                <td>
                                    <span class="sales-badge stage-amber"
                                        >Pending</span
                                    >
                                </td>
                                <td>
                                    <form
                                        :id="bookingFormId(index)"
                                        @submit.prevent="book(index, $event)"
                                    >
                                        <button
                                            type="submit"
                                            class="flow-button reservation-button reservation-book"
                                            :disabled="booking.processing"
                                        >
                                            Mark booked
                                        </button>
                                        <template v-if="booking.line === index">
                                            <p
                                                v-for="(
                                                    error, key
                                                ) in booking.errors"
                                                :key="key"
                                                class="flow-error"
                                                role="alert"
                                            >
                                                {{ error }}
                                            </p>
                                        </template>
                                    </form>
                                </td>
                            </template>
                            <template v-else>
                                <template v-if="seeCost">
                                    <td>{{ line.vendor || '—' }}</td>
                                    <td class="reservation-number">
                                        <b>{{
                                            line.status === 'booked'
                                                ? money(line.cost_cents ?? 0)
                                                : '—'
                                        }}</b>
                                    </td>
                                </template>
                                <td v-else class="reservation-small">
                                    {{ dates }}
                                </td>
                                <td class="reservation-small">
                                    {{ line.confirmation || '—' }}
                                </td>
                                <td v-if="seeCost" class="reservation-small">
                                    {{
                                        date(
                                            line.due ||
                                                line.installments?.[0]?.due,
                                            fullDate,
                                        )
                                    }}
                                </td>
                                <td>
                                    <span
                                        class="sales-badge"
                                        :class="
                                            line.status === 'booked'
                                                ? 'stage-green'
                                                : 'stage-amber'
                                        "
                                        >{{
                                            line.status === 'booked'
                                                ? 'Booked'
                                                : 'Pending'
                                        }}</span
                                    >
                                </td>
                                <td v-if="seeCost"></td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flow-body reservation-letter reservation-small">
                <div v-if="trip.confirmation_ready">
                    <b>Paid in full and every service is booked.</b> Send the
                    client the confirmation letter with the hotels, confirmation
                    numbers, travelers and itinerary.
                </div>
                <div v-else class="flow-muted">
                    Confirmation letter — ready when the client has paid
                    everything and every service is booked. Still missing:
                    {{ confirmationMissing }}.
                </div>
                <button
                    v-if="
                        trip.confirmation_ready && can('trips.confirmed.export')
                    "
                    class="flow-button primary reservation-button"
                    @click="emit('confirmation')"
                >
                    Confirmation letter (PDF)
                </button>
            </div>
            <div v-if="seeCost" class="reservation-total">
                <div class="reservation-small">
                    Trip price <b>{{ money(trip.price_cents) }}</b> − costs
                    booked so far <b>{{ money(bookedCostsCents) }}</b> =
                    <b>{{ money(profit) }}</b> profit
                </div>
                <div v-if="bookedCostsCents && trip.price_cents">
                    <span
                        class="sales-badge"
                        :class="margin < 15 ? 'stage-red' : 'stage-green'"
                        >Margin {{ margin.toFixed(1) }}%</span
                    >
                    <span v-if="margin < 15" class="reservation-warning">
                        Below 15% — flagged to GM</span
                    >
                </div>
                <span v-else class="flow-muted"
                    >Margin appears after the first booking</span
                >
            </div>
        </template>
    </section>
</template>

<style scoped>
.reservation-card {
    overflow: visible;
}
.reservation-card h2 {
    flex-wrap: wrap;
    font-weight: 700;
}
.reservation-card .flow-table th,
.reservation-card .flow-table .reservation-number {
    white-space: nowrap;
}
.reservation-card .flow-table .reservation-number {
    text-align: right;
}
.reservation-card .flow-table td {
    vertical-align: middle;
}
.reservation-small {
    font-size: 12px;
}
.reservation-card .reservation-vendor,
.reservation-card .reservation-cost,
.reservation-card .reservation-confirmation {
    padding: 7px 9px;
    line-height: 1.5;
}
.reservation-card .reservation-vendor {
    min-width: 170px;
    max-width: 220px;
}
.reservation-vendor-help {
    margin-top: 2px;
}
.reservation-card .reservation-cost {
    width: 100px;
    text-align: right;
}
.reservation-card .reservation-confirmation {
    width: 130px;
}
.reservation-confirmation::placeholder {
    color: #757575;
}
.reservation-card .reservation-date {
    width: 150px;
    padding-inline: 9px;
}
.reservation-card .reservation-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.reservation-card .reservation-book {
    border-color: transparent;
    background: #16a34a;
    color: #fff;
}
.reservation-card .sales-badge {
    border-radius: 999px;
    text-transform: uppercase;
    white-space: nowrap;
}
.reservation-letter,
.reservation-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
}
.reservation-letter {
    gap: 10px;
    border-top: 1px solid #e8eaef;
}
.reservation-total {
    gap: 12px;
    padding: 14px 20px;
    background: #fafbfc;
    border-top: 1px solid #eef0f3;
    border-radius: 0 0 12px 12px;
}
.reservation-warning {
    color: #b91c1c;
    font-size: 11px;
    font-weight: 600;
}
.reservation-lock {
    display: flex;
    gap: 12px;
    padding: 14px 16px;
    border: 1px dashed #cbd0d8;
    border-radius: 10px;
    background: #fafafa;
    color: #4b5563;
    font-size: 13px;
}
.reservation-lock svg {
    flex: none;
    margin-top: 2px;
    color: #9f1820;
}
</style>
