import ScrollableTable from '@/components/scrollable-table';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import UserDialog from '@/components/users/user-dialog';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Mail, Pencil, Plus, Search, ShieldCheck, Trash2, UserRoundCog, UsersRound, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';

type UserRole = 'admin' | 'staff';
type UserFilter = 'all' | UserRole;
type UserRow = { id: number; name: string; email: string; role: UserRole };
type PageLink = { url: string | null; label: string; active: boolean };
type Stats = { totalAccounts: number; administratorCount: number; staffCount: number };
type Props = {
    users: { data: UserRow[]; links: PageLink[]; total: number; from: number | null; to: number | null };
    search: string;
    role: UserFilter;
    stats: Stats;
    user?: UserRow;
    showCreateDialog?: boolean;
    showEditDialog?: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/users' }];

export default function Index({ users, search: initialSearch, role, stats, user, showCreateDialog = false, showEditDialog = false }: Props) {
    const {
        auth: { user: currentUser },
        errors,
    } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [search, setSearch] = useState(initialSearch);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/users', { search, role }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const changeRole = (nextRole: UserFilter) => {
        router.get('/users', { search, role: nextRole }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const withFilters = (path: string) => {
        const params = new URLSearchParams();
        if (initialSearch) params.set('search', initialSearch);
        if (role !== 'all') params.set('role', role);
        const query = params.toString();
        return query ? `${path}?${query}` : path;
    };

    const clearSearch = () => {
        setSearch('');
        router.get('/users', { role }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const filters: { value: UserFilter; label: string; count: number }[] = [
        { value: 'all', label: 'All', count: stats.totalAccounts },
        { value: 'admin', label: 'Admin', count: stats.administratorCount },
        { value: 'staff', label: 'Staff', count: stats.staffCount },
    ];

    const getInitial = (name: string) => name.trim().charAt(0).toUpperCase() || '?';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Users" />
            <main className="w-0 min-w-full space-y-6 p-4 md:p-8">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Users</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage system administrators, billing staff accounts, and role permissions.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={withFilters('/users/create')}>
                            <Plus aria-hidden="true" />
                            Create user
                        </Link>
                    </Button>
                </div>

                {errors.user && (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.user}</AlertDescription>
                    </Alert>
                )}

                <section aria-label="User summary" className="grid gap-4 md:grid-cols-3">
                    <SummaryCard
                        title="Total Accounts"
                        value={stats.totalAccounts}
                        detail="active platform users"
                        icon={<UsersRound aria-hidden="true" className="size-4" />}
                        iconClassName="bg-blue-500/10 text-blue-400"
                    />
                    <SummaryCard
                        title="Administrators"
                        value={stats.administratorCount}
                        detail="full system privileges"
                        icon={<ShieldCheck aria-hidden="true" className="size-4" />}
                        iconClassName="bg-blue-500/10 text-blue-400"
                    />
                    <SummaryCard
                        title="Staff Operators"
                        value={stats.staffCount}
                        detail="meter & payment access"
                        icon={<UserRoundCog aria-hidden="true" className="size-4" />}
                        iconClassName="bg-muted text-muted-foreground"
                    />
                </section>

                <section aria-label="User accounts" className="bg-card overflow-hidden rounded-xl border">
                    <div className="flex flex-col gap-3 border-b p-4 xl:flex-row xl:items-center xl:justify-between">
                        <form onSubmit={submitSearch} className="relative w-full max-w-md">
                            <Search aria-hidden="true" className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search name or email"
                                aria-label="Search users"
                                className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 w-full rounded-md border py-1 pr-9 pl-9 text-sm shadow-xs outline-none focus-visible:ring-2"
                            />
                            {search && (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    aria-label="Clear search"
                                    className="text-muted-foreground hover:text-foreground absolute top-1/2 right-3 -translate-y-1/2"
                                >
                                    <X aria-hidden="true" className="size-4" />
                                </button>
                            )}
                            <button type="submit" className="sr-only">
                                Search users
                            </button>
                        </form>

                        <div
                            role="group"
                            aria-label="Filter users by role"
                            className="flex items-center gap-1 self-start rounded-md border p-1 xl:self-auto"
                        >
                            {filters.map((filter) => (
                                <button
                                    key={filter.value}
                                    type="button"
                                    onClick={() => changeRole(filter.value)}
                                    aria-pressed={role === filter.value}
                                    className={`inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                        role === filter.value ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60'
                                    }`}
                                >
                                    {filter.label}
                                    <span className="text-[10px] tabular-nums">{filter.count}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    <ScrollableTable>
                        <table className="w-full min-w-[860px] text-sm">
                            <thead className="bg-muted/40 text-muted-foreground text-left text-[11px] tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-3">Name</th>
                                    <th className="px-4 py-3">Email</th>
                                    <th className="px-4 py-3">Role</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.data.map((listedUser) => (
                                    <tr key={listedUser.id} className="border-t">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                <span
                                                    aria-hidden="true"
                                                    className={`flex size-7 shrink-0 items-center justify-center rounded-full border text-xs ${
                                                        listedUser.role === 'admin'
                                                            ? 'border-blue-500/30 bg-blue-500/10 text-blue-400'
                                                            : 'border-border bg-muted text-muted-foreground'
                                                    }`}
                                                >
                                                    {getInitial(listedUser.name)}
                                                </span>
                                                <span className="font-semibold">{listedUser.name}</span>
                                            </div>
                                        </td>
                                        <td className="text-muted-foreground px-4 py-3">
                                            <span className="inline-flex items-center gap-2">
                                                <Mail aria-hidden="true" className="size-3.5" />
                                                {listedUser.email}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={listedUser.role === 'admin' ? 'default' : 'secondary'}
                                                className={listedUser.role === 'admin' ? 'bg-blue-600 text-white hover:bg-blue-600' : ''}
                                            >
                                                {listedUser.role === 'admin' ? 'Admin' : 'Staff'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-2">
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={withFilters(`/users/${listedUser.id}/edit`)} aria-label={`Edit ${listedUser.name}`}>
                                                        <Pencil aria-hidden="true" />
                                                        Edit
                                                    </Link>
                                                </Button>
                                                {listedUser.id !== currentUser.id && (
                                                    <Button
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() => {
                                                            if (window.confirm(`Delete user "${listedUser.name}"? This cannot be undone.`)) {
                                                                router.delete(`/users/${listedUser.id}`);
                                                            }
                                                        }}
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                        Delete
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {users.data.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-4 py-10 text-center">
                                            {search || role !== 'all' ? 'No users match your search or filter.' : 'No users found.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </ScrollableTable>

                    <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-xs">
                        <p>
                            Showing {users.to ?? 0} of {users.total} users
                        </p>
                        <nav aria-label="User pages" className="flex flex-wrap gap-1">
                            {users.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        preserveScroll
                                        className={`rounded-md border px-3 py-1.5 text-xs ${
                                            link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted/60'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ) : (
                                    <span
                                        key={index}
                                        aria-disabled="true"
                                        className="text-muted-foreground/60 rounded-md border px-3 py-1.5 text-xs"
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ),
                            )}
                        </nav>
                    </div>
                </section>
            </main>

            {showEditDialog && user ? (
                <UserDialog key={`edit-${user.id}`} mode="edit" user={user} open search={initialSearch} role={role} />
            ) : (
                <UserDialog key={`create-${showCreateDialog}`} mode="create" open={showCreateDialog} search={initialSearch} role={role} />
            )}
        </AppLayout>
    );
}

function SummaryCard({
    title,
    value,
    detail,
    icon,
    iconClassName,
}: {
    title: string;
    value: number;
    detail: string;
    icon: React.ReactNode;
    iconClassName: string;
}) {
    return (
        <div className="bg-card rounded-xl border p-5">
            <div className="flex items-center justify-between">
                <p className="text-muted-foreground text-sm">{title}</p>
                <span className={`rounded-md p-2 ${iconClassName}`}>{icon}</span>
            </div>
            <p className="mt-3 flex items-baseline gap-2 text-2xl font-semibold tabular-nums">
                {value}
                <span className="text-muted-foreground text-xs font-normal">{detail}</span>
            </p>
        </div>
    );
}
