<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $cari = $this->teks($request, 'q');
        $dari = $this->tanggal($request, 'from');
        $sampai = $this->tanggal($request, 'to');

        return view('log', ['logs' => ActivityLog::query()
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('subject_label', 'like', '%'.addcslashes($cari, '%_\\').'%')->orWhere('user_name', 'like', '%'.addcslashes($cari, '%_\\').'%')))
            ->when($dari, fn ($q) => $q->where('created_at', '>=', $dari))
            ->when($sampai, fn ($q) => $q->where('created_at', '<', $sampai->addDay()))
            ->orderByDesc('id')->paginate(50)->withQueryString()]);
    }
}
