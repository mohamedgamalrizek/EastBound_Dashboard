<script setup lang="ts">
import CompanyDocumentHeader from '@/components/CompanyDocumentHeader.vue';
import CompanyDocumentFooter from '@/components/CompanyDocumentFooter.vue';
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { money } from '@/lib/accounting';
import { b2bDate } from '@/lib/b2b';
import { receipt, travelerCopy } from '@/routes/b2b';
export type BookingDocumentData = {
    id: number;
    user: { name: string; email?: string; team?: string | null };
    owner?: { name: string } | null;
    snapshot: {
        title: string;
        destination?: string;
        days?: number;
        nights?: number;
        program?: string;
        included?: string;
        season?: string;
        supplements?: string[];
    };
    status: string;
    adults: number;
    children: number;
    singles?: number;
    check_in: string;
    created_at: string;
    total_cents: number;
    received_cents: number;
    remaining_cents: number;
    invoice_code: string | null;
    pay_due: string | null;
    reservation_note?: string | null;
    reservation_by?: string | null;
    reservation_at?: string | null;
    notes?: string | null;
    tailor_made?: {
        hotel: string;
        services: string[];
        budget_cents: number;
        program: string;
    } | null;
    price_lines?: { label: string; amount_cents: number }[] | null;
    travelers?:
        | {
              type: string;
              age: number | null;
              name: string;
              nationality: string;
              passport: string;
              id_number?: string;
              copy_name?: string;
          }[]
        | null;
    history?:
        | { action: string; by: string; at: string; role?: string }[]
        | null;
    payments?:
        | {
              id: string;
              date: string;
              amount_cents: number;
              method: string;
              reference: string | null;
              receipts?: { name: string }[];
          }[]
        | null;
};
const props = defineProps<{
    booking: BookingDocumentData;
    mode?: 'details' | 'letter' | 'invoice';
}>();
const page = usePage();
const can = (key: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(key);
const partner = computed(() => page.props.auth.user.role === 'b2b');
const canExport = computed(() =>
    partner.value
        ? can('partner.bookings.export')
        : can(`b2b.${String(page.props.view)}.export`),
);
const emit = defineEmits<{ close: [] }>();
const checkout = computed(() =>
    new Date(
        Date.parse(props.booking.check_in) +
            (props.booking.snapshot.nights || 0) * 86400000,
    )
        .toISOString()
        .slice(0, 10),
);
const print = () => window.print();
</script>
<template>
    <Teleport to="body"
        ><div class="booking-document-overlay" @click.self="emit('close')">
            <section
                class="booking-document flow-card"
                role="dialog"
                aria-modal="true"
                :aria-label="
                    mode === 'letter'
                        ? 'Confirmation letter'
                        : mode === 'invoice'
                          ? 'B2B invoice'
                          : 'Booking details'
                "
            >
                <div class="document-actions">
                    <b>{{
                        mode === 'letter'
                            ? 'Confirmation letter (PDF)'
                            : mode === 'invoice'
                              ? 'B2B invoice'
                              : 'Booking details'
                    }}</b
                    ><button
                        v-if="canExport"
                        class="flow-button"
                        @click="print"
                    >
                        Print / Save PDF</button
                    ><button class="flow-button" @click="emit('close')">
                        Close
                    </button>
                </div>
                <article class="flow-body">
                    <header>
                        <div>
                            <CompanyDocumentHeader />
                            <p>
                                {{
                                    mode === 'letter'
                                        ? 'Booking confirmation'
                                        : mode === 'invoice'
                                          ? 'B2B invoice'
                                          : 'Booking details'
                                }}
                            </p>
                        </div>
                        <div>
                            <b>{{
                                mode === 'invoice'
                                    ? booking.invoice_code
                                    : 'B2B-' + booking.id
                            }}</b>
                            <p>{{ booking.created_at.slice(0, 10) }}</p>
                            <p v-if="mode === 'invoice'">
                                Pay by {{ booking.pay_due }}
                            </p>
                        </div>
                    </header>
                    <h2>
                        {{ booking.snapshot.title }}
                        <small v-if="booking.tailor_made">Tailor-made</small>
                    </h2>
                    <p>
                        <b>{{ mode === 'invoice' ? 'Bill to' : 'Agency' }}:</b>
                        {{ booking.user.name }}
                    </p>
                    <table class="flow-table">
                        <tbody>
                            <tr>
                                <td>Destination</td>
                                <td>{{ booking.snapshot.destination }}</td>
                            </tr>
                            <tr>
                                <td>Check-in → Check-out</td>
                                <td>
                                    {{ booking.check_in }} → {{ checkout }} ·
                                    {{ booking.snapshot.days }} days /
                                    {{ booking.snapshot.nights }} nights
                                </td>
                            </tr>
                            <tr>
                                <td>Travelers</td>
                                <td>
                                    {{ booking.adults }} adults ·
                                    {{ booking.children }} children
                                    <span v-if="booking.singles"
                                        >· single supplement ×
                                        {{ booking.singles }}</span
                                    >
                                </td>
                            </tr>
                            <template v-if="booking.tailor_made"
                                ><tr>
                                    <td>Hotel category</td>
                                    <td>{{ booking.tailor_made.hotel }}</td>
                                </tr>
                                <tr>
                                    <td>Services</td>
                                    <td>
                                        {{
                                            booking.tailor_made.services.join(
                                                ', ',
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr v-if="mode !== 'letter'">
                                    <td>Budget per person</td>
                                    <td>
                                        {{
                                            booking.tailor_made.budget_cents
                                                ? money(
                                                      booking.tailor_made
                                                          .budget_cents,
                                                  )
                                                : '—'
                                        }}
                                    </td>
                                </tr></template
                            >
                            <tr v-if="booking.reservation_note">
                                <td>Confirmed services</td>
                                <td class="pre">
                                    {{ booking.reservation_note }}
                                </td>
                            </tr>
                            <tr v-if="booking.notes">
                                <td>Notes</td>
                                <td>{{ booking.notes }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <h3>Travelers</h3>
                    <div class="flow-scroll">
                        <table class="flow-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Type</th>
                                    <th>Name</th>
                                    <th>Nationality</th>
                                    <th>Passport</th>
                                    <th>ID</th>
                                    <th v-if="mode !== 'letter'">Copy</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(t, i) in booking.travelers || []"
                                    :key="i"
                                >
                                    <td>{{ i + 1 }}</td>
                                    <td>
                                        {{ t.type
                                        }}{{
                                            t.type === 'Child'
                                                ? ', ' + t.age + ' yrs'
                                                : ''
                                        }}
                                    </td>
                                    <td>{{ t.name }}</td>
                                    <td>{{ t.nationality }}</td>
                                    <td>{{ t.passport }}</td>
                                    <td>{{ t.id_number || '—' }}</td>
                                    <td v-if="mode !== 'letter'">
                                        <a
                                            v-if="
                                                t.copy_name &&
                                                can(
                                                    partner
                                                        ? 'partner.bookings.download_traveler'
                                                        : 'b2b.bookings.download_traveler',
                                                )
                                            "
                                            :href="
                                                travelerCopy.url({
                                                    booking: booking.id,
                                                    index: i,
                                                })
                                            "
                                            >📎 {{ t.copy_name }}</a
                                        ><span v-else>—</span>
                                    </td>
                                </tr>
                                <tr v-if="!booking.travelers?.length">
                                    <td colspan="7">
                                        No traveler details recorded.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <template v-if="mode !== 'letter'"
                        ><h3>Price</h3>
                        <table class="flow-table">
                            <tbody>
                                <tr
                                    v-for="(line, i) in booking.price_lines ||
                                    []"
                                    :key="i"
                                >
                                    <td>{{ line.label }}</td>
                                    <td class="n">
                                        {{ money(line.amount_cents) }}
                                    </td>
                                </tr>
                                <tr>
                                    <td><b>Total</b></td>
                                    <td class="n">
                                        <b>{{
                                            booking.tailor_made &&
                                            booking.status === 'Pending'
                                                ? 'To be priced'
                                                : money(booking.total_cents)
                                        }}</b>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <template v-if="booking.payments?.length"
                            ><h3>Payments received</h3>
                            <table class="flow-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Method</th>
                                        <th>Reference</th>
                                        <th>Receipt</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="p in booking.payments"
                                        :key="p.id"
                                    >
                                        <td>{{ p.date }}</td>
                                        <td>{{ p.method }}</td>
                                        <td>{{ p.reference || '—' }}</td>
                                        <td>
                                            <template
                                                v-for="(
                                                    file, attachment
                                                ) in p.receipts"
                                                :key="attachment"
                                            >
                                                <a
                                                    v-if="
                                                        can(
                                                            partner
                                                                ? 'partner.bookings.download_receipt'
                                                                : 'b2b.collections.download_receipt',
                                                        )
                                                    "
                                                    class="receipt-link"
                                                    :href="
                                                        receipt.url(
                                                            {
                                                                booking:
                                                                    booking.id,
                                                                payment: p.id,
                                                            },
                                                            {
                                                                query: {
                                                                    attachment,
                                                                },
                                                            },
                                                        )
                                                    "
                                                    >{{ file.name }}</a
                                                >
                                                <span
                                                    v-else
                                                    class="receipt-link"
                                                    >{{ file.name }}</span
                                                >
                                            </template>
                                            <span v-if="!p.receipts?.length"
                                                >—</span
                                            >
                                        </td>
                                        <td class="n">
                                            {{ money(p.amount_cents) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table></template
                        >
                        <p v-if="booking.invoice_code">
                            <b>Paid:</b> {{ money(booking.received_cents) }} ·
                            <b>Balance due:</b>
                            {{ money(booking.remaining_cents) }}
                        </p></template
                    >
                    <h3>
                        {{ booking.tailor_made ? 'Program wanted' : 'Program' }}
                    </h3>
                    <p class="pre">
                        {{
                            booking.snapshot.program ||
                            booking.tailor_made?.program ||
                            'As per program'
                        }}
                    </p>
                    <template v-if="mode === 'letter'"
                        ><p>
                            Confirmed by {{ booking.reservation_by }} ·
                            {{ booking.reservation_at?.slice(0, 10) }}
                        </p>
                        <p>
                            We look forward to welcoming your travelers.
                        </p></template
                    ><template v-else-if="mode !== 'invoice'"
                        ><h3>History — who did what</h3>
                        <table class="flow-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Who</th>
                                    <th>What</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(h, i) in booking.history || []"
                                    :key="i"
                                >
                                    <td>{{ b2bDate(h.at) }}</td>
                                    <td>
                                        {{ h.by
                                        }}<small
                                            v-if="h.role"
                                            class="receipt-link"
                                            >{{
                                                (
                                                    page.props.flow as {
                                                        roles: Record<
                                                            string,
                                                            string
                                                        >;
                                                    }
                                                ).roles[h.role] || h.role
                                            }}</small
                                        >
                                    </td>
                                    <td>
                                        {{
                                            (
                                                {
                                                    approve:
                                                        'Approved the price and sent to Reservation',
                                                    reject: 'Rejected the request',
                                                    assign: 'Assigned a sales owner',
                                                    confirm:
                                                        'Checked availability and confirmed',
                                                    unavailable:
                                                        'Marked not available',
                                                    payment:
                                                        'Recorded a payment',
                                                } as Record<string, string>
                                            )[h.action] || h.action
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table></template
                    >
                    <slot name="after" />
                    <CompanyDocumentFooter />
                </article>
            </section></div
    ></Teleport>
</template>
<style>
.booking-document .receipt-link {
    display: block;
}
.booking-document-overlay {
    position: fixed;
    inset: 0;
    z-index: 100;
    background: var(--flow-backdrop);
    display: grid;
    place-items: center;
    padding: 24px;
}
.booking-document {
    width: min(1000px, 100%);
    max-height: 92vh;
    overflow: auto;
    background: white;
    color: #1f2433;
}
.booking-document .flow-body {
    padding: 18px 20px;
}
.booking-document .flow-table {
    width: 100%;
    border-collapse: collapse;
}
.booking-document th,
.booking-document td {
    padding: 8px 10px;
    border-bottom: 1px solid #eef0f3;
    text-align: start;
}
.booking-document .document-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 16px;
    border-bottom: 1px solid #eef0f3;
}
.document-actions b {
    flex: 1;
}
.booking-document header {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    border-bottom: 3px solid #a3161e;
    padding-bottom: 16px;
    margin-bottom: 18px;
}
.booking-document h1 {
    font-size: 24px;
    font-weight: 700;
}
.booking-document h3 {
    font-weight: 600;
    margin: 18px 0 8px;
}
.booking-document .pre {
    white-space: pre-line;
}
.booking-document .n {
    text-align: right;
}
@media print {
    body > * {
        display: none !important;
    }
    body > .booking-document-overlay {
        display: block !important;
        position: static;
        padding: 0;
        background: white;
    }
    .booking-document {
        max-height: none;
        overflow: visible;
        width: 100%;
        border: 0;
        box-shadow: none;
    }
    .booking-document .document-actions {
        display: none !important;
    }
    .booking-document th,
    .booking-document td {
        font-size: 10px;
    }
    .booking-document tr {
        break-inside: avoid;
    }
    .booking-document .flow-scroll {
        overflow: visible;
    }
}
</style>
