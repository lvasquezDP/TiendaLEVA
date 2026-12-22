<?php

namespace App\Services\Reports;

class ReportSpreadsheetExporter
{
    /**
     * Genera un libro SpreadsheetML 2003 (compatible con Excel y LibreOffice)
     * a partir de las mismas filas que usa la exportación CSV.
     *
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    public function render(array $headers, array $rows, string $sheetName = 'Reporte'): string
    {
        return $this->renderSheets([[
            'name' => $sheetName,
            'headers' => $headers,
            'rows' => $rows,
        ]]);
    }

    /**
     * @param  list<array{name: string, headers: list<string>, rows: list<list<mixed>>}>  $sheets
     */
    public function renderSheets(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<?mso-application progid="Excel.Sheet"?>'."\n"
            .'<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            .'<Styles><Style ss:ID="header"><Font ss:Bold="1"/><Interior ss:Color="#D9EAD3" ss:Pattern="Solid"/></Style></Styles>';

        $usedNames = [];

        foreach ($sheets as $sheet) {
            $name = $this->uniqueSheetName($sheet['name'] ?? 'Reporte', $usedNames);
            $usedNames[] = $name;

            $xml .= '<Worksheet ss:Name="'.$this->escape($name).'"><Table>';

            $xml .= '<Row>';
            foreach ($sheet['headers'] as $header) {
                $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">'.$this->escape((string) $header).'</Data></Cell>';
            }
            $xml .= '</Row>';

            foreach ($sheet['rows'] as $row) {
                $xml .= '<Row>';

                foreach ($row as $value) {
                    if ($this->isNumeric($value)) {
                        $xml .= '<Cell><Data ss:Type="Number">'.$this->escape((string) $value).'</Data></Cell>';
                    } else {
                        $xml .= '<Cell><Data ss:Type="String">'.$this->escape((string) $value).'</Data></Cell>';
                    }
                }

                $xml .= '</Row>';
            }

            $xml .= '</Table>'
                .'<WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">'
                .'<FreezePanes/><FrozenNoSplit/><SplitHorizontal>1</SplitHorizontal><TopRowBottomPane>1</TopRowBottomPane><ActivePane>2</ActivePane>'
                .'</WorksheetOptions>'
                .'</Worksheet>';
        }

        return $xml.'</Workbook>';
    }

    /**
     * @param  list<string>  $usedNames
     */
    private function uniqueSheetName(string $name, array $usedNames): string
    {
        $clean = preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name) ?? $name;
        $clean = trim($clean) !== '' ? trim($clean) : 'Reporte';
        $base = mb_substr($clean, 0, 31);
        $candidate = $base;
        $suffix = 2;

        while (in_array($candidate, $usedNames, true)) {
            $tail = ' ('.$suffix.')';
            $candidate = mb_substr($base, 0, 31 - mb_strlen($tail)).$tail;
            $suffix++;
        }

        return $candidate;
    }

    private function isNumeric(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return true;
        }

        return is_string($value) && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', $value) === 1;
    }

    private function escape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? $value;

        return htmlspecialchars($clean, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
