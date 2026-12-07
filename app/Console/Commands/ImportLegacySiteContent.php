<?php

namespace App\Console\Commands;

use App\Actions\Imports\ImportLegacyContent;
use App\Models\ClubSetting;
use App\Models\OpeningHour;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

class ImportLegacySiteContent extends Command
{
    protected $signature = 'cms:import-legacy {bundle : Reviewed local JSON bundle} {--apply : Write records; otherwise only show counts} {--admin= : Administrator ID}';

    protected $description = 'Import reviewed ActiveFit site content into local/testing only, without deleting existing content.';

    public function handle(ImportLegacyContent $import): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Import is restricted to local/testing environments.');

            return self::FAILURE;
        }
        $file = realpath($this->argument('bundle'));
        if ($file === false || ! is_file($file)) {
            $this->error('Import bundle not found.');

            return self::FAILURE;
        }
        $entries = $import->read($file);
        $this->table(['Section', 'Records'], collect($entries)->countBy('kind')->map(fn ($count, $kind) => [$kind, $count])->values()->all());
        if (! $this->option('apply')) {
            $this->info('Preview only; no records written.');

            return self::SUCCESS;
        }
        $actor = User::whereKey($this->option('admin'))->where('role', 'admin')->whereNull('suspended_at')->firstOrFail();
        $lock = fopen(dirname($file).'/import.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another import is running.');
        }
        try {
            $receiptFile = $file.'.receipt.json';
            $receipt = is_file($receiptFile) ? json_decode(File::get($receiptFile), true, 512, JSON_THROW_ON_ERROR) : [];
            $backup = dirname($file).'/contact-before-import.json';
            if (! is_file($backup)) {
                File::put($backup, json_encode(['club' => ClubSetting::find(1)?->toArray(), 'hours' => OpeningHour::all()->toArray()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
                chmod($backup, 0600);
            }
            $created = 0;
            foreach ($entries as $entry) {
                $key = $entry['kind'].':'.$entry['source'];
                if (isset($receipt[$key])) {
                    continue;
                }
                $record = $import->import($actor, $entry, dirname($file));
                $receipt[$key] = ['model' => $record::class, 'id' => $record->getKey()];
                File::replace($receiptFile, json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                chmod($receiptFile, 0600);
                $created++;
            }
            $this->info('Processed '.$created.' records. Existing records and historical sales were preserved.');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return self::SUCCESS;
    }
}
