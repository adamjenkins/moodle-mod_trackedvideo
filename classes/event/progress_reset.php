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

namespace mod_trackedvideo\event;

/**
 * A teacher reset viewing time on a tracked video: one learner's (relateduserid) or everyone's.
 *
 * @property-read array $other {
 *      - int count: number of users whose time was reset
 * }
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_reset extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'trackedvideo';
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventprogressreset', 'mod_trackedvideo');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        $whose = $this->relateduserid ? "the user with id '{$this->relateduserid}'" : 'all users';
        return "The user with id '{$this->userid}' reset the viewing time of {$whose} on the tracked video " .
            "with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * URL of the report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/trackedvideo/report.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Mapping of objectid for restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'trackedvideo', 'restore' => 'trackedvideo'];
    }

    /**
     * No mapping needed for other.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
