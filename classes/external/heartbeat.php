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
 * mod_trackedvideo_heartbeat: the page is still open; credit the time since the last heartbeat.
 *
 * The client sends only its session token and a sequence number: no totals and no intervals.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heartbeat extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'token' => new external_value(PARAM_ALPHANUM, 'Session token from mod_trackedvideo_start_session'),
            'seq' => new external_value(PARAM_INT, 'Sequence number, 1 for the first heartbeat of a session'),
        ]);
    }

    /**
     * Credit the heartbeat.
     *
     * @param int $cmid Course module id.
     * @param string $token Session token.
     * @param int $seq Sequence number.
     * @return array
     */
    public static function execute(int $cmid, string $token, int $seq): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'token' => $token, 'seq' => $seq]
        );
        [$trackedvideo, $cm] = access::require_trackable($params['cmid']);
        $result = tracker::heartbeat($trackedvideo, $cm, (int)$USER->id, $params['token'], max(0, $params['seq']));
        return ['status' => $result['status']] + access::progress_for_return($result['progress']);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'ok, duplicate, busy, or restart (start a new session)'),
        ] + access::progress_structure());
    }
}
