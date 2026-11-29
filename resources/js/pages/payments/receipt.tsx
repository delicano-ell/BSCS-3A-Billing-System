import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

type ReceiptDetails = {
    reference_no: string;
    paid_at: string;
    customer_name: string;
    account_number: string;
    meter_number: string;
    bill_id: number;
    period_start: string;
    period_end: string;
    payment_method: string;
    amount: string;
    amount_tendered: string;
    change_amount: string;
    received_by: string;
    reconnection_fee_included: boolean;
    reconnection_fee_amount: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Payments', href: '/payments' },
    { title: 'Official Receipt', href: '#' },
];

export default function Receipt({
    receipt,
    isDuplicate,
    success,
}: {
    receipt: ReceiptDetails;
    isDuplicate: boolean;
    success?: string | null;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Receipt ${receipt.reference_no}`} />
            <style>{`
                @media print {
                    body * { visibility: hidden !important; }
                    #payment-receipt, #payment-receipt * { visibility: visible !important; }
                    #payment-receipt {
                        position: absolute !important;
                        left: 50% !important;
                        top: 0 !important;
                        width: 100% !important;
                        max-width: 640px !important;
                        transform: translateX(-50%) !important;
                        margin: 0 !important;
                        border: 0 !important;
                        background: #fff !important;
                        color: #000 !important;
                        box-shadow: none !important;
                    }
                }
            `}</style>
            <main id="payment-receipt" className="mx-auto my-6 w-full max-w-2xl rounded-lg border bg-white p-6 text-black shadow-sm sm:p-10 print:my-0 print:max-w-none print:rounded-none print:p-0 print:shadow-none">
                <div className="mb-6 flex items-start justify-between gap-4 border-b pb-4">
                    <div>
                        <h1 className="text-2xl font-bold">Official Receipt</h1>
                        <p className="mt-1 text-sm text-gray-600">Reference: {receipt.reference_no}</p>
                    </div>
                    <div className="flex shrink-0 gap-2 print:hidden">
                        <Button type="button" onClick={() => window.print()}>
                            Print receipt
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/payments">Back to payments</Link>
                        </Button>
                    </div>
                </div>

                {isDuplicate && (
                    <p className="mb-5 rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-900 print:border-black print:bg-white print:text-black">
                        Reprint / Duplicate copy
                    </p>
                )}
                {success && <p className="mb-5 text-sm text-gray-700 print:hidden">{success}</p>}

                <dl className="grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-gray-500">Date and time paid</dt>
                        <dd className="mt-1 font-medium">{receipt.paid_at}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Payment method</dt>
                        <dd className="mt-1 font-medium">{receipt.payment_method}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Customer</dt>
                        <dd className="mt-1 font-medium">{receipt.customer_name}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Account number</dt>
                        <dd className="mt-1 font-medium">{receipt.account_number}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Meter number</dt>
                        <dd className="mt-1 font-medium">{receipt.meter_number}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Bill</dt>
                        <dd className="mt-1 font-medium">#{receipt.bill_id}</dd>
                    </div>
                    <div className="sm:col-span-2">
                        <dt className="text-gray-500">Billing period</dt>
                        <dd className="mt-1 font-medium">
                            {receipt.period_start} — {receipt.period_end}
                        </dd>
                    </div>
                </dl>

                <dl className="mt-8 space-y-3 border-t pt-5 text-sm">
                    <div className="flex justify-between gap-4">
                        <dt>Amount due</dt>
                        <dd className="font-medium">{receipt.amount}</dd>
                    </div>
                    <div className="flex justify-between gap-4">
                        <dt>Amount paid</dt>
                        <dd className="font-medium">{receipt.amount_tendered}</dd>
                    </div>
                    <div className="flex justify-between gap-4">
                        <dt>Change</dt>
                        <dd className="font-medium">{Number(receipt.change_amount) === 0 ? '—' : receipt.change_amount}</dd>
                    </div>
                </dl>

                {receipt.reconnection_fee_included && receipt.reconnection_fee_amount && (
                    <p className="mt-4 text-sm text-red-700 dark:text-red-300 print:text-black">
                        Includes reconnection fee {receipt.reconnection_fee_amount}
                    </p>
                )}

                <p className="mt-8 border-t pt-5 text-sm">
                    <span className="text-gray-500">Received by</span>
                    <span className="ml-2 font-medium">{receipt.received_by}</span>
                </p>
            </main>
        </AppLayout>
    );
}
