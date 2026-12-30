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
 * Upgrade steps for mod_trackedvideo.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_trackedvideo_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120101) {
        // Playback tracking (YouTube and Vimeo), the watched-percentage completion rule and the grade.
        // Each field is added only if missing, so the step can run again after a failure halfway (MariaDB DDL is
        // not transactional).
        $table = new xmldb_table('trackedvideo');
        $fields = [
            new xmldb_field(
                'completionwatchpercent',
                XMLDB_TYPE_INTEGER,
                '3',
                null,
                XMLDB_NOTNULL,
                null,
                '0',
                'completionrequiredtime'
            ),
            new xmldb_field('grade', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'completionwatchpercent'),
            new xmldb_field('playerseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'grade'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('trackedvideo_progress');
        $fields = [
            new xmldb_field('watchedmap', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timereached'),
            new xmldb_field('watchedseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'watchedmap'),
            new xmldb_field('playedseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'watchedseconds'),
            new xmldb_field('excessseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'playedseconds'),
            new xmldb_field('timewatched', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'excessseconds'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026120101, 'trackedvideo');
    }

    if ($oldversion < 2026120102) {
        // Resume where the learner left off.
        $table = new xmldb_table('trackedvideo_progress');
        $field = new xmldb_field('lastposition', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timewatched');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120102, 'trackedvideo');
    }

    if ($oldversion < 2026120200) {
        // Grade steps: "watched at least N minutes gives P% of the grade".
        $table = new xmldb_table('trackedvideo');
        $fields = [
            new xmldb_field('grademethod', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'grade'),
            new xmldb_field('gradesteps', XMLDB_TYPE_TEXT, null, null, null, null, null, 'grademethod'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_mod_savepoint(true, 2026120200, 'trackedvideo');
    }

    if ($oldversion < 2026120202) {
        // Page time is the fallback when the player cannot report playback: kept apart from playback.
        $table = new xmldb_table('trackedvideo_progress');
        $field = new xmldb_field('fallbackseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'excessseconds');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // The play-only switch is gone: YouTube and Vimeo always count while the video plays.
        unset_config('countplaying', 'mod_trackedvideo');
        upgrade_mod_savepoint(true, 2026120202, 'trackedvideo');
    }

    if ($oldversion < 2026120203) {
        // Player size, viewing statistics, the threshold a completion was met at, and page time the player could not
        // back up while the fallback is off.
        $additions = [
            'trackedvideo' => [
                new xmldb_field('playersize', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'large', 'playerseconds'),
            ],
            'trackedvideo_progress' => [
                new xmldb_field('unverifiedseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'fallbackseconds'),
                new xmldb_field('watchthreshold', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'timewatched'),
                new xmldb_field('visits', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastposition'),
                new xmldb_field('views', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'visits'),
                new xmldb_field('timefirstview', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'views'),
                new xmldb_field('timelastview', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timefirstview'),
                new xmldb_field('timelastaccess', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timelastview'),
            ],
            'trackedvideo_session' => [
                new xmldb_field('lastplayed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastheartbeat'),
            ],
        ];
        foreach ($additions as $tablename => $fields) {
            $table = new xmldb_table($tablename);
            foreach ($fields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        // Completions met before the threshold was recorded: the activity's threshold now is the best record there is.
        $DB->execute(
            "UPDATE {trackedvideo_progress}
                SET watchthreshold = (SELECT t.completionwatchpercent FROM {trackedvideo} t WHERE t.id = trackedvideoid)
              WHERE timewatched IS NOT NULL"
        );
        upgrade_mod_savepoint(true, 2026120203, 'trackedvideo');
    }

    if ($oldversion < 2026123000) {
        // Replacing the video, and when all of it was watched. Learners who already have get no time: it is not known.
        $additions = [
            'trackedvideo' => [
                new xmldb_field('revision', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1', 'playerseconds'),
            ],
            'trackedvideo_progress' => [
                new xmldb_field('timefullywatched', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'watchthreshold'),
                new xmldb_field('gradefloor', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'timefullywatched'),
            ],
            'trackedvideo_session' => [
                new xmldb_field('revision', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1', 'lastheartbeat'),
            ],
        ];
        foreach ($additions as $tablename => $fields) {
            $table = new xmldb_table($tablename);
            foreach ($fields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        upgrade_mod_savepoint(true, 2026123000, 'trackedvideo');
    }

    return true;
}
