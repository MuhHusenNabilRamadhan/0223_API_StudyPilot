<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GeneratePracticeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $c = config('studypilot.practice');

        return [
            'materi_id' => ['nullable', 'integer', 'min:1'],
            'topik_id' => ['nullable', 'integer', 'min:1'],
            'jumlah' => ['nullable', 'integer', 'min:'.$c['min_count'], 'max:'.$c['max_count']],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $v): void {
                if ($v->errors()->isEmpty() && ! $this->filled('materi_id') && ! $this->filled('topik_id')) {
                    $v->errors()->add('materi_id', 'Pilih materi atau topik terlebih dahulu.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $c = config('studypilot.practice');

        return [
            'materi_id.integer' => 'Materi tidak valid.',
            'topik_id.integer' => 'Topik tidak valid.',
            'jumlah.integer' => 'Jumlah soal harus berupa angka.',
            'jumlah.min' => 'Jumlah soal minimal '.$c['min_count'].'.',
            'jumlah.max' => 'Jumlah soal maksimal '.$c['max_count'].'.',
        ];
    }
}
