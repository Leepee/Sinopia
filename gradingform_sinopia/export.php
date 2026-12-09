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
 * Download a Sinopia rubric as Excel, CSV or JSON.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

use gradingform_sinopia\local\file_format;
use gradingform_sinopia\local\rubric_data;

$areaid = required_param('areaid', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

$manager = get_grading_manager($areaid);
[$context, $course, $cm] = get_context_info_array($manager->get_context()->id);

require_login($course, true, $cm);
require_capability('moodle/grade:managegradingforms', $context);
require_sesskey();

if (!in_array($format, file_format::EXTENSIONS)) {
    throw new moodle_exception('err_unsupportedfile', 'gradingform_sinopia');
}

/** @var gradingform_sinopia_controller $controller */
$controller = $manager->get_controller('sinopia');
if (!$controller->is_form_defined()) {
    throw new moodle_exception('nodefinition', 'gradingform_sinopia');
}
$definition = $controller->get_definition();
$data = $controller->get_rubric_data();
$name = format_string($definition->name, true, ['context' => $context, 'escape' => false]);
$data['name'] = $name;
$data['description'] = html_to_text($definition->description ?? '', 0, false);
$filename = clean_filename(core_text::substr($name, 0, 80)) . '.' . $format;

\core\session\manager::write_close();
switch ($format) {
    case 'json':
        send_file(rubric_data::to_json($data), $filename, 0, 0, true, true, 'application/json');
        break;
    case 'csv':
        send_file(file_format::to_csv($data, $name), $filename, 0, 0, true, true, 'text/csv');
        break;
    case 'xlsx':
        send_file(
            file_format::to_xlsx_file($data, $name),
            $filename,
            0,
            0,
            false,
            true,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        break;
}
