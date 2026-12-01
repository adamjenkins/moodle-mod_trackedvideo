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
     *     was first met) and lastupdate (int|null: the last credited update).
     */
    public static function get_progress(int $cmid, int $userid): ?\stdClass {
        global $DB;
        $cm = get_coursemodule_from_id('trackedvideo', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], 'id, requiredseconds', IGNORE_MISSING);
        if (!$trackedvideo) {
            return null;
        }
        return tracker::get_progress($trackedvideo, $userid);
    }
}
