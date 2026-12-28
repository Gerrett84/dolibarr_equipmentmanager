<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Invoice template "sponge" with black instead of dark blue text in the head and the totals, the bold headings
 * "Auftraggeber" and "Objektadresse" in the address block without "Von"/"An" and without a frame around the recipient, so it
 * matches the documents of the module (service report, checklists, acceptance protocol, completion
 * notice). Everything else is the core template, including its future changes. The "_blue"
 * variant keeps the dark blue text.
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/doc/pdf_sponge.modules.php';
dol_include_once('/equipmentmanager/class/pdf_blacktext.class.php');
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
dol_include_once('/equipmentmanager/class/pdf_emlayout.trait.php');

class pdf_sponge_black extends pdf_sponge
{
    use EqmPdfLayout;

    /** Setting: GiroCode (EPC QR code) next to the bank account of the transfer */
    const EPC_QR_CONST = 'EQUIPMENTMANAGER_PDF_EPC_QR';

    /** @var bool Dark blue text becomes black */
    protected $eqmBlackText = true;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db);
        $langs->load('equipmentmanager@equipmentmanager');
        $this->name = 'sponge_black';
        $this->description = $langs->trans('PdfBlackTemplateDescription', 'sponge');
    }

    /**
     * Document of the core template with the layout of the module (see EqmPdfLayout)
     */
    public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
    {
        $write = function () use ($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref) {
            return parent::write_file($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref);
        };
        return $this->eqmWithLayout($write, $this->marge_basse + (!getDolGlobalString('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS') ? 12 : 22), $outputlangs);
    }

    /**
     * Lines table of the core template, not on a page without lines
     */
    protected function _tableau(&$pdf, $tab_top, $tab_height, $nexY, $outputlangs, $hidetop = 0, $hidebottom = 0, $object = '', $outputlangsbis = null)
    {
        if (!$this->eqmPageWithoutLines($pdf)) {
            parent::_tableau($pdf, $tab_top, $tab_height, $nexY, $outputlangs, $hidetop, $hidebottom, $object, $outputlangsbis);
        }
    }

    /**
     * Head of the core template: black text (if wanted), bold headings "Auftraggeber" and "Objektadresse", no "Von"/"An"
     * and no frame around the recipient address; the table moves down when that address is long
     */
    protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null)
    {
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $black = new EqmPdfBlackText($pdf, EqmPdfBlackText::addressHeading($outputlangs, 'ObjectAddress'), $this->eqmBlackText);
        $black->plainAddressBlock($outputlangs);
        $head = $black->makeRoomForAddress(parent::_pagehead($black, $object, $showaddress, $outputlangs, $outputlangsbis), $this->marge_haute, 8);
        $this->eqmTopShift = is_array($head) ? $head['top_shift'] : 0;
        return $head;
    }

    /**
     * Totals of the core template, black text (if wanted)
     */
    protected function drawTotalTable(&$pdf, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis)
    {
        $posy = $this->eqmTotalsY($pdf, $posy);
        $black = new EqmPdfBlackText($pdf, '', $this->eqmBlackText);
        return parent::drawTotalTable($black, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis);
    }

    /**
     * Info part of the core template; with the setting EPC_QR_CONST also the GiroCode (EPC QR code)
     * of the amount still to pay, right next to the bank account for the transfer. The core can
     * print it only above the table (where the Objektadresse is) or below the bank account.
     */
    protected function drawInfoTable(&$pdf, $object, $posy, $outputlangs, $outputlangsbis)
    {
        $posy = $this->eqmTotalsY($pdf, $posy);
        if (!getDolGlobalInt(self::EPC_QR_CONST)) {
            return parent::drawInfoTable($pdf, $object, $posy, $outputlangs, $outputlangsbis);
        }
        // The core prints the bank block only for transfers with a bank account: find its title
        $probe = new EqmPdfBlackText($pdf, '', false);
        $probe->watchText($outputlangs->transnoentities('PaymentByTransferOnThisBankAccount').':');
        $result = parent::drawInfoTable($probe, $object, $posy, $outputlangs, $outputlangsbis);
        $top = $probe->watchedY();
        if ($top === null || $object->getRemainToPay() <= 0) {
            return $result;
        }

        // EPC069-12 as built by the core, BIC and IBAN without spaces (banking apps expect that)
        $lines = explode("\n", $object->buildEPCQrCodeString());
        foreach (array(4, 6) as $i) {
            if (isset($lines[$i])) {
                $lines[$i] = strtoupper(preg_replace('/\s+/', '', $lines[$i]));
            }
        }
        if (empty($lines[6])) {
            return $result;
        }

        $size = 20;
        $x = $this->marge_gauche + 76;   // between the bank block and the totals (core: text ends at 110 mm)
        $style = array('border' => false, 'padding' => 0, 'fgcolor' => array(0, 0, 0), 'bgcolor' => false, 'module_width' => 1, 'module_height' => 1);
        $pdf->write2DBarcode(implode("\n", $lines), 'QRCODE,M', $x, $top, $size, $size, $style, 'N');
        $pdf->SetFont('', '', pdf_getPDFFontSize($outputlangs) - 4);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($x - 13, $top + $size + 1);
        $pdf->MultiCell($size + 26, 3, $outputlangs->transnoentities('PdfInvoiceEpcQrCaption'), 0, 'C', false);

        return max($result, $pdf->GetY() + 2);
    }

    /**
     * Footer of the core template plus the line with the bank account (setting of the module);
     * the watermark of drafts comes last, as in the core
     */
    protected function _pagefoot(&$pdf, $object, $outputlangs, $hidefreetext = 0, $heightforqrinvoice = 0)
    {
        $watermark = $this->watermark;
        $this->watermark = '';
        // Footer at its normal place, only the content ends higher
        $marge = $this->marge_basse;
        $this->marge_basse -= $this->eqmFooterExtra;
        $result = parent::_pagefoot($pdf, $object, $outputlangs, $hidefreetext, $heightforqrinvoice);
        $this->marge_basse = $marge;
        $this->watermark = $watermark;
        EqmPdfFooter::drawBankLine($pdf, $outputlangs);
        if (!empty($watermark)) {
            pdf_watermark($pdf, $outputlangs, $this->page_hauteur, $this->page_largeur, 'mm', $watermark);
        }
        return $result;
    }
}
