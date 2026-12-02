import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useRef, type FormEventHandler } from 'react';

type MeterOption = { id: number; label: string; last_reading: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Meter Readings', href: '/meter-readings' },
    { title: 'Record reading', href: '/meter-readings/create' },
];

export default function Create({
    meters,
    selectedMeterId,
    selectedTaskId,
    success,
}: {
    meters: MeterOption[];
    selectedMeterId: number | null;
    selectedTaskId: number | null;
    success?: string | null;
}) {
    const { isAdmin } = useRole();
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const readingDateInput = useRef<HTMLInputElement>(null);
    const { errors: pageErrors } = usePage<{ errors: Record<string, string> }>().props;
    const { data, setData, post, processing, errors } = useForm({
        meter_id: selectedMeterId ? String(selectedMeterId) : '',
        task_id: selectedTaskId ? String(selectedTaskId) : '',
        current_reading: '',
        reading_date: dateRange.max,
    });

    const selectedMeter = meters.find((meter) => String(meter.id) === data.meter_id);

    const openDatePicker = (input: HTMLInputElement | null) => {
        if (input && typeof input.showPicker === 'function') {
            input.showPicker();
        } else {
            input?.focus();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/meter-readings');
    };

    const deleteSelectedMeter = () => {
        const meter = meters.find((option) => String(option.id) === data.meter_id);
        if (!meter || !window.confirm(`Delete meter "${meter.label}"? This cannot be undone.`)) {
            return;
        }

        router.delete(`/meters/${meter.id}`);
    };

    const used = selectedMeter && data.current_reading !== '' ? (Number(data.current_reading) - Number(selectedMeter.last_reading)).toFixed(2) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Record reading" />

            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Record meter reading</h1>

                {success && (
                    <p role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">
                        {success}
                    </p>
                )}

                <div className="flex items-end gap-2">
                    <div className="min-w-0 flex-1 space-y-1">
                        <Label htmlFor="meter_id">Meter</Label>
                        <select
                            id="meter_id"
                            value={data.meter_id}
                            onChange={(e) => setData('meter_id', e.target.value)}
                            className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                        >
                            <option value="">Select a meter…</option>
                            {meters.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.meter_id} />
                    </div>
                    <Button type="button" variant="outline" asChild>
                        <Link href="/meters/create">Create meter</Link>
                    </Button>
                    {isAdmin && (
                        <Button type="button" variant="destructive" disabled={!data.meter_id} onClick={deleteSelectedMeter}>
                            Delete meter
                        </Button>
                    )}
                </div>
                {pageErrors.meter && <InputError message={pageErrors.meter} />}

                {selectedMeter && <p className="text-muted-foreground text-sm">Previous reading: {selectedMeter.last_reading} kWh</p>}

                <div className="space-y-1">
                    <Label htmlFor="current_reading">Current reading (kWh)</Label>
                    <Input
                        id="current_reading"
                        type="number"
                        step="0.01"
                        value={data.current_reading}
                        onChange={(e) => setData('current_reading', e.target.value)}
                    />
                    <InputError message={errors.current_reading} />
                </div>

                {used !== null && <p className="text-muted-foreground text-sm">Consumption: {used} kWh</p>}

                <div className="space-y-1">
                    <Label htmlFor="reading_date">Reading date</Label>
                    <div className="relative">
                        <Input
                            ref={readingDateInput}
                            id="reading_date"
                            type="date"
                            min={dateRange.min}
                            max={dateRange.max}
                            value={data.reading_date}
                            onChange={(e) => setData('reading_date', e.target.value)}
                            className="pr-10"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Choose reading date"
                            className="text-muted-foreground absolute top-1/2 right-1 -translate-y-1/2"
                            onClick={() => openDatePicker(readingDateInput.current)}
                        >
                            <CalendarDays aria-hidden="true" />
                        </Button>
                    </div>
                    <InputError message={errors.reading_date} />
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/meter-readings">Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
