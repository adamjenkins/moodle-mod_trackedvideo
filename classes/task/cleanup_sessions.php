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

namespace mod_trackedvideo\task;

use mod_trackedvideo\local\tracker;

/**
 * Deletes viewing sessions that have had no heartbeat for longer than a session lives.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_sessions extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanupsessions', 'mod_trackedvideo');
    }

    /**
     * Delete the ended sessions.
     */
    public function execute() {
        global $DB;
        $DB->delete_records_select(
            'trackedvideo_session',
            'lastheartbeat < :cutoff',
            ['cutoff' => tracker::now() - tracker::SESSION_LIFETIME]
        );
    }
}
