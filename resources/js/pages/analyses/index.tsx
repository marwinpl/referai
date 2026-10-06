import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { create, index, show } from '@/routes/analyses';
import type { AnalysisStatus, Verdict } from '@/types';

type AnalysisListItem = {
    id: number;
    status: AnalysisStatus;
    verdict: Verdict;
    reasoning: string | null;
    law_reference: string | null;
    cannot_assess_reason: string | null;
    created_at: string;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

// Mirrors the Badge the status itself gets.
const STATUS_LABEL: Record<AnalysisStatus, string> = {
    pending: 'Oczekująca',
    processing: 'W toku',
    succeeded: 'Zakończona',
    failed: 'Błąd',
    cannot_assess: 'Nie można ocenić',
};

const STATUS_BADGE_VARIANT: Record<
    AnalysisStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending: 'outline',
    processing: 'secondary',
    succeeded: 'default',
    failed: 'destructive',
    cannot_assess: 'outline',
};

// Same verdict/outcome copy show.tsx uses per status (error_code isn't part
// of the list serialization, so `failed` falls back to the same generic
// message show.tsx's failureMessage() defaults to).
function outcomeCopy(analysis: AnalysisListItem): string {
    switch (analysis.status) {
        case 'pending':
            return 'Analiza oczekuje w kolejce...';
        case 'processing':
            return 'Analiza w toku...';
        case 'succeeded':
            return analysis.verdict === 'foul' ? 'Faul' : 'Brak faulu';
        case 'cannot_assess':
            return (
                analysis.cannot_assess_reason ??
                'Nie udało się ocenić tego klipu.'
            );
        case 'failed':
            return 'Wystąpił błąd analizy.';
    }
}

function formatDate(isoDate: string): string {
    return new Date(isoDate).toLocaleString('pl-PL', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export default function AnalysesIndex({
    analyses,
}: {
    analyses: {
        data: AnalysisListItem[];
        links: PaginationLink[];
    };
}) {
    return (
        <>
            <Head title="Historia analiz" />

            <div className="mx-auto max-w-2xl space-y-6 p-4">
                <h1 className="text-xl font-semibold tracking-tight">
                    Historia analiz
                </h1>

                {analyses.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Brak analiz w historii.{' '}
                        <Link href={create()} className="underline">
                            Wgraj klip
                        </Link>
                    </p>
                ) : (
                    <>
                        <div className="space-y-3">
                            {analyses.data.map((analysis) => (
                                <Link
                                    key={analysis.id}
                                    href={show(analysis.id)}
                                    className="block"
                                >
                                    <Card className="transition-colors hover:bg-accent/50">
                                        <CardHeader>
                                            <div className="flex items-center justify-between gap-2">
                                                <CardTitle className="text-sm text-muted-foreground">
                                                    {formatDate(
                                                        analysis.created_at,
                                                    )}
                                                </CardTitle>
                                                <Badge
                                                    variant={
                                                        STATUS_BADGE_VARIANT[
                                                            analysis.status
                                                        ]
                                                    }
                                                >
                                                    {
                                                        STATUS_LABEL[
                                                            analysis.status
                                                        ]
                                                    }
                                                </Badge>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-1">
                                            <p className="text-sm font-medium">
                                                {outcomeCopy(analysis)}
                                            </p>
                                            {analysis.status ===
                                                'succeeded' &&
                                                analysis.reasoning && (
                                                    <p className="text-sm text-muted-foreground">
                                                        {analysis.reasoning}
                                                    </p>
                                                )}
                                            {analysis.status ===
                                                'succeeded' &&
                                                analysis.law_reference && (
                                                    <p className="text-sm text-muted-foreground">
                                                        Przepis: {analysis.law_reference}
                                                    </p>
                                                )}
                                        </CardContent>
                                    </Card>
                                </Link>
                            ))}
                        </div>

                        {/* dangerouslySetInnerHTML below is safe: `link.label`
                            comes only from Laravel's own paginator (a page
                            number, or its fixed "&laquo; Previous"/"Next
                            &raquo;" strings) — never request-derived text.
                            Re-check this if `links` ever starts carrying
                            anything request-driven. */}
                        <nav className="flex flex-wrap items-center gap-1">
                            {analyses.links.map((link, linkIndex) =>
                                link.url === null ? (
                                    <span
                                        key={linkIndex}
                                        className="rounded-md px-3 py-1 text-sm text-muted-foreground"
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : link.active ? (
                                    <span
                                        key={linkIndex}
                                        aria-current="page"
                                        className="rounded-md bg-primary px-3 py-1 text-sm text-primary-foreground"
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <Link
                                        key={linkIndex}
                                        href={link.url}
                                        className="rounded-md px-3 py-1 text-sm underline"
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ),
                            )}
                        </nav>
                    </>
                )}
            </div>
        </>
    );
}

AnalysesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Historia analiz',
            href: index(),
        },
    ],
};
