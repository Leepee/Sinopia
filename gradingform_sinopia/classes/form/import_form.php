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

namespace gradingform_sinopia\form;

use gradingform_sinopia\local\file_format;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for importing a rubric from Excel, CSV or JSON.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Form definition.
     */
    public function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'areaid');
        $form->setType('areaid', PARAM_INT);
        $form->addElement('hidden', 'returnurl');
        $form->setType('returnurl', PARAM_LOCALURL);

        $form->addElement('static', 'importhelp', '', get_string('importhelp', 'gradingform_sinopia'));
        $form->addElement('filepicker', 'rubricfile', get_string('rubricfile', 'gradingform_sinopia'), null, [
            'accepted_types' => ['.xlsx', '.csv', '.json'],
            'maxbytes' => file_format::MAX_FILE_SIZE,
        ]);
        $form->addRule('rubricfile', null, 'required', null, 'client');

        if (!empty($this->_customdata['hasdefinition'])) {
            $form->addElement('advcheckbox', 'keepbands', get_string('keepbands', 'gradingform_sinopia'));
            $form->addHelpButton('keepbands', 'keepbands', 'gradingform_sinopia');
        }
        $this->add_action_buttons(true, get_string('importfile', 'gradingform_sinopia'));
    }
}
