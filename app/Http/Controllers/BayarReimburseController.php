<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CashEntry;
use App\Models\Reimbursement;
use App\Services\Pembukuan;
use App\Services\ProsesDokumen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ganti uang yang ditalangi: membuat kas keluar sebesar reimburse-nya. */
class BayarReimburseController extends Controller
{
    public function __invoke(Request $request, Pembukuan $buku, ProsesDokumen $proses, int $id): RedirectResponse
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d|after:1999-12-31|before:'.today()->addYear()->toDateString(), 'cash_account_id' => 'required|integer']);
        if (! Account::cash()->where('is_active', true)->whereKey($data['cash_account_id'])->exists()) {
            throw ValidationException::withMessages(['cash_account_id' => 'Pilih rekening kas atau bank yang aktif.']);
        }
        $kas = DB::transaction(function () use ($data, $id, $buku, $proses, $request) {
            $buku->kunci();
            $r = Reimbursement::findOrFail($id);
            $kas = CashEntry::create(['date' => $data['date'], 'status' => 'draft', 'direction' => 'out', 'cash_account_id' => $data['cash_account_id'], 'party' => $r->party, 'total' => $r->total,
                'memo' => 'Ganti uang '.$r->number, 'reimbursement_id' => $r->id, 'project_id' => $r->project_id, 'created_by' => $request->user()->id]);
            $kas->lines()->create(['account_id' => Account::system('reimburse')->id, 'amount' => $r->total, 'memo' => $r->number]);
            $proses->berlakukan($kas, $request->user());

            return $kas->refresh();
        });

        return redirect()->route('dokumen.show', ['reimburse', $id])->with('success', 'Uang '.$kas->party.' sudah diganti lewat '.$kas->number.'.');
    }
}
