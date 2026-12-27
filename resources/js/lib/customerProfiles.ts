export type PaymentTiming = {
    on_time: number;
    dated_payments: number;
    late_payments: number;
    average_late_days: number;
};

export type CustomerSummary = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    country: string | null;
    language: string | null;
    code: string | null;
    trip_count: number;
    total_paid_cents: number;
    last_arrival: string | null;
    last_interest: string | null;
    owners: string[];
    timing: PaymentTiming | null;
};

export type CustomerTrip = {
    id: number;
    order_code: string | null;
    interest: string | null;
    destination: string | null;
    arrival: string | null;
    stage: string;
    owner: string | null;
};

export type ConfirmedCustomerTrip = CustomerTrip & {
    departure: string | null;
    adults: number;
    children: number;
    price_cents: number;
    paid_cents: number;
    closed_on: string | null;
};

export type CustomerPayment = {
    order_code: string;
    label: string | null;
    amount_cents: number;
    due: string | null;
    paid_on: string | null;
    days_late: number | null;
};

const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export function customerDate(value: string | null): string {
    const day = Date.parse(value?.slice(0, 10) ?? '');
    return Number.isFinite(day) ? dateFormat.format(day) : '—';
}
