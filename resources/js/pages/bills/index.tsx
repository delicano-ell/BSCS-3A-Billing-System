import { Button } from '@/components/ui/button';
import ScrollableTable from '@/components/scrollable-table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type BillRow = {
    id: number;
    customer_name: string;
    period: string;
    due_date: string;
    total: string;
    paid: string;
    balance: string;
    status: string;
    is_disconnected: boolean;
};
type PageLink = { url: string | null; label: string; active: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bills', href: '/bills' }];

export default function Index({ bills, search: initialSearch }: { bills: { data: BillRow[]; links: PageLink[] }; search: string }) {
    const [search, setSearch] = useState(initialSearch);
    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/bills', { search }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Bills" />
            <div className="w-0 min-w-full p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-semibold">Bills</h1>
                    <Button asChild>
                        <Link href="/bills/create">Create bill</Link>
                    </Button>
                </div>
                <form onSubmit={submitSearch} className="mb-4 flex max-w-xl gap-2">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search customer, meter, period, status, or ID"
                        aria-label="Search bills"
                        className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 min-w-0 flex-1 rounded-md border px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2"
                    />
                    <Button type="submit">Search</Button>
                    {initialSearch && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setSearch('');
                                router.get('/bills', {}, { preserveState: true, replace: true });
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </form>
                <ScrollableTable>
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3">ID</th>
                                <th className="p-3">Customer</th>
                                <th className="p-3">Period</th>
                                <th className="p-3">Due</th>
                                <th className="p-3 text-right">Total</th>
                                <th className="p-3 text-right">Paid</th>
                                <th className="p-3 text-right">Balance</th>
                                <th className="p-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {bills.data.map((bill) => (
                                <tr key={bill.id} className="border-t">
                                    <td className="p-3">
                                        <Link className="text-white underline-offset-4 hover:underline" href={`/bills/${bill.id}`}>
                                            {bill.id}
                                        </Link>
                                    </td>
                                    <td className="p-3">{bill.customer_name}</td>
                                    <td className="p-3">{bill.period}</td>
                                    <td className="p-3">{bill.due_date}</td>
                                    <td className="p-3 text-right">{bill.total}</td>
                                    <td className="p-3 text-right">{bill.paid}</td>
                                    <td className="p-3 text-right">{bill.balance}</td>
                                    <td className="p-3">
                                        <span>{bill.status}</span>
                                        {bill.is_disconnected && (
                                            <span className="ml-2 inline-flex rounded-full border border-red-300 bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                                                Disconnected
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {bills.data.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="text-muted-foreground p-6 text-center">
                                        No bills found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </ScrollableTable>
                <div className="mt-4 flex flex-wrap gap-1">
                    {bills.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : ''}`}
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
                </div>
            </div>
        </AppLayout>
    );
}
