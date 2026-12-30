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

namespace mod_trackedvideo\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for mod_trackedvideo: credited viewing time and open viewing sessions, per activity.
 *
 * The embedded video is served by an external provider chosen by the teacher; the site's arrangements
 * with that provider cover what it receives (declared as an external location link).
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables holding user data, keyed by trackedvideoid and userid. */
    private const TABLES = ['trackedvideo_progress', 'trackedvideo_session'];

    /**
     * Describe the personal data stored.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('trackedvideo_progress', [
            'userid' => 'privacy:metadata:progress:userid',
            'totalseconds' => 'privacy:metadata:progress:totalseconds',
            'creditedto' => 'privacy:metadata:progress:creditedto',
            'timereached' => 'privacy:metadata:progress:timereached',
            'watchedmap' => 'privacy:metadata:progress:watchedmap',
            'watchedseconds' => 'privacy:metadata:progress:watchedseconds',
            'playedseconds' => 'privacy:metadata:progress:playedseconds',
            'excessseconds' => 'privacy:metadata:progress:excessseconds',
            'fallbackseconds' => 'privacy:metadata:progress:fallbackseconds',
            'unverifiedseconds' => 'privacy:metadata:progress:unverifiedseconds',
            'timewatched' => 'privacy:metadata:progress:timewatched',
            'watchthreshold' => 'privacy:metadata:progress:watchthreshold',
            'timefullywatched' => 'privacy:metadata:progress:timefullywatched',
            'gradefloor' => 'privacy:metadata:progress:gradefloor',
            'lastposition' => 'privacy:metadata:progress:lastposition',
            'visits' => 'privacy:metadata:progress:visits',
            'views' => 'privacy:metadata:progress:views',
            'timefirstview' => 'privacy:metadata:progress:timefirstview',
            'timelastview' => 'privacy:metadata:progress:timelastview',
            'timelastaccess' => 'privacy:metadata:progress:timelastaccess',
            'timecreated' => 'privacy:metadata:progress:timecreated',
            'timemodified' => 'privacy:metadata:progress:timemodified',
        ], 'privacy:metadata:progress');
        $collection->add_database_table('trackedvideo_session', [
            'userid' => 'privacy:metadata:session:userid',
            'token' => 'privacy:metadata:session:token',
            'lastseq' => 'privacy:metadata:session:lastseq',
            'lastheartbeat' => 'privacy:metadata:session:lastheartbeat',
            'revision' => 'privacy:metadata:session:revision',
            'lastplayed' => 'privacy:metadata:session:lastplayed',
            'timecreated' => 'privacy:metadata:session:timecreated',
        ], 'privacy:metadata:session');
        $collection->add_external_location_link('videoprovider', [
            'ipaddress' => 'privacy:metadata:videoprovider:ipaddress',
            'playback' => 'privacy:metadata:videoprovider:playback',
        ], 'privacy:metadata:videoprovider');
        return $collection;
    }

    /**
     * Module contexts where the user has viewing time or sessions.
     *
     * @param int $userid User id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'trackedvideo', 'userid' => $userid];
        foreach (self::TABLES as $table) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {" . $table . "} t ON t.trackedvideoid = cm.instance
                     WHERE t.userid = :userid";
            $contextlist->add_from_sql($sql, $params);
        }
        return $contextlist;
    }

    /**
     * Users who have data in a context.
     *
     * @param userlist $userlist The userlist to fill.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }
        $params = ['modname' => 'trackedvideo', 'cmid' => $context->instanceid];
        foreach (self::TABLES as $table) {
            $sql = "SELECT t.userid
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {" . $table . "} t ON t.trackedvideoid = cm.instance
                     WHERE cm.id = :cmid";
            $userlist->add_from_sql('userid', $sql, $params);
        }
    }

    /**
     * Export the user's viewing time and sessions.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::get_instanceid($context);
            if (!$instanceid) {
                continue;
            }
            $progress = $DB->get_record('trackedvideo_progress', ['trackedvideoid' => $instanceid, 'userid' => $userid]);
            $sessions = $DB->get_records(
                'trackedvideo_session',
                ['trackedvideoid' => $instanceid, 'userid' => $userid],
                'timecreated ASC, id ASC'
            );
            if (!$progress && !$sessions) {
                continue;
            }
            $data = helper::get_context_data($context, $contextlist->get_user());
            helper::export_context_files($context, $contextlist->get_user());
            if ($progress) {
                $data->viewingtime = (object)[
                    'totalseconds' => (int)$progress->totalseconds,
                    'creditedto' => transform::datetime($progress->creditedto),
                    'timereached' => $progress->timereached ? transform::datetime($progress->timereached) : null,
                    'watchedranges' => array_map(
                        fn($range) => $range[0] . '-' . $range[1],
                        \mod_trackedvideo\local\playback::ranges((string)$progress->watchedmap)
                    ),
                    'watchedseconds' => (int)$progress->watchedseconds,
                    'playedseconds' => (int)$progress->playedseconds,
                    'excessseconds' => (int)$progress->excessseconds,
                    'fallbackseconds' => (int)$progress->fallbackseconds,
                    'unverifiedseconds' => (int)$progress->unverifiedseconds,
                    'timewatched' => $progress->timewatched ? transform::datetime($progress->timewatched) : null,
                    'watchthreshold' => (int)$progress->watchthreshold,
                    'timefullywatched' => $progress->timefullywatched
                        ? transform::datetime($progress->timefullywatched) : null,
                    'gradefloor' => (int)$progress->gradefloor,
                    'lastposition' => (int)$progress->lastposition,
                    'visits' => (int)$progress->visits,
                    'views' => (int)$progress->views,
                    'timefirstview' => $progress->timefirstview ? transform::datetime($progress->timefirstview) : null,
                    'timelastview' => $progress->timelastview ? transform::datetime($progress->timelastview) : null,
                    'timelastaccess' => $progress->timelastaccess ? transform::datetime($progress->timelastaccess) : null,
                    'timecreated' => transform::datetime($progress->timecreated),
                    'timemodified' => transform::datetime($progress->timemodified),
                ];
            }
            $data->sessions = [];
            foreach ($sessions as $session) {
                // The token is a credential for crediting time; it is not exported.
                $data->sessions[] = (object)[
                    'lastseq' => (int)$session->lastseq,
                    'lastheartbeat' => transform::datetime($session->lastheartbeat),
                    'revision' => (int)$session->revision,
                    'lastplayed' => $session->lastplayed ? transform::datetime($session->lastplayed) : null,
                    'timecreated' => transform::datetime($session->timecreated),
                ];
            }
            writer::with_context($context)->export_data([], $data);
        }
    }

    /**
     * Delete everyone's data in a context.
     *
     * @param context $context The context.
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        $instanceid = self::get_instanceid($context);
        if (!$instanceid) {
            return;
        }
        foreach (self::TABLES as $table) {
            $DB->delete_records($table, ['trackedvideoid' => $instanceid]);
        }
    }

    /**
     * Delete one user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::get_instanceid($context);
            if (!$instanceid) {
                continue;
            }
            foreach (self::TABLES as $table) {
                $DB->delete_records($table, ['trackedvideoid' => $instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete several users' data in one context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $instanceid = self::get_instanceid($userlist->get_context());
        $userids = $userlist->get_userids();
        if (!$instanceid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['tvid'] = $instanceid;
        foreach (self::TABLES as $table) {
            $DB->delete_records_select($table, "trackedvideoid = :tvid AND userid $insql", $params);
        }
    }

    /**
     * The trackedvideo instance id of a module context, or 0.
     *
     * @param context $context The context.
     * @return int
     */
    private static function get_instanceid(context $context): int {
        if (!$context instanceof context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('trackedvideo', $context->instanceid);
        return $cm ? (int)$cm->instance : 0;
    }
}
