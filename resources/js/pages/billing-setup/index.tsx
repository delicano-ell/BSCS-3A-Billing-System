import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type CustomerTypeOption = {
    id: number;
    name: string;
    customers_count: number;
    rate_schedules_count: number;
    current_rate_label: string | null;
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
            <main className="max-w-3xl space-y-6 p-4 md:p-8">
                <h1 className="text-2xl font-semibold tracking-tight">Billing Setup</h1>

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

                <section aria-labelledby="customer-types-title" className="space-y-3">
                    <div className="space-y-3">
                        <h2 id="customer-types-title" className="text-sm font-semibold">
                            Customer types
                        </h2>
                        {customerTypes.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No customer types yet.</p>
                        ) : (
                            <div className="space-y-3">
                                {customerTypes.map((customerType) => {
                                    return (
                                        <div key={customerType.id} className="bg-card rounded-xl border p-5">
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
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <p className="font-semibold">{customerType.name}</p>
                                                            <Badge variant="secondary" className="rounded-md font-mono text-[10px] font-normal">
                                                                {customerType.current_rate_label ?? 'No active rate'}
                                                            </Badge>
                                                        </div>
                                                        <p className="text-muted-foreground text-xs">
                                                            {customerType.customers_count} customers · {customerType.rate_schedules_count} rate
                                                            schedules
                                                        </p>
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => beginEditingCustomerType(customerType)}
                                                    >
                                                        <Pencil aria-hidden="true" />
                                                        Edit
                                                    </Button>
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
            </main>
        </AppLayout>
    );
}
