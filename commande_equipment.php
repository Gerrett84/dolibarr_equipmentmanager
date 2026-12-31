<?php
/* Copyright (C) 2024-2025 Equipment Manager
 *
 * Equipment-Tab on Commande (Auftrag) Card
 * v4.4: Link equipment to orders for automatic transfer to interventions
 */

// Load Dolibarr environment
$res = 0;
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/order.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/documentequipmentlink.class.php');

$langs->loadLangs(array('orders', 'equipmentmanager@equipmentmanager'));

$id = GETPOST('id', 'int');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$equipment_id = GETPOST('equipment_id', 'int');
$link_type = GETPOST('link_type', 'alpha') ?: 'service';

$object = new Commande($db);

if ($id > 0 || !empty($ref)) {
    $result = $object->fetch($id, $ref);
    if ($result <= 0) {
        dol_print_error($db, 'Failed to load order');
        exit;
    }
    $object->fetch_thirdparty();
}

$permissiontoread = $user->hasRight('commande', 'lire');
$permissiontoadd = $user->hasRight('commande', 'creer');

if (!$permissiontoread) {
    accessforbidden();
}

dol_include_once('/equipmentmanager/lib/order_equipment.lib.php');

/*
 * Actions
 */

// Import equipment from linked Propal
if ($action == 'import_from_propal' && $permissiontoadd) {
    $propal_id = GETPOST('propal_id', 'int');
    if ($propal_id > 0) {
        $count = DocumentEquipmentLink::copyLinks($db, $propal_id, 'propal', $object->id, 'commande', $user);
        if ($count > 0) {
            setEventMessages($langs->trans('EquipmentImported', $count), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('NoEquipmentToImport'), null, 'warnings');
        }
    }
    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Set / change the Objektadresse - the same field as on the card (v6.3.2), so it is
// printed on the document even without equipment. Changing it here is only possible
// while no equipment of another address is linked.
if ($action == 'set_address' && $permissiontoadd) {
    $newAddress = GETPOSTINT('fk_address');
    $sqlChk = "SELECT s.rowid FROM ".MAIN_DB_PREFIX."societe s";
    $sqlChk .= " INNER JOIN ".MAIN_DB_PREFIX."societe_extrafields se ON se.fk_object = s.rowid AND se.equipmentmanager_object_address = 1";
    $sqlChk .= " WHERE s.rowid = ".(int)$newAddress;
    $resChk = $db->query($sqlChk);
    if ($newAddress <= 0 || !$resChk || !$db->num_rows($resChk)) {
        setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('ObjectAddress')), null, 'errors');
    } else {
        $sqlMis = "SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."equipmentmanager_commande_equipment l";
        $sqlMis .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sqlMis .= " WHERE l.fk_commande = ".(int)$object->id." AND COALESCE(e.fk_address, 0) <> ".(int)$newAddress;
        $mis = $db->fetch_object($db->query($sqlMis));
        if ($mis && (int)$mis->nb > 0) {
            setEventMessages($langs->trans('ObjectAddressChangeBlocked'), null, 'errors');
        } elseif (Equipment::setDocumentAddressId($db, 'commande', $object->id, $newAddress)) {
            setEventMessages($langs->trans('ObjectAddressSetOnDocument'), null, 'mesgs');
        } else {
            setEventMessages($db->lasterror(), null, 'errors');
        }
    }
    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Contact persons, changed on the card
if ($action == 'set_contact' && $permissiontoadd && $object->id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');
    if (eqmSetContactField($db, $object, GETPOST('which', 'aZ09'), GETPOSTINT('contact_id'), $user)) {
        setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
    } else {
        setEventMessages($object->error ?: $db->lasterror(), null, 'errors');
    }
    header("Location: ".eqmOrderCardUrl('commande', $object->id));
    exit;
}

// Order type: applies to all equipment of the order
dol_include_once('/equipmentmanager/lib/order_type.lib.php');
if ($action == 'set_order_type' && $permissiontoadd && $object->id > 0) {
    if (eqmOrderTypeChangeable($db, $object) && eqmSetOrderType($db, 'commande', $object->id, GETPOST('order_type', 'aZ09'))) {
        setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
    }
    dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');
    header("Location: ".(GETPOST('backto', 'aZ09') === 'card' ? eqmOrderCardUrl('commande', $object->id) : $_SERVER["PHP_SELF"]."?id=".$object->id));
    exit;
}

// Link equipment
if ($action == 'link' && $permissiontoadd && $equipment_id > 0 && in_array($link_type, array('maintenance', 'service', 'montage'))) {
    $link = new DocumentEquipmentLink($db, 'commande');
    $link->fk_document = $object->id;
    $link->fk_equipment = $equipment_id;
    $link->link_type = $link_type;

    $typeBefore = eqmOrderType($db, 'commande', $object->id);
    $result = $link->create($user);
    if ($result > 0) {
        if ($typeBefore !== 'mixed') {
            eqmSetOrderType($db, 'commande', $object->id, $link_type);
        }
        $msg = array('maintenance' => 'EquipmentLinkedMaintenance', 'montage' => 'EquipmentLinkedMontage')[$link_type] ?? 'EquipmentLinkedService';
        setEventMessages($langs->trans($msg), null, 'mesgs');
    } else {
        if (strpos($link->error, 'Duplicate') !== false) {
            setEventMessages($langs->trans('EquipmentAlreadyLinked'), null, 'warnings');
        } else {
            setEventMessages($link->error, null, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Bulk link equipment
$toselect = GETPOST('toselect', 'array');
if ($action == 'bulk_link' && $permissiontoadd && !empty($toselect) && in_array($link_type, array('maintenance', 'service', 'montage'))) {
    $success_count = 0;
    $skip_count = 0;
    $mismatch_count = 0;

    $typeBefore = eqmOrderType($db, 'commande', $object->id);

    foreach ($toselect as $eq_id) {
        $link = new DocumentEquipmentLink($db, 'commande');
        $link->fk_document = $object->id;
        $link->fk_equipment = $eq_id;
        $link->link_type = $link_type;

        $result = $link->create($user);
        if ($result > 0) {
            $success_count++;
        } elseif ($result == -2) {
            $mismatch_count++;
        } else {
            $skip_count++;
        }
    }

    if ($success_count > 0 && $typeBefore !== 'mixed') {
        eqmSetOrderType($db, 'commande', $object->id, $link_type);
    }
    if ($success_count > 0) {
        $msg = array('maintenance' => 'EquipmentLinkedMaintenance', 'montage' => 'EquipmentLinkedMontage')[$link_type] ?? 'EquipmentLinkedService';
        setEventMessages($langs->trans($msg).' ('.$success_count.')', null, 'mesgs');
    }
    if ($skip_count > 0) {
        setEventMessages($langs->trans('EquipmentAlreadyLinked').' ('.$skip_count.')', null, 'warnings');
    }
    if ($mismatch_count > 0) {
        setEventMessages($langs->trans('EquipmentAddressMismatch').' ('.$mismatch_count.')', null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Unlink equipment
if ($action == 'unlink' && $permissiontoadd && $equipment_id > 0) {
    $link = new DocumentEquipmentLink($db, 'commande');
    $result = $link->deleteByDocumentAndEquipment($object->id, $equipment_id);

    if ($result > 0) {
        setEventMessages($langs->trans('EquipmentUnlinked'), null, 'mesgs');
    } else {
        setEventMessages($link->error, null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Update link type
if ($action == 'update_link_type' && $permissiontoadd && $equipment_id > 0) {
    $new_type = GETPOST('new_link_type', 'alpha');
    if (in_array($new_type, array('maintenance', 'service', 'montage'))) {
        $sql = "UPDATE ".MAIN_DB_PREFIX."equipmentmanager_commande_equipment";
        $sql .= " SET link_type = '".$db->escape($new_type)."'";
        $sql .= " WHERE fk_commande = ".(int)$object->id;
        $sql .= " AND fk_equipment = ".(int)$equipment_id;

        if ($db->query($sql)) {
            setEventMessages($langs->trans('LinkTypeUpdated'), null, 'mesgs');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans('Order').' - '.$langs->trans('Equipment');
llxHeader('', $title);

if ($object->id > 0) {
    $head = commande_prepare_head($object);

    print dol_get_fiche_head($head, 'equipmentmanager', $langs->trans('Order'), -1, 'order');

    // Banner
    $linkback = '<a href="'.DOL_URL_ROOT.'/commande/list.php?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';

    $morehtmlref = '<div class="refidno">';
    $morehtmlref .= $object->thirdparty->getNomUrl(1, 'customer');
    $morehtmlref .= '</div>';

    dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

    print '<div class="fichecenter">';
    print '<div class="underbanner clearboth"></div>';
    print '</div>';

    eqmPrintOrderTypeBar($db, 'commande', $object->id, $permissiontoadd && eqmOrderTypeChangeable($db, $object));
    print dol_get_fiche_end();

    // Check for linked Propal with equipment
    $linkedPropals = array();
    $sql = "SELECT ee.fk_source, p.ref, p.rowid";
    $sql .= " FROM ".MAIN_DB_PREFIX."element_element as ee";
    $sql .= " INNER JOIN ".MAIN_DB_PREFIX."propal as p ON p.rowid = ee.fk_source";
    $sql .= " WHERE ee.fk_target = ".(int)$object->id;
    $sql .= " AND ee.sourcetype = 'propal'";
    $sql .= " AND ee.targettype = 'commande'";

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            // Check if propal has equipment linked
            $sqlCheck = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."equipmentmanager_propal_equipment WHERE fk_propal = ".(int)$obj->rowid;
            $resCheck = $db->query($sqlCheck);
            if ($resCheck) {
                $objCheck = $db->fetch_object($resCheck);
                if ($objCheck->nb > 0) {
                    $linkedPropals[] = $obj;
                }
            }
        }
        $db->free($resql);
    }

    // Show import from Propal section if there are linked propals with equipment
    if (count($linkedPropals) > 0 && $permissiontoadd) {
        print '<div class="info" style="margin-bottom: 15px;">';
        print '<span class="fa fa-info-circle paddingright"></span>';
        print $langs->trans('PropalHasEquipment').' ';
        foreach ($linkedPropals as $lp) {
            print '<a href="'.DOL_URL_ROOT.'/comm/propal/card.php?id='.$lp->rowid.'">'.$lp->ref.'</a> ';
            print '<a class="button small" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=import_from_propal&propal_id='.$lp->rowid.'&token='.newToken().'">';
            print '<span class="fa fa-download"></span> '.$langs->trans('ImportEquipment');
            print '</a> ';
        }
        print '</div>';
    }

    // Get customer's equipment
    $customer_id = $object->socid;
    $equipment_list = array();

    $show_all = GETPOST('show_all', 'int');
    $filter_address = GETPOST('filter_address', 'int');

    // Once equipment with an Objektadresse is already linked, lock the picker to
    // that address - a document must not mix equipment from different
    // Objektadressen (see Equipment::getObjectAddressForDocument()).
    $lockedAddressObj = Equipment::getObjectAddressForDocument($db, 'commande', $object->id);
    $lockedAddressId = $lockedAddressObj !== null ? (int)$lockedAddressObj->id : 0;
    if ($lockedAddressId > 0) {
        $filter_address = $lockedAddressId;
        $show_all = 1; // ignore fk_soc - the address itself is now the only relevant filter
    }

    // Objektadresse filter dropdown: addresses actually in use among the
    // relevant equipment (scoped to the customer unless show_all is checked)
    $address_options = array();
    $sql_fa = "SELECT DISTINCT s.rowid, s.nom, s.town FROM ".MAIN_DB_PREFIX."societe s";
    $sql_fa .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.fk_address = s.rowid";
    $sql_fa .= " WHERE e.entity IN (".getEntity('equipmentmanager').")";
    if (!$show_all) {
        $sql_fa .= " AND e.fk_soc = ".(int)$customer_id;
    }
    $sql_fa .= " ORDER BY s.town, s.nom";
    $resql_fa = $db->query($sql_fa);
    if ($resql_fa) {
        while ($obj_fa = $db->fetch_object($resql_fa)) {
            $fa_label = $obj_fa->nom;
            if ($obj_fa->town) $fa_label .= ' - '.$obj_fa->town;
            $address_options[$obj_fa->rowid] = $fa_label;
        }
    }

    $sql = "SELECT e.rowid, e.equipment_number, e.label, e.equipment_type, e.location_note,";
    $sql .= " addr_s.address, addr_s.zip, addr_s.town";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment as e";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as addr_s ON addr_s.rowid = e.fk_address";
    $sql .= " WHERE e.entity IN (".getEntity('equipmentmanager').")";
    if (!$show_all) {
        $sql .= " AND e.fk_soc = ".(int)$customer_id;
    }
    if ($filter_address > 0) {
        $sql .= " AND e.fk_address = ".(int)$filter_address;
    }
    $sql .= " ORDER BY e.equipment_number ASC";

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $equipment_list[$obj->rowid] = $obj;
        }
        $db->free($resql);
    }

    // Get already linked equipment
    $linkHelper = new DocumentEquipmentLink($db, 'commande');
    $linked_equipment = $linkHelper->fetchAllByDocument($object->id);
    $linked_ids = array();
    foreach ($linked_equipment as $link) {
        $linked_ids[$link->fk_equipment] = $link;
    }

    // Equipment type labels
    $type_labels = Equipment::getEquipmentTypesTranslated($db, $langs);

    print '<br>';

    // ========================================================================
    // SECTION 1: Linked Equipment (with copy button)
    // ========================================================================

    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';

    print '<tr class="liste_titre">';
    print '<th colspan="8">';
    print '<span class="fa fa-link paddingright"></span>'.$langs->trans('LinkedEquipment');
    if (count($linked_equipment) > 0) {
        print ' <button type="button" class="button small" onclick="copyAllEquipment()" title="'.$langs->trans('CopyAllToClipboard').'">';
        print '<span class="fa fa-clipboard"></span> '.$langs->trans('CopyAll');
        print '</button>';
    }
    print '</th>';
    print '</tr>';

    if (count($linked_equipment) > 0) {
        print '<tr class="liste_titre">';
        print '<th>'.$langs->trans('EquipmentNumber').'</th>';
        print '<th>'.$langs->trans('Label').'</th>';
        print '<th>'.$langs->trans('Type').'</th>';
        print '<th>'.$langs->trans('LocationNote').'</th>';
        print '<th class="center">'.$langs->trans('LinkType').'</th>';
        print '<th class="center" width="120">'.$langs->trans('Actions').'</th>';
        print '</tr>';

        foreach ($linked_equipment as $link) {
            print '<tr class="oddeven">';

            // Equipment number with copy button
            print '<td>';
            print '<strong>'.dol_escape_htmltag($link->equipment_number).'</strong>';
            print ' <button type="button" class="button-clipboard" onclick="copyEquipment(\''.dol_escape_htmltag(dol_escape_js($link->equipment_number)).'\', \''.dol_escape_htmltag(dol_escape_js($link->equipment_label)).'\', \''.dol_escape_htmltag(dol_escape_js($link->location_note)).'\')" title="'.$langs->trans('CopyToClipboard').'">';
            print '<span class="fa fa-clipboard"></span>';
            print '</button>';
            print '</td>';

            // Label
            print '<td>'.dol_escape_htmltag($link->equipment_label).'</td>';

            // Type
            print '<td>';
            print isset($type_labels[$link->equipment_type]) ? $type_labels[$link->equipment_type] : dol_escape_htmltag($link->equipment_type);
            print '</td>';

            // Location
            print '<td>'.dol_escape_htmltag($link->location_note).'</td>';

            // Link type with toggle
            print '<td class="center">';
            if ($link->link_type == 'maintenance') {
                print '<span class="badge badge-status4" style="background:#e8f5e9;color:#2e7d32;padding:3px 8px;border-radius:4px;">'.$langs->trans('MaintenanceWork').'</span>';
            } elseif ($link->link_type == 'montage') {
                print '<span class="badge" style="background:#fff9c4;color:#7a5c00;padding:3px 8px;border-radius:4px;">'.$langs->trans('MontageWork').'</span>';
            } else {
                print '<span class="badge badge-status1" style="background:#fff3e0;color:#e65100;padding:3px 8px;border-radius:4px;">'.$langs->trans('ServiceWork').'</span>';
            }
            if ($permissiontoadd) {
                $new_type = array('service' => 'montage', 'montage' => 'maintenance', 'maintenance' => 'service')[$link->link_type] ?? 'service';
                print ' <a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=update_link_type&equipment_id='.$link->fk_equipment.'&new_link_type='.$new_type.'&token='.newToken().'" title="'.$langs->trans('ToggleLinkType').'">';
                print '<span class="fa fa-exchange"></span>';
                print '</a>';
            }
            print '</td>';

            // Actions
            print '<td class="center nowraponall">';
            print eqmEquipmentRowActions($object, $link->fk_equipment, $link->link_type);
            if ($permissiontoadd) {
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=unlink&equipment_id='.$link->fk_equipment.'&token='.newToken().'" onclick="return confirm(\''.$langs->trans('ConfirmUnlinkEquipment').'\');">';
                print img_delete();
                print '</a>';
            }
            print '</td>';

            print '</tr>';
        }
    } else {
        print '<tr><td colspan="8" class="opacitymedium center" style="padding: 20px;">';
        print $langs->trans('NoEquipmentLinked');
        print '</td></tr>';
    }

    print '</table>';
    print '</div>';

    print '<br>';

    // ========================================================================
    // SECTION 2: Available Equipment to Link
    // ========================================================================

    // Filter out already linked equipment
    $available_equipment = array();
    foreach ($equipment_list as $eq_id => $eq) {
        if (!isset($linked_ids[$eq_id])) {
            $available_equipment[$eq_id] = $eq;
        }
    }

    if ($permissiontoadd) {
        // Filter bar (GET, reloads the page with the chosen filters) - locked to a
        // single, fixed Objektadresse once equipment from one has been linked.
        if ($lockedAddressId > 0) {
            $lockedLabel = $address_options[$lockedAddressId] ?? '';
            if ($lockedLabel === '') {
                $resLbl = $db->query("SELECT nom, town FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int)$lockedAddressId);
                if ($resLbl && ($lbl = $db->fetch_object($resLbl))) {
                    $lockedLabel = $lbl->nom.($lbl->town ? ' - '.$lbl->town : '');
                }
            }
            print '<div style="margin-bottom: 8px;">';
            print '<span class="fa fa-lock paddingright"></span>';
            print $langs->trans('ObjectAddress').': <strong>'.dol_escape_htmltag($lockedLabel).'</strong>';
            if (empty($linked_ids)) {
                // No equipment linked: the address may still be changed here
                $allAddr = array();
                $resAll = $db->query("SELECT s.rowid, s.nom, s.town FROM ".MAIN_DB_PREFIX."societe s"
                    ." INNER JOIN ".MAIN_DB_PREFIX."societe_extrafields se ON se.fk_object = s.rowid AND se.equipmentmanager_object_address = 1"
                    ." WHERE s.entity IN (".getEntity('societe').") ORDER BY s.town, s.nom");
                while ($resAll && ($oa = $db->fetch_object($resAll))) {
                    $allAddr[$oa->rowid] = $oa->nom.($oa->town ? ' - '.$oa->town : '');
                }
                print ' &nbsp; <form method="POST" action="'.$_SERVER["PHP_SELF"].'" style="display:inline;">';
                print '<input type="hidden" name="token" value="'.newToken().'">';
                print '<input type="hidden" name="id" value="'.$object->id.'">';
                print '<input type="hidden" name="action" value="set_address">';
                print '<select name="fk_address" id="change_address_select" class="flat minwidth300">';
                foreach ($allAddr as $aid => $alabel) {
                    print '<option value="'.$aid.'"'.($aid == $lockedAddressId ? ' selected' : '').'>'.dol_escape_htmltag($alabel).'</option>';
                }
                print '</select>';
                print ajax_combobox('change_address_select');
                print ' <input type="submit" class="button smallpaddingimp" value="'.$langs->trans('Modify').'">';
                print '</form>';
            } else {
                print ' <span class="opacitymedium">('.$langs->trans('EquipmentAddressLockedHint').')</span>';
            }
            print '</div>';
        } else {
            print '<form method="GET" action="'.$_SERVER["PHP_SELF"].'" style="margin-bottom: 8px;">';
            print '<input type="hidden" name="id" value="'.$object->id.'">';
            print '<div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">';
            print '<select name="filter_address" id="filter_address_select" class="flat minwidth300" onchange="this.form.submit();">';
            print '<option value="">'.$langs->trans('ObjectAddress').' - '.$langs->trans('SelectAll').'</option>';
            foreach ($address_options as $addr_id => $addr_label) {
                $sel = ($filter_address == $addr_id) ? ' selected' : '';
                print '<option value="'.$addr_id.'"'.$sel.'>'.dol_escape_htmltag($addr_label).'</option>';
            }
            print '</select>';
            print ajax_combobox('filter_address_select');
            print '<label><input type="checkbox" name="show_all" value="1"'.($show_all ? ' checked' : '').' onchange="this.form.submit();"> '.$langs->trans('ShowAllObjectAddresses').'</label>';
            print '</div>';
            print '</form>';
            if ($filter_address > 0) {
                // Objektadresse without equipment (e.g. new installation)
                print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" style="margin-bottom: 8px;">';
                print '<input type="hidden" name="token" value="'.newToken().'">';
                print '<input type="hidden" name="id" value="'.$object->id.'">';
                print '<input type="hidden" name="action" value="set_address">';
                print '<input type="hidden" name="fk_address" value="'.(int)$filter_address.'">';
                print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('SetAsObjectAddress')).'">';
                print ' <span class="opacitymedium">'.$langs->trans('SetAsObjectAddressDocHint').'</span>';
                print '</form>';
            }
        }
    }

    if (count($available_equipment) > 0 && $permissiontoadd) {
        print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
        print '<input type="hidden" name="token" value="'.newToken().'">';
        print '<input type="hidden" name="action" value="bulk_link">';
        print '<input type="hidden" name="id" value="'.$object->id.'">';

        print '<div class="div-table-responsive-no-min">';
        print '<table class="noborder centpercent">';

        print '<tr class="liste_titre">';
        print '<th colspan="8">';
        print '<span class="fa fa-cubes paddingright"></span>'.$langs->trans('AvailableEquipment');
        print ' <span class="opacitymedium">('.$object->thirdparty->name.')</span>';
        print '</th>';
        print '</tr>';

        print '<tr class="liste_titre">';
        print '<th class="center" width="40"><input type="checkbox" id="checkall" onclick="toggleCheckAll()"></th>';
        print '<th>'.$langs->trans('EquipmentNumber').'</th>';
        print '<th>'.$langs->trans('Label').'</th>';
        print '<th>'.$langs->trans('Type').'</th>';
        print '<th>'.$langs->trans('LocationNote').'</th>';
        print '<th class="center" width="60">'.$langs->trans('LinkAsMaintenance').'</th>';
        print '<th class="center" width="60">'.$langs->trans('LinkAsService').'</th>';
        print '<th class="center" width="60">'.$langs->trans('LinkAsMontage').'</th>';
        print '</tr>';

        foreach ($available_equipment as $eq_id => $eq) {
            print '<tr class="oddeven">';

            // Checkbox
            print '<td class="center"><input type="checkbox" name="toselect[]" value="'.$eq_id.'" class="equipment-checkbox"></td>';

            // Equipment number
            print '<td><strong>'.dol_escape_htmltag($eq->equipment_number).'</strong></td>';

            // Label
            print '<td>'.dol_escape_htmltag($eq->label).'</td>';

            // Type
            print '<td>';
            print isset($type_labels[$eq->equipment_type]) ? $type_labels[$eq->equipment_type] : dol_escape_htmltag($eq->equipment_type);
            print '</td>';

            // Location
            print '<td>'.dol_escape_htmltag($eq->location_note).'</td>';

            // Maintenance button
            print '<td class="center">';
            print '<a class="button smallpaddingimp" style="background: #4caf50; color: white;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$eq_id.'&link_type=maintenance&token='.newToken().'" title="'.$langs->trans('LinkAsMaintenance').'">';
            print '<span class="fa fa-wrench"></span>';
            print '</a>';
            print '</td>';

            // Service button
            print '<td class="center">';
            print '<a class="button smallpaddingimp" style="background: #ff9800; color: white;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$eq_id.'&link_type=service&token='.newToken().'" title="'.$langs->trans('LinkAsService').'">';
            print '<span class="fa fa-cog"></span>';
            print '</a>';
            print '</td>';

            // Montage button
            print '<td class="center">';
            print '<a class="button smallpaddingimp" style="background: #fdd835; color: #333;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$eq_id.'&link_type=montage&token='.newToken().'" title="'.$langs->trans('LinkAsMontage').'">';
            print '<span class="fa fa-hammer"></span>';
            print '</a>';
            print '</td>';

            print '</tr>';
        }

        print '</table>';
        print '</div>';

        // Bulk action buttons
        print '<div class="center" style="margin-top: 10px;">';
        $barType = eqmOrderType($db, 'commande', $object->id);
        print '<select name="link_type" class="flat">';
        print '<option value="maintenance"'.($barType === 'maintenance' ? ' selected' : '').'>'.$langs->trans('MaintenanceWork').'</option>';
        print '<option value="service"'.($barType === 'service' || !isset(eqmOrderTypes()[$barType]) ? ' selected' : '').'>'.$langs->trans('ServiceWork').'</option>';
        print '<option value="montage"'.($barType === 'montage' ? ' selected' : '').'>'.$langs->trans('MontageWork').'</option>';
        print '</select> ';
        print '<input type="submit" class="button" value="'.$langs->trans('LinkSelected').'">';
        print '</div>';

        print '</form>';
    } elseif (count($equipment_list) == 0) {
        print '<div class="info">';
        print $langs->trans('NoEquipmentForThisCustomer');
        print '</div>';
    }
}

// JavaScript for copy functionality and checkbox handling
?>
<style>
.button-clipboard {
    background: none;
    border: 1px solid #ccc;
    border-radius: 3px;
    padding: 2px 6px;
    cursor: pointer;
    margin-left: 5px;
    font-size: 11px;
}
.button-clipboard:hover {
    background: #f0f0f0;
}
</style>

<script type="text/javascript">
function copyEquipment(number, label, location) {
    var text = 'Anlage ' + number;
    if (label) text += ' (' + label + ')';
    if (location) text += ' - Standort: ' + location;

    copyToClipboard(text);
}

function copyAllEquipment() {
    var rows = document.querySelectorAll('table tr.oddeven');
    var texts = [];

    // Only get from linked equipment section (first table)
    var linkedTable = document.querySelector('.div-table-responsive-no-min table');
    if (linkedTable) {
        linkedTable.querySelectorAll('tr.oddeven').forEach(function(row) {
            var cells = row.querySelectorAll('td');
            if (cells.length >= 4) {
                var number = cells[0].querySelector('strong')?.textContent || '';
                var label = cells[1].textContent.trim();
                var location = cells[3].textContent.trim();

                var text = 'Anlage ' + number;
                if (label) text += ' (' + label + ')';
                if (location) text += ' - Standort: ' + location;
                texts.push(text);
            }
        });
    }

    if (texts.length > 0) {
        copyToClipboard(texts.join('\n'));
    }
}

function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(function() {
            showCopyFeedback('<?php echo $langs->trans("CopiedToClipboard"); ?>');
        });
    } else {
        // Fallback for older browsers
        var textarea = document.createElement('textarea');
        textarea.value = text;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        showCopyFeedback('<?php echo $langs->trans("CopiedToClipboard"); ?>');
    }
}

function showCopyFeedback(msg) {
    // Create temporary tooltip
    var tooltip = document.createElement('div');
    tooltip.textContent = msg;
    tooltip.style.cssText = 'position:fixed;top:20px;right:20px;background:#4caf50;color:white;padding:10px 20px;border-radius:4px;z-index:9999;';
    document.body.appendChild(tooltip);
    setTimeout(function() { tooltip.remove(); }, 2000);
}

function toggleCheckAll() {
    var checkAll = document.getElementById('checkall');
    var checkboxes = document.querySelectorAll('.equipment-checkbox');
    checkboxes.forEach(function(cb) {
        cb.checked = checkAll.checked;
    });
}
</script>
<?php

llxFooter();
$db->close();
