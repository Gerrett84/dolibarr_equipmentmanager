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

class pdf_eratosthene_black extends pdf_eratosthene
{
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
     * Head of the core template: black text (if wanted), bold headings "Auftraggeber" and "Objektadresse", no "Von"/"An"
     * and no frame around the recipient address; the table moves down when that address is long
     */
    protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null, $titlekey = "PdfOrderTitle")
    {
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $black = new EqmPdfBlackText($pdf, EqmPdfBlackText::addressHeading($outputlangs, 'ObjectAddress'), $this->eqmBlackText);
        $black->plainAddressBlock($outputlangs);
        return $black->makeRoomForAddress(parent::_pagehead($black, $object, $showaddress, $outputlangs, $outputlangsbis, $titlekey), $this->marge_haute);
    }

    /**
     * Totals of the core template, black text (if wanted)
     */
    protected function drawTotalTable(&$pdf, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis = null)
    {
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
        $result = parent::_pagefoot($pdf, $object, $outputlangs, $hidefreetext);
        $this->watermark = $watermark;
        EqmPdfFooter::drawBankLine($pdf, $outputlangs);
        if (!empty($watermark)) {
            pdf_watermark($pdf, $outputlangs, $this->page_hauteur, $this->page_largeur, 'mm', $watermark);
        }
        return $result;
    }
}
