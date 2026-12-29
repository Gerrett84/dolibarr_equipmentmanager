<?php
/* Copyright (C) 2024 Equipment Manager
 * PDF Template for Fichinter with Equipment Details v1.6.3
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/fichinter/modules_fichinter.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/interventiondetail.class.php');
dol_include_once('/equipmentmanager/class/interventionmaterial.class.php');
dol_include_once('/equipmentmanager/class/defectmaterial.class.php');
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
dol_include_once('/equipmentmanager/class/pdf_emhead.class.php');

/**
 * Class to generate PDF for Fichinter with Equipment Manager details
 */
class pdf_equipmentmanager extends ModelePDFFicheinter
{
    /**
     * @var DoliDB Database handler
     */
    public $db;

    /**
     * @var string model name
     */
    public $name;

    /**
     * @var string model description (short)
     */
    public $description;

    /**
     * @var int     Save the name of generated file as the main doc when generating a doc with this template
     */
    public $update_main_doc_field;

    /**
     * @var string document type
     */
    public $type;

    /**
     * Dolibarr version of the loaded document
     * @var string
     */
    public $version = 'dolibarr';

    /**
     * Lowest position for content on a page, above the footer (set in write_file)
     * @var float
     */
    protected $bottomLimit = 272;

    /** Space needed below the last section for the signatures (10 mm gap + 45 mm block) */
    const SIGNATURE_SPACE = 55;

    /**
     * Page head shared with the letters and checklists
     * @var EqmPdfHead|null
     */
    protected $head = null;

    /**
     * Body start on following pages (below their head)
     * @var float
     */
    protected $pageTop = 15;

    /**
     * Pages that already have their head (others get it at the end)
     * @var array<int,bool>
     */
    protected $headedPages = array();

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $conf, $langs, $mysoc;

        $this->db = $db;
        $this->name = "equipmentmanager";
        $this->description = "Equipment Manager PDF Template";
        $this->update_main_doc_field = 1;
        $this->type = 'pdf';

        // Page format - use pdf_getFormat() like core templates
        $formatarray = pdf_getFormat();
        $this->page_largeur = $formatarray['width'];
        $this->page_hauteur = $formatarray['height'];
        $this->format = array($this->page_largeur, $this->page_hauteur);

        // Page margins
        $this->marge_gauche = getDolGlobalInt('MAIN_PDF_MARGIN_LEFT', 10);
        $this->marge_droite = getDolGlobalInt('MAIN_PDF_MARGIN_RIGHT', 10);
        $this->marge_haute = getDolGlobalInt('MAIN_PDF_MARGIN_TOP', 10);
        $this->marge_basse = getDolGlobalInt('MAIN_PDF_MARGIN_BOTTOM', 10);
        $this->corner_radius = getDolGlobalInt('MAIN_PDF_FRAME_CORNER_RADIUS', 0);

        $this->option_logo = 1;
        $this->option_multilang = 1;
        $this->option_freetext = 1;
        $this->option_draft_watermark = 1;

        $this->franchise = !empty($mysoc->tva_assuj);

        $this->tva = array();
        $this->localtax1 = array();
        $this->localtax2 = array();
        $this->atleastonediscount = 0;

        // Get source company (emetteur)
        if ($mysoc === null) {
            dol_syslog(get_class($this).'::__construct() Global $mysoc should not be null.', LOG_ERR);
            return;
        }
        $this->emetteur = $mysoc;
        if (empty($this->emetteur->country_code)) {
            $this->emetteur->country_code = substr($langs->defaultlang, -2);
        }
    }

    /**
     * Write the PDF file
     *
     * @param Fichinter $object Object fichinter
     * @param Translate $outputlangs Lang object for output language
     * @param string $srctemplatepath Full path of source filename for generator using a template file
     * @param int $hidedetails Do not show line details
     * @param int $hidedesc Do not show desc
     * @param int $hideref Do not show ref
     * @return int 1=OK, 0=KO
     */
    public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
    {
        global $user, $langs, $conf, $mysoc, $db, $hookmanager;

        if (!is_object($outputlangs)) {
            $outputlangs = $langs;
        }

        $outputlangs->loadLangs(array("main", "dict", "companies", "interventions", "equipmentmanager@equipmentmanager"));

        // Definition of $dir and $file
        if ($object->specimen) {
            $dir = $conf->ficheinter->dir_output;
            $file = $dir."/SPECIMEN.pdf";
        } else {
            $objectref = dol_sanitizeFileName($object->ref);
            $dir = $conf->ficheinter->dir_output."/".$objectref;
            $file = $dir."/".$objectref.".pdf";
        }

        if (!file_exists($dir)) {
            if (dol_mkdir($dir) < 0) {
                $this->error = $langs->transnoentities("ErrorCanNotCreateDir", $dir);
                return 0;
            }
        }

        if (file_exists($dir)) {
            // Add pdfgeneration hook
            if (!is_object($hookmanager)) {
                include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
                $hookmanager = new HookManager($this->db);
            }
            $hookmanager->initHooks(array('pdfgeneration'));
            $parameters = array('file' => $file, 'object' => $object, 'outputlangs' => $outputlangs);
            global $action;
            $reshook = $hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action);

            // Create PDF
            $pdf = pdf_getInstance($this->format);
            $default_font_size = pdf_getPDFFontSize($outputlangs);
            $heightforinfotot = 40;
            $heightforfreetext = (isset($conf->global->MAIN_PDF_FREETEXT_HEIGHT) ? $conf->global->MAIN_PDF_FREETEXT_HEIGHT : 5);
            $heightforfooter = $this->marge_basse + 8;

            if (class_exists('TCPDF')) {
                $pdf->setPrintHeader(false);
                $pdf->setPrintFooter(false);
            }
            $pdf->SetFont(pdf_getPDFFont($outputlangs));

            $pdf->Open();
            $pagenb = 0;
            $pdf->SetDrawColor(128, 128, 128);

            $pdf->SetTitle($outputlangs->convToOutputCharset($object->ref));
            $pdf->SetSubject($outputlangs->transnoentities("Intervention"));
            $pdf->SetCreator("Dolibarr ".DOL_VERSION);
            $pdf->SetAuthor($outputlangs->convToOutputCharset($user->getFullName($outputlangs)));
            $pdf->SetKeywords($outputlangs->convToOutputCharset($object->ref)." ".$outputlangs->transnoentities("Intervention"));
            if (!empty($conf->global->MAIN_DISABLE_PDF_COMPRESSION)) {
                $pdf->SetCompression(false);
            }

            $pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
            // Footer of the Dolibarr documents on every page: content (also automatic page
            // breaks of long texts) stays above it
            $this->bottomLimit = EqmPdfFooter::bottomLimit($outputlangs, 'FICHINTER_FREE_TEXT', $object);
            $pdf->SetAutoPageBreak(1, $this->page_hauteur - $this->bottomLimit);

            // New page
            $pdf->AddPage();
            if (!empty($tplidx)) {
                $pdf->useTemplate($tplidx);
            }
            $pagenb++;
            $this->head = null;
            $bodyTop = $this->_pagehead($pdf, $object, 1, $outputlangs);
            $this->headedPages = array(1 => true);
            $this->pageTop = getDolGlobalString('MAIN_PDF_DONOTREPEAT_HEAD') ? $this->marge_haute + 5 : $this->head->followingTop;
            // Automatic page breaks (long texts) continue below the head of the following pages
            $pdf->SetTopMargin($this->pageTop);
            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetTextColor(0, 0, 0);

            $curY = $bodyTop;

            // Get linked equipments with link_type
            $sql = "SELECT fk_equipment, link_type FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
            $sql .= " WHERE fk_intervention = ".(int)$object->id;
            $sql .= " ORDER BY rowid ASC";

            $resql = $this->db->query($sql);
            $equipment_list = array();

            if ($resql) {
                $num = $this->db->num_rows($resql);
                for ($i = 0; $i < $num; $i++) {
                    $obj = $this->db->fetch_object($resql);
                    $equipment = new Equipment($this->db);
                    if ($equipment->fetch($obj->fk_equipment) > 0) {
                        $equipment->link_type = $obj->link_type;
                        $equipment_list[] = $equipment;
                    }
                }
                $this->db->free($resql);
            }

            // v6.3.2: equipment without an entry is not printed (material or recommendations
            // for it count as well)
            $equipment_list = array_values(array_filter($equipment_list, function ($equipment) use ($object) {
                $helper = new InterventionDetail($this->db);
                $withDuration = in_array($equipment->link_type, array('service', 'montage'));
                foreach ($helper->fetchAllByInterventionEquipment($object->id, $equipment->id) as $entry) {
                    if (self::entryHasContent($entry, $withDuration) || trim((string) $entry->recommendations) !== '') {
                        return true;
                    }
                }
                return count(InterventionMaterial::fetchAllForEquipment($this->db, $object->id, $equipment->id)) > 0;
            }));

            // Check for general entries (without equipment)
            $generalDetailHelper = new InterventionDetail($this->db);
            $generalEntries = $generalDetailHelper->fetchAllByInterventionEquipment($object->id, null);
            $hasGeneralEntries = false;
            foreach ($generalEntries as $entry) {
                if (self::entryHasContent($entry, true) || trim((string) $entry->recommendations) !== '') {
                    $hasGeneralEntries = true;
                }
            }

            // Display equipment sections
            if (count($equipment_list) > 0 || $hasGeneralEntries) {
                $total_material = 0;
                $total_duration = 0;
                $equipment_count = count($equipment_list);

                // Render work text (public note, else description) as separate box BEFORE equipment sections
                if ($this->_getWorkText($object) !== '') {
                    $curY = $this->_renderDescriptionBox($pdf, $object, $curY, $outputlangs, $default_font_size);
                }

                foreach ($equipment_list as $index => $equipment) {
                    $is_first = ($index === 0);  // First equipment (but description already rendered)
                    $is_last = ($index === $equipment_count - 1) && !$hasGeneralEntries;

                    // Load ALL equipment detail entries (v1.7 - multiple entries)
                    $detailHelper = new InterventionDetail($this->db);
                    $entries = $detailHelper->fetchAllByInterventionEquipment($object->id, $equipment->id);

                    // Sort entries by date (oldest first for PDF display)
                    usort($entries, function($a, $b) {
                        return $a->work_date - $b->work_date;
                    });

                    // Load materials
                    $materials = InterventionMaterial::fetchAllForEquipment($this->db, $object->id, $equipment->id);

                    // Calculate material total for this equipment
                    $equipment_material_total = InterventionMaterial::getTotalForEquipment($this->db, $object->id, $equipment->id);
                    $total_material += $equipment_material_total;

                    // Add work duration only for service entries
                    if (in_array($equipment->link_type, array('service', 'montage'))) {
                        $equipment_duration = $detailHelper->getTotalDuration($object->id, $equipment->id);
                        $total_duration += $equipment_duration;
                    }

                    // Estimate space needed for this equipment section (compact calculation)
                    $estimated_height = 15; // Base: title + type/location
                    foreach ($entries as $entry) {
                        $estimated_height += 7; // Date/duration row
                        if ($entry->work_done) {
                            $lines = max(1, ceil(strlen($entry->work_done) / 100));
                            $estimated_height += 5 + ($lines * 4);
                        }
                        if ($entry->issues_found) {
                            $lines = max(1, ceil(strlen($entry->issues_found) / 100));
                            $estimated_height += 5 + ($lines * 4);
                        }
                        // Add space for photo if exists
                        if (!empty($entry->photo)) {
                            $estimated_height += 35; // 30mm photo + 5mm margin
                        }
                    }
                    // Check for recommendations
                    foreach ($entries as $entry) {
                        if (!empty($entry->recommendations)) {
                            $lines = max(1, ceil(strlen($entry->recommendations) / 100));
                            $estimated_height += 5 + ($lines * 4);
                            break;
                        }
                    }
                    if (count($materials) > 0) {
                        $estimated_height += 6 + (count($materials) * 5);
                    }

                    // Available space on page (above the footer)
                    $available_space = $this->bottomLimit - $curY;

                    // Last section: keep room for the signatures below it (same limit as the
                    // placement of the signatures after the summary)
                    $signatureSpace = $is_last ? self::SIGNATURE_SPACE : 0;
                    $total_needed = $estimated_height + $signatureSpace;

                    // Add new page if section (+ signature for last) won't fit
                    if ($available_space < $total_needed) {
                        $curY = $this->_newPage($pdf, $object, $outputlangs);
                        $pagenb++;
                    }

                    // Render equipment section with all entries
                    $curY = $this->_renderEquipmentSection($pdf, $equipment, $entries, $materials, $equipment_material_total, $curY, $outputlangs, $default_font_size, $is_first, $is_last, $total_duration, $object);
                }

                // Render general entries section (v4.2 - entries without equipment)
                if ($hasGeneralEntries) {
                    // Sort entries by date (oldest first)
                    usort($generalEntries, function($a, $b) {
                        return $a->work_date - $b->work_date;
                    });

                    // Load materials for general entries (fk_equipment IS NULL)
                    $generalMaterials = InterventionMaterial::fetchAllForEquipment($this->db, $object->id, null);
                    $generalMaterialTotal = InterventionMaterial::getTotalForEquipment($this->db, $object->id, null);
                    $total_material += $generalMaterialTotal;

                    // Add duration from general entries
                    $generalDuration = $generalDetailHelper->getTotalDuration($object->id, null);
                    $total_duration += $generalDuration;

                    // Estimate height needed
                    $estimated_height = 15;
                    foreach ($generalEntries as $entry) {
                        $estimated_height += 7;
                        if ($entry->work_done) {
                            $lines = max(1, ceil(strlen($entry->work_done) / 100));
                            $estimated_height += 5 + ($lines * 4);
                        }
                        if ($entry->issues_found) {
                            $lines = max(1, ceil(strlen($entry->issues_found) / 100));
                            $estimated_height += 5 + ($lines * 4);
                        }
                        if (!empty($entry->photo)) {
                            $estimated_height += 35;
                        }
                    }
                    if (count($generalMaterials) > 0) {
                        $estimated_height += 6 + (count($generalMaterials) * 5);
                    }

                    $available_space = $this->bottomLimit - $curY;
                    $signatureSpace = self::SIGNATURE_SPACE;

                    if ($available_space < $estimated_height + $signatureSpace) {
                        $curY = $this->_newPage($pdf, $object, $outputlangs);
                        $pagenb++;
                    }

                    // Render general entries section
                    $curY = $this->_renderGeneralEntriesSection($pdf, $generalEntries, $generalMaterials, $generalMaterialTotal, $curY, $outputlangs, $default_font_size, (count($equipment_list) === 0), $object);
                }

                // Add summary table after all equipment sections
                if ($total_duration > 0) {
                    $curY = $pdf->GetY() + 5;

                    // Calculate duration text
                    $hours = floor($total_duration / 60);
                    $minutes = $total_duration % 60;
                    $duration_text = $hours." Std.";
                    if ($minutes > 0) {
                        $duration_text .= " ".$minutes." min.";
                    }

                    // Summary in full-width table - same font size as description
                    $pdf->SetFont('', '', $default_font_size - 1);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetDrawColor(0, 0, 0);

                    // Draw full-width table with border
                    $leftMargin = $this->marge_gauche;
                    $rightMargin = $this->marge_droite;
                    $pageWidth = $this->page_largeur;
                    $summaryWidth = $pageWidth - $leftMargin - $rightMargin;

                    // Set cell padding for summary table
                    $pdf->SetCellPadding(1);

                    $pdf->SetXY($leftMargin, $curY);
                    $pdf->Cell($summaryWidth, 5, "Gesamtdauer: ".$duration_text, 1, 1, 'R');

                    // Reset cell padding
                    $pdf->SetCellPadding(0);

                    $curY = $pdf->GetY();
                }
            }

            // Signature section - DYNAMIC position: directly below last content
            $signatureHeight = 45; // label (5) + box (25) + text (4) + buffer
            $contentY = $pdf->GetY();
            $signatureY = $contentY + 10;
            if ($signatureY + $signatureHeight > $this->bottomLimit) {
                // Doesn't fit: new page, signatures at the bottom of it (above the footer)
                $this->_newPage($pdf, $object, $outputlangs);
                $pagenb++;
                $signatureY = $this->bottomLimit - $signatureHeight;
            }

            $this->_renderSignatures($pdf, $object, $signatureY, $outputlangs, $default_font_size);

            // Pages opened by an automatic page break (very long texts) get their head now,
            // without the background image: that would cover the content
            if (!getDolGlobalString('MAIN_PDF_DONOTREPEAT_HEAD')) {
                for ($i = 2; $i <= $pdf->getNumPages(); $i++) {
                    if (empty($this->headedPages[$i])) {
                        $pdf->setPage($i);
                        $pdf->SetAutoPageBreak(false, 0);
                        $this->_pagehead($pdf, $object, 0, $outputlangs, false);
                    }
                }
                $pdf->lastPage();
            }

            // Footer of the Dolibarr documents (company details, page number) on every page
            EqmPdfFooter::drawAll($pdf, $outputlangs, 'FICHINTER_FREE_TEXT', $object);

            $pdf->Close();
            $pdf->Output($file, 'F');

            // Save actual signature Y position so processSignature can overlay the customer signature
            if (!$object->specimen) {
                file_put_contents($dir.'/'.$objectref.'.sigpos.json', json_encode(['y' => $signatureY]));
            }

            // Add pdfgeneration hook
            $hookmanager->initHooks(array('pdfgeneration'));
            $parameters = array('file' => $file, 'object' => $object, 'outputlangs' => $outputlangs);
            global $action;
            $reshook = $hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action);

            if (!empty($conf->global->MAIN_UMASK)) {
                @chmod($file, octdec($conf->global->MAIN_UMASK));
            }

            // Generate internal defect report PDF (v4.2)
            if (!$object->specimen) {
                $this->_generateDefectReport($object, $outputlangs, $dir, $objectref);

                // Completion notice (Fertigstellungsmitteilung) for Montage equipment without
                // an on-site acceptance (v6.3); also removes a notice that is no longer wanted
                try {
                    dol_include_once('/equipmentmanager/class/pdf_completionnotice.class.php');
                    $notice = new pdf_completionnotice($this->db);
                    if ($notice->write_file($object, $outputlangs) < 0) {
                        dol_syslog('EquipmentManager completion notice: '.$notice->error, LOG_WARNING);
                    }
                } catch (Throwable $e) {
                    dol_syslog('EquipmentManager completion notice: '.$e->getMessage(), LOG_ERR);
                }
            }

            $this->result = array('fullpath' => $file);

            return 1;
        } else {
            $this->error = $langs->transnoentities("ErrorCanNotCreateDir", $dir);
            return 0;
        }
    }

    /**
     * Show page header: the head of all documents of the module (EqmPdfHead), like the core
     * templates - logo and title block, on the first page the sender and recipient frames
     *
     * @param TCPDF $pdf PDF object
     * @param Fichinter $object Object fichinter
     * @param int $showaddress Show address (1=yes, 0=no)
     * @param Translate $outputlangs Output language object
     * @param bool $withBackground Background image of the PDF setup (only on an empty page)
     * @return float Position where the body starts
     */
    protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $withBackground = true)
    {
        if ($this->head === null) {
            $this->head = new EqmPdfHead($this->db);
            // Client and on-site contact below the head
            $this->head->showContacts = true;
        }
        // Date of the work; orders without a planned date show their release or creation date
        $date = !empty($object->dateo) ? $object->dateo : (!empty($object->datev) ? $object->datev : $object->datec);
        $lines = EqmPdfHead::standardLines($this->db, $object, $outputlangs, $date);

        return $this->head->draw($pdf, $object, "Serviceauftrag - Arbeitsbericht", $lines, $showaddress, $outputlangs, $withBackground);
    }

    /**
     * New page for the body: head of the following pages (unless MAIN_PDF_DONOTREPEAT_HEAD)
     *
     * @param TCPDF $pdf PDF object
     * @param Fichinter $object Object fichinter
     * @param Translate $outputlangs Output language object
     * @return float Position where the body continues
     */
    protected function _newPage(&$pdf, $object, $outputlangs)
    {
        $pdf->AddPage();
        if (!getDolGlobalString('MAIN_PDF_DONOTREPEAT_HEAD')) {
            $this->_pagehead($pdf, $object, 0, $outputlangs);
            $this->headedPages[$pdf->getPage()] = true;
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($this->pageTop);

        return $this->pageTop;
    }

    /**
     * Whether an entry has something to print (v6.3.2): work done, defects, a defect photo or,
     * for service and installation, working time. Entries holding only internal notes or the
     * recommendations of the equipment are not printed as entries.
     *
     * @param InterventionDetail $entry        Entry
     * @param bool               $withDuration Working time counts (service, installation)
     * @return bool
     */
    protected static function entryHasContent($entry, $withDuration)
    {
        return trim((string) $entry->work_done) !== '' || trim((string) $entry->issues_found) !== ''
            || !empty($entry->photo) || ($withDuration && (int) $entry->work_duration > 0);
    }

    /**
     * Render equipment section
     *
     * @param TCPDF $pdf PDF object
     * @param Equipment $equipment Equipment object
     * @param InterventionDetail $detail Detail object
     * @param array $materials Array of material objects
     * @param float $material_total Material total for this equipment
     * @param float $curY Current Y position
     * @param Translate $outputlangs Output language object
     * @param int $default_font_size Default font size
     * @return float New Y position
     */
    protected function _renderEquipmentSection(&$pdf, $equipment, $entries, $materials, $material_total, $curY, $outputlangs, $default_font_size, $is_first = false, $is_last = false, $total_duration = 0, $object = null)
    {
        // Store start position for border
        $startY = $curY;
        $leftMargin = $this->marge_gauche;
        $rightMargin = $this->marge_droite;
        $pageWidth = $this->page_largeur;
        $sectionWidth = $pageWidth - $leftMargin - $rightMargin;

        // Text padding inside bordered section
        $textPadding = 2;

        // Equipment header
        $pdf->SetFont('', 'B', $default_font_size + 1);
        $pdf->SetXY($leftMargin + $textPadding, $curY);
        $pdf->SetTextColor(...Equipment::getBrandColorRgb(0, 0, 100));
        $pdf->MultiCell(0, 5, "Anlage: ".$equipment->equipment_number." - ".$outputlangs->convToOutputCharset($equipment->label), 0, 'L');

        $curY = $pdf->GetY() + 2;

        // Equipment details (type, location)
        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->SetTextColor(0, 0, 0);

        // Get translated type label from database
        $type_labels = Equipment::getEquipmentTypesTranslated($this->db, $outputlangs);
        $type_label = isset($type_labels[$equipment->equipment_type]) ? $type_labels[$equipment->equipment_type] : $equipment->equipment_type;

        $pdf->SetXY($leftMargin + $textPadding, $curY);
        $pdf->MultiCell(90, 4, $outputlangs->transnoentities("Type").": ".$outputlangs->convToOutputCharset($type_label), 0, 'L');

        if ($equipment->location_note) {
            $pdf->SetXY(110, $curY);
            $pdf->MultiCell(90, 4, "Standort: ".$outputlangs->convToOutputCharset($equipment->location_note), 0, 'L');
        }

        $curY = $pdf->GetY();

        // Serial number (only if available)
        if (!empty($equipment->serial_number)) {
            $pdf->SetXY($leftMargin + $textPadding, $curY);
            $pdf->MultiCell(0, 4, $outputlangs->transnoentities("SerialNumber").": ".$outputlangs->convToOutputCharset($equipment->serial_number), 0, 'L');
            $curY = $pdf->GetY();
        }

        $curY += 3;

        // Collect recommendations from all entries
        $recommendations = '';
        foreach ($entries as $entry) {
            if (!empty($entry->recommendations)) {
                $recommendations = $entry->recommendations;
            }
        }

        // Entries without anything to print (e.g. only internal notes or the recommendations) are left out
        $withDuration = isset($equipment->link_type) && in_array($equipment->link_type, array('service', 'montage'));
        $entries = array_values(array_filter($entries, function ($entry) use ($withDuration) {
            return self::entryHasContent($entry, $withDuration);
        }));

        // Render each entry
        $entryCount = count($entries);
        foreach ($entries as $entryIndex => $entry) {
            // Date and duration header for this entry
            $pdf->SetFont('', 'B', $default_font_size - 2);
            $pdf->SetFillColor(220, 220, 220);

            $date_text = '';
            if ($entry->work_date) {
                $date_text = dol_print_date($entry->work_date, 'day', false, $outputlangs, true);
            }

            $duration_text = '';
            if (isset($equipment->link_type) && in_array($equipment->link_type, array('service', 'montage'))) {
                if (!empty($entry->work_start_time) && !empty($entry->work_end_time)) {
                    $duration_text = substr($entry->work_start_time, 0, 5).' – '.substr($entry->work_end_time, 0, 5).' Uhr';
                    if ($entry->work_duration > 0) {
                        $hours = floor($entry->work_duration / 60);
                        $minutes = $entry->work_duration % 60;
                        $duration_text .= ' ('.$hours.' Std.'.($minutes > 0 ? ' '.$minutes.' min.' : '').')';
                    }
                } elseif ($entry->work_duration > 0) {
                    $hours = floor($entry->work_duration / 60);
                    $minutes = $entry->work_duration % 60;
                    $duration_text = $hours." Std.";
                    if ($minutes > 0) {
                        $duration_text .= " ".$minutes." min.";
                    }
                }
            }

            $pdf->SetCellPadding(1);
            $pdf->SetXY($leftMargin, $curY);
            $pdf->Cell(120, 5, $date_text, 'LTB', 0, 'L', 1);
            $pdf->Cell($sectionWidth - 120, 5, $duration_text, 'RTB', 1, 'R', 1);
            $pdf->SetCellPadding(0);

            $curY = $pdf->GetY() + 2;

            // Work done for this entry
            if ($entry->work_done) {
                $pdf->SetFont('', 'B', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $pdf->MultiCell(0, 4, $outputlangs->transnoentities("WorkDone").":", 0, 'L');
                $curY = $pdf->GetY();

                $pdf->SetFont('', '', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $work_done_text = $outputlangs->convToOutputCharset($entry->work_done);
                $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $work_done_text, 0, 'L');
                $curY = $pdf->GetY() + 1;
            }

            // Issues found for this entry (with photo if exists)
            if ($entry->issues_found || !empty($entry->photo)) {
                $pdf->SetFont('', 'B', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $pdf->MultiCell(0, 4, $outputlangs->transnoentities("IssuesFound").":", 0, 'L');
                $curY = $pdf->GetY();

                // Issues text
                if ($entry->issues_found) {
                    $pdf->SetFont('', '', $default_font_size - 1);
                    $pdf->SetXY($leftMargin + $textPadding, $curY);
                    $issues_text = str_replace("\n", "\n- ", "- ".$outputlangs->convToOutputCharset($entry->issues_found));
                    $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $issues_text, 0, 'L');
                    $curY = $pdf->GetY() + 1;
                }

                // Defect photo directly under issues text (v4.2)
                if (!empty($entry->photo)) {
                    $photoDir = DOL_DATA_ROOT . '/ficheinter/' . dol_sanitizeFileName($object->ref);
                    $photoPath = $photoDir . '/' . $entry->photo;

                    if (file_exists($photoPath)) {
                        $photoMaxHeight = 25;
                        $photoMaxWidth = 40;

                        // Check page break for photo
                        if ($curY + $photoMaxHeight + 5 > $this->bottomLimit) {
                            $curY = $this->_newPage($pdf, $object, $outputlangs);
                        }

                        // Draw photo without border, same indent as text
                        $photoX = $leftMargin + $textPadding;
                        $pdf->Image($photoPath, $photoX, $curY, $photoMaxWidth, $photoMaxHeight, '', '', '', false, 150, '', false, false, 0, 'LT', false, false);
                        $curY += $photoMaxHeight + 2;
                        $pdf->SetY($curY); // Update PDF cursor position
                    }
                }
            }

            // Small spacing between entries (no separator line)
            if ($entryIndex < $entryCount - 1) {
                $curY += 3;
            }
        }

        // Recommendations (once, after all entries) - only if not empty
        if (!empty($recommendations)) {
            $curY += 1;
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->SetXY($leftMargin + $textPadding, $curY);
            $pdf->MultiCell(0, 4, $outputlangs->transnoentities("Recommendations").":", 0, 'L');
            $curY = $pdf->GetY();

            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetXY($leftMargin + $textPadding, $curY);
            $recommendations_text = str_replace("\n", "\n- ", "- ".$outputlangs->convToOutputCharset($recommendations));
            $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $recommendations_text, 0, 'L');
            $curY = $pdf->GetY() + 1;
        }

        // Materials table
        if (count($materials) > 0) {
            $curY = $pdf->GetY() + 1;

            // Table header (without price column) - continuous columns
            $pdf->SetFont('', 'B', $default_font_size - 2);
            $pdf->SetFillColor(220, 220, 220);
            $sectionWidth = $pageWidth - $leftMargin - $rightMargin;

            // Set cell padding for table
            $pdf->SetCellPadding(1);

            $pdf->SetXY($leftMargin, $curY);
            $pdf->Cell(120, 5, "Material", 'LT', 0, 'L', 1);
            $pdf->Cell(25, 5, $outputlangs->transnoentities("Qty"), 'T', 0, 'C', 1);
            $pdf->Cell($sectionWidth - 145, 5, $outputlangs->transnoentities("Unit"), 'RT', 1, 'C', 1);

            $curY = $pdf->GetY();

            // Table rows (without price column) - continuous columns
            $pdf->SetFont('', '', $default_font_size - 2);
            $materialCount = count($materials);
            $materialIndex = 0;
            foreach ($materials as $material) {
                $materialIndex++;
                $isLast = ($materialIndex === $materialCount);
                $pdf->SetXY($leftMargin, $curY);
                $pdf->Cell(120, 5, $outputlangs->convToOutputCharset($material->material_name), 'L'.($isLast ? 'B' : ''), 0, 'L');
                $pdf->Cell(25, 5, $material->quantity, ($isLast ? 'B' : ''), 0, 'C');
                $pdf->Cell($sectionWidth - 145, 5, $outputlangs->convToOutputCharset($material->unit), 'R'.($isLast ? 'B' : ''), 1, 'C');

                $curY = $pdf->GetY();
            }

            // Reset cell padding
            $pdf->SetCellPadding(0);

            // Materials close the section - no additional spacing needed
            $curY = $pdf->GetY();
        } else {
            // No materials - minimal spacing
            $curY = $pdf->GetY() + 1;
        }

        // Draw borders around equipment section content
        $pdf->SetDrawColor(0, 0, 0);
        $sectionWidth = $pageWidth - $leftMargin - $rightMargin;

        // Top border
        $pdf->Line($leftMargin, $startY, $leftMargin + $sectionWidth, $startY);
        // Left border
        $pdf->Line($leftMargin, $startY, $leftMargin, $curY);
        // Right border
        $pdf->Line($leftMargin + $sectionWidth, $startY, $leftMargin + $sectionWidth, $curY);
        // Bottom border - skip if materials exist (table has its own border)
        if (count($materials) == 0) {
            $pdf->Line($leftMargin, $curY, $leftMargin + $sectionWidth, $curY);
        }

        return $curY + 4;
    }

    /**
     * Render general entries section (entries without equipment reference)
     *
     * @param TCPDF $pdf PDF object
     * @param array $entries Array of InterventionDetail objects
     * @param array $materials Array of material objects
     * @param float $material_total Material total
     * @param float $curY Current Y position
     * @param Translate $outputlangs Output language object
     * @param int $default_font_size Default font size
     * @param bool $is_first Is this the first section
     * @param Fichinter $object Fichinter object
     * @return float New Y position
     */
    protected function _renderGeneralEntriesSection(&$pdf, $entries, $materials, $material_total, $curY, $outputlangs, $default_font_size, $is_first = false, $object = null)
    {
        $startY = $curY;
        $leftMargin = $this->marge_gauche;
        $rightMargin = $this->marge_droite;
        $pageWidth = $this->page_largeur;
        $sectionWidth = $pageWidth - $leftMargin - $rightMargin;

        $textPadding = 2;

        // Section header
        $pdf->SetFont('', 'B', $default_font_size + 1);
        $pdf->SetXY($leftMargin + $textPadding, $curY);
        $pdf->SetTextColor(0, 0, 100);
        $pdf->MultiCell(0, 5, $outputlangs->transnoentities("GeneralWork"), 0, 'L');

        $curY = $pdf->GetY() + 3;

        // Collect recommendations from all entries
        $recommendations = '';
        foreach ($entries as $entry) {
            if (!empty($entry->recommendations)) {
                $recommendations = $entry->recommendations;
            }
        }

        // Entries without anything to print (e.g. only internal notes or the recommendations) are left out
        $entries = array_values(array_filter($entries, function ($entry) {
            return self::entryHasContent($entry, true);
        }));

        // Render each entry
        $entryCount = count($entries);
        foreach ($entries as $entryIndex => $entry) {
            // Date and duration header
            $pdf->SetFont('', 'B', $default_font_size - 2);
            $pdf->SetFillColor(220, 220, 220);
            $pdf->SetTextColor(0, 0, 0);

            $date_text = '';
            if ($entry->work_date) {
                $date_text = dol_print_date($entry->work_date, 'day', false, $outputlangs, true);
            }

            $duration_text = '';
            if (!empty($entry->work_start_time) && !empty($entry->work_end_time)) {
                $duration_text = substr($entry->work_start_time, 0, 5).' – '.substr($entry->work_end_time, 0, 5).' Uhr';
                if ($entry->work_duration > 0) {
                    $hours = floor($entry->work_duration / 60);
                    $minutes = $entry->work_duration % 60;
                    $duration_text .= ' ('.$hours.' Std.'.($minutes > 0 ? ' '.$minutes.' min.' : '').')';
                }
            } elseif ($entry->work_duration > 0) {
                $hours = floor($entry->work_duration / 60);
                $minutes = $entry->work_duration % 60;
                $duration_text = $hours." Std.";
                if ($minutes > 0) {
                    $duration_text .= " ".$minutes." min.";
                }
            }

            $pdf->SetCellPadding(1);
            $pdf->SetXY($leftMargin, $curY);
            $pdf->Cell(120, 5, $date_text, 'LTB', 0, 'L', 1);
            $pdf->Cell($sectionWidth - 120, 5, $duration_text, 'RTB', 1, 'R', 1);
            $pdf->SetCellPadding(0);

            $curY = $pdf->GetY() + 2;

            // Work done
            if ($entry->work_done) {
                $pdf->SetFont('', 'B', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $pdf->MultiCell(0, 4, $outputlangs->transnoentities("WorkDone").":", 0, 'L');
                $curY = $pdf->GetY();

                $pdf->SetFont('', '', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $outputlangs->convToOutputCharset($entry->work_done), 0, 'L');
                $curY = $pdf->GetY() + 1;
            }

            // Issues found (with photo if exists)
            if ($entry->issues_found || !empty($entry->photo)) {
                $pdf->SetFont('', 'B', $default_font_size - 1);
                $pdf->SetXY($leftMargin + $textPadding, $curY);
                $pdf->MultiCell(0, 4, $outputlangs->transnoentities("IssuesFound").":", 0, 'L');
                $curY = $pdf->GetY();

                // Issues text
                if ($entry->issues_found) {
                    $pdf->SetFont('', '', $default_font_size - 1);
                    $pdf->SetXY($leftMargin + $textPadding, $curY);
                    $issues_text = str_replace("\n", "\n- ", "- ".$outputlangs->convToOutputCharset($entry->issues_found));
                    $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $issues_text, 0, 'L');
                    $curY = $pdf->GetY() + 1;
                }

                // Defect photo directly under issues text (v4.2)
                if (!empty($entry->photo)) {
                    $photoDir = DOL_DATA_ROOT . '/ficheinter/' . dol_sanitizeFileName($object->ref);
                    $photoPath = $photoDir . '/' . $entry->photo;

                    if (file_exists($photoPath)) {
                        $photoMaxHeight = 25;
                        $photoMaxWidth = 40;

                        // Check page break for photo
                        if ($curY + $photoMaxHeight + 5 > $this->bottomLimit) {
                            $curY = $this->_newPage($pdf, $object, $outputlangs);
                        }

                        // Draw photo without border, same indent as text
                        $photoX = $leftMargin + $textPadding;
                        $pdf->Image($photoPath, $photoX, $curY, $photoMaxWidth, $photoMaxHeight, '', '', '', false, 150, '', false, false, 0, 'LT', false, false);
                        $curY += $photoMaxHeight + 2;
                        $pdf->SetY($curY); // Update PDF cursor position
                    }
                }
            }

            if ($entryIndex < $entryCount - 1) {
                $curY += 3;
            }
        }

        // Recommendations
        if (!empty($recommendations)) {
            $curY += 1;
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->SetXY($leftMargin + $textPadding, $curY);
            $pdf->MultiCell(0, 4, $outputlangs->transnoentities("Recommendations").":", 0, 'L');
            $curY = $pdf->GetY();

            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetXY($leftMargin + $textPadding, $curY);
            $recommendations_text = str_replace("\n", "\n- ", "- ".$outputlangs->convToOutputCharset($recommendations));
            $pdf->MultiCell($sectionWidth - $textPadding * 2, 4, $recommendations_text, 0, 'L');
            $curY = $pdf->GetY() + 1;
        }

        // Materials table
        if (count($materials) > 0) {
            $curY = $pdf->GetY() + 1;

            $pdf->SetFont('', 'B', $default_font_size - 2);
            $pdf->SetFillColor(220, 220, 220);

            $pdf->SetCellPadding(1);
            $pdf->SetXY($leftMargin, $curY);
            $pdf->Cell(120, 5, "Material", 'LT', 0, 'L', 1);
            $pdf->Cell(25, 5, $outputlangs->transnoentities("Qty"), 'T', 0, 'C', 1);
            $pdf->Cell($sectionWidth - 145, 5, $outputlangs->transnoentities("Unit"), 'RT', 1, 'C', 1);

            $curY = $pdf->GetY();

            $pdf->SetFont('', '', $default_font_size - 2);
            $materialCount = count($materials);
            $materialIndex = 0;
            foreach ($materials as $material) {
                $materialIndex++;
                $isLast = ($materialIndex === $materialCount);
                $pdf->SetXY($leftMargin, $curY);
                $pdf->Cell(120, 5, $outputlangs->convToOutputCharset($material->material_name), 'L'.($isLast ? 'B' : ''), 0, 'L');
                $pdf->Cell(25, 5, $material->quantity, ($isLast ? 'B' : ''), 0, 'C');
                $pdf->Cell($sectionWidth - 145, 5, $outputlangs->convToOutputCharset($material->unit), 'R'.($isLast ? 'B' : ''), 1, 'C');

                $curY = $pdf->GetY();
            }

            $pdf->SetCellPadding(0);
            $curY = $pdf->GetY();
        } else {
            $curY = $pdf->GetY() + 1;
        }

        // Draw borders
        $pdf->SetDrawColor(0, 0, 0);

        // Top border
        $pdf->Line($leftMargin, $startY, $leftMargin + $sectionWidth, $startY);
        // Left border
        $pdf->Line($leftMargin, $startY, $leftMargin, $curY);
        // Right border
        $pdf->Line($leftMargin + $sectionWidth, $startY, $leftMargin + $sectionWidth, $curY);
        // Bottom border - skip if materials exist (table has its own border)
        if (count($materials) == 0) {
            $pdf->Line($leftMargin, $curY, $leftMargin + $sectionWidth, $curY);
        }

        return $curY + 4;
    }

    /**
     * Text of the box "Beschreibung": the public note. The description field only holds a short
     * title and is used when there is no note (also orders written before this change).
     *
     * @param object $object Intervention
     * @return string Plain text
     */
    protected function _getWorkText($object)
    {
        foreach (array($object->note_public ?? '', $object->description ?? '') as $text) {
            if (dol_textishtml((string) $text)) {
                $text = dol_string_nohtmltag((string) $text, 0);
            }
            if (trim((string) $text) !== '') {
                return trim((string) $text);
            }
        }
        return '';
    }

    /**
     * Render description box as separate section
     *
     * @param TCPDF $pdf PDF object
     * @param Fichinter $object Fichinter object
     * @param float $curY Current Y position
     * @param Translate $outputlangs Output language object
     * @param int $default_font_size Default font size
     * @return float New Y position
     */
    protected function _renderDescriptionBox(&$pdf, $object, $curY, $outputlangs, $default_font_size)
    {
        $leftMargin = $this->marge_gauche;
        $rightMargin = $this->marge_droite;
        $pageWidth = $this->page_largeur;
        $sectionWidth = $pageWidth - $leftMargin - $rightMargin;

        $startY = $curY;

        // Header "Beschreibung"
        $pdf->SetFont('', 'B', $default_font_size);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetXY($leftMargin, $curY);
        $pdf->Cell($sectionWidth, 6, "Beschreibung", 1, 1, 'L', 1);
        $curY = $pdf->GetY();

        // Description text
        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($leftMargin + 2, $curY + 2);
        $pdf->MultiCell($sectionWidth - 4, 4, $outputlangs->convToOutputCharset($this->_getWorkText($object)), 0, 'L');
        $curY = $pdf->GetY() + 2;

        // Draw box around description content
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->Line($leftMargin, $startY + 6, $leftMargin, $curY); // Left
        $pdf->Line($leftMargin + $sectionWidth, $startY + 6, $leftMargin + $sectionWidth, $curY); // Right
        $pdf->Line($leftMargin, $curY, $leftMargin + $sectionWidth, $curY); // Bottom

        return $curY + 6; // Space before next section
    }

    /**
     * Render summary section
     *
     * @param TCPDF $pdf PDF object
     * @param int $equipment_count Number of equipments
     * @param int $total_duration Total duration in minutes
     * @param float $total_material Total material cost
     * @param float $curY Current Y position
     * @param Translate $outputlangs Output language object
     * @param int $default_font_size Default font size
     * @return void
     */
    protected function _renderSummary(&$pdf, $equipment_count, $total_duration, $total_material, $curY, $outputlangs, $default_font_size)
    {
        $pdf->SetFont('', 'B', $default_font_size + 1);
        $pdf->SetXY($this->marge_gauche, $curY);
        $pdf->SetTextColor(0, 0, 100);
        $pdf->MultiCell(0, 5, $outputlangs->transnoentities("Summary"), 0, 'L');

        $curY = $pdf->GetY() + 3;

        $pdf->SetFont('', '', $default_font_size);
        $pdf->SetTextColor(0, 0, 0);

        // Equipment count
        $pdf->SetXY($this->marge_gauche, $curY);
        $pdf->MultiCell(0, 5, $outputlangs->transnoentities("EquipmentCount").": ".$equipment_count, 0, 'L');

        // Total duration
        if ($total_duration > 0) {
            $hours = floor($total_duration / 60);
            $minutes = $total_duration % 60;
            $duration_text = $hours."h";
            if ($minutes > 0) {
                $duration_text .= " ".$minutes."min.";
            }

            $curY = $pdf->GetY();
            $pdf->SetXY($this->marge_gauche, $curY);
            $pdf->MultiCell(0, 5, $outputlangs->transnoentities("TotalDuration").": ".$duration_text, 0, 'L');
        }

        // Material costs are not displayed (removed as per user request)
    }

    /**
     * Render signature section
     *
     * @param TCPDF $pdf PDF object
     * @param Fichinter $object Fichinter object
     * @param float $curY Current Y position
     * @param Translate $outputlangs Output language object
     * @param int $default_font_size Default font size
     * @return void
     */
    protected function _renderSignatures(&$pdf, $object, $curY, $outputlangs, $default_font_size)
    {
        global $user, $conf;

        $pdf->SetFont('', '', $default_font_size - 1);
        $pdf->SetTextColor(0, 0, 0);

        // Calculate symmetric positions for signature boxes
        $boxWidth = 80;
        $boxHeight = 25;
        $leftX = $this->marge_gauche;
        $rightX = $this->page_largeur - $this->marge_droite - $boxWidth;

        // Technician signature label
        $pdf->SetXY($leftX, $curY);
        $pdf->MultiCell($boxWidth, 5, $outputlangs->transnoentities("NameAndSignatureOfTechnician"), 0, 'L', false);

        // Customer signature label
        $pdf->SetXY($rightX, $curY);
        $pdf->MultiCell($boxWidth, 5, $outputlangs->transnoentities("NameAndSignatureOfCustomer"), 0, 'L', false);

        $curY += 5;
        $boxStartY = $curY;

        // Signature boxes - like Soleil: larger boxes (80x25mm) with border
        $pdf->SetXY($leftX, $curY);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->MultiCell($boxWidth, $boxHeight, '', 1, 'L'); // Border box for technician

        // Check if technician has a saved signature and insert it
        $signature_file = DOL_DATA_ROOT.'/equipmentmanager/signatures/user_'.$user->id.'.png';
        if (file_exists($signature_file)) {
            // Insert signature image into technician box
            // Position: inside the box with small padding
            $sigX = $leftX + 2;
            $sigY = $curY + 2;
            $sigMaxWidth = $boxWidth - 4;
            $sigMaxHeight = $boxHeight - 4; // box height - 4mm padding

            // Get image dimensions to maintain aspect ratio
            $imageInfo = getimagesize($signature_file);
            if ($imageInfo !== false) {
                $imgWidth = $imageInfo[0];
                $imgHeight = $imageInfo[1];
                $aspectRatio = $imgWidth / $imgHeight;

                // Calculate dimensions to fit within the box
                if ($sigMaxWidth / $sigMaxHeight > $aspectRatio) {
                    // Height is the limiting factor
                    $finalHeight = $sigMaxHeight;
                    $finalWidth = $sigMaxHeight * $aspectRatio;
                } else {
                    // Width is the limiting factor
                    $finalWidth = $sigMaxWidth;
                    $finalHeight = $sigMaxWidth / $aspectRatio;
                }

                // Center the image within the box
                $sigX = $leftX + ($boxWidth - $finalWidth) / 2;
                $sigY = $curY + ($boxHeight - $finalHeight) / 2;

                // Insert the signature image
                $pdf->Image($signature_file, $sigX, $sigY, $finalWidth, $finalHeight, 'PNG');
            }
        }

        // Add technician name and date below technician signature box
        $pdf->SetXY($leftX, $boxStartY + $boxHeight + 2);
        $pdf->SetFont('', '', $default_font_size - 2);
        $pdf->SetTextColor(80, 80, 80);

        // Get technician name: first check for configured name, then fall back to user's full name
        $technicianName = '';
        $techNameKey = 'EQUIPMENTMANAGER_TECHNICIAN_NAME_USER_'.$user->id;
        if (isset($conf->global->$techNameKey) && !empty($conf->global->$techNameKey)) {
            $technicianName = $conf->global->$techNameKey;
        } else {
            $technicianName = $user->getFullName($outputlangs);
        }

        // Build signature text: date - name
        $signatureText = dol_print_date(dol_now(), "day", false, $outputlangs, true);
        if ($technicianName) {
            $signatureText .= ' - ' . $technicianName;
        }
        $pdf->MultiCell($boxWidth, 4, $signatureText, 0, 'C');

        $pdf->SetXY($rightX, $curY);
        $pdf->MultiCell($boxWidth, $boxHeight, '', 1); // Border box for customer

        // Note: Online signature will be added by Dolibarr's signature module below these boxes
        // as "Unterschrift: DD.MM.YYYY - Name"
    }

    /**
     * Generate internal defect report PDF (v4.2)
     * Lists all equipment with defects including equipment data and photos
     *
     * @param Fichinter $object Fichinter object
     * @param Translate $outputlangs Output language object
     * @param string $dir Output directory
     * @param string $objectref Object reference
     * @return int 1 if OK, 0 if no defects found
     */
    protected function _generateDefectReport($object, $outputlangs, $dir, $objectref)
    {
        global $conf, $mysoc;

        // Collect all entries with defects
        $defects = array();

        // Get linked equipments (same query as main PDF)
        $sql = "SELECT DISTINCT fk_equipment FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
        $sql .= " WHERE fk_intervention = ".(int)$object->id;
        $sql .= " ORDER BY rowid ASC";

        $resql = $this->db->query($sql);
        $equipmentList = array();

        if ($resql) {
            $num = $this->db->num_rows($resql);
            for ($i = 0; $i < $num; $i++) {
                $obj = $this->db->fetch_object($resql);
                $equipment = new Equipment($this->db);
                if ($equipment->fetch($obj->fk_equipment) > 0) {
                    $equipmentList[] = $equipment;
                }
            }
            $this->db->free($resql);
        }

        foreach ($equipmentList as $equipment) {
            $detailHelper = new InterventionDetail($this->db);
            $entries = $detailHelper->fetchAllByInterventionEquipment($object->id, $equipment->id);

            foreach ($entries as $entry) {
                if (!empty($entry->issues_found)) {
                    $defects[] = array(
                        'equipment' => $equipment,
                        'entry' => $entry
                    );
                }
            }
        }

        // Also check for general entries with defects (v4.2)
        $generalDetailHelper = new InterventionDetail($this->db);
        $generalEntries = $generalDetailHelper->fetchAllByInterventionEquipment($object->id, null);

        foreach ($generalEntries as $entry) {
            if (!empty($entry->issues_found)) {
                $defects[] = array(
                    'equipment' => null, // NULL indicates general entry
                    'entry' => $entry
                );
            }
        }

        // No defects found - skip PDF generation
        if (empty($defects)) {
            return 0;
        }

        // Create PDF
        $pdf = pdf_getInstance($this->format);
        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $pdf->SetAutoPageBreak(1, 0);

        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }
        $pdf->SetFont(pdf_getPDFFont($outputlangs));

        $pdf->Open();
        $pdf->AddPage();

        $curY = $this->marge_haute;

        // Header
        $pdf->SetFont('', 'B', $default_font_size + 4);
        $pdf->SetXY($this->marge_gauche, $curY);
        $pdf->Cell(0, 8, "INTERNE MÄNGELLISTE", 0, 1, 'C');
        $curY += 10;

        // Intervention info
        $pdf->SetFont('', '', $default_font_size);
        $pdf->SetXY($this->marge_gauche, $curY);
        $pdf->Cell(0, 5, "Servicebericht: ".$object->ref, 0, 1, 'L');
        $curY += 5;

        if ($object->thirdparty) {
            $pdf->SetXY($this->marge_gauche, $curY);
            $pdf->Cell(0, 5, "Kunde: ".$object->thirdparty->name, 0, 1, 'L');
            $curY += 5;
        }

        // Object address in header - via linked equipment's fk_address (Objektadresse)
        require_once DOL_DOCUMENT_ROOT.'/custom/equipmentmanager/class/equipment.class.php';
        $objAddrEntity = Equipment::getObjectAddressForDocument($this->db, 'fichinter', $object->id);

        if ($objAddrEntity !== null) {
            $addrParts = array();
            if (!empty($objAddrEntity->name)) {
                $addrParts[] = $objAddrEntity->name;
            }
            if ($objAddrEntity->address) {
                $addrParts[] = str_replace("\n", ", ", $objAddrEntity->address);
            }
            if ($objAddrEntity->zip || $objAddrEntity->town) {
                $addrParts[] = trim($objAddrEntity->zip.' '.$objAddrEntity->town);
            }
            if (!empty($addrParts)) {
                $pdf->SetXY($this->marge_gauche, $curY);
                $pdf->Cell(0, 5, "Objekt: ".implode(", ", $addrParts), 0, 1, 'L');
                $curY += 5;
            }
        }

        $pdf->SetXY($this->marge_gauche, $curY);
        $pdf->Cell(0, 5, "Datum: ".dol_print_date(dol_now(), 'day'), 0, 1, 'L');
        $curY += 8;

        // Separator line
        $pdf->Line($this->marge_gauche, $curY, $this->page_largeur - $this->marge_droite, $curY);
        $curY += 5;

        // List defects
        $defectNum = 0;
        foreach ($defects as $defect) {
            $defectNum++;
            $equipment = $defect['equipment'];
            $entry = $defect['entry'];

            // Check page break
            if ($curY + 70 > $this->page_hauteur - 20) {
                $pdf->AddPage();
                $curY = $this->marge_haute;
            }

            // Defect number and equipment name (or "General Work" for NULL equipment)
            $pdf->SetFont('', 'B', $default_font_size);
            $pdf->SetXY($this->marge_gauche, $curY);
            if ($equipment !== null) {
                $pdf->Cell(0, 5, $defectNum.". ".$equipment->name, 0, 1, 'L');
            } else {
                $pdf->Cell(0, 5, $defectNum.". ".$outputlangs->transnoentities("GeneralWork"), 0, 1, 'L');
            }
            $curY += 6;

            // Equipment details: Anlagennummer, Hersteller, Bezeichnung, Standort
            $pdf->SetFont('', '', $default_font_size - 1);
            $details = array();
            if ($equipment !== null) {
                if (!empty($equipment->equipment_number)) {
                    $details[] = "Anl.Nr: ".$equipment->equipment_number;
                }
                if (!empty($equipment->manufacturer)) {
                    $details[] = "Hersteller: ".$equipment->manufacturer;
                }
                if (!empty($equipment->label)) {
                    $details[] = "Bezeichnung: ".$equipment->label;
                }
                if (!empty($equipment->serial_number)) {
                    $details[] = "S/N: ".$equipment->serial_number;
                }
                if (!empty($equipment->location_note)) {
                    $details[] = "Standort: ".$equipment->location_note;
                }
            }
            if (!empty($details)) {
                $pdf->SetXY($this->marge_gauche + 5, $curY);
                $pdf->Cell(0, 4, implode(" | ", $details), 0, 1, 'L');
                $curY += 5;
            }

            // Defect date
            if (!empty($entry->work_date)) {
                $pdf->SetXY($this->marge_gauche + 5, $curY);
                $pdf->Cell(0, 4, "Festgestellt am: ".dol_print_date($entry->work_date, 'day'), 0, 1, 'L');
                $curY += 5;
            }

            // Defect description
            $pdf->SetFont('', 'B', $default_font_size - 1);
            $pdf->SetXY($this->marge_gauche + 5, $curY);
            $pdf->Cell(0, 4, "Mangel:", 0, 1, 'L');
            $curY += 4;

            $pdf->SetFont('', '', $default_font_size - 1);
            $pdf->SetXY($this->marge_gauche + 5, $curY);
            $pdf->MultiCell($this->page_largeur - $this->marge_gauche - $this->marge_droite - 10, 4, $entry->issues_found, 0, 'L');
            $curY = $pdf->GetY() + 2;

            // Defect photo
            if (!empty($entry->photo)) {
                $photoPath = DOL_DATA_ROOT . '/ficheinter/' . dol_sanitizeFileName($object->ref) . '/' . $entry->photo;

                if (file_exists($photoPath)) {
                    if ($curY + 35 > $this->page_hauteur - 20) {
                        $pdf->AddPage();
                        $curY = $this->marge_haute;
                    }

                    $pdf->Image($photoPath, $this->marge_gauche + 5, $curY, 50, 35, '', '', '', false, 150, '', false, false, 1, 'LT', false, false);
                    $curY += 38;
                }
            }

            // Defect materials (v4.2)
            $defectMaterials = DefectMaterial::fetchAllForEntry($this->db, $entry->id);
            if (count($defectMaterials) > 0) {
                // Check page break
                if ($curY + 20 > $this->page_hauteur - 20) {
                    $pdf->AddPage();
                    $curY = $this->marge_haute;
                }

                $pdf->SetFont('', 'B', $default_font_size - 1);
                $pdf->SetXY($this->marge_gauche + 5, $curY);
                $pdf->Cell(0, 4, $outputlangs->transnoentities("DefectMaterials").":", 0, 1, 'L');
                $curY += 5;

                $pdf->SetFont('', '', $default_font_size - 1);
                foreach ($defectMaterials as $mat) {
                    $pdf->SetXY($this->marge_gauche + 10, $curY);
                    $matText = "- ".intval($mat->qty)."x [".$outputlangs->convToOutputCharset($mat->product_ref)."] ".$outputlangs->convToOutputCharset($mat->product_label);
                    $pdf->Cell(0, 4, $matText, 0, 1, 'L');
                    $curY += 4;
                }
                $curY += 2;
            }

            // Separator
            $curY += 3;
            $pdf->SetDrawColor(200, 200, 200);
            $pdf->Line($this->marge_gauche, $curY, $this->page_largeur - $this->marge_droite, $curY);
            $pdf->SetDrawColor(0, 0, 0);
            $curY += 5;
        }

        // Save PDF
        $defectFile = $dir."/".$objectref."_maengel.pdf";
        $pdf->Close();
        $pdf->Output($defectFile, 'F');

        if (!empty($conf->global->MAIN_UMASK)) {
            @chmod($defectFile, octdec($conf->global->MAIN_UMASK));
        }

        return 1;
    }
}
