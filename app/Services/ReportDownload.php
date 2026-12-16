<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportDownload
{
    public function __construct(private EmployeeReport $report) {}

    public function stream(Builder $users, string $from, string $to, string $format): StreamedResponse
    {
        $excel = $format === 'excel';
        $suffix = $excel ? 'xml' : 'csv';

        return response()->streamDownload(function () use ($users, $from, $to, $excel) {
            $out = fopen('php://output', 'wb');
            $this->writeReport($out, $users, $from, $to, $excel);
            fclose($out);
        }, "performance-$from-$to.$suffix", ['Content-Type' => $excel ? 'application/vnd.ms-excel' : 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function writeReport($out, Builder $users, string $from, string $to, bool $excel): void
    {
        if ($excel) {
            fwrite($out, '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Performance"><Table>');
        } else {
            fwrite($out, "\xEF\xBB\xBF");
        }
        $this->write($out, $excel, ['from', 'to', ...EmployeeReport::COLUMNS]);
        $users->chunkById(100, function ($batch) use ($from, $to, $out, $excel) {
            foreach ($this->report->rows($batch, $from, $to) as $row) {
                $this->write($out, $excel, [$from, $to, ...array_map(fn ($key) => $row[$key], EmployeeReport::COLUMNS)]);
            }
        });
        if ($excel) {
            fwrite($out, '</Table></Worksheet></Workbook>');
        }
    }

    private function write($out, bool $excel, array $row): void
    {
        if (! $excel) {
            $safe = array_map(fn ($v) => is_string($v) && preg_match('/^[\p{Z}\p{C}]*[=+@-]/u', $v) ? "'".$v : $v, $row);
            if (fputcsv($out, $safe, ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Cannot write CSV row.');
            }

            return;
        }
        fwrite($out, '<Row>');
        foreach ($row as $value) {
            $type = is_int($value) || is_float($value) ? 'Number' : 'String';
            $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
            fwrite($out,'<Cell><Data ss:Type="'.$type.'">'.$text.'</Data></Cell>');
        }
        fwrite($out,'</Row>');
    }
}
