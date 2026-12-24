<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    public function test_backup_can_be_restored_and_old_ones_are_removed(): void
    {
        $storage = sys_get_temp_dir().'/gf-'.uniqid();
        File::ensureDirectoryExists($storage.'/app/private/lampiran');
        File::put($storage.'/app/private/lampiran/nota.jpg', 'gambar');
        $this->app->useStoragePath($storage);

        try {
            $text = "Nota 'miring' \\ baris\nkedua é";
            Account::where('code', '6106')->update(['name' => $text]);

            foreach ([1, 2, 3] as $i) {
                $this->travel(1)->seconds();
                $this->artisan('app:backup', ['--keep' => 2])->assertSuccessful();
            }
            $files = File::glob($storage.'/backups/*');
            $this->assertCount(2, $files);

            $zip = new ZipArchive;
            $zip->open(end($files));
            $this->assertSame('gambar', $zip->getFromName('berkas/lampiran/nota.jpg'));
            $sql = $zip->getFromName('database.sql');
            $zip->close();
            $this->assertStringContainsString('CREATE TABLE `journals`', $sql);

            preg_match_all('/^INSERT INTO `accounts`.*?\\);$/ms', $sql, $insert);
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            DB::table('accounts')->delete();
            DB::unprepared(implode("\n", $insert[0]));
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            $this->assertSame($text, Account::where('code', '6106')->value('name'));
        } finally {
            File::deleteDirectory($storage);
        }
    }
}
