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
 * What part of the video a learner has played, from the ranges the player reports.
 *
 * The page reads the position of the embedded player (YouTube or Vimeo player API) about once a second and
 * reports the ranges of the video that played, in whole seconds. They are stored as a bitmap, one bit per
 * second of the video, so replaying a part counts once and seeking past a part counts nothing.
 *
 * The page's reports are not trusted beyond the time on the page: one heartbeat can credit at most the
 * seconds since the session's previous heartbeat (capped as page time is) times MAX_RATE, plus
 * TOLERANCE_SECONDS. Playback reported beyond that is not credited and is added to excessseconds, which the
 * viewing report shows for the teacher to look at.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class playback {
    /** @var string The YouTube player API. */
    public const PROVIDER_YOUTUBE = 'youtube';

    /** @var string The Vimeo player API. */
    public const PROVIDER_VIMEO = 'vimeo';

    /** @var float Fastest playback rate credited in full (YouTube and Vimeo both offer up to 2x). */
    public const MAX_RATE = 2;

    /** @var int Seconds of playback allowed on top of the rate limit in one heartbeat (polling and rounding). */
    public const TOLERANCE_SECONDS = 5;

    /** @var int Most ranges accepted from one heartbeat. */
    public const MAX_RANGES = 200;

    /** @var int A player length within this many seconds of the teacher's duration replaces it. */
    public const DURATION_MATCH_SECONDS = 60;

    /** @var int Unwatched seconds at the end still counted as the whole video (rounding, end cards). */
    public const END_TOLERANCE_SECONDS = 2;

    /** @var int Excess playback from which the report asks the teacher to check. */
    public const FLAG_EXCESS_SECONDS = 60;

    /** @var int Page time counted in place of playback (the fallback) from which the report notes it. */
    public const FLAG_FALLBACK_SECONDS = 60;

    /** @var int A position before this is not worth resuming from. */
    public const RESUME_MIN_SECONDS = 10;

    /** @var int A position this close to the end means the video was finished: start again from the beginning. */
    public const RESUME_END_SECONDS = 15;

    /** @var string Admin setting: the activity form reads the video length from the preview player. */
    public const FEATURE_AUTODURATION = 'autoduration';

    /** @var string Admin setting: learners continue from where they left off. */
    public const FEATURE_RESUME = 'resume';

    /** @var string Admin setting: the viewing report shows each learner's watched parts as a bar. */
    public const FEATURE_WATCHEDBAR = 'watchedbar';

    /** @var string Admin setting: time and playback count only while the page is showing on screen (any host). */
    public const FEATURE_COUNTVISIBLE = 'countvisible';

    /**
     * @var string Admin setting: for YouTube and Vimeo, when the player cannot report playback during a visit, the
     * time on the page counts instead (the fallback), toward viewing time and the share watched.
     */
    public const FEATURE_PAGEFALLBACK = 'pagefallback';

    /** @var int Longest video handled, in seconds (the form's longest duration, one week). */
    public const MAX_SECONDS = 10080 * 60;

    /** @var string[] Features that are off until the administrator switches them on. */
    public const DEFAULT_OFF = [self::FEATURE_COUNTVISIBLE, self::FEATURE_PAGEFALLBACK];

    /** @var int Most parts in the chart of which parts of the video were played. */
    public const MAX_BINS = 120;

    /**
     * Normalise reported ranges: whole seconds, inside [0, limit), sorted, overlaps merged.
     *
     * @param array $ranges Each ['start' => int, 'end' => int] (or an object with those properties).
     * @param int $limit Video length in seconds.
     * @return array<int, array{0: int, 1: int}> Half-open ranges [start, end).
     */
    public static function normalise(array $ranges, int $limit): array {
        $clean = [];
        foreach (array_slice($ranges, 0, self::MAX_RANGES) as $range) {
            $range = (array)$range;
            $start = max(0, (int)($range['start'] ?? 0));
            $end = min($limit, (int)($range['end'] ?? 0));
            if ($end > $start) {
                $clean[] = [$start, $end];
            }
        }
        usort($clean, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($clean as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        return $merged;
    }

    /**
     * Seconds covered by normalised ranges.
     *
     * @param array $ranges Ranges from normalise().
     * @return int
     */
    public static function total(array $ranges): int {
        $total = 0;
        foreach ($ranges as [$start, $end]) {
            $total += $end - $start;
        }
        return $total;
    }

    /**
     * Most seconds of playback one heartbeat may credit.
     *
     * @param int $elapsed Seconds since the session's previous heartbeat, capped like page time.
     * @return int
     */
    public static function budget(int $elapsed): int {
        return (int)floor(max(0, $elapsed) * self::MAX_RATE) + self::TOLERANCE_SECONDS;
    }

    /**
     * Mark ranges as watched, within a budget of seconds.
     *
     * @param string $map Stored bitmap (base64, may be empty).
     * @param array $ranges Normalised ranges from normalise().
     * @param int $budget Seconds of playback that may be credited (from budget()).
     * @return array{map: string, accepted: int, excess: int} The new bitmap, the seconds credited and the
     *     seconds reported beyond the budget.
     */
    public static function apply(string $map, array $ranges, int $budget): array {
        $bytes = self::decode($map);
        $accepted = 0;
        $reported = 0;
        foreach ($ranges as [$start, $end]) {
            $reported += $end - $start;
            $take = min($end - $start, $budget - $accepted);
            if ($take <= 0) {
                continue;
            }
            $bytes = self::set_bits($bytes, $start, $start + $take);
            $accepted += $take;
        }
        return ['map' => self::encode($bytes), 'accepted' => $accepted, 'excess' => $reported - $accepted];
    }

    /**
     * Seconds marked as watched below a limit.
     *
     * @param string $map Stored bitmap.
     * @param int $limit Count seconds below this.
     * @return int
     */
    public static function count(string $map, int $limit): int {
        $bytes = self::decode($map);
        $count = 0;
        $full = min(strlen($bytes), intdiv(max(0, $limit), 8));
        for ($i = 0; $i < $full; $i++) {
            $count += substr_count(decbin(ord($bytes[$i])), '1');
        }
        for ($second = $full * 8; $second < $limit && intdiv($second, 8) < strlen($bytes); $second++) {
            if (ord($bytes[intdiv($second, 8)]) & (1 << ($second % 8))) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * The watched seconds as ranges (privacy export, tests).
     *
     * @param string $map Stored bitmap.
     * @return array<int, array{0: int, 1: int}> Half-open ranges [start, end).
     */
    public static function ranges(string $map): array {
        $bytes = self::decode($map);
        $ranges = [];
        $start = null;
        $total = strlen($bytes) * 8;
        for ($second = 0; $second <= $total; $second++) {
            $set = $second < $total && (ord($bytes[intdiv($second, 8)]) & (1 << ($second % 8)));
            if ($set && $start === null) {
                $start = $second;
            } else if (!$set && $start !== null) {
                $ranges[] = [$start, $second];
                $start = null;
            }
        }
        return $ranges;
    }

    /**
     * Seconds in each part of the "which parts were played" chart: a minute, or more for a long video so there are no
     * more than MAX_BINS parts.
     *
     * @param int $length Video length in seconds.
     * @return int
     */
    public static function bin_seconds(int $length): int {
        return max(MINSECS, (int)ceil($length / self::MAX_BINS / MINSECS) * MINSECS);
    }

    /**
     * How much of each part of the video a group of learners played: for each part (bin_seconds() long, the last one
     * shorter), the sum over the learners of the share of that part each one played, from 0 to 1. Divided by a number
     * of learners, it is the average share of the part played; a learner who played half the part counts as half.
     *
     * @param string[] $maps The learners' stored bitmaps.
     * @param int $length Video length in seconds.
     * @return array<int, array{start: int, end: int, played: float}>
     */
    public static function heatmap(array $maps, int $length): array {
        if ($length <= 0) {
            return [];
        }
        $bin = self::bin_seconds($length);
        $bins = [];
        for ($start = 0; $start < $length; $start += $bin) {
            $bins[] = ['start' => $start, 'end' => min($length, $start + $bin), 'played' => 0.0];
        }
        foreach ($maps as $map) {
            $seconds = array_fill(0, count($bins), 0);
            foreach (self::ranges((string)$map) as [$start, $end]) {
                $end = min($end, $length);
                for ($i = intdiv($start, $bin); $i < count($bins) && $bins[$i]['start'] < $end; $i++) {
                    $seconds[$i] += min($end, $bins[$i]['end']) - max($start, $bins[$i]['start']);
                }
            }
            foreach ($seconds as $i => $played) {
                $bins[$i]['played'] += $played / ($bins[$i]['end'] - $bins[$i]['start']);
            }
        }
        return $bins;
    }

    /**
     * The video length percentages are measured against, in seconds; 0 when it is not known.
     *
     * The teacher's recording duration (whole minutes) decides; the exact length reported by the player
     * replaces it when the two are within DURATION_MATCH_SECONDS, so a player cannot move it further than that.
     * With no duration from the teacher, the player's length is used.
     *
     * @param \stdClass $trackedvideo Instance record (durationseconds, playerseconds).
     * @return int
     */
    public static function length(\stdClass $trackedvideo): int {
        $teacher = (int)($trackedvideo->durationseconds ?? 0);
        $player = (int)($trackedvideo->playerseconds ?? 0);
        if ($teacher > 0) {
            return ($player > 0 && abs($player - $teacher) <= self::DURATION_MATCH_SECONDS) ? $player : $teacher;
        }
        return $player;
    }

    /**
     * Seconds of the video that can be recorded: the longer of the two lengths, so the bitmap covers the video
     * whichever length decides.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @return int
     */
    public static function limit(\stdClass $trackedvideo): int {
        return min(self::MAX_SECONDS, max((int)($trackedvideo->durationseconds ?? 0), (int)($trackedvideo->playerseconds ?? 0)));
    }

    /**
     * Whole percentage of the video watched (rounded down; 100 when only END_TOLERANCE_SECONDS are missing).
     *
     * @param int $watchedseconds Distinct seconds watched, counted below length().
     * @param int $length Video length from length().
     * @return int 0-100
     */
    public static function percent(int $watchedseconds, int $length): int {
        if ($length <= 0 || $watchedseconds <= 0) {
            return 0;
        }
        if ($watchedseconds >= $length - self::END_TOLERANCE_SECONDS) {
            return 100;
        }
        return min(100, intdiv($watchedseconds * 100, $length));
    }

    /**
     * The player API for an embedded player URL, or '' when the host has none the page can use.
     *
     * @param string $src Checked https URL of the iframe.
     * @return string PROVIDER_YOUTUBE, PROVIDER_VIMEO or ''.
     */
    public static function provider(string $src): string {
        $parts = parse_url($src);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $youtube = ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'];
        if (in_array($host, $youtube, true) && preg_match('~^/embed/[A-Za-z0-9_-]{6,}/?$~', $path)) {
            return self::PROVIDER_YOUTUBE;
        }
        if ($host === 'player.vimeo.com' && preg_match('~^/video/\d+/?$~', $path)) {
            return self::PROVIDER_VIMEO;
        }
        return '';
    }

    /**
     * Whether the activity's video reports playback (a YouTube or Vimeo player that the page shows).
     *
     * @param \stdClass $trackedvideo Instance record (embedcode).
     * @return bool
     */
    public static function tracks_playback(\stdClass $trackedvideo): bool {
        $parsed = embed::parse((string)($trackedvideo->embedcode ?? ''));
        return $parsed['error'] === null && $parsed['provider'] !== '';
    }

    /**
     * Whether an optional feature is switched on in the admin settings. A feature not yet saved by the administrator
     * has its default: on, except counting only while the page is showing and the page-time fallback (DEFAULT_OFF).
     *
     * @param string $feature One of the FEATURE_ constants.
     * @return bool
     */
    public static function enabled(string $feature): bool {
        $value = get_config('mod_trackedvideo', $feature);
        if ($value === false || $value === null) {
            return !in_array($feature, self::DEFAULT_OFF, true);
        }
        return (bool)$value;
    }

    /**
     * The position to continue the video from, or 0 to start at the beginning.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param int $lastposition Stored position in seconds.
     * @return int
     */
    public static function resume_position(\stdClass $trackedvideo, int $lastposition): int {
        if (!self::enabled(self::FEATURE_RESUME) || $lastposition < self::RESUME_MIN_SECONDS) {
            return 0;
        }
        $length = self::length($trackedvideo);
        if ($length > 0 && $lastposition >= $length - self::RESUME_END_SECONDS) {
            return 0;
        }
        return $lastposition;
    }

    /**
     * A position as m:ss, or h:mm:ss from an hour.
     *
     * @param int $seconds
     * @return string
     */
    public static function format_time(int $seconds): string {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, HOURSECS);
        $minutes = intdiv($seconds % HOURSECS, MINSECS);
        $secs = $seconds % MINSECS;
        return $hours > 0 ? sprintf('%d:%02d:%02d', $hours, $minutes, $secs) : sprintf('%d:%02d', $minutes, $secs);
    }

    /**
     * Watched ranges as text: "0:00-5:30, 10:00-12:15".
     *
     * @param array $ranges From ranges().
     * @return string
     */
    public static function ranges_text(array $ranges): string {
        return implode(', ', array_map(fn($r) => self::format_time($r[0]) . '-' . self::format_time($r[1]), $ranges));
    }

    /**
     * Base64 to bytes.
     *
     * @param string $map
     * @return string
     */
    private static function decode(string $map): string {
        if ($map === '') {
            return '';
        }
        $bytes = base64_decode($map, true);
        return $bytes === false ? '' : $bytes;
    }

    /**
     * Bytes to base64.
     *
     * @param string $bytes
     * @return string
     */
    private static function encode(string $bytes): string {
        return base64_encode(rtrim($bytes, "\0"));
    }

    /**
     * Set the bits of [start, end).
     *
     * @param string $bytes Bitmap.
     * @param int $start First second.
     * @param int $end Second after the last.
     * @return string
     */
    private static function set_bits(string $bytes, int $start, int $end): string {
        $needed = intdiv($end + 7, 8);
        if (strlen($bytes) < $needed) {
            $bytes = str_pad($bytes, $needed, "\0");
        }
        for ($second = $start; $second < $end; $second++) {
            $i = intdiv($second, 8);
            $bytes[$i] = chr(ord($bytes[$i]) | (1 << ($second % 8)));
        }
        return $bytes;
    }
}
