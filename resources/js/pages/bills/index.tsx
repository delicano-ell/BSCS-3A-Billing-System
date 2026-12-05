import CreateBillDialog from '@/components/bills/create-bill-dialog';
import ScrollableTable from '@/components/scrollable-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, CircleDollarSign, Clock3, Eye, Plus, Printer, Search, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type BillRow = {
    id: number;
    customer_name: string;
    meter_number: string;
    period: string;
    due_date: string;
    total: string;
    paid: string;
    balance: string;
    status: string;
    is_disconnected: boolean;
    receipt_payment_id: number | null;
};
type PageLink = { url: string | null; label: string; active: boolean };
type BillStatus = 'all' | 'paid' | 'unpaid' | 'overdue';
type Stats = {
    totalBilled: string;
    totalCollected: string;
    outstandingBalance: string;
    collectionRate: string;
    totalCount: number;
    paidCount: number;
    unpaidCount: number;
    overdueCount: number;
};
type CreateForm = {
    periods: { id: number; period_start: string; period_end: string; label: string }[];
    readings: { id: number; reading_date: string; label: string }[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bills', href: '/bills' }];
const currency = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 });
const formatCurrency = (amount: string) => currency.format(Number(amount));

const statusClass = (status: string) => {
    switch (status) {
        case 'Paid':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400';
        case 'Overdue':
            return 'border-red-500/30 bg-red-500/10 text-red-400';
        case 'Partially Paid':
            return 'border-amber-500/30 bg-amber-500/10 text-amber-400';
        default:
            return 'border-slate-500/30 bg-slate-500/10 text-slate-300';
    }
};

export default function Index({
    bills,
    search: initialSearch,
    status,
    stats,
    createForm,
    showCreateDialog = false,
}: {
    bills: { data: BillRow[]; links: PageLink[] };
    search: string;
    status: BillStatus;
    stats: Stats;
    createForm?: CreateForm;
    showCreateDialog?: boolean;
}) {
    const [search, setSearch] = useState(initialSearch);
    const getInitials = useInitials();

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/bills', { search, status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const changeStatus = (nextStatus: BillStatus) => {
        router.get('/bills', { search, status: nextStatus }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const clearSearch = () => {
        setSearch('');
        router.get('/bills', { status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const exportParams = new URLSearchParams({ status });
    if (initialSearch) {
        exportParams.set('search', initialSearch);
    }

    const filters: { value: BillStatus; label: string; count: number }[] = [
        { value: 'all', label: 'All', count: stats.totalCount },
        { value: 'paid', label: 'Paid', count: stats.paidCount },
        { value: 'unpaid', label: 'Unpaid', count: stats.unpaidCount },
        { value: 'overdue', label: 'Overdue', count: stats.overdueCount },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={showCreateDialog ? 'Create Bill' : 'Bills'} />

            <main className="w-0 min-w-full space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Bills</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage customer invoices, track payment collections, and generate new billing cycles.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild>
                            <Link href="/bills/create">
                                <Plus aria-hidden="true" />
                                Create bill
                            </Link>
                        </Button>
                    </div>
                </div>

                <section aria-label="Bill summary" className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Total Billed Amount</p>
                            <span className="rounded-md bg-blue-500/10 p-2 text-blue-400">
                                <CircleDollarSign aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{formatCurrency(stats.totalBilled)}</p>
                        <p className="text-muted-foreground mt-1 text-xs">Across {stats.totalCount} generated bills</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Total Collected</p>
                            <span className="rounded-md bg-emerald-500/10 p-2 text-emerald-400">
                                <CheckCircle2 aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{formatCurrency(stats.totalCollected)}</p>
                        <p className="text-muted-foreground mt-1 text-xs">{stats.collectionRate}% collection rate</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Outstanding Balance</p>
                            <span className="rounded-md bg-amber-500/10 p-2 text-amber-400">
                                <Clock3 aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{formatCurrency(stats.outstandingBalance)}</p>
                        <p className="text-muted-foreground mt-1 text-xs">{stats.unpaidCount + stats.overdueCount} unpaid invoices</p>
                    </div>
                </section>

                <section aria-label="Bills list" className="bg-card overflow-hidden rounded-xl border">
                    <div className="flex flex-col gap-3 border-b p-4 xl:flex-row xl:items-center xl:justify-between">
                        <form onSubmit={submitSearch} className="relative w-full max-w-md">
                            <Search aria-hidden="true" className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search customer, meter, period, status, or ID..."
                                aria-label="Search bills"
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
                                Search bills
                            </button>
                        </form>

                        <div role="group" aria-label="Filter bills" className="flex flex-wrap items-center gap-1">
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
                        <table className="w-full min-w-[1120px] text-sm">
                            <thead className="bg-muted/40 text-muted-foreground text-left text-[11px] tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-3">ID</th>
                                    <th className="px-4 py-3">Customer</th>
                                    <th className="px-4 py-3">Period</th>
                                    <th className="px-4 py-3">Due</th>
                                    <th className="px-4 py-3 text-right">Total</th>
                                    <th className="px-4 py-3 text-right">Paid</th>
                                    <th className="px-4 py-3 text-right">Balance</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {bills.data.map((bill) => (
                                    <tr key={bill.id} className="hover:bg-muted/20 border-t transition-colors">
                                        <td className="px-4 py-3.5">
                                            <Link href={`/bills/${bill.id}`}>
                                                <Badge variant="outline" className="font-mono text-xs">
                                                    #{bill.id}
                                                </Badge>
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <span className="flex size-8 shrink-0 items-center justify-center rounded-full border border-blue-500/30 bg-blue-500/10 text-[10px] font-semibold text-blue-400">
                                                    {getInitials(bill.customer_name)}
                                                </span>
                                                <div className="flex min-w-0 flex-wrap items-center gap-2">
                                                    <span className="truncate font-semibold">{bill.customer_name}</span>
                                                    <span className="text-muted-foreground rounded border px-1.5 py-1 font-mono text-[9px]">
                                                        {bill.meter_number}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                            <span className="inline-flex items-center gap-2">
                                                <CalendarDays aria-hidden="true" className="text-muted-foreground size-3.5" />
                                                {bill.period}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5 whitespace-nowrap">{bill.due_date}</td>
                                        <td className="px-4 py-3.5 text-right font-semibold tabular-nums">{bill.total}</td>
                                        <td className="px-4 py-3.5 text-right tabular-nums">{bill.paid}</td>
                                        <td className="px-4 py-3.5 text-right tabular-nums">{bill.balance}</td>
                                        <td className="px-4 py-3.5">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span
                                                    className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${statusClass(bill.status)}`}
                                                >
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                    {bill.status}
                                                </span>
                                                {bill.is_disconnected && (
                                                    <Badge variant="destructive" className="text-[10px]">
                                                        Disconnected
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="flex justify-end gap-2 whitespace-nowrap">
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={`/bills/${bill.id}`}>
                                                        <Eye aria-hidden="true" />
                                                        View
                                                    </Link>
                                                </Button>
                                                {bill.receipt_payment_id ? (
                                                    <Button size="sm" variant="outline" asChild>
                                                        <Link href={`/payments/${bill.receipt_payment_id}/receipt?reprint=1`}>
                                                            <Printer aria-hidden="true" />
                                                            Receipt
                                                        </Link>
                                                    </Button>
                                                ) : (
                                                    <Button size="sm" variant="outline" disabled>
                                                        <Printer aria-hidden="true" />
                                                        Receipt
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {bills.data.length === 0 && (
                                    <tr>
                                        <td colSpan={9} className="text-muted-foreground p-8 text-center">
                                            No bills found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </ScrollableTable>

                    <nav aria-label="Bill pages" className="flex flex-wrap gap-1 border-t p-4">
                        {bills.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded border px-3 py-1 text-sm ${
                                        link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="text-muted-foreground rounded border px-3 py-1 text-sm"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                        )}
                    </nav>
                </section>
            </main>
            {createForm && (
                <CreateBillDialog
                    open={showCreateDialog}
                    periods={createForm.periods}
                    readings={createForm.readings}
                    search={initialSearch}
                    status={status}
                />
            )}
        </AppLayout>
    );
}
