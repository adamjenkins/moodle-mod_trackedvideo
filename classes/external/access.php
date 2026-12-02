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

namespace mod_trackedvideo\external;

use core_external\external_api;
use core_external\external_value;
use mod_trackedvideo\local\tracker;

/**
 * Shared checks and return values of the timing external functions.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Check the current user may have time tracked on this activity: access to the activity
     * (validate_context runs require_login, availability included), mod/trackedvideo:view, and
     * tracker::is_trackable() (a learner, logged in as themselves: not a guest, not staff, not "Log in as"),
     * and a video the page can show (tracker::has_player()).
     *
     * @param int $cmid Course module id.
     * @return array [instance record, cm_info]
     */
    public static function require_trackable(int $cmid): array {
        global $DB;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'trackedvideo');
        $context = \context_module::instance($cm->id);
        external_api::validate_context($context);
        require_capability('mod/trackedvideo:view', $context);
        if (!tracker::is_trackable($context)) {
            throw new \moodle_exception('notracking', 'mod_trackedvideo');
        }
        $trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', MUST_EXIST);
        // No video shown (host no longer allowed, code invalid): no time is credited, whatever the client sends.
        if (!tracker::has_player($trackedvideo)) {
            throw new \moodle_exception('noplayer', 'mod_trackedvideo');
        }
        return [$trackedvideo, $cm];
    }

    /**
     * Progress fields of a return value.
     *
     * @param \stdClass $progress From tracker::get_progress().
     * @param \cm_info $cm Course module: complete is Moodle's completion state when completion is tracked.
     * @param int $userid The user.
     * @return array
     */
    public static function progress_for_return(\stdClass $progress, \cm_info $cm, int $userid): array {
        return [
            'totalseconds' => $progress->totalseconds,
            'requiredseconds' => $progress->requiredseconds,
            'met' => $progress->met,
            'tracksplayback' => $progress->tracksplayback,
            'watchedpercent' => $progress->watchedpercent,
            'watchedseconds' => $progress->evidenceseconds,
            'lengthseconds' => $progress->lengthseconds,
            'watchrequired' => $progress->watchrequired,
            'watchremaining' => $progress->watchremaining,
            'complete' => tracker::completion_state($cm, $userid, $progress->complete),
        ];
    }

    /**
     * Progress fields of a return structure.
     *
     * @return external_value[]
     */
    public static function progress_structure(): array {
        return [
            'totalseconds' => new external_value(PARAM_INT, 'Credited seconds on the activity page'),
            'requiredseconds' => new external_value(PARAM_INT, 'Required seconds'),
            'met' => new external_value(PARAM_BOOL, 'Whether the required time on the page has been met'),
            'tracksplayback' => new external_value(PARAM_BOOL, 'Whether the video reports playback (YouTube, Vimeo)'),
            'watchedpercent' => new external_value(PARAM_INT, 'Percentage of the video watched'),
            'watchedseconds' => new external_value(PARAM_INT, 'Seconds of the video watched, each counted once'),
            'lengthseconds' => new external_value(PARAM_INT, 'Video length in seconds, 0 if not known'),
            'watchrequired' => new external_value(PARAM_INT, 'Percentage the completion rule requires, 0 when the rule is off'),
            'watchremaining' => new external_value(PARAM_INT, 'Seconds still to watch to meet the rule, 0 when met or off'),
            'complete' => new external_value(PARAM_BOOL, 'Whether the activity\'s requirements are met'),
        ];
    }
}
