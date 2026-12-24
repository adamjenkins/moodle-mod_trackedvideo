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

namespace mod_trackedvideo\output;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/tablelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Viewing report: every enrolled learner (zero time included) with their page time, the share of the video
 * they played (YouTube and Vimeo players), anything for the teacher to check, and completion.
 *
 * Learners are the users core counts in completion reports (moodle/course:isincompletionreports).
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends \core_table\sql_table {
    /** @var string Show everyone. */
    public const FILTER_ALL = 'all';
    /** @var string Show learners whose activity is complete. */
    public const FILTER_COMPLETE = 'complete';
    /** @var string Show learners whose activity is not complete. */
    public const FILTER_INCOMPLETE = 'incomplete';

    /** @var bool Whether activity completion is tracked for this activity. */
    protected bool $completionenabled;

    /** @var bool Whether the reset column is shown. */
    protected bool $canreset;

    /** @var string Activity name, formatted. */
    protected string $activityname;

    /** @var \context_module The activity context. */
    protected \context_module $modcontext;

    /** @var string[] Column names, as defined for the page. */
    protected array $allcolumns = [];

    /** @var string[] Column headers, as defined for the page. */
    protected array $allheaders = [];

    /** @var bool Whether the video reports playback. */
    protected bool $tracksplayback;

    /** @var string[] Columns added to a download only. */
    protected array $downloadcolumns = [];

    /** @var string[] Headers of the download-only columns. */
    protected array $downloadheaders = [];
    /**
     * Constructor.
     *
     * @param \stdClass $trackedvideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $groupid Group to show (0 = everyone the user may see).
     * @param string $filter One of the FILTER_ constants.
     * @param \moodle_url $baseurl Page URL with the filters.
     */
    public function __construct(
        /** @var \stdClass Instance record. */
        protected \stdClass $trackedvideo,
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        int $groupid,
        string $filter,
        \moodle_url $baseurl
    ) {
        parent::__construct('mod_trackedvideo_report_' . $cm->id);
        $context = \context_module::instance($cm->id);
        $this->modcontext = $context;
        $this->activityname = format_string($trackedvideo->name, true, ['context' => $context, 'escape' => false]);
        $completion = new \completion_info($cm->get_course());
        $this->completionenabled = $completion->is_enabled($cm) != COMPLETION_TRACKING_NONE;
        $this->canreset = has_capability('mod/trackedvideo:resetprogress', $context);
        $this->tracksplayback = \mod_trackedvideo\local\playback::tracks_playback($trackedvideo);

        $columns = ['fullname', 'userid', 'recording'];
        $headers = [
            get_string('fullnameuser'),
            get_string('userid', 'mod_trackedvideo'),
            get_string('recording', 'mod_trackedvideo'),
        ];
        if ($this->tracksplayback) {
            $columns[] = 'watchedseconds';
            $headers[] = get_string('watchedpercent', 'mod_trackedvideo');
            if (\mod_trackedvideo\local\playback::enabled(\mod_trackedvideo\local\playback::FEATURE_WATCHEDBAR)) {
                $columns[] = 'watchedparts';
                $headers[] = get_string('watchedparts', 'mod_trackedvideo');
            }
            array_push($columns, 'views', 'playedseconds', 'fullviews');
            array_push(
                $headers,
                get_string('views', 'mod_trackedvideo'),
                get_string('playedminutes', 'mod_trackedvideo'),
                get_string('fullviews', 'mod_trackedvideo')
            );
            $this->downloadcolumns = ['repeatviews', 'repeatedseconds', 'timefirstview', 'timelastview'];
            $this->downloadheaders = [
                get_string('repeatviews', 'mod_trackedvideo'),
                get_string('repeatedminutes', 'mod_trackedvideo'),
                get_string('firstview', 'mod_trackedvideo'),
                get_string('lastview', 'mod_trackedvideo'),
            ];
        }
        $columns[] = 'visits';
        $headers[] = get_string('visits', 'mod_trackedvideo');
        $this->downloadcolumns[] = 'timelastaccess';
        $this->downloadheaders[] = get_string('lastaccess', 'mod_trackedvideo');
        array_push($columns, 'totalseconds', 'required', 'status', 'lastupdate');
        array_push(
            $headers,
            get_string('viewingtime', 'mod_trackedvideo'),
            get_string('requiredtime', 'mod_trackedvideo'),
            get_string('completionstatus', 'mod_trackedvideo'),
            get_string('lastupdate', 'mod_trackedvideo')
        );
        if ($this->tracksplayback) {
            // Not named "check", which is a reserved word in SQL: the name is used to sort.
            $columns[] = 'checknotes';
            $headers[] = get_string('check', 'mod_trackedvideo');
        }
        if ($this->canreset) {
            $columns[] = 'actions';
            $headers[] = get_string('actions');
        }
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->allcolumns = $columns;
        $this->allheaders = $headers;
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'lastname');
        $this->no_sorting('recording');
        $this->no_sorting('required');
        $this->no_sorting('actions');
        $this->no_sorting('watchedparts');
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable mod-trackedvideo-report');

        [$enrolsql, $enrolparams] = get_enrolled_sql(
            $context,
            'moodle/course:isincompletionreports',
            $groupid,
            true
        );
        $complete = $this->completionenabled
            ? 'cmc.completionstate IN (' . COMPLETION_COMPLETE . ', ' . COMPLETION_COMPLETE_PASS . ')'
            : 'p.timereached IS NOT NULL';
        // The Check column sorts by the longest time it notes; below the thresholds it is blank and sorts as 0.
        $noted = fn(string $field, int $from): string => "CASE WHEN p.{$field} >= {$from} THEN p.{$field} ELSE 0 END";
        $excess = $noted('excessseconds', \mod_trackedvideo\local\playback::FLAG_EXCESS_SECONDS);
        $fallback = $noted('fallbackseconds', \mod_trackedvideo\local\playback::FLAG_FALLBACK_SECONDS);
        $unverified = $noted('unverifiedseconds', \mod_trackedvideo\local\playback::FLAG_FALLBACK_SECONDS);
        $checknotes = "CASE WHEN {$excess} >= {$fallback} AND {$excess} >= {$unverified} THEN {$excess}
                            WHEN {$fallback} >= {$unverified} THEN {$fallback}
                            ELSE {$unverified} END";
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $fields = "u.id, u.id AS userid, {$namefields}, COALESCE(p.totalseconds, 0) AS totalseconds,
                   COALESCE(p.watchedseconds, 0) AS watchedseconds, COALESCE(p.excessseconds, 0) AS excessseconds,
                   COALESCE(p.fallbackseconds, 0) AS fallbackseconds,
                   COALESCE(p.unverifiedseconds, 0) AS unverifiedseconds, COALESCE(p.visits, 0) AS visits,
                   COALESCE(p.views, 0) AS views, COALESCE(p.playedseconds, 0) AS playedseconds,
                   COALESCE(p.playedseconds, 0) AS fullviews, CASE WHEN {$complete} THEN 1 ELSE 0 END AS status,
                   {$checknotes} AS checknotes,
                   p.timefirstview, p.timelastview, p.timelastaccess, p.timewatched, p.watchthreshold,
                   p.watchedmap,
                   p.timereached, p.timemodified AS lastupdate, cmc.completionstate, cmc.overrideby";
        $from = "{user} u
                 JOIN ({$enrolsql}) je ON je.id = u.id
            LEFT JOIN {trackedvideo_progress} p ON p.userid = u.id AND p.trackedvideoid = :tvid
            LEFT JOIN {course_modules_completion} cmc ON cmc.userid = u.id AND cmc.coursemoduleid = :cmid";
        $params = $enrolparams + ['tvid' => $trackedvideo->id, 'cmid' => $cm->id];
        $where = 'u.deleted = 0';
        if ($filter === self::FILTER_COMPLETE) {
            $where .= " AND {$complete}";
        } else if ($filter === self::FILTER_INCOMPLETE) {
            $where .= " AND NOT (" . ($this->completionenabled
                ? 'cmc.completionstate IS NOT NULL AND cmc.completionstate IN (' . COMPLETION_COMPLETE . ', ' .
                    COMPLETION_COMPLETE_PASS . ')'
                : 'p.timereached IS NOT NULL') . ")";
        }
        $this->set_sql($fields, $from, $where, $params);
        $this->set_count_sql("SELECT COUNT(1) FROM {$from} WHERE {$where}", $params);
    }

    /**
     * Start or check a download; a download has no Actions column.
     *
     * @param string|null $download Format, or null to only ask.
     * @param string $filename File name.
     * @param string $sheettitle Sheet title.
     * @return string|bool The format when downloading.
     */
    public function is_downloading($download = null, $filename = '', $sheettitle = '') {
        $result = parent::is_downloading($download, $filename, $sheettitle);
        if ($result && $download !== null) {
            // A download has no Actions column, and has the columns kept off the page for width.
            $keep = array_keys(array_diff($this->allcolumns, ['actions']));
            $this->define_columns(array_merge(
                array_values(array_intersect_key($this->allcolumns, array_flip($keep))),
                $this->downloadcolumns
            ));
            $this->define_headers(array_merge(
                array_values(array_intersect_key($this->allheaders, array_flip($keep))),
                $this->downloadheaders
            ));
        }
        return $result;
    }

    /**
     * The defined column names, in order.
     *
     * @return string[]
     */
    public function get_column_names(): array {
        return array_keys($this->columns);
    }

    /**
     * The activity context (capability checks for names and resets).
     *
     * @return \context
     */
    public function get_context(): \context {
        return $this->modcontext;
    }

    /**
     * Minutes, one decimal place.
     *
     * @param int $seconds Seconds.
     * @return string
     */
    protected static function minutes(int $seconds): string {
        return format_float($seconds / MINSECS, 1);
    }

    /**
     * A text cell: escaped for the page; for a download, a leading = + - or @ is neutralised so a spreadsheet
     * does not run it as a formula (core's CSV writer does not).
     *
     * @param string $text Plain text.
     * @return string
     */
    protected function text_cell(string $text): string {
        if (!$this->is_downloading()) {
            return s($text);
        }
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    }

    /**
     * Full name column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullname($row) {
        if ($this->is_downloading()) {
            return $this->text_cell(fullname($row, has_capability('moodle/site:viewfullnames', $this->get_context())));
        }
        return parent::col_fullname($row);
    }

    /**
     * User id column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_userid($row) {
        return (string)(int)$row->userid;
    }

    /**
     * Recording (activity name) column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_recording($row) {
        return $this->text_cell($this->activityname);
    }

    /**
     * Viewing time column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_totalseconds($row) {
        return self::minutes((int)$row->totalseconds);
    }

    /**
     * Watched percentage column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_watchedseconds($row) {
        $length = \mod_trackedvideo\local\playback::length($this->trackedvideo);
        $evidence = \mod_trackedvideo\local\tracker::evidence_seconds($row, $this->trackedvideo);
        return (string)\mod_trackedvideo\local\playback::percent($evidence, $length);
    }

    /**
     * Visits to the activity page.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_visits($row) {
        return (string)(int)$row->visits;
    }

    /**
     * Viewing sessions: visits in which the player reported playback.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_views($row) {
        return (string)(int)$row->views;
    }

    /**
     * Viewing sessions after the first.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_repeatviews($row) {
        return (string)max(0, (int)$row->views - 1);
    }

    /**
     * Minutes of the video played, repeats included (time in the video, so 10 minutes at double speed is 10).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_playedseconds($row) {
        return self::minutes((int)$row->playedseconds);
    }

    /**
     * Minutes played again: played, repeats included, less the distinct seconds played.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_repeatedseconds($row) {
        return self::minutes(max(0, (int)$row->playedseconds - (int)$row->watchedseconds));
    }

    /**
     * Equivalent full views: minutes played, repeats included, over the video's length (not a count of complete
     * viewings).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullviews($row) {
        $length = \mod_trackedvideo\local\playback::length($this->trackedvideo);
        return $length > 0 ? format_float((int)$row->playedseconds / $length, 2) : '';
    }

    /**
     * A date column: empty in a download and "-" on the page when there is none.
     *
     * @param int|null $time Timestamp.
     * @return string
     */
    protected function date_cell(?int $time): string {
        if (empty($time)) {
            return $this->is_downloading() ? '' : '-';
        }
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * First playback reported.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timefirstview($row) {
        return $this->date_cell($row->timefirstview === null ? null : (int)$row->timefirstview);
    }

    /**
     * Latest playback reported.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timelastview($row) {
        return $this->date_cell($row->timelastview === null ? null : (int)$row->timelastview);
    }

    /**
     * Latest visit to the page.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timelastaccess($row) {
        return $this->date_cell($row->timelastaccess === null ? null : (int)$row->timelastaccess);
    }

    /**
     * Watched parts: a bar across the video's length with the watched stretches filled, and the same as text for
     * screen readers and downloads ("0:00-5:30, 10:00-12:15"). Gaps are parts not watched (skipped or not reached).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_watchedparts($row) {
        $length = \mod_trackedvideo\local\playback::length($this->trackedvideo);
        $ranges = [];
        foreach (\mod_trackedvideo\local\playback::ranges((string)($row->watchedmap ?? '')) as [$start, $end]) {
            if ($length > 0 && $start < $length) {
                $ranges[] = [$start, min($end, $length)];
            }
        }
        $text = $ranges ? \mod_trackedvideo\local\playback::ranges_text($ranges) : get_string('watchednone', 'mod_trackedvideo');
        if ($this->is_downloading()) {
            return $ranges ? $text : '';
        }
        $segments = '';
        foreach ($ranges as [$start, $end]) {
            $left = sprintf('%.3F', $start * 100 / $length);
            $width = sprintf('%.3F', max(0.2, ($end - $start) * 100 / $length));
            $segments .= \html_writer::span('', 'mod-trackedvideo-bar-part', ['style' => "left: {$left}%; width: {$width}%;"]);
        }
        $label = get_string('watchedpartslabel', 'mod_trackedvideo', $text);
        return \html_writer::div($segments, 'mod-trackedvideo-bar', ['role' => 'img', 'aria-label' => $label, 'title' => $label]);
    }

    /**
     * What the teacher may want to look at: playback reported beyond what the time on the page allows, and time
     * counted from the page because the player could not report playback (the fallback). Neither is proof of
     * anything; both have ordinary causes.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_checknotes($row) {
        $notes = [];
        if ((int)$row->excessseconds >= \mod_trackedvideo\local\playback::FLAG_EXCESS_SECONDS) {
            $notes[] = get_string('checkexcess', 'mod_trackedvideo', self::minutes((int)$row->excessseconds));
        }
        $fallback = (int)($row->fallbackseconds ?? 0);
        if ($fallback >= \mod_trackedvideo\local\playback::FLAG_FALLBACK_SECONDS) {
            $notes[] = get_string('checkfallback', 'mod_trackedvideo', self::minutes($fallback));
        }
        $unverified = (int)($row->unverifiedseconds ?? 0);
        if ($unverified >= \mod_trackedvideo\local\playback::FLAG_FALLBACK_SECONDS) {
            $notes[] = get_string('checkunverified', 'mod_trackedvideo', self::minutes($unverified));
        }
        if ($this->is_downloading()) {
            return implode(' ', $notes);
        }
        return $notes ? implode(\html_writer::empty_tag('br'), array_map('s', $notes)) : '';
    }

    /**
     * Required time column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_required($row) {
        return self::minutes((int)$this->trackedvideo->requiredseconds);
    }

    /**
     * Completion status column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        if ($this->completionenabled) {
            $complete = in_array((int)$row->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
        } else {
            $complete = !empty($row->timereached);
        }
        $text = get_string($complete ? 'complete' : 'incomplete', 'mod_trackedvideo');
        if ($this->completionenabled && !empty($row->overrideby)) {
            $text = get_string('overridden', 'mod_trackedvideo', $text);
        }
        // A learner who met the watched-percentage rule at a threshold other than today's keeps it: say which.
        $threshold = (int)($row->watchthreshold ?? 0);
        $current = (int)($this->trackedvideo->completionwatchpercent ?? 0);
        if ($complete && $current > 0 && !empty($row->timewatched) && $threshold > 0 && $threshold !== $current) {
            $text = get_string('metatthreshold', 'mod_trackedvideo', (object)['status' => $text, 'percent' => $threshold]);
        }
        return $text;
    }

    /**
     * Last update column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_lastupdate($row) {
        if (empty($row->lastupdate) || ((int)$row->totalseconds === 0 && (int)$row->watchedseconds === 0)) {
            return $this->is_downloading() ? '' : '-';
        }
        if ($this->is_downloading()) {
            return userdate((int)$row->lastupdate, get_string('strftimedatetimeshort', 'langconfig'));
        }
        return userdate((int)$row->lastupdate);
    }

    /**
     * Reset link column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_actions($row) {
        global $OUTPUT;
        if ($this->is_downloading() || ((int)$row->totalseconds === 0 && (int)$row->watchedseconds === 0)) {
            return '';
        }
        $url = new \moodle_url('/mod/trackedvideo/report.php', [
            'id' => $this->cm->id,
            'action' => 'reset',
            'userid' => $row->userid,
        ]);
        $name = fullname($row, has_capability('moodle/site:viewfullnames', $this->get_context()));
        return $OUTPUT->action_link(
            $url,
            get_string('resetuser', 'mod_trackedvideo'),
            null,
            ['aria-label' => get_string('resetuserlabel', 'mod_trackedvideo', $name)]
        );
    }
}
