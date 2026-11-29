import { Button } from '@/components/ui/button';
import ScrollableTable from '@/components/scrollable-table';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type Payment = {
    id: number;
    bill_id: number;
    customer_name: string;
    payment_method: string;
    amount: string;
    amount_tendered: string;
    change_amount: string;
    received_by: string;
    reference_no: string | null;
    paid_at: string;
};

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
    payments: { data: Payment[]; links: PageLink[] };
    search: string;
    success?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Payments', href: '/payments' }];

export default function Index({ payments, search: initialSearch, success }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const { isAdmin } = useRole();
    const [search, setSearch] = useState(initialSearch);
    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/payments', { search }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Payments" />

            <div className="w-0 min-w-full p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Payments</h1>
                    <Button asChild>
                        <Link href="/payments/create">Record payment</Link>
                    </Button>
                </div>

                {success && (
                    <Alert className="mb-4">
                        <AlertDescription>{success}</AlertDescription>
                    </Alert>
                )}

                {Object.keys(errors).length > 0 && (
                    <Alert variant="destructive" className="mb-4">
                        <AlertDescription>
                            {Object.entries(errors).map(([key, message]) => (
                                <p key={key}>{message}</p>
                            ))}
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submitSearch} className="mb-4 flex max-w-xl gap-2">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search customer, method, reference, bill #, or date"
                        aria-label="Search payments"
                        className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 min-w-0 flex-1 rounded-md border px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2"
                    />
                    <Button type="submit">Search</Button>
                    {initialSearch && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setSearch('');
                                router.get('/payments', {}, { preserveState: true, replace: true });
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
                                <th className="p-3">Date paid</th>
                                <th className="p-3">Bill</th>
                                <th className="p-3">Customer</th>
                                <th className="p-3">Method</th>
                                <th className="p-3">Reference</th>
                                <th className="p-3">Received by</th>
                                <th className="p-3 text-right">Amount due</th>
                                <th className="p-3 text-right">Amount paid</th>
                                <th className="p-3 text-right">Change</th>
                                <th className="p-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {payments.data.map((payment) => (
                                <tr key={payment.id} className="border-t">
                                    <td className="p-3">{payment.paid_at}</td>
                                    <td className="p-3">#{payment.bill_id}</td>
                                    <td className="p-3">{payment.customer_name}</td>
                                    <td className="p-3">{payment.payment_method}</td>
                                    <td className="p-3">{payment.reference_no || '—'}</td>
                                    <td className="p-3">{payment.received_by}</td>
                                    <td className="p-3 text-right">{payment.amount}</td>
                                    <td className="p-3 text-right">{payment.amount_tendered}</td>
                                    <td className="p-3 text-right">{Number(payment.change_amount) === 0 ? '—' : payment.change_amount}</td>
                                    <td className="p-3">
                                        <div className="flex items-center gap-2">
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={`/payments/${payment.id}/receipt?reprint=1`}>Receipt</Link>
                                            </Button>
                                            {isAdmin && (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() => {
                                                        if (
                                                            window.confirm(
                                                                'Delete this payment? The bill balance and status will be updated. This cannot be undone.',
                                                            )
                                                        ) {
                                                            router.delete(`/payments/${payment.id}`);
                                                        }
                                                    }}
                                                >
                                                    Delete
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {payments.data.length === 0 && (
                                <tr>
                                    <td colSpan={10} className="text-muted-foreground p-6 text-center">
                                        No payments yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </ScrollableTable>

                <div className="mt-4 flex flex-wrap gap-1">
                    {payments.links.map((link, index) =>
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
