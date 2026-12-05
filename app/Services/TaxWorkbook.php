<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Writes the monthly tax filing as an Excel workbook (Sale, Purchase, WHT, Fringe Benefit, TOS, VAT, Summary).
 * Inputs are written as values; totals, KHR conversions, VAT boxes and the Summary are live Excel formulas,
 * so the accountant can still adjust any row and everything recalculates.
 */
class TaxWorkbook
{
    private const FONT = 'Khmer OS System';
    private const NUM  = '#,##0.00;[Red]-#,##0.00;"-"';
    private const INT  = '#,##0;[Red]-#,##0;"-"';

    private array $r;
    private array $refs = [];   // cell addresses shared between sheets

    public function __construct(private array $report)
    {
        $this->r = $report;
    }

    public function save(string $path): void
    {
        $wb = new Spreadsheet();
        $wb->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(10);
        $wb->removeSheetByIndex(0);

        $this->saleSheet($wb);
        $this->purchaseSheet($wb);
        $this->whtSheet($wb);
        $this->fringeSheet($wb);
        $this->tosSheet($wb);
        $this->vatSheet($wb);
        $this->summarySheet($wb);

        $wb->setActiveSheetIndexByName('Summary');
        (new Xlsx($wb))->save($path);
    }

    // ------------------------------------------------------------------ helpers

    private function newSheet(Spreadsheet $wb, string $title): Worksheet
    {
        $ws = $wb->createSheet();
        $ws->setTitle($title);
        $ws->setShowGridlines(false);
        $ws->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageSetup()->setPaperSize(9);
        $ws->getPageSetup()->setFitToPage(true);

        return $ws;
    }

    private function header(Worksheet $ws, string $titleKm, string $titleEn, string $lastCol): void
    {
        $t = config('invoice.tax');
        $ws->setCellValue('A1', $titleKm)->setCellValue('A2', $titleEn);
        $ws->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A3', 'នាមករណ៍សហគ្រាស: ' . $t['company_km']);
        $ws->setCellValue('A4', 'Company name: ' . $t['company_en']);
        $ws->setCellValue('A5', 'អាសយដ្ឋាន៖ ' . $t['address_km']);
        $ws->setCellValue('A6', 'Address: ' . $t['address_en']);
        $ws->setCellValue('A7', 'សកម្មភាពអាជីវកម្ម៖ ' . $t['activity_km'] . ' · Business activity: ' . $t['activity_en']);
        $ws->setCellValue('A8', 'VAT TIN: ' . $t['tin']);
        $ws->setCellValue('A9', 'ខែ/Period: ' . \Carbon\Carbon::createFromFormat('Y-m', $this->r['month'])->format('F Y'));
        $ws->getStyle('A3:A9')->getFont()->setBold(true);
    }

    private function head(Worksheet $ws, string $range): void
    {
        $s = $ws->getStyle($range);
        $s->getFont()->setBold(true);
        $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');
        $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $s->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    private function box(Worksheet $ws, string $range, bool $bold = false): void
    {
        $s = $ws->getStyle($range);
        $s->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($bold) {
            $s->getFont()->setBold(true);
            $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
        }
    }

    private function widths(Worksheet $ws, array $w): void
    {
        foreach ($w as $col => $width) {
            $ws->getColumnDimension($col)->setWidth($width);
        }
    }

    private function fmt(Worksheet $ws, string $range, string $f = self::NUM): void
    {
        $ws->getStyle($range)->getNumberFormat()->setFormatCode($f);
    }

    // --------------------------------------------------------------------- Sale

    private function saleSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'Sale');
        $this->header($ws, 'កំណត់ត្រាលក់', 'Sale Record', 'R');
        $rate = $this->r['rate'];

        $ws->setCellValue('N10', 'Exchange rate / អត្រាប្តូរប្រាក់')->setCellValue('O10', $rate);
        $ws->getStyle('N10:O10')->getFont()->setBold(true);
        $this->refs['rate'] = "Sale!\$O\$10";

        $h1 = 12; $h2 = 13; $first = 14;
        $heads = [
            'A' => 'កាលបរិច្ឆេទ Date', 'B' => 'លេខវិក្កយបត្រ Invoice No.', 'C' => 'អតិថិជន Customer', 'D' => 'VAT TIN',
            'E' => 'ការបរិយាយ Description', 'F' => 'Remark',
            'G' => 'Type',
            'H' => 'មិនជាប់អាករ Non-taxable', 'I' => 'នាំចេញ 0% Export', 'J' => 'លក់ឱ្យបុគ្គលជាប់អាករ Taxable (ex VAT)', 'K' => 'VAT 10%',
            'L' => 'ចំណូលបង្គរ Accrued income', 'M' => 'លក់ឱ្យអ្នកប្រើប្រាស់ Consumer (ex VAT)', 'N' => 'VAT 10%', 'O' => 'សរុប Total US$', 'P' => 'សរុប Total KHR',
        ];
        foreach ($heads as $c => $t) { $ws->setCellValue("{$c}{$h1}", $t); }
        $ws->mergeCells("A{$h1}:A{$h2}");
        $this->head($ws, "A{$h1}:P{$h1}");
        $ws->getRowDimension($h1)->setRowHeight(48);

        $row = $first;
        foreach ($this->r['sales']['rows'] as $x) {
            $ws->setCellValue("A{$row}", $x['date']->format('d/m/Y'));
            $ws->setCellValue("B{$row}", $x['number']);
            $ws->setCellValue("C{$row}", $x['client']);
            $ws->setCellValue("D{$row}", $x['tin']);
            $ws->setCellValue("E{$row}", $x['description']);
            $ws->setCellValue("F{$row}", $x['remark']);
            $ws->setCellValue("G{$row}", $x['type']);
            foreach (['H', 'I', 'J', 'K', 'L', 'M', 'N'] as $c) { $ws->setCellValue("{$c}{$row}", $x[$c]); }
            $ws->setCellValue("O{$row}", "=ROUND(SUM(H{$row}:N{$row}),2)");
            $ws->setCellValue("P{$row}", "=O{$row}*\$O\$10");
            $row++;
        }
        $last = max($row - 1, $first);
        if ($row === $first) { $row = $first + 1; }   // keep one empty row so the SUM range is valid

        $tUsd = $row;       // totals US$
        $tKhr = $row + 1;   // totals KHR
        $ws->setCellValue("A{$tUsd}", 'សរុប Total (US$)');
        $ws->setCellValue("A{$tKhr}", 'សរុបជារៀល Total (KHR)');
        foreach (['H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $c) {
            $ws->setCellValue("{$c}{$tUsd}", "=ROUND(SUM({$c}{$first}:{$c}{$last}),2)");
        }
        $ws->setCellValue("P{$tUsd}", "=SUM(P{$first}:P{$last})");
        foreach (['H', 'I', 'J', 'L', 'M'] as $c) {
            $ws->setCellValue("{$c}{$tKhr}", "=ROUND({$c}{$tUsd}*\$O\$10,0)");
        }
        $ws->setCellValue("K{$tKhr}", "=ROUND(J{$tKhr}*" . config('invoice.vat_rate') . ",0)");
        $ws->setCellValue("N{$tKhr}", "=ROUND(M{$tKhr}*" . config('invoice.vat_rate') . ",0)");
        $ws->setCellValue("O{$tKhr}", "=ROUND(SUM(H{$tKhr}:N{$tKhr}),0)");

        $this->fmt($ws, "H{$first}:P{$tUsd}");
        $this->fmt($ws, "H{$tKhr}:P{$tKhr}", self::INT);
        $this->fmt($ws, "P{$first}:P{$last}", self::INT);
        $this->fmt($ws, "P{$tUsd}", self::INT);
        $this->box($ws, "A{$first}:P{$last}");
        $this->box($ws, "A{$tUsd}:P{$tKhr}", true);

        // Prepayment of profit tax (PPT 1%)
        $p = $tKhr + 3;
        $ws->setCellValue("K{$p}", 'Prepayment of Profit Tax (PPT)')->getStyle("K{$p}")->getFont()->setBold(true);
        $ws->setCellValue('N' . ($p + 1), 'USD')->setCellValue('O' . ($p + 1), 'Riel');
        $this->head($ws, 'N' . ($p + 1) . ':O' . ($p + 1));
        $acc = "SUMIF(G{$first}:G{$last},\"accrual\",O{$first}:O{$last})";
        $ws->setCellValue('K' . ($p + 2), 'Turnover inclusive VAT (excl. accrual JE)');
        $ws->setCellValue('N' . ($p + 2), "=O{$tUsd}-{$acc}");
        $ws->setCellValue('O' . ($p + 2), "=O{$tKhr}-ROUND({$acc}*\$O\$10,0)");
        $ws->setCellValue('K' . ($p + 3), 'Value Added Tax');
        $ws->setCellValue('N' . ($p + 3), "=K{$tUsd}+N{$tUsd}");
        $ws->setCellValue('O' . ($p + 3), "=K{$tKhr}+N{$tKhr}");
        $ws->setCellValue('K' . ($p + 4), 'Turnover exclusive VAT');
        $ws->setCellValue('N' . ($p + 4), '=N' . ($p + 2) . '-N' . ($p + 3));
        $ws->setCellValue('O' . ($p + 4), '=O' . ($p + 2) . '-O' . ($p + 3));
        $ws->setCellValue('K' . ($p + 5), 'Tax Rate');
        $ws->setCellValue('N' . ($p + 5), 0.01)->setCellValue('O' . ($p + 5), 0.01);
        $ws->setCellValue('K' . ($p + 6), 'Prepayment of Profit Tax');
        $ws->setCellValue('N' . ($p + 6), '=ROUND(N' . ($p + 4) . '*N' . ($p + 5) . ',2)');
        $ws->setCellValue('O' . ($p + 6), '=O' . ($p + 4) . '*O' . ($p + 5));
        $this->fmt($ws, 'N' . ($p + 2) . ':N' . ($p + 4));
        $this->fmt($ws, 'O' . ($p + 2) . ':O' . ($p + 4), self::INT);
        $this->fmt($ws, 'N' . ($p + 5) . ':O' . ($p + 5), '0%');
        $this->fmt($ws, 'N' . ($p + 6));
        $this->fmt($ws, 'O' . ($p + 6), '#,##0.0');
        $this->box($ws, 'K' . ($p + 2) . ':O' . ($p + 6));
        $ws->getStyle('K' . ($p + 6) . ':O' . ($p + 6))->getFont()->setBold(true);

        $this->refs += [
            'sale_H_khr' => "Sale!H{$tKhr}", 'sale_I_khr' => "Sale!I{$tKhr}", 'sale_J_khr' => "Sale!J{$tKhr}",
            'sale_K_khr' => "Sale!K{$tKhr}", 'sale_L_khr' => "Sale!L{$tKhr}", 'sale_M_khr' => "Sale!M{$tKhr}",
            'sale_N_khr' => "Sale!N{$tKhr}", 'ppt_usd' => 'Sale!N' . ($p + 6), 'ppt_khr' => 'Sale!O' . ($p + 6),
        ];

        $this->widths($ws, ['A' => 12, 'B' => 17, 'C' => 30, 'D' => 17, 'E' => 38, 'F' => 16, 'G' => 11,
            'H' => 13, 'I' => 11, 'J' => 16, 'K' => 12, 'L' => 12, 'M' => 16, 'N' => 12, 'O' => 14, 'P' => 16]);
        $ws->freezePane("A{$first}");
    }

    // ----------------------------------------------------------------- Purchase

    private function purchaseSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'Purchase');
        $this->header($ws, 'កំណត់ត្រាទិញ', 'Purchase Record', 'R');
        $ws->setCellValue('N10', 'Exchange rate / អត្រាប្តូរប្រាក់')->setCellValue('O10', $this->r['rate']);
        $ws->getStyle('N10:O10')->getFont()->setBold(true);

        $h = 12; $first = 13;
        $heads = [
            'A' => 'កាលបរិច្ឆេទ Date', 'B' => 'លេខវិក្កយបត្រ Invoice No.', 'C' => 'អ្នកផ្គត់ផ្គង់ Supplier', 'D' => 'VAT TIN',
            'E' => 'ការបរិយាយ Description', 'F' => 'Type',
            'G' => 'បុគ្គលជាប់អាករ គ្មានឥណទាន Non-creditable', 'H' => 'បុគ្គលមិនជាប់អាករ Non-taxable person',
            'I' => 'សេវាអេឡិចត្រូនិច E-commerce value', 'J' => 'VAT 10%', 'K' => 'នាំចូល Import value', 'L' => 'VAT នាំចូល Import VAT',
            'M' => 'ទិញក្នុងស្រុក Local value (ex VAT)', 'N' => 'VAT 10%', 'O' => 'សរុប Total US$', 'P' => 'WHT', 'Q' => 'សរុប Total KHR',
        ];
        foreach ($heads as $c => $t) { $ws->setCellValue("{$c}{$h}", $t); }
        $this->head($ws, "A{$h}:Q{$h}");
        $ws->getRowDimension($h)->setRowHeight(58);

        $row = $first;
        foreach ($this->r['purchase']['rows'] as $x) {
            $ws->setCellValue("A{$row}", $x['date']->format('d/m/Y'));
            $ws->setCellValue("B{$row}", $x['number']);
            $ws->setCellValue("C{$row}", $x['supplier']);
            $ws->setCellValue("D{$row}", $x['tin']);
            $ws->setCellValue("E{$row}", $x['description']);
            $ws->setCellValue("F{$row}", $x['type']);
            foreach (['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $c) { $ws->setCellValue("{$c}{$row}", $x[$c]); }
            // E-commerce VAT (J) is self-assessed and not paid to the supplier, so it is not part of the total paid
            $ws->setCellValue("O{$row}", "=ROUND(SUM(G{$row}:N{$row}),2)-J{$row}");
            $ws->setCellValue("P{$row}", $x['wht']);
            $ws->setCellValue("Q{$row}", "=O{$row}*\$O\$10");
            $row++;
        }
        $last = max($row - 1, $first);
        if ($row === $first) { $row = $first + 1; }

        $tUsd = $row; $tKhr = $row + 1;
        $ws->setCellValue("A{$tUsd}", 'សរុប Total (US$)');
        $ws->setCellValue("A{$tKhr}", 'សរុបជារៀល Total (KHR)');
        foreach (['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $c) {
            $ws->setCellValue("{$c}{$tUsd}", "=ROUND(SUM({$c}{$first}:{$c}{$last}),2)");
        }
        $ws->setCellValue("Q{$tUsd}", "=SUM(Q{$first}:Q{$last})");
        foreach (['G', 'H', 'I', 'K', 'L', 'M', 'O'] as $c) {
            $ws->setCellValue("{$c}{$tKhr}", "=ROUND({$c}{$tUsd}*\$O\$10,0)");
        }
        $ws->setCellValue("J{$tKhr}", "=ROUND(I{$tKhr}*" . config('invoice.vat_rate') . ",0)");
        $ws->setCellValue("N{$tKhr}", "=ROUND(M{$tKhr}*" . config('invoice.vat_rate') . ",0)");

        $this->fmt($ws, "G{$first}:O{$tUsd}");
        $this->fmt($ws, "Q{$first}:Q{$tUsd}", self::INT);
        $this->fmt($ws, "G{$tKhr}:O{$tKhr}", self::INT);
        $this->box($ws, "A{$first}:Q{$last}");
        $this->box($ws, "A{$tUsd}:Q{$tKhr}", true);

        foreach (['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $c) { $this->refs["pur_{$c}_khr"] = "Purchase!{$c}{$tKhr}"; }

        $this->widths($ws, ['A' => 12, 'B' => 20, 'C' => 30, 'D' => 17, 'E' => 36, 'F' => 13, 'G' => 15, 'H' => 15, 'I' => 15,
            'J' => 11, 'K' => 13, 'L' => 12, 'M' => 16, 'N' => 11, 'O' => 14, 'P' => 10, 'Q' => 16]);
        $ws->freezePane("A{$first}");
    }

    // ---------------------------------------------------------------------- WHT

    private function whtSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'WHT');
        $this->header($ws, 'តារាងលំអិតអំពីពន្ធកាត់ទុក', 'Withholding Tax Details', 'M');
        $ws->setCellValue('K10', 'Exchange rate')->setCellValue('L10', $this->r['rate']);
        $ws->getStyle('K10:L10')->getFont()->setBold(true);

        $heads = ['A' => 'No', 'B' => 'ឈ្មោះអ្នកទទួលប្រាក់ Name of recipient', 'E' => 'កម្មវត្ថុ Objective of payment', 'H' => 'Invoice / Payment note',
                  'I' => 'Amount before tax US$', 'J' => 'KHR', 'K' => 'Rate', 'L' => 'WHT US$', 'M' => 'WHT KHR'];

        $sections = [
            'rental'      => ['Office and Rental (Individual) · ជួលអគារ/ការិយាល័យ (បុគ្គល) 10%', 'Sub-total on rental'],
            'services'    => ['Other Local Services · សេវាក្នុងស្រុកផ្សេងៗ 15%', 'Sub-total on services'],
            'nonresident' => ['Non-resident services · សេវាអនិវាសនជន 14%', 'Sub-total non-resident'],
        ];

        $row = 12;
        $totals = [];
        foreach ($sections as $key => [$title, $label]) {
            $ws->setCellValue("A{$row}", $title)->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;
            foreach ($heads as $c => $t) { $ws->setCellValue("{$c}{$row}", $t); }
            $this->head($ws, "A{$row}:M{$row}");
            $ws->getRowDimension($row)->setRowHeight(32);
            $row++;

            $first = $row;
            $data = $this->r['wht'][$key]['rows'];
            $count = max(count($data), 1);
            for ($i = 0; $i < $count; $i++) {
                $x = $data[$i] ?? null;
                $ws->setCellValue("A{$row}", $x ? $i + 1 : null);
                $ws->setCellValue("B{$row}", $x['name'] ?? null);
                $ws->setCellValue("E{$row}", $x['objective'] ?? null);
                $ws->setCellValue("H{$row}", $x['invoice'] ?? null);
                $ws->setCellValue("I{$row}", $x['usd'] ?? 0);
                $ws->setCellValue("J{$row}", "=ROUND(I{$row}*\$L\$10,0)");
                $ws->setCellValue("K{$row}", $this->r['wht'][$key]['rate']);
                $ws->setCellValue("L{$row}", "=ROUND(I{$row}*K{$row},2)");
                $ws->setCellValue("M{$row}", "=ROUND(J{$row}*K{$row},0)");
                $row++;
            }
            $last = $row - 1;
            $rate = $this->r['wht'][$key]['rate'];
            $ws->setCellValue("A{$row}", $label);
            $ws->setCellValue("I{$row}", "=ROUND(SUM(I{$first}:I{$last}),2)");
            $ws->setCellValue("J{$row}", "=ROUND(SUM(J{$first}:J{$last}),0)");
            $ws->setCellValue("K{$row}", $rate);
            $ws->setCellValue("L{$row}", "=ROUND(I{$row}*K{$row},2)");
            $ws->setCellValue("M{$row}", "=ROUND(J{$row}*K{$row},0)");
            $this->fmt($ws, "I{$first}:I{$row}");
            $this->fmt($ws, "J{$first}:J{$row}", self::INT);
            $this->fmt($ws, "K{$first}:K{$row}", '0%');
            $this->fmt($ws, "L{$first}:L{$row}");
            $this->fmt($ws, "M{$first}:M{$row}", self::INT);
            $this->box($ws, "A{$first}:M{$last}");
            $this->box($ws, "A{$row}:M{$row}", true);
            $totals[$key] = $row;
            $row += 3;
        }

        $ws->setCellValue("A{$row}", 'សរុបពន្ធកាត់ទុកត្រូវបង់ Total WHT payable')->getStyle("A{$row}")->getFont()->setBold(true);
        $ws->setCellValue("L{$row}", "=L{$totals['rental']}+L{$totals['services']}+L{$totals['nonresident']}");
        $ws->setCellValue("M{$row}", "=M{$totals['rental']}+M{$totals['services']}+M{$totals['nonresident']}");
        $this->fmt($ws, "L{$row}");
        $this->fmt($ws, "M{$row}", self::INT);
        $this->box($ws, "A{$row}:M{$row}", true);

        $this->refs['wht10'] = ['khr' => "WHT!M{$totals['rental']}", 'usd' => "WHT!L{$totals['rental']}"];
        $this->refs['wht15'] = ['khr' => "WHT!M{$totals['services']}", 'usd' => "WHT!L{$totals['services']}"];
        $this->refs['wht14'] = ['khr' => "WHT!M{$totals['nonresident']}", 'usd' => "WHT!L{$totals['nonresident']}"];

        $this->widths($ws, ['A' => 6, 'B' => 18, 'C' => 12, 'D' => 12, 'E' => 18, 'F' => 8, 'G' => 8, 'H' => 20, 'I' => 16, 'J' => 14, 'K' => 8, 'L' => 14, 'M' => 14]);
    }

    // ------------------------------------------------------------ Fringe benefit

    private function fringeSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'Fringe Benefit');
        $this->header($ws, 'ពន្ធលើអត្ថប្រយោជន៍បន្ថែម', 'Fringe Benefit Tax (20%)', 'I');
        $ws->setCellValue('G10', 'Payroll rate')->setCellValue('H10', $this->r['prate']);
        $ws->getStyle('G10:H10')->getFont()->setBold(true);

        $h = 12; $first = 13;
        foreach (['A' => 'No', 'B' => 'Employee', 'C' => 'Description', 'D' => 'Benefit US$', 'E' => 'Benefit KHR', 'F' => 'Taxable KHR', 'G' => 'Rate', 'H' => 'FBT KHR', 'I' => 'FBT US$'] as $c => $t) {
            $ws->setCellValue("{$c}{$h}", $t);
        }
        $this->head($ws, "A{$h}:I{$h}");

        $row = $first;
        $entries = array_values(array_filter($this->r['payroll']['rows'], fn ($x) => $x['fringe_usd'] > 0));
        $count = max(count($entries), 1);
        for ($i = 0; $i < $count; $i++) {
            $x = $entries[$i] ?? null;
            $ws->setCellValue("A{$row}", $x ? $i + 1 : null);
            $ws->setCellValue("B{$row}", $x['name'] ?? null);
            $ws->setCellValue("C{$row}", $x['fringe_desc'] ?? null);
            $ws->setCellValue("D{$row}", $x['fringe_usd'] ?? 0);
            $ws->setCellValue("E{$row}", "=D{$row}*\$H\$10");
            $ws->setCellValue("F{$row}", "=E{$row}");
            $ws->setCellValue("G{$row}", 0.2);
            $ws->setCellValue("H{$row}", "=F{$row}*G{$row}");
            $ws->setCellValue("I{$row}", "=H{$row}/\$H\$10");
            $row++;
        }
        $last = $row - 1;
        $ws->setCellValue("A{$row}", 'សរុប Total');
        foreach (['D', 'E', 'F', 'H', 'I'] as $c) { $ws->setCellValue("{$c}{$row}", "=SUM({$c}{$first}:{$c}{$last})"); }
        $this->fmt($ws, "D{$first}:D{$row}");
        $this->fmt($ws, "E{$first}:F{$row}", self::INT);
        $this->fmt($ws, "G{$first}:G{$row}", '0%');
        $this->fmt($ws, "H{$first}:H{$row}", self::INT);
        $this->fmt($ws, "I{$first}:I{$row}");
        $this->box($ws, "A{$first}:I{$last}");
        $this->box($ws, "A{$row}:I{$row}", true);

        $this->refs['fob'] = ['khr' => "'Fringe Benefit'!H{$row}", 'usd' => "'Fringe Benefit'!I{$row}"];
        $this->widths($ws, ['A' => 6, 'B' => 24, 'C' => 30, 'D' => 13, 'E' => 14, 'F' => 14, 'G' => 8, 'H' => 14, 'I' => 12]);
    }

    // ---------------------------------------------------------------------- TOS

    private function tosSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'TOS');
        $this->header($ws, 'ពន្ធលើប្រាក់បៀវត្ស', 'Tax on Salary (TOS)', 'R');
        $ws->setCellValue('Q10', 'Payroll rate')->setCellValue('R10', $this->r['prate']);
        $ws->getStyle('Q10:R10')->getFont()->setBold(true);
        $allow = (float) config('invoice.tax.dependant_allowance');

        $h = 12; $first = 13;
        $heads = ['A' => 'No', 'B' => 'Code', 'C' => 'Name of Employee', 'D' => 'Nationality', 'E' => 'Function', 'F' => 'Basic Salary US$',
            'G' => 'Deduction US$', 'H' => 'Net Salary US$', 'I' => 'Bonus US$', 'J' => 'Seniority US$', 'K' => 'Total Salary US$', 'L' => 'Total Salary KHR',
            'M' => 'Spouse', 'N' => 'Children', 'O' => 'Allowance KHR', 'P' => 'Tax Base KHR', 'Q' => 'Tax Rate', 'R' => 'Tax KHR', 'S' => 'Tax US$'];
        foreach ($heads as $c => $t) { $ws->setCellValue("{$c}{$h}", $t); }
        $this->head($ws, "A{$h}:S{$h}");
        $ws->getRowDimension($h)->setRowHeight(36);

        $row = $first;
        $rows = $this->r['payroll']['rows'];
        $count = max(count($rows), 1);
        for ($i = 0; $i < $count; $i++) {
            $x = $rows[$i] ?? null;
            $ws->setCellValue("A{$row}", $x ? $i + 1 : null);
            $ws->setCellValue("B{$row}", $x['code'] ?? null);
            $ws->setCellValue("C{$row}", $x['name'] ?? null);
            $ws->setCellValue("D{$row}", $x['nationality'] ?? null);
            $ws->setCellValue("E{$row}", $x['position'] ?? null);
            $ws->setCellValue("F{$row}", $x['basic'] ?? 0);
            $ws->setCellValue("G{$row}", $x['deduction'] ?? 0);
            $ws->setCellValue("H{$row}", "=F{$row}-G{$row}");
            $ws->setCellValue("I{$row}", $x['bonus'] ?? 0);
            $ws->setCellValue("J{$row}", $x['seniority'] ?? 0);
            $ws->setCellValue("K{$row}", "=ROUND(H{$row}+I{$row}+J{$row},2)");
            $ws->setCellValue("L{$row}", "=ROUND(K{$row}*\$R\$10,0)");
            $ws->setCellValue("M{$row}", $x['spouse'] ?? 0);
            $ws->setCellValue("N{$row}", $x['children'] ?? 0);
            $ws->setCellValue("O{$row}", "=(M{$row}+N{$row})*{$allow}");
            $ws->setCellValue("P{$row}", "=L{$row}-O{$row}");
            $ws->setCellValue("Q{$row}", "=IF(P{$row}<1500000,0,IF(P{$row}<2000000,0.05,IF(P{$row}<8500000,0.1,IF(P{$row}<12500000,0.15,0.2))))");
            $ws->setCellValue("R{$row}", "=ROUND(IF(P{$row}<1500000,0,IF(P{$row}<2000000,P{$row}*Q{$row}-75000,IF(P{$row}<8500000,P{$row}*Q{$row}-175000,IF(P{$row}<12500000,P{$row}*Q{$row}-600000,P{$row}*Q{$row}-1225000)))),0)");
            $ws->setCellValue("S{$row}", "=ROUND(R{$row}/\$R\$10,2)");
            $row++;
        }
        $last = $row - 1;
        $ws->setCellValue("A{$row}", 'សរុប Total');
        foreach (['F', 'G', 'H', 'I', 'J', 'K'] as $c) { $ws->setCellValue("{$c}{$row}", "=ROUND(SUM({$c}{$first}:{$c}{$last}),2)"); }
        foreach (['L', 'P', 'R'] as $c) { $ws->setCellValue("{$c}{$row}", "=ROUND(SUM({$c}{$first}:{$c}{$last}),0)"); }
        foreach (['M', 'N', 'O'] as $c) { $ws->setCellValue("{$c}{$row}", "=SUM({$c}{$first}:{$c}{$last})"); }
        $ws->setCellValue("S{$row}", "=ROUND(SUM(S{$first}:S{$last}),2)");

        $this->fmt($ws, "F{$first}:K{$row}");
        $this->fmt($ws, "L{$first}:L{$row}", self::INT);
        $this->fmt($ws, "O{$first}:P{$row}", self::INT);
        $this->fmt($ws, "Q{$first}:Q{$row}", '0%');
        $this->fmt($ws, "R{$first}:R{$row}", self::INT);
        $this->fmt($ws, "S{$first}:S{$row}");
        $this->box($ws, "A{$first}:S{$last}");
        $this->box($ws, "A{$row}:S{$row}", true);
        $this->refs['tos'] = ['khr' => "TOS!R{$row}", 'usd' => "TOS!S{$row}"];
        $total = $row;

        // by tax bracket (feeds the filing form)
        $b = $row + 3;
        $ws->setCellValue("A{$b}", 'តារាងសង្ខេបតាមអត្រា · Summary by tax rate')->getStyle("A{$b}")->getFont()->setBold(true);
        $b++;
        foreach (['B' => 'Rate', 'C' => 'Employees', 'D' => 'Total salary KHR', 'E' => 'Spouse', 'F' => 'Children', 'G' => 'Allowance KHR', 'H' => 'Tax base KHR', 'I' => 'Tax KHR'] as $c => $t) {
            $ws->setCellValue("{$c}{$b}", $t);
        }
        $this->head($ws, "B{$b}:I{$b}");
        $b0 = $b + 1;
        foreach ([0, 0.05, 0.10, 0.15, 0.20] as $i => $rt) {
            $r = $b0 + $i;
            $rng = fn ($col) => "\${$col}\${$first}:\${$col}\${$last}";
            $ws->setCellValue("B{$r}", $rt);
            $ws->setCellValue("C{$r}", "=COUNTIF(" . $rng('Q') . ",B{$r})");
            $ws->setCellValue("D{$r}", "=ROUND(SUMIF(" . $rng('Q') . ",B{$r}," . $rng('L') . "),0)");
            $ws->setCellValue("E{$r}", "=SUMIF(" . $rng('Q') . ",B{$r}," . $rng('M') . ")");
            $ws->setCellValue("F{$r}", "=SUMIF(" . $rng('Q') . ",B{$r}," . $rng('N') . ")");
            $ws->setCellValue("G{$r}", "=(E{$r}+F{$r})*{$allow}");
            $ws->setCellValue("H{$r}", "=ROUND(D{$r}-G{$r},0)");
            $ws->setCellValue("I{$r}", "=SUMIF(" . $rng('Q') . ",B{$r}," . $rng('R') . ")");
        }
        $bt = $b0 + 5;
        $ws->setCellValue("B{$bt}", 'Total');
        foreach (['C', 'D', 'E', 'F', 'G', 'H', 'I'] as $c) { $ws->setCellValue("{$c}{$bt}", "=SUM({$c}{$b0}:{$c}" . ($bt - 1) . ")"); }
        $this->fmt($ws, "B{$b0}:B" . ($bt - 1), '0%');
        $this->fmt($ws, "D{$b0}:I{$bt}", self::INT);
        $this->box($ws, "B{$b0}:I" . ($bt - 1));
        $this->box($ws, "B{$bt}:I{$bt}", true);
        $ws->setCellValue("K{$bt}", 'Check vs total (should be 0)');
        $ws->setCellValue("N{$bt}", "=I{$bt}-R{$total}");

        $this->widths($ws, ['A' => 6, 'B' => 10, 'C' => 22, 'D' => 14, 'E' => 26, 'F' => 12, 'G' => 12, 'H' => 12, 'I' => 11, 'J' => 11,
            'K' => 13, 'L' => 14, 'M' => 8, 'N' => 9, 'O' => 13, 'P' => 14, 'Q' => 9, 'R' => 13, 'S' => 11]);
        $ws->freezePane("D{$first}");
    }

    // ---------------------------------------------------------------------- VAT

    private function vatSheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'VAT');
        $this->header($ws, 'ការប្រកាសអាករលើតម្លៃបន្ថែម (ទម្រង់ ២០០)', 'VAT Return (Form 200) — values in KHR', 'D');
        $rate = $this->refs['rate'];
        $ws->setCellValue('A10', 'Exchange rate')->setCellValue('B10', "={$rate}");
        $ws->getStyle('A10:B10')->getFont()->setBold(true);

        $ws->setCellValue('A12', 'Box')->setCellValue('B12', 'Description')->setCellValue('C12', 'Value (KHR)')->setCellValue('D12', 'VAT (KHR)');
        $this->head($ws, 'A12:D12');
        $p = (float) $this->r['period']->input_credit_prev;

        $lines = [
            13 => ['05', 'Credit carried forward from last month · ឥណទានយកពីខែមុន', null, $p],
            14 => ['06', 'Non-creditable purchases (non-taxable persons + non-creditable VAT)', "={$this->refs['pur_G_khr']}+{$this->refs['pur_H_khr']}", null],
            15 => ['07/08', 'Local purchases · value / input VAT', "={$this->refs['pur_M_khr']}", "={$this->refs['pur_N_khr']}"],
            16 => ['09/10', 'E-commerce services · value / self-assessed VAT', "={$this->refs['pur_I_khr']}", "={$this->refs['pur_J_khr']}"],
            17 => ['11/12', 'Imports · value / VAT', "={$this->refs['pur_K_khr']}", "={$this->refs['pur_L_khr']}"],
            18 => ['13', 'Total input tax · សរុបអាករលើធាតុចូល (05+08+10+12)', null, '=D13+D15+D16+D17'],
            20 => ['14', 'Non-taxable sales · ការលក់មិនជាប់អាករ', "={$this->refs['sale_H_khr']}", null],
            21 => ['15', '0% exports · ការលក់អត្រា ០%', "={$this->refs['sale_I_khr']}", null],
            22 => ['16/17', '10% standard-rated sales · value / output VAT', "={$this->refs['sale_J_khr']}+{$this->refs['sale_L_khr']}+{$this->refs['sale_M_khr']}", "={$this->refs['sale_K_khr']}+{$this->refs['sale_N_khr']}"],
            24 => ['18', 'VAT payable · អាករត្រូវបង់ (17 − 13)', null, '=IF(D22-D18>0,D22-D18,0)'],
            25 => ['20', 'Credit carried forward · ឥណទានយកទៅមុខ', null, '=IF(D18-D22>0,D18-D22,0)'],
            27 => ['', 'Amount to be paid US$', null, '=ROUND(D24/B10,2)'],
            28 => ['', 'Check: output VAT − 10% of box 16 (should be ≈ 0)', null, '=D22-ROUND(C22*' . config('invoice.vat_rate') . ',0)'],
        ];
        foreach ($lines as $r => [$box, $desc, $c, $d]) {
            $ws->setCellValue("A{$r}", $box)->setCellValue("B{$r}", $desc);
            if ($c !== null) { $ws->setCellValue("C{$r}", $c); }
            if ($d !== null) { $ws->setCellValue("D{$r}", $d); }
        }
        $this->fmt($ws, 'C13:D28', self::INT);
        $this->fmt($ws, 'D27');
        $this->box($ws, 'A13:D18');
        $this->box($ws, 'A20:D22');
        $this->box($ws, 'A24:D25', true);
        $this->box($ws, 'A27:D28');
        $ws->getStyle('A27:D27')->getFont()->setBold(true);

        $this->refs['vat_payable'] = 'VAT!D24';
        $this->refs['vat_payable_usd'] = 'VAT!D27';
        $this->widths($ws, ['A' => 8, 'B' => 70, 'C' => 18, 'D' => 18]);
    }

    // ------------------------------------------------------------------ Summary

    private function summarySheet(Spreadsheet $wb): void
    {
        $ws = $this->newSheet($wb, 'Summary');
        $this->header($ws, 'សង្ខេបការបង់ពន្ធ', 'Tax Payment Summary', 'E');

        $h = 11;
        foreach (['A' => 'No.', 'B' => 'Detail', 'C' => 'Tax payable (KHR)', 'D' => 'Exchange rate', 'E' => 'US$'] as $c => $t) { $ws->setCellValue("{$c}{$h}", $t); }
        $this->head($ws, "A{$h}:E{$h}");

        $pr = $this->r['prate'];
        $r = 12;
        $line = function (string $no, string $label, string $khr, $rate, string $usd) use ($ws, &$r) {
            $ws->setCellValue("A{$r}", $no)->setCellValue("B{$r}", $label)->setCellValue("C{$r}", $khr)->setCellValue("D{$r}", $rate)->setCellValue("E{$r}", $usd);
            return $r++;
        };

        $a1 = $line('1', 'TOS · ពន្ធលើប្រាក់បៀវត្ស', "={$this->refs['tos']['khr']}", $pr, "={$this->refs['tos']['usd']}");
        $a2 = $line('2', 'FOB · Fringe Benefit', "={$this->refs['fob']['khr']}", $pr, "={$this->refs['fob']['usd']}");
        $s1 = $r; $ws->setCellValue("A{$r}", 'Sub total')->setCellValue("C{$r}", "=ROUND(SUM(C{$a1}:C{$a2}),0)")->setCellValue("E{$r}", "=ROUND(SUM(E{$a1}:E{$a2}),2)"); $r++;

        $b1 = $line('1', 'VAT · អាករលើតម្លៃបន្ថែម', "={$this->refs['vat_payable']}", "={$this->refs['rate']}", "={$this->refs['vat_payable_usd']}");
        $b2 = $line('2', 'PPT · បុព្វលាភពន្ធលើប្រាក់ចំណេញ', "={$this->refs['ppt_khr']}", "={$this->refs['rate']}", "={$this->refs['ppt_usd']}");
        $s2 = $r; $ws->setCellValue("A{$r}", 'Sub total')->setCellValue("C{$r}", "=ROUND(SUM(C{$b1}:C{$b2}),0)")->setCellValue("E{$r}", "=ROUND(SUM(E{$b1}:E{$b2}),2)"); $r++;

        $c1 = $line('1', 'WHT 10% · ជួលអគារ', "={$this->refs['wht10']['khr']}", "={$this->refs['rate']}", "={$this->refs['wht10']['usd']}");
        $c2 = $line('2', 'WHT 15% · សេវាក្នុងស្រុក', "={$this->refs['wht15']['khr']}", "={$this->refs['rate']}", "={$this->refs['wht15']['usd']}");
        $c3 = $line('3', 'WHT 14% · អនិវាសនជន', "={$this->refs['wht14']['khr']}", "={$this->refs['rate']}", "={$this->refs['wht14']['usd']}");
        $s3 = $r; $ws->setCellValue("A{$r}", 'Sub total')->setCellValue("C{$r}", "=ROUND(SUM(C{$c1}:C{$c3}),0)")->setCellValue("E{$r}", "=ROUND(SUM(E{$c1}:E{$c3}),2)"); $r++;

        $t = $r;
        $ws->setCellValue("A{$t}", 'TOTAL')->setCellValue("C{$t}", "=C{$s1}+C{$s2}+C{$s3}")->setCellValue("E{$t}", "=E{$s1}+E{$s2}+E{$s3}");

        $this->fmt($ws, "C12:C{$t}", self::INT);
        $this->fmt($ws, "D12:D{$t}", '#,##0');
        $this->fmt($ws, "E12:E{$t}");
        $this->box($ws, "A12:E{$t}");
        foreach ([$s1, $s2, $s3, $t] as $x) { $this->box($ws, "A{$x}:E{$x}", true); }
        $ws->getStyle("C{$ws->getHighestRow()}")->getFont()->setBold(true);
        $this->widths($ws, ['A' => 10, 'B' => 44, 'C' => 20, 'D' => 15, 'E' => 14]);
    }
}
