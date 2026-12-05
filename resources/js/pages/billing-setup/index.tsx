import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type CustomerTypeOption = {
    id: number;
    name: string;
    customers_count: number;
    rate_schedules_count: number;
};
type Props = {
    customerTypes: CustomerTypeOption[];
    success?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Billing Setup', href: '/billing-setup' }];

export default function Index({ customerTypes, success }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editingCustomerTypeId, setEditingCustomerTypeId] = useState<number | null>(null);
    const {
        data: editCustomerTypeData,
        setData: setEditCustomerTypeData,
        put: putCustomerType,
        processing: updatingCustomerType,
        reset: resetEditCustomerType,
    } = useForm({ name: '' });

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
            </div>
        </AppLayout>
    );
}
