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
 * Library functions of the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_sinopia\local\api;

/**
 * Features supported by this activity.
 *
 * @param string $feature FEATURE_xx constant
 * @return mixed
 */
function sinopia_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GRADE_OUTCOMES:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Adds an instance.
 *
 * @param stdClass $data
 * @param mod_sinopia_mod_form|null $mform
 * @return int new instance id
 */
function sinopia_add_instance($data, $mform = null) {
    global $DB;
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    $data->assigncmid = (int) ($data->assigncmid ?? 0);
    $data->display = (int) ($data->display ?? api::DISPLAY_PAGE);
    return $DB->insert_record('sinopia', $data);
}

/**
 * Updates an instance.
 *
 * @param stdClass $data
 * @param mod_sinopia_mod_form|null $mform
 * @return bool
 */
function sinopia_update_instance($data, $mform = null) {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $data->assigncmid = (int) ($data->assigncmid ?? 0);
    $data->display = (int) ($data->display ?? api::DISPLAY_PAGE);
    return $DB->update_record('sinopia', $data);
}

/**
 * Deletes an instance and its view tracking.
 *
 * @param int $id
 * @return bool
 */
function sinopia_delete_instance($id) {
    global $DB;
    if (!$DB->record_exists('sinopia', ['id' => $id])) {
        return false;
    }
    $DB->delete_records('sinopia_views', ['sinopiaid' => $id]);
    $DB->delete_records('sinopia', ['id' => $id]);
    return true;
}

/**
 * Course module information cached in modinfo.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|null
 */
function sinopia_get_coursemodule_info($coursemodule) {
    global $DB;
    $sinopia = $DB->get_record('sinopia', ['id' => $coursemodule->instance], 'id, name, intro, introformat, display');
    if (!$sinopia) {
        return null;
    }
    $info = new cached_cm_info();
    $info->name = $sinopia->name;
    $info->customdata = ['display' => (int) $sinopia->display];
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('sinopia', $sinopia, $coursemodule->id, false);
    }
    return $info;
}

/**
 * Embedded rubrics show on the course page instead of linking to their own page.
 *
 * @param cm_info $cm
 */
function sinopia_cm_info_dynamic(cm_info $cm) {
    $customdata = $cm->customdata;
    if (!empty($customdata['display']) && $customdata['display'] == api::DISPLAY_EMBED) {
        $cm->set_no_view_link();
    }
}

/**
 * Embeds the rubric on the course page when the teacher chose that. The rubric itself loads only
 * when a student opens it, so the course page stays fast and each opening is recorded.
 *
 * @param cm_info $cm
 */
function sinopia_cm_info_view(cm_info $cm) {
    global $OUTPUT, $PAGE;
    $customdata = $cm->customdata;
    if (empty($customdata['display']) || $customdata['display'] != api::DISPLAY_EMBED || !$cm->uservisible) {
        return;
    }
    $content = $OUTPUT->render_from_template('mod_sinopia/embed', [
        'cmid' => $cm->id,
        'name' => $cm->get_formatted_name(),
        'url' => (new moodle_url('/mod/sinopia/view.php', ['id' => $cm->id]))->out(false),
        'intro' => $cm->content,
    ]);
    $cm->set_content($content, true);
    $PAGE->requires->js_call_amd('mod_sinopia/embed', 'init');
}

/**
 * Adds the view tracking report to the activity's navigation.
 *
 * @param settings_navigation $settingsnav
 * @param navigation_node $node
 */
function sinopia_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $node) {
    $cm = $settingsnav->get_page()->cm;
    if ($cm && has_capability('mod/sinopia:viewreport', $cm->context)) {
        $node->add(
            get_string('viewreport', 'mod_sinopia'),
            new moodle_url('/mod/sinopia/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'sinopiareport',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Elements for the course reset form.
 *
 * @param MoodleQuickForm $mform
 */
function sinopia_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'sinopiaheader', get_string('modulenameplural', 'mod_sinopia'));
    $mform->addElement('advcheckbox', 'reset_sinopia_views', get_string('resetviews', 'mod_sinopia'));
}

/**
 * Defaults for the course reset form.
 *
 * @param stdClass $course
 * @return array
 */
function sinopia_reset_course_form_defaults($course) {
    return ['reset_sinopia_views' => 1];
}

/**
 * Removes view tracking when a course is reset.
 *
 * @param stdClass $data
 * @return array status
 */
function sinopia_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_sinopia_views)) {
        $DB->delete_records_select(
            'sinopia_views',
            'sinopiaid IN (SELECT id FROM {sinopia} WHERE course = ?)',
            [$data->courseid]
        );
        $status[] = [
            'component' => get_string('modulenameplural', 'mod_sinopia'),
            'item' => get_string('resetviews', 'mod_sinopia'),
            'error' => false,
        ];
    }
    return $status;
}
