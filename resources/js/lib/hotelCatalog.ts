export type RoomType = { name: string; capacity: number };
export type RatePeriod = {
    room: string;
    season: string | null;
    ranges: { from: string | null; to: string | null }[];
    rates: Record<string, number | null>;
};
export type Supplement = {
    name: string;
    year?: number | null;
    basis?: keyof typeof supplementBasis | null;
    date?: string | null;
    cost_cents?: number | null;
};
export type Hotel = {
    id: number;
    name: string;
    city: string;
    country: string;
    category: string;
    children_policy: string | null;
    room_categories: string[];
    room_types: RoomType[];
    rate_periods: RatePeriod[];
    supplements: Supplement[];
    usage_count?: number;
    vendor_id?: number | null;
};
export type ActivityRate = {
    id: number;
    city: string;
    name: string;
    cost_cents: number;
};
export const supplementBasis = {
    pp: 'per person',
    pp_night: 'per person / night',
    room_night: 'per room / night',
    night: 'per night',
};
export function pastPeriod(period: RatePeriod, today: string): boolean {
    return (
        period.ranges.length > 0 &&
        period.ranges.every(({ from, to }) => !!from && !!to && to < today)
    );
}
export function rateGaps(hotel: Hotel, today: string): number {
    return hotel.room_categories.reduce((total, room) => {
        const active = hotel.rate_periods.filter(
            (period) => period.room === room && !pastPeriod(period, today),
        );
        return (
            total +
            (active.length
                ? active.filter(
                      (period) =>
                          !hotel.room_types.some(
                              ({ name }) => (period.rates[name] ?? 0) > 0,
                          ) ||
                          period.ranges.some(({ from, to }) => !from || !to),
                  ).length
                : 1)
        );
    }, 0);
}
export function dollars(cents: number): string {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: cents % 100 ? 2 : 0,
    }).format(cents / 100);
}
export function inputCents(event: Event): number | null {
    const value = (event.target as HTMLInputElement).valueAsNumber;
    return Number.isFinite(value) ? Math.round(value * 100) : null;
}
