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
 * Pure mark calculations for Sinopia rubrics.
 *
 * Every criterion is marked out of 100. Bands group those marks (for example 60-69 = Merit) and
 * supply a default mark when a marker clicks a band. The overall mark is the weighted mean of the
 * criterion marks, rounded up to the next whole number, unless the marker overrides it.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculator {
    /** @var float Tolerance used to absorb floating point noise before rounding up. */
    public const EPSILON = 0.000001;

    /** @var int Lowest possible mark. */
    public const MIN_MARK = 0;

    /** @var int Highest possible mark. */
    public const MAX_MARK = 100;

    /**
     * Default mark for a band: the middle of the range, rounded up (60-69 gives 65).
     *
     * @param float $min
     * @param float $max
     * @return int
     */
    public static function default_mark(float $min, float $max): int {
        return self::round_up(($min + $max) / 2);
    }

    /**
     * Rounds up to the next whole number, ignoring floating point noise (64.0000001 stays 64).
     *
     * @param float $value
     * @return int
     */
    public static function round_up(float $value): int {
        return (int) ceil(round($value, 6) - self::EPSILON);
    }

    /**
     * Finds the band a mark falls in.
     *
     * @param array $bands list of arrays with keys id, minmark, maxmark
     * @param float $mark
     * @return int|null the band id, or null if the mark is in no band
     */
    public static function band_for_mark(array $bands, float $mark): ?int {
        foreach ($bands as $band) {
            if ($mark >= (float) $band['minmark'] - self::EPSILON && $mark <= (float) $band['maxmark'] + self::EPSILON) {
                return (int) $band['id'];
            }
        }
        return null;
    }

    /**
     * Calculates the overall mark out of 100 before rounding.
     *
     * @param array $criteria criterion id => array with key weight (percentage, may be null)
     * @param array $marks criterion id => mark out of 100
     * @param bool $useweighting whether weights apply; when false every criterion counts equally
     * @return float|null null when any criterion has no mark
     */
    public static function weighted_mark(array $criteria, array $marks, bool $useweighting): ?float {
        if (empty($criteria)) {
            return null;
        }
        $total = 0.0;
        $weightsum = 0.0;
        foreach ($criteria as $id => $criterion) {
            if (!isset($marks[$id]) || $marks[$id] === '' || !is_numeric($marks[$id])) {
                return null;
            }
            $weight = $useweighting ? (float) ($criterion['weight'] ?? 0) : 1.0;
            $total += (float) $marks[$id] * $weight;
            $weightsum += $weight;
        }
        if ($weightsum <= 0) {
            return null;
        }
        return $total / $weightsum;
    }

    /**
     * Calculates the overall mark out of 100, rounded up to a whole number.
     *
     * @param array $criteria
     * @param array $marks
     * @param bool $useweighting
     * @return int|null
     */
    public static function calculated_mark(array $criteria, array $marks, bool $useweighting): ?int {
        $mark = self::weighted_mark($criteria, $marks, $useweighting);
        return $mark === null ? null : self::round_up($mark);
    }

    /**
     * The mark that counts: the override when there is one, otherwise the calculated mark.
     *
     * @param int|null $calculated
     * @param float|null $override
     * @return int|null
     */
    public static function final_mark(?int $calculated, ?float $override): ?int {
        if ($override !== null) {
            return self::round_up($override);
        }
        return $calculated;
    }

    /**
     * Converts a mark out of 100 into a grade in the activity's grade range.
     *
     * @param float $mark mark out of 100
     * @param array $graderange the keys are the valid grades (see gradingform_controller::get_grade_range())
     * @param bool $allowdecimals
     * @return float|int -1 when the range is unusable
     */
    public static function to_grade(float $mark, array $graderange, bool $allowdecimals) {
        $grades = array_keys($graderange);
        if (empty($grades)) {
            return -1;
        }
        sort($grades);
        $min = (float) reset($grades);
        $max = (float) end($grades);
        $mark = max(self::MIN_MARK, min(self::MAX_MARK, $mark));
        $grade = $min + ($mark / self::MAX_MARK) * ($max - $min);
        if ($allowdecimals) {
            return round($grade, 5);
        }
        return min($max, self::round_up($grade));
    }
}
