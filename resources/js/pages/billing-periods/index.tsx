import { Button } from '@/components/ui/button';
import ScrollableTable from '@/components/scrollable-table';
import { useRole } from '@/hooks/use-role';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

type Period = { id: number; period_start: string; period_end: string; due_date: string; bills_count: number };
type PageLink = { url: string | null; label: string; active: boolean };
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Billing Periods', href: '/billing-periods' }];

export default function Index({ periods }: { periods: { data: Period[]; links: PageLink[] } }) {
    const { isAdmin } = useRole();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Billing periods" />
            <div className="p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-semibold">Billing periods</h1>
                    {isAdmin ? (
                        <Button asChild>
                            <Link href="/billing-periods/create">Create billing period</Link>
                        </Button>
                    ) : (
                        <p className="text-muted-foreground text-sm">Ask an admin to create a billing period.</p>
                    )}
                </div>
                <ScrollableTable>
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3">Start date</th>
                                <th className="p-3">End date</th>
                                <th className="p-3">Due date</th>
                                <th className="p-3 text-right">Bills</th>
                            </tr>
                        </thead>
                        <tbody>
                            {periods.data.map((period) => (
                                <tr key={period.id} className="border-t">
                                    <td className="p-3">{period.period_start}</td>
                                    <td className="p-3">{period.period_end}</td>
                                    <td className="p-3">{period.due_date}</td>
                                    <td className="p-3 text-right">{period.bills_count}</td>
                                </tr>
                            ))}
                            {periods.data.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground p-6 text-center">
                                        No billing periods yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </ScrollableTable>
                <div className="mt-4 flex flex-wrap gap-1">
                    {periods.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : ''}`}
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
            </div>
        </AppLayout>
    );
}
