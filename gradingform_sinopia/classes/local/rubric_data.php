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

namespace gradingform_sinopia\local;

/**
 * The portable shape of a Sinopia rubric, with cleaning and validation.
 *
 * This structure is used by the editor, the import and export formats, templates and backup.
 * It has the keys:
 *  - options: array of display and calculation options
 *  - bands: list of ['id'?, 'name', 'classification', 'summary', 'minmark', 'maxmark', 'defaultmark']
 *  - criteria: list of ['id'?, 'title', 'description', 'outcomes', 'weight', 'descriptors' => list of strings, one per band]
 * and optionally name and description when it travels as a file.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric_data {
    /** @var int Maximum number of bands (columns). */
    public const MAX_BANDS = 20;

    /** @var int Maximum number of criteria (rows). */
    public const MAX_CRITERIA = 100;

    /** @var int Maximum length of a band name. */
    public const MAX_BAND_NAME = 100;

    /** @var int Maximum length of short single line fields. */
    public const MAX_SHORT = 255;

    /** @var int Maximum length of long text fields. */
    public const MAX_TEXT = 10000;

    /** @var string Identifier written into exported JSON files. */
    public const FORMAT = 'sinopia-rubric';

    /** @var int Version of the exported JSON format. */
    public const FORMAT_VERSION = 1;

    /**
     * Default options for a rubric.
     *
     * @return array
     */
    public static function default_options(): array {
        return [
            'useweighting' => 1,
            'alwaysshowdefinition' => 1,
            'showmarksstudent' => 1,
            'showremarksstudent' => 1,
            'enableoverride' => 1,
        ];
    }

    /**
     * Cleans and validates rubric data from any untrusted source (editor, file, web service).
     *
     * @param mixed $raw decoded data
     * @param array $knownbandids band ids that may be kept (those of the definition being edited)
     * @param array $knowncriterionids criterion ids that may be kept
     * @return array [cleaned data, list of error strings]
     */
    public static function clean($raw, array $knownbandids = [], array $knowncriterionids = []): array {
        $errors = [];
        if (!is_array($raw)) {
            return [self::empty_rubric(), [get_string('err_invaliddata', 'gradingform_sinopia')]];
        }

        $options = self::default_options();
        if (isset($raw['options']) && is_array($raw['options'])) {
            foreach (array_keys($options) as $key) {
                if (array_key_exists($key, $raw['options'])) {
                    $options[$key] = empty($raw['options'][$key]) ? 0 : 1;
                }
            }
        }

        // Bands.
        $rawbands = (isset($raw['bands']) && is_array($raw['bands'])) ? array_values($raw['bands']) : [];
        if (count($rawbands) < 1) {
            $errors[] = get_string('err_nobands', 'gradingform_sinopia');
        } else if (count($rawbands) > self::MAX_BANDS) {
            $errors[] = get_string('err_toomanybands', 'gradingform_sinopia', self::MAX_BANDS);
            $rawbands = array_slice($rawbands, 0, self::MAX_BANDS);
        }
        $bands = [];
        foreach ($rawbands as $i => $rawband) {
            $rawband = is_array($rawband) ? $rawband : [];
            $band = [
                'name' => self::text($rawband['name'] ?? '', self::MAX_BAND_NAME, $errors, 'bandname'),
                'classification' => self::text($rawband['classification'] ?? '', self::MAX_SHORT, $errors, 'classification'),
                'summary' => self::text($rawband['summary'] ?? '', self::MAX_TEXT, $errors, 'summary'),
                'minmark' => self::number($rawband['minmark'] ?? null),
                'maxmark' => self::number($rawband['maxmark'] ?? null),
                'defaultmark' => self::number($rawband['defaultmark'] ?? null),
            ];
            $id = self::id($rawband['id'] ?? null, $knownbandids);
            if ($id) {
                $band['id'] = $id;
            }
            $a = (object) ['band' => $band['name'] !== '' ? $band['name'] : ($i + 1)];
            if ($band['name'] === '') {
                $errors[] = get_string('err_bandname', 'gradingform_sinopia', $i + 1);
            }
            if (
                $band['minmark'] === null || $band['maxmark'] === null ||
                    $band['minmark'] < calculator::MIN_MARK || $band['maxmark'] > calculator::MAX_MARK ||
                    $band['minmark'] > $band['maxmark']
            ) {
                $errors[] = get_string('err_bandrange', 'gradingform_sinopia', $a);
            } else {
                if ($band['defaultmark'] === null) {
                    $band['defaultmark'] = calculator::default_mark($band['minmark'], $band['maxmark']);
                } else if ($band['defaultmark'] < $band['minmark'] || $band['defaultmark'] > $band['maxmark']) {
                    $errors[] = get_string('err_banddefault', 'gradingform_sinopia', $a);
                }
            }
            $bands[] = $band;
        }
        // Bands must not overlap. They are kept in the order given, which is normally ascending.
        $ranges = [];
        foreach ($bands as $band) {
            if ($band['minmark'] !== null && $band['maxmark'] !== null && $band['minmark'] <= $band['maxmark']) {
                $ranges[] = [$band['minmark'], $band['maxmark'], $band['name']];
            }
        }
        usort($ranges, fn($x, $y) => $x[0] <=> $y[0]);
        for ($i = 1; $i < count($ranges); $i++) {
            if ($ranges[$i][0] <= $ranges[$i - 1][1]) {
                $errors[] = get_string(
                    'err_bandoverlap',
                    'gradingform_sinopia',
                    (object) ['a' => $ranges[$i - 1][2], 'b' => $ranges[$i][2]]
                );
            }
        }

        // Criteria.
        $rawcriteria = (isset($raw['criteria']) && is_array($raw['criteria'])) ? array_values($raw['criteria']) : [];
        if (count($rawcriteria) < 1) {
            $errors[] = get_string('err_nocriteria', 'gradingform_sinopia');
        } else if (count($rawcriteria) > self::MAX_CRITERIA) {
            $errors[] = get_string('err_toomanycriteria', 'gradingform_sinopia', self::MAX_CRITERIA);
            $rawcriteria = array_slice($rawcriteria, 0, self::MAX_CRITERIA);
        }
        $criteria = [];
        $weightsum = 0.0;
        foreach ($rawcriteria as $i => $rawcrit) {
            $rawcrit = is_array($rawcrit) ? $rawcrit : [];
            $criterion = [
                'title' => self::text($rawcrit['title'] ?? '', self::MAX_TEXT, $errors, 'criteriontitle'),
                'description' => self::text($rawcrit['description'] ?? '', self::MAX_TEXT, $errors, 'criteriondescription'),
                'outcomes' => self::text($rawcrit['outcomes'] ?? '', self::MAX_TEXT, $errors, 'outcomes'),
                'weight' => self::number($rawcrit['weight'] ?? null),
                'descriptors' => [],
            ];
            $id = self::id($rawcrit['id'] ?? null, $knowncriterionids);
            if ($id) {
                $criterion['id'] = $id;
            }
            if ($criterion['title'] === '') {
                $errors[] = get_string('err_criteriontitle', 'gradingform_sinopia', $i + 1);
            }
            $rawdescriptors = (isset($rawcrit['descriptors']) && is_array($rawcrit['descriptors']))
                ? array_values($rawcrit['descriptors']) : [];
            foreach (array_keys($bands) as $b) {
                $criterion['descriptors'][$b] = self::text($rawdescriptors[$b] ?? '', self::MAX_TEXT, $errors, 'descriptor');
            }
            if ($options['useweighting']) {
                if ($criterion['weight'] === null || $criterion['weight'] < 0 || $criterion['weight'] > 100) {
                    $label = $criterion['title'] !== '' ? $criterion['title'] : $i + 1;
                    $errors[] = get_string('err_weight', 'gradingform_sinopia', $label);
                } else {
                    $weightsum += $criterion['weight'];
                }
            }
            $criteria[] = $criterion;
        }
        if ($options['useweighting'] && $criteria && abs($weightsum - 100) > 0.01) {
            $errors[] = get_string('err_weightsum', 'gradingform_sinopia', format_float($weightsum, 2, true, true));
        }

        $data = ['options' => $options, 'bands' => $bands, 'criteria' => $criteria];
        foreach (['name' => self::MAX_SHORT, 'description' => self::MAX_TEXT] as $key => $max) {
            if (isset($raw[$key]) && is_scalar($raw[$key])) {
                $data[$key] = self::text($raw[$key], $max, $errors, $key);
            }
        }
        return [$data, array_values(array_unique($errors))];
    }

    /**
     * An empty rubric structure.
     *
     * @return array
     */
    public static function empty_rubric(): array {
        return ['options' => self::default_options(), 'bands' => [], 'criteria' => []];
    }

    /**
     * Strips ids so the data can be saved as a brand new rubric.
     *
     * @param array $data
     * @return array
     */
    public static function without_ids(array $data): array {
        foreach ($data['bands'] as $i => $band) {
            unset($data['bands'][$i]['id']);
        }
        foreach ($data['criteria'] as $i => $criterion) {
            unset($data['criteria'][$i]['id']);
        }
        return $data;
    }

    /**
     * Wraps the data for export as JSON.
     *
     * @param array $data
     * @return string
     */
    public static function to_json(array $data): string {
        $data = self::without_ids($data);
        $export = ['format' => self::FORMAT, 'version' => self::FORMAT_VERSION] + $data;
        return json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Reads an exported JSON file.
     *
     * @param string $json
     * @return array raw data, still to be cleaned
     * @throws \moodle_exception when the file is not a Sinopia rubric
     */
    public static function from_json(string $json): array {
        $raw = json_decode($json, true, 16);
        if (!is_array($raw) || ($raw['format'] ?? '') !== self::FORMAT) {
            throw new \moodle_exception('err_notsinopiajson', 'gradingform_sinopia');
        }
        if ((int) ($raw['version'] ?? 0) > self::FORMAT_VERSION) {
            throw new \moodle_exception('err_newerformat', 'gradingform_sinopia');
        }
        return $raw;
    }

    /**
     * The rubric shipped with the plugin: ten bands on a 0-100 scale, and four example criteria.
     *
     * @return array
     */
    public static function builtin_template(): array {
        $bands = [
            ['0', 0, 19, 'Fail', 'No attempt, no submission, absent'],
            ['2', 20, 29, 'Fail', 'Poor, unsatisfactory, weak'],
            ['3', 30, 39, 'Fail', 'Inadequate, incomplete, limited'],
            ['4', 40, 49, 'Pass', 'Basic, satisfactory, acceptable'],
            ['5', 50, 59, 'Pass', 'Reasonable, fair, appropriate'],
            ['6', 60, 69, 'Merit', 'Competent, good, effective'],
            ['7', 70, 79, 'Distinction', 'Strong, proficient, very good'],
            ['8', 80, 89, 'Distinction', 'Articulated, highly impressive, excellent'],
            ['9', 90, 99, 'Distinction', 'Superb, outstanding, original'],
            ['10', 100, 100, 'Distinction', 'Extraordinary, flawless, publishable (or industry standard)'],
        ];
        $data = self::empty_rubric();
        foreach ($bands as [$name, $min, $max, $classification, $summary]) {
            $data['bands'][] = [
                'name' => $name,
                'classification' => $classification,
                'summary' => $summary,
                'minmark' => $min,
                'maxmark' => $max,
                'defaultmark' => calculator::default_mark($min, $max),
            ];
        }
        $criteria = [
            'Knowledge and understanding',
            'Cognitive skills',
            'Practical and professional skills',
            'Transferable skills',
        ];
        foreach ($criteria as $title) {
            $data['criteria'][] = [
                'title' => $title,
                'description' => '',
                'outcomes' => '',
                'weight' => 25,
                'descriptors' => array_fill(0, count($bands), ''),
            ];
        }
        return $data;
    }

    /**
     * The starting point for a new rubric: the site template uploaded by an admin, or the built-in one.
     *
     * @return array
     */
    public static function site_template(): array {
        $fs = get_file_storage();
        $files = $fs->get_area_files(
            \context_system::instance()->id,
            'gradingform_sinopia',
            'defaulttemplate',
            0,
            'filename',
            false
        );
        foreach ($files as $file) {
            try {
                $raw = file_format::read_stored_file($file);
                [$data, $errors] = self::clean($raw);
                if (empty($errors)) {
                    return self::without_ids($data);
                }
                debugging('The Sinopia site template has errors: ' . implode(' ', $errors), DEBUG_DEVELOPER);
            } catch (\Throwable $e) {
                debugging('The Sinopia site template could not be read: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return self::builtin_template();
    }

    /**
     * Cleans a text value and records an error when it is too long.
     *
     * @param mixed $value
     * @param int $max
     * @param array $errors
     * @param string $field
     * @return string
     */
    protected static function text($value, int $max, array &$errors, string $field): string {
        if (!is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = trim(clean_param($value, PARAM_TEXT));
        if (\core_text::strlen($value) > $max) {
            $errors[] = get_string(
                'err_toolong',
                'gradingform_sinopia',
                (object) ['field' => get_string('field_' . $field, 'gradingform_sinopia'), 'max' => $max]
            );
            $value = \core_text::substr($value, 0, $max);
        }
        return $value;
    }

    /**
     * Reads a number, accepting values such as "25%" or "25,5".
     *
     * @param mixed $value
     * @return float|null
     */
    protected static function number($value): ?float {
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) {
            return null;
        }
        if (is_string($value)) {
            $value = trim(str_replace(['%', ','], ['', '.'], $value));
        }
        if (!is_numeric($value)) {
            return null;
        }
        $value = (float) $value;
        return is_finite($value) ? round($value, 5) : null;
    }

    /**
     * Keeps an id only when it belongs to the definition being edited.
     *
     * @param mixed $id
     * @param array $known
     * @return int
     */
    protected static function id($id, array $known): int {
        $id = is_numeric($id) ? (int) $id : 0;
        return ($id > 0 && in_array($id, $known)) ? $id : 0;
    }
}
