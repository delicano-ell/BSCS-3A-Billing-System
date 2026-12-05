import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, ChevronRight } from 'lucide-react';
import type { FormEventHandler } from 'react';

type Props = {
    open: boolean;
    search: string;
    status: string;
};

export default function CreatePeriodDialog({ open, search, status }: Props) {
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const { data, setData, post, processing, errors } = useForm({
        period_start: '',
        period_end: '',
        due_date: '',
    });

    const returnToBillingPeriods = () => {
        const params: Record<string, string> = {};
        if (search) params.search = search;
        if (status !== 'all') params.status = status;
        router.get('/billing-periods', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        post('/billing-periods');
    };

    return (
        <>
            <Dialog
                open={open}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen) returnToBillingPeriods();
                }}
            >
                <DialogContent
                    overlayClassName="bg-black/70 backdrop-blur-md"
                    className="border-border bg-background w-[calc(100vw-2rem)] max-w-md min-w-0 grid-cols-1 gap-0 p-6 sm:rounded-2xl"
                >
                    <nav aria-label="Breadcrumb" className="mb-3 flex items-center gap-1.5">
                        <Link
                            href="/billing-periods"
                            className="text-muted-foreground hover:text-foreground rounded-l-md border px-2 py-1 text-[11px]"
                        >
                            Billing Periods
                        </Link>
                        <ChevronRight aria-hidden="true" className="text-muted-foreground size-3" />
                        <span aria-current="page" className="rounded-r-md border px-2 py-1 text-[11px] font-semibold">
                            Create period
                        </span>
                    </nav>

                    <DialogHeader className="mb-4 min-w-0 flex-row items-start gap-3 border-b pr-6 pb-4 text-left">
                        <span className="mt-1 flex size-8 shrink-0 items-center justify-center rounded-lg border border-blue-500/30 bg-blue-500/10 text-blue-400">
                            <CalendarDays aria-hidden="true" className="size-4" />
                        </span>
                        <div className="space-y-1">
                            <DialogTitle>Create billing period</DialogTitle>
                            <DialogDescription>Enter the billing dates manually. The due date must be on or after the period end.</DialogDescription>
                        </div>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-1.5">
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
                        <div className="space-y-1.5">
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
                        <div className="space-y-1.5">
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
                        <div className="flex justify-end gap-2 border-t pt-3">
                            <Button type="button" variant="secondary" onClick={returnToBillingPeriods}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Save period
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
            {open && (
                <div
                    aria-hidden="true"
                    className="bg-secondary text-secondary-foreground fixed right-5 bottom-5 z-[60] rounded-full px-5 py-3 text-sm font-medium shadow-lg"
                >
                    Ask Gemini
                </div>
            )}
        </>
    );
}
