<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * CHANGELOG.md, read and written: its versions, the "What's new" list the
 * README shows (the bold titles of the latest versions), and turning the
 * "Unreleased" entries into a new version.
 */
class Changelog
{
    public const README_START = '<!-- changelog:start';

    public const README_END = '<!-- changelog:end -->';

    public const REPOSITORY = 'https://github.com/tiagomaker/lanceaovivo';

    /** @var list<string> */
    private array $lines;

    public function __construct(private readonly string $path)
    {
        $this->lines = explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($path)));
    }

    /**
     * Every version, newest first, "Unreleased" included when it has entries.
     *
     * @return list<array{version: string, date: string|null, sections: array<string, list<string>>}>
     */
    public function versions(): array
    {
        /** @var list<array{version: string, date: string|null, sections: array<string, list<string>>}> $versions */
        $versions = [];
        $current = null;
        $section = null;

        foreach ($this->lines as $line) {
            if (preg_match('/^## \[([^\]]+)\](?: - (\d{4}-\d{2}-\d{2}))?/', $line, $m)) {
                if ($current !== null) {
                    $versions[] = $current;
                }
                $current = ['version' => $m[1], 'date' => $m[2] ?? null, 'sections' => []];
                $section = null;
            } elseif ($current !== null && preg_match('/^### (.+)$/', $line, $m)) {
                $section = trim($m[1]);
                // A heading that repeats in one version adds to its list.
                $current['sections'][$section] ??= [];
            } elseif ($current !== null && $section !== null && str_starts_with($line, '- ')) {
                $current['sections'][$section][] = substr($line, 2);
            }
        }
        if ($current !== null) {
            $versions[] = $current;
        }

        return array_values(array_filter($versions, fn (array $v) => $v['version'] !== 'Unreleased' || $v['sections'] !== []));
    }

    /** The newest released version, such as "1.3.0". */
    public function latest(): ?string
    {
        foreach ($this->versions() as $version) {
            if ($version['version'] !== 'Unreleased') {
                return $version['version'];
            }
        }

        return null;
    }

    /** The short title of an entry: its bold start, or its first words. */
    public static function title(string $entry): string
    {
        if (preg_match('/^\*\*(.+?)\*\*/', $entry, $m)) {
            return $m[1];
        }

        $plain = trim((preg_split('/[:.](\s|$)/', $entry, 2) ?: [$entry])[0]);

        return mb_strlen($plain) > 60 ? rtrim(mb_substr($plain, 0, 57)).'…' : $plain;
    }

    /** The "What's new" list for the README: the titles of the latest versions. */
    public function readmeBlock(int $count = 3): string
    {
        $out = [self::README_START.' generated from CHANGELOG.md by `php artisan changelog:readme`: edit the changelog, not this list -->', ''];

        foreach (array_slice($this->versions(), 0, $count) as $version) {
            $out[] = $version['version'] === 'Unreleased'
                ? '**[Unreleased](CHANGELOG.md#unreleased)** · on `main`, not released yet'
                : sprintf(
                    '**[%1$s](CHANGELOG.md#%2$s---%3$s)** · %4$s',
                    $version['version'],
                    str_replace('.', '', $version['version']),
                    $version['date'],
                    CarbonImmutable::parse((string) $version['date'])->format('j M Y'),
                );
            $out[] = '';

            foreach ($version['sections'] as $section => $entries) {
                if ($entries !== []) {
                    $out[] = "- {$section}: ".implode(' · ', array_map(self::title(...), $entries));
                }
            }
            $out[] = '';
        }

        $out[] = 'Every version, with the details, is in [CHANGELOG.md](CHANGELOG.md).';
        $out[] = self::README_END;

        return implode("\n", $out);
    }

    /** The README with its "What's new" list brought up to date. */
    public function syncedReadme(string $readme): string
    {
        $start = strpos($readme, self::README_START);
        $end = strpos($readme, self::README_END);

        if ($start === false || $end === false || $end < $start) {
            throw new InvalidArgumentException('The README has no "What\'s new" markers ('.self::README_START.' … '.self::README_END.').');
        }

        return substr($readme, 0, $start).$this->readmeBlock().substr($readme, $end + strlen(self::README_END));
    }

    /**
     * Turns the "Unreleased" entries into version `$version`, dated `$date`,
     * and updates the comparison links at the bottom.
     */
    public function release(string $version, string $date): void
    {
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new InvalidArgumentException("Use a version like 1.4.0, not \"{$version}\".");
        }

        $latest = $this->latest();
        if ($latest !== null && version_compare($version, $latest, '<=')) {
            throw new InvalidArgumentException("Version {$version} must be newer than {$latest}.");
        }

        if (($this->versions()[0]['version'] ?? null) !== 'Unreleased') {
            throw new InvalidArgumentException('There is nothing under "Unreleased" to release.');
        }

        $lines = [];
        foreach ($this->lines as $line) {
            $lines[] = $line;
            if ($line === '## [Unreleased]') {
                array_push($lines, '', "## [{$version}] - {$date}");
            }
        }

        $previous = $latest !== null ? "v{$latest}" : null;
        $links = [
            '[Unreleased]: '.self::REPOSITORY."/compare/v{$version}...HEAD",
            "[{$version}]: ".self::REPOSITORY.($previous ? "/compare/{$previous}...v{$version}" : "/releases/tag/v{$version}"),
        ];

        $lines = array_values(array_filter($lines, fn (string $line) => ! str_starts_with($line, '[Unreleased]: ')));
        $first = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^\[\d+\.\d+\.\d+\]: /', $line)) {
                $first = $i;
                break;
            }
        }

        if ($first === null) {
            $lines = [...array_slice($lines, 0, count($lines) - 1), '', ...$links, ''];
        } else {
            array_splice($lines, $first, 0, $links);
        }

        // "## [Unreleased]" followed by two blank lines reads oddly: keep one.
        $this->lines = explode("\n", (string) preg_replace("/## \[Unreleased\]\n\n\n+/", "## [Unreleased]\n\n", implode("\n", $lines)));
    }

    public function save(): void
    {
        file_put_contents($this->path, implode("\n", $this->lines));
    }
}
