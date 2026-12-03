<?php

namespace Tests\Feature;

use App\Support\Changelog;
use Tests\TestCase;

/** CHANGELOG.md is the project's version history, and the README shows its latest versions. */
class ChangelogTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/changelog-'.uniqid();
        mkdir($this->dir);
        copy(base_path('CHANGELOG.md'), "{$this->dir}/CHANGELOG.md");
        copy(base_path('README.md'), "{$this->dir}/README.md");
        $this->app->setBasePath($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/*") ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_the_readme_shows_the_latest_versions_of_the_changelog(): void
    {
        $this->artisan('changelog:readme --check')
            ->expectsOutputToContain('up to date')
            ->assertSuccessful();
    }

    public function test_versions_go_newest_first_each_with_a_date_and_titled_entries(): void
    {
        $versions = array_values(array_filter((new Changelog("{$this->dir}/CHANGELOG.md"))->versions(), fn (array $v) => $v['version'] !== 'Unreleased'));
        $this->assertNotEmpty($versions);

        foreach ($versions as $i => $version) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $version['date'], "{$version['version']} has a date");
            if ($i > 0) {
                $this->assertTrue(version_compare($versions[$i - 1]['version'], $version['version'], '>'), 'Newest first');
            }
            foreach ($version['sections'] as $entries) {
                foreach ($entries as $entry) {
                    $this->assertStringStartsWith('**', $entry, "Entries of {$version['version']} start with a bold title");
                }
            }
        }
    }

    public function test_a_release_turns_the_unreleased_entries_into_a_version(): void
    {
        $changelog = new Changelog("{$this->dir}/CHANGELOG.md");
        $latest = (string) $changelog->latest();
        [$major, $minor] = explode('.', $latest);
        $next = $major.'.'.($minor + 1).'.0';

        file_put_contents("{$this->dir}/CHANGELOG.md", str_replace(
            "## [Unreleased]\n",
            "## [Unreleased]\n\n### Added\n\n- **Placar no relógio**: the score on smartwatches.\n",
            (string) file_get_contents("{$this->dir}/CHANGELOG.md"),
        ));

        $this->artisan("release v{$next}")->assertSuccessful();

        $text = (string) file_get_contents("{$this->dir}/CHANGELOG.md");
        $this->assertStringContainsString("## [Unreleased]\n\n## [{$next}] - ".now('America/Sao_Paulo')->toDateString()."\n\n### Added\n\n- **Placar no relógio**", $text);
        $this->assertStringContainsString('[Unreleased]: '.Changelog::REPOSITORY."/compare/v{$next}...HEAD", $text);
        $this->assertStringContainsString("[{$next}]: ".Changelog::REPOSITORY."/compare/v{$latest}...v{$next}", $text);
        $this->assertSame(1, substr_count($text, '[Unreleased]: '));
        $this->assertStringContainsString("**[{$next}](CHANGELOG.md#".str_replace('.', '', $next), (string) file_get_contents("{$this->dir}/README.md"));
        $this->assertStringContainsString('Placar no relógio', (string) file_get_contents("{$this->dir}/README.md"));

        // Nothing left to release, and no going back in numbers.
        $this->artisan('release '.$major.'.'.($minor + 2).'.0')->expectsOutputToContain('nothing under "Unreleased"')->assertFailed();
        $this->artisan("release {$latest}")->assertFailed();
        $this->artisan('release next')->assertFailed();
    }

    public function test_an_entry_without_a_bold_title_is_named_by_its_first_words(): void
    {
        $this->assertSame('Faster lineups', Changelog::title('Faster lineups: they load at once.'));
        $this->assertSame('Especial Grenal', Changelog::title('**Especial Grenal** at `/grenal`: the round.'));
    }
}
