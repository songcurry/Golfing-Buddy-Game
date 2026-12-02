<?php

use App\Modules\Region\Logic\Api\RegionLogic;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Explicit CLI import only. Never runs during startup, and never changes existing region rows.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $database = $argv[1] ?? '';
    if (! $database || config('database.connections.mysql.database') !== $database) {
        throw new RuntimeException('Pass the configured database name explicitly: php scripts/import-regions.php ballmate');
    }
    $directory = __DIR__.'/../database/sql';
    $manifest = json_decode(file_get_contents($directory.'/regions-2023.manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $file = $directory.'/regions-2023.sql.gz';
    if ($manifest['version'] !== RegionLogic::DATA_VERSION || ! hash_equals($manifest['sql_gzip_sha256'], hash_file('sha256', $file))) {
        throw new RuntimeException('Region data version or checksum mismatch');
    }
    if (! Schema::hasTable('address_regions')) {
        DB::unprepared(file_get_contents($directory.'/upgrade-regions.sql'));
    }
    $existing = DB::table('address_regions')->count();
    if ($existing) {
        $matching = DB::table('address_regions')->where('data_version', $manifest['version'])->count();
        if ($existing === $manifest['total'] && $matching === $existing) {
            echo "Region dataset already imported; no rows changed.\n";
            exit(0);
        }
        throw new RuntimeException('Nonempty address_regions table differs; refusing to overwrite or append');
    }
    $stream = gzopen($file, 'rb');
    if (! $stream) {
        throw new RuntimeException('Cannot open region SQL archive');
    }
    try {
        DB::transaction(function () use ($stream, $manifest) {
            $batches = 0;
            while (($statement = gzgets($stream)) !== false) {
                if (! str_starts_with($statement, 'INSERT INTO `address_regions` ') || ! str_ends_with(trim($statement), ';')) {
                    throw new RuntimeException('Unexpected SQL in region archive');
                }
                DB::unprepared($statement);
                if (++$batches % 200 === 0) {
                    echo 'Imported '.($batches * 500)." rows...\n";
                }
            }
            if (DB::table('address_regions')->count() !== $manifest['total']) {
                throw new RuntimeException('Imported row count mismatch; transaction rolled back');
            }
        });
    } finally {
        gzclose($stream);
    }
    echo 'Imported '.$manifest['total'].' region rows ('.$manifest['version'].").\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
