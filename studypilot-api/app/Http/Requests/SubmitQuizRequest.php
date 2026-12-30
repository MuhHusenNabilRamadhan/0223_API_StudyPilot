<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $daftar = $this->input('jawaban');

        if (is_array($daftar)) {
            foreach ($daftar as $i => $j) {
                if (
                    is_array($j)
                    && isset($j['jawaban'])
                    && is_string($j['jawaban'])
                ) {
                    $daftar[$i]['jawaban'] = strtoupper(trim($j['jawaban']));
                }
            }

            $this->merge(['jawaban' => $daftar]);
        }
    }

    public function rules(): array
    {
        return [
            // Daftar kosong diperbolehkan untuk auto-submit ketika waktu habis.
            'jawaban' => ['present', 'array', 'max:50'],
            'jawaban.*.soal_id' => ['required', 'integer', 'min:1', 'distinct'],
            'jawaban.*.jawaban' => ['required', 'string', 'in:A,B,C,D'],
        ];
    }

    public function messages(): array
    {
        return [
            'jawaban.present' => 'Data jawaban harus dikirim.',
            'jawaban.array' => 'Format jawaban tidak valid.',
            'jawaban.*.soal_id.required' => 'Soal tidak valid.',
            'jawaban.*.soal_id.distinct' => 'Terdapat soal yang dijawab lebih dari satu kali.',
            'jawaban.*.jawaban.required' => 'Jawaban soal tidak boleh kosong.',
            'jawaban.*.jawaban.in' => 'Jawaban harus salah satu dari A, B, C, atau D.',
        ];
    }
}
