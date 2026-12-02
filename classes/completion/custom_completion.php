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

declare(strict_types=1);

namespace mod_trackedvideo\completion;

use core_completion\activity_custom_completion;
use mod_trackedvideo\local\tracker;

/**
 * Custom completion rules: the learner has spent the required time on the activity page; the learner has
 * watched the required percentage of the video (YouTube and Vimeo players).
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * Fetches the completion state for a given completion rule.
     *
     * Once met, the rule stays met (timereached) even if the requirement is raised later.
     *
     * @param string $rule The completion rule.
     * @return int The completion state.
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $trackedvideo = $DB->get_record('trackedvideo', ['id' => $this->cm->instance], '*', MUST_EXIST);
        $progress = $DB->get_record(
            'trackedvideo_progress',
            ['trackedvideoid' => $this->cm->instance, 'userid' => $this->userid],
            'totalseconds, timereached, watchedseconds, fallbackseconds, timewatched'
        );
        if (!$progress) {
            return COMPLETION_INCOMPLETE;
        }
        if ($rule === 'completionwatchpercent') {
            $met = !empty($progress->timewatched)
                || tracker::meets_watch(tracker::evidence_seconds($progress, $trackedvideo), $trackedvideo);
        } else {
            $met = !empty($progress->timereached) || tracker::meets((int)$progress->totalseconds, $trackedvideo);
        }
        return $met ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Fetch the list of custom completion rules that this module defines.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionrequiredtime', 'completionwatchpercent'];
    }

    /**
     * Returns an associative array of the descriptions of custom completion rules.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        global $DB;
        $required = (int)$DB->get_field('trackedvideo', 'requiredseconds', ['id' => $this->cm->instance]);
        $percent = (int)($this->cm->customdata['customcompletionrules']['completionwatchpercent'] ?? 0);
        return [
            'completionrequiredtime' => get_string(
                'completiondetail:requiredtime',
                'mod_trackedvideo',
                format_float($required / MINSECS, 0)
            ),
            'completionwatchpercent' => get_string('completiondetail:watchpercent', 'mod_trackedvideo', $percent),
        ];
    }

    /**
     * Returns an array of all completion rules, in the order they should be displayed to users.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionwatchpercent', 'completionrequiredtime', 'completionusegrade',
            'completionpassgrade'];
    }
}
