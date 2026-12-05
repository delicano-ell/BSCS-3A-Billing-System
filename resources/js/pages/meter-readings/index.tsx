import InputError from '@/components/input-error';
import CreateMeterDialog from '@/components/meters/create-meter-dialog';
import ScrollableTable from '@/components/scrollable-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Activity, CheckCircle2, Clock3, Gauge, LockKeyhole, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import type { FormEvent, FormEventHandler } from 'react';
import { useEffect, useRef, useState } from 'react';

type Reading = {
    id: number;
    meter_id: number;
    meter_number: string;
    customer_name: string;
    previous_reading: string;
    current_reading: string;
    consumption_kwh: string;
    reading_date: string;
    is_billed: boolean;
    is_disconnected: boolean;
};

type PageLink = { url: string | null; label: string; active: boolean };
type PendingReading = {
    id: number;
    meter_id: number;
    meter_number: string;
    customer_name: string;
    reading_month: string;
};
type ReadingStatus = 'all' | 'unbilled' | 'billed';
type MeterOption = {
    id: number;
    label: string;
    last_reading: string;
    installed_at: string;
    has_readings: boolean;
    first_reading_date: string | null;
};

type Props = {
    readings: { data: Reading[]; links: PageLink[] };
    pendingReadings: PendingReading[];
    search: string;
    status: ReadingStatus;
    stats: { totalKwh: number | string; unbilledCount: number; billedCount: number };
    createForm?: { meters: MeterOption[]; selectedMeterId: number | null; selectedTaskId: number | null };
    showCreateDialog?: boolean;
    createMeterForm?: { customerTypes: { id: number; name: string }[]; meterNumber: string };
    showCreateMeterDialog?: boolean;
    success?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Meter Readings', href: '/meter-readings' }];

const formatNumber = (value: string | number) => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function Index({
    readings,
    pendingReadings,
    search: initialSearch,
    status,
    stats,
    createForm,
    showCreateDialog = false,
    createMeterForm,
    showCreateMeterDialog = false,
    success,
}: Props) {
    const { errors: pageErrors } = usePage<{ errors: Record<string, string> }>().props;
    const { isAdmin } = useRole();
    const getInitials = useInitials();
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const createFormSignature = createForm ? `${createForm.selectedMeterId ?? ''}:${createForm.selectedTaskId ?? ''}` : null;
    const initializedCreateFormSignature = useRef<string | null>(null);
    const [search, setSearch] = useState(initialSearch);
    const [createDialogOpen, setCreateDialogOpen] = useState(showCreateDialog);
    const initialMeter = createForm?.meters.find((meter) => meter.id === createForm.selectedMeterId);
    const {
        data: readingData,
        setData: setReadingData,
        post,
        processing,
        errors,
    } = useForm({
        meter_id: createForm?.selectedMeterId ? String(createForm.selectedMeterId) : '',
        task_id: createForm?.selectedTaskId ? String(createForm.selectedTaskId) : '',
        current_reading: '',
        reading_date: initialMeter?.first_reading_date ?? dateRange.max,
    });

    useEffect(() => {
        setCreateDialogOpen(showCreateDialog);
        if (!showCreateDialog || !createForm) {
            initializedCreateFormSignature.current = null;
            return;
        }
        if (initializedCreateFormSignature.current === createFormSignature) {
            return;
        }

        initializedCreateFormSignature.current = createFormSignature;
        const selectedMeter = createForm.meters.find((meter) => meter.id === createForm.selectedMeterId);
        setReadingData({
            meter_id: createForm.selectedMeterId ? String(createForm.selectedMeterId) : '',
            task_id: createForm.selectedTaskId ? String(createForm.selectedTaskId) : '',
            current_reading: '',
            reading_date: selectedMeter?.first_reading_date ?? dateRange.max,
        });
    }, [showCreateDialog, createForm, createFormSignature, dateRange.max, setReadingData]);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/meter-readings', { search, status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const changeStatus = (nextStatus: ReadingStatus) => {
        router.get('/meter-readings', { search: initialSearch, status: nextStatus }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const closeCreateDialog = () => {
        setCreateDialogOpen(false);
        if (showCreateDialog) {
            router.get('/meter-readings', { search: initialSearch, status }, { preserveState: true, preserveScroll: true, replace: true });
        }
    };

    const submitReading: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        post('/meter-readings');
    };

    const selectedMeter = createForm?.meters.find((meter) => String(meter.id) === readingData.meter_id);
    const firstReadingDate = selectedMeter?.first_reading_date ?? null;
    const used =
        selectedMeter && readingData.current_reading !== ''
            ? (Number(readingData.current_reading) - Number(selectedMeter.last_reading)).toFixed(2)
            : '0.00';

    const exportParams = new URLSearchParams({ status });
    if (initialSearch) {
        exportParams.set('search', initialSearch);
    }

    const statusFilters: { value: ReadingStatus; label: string; count: number }[] = [
        { value: 'all', label: 'All', count: stats.unbilledCount + stats.billedCount },
        { value: 'unbilled', label: 'Unbilled', count: stats.unbilledCount },
        { value: 'billed', label: 'Billed', count: stats.billedCount },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={showCreateMeterDialog ? 'Create meter' : createDialogOpen ? 'Record meter reading' : 'Meter Readings'} />

            <div className="w-0 min-w-full space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Meter Readings</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Monitor customer consumption, record new meter cycles, and audit billing status.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button asChild>
                            <Link href="/meter-readings/create">
                                <Plus aria-hidden="true" />
                                Record reading
                            </Link>
                        </Button>
                    </div>
                </div>

                {success && (
                    <p role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">
                        {success}
                    </p>
                )}

                <section aria-label="Meter reading summary" className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Total kWh Recorded</p>
                            <span className="rounded-md bg-blue-500/10 p-2 text-blue-400">
                                <Activity aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold">
                            {formatNumber(stats.totalKwh)} <span className="text-muted-foreground text-xs font-normal">kWh</span>
                        </p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Unbilled Readings</p>
                            <span className="rounded-md bg-amber-500/10 p-2 text-amber-400">
                                <Clock3 aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold">
                            {stats.unbilledCount} <span className="text-muted-foreground text-xs font-normal">pending invoice</span>
                        </p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <div className="flex items-center justify-between">
                            <p className="text-muted-foreground text-sm">Billed &amp; Locked</p>
                            <span className="rounded-md bg-emerald-500/10 p-2 text-emerald-400">
                                <CheckCircle2 aria-hidden="true" className="size-4" />
                            </span>
                        </div>
                        <p className="mt-3 text-2xl font-semibold">
                            {stats.billedCount} <span className="text-muted-foreground text-xs font-normal">finalized cycles</span>
                        </p>
                    </div>
                </section>

                {pendingReadings.length > 0 && (
                    <section className="space-y-3">
                        <div>
                            <h2 className="text-lg font-semibold">Pending monthly readings</h2>
                            <p className="text-muted-foreground text-sm">
                                These reminders are generated automatically. Enter the actual meter value to complete each one.
                            </p>
                        </div>
                        <ScrollableTable>
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="p-3">Month</th>
                                        <th className="p-3">Meter</th>
                                        <th className="p-3">Customer</th>
                                        <th className="p-3">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {pendingReadings.map((task) => (
                                        <tr key={task.id} className="border-t">
                                            <td className="p-3">{task.reading_month}</td>
                                            <td className="p-3">{task.meter_number}</td>
                                            <td className="p-3">{task.customer_name}</td>
                                            <td className="p-3">
                                                <Button size="sm" asChild>
                                                    <Link href={`/meter-readings/create?meter_id=${task.meter_id}&task_id=${task.id}`}>
                                                        Record reading
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </ScrollableTable>
                    </section>
                )}

                {pageErrors.reading && (
                    <p role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        {pageErrors.reading}
                    </p>
                )}

                <section aria-label="Meter readings" className="bg-card overflow-hidden rounded-xl border">
                    <div className="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center lg:justify-between">
                        <form onSubmit={submitSearch} className="relative w-full max-w-md">
                            <Search aria-hidden="true" className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search customer, meter, or reading date..."
                                aria-label="Search meter readings"
                                className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 w-full rounded-md border py-1 pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:ring-2"
                            />
                            <button type="submit" className="sr-only">
                                Search
                            </button>
                        </form>

                        <div
                            className="bg-background flex w-fit items-center gap-1 rounded-lg border p-1"
                            role="tablist"
                            aria-label="Filter readings by billing status"
                        >
                            {statusFilters.map((filter) => (
                                <button
                                    key={filter.value}
                                    type="button"
                                    role="tab"
                                    aria-selected={status === filter.value}
                                    onClick={() => changeStatus(filter.value)}
                                    className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                        status === filter.value
                                            ? 'bg-muted text-foreground'
                                            : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                    }`}
                                >
                                    {filter.label}
                                    <span className="bg-muted ml-1.5 rounded-full px-1.5 py-0.5 text-[10px]">{filter.count}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    <ScrollableTable>
                        <table className="w-full min-w-[980px] text-sm">
                            <thead className="bg-muted/30 text-muted-foreground text-left text-[11px] font-medium tracking-wide uppercase">
                                <tr>
                                    <th className="p-3">Date</th>
                                    <th className="p-3">Meter</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3 text-right">Previous</th>
                                    <th className="p-3 text-right">Current</th>
                                    <th className="p-3 text-right">kWh used</th>
                                    <th className="p-3">Status</th>
                                    {isAdmin && <th className="w-[280px] p-3 text-right">Actions</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {readings.data.map((reading) => (
                                    <tr key={reading.id} className="hover:bg-muted/20 border-t transition-colors">
                                        <td className="px-3 py-4 font-medium">{reading.reading_date}</td>
                                        <td className="px-3 py-4">
                                            <span className="bg-muted/40 rounded-md border px-2 py-1 font-mono text-xs">{reading.meter_number}</span>
                                            {reading.is_disconnected && (
                                                <Badge variant="destructive" className="ml-2">
                                                    Disconnected
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-3 py-4">
                                            <div className="flex items-center gap-2.5">
                                                <span className="flex size-7 shrink-0 items-center justify-center rounded-full border border-blue-500/30 bg-blue-500/10 text-[10px] font-semibold text-blue-300">
                                                    {getInitials(reading.customer_name)}
                                                </span>
                                                <span className="font-medium">{reading.customer_name}</span>
                                            </div>
                                        </td>
                                        <td className="px-3 py-4 text-right tabular-nums">{formatNumber(reading.previous_reading)}</td>
                                        <td className="px-3 py-4 text-right tabular-nums">{formatNumber(reading.current_reading)}</td>
                                        <td className="px-3 py-4 text-right">
                                            <span className="rounded-md bg-blue-500/10 px-2 py-1 font-medium text-blue-300 tabular-nums">
                                                {formatNumber(reading.consumption_kwh)} kWh
                                            </span>
                                        </td>
                                        <td className="px-3 py-4">
                                            {reading.is_billed ? (
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-400">
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                    Billed
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-500/30 bg-amber-500/10 px-2.5 py-1 text-xs font-medium text-amber-400">
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                    Unbilled
                                                </span>
                                            )}
                                        </td>
                                        {isAdmin && (
                                            <td className="w-[280px] px-3 py-4">
                                                <div className="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-7 w-24 shrink-0 justify-center gap-1 px-2 text-xs"
                                                        asChild
                                                    >
                                                        <Link href={`/meters/${reading.meter_id}/edit`}>
                                                            <Gauge aria-hidden="true" />
                                                            Edit meter
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-7 w-16 shrink-0 justify-center gap-1 px-2 text-xs"
                                                        asChild
                                                    >
                                                        <Link href={`/meter-readings/${reading.id}/edit`}>
                                                            <Pencil aria-hidden="true" />
                                                            Edit
                                                        </Link>
                                                    </Button>
                                                    {reading.is_billed ? (
                                                        <span
                                                            className="text-muted-foreground inline-flex h-7 w-[72px] shrink-0 items-center justify-center gap-1 text-xs"
                                                            title="Billed readings cannot be deleted"
                                                        >
                                                            <LockKeyhole aria-hidden="true" className="size-3.5" />
                                                            Locked
                                                        </span>
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 w-[72px] shrink-0 justify-center gap-1 border-red-500/30 px-2 text-xs text-red-400 hover:bg-red-500/10 hover:text-red-300"
                                                            onClick={() => {
                                                                if (window.confirm('Delete this meter reading? This cannot be undone.')) {
                                                                    router.delete(`/meter-readings/${reading.id}`);
                                                                }
                                                            }}
                                                        >
                                                            <Trash2 aria-hidden="true" />
                                                            Delete
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {readings.data.length === 0 && (
                                    <tr>
                                        <td colSpan={isAdmin ? 8 : 7} className="text-muted-foreground p-8 text-center">
                                            No readings match this filter.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </ScrollableTable>

                    <div className="flex flex-wrap gap-1 border-t p-3">
                        {readings.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded border px-3 py-1 text-sm ${
                                        link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="text-muted-foreground rounded border px-3 py-1 text-sm"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                        )}
                    </div>
                </section>
            </div>

            <Dialog
                open={createDialogOpen}
                onOpenChange={(open) => {
                    if (open) {
                        setCreateDialogOpen(true);
                    } else {
                        closeCreateDialog();
                    }
                }}
            >
                {createForm && (
                    <DialogContent
                        overlayClassName="bg-black/70 backdrop-blur-md"
                        className="border-border bg-background max-h-[calc(100dvh-2rem)] w-[calc(100vw-2rem)] max-w-lg min-w-0 grid-cols-1 gap-0 overflow-y-auto p-6 sm:rounded-2xl"
                    >
                        <DialogHeader className="mb-5 min-w-0 flex-row items-start gap-3 space-y-0 pr-6 text-left">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-blue-500/30 bg-blue-500/10 text-blue-400">
                                <Gauge aria-hidden="true" className="size-4" />
                            </span>
                            <div className="space-y-1">
                                <DialogTitle>Record meter reading</DialogTitle>
                                <DialogDescription>Enter the current meter reading to calculate consumption for this cycle.</DialogDescription>
                            </div>
                        </DialogHeader>

                        <form onSubmit={submitReading} className="w-full min-w-0 space-y-5">
                            {success && (
                                <p role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">
                                    {success}
                                </p>
                            )}

                            <div className="min-w-0 space-y-2">
                                <Label htmlFor="meter_id">Meter</Label>
                                <div
                                    className={`grid min-w-0 gap-2 ${
                                        isAdmin
                                            ? 'grid-cols-1 sm:grid-cols-[minmax(0,1fr)_116px_96px]'
                                            : 'grid-cols-1 sm:grid-cols-[minmax(0,1fr)_116px]'
                                    }`}
                                >
                                    <select
                                        id="meter_id"
                                        value={readingData.meter_id}
                                        onChange={(event) => {
                                            const meterId = event.target.value;
                                            const meter = createForm.meters.find((option) => String(option.id) === meterId);
                                            setReadingData({
                                                ...readingData,
                                                meter_id: meterId,
                                                task_id: meterId === readingData.meter_id ? readingData.task_id : '',
                                                reading_date: meter?.first_reading_date ?? dateRange.max,
                                            });
                                        }}
                                        className="border-input bg-background focus-visible:ring-ring h-9 w-full min-w-0 rounded-md border px-3 text-sm outline-none focus-visible:ring-2"
                                    >
                                        <option value="">Select a meter...</option>
                                        {createForm.meters.map((meter) => (
                                            <option key={meter.id} value={meter.id}>
                                                {meter.label}
                                            </option>
                                        ))}
                                    </select>
                                    <Button type="button" variant="outline" size="sm" className="h-9 w-full gap-1 px-2 text-xs" asChild>
                                        <Link href="/meters/create">
                                            <Plus aria-hidden="true" />
                                            Create meter
                                        </Link>
                                    </Button>
                                    {isAdmin && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-9 w-full border-red-500/30 px-2 text-xs text-red-400 hover:bg-red-500/10 hover:text-red-300"
                                            disabled={!readingData.meter_id}
                                            onClick={() => {
                                                const meter = createForm.meters.find((option) => String(option.id) === readingData.meter_id);
                                                if (meter && window.confirm(`Delete meter "${meter.label}"? This cannot be undone.`)) {
                                                    router.delete(`/meters/${meter.id}`);
                                                }
                                            }}
                                        >
                                            Delete meter
                                        </Button>
                                    )}
                                </div>
                                <InputError message={errors.meter_id} />
                                <InputError message={pageErrors.meter} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="current_reading">Current reading (kWh)</Label>
                                <div className="relative">
                                    <Input
                                        id="current_reading"
                                        type="number"
                                        step="0.01"
                                        placeholder="0.00"
                                        className="pr-14"
                                        value={readingData.current_reading}
                                        onChange={(event) => setReadingData('current_reading', event.target.value)}
                                    />
                                    <span className="text-muted-foreground pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs">
                                        kWh
                                    </span>
                                </div>
                                <InputError message={errors.current_reading} />
                            </div>

                            <div className="bg-muted/20 grid grid-cols-3 gap-3 rounded-lg border p-3">
                                <div>
                                    <p className="text-muted-foreground text-[10px] tracking-wide uppercase">Previous</p>
                                    <p className="mt-1 font-mono text-xs">{selectedMeter?.last_reading ?? '0.00'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-[10px] tracking-wide uppercase">Current</p>
                                    <p className="mt-1 font-mono text-xs">
                                        {readingData.current_reading === '' ? '—' : formatNumber(readingData.current_reading)}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="text-muted-foreground text-[10px] tracking-wide uppercase">kWh used</p>
                                    <p className="mt-1 font-mono text-xs font-semibold text-blue-400">{formatNumber(used)} kWh</p>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="reading_date">Reading date</Label>
                                <Input
                                    id="reading_date"
                                    type="date"
                                    min={firstReadingDate ?? dateRange.min}
                                    max={firstReadingDate ?? dateRange.max}
                                    value={readingData.reading_date}
                                    onChange={(event) => setReadingData('reading_date', event.target.value)}
                                />
                                {firstReadingDate && (
                                    <p className="text-muted-foreground text-xs">The first reading date must match the meter installation date.</p>
                                )}
                                <InputError message={errors.reading_date} />
                            </div>

                            <div className="flex justify-end gap-2 border-t pt-3">
                                <Button type="button" variant="secondary" onClick={closeCreateDialog}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Save
                                </Button>
                            </div>
                        </form>
                    </DialogContent>
                )}
            </Dialog>
            {createMeterForm && (
                <CreateMeterDialog
                    open={showCreateMeterDialog}
                    customerTypes={createMeterForm.customerTypes}
                    meterNumber={createMeterForm.meterNumber}
                />
            )}
        </AppLayout>
    );
}
