<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Unggah materi: judul_materi + TEPAT SATU sumber (file | gambar[] | teks). SRS 6.1.
 */
class UploadMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        if (is_string($this->input('judul_materi'))) {
            $data['judul_materi'] = trim($this->input('judul_materi'));
        }
        if (is_string($this->input('teks')) && trim($this->input('teks')) === '') {
            $data['teks'] = null;
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        $u = config('studypilot.upload');
        $dok = implode(',', $u['document_ext']);
        $img = implode(',', $u['image_ext']);

        return [
            'judul_materi' => ['required', 'string', 'max:150'],
            'file' => ['nullable', 'file', "extensions:$dok", "mimes:$dok", 'max:'.$u['max_document_kb']],
            'gambar' => ['nullable', 'array', 'max:'.$u['max_images']],
            'gambar.*' => ['file', "extensions:$img", "mimes:$img", 'max:'.$u['max_image_kb']],
            'teks' => ['nullable', 'string', 'max:'.$u['max_text_chars']],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $adaFile = $this->file('file') instanceof UploadedFile;
                $gambar = array_filter((array) $this->file('gambar'), static fn ($f) => $f instanceof UploadedFile);
                $adaGambar = count($gambar) > 0;
                $adaTeks = is_string($this->input('teks')) && $this->input('teks') !== '';

                $jumlah = (int) $adaFile + (int) $adaGambar + (int) $adaTeks;
                if ($jumlah === 0) {
                    $validator->errors()->add('file', 'Pilih satu dokumen, beberapa gambar, atau tulis materi dalam bentuk teks.');

                    return;
                }
                if ($jumlah > 1) {
                    $validator->errors()->add('file', 'Gunakan hanya satu jenis sumber per unggahan (dokumen, gambar, atau teks).');

                    return;
                }
                if ($adaGambar) {
                    $total = array_sum(array_map(static fn (UploadedFile $f) => (int) $f->getSize(), $gambar));
                    $batas = (int) config('studypilot.upload.max_total_image_kb') * 1024;
                    if ($total > $batas) {
                        $validator->errors()->add('gambar', 'Total ukuran gambar maksimal '.intdiv($batas, 1048576).' MB per unggahan.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'judul_materi.required' => 'Judul materi wajib diisi.',
            'judul_materi.max' => 'Judul materi maksimal 150 karakter.',
            'file.file' => 'Berkas tidak valid.',
            'file.extensions' => 'Format dokumen yang diperbolehkan: PDF, DOC, DOCX, PPT, PPTX.',
            'file.mimes' => 'Format dokumen yang diperbolehkan: PDF, DOC, DOCX, PPT, PPTX.',
            'file.max' => 'Ukuran dokumen maksimal 20 MB.',
            'gambar.array' => 'Data gambar tidak valid.',
            'gambar.max' => 'Maksimal 5 gambar per unggahan.',
            'gambar.*.file' => 'Berkas gambar tidak valid.',
            'gambar.*.extensions' => 'Format gambar yang diperbolehkan: JPG, JPEG, PNG.',
            'gambar.*.mimes' => 'Format gambar yang diperbolehkan: JPG, JPEG, PNG.',
            'gambar.*.max' => 'Ukuran tiap gambar maksimal 5 MB.',
            'teks.max' => 'Teks materi terlalu panjang.',
        ];
    }
}
