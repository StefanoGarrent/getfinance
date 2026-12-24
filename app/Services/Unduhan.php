<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Unduhan daftar sebagai CSV, atau Excel jika alamatnya berisi format=xlsx. */
class Unduhan
{
    public function __construct(private Csv $csv, private Xlsx $xlsx, private Request $request) {}

    public function excel(): bool
    {
        return $this->request->query('format') === 'xlsx';
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, string|int|float|null>>  $rows
     */
    public function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        return $this->excel() ? $this->xlsx->download($name, $header, $rows) : $this->csv->download($name, $header, $rows);
    }
}
