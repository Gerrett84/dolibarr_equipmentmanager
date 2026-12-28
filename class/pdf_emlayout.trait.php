<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once __DIR__.'/pdf_emfooter.class.php';

/**
 * Page layout of the black/blue quote, order and invoice templates, on top of the core ones:
 * - quantity, price and total of a line stay at its top when the description runs over the page
 * - the lines table keeps a distance to the footer (the core reserves less than the footer needs)
 * - no empty table on a page that only holds the totals; the totals start at its top
 * - some space between the footer line and the footer text
 */
trait EqmPdfLayout
{
    /** @var float mm added to the bottom margin so the content ends above the footer */
    protected $eqmFooterExtra = 0;

    /** @var float mm the page head is higher than usual (set by the _pagehead of the template) */
    protected $eqmTopShift = 0;

    /**
     * Run write_file of the core template with the layout settings above
     *
     * @param callable  $write       Calls write_file of the core template
     * @param float     $coreReserve Height in mm the core template reserves for the footer
     * @param Translate $outputlangs Output language
     * @return mixed Result of write_file
     */
    protected function eqmWithLayout($write, $coreReserve, $outputlangs)
    {
        global $conf;

        $saved = array();
        $settings = array('MAIN_PDF_DATA_ON_FIRST_PAGE' => '1');
        if (getDolGlobalString('PDF_FOOTER_TOP_MARGIN') === '') {
            $settings['PDF_FOOTER_TOP_MARGIN'] = '2';
        }
        foreach ($settings as $name => $value) {
            $saved[$name] = isset($conf->global->$name) ? $conf->global->$name : null;
            $conf->global->$name = $value;
        }

        $format = pdf_getFormat();
        $footer = $format['height'] - EqmPdfFooter::bottomLimit($outputlangs, '', null) - EqmPdfFooter::GAP;
        $marge = $this->marge_basse;
        $this->eqmFooterExtra = max(0, $footer + 3 - $coreReserve);
        $this->marge_basse += $this->eqmFooterExtra;
        try {
            return $write();
        } finally {
            $this->marge_basse = $marge;
            $this->eqmFooterExtra = 0;
            foreach ($saved as $name => $value) {
                if ($value === null) {
                    unset($conf->global->$name);
                } else {
                    $conf->global->$name = $value;
                }
            }
        }
    }

    /**
     * Whether the current page comes after the last line of the document (totals only)
     *
     * @param TCPDF $pdf PDF
     * @return bool
     */
    protected function eqmPageWithoutLines($pdf)
    {
        $last = $this->getMaxAfterColsLinePositionsData();

        return !empty($last['page']) && $pdf->getPage() > $last['page'];
    }

    /**
     * Where the totals start: at the top of a page without lines, else where the core wants them
     *
     * @param TCPDF $pdf  PDF
     * @param float $posy Y of the core template (bottom of the page)
     * @return float Y in mm
     */
    protected function eqmTotalsY($pdf, $posy)
    {
        if (!$this->eqmPageWithoutLines($pdf)) {
            return $posy;
        }

        // Same top as the lines table of the following pages in the core templates
        return $this->marge_haute + (getDolGlobalInt('MAIN_PDF_DONOTREPEAT_HEAD') ? 0 : 32 + $this->eqmTopShift);
    }
}
