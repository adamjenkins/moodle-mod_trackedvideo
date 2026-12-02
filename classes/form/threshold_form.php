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

namespace mod_trackedvideo\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Change the watched percentage the completion rule requires, from the viewing report.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class threshold_form extends \moodleform {
    /**
     * Form definition. Custom data: current (the percentage now), learners (how many have met it).
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement(
            'static',
            'currentpercent',
            get_string('thresholdcurrent', 'mod_trackedvideo'),
            get_string('percents', 'moodle', (int)$this->_customdata['current'])
        );
        $mform->addElement('text', 'percent', get_string('thresholdnew', 'mod_trackedvideo'), ['size' => 3]);
        $mform->setType('percent', PARAM_INT);
        $mform->addRule('percent', null, 'required', null, 'client');
        $mform->addHelpButton('percent', 'thresholdnew', 'mod_trackedvideo');
        $mform->addElement(
            'static',
            'thresholdkeeps',
            '',
            get_string('thresholdkeeps', 'mod_trackedvideo', (int)$this->_customdata['learners'])
        );
        $this->add_action_buttons(true, get_string('changethreshold', 'mod_trackedvideo'));
    }

    /**
     * A whole percentage from 1 to 100.
     *
     * @param array $data Submitted data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $percent = (int)($data['percent'] ?? 0);
        if ($percent < 1 || $percent > 100) {
            $errors['percent'] = get_string('watchpercentrange', 'mod_trackedvideo');
        }
        return $errors;
    }
}
