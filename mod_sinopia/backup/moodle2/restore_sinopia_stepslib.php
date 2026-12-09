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
 * Restore structure of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore structure of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_sinopia_activity_structure_step extends restore_activity_structure_step {
    /**
     * Paths to restore.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [new restore_path_element('sinopia', '/activity/sinopia')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('sinopia_view', '/activity/sinopia/views/view');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the activity record.
     *
     * @param array $data
     */
    protected function process_sinopia($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('sinopia', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restores a user's view record.
     *
     * @param array $data
     */
    protected function process_sinopia_view($data) {
        global $DB;
        $data = (object) $data;
        $data->sinopiaid = $this->get_new_parentid('sinopia');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->userid && !$DB->record_exists('sinopia_views', ['sinopiaid' => $data->sinopiaid, 'userid' => $data->userid])) {
            $DB->insert_record('sinopia_views', $data);
        }
    }

    /**
     * Restores intro files.
     */
    protected function after_execute() {
        $this->add_related_files('mod_sinopia', 'intro', null);
    }
}
