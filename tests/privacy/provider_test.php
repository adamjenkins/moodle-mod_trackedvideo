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

namespace mod_trackedvideo\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_trackedvideo\local\tracker;

/**
 * Tests for the privacy provider.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass */
    private \stdClass $instance;

    /** @var \context_module */
    private \context_module $context;

    /** @var \stdClass[] */
    private array $users;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1800000000);
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->instance->cmid);
        $tv = $DB->get_record('trackedvideo', ['id' => $this->instance->id]);
        $cm = get_fast_modinfo($this->course->id)->get_cm($this->instance->cmid);
        $this->users = [];
        foreach ([1, 2] as $i) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $session = tracker::start_session($tv, (int)$user->id);
            $clock->bump(15);
            tracker::heartbeat($tv, $cm, (int)$user->id, $session->token, 1);
            $this->users[$i] = $user;
        }
    }

    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_trackedvideo'));
        $tables = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('trackedvideo_progress', $tables);
        $this->assertContains('trackedvideo_session', $tables);
    }

    public function test_contexts_and_users(): void {
        $contexts = provider::get_contexts_for_userid((int)$this->users[1]->id)->get_contextids();
        $this->assertSame([(int)$this->context->id], array_map('intval', array_values($contexts)));

        $userlist = new userlist($this->context, 'mod_trackedvideo');
        provider::get_users_in_context($userlist);
        $ids = array_map('intval', $userlist->get_userids());
        sort($ids);
        $this->assertSame([(int)$this->users[1]->id, (int)$this->users[2]->id], $ids);
    }

    public function test_export(): void {
        \core\di::get(\moodle_database::class)->execute(
            'UPDATE {trackedvideo_progress} SET timefullywatched = 1799999999, gradefloor = 40'
        );
        $this->export_context_data_for_user((int)$this->users[1]->id, $this->context, 'mod_trackedvideo');
        $data = writer::with_context($this->context)->get_data([]);
        $this->assertSame(15, $data->viewingtime->totalseconds);
        $this->assertSame(40, $data->viewingtime->gradefloor);
        $this->assertNotEmpty($data->viewingtime->timefullywatched);
        $this->assertCount(1, $data->sessions);
        $this->assertSame(1, $data->sessions[0]->revision);
        $this->assertObjectNotHasProperty('token', $data->sessions[0]);
    }

    public function test_delete_for_user_and_users(): void {
        global $DB;
        $u1 = (int)$this->users[1]->id;
        $u2 = (int)$this->users[2]->id;
        provider::delete_data_for_user(new approved_contextlist($this->users[1], 'mod_trackedvideo', [$this->context->id]));
        foreach (['trackedvideo_progress', 'trackedvideo_session'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['userid' => $u1]));
            $this->assertTrue($DB->record_exists($table, ['userid' => $u2]));
        }
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_trackedvideo', [$u2]));
        $this->assertFalse($DB->record_exists('trackedvideo_progress', ['userid' => $u2]));
    }

    public function test_delete_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records('trackedvideo_progress', ['trackedvideoid' => $this->instance->id]));
        $this->assertSame(0, $DB->count_records('trackedvideo_session', ['trackedvideoid' => $this->instance->id]));
    }
}
