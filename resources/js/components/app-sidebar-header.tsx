import { Breadcrumbs } from '@/components/breadcrumbs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useRole } from '@/hooks/use-role';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { role } = useRole();
    const backHref = breadcrumbs.length > 1 ? breadcrumbs[breadcrumbs.length - 2].href : null;

    return (
        <header className="border-sidebar-border/50 flex h-16 shrink-0 items-center gap-2 border-b px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                {backHref && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={backHref}>
                            <ArrowLeft aria-hidden="true" />
                            Back
                        </Link>
                    </Button>
                )}
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <Badge variant="secondary" className="ml-auto">
                {role === 'admin' ? 'Admin' : 'Staff'}
            </Badge>
        </header>
    );
}
