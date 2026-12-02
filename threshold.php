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
 * Change the watched percentage the completion rule requires, without unlocking completion. Learners who already met
 * the rule keep their completion; learners who meet a lower percentage become complete.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use mod_trackedvideo\form\threshold_form;
use mod_trackedvideo\local\tracker;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'trackedvideo');
$trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/trackedvideo:managecompletion', $context);
require_capability('moodle/course:manageactivities', $context);

$url = new moodle_url('/mod/trackedvideo/threshold.php', ['id' => $cm->id]);
$reporturl = new moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('changethreshold', 'mod_trackedvideo'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->activityheader->disable();

if ((int)$trackedvideo->completionwatchpercent <= 0) {
    redirect($reporturl, get_string('thresholdnorule', 'mod_trackedvideo'), null, \core\output\notification::NOTIFY_WARNING);
}

$met = $DB->count_records_select(
    'trackedvideo_progress',
    'trackedvideoid = ? AND timewatched IS NOT NULL',
    [$trackedvideo->id]
);
$form = new threshold_form($url, ['current' => (int)$trackedvideo->completionwatchpercent, 'learners' => $met]);
$form->set_data(['id' => $cm->id, 'percent' => (int)$trackedvideo->completionwatchpercent]);
if ($form->is_cancelled()) {
    redirect($reporturl);
}
if ($data = $form->get_data()) {
    $count = tracker::change_threshold($trackedvideo, $cm, (int)$data->percent);
    redirect(
        $reporturl,
        get_string('thresholdchanged', 'mod_trackedvideo', (object)['percent' => (int)$data->percent, 'count' => $count]),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($trackedvideo->name, true, ['context' => $context]));
echo $OUTPUT->heading(get_string('changethreshold', 'mod_trackedvideo'), 3);
echo html_writer::tag('p', get_string('thresholdexplained', 'mod_trackedvideo'), ['class' => 'text-muted']);
$form->display();
echo $OUTPUT->footer();
