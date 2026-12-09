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

namespace mod_sinopia\local;

use context_module;
use moodle_page;
use stdClass;

/**
 * Shared logic of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /** @var int Show the rubric on its own page. */
    public const DISPLAY_PAGE = 0;

    /** @var int Show the rubric on the course page, opened on demand. */
    public const DISPLAY_EMBED = 1;

    /**
     * The Sinopia controller of the linked assignment, when its rubric is ready.
     *
     * @param stdClass $sinopia activity record
     * @return \gradingform_sinopia_controller|null
     */
    public static function get_controller(stdClass $sinopia): ?\gradingform_sinopia_controller {
        global $CFG;
        if (empty($sinopia->assigncmid)) {
            return null;
        }
        $cm = get_coursemodule_from_id('assign', $sinopia->assigncmid, $sinopia->course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager(context_module::instance($cm->id), 'mod_assign', 'submissions');
        if ($manager->get_active_method() !== 'sinopia') {
            return null;
        }
        $controller = $manager->get_controller('sinopia');
        return $controller->is_form_available() ? $controller : null;
    }

    /**
     * The rubric HTML, or a message explaining why it is not available.
     *
     * @param stdClass $sinopia activity record
     * @param context_module $context the activity's context
     * @param moodle_page $page
     * @return string
     */
    public static function render_rubric(stdClass $sinopia, context_module $context, moodle_page $page): string {
        global $OUTPUT;
        $controller = self::get_controller($sinopia);
        if ($controller) {
            return $controller->render_definition($page);
        }
        if (has_capability('moodle/course:manageactivities', $context)) {
            return $OUTPUT->notification(
                get_string('rubricnotavailable_teacher', 'mod_sinopia'),
                \core\output\notification::NOTIFY_WARNING,
                false
            );
        }
        return $OUTPUT->notification(
            get_string('rubricnotavailable', 'mod_sinopia'),
            \core\output\notification::NOTIFY_INFO,
            false
        );
    }

    /**
     * Records that the current user viewed the rubric: event, completion and the view tracking table.
     *
     * @param stdClass $sinopia activity record
     * @param stdClass $course
     * @param \cm_info|stdClass $cm
     * @param context_module $context
     */
    public static function record_view(stdClass $sinopia, stdClass $course, $cm, context_module $context): void {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/completionlib.php');

        $event = \mod_sinopia\event\course_module_viewed::create([
            'objectid' => $sinopia->id,
            'context' => $context,
        ]);
        $event->add_record_snapshot('course', $course);
        $event->add_record_snapshot('sinopia', $sinopia);
        $event->trigger();

        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm);

        if (!isloggedin() || isguestuser()) {
            return;
        }
        $now = time();
        $params = ['sinopiaid' => $sinopia->id, 'userid' => $USER->id];
        $record = $DB->get_record('sinopia_views', $params, 'id, viewcount');
        if ($record) {
            $DB->execute(
                'UPDATE {sinopia_views} SET lastviewed = ?, viewcount = viewcount + 1 WHERE id = ?',
                [$now, $record->id]
            );
            return;
        }
        try {
            $DB->insert_record('sinopia_views', (object) ($params + [
                'firstviewed' => $now,
                'lastviewed' => $now,
                'viewcount' => 1,
            ]));
        } catch (\dml_write_exception $e) {
            // Another request inserted the row at the same moment; count this view on it.
            $DB->execute('UPDATE {sinopia_views} SET lastviewed = ?, viewcount = viewcount + 1
                           WHERE sinopiaid = ? AND userid = ?', [$now, $sinopia->id, $USER->id]);
        }
    }

    /**
     * Assignments in a course that can be linked, keyed by course module id.
     *
     * @param int $courseid
     * @return array cmid => name (marked when the assignment does not use a Sinopia rubric)
     */
    public static function assignment_options(int $courseid): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $options = [];
        $modinfo = get_fast_modinfo($courseid);
        foreach ($modinfo->get_instances_of('assign') as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            $name = format_string($cm->name, true, ['context' => $cm->context]);
            $manager = get_grading_manager($cm->context, 'mod_assign', 'submissions');
            if ($manager->get_active_method() !== 'sinopia') {
                $name = get_string('assignmentnotsinopia', 'mod_sinopia', $name);
            }
            $options[$cm->id] = $name;
        }
        return $options;
    }
}
