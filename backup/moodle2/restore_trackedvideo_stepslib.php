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
 * Restore structure step for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores trackedvideo.xml. A backup file is input: the values are cleaned as the form does, and the
 * embed code is parsed and checked against the allowed hosts on every render, never printed as is.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_trackedvideo_activity_structure_step extends restore_activity_structure_step {
    /**
     * The paths to process.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('trackedvideo', '/activity/trackedvideo');
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('trackedvideo_progress', '/activity/trackedvideo/progresses/progress');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the instance.
     *
     * @param array $data Element data.
     * @return void
     */
    protected function process_trackedvideo($data) {
        global $DB;
        $data = (object)$data;
        $limit = 10080 * MINSECS;
        $record = (object)[
            'course' => $this->get_courseid(),
            'name' => clean_param(\core_text::substr((string)($data->name ?? ''), 0, 255), PARAM_TEXT),
            'intro' => (string)($data->intro ?? ''),
            'introformat' => (int)($data->introformat ?? FORMAT_HTML),
            'embedcode' => \core_text::substr(trim((string)($data->embedcode ?? '')), 0, \mod_trackedvideo\local\embed::MAX_LENGTH),
            'durationseconds' => min($limit, max(0, (int)($data->durationseconds ?? 0))),
            // As the form: no required time given means the recording duration.
            'requiredseconds' => min($limit, max(0, (int)($data->requiredseconds ?? 0) ?: (int)($data->durationseconds ?? 0))),
            'showprogress' => empty($data->showprogress) ? 0 : 1,
            'completionrequiredtime' => empty($data->completionrequiredtime) ? 0 : 1,
            'completionwatchpercent' => min(100, max(0, (int)($data->completionwatchpercent ?? 0))),
            // Points only, as the form: a scale from another site would need mapping and is not used.
            'grade' => max(0, (int)($data->grade ?? 0)),
            'grademethod' => (int)($data->grademethod ?? 0) === \mod_trackedvideo\local\gradesteps::METHOD_STEPS
                ? \mod_trackedvideo\local\gradesteps::METHOD_STEPS
                : \mod_trackedvideo\local\gradesteps::METHOD_PROPORTIONAL,
            'gradesteps' => \mod_trackedvideo\local\gradesteps::encode(
                \mod_trackedvideo\local\gradesteps::decode($data->gradesteps ?? null)
            ),
            'playerseconds' => min($limit, max(0, (int)($data->playerseconds ?? 0))),
            'revision' => max(1, (int)($data->revision ?? 1)),
            'playersize' => \mod_trackedvideo\local\embed::clean_size((string)($data->playersize ?? '')),
            'timecreated' => (int)($data->timecreated ?? time()),
            'timemodified' => time(),
        ];
        $newid = $DB->insert_record('trackedvideo', $record);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore one learner's viewing time (with user data only).
     *
     * @param array $data Element data.
     * @return void
     */
    protected function process_trackedvideo_progress($data) {
        global $DB;
        $data = (object)$data;
        $userid = (int)$this->get_mappingid('user', $data->userid ?? 0);
        $trackedvideoid = (int)$this->get_new_parentid('trackedvideo');
        if (!$userid || $DB->record_exists('trackedvideo_progress', ['trackedvideoid' => $trackedvideoid, 'userid' => $userid])) {
            return;
        }
        $trackedvideo = $DB->get_record('trackedvideo', ['id' => $trackedvideoid], '*', MUST_EXIST);
        $length = \mod_trackedvideo\local\playback::length($trackedvideo);
        // A backup file is input: keep the map only if it is base64 of no more bits than the video has seconds.
        $map = (string)($data->watchedmap ?? '');
        $bytes = base64_decode($map, true);
        $limit = \mod_trackedvideo\local\playback::limit($trackedvideo);
        if ($map === '' || $bytes === false || strlen($bytes) > intdiv($limit + 7, 8)) {
            $map = null;
        }
        $DB->insert_record('trackedvideo_progress', (object)[
            'trackedvideoid' => $trackedvideoid,
            'userid' => $userid,
            'totalseconds' => max(0, (int)($data->totalseconds ?? 0)),
            'creditedto' => 0,
            'timereached' => empty($data->timereached) ? null : (int)$data->timereached,
            'watchedmap' => $map,
            // Counted again from the map, against the restored activity's length.
            'watchedseconds' => \mod_trackedvideo\local\playback::count((string)$map, $length),
            'playedseconds' => max(0, (int)($data->playedseconds ?? 0)),
            'excessseconds' => max(0, (int)($data->excessseconds ?? 0)),
            'fallbackseconds' => min($limit, max(0, (int)($data->fallbackseconds ?? 0))),
            'unverifiedseconds' => max(0, (int)($data->unverifiedseconds ?? 0)),
            'timewatched' => empty($data->timewatched) ? null : (int)$data->timewatched,
            'watchthreshold' => empty($data->timewatched) ? 0 : min(100, max(0, (int)($data->watchthreshold ?? 0))),
            'timefullywatched' => empty($data->timefullywatched) ? null : (int)$data->timefullywatched,
            'gradefloor' => min(100, max(0, (int)($data->gradefloor ?? 0))),
            'lastposition' => min($limit, max(0, (int)($data->lastposition ?? 0))),
            'visits' => max(0, (int)($data->visits ?? 0)),
            'views' => max(0, (int)($data->views ?? 0)),
            'timefirstview' => empty($data->timefirstview) ? null : (int)$data->timefirstview,
            'timelastview' => empty($data->timelastview) ? null : (int)$data->timelastview,
            'timelastaccess' => empty($data->timelastaccess) ? null : (int)$data->timelastaccess,
            'timecreated' => (int)($data->timecreated ?? time()),
            'timemodified' => (int)($data->timemodified ?? time()),
        ]);
    }

    /**
     * Restore the intro files.
     *
     * @return void
     */
    protected function after_execute() {
        $this->add_related_files('mod_trackedvideo', 'intro', null);
    }
}
