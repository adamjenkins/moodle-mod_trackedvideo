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

/**
 * External functions of mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_trackedvideo_start_session' => [
        'classname' => 'mod_trackedvideo\external\start_session',
        'methodname' => 'execute',
        'description' => 'Start a viewing session for the current user on a tracked video page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/trackedvideo:view',
    ],
    'mod_trackedvideo_heartbeat' => [
        'classname' => 'mod_trackedvideo\external\heartbeat',
        'methodname' => 'execute',
        'description' => 'Report that a tracked video page is still open, and get the credited time.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/trackedvideo:view',
    ],
];
