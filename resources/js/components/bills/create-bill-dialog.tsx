import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useRole } from '@/hooks/use-role';
import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, CircleDollarSign } from 'lucide-react';
import type { FormEventHandler } from 'react';

type Period = { id: number; period_start: string; period_end: string; label: string };
type Reading = { id: number; reading_date: string; label: string };
type Props = {
    open: boolean;
    periods: Period[];
    readings: Reading[];
    search: string;
    status: string;
};

export default function CreateBillDialog({ open, periods, readings, search, status }: Props) {
    const { isAdmin } = useRole();
    const { data, setData, post, processing, errors } = useForm({
        billing_period_id: '',
        meter_reading_id: '',
    });

    const selectedPeriod = periods.find((period) => String(period.id) === data.billing_period_id);
    const eligibleReadings = selectedPeriod
        ? readings.filter((reading) => reading.reading_date >= selectedPeriod.period_start && reading.reading_date <= selectedPeriod.period_end)
        : [];

    const returnToBills = () => {
        router.get('/bills', { search, status }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        post('/bills');
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) {
                    returnToBills();
                }
            }}
        >
            <DialogContent
                overlayClassName="bg-black/70 backdrop-blur-md"
                className="border-border bg-background w-[calc(100vw-2rem)] max-w-lg min-w-0 grid-cols-1 gap-0 p-6 sm:rounded-2xl"
            >
                <nav aria-label="Breadcrumb" className="mb-4 flex items-center gap-1.5">
                    <Link href="/bills" className="text-muted-foreground hover:text-foreground rounded-l-md border px-2 py-1 text-[11px]">
                        Bills
                    </Link>
                    <ChevronRight aria-hidden="true" className="text-muted-foreground size-3" />
                    <span aria-current="page" className="rounded-r-md border px-2 py-1 text-[11px] font-semibold">
                        Create Bill
                    </span>
                </nav>

                <DialogHeader className="mb-4 min-w-0 flex-row items-start gap-3 border-b pr-6 pb-4 text-left">
                    <span className="mt-1 flex size-8 shrink-0 items-center justify-center rounded-lg border border-blue-500/30 bg-blue-500/10 text-blue-400">
                        <CircleDollarSign aria-hidden="true" className="size-4" />
                    </span>
                    <div className="space-y-1">
                        <DialogTitle>Create Bill</DialogTitle>
                        <DialogDescription>Select a billing period and an unbilled meter reading to generate an invoice.</DialogDescription>
                    </div>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    {periods.length === 0 ? (
                        <div className="space-y-3">
                            {isAdmin ? (
                                <>
                                    <p className="text-muted-foreground text-sm">Create a billing period with its start, end, and due dates first.</p>
                                    <Button type="button" asChild>
                                        <Link href="/billing-periods/create">Create billing period</Link>
                                    </Button>
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">Ask an admin to create a billing period.</p>
                            )}
                        </div>
                    ) : (
                        <>
                            <div className="space-y-1.5">
                                <label htmlFor="billing_period_id" className="text-sm font-medium">
                                    Billing period
                                </label>
                                <select
                                    id="billing_period_id"
                                    value={data.billing_period_id}
                                    onChange={(event) => {
                                        setData((current) => ({
                                            ...current,
                                            billing_period_id: event.target.value,
                                            meter_reading_id: '',
                                        }));
                                    }}
                                    className="border-input bg-background focus-visible:ring-ring h-10 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-2"
                                >
                                    <option value="">Select a billing period...</option>
                                    {periods.map((period) => (
                                        <option key={period.id} value={period.id}>
                                            {period.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.billing_period_id} />
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="meter_reading_id" className="text-sm font-medium">
                                    Meter reading
                                </label>
                                <select
                                    id="meter_reading_id"
                                    value={data.meter_reading_id}
                                    onChange={(event) => setData('meter_reading_id', event.target.value)}
                                    disabled={!selectedPeriod || eligibleReadings.length === 0}
                                    className="border-input bg-background focus-visible:ring-ring h-10 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-2 disabled:opacity-50"
                                >
                                    <option value="">
                                        {!selectedPeriod
                                            ? 'Select a billing period first...'
                                            : eligibleReadings.length
                                              ? 'Select a meter reading...'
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

                    <div className="flex justify-end gap-2 border-t pt-3">
                        <Button type="button" variant="secondary" onClick={returnToBills}>
                            Cancel
                        </Button>
                        {periods.length > 0 && (
                            <Button type="submit" disabled={processing || !data.billing_period_id || !data.meter_reading_id}>
                                Create Bill
                            </Button>
                        )}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
