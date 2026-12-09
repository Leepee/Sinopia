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
 * Sinopia rubric grading instance.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/grade/grading/form/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/sinopia/lib.php');

use gradingform_sinopia\local\calculator;

/**
 * One marker's completed (or in progress) Sinopia rubric for one student.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_sinopia_instance extends gradingform_instance {
    /** @var array|null cached filling */
    protected $filling = null;

    /**
     * Deletes this unfinished instance.
     */
    public function cancel() {
        global $DB;
        parent::cancel();
        $DB->delete_records('gradingform_sinopia_fill', ['instanceid' => $this->get_id()]);
        $DB->delete_records('gradingform_sinopia_inst', ['instanceid' => $this->get_id()]);
    }

    /**
     * Duplicates the instance, for example when a marker edits an existing grade.
     *
     * @param int $raterid
     * @param int $itemid
     * @return int new instance id
     */
    public function copy($raterid, $itemid) {
        global $DB;
        $instanceid = parent::copy($raterid, $itemid);
        $filling = $this->get_filling();
        foreach ($filling['criteria'] as $record) {
            $record = (object) $record;
            unset($record->id);
            $record->instanceid = $instanceid;
            $DB->insert_record('gradingform_sinopia_fill', $record);
        }
        if ($filling['overall']) {
            $record = (object) $filling['overall'];
            unset($record->id);
            $record->instanceid = $instanceid;
            $DB->insert_record('gradingform_sinopia_inst', $record);
        }
        return $instanceid;
    }

    /**
     * The stored marks: ['criteria' => criterion id => record array, 'overall' => record array or null].
     *
     * @param bool $force reload from the database
     * @return array
     */
    public function get_filling(bool $force = false): array {
        global $DB;
        if ($this->filling === null || $force) {
            $this->filling = ['criteria' => [], 'overall' => null];
            foreach ($DB->get_records('gradingform_sinopia_fill', ['instanceid' => $this->get_id()]) as $record) {
                $this->filling['criteria'][$record->criterionid] = (array) $record;
            }
            $overall = $DB->get_record('gradingform_sinopia_inst', ['instanceid' => $this->get_id()]);
            $this->filling['overall'] = $overall ? (array) $overall : null;
        }
        return $this->filling;
    }

    /**
     * The stored marks in the same shape as a submitted form.
     *
     * @return array
     */
    public function get_filling_as_value(): array {
        $filling = $this->get_filling();
        $value = ['criteria' => [], 'feedback' => '', 'overridemark' => ''];
        foreach ($filling['criteria'] as $criterionid => $record) {
            $value['criteria'][$criterionid] = [
                'bandid' => $record['bandid'],
                'mark' => $record['mark'] === null ? '' : format_float($record['mark'], -1, false),
                'remark' => (string) $record['remark'],
            ];
        }
        if ($filling['overall']) {
            $value['feedback'] = (string) $filling['overall']['feedback'];
            $value['overridemark'] = $filling['overall']['overridemark'] === null ? ''
                : format_float($filling['overall']['overridemark'], -1, false);
        }
        return $value;
    }

    /**
     * Whether nothing at all was entered.
     *
     * @param array $elementvalue
     * @return bool
     */
    public function is_empty_form($elementvalue) {
        foreach ($this->get_controller()->get_rubric_data()['criteria'] as $criterion) {
            $value = $elementvalue['criteria'][$criterion['id']] ?? [];
            if (trim((string) ($value['mark'] ?? '')) !== '' || trim((string) ($value['remark'] ?? '')) !== '') {
                return false;
            }
        }
        return trim((string) ($elementvalue['feedback'] ?? '')) === ''
            && trim((string) ($elementvalue['overridemark'] ?? '')) === '';
    }

    /**
     * Removes all marks of this instance.
     *
     * @param array $data
     */
    public function clear_attempt($data) {
        global $DB;
        $DB->delete_records('gradingform_sinopia_fill', ['instanceid' => $this->get_id()]);
        $DB->delete_records('gradingform_sinopia_inst', ['instanceid' => $this->get_id()]);
        $this->filling = null;
    }

    /**
     * Every criterion needs a mark between 0 and 100; an override, if given, must be in range too.
     *
     * @param array $elementvalue
     * @return bool
     */
    public function validate_grading_element($elementvalue) {
        return empty($this->get_validation_errors($elementvalue));
    }

    /**
     * Problems with a submitted rubric, as messages for the marker.
     *
     * @param mixed $elementvalue
     * @return string[]
     */
    public function get_validation_errors($elementvalue): array {
        $errors = [];
        if (!is_array($elementvalue)) {
            return [get_string('err_markmissing', 'gradingform_sinopia')];
        }
        foreach ($this->get_controller()->get_rubric_data()['criteria'] as $criterion) {
            $mark = self::parse_mark($elementvalue['criteria'][$criterion['id']]['mark'] ?? null);
            if ($mark === null) {
                $errors[] = get_string('err_markfor', 'gradingform_sinopia', $criterion['title']);
            }
        }
        $override = trim((string) ($elementvalue['overridemark'] ?? ''));
        if ($override !== '' && self::parse_mark($override) === null) {
            $errors[] = get_string('err_override', 'gradingform_sinopia');
        }
        return $errors;
    }

    /**
     * Reads a mark between 0 and 100.
     *
     * @param mixed $value
     * @return float|null null when empty or invalid
     */
    public static function parse_mark($value): ?float {
        if ($value === null || is_array($value)) {
            return null;
        }
        $value = trim(str_replace(',', '.', (string) $value));
        if ($value === '' || !is_numeric($value)) {
            return null;
        }
        $mark = round((float) $value, 5);
        return ($mark >= calculator::MIN_MARK && $mark <= calculator::MAX_MARK) ? $mark : null;
    }

    /**
     * Saves the submitted marks and comments. May run before marking is finished.
     *
     * @param array $data
     */
    public function update($data) {
        global $DB;
        $current = $this->get_filling();
        parent::update($data);
        $rubric = $this->get_controller()->get_rubric_data();
        $options = $this->get_controller()->get_options();

        $marks = [];
        $criteria = [];
        foreach ($rubric['criteria'] as $criterion) {
            $id = $criterion['id'];
            $criteria[$id] = $criterion;
            $value = isset($data['criteria'][$id]) && is_array($data['criteria'][$id]) ? $data['criteria'][$id] : [];
            $mark = self::parse_mark($value['mark'] ?? null);
            $marks[$id] = $mark;
            $record = [
                'instanceid' => $this->get_id(),
                'criterionid' => $id,
                'mark' => $mark,
                'bandid' => $mark === null ? null : calculator::band_for_mark($rubric['bands'], $mark),
                'remark' => self::clean_comment($value['remark'] ?? ''),
                'remarkformat' => FORMAT_PLAIN,
            ];
            if (isset($current['criteria'][$id])) {
                $record['id'] = $current['criteria'][$id]['id'];
                $DB->update_record('gradingform_sinopia_fill', (object) $record);
            } else {
                $DB->insert_record('gradingform_sinopia_fill', (object) $record);
            }
        }
        // Remove marks for criteria that no longer exist.
        foreach ($current['criteria'] as $criterionid => $record) {
            if (!isset($criteria[$criterionid])) {
                $DB->delete_records('gradingform_sinopia_fill', ['id' => $record['id']]);
            }
        }

        $override = $options['enableoverride'] ? self::parse_mark($data['overridemark'] ?? null) : null;
        $overall = [
            'instanceid' => $this->get_id(),
            'feedback' => self::clean_comment($data['feedback'] ?? ''),
            'feedbackformat' => FORMAT_PLAIN,
            'calculatedmark' => calculator::calculated_mark($criteria, $marks, (bool) $options['useweighting']),
            'overridemark' => $override,
        ];
        if ($current['overall']) {
            $overall['id'] = $current['overall']['id'];
            $DB->update_record('gradingform_sinopia_inst', (object) $overall);
        } else {
            $DB->insert_record('gradingform_sinopia_inst', (object) $overall);
        }
        $this->get_filling(true);
    }

    /**
     * Cleans a marker comment (plain text, length limited).
     *
     * @param mixed $text
     * @return string
     */
    protected static function clean_comment($text): string {
        if (!is_scalar($text)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r"], "\n", trim(clean_param((string) $text, PARAM_TEXT)));
        return \core_text::substr($text, 0, 65535);
    }

    /**
     * The final mark out of 100: the override if given, otherwise the calculated mark.
     *
     * @return int|null
     */
    public function get_final_mark(): ?int {
        $filling = $this->get_filling();
        $rubric = $this->get_controller()->get_rubric_data();
        $options = $this->get_controller()->get_options();
        $criteria = [];
        $marks = [];
        foreach ($rubric['criteria'] as $criterion) {
            $criteria[$criterion['id']] = $criterion;
            $mark = $filling['criteria'][$criterion['id']]['mark'] ?? null;
            $marks[$criterion['id']] = $mark === null ? null : (float) $mark;
        }
        $calculated = calculator::calculated_mark($criteria, $marks, (bool) $options['useweighting']);
        $override = null;
        if ($options['enableoverride'] && isset($filling['overall']['overridemark'])) {
            $override = (float) $filling['overall']['overridemark'];
        }
        return calculator::final_mark($calculated, $override);
    }

    /**
     * The grade for the gradebook, scaled to the activity's grade range.
     *
     * @return float|int -1 when the rubric is incomplete
     */
    public function get_grade() {
        $mark = $this->get_final_mark();
        if ($mark === null) {
            return -1;
        }
        return calculator::to_grade(
            $mark,
            $this->get_controller()->get_grade_range(),
            $this->get_controller()->get_allow_grade_decimals()
        );
    }

    /**
     * The marking form element.
     *
     * @param moodle_page $page
     * @param MoodleQuickForm_grading $gradingformelement
     * @return string
     */
    public function render_grading_element($page, $gradingformelement) {
        if (!$gradingformelement->_flagFrozen) {
            $mode = gradingform_sinopia_controller::DISPLAY_EVAL;
        } else if ($gradingformelement->_persistantFreeze) {
            $mode = gradingform_sinopia_controller::DISPLAY_EVAL_FROZEN;
        } else {
            $mode = gradingform_sinopia_controller::DISPLAY_REVIEW;
        }
        $output = $this->get_controller()->get_renderer($page);
        $value = $gradingformelement->getValue();
        $html = '';
        if ($value === null) {
            $value = $this->get_filling_as_value();
        } else if ($errors = $this->get_validation_errors($value)) {
            $html .= $output->notification(implode('<br>', array_map('s', $errors)), 'error', false);
        }
        $currentinstance = $this->get_current_instance();
        if ($currentinstance && $currentinstance->get_status() == gradingform_instance::INSTANCE_STATUS_NEEDUPDATE) {
            $html .= $output->notification(get_string('needregrade', 'gradingform_sinopia'), 'warning', false);
        }
        $html .= $output->display_rubric(
            $this->get_controller()->get_rubric_data(),
            $mode,
            $gradingformelement->getName(),
            $value
        );
        return $html;
    }

    /**
     * Message shown by forms that validate the grading element.
     *
     * @return string
     */
    public function default_validation_error_message() {
        return get_string('err_markmissing', 'gradingform_sinopia');
    }
}
