<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Order template "eratosthene" with black instead of dark blue text in the head and the totals, "Objektadresse:"
 * in bold and the address block without "Von"/"An" and without a frame around the recipient, so it
 * matches the documents of the module (service report, checklists, acceptance protocol, completion
 * notice). Everything else is the core template, including its future changes. The "_blue"
 * variant keeps the dark blue text.
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/commande/doc/pdf_eratosthene.modules.php';
dol_include_once('/equipmentmanager/class/pdf_blacktext.class.php');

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
     * Head of the core template: black text (if wanted), "Objektadresse:" in bold, no "Von"/"An"
     * and no frame around the recipient address; the table moves down when that address is long
     */
    protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null, $titlekey = "PdfOrderTitle")
    {
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $black = new EqmPdfBlackText($pdf, $outputlangs->transnoentities('ObjectAddress').':', $this->eqmBlackText);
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
}
