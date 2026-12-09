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
 * Restore task of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/sinopia/backup/moodle2/restore_sinopia_stepslib.php');

/**
 * Restore task of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_sinopia_activity_task extends restore_activity_task {
    /**
     * No specific settings.
     */
    protected function define_my_settings() {
    }

    /**
     * Adds the structure step.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_sinopia_activity_structure_step('sinopia_structure', 'sinopia.xml'));
    }

    /**
     * Content to decode.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('sinopia', ['intro'], 'sinopia')];
    }

    /**
     * Link decoding rules.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('SINOPIAVIEWBYID', '/mod/sinopia/view.php?id=$1', 'course_module'),
            new restore_decode_rule('SINOPIAINDEX', '/mod/sinopia/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Log restore rules.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [
            new restore_log_rule('sinopia', 'view', 'view.php?id={course_module}', '{sinopia}'),
        ];
    }

    /**
     * Course log restore rules.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules_for_course() {
        return [new restore_log_rule('sinopia', 'view all', 'index.php?id={course}', null)];
    }

    /**
     * Relinks the activity to the restored copy of its assignment.
     *
     * When the assignment was restored too (course import, rollover or full backup) the link follows it.
     * When only this activity is restored into its original course (for example when duplicating it),
     * the link stays. Otherwise the link is cleared and the teacher chooses the assignment again.
     */
    public function after_restore() {
        global $DB;
        $sinopia = $DB->get_record('sinopia', ['id' => $this->get_activityid()], 'id, course, assigncmid');
        if (!$sinopia || empty($sinopia->assigncmid)) {
            return;
        }
        $mapping = restore_dbops::get_backup_ids_record($this->get_restoreid(), 'course_module', $sinopia->assigncmid);
        $newcmid = $mapping ? (int) $mapping->newitemid : 0;
        if (!$newcmid) {
            $samecourse = $this->get_courseid() == $this->get_info()->original_course_id;
            $stillthere = $samecourse && $DB->record_exists(
                'course_modules',
                ['id' => $sinopia->assigncmid, 'course' => $sinopia->course]
            );
            $newcmid = $stillthere ? $sinopia->assigncmid : 0;
        }
        if ($newcmid != $sinopia->assigncmid) {
            $DB->set_field('sinopia', 'assigncmid', $newcmid, ['id' => $sinopia->id]);
        }
    }
}
