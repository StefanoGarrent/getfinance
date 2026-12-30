<?php

namespace App\Http\Controllers;

use App\Models\Jenis;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CariController extends Controller
{
    /** Cari di semua jenis dokumen yang boleh dilihat pengguna. */
    public function __invoke(Request $request): View
    {
        $cari = $this->teks($request, 'q');
        $seperti = '%'.addcslashes($cari, '%_\\').'%';
        $hasil = $cari === '' ? collect() : collect(Jenis::cases())
            ->filter(fn (Jenis $j) => $request->user()->can($j->akses()[0]))
            ->flatMap(fn (Jenis $j) => $j->model()::where(fn ($q) => $q->where('number', 'like', $seperti)->orWhere('memo', 'like', $seperti)
                ->when(in_array($j, [Jenis::Kas, Jenis::Reimburse], true), fn ($q) => $q->orWhere('party', 'like', $seperti))
                ->when($j === Jenis::Aset, fn ($q) => $q->orWhere('name', 'like', $seperti))
                ->when($j->sisi(), fn ($q) => $q->orWhereHas('contact', fn ($q) => $q->where('name', 'like', $seperti))))->orderByDesc('date')->orderByDesc('id')->limit(25)->get())
            ->sortByDesc('date')->take(50);

        return view('cari', ['documents' => $hasil, 'query' => $cari]);
    }
}
