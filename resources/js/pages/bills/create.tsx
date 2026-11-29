import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type Period = { id: number; period_start: string; period_end: string; label: string };
type Reading = { id: number; reading_date: string; label: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Bills', href: '/bills' },
    { title: 'Create Bill', href: '/bills/create' },
];

export default function Create({ periods, readings }: { periods: Period[]; readings: Reading[] }) {
    const { isAdmin } = useRole();
    const { data, setData, post, processing, errors } = useForm({
        billing_period_id: '',
        meter_reading_id: '',
    });
    const selectedPeriod = periods.find((period) => String(period.id) === data.billing_period_id);
    const eligibleReadings = selectedPeriod
        ? readings.filter((reading) => reading.reading_date >= selectedPeriod.period_start && reading.reading_date <= selectedPeriod.period_end)
        : [];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/bills');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Bill" />
            <form onSubmit={submit} className="max-w-xl space-y-4 p-4">
                <h1 className="text-xl font-semibold">Create Bill</h1>
                {periods.length === 0 ? (
                    <div className="space-y-3">
                        {isAdmin ? (
                            <>
                                <p className="text-muted-foreground text-sm">Create a billing period with its start, end, and due dates first.</p>
                                <Button asChild>
                                    <Link href="/billing-periods/create">Create billing period</Link>
                                </Button>
                            </>
                        ) : (
                            <p className="text-muted-foreground text-sm">Ask an admin to create a billing period.</p>
                        )}
                    </div>
                ) : (
                    <>
                        <div className="space-y-1">
                            <label htmlFor="billing_period_id" className="text-sm font-medium">
                                Billing period
                            </label>
                            <select
                                id="billing_period_id"
                                value={data.billing_period_id}
                                onChange={(event) => {
                                    setData((current) => ({ ...current, billing_period_id: event.target.value, meter_reading_id: '' }));
                                }}
                                className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="">Select a billing period…</option>
                                {periods.map((period) => (
                                    <option key={period.id} value={period.id}>
                                        {period.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.billing_period_id} />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="meter_reading_id" className="text-sm font-medium">
                                Meter reading
                            </label>
                            <select
                                id="meter_reading_id"
                                value={data.meter_reading_id}
                                onChange={(event) => setData('meter_reading_id', event.target.value)}
                                disabled={!selectedPeriod || eligibleReadings.length === 0}
                                className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                            >
                                <option value="">
                                    {!selectedPeriod
                                        ? 'Select a billing period first…'
                                        : eligibleReadings.length
                                          ? 'Select a reading…'
                                          : 'No unbilled readings in this period'}
                                </option>
                                {eligibleReadings.map((reading) => (
                                    <option key={reading.id} value={reading.id}>
                                        {reading.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.meter_reading_id} />
                        </div>
                    </>
                )}
                <div className="flex gap-2">
                    {periods.length > 0 && (
                        <Button type="submit" disabled={processing || !data.billing_period_id || !data.meter_reading_id}>
                            Create Bill
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href="/bills">Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
