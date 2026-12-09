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
 * Shows an Assessment rubric on its own, full-width page.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use mod_sinopia\local\api;

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'sinopia');
$sinopia = $DB->get_record('sinopia', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, true, $cm);
require_capability('mod/sinopia:view', $context);

api::record_view($sinopia, $course, $cm, $context);

$PAGE->set_url(new moodle_url('/mod/sinopia/view.php', ['id' => $cm->id]));
$PAGE->set_title(format_string($sinopia->name, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_activity_record($sinopia);
$PAGE->add_body_class('gradingform-sinopia-fullwidth');

$rubric = api::render_rubric($sinopia, $context, $PAGE);

echo $OUTPUT->header();

$links = [];
if ($sinopia->assigncmid) {
    $modinfo = get_fast_modinfo($course);
    $assigncm = $modinfo->cms[$sinopia->assigncmid] ?? null;
    if ($assigncm && $assigncm->uservisible) {
        $links[] = html_writer::link($assigncm->url, get_string(
            'gotoassignment',
            'mod_sinopia',
            $assigncm->get_formatted_name()
        ), ['class' => 'btn btn-secondary mr-2 me-2 mb-2']);
    }
}
if (has_capability('mod/sinopia:viewreport', $context)) {
    $links[] = html_writer::link(
        new moodle_url('/mod/sinopia/report.php', ['id' => $cm->id]),
        get_string('viewreport', 'mod_sinopia'),
        ['class' => 'btn btn-outline-secondary mb-2']
    );
}
if ($links) {
    echo html_writer::div(implode('', $links), 'mod-sinopia-links d-flex flex-wrap mb-3');
}

echo $rubric;
echo $OUTPUT->footer();
