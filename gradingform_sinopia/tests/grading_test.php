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

use gradingform_controller;
use gradingform_instance;
use gradingform_sinopia\local\rubric_data;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/grade/grading/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/sinopia/lib.php');

/**
 * Tests for saving rubrics and marking with them.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_sinopia_controller
 * @covers     \gradingform_sinopia_instance
 */
final class grading_test extends \advanced_testcase {
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass */
    protected $teacher;
    /** @var \stdClass */
    protected $student;
    /** @var \context_module */
    protected $context;
    /** @var \gradingform_sinopia_generator */
    protected $generator;

    /**
     * Creates a course with an assignment, a teacher and a student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->student = $gen->create_and_enrol($this->course, 'student');
        $assign = $gen->create_module('assign', ['course' => $this->course->id, 'grade' => 100]);
        $this->context = \context_module::instance($assign->cmid);
        $this->generator = $gen->get_plugin_generator('gradingform_sinopia');
        $this->setUser($this->teacher);
    }

    /**
     * A controller for the assignment with the grade range set as mod_assign does.
     *
     * @param int $maxgrade
     * @return \gradingform_sinopia_controller
     */
    protected function controller(int $maxgrade = 100): \gradingform_sinopia_controller {
        $controller = get_grading_manager($this->context, 'mod_assign', 'submissions')->get_controller('sinopia');
        $controller->set_grade_range(make_grades_menu($maxgrade), true);
        return $controller;
    }

    /**
     * Saving and loading keeps every part of the rubric.
     */
    public function test_save_and_load(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $this->assertTrue($controller->is_form_available());
        $data = $controller->get_rubric_data();
        $this->assertCount(10, $data['bands']);
        $this->assertCount(4, $data['criteria']);
        $this->assertSame('Merit', $data['bands'][5]['classification']);
        $this->assertEquals(25.0, $data['criteria'][2]['weight']);
        $this->assertCount(10, $data['criteria'][0]['descriptors']);
    }

    /**
     * Editing keeps ids so marks stay linked, and removing a criterion removes its descriptors.
     */
    public function test_update_keeps_ids(): void {
        global $DB;
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $data = $controller->get_rubric_data();
        $firstid = $data['criteria'][0]['id'];
        $removedid = $data['criteria'][3]['id'];
        $data['criteria'][0]['title'] = 'Renamed';
        $data['criteria'][0]['descriptors'][5] = 'Good work';
        $data['criteria'][0]['weight'] = 50;
        unset($data['criteria'][3]);
        [$clean, $errors] = rubric_data::clean(
            $data,
            array_column($data['bands'], 'id'),
            array_column($data['criteria'], 'id')
        );
        $this->assertSame([], $errors);

        $this->assertTrue($controller->is_structural_change($clean));
        $controller->update_definition((object) ['sinopia' => $clean]);
        $controller = $this->controller();
        $saved = $controller->get_rubric_data();
        $this->assertCount(3, $saved['criteria']);
        $this->assertSame($firstid, $saved['criteria'][0]['id']);
        $this->assertSame('Renamed', $saved['criteria'][0]['title']);
        $this->assertSame('Good work', $saved['criteria'][0]['descriptors'][5]);
        $this->assertFalse($DB->record_exists('gradingform_sinopia_cell', ['criterionid' => $removedid]));

        // Wording changes alone are not structural.
        $saved['criteria'][1]['description'] = 'New wording';
        [$clean] = rubric_data::clean($saved, array_column($saved['bands'], 'id'), array_column($saved['criteria'], 'id'));
        $this->assertFalse($controller->is_structural_change($clean));
    }

    /**
     * Marking calculates the weighted mark and the gradebook grade.
     */
    public function test_marking(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $value = $this->generator->marks_value($controller, [65, 72, 58, 81]);
        $this->assertTrue($instance->validate_grading_element($value));
        // The average of 65, 72, 58 and 81 is 69.
        $this->assertEquals(69, $instance->submit_and_get_grade($value, 1));

        $filling = $instance->get_filling(true);
        $this->assertEquals(69, $filling['overall']['calculatedmark']);
        $bands = array_column($controller->get_rubric_data()['bands'], 'id');
        $criteria = array_column($controller->get_rubric_data()['criteria'], 'id');
        // 65 falls in the 60-69 band, the sixth.
        $this->assertEquals($bands[5], $filling['criteria'][$criteria[0]]['bandid']);
        $this->assertSame('Comment 1', $filling['criteria'][$criteria[0]]['remark']);
    }

    /**
     * The grade is scaled to the assignment's maximum grade.
     */
    public function test_marking_scaled(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller(20);
        $instance = $controller->create_instance($this->teacher->id, 1);
        $value = $this->generator->marks_value($controller, [65, 65, 65, 65]);
        $this->assertEquals(13, $instance->submit_and_get_grade($value, 1));
    }

    /**
     * Weighted rubric with the template's second example.
     */
    public function test_weighted_marking(): void {
        $data = rubric_data::builtin_template();
        $data['criteria'][] = $data['criteria'][0];
        foreach ([20, 20, 15, 15, 30] as $i => $weight) {
            $data['criteria'][$i]['weight'] = $weight;
            $data['criteria'][$i]['title'] = 'Criterion ' . ($i + 1);
        }
        $this->generator->create_rubric($this->context, $data);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $value = $this->generator->marks_value($controller, [50, 50, 60, 60, 40]);
        $this->assertEquals(50, $instance->submit_and_get_grade($value, 1));
    }

    /**
     * The marker's override replaces the calculated mark, and only when overrides are allowed.
     */
    public function test_override(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $value = $this->generator->marks_value($controller, [65, 65, 65, 65], ['overridemark' => '71.5']);
        $this->assertEquals(72, $instance->submit_and_get_grade($value, 1));

        $data = $controller->get_rubric_data();
        $data['options']['enableoverride'] = 0;
        [$clean] = rubric_data::clean($data, array_column($data['bands'], 'id'), array_column($data['criteria'], 'id'));
        $controller->update_definition((object) ['sinopia' => $clean]);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 2);
        $this->assertEquals(65, $instance->submit_and_get_grade($value, 2));
    }

    /**
     * Missing or out of range marks fail validation and give no grade.
     */
    public function test_validation(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $this->assertFalse($instance->validate_grading_element($this->generator->marks_value($controller, [65, 65, 65])));
        $this->assertFalse($instance->validate_grading_element($this->generator->marks_value($controller, [65, 65, 65, 101])));
        $this->assertFalse($instance->validate_grading_element(
            $this->generator->marks_value($controller, [65, 65, 65, 65], ['overridemark' => 'abc'])
        ));
        $this->assertFalse($instance->validate_grading_element('junk'));
        $instance->update($this->generator->marks_value($controller, [65, 65, 65]));
        $this->assertEquals(-1, $instance->get_grade());
    }

    /**
     * An empty form clears the grade.
     */
    public function test_empty_form(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $value = ['criteria' => [], 'overridemark' => ''];
        $this->assertTrue($instance->is_empty_form($value));
        $this->assertEquals(-1, $instance->submit_and_get_grade($value, 1));
    }

    /**
     * Changing the marks structure flags existing grades for review.
     */
    public function test_regrade_flag(): void {
        global $DB;
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $instance->submit_and_get_grade($this->generator->marks_value($controller, [65, 65, 65, 65]), 1);
        $this->assertTrue($controller->has_active_instances());

        $data = $controller->get_rubric_data();
        $data['bands'][5]['maxmark'] = 68;
        $data['bands'][6]['minmark'] = 69;
        [$clean, $errors] = rubric_data::clean(
            $data,
            array_column($data['bands'], 'id'),
            array_column($data['criteria'], 'id')
        );
        $this->assertSame([], $errors);
        $controller->update_definition((object) ['sinopia' => $clean]);
        $this->assertEquals(
            gradingform_instance::INSTANCE_STATUS_NEEDUPDATE,
            $DB->get_field('grading_instances', 'status', ['id' => $instance->get_id()])
        );
    }

    /**
     * Editing an existing grade copies the marks into a new instance.
     */
    public function test_copy_instance(): void {
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $instance->submit_and_get_grade($this->generator->marks_value(
            $controller,
            [65, 72, 58, 81],
            ['overridemark' => '71']
        ), 1);
        $copyid = $instance->copy($this->teacher->id, 1);
        $copy = $controller->get_or_create_instance($copyid, $this->teacher->id, 1);
        $this->assertEquals($instance->get_filling_as_value(), $copy->get_filling_as_value());
    }

    /**
     * Rubrics can be copied to another area (templates and "reuse a previous form").
     */
    public function test_definition_copy(): void {
        $source = $this->generator->create_rubric($this->context);
        $assign2 = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $manager2 = get_grading_manager(\context_module::instance($assign2->cmid), 'mod_assign', 'submissions');
        $manager2->set_active_method('sinopia');
        $target = $manager2->get_controller('sinopia');
        $target->update_definition($source->get_definition_copy($target));
        $target = $manager2->get_controller('sinopia');
        $this->assertCount(10, $target->get_rubric_data()['bands']);
        $this->assertNotEquals($source->get_rubric_data()['bands'][0]['id'], $target->get_rubric_data()['bands'][0]['id']);
        $this->assertSame($source->get_definition()->name, $target->get_definition()->name);
    }

    /**
     * Deleting the definition removes everything.
     */
    public function test_delete(): void {
        global $DB;
        $this->generator->create_rubric($this->context);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $instance->submit_and_get_grade($this->generator->marks_value($controller, [65, 65, 65, 65]), 1);
        $controller->delete_definition();
        foreach (['band', 'crit', 'cell', 'fill', 'inst'] as $table) {
            $this->assertSame(0, $DB->count_records('gradingform_sinopia_' . $table), $table);
        }
    }

    /**
     * Rendering in every mode escapes text and shows marks only where allowed.
     */
    public function test_rendering(): void {
        global $PAGE;
        $data = rubric_data::builtin_template();
        $data['criteria'][0]['description'] = 'Use <b>evidence</b> & sources';
        $data['options']['showmarksstudent'] = 0;
        $this->generator->create_rubric($this->context, $data);
        $controller = $this->controller();
        $instance = $controller->create_instance($this->teacher->id, 1);
        $marks = $this->generator->marks_value($controller, [65, 72, 58, 81]);
        $firstid = array_key_first($marks['criteria']);
        $marks['criteria'][$firstid]['remark'] = '<script>x</script>Nice';
        $instance->submit_and_get_grade($marks, 1);
        $PAGE->set_url('/');
        $PAGE->set_context($this->context);
        $renderer = $controller->get_renderer($PAGE);
        $rubricdata = $controller->get_rubric_data();
        $value = $instance->get_filling_as_value();

        $preview = $renderer->display_rubric($rubricdata, \gradingform_sinopia_controller::DISPLAY_PREVIEW);
        $this->assertStringContainsString('Knowledge and understanding', $preview);
        $this->assertStringNotContainsString('sinopia-mark-input', $preview);

        $eval = $renderer->display_rubric($rubricdata, \gradingform_sinopia_controller::DISPLAY_EVAL, 'advancedgrading', $value);
        $this->assertStringContainsString('name="advancedgrading[criteria]', $eval);
        // Each criterion's bands form their own radio group, so choosing a band clears the others in that row only.
        $this->assertStringContainsString('name="advancedgrading[criteria][' . $firstid . '][bandid]"', $eval);
        $this->assertStringNotContainsString('overallfeedback', $eval);
        $this->assertStringContainsString('sinopia-selected', $eval);
        $this->assertStringNotContainsString('<script>', $eval);

        $student = $renderer->display_rubric($rubricdata, \gradingform_sinopia_controller::DISPLAY_VIEW, '', $value);
        $this->assertStringContainsString('sinopia-selected', $student);
        $this->assertStringNotContainsString('sinopia-mark-text', $student);
        $this->assertStringNotContainsString('<b>evidence</b>', $student);
        // Tags were removed when the rubric was saved; the ampersand is escaped on output.
        $this->assertStringContainsString('Use evidence &amp; sources', $student);
        $this->assertStringContainsString('Nice', $student);
    }
}
