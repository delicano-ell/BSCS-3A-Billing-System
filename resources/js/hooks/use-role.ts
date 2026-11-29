import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useRole() {
    const {
        auth: { user },
    } = usePage<SharedData>().props;
    const role = user.role;

    return {
        role,
        isAdmin: role === 'admin',
        isStaff: role === 'staff',
    };
}
