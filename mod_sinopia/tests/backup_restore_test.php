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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

/**
 * Course rollover: backing up a course and restoring it keeps rubrics, marks and links.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_sinopia_activity_task
 * @covers     \restore_sinopia_activity_task
 * @covers     \backup_gradingform_sinopia_plugin
 * @covers     \restore_gradingform_sinopia_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Backs up a course and restores it as a new course.
     *
     * @param int $courseid
     * @param bool $userdata
     * @return int new course id
     */
    protected function backup_and_restore(int $courseid, bool $userdata): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($userdata);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', \core_course_category::get_default()->id);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($userdata);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * The rubric and the activity's link to its assignment survive a rollover.
     */
    public function test_rollover(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Essay']);
        $context = \context_module::instance($assign->cmid);
        $rubricdata = \gradingform_sinopia\local\rubric_data::builtin_template();
        $rubricdata['criteria'][0]['descriptors'][5] = 'Competent attempt at...';
        $rubricdata['criteria'][0]['outcomes'] = 'MLO1';
        $gen->get_plugin_generator('gradingform_sinopia')->create_rubric($context, $rubricdata, 'Essay rubric');
        $gen->create_module('sinopia', ['course' => $course->id, 'assigncmid' => $assign->cmid, 'display' => 1]);

        $newcourseid = $this->backup_and_restore($course->id, false);

        $modinfo = get_fast_modinfo($newcourseid);
        $newassign = array_values($modinfo->get_instances_of('assign'))[0];
        $newsinopia = $DB->get_record('sinopia', ['course' => $newcourseid]);
        $this->assertEquals($newassign->id, $newsinopia->assigncmid);
        $this->assertEquals(1, $newsinopia->display);

        $manager = get_grading_manager($newassign->context, 'mod_assign', 'submissions');
        $this->assertSame('sinopia', $manager->get_active_method());
        $controller = $manager->get_controller('sinopia');
        $this->assertTrue($controller->is_form_available());
        $data = $controller->get_rubric_data();
        $this->assertCount(10, $data['bands']);
        $this->assertCount(4, $data['criteria']);
        $this->assertSame('Competent attempt at...', $data['criteria'][0]['descriptors'][5]);
        $this->assertSame('MLO1', $data['criteria'][0]['outcomes']);
        $this->assertSame('Essay rubric', $controller->get_definition()->name);
    }
}
