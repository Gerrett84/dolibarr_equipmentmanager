<?php
/**
 * Completion notice preview for the PWA (PDF built by class/pdf_completionnotice.class.php).
 * Shows the notice as it will be written on release; nothing is stored here, so it also
 * works for orders that are not released yet.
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
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
dol_include_once('/equipmentmanager/class/pdf_completionnotice.class.php');

// Authenticate: session or PWA view ticket (query param for iframe/tab contexts)
if (!$user->id) {
    $tokenUser = eqmResolveViewRequestUser($db);
    if ($tokenUser !== null) {
        $user = $tokenUser;
    }
}
if (!$user->id) {
    http_response_code(401);
    die('Not authenticated');
}

$id = GETPOST('id', 'int');
if (!$id) {
    http_response_code(400);
    die('Missing intervention ID');
}

$fichinter = new Fichinter($db);
if ($fichinter->fetch($id) <= 0) {
    http_response_code(404);
    die('Intervention not found');
}
if (!eqmUserMayViewIntervention($db, $user, (int) $fichinter->id)) {
    http_response_code(403);
    die('Access denied');
}
$fichinter->fetch_thirdparty();

$generator = new pdf_completionnotice($db);
$pdfContent = $generator->render($fichinter, $langs);
if ($pdfContent === '') {
    http_response_code(400);
    die('Keine Anlage mit Fertigstellungsmitteilung');
}

$pdfFilename = pdf_completionnotice::FILE_PREFIX.dol_sanitizeFileName($fichinter->ref).'.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="'.$pdfFilename.'"');
header('Content-Length: '.strlen($pdfContent));
header('Cache-Control: no-store');
echo $pdfContent;
