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
 * Test data generator for Sinopia rubrics.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use gradingform_sinopia\local\rubric_data;

/**
 * Creates Sinopia rubrics for tests.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_sinopia_generator extends component_generator_base {
    /**
     * Creates a ready Sinopia rubric for an assignment.
     *
     * @param context_module $context assignment context
     * @param array|null $data rubric data; the built-in template when null
     * @param string $name
     * @return gradingform_sinopia_controller
     */
    public function create_rubric(context_module $context, ?array $data = null, string $name = 'Test rubric') {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        require_once($CFG->dirroot . '/grade/grading/form/sinopia/lib.php');

        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        $manager->set_active_method('sinopia');
        /** @var gradingform_sinopia_controller $controller */
        $controller = $manager->get_controller('sinopia');

        [$clean, $errors] = rubric_data::clean($data ?? rubric_data::builtin_template());
        if ($errors) {
            throw new coding_exception('Invalid test rubric: ' . implode(' ', $errors));
        }
        $definition = (object) [
            'name' => $name,
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
            'status' => gradingform_controller::DEFINITION_STATUS_READY,
            'sinopia' => $clean,
        ];
        $controller->update_definition($definition);
        return $manager->get_controller('sinopia');
    }

    /**
     * Submitted form values giving each criterion a mark, in criterion order.
     *
     * @param gradingform_sinopia_controller $controller
     * @param array $marks list of marks
     * @param array $extra extra values, such as overridemark or feedback
     * @return array
     */
    public function marks_value(gradingform_sinopia_controller $controller, array $marks, array $extra = []): array {
        $value = ['criteria' => []];
        foreach (array_values($controller->get_rubric_data()['criteria']) as $i => $criterion) {
            $value['criteria'][$criterion['id']] = [
                'mark' => $marks[$i] ?? '',
                'remark' => 'Comment ' . ($i + 1),
            ];
        }
        return $value + $extra;
    }
}
