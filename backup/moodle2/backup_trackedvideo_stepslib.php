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
 * Backup structure step for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines trackedvideo.xml: the instance (embed code, times, completion rule) and, with user data,
 * each learner's credited viewing time. Open viewing sessions are never backed up.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_trackedvideo_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $trackedvideo = new backup_nested_element('trackedvideo', ['id'], [
            'name', 'intro', 'introformat', 'embedcode', 'durationseconds', 'requiredseconds', 'showprogress',
            'completionrequiredtime', 'completionwatchpercent', 'grade', 'grademethod', 'gradesteps', 'playerseconds',
            'revision', 'playersize', 'timecreated', 'timemodified',
        ]);
        $progresses = new backup_nested_element('progresses');
        $progress = new backup_nested_element('progress', ['id'], [
            'userid', 'totalseconds', 'timereached', 'watchedmap', 'watchedseconds', 'playedseconds', 'excessseconds',
            'fallbackseconds', 'unverifiedseconds', 'timewatched', 'watchthreshold', 'timefullywatched', 'gradefloor',
            'lastposition', 'visits', 'views', 'timefirstview', 'timelastview', 'timelastaccess', 'timecreated', 'timemodified',
        ]);
        $trackedvideo->add_child($progresses);
        $progresses->add_child($progress);

        $trackedvideo->set_source_table('trackedvideo', ['id' => backup::VAR_ACTIVITYID]);
        if ($userinfo) {
            $progress->set_source_table('trackedvideo_progress', ['trackedvideoid' => backup::VAR_PARENTID], 'id ASC');
        }
        $progress->annotate_ids('user', 'userid');
        $trackedvideo->annotate_files('mod_trackedvideo', 'intro', null);

        return $this->prepare_activity_structure($trackedvideo);
    }
}
