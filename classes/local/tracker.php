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
use mod_trackedvideo\event\viewing_requirement_met;

/**
 * Credits time on the activity page from the page's heartbeats.
 *
 * Each open page holds a session (a random token). Every heartbeat credits the time since the later
 * of: the session's previous heartbeat, the time already credited to the user by any of their pages
 * ("creditedto"), and now minus MAX_CREDIT_SECONDS. So a gap is never credited for more than
 * MAX_CREDIT_SECONDS, and two tabs open together credit wall-clock time once. All times are the
 * server's; the client sends only its token and a sequence number, and a sequence number at or below
 * the last accepted one credits nothing (retries and replays).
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
        return $session;
    }

    /**
     * Credit a heartbeat.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $userid User id (the caller has checked it is the current user).
     * @param string $token Session token.
     * @param int $seq Sequence number, starting at 1 for each session.
     * @return array{status: string, credited: int, progress: \stdClass}
     */
    public static function heartbeat(\stdClass $trackedvideo, \cm_info $cm, int $userid, string $token, int $seq): array {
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
        $justmet = false;
        $firstbeat = false;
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
            $progress = $DB->get_record('trackedvideo_progress', ['trackedvideoid' => $trackedvideo->id, 'userid' => $userid]);
            if (!$progress) {
                $progress = (object)[
                    'trackedvideoid' => (int)$trackedvideo->id,
                    'userid' => $userid,
                    'totalseconds' => 0,
                    'creditedto' => 0,
                    'timereached' => null,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $progress->id = $DB->insert_record('trackedvideo_progress', $progress);
            }
            $from = max((int)$session->lastheartbeat, (int)$progress->creditedto, $now - self::MAX_CREDIT_SECONDS);
            $credited = max(0, $now - $from);

            $DB->update_record('trackedvideo_session', (object)[
                'id' => $session->id,
                'lastseq' => $seq,
                'lastheartbeat' => max($now, (int)$session->lastheartbeat),
            ]);

            $progress->totalseconds = (int)$progress->totalseconds + $credited;
            $progress->creditedto = max((int)$progress->creditedto, $now);
            if ($credited > 0) {
                $progress->timemodified = $now;
            }
            if (empty($progress->timereached) && self::meets((int)$progress->totalseconds, $trackedvideo)) {
                $progress->timereached = $now;
                $justmet = true;
            }
            $DB->update_record('trackedvideo_progress', $progress);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        if ($justmet) {
            self::trigger_met($trackedvideo, $cm, $userid, (int)$progress->totalseconds);
        }
        if ($justmet || ($firstbeat && !empty($progress->timereached))) {
            // When first met, and once per page session after that: the latter heals a completion state that
            // missed the update (e.g. the rule was switched on later). Not on every heartbeat, because core's
            // update_state() rebuilds the user's completion cache each time.
            self::update_completion($cm, $trackedvideo, $userid, COMPLETION_COMPLETE);
        }
        return ['status' => self::STATUS_OK, 'credited' => $credited, 'progress' => self::to_summary($progress, $trackedvideo)];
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
        return (object)[
            'totalseconds' => $total,
            'requiredseconds' => (int)$trackedvideo->requiredseconds,
            'met' => $reached !== null || self::meets($total, $trackedvideo),
            'timereached' => $reached,
            'lastupdate' => ($progress && $total > 0) ? (int)$progress->timemodified : null,
        ];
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
        if ((int)$trackedvideo->requiredseconds <= 0) {
            return 0;
        }
        $now = self::now();
        $rows = $DB->get_records_select(
            'trackedvideo_progress',
            'trackedvideoid = :tvid AND timereached IS NULL AND totalseconds >= :required',
            ['tvid' => $trackedvideo->id, 'required' => $trackedvideo->requiredseconds]
        );
        foreach ($rows as $row) {
            $DB->set_field('trackedvideo_progress', 'timereached', $now, ['id' => $row->id]);
            self::trigger_met($trackedvideo, $cm, (int)$row->userid, (int)$row->totalseconds);
            self::update_completion($cm, $trackedvideo, (int)$row->userid, COMPLETION_COMPLETE);
        }
        return count($rows);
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
        if (empty($trackedvideo->completionrequiredtime)) {
            return;
        }
        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm) != COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        $completion->update_state($cm, $possible, $userid);
    }
}
