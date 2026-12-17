<?php

namespace App\Support;

/**
 * A line diff between two versions of a text, for the history of an entry:
 * which lines were removed and which added, with the unchanged ones around
 * them folded. Plain LCS: entries are short, and above MAX_LINES it gives up
 * and says so instead of slowing the page down.
 */
class LineDiff
{
    public const MAX_LINES = 1500;

    /**
     * @return array<int, array{type: 'same'|'add'|'del'|'skip', text: string}>|null null when the texts are too long
     */
    public static function compare(string $old, string $new, int $context = 2): ?array
    {
        $a = explode("\n", $old);
        $b = explode("\n", $new);

        if (count($a) > self::MAX_LINES || count($b) > self::MAX_LINES) {
            return null;
        }

        // Common prefix and suffix first: most edits touch a few lines.
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a) - 1;
        $endB = count($b) - 1;
        while ($endA >= $start && $endB >= $start && $a[$endA] === $b[$endB]) {
            $endA--;
            $endB--;
        }

        $midA = array_slice($a, $start, $endA - $start + 1);
        $midB = array_slice($b, $start, $endB - $start + 1);

        $lines = [
            ...array_map(fn ($line) => ['type' => 'same', 'text' => $line], array_slice($a, 0, $start)),
            ...self::lcs($midA, $midB),
            ...array_map(fn ($line) => ['type' => 'same', 'text' => $line], array_slice($a, $endA + 1)),
        ];

        return self::fold($lines, $context);
    }

    /** @return array<int, array{type: string, text: string}> */
    private static function lcs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $a[$i] === $b[$j] ? $table[$i + 1][$j + 1] + 1 : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $out = [];
        $i = 0;
        $j = 0;

        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['type' => 'same', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $out[] = ['type' => 'del', 'text' => $a[$i++]];
            } else {
                $out[] = ['type' => 'add', 'text' => $b[$j++]];
            }
        }

        while ($i < $n) {
            $out[] = ['type' => 'del', 'text' => $a[$i++]];
        }
        while ($j < $m) {
            $out[] = ['type' => 'add', 'text' => $b[$j++]];
        }

        return $out;
    }

    /** Unchanged lines far from a change become one "skip" line with how many there are. */
    private static function fold(array $lines, int $context): array
    {
        $keep = [];

        foreach ($lines as $i => $line) {
            if ($line['type'] !== 'same') {
                for ($k = max(0, $i - $context); $k <= min(count($lines) - 1, $i + $context); $k++) {
                    $keep[$k] = true;
                }
            }
        }

        $out = [];
        $skipped = 0;

        foreach ($lines as $i => $line) {
            if (isset($keep[$i])) {
                if ($skipped > 0) {
                    $out[] = ['type' => 'skip', 'text' => (string) $skipped];
                    $skipped = 0;
                }
                $out[] = $line;
            } else {
                $skipped++;
            }
        }

        if ($skipped > 0) {
            $out[] = ['type' => 'skip', 'text' => (string) $skipped];
        }

        return $out;
    }
}
