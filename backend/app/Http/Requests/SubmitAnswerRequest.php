<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('jawaban'))) {
            $this->merge(['jawaban' => strtoupper(trim($this->input('jawaban')))]);
        }
    }

    public function rules(): array
    {
        return [
            'soal_id' => ['required', 'integer', 'min:1'],
            'jawaban' => ['required', 'string', 'in:A,B,C,D'],
        ];
    }

    public function messages(): array
    {
        return [
            'soal_id.required' => 'Soal tidak valid.',
            'jawaban.required' => 'Pilih salah satu jawaban.',
            'jawaban.in' => 'Jawaban harus salah satu dari A, B, C, atau D.',
        ];
    }
}
