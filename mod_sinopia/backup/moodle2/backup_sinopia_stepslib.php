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
 * Backup structure of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup structure of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_sinopia_activity_structure_step extends backup_activity_structure_step {
    /**
     * Defines the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $sinopia = new backup_nested_element('sinopia', ['id'], [
            'name', 'intro', 'introformat', 'assigncmid', 'display', 'timecreated', 'timemodified']);
        $views = new backup_nested_element('views');
        $view = new backup_nested_element('view', ['id'], ['userid', 'firstviewed', 'lastviewed', 'viewcount']);

        $sinopia->add_child($views);
        $views->add_child($view);

        $sinopia->set_source_table('sinopia', ['id' => backup::VAR_ACTIVITYID]);
        if ($userinfo) {
            $view->set_source_table('sinopia_views', ['sinopiaid' => backup::VAR_PARENTID]);
        }
        $view->annotate_ids('user', 'userid');
        $sinopia->annotate_files('mod_sinopia', 'intro', null);

        return $this->prepare_activity_structure($sinopia);
    }
}
