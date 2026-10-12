import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import AnalysisController from '@/actions/App/Http/Controllers/AnalysisController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { create } from '@/routes/analyses';

// Mirrors StoreAnalysisRequest::rules() (app/Http/Requests/StoreAnalysisRequest.php):
// max:51200 is kilobytes, and the allowed extensions below. This is a quick
// client-side hint only — the server (including its real-content MIME
// sniffing) remains the source of truth.
const MAX_SIZE_BYTES = 51200 * 1024;
const ALLOWED_EXTENSIONS = ['mp4', 'mov', 'webm', '3gp'];

// "Bez folderu" (no folder) is the empty-string value: ConvertEmptyStringsToNull
// (part of Laravel's default global middleware stack) turns it into null
// before StoreAnalysisRequest validates, which is what its `nullable`
// match_folder_id rule expects.
const NO_FOLDER_VALUE = '';
// Sentinel for "create a new folder" — never sent as match_folder_id. See
// the Select's dynamic `name` below.
const NEW_FOLDER_VALUE = '__new__';

function clientFileError(file: File): string | null {
    const extension = file.name.split('.').pop()?.toLowerCase();

    if (!extension || !ALLOWED_EXTENSIONS.includes(extension)) {
        return 'Dozwolone formaty: mp4, mov, webm, 3gp.';
    }

    if (file.size > MAX_SIZE_BYTES) {
        return 'Plik jest za duży — maksymalny rozmiar to 50 MB.';
    }

    return null;
}

export default function CreateAnalysis({
    matchFolders,
}: {
    matchFolders: { id: number; name: string }[];
}) {
    const [fileError, setFileError] = useState<string | null>(null);
    const [uploadPercent, setUploadPercent] = useState<number | null>(null);
    const [folderValue, setFolderValue] = useState<string>(NO_FOLDER_VALUE);
    const [newFolderName, setNewFolderName] = useState('');
    const isCreatingNewFolder = folderValue === NEW_FOLDER_VALUE;

    function handleFolderValueChange(value: string) {
        setFolderValue(value);

        if (value !== NEW_FOLDER_VALUE) {
            // Clear the stale text so it can't be submitted alongside a
            // chosen existing folder — the Input itself unmounts below, but
            // the local state shouldn't linger either.
            setNewFolderName('');
        }
    }

    return (
        <>
            <Head title="Wgraj klip" />

            <div className="max-w-xl space-y-6 p-4">
                <Heading
                    title="Wgraj klip"
                    description="Prześlij nagranie sytuacji — AI oceni, czy doszło do faulu."
                />

                <Form
                    {...AnalysisController.store.form()}
                    options={{ preserveScroll: true }}
                    onProgress={(progress) =>
                        setUploadPercent(progress?.percentage ?? null)
                    }
                    onSuccess={() => setUploadPercent(null)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="clip">Klip wideo</Label>

                                <Input
                                    id="clip"
                                    type="file"
                                    name="clip"
                                    required
                                    accept="video/mp4,video/quicktime,video/webm,video/3gpp,.mp4,.mov,.webm,.3gp"
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        setFileError(
                                            file ? clientFileError(file) : null,
                                        );
                                    }}
                                />

                                <p className="text-sm text-muted-foreground">
                                    Formaty: mp4, mov, webm, 3gp. Maksymalny
                                    rozmiar: 50 MB.
                                </p>

                                <InputError
                                    message={fileError ?? errors.clip}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="match_folder_id">
                                    Folder meczowy
                                </Label>

                                <Select
                                    // No `name` while creating a new folder —
                                    // Radix's hidden native <select> only
                                    // submits when the Root has one, so this
                                    // keeps match_folder_id out of the
                                    // request entirely instead of sending the
                                    // "+ Nowy folder" sentinel as its value.
                                    name={
                                        isCreatingNewFolder
                                            ? undefined
                                            : 'match_folder_id'
                                    }
                                    value={folderValue}
                                    onValueChange={handleFolderValueChange}
                                >
                                    <SelectTrigger
                                        id="match_folder_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Bez folderu" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NO_FOLDER_VALUE}>
                                            Bez folderu
                                        </SelectItem>
                                        {matchFolders.map((folder) => (
                                            <SelectItem
                                                key={folder.id}
                                                value={String(folder.id)}
                                            >
                                                {folder.name}
                                            </SelectItem>
                                        ))}
                                        <SelectItem value={NEW_FOLDER_VALUE}>
                                            + Nowy folder
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <InputError message={errors.match_folder_id} />
                            </div>

                            {isCreatingNewFolder && (
                                <div className="grid gap-2">
                                    <Label htmlFor="new_match_folder_name">
                                        Nazwa nowego folderu
                                    </Label>

                                    <Input
                                        id="new_match_folder_name"
                                        name="new_match_folder_name"
                                        required
                                        value={newFolderName}
                                        onChange={(event) =>
                                            setNewFolderName(event.target.value)
                                        }
                                        placeholder="np. Liga wiosenna 2026"
                                    />

                                    <InputError
                                        message={errors.new_match_folder_name}
                                    />
                                </div>
                            )}

                            {processing && (
                                <div className="space-y-2">
                                    <Progress value={uploadPercent ?? 0} />
                                    <p className="text-sm text-muted-foreground">
                                        Wysyłanie klipu...
                                        {uploadPercent !== null
                                            ? ` ${uploadPercent}%`
                                            : ''}
                                    </p>
                                </div>
                            )}

                            <Button
                                data-testid="clip-upload-submit"
                                type="submit"
                                disabled={processing || !!fileError}
                            >
                                Wyślij do analizy
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CreateAnalysis.layout = {
    breadcrumbs: [
        {
            title: 'Wgraj klip',
            href: create(),
        },
    ],
    backHref: dashboard(),
};
