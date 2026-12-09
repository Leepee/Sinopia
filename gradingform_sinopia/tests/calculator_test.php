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

namespace gradingform_sinopia;

use gradingform_sinopia\local\calculator;

/**
 * Tests for the mark calculations.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_sinopia\local\calculator
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\gradingform_sinopia\local\calculator::class)]
final class calculator_test extends \basic_testcase {
    /**
     * Default marks are the middle of the band, rounded up.
     */
    public function test_default_mark(): void {
        $this->assertSame(65, calculator::default_mark(60, 69));
        $this->assertSame(10, calculator::default_mark(0, 19));
        $this->assertSame(25, calculator::default_mark(20, 29));
        $this->assertSame(100, calculator::default_mark(100, 100));
        $this->assertSame(95, calculator::default_mark(90, 99));
    }

    /**
     * Rounding up ignores floating point noise.
     */
    public function test_round_up(): void {
        $this->assertSame(65, calculator::round_up(64.5));
        $this->assertSame(64, calculator::round_up(64.0));
        $this->assertSame(64, calculator::round_up(64.00000000001));
        $this->assertSame(65, calculator::round_up(64.01));
        $this->assertSame(0, calculator::round_up(0));
        $this->assertSame(100, calculator::round_up(100));
    }

    /**
     * Marks are matched to the band they fall in.
     */
    public function test_band_for_mark(): void {
        $bands = [
            ['id' => 1, 'minmark' => 0, 'maxmark' => 19],
            ['id' => 2, 'minmark' => 20, 'maxmark' => 29],
            ['id' => 3, 'minmark' => 100, 'maxmark' => 100],
        ];
        $this->assertSame(1, calculator::band_for_mark($bands, 0));
        $this->assertSame(1, calculator::band_for_mark($bands, 19));
        $this->assertSame(2, calculator::band_for_mark($bands, 20));
        $this->assertSame(3, calculator::band_for_mark($bands, 100));
        $this->assertNull(calculator::band_for_mark($bands, 50));
    }

    /**
     * Example 1 of the marking rubric template: four criteria at 25%, each marked 5 (50).
     */
    public function test_template_example_one(): void {
        $criteria = [1 => ['weight' => 25], 2 => ['weight' => 25], 3 => ['weight' => 25], 4 => ['weight' => 25]];
        $marks = [1 => 50, 2 => 50, 3 => 50, 4 => 50];
        $this->assertSame(50, calculator::calculated_mark($criteria, $marks, true));
    }

    /**
     * Example 2 of the marking rubric template, worked through with its weights (20, 20, 15, 15, 30).
     *
     * 50 x 0.2 + 50 x 0.2 + 60 x 0.15 + 60 x 0.15 + 40 x 0.3 = 10 + 10 + 9 + 9 + 12 = 50.
     */
    public function test_template_example_two(): void {
        $criteria = [1 => ['weight' => 20], 2 => ['weight' => 20], 3 => ['weight' => 15], 4 => ['weight' => 15],
            5 => ['weight' => 30]];
        $marks = [1 => 50, 2 => 50, 3 => 60, 4 => 60, 5 => 40];
        $this->assertSame(50, calculator::calculated_mark($criteria, $marks, true));
    }

    /**
     * Without weighting every criterion counts the same, and the result rounds up.
     */
    public function test_equal_weighting(): void {
        $criteria = [1 => ['weight' => 70], 2 => ['weight' => 10], 3 => ['weight' => 20]];
        $marks = [1 => 65, 2 => 72, 3 => 58];
        // The average of 65, 72 and 58 is exactly 65.
        $this->assertSame(65, calculator::calculated_mark($criteria, $marks, false));
        $marks = [1 => 65, 2 => 72, 3 => 59];
        // The average, 65.33, rounds up to 66.
        $this->assertSame(66, calculator::calculated_mark($criteria, $marks, false));
    }

    /**
     * Weighted marks round up to the next whole number.
     */
    public function test_weighted_rounds_up(): void {
        $criteria = [1 => ['weight' => 33.33], 2 => ['weight' => 33.33], 3 => ['weight' => 33.34]];
        $marks = [1 => 61, 2 => 62, 3 => 62];
        // 61.6667 rounds up to 62.
        $this->assertSame(62, calculator::calculated_mark($criteria, $marks, true));
    }

    /**
     * A missing mark means there is no calculated mark.
     */
    public function test_incomplete(): void {
        $criteria = [1 => ['weight' => 50], 2 => ['weight' => 50]];
        $this->assertNull(calculator::calculated_mark($criteria, [1 => 60], true));
        $this->assertNull(calculator::calculated_mark($criteria, [1 => 60, 2 => ''], true));
        $this->assertNull(calculator::calculated_mark([], [], true));
    }

    /**
     * The override replaces the calculated mark and also rounds up.
     */
    public function test_final_mark(): void {
        $this->assertSame(62, calculator::final_mark(62, null));
        $this->assertSame(70, calculator::final_mark(62, 70));
        $this->assertSame(71, calculator::final_mark(62, 70.2));
        $this->assertSame(0, calculator::final_mark(62, 0));
        $this->assertNull(calculator::final_mark(null, null));
    }

    /**
     * Marks out of 100 are scaled to the activity's grade range.
     */
    public function test_to_grade(): void {
        $range100 = array_flip(range(0, 100));
        $this->assertEquals(65, calculator::to_grade(65, $range100, true));
        $this->assertEquals(65, calculator::to_grade(65, $range100, false));
        $range20 = array_flip(range(0, 20));
        $this->assertEquals(13, calculator::to_grade(65, $range20, true));
        $this->assertEquals(12.6, calculator::to_grade(63, $range20, true));
        $this->assertEquals(13, calculator::to_grade(63, $range20, false));
        // A scale with items 1 to 4.
        $scale = [1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd'];
        $this->assertEquals(1, calculator::to_grade(0, $scale, false));
        $this->assertEquals(4, calculator::to_grade(100, $scale, false));
        $this->assertEquals(-1, calculator::to_grade(50, [], false));
    }
}
