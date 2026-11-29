import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

type Bill = {
    id: number;
    customer_name: string;
    account_number: string;
    premise_address: string;
    meter_number: string;
    period_start: string;
    period_end: string;
    due_date: string;
    issued_at: string | null;
    previous_reading: string;
    current_reading: string;
    consumption_kwh: string;
    status: string;
    total: string;
    paid: string;
    balance: string;
    is_disconnected: boolean;
    items: { description: string; quantity: string; unit_price: string; amount: string }[];
    payments: { id: number; payment_method: string; amount: string; reference_no: string | null; paid_at: string }[];
};

export default function Show({ bill }: { bill: Bill }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Bills', href: '/bills' },
        { title: `ID ${bill.id}`, href: `/bills/${bill.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`ID ${bill.id}`} />
            <div className="mx-auto max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-2xl font-semibold">ID {bill.id}</h1>
                    <div className="flex gap-2">
                        {Number(bill.balance) > 0 && (
                            <Button asChild>
                                <Link href="/payments/create">Record payment</Link>
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <Link href="/bills">Back to bills</Link>
                        </Button>
                    </div>
                </div>
                <section className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
                    <div>
                        <p className="text-muted-foreground text-sm">Customer</p>
                        <p className="font-medium">{bill.customer_name}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Account number</p>
                        <p>{bill.account_number}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Premise</p>
                        <p>{bill.premise_address}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Meter</p>
                        <p>{bill.meter_number}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Billing period</p>
                        <p>
                            {bill.period_start} — {bill.period_end}
                        </p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Due date</p>
                        <p>{bill.due_date}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Readings</p>
                        <p>
                            {bill.previous_reading} → {bill.current_reading} kWh ({bill.consumption_kwh} kWh used)
                        </p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-sm">Status</p>
                        <p className="flex flex-wrap items-center gap-2">
                            {bill.status}
                            {bill.is_disconnected && (
                                <span className="rounded-full border border-red-300 bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                                    Disconnected
                                </span>
                            )}
                        </p>
                    </div>
                </section>
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Charges</h2>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted text-left">
                                <tr>
                                    <th className="p-3">Description</th>
                                    <th className="p-3 text-right">kWh</th>
                                    <th className="p-3 text-right">Rate</th>
                                    <th className="p-3 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                {bill.items.map((item, index) => (
                                    <tr key={index} className="border-t">
                                        <td className="p-3">{item.description}</td>
                                        <td className="p-3 text-right">{item.quantity}</td>
                                        <td className="p-3 text-right">{item.unit_price}</td>
                                        <td className="p-3 text-right">{item.amount}</td>
                                    </tr>
                                ))}
                                {bill.items.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground p-4 text-center">
                                            No usage charges.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <div className="ml-auto max-w-sm space-y-1 text-right">
                        <p>{bill.total}</p>
                        <p>{bill.paid}</p>
                        <p className="font-semibold">{bill.balance}</p>
                    </div>
                </section>
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Payments</h2>
                    {bill.payments.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No payments recorded.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted text-left">
                                    <tr>
                                        <th className="p-3">Date</th>
                                        <th className="p-3">Method</th>
                                        <th className="p-3">Reference</th>
                                        <th className="p-3 text-right">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {bill.payments.map((payment) => (
                                        <tr key={payment.id} className="border-t">
                                            <td className="p-3">{payment.paid_at}</td>
                                            <td className="p-3">{payment.payment_method}</td>
                                            <td className="p-3">{payment.reference_no || '—'}</td>
                                            <td className="p-3 text-right">{payment.amount}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
