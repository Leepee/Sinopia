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
 * Settings form of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_sinopia\local\api;

/**
 * Settings form of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_sinopia_mod_form extends moodleform_mod {
    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $options = [0 => get_string('chooseassignment', 'mod_sinopia')] + api::assignment_options($this->get_course()->id);
        $mform->addElement('select', 'assigncmid', get_string('assignment', 'mod_sinopia'), $options);
        $mform->addHelpButton('assigncmid', 'assignment', 'mod_sinopia');
        $mform->addRule('assigncmid', null, 'required', null, 'client');
        $mform->setType('assigncmid', PARAM_INT);

        $mform->addElement('select', 'display', get_string('display', 'mod_sinopia'), [
            api::DISPLAY_PAGE => get_string('display_page', 'mod_sinopia'),
            api::DISPLAY_EMBED => get_string('display_embed', 'mod_sinopia'),
        ]);
        $mform->addHelpButton('display', 'display', 'mod_sinopia');
        $mform->setDefault('display', api::DISPLAY_PAGE);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * The linked assignment must be in this course.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $options = api::assignment_options($this->get_course()->id);
        if (empty($data['assigncmid']) || !isset($options[$data['assigncmid']])) {
            $errors['assigncmid'] = get_string('err_assignment', 'mod_sinopia');
        }
        return $errors;
    }
}
