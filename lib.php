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
 * Library of functions for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_trackedvideo\local\embed;
use mod_trackedvideo\local\gradesteps;
use mod_trackedvideo\local\tracker;

/**
 * Features supported by this module.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True/false for known features, null otherwise.
 */
function trackedvideo_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Copy the instance settings from the form data onto a record.
 *
 * The required time defaults to the recording duration when it is left empty.
 *
 * @param stdClass $data Form data (minutes).
 * @return stdClass Record fields (seconds).
 */
function trackedvideo_settings_from_form(stdClass $data): stdClass {
    $duration = max(0, (int)($data->durationminutes ?? 0));
    $required = max(0, (int)($data->requiredminutes ?? 0));
    if ($required === 0) {
        $required = $duration;
    }
    return (object)[
        'durationseconds' => $duration * MINSECS,
        'requiredseconds' => $required * MINSECS,
        'showprogress' => empty($data->showprogress) ? 0 : 1,
        'playersize' => isset($data->playersize)
            ? \mod_trackedvideo\local\embed::clean_size((string)$data->playersize)
            : \mod_trackedvideo\local\embed::default_size(),
        'completionrequiredtime' => empty($data->completionrequiredtime) ? 0 : 1,
        'completionwatchpercent' => min(100, max(0, (int)($data->completionwatchpercent ?? 0))),
        // Points only (the form refuses scales): a percentage of the video maps onto points, not onto a scale.
        'grade' => max(0, (int)($data->grade ?? 0)),
        'grademethod' => (int)($data->grademethod ?? 0) === gradesteps::METHOD_STEPS
            ? gradesteps::METHOD_STEPS : gradesteps::METHOD_PROPORTIONAL,
        // The form's rows; otherwise steps already stored as JSON (data generator, web services).
        'gradesteps' => isset($data->gradestepminutes)
            ? gradesteps::encode(gradesteps::from_form((array)$data->gradestepminutes, (array)($data->gradesteppercent ?? [])))
            : gradesteps::encode(gradesteps::decode($data->gradesteps ?? null)),
    ];
}

/**
 * Create a new instance.
 *
 * @param stdClass $data Form data.
 * @param mod_trackedvideo_mod_form|null $mform
 * @return int New instance id.
 */
function trackedvideo_add_instance($data, $mform = null) {
    global $DB;
    $now = time();
    $record = trackedvideo_settings_from_form($data);
    $record->course = $data->course;
    $record->name = $data->name;
    $record->intro = $data->intro ?? '';
    $record->introformat = $data->introformat ?? FORMAT_HTML;
    $record->embedcode = trim((string)($data->embedcode ?? ''));
    $record->timecreated = $now;
    $record->timemodified = $now;
    $record->id = (int)$DB->insert_record('trackedvideo', $record);
    $record->cmidnumber = $data->cmidnumber ?? '';
    trackedvideo_grade_item_update($record);
    return $record->id;
}

/**
 * Update an instance. Existing viewing time is kept; learners who already met the requirement keep it. When the video is
 * replaced by another one, what they watched of the old one is cleared (tracker::replace_video()).
 *
 * @param stdClass $data Form data.
 * @param mod_trackedvideo_mod_form|null $mform
 * @return bool
 */
function trackedvideo_update_instance($data, $mform = null) {
    global $DB;
    $record = trackedvideo_settings_from_form($data);
    $record->id = $data->instance;
    $record->name = $data->name;
    $record->intro = $data->intro ?? '';
    $record->introformat = $data->introformat ?? FORMAT_HTML;
    // A teacher without mod/trackedvideo:manage sees the embed code frozen; formslib still hands back the stored
    // value, and it is not written.
    $context = context_module::instance($data->coursemodule);
    if (isset($data->embedcode) && has_capability('mod/trackedvideo:manage', $context)) {
        $record->embedcode = trim((string)$data->embedcode);
    }
    $record->timemodified = time();
    $old = $DB->get_record('trackedvideo', ['id' => $record->id], '*', MUST_EXIST);
    // Another video, not the same one with other embed code: what learners watched of the old one no longer counts.
    $replaced = isset($record->embedcode) && embed::identity($record->embedcode) !== embed::identity((string)$old->embedcode);
    $transaction = $DB->start_delegated_transaction();
    if ($replaced) {
        tracker::replace_video((int)$record->id);
    }
    $DB->update_record('trackedvideo', $record);
    $transaction->allow_commit();

    $trackedvideo = $DB->get_record('trackedvideo', ['id' => $record->id], '*', MUST_EXIST);
    $cm = get_fast_modinfo($trackedvideo->course)->get_cm($data->coursemodule);
    tracker::apply_requirement($trackedvideo, $cm);
    if (!$replaced) {
        tracker::apply_length($old, $trackedvideo, $cm);
    }
    $trackedvideo->cmidnumber = $data->cmidnumber ?? $cm->idnumber;
    trackedvideo_grade_item_update($trackedvideo);
    trackedvideo_update_grades($trackedvideo);
    return true;
}

/**
 * Delete an instance and its viewing data.
 *
 * @param int $id Instance id.
 * @return bool
 */
function trackedvideo_delete_instance($id) {
    global $DB;
    if (!$trackedvideo = $DB->get_record('trackedvideo', ['id' => $id])) {
        return false;
    }
    trackedvideo_grade_item_delete($trackedvideo);
    $DB->delete_records('trackedvideo_session', ['trackedvideoid' => $id]);
    $DB->delete_records('trackedvideo_progress', ['trackedvideoid' => $id]);
    $DB->delete_records('trackedvideo', ['id' => $id]);
    return true;
}

/**
 * Mark the activity viewed (completion + event).
 *
 * @param stdClass $trackedvideo
 * @param stdClass $course
 * @param stdClass|cm_info $cm
 * @param context_module $context
 */
function trackedvideo_view($trackedvideo, $course, $cm, $context) {
    global $CFG;
    require_once($CFG->libdir . '/completionlib.php');
    $event = \mod_trackedvideo\event\course_module_viewed::create([
        'objectid' => $trackedvideo->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('trackedvideo', $trackedvideo);
    $event->trigger();
    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

/**
 * Course module information cached in modinfo: the custom completion rule.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function trackedvideo_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, completionrequiredtime, completionwatchpercent';
    if (!$trackedvideo = $DB->get_record('trackedvideo', ['id' => $coursemodule->instance], $fields)) {
        return false;
    }
    $result = new cached_cm_info();
    $result->name = $trackedvideo->name;
    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('trackedvideo', $trackedvideo, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionrequiredtime'] = $trackedvideo->completionrequiredtime;
        $result->customdata['customcompletionrules']['completionwatchpercent'] = $trackedvideo->completionwatchpercent;
    }
    return $result;
}

/**
 * Human-readable descriptions of the active custom completion rules.
 *
 * @param cm_info|stdClass $cm Object with ->completion and ->customdata['customcompletionrules'].
 * @return array
 */
function mod_trackedvideo_get_completion_active_rule_descriptions($cm) {
    if (empty($cm->customdata['customcompletionrules']) || $cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
        return [];
    }
    $descriptions = [];
    foreach ($cm->customdata['customcompletionrules'] as $key => $value) {
        if ($key === 'completionrequiredtime' && !empty($value)) {
            $descriptions[] = get_string('completionrequiredtime', 'mod_trackedvideo');
        }
        if ($key === 'completionwatchpercent' && !empty($value)) {
            $descriptions[] = get_string('completiondetail:watchpercent', 'mod_trackedvideo', (int)$value);
        }
    }
    return $descriptions;
}

/**
 * Add the viewing report to the activity's secondary navigation.
 *
 * @param settings_navigation $settingsnav
 * @param navigation_node $node The module's settings node.
 */
function trackedvideo_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $node) {
    $cm = $settingsnav->get_page()->cm;
    if (!$cm) {
        return;
    }
    $context = context_module::instance($cm->id);
    if (has_capability('mod/trackedvideo:viewreports', $context)) {
        $node->add(
            get_string('report', 'mod_trackedvideo'),
            new moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_trackedvideo_report',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Course reset form elements.
 *
 * @param MoodleQuickForm $mform
 */
function trackedvideo_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'trackedvideoheader', get_string('modulenameplural', 'mod_trackedvideo'));
    $mform->addElement('advcheckbox', 'reset_trackedvideo_progress', get_string('resetcourseprogress', 'mod_trackedvideo'));
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course
 * @return array
 */
function trackedvideo_reset_course_form_defaults($course) {
    return ['reset_trackedvideo_progress' => 1];
}

/**
 * Reset user data: every learner's viewing time and open sessions on every tracked video in the course.
 *
 * Activity completion is not changed here: the course reset's own "Remove completion data" option
 * clears it.
 *
 * @param stdClass $data
 * @return array Status items.
 */
function trackedvideo_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_trackedvideo_progress)) {
        $ids = $DB->get_fieldset_select('trackedvideo', 'id', 'course = ?', [$data->courseid]);
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids);
            $DB->delete_records_select('trackedvideo_session', "trackedvideoid $insql", $params);
            $DB->delete_records_select('trackedvideo_progress', "trackedvideoid $insql", $params);
        }
        // The grades came from the deleted progress; the course reset's own "Delete all grades" clears them too.
        if (empty($data->reset_gradebook_grades)) {
            trackedvideo_reset_gradebook($data->courseid);
        }
        $status[] = [
            'component' => get_string('modulenameplural', 'mod_trackedvideo'),
            'item' => get_string('resetcourseprogress', 'mod_trackedvideo'),
            'error' => false,
        ];
    }
    return $status;
}

/**
 * Create or update the grade item of an instance.
 *
 * @param stdClass $trackedvideo Instance record, with cmidnumber when known.
 * @param array|object|string|null $grades Grades to write, 'reset' to delete them all, or null.
 * @return int GRADE_UPDATE_OK or another GRADE_UPDATE_ constant.
 */
function trackedvideo_grade_item_update($trackedvideo, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $item = ['itemname' => clean_param($trackedvideo->name, PARAM_NOTAGS)];
    if (!empty($trackedvideo->cmidnumber)) {
        $item['idnumber'] = $trackedvideo->cmidnumber;
    }
    if ((int)($trackedvideo->grade ?? 0) > 0) {
        $item['gradetype'] = GRADE_TYPE_VALUE;
        $item['grademax'] = (int)$trackedvideo->grade;
        $item['grademin'] = 0;
    } else {
        $item['gradetype'] = GRADE_TYPE_NONE;
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/trackedvideo', $trackedvideo->course, 'mod', 'trackedvideo', $trackedvideo->id, 0, $grades, $item);
}

/**
 * Delete the grade item of an instance.
 *
 * @param stdClass $trackedvideo Instance record.
 * @return int GRADE_UPDATE_OK or another GRADE_UPDATE_ constant.
 */
function trackedvideo_grade_item_delete($trackedvideo) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update(
        'mod/trackedvideo',
        $trackedvideo->course,
        'mod',
        'trackedvideo',
        $trackedvideo->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Grades of one user or of everyone with progress: the grade percentage (tracker::grade_percent()) of the
 * maximum grade.
 *
 * @param stdClass $trackedvideo Instance record.
 * @param int $userid One user, or 0 for everyone.
 * @return array Grade objects (userid, rawgrade) keyed by user id.
 */
function trackedvideo_get_user_grades($trackedvideo, $userid = 0) {
    global $DB;
    $conditions = ['trackedvideoid' => $trackedvideo->id];
    if ($userid) {
        $conditions['userid'] = $userid;
    }
    $max = (int)($trackedvideo->grade ?? 0);
    $tracksplayback = \mod_trackedvideo\local\playback::tracks_playback($trackedvideo);
    $grades = [];
    foreach ($DB->get_records('trackedvideo_progress', $conditions) as $progress) {
        $percent = tracker::grade_percent($trackedvideo, $progress, $tracksplayback);
        $grades[(int)$progress->userid] = (object)[
            'userid' => (int)$progress->userid,
            'rawgrade' => round($max * $percent / 100, 2),
        ];
    }
    return $grades;
}

/**
 * Send grades to the gradebook (no grade for a user without progress).
 *
 * @param stdClass $trackedvideo Instance record, with cmidnumber when known.
 * @param int $userid One user, or 0 for everyone.
 * @param bool $nullifnone Send an empty grade for a user without progress.
 */
function trackedvideo_update_grades($trackedvideo, $userid = 0, $nullifnone = true) {
    if ((int)($trackedvideo->grade ?? 0) <= 0) {
        trackedvideo_grade_item_update($trackedvideo);
        return;
    }
    $grades = trackedvideo_get_user_grades($trackedvideo, $userid);
    if ($userid && !$grades && $nullifnone) {
        $grades = [$userid => (object)['userid' => $userid, 'rawgrade' => null]];
    }
    trackedvideo_grade_item_update($trackedvideo, $grades ?: null);
}

/**
 * A new maximum grade: the grades are worked out again from the viewing data (they are a share of the maximum).
 *
 * @param stdClass $course Course.
 * @param stdClass|cm_info $cm Course module.
 * @param float $oldmin Old minimum grade.
 * @param float $oldmax Old maximum grade.
 * @param float $newmin New minimum grade.
 * @param float $newmax New maximum grade.
 * @return bool
 */
function trackedvideo_rescale_activity_grades($course, $cm, $oldmin, $oldmax, $newmin, $newmax) {
    global $DB;
    $trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', MUST_EXIST);
    $trackedvideo->cmidnumber = $cm->idnumber;
    trackedvideo_update_grades($trackedvideo);
    return true;
}

/**
 * Delete the grades of every tracked video in a course (course reset).
 *
 * @param int $courseid Course id.
 * @param string $type Unused.
 */
function trackedvideo_reset_gradebook($courseid, $type = '') {
    global $DB;
    $sql = "SELECT t.*, cm.idnumber AS cmidnumber
              FROM {trackedvideo} t
              JOIN {course_modules} cm ON cm.instance = t.id
              JOIN {modules} m ON m.id = cm.module AND m.name = 'trackedvideo'
             WHERE t.course = ?";
    foreach ($DB->get_records_sql($sql, [$courseid]) as $trackedvideo) {
        trackedvideo_grade_item_update($trackedvideo, 'reset');
    }
}
