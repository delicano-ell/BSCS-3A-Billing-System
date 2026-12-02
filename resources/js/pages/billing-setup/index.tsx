import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { dateRangeFromTodayThroughNextMonth } from '@/lib/date-limits';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';

type CustomerTypeOption = {
    id: number;
    name: string;
    customers_count: number;
    rate_schedules_count: number;
};
type RateSchedule = {
    id: number;
    customer_type: string;
    effective_from: string;
    effective_to: string | null;
    bills_count: number;
    flat_rate: string | null;
    rateTiers: { min_kwh: string; max_kwh: string | null; rate_per_kwh: string }[];
};
type Props = {
    customerTypes: CustomerTypeOption[];
    rateSchedules: RateSchedule[];
    success?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Billing Setup', href: '/billing-setup' }];
const localDateString = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

export default function Index({ customerTypes, rateSchedules, success }: Props) {
    const dateRange = dateRangeFromTodayThroughNextMonth();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editingScheduleId, setEditingScheduleId] = useState<number | null>(null);
    const [editingCustomerTypeId, setEditingCustomerTypeId] = useState<number | null>(null);
    const {
        data: editCustomerTypeData,
        setData: setEditCustomerTypeData,
        put: putCustomerType,
        processing: updatingCustomerType,
        reset: resetEditCustomerType,
    } = useForm({ name: '' });
    const {
        data: rateData,
        setData: setRateData,
        post: postRateSchedule,
        processing: addingRateSchedule,
        reset: resetRateSchedule,
    } = useForm({
        customer_type: customerTypes[0]?.name ?? '',
        effective_from: dateRange.min,
        rate: '',
    });
    const {
        data: editData,
        setData: setEditData,
        put: putRateSchedule,
        processing: updatingRateSchedule,
        reset: resetEditData,
    } = useForm({
        customer_type: '',
        effective_from: '',
        rate: '',
    });

    useEffect(() => {
        if (!rateData.customer_type && customerTypes.length > 0) {
            setRateData('customer_type', customerTypes[0].name);
        }
    }, [customerTypes, rateData.customer_type, setRateData]);

    const beginEditingCustomerType = (customerType: CustomerTypeOption) => {
        setEditCustomerTypeData('name', customerType.name);
        setEditingCustomerTypeId(customerType.id);
    };

    const cancelEditingCustomerType = () => {
        setEditingCustomerTypeId(null);
        resetEditCustomerType();
    };

    const submitCustomerTypeEdit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (editingCustomerTypeId === null) {
            return;
        }

        putCustomerType(`/billing-setup/customer-types/${editingCustomerTypeId}`, {
            onSuccess: () => {
                setEditingCustomerTypeId(null);
                resetEditCustomerType();
            },
        });
    };

    const submitRateSchedule = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        postRateSchedule('/billing-setup/rates', { onSuccess: () => resetRateSchedule('rate') });
    };

    const beginEditing = (schedule: RateSchedule) => {
        let effectiveFrom = schedule.effective_from;
        if (schedule.bills_count > 0) {
            const nextMonth = new Date();
            nextMonth.setDate(1);
            nextMonth.setMonth(nextMonth.getMonth() + 1);
            const firstOfNextMonth = localDateString(nextMonth);
            const dayAfterScheduleStart = new Date(`${schedule.effective_from}T00:00:00`);
            dayAfterScheduleStart.setDate(dayAfterScheduleStart.getDate() + 1);
            const dayAfterExistingSchedule = localDateString(dayAfterScheduleStart);
            effectiveFrom = firstOfNextMonth > dayAfterExistingSchedule ? firstOfNextMonth : dayAfterExistingSchedule;
        }

        setEditData({
            customer_type: schedule.customer_type,
            effective_from: effectiveFrom,
            rate: schedule.flat_rate ?? '',
        });
        setEditingScheduleId(schedule.id);
    };

    const cancelEditing = () => {
        setEditingScheduleId(null);
        resetEditData();
    };

    const submitRateScheduleEdit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (editingScheduleId === null) {
            return;
        }

        putRateSchedule(`/billing-setup/rates/${editingScheduleId}`, {
            onSuccess: () => {
                setEditingScheduleId(null);
                resetEditData();
            },
        });
    };
    const editingSchedule = rateSchedules.find((schedule) => schedule.id === editingScheduleId);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Billing Setup" />
            <div className="max-w-2xl space-y-6 p-4">
                <h1 className="text-xl font-semibold">Billing Setup</h1>

                {success && (
                    <Alert>
                        <AlertDescription>{success}</AlertDescription>
                    </Alert>
                )}
                {errors.rate_schedule && (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.rate_schedule}</AlertDescription>
                    </Alert>
                )}
                {errors.customer_type_action && (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.customer_type_action}</AlertDescription>
                    </Alert>
                )}

                <section className="space-y-3">
                    <div className="space-y-2">
                        <Label>Customer types</Label>
                        {customerTypes.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No customer types yet.</p>
                        ) : (
                            <div className="space-y-2">
                                {customerTypes.map((customerType) => {
                                    return (
                                        <div key={customerType.id} className="rounded-md border p-3">
                                            {editingCustomerTypeId === customerType.id ? (
                                                <form onSubmit={submitCustomerTypeEdit} className="space-y-2">
                                                    <Label htmlFor={`edit-customer-type-${customerType.id}`}>Customer type name</Label>
                                                    <Input
                                                        id={`edit-customer-type-${customerType.id}`}
                                                        value={editCustomerTypeData.name}
                                                        onChange={(event) =>
                                                            setEditCustomerTypeData(
                                                                'name',
                                                                event.target.value.replace(/[^\p{L} ]/gu, '').slice(0, 30),
                                                            )
                                                        }
                                                        maxLength={30}
                                                        required
                                                    />
                                                    <InputError message={errors.name} />
                                                    <div className="flex gap-2">
                                                        <Button type="submit" size="sm" disabled={updatingCustomerType}>
                                                            Save
                                                        </Button>
                                                        <Button type="button" size="sm" variant="outline" onClick={cancelEditingCustomerType}>
                                                            Cancel
                                                        </Button>
                                                    </div>
                                                </form>
                                            ) : (
                                                <div className="flex flex-wrap items-center justify-between gap-3">
                                                    <div>
                                                        <p className="font-medium">{customerType.name}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {customerType.customers_count} customers · {customerType.rate_schedules_count} rate
                                                            schedules
                                                        </p>
                                                    </div>
                                                    <div className="flex gap-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => beginEditingCustomerType(customerType)}
                                                        >
                                                            Edit
                                                        </Button>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                    <p className="text-muted-foreground text-sm">These options are available when creating a customer and meter.</p>
                </section>

                <section className="space-y-4 border-t pt-6">
                    <div>
                        <h2 className="text-lg font-semibold">Rate schedules</h2>
                        <p className="text-muted-foreground text-sm">
                            Set one flat rate per kWh for each customer type and choose when it takes effect.
                        </p>
                    </div>

                    {editingScheduleId !== null && (
                        <form onSubmit={submitRateScheduleEdit} className="space-y-4 rounded-md border p-4">
                            <h3 className="font-medium">{editingSchedule?.bills_count ? 'Create new rate version' : 'Edit rate schedule'}</h3>
                            {editingSchedule?.bills_count ? (
                                <p className="text-muted-foreground text-sm">
                                    This schedule is used by existing bills. Saving creates a new schedule from the selected date; previous bills keep
                                    their original rates.
                                </p>
                            ) : null}
                            <div className="space-y-1">
                                <Label htmlFor="edit_rate_customer_type">Customer type</Label>
                                <Select value={editData.customer_type} onValueChange={(value) => setEditData('customer_type', value)}>
                                    <SelectTrigger id="edit_rate_customer_type">
                                        <SelectValue placeholder="Select a customer type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {customerTypes.map((customerType) => (
                                            <SelectItem key={customerType.id} value={customerType.name}>
                                                {customerType.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.customer_type} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="edit_effective_from">Effective from</Label>
                                <Input
                                    id="edit_effective_from"
                                    type="date"
                                    min={dateRange.min}
                                    max={dateRange.max}
                                    value={editData.effective_from}
                                    onChange={(event) => setEditData('effective_from', event.target.value)}
                                />
                                <InputError message={errors.effective_from} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="edit_rate">Rate per kWh</Label>
                                <div className="relative">
                                    <span className="text-muted-foreground absolute top-2.5 left-3 text-sm">₱</span>
                                    <Input
                                        id="edit_rate"
                                        type="number"
                                        min="0"
                                        max="999999.9999"
                                        step="0.0001"
                                        value={editData.rate}
                                        onChange={(event) => setEditData('rate', event.target.value)}
                                        className="pl-8"
                                    />
                                </div>
                                <InputError message={errors.rate} />
                            </div>
                            <div className="flex gap-2">
                                <Button type="submit" disabled={updatingRateSchedule}>
                                    {editingSchedule?.bills_count ? 'Save new rate version' : 'Save changes'}
                                </Button>
                                <Button type="button" variant="outline" onClick={cancelEditing}>
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    )}

                    {editingScheduleId === null && (
                        <form onSubmit={submitRateSchedule} className="space-y-4">
                            <div className="space-y-1">
                                <Label htmlFor="rate_customer_type">Customer type</Label>
                                <Select
                                    value={rateData.customer_type}
                                    onValueChange={(value) => setRateData('customer_type', value)}
                                    disabled={customerTypes.length === 0}
                                >
                                    <SelectTrigger id="rate_customer_type">
                                        <SelectValue
                                            placeholder={customerTypes.length === 0 ? 'Add a customer type first' : 'Select a customer type'}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {customerTypes.map((customerType) => (
                                            <SelectItem key={customerType.id} value={customerType.name}>
                                                {customerType.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.customer_type} />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="effective_from">Effective from</Label>
                                <Input
                                    id="effective_from"
                                    type="date"
                                    min={dateRange.min}
                                    max={dateRange.max}
                                    value={rateData.effective_from}
                                    onChange={(event) => setRateData('effective_from', event.target.value)}
                                />
                                <InputError message={errors.effective_from} />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="rate">Rate per kWh</Label>
                                <div className="relative">
                                    <span className="text-muted-foreground absolute top-2.5 left-3 text-sm">₱</span>
                                    <Input
                                        id="rate"
                                        type="number"
                                        min="0"
                                        max="999999.9999"
                                        step="0.0001"
                                        value={rateData.rate}
                                        onChange={(event) => setRateData('rate', event.target.value)}
                                        className="pl-8"
                                    />
                                </div>
                                <InputError message={errors.rate} />
                            </div>

                            <Button type="submit" disabled={addingRateSchedule || customerTypes.length === 0}>
                                Add rate schedule
                            </Button>
                        </form>
                    )}

                    <div className="space-y-2">
                        <h3 className="font-medium">Configured rates</h3>
                        {rateSchedules.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No rate schedules have been configured.</p>
                        ) : (
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted text-left">
                                        <tr>
                                            <th className="p-3">Customer type</th>
                                            <th className="p-3">Effective dates</th>
                                            <th className="p-3">Rates</th>
                                            <th className="p-3">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rateSchedules.map((schedule) => (
                                            <tr key={schedule.id} className="border-t">
                                                <td className="p-3">{schedule.customer_type}</td>
                                                <td className="p-3">
                                                    {schedule.effective_from} – {schedule.effective_to ?? 'Ongoing'}
                                                </td>
                                                <td className="p-3">
                                                    {schedule.flat_rate !== null ? (
                                                        <>₱{schedule.flat_rate} per kWh</>
                                                    ) : schedule.rateTiers.length > 0 ? (
                                                        <ul className="space-y-1">
                                                            {schedule.rateTiers.map((tier) => (
                                                                <li key={`${tier.min_kwh}-${tier.max_kwh ?? 'open'}`}>
                                                                    {tier.max_kwh === null
                                                                        ? `${tier.min_kwh}+ kWh`
                                                                        : `${tier.min_kwh}–${tier.max_kwh} kWh`}
                                                                    : ₱{tier.rate_per_kwh} per kWh
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    ) : (
                                                        'No rates configured'
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    <div className="flex flex-col items-start gap-2">
                                                        <Button type="button" size="sm" variant="outline" onClick={() => beginEditing(schedule)}>
                                                            Edit
                                                        </Button>
                                                        {schedule.bills_count > 0 ? (
                                                            <span className="text-muted-foreground text-xs">
                                                                Cannot delete: used by {schedule.bills_count}{' '}
                                                                {schedule.bills_count === 1 ? 'bill' : 'bills'}
                                                            </span>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="destructive"
                                                                onClick={() => {
                                                                    if (
                                                                        window.confirm(
                                                                            `Delete the ${schedule.customer_type} rate schedule effective ${schedule.effective_from}?`,
                                                                        )
                                                                    ) {
                                                                        router.delete(`/billing-setup/rates/${schedule.id}`, {
                                                                            onSuccess: () => setEditingScheduleId(null),
                                                                        });
                                                                    }
                                                                }}
                                                            >
                                                                Delete
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
