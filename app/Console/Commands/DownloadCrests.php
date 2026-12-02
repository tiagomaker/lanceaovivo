<?php

namespace App\Console\Commands;

use App\Feeds\CrestDownloader;
use App\Models\Team;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:crests')]
#[Description('Store a copy of the crest of imported teams that only link to a source image, so link previews show it')]
class DownloadCrests extends Command
{
    public function handle(CrestDownloader $crests): int
    {
        $teams = Team::query()->whereNotNull('external_id')->whereNull('crest_path')->whereNotNull('crest_link')->get();
        $stored = 0;

        foreach ($teams as $team) {
            if ($crests->adopt($team)) {
                $stored++;
                $this->line("✓ {$team->name}");
            } elseif (CrestDownloader::allowed($team->crest_link)) {
                $this->warn("✗ {$team->name}: não foi possível baixar {$team->crest_link}");
            }
        }

        $this->components->info("{$stored} de {$teams->count()} escudos salvos.");

        return self::SUCCESS;
    }
}
