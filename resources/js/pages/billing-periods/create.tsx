import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Billing Periods', href: '/billing-periods' },
    { title: 'Create period', href: '/billing-periods/create' },
];

export default function Create() {
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const { data, setData, post, processing, errors } = useForm({
        period_start: '',
        period_end: '',
        due_date: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/billing-periods');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create billing period" />
            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Create billing period</h1>
                <p className="text-muted-foreground text-sm">Enter the billing dates manually. The due date must be on or after the period end.</p>
                <div className="space-y-1">
                    <Label htmlFor="period_start">Period start</Label>
                    <Input
                        id="period_start"
                        type="date"
                        min={dateRange.min}
                        max={dateRange.max}
                        value={data.period_start}
                        onChange={(event) => setData('period_start', event.target.value)}
                    />
                    <InputError message={errors.period_start} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="period_end">Period end</Label>
                    <Input
                        id="period_end"
                        type="date"
                        min={data.period_start || dateRange.min}
                        max={dateRange.max}
                        value={data.period_end}
                        onChange={(event) => setData('period_end', event.target.value)}
                    />
                    <InputError message={errors.period_end} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="due_date">Due date</Label>
                    <Input
                        id="due_date"
                        type="date"
                        min={data.period_end || dateRange.min}
                        max={dateRange.max}
                        value={data.due_date}
                        onChange={(event) => setData('due_date', event.target.value)}
                    />
                    <InputError message={errors.due_date} />
                </div>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Save period
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/billing-periods">Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
