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

use mod_trackedvideo\api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Tests for crediting page time, completion and reset.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(tracker::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_trackedvideo\completion\custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
final class tracker_test extends \advanced_testcase {
    /** @var \frozen_clock */
    private \frozen_clock $clock;

    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen(1800000000);
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'summary' => '']);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Create an activity with the time rule on.
     *
     * @param int $requiredminutes Required minutes.
     * @param int $completionview Also require viewing (1) or not (0).
     * @return array [instance record, cm_info]
     */
    private function make_activity(int $requiredminutes = 45, int $completionview = 0): array {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('trackedvideo', [
            'course' => $this->course->id,
            'requiredminutes' => $requiredminutes,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionrequiredtime' => 1,
            'completionview' => $completionview,
        ]);
        $record = $DB->get_record('trackedvideo', ['id' => $instance->id], '*', MUST_EXIST);
        $cm = get_fast_modinfo($this->course->id)->get_cm($instance->cmid);
        return [$record, $cm];
    }

    /**
     * Send heartbeats every $step seconds, $count times.
     *
     * @param \stdClass $tv Instance.
     * @param \cm_info $cm Course module.
     * @param \stdClass $session Session record.
     * @param int $count Number of heartbeats.
     * @param int $step Seconds between them.
     * @param int $firstseq First sequence number.
     * @return array Last result.
     */
    private function beats(\stdClass $tv, \cm_info $cm, \stdClass $session, int $count, int $step = 15, int $firstseq = 1): array {
        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $this->clock->bump($step);
            $result = tracker::heartbeat($tv, $cm, (int)$session->userid, $session->token, $firstseq + $i);
        }
        return $result;
    }

    /**
     * Completion state of the student.
     *
     * @param \cm_info $cm Course module.
     * @return int
     */
    private function completion_state(\cm_info $cm): int {
        $completion = new \completion_info($this->course);
        return (int)$completion->get_data($cm, false, $this->student->id)->completionstate;
    }

    public function test_time_accumulates_while_page_is_open(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        $result = $this->beats($tv, $cm, $session, 4);
        $this->assertSame(tracker::STATUS_OK, $result['status']);
        $this->assertSame(60, $result['progress']->totalseconds);
        $this->assertFalse($result['progress']->met);
    }

    public function test_a_gap_is_credited_at_most_the_tolerance(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 1);
        // The device slept for ten minutes; the next heartbeat credits no more than the bound.
        $result = $this->beats($tv, $cm, $session, 1, 600, 2);
        $this->assertSame(tracker::MAX_CREDIT_SECONDS, $result['credited']);
        $this->assertSame(15 + tracker::MAX_CREDIT_SECONDS, $result['progress']->totalseconds);
        // A hidden tab throttled to one timer a minute still earns its time.
        $result = $this->beats($tv, $cm, $session, 1, 60, 3);
        $this->assertSame(60, $result['credited']);
    }

    public function test_only_the_seconds_the_page_counted_are_credited(): void {
        [$tv, $cm] = $this->make_activity();
        $userid = (int)$this->student->id;
        $session = tracker::start_session($tv, $userid);
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 1, [], 0, -1, 15);
        $this->assertSame(15, $result['credited']);
        // Paused (or hidden) after 4 seconds of the next 15.
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 2, [], 0, -1, 4);
        $this->assertSame(4, $result['credited']);
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 3, [], 0, -1, 0);
        $this->assertSame(0, $result['credited']);
        // The page cannot claim more than the server's clock allows.
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 4, [], 0, -1, 600);
        $this->assertSame(15, $result['credited']);
        $this->assertSame(34, $result['progress']->totalseconds);
    }

    public function test_a_hidden_page_leaves_the_time_to_a_showing_one(): void {
        [$tv, $cm] = $this->make_activity();
        $userid = (int)$this->student->id;
        $hidden = tracker::start_session($tv, $userid);
        $showing = tracker::start_session($tv, $userid);
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $hidden->token, 1, [], 0, -1, 0);
        $this->assertSame(0, $result['credited']);
        $result = tracker::heartbeat($tv, $cm, $userid, $showing->token, 1, [], 0, -1, 15);
        $this->assertSame(15, $result['credited']);
        // Both counting: wall-clock time is still credited once.
        $this->clock->bump(15);
        tracker::heartbeat($tv, $cm, $userid, $hidden->token, 2, [], 0, -1, 15);
        $result = tracker::heartbeat($tv, $cm, $userid, $showing->token, 2, [], 0, -1, 15);
        $this->assertSame(0, $result['credited']);
        $this->assertSame(30, $result['progress']->totalseconds);
    }

    public function test_the_counting_note_follows_the_settings(): void {
        // By default: background tabs count, and the page time is no fallback.
        $this->assertSame(get_string('countnote_playing', 'mod_trackedvideo'), tracker::count_note(true));
        $this->assertSame(get_string('countnote_page', 'mod_trackedvideo'), tracker::count_note(false));
        // Not yet saved by the administrator: the same defaults.
        unset_config('countvisible', 'mod_trackedvideo');
        unset_config('pagefallback', 'mod_trackedvideo');
        $this->assertSame(get_string('countnote_playing', 'mod_trackedvideo'), tracker::count_note(true));
        set_config('countvisible', 1, 'mod_trackedvideo');
        $this->assertSame(get_string('countnote_playingvisible', 'mod_trackedvideo'), tracker::count_note(true));
        $this->assertSame(get_string('countnote_pagevisible', 'mod_trackedvideo'), tracker::count_note(false));
        set_config('pagefallback', 1, 'mod_trackedvideo');
        $fallback = ' ' . get_string('countnote_fallback', 'mod_trackedvideo');
        $this->assertSame(get_string('countnote_playingvisible', 'mod_trackedvideo') . $fallback, tracker::count_note(true));
    }

    public function test_duplicate_and_replayed_heartbeats_credit_nothing(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 2);
        $this->clock->bump(15);
        $retry = tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 2);
        $this->assertSame(tracker::STATUS_DUPLICATE, $retry['status']);
        $old = tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 1);
        $this->assertSame(tracker::STATUS_DUPLICATE, $old['status']);
        $this->assertSame(30, $old['progress']->totalseconds);
        // The next real heartbeat credits from the last accepted one, not twice.
        $next = tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 3);
        $this->assertSame(15, $next['credited']);
        $this->assertSame(45, $next['progress']->totalseconds);
    }

    public function test_two_tabs_do_not_multiply_wall_clock_time(): void {
        [$tv, $cm] = $this->make_activity();
        $uid = (int)$this->student->id;
        $a = tracker::start_session($tv, $uid);
        $this->clock->bump(5);
        $b = tracker::start_session($tv, $uid);
        $seqa = 0;
        $seqb = 0;
        // Tab A beats at 15, 30, 45; tab B at 20, 35, 50 (seconds from A's start).
        for ($i = 0; $i < 3; $i++) {
            $this->clock->bump(10);
            tracker::heartbeat($tv, $cm, $uid, $a->token, ++$seqa);
            $this->clock->bump(5);
            $last = tracker::heartbeat($tv, $cm, $uid, $b->token, ++$seqb);
        }
        $this->assertSame(50, $last['progress']->totalseconds);
    }

    public function test_leaving_and_returning_keeps_time_and_credits_no_gap(): void {
        [$tv, $cm] = $this->make_activity();
        $uid = (int)$this->student->id;
        $first = tracker::start_session($tv, $uid);
        $this->beats($tv, $cm, $first, 2);
        $this->clock->bump(DAYSECS);
        $second = tracker::start_session($tv, $uid);
        $result = $this->beats($tv, $cm, $second, 2);
        $this->assertSame(60, $result['progress']->totalseconds);
        // The first page, long closed, cannot come back to life.
        $stale = tracker::heartbeat($tv, $cm, $uid, $first->token, 3);
        $this->assertSame(tracker::STATUS_RESTART, $stale['status']);
    }

    public function test_unknown_or_foreign_token_restarts_and_credits_nobody(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->clock->bump(15);
        $this->assertSame(tracker::STATUS_RESTART, tracker::heartbeat($tv, $cm, (int)$other->id, $session->token, 1)['status']);
        $this->assertSame(tracker::STATUS_RESTART, tracker::heartbeat($tv, $cm, (int)$other->id, 'nosuchtoken', 1)['status']);
        // The visit made the owner's progress record; the other user has none, and nothing was credited.
        $this->assertFalse($DB->record_exists('trackedvideo_progress', ['trackedvideoid' => $tv->id, 'userid' => $other->id]));
        $this->assertSame(0, (int)$DB->get_field(
            'trackedvideo_progress',
            'totalseconds',
            ['trackedvideoid' => $tv->id, 'userid' => $this->student->id]
        ));
        // The owner's session was not consumed by the other user's attempt.
        $this->assertSame(tracker::STATUS_OK, tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 1)['status']);
    }

    public function test_threshold_boundary_completes_once_and_fires_events(): void {
        [$tv, $cm] = $this->make_activity(1);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $sink = $this->redirectEvents();
        $result = $this->beats($tv, $cm, $session, 1, 59);
        $this->assertSame(59, $result['progress']->totalseconds);
        $this->assertFalse($result['progress']->met);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));

        $result = $this->beats($tv, $cm, $session, 1, 1, 2);
        $this->assertSame(60, $result['progress']->totalseconds);
        $this->assertTrue($result['progress']->met);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));

        $this->beats($tv, $cm, $session, 2, 15, 3);
        $met = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \mod_trackedvideo\event\viewing_requirement_met
        ));
        $this->assertCount(1, $met);
        $this->assertSame((int)$this->student->id, (int)$met[0]->relateduserid);
        $this->assertSame(['totalseconds' => 60, 'requiredseconds' => 60], $met[0]->other);
        $updated = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_module_completion_updated);
        $this->assertCount(1, $updated);
        $sink->close();
    }

    public function test_raised_requirement_keeps_completion_lowered_requirement_completes(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity(1);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 4);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));

        // Raised: still complete (the rule stays met once met).
        $DB->set_field('trackedvideo', 'requiredseconds', 600, ['id' => $tv->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $tv->id]);
        $this->beats($tv, $cm, $session, 1, 15, 5);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
        $this->assertTrue(api::get_progress((int)$cm->id, (int)$this->student->id)->met);

        // Another learner with 2 minutes; lowering the requirement to 2 minutes completes them.
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $s2 = tracker::start_session($tv, (int)$other->id);
        $this->beats($tv, $cm, $s2, 8);
        $this->assertFalse(api::get_progress((int)$cm->id, (int)$other->id)->met);
        $DB->set_field('trackedvideo', 'requiredseconds', 120, ['id' => $tv->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $tv->id]);
        $this->assertSame(1, tracker::apply_requirement($tv, $cm));
        $this->assertTrue(api::get_progress((int)$cm->id, (int)$other->id)->met);
        $completion = new \completion_info($this->course);
        $this->assertSame(COMPLETION_COMPLETE, (int)$completion->get_data($cm, false, $other->id)->completionstate);
    }

    public function test_reset_one_learner_removes_time_and_completion(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity(1);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([$this->student, $other] as $user) {
            $session = tracker::start_session($tv, (int)$user->id);
            $this->beats($tv, $cm, $session, 4);
        }
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));

        $sink = $this->redirectEvents();
        $this->assertSame(1, tracker::reset($tv, $cm, (int)$this->student->id));
        $events = $sink->get_events();
        $sink->close();

        $this->assertNull(api::get_progress((int)$cm->id, (int)$this->student->id)->lastupdate);
        $this->assertSame(0, api::get_progress((int)$cm->id, (int)$this->student->id)->totalseconds);
        $this->assertFalse($DB->record_exists('trackedvideo_session', ['userid' => $this->student->id]));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
        $this->assertSame(60, api::get_progress((int)$cm->id, (int)$other->id)->totalseconds);

        $reset = array_values(array_filter($events, fn($e) => $e instanceof \mod_trackedvideo\event\progress_reset));
        $this->assertCount(1, $reset);
        $this->assertSame((int)$this->student->id, (int)$reset[0]->relateduserid);
        // Core reports the new, incomplete state to other plugins.
        $updated = array_values(array_filter($events, fn($e) => $e instanceof \core\event\course_module_completion_updated));
        $this->assertCount(1, $updated);
        $this->assertSame((int)$this->student->id, (int)$updated[0]->relateduserid);
        $this->assertSame(COMPLETION_INCOMPLETE, (int)$updated[0]->other['completionstate']);
    }

    public function test_reset_everyone(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity(1);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([$this->student, $other] as $user) {
            $session = tracker::start_session($tv, (int)$user->id);
            $this->beats($tv, $cm, $session, 4);
        }
        $sink = $this->redirectEvents();
        $this->assertSame(2, tracker::reset($tv, $cm, null));
        $events = $sink->get_events();
        $sink->close();
        $this->assertFalse($DB->record_exists('trackedvideo_progress', ['trackedvideoid' => $tv->id]));
        $this->assertFalse($DB->record_exists('trackedvideo_session', ['trackedvideoid' => $tv->id]));
        $completion = new \completion_info($this->course);
        foreach ([$this->student, $other] as $user) {
            $this->assertSame(COMPLETION_INCOMPLETE, (int)$completion->get_data($cm, false, $user->id)->completionstate);
        }
        $reset = array_values(array_filter($events, fn($e) => $e instanceof \mod_trackedvideo\event\progress_reset));
        $this->assertCount(1, $reset);
        $this->assertNull($reset[0]->relateduserid);
        $this->assertSame(['count' => 2], $reset[0]->other);
        $updated = array_filter($events, fn($e) => $e instanceof \core\event\course_module_completion_updated
            && (int)$e->other['completionstate'] === COMPLETION_INCOMPLETE);
        $this->assertCount(2, $updated);
    }

    public function test_reset_with_view_rule_still_makes_incomplete(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/trackedvideo/lib.php');
        [$tv, $cm] = $this->make_activity(1, 1);
        $this->setUser($this->student);
        $completion = new \completion_info($this->course);
        $completion->set_module_viewed($cm, (int)$this->student->id);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 4);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
        $sink = $this->redirectEvents();
        tracker::reset($tv, $cm, (int)$this->student->id);
        $updated = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \core\event\course_module_completion_updated
        ));
        $sink->close();
        // Core requires every rule: "viewed" alone does not keep the activity complete.
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
        $this->assertCount(1, $updated);
        $this->assertSame(COMPLETION_INCOMPLETE, (int)$updated[0]->other['completionstate']);
    }

    public function test_overridden_completion_survives_reset(): void {
        [$tv, $cm] = $this->make_activity(1);
        // A teacher overrides to complete (core records an override only when it changes the state).
        $this->setAdminUser();
        $completion = new \completion_info($this->course);
        $completion->update_state($cm, COMPLETION_COMPLETE, (int)$this->student->id, true);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 4);
        $sink = $this->redirectEvents();
        tracker::reset($tv, $cm, (int)$this->student->id);
        $updated = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_module_completion_updated);
        $sink->close();
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
        $this->assertCount(0, $updated);
        $this->assertSame(0, api::get_progress((int)$cm->id, (int)$this->student->id)->totalseconds);
    }

    public function test_busy_lock_credits_nothing(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        global $CFG;
        // Another request holds the lock (the site's lock may be re-entrant inside one process, so a factory
        // that never grants it stands in).
        require_once($CFG->dirroot . '/mod/trackedvideo/tests/fixtures/busy_lock_factory.php');
        $CFG->lock_factory = '\mod_trackedvideo_busy_lock_factory';
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 1);
        $CFG->lock_factory = 'auto';
        $this->assertSame(tracker::STATUS_BUSY, $result['status']);
        $this->assertSame(0, $result['progress']->totalseconds);
        // The same sequence number is still accepted afterwards.
        $this->assertSame(tracker::STATUS_OK, tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 1)['status']);
    }

    public function test_token_of_another_activity_restarts_and_leaves_that_session(): void {
        [$tva, $cma] = $this->make_activity();
        [$tvb, $cmb] = $this->make_activity();
        $session = tracker::start_session($tva, (int)$this->student->id);
        $this->clock->bump(15);
        $wrong = tracker::heartbeat($tvb, $cmb, (int)$this->student->id, $session->token, 1);
        $this->assertSame(tracker::STATUS_RESTART, $wrong['status']);
        $right = tracker::heartbeat($tva, $cma, (int)$this->student->id, $session->token, 1);
        $this->assertSame(tracker::STATUS_OK, $right['status']);
        $this->assertSame(15, $right['progress']->totalseconds);
        $this->assertSame(0, api::get_progress((int)$cmb->id, (int)$this->student->id)->totalseconds);
    }

    public function test_count_learners_with_time_ignores_staff(): void {
        [$tv, $cm] = $this->make_activity();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        foreach ([$this->student, $teacher] as $user) {
            $session = tracker::start_session($tv, (int)$user->id);
            $this->beats($tv, $cm, $session, 1);
        }
        $this->assertSame(1, tracker::count_learners_with_time($tv, \context_module::instance($cm->id)));
    }

    public function test_completion_is_not_rewritten_on_every_heartbeat(): void {
        [$tv, $cm] = $this->make_activity(1);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 4);
        // A teacher overrides it to incomplete. Later heartbeats of the same page do not call update_state()
        // (which would recalculate it to complete): only the first heartbeat of a new page does.
        $this->setAdminUser();
        $completion = new \completion_info($this->course);
        $completion->update_state($cm, COMPLETION_INCOMPLETE, (int)$this->student->id, true);
        $this->beats($tv, $cm, $session, 2, 15, 5);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
        $fresh = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $fresh, 1);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
    }

    public function test_open_sessions_are_bounded(): void {
        global $DB;
        [$tv] = $this->make_activity();
        for ($i = 0; $i < tracker::MAX_OPEN_SESSIONS + 5; $i++) {
            $this->clock->bump(1);
            $last = tracker::start_session($tv, (int)$this->student->id);
        }
        $this->assertSame(tracker::MAX_OPEN_SESSIONS, $DB->count_records('trackedvideo_session', ['userid' => $this->student->id]));
        $this->assertTrue($DB->record_exists('trackedvideo_session', ['id' => $last->id]));
    }

    public function test_api_get_progress(): void {
        [$tv, $cm] = $this->make_activity();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->assertNull(api::get_progress((int)$page->cmid, (int)$this->student->id));
        $this->assertNull(api::get_progress(-1, (int)$this->student->id));

        $none = api::get_progress((int)$cm->id, (int)$this->student->id);
        $this->assertSame(0, $none->totalseconds);
        $this->assertSame(45 * MINSECS, $none->requiredseconds);
        $this->assertFalse($none->met);
        $this->assertNull($none->timereached);
        $this->assertNull($none->lastupdate);

        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beats($tv, $cm, $session, 2);
        $some = api::get_progress((int)$cm->id, (int)$this->student->id);
        $this->assertSame(30, $some->totalseconds);
        $this->assertSame($this->clock->time(), $some->lastupdate);
    }
}
