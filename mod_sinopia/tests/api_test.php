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

namespace mod_sinopia;

use mod_sinopia\local\api;

/**
 * Tests for viewing Assessment rubrics and tracking views.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_sinopia\local\api
 * @covers     \mod_sinopia\external\view_rubric
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sinopia\local\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sinopia\external\view_rubric::class)]
final class api_test extends \advanced_testcase {
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass */
    protected $student;
    /** @var \stdClass */
    protected $teacher;
    /** @var \stdClass */
    protected $assign;
    /** @var \stdClass */
    protected $sinopia;

    /**
     * Creates a course with an assignment that has a Sinopia rubric, and an Assessment rubric linked to it.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1]);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->student = $gen->create_and_enrol($this->course, 'student');
        $this->assign = $gen->create_module('assign', ['course' => $this->course->id]);
        $this->setUser($this->teacher);
        $gen->get_plugin_generator('gradingform_sinopia')->create_rubric(\context_module::instance($this->assign->cmid));
        $this->sinopia = $gen->create_module('sinopia', [
            'course' => $this->course->id,
            'assigncmid' => $this->assign->cmid,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);
    }

    /**
     * Viewing records the first and last view, an event and completion.
     */
    public function test_record_view(): void {
        global $DB;
        $this->setUser($this->student);
        [$course, $cm] = get_course_and_cm_from_cmid($this->sinopia->cmid, 'sinopia');
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('sinopia', ['id' => $this->sinopia->id]);

        $sink = $this->redirectEvents();
        api::record_view($record, $course, $cm, $context);
        $events = $sink->get_events();
        $viewed = array_filter($events, fn($e) => $e instanceof \mod_sinopia\event\course_module_viewed);
        $this->assertCount(1, $viewed);
        $sink->close();

        $view = $DB->get_record('sinopia_views', ['sinopiaid' => $this->sinopia->id, 'userid' => $this->student->id]);
        $this->assertEquals(1, $view->viewcount);
        $this->assertEquals($view->firstviewed, $view->lastviewed);

        $this->waitForSecond();
        api::record_view($record, $course, $cm, $context);
        $view2 = $DB->get_record('sinopia_views', ['sinopiaid' => $this->sinopia->id, 'userid' => $this->student->id]);
        $this->assertEquals(2, $view2->viewcount);
        $this->assertEquals($view->firstviewed, $view2->firstviewed);
        $this->assertGreaterThan($view->lastviewed, $view2->lastviewed);

        $completion = new \completion_info($course);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $this->student->id)->completionstate);
    }

    /**
     * The rubric is shown when the linked assignment has a ready Sinopia rubric.
     */
    public function test_render_rubric(): void {
        global $DB, $PAGE;
        $this->setUser($this->student);
        $record = $DB->get_record('sinopia', ['id' => $this->sinopia->id]);
        $context = \context_module::instance($this->sinopia->cmid);
        $PAGE->set_url('/mod/sinopia/view.php', ['id' => $this->sinopia->cmid]);
        $PAGE->set_context($context);
        $html = api::render_rubric($record, $context, $PAGE);
        $this->assertStringContainsString('Knowledge and understanding', $html);

        $record->assigncmid = 0;
        $html = api::render_rubric($record, $context, $PAGE);
        $this->assertStringContainsString(get_string('rubricnotavailable', 'mod_sinopia'), $html);
    }

    /**
     * The web service used on the course page records the view and returns the rubric.
     */
    public function test_view_rubric_external(): void {
        global $DB;
        $this->setUser($this->student);
        $result = \mod_sinopia\external\view_rubric::execute($this->sinopia->cmid);
        $result = \core_external\external_api::clean_returnvalue(\mod_sinopia\external\view_rubric::execute_returns(), $result);
        $this->assertStringContainsString('Cognitive skills', $result['html']);
        $this->assertTrue($DB->record_exists('sinopia_views', ['sinopiaid' => $this->sinopia->id, 'userid' => $this->student->id]));

        // Users not enrolled in the course cannot use it.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        \mod_sinopia\external\view_rubric::execute($this->sinopia->cmid);
    }

    /**
     * Only assignments in the course are offered, marked when they have no Sinopia rubric.
     */
    public function test_assignment_options(): void {
        $other = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'name' => 'Plain']);
        $options = api::assignment_options($this->course->id);
        $this->assertArrayHasKey($this->assign->cmid, $options);
        $this->assertStringContainsString('no Sinopia rubric yet', $options[$other->cmid]);
        $this->assertStringNotContainsString('no Sinopia rubric yet', $options[$this->assign->cmid]);
    }

    /**
     * The report lists students with and without views, but not teachers.
     */
    public function test_report_table(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/tablelib.php');
        $student2 = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->student);
        [$course, $cm] = get_course_and_cm_from_cmid($this->sinopia->cmid, 'sinopia');
        $context = \context_module::instance($cm->id);
        api::record_view($DB->get_record('sinopia', ['id' => $this->sinopia->id]), $course, $cm, $context);

        $this->setUser($this->teacher);
        $table = new \mod_sinopia\output\report_table(
            $DB->get_record('sinopia', ['id' => $this->sinopia->id]),
            $context,
            0,
            new \moodle_url('/mod/sinopia/report.php', ['id' => $cm->id])
        );
        $table->setup();
        $table->query_db(50, false);
        $rows = array_column(array_map(fn($r) => (array) $r, $table->rawdata), null, 'id');
        $this->assertCount(2, $rows);
        $this->assertEquals(1, $rows[$this->student->id]['viewcount']);
        $this->assertEquals(0, $rows[$student2->id]['viewcount']);
        $this->assertArrayNotHasKey($this->teacher->id, $rows);
    }
}
