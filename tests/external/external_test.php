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
    }

    public function test_guest_is_refused(): void {
        $this->setGuestUser();
        $this->expectException(\moodle_exception::class);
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

    public function test_wrong_module_type_is_refused(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\moodle_exception::class);
        start_session::execute((int)$page->cmid);
    }
}
