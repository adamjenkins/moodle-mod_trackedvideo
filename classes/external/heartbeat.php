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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_trackedvideo\local\tracker;

/**
 * mod_trackedvideo_heartbeat: the page is still open; credit the time since the last heartbeat.
 *
 * The client sends its session token and a sequence number, and for a YouTube or Vimeo player the ranges of
 * the video played since its previous heartbeat. It sends no totals and no intervals: the server decides what
 * is credited.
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
            'ranges' => new external_multiple_structure(
                new external_single_structure([
                    'start' => new external_value(PARAM_INT, 'First second played'),
                    'end' => new external_value(PARAM_INT, 'Second after the last one played'),
                ]),
                'Ranges of the video played since the previous heartbeat',
                VALUE_DEFAULT,
                []
            ),
            'duration' => new external_value(
                PARAM_INT,
                'Video length reported by the player, in seconds; 0 if unknown',
                VALUE_DEFAULT,
                0
            ),
            'position' => new external_value(PARAM_INT, 'The player\'s position in seconds; -1 if unknown', VALUE_DEFAULT, -1),
            'activeseconds' => new external_value(
                PARAM_INT,
                'Seconds since the previous heartbeat that counted (page showing, video playing, as the site requires); ' .
                    '-1 if not measured',
                VALUE_DEFAULT,
                -1
            ),
            'fallbackseconds' => new external_value(
                PARAM_INT,
                'Of those, seconds counted from the page because the player could not report playback',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Credit the heartbeat.
     *
     * @param int $cmid Course module id.
     * @param string $token Session token.
     * @param int $seq Sequence number.
     * @param array $ranges Ranges played: start, end (seconds).
     * @param int $duration Video length reported by the player.
     * @param int $position The player's position.
     * @param int $activeseconds Seconds that counted since the previous heartbeat, -1 if not measured.
     * @param int $fallbackseconds Of those, seconds counted from the page because the player could not report.
     * @return array
     */
    public static function execute(
        int $cmid,
        string $token,
        int $seq,
        array $ranges = [],
        int $duration = 0,
        int $position = -1,
        int $activeseconds = -1,
        int $fallbackseconds = 0
    ): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            [
                'cmid' => $cmid,
                'token' => $token,
                'seq' => $seq,
                'ranges' => $ranges,
                'duration' => $duration,
                'position' => $position,
                'activeseconds' => $activeseconds,
                'fallbackseconds' => $fallbackseconds,
            ]
        );
        [$trackedvideo, $cm] = access::require_trackable($params['cmid']);
        $result = tracker::heartbeat(
            $trackedvideo,
            $cm,
            (int)$USER->id,
            $params['token'],
            max(0, $params['seq']),
            $params['ranges'],
            max(0, $params['duration']),
            max(-1, $params['position']),
            max(-1, $params['activeseconds']),
            max(0, $params['fallbackseconds'])
        );
        return ['status' => $result['status']] + access::progress_for_return($result['progress'], $cm, (int)$USER->id);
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
