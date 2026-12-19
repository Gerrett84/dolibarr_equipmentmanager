<?php
/* Copyright (C) 2024 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; 
$tmp2 = realpath(__FILE__); 
$i = strlen($tmp) - 1; 
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
    $i--; 
    $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
    $res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
    $res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/equipmentmanager/lib/equipmentmanager.lib.php');

$langs->loadLangs(array("admin", "equipmentmanager@equipmentmanager"));

$form = new Form($db);

if (!$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

/*
 * Actions
 */

// Set PDF model for interventions
if ($action == 'setmodel') {
    $value = GETPOST('value', 'alpha');
    $label = GETPOST('label', 'alpha');

    if (!empty($value)) {
        $conf->global->FICHEINTER_ADDON_PDF = $value;
        dolibarr_set_const($db, 'FICHEINTER_ADDON_PDF', $value, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Save or reset brand color (PWA primary color, and PDF fallback when no PDF-specific color is set)
if ($action == 'save_brand_color') {
    $brandColor = GETPOSTISSET('reset_btn') ? '' : GETPOST('brand_color', 'alpha');

    if (!empty($brandColor) && !preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor)) {
        setEventMessages($langs->trans("ErrorBrandColorFormat"), null, 'errors');
    } else {
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_BRAND_COLOR', $brandColor, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Save or reset the PWA app name (home screen / install name)
if ($action == 'save_pwa_app_name') {
    $appName = GETPOSTISSET('reset_btn') ? '' : trim(strip_tags(GETPOST('pwa_app_name', 'alphanohtml')));
    $appName = function_exists('mb_substr') ? mb_substr($appName, 0, 30) : substr($appName, 0, 30);

    dolibarr_set_const($db, 'EQUIPMENTMANAGER_PWA_APP_NAME', $appName, 'chaine', 0, '', $conf->entity);
    setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// PWA user guide (PDF): stored in the documents directory only, never in the code repository
if ($action == 'upload_manual' || $action == 'delete_manual') {
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    // Guide of the PWA or of the backend (menu Equipment > Anleitung)
    $isBackendManual = (GETPOST('which', 'aZ09') === 'backend');
    $manualFile = $isBackendManual ? eqmBackendManualFile() : eqmManualFile();

    if ($action == 'delete_manual') {
        if (is_file($manualFile) && dol_delete_file($manualFile, 0, 0, 0, null, false, 0)) {
            setEventMessages($langs->trans("PwaManualDeleted"), null, 'mesgs');
        }
    } else {
        $up = isset($_FILES['manual_file']) ? $_FILES['manual_file'] : null;
        if (!$up || $up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) {
            setEventMessages($langs->trans("PwaManualUploadError"), null, 'errors');
        } elseif (file_get_contents($up['tmp_name'], false, null, 0, 5) !== '%PDF-') {
            setEventMessages($langs->trans("PwaManualNotPdf"), null, 'errors');
        } else {
            dol_mkdir(dirname($manualFile));
            $res = dol_move_uploaded_file($up['tmp_name'], $manualFile, 1, 0, $up['error']);
            if (is_numeric($res) && $res > 0) {
                setEventMessages($langs->trans("PwaManualSaved"), null, 'mesgs');
            } else {
                setEventMessages($langs->trans("PwaManualUploadError").(is_string($res) ? ' ('.$langs->trans($res).')' : ''), null, 'errors');
            }
        }
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Save or reset the PWA dark mode color
if ($action == 'save_brand_color_dark') {
    $darkColor = GETPOSTISSET('reset_btn') ? '' : GETPOST('brand_color_dark', 'alpha');

    if (!empty($darkColor) && !preg_match('/^#[0-9a-fA-F]{6}$/', $darkColor)) {
        setEventMessages($langs->trans("ErrorBrandColorFormat"), null, 'errors');
    } else {
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_BRAND_COLOR_DARK', $darkColor, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Save or reset PDF-only color override (takes priority over the shared brand color, for PDF only)
if ($action == 'save_pdf_color') {
    $pdfColor = GETPOSTISSET('reset_btn') ? '' : GETPOST('pdf_color', 'alpha');

    if (!empty($pdfColor) && !preg_match('/^#[0-9a-fA-F]{6}$/', $pdfColor)) {
        setEventMessages($langs->trans("ErrorBrandColorFormat"), null, 'errors');
    } else {
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_PDF_COLOR', $pdfColor, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Bank account printed below the footer of the PDFs (0 = none)
if ($action == 'save_footer_bank') {
    dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
    $bankId = GETPOSTISSET('reset_btn') ? 0 : GETPOSTINT('footer_bank');
    if ($bankId > 0) {
        dolibarr_set_const($db, EqmPdfFooter::BANK_CONST, $bankId, 'chaine', 0, '', $conf->entity);
    } else {
        dolibarr_del_const($db, EqmPdfFooter::BANK_CONST, $conf->entity);
    }
    // GiroCode next to the bank account of invoices (pdf_sponge_black::EPC_QR_CONST)
    if (!GETPOSTISSET('reset_btn') && GETPOSTINT('invoice_epc_qr')) {
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_PDF_EPC_QR', 1, 'chaine', 0, '', $conf->entity);
    } else {
        dolibarr_del_const($db, 'EQUIPMENTMANAGER_PDF_EPC_QR', $conf->entity);
    }
    setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Save or reset the text of the completion notice (Fertigstellungsmitteilung)
if ($action == 'save_completion_notice_text') {
    dol_include_once('/equipmentmanager/class/pdf_completionnotice.class.php');
    $text = GETPOSTISSET('reset_btn') ? '' : trim(str_replace("\r", '', GETPOST('completion_notice_text', 'nohtml')));
    // The default text is kept as default: storing it unchanged would freeze it
    if ($text === pdf_completionnotice::DEFAULT_TEXT) {
        $text = '';
    }
    dolibarr_set_const($db, pdf_completionnotice::TEXT_CONST, $text, 'chaine', 0, '', $conf->entity);
    setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

// Register PDF template
if ($action == 'register_template') {
    // Delete existing entries (both with and without pdf_ prefix, both types)
    $sql = "DELETE FROM ".MAIN_DB_PREFIX."document_model WHERE nom IN ('pdf_equipmentmanager', 'equipmentmanager') AND type IN ('fichinter', 'ficheinter') AND entity = ".$conf->entity;
    $db->query($sql);

    // Insert new entry (without pdf_ prefix - this is what Dolibarr expects)
    $sql = "INSERT INTO ".MAIN_DB_PREFIX."document_model (nom, type, entity, libelle, description)";
    $sql .= " VALUES ('equipmentmanager', 'ficheinter', ".$conf->entity.", 'Equipment Manager', '')";
    $result = $db->query($sql);

    if ($result) {
        setEventMessages($langs->trans("PDFTemplateRegistered"), null, 'mesgs');
    } else {
        setEventMessages($langs->trans("Error").': '.$db->lasterror(), null, 'errors');
    }

    header("Location: ".$_SERVER["PHP_SELF"]);
    exit;
}

/*
 * View
 */

llxHeader('', $langs->trans('PdfAndDesign'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans('EquipmentManagerSetup'), $linkback, 'title_setup');

print dol_get_fiche_head(equipmentmanagerAdminPrepareHead(), 'pdf', '', -1);

// Get list of available PDF models from database
$def = array();
$sql = "SELECT nom FROM ".MAIN_DB_PREFIX."document_model";
$sql .= " WHERE type = 'ficheinter'";
$sql .= " AND entity = ".$conf->entity;
$resql = $db->query($sql);
if ($resql) {
    $num = $db->num_rows($resql);
    $i = 0;
    while ($i < $num) {
        $obj = $db->fetch_object($resql);
        array_push($def, $obj->nom);
        $i++;
    }
}

// Check if our template is registered (check both with and without pdf_ prefix)
$template_registered = in_array('equipmentmanager', $def) || in_array('pdf_equipmentmanager', $def);

// Check if it's set as default
$current_default = !empty($conf->global->FICHEINTER_ADDON_PDF) ? $conf->global->FICHEINTER_ADDON_PDF : '';
$is_default = ($current_default == 'equipmentmanager' || $current_default == 'pdf_equipmentmanager');

// Show status based on registration AND default setting
$show_warning = !$template_registered || !$is_default;

// Always show registration status
print '<div class="'.($show_warning ? 'warning' : 'info').'">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td colspan="2">'.$langs->trans("PDFTemplateRegistration").'</td>';
print "</tr>\n";
print '<tr class="oddeven">';
print '<td>';

if ($template_registered) {
    print '<span class="ok">✓ '.$langs->trans("PDFTemplateRegistered").'</span><br>';

    if ($is_default) {
        print '<span class="ok">✓ '.$langs->trans("TemplateSetAsDefault").'</span><br>';
        print '<span class="opacitymedium">'.$langs->trans("TemplateIsActiveAndReady").'</span>';
    } else {
        print '<span class="warning">⚠ '.$langs->trans("TemplateNotSetAsDefault").'</span><br>';
        print '<span class="opacitymedium"><strong>'.$langs->trans("PleaseSetAsDefaultInTableBelow").'</strong></span><br>';
        print '<span class="opacitymedium">'.$langs->trans("CurrentDefault").': <code>'.$current_default.'</code></span>';
    }
} else {
    print '<span class="warning">⚠ '.$langs->trans("PDFTemplateNotRegistered").'</span><br>';
    print '<span class="opacitymedium">'.$langs->trans("PDFTemplateClickToRegister").'</span>';
}


print '</td>';
print '<td class="right" style="vertical-align: top;">';
if (!$template_registered) {
    print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=register_template&token='.newToken().'">'.$langs->trans("RegisterPDFTemplate").'</a>';
} else {
    print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=register_template&token='.newToken().'">'.$langs->trans("ReregisterTemplate").'</a>';
}
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '<br>';

// Brand color (used for PWA primary color, and as PDF fallback if no PDF-specific color is set below)
print load_fiche_titre($langs->trans("BrandColor"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_brand_color">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("BrandColor").'</td>';
print '<td>';
$currentBrandColor = getDolGlobalString('EQUIPMENTMANAGER_BRAND_COLOR');
print '<input type="color" name="brand_color" value="'.dol_escape_htmltag($currentBrandColor ?: '#1a3f6e').'">';
print ' <span class="opacitymedium">'.$langs->trans("BrandColorHelp").'</span>';
print '</td>';
print '<td class="right nowraponall">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// PWA dark mode color (header background; accent is lightened automatically if needed)
print load_fiche_titre($langs->trans("BrandColorDark"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_brand_color_dark">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("BrandColorDark").'</td>';
print '<td>';
$currentBrandColorDark = getDolGlobalString('EQUIPMENTMANAGER_BRAND_COLOR_DARK');
print '<input type="color" name="brand_color_dark" value="'.dol_escape_htmltag($currentBrandColorDark ?: '#1e3a8a').'">';
print ' <span class="opacitymedium">'.$langs->trans("BrandColorDarkHelp").'</span>';
print '</td>';
print '<td class="right nowraponall">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// PWA app name (name below the home screen icon)
print load_fiche_titre($langs->trans("PwaAppName"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_pwa_app_name">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("PwaAppName").'</td>';
print '<td>';
print '<input type="text" name="pwa_app_name" maxlength="30" class="minwidth200" placeholder="Service" value="'.dol_escape_htmltag(getDolGlobalString('EQUIPMENTMANAGER_PWA_APP_NAME')).'">';
print ' <span class="opacitymedium">'.$langs->trans("PwaAppNameHelp").'</span>';
print '</td>';
print '<td class="right nowraponall">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// User guides (PDF): PWA (Settings > App & Version) and backend (menu Equipment > Anleitung).
// Both stay on this server only (documents directory), they are not part of the module.
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
print load_fiche_titre($langs->trans("ManualsTitle"), '', '');
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
$manuals = array(
    'pwa' => array(eqmManualFile(), 'PwaManual', 'PwaManualHelp', 'PwaManualDeleteConfirm'),
    'backend' => array(eqmBackendManualFile(), 'BackendManualSetup', 'BackendManualHelp', 'BackendManualDeleteConfirm'),
);
foreach ($manuals as $which => $m) {
    list($manualFile, $label, $help, $confirm) = $m;
    print '<tr class="oddeven">';
    print '<td>'.$langs->trans($label).'</td>';
    print '<td>';
    print '<form id="manual_'.$which.'" method="POST" action="'.$_SERVER["PHP_SELF"].'" enctype="multipart/form-data">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="upload_manual">';
    print '<input type="hidden" name="which" value="'.$which.'">';
    if (is_file($manualFile)) {
        print '<span class="fa fa-file-pdf paddingright"></span>'.$langs->trans("PwaManualCurrent", dol_print_size(filesize($manualFile)), dol_print_date(filemtime($manualFile), 'dayhour')).'<br>';
    } else {
        print '<span class="opacitymedium">'.$langs->trans("PwaManualNone").'</span><br>';
    }
    print '<input type="file" name="manual_file" accept="application/pdf,.pdf" required>';
    print ' <span class="opacitymedium">'.$langs->trans($help).'</span>';
    print '</form>';
    print '</td>';
    print '<td class="right nowraponall">';
    if (is_file($manualFile)) {
        print '<a class="button button-cancel" style="margin-right:5px;" href="'.$_SERVER["PHP_SELF"].'?action=delete_manual&which='.$which.'&token='.newToken().'" onclick="return confirm(\''.dol_escape_js($langs->transnoentities($confirm)).'\');">'.$langs->trans("Delete").'</a>';
    }
    print '<input type="submit" form="manual_'.$which.'" class="button button-save" value="'.$langs->trans("Upload").'">';
    print '</td>';
    print '</tr>';
}
print '</table>';
print '</div>';
print '<br>';

// PDF-only color override (optional - leave empty to use the brand color above for PDF too)
print load_fiche_titre($langs->trans("PdfColor"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_pdf_color">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("PdfColor").'</td>';
print '<td>';
$currentPdfColor = getDolGlobalString('EQUIPMENTMANAGER_PDF_COLOR');
print '<input type="color" name="pdf_color" value="'.dol_escape_htmltag($currentPdfColor ?: ($currentBrandColor ?: '#00003c')).'">';
print ' <span class="opacitymedium">'.$langs->trans("PdfColorHelp").'</span>';
print '</td>';
print '<td class="right nowraponall">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// Bank account below the footer of the PDFs
dol_include_once('/equipmentmanager/class/pdf_emfooter.class.php');
print load_fiche_titre($langs->trans("PdfFooterBankLabel"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_footer_bank">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("PdfFooterBank").'</td>';
print '<td>';
print $form->select_comptes(getDolGlobalInt(EqmPdfFooter::BANK_CONST), 'footer_bank', 0, '', 1, '', 0, 'minwidth200', 1);
print '<br><span class="opacitymedium">'.$langs->trans("PdfFooterBankHelp").'</span>';
$bankLinePreview = EqmPdfFooter::bankLine($langs);
if ($bankLinePreview !== '') {
    print '<br><span class="small">'.dol_escape_htmltag($bankLinePreview).'</span>';
}
print '</td>';
print '<td class="right nowraponall" rowspan="2">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>'.$langs->trans("PdfInvoiceEpcQr").'</td>';
print '<td>'.$form->selectyesno('invoice_epc_qr', getDolGlobalInt('EQUIPMENTMANAGER_PDF_EPC_QR'), 1);
print '<br><span class="opacitymedium">'.$langs->trans("PdfInvoiceEpcQrHelp").'</span></td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// Completion notice text (letter to the client when nobody on site may accept the work)
dol_include_once('/equipmentmanager/class/pdf_completionnotice.class.php');
$completionNoticeText = getDolGlobalString(pdf_completionnotice::TEXT_CONST);
print load_fiche_titre($langs->trans("CompletionNoticeText"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save_completion_notice_text">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven">';
print '<td>';
print '<textarea name="completion_notice_text" rows="9" class="quatrevingtpercent">'.dol_escape_htmltag($completionNoticeText !== '' ? $completionNoticeText : pdf_completionnotice::DEFAULT_TEXT, 0, 1).'</textarea>';
print '<br><span class="opacitymedium">'.$langs->trans("CompletionNoticeTextHelp").'</span>';
print '</td>';
print '<td class="right nowraponall" style="vertical-align: top;">';
print '<input type="submit" name="reset_btn" value="'.$langs->trans("ResetToDefault").'" class="button button-cancel" formnovalidate style="margin-right:5px;">';
print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';
print '<br>';

// PDF Template table
print load_fiche_titre($langs->trans("PdfTemplates"), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="setmodel">';

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Name").'</td>';
print '<td>'.$langs->trans("Description").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '<td class="center">'.$langs->trans("Default").'</td>';
print '<td class="center">'.$langs->trans("ShortInfo").'</td>';
print '<td class="center">'.$langs->trans("Preview").'</td>';
print "</tr>\n";

// Include PDF module
clearstatcache();
$dir = dol_buildpath('/equipmentmanager/core/modules/fichinter/doc', 0);

if (is_dir($dir)) {
    $handle = opendir($dir);
    if (is_resource($handle)) {

        $var = false;
        $modules_found = 0;
        $modules_loaded = 0;
        $errors = array();

        while (($file = readdir($handle)) !== false) {
            if (preg_match('/^(pdf_.*|equipmentmanager)\.modules\.php$/i', $file, $reg)) {
                $modules_found++;
                $name = $reg[1];
                $classname = $name;

                try {
                    dol_include_once('/equipmentmanager/core/modules/fichinter/modules_fichinter.php');
                    require_once $dir.'/'.$file;

                    if (!class_exists($classname)) {
                        throw new Exception("Class $classname not found in file");
                    }

                    $module = new $classname($db);
                    $modules_loaded++;

                    $var = !$var;

                    print '<tr class="oddeven">';
                    print '<td width="100">';
                    print $module->name;
                    print "</td><td>\n";
                    print $module->description;
                    print '</td>';

                    // Active
                    if (in_array($name, $def)) {
                        print '<td class="center">'."\n";
                        print img_picto($langs->trans("Enabled"), 'switch_on');
                        print '</td>';
                    } else {
                        print '<td class="center">'."\n";
                        print img_picto($langs->trans("Disabled"), 'switch_off');
                        print '</td>';
                    }

                    // Default
                    print '<td class="center">';
                    $current_model = !empty($conf->global->FICHEINTER_ADDON_PDF) ? $conf->global->FICHEINTER_ADDON_PDF : '';
                    if ($current_model == $name) {
                        print '<span class="badge badge-status4 badge-status">'.img_picto($langs->trans("Default"), 'on').' '.$langs->trans("Default").'</span>';
                    } else {
                        // Highlight our equipment manager template
                        $is_our_template = ($name == 'pdf_equipmentmanager' || $name == 'equipmentmanager');
                        $link_text = $is_our_template ? '<strong>'.$langs->trans("SetAsDefault").'</strong>' : $langs->trans("SetAsDefault");
                        print '<a class="'.($is_our_template ? 'butAction' : 'button').'" href="'.$_SERVER["PHP_SELF"].'?action=setmodel&token='.newToken().'&value='.urlencode($name).'">'.$link_text.'</a>';
                    }
                    print '</td>';

                    // Info
                    $htmltooltip = ''.$langs->trans("Name").': '.$module->name;
                    $htmltooltip .= '<br>'.$langs->trans("Type").': '.($module->type ? $module->type : $langs->trans("Unknown"));
                    if (isset($module->page_largeur) && isset($module->page_hauteur)) {
                        $htmltooltip .= '<br>'.$langs->trans("Width").'/'.$langs->trans("Height").': '.$module->page_largeur.'/'.$module->page_hauteur;
                    }
                    $htmltooltip .= '<br><br><u>'.$langs->trans("FeaturesSupported").':</u>';
                    $htmltooltip .= '<br>'.$langs->trans("Logo").': '.yn($module->option_logo, 1, 1);
                    $htmltooltip .= '<br>'.$langs->trans("MultiLanguage").': '.yn($module->option_multilang, 1, 1);

                    print '<td class="center">';
                    print $form->textwithpicto('', $htmltooltip, 1, 0);
                    print '</td>';

                    // Preview
                    print '<td class="center">';
                    if ($module->type == 'pdf') {
                        print '<a href="'.$_SERVER["PHP_SELF"].'?action=specimen&module='.$name.'&token='.newToken().'">'.img_object($langs->trans("Preview"), 'bill').'</a>';
                    } else {
                        print img_object($langs->trans("PreviewNotAvailable"), 'generic');
                    }
                    print '</td>';

                    print "</tr>\n";

                } catch (Exception $e) {
                    $errors[] = $name.': '.$e->getMessage();
                    dol_syslog('EquipmentManager PDF module error: '.$e->getMessage(), LOG_ERR);
                } catch (Error $e) {
                    $errors[] = $name.': '.$e->getMessage();
                    dol_syslog('EquipmentManager PDF module fatal error: '.$e->getMessage(), LOG_ERR);
                }
            }
        }
        closedir($handle);
    }
}

print '</table>';
print '</div>';

print '</form>';

print dol_get_fiche_end();

llxFooter();
