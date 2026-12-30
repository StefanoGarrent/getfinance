<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Account extends Model
{
    use HasFactory, Tercatat;

    /** Kelompok => [nama, jenis]. Urutannya dipakai laporan. */
    public const GROUPS = [
        'kas_bank' => ['Kas dan bank', 'aset'],
        'piutang' => ['Piutang', 'aset'],
        'persediaan' => ['Persediaan', 'aset'],
        'aset_lancar' => ['Aset lancar lain', 'aset'],
        'aset_tetap' => ['Aset tetap', 'aset'],
        'aset_lain' => ['Aset lain', 'aset'],
        'utang_lancar' => ['Utang jangka pendek', 'kewajiban'],
        'utang_panjang' => ['Utang jangka panjang', 'kewajiban'],
        'ekuitas' => ['Ekuitas', 'ekuitas'],
        'pendapatan' => ['Pendapatan usaha', 'pendapatan'],
        'hpp' => ['Harga pokok penjualan', 'beban'],
        'beban' => ['Beban operasional', 'beban'],
        'pendapatan_lain' => ['Pendapatan lain', 'pendapatan'],
        'beban_lain' => ['Beban lain', 'beban'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_postable' => 'boolean', 'is_active' => 'boolean', 'parent_id' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function type(): string
    {
        return self::GROUPS[$this->group][1];
    }

    /** Saldo normalnya di debit (aset dan beban). */
    public function isDebitNormal(): bool
    {
        return in_array($this->type(), ['aset', 'beban'], true);
    }

    public function isProfitLoss(): bool
    {
        return in_array($this->type(), ['pendapatan', 'beban'], true);
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }

    public function isUsed(): bool
    {
        foreach ([[JournalLine::class, 'account_id'], [ManualJournalLine::class, 'account_id'], [CashEntryLine::class, 'account_id'],
            [OpeningEntryLine::class, 'account_id'], [CashEntry::class, 'cash_account_id'], [CashTransfer::class, 'from_id'],
            [CashTransfer::class, 'to_id'], [CashTransfer::class, 'fee_account_id'], [StockAdjustment::class, 'account_id'],
            [ItemCategory::class, 'inventory_account_id'], [ItemCategory::class, 'cogs_account_id'], [ItemCategory::class, 'sales_account_id']] as [$model, $column]) {
            if ($model::where($column, $this->id)->exists()) {
                return true;
            }
        }

        foreach (['payments' => 'cash_account_id', 'refunds' => 'cash_account_id', 'invoice_lines' => 'account_id', 'bank_reconciliations' => 'account_id'] as $table => $column) {
            if (DB::table($table)->where($column, $this->id)->exists()) {
                return true;
            }
        }

        foreach (['payments' => ['discount_account_id'], 'assets' => ['asset_account_id', 'accumulated_account_id', 'expense_account_id', 'offset_account_id'], 'asset_disposals' => ['cash_account_id', 'result_account_id'], 'withholdings' => ['prepaid_account_id', 'payable_account_id'],
            'reimbursement_lines' => ['account_id']] as $table => $columns) {
            if (DB::table($table)->where(fn ($q) => array_map(fn ($c) => $q->orWhere($c, $this->id), $columns))->exists()) {
                return true;
            }
        }

        // Keperluan kas yang belum pernah dipakai tidak menahan akunnya.
        return CashCategory::where('account_id', $this->id)->get()->contains(fn (CashCategory $k) => $k->isUsed());
    }

    /** Akun yang boleh dipilih di dokumen biasa. */
    public function scopeSelectable(Builder $query): void
    {
        $query->where('is_active', true)->where('is_postable', true)->whereNull('control')->orderBy('code');
    }

    public function scopeCash(Builder $query): void
    {
        $query->where('group', 'kas_bank')->where('is_postable', true)->orderBy('code');
    }

    public static function system(string $key): self
    {
        return static::where('system_key', $key)->first() ?? throw new RuntimeException("Akun sistem {$key} tidak ada.");
    }

    /** @return array<int, string> */
    public static function groupsOf(string ...$types): array
    {
        return array_keys(array_filter(self::GROUPS, fn (array $g) => in_array($g[1], $types, true)));
    }
}
