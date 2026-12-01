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

namespace mod_trackedvideo;

use mod_trackedvideo\local\tracker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/trackedvideo/lib.php');

/**
 * Tests for lib.php: settings, course reset, deletion and completion rule descriptions.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('trackedvideo_settings_from_form')]
#[\PHPUnit\Framework\Attributes\CoversFunction('trackedvideo_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('trackedvideo_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('trackedvideo_get_coursemodule_info')]
final class lib_test extends \advanced_testcase {
    public function test_required_time_defaults_to_duration(): void {
        $record = trackedvideo_settings_from_form((object)['durationminutes' => 45, 'requiredminutes' => '']);
        $this->assertSame(2700, $record->requiredseconds);
        $record = trackedvideo_settings_from_form((object)['durationminutes' => 45, 'requiredminutes' => 30]);
        $this->assertSame(1800, $record->requiredseconds);
        $this->assertSame(2700, $record->durationseconds);
        $this->assertSame(0, $record->showprogress);
    }

    /**
     * A course with a tracked video and one learner with time.
     *
     * @return array [course, instance record, cm_info, student]
     */
    private function make_course_with_time(): array {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $session = tracker::start_session($tv, (int)$student->id);
        $clock->bump(15);
        tracker::heartbeat($tv, $cm, (int)$student->id, $session->token, 1);
        return [$course, $tv, $cm, $student];
    }

    public function test_course_reset_deletes_viewing_time(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $tv] = $this->make_course_with_time();
        $status = trackedvideo_reset_userdata((object)['courseid' => $course->id, 'reset_trackedvideo_progress' => 1]);
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);
        $this->assertSame(0, $DB->count_records('trackedvideo_progress', ['trackedvideoid' => $tv->id]));
        $this->assertSame(0, $DB->count_records('trackedvideo_session', ['trackedvideoid' => $tv->id]));
        $this->assertTrue($DB->record_exists('trackedvideo', ['id' => $tv->id]));
    }

    public function test_course_reset_without_the_option_keeps_time(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $tv] = $this->make_course_with_time();
        $this->assertSame([], trackedvideo_reset_userdata((object)['courseid' => $course->id]));
        $this->assertSame(1, $DB->count_records('trackedvideo_progress', ['trackedvideoid' => $tv->id]));
    }

    public function test_delete_instance_removes_viewing_data(): void {
        global $DB;
        $this->resetAfterTest();
        [, $tv] = $this->make_course_with_time();
        $this->assertTrue(trackedvideo_delete_instance($tv->id));
        $this->assertSame(0, $DB->count_records('trackedvideo_progress', ['trackedvideoid' => $tv->id]));
        $this->assertSame(0, $DB->count_records('trackedvideo_session', ['trackedvideoid' => $tv->id]));
        $this->assertFalse(trackedvideo_delete_instance($tv->id));
    }

    public function test_completion_rule_in_modinfo(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionrequiredtime' => 1,
        ]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $this->assertEquals(1, $cm->customdata['customcompletionrules']['completionrequiredtime']);
        $this->assertSame(
            [get_string('completionrequiredtime', 'mod_trackedvideo')],
            mod_trackedvideo_get_completion_active_rule_descriptions($cm)
        );
    }
}
