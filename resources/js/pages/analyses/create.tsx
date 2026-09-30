import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import AnalysisController from '@/actions/App/Http/Controllers/AnalysisController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { create } from '@/routes/analyses';

// Mirrors StoreAnalysisRequest::rules() (app/Http/Requests/StoreAnalysisRequest.php):
// max:51200 is kilobytes, and the allowed extensions below. This is a quick
// client-side hint only — the server (including its real-content MIME
// sniffing) remains the source of truth.
const MAX_SIZE_BYTES = 51200 * 1024;
const ALLOWED_EXTENSIONS = ['mp4', 'mov', 'webm', '3gp'];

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

export default function CreateAnalysis() {
    const [fileError, setFileError] = useState<string | null>(null);
    const [uploadPercent, setUploadPercent] = useState<number | null>(null);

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

                                <InputError message={fileError ?? errors.clip} />
                            </div>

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
};
