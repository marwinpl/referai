<?php

namespace App\Http\Requests;

use App\Models\MatchFolder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateMatchFolderRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Reject (don't merge) a case-insensitive collision with another of
     * the requesting user's own folders. Same whereRaw('LOWER(name) = ?')
     * pattern as AnalysisController::resolveMatchFolderId(), scoped to the
     * requesting user and excluding the route-bound folder itself.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $name = $this->input('name');

            if (! is_string($name) || $name === '') {
                return;
            }

            $matchFolder = $this->route('matchFolder');

            $duplicate = MatchFolder::query()
                ->ownedBy($this->user())
                ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->where('id', '!=', $matchFolder->id)
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('name', 'Masz już folder o tej nazwie. Wybierz inną nazwę.');
            }
        });
    }
}
