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
 * A learner has first watched all of a YouTube or Vimeo video (100% as the viewing report shows it), whatever the
 * completion rules ask for.
 *
 * Fired once per learner and video (again after their progress is reset, or for a new video). objectid is the
 * trackedvideo id, relateduserid the learner.
 *
 * @property-read array $other {
 *      - int revision: which of the activity's videos it is, 1 for the first
 *      - int watchedseconds: distinct seconds played
 *      - int fallbackseconds: page time counted because the player could not report playback
 *      - int lengthseconds: the video's length
 * }
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_fully_watched extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'trackedvideo';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventvideofullywatched', 'mod_trackedvideo');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->relateduserid}' watched all of the video of the tracked video with " .
            "course module id '{$this->contextinstanceid}' (video {$this->other['revision']}, " .
            "{$this->other['lengthseconds']} seconds).";
    }

    /**
     * URL of the activity.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/trackedvideo/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        foreach (['revision', 'watchedseconds', 'fallbackseconds', 'lengthseconds'] as $key) {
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
