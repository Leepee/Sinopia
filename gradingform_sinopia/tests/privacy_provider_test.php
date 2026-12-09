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

namespace gradingform_sinopia;

use core_privacy\local\request\writer;
use gradingform_sinopia\privacy\provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/grade/grading/lib.php');

/**
 * Privacy provider tests.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_sinopia\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\gradingform_sinopia\privacy\provider::class)]
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Marks and comments are exported and deleted per instance.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($assign->cmid);
        $this->setUser($teacher);
        /** @var \gradingform_sinopia_generator $generator */
        $generator = $gen->get_plugin_generator('gradingform_sinopia');
        $controller = $generator->create_rubric($context);
        $controller->set_grade_range(make_grades_menu(100), true);
        $instance = $controller->create_instance($teacher->id, 1);
        $instance->submit_and_get_grade($generator->marks_value($controller, [65, 72, 58, 81], ['feedback' => 'Overall']), 1);

        provider::export_gradingform_instance_data($context, $instance->get_id(), ['Test']);
        $data = writer::with_context($context)->get_data(['Test', get_string('rubric', 'gradingform_sinopia'),
            $instance->get_id()]);
        $this->assertSame('Overall', $data->overallfeedback);
        $this->assertCount(4, $data->criteria);
        $this->assertSame('Knowledge and understanding', $data->criteria[0]->criterion);
        $this->assertEquals(65, $data->criteria[0]->mark);
        $this->assertSame('Merit', $data->criteria[0]->classification);

        provider::delete_gradingform_for_instances([$instance->get_id()]);
        $this->assertSame(0, $DB->count_records('gradingform_sinopia_fill', ['instanceid' => $instance->get_id()]));
        $this->assertSame(0, $DB->count_records('gradingform_sinopia_inst', ['instanceid' => $instance->get_id()]));
    }
}
