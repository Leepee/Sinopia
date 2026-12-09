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
 * Import a Sinopia rubric from a file. The result opens in the editor for review before saving.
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

$manager = get_grading_manager($areaid);
[$context, $course, $cm] = get_context_info_array($manager->get_context()->id);

require_login($course, true, $cm);
require_capability('moodle/grade:managegradingforms', $context);

/** @var gradingform_sinopia_controller $controller */
$controller = $manager->get_controller('sinopia');
$returnurl = optional_param('returnurl', $manager->get_management_url()->out(false), PARAM_LOCALURL);
$editurl = new moodle_url('/grade/grading/form/sinopia/edit.php', ['areaid' => $areaid, 'returnurl' => $returnurl]);

$PAGE->set_url(new moodle_url('/grade/grading/form/sinopia/import.php', ['areaid' => $areaid]));
$PAGE->set_title(get_string('importfile', 'gradingform_sinopia'));
$PAGE->set_heading(get_string('importfile', 'gradingform_sinopia'));

$mform = new \gradingform_sinopia\form\import_form(null, ['hasdefinition' => $controller->is_form_defined()]);
$mform->set_data(['areaid' => $areaid, 'returnurl' => $returnurl]);

$errors = [];
if ($mform->is_cancelled()) {
    redirect($editurl);
} else if ($data = $mform->get_data()) {
    $filename = $mform->get_new_filename('rubricfile');
    $content = $mform->get_file_content('rubricfile');
    try {
        if ($filename === false || $content === false) {
            throw new moodle_exception('err_unreadablefile', 'gradingform_sinopia');
        }
        $ext = file_format::extension($filename);
        if (strlen($content) > file_format::MAX_FILE_SIZE) {
            throw new moodle_exception('err_filetoobig', 'gradingform_sinopia');
        }
        if ($ext === 'xlsx') {
            $path = make_request_directory() . '/import.xlsx';
            file_put_contents($path, $content);
            $raw = file_format::read_xlsx($path);
        } else {
            $raw = file_format::read_string($content, $ext);
        }
        [$clean, $errors] = rubric_data::clean($raw);
        if (!$errors) {
            if (!isset($SESSION->gradingform_sinopia_import)) {
                $SESSION->gradingform_sinopia_import = [];
            }
            $SESSION->gradingform_sinopia_import[$areaid] = [
                'data' => rubric_data::without_ids($clean),
                'filename' => clean_filename($filename),
                'keepbands' => !empty($data->keepbands),
            ];
            redirect($editurl);
        }
    } catch (moodle_exception $e) {
        $errors = [$e->getMessage()];
    }
}

echo $OUTPUT->header();
if ($errors) {
    echo $OUTPUT->notification(get_string('importerrors', 'gradingform_sinopia') .
        html_writer::alist(array_map('s', $errors)), \core\output\notification::NOTIFY_ERROR);
}
$mform->display();
echo $OUTPUT->footer();
