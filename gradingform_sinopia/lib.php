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
 * Sinopia rubric grading method: controller and instance classes.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/grade/grading/form/lib.php');

use gradingform_sinopia\local\calculator;
use gradingform_sinopia\local\rubric_data;

/**
 * Manages a Sinopia rubric definition: loading, saving, copying and rendering.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_sinopia_controller extends gradingform_controller {
    /** @var int Shown to someone looking at the rubric before marking. */
    public const DISPLAY_PREVIEW = 1;
    /** @var int Shown to a marker filling it in. */
    public const DISPLAY_EVAL = 2;
    /** @var int Shown to a marker, read-only, with the values kept in hidden fields. */
    public const DISPLAY_EVAL_FROZEN = 3;
    /** @var int Shown to a marker reviewing a completed rubric. */
    public const DISPLAY_REVIEW = 4;
    /** @var int Shown to a student with their marks and feedback. */
    public const DISPLAY_VIEW = 5;

    /**
     * Adds the editor link to the activity's settings navigation.
     *
     * @param settings_navigation $settingsnav
     * @param navigation_node|null $node
     */
    public function extend_settings_navigation(settings_navigation $settingsnav, ?navigation_node $node = null) {
        $node->add(
            get_string('definesinopia', 'gradingform_sinopia'),
            $this->get_editor_url(),
            settings_navigation::TYPE_CUSTOM,
            null,
            null,
            new pix_icon('icon', '', 'gradingform_sinopia')
        );
    }

    /**
     * Adds a preview link for students when the rubric is visible before marking.
     *
     * @param global_navigation $navigation
     * @param navigation_node|null $node
     */
    public function extend_navigation(global_navigation $navigation, ?navigation_node $node = null) {
        if (has_capability('moodle/grade:managegradingforms', $this->get_context())) {
            return;
        }
        if ($this->is_form_defined() && !empty($this->get_options()['alwaysshowdefinition'])) {
            $node->add(
                get_string(
                    'previewrubricof',
                    'gradingform_sinopia',
                    get_grading_manager($this->get_areaid())->get_area_title()
                ),
                new moodle_url('/grade/grading/form/sinopia/preview.php', ['areaid' => $this->get_areaid()]),
                settings_navigation::TYPE_CUSTOM
            );
        }
    }

    /**
     * Saves the definition. Expects $newdefinition->sinopia to hold cleaned rubric data.
     *
     * @param stdClass $newdefinition
     * @param int|null $usermodified
     */
    public function update_definition(stdClass $newdefinition, $usermodified = null) {
        $this->save_definition($newdefinition, $usermodified);
    }

    /**
     * Saves the definition and reports whether existing grades are affected.
     *
     * Bands and criteria that keep their ids are updated in place, so existing marks stay linked.
     * Changes to the marks structure (bands' ranges, criteria, weights) flag existing grades for review.
     *
     * @param stdClass $newdefinition
     * @param int|null $usermodified
     * @return bool true when the change affects how existing grades are calculated
     */
    public function save_definition(stdClass $newdefinition, $usermodified = null): bool {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        if ($this->definition === false) {
            // Create a blank definition first so files in the description have an item id.
            parent::update_definition(new stdClass(), $usermodified);
            parent::load_definition();
        }
        $data = $newdefinition->sinopia ?? rubric_data::empty_rubric();
        $data['options'] = array_merge(rubric_data::default_options(), $data['options'] ?? []);
        $newdefinition->options = json_encode($data['options']);
        if (isset($newdefinition->description_editor)) {
            $newdefinition = file_postupdate_standard_editor(
                $newdefinition,
                'description',
                self::description_form_field_options($this->get_context()),
                $this->get_context(),
                'grading',
                'description',
                $this->definition->id
            );
        }

        $current = $this->get_definition(true);
        $definitionid = $current->id;
        $oldoptions = $this->get_options();
        $structural = (bool) $oldoptions['useweighting'] !== (bool) $data['options']['useweighting'];

        // Bands.
        $oldbands = $DB->get_records('gradingform_sinopia_band', ['definitionid' => $definitionid]);
        $bandids = [];
        foreach (array_values($data['bands']) as $i => $band) {
            $record = (object) [
                'definitionid' => $definitionid,
                'sortorder' => $i,
                'name' => $band['name'],
                'classification' => $band['classification'],
                'summary' => $band['summary'],
                'minmark' => $band['minmark'],
                'maxmark' => $band['maxmark'],
                'defaultmark' => $band['defaultmark'],
            ];
            if (!empty($band['id']) && isset($oldbands[$band['id']])) {
                $old = $oldbands[$band['id']];
                $record->id = $old->id;
                if ((float) $old->minmark != (float) $record->minmark || (float) $old->maxmark != (float) $record->maxmark) {
                    $structural = true;
                }
                $DB->update_record('gradingform_sinopia_band', $record);
                unset($oldbands[$band['id']]);
            } else {
                $record->id = $DB->insert_record('gradingform_sinopia_band', $record);
                $structural = true;
            }
            $bandids[$i] = (int) $record->id;
        }
        if ($oldbands) {
            $structural = true;
            [$insql, $params] = $DB->get_in_or_equal(array_keys($oldbands));
            $DB->delete_records_select('gradingform_sinopia_cell', "bandid $insql", $params);
            $DB->set_field_select('gradingform_sinopia_fill', 'bandid', null, "bandid $insql", $params);
            $DB->delete_records_select('gradingform_sinopia_band', "id $insql", $params);
        }

        // Criteria and their descriptors.
        $oldcriteria = $DB->get_records('gradingform_sinopia_crit', ['definitionid' => $definitionid]);
        $oldcells = [];
        if ($oldcriteria) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($oldcriteria));
            foreach ($DB->get_records_select('gradingform_sinopia_cell', "criterionid $insql", $params) as $cell) {
                $oldcells[$cell->criterionid][$cell->bandid] = $cell;
            }
        }
        foreach (array_values($data['criteria']) as $i => $criterion) {
            $record = (object) [
                'definitionid' => $definitionid,
                'sortorder' => $i,
                'title' => $criterion['title'],
                'description' => $criterion['description'],
                'outcomes' => $criterion['outcomes'],
                'weight' => $criterion['weight'],
            ];
            if (!empty($criterion['id']) && isset($oldcriteria[$criterion['id']])) {
                $old = $oldcriteria[$criterion['id']];
                $record->id = $old->id;
                if ($data['options']['useweighting'] && (float) $old->weight != (float) $record->weight) {
                    $structural = true;
                }
                $DB->update_record('gradingform_sinopia_crit', $record);
                unset($oldcriteria[$criterion['id']]);
            } else {
                $record->id = $DB->insert_record('gradingform_sinopia_crit', $record);
                $structural = true;
            }
            foreach ($bandids as $b => $bandid) {
                $descriptor = $criterion['descriptors'][$b] ?? '';
                if (isset($oldcells[$record->id][$bandid])) {
                    $cell = $oldcells[$record->id][$bandid];
                    if ((string) $cell->descriptor !== $descriptor) {
                        $DB->set_field('gradingform_sinopia_cell', 'descriptor', $descriptor, ['id' => $cell->id]);
                    }
                } else {
                    $DB->insert_record(
                        'gradingform_sinopia_cell',
                        (object) ['criterionid' => $record->id, 'bandid' => $bandid, 'descriptor' => $descriptor]
                    );
                }
            }
        }
        if ($oldcriteria) {
            $structural = true;
            [$insql, $params] = $DB->get_in_or_equal(array_keys($oldcriteria));
            $DB->delete_records_select('gradingform_sinopia_cell', "criterionid $insql", $params);
            $DB->delete_records_select('gradingform_sinopia_fill', "criterionid $insql", $params);
            $DB->delete_records_select('gradingform_sinopia_crit', "id $insql", $params);
        }

        // Common fields (name, description, status, options) last, so timemodified reflects the save.
        unset($newdefinition->sinopia);
        parent::update_definition($newdefinition, $usermodified);
        $this->load_definition();

        if ($structural && $this->has_active_instances()) {
            $this->mark_for_regrade();
        }
        $transaction->allow_commit();
        return $structural;
    }

    /**
     * Whether saving this data would change how existing grades are calculated.
     *
     * @param array $new cleaned rubric data
     * @return bool
     */
    public function is_structural_change(array $new): bool {
        if (!$this->get_definition()) {
            return false;
        }
        $old = $this->get_rubric_data();
        $useweighting = !empty($new['options']['useweighting']);
        if ((bool) $old['options']['useweighting'] !== $useweighting) {
            return true;
        }
        $oldbands = array_column($old['bands'], null, 'id');
        $seen = 0;
        foreach ($new['bands'] as $band) {
            if (empty($band['id']) || !isset($oldbands[$band['id']])) {
                return true;
            }
            $o = $oldbands[$band['id']];
            if ((float) $o['minmark'] != (float) $band['minmark'] || (float) $o['maxmark'] != (float) $band['maxmark']) {
                return true;
            }
            $seen++;
        }
        if ($seen !== count($oldbands)) {
            return true;
        }
        $oldcriteria = array_column($old['criteria'], null, 'id');
        $seen = 0;
        foreach ($new['criteria'] as $criterion) {
            if (empty($criterion['id']) || !isset($oldcriteria[$criterion['id']])) {
                return true;
            }
            if ($useweighting && (float) $oldcriteria[$criterion['id']]['weight'] != (float) $criterion['weight']) {
                return true;
            }
            $seen++;
        }
        return $seen !== count($oldcriteria);
    }

    /**
     * Flags all active grades as needing review by a marker.
     */
    public function mark_for_regrade() {
        global $DB;
        $DB->set_field(
            'grading_instances',
            'status',
            gradingform_instance::INSTANCE_STATUS_NEEDUPDATE,
            ['definitionid' => $this->definition->id, 'status' => gradingform_instance::INSTANCE_STATUS_ACTIVE]
        );
    }

    /**
     * Loads the definition with its bands, criteria and descriptors into $this->definition->sinopia.
     */
    protected function load_definition() {
        global $DB;
        $record = $DB->get_record('grading_definitions', ['areaid' => $this->areaid, 'method' => $this->get_method_name()]);
        if (!$record) {
            $this->definition = false;
            return;
        }
        $this->definition = $record;
        $options = $this->get_options();
        $data = ['options' => $options, 'bands' => [], 'criteria' => []];
        $bandindex = [];
        $bands = $DB->get_records('gradingform_sinopia_band', ['definitionid' => $record->id], 'sortorder, id');
        foreach ($bands as $band) {
            $bandindex[$band->id] = count($data['bands']);
            $data['bands'][] = [
                'id' => (int) $band->id,
                'name' => $band->name,
                'classification' => (string) $band->classification,
                'summary' => (string) $band->summary,
                'minmark' => (float) $band->minmark,
                'maxmark' => (float) $band->maxmark,
                'defaultmark' => (float) $band->defaultmark,
            ];
        }
        $criteria = $DB->get_records('gradingform_sinopia_crit', ['definitionid' => $record->id], 'sortorder, id');
        $cells = [];
        if ($criteria) {
            $sql = "SELECT c.id, c.criterionid, c.bandid, c.descriptor
                      FROM {gradingform_sinopia_cell} c
                      JOIN {gradingform_sinopia_crit} cr ON cr.id = c.criterionid
                     WHERE cr.definitionid = :definitionid";
            foreach ($DB->get_records_sql($sql, ['definitionid' => $record->id]) as $cell) {
                $cells[$cell->criterionid][$cell->bandid] = (string) $cell->descriptor;
            }
        }
        foreach ($criteria as $criterion) {
            $descriptors = array_fill(0, count($data['bands']), '');
            foreach ($cells[$criterion->id] ?? [] as $bandid => $descriptor) {
                if (isset($bandindex[$bandid])) {
                    $descriptors[$bandindex[$bandid]] = $descriptor;
                }
            }
            $data['criteria'][] = [
                'id' => (int) $criterion->id,
                'title' => $criterion->title,
                'description' => (string) $criterion->description,
                'outcomes' => (string) $criterion->outcomes,
                'weight' => $criterion->weight === null ? null : (float) $criterion->weight,
                'descriptors' => $descriptors,
            ];
        }
        $this->definition->sinopia = $data;
    }

    /**
     * Options of this rubric, with defaults for any that are missing.
     *
     * @return array
     */
    public function get_options() {
        $options = rubric_data::default_options();
        if (!empty($this->definition->options)) {
            $stored = json_decode($this->definition->options, true);
            if (is_array($stored)) {
                foreach ($options as $key => $value) {
                    if (array_key_exists($key, $stored)) {
                        $options[$key] = empty($stored[$key]) ? 0 : 1;
                    }
                }
            }
        }
        return $options;
    }

    /**
     * The rubric data with ids, or an empty structure if there is no definition.
     *
     * @return array
     */
    public function get_rubric_data(): array {
        $definition = $this->get_definition();
        return $definition ? $definition->sinopia : rubric_data::empty_rubric();
    }

    /**
     * Data for the editor form. A new rubric starts from the site template.
     *
     * @return stdClass
     */
    public function get_definition_for_editing() {
        $definition = $this->get_definition();
        $properties = new stdClass();
        $properties->areaid = $this->areaid;
        if ($definition) {
            foreach (['id', 'name', 'description', 'descriptionformat', 'status'] as $key) {
                $properties->$key = $definition->$key;
            }
            $properties = file_prepare_standard_editor(
                $properties,
                'description',
                self::description_form_field_options($this->get_context()),
                $this->get_context(),
                'grading',
                'description',
                $definition->id
            );
            $properties->sinopia = $definition->sinopia;
        } else {
            $template = rubric_data::site_template();
            $properties->name = get_grading_manager($this->areaid)->get_area_title();
            $properties->sinopia = $template;
        }
        return $properties;
    }

    /**
     * Copy of the definition for another area (used by templates and "reuse a previous form").
     *
     * @param gradingform_controller $target
     * @return stdClass
     */
    public function get_definition_copy(gradingform_controller $target) {
        $new = parent::get_definition_copy($target);
        $old = $this->get_definition_for_editing();
        $new->description_editor = $old->description_editor;
        $new->sinopia = rubric_data::without_ids($old->sinopia);
        return $new;
    }

    /**
     * Options for the description editor.
     *
     * @param context $context
     * @return array
     */
    public static function description_form_field_options($context) {
        global $CFG;
        return [
            'maxfiles' => -1,
            'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes),
            'context' => $context,
        ];
    }

    /**
     * The formatted description of the rubric.
     *
     * @return string
     */
    public function get_formatted_description() {
        if (!isset($this->definition->description)) {
            return '';
        }
        $context = $this->get_context();
        $description = file_rewrite_pluginfile_urls(
            $this->definition->description,
            'pluginfile.php',
            $context->id,
            'grading',
            'description',
            $this->definition->id,
            self::description_form_field_options($context)
        );
        return format_text($description, $this->definition->descriptionformat, ['context' => $context]);
    }

    /**
     * The plugin renderer.
     *
     * @param moodle_page $page
     * @return gradingform_sinopia_renderer
     */
    public function get_renderer(moodle_page $page) {
        return $page->get_renderer('gradingform_sinopia');
    }

    /**
     * Shows the rubric before marking, to markers and (if allowed) students.
     *
     * @param moodle_page $page
     * @return string
     */
    public function render_preview(moodle_page $page) {
        if (!$this->is_form_defined()) {
            throw new coding_exception('It is the caller\'s responsibility to make sure that the form is actually defined');
        }
        $canmanage = has_capability('moodle/grade:managegradingforms', $page->context);
        if (!$canmanage && empty($this->get_options()['alwaysshowdefinition'])) {
            return '';
        }
        return $this->render_definition($page);
    }

    /**
     * Shows the rubric definition with its description, regardless of the preview option.
     *
     * Used by the Assessment rubric activity, where the teacher has chosen to publish the rubric.
     *
     * @param moodle_page $page
     * @return string
     */
    public function render_definition(moodle_page $page): string {
        $output = $this->get_renderer($page);
        $html = '';
        $description = $this->get_formatted_description();
        if (trim(strip_tags($description, '<img>')) !== '') {
            $html .= $output->box($description, 'gradingform_sinopia-description');
        }
        return $html . $output->display_rubric($this->get_rubric_data(), self::DISPLAY_PREVIEW);
    }

    /**
     * Deletes bands, criteria, descriptors and all marking data of this definition.
     */
    protected function delete_plugin_definition() {
        global $DB;
        $definitionid = $this->definition->id;
        $instances = $DB->get_fieldset_select('grading_instances', 'id', 'definitionid = ?', [$definitionid]);
        if ($instances) {
            [$insql, $params] = $DB->get_in_or_equal($instances);
            $DB->delete_records_select('gradingform_sinopia_fill', "instanceid $insql", $params);
            $DB->delete_records_select('gradingform_sinopia_inst', "instanceid $insql", $params);
            $DB->delete_records_select('grading_instances', "id $insql", $params);
        }
        $criteria = $DB->get_fieldset_select('gradingform_sinopia_crit', 'id', 'definitionid = ?', [$definitionid]);
        if ($criteria) {
            [$insql, $params] = $DB->get_in_or_equal($criteria);
            $DB->delete_records_select('gradingform_sinopia_cell', "criterionid $insql", $params);
        }
        $DB->delete_records('gradingform_sinopia_crit', ['definitionid' => $definitionid]);
        $DB->delete_records('gradingform_sinopia_band', ['definitionid' => $definitionid]);
    }

    /**
     * Returns the instance to edit, resuming an unfinished draft by the same marker if there is one.
     *
     * @param int $instanceid
     * @param int $raterid
     * @param int $itemid
     * @return gradingform_instance
     */
    public function get_or_create_instance($instanceid, $raterid, $itemid) {
        global $DB;
        if (
            $instanceid && $instance = $DB->get_record(
                'grading_instances',
                ['id' => $instanceid, 'raterid' => $raterid, 'itemid' => $itemid],
                '*',
                IGNORE_MISSING
            )
        ) {
            return $this->get_instance($instance);
        }
        if ($itemid && $raterid) {
            $params = ['definitionid' => $this->definition->id, 'raterid' => $raterid, 'itemid' => $itemid];
            if ($records = $DB->get_records('grading_instances', $params, 'timemodified DESC', '*', 0, 1)) {
                $record = reset($records);
                $currentinstance = $this->get_current_instance($raterid, $itemid);
                if (
                    $record->status == gradingform_instance::INSTANCE_STATUS_INCOMPLETE &&
                        (!$currentinstance || $record->timemodified > $currentinstance->get_data('timemodified'))
                ) {
                    $record->isrestored = true;
                    return $this->get_instance($record);
                }
            }
        }
        return $this->create_instance($raterid, $itemid);
    }

    /**
     * The completed rubric shown to students with their grade.
     *
     * @param moodle_page $page
     * @param int $itemid
     * @param array $gradinginfo
     * @param string $defaultcontent
     * @param bool $cangrade
     * @return string
     */
    public function render_grade($page, $itemid, $gradinginfo, $defaultcontent, $cangrade) {
        $instances = $this->get_active_instances($itemid);
        if (empty($instances)) {
            return $defaultcontent;
        }
        $output = $this->get_renderer($page);
        $html = '';
        foreach ($instances as $instance) {
            $html .= $output->display_rubric(
                $this->get_rubric_data(),
                $cangrade ? self::DISPLAY_REVIEW : self::DISPLAY_VIEW,
                '',
                $instance->get_filling_as_value()
            );
        }
        return $html;
    }

    /**
     * Extra tables for the template search.
     *
     * @param string $gdid alias of grading_definitions.id
     * @return string
     */
    public static function sql_search_from_tables($gdid) {
        return " LEFT JOIN {gradingform_sinopia_crit} sc ON (sc.definitionid = $gdid)
                 LEFT JOIN {gradingform_sinopia_cell} scl ON (scl.criterionid = sc.id)";
    }

    /**
     * Search conditions for the template search.
     *
     * @param string $token
     * @return array
     */
    public static function sql_search_where($token) {
        global $DB;
        $like = '%' . $DB->sql_like_escape($token) . '%';
        return [
            [
                $DB->sql_like('sc.title', '?', false, false),
                $DB->sql_like('sc.description', '?', false, false),
                $DB->sql_like('scl.descriptor', '?', false, false),
            ],
            [$like, $like, $like],
        ];
    }
}
