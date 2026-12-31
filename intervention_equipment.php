<?php
/* Copyright (C) 2024 Equipment Manager
 *
 * Equipment-Tab auf Intervention Card v1.5.1
 * FIX: Korrekte SQL-Abfragen und Error-Handling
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

require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/fichinter.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/documentequipmentlink.class.php');
dol_include_once('/equipmentmanager/lib/order_equipment.lib.php');

$langs->loadLangs(array('interventions', 'equipmentmanager@equipmentmanager'));

/**
 * The Objektadresse (fk_address) already in use by this intervention's linked
 * equipment, if any - all equipment on one service order must share it, since
 * it drives the document's Objektadresse (Equipment::getObjectAddressForDocument()).
 *
 * @param DoliDB $db Database handler
 * @param int $intervention_id Intervention id
 * @return int 0 if no equipment with an Objektadresse is linked yet
 */
function getLockedObjectAddressId($db, $intervention_id)
{
    // Since v6.1.8 the Objektadresse is stored on the order itself (falls back to the
    // first linked equipment for older orders and stores that once)
    return Equipment::getInterventionAddressId($db, $intervention_id);
}

$id = GETPOST('id', 'int');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$equipment_id = GETPOST('equipment_id', 'int');
$link_type = GETPOST('link_type', 'alpha');

$object = new Fichinter($db);

if ($id > 0 || !empty($ref)) {
    $result = $object->fetch($id, $ref);
    if ($result <= 0) {
        dol_print_error($db, 'Failed to load intervention');
        exit;
    }
}

$permissiontoread = $user->hasRight('ficheinter', 'lire');
$permissiontoadd = $user->hasRight('ficheinter', 'creer');

if (!$permissiontoread) {
    accessforbidden();
}

/*
 * Actions
 */

// Import equipment from linked Commande
if ($action == 'import_from_commande' && $permissiontoadd) {
    $commande_id = GETPOST('commande_id', 'int');
    if ($commande_id > 0) {
        $count = DocumentEquipmentLink::copyLinks($db, $commande_id, 'commande', $object->id, 'fichinter', $user);
        if ($count > 0) {
            setEventMessages($langs->trans('EquipmentImported', $count), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('NoEquipmentToImport'), null, 'warnings');
        }
    }
    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Set / change the Objektadresse of the order (backend only - fixed for the PWA).
// Changing it is only possible while no equipment of another address is linked.
if ($action == 'set_address' && $permissiontoadd) {
    $newAddress = GETPOSTINT('fk_address');
    $resChk = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int)$newAddress);
    if ($newAddress <= 0 || !$resChk || !$db->num_rows($resChk)) {
        setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('ObjectAddress')), null, 'errors');
    } else {
        $sqlMis = "SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
        $sqlMis .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sqlMis .= " WHERE l.fk_intervention = ".(int)$object->id." AND COALESCE(e.fk_address, 0) <> ".(int)$newAddress;
        $mis = $db->fetch_object($db->query($sqlMis));
        if ($mis && (int)$mis->nb > 0) {
            setEventMessages($langs->trans('ObjectAddressChangeBlocked'), null, 'errors');
        } elseif (Equipment::setInterventionAddressId($db, $object->id, $newAddress, $user)) {
            dol_include_once('/equipmentmanager/class/outlookcalendar.class.php');
            EqmOutlookCalendar::queue($db, (int) $object->id);
            setEventMessages($langs->trans('ObjectAddressSet'), null, 'mesgs');
        } else {
            setEventMessages($db->lasterror(), null, 'errors');
        }
    }
    // Changed on the card of the order (row "Objektadresse", v6.3.2): back to the card
    if (GETPOST('backto', 'aZ09') === 'card') {
        header("Location: ".DOL_URL_ROOT."/fichinter/card.php?id=".$object->id);
        exit;
    }
    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Technician and contact persons, changed on the card of the order
if ($action == 'set_contact' && $permissiontoadd && $object->id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');
    if (eqmSetContactField($db, $object, GETPOST('which', 'aZ09'), GETPOSTINT('contact_id'), $user)) {
        setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
    } else {
        setEventMessages($object->error ?: $db->lasterror(), null, 'errors');
    }
    header("Location: ".DOL_URL_ROOT."/fichinter/card.php?id=".$object->id);
    exit;
}

// Order type: applies to all equipment of the order
dol_include_once('/equipmentmanager/lib/order_type.lib.php');
if ($action == 'set_order_type' && $permissiontoadd && $object->id > 0) {
    if (eqmOrderTypeChangeable($db, $object) && eqmSetOrderType($db, 'fichinter', $object->id, GETPOST('order_type', 'aZ09'))) {
        setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
    }
    dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');
    header("Location: ".(GETPOST('backto', 'aZ09') === 'card' ? eqmOrderCardUrl('fichinter', $object->id) : $_SERVER["PHP_SELF"]."?id=".$object->id));
    exit;
}

// Link equipment with type (single)
if ($action == 'link' && $permissiontoadd && $equipment_id > 0 && in_array($link_type, array('maintenance', 'service', 'montage'))) {
    $typeBefore = eqmOrderType($db, 'fichinter', $object->id);
    $lockedAddressId = getLockedObjectAddressId($db, $object->id);
    if ($lockedAddressId > 0) {
        $candidate = new Equipment($db);
        $candidate->fetch($equipment_id);
        if ((int)$candidate->fk_address !== $lockedAddressId) {
            setEventMessages($langs->trans('EquipmentAddressMismatch'), null, 'errors');
            header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
            exit;
        }
    }

    $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " (fk_intervention, fk_equipment, link_type, date_creation, fk_user_creat)";
    $sql .= " VALUES (".(int)$object->id.", ".(int)$equipment_id.", '".$db->escape($link_type)."', ";
    $sql .= "'".$db->idate(dol_now())."', ".$user->id.")";

    dol_syslog("Linking equipment ".$equipment_id." to intervention ".$object->id." as ".$link_type, LOG_DEBUG);

    if ($db->query($sql)) {
        getLockedObjectAddressId($db, $object->id); // first equipment anchors the Objektadresse if none is set yet
        if ($typeBefore !== 'mixed') {
            eqmSetOrderType($db, 'fichinter', $object->id, $link_type);
        }
        $msg = array('maintenance' => 'EquipmentLinkedMaintenance', 'montage' => 'EquipmentLinkedMontage')[$link_type] ?? 'EquipmentLinkedService';
        setEventMessages($langs->trans($msg), null, 'mesgs');
    } else {
        if ($db->lasterrno() == 1062) {
            setEventMessages($langs->trans('EquipmentAlreadyLinked'), null, 'warnings');
        } else {
            dol_syslog("Error linking equipment: ".$db->lasterror(), LOG_ERR);
            setEventMessages($db->lasterror(), null, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Bulk link equipment (multiple)
$toselect = GETPOST('toselect', 'array');
if ($action == 'bulk_link' && $permissiontoadd && !empty($toselect) && in_array($link_type, array('maintenance', 'service', 'montage'))) {
    $success_count = 0;
    $skip_count = 0;
    $mismatch_count = 0;
    $typeBefore = eqmOrderType($db, 'fichinter', $object->id);
    $lockedAddressId = getLockedObjectAddressId($db, $object->id);

    foreach ($toselect as $eq_id) {
        if ($lockedAddressId > 0) {
            $candidate = new Equipment($db);
            $candidate->fetch((int)$eq_id);
            if ((int)$candidate->fk_address !== $lockedAddressId) {
                $mismatch_count++;
                continue;
            }
        }

        $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
        $sql .= " (fk_intervention, fk_equipment, link_type, date_creation, fk_user_creat)";
        $sql .= " VALUES (".(int)$object->id.", ".(int)$eq_id.", '".$db->escape($link_type)."', ";
        $sql .= "'".$db->idate(dol_now())."', ".$user->id.")";

        if ($db->query($sql)) {
            $success_count++;
        } else {
            if ($db->lasterrno() == 1062) {
                $skip_count++;
            }
        }
    }

    if ($success_count > 0) {
        getLockedObjectAddressId($db, $object->id); // anchor the Objektadresse if none is set yet
        if ($typeBefore !== 'mixed') {
            eqmSetOrderType($db, 'fichinter', $object->id, $link_type);
        }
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
    $sql = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " WHERE fk_intervention = ".(int)$object->id;
    $sql .= " AND fk_equipment = ".(int)$equipment_id;

    dol_syslog("Unlinking equipment ".$equipment_id." from intervention ".$object->id, LOG_DEBUG);

    if ($db->query($sql)) {
        setEventMessages($langs->trans('EquipmentUnlinked'), null, 'mesgs');
    } else {
        dol_syslog("Error unlinking equipment: ".$db->lasterror(), LOG_ERR);
        setEventMessages($db->lasterror(), null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id);
    exit;
}

// Generate combined checklists PDF
if ($action == 'pdf_all_checklists' && $permissiontoread) {
    dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');

    $pdf_gen = new pdf_checklist($db);
    $preview = GETPOST('preview', 'int') ? true : false;
    $result = $pdf_gen->write_combined_file($object, $user, $langs, $preview);

    if ($result && $result !== 'preview') {
        // Add as linked document to the intervention
        require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
        $dir = dirname($result);
        $filename = basename($result);
        addFileIntoDatabaseIndex($dir, $filename, $result, 'generated', 0, $object);

        setEventMessages($langs->trans('PDFCreated'), null, 'mesgs');
        header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id.'&token='.newToken());
        exit;
    } elseif ($result === 'preview') {
        exit;
    } else {
        setEventMessages($pdf_gen->error, null, 'errors');
    }
}

/*
 * View
 */

$form = new Form($db);

llxHeader('', $langs->trans('Intervention'));

if ($object->id > 0) {
    $head = fichinter_prepare_head($object);
    
    print dol_get_fiche_head($head, 'equipmentmanager_equipment', $langs->trans('Intervention'), -1, 'intervention');
    
    // Banner
    $linkback = '<a href="'.DOL_URL_ROOT.'/fichinter/list.php?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';
    
    $morehtmlref = '<div class="refidno">';
    if ($object->ref_client) {
        $morehtmlref .= $langs->trans('RefCustomer').': '.$object->ref_client;
    }
    $morehtmlref .= '</div>';
    
    dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
    
    print '<div class="fichecenter">';
    print '<div class="underbanner clearboth"></div>';
    print '</div>';
    
    eqmPrintOrderTypeBar($db, 'fichinter', $object->id, $permissiontoadd && eqmOrderTypeChangeable($db, $object));
    print dol_get_fiche_end();

    // Check for linked Commande with equipment
    $linkedCommandes = array();
    $sql = "SELECT ee.fk_source, c.ref, c.rowid";
    $sql .= " FROM ".MAIN_DB_PREFIX."element_element as ee";
    $sql .= " INNER JOIN ".MAIN_DB_PREFIX."commande as c ON c.rowid = ee.fk_source";
    $sql .= " WHERE ee.fk_target = ".(int)$object->id;
    $sql .= " AND ee.sourcetype = 'commande'";
    $sql .= " AND ee.targettype = 'fichinter'";

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            // Check if commande has equipment linked
            $sqlCheck = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."equipmentmanager_commande_equipment WHERE fk_commande = ".(int)$obj->rowid;
            $resCheck = $db->query($sqlCheck);
            if ($resCheck) {
                $objCheck = $db->fetch_object($resCheck);
                if ($objCheck->nb > 0) {
                    $linkedCommandes[] = $obj;
                }
            }
        }
        $db->free($resql);
    }

    // Show import from Commande section if there are linked commandes with equipment
    if (count($linkedCommandes) > 0 && $permissiontoadd) {
        print '<div class="info" style="margin-bottom: 15px;">';
        print '<span class="fa fa-info-circle paddingright"></span>';
        print $langs->trans('CommandeHasEquipment').' ';
        foreach ($linkedCommandes as $lc) {
            print '<a href="'.DOL_URL_ROOT.'/commande/card.php?id='.$lc->rowid.'">'.$lc->ref.'</a> ';
            print '<a class="button small" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=import_from_commande&commande_id='.$lc->rowid.'&token='.newToken().'">';
            print '<span class="fa fa-download"></span> '.$langs->trans('ImportEquipment');
            print '</a> ';
        }
        print '</div>';
    }

    // Get linked equipment
    $sql = "SELECT l.fk_equipment, l.link_type, l.date_creation";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link as l";
    $sql .= " WHERE l.fk_intervention = ".(int)$object->id;
    $sql .= " ORDER BY l.link_type, l.date_creation";
    
    dol_syslog("Getting linked equipment for intervention ".$object->id, LOG_DEBUG);
    
    $resql = $db->query($sql);
    $linked_equipment = array();
    $linked_equipment_ids = array();
    
    if ($resql) {
        $num = $db->num_rows($resql);
        dol_syslog("Found ".$num." linked equipment", LOG_DEBUG);
        
        while ($obj = $db->fetch_object($resql)) {
            $linked_equipment[$obj->fk_equipment] = $obj->link_type;
            $linked_equipment_ids[] = $obj->fk_equipment;
        }
        $db->free($resql);
    } else {
        dol_syslog("Error getting linked equipment: ".$db->lasterror(), LOG_ERR);
    }
    
    print '<br>';
    
    // Type labels (dynamic from database)
    $type_labels = Equipment::getEquipmentTypesTranslated($db, $langs);

    // Section 3: AVAILABLE EQUIPMENT
    // Default: equipment whose fk_soc matches this intervention's customer.
    // "Alle anzeigen" (show_all) drops that filter (e.g. property manager placing
    // an order for equipment whose fk_soc is still the original installer). An
    // optional Objektadresse filter narrows down further - this replaces the old
    // workflow of adding an "Objektadresse" contact to the intervention itself,
    // which no longer works: that contact link (System B) is unrelated to
    // Equipment.fk_address (System A, now a Thirdparty) since the v6 migration.
    if ($object->socid > 0) {
        $show_all = GETPOST('show_all', 'int');
        $filter_address = GETPOST('filter_address', 'int');

        // Once equipment with an Objektadresse is already linked, lock the
        // picker to that address - a service order must not mix equipment from
        // different Objektadressen (see Equipment::getObjectAddressForDocument()).
        $typeBefore = eqmOrderType($db, 'fichinter', $object->id);
    $lockedAddressId = getLockedObjectAddressId($db, $object->id);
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
            $sql_fa .= " AND e.fk_soc = ".(int)$object->socid;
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

        // Fetch equipment
        $sql_eq = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment";
        $sql_eq .= " WHERE entity IN (".getEntity('equipmentmanager').")";
        if (!$show_all) {
            $sql_eq .= " AND fk_soc = ".(int)$object->socid;
        }
        if ($filter_address > 0) {
            $sql_eq .= " AND fk_address = ".(int)$filter_address;
        }
        $sql_eq .= " ORDER BY equipment_number ASC";

        $equipments = array();
        $resql_eq = $db->query($sql_eq);
        if ($resql_eq) {
            while ($obj_eq = $db->fetch_object($resql_eq)) {
                $eq = new Equipment($db);
                if ($eq->fetch($obj_eq->rowid) > 0) {
                    $equipments[] = $eq;
                }
            }
        }

        // Filter out already linked equipment
        $available_equipment = array();
        foreach ($equipments as $equipment) {
            if (!in_array($equipment->id, $linked_equipment_ids)) {
                $available_equipment[] = $equipment;
            }
        }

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
            if (empty($linked_equipment_ids) && $permissiontoadd) {
                // No equipment linked: the address may still be corrected here (never in the PWA)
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
                print ' <span class="opacitymedium">('.$langs->trans('ObjectAddressLockedHint').')</span>';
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
            if ($filter_address > 0 && $permissiontoadd) {
                print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" style="margin-bottom: 8px;">';
                print '<input type="hidden" name="token" value="'.newToken().'">';
                print '<input type="hidden" name="id" value="'.$object->id.'">';
                print '<input type="hidden" name="action" value="set_address">';
                print '<input type="hidden" name="fk_address" value="'.(int)$filter_address.'">';
                print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('SetAsObjectAddress')).'">';
                print ' <span class="opacitymedium">'.$langs->trans('SetAsObjectAddressHint').'</span>';
                print '</form>';
            } else {
                print '<div class="opacitymedium" style="margin-bottom: 8px;">'.$langs->trans('ChooseObjectAddressFirst').'</div>';
            }
        }

        // Start form for bulk actions
        print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" name="bulkform">';
        print '<input type="hidden" name="token" value="'.newToken().'">';
        print '<input type="hidden" name="id" value="'.$object->id.'">';
        print '<input type="hidden" name="action" value="bulk_link">';
        print '<input type="hidden" name="link_type" id="bulk_link_type" value="">';

        print '<div class="div-table-responsive-no-min">';
        print '<table class="noborder centpercent">';
        print '<tr class="liste_titre">';
        print '<th colspan="8">';
        print '<span class="fa fa-list paddingright"></span>';
        if ($filter_address > 0 && isset($address_options[$filter_address])) {
            print $langs->trans('EquipmentForAddress');
            print ': <strong>'.dol_escape_htmltag($address_options[$filter_address]).'</strong>';
        } else {
            print $langs->trans('AvailableEquipmentsForCustomer');
        }
        print ' <span class="badge">'.count($available_equipment).'</span>';
        print '</th>';
        print '</tr>';

        // Bulk action bar
        if ($permissiontoadd && count($available_equipment) > 0) {
            print '<tr class="liste_titre">';
            print '<td colspan="8" class="nobottom" style="padding: 8px;">';
            print '<div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">';

            // Select all / none buttons
            print '<span>';
            print '<a href="#" onclick="selectAllEquipment(); return false;" class="button smallpaddingimp">'.$langs->trans('SelectAll').'</a> ';
            print '<a href="#" onclick="selectNoneEquipment(); return false;" class="button smallpaddingimp">'.$langs->trans('SelectNone').'</a>';
            print '</span>';

            print '<span style="border-left: 1px solid #ccc; height: 25px;"></span>';

            // Bulk action buttons
            print '<span style="display: flex; gap: 8px;">';
            print '<button type="button" onclick="bulkLinkAs(\'maintenance\');" class="button" style="background: #4caf50; color: white;">';
            print '<span class="fa fa-wrench paddingright"></span>'.$langs->trans('LinkAsMaintenance');
            print '</button>';
            print '<button type="button" onclick="bulkLinkAs(\'service\');" class="button" style="background: #ff9800; color: white;">';
            print '<span class="fa fa-cog paddingright"></span>'.$langs->trans('LinkAsService');
            print '</button>';
            print '<button type="button" onclick="bulkLinkAs(\'montage\');" class="button" style="background: #fdd835; color: #333;">';
            print '<span class="fa fa-hammer paddingright"></span>'.$langs->trans('LinkAsMontage');
            print '</button>';
            print '</span>';

            // Selected count
            print '<span id="selected_count" class="opacitymedium" style="margin-left: auto;"></span>';

            print '</div>';
            print '</td>';
            print '</tr>';
        }

        print '<tr class="liste_titre">';
        if ($permissiontoadd && count($available_equipment) > 0) {
            print '<th class="center" style="width: 30px;"><input type="checkbox" id="select_all_checkbox" onclick="toggleAllEquipment(this.checked);"></th>';
        }
        print '<th>'.$langs->trans('EquipmentNumber').'</th>';
        print '<th>'.$langs->trans('Label').'</th>';
        print '<th>'.$langs->trans('Type').'</th>';
        print '<th>'.$langs->trans('ObjectAddress').'</th>';
        print '<th class="center" width="120">'.$langs->trans('LinkAsMaintenance').'</th>';
        print '<th class="center" width="120">'.$langs->trans('LinkAsService').'</th>';
        print '<th class="center" width="120">'.$langs->trans('LinkAsMontage').'</th>';
        print '</tr>';

        if (count($available_equipment) > 0) {
            foreach ($available_equipment as $equipment) {
                print '<tr class="oddeven">';

                // Checkbox
                if ($permissiontoadd) {
                    print '<td class="center">';
                    print '<input type="checkbox" name="toselect[]" value="'.$equipment->id.'" class="equipment-checkbox" onchange="updateSelectedCount();">';
                    print '</td>';
                }

                print '<td>';
                print '<a href="'.DOL_URL_ROOT.'/custom/equipmentmanager/equipment_view.php?id='.$equipment->id.'" target="_blank">';
                print img_object('', 'generic', 'class="pictofixedwidth"');
                print '<strong>'.dol_escape_htmltag($equipment->equipment_number).'</strong>';
                print '</a>';
                print '</td>';

                print '<td>'.dol_escape_htmltag($equipment->label).'</td>';

                print '<td>';
                print isset($type_labels[$equipment->equipment_type]) ? $type_labels[$equipment->equipment_type] : dol_escape_htmltag($equipment->equipment_type);
                print '</td>';

                print '<td>';
                if ($equipment->fk_address > 0) {
                    $sql2 = "SELECT nom as name, town";
                    $sql2 .= " FROM ".MAIN_DB_PREFIX."societe";
                    $sql2 .= " WHERE rowid = ".(int)$equipment->fk_address;
                    $resql2 = $db->query($sql2);
                    if ($resql2 && $db->num_rows($resql2)) {
                        $addr = $db->fetch_object($resql2);
                        print dol_escape_htmltag($addr->name);
                        if ($addr->town) print '<br><span class="opacitymedium">'.dol_escape_htmltag($addr->town).'</span>';
                        $db->free($resql2);
                    }
                } elseif ($equipment->location_note) {
                    print '<span class="opacitymedium">'.dol_trunc(dol_escape_htmltag($equipment->location_note), 50).'</span>';
                }
                print '</td>';

                print '<td class="center">';
                if ($permissiontoadd) {
                    print '<a class="button smallpaddingimp" style="background: #4caf50; color: white;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$equipment->id.'&link_type=maintenance&token='.newToken().'">';
                    print '<span class="fa fa-wrench"></span>';
                    print '</a>';
                }
                print '</td>';

                print '<td class="center">';
                if ($permissiontoadd) {
                    print '<a class="button smallpaddingimp" style="background: #ff9800; color: white;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$equipment->id.'&link_type=service&token='.newToken().'">';
                    print '<span class="fa fa-cog"></span>';
                    print '</a>';
                }
                print '</td>';

                print '<td class="center">';
                if ($permissiontoadd) {
                    print '<a class="button smallpaddingimp" style="background: #fdd835; color: #333;" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=link&equipment_id='.$equipment->id.'&link_type=montage&token='.newToken().'">';
                    print '<span class="fa fa-hammer"></span>';
                    print '</a>';
                }
                print '</td>';

                print '</tr>';
            }
        } else {
            $colspan = $permissiontoadd ? 8 : 7;
            print '<tr><td colspan="'.$colspan.'" class="opacitymedium center" style="padding: 20px;">';
            print $langs->trans('NoEquipmentForThisAddress');
            print '</td></tr>';
        }

        print '</table>';
        print '</div>';
        print '</form>';

        // JavaScript for bulk selection
        print '<script>
        function selectAllEquipment() {
            document.querySelectorAll(".equipment-checkbox").forEach(function(cb) {
                cb.checked = true;
            });
            document.getElementById("select_all_checkbox").checked = true;
            updateSelectedCount();
        }

        function selectNoneEquipment() {
            document.querySelectorAll(".equipment-checkbox").forEach(function(cb) {
                cb.checked = false;
            });
            document.getElementById("select_all_checkbox").checked = false;
            updateSelectedCount();
        }

        function toggleAllEquipment(checked) {
            document.querySelectorAll(".equipment-checkbox").forEach(function(cb) {
                cb.checked = checked;
            });
            updateSelectedCount();
        }

        function updateSelectedCount() {
            var count = document.querySelectorAll(".equipment-checkbox:checked").length;
            var countEl = document.getElementById("selected_count");
            if (countEl) {
                countEl.innerHTML = count + " '.html_entity_decode($langs->trans('Selected')).'";
            }
        }

        function bulkLinkAs(linkType) {
            var selected = document.querySelectorAll(".equipment-checkbox:checked");
            if (selected.length == 0) {
                alert("'.html_entity_decode($langs->trans('PleaseSelectAtLeastOne')).'");
                return;
            }

            var typeText = (linkType == "maintenance") ? "'.html_entity_decode($langs->trans('Maintenance')).'" : ((linkType == "montage") ? "'.html_entity_decode($langs->trans('Montage')).'" : "'.html_entity_decode($langs->trans('Service')).'");

            if (!confirm("'.html_entity_decode($langs->trans('ConfirmBulkLink')).'\n\n" + selected.length + " '.html_entity_decode($langs->trans('Equipment')).' → " + typeText)) {
                return;
            }

            document.getElementById("bulk_link_type").value = linkType;
            document.forms["bulkform"].submit();
        }

        // Initial count
        updateSelectedCount();
        </script>';
    } else {
        print info_admin($langs->trans('PleaseAssignThirdPartyToInterventionFirst'));
    }

    print '<br><br>';

    // Section 1: MAINTENANCE
    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre" style="background-color: rgba(76, 175, 80, 0.15);">';
    print '<th colspan="5" style="display:flex;justify-content:space-between;align-items:center;">';
    print '<span>';
    print '<span class="fa fa-wrench paddingright"></span>';
    print '<strong>'.$langs->trans('MaintenanceWork').'</strong>';
    print ' <span class="opacitymedium">('.$langs->trans('MaintenanceWorkDescription').')</span>';
    print '</span>';
    print '<span class="opacitymedium paddingleft">'.$langs->trans('AllChecklistsPDF').':</span> ';
    print '<a class="paddingright paddingleft" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=pdf_all_checklists&preview=1&token='.newToken().'" target="_blank" title="'.$langs->trans('Preview').'">';
    print '<span class="fa fa-eye"></span>';
    print '</a>';
    print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=pdf_all_checklists&token='.newToken().'" title="'.$langs->trans('Generate').'">';
    print '<span class="fa fa-save"></span>';
    print '</a>';
    print '</th>';
    print '</tr>';
    
    print '<tr class="liste_titre">';
    print '<th>'.$langs->trans('EquipmentNumber').'</th>';
    print '<th>'.$langs->trans('Label').'</th>';
    print '<th>'.$langs->trans('Type').'</th>';
    print '<th>'.$langs->trans('ObjectAddress').'</th>';
    print '<th class="center" width="80">'.$langs->trans('Action').'</th>';
    print '</tr>';
    
    $has_maintenance = false;
    foreach ($linked_equipment_ids as $eq_id) {
        if ($linked_equipment[$eq_id] != 'maintenance') continue;
        $has_maintenance = true;
        
        $equipment = new Equipment($db);
        if ($equipment->fetch($eq_id) > 0) {
            print '<tr class="oddeven">';
            
            print '<td>';
            print '<a href="'.DOL_URL_ROOT.'/custom/equipmentmanager/equipment_view.php?id='.$equipment->id.'" target="_blank">';
            print img_object('', 'generic', 'class="pictofixedwidth"');
            print '<strong>'.dol_escape_htmltag($equipment->equipment_number).'</strong>';
            print '</a>';
            print '</td>';
            
            print '<td>'.dol_escape_htmltag($equipment->label).'</td>';
            
            print '<td>';
            print isset($type_labels[$equipment->equipment_type]) ? $type_labels[$equipment->equipment_type] : dol_escape_htmltag($equipment->equipment_type);
            print '</td>';
            
            print '<td>';
            if ($equipment->fk_address > 0) {
                $sql2 = "SELECT nom as name, town";
                $sql2 .= " FROM ".MAIN_DB_PREFIX."societe";
                $sql2 .= " WHERE rowid = ".(int)$equipment->fk_address;
                $resql2 = $db->query($sql2);
                if ($resql2 && $db->num_rows($resql2)) {
                    $addr = $db->fetch_object($resql2);
                    print dol_escape_htmltag($addr->name);
                    if ($addr->town) print '<br><span class="opacitymedium">'.dol_escape_htmltag($addr->town).'</span>';
                    $db->free($resql2);
                }
            } elseif ($equipment->location_note) {
                print '<span class="opacitymedium">'.dol_trunc(dol_escape_htmltag($equipment->location_note), 50).'</span>';
            }
            print '</td>';
            
            print '<td class="center">';
            print eqmEquipmentRowActions($object, $equipment->id, $linked_equipment[$equipment->id]);
            if ($permissiontoadd) {
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=unlink&equipment_id='.$equipment->id.'&token='.newToken().'">';
                print img_delete($langs->trans('Unlink'));
                print '</a>';
            }
            print '</td>';
            
            print '</tr>';
        }
    }
    
    if (!$has_maintenance) {
        print '<tr><td colspan="5" class="opacitymedium center">';
        print $langs->trans('NoMaintenanceEquipment').'<br>';
        print '<span class="opacitymedium">'.$langs->trans('LinkMaintenanceEquipmentFromListBelow').'</span>';
        print '</td></tr>';
    }
    
    print '</table>';
    print '</div>';
    
    print '<br>';
    
    // Section 2/3: SERVICE and MONTAGE (same layout, different type)
    $serviceSections = array(
        'service' => array('bg' => 'rgba(255, 152, 0, 0.15)', 'icon' => 'cog', 'title' => 'ServiceWork', 'desc' => 'ServiceWorkDescription', 'none' => 'NoServiceEquipment', 'hint' => 'LinkServiceEquipmentFromListBelow'),
        'montage' => array('bg' => 'rgba(253, 216, 53, 0.25)', 'icon' => 'hammer', 'title' => 'MontageWork', 'desc' => 'MontageWorkDescription', 'none' => 'NoMontageEquipment', 'hint' => 'LinkMontageEquipmentFromListBelow'),
    );
    foreach ($serviceSections as $secType => $sec) {
    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre" style="background-color: '.$sec['bg'].';">';
    print '<th colspan="5">';
    print '<span class="fa fa-'.$sec['icon'].' paddingright"></span>';
    print '<strong>'.$langs->trans($sec['title']).'</strong>';
    print ' <span class="opacitymedium">('.$langs->trans($sec['desc']).')</span>';
    print '</th>';
    print '</tr>';
    
    print '<tr class="liste_titre">';
    print '<th>'.$langs->trans('EquipmentNumber').'</th>';
    print '<th>'.$langs->trans('Label').'</th>';
    print '<th>'.$langs->trans('Type').'</th>';
    print '<th>'.$langs->trans('ObjectAddress').'</th>';
    print '<th class="center" width="80">'.$langs->trans('Action').'</th>';
    print '</tr>';
    
    $has_sec = false;
    foreach ($linked_equipment_ids as $eq_id) {
        if ($linked_equipment[$eq_id] != $secType) continue;
        $has_sec = true;
        
        $equipment = new Equipment($db);
        if ($equipment->fetch($eq_id) > 0) {
            print '<tr class="oddeven">';
            
            print '<td>';
            print '<a href="'.DOL_URL_ROOT.'/custom/equipmentmanager/equipment_view.php?id='.$equipment->id.'" target="_blank">';
            print img_object('', 'generic', 'class="pictofixedwidth"');
            print '<strong>'.dol_escape_htmltag($equipment->equipment_number).'</strong>';
            print '</a>';
            print '</td>';
            
            print '<td>'.dol_escape_htmltag($equipment->label).'</td>';
            
            print '<td>';
            print isset($type_labels[$equipment->equipment_type]) ? $type_labels[$equipment->equipment_type] : dol_escape_htmltag($equipment->equipment_type);
            print '</td>';
            
            print '<td>';
            if ($equipment->fk_address > 0) {
                $sql2 = "SELECT nom as name, town";
                $sql2 .= " FROM ".MAIN_DB_PREFIX."societe";
                $sql2 .= " WHERE rowid = ".(int)$equipment->fk_address;
                $resql2 = $db->query($sql2);
                if ($resql2 && $db->num_rows($resql2)) {
                    $addr = $db->fetch_object($resql2);
                    print dol_escape_htmltag($addr->name);
                    if ($addr->town) print '<br><span class="opacitymedium">'.dol_escape_htmltag($addr->town).'</span>';
                    $db->free($resql2);
                }
            } elseif ($equipment->location_note) {
                print '<span class="opacitymedium">'.dol_trunc(dol_escape_htmltag($equipment->location_note), 50).'</span>';
            }
            print '</td>';
            
            print '<td class="center">';
            print eqmEquipmentRowActions($object, $equipment->id, $linked_equipment[$equipment->id]);
            if ($permissiontoadd) {
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=unlink&equipment_id='.$equipment->id.'&token='.newToken().'">';
                print img_delete($langs->trans('Unlink'));
                print '</a>';
            }
            print '</td>';
            
            print '</tr>';
        }
    }
    
    if (!$has_sec) {
        print '<tr><td colspan="5" class="opacitymedium center">';
        print $langs->trans($sec['none']).'<br>';
        print '<span class="opacitymedium">'.$langs->trans($sec['hint']).'</span>';
        print '</td></tr>';
    }
    
    print '</table>';
    print '</div>';
    print '<br>';
    }

    print '<br><br>';
    
}

llxFooter();
$db->close();