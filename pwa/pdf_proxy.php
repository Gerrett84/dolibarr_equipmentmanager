<?php
/**
 * PWA PDF/Document Proxy
 * Serves files from Dolibarr's document root with PWA token authentication.
 * Replaces direct document.php links for the PWA.
 */

define('NOLOGIN', '1');

$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
if (!$res && file_exists("../../../../main.inc.php")) $res = @include "../../../../main.inc.php";
if (!$res && file_exists("../../../main.inc.php"))    $res = @include "../../../main.inc.php";
if (!$res) { http_response_code(503); exit('Environment not found'); }

// Authenticate via PWA token (query param or header)
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
$viewUser = eqmResolveViewRequestUser($db);
if ($viewUser !== null) {
    $user = $viewUser;
}
if ($viewUser === null) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

// Validate and resolve file path — only allow files inside DOL_DATA_ROOT
// Use $_GET directly; security is handled by realpath + DOL_DATA_ROOT prefix check below
$file = isset($_GET['file']) ? $_GET['file'] : '';
if (empty($file)) { http_response_code(400); exit('Missing file parameter'); }

// Map modulepart to its subdirectory under DOL_DATA_ROOT
$modulepart = isset($_GET['modulepart']) ? preg_replace('/[^a-z0-9_]/', '', strtolower($_GET['modulepart'])) : '';
$moduleDirMap = [
    'fichinter'     => 'ficheinter',
    'ficheinter'    => 'ficheinter',
    'equipmentmanager' => 'equipmentmanager',
];
// Default to ficheinter — all documents served by this proxy are from ficheinter
$moduleSubdir = isset($moduleDirMap[$modulepart]) ? $moduleDirMap[$modulepart] : 'ficheinter';

$realDataRoot = realpath(DOL_DATA_ROOT);
$basePath  = $realDataRoot . '/' . $moduleSubdir;
$fullPath  = realpath($basePath . '/' . ltrim($file, '/'));

// The resolved file must live inside the module's own directory (not merely somewhere in
// DOL_DATA_ROOT), otherwise "../mycompany/..." style paths would escape it
if ($fullPath === false || strpos($fullPath, $realDataRoot . '/' . $moduleSubdir . '/') !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found');
}

// Per-order authorization: technician accounts may only open documents of their own orders
// and of the history of the same Objektadresse
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
if ($moduleSubdir === 'ficheinter') {
    $relative = ltrim(substr($fullPath, strlen($basePath)), '/');
    $refDir = explode('/', $relative)[0];
    $sqlRef = "SELECT rowid FROM " . MAIN_DB_PREFIX . "fichinter WHERE ref = '" . $db->escape($refDir) . "'";
    $resRef = $db->query($sqlRef);
    $objRef = $resRef ? $db->fetch_object($resRef) : null;
    if ($objRef) {
        $allowed = eqmUserMayViewIntervention($db, $user, (int) $objRef->rowid);
    } else {
        // Not an order folder (e.g. leftovers): only users with the regular backend right
        $allowed = !empty($user->admin) || $user->hasRight('ficheinter', 'lire');
    }
    if (!$allowed) { http_response_code(403); exit('Access denied'); }
} elseif (empty($user->admin)) {
    // Signatures of technicians, internal files: nothing the app loads from here
    http_response_code(403);
    exit('Access denied');
}

$attachment = (GETPOST('attachment', 'int') == 1);
$ext  = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mime = [
    'pdf'  => 'application/pdf',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'heic' => 'image/heic',
    'mp4'  => 'video/mp4',
    'mov'  => 'video/quicktime',
    'm4v'  => 'video/x-m4v',
][$ext] ?? 'application/octet-stream';

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($attachment ? 'attachment' : 'inline') . '; filename="' . basename($fullPath) . '"');
header('Cache-Control: private, max-age=300');
header('Accept-Ranges: bytes');

// Byte ranges: Safari only plays videos when the server answers range requests
$size  = filesize($fullPath);
$start = 0;
$end   = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') {
        $start = max(0, $size - (int) $m[2]); // last N bytes
    } else {
        $start = (int) $m[1];
        if ($m[2] !== '') {
            $end = min((int) $m[2], $size - 1);
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
header('Content-Length: ' . ($end - $start + 1));

$fp = fopen($fullPath, 'rb');
fseek($fp, $start);
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($fp)) {
    $chunk = fread($fp, (int) min(131072, $remaining));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($fp);
exit;
