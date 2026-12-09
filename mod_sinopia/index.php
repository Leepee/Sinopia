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
 * Lists the Assessment rubrics in a course.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);
require_course_login($course);

$coursecontext = context_course::instance($course->id);
\mod_sinopia\event\course_module_instance_list_viewed::create(['context' => $coursecontext])->trigger();

$strplural = get_string('modulenameplural', 'mod_sinopia');
$PAGE->set_url(new moodle_url('/mod/sinopia/index.php', ['id' => $course->id]));
$PAGE->set_title($strplural);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $coursecontext]));
$PAGE->navbar->add($strplural);

echo $OUTPUT->header();
echo $OUTPUT->heading($strplural);

$table = new html_table();
$table->head = [get_string('name'), get_string('moduleintro')];
foreach (get_fast_modinfo($course)->get_instances_of('sinopia') as $cm) {
    if (!$cm->uservisible) {
        continue;
    }
    $table->data[] = [
        html_writer::link($cm->url, $cm->get_formatted_name(), $cm->visible ? [] : ['class' => 'dimmed']),
        $cm->content,
    ];
}
if (empty($table->data)) {
    echo $OUTPUT->notification(get_string('thereareno', 'moodle', $strplural), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
