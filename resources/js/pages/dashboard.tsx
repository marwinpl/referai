import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';
import { create, index } from '@/routes/analyses';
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

// Mirrors resources/js/pages/analyses/index.tsx's STATUS_LABEL/
// STATUS_BADGE_VARIANT (page-local duplication, not a shared import — this
// repo's established per-page-local-type/helper convention).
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

function verdictText(verdict: Verdict): string {
    return verdict === 'foul' ? 'Faul' : 'Brak faulu';
}

export default function Dashboard({
    recentAnalyses,
}: {
    recentAnalyses: RecentAnalysis[];
}) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex gap-2">
                    <Button asChild>
                        <Link href={create()}>Wgraj klip</Link>
                    </Button>
                    <Button asChild>
                        <Link href={index()}>Historia</Link>
                    </Button>
                </div>

                {recentAnalyses.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Brak analiz — wgraj swój pierwszy klip.
                    </p>
                ) : (
                    <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                        {recentAnalyses.map((analysis) => (
                            <Card key={analysis.id}>
                                <CardHeader>
                                    <div className="flex items-center justify-between gap-2">
                                        <CardTitle className="text-sm text-muted-foreground">
                                            {formatDate(analysis.created_at)}
                                        </CardTitle>
                                        <Badge
                                            variant={
                                                STATUS_BADGE_VARIANT[
                                                    analysis.status
                                                ]
                                            }
                                        >
                                            {STATUS_LABEL[analysis.status]}
                                        </Badge>
                                    </div>
                                </CardHeader>
                                {analysis.status === 'succeeded' && (
                                    <CardContent>
                                        <p className="text-sm font-medium">
                                            {verdictText(analysis.verdict)}
                                        </p>
                                    </CardContent>
                                )}
                            </Card>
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
