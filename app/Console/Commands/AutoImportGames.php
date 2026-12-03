<?php

namespace App\Console\Commands;

use App\Feeds\AutoImporter;
use App\Feeds\Data\MatchListing;
use App\Models\AutoImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('games:auto-import {--max=20 : Most matches to import in this run} {--seconds=200 : Stop starting new imports after this many seconds}')]
#[Description('Import the matches of the competitions picked under "Importação automática", with automatic narration on')]
class AutoImportGames extends Command
{
    public function handle(AutoImporter $importer): int
    {
        if (! config('feeds.enabled') || ! AutoImporter::settings()['enabled']) {
            $this->components->info('Automatic import is switched off.');

            return self::SUCCESS;
        }

        $result = $importer->run((int) $this->option('max'), (int) $this->option('seconds'), function (MatchListing $match, AutoImport $record): void {
            $label = "{$record->home} x {$record->away} ({$match->league})";
            $record->status === AutoImport::IMPORTED
                ? $this->components->info("{$label}: imported, game #{$record->game_id}")
                : $this->components->error("{$label}: {$record->error}");
        });

        if ($result === null) {
            $this->components->info('Another search is already running.');

            return self::SUCCESS;
        }

        foreach ($result['errors'] as $league => $error) {
            $this->components->warn("{$league}: {$error}");
        }

        $this->components->info(sprintf('%d found, %d imported, %d failed, %d left for the next run.', $result['found'], $result['imported'], $result['failed'], $result['pending']));

        return self::SUCCESS;
    }
}
