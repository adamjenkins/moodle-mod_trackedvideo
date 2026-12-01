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
 * Tests for the viewing report's access rules (reset, separate groups).
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report_access::class)]
final class report_access_test extends \advanced_testcase {
    public function test_separate_groups_and_reset_rules(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '', 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $instance = $generator->create_module('trackedvideo', ['course' => $course->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $context = \context_module::instance($cm->id);
        $groupa = $generator->create_group(['courseid' => $course->id]);
        $groupb = $generator->create_group(['courseid' => $course->id]);
        $learnera = $generator->create_and_enrol($course, 'student');
        $learnerb = $generator->create_and_enrol($course, 'student');
        $suspended = $generator->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $colleague = $generator->create_and_enrol($course, 'editingteacher');
        $groupteacher = $generator->create_and_enrol($course, 'editingteacher');
        $loner = $generator->create_and_enrol($course, 'editingteacher');
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $learnera->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $suspended->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $learnerb->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $groupteacher->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $colleague->id]);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $context, true);
        accesslib_clear_all_caches_for_unit_testing();

        // A teacher in group A: only learners of group A, never everyone, never a non-learner.
        $this->setUser($groupteacher);
        $access = new report_access($cm, $context);
        $this->assertFalse($access->canseeall);
        $this->assertSame((int)$groupa->id, $access->groupid);
        $this->assertTrue($access->can_reset_user((int)$learnera->id));
        $this->assertFalse($access->can_reset_user((int)$learnerb->id));
        $this->assertFalse($access->can_reset_user((int)$suspended->id));
        $this->assertFalse($access->can_reset_user((int)$colleague->id));
        $this->assertFalse($access->can_reset_all());

        // A teacher in no group: nothing.
        $this->setUser($loner);
        $access = new report_access($cm, $context);
        $this->assertTrue($access->nogroup);
        $this->assertFalse($access->can_reset_user((int)$learnera->id));

        // A manager sees every group and may reset everyone.
        $this->setAdminUser();
        $access = new report_access($cm, $context);
        $this->assertTrue($access->canseeall);
        $this->assertTrue($access->can_reset_user((int)$learnerb->id));
        $this->assertTrue($access->can_reset_all());

        // Without resetprogress, nothing can be reset.
        assign_capability('mod/trackedvideo:resetprogress', CAP_PROHIBIT, $role, $context, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($groupteacher);
        $access = new report_access($cm, $context);
        $this->assertFalse($access->can_reset_user((int)$learnera->id));
    }
}
