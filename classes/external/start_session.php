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
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_trackedvideo\local\tracker;

/**
 * mod_trackedvideo_start_session: start a viewing session for the current user on an open page.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_session extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            // A page opened before revisions existed sends none: it shows the activity's first video.
            'revision' => new external_value(PARAM_INT, 'Revision of the video the page shows', VALUE_DEFAULT, 1),
        ]);
    }

    /**
     * Start the session.
     *
     * @param int $cmid Course module id.
     * @param int $revision Revision of the video the page shows.
     * @return array
     */
    public static function execute(int $cmid, int $revision = 1): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'revision' => $revision]);
        [$trackedvideo, $cm] = access::require_trackable($params['cmid']);
        // A page still open on a video that has since been replaced gets no session: it cannot credit the new one.
        $replaced = $params['revision'] !== (int)$trackedvideo->revision;
        $token = $replaced ? '' : tracker::start_session($trackedvideo, (int)$USER->id)->token;
        $progress = tracker::get_progress($trackedvideo, (int)$USER->id);
        return [
            'token' => $token,
            'replaced' => $replaced,
            'intervalseconds' => tracker::HEARTBEAT_SECONDS,
        ] + access::progress_for_return($progress, $cm, (int)$USER->id);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'token' => new external_value(PARAM_ALPHANUM, 'Session token to send with each heartbeat; empty when replaced'),
            'replaced' => new external_value(PARAM_BOOL, 'The page shows a video that has been replaced: reload it'),
            'intervalseconds' => new external_value(PARAM_INT, 'Seconds between heartbeats'),
        ] + access::progress_structure());
    }
}
