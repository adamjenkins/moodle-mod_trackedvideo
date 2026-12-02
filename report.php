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
 * Viewing report for one tracked video: page time and completion of every learner, CSV export, reset.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/tablelib.php');

use mod_trackedvideo\local\report_access;
use mod_trackedvideo\local\tracker;
use mod_trackedvideo\output\report_table;

$id = required_param('id', PARAM_INT);
$filter = optional_param('status', report_table::FILTER_ALL, PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'trackedvideo');
$trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/trackedvideo:viewreports', $context);

if (!in_array($filter, [report_table::FILTER_ALL, report_table::FILTER_COMPLETE, report_table::FILTER_INCOMPLETE], true)) {
    $filter = report_table::FILTER_ALL;
}
$url = new moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]);
if ($filter !== report_table::FILTER_ALL) {
    $url->param('status', $filter);
}
$PAGE->set_url($url);
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('report', 'mod_trackedvideo'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->activityheader->disable();

// Groups: in separate groups mode a teacher without accessallgroups sees only their own groups.
$access = new report_access($cm, $context);
$groupid = $access->groupid;
$nogroup = $access->nogroup;

// Reset one learner's time (userid) or everyone's (userid 0), after confirmation.
if ($action === 'reset') {
    require_capability('mod/trackedvideo:resetprogress', $context);
    $userid = optional_param('userid', 0, PARAM_INT);
    $returnurl = new moodle_url($url);
    if ($userid) {
        // Only a learner this teacher may see in the report.
        if (!$access->can_reset_user($userid)) {
            throw new moodle_exception('nopermissions', 'error', $returnurl, get_string('resetuser', 'mod_trackedvideo'));
        }
        $user = core_user::get_user($userid, '*', MUST_EXIST);
    } else if (!$access->can_reset_all()) {
        throw new moodle_exception('nopermissions', 'error', $returnurl, get_string('resetall', 'mod_trackedvideo'));
    }
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $count = tracker::reset($trackedvideo, $cm, $userid ?: null);
        redirect($returnurl, get_string('resetdone', 'mod_trackedvideo', $count), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    $message = get_string('resetallconfirm', 'mod_trackedvideo');
    if ($userid) {
        $username = s(fullname($user, has_capability('moodle/site:viewfullnames', $context)));
        $message = get_string('resetuserconfirm', 'mod_trackedvideo', $username);
    }
    $confirmurl = new moodle_url($url, ['action' => 'reset', 'userid' => $userid, 'confirm' => 1, 'sesskey' => sesskey()]);
    echo $OUTPUT->confirm($message, $confirmurl, $returnurl);
    echo $OUTPUT->footer();
    die();
}

$table = new report_table($trackedvideo, $cm, $groupid, $filter, $url);
$filename = clean_filename(
    format_string($trackedvideo->name, true, ['context' => $context, 'escape' => false]) . '-' .
        get_string('report', 'mod_trackedvideo')
);
$downloading = !$nogroup && $table->is_downloading($download, $filename, get_string('report', 'mod_trackedvideo'));
$event = \mod_trackedvideo\event\report_viewed::create([
    'objectid' => $trackedvideo->id,
    'context' => $context,
    'other' => ['download' => $downloading ? $download : ''],
]);
$event->add_record_snapshot('trackedvideo', $trackedvideo);
$event->trigger();
if ($downloading) {
    $table->out(0, false);
    die();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($trackedvideo->name, true, ['context' => $context]));
echo $OUTPUT->heading(get_string('report', 'mod_trackedvideo'), 3);
$countnote = tracker::count_note(\mod_trackedvideo\local\playback::tracks_playback($trackedvideo));
echo html_writer::tag('p', get_string('pagetimeexplained', 'mod_trackedvideo') . ' ' . $countnote, ['class' => 'text-muted']);
if (\mod_trackedvideo\local\playback::tracks_playback($trackedvideo)) {
    echo html_writer::tag('p', get_string('watchedexplained', 'mod_trackedvideo'), ['class' => 'text-muted']);
    echo html_writer::tag('p', get_string('viewsexplained', 'mod_trackedvideo'), ['class' => 'text-muted']);
    echo html_writer::tag('p', get_string('checkexplained', 'mod_trackedvideo'), ['class' => 'text-muted']);
}
if (!tracker::has_player($trackedvideo)) {
    $parsed = \mod_trackedvideo\local\embed::parse((string)$trackedvideo->embedcode);
    echo $OUTPUT->notification(
        get_string('noplayerteacher', 'mod_trackedvideo', get_string($parsed['error'], 'mod_trackedvideo', $parsed['errorparam'])),
        \core\output\notification::NOTIFY_WARNING
    );
}

echo html_writer::start_div('d-flex flex-wrap align-items-center gap-3 mb-3');
groups_print_activity_menu($cm, $url);
$options = [
    report_table::FILTER_ALL => get_string('filterall', 'mod_trackedvideo'),
    report_table::FILTER_COMPLETE => get_string('complete', 'mod_trackedvideo'),
    report_table::FILTER_INCOMPLETE => get_string('incomplete', 'mod_trackedvideo'),
];
$select = new single_select(new moodle_url('/mod/trackedvideo/report.php', ['id' => $cm->id]), 'status', $options, $filter, null);
$select->set_label(get_string('filterstatus', 'mod_trackedvideo'));
echo $OUTPUT->render($select);
echo html_writer::end_div();

if ($nogroup) {
    echo $OUTPUT->notification(get_string('notingroup'), \core\output\notification::NOTIFY_INFO);
} else {
    $table->show_download_buttons_at([TABLE_P_BOTTOM]);
    $table->out(50, true);
    echo html_writer::start_div('d-flex flex-wrap gap-2');
    if ($access->can_reset_all() && tracker::count_learners_with_time($trackedvideo, $context) > 0) {
        $reseturl = new moodle_url($url, ['action' => 'reset', 'userid' => 0]);
        echo $OUTPUT->single_button($reseturl, get_string('resetall', 'mod_trackedvideo'), 'get');
    }
    if ((int)$trackedvideo->completionwatchpercent > 0 && tracker::can_change_threshold($context)) {
        $thresholdurl = new moodle_url('/mod/trackedvideo/threshold.php', ['id' => $cm->id]);
        echo $OUTPUT->single_button($thresholdurl, get_string('changethreshold', 'mod_trackedvideo'), 'get');
    }
    echo html_writer::end_div();

    // Which parts of the video were played: the share of each part, over all learners and over those who played.
    if (\mod_trackedvideo\local\playback::tracks_playback($trackedvideo)) {
        $parts = tracker::played_parts($trackedvideo, $context, $groupid);
        if ($parts['bins'] && $parts['viewers'] > 0) {
            echo $OUTPUT->heading(get_string('playedparts', 'mod_trackedvideo'), 3, 'mt-4');
            echo html_writer::tag('p', get_string('playedpartsexplained', 'mod_trackedvideo', (object)[
                'bin' => format_float(\mod_trackedvideo\local\playback::bin_seconds(
                    \mod_trackedvideo\local\playback::length($trackedvideo)
                ) / MINSECS, 0),
                'learners' => $parts['learners'],
                'viewers' => $parts['viewers'],
            ]), ['class' => 'text-muted']);
            $labels = [];
            $all = [];
            $viewers = [];
            foreach ($parts['bins'] as $bin) {
                $labels[] = \mod_trackedvideo\local\playback::format_time($bin['start']) . '-' .
                    \mod_trackedvideo\local\playback::format_time($bin['end']);
                $all[] = $parts['learners'] > 0 ? round($bin['played'] * 100 / $parts['learners'], 1) : 0;
                $viewers[] = round($bin['played'] * 100 / $parts['viewers'], 1);
            }
            $chart = new \core\chart_bar();
            $chart->set_labels($labels);
            $chart->add_series(new \core\chart_series(
                get_string('playedpartsall', 'mod_trackedvideo', $parts['learners']),
                $all
            ));
            $chart->add_series(new \core\chart_series(
                get_string('playedpartsviewers', 'mod_trackedvideo', $parts['viewers']),
                $viewers
            ));
            $yaxis = new \core\chart_axis();
            $yaxis->set_min(0);
            $yaxis->set_max(100);
            $yaxis->set_label(get_string('playedpartsaxis', 'mod_trackedvideo'));
            $chart->set_yaxis($yaxis);
            $xaxis = new \core\chart_axis();
            $xaxis->set_label(get_string('playedpartspart', 'mod_trackedvideo'));
            $chart->set_xaxis($xaxis);
            echo $OUTPUT->render($chart);
        }
    }
}
echo $OUTPUT->footer();
