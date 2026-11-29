import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, CreditCard, Gauge, Plus, Wallet } from 'lucide-react';

type BillToCollect = {
    id: number;
    customer_name: string;
    account_number: string;
    due_date: string;
    balance: string;
    status: string;
    is_disconnected: boolean;
};

type DisconnectedMeter = {
    meter_number: string;
    customer_name: string;
    balance: string;
    reconnection_fee: string;
};

type ReadingToDo = {
    id: number;
    meter_number: string;
    customer_name: string;
};

type RecentPayment = {
    id: number;
    bill_id: number;
    reference_no: string | null;
    customer_name: string;
    amount: string;
    paid_at: string;
    receipt_url: string;
};

type Props = {
    my_collections_today: { count: number; total: string };
    bills_to_collect: BillToCollect[];
    due_soon_count: number;
    disconnected_meters: { count: number; items: DisconnectedMeter[] };
    readings_to_do: { count: number; items: ReadingToDo[] };
    my_recent_payments: RecentPayment[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: route('dashboard') }];

export default function StaffDashboard({
    my_collections_today,
    bills_to_collect,
    due_soon_count,
    disconnected_meters,
    readings_to_do,
    my_recent_payments,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Staff Dashboard" />

            <div className="w-0 min-w-full space-y-6 p-4">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <p className="text-muted-foreground text-sm font-medium">Electrical Billing System</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Staff dashboard</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Your collections and today’s work at a glance.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href={route('meter-readings.create')}>
                                <Gauge className="mr-2 size-4" />
                                Record reading
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('payments.create')}>
                                <CreditCard className="mr-2 size-4" />
                                Receive payment
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('meters.create')}>
                                <Plus className="mr-2 size-4" />
                                Add customer/meter
                            </Link>
                        </Button>
                    </div>
                </div>

                <section aria-label="Daily summary" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <SummaryCard
                        title="My collections today"
                        value={my_collections_today.total}
                        detail={`${my_collections_today.count} ${my_collections_today.count === 1 ? 'payment' : 'payments'} received`}
                        icon={<Wallet className="text-muted-foreground size-5" />}
                    />
                    <SummaryCard
                        title="Bills due soon"
                        value={due_soon_count}
                        detail="Due within the next 3 days"
                        icon={<CreditCard className="text-muted-foreground size-5" />}
                    />
                    <SummaryCard
                        title="Disconnected meters"
                        value={disconnected_meters.count}
                        detail="Require attention"
                        icon={<AlertTriangle className="text-muted-foreground size-5" />}
                    />
                    <SummaryCard
                        title="Readings to do"
                        value={readings_to_do.count}
                        detail="Active meters in the latest period"
                        icon={<Gauge className="text-muted-foreground size-5" />}
                    />
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>Bills to collect</CardTitle>
                        <CardDescription>The most urgent unpaid bills, ordered by due date.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full min-w-[720px] text-sm">
                                <thead className="bg-muted text-left">
                                    <tr>
                                        <th className="p-3 font-medium">Customer</th>
                                        <th className="p-3 font-medium">Account</th>
                                        <th className="p-3 font-medium">Due date</th>
                                        <th className="p-3 font-medium">Status</th>
                                        <th className="p-3 text-right font-medium">Balance</th>
                                        <th className="p-3"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {bills_to_collect.map((bill) => (
                                        <tr key={bill.id} className="border-t">
                                            <td className="p-3">
                                                <div className="font-medium">{bill.customer_name}</div>
                                                {bill.is_disconnected && <div className="text-destructive text-xs">Meter disconnected</div>}
                                            </td>
                                            <td className="text-muted-foreground p-3">{bill.account_number}</td>
                                            <td className="p-3">{bill.due_date}</td>
                                            <td className="p-3">{bill.status}</td>
                                            <td className="p-3 text-right font-medium">{bill.balance}</td>
                                            <td className="p-3 text-right">
                                                <Button size="sm" variant="ghost" asChild>
                                                    <Link href={route('bills.show', bill.id)} aria-label={`View bill ${bill.id}`}>
                                                        <ArrowRight className="size-4" />
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                    {bills_to_collect.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="text-muted-foreground p-6 text-center">
                                                No unpaid bills to collect. You’re all caught up.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <section className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Disconnected meters</CardTitle>
                            <CardDescription>Outstanding balance and any applicable reconnection fee.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {disconnected_meters.items.length > 0 ? (
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full min-w-[480px] text-sm">
                                        <thead className="bg-muted text-left">
                                            <tr>
                                                <th className="p-3 font-medium">Meter</th>
                                                <th className="p-3 font-medium">Customer</th>
                                                <th className="p-3 text-right font-medium">Balance</th>
                                                <th className="p-3 text-right font-medium">Reconnection</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {disconnected_meters.items.map((meter) => (
                                                <tr key={meter.meter_number} className="border-t">
                                                    <td className="p-3 font-medium">{meter.meter_number}</td>
                                                    <td className="p-3">{meter.customer_name}</td>
                                                    <td className="p-3 text-right">{meter.balance}</td>
                                                    <td className="p-3 text-right">{meter.reconnection_fee}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <EmptyState>No disconnected meters to report.</EmptyState>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Readings to do</CardTitle>
                            <CardDescription>Active meters without a reading in the latest billing period.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {readings_to_do.items.length > 0 ? (
                                <div className="space-y-2">
                                    {readings_to_do.items.map((meter) => (
                                        <div key={meter.id} className="flex items-center justify-between gap-4 rounded-md border p-3">
                                            <div>
                                                <p className="font-medium">{meter.meter_number}</p>
                                                <p className="text-muted-foreground text-sm">{meter.customer_name}</p>
                                            </div>
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={`${route('meter-readings.create')}?meter_id=${meter.id}`}>Record</Link>
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState>No reading tasks are currently available.</EmptyState>
                            )}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>My recent payments</CardTitle>
                        <CardDescription>Your five most recently recorded payments.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="bg-muted text-left">
                                    <tr>
                                        <th className="p-3 font-medium">Date</th>
                                        <th className="p-3 font-medium">Customer</th>
                                        <th className="p-3 font-medium">Receipt</th>
                                        <th className="p-3 text-right font-medium">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {my_recent_payments.map((payment) => (
                                        <tr key={payment.id} className="border-t">
                                            <td className="p-3">{payment.paid_at}</td>
                                            <td className="p-3">{payment.customer_name}</td>
                                            <td className="p-3">
                                                <Link className="text-primary underline-offset-4 hover:underline" href={payment.receipt_url}>
                                                    {payment.reference_no || `Bill #${payment.bill_id}`}
                                                </Link>
                                            </td>
                                            <td className="p-3 text-right font-medium">{payment.amount}</td>
                                        </tr>
                                    ))}
                                    {my_recent_payments.length === 0 && (
                                        <tr>
                                            <td colSpan={4} className="text-muted-foreground p-6 text-center">
                                                Your recorded payments will appear here.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function SummaryCard({ title, value, detail, icon }: { title: string; value: string | number; detail: string; icon: React.ReactNode }) {
    return (
        <Card>
            <CardHeader className="flex-row items-start justify-between space-y-0 pb-2">
                <CardDescription>{title}</CardDescription>
                {icon}
            </CardHeader>
            <CardContent>
                <CardTitle className="text-2xl">{value}</CardTitle>
                <p className="text-muted-foreground mt-1 text-xs">{detail}</p>
            </CardContent>
        </Card>
    );
}

function EmptyState({ children }: { children: React.ReactNode }) {
    return <p className="text-muted-foreground rounded-md border border-dashed p-6 text-center text-sm">{children}</p>;
}
