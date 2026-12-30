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
 * Shows the embedded video and records the time the page is open.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_trackedvideo\local\playback;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'trackedvideo');
$trackedvideo = $DB->get_record('trackedvideo', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/trackedvideo:view', $context);

trackedvideo_view($trackedvideo, $course, $cm, $context);

$PAGE->set_url('/mod/trackedvideo/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($course->shortname) . ': ' . format_string($trackedvideo->name));
$PAGE->set_heading(format_string($course->fullname));

$tracked = \mod_trackedvideo\local\tracker::is_trackable($context);
$page = new \mod_trackedvideo\output\view_page($trackedvideo, $cm, $tracked);
// Time is counted only while the page shows a video.
if ($tracked && \mod_trackedvideo\local\tracker::has_player($trackedvideo)) {
    $PAGE->requires->js_call_amd('mod_trackedvideo/tracker', 'init', [
        (int)$cm->id,
        \mod_trackedvideo\local\tracker::HEARTBEAT_SECONDS,
        \mod_trackedvideo\local\embed::parse((string)$trackedvideo->embedcode)['provider'],
        [
            'visibleonly' => playback::enabled(playback::FEATURE_COUNTVISIBLE),
            'fallback' => playback::enabled(playback::FEATURE_PAGEFALLBACK),
        ],
        (int)$trackedvideo->revision,
    ]);
}

echo $OUTPUT->header();
echo $OUTPUT->render($page);
echo $OUTPUT->footer();
