<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pesan'))) {
            $this->merge(['pesan' => trim($this->input('pesan'))]);
        }
    }

    public function rules(): array
    {
        return [
            'pesan' => ['required', 'string', 'min:1', 'max:1000'],
            'percakapan_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'pesan.required' => 'Pesan tidak boleh kosong.',
            'pesan.max' => 'Pesan maksimal 1000 karakter.',
            'percakapan_id.integer' => 'Percakapan tidak valid.',
        ];
    }
}
