<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const COMPANY = ['company_name' => '', 'company_address' => '', 'company_phone' => '', 'company_email' => '', 'company_npwp' => ''];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    public function namaLog(): string
    {
        return ucfirst($this->key);
    }

    /** @return array<string, string> */
    public static function company(): array
    {
        return static::whereIn('key', array_keys(self::COMPANY))->pluck('value', 'key')->filter(fn ($v) => filled($v))->all() + self::COMPANY;
    }

    /** Tanggal mulai pembukuan, atau null jika belum diatur. */
    public static function startDate(): ?CarbonImmutable
    {
        $value = static::find('start_date')?->value;

        return $value ? CarbonImmutable::parse($value) : null;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
