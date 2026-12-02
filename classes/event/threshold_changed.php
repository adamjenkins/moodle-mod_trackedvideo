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
 * A teacher changed the watched percentage the completion rule requires, from the viewing report.
 *
 * @property-read array $other {
 *      - int oldpercent: the percentage before
 *      - int newpercent: the percentage now
 *      - int newlycomplete: learners who became complete because of the change
 * }
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class threshold_changed extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'trackedvideo';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventthresholdchanged', 'mod_trackedvideo');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' changed the watched percentage required for completion of the " .
            "tracked video with course module id '{$this->contextinstanceid}' from {$this->other['oldpercent']}% to " .
            "{$this->other['newpercent']}%; {$this->other['newlycomplete']} user(s) became complete.";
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
     * Check the other data.
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['oldpercent', 'newpercent', 'newlycomplete'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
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
