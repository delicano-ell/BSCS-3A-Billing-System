import { Button } from '@/components/ui/button';
import ScrollableTable from '@/components/scrollable-table';
import { Badge } from '@/components/ui/badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { type SharedData } from '@/types';
import type { FormEvent } from 'react';
import { useState } from 'react';

type UserRow = { id: number; name: string; email: string; role: 'admin' | 'staff' };
type PageLink = { url: string | null; label: string; active: boolean };
type Props = {
    users: { data: UserRow[]; links: PageLink[] };
    search: string;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/users' }];

export default function Index({ users, search: initialSearch }: Props) {
    const {
        auth: { user: currentUser },
        errors,
    } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [search, setSearch] = useState(initialSearch);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/users', { search }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Users" />
            <div className="w-0 min-w-full p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Users</h1>
                    <Button asChild>
                        <Link href="/users/create">Create user</Link>
                    </Button>
                </div>

                {errors.user && (
                    <Alert variant="destructive" className="mb-4">
                        <AlertDescription>{errors.user}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submitSearch} className="mb-4 flex max-w-xl gap-2">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search name or email"
                        aria-label="Search users"
                        className="border-input bg-background placeholder:text-muted-foreground focus-visible:ring-ring h-9 min-w-0 flex-1 rounded-md border px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2"
                    />
                    <Button type="submit">Search</Button>
                    {initialSearch && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setSearch('');
                                router.get('/users', {}, { preserveState: true, replace: true });
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </form>

                <ScrollableTable>
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3">Name</th>
                                <th className="p-3">Email</th>
                                <th className="p-3">Role</th>
                                <th className="p-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.map((user) => (
                                <tr key={user.id} className="border-t">
                                    <td className="p-3">{user.name}</td>
                                    <td className="p-3">{user.email}</td>
                                    <td className="p-3">
                                        <Badge variant={user.role === 'admin' ? 'default' : 'secondary'}>
                                            {user.role === 'admin' ? 'Admin' : 'Staff'}
                                        </Badge>
                                    </td>
                                    <td className="p-3">
                                        <div className="flex items-center gap-2">
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={`/users/${user.id}/edit`}>Edit</Link>
                                            </Button>
                                            {user.id !== currentUser.id && (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() => {
                                                        if (window.confirm(`Delete user "${user.name}"? This cannot be undone.`)) {
                                                            router.delete(`/users/${user.id}`);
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
                            {users.data.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground p-6 text-center">
                                        No users found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </ScrollableTable>

                <div className="mt-4 flex flex-wrap gap-1">
                    {users.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                key={index}
                                className="text-muted-foreground rounded border px-3 py-1 text-sm"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ),
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
