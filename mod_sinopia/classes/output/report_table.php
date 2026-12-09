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

namespace mod_sinopia\output;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * Who has viewed an Assessment rubric, and when.
 *
 * Lists enrolled users who can view the rubric but not see this report (normally students),
 * whether or not they have opened it.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends \table_sql {
    /**
     * Constructor.
     *
     * @param \stdClass $sinopia activity record
     * @param \context_module $context
     * @param int $groupid 0 for all groups
     * @param \moodle_url $baseurl
     */
    public function __construct(\stdClass $sinopia, \context_module $context, int $groupid, \moodle_url $baseurl) {
        global $DB;
        parent::__construct('mod-sinopia-report-' . $sinopia->id);

        $this->define_columns(['fullname', 'status', 'firstviewed', 'lastviewed', 'viewcount']);
        $this->define_headers([
            get_string('fullname'),
            get_string('status'),
            get_string('firstviewed', 'mod_sinopia'),
            get_string('lastviewed', 'mod_sinopia'),
            get_string('viewcount', 'mod_sinopia'),
        ]);
        $this->sortable(true, 'lastname', SORT_ASC);
        $this->no_sorting('status');
        $this->define_baseurl($baseurl);
        $this->set_attribute('class', 'generaltable mod-sinopia-report');
        $this->show_download_buttons_at([TABLE_P_BOTTOM]);
        $this->useridfield = 'id';

        [$enrolsql, $enrolparams] = get_enrolled_sql($context, 'mod/sinopia:view', $groupid, true);
        [$reportsql, $reportparams] = get_with_capability_sql($context, 'mod/sinopia:viewreport');
        $userfields = \core_user\fields::for_name()->with_userpic()->get_sql('u', false, '', '', false)->selects;

        $this->set_sql(
            "$userfields, v.firstviewed, v.lastviewed, COALESCE(v.viewcount, 0) AS viewcount",
            "{user} u
             JOIN ($enrolsql) e ON e.id = u.id
        LEFT JOIN {sinopia_views} v ON v.userid = u.id AND v.sinopiaid = :sinopiaid",
            "u.deleted = 0 AND u.id NOT IN ($reportsql)",
            $enrolparams + $reportparams + ['sinopiaid' => $sinopia->id]
        );
        $this->set_count_sql(
            "SELECT COUNT(1) FROM {user} u JOIN ($enrolsql) e ON e.id = u.id
              WHERE u.deleted = 0 AND u.id NOT IN ($reportsql)",
            $enrolparams + $reportparams
        );
    }

    /**
     * Viewed or not.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        if (empty($row->firstviewed)) {
            return $this->is_downloading() ? get_string('notviewed', 'mod_sinopia')
                : \html_writer::span(get_string('notviewed', 'mod_sinopia'), 'badge bg-warning text-dark badge-warning');
        }
        return $this->is_downloading() ? get_string('viewed', 'mod_sinopia')
            : \html_writer::span(get_string('viewed', 'mod_sinopia'), 'badge bg-success badge-success');
    }

    /**
     * First view time.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_firstviewed($row) {
        return $this->format_time($row->firstviewed);
    }

    /**
     * Last view time.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_lastviewed($row) {
        return $this->format_time($row->lastviewed);
    }

    /**
     * Formats a timestamp, or a dash when there is none.
     *
     * @param int|null $time
     * @return string
     */
    protected function format_time($time) {
        if (empty($time)) {
            return '-';
        }
        return userdate($time, get_string('strftimedatetime', 'langconfig'));
    }
}
