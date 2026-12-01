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
 * Activity settings form for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_trackedvideo\local\embed;

/**
 * Activity settings form: embed code with a preview, durations, progress display, completion rule.
 */
class mod_trackedvideo_mod_form extends moodleform_mod {
    /** @var int Largest number of minutes accepted (one week). */
    private const MAX_MINUTES = 10080;

    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'videohdr', get_string('videosettings', 'mod_trackedvideo'));

        if (!empty($this->_instance)) {
            // The same population as the viewing report.
            $learners = \mod_trackedvideo\local\tracker::count_learners_with_time(
                (object)['id' => $this->_instance],
                context_module::instance($this->_cm->id)
            );
            if ($learners) {
                $url = new moodle_url('/mod/trackedvideo/report.php', ['id' => $this->_cm->id]);
                $mform->addElement('html', html_writer::div(
                    get_string('changewarning', 'mod_trackedvideo', (object)[
                        'count' => $learners,
                        'url' => $url->out(),
                    ]),
                    'alert alert-warning'
                ));
            }
        }

        $mform->addElement('textarea', 'embedcode', get_string('embedcode', 'mod_trackedvideo'), [
            'rows' => 5,
            'cols' => 80,
            'class' => 'text-monospace font-monospace',
        ]);
        $mform->setType('embedcode', PARAM_RAW);
        $mform->addHelpButton('embedcode', 'embedcode', 'mod_trackedvideo');
        // Only teachers with mod/trackedvideo:manage change the embed code of an existing activity.
        $canmanage = empty($this->_cm) || has_capability('mod/trackedvideo:manage', context_module::instance($this->_cm->id));
        if ($canmanage) {
            $mform->addRule('embedcode', null, 'required', null, 'client');
            $mform->registerNoSubmitButton('previewembed');
            $mform->addElement('submit', 'previewembed', get_string('previewembed', 'mod_trackedvideo'));
        } else {
            $mform->hardFreeze('embedcode');
        }
        $mform->addElement('static', 'embedpreview', get_string('preview', 'mod_trackedvideo'), '');

        $mform->addElement('text', 'durationminutes', get_string('durationminutes', 'mod_trackedvideo'), ['size' => 6]);
        // Text, checked in validation(): PARAM_INT would turn "1.5" into 1 and "abc" into nothing, silently.
        $mform->setType('durationminutes', PARAM_RAW_TRIMMED);
        $mform->setDefault('durationminutes', '');
        $mform->addHelpButton('durationminutes', 'durationminutes', 'mod_trackedvideo');

        $mform->addElement('text', 'requiredminutes', get_string('requiredminutes', 'mod_trackedvideo'), ['size' => 6]);
        $mform->setType('requiredminutes', PARAM_RAW_TRIMMED);
        $mform->setDefault('requiredminutes', '');
        $mform->addHelpButton('requiredminutes', 'requiredminutes', 'mod_trackedvideo');

        $mform->addElement(
            'advcheckbox',
            'showprogress',
            get_string('showprogress', 'mod_trackedvideo'),
            get_string('showprogress_desc', 'mod_trackedvideo')
        );
        $mform->setDefault('showprogress', 1);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Render the preview of the embed code as it is now (saved, or submitted with "Preview").
     */
    public function definition_after_data() {
        global $OUTPUT;
        parent::definition_after_data();
        $mform = $this->_form;

        $code = (string)$mform->getElementValue('embedcode');
        if (trim($code) === '') {
            $mform->removeElement('embedpreview');
            return;
        }
        $name = (string)$mform->getElementValue('name');
        $context = embed::export_for_template($code, $name !== '' ? $name : get_string('modulename', 'mod_trackedvideo'));
        $parsed = embed::parse($code);
        $context['discarded'] = $parsed['discarded'] > 0 && !$parsed['error'];
        $context['discardedcount'] = $parsed['discarded'];
        $mform->getElement('embedpreview')->setValue($OUTPUT->render_from_template('mod_trackedvideo/preview', $context));
    }

    /**
     * Minutes for the form from the stored seconds; completion defaults for a new activity.
     *
     * @param array $defaultvalues Form defaults, passed by reference.
     */
    public function data_preprocessing(&$defaultvalues) {
        global $DB;
        parent::data_preprocessing($defaultvalues);
        if (!empty($defaultvalues['durationseconds'])) {
            $defaultvalues['durationminutes'] = (int)round($defaultvalues['durationseconds'] / MINSECS);
        }
        if (!empty($defaultvalues['requiredseconds'])) {
            $defaultvalues['requiredminutes'] = (int)round($defaultvalues['requiredseconds'] / MINSECS);
        }

        // A new activity completes on the time rule, unless the course or site has completion defaults.
        $suffix = $this->get_suffix();
        if (empty($this->_instance) && !empty($this->_course->enablecompletion)) {
            $moduleid = $DB->get_field('modules', 'id', ['name' => 'trackedvideo']);
            $hasdefaults = $DB->record_exists_select(
                'course_completion_defaults',
                'module = ? AND course IN (?, ?)',
                [$moduleid, $this->_course->id, SITEID]
            );
            if (!$hasdefaults) {
                $defaultvalues['completion' . $suffix] = COMPLETION_TRACKING_AUTOMATIC;
                $defaultvalues['completionrequiredtime' . $suffix] = 1;
            }
        }
    }

    /**
     * The custom completion rule.
     *
     * @return array Element names.
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $name = 'completionrequiredtime' . $suffix;
        $mform->addElement('checkbox', $name, '', get_string('completionrequiredtime', 'mod_trackedvideo'));
        $mform->addHelpButton($name, 'completionrequiredtime', 'mod_trackedvideo');
        return [$name];
    }

    /**
     * Whether the custom completion rule is enabled in the submitted data.
     *
     * @param array $data Submitted data.
     * @return bool
     */
    public function completion_rule_enabled($data) {
        return !empty($data['completionrequiredtime' . $this->get_suffix()]);
    }

    /**
     * An unticked completion rule is not submitted: store it as off.
     *
     * @param stdClass $data Submitted data.
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked) && empty($data->{'completionrequiredtime' . $suffix})) {
            $data->{'completionrequiredtime' . $suffix} = 0;
        }
    }

    /**
     * Check the embed code and the times.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        // A frozen embed code (no mod/trackedvideo:manage) is the stored one and is not saved: not checked, so a
        // teacher can still save other settings after a host was removed from the allowed list.
        if (array_key_exists('embedcode', $data) && !$this->_form->isElementFrozen('embedcode')) {
            $parsed = embed::parse((string)$data['embedcode']);
            if ($parsed['error']) {
                $errors['embedcode'] = get_string($parsed['error'], 'mod_trackedvideo', $parsed['errorparam']);
            }
        }

        $duration = trim((string)($data['durationminutes'] ?? ''));
        $required = trim((string)($data['requiredminutes'] ?? ''));
        foreach (['durationminutes' => $duration, 'requiredminutes' => $required] as $field => $value) {
            if ($value !== '' && (!preg_match('/^\d+$/', $value) || (int)$value > self::MAX_MINUTES)) {
                $errors[$field] = get_string('minutesrange', 'mod_trackedvideo', self::MAX_MINUTES);
            }
        }
        if (empty($errors['requiredminutes']) && (int)$required <= 0 && (int)$duration <= 0) {
            $errors['requiredminutes'] = get_string('requiredtimeneeded', 'mod_trackedvideo');
        }
        return $errors;
    }
}
