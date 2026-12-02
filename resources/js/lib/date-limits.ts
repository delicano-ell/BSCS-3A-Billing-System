function formatLocalDate(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function dateWithYearOffset(date: Date, years: number): string {
    const result = new Date(date);
    const month = result.getMonth();
    result.setFullYear(result.getFullYear() + years);
    if (result.getMonth() !== month) {
        result.setDate(0);
    }

    return formatLocalDate(result);
}

export function dateRangeAroundToday(pastYears: number, futureYears: number): { min: string; max: string } {
    const today = new Date();

    return {
        min: dateWithYearOffset(today, -pastYears),
        max: dateWithYearOffset(today, futureYears),
    };
}

export function dateRangeFromTodayThroughNextMonth(): { min: string; max: string } {
    const today = new Date();
    const endOfNextMonth = new Date(today.getFullYear(), today.getMonth() + 2, 0);

    return {
        min: formatLocalDate(today),
        max: formatLocalDate(endOfNextMonth),
    };
}
