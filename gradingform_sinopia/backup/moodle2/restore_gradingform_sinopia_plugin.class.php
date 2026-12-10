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
 * Restore of Sinopia rubric definitions and marks.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores Sinopia bands, criteria, descriptors and marks.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_gradingform_sinopia_plugin extends restore_gradingform_plugin {
    /**
     * Paths of the definition data.
     *
     * @return restore_path_element[]
     */
    protected function define_definition_plugin_structure() {
        return [
            new restore_path_element('gradingform_sinopia_band', $this->get_pathfor('/sinopia_bands/sinopia_band')),
            new restore_path_element('gradingform_sinopia_criterion', $this->get_pathfor('/sinopia_criteria/sinopia_criterion')),
            new restore_path_element(
                'gradingform_sinopia_cell',
                $this->get_pathfor('/sinopia_criteria/sinopia_criterion/sinopia_cells/sinopia_cell')
            ),
        ];
    }

    /**
     * Paths of the marking data.
     *
     * @return restore_path_element[]
     */
    protected function define_instance_plugin_structure() {
        return [
            new restore_path_element('gradingform_sinopia_fill', $this->get_pathfor('/sinopia_fills/sinopia_fill')),
            new restore_path_element('gradingform_sinopia_overall', $this->get_pathfor('/sinopia_overalls/sinopia_overall')),
        ];
    }

    /**
     * Restores a band.
     *
     * @param array $data
     */
    public function process_gradingform_sinopia_band($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->definitionid = $this->get_new_parentid('grading_definition');
        $newid = $DB->insert_record('gradingform_sinopia_band', $data);
        $this->set_mapping('gradingform_sinopia_band', $oldid, $newid);
    }

    /**
     * Restores a criterion.
     *
     * @param array $data
     */
    public function process_gradingform_sinopia_criterion($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->definitionid = $this->get_new_parentid('grading_definition');
        $newid = $DB->insert_record('gradingform_sinopia_crit', $data);
        $this->set_mapping('gradingform_sinopia_criterion', $oldid, $newid);
    }

    /**
     * Restores a descriptor.
     *
     * @param array $data
     */
    public function process_gradingform_sinopia_cell($data) {
        global $DB;
        $data = (object) $data;
        $data->criterionid = $this->get_new_parentid('gradingform_sinopia_criterion');
        $data->bandid = $this->get_mappingid('gradingform_sinopia_band', $data->bandid);
        if ($data->criterionid && $data->bandid) {
            $DB->insert_record('gradingform_sinopia_cell', $data);
        }
    }

    /**
     * Restores a criterion mark.
     *
     * @param array $data
     */
    public function process_gradingform_sinopia_fill($data) {
        global $DB;
        $data = (object) $data;
        $data->instanceid = $this->get_new_parentid('grading_instance');
        $data->criterionid = $this->get_mappingid('gradingform_sinopia_criterion', $data->criterionid);
        $data->bandid = empty($data->bandid) ? null : ($this->get_mappingid('gradingform_sinopia_band', $data->bandid) ?: null);
        if ($data->instanceid && $data->criterionid) {
            $DB->insert_record('gradingform_sinopia_fill', $data);
        }
    }

    /**
     * Restores the calculated and override marks of an instance.
     *
     * @param array $data
     */
    public function process_gradingform_sinopia_overall($data) {
        global $DB;
        $data = (object) $data;
        $data->instanceid = $this->get_new_parentid('grading_instance');
        // Backups from 0.1.x also hold overall feedback, which is no longer kept.
        unset($data->feedback, $data->feedbackformat);
        if ($data->instanceid) {
            $DB->insert_record('gradingform_sinopia_inst', $data);
        }
    }
}
