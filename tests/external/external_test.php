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

namespace mod_trackedvideo\external;

use core_external\external_api;

/**
 * Tests for the timing external functions: access control and the round trip.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(start_session::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(heartbeat::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
final class external_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass */
    private \stdClass $instance;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $this->course->id]);
    }

    public function test_student_round_trip(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_session::execute_returns(),
            start_session::execute((int)$this->instance->cmid)
        );
        $this->assertSame(32, strlen($start['token']));
        $this->assertSame(15, $start['intervalseconds']);
        $this->assertSame(0, $start['totalseconds']);
        $this->assertSame(2700, $start['requiredseconds']);

        $clock->bump(15);
        $beat = external_api::clean_returnvalue(
            heartbeat::execute_returns(),
            heartbeat::execute((int)$this->instance->cmid, $start['token'], 1)
        );
        $this->assertSame('ok', $beat['status']);
        $this->assertSame(15, $beat['totalseconds']);
        $this->assertFalse($beat['met']);
        $this->assertTrue($beat['tracksplayback']);
        $this->assertSame(0, $beat['watchedpercent']);

        // Played ranges: 27 seconds of the 45-minute video is 1%; the page allows 2 x 15 + 5 seconds.
        $clock->bump(15);
        $beat = external_api::clean_returnvalue(
            heartbeat::execute_returns(),
            heartbeat::execute((int)$this->instance->cmid, $start['token'], 2, [['start' => 0, 'end' => 27]], 2700)
        );
        $this->assertSame('ok', $beat['status']);
        $this->assertSame(1, $beat['watchedpercent']);
        $this->assertFalse($beat['complete']);
    }

    /**
     * Assert that starting a session is refused with the notracking error (past every access check before it).
     */
    private function assert_not_tracked(): void {
        try {
            start_session::execute((int)$this->instance->cmid);
            $this->fail('Expected the notracking error');
        } catch (\moodle_exception $e) {
            $this->assertSame('notracking', $e->errorcode);
        }
    }

    public function test_guest_with_guest_access_is_not_tracked(): void {
        global $DB;
        // Guest access on, so require_login passes and only the guest check can refuse.
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $this->course->id, 'enrol' => 'guest']);
        $this->setGuestUser();
        $this->assert_not_tracked();
    }

    public function test_log_in_as_is_not_tracked(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setAdminUser();
        \core\session\manager::loginas((int)$student->id, \context_system::instance());
        $this->assert_not_tracked();
    }

    public function test_teacher_is_not_tracked(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assert_not_tracked();
    }

    public function test_suspended_learner_is_not_tracked(): void {
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($this->course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->setUser($student);
        $this->expectException(\require_login_exception::class);
        start_session::execute((int)$this->instance->cmid);
    }

    public function test_user_not_enrolled_is_refused(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        start_session::execute((int)$this->instance->cmid);
    }

    public function test_user_without_view_capability_is_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $role = \core\di::get(\moodle_database::class)->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/trackedvideo:view', CAP_PROHIBIT, $role, \context_module::instance($this->instance->cmid), true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($student);
        // Without mod/trackedvideo:view core treats the activity as not visible to the user.
        $this->expectException(\require_login_exception::class);
        start_session::execute((int)$this->instance->cmid);
    }

    public function test_hidden_activity_is_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        set_coursemodule_visible($this->instance->cmid, 0);
        $this->setUser($student);
        $this->expectException(\require_login_exception::class);
        start_session::execute((int)$this->instance->cmid);
    }

    public function test_other_users_token_credits_nothing(): void {
        $a = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $b = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($a);
        $token = start_session::execute((int)$this->instance->cmid)['token'];
        $this->setUser($b);
        $beat = heartbeat::execute((int)$this->instance->cmid, $token, 1);
        $this->assertSame('restart', $beat['status']);
        $this->assertSame(0, $beat['totalseconds']);
    }

    public function test_no_video_no_time_and_time_resumes_when_it_is_back(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $cmid = (int)$this->instance->cmid;
        $token = start_session::execute($cmid)['token'];
        $clock->bump(15);
        $this->assertSame(15, heartbeat::execute($cmid, $token, 1)['totalseconds']);

        // The administrator removes the host: the page shows no video, and the server credits nothing.
        set_config('allowedhosts', 'player.vimeo.com', 'mod_trackedvideo');
        $clock->bump(15);
        try {
            heartbeat::execute($cmid, $token, 2);
            $this->fail('Expected the noplayer error');
        } catch (\moodle_exception $e) {
            $this->assertSame('noplayer', $e->errorcode);
        }
        try {
            start_session::execute($cmid);
            $this->fail('Expected the noplayer error');
        } catch (\moodle_exception $e) {
            $this->assertSame('noplayer', $e->errorcode);
        }
        $this->assertSame(15, (int)$DB->get_field('trackedvideo_progress', 'totalseconds', ['userid' => $student->id]));

        // The host is allowed again: a new page counts again; the time already earned was kept.
        set_config('allowedhosts', 'www.youtube-nocookie.com', 'mod_trackedvideo');
        $clock->bump(HOURSECS);
        $token = start_session::execute($cmid)['token'];
        $clock->bump(15);
        $this->assertSame(30, heartbeat::execute($cmid, $token, 1)['totalseconds']);
    }

    public function test_wrong_module_type_is_refused(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\moodle_exception::class);
        start_session::execute((int)$page->cmid);
    }
}
