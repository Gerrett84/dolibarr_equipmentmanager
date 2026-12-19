<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Page footer of the module's PDFs (service report, checklists, acceptance protocol,
 * completion notice): the footer of the Dolibarr core documents, drawn with the own company,
 * so all documents show the same company details as invoices, quotes and orders (managers,
 * legal form, register, VAT number - see Setup > Company) and a page number.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

class EqmPdfFooter
{
    /** Setting: bank account printed as an extra line below the footer (rowid, 0 = none) */
    const BANK_CONST = 'EQUIPMENTMANAGER_PDF_FOOTER_BANK';

    /** Space between the content and the top of the footer, in mm */
    const GAP = 4;

    /**
     * Lowest position for content so it stays above the footer. The footer height depends
     * on the free text, the company details and hooks, so it is measured on a scratch page.
     *
     * @param Translate   $outputlangs   Output language
     * @param string      $freeTextConst Setup constant with a free text above the footer ('' = none)
     * @param object|null $object        Document object (substitutions in the free text)
     * @return float Y in mm
     */
    public static function bottomLimit($outputlangs, $freeTextConst, $object)
    {
        $format = pdf_getFormat();
        $pdf = pdf_getInstance(array($format['width'], $format['height']));
        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }
        $pdf->SetFont(pdf_getPDFFont($outputlangs));
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();
        $height = (float) self::drawPage($pdf, $outputlangs, $freeTextConst, $object);

        return $format['height'] - $height - self::GAP;
    }

    /**
     * Footer on every page. Call once after the last page: the page numbers need the page count.
     *
     * @param TCPDF       $pdf           PDF
     * @param Translate   $outputlangs   Output language
     * @param string      $freeTextConst Setup constant with a free text above the footer ('' = none)
     * @param object|null $object        Document object
     * @return void
     */
    public static function drawAll($pdf, $outputlangs, $freeTextConst, $object)
    {
        $nbPages = $pdf->getNumPages();
        for ($i = 1; $i <= $nbPages; $i++) {
            // setPage() restores the page break setting of that page; the footer sits below
            // the break limit and would otherwise open a new page
            $pdf->setPage($i);
            $pdf->SetAutoPageBreak(false, 0);
            // Same colour on every document (the content may have left another one)
            $pdf->SetTextColor(0, 0, 0);
            self::drawPage($pdf, $outputlangs, $freeTextConst, $object);
        }
        $pdf->lastPage();
        if (method_exists($pdf, 'AliasNbPages')) {
            $pdf->AliasNbPages();
        }
    }

    /**
     * Footer of the current page
     *
     * @param TCPDF       $pdf           PDF
     * @param Translate   $outputlangs   Output language
     * @param string      $freeTextConst Setup constant with a free text
     * @param object|null $object        Document object
     * @return float Height of the footer from the bottom edge, in mm
     */
    protected static function drawPage($pdf, $outputlangs, $freeTextConst, $object)
    {
        global $mysoc, $langs;

        if (is_object($mysoc) && empty($mysoc->country_code)) {
            $mysoc->country_code = substr($langs->defaultlang, -2);
        }
        $dims = $pdf->getPageDimensions();

        $height = pdf_pagefoot(
            $pdf,
            $outputlangs,
            $freeTextConst,
            $mysoc,
            getDolGlobalInt('MAIN_PDF_MARGIN_BOTTOM', 10),
            getDolGlobalInt('MAIN_PDF_MARGIN_LEFT', 10),
            $dims['hk'],
            $object,
            getDolGlobalInt('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS'),
            0,
            $dims['wk']
        );
        self::drawBankLine($pdf, $outputlangs);

        return $height;
    }

    /**
     * Footer line with the bank account of the setting, e.g.
     * "Bankverbindung: Deutsche Kreditbank AG - IBAN: DE49 1203 ... - BIC: BYLADEM1001"
     *
     * @param Translate $outputlangs Output language
     * @return string Empty when no (open) bank account with an IBAN is set
     */
    public static function bankLine($outputlangs)
    {
        global $db;
        static $cache = array();

        $id = getDolGlobalInt(self::BANK_CONST);
        if ($id <= 0) {
            return '';
        }
        if (!isset($cache[$id])) {
            require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
            $cache[$id] = '';
            $account = new Account($db);
            $iban = '';
            if ($account->fetch($id) > 0 && empty($account->clos)) {
                $iban = strtoupper(preg_replace('/\s+/', '', (string) $account->iban));
            }
            if ($iban !== '') {
                $parts = array();
                $name = trim((string) (!empty($account->bank) ? $account->bank : $account->label));
                if ($name !== '') {
                    $parts[] = $name;
                }
                $parts[] = 'IBAN: '.trim(chunk_split($iban, 4, ' '));
                if (trim((string) $account->bic) !== '') {
                    $parts[] = 'BIC: '.strtoupper(trim((string) $account->bic));
                }
                $cache[$id] = implode(' - ', $parts);
            }
        }
        if ($cache[$id] === '') {
            return '';
        }
        $outputlangs->load('equipmentmanager@equipmentmanager');

        return $outputlangs->transnoentities('PdfFooterBankLabel').': '.$cache[$id];
    }

    /**
     * Bank account line right below the lines of the core footer (setting BANK_CONST). The core
     * prints the page number last, on its last line, so the current position is the bottom of
     * that line.
     *
     * @param TCPDF     $pdf         PDF, right after pdf_pagefoot()
     * @param Translate $outputlangs Output language
     * @return void
     */
    public static function drawBankLine($pdf, $outputlangs)
    {
        $line = self::bankLine($outputlangs);
        if ($line === '' || getDolGlobalInt('PDF_FOOTER_HIDDEN')) {
            return;
        }
        $dims = $pdf->getPageDimensions();
        $y = $pdf->GetY();
        $autoBreak = $pdf->getAutoPageBreak();
        $breakMargin = $pdf->getBreakMargin();
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetFont('', '', 7);
        $pdf->SetXY($dims['lm'], $y);
        $pdf->MultiCell($dims['wk'] - $dims['rm'] - $dims['lm'], 2, $line, 0, 'C', false);
        $pdf->SetAutoPageBreak($autoBreak, $breakMargin);
    }
}
