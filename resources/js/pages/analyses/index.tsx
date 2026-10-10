import { Head, Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    cannotAssessMessage,
    failureMessage,
    formatConfidencePercent,
    isLowConfidence,
} from '@/lib/analysis-copy';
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
    confidence: string | null;
};

type AnalysisGroup = {
    folder: { id: number; name: string } | null;
    analyses: AnalysisListItem[];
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

// Same verdict/outcome copy show.tsx uses per status, via the shared
// `@/lib/analysis-copy` helpers (error_code isn't part of the list
// serialization, so `failed` always reports its generic default message).
function outcomeCopy(analysis: AnalysisListItem): string {
    switch (analysis.status) {
        case 'pending':
            return 'Analiza oczekuje w kolejce...';
        case 'processing':
            return 'Analiza w toku...';
        case 'succeeded':
            return analysis.verdict === 'foul' ? 'Faul' : 'Brak faulu';
        case 'cannot_assess':
            return cannotAssessMessage(analysis.cannot_assess_reason);
        case 'failed':
            return failureMessage(null);
    }
}

function formatDate(isoDate: string): string {
    return new Date(isoDate).toLocaleString('pl-PL', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export default function AnalysesIndex({ groups }: { groups: AnalysisGroup[] }) {
    return (
        <>
            <Head title="Historia analiz" />

            <div className="mx-auto max-w-2xl space-y-6 p-4">
                <h1 className="text-xl font-semibold tracking-tight">
                    Historia analiz
                </h1>

                {groups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Brak analiz w historii.{' '}
                        <Link href={create()} className="underline">
                            Wgraj klip
                        </Link>
                    </p>
                ) : (
                    <div className="space-y-4">
                        {groups.map((group) => (
                            <Collapsible
                                key={group.folder?.id ?? 'unassigned'}
                                defaultOpen
                                className="space-y-3"
                            >
                                <CollapsibleTrigger className="flex w-full items-center justify-between gap-2 rounded-md border px-4 py-2 text-left text-sm font-medium transition-colors hover:bg-accent/50 [&[data-state=open]_svg]:rotate-180">
                                    <span>
                                        {group.folder?.name ?? 'Bez folderu'}{' '}
                                        <span className="text-muted-foreground">
                                            ({group.analyses.length})
                                        </span>
                                    </span>
                                    <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform" />
                                </CollapsibleTrigger>

                                <CollapsibleContent className="space-y-3">
                                    {group.analyses.map((analysis) => (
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
                                                                    analysis
                                                                        .status
                                                                ]
                                                            }
                                                        >
                                                            {
                                                                STATUS_LABEL[
                                                                    analysis
                                                                        .status
                                                                ]
                                                            }
                                                        </Badge>
                                                    </div>
                                                </CardHeader>
                                                <CardContent className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <p className="text-sm font-medium">
                                                            {outcomeCopy(
                                                                analysis,
                                                            )}
                                                        </p>
                                                        {analysis.status ===
                                                            'succeeded' &&
                                                            formatConfidencePercent(
                                                                analysis.confidence,
                                                            ) && (
                                                                <span className="text-sm text-muted-foreground">
                                                                    Pewność:{' '}
                                                                    {formatConfidencePercent(
                                                                        analysis.confidence,
                                                                    )}
                                                                </span>
                                                            )}
                                                        {analysis.status ===
                                                            'succeeded' &&
                                                            isLowConfidence(
                                                                analysis.confidence,
                                                            ) && (
                                                                <Badge variant="outline">
                                                                    Niska
                                                                    pewność
                                                                </Badge>
                                                            )}
                                                    </div>
                                                    {analysis.status ===
                                                        'succeeded' &&
                                                        analysis.reasoning && (
                                                            <p className="text-sm text-muted-foreground">
                                                                {
                                                                    analysis.reasoning
                                                                }
                                                            </p>
                                                        )}
                                                    {analysis.status ===
                                                        'succeeded' &&
                                                        analysis.law_reference && (
                                                            <p className="text-sm text-muted-foreground">
                                                                Przepis:{' '}
                                                                {
                                                                    analysis.law_reference
                                                                }
                                                            </p>
                                                        )}
                                                </CardContent>
                                            </Card>
                                        </Link>
                                    ))}
                                </CollapsibleContent>
                            </Collapsible>
                        ))}
                    </div>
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
