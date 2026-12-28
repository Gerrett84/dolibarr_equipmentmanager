<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Order template "eratosthene" with black instead of dark blue text in the head and the totals, the bold headings
 * "Auftraggeber" and "Objektadresse" in the address block without "Von"/"An" and without a frame around the recipient, so it
 * matches the documents of the module (service report, checklists, acceptance protocol, completion
 * notice). Everything else is the core template, including its future changes. The "_blue"
 * variant keeps the dark blue text.
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/commande/doc/pdf_eratosthene.modules.php';
dol_include_once('/equipmentmanager/class/pdf_blacktext.class.php');
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
dol_include_once('/equipmentmanager/class/pdf_emlayout.trait.php');

class pdf_eratosthene_black extends pdf_eratosthene
{
    use EqmPdfLayout;

    /** @var bool Dark blue text becomes black */
    protected $eqmBlackText = true;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        global $langs;

        parent::__construct($db);
        $langs->load('equipmentmanager@equipmentmanager');
        $this->name = 'eratosthene_black';
        $this->description = $langs->trans('PdfBlackTemplateDescription', 'eratosthene');
    }

    /**
     * Document of the core template with the layout of the module (see EqmPdfLayout)
     */
    public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
    {
        $write = function () use ($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref) {
            return parent::write_file($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref);
        };
        return $this->eqmWithLayout($write, $this->marge_basse + (!getDolGlobalString('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS') ? 8 : 14), $outputlangs);
    }

    /**
     * Lines table of the core template, not on a page without lines
     */
    protected function _tableau(&$pdf, $tab_top, $tab_height, $nexY, $outputlangs, $hidetop = 0, $hidebottom = 0, $currency = '', $outputlangsbis = null)
    {
        if (!$this->eqmPageWithoutLines($pdf)) {
            parent::_tableau($pdf, $tab_top, $tab_height, $nexY, $outputlangs, $hidetop, $hidebottom, $currency, $outputlangsbis);
        }
    }

    /**
     * Head of the core template: black text (if wanted), bold headings "Auftraggeber" and "Objektadresse", no "Von"/"An"
     * and no frame around the recipient address; the table moves down when that address is long
     */
    protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null, $titlekey = "PdfOrderTitle")
    {
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $black = new EqmPdfBlackText($pdf, EqmPdfBlackText::addressHeading($outputlangs, 'ObjectAddress'), $this->eqmBlackText);
        $black->plainAddressBlock($outputlangs);
        $head = $black->makeRoomForAddress(parent::_pagehead($black, $object, $showaddress, $outputlangs, $outputlangsbis, $titlekey), $this->marge_haute);
        $this->eqmTopShift = is_array($head) ? $head['top_shift'] : 0;
        return $head;
    }

    /**
     * Payment terms of the core template, at the top of a page without lines
     */
    protected function drawInfoTable(&$pdf, $object, $posy, $outputlangs)
    {
        return parent::drawInfoTable($pdf, $object, $this->eqmTotalsY($pdf, $posy), $outputlangs);
    }

    /**
     * Totals of the core template, black text (if wanted)
     */
    protected function drawTotalTable(&$pdf, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis = null)
    {
        $posy = $this->eqmTotalsY($pdf, $posy);
        $black = new EqmPdfBlackText($pdf, '', $this->eqmBlackText);
        return parent::drawTotalTable($black, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis);
    }

    /**
     * Footer of the core template plus the line with the bank account (setting of the module);
     * the watermark of drafts comes last, as in the core
     */
    protected function _pagefoot(&$pdf, $object, $outputlangs, $hidefreetext = 0)
    {
        $watermark = $this->watermark;
        $this->watermark = '';
        // Footer at its normal place, only the content ends higher
        $marge = $this->marge_basse;
        $this->marge_basse -= $this->eqmFooterExtra;
        $result = parent::_pagefoot($pdf, $object, $outputlangs, $hidefreetext);
        $this->marge_basse = $marge;
        $this->watermark = $watermark;
        EqmPdfFooter::drawBankLine($pdf, $outputlangs);
        if (!empty($watermark)) {
            pdf_watermark($pdf, $outputlangs, $this->page_hauteur, $this->page_largeur, 'mm', $watermark);
        }
        return $result;
    }
}
