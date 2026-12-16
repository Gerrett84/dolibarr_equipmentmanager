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
 * invoices) and the core footer, so the letters match the other documents of the company.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');

abstract class pdf_emletter
{
    /** Setup constant with a free text for the footer (see pdf_pagefoot) */
    const FREE_TEXT_CONST = '';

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
    /** @var string Linked customer order (Auftragsnummer) shown in the title block */
    protected $orderRef = '';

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
        $this->bottomLimit = $this->page_hauteur - $this->marge_basse - (getDolGlobalString('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS') ? 22 : 12);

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

        $this->orderRef = $this->linkedOrderRef($fichinter->id);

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
        $nbPages = $pdf->getNumPages();
        for ($i = 1; $i <= $nbPages; $i++) {
            $pdf->setPage($i);
            pdf_pagefoot($pdf, $outputlangs, static::FREE_TEXT_CONST, $this->emetteur, $this->marge_basse, $this->marge_gauche, $this->page_hauteur, $fichinter, getDolGlobalInt('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS'), 0, $this->page_largeur);
        }
        $pdf->lastPage();
        if (method_exists($pdf, 'AliasNbPages')) {
            $pdf->AliasNbPages();
        }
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
     * Reference of a customer order linked to the service order (either link direction)
     *
     * @param int $fichinterId Service order id
     * @return string
     */
    protected function linkedOrderRef($fichinterId)
    {
        $sql = "SELECT c.ref FROM ".MAIN_DB_PREFIX."commande c";
        $sql .= " INNER JOIN ".MAIN_DB_PREFIX."element_element ee ON";
        $sql .= " (ee.fk_source = c.rowid AND ee.sourcetype = 'commande' AND ee.fk_target = ".((int) $fichinterId)." AND ee.targettype = 'fichinter')";
        $sql .= " OR (ee.fk_target = c.rowid AND ee.targettype = 'commande' AND ee.fk_source = ".((int) $fichinterId)." AND ee.sourcetype = 'fichinter')";
        $sql .= " ORDER BY c.rowid LIMIT 1";
        $resql = $this->db->query($sql);
        if ($resql && ($obj = $this->db->fetch_object($resql))) {
            return (string) $obj->ref;
        }

        return '';
    }

    /**
     * Page head like the core templates (sponge, cyan): logo and title block,
     * on the first page also the sender and recipient frames
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param int       $showaddress 1 = show sender and recipient frames
     * @param Translate $outputlangs Output language
     * @return float Position where the body starts
     */
    protected function pageHead($pdf, $fichinter, $showaddress, $outputlangs)
    {
        global $conf;

        $default_font_size = pdf_getPDFFontSize($outputlangs);

        pdf_pagehead($pdf, $outputlangs, $this->page_hauteur);

        $w = 110;
        $posy = $this->marge_haute;
        $posx = $this->page_largeur - $this->marge_droite - $w;

        $pdf->SetTextColor(0, 0, 60);
        $pdf->SetFont('', 'B', $default_font_size + 3);
        $pdf->SetXY($this->marge_gauche, $posy);

        // Logo
        if (!getDolGlobalInt('PDF_DISABLE_MYCOMPANY_LOGO')) {
            if ($this->emetteur->logo) {
                $logodir = $conf->mycompany->dir_output;
                $entity = !empty($fichinter->entity) ? $fichinter->entity : $conf->entity;
                if (!empty($conf->mycompany->multidir_output[$entity])) {
                    $logodir = $conf->mycompany->multidir_output[$entity];
                }
                if (!getDolGlobalInt('MAIN_PDF_USE_LARGE_LOGO')) {
                    $logo = $logodir.'/logos/thumbs/'.$this->emetteur->logo_small;
                } else {
                    $logo = $logodir.'/logos/'.$this->emetteur->logo;
                }
                if (is_readable($logo)) {
                    $height = pdf_getHeightForLogo($logo);
                    $pdf->Image($logo, $this->marge_gauche, $posy, 0, $height);
                } else {
                    $pdf->SetTextColor(200, 0, 0);
                    $pdf->SetFont('', 'B', $default_font_size - 2);
                    $pdf->MultiCell($w, 3, $outputlangs->transnoentities("ErrorLogoFileNotFound", $logo), 0, 'L');
                    $pdf->MultiCell($w, 3, $outputlangs->transnoentities("ErrorGoToGlobalSetup"), 0, 'L');
                }
            } else {
                $pdf->MultiCell($w, 4, $outputlangs->convToOutputCharset($this->emetteur->name), 0, 'L');
            }
        }

        // Title block (right)
        $pdf->SetFont('', 'B', $default_font_size + 3);
        $pdf->SetXY($posx, $posy);
        $pdf->SetTextColor(0, 0, 60);
        $pdf->MultiCell($w, 3, $outputlangs->convToOutputCharset($this->documentTitle($outputlangs)), '', 'R');
        $posy = $pdf->GetY() + 3;

        $lines = array();
        $lines[] = $outputlangs->transnoentities("CompletionNoticeServiceOrder")." : ".$outputlangs->convToOutputCharset($fichinter->ref);
        if ($this->orderRef !== '') {
            // Customer order (Auftragsnummer), as on the service report
            $lines[] = $outputlangs->transnoentities("CompletionNoticeOrderRef")." : ".$outputlangs->convToOutputCharset($this->orderRef);
        }
        if (!empty($fichinter->ref_client)) {
            $lines[] = $outputlangs->transnoentities("RefCustomer")." : ".dol_trunc($outputlangs->convToOutputCharset($fichinter->ref_client), 65);
        }
        $lines[] = $outputlangs->transnoentities("Date")." : ".dol_print_date(dol_now(), "day", false, $outputlangs, true);
        if (!getDolGlobalString('MAIN_PDF_HIDE_CUSTOMER_CODE') && is_object($fichinter->thirdparty) && $fichinter->thirdparty->code_client) {
            $lines[] = $outputlangs->transnoentities("CustomerCode")." : ".$outputlangs->convToOutputCharset($fichinter->thirdparty->code_client);
        }

        $pdf->SetFont('', '', $default_font_size - 2);
        foreach ($lines as $i => $line) {
            $posy += ($i === 0 ? 4 : 3);
            $pdf->SetXY($posx, $posy);
            $pdf->SetTextColor(0, 0, 60);
            $pdf->MultiCell($w, 3, $line, '', 'R');
        }

        // Title block taller than in the core templates: move the address frames down
        $addressTop = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? $this->marge_haute + 30 : $this->marge_haute + 32;
        $top_shift = max(0, $pdf->GetY() + 7 - $addressTop);

        if (!$showaddress) {
            // Following pages: body below the title block, like the core templates
            $pdf->SetTextColor(0, 0, 0);
            return 42 + $top_shift;
        }

        $framesTop = $addressTop + $top_shift;
        $hautcadre = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 38 : 40;

        // Recipient: the client of the order (Auftraggeber) followed by the Objektadresse,
        // like on quotes, orders and invoices (ActionsEquipmentmanager::pdf_build_address)
        $recWidth = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 92 : 100;
        if ($this->page_largeur < 210) {
            $recWidth = 84;
        }
        $carac_client_name = '';
        $carac_client = '';
        if (is_object($fichinter->thirdparty)) {
            $carac_client_name = pdfBuildThirdpartyName($fichinter->thirdparty, $outputlangs);
            $carac_client = pdf_build_address($outputlangs, $this->emetteur, $fichinter->thirdparty, '', 0, 'target', $fichinter);
            $objectAddress = $this->objectAddressText($fichinter->id, $outputlangs);
            if ($objectAddress !== '') {
                $carac_client = rtrim($carac_client)."\n\n".$outputlangs->transnoentities("ObjectAddress").":\n".$objectAddress;
            }

            // Both frames grow when the addresses do not fit
            $pdf->SetFont('', 'B', $default_font_size);
            $needed = 3 + $pdf->getStringHeight($recWidth - 2, $carac_client_name);
            $pdf->SetFont('', '', $default_font_size - 1);
            $needed += $pdf->getStringHeight($recWidth - 2, $carac_client) + 2;
            $hautcadre = max($hautcadre, ceil($needed));
        }

        // Sender frame
        $carac_emetteur = pdf_build_address($outputlangs, $this->emetteur, $fichinter->thirdparty, '', 0, 'source', $fichinter);
        $posy = $framesTop;
        $posx = $this->marge_gauche;
        if (getDolGlobalString('MAIN_INVERT_SENDER_RECIPIENT')) {
            $posx = $this->page_largeur - $this->marge_droite - 80;
        }
        $widthrecbox = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 92 : 82;

        $pdf->SetTextColor(0, 0, 0);
        if (!getDolGlobalString('MAIN_PDF_NO_SENDER_FRAME')) {
            $pdf->SetFillColor(230, 230, 230);
            $pdf->RoundedRect($posx, $posy, $widthrecbox, $hautcadre, $this->corner_radius, '1234', 'F');
            $pdf->SetTextColor(0, 0, 60);
        }
        if (!getDolGlobalString('MAIN_PDF_HIDE_SENDER_NAME')) {
            $pdf->SetXY($posx + 2, $posy + 3);
            $pdf->SetFont('', 'B', $default_font_size);
            $pdf->MultiCell($widthrecbox - 2, 4, $outputlangs->convToOutputCharset($this->emetteur->name), 0, 'L');
            $posy = $pdf->getY();
        }
        $pdf->SetXY($posx + 2, $posy);
        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->MultiCell($widthrecbox - 2, 4, $carac_emetteur, 0, 'L');

        // Recipient frame
        if (is_object($fichinter->thirdparty)) {
            $posy = $framesTop;
            $posx = $this->page_largeur - $this->marge_droite - $recWidth;
            if (getDolGlobalString('MAIN_INVERT_SENDER_RECIPIENT')) {
                $posx = $this->marge_gauche;
            }

            $pdf->SetTextColor(0, 0, 0);
            if (!getDolGlobalString('MAIN_PDF_NO_RECIPENT_FRAME')) {
                $pdf->RoundedRect($posx, $posy, $recWidth, $hautcadre, $this->corner_radius, '1234', 'D');
            }
            $pdf->SetXY($posx + 2, $posy + 3);
            $pdf->SetFont('', 'B', $default_font_size);
            $pdf->MultiCell($recWidth - 2, 2, $carac_client_name, 0, 'L');
            $posy = $pdf->getY();
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetXY($posx + 2, $posy);
            $pdf->MultiCell($recWidth - 2, 4, $carac_client, 0, 'L');
        }

        $pdf->SetTextColor(0, 0, 0);

        // Body starts below the frames (core: 90 mm)
        return max(90 + $top_shift, $framesTop + $hautcadre + 8);
    }

    /**
     * Objektadresse of the order as address lines (name, street, zip and town)
     *
     * @param int       $fichinterId Service order id
     * @param Translate $outputlangs Output language
     * @return string Empty if the order has no Objektadresse
     */
    protected function objectAddressText($fichinterId, $outputlangs)
    {
        $addr = Equipment::getObjectAddressForDocument($this->db, 'fichinter', $fichinterId);
        if ($addr === null) {
            return '';
        }

        $lines = array();
        if (!empty($addr->name)) {
            $lines[] = trim($addr->name);
        }
        if (!empty($addr->address)) {
            $lines[] = trim(str_replace("\r", '', $addr->address));
        }
        $zipTown = trim(($addr->zip ?? '').' '.($addr->town ?? ''));
        if ($zipTown !== '') {
            $lines[] = $zipTown;
        }

        return $outputlangs->convToOutputCharset(implode("\n", $lines));
    }
}
