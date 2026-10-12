import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import type {
    AppLayoutProps,
    BreadcrumbItem as BreadcrumbItemType,
} from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
    backHref,
}: {
    breadcrumbs?: BreadcrumbItemType[];
    backHref?: AppLayoutProps['backHref'];
}) {
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                {backHref && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="-ml-1"
                        asChild
                    >
                        <Link href={backHref}>
                            <ArrowLeft />
                            <span className="sr-only">Wróć do dashboardu</span>
                        </Link>
                    </Button>
                )}
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
        </header>
    );
}
