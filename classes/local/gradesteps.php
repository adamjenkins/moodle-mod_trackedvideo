<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_trackedvideo\local;

/**
 * Grade steps: "watched at least N minutes gives P% of the grade".
 *
 * Stored in trackedvideo.gradesteps as JSON, a list of [seconds, percent] sorted by seconds. The time counted is
 * the distinct seconds of the video watched (YouTube and Vimeo), or the time on the page for other hosts.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradesteps {
    /** @var int The grade is the share of the video watched (or of the required time). */
    public const METHOD_PROPORTIONAL = 0;

    /** @var int The grade is the share given by the highest step reached. */
    public const METHOD_STEPS = 1;

    /** @var int Most steps kept. */
    public const MAX_STEPS = 20;

    /** @var int Largest number of minutes in a step (one week, as the form's other times). */
    public const MAX_MINUTES = 10080;

    /**
     * The steps stored for an instance, cleaned.
     *
     * @param string|null $json Stored value.
     * @return array<int, array{0: int, 1: int}> [seconds, percent], sorted by seconds.
     */
    public static function decode(?string $json): array {
        $list = json_decode((string)$json, true);
        if (!is_array($list)) {
            return [];
        }
        $steps = [];
        foreach ($list as $step) {
            if (is_array($step) && count($step) === 2) {
                $steps[] = [(int)reset($step), (int)end($step)];
            }
        }
        return self::clean($steps);
    }

    /**
     * Steps as stored (null when there are none).
     *
     * @param array $steps [seconds, percent] pairs.
     * @return string|null
     */
    public static function encode(array $steps): ?string {
        $steps = self::clean($steps);
        return $steps ? json_encode($steps) : null;
    }

    /**
     * Steps from the form's rows (minutes and percentages as typed); blank rows are left out.
     *
     * @param array $minutes Minutes per row.
     * @param array $percents Percentages per row.
     * @return array<int, array{0: int, 1: int}> [seconds, percent], sorted by seconds.
     */
    public static function from_form(array $minutes, array $percents): array {
        $steps = [];
        foreach ($minutes as $i => $value) {
            $value = trim((string)$value);
            $percent = trim((string)($percents[$i] ?? ''));
            if ($value === '' && $percent === '') {
                continue;
            }
            $steps[] = [(int)$value * MINSECS, (int)$percent];
        }
        return self::clean($steps);
    }

    /**
     * The share of the grade for a time: the percentage of the highest step reached, 0 below the first.
     *
     * @param array $steps Steps from decode().
     * @param int $seconds Seconds watched (or on the page).
     * @return int 0-100
     */
    public static function percent(array $steps, int $seconds): int {
        $percent = 0;
        foreach ($steps as [$stepseconds, $steppercent]) {
            if ($seconds >= $stepseconds) {
                $percent = max($percent, $steppercent);
            }
        }
        return $percent;
    }

    /**
     * Keep valid steps only (a time from one minute, a share of 1-100%), one per time, sorted by time.
     *
     * @param array $steps [seconds, percent] pairs.
     * @return array<int, array{0: int, 1: int}>
     */
    private static function clean(array $steps): array {
        $bytime = [];
        foreach ($steps as [$seconds, $percent]) {
            $seconds = (int)$seconds;
            $percent = (int)$percent;
            if ($seconds < MINSECS || $seconds > self::MAX_MINUTES * MINSECS || $percent < 1 || $percent > 100) {
                continue;
            }
            $bytime[$seconds] = max($bytime[$seconds] ?? 0, $percent);
        }
        ksort($bytime);
        $clean = [];
        foreach ($bytime as $seconds => $percent) {
            $clean[] = [(int)$seconds, $percent];
        }
        return array_slice($clean, 0, self::MAX_STEPS);
    }
}
