<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Services\Csv;
use App\Services\Sisa;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pelanggan dan pemasok memakai halaman yang sama, dengan hak akses berbeda. */
class KontakController extends Controller
{
    public function index(Request $request, string $jenis): View
    {
        $sisi = $this->sisi($jenis, 'lihat');
        $kontak = $this->daftar($request, $sisi)->paginate(50)->withQueryString();

        return view('kontak.index', ['side' => $sisi, 'slug' => $jenis, 'contacts' => $kontak, 'due' => $this->tagihan($sisi, $kontak->pluck('id')->all())]);
    }

    public function csv(Request $request, string $jenis, Csv $csv): StreamedResponse
    {
        $sisi = $this->sisi($jenis, 'lihat');
        $kontak = $this->daftar($request, $sisi)->get();
        $sisa = $this->tagihan($sisi, $kontak->pluck('id')->all());

        return $csv->download($jenis, ['Kode', 'Nama', 'Nama orang', 'Telepon', 'Email', 'Alamat', 'NPWP', 'Tempo (hari)', 'Sisa tagihan', 'Status'],
            $kontak->map(fn ($k) => [$k->code, $k->name, $k->person, $k->phone, $k->email, $k->address, $k->npwp, $k->terms, $sisa[$k->id] ?? 0, $k->is_active ? 'Aktif' : 'Nonaktif']));
    }

    public function show(string $jenis, int $id): View
    {
        $sisi = $this->sisi($jenis, 'lihat');
        $kontak = Contact::side($sisi)->findOrFail($id);

        return view('kontak.show', ['side' => $sisi, 'slug' => $jenis, 'contact' => $kontak,
            'invoices' => Sisa::tagihan($sisi)->where('i.contact_id', $id)->orderBy('i.due_date')->get()->filter(fn ($f) => $f->sisa > 0)->values(),
            'balances' => Sisa::saldo($sisi, $id)->filter(fn ($s) => $s->sisa > 0)->values()]);
    }

    public function create(string $jenis): View
    {
        $sisi = $this->sisi($jenis, 'kelola');

        return view('kontak.form', ['side' => $sisi, 'slug' => $jenis, 'contact' => new Contact(['is_active' => true, 'terms' => 0, $sisi->kolomKontak() => true])]);
    }

    public function store(Request $request, string $jenis): RedirectResponse
    {
        $sisi = $this->sisi($jenis, 'kelola');
        $kontak = Contact::create($this->validated($request, $sisi) + ['is_active' => true]);

        return redirect()->route('kontak.show', [$jenis, $kontak->id])->with('success', "{$sisi->kontak()} ditambahkan.");
    }

    public function edit(string $jenis, int $id): View
    {
        $sisi = $this->sisi($jenis, 'kelola');

        return view('kontak.form', ['side' => $sisi, 'slug' => $jenis, 'contact' => Contact::side($sisi)->findOrFail($id)]);
    }

    public function update(Request $request, string $jenis, int $id): RedirectResponse
    {
        $sisi = $this->sisi($jenis, 'kelola');
        $kontak = Contact::side($sisi)->findOrFail($id);
        $kontak->update($this->validated($request, $sisi, $kontak) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('kontak.show', [$jenis, $id])->with('success', "{$sisi->kontak()} diperbarui.");
    }

    public function destroy(string $jenis, int $id): RedirectResponse
    {
        $sisi = $this->sisi($jenis, 'kelola');
        $kontak = Contact::side($sisi)->findOrFail($id);
        if ($kontak->isUsed()) {
            return back()->with('error', "{$sisi->kontak()} ini sudah punya dokumen. Nonaktifkan saja.");
        }
        $kontak->delete();

        return redirect()->route('kontak.index', $jenis)->with('success', "{$sisi->kontak()} dihapus.");
    }

    private function sisi(string $jenis, string $perlu): Sisi
    {
        $sisi = $jenis === 'pelanggan' ? Sisi::Jual : Sisi::Beli;
        Gate::authorize($sisi->jual() ? ['lihat' => 'lihat-penjualan', 'kelola' => 'kelola-pesanan-jual'][$perlu] : ['lihat' => 'lihat-pembelian', 'kelola' => 'kelola-pesanan-beli'][$perlu]);

        return $sisi;
    }

    private function daftar(Request $request, Sisi $sisi): Builder
    {
        $cari = $this->teks($request, 'q');
        $seperti = '%'.addcslashes($cari, '%_\\').'%';

        return Contact::side($sisi)->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $seperti)->orWhere('code', 'like', $seperti)->orWhere('phone', 'like', $seperti)))
            ->when($this->teks($request, 'status') !== 'semua', fn ($q) => $q->where('is_active', true))->orderBy('name')->orderBy('id');
    }

    /** @return Collection<int, int> id kontak => sisa tagihan */
    private function tagihan(Sisi $sisi, array $id): Collection
    {
        return Sisa::tagihan($sisi)->whereIn('i.contact_id', $id)->get()->groupBy('contact_id')->map(fn ($f) => (int) $f->sum('sisa'));
    }

    private function validated(Request $request, Sisi $sisi, ?Contact $kontak = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^\S+$/u', Rule::unique('contacts')->ignore($kontak)],
            'name' => 'required|string|max:200', 'person' => 'nullable|string|max:150', 'phone' => 'nullable|string|max:50', 'email' => 'nullable|email|max:200',
            'address' => 'nullable|string|max:500', 'npwp' => 'nullable|string|max:50', 'terms' => 'required|integer|min:0|max:365',
        ], ['code.regex' => 'Kode tidak boleh berisi spasi.']);
        $data[$sisi->kolomKontak()] = true;

        // Menjadikan kontak pelanggan sekaligus pemasok perlu hak di kedua sisi.
        $lain = $sisi->jual() ? Sisi::Beli : Sisi::Jual;
        if ($request->user()->can($lain->jual() ? 'kelola-pesanan-jual' : 'kelola-pesanan-beli')) {
            $data[$lain->kolomKontak()] = $request->boolean('both') || ($kontak?->isUsed($lain) ?? false);
        }

        return $data;
    }
}
