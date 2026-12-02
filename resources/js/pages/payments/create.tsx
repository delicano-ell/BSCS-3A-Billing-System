import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type BillOption = {
    id: number;
    label: string;
    balance: string;
    is_disconnected: boolean;
    reconnection_fee_applies: boolean;
    reconnection_fee: string;
    total_due: string;
};
type PaymentMethodOption = { id: number; name: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Payments', href: '/payments' },
    { title: 'Record payment', href: '/payments/create' },
];

function localDateTime(): string {
    const date = new Date();
    const pad = (value: number) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function Create({ bills, paymentMethods }: { bills: BillOption[]; paymentMethods: PaymentMethodOption[] }) {
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const currentPaidAt = localDateTime();
    const maxPaidAt = `${dateRange.max}T23:59`;
    const { data, setData, post, processing, errors } = useForm({
        bill_id: '',
        payment_method_id: '',
        amount_tendered: '',
        paid_at: currentPaidAt,
    });
    const selectedBill = bills.find((bill) => String(bill.id) === data.bill_id);
    const tenderedCents = Math.round(Number(data.amount_tendered) * 100);
    const totalDueCents = Math.round(Number(selectedBill?.total_due ?? 0) * 100);
    const changeCents = Number.isFinite(tenderedCents) ? Math.max(0, tenderedCents - totalDueCents) : 0;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/payments');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Record payment" />

            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Record payment</h1>

                {bills.length === 0 ? (
                    <p className="text-muted-foreground text-sm">There are no bills with an outstanding balance to pay.</p>
                ) : (
                    <>
                        <div className="space-y-1">
                            <Label htmlFor="bill_id">Bill</Label>
                            <select
                                id="bill_id"
                                value={data.bill_id}
                                onChange={(event) => setData('bill_id', event.target.value)}
                                className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="">Select a bill…</option>
                                {bills.map((bill) => (
                                    <option key={bill.id} value={bill.id}>
                                        {bill.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.bill_id} />
                        </div>

                        {selectedBill &&
                            (selectedBill.is_disconnected && selectedBill.reconnection_fee_applies ? (
                                <div className="space-y-1 text-sm">
                                    <p>
                                        Balance: <span className="font-medium">{selectedBill.balance}</span>
                                    </p>
                                    <p>
                                        Balance + Reconnection fee = Total due:{' '}
                                        <span className="font-medium">
                                            {selectedBill.balance} + {selectedBill.reconnection_fee} = {selectedBill.total_due}
                                        </span>
                                    </p>
                                </div>
                            ) : (
                                <p className="text-sm">
                                    Balance due: <span className="font-medium">{selectedBill.balance}</span>
                                </p>
                            ))}

                        <div className="space-y-1">
                            <Label htmlFor="payment_method_id">Payment method</Label>
                            <select
                                id="payment_method_id"
                                value={data.payment_method_id}
                                onChange={(event) => setData('payment_method_id', event.target.value)}
                                className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="">Select a method…</option>
                                {paymentMethods.map((method) => (
                                    <option key={method.id} value={method.id}>
                                        {method.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.payment_method_id} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="amount_tendered">Amount tendered</Label>
                            <Input
                                id="amount_tendered"
                                type="number"
                                min="0.01"
                                step="0.01"
                                value={data.amount_tendered}
                                onChange={(event) => setData('amount_tendered', event.target.value)}
                            />
                            <InputError message={errors.amount_tendered} />
                        </div>

                        <p className="text-sm">
                            Change: <span className="font-medium">{(changeCents / 100).toFixed(2)}</span>
                        </p>

                        <div className="space-y-1">
                            <Label htmlFor="paid_at">Date and time paid</Label>
                            <Input
                                id="paid_at"
                                type="datetime-local"
                                min={`${dateRange.min}T00:00`}
                                max={maxPaidAt}
                                value={data.paid_at}
                                onChange={(event) => setData('paid_at', event.target.value)}
                            />
                            <InputError message={errors.paid_at} />
                        </div>
                    </>
                )}

                <div className="flex gap-2">
                    {bills.length > 0 && (
                        <Button type="submit" disabled={processing || paymentMethods.length === 0}>
                            Save payment
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href="/payments">Cancel</Link>
                    </Button>
                </div>
                {bills.length > 0 && paymentMethods.length === 0 && (
                    <p className="text-muted-foreground text-sm">Add a payment method before recording a payment.</p>
                )}
            </form>
        </AppLayout>
    );
}
