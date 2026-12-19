<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Base of the letters of the module (completion notice, acceptance protocol).
 *
 * Uses the letterhead of the Dolibarr core documents (sponge, cyan): logo and title block,
 * sender and recipient frames (recipient with the Objektadresse, like quotes, orders and
 * invoices, see EqmPdfHead) and the core footer (EqmPdfFooter), like all PDFs of the module.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
dol_include_once('/equipmentmanager/class/pdf_emhead.class.php');

abstract class pdf_emletter
{
    /** Setup constant with a free text for the footer (see pdf_pagefoot) */
    const FREE_TEXT_CONST = '';
    /** Lines with the client and on-site contact below the head (EqmPdfHead::$showContacts) */
    const SHOW_CONTACTS = false;

    /** @var DoliDB */
    public $db;
    /** @var string */
    public $error = '';
    /** @var Societe Own company */
    public $emetteur;

    public $page_largeur;
    public $page_hauteur;
    public $format;
    public $marge_gauche;
    public $marge_droite;
    public $marge_haute;
    public $marge_basse;
    public $corner_radius;

    /** @var float Lowest position for content, above the footer */
    protected $bottomLimit;
    /** @var float Width between the margins */
    protected $contentWidth;
    /** @var EqmPdfHead|null Page head, shared with the service report and the checklists */
    protected $head = null;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $mysoc, $langs;

        $this->db = $db;

        // Same page format and margins as the core document templates
        $formatarray = pdf_getFormat();
        $this->page_largeur = $formatarray['width'];
        $this->page_hauteur = $formatarray['height'];
        $this->format = array($this->page_largeur, $this->page_hauteur);
        $this->marge_gauche = getDolGlobalInt('MAIN_PDF_MARGIN_LEFT', 10);
        $this->marge_droite = getDolGlobalInt('MAIN_PDF_MARGIN_RIGHT', 10);
        $this->marge_haute = getDolGlobalInt('MAIN_PDF_MARGIN_TOP', 10);
        $this->marge_basse = getDolGlobalInt('MAIN_PDF_MARGIN_BOTTOM', 10);
        $this->corner_radius = getDolGlobalInt('MAIN_PDF_FRAME_CORNER_RADIUS', 0);
        $this->contentWidth = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
        $this->bottomLimit = $this->page_hauteur - $this->marge_basse - 12; // measured in startPdf()

        $this->emetteur = $mysoc;
        if (is_object($this->emetteur) && empty($this->emetteur->country_code)) {
            $this->emetteur->country_code = substr($langs->defaultlang, -2);
        }
    }

    /**
     * Title of the document (title block and PDF properties)
     *
     * @param Translate $outputlangs Output language
     * @return string
     */
    abstract protected function documentTitle($outputlangs);

    /**
     * New PDF with the first page and its letterhead; the cursor stands at the start of the body
     *
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @return TCPDF
     */
    protected function startPdf($fichinter, $outputlangs)
    {
        if (empty($fichinter->thirdparty) && $fichinter->socid > 0) {
            $fichinter->fetch_thirdparty();
        }
        $outputlangs->loadLangs(array("main", "dict", "companies", "bills", "interventions", "equipmentmanager@equipmentmanager"));
        $this->bottomLimit = EqmPdfFooter::bottomLimit($outputlangs, static::FREE_TEXT_CONST, $fichinter);

        $pdf = pdf_getInstance($this->format);
        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }
        $pdf->SetFont(pdf_getPDFFont($outputlangs));
        $pdf->Open();
        $pdf->SetDrawColor(128, 128, 128);
        $title = $this->documentTitle($outputlangs);
        $pdf->SetTitle($outputlangs->convToOutputCharset($title.' '.$fichinter->ref));
        $pdf->SetSubject($outputlangs->convToOutputCharset($title));
        $pdf->SetCreator("Dolibarr ".DOL_VERSION);
        $pdf->SetAuthor($outputlangs->convToOutputCharset($this->emetteur->name));
        if (getDolGlobalString('MAIN_DISABLE_PDF_COMPRESSION')) {
            $pdf->SetCompression(false);
        }
        $pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
        // Page breaks are handled by ensureSpace(), so the head is repeated like in the core templates
        $pdf->SetAutoPageBreak(false, 0);

        $pdf->AddPage();
        $top = $this->pageHead($pdf, $fichinter, 1, $outputlangs);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($top);

        return $pdf;
    }

    /**
     * Start a new page (head repeated) unless $height still fits above the footer
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @param float     $height      Height needed
     * @return bool True if a new page was started
     */
    protected function ensureSpace($pdf, $fichinter, $outputlangs, $height)
    {
        if ($pdf->GetY() + $height <= $this->bottomLimit) {
            return false;
        }
        $pdf->AddPage();
        $top = $this->marge_haute;
        if (!getDolGlobalString('MAIN_PDF_DONOTREPEAT_HEAD')) {
            $top = $this->pageHead($pdf, $fichinter, 0, $outputlangs);
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($top);

        return true;
    }

    /**
     * Footer on every page (page numbers need the final page count), then the PDF content
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @return string PDF content
     */
    protected function finishPdf($pdf, $fichinter, $outputlangs)
    {
        EqmPdfFooter::drawAll($pdf, $outputlangs, static::FREE_TEXT_CONST, $fichinter);
        $pdf->Close();

        return $pdf->Output('document.pdf', 'S');
    }

    /**
     * Write PDF content to a file of the documents directory
     *
     * @param string $file    Full path
     * @param string $content PDF content
     * @return bool
     */
    protected function saveFile($file, $content)
    {
        $dir = dirname($file);
        if (!is_dir($dir) && dol_mkdir($dir) < 0) {
            $this->error = 'Cannot create directory '.$dir;
            return false;
        }
        if (file_put_contents($file, $content) === false || !file_exists($file)) {
            $this->error = 'Cannot write '.$file;
            return false;
        }
        dolChmod($file);

        return true;
    }

    /**
     * Page head like the core templates (sponge, cyan): logo and title block,
     * on the first page also the sender and recipient frames (see EqmPdfHead)
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param int       $showaddress 1 = show sender and recipient frames
     * @param Translate $outputlangs Output language
     * @return float Position where the body starts
     */
    protected function pageHead($pdf, $fichinter, $showaddress, $outputlangs)
    {
        if ($this->head === null) {
            $this->head = new EqmPdfHead($this->db);
            $this->head->showContacts = static::SHOW_CONTACTS;
        }
        $lines = EqmPdfHead::standardLines($this->db, $fichinter, $outputlangs, dol_now());

        return $this->head->draw($pdf, $fichinter, $this->documentTitle($outputlangs), $lines, $showaddress, $outputlangs);
    }

}
