<?php

namespace App\Support;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Team;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Draws the 1200×630 picture that chat apps and social networks show when a
 * match link is shared: both crests, the score (or kick-off time) and the
 * match status, in the same colours as the scoreboard on the site.
 *
 * Everything is drawn at twice the size and scaled down, which gives GD's
 * hard-edged polygons and pills a smooth, antialiased edge.
 */
final class MatchShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** Supersampling factor for the whole card. */
    private const K = 2;

    private const PITCH = '#0f3d2e';

    private const PITCH_DEEP = '#082419';

    private const CHALK = '#eef3ec';

    private const FLOOD = '#f2b33d';

    private const CARD_RED = '#d9382c';

    /** Crest paths in the 40×46 viewBox the site uses (resources/js/lib/crest.ts). */
    private const CREST_PATHS = [
        'classic' => ['M20 1.5 37.5 6v16.5c0 11.2-7.4 18.4-17.5 22-10.1-3.6-17.5-10.8-17.5-22V6Z', 27],
        'round' => ['M20 4.5a18.5 18.5 0 1 1 0 37a18.5 18.5 0 1 1 0-37Z', 27.5],
        'iberian' => ['M3 3h34v24a17 17 0 0 1-34 0Z', 27.5],
        'hexagon' => ['M20 2 37.5 12v22L20 44 2.5 34V12Z', 27.5],
        'square' => ['M8 4h24a5 5 0 0 1 5 5v28a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V9a5 5 0 0 1 5-5Z', 27.5],
        'crown' => ['M2.5 8 9 3l5.5 4L20 2l5.5 5L31 3l6.5 5v14c0 11.5-7.4 18.6-17.5 22.5C9.9 40.6 2.5 33.5 2.5 22Z', 28.5],
    ];

    private GdImage $im;

    public static function forGame(Game $game): string
    {
        return (new self)->drawGame($game);
    }

    /** The site-wide card used by the home page and as a fallback. */
    public static function brand(): string
    {
        return (new self)->drawBrand();
    }

    private function drawGame(Game $game): string
    {
        $game->loadMissing('homeTeam', 'awayTeam', 'events.player');
        $this->canvas();

        // Header: wordmark on the left, competition on the right.
        $this->text('display-black', 44, 64, 92, self::FLOOD, config('app.name'));
        $where = collect([$game->competition, $game->round])->filter()->implode(', ');
        $this->text('medium', 26, 1136, 88, [self::CHALK, 0.75], $this->fit('medium', 26, $where, 640), 'right');
        $this->rect(64, 124, 1136, 126, ['#ffffff', 0.1]);

        // Teams.
        $scorers = MatchMeta::scorers($game);
        foreach ([[$game->homeTeam, 250, $scorers['home']], [$game->awayTeam, 950, $scorers['away']]] as [$team, $cx, $lines]) {
            $this->crest($team, $cx - 88, 162, 176, 202);

            $size = $this->fitSize('display-bold', 46, $team->name, 400, 30);
            $this->text('display-bold', $size, $cx, 428, self::CHALK, $this->fit('display-bold', $size, $team->name, 400), 'center');

            $shown = array_slice($lines, 0, 3);
            if (count($lines) > 3) {
                $shown[2] = '+'.(count($lines) - 2).' gols';
            }
            foreach ($shown as $i => $line) {
                $this->text('medium', 22, $cx, 468 + $i * 32, [self::CHALK, 0.72], $this->fit('medium', 22, $line, 380), 'center');
            }
        }

        // Score, or kick-off time before the match.
        $kickoff = $game->kickoff_at->setTimezone(MatchMeta::TIMEZONE)->settings(['locale' => 'pt_BR']);
        if ($game->status === GameStatus::Scheduled) {
            $this->text('display-black', 128, 600, 318, self::CHALK, $kickoff->format('H:i'), 'center');
            $pill = [mb_convert_case($kickoff->isoFormat('ddd, DD/MM'), MB_CASE_TITLE), ['#ffffff', 0.12], self::CHALK, false];
        } else {
            $this->text('display-black', 176, 566, 336, self::CHALK, (string) $game->home_score, 'right');
            $this->text('display-black', 96, 600, 314, [self::CHALK, 0.35], '–', 'center');
            $this->text('display-black', 176, 634, 336, self::CHALK, (string) $game->away_score, 'left');

            $pill = $game->status->isLive()
                ? [$game->status->label(), self::FLOOD, self::PITCH_DEEP, $game->status->isRunning()]
                : ['Encerrado', ['#ffffff', 0.12], self::CHALK, false];
        }
        $this->pill(600, 372, ...$pill);

        if ($game->status->isLive()) {
            $this->text('medium', 22, 600, 466, [self::CHALK, 0.72], 'Ao vivo, lance a lance', 'center');
        }

        // Footer.
        if ($game->venue) {
            $this->text('medium', 24, 600, 588, [self::CHALK, 0.6], $this->fit('medium', 24, $game->venue, 900), 'center');
        }
        $this->rect(0, 620, self::WIDTH, self::HEIGHT, self::FLOOD);

        return $this->png();
    }

    private function drawBrand(): string
    {
        $this->canvas();

        $this->pitchMarkings(600, 300, 210);
        $this->text('display-black', 150, 600, 318, self::FLOOD, config('app.name'), 'center');
        $this->text('medium', 38, 600, 400, self::CHALK, 'Futebol narrado lance a lance, ao vivo', 'center');
        $this->text('medium', 26, 600, 452, [self::CHALK, 0.65], 'Placar em tempo real, escalações e estatísticas', 'center');
        $this->rect(0, 620, self::WIDTH, self::HEIGHT, self::FLOOD);

        return $this->png();
    }

    private function canvas(): void
    {
        $this->im = imagecreatetruecolor(self::WIDTH * self::K, self::HEIGHT * self::K);
        imagealphablending($this->im, true);
        imagefill($this->im, 0, 0, $this->color(self::PITCH));

        // Mowing stripes, like .pitch-stripes on the scoreboard.
        for ($x = 0; $x < self::WIDTH; $x += 216) {
            $this->rect($x, 0, $x + 108, self::HEIGHT, ['#ffffff', 0.035]);
        }
    }

    /** Faint halfway line and centre circle behind the brand card. */
    private function pitchMarkings(int $cx, int $cy, int $r): void
    {
        $k = self::K;
        $line = $this->color(['#ffffff', 0.07]);
        imagesetthickness($this->im, 4 * $k);
        imageellipse($this->im, $cx * $k, $cy * $k, 2 * $r * $k, 2 * $r * $k, $line);
        imagesetthickness($this->im, 1);
        $this->rect($cx - 2, 0, $cx + 2, $cy - $r, ['#ffffff', 0.07]);
        $this->rect($cx - 2, $cy + $r, $cx + 2, 620, ['#ffffff', 0.07]);
    }

    private function png(): string
    {
        $out = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, self::WIDTH * self::K, self::HEIGHT * self::K);

        ob_start();
        imagepng($out, null, 6);

        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------ */
    /* Crests */
    /* ------------------------------------------------------------------ */

    /** Draws the team crest inside the box (final-pixel coordinates). */
    private function crest(Team $team, int $x, int $y, int $w, int $h): void
    {
        $k = self::K;

        // Only uploaded files are read. A crest link points at someone else's
        // server, and fetching it from here would let anyone make the app
        // request arbitrary URLs, so those teams get their drawn shape.
        $upload = $this->uploadedCrest($team);
        if ($upload) {
            $iw = imagesx($upload);
            $ih = imagesy($upload);
            $scale = min($w / $iw, $h / $ih);
            $dw = (int) round($iw * $scale * $k);
            $dh = (int) round($ih * $scale * $k);
            imagecopyresampled(
                $this->im, $upload,
                (int) round(($x + $w / 2) * $k - $dw / 2), (int) round(($y + $h / 2) * $k - $dh / 2),
                0, 0, $dw, $dh, $iw, $ih,
            );

            return;
        }

        // Drawn shape: 40×46 viewBox rendered on its own canvas at 4× the
        // target size, then scaled into place.
        $s = 4 * $k * $w / 40;
        $cw = max(1, (int) ceil(40 * $s));
        $ch = max(1, (int) ceil(46 * $s));
        $c = imagecreatetruecolor($cw, $ch);
        imagesavealpha($c, true);
        imagealphablending($c, false);
        imagefill($c, 0, 0, $this->color(['#000000', 0.0], $c));
        imagealphablending($c, true);

        [$path, $textY] = self::CREST_PATHS[$team->crest_shape->value];

        $points = [];
        foreach (self::flatten($path) as [$px, $py]) {
            $points[] = (int) round($px * $s);
            $points[] = (int) round($py * $s);
        }

        imagefilledpolygon($c, $points, $this->color($team->primary_color, $c));
        imagesetthickness($c, (int) round(1.4 * $s));
        imagepolygon($c, $points, $this->color(['#ffffff', 0.55], $c));
        imagesetthickness($c, 1);

        $label = (string) $team->short_name;
        $fontPx = (mb_strlen($label) > 3 ? 11 : 13) * $s;
        $font = $this->font('display-black');
        $labelW = self::measure($fontPx * 0.75, $font, $label);
        imagettftext(
            $c, $fontPx * 0.75, 0,
            (int) round(20 * $s - $labelW / 2), (int) round($textY * $s),
            $this->color(self::readableOn($team->primary_color), $c), $font, $label,
        );

        imagecopyresampled(
            $this->im, $c,
            $x * $k, (int) round(($y + ($h - 46 * $w / 40) / 2) * $k),
            0, 0, $w * $k, (int) round(46 * $w / 40 * $k), $cw, $ch,
        );
    }

    private function uploadedCrest(Team $team): ?GdImage
    {
        if (! $team->crest_path) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($team->crest_path) || $disk->size($team->crest_path) > 4 * 1024 * 1024) {
            return null;
        }

        $image = @imagecreatefromstring((string) $disk->get($team->crest_path));

        return $image instanceof GdImage ? $image : null;
    }

    /** Same rule as readableOn() in resources/js/lib/match.ts. */
    public static function readableOn(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255 > 0.6 ? '#0b1f17' : '#ffffff';
    }

    /**
     * Turns an SVG path (M, L, H, V, C, A, Z, absolute or relative) into a
     * list of points, sampling curves and arcs.
     *
     * @return list<array{float, float}>
     */
    public static function flatten(string $d): array
    {
        preg_match_all('/[MmLlHhVvCcAaZz]|-?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', $d, $m);
        $tokens = $m[0];

        $points = [];
        $x = $y = $startX = $startY = 0.0;
        $cmd = '';
        $i = 0;
        $n = count($tokens);
        $num = function () use (&$i, $tokens): float {
            return (float) $tokens[$i++];
        };

        while ($i < $n) {
            if (ctype_alpha($tokens[$i])) {
                $cmd = $tokens[$i++];
            }
            $rel = ctype_lower($cmd);

            switch (strtoupper($cmd)) {
                case 'M':
                    $x = $num() + ($rel ? $x : 0);
                    $y = $num() + ($rel ? $y : 0);
                    [$startX, $startY] = [$x, $y];
                    $points[] = [$x, $y];
                    $cmd = $rel ? 'l' : 'L'; // extra pairs are line-tos
                    break;
                case 'L':
                    $x = $num() + ($rel ? $x : 0);
                    $y = $num() + ($rel ? $y : 0);
                    $points[] = [$x, $y];
                    break;
                case 'H':
                    $x = $num() + ($rel ? $x : 0);
                    $points[] = [$x, $y];
                    break;
                case 'V':
                    $y = $num() + ($rel ? $y : 0);
                    $points[] = [$x, $y];
                    break;
                case 'C':
                    $ox = $rel ? $x : 0;
                    $oy = $rel ? $y : 0;
                    $c1 = [$num() + $ox, $num() + $oy];
                    $c2 = [$num() + $ox, $num() + $oy];
                    $end = [$num() + $ox, $num() + $oy];
                    for ($t = 1; $t <= 24; $t++) {
                        $u = $t / 24;
                        $a = (1 - $u) ** 3;
                        $b = 3 * (1 - $u) ** 2 * $u;
                        $c = 3 * (1 - $u) * $u ** 2;
                        $e = $u ** 3;
                        $points[] = [
                            $a * $x + $b * $c1[0] + $c * $c2[0] + $e * $end[0],
                            $a * $y + $b * $c1[1] + $c * $c2[1] + $e * $end[1],
                        ];
                    }
                    [$x, $y] = $end;
                    break;
                case 'A':
                    $rx = abs($num());
                    $ry = abs($num());
                    $num(); // x-axis rotation: the crest paths never rotate
                    $large = $num() !== 0.0;
                    $sweep = $num() !== 0.0;
                    $ex = $num() + ($rel ? $x : 0);
                    $ey = $num() + ($rel ? $y : 0);
                    array_push($points, ...self::arc($x, $y, $rx, $ry, $large, $sweep, $ex, $ey));
                    [$x, $y] = [$ex, $ey];
                    break;
                case 'Z':
                    [$x, $y] = [$startX, $startY];
                    break;
                default:
                    $i++;
            }
        }

        return $points;
    }

    /**
     * Endpoint-to-centre arc conversion from the SVG spec (appendix F.6.5),
     * without rotation.
     *
     * @return list<array{float, float}>
     */
    private static function arc(float $x1, float $y1, float $rx, float $ry, bool $large, bool $sweep, float $x2, float $y2): array
    {
        if ($rx == 0.0 || $ry == 0.0) {
            return [[$x2, $y2]];
        }

        $dx = ($x1 - $x2) / 2;
        $dy = ($y1 - $y2) / 2;
        $lambda = ($dx ** 2) / ($rx ** 2) + ($dy ** 2) / ($ry ** 2);
        if ($lambda > 1) {
            $rx *= sqrt($lambda);
            $ry *= sqrt($lambda);
        }

        $num = $rx ** 2 * $ry ** 2 - $rx ** 2 * $dy ** 2 - $ry ** 2 * $dx ** 2;
        $den = $rx ** 2 * $dy ** 2 + $ry ** 2 * $dx ** 2;
        $coef = ($large === $sweep ? -1 : 1) * sqrt(max(0, $num / $den));
        $cxp = $coef * $rx * $dy / $ry;
        $cyp = -$coef * $ry * $dx / $rx;
        $cx = $cxp + ($x1 + $x2) / 2;
        $cy = $cyp + ($y1 + $y2) / 2;

        $start = atan2(($dy - $cyp) / $ry, ($dx - $cxp) / $rx);
        $delta = atan2((-$dy - $cyp) / $ry, (-$dx - $cxp) / $rx) - $start;
        if (! $sweep && $delta > 0) {
            $delta -= 2 * M_PI;
        } elseif ($sweep && $delta < 0) {
            $delta += 2 * M_PI;
        }

        $points = [];
        $steps = max(8, (int) ceil(abs($delta) / (M_PI / 32)));
        for ($t = 1; $t <= $steps; $t++) {
            $angle = $start + $delta * $t / $steps;
            $points[] = [$cx + $rx * cos($angle), $cy + $ry * sin($angle)];
        }

        return $points;
    }

    /* ------------------------------------------------------------------ */
    /* Drawing helpers (final-pixel coordinates, scaled by K) */
    /* ------------------------------------------------------------------ */

    /**
     * A status pill centred on $cx, with an optional red "live" dot.
     *
     * @param  string|array{string, float}  $bg
     */
    private function pill(int $cx, int $top, string $label, string|array $bg, string $ink, bool $dot): void
    {
        $size = 34;
        $textW = $this->width('display-bold', $size, $label);
        $dotW = $dot ? 26 : 0;
        $w = (int) ceil($textW + $dotW + 48);
        $h = 60;
        $left = (int) round($cx - $w / 2);

        $this->roundedRect($left, $top, $left + $w, $top + $h, 10, $bg);
        if ($dot) {
            $k = self::K;
            imagefilledellipse($this->im, ($left + 24 + 7) * $k, ($top + $h / 2) * $k, 14 * $k, 14 * $k, $this->color(self::CARD_RED));
        }
        $this->text('display-bold', $size, $left + 24 + $dotW, $top + 44, $ink, $label);
    }

    /** @param  string|array{string, float}  $color */
    private function roundedRect(int $x1, int $y1, int $x2, int $y2, int $r, string|array $color): void
    {
        $k = self::K;
        $c = $this->color($color);
        [$x1, $y1, $x2, $y2, $r] = [$x1 * $k, $y1 * $k, $x2 * $k, $y2 * $k, $r * $k];

        // Drawn as non-overlapping pieces so translucent fills stay even.
        imagefilledrectangle($this->im, $x1 + $r, $y1, $x2 - $r - 1, $y2 - 1, $c);
        imagefilledrectangle($this->im, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r - 1, $c);
        imagefilledrectangle($this->im, $x2 - $r, $y1 + $r, $x2 - 1, $y2 - $r - 1, $c);
        imagefilledarc($this->im, $x1 + $r, $y1 + $r, 2 * $r, 2 * $r, 180, 270, $c, IMG_ARC_PIE);
        imagefilledarc($this->im, $x2 - $r - 1, $y1 + $r, 2 * $r, 2 * $r, 270, 360, $c, IMG_ARC_PIE);
        imagefilledarc($this->im, $x2 - $r - 1, $y2 - $r - 1, 2 * $r, 2 * $r, 0, 90, $c, IMG_ARC_PIE);
        imagefilledarc($this->im, $x1 + $r, $y2 - $r - 1, 2 * $r, 2 * $r, 90, 180, $c, IMG_ARC_PIE);
    }

    /** @param  string|array{string, float}  $color */
    private function rect(int $x1, int $y1, int $x2, int $y2, string|array $color): void
    {
        $k = self::K;
        imagefilledrectangle($this->im, $x1 * $k, $y1 * $k, $x2 * $k - 1, $y2 * $k - 1, $this->color($color));
    }

    /**
     * Text with its baseline at $y; $size is the font size in pixels.
     *
     * @param  string|array{string, float}  $color
     */
    private function text(string $font, float $size, int $x, int $y, string|array $color, string $text, string $align = 'left'): void
    {
        if ($text === '') {
            return;
        }

        $k = self::K;
        $w = $this->width($font, $size, $text);
        $left = match ($align) {
            'center' => $x - $w / 2,
            'right' => $x - $w,
            default => $x,
        };

        imagettftext($this->im, $size * 0.75 * $k, 0, (int) round($left * $k), $y * $k, $this->color($color), $this->font($font), $text);
    }

    private function width(string $font, float $size, string $text): float
    {
        return self::measure($size * 0.75 * self::K, $this->font($font), $text) / self::K;
    }

    /** Advance width of a line of text, in pixels at the given point size. */
    private static function measure(float $points, string $font, string $text): float
    {
        $box = imagettfbbox($points, 0, $font, $text);
        if ($box === false) {
            throw new RuntimeException("Could not measure text with the font {$font}.");
        }

        return $box[2] - $box[0];
    }

    /** Largest size from $size down to $min that fits in $max pixels. */
    private function fitSize(string $font, float $size, string $text, float $max, float $min): float
    {
        while ($size > $min && $this->width($font, $size, $text) > $max) {
            $size -= 2;
        }

        return $size;
    }

    /** Cuts the text with an ellipsis when it is still too wide. */
    private function fit(string $font, float $size, string $text, float $max): string
    {
        if ($this->width($font, $size, $text) <= $max) {
            return $text;
        }

        while (mb_strlen($text) > 1 && $this->width($font, $size, rtrim($text).'…') > $max) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }

    private function font(string $name): string
    {
        return resource_path('fonts/'.match ($name) {
            'display-black' => 'BigShouldersDisplay-Black.ttf',
            'display-bold' => 'BigShouldersDisplay-Bold.ttf',
            'bold' => 'Archivo-Bold.ttf',
            default => 'Archivo-Medium.ttf',
        });
    }

    /** @param  string|array{string, float}  $color  hex, or [hex, opacity] */
    private function color(string|array $color, ?GdImage $on = null): int
    {
        [$hex, $opacity] = is_array($color) ? $color : [$color, 1.0];
        [$r, $g, $b] = self::rgb($hex);

        $alpha = max(0, min(127, (int) round(127 * (1 - $opacity))));

        $index = imagecolorallocatealpha($on ?? $this->im, $r, $g, $b, $alpha);
        if ($index === false) {
            throw new RuntimeException("Could not allocate the colour {$hex}.");
        }

        return $index;
    }

    /** @return array{int<0, 255>, int<0, 255>, int<0, 255>} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! ctype_xdigit($hex) || strlen($hex) !== 6) {
            $hex = '16573f';
        }

        $n = intval($hex, 16);

        return [($n >> 16) & 0xFF, ($n >> 8) & 0xFF, $n & 0xFF];
    }
}
