<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * User guide for the office (backend), menu Equipment > Anleitung. The PDF is uploaded in the
 * module setup (PDF) and stays on this server only (documents directory), like the PWA guide.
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

dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');

$langs->loadLangs(array("equipmentmanager@equipmentmanager"));

if (!$user->admin && !$user->hasRight('ficheinter', 'lire') && !$user->hasRight('equipmentmanager', 'equipment', 'read')) {
    accessforbidden();
}

$file = eqmBackendManualFile();
if (is_file($file)) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="EM-Backend-Anleitung.pdf"');
    header('Content-Length: '.filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

llxHeader('', $langs->trans("BackendManual"));
print load_fiche_titre($langs->trans("BackendManual"), '', 'fa-book');
print '<div class="opacitymedium">'.$langs->trans("BackendManualNone").'</div>';
if ($user->admin) {
    print '<br><a class="butAction" href="'.dol_buildpath('/equipmentmanager/admin/pdf.php', 1).'">'.$langs->trans("BackendManualUploadHere").'</a>';
}
llxFooter();
$db->close();
