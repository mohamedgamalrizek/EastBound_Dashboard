/** Copy the JSON program supplied by Inertia without cloning Vue proxies. */
export function copyTripProgram<T>(program: T[] | null | undefined): T[] {
    return JSON.parse(JSON.stringify(program ?? [])) as T[];
}

const millisecondsPerDay = 86400000;

export function nightsBetween(
    arrival: string | null,
    departure: string | null,
): number {
    return (
        (Date.parse(departure ?? '') - Date.parse(arrival ?? '')) /
        millisecondsPerDay
    );
}

export function dateAfter(date: string | null, days: number): string {
    const timestamp = Date.parse(date ?? '') + days * millisecondsPerDay;
    return Number.isFinite(timestamp)
        ? new Date(timestamp).toISOString().slice(0, 10)
        : '';
}
