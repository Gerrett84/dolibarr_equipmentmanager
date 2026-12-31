<?php
/* Copyright (C) 2024 Equipment Manager
 * Equipment Details Tab - v1.7
 * - Multiple report entries per equipment
 * - Dropdown navigation
 */

// PWA requests (e.g. checklist PDF from the app) authenticate via a short-lived view ticket (t)
// instead of a browser session - NOLOGIN must be defined before main.inc.php
// runs, otherwise it 403s/redirects to the login page before our own pwa_token
// check further below ever gets a chance to run. NOCSRFCHECK is needed too:
// main.inc.php separately refuses any GET request with a non-trivial 'action'
// param (like action=pdf_checklist) unless a CSRF 'token' param is present,
// which a standalone PWA request has no session-bound token to provide. Both
// are only set for PWA requests so normal desktop access (this page also
// serves as a Fichinter card tab) keeps full session auth and CSRF protection.
if (!empty($_GET['t']) || !empty($_SERVER['HTTP_X_PWA_TOKEN'])) {
    define('NOLOGIN', '1');
    define('NOCSRFCHECK', '1');
}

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
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/interventiondetail.class.php');
dol_include_once('/equipmentmanager/class/interventionmaterial.class.php');
dol_include_once('/equipmentmanager/class/defectmaterial.class.php');
dol_include_once('/equipmentmanager/class/checklisttemplate.class.php');
dol_include_once('/equipmentmanager/class/checklistresult.class.php');

$langs->loadLangs(array('interventions', 'equipmentmanager@equipmentmanager', 'products'));

$id = GETPOST('id', 'int');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$equipment_id = (int)GETPOST('equipment_id', 'int');
$material_id = GETPOST('material_id', 'int');
$entry_id = GETPOST('entry_id', 'int');

$object = new Fichinter($db);

if ($id > 0 || !empty($ref)) {
    $result = $object->fetch($id, $ref);
    if ($result <= 0) {
        dol_print_error($db, 'Failed to load intervention');
        exit;
    }
}

// Authenticate via PWA token if no session (iframe/tab context from PWA)
if (!$user->id) {
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $tokenUser = eqmResolveViewRequestUser($db);
    if ($tokenUser !== null) {
        $user = $tokenUser;
    }
}

dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
$permissiontoread = eqmUserMayViewIntervention($db, $user, (int) $object->id);
$permissiontoadd = $user->hasRight('ficheinter', 'creer');

if (!$permissiontoread) {
    accessforbidden();
}

/*
 * Actions
 */

// Save entry (new or edit) - equipment_id >= 0 (0 = general entries)
if ($action == 'save_entry' && $permissiontoadd && $equipment_id >= 0) {
    // v6.3.2: no entry without a description of the work done (defects stay optional)
    if (trim((string) GETPOST('work_done', 'restricthtml')) === '') {
        setEventMessages($langs->trans('WorkDoneRequired'), null, 'errors');
        header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id."&action=".($entry_id > 0 ? "edit_entry&entry_id=".$entry_id : "new_entry")."&token=".newToken());
        exit;
    }

    $detail = new InterventionDetail($db);

    // Check if editing existing entry
    if ($entry_id > 0) {
        $detail->fetch($entry_id);
    }

    $detail->fk_intervention = $object->id;
    $detail->fk_equipment = $equipment_id > 0 ? $equipment_id : null;  // NULL for general entries
    $detail->work_done = GETPOST('work_done', 'restricthtml');
    $detail->issues_found = GETPOST('issues_found', 'restricthtml');

    // Datum
    $detail->work_date = dol_mktime(0, 0, 0, GETPOST('work_datemonth', 'int'), GETPOST('work_dateday', 'int'), GETPOST('work_dateyear', 'int'));

    // Arbeitszeit: Dauer-Modus oder Zeitraum-Modus
    $time_mode = GETPOST('time_mode', 'alpha'); // 'duration' or 'range'
    if ($time_mode === 'range') {
        $start = GETPOST('work_start_time', 'alpha');
        $end   = GETPOST('work_end_time', 'alpha');
        // Validate HH:MM format
        if (preg_match('/^\d{2}:\d{2}$/', $start) && preg_match('/^\d{2}:\d{2}$/', $end)) {
            $detail->work_start_time = $start.':00';
            $detail->work_end_time   = $end.':00';
            list($sh, $sm) = explode(':', $start);
            list($eh, $em) = explode(':', $end);
            $startMin = (int)$sh * 60 + (int)$sm;
            $endMin   = (int)$eh * 60 + (int)$em;
            // Handle overnight (e.g. 22:00 – 02:00)
            if ($endMin < $startMin) $endMin += 24 * 60;
            $detail->work_duration = $endMin - $startMin;
        }
    } else {
        $detail->work_start_time = null;
        $detail->work_end_time   = null;
        $hours = GETPOST('work_hours', 'int');
        $minutes = GETPOST('work_minutes', 'int');
        $detail->work_duration = ($hours * 60) + $minutes;
    }

    // Handle photo upload/delete (v4.2)
    $photoDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($object->ref) . '';

    // Delete photo if requested
    if (GETPOST('delete_photo', 'int') && !empty($detail->photo)) {
        $oldPath = $photoDir . '/' . $detail->photo;
        if (file_exists($oldPath)) {
            @unlink($oldPath);
        }
        $detail->photo = null;
    }

    // Upload new photo
    if (!empty($_FILES['entry_photo']['name']) && $_FILES['entry_photo']['error'] == 0) {
        // Create directory if needed
        if (!is_dir($photoDir)) {
            dol_mkdir($photoDir);
        }

        // Delete old photo
        if (!empty($detail->photo)) {
            $oldPath = $photoDir . '/' . $detail->photo;
            if (file_exists($oldPath)) {
                @unlink($oldPath);
            }
        }

        // Get equipment number for filename
        $equipmentForPhoto = new Equipment($db);
        $equipmentNumber = $equipment_id;
        if ($equipmentForPhoto->fetch($equipment_id) > 0 && !empty($equipmentForPhoto->equipment_number)) {
            $equipmentNumber = $equipmentForPhoto->equipment_number;
        }

        // Generate filename: {Intervention_ref}_{Equipment_number}_{date}.{ext}
        $extension = strtolower(pathinfo($_FILES['entry_photo']['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, array('jpg', 'jpeg', 'png', 'gif'))) {
            $extension = 'jpg';
        }
        $timestamp = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
        $filename = dol_sanitizeFileName($object->ref) . '_' . dol_sanitizeFileName($equipmentNumber) . '_' . $timestamp . '.' . $extension;
        $filepath = $photoDir . '/' . $filename;

        if (move_uploaded_file($_FILES['entry_photo']['tmp_name'], $filepath)) {
            $detail->photo = $filename;

            // Add as linked document to the intervention
            require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
            addFileIntoDatabaseIndex($photoDir, $filename, $filepath, 'uploaded', 0, $object);
        }
    }

    $result = $detail->createOrUpdate($user);

    if ($result > 0) {
        // Auto-create Fichinter line if none exists (enables validation/freigabe)
        if ($object->status == Fichinter::STATUS_DRAFT) {
            $sql = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."fichinterdet WHERE fk_fichinter = ".(int)$object->id;
            $resql = $db->query($sql);
            $has_lines = false;
            if ($resql) {
                $obj = $db->fetch_object($resql);
                $has_lines = ($obj->nb > 0);
            }

            if (!$has_lines) {
                require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinterligne.class.php';
                $desc = "Service durchgeführt";
                $intervention_date = $detail->work_date ? $detail->work_date : $object->dateo;
                $duration_seconds = $detail->work_duration * 60;
                $line_result = $object->addline($user, $object->id, $desc, $intervention_date, $duration_seconds);
            }
        }

        setEventMessages($langs->trans('DetailSaved'), null, 'mesgs');
    } else {
        setEventMessages($detail->error, $detail->errors, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Add defect material
if ($action == 'add_defect_material' && $permissiontoadd && $entry_id > 0) {
    $fk_product = GETPOST('defect_product_id', 'int');
    $freetext_label = GETPOST('defect_freetext_label', 'alpha');
    $qty = GETPOST('defect_material_qty', 'int') ?: 1;

    // v4.3: Either product OR freetext required
    if ($fk_product > 0 || !empty($freetext_label)) {
        $defectMat = new DefectMaterial($db);
        $defectMat->fk_intervention_detail = $entry_id;
        $defectMat->fk_product = $fk_product > 0 ? $fk_product : null;
        $defectMat->freetext_label = $freetext_label;
        $defectMat->qty = $qty;
        $result = $defectMat->create($user);

        if ($result > 0) {
            setEventMessages($langs->trans('MaterialAdded'), null, 'mesgs');
        } else {
            setEventMessages($defectMat->error, null, 'errors');
        }
    } else {
        setEventMessages($langs->trans('ProductOrFreetextRequired'), null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id."&action=edit_entry&entry_id=".$entry_id."&token=".newToken());
    exit;
}

// Delete defect material
if ($action == 'delete_defect_material' && $permissiontoadd) {
    $defect_material_id = GETPOST('defect_material_id', 'int');

    if ($defect_material_id > 0) {
        $defectMat = new DefectMaterial($db);
        if ($defectMat->fetch($defect_material_id) > 0) {
            $entry_id = $defectMat->fk_intervention_detail;
            $defectMat->delete($user);
            setEventMessages($langs->trans('MaterialDeleted'), null, 'mesgs');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id."&action=edit_entry&entry_id=".$entry_id."&token=".newToken());
    exit;
}

// Delete entry
if ($action == 'delete_entry' && $permissiontoadd && $entry_id > 0) {
    $detail = new InterventionDetail($db);
    if ($detail->fetch($entry_id) > 0) {
        $result = $detail->delete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('EntryDeleted'), null, 'mesgs');
        } else {
            setEventMessages($detail->error, $detail->errors, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Save summary (recommendations, notes)
if ($action == 'save_summary' && $permissiontoadd && $equipment_id >= 0) {
    // Get first entry or create one if none exists
    $detail = new InterventionDetail($db);
    $eq_id_or_null = $equipment_id > 0 ? $equipment_id : null;
    $entries = $detail->fetchAllByInterventionEquipment($object->id, $eq_id_or_null);

    if (count($entries) > 0) {
        // Update recommendations/notes on first entry
        $first = $entries[count($entries) - 1]; // Get oldest entry (entry_number = 1)
        $first->recommendations = GETPOST('recommendations', 'restricthtml');
        $first->notes = GETPOST('notes', 'restricthtml');
        $first->update($user);
    } else {
        // Create a new entry with just recommendations/notes
        $detail->fk_intervention = $object->id;
        $detail->fk_equipment = $eq_id_or_null;  // NULL for general entries
        $detail->recommendations = GETPOST('recommendations', 'restricthtml');
        $detail->notes = GETPOST('notes', 'restricthtml');
        $detail->work_date = dol_now();
        $detail->create($user);
    }

    setEventMessages($langs->trans('DetailSaved'), null, 'mesgs');
    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Add material (equipment_id >= 0, 0 = general)
if ($action == 'add_material' && $permissiontoadd && $equipment_id >= 0) {
    $material = new InterventionMaterial($db);
    $material->fk_intervention = $object->id;
    $material->fk_equipment = $equipment_id > 0 ? $equipment_id : null;
    $material->fk_product = GETPOST('fk_product', 'int') > 0 ? GETPOST('fk_product', 'int') : null;
    $material->material_name = GETPOST('material_name', 'alpha');
    $material->material_description = GETPOST('material_description', 'restricthtml');
    $material->quantity = price2num(GETPOST('quantity', 'alpha'));
    $material->unit = GETPOST('unit', 'alpha');
    $material->unit_price = price2num(GETPOST('unit_price', 'alpha'));
    $material->serial_number = GETPOST('serial_number', 'alpha');
    $material->notes = GETPOST('material_notes', 'restricthtml');

    $result = $material->create($user);

    if ($result > 0) {
        setEventMessages($langs->trans('MaterialAdded'), null, 'mesgs');
    } else {
        setEventMessages($material->error, $material->errors, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Delete material
if ($action == 'delete_material' && $permissiontoadd && $material_id > 0) {
    $material = new InterventionMaterial($db);
    if ($material->fetch($material_id) > 0) {
        $result = $material->delete($user);

        if ($result > 0) {
            setEventMessages($langs->trans('MaterialDeleted'), null, 'mesgs');
        } else {
            setEventMessages($material->error, $material->errors, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Start checklist
if ($action == 'start_checklist' && $permissiontoadd && $equipment_id > 0) {
    $equipment_temp = new Equipment($db);
    $equipment_temp->fetch($equipment_id);

    // Get equipment intervention link ID
    $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " WHERE fk_intervention = ".(int)$object->id;
    $sql .= " AND fk_equipment = ".(int)$equipment_id;
    $resql = $db->query($sql);
    $eq_inter_id = 0;
    if ($resql && $db->num_rows($resql)) {
        $obj = $db->fetch_object($resql);
        $eq_inter_id = $obj->rowid;
    }

    // Get template for equipment type
    $template = new ChecklistTemplate($db);
    $template_type = $equipment_temp->equipment_type;

    // Equipment type mapping - some types share the same checklist template
    $type_mapping = array(
        'hold_open' => 'fire_door_fsa',  // Feststellanlage = FSA Template
    );
    if (isset($type_mapping[$template_type])) {
        $template_type = $type_mapping[$template_type];
    }

    // Check if FSA variant should be used (for fire_door with FSA)
    $has_fsa = GETPOST('has_fsa', 'int');
    if ($equipment_temp->equipment_type == 'fire_door' && $has_fsa) {
        $template_type = 'fire_door_fsa';
    }

    if ($template->fetchByEquipmentType($template_type) > 0) {
        $checklist = new ChecklistResult($db);
        $checklist->fk_template = $template->id;
        $checklist->fk_equipment = $equipment_id;
        $checklist->fk_intervention = $object->id;
        $checklist->fk_equipment_intervention = $eq_inter_id;
        $checklist->status = 0;
        $checklist->work_date = dol_now();

        $result = $checklist->create($user);
        if ($result > 0) {
            setEventMessages($langs->trans('ChecklistCreated'), null, 'mesgs');
        } else {
            setEventMessages($checklist->error, $checklist->errors, 'errors');
        }
    } else {
        setEventMessages('No checklist template found for equipment type: '.$template_type, null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Save checklist item
if ($action == 'save_checklist_item' && $permissiontoadd) {
    $checklist_id = GETPOST('checklist_id', 'int');
    $item_id = GETPOST('item_id', 'int');
    $answer = GETPOST('answer', 'alpha');
    $answer_text = GETPOST('answer_text', 'restricthtml');
    $item_note = GETPOST('item_note', 'restricthtml');

    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) > 0) {
        $checklist->saveItemResult($item_id, $answer, $answer_text, $item_note);
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Save all checklist items at once
if ($action == 'save_checklist' && $permissiontoadd) {
    $checklist_id = GETPOST('checklist_id', 'int');

    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) > 0) {
        // Get all posted items
        foreach ($_POST as $key => $value) {
            if (preg_match('/^answer_(\d+)$/', $key, $matches)) {
                $item_id = $matches[1];
                $answer = GETPOST('answer_'.$item_id, 'alpha');
                $answer_text = GETPOST('answer_text_'.$item_id, 'restricthtml');
                $item_note = GETPOST('note_'.$item_id, 'restricthtml');
                $checklist->saveItemResult($item_id, $answer, $answer_text, $item_note);
            }
        }
        setEventMessages($langs->trans('ChecklistUpdated'), null, 'mesgs');
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Complete checklist
if ($action == 'complete_checklist' && $permissiontoadd) {
    $checklist_id = GETPOST('checklist_id', 'int');

    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) > 0) {
        // First save all items
        foreach ($_POST as $key => $value) {
            if (preg_match('/^answer_(\d+)$/', $key, $matches)) {
                $item_id = $matches[1];
                $answer = GETPOST('answer_'.$item_id, 'alpha');
                $answer_text = GETPOST('answer_text_'.$item_id, 'restricthtml');
                $item_note = GETPOST('note_'.$item_id, 'restricthtml');
                $checklist->saveItemResult($item_id, $answer, $answer_text, $item_note);
            }
        }

        // Validate: Check if all Ergebnis items are filled
        $ergebnisMissing = false;
        $template = new ChecklistTemplate($db);
        if ($template->fetch($checklist->fk_template) > 0) {
            $template->fetchSectionsWithItems();
            foreach ($template->sections as $section) {
                if ($section->code == 'ergebnis') {
                    foreach ($section->items as $item) {
                        $answer = GETPOST('answer_'.$item->id, 'alpha');
                        if (empty($answer) || $answer == '') {
                            $ergebnisMissing = true;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($ergebnisMissing) {
            setEventMessages($langs->trans('ErgebnisMustBeFilled'), null, 'errors');
            // Redirect back without completing
            header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
            exit;
        }

        // Then complete
        $result = $checklist->complete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('ChecklistCompleted'), null, 'mesgs');

            // Auto-generate and save PDF
            dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');
            $equipment_obj = new Equipment($db);
            $equipment_obj->fetch($checklist->fk_equipment);

            $pdf = new pdf_checklist($db);
            $pdf_result = $pdf->write_file($checklist, $equipment_obj, $template, $object, $user, $langs, false);
            if ($pdf_result && $pdf_result !== 'preview') {
                setEventMessages($langs->trans('ChecklistPDFGenerated'), null, 'mesgs');
            }
        } else {
            setEventMessages($checklist->error, $checklist->errors, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Delete checklist
if ($action == 'delete_checklist' && $permissiontoadd) {
    $checklist_id = GETPOST('checklist_id', 'int');

    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) > 0) {
        $result = $checklist->delete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('ChecklistDeleted'), null, 'mesgs');
        } else {
            setEventMessages($checklist->error, $checklist->errors, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

// Generate PDF for checklist (preview or final)
if ($action == 'pdf_checklist' && $permissiontoread) {
    $checklist_id = GETPOST('checklist_id', 'int');
    $preview = GETPOST('preview', 'int') ? true : false;

    dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');

    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) > 0) {
        $equipment_obj = new Equipment($db);
        $equipment_obj->fetch($checklist->fk_equipment);

        $template = new ChecklistTemplate($db);
        $template->fetch($checklist->fk_template);
        $template->fetchSectionsWithItems();

        $pdf = new pdf_checklist($db);
        $result = $pdf->write_file($checklist, $equipment_obj, $template, $object, $user, $langs, $preview);

        if ($result === 'preview') {
            // Preview was output directly, exit
            exit;
        } elseif ($result) {
            // File was saved, stream it to browser
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="'.basename($result).'"');
            header('Content-Length: '.filesize($result));
            readfile($result);
            exit;
        } else {
            setEventMessages($pdf->error, null, 'errors');
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]."?id=".$object->id."&equipment_id=".$equipment_id);
    exit;
}

/*
 * View
 */

$form = new Form($db);

llxHeader('', $langs->trans('Intervention'));

// Shown in a frame on the card of the service order: only the report itself; links that leave
// the report open in the whole window
print '<style>
html.eqm-embedded #id-top, html.eqm-embedded .side-nav-vert, html.eqm-embedded #id-left,
html.eqm-embedded div.tabs, html.eqm-embedded div.arearef, html.eqm-embedded .underbanner { display: none !important; }
html.eqm-embedded #id-container, html.eqm-embedded #id-right { display: block !important; width: 100% !important; padding: 0 !important; margin: 0 !important; }
html.eqm-embedded div.tabBar { border: 0 !important; margin: 0 !important; padding: 0 !important; }
html.eqm-embedded .fiche { margin: 0 !important; }
html.eqm-embedded, html.eqm-embedded body { min-height: 0 !important; background: transparent; }
</style>';
print '<script nonce="'.getNonce().'">
(function() {
    var inside = false;
    try { inside = window.self !== window.top && /\/fichinter\/card\.php$/.test(window.parent.location.pathname); } catch (e) {}
    if (!inside) return;
    document.documentElement.classList.add("eqm-embedded");
    document.addEventListener("click", function(event) {
        var link = event.target.closest("a[href]");
        if (!link || link.target) return;
        var href = link.getAttribute("href");
        if (href && href.charAt(0) !== "#" && href.indexOf("javascript:") !== 0 && href.indexOf("intervention_equipment_details.php") < 0) {
            link.target = "_parent";
        }
    }, true);
})();
</script>';

if ($object->id > 0) {
    $head = fichinter_prepare_head($object);

    print dol_get_fiche_head($head, 'equipmentmanager_equipment_details', $langs->trans('Intervention'), -1, 'intervention');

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

    print dol_get_fiche_end();

    dol_include_once('/equipmentmanager/lib/order_equipment.lib.php');
    $newButton = eqmNewEquipmentButton('fichinter', $object->id, 'report');
    if ($newButton !== '') {
        print '<div style="margin-bottom:10px;">'.$newButton.'</div>';
    }

    // Get linked equipment with link_type
    $sql = "SELECT l.fk_equipment, l.link_type";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link as l";
    $sql .= " WHERE l.fk_intervention = ".(int)$object->id;
    $sql .= " ORDER BY l.link_type, l.date_creation";

    $resql = $db->query($sql);
    $linked_equipment = array();
    $equipment_link_types = array(); // Store link_type per equipment

    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $linked_equipment[] = $obj->fk_equipment;
            $equipment_link_types[$obj->fk_equipment] = $obj->link_type;
        }
        $db->free($resql);
    }

    // Allow page even without equipment (for general entries)
    // equipment_id = 0 means "general entries"
    $isGeneralEntries = (GETPOSTISSET('equipment_id') && (int)GETPOST('equipment_id', 'int') === 0);

    if (count($linked_equipment) == 0 && !$isGeneralEntries) {
        // Show info but also offer "Allgemeine Arbeiten" option
        print '<br>';
        print '<div class="info">';
        print '<span class="fa fa-info-circle"></span> ';
        print $langs->trans('NoEquipmentLinked').'<br>';
        print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id=0">'.$langs->trans('GeneralWork').'</a>';
        print '</div>';
    }

    // If no equipment selected and we have linked equipment, select first one
    if (!GETPOSTISSET('equipment_id') && count($linked_equipment) > 0) {
        $equipment_id = $linked_equipment[0];
    }

    // Load current equipment (if not general entries)
    $equipment = new Equipment($db);
    if ($equipment_id > 0) {
        $equipment->fetch($equipment_id);
    }

    // Load all entries for this equipment (NULL for general entries)
    $detailHelper = new InterventionDetail($db);
    $eq_id_for_fetch = $equipment_id > 0 ? $equipment_id : null;
    $entries = $detailHelper->fetchAllByInterventionEquipment($object->id, $eq_id_for_fetch);
    $totalDuration = $detailHelper->getTotalDuration($object->id, $eq_id_for_fetch);

    // Get recommendations/notes from first entry (if exists)
    $recommendations = '';
    $notes = '';
    if (count($entries) > 0) {
        foreach ($entries as $e) {
            if (!empty($e->recommendations)) $recommendations = $e->recommendations;
            if (!empty($e->notes)) $notes = $e->notes;
        }
    }

    // Check if we're editing an entry
    $editEntry = null;
    if ($action == 'edit_entry' && $entry_id > 0) {
        foreach ($entries as $e) {
            if ($e->id == $entry_id) {
                $editEntry = $e;
                break;
            }
        }
    }

    print '<br>';

    // ========================================================================
    // DROPDOWN NAVIGATION
    // ========================================================================

    // Get equipment with entries (processed)
    $sql_processed = "SELECT DISTINCT fk_equipment FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail";
    $sql_processed .= " WHERE fk_intervention = ".(int)$object->id;
    $resql_processed = $db->query($sql_processed);
    $processed_equipment = array();
    $hasProcessedGeneralEntries = false;
    if ($resql_processed) {
        while ($obj_proc = $db->fetch_object($resql_processed)) {
            if ($obj_proc->fk_equipment === null || $obj_proc->fk_equipment == 0) {
                $hasProcessedGeneralEntries = true;
            } else {
                $processed_equipment[] = $obj_proc->fk_equipment;
            }
        }
    }

    print '<div class="fichecenter" style="margin-bottom: 20px;">';
    print '<table class="border centpercent">';
    print '<tr>';
    print '<td class="titlefield">'.$langs->trans('SelectEquipment').'</td>';
    print '<td>';

    print '<select name="equipment_selector" class="flat minwidth400" onchange="window.location.href=\''.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id=\'+this.value">';

    // Option: Allgemeine Arbeiten (equipment_id = 0)
    $generalSelected = ($isGeneralEntries || (GETPOSTISSET('equipment_id') && GETPOST('equipment_id', 'int') == 0)) ? ' selected' : '';
    print '<option value="0"'.$generalSelected.'>';
    if ($hasProcessedGeneralEntries) {
        print '✓ ';
    } else {
        print '○ ';
    }
    print '📝 '.$langs->trans('GeneralWork');
    print '</option>';

    // Separator
    if (count($linked_equipment) > 0) {
        print '<option disabled>──────────────────</option>';
    }

    foreach ($linked_equipment as $eq_id) {
        $eq_temp = new Equipment($db);
        $eq_temp->fetch($eq_id);

        $selected = ($eq_id == $equipment_id && !$isGeneralEntries && $equipment_id > 0) ? ' selected' : '';
        $is_processed = in_array($eq_id, $processed_equipment);

        print '<option value="'.$eq_id.'"'.$selected.'>';
        if ($is_processed) {
            print '✓ ';
        } else {
            print '○ ';
        }
        print dol_escape_htmltag($eq_temp->equipment_number.' - '.$eq_temp->label);
        print '</option>';
    }
    print '</select>';

    // Legend
    print ' <span class="opacitymedium" style="margin-left: 15px;">';
    print '✓ = '.$langs->trans('Processed').' | ○ = '.$langs->trans('Pending');
    print '</span>';

    print '</td>';
    print '</tr>';
    print '</table>';
    print '</div>';

    // ========================================================================
    // SECTION 1: EQUIPMENT INFO + SUMMARY
    // ========================================================================

    // Check if general entries mode
    $isGeneralEntriesMode = ($equipment_id == 0 || $isGeneralEntries);

    // Equipment Info - only show if real equipment selected
    if (!$isGeneralEntriesMode && $equipment_id > 0) {
        print '<div class="fichecenter">';
        print '<div class="fichehalfleft">';
        print '<div class="underbanner clearboth"></div>';
        print '<table class="border centpercent tableforfield">';

        print '<tr class="liste_titre">';
        print '<th colspan="2"><span class="fa fa-wrench paddingright"></span>'.$langs->trans('EquipmentInformation').'</th>';
        print '</tr>';

        print '<tr><td class="titlefield">'.$langs->trans("EquipmentNumber").'</td><td>';
        print '<strong>'.dol_escape_htmltag($equipment->equipment_number).'</strong>';
        print '</td></tr>';

        print '<tr><td>'.$langs->trans("Label").'</td><td>';
        print dol_escape_htmltag($equipment->label);
        print '</td></tr>';

        print '<tr><td>'.$langs->trans("Type").'</td><td>';
        $type_labels = Equipment::getEquipmentTypesTranslated($db, $langs);
        print isset($type_labels[$equipment->equipment_type]) ? $type_labels[$equipment->equipment_type] : dol_escape_htmltag($equipment->equipment_type);
        print '</td></tr>';

        // Link type (Wartung/Service)
        $currentLinkType = isset($equipment_link_types[$equipment_id]) ? $equipment_link_types[$equipment_id] : 'service';
        print '<tr><td>'.$langs->trans("LinkType").'</td><td>';
        if ($currentLinkType == 'maintenance') {
            print '<span class="badge badge-status4" style="background:#e8f5e9;color:#2e7d32;padding:3px 8px;border-radius:4px;">'.$langs->trans("MaintenanceWork").'</span>';
        } else {
            print '<span class="badge badge-status1" style="background:#fff3e0;color:#e65100;padding:3px 8px;border-radius:4px;">'.$langs->trans("ServiceWork").'</span>';
        }
        print '</td></tr>';

        if ($equipment->location_note) {
            print '<tr><td class="tdtop">'.$langs->trans("LocationNote").'</td><td>';
            print nl2br(dol_escape_htmltag($equipment->location_note));
            print '</td></tr>';
        }

        print '</table>';
        print '</div>';

        print '<div class="fichehalfright">';
        print '<div class="underbanner clearboth"></div>';

        // Summary
        $materials = InterventionMaterial::fetchAllForEquipment($db, $object->id, $equipment_id);
        $material_total = InterventionMaterial::getTotalForEquipment($db, $object->id, $equipment_id);

        print '<table class="border centpercent tableforfield">';
        print '<tr class="liste_titre">';
        print '<th colspan="2"><span class="fa fa-info-circle paddingright"></span>'.$langs->trans('Summary').'</th>';
        print '</tr>';

        print '<tr><td class="titlefield">'.$langs->trans("Entries").'</td><td>';
        print '<strong>'.count($entries).'</strong>';
        print '</td></tr>';

        // Gesamt-Arbeitszeit
        if ($totalDuration > 0) {
            $hours = floor($totalDuration / 60);
            $minutes = $totalDuration % 60;

            print '<tr><td>'.$langs->trans("TotalDuration").'</td><td>';
            print '<strong>'.$hours.'h '.$minutes.'min</strong>';
            print '</td></tr>';
        }

        print '<tr><td>'.$langs->trans("MaterialItems").'</td><td>';
        print '<strong>'.count($materials).'</strong>';
        print '</td></tr>';

        print '<tr><td>'.$langs->trans("TotalCost").'</td><td>';
        print '<strong>'.price($material_total, 0, '', 1, -1, -1, $conf->currency).'</strong>';
        print '</td></tr>';

        print '</table>';
        print '</div>';
        print '</div>';

        print '<div class="clearboth"></div>';
        print '<br>';
    } else {
        // General entries mode - show info banner and summary
        print '<div class="info" style="margin-bottom:15px;">';
        print '<span class="fa fa-info-circle"></span> ';
        print '<strong>'.$langs->trans('GeneralWork').'</strong> - '.$langs->trans('GeneralWorkDescription');
        print '</div>';

        // Summary for general entries
        $materials = InterventionMaterial::fetchAllForEquipment($db, $object->id, null);
        $material_total = InterventionMaterial::getTotalForEquipment($db, $object->id, null);

        print '<table class="border centpercent tableforfield" style="margin-bottom:15px;">';
        print '<tr class="liste_titre">';
        print '<th colspan="2"><span class="fa fa-info-circle paddingright"></span>'.$langs->trans('Summary').'</th>';
        print '</tr>';

        print '<tr><td class="titlefield">'.$langs->trans("Entries").'</td><td>';
        print '<strong>'.count($entries).'</strong>';
        print '</td></tr>';

        if ($totalDuration > 0) {
            $hours = floor($totalDuration / 60);
            $minutes = $totalDuration % 60;
            print '<tr><td>'.$langs->trans("TotalDuration").'</td><td>';
            print '<strong>'.$hours.'h '.$minutes.'min</strong>';
            print '</td></tr>';
        }

        print '<tr><td>'.$langs->trans("MaterialItems").'</td><td>';
        print '<strong>'.count($materials).'</strong>';
        print '</td></tr>';

        print '</table>';
    }

    // ========================================================================
    // SECTION 2: REPORT ENTRIES
    // ========================================================================

    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';

    print '<tr class="liste_titre">';
    print '<th colspan="5">';
    print '<span class="fa fa-file-text-o paddingright"></span>'.$langs->trans('WorkEntries');
    if ($permissiontoadd) {
        print ' <a class="button buttongen button-add" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=new_entry&token='.newToken().'">';
        print '<span class="fa fa-plus"></span> '.$langs->trans('AddEntry');
        print '</a>';
    }
    print '</th>';
    print '</tr>';

    // Entry form (for new or edit)
    if (($action == 'new_entry' || $action == 'edit_entry') && $permissiontoadd) {
        print '<tr id="entry_form">';
        print '<td colspan="5">';
        print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" enctype="multipart/form-data">';
        print '<input type="hidden" name="token" value="'.newToken().'">';
        print '<input type="hidden" name="action" value="save_entry">';
        print '<input type="hidden" name="id" value="'.$object->id.'">';
        print '<input type="hidden" name="equipment_id" value="'.$equipment_id.'">';
        if ($editEntry) {
            print '<input type="hidden" name="entry_id" value="'.$editEntry->id.'">';
        }

        print '<table class="border centpercent">';

        // Datum
        print '<tr><td class="titlefield">'.$langs->trans('WorkDate').' <span class="star">*</span></td><td>';
        $work_date = $editEntry ? $editEntry->work_date : dol_now();
        print $form->selectDate($work_date, 'work_date', 0, 0, 0, '', 1, 0);
        print '</td></tr>';

        // Arbeitszeit — toggle zwischen Dauer und Zeitraum
        $useRange = ($editEntry && !empty($editEntry->work_start_time));
        print '<tr><td>'.$langs->trans('WorkDuration').'</td><td>';
        print '<input type="hidden" name="time_mode" id="time_mode" value="'.($useRange ? 'range' : 'duration').'">';
        // Toggle buttons
        print '<div style="display:inline-flex;border:1px solid #ccc;border-radius:4px;margin-bottom:8px;">';
        print '<button type="button" id="btn_mode_duration" onclick="switchTimeMode(\'duration\')" style="padding:3px 10px;border:none;cursor:pointer;'.(!$useRange ? 'background:#0d8ccd;color:#fff;' : 'background:#f5f5f5;').'">'.$langs->trans('WorkDuration').'</button>';
        print '<button type="button" id="btn_mode_range" onclick="switchTimeMode(\'range\')" style="padding:3px 10px;border:none;cursor:pointer;border-left:1px solid #ccc;'.($useRange ? 'background:#0d8ccd;color:#fff;' : 'background:#f5f5f5;').'">'.$langs->trans('TimeRange').'</button>';
        print '</div><br>';
        // Dauer-Modus
        $hours = $editEntry ? floor($editEntry->work_duration / 60) : 0;
        $minutes = $editEntry ? $editEntry->work_duration % 60 : 0;
        print '<span id="span_duration" style="'.($useRange ? 'display:none;' : '').'">';
        print '<input type="number" name="work_hours" id="work_hours" value="'.$hours.'" min="0" max="24" class="flat" style="width: 60px;"> ';
        print $langs->trans('Hours');
        print ' <input type="number" name="work_minutes" id="work_minutes" value="'.$minutes.'" min="0" max="59" class="flat" style="width: 60px;"> ';
        print $langs->trans('Minutes');
        print '</span>';
        // Zeitraum-Modus
        $startVal = ($editEntry && !empty($editEntry->work_start_time)) ? substr($editEntry->work_start_time, 0, 5) : '';
        $endVal   = ($editEntry && !empty($editEntry->work_end_time))   ? substr($editEntry->work_end_time, 0, 5)   : '';
        print '<span id="span_range" style="'.(!$useRange ? 'display:none;' : '').'">';
        print $langs->trans('From').' <input type="time" name="work_start_time" id="work_start_time" value="'.$startVal.'" class="flat" style="width:90px;"> ';
        print $langs->trans('To').' <input type="time" name="work_end_time" id="work_end_time" value="'.$endVal.'" class="flat" style="width:90px;">';
        print ' <span id="range_duration_preview" style="margin-left:8px;color:#666;font-size:12px;"></span>';
        print '</span>';
        print '</td></tr>';
        // JavaScript for toggle + live preview
        print '<script>
function switchTimeMode(mode) {
    document.getElementById("time_mode").value = mode;
    document.getElementById("span_duration").style.display = mode === "duration" ? "" : "none";
    document.getElementById("span_range").style.display = mode === "range" ? "" : "none";
    document.getElementById("btn_mode_duration").style.cssText = "padding:3px 10px;border:none;cursor:pointer;" + (mode==="duration" ? "background:#0d8ccd;color:#fff;" : "background:#f5f5f5;");
    document.getElementById("btn_mode_range").style.cssText = "padding:3px 10px;border:none;cursor:pointer;border-left:1px solid #ccc;" + (mode==="range" ? "background:#0d8ccd;color:#fff;" : "background:#f5f5f5;");
}
function updateRangePreview() {
    var s = document.getElementById("work_start_time").value;
    var e = document.getElementById("work_end_time").value;
    var el = document.getElementById("range_duration_preview");
    if (!s || !e) { el.textContent = ""; return; }
    var sm = parseInt(s)*60 + parseInt(s.split(":")[1]);
    var em = parseInt(e)*60 + parseInt(e.split(":")[1]);
    if (em < sm) em += 24*60;
    var diff = em - sm;
    var h = Math.floor(diff/60), m = diff%60;
    el.textContent = "= " + h + "h" + (m>0 ? " " + m + "min" : "");
}
document.getElementById("work_start_time") && document.getElementById("work_start_time").addEventListener("change", updateRangePreview);
document.getElementById("work_end_time") && document.getElementById("work_end_time").addEventListener("change", updateRangePreview);
</script>';

        // Work done
        print '<tr><td class="tdtop fieldrequired">'.$langs->trans('WorkDone').'</td><td>';
        print '<textarea name="work_done" rows="4" class="flat centpercent" required>';
        print $editEntry ? dol_escape_htmltag($editEntry->work_done) : '';
        print '</textarea>';
        print '</td></tr>';

        // Issues found
        print '<tr><td class="tdtop">'.$langs->trans('IssuesFound').'</td><td>';
        print '<textarea name="issues_found" rows="2" class="flat centpercent">';
        print $editEntry ? dol_escape_htmltag($editEntry->issues_found) : '';
        print '</textarea>';
        print '</td></tr>';

        // Defect photo (v4.2)
        print '<tr><td>'.$langs->trans('DefectPhoto').'</td><td>';
        if ($editEntry && !empty($editEntry->photo)) {
            $photoDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($object->ref) . '';
            $photoUrl = DOL_URL_ROOT . '/document.php?modulepart=ficheinter&file=' . urlencode(dol_sanitizeFileName($object->ref) . '/' . $editEntry->photo);
            print '<div style="margin-bottom:8px;">';
            print '<a href="'.$photoUrl.'" target="_blank"><img src="'.$photoUrl.'" style="max-width:200px;max-height:150px;border:1px solid #ccc;border-radius:4px;" alt="Mangel-Foto"></a>';
            print ' <label style="margin-left:10px;"><input type="checkbox" name="delete_photo" value="1"> '.$langs->trans('Delete').'</label>';
            print '</div>';
        }
        print '<input type="file" name="entry_photo" accept="image/*" class="flat">';
        print '</td></tr>';

        print '<tr>';
        print '<td colspan="2" class="center">';
        print '<input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
        print ' <a class="button button-cancel" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'">'.$langs->trans('Cancel').'</a>';
        print '</td>';
        print '</tr>';

        print '</table>';
        print '</form>';

        // Defect Materials Section (only for existing entries with issues)
        if ($editEntry && $editEntry->id > 0 && !empty($editEntry->issues_found)) {
            print '<div class="titre" style="margin-top:15px;">'.$langs->trans('DefectMaterials').'</div>';

            // List existing materials
            $defectMaterials = DefectMaterial::fetchAllForEntry($db, $editEntry->id);
            if (count($defectMaterials) > 0) {
                print '<table class="noborder centpercent">';
                print '<tr class="liste_titre">';
                print '<th>'.$langs->trans('Product').'</th>';
                print '<th class="center" width="80">'.$langs->trans('Qty').'</th>';
                print '<th class="center" width="60">'.$langs->trans('Action').'</th>';
                print '</tr>';

                foreach ($defectMaterials as $mat) {
                    print '<tr class="oddeven">';
                    print '<td>['.dol_escape_htmltag($mat->product_ref).'] '.dol_escape_htmltag($mat->product_label).'</td>';
                    print '<td class="center">'.intval($mat->qty).'</td>';
                    print '<td class="center">';
                    print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=delete_defect_material&defect_material_id='.$mat->id.'&entry_id='.$editEntry->id.'&token='.newToken().'" onclick="return confirm(\''.$langs->trans('ConfirmDelete').'\');">';
                    print img_delete();
                    print '</a>';
                    print '</td>';
                    print '</tr>';
                }
                print '</table>';
            }

            // Add new material form with toggle for product/freetext (v4.3)
            print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
            print '<input type="hidden" name="token" value="'.newToken().'">';
            print '<input type="hidden" name="action" value="add_defect_material">';
            print '<input type="hidden" name="id" value="'.$object->id.'">';
            print '<input type="hidden" name="equipment_id" value="'.$equipment_id.'">';
            print '<input type="hidden" name="entry_id" value="'.$editEntry->id.'">';

            // Toggle tabs
            print '<div style="margin: 10px 0;">';
            print '<button type="button" id="defectTabProduct" class="button" onclick="switchDefectMode(\'product\')" style="margin-right:5px;">📦 '.$langs->trans('Product').'</button>';
            print '<button type="button" id="defectTabFreetext" class="button" onclick="switchDefectMode(\'freetext\')" style="background:#f0f0f0;">✏️ '.$langs->trans('Freetext').'</button>';
            print '</div>';

            print '<table class="noborder centpercent" style="margin-top:5px;">';
            print '<tr class="oddeven">';

            // Product mode (default)
            print '<td id="defectProductMode">';
            $form = new Form($db);
            print $form->select_produits('', 'defect_product_id', '', 0, 0, -1, 2, '', 0, array(), 0, '1', 0, 'maxwidth400');
            print '</td>';

            // Freetext mode (hidden initially)
            print '<td id="defectFreetextMode" style="display:none;">';
            print '<input type="text" name="defect_freetext_label" class="flat minwidth300" placeholder="'.$langs->trans('MaterialDescription').'">';
            print '</td>';

            print '<td class="center" width="80">';
            print '<input type="number" name="defect_material_qty" value="1" min="1" class="flat" style="width:60px;">';
            print '</td>';
            print '<td class="center" width="60">';
            print '<input type="submit" class="button button-add" value="+">';
            print '</td>';
            print '</tr>';
            print '</table>';
            print '</form>';
        }
        print '</td>';
        print '</tr>';
    }

    // Entry list header
    print '<tr class="liste_titre">';
    print '<th>'.$langs->trans('Date').'</th>';
    print '<th class="center">'.$langs->trans('Duration').'</th>';
    print '<th>'.$langs->trans('WorkDone').'</th>';
    print '<th>'.$langs->trans('IssuesFound').'</th>';
    print '<th class="center" width="80">'.$langs->trans('Actions').'</th>';
    print '</tr>';

    // Entry items
    if (count($entries) > 0) {
        foreach ($entries as $entry) {
            print '<tr class="oddeven">';

            // Date
            print '<td><strong>'.dol_print_date($entry->work_date, 'day').'</strong></td>';

            // Duration
            print '<td class="center">';
            if (!empty($entry->work_start_time) && !empty($entry->work_end_time)) {
                $tStart = substr($entry->work_start_time, 0, 5);
                $tEnd   = substr($entry->work_end_time, 0, 5);
                print '<span style="white-space:nowrap;">'.$tStart.' – '.$tEnd.'</span><br>';
                if ($entry->work_duration > 0) {
                    $h = floor($entry->work_duration / 60);
                    $m = $entry->work_duration % 60;
                    print '<small>('.$h.'h'.($m > 0 ? ' '.$m.'min' : '').')</small>';
                }
            } elseif ($entry->work_duration > 0) {
                $h = floor($entry->work_duration / 60);
                $m = $entry->work_duration % 60;
                print $h.'h '.($m > 0 ? $m.'min' : '');
            } else {
                print '-';
            }
            print '</td>';

            // Work done (truncated)
            print '<td>';
            if ($entry->work_done) {
                $text = dol_trunc(dol_escape_htmltag($entry->work_done), 80);
                print $text;
            }
            print '</td>';

            // Issues found (truncated) + photo indicator
            print '<td>';
            if ($entry->issues_found) {
                $text = dol_trunc(dol_escape_htmltag($entry->issues_found), 50);
                print '<span class="warning">'.$text.'</span>';
            }
            if (!empty($entry->photo)) {
                $photoUrl = DOL_URL_ROOT . '/document.php?modulepart=ficheinter&file=' . urlencode(dol_sanitizeFileName($object->ref) . '/' . $entry->photo);
                print ' <a href="'.$photoUrl.'" target="_blank" title="'.$langs->trans('DefectPhoto').'">📷</a>';
            }
            print '</td>';

            // Actions
            print '<td class="center nowraponall">';
            if ($permissiontoadd) {
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=edit_entry&entry_id='.$entry->id.'&token='.newToken().'">';
                print img_edit();
                print '</a> ';
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=delete_entry&entry_id='.$entry->id.'&token='.newToken().'" onclick="return confirm(\''.$langs->trans('ConfirmDelete').'\');">';
                print img_delete();
                print '</a>';
            }
            print '</td>';

            print '</tr>';
        }
    } else {
        print '<tr><td colspan="5" class="opacitymedium center">';
        print $langs->trans('NoEntries');
        if ($permissiontoadd) {
            print ' - <a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=new_entry&token='.newToken().'">'.$langs->trans('AddEntry').'</a>';
        }
        print '</td></tr>';
    }

    print '</table>';
    print '</div>';

    print '<br>';

    // ========================================================================
    // SECTION 3: CHECKLIST
    // ========================================================================

    // Get equipment intervention link ID
    $sql_eq_inter = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql_eq_inter .= " WHERE fk_intervention = ".(int)$object->id;
    $sql_eq_inter .= " AND fk_equipment = ".(int)$equipment_id;
    $resql_eq_inter = $db->query($sql_eq_inter);
    $eq_inter_id = 0;
    if ($resql_eq_inter && $db->num_rows($resql_eq_inter)) {
        $obj_eq_inter = $db->fetch_object($resql_eq_inter);
        $eq_inter_id = $obj_eq_inter->rowid;
    }

    // Check if this is a maintenance link (not service) - checklist only for maintenance
    $currentLinkType = isset($equipment_link_types[$equipment_id]) ? $equipment_link_types[$equipment_id] : 'service';
    $isMaintenanceLink = ($currentLinkType == 'maintenance');

    // Only show checklist section for maintenance, not for service AND not for general entries
    if ($isMaintenanceLink && !$isGeneralEntriesMode) {
        // Check if checklist exists for this equipment/intervention
        $checklistResult = new ChecklistResult($db);
        $hasChecklist = ($checklistResult->fetchByEquipmentIntervention($equipment_id, $eq_inter_id) > 0);

        print '<div class="div-table-responsive-no-min">';
        print '<table class="noborder centpercent">';

        print '<tr class="liste_titre">';
        print '<th colspan="4">';
        print '<span class="fa fa-check-square-o paddingright"></span>'.$langs->trans('Checklist');

    if (!$hasChecklist && $permissiontoadd) {
        // Show start checklist button
        // For fire_door, show option to select with/without FSA
        if ($equipment->equipment_type == 'fire_door') {
            print ' <a class="button buttongen" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=start_checklist&has_fsa=0&token='.newToken().'">';
            print '<span class="fa fa-play"></span> '.$langs->trans('StartChecklist').' ('.$langs->trans('ChecklistFireDoor').')';
            print '</a>';
            print ' <a class="button buttongen" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=start_checklist&has_fsa=1&token='.newToken().'">';
            print '<span class="fa fa-play"></span> '.$langs->trans('StartChecklist').' ('.$langs->trans('HasFSA').')';
            print '</a>';
        } else {
            print ' <a class="button buttongen" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=start_checklist&token='.newToken().'">';
            print '<span class="fa fa-play"></span> '.$langs->trans('StartChecklist');
            print '</a>';
        }
    } elseif ($hasChecklist) {
        print ' '.$checklistResult->getLibStatut(0);
    }
    print '</th>';
    print '</tr>';

    if ($hasChecklist) {
        // Load template and sections
        $template = new ChecklistTemplate($db);
        $template->fetch($checklistResult->fk_template);
        $template->fetchSectionsWithItems();

        // Load existing answers
        $checklistResult->fetchItemResults();

        // Show norm reference
        if ($template->norm_reference) {
            print '<tr><td colspan="4" class="opacitymedium" style="padding: 5px 10px;">';
            print '<strong>'.$langs->trans('Norm').':</strong> '.dol_escape_htmltag($template->norm_reference);
            print '</td></tr>';
        }

        // Only show form if not completed OR if completed but intervention still draft
        $canEditChecklist = ($checklistResult->status == 0) || ($checklistResult->status == 1 && $object->status == Fichinter::STATUS_DRAFT);
        if ($canEditChecklist) {
            print '<tr><td colspan="4">';
            print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" id="checklist_form">';
            print '<input type="hidden" name="token" value="'.newToken().'">';
            print '<input type="hidden" name="action" value="save_checklist">';
            print '<input type="hidden" name="id" value="'.$object->id.'">';
            print '<input type="hidden" name="equipment_id" value="'.$equipment_id.'">';
            print '<input type="hidden" name="checklist_id" value="'.$checklistResult->id.'">';
            print '</td></tr>';
        }

        // Display sections and items
        foreach ($template->sections as $section) {
            $isErgebnisSection = ($section->code == 'ergebnis');

            // Section header with "Alle OK" button
            print '<tr class="liste_titre">';
            print '<th colspan="4">';
            print '<div style="display: flex; justify-content: space-between; align-items: center;">';
            print '<span>'.$langs->trans($section->label).'</span>';
            // "Alle OK" button (not for Ergebnis section and only if editable)
            if (!$isErgebnisSection && $canEditChecklist && $permissiontoadd) {
                print '<button type="button" class="button small" onclick="setAllOK(\''.$section->code.'\')" style="padding: 2px 8px; font-size: 11px;">'.$langs->trans('SetAllOK').'</button>';
            }
            print '</div>';
            print '</th>';
            print '</tr>';

            // Items header
            print '<tr class="liste_titre">';
            print '<th style="width: 50%;">'.$langs->trans('CheckPoint').'</th>';
            print '<th class="center" style="width: 30%;">'.$langs->trans('Result').'</th>';
            print '<th style="width: 20%;">'.$langs->trans('Notes').'</th>';
            print '</tr>';

            foreach ($section->items as $item) {
                $current_answer = isset($checklistResult->item_results[$item->id]) ? $checklistResult->item_results[$item->id]['answer'] : '';
                $current_text = isset($checklistResult->item_results[$item->id]) ? $checklistResult->item_results[$item->id]['answer_text'] : '';
                $current_note = isset($checklistResult->item_results[$item->id]) ? $checklistResult->item_results[$item->id]['note'] : '';

                print '<tr class="oddeven">';

                // Item label
                print '<td>'.$langs->trans($item->label).'</td>';

                // Answer input
                print '<td class="center">';
                if ($canEditChecklist && $permissiontoadd) {
                    // Editable - all ok_mangel types now include N.V. option (except Ergebnis section)
                    if ($item->answer_type == 'ok_mangel' || $item->answer_type == 'ok_mangel_nv') {
                        print '<select name="answer_'.$item->id.'" class="flat checklist-answer" data-section="'.$section->code.'">';
                        print '<option value="">--</option>';
                        print '<option value="ok"'.($current_answer == 'ok' ? ' selected' : '').'>'.$langs->trans('AnswerOK').'</option>';
                        print '<option value="mangel"'.($current_answer == 'mangel' ? ' selected' : '').'>'.$langs->trans('AnswerMangel').'</option>';
                        // N.V. option for all items (except Ergebnis section)
                        if (!$isErgebnisSection) {
                            print '<option value="nv"'.($current_answer == 'nv' ? ' selected' : '').'>'.$langs->trans('AnswerNV').'</option>';
                        }
                        print '</select>';
                    } elseif ($item->answer_type == 'ja_nein') {
                        // Ja/Nein for Ergebnis section - no N.V. option
                        print '<select name="answer_'.$item->id.'" class="flat checklist-answer" data-section="'.$section->code.'">';
                        print '<option value="">--</option>';
                        print '<option value="ja"'.($current_answer == 'ja' ? ' selected' : '').'>'.$langs->trans('AnswerJa').'</option>';
                        print '<option value="nein"'.($current_answer == 'nein' ? ' selected' : '').'>'.$langs->trans('AnswerNein').'</option>';
                        print '</select>';
                    } elseif ($item->answer_type == 'info') {
                        print '<input type="text" name="answer_text_'.$item->id.'" value="'.dol_escape_htmltag($current_text).'" class="flat minwidth200" data-section="'.$section->code.'">';
                        print '<input type="hidden" name="answer_'.$item->id.'" value="info">';
                    } elseif ($item->answer_type == 'number') {
                        print '<input type="number" name="answer_'.$item->id.'" value="'.dol_escape_htmltag($current_answer).'" class="flat" style="width:70px;text-align:right;" step="any" data-section="'.$section->code.'"> N';
                    }
                } else {
                    // Read-only display
                    if ($item->answer_type == 'info') {
                        print dol_escape_htmltag($current_text);
                    } elseif ($item->answer_type == 'number') {
                        if ($current_answer !== '') {
                            $tmax = isset($item->threshold_max) ? $item->threshold_max : null;
                            $numVal = (float)$current_answer;
                            if ($tmax !== null) {
                                if ($numVal <= (float)$tmax) {
                                    print '<span class="badge badge-status4">'.$current_answer.' N</span>';
                                } else {
                                    print '<span class="badge badge-status8">'.$current_answer.' N</span>';
                                }
                            } else {
                                print '<span class="badge badge-status0">'.$current_answer.' N</span>';
                            }
                        }
                    } else {
                        $answer_class = '';
                        if ($current_answer == 'ok' || $current_answer == 'ja') {
                            $answer_class = 'badge badge-status4';
                        } elseif ($current_answer == 'mangel' || $current_answer == 'nein') {
                            $answer_class = 'badge badge-status8';
                        } elseif ($current_answer == 'nv') {
                            $answer_class = 'badge badge-status0';
                        }
                        if ($current_answer) {
                            print '<span class="'.$answer_class.'">'.$langs->trans('Answer'.ucfirst($current_answer)).'</span>';
                        }
                    }
                }
                print '</td>';

                // Note
                print '<td>';
                if ($canEditChecklist && $permissiontoadd) {
                    print '<input type="text" name="note_'.$item->id.'" value="'.dol_escape_htmltag($current_note).'" class="flat" style="width: 100%;">';
                } else {
                    print dol_escape_htmltag($current_note);
                }
                print '</td>';

                print '</tr>';
            }
        }

        // Buttons
        if ($canEditChecklist && $permissiontoadd) {
            print '<tr><td colspan="4" class="center" style="padding: 15px;">';
            print '<input type="submit" class="button" value="'.$langs->trans('Save').'">';
            print ' <a class="button" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=pdf_checklist&checklist_id='.$checklistResult->id.'&preview=1&token='.newToken().'" target="_blank">';
            print '<span class="fa fa-eye"></span> '.$langs->trans('PDFPreview');
            print '</a>';
            if ($checklistResult->status == 0) {
                // Not yet completed - show complete button and delete button
                print ' <button type="submit" class="button button-save" onclick="jQuery(\'#checklist_form input[name=action]\').val(\'complete_checklist\');">'.$langs->trans('CompleteChecklist').'</button>';
                print ' <a class="button button-cancel" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=delete_checklist&checklist_id='.$checklistResult->id.'&token='.newToken().'" onclick="return confirm(\''.$langs->trans('ConfirmDeleteChecklist').'\');">'.$langs->trans('Delete').'</a>';
            } else {
                // Already completed but editable (intervention still draft) - show update button
                print ' <button type="submit" class="button button-save" onclick="jQuery(\'#checklist_form input[name=action]\').val(\'complete_checklist\');">'.$langs->trans('UpdateChecklist').'</button>';
            }
            print '</td></tr>';
            print '</form>';
        } elseif ($checklistResult->status > 0) {
            // Completed checklist and intervention validated - show PDF button only
            print '<tr><td colspan="4" class="center" style="padding: 15px;">';
            print '<a class="button" href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=pdf_checklist&checklist_id='.$checklistResult->id.'&token='.newToken().'" target="_blank">';
            print '<span class="fa fa-file-pdf-o"></span> '.$langs->trans('ViewPDF');
            print '</a>';
            print '</td></tr>';
        }
    } else {
        print '<tr><td colspan="4" class="opacitymedium center" style="padding: 20px;">';
        print $langs->trans('NoChecklistYet');
        print '</td></tr>';
    }

        print '</table>';
        print '</div>';

        print '<br>';
    } // End of isMaintenanceLink check for checklist

    // ========================================================================
    // SECTION 4: RECOMMENDATIONS & NOTES
    // ========================================================================

    print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="save_summary">';
    print '<input type="hidden" name="id" value="'.$object->id.'">';
    print '<input type="hidden" name="equipment_id" value="'.$equipment_id.'">';

    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';

    print '<tr class="liste_titre">';
    print '<th colspan="2"><span class="fa fa-lightbulb-o paddingright"></span>'.$langs->trans('RecommendationsAndNotes').'</th>';
    print '</tr>';

    // Recommendations
    print '<tr><td class="titlefield tdtop">'.$langs->trans('Recommendations').'</td><td>';
    print '<textarea name="recommendations" rows="3" class="flat centpercent">';
    print dol_escape_htmltag($recommendations);
    print '</textarea>';
    print '</td></tr>';

    // Notes
    print '<tr><td class="tdtop">'.$langs->trans('Notes').'</td><td>';
    print '<textarea name="notes" rows="2" class="flat centpercent">';
    print dol_escape_htmltag($notes);
    print '</textarea>';
    print '</td></tr>';

    print '</table>';
    print '</div>';

    print '<div class="center" style="margin-top: 10px;">';
    if ($permissiontoadd) {
        print '<input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
    }
    print '</div>';

    print '</form>';

    print '<br>';

    // ========================================================================
    // SECTION 4: MATERIAL
    // ========================================================================

    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';

    print '<tr class="liste_titre">';
    print '<th colspan="6">';
    print '<span class="fa fa-cubes paddingright"></span>'.$langs->trans('MaterialAndParts');
    if ($permissiontoadd) {
        print ' <a class="button buttongen button-add" href="#" onclick="jQuery(\'#add_material_form\').toggle(); return false;">';
        print '<span class="fa fa-plus"></span> '.$langs->trans('AddMaterial');
        print '</a>';
    }
    print '</th>';
    print '</tr>';

    // Add material form (hidden by default)
    print '<tr id="add_material_form" style="display:none;">';
    print '<td colspan="6">';
    print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="add_material">';
    print '<input type="hidden" name="id" value="'.$object->id.'">';
    print '<input type="hidden" name="equipment_id" value="'.$equipment_id.'">';

    print '<table class="border centpercent">';

    // Product selector
    print '<tr>';
    print '<td class="titlefield">'.$langs->trans('Product').'</td>';
    print '<td>';

    // Load products (only material, not services)
    $sql = "SELECT p.rowid, p.ref, p.label, p.price, p.description";
    $sql .= " FROM ".MAIN_DB_PREFIX."product as p";
    $sql .= " WHERE p.entity IN (".getEntity('product').")";
    $sql .= " AND p.tosell = 1";
    $sql .= " AND p.fk_product_type = 0";
    $sql .= " ORDER BY p.ref ASC";

    $resql = $db->query($sql);
    $products = array();
    if ($resql) {
        $num = $db->num_rows($resql);
        $i = 0;
        while ($i < $num) {
            $obj = $db->fetch_object($resql);
            $formatted_price = price2num($obj->price, 2);
            $products[$obj->rowid] = array(
                'ref' => $obj->ref,
                'label' => $obj->label,
                'price' => $formatted_price,
                'description' => $obj->description
            );
            $i++;
        }
        $db->free($resql);
    }

    print '<select name="fk_product" id="product_selector" class="flat minwidth300" onchange="fillProductData()">';
    print '<option value="0">-- '.$langs->trans('SelectProduct').' ('.$langs->trans('Optional').') --</option>';
    foreach ($products as $prod_id => $prod) {
        print '<option value="'.$prod_id.'" data-label="'.dol_escape_htmltag($prod['label']).'" data-price="'.$prod['price'].'" data-description="'.dol_escape_htmltag($prod['description']).'">';
        print $prod['ref'].' - '.$prod['label'];
        print '</option>';
    }
    print '</select>';
    print ' <span class="opacitymedium">'.$langs->trans('OrEnterManually').'</span>';
    print '</td>';
    print '</tr>';

    print '<tr>';
    print '<td class="titlefield">'.$langs->trans('MaterialName').'</td>';
    print '<td><input type="text" name="material_name" id="material_name" class="flat minwidth200" required></td>';
    print '</tr>';
    print '<tr>';
    print '<td>'.$langs->trans('Quantity').'</td>';
    print '<td><input type="text" name="quantity" id="material_quantity" class="flat" value="1" required></td>';
    print '</tr>';
    print '<tr>';
    print '<td>'.$langs->trans('Unit').'</td>';
    print '<td><input type="text" name="unit" id="material_unit" class="flat" value="Stk"></td>';
    print '</tr>';
    print '<tr>';
    print '<td>'.$langs->trans('UnitPrice').'</td>';
    print '<td><input type="text" name="unit_price" id="material_price" class="flat" value="0"></td>';
    print '</tr>';
    print '<tr>';
    print '<td colspan="2" class="center">';
    print '<input type="submit" class="button button-save" value="'.$langs->trans('Add').'">';
    print ' <input type="button" class="button button-cancel" value="'.$langs->trans('Cancel').'" onclick="jQuery(\'#add_material_form\').hide();">';
    print '</td>';
    print '</tr>';
    print '</table>';

    print '</form>';
    print '</td>';
    print '</tr>';

    // Material list header
    print '<tr class="liste_titre">';
    print '<th>'.$langs->trans('MaterialName').'</th>';
    print '<th class="right">'.$langs->trans('Quantity').'</th>';
    print '<th>'.$langs->trans('Unit').'</th>';
    print '<th class="right">'.$langs->trans('UnitPrice').'</th>';
    print '<th class="right">'.$langs->trans('TotalPrice').'</th>';
    print '<th class="center" width="80">'.$langs->trans('Actions').'</th>';
    print '</tr>';

    // Material items
    if (count($materials) > 0) {
        foreach ($materials as $material) {
            print '<tr class="oddeven">';
            print '<td><strong>'.dol_escape_htmltag($material->material_name).'</strong></td>';
            print '<td class="right">'.price($material->quantity, 0, '', 0, 0).'</td>';
            print '<td>'.dol_escape_htmltag($material->unit).'</td>';
            print '<td class="right">'.price($material->unit_price, 0, '', 1, -1, -1, $conf->currency).'</td>';
            print '<td class="right"><strong>'.price($material->total_price, 0, '', 1, -1, -1, $conf->currency).'</strong></td>';
            print '<td class="center">';
            if ($permissiontoadd) {
                print '<a href="'.$_SERVER["PHP_SELF"].'?id='.$object->id.'&equipment_id='.$equipment_id.'&action=delete_material&material_id='.$material->id.'&token='.newToken().'" onclick="return confirm(\''.$langs->trans('ConfirmDeleteMaterial').'\');">';
                print img_delete();
                print '</a>';
            }
            print '</td>';
            print '</tr>';
        }

        // Total row
        print '<tr class="liste_total">';
        print '<td colspan="4" class="right"><strong>'.$langs->trans('Total').'</strong></td>';
        print '<td class="right"><strong>'.price($material_total, 0, '', 1, -1, -1, $conf->currency).'</strong></td>';
        print '<td></td>';
        print '</tr>';
    } else {
        print '<tr><td colspan="6" class="opacitymedium center">';
        print $langs->trans('NoMaterialAdded');
        print '</td></tr>';
    }

    print '</table>';
    print '</div>';
}

// JavaScript for product auto-fill
?>
<script type="text/javascript">
function fillProductData() {
    var selector = document.getElementById('product_selector');
    var selectedOption = selector.options[selector.selectedIndex];

    if (selectedOption.value != '0') {
        var label = selectedOption.getAttribute('data-label');
        if (label) {
            document.getElementById('material_name').value = label;
        }

        var price = selectedOption.getAttribute('data-price');
        if (price) {
            document.getElementById('material_price').value = price;
        }
    } else {
        document.getElementById('material_name').value = '';
        document.getElementById('material_price').value = '0';
    }
}

// Set all items in a section to "OK"
function setAllOK(sectionCode) {
    var selects = document.querySelectorAll('select.checklist-answer[data-section="' + sectionCode + '"]');
    selects.forEach(function(select) {
        // Only set if it has an "ok" option
        for (var i = 0; i < select.options.length; i++) {
            if (select.options[i].value === 'ok') {
                select.value = 'ok';
                break;
            }
        }
    });
}

// v4.3: Switch between product and freetext mode for defect materials
function switchDefectMode(mode) {
    var productMode = document.getElementById('defectProductMode');
    var freetextMode = document.getElementById('defectFreetextMode');
    var tabProduct = document.getElementById('defectTabProduct');
    var tabFreetext = document.getElementById('defectTabFreetext');

    if (mode === 'product') {
        productMode.style.display = '';
        freetextMode.style.display = 'none';
        tabProduct.style.background = '';
        tabFreetext.style.background = '#f0f0f0';
        // Clear freetext input
        var freetextInput = freetextMode.querySelector('input[name="defect_freetext_label"]');
        if (freetextInput) freetextInput.value = '';
    } else {
        productMode.style.display = 'none';
        freetextMode.style.display = '';
        tabProduct.style.background = '#f0f0f0';
        tabFreetext.style.background = '';
        // Clear product selector
        var productSelect = productMode.querySelector('select[name="defect_product_id"]');
        if (productSelect) productSelect.value = '';
    }
}
</script>
<?php

llxFooter();
$db->close();
