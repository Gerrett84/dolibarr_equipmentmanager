<?php
/**
 * Equipment created in the PWA: remembered per service order and listed in an
 * internal PDF in the documents of the order, so the office can complete the data.
 */

// The name carries no order number on purpose: Dolibarr preselects the newest file
// named like the order when mailing from the backend.
define('EQM_NEW_EQUIPMENT_PDF', 'Intern_Neue_Anlagen.pdf');

/**
 * Remember an equipment created for a service order
 *
 * @param DoliDB $db          Database handler
 * @param int    $orderId     Order id
 * @param int    $equipmentId Equipment id
 * @param User   $user        Creator
 * @return bool
 */
function eqmRememberNewEquipment($db, $orderId, $equipmentId, $user)
{
    $table = MAIN_DB_PREFIX."equipmentmanager_new_equipment";
    // Created on first use, so a file update needs no re-activation of the module
    $db->query("CREATE TABLE IF NOT EXISTS ".$table." ("
        ."rowid integer AUTO_INCREMENT PRIMARY KEY, fk_intervention integer NOT NULL, fk_equipment integer NOT NULL,"
        ." fk_user_creat integer, date_creation datetime, INDEX idx_eqm_new_equipment (fk_intervention)) ENGINE=innodb");

    return (bool) $db->query("INSERT INTO ".$table." (fk_intervention, fk_equipment, fk_user_creat, date_creation)"
        ." VALUES (".(int) $orderId.", ".(int) $equipmentId.", ".(int) $user->id.", '".$db->idate(dol_now())."')");
}

/**
 * Write (or rewrite) the internal PDF of an order. Does nothing if no equipment was
 * created for it.
 *
 * @param DoliDB $db      Database handler
 * @param int    $orderId Order id
 * @return int 1 = written, 0 = nothing to list, -1 = error
 */
function eqmWriteNewEquipmentPdf($db, $orderId)
{
    global $conf, $langs;

    $p = MAIN_DB_PREFIX;
    $sql = "SELECT e.equipment_number, e.equipment_type, e.label, e.location_note, e.manufacturer, e.door_wings, e.serial_number,";
    $sql .= " n.date_creation, u.firstname, u.lastname, l.link_type";
    $sql .= " FROM ".$p."equipmentmanager_new_equipment n";
    $sql .= " INNER JOIN ".$p."equipmentmanager_equipment e ON e.rowid = n.fk_equipment";
    $sql .= " LEFT JOIN ".$p."user u ON u.rowid = n.fk_user_creat";
    $sql .= " LEFT JOIN ".$p."equipmentmanager_intervention_link l ON l.fk_intervention = n.fk_intervention AND l.fk_equipment = n.fk_equipment";
    $sql .= " WHERE n.fk_intervention = ".(int) $orderId." ORDER BY n.rowid";
    $res = $db->query($sql);
    if (!$res || !$db->num_rows($res)) {
        return 0; // also while the table does not exist yet
    }

    require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
    require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $order = new Fichinter($db);
    if ($order->fetch($orderId) <= 0) {
        return -1;
    }
    $order->fetch_thirdparty();
    $langs->load('equipmentmanager@equipmentmanager');

    $esc = function ($text) {
        return dol_escape_htmltag((string) $text, 0, 1);
    };
    $place = function ($soc) {
        return $soc ? implode(', ', array_filter(array($soc->name, $soc->address, trim($soc->zip.' '.$soc->town)))) : '';
    };
    $address = null;
    $addressId = Equipment::getInterventionAddressId($db, $orderId);
    if ($addressId > 0) {
        require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
        $address = new Societe($db);
        $address->fetch($addressId);
    }
    $types = Equipment::getEquipmentTypesTranslated($db, $langs);
    $linkNames = array('service' => 'Service', 'maintenance' => 'Wartung', 'montage' => 'Montage');

    $columns = array('Anlagen-Nr.' => 11, 'Typ' => 13, 'Bezeichnung' => 17, 'Standort' => 15, 'Hersteller / Flügel' => 13,
        'Seriennummer' => 11, 'angelegt' => 11, 'im Auftrag' => 9);
    $html = '<table border="0.5" cellpadding="3"><thead><tr style="background-color:#e8e8e8;font-weight:bold;">';
    foreach ($columns as $title => $width) {
        $html .= '<td width="'.$width.'%">'.$title.'</td>';
    }
    $html .= '</tr></thead>';
    while ($row = $db->fetch_object($res)) {
        $cells = array(
            $esc($row->equipment_number),
            $esc(html_entity_decode($types[$row->equipment_type] ?? $row->equipment_type, ENT_QUOTES, 'UTF-8')),
            $esc($row->label),
            nl2br($esc($row->location_note)),
            $esc($row->manufacturer).($row->door_wings ? '<br>'.(int) $row->door_wings.'-flüglig' : ''),
            $esc($row->serial_number),
            dol_print_date($db->jdate($row->date_creation), '%d.%m.%Y').'<br>'.$esc(trim($row->firstname.' '.$row->lastname)),
            $linkNames[$row->link_type] ?? 'nicht zugeordnet',
        );
        $html .= '<tr nobr="true">';
        $i = 0;
        foreach ($columns as $width) {
            $html .= '<td width="'.$width.'%">'.$cells[$i++].'</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</table>';

    $pdf = pdf_getInstance(array(297, 210));
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(12, 12, 12);
    $pdf->SetAutoPageBreak(true, 12);
    $pdf->AddPage('L');
    $font = pdf_getPDFFont($langs);
    $pdf->SetFont($font, 'B', 14);
    $pdf->MultiCell(0, 7, 'INTERN – Neue Anlagen aus der PWA', 0, 'L');
    $pdf->SetFont($font, '', 10);
    $pdf->MultiCell(0, 5, 'Serviceauftrag: '.$order->ref."\nAuftraggeber: ".$place($order->thirdparty)."\nObjektadresse: ".$place($address), 0, 'L');
    $pdf->Ln(3);
    $pdf->SetFont($font, '', 8.5);
    $pdf->writeHTML($html, true, false, false, false, '');
    $pdf->Ln(2);
    $pdf->SetFont($font, '', 10);
    $pdf->MultiCell(0, 5, 'Bitte im Büro prüfen: Daten der Anlagen, Wartungsvertrag (steht auf „Kein Vertrag“) und Wartungsmonat.', 0, 'L');

    $dir = $conf->ficheinter->dir_output.'/'.dol_sanitizeFileName($order->ref);
    if (dol_mkdir($dir) < 0) {
        return -1;
    }
    $pdf->Output($dir.'/'.EQM_NEW_EQUIPMENT_PDF, 'F');
    dolChmod($dir.'/'.EQM_NEW_EQUIPMENT_PDF);

    return 1;
}
