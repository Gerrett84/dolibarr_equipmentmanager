<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Page head of the module's PDFs (service report, checklists, acceptance protocol,
 * completion notice), built like the core templates sponge and cyan: logo left, title block
 * right, on the first page the sender frame (filled) and the recipient frame (outlined) with
 * the Objektadresse, like quotes, orders and invoices. Following pages get logo and title
 * block only. Footer: see EqmPdfFooter.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/pdf_blacktext.class.php');

class EqmPdfHead
{
    /** @var DoliDB */
    public $db;
    /** @var Societe Own company */
    public $emetteur;

    public $page_largeur;
    public $page_hauteur;
    public $marge_gauche;
    public $marge_droite;
    public $marge_haute;
    public $corner_radius;

    /** @var float Body start on following pages, known after the first draw() */
    public $followingTop = 42;

    /** @var bool Lines with the contact persons between head and body (first page) */
    public $showContacts = false;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $mysoc, $langs;

        $this->db = $db;
        $formatarray = pdf_getFormat();
        $this->page_largeur = $formatarray['width'];
        $this->page_hauteur = $formatarray['height'];
        $this->marge_gauche = getDolGlobalInt('MAIN_PDF_MARGIN_LEFT', 10);
        $this->marge_droite = getDolGlobalInt('MAIN_PDF_MARGIN_RIGHT', 10);
        $this->marge_haute = getDolGlobalInt('MAIN_PDF_MARGIN_TOP', 10);
        $this->corner_radius = getDolGlobalInt('MAIN_PDF_FRAME_CORNER_RADIUS', 0);

        $this->emetteur = $mysoc;
        if (is_object($this->emetteur) && empty($this->emetteur->country_code)) {
            $this->emetteur->country_code = substr($langs->defaultlang, -2);
        }
    }

    /**
     * Colour of titles and the title block: the PDF colour of the module setup
     * (default: the dark blue of the core templates)
     *
     * @return array{0:int,1:int,2:int}
     */
    public static function titleColor()
    {
        return Equipment::getBrandColorRgb(0, 0, 60);
    }

    /**
     * Title block lines shared by all documents of a service order
     *
     * @param DoliDB    $db          Database handler
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @param int       $date        Date shown in the block
     * @param array     $extra       More lines, shown before the date
     * @return array<string>
     */
    public static function standardLines($db, $fichinter, $outputlangs, $date, $extra = array())
    {
        $outputlangs->loadLangs(array("main", "companies", "equipmentmanager@equipmentmanager"));
        if (empty($fichinter->thirdparty) && $fichinter->socid > 0) {
            $fichinter->fetch_thirdparty();
        }

        $lines = array();
        $lines[] = $outputlangs->transnoentities("CompletionNoticeServiceOrder")." : ".$outputlangs->convToOutputCharset($fichinter->ref);
        $orderRef = self::orderRef($db, $fichinter->id);
        if ($orderRef !== '') {
            // Customer order (Auftragsnummer)
            $lines[] = $outputlangs->transnoentities("CompletionNoticeOrderRef")." : ".$outputlangs->convToOutputCharset($orderRef);
        }
        if (!empty($fichinter->ref_client)) {
            $lines[] = $outputlangs->transnoentities("RefCustomer")." : ".dol_trunc($outputlangs->convToOutputCharset($fichinter->ref_client), 65);
        }
        foreach ($extra as $line) {
            $lines[] = $line;
        }
        $lines[] = $outputlangs->transnoentities("Date")." : ".dol_print_date($date, "day", false, $outputlangs, true);
        if (!getDolGlobalString('MAIN_PDF_HIDE_CUSTOMER_CODE') && is_object($fichinter->thirdparty) && $fichinter->thirdparty->code_client) {
            $lines[] = $outputlangs->transnoentities("CustomerCode")." : ".$outputlangs->convToOutputCharset($fichinter->thirdparty->code_client);
        }

        return $lines;
    }

    /**
     * Reference of a customer order linked to the service order (either link direction)
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @return string
     */
    public static function orderRef($db, $fichinterId)
    {
        $sql = "SELECT c.ref FROM ".MAIN_DB_PREFIX."commande c";
        $sql .= " INNER JOIN ".MAIN_DB_PREFIX."element_element ee ON";
        $sql .= " (ee.fk_source = c.rowid AND ee.sourcetype = 'commande' AND ee.fk_target = ".((int) $fichinterId)." AND ee.targettype = 'fichinter')";
        $sql .= " OR (ee.fk_target = c.rowid AND ee.targettype = 'commande' AND ee.fk_source = ".((int) $fichinterId)." AND ee.sourcetype = 'fichinter')";
        $sql .= " ORDER BY c.rowid LIMIT 1";
        $resql = $db->query($sql);
        if ($resql && ($obj = $db->fetch_object($resql))) {
            return (string) $obj->ref;
        }

        return '';
    }

    /**
     * Draw the head on the current page
     *
     * @param TCPDF         $pdf            PDF
     * @param Fichinter     $fichinter      Service order
     * @param string        $title          Document title (not yet converted)
     * @param array<string> $lines          Title block lines (see standardLines())
     * @param int           $showaddress    1 = sender and recipient frames (first page)
     * @param Translate     $outputlangs    Output language
     * @param bool          $withBackground Background image of the PDF setup (only on an empty page)
     * @return float Position where the body starts
     */
    public function draw($pdf, $fichinter, $title, $lines, $showaddress, $outputlangs, $withBackground = true)
    {
        global $conf;

        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $color = self::titleColor();

        if ($withBackground) {
            $autoPageBreak = $pdf->getAutoPageBreak();
            $breakMargin = $pdf->getBreakMargin();
            pdf_pagehead($pdf, $outputlangs, $this->page_hauteur);
            $pdf->SetAutoPageBreak($autoPageBreak, $breakMargin);
        }

        $w = 110;
        $posy = $this->marge_haute;
        $posx = $this->page_largeur - $this->marge_droite - $w;

        $pdf->SetTextColor(...$color);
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
        $pdf->SetTextColor(...$color);
        $pdf->MultiCell($w, 3, $outputlangs->convToOutputCharset($title), '', 'R');
        $posy = $pdf->GetY() + 3;

        $pdf->SetFont('', '', $default_font_size - 2);
        foreach (array_values($lines) as $i => $line) {
            $posy += ($i === 0 ? 4 : 3);
            $pdf->SetXY($posx, $posy);
            $pdf->SetTextColor(...$color);
            $pdf->MultiCell($w, 3, $line, '', 'R');
        }

        // Title block taller than in the core templates: move the address frames down
        $addressTop = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? $this->marge_haute + 30 : $this->marge_haute + 32;
        $top_shift = max(0, $pdf->GetY() + 7 - $addressTop);
        $this->followingTop = 42 + $top_shift;

        if (!$showaddress) {
            // Following pages: body below the title block, like the core templates
            $pdf->SetTextColor(0, 0, 0);
            return $this->followingTop;
        }

        $framesTop = $addressTop + $top_shift;
        $hautcadre = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 38 : 40;
        // The grey sender box keeps this height (as on quotes, orders and invoices); only the
        // body moves down when the customer address with the Objektadresse is longer
        $boxHeight = $hautcadre;

        // Recipient: the client of the order (Auftraggeber) followed by the Objektadresse,
        // like on quotes, orders and invoices (ActionsEquipmentmanager::pdf_build_address)
        $recWidth = getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 92 : 100;
        if ($this->page_largeur < 210) {
            $recWidth = 84;
        }
        $carac_client_name = '';
        $carac_client = '';
        $clientHeading = EqmPdfBlackText::addressHeading($outputlangs, 'PdfAddressClient');
        $objectHeading = EqmPdfBlackText::addressHeading($outputlangs, 'ObjectAddress');
        if (empty($fichinter->thirdparty) && $fichinter->socid > 0) {
            $fichinter->fetch_thirdparty();
        }
        if (is_object($fichinter->thirdparty)) {
            $carac_client_name = pdfBuildThirdpartyName($fichinter->thirdparty, $outputlangs);
            $carac_client = pdf_build_address($outputlangs, $this->emetteur, $fichinter->thirdparty, '', 0, 'target', $fichinter);
            $objectAddress = $this->objectAddressText($fichinter->id, $outputlangs);
            if ($objectAddress !== '') {
                $carac_client = rtrim($carac_client)."\n\n".$objectHeading."\n".$objectAddress;
            }

            // Both frames grow when the addresses do not fit
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $needed = 3 + $pdf->getStringHeight($recWidth - 2, $clientHeading);
            $pdf->SetFont('', '', $default_font_size - 1);
            $needed += $pdf->getStringHeight($recWidth - 2, $carac_client_name) + $pdf->getStringHeight($recWidth - 2, $carac_client) + 2;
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

        // Grey sender box, no "Von"/"An" and no frame around the recipient address: the documents
        // go out by e-mail, not in window envelopes (same on quotes, orders and invoices with the
        // templates of the module)
        $pdf->SetTextColor(0, 0, 0);
        if (!getDolGlobalString('MAIN_PDF_NO_SENDER_FRAME')) {
            $pdf->SetFillColor(230, 230, 230);
            $pdf->RoundedRect($posx, $posy, $widthrecbox, $boxHeight, $this->corner_radius, '1234', 'F');
            $pdf->SetTextColor(...$color);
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

        // Recipient address
        if (is_object($fichinter->thirdparty)) {
            $posy = $framesTop;
            $posx = $this->page_largeur - $this->marge_droite - $recWidth;
            if (getDolGlobalString('MAIN_INVERT_SENDER_RECIPIENT')) {
                $posx = $this->marge_gauche;
            }

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(128, 128, 128);
            // Bold headings "Auftraggeber" and "Objektadresse", everything else in normal text, like on
            // quotes, orders and invoices with the templates of the module
            $pdf->SetXY($posx + 2, $posy + 3);
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->MultiCell($recWidth - 2, 4, $clientHeading, 0, 'L');
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetX($posx + 2);
            $pdf->MultiCell($recWidth - 2, 4, $carac_client_name, 0, 'L');
            $posy = $pdf->getY();
            $pdf->SetXY($posx + 2, $posy);
            EqmPdfBlackText::multiCellBoldLine($pdf, $recWidth - 2, 4, $carac_client, $objectHeading, 'L');
        }

        $pdf->SetTextColor(0, 0, 0);

        // Body starts below the frames (core: 90 mm)
        $bodyTop = max(90 + $top_shift, $framesTop + $hautcadre + 8);
        if ($this->showContacts && !empty($fichinter->id)) {
            $bodyTop = $this->drawContacts($pdf, $fichinter, $outputlangs, $bodyTop, $default_font_size);
        }

        return $bodyTop;
    }

    /**
     * Lines across the page between head and body: "Ansprechpartner Auftraggeber" and
     * "Ansprechpartner vor Ort" with name and phone numbers (EqmOrderContacts), each only if known
     *
     * @param TCPDF     $pdf               PDF
     * @param Fichinter $fichinter         Service order
     * @param Translate $outputlangs       Output language
     * @param float     $bodyTop           Body start without the lines
     * @param int       $default_font_size Font size
     * @return float Body start below the lines
     */
    protected function drawContacts($pdf, $fichinter, $outputlangs, $bodyTop, $default_font_size)
    {
        dol_include_once('/equipmentmanager/class/ordercontacts.class.php');
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $contacts = EqmOrderContacts::forServiceOrder($this->db, $fichinter->id);
        $rows = array();
        if ($contacts['client']) {
            $rows[] = array($outputlangs->transnoentities('PdfContactClient'), EqmOrderContacts::documentLine($contacts['client'], $outputlangs));
        }
        if ($contacts['onsite']) {
            $rows[] = array($outputlangs->transnoentities('PdfContactOnsite'), EqmOrderContacts::documentLine($contacts['onsite'], $outputlangs));
        }
        if (empty($rows)) {
            return $bodyTop;
        }

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('', 'B', $default_font_size - 1);
        $labelWidth = 0;
        foreach ($rows as $row) {
            $labelWidth = max($labelWidth, $pdf->GetStringWidth($row[0]) + 2);
        }
        $textWidth = $this->page_largeur - $this->marge_gauche - $this->marge_droite - $labelWidth;
        $y = $bodyTop - 4;
        foreach ($rows as $row) {
            $pdf->SetXY($this->marge_gauche, $y);
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->Cell($labelWidth, 4, $outputlangs->convToOutputCharset($row[0]), 0, 0, 'L');
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->MultiCell($textWidth, 4, $outputlangs->convToOutputCharset($row[1]), 0, 'L');
            $y = max($y + 4.5, $pdf->GetY() + 0.5);
        }

        return $y + 3.5;
    }

    /**
     * Objektadresse of the order as address lines (name, street, zip and town)
     *
     * @param int       $fichinterId Service order id
     * @param Translate $outputlangs Output language
     * @return string Empty if the order has no Objektadresse
     */
    public function objectAddressText($fichinterId, $outputlangs)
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
