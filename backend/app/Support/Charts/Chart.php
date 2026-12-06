<?php

namespace App\Support\Charts;

/** Small maths helpers for the SVG charts in resources/views/components/pa (no JS chart library). */
class Chart
{
    /** Fixed series order: care blue, signal amber, Prompt Aid red, teal, violet, slate. [solid, light end of the gradient]. */
    public const TONES = [
        'blue' => ['#2563eb', '#60a5fa'],
        'amber' => ['#f59e0b', '#fcd34d'],
        'red' => ['#d0211c', '#fb7185'],
        'teal' => ['#0d9488', '#5eead4'],
        'violet' => ['#7c3aed', '#c4b5fd'],
        'slate' => ['#64748b', '#cbd5e1'],
    ];

    public static function tone(string|int $t): array
    {
        if (is_int($t)) {
            return array_values(self::TONES)[$t % count(self::TONES)];
        }

        return self::TONES[$t] ?? self::TONES['blue'];
    }

    /** A "nice" axis maximum and tick step for $max split into about $ticks parts. */
    public static function scale(float $max, int $ticks = 4): array
    {
        if ($max <= 0) {
            return [$ticks, 1.0];
        }
        $raw = $max / $ticks;
        $mag = 10 ** floor(log10($raw));
        $step = $mag * collect([1, 2, 2.5, 5, 10])->first(fn ($m) => $m * $mag >= $raw);

        return [$step * ceil($max / $step), $step];
    }

    /** R 1.2m, R 340k, R 900. */
    public static function compactMoney(float $v): string
    {
        return 'R '.self::compact($v);
    }

    public static function compact(float $v): string
    {
        $a = abs($v);
        $s = match (true) {
            $a >= 1_000_000 => rtrim(rtrim(number_format($v / 1_000_000, 1, '.', ''), '0'), '.').'m',
            $a >= 1_000 => rtrim(rtrim(number_format($v / 1_000, 1, '.', ''), '0'), '.').'k',
            default => number_format($v, 0, '.', ' '),
        };

        return $s;
    }

    /** Smooth SVG path through points (monotone-ish Catmull-Rom → cubic Bézier, no overshoot below $floor). */
    public static function smooth(array $pts, ?float $floor = null): string
    {
        $n = count($pts);
        if ($n === 0) {
            return '';
        }
        $d = sprintf('M%.1f %.1f', $pts[0][0], $pts[0][1]);
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)];
            $p1 = $pts[$i];
            $p2 = $pts[$i + 1];
            $p3 = $pts[min($n - 1, $i + 2)];
            $t = 0.18;
            $c1 = [$p1[0] + ($p2[0] - $p0[0]) * $t, $p1[1] + ($p2[1] - $p0[1]) * $t];
            $c2 = [$p2[0] - ($p3[0] - $p1[0]) * $t, $p2[1] - ($p3[1] - $p1[1]) * $t];
            if ($floor !== null) {
                $c1[1] = min($c1[1], $floor);
                $c2[1] = min($c2[1], $floor);
            }
            $d .= sprintf(' C%.1f %.1f %.1f %.1f %.1f %.1f', $c1[0], $c1[1], $c2[0], $c2[1], $p2[0], $p2[1]);
        }

        return $d;
    }

    /** Percentage change from $prev to $now (null when there is nothing to compare with). */
    public static function delta(float $now, float $prev): ?float
    {
        if ($prev == 0.0) {
            return $now == 0.0 ? 0.0 : null;
        }

        return round(($now - $prev) / abs($prev) * 100, 1);
    }

    public static function id(string $p = 'pa'): string
    {
        return $p.'-'.bin2hex(random_bytes(4));
    }
}
