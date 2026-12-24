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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use mod_trackedvideo\output\report_table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/trackedvideo/lib.php');

/**
 * Tests for playback tracking: ranges, the page-time allowance, the watched-percentage rule and the grade.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(playback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gradesteps::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tracker::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_trackedvideo\completion\custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_trackedvideo\privacy\provider::class)]
final class playback_test extends \advanced_testcase {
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
        set_config('allowedhosts', "www.youtube-nocookie.com\nplayer.vimeo.com\n*.panopto.com", 'mod_trackedvideo');
        $this->clock = $this->mock_clock_with_frozen(1800000000);
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'summary' => '']);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Create an activity (the generator's YouTube video unless the record says otherwise).
     *
     * @param array $record Form fields.
     * @return array [instance record, cm_info]
     */
    private function make_activity(array $record = []): array {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('trackedvideo', $record + ['course' => $this->course->id]);
        $tv = $DB->get_record('trackedvideo', ['id' => $instance->id], '*', MUST_EXIST);
        $cm = get_fast_modinfo($this->course->id)->get_cm($instance->cmid);
        return [$tv, $cm];
    }

    /**
     * Wait and send one heartbeat with ranges.
     *
     * @param \stdClass $tv Instance record.
     * @param \cm_info $cm Course module.
     * @param \stdClass $session Session record.
     * @param int $seq Sequence number.
     * @param int $wait Seconds to wait first.
     * @param array $ranges [start, end] pairs.
     * @param int $duration Reported length.
     * @return array
     */
    private function beat(
        \stdClass $tv,
        \cm_info $cm,
        \stdClass $session,
        int $seq,
        int $wait,
        array $ranges,
        int $duration = 0
    ): array {
        $this->clock->bump($wait);
        $ranges = array_map(fn($r) => ['start' => $r[0], 'end' => $r[1]], $ranges);
        return tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, $seq, $ranges, $duration);
    }

    /**
     * The student's progress record.
     *
     * @param \stdClass $tv Instance record.
     * @return \stdClass
     */
    private function progress(\stdClass $tv): \stdClass {
        global $DB;
        return $DB->get_record(
            'trackedvideo_progress',
            ['trackedvideoid' => $tv->id, 'userid' => $this->student->id],
            '*',
            MUST_EXIST
        );
    }

    public function test_ranges_are_clamped_sorted_and_merged(): void {
        $ranges = [
            ['start' => 50, 'end' => 70], ['start' => -5, 'end' => 10], ['start' => 5, 'end' => 20],
            ['start' => 90, 'end' => 500], ['start' => 30, 'end' => 30], (object)['start' => 69, 'end' => 75],
        ];
        $this->assertSame([[0, 20], [50, 75], [90, 100]], playback::normalise($ranges, 100));
    }

    public function test_bitmap_counts_each_second_once_and_reports_excess(): void {
        $first = playback::apply('', [[0, 10], [20, 30]], 100);
        $this->assertSame(20, $first['accepted']);
        $this->assertSame(0, $first['excess']);
        // Replaying 5-15 marks only 10-15 as new; the budget cuts the second range.
        $second = playback::apply($first['map'], [[5, 15], [100, 200]], 12);
        $this->assertSame(12, $second['accepted']);
        $this->assertSame(98, $second['excess']);
        $this->assertSame([[0, 15], [20, 30], [100, 102]], playback::ranges($second['map']));
        $this->assertSame(27, playback::count($second['map'], 1000));
        $this->assertSame(25, playback::count($second['map'], 100));
        $this->assertSame(3, playback::count($second['map'], 3));
        $this->assertSame(0, playback::count('not base64!', 100));
    }

    public function test_length_percent_budget_and_provider(): void {
        $this->assertSame(2700, playback::length((object)['durationseconds' => 2700, 'playerseconds' => 0]));
        $this->assertSame(2671, playback::length((object)['durationseconds' => 2700, 'playerseconds' => 2671]));
        // A player length far from the teacher's is not used.
        $this->assertSame(2700, playback::length((object)['durationseconds' => 2700, 'playerseconds' => 30]));
        $this->assertSame(30, playback::length((object)['durationseconds' => 0, 'playerseconds' => 30]));
        $this->assertSame(0, playback::percent(10, 0));
        $this->assertSame(33, playback::percent(99, 300));
        $this->assertSame(100, playback::percent(98, 100));
        $this->assertSame(97, playback::percent(97, 100));
        $this->assertSame(35, playback::budget(15));
        $this->assertSame(5, playback::budget(-3));

        $this->assertSame('youtube', playback::provider('https://www.youtube-nocookie.com/embed/abc123?si=x'));
        $this->assertSame('youtube', playback::provider('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame('vimeo', playback::provider('https://player.vimeo.com/video/123?h=abc'));
        $this->assertSame('', playback::provider('https://www.youtube.com/watch?v=abc123'));
        $this->assertSame('', playback::provider('https://example.panopto.com/Panopto/Pages/Embed.aspx?id=1'));
        $this->assertSame('', playback::provider('https://player.vimeo.com.evil.example/video/1'));
    }

    public function test_youtube_player_address_asks_for_the_api(): void {
        global $CFG;
        $src = embed::player_src('https://www.youtube-nocookie.com/embed/abc123?si=x', playback::PROVIDER_YOUTUBE);
        $origin = parse_url($CFG->wwwroot, PHP_URL_SCHEME) . '://' . parse_url($CFG->wwwroot, PHP_URL_HOST);
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/abc123?si=x&enablejsapi=1&origin=', $src);
        $this->assertStringContainsString(rawurlencode($origin), $src);
        $vimeo = 'https://player.vimeo.com/video/1?h=abc';
        $this->assertSame($vimeo, embed::player_src($vimeo, playback::PROVIDER_VIMEO));
    }

    public function test_playback_is_credited_once_and_never_beyond_the_time_on_the_page(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);

        $result = $this->beat($tv, $cm, $session, 1, 15, [[0, 15]], 2690);
        $this->assertSame(15, $result['progress']->watchedseconds);
        $this->assertSame(0, $result['progress']->excessseconds);
        $this->assertTrue($result['progress']->tracksplayback);
        // The player's exact length, within a minute of the teacher's 45 minutes, is stored and used.
        $this->assertSame(2690, (int)$this->get_tv($tv)->playerseconds);

        // Replaying the same part adds no watched seconds but counts as playback.
        $result = $this->beat($tv, $cm, $session, 2, 15, [[0, 15]]);
        $this->assertSame(15, $result['progress']->watchedseconds);
        $this->assertSame(30, $result['progress']->playedseconds);

        // A duplicate sequence number credits nothing.
        $result = $this->beat($tv, $cm, $session, 2, 15, [[100, 115]]);
        $this->assertSame(tracker::STATUS_DUPLICATE, $result['status']);
        $this->assertSame(15, (int)$this->progress($tv)->watchedseconds);
    }

    public function test_more_playback_than_page_time_is_not_credited_and_is_flagged(): void {
        global $PAGE;
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);

        // Ten seconds on the page, half an hour of playback claimed.
        $result = $this->beat($tv, $cm, $session, 1, 10, [[0, 1800]]);
        $this->assertSame(10, $result['progress']->totalseconds);
        $this->assertSame(playback::budget(10), $result['progress']->watchedseconds);
        $this->assertSame(1800 - playback::budget(10), $result['progress']->excessseconds);

        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, new \moodle_url('/mod/trackedvideo/report.php'));
        $this->assertContains('checknotes', $table->get_column_names());
        $this->assertContains('watchedseconds', $table->get_column_names());
        $row = (object)['excessseconds' => 1775, 'watchedseconds' => 25, 'totalseconds' => 10];
        $this->assertSame(get_string('checkexcess', 'mod_trackedvideo', '29.6'), $table->col_checknotes($row));
        $this->assertSame('0', $table->col_watchedseconds($row));

        $quiet = (object)['excessseconds' => 30, 'watchedseconds' => 25, 'totalseconds' => 10];
        $this->assertSame('', $table->col_checknotes($quiet));
        // Page time is no longer flagged by itself: only time counted in place of playback is.
        $silent = (object)['excessseconds' => 0, 'watchedseconds' => 0, 'totalseconds' => 600];
        $this->assertSame('', $table->col_checknotes($silent));
        $fallback = (object)['excessseconds' => 0, 'watchedseconds' => 0, 'fallbackseconds' => 270, 'totalseconds' => 270];
        $this->assertSame(get_string('checkfallback', 'mod_trackedvideo', '4.5'), $table->col_checknotes($fallback));
        $unverified = (object)['excessseconds' => 0, 'watchedseconds' => 0, 'unverifiedseconds' => 90, 'totalseconds' => 0];
        $this->assertSame(get_string('checkunverified', 'mod_trackedvideo', '1.5'), $table->col_checknotes($unverified));
    }

    public function test_page_time_stands_in_when_the_player_cannot_report(): void {
        set_config('pagefallback', 1, 'mod_trackedvideo');
        [$tv, $cm] = $this->make_activity([
            'durationminutes' => 10,
            'requiredminutes' => 2,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionwatchpercent' => 50,
            'grade' => 10,
        ]);
        $userid = (int)$this->student->id;
        $session = tracker::start_session($tv, $userid);
        // The player's script is blocked: every heartbeat's 15 counted seconds are fallback.
        $result = [];
        for ($seq = 1; $seq <= 20; $seq++) {
            $this->clock->bump(15);
            $result = tracker::heartbeat($tv, $cm, $userid, $session->token, $seq, [], 0, -1, 15, 15);
        }
        $progress = $result['progress'];
        $this->assertSame(300, $progress->totalseconds);
        $this->assertSame(0, $progress->watchedseconds);
        $this->assertSame(300, $progress->fallbackseconds);
        // Five minutes of a ten-minute video: half, from the fallback.
        $this->assertSame(50, $progress->watchedpercent);
        $this->assertTrue($progress->watchmet);
        $this->assertSame(50, tracker::grade_percent($tv, $this->progress($tv)));

        // The fallback cannot claim more than was counted.
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 21, [], 0, -1, 10, 40);
        $this->assertSame(310, $result['progress']->fallbackseconds);
        // A heartbeat with playback shows the player works: no fallback with it, and the played seconds add up.
        $this->clock->bump(15);
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 22, [['start' => 0, 'end' => 15]], 0, -1, 15, 15);
        $this->assertSame(310, $result['progress']->fallbackseconds);
        $this->assertSame(15, $result['progress']->watchedseconds);
        $this->assertSame(54, $result['progress']->watchedpercent);
    }

    public function test_without_the_fallback_time_the_player_could_not_report_counts_for_nothing(): void {
        // Off by default: page time alone never completes a YouTube or Vimeo activity.
        [$tv, $cm] = $this->make_activity([
            'durationminutes' => 1,
            'requiredminutes' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionwatchpercent' => 10,
        ]);
        $userid = (int)$this->student->id;
        $session = tracker::start_session($tv, $userid);
        $result = [];
        for ($seq = 1; $seq <= 4; $seq++) {
            $this->clock->bump(15);
            $result = tracker::heartbeat($tv, $cm, $userid, $session->token, $seq, [], 0, -1, 15, 15);
            $this->assertSame(0, $result['credited']);
        }
        $this->assertSame(0, $result['progress']->totalseconds);
        $this->assertSame(0, $result['progress']->fallbackseconds);
        $this->assertSame(0, $result['progress']->watchedpercent);
        $this->assertFalse($result['progress']->complete);
        // Recorded for the report's Check column, not credited.
        $this->assertSame(60, $result['progress']->unverifiedseconds);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
    }

    public function test_watch_rule_completes_and_the_grade_follows_the_share_watched(): void {
        [$tv, $cm] = $this->make_activity([
            'durationminutes' => 1,
            'requiredminutes' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionwatchpercent' => 50,
            'grade' => 10,
        ]);
        $this->assertSame(50, (int)$tv->completionwatchpercent);
        $session = tracker::start_session($tv, (int)$this->student->id);

        $this->beat($tv, $cm, $session, 1, 15, [[0, 15]]);
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
        $this->assertEqualsWithDelta(2.5, $this->grade($tv), 0.001);

        $result = $this->beat($tv, $cm, $session, 2, 15, [[15, 30]]);
        $this->assertSame(50, $result['progress']->watchedpercent);
        $this->assertTrue($result['progress']->watchmet);
        $this->assertTrue($result['progress']->complete);
        $this->assertNotEmpty($this->progress($tv)->timewatched);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
        $this->assertEqualsWithDelta(5.0, $this->grade($tv), 0.001);

        // Reset removes the grade with the progress.
        tracker::reset($tv, $cm, (int)$this->student->id);
        $this->assertNull($this->grade($tv));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion_state($cm));
    }

    public function test_other_hosts_keep_page_time_and_grade_on_it(): void {
        [$tv, $cm] = $this->make_activity([
            'embedcode' => '<iframe src="https://example.panopto.com/Panopto/Pages/Embed.aspx?id=1"></iframe>',
            'requiredminutes' => 1,
            'grade' => 10,
        ]);
        $this->assertFalse(playback::tracks_playback($tv));
        $session = tracker::start_session($tv, (int)$this->student->id);
        $result = $this->beat($tv, $cm, $session, 1, 15, [[0, 15]], 60);
        $this->assertSame(0, $result['progress']->watchedseconds);
        $this->assertFalse($result['progress']->tracksplayback);
        $this->assertSame(0, (int)$this->get_tv($tv)->playerseconds);
        $this->assertSame(15, $result['progress']->totalseconds);
        $this->assertEqualsWithDelta(2.5, $this->grade($tv), 0.001);
    }

    public function test_grade_steps_give_a_share_of_the_grade_for_minutes_watched(): void {
        // No duration is needed: the steps count minutes, not a share of the video.
        [$tv, $cm] = $this->make_activity([
            'durationminutes' => 0,
            'requiredminutes' => 10,
            'grade' => 20,
            'grademethod' => gradesteps::METHOD_STEPS,
            'gradesteps' => '[[120,50],[60,25]]',
        ]);
        $this->assertSame('[[60,25],[120,50]]', $tv->gradesteps);
        $session = tracker::start_session($tv, (int)$this->student->id);
        // The player reports the length (there is no teacher's duration to check it against).
        $this->beat($tv, $cm, $session, 1, 30, [[0, 30]], 600);
        $this->assertEqualsWithDelta(0.0, $this->grade($tv), 0.001);
        $this->beat($tv, $cm, $session, 2, 30, [[30, 60]]);
        $this->assertEqualsWithDelta(5.0, $this->grade($tv), 0.001);
        // Watching the same minute again adds nothing.
        $this->beat($tv, $cm, $session, 3, 60, [[0, 60]]);
        $this->assertEqualsWithDelta(5.0, $this->grade($tv), 0.001);
        $this->beat($tv, $cm, $session, 4, 60, [[60, 120]]);
        $this->assertEqualsWithDelta(10.0, $this->grade($tv), 0.001);

        // A new maximum grade: the grades are worked out again.
        $this->assertTrue(trackedvideo_rescale_activity_grades($this->course, $cm, 0, 20, 0, 20));
        global $DB;
        $DB->set_field('trackedvideo', 'grade', 40, ['id' => $tv->id]);
        $tv = $this->get_tv($tv);
        $tv->cmidnumber = '';
        trackedvideo_grade_item_update($tv);
        $this->assertTrue(trackedvideo_rescale_activity_grades($this->course, $cm, 0, 20, 0, 40));
        $this->assertEqualsWithDelta(20.0, $this->grade($tv), 0.001);
    }

    public function test_grade_steps_count_page_time_for_other_hosts(): void {
        [$tv, $cm] = $this->make_activity([
            'embedcode' => '<iframe src="https://example.panopto.com/Panopto/Pages/Embed.aspx?id=1"></iframe>',
            'requiredminutes' => 10,
            'grade' => 10,
            'grademethod' => gradesteps::METHOD_STEPS,
            'gradesteps' => '[[60,30]]',
        ]);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $session, 1, 60, []);
        $this->assertEqualsWithDelta(3.0, $this->grade($tv), 0.001);
    }

    public function test_a_claim_past_the_end_of_the_video_counts_in_full_as_excess(): void {
        // A one-minute video; ten seconds on the page, twenty minutes claimed.
        [$tv, $cm] = $this->make_activity(['durationminutes' => 1, 'requiredminutes' => 1]);
        $session = tracker::start_session($tv, (int)$this->student->id);
        $result = $this->beat($tv, $cm, $session, 1, 10, [[0, 1200]]);
        $this->assertSame(playback::budget(10), $result['progress']->watchedseconds);
        $this->assertSame(1200 - playback::budget(10), $result['progress']->excessseconds);

        // Only past the end: nothing credited, all of it counted.
        $result = $this->beat($tv, $cm, $session, 2, 10, [[100, 160]]);
        $this->assertSame(playback::budget(10), $result['progress']->watchedseconds);
        $this->assertSame(1200 - playback::budget(10) + 60, $result['progress']->excessseconds);
    }

    public function test_playback_is_limited_by_the_seconds_the_page_counted(): void {
        [$tv, $cm] = $this->make_activity();
        $userid = (int)$this->student->id;
        $session = tracker::start_session($tv, $userid);
        $this->clock->bump(15);
        // Hidden through the whole heartbeat: only the tolerance is credited, the rest is excess.
        $result = tracker::heartbeat($tv, $cm, $userid, $session->token, 1, [['start' => 0, 'end' => 30]], 0, -1, 0);
        $this->assertSame(playback::budget(0), $result['progress']->watchedseconds);
        $this->assertSame(30 - playback::budget(0), $result['progress']->excessseconds);
    }

    public function test_watched_seconds_are_exported(): void {
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $session, 1, 15, [[0, 15]]);
        $context = \context_module::instance($cm->id);
        \mod_trackedvideo\privacy\provider::export_user_data(
            new approved_contextlist($this->student, 'mod_trackedvideo', [$context->id])
        );
        $data = writer::with_context($context)->get_data([]);
        $this->assertSame(['0-15'], $data->viewingtime->watchedranges);
        $this->assertSame(15, $data->viewingtime->watchedseconds);
        $this->assertSame(0, $data->viewingtime->excessseconds);
    }

    public function test_resume_from_the_last_position(): void {
        global $PAGE;
        [$tv, $cm] = $this->make_activity();
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->clock->bump(15);
        tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 1, [['start' => 0, 'end' => 15]], 0, 754);
        $this->assertSame(754, (int)$this->progress($tv)->lastposition);

        $this->setUser($this->student);
        $PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);
        $html = $PAGE->get_renderer('core')->render(new \mod_trackedvideo\output\view_page($tv, $cm, true));
        $pattern = '~src="https://www\.youtube-nocookie\.com/embed/abc123\?[^"]*&amp;start=754"~';
        $this->assertMatchesRegularExpression($pattern, $html);
        $this->assertStringContainsString(get_string('resumingat', 'mod_trackedvideo', '12:34'), $html);

        // Near the end, or near the start, the video starts from the beginning.
        $this->assertSame(0, playback::resume_position($tv, 2700 - 10));
        $this->assertSame(0, playback::resume_position($tv, 5));
        $this->assertSame(754, playback::resume_position($tv, 754));
        $this->assertSame(
            'https://player.vimeo.com/video/1?h=x#t=754s',
            embed::player_src('https://player.vimeo.com/video/1?h=x', playback::PROVIDER_VIMEO, 754)
        );

        // Switched off: positions are neither used nor recorded.
        set_config(playback::FEATURE_RESUME, 0, 'mod_trackedvideo');
        $this->assertSame(0, playback::resume_position($tv, 754));
        $this->clock->bump(15);
        tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 2, [], 0, 900);
        $this->assertSame(754, (int)$this->progress($tv)->lastposition);
        $html = $PAGE->get_renderer('core')->render(new \mod_trackedvideo\output\view_page($tv, $cm, true));
        $this->assertStringNotContainsString('start=754', $html);
        $this->assertStringNotContainsString('data-region="resumetext"', $html);
    }

    public function test_watched_parts_bar_in_the_report(): void {
        global $PAGE;
        [$tv, $cm] = $this->make_activity(['durationminutes' => 1, 'requiredminutes' => 1]);
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $map = playback::apply('', [[0, 15], [30, 45]], 100)['map'];
        $row = (object)['watchedmap' => $map];

        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, new \moodle_url('/mod/trackedvideo/report.php'));
        $this->assertContains('watchedparts', $table->get_column_names());
        $html = $table->col_watchedparts($row);
        $this->assertStringContainsString('aria-label="Watched parts: 0:00-0:15, 0:30-0:45"', $html);
        $this->assertStringContainsString('style="left: 0.000%; width: 25.000%;"', $html);
        $this->assertStringContainsString('style="left: 50.000%; width: 25.000%;"', $html);
        $none = $table->col_watchedparts((object)['watchedmap' => null]);
        $this->assertStringContainsString(get_string('watchednone', 'mod_trackedvideo'), $none);
        $this->assertSame('1:02:03', playback::format_time(3723));

        set_config(playback::FEATURE_WATCHEDBAR, 0, 'mod_trackedvideo');
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, new \moodle_url('/mod/trackedvideo/report.php'));
        $this->assertNotContains('watchedparts', $table->get_column_names());
        $this->assertContains('watchedseconds', $table->get_column_names());
    }

    public function test_features_are_on_unless_switched_off(): void {
        foreach ([playback::FEATURE_AUTODURATION, playback::FEATURE_RESUME, playback::FEATURE_WATCHEDBAR] as $feature) {
            unset_config($feature, 'mod_trackedvideo');
            $this->assertTrue(playback::enabled($feature));
            set_config($feature, 0, 'mod_trackedvideo');
            $this->assertFalse(playback::enabled($feature));
            set_config($feature, 1, 'mod_trackedvideo');
            $this->assertTrue(playback::enabled($feature));
        }
        // These two are off until switched on.
        foreach ([playback::FEATURE_COUNTVISIBLE, playback::FEATURE_PAGEFALLBACK] as $feature) {
            unset_config($feature, 'mod_trackedvideo');
            $this->assertFalse(playback::enabled($feature));
            set_config($feature, 1, 'mod_trackedvideo');
            $this->assertTrue(playback::enabled($feature));
        }
    }

    public function test_visits_and_viewing_sessions_are_counted(): void {
        [$tv, $cm] = $this->make_activity(['durationminutes' => 60, 'requiredminutes' => 60]);
        $start = tracker::now();
        // A visit without playback is a visit, not a view.
        $first = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $first, 1, 15, []);
        $progress = $this->progress($tv);
        $this->assertSame(1, (int)$progress->visits);
        $this->assertSame(0, (int)$progress->views);
        $this->assertNull($progress->timefirstview);
        $this->assertSame($start, (int)$progress->timelastaccess);

        // Playing, pausing and playing again in the same visit: one viewing session.
        $this->beat($tv, $cm, $first, 2, 15, [[0, 15]]);
        $this->beat($tv, $cm, $first, 3, 15, []);
        $this->beat($tv, $cm, $first, 4, 15, [[15, 30]]);
        $progress = $this->progress($tv);
        $this->assertSame(1, (int)$progress->views);
        $this->assertSame($start + 30, (int)$progress->timefirstview);
        $this->assertSame($start + 60, (int)$progress->timelastview);

        // Playing again after more than half an hour without playback, on the same page: a new viewing session.
        $this->clock->bump(tracker::IDLE_SECONDS);
        $this->beat($tv, $cm, $first, 5, 15, [[30, 45]]);
        $this->assertSame(2, (int)$this->progress($tv)->views);

        // A new visit that plays the same part again: a third viewing session, repeats counted as played.
        $second = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $second, 1, 15, [[0, 15]]);
        $progress = $this->progress($tv);
        $this->assertSame(2, (int)$progress->visits);
        $this->assertSame(3, (int)$progress->views);
        $this->assertSame(60, (int)$progress->playedseconds);
        $this->assertSame(45, (int)$progress->watchedseconds);

        global $PAGE;
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, new \moodle_url('/mod/trackedvideo/report.php'));
        foreach (['visits', 'views', 'playedseconds', 'fullviews'] as $column) {
            $this->assertContains($column, $table->get_column_names());
        }
        $row = (object)['visits' => 2, 'views' => 3, 'playedseconds' => 5400, 'watchedseconds' => 3600];
        $this->assertSame('3', $table->col_views($row));
        $this->assertSame('2', $table->col_repeatviews($row));
        $this->assertSame(format_float(1.5, 2), $table->col_fullviews($row));
        $this->assertSame(format_float(30, 1), $table->col_repeatedseconds($row));
    }

    public function test_what_the_rule_still_needs(): void {
        // 65% of an hour is 39 minutes: 38:59 is not enough, 39:00 is.
        $this->assertSame(1, tracker::watch_remaining(2339, 3600, 65));
        $this->assertSame(0, tracker::watch_remaining(2340, 3600, 65));
        $this->assertSame(64, playback::percent(2339, 3600));
        $this->assertSame(65, playback::percent(2340, 3600));
        $this->assertSame(0, tracker::watch_remaining(0, 3600, 0));
        $this->assertSame(0, tracker::watch_remaining(0, 0, 65));
    }

    public function test_a_changed_threshold_keeps_earlier_completions_and_completes_others(): void {
        [$tv, $cm] = $this->make_activity([
            'durationminutes' => 1,
            'requiredminutes' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionwatchpercent' => 50,
        ]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        // The student plays half (complete at 50%); the other learner a quarter.
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $session, 1, 15, [[0, 15]]);
        $this->beat($tv, $cm, $session, 2, 15, [[15, 30]]);
        $this->assertSame(50, (int)$this->progress($tv)->watchthreshold);
        $othersession = tracker::start_session($tv, (int)$other->id);
        $this->clock->bump(15);
        tracker::heartbeat($tv, $cm, (int)$other->id, $othersession->token, 1, [['start' => 0, 'end' => 15]]);

        // Raised to 80%: the student stays complete, met at 50%.
        $sink = $this->redirectEvents();
        $this->assertSame(0, tracker::change_threshold($tv, $cm, 80));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \mod_trackedvideo\event\threshold_changed);
        $this->assertCount(1, $events);
        $this->assertSame(80, reset($events)->other['newpercent']);
        $sink->close();
        $cm = get_fast_modinfo($this->course->id)->get_cm($cm->id);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state($cm));
        $this->assertSame(50, (int)$this->progress($tv)->watchthreshold);
        global $PAGE;
        $PAGE->set_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
        $table = new report_table($tv, $cm, 0, report_table::FILTER_ALL, new \moodle_url('/mod/trackedvideo/report.php'));
        $row = (object)['completionstate' => COMPLETION_COMPLETE, 'overrideby' => null, 'timewatched' => 1, 'watchthreshold' => 50];
        $this->assertSame(
            get_string('metatthreshold', 'mod_trackedvideo', (object)['status' => get_string('complete', 'mod_trackedvideo'),
                'percent' => 50]),
            $table->col_status($row)
        );

        // Lowered to 25%: the other learner becomes complete without another visit, recorded at 25%.
        $this->assertSame(1, tracker::change_threshold($tv, $cm, 25));
        $cm = get_fast_modinfo($this->course->id)->get_cm($cm->id);
        $completion = new \completion_info($this->course);
        $this->assertSame(COMPLETION_COMPLETE, (int)$completion->get_data($cm, false, (int)$other->id)->completionstate);
        global $DB;
        $this->assertSame(25, (int)$DB->get_field(
            'trackedvideo_progress',
            'watchthreshold',
            ['trackedvideoid' => $tv->id, 'userid' => $other->id]
        ));
        $this->assertSame(25, (int)$DB->get_field('trackedvideo', 'completionwatchpercent', ['id' => $tv->id]));
    }

    public function test_which_parts_were_played(): void {
        // A 150-second video: parts 0-60, 60-120, 120-150.
        $full = playback::apply('', [[0, 150]], 1000)['map'];
        $half = playback::apply('', [[0, 30], [120, 135]], 1000)['map'];
        $bins = playback::heatmap([$full, $half], 150);
        $this->assertCount(3, $bins);
        $this->assertSame([0, 60, 120], array_column($bins, 'start'));
        $this->assertSame([60, 120, 150], array_column($bins, 'end'));
        $this->assertEqualsWithDelta(1.5, $bins[0]['played'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $bins[1]['played'], 0.0001);
        $this->assertEqualsWithDelta(1.5, $bins[2]['played'], 0.0001);
        // A long video gets longer parts, never more than MAX_BINS.
        $this->assertSame(60, playback::bin_seconds(3600));
        $this->assertSame(180, playback::bin_seconds(6 * 3600));
        $this->assertSame([], playback::heatmap([$full], 0));

        [$tv, $cm] = $this->make_activity(['durationminutes' => 2, 'requiredminutes' => 2]);
        $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $session = tracker::start_session($tv, (int)$this->student->id);
        $this->beat($tv, $cm, $session, 1, 15, [[0, 15]]);
        $parts = tracker::played_parts($tv, \context_module::instance($cm->id), 0);
        $this->assertSame(2, $parts['learners']);
        $this->assertSame(1, $parts['viewers']);
        $this->assertEqualsWithDelta(0.25, $parts['bins'][0]['played'], 0.0001);
    }

    /**
     * The instance record as stored now.
     *
     * @param \stdClass $tv Instance record.
     * @return \stdClass
     */
    private function get_tv(\stdClass $tv): \stdClass {
        global $DB;
        return $DB->get_record('trackedvideo', ['id' => $tv->id], '*', MUST_EXIST);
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

    /**
     * The student's grade in the gradebook, or null.
     *
     * @param \stdClass $tv Instance record.
     * @return float|null
     */
    private function grade(\stdClass $tv): ?float {
        $grades = grade_get_grades($this->course->id, 'mod', 'trackedvideo', $tv->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float)$grade;
    }
}
