<?php
/* Copyright (C) 2024 Equipment Manager
 * Equipment View Page - v1.5.1
 * Nur Anzeige + Letzte Wartung
 */

// Load Dolibarr environment
$res = 0;
if (!$res && file_exists("../main.inc.php")) {
    $res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');

$langs->loadLangs(array('equipmentmanager@equipmentmanager', 'companies', 'other', 'interventions'));

$id = GETPOST('id', 'int');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');

$object = new Equipment($db);
$form = new Form($db);

if ($id > 0 || !empty($ref)) {
    $result = $object->fetch($id, $ref);
    if ($result < 0) {
        setEventMessages($object->error, $object->errors, 'errors');
    }
}

$permissiontoread = $user->rights->equipmentmanager->equipment->read;
$permissiontoadd = $user->rights->equipmentmanager->equipment->write;
$permissiontodelete = $user->rights->equipmentmanager->equipment->delete;

if (!$permissiontoread) {
    accessforbidden();
}

/*
 * Actions
 */

if ($action == 'confirm_delete' && $confirm == 'yes' && $permissiontodelete) {
    $result = $object->delete($user);
    if ($result > 0) {
        setEventMessages($langs->trans("EquipmentDeleted"), null, 'mesgs');
        header("Location: ".DOL_URL_ROOT.'/custom/equipmentmanager/equipment_list.php');
        exit;
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
    }
}

/*
 * View
 */

$title = $langs->trans("Equipment");
llxHeader('', $title, '');

if ($object->id > 0) {
    $head = array();
    $head[0][0] = DOL_URL_ROOT.'/custom/equipmentmanager/equipment_view.php?id='.$object->id;
    $head[0][1] = $langs->trans("Card");
    $head[0][2] = 'card';
    $h = 1;
    // Tabs added by other modules
    complete_head_from_modules($conf, $langs, $object, $head, $h, 'equipment@equipmentmanager');
    
    print dol_get_fiche_head($head, 'card', $langs->trans("Equipment"), -1, 'generic');
    
    if ($action == 'delete') {
        $formconfirm = $form->formconfirm($_SERVER["PHP_SELF"].'?id='.$object->id, $langs->trans('DeleteEquipment'), $langs->trans('ConfirmDeleteEquipment'), 'confirm_delete', '', 0, 1);
        print $formconfirm;
    }
    
    $linkback = '<a href="'.DOL_URL_ROOT.'/custom/equipmentmanager/equipment_list.php?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';
    
    // Banner: Equipment Number as ref
    $object->ref = $object->equipment_number;
    
    dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', '', '', 0, '', '', 1);
    
    print '<div class="fichecenter">';
    print '<div class="fichehalfleft">';
    print '<div class="underbanner clearboth"></div>';
    print '<table class="border centpercent tableforfield">'."\n";
    
    // Equipment Number
    print '<tr><td class="titlefield">'.$langs->trans("EquipmentNumber").'</td><td>';
    print '<strong>'.dol_escape_htmltag($object->equipment_number).'</strong>';
    print '</td></tr>';
    
    // Label
    print '<tr><td>'.$langs->trans("Label").'</td><td>';
    print dol_escape_htmltag($object->label);
    print '</td></tr>';
    
    // Type (dynamic from database)
    print '<tr><td>'.$langs->trans("Type").'</td><td>';
    $type_labels = Equipment::getEquipmentTypesTranslated($db, $langs);
    print isset($type_labels[$object->equipment_type]) ? $type_labels[$object->equipment_type] : dol_escape_htmltag($object->equipment_type);
    print '</td></tr>';
    
    // Manufacturer
    print '<tr><td>'.$langs->trans("Manufacturer").'</td><td>';
    print $object->manufacturer ? dol_escape_htmltag($object->manufacturer) : '<span class="opacitymedium">-</span>';
    print '</td></tr>';
    
    // Door Wings
    print '<tr><td>'.$langs->trans("DoorWings").'</td><td>';
    if ($object->door_wings == '1') {
        print '1-flüglig';
    } elseif ($object->door_wings == '2') {
        print '2-flüglig';
    } else {
        print '<span class="opacitymedium">-</span>';
    }
    print '</td></tr>';
    
    print '</table>';
    print '</div>';
    
    print '<div class="fichehalfright">';
    print '<div class="underbanner clearboth"></div>';
    print '<table class="border centpercent tableforfield">'."\n";
    
    // Third Party
    print '<tr><td class="titlefield">'.$langs->trans("ThirdParty").'</td><td>';
    if ($object->fk_soc > 0) {
        $companystatic = new Societe($db);
        $companystatic->fetch($object->fk_soc);
        print $companystatic->getNomUrl(1);
    } else {
        print '<span class="opacitymedium">-</span>';
    }
    print '</td></tr>';
    
    // Object Address - now a Thirdparty (Societe), not a Contact - see
    // Equipment::isObjectAddressMigrated() docblock.
    print '<tr><td>'.$langs->trans("ObjectAddress").'</td><td>';
    if ($object->fk_address > 0) {
        $addrCompany = new Societe($db);
        if ($addrCompany->fetch($object->fk_address) > 0) {
            print $addrCompany->getNomUrl(1).'<br>';
            if ($addrCompany->address) print dol_escape_htmltag($addrCompany->address).'<br>';
            if ($addrCompany->zip || $addrCompany->town) print dol_escape_htmltag($addrCompany->zip.' '.$addrCompany->town);
        }
    } else {
        print '<span class="opacitymedium">-</span>';
    }
    print '</td></tr>';
    
    // Location / Note
    print '<tr><td class="tdtop">'.$langs->trans("LocationNote").'</td><td>';
    print $object->location_note ? nl2br(dol_escape_htmltag($object->location_note)) : '<span class="opacitymedium">-</span>';
    print '</td></tr>';
    
    // Serial Number
    print '<tr><td>'.$langs->trans("SerialNumber").'</td><td>';
    print $object->serial_number ? dol_escape_htmltag($object->serial_number) : '<span class="opacitymedium">-</span>';
    print '</td></tr>';
    
    // Installation Date
    print '<tr><td>'.$langs->trans("InstallationDate").'</td><td>';
    print $object->installation_date ? dol_print_date($object->installation_date, 'day') : '<span class="opacitymedium">-</span>';
    print '</td></tr>';
    
    // Status
    print '<tr><td>'.$langs->trans("MaintenanceContract").'</td><td>';
    if ($object->status == 1) {
        print '<span class="badge badge-status4 badge-status">'.$langs->trans('ActiveContract').'</span>';
    } else {
        print '<span class="badge badge-status8 badge-status">'.$langs->trans('NoContract').'</span>';
    }
    print '</td></tr>';
    
    // Wartungsmonat und Intervall
    if ($object->status == 1 && $object->maintenance_month > 0) {
        print '<tr><td>'.$langs->trans("MaintenanceMonth").'</td><td>';
        $months = array(
            1 => $langs->trans('January'),
            2 => $langs->trans('February'),
            3 => $langs->trans('March'),
            4 => $langs->trans('April'),
            5 => $langs->trans('May'),
            6 => $langs->trans('June'),
            7 => $langs->trans('July'),
            8 => $langs->trans('August'),
            9 => $langs->trans('September'),
            10 => $langs->trans('October'),
            11 => $langs->trans('November'),
            12 => $langs->trans('December')
        );
        print '<strong>'.$months[$object->maintenance_month].'</strong>';
        // Show interval
        if ($object->maintenance_interval == 'semi_annual') {
            $second_month = ($object->maintenance_month + 6) > 12 ? $object->maintenance_month - 6 : $object->maintenance_month + 6;
            print ' + <strong>'.$months[$second_month].'</strong>';
            print ' <span class="opacitymedium">('.$langs->trans('IntervalSemiAnnual').')</span>';
        } else {
            print ' <span class="opacitymedium">('.$langs->trans('IntervalYearly').')</span>';
        }
        print '</td></tr>';
    }

    // Planzeit (v4.0)
    if ($object->status == 1) {
        print '<tr><td>'.$langs->trans("PlannedDuration").'</td><td>';
        // Get effective duration (individual or type default)
        $effective_duration = $object->planned_duration;
        $is_type_default = false;
        if (empty($effective_duration)) {
            // Get default from equipment type
            $sql_dur = "SELECT default_duration FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment_types WHERE code = '".$db->escape($object->equipment_type)."'";
            $res_dur = $db->query($sql_dur);
            if ($res_dur && $db->num_rows($res_dur) > 0) {
                $obj_dur = $db->fetch_object($res_dur);
                $effective_duration = $obj_dur->default_duration;
                $is_type_default = true;
            }
        }
        if ($effective_duration > 0) {
            if ($effective_duration >= 60) {
                $hours = floor($effective_duration / 60);
                $mins = $effective_duration % 60;
                print '<strong>'.$hours.'h'.($mins > 0 ? ' '.$mins.'min' : '').'</strong>';
            } else {
                print '<strong>'.$effective_duration.' min</strong>';
            }
            if ($is_type_default) {
                print ' <span class="opacitymedium">('.$langs->trans('UseTypeDefault').')</span>';
            }
        } else {
            print '<span class="opacitymedium">-</span>';
        }
        print '</td></tr>';
    }

    // Vertrag (v4.0)
    if ($object->status == 1) {
        print '<tr><td>'.$langs->trans("Contract").'</td><td>';
        if ($object->fk_contract > 0) {
            $sql_c = "SELECT rowid, ref, ref_customer FROM ".MAIN_DB_PREFIX."contrat WHERE rowid = ".(int)$object->fk_contract;
            $res_c = $db->query($sql_c);
            if ($res_c && $db->num_rows($res_c) > 0) {
                $obj_c = $db->fetch_object($res_c);
                print '<a href="'.DOL_URL_ROOT.'/contrat/card.php?id='.$obj_c->rowid.'">';
                print '<strong>'.dol_escape_htmltag($obj_c->ref).'</strong>';
                if ($obj_c->ref_customer) {
                    print ' ('.dol_escape_htmltag($obj_c->ref_customer).')';
                }
                print '</a>';
            }
        } else {
            print '<span class="opacitymedium">'.$langs->trans('NoContractLinked').'</span>';
        }
        print '</td></tr>';
    }

    // Akku-Felder (nur Schiebetür)
    if ($object->equipment_type == 'door_sliding' && ($object->battery_install_year > 0 || $object->battery_replacement_cycle > 0)) {
        $months_view = array(1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                             7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December');
        print '<tr><td>'.$langs->trans('BatteryInstallDate').'</td><td>';
        if ($object->battery_install_month > 0 && $object->battery_install_year > 0) {
            print '<strong>'.$langs->trans($months_view[$object->battery_install_month]).' '.(int)$object->battery_install_year.'</strong>';
        } else {
            print '<span class="opacitymedium">-</span>';
        }
        print '</td></tr>';
        print '<tr><td>'.$langs->trans('BatteryReplacementCycle').'</td><td>';
        print $object->battery_replacement_cycle > 0 ? '<strong>'.(int)$object->battery_replacement_cycle.' '.$langs->trans('YearsUnit').'</strong>' : '<span class="opacitymedium">-</span>';
        print '</td></tr>';
    }

    // Brandschutz (nur Drehtür)
    if ($object->equipment_type == 'door_swing') {
        print '<tr><td>'.$langs->trans('FireProtection').'</td><td>';
        if ($object->fire_protection === '1' || $object->fire_protection === 1) {
            print '<span class="badge badge-status4 badge-status">'.$langs->trans('Yes').'</span>';
        } elseif ($object->fire_protection === '0' || $object->fire_protection === 0) {
            print '<span class="badge badge-status8 badge-status">'.$langs->trans('No').'</span>';
        } else {
            print '<span class="opacitymedium">-</span>';
        }
        print '</td></tr>';
    }

    // Rauchmelder-Felder (Drehtür mit Brandschutz=Ja, Feststellanlage, Brandschutztor)
    $showSmokeInView = (in_array($object->equipment_type, array('hold_open', 'fire_gate'))) ||
                       ($object->equipment_type == 'door_swing' && ($object->fire_protection === 1 || $object->fire_protection === '1'));
    $smoke_types = array('door_swing', 'hold_open', 'fire_gate');
    if ($showSmokeInView && ($object->smoke_detector_install_year > 0 || $object->smoke_detector_replacement_cycle > 0)) {
        if (!isset($months_view)) {
            $months_view = array(1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
                                 7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December');
        }
        print '<tr><td>'.$langs->trans('SmokeDetectorInstallDate').'</td><td>';
        if ($object->smoke_detector_install_month > 0 && $object->smoke_detector_install_year > 0) {
            print '<strong>'.$langs->trans($months_view[$object->smoke_detector_install_month]).' '.(int)$object->smoke_detector_install_year.'</strong>';
        } else {
            print '<span class="opacitymedium">-</span>';
        }
        print '</td></tr>';
        print '<tr><td>'.$langs->trans('SmokeDetectorReplacementCycle').'</td><td>';
        print $object->smoke_detector_replacement_cycle > 0 ? '<strong>'.(int)$object->smoke_detector_replacement_cycle.' '.$langs->trans('YearsUnit').'</strong>' : '<span class="opacitymedium">-</span>';
        print '</td></tr>';
    }

    // Letzte Wartung - NEU in v1.5.1
    if ($object->status == 1) {
        print '<tr><td>'.$langs->trans("LastMaintenanceDate").'</td><td>';
        
        // Suche letzte erledigte Wartung
        $sql_last = "SELECT f.date_valid, f.ref, f.rowid";
        $sql_last .= " FROM ".MAIN_DB_PREFIX."fichinter f";
        $sql_last .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il";
        $sql_last .= " ON f.rowid = il.fk_intervention";
        $sql_last .= " WHERE il.fk_equipment = ".(int)$object->id;
        $sql_last .= " AND il.link_type = 'maintenance'";
        $sql_last .= " AND f.fk_statut = 3";
        $sql_last .= " ORDER BY f.date_valid DESC LIMIT 1";
        
        $resql_last = $db->query($sql_last);
        if ($resql_last && $db->num_rows($resql_last) > 0) {
            $last_obj = $db->fetch_object($resql_last);
            print '<strong>'.dol_print_date($db->jdate($last_obj->date_valid), 'day').'</strong>';
            print ' <a href="'.DOL_URL_ROOT.'/fichinter/card.php?ref='.urlencode($last_obj->ref).'" target="_blank">';
            print '<span class="fa fa-external-link"></span> '.$last_obj->ref;
            print '</a>';
            $db->free($resql_last);
        } elseif ($object->last_maintenance_date) {
            print dol_print_date($object->last_maintenance_date, 'day');
            print ' <span class="opacitymedium">('.$langs->trans('ManuallyMarked').')</span>';
        } else {
            print '<span class="opacitymedium">-</span>';
        }
        print '</td></tr>';
    }
    
    print '</table>';
    print '</div>';
    print '</div>';
    
    print '<div class="clearboth"></div>';
    
    print dol_get_fiche_end();
    
    // Actions buttons
    print '<div class="tabsAction">'."\n";
    
    if ($permissiontoadd) {
        print '<a class="butAction" href="'.DOL_URL_ROOT.'/custom/equipmentmanager/equipment_edit.php?id='.$object->id.'">'.$langs->trans("Modify").'</a>'."\n";
    }
    
    if ($permissiontodelete) {
        print '<a class="butActionDelete" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&action=delete&token='.newToken().'">'.$langs->trans("Delete").'</a>'."\n";
    }
    
    print '</div>'."\n";
    
    // ========================================================================
    // HISTORY SECTION
    // ========================================================================
    
    print '<br><br>';
    
    // Section 1: Serviceaufträge
    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';
    
    print '<tr class="liste_titre">';
    print '<th colspan="5"><span class="fa fa-history paddingright"></span>'.$langs->trans('EquipmentHistory').'</th>';
    print '</tr>';
    
    print '<tr class="liste_titre">';
    print '<th>'.$langs->trans('Ref').'</th>';
    print '<th>'.$langs->trans('Type').'</th>';
    print '<th>'.$langs->trans('Date').'</th>';
    print '<th>'.$langs->trans('Customer').'</th>';
    print '<th>'.$langs->trans('Status').'</th>';
    print '</tr>';
    
    // Get linked interventions
    $sql = "SELECT l.fk_intervention, l.link_type, l.date_creation";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link as l";
    $sql .= " WHERE l.fk_equipment = ".(int)$object->id;
    $sql .= " ORDER BY l.date_creation DESC";
    
    $resql = $db->query($sql);
    
    if ($resql && $db->num_rows($resql) > 0) {
        while ($obj = $db->fetch_object($resql)) {
            $intervention = new Fichinter($db);
            if ($intervention->fetch($obj->fk_intervention) > 0) {
                $intervention->fetch_thirdparty();
                
                print '<tr class="oddeven">';
                print '<td>'.$intervention->getNomUrl(1).'</td>';
                
                // Type Badge
                print '<td>';
                if ($obj->link_type == 'maintenance') {
                    print '<span class="badge" style="background: #4caf50; color: white;">'.ucfirst($obj->link_type).'</span>';
                } elseif ($obj->link_type == 'montage') {
                    print '<span class="badge" style="background: #fdd835; color: #333;">'.ucfirst($obj->link_type).'</span>';
                } else {
                    print '<span class="badge" style="background: #ff9800; color: white;">'.ucfirst($obj->link_type).'</span>';
                }
                print '</td>';
                
                print '<td>'.dol_print_date($intervention->datec, 'day').'</td>';
                print '<td>';
                if ($intervention->thirdparty) {
                    print $intervention->thirdparty->getNomUrl(1);
                }
                print '</td>';
                print '<td>'.$intervention->getLibStatut(5).'</td>';
                print '</tr>';
            }
        }
    } else {
        print '<tr><td colspan="5" class="opacitymedium center">';
        print $langs->trans('NoInterventionsLinked');
        print '</td></tr>';
    }
    
    print '</table>';
    print '</div>';
    
    print '<br>';
    
    // Section 2: Zugehörige Dokumente (Platzhalter)
    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';
    
    print '<tr class="liste_titre">';
    print '<th colspan="4"><span class="fa fa-file-text-o paddingright"></span>'.$langs->trans('RelatedDocuments').'</th>';
    print '</tr>';
    
    print '<tr><td colspan="4" class="opacitymedium center" style="padding: 20px;">';
    print '<em>'.$langs->trans('ComingSoon').': '.$langs->trans('Proposals').', '.$langs->trans('Orders').', '.$langs->trans('Contracts').'</em>';
    print '</td></tr>';
    
    print '</table>';
    print '</div>';
}

llxFooter();
$db->close();