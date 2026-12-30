<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Jenis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LampiranController extends Controller
{
    public function store(Request $request, string $slug, int $id): RedirectResponse
    {
        $jenis = Jenis::fromSlug($slug);
        Gate::authorize($jenis->akses()[1]);
        $dokumen = $jenis->model()::findOrFail($id);
        $file = $request->validate(['file' => 'required|'.Attachment::ATURAN], array_combine(array_map(fn ($k) => "file.$k", array_keys(Attachment::PESAN)), Attachment::PESAN))['file'];
        Attachment::simpan($dokumen, $file, $request->user());

        return back()->with('success', 'Lampiran ditambahkan.');
    }

    public function show(int $id): StreamedResponse
    {
        [$lampiran, $jenis] = $this->cari($id);
        Gate::authorize($jenis->akses()[0]);
        abort_unless(Storage::disk('local')->exists($lampiran->path), 404);

        return Storage::disk('local')->response($lampiran->path, $lampiran->name);
    }

    public function destroy(int $id): RedirectResponse
    {
        [$lampiran, $jenis] = $this->cari($id);
        Gate::authorize($jenis->akses()[1]);
        $dokumen = $jenis->model()::findOrFail($lampiran->document_id);
        $lampiran->delete();
        Storage::disk('local')->delete($lampiran->path);
        ActivityLog::tulis('lampiran dihapus', $dokumen, ['berkas' => $lampiran->name]);

        return back()->with('success', 'Lampiran dihapus.');
    }

    /** @return array{0: Attachment, 1: Jenis} */
    private function cari(int $id): array
    {
        $lampiran = Attachment::findOrFail($id);

        return [$lampiran, Jenis::from($lampiran->document_type)];
    }
}
