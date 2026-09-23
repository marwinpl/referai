<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class StoreAnalysisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'clip' => ['required', 'file', 'max:51200', File::types(['mp4', 'mov', 'webm', '3gp'])],
        ];
    }

    /**
     * The extension/max-size rules above trust the filename and the
     * client-supplied header. This checks the real file content via
     * finfo, so a renamed non-video file is still rejected (E7).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $file = $this->file('clip');

            if (! $file || ! $file->isValid()) {
                return;
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $file->getRealPath()) : false;

            if ($finfo) {
                finfo_close($finfo);
            }

            if (! is_string($mime) || ! str_starts_with($mime, 'video/')) {
                $validator->errors()->add('clip', 'Plik nie wygląda na prawidłowy klip wideo.');
            }
        });
    }
}
