/** Copy the JSON program supplied by Inertia without cloning Vue proxies. */
export function copyTripProgram<T>(program: T[] | null | undefined): T[] {
    return JSON.parse(JSON.stringify(program ?? [])) as T[];
}
