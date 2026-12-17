<?php
/* Copyright (C) 2024-2025 Equipment Manager
 * PDF Generator for Checklists v3.0.6
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
dol_include_once('/equipmentmanager/class/pdf_emhead.class.php');

/**
 * Class to generate PDF for Checklists
 */
class pdf_checklist
{
    /** Setup constant with a free text above the footer (empty by default) */
    const FREE_TEXT_CONST = 'EQUIPMENTMANAGER_CHECKLIST_FREE_TEXT';

    /**
     * @var float Lowest position for content, above the footer (measured per document)
     */
    protected $bottomLimit = 272;

    /**
     * @var string Checklist, equipment and order (continuation line without repeated head)
     */
    protected $continuationTitle = '';

    /**
     * @var EqmPdfHead|null Page head, shared with the service report and the letters
     */
    protected $head = null;

    /**
     * @var string Title of the current checklist (head of its continuation pages)
     */
    protected $headTitle = '';

    /**
     * @var array<string> Title block lines of the current checklist
     */
    protected $headLines = array();

    /**
     * @var Fichinter|null Service order of the current checklist
     */
    protected $headIntervention = null;

    /**
     * @var DoliDB Database handler
     */
    public $db;

    /**
     * @var string Error message
     */
    public $error = '';

    /**
     * @var int Page width
     */
    public $page_largeur;

    /**
     * @var int Page height
     */
    public $page_hauteur;

    /**
     * @var array Page format
     */
    public $format;

    /**
     * @var int Left margin
     */
    public $marge_gauche;

    /**
     * @var int Right margin
     */
    public $marge_droite;

    /**
     * @var int Top margin
     */
    public $marge_haute;

    /**
     * @var int Bottom margin
     */
    public $marge_basse;

    /**
     * @var Societe Emitter company
     */
    public $emetteur;

    /**
     * @var Translate Output language object
     */
    private $outputlangs;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $conf, $langs, $mysoc;

        $this->db = $db;

        // Page format
        $formatarray = pdf_getFormat();
        $this->page_largeur = $formatarray['width'];
        $this->page_hauteur = $formatarray['height'];
        $this->format = array($this->page_largeur, $this->page_hauteur);

        // Page margins
        $this->marge_gauche = getDolGlobalInt('MAIN_PDF_MARGIN_LEFT', 10);
        $this->marge_droite = getDolGlobalInt('MAIN_PDF_MARGIN_RIGHT', 10);
        $this->marge_haute = getDolGlobalInt('MAIN_PDF_MARGIN_TOP', 10);
        $this->marge_basse = getDolGlobalInt('MAIN_PDF_MARGIN_BOTTOM', 10);

        // Emitter
        $this->emetteur = $mysoc;
        if (empty($this->emetteur->country_code)) {
            $this->emetteur->country_code = substr($langs->defaultlang, -2);
        }
    }

    /**
     * Convert string to PDF output - decode HTML entities and convert charset
     *
     * @param string $str Input string
     * @return string Converted string
     */
    protected function pdfStr($str)
    {
        if (empty($str)) return '';
        // First decode HTML entities (&uuml; -> ü, &szlig; -> ß, etc.)
        $str = html_entity_decode($str, ENT_QUOTES, 'UTF-8');
        // Then convert to output charset
        return $this->outputlangs->convToOutputCharset($str);
    }

    /**
     * Write the PDF file
     *
     * @param ChecklistResult $checklist Checklist result object
     * @param Equipment $equipment Equipment object
     * @param ChecklistTemplate $template Template with sections and items
     * @param Fichinter $intervention Intervention object
     * @param User $user User object
     * @param Translate $outputlangs Language object
     * @param bool $preview If true, output to browser without saving; if false, save to disk
     * @return string|bool File path on success (or 'preview' in preview mode), false on failure
     */
    public function write_file($checklist, $equipment, $template, $intervention, $user, $outputlangs, $preview = false)
    {
        global $conf, $mysoc, $db;

        if (!is_object($outputlangs)) {
            global $langs;
            $outputlangs = $langs;
        }

        $this->outputlangs = $outputlangs;
        $outputlangs->loadLangs(array("main", "dict", "companies", "equipmentmanager@equipmentmanager"));

        // Load checklist item results
        $checklist->fetchItemResults();

        // Define output directory and filename - only needed for non-preview mode
        $filename = '';
        if (!$preview) {
            $objectref = dol_sanitizeFileName($intervention->ref);
            $dir = $conf->ficheinter->dir_output.'/'.$objectref;
            if (!file_exists($dir)) {
                dol_mkdir($dir);
            }

            // Filename: Checkliste_EquipmentNumber_InterventionRef.pdf
            $safe_equipment_number = dol_sanitizeFileName($equipment->equipment_number);
            $safe_intervention_ref = dol_sanitizeFileName($intervention->ref);
            $filename = $dir.'/Checkliste_'.$safe_equipment_number.'_'.$safe_intervention_ref.'.pdf';
        }

        // Create PDF instance
        $pdf = pdf_getInstance($this->format);
        $default_font_size = pdf_getPDFFontSize($outputlangs);

        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }

        // Use same font as equipmentmanager PDF
        $pdf->SetFont(pdf_getPDFFont($outputlangs));
        $pdf->Open();
        $pdf->SetDrawColor(128, 128, 128);

        $pdf->SetTitle($outputlangs->convToOutputCharset($checklist->ref));
        $pdf->SetSubject($this->pdfStr($outputlangs->transnoentities('ChecklistProtocol')));
        $pdf->SetCreator("Dolibarr ".DOL_VERSION);
        $pdf->SetAuthor($outputlangs->convToOutputCharset($user->getFullName($outputlangs)));

        $pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
        // No auto page break - we handle it manually, above the footer
        $pdf->SetAutoPageBreak(0);
        $this->bottomLimit = EqmPdfFooter::bottomLimit($outputlangs, self::FREE_TEXT_CONST, $intervention);

        // Add first page
        $pdf->AddPage();

        // Draw header
        $posy = $this->_pagehead($pdf, $checklist, $equipment, $template, $intervention, $outputlangs);
        $posy += 5;

        // Draw equipment info box
        $posy = $this->_drawEquipmentInfo($pdf, $equipment, $intervention, $outputlangs, $posy);
        $posy += 5;

        // Draw checklist sections and items (with intervention for defect photos)
        $posy = $this->_drawChecklistContent($pdf, $checklist, $template, $outputlangs, $posy, $intervention);

        // Draw completion info
        $this->_drawResult($pdf, $checklist, $user, $outputlangs, $posy);

        // Footer of the Dolibarr documents (company details, page number)
        EqmPdfFooter::drawAll($pdf, $outputlangs, self::FREE_TEXT_CONST, $intervention);

        // Output PDF
        if ($preview) {
            // Preview mode - output directly to browser without saving
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="Checklist_Preview.pdf"');
            $pdf->Output('', 'I'); // I = inline to browser
            return 'preview';
        } else {
            // Save PDF to disk
            $pdf->Output($filename, 'F');

            if (file_exists($filename)) {
                return $filename;
            }

            $this->error = 'Error creating PDF file';
            return false;
        }
    }

    /**
     * Draw page header: the head of all documents of the module (EqmPdfHead) with the
     * checklist as title and the equipment in the title block, then the Objektadresse
     *
     * @param TCPDF $pdf PDF object
     * @param ChecklistResult $checklist Checklist
     * @param Equipment $equipment Equipment
     * @param ChecklistTemplate $template Template
     * @param Fichinter $intervention Intervention
     * @param Translate $outputlangs Language object
     * @return int Y position after header
     */
    protected function _pagehead(&$pdf, $checklist, $equipment, $template, $intervention, $outputlangs)
    {
        global $db;

        $default_font_size = pdf_getPDFFontSize($outputlangs);
        if ($this->head === null) {
            $this->head = new EqmPdfHead($this->db);
        }

        // Kept for the continuation pages of this checklist
        $template_label = !empty($template->label) ? $template->label : 'Checkliste';
        $this->headTitle = html_entity_decode($outputlangs->trans($template_label), ENT_QUOTES, 'UTF-8');
        $this->headLines = EqmPdfHead::standardLines($this->db, $intervention, $outputlangs, $checklist->date_completion, array(
            'Anlage : '.$outputlangs->convToOutputCharset($equipment->equipment_number),
        ));
        $this->headIntervention = $intervention;
        $this->continuationTitle = $this->pdfStr($this->headTitle).' · Anlage '.$outputlangs->convToOutputCharset($equipment->equipment_number).' · '.$outputlangs->convToOutputCharset($intervention->ref);

        $posy = $this->head->draw($pdf, $intervention, $this->headTitle, $this->headLines, 0, $outputlangs);

        // Objektadresse — the equipment's own fk_address (Objektadresse), falling
        // back to the intervention's thirdparty (Auftraggeber) if none is set.
        $objAddr = '';
        require_once DOL_DOCUMENT_ROOT.'/custom/equipmentmanager/class/equipment.class.php';
        $addrCompany = null;
        if (Equipment::isObjectAddressMigrated() && !empty($equipment->fk_address)) {
            require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
            $addrCompany = new Societe($db);
            if ($addrCompany->fetch($equipment->fk_address) <= 0) {
                $addrCompany = null;
            }
        }
        if ($addrCompany !== null) {
            $objAddr = $addrCompany->name;
            if ($addrCompany->address) $objAddr .= ', ' . $addrCompany->address;
            if ($addrCompany->zip || $addrCompany->town) $objAddr .= ', ' . trim($addrCompany->zip . ' ' . $addrCompany->town);
        } elseif (is_object($intervention->thirdparty)) {
            $tp = $intervention->thirdparty;
            $objAddr = $tp->name;
            if ($tp->address) $objAddr .= ', ' . $tp->address;
            if ($tp->zip || $tp->town) $objAddr .= ', ' . trim($tp->zip . ' ' . $tp->town);
        } elseif (!empty($intervention->socid)) {
            require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
            $soc = new Societe($db);
            $soc->fetch($intervention->socid);
            $objAddr = $soc->name;
            if ($soc->address) $objAddr .= ', ' . $soc->address;
            if ($soc->zip || $soc->town) $objAddr .= ', ' . trim($soc->zip . ' ' . $soc->town);
        }
        if ($objAddr) {
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY($this->marge_gauche, $posy);
            // "Objektadresse:" in bold, the address in normal weight on the same line
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->Write(5, $outputlangs->transnoentities('ObjectAddress').': ');
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->Write(5, $this->pdfStr(str_replace("\n", ' ', $objAddr)));
            $pdf->Ln(5);
            $posy = $pdf->GetY() + 1;
        }

        return $posy;
    }

    /**
     * Draw equipment info box
     *
     * @param TCPDF $pdf PDF object
     * @param Equipment $equipment Equipment
     * @param Fichinter $intervention Intervention
     * @param Translate $outputlangs Language object
     * @param int $posy Current Y position
     * @return int New Y position
     */
    protected function _drawEquipmentInfo(&$pdf, $equipment, $intervention, $outputlangs, $posy)
    {
        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $width      = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
        $colW       = ($width - 6) / 2; // width of each column (3mm gap between)
        $labelW     = 38;               // label part within a column
        $rowH       = 5;
        $innerX     = $this->marge_gauche + 3;

        // Determine optional rows
        $hasBattery = !empty($equipment->battery_install_year);
        $hasSmoke   = !empty($equipment->smoke_detector_install_year) && !empty($equipment->fire_protection);

        // Calculate box height: 2 fixed rows + optional + padding(4)
        $boxHeight = $rowH + $rowH + 4;
        if ($hasBattery) $boxHeight += $rowH;
        if ($hasSmoke)   $boxHeight += $rowH;

        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetFillColor(250, 250, 250);
        $pdf->Rect($this->marge_gauche, $posy, $width, $boxHeight, 'DF');

        $posy += 2;
        $pdf->SetFont('', '', $default_font_size - 1);
        $x2 = $this->marge_gauche + 3 + $colW + 3; // X start of right column

        // --- Row 1: Anlage (Nr.) | Standort ---
        $pdf->SetXY($innerX, $posy);
        $pdf->Cell($labelW, $rowH, 'Anlage:', 0, 0, 'L');
        $pdf->SetFont('', 'B', $default_font_size - 1);
        $pdf->Cell($colW - $labelW, $rowH, $outputlangs->convToOutputCharset($equipment->equipment_number), 0, 0, 'L');
        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->SetXY($x2, $posy);
        $pdf->Cell($labelW, $rowH, $this->pdfStr($outputlangs->transnoentities('LocationNote')).':', 0, 0, 'L');
        $pdf->Cell(0, $rowH, $outputlangs->convToOutputCharset($equipment->location_note), 0, 1, 'L');
        $posy += $rowH;

        // --- Row 3: Hersteller | Bezeichnung ---
        $pdf->SetXY($innerX, $posy);
        $pdf->Cell($labelW, $rowH, $this->pdfStr($outputlangs->transnoentities('Manufacturer')).':', 0, 0, 'L');
        $pdf->Cell($colW - $labelW, $rowH, $outputlangs->convToOutputCharset($equipment->manufacturer), 0, 0, 'L');
        $pdf->SetXY($x2, $posy);
        $pdf->Cell($labelW, $rowH, $this->pdfStr($outputlangs->transnoentities('Label')).':', 0, 0, 'L');
        $pdf->Cell(0, $rowH, $outputlangs->convToOutputCharset($equipment->label), 0, 1, 'L');
        $posy += $rowH;

        // --- Row 4 (optional): Akku Einbau | Wechsel ---
        if ($hasBattery) {
            $batteryDate = ($equipment->battery_install_month ? sprintf('%02d', $equipment->battery_install_month).'/' : '') . $equipment->battery_install_year;
            $pdf->SetXY($innerX, $posy);
            $pdf->Cell($labelW, $rowH, 'Akku Einbau:', 0, 0, 'L');
            $pdf->Cell($colW - $labelW, $rowH, $batteryDate, 0, 0, 'L');
            if (!empty($equipment->battery_replacement_cycle)) {
                $pdf->SetXY($x2, $posy);
                $pdf->Cell($labelW, $rowH, 'Akku Wechsel:', 0, 0, 'L');
                $pdf->Cell(0, $rowH, 'alle ' . $equipment->battery_replacement_cycle . ' Jahre', 0, 1, 'L');
            } else {
                $pdf->Ln($rowH);
            }
            $posy += $rowH;
        }

        // --- Row 5 (optional): Rauchmelder Einbau | Wechsel ---
        if ($hasSmoke) {
            $smokeDate = ($equipment->smoke_detector_install_month ? sprintf('%02d', $equipment->smoke_detector_install_month).'/' : '') . $equipment->smoke_detector_install_year;
            $pdf->SetXY($innerX, $posy);
            $pdf->Cell($labelW, $rowH, 'Rauchmelder Einbau:', 0, 0, 'L');
            $pdf->Cell($colW - $labelW, $rowH, $smokeDate, 0, 0, 'L');
            if (!empty($equipment->smoke_detector_replacement_cycle)) {
                $pdf->SetXY($x2, $posy);
                $pdf->Cell($labelW, $rowH, 'Rauchmelder Wechsel:', 0, 0, 'L');
                $pdf->Cell(0, $rowH, 'alle ' . $equipment->smoke_detector_replacement_cycle . ' Jahre', 0, 1, 'L');
            } else {
                $pdf->Ln($rowH);
            }
            $posy += $rowH;
        }

        $posy += 5;
        return $posy;
    }

    /**
     * Draw checklist content: one table per section (check point | result | notes), rows
     * as high as their longest text, defect photos below the row
     *
     * @param TCPDF $pdf PDF object
     * @param ChecklistResult $checklist Checklist
     * @param ChecklistTemplate $template Template
     * @param Translate $outputlangs Language object
     * @param int $posy Current Y position
     * @param Fichinter|null $intervention Intervention object (for photo path)
     * @return int New Y position
     */
    protected function _drawChecklistContent(&$pdf, $checklist, $template, $outputlangs, $posy, $intervention = null)
    {
        global $conf;

        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $width = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
        // Column widths: Checkpoint narrower, Notes wider for customer remarks
        $cols = array(
            'label' => $width * 0.45,  // Prüfpunkt
            'result' => $width * 0.15, // Ergebnis (OK/Mangel/N.V.)
            'note' => $width * 0.40,   // Anmerkungen (wichtig für Kunden)
        );
        $photoHeight = 30;

        // Get intervention ref for defect photo path
        $intervention_ref = '';
        if ($intervention) {
            $intervention_ref = $intervention->ref;
        }

        $pdf->SetDrawColor(200, 200, 200);

        foreach ($template->sections as $section) {
            // Section bar, column heads and at least one row on the same page
            if ($posy + 25 > $this->bottomLimit) {
                $posy = $this->_continuationPage($pdf, $outputlangs);
            }

            $sectionLabel = $this->pdfStr($outputlangs->trans($section->label));
            $posy = $this->_drawSectionHead($pdf, $outputlangs, $posy, $sectionLabel, $cols);

            foreach ($section->items as $item) {
                $item_result = isset($checklist->item_results[$item->id]) ? $checklist->item_results[$item->id] : array();
                $answer = isset($item_result['answer']) ? $item_result['answer'] : '';
                $answer_text = isset($item_result['answer_text']) ? $item_result['answer_text'] : '';
                $note = isset($item_result['note']) ? $item_result['note'] : '';
                $photo = isset($item_result['photo']) ? $item_result['photo'] : '';

                // Result text and colour
                $color = array(0, 0, 0);
                if ($item->answer_type == 'info') {
                    $display_answer = $this->pdfStr($answer_text);
                } elseif ($item->answer_type == 'number') {
                    if ($answer !== '' && $answer !== null) {
                        $display_answer = $outputlangs->convToOutputCharset($answer).' N';
                        $tmax = isset($item->threshold_max) ? $item->threshold_max : null;
                        if ($tmax !== null) {
                            $color = ((float) $answer <= (float) $tmax) ? array(0, 128, 0) : array(200, 0, 0);
                        }
                    } else {
                        $display_answer = '-';
                    }
                } elseif ($answer == 'ok' || $answer == 'ja') {
                    $display_answer = $this->pdfStr($outputlangs->trans('Answer'.ucfirst($answer)));
                    $color = array(0, 128, 0); // Green
                } elseif ($answer == 'mangel' || $answer == 'nein') {
                    $display_answer = $this->pdfStr($outputlangs->trans('Answer'.ucfirst($answer)));
                    $color = array(200, 0, 0); // Red
                } elseif ($answer == 'nv') {
                    $display_answer = $this->pdfStr($outputlangs->trans('AnswerNv'));
                    $color = array(128, 128, 128); // Gray
                } else {
                    $display_answer = '-';
                }

                $cells = array(
                    'label' => $this->pdfStr($outputlangs->trans($item->label)),
                    'result' => $display_answer,
                    'note' => $this->pdfStr($note),
                );

                // Row as high as its longest text (long check points and notes wrap)
                $pdf->SetFont('', '', $default_font_size - 2);
                $row_height = 6;
                foreach ($cells as $key => $text) {
                    if ($text !== '') {
                        $row_height = max($row_height, $pdf->getStringHeight($cols[$key], $text) + 1.5);
                    }
                }

                $photo_path = '';
                if (!empty($photo) && $answer == 'mangel' && !empty($intervention_ref)) {
                    $photo_path = $conf->ficheinter->dir_output.'/'.dol_sanitizeFileName($intervention_ref).'/defect_photos/'.$photo;
                    if (!file_exists($photo_path)) {
                        $photo_path = '';
                    }
                }

                // Row (and its photo) on one page; section and column heads are repeated
                $needed_space = $row_height + ($photo_path ? $photoHeight + 4 : 0);
                if ($posy + $needed_space > $this->bottomLimit) {
                    $posy = $this->_continuationPage($pdf, $outputlangs);
                    $posy = $this->_drawSectionHead($pdf, $outputlangs, $posy, $sectionLabel.' ('.$this->pdfStr($outputlangs->transnoentities('ChecklistContinued')).')', $cols);
                    $pdf->SetFont('', '', $default_font_size - 2);
                }

                $x = $this->marge_gauche;
                foreach ($cells as $key => $text) {
                    $pdf->SetTextColor(...($key === 'result' ? $color : array(0, 0, 0)));
                    $align = ($key === 'result') ? 'C' : 'L';
                    $pdf->MultiCell($cols[$key], $row_height, $text, 1, $align, false, 0, $x, $posy, true, 0, false, true, $row_height, 'M');
                    $x += $cols[$key];
                }
                $pdf->SetTextColor(0, 0, 0);
                $posy += $row_height;

                // Defect photo below the row (only for 'mangel' answers)
                if ($photo_path) {
                    $posy += 2;
                    $pdf->SetFont('', 'I', $default_font_size - 2);
                    $pdf->SetXY($this->marge_gauche + 5, $posy);
                    $pdf->Cell(30, 4, $this->pdfStr($outputlangs->transnoentities('DefectPhoto')).':', 0, 0, 'L');

                    // Photo max 50 x 30 mm, aspect ratio kept
                    $pdf->Image($photo_path, $this->marge_gauche + 35, $posy, 50, $photoHeight, '', '', '', false, 150, '', false, false, 1, 'LT', false, false);
                    $posy += $photoHeight + 2;
                    $pdf->SetFont('', '', $default_font_size - 2);
                }
            }

            $posy += 4;
        }

        return $posy;
    }

    /**
     * Section bar and column heads of a section table
     *
     * @param TCPDF     $pdf         PDF object
     * @param Translate $outputlangs Language object
     * @param float     $posy        Y position
     * @param string    $label       Section label (output charset)
     * @param array     $cols        Column widths (label, result, note)
     * @return float Y below the heads
     */
    protected function _drawSectionHead(&$pdf, $outputlangs, $posy, $label, $cols)
    {
        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $width = $cols['label'] + $cols['result'] + $cols['note'];

        $pdf->SetFont('', 'B', $default_font_size);
        $pdf->SetFillColor(220, 220, 220);
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetXY($this->marge_gauche, $posy);
        $pdf->Cell($width, 7, $label, 1, 1, 'L', true);
        $posy += 8;

        $pdf->SetFont('', 'B', $default_font_size - 2);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetXY($this->marge_gauche, $posy);
        $pdf->Cell($cols['label'], 5, $this->pdfStr($outputlangs->transnoentities('CheckPoint')), 1, 0, 'L', true);
        $pdf->Cell($cols['result'], 5, $this->pdfStr($outputlangs->transnoentities('Result')), 1, 0, 'C', true);
        $pdf->Cell($cols['note'], 5, $this->pdfStr($outputlangs->transnoentities('Notes')), 1, 1, 'L', true);

        return $posy + 5;
    }

    /**
     * New page for a checklist that does not fit on one page: head of the following pages
     * (logo, title block with the equipment), unless MAIN_PDF_DONOTREPEAT_HEAD is set - then
     * only a line saying which checklist continues here
     *
     * @param TCPDF     $pdf         PDF object
     * @param Translate $outputlangs Language object
     * @return float Y position for the content
     */
    protected function _continuationPage(&$pdf, $outputlangs)
    {
        $pdf->AddPage();
        if (!getDolGlobalString('MAIN_PDF_DONOTREPEAT_HEAD') && $this->head !== null) {
            $posy = $this->head->draw($pdf, $this->headIntervention, $this->headTitle, $this->headLines, 0, $outputlangs);
            $pdf->SetTextColor(0, 0, 0);
            return $posy;
        }

        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $width = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
        $posy = $this->marge_haute;
        $pdf->SetFont('', 'B', $default_font_size - 1);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetXY($this->marge_gauche, $posy);
        $pdf->Cell($width, 5, $this->continuationTitle.' ('.$this->pdfStr($outputlangs->transnoentities('ChecklistContinued')).')', 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->Line($this->marge_gauche, $posy + 6, $this->marge_gauche + $width, $posy + 6);

        return $posy + 9;
    }

    /**
     * Draw completion info (no signature needed - service report is signed)
     * On a continuation page only if the line no longer fits above the footer
     *
     * @param TCPDF $pdf PDF object
     * @param ChecklistResult $checklist Checklist
     * @param User $user User
     * @param Translate $outputlangs Language object
     * @param int $posy Current Y position
     * @return void
     */
    protected function _drawResult(&$pdf, $checklist, $user, $outputlangs, $posy)
    {
        global $db;

        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $width = $this->page_largeur - $this->marge_gauche - $this->marge_droite;

        // Small gap
        $posy += 5;
        if ($posy + 5 > $this->bottomLimit) {
            $posy = $this->_continuationPage($pdf, $outputlangs);
        }

        // Load technician info
        $technician = new User($db);
        $technician->fetch($checklist->fk_user_completion);

        // Simple completion info line
        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->SetXY($this->marge_gauche, $posy);

        $completion_text = $this->pdfStr($outputlangs->transnoentities('CompletedBy')).': ';
        $completion_text .= $outputlangs->convToOutputCharset($technician->getFullName($outputlangs));
        $completion_text .= ' - '.dol_print_date($checklist->date_completion, 'dayhour');

        $pdf->Cell($width, 5, $completion_text, 0, 1, 'L');
    }

    /**
     * Write combined PDF with all checklists for an intervention
     *
     * @param Fichinter $intervention Intervention object
     * @param User $user User object
     * @param Translate $outputlangs Language object
     * @param bool $preview If true, output to browser; if false, save to disk
     * @return string|bool File path on success (or 'preview' in preview mode), false on failure
     */
    public function write_combined_file($intervention, $user, $outputlangs, $preview = false)
    {
        global $conf, $mysoc, $db;

        if (!is_object($outputlangs)) {
            global $langs;
            $outputlangs = $langs;
        }

        $this->outputlangs = $outputlangs;
        $outputlangs->loadLangs(array("main", "dict", "companies", "equipmentmanager@equipmentmanager"));

        // Get all equipment linked to this intervention with completed checklists
        dol_include_once('/equipmentmanager/class/equipment.class.php');
        dol_include_once('/equipmentmanager/class/checklistresult.class.php');
        dol_include_once('/equipmentmanager/class/checklisttemplate.class.php');

        $sql = "SELECT DISTINCT e.rowid as equipment_id, cr.rowid as checklist_id";
        $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
        $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_checklist_results cr ON cr.fk_equipment = e.rowid AND cr.fk_intervention = l.fk_intervention";
        $sql .= " WHERE l.fk_intervention = ".(int)$intervention->id;
        $sql .= " AND l.link_type = 'maintenance'";
        $sql .= " AND cr.status = 1"; // Only completed checklists
        $sql .= " ORDER BY e.equipment_number ASC";

        $resql = $db->query($sql);
        if (!$resql) {
            $this->error = $db->lasterror();
            return false;
        }

        $checklists_data = array();

        while ($obj = $db->fetch_object($resql)) {
            $equipment = new Equipment($db);
            $equipment->fetch($obj->equipment_id);

            $checklist = new ChecklistResult($db);
            $checklist->fetch($obj->checklist_id);
            $checklist->fetchItemResults();

            // Equipment type mapping - some types share the same checklist template
            $type_mapping = array(
                'hold_open' => 'fire_door_fsa',  // Feststellanlage = FSA Template
            );
            $template_type = $equipment->equipment_type;
            if (isset($type_mapping[$template_type])) {
                $template_type = $type_mapping[$template_type];
            }

            $template = new ChecklistTemplate($db);
            if ($template->fetchByEquipmentType($template_type) > 0) {
                $template->fetchSectionsWithItems();
            }

            $checklists_data[] = array(
                'equipment' => $equipment,
                'checklist' => $checklist,
                'template' => $template
            );
        }
        $db->free($resql);

        if (empty($checklists_data)) {
            $this->error = 'Keine abgeschlossenen Checklisten gefunden';
            return false;
        }

        // Define output directory and filename
        $filename = '';
        if (!$preview) {
            $objectref = dol_sanitizeFileName($intervention->ref);
            $dir = $conf->ficheinter->dir_output.'/'.$objectref;
            if (!file_exists($dir)) {
                dol_mkdir($dir);
            }
            $filename = $dir.'/Checklisten_'.$objectref.'.pdf';
        }

        // Create PDF instance
        $pdf = pdf_getInstance($this->format);
        $default_font_size = pdf_getPDFFontSize($outputlangs);

        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }

        $pdf->SetFont(pdf_getPDFFont($outputlangs));
        $pdf->Open();
        $pdf->SetDrawColor(128, 128, 128);

        $pdf->SetTitle($outputlangs->convToOutputCharset($intervention->ref.' - Checklisten'));
        $pdf->SetSubject($this->pdfStr($outputlangs->transnoentities('ChecklistProtocol')));
        $pdf->SetCreator("Dolibarr ".DOL_VERSION);
        $pdf->SetAuthor($outputlangs->convToOutputCharset($user->getFullName($outputlangs)));

        $pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
        $pdf->SetAutoPageBreak(0);
        $this->bottomLimit = EqmPdfFooter::bottomLimit($outputlangs, self::FREE_TEXT_CONST, $intervention);

        dol_syslog("write_combined_file: Generating PDF for ".count($checklists_data)." checklists", LOG_DEBUG);

        // Generate each checklist
        foreach ($checklists_data as $index => $data) {
            // Skip if template has no sections
            if (empty($data['template']->sections)) {
                dol_syslog("write_combined_file: Skipping index $index - no template sections", LOG_WARNING);
                continue;
            }
            dol_syslog("write_combined_file: Generating PDF page for index $index, equipment ".$data['equipment']->id, LOG_DEBUG);

            // Add new page for each checklist
            $pdf->AddPage();

            // Draw header
            $posy = $this->_pagehead($pdf, $data['checklist'], $data['equipment'], $data['template'], $intervention, $outputlangs);
            $posy += 5;

            // Draw equipment info box
            $posy = $this->_drawEquipmentInfo($pdf, $data['equipment'], $intervention, $outputlangs, $posy);
            $posy += 5;

            // Draw checklist sections and items (with intervention for defect photos)
            $posy = $this->_drawChecklistContent($pdf, $data['checklist'], $data['template'], $outputlangs, $posy, $intervention);

            // Draw completion info
            $this->_drawResult($pdf, $data['checklist'], $user, $outputlangs, $posy);
        }

        // Footer of the Dolibarr documents (company details, page number)
        EqmPdfFooter::drawAll($pdf, $outputlangs, self::FREE_TEXT_CONST, $intervention);

        // Output PDF
        if ($preview) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="Checklisten.pdf"');
            $pdf->Output('', 'I');
            return 'preview';
        } else {
            $pdf->Output($filename, 'F');

            if (file_exists($filename)) {
                return $filename;
            }

            $this->error = 'Error creating PDF file';
            return false;
        }
    }
}
