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
 * Backup of Sinopia rubric definitions and marks.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds Sinopia bands, criteria, descriptors and marks to activity backups.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_gradingform_sinopia_plugin extends backup_gradingform_plugin {
    /**
     * Bands, criteria and descriptors of a definition.
     *
     * @return backup_plugin_element
     */
    protected function define_definition_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../method', 'sinopia');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $bands = new backup_nested_element('sinopia_bands');
        $band = new backup_nested_element('sinopia_band', ['id'], [
            'sortorder', 'name', 'classification', 'summary', 'minmark', 'maxmark', 'defaultmark']);
        $criteria = new backup_nested_element('sinopia_criteria');
        $criterion = new backup_nested_element('sinopia_criterion', ['id'], [
            'sortorder', 'title', 'description', 'outcomes', 'weight']);
        $cells = new backup_nested_element('sinopia_cells');
        $cell = new backup_nested_element('sinopia_cell', ['id'], ['bandid', 'descriptor']);

        $wrapper->add_child($bands);
        $bands->add_child($band);
        $wrapper->add_child($criteria);
        $criteria->add_child($criterion);
        $criterion->add_child($cells);
        $cells->add_child($cell);

        $band->set_source_table('gradingform_sinopia_band', ['definitionid' => backup::VAR_PARENTID], 'sortorder ASC');
        $criterion->set_source_table('gradingform_sinopia_crit', ['definitionid' => backup::VAR_PARENTID], 'sortorder ASC');
        $cell->set_source_table('gradingform_sinopia_cell', ['criterionid' => backup::VAR_PARENTID]);

        return $plugin;
    }

    /**
     * Marks and comments of a grading instance.
     *
     * @return backup_plugin_element
     */
    protected function define_instance_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../../../method', 'sinopia');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $fills = new backup_nested_element('sinopia_fills');
        $fill = new backup_nested_element('sinopia_fill', ['id'], ['criterionid', 'bandid', 'mark', 'remark', 'remarkformat']);
        $overalls = new backup_nested_element('sinopia_overalls');
        $overall = new backup_nested_element('sinopia_overall', ['id'], [
            'feedback', 'feedbackformat', 'calculatedmark', 'overridemark']);

        $wrapper->add_child($fills);
        $fills->add_child($fill);
        $wrapper->add_child($overalls);
        $overalls->add_child($overall);

        $fill->set_source_sql('SELECT f.*
                                 FROM {gradingform_sinopia_fill} f
                                 JOIN {grading_instances} gi ON gi.id = f.instanceid
                                 JOIN {gradingform_sinopia_crit} c ON c.id = f.criterionid AND c.definitionid = gi.definitionid
                                WHERE f.instanceid = :instanceid', ['instanceid' => backup::VAR_PARENTID]);
        $overall->set_source_table('gradingform_sinopia_inst', ['instanceid' => backup::VAR_PARENTID]);

        return $plugin;
    }
}
