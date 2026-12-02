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

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use mod_trackedvideo\local\embed;
use mod_trackedvideo\local\playback;
use mod_trackedvideo\local\tracker;

/**
 * The activity page: the player, the learner's viewing time and what is recorded.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_page implements named_templatable, renderable {
    /**
     * Constructor.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param bool $tracked Whether the current user's time is recorded (tracker::is_trackable()).
     */
    public function __construct(
        /** @var \stdClass Instance record. */
        protected \stdClass $trackedvideo,
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var bool Whether the user's time is recorded. */
        protected bool $tracked
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'mod_trackedvideo/view';
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $context = \context_module::instance($this->cm->id);
        // Plain text: the template escapes it into the iframe's title attribute.
        $name = format_string($this->trackedvideo->name, true, ['context' => $context, 'escape' => false]);
        $progress = $this->tracked ? tracker::get_progress($this->trackedvideo, (int)$USER->id) : null;
        // Continue from where the learner left off (YouTube and Vimeo, when resuming is enabled).
        $start = $progress ? \mod_trackedvideo\local\playback::resume_position($this->trackedvideo, $progress->lastposition) : 0;
        $data = embed::export_for_template(
            (string)$this->trackedvideo->embedcode,
            $name,
            $start,
            (string)($this->trackedvideo->playersize ?? embed::SIZE_LARGE)
        );
        $data['resumetext'] = ($start > 0 && $data['hasplayer'] && $data['provider'] !== '')
            ? get_string('resumingat', 'mod_trackedvideo', \mod_trackedvideo\local\playback::format_time($start))
            : '';
        if (!$data['hasplayer']) {
            // No video, so no time is counted. Learners get a plain message; teachers who can fix it the reason.
            $data['error'] = has_capability('moodle/course:manageactivities', $context)
                ? get_string('noplayerteacher', 'mod_trackedvideo', $data['error'])
                : get_string('noplayerlearner', 'mod_trackedvideo');
        }
        $data['cmid'] = (int)$this->cm->id;
        // The tracking notice describes counting, which needs a learner and a video.
        $data['tracked'] = $this->tracked && $data['hasplayer'];
        $data['nottracked'] = !$this->tracked && isloggedin() && !isguestuser();
        // Earned time stays visible to a learner even while no video can be shown.
        $data['showprogress'] = $this->tracked && !empty($this->trackedvideo->showprogress);
        if ($progress) {
            $progress->complete = tracker::completion_state($this->cm, (int)$USER->id, $progress->complete);
            $data['progresstext'] = self::progress_text($progress->totalseconds, $progress->requiredseconds);
            $data['met'] = $progress->complete;
            $data['tracksplayback'] = $progress->tracksplayback;
            $data['watchedtext'] = get_string('watchedtext', 'mod_trackedvideo', $progress->watchedpercent);
            $data['watchedpercent'] = $progress->watchedpercent;
            $data['watchedtime'] = self::watched_time_text($progress->evidenceseconds, $progress->lengthseconds);
            $data['watchrequirement'] = self::watch_requirement_text($progress->watchrequired, $progress->watchremaining);
            // For YouTube and Vimeo the share watched is the measure; viewing time is shown when a rule uses it.
            $data['showtime'] = !$progress->tracksplayback || !empty($this->trackedvideo->completionrequiredtime);
        }
        $data['tracked'] = $data['tracked'] && empty($data['tracksplayback']);
        $data['trackedplayback'] = $this->tracked && $data['hasplayer'] && !empty($data['tracksplayback']);
        if ($data['tracked'] || $data['trackedplayback']) {
            $data['countnote'] = \mod_trackedvideo\local\tracker::count_note(
                \mod_trackedvideo\local\playback::tracks_playback($this->trackedvideo)
            );
        }
        return $data;
    }

    /**
     * "25:12 of 1:00:00 played", or '' when the video's length is not known.
     *
     * @param int $seconds Seconds watched.
     * @param int $length Video length.
     * @return string
     */
    public static function watched_time_text(int $seconds, int $length): string {
        if ($length <= 0) {
            return '';
        }
        return get_string('watchedtime', 'mod_trackedvideo', (object)[
            'watched' => playback::format_time(min($seconds, $length)),
            'length' => playback::format_time($length),
        ]);
    }

    /**
     * What the watched-percentage rule still needs, or '' when the rule is off.
     *
     * @param int $percent Required percentage, 0 when off.
     * @param int $remaining Seconds still to watch.
     * @return string
     */
    public static function watch_requirement_text(int $percent, int $remaining): string {
        if ($percent <= 0) {
            return '';
        }
        if ($remaining <= 0) {
            return get_string('watchrequirementmet', 'mod_trackedvideo', $percent);
        }
        return get_string('watchrequirement', 'mod_trackedvideo', (object)[
            'percent' => $percent,
            'remaining' => playback::format_time($remaining),
        ]);
    }

    /**
     * "10 of 45 minutes" (whole minutes, rounded down, so it never shows the requirement early).
     *
     * @param int $totalseconds Credited seconds.
     * @param int $requiredseconds Required seconds.
     * @return string
     */
    public static function progress_text(int $totalseconds, int $requiredseconds): string {
        return get_string('progresstext', 'mod_trackedvideo', (object)[
            'minutes' => intdiv($totalseconds, MINSECS),
            'required' => intdiv($requiredseconds + MINSECS - 1, MINSECS),
        ]);
    }
}
