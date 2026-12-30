<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

class Attachment extends Model
{
    public const ATURAN = 'file|mimes:pdf,jpg,jpeg,png,webp|max:10240';

    public const PESAN = ['mimes' => 'Lampiran harus PDF, JPG, PNG, atau WEBP.', 'max' => 'Lampiran paling besar 10 MB.', 'uploaded' => 'Lampiran gagal diunggah. Paling besar 10 MB.'];

    /** Simpan berkas untuk satu dokumen. Berkasnya dibuang lagi jika pencatatannya gagal. */
    public static function simpan(Model $dokumen, UploadedFile $file, User $oleh): self
    {
        $path = $file->store('lampiran', 'local');
        try {
            $lampiran = static::create(['document_type' => $dokumen::jenis()->value, 'document_id' => $dokumen->id, 'path' => $path,
                'name' => mb_substr($file->getClientOriginalName(), -200), 'size' => $file->getSize(), 'uploaded_by' => $oleh->id]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        ActivityLog::tulis('lampiran ditambah', $dokumen, ['berkas' => $lampiran->name]);

        return $lampiran;
    }

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
