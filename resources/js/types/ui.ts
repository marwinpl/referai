import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    // Set via a page's `Component.layout = { backHref: ... }` — see
    // analyses/create.tsx. When present, the header shows a "back" button
    // to this URL instead of the sidebar's own collapse trigger.
    backHref?: NonNullable<InertiaLinkProps['href']>;
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};
