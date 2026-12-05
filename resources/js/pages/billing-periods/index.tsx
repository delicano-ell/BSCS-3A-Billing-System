import CreatePeriodDialog from '@/components/billing-periods/create-period-dialog';
import ScrollableTable from '@/components/scrollable-table';
import { Button } from '@/components/ui/button';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, Clock3, FileText, Plus, Search, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type Period = {
    id: number;
    period_start: string;
    period_end: string;
    due_date: string;
    cycle_duration_days: number;
    bills_count: number;
};
type PageLink = { url: string | null; label: string; active: boolean };
type PeriodStatus = 'all' | 'with_bills' | 'empty';
type Stats = {
    totalPeriods: number;
    totalLinkedBills: number;
    withBillsCount: number;
    emptyCount: number;
    latestDueDate: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Billing Periods', href: '/billing-periods' }];
const formatDate = (date: string) =>
    new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).format(new Date(`${date}T00:00:00`));

export default function Index({
    periods,
    search: initialSearch,
    status,
    stats,
    showCreateDialog = false,
}: {
    periods: { data: Period[]; links: PageLink[]; from: number | null; to: number | null; total: number };
    search: string;
    status: PeriodStatus;
    stats: Stats;
    showCreateDialog?: boolean;
}) {
    const [search, setSearch] = useState(initialSearch);
    const { isAdmin } = useRole();

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/billing-periods', { search, status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const changeStatus = (nextStatus: PeriodStatus) => {
        router.get('/billing-periods', { search, status: nextStatus }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const clearSearch = () => {
        setSearch('');
        router.get('/billing-periods', { status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const filters: { value: PeriodStatus; label: string; count: number }[] = [
        { value: 'all', label: 'All', count: stats.totalPeriods },
        { value: 'with_bills', label: 'With Bills', count: stats.withBillsCount },
        { value: 'empty', label: 'Empty', count: stats.emptyCount },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={showCreateDialog ? 'Create billing period' : 'Billing periods'} />

            <main className="w-0 min-w-full space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Billing Periods</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Manage billing cycles, track linked bills, and review payment deadlines.</p>
                    </div>
                    {isAdmin ? (
                        <Button asChild>
                            <Link href="/billing-periods/create">
                                <Plus aria-hidden="true" />
                                Create billing period
                            </Link>
                        </Button>
                    ) : (
                        <p className="text-muted-foreground text-sm">Ask an admin to create a billing period.</p>
                    )}
                </div>

                <section aria-label="Billing period summary" className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Total Billing Periods</p>
                            <span className="rounded-md bg-blue-500/10 p-2 text-blue-400">
                                <CalendarDays aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{stats.totalPeriods}</p>
                        <p className="text-muted-foreground mt-1 text-xs">Active and closed billing cycles</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Total Linked Bills</p>
                            <span className="rounded-md bg-emerald-500/10 p-2 text-emerald-400">
                                <FileText aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{stats.totalLinkedBills}</p>
                        <p className="text-muted-foreground mt-1 text-xs">Across all billing cycles</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Latest Due Date</p>
                            <span className="rounded-md bg-amber-500/10 p-2 text-amber-400">
                                <Clock3 aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{stats.latestDueDate ? formatDate(stats.latestDueDate) : '—'}</p>
                        <p className="text-muted-foreground mt-1 text-xs">Latest scheduled payment deadline</p>
                    </div>
                </section>

                <section aria-label="Billing periods list" className="bg-card overflow-hidden rounded-xl border">
                    <div className="flex flex-col gap-3 border-b p-4 xl:flex-row xl:items-center xl:justify-between">
                        <form onSubmit={submitSearch} className="relative w-full max-w-md">
                            <Search aria-hidden="true" className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search start date, end date, or due date..."
                                aria-label="Search billing periods"
                                className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 w-full rounded-md border py-1 pr-9 pl-9 text-sm shadow-xs outline-none focus-visible:ring-2"
                            />
                            {search && (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    aria-label="Clear search"
                                    className="text-muted-foreground hover:text-foreground absolute top-1/2 right-3 -translate-y-1/2"
                                >
                                    <X aria-hidden="true" className="size-4" />
                                </button>
                            )}
                            <button type="submit" className="sr-only">
                                Search billing periods
                            </button>
                        </form>

                        <div role="group" aria-label="Filter billing periods" className="flex flex-wrap items-center gap-1">
                            {filters.map((filter) => (
                                <button
                                    key={filter.value}
                                    type="button"
                                    onClick={() => changeStatus(filter.value)}
                                    aria-pressed={status === filter.value}
                                    className={`inline-flex items-center gap-2 rounded-md px-3 py-2 text-xs font-medium transition-colors ${
                                        status === filter.value ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60'
                                    }`}
                                >
                                    {filter.label}
                                    <span className="text-[10px] tabular-nums">{filter.count}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    <ScrollableTable>
                        <table className="w-full min-w-[760px] text-sm">
                            <thead className="bg-muted/40 text-muted-foreground text-left text-[11px] tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-3">Start Date</th>
                                    <th className="px-4 py-3">End Date</th>
                                    <th className="px-4 py-3">Due Date</th>
                                    <th className="px-4 py-3">Cycle Duration</th>
                                    <th className="px-4 py-3 text-right">Bills</th>
                                </tr>
                            </thead>
                            <tbody>
                                {periods.data.map((period) => (
                                    <tr key={period.id} className="border-t">
                                        <td className="px-4 py-4 font-medium">{formatDate(period.period_start)}</td>
                                        <td className="text-muted-foreground px-4 py-4">{formatDate(period.period_end)}</td>
                                        <td className="px-4 py-4">{formatDate(period.due_date)}</td>
                                        <td className="text-muted-foreground px-4 py-4">
                                            {period.cycle_duration_days} {period.cycle_duration_days === 1 ? 'day' : 'days'}
                                        </td>
                                        <td className="px-4 py-4 text-right">
                                            <span className="bg-muted inline-flex min-w-8 justify-center rounded-full px-2.5 py-1 text-xs font-medium tabular-nums">
                                                {period.bills_count}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                                {periods.data.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-4 py-10 text-center">
                                            {search || status !== 'all'
                                                ? 'No billing periods match your search or filter.'
                                                : 'No billing periods yet.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </ScrollableTable>

                    <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-xs">
                        <p>
                            Showing {periods.to ?? 0} of {periods.total} billing periods
                        </p>
                        <nav aria-label="Billing period pages" className="flex flex-wrap gap-1">
                            {periods.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        preserveScroll
                                        className={`rounded-md border px-3 py-1.5 text-xs ${
                                            link.active ? 'bg-muted text-foreground' : 'hover:bg-muted/60'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ) : (
                                    <span
                                        key={index}
                                        aria-disabled="true"
                                        className="text-muted-foreground/60 rounded-md border px-3 py-1.5 text-xs"
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ),
                            )}
                        </nav>
                    </div>
                </section>
            </main>
            <CreatePeriodDialog open={showCreateDialog} search={initialSearch} status={status} />
        </AppLayout>
    );
}
