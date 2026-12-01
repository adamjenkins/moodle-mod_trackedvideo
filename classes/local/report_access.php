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

namespace mod_trackedvideo\local;

/**
 * Who may see and reset whom on the viewing report, with separate groups applied.
 *
 * The report's population is the activity's learners (tracker::learners_sql()); in separate groups mode a
 * teacher without moodle/site:accessallgroups sees, downloads and resets only their current group.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_access {
    /** @var int Group shown (0 = everyone the user may see). */
    public readonly int $groupid;

    /** @var bool Whether the user may see every group. */
    public readonly bool $canseeall;

    /** @var bool Separate groups, no access to all groups, and no group of their own: nothing to show. */
    public readonly bool $nogroup;

    /**
     * Work out the current user's group scope (reads the group menu's choice from the request or session).
     *
     * @param \cm_info $cm Course module.
     * @param \context_module $context Activity context.
     */
    public function __construct(
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var \context_module Activity context. */
        protected \context_module $context
    ) {
        $groupmode = groups_get_activity_groupmode($cm);
        $this->groupid = (int)groups_get_activity_group($cm, true);
        $this->canseeall = $groupmode != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
        $this->nogroup = !$this->canseeall && $this->groupid === 0;
    }

    /**
     * Whether the current user may reset one user's time: resetprogress, and a learner the report would show them.
     *
     * @param int $userid The learner.
     * @return bool
     */
    public function can_reset_user(int $userid): bool {
        if (!has_capability('mod/trackedvideo:resetprogress', $this->context) || $this->nogroup) {
            return false;
        }
        if (!is_enrolled($this->context, $userid, 'moodle/course:isincompletionreports', true)) {
            return false;
        }
        return $this->canseeall || groups_is_member($this->groupid, $userid);
    }

    /**
     * Whether the current user may reset everyone's time (needs every group).
     *
     * @return bool
     */
    public function can_reset_all(): bool {
        return $this->canseeall && has_capability('mod/trackedvideo:resetprogress', $this->context);
    }
}
