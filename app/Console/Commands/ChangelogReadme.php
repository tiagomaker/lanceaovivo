<?php

namespace App\Console\Commands;

use App\Support\Changelog;
use Illuminate\Console\Command;

/** Brings the README's "What's new" list in line with CHANGELOG.md. */
class ChangelogReadme extends Command
{
    protected $signature = 'changelog:readme {--check : Only report whether the README is up to date}';

    protected $description = "Update the README's \"What's new\" list from CHANGELOG.md";

    public function handle(): int
    {
        $readme = (string) file_get_contents(base_path('README.md'));
        $synced = (new Changelog(base_path('CHANGELOG.md')))->syncedReadme($readme);

        if ($synced === $readme) {
            $this->components->info("The README's \"What's new\" list is up to date.");

            return self::SUCCESS;
        }

        if ($this->option('check')) {
            $this->components->error("The README's \"What's new\" list is out of date. Run `php artisan changelog:readme`.");

            return self::FAILURE;
        }

        file_put_contents(base_path('README.md'), $synced);
        $this->components->info("Updated the README's \"What's new\" list.");

        return self::SUCCESS;
    }
}
