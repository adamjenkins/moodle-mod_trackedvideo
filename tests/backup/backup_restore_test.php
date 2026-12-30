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

namespace mod_trackedvideo\backup;

use backup;
use backup_controller;
use mod_trackedvideo\local\tracker;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/trackedvideo/backup/moodle2/backup_trackedvideo_activity_task.class.php');
require_once($CFG->dirroot . '/mod/trackedvideo/backup/moodle2/restore_trackedvideo_activity_task.class.php');

/**
 * Backup and restore of a tracked video: settings always, learners' time only with user data.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_trackedvideo_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_trackedvideo_activity_structure_step::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Back up a course in MODE_GENERAL and extract the file for restore.
     *
     * @param \stdClass $course
     * @param bool $users Include user data.
     * @return string Backup id.
     */
    private function backup_course(\stdClass $course, bool $users): string {
        global $CFG, $USER;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $path = $CFG->tempdir . DIRECTORY_SEPARATOR . 'backup' . DIRECTORY_SEPARATOR . $backupid;
        get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($file, $path);
        return $backupid;
    }

    /**
     * Restore a backup into an existing course.
     *
     * @param string $backupid
     * @param \stdClass $course Target course.
     * @param bool $users Restore user data.
     */
    private function restore_into(string $backupid, \stdClass $course, bool $users): void {
        global $USER;
        $rc = new restore_controller(
            $backupid,
            $course->id,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_EXISTING_ADDING
        );
        $rc->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Source course with one tracked video and a learner who met its requirement.
     *
     * @return array [course, instance record, student]
     */
    private function make_source(): array {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '', 'enablecompletion' => 1]);
        $instance = $generator->create_module('trackedvideo', [
            'course' => $course->id,
            'name' => 'Week 3 lecture',
            'durationminutes' => 50,
            'requiredminutes' => 1,
            'showprogress' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionrequiredtime' => 1,
        ]);
        $student = $generator->create_and_enrol($course, 'student');
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $session = tracker::start_session($tv, (int)$student->id);
        for ($seq = 1; $seq <= 5; $seq++) {
            $clock->bump(15);
            tracker::heartbeat($tv, $cm, (int)$student->id, $session->token, $seq);
        }
        return [$course, $tv, $student];
    }

    public function test_restore_with_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $tv, $student] = $this->make_source();
        $DB->set_field('trackedvideo', 'revision', 3, ['id' => $tv->id]);
        $DB->execute('UPDATE {trackedvideo_progress} SET timefullywatched = 1799999999, gradefloor = 40');
        $target = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->restore_into($this->backup_course($course, true), $target, true);

        $restored = $DB->get_record('trackedvideo', ['course' => $target->id], '*', MUST_EXIST);
        foreach (['name', 'embedcode', 'durationseconds', 'requiredseconds', 'showprogress', 'completionrequiredtime'] as $field) {
            $this->assertSame((string)$tv->$field, (string)$restored->$field, $field);
        }
        $progress = $DB->get_record('trackedvideo_progress', ['trackedvideoid' => $restored->id], '*', MUST_EXIST);
        $this->assertSame((int)$student->id, (int)$progress->userid);
        $this->assertSame(75, (int)$progress->totalseconds);
        $this->assertNotEmpty($progress->timereached);
        $this->assertSame(3, (int)$restored->revision);
        $this->assertSame(1799999999, (int)$progress->timefullywatched);
        $this->assertSame(40, (int)$progress->gradefloor);
        $this->assertSame(0, $DB->count_records('trackedvideo_session', ['trackedvideoid' => $restored->id]));
    }

    public function test_restore_without_user_data_starts_from_zero(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->make_source();
        $target = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->restore_into($this->backup_course($course, false), $target, false);
        $restored = $DB->get_record('trackedvideo', ['course' => $target->id], '*', MUST_EXIST);
        $this->assertSame(60, (int)$restored->requiredseconds);
        $this->assertSame(0, $DB->count_records('trackedvideo_progress', ['trackedvideoid' => $restored->id]));
    }
}
