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
 * Data generator for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tracked video data generator: create_instance() goes through add_moduleinfo() with form-shaped data.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_trackedvideo_generator extends testing_module_generator {
    /**
     * Create a tracked video.
     *
     * @param array|stdClass|null $record Form fields: embedcode, durationminutes, requiredminutes, showprogress,
     *     completionrequiredtime and the standard course module fields.
     * @param array|null $options
     * @return stdClass Instance record with cmid.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array)$record + [
            'embedcode' => '<iframe width="560" height="315" src="https://www.youtube-nocookie.com/embed/abc123" '
                . 'title="Lecture recording" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>',
            'durationminutes' => 45,
            'requiredminutes' => 45,
            'showprogress' => 1,
            'completionrequiredtime' => 0,
        ];
        return parent::create_instance($record, $options);
    }
}
