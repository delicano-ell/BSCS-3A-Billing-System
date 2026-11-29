import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type MeterDetails = {
    id: number;
    meter_number: string;
    account_number: string;
    full_name: string;
    phone: string;
    email: string;
    street: string;
    barangay: string;
    city: string;
    province: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Meter Readings', href: '/meter-readings' },
    { title: 'Edit meter', href: '#' },
];

export default function Edit({ meter }: { meter: MeterDetails }) {
    const { data, setData, put, processing, errors } = useForm({
        meter_number: meter.meter_number,
        full_name: meter.full_name,
        phone: meter.phone,
        email: meter.email,
        street: meter.street,
        barangay: meter.barangay,
        city: meter.city,
        province: meter.province,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(`/meters/${meter.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Edit meter" />

            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Edit meter and customer</h1>

                <h2 className="font-medium">Meter information</h2>
                <div className="space-y-1">
                    <Label htmlFor="meter_number">Meter number</Label>
                    <Input id="meter_number" value={data.meter_number} onChange={(event) => setData('meter_number', event.target.value)} />
                    <InputError message={errors.meter_number} />
                </div>

                <h2 className="pt-2 font-medium">Customer information</h2>
                <div className="space-y-1">
                    <Label>Account number</Label>
                    <p className="text-muted-foreground rounded-md border px-3 py-2 text-sm">{meter.account_number}</p>
                </div>
                <div className="space-y-1">
                    <Label htmlFor="full_name">Customer name</Label>
                    <Input id="full_name" value={data.full_name} onChange={(event) => setData('full_name', event.target.value)} />
                    <InputError message={errors.full_name} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="phone">Phone (optional)</Label>
                    <Input
                        id="phone"
                        inputMode="numeric"
                        maxLength={11}
                        value={data.phone}
                        onChange={(event) => setData('phone', event.target.value.replace(/\D/g, '').slice(0, 11))}
                    />
                    <InputError message={errors.phone} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="email">Email (optional)</Label>
                    <Input id="email" type="email" value={data.email} onChange={(event) => setData('email', event.target.value)} />
                    <InputError message={errors.email} />
                </div>

                <h2 className="pt-2 font-medium">Premise address</h2>
                {([
                    ['street', 'Street'],
                    ['barangay', 'Barangay'],
                    ['city', 'City'],
                    ['province', 'Province'],
                ] as const).map(([field, label]) => (
                    <div key={field} className="space-y-1">
                        <Label htmlFor={field}>{label}</Label>
                        <Input id={field} value={data[field]} onChange={(event) => setData(field, event.target.value)} />
                        <InputError message={errors[field]} />
                    </div>
                ))}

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
