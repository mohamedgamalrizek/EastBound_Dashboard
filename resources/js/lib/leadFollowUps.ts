export type LeadFollowUp = {
    at: string;
    by: string;
    message: string;
    followup: {
        channel?: string | null;
        outcome?: string | null;
        next_date?: string | null;
        next_step?: string | null;
    };
};

const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export function formatFollowUpDate(value?: string | null): string {
    const day = Date.parse(value?.slice(0, 10) ?? '');
    return Number.isFinite(day) ? dateFormat.format(day) : '—';
}
