import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, Eye, EyeOff, UserPlus, UserRound } from 'lucide-react';
import type { FormEventHandler } from 'react';
import { useState } from 'react';

type UserRole = 'admin' | 'staff';
type UserRecord = { id: number; name: string; email: string; role: UserRole };
type Props = {
    open: boolean;
    search: string;
    role: 'all' | UserRole;
} & ({ mode: 'create' } | { mode: 'edit'; user: UserRecord });

export default function UserDialog(props: Props) {
    const { open, search, role, mode } = props;
    const user = mode === 'edit' ? props.user : undefined;
    const isEditing = mode === 'edit';
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, post, put, processing, errors } = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? 'staff',
        password: '',
    });

    const params: Record<string, string> = {};
    if (search) params.search = search;
    if (role !== 'all') params.role = role;
    const returnHref = Object.keys(params).length ? `/users?${new URLSearchParams(params).toString()}` : '/users';

    const returnToUsers = () => {
        router.get('/users', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        if (isEditing && user) {
            put(`/users/${user.id}`);
        } else {
            post('/users');
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) returnToUsers();
            }}
        >
            <DialogContent
                overlayClassName="bg-black/70 backdrop-blur-md"
                className="border-border bg-background w-[calc(100vw-2rem)] max-w-md min-w-0 grid-cols-1 gap-0 p-6 sm:rounded-2xl"
            >
                <nav aria-label="Breadcrumb" className="mb-3 flex items-center gap-1.5">
                    <Link href={returnHref} className="text-muted-foreground hover:text-foreground rounded-l-md border px-2 py-1 text-[11px]">
                        Users
                    </Link>
                    <ChevronRight aria-hidden="true" className="text-muted-foreground size-3" />
                    <span aria-current="page" className="rounded-r-md border px-2 py-1 text-[11px] font-semibold">
                        {isEditing ? `Edit ${user?.name ?? 'user'}` : 'Create user'}
                    </span>
                </nav>

                <DialogHeader className="mb-4 min-w-0 flex-row items-start gap-3 border-b pr-6 pb-4 text-left">
                    <span className="mt-1 flex size-8 shrink-0 items-center justify-center rounded-lg border border-blue-500/30 bg-blue-500/10 text-blue-400">
                        {isEditing ? <UserRound aria-hidden="true" className="size-4" /> : <UserPlus aria-hidden="true" className="size-4" />}
                    </span>
                    <div className="space-y-1">
                        <DialogTitle>{isEditing ? 'Edit user' : 'Create user'}</DialogTitle>
                        <DialogDescription>
                            {isEditing
                                ? `Update profile details, role assignment, or password for ${user?.name ?? 'this user'}.`
                                : 'Provision a new administrator or billing staff account.'}
                        </DialogDescription>
                    </div>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-1.5">
                        <Label htmlFor="user-name">Name</Label>
                        <Input
                            id="user-name"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            placeholder="e.g. Maria Santos"
                            autoComplete="name"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="user-email">Email</Label>
                        <Input
                            id="user-email"
                            type="email"
                            autoComplete="email"
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            placeholder="user@gmail.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="user-role">Role</Label>
                        <select
                            id="user-role"
                            value={data.role}
                            onChange={(event) => setData('role', event.target.value === 'admin' ? 'admin' : 'staff')}
                            className="border-input bg-background focus-visible:ring-ring h-10 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-2"
                        >
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                        <InputError message={errors.role} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="user-password">{isEditing ? 'New password (optional)' : 'Password'}</Label>
                        <div className="relative">
                            <Input
                                id="user-password"
                                type={showPassword ? 'text' : 'password'}
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(event) => setData('password', event.target.value)}
                                placeholder="••••••••"
                                className="pr-10"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((visible) => !visible)}
                                aria-label={showPassword ? 'Hide password' : 'Show password'}
                                className="text-muted-foreground hover:text-foreground absolute top-1/2 right-3 -translate-y-1/2"
                            >
                                {showPassword ? <EyeOff aria-hidden="true" className="size-4" /> : <Eye aria-hidden="true" className="size-4" />}
                            </button>
                        </div>
                        <InputError message={errors.password} />
                        <p className="text-muted-foreground text-xs">
                            {isEditing ? 'Leave blank to keep the current password.' : 'Use at least 8 characters.'}
                        </p>
                    </div>

                    <div className="flex justify-end gap-2 border-t pt-3">
                        <Button type="button" variant="secondary" onClick={returnToUsers}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {isEditing ? 'Save changes' : 'Create user'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
