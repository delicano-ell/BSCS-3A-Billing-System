import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, Sparkles, Zap } from 'lucide-react';
import type { FormEventHandler } from 'react';

type CustomerTypeOption = { id: number; name: string };

type Props = {
    open: boolean;
    customerTypes: CustomerTypeOption[];
    meterNumber: string;
};

export default function CreateMeterDialog({ open, customerTypes, meterNumber }: Props) {
    const dateRange = dateRangeFromTodayThroughNextMonth();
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

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        post('/meters');
    };

    const returnToReading = () => router.get('/meter-readings/create');

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) {
                    returnToReading();
                }
            }}
        >
            <DialogContent
                overlayClassName="bg-black/70 backdrop-blur-md"
                className="border-border bg-background max-h-[calc(100dvh-2rem)] w-[calc(100vw-2rem)] max-w-2xl grid-cols-1 gap-0 overflow-y-auto p-6 [-ms-overflow-style:none] [scrollbar-width:none] sm:rounded-2xl [&::-webkit-scrollbar]:hidden"
            >
                <nav aria-label="Breadcrumb" className="flex min-w-0 items-center gap-2 border-b pr-8 pb-4 text-xs">
                    <Link
                        href="/meter-readings/create"
                        className="text-muted-foreground hover:text-foreground inline-flex shrink-0 items-center gap-1"
                    >
                        <ArrowLeft aria-hidden="true" className="size-3.5" />
                        Back
                    </Link>
                    <span aria-hidden="true" className="h-4 border-l" />
                    <Link href="/meter-readings" className="text-muted-foreground hover:text-foreground truncate">
                        Meter Readings
                    </Link>
                    <ChevronRight aria-hidden="true" className="text-muted-foreground size-3 shrink-0" />
                    <Link href="/meter-readings/create" className="text-muted-foreground hover:text-foreground truncate">
                        Record reading
                    </Link>
                    <ChevronRight aria-hidden="true" className="text-muted-foreground size-3 shrink-0" />
                    <span aria-current="page" className="truncate font-medium">
                        Create meter
                    </span>
                </nav>

                <DialogHeader className="mt-5 mb-5 min-w-0 flex-row items-start gap-3 space-y-0 pr-6 text-left">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-blue-500/30 bg-blue-500/10 text-blue-400">
                        <Zap aria-hidden="true" className="size-4" />
                    </span>
                    <div className="space-y-1">
                        <DialogTitle>Create meter and customer</DialogTitle>
                        <DialogDescription>Register a new customer account, service premise address, and meter installation.</DialogDescription>
                    </div>
                </DialogHeader>

                <form onSubmit={submit} className="w-full min-w-0 space-y-5">
                    <section className="space-y-4">
                        <h2 className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Customer information</h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="full_name">
                                    Customer name <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="full_name"
                                    placeholder="e.g. Juan Dela Cruz"
                                    value={data.full_name}
                                    onChange={(event) => setData('full_name', event.target.value)}
                                />
                                <InputError message={errors.full_name} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="customer_type_id">
                                    Customer type <span className="text-red-500">*</span>
                                </Label>
                                <select
                                    id="customer_type_id"
                                    value={data.customer_type_id}
                                    onChange={(event) => setData('customer_type_id', event.target.value)}
                                    className="border-input bg-background focus-visible:ring-ring h-9 w-full min-w-0 rounded-md border px-3 text-sm outline-none focus-visible:ring-2"
                                >
                                    <option value="">Select a customer type...</option>
                                    {customerTypes.map((customerType) => (
                                        <option key={customerType.id} value={customerType.id}>
                                            {customerType.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.customer_type_id} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="email">
                                    Email <span className="text-muted-foreground font-normal">(optional)</span>
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    placeholder="customer@example.com"
                                    value={data.email}
                                    onChange={(event) => setData('email', event.target.value)}
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="phone">
                                    Phone <span className="text-muted-foreground font-normal">(optional)</span>
                                </Label>
                                <Input
                                    id="phone"
                                    inputMode="numeric"
                                    maxLength={11}
                                    placeholder="+63 912 345 6789"
                                    value={data.phone}
                                    onChange={(event) => setData('phone', event.target.value.replace(/\D/g, '').slice(0, 11))}
                                />
                                <InputError message={errors.phone} />
                            </div>
                        </div>
                    </section>

                    <section className="space-y-4 border-t pt-4">
                        <h2 className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Premise address</h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="street">Street</Label>
                                <Input
                                    id="street"
                                    placeholder="House / Lot No., Street Name"
                                    value={data.street}
                                    onChange={(event) => setData('street', event.target.value)}
                                />
                                <InputError message={errors.street} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="barangay">Barangay</Label>
                                <Input
                                    id="barangay"
                                    placeholder="Barangay"
                                    value={data.barangay}
                                    onChange={(event) => setData('barangay', event.target.value)}
                                />
                                <InputError message={errors.barangay} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="city">City</Label>
                                <Input
                                    id="city"
                                    placeholder="City / Municipality"
                                    value={data.city}
                                    onChange={(event) => setData('city', event.target.value)}
                                />
                                <InputError message={errors.city} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="province">Province</Label>
                                <Input
                                    id="province"
                                    placeholder="Province"
                                    value={data.province}
                                    onChange={(event) => setData('province', event.target.value)}
                                />
                                <InputError message={errors.province} />
                            </div>
                        </div>
                    </section>

                    <section className="space-y-4 border-t pt-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Meter information</h2>
                            <span className="inline-flex items-center gap-1.5 rounded-md border border-blue-500/30 bg-blue-500/5 px-2.5 py-1.5 text-[11px] text-blue-400">
                                <Sparkles aria-hidden="true" className="size-3.5" />
                                The meter number will be generated automatically
                            </span>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="installed_at">Installation date</Label>
                                <Input
                                    id="installed_at"
                                    type="date"
                                    min={dateRange.min}
                                    max={dateRange.max}
                                    value={data.installed_at}
                                    onChange={(event) => setData('installed_at', event.target.value)}
                                />
                                <InputError message={errors.installed_at} />
                            </div>
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="meter_number_preview">Assigned Meter ID</Label>
                                <div className="relative">
                                    <Input
                                        id="meter_number_preview"
                                        readOnly
                                        value={meterNumber}
                                        className="border-dashed pr-28 font-mono text-xs font-semibold"
                                    />
                                    <span className="text-muted-foreground pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs">
                                        Auto-generated
                                    </span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                        <Button type="button" variant="outline" asChild>
                            <Link href="/meter-readings/create">Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={processing || customerTypes.length === 0}>
                            Create meter
                        </Button>
                    </div>
                    {customerTypes.length === 0 && (
                        <p className="text-muted-foreground text-sm">Add a customer type before creating a customer and meter.</p>
                    )}
                </form>
            </DialogContent>
        </Dialog>
    );
}
