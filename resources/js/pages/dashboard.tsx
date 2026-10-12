import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    cannotAssessMessage,
    failureMessage,
    formatConfidencePercent,
    isLowConfidence,
} from '@/lib/analysis-copy';
import { dashboard } from '@/routes';
import { create, show } from '@/routes/analyses';
import type { AnalysisStatus, Verdict } from '@/types';

type RecentAnalysis = {
    id: number;
    status: AnalysisStatus;
    verdict: Verdict;
    reasoning: string | null;
    law_reference: string | null;
    confidence: string | null;
    cannot_assess_reason: string | null;
    created_at: string;
};

type AnalysisGroup = {
    folder: { id: number; name: string } | null;
    analyses: RecentAnalysis[];
};

type Stats = {
    total: number;
    unresolved: number;
    estimatedCostUsd: number;
};

// Mirrors the Badge the status itself gets (same copy the former
// analyses/index.tsx used).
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

function formatDate(isoDate: string): string {
    return new Date(isoDate).toLocaleString('pl-PL', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function outcomeCopy(analysis: RecentAnalysis): string {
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

function formatUsd(amount: number): string {
    return `$${amount.toFixed(4)}`;
}

function StatCard({ label, value }: { label: string; value: string }) {
    return (
        <Card>
            <CardHeader className="pb-2">
                <CardTitle className="text-sm font-normal text-muted-foreground">
                    {label}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <p className="text-2xl font-semibold tracking-tight">{value}</p>
            </CardContent>
        </Card>
    );
}

function emptyStateMessage(activeFolder: string | null): string {
    if (activeFolder === null) {
        return 'Brak analiz — wgraj swój pierwszy klip.';
    }

    return 'Brak analiz w tym folderze.';
}

export default function Dashboard({
    groups,
    activeFolder,
    stats,
}: {
    groups: AnalysisGroup[];
    activeFolder: string | null;
    stats: Stats;
}) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                    <StatCard
                        label="Wykonane analizy"
                        value={String(stats.total)}
                    />
                    <StatCard
                        label="Nie udało się ocenić"
                        value={String(stats.unresolved)}
                    />
                    <StatCard
                        label="Koszt tokenów (szac.)"
                        value={formatUsd(stats.estimatedCostUsd)}
                    />
                </div>

                <div>
                    <Button asChild>
                        <Link href={create()}>Wgraj klip</Link>
                    </Button>
                </div>

                {groups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {emptyStateMessage(activeFolder)}
                    </p>
                ) : (
                    <div className="flex flex-col gap-8">
                        {groups.map((group) => (
                            <div
                                key={group.folder?.id ?? 'unassigned'}
                                className="space-y-3"
                            >
                                <h2 className="text-sm font-medium text-muted-foreground">
                                    {group.folder?.name ?? 'Bez folderu'}
                                </h2>

                                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                                    {group.analyses.map((analysis) => (
                                        <Link
                                            key={analysis.id}
                                            href={show(analysis.id)}
                                            data-testid={`analysis-card-${analysis.id}`}
                                        >
                                            <Card className="h-full transition-colors hover:bg-accent/50">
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
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
