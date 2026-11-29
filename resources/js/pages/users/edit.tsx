import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type User = { id: number; name: string; email: string; role: 'admin' | 'staff' };

export default function Edit({ user }: { user: User }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Users', href: '/users' },
        { title: `Edit ${user.name}`, href: `/users/${user.id}/edit` },
    ];
    const { data, setData, put, processing, errors } = useForm({
        name: user.name,
        email: user.email,
        role: user.role,
        password: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(`/users/${user.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Edit user" />
            <form onSubmit={submit} className="max-w-md space-y-4 p-4">
                <h1 className="text-xl font-semibold">Edit user</h1>

                <div className="space-y-1">
                    <Label htmlFor="name">Name</Label>
                    <Input id="name" value={data.name} onChange={(event) => setData('name', event.target.value)} />
                    <InputError message={errors.name} />
                </div>

                <div className="space-y-1">
                    <Label htmlFor="email">Email</Label>
                    <Input id="email" type="email" autoComplete="email" value={data.email} onChange={(event) => setData('email', event.target.value)} />
                    <InputError message={errors.email} />
                </div>

                <div className="space-y-1">
                    <Label htmlFor="role">Role</Label>
                    <select
                        id="role"
                        value={data.role}
                        onChange={(event) => setData('role', event.target.value as 'admin' | 'staff')}
                        className="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                    >
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                    <InputError message={errors.role} />
                </div>

                <div className="space-y-1">
                    <Label htmlFor="password">New password (optional)</Label>
                    <Input
                        id="password"
                        type="password"
                        autoComplete="new-password"
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                    />
                    <InputError message={errors.password} />
                    <p className="text-muted-foreground text-xs">Leave blank to keep the current password.</p>
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Save changes
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/users">Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
