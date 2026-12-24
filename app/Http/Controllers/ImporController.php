<?php

namespace App\Http\Controllers;

use App\Services\ImporExcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Unggah, lihat pratinjau, lalu simpan. Berkasnya hanya disimpan selama pratinjau. */
class ImporController extends Controller
{
    public function __construct(private ImporExcel $impor) {}

    public function index(): View
    {
        return view('impor.index', ['kinds' => ImporExcel::JENIS]);
    }

    public function template(string $jenis): StreamedResponse
    {
        abort_unless(isset(ImporExcel::JENIS[$jenis]), 404);

        return $this->impor->contoh($jenis);
    }

    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate(['jenis' => 'required|in:'.implode(',', array_keys(ImporExcel::JENIS)), 'berkas' => 'required|file|extensions:xlsx|max:5120'],
            ['jenis.required' => 'Pilih data yang diimpor.', 'berkas.extensions' => 'Berkas harus Excel (.xlsx).', 'berkas.max' => 'Berkas paling besar 5 MB.']);
        $this->bersihkan($request);
        $request->session()->put('impor', ['jenis' => $data['jenis'], 'berkas' => $data['berkas']->store('impor', 'local'), 'nama' => mb_substr($data['berkas']->getClientOriginalName(), 0, 150)]);

        return redirect()->route('impor.preview');
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $impor = $this->sedang($request);
        if (! $impor) {
            return redirect()->route('impor.index')->with('error', 'Unggah berkasnya dulu.');
        }

        return view('impor.preview', ['import' => $impor, 'kind' => ImporExcel::JENIS[$impor['jenis']],
            'result' => $this->impor->jalankan($impor['jenis'], Storage::disk('local')->path($impor['berkas']), $request->user(), simpan: false)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $impor = $this->sedang($request);
        if (! $impor) {
            return redirect()->route('impor.index')->with('error', 'Unggah berkasnya dulu.');
        }
        $hasil = $this->impor->jalankan($impor['jenis'], Storage::disk('local')->path($impor['berkas']), $request->user(), simpan: true);
        if ($hasil['galat'] !== [] || $hasil['baris'] === []) {
            return redirect()->route('impor.preview')->with('error', 'Belum ada yang disimpan. Datanya berubah sejak pratinjau, periksa lagi.');
        }
        $this->bersihkan($request);

        return redirect()->route('impor.index')->with('success', ImporExcel::JENIS[$impor['jenis']][0].': '.$hasil['baru'].' baris baru, '.$hasil['ubah'].' diperbarui.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->bersihkan($request);

        return redirect()->route('impor.index');
    }

    /** @return array{jenis: string, berkas: string, nama: string}|null */
    private function sedang(Request $request): ?array
    {
        $impor = $request->session()->get('impor');

        return $impor && Storage::disk('local')->exists($impor['berkas']) ? $impor : null;
    }

    /** Hapus berkas impor ini, juga berkas lama yang ditinggalkan. */
    private function bersihkan(Request $request): void
    {
        $disk = Storage::disk('local');
        if ($impor = $request->session()->pull('impor')) {
            $disk->delete($impor['berkas']);
        }
        $disk->delete(array_filter($disk->files('impor'), fn ($f) => $disk->lastModified($f) < now()->subDay()->getTimestamp()));
    }
}
