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

namespace mod_trackedvideo\output;

use mod_trackedvideo\local\tracker;

/**
 * Renders the activity page, the preview template and the report table.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(view_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_table::class)]
final class output_test extends \advanced_testcase {
    public function test_view_page_renders_progress(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        set_config('allowedhosts', 'www.youtube-nocookie.com', 'mod_trackedvideo');
        $clock = $this->mock_clock_with_frozen(1800000000);
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $session = tracker::start_session($tv, (int)$student->id);
        for ($seq = 1; $seq <= 41; $seq++) {
            $clock->bump(15);
            tracker::heartbeat($tv, $cm, (int)$student->id, $session->token, $seq);
        }
        $this->setUser($student);
        $PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, true));
        $this->assertStringContainsString('Viewing time: 10 of 45 minutes', $html);
        $this->assertStringContainsString('Incomplete', $html);
        // A YouTube player asks for its player API, for the page's origin, so the page can read playback.
        $this->assertStringContainsString(
            'data-provider="youtube" src="https://www.youtube-nocookie.com/embed/abc123?enablejsapi=1&amp;origin=',
            $html
        );
        $this->assertStringContainsString('title="Lecture recording"', $html);
        $this->assertStringContainsString('Watched: 0% of the video', $html);
        $this->assertStringContainsString(get_string('trackingnoticeplayback', 'mod_trackedvideo'), $html);
        $this->assertStringNotContainsString(get_string('trackingnotice', 'mod_trackedvideo'), $html);
        $this->assertStringNotContainsString('[[', $html);

        $preview = $PAGE->get_renderer('core')->render_from_template('mod_trackedvideo/preview', [
            'hasplayer' => false,
            'error' => 'Nope',
            'discarded' => true,
            'discardedcount' => 2,
        ]);
        $this->assertStringContainsString('Nope', $preview);
        $this->assertStringNotContainsString('[[', $preview);
    }

    public function test_staff_see_a_not_tracked_note_and_hidden_progress_has_no_announcement(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id, 'showprogress' => 0]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->assertFalse(\mod_trackedvideo\local\tracker::is_trackable(\context_module::instance($cm->id)));
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, false));
        $this->assertStringContainsString(get_string('nottracked', 'mod_trackedvideo'), $html);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertTrue(\mod_trackedvideo\local\tracker::is_trackable(\context_module::instance($cm->id)));
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, true));
        $this->assertStringNotContainsString('data-region="announce"', $html);
        $this->assertStringNotContainsString('data-region="progress"', $html);
        $this->assertStringContainsString(get_string('trackingnoticeplayback', 'mod_trackedvideo'), $html);
        $this->assertStringContainsString(get_string('countnote_playing', 'mod_trackedvideo'), $html);
    }

    public function test_no_video_messages(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        set_config('allowedhosts', 'player.vimeo.com', 'mod_trackedvideo');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);
        $this->assertFalse(\mod_trackedvideo\local\tracker::has_player($tv));

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, true));
        $this->assertStringContainsString(get_string('noplayerlearner', 'mod_trackedvideo'), $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('Viewing time: 0 of 45 minutes', $html);
        $this->assertStringNotContainsString(get_string('trackingnotice', 'mod_trackedvideo'), $html);
        $this->assertStringNotContainsString('<iframe', $html);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, false));
        $this->assertStringContainsString('www.youtube-nocookie.com are not allowed', $html);
        $this->assertStringContainsString('not being counted until the video can be shown again', $html);
    }

    public function test_guest_sees_no_progress(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);
        $html = $PAGE->get_renderer('core')->render(new view_page($tv, $cm, false));
        $this->assertStringNotContainsString('Viewing time', $html);
    }

    public function test_report_lists_learners_with_zero_time_and_filters(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1800000000);
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', [
            'course' => $course->id,
            'requiredminutes' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionrequiredtime' => 1,
        ]);
        $generator = $this->getDataGenerator();
        $watcher = $generator->create_and_enrol($course, 'student', ['firstname' => 'Wanda', 'lastname' => 'Watcher']);
        $generator->create_and_enrol($course, 'student', ['firstname' => 'Zed', 'lastname' => 'Zero']);
        $generator->create_and_enrol($course, 'editingteacher', ['firstname' => 'Tess', 'lastname' => 'Teacher']);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $session = tracker::start_session($tv, (int)$watcher->id);
        for ($seq = 1; $seq <= 6; $seq++) {
            $clock->bump(15);
            tracker::heartbeat($tv, $cm, (int)$watcher->id, $session->token, $seq);
        }
        $this->setAdminUser();
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $PAGE->set_context(\context_module::instance($cm->id));
        $url = new \moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);

        $render = function (string $filter) use ($tv, $cm, $url): string {
            $table = new report_table($tv, $cm, 0, $filter, $url);
            ob_start();
            $table->out(50, false);
            return ob_get_clean();
        };
        $all = $render(report_table::FILTER_ALL);
        $this->assertStringContainsString('Wanda Watcher', $all);
        $this->assertStringContainsString('Zed Zero', $all);
        $this->assertStringNotContainsString('Tess Teacher', $all);
        $this->assertStringContainsString('1.5', $all);
        $this->assertStringNotContainsString('[[', $all);

        $complete = $render(report_table::FILTER_COMPLETE);
        $this->assertStringContainsString('Wanda Watcher', $complete);
        $this->assertStringNotContainsString('Zed Zero', $complete);

        $incomplete = $render(report_table::FILTER_INCOMPLETE);
        $this->assertStringNotContainsString('Wanda Watcher', $incomplete);
        $this->assertStringContainsString('Zed Zero', $incomplete);

        // Download: names cannot run as spreadsheet formulas.
        $DB->set_field('user', 'firstname', '=HYPERLINK("x")', ['id' => $watcher->id]);
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, $url);
        // Starting a CSV download prints the byte order mark: keep it out of the test output.
        ob_start();
        $level = ob_get_level();
        $table->is_downloading('csv', 'report');
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        ob_end_clean();
        $this->assertSame("'=HYPERLINK(\"x\") Watcher", $table->col_fullname($DB->get_record('user', ['id' => $watcher->id])));

        // A download has no Actions column (out() would end the process here, so the columns are read instead).
        $this->assertNotContains('actions', $table->get_column_names());
    }

    /**
     * Learner surnames in the order the viewing report lists them.
     *
     * @param \stdClass $tv Instance record.
     * @param \cm_info $cm Course module.
     * @param string $column Column to sort by.
     * @param int $direction SORT_ASC or SORT_DESC.
     * @return string[]
     */
    private function report_order(\stdClass $tv, \cm_info $cm, string $column, int $direction): array {
        $url = new \moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, $url);
        $table->set_sortdata([['sortby' => $column, 'sortorder' => $direction]]);
        $table->setup();
        $table->query_db(30, false);
        return array_values(array_map(fn($row) => $row->lastname, $table->rawdata));
    }

    /**
     * The report sorts by completion status, full views and the notes in the Check column.
     */
    public function test_report_sorts_by_status_full_views_and_check(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowedhosts', 'www.youtube-nocookie.com', 'mod_trackedvideo');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        // Zane's 30 seconds of excess are below the threshold, so the Check column shows nothing for him.
        $progress = [
            'Able' => ['timereached' => 1800000000, 'playedseconds' => 900, 'excessseconds' => 1800],
            'Moss' => ['playedseconds' => 300, 'fallbackseconds' => 120],
            'Zane' => ['playedseconds' => 10, 'excessseconds' => 30],
        ];
        foreach ($progress as $lastname => $record) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => $lastname]);
            $DB->insert_record('trackedvideo_progress', $record + ['trackedvideoid' => $tv->id, 'userid' => $user->id]);
        }
        $this->assertSame(['Moss', 'Zane', 'Able'], $this->report_order($tv, $cm, 'status', SORT_ASC));
        $this->assertSame(['Able', 'Moss', 'Zane'], $this->report_order($tv, $cm, 'status', SORT_DESC));
        $this->assertSame(['Zane', 'Moss', 'Able'], $this->report_order($tv, $cm, 'fullviews', SORT_ASC));
        $this->assertSame(['Able', 'Moss', 'Zane'], $this->report_order($tv, $cm, 'fullviews', SORT_DESC));
    }

    /**
     * The report sorts by the longest time the Check column notes.
     */
    public function test_report_sorts_by_check_notes(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowedhosts', 'www.youtube-nocookie.com', 'mod_trackedvideo');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('trackedvideo', ['course' => $course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id]);
        $cm = get_fast_modinfo($course->id)->get_cm($instance->cmid);
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Never']);
        $progress = [
            'Able' => ['excessseconds' => 1800, 'fallbackseconds' => 70],
            'Moss' => ['unverifiedseconds' => 90],
            'Pine' => ['excessseconds' => 59],
            'Zane' => ['excessseconds' => 60, 'fallbackseconds' => 120],
        ];
        foreach ($progress as $lastname => $record) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => $lastname]);
            $DB->insert_record('trackedvideo_progress', $record + ['trackedvideoid' => $tv->id, 'userid' => $user->id]);
        }
        // Never opened it and under a minute are both blank, in name order.
        $this->assertSame(
            ['Never', 'Pine', 'Moss', 'Zane', 'Able'],
            $this->report_order($tv, $cm, 'checknotes', SORT_ASC)
        );
        $this->assertSame(
            ['Able', 'Zane', 'Moss', 'Never', 'Pine'],
            $this->report_order($tv, $cm, 'checknotes', SORT_DESC)
        );
    }
}
