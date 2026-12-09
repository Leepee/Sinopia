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
 * Renderer for the Sinopia rubric grading method.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use gradingform_sinopia\local\calculator;

/**
 * Renders Sinopia rubrics in their preview, marking, review and student views.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_sinopia_renderer extends plugin_renderer_base {
    /**
     * Renders a rubric.
     *
     * @param array $data rubric data with ids (see gradingform_sinopia_controller::get_rubric_data())
     * @param int $mode one of the gradingform_sinopia_controller::DISPLAY_* constants
     * @param string $name form element name, used when marking
     * @param array|null $value marks and comments, in the shape of a submitted form
     * @return string
     */
    public function display_rubric(array $data, int $mode, string $name = '', ?array $value = null): string {
        $context = $this->rubric_context($data, $mode, $name, $value);
        if ($mode == gradingform_sinopia_controller::DISPLAY_EVAL) {
            $this->page->requires->js_call_amd('gradingform_sinopia/marking', 'init', ['#' . $context['uniqid']]);
        }
        $this->page->requires->js_call_amd('gradingform_sinopia/fullscreen', 'init', ['#' . $context['uniqid']]);
        return $this->render_from_template('gradingform_sinopia/rubric', $context);
    }

    /**
     * Builds the template context for a rubric.
     *
     * @param array $data
     * @param int $mode
     * @param string $name
     * @param array|null $value
     * @return array
     */
    public function rubric_context(array $data, int $mode, string $name = '', ?array $value = null): array {
        $options = $data['options'];
        $editable = $mode == gradingform_sinopia_controller::DISPLAY_EVAL;
        $frozen = $mode == gradingform_sinopia_controller::DISPLAY_EVAL_FROZEN;
        $student = $mode == gradingform_sinopia_controller::DISPLAY_VIEW;
        $hasvalues = $mode != gradingform_sinopia_controller::DISPLAY_PREVIEW;
        $showmarks = $hasvalues && (!$student || !empty($options['showmarksstudent']));
        $showremarks = $hasvalues && (!$student || !empty($options['showremarksstudent']));
        $useweighting = !empty($options['useweighting']);
        $value = $value ?? [];
        $uniqid = html_writer::random_id('sinopia');

        $bands = [];
        foreach ($data['bands'] as $band) {
            $bands[] = [
                'id' => $band['id'] ?? 0,
                'name' => $band['name'],
                'classification' => $band['classification'],
                'summary' => $band['summary'],
                'range' => $this->format_range($band),
                'minmark' => format_float($band['minmark'], -1, false),
                'maxmark' => format_float($band['maxmark'], -1, false),
                'defaultmark' => format_float($band['defaultmark'], -1, false),
            ];
        }

        $criteria = [];
        $marks = [];
        $weights = [];
        foreach (array_values($data['criteria']) as $index => $criterion) {
            $id = $criterion['id'] ?? $index;
            $v = (isset($value['criteria'][$id]) && is_array($value['criteria'][$id])) ? $value['criteria'][$id] : [];
            $rawmark = isset($v['mark']) && is_scalar($v['mark']) ? trim((string) $v['mark']) : '';
            $mark = gradingform_sinopia_instance::parse_mark($rawmark);
            $marks[$id] = $mark;
            $weights[$id] = $criterion;
            $selected = $mark === null ? null : calculator::band_for_mark($data['bands'], $mark);
            $remark = isset($v['remark']) && is_scalar($v['remark']) ? (string) $v['remark'] : '';
            $prefix = $name . '[criteria][' . $id . ']';
            $cells = [];
            foreach ($data['bands'] as $b => $band) {
                $bandid = $band['id'] ?? $b;
                $cells[] = [
                    'bandid' => $bandid,
                    'bandname' => $band['name'],
                    'inputid' => $uniqid . '-c' . $id . '-b' . $bandid,
                    'descriptor' => $this->text($criterion['descriptors'][$b] ?? ''),
                    'selected' => $selected !== null && $selected == $bandid,
                    'minmark' => format_float($band['minmark'], -1, false),
                    'maxmark' => format_float($band['maxmark'], -1, false),
                    'defaultmark' => format_float($band['defaultmark'], -1, false),
                ];
            }
            $criteria[] = [
                'id' => $id,
                'number' => $index + 1,
                'title' => $criterion['title'],
                'description' => $this->text($criterion['description']),
                'hasdescription' => $criterion['description'] !== '',
                'outcomes' => $this->text($criterion['outcomes']),
                'weight' => $criterion['weight'] === null ? '' : format_float($criterion['weight'], -1, false),
                'weighttext' => $criterion['weight'] === null ? '' : format_float($criterion['weight'], -1) . '%',
                'cells' => $cells,
                'bandname' => $prefix . '[bandid]',
                'markname' => $prefix . '[mark]',
                'markid' => $uniqid . '-mark-' . $id,
                'markvalue' => $rawmark,
                'marktext' => $mark === null ? '-' : format_float($mark, -1),
                'remarkname' => $prefix . '[remark]',
                'remarkid' => $uniqid . '-remark-' . $id,
                'remark' => $remark,
                'remarkhtml' => $this->text($remark),
                'hasremark' => trim($remark) !== '',
            ];
        }

        $calculated = $hasvalues ? calculator::calculated_mark($weights, $marks, $useweighting) : null;
        $overridevalue = isset($value['overridemark']) && is_scalar($value['overridemark'])
            ? trim((string) $value['overridemark']) : '';
        $override = !empty($options['enableoverride']) ? gradingform_sinopia_instance::parse_mark($overridevalue) : null;
        $final = calculator::final_mark($calculated, $override);
        $feedback = isset($value['feedback']) && is_scalar($value['feedback']) ? (string) $value['feedback'] : '';

        return [
            'uniqid' => $uniqid,
            'editable' => $editable,
            'frozen' => $frozen,
            'readonly' => !$editable,
            'student' => $student,
            'preview' => !$hasvalues,
            'useweighting' => $useweighting,
            'showmarks' => $showmarks,
            'showmarkcolumn' => $editable || $showmarks,
            'showremarks' => $editable || ($showremarks),
            'enableoverride' => !empty($options['enableoverride']),
            'bands' => $bands,
            'criteria' => $criteria,
            'colspan' => 2 + ($useweighting ? 1 : 0) + count($bands) + (($editable || $showmarks) ? 1 : 0),
            'calculatedmark' => $calculated === null ? '-' : $calculated,
            'overridename' => $name . '[overridemark]',
            'overrideid' => $uniqid . '-override',
            'overridevalue' => $overridevalue,
            'hasoverride' => $override !== null,
            'finalmark' => $final === null ? '-' : $final,
            'showtotals' => $editable || ($hasvalues && $showmarks),
            'feedbackname' => $name . '[feedback]',
            'feedbackid' => $uniqid . '-feedback',
            'feedback' => $feedback,
            'feedbackhtml' => $this->text($feedback),
            'hasfeedback' => trim($feedback) !== '',
            'showfeedback' => $editable || ($hasvalues && trim($feedback) !== ''),
        ];
    }

    /**
     * A band's range as text, for example "60-69" or "100".
     *
     * @param array $band
     * @return string
     */
    protected function format_range(array $band): string {
        if ((float) $band['minmark'] == (float) $band['maxmark']) {
            return format_float($band['minmark'], -1);
        }
        return format_float($band['minmark'], -1) . '–' . format_float($band['maxmark'], -1);
    }

    /**
     * Plain text as safe HTML with line breaks kept.
     *
     * @param string $text
     * @return string
     */
    protected function text(string $text): string {
        return $text === '' ? '' : nl2br(s($text), false);
    }
}
