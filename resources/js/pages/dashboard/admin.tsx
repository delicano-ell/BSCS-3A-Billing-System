import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Banknote, CircleDollarSign, Gauge, Percent, Receipt, Wallet } from 'lucide-react';

type Period = {
    id: number;
    label: string;
    due_date: string;
};

type OverdueCustomer = {
    customer_id: number;
    customer_name: string;
    account_number: string;
    balance: string;
    bills_count: number;
};

type UserCollection = {
    user_id: number;
    name: string;
    role: string;
    today_count: number;
    today_total: string;
    month_count: number;
    month_total: string;
};

type PaymentMethodTotal = {
    method: string;
    payments_count: number;
    total: string;
};

type BilledVsCollected = {
    period_id: number;
    label: string;
    billed: string;
    collected: string;
};

type ConsumptionByType = {
    customer_type: string;
    kwh: string;
};

type Props = {
    periods: Period[];
    selected_period_id: number | null;
    summary: { billed: string; collected: string; outstanding: string; collection_rate: string };
    overdue: { amount: string; bills_count: number; disconnected_meter_count: number };
    top_overdue_customers: OverdueCustomer[];
    collections_by_user: UserCollection[];
    payment_methods: PaymentMethodTotal[];
    needs_attention: { meters_without_reading: number; unbilled_readings: number };
    charts: {
        billed_vs_collected: BilledVsCollected[];
        consumption_by_type: ConsumptionByType[];
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: route('dashboard') }];

export default function AdminDashboard({
    periods,
    selected_period_id,
    summary,
    overdue,
    top_overdue_customers,
    collections_by_user,
    payment_methods,
    needs_attention,
    charts,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const selectedPeriod = periods.find((period) => period.id === selected_period_id);

    const changePeriod = (periodId: string) => {
        router.get(route('dashboard'), { period: periodId }, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Admin Dashboard" />

            <div className="w-0 min-w-full space-y-6 p-4 md:p-8">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <p className="text-muted-foreground text-sm font-medium">Electrical Billing System</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Admin dashboard</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Billing, collections and what needs attention.</p>
                    </div>
                    {periods.length > 0 && (
                        <div className="flex flex-col gap-1">
                            <label htmlFor="period" className="text-sm font-medium">
                                Billing period
                            </label>
                            <select
                                id="period"
                                value={selected_period_id ?? ''}
                                onChange={(event) => changePeriod(event.target.value)}
                                className="border-input bg-background h-9 rounded-md border px-3 text-sm shadow-xs"
                            >
                                {periods.map((period) => (
                                    <option key={period.id} value={period.id}>
                                        {period.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {errors?.period && (
                    <div role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        {errors.period}
                    </div>
                )}

                {periods.length === 0 ? (
                    <EmptyState>No billing periods yet. Create a billing period to start seeing figures here.</EmptyState>
                ) : (
                    <>
                        <section aria-label="Summary" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                            <SummaryCard
                                title="Billed"
                                value={`₱${summary.billed}`}
                                detail={selectedPeriod ? `Period ${selectedPeriod.label}` : 'Selected period'}
                                icon={<Receipt className="text-muted-foreground size-5" />}
                            />
                            <SummaryCard
                                title="Collected"
                                value={`₱${summary.collected}`}
                                detail="Payments on this period’s bills"
                                icon={<Wallet className="text-muted-foreground size-5" />}
                            />
                            <SummaryCard
                                title="Outstanding"
                                value={`₱${summary.outstanding}`}
                                detail="Billed minus collected"
                                icon={<CircleDollarSign className="text-muted-foreground size-5" />}
                            />
                            <SummaryCard
                                title="Collection rate"
                                value={`${summary.collection_rate}%`}
                                detail="Collected out of billed"
                                icon={<Percent className="text-muted-foreground size-5" />}
                            />
                            <SummaryCard
                                title="Overdue today"
                                value={`₱${overdue.amount}`}
                                detail={`${overdue.bills_count} overdue ${overdue.bills_count === 1 ? 'bill' : 'bills'} · ${overdue.disconnected_meter_count} ${
                                    overdue.disconnected_meter_count === 1 ? 'meter' : 'meters'
                                } disconnected`}
                                icon={<AlertTriangle className="text-muted-foreground size-5" />}
                            />
                        </section>

                        <section className="grid grid-cols-1 gap-6 xl:grid-cols-2" aria-label="Dashboard charts">
                            <Card className="rounded-xl">
                                <CardHeader>
                                    <CardTitle className="text-lg">Billed vs collected per billing period</CardTitle>
                                    <CardDescription className="text-xs">Last 6 billing periods, oldest to newest.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    {charts.billed_vs_collected.length > 0 ? (
                                        <GroupedBarChart
                                            items={charts.billed_vs_collected.map((item) => ({
                                                label: item.label,
                                                billed: item.billed,
                                                collected: item.collected,
                                            }))}
                                        />
                                    ) : (
                                        <EmptyState>No billed or collected data is available yet.</EmptyState>
                                    )}
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl">
                                <CardHeader>
                                    <CardTitle className="text-lg">Consumption by customer type</CardTitle>
                                    <CardDescription className="text-xs">
                                        Total kWh for {selectedPeriod ? selectedPeriod.label : 'the selected billing period'}.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    {charts.consumption_by_type.length > 0 ? (
                                        <ConsumptionBarChart items={charts.consumption_by_type} />
                                    ) : (
                                        <EmptyState>No consumption data is available for this period.</EmptyState>
                                    )}
                                </CardContent>
                            </Card>
                        </section>

                        <section className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                            <Card className="rounded-xl">
                                <CardHeader>
                                    <CardTitle className="text-lg">Top overdue customers</CardTitle>
                                    <CardDescription className="text-xs">
                                        The five largest overdue balances, across all billing periods.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    {top_overdue_customers.length > 0 ? (
                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full min-w-[480px] text-sm">
                                                <thead className="bg-muted text-left">
                                                    <tr>
                                                        <th className="p-3 font-medium">Customer</th>
                                                        <th className="p-3 font-medium">Account</th>
                                                        <th className="p-3 text-right font-medium">Bills</th>
                                                        <th className="p-3 text-right font-medium">Balance</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {top_overdue_customers.map((customer) => (
                                                        <tr key={customer.customer_id} className="border-t">
                                                            <td className="p-3 font-medium">{customer.customer_name}</td>
                                                            <td className="text-muted-foreground p-3">{customer.account_number}</td>
                                                            <td className="p-3 text-right">{customer.bills_count}</td>
                                                            <td className="p-3 text-right font-medium">₱{customer.balance}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    ) : (
                                        <EmptyState>No overdue balances. Everything is on time.</EmptyState>
                                    )}
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl">
                                <CardHeader>
                                    <CardTitle className="text-lg">Payment methods</CardTitle>
                                    <CardDescription className="text-xs">Payments on the selected period’s bills.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    {payment_methods.length > 0 ? (
                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full min-w-[360px] text-sm">
                                                <thead className="bg-muted text-left">
                                                    <tr>
                                                        <th className="p-3 font-medium">Method</th>
                                                        <th className="p-3 text-right font-medium">Payments</th>
                                                        <th className="p-3 text-right font-medium">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {payment_methods.map((method) => (
                                                        <tr key={method.method} className="border-t">
                                                            <td className="p-3 font-medium">
                                                                <span className="inline-flex items-center gap-2">
                                                                    <Banknote aria-hidden="true" className="size-3.5 text-emerald-500" />
                                                                    {method.method}
                                                                </span>
                                                            </td>
                                                            <td className="p-3 text-right">{method.payments_count}</td>
                                                            <td className="p-3 text-right font-medium">₱{method.total}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    ) : (
                                        <EmptyState>No payments have been recorded for this period yet.</EmptyState>
                                    )}
                                </CardContent>
                            </Card>
                        </section>

                        <Card className="rounded-xl">
                            <CardHeader>
                                <CardTitle className="text-lg">Collections by user</CardTitle>
                                <CardDescription className="text-xs">Payments each user recorded today and in the current month.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full min-w-[640px] text-sm">
                                        <thead className="bg-muted text-left">
                                            <tr>
                                                <th className="p-3 font-medium">User</th>
                                                <th className="p-3 font-medium">Role</th>
                                                <th className="p-3 text-right font-medium">Today</th>
                                                <th className="p-3 text-right font-medium">Today total</th>
                                                <th className="p-3 text-right font-medium">This month</th>
                                                <th className="p-3 text-right font-medium">Month total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {collections_by_user.map((user) => (
                                                <tr key={user.user_id} className="border-t">
                                                    <td className="p-3 font-medium">{user.name}</td>
                                                    <td className="text-muted-foreground p-3 capitalize">{user.role}</td>
                                                    <td className="p-3 text-right">{user.today_count}</td>
                                                    <td className="p-3 text-right">₱{user.today_total}</td>
                                                    <td className="p-3 text-right">{user.month_count}</td>
                                                    <td className="p-3 text-right font-medium">₱{user.month_total}</td>
                                                </tr>
                                            ))}
                                            {collections_by_user.length === 0 && (
                                                <tr>
                                                    <td colSpan={6} className="text-muted-foreground p-6 text-center">
                                                        No payments have been recorded this month.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl">
                            <CardHeader>
                                <CardTitle className="text-lg">Needs attention</CardTitle>
                                <CardDescription className="text-xs">Open work in the selected billing period.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <div className="flex items-center justify-between gap-4 rounded-xl border p-4">
                                    <div>
                                        <p className="text-2xl font-semibold">{needs_attention.meters_without_reading}</p>
                                        <p className="text-muted-foreground text-sm">Active meters without a reading</p>
                                    </div>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={route('meter-readings.create')}>
                                            <Gauge className="mr-2 size-4" />
                                            Record reading
                                        </Link>
                                    </Button>
                                </div>
                                <div className="flex items-center justify-between gap-4 rounded-xl border p-4">
                                    <div>
                                        <p className="text-2xl font-semibold">{needs_attention.unbilled_readings}</p>
                                        <p className="text-muted-foreground text-sm">Readings not billed yet</p>
                                    </div>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={route('bills.index')}>
                                            <Receipt className="mr-2 size-4" />
                                            Open bills
                                        </Link>
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function SummaryCard({ title, value, detail, icon }: { title: string; value: string | number; detail: string; icon: React.ReactNode }) {
    return (
        <Card className="rounded-xl">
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

function GroupedBarChart({ items }: { items: { label: string; billed: string; collected: string }[] }) {
    const moneyValue = (value: string) => Number.parseFloat(value) || 0;
    const max = Math.max(1, ...items.flatMap((item) => [moneyValue(item.billed), moneyValue(item.collected)]));

    return (
        <div className="space-y-5">
            {items.map((item) => (
                <div key={item.label} className="space-y-2">
                    <p className="text-sm font-medium">{item.label}</p>
                    <div className="space-y-2">
                        <BarLine label="Billed" value={`₱${item.billed}`} width={(moneyValue(item.billed) / max) * 100} className="bg-blue-600" />
                        <BarLine
                            label="Collected"
                            value={`₱${item.collected}`}
                            width={(moneyValue(item.collected) / max) * 100}
                            className="bg-emerald-600"
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

function ConsumptionBarChart({ items }: { items: ConsumptionByType[] }) {
    const kwhValue = (value: string) => Number.parseFloat(value) || 0;
    const max = Math.max(1, ...items.map((item) => kwhValue(item.kwh)));

    return (
        <div className="space-y-4">
            {items.map((item) => (
                <BarLine
                    key={item.customer_type}
                    label={item.customer_type}
                    value={`${item.kwh} kWh`}
                    width={(kwhValue(item.kwh) / max) * 100}
                    className="bg-violet-600"
                />
            ))}
        </div>
    );
}

function BarLine({ label, value, width, className }: { label: string; value: string; width: number; className: string }) {
    return (
        <div className="grid grid-cols-[90px_minmax(0,1fr)_auto] items-center gap-2 text-xs sm:grid-cols-[110px_minmax(0,1fr)_auto]">
            <span className="truncate font-medium">{label}</span>
            <div className="bg-muted h-3 overflow-hidden rounded-full" aria-hidden="true">
                <div className={`h-full rounded-full ${className}`} style={{ width: `${Math.max(width, 0)}%` }} />
            </div>
            <span className="text-muted-foreground text-right whitespace-nowrap">{value}</span>
        </div>
    );
}
