<?php
/**
 * Acceptance protocol preview for the PWA (PDF built by class/pdf_acceptanceprotocol.class.php).
 * Without equipment_id the protocol of all equipment is stored in the documents directory;
 * with equipment_id only that equipment is shown and nothing is stored.
 */

define('NOLOGIN', '1');

// Load Dolibarr environment
$res = 0;
if (!$res && file_exists("../../../main.inc.php")) {
    $res = include "../../../main.inc.php";
}
if (!$res && file_exists("../../../../main.inc.php")) {
    $res = include "../../../../main.inc.php";
}
if (!$res) {
    die("Dolibarr environment not found");
}

require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once dol_buildpath('/equipmentmanager/class/equipment.class.php', 0);
require_once dol_buildpath('/equipmentmanager/class/interventiondetail.class.php', 0);

// Authenticate: session or PWA token (query param for iframe/tab contexts)
if (!$user->id) {
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $tokenUser = eqmResolveViewRequestUser($db);
    if ($tokenUser !== null) {
        $user = $tokenUser;
    }
}
if (!$user->id) {
    http_response_code(401);
    die('Not authenticated');
}

// Get intervention ID and optional equipment filter
$id = GETPOST('id', 'int');
if (!$id) {
    http_response_code(400);
    die('Missing intervention ID');
}
$equipment_id = GETPOST('equipment_id', 'int'); // 0 = show all

// Load intervention
$fichinter = new Fichinter($db);
$result = $fichinter->fetch($id);
if ($result <= 0) {
    http_response_code(404);
    die('Intervention not found');
}

// Check permission
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
if (!eqmUserMayViewIntervention($db, $user, (int) $fichinter->id)) {
    http_response_code(403);
    die('Access denied');
}

// Fetch related data
$fichinter->fetch_thirdparty();

// Same letterhead as the completion notice (class/pdf_emletter.class.php)
dol_include_once('/equipmentmanager/class/pdf_acceptanceprotocol.class.php');
dol_include_once('/core/lib/files.lib.php');
$outputlangs = $langs;
$generator = new pdf_acceptanceprotocol($db);
$pdfFilename = pdf_acceptanceprotocol::FILE_PREFIX.dol_sanitizeFileName($fichinter->ref).'.pdf';

if ($equipment_id > 0) {
    // Preview of one equipment: shown only, the stored protocol keeps all equipment
    $pdfContent = $generator->render($fichinter, $user, $outputlangs, $equipment_id);
} else {
    $pdfPath = $generator->write_file($fichinter, $user, $outputlangs);
    $pdfContent = $pdfPath ? file_get_contents($pdfPath) : '';
    if ($pdfPath) {
        // Index the file in Dolibarr
        addFileIntoDatabaseIndex(dirname($pdfPath), basename($pdfPath), '', 'generated', 0);
    } elseif ($pdfPath === false) {
        http_response_code(500);
        die('Abnahmeprotokoll konnte nicht gespeichert werden');
    }
}

if ($pdfContent === '' || $pdfContent === false) {
    http_response_code(400);
    die('Keine Service-Anlagen gefunden');
}

// Output PDF to browser
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="'.$pdfFilename.'"');
header('Content-Length: '.strlen($pdfContent));
echo $pdfContent;
