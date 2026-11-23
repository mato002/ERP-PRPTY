<?php

namespace App\Support;

use App\Models\PropertyPortalSetting;
use App\Support\Property\PropertyWorkspaceBranding;
use Closure;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Models\ReportExportAudit;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TabularExport
{
    public const FORMAT_CSV = 'csv';
    public const FORMAT_PDF = 'pdf';
    public const FORMAT_WORD = 'word';
    public const FORMAT_XLS = 'xls';

    /** @var list<string> */
    public const TABLE_FORMATS = [self::FORMAT_CSV, self::FORMAT_XLS, self::FORMAT_PDF, self::FORMAT_WORD];

    /** @var list<string> */
    public const REVENUE_FORMATS = [self::FORMAT_CSV, self::FORMAT_XLS, 'xlsx', self::FORMAT_PDF, self::FORMAT_WORD];

    public static function requestedFormat(?string $export, ?string $format = null, string $default = self::FORMAT_CSV): string
    {
        $resolved = strtolower(trim((string) ($export ?: $format ?: $default)));

        return in_array($resolved, self::REVENUE_FORMATS, true) ? $resolved : $default;
    }

    /**
     * @param  list<string>  $headers
     * @param  Closure(): iterable<array<int, scalar|null>>  $rows
     * @param  array<string,mixed>  $options
     */
    public static function stream(string $filenameBase, array $headers, Closure $rows, string $format, array $options = []): StreamedResponse|RedirectResponse
    {
        $format = strtolower(trim($format));
        $options = self::withDocumentContext($filenameBase, $options);

        if (app()->bound('request') && request()->boolean('async_export') && Auth::check()) {
            $user = Auth::user();
            $filterSnapshot = request()->query();
            unset($filterSnapshot['async_export'], $filterSnapshot['export'], $filterSnapshot['format'], $filterSnapshot['_token']);
            $rowPayload = [];
            foreach ($rows() as $row) {
                $rowPayload[] = array_values((array) $row);
            }
            $title = trim((string) ($options['title'] ?? Str::headline($filenameBase)));
            $export = ReportExport::create([
                'user_id' => $user->id,
                'title' => $title,
                'format' => $format,
                'filters' => $filterSnapshot,
                'status' => 'queued',
                'disk' => 'local',
                'expires_at' => now()->addDays(7),
            ]);
            ReportExportAudit::create([
                'report_export_id' => $export->id,
                'user_id' => $user->id,
                'action' => 'requested',
                'ip_address' => request()->ip(),
                'details' => ['format' => $format, 'filters' => $filterSnapshot, 'rows' => count($rowPayload)],
            ]);
            $options['subtitle'] = trim((string) ($options['subtitle'] ?? ''));
            if ($options['subtitle'] === '' && ($filterNote = self::activeFilterNote()) !== '') {
                $options['subtitle'] = 'Filtered · '.$filterNote;
            }
            GenerateReportExport::dispatch($export->id, $filenameBase, array_values($headers), $rowPayload, $options);

            return redirect()->route('property.exports.index')->with('success', 'Your report is generating in the background. We will notify you when it is ready.');
        }

        return match ($format) {
            self::FORMAT_PDF => self::streamPdf($filenameBase.'.pdf', $headers, $rows, $options),
            self::FORMAT_WORD => self::streamWordHtml($filenameBase.'.doc', $headers, $rows, $options),
            'xlsx' => self::streamXlsx($filenameBase.'.xlsx', $headers, $rows, $options),
            self::FORMAT_XLS => self::streamSpreadsheetMl($filenameBase.'.xls', $headers, $rows, $options),
            default => self::streamCsv($filenameBase.'.csv', $headers, $rows),
        };
    }

    /** @param list<string> $headers */
    private static function streamCsv(string $filename, array $headers, Closure $rows): StreamedResponse
    {
        $numericColumns = self::numericColumnIndexes($headers);
        return CsvExport::stream($filename, $headers, static function () use ($rows, $numericColumns): iterable {
            foreach ($rows() as $row) {
                yield self::normalizeNumericCells((array) $row, $numericColumns);
            }
        });
    }

    /** @param list<string> $headers @return list<int> */
    private static function numericColumnIndexes(array $headers): array
    {
        $numeric = [];
        foreach ($headers as $index => $header) {
            $label = strtolower((string) $header);
            if (! preg_match('/\b(phone|account|pin|reference|invoice|payout|period|date|year|status|tenant|property|landlord|unit|description|code|id)\b/i', $label)
                && preg_match('/\b(amount|rent|balance|debit|credit|tax|gross|collected|paid|total|due|charge|rate|percent|count|days|units|invoices|exposure|liability|equity|assets|expenses|income|net|variance)\b/i', $label)) {
                $numeric[] = (int) $index;
            }
        }
        return $numeric;
    }

    /** @param array<int,mixed> $row @param list<int> $numericColumns @return array<int,mixed> */
    private static function normalizeNumericCells(array $row, array $numericColumns): array
    {
        foreach ($numericColumns as $index) {
            if (! array_key_exists($index, $row) || ! is_scalar($row[$index])) continue;
            $raw = trim((string) $row[$index]);
            $numeric = preg_replace('/(?:KES|KSh|,|%|\s)/i', '', $raw) ?? $raw;
            if ($numeric !== '' && preg_match('/^-?\d+(\.\d+)?$/', $numeric) === 1) {
                $row[$index] = $numeric;
            }
        }
        return $row;
    }

    /**
     * @param  list<string>  $headers
     * @param  Closure(): iterable<array<int, scalar|null>>  $rows
     * @param  array<string,mixed>  $options
     */
    private static function streamPdf(string $filename, array $headers, Closure $rows, array $options = []): StreamedResponse
    {
        $render = static function (bool $omitImages) use ($filename, $headers, $rows, $options): StreamedResponse {
            $opts = array_merge($options, ['omit_images' => $omitImages, '__column_count' => count($headers)]);
            [$paper, $orientation] = self::resolvePdfLayout(count($headers), $opts);

            return self::renderDompdfResponse($filename, self::htmlTable($headers, $rows, $opts), $paper, $orientation);
        };

        try {
            return $render(false);
        } catch (\Throwable) {
            try {
                return $render(true);
            } catch (\Throwable) {
                $html = self::htmlTable($headers, $rows, array_merge($options, ['omit_images' => true]));

                return self::streamPdfFallbackDoc($filename, $html);
            }
        }
    }

    private static function renderDompdfResponse(string $filename, string $html, string $paper = 'A4', string $orientation = 'portrait'): StreamedResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $pdfOptions = new Options();
        // Remote logos make Dompdf request this same site and can hang or 500.
        $pdfOptions->set('isRemoteEnabled', false);
        $pdfOptions->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($pdfOptions);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 112,
            $canvas->get_height() - 18,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            8,
            [0.32, 0.36, 0.39]
        );
        $pdfBinary = $dompdf->output();

        return response()->streamDownload(function () use ($pdfBinary) {
            echo $pdfBinary;
        }, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Same table/letterhead HTML as a .doc when PDF (Dompdf/GD) is not available.
     */
    private static function streamPdfFallbackDoc(string $pdfFilename, string $html): StreamedResponse
    {
        $docFilename = preg_replace('/\.pdf$/i', '.doc', $pdfFilename);
        if ($docFilename === $pdfFilename) {
            $docFilename = $pdfFilename.'.doc';
        }

        return response()->streamDownload(function () use ($html) {
            echo $html;
        }, $docFilename, [
            'Content-Type' => 'application/msword; charset=UTF-8',
        ]);
    }

    /**
     * Simple Word export via HTML (.doc). Opens in Word and LibreOffice.
     *
     * @param  list<string>  $headers
     * @param  Closure(): iterable<array<int, scalar|null>>  $rows
     * @param  array<string,mixed>  $options
     */
    private static function streamWordHtml(string $filename, array $headers, Closure $rows, array $options = []): StreamedResponse
    {
        $html = self::htmlTable($headers, $rows, array_merge($options, ['__column_count' => count($headers)]));

        return response()->streamDownload(function () use ($html) {
            echo $html;
        }, $filename, [
            'Content-Type' => 'application/msword; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @param  Closure(): iterable<array<int, scalar|null>>  $rows
     * @param  array<string,mixed>  $options
     */
    private static function streamSpreadsheetMl(string $filename, array $headers, Closure $rows, array $options = []): StreamedResponse
    {
        $esc = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $cell = static function (mixed $value, string $style = '') use ($esc): string {
            $styleAttr = $style !== '' ? ' ss:StyleID="'.$style.'"' : '';
            $raw = trim((string) ($value ?? ''));
            if ($style === '' && $raw !== '' && preg_match('/^-?\d+(\.\d+)?$/', $raw) === 1) {
                return '<Cell'.$styleAttr.'><Data ss:Type="Number">'.$esc($raw).'</Data></Cell>';
            }

            return '<Cell'.$styleAttr.'><Data ss:Type="String">'.$esc($raw).'</Data></Cell>';
        };
        $span = max(0, count($headers) - 1);
        $banner = static function (string $text, string $style) use ($esc, $span): string {
            return '<Row><Cell ss:MergeAcross="'.$span.'" ss:StyleID="'.$style.'"><Data ss:Type="String">'.$esc($text).'</Data></Cell></Row>';
        };

        $agentUserId = isset($options['agent_user_id']) && (int) $options['agent_user_id'] > 0
            ? (int) $options['agent_user_id']
            : PropertyWorkspaceBranding::resolveViewerAgentUserId();
        $doc = PropertyWorkspaceBranding::documentSnapshot($agentUserId);
        $brandName = self::brandName($doc);
        $title = trim((string) ($options['title'] ?? 'Report'));
        $subtitle = trim((string) ($options['subtitle'] ?? ''));
        $contact = trim((string) ($doc['contact_line'] ?? '')) ?: implode(' · ', array_values(array_filter([
            trim((string) ($doc['contact_phone'] ?? '')),
            trim((string) ($doc['contact_email_primary'] ?? '')),
            trim((string) ($doc['contact_address'] ?? '')),
        ])));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $xml .= '<Styles>'
            .'<Style ss:ID="brand"><Font ss:Bold="1" ss:Size="16" ss:Color="#0F766E"/></Style>'
            .'<Style ss:ID="title"><Font ss:Bold="1" ss:Size="13"/></Style>'
            .'<Style ss:ID="meta"><Font ss:Size="10" ss:Color="#444444"/></Style>'
            .'<Style ss:ID="head"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0F766E" ss:Pattern="Solid"/></Style>'
            .'</Styles>';
        $xml .= '<Worksheet ss:Name="Export"><Table>';
        $xml .= $banner($brandName, 'brand');
        if ($contact !== '') {
            $xml .= $banner($contact, 'meta');
        }
        $xml .= $banner($title, 'title');
        if ($subtitle !== '') {
            $xml .= $banner($subtitle, 'meta');
        }
        $xml .= $banner('Generated '.now()->format('d M Y, h:i A'), 'meta');
        $xml .= '<Row></Row>';
        $xml .= '<Row>'.implode('', array_map(fn ($header) => $cell($header, 'head'), $headers)).'</Row>';
        $numericColumns = self::numericColumnIndexes($headers);
        foreach ($rows() as $row) {
            $row = self::normalizeNumericCells((array) $row, $numericColumns);
            $xml .= '<Row>';
            foreach ($row as $value) {
                $xml .= $cell($value);
            }
            $xml .= '</Row>';
        }
        $xml .= '</Table></Worksheet></Workbook>';

        return response()->streamDownload(function () use ($xml) {
            echo $xml;
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /** @param list<string> $headers */
    private static function streamXlsx(string $filename, array $headers, Closure $rows, array $options = []): StreamedResponse
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('XLSX export requires the PHP zip extension.');
        }

        $agentUserId = isset($options['agent_user_id']) && (int) $options['agent_user_id'] > 0
            ? (int) $options['agent_user_id']
            : PropertyWorkspaceBranding::resolveViewerAgentUserId();
        $doc = PropertyWorkspaceBranding::documentSnapshot($agentUserId);
        $tmp = tempnam(sys_get_temp_dir(), 'pm-xlsx-');
        $sheetPath = tempnam(sys_get_temp_dir(), 'pm-sheet-');
        if ($tmp === false || $sheetPath === false) {
            abort(500, 'Could not prepare spreadsheet export.');
        }

        $sheet = fopen($sheetPath, 'wb');
        if ($sheet === false) {
            @unlink($tmp);
            @unlink($sheetPath);
            abort(500, 'Could not prepare spreadsheet export.');
        }
        $esc = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $columnName = static function (int $index): string {
            $name = '';
            while ($index > 0) {
                $index--;
                $name = chr(65 + ($index % 26)).$name;
                $index = intdiv($index, 26);
            }
            return $name;
        };
        $numericColumns = self::numericColumnIndexes($headers);
        $writeRow = static function (array $values, int $rowNumber, bool $bold = false, array $typedNumericColumns = []) use ($sheet, $esc, $columnName): void {
            fwrite($sheet, '<row r="'.$rowNumber.'">');
            foreach (array_values($values) as $index => $value) {
                $cellRef = $columnName($index + 1).$rowNumber;
                $raw = trim((string) ($value ?? ''));
                $style = $bold ? ' s="1"' : '';
                $numeric = in_array($index, $typedNumericColumns, true) ? (string) (self::normalizeNumericCells([$index => $raw], [$index])[$index] ?? $raw) : $raw;
                if (! $bold && in_array($index, $typedNumericColumns, true) && $numeric !== '' && preg_match('/^-?\d+(\.\d+)?$/', $numeric) === 1) {
                    fwrite($sheet, '<c r="'.$cellRef.'"'.$style.'><v>'.$esc($numeric).'</v></c>');
                } else {
                    fwrite($sheet, '<c r="'.$cellRef.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$esc($raw).'</t></is></c>');
                }
            }
            fwrite($sheet, '</row>');
        };

        fwrite($sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');
        $writeRow([$doc['company_name'] ?? config('app.name'), $doc['contact_line'] ?? ''], 1, true);
        $writeRow([trim((string) ($options['title'] ?? Str::headline(pathinfo($filename, PATHINFO_FILENAME))))], 2, true);
        $writeRow(['Generated '.now()->format('Y-m-d H:i:s')], 3);
        $writeRow($headers, 4, true);
        $line = 5;
        foreach ($rows() as $row) {
            $writeRow((array) $row, $line++, false, $numericColumns);
        }
        fwrite($sheet, '</sheetData><autoFilter ref="A4:'.$columnName(max(1, count($headers))).max(4, $line - 1).'"/></worksheet>');
        fclose($sheet);

        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            @unlink($sheetPath);
            abort(500, 'Could not build spreadsheet export.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0" fillId="0" borderId="0" xfId="0"/><xf fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');
        $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
        $zip->close();

        return response()->streamDownload(static function () use ($tmp, $sheetPath): void {
            readfile($tmp);
            @unlink($tmp);
            @unlink($sheetPath);
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private static function withDocumentContext(string $filenameBase, array $options): array
    {
        $options['filename_base'] = $filenameBase;
        if (trim((string) ($options['title'] ?? '')) === '') {
            $base = (string) preg_replace('/-\d{8}(?:[_-]?\d{4,6})?$/', '', $filenameBase);
            $options['title'] = Str::headline(str_replace(['-', '_'], ' ', $base));
        }

        $filterNote = self::activeFilterNote();
        $subtitle = trim((string) ($options['subtitle'] ?? ''));
        if ($filterNote !== '') {
            $options['subtitle'] = ($subtitle !== '' ? $subtitle.' · ' : '').'Filtered · '.$filterNote;
        } elseif ($subtitle === '') {
            $options['subtitle'] = 'All records — no list filters applied';
        }

        return $options;
    }

    public static function activeFilterNote(): string
    {
        if (! app()->bound('request')) {
            return '';
        }

        $ignore = ['export', 'format', 'page', 'per_page', 'sort', 'dir', 'export_scope', '_token', 'print'];
        $parts = [];
        foreach (request()->query() as $key => $value) {
            if (in_array((string) $key, $ignore, true)) {
                continue;
            }
            if (is_array($value)) {
                $value = implode(', ', array_filter(array_map(static fn ($item) => trim((string) $item), $value)));
            }
            $value = trim((string) $value);
            if ($value === '' || in_array(strtolower($value), ['0', 'all', 'any'], true)) {
                continue;
            }
            $parts[] = Str::headline(str_replace('_', ' ', (string) $key)).': '.str_replace('_', ' ', $value);
            if (count($parts) >= 8) {
                break;
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private static function brandName(array $doc): string
    {
        $brandName = trim((string) ($doc['company_name'] ?? ''));
        if ($brandName === '' || strtolower($brandName) === 'laravel' || strtolower($brandName) === 'property manager') {
            $appName = trim((string) config('app.name', 'Property Management System'));
            if ($appName !== '' && strtolower($appName) !== 'laravel') {
                return $appName;
            }
            if ($brandName === '' || strtolower($brandName) === 'laravel') {
                return 'Property Management System';
            }
        }

        return $brandName;
    }

    /**
     * @param  list<string>  $headers
     * @param  Closure(): iterable<array<int, scalar|null>>  $rows
     * @param  array<string,mixed>  $options
     */
    private static function htmlTable(array $headers, Closure $rows, array $options = []): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $columnCount = max(1, (int) ($options['__column_count'] ?? count($headers)));
        $isCompact = $columnCount >= 8;
        $isVeryWide = $columnCount >= 12;

        $agentUserId = isset($options['agent_user_id']) && (int) $options['agent_user_id'] > 0
            ? (int) $options['agent_user_id']
            : PropertyWorkspaceBranding::resolveViewerAgentUserId();
        $doc = PropertyWorkspaceBranding::documentSnapshot($agentUserId);
        $brandName = self::brandName($doc);
        $brandTagline = trim((string) ($doc['company_tagline'] ?? ''));
        $omitImages = (bool) ($options['omit_images'] ?? false);
        $logoSrc = '';
        $stampSrc = '';
        if (! $omitImages) {
            $candidate = (string) (($doc['logo_embed'] ?? '') ?: PropertyWorkspaceBranding::embeddableLogoSrc($doc, $agentUserId));
            if (str_starts_with($candidate, 'data:image/')) {
                $logoSrc = $candidate;
            }
            $candidateStamp = trim((string) ($doc['official_stamp_embed'] ?? ''));
            if (str_starts_with($candidateStamp, 'data:image/')) {
                $stampSrc = $candidateStamp;
            }
        }
        $contactLine = trim((string) ($doc['contact_line'] ?? ''));
        $contactParts = $contactLine !== '' ? [$contactLine] : array_values(array_filter([
            trim((string) ($doc['contact_phone'] ?? '')),
            trim((string) ($doc['contact_email_primary'] ?? '')),
            trim((string) ($doc['contact_address'] ?? '')),
            trim((string) ($doc['contact_reg_no'] ?? '')) !== '' ? 'Reg: '.trim((string) $doc['contact_reg_no']) : '',
        ], static fn ($v) => $v !== ''));
        $accent = trim((string) ($doc['colour'] ?? '#0f766e')) ?: '#0f766e';
        $generatedAt = now()->format('d M Y, h:i A');
        $copyright = 'Copyright © '.now()->format('Y').' '.$brandName.'. All rights reserved.';
        $reportTitle = trim((string) ($options['title'] ?? Str::headline(str_replace('-', ' ', pathinfo((string) ($options['filename_base'] ?? ''), PATHINFO_FILENAME)))));
        if ($reportTitle === '') {
            $reportTitle = 'Report';
        }
        $reportSubtitle = trim((string) ($options['subtitle'] ?? ''));
        $summary = is_array($options['summary'] ?? null) ? $options['summary'] : [];
        $th = implode('', array_map(fn ($h) => '<th>'.$esc($h).'</th>', $headers));

        $rowHtml = [];
        foreach ($rows() as $row) {
            $tds = '';
            foreach ($row as $cell) {
                $tds .= '<td>'.$esc($cell).'</td>';
            }
            $rowHtml[] = '<tr>'.$tds.'</tr>';
        }
        $trs = implode('', $rowHtml);
        $isLarge = count($rowHtml) > 400;

        $summaryHtml = '';
        if ($summary !== []) {
            $summaryRows = '';
            foreach ($summary as $label => $value) {
                $summaryRows .= '<tr><th>'.$esc($label).'</th><td>'.$esc($value).'</td></tr>';
            }
            $summaryHtml = '<div class="summary-wrap"><table class="summary-table">'.$summaryRows.'</table></div>';
        }

        $bodyClass = trim(($isCompact ? 'compact ' : '').($isVeryWide ? 'very-wide' : ''));

        return '<!doctype html><html><head><meta charset="utf-8"><style>
            @page{margin:14px 16px 30px 16px;}
            body{font-family:DejaVu Sans, Arial, sans-serif;font-size:12px;color:#111;margin:0;}
            .report-shell{padding-bottom:22px;}
            .letterhead{border-bottom:3px solid '.$esc($accent).';padding-bottom:8px;margin-bottom:12px;}
            .brand{display:table;width:100%;}
            .brand-logo,.brand-copy{display:table-cell;vertical-align:top;}
            .brand-logo{width:98px;}
            .brand-logo img{max-width:86px;max-height:86px;display:block;}
            .brand-name{font-size:16px;font-weight:700;line-height:1.25;color:'.$esc($accent).';}
            .brand-tagline{font-size:11px;color:#333;margin-top:2px;}
            .brand-contact{font-size:10px;color:#333;margin-top:4px;line-height:1.5;}
            .report-title{font-size:15px;font-weight:700;margin:8px 0 2px;}
            .report-subtitle{font-size:11px;color:#444;margin-bottom:8px;}
            .meta{font-size:10px;color:#555;margin:6px 0 10px;}
            table{width:100%;border-collapse:collapse;'.($isLarge ? '' : 'table-layout:fixed;').'}
            th,td{border:1px solid #ddd;padding:6px;vertical-align:top;word-break:break-word;}
            th{background:'.$esc($accent).';color:#fff;text-align:left;font-weight:700;font-size:10px;text-transform:uppercase;letter-spacing:.02em;}
            '.($isLarge ? '' : 'tr:nth-child(even) td{background:#f8fafc;}').'
            .summary-wrap{margin-top:12px;display:flex;justify-content:flex-end;}
            .summary-table{width:48%;border-collapse:collapse;}
            .summary-table th,.summary-table td{border:1px solid #ddd;padding:6px;font-size:11px;}
            .summary-table th{background:#fafafa;width:55%;text-align:left;}
            .footer{left:16px;right:16px;bottom:8px;padding-top:6px;border-top:1px solid #ddd;font-size:10px;color:#555;text-align:center;}
            '.($isLarge ? '.footer{margin-top:12px;}' : '.footer{position:fixed;}').'
            body.compact{font-size:10px;}
            body.compact .report-title{font-size:13px;}
            body.compact th,body.compact td{padding:4px;font-size:9px;}
            body.compact .brand-contact{font-size:9px;}
            body.very-wide th,body.very-wide td{padding:3px;font-size:8px;}
        </style></head>'.
            '<body class="'.$esc($bodyClass).'">'.
            '<div class="report-shell">'.
            '<div class="letterhead"><div class="brand">'.
                '<div class="brand-logo">'.($logoSrc !== '' ? '<img src="'.$esc($logoSrc).'" alt="" />' : '').'</div>'.
                '<div class="brand-copy">'.
                    '<div class="brand-name">'.$esc($brandName).'</div>'.
                    ($brandTagline !== '' ? '<div class="brand-tagline">'.$esc($brandTagline).'</div>' : '').
                    ($contactParts !== [] ? '<div class="brand-contact">'.implode('<br>', array_map($esc, $contactParts)).'</div>' : '').
                '</div>'.
            '</div></div>'.
            '<div class="report-title">'.$esc($reportTitle).'</div>'.
            ($reportSubtitle !== '' ? '<div class="report-subtitle">'.$esc($reportSubtitle).'</div>' : '').
            '<div class="meta">Generated on '.$esc($generatedAt).'</div>'.
            '<table><thead><tr>'.$th.'</tr></thead><tbody>'.$trs.'</tbody></table>'.
            $summaryHtml.
            '</div>'.
            '<div class="footer">'.($stampSrc !== '' ? '<img src="'.$esc($stampSrc).'" alt="" style="max-height:36px;max-width:100px;vertical-align:middle;margin-right:8px">' : '').$esc(trim((string) ($doc['footer_note'] ?? '')) ?: $copyright).'</div>'.
            '</body></html>';
    }

    /**
     * @param  array<string,mixed>  $options
     * @return array{0:string,1:string}
     */
    private static function resolvePdfLayout(int $columnCount, array $options): array
    {
        $paper = strtolower(trim((string) ($options['pdf_paper'] ?? '')));
        $orientation = strtolower(trim((string) ($options['pdf_orientation'] ?? '')));

        if ($paper === '' || ! in_array($paper, ['a4', 'a3', 'legal', 'letter'], true)) {
            $paper = $columnCount >= 12 ? 'a3' : 'a4';
        }
        if ($orientation === '' || ! in_array($orientation, ['portrait', 'landscape'], true)) {
            $orientation = $columnCount >= 8 ? 'landscape' : 'portrait';
        }

        return [strtoupper($paper), $orientation];
    }

    private static function resolveLogoSrc(string $logo): string
    {
        $logo = trim($logo);
        if ($logo === '') {
            return '';
        }

        if (str_starts_with($logo, 'data:image/')) {
            return $logo;
        }

        if (preg_match('/^https?:\/\//i', $logo) === 1) {
            return $logo;
        }

        $candidate = $logo;
        if (str_starts_with($candidate, '/')) {
            $candidate = ltrim($candidate, '/');
        }
        $publicPath = public_path($candidate);
        if (is_file($publicPath)) {
            $mime = mime_content_type($publicPath) ?: 'image/png';
            $content = @file_get_contents($publicPath);
            if ($content !== false) {
                return 'data:'.$mime.';base64,'.base64_encode($content);
            }
        }

        return $logo;
    }
}

