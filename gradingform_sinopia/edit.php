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
 * Edit a Sinopia rubric.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/edit_form.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

use gradingform_sinopia\local\rubric_data;

$areaid = required_param('areaid', PARAM_INT);

$manager = get_grading_manager($areaid);
[$context, $course, $cm] = get_context_info_array($manager->get_context()->id);

require_login($course, true, $cm);
require_capability('moodle/grade:managegradingforms', $context);

/** @var gradingform_sinopia_controller $controller */
$controller = $manager->get_controller('sinopia');

$url = new moodle_url('/grade/grading/form/sinopia/edit.php', ['areaid' => $areaid]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('definesinopia', 'gradingform_sinopia'));
$PAGE->set_heading(get_string('definesinopia', 'gradingform_sinopia'));
$PAGE->add_body_class('gradingform-sinopia-fullwidth');

$returnurl = optional_param('returnurl', $manager->get_management_url()->out(false), PARAM_LOCALURL);
$mform = new gradingform_sinopia_edit_form(null, [
    'areaid' => $areaid,
    'context' => $context,
    'controller' => $controller,
    'allowdraft' => !$controller->has_active_instances(),
], 'post', '', ['class' => 'gradingform_sinopia_editform']);

$data = $controller->get_definition_for_editing();
$data->returnurl = $returnurl;

// A file imported on import.php is waiting to be reviewed and saved.
$imported = false;
if (!empty($SESSION->gradingform_sinopia_import[$areaid])) {
    $import = $SESSION->gradingform_sinopia_import[$areaid];
    unset($SESSION->gradingform_sinopia_import[$areaid]);
    $current = $data->sinopia;
    $data->sinopia = $import['data'];
    if (!empty($import['keepbands'])) {
        // Keep band and criterion ids in order, so existing marks stay linked where the structure matches.
        foreach ($data->sinopia['bands'] as $i => $band) {
            if (isset($current['bands'][$i]['id'])) {
                $data->sinopia['bands'][$i]['id'] = $current['bands'][$i]['id'];
            }
        }
        foreach ($data->sinopia['criteria'] as $i => $criterion) {
            if (isset($current['criteria'][$i]['id'])) {
                $data->sinopia['criteria'][$i]['id'] = $current['criteria'][$i]['id'];
            }
        }
    }
    if (!empty($import['data']['name']) && !$controller->get_definition()) {
        $data->name = $import['data']['name'];
    }
    $imported = $import['filename'];
}

foreach ($data->sinopia['options'] as $option => $value) {
    $data->$option = $value;
}
$data->sinopiajson = json_encode(array_diff_key($data->sinopia, ['name' => 1, 'description' => 1]));
unset($data->sinopia);
$mform->set_data($data);

if ($mform->is_cancelled()) {
    redirect($returnurl);
} else if ($newdata = $mform->get_data()) {
    $controller->update_definition($newdata);
    redirect($returnurl, get_string('rubricsaved', 'gradingform_sinopia'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Marking can take a while to set up; keep the session alive.
\core\session\manager::keepalive();

$PAGE->requires->js_call_amd('gradingform_sinopia/editor', 'init', ['[data-region="sinopia-editor-grid"]', 'sinopiajson']);
$PAGE->requires->js_call_amd('gradingform_sinopia/fullscreen', 'init', ['#sinopia-editor']);

echo $OUTPUT->header();

if ($imported) {
    echo $OUTPUT->notification(
        get_string('importedreview', 'gradingform_sinopia', s($imported)),
        \core\output\notification::NOTIFY_INFO
    );
}

$actions = [];
$actions[] = html_writer::link(
    new moodle_url(
        '/grade/grading/form/sinopia/import.php',
        ['areaid' => $areaid, 'returnurl' => $returnurl]
    ),
    get_string('importfile', 'gradingform_sinopia'),
    ['class' => 'btn btn-secondary mr-2 me-2 mb-2']
);
if ($controller->is_form_defined()) {
    foreach (['xlsx', 'csv', 'json'] as $format) {
        $actions[] = html_writer::link(
            new moodle_url(
                '/grade/grading/form/sinopia/export.php',
                ['areaid' => $areaid, 'format' => $format, 'sesskey' => sesskey()]
            ),
            get_string('export_' . $format, 'gradingform_sinopia'),
            ['class' => 'btn btn-outline-secondary mr-2 me-2 mb-2']
        );
    }
}
echo html_writer::div(implode('', $actions), 'sinopia-file-actions d-flex flex-wrap mb-3');

$mform->display();
echo $OUTPUT->footer();
