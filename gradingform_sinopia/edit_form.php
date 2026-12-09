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
 * Form for editing a Sinopia rubric.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/lib.php');

use gradingform_sinopia\local\rubric_data;

/**
 * Editor form. The grid itself is drawn by gradingform_sinopia/editor and kept in a hidden JSON field.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_sinopia_edit_form extends moodleform {
    /** @var array|null cleaned rubric data, available after validation */
    protected $cleaned = null;

    /**
     * Form definition.
     */
    public function definition() {
        $form = $this->_form;
        /** @var gradingform_sinopia_controller $controller */
        $controller = $this->_customdata['controller'];

        $form->addElement('hidden', 'areaid');
        $form->setType('areaid', PARAM_INT);
        $form->addElement('hidden', 'returnurl');
        $form->setType('returnurl', PARAM_LOCALURL);
        $form->addElement('hidden', 'sinopiajson');
        $form->setType('sinopiajson', PARAM_RAW);

        $form->addElement('text', 'name', get_string('name', 'gradingform_sinopia'), ['size' => 52, 'maxlength' => 255]);
        $form->addRule('name', get_string('required'), 'required', null, 'client');
        $form->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $form->setType('name', PARAM_TEXT);

        $form->addElement(
            'editor',
            'description_editor',
            get_string('description', 'gradingform_sinopia'),
            ['rows' => 4],
            gradingform_sinopia_controller::description_form_field_options($this->_customdata['context'])
        );
        $form->setType('description_editor', PARAM_RAW);

        $choices = [
            gradingform_controller::DEFINITION_STATUS_DRAFT => get_string('statusdraft', 'core_grading'),
            gradingform_controller::DEFINITION_STATUS_READY => get_string('statusready', 'core_grading'),
        ];
        $form->addElement('select', 'status', get_string('status', 'gradingform_sinopia'), $choices)->freeze();

        $form->addElement('header', 'optionshdr', get_string('options', 'gradingform_sinopia'));
        $form->setExpanded('optionshdr', false);
        foreach (array_keys(rubric_data::default_options()) as $option) {
            $form->addElement('advcheckbox', $option, get_string('option_' . $option, 'gradingform_sinopia'));
            $form->addHelpButton($option, 'option_' . $option, 'gradingform_sinopia');
        }

        $form->addElement('header', 'rubrichdr', get_string('rubric', 'gradingform_sinopia'));
        $form->setExpanded('rubrichdr', true);
        if ($controller->has_active_instances()) {
            $form->addElement(
                'static',
                'regradewarning',
                '',
                html_writer::div(get_string('regradewarning', 'gradingform_sinopia'), 'alert alert-warning')
            );
            $form->addElement('advcheckbox', 'confirmregrade', '', get_string('confirmregrade', 'gradingform_sinopia'));
        }
        $fullscreen = html_writer::tag(
            'button',
            html_writer::span(get_string('fullscreen', 'gradingform_sinopia'), 'sinopia-when-normal') .
            html_writer::span(get_string('exitfullscreen', 'gradingform_sinopia'), 'sinopia-when-full'),
            ['type' => 'button', 'class' => 'btn btn-secondary btn-sm', 'data-action' => 'sinopia-fullscreen',
            'aria-pressed' => 'false']
        );
        $editor = html_writer::div(
            html_writer::div($fullscreen, 'sinopia-toolbar d-flex justify-content-end mb-2') .
            html_writer::tag('noscript', get_string('editorneedsjs', 'gradingform_sinopia')) .
            html_writer::div('', '', ['data-region' => 'sinopia-editor-grid']),
            'gradingform_sinopia sinopia-editor',
            ['id' => 'sinopia-editor', 'data-region' => 'sinopia-editor']
        );
        $form->addElement('static', 'sinopiaeditor', '', $editor);

        $buttons = [];
        $buttons[] = $form->createElement('submit', 'savesinopia', get_string('saveandmakeready', 'gradingform_sinopia'));
        if ($this->_customdata['allowdraft']) {
            $buttons[] = $form->createElement('submit', 'savesinopiadraft', get_string('saveasdraft', 'gradingform_sinopia'));
        }
        $buttons[] = $form->createElement('cancel');
        $form->addGroup($buttons, 'buttonar', '', [' '], false);
        $form->closeHeaderBefore('buttonar');
    }

    /**
     * Hides the status when the rubric is new and relabels the save button for ready rubrics.
     */
    public function definition_after_data() {
        $form = $this->_form;
        $status = $form->getElement('status')->getValue();
        if (empty($status) || empty(reset($status))) {
            $form->removeElement('status');
        }
    }

    /**
     * Cleans and validates the rubric grid.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        /** @var gradingform_sinopia_controller $controller */
        $controller = $this->_customdata['controller'];
        $raw = json_decode($data['sinopiajson'] ?? '', true);
        if (is_array($raw)) {
            $raw['options'] = [];
            foreach (array_keys(rubric_data::default_options()) as $option) {
                $raw['options'][$option] = !empty($data[$option]);
            }
        }
        $current = $controller->get_rubric_data();
        [$clean, $rubricerrors] = rubric_data::clean(
            $raw,
            array_column($current['bands'], 'id'),
            array_column($current['criteria'], 'id')
        );
        if ($rubricerrors) {
            $errors['sinopiaeditor'] = html_writer::alist(array_map('s', $rubricerrors));
        } else if (
            $controller->has_active_instances() && empty($data['confirmregrade'])
                && $controller->is_structural_change($clean)
        ) {
            $errors['confirmregrade'] = get_string('err_confirmregrade', 'gradingform_sinopia');
        }
        $this->cleaned = $clean;
        return $errors;
    }

    /**
     * Submitted data with the cleaned rubric in ->sinopia and the status set from the button pressed.
     *
     * @return stdClass|null
     */
    public function get_data() {
        $data = parent::get_data();
        if (!$data) {
            return null;
        }
        $data->sinopia = $this->cleaned;
        foreach (array_keys(rubric_data::default_options()) as $option) {
            unset($data->$option);
        }
        unset($data->sinopiajson, $data->confirmregrade);
        if (!empty($data->savesinopia)) {
            $data->status = gradingform_controller::DEFINITION_STATUS_READY;
        } else if (!empty($data->savesinopiadraft)) {
            $data->status = gradingform_controller::DEFINITION_STATUS_DRAFT;
        }
        unset($data->savesinopia, $data->savesinopiadraft);
        return $data;
    }
}
