import ScrollableTable from '@/components/scrollable-table';
import { Button } from '@/components/ui/button';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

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

type Props = {
    readings: { data: Reading[]; links: PageLink[] };
    pendingReadings: PendingReading[];
    search: string;
    success?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Meter Readings', href: '/meter-readings' }];

export default function Index({ readings, pendingReadings, search: initialSearch, success }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { isAdmin } = useRole();
    const [search, setSearch] = useState(initialSearch);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/meter-readings', { search }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Meter Readings" />

            <div className="w-0 min-w-full p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Meter Readings</h1>
                    <Button asChild>
                        <Link href="/meter-readings/create">Record reading</Link>
                    </Button>
                </div>

                {success && (
                    <p role="status" className="mb-4 rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">
                        {success}
                    </p>
                )}

                {pendingReadings.length > 0 && (
                    <section className="mb-6">
                        <div className="mb-3">
                            <h2 className="text-lg font-semibold">Pending monthly readings</h2>
                            <p className="text-muted-foreground text-sm">
                                These records are generated automatically. Enter the actual meter value to complete each one.
                            </p>
                        </div>
                        <ScrollableTable>
                            <table className="w-full text-sm">
                                <thead className="bg-muted text-left">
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

                <form onSubmit={submitSearch} className="mb-4 flex max-w-xl gap-2">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search customer, meter, or reading date"
                        aria-label="Search meter readings"
                        className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 min-w-0 flex-1 rounded-md border px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2"
                    />
                    <Button type="submit">Search</Button>
                    {initialSearch && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setSearch('');
                                router.get('/meter-readings', {}, { preserveState: true, replace: true });
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </form>

                {errors.reading && (
                    <p role="alert" className="border-destructive/50 text-destructive mb-4 rounded-md border p-3 text-sm">
                        {errors.reading}
                    </p>
                )}

                <ScrollableTable>
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3">Date</th>
                                <th className="p-3">Meter</th>
                                <th className="p-3">Customer</th>
                                <th className="p-3 text-right">Previous</th>
                                <th className="p-3 text-right">Current</th>
                                <th className="p-3 text-right">kWh used</th>
                                {isAdmin && <th className="p-3">Actions</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {readings.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="p-3">{r.reading_date}</td>
                                    <td className="p-3">
                                        <span>{r.meter_number}</span>
                                        {r.is_disconnected && (
                                            <span className="ml-2 inline-flex rounded-full border border-red-300 bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                                                Disconnected
                                            </span>
                                        )}
                                    </td>
                                    <td className="p-3">{r.customer_name}</td>
                                    <td className="p-3 text-right">{r.previous_reading}</td>
                                    <td className="p-3 text-right">{r.current_reading}</td>
                                    <td className="p-3 text-right">{r.consumption_kwh}</td>
                                    {isAdmin && (
                                        <td className="p-3">
                                            <div className="flex items-center gap-2">
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={`/meters/${r.meter_id}/edit`}>Edit meter</Link>
                                                </Button>
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={`/meter-readings/${r.id}/edit`}>Edit</Link>
                                                </Button>
                                                {r.is_billed ? (
                                                    <span className="text-muted-foreground text-xs">Billed readings cannot be deleted</span>
                                                ) : (
                                                    <Button
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() => {
                                                            if (window.confirm('Delete this meter reading? This cannot be undone.')) {
                                                                router.delete(`/meter-readings/${r.id}`);
                                                            }
                                                        }}
                                                    >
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
                                    <td colSpan={isAdmin ? 7 : 6} className="text-muted-foreground p-6 text-center">
                                        No readings yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </ScrollableTable>

                <div className="mt-4 flex flex-wrap gap-1">
                    {readings.links.map((link, i) =>
                        link.url ? (
                            <Link
                                key={i}
                                href={link.url}
                                className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                key={i}
                                className="text-muted-foreground rounded border px-3 py-1 text-sm"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ),
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
