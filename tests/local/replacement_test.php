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
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/trackedvideo/lib.php');

/**
 * Tests for replacing an activity's video, and for noting when a learner has watched all of a video.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(tracker::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(embed::class)]
final class replacement_test extends \advanced_testcase {
    /** @var string The first video. */
    private const FIRST = 'https://www.youtube-nocookie.com/embed/abc12345678';

    /** @var string The video that replaces it. */
    private const SECOND = 'https://player.vimeo.com/video/76979871';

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
        $this->setAdminUser();
        set_config('allowedhosts', "www.youtube-nocookie.com\nplayer.vimeo.com\n*.panopto.com", 'mod_trackedvideo');
        $this->clock = $this->mock_clock_with_frozen(1800000000);
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'summary' => '']);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * An activity with the first video, one minute long.
     *
     * @param array $record Form fields.
     * @return array [instance record, cm_info]
     */
    private function make_activity(array $record = []): array {
        $instance = $this->getDataGenerator()->create_module('trackedvideo', $record + [
            'course' => $this->course->id,
            'embedcode' => self::FIRST,
            'durationminutes' => 1,
            'requiredminutes' => 30,
        ]);
        return [$this->reload((int)$instance->id), get_fast_modinfo($this->course->id)->get_cm($instance->cmid)];
    }

    /**
     * The instance record as stored now.
     *
     * @param int $id Instance id.
     * @return \stdClass
     */
    private function reload(int $id): \stdClass {
        global $DB;
        return $DB->get_record('trackedvideo', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Save the activity settings with other embed code, as the form does.
     *
     * @param \stdClass $tv Instance record.
     * @param \cm_info $cm Course module.
     * @param string $embedcode New embed code.
     * @param array $changes Other form fields to change.
     * @return \stdClass The instance record afterwards.
     */
    private function save(\stdClass $tv, \cm_info $cm, string $embedcode, array $changes = []): \stdClass {
        trackedvideo_update_instance((object)($changes + [
            'instance' => $tv->id,
            'coursemodule' => $cm->id,
            'name' => $tv->name,
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'embedcode' => $embedcode,
            'durationminutes' => intdiv((int)$tv->durationseconds, MINSECS),
            'requiredminutes' => intdiv((int)$tv->requiredseconds, MINSECS),
            'showprogress' => 1,
            'completionwatchpercent' => (int)$tv->completionwatchpercent,
            'grade' => (int)$tv->grade,
        ]));
        return $this->reload((int)$tv->id);
    }

    /**
     * Play the video from one second to another in real time, on a page opened now.
     *
     * @param \stdClass $tv Instance record.
     * @param \cm_info $cm Course module.
     * @param int $from First second.
     * @param int $to Second after the last.
     * @return \stdClass The page's session.
     */
    private function play(\stdClass $tv, \cm_info $cm, int $from, int $to): \stdClass {
        $session = tracker::start_session($tv, (int)$this->student->id);
        for ($seq = 1; $from < $to; $seq++, $from += 15) {
            $this->clock->bump(15);
            $ranges = [['start' => $from, 'end' => min($to, $from + 15)]];
            tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, $seq, $ranges, 0, min($to, $from + 15));
        }
        return $session;
    }

    /**
     * The student's progress as other plugins read it.
     *
     * @param \cm_info $cm Course module.
     * @return \stdClass
     */
    private function api_progress(\cm_info $cm): \stdClass {
        return api::get_progress((int)$cm->id, (int)$this->student->id);
    }

    public function test_replacing_the_video_clears_what_was_watched_of_the_old_one(): void {
        [$tv, $cm] = $this->make_activity();
        $this->play($tv, $cm, 0, 30);
        $this->assertSame(50, $this->api_progress($cm)->watchedpercent);

        $tv = $this->save($tv, $cm, self::SECOND);
        $progress = $this->api_progress($cm);
        $this->assertSame(0, $progress->watchedpercent, 'Parts of the old video count as watched in the new one');
        $this->assertSame(0, $progress->watchedseconds);
        $this->assertSame(0, $progress->lastposition);
        $this->assertSame(30, $progress->totalseconds, 'Viewing time is history and stays');

        // Only what is played of the new video counts.
        $this->play($tv, $cm, 30, 45);
        $this->assertSame(25, $this->api_progress($cm)->watchedpercent);
    }

    public function test_a_page_open_on_the_old_video_credits_nothing_to_the_new_one(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity();
        $open = $this->play($tv, $cm, 0, 15);
        $new = $this->save($tv, $cm, self::SECOND);
        $this->assertSame(2, (int)$new->revision);

        $this->clock->bump(15);
        $ranges = [['start' => 15, 'end' => 30]];
        $beat = tracker::heartbeat($new, $cm, (int)$this->student->id, $open->token, 2, $ranges, 60, 30);
        $this->assertSame(tracker::STATUS_RESTART, $beat['status']);

        // A session that started from the old settings while the video was being replaced.
        $late = tracker::start_session($tv, (int)$this->student->id);
        $this->clock->bump(15);
        $beat = tracker::heartbeat($new, $cm, (int)$this->student->id, $late->token, 1, $ranges, 60, 30);
        $this->assertSame(tracker::STATUS_RESTART, $beat['status']);
        $this->assertFalse($DB->record_exists('trackedvideo_session', ['id' => $late->id]));
        $this->assertSame(0, $this->api_progress($cm)->watchedseconds);
        $this->assertSame(0, (int)$this->reload((int)$tv->id)->playerseconds, 'The old player set the new length');

        // The page asks for a new session, naming the video it shows.
        $this->setUser($this->student);
        $start = \core_external\external_api::clean_returnvalue(
            \mod_trackedvideo\external\start_session::execute_returns(),
            \mod_trackedvideo\external\start_session::execute((int)$cm->id, 1)
        );
        $this->assertTrue($start['replaced']);
        $this->assertSame('', $start['token']);
        $this->assertSame(0, $DB->count_records('trackedvideo_session', ['trackedvideoid' => $tv->id]));
        $start = \mod_trackedvideo\external\start_session::execute((int)$cm->id, 2);
        $this->assertFalse($start['replaced']);
        $this->assertSame(32, strlen($start['token']));
    }

    public function test_other_code_for_the_same_video_keeps_what_was_watched(): void {
        [$tv, $cm] = $this->make_activity();
        $session = $this->play($tv, $cm, 0, 30);
        $tv = $this->save(
            $tv,
            $cm,
            '<iframe width="900" height="500" src="https://www.youtube-nocookie.com/embed/abc12345678?rel=0&start=5"></iframe>'
        );
        $this->assertSame(1, (int)$tv->revision);
        $this->assertSame(50, $this->api_progress($cm)->watchedpercent);
        $this->clock->bump(15);
        $beat = tracker::heartbeat($tv, $cm, (int)$this->student->id, $session->token, 3, [['start' => 30, 'end' => 45]]);
        $this->assertSame(tracker::STATUS_OK, $beat['status']);
        $this->assertSame(75, $beat['progress']->watchedpercent);
    }

    /**
     * Pairs of embed code, and whether they show the same video.
     *
     * @return array
     */
    public static function identity_provider(): array {
        $panopto = 'https://uni.panopto.com/Panopto/Pages/Embed.aspx';
        return [
            'link and player' => ['https://youtu.be/abc12345678', self::FIRST, true],
            'both YouTube hosts' => ['https://www.youtube.com/embed/abc12345678?si=x', self::FIRST, true],
            'another YouTube video' => ['https://youtu.be/abc12345679', self::FIRST, false],
            'playlists' => [
                'https://www.youtube.com/embed/videoseries?list=PL1',
                'https://www.youtube.com/embed/videoseries?list=PL2',
                false,
            ],
            'Vimeo privacy code' => ['https://vimeo.com/76979871/abcdef1234', self::SECOND, true],
            'Vimeo in an iframe' => ['<div><iframe src="' . self::SECOND . '?title=0"></iframe></div>', self::SECOND, true],
            'another host, look only' => ["$panopto?id=a1&autoplay=false&showtitle=true", "$panopto?autoplay=true&id=a1", true],
            'another host, another video' => ["$panopto?id=a1", "$panopto?id=a2", false],
            'no address' => ['', self::FIRST, false],
        ];
    }

    /**
     * Which embed codes show the same video.
     *
     * @param string $one Embed code.
     * @param string $other Embed code.
     * @param bool $same Whether they show the same video.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('identity_provider')]
    public function test_identity(string $one, string $other, bool $same): void {
        $this->assertSame($same, embed::identity($one) === embed::identity($other));
    }

    public function test_completion_and_grade_earned_on_the_old_video_are_kept(): void {
        [$tv, $cm] = $this->make_activity([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionwatchpercent' => 50,
            'grade' => 100,
        ]);
        $grade = fn() => (float)grade_get_grades(
            $this->course->id,
            'mod',
            'trackedvideo',
            $tv->id,
            $this->student->id
        )->items[0]->grades[$this->student->id]->grade;
        $state = fn() => (int)(new \completion_info($this->course))->get_data($cm, false, $this->student->id)->completionstate;
        $this->play($tv, $cm, 0, 30);
        $this->assertSame(50.0, $grade());
        $this->assertSame(COMPLETION_COMPLETE, $state());

        $tv = $this->save($tv, $cm, self::SECOND);
        $this->assertSame(0, $this->api_progress($cm)->watchedpercent);
        $this->assertSame(50.0, $grade());
        $this->assertSame(COMPLETION_COMPLETE, $state());

        $this->play($tv, $cm, 0, 15);
        $this->assertSame(50.0, $grade(), 'Less of the new video does not lower the grade');
        $this->play($tv, $cm, 15, 45);
        $this->assertSame(75.0, $grade(), 'More of the new video raises it');
        $this->assertSame(COMPLETION_COMPLETE, $state());

        // A reset starts over.
        tracker::reset($tv, $cm, (int)$this->student->id);
        $this->play($tv, $cm, 0, 15);
        $this->assertSame(25.0, $grade());
    }

    /**
     * The fully-watched events caught by a sink.
     *
     * @param \phpunit_event_sink $sink
     * @return array
     */
    private function full_events(\phpunit_event_sink $sink): array {
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \mod_trackedvideo\event\video_fully_watched);
        $sink->clear();
        return array_values($events);
    }

    public function test_watching_all_of_the_video_is_noted_once_per_video(): void {
        [$tv, $cm] = $this->make_activity();
        $sink = $this->redirectEvents();
        $this->play($tv, $cm, 0, 57);
        $this->assertSame(95, $this->api_progress($cm)->watchedpercent);
        $this->assertNull($this->api_progress($cm)->timefullywatched);
        $this->assertCount(0, $this->full_events($sink));

        // The last two seconds may be missing.
        $this->play($tv, $cm, 57, 58);
        $reached = $this->clock->time();
        $progress = $this->api_progress($cm);
        $this->assertSame(100, $progress->watchedpercent);
        $this->assertSame($reached, $progress->timefullywatched);
        $this->assertSame(1, $progress->revision);
        $events = $this->full_events($sink);
        $this->assertCount(1, $events);
        $this->assertSame((int)$this->student->id, (int)$events[0]->relateduserid);
        $this->assertSame(
            ['revision' => 1, 'watchedseconds' => 58, 'fallbackseconds' => 0, 'lengthseconds' => 60],
            $events[0]->other
        );
        $this->assertStringContainsString("'{$cm->id}'", $events[0]->get_description());

        $this->play($tv, $cm, 0, 60);
        $this->assertSame($reached, $this->api_progress($cm)->timefullywatched);
        $this->assertCount(0, $this->full_events($sink));

        $tv = $this->save($tv, $cm, self::SECOND);
        $this->assertNull($this->api_progress($cm)->timefullywatched);
        $this->assertSame(2, $this->api_progress($cm)->revision);
        $sink->clear();
        $this->play($tv, $cm, 0, 60);
        $events = $this->full_events($sink);
        $this->assertCount(1, $events);
        $this->assertSame(2, $events[0]->other['revision']);
    }

    public function test_a_time_that_was_never_recorded_is_not_invented(): void {
        global $DB;
        [$tv, $cm] = $this->make_activity();
        $this->play($tv, $cm, 0, 60);
        // As after the upgrade: watched it all before the time was recorded.
        $DB->set_field('trackedvideo_progress', 'timefullywatched', null, ['trackedvideoid' => $tv->id]);
        $sink = $this->redirectEvents();
        $this->play($tv, $cm, 0, 30);
        $this->save($tv, $cm, self::FIRST, ['name' => 'Renamed']);
        $this->assertSame(100, $this->api_progress($cm)->watchedpercent);
        $this->assertNull($this->api_progress($cm)->timefullywatched);
        $this->assertCount(0, $this->full_events($sink));
    }

    public function test_a_corrected_length_can_make_the_video_fully_watched(): void {
        [$tv, $cm] = $this->make_activity(['durationminutes' => 2]);
        $this->play($tv, $cm, 0, 60);
        $this->assertNull($this->api_progress($cm)->timefullywatched);
        $sink = $this->redirectEvents();
        $this->clock->bump(100);
        $this->save($tv, $cm, self::FIRST, ['durationminutes' => 1]);
        $this->assertSame($this->clock->time(), $this->api_progress($cm)->timefullywatched);
        $this->assertCount(1, $this->full_events($sink));
    }
}
