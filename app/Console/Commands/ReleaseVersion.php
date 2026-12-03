<?php

namespace App\Console\Commands;

use App\Support\Changelog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Closes a version: the "Unreleased" entries of CHANGELOG.md become
 * `version`, dated today, and the README's "What's new" list follows.
 * Committing and tagging stay in your hands; the command prints how.
 */
class ReleaseVersion extends Command
{
    protected $signature = 'release {version : The new version, such as 1.4.0}';

    protected $description = 'Turn the Unreleased changelog entries into a new version and update the README';

    public function handle(): int
    {
        $version = ltrim((string) $this->argument('version'), 'v');
        $changelog = new Changelog(base_path('CHANGELOG.md'));

        try {
            $changelog->release($version, CarbonImmutable::now((string) config('lanceaovivo.timezone'))->toDateString());
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $changelog->save();
        $readme = (string) file_get_contents(base_path('README.md'));
        file_put_contents(base_path('README.md'), (new Changelog(base_path('CHANGELOG.md')))->syncedReadme($readme));

        $this->components->info("CHANGELOG.md and the README now show version {$version}.");
        $this->line('  Then:');
        $this->line("    git commit -am \"Release v{$version}\"");
        $this->line("    git tag -a v{$version} -m \"v{$version}\"");
        $this->line('    git push --follow-tags');

        return self::SUCCESS;
    }
}
