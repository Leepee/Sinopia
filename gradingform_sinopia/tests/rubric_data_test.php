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

use gradingform_sinopia\local\rubric_data;

/**
 * Tests for cleaning and validating rubric data.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_sinopia\local\rubric_data
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\gradingform_sinopia\local\rubric_data::class)]
final class rubric_data_test extends \advanced_testcase {
    /**
     * The built-in template is valid and has ten bands covering 0 to 100.
     */
    public function test_builtin_template(): void {
        [$data, $errors] = rubric_data::clean(rubric_data::builtin_template());
        $this->assertSame([], $errors);
        $this->assertCount(10, $data['bands']);
        $this->assertCount(4, $data['criteria']);
        $this->assertEquals(0, $data['bands'][0]['minmark']);
        $this->assertEquals(100, $data['bands'][9]['maxmark']);
        $this->assertEquals(65, $data['bands'][5]['defaultmark']);
        $this->assertEquals('Merit', $data['bands'][5]['classification']);
    }

    /**
     * Overlapping bands are rejected.
     */
    public function test_overlapping_bands(): void {
        $data = rubric_data::builtin_template();
        $data['bands'][1]['minmark'] = 15;
        [, $errors] = rubric_data::clean($data);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('overlap', implode(' ', $errors));
    }

    /**
     * Weights must add up to 100 when weighting is on, and are ignored when it is off.
     */
    public function test_weights(): void {
        $data = rubric_data::builtin_template();
        $data['criteria'][0]['weight'] = 40;
        [, $errors] = rubric_data::clean($data);
        $this->assertStringContainsString('115', implode(' ', $errors));

        $data['options']['useweighting'] = 0;
        [, $errors] = rubric_data::clean($data);
        $this->assertSame([], $errors);

        $data['options']['useweighting'] = 1;
        $data['criteria'][0]['weight'] = '25%';
        [$clean, $errors] = rubric_data::clean($data);
        $this->assertSame([], $errors);
        $this->assertEquals(25, $clean['criteria'][0]['weight']);
    }

    /**
     * Required fields and ranges are checked; a missing default is filled in.
     */
    public function test_required_fields(): void {
        $data = rubric_data::builtin_template();
        $data['criteria'][1]['title'] = '  ';
        $data['bands'][2]['name'] = '';
        $data['bands'][3]['minmark'] = 60;
        $data['bands'][4]['defaultmark'] = 5;
        [, $errors] = rubric_data::clean($data);
        $all = implode("\n", $errors);
        $this->assertStringContainsString('Criterion 2 needs a title', $all);
        $this->assertStringContainsString('Band 3 needs a name', $all);
        $this->assertStringContainsString('needs a range', $all);
        $this->assertStringContainsString('default mark of band 5', $all);

        $data = rubric_data::builtin_template();
        $data['bands'][0]['defaultmark'] = null;
        [$clean, $errors] = rubric_data::clean($data);
        $this->assertSame([], $errors);
        $this->assertEquals(10, $clean['bands'][0]['defaultmark']);
    }

    /**
     * HTML is removed from text, and ids are only kept when they belong to the definition.
     */
    public function test_cleaning(): void {
        $data = rubric_data::builtin_template();
        $data['criteria'][0]['title'] = '<script>alert(1)</script>Knowledge <b>and</b> understanding';
        $data['criteria'][0]['id'] = 5;
        $data['criteria'][1]['id'] = 999;
        $data['bands'][0]['id'] = 7;
        [$clean, $errors] = rubric_data::clean($data, [7], [5]);
        $this->assertSame([], $errors);
        $this->assertStringNotContainsString('<', $clean['criteria'][0]['title']);
        $this->assertSame(5, $clean['criteria'][0]['id']);
        $this->assertArrayNotHasKey('id', $clean['criteria'][1]);
        $this->assertSame(7, $clean['bands'][0]['id']);
    }

    /**
     * Rubbish input does not break anything.
     */
    public function test_invalid_input(): void {
        [$clean, $errors] = rubric_data::clean('nonsense');
        $this->assertNotEmpty($errors);
        $this->assertSame([], $clean['bands']);
        [, $errors] = rubric_data::clean(['bands' => 'x', 'criteria' => [['descriptors' => 'y']]]);
        $this->assertNotEmpty($errors);
    }

    /**
     * JSON round trip.
     */
    public function test_json(): void {
        [$data] = rubric_data::clean(rubric_data::builtin_template());
        $data['name'] = 'Essay';
        $json = rubric_data::to_json($data);
        $this->assertStringContainsString('"format": "sinopia-rubric"', $json);
        [$again, $errors] = rubric_data::clean(rubric_data::from_json($json));
        $this->assertSame([], $errors);
        $this->assertEquals($data, $again);

        $this->expectException(\moodle_exception::class);
        rubric_data::from_json('{"bands": []}');
    }

    /**
     * The site template file replaces the built-in template when it is valid.
     */
    public function test_site_template(): void {
        $this->resetAfterTest();
        $this->assertEquals(rubric_data::builtin_template(), rubric_data::site_template());

        $data = rubric_data::builtin_template();
        $data['criteria'] = [$data['criteria'][0]];
        $data['criteria'][0]['weight'] = 100;
        $data['criteria'][0]['title'] = 'Only criterion';
        get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'gradingform_sinopia',
            'filearea' => 'defaulttemplate',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'template.json',
        ], rubric_data::to_json($data));
        $template = rubric_data::site_template();
        $this->assertCount(1, $template['criteria']);
        $this->assertSame('Only criterion', $template['criteria'][0]['title']);
    }
}
