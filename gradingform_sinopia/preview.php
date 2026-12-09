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
 * Preview a Sinopia rubric (students see it here when it is shown before marking).
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

$areaid = required_param('areaid', PARAM_INT);

$manager = get_grading_manager($areaid);
[$context, $course, $cm] = get_context_info_array($manager->get_context()->id);

require_login($course, true, $cm);

/** @var gradingform_sinopia_controller $controller */
$controller = $manager->get_controller('sinopia');
$options = $controller->get_options();

$canmanage = has_capability('moodle/grade:managegradingforms', $context);
if (!$controller->is_form_defined() || (!$canmanage && empty($options['alwaysshowdefinition']))) {
    throw new moodle_exception('nopermissions', 'error', '', get_string('previewrubric', 'gradingform_sinopia'));
}

$title = get_string('previewrubric', 'gradingform_sinopia');
$PAGE->set_url(new moodle_url('/grade/grading/form/sinopia/preview.php', ['areaid' => $areaid]));
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->add_body_class('gradingform-sinopia-fullwidth');

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($controller->get_definition()->name, true, ['context' => $context]));
echo $controller->render_definition($PAGE);
echo $OUTPUT->footer();
