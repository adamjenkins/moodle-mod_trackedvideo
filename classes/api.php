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

/**
 * Stable API for other plugins: how much time a user has spent on a tracked video page.
 *
 * Prefer standard activity completion (completion_info, core's course_module_completion_updated event)
 * for "has the learner met the requirement"; use this for the minutes.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /**
     * A user's viewing progress on one tracked video activity.
     *
     * No capability check is made here: the caller checks its own.
     *
     * @param int $cmid Course module id.
     * @param int $userid User id.
     * @return \stdClass|null Null when the course module is not a tracked video; otherwise an object with
     *     totalseconds (int), requiredseconds (int), met (bool), timereached (int|null: when the requirement
     *     was first met), lastupdate (int|null: the last credited update), and the playback fields
     *     tracksplayback (bool: the video is a YouTube or Vimeo player), watchedseconds (int: distinct seconds
     *     played), fallbackseconds (int: page time counted because the player could not report playback),
     *     watchedpercent (int: watched and fallback seconds as a share of the video), watchmet (bool), timewatched
     *     (int|null), playedseconds (int: playback credited, repeats included), excessseconds (int: playback
     *     reported beyond the time on the page, not credited), lastposition (int), complete (bool: every
     *     completion rule that is on is met), evidenceseconds (int: the seconds the share watched is made of),
     *     lengthseconds (int), watchrequired (int: the percentage the rule requires, 0 when off), watchremaining
     *     (int: seconds still to watch) and unverifiedseconds (int: page time while the player could not report,
     *     not credited). Also revision (int: which video this is, 1 for the activity's first and one more each time
     *     the video is replaced, which clears what was watched) and timefullywatched (int|null: when the learner's
     *     watchedpercent first reached 100 on this video; null while it has not, and also when that happened before
     *     the plugin recorded it, so test watchedpercent for whether and this for when).
     */
    public static function get_progress(int $cmid, int $userid): ?\stdClass {
        global $DB;
        $cm = get_coursemodule_from_id('trackedvideo', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', IGNORE_MISSING);
        if (!$trackedvideo) {
            return null;
        }
        return tracker::get_progress($trackedvideo, $userid);
    }
}
