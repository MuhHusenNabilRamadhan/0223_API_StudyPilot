<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['kode_mk', 'nama_mk', 'deskripsi'] as $k) {
            if (is_string($this->input($k))) {
                $v = trim($this->input($k));
                $data[$k] = $v === '' && $k !== 'nama_mk' ? null : $v;
            }
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        return [
            'kode_mk' => ['nullable', 'string', 'max:20'],
            'nama_mk' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_mk.required' => 'Nama mata kuliah wajib diisi.',
            'nama_mk.max' => 'Nama mata kuliah maksimal 150 karakter.',
            'kode_mk.max' => 'Kode mata kuliah maksimal 20 karakter.',
            'deskripsi.max' => 'Deskripsi maksimal 2000 karakter.',
        ];
    }
}
