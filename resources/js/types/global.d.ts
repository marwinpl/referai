import type { Auth } from '@/types/auth';
import type { MatchFolder } from '@/types/analysis';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            matchFolders: MatchFolder[];
            [key: string]: unknown;
        };
    }
}
