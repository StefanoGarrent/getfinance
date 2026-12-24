<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Nyalakan atau matikan penyusutan otomatis. Yang menyalakan tercatat sebagai pembuat dokumennya. */
class SusutOtomatisController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $nyala = $request->boolean('nyala');
        Setting::put('susut_otomatis', $nyala ? (string) $request->user()->id : null);
        ActivityLog::tulis($nyala ? 'dinyalakan' : 'dimatikan', new Setting(['key' => 'penyusutan otomatis']));

        return back()->with('success', $nyala ? 'Penyusutan dicatat otomatis setiap bulan berakhir.' : 'Penyusutan otomatis dimatikan.');
    }
}
