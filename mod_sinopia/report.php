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
 * Shows who has viewed an Assessment rubric, and when.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'sinopia');
$sinopia = $DB->get_record('sinopia', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('mod/sinopia:viewreport', $context);

$url = new moodle_url('/mod/sinopia/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('viewreport', 'mod_sinopia'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_activity_record($sinopia);

$groupmode = groups_get_course_groupmode($course);
$groupid = $groupmode ? (int) groups_get_course_group($course, true) : 0;

$table = new \mod_sinopia\output\report_table($sinopia, $context, $groupid, $url);
$table->is_downloading($download, clean_filename(format_string($sinopia->name, true, ['context' => $context]) .
    '-' . get_string('views', 'mod_sinopia')), get_string('viewreport', 'mod_sinopia'));

if (!$table->is_downloading()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('viewreport', 'mod_sinopia'));
    echo html_writer::tag('p', get_string('viewreport_help', 'mod_sinopia'));
    if ($groupmode) {
        groups_print_course_menu($course, $url);
    }
}
$table->out(50, true);
if (!$table->is_downloading()) {
    echo $OUTPUT->footer();
}
