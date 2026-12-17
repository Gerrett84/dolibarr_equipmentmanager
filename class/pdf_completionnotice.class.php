<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Completion notice (Fertigstellungsmitteilung) for Montage orders where nobody on site
 * may accept the work: tells the client that the work is finished and starts the period
 * after which it counts as accepted.
 *
 * Letterhead of the Dolibarr core documents, see pdf_emletter.
 */

dol_include_once('/equipmentmanager/class/pdf_emletter.class.php');
dol_include_once('/equipmentmanager/class/interventiondetail.class.php');

class pdf_completionnotice extends pdf_emletter
{
    /** File name prefix, followed by the order reference */
    const FILE_PREFIX = 'Fertigstellungsmitteilung_';

    /** Setup constant holding a custom letter text (empty = default text) */
    const TEXT_CONST = 'EQUIPMENTMANAGER_COMPLETION_NOTICE_TEXT';

    /** Setup constant with a free text for the footer */
    const FREE_TEXT_CONST = 'EQUIPMENTMANAGER_COMPLETION_NOTICE_FREE_TEXT';

    /**
     * Default letter text. {company} is replaced by the own company name.
     * Paragraphs are separated by a blank line.
     */
    const DEFAULT_TEXT = "Hiermit teilen wir Ihnen mit, dass die Leistungen gemäß dem Umfang der oben genannten Auftragsbestätigung fertiggestellt sind.\n\n"
        ."Verbunden hiermit ist die Aufforderung, innerhalb der Nachfrist von 12 Werktagen ab Zugang der Mitteilung, einen gemeinsamen Termin zur Abnahme der Leistungen einzufordern. "
        ."Wird keine Abnahme verlangt, so gilt die Leistung mit fruchtlosem Ablauf der Nachfrist als mangelfrei abgenommen. "
        ."Bitte beachten Sie, sofern ohne Abnahme oder vorherige schriftliche Zustimmung von {company} eine Ingebrauchnahme der Anlagen erfolgt, so gilt die Leistung ebenfalls ab diesem Zeitpunkt als abgenommen.";

    /**
     * @param Translate $outputlangs Output language
     * @return string
     */
    protected function documentTitle($outputlangs)
    {
        return $outputlangs->transnoentities("CompletionNotice");
    }

    /**
     * Letter text with the company name filled in
     *
     * @return string
     */
    public static function letterText()
    {
        global $mysoc;

        $text = trim(getDolGlobalString(self::TEXT_CONST));
        if ($text === '') {
            $text = self::DEFAULT_TEXT;
        }

        return str_replace('{company}', (string) $mysoc->name, $text);
    }

    /**
     * Equipment of the order for which a completion notice was chosen
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @return array<object> Rows with rowid, equipment_number, label, location_note
     */
    public static function fetchEquipment($db, $fichinterId)
    {
        InterventionDetail::ensureSchema($db);

        $list = array();
        $sql = "SELECT e.rowid, e.equipment_number, e.label, e.location_note";
        $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment e";
        $sql .= " WHERE EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
        $sql .= "   WHERE l.fk_intervention = ".((int) $fichinterId)." AND l.fk_equipment = e.rowid)";
        $sql .= " AND EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail d";
        $sql .= "   WHERE d.fk_intervention = ".((int) $fichinterId)." AND d.fk_equipment = e.rowid AND d.completion_notice = 1 AND d.acceptance_done = 0)";
        $sql .= " ORDER BY e.equipment_number";
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $list[] = $obj;
            }
        }

        return $list;
    }

    /**
     * Notice as PDF content, also for drafts (preview in the PWA)
     *
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @return string PDF content, '' if no equipment of the order has a completion notice
     */
    public function render($fichinter, $outputlangs)
    {
        $equipmentList = static::fetchEquipment($this->db, $fichinter->id);
        if (empty($equipmentList)) {
            return '';
        }

        $pdf = $this->startPdf($fichinter, $outputlangs);
        $default_font_size = pdf_getPDFFontSize($outputlangs);
        $contentWidth = $this->contentWidth;

        // Equipment covered by this notice: number, label and location as a small table,
        // all in one font size so the columns share one baseline. The heading says whose
        // numbers these are (not the manufacturer's), so the columns need no titles.
        $columns = $this->equipmentColumns($pdf, $outputlangs, $equipmentList);
        $this->equipmentTableHead($pdf, $outputlangs);
        foreach ($equipmentList as $eq) {
            $cells = array(
                $outputlangs->convToOutputCharset($eq->equipment_number),
                $outputlangs->convToOutputCharset(trim((string) $eq->label)),
                $outputlangs->convToOutputCharset(trim((string) $eq->location_note)),
            );
            $rowH = 5;
            foreach ($columns as $i => $col) {
                $pdf->SetFont('', $i === 0 ? 'B' : '', $default_font_size - 1);
                $rowH = max($rowH, $pdf->getStringHeight($col['w'], $cells[$i]));
            }
            $rowH += 1.5;
            if ($this->ensureSpace($pdf, $fichinter, $outputlangs, $rowH)) {
                $this->equipmentTableHead($pdf, $outputlangs);
            }

            $rowY = $pdf->GetY();
            foreach ($columns as $i => $col) {
                $pdf->SetFont('', $i === 0 ? 'B' : '', $default_font_size - 1);
                $pdf->MultiCell($col['w'], 4, $cells[$i], 0, 'L', false, 0, $col['x'], $rowY + 0.75);
            }
            $pdf->SetDrawColor(220, 220, 220);
            $pdf->Line($this->marge_gauche, $rowY + $rowH, $this->marge_gauche + $contentWidth, $rowY + $rowH);
            $pdf->SetDrawColor(128, 128, 128);
            $pdf->SetY($rowY + $rowH);
        }
        $pdf->Ln(8);

        // Letter text, paragraph by paragraph
        $pdf->SetFont('', '', $default_font_size);
        $paragraphs = preg_split('/\n\s*\n/', str_replace("\r", '', self::letterText()));
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            // Trailing line break: TCPDF would otherwise stretch the last line of a justified paragraph
            $paragraph = $outputlangs->convToOutputCharset($paragraph)."\n";
            $this->ensureSpace($pdf, $fichinter, $outputlangs, $pdf->getStringHeight($contentWidth, $paragraph));
            $pdf->SetX($this->marge_gauche);
            $pdf->MultiCell($contentWidth, 5, $paragraph, 0, 'J');
            $pdf->Ln(4);
        }

        $pdf->Ln(6);
        $pdf->SetFont('', '', $default_font_size - 1);
        $this->ensureSpace($pdf, $fichinter, $outputlangs, 5);
        $pdf->SetX($this->marge_gauche);
        $pdf->MultiCell($contentWidth, 5, $outputlangs->transnoentities("CompletionNoticeNoSignature"), 0, 'L');

        return $this->finishPdf($pdf, $fichinter, $outputlangs);
    }

    /**
     * Columns of the equipment table; the number column is as wide as the longest number,
     * the location column is left out when no equipment has a location
     *
     * @param TCPDF     $pdf           PDF
     * @param Translate $outputlangs   Output language
     * @param array     $equipmentList Rows of fetchEquipment()
     * @return array<int,array{x:float,w:float}>
     */
    protected function equipmentColumns($pdf, $outputlangs, $equipmentList)
    {
        $fs = pdf_getPDFFontSize($outputlangs);
        $pdf->SetFont('', 'B', $fs - 1);
        $numberW = 0;
        $hasLocation = false;
        foreach ($equipmentList as $eq) {
            $numberW = max($numberW, $pdf->GetStringWidth($outputlangs->convToOutputCharset($eq->equipment_number)));
            if (trim((string) $eq->location_note) !== '') {
                $hasLocation = true;
            }
        }
        $numberW = ceil($numberW) + 8;
        $locationW = $hasLocation ? 60 : 0;
        $labelW = $this->contentWidth - $numberW - $locationW;

        $x = $this->marge_gauche;
        $columns = array(
            array('x' => $x, 'w' => $numberW),
            array('x' => $x + $numberW, 'w' => $labelW),
        );
        if ($hasLocation) {
            $columns[] = array('x' => $x + $numberW + $labelW, 'w' => $locationW);
        }

        return $columns;
    }

    /**
     * Head of the equipment table: "Seriennummern der <company>" (also repeated after a page break)
     *
     * @param TCPDF     $pdf         PDF
     * @param Translate $outputlangs Output language
     * @return void
     */
    protected function equipmentTableHead($pdf, $outputlangs)
    {
        $fs = pdf_getPDFFontSize($outputlangs);
        $y = $pdf->GetY();
        $pdf->SetTextColor(...EqmPdfHead::titleColor());
        $pdf->SetFont('', 'B', $fs - 1);
        $pdf->SetXY($this->marge_gauche, $y);
        $pdf->Cell($this->contentWidth, 5, $outputlangs->convToOutputCharset($outputlangs->transnoentities("CompletionNoticeSerials", $this->emetteur->name)), 0, 0, 'L');
        $pdf->SetDrawColor(128, 128, 128);
        $pdf->Line($this->marge_gauche, $y + 5.5, $this->marge_gauche + $this->contentWidth, $y + 5.5);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + 5.5);
    }

    /**
     * Write Fertigstellungsmitteilung_<REF>.pdf into the documents directory of the order.
     * Removes notices of an earlier reference (draft) and notices no longer wanted.
     * Draft orders get no notice: the reference is only final after validation.
     *
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @return int 1 = written, 0 = nothing to write, -1 = error
     */
    public function write_file($fichinter, $outputlangs)
    {
        global $conf;

        $objectref = dol_sanitizeFileName($fichinter->ref);
        $dir = $conf->ficheinter->dir_output.'/'.$objectref;
        $file = $dir.'/'.self::FILE_PREFIX.$objectref.'.pdf';

        $status = isset($fichinter->status) ? (int) $fichinter->status : (int) $fichinter->statut;
        $content = ($status >= 1) ? $this->render($fichinter, $outputlangs) : '';

        foreach ((array) glob($dir.'/'.self::FILE_PREFIX.'*.pdf') as $oldFile) {
            if ($content === '' || $oldFile !== $file) {
                @unlink($oldFile);
            }
        }
        if ($content === '') {
            return 0;
        }

        return $this->saveFile($file, $content) ? 1 : -1;
    }
}
