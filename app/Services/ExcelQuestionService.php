<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class ExcelQuestionService
{
    public const MAX_ROWS = 1000;

    public const REQUIRED_HEADERS = [
        'question_text',
        'option_a',
        'option_b',
        'option_c',
        'option_d',
        'correct_option',
    ];

    public const TEMPLATE_HEADERS = [
        'question_text',
        'option_a',
        'option_b',
        'option_c',
        'option_d',
        'correct_option',
        'marks',
        'sort_order',
    ];

    /**
     * Generate a downloadable .xlsx template workbook containing Questions and Instructions sheets.
     *
     * @param  array<int, array<int, scalar|null>>|null  $customRows
     */
    public function buildTemplateXlsx(?array $customRows = null): string
    {
        $rows = $customRows ?? [
            self::TEMPLATE_HEADERS,
            [
                'What is the SI unit of force?',
                'Joule',
                'Newton',
                'Watt',
                'Pascal',
                'b',
                1,
                1,
            ],
            [
                'Which planet is closest to the Sun?',
                'Venus',
                'Earth',
                'Mercury',
                'Mars',
                'c',
                2,
                2,
            ],
        ];

        $instructionRows = [
            ['Column Name', 'Required?', 'Allowed Values / Format', 'Notes'],
            ['question_text', 'Yes', 'Plain text', 'The MCQ question prompt'],
            ['option_a', 'Yes', 'Plain text', 'Choice A'],
            ['option_b', 'Yes', 'Plain text', 'Choice B'],
            ['option_c', 'Yes', 'Plain text', 'Choice C'],
            ['option_d', 'Yes', 'Plain text', 'Choice D'],
            ['correct_option', 'Yes', 'a, b, c, or d (case-insensitive)', 'Must match the correct choice letter'],
            ['marks', 'No (Default: 1)', 'Positive integer (>= 1)', 'Marks awarded for this question'],
            ['sort_order', 'No (Auto)', 'Integer', 'Display order inside the test'],
        ];

        $tmpPath = tempnam(sys_get_temp_dir(), 'vm_xlsx_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Could not allocate temporary file for Excel template.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmpPath);
            throw new \RuntimeException('Could not create Excel archive.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($rows, [45, 22, 22, 22, 22, 16, 10, 12]));
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->worksheetXml($instructionRows, [20, 18, 32, 42]));
        $zip->close();

        $binary = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $binary;
    }

    /**
     * Parse an uploaded .xlsx or .csv file into validated question arrays.
     *
     * @return array<int, array{
     *     question_text: string,
     *     option_a: string,
     *     option_b: string,
     *     option_c: string,
     *     option_d: string,
     *     correct_option: string,
     *     marks: int,
     *     sort_order: int|null
     * }>
     *
     * @throws ValidationException
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');

        $rawRows = match ($ext) {
            'xlsx' => $this->readXlsxRows($file->getRealPath()),
            'csv', 'txt' => $this->readCsvRows($file->getRealPath()),
            default => throw ValidationException::withMessages([
                'file' => ['Unsupported file format. Please upload an Excel (.xlsx) or CSV (.csv) file using the template.'],
            ]),
        };

        return $this->normalizeAndValidateRows($rawRows);
    }

    /**
     * Read all rows from the Questions worksheet (or first worksheet) of an .xlsx file.
     *
     * @return array<int, array<int, string>>
     *
     * @throws ValidationException
     */
    private function readXlsxRows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => ['Could not read the uploaded Excel file. Please ensure it is a valid .xlsx workbook.'],
            ]);
        }

        try {
            $sharedStrings = $this->parseSharedStrings($zip);
            $sheetPath = $this->resolveQuestionsSheetPath($zip);
            $sheetXml = $zip->getFromName($sheetPath);

            if ($sheetXml === false) {
                throw ValidationException::withMessages([
                    'file' => ['No readable worksheet found inside the uploaded Excel file.'],
                ]);
            }

            $xml = @simplexml_load_string($sheetXml);
            if (! $xml instanceof SimpleXMLElement) {
                throw ValidationException::withMessages([
                    'file' => ['The Excel worksheet XML is malformed.'],
                ]);
            }

            $rows = [];
            if (! isset($xml->sheetData->row)) {
                return [];
            }

            foreach ($xml->sheetData->row as $rowNode) {
                $rowCells = [];
                $maxColIndex = -1;
                $sequentialCol = 0;

                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIndex = $ref !== '' ? $this->columnIndexFromRef($ref) : $sequentialCol;
                    $sequentialCol = $colIndex + 1;
                    $maxColIndex = max($maxColIndex, $colIndex);

                    $rowCells[$colIndex] = $this->extractCellValue($cell, $sharedStrings);
                }

                if ($maxColIndex >= 0) {
                    $denseRow = [];
                    for ($i = 0; $i <= $maxColIndex; $i++) {
                        $denseRow[] = $rowCells[$i] ?? '';
                    }
                    $rows[] = $denseRow;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Read rows from a CSV file (stripping UTF-8 BOM if present).
     *
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => ['Could not open the uploaded CSV file.'],
            ]);
        }

        $rows = [];
        try {
            $first = true;
            while (($data = fgetcsv($handle)) !== false) {
                if ($first && isset($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
                    $first = false;
                }
                $rows[] = array_map(fn ($v) => trim((string) ($v ?? '')), $data);
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * Normalize header row, skip empty rows, and validate every question row.
     *
     * @param  array<int, array<int, string>>  $rawRows
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function normalizeAndValidateRows(array $rawRows): array
    {
        $headerRowIndex = null;
        $headerMap = [];

        foreach ($rawRows as $idx => $row) {
            $nonEmpty = array_filter($row, fn ($cell) => trim((string) $cell) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $headerRowIndex = $idx;
            foreach ($row as $colIdx => $heading) {
                $normalized = strtolower(trim((string) $heading));
                $normalized = str_replace(['*', '(', ')'], '', $normalized);
                $normalized = preg_replace('/[\s\-]+/', '_', trim($normalized)) ?? $normalized;
                if ($normalized !== '') {
                    $headerMap[$normalized] = $colIdx;
                }
            }
            break;
        }

        if ($headerRowIndex === null) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded file is empty. Please download and fill in the Excel template.'],
            ]);
        }

        $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, array_keys($headerMap)));
        if (! empty($missingHeaders)) {
            throw ValidationException::withMessages([
                'file' => [
                    'Missing required template column(s): '.implode(', ', $missingHeaders).'. Please use the official Excel template.',
                ],
            ]);
        }

        $questions = [];
        $errors = [];

        for ($i = $headerRowIndex + 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            $excelRowNumber = $i + 1;

            $nonEmpty = array_filter($row, fn ($cell) => trim((string) $cell) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            if (count($questions) >= self::MAX_ROWS) {
                $errors[] = 'Upload exceeds maximum limit of '.self::MAX_ROWS.' questions per file.';
                break;
            }

            $getCol = fn (string $name): string => trim((string) ($row[$headerMap[$name]] ?? ''));
            $getOptCol = fn (string $name): string => isset($headerMap[$name])
                ? trim((string) ($row[$headerMap[$name]] ?? ''))
                : '';

            $qText = $getCol('question_text');
            $optA = $getCol('option_a');
            $optB = $getCol('option_b');
            $optC = $getCol('option_c');
            $optD = $getCol('option_d');
            $correct = strtolower($getCol('correct_option'));
            $marksRaw = $getOptCol('marks');
            $sortRaw = $getOptCol('sort_order');

            $rowErrors = [];
            if ($qText === '') {
                $rowErrors[] = 'question_text is required';
            }
            if ($optA === '') {
                $rowErrors[] = 'option_a is required';
            }
            if ($optB === '') {
                $rowErrors[] = 'option_b is required';
            }
            if ($optC === '') {
                $rowErrors[] = 'option_c is required';
            }
            if ($optD === '') {
                $rowErrors[] = 'option_d is required';
            }
            if (! in_array($correct, ['a', 'b', 'c', 'd'], true)) {
                $rowErrors[] = "correct_option must be a, b, c, or d (got '{$correct}')";
            }

            $marks = 1;
            if ($marksRaw !== '') {
                if (! preg_match('/^\d+$/', $marksRaw) || (int) $marksRaw < 1) {
                    $rowErrors[] = "marks must be a whole number >= 1 (got '{$marksRaw}')";
                } else {
                    $marks = (int) $marksRaw;
                }
            }

            $sortOrder = null;
            if ($sortRaw !== '') {
                if (! preg_match('/^-?\d+$/', $sortRaw)) {
                    $rowErrors[] = "sort_order must be an integer (got '{$sortRaw}')";
                } else {
                    $sortOrder = (int) $sortRaw;
                }
            }

            if (! empty($rowErrors)) {
                $errors[] = "Row {$excelRowNumber}: ".implode('; ', $rowErrors).'.';

                continue;
            }

            $questions[] = [
                'question_text' => $qText,
                'option_a' => $optA,
                'option_b' => $optB,
                'option_c' => $optC,
                'option_d' => $optD,
                'correct_option' => $correct,
                'marks' => $marks,
                'sort_order' => $sortOrder,
            ];
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages([
                'file' => array_slice($errors, 0, 10),
            ]);
        }

        if (empty($questions)) {
            throw ValidationException::withMessages([
                'file' => ['No question rows found below the template header row.'],
            ]);
        }

        return $questions;
    }

    /**
     * @return array<int, string>
     */
    private function parseSharedStrings(ZipArchive $zip): array
    {
        $xmlContent = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlContent === false) {
            return [];
        }

        $xml = @simplexml_load_string($xmlContent);
        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    private function resolveQuestionsSheetPath(ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $wb = @simplexml_load_string($workbookXml);
            $rels = @simplexml_load_string($relsXml);

            if ($wb instanceof SimpleXMLElement && $rels instanceof SimpleXMLElement) {
                $relTargets = [];
                foreach ($rels->Relationship as $rel) {
                    $relTargets[(string) $rel['Id']] = ltrim((string) $rel['Target'], '/');
                }

                $firstRid = null;
                $questionsRid = null;

                if (isset($wb->sheets->sheet)) {
                    foreach ($wb->sheets->sheet as $sheet) {
                        $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                        $rid = (string) ($attrs['id'] ?? '');
                        if ($firstRid === null && $rid !== '') {
                            $firstRid = $rid;
                        }
                        if (strtolower(trim((string) ($sheet['name'] ?? ''))) === 'questions' && $rid !== '') {
                            $questionsRid = $rid;
                            break;
                        }
                    }
                }

                $targetRid = $questionsRid ?? $firstRid;
                if ($targetRid !== null && isset($relTargets[$targetRid])) {
                    $target = $relTargets[$targetRid];

                    return str_starts_with($target, 'xl/') ? $target : "xl/{$target}";
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param  array<int, string>  $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) ($cell['t'] ?? '');

        if ($type === 's') {
            $idx = (int) ((string) ($cell->v ?? 0));

            return trim($sharedStrings[$idx] ?? '');
        }

        if ($type === 'inlineStr') {
            if (isset($cell->is->t)) {
                return trim((string) $cell->is->t);
            }
            if (isset($cell->is->r)) {
                $combined = '';
                foreach ($cell->is->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }

                return trim($combined);
            }

            return '';
        }

        if ($type === 'b') {
            return ((string) ($cell->v ?? '')) === '1' ? '1' : '0';
        }

        return trim((string) ($cell->v ?? ''));
    }

    private function columnIndexFromRef(string $ref): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function columnLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    private function escapeXml(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  array<int, array<int, scalar|null>>  $rows
     * @param  array<int, int>  $colWidths
     */
    private function worksheetXml(array $rows, array $colWidths): string
    {
        $colsXml = '<cols>';
        foreach ($colWidths as $i => $width) {
            $colNum = $i + 1;
            $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';
        foreach ($rows as $rowIdx => $row) {
            $rowNum = $rowIdx + 1;
            $sheetData .= "<row r=\"{$rowNum}\">";
            foreach ($row as $colIdx => $val) {
                $cellRef = $this->columnLetters($colIdx).$rowNum;
                $styleAttr = $rowIdx === 0 ? ' s="1"' : '';
                if (is_int($val) || is_float($val)) {
                    $sheetData .= "<c r=\"{$cellRef}\"{$styleAttr}><v>{$val}</v></c>";
                } else {
                    $escaped = $this->escapeXml((string) ($val ?? ''));
                    $sheetData .= "<c r=\"{$cellRef}\" t=\"inlineStr\"{$styleAttr}><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetData .= '</row>';
        }
        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Questions" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Instructions" sheetId="2" r:id="rId2"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF6D4AFF"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
