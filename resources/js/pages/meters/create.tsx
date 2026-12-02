import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useRef, type FormEventHandler } from 'react';

type CustomerTypeOption = { id: number; name: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Meter Readings', href: '/meter-readings' },
    { title: 'Record reading', href: '/meter-readings/create' },
    { title: 'Create meter', href: '/meters/create' },
];

export default function Create({ customerTypes }: { customerTypes: CustomerTypeOption[] }) {
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const installedAtInput = useRef<HTMLInputElement>(null);
    const { data, setData, post, processing, errors } = useForm({
        full_name: '',
        email: '',
        phone: '',
        customer_type_id: '',
        street: '',
        barangay: '',
        city: '',
        province: '',
        installed_at: dateRange.max,
    });

    const openDatePicker = (input: HTMLInputElement | null) => {
        if (input && typeof input.showPicker === 'function') {
            input.showPicker();
        } else {
            input?.focus();
        }
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/meters');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create meter" />

            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Create meter and customer</h1>

                <h2 className="font-medium">Customer information</h2>
                <div className="space-y-1">
                    <Label htmlFor="full_name">Customer name</Label>
                    <Input id="full_name" value={data.full_name} onChange={(event) => setData('full_name', event.target.value)} />
                    <InputError message={errors.full_name} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="email">Email (optional)</Label>
                    <Input id="email" type="email" value={data.email} onChange={(event) => setData('email', event.target.value)} />
                    <InputError message={errors.email} />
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
                    <Label htmlFor="customer_type_id">Customer type</Label>
                    <select
                        id="customer_type_id"
                        value={data.customer_type_id}
                        onChange={(event) => setData('customer_type_id', event.target.value)}
                        className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                    >
                        <option value="">Select a customer type…</option>
                        {customerTypes.map((customerType) => (
                            <option key={customerType.id} value={customerType.id}>
                                {customerType.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.customer_type_id} />
                </div>

                <h2 className="pt-2 font-medium">Premise address</h2>
                <div className="space-y-1">
                    <Label htmlFor="street">Street</Label>
                    <Input id="street" value={data.street} onChange={(event) => setData('street', event.target.value)} />
                    <InputError message={errors.street} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="barangay">Barangay</Label>
                    <Input id="barangay" value={data.barangay} onChange={(event) => setData('barangay', event.target.value)} />
                    <InputError message={errors.barangay} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="city">City</Label>
                    <Input id="city" value={data.city} onChange={(event) => setData('city', event.target.value)} />
                    <InputError message={errors.city} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="province">Province</Label>
                    <Input id="province" value={data.province} onChange={(event) => setData('province', event.target.value)} />
                    <InputError message={errors.province} />
                </div>

                <h2 className="pt-2 font-medium">Meter information</h2>
                <p className="text-muted-foreground text-sm">The meter number will be generated automatically.</p>
                <div className="space-y-1">
                    <Label htmlFor="installed_at">Installation date</Label>
                    <div className="relative">
                        <Input
                            ref={installedAtInput}
                            id="installed_at"
                            type="date"
                            min={dateRange.min}
                            max={dateRange.max}
                            value={data.installed_at}
                            onChange={(event) => setData('installed_at', event.target.value)}
                            className="pr-10"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Choose installation date"
                            className="text-muted-foreground absolute top-1/2 right-1 -translate-y-1/2"
                            onClick={() => openDatePicker(installedAtInput.current)}
                        >
                            <CalendarDays aria-hidden="true" />
                        </Button>
                    </div>
                    <InputError message={errors.installed_at} />
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing || customerTypes.length === 0}>
                        Save meter
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/meter-readings/create">Cancel</Link>
                    </Button>
                </div>
                {customerTypes.length === 0 && (
                    <p className="text-muted-foreground text-sm">Add a customer type before creating a customer and meter.</p>
                )}
            </form>
        </AppLayout>
    );
}
