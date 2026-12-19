<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Commissioning and acceptance protocol (Inbetriebnahme- und Abnahmeprotokoll) of the
 * Montage equipment of a service order, signed by technician and client.
 * Written on release (api/index.php) and shown as preview in the PWA (pwa/acceptance_protocol.php).
 *
 * Letterhead of the Dolibarr core documents, see pdf_emletter.
 */

dol_include_once('/equipmentmanager/class/pdf_emletter.class.php');

class pdf_acceptanceprotocol extends pdf_emletter
{
    /** File name prefix, followed by the order reference */
    const FILE_PREFIX = 'Abnahmeprotokoll_';

    /** Setup constant with a free text for the footer */
    const FREE_TEXT_CONST = 'EQUIPMENTMANAGER_ACCEPTANCE_PROTOCOL_FREE_TEXT';
    /** Client and on-site contact below the head, like on the service report */
    const SHOW_CONTACTS = true;

    /**
     * @param Translate $outputlangs Output language
     * @return string
     */
    protected function documentTitle($outputlangs)
    {
        return $outputlangs->transnoentities("AcceptanceProtocolTitle");
    }

    /**
     * Equipment of the order with commissioning or acceptance data. Service rows only match
     * if acceptance data was stored before it became Montage-only (old protocols stay reproducible).
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @param int    $equipmentId Only this equipment (0 = all)
     * @return array<object>
     */
    public static function fetchEquipment($db, $fichinterId, $equipmentId = 0)
    {
        $sql = "SELECT e.rowid, e.equipment_number, e.label, e.equipment_type, e.serial_number,";
        $sql .= " e.location_note, e.manufacturer,";
        $sql .= " d.commissioning_done, d.commissioning_date, d.commissioning_note,";
        $sql .= " d.acceptance_done, d.acceptance_date, d.acceptance_defect_free, d.acceptance_note,";
        $sql .= " d.instruction_done, d.testbook_handed";
        $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
        $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail d";
        $sql .= "   ON d.fk_intervention = l.fk_intervention AND d.fk_equipment = l.fk_equipment";
        $sql .= " WHERE l.fk_intervention = ".((int) $fichinterId);
        $sql .= " AND l.link_type IN ('service', 'montage')";
        $sql .= " AND (d.commissioning_done = 1 OR d.acceptance_done = 1)";
        if ($equipmentId > 0) {
            $sql .= " AND e.rowid = ".((int) $equipmentId);
        }
        $sql .= " ORDER BY e.equipment_number";

        $list = array();
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $list[] = $obj;
            }
        }

        return $list;
    }

    /**
     * Protocol as PDF content
     *
     * @param Fichinter $fichinter   Service order
     * @param User      $user        Technician (name and stored signature)
     * @param Translate $outputlangs Output language
     * @param int       $equipmentId Only this equipment (0 = all)
     * @return string PDF content, '' if no equipment has commissioning or acceptance data
     */
    public function render($fichinter, $user, $outputlangs, $equipmentId = 0)
    {
        $equipmentList = static::fetchEquipment($this->db, $fichinter->id, $equipmentId);
        if (empty($equipmentList)) {
            return '';
        }

        $pdf = $this->startPdf($fichinter, $outputlangs);
        $typeLabels = Equipment::getEquipmentTypesTranslated($this->db, $outputlangs);
        foreach ($equipmentList as $eq) {
            $this->equipmentBlock($pdf, $fichinter, $outputlangs, $eq, $typeLabels);
        }
        $this->signatureBlock($pdf, $fichinter, $user, $outputlangs);

        return $this->finishPdf($pdf, $fichinter, $outputlangs);
    }

    /**
     * Write Abnahmeprotokoll_<REF>.pdf with all equipment into the documents directory
     * and remove protocols of an earlier reference (draft)
     *
     * @param Fichinter $fichinter   Service order
     * @param User      $user        Technician
     * @param Translate $outputlangs Output language
     * @return string|false Full path, '' = nothing to write, false = error
     */
    public function write_file($fichinter, $user, $outputlangs)
    {
        global $conf;

        $content = $this->render($fichinter, $user, $outputlangs);
        if ($content === '') {
            return '';
        }

        $objectref = dol_sanitizeFileName($fichinter->ref);
        $dir = $conf->ficheinter->dir_output.'/'.$objectref;
        $file = $dir.'/'.self::FILE_PREFIX.$objectref.'.pdf';
        if (!$this->saveFile($file, $content)) {
            return false;
        }
        foreach ((array) glob($dir.'/'.self::FILE_PREFIX.'*.pdf') as $oldFile) {
            if ($oldFile !== $file) {
                @unlink($oldFile);
            }
        }

        return $file;
    }

    /**
     * One framed block per equipment: title bar, details, commissioning and acceptance
     * side by side, instruction and test book below
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param Translate $outputlangs Output language
     * @param object    $eq          Equipment row of fetchEquipment()
     * @param array     $typeLabels  Equipment type labels
     * @return void
     */
    protected function equipmentBlock($pdf, $fichinter, $outputlangs, $eq, $typeLabels)
    {
        $fs = pdf_getPDFFontSize($outputlangs);
        $x = $this->marge_gauche;
        $w = $this->contentWidth;
        $pad = 2;
        $colW = $w / 2;
        $labelW = 20;
        $lineH = 4.5;
        $colTitleH = 6;
        $checkH = 7;

        $typeLabel = isset($typeLabels[$eq->equipment_type]) ? $typeLabels[$eq->equipment_type] : $eq->equipment_type;
        $details = array();
        if (!empty($typeLabel)) {
            $details[] = 'Typ: '.$typeLabel;
        }
        if (!empty($eq->serial_number)) {
            $details[] = 'S/N: '.$eq->serial_number;
        }
        if (!empty($eq->manufacturer)) {
            $details[] = 'Hersteller: '.$eq->manufacturer;
        }
        if (!empty($eq->location_note)) {
            $details[] = 'Standort: '.$eq->location_note;
        }
        $detailText = $outputlangs->convToOutputCharset(implode('   |   ', $details));

        // Rows: label, value, value below the label (long notes)
        $left = array(array('Erfolgt:', $eq->commissioning_done ? 'Ja' : 'Nein', false));
        if ($eq->commissioning_done) {
            $left[] = array('Datum:', $this->formatDate($eq->commissioning_date), false);
        } else {
            $left[] = array('Bemerkung:', trim((string) $eq->commissioning_note) ?: '-', true);
        }
        $accNote = trim((string) $eq->acceptance_note);
        $right = array(array('Erfolgt:', $eq->acceptance_done ? 'Ja' : 'Nein', false));
        if ($eq->acceptance_done) {
            $right[] = array('Datum:', $this->formatDate($eq->acceptance_date), false);
            if (!(int) $eq->acceptance_defect_free) {
                $right[] = array('Abnahme mit folgenden Mängeln:', $accNote ?: '-', true);
            } else {
                $right[] = array('Ergebnis:', 'mangelfrei', false);
                if ($accNote !== '') {
                    $right[] = array('Bemerkung:', $accNote, true);
                }
            }
        } else {
            $right[] = array('Wesentliche Mängel:', $accNote ?: '-', true);
        }

        // Measure first: the block must not be split across pages
        $rowHeight = function ($row) use ($pdf, $outputlangs, $fs, $colW, $pad, $labelW, $lineH) {
            $pdf->SetFont('', '', $fs - 1);
            $value = $outputlangs->convToOutputCharset($row[1]);
            if ($row[2]) {
                return $lineH + max($lineH, $pdf->getStringHeight($colW - 2 * $pad, $value));
            }
            return max($lineH, $pdf->getStringHeight($colW - 2 * $pad - $labelW, $value));
        };
        $leftH = 0;
        foreach ($left as $row) {
            $leftH += $rowHeight($row);
        }
        $rightH = 0;
        foreach ($right as $row) {
            $rightH += $rowHeight($row);
        }
        // Label right after the number, same font size (one baseline)
        $pdf->SetFont('', 'B', $fs);
        $numberW = ceil($pdf->GetStringWidth($outputlangs->convToOutputCharset($eq->equipment_number))) + 6;
        $pdf->SetFont('', '', $fs);
        $barH = max($lineH, $pdf->getStringHeight($w - 2 * $pad - $numberW, $outputlangs->convToOutputCharset($eq->label))) + 3;
        $pdf->SetFont('', '', $fs - 2);
        $detailH = $detailText !== '' ? $pdf->getStringHeight($w - 2 * $pad, $detailText) + 2.5 : 0;
        $colsH = $colTitleH + max($leftH, $rightH) + 2;
        $blockH = $barH + $detailH + $colsH + $checkH;

        $this->ensureSpace($pdf, $fichinter, $outputlangs, $blockH);
        $y0 = $pdf->GetY();

        // Title bar: equipment number and label
        $pdf->SetFillColor(230, 230, 230);
        $pdf->RoundedRect($x, $y0, $w, $barH, $this->corner_radius, '1001', 'F');
        $pdf->SetTextColor(...EqmPdfHead::titleColor());
        $pdf->SetFont('', 'B', $fs);
        $pdf->SetXY($x + $pad, $y0 + 1.5);
        $pdf->Cell($numberW, $lineH, $outputlangs->convToOutputCharset($eq->equipment_number), 0, 0, 'L');
        $pdf->SetFont('', '', $fs);
        $pdf->MultiCell($w - 2 * $pad - $numberW, $lineH, $outputlangs->convToOutputCharset($eq->label), 0, 'L', false, 1, $x + $pad + $numberW, $y0 + 1.5);

        // Details: type, serial number, manufacturer, location
        $yCols = $y0 + $barH;
        if ($detailText !== '') {
            $pdf->SetTextColor(80, 80, 80);
            $pdf->SetFont('', '', $fs - 2);
            $pdf->MultiCell($w - 2 * $pad, 3.5, $detailText, 0, 'L', false, 1, $x + $pad, $yCols + 1.2);
            $yCols += $detailH;
        }

        // Commissioning (left) and acceptance (right)
        foreach (array(array($x, 'Inbetriebnahme', $left), array($x + $colW, 'Abnahme', $right)) as $col) {
            list($cx, $title, $rows) = $col;
            $pdf->SetTextColor(...EqmPdfHead::titleColor());
            $pdf->SetFont('', 'B', $fs - 1);
            $pdf->SetXY($cx + $pad, $yCols + 1.5);
            $pdf->Cell($colW - 2 * $pad, $lineH, $title, 0, 0, 'L');

            $pdf->SetTextColor(0, 0, 0);
            $ry = $yCols + $colTitleH;
            foreach ($rows as $row) {
                $h = $rowHeight($row);
                $value = $outputlangs->convToOutputCharset($row[1]);
                $pdf->SetFont('', 'B', $fs - 1);
                $pdf->SetXY($cx + $pad, $ry);
                if ($row[2]) {
                    $pdf->Cell($colW - 2 * $pad, $lineH, $outputlangs->convToOutputCharset($row[0]), 0, 0, 'L');
                    $pdf->SetFont('', '', $fs - 1);
                    $pdf->MultiCell($colW - 2 * $pad, $lineH, $value, 0, 'L', false, 1, $cx + $pad, $ry + $lineH);
                } else {
                    $pdf->Cell($labelW, $lineH, $outputlangs->convToOutputCharset($row[0]), 0, 0, 'L');
                    $pdf->SetFont('', '', $fs - 1);
                    $pdf->MultiCell($colW - 2 * $pad - $labelW, $lineH, $value, 0, 'L', false, 1, $cx + $pad + $labelW, $ry);
                }
                $ry += $h;
            }
        }

        // Frame and dividers
        $yCheck = $yCols + $colsH;
        $pdf->SetDrawColor(128, 128, 128);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($x, $yCols, $x + $w, $yCols);
        $pdf->Line($x + $colW, $yCols, $x + $colW, $yCheck);
        $pdf->Line($x, $yCheck, $x + $w, $yCheck);
        $pdf->RoundedRect($x, $y0, $w, $blockH, $this->corner_radius, '1234', 'D');

        // Instruction and test book
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('', '', $fs - 1);
        $boxY = $yCheck + ($checkH - 3.2) / 2;
        $this->checkbox($pdf, $x + $pad, $boxY, !empty($eq->instruction_done));
        $pdf->SetXY($x + $pad + 5, $yCheck);
        $pdf->Cell($colW - 2 * $pad - 5, $checkH, 'Einweisung erfolgt', 0, 0, 'L');
        $this->checkbox($pdf, $x + $colW + $pad, $boxY, !empty($eq->testbook_handed));
        $pdf->SetXY($x + $colW + $pad + 5, $yCheck);
        $pdf->Cell($colW - 2 * $pad - 5, $checkH, $outputlangs->convToOutputCharset('Prüfbuch übergeben'), 0, 0, 'L');

        $pdf->SetY($y0 + $blockH + 5);
    }

    /**
     * Signatures of technician and client at the bottom of the last page, place and date below
     *
     * @param TCPDF     $pdf         PDF
     * @param Fichinter $fichinter   Service order
     * @param User      $user        Technician
     * @param Translate $outputlangs Output language
     * @return void
     */
    protected function signatureBlock($pdf, $fichinter, $user, $outputlangs)
    {
        global $conf;

        $fs = pdf_getPDFFontSize($outputlangs);
        $x = $this->marge_gauche;
        $gap = 10;
        $boxW = ($this->contentWidth - $gap) / 2;
        $boxH = 25;
        $blockH = 6 + $boxH + 8;

        // Like on a form: always at the bottom of the page
        $this->ensureSpace($pdf, $fichinter, $outputlangs, $blockH + 4);
        $top = $this->bottomLimit - $blockH;

        $customerSignature = '';
        $signatureDir = $conf->ficheinter->dir_output.'/'.dol_sanitizeFileName($fichinter->ref).'/signatures';
        if (is_dir($signatureDir)) {
            foreach (scandir($signatureDir) as $file) {
                if (preg_match('/_signature\.png$/', $file)) {
                    $customerSignature = $signatureDir.'/'.$file;
                    break;
                }
            }
        }
        $techSignature = DOL_DATA_ROOT.'/equipmentmanager/signatures/user_'.((int) $user->id).'.png';
        if (!file_exists($techSignature)) {
            $techSignature = '';
        }

        $signerName = $this->signerName($fichinter);
        $this->signatureBox($pdf, $outputlangs, $x, $top, $boxW, $boxH, 'Techniker: '.$user->getFullName($outputlangs), $techSignature, '(Keine Unterschrift hinterlegt)');
        $this->signatureBox($pdf, $outputlangs, $x + $boxW + $gap, $top, $boxW, $boxH, 'Auftraggeber:'.($signerName !== '' ? ' '.$signerName : ''), $customerSignature, '(Keine Unterschrift vorhanden)');

        // Place (town of the Objektadresse, else of the client) and date
        $town = '';
        $objectAddress = Equipment::getObjectAddressForDocument($this->db, 'fichinter', $fichinter->id);
        if ($objectAddress && !empty($objectAddress->town)) {
            $town = $objectAddress->town;
        } elseif (is_object($fichinter->thirdparty) && !empty($fichinter->thirdparty->town)) {
            $town = $fichinter->thirdparty->town;
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('', '', $fs - 1);
        $pdf->SetXY($x, $top + 6 + $boxH + 2);
        $pdf->Cell($boxW, 5, $outputlangs->convToOutputCharset(($town !== '' ? $town.', ' : '').dol_print_date(dol_now(), 'day')), 0, 0, 'L');
    }

    /**
     * Label and framed box with a signature image (or a placeholder)
     *
     * @param TCPDF     $pdf         PDF
     * @param Translate $outputlangs Output language
     * @param float     $x           Left
     * @param float     $y           Top of the label
     * @param float     $w           Width
     * @param float     $h           Height of the box
     * @param string    $label       Label above the box
     * @param string    $image       Signature image ('' = none)
     * @param string    $placeholder Text when there is no image
     * @return void
     */
    protected function signatureBox($pdf, $outputlangs, $x, $y, $w, $h, $label, $image, $placeholder)
    {
        $fs = pdf_getPDFFontSize($outputlangs);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('', 'B', $fs - 1);
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, 5, $outputlangs->convToOutputCharset($label), 0, 0, 'L');

        $boxY = $y + 6;
        $pdf->SetDrawColor(128, 128, 128);
        $pdf->SetLineWidth(0.2);
        $pdf->RoundedRect($x, $boxY, $w, $h, $this->corner_radius, '1234', 'D');
        if ($image !== '') {
            $pdf->Image($image, $x + 2, $boxY + 2, $w - 4, $h - 4, '', '', '', false, 300, '', false, false, 0, 'CM');
        } else {
            $pdf->SetFont('', 'I', $fs - 3);
            $pdf->SetTextColor(150, 150, 150);
            $pdf->SetXY($x, $boxY + ($h - 5) / 2);
            $pdf->Cell($w, 5, $placeholder, 0, 0, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }
    }

    /**
     * Name of the person who signed (online signature), else the billing or customer contact
     *
     * @param Fichinter $fichinter Service order
     * @return string
     */
    protected function signerName($fichinter)
    {
        $name = '';
        $resql = $this->db->query("SELECT online_sign_name FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".((int) $fichinter->id));
        if ($resql && ($obj = $this->db->fetch_object($resql))) {
            $name = trim((string) $obj->online_sign_name);
        }
        if ($name === '') {
            $contacts = $fichinter->liste_contact(-1, 'external');
            if (is_array($contacts)) {
                foreach ($contacts as $contact) {
                    if ($contact['code'] == 'BILLING' || $contact['code'] == 'CUSTOMER') {
                        $name = trim($contact['firstname'].' '.$contact['lastname']);
                        break;
                    }
                }
            }
        }

        return $name;
    }

    /**
     * Small checkbox, crossed when checked
     *
     * @param TCPDF $pdf     PDF
     * @param float $x       Left
     * @param float $y       Top
     * @param bool  $checked Crossed
     * @return void
     */
    protected function checkbox($pdf, $x, $y, $checked)
    {
        $s = 3.2;
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.2);
        $pdf->Rect($x, $y, $s, $s, 'D');
        if ($checked) {
            $pdf->SetLineWidth(0.35);
            $pdf->Line($x + 0.7, $y + 0.7, $x + $s - 0.7, $y + $s - 0.7);
            $pdf->Line($x + $s - 0.7, $y + 0.7, $x + 0.7, $y + $s - 0.7);
            $pdf->SetLineWidth(0.2);
        }
        $pdf->SetDrawColor(128, 128, 128);
    }

    /**
     * Date of the database as day, '-' if empty
     *
     * @param string|null $value Date from the database
     * @return string
     */
    protected function formatDate($value)
    {
        if (empty($value)) {
            return '-';
        }

        return dol_print_date($this->db->jdate($value), 'day');
    }
}
