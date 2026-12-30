<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        if (is_string($this->input('nama_topik'))) {
            $data['nama_topik'] = trim($this->input('nama_topik'));
        }
        if (is_string($this->input('deskripsi'))) {
            $v = trim($this->input('deskripsi'));
            $data['deskripsi'] = $v === '' ? null : $v;
        }
        if ($this->input('pertemuan_ke') === '') {
            $data['pertemuan_ke'] = null;
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        return [
            'nama_topik' => ['required', 'string', 'max:150'],
            'pertemuan_ke' => ['nullable', 'integer', 'min:1', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_topik.required' => 'Nama pertemuan/topik wajib diisi.',
            'nama_topik.max' => 'Nama topik maksimal 150 karakter.',
            'pertemuan_ke.integer' => 'Pertemuan ke- harus berupa angka.',
            'pertemuan_ke.min' => 'Pertemuan ke- minimal 1.',
            'pertemuan_ke.max' => 'Pertemuan ke- maksimal 100.',
            'deskripsi.max' => 'Deskripsi maksimal 2000 karakter.',
        ];
    }
}
