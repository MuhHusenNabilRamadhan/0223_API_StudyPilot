<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Ganti file sebuah materi: satu dokumen ATAU satu gambar. */
class ReplaceFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $u = config('studypilot.upload');
        $semua = implode(',', array_merge($u['document_ext'], $u['image_ext']));

        return [
            'file' => ['required', 'file', "extensions:$semua", "mimes:$semua", 'max:'.$u['max_document_kb']],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file pengganti.',
            'file.file' => 'Berkas tidak valid.',
            'file.extensions' => 'Format yang diperbolehkan: PDF, DOC, DOCX, PPT, PPTX, JPG, JPEG, PNG.',
            'file.mimes' => 'Format yang diperbolehkan: PDF, DOC, DOCX, PPT, PPTX, JPG, JPEG, PNG.',
            'file.max' => 'Ukuran file maksimal 20 MB.',
        ];
    }
}
