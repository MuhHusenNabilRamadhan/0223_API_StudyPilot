<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('judul_materi'))) {
            $this->merge(['judul_materi' => trim($this->input('judul_materi'))]);
        }
    }

    public function rules(): array
    {
        return [
            'judul_materi' => ['required', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'judul_materi.required' => 'Judul materi wajib diisi.',
            'judul_materi.max' => 'Judul materi maksimal 150 karakter.',
        ];
    }
}
