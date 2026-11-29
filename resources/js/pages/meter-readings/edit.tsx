import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type Reading = {
    id: number;
    meter_id: number;
    meter_label: string;
    previous_reading: string;
    current_reading: string;
    reading_date: string;
    is_billed: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Meter Readings', href: '/meter-readings' },
    { title: 'Edit reading', href: '#' },
];

export default function Edit({ reading }: { reading: Reading }) {
    const { errors: pageErrors } = usePage<{ errors: Record<string, string> }>().props;
    const { data, setData, put, processing, errors } = useForm({
        current_reading: reading.current_reading,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(`/meter-readings/${reading.id}`);
    };

    const used =
        data.current_reading !== ''
            ? (Number(data.current_reading) - Number(reading.previous_reading)).toFixed(2)
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Edit meter reading" />

            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Edit meter reading</h1>

                {reading.is_billed && (
                    <p className="rounded-md border p-3 text-sm">
                        This reading is linked to a bill. Saving changes recalculates the bill, and deletion is unavailable.
                    </p>
                )}

                {!reading.is_billed && (
                    <p className="rounded-md border p-3 text-sm">
                        Meter and reading date cannot be changed. To change either, delete this reading and record a new one.
                    </p>
                )}

                {pageErrors.reading && (
                    <p role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        {pageErrors.reading}
                    </p>
                )}

                <div className="space-y-1">
                    <Label>Meter</Label>
                    <p aria-readonly="true" className="rounded-md border px-3 py-2 text-sm">
                        {reading.meter_label}
                    </p>
                </div>

                <div className="space-y-1">
                    <Label>Previous reading (kWh)</Label>
                    <p aria-readonly="true" className="rounded-md border px-3 py-2 text-sm">
                        {reading.previous_reading}
                    </p>
                </div>

                <div className="space-y-1">
                    <Label htmlFor="current_reading">Current reading (kWh)</Label>
                    <Input
                        id="current_reading"
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.current_reading}
                        onChange={(event) => setData('current_reading', event.target.value)}
                    />
                    <InputError message={errors.current_reading} />
                </div>

                {used !== null && <p className="text-muted-foreground text-sm">Consumption: {used} kWh</p>}

                <div className="space-y-1">
                    <Label>Reading date</Label>
                    <p aria-readonly="true" className="rounded-md border px-3 py-2 text-sm">
                        {reading.reading_date}
                    </p>
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Save changes
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/meter-readings">Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
