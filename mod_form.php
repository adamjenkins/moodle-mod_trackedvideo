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
require_once($CFG->libdir . '/form/group.php');

use mod_trackedvideo\local\embed;
use mod_trackedvideo\local\gradesteps;

/**
 * Activity settings form: embed code with a preview, durations, progress display, completion rules, grade.
 */
class mod_trackedvideo_mod_form extends moodleform_mod {
    /** @var int Largest number of minutes accepted (one week). */
    private const MAX_MINUTES = 10080;

    /** @var int Percentage offered when the watched-percentage rule is first switched on. */
    private const DEFAULT_WATCH_PERCENT = 65;

    /** @var int Grade step rows shown at first. */
    private const GRADE_STEP_ROWS = 3;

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
        // Raw: the code is kept as typed but never output as typed. embed::parse() reads the one iframe's https address on an
        // allowed host, title, permissions and proportions, and the page rebuilds the iframe from those parts only.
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

        $mform->addElement('select', 'playersize', get_string('playersize', 'mod_trackedvideo'), embed::size_options());
        $mform->setDefault('playersize', embed::default_size());
        $mform->addHelpButton('playersize', 'playersize', 'mod_trackedvideo');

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

        $this->standard_grading_coursemodule_elements();
        // No grade unless the teacher sets one (core's default is the site's point grade).
        $mform->setDefault('grade', 0);
        $this->add_grade_steps();

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * How the grade is worked out, and the grade steps ("N minutes or more: P% of the grade"), in the Grade section.
     */
    private function add_grade_steps(): void {
        $mform = $this->_form;
        $mform->addElement('select', 'grademethod', get_string('grademethod', 'mod_trackedvideo'), [
            gradesteps::METHOD_PROPORTIONAL => get_string('grademethodproportional', 'mod_trackedvideo'),
            gradesteps::METHOD_STEPS => get_string('grademethodsteps', 'mod_trackedvideo'),
        ]);
        $mform->setDefault('grademethod', gradesteps::METHOD_PROPORTIONAL);
        $mform->addHelpButton('grademethod', 'grademethod', 'mod_trackedvideo');
        $mform->hideIf('grademethod', 'grade[modgrade_type]', 'eq', 'none');

        $row = [
            $mform->createElement('text', 'gradestepminutes', get_string('gradestepminutes', 'mod_trackedvideo'), ['size' => 5]),
            $mform->createElement('static', 'gradestepminutesunit', '', get_string('gradestepminutesunit', 'mod_trackedvideo')),
            $mform->createElement('text', 'gradesteppercent', get_string('gradesteppercent', 'mod_trackedvideo'), ['size' => 3]),
            $mform->createElement('static', 'gradesteppercentunit', '', get_string('gradesteppercentunit', 'mod_trackedvideo')),
        ];
        // Made directly, not with createElement(): a group made by the form keeps the form, which repeat_elements()
        // then fails to clone ("Serialization of 'Closure' is not allowed" in an activity form).
        $group = new MoodleQuickForm_group('gradestep', get_string('gradestep', 'mod_trackedvideo'), $row, ' ', false);
        $stored = count(gradesteps::decode($this->current->gradesteps ?? null));
        $count = $this->repeat_elements(
            [$group],
            max(self::GRADE_STEP_ROWS, $stored + 1),
            // Text, checked in validate_grade_steps() as the durations are: PARAM_INT would turn "1.5" into 1 silently.
            [
                'gradestepminutes' => ['type' => PARAM_RAW_TRIMMED],
                'gradesteppercent' => ['type' => PARAM_RAW_TRIMMED],
            ],
            'gradestep_repeats',
            'gradestep_add',
            2,
            get_string('gradestepadd', 'mod_trackedvideo'),
            true
        );
        for ($i = 0; $i < $count; $i++) {
            $mform->hideIf("gradestep[$i]", 'grademethod', 'neq', gradesteps::METHOD_STEPS);
            $mform->hideIf("gradestep[$i]", 'grade[modgrade_type]', 'eq', 'none');
        }
        $mform->hideIf('gradestep_add', 'grademethod', 'neq', gradesteps::METHOD_STEPS);
        $mform->hideIf('gradestep_add', 'grade[modgrade_type]', 'eq', 'none');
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
        // The preview player reports the video's length and fills an empty duration field: the teacher's browser, so
        // the length learners are measured against is still the teacher's (admin setting autoduration).
        if (
            !$parsed['error'] && $parsed['provider'] !== ''
            && \mod_trackedvideo\local\playback::enabled(\mod_trackedvideo\local\playback::FEATURE_AUTODURATION)
        ) {
            global $PAGE;
            $PAGE->requires->js_call_amd('mod_trackedvideo/formduration', 'init', [$parsed['provider']]);
        }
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
        foreach (gradesteps::decode($defaultvalues['gradesteps'] ?? null) as $i => [$seconds, $percent]) {
            $defaultvalues['gradestepminutes'][$i] = intdiv($seconds, MINSECS);
            $defaultvalues['gradesteppercent'][$i] = $percent;
        }
        $suffix = $this->get_suffix();
        $percent = (int)($defaultvalues['completionwatchpercent' . $suffix] ?? $defaultvalues['completionwatchpercent'] ?? 0);
        $defaultvalues['completionwatchpercentenabled' . $suffix] = $percent > 0 ? 1 : 0;
        $defaultvalues['completionwatchpercent' . $suffix] = $percent > 0 ? $percent : self::DEFAULT_WATCH_PERCENT;

        // A new activity completes on the share of the video watched (65%), unless the course or site has completion
        // defaults. Page time never completes it on its own.
        if (empty($this->_instance) && !empty($this->_course->enablecompletion)) {
            $moduleid = $DB->get_field('modules', 'id', ['name' => 'trackedvideo']);
            $hasdefaults = $DB->record_exists_select(
                'course_completion_defaults',
                'module = ? AND course IN (?, ?)',
                [$moduleid, $this->_course->id, SITEID]
            );
            if (!$hasdefaults) {
                $defaultvalues['completion' . $suffix] = COMPLETION_TRACKING_AUTOMATIC;
                $defaultvalues['completionwatchpercentenabled' . $suffix] = 1;
                $defaultvalues['completionwatchpercent' . $suffix] = self::DEFAULT_WATCH_PERCENT;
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

        $enabled = 'completionwatchpercentenabled' . $suffix;
        $percent = 'completionwatchpercent' . $suffix;
        $groupname = 'completionwatchpercentgroup' . $suffix;
        $group = [];
        $group[] = $mform->createElement('checkbox', $enabled, '', get_string('completionwatchpercent', 'mod_trackedvideo'));
        $group[] = $mform->createElement(
            'text',
            $percent,
            get_string('completionwatchpercentvalue', 'mod_trackedvideo'),
            ['size' => 3]
        );
        $mform->setType($percent, PARAM_INT);
        $mform->addGroup($group, $groupname, '', ' ', false);
        $mform->addHelpButton($groupname, 'completionwatchpercent', 'mod_trackedvideo');
        $mform->hideIf($percent, $enabled, 'notchecked');

        $name = 'completionrequiredtime' . $suffix;
        $mform->addElement('checkbox', $name, '', get_string('completionrequiredtime', 'mod_trackedvideo'));
        $mform->addHelpButton($name, 'completionrequiredtime', 'mod_trackedvideo');
        return [$groupname, $name];
    }

    /**
     * Whether the custom completion rule is enabled in the submitted data.
     *
     * @param array $data Submitted data.
     * @return bool
     */
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionrequiredtime' . $suffix])
            || (!empty($data['completionwatchpercentenabled' . $suffix]) && !empty($data['completionwatchpercent' . $suffix]));
    }

    /**
     * An unticked completion rule is not submitted: store it as off.
     *
     * @param stdClass $data Submitted data.
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $automatic = ($data->{'completion' . $suffix} ?? COMPLETION_TRACKING_NONE) == COMPLETION_TRACKING_AUTOMATIC;
            if (empty($data->{'completionrequiredtime' . $suffix})) {
                $data->{'completionrequiredtime' . $suffix} = 0;
            }
            if (!$automatic || empty($data->{'completionwatchpercentenabled' . $suffix})) {
                $data->{'completionwatchpercent' . $suffix} = 0;
            }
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
        } else {
            // Frozen: the stored code is the one that will be used.
            $parsed = embed::parse((string)($this->current->embedcode ?? ''));
        }
        $tracksplayback = $parsed['error'] === null && $parsed['provider'] !== '';

        $suffix = $this->get_suffix();
        $watchon = !empty($data['completionwatchpercentenabled' . $suffix])
            && ($data['completion' . $suffix] ?? COMPLETION_TRACKING_NONE) == COMPLETION_TRACKING_AUTOMATIC;
        if ($watchon) {
            $percent = $data['completionwatchpercent' . $suffix] ?? 0;
            if ((int)$percent < 1 || (int)$percent > 100) {
                $errors['completionwatchpercentgroup' . $suffix] = get_string('watchpercentrange', 'mod_trackedvideo');
            } else if (empty($errors['embedcode']) && !$tracksplayback) {
                $errors['completionwatchpercentgroup' . $suffix] = get_string('watchpercentnoplayback', 'mod_trackedvideo');
            }
        }
        if (isset($data['grade']) && (int)$data['grade'] < 0) {
            $errors['grade'] = get_string('gradepointsonly', 'mod_trackedvideo');
        }
        $bysteps = (int)($data['grademethod'] ?? 0) === gradesteps::METHOD_STEPS;
        if (isset($data['grade']) && (int)$data['grade'] > 0 && $bysteps) {
            $errors += $this->validate_grade_steps($data);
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
        // The share watched is measured against the teacher's duration (the player may refine it by a minute): a
        // learner's browser cannot set the length on its own.
        $graded = isset($data['grade']) && (int)$data['grade'] > 0 && !$bysteps;
        if (empty($errors['durationminutes']) && $tracksplayback && ($watchon || $graded) && (int)$duration <= 0) {
            $errors['durationminutes'] = get_string('durationneeded', 'mod_trackedvideo');
        }
        return $errors;
    }

    /**
     * Check the grade steps: whole minutes and percentages in range, one step per time, and more of the grade for
     * more time.
     *
     * @param array $data Submitted data.
     * @return array Errors keyed by row group (gradestep[i]) or grademethod.
     */
    private function validate_grade_steps(array $data): array {
        $errors = [];
        $minutes = (array)($data['gradestepminutes'] ?? []);
        $percents = (array)($data['gradesteppercent'] ?? []);
        $rows = [];
        foreach ($minutes as $i => $value) {
            $value = trim((string)$value);
            $percent = trim((string)($percents[$i] ?? ''));
            if ($value === '' && $percent === '') {
                continue;
            }
            $valid = preg_match('/^\d+$/', $value) && (int)$value >= 1 && (int)$value <= gradesteps::MAX_MINUTES
                && preg_match('/^\d+$/', $percent) && (int)$percent >= 1 && (int)$percent <= 100;
            if (!$valid) {
                $errors["gradestep[$i]"] = get_string('gradestepinvalid', 'mod_trackedvideo', gradesteps::MAX_MINUTES);
                continue;
            }
            if (isset($rows[(int)$value])) {
                $errors["gradestep[$i]"] = get_string('gradestepduplicate', 'mod_trackedvideo');
                continue;
            }
            $rows[(int)$value] = [$i, (int)$percent];
        }
        if (!$rows && !$errors) {
            $errors['grademethod'] = get_string('gradestepsneeded', 'mod_trackedvideo');
        }
        ksort($rows);
        $previous = 0;
        foreach ($rows as [$i, $percent]) {
            if ($percent <= $previous && !isset($errors["gradestep[$i]"])) {
                $errors["gradestep[$i]"] = get_string('gradestepsrise', 'mod_trackedvideo');
            }
            $previous = max($previous, $percent);
        }
        return $errors;
    }
}
