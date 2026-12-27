import { dateAfter } from '@/lib/tripProgram';

export const b2bDate = (value?: string | null, short = false) => {
    const day = Date.parse(value?.slice(0, 10) ?? '');
    return Number.isFinite(day)
        ? new Intl.DateTimeFormat('en-GB', {
              day: '2-digit',
              month: 'short',
              ...(short ? {} : { year: 'numeric' }),
              timeZone: 'UTC',
          }).format(day)
        : '—';
};

export const daysUntil = (date: string, today: string) =>
    Math.round(
        (Date.parse(date.slice(0, 10)) - Date.parse(today)) / 86_400_000,
    );

export const defaultPaymentDeadline = (checkIn: string, today: string) =>
    checkIn > dateAfter(today, 21)
        ? dateAfter(checkIn, -14)
        : dateAfter(today, 7);

export const seasonTone: Record<string, string> = {
    Low: 'green',
    Shoulder: 'blue',
    High: 'amber',
    Peak: 'red',
};

export function bookingWorkflowLabel(booking: {
    status: string;
    paid_at: string | null;
    received_cents: number;
}): string {
    if (booking.status === 'Pending') return 'New request';
    if (booking.status === 'Reservation') return 'With Reservation';
    if (booking.status === 'Rejected') return 'Rejected';
    if (booking.paid_at) return 'Paid';
    return booking.received_cents ? 'Part paid' : 'Awaiting payment';
}
