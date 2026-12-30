<?php

namespace Tests\Feature;

use App\Models\Account;
use Tests\TestCase;

class AkunTest extends TestCase
{
    public function test_accounts_can_be_added_edited_and_protected(): void
    {
        $this->actingAs($this->finance);
        $bca = ['code' => '1103', 'name' => 'BCA', 'group' => 'kas_bank', 'parent_id' => $this->akun('1100'), 'bank_number' => '123'];
        $this->post('/akun', ['parent_id' => $this->akun('1102')] + $bca)->assertSessionHasErrors('parent_id'); // bukan induk
        $this->post('/akun', ['parent_id' => $this->akun('2100')] + $bca)->assertSessionHasErrors('parent_id'); // beda kelompok
        $this->post('/akun', ['code' => '1102'] + $bca)->assertSessionHasErrors('code');
        $this->post('/akun', $bca + ['control' => 'receivable', 'system_key' => 'x'])->assertSessionHasNoErrors();
        $a = Account::where('code', '1103')->sole();
        $this->assertSame([null, null, true, true], [$a->control, $a->system_key, $a->is_postable, $a->is_active]);

        $this->catat('kas', $this->dataKas('in', '2026-03-01', ['4101' => 100], '1103'));
        $this->put("/akun/{$a->id}", ['group' => 'beban', 'parent_id' => '', 'is_active' => 1] + $bca)->assertSessionHasErrors('group');
        $this->put("/akun/{$a->id}", ['is_header' => 1, 'is_active' => 1] + $bca)->assertSessionHasErrors('group');
        $this->delete("/akun/{$a->id}")->assertSessionHas('error');
        $this->put("/akun/{$a->id}", ['name' => 'BCA Utama'] + $bca)->assertSessionHasNoErrors();
        $this->assertSame(['BCA Utama', false], [$a->fresh()->name, $a->fresh()->is_active]);

        $sistem = Account::system('sales');
        $this->delete("/akun/{$sistem->id}")->assertSessionHas('error');
        $this->put("/akun/{$sistem->id}", ['code' => '4101', 'name' => 'Penjualan', 'group' => 'pendapatan'])->assertSessionHasErrors('is_active');
        $this->delete('/akun/'.$this->akun('1100'))->assertSessionHas('error');
        $this->delete('/akun/'.$this->akun('6106'))->assertSessionHas('success');
        $this->assertDatabaseMissing('cash_categories', ['name' => 'Promosi']); // keperluannya ikut hilang
        $this->get('/akun')->assertOk()->assertSee('BCA Utama')->assertDontSee('Pemasaran');
    }

    public function test_account_cannot_be_its_own_ancestor(): void
    {
        $this->actingAs($this->finance);
        foreach (['6200' => '', '6210' => '6200'] as $code => $parent) {
            $this->post('/akun', ['code' => (string) $code, 'name' => "Induk $code", 'group' => 'beban', 'is_header' => 1, 'parent_id' => $parent ? $this->akun($parent) : ''])->assertSessionHasNoErrors();
        }
        $this->put('/akun/'.$this->akun('6200'), ['code' => '6200', 'name' => 'Induk', 'group' => 'beban', 'is_header' => 1, 'is_active' => 1, 'parent_id' => $this->akun('6210')])
            ->assertSessionHasErrors('parent_id');
    }
}
