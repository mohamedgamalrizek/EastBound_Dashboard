export type Installment = {
    amount_cents: number;
    due: string;
    paid: boolean;
    paid_at?: string;
};
export type Service = {
    name: string;
    kind: string;
    date: string;
    end?: string;
    rooms?: string;
    status?: string;
    vendor: string;
    cost_cents: number;
    confirmation: string;
    bill_code: string;
    booked_at: string;
    installments: Installment[];
};
export type Payment = {
    label: string;
    amount_cents: number;
    due: string;
    status: string;
    confirmed_at?: string;
};
export type FinanceTrip = {
    id: number;
    name: string;
    email: string;
    phone: string;
    country: string;
    website: string;
    destination: string;
    arrival: string;
    departure: string;
    adults: number;
    children: number;
    stage: string;
    owner_name: string;
    price_cents: number;
    order_code: string;
    invoice_code: string;
    invoice_date: string | null;
    customer_code: string | null;
    program: Service[] | null;
    payments: Payment[];
    extras?: {
        id: number;
        date: string;
        description: string;
        vendor: string;
        amount_cents: number;
        receipt_name: string | null;
    }[];
};
export type Vendor = {
    id: number;
    name: string;
    type: string;
    country: string;
    contact: string;
    catalog_hotel_id?: number | null;
};
export type Transaction = {
    id: number;
    vendor_id: number;
    type: string;
    amount_cents: number;
    date: string;
    note: string;
};
export type Expense = {
    id: number;
    date: string;
    category: string;
    description: string;
    amount_cents: number;
    receipt_name: string | null;
};
export type Booking = {
    payments?: { amount_cents: number; date: string }[];
    received_cents?: number;
    remaining_cents?: number;
    id: number;
    user: { name: string };
    snapshot: { title: string };
    total_cents: number;
    cost_cents: number;
    invoice_code: string;
    pay_due: string;
    approved_at: string;
    paid_at: string | null;
};
export const money = (n: number) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format((n || 0) / 100);
export const day = (s: string | null | undefined) => s?.slice(0, 10) || '';
export const received = (t: FinanceTrip) =>
    t.payments
        .filter((p) => p.status === 'confirmed')
        .reduce((n, p) => n + p.amount_cents, 0);
export const extrasTotal = (t: FinanceTrip) =>
    (t.extras || []).reduce((n, x) => n + x.amount_cents, 0);
export const cost = (t: FinanceTrip) =>
    (t.program || [])
        .filter((l) => l.status === 'booked')
        .reduce((n, l) => n + l.cost_cents, 0) + extrasTotal(t);
export const billPaid = (l: Service) =>
    l.installments
        .filter((i) => i.paid)
        .reduce((n, i) => n + i.amount_cents, 0);
export function aging(
    items: { due: string; amount_cents: number }[],
    today: string,
): number[] {
    const buckets = [0, 0, 0, 0];
    items.forEach((i) => {
        const late = Math.floor(
            (Date.parse(today) - Date.parse(i.due)) / 86400000,
        );
        buckets[late <= 0 ? 0 : late <= 30 ? 1 : late <= 60 ? 2 : 3] +=
            i.amount_cents;
    });
    return buckets;
}
export function invoiceStatus(t: FinanceTrip, today: string): string {
    if (received(t) >= t.price_cents) return 'Paid';
    if (t.payments.some((p) => p.status !== 'confirmed' && p.due < today))
        return 'Overdue';
    return received(t) > 0 ? 'Partially paid' : 'Unpaid';
}
export function ledger(
    v: Vendor,
    trips: FinanceTrip[],
    transactions: Transaction[],
) {
    const entries: {
        date: string;
        ref: string;
        description: string;
        billed: number;
        paid: number;
        balance: number;
    }[] = [];
    const bills = trips
        .flatMap((t) => (t.program || []).map((l, index) => ({ t, l, index })))
        .filter(({ l }) => l.status === 'booked' && l.vendor === v.name);
    bills.forEach(({ t, l }) => {
        entries.push({
            date: day(l.booked_at) || day(t.invoice_date),
            ref: l.bill_code,
            description: `${l.name} · SO ${t.order_code} · ${t.name}`,
            billed: l.cost_cents,
            paid: 0,
            balance: 0,
        });
        l.installments.forEach((i, k) => {
            if (i.paid)
                entries.push({
                    date: day(i.paid_at),
                    ref: l.bill_code,
                    description: `Payment ${k + 1} for ${l.name}`,
                    billed: 0,
                    paid: i.amount_cents,
                    balance: 0,
                });
        });
    });
    trips.forEach((t) =>
        (t.extras || [])
            .filter((x) => x.vendor === v.name)
            .forEach((x) => {
                entries.push({
                    date: x.date,
                    ref: `EX-${x.id}`,
                    description: `Extra trip expense · ${x.description}`,
                    billed: x.amount_cents,
                    paid: 0,
                    balance: 0,
                });
                entries.push({
                    date: x.date,
                    ref: `EX-${x.id}`,
                    description: 'Paid on the spot',
                    billed: 0,
                    paid: x.amount_cents,
                    balance: 0,
                });
            }),
    );
    transactions
        .filter((x) => x.vendor_id === v.id)
        .forEach((x) =>
            entries.push({
                date: x.date,
                ref: `VTX-${x.id}`,
                description: `${x.type}${x.note ? ' · ' + x.note : ''}`,
                billed:
                    x.type === 'Refund received from vendor'
                        ? x.amount_cents
                        : 0,
                paid:
                    x.type === 'Refund received from vendor'
                        ? 0
                        : x.amount_cents,
                balance: 0,
            }),
        );
    entries.sort((a, b) => a.date.localeCompare(b.date) || b.billed - a.billed);
    let balance = 0;
    entries.forEach((e) => {
        balance += e.billed - e.paid;
        e.balance = balance;
    });
    return {
        entries,
        balance,
        billed: entries.reduce((n, e) => n + e.billed, 0),
        paid: entries.reduce((n, e) => n + e.paid, 0),
        bills,
        trips: new Set(bills.map((b) => b.t.id)).size,
    };
}

export const bookingPaid = (b: Booking) =>
    b.received_cents ??
    (b.payments?.length
        ? b.payments.reduce((s, p) => s + p.amount_cents, 0)
        : b.paid_at
          ? b.total_cents
          : 0);
export const bookingRemaining = (b: Booking) =>
    Math.max(0, b.total_cents - bookingPaid(b));
export const bookingPayments = (b: Booking) =>
    b.payments?.length
        ? b.payments
        : b.paid_at
          ? [{ amount_cents: b.total_cents, date: b.paid_at }]
          : [];
