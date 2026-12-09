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

use gradingform_sinopia\local\file_format;
use gradingform_sinopia\local\rubric_data;

/**
 * Tests for reading and writing Excel and CSV rubrics.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_sinopia\local\file_format
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\gradingform_sinopia\local\file_format::class)]
final class file_format_test extends \advanced_testcase {
    /**
     * A grid laid out like the marking rubric template spreadsheet, including its quirks.
     *
     * @return array
     */
    protected static function template_grid(): array {
        $headers = ["0\n(0-19)\nFail", "2 \n(20-29) \nFail", "3 \n(30-39) \nFail", "4 \n (40-49) \nPass",
            "5 \n(50-59) \nPass", "6 \n(60-69) \nMerit", "7 \n (70-79) \nDistinction", "8 \n(80-89) \nDistinction",
            "9\n(90-99) \nDistinction", "10 \n (100) \nDistinction"];
        $summaries = ['No attempt', 'Poor', 'Inadequate', 'Basic', 'Reasonable', 'Competent', 'Strong', 'Articulated',
            'Superb', 'Extraordinary'];
        $grid = [
            ['Summative Assessment (100%)'],
            array_merge(['', '', '', ''], $headers),
            array_merge(['', '', '', ''], $summaries),
            ['', 'Marking criteria ', 'Weighting', 'MLOs'],
        ];
        $titles = ['Knowledge and understanding', 'Cognitive skills', 'Practical and Professional Skills',
            'Transferable Skills '];
        foreach ($titles as $i => $title) {
            $row = [$i + 1, $title . "\nEvidence of something " . ($i + 1), 0.25, 'e.g. MLO' . ($i + 1)];
            foreach ($summaries as $summary) {
                $row[] = $summary . ' attempt at criterion ' . ($i + 1) . "...\nSecond line";
            }
            $grid[] = $row;
        }
        $grid[] = ['', '', '=SUM(C5:C8)'];
        return $grid;
    }

    /**
     * The template layout is read correctly, including fraction weights and spaced band headers.
     */
    public function test_from_template_grid(): void {
        $raw = file_format::from_grid(self::template_grid());
        [$data, $errors] = rubric_data::clean($raw);
        $this->assertSame([], $errors);
        $this->assertSame('Summative Assessment (100%)', $data['name']);
        $this->assertCount(10, $data['bands']);
        $this->assertSame('6', $data['bands'][5]['name']);
        $this->assertEquals(60, $data['bands'][5]['minmark']);
        $this->assertEquals(69, $data['bands'][5]['maxmark']);
        $this->assertEquals(65, $data['bands'][5]['defaultmark']);
        $this->assertSame('Merit', $data['bands'][5]['classification']);
        $this->assertSame('Competent', $data['bands'][5]['summary']);
        $this->assertEquals(100, $data['bands'][9]['minmark']);
        $this->assertEquals(100, $data['bands'][9]['maxmark']);
        $this->assertCount(4, $data['criteria']);
        $this->assertSame('Knowledge and understanding', $data['criteria'][0]['title']);
        $this->assertSame('Evidence of something 1', $data['criteria'][0]['description']);
        $this->assertEquals(25, $data['criteria'][0]['weight']);
        $this->assertSame('e.g. MLO1', $data['criteria'][0]['outcomes']);
        $this->assertSame("Competent attempt at criterion 1...\nSecond line", $data['criteria'][0]['descriptors'][5]);
        $this->assertSame(1, $data['options']['useweighting']);
    }

    /**
     * An empty weighting column turns weighting off.
     */
    public function test_no_weights(): void {
        $grid = self::template_grid();
        for ($r = 4; $r < 8; $r++) {
            $grid[$r][2] = '';
        }
        $raw = file_format::from_grid($grid);
        [$data, $errors] = rubric_data::clean($raw);
        $this->assertSame([], $errors);
        $this->assertSame(0, $data['options']['useweighting']);
    }

    /**
     * Band headers in several shapes.
     */
    public function test_parse_band_header(): void {
        $band = file_format::parse_band_header("6 (60-69) Merit");
        $this->assertSame(
            ['6', '60', '69', 'Merit'],
            [$band['name'], $band['minmark'], $band['maxmark'], $band['classification']]
        );
        $band = file_format::parse_band_header("A\n70–100%\nFirst\ndefault 80");
        $this->assertSame(
            ['A', '70', '100', 'First', '80'],
            [$band['name'], $band['minmark'], $band['maxmark'], $band['classification'], $band['defaultmark']]
        );
    }

    /**
     * A grid without a criteria heading is rejected.
     */
    public function test_no_header(): void {
        $this->expectException(\moodle_exception::class);
        file_format::from_grid([['a', 'b'], ['c', 'd']]);
    }

    /**
     * CSV export and import give back the same rubric, and formulas are neutralised.
     */
    public function test_csv_round_trip(): void {
        $this->resetAfterTest();
        [$data] = rubric_data::clean(file_format::from_grid(self::template_grid()));
        $data['criteria'][0]['descriptors'][0] = '=HYPERLINK("http://example.com")';
        $data['bands'][3]['defaultmark'] = 41;
        unset($data['name']);
        $csv = file_format::to_csv($data, 'Essay');
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        [$again, $errors] = rubric_data::clean(file_format::read_string($csv, 'csv'));
        $this->assertSame([], $errors);
        $this->assertSame('Essay', $again['name']);
        unset($again['name']);
        $this->assertEquals($data, $again);
    }

    /**
     * Semicolon separated CSV (as saved by Excel in some locales) is read too.
     */
    public function test_csv_semicolons(): void {
        $csv = implode("\n", array_map(function ($row) {
            return implode(';', array_map(fn($c) => '"' . str_replace('"', '""', (string) $c) . '"', $row));
        }, self::template_grid()));
        [$data, $errors] = rubric_data::clean(file_format::read_string($csv, 'csv'));
        $this->assertSame([], $errors);
        $this->assertCount(4, $data['criteria']);
    }

    /**
     * Excel export and import give back the same rubric; extra sheets before the rubric are skipped.
     */
    public function test_xlsx_round_trip(): void {
        $this->resetAfterTest();
        [$data] = rubric_data::clean(file_format::from_grid(self::template_grid()));
        unset($data['name']);
        $path = file_format::to_xlsx_file($data, 'Essay');
        [$again, $errors] = rubric_data::clean(file_format::read_xlsx($path));
        $this->assertSame([], $errors);
        unset($again['name']);
        $this->assertEquals($data, $again);

        // A workbook with an instructions sheet first, like the template.
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setTitle('instructions (DELETE)');
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'DELETE THE INSTRUCTIONS TAB');
        $spreadsheet->getActiveSheet()->setCellValue('A13', 'Location');
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('rubric');
        $sheet->fromArray(self::template_grid(), null, 'A1', true);
        $path = make_request_directory() . '/template.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);
        [$fromtemplate, $errors] = rubric_data::clean(file_format::read_path($path, 'Marking rubric template.xlsx'));
        $this->assertSame([], $errors);
        $this->assertCount(10, $fromtemplate['bands']);
        $this->assertEquals(25, $fromtemplate['criteria'][3]['weight']);
    }

    /**
     * Unsupported and broken files give a clear error.
     */
    public function test_bad_files(): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/broken.xlsx';
        file_put_contents($path, 'not a zip');
        try {
            file_format::read_path($path, 'broken.xlsx');
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_unreadablefile', $e->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        file_format::extension('rubric.docx');
    }
}
