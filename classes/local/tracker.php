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

use mod_trackedvideo\event\progress_reset;
use mod_trackedvideo\event\threshold_changed;
use mod_trackedvideo\event\video_fully_watched;
use mod_trackedvideo\event\viewing_requirement_met;

/**
 * Credits time on the activity page from the page's heartbeats.
 *
 * Each open page holds a session (a random token). Every heartbeat credits the time since the later
 * of: the session's previous heartbeat, the time already credited to the user by any of their pages
 * ("creditedto"), and now minus MAX_CREDIT_SECONDS. So a gap is never credited for more than
 * MAX_CREDIT_SECONDS, and two tabs open together credit wall-clock time once. All times are the
 * server's; the client sends its token and a sequence number, and a sequence number at or below
 * the last accepted one credits nothing (retries and replays). The client also says how many of the
 * seconds since its previous heartbeat counted (FEATURE_COUNTVISIBLE; for YouTube and Vimeo, while the video
 * played); that can only lower what is credited.
 *
 * For a YouTube or Vimeo video the player's reports are the evidence of viewing: the heartbeat carries the ranges
 * of the video played since the previous one, and viewing time counts while the video plays. The page time is the
 * server's own clock and corroborates them: playback::apply() credits playback only within what the time on the
 * page allows, and the rest is noted as excess. When the player cannot report during a visit (its script is
 * blocked, say), the page time can count instead (FEATURE_PAGEFALLBACK, off by default): it is kept apart as
 * fallbackseconds and counts toward the share watched as well. With the fallback off that time is recorded as
 * unverifiedseconds and counts for nothing, so page time alone never completes a YouTube or Vimeo activity.
 *
 * Each page visit starts a session (visits); a visit in which the player reports playback is a viewing session
 * (views), and so is a return to playing after IDLE_SECONDS without any.
 *
 * Each activity counts the videos it has had (revision). Replacing the video (replace_video()) clears what learners
 * watched of the old one and ends their open pages' sessions; a session belongs to the revision its page shows, so a
 * page still open on the old video credits nothing to the new one.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tracker {
    /** @var int Seconds between heartbeats sent by the page. */
    public const HEARTBEAT_SECONDS = 15;

    /**
     * @var int Tolerance on top of the heartbeat cadence. Browsers throttle timers in hidden tabs to
     * about one a minute (Chrome's intensive throttling), so a hidden tab still earns its time.
     */
    public const TOLERANCE_SECONDS = 60;

    /** @var int The most one heartbeat can credit. */
    public const MAX_CREDIT_SECONDS = self::HEARTBEAT_SECONDS + self::TOLERANCE_SECONDS;

    /** @var int Most open sessions kept per user and activity; starting another drops the oldest. */
    public const MAX_OPEN_SESSIONS = 10;

    /** @var int Seconds a heartbeat waits for the per-user lock before giving up (status busy). */
    public const LOCK_TIMEOUT = 5;

    /** @var int A session with no heartbeat for this long has ended and is deleted. */
    public const SESSION_LIFETIME = HOURSECS;

    /** @var int Seconds without playback after which playing again starts a new viewing session. */
    public const IDLE_SECONDS = 30 * MINSECS;

    /** @var int The gradebook is updated when the grade crosses a multiple of this percentage. */
    public const GRADE_STEP = 5;

    /** @var string Heartbeat credited (possibly zero seconds). */
    public const STATUS_OK = 'ok';
    /** @var string Sequence number already seen: nothing credited. */
    public const STATUS_DUPLICATE = 'duplicate';
    /** @var string Unknown or expired session: the page must start a new one. */
    public const STATUS_RESTART = 'restart';
    /** @var string Another request for the same user and activity held the lock: nothing credited. */
    public const STATUS_BUSY = 'busy';

    /**
     * The current server time (mockable in tests through the clock).
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Whether the current user's time on this activity is recorded: a learner (active enrolment with
     * moodle/course:isincompletionreports, the population of the viewing report and of core's completion
     * reports), logged in as themselves. Guests, staff previewing the page and anyone using "Log in as"
     * are not tracked, so nobody else's presence earns a learner time or completion.
     *
     * @param \context_module $context Activity context.
     * @return bool
     */
    public static function is_trackable(\context_module $context): bool {
        global $USER;
        if (!isloggedin() || isguestuser() || \core\session\manager::is_loggedinas()) {
            return false;
        }
        return is_enrolled($context, $USER, 'moodle/course:isincompletionreports', true);
    }

    /**
     * Whether the activity shows a video now: its embed code parses and its host is on the allowed list.
     * Without a video no time is counted (owner's decision, 2026-12-01); time already earned is kept.
     *
     * @param \stdClass $trackedvideo Instance record (with embedcode).
     * @return bool
     */
    public static function has_player(\stdClass $trackedvideo): bool {
        return embed::parse((string)($trackedvideo->embedcode ?? ''))['error'] === null;
    }

    /**
     * SQL fragment selecting the learners of a context (the report's population), for joins on userid.
     *
     * @param \context_module $context Activity context.
     * @return array [sql, params]: a subquery returning column id.
     */
    public static function learners_sql(\context_module $context): array {
        return get_enrolled_sql($context, 'moodle/course:isincompletionreports', 0, true);
    }

    /**
     * Number of learners (the report's population) with credited time on an activity.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \context_module $context Activity context.
     * @return int
     */
    public static function count_learners_with_time(\stdClass $trackedvideo, \context_module $context): int {
        global $DB;
        [$esql, $params] = self::learners_sql($context);
        $params['tvid'] = $trackedvideo->id;
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {trackedvideo_progress} p
               JOIN ({$esql}) je ON je.id = p.userid
              WHERE p.trackedvideoid = :tvid AND p.totalseconds > 0",
            $params
        );
    }

    /**
     * Start a session for an open page.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param int $userid User id.
     * @return \stdClass The session record.
     */
    public static function start_session(\stdClass $trackedvideo, int $userid): \stdClass {
        global $DB;
        $now = self::now();
        // Drop this user's ended sessions on this activity so the table stays bounded.
        $DB->delete_records_select(
            'trackedvideo_session',
            'trackedvideoid = :tvid AND userid = :userid AND lastheartbeat < :cutoff',
            ['tvid' => $trackedvideo->id, 'userid' => $userid, 'cutoff' => $now - self::SESSION_LIFETIME]
        );
        $session = (object)[
            'trackedvideoid' => (int)$trackedvideo->id,
            'userid' => $userid,
            'token' => random_string(32),
            'lastseq' => 0,
            'lastheartbeat' => $now,
            'revision' => (int)$trackedvideo->revision,
            'timecreated' => $now,
        ];
        $session->id = $DB->insert_record('trackedvideo_session', $session);
        // Bound the rows one user can create by calling this repeatedly.
        $ids = $DB->get_fieldset_select(
            'trackedvideo_session',
            'id',
            'trackedvideoid = :tvid AND userid = :userid ORDER BY lastheartbeat DESC, id DESC',
            ['tvid' => $trackedvideo->id, 'userid' => $userid]
        );
        if (count($ids) > self::MAX_OPEN_SESSIONS) {
            $DB->delete_records_list('trackedvideo_session', 'id', array_slice($ids, self::MAX_OPEN_SESSIONS));
        }
        self::record_visit($trackedvideo, $userid, $now);
        return $session;
    }

    /**
     * Count a visit to the activity page. Under the user's progress lock; a visit that cannot get it (another request
     * for the same user holds it for LOCK_TIMEOUT) is not counted rather than counted twice.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param int $userid User id.
     * @param int $now Server time.
     */
    private static function record_visit(\stdClass $trackedvideo, int $userid, int $now): void {
        global $DB;
        $factory = \core\lock\lock_config::get_lock_factory('mod_trackedvideo');
        $lock = $factory->get_lock('progress_' . $trackedvideo->id . '_' . $userid, self::LOCK_TIMEOUT);
        if (!$lock) {
            return;
        }
        try {
            $progress = self::progress_record($trackedvideo, $userid, $now);
            $DB->update_record('trackedvideo_progress', (object)[
                'id' => $progress->id,
                'visits' => (int)$progress->visits + 1,
                'timelastaccess' => $now,
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * The user's progress record, created (with nothing credited) when there is none. Call under the progress lock.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param int $userid User id.
     * @param int $now Server time.
     * @return \stdClass
     */
    private static function progress_record(\stdClass $trackedvideo, int $userid, int $now): \stdClass {
        global $DB;
        $progress = $DB->get_record('trackedvideo_progress', ['trackedvideoid' => $trackedvideo->id, 'userid' => $userid]);
        if ($progress) {
            return $progress;
        }
        $progress = (object)[
            'trackedvideoid' => (int)$trackedvideo->id,
            'userid' => $userid,
            'totalseconds' => 0,
            'creditedto' => 0,
            'timereached' => null,
            'watchedmap' => null,
            'watchedseconds' => 0,
            'playedseconds' => 0,
            'excessseconds' => 0,
            'fallbackseconds' => 0,
            'unverifiedseconds' => 0,
            'timewatched' => null,
            'watchthreshold' => 0,
            'timefullywatched' => null,
            'gradefloor' => 0,
            'lastposition' => 0,
            'visits' => 0,
            'views' => 0,
            'timefirstview' => null,
            'timelastview' => null,
            'timelastaccess' => null,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $progress->id = $DB->insert_record('trackedvideo_progress', $progress);
        return $progress;
    }

    /**
     * Credit a heartbeat.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $userid User id (the caller has checked it is the current user).
     * @param string $token Session token.
     * @param int $seq Sequence number, starting at 1 for each session.
     * @param array $ranges Video played since the previous heartbeat: ['start' => s, 'end' => s] in whole seconds.
     *     Ignored unless the video reports playback (playback::tracks_playback()).
     * @param int $duration Video length reported by the player, in seconds; 0 if not known.
     * @param int $position The player's position in seconds, -1 if not known; stored for resuming only while
     *     resuming is enabled (playback::FEATURE_RESUME).
     * @param int $activeseconds Seconds since the page's previous heartbeat that counted (the page was showing,
     *     FEATURE_COUNTVISIBLE; for YouTube and Vimeo the video was playing, or the fallback applied), -1 if the page
     *     does not say. It can only lower what is credited, never raise it.
     * @param int $fallbackseconds Of those, the seconds counted from the page because the player could not report
     *     playback (YouTube and Vimeo only; ignored for other hosts and while FEATURE_PAGEFALLBACK is off).
     * @return array{status: string, credited: int, progress: \stdClass}
     */
    public static function heartbeat(
        \stdClass $trackedvideo,
        \cm_info $cm,
        int $userid,
        string $token,
        int $seq,
        array $ranges = [],
        int $duration = 0,
        int $position = -1,
        int $activeseconds = -1,
        int $fallbackseconds = 0
    ): array {
        global $DB;
        $session = $DB->get_record('trackedvideo_session', ['token' => $token]);
        $now = self::now();
        if (
            !$session || (int)$session->userid !== $userid || (int)$session->trackedvideoid !== (int)$trackedvideo->id
            || (int)$session->lastheartbeat < $now - self::SESSION_LIFETIME
        ) {
            // Only an expired session of this user on this activity is removed; a token sent with the wrong
            // activity leaves the session it belongs to alone.
            if ($session && (int)$session->userid === $userid && (int)$session->trackedvideoid === (int)$trackedvideo->id) {
                $DB->delete_records('trackedvideo_session', ['id' => $session->id]);
            }
            return ['status' => self::STATUS_RESTART, 'credited' => 0,
                'progress' => self::get_progress($trackedvideo, $userid)];
        }

        $factory = \core\lock\lock_config::get_lock_factory('mod_trackedvideo');
        $lock = $factory->get_lock('progress_' . $trackedvideo->id . '_' . $userid, self::LOCK_TIMEOUT);
        if (!$lock) {
            return ['status' => self::STATUS_BUSY, 'credited' => 0,
                'progress' => self::get_progress($trackedvideo, $userid)];
        }
        $tracksplayback = playback::tracks_playback($trackedvideo);
        $justmet = false;
        $justwatched = false;
        $justfull = false;
        $firstbeat = false;
        $gradebefore = null;
        try {
            // Read again inside the lock: a parallel request may have moved both rows.
            $session = $DB->get_record('trackedvideo_session', ['id' => $session->id]);
            if (!$session) {
                return ['status' => self::STATUS_RESTART, 'credited' => 0,
                    'progress' => self::get_progress($trackedvideo, $userid)];
            }
            if ($seq <= (int)$session->lastseq) {
                return ['status' => self::STATUS_DUPLICATE, 'credited' => 0,
                    'progress' => self::get_progress($trackedvideo, $userid)];
            }
            $firstbeat = (int)$session->lastseq === 0;
            $now = self::now();
            // Session and progress move together, or not at all.
            $transaction = $DB->start_delegated_transaction();
            // The session row is locked first: replace_video() begins by deleting the sessions, so it either waits for
            // this heartbeat and then clears what it credited, or has already ended this session.
            $DB->set_field('trackedvideo_session', 'lastseq', $seq, ['id' => $session->id]);
            if (
                (int)$session->revision !== (int)$trackedvideo->revision
                || !$DB->record_exists('trackedvideo_session', ['id' => $session->id])
            ) {
                // The page shows a video that has been replaced: nothing it reports is credited.
                $DB->delete_records('trackedvideo_session', ['id' => $session->id]);
                $transaction->allow_commit();
                return ['status' => self::STATUS_RESTART, 'credited' => 0,
                    'progress' => self::get_progress($trackedvideo, $userid)];
            }
            $progress = self::progress_record($trackedvideo, $userid, $now);
            $fullbefore = $tracksplayback && self::fully_watched($progress, $trackedvideo);
            if ($tracksplayback && $duration > 0) {
                self::record_player_length($trackedvideo, $duration);
            }
            $gradebefore = self::grade_percent($trackedvideo, $progress, $tracksplayback);
            $from = max((int)$session->lastheartbeat, (int)$progress->creditedto, $now - self::MAX_CREDIT_SECONDS);
            $credited = max(0, $now - $from);
            // Playback may not run ahead of the time this page has been open since its previous heartbeat (capped as
            // page time is); two tabs playing together each have their own allowance, but the seconds they mark
            // are counted once.
            $elapsed = min(self::MAX_CREDIT_SECONDS, max(0, $now - (int)$session->lastheartbeat));
            if ($activeseconds >= 0) {
                // The page counted only part of the time (hidden, or the video paused): credit no more than that.
                $credited = min($credited, $activeseconds);
                $elapsed = min($elapsed, $activeseconds);
            }
            $fallback = 0;
            $unverified = 0;
            // A heartbeat that reports playback shows the player works: it cannot also claim the fallback.
            if ($tracksplayback && $fallbackseconds > 0 && !$ranges) {
                $fallback = min($credited, $fallbackseconds);
                if (!playback::enabled(playback::FEATURE_PAGEFALLBACK)) {
                    // No fallback on this site: time the player could not report is recorded, not credited.
                    $credited -= $fallback;
                    $unverified = $fallback;
                    $fallback = 0;
                }
            }

            $sessionupdate = (object)[
                'id' => $session->id,
                'lastseq' => $seq,
                'lastheartbeat' => max($now, (int)$session->lastheartbeat),
            ];

            $progress->totalseconds = (int)$progress->totalseconds + $credited;
            $progress->fallbackseconds = (int)($progress->fallbackseconds ?? 0) + $fallback;
            $progress->unverifiedseconds = (int)($progress->unverifiedseconds ?? 0) + $unverified;
            if ($unverified > 0) {
                $progress->timemodified = $now;
            }
            // Up to where this heartbeat credited: time this page did not count stays open for another page.
            $progress->creditedto = max((int)$progress->creditedto, $from + $credited);
            if ($credited > 0) {
                $progress->timemodified = $now;
            }
            if (empty($progress->timereached) && self::meets((int)$progress->totalseconds, $trackedvideo)) {
                $progress->timereached = $now;
                $justmet = true;
            }
            if ($tracksplayback && $ranges) {
                // What the browser claimed, the part past the end of the video included, so the Check column
                // shows the whole claim; only the part within the video can be credited.
                $claimed = playback::total(playback::normalise($ranges, playback::MAX_SECONDS));
                $clean = playback::normalise($ranges, playback::limit($trackedvideo));
                $accepted = 0;
                if ($clean) {
                    $applied = playback::apply((string)($progress->watchedmap ?? ''), $clean, playback::budget($elapsed));
                    $accepted = $applied['accepted'];
                    $progress->watchedmap = $applied['map'];
                    $progress->playedseconds = (int)$progress->playedseconds + $accepted;
                    $progress->watchedseconds = playback::count($applied['map'], playback::length($trackedvideo));
                    $progress->timemodified = $now;
                }
                if ($accepted > 0) {
                    // A viewing session: the first playback of this visit, or playback again after an idle spell.
                    if ((int)($session->lastplayed ?? 0) <= $now - self::IDLE_SECONDS) {
                        $progress->views = (int)($progress->views ?? 0) + 1;
                    }
                    $sessionupdate->lastplayed = $now;
                    $progress->timefirstview = $progress->timefirstview ?? $now;
                    $progress->timelastview = $now;
                }
                if ($claimed > $accepted) {
                    $progress->excessseconds = (int)$progress->excessseconds + $claimed - $accepted;
                    $progress->timemodified = $now;
                }
            }
            if ($tracksplayback && $position >= 0 && playback::enabled(playback::FEATURE_RESUME)) {
                $progress->lastposition = min($position, max(playback::limit($trackedvideo), 0));
            }
            $evidence = self::evidence_seconds($progress, $trackedvideo);
            if (empty($progress->timewatched) && self::meets_watch($evidence, $trackedvideo)) {
                $progress->timewatched = $now;
                $progress->watchthreshold = (int)$trackedvideo->completionwatchpercent;
                $justwatched = true;
            }
            // Noted only as it happens: a learner who had watched it all before this was recorded has no known time.
            if (
                $tracksplayback && !$fullbefore && empty($progress->timefullywatched)
                && self::fully_watched($progress, $trackedvideo)
            ) {
                $progress->timefullywatched = $now;
                $justfull = true;
            }
            $DB->update_record('trackedvideo_session', $sessionupdate);
            $DB->update_record('trackedvideo_progress', $progress);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        if ($justmet) {
            self::trigger_met($trackedvideo, $cm, $userid, (int)$progress->totalseconds);
        }
        if ($justfull) {
            self::trigger_fully_watched($trackedvideo, $cm, $progress);
        }
        $anymet = !empty($progress->timereached) || !empty($progress->timewatched);
        if ($justmet || $justwatched || ($firstbeat && $anymet)) {
            // When first met, and once per page session after that: the latter heals a completion state that
            // missed the update (e.g. the rule was switched on later). Not on every heartbeat, because core's
            // update_state() rebuilds the user's completion cache each time.
            self::update_completion($cm, $trackedvideo, $userid, COMPLETION_COMPLETE);
        }
        if ((int)($trackedvideo->grade ?? 0) > 0) {
            // The gradebook hears of each step of GRADE_STEP percent, of 100, and once per page session; not of
            // every heartbeat (a grade update recalculates the course total).
            $gradeafter = self::grade_percent($trackedvideo, $progress, $tracksplayback);
            // Grade steps change the grade rarely: each change is sent.
            $bysteps = (int)($trackedvideo->grademethod ?? 0) === gradesteps::METHOD_STEPS;
            if (
                $firstbeat || intdiv($gradeafter, self::GRADE_STEP) !== intdiv((int)$gradebefore, self::GRADE_STEP)
                || ($gradeafter === 100 && $gradebefore !== 100) || ($bysteps && $gradeafter !== $gradebefore)
            ) {
                self::push_grade($trackedvideo, $cm, $userid);
            }
        }
        return ['status' => self::STATUS_OK, 'credited' => $credited, 'progress' => self::to_summary($progress, $trackedvideo)];
    }

    /**
     * The sentences saying when viewing time counts, by the kind of video and the site's settings.
     *
     * @param bool $tracksplayback Whether the video reports playback (YouTube, Vimeo).
     * @return string
     */
    public static function count_note(bool $tracksplayback): string {
        $visible = playback::enabled(playback::FEATURE_COUNTVISIBLE) ? 'visible' : '';
        $note = get_string('countnote_' . ($tracksplayback ? 'playing' : 'page') . $visible, 'mod_trackedvideo');
        if ($tracksplayback && playback::enabled(playback::FEATURE_PAGEFALLBACK)) {
            $note .= ' ' . get_string('countnote_fallback', 'mod_trackedvideo');
        }
        return $note;
    }

    /**
     * Store the exact video length the player reported, when none is stored yet and it is plausible: within
     * playback::DURATION_MATCH_SECONDS of the teacher's duration when there is one.
     *
     * @param \stdClass $trackedvideo Instance record; playerseconds is updated in it too.
     * @param int $duration Seconds reported.
     */
    private static function record_player_length(\stdClass $trackedvideo, int $duration): void {
        global $DB;
        if ((int)($trackedvideo->playerseconds ?? 0) > 0 || $duration > playback::MAX_SECONDS) {
            return;
        }
        $teacher = (int)($trackedvideo->durationseconds ?? 0);
        if ($teacher > 0 && abs($duration - $teacher) > playback::DURATION_MATCH_SECONDS) {
            return;
        }
        $DB->set_field('trackedvideo', 'playerseconds', $duration, ['id' => $trackedvideo->id, 'playerseconds' => 0]);
        $trackedvideo->playerseconds = $duration;
    }

    /**
     * The evidence of viewing a YouTube or Vimeo video, in seconds: the distinct seconds played, plus the page time
     * counted when the player could not report (the fallback), at most the video's length. Used for YouTube and
     * Vimeo videos only; other hosts are measured by page time.
     *
     * @param \stdClass|null $progress Progress record (watchedseconds, fallbackseconds).
     * @param \stdClass $trackedvideo Instance record.
     * @return int
     */
    public static function evidence_seconds(?\stdClass $progress, \stdClass $trackedvideo): int {
        if (!$progress) {
            return 0;
        }
        $seconds = (int)($progress->watchedseconds ?? 0) + (int)($progress->fallbackseconds ?? 0);
        $length = playback::length($trackedvideo);
        return $length > 0 ? min($seconds, $length) : $seconds;
    }

    /**
     * Whether all of the video has been watched, as playback::percent() rounds it (100%). For YouTube and Vimeo videos
     * only; the caller checks that the video reports playback.
     *
     * @param \stdClass $progress Progress record.
     * @param \stdClass $trackedvideo Instance record.
     * @return bool
     */
    private static function fully_watched(\stdClass $progress, \stdClass $trackedvideo): bool {
        return playback::percent(self::evidence_seconds($progress, $trackedvideo), playback::length($trackedvideo)) === 100;
    }

    /**
     * Whether watched seconds meet the watched-percentage rule (false when the rule is off).
     *
     * @param int $watchedseconds Distinct seconds watched.
     * @param \stdClass $trackedvideo Instance record.
     * @return bool
     */
    public static function meets_watch(int $watchedseconds, \stdClass $trackedvideo): bool {
        $required = (int)($trackedvideo->completionwatchpercent ?? 0);
        return $required > 0 && playback::percent($watchedseconds, playback::length($trackedvideo)) >= $required;
    }

    /**
     * The percentage the grade is made of: the share of the video watched when the video reports playback;
     * otherwise the time on the page as a share of the required time. Never less than what the learner had earned when
     * the video was replaced (gradefloor).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \stdClass|null $progress Progress record, or null.
     * @param bool|null $tracksplayback playback::tracks_playback(), if already known.
     * @return int 0-100
     */
    public static function grade_percent(\stdClass $trackedvideo, ?\stdClass $progress, ?bool $tracksplayback = null): int {
        if (!$progress) {
            return 0;
        }
        return max((int)($progress->gradefloor ?? 0), self::earned_percent($trackedvideo, $progress, $tracksplayback));
    }

    /**
     * The grade percentage the viewing of the current video gives, whatever was earned before.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \stdClass $progress Progress record.
     * @param bool|null $tracksplayback playback::tracks_playback(), if already known.
     * @return int 0-100
     */
    private static function earned_percent(\stdClass $trackedvideo, \stdClass $progress, ?bool $tracksplayback): int {
        $tracksplayback = $tracksplayback ?? playback::tracks_playback($trackedvideo);
        if ((int)($trackedvideo->grademethod ?? 0) === gradesteps::METHOD_STEPS) {
            $seconds = $tracksplayback ? self::evidence_seconds($progress, $trackedvideo) : (int)$progress->totalseconds;
            return gradesteps::percent(gradesteps::decode($trackedvideo->gradesteps ?? null), $seconds);
        }
        if ($tracksplayback) {
            return playback::percent(self::evidence_seconds($progress, $trackedvideo), playback::length($trackedvideo));
        }
        $required = (int)$trackedvideo->requiredseconds;
        return $required > 0 ? min(100, intdiv((int)$progress->totalseconds * 100, $required)) : 0;
    }

    /**
     * Send one user's grade to the gradebook (no grade when they have no progress).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     */
    public static function push_grade(\stdClass $trackedvideo, \cm_info $cm, int $userid): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/trackedvideo/lib.php');
        $instance = clone $trackedvideo;
        $instance->cmidnumber = $cm->idnumber;
        trackedvideo_update_grades($instance, $userid);
    }

    /**
     * Whether a total meets the instance's requirement.
     *
     * @param int $totalseconds Credited seconds.
     * @param \stdClass $trackedvideo Instance record.
     * @return bool
     */
    public static function meets(int $totalseconds, \stdClass $trackedvideo): bool {
        return (int)$trackedvideo->requiredseconds > 0 && $totalseconds >= (int)$trackedvideo->requiredseconds;
    }

    /**
     * A user's progress summary (zero time when they have none).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param int $userid User id.
     * @return \stdClass totalseconds, requiredseconds, met, timereached, lastupdate.
     */
    public static function get_progress(\stdClass $trackedvideo, int $userid): \stdClass {
        global $DB;
        $progress = $DB->get_record('trackedvideo_progress', ['trackedvideoid' => $trackedvideo->id, 'userid' => $userid]);
        return self::to_summary($progress ?: null, $trackedvideo);
    }

    /**
     * Summarise a progress record.
     *
     * @param \stdClass|null $progress Progress record or null.
     * @param \stdClass $trackedvideo Instance record.
     * @return \stdClass
     */
    private static function to_summary(?\stdClass $progress, \stdClass $trackedvideo): \stdClass {
        $total = $progress ? (int)$progress->totalseconds : 0;
        $reached = ($progress && !empty($progress->timereached)) ? (int)$progress->timereached : null;
        $watched = $progress ? (int)($progress->watchedseconds ?? 0) : 0;
        $fallback = $progress ? (int)($progress->fallbackseconds ?? 0) : 0;
        $evidence = self::evidence_seconds($progress, $trackedvideo);
        $watchedat = ($progress && !empty($progress->timewatched)) ? (int)$progress->timewatched : null;
        $met = $reached !== null || self::meets($total, $trackedvideo);
        $watchmet = $watchedat !== null || self::meets_watch($evidence, $trackedvideo);
        $tracksplayback = playback::tracks_playback($trackedvideo);
        $lastupdate = ($progress && ($total > 0 || $watched > 0)) ? (int)$progress->timemodified : null;
        $length = playback::length($trackedvideo);
        $watchrequired = (int)($trackedvideo->completionwatchpercent ?? 0);
        return (object)[
            'totalseconds' => $total,
            'requiredseconds' => (int)$trackedvideo->requiredseconds,
            'met' => $met,
            'timereached' => $reached,
            'lastupdate' => $lastupdate,
            'tracksplayback' => $tracksplayback,
            'watchedseconds' => $watched,
            'fallbackseconds' => $fallback,
            'watchedpercent' => playback::percent($evidence, $length),
            'evidenceseconds' => $evidence,
            'lengthseconds' => $length,
            'watchrequired' => $watchrequired,
            'watchremaining' => $watchmet ? 0 : self::watch_remaining($evidence, $length, $watchrequired),
            'unverifiedseconds' => $progress ? (int)($progress->unverifiedseconds ?? 0) : 0,
            'watchmet' => $watchmet,
            'timewatched' => $watchedat,
            'revision' => (int)$trackedvideo->revision,
            'timefullywatched' => ($progress && !empty($progress->timefullywatched)) ? (int)$progress->timefullywatched : null,
            'playedseconds' => $progress ? (int)($progress->playedseconds ?? 0) : 0,
            'excessseconds' => $progress ? (int)($progress->excessseconds ?? 0) : 0,
            'lastposition' => $progress ? (int)($progress->lastposition ?? 0) : 0,
            'complete' => self::requirements_met($trackedvideo, $met, $watchmet),
        ];
    }

    /**
     * Whether the activity is complete for a user, as Moodle's activity completion has it when completion is tracked
     * (so a teacher's override, a manual tick and other conditions show as they are); otherwise the plugin's own
     * requirements.
     *
     * @param \cm_info $cm Course module.
     * @param int $userid User id.
     * @param bool $requirementsmet The plugin's own answer (to_summary() complete).
     * @return bool
     */
    public static function completion_state(\cm_info $cm, int $userid, bool $requirementsmet): bool {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_NONE) {
            return $requirementsmet;
        }
        $state = (int)$completion->get_data($cm, false, $userid)->completionstate;
        return in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
    }

    /**
     * Seconds of the video still to be watched to meet the watched-percentage rule (0 when met or off): the smallest
     * whole number of seconds whose share, rounded down as playback::percent() rounds it, reaches the percentage.
     *
     * @param int $evidence Seconds watched (evidence_seconds()).
     * @param int $length Video length in seconds.
     * @param int $percent Required percentage, 0 when the rule is off.
     * @return int
     */
    public static function watch_remaining(int $evidence, int $length, int $percent): int {
        if ($percent <= 0 || $length <= 0) {
            return 0;
        }
        $needed = min($length, (int)ceil($length * $percent / 100));
        return max(0, $needed - $evidence);
    }

    /**
     * Whether the activity's requirements are met: each completion rule that is on; the required time when no
     * rule is on (as before the watched-percentage rule existed).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param bool $met Required time met.
     * @param bool $watchmet Watched percentage met.
     * @return bool
     */
    public static function requirements_met(\stdClass $trackedvideo, bool $met, bool $watchmet): bool {
        $timerule = !empty($trackedvideo->completionrequiredtime);
        $watchrule = (int)($trackedvideo->completionwatchpercent ?? 0) > 0;
        if (!$timerule && !$watchrule) {
            return $met;
        }
        return (!$timerule || $met) && (!$watchrule || $watchmet);
    }

    /**
     * After the requirement changed: users whose total now meets a lowered requirement are marked as
     * having met it. Users who met a previous, lower requirement keep it (the brief: complete stays
     * complete unless reset).
     *
     * @param \stdClass $trackedvideo Instance record (new settings).
     * @param \cm_info $cm Course module.
     * @return int Number of users newly marked.
     */
    public static function apply_requirement(\stdClass $trackedvideo, \cm_info $cm): int {
        global $DB;
        $now = self::now();
        $marked = [];
        if ((int)$trackedvideo->requiredseconds > 0) {
            $rows = $DB->get_records_select(
                'trackedvideo_progress',
                'trackedvideoid = :tvid AND timereached IS NULL AND totalseconds >= :required',
                ['tvid' => $trackedvideo->id, 'required' => $trackedvideo->requiredseconds]
            );
            foreach ($rows as $row) {
                $DB->set_field('trackedvideo_progress', 'timereached', $now, ['id' => $row->id]);
                self::trigger_met($trackedvideo, $cm, (int)$row->userid, (int)$row->totalseconds);
                $marked[(int)$row->userid] = true;
            }
        }
        if ((int)($trackedvideo->completionwatchpercent ?? 0) > 0) {
            // A new duration or a lower percentage: watched seconds are counted again against the length.
            $rows = $DB->get_records_select(
                'trackedvideo_progress',
                'trackedvideoid = :tvid AND timewatched IS NULL AND (watchedseconds > 0 OR fallbackseconds > 0)',
                ['tvid' => $trackedvideo->id]
            );
            $length = playback::length($trackedvideo);
            foreach ($rows as $row) {
                $row->watchedseconds = playback::count((string)$row->watchedmap, $length);
                $DB->set_field('trackedvideo_progress', 'watchedseconds', $row->watchedseconds, ['id' => $row->id]);
                if (self::meets_watch(self::evidence_seconds($row, $trackedvideo), $trackedvideo)) {
                    $DB->update_record('trackedvideo_progress', (object)[
                        'id' => $row->id,
                        'timewatched' => $now,
                        'watchthreshold' => (int)$trackedvideo->completionwatchpercent,
                    ]);
                    $marked[(int)$row->userid] = true;
                }
            }
        }
        foreach (array_keys($marked) as $userid) {
            self::update_completion($cm, $trackedvideo, $userid, COMPLETION_COMPLETE);
        }
        return count($marked);
    }

    /**
     * The activity's video is replaced by another one: what each learner watched of the old video no longer counts.
     * Cleared: the parts watched, page time counted in place of playback, the position to resume from and when all of
     * the video had been watched. Kept: viewing time, visits and the other history, requirements already met (so
     * completion stays) and, as gradefloor, the share of the grade earned so far. Open pages show the old video: their
     * sessions end.
     *
     * Call inside a transaction, before the new settings are saved and before anything else in it reads these tables.
     *
     * @param int $trackedvideoid Instance id.
     */
    public static function replace_video(int $trackedvideoid): void {
        global $DB;
        // Sessions first: this waits for the heartbeats being credited, which hold their session's row (heartbeat()).
        $DB->delete_records('trackedvideo_session', ['trackedvideoid' => $trackedvideoid]);
        $old = $DB->get_record('trackedvideo', ['id' => $trackedvideoid], '*', MUST_EXIST);
        // The new video's length is learned from its own player.
        $DB->execute('UPDATE {trackedvideo} SET revision = revision + 1, playerseconds = 0 WHERE id = ?', [$trackedvideoid]);
        if ((int)$old->grade > 0) {
            $tracksplayback = playback::tracks_playback($old);
            foreach ($DB->get_records('trackedvideo_progress', ['trackedvideoid' => $trackedvideoid]) as $progress) {
                $floor = self::grade_percent($old, $progress, $tracksplayback);
                if ($floor > (int)$progress->gradefloor) {
                    $DB->set_field('trackedvideo_progress', 'gradefloor', $floor, ['id' => $progress->id]);
                }
            }
        }
        $DB->execute(
            'UPDATE {trackedvideo_progress}
                SET watchedmap = NULL, watchedseconds = 0, fallbackseconds = 0, lastposition = 0, timefullywatched = NULL
              WHERE trackedvideoid = ?',
            [$trackedvideoid]
        );
    }

    /**
     * After the length of the same video was changed in the settings: learners who have now watched all of it.
     *
     * @param \stdClass $old Instance record before the change.
     * @param \stdClass $trackedvideo Instance record now.
     * @param \cm_info $cm Course module.
     */
    public static function apply_length(\stdClass $old, \stdClass $trackedvideo, \cm_info $cm): void {
        global $DB;
        $length = playback::length($trackedvideo);
        if ($length === playback::length($old) || !playback::tracks_playback($trackedvideo)) {
            return;
        }
        $rows = $DB->get_records_select(
            'trackedvideo_progress',
            'trackedvideoid = :tvid AND timefullywatched IS NULL AND (watchedseconds > 0 OR fallbackseconds > 0)',
            ['tvid' => $trackedvideo->id]
        );
        foreach ($rows as $row) {
            $before = self::fully_watched($row, $old);
            $row->watchedseconds = playback::count((string)$row->watchedmap, $length);
            if (!$before && self::fully_watched($row, $trackedvideo)) {
                $row->timefullywatched = self::now();
                $DB->set_field('trackedvideo_progress', 'timefullywatched', $row->timefullywatched, ['id' => $row->id]);
                self::trigger_fully_watched($trackedvideo, $cm, $row);
            }
        }
    }

    /**
     * Which parts of the video a report's learners played, for the chart: the learners (in a group, or every group the
     * viewer may see when $groupid is 0), how many of them played any of the video, and for each part of the video the
     * sum of the shares of it they played (playback::heatmap()).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \context_module $context Activity context.
     * @param int $groupid Group, 0 for no group filter.
     * @return array{learners: int, viewers: int, bins: array}
     */
    public static function played_parts(\stdClass $trackedvideo, \context_module $context, int $groupid): array {
        global $DB;
        [$esql, $params] = get_enrolled_sql($context, 'moodle/course:isincompletionreports', $groupid, true);
        $learners = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {user} u JOIN ({$esql}) je ON je.id = u.id WHERE u.deleted = 0",
            $params
        );
        $params['tvid'] = $trackedvideo->id;
        $maps = $DB->get_fieldset_sql(
            "SELECT p.watchedmap
               FROM {trackedvideo_progress} p
               JOIN {user} u ON u.id = p.userid AND u.deleted = 0
               JOIN ({$esql}) je ON je.id = p.userid
              WHERE p.trackedvideoid = :tvid AND p.watchedseconds > 0",
            $params
        );
        return [
            'learners' => $learners,
            'viewers' => count($maps),
            'bins' => playback::heatmap($maps, playback::length($trackedvideo)),
        ];
    }

    /**
     * Whether the current user may change the watched percentage from the report: the plugin's capability and the
     * course's activity-editing capability, as for the activity settings.
     *
     * @param \context_module $context Activity context.
     * @return bool
     */
    public static function can_change_threshold(\context_module $context): bool {
        return has_capability('mod/trackedvideo:managecompletion', $context)
            && has_capability('moodle/course:manageactivities', $context);
    }

    /**
     * Change the watched percentage the completion rule requires, without unlocking completion (core locks the
     * completion settings once anyone has completed). Learners who already met the rule stay complete, with the
     * threshold they met; learners whose watched share meets a lower threshold become complete now, without another
     * visit. Completion a teacher overrode is left to core, which does not change an overridden state.
     *
     * @param \stdClass $trackedvideo Instance record; completionwatchpercent is updated in it too.
     * @param \cm_info $cm Course module.
     * @param int $percent The new percentage, 1-100.
     * @return int Number of learners newly complete.
     */
    public static function change_threshold(\stdClass $trackedvideo, \cm_info $cm, int $percent): int {
        global $DB;
        if ($percent < 1 || $percent > 100) {
            throw new \coding_exception('A watched percentage is from 1 to 100.');
        }
        $old = (int)$trackedvideo->completionwatchpercent;
        if ($old <= 0) {
            throw new \coding_exception('The watched-percentage rule is off on this activity.');
        }
        $DB->update_record('trackedvideo', (object)[
            'id' => $trackedvideo->id,
            'completionwatchpercent' => $percent,
            'timemodified' => time(),
        ]);
        $trackedvideo->completionwatchpercent = $percent;
        // The rule's description (customdata) is cached in modinfo.
        rebuild_course_cache($cm->course, true);
        $cm = get_fast_modinfo($cm->course)->get_cm($cm->id);
        $count = self::apply_requirement($trackedvideo, $cm);
        $event = threshold_changed::create([
            'objectid' => $trackedvideo->id,
            'context' => \context_module::instance($cm->id),
            'other' => ['oldpercent' => $old, 'newpercent' => $percent, 'newlycomplete' => $count],
        ]);
        $event->add_record_snapshot('trackedvideo', $trackedvideo);
        $event->trigger();
        return $count;
    }

    /**
     * Reset viewing time for one user or for everyone, and recalculate their completion.
     *
     * Completion is recalculated through completion_info::update_state(): the time rule then reads
     * incomplete, and core requires every rule, so the learner becomes incomplete (even if "view" is also a
     * rule) and core fires course_module_completion_updated with state 0. Only a completion that a teacher
     * overrode is kept (core skips update_state() for an overridden complete state).
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int|null $userid One user, or null for everyone.
     * @return int Number of users whose time was reset.
     */
    public static function reset(\stdClass $trackedvideo, \cm_info $cm, ?int $userid): int {
        global $DB;
        $conditions = ['trackedvideoid' => $trackedvideo->id];
        if ($userid !== null) {
            $conditions['userid'] = $userid;
        }
        $userids = $DB->get_fieldset_select(
            'trackedvideo_progress',
            'userid',
            $userid === null ? 'trackedvideoid = ?' : 'trackedvideoid = ? AND userid = ?',
            array_values($conditions)
        );
        $DB->delete_records('trackedvideo_progress', $conditions);
        $DB->delete_records('trackedvideo_session', $conditions);
        foreach ($userids as $uid) {
            self::update_completion($cm, $trackedvideo, (int)$uid, COMPLETION_INCOMPLETE);
            if ((int)($trackedvideo->grade ?? 0) > 0) {
                self::push_grade($trackedvideo, $cm, (int)$uid);
            }
        }
        $event = progress_reset::create([
            'objectid' => $trackedvideo->id,
            'context' => \context_module::instance($cm->id),
            'relateduserid' => $userid,
            'other' => ['count' => count($userids)],
        ]);
        $event->add_record_snapshot('trackedvideo', $trackedvideo);
        $event->trigger();
        return count($userids);
    }

    /**
     * Fire the requirement-met event.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $userid Learner.
     * @param int $totalseconds Credited seconds at that moment.
     */
    private static function trigger_met(\stdClass $trackedvideo, \cm_info $cm, int $userid, int $totalseconds): void {
        $event = viewing_requirement_met::create([
            'objectid' => $trackedvideo->id,
            'context' => \context_module::instance($cm->id),
            'relateduserid' => $userid,
            'other' => [
                'totalseconds' => $totalseconds,
                'requiredseconds' => (int)$trackedvideo->requiredseconds,
            ],
        ]);
        $event->add_record_snapshot('trackedvideo', $trackedvideo);
        $event->trigger();
    }

    /**
     * Fire the event for a learner who has now watched all of the video.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param \stdClass $progress The learner's progress record.
     */
    private static function trigger_fully_watched(\stdClass $trackedvideo, \cm_info $cm, \stdClass $progress): void {
        $event = video_fully_watched::create([
            'objectid' => $trackedvideo->id,
            'context' => \context_module::instance($cm->id),
            'relateduserid' => (int)$progress->userid,
            'other' => [
                'revision' => (int)$trackedvideo->revision,
                'watchedseconds' => (int)$progress->watchedseconds,
                'fallbackseconds' => (int)$progress->fallbackseconds,
                'lengthseconds' => playback::length($trackedvideo),
            ],
        ]);
        $event->add_record_snapshot('trackedvideo', $trackedvideo);
        $event->trigger();
    }

    /**
     * Ask core to update the user's completion when the time rule is in use.
     *
     * @param \cm_info $cm Course module.
     * @param \stdClass $trackedvideo Instance record.
     * @param int $userid User id.
     * @param int $possible COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    private static function update_completion(\cm_info $cm, \stdClass $trackedvideo, int $userid, int $possible): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if (empty($trackedvideo->completionrequiredtime) && empty($trackedvideo->completionwatchpercent)) {
            return;
        }
        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) != COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        $completion->update_state($cm, $possible, $userid);
    }
}
