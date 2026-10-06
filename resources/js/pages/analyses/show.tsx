import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AnalysisController from '@/actions/App/Http/Controllers/AnalysisController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { clip, index, status as statusRoute } from '@/routes/analyses';

const POLL_INTERVAL_MS = 2000;
const POLL_TIMEOUT_MS = 2 * 60 * 1000;

type AnalysisStatus =
    | 'pending'
    | 'processing'
    | 'succeeded'
    | 'failed'
    | 'cannot_assess';

type Verdict = 'foul' | 'no_foul' | null;

type AnalysisData = {
    id: number;
    status: AnalysisStatus;
    verdict: Verdict;
    reasoning: string | null;
    law_reference: string | null;
    cannot_assess_reason: string | null;
    error_code: string | null;
    retryable: boolean;
};

const TERMINAL_STATUSES: AnalysisStatus[] = [
    'succeeded',
    'failed',
    'cannot_assess',
];

function isTerminal(status: AnalysisStatus): boolean {
    return TERMINAL_STATUSES.includes(status);
}

function failureMessage(errorCode: string | null): string {
    switch (errorCode) {
        case 'interrupted':
            return 'Analiza została przerwana, spróbuj ponownie.';
        case 'rate_limited':
        case 'daily_cap_exceeded':
            return 'Limit analiz wyczerpany, spróbuj ponownie później.';
        default:
            return 'Wystąpił błąd analizy.';
    }
}

export default function ShowAnalysis({
    analysis: initialAnalysis,
}: {
    analysis: AnalysisData;
}) {
    const [analysis, setAnalysis] = useState(initialAnalysis);
    const [timedOut, setTimedOut] = useState(false);

    // Re-sync local state whenever the server hands us a fresh `analysis`
    // prop (e.g. Inertia's redirect back to this same route after a
    // successful "retry" submit) — the id stays the same, so a change in
    // this object's identity is the signal, not a change in the id.
    useEffect(() => {
        setAnalysis(initialAnalysis);
        setTimedOut(false);
    }, [initialAnalysis]);

    useEffect(() => {
        if (isTerminal(analysis.status)) {
            return;
        }

        const startedAt = Date.now();

        const interval = window.setInterval(() => {
            if (Date.now() - startedAt >= POLL_TIMEOUT_MS) {
                setTimedOut(true);
                window.clearInterval(interval);
                return;
            }

            fetch(statusRoute(analysis.id).url, {
                headers: { Accept: 'application/json' },
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((data: AnalysisData | null) => {
                    if (!data) {
                        return;
                    }

                    setAnalysis(data);

                    if (isTerminal(data.status)) {
                        window.clearInterval(interval);
                    }
                })
                .catch(() => {
                    // Transient network hiccup — the next tick retries.
                });
        }, POLL_INTERVAL_MS);

        return () => window.clearInterval(interval);
    }, [analysis.id, analysis.status]);

    const isPending =
        analysis.status === 'pending' || analysis.status === 'processing';

    return (
        <>
            <Head title="Wynik analizy" />

            <div className="mx-auto max-w-2xl space-y-6 p-4">
                <div className="flex gap-4">
                    <Link href={dashboard()} className="text-sm underline">
                        &larr; Panel
                    </Link>
                    <Link href={index()} className="text-sm underline">
                        Historia analiz
                    </Link>
                </div>

                <video
                    data-testid="analysis-video"
                    src={clip(analysis.id).url}
                    controls
                    className="w-full rounded-lg border"
                >
                    Twoja przeglądarka nie obsługuje odtwarzania wideo.
                </video>

                {isPending && !timedOut && (
                    <div
                        data-testid="analysis-pending"
                        className="flex items-center gap-3 text-sm text-muted-foreground"
                    >
                        <Spinner />
                        {analysis.status === 'pending'
                            ? 'Analiza oczekuje w kolejce...'
                            : 'Analiza w toku...'}
                    </div>
                )}

                {isPending && timedOut && (
                    <p className="text-sm text-muted-foreground">
                        To trwa dłużej niż zwykle.
                    </p>
                )}

                {analysis.status === 'succeeded' && (
                    <div className="space-y-2 rounded-lg border p-4">
                        <p
                            data-testid="analysis-verdict"
                            className="text-lg font-semibold"
                        >
                            {analysis.verdict === 'foul'
                                ? 'Faul'
                                : 'Brak faulu'}
                        </p>
                        {analysis.reasoning && (
                            <p className="text-sm">{analysis.reasoning}</p>
                        )}
                        {analysis.law_reference && (
                            <p className="text-sm text-muted-foreground">
                                Przepis: {analysis.law_reference}
                            </p>
                        )}
                    </div>
                )}

                {analysis.status === 'cannot_assess' && (
                    <div className="space-y-2 rounded-lg border p-4">
                        <p className="text-lg font-semibold">
                            Nie można ocenić
                        </p>
                        <p className="text-sm">
                            {analysis.cannot_assess_reason ??
                                'Nie udało się ocenić tego klipu.'}
                        </p>
                    </div>
                )}

                {analysis.status === 'failed' && (
                    <div className="space-y-3 rounded-lg border p-4">
                        <p className="text-lg font-semibold">Błąd</p>
                        <p className="text-sm">
                            {failureMessage(analysis.error_code)}
                        </p>

                        {analysis.retryable && (
                            <Form
                                {...AnalysisController.retry.form(
                                    analysis.id,
                                )}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button type="submit" disabled={processing}>
                                        Spróbuj ponownie
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
