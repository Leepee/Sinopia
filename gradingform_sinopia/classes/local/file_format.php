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

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * Reads and writes Sinopia rubrics as Excel, CSV and JSON files.
 *
 * Excel and CSV files use the same grid as the familiar marking rubric spreadsheet:
 *
 *   Row 1: rubric name
 *   Row 2: one header per band, for example "6", "(60-69)", "Merit" on separate lines
 *   Row 3: band summary adjectives
 *   Row 4: "Marking criteria", "Weighting", "MLOs"
 *   Row 5 onwards: number, criterion (title on the first line, description below), weighting,
 *                  learning outcomes, then one descriptor per band.
 *
 * Reading is forgiving: the header row is found by looking for "Marking criteria", so extra
 * sheets (such as an instructions tab) and blank rows are ignored.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class file_format {
    /** @var int Largest file accepted for import, in bytes. */
    public const MAX_FILE_SIZE = 2097152;

    /** @var int Rows read from a sheet at most. */
    public const MAX_ROWS = 300;

    /** @var int Columns read from a sheet at most. */
    public const MAX_COLS = 40;

    /** @var string[] Supported file extensions. */
    public const EXTENSIONS = ['xlsx', 'csv', 'json'];

    /**
     * Reads a rubric from a stored file.
     *
     * @param \stored_file $file
     * @return array raw rubric data, still to be cleaned with {@see rubric_data::clean()}
     */
    public static function read_stored_file(\stored_file $file): array {
        if ($file->get_filesize() > self::MAX_FILE_SIZE) {
            throw new \moodle_exception('err_filetoobig', 'gradingform_sinopia');
        }
        $ext = self::extension($file->get_filename());
        if ($ext === 'xlsx') {
            $path = $file->copy_content_to_temp('gradingform_sinopia');
            try {
                return self::read_xlsx($path);
            } finally {
                @unlink($path);
            }
        }
        return self::read_string($file->get_content(), $ext);
    }

    /**
     * Reads a rubric from a file on disk.
     *
     * @param string $path
     * @param string $filename original file name, used for the extension
     * @return array raw rubric data
     */
    public static function read_path(string $path, string $filename): array {
        if (!is_readable($path) || filesize($path) > self::MAX_FILE_SIZE) {
            throw new \moodle_exception('err_filetoobig', 'gradingform_sinopia');
        }
        $ext = self::extension($filename);
        if ($ext === 'xlsx') {
            return self::read_xlsx($path);
        }
        return self::read_string(file_get_contents($path), $ext);
    }

    /**
     * Reads CSV or JSON content.
     *
     * @param string $content
     * @param string $ext csv or json
     * @return array
     */
    public static function read_string(string $content, string $ext): array {
        if ($ext === 'json') {
            return rubric_data::from_json($content);
        }
        if ($ext === 'csv') {
            return self::from_grid(self::csv_to_grid($content));
        }
        throw new \moodle_exception('err_unsupportedfile', 'gradingform_sinopia');
    }

    /**
     * The lower case extension of a file name, checked against the supported list.
     *
     * @param string $filename
     * @return string
     */
    public static function extension(string $filename): string {
        $ext = \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS)) {
            throw new \moodle_exception('err_unsupportedfile', 'gradingform_sinopia');
        }
        return $ext;
    }

    /**
     * Reads an Excel workbook, looking at every sheet until one holds a rubric.
     *
     * @param string $path
     * @return array
     */
    public static function read_xlsx(string $path): array {
        self::load_spreadsheet_library();
        try {
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            throw new \moodle_exception('err_unreadablefile', 'gradingform_sinopia');
        }
        $lastcol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(self::MAX_COLS);
        $firsterror = null;
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $rows = min(self::MAX_ROWS, max(1, (int) $sheet->getHighestDataRow()));
            $grid = $sheet->rangeToArray('A1:' . $lastcol . $rows, null, false, false, false);
            try {
                $data = self::from_grid($grid);
                $spreadsheet->disconnectWorksheets();
                return $data;
            } catch (\moodle_exception $e) {
                $firsterror = $firsterror ?? $e;
            }
        }
        $spreadsheet->disconnectWorksheets();
        throw $firsterror ?? new \moodle_exception('err_noheaderrow', 'gradingform_sinopia');
    }

    /**
     * Splits CSV content into a grid, guessing comma or semicolon separators.
     *
     * @param string $content
     * @return array
     */
    public static function csv_to_grid(string $content): array {
        if (strlen($content) > self::MAX_FILE_SIZE) {
            throw new \moodle_exception('err_filetoobig', 'gradingform_sinopia');
        }
        // Remove a UTF-8 byte order mark and convert other encodings to UTF-8.
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        } else if (!mb_check_encoding($content, 'UTF-8')) {
            $content = \core_text::convert($content, 'windows-1252', 'utf-8');
        }
        // Count separators outside quoted cells near the start of the file.
        $sample = preg_replace('/"(?:[^"]|"")*"/', '', substr($content, 0, 8192));
        $separator = (substr_count((string) $sample, ';') > substr_count((string) $sample, ',')) ? ';' : ',';
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $grid = [];
        while (count($grid) < self::MAX_ROWS && ($row = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
            // Undo the apostrophe added on export to stop spreadsheets running formulas.
            $grid[] = array_map(
                fn($cell) => (is_string($cell) && preg_match("/^'[=+\\-@]/", $cell)) ? substr($cell, 1) : $cell,
                array_slice($row, 0, self::MAX_COLS)
            );
        }
        fclose($handle);
        return $grid;
    }

    /**
     * Builds raw rubric data from a grid of cells.
     *
     * @param array $grid rows of cell values
     * @return array
     * @throws \moodle_exception when no header row can be found
     */
    public static function from_grid(array $grid): array {
        $grid = array_values(array_map(fn($row) => array_values((array) $row), $grid));
        foreach (self::find_headers($grid) as [$headerrow, $critcol]) {
            $data = self::parse_at($grid, $headerrow, $critcol);
            $bandswithranges = array_filter($data['bands'], fn($band) => $band['minmark'] !== null);
            if ($data['bands'] && count($bandswithranges) === count($data['bands'])) {
                return $data;
            }
        }
        throw new \moodle_exception('err_noheaderrow', 'gradingform_sinopia');
    }

    /**
     * Reads a rubric whose "Marking criteria" heading is at the given row and column.
     *
     * @param array $grid
     * @param int $headerrow
     * @param int $critcol
     * @return array
     */
    protected static function parse_at(array $grid, int $headerrow, int $critcol): array {
        $header = $grid[$headerrow];
        $weightcol = null;
        $outcomecol = null;
        $lastcol = $critcol;
        for ($c = $critcol + 1; $c < count($header) && $c <= $critcol + 3; $c++) {
            $label = \core_text::strtolower(self::cell($header, $c));
            if ($weightcol === null && strpos($label, 'weight') !== false) {
                $weightcol = $c;
                $lastcol = $c;
            } else if ($outcomecol === null && preg_match('/mlo|outcome/', $label)) {
                $outcomecol = $c;
                $lastcol = $c;
            }
        }
        $bandstart = $lastcol + 1;
        $bandrow = $headerrow >= 2 ? $grid[$headerrow - 2] : [];
        $summaryrow = $headerrow >= 1 ? $grid[$headerrow - 1] : [];

        $data = ['options' => rubric_data::default_options(), 'bands' => [], 'criteria' => []];

        // The name is the first text in the rows above the band headers.
        for ($r = 0; $r < $headerrow - 2; $r++) {
            foreach ($grid[$r] as $value) {
                if (trim((string) $value) !== '') {
                    $data['name'] = trim((string) $value);
                    break 2;
                }
            }
        }

        $bandcols = [];
        for ($c = $bandstart; $c < max(count($bandrow), $bandstart); $c++) {
            $text = self::cell($bandrow, $c);
            if ($text === '') {
                break;
            }
            $data['bands'][] = self::parse_band_header($text) + ['summary' => self::cell($summaryrow, $c)];
            $bandcols[] = $c;
        }

        $weights = [];
        for ($r = $headerrow + 1; $r < count($grid); $r++) {
            $row = $grid[$r];
            $text = self::cell($row, $critcol);
            if ($text === '') {
                continue;
            }
            $lines = explode("\n", $text, 2);
            $criterion = [
                'title' => trim($lines[0]),
                'description' => trim($lines[1] ?? ''),
                'outcomes' => $outcomecol === null ? '' : self::cell($row, $outcomecol),
                'weight' => null,
                'descriptors' => [],
            ];
            foreach ($bandcols as $c) {
                $criterion['descriptors'][] = self::cell($row, $c);
            }
            $data['criteria'][] = $criterion;
            $weights[] = $weightcol === null ? '' : self::cell($row, $weightcol);
        }

        // Weights may be fractions (0.25 from Excel percentage cells) or percentages ("25%" or 25).
        $numeric = [];
        $haspercent = false;
        foreach ($weights as $i => $weight) {
            if ($weight === '') {
                continue;
            }
            $haspercent = $haspercent || strpos($weight, '%') !== false;
            $value = str_replace(['%', ','], ['', '.'], $weight);
            if (is_numeric($value)) {
                $numeric[$i] = (float) $value;
            }
        }
        if (empty($numeric)) {
            $data['options']['useweighting'] = 0;
        } else {
            $isfraction = !$haspercent && max($numeric) <= 1 && abs(array_sum($numeric) - 1) < 0.0001;
            foreach ($numeric as $i => $value) {
                $data['criteria'][$i]['weight'] = round($isfraction ? $value * 100 : $value, 5);
            }
            foreach ($weights as $i => $weight) {
                if (!isset($numeric[$i]) && $weight !== '') {
                    $data['criteria'][$i]['weight'] = $weight; // Left for validation to report.
                }
            }
        }
        return $data;
    }

    /**
     * Turns rubric data into a grid of cells.
     *
     * @param array $data cleaned rubric data
     * @param string $name rubric name for the first row
     * @param bool $fractionweights write weights as fractions (for Excel percentage cells) rather than "25%"
     * @return array
     */
    public static function to_grid(array $data, string $name, bool $fractionweights = false): array {
        $grid = [];
        $grid[] = [$name];
        $bandheaders = ['', '', '', ''];
        $summaries = ['', '', '', ''];
        foreach ($data['bands'] as $band) {
            $bandheaders[] = self::band_header($band);
            $summaries[] = $band['summary'];
        }
        $grid[] = $bandheaders;
        $grid[] = $summaries;
        $grid[] = ['', get_string('export_criteria', 'gradingform_sinopia'),
            get_string('export_weighting', 'gradingform_sinopia'), get_string('export_outcomes', 'gradingform_sinopia')];
        $useweighting = !empty($data['options']['useweighting']);
        foreach (array_values($data['criteria']) as $i => $criterion) {
            $text = $criterion['title'];
            if ($criterion['description'] !== '') {
                $text .= "\n" . $criterion['description'];
            }
            $weight = '';
            if ($useweighting && $criterion['weight'] !== null) {
                $weight = $fractionweights ? $criterion['weight'] / 100 : format_float($criterion['weight'], -1) . '%';
            }
            $row = [$i + 1, $text, $weight, $criterion['outcomes']];
            foreach (array_values($criterion['descriptors']) as $descriptor) {
                $row[] = $descriptor;
            }
            $grid[] = $row;
        }
        return $grid;
    }

    /**
     * Writes CSV content.
     *
     * @param array $data
     * @param string $name
     * @return string
     */
    public static function to_csv(array $data, string $name): string {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF"); // Byte order mark so Excel opens UTF-8 correctly.
        foreach (self::to_grid($data, $name) as $row) {
            fputcsv($handle, array_map([self::class, 'csv_safe'], $row), ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }

    /**
     * Writes an Excel workbook to a temporary file.
     *
     * @param array $data
     * @param string $name
     * @return string path of the file
     */
    public static function to_xlsx_file(array $data, string $name): string {
        self::load_spreadsheet_library();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('rubric');
        $grid = self::to_grid($data, $name, true);
        foreach ($grid as $r => $row) {
            foreach ($row as $c => $value) {
                $cell = $sheet->getCell([$c + 1, $r + 1]);
                if (is_string($value)) {
                    // Store as text so that values such as "=..." are never evaluated as formulas.
                    $cell->setValueExplicit($value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $cell->setValue($value);
                }
            }
        }
        $lastcol = max(4, 4 + count($data['bands']));
        $lastcolletter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastcol);
        $lastrow = count($grid);
        $sheet->mergeCells('A1:' . $lastcolletter . '1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2:' . $lastcolletter . '4')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $lastcolletter . $lastrow)->getAlignment()
            ->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle('A2:' . $lastcolletter . '3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($lastrow >= 5) {
            $sheet->getStyle('C5:C' . $lastrow)->getNumberFormat()->setFormatCode('0%');
        }
        $sheet->getColumnDimension('A')->setWidth(4);
        $sheet->getColumnDimension('B')->setWidth(40);
        $sheet->getColumnDimension('C')->setWidth(11);
        $sheet->getColumnDimension('D')->setWidth(14);
        for ($c = 5; $c <= $lastcol; $c++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setWidth(30);
        }
        $sheet->freezePane('E5');

        $path = make_request_directory() . '/rubric.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($path);
        $spreadsheet->disconnectWorksheets();
        return $path;
    }

    /**
     * Make PhpSpreadsheet available.
     *
     * Moodle 4.5 and later autoload it. Moodle 4.4 ships it with its own Composer autoloader.
     */
    protected static function load_spreadsheet_library(): void {
        global $CFG;
        if (!class_exists(Spreadsheet::class)) {
            require_once($CFG->libdir . '/phpspreadsheet/vendor/autoload.php');
        }
    }

    /**
     * The header text of a band, for example "6\n(60-69)\nMerit".
     *
     * @param array $band
     * @return string
     */
    public static function band_header(array $band): string {
        $range = ($band['minmark'] == $band['maxmark'])
            ? '(' . format_float($band['minmark'], -1) . ')'
            : '(' . format_float($band['minmark'], -1) . '-' . format_float($band['maxmark'], -1) . ')';
        $lines = [$band['name'], $range];
        if ($band['classification'] !== '') {
            $lines[] = $band['classification'];
        }
        if ((float) $band['defaultmark'] !== (float) calculator::default_mark($band['minmark'], $band['maxmark'])) {
            $lines[] = 'default ' . format_float($band['defaultmark'], -1);
        }
        return implode("\n", $lines);
    }

    /**
     * Parses a band header such as "6 \n(60-69) \nMerit" or "10\n(100)\nDistinction".
     *
     * @param string $text
     * @return array
     */
    public static function parse_band_header(string $text): array {
        $band = ['name' => '', 'classification' => '', 'minmark' => null, 'maxmark' => null, 'defaultmark' => null];
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
        $rest = [];
        foreach ($lines as $i => $line) {
            if (
                $band['minmark'] === null && $i > 0 &&
                    preg_match('/^\(?\s*(\d+(?:\.\d+)?)\s*(?:[-\x{2013}\x{2014}]\s*(\d+(?:\.\d+)?))?\s*%?\s*\)?$/u', $line, $m)
            ) {
                $band['minmark'] = $m[1];
                $band['maxmark'] = isset($m[2]) && $m[2] !== '' ? $m[2] : $m[1];
            } else if ($i > 0 && preg_match('/^default\s*[:=]?\s*(\d+(?:\.\d+)?)$/i', $line, $m)) {
                $band['defaultmark'] = $m[1];
            } else if ($i === 0) {
                // The first line may hold everything, for example "6 (60-69) Merit".
                if (
                    preg_match(
                        '/^(.*?)\s*\(\s*(\d+(?:\.\d+)?)\s*(?:[-\x{2013}\x{2014}]\s*(\d+(?:\.\d+)?))?\s*\)\s*(.*)$/u',
                        $line,
                        $m
                    )
                ) {
                    $band['name'] = $m[1] !== '' ? $m[1] : $m[2];
                    $band['minmark'] = $m[2];
                    $band['maxmark'] = isset($m[3]) && $m[3] !== '' ? $m[3] : $m[2];
                    if ($m[4] !== '') {
                        $rest[] = $m[4];
                    }
                } else {
                    $band['name'] = $line;
                }
            } else {
                $rest[] = $line;
            }
        }
        $band['classification'] = implode(' ', $rest);
        return $band;
    }

    /**
     * Finds the cells that could be the "Marking criteria" heading, in reading order.
     *
     * @param array $grid
     * @return array list of [row index, column index]
     */
    protected static function find_headers(array $grid): array {
        $found = [];
        foreach ($grid as $r => $row) {
            if ($r < 2) {
                continue; // The band headers sit two rows above the heading.
            }
            foreach ($row as $c => $value) {
                $label = \core_text::strtolower(trim((string) $value));
                if ($label !== '' && \core_text::strlen($label) <= 40 && preg_match('/^(marking )?criteri(a|on)\b/', $label)) {
                    $found[] = [$r, $c];
                }
            }
        }
        return $found;
    }

    /**
     * A trimmed cell value as text, with Windows line breaks normalised.
     *
     * @param array $row
     * @param int $col
     * @return string
     */
    protected static function cell(array $row, int $col): string {
        if (!isset($row[$col]) || $row[$col] === null) {
            return '';
        }
        $value = $row[$col];
        if (is_float($value)) {
            $value = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }

    /**
     * Prevents spreadsheet formula injection by prefixing risky values with an apostrophe.
     *
     * @param mixed $value
     * @return mixed
     */
    protected static function csv_safe($value) {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
