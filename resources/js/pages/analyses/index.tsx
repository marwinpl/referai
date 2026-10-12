import { Form, Head, Link } from '@inertiajs/react';
import { MoreVertical } from 'lucide-react';
import { useState } from 'react';
import MatchFolderController from '@/actions/App/Http/Controllers/MatchFolderController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    cannotAssessMessage,
    failureMessage,
    formatConfidencePercent,
    isLowConfidence,
} from '@/lib/analysis-copy';
import { cn } from '@/lib/utils';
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

// The single source of truth for a group's selection key — always a
// string, never the raw `number | 'unassigned'` union `group.folder?.id ??
// 'unassigned'` types as. `URLSearchParams.get('folder')` always returns a
// `string | null`, so every comparison against it (initial state, `.find`,
// the onClick handlers) has to go through this same coercion or a
// URL-restored numeric folder id would never match.
function folderKey(group: AnalysisGroup): string {
    return String(group.folder?.id ?? 'unassigned');
}

// The ⋮ menu + its two Dialogs for a single real folder. Kept as its own
// component (rather than inline state in the map) so each folder's
// rename/delete dialog open-state is independent and the Dialogs unmount
// (resetting their form) when closed.
function FolderMenu({ folder }: { folder: { id: number; name: string } }) {
    const [renameOpen, setRenameOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 shrink-0"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <MoreVertical className="size-4" />
                        <span className="sr-only">Opcje folderu</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    onClick={(event) => event.stopPropagation()}
                >
                    <DropdownMenuItem onSelect={() => setRenameOpen(true)}>
                        Zmień nazwę
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setDeleteOpen(true)}
                    >
                        Usuń folder
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={renameOpen} onOpenChange={setRenameOpen}>
                <DialogContent>
                    <DialogTitle>Zmień nazwę folderu</DialogTitle>
                    <DialogDescription>
                        Podaj nową nazwę folderu „{folder.name}”.
                    </DialogDescription>

                    <Form
                        {...MatchFolderController.update.form(folder.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setRenameOpen(false)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor={`folder-name-${folder.id}`}>
                                        Nazwa folderu
                                    </Label>

                                    <Input
                                        id={`folder-name-${folder.id}`}
                                        name="name"
                                        defaultValue={folder.name}
                                        required
                                    />

                                    <InputError message={errors.name} />
                                </div>

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button variant="secondary">
                                            Anuluj
                                        </Button>
                                    </DialogClose>

                                    <Button disabled={processing} asChild>
                                        <button type="submit">Zapisz</button>
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogTitle>Usunąć folder „{folder.name}”?</DialogTitle>
                    <DialogDescription>
                        Klipy z tego folderu zostaną zachowane w historii —
                        stracą jedynie przypisanie do folderu.
                    </DialogDescription>

                    <Form
                        {...MatchFolderController.destroy.form(folder.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary">Anuluj</Button>
                                </DialogClose>

                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    asChild
                                >
                                    <button type="submit">Usuń folder</button>
                                </Button>
                            </DialogFooter>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

export default function AnalysesIndex({ groups }: { groups: AnalysisGroup[] }) {
    // Recency order ("Bez folderu" wherever it actually falls) stays the
    // source of the default selection — pinning it in `displayGroups`
    // below must not also change which folder is selected by default.
    const defaultFolderKey =
        groups.length > 0 ? folderKey(groups[0]) : 'unassigned';

    // Display order: "Bez folderu" always first, then the rest exactly as
    // the backend sent them.
    const unassignedGroup = groups.find((group) => group.folder === null);
    const folderGroups = groups.filter((group) => group.folder !== null);
    const displayGroups = unassignedGroup
        ? [unassignedGroup, ...folderGroups]
        : folderGroups;

    const [selectedFolderKey, setSelectedFolderKey] = useState<string>(() => {
        const fromUrl = new URLSearchParams(window.location.search).get(
            'folder',
        );

        if (
            fromUrl !== null &&
            displayGroups.some((group) => folderKey(group) === fromUrl)
        ) {
            return fromUrl;
        }

        return defaultFolderKey;
    });

    function selectFolder(key: string): void {
        setSelectedFolderKey(key);

        const params = new URLSearchParams(window.location.search);
        params.set('folder', key);
        window.history.replaceState(
            null,
            '',
            `${window.location.pathname}?${params.toString()}`,
        );
    }

    const selectedGroup = displayGroups.find(
        (group) => folderKey(group) === selectedFolderKey,
    );

    return (
        <>
            <Head title="Historia analiz" />

            <div className="mx-auto max-w-4xl space-y-6 p-4">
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
                    <div className="flex flex-col gap-4 md:flex-row md:items-start">
                        <div className="flex gap-2 overflow-x-auto pb-1 md:w-64 md:shrink-0 md:flex-col md:overflow-x-visible md:pb-0">
                            {displayGroups.map((group) => {
                                const key = folderKey(group);
                                const isSelected = key === selectedFolderKey;

                                return (
                                    <div
                                        key={key}
                                        className={cn(
                                            'flex shrink-0 items-center gap-2 rounded-md border px-4 py-2 transition-colors hover:bg-accent/50 md:w-full',
                                            isSelected &&
                                                'border-primary bg-accent/50',
                                        )}
                                    >
                                        <button
                                            type="button"
                                            data-testid={`folder-button-${key}`}
                                            onClick={() => selectFolder(key)}
                                            className="flex flex-1 items-center gap-2 text-left text-sm font-medium whitespace-nowrap"
                                        >
                                            <span>
                                                {group.folder?.name ??
                                                    'Bez folderu'}{' '}
                                                <span className="text-muted-foreground">
                                                    ({group.analyses.length})
                                                </span>
                                            </span>
                                        </button>

                                        {group.folder && (
                                            <FolderMenu folder={group.folder} />
                                        )}
                                    </div>
                                );
                            })}
                        </div>

                        <div className="flex-1 space-y-3">
                            {selectedGroup?.analyses.map((analysis) => (
                                <Link
                                    key={analysis.id}
                                    href={show(analysis.id)}
                                    data-testid={`analysis-card-${analysis.id}`}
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
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="text-sm font-medium">
                                                    {outcomeCopy(analysis)}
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
                                                            Niska pewność
                                                        </Badge>
                                                    )}
                                            </div>
                                            {analysis.status === 'succeeded' &&
                                                analysis.reasoning && (
                                                    <p className="text-sm text-muted-foreground">
                                                        {analysis.reasoning}
                                                    </p>
                                                )}
                                            {analysis.status === 'succeeded' &&
                                                analysis.law_reference && (
                                                    <p className="text-sm text-muted-foreground">
                                                        Przepis:{' '}
                                                        {analysis.law_reference}
                                                    </p>
                                                )}
                                        </CardContent>
                                    </Card>
                                </Link>
                            ))}
                        </div>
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
