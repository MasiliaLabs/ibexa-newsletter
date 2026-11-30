/** The height of each bar of a chart, in percent of the tallest (nothing: a flat chart, not a division by zero). */
export function barHeights(values: readonly number[]): number[] {
    const max = Math.max(0, ...values);

    return values.map((value) => (max === 0 ? 0 : Math.round((value * 100) / max)));
}

/** A rate as text: "37.5 %", without a trailing ".0". */
export function percent(rate: number): string {
    return `${Number.isInteger(rate) ? rate.toFixed(0) : rate.toFixed(1)} %`;
}

/** The address of the CSV of a campaign's numbers. */
export function statsCsvUrl(base: string, id: number): string {
    return `${base}/campaigns/${id}/stats.csv`;
}

/** The ranges of days a list's growth can be looked at. */
export const GROWTH_RANGES = [7, 30, 90, 365] as const;
