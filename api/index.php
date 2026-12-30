<?php
/**
 * Equipment Manager PWA API
 * REST-like endpoints for offline sync
 */

// Disable CSRF check and login redirect for API endpoints
if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
if (!defined('NOCSRFCHECK')) define('NOCSRFCHECK', '1');
// NOLOGIN prevents main.inc.php from rendering the login page when no session exists.
// Without this, PWA token authentication never runs because Dolibarr redirects first.
if (!defined('NOLOGIN')) define('NOLOGIN', '1');

// Prevent direct browser access without proper headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Token, X-PWA-Token');

// Handle preflight before loading Dolibarr (no environment needed)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    $preflightOrigin = (isset($_SERVER['HTTPS']) ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'];
    header('Access-Control-Allow-Origin: '.$preflightOrigin);
    http_response_code(200);
    exit;
}

// Load Dolibarr environment (NOLOGIN prevents login redirect)
$res = 0;
if (!$res && file_exists("../../../main.inc.php")) {
    $res = include "../../../main.inc.php";
}
if (!$res && file_exists("../../../../main.inc.php")) {
    $res = include "../../../../main.inc.php";
}
if (!$res) {
    http_response_code(500);
    echo json_encode(['error' => 'Dolibarr environment not found']);
    exit;
}

// Set CORS origin now that Dolibarr is loaded and getDolGlobalString is available
$allowedOrigin = getDolGlobalString('MAIN_URL_ROOT');
if (empty($allowedOrigin)) {
    $allowedOrigin = (isset($_SERVER['HTTPS']) ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'];
}
header('Access-Control-Allow-Origin: '.$allowedOrigin);
header('Vary: Origin');

require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/signature.lib.php';
dol_include_once('/equipmentmanager/class/equipment.class.php');
dol_include_once('/equipmentmanager/class/interventiondetail.class.php');
dol_include_once('/equipmentmanager/class/interventionmaterial.class.php');
dol_include_once('/equipmentmanager/class/checklisttemplate.class.php');
dol_include_once('/equipmentmanager/class/checklistresult.class.php');
dol_include_once('/equipmentmanager/class/defectmaterial.class.php');

// Full PWA reset/logout must work even when the session or token is already invalid,
// so it is handled before the authentication gate. It only affects the caller's own
// session and the single token the caller presents.
if (($_GET['route'] ?? '') === 'pwa-logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $presented = $_SERVER['HTTP_X_PWA_TOKEN'] ?? '';
    if (preg_match('/^[a-f0-9]{64}$/', $presented)) {
        $db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_pwa_token WHERE token = '".$db->escape(hash('sha256', $presented))."'");
    }

    $_SESSION = array();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    foreach (array_keys($_COOKIE) as $cookieName) {
        if (strpos($cookieName, 'DOLSESS') === 0) {
            setcookie($cookieName, '', time() - 42000, '/');
        }
    }

    echo json_encode(array('status' => 'ok'));
    exit;
}

// Check authentication - support both session and PWA token.
// With NOLOGIN, main.inc.php does NOT load the user from session automatically,
// so we must do it ourselves here.
$authenticated = false;

// First: try to load user from Dolibarr session (browser-based access)
if (!$authenticated && !empty($_SESSION['dol_login'])) {
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $entity = isset($_SESSION['dol_entity']) ? (int)$_SESSION['dol_entity'] : 1;
    $sessionUser = eqmSessionUser($db, $_SESSION['dol_login'], ($entity > 0 ? $entity : -1));
    if ($sessionUser !== null && $sessionUser->id > 0) {
        $sessionUser->getrights();
        $user = $sessionUser;
        $authenticated = true;
    }
}

// Second: try PWA token (standalone PWA without active browser session)
if (!$authenticated) {
    $pwaToken = $_SERVER['HTTP_X_PWA_TOKEN'] ?? '';
    if ($pwaToken) {
        $authenticated = validatePwaToken($pwaToken, $db, $user);
    }
}

// Third: short-lived view ticket (?t=) - only for photo files shown via <img src>, which
// cannot send the X-PWA-Token header. Access to the order is still checked in the handler.
if (!$authenticated && $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['t'])) {
    $ticketRoute = !empty($_GET['route']) ? (string) $_GET['route'] : trim((string) ($_SERVER['PATH_INFO'] ?? ''), '/');
    if (preg_match('#^(entry|defect)-photo/\d+/file/[^/]+$#', $ticketRoute)) {
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        $ticketUser = eqmResolveViewTicket($db, (string) $_GET['t']);
        if ($ticketUser !== null) {
            $user = $ticketUser;
            $authenticated = true;
        }
    }
}

if (!$authenticated) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

// Load language files for translations
$langs->loadLangs(array("main", "equipmentmanager@equipmentmanager"));

// Parse request
$method = $_SERVER['REQUEST_METHOD'];

// Support both PATH_INFO and query parameter routing
if (!empty($_GET['route'])) {
    // Query parameter routing: ?route=interventions
    $endpoint = $_GET['route'];
} elseif (!empty($_SERVER['PATH_INFO'])) {
    // PATH_INFO routing: /api/index.php/interventions
    $endpoint = trim($_SERVER['PATH_INFO'], '/');
} else {
    // URI-based routing: /api/interventions
    $uri = $_SERVER['REQUEST_URI'];
    $path = parse_url($uri, PHP_URL_PATH);

    // Remove base path to get endpoint
    $basePath = '/custom/equipmentmanager/api';
    $pos = strpos($path, $basePath);
    if ($pos !== false) {
        $endpoint = substr($path, $pos + strlen($basePath));
    } else {
        $endpoint = $path;
    }
    // Also remove index.php if present
    $endpoint = str_replace('/index.php', '', $endpoint);
    $endpoint = trim($endpoint, '/');
}

$parts = explode('/', $endpoint);

// "Change password at next login": Dolibarr enforces this in main.inc.php only for logged-in
// pages, which the API skips (NOLOGIN). Until the password is changed, nothing else is served.
if (!empty($user->force_pass_change) && !in_array($parts[0] ?? '', array('ping', 'change-password', 'pwa-token'), true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Bitte zuerst das Passwort ändern', 'password_change_required' => true]);
    exit;
}

// Mandatory 2FA: after the grace period only the setup is served
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
$twoFactor = eqmTwoFactorState($db, $user->id);
if (!empty($twoFactor['overdue']) && !in_array($parts[0] ?? '', array('ping', 'change-password', 'pwa-token', 'totp2fa'), true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Bitte zuerst 2FA einrichten', 'totp2fa_required' => true]);
    exit;
}

// The API never writes to the session after authentication. Release the session lock
// now: otherwise a long request (release/signature of a large order) blocks every other
// request of the same browser - the app's ping then times out and shows "Offline".
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Columns added after activation (no module restart): before any query reads them
InterventionDetail::ensureSchema($db);

// Get JSON body for POST/PUT
$input = json_decode(file_get_contents('php://input'), true);

try {
    // Route requests
    switch ($parts[0] ?? 'index') {
        case 'index':
        case '':
            echo json_encode([
                'status' => 'ok',
                'version' => '1.0',
                'user' => $user->login,
                'endpoints' => [
                    'GET /interventions' => 'List user interventions',
                    'GET /intervention/{id}' => 'Get intervention details',
                    'GET /intervention/{id}/equipment' => 'Get equipment for intervention',
                    'GET /detail/{intervention_id}/{equipment_id}' => 'Get service report',
                    'POST /detail/{intervention_id}/{equipment_id}' => 'Save service report',
                    'POST /sync' => 'Batch sync offline changes',
                    'POST /signature/{intervention_id}' => 'Upload signature'
                ]
            ]);
            break;

        case 'ping':
            dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
            echo json_encode(['status' => 'ok', 'password_change_required' => !empty($user->force_pass_change), 'totp2fa' => eqmTwoFactorState($db, $user->id), 'capabilities' => ['maintenance' => eqmUserCanSeeMaintenance($user), 'prices' => !empty($user->admin), 'backend' => !empty($user->admin), 'mail' => !eqmUserIsTechnicianOnly($user)]]);
            break;

        case 'interventions':
            handleInterventions($method, $parts, $input);
            break;

        case 'intervention':
            handleIntervention($method, $parts, $input);
            break;

        case 'detail':
            handleDetail($method, $parts, $input);
            break;

        case 'sync':
            handleSync($method, $input);
            break;

        case 'signature':
            handleSignature($method, $parts, $input);
            break;

        case 'material':
            handleMaterial($method, $parts, $input);
            break;

        case 'products':
            handleProducts($method, $parts, $input);
            break;

        case 'available-equipment':
            handleAvailableEquipment($method, $parts, $input);
            break;

        case 'new-equipment':
            handleNewEquipment($method, $parts, $input);
            break;

        case 'followup-order':
            handleFollowUpOrder($method, $parts, $input);
            break;

        case 'link-equipment':
            handleLinkEquipment($method, $parts, $input);
            break;

        case 'pwa-token':
            handlePwaToken($method, $input);
            break;

        case 'view-ticket':
            // Short-lived ticket for opening PDFs/documents by URL (instead of the PWA token)
            dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
            echo json_encode(['status' => 'ok', 'ticket' => eqmCreateViewTicket($user->id, 300), 'expires_in' => 300]);
            break;

        case 'checklist':
            handleChecklist($method, $parts, $input);
            break;

        case 'defect-photo':
            handleDefectPhoto($method, $parts, $input);
            break;

        case 'entry-photo':
            handleEntryPhoto($method, $parts, $input);
            break;

        case 'defect-material':
            handleDefectMaterial($method, $parts, $input);
            break;

        case 'equipment':
            handleEquipment($method, $parts, $input);
            break;

        case 'maintenance-overview':
            handleMaintenanceOverview($method, $parts, $input);
            break;

        case 'schedule':
            handleSchedule($method, $parts, $input);
            break;

        case 'technician-signature':
            handleTechnicianSignature($method, $parts, $input);
            break;

        case 'calendar-subscription':
            handleCalendarSubscription($method, $parts, $input);
            break;

        case 'manual':
            handleManual($method, $parts);
            break;

        case 'change-password':
            handleChangePassword($method, $input);
            break;

        case 'totp2fa':
            handleTotp2fa($method, $input);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found: ' . $endpoint]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

/**
 * Check if the current user may access a given intervention.
 * Admins always pass. Others pass if they are the author or assigned as TECH contact.
 */
function userCanAccessIntervention($intervention_id) {
    global $db, $user;
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');

    // Read-only requests may also see history orders (same Objektadresse); writes need full access
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        return eqmUserCanReadIntervention($db, $user, (int)$intervention_id);
    }
    return eqmUserCanAccessIntervention($db, $user, (int)$intervention_id);
}

/**
 * Writing needs full access to the order and an order that is still a draft
 * (released, signed and closed orders are read-only).
 */
function eqmRequireWritable($intervention_id) {
    if (!userCanAccessIntervention($intervention_id)) denyAccess();
    if (!eqmOrderIsDraft($intervention_id)) {
        http_response_code(403);
        echo json_encode(['error' => 'Intervention ist freigegeben und kann nicht mehr bearbeitet werden']);
        exit;
    }
}

function eqmOrderIsDraft($intervention_id) {
    global $db;
    $res = $db->query("SELECT fk_statut FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int) $intervention_id);
    $row = $res ? $db->fetch_object($res) : null;
    return $row && (int) $row->fk_statut < 1;
}

/** Order of a work entry, 0 = no such entry */
function eqmEntryOrderId($entry_id) {
    global $db;
    $res = $db->query("SELECT fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail WHERE rowid = ".(int) $entry_id);
    $row = $res ? $db->fetch_object($res) : null;
    return $row ? (int) $row->fk_intervention : 0;
}

/** Is this data a picture? Uploads named "photo" must not carry anything else. */
function eqmIsImage($data) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    return in_array($finfo->buffer($data), array('image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif'), true);
}

/** Send a stored photo: pictures inline, anything else only as download */
function eqmSendPhoto($filepath) {
    $mime = mime_content_type($filepath);
    if (!in_array($mime, array('image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif'), true)) {
        $mime = 'application/octet-stream';
        header('Content-Disposition: attachment');
    }
    header('Content-Type: '.$mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($filepath));
    header('Cache-Control: private, max-age=3600');
    readfile($filepath);
    exit;
}

/** Send 403 and terminate. */
function denyAccess() {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit;
}

/**
 * GET /interventions - List interventions for current user
 */
function handleInterventions($method, $parts, $input) {
    global $db, $user;

    // Accept both GET and POST for read operations (Dolibarr may convert GET to POST)
    if ($method !== 'GET' && $method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Get interventions
    $sql = "SELECT f.rowid, f.ref, f.datec, f.dateo, f.datee, f.duree, f.fk_statut as status, f.tms, f.date_valid,";
    $sql .= " f.description, f.note_public, f.note_private, f.entity as fichinter_entity,";
    $sql .= " f.signed_status,";
    $sql .= " s.rowid as socid, s.nom as customer_name, s.address, s.zip, s.town,";
    $sql .= " (SELECT CASE WHEN EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il WHERE il.fk_intervention = f.rowid AND il.link_type = 'maintenance') THEN 'maintenance' WHEN EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il3 WHERE il3.fk_intervention = f.rowid AND il3.link_type = 'montage') THEN 'montage' ELSE 'service' END) as primary_type,";
    $sql .= " (SELECT CASE";
    $sql .= "   WHEN MIN(e.next_maintenance_date) IS NULL THEN 'none'";
    $sql .= "   WHEN MIN(e.next_maintenance_date) < CURDATE() THEN 'overdue'";
    $sql .= "   WHEN MIN(e.next_maintenance_date) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'soon'";
    $sql .= "   ELSE 'ok' END";
    $sql .= "  FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il2";
    $sql .= "  JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = il2.fk_equipment";
    $sql .= "  WHERE il2.fk_intervention = f.rowid AND il2.link_type = 'maintenance') as maintenance_status";
    $sql .= " FROM ".MAIN_DB_PREFIX."fichinter f";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = f.fk_soc";
    $sql .= " WHERE 1=1";

    // The PWA list only shows orders the user is assigned to ("Beteiligter am Serviceauftrag"),
    // for admins too - authoring orders in the backend does not put them in one's PWA
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $sql .= " AND ".eqmInterventionAccessSql($user, 'f');

    // Filter by status (draft=0, validated=1, closed=3)
    if (isset($_GET['status'])) {
        if ($_GET['status'] === 'all') {
            // Show all statuses
        } else {
            $sql .= " AND f.fk_statut = ".(int)$_GET['status'];
        }
    } else {
        // By default, show all non-closed interventions
        $sql .= " AND f.fk_statut IN (0, 1)";
    }

    // Filter by date
    if (isset($_GET['from'])) {
        $sql .= " AND f.dateo >= '".$db->escape($_GET['from'])."'";
    }

    // Open/released orders first so the limit can never cut them off, then newest first
    $sql .= " ORDER BY CASE WHEN f.fk_statut < 3 AND COALESCE(f.signed_status, 0) < 3 THEN 0 ELSE 1 END,";
    $sql .= " COALESCE(f.dateo, f.datec) DESC";
    $sql .= " LIMIT 200";

    $resql = $db->query($sql);

    if (!$resql) {
        http_response_code(500);
        dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        return;
    }

    $interventions = [];
    while ($obj = $db->fetch_object($resql)) {
        // Get object addresses for this intervention
        $objectAddresses = getInterventionObjectAddresses($obj->rowid);

        $interventions[] = [
            'id' => (int)$obj->rowid,
            'ref' => $obj->ref,
            'date_creation' => $obj->datec,
            'date_start' => $obj->dateo,
            'date_end' => $obj->datee,
            'duration' => (int)$obj->duree,
            'flat_rate' => eqmOrderIsFlatRate($db, $obj->rowid),
            'order_type' => eqmApiOrderType($obj->rowid),
            'may_followup' => eqmUserMayCreateFollowUp($user),
            'time_mode' => eqmPwaTimeMode(),
            'status' => (int)$obj->status,
            'signed_status' => eqmEffectiveSignedStatus($obj->status, $obj->signed_status),
            'date_signed' => eqmInterventionSignedDate($obj),
            'description' => $obj->description,
            'note_public' => $obj->note_public,
            'primary_type' => $obj->primary_type,
            'maintenance_status' => $obj->maintenance_status,
            'customer' => [
                'id' => (int)$obj->socid,
                'name' => $obj->customer_name,
                'address' => $obj->address,
                'zip' => $obj->zip,
                'town' => $obj->town
            ],
            'object_addresses' => $objectAddresses,
            // Client and on-site contact with phone numbers (EqmOrderContacts), {} if none
            'contacts' => getInterventionContacts($obj->rowid)
        ];
    }

    echo json_encode([
        'status' => 'ok',
        'count' => count($interventions),
        'interventions' => $interventions
    ]);
}

/**
 * GET /intervention/{id} - Get single intervention with equipment
 * GET /intervention/{id}/equipment - Get equipment list
 * GET /intervention/{id}/documents - Get documents list
 * POST /intervention/{id}/documents - Upload document
 * DELETE /intervention/{id}/documents/{filename} - Delete document
 */
function handleIntervention($method, $parts, $input) {
    global $db, $user, $langs, $conf;

    // Accept GET, POST, and DELETE (DELETE for document removal)
    if (!in_array($method, ['GET', 'POST', 'DELETE'])) {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed', 'method' => $method]);
        return;
    }

    $id = (int)($parts[1] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID required']);
        return;
    }

    // Get intervention
    $fichinter = new Fichinter($db);
    if ($fichinter->fetch($id) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Intervention not found']);
        return;
    }

    if (!userCanAccessIntervention($id)) denyAccess();

    // Technician accounts send no e-mails
    if (isset($parts[2]) && in_array($parts[2], ['email-info', 'send-email'], true)) {
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (eqmUserIsTechnicianOnly($user)) {
            http_response_code(403);
            echo json_encode(['error' => 'Kein E-Mail-Versand für Techniker']);
            return;
        }
    }

    // GET /intervention/{id}/email-info — suggested recipient + subject for send-email modal
    if (isset($parts[2]) && $parts[2] === 'email-info' && $method === 'GET') {
        $fichinter->fetch_thirdparty();

        // Try CUSTOMER contact with email first
        $recipientEmail = '';
        $recipientName  = '';
        $sqlCust  = "SELECT sp.email, sp.lastname, sp.firstname";
        $sqlCust .= " FROM " . MAIN_DB_PREFIX . "element_contact ec";
        $sqlCust .= " JOIN " . MAIN_DB_PREFIX . "c_type_contact tc ON tc.rowid = ec.fk_c_type_contact";
        $sqlCust .= " JOIN " . MAIN_DB_PREFIX . "socpeople sp ON sp.rowid = ec.fk_socpeople";
        $sqlCust .= " WHERE ec.element_id = " . (int)$id;
        $sqlCust .= " AND tc.code = 'CUSTOMER' AND tc.element = 'fichinter'";
        $sqlCust .= " AND sp.email != '' LIMIT 1";
        $resCust = $db->query($sqlCust);
        if ($resCust && $objCust = $db->fetch_object($resCust)) {
            $recipientEmail = $objCust->email;
            $recipientName  = trim($objCust->lastname . ' ' . $objCust->firstname);
        }
        // Fallback to thirdparty email
        if (!$recipientEmail && is_object($fichinter->thirdparty)) {
            $recipientEmail = $fichinter->thirdparty->email ?: '';
            $recipientName  = $fichinter->thirdparty->name ?: '';
        }

        // Load template + apply substitutions for subject preview
        require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
        $formmail = new FormMail($db);
        $template = $formmail->getEMailTemplate($db, 'fichinter_send', $user, $langs, 0, 1, '', -1);
        $subject = '';
        $body    = '';
        $rawBody = '';
        if (is_object($template) && $template->id > 0) {
            $subst = getCommonSubstitutionArray($langs, 0, null, $fichinter);
            complete_substitutions_array($subst, $langs, $fichinter);
            $subject = make_substitutions($template->topic, $subst);
            $rawBody = make_substitutions($template->content, $subst);
            // Strip HTML tags for plain-text display in the textarea
            // First: replace literal \n strings (Dolibarr stores them in templates) with real newlines
            $plainBody = str_replace('\\n', "\n", $rawBody);
            // Convert block-level HTML to newlines, then strip remaining tags
            $plainBody = str_replace(['<br>', '<br/>', '<br />', '</div>', '</p>'], "\n", $plainBody);
            // Remove &nbsp; before decode so it becomes empty instead of \u00A0
            $plainBody = str_replace('&nbsp;', '', $plainBody);
            $plainBody = html_entity_decode(strip_tags($plainBody), ENT_QUOTES, 'UTF-8');
            // Trim each line (also strip non-breaking space \u00A0), collapse consecutive blank lines
            $lines = array_map(function($l) { return trim($l, " \t\n\r\0\x0B\xc2\xa0"); }, explode("\n", $plainBody));
            $collapsed = [];
            $prevBlank = false;
            foreach ($lines as $line) {
                $isBlank = ($line === '');
                if ($isBlank && $prevBlank) continue;
                $collapsed[] = $line;
                $prevBlank = $isBlank;
            }
            $body = trim(implode("\n", $collapsed));
        }

        // Attachments: the report is always attached, everything else of "Dokumente" is selectable
        $candidates = getEmailAttachmentCandidates($fichinter);
        $documents = [];
        $attachments = []; // names only, for PWA versions before 6.3
        if ($candidates['report'] !== null) {
            $attachments[] = $candidates['report']['name'];
        }
        foreach ($candidates['documents'] as $doc) {
            $documents[] = ['name' => $doc['name'], 'size' => $doc['size'], 'checked' => $doc['checked']];
            if ($doc['checked']) {
                $attachments[] = $doc['name'];
            }
        }

        echo json_encode([
            'status'         => 'ok',
            'email'          => $recipientEmail,
            'recipient_name' => $recipientName,
            'subject'        => $subject,
            'body'           => $body,
            'body_html'      => isset($rawBody) ? $rawBody : '',
            'bcc'            => eqmDefaultBcc($user),
            'attachments'    => $attachments,
            'report'         => $candidates['report'] !== null ? $candidates['report']['name'] : null,
            'documents'      => $documents
        ]);
        return;
    }

    // POST /intervention/{id}/send-email — send service report email with PDF
    if (isset($parts[2]) && $parts[2] === 'send-email' && $method === 'POST') {
        $recipientEmail = trim($input['email'] ?? '');
        $customSubject  = trim($input['subject'] ?? '');
        $ccEmail        = trim($input['cc'] ?? '');
        $bccEmail       = trim($input['bcc'] ?? '');
        $customBody     = trim($input['body'] ?? '');

        if (!$recipientEmail) {
            http_response_code(400);
            echo json_encode(['error' => 'Email address required']);
            return;
        }
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email address']);
            return;
        }
        if ($ccEmail && !filter_var($ccEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid CC email address']);
            return;
        }
        if ($bccEmail && !filter_var($bccEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid BCC email address']);
            return;
        }

        $fichinter->fetch_thirdparty();

        // Build subject + body from template
        require_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
        $formmail = new FormMail($db);
        $template = $formmail->getEMailTemplate($db, 'fichinter_send', $user, $langs, 0, 1, '', -1);

        $subst = getCommonSubstitutionArray($langs, 0, null, $fichinter);
        complete_substitutions_array($subst, $langs, $fichinter);

        $subject = $customSubject ?: (is_object($template) && $template->id > 0
            ? make_substitutions($template->topic, $subst) : $fichinter->ref);
        if ($customBody) {
            // Client sent HTML body (from contenteditable) — use as-is
            $message = $customBody;
        } else {
            $message = is_object($template) && $template->id > 0
                ? make_substitutions($template->content, $subst) : '';
        }

        // Attachments: the report always; of the other documents the user's selection
        // (only files that exist in the order's folder), without a selection the preselected ones
        $candidates = getEmailAttachmentCandidates($fichinter);
        $allowedNames = (isset($input['attachments']) && is_array($input['attachments']))
            ? array_map('strval', $input['attachments']) : null;

        $attachPaths = [];
        $attachMimes = [];
        $attachNames = [];
        if ($candidates['report'] !== null) {
            $attachPaths[] = $candidates['report']['path'];
            $attachMimes[] = $candidates['report']['mime'];
            $attachNames[] = $candidates['report']['name'];
        }
        foreach ($candidates['documents'] as $doc) {
            $selected = ($allowedNames === null) ? $doc['checked'] : in_array($doc['name'], $allowedNames, true);
            if (!$selected) continue;
            $attachPaths[] = $doc['path'];
            $attachMimes[] = $doc['mime'];
            $attachNames[] = $doc['name'];
        }

        // From address
        $fromEmail = getDolGlobalString('MAIN_MAIL_EMAIL_FROM') ?: ($user->email ?: 'noreply@localhost');
        $fromName  = getDolGlobalString('MAIN_MAIL_EMAIL_FROM_NAME') ?: $user->getFullName($langs);
        $from      = $fromName ? '"' . $fromName . '" <' . $fromEmail . '>' : $fromEmail;

        // Drop BCC addresses that Dolibarr's global auto-copy already covers (would arrive twice)
        if ($bccEmail !== '') {
            $autoCopy = array_filter(preg_split('/[,;\s]+/', strtolower(getDolGlobalString('MAIN_MAIL_AUTOCOPY_TO'))));
            if (in_array(strtolower($bccEmail), $autoCopy, true)) $bccEmail = '';
        }

        // Guard against double sending (client timeout + retry): same mail within 2 minutes is not sent again
        $guardDir = DOL_DATA_ROOT . '/equipmentmanager/mail_guard';
        if (!is_dir($guardDir)) dol_mkdir($guardDir);
        $sortedAtt = $attachNames; sort($sortedAtt);
        $guardFile = $guardDir . '/' . sha1(implode('|', [(int)$id, strtolower($recipientEmail), strtolower($ccEmail), strtolower($bccEmail), $subject, implode(',', $sortedAtt)])) . '.lock';
        if (file_exists($guardFile) && (time() - filemtime($guardFile)) < 120) {
            echo json_encode([
                'status'    => 'ok',
                'message'   => 'E-Mail wurde bereits gesendet',
                'recipient' => $recipientEmail,
                'attached'  => !empty($attachPaths),
                'duplicate' => true
            ]);
            return;
        }
        @file_put_contents($guardFile, (string)time());
        foreach (glob($guardDir . '/*.lock') ?: [] as $oldLock) {
            if (time() - filemtime($oldLock) > 3600) @unlink($oldLock);
        }

        require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';
        $mailfile = new CMailFile(
            $subject,
            $recipientEmail,
            $from,
            $message,
            $attachPaths,
            $attachMimes,
            $attachNames,
            $ccEmail, $bccEmail, 0, 1
        );

        $result = $mailfile->sendfile();

        if ($result) {
            echo json_encode([
                'status'    => 'ok',
                'message'   => 'E-Mail gesendet',
                'recipient' => $recipientEmail,
                'attached'  => !empty($attachPaths)
            ]);
        } else {
            @unlink($guardFile); // failed: allow a retry
            http_response_code(500);
            echo json_encode(['error' => 'E-Mail konnte nicht gesendet werden', 'details' => $mailfile->error]);
        }
        return;
    }

    // If requesting equipment list
    if (isset($parts[2]) && $parts[2] === 'equipment') {
        $equipment = getInterventionEquipment($id);
        echo json_encode([
            'status' => 'ok',
            'intervention_id' => $id,
            'equipment' => $equipment
        ]);
        return;
    }

    // Release intervention for signature (NOT closing it)
    if (isset($parts[2]) && $parts[2] === 'release') {
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        // Large orders (100+ equipment) need well over PHP's default 30 s here:
        // report PDF plus one regenerated PDF per completed checklist
        @set_time_limit(300);

        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (eqmOrderTimesMissing($db, $id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Bitte zuerst die Arbeitszeiten eintragen (kein Pauschalauftrag)']);
            return;
        }

        // Use Dolibarr's setValid() method to properly validate the intervention
        // This generates the proper reference (FI...) and renames directories.
        // Already validated in the backend: just mark it released (no second validation).
        $fichinter->fetch_thirdparty();
        $result = ((int)$fichinter->statut >= 1) ? 1 : $fichinter->setValid($user);

        if ($result > 0) {
            // Also set signed_status = 1 (released for signature)
            $sql = "UPDATE ".MAIN_DB_PREFIX."fichinter SET signed_status = 1 WHERE rowid = ".(int)$id;
            $db->query($sql);

            // Refetch to get new reference
            $fichinter->fetch($id);

            // Generate PDF with new reference
            $pdfGenerated = generateInterventionPDF($fichinter, $user);

            // Regenerate all completed checklist PDFs with new intervention reference
            $checklistsRegenerated = regenerateChecklistPDFs($fichinter, $user, $langs);

            // Internal list of new equipment: now with the final reference
            dol_include_once('/equipmentmanager/lib/new_equipment.lib.php');
            eqmWriteNewEquipmentPdf($db, $id);

            echo json_encode([
                'status' => 'ok',
                'message' => 'Intervention released for signature',
                'ref' => $fichinter->ref,
                'signed_status' => 1,
                'intervention_status' => (int)$fichinter->statut,
                'pdf_generated' => $pdfGenerated,
                'checklists_regenerated' => $checklistsRegenerated
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'error' => 'Failed to validate intervention',
                'details' => $fichinter->error
            ]);
        }
        return;
    }

    // Unreleased intervention (allow editing again)
    if (isset($parts[2]) && $parts[2] === 'unreleased') {
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        // A signed or closed order can never be reopened from the PWA
        $resCur = $db->query("SELECT fk_statut, signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$id);
        $cur = $resCur ? $db->fetch_object($resCur) : null;
        if (!$cur || (int)$cur->signed_status >= 3 || (int)$cur->fk_statut >= 3) {
            http_response_code(409);
            echo json_encode(['error' => 'Signed or closed orders cannot be reopened', 'signed_status' => $cur ? (int)$cur->signed_status : null]);
            return;
        }

        // Back to draft via Dolibarr (fires FICHINTER_UNVALIDATE like the backend "Ändern"),
        // then clear the release flag
        if ((int)$cur->fk_statut >= 1) {
            $fichinter->setDraft($user);
        }
        $sql = "UPDATE ".MAIN_DB_PREFIX."fichinter SET signed_status = 0, fk_statut = 0 WHERE rowid = ".(int)$id;
        $resql = $db->query($sql);
        $affectedRows = $db->affected_rows($resql);

        // Verify the update by reading directly from database
        $sqlVerify = "SELECT signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$id;
        $resVerify = $db->query($sqlVerify);
        $actualSignedStatus = -1;
        if ($resVerify && $objVerify = $db->fetch_object($resVerify)) {
            $actualSignedStatus = (int)$objVerify->signed_status;
        }

        // Success if query worked AND (rows affected OR value is now correct)
        if ($resql && ($affectedRows > 0 || $actualSignedStatus == 0)) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Intervention reopened for editing',
                'signed_status' => $actualSignedStatus,
                'intervention_status' => 0,
                'affected_rows' => $affectedRows
            ]);
        } else {
            dol_syslog('API unreleased error: '.$db->lasterror(), LOG_ERR);
            http_response_code(500);
            echo json_encode(['error' => 'Failed to unreleased intervention']);
        }
        return;
    }

    // Get Online Sign URL for intervention
    if (isset($parts[2]) && $parts[2] === 'onlinesign-url') {
        // Use Dolibarr's official getOnlineSignatureUrl function from signature.lib.php
        // This ensures we generate the exact same URL and secure key as Dolibarr's UI
        $onlineSignUrl = getOnlineSignatureUrl(0, 'fichinter', $fichinter->ref, 1, $fichinter);

        // Get signed_status from database
        $sqlStatus = "SELECT signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$id;
        $resStatus = $db->query($sqlStatus);
        $signedStatus = 0;
        if ($resStatus && $objStatus = $db->fetch_object($resStatus)) {
            $signedStatus = (int)$objStatus->signed_status;
        }

        echo json_encode([
            'status' => 'ok',
            'intervention_id' => $id,
            'intervention_ref' => $fichinter->ref,
            'online_sign_url' => $onlineSignUrl,
            'signed_status' => $signedStatus
        ]);
        return;
    }

    // GET /intervention/{id}/history — previous interventions sharing the same
    // Objektadresse (via linked equipment's fk_address).
    if (isset($parts[2]) && $parts[2] === 'history' && $method === 'GET') {
        $history = [];
        $no_object_address = true;

        dol_include_once('/equipmentmanager/class/equipment.class.php');
        $currentAddressId = Equipment::getInterventionAddressId($db, $id);
        if ($currentAddressId > 0) {
            $no_object_address = false;

            $sqlHist  = "SELECT DISTINCT f.rowid, f.ref, f.dateo AS date_start, f.datee AS date_end,";
            $sqlHist .= " f.fk_statut AS status, f.description, f.signed_status,";
            // Technician = "Beteiligter am Serviceauftrag" (INTERVENING), not the author of the
            // order (orders are usually created in the office); same as the backend order list
            $techName = "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', ut.firstname, ut.lastname)), ''), ut.login)";
            $sqlHist .= " (SELECT GROUP_CONCAT(".$techName." ORDER BY ".$techName." SEPARATOR ', ')";
            $sqlHist .= " FROM ".MAIN_DB_PREFIX."element_contact ec";
            $sqlHist .= " JOIN ".MAIN_DB_PREFIX."c_type_contact tc ON tc.rowid = ec.fk_c_type_contact";
            $sqlHist .= " AND tc.element = 'fichinter' AND tc.source = 'internal' AND tc.code = 'INTERVENING'";
            $sqlHist .= " JOIN ".MAIN_DB_PREFIX."user ut ON ut.rowid = ec.fk_socpeople";
            $sqlHist .= " WHERE ec.element_id = f.rowid) AS tech_names";
            $sqlHist .= " FROM ".MAIN_DB_PREFIX."fichinter f";
            $sqlHist .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l2 ON l2.fk_intervention = f.rowid";
            $sqlHist .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e2 ON e2.rowid = l2.fk_equipment";
            $sqlHist .= " WHERE e2.fk_address = ".(int)$currentAddressId;
            $sqlHist .= " AND f.rowid != ".(int)$id;
            $sqlHist .= " ORDER BY COALESCE(f.dateo, f.tms) DESC LIMIT 50";
            $resHist = $db->query($sqlHist);
            while ($resHist && $row = $db->fetch_object($resHist)) {
                $history[] = [
                    'id'           => (int)$row->rowid,
                    'ref'          => $row->ref,
                    'date_start'   => $row->date_start,
                    'date_end'     => $row->date_end,
                    'status'       => (int)$row->status,
                    'signed_status' => (int)$row->signed_status,
                    'description'  => $row->description,
                    'technician'   => (string) $row->tech_names,
                ];
            }
        }

        $result = ['history' => $history];
        if ($no_object_address) {
            $result['no_object_address'] = true;
        }
        echo json_encode($result);
        return;
    }

    // Document operations - check method-specific routes first

    // Delete a specific document (must be before GET check)
    if (isset($parts[2]) && $parts[2] === 'documents' && isset($parts[3]) && $method === 'DELETE') {
        if (empty($user->admin)) eqmRequireWritable($id);
        $filename = urldecode($parts[3]);

        // Security: Only allow deleting files within the intervention's document directory
        $docDir = getFichinterDocDir() . '/' . dol_sanitizeFileName($fichinter->ref);

        // Check if it's a signature file (in signatures subdirectory)
        if (strpos($filename, 'signatures/') === 0) {
            // Allow signatures subdirectory but sanitize filename part
            $sigFilename = basename(substr($filename, 11)); // Remove 'signatures/' prefix
            $filepath = $docDir . '/signatures/' . $sigFilename;
        } else {
            $filepath = $docDir . '/' . basename($filename); // basename for security
        }

        // Check if file exists
        if (!file_exists($filepath)) {
            http_response_code(404);
            echo json_encode(['error' => 'File not found']);
            return;
        }

        // Delete the file
        if (@unlink($filepath)) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Document deleted',
                'filename' => $filename
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete file']);
        }
        return;
    }

    // Upload a document/photo
    if (isset($parts[2]) && $parts[2] === 'documents' && $method === 'POST') {
        $docDir = getFichinterDocDir() . '/' . dol_sanitizeFileName($fichinter->ref);

        // Ensure directory exists
        if (!is_dir($docDir)) {
            dol_mkdir($docDir);
        }

        // Check if POST data was truncated (happens when post_max_size is exceeded)
        if (empty($_FILES) && empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
            http_response_code(413);
            echo json_encode([
                'error' => 'Datei zu groß für Server (post_max_size: ' . ini_get('post_max_size') . ')',
                'php_limits' => [
                    'upload_max_filesize' => ini_get('upload_max_filesize'),
                    'post_max_size' => ini_get('post_max_size')
                ]
            ]);
            return;
        }

        // Check for file upload
        if (!empty($_FILES['file'])) {
            $uploadedFile = $_FILES['file'];

            // Validate file
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf', 'video/mp4', 'video/quicktime', 'video/x-m4v'];
            $maxSize = 2 * 1024 * 1024 * 1024; // 2GB

            if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
                // Provide specific error messages for PHP upload errors
                $uploadErrors = [
                    UPLOAD_ERR_INI_SIZE => 'Datei zu groß (PHP upload_max_filesize: ' . ini_get('upload_max_filesize') . ')',
                    UPLOAD_ERR_FORM_SIZE => 'Datei zu groß (Formular-Limit)',
                    UPLOAD_ERR_PARTIAL => 'Datei nur teilweise hochgeladen',
                    UPLOAD_ERR_NO_FILE => 'Keine Datei empfangen',
                    UPLOAD_ERR_NO_TMP_DIR => 'Temporärer Ordner fehlt',
                    UPLOAD_ERR_CANT_WRITE => 'Fehler beim Schreiben auf Festplatte',
                    UPLOAD_ERR_EXTENSION => 'Upload durch PHP-Erweiterung gestoppt'
                ];
                $errorMsg = isset($uploadErrors[$uploadedFile['error']])
                    ? $uploadErrors[$uploadedFile['error']]
                    : 'Upload-Fehler Code: ' . $uploadedFile['error'];

                http_response_code(400);
                echo json_encode([
                    'error' => $errorMsg,
                    'php_limits' => [
                        'upload_max_filesize' => ini_get('upload_max_filesize'),
                        'post_max_size' => ini_get('post_max_size')
                    ]
                ]);
                return;
            }

            if ($uploadedFile['size'] > $maxSize) {
                http_response_code(400);
                echo json_encode(['error' => 'Datei zu groß (max 2GB, Datei: ' . round($uploadedFile['size']/1024/1024, 2) . 'MB)']);
                return;
            }

            // Get file extension and generate unique name
            $originalName = basename($uploadedFile['name']);
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'mp4', 'mov', 'm4v'];

            if (!in_array($extension, $allowedExtensions)) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid file type. Allowed: ' . implode(', ', $allowedExtensions)]);
                return;
            }

            // Create unique filename with timestamp
            $timestamp = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
            $newFilename = $timestamp . '_' . dol_sanitizeFileName($originalName);
            $destPath = $docDir . '/' . $newFilename;

            if (move_uploaded_file($uploadedFile['tmp_name'], $destPath)) {
                echo json_encode([
                    'status' => 'ok',
                    'message' => 'File uploaded',
                    'filename' => $newFilename,
                    'original_name' => $originalName
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to save file']);
            }
            return;
        }

        // Check for base64 image data (from camera)
        if (!empty($input['image'])) {
            $imageData = $input['image'];
            $imageName = $input['name'] ?? 'photo';

            // Remove data URL prefix if present
            if (strpos($imageData, 'base64,') !== false) {
                $imageData = explode('base64,', $imageData)[1];
            }

            $decoded = base64_decode($imageData);
            if (!$decoded) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid image data']);
                return;
            }

            // Detect image type
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->buffer($decoded);
            $extension = 'jpg';
            if ($mimeType === 'image/png') $extension = 'png';
            elseif ($mimeType === 'image/gif') $extension = 'gif';

            $timestamp = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
            $newFilename = $timestamp . '_' . dol_sanitizeFileName($imageName) . '.' . $extension;
            $destPath = $docDir . '/' . $newFilename;

            if (file_put_contents($destPath, $decoded)) {
                echo json_encode([
                    'status' => 'ok',
                    'message' => 'Image uploaded',
                    'filename' => $newFilename
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to save image']);
            }
            return;
        }

        http_response_code(400);
        echo json_encode(['error' => 'No file provided']);
        return;
    }

    // Get documents/PDFs for intervention (GET request)
    if (isset($parts[2]) && $parts[2] === 'documents' && $method === 'GET') {
        $docPath = getFichinterDocDir() . '/' . $fichinter->ref;
        $documents = getInterventionDocuments($fichinter);
        echo json_encode([
            'status' => 'ok',
            'intervention_id' => $id,
            'intervention_ref' => $fichinter->ref,
            'doc_path' => $docPath,
            'doc_dir_exists' => is_dir($docPath),
            'documents' => $documents
        ]);
        return;
    }

    // Return full intervention with equipment
    $equipment = getInterventionEquipment($id);

    // Get signed_status directly from database (more reliable)
    $sqlStatus = "SELECT signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$id;
    $resStatus = $db->query($sqlStatus);
    $signedStatus = 0;
    if ($resStatus && $objStatus = $db->fetch_object($resStatus)) {
        $signedStatus = (int)$objStatus->signed_status;
    }

    echo json_encode([
        'status' => 'ok',
        'intervention' => [
            'id' => (int)$fichinter->id,
            'ref' => $fichinter->ref,
            'date_creation' => $fichinter->datec,
            'date_start' => $fichinter->dateo,
            'date_end' => $fichinter->datee,
            'duration' => (int)$fichinter->duree,
            'flat_rate' => eqmOrderIsFlatRate($db, $fichinter->id),
            'order_type' => eqmApiOrderType($fichinter->id),
            'may_followup' => eqmUserMayCreateFollowUp($user),
            'time_mode' => eqmPwaTimeMode(),
            'status' => (int)$fichinter->statut,
            'description' => $fichinter->description,
            'note_public' => $fichinter->note_public,
            'note_private' => $fichinter->note_private,
            'signed_status' => eqmEffectiveSignedStatus($fichinter->statut, $signedStatus)
        ],
        'equipment' => $equipment
    ]);
}

/**
 * Change the password of the authenticated user (POST: current_password, new_password)
 */
function getPasswordPolicy() {
    $gen = getDolGlobalString('USER_PASSWORD_GENERATED');
    $policy = ['min_length' => 8, 'hint' => 'Mindestens 8 Zeichen.'];
    if ($gen === 'Standard' || $gen === 'standard') {
        return ['min_length' => 12, 'hint' => 'Mindestens 12 Zeichen.'];
    }
    if (strtolower($gen) === 'perso') {
        $t = explode(';', getDolGlobalString('USER_PASSWORD_PATTERN'));
        if (count($t) >= 5) {
            $len = max(1, (int) $t[0]);
            $parts = ['mindestens ' . $len . ' Zeichen'];
            if ((int) $t[1] > 0) $parts[] = (int) $t[1] . ' Großbuchstabe' . ((int) $t[1] > 1 ? 'n' : '');
            if ((int) $t[2] > 0) $parts[] = (int) $t[2] . ' Ziffer' . ((int) $t[2] > 1 ? 'n' : '');
            if ((int) $t[3] > 0) $parts[] = (int) $t[3] . ' Sonderzeichen';
            if ((int) $t[4] > 0) $parts[] = 'nicht mehr als ' . (int) $t[4] . ' gleiche Zeichen hintereinander';
            return ['min_length' => $len, 'hint' => 'Erforderlich: ' . implode(', ', $parts) . '.'];
        }
    }
    return $policy;
}

function handleChangePassword($method, $input) {
    global $db, $user, $conf, $langs;

    if ($method === 'GET') {
        echo json_encode(getPasswordPolicy());
        return;
    }
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Neither auth path (session / PWA token) loads the user's permissions
    $user->getrights();
    if (!$user->hasRight('user', 'self', 'password')) {
        http_response_code(403);
        echo json_encode(['error' => 'Keine Berechtigung, das eigene Passwort zu ändern. Bitte einen Administrator kontaktieren.']);
        return;
    }

    $current = (string) ($input['current_password'] ?? '');
    $new = (string) ($input['new_password'] ?? '');

    if ($current === '' || $new === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Aktuelles und neues Passwort erforderlich']);
        return;
    }
    if ($new === $current) {
        http_response_code(400);
        echo json_encode(['error' => 'Das neue Passwort muss sich vom aktuellen unterscheiden']);
        return;
    }

    require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');

    if (eqmLoginThrottled($db, $user->login)) {
        http_response_code(429);
        echo json_encode(['error' => 'Zu viele Fehlversuche. Bitte 5 Minuten warten.']);
        return;
    }

    $login = checkLoginPassEntity($user->login, $current, (int) $user->entity > 0 ? (int) $user->entity : 1, array('dolibarr'));
    if (!$login || $login === '--bad-login-validity--' || $login !== $user->login) {
        eqmLoginFailed($db, $user->login);
        sleep(1);
        http_response_code(403);
        echo json_encode(['error' => 'Aktuelles Passwort ist falsch']);
        return;
    }

    $langs->setDefaultLang('de_DE');
    $langs->load('other');

    // Keep the other sessions of this user alive: only the password changes
    // Changing the password revokes the user's other devices; this device stays logged in
    $GLOBALS['eqm_keep_pwa_token_hash'] = hash('sha256', (string) ($_SERVER['HTTP_X_PWA_TOKEN'] ?? ''));
    $result = $user->setPassword($user, $new, 0, 0, 0, 0, 0);
    if (is_int($result) && $result < 0) {
        http_response_code(400);
        $msg = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) $user->error))));
        $policy = getPasswordPolicy();
        echo json_encode(['error' => ($msg ?: 'Passwort konnte nicht geändert werden'), 'hint' => $policy['hint']]);
        return;
    }

    echo json_encode(['status' => 'ok']);
}

/**
 * GET  /totp2fa — availability + status of the TOTP 2FA module for the current user
 * POST /totp2fa  {action: start|verify|disable, ...} — set up / confirm / disable 2FA
 */
function handleTotp2fa($method, $input) {
    global $db, $user, $conf, $mysoc;

    if (!isModEnabled('totp2fa') || !dol_include_once('/totp2fa/class/user2fa.class.php') || !class_exists('User2FA')) {
        echo json_encode(['available' => false]);
        return;
    }

    $user->getrights();
    // Who is obliged to use 2FA may always set it up
    $enforced = dol_include_once('/totp2fa/lib/totp2fa_enforce.lib.php') && totp2fa_enforce_days($db, $user->id) !== null;
    if (!$user->hasRight('totp2fa', 'self', 'manage') && !$user->hasRight('user', 'self', 'creer') && !$user->admin && !$enforced) {
        echo json_encode(['available' => false]);
        return;
    }

    $user2fa = new User2FA($db);
    $user2fa->fk_user = $user->id;
    $found = $user2fa->fetch($user->id);
    $enabled = ($found > 0 && $user2fa->is_enabled);

    if ($method === 'GET') {
        echo json_encode(['available' => true, 'enabled' => $enabled]);
        return;
    }
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $action = (string) ($input['action'] ?? '');

    if ($action === 'start') {
        if ($enabled) {
            http_response_code(400);
            echo json_encode(['error' => '2FA ist bereits aktiviert']);
            return;
        }
        // An unfinished setup keeps its secret: the app may reload while the user is in
        // the authenticator app, and the account added there must stay valid
        if ($found > 0 && !$user2fa->getPlainSecret()) {
            $user2fa->delete($user); // unreadable secret: start over
            $user2fa = new User2FA($db);
            $user2fa->fk_user = $user->id;
            $found = 0;
        }
        if ($found <= 0 && $user2fa->create($user) <= 0) {
            http_response_code(500);
            echo json_encode(['error' => 'Geheimnis konnte nicht erzeugt werden']);
            return;
        }
        $issuer = !empty($mysoc->name) ? $mysoc->name : 'Dolibarr';
        $uri = $user2fa->getQRCodeUrl($user->login, $issuer);
        $secret = $user2fa->getPlainSecret();

        $qr = '';
        $qrLib = DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
        if (is_readable($qrLib)) {
            require_once $qrLib;
            $barcode = new TCPDF2DBarcode($uri, 'QRCODE,M');
            $qr = $barcode->getBarcodeSVGcode(5, 5, 'black');
            $qr = substr($qr, (int) strpos($qr, '<svg'));
            $qr = preg_replace('/<svg width="(\d+)" height="(\d+)"/', '<svg width="100%" viewBox="0 0 $1 $2"', $qr, 1);
        }

        echo json_encode([
            'status' => 'ok',
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => $uri,
            'qr_svg' => $qr,
        ]);
        return;
    }

    if ($action === 'verify') {
        $code = preg_replace('/\s+/', '', (string) ($input['code'] ?? ''));
        if ($found <= 0 || $enabled) {
            http_response_code(400);
            echo json_encode(['error' => 'Keine Einrichtung offen. Bitte erneut starten.']);
            return;
        }
        if (!preg_match('/^[0-9]{6}$/', $code)) {
            http_response_code(400);
            echo json_encode(['error' => 'Bitte den 6-stelligen Code aus der Authenticator-App eingeben']);
            return;
        }
        if (!$user2fa->verifyCode($code)) {
            http_response_code(400);
            echo json_encode(['error' => $user2fa->error === 'Invalid code.' ? 'Ungültiger Code' : ($user2fa->error ?: 'Ungültiger Code')]);
            return;
        }
        $user2fa->enable();
        echo json_encode(['status' => 'ok', 'backup_codes' => $user2fa->generateBackupCodes(10)]);
        return;
    }

    if ($action === 'disable') {
        if (!$enabled) {
            http_response_code(400);
            echo json_encode(['error' => '2FA ist nicht aktiviert']);
            return;
        }
        $password = (string) ($input['password'] ?? '');
        $code = trim((string) ($input['code'] ?? ''));
        if ($password === '' || $code === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Passwort und 2FA-Code erforderlich']);
            return;
        }
        require_once DOL_DOCUMENT_ROOT.'/core/lib/security2.lib.php';
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (eqmLoginThrottled($db, $user->login)) {
            http_response_code(429);
            echo json_encode(['error' => 'Zu viele Fehlversuche. Bitte 5 Minuten warten.']);
            return;
        }
        $login = checkLoginPassEntity($user->login, $password, (int) $user->entity > 0 ? (int) $user->entity : 1, array('dolibarr'));
        if (!$login || $login === '--bad-login-validity--' || $login !== $user->login) {
            eqmLoginFailed($db, $user->login);
            sleep(1);
            http_response_code(403);
            echo json_encode(['error' => 'Passwort ist falsch']);
            return;
        }
        $ok = $user2fa->verifyCode(preg_replace('/\s+/', '', $code));
        if (!$ok && strpos($code, '-') !== false) {
            $ok = $user2fa->verifyBackupCode($code);
        }
        if (!$ok) {
            http_response_code(403);
            echo json_encode(['error' => 'Ungültiger 2FA-Code']);
            return;
        }
        $user2fa->disable();
        $user2fa->delete($user);
        // Switching it off (new phone) starts no second grace period
        if (function_exists('totp2fa_enforce_expire')) {
            totp2fa_enforce_expire($db, $user->id);
        }
        echo json_encode(['status' => 'ok']);
        return;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unbekannte Aktion']);
}

/**
 * POST /schedule/{intervention_id} — update dateo/datee
 */
function handleSchedule($method, $parts, $input) {
    global $db, $user;

    if ($method !== 'POST' && $method !== 'PUT') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $id = isset($parts[1]) ? (int)$parts[1] : 0;
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing intervention id']);
        return;
    }

    if (!userCanAccessIntervention($id)) denyAccess();

    $dateStart = isset($input['date_start']) ? trim($input['date_start']) : '';
    $timeStart = isset($input['time_start']) ? trim($input['time_start']) : '00:00';
    $dateEnd   = isset($input['date_end'])   ? trim($input['date_end'])   : '';
    $timeEnd   = isset($input['time_end'])   ? trim($input['time_end'])   : '00:00';
    $allDay    = !empty($input['allday']);

    if (!$dateStart || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid date_start']);
        return;
    }

    $pS = explode('-', $dateStart);
    $tS = explode(':', $allDay ? '00:00' : $timeStart);
    $ts_start = mktime((int)($tS[0]??0), (int)($tS[1]??0), 0, (int)$pS[1], (int)$pS[2], (int)$pS[0]);

    $ts_end = null;
    if ($dateEnd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateEnd)) {
        $pE = explode('-', $dateEnd);
        $tE = explode(':', $allDay ? '23:59' : $timeEnd);
        $ts_end = mktime((int)($tE[0]??23), (int)($tE[1]??59), 0, (int)$pE[1], (int)$pE[2], (int)$pE[0]);
    }

    $sql  = "UPDATE ".MAIN_DB_PREFIX."fichinter";
    $sql .= " SET dateo = '".$db->idate($ts_start)."'";
    $sql .= ", datee = ".($ts_end ? "'".$db->idate($ts_end)."'" : "NULL");
    $sql .= " WHERE rowid = ".(int)$id;

    if ($db->query($sql)) {
        dol_include_once('/equipmentmanager/class/outlookcalendar.class.php');
        EqmOutlookCalendar::queue($db, $id);
        echo json_encode([
            'status'     => 'ok',
            'date_start' => $db->idate($ts_start),
            'date_end'   => $ts_end ? $db->idate($ts_end) : null,
        ]);
    } else {
        dol_syslog('API schedule update error: '.$db->lasterror(), LOG_ERR);
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
    }
}

/**
 * Default BCC for the PWA e-mail modal: the technician's own address, but only if
 * it does not land in a mailbox that already receives a copy (Dolibarr's global
 * auto-copy, the sender address, or addresses listed in EQUIPMENTMANAGER_PWA_SAME_MAILBOX).
 *
 * @param User $u
 * @return string
 */
function eqmDefaultBcc($u)
{
    $addr = strtolower(trim((string)$u->email));
    if ($addr === '') return '';
    $known = [];
    foreach (['MAIN_MAIL_AUTOCOPY_TO', 'MAIN_MAIL_EMAIL_FROM', 'EQUIPMENTMANAGER_PWA_SAME_MAILBOX'] as $c) {
        foreach (preg_split('/[,;\s]+/', strtolower(getDolGlobalString($c))) as $a) {
            if ($a !== '') $known[] = $a;
        }
    }
    return in_array($addr, $known, true) ? '' : trim((string)$u->email);
}

/**
 * Get equipment linked to intervention
 */
function getInterventionEquipment($intervention_id) {
    global $db;

    $sql = "SELECT e.rowid, e.equipment_number, e.label, e.equipment_type, e.serial_number,";
    $sql .= " e.location_note, e.manufacturer, e.door_wings,";
    $sql .= " e.battery_install_month, e.battery_install_year, e.battery_replacement_cycle,";
    $sql .= " e.fire_protection,";
    $sql .= " e.smoke_detector_install_month, e.smoke_detector_install_year, e.smoke_detector_replacement_cycle,";
    $sql .= " l.link_type,";
    $sql .= " (SELECT MAX(cr.status) FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_results cr";
    $sql .= "   WHERE cr.fk_equipment = l.fk_equipment AND cr.fk_equipment_intervention = l.rowid) as checklist_status,";
    $sql .= " d.rowid as detail_id, d.work_done, d.issues_found, d.recommendations,";
    $sql .= " d.notes, d.work_date, d.work_start_time, d.work_end_time, d.work_duration,";
    $sql .= " d.commissioning_done, d.commissioning_date, d.commissioning_note,";
    $sql .= " d.acceptance_done, d.acceptance_date, d.acceptance_defect_free, d.acceptance_note, d.completion_notice,";
    $sql .= " d.instruction_done, d.testbook_handed";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail d";
    $sql .= "   ON d.fk_intervention = l.fk_intervention AND d.fk_equipment = l.fk_equipment";
    $sql .= " WHERE l.fk_intervention = ".(int)$intervention_id;
    $sql .= " ORDER BY e.equipment_number, d.rowid";

    $resql = $db->query($sql);
    $equipment = [];
    $seenEquipment = [];

    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            // One row per equipment: the LEFT JOIN yields one row per report entry,
            // but the list must show each equipment once (first entry = 'detail')
            if (isset($seenEquipment[$obj->rowid])) {
                continue;
            }
            $seenEquipment[$obj->rowid] = true;

            $eq = [
                'id' => (int)$obj->rowid,
                'ref' => $obj->equipment_number,
                'label' => $obj->label,
                'type' => $obj->equipment_type,
                'manufacturer' => $obj->manufacturer ?: '',
                'serial_number' => $obj->serial_number,
                'location' => $obj->location_note ?: '',
                'door_wings' => $obj->door_wings ?: '',
                'battery_install_month' => $obj->battery_install_month !== null ? (int)$obj->battery_install_month : null,
                'battery_install_year' => $obj->battery_install_year !== null ? (int)$obj->battery_install_year : null,
                'battery_replacement_cycle' => $obj->battery_replacement_cycle !== null ? (int)$obj->battery_replacement_cycle : null,
                'fire_protection' => $obj->fire_protection !== null ? (int)$obj->fire_protection : null,
                'smoke_detector_install_month' => $obj->smoke_detector_install_month !== null ? (int)$obj->smoke_detector_install_month : null,
                'smoke_detector_install_year' => $obj->smoke_detector_install_year !== null ? (int)$obj->smoke_detector_install_year : null,
                'smoke_detector_replacement_cycle' => $obj->smoke_detector_replacement_cycle !== null ? (int)$obj->smoke_detector_replacement_cycle : null,
                'link_type' => $obj->link_type,
                // null = no checklist, 0 = started, 1 = completed
                'checklist_status' => $obj->checklist_status !== null ? (int)$obj->checklist_status : null,
                'detail' => null
            ];

            if ($obj->detail_id) {
                $eq['detail'] = [
                    'id' => (int)$obj->detail_id,
                    'work_done' => $obj->work_done,
                    'issues_found' => $obj->issues_found,
                    'recommendations' => $obj->recommendations,
                    'notes' => $obj->notes,
                    'work_date' => $obj->work_date,
                    'work_start_time' => $obj->work_start_time ? substr($obj->work_start_time, 0, 5) : null,
                    'work_end_time' => $obj->work_end_time ? substr($obj->work_end_time, 0, 5) : null,
                    'work_duration' => (int)$obj->work_duration,
                    'commissioning_done' => (int)$obj->commissioning_done,
                    'commissioning_date' => $obj->commissioning_date,
                    'commissioning_note' => $obj->commissioning_note,
                    'acceptance_done' => (int)$obj->acceptance_done,
                    'acceptance_date' => $obj->acceptance_date,
                    'acceptance_defect_free' => (int)$obj->acceptance_defect_free,
                    'acceptance_note' => $obj->acceptance_note,
                    'completion_notice' => (int)$obj->completion_notice,
                    'instruction_done' => (int)$obj->instruction_done,
                    'testbook_handed' => (int)$obj->testbook_handed
                ];
            }

            // Get materials for this equipment
            $eq['materials'] = getEquipmentMaterials($intervention_id, $obj->rowid);

            $equipment[] = $eq;
        }
    }

    return $equipment;
}

/**
 * Get materials for equipment in intervention
 */
function getEquipmentMaterials($intervention_id, $equipment_id) {
    global $db;

    $sql = "SELECT rowid, material_name, material_description, quantity, unit, unit_price, total_price, serial_number, notes";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_material";
    $sql .= " WHERE fk_intervention = ".(int)$intervention_id;
    $sql .= " AND fk_equipment = ".(int)$equipment_id;

    $resql = $db->query($sql);
    $materials = [];

    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $materials[] = [
                'id' => (int)$obj->rowid,
                'name' => $obj->material_name,
                'description' => $obj->material_description,
                'quantity' => (float)$obj->quantity,
                'unit' => $obj->unit,
                'unit_price' => (float)$obj->unit_price,
                'total_price' => (float)$obj->total_price,
                'serial_number' => $obj->serial_number,
                'notes' => $obj->notes
            ];
        }
    }

    return $materials;
}

/**
 * Get unique object addresses for intervention, via fk_address from linked equipment.
 */
function getInterventionObjectAddresses($intervention_id) {
    global $db;

    $addresses = [];

    // The order's own Objektadresse (fixed since v6.1.8, also without linked equipment)
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $addrId = Equipment::getInterventionAddressId($db, $intervention_id);
    $sql = "SELECT addr_s.rowid, addr_s.nom, addr_s.address, addr_s.zip, addr_s.town, addr_s.phone, addr_s.email, addr_s.note_public";
    $sql .= " FROM ".MAIN_DB_PREFIX."societe addr_s";
    $sql .= " WHERE addr_s.rowid = ".(int)$addrId;

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $addresses[] = [
                'id'      => (int)$obj->rowid,
                'name'    => $obj->nom,
                'address' => $obj->address,
                'zip'     => $obj->zip,
                'town'    => $obj->town,
                'phone'   => $obj->phone,
                'email'   => $obj->email,
                'note'    => $obj->note_public,
            ];
        }
        $db->free($resql);
    }

    return $addresses;
}

/**
 * Client contact ("Ansprechpartner Auftraggeber") and on-site contact ("Ansprechpartner vor Ort")
 * of a service order, each with name, phone and mobile; keys only for the contacts found
 */
function getInterventionContacts($intervention_id) {
    global $db, $langs;

    dol_include_once('/equipmentmanager/class/ordercontacts.class.php');
    $contacts = EqmOrderContacts::forServiceOrder($db, (int) $intervention_id);
    $result = [];
    foreach (['client', 'onsite'] as $key) {
        if ($contacts[$key]) {
            $result[$key] = EqmOrderContacts::summary($contacts[$key], $langs);
        }
    }
    return (object) $result;
}

/**
 * GET/POST /detail/{intervention_id}/{equipment_id}
 */
function handleDetail($method, $parts, $input) {
    global $db, $user, $conf, $langs;

    $intervention_id = (int)($parts[1] ?? 0);
    $equipment_id = (int)($parts[2] ?? 0);  // 0 = general entries (no equipment)

    if (!$intervention_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID required']);
        return;
    }

    if (!userCanAccessIntervention($intervention_id)) denyAccess();

    // equipment_id = 0 means "general entries" (without equipment link)
    $equipment_id_or_null = $equipment_id > 0 ? $equipment_id : null;

    $detail = new InterventionDetail($db);

    if ($method === 'GET') {
        // v1.7: Return all entries as array (equipment_id=0 means general entries)
        $entries = $detail->fetchAllByInterventionEquipment($intervention_id, $equipment_id_or_null);
        $totalDuration = $detail->getTotalDuration($intervention_id, $equipment_id_or_null);

        $entriesData = [];
        $recommendations = '';
        $notes = '';

        foreach ($entries as $entry) {
            // Load defect materials for this entry
            $defectMaterials = DefectMaterial::fetchAllForEntry($db, $entry->id);
            $materialsData = [];
            foreach ($defectMaterials as $mat) {
                $materialsData[] = [
                    'id' => $mat->id,
                    'fk_product' => $mat->fk_product ?: 0,
                    'freetext_label' => $mat->freetext_label ?: '',
                    'product_ref' => $mat->product_ref,
                    'product_label' => $mat->product_label,
                    'qty' => intval($mat->qty)
                ];
            }

            $entriesData[] = [
                'id' => (int)$entry->id,
                'entry_number' => (int)$entry->entry_number,
                'intervention_id' => (int)$entry->fk_intervention,
                'equipment_id' => (int)$entry->fk_equipment,
                'work_done' => $entry->work_done,
                'issues_found' => $entry->issues_found,
                'work_date' => $entry->work_date ? dol_print_date($entry->work_date, 'dayrfc') : null,
                'work_start_time' => $entry->work_start_time ? substr($entry->work_start_time, 0, 5) : null,
                'work_end_time' => $entry->work_end_time ? substr($entry->work_end_time, 0, 5) : null,
                'work_duration' => (int)$entry->work_duration,
                'photo' => $entry->photo,
                'materials' => $materialsData,
                'commissioning_done' => (int)$entry->commissioning_done,
                'commissioning_date' => $entry->commissioning_date ? dol_print_date($entry->commissioning_date, 'dayrfc') : null,
                'commissioning_note' => $entry->commissioning_note,
                'acceptance_done' => (int)$entry->acceptance_done,
                'acceptance_date' => $entry->acceptance_date ? dol_print_date($entry->acceptance_date, 'dayrfc') : null,
                'acceptance_defect_free' => (int)$entry->acceptance_defect_free,
                'acceptance_note' => $entry->acceptance_note,
                'completion_notice' => (int)$entry->completion_notice,
                'instruction_done' => (int)$entry->instruction_done,
                'testbook_handed' => (int)$entry->testbook_handed
            ];
            // Get recommendations/notes from any entry that has them
            if (!empty($entry->recommendations)) $recommendations = $entry->recommendations;
            if (!empty($entry->notes)) $notes = $entry->notes;
        }

        echo json_encode([
            'status' => 'ok',
            'entries' => $entriesData,
            'recommendations' => $recommendations,
            'notes' => $notes,
            'total_duration' => $totalDuration,
            // Backwards compatibility: include first entry as 'detail'
            'detail' => count($entriesData) > 0 ? $entriesData[0] : null
        ]);
    } elseif ($method === 'POST' || $method === 'PUT') {
        // Block writes if intervention is released (fk_statut >= 1)
        $sqlStatus = "SELECT fk_statut FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$intervention_id;
        $resStatus = $db->query($sqlStatus);
        if ($resStatus && ($rowStatus = $db->fetch_object($resStatus))) {
            if ((int)$rowStatus->fk_statut >= 1) {
                http_response_code(403);
                echo json_encode(['error' => 'Intervention ist freigegeben und kann nicht mehr bearbeitet werden']);
                return;
            }
        }

        // v1.7: Support entry_id for updating specific entries
        $entry_id = isset($input['entry_id']) ? (int)$input['entry_id'] : 0;
        $save_summary_only = !empty($input['save_summary_only']);

        // If saving summary only (recommendations/notes), update first entry
        if ($save_summary_only) {
            $entries = $detail->fetchAllByInterventionEquipment($intervention_id, $equipment_id_or_null);
            if (count($entries) > 0) {
                $detail = $entries[0];
                $detail->recommendations = $input['recommendations'] ?? '';
                $detail->notes = $input['notes'] ?? '';
                $result = $detail->update($user);
            } else {
                // No entries yet - create one with just recommendations/notes
                $detail->fk_intervention = $intervention_id;
                $detail->fk_equipment = $equipment_id_or_null;  // Can be NULL for general entries
                $detail->recommendations = $input['recommendations'] ?? '';
                $detail->notes = $input['notes'] ?? '';
                $detail->work_date = time();
                $result = $detail->create($user);
            }

            if ($result > 0) {
                echo json_encode([
                    'status' => 'ok',
                    'message' => 'Summary saved'
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to save summary']);
            }
            return;
        }

        // v6.3.2: no entry without a description of the work done (defects stay optional)
        if (trim((string) ($input['work_done'] ?? '')) === '') {
            http_response_code(400);
            echo json_encode(['error' => $langs->transnoentities('WorkDoneRequired')]);
            return;
        }

        // Working time: none on flat rate orders, else required in the way of the setup
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        $input['equipment_id'] = (int) $equipment_id_or_null;
        $input = eqmApplyTimeRules($db, $intervention_id, $input);
        $hasRange = !empty($input['work_start_time']) && !empty($input['work_end_time']) && $input['work_start_time'] !== $input['work_end_time'];
        if (!eqmEntryIsFlatRate($db, $intervention_id, (int) $equipment_id_or_null)
            && (eqmPwaTimeMode() === 'range' ? !$hasRange : (!$hasRange && (int) ($input['work_duration'] ?? 0) <= 0))) {
            http_response_code(400);
            echo json_encode(['error' => 'Bitte die Arbeitszeit angeben']);
            return;
        }

        if ($entry_id > 0) {
            // Update existing entry - only one of this order
            if (eqmEntryOrderId($entry_id) !== $intervention_id) denyAccess();
            $detail->fetch($entry_id);
        }

        $detail->fk_intervention = $intervention_id;
        $detail->fk_equipment = $equipment_id_or_null;  // Can be NULL for general entries
        $detail->work_done = $input['work_done'] ?? '';
        $detail->issues_found = $input['issues_found'] ?? '';
        $detail->recommendations = $input['recommendations'] ?? '';
        $detail->notes = $input['notes'] ?? '';
        $detail->work_date = !empty($input['work_date']) ? strtotime($input['work_date']) : null;
        // Time-range mode: store start/end times
        $rawStart = $input['work_start_time'] ?? null;
        $rawEnd   = $input['work_end_time'] ?? null;
        if ($rawStart && $rawEnd && preg_match('/^\d{2}:\d{2}$/', $rawStart) && preg_match('/^\d{2}:\d{2}$/', $rawEnd)) {
            $detail->work_start_time = $rawStart.':00';
            $detail->work_end_time   = $rawEnd.':00';
            list($sh, $sm) = explode(':', $rawStart);
            list($eh, $em) = explode(':', $rawEnd);
            $startMin = (int)$sh * 60 + (int)$sm;
            $endMin   = (int)$eh * 60 + (int)$em;
            if ($endMin < $startMin) $endMin += 24 * 60;
            $detail->work_duration = $endMin - $startMin;
        } else {
            $detail->work_start_time = null;
            $detail->work_end_time   = null;
            $detail->work_duration = (int)($input['work_duration'] ?? 0);
        }

        // Commissioning and acceptance fields (v4.5) - only Montage entries send them;
        // saving a Service/Wartung entry must not wipe values stored on an existing entry
        if ($entry_id <= 0 || array_key_exists('commissioning_done', $input) || array_key_exists('acceptance_done', $input)) {
        $detail->commissioning_done = (int)($input['commissioning_done'] ?? 0);
        $detail->commissioning_date = !empty($input['commissioning_date']) ? strtotime($input['commissioning_date']) : null;
        $detail->commissioning_note = $input['commissioning_note'] ?? '';
        $detail->acceptance_done = (int)($input['acceptance_done'] ?? 0);
        $detail->acceptance_date = !empty($input['acceptance_date']) ? strtotime($input['acceptance_date']) : null;
        $detail->acceptance_defect_free = (int)($input['acceptance_defect_free'] ?? 1);
        $detail->acceptance_note = $input['acceptance_note'] ?? '';
        // Completion notice replaces the on-site acceptance, never both
        $detail->completion_notice = ($detail->acceptance_done || $detail->acceptance_note !== '') ? 0 : (int)!empty($input['completion_notice']);
        $detail->instruction_done = (int)($input['instruction_done'] ?? 0);
        $detail->testbook_handed = (int)($input['testbook_handed'] ?? 0);
        }

        // Get intervention ref for photo directory
        dol_include_once('/fichinter/class/fichinter.class.php');
        $fichinter = new Fichinter($db);
        $fichinter->fetch($intervention_id);
        $docDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($fichinter->ref) . '';

        // Handle photo upload
        if (!empty($input['photo']) && strpos($input['photo'], 'data:image') === 0) {
            // Ensure directory exists
            if (!is_dir($docDir)) {
                dol_mkdir($docDir);
            }

            // Delete old photo if exists
            if (!empty($detail->photo)) {
                $oldPath = $docDir . '/' . $detail->photo;
                if (file_exists($oldPath)) {
                    @unlink($oldPath);
                }
            }

            // Save new photo
            $imageData = $input['photo'];
            if (strpos($imageData, 'base64,') !== false) {
                $imageData = explode('base64,', $imageData)[1];
            }
            $decoded = base64_decode($imageData);

            if ($decoded && eqmIsImage($decoded)) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->buffer($decoded);
                $extension = 'jpg';
                if ($mimeType === 'image/png') $extension = 'png';
                elseif ($mimeType === 'image/gif') $extension = 'gif';

                $timestamp = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
                $eqId = $equipment_id > 0 ? $equipment_id : 'general';
                $filename = "entry_{$eqId}_{$timestamp}.{$extension}";
                $filepath = $docDir . '/' . $filename;

                if (file_put_contents($filepath, $decoded)) {
                    $detail->photo = $filename;
                }
            }
        } elseif (!empty($input['delete_photo']) && !empty($detail->photo)) {
            // Delete photo
            $oldPath = $docDir . '/' . $detail->photo;
            if (file_exists($oldPath)) {
                @unlink($oldPath);
            }
            $detail->photo = null;
        }

        $result = $detail->createOrUpdate($user);

        if ($result > 0) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Detail saved',
                'id' => (int)$detail->id,
                'entry_number' => (int)$detail->entry_number,
                'photo' => $detail->photo
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'error' => 'Failed to save detail',
                'details' => $detail->errors
            ]);
        }
    } elseif ($method === 'DELETE') {
        // v1.7: Delete specific entry (from query param or input)
        $entry_id = isset($_GET['entry_id']) ? (int)$_GET['entry_id'] : (isset($input['entry_id']) ? (int)$input['entry_id'] : 0);

        eqmRequireWritable($intervention_id);
        if ($entry_id > 0 && eqmEntryOrderId($entry_id) !== $intervention_id) denyAccess();

        if ($entry_id > 0 && $detail->fetch($entry_id) > 0) {
            $result = $detail->delete($user);
            if ($result > 0) {
                echo json_encode(['status' => 'ok', 'message' => 'Entry deleted']);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to delete entry']);
            }
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Entry ID required']);
        }
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

/**
 * POST /sync - Batch sync offline changes
 */
function handleSync($method, $input) {
    global $db, $user;

    // A queued offline signature regenerates the PDFs of the whole order
    @set_time_limit(300);

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    if (!isset($input['changes']) || !is_array($input['changes'])) {
        http_response_code(400);
        echo json_encode(['error' => 'No changes provided']);
        return;
    }

    $results = [];
    $errors = [];

    foreach ($input['changes'] as $change) {
        $type = $change['type'] ?? '';
        $data = $change['data'] ?? [];

        try {
            switch ($type) {
                case 'detail':
                    if (!userCanAccessIntervention((int)($data['intervention_id'] ?? 0))) {
                        $errors[] = "Access denied for intervention ".($data['intervention_id'] ?? 0);
                        break;
                    }
                    if (!eqmOrderIsDraft((int)$data['intervention_id'])) {
                        $errors[] = "Intervention ".(int)$data['intervention_id']." is released";
                        break;
                    }
                    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
                    $data = eqmApplyTimeRules($db, (int)$data['intervention_id'], $data);
                    $detail = new InterventionDetail($db);
                    $detail->fk_intervention = (int)$data['intervention_id'];
                    $detail->fk_equipment = (int)$data['equipment_id'];
                    $detail->work_done = $data['work_done'] ?? '';
                    $detail->issues_found = $data['issues_found'] ?? '';
                    $detail->recommendations = $data['recommendations'] ?? '';
                    $detail->notes = $data['notes'] ?? '';
                    $detail->work_date = !empty($data['work_date']) ? strtotime($data['work_date']) : null;
                    $rawStart = $data['work_start_time'] ?? null;
                    $rawEnd   = $data['work_end_time'] ?? null;
                    if ($rawStart && $rawEnd && preg_match('/^\d{2}:\d{2}$/', $rawStart) && preg_match('/^\d{2}:\d{2}$/', $rawEnd)) {
                        $detail->work_start_time = $rawStart.':00';
                        $detail->work_end_time   = $rawEnd.':00';
                        list($sh, $sm) = explode(':', $rawStart);
                        list($eh, $em) = explode(':', $rawEnd);
                        $startMin = (int)$sh * 60 + (int)$sm;
                        $endMin   = (int)$eh * 60 + (int)$em;
                        if ($endMin < $startMin) $endMin += 24 * 60;
                        $detail->work_duration = $endMin - $startMin;
                    } else {
                        $detail->work_start_time = null;
                        $detail->work_end_time   = null;
                        $detail->work_duration = (int)($data['work_duration'] ?? 0);
                    }

                    $result = $detail->createOrUpdate($user);

                    $results[] = [
                        'type' => 'detail',
                        'intervention_id' => $detail->fk_intervention,
                        'equipment_id' => $detail->fk_equipment,
                        'success' => $result > 0,
                        'id' => $result > 0 ? $detail->id : null
                    ];
                    break;

                case 'material':
                    if (!userCanAccessIntervention((int)($data['intervention_id'] ?? 0))) {
                        $errors[] = "Access denied for intervention ".($data['intervention_id'] ?? 0);
                        break;
                    }
                    if (!eqmOrderIsDraft((int)$data['intervention_id'])) {
                        $errors[] = "Intervention ".(int)$data['intervention_id']." is released";
                        break;
                    }
                    if (!empty($data['id'])) {
                        $res = $db->query("SELECT fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_material WHERE rowid = ".(int)$data['id']);
                        $row = $res ? $db->fetch_object($res) : null;
                        if (!$row || (int)$row->fk_intervention !== (int)$data['intervention_id']) {
                            $errors[] = "Access denied for material ".(int)$data['id'];
                            break;
                        }
                    }
                    // Handle material sync
                    $material = new InterventionMaterial($db);
                    $material->fk_intervention = (int)$data['intervention_id'];
                    $material->fk_equipment = (int)$data['equipment_id'];
                    $material->material_name = $data['material_name'] ?? '';
                    $material->quantity = (float)($data['quantity'] ?? 0);
                    $material->unit = $data['unit'] ?? '';
                    $material->unit_price = $user->admin ? (float)($data['unit_price'] ?? 0) : 0;
                    $material->notes = $data['notes'] ?? '';

                    if (!empty($data['id'])) {
                        $material->id = (int)$data['id'];
                        $result = $material->update($user);
                    } else {
                        $result = $material->create($user);
                    }

                    $results[] = [
                        'type' => 'material',
                        'success' => $result > 0,
                        'id' => $result > 0 ? $material->id : null
                    ];
                    break;

                case 'signature':
                    // Handle signature sync - calls the same logic as the signature endpoint
                    $intervention_id = (int)$data['intervention_id'];
                    if (!userCanAccessIntervention($intervention_id)) {
                        $errors[] = "Access denied for intervention ".$intervention_id;
                        break;
                    }
                    $signatureData = $data['signature'] ?? '';
                    $signerName = $data['signer_name'] ?? '';

                    if (!$intervention_id || !$signatureData) {
                        $results[] = [
                            'type' => 'signature',
                            'intervention_id' => $intervention_id,
                            'success' => false,
                            'error' => 'Missing intervention_id or signature data'
                        ];
                        break;
                    }

                    // Process signature using helper function
                    $signatureResult = processSignature($intervention_id, $signatureData, $signerName);

                    $results[] = [
                        'type' => 'signature',
                        'intervention_id' => $intervention_id,
                        'success' => $signatureResult['success'],
                        'signed_pdf' => $signatureResult['signed_pdf'] ?? null,
                        'error' => $signatureResult['error'] ?? null
                    ];
                    break;

                default:
                    $errors[] = "Unknown change type: $type";
            }
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }

    echo json_encode([
        'status' => count($errors) === 0 ? 'ok' : 'partial',
        'results' => $results,
        'errors' => $errors
    ]);
}

/**
 * POST /signature/{intervention_id} - Upload signature and create signed PDF
 */
function handleSignature($method, $parts, $input) {
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Signed report + combined checklist PDF can take long for large orders
    @set_time_limit(300);

    $intervention_id = (int)($parts[1] ?? 0);
    if (!$intervention_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID required']);
        return;
    }

    if (!userCanAccessIntervention($intervention_id)) denyAccess();

    if (empty($input['signature'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Signature data required']);
        return;
    }

    $signatureData = $input['signature'];
    $signerName = $input['signer_name'] ?? '';

    // Use shared signature processing function
    $result = processSignature($intervention_id, $signatureData, $signerName);

    if ($result['success']) {
        echo json_encode([
            'status' => 'ok',
            'message' => 'Signature saved and PDF signed',
            'signature_file' => $result['signature_file'] ?? null,
            'signed_pdf' => $result['signed_pdf'] ?? null,
            'signed_status' => 3,
            'intervention_closed' => true
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'error' => $result['error'] ?? 'Failed to process signature',
            'signed_pdf' => $result['signed_pdf'] ?? null
        ]);
    }
}

/**
 * GET /technician-signature - Fetch the current user's saved signature + name
 * POST /technician-signature - Save signature image and/or technician name
 * DELETE /technician-signature - Remove the saved signature image
 *
 * Mirrors admin/setup.php's signature section, which is unreachable for
 * technicians without Dolibarr admin rights (they only get PWA access).
 */
function handleTechnicianSignature($method, $parts, $input) {
    global $db, $user, $langs, $conf;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

    $signature_file = DOL_DATA_ROOT.'/equipmentmanager/signatures/user_'.$user->id.'.png';

    if ($method === 'GET') {
        $technicianName = getDolGlobalString('EQUIPMENTMANAGER_TECHNICIAN_NAME_USER_'.$user->id, $user->getFullName($langs));
        $hasSignature = file_exists($signature_file);
        $dataUrl = null;
        if ($hasSignature) {
            $dataUrl = 'data:image/png;base64,'.base64_encode(file_get_contents($signature_file));
        }
        echo json_encode([
            'status' => 'ok',
            'has_signature' => $hasSignature,
            'signature_data_url' => $dataUrl,
            'technician_name' => $technicianName
        ]);
        return;
    }

    if ($method === 'POST') {
        $technicianName = trim($input['technician_name'] ?? '');
        $signatureData = $input['signature_data'] ?? '';

        if (!empty($technicianName)) {
            dolibarr_set_const($db, 'EQUIPMENTMANAGER_TECHNICIAN_NAME_USER_'.$user->id, $technicianName, 'chaine', 0, '', $conf->entity);
        } else {
            dolibarr_del_const($db, 'EQUIPMENTMANAGER_TECHNICIAN_NAME_USER_'.$user->id, $conf->entity);
        }

        if (!empty($signatureData)) {
            $signature_dir = DOL_DATA_ROOT.'/equipmentmanager/signatures';
            if (!is_dir($signature_dir)) {
                dol_mkdir($signature_dir);
            }
            $signatureData = str_replace('data:image/png;base64,', '', $signatureData);
            $signatureData = str_replace(' ', '+', $signatureData);
            $imageData = base64_decode($signatureData);

            if (file_put_contents($signature_file, $imageData) === false) {
                http_response_code(500);
                echo json_encode(['error' => 'Could not save signature']);
                return;
            }
        }

        echo json_encode(['status' => 'ok']);
        return;
    }

    if ($method === 'DELETE') {
        if (file_exists($signature_file) && !unlink($signature_file)) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not delete signature']);
            return;
        }
        echo json_encode(['status' => 'ok']);
        return;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}

/**
 * GET /calendar-subscription - Return the iOS/webcal subscription URL.
 * Auto-generates the shared entity-wide token if none exists yet (harmless,
 * nothing depends on it yet); does NOT regenerate an existing one, since that
 * would break every other technician's already-subscribed calendar - token
 * rotation stays an admin-only action in admin/setup.php.
 */
/**
 * PWA user guide: GET manual/info -> {exists, size, mtime}, GET manual -> the PDF
 */
function handleManual($method, $parts) {
    if ($method !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $file = eqmManualFile();
    $exists = is_file($file);

    if (($parts[1] ?? '') === 'info') {
        echo json_encode([
            'exists' => $exists,
            'size' => $exists ? filesize($file) : 0,
            'mtime' => $exists ? filemtime($file) : 0
        ]);
        return;
    }
    if (!$exists) {
        http_response_code(404);
        echo json_encode(['error' => 'No guide uploaded']);
        return;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Anleitung.pdf"');
    header('Content-Length: '.filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
}

function handleCalendarSubscription($method, $parts, $input) {
    global $db, $conf, $user;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

    if ($method !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Personal feed: only the orders this user is assigned to
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $calUrl = DOL_MAIN_URL_ROOT.'/custom/equipmentmanager/calendar.php?token='.urlencode(eqmCalendarToken($db, $user->id));
    echo json_encode([
        'status' => 'ok',
        'url' => $calUrl,
        'webcal_url' => str_replace(array('https://', 'http://'), 'webcal://', $calUrl)
    ]);
}

/**
 * POST /material - Create material
 * DELETE /material/{id} - Delete material
 */
function handleMaterial($method, $parts, $input) {
    global $db, $user;

    if ($method === 'POST') {
        // Create new material
        if (empty($input['intervention_id']) || empty($input['equipment_id']) || empty($input['material_name'])) {
            http_response_code(400);
            echo json_encode(['error' => 'intervention_id, equipment_id, and material_name required']);
            return;
        }

        eqmRequireWritable((int)$input['intervention_id']);

        $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_material";
        $sql .= " (fk_intervention, fk_equipment, material_name, material_description,";
        $sql .= " quantity, unit, unit_price, total_price, serial_number, notes,";
        $sql .= " date_creation, fk_user_creat)";
        $sql .= " VALUES (";
        $sql .= (int)$input['intervention_id'].",";
        $sql .= (int)$input['equipment_id'].",";
        $sql .= "'".$db->escape($input['material_name'])."',";
        $sql .= ($input['material_description'] ? "'".$db->escape($input['material_description'])."'" : "NULL").",";
        $sql .= (float)($input['quantity'] ?? 1).",";
        $sql .= "'".$db->escape($input['unit'] ?? 'Stk')."',";
        $sql .= ($user->admin ? (float)($input['unit_price'] ?? 0) : 0).",";
        $sql .= ($user->admin ? (float)($input['total_price'] ?? 0) : 0).",";
        $sql .= ($input['serial_number'] ? "'".$db->escape($input['serial_number'])."'" : "NULL").",";
        $sql .= ($input['notes'] ? "'".$db->escape($input['notes'])."'" : "NULL").",";
        $sql .= "'".$db->idate(dol_now())."',";
        $sql .= (int)$user->id;
        $sql .= ")";

        $resql = $db->query($sql);

        if ($resql) {
            $id = $db->last_insert_id(MAIN_DB_PREFIX."equipmentmanager_intervention_material");
            echo json_encode([
                'status' => 'ok',
                'message' => 'Material created',
                'id' => (int)$id
            ]);
        } else {
            http_response_code(500);
            dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        }
    } elseif ($method === 'DELETE') {
        // Delete material
        $id = (int)($parts[1] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'Material ID required']);
            return;
        }

        // Ownership check: resolve the intervention this material belongs to
        $sqlOwn = "SELECT fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_material WHERE rowid = ".(int)$id;
        $resOwn = $db->query($sqlOwn);
        $objOwn = $resOwn ? $db->fetch_object($resOwn) : null;
        if (!$objOwn) denyAccess();
        eqmRequireWritable((int)$objOwn->fk_intervention);

        $sql = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_material";
        $sql .= " WHERE rowid = ".(int)$id;

        $resql = $db->query($sql);

        if ($resql) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Material deleted'
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete material']);
        }
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

/**
 * GET /products - Search products
 * GET /products?search=term - Search by name/ref
 */
function handleProducts($method, $parts, $input) {
    global $db, $user;

    if ($method !== 'GET' && $method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $search = $_GET['search'] ?? '';
    $limit = (int)($_GET['limit'] ?? 50);

    // Prices only for admins; everybody else just needs to identify the article
    $withPrices = !empty($user->admin);
    $sql = "SELECT p.rowid, p.ref, p.label, p.price, p.tva_tx";
    $sql .= " FROM ".MAIN_DB_PREFIX."product p";
    $sql .= " WHERE p.tosell = 1"; // Only products for sale

    if (!empty($search)) {
        $sql .= " AND (p.ref LIKE '%".$db->escape($search)."%'";
        $sql .= " OR p.label LIKE '%".$db->escape($search)."%')";
    }

    $sql .= " ORDER BY p.label ASC";
    $sql .= " LIMIT ".(int)$limit;

    $resql = $db->query($sql);
    $products = [];

    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $item = [
                'id' => (int)$obj->rowid,
                'ref' => $obj->ref,
                'label' => $obj->label
            ];
            if ($withPrices) {
                $item['price'] = (float)$obj->price;
                $item['vat_rate'] = (float)$obj->tva_tx;
            }
            $products[] = $item;
        }
    }

    echo json_encode([
        'status' => 'ok',
        'count' => count($products),
        'products' => $products
    ]);
}

/**
 * GET /available-equipment/{intervention_id} - Get equipment from object addresses not yet linked
 */
function handleAvailableEquipment($method, $parts, $input) {
    global $db, $user;

    if ($method !== 'GET' && $method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $intervention_id = (int)($parts[1] ?? 0);
    if (!$intervention_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID required']);
        return;
    }

    // Equipment can only be offered for orders the user has full access to
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    if (!eqmUserCanAccessIntervention($db, $user, $intervention_id)) denyAccess();

    // Get the thirdparty (customer) and OBJ contact of this intervention
    $sql_inter = "SELECT fk_soc FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$intervention_id;
    $res_inter = $db->query($sql_inter);
    if (!$res_inter || !$db->num_rows($res_inter)) {
        http_response_code(404);
        echo json_encode(['error' => 'Intervention not found']);
        return;
    }
    $inter = $db->fetch_object($res_inter);
    $socid = (int)$inter->fk_soc;

    // The Objektadresse is fixed on the order (set in the backend, never in the PWA).
    // Only equipment of that address is offered - nothing at all while the order has
    // no Objektadresse, so the PWA never lists the customer's other addresses.
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $current_address_id = Equipment::getInterventionAddressId($db, $intervention_id);

    $sql = "SELECT e.rowid, e.equipment_number, e.label, e.equipment_type, e.location_note,";
    $sql .= " addr_s.nom as address_name, addr_s.address, addr_s.zip, addr_s.town";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment e";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe addr_s ON addr_s.rowid = e.fk_address";
    // Filter by the address only (equipment of a property manager's order may belong to another customer)
    $sql .= " WHERE e.entity IN (".getEntity('equipmentmanager').")";
    $sql .= " AND e.fk_address = ".(int)$current_address_id;
    if ($current_address_id <= 0) {
        $sql .= " AND 1 = 0";
    }
    $sql .= " AND e.rowid NOT IN (";
    $sql .= "   SELECT fk_equipment FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= "   WHERE fk_intervention = ".(int)$intervention_id;
    $sql .= " )";
    $sql .= " ORDER BY addr_s.nom, addr_s.town, e.equipment_number";

    $resql = $db->query($sql);
    $equipment = [];

    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $equipment[] = [
                'id' => (int)$obj->rowid,
                'ref' => $obj->equipment_number,
                'label' => $obj->label,
                'type' => $obj->equipment_type,
                'location' => $obj->location_note,
                'address' => [
                    'name' => $obj->address_name,
                    'street' => $obj->address,
                    'zip' => $obj->zip,
                    'town' => $obj->town
                ]
            ];
        }
    }

    // Equipment created for this order comes first and is marked (no table yet: nothing is new)
    $res = $db->query("SELECT fk_equipment FROM ".MAIN_DB_PREFIX."equipmentmanager_new_equipment WHERE fk_intervention = ".(int)$intervention_id);
    $newIds = [];
    while ($res && ($obj = $db->fetch_object($res))) {
        $newIds[] = (int)$obj->fk_equipment;
    }
    foreach ($equipment as $key => $item) {
        $equipment[$key]['is_new'] = in_array($item['id'], $newIds, true);
    }
    usort($equipment, function ($a, $b) {
        return (int)$b['is_new'] - (int)$a['is_new']; // stable: the order within stays
    });

    // Types for "Neue Anlage anlegen"
    global $langs;
    $langs->load('equipmentmanager@equipmentmanager');
    $types = [];
    foreach (Equipment::getEquipmentTypesTranslated($db, $langs) as $code => $label) {
        $types[] = ['code' => $code, 'label' => html_entity_decode($label, ENT_QUOTES, 'UTF-8')];
    }

    $names = ['customer' => $socid, 'object_address' => $current_address_id];
    foreach ($names as $key => $id) {
        $res = $db->query("SELECT nom, zip, town FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int) $id);
        $soc = $res ? $db->fetch_object($res) : null;
        $names[$key] = $soc ? implode(', ', array_filter([$soc->nom, trim($soc->zip.' '.$soc->town)])) : '';
    }

    echo json_encode([
        'status' => 'ok',
        'intervention_id' => $intervention_id,
        'count' => count($equipment),
        'types' => $types,
        'customer' => $names['customer'],
        'object_address' => $names['object_address'],
        'no_object_address' => ($current_address_id <= 0),
        'equipment' => $equipment
    ]);
}

/**
 * POST /link-equipment - Link equipment to intervention
 */
/**
 * Create an equipment with the customer and Objektadresse of a service order. It is not linked:
 * the technician adds it afterwards as service, maintenance or installation.
 */
function handleNewEquipment($method, $parts, $input) {
    global $db, $user, $langs;

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $fail = function ($code, $message) {
        http_response_code($code);
        echo json_encode(['error' => $message]);
    };
    // Plain text, cut to the column size
    $text = function ($key, $length) use ($input) {
        return mb_substr(trim(dol_string_nohtmltag((string) ($input[$key] ?? ''), 1)), 0, $length);
    };

    $intervention_id = (int) ($input['intervention_id'] ?? 0);
    if (!$intervention_id || !userCanAccessIntervention($intervention_id)) denyAccess();

    $res = $db->query("SELECT fk_statut, fk_soc FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".$intervention_id);
    $order = $res ? $db->fetch_object($res) : null;
    if (!$order) return $fail(404, 'Auftrag nicht gefunden');
    if ((int) $order->fk_statut >= 1) return $fail(403, 'Der Auftrag ist freigegeben und kann nicht mehr bearbeitet werden');

    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $addressId = Equipment::getInterventionAddressId($db, $intervention_id);
    if ($addressId <= 0) return $fail(409, 'Der Auftrag hat keine Objektadresse');

    $equipment = new Equipment($db);
    $equipment->label = $text('label', 255);
    $equipment->equipment_type = $text('type', 50);
    $equipment->equipment_number = $text('number', 50);
    $equipment->equipment_number_mode = $equipment->equipment_number === '' ? 'auto' : 'manual';
    $equipment->manufacturer = $text('manufacturer', 255);
    $equipment->door_wings = in_array($text('door_wings', 1), ['1', '2'], true) ? $text('door_wings', 1) : '';
    $equipment->location_note = $text('location', 1000);
    $equipment->serial_number = $text('serial_number', 128);
    $equipment->fk_soc = (int) $order->fk_soc;
    $equipment->fk_address = $addressId;
    $equipment->status = 0; // the maintenance contract is set by the office

    if ($equipment->label === '' || !array_key_exists($equipment->equipment_type, Equipment::getEquipmentTypes($db))) {
        return $fail(400, 'Bitte Bezeichnung und Typ angeben');
    }
    if ($equipment->equipment_number !== '') {
        $res = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment WHERE equipment_number = '".$db->escape($equipment->equipment_number)."'");
        if ($res && $db->num_rows($res) > 0) return $fail(409, 'Anlagennummer '.$equipment->equipment_number.' ist bereits vergeben');
    }
    if ($equipment->create($user) <= 0) {
        dol_syslog(__FUNCTION__.': '.implode(', ', (array) $equipment->errors), LOG_ERR);
        return $fail(500, 'Anlage konnte nicht angelegt werden');
    }

    // Note for the office
    dol_include_once('/equipmentmanager/lib/new_equipment.lib.php');
    eqmRememberNewEquipment($db, $intervention_id, $equipment->id, $user);
    eqmWriteNewEquipmentPdf($db, $intervention_id);

    echo json_encode(['status' => 'ok', 'id' => (int) $equipment->id, 'ref' => $equipment->equipment_number]);
}

function handleLinkEquipment($method, $parts, $input) {
    global $db, $user;

    if (!in_array($method, ['POST', 'DELETE'])) {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $intervention_id = (int)($input['intervention_id'] ?? 0);
    $equipment_id = (int)($input['equipment_id'] ?? 0);
    $link_type = $input['link_type'] ?? 'service';

    if ($intervention_id && !userCanAccessIntervention($intervention_id)) denyAccess();

    // Released, signed or closed orders are read-only (same rule as entry writes)
    if ($intervention_id) {
        $resStatus = $db->query("SELECT fk_statut FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$intervention_id);
        $rowStatus = $resStatus ? $db->fetch_object($resStatus) : null;
        if ($rowStatus && (int)$rowStatus->fk_statut >= 1) {
            http_response_code(403);
            echo json_encode(['error' => 'Intervention ist freigegeben und kann nicht mehr bearbeitet werden']);
            return;
        }
    }

    // DELETE: remove equipment from intervention (cascade detail + materials + checklists)
    if ($method === 'DELETE') {
        if (!$intervention_id || !$equipment_id) {
            http_response_code(400);
            echo json_encode(['error' => 'intervention_id and equipment_id required']);
            return;
        }

        $db->begin();

        // Delete checklist results for this equipment/intervention
        $sqlItems = "DELETE ir FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_item_results ir"
               . " JOIN ".MAIN_DB_PREFIX."equipmentmanager_checklist_results cr ON cr.rowid = ir.fk_checklist_result"
               . " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il"
               . "   ON il.rowid = cr.fk_equipment_intervention"
               . " WHERE il.fk_intervention = ".(int)$intervention_id
               . " AND il.fk_equipment = ".(int)$equipment_id;
        $db->query($sqlItems);
        $sqlCl = "DELETE cr FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_results cr"
               . " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il"
               . "   ON il.rowid = cr.fk_equipment_intervention"
               . " WHERE il.fk_intervention = ".(int)$intervention_id
               . " AND il.fk_equipment = ".(int)$equipment_id;
        $db->query($sqlCl);

        // Delete materials
        $sqlMat = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_material"
                . " WHERE fk_intervention = ".(int)$intervention_id
                . " AND fk_equipment = ".(int)$equipment_id;
        $db->query($sqlMat);

        // Delete detail
        $sqlDet = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail"
                . " WHERE fk_intervention = ".(int)$intervention_id
                . " AND fk_equipment = ".(int)$equipment_id;
        $db->query($sqlDet);

        // Delete the link itself
        $sqlLnk = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link"
                . " WHERE fk_intervention = ".(int)$intervention_id
                . " AND fk_equipment = ".(int)$equipment_id;
        $resql = $db->query($sqlLnk);

        if ($resql) {
            $db->commit();
            dol_include_once('/equipmentmanager/lib/new_equipment.lib.php');
            eqmWriteNewEquipmentPdf($db, $intervention_id);
            echo json_encode([
                'status' => 'ok',
                'message' => 'Equipment unlinked',
                'intervention_id' => $intervention_id,
                'equipment_id' => $equipment_id
            ]);
        } else {
            $db->rollback();
            http_response_code(500);
            dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        }
        return;
    }

    if (!$intervention_id || !$equipment_id) {
        http_response_code(400);
        echo json_encode(['error' => 'intervention_id and equipment_id required']);
        return;
    }

    // Validate link_type
    if (!in_array($link_type, ['maintenance', 'service', 'montage'])) {
        $link_type = 'service';
    }

    // Enforce: all equipment on a service order must share the same Objektadresse
    // (see Equipment::getObjectAddressForDocument()) - mirrors the same guard in
    // intervention_equipment.php's backend 'link'/'bulk_link' actions.
    // The order's Objektadresse is fixed (backend only); without one nothing can be added
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $lockedAddressId = Equipment::getInterventionAddressId($db, $intervention_id);
    $candidate = new Equipment($db);
    if ($lockedAddressId <= 0 || $candidate->fetch($equipment_id) <= 0 || (int)$candidate->fk_address !== $lockedAddressId) {
        http_response_code(409);
        echo json_encode(['error' => 'Equipment does not belong to the Objektadresse of this service order']);
        return;
    }

    // The type belongs to the whole order; older orders with different types keep them
    dol_include_once('/equipmentmanager/lib/order_type.lib.php');
    $typeBefore = eqmOrderType($db, 'fichinter', $intervention_id);
    if ($typeBefore !== '' && $typeBefore !== 'mixed') {
        $link_type = $typeBefore; // the PWA cannot change the type of an order
    }

    $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " (fk_intervention, fk_equipment, link_type, date_creation, fk_user_creat)";
    $sql .= " VALUES (";
    $sql .= (int)$intervention_id.",";
    $sql .= (int)$equipment_id.",";
    $sql .= "'".$db->escape($link_type)."',";
    $sql .= "'".$db->idate(dol_now())."',";
    $sql .= (int)$user->id;
    $sql .= ")";

    $resql = $db->query($sql);

    if ($resql) {
        if ($typeBefore !== 'mixed') {
            eqmSetOrderType($db, 'fichinter', $intervention_id, $link_type);
        }
        dol_include_once('/equipmentmanager/lib/new_equipment.lib.php');
        eqmWriteNewEquipmentPdf($db, $intervention_id);
        echo json_encode([
            'status' => 'ok',
            'message' => 'Equipment linked',
            'intervention_id' => $intervention_id,
            'equipment_id' => $equipment_id,
            'link_type' => $link_type
        ]);
    } else {
        // Check if duplicate
        if ($db->lasterrno() == 1062) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Equipment already linked'
            ]);
        } else {
            http_response_code(500);
            dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        }
    }
}

/** Order type of a service order ('', 'mixed' or the type) */
function eqmApiOrderType($interventionId)
{
    global $db;
    dol_include_once('/equipmentmanager/lib/order_type.lib.php');
    return eqmOrderType($db, 'fichinter', (int) $interventionId);
}

/**
 * GET  /followup-order/{id} - equipment at the Objektadresse of the order
 * POST /followup-order      - additional work: a new draft order (the office adds the prices and
 *                             invoices it) and from it the service order with the same customer,
 *                             address, contacts and date, the current user as technician
 */
function handleFollowUpOrder($method, $parts, $input)
{
    global $db, $user, $langs, $conf;

    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    if (!eqmUserMayCreateFollowUp($user)) denyAccess();
    $sourceId = (int) ($method === 'POST' ? ($input['intervention_id'] ?? 0) : ($parts[1] ?? 0));
    if (!$sourceId || !eqmUserCanAccessIntervention($db, $user, $sourceId)) denyAccess();

    require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    dol_include_once('/equipmentmanager/lib/order_type.lib.php');

    $source = new Fichinter($db);
    if ($source->fetch($sourceId) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Intervention not found']);
        return;
    }
    $addressId = (int) Equipment::getInterventionAddressId($db, $sourceId);

    $equipment = [];
    if ($addressId > 0) {
        $res = $db->query("SELECT rowid, equipment_number, label, location_note FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment"
            ." WHERE fk_address = ".$addressId." AND entity IN (".getEntity('equipmentmanager').") ORDER BY equipment_number");
        while ($res && ($o = $db->fetch_object($res))) {
            $equipment[(int) $o->rowid] = ['id' => (int) $o->rowid, 'ref' => $o->equipment_number, 'label' => $o->label, 'location' => $o->location_note];
        }
    }

    if ($method !== 'POST') {
        echo json_encode(['status' => 'ok', 'source_ref' => $source->ref, 'equipment' => array_values($equipment)]);
        return;
    }

    $type = (string) ($input['type'] ?? '');
    $short = trim(strip_tags((string) ($input['description'] ?? '')));
    $text = trim(strip_tags((string) ($input['note_public'] ?? '')));
    if (!isset(eqmOrderTypes()[$type]) || $short === '' || $text === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Auftragsart, Kurzbeschreibung und Beschreibung sind nötig']);
        return;
    }
    $selected = array_values(array_unique(array_map('intval', (array) ($input['equipment_ids'] ?? []))));
    foreach ($selected as $eqId) {
        if (!isset($equipment[$eqId])) {
            http_response_code(409);
            echo json_encode(['error' => 'Equipment does not belong to the Objektadresse of this service order']);
            return;
        }
    }

    // A repeated request (double tap, lost answer) returns the order already created
    $marker = 'PWA-Zusatzauftrag '.preg_replace('/[^a-z0-9]/i', '', (string) ($input['request_id'] ?? ''));
    if (strlen($marker) > 24) {
        $res = $db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX."fichinter WHERE import_key = '".$db->escape(substr(md5($marker), 0, 14))."'");
        if ($res && ($o = $db->fetch_object($res))) {
            echo json_encode(['status' => 'ok', 'id' => (int) $o->rowid, 'ref' => $o->ref]);
            return;
        }
    }

    // Releasing and reopening gives both documents their final number. Technicians have no
    // backend rights for that, so it is done with these two rights for this request only.
    $actor = new User($db);
    $actor->fetch($user->id);
    $actor->loadRights();
    $actor->rights->commande = (object) array('creer' => 1, 'order_advance' => (object) array('validate' => 1));
    $actor->rights->ficheinter = (object) array('lire' => 1, 'creer' => 1, 'ficheinter_advance' => (object) array('validate' => 1));

    $db->begin();

    // As in the office: first the order, then the service order made from it
    require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
    $note = 'Zusatzauftrag zu '.$source->ref.', in der PWA angelegt von '.$user->getFullName($langs)
        .'. Vor der Abrechnung prüfen (Anfahrt nicht doppelt berechnen).';
    $order = new Commande($db);
    $order->socid = $source->socid;
    $order->fk_project = $source->fk_project;
    $order->date = dol_now();
    $order->note_public = $text;
    $order->note_private = $short."\n".$note;
    $order->array_options = array('options_'.EQM_ORDER_TYPE_FIELD => $type);
    if ($addressId > 0) {
        $order->array_options['options_'.Equipment::DOC_ADDRESS_FIELD] = $addressId;
    }
    if ($order->create($user) <= 0) {
        $db->rollback();
        dol_syslog('followup-order (order): '.$order->error.' '.$db->lasterror(), LOG_ERR);
        http_response_code(500);
        echo json_encode(['error' => 'Zusatzauftrag konnte nicht angelegt werden']);
        return;
    }
    $orderId = (int) $order->id;
    // Released only for the number; it goes back to draft for the office to add the prices
    $order->fetch($orderId);
    if ($order->valid($actor) <= 0 || $order->setDraft($actor) <= 0) {
        $db->rollback();
        dol_syslog('followup-order (number of order): '.$order->error.' '.$db->lasterror(), LOG_ERR);
        http_response_code(500);
        echo json_encode(['error' => 'Zusatzauftrag konnte nicht angelegt werden']);
        return;
    }

    $new = new Fichinter($db);
    $new->socid = $source->socid;
    $new->fk_project = $source->fk_project;
    $new->entity = $conf->entity;
    $new->description = dol_trunc($short, 250, 'right', 'UTF-8', 1);
    $new->note_public = $text;
    $new->note_private = $note;
    $new->model_pdf = 'equipmentmanager';
    $ok = $new->create($user) > 0;
    $newId = (int) $new->id;

    // Same date as the order it was created from
    if ($ok) {
        $db->query("UPDATE ".MAIN_DB_PREFIX."fichinter AS n, ".MAIN_DB_PREFIX."fichinter AS s SET n.dateo = COALESCE(s.dateo, NOW()), n.datee = s.datee,"
            ." n.import_key = '".$db->escape(substr(md5($marker), 0, 14))."' WHERE n.rowid = ".$newId." AND s.rowid = ".$sourceId);
        if ($addressId > 0) {
            $ok = Equipment::setInterventionAddressId($db, $newId, $addressId, $user);
        }
    }
    if ($ok) {
        foreach ((array) $source->liste_contact(-1, 'external') as $contact) {
            $new->add_contact($contact['id'], $contact['code'], 'external');
        }
        $ok = $new->add_contact($user->id, 'INTERVENING', 'internal') >= 0;
    }
    if ($ok) {
        $ok = $new->add_object_linked('commande', $orderId) > 0;
        $new->add_object_linked('fichinter', $sourceId);
        foreach ($selected as $eqId) {
            $ok = $ok && $db->query("INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_link"
                ." (fk_intervention, fk_equipment, link_type, date_creation, fk_user_creat)"
                ." VALUES (".$newId.", ".$eqId.", '".$db->escape($type)."', '".$db->idate(dol_now())."', ".((int) $user->id).")");
            $ok = $ok && $db->query("INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_commande_equipment"
                ." (fk_commande, fk_equipment, link_type, date_creation, fk_user_creat)"
                ." VALUES (".$orderId.", ".$eqId.", '".$db->escape($type)."', '".$db->idate(dol_now())."', ".((int) $user->id).")");
        }
    }
    if ($ok) {
        $ok = eqmSetOrderType($db, 'fichinter', $newId, $type);
    }
    // Same for the service order: final number, then open for the technician
    if ($ok) {
        $new->fetch($newId);
        $new->fetch_thirdparty();
        $ok = $new->setValid($actor) > 0 && $new->setDraft($actor) > 0;
        if ($ok) {
            $new->fetch($newId);
        }
    }
    if (!$ok) {
        $db->rollback();
        dol_syslog('followup-order: '.$new->error.' '.$db->lasterror(), LOG_ERR);
        http_response_code(500);
        echo json_encode(['error' => 'Zusatzauftrag konnte nicht angelegt werden']);
        return;
    }
    $db->commit();

    dol_include_once('/equipmentmanager/class/outlookcalendar.class.php');
    EqmOutlookCalendar::queue($db, $newId);

    echo json_encode(['status' => 'ok', 'id' => $newId, 'ref' => $new->ref]);
}

/**
 * Get the fichinter document output directory
 */
/**
 * Release state as the PWA uses it (signed_status 0 = editable, 1 = released for
 * signature, 3 = signed), derived consistently from Dolibarr's own status: an order set
 * back to draft in the backend ("Ändern") is editable again, an order validated in the
 * backend is released. A signature is never discarded.
 *
 * @param int $fkStatut Dolibarr status (0 draft, 1 validated, 2 billed, 3 closed)
 * @param int $signedStatus Stored signed_status
 * @return int
 */
function eqmEffectiveSignedStatus($fkStatut, $signedStatus)
{
    $fkStatut = (int) $fkStatut;
    $signedStatus = (int) $signedStatus;
    if ($signedStatus >= 3) {
        return 3;
    }
    if ($fkStatut === 0) {
        return 0;
    }
    if ($fkStatut >= 1 && $fkStatut < 3) {
        return max(1, $signedStatus);
    }
    return $signedStatus;
}

/**
 * Date an order was finished, for the "Erledigt" list: the customer signature time
 * (newest signatures/YYYYmmddHHMMSS_signature.png in the order's document folder),
 * otherwise - for orders closed in the backend without signature - the last change.
 * Dolibarr itself does not store a signature date for interventions.
 *
 * @param object $obj Row of the intervention list query (ref, status, signed_status, tms, date_valid, datec)
 * @return string|null 'YYYY-MM-DD HH:MM:SS' or null for unfinished orders
 */
function eqmInterventionSignedDate($obj)
{
    $finished = ((int) $obj->status >= 3) || ((int) $obj->signed_status >= 3);
    if (!$finished) {
        return null;
    }
    $dir = getFichinterDocDir().'/'.dol_sanitizeFileName($obj->ref).'/signatures';
    $newest = '';
    foreach (glob($dir.'/*_signature.png') ?: [] as $file) {
        $name = basename($file);
        if (preg_match('/^(\d{14})_signature\.png$/', $name, $m) && $m[1] > $newest) {
            $newest = $m[1];
        }
    }
    if ($newest !== '') {
        return substr($newest, 0, 4).'-'.substr($newest, 4, 2).'-'.substr($newest, 6, 2).' '
            .substr($newest, 8, 2).':'.substr($newest, 10, 2).':'.substr($newest, 12, 2);
    }
    return $obj->tms ?: ($obj->date_valid ?: $obj->datec);
}

function getFichinterDocDir() {
    global $conf, $dolibarr_main_data_root;

    // Method 1: Try $conf->fichinter->dir_output
    if (!empty($conf->fichinter->dir_output)) {
        return $conf->fichinter->dir_output;
    }

    // Method 2: Build from DOL_DATA_ROOT constant
    if (defined('DOL_DATA_ROOT') && DOL_DATA_ROOT) {
        return DOL_DATA_ROOT . '/ficheinter';
    }

    // Method 3: Try global $dolibarr_main_data_root from conf.php
    if (!empty($dolibarr_main_data_root)) {
        return $dolibarr_main_data_root . '/ficheinter';
    }

    // Method 4: Try to read from conf.php directly
    $confFile = DOL_DOCUMENT_ROOT . '/conf/conf.php';
    if (file_exists($confFile)) {
        include $confFile;
        if (!empty($dolibarr_main_data_root)) {
            return $dolibarr_main_data_root . '/ficheinter';
        }
    }

    // Last fallback - common Dolibarr document paths
    $possiblePaths = [
        '/var/lib/dolibarr/documents/ficheinter',
        '/home/dolibarr/documents/ficheinter',
        dirname(DOL_DOCUMENT_ROOT) . '/documents/ficheinter'
    ];

    foreach ($possiblePaths as $path) {
        if (is_dir($path) || is_dir(dirname($path))) {
            return $path;
        }
    }

    return '/var/lib/dolibarr/documents/ficheinter';
}

/**
 * Generate PDF for intervention using EquipmentManager template
 */
function generateInterventionPDF($fichinter, $user) {
    global $conf, $langs, $db;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';

    // Always use EquipmentManager PDF template for proper equipment details and technician signature
    $modele = 'equipmentmanager';

    // Refetch to ensure we have latest data
    $fichinter->fetch($fichinter->id);
    $fichinter->fetch_thirdparty();
    $fichinter->fetch_lines();

    $outputlangs = $langs;
    if (!empty($conf->global->MAIN_MULTILANGS) && !empty($fichinter->thirdparty->default_lang)) {
        $outputlangs = new Translate("", $conf);
        $outputlangs->setDefaultLang($fichinter->thirdparty->default_lang);
    }
    $outputlangs->loadLangs(array("main", "interventions", "companies", "equipmentmanager@equipmentmanager"));

    $docDir = getFichinterDocDir();
    $result = $fichinter->generateDocument($modele, $outputlangs);

    return $result > 0;
}

/**
 * Regenerate all completed checklist PDFs for an intervention
 * Called after intervention validation to update filenames with new reference
 * Also cleans up old checklist PDFs
 */
function regenerateChecklistPDFs($fichinter, $user, $langs) {
    global $db, $conf;

    dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');
    dol_include_once('/equipmentmanager/class/checklistresult.class.php');
    dol_include_once('/equipmentmanager/class/checklisttemplate.class.php');
    dol_include_once('/equipmentmanager/class/equipment.class.php');

    $regenerated = 0;

    // Get document directory for this intervention
    $doc_dir = $conf->ficheinter->dir_output.'/'.dol_sanitizeFileName($fichinter->ref);

    // Delete old checklist PDFs (Checkliste_*.pdf and Checklist_*.pdf patterns)
    if (is_dir($doc_dir)) {
        $old_files = glob($doc_dir.'/Checkliste_*.pdf');
        $old_files = array_merge($old_files, glob($doc_dir.'/Checklist_*.pdf'));
        $old_files = array_merge($old_files, glob($doc_dir.'/Checklisten_*.pdf'));
        foreach ($old_files as $old_file) {
            @unlink($old_file);
        }
    }

    // Find all completed checklists for this intervention
    $sql = "SELECT cr.rowid as checklist_id, cr.fk_equipment, cr.fk_template";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_results cr";
    $sql .= " WHERE cr.fk_intervention = ".(int)$fichinter->id;
    $sql .= " AND cr.status = 1"; // Only completed checklists

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            // Load checklist
            $checklist = new ChecklistResult($db);
            $checklist->fetch($obj->checklist_id);
            $checklist->fetchItemResults();

            // Load equipment
            $equipment = new Equipment($db);
            $equipment->fetch($obj->fk_equipment);

            // Load template
            $template = new ChecklistTemplate($db);
            $template->fetch($obj->fk_template);
            $template->fetchSectionsWithItems();

            // Regenerate PDF
            $pdf_gen = new pdf_checklist($db);
            $result = $pdf_gen->write_file($checklist, $equipment, $template, $fichinter, $user, $langs, false);

            if ($result) {
                $regenerated++;
            }
        }
        $db->free($resql);
    }

    return $regenerated;
}

/**
 * Attachments for the service report email (PWA): the report itself (signed preferred,
 * always attached), the combined checklists (preselected), the acceptance protocol, the
 * completion notice and photos or videos added to the order (selectable).
 * Nothing else is offered or sent, in particular not the internal defect list and not the
 * defect photos of the entries (already printed in the report).
 *
 * @param Fichinter $fichinter Service order
 * @return array{report: array|null, documents: array<int,array>}
 */
function getEmailAttachmentCandidates($fichinter) {
    global $db;

    $refSafe = dol_sanitizeFileName($fichinter->ref);
    $refDir  = getFichinterDocDir() . '/' . $refSafe . '/';

    $report = null;
    foreach ([$refSafe . '_signed.pdf', $refSafe . '.pdf'] as $name) {
        if (is_file($refDir . $name)) {
            $report = ['name' => $name, 'path' => $refDir . $name, 'mime' => 'application/pdf'];
            break;
        }
    }

    $documents = [];
    $addFile = function ($name, $mime, $checked) use (&$documents, $refDir) {
        $documents[] = ['name' => $name, 'path' => $refDir . $name, 'mime' => $mime, 'size' => filesize($refDir . $name), 'checked' => $checked];
    };

    // Documents of the module (in this order), only the checklists are preselected
    foreach (['Abnahmeprotokoll_', 'Fertigstellungsmitteilung_', 'Checklisten_'] as $prefix) {
        if (is_file($refDir . $prefix . $refSafe . '.pdf')) {
            $addFile($prefix . $refSafe . '.pdf', 'application/pdf', $prefix === 'Checklisten_');
        }
    }

    // Defect photos of the entries are printed in the report: not offered again
    $reportPhotos = [];
    $resPhotos = $db->query("SELECT photo FROM " . MAIN_DB_PREFIX . "equipmentmanager_intervention_detail"
        . " WHERE fk_intervention = " . (int)$fichinter->id . " AND photo IS NOT NULL AND photo <> ''");
    if ($resPhotos) {
        while ($objPhoto = $db->fetch_object($resPhotos)) {
            $reportPhotos[] = (string)$objPhoto->photo;
        }
    }

    // Photos and videos added to the order, by name
    $media = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'heic' => 'image/heic',
        'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'm4v' => 'video/x-m4v',
    ];
    if (is_dir($refDir)) {
        $files = scandir($refDir);
        natcasesort($files);
        foreach ($files as $file) {
            if ($file === '' || $file[0] === '.' || !is_file($refDir . $file)) continue;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (isset($media[$ext]) && !in_array($file, $reportPhotos, true)) {
                $addFile($file, $media[$ext], false);
            }
        }
    }

    return ['report' => $report, 'documents' => $documents];
}

/**
 * Get list of documents/PDFs/images for intervention
 */
function getInterventionDocuments($fichinter) {
    global $conf;

    $documents = [];

    // Get the upload directory for this intervention
    $upload_dir = getFichinterDocDir() . '/' . $fichinter->ref;

    // Build base URL for document access (relative to Dolibarr root)
    $baseUrl = dol_buildpath('/document.php', 1);

    // Allowed file extensions
    $pdfExtensions = ['pdf'];
    $imageExtensions = ['jpg', 'jpeg', 'png', 'gif'];
    $videoExtensions = ['mp4', 'mov', 'm4v'];

    if (is_dir($upload_dir)) {
        // Scan directory for files
        $files = scandir($upload_dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;

            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $filepath = $upload_dir . '/' . $file;

            if (in_array($ext, $pdfExtensions)) {
                $documents[] = [
                    'name' => $file,
                    'size' => filesize($filepath),
                    'date' => filemtime($filepath),
                    'url' => $baseUrl . '?modulepart=fichinter&file=' . urlencode($fichinter->ref . '/' . $file),
                    'type' => 'pdf'
                ];
            } elseif (in_array($ext, $imageExtensions)) {
                $documents[] = [
                    'name' => $file,
                    'size' => filesize($filepath),
                    'date' => filemtime($filepath),
                    'url' => $baseUrl . '?modulepart=fichinter&file=' . urlencode($fichinter->ref . '/' . $file),
                    'type' => 'image'
                ];
            } elseif (in_array($ext, $videoExtensions)) {
                $documents[] = [
                    'name' => $file,
                    'size' => filesize($filepath),
                    'date' => filemtime($filepath),
                    'url' => $baseUrl . '?modulepart=fichinter&file=' . urlencode($fichinter->ref . '/' . $file),
                    'type' => 'video'
                ];
            }
        }

        // Also check for signatures
        $sigDir = $upload_dir . '/signatures';
        if (is_dir($sigDir)) {
            $sigFiles = scandir($sigDir);
            foreach ($sigFiles as $file) {
                if ($file === '.' || $file === '..') continue;
                if (pathinfo($file, PATHINFO_EXTENSION) === 'png') {
                    $filepath = $sigDir . '/' . $file;
                    $documents[] = [
                        'name' => 'Unterschrift: ' . $file,
                        'size' => filesize($filepath),
                        'date' => filemtime($filepath),
                        'url' => $baseUrl . '?modulepart=fichinter&file=' . urlencode($fichinter->ref . '/signatures/' . $file),
                        'type' => 'signature'
                    ];
                }
            }
        }
    }

    // Sort by date descending
    usort($documents, function($a, $b) {
        return $b['date'] - $a['date'];
    });

    return $documents;
}

/**
 * Generate Acceptance Protocol PDF for an intervention
 * Creates Abnahmeprotokoll_REF.pdf in the intervention documents folder
 *
 * @param Fichinter $fichinter Intervention object (already fetched with thirdparty)
 * @param User $user Current user
 * @return string|false PDF filename on success, false on failure
 */
function generateAcceptanceProtocol($fichinter, $user) {
    global $db, $langs;

    // Same letterhead as the completion notice (class/pdf_emletter.class.php)
    dol_include_once('/equipmentmanager/class/pdf_acceptanceprotocol.class.php');
    $generator = new pdf_acceptanceprotocol($db);
    $file = $generator->write_file($fichinter, $user, $langs);
    if ($file === false) {
        dol_syslog('generateAcceptanceProtocol: '.$generator->error, LOG_ERR);
    }

    return $file ? basename($file) : false;
}

/**
 * Process signature for intervention (shared logic for sync and direct signature endpoint)
 * Uses EquipmentManager PDF template with technician signature and adds customer signature
 *
 * @param int $intervention_id Intervention ID
 * @param string $signatureData Base64 encoded signature image
 * @param string $signerName Name of signer
 * @return array Result with success, signed_pdf, error keys
 */
function processSignature($intervention_id, $signatureData, $signerName) {
    global $db, $user, $conf, $langs;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';

    // Load intervention
    $fichinter = new Fichinter($db);
    if ($fichinter->fetch($intervention_id) <= 0) {
        return ['success' => false, 'error' => 'Intervention not found'];
    }

    $res = $db->query("SELECT signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".(int)$intervention_id);
    $row = $res ? $db->fetch_object($res) : null;
    if (!$row || (int)$row->signed_status >= 3) {
        return ['success' => false, 'error' => 'Der Auftrag ist bereits unterschrieben'];
    }

    // Decode signature (may include data:image/png;base64, prefix)
    if (strpos($signatureData, 'base64,') !== false) {
        $signatureData = explode('base64,', $signatureData)[1];
    }
    $signatureImage = base64_decode($signatureData);

    if (!$signatureImage) {
        return ['success' => false, 'error' => 'Invalid signature data'];
    }

    // Get document directory - use Dolibarr's standard path
    $upload_dir = !empty($conf->ficheinter->multidir_output[$fichinter->entity])
        ? $conf->ficheinter->multidir_output[$fichinter->entity]
        : $conf->ficheinter->dir_output;
    $upload_dir .= '/' . dol_sanitizeFileName($fichinter->ref) . '/';

    // Create signatures directory
    $signatures_dir = $upload_dir . 'signatures/';

    // Ensure directories exist
    if (!is_dir($upload_dir)) {
        dol_mkdir($upload_dir);
    }
    if (!is_dir($signatures_dir)) {
        dol_mkdir($signatures_dir);
    }

    // Save signature file
    $date = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
    $filename = $date . '_signature.png';
    $filepath = $signatures_dir . $filename;

    if (file_put_contents($filepath, $signatureImage) === false) {
        return ['success' => false, 'error' => 'Failed to save signature file'];
    }

    $signerIp = getUserRemoteIP();
    $signedPdfFile = null;

    // Always regenerate the PDF using EquipmentManager template (includes technician signature)
    $modele = 'equipmentmanager';
    $fichinter->fetch_thirdparty();
    $fichinter->fetch_lines();
    $outputlangs = $langs;
    $outputlangs->loadLangs(array("main", "interventions", "companies", "equipmentmanager@equipmentmanager"));
    $fichinter->generateDocument($modele, $outputlangs);

    // Read dynamic signature Y position written by PDF template (sigpos sidecar)
    $sigposFile = $upload_dir . dol_sanitizeFileName($fichinter->ref) . '.sigpos.json';
    $sigposData = file_exists($sigposFile) ? json_decode(file_get_contents($sigposFile), true) : null;

    // Now create signed version with customer signature
    $sourcefile = $upload_dir . dol_sanitizeFileName($fichinter->ref) . ".pdf";
    $newpdffilename = $upload_dir . dol_sanitizeFileName($fichinter->ref) . "_signed.pdf";

    if (dol_is_file($sourcefile)) {
        try {
            // Build the new PDF with customer signature
            $pdf = pdf_getInstance();
            if (class_exists('TCPDF')) {
                $pdf->setPrintHeader(false);
                $pdf->setPrintFooter(false);
            }
            $pdf->SetFont(pdf_getPDFFont($langs));

            if (getDolGlobalString('MAIN_DISABLE_PDF_COMPRESSION')) {
                $pdf->SetCompression(false);
            }

            $pagecount = $pdf->setSourceFile($sourcefile);

            $s = array();
            for ($i = 1; $i < ($pagecount + 1); $i++) {
                $tppl = $pdf->importPage($i);
                $s = $pdf->getTemplatesize($tppl);
                $pdf->AddPage($s['h'] > $s['w'] ? 'P' : 'L');
                $pdf->useTemplate($tppl);
            }

            // Add customer signature on last page - RIGHT signature box
            // EquipmentManager PDF has signature boxes at FIXED position:
            // Y = page_height - 67mm (230mm on A4)
            // Left box (technician): X=10, Right box (customer): X=page_width - 10 - 80
            // Box dimensions: 80mm wide, 25mm tall, with 5mm label above
            $default_font_size = pdf_getPDFFontSize($langs);
            $default_font = pdf_getPDFFont($langs);

            // Page dimensions - must match EquipmentManager template
            $marge_droite = 10;
            $boxWidth = 80;
            $boxHeight = 25;
            $rightX = $s['w'] - $marge_droite - $boxWidth;

            // Y position from sidecar written by PDF template; fallback to legacy fixed position
            $signatureBoxY = ($sigposData && isset($sigposData['y'])) ? (float)$sigposData['y'] : $s['h'] - 67;
            // The box starts 5mm below the label
            $boxStartY = $signatureBoxY + 5;

            // Customer signature image - fit within right box with padding
            $padding = 2;
            $sigMaxWidth = $boxWidth - (2 * $padding);
            $sigMaxHeight = $boxHeight - (2 * $padding);

            // Get image dimensions to maintain aspect ratio
            $imageInfo = getimagesize($filepath);
            if ($imageInfo !== false) {
                $imgWidth = $imageInfo[0];
                $imgHeight = $imageInfo[1];
                $aspectRatio = $imgWidth / $imgHeight;

                // Calculate dimensions to fit within the box
                if ($sigMaxWidth / $sigMaxHeight > $aspectRatio) {
                    $finalHeight = $sigMaxHeight;
                    $finalWidth = $sigMaxHeight * $aspectRatio;
                } else {
                    $finalWidth = $sigMaxWidth;
                    $finalHeight = $sigMaxWidth / $aspectRatio;
                }

                // Center the image within the right box
                $sigX = $rightX + ($boxWidth - $finalWidth) / 2;
                $sigY = $boxStartY + ($boxHeight - $finalHeight) / 2;

                // Insert the customer signature image
                $pdf->Image($filepath, $sigX, $sigY, $finalWidth, $finalHeight, 'PNG');
            }

            // Add signature text below the customer box
            $pdf->SetXY($rightX, $boxStartY + $boxHeight + 2);
            $pdf->SetFont($default_font, '', $default_font_size - 2);
            $pdf->SetTextColor(80, 80, 80);
            $signatureText = dol_print_date(dol_now(), "day", false, $langs, true);
            if ($signerName) {
                $signatureText .= ' - ' . $signerName;
            }
            $pdf->MultiCell($boxWidth, 4, $signatureText, 0, 'C');

            // Save the signed PDF
            $pdf->Output($newpdffilename, "F");

            // Index the new file
            $fichinter->indexFile($newpdffilename, 1);

            $signedPdfFile = basename($newpdffilename);
        } catch (Exception $e) {
            // Continue without signed PDF - signature PNG is still saved
        }
    }

    // Update intervention signed status
    $tmpUser = new User($db);
    $tmpUser->id = $user->id;

    // Use Fichinter's setSignedStatus if available
    if (method_exists($fichinter, 'setSignedStatus')) {
        $result = $fichinter->setSignedStatus($tmpUser, Fichinter::$SIGNED_STATUSES['STATUS_SIGNED_RECEIVER_ONLINE'], 0, 'FICHINTER_MODIFY');
        // Also update online_sign_name and online_sign_ip (setSignedStatus doesn't set these)
        $sqlSignerInfo = "UPDATE ".MAIN_DB_PREFIX."fichinter SET ";
        $sqlSignerInfo .= "online_sign_ip = '".$db->escape($signerIp)."',";
        $sqlSignerInfo .= "online_sign_name = '".$db->escape($signerName)."'";
        $sqlSignerInfo .= " WHERE rowid = ".(int)$intervention_id;
        $db->query($sqlSignerInfo);
    } else {
        // Fallback to direct SQL update
        $sql = "UPDATE ".MAIN_DB_PREFIX."fichinter SET ";
        $sql .= "signed_status = 3,"; // STATUS_SIGNED_RECEIVER_ONLINE
        $sql .= "online_sign_ip = '".$db->escape($signerIp)."',";
        $sql .= "online_sign_name = '".$db->escape($signerName)."'";
        $sql .= " WHERE rowid = ".(int)$intervention_id;
        $result = $db->query($sql) ? 1 : -1;
    }

    if ($result >= 0) {
        // NOTE: Do NOT close the intervention after signature
        // The intervention stays at "validated/released" status (fk_statut = 1)
        // Closing (fk_statut = 3) should happen separately

        // Generate combined checklists PDF if there are completed checklists
        $checklistsPdfFile = null;
        try {
            dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');
            $pdfChecklist = new pdf_checklist($db);
            $checklistFile = $pdfChecklist->write_combined_file($fichinter, $user, $langs, false);
            if ($checklistFile && $checklistFile !== false) {
                $checklistsPdfFile = basename($checklistFile);
            }
        } catch (Exception $e) {
            // Continue without checklists PDF
        }

        // Generate acceptance protocol PDF if there is Montage equipment (or legacy Service equipment with stored acceptance data)
        $acceptanceProtocolFile = null;
        try {
            $acceptanceFile = generateAcceptanceProtocol($fichinter, $user);
            if ($acceptanceFile && $acceptanceFile !== false) {
                $acceptanceProtocolFile = $acceptanceFile;
            }
        } catch (Exception $e) {
            // Continue without acceptance protocol PDF
        }

        return [
            'success' => true,
            'signed_pdf' => $signedPdfFile,
            'signature_file' => $filename,
            'checklists_pdf' => $checklistsPdfFile,
            'acceptance_protocol' => $acceptanceProtocolFile
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to update intervention status',
            'signed_pdf' => $signedPdfFile
        ];
    }
}

/**
 * POST /pwa-token - Generate or refresh PWA authentication token
 * GET /pwa-token - Check if token is valid and get token info
 */
function handlePwaToken($method, $input) {
    global $db, $user;

    if ($method === 'POST') {
        // Generate new token for current user
        // Only works if user is authenticated via session
        if (!$user->id) {
            http_response_code(401);
            echo json_encode(['error' => 'Must be authenticated to generate PWA token']);
            return;
        }

        // Generate secure token
        $token = bin2hex(random_bytes(32)); // 64 character hex token
        $validUntil = time() + (90 * 24 * 3600); // 90 days validity

        // Store token in database
        // First check if table exists, create if not
        createPwaTokenTableIfNeeded($db);

        // Clean up expired tokens for this user (keep valid tokens from other devices)
        $sql = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_pwa_token WHERE fk_user = ".(int)$user->id." AND valid_until < '".$db->idate(dol_now())."'";
        $db->query($sql);

        // Insert new token
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_pwa_token";
        $sql .= " (fk_user, token, valid_until, date_creation, last_use)";
        $sql .= " VALUES (";
        $sql .= (int)$user->id.",";
        $sql .= "'".$db->escape(hash('sha256', $token))."',"; // Store hashed
        $sql .= "'".$db->idate($validUntil)."',";
        $sql .= "'".$db->idate(dol_now())."',";
        $sql .= "'".$db->idate(dol_now())."'";
        $sql .= ")";

        $resql = $db->query($sql);

        if ($resql) {
            echo json_encode([
                'status' => 'ok',
                'token' => $token, // Return plain token (client stores this)
                'valid_until' => $validUntil,
                'user_id' => (int)$user->id,
                'user_login' => $user->login,
                'user_name' => $user->getFullName($GLOBALS['langs'])
            ]);
        } else {
            http_response_code(500);
            dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        }
    } elseif ($method === 'GET') {
        // Check token validity (user must be authenticated somehow)
        echo json_encode([
            'status' => 'ok',
            'authenticated' => true,
            'user_id' => (int)$user->id,
            'user_login' => $user->login
        ]);
    } elseif ($method === 'DELETE') {
        // Revoke current user's PWA token
        if ($user->id) {
            $sql = "DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_pwa_token WHERE fk_user = ".(int)$user->id;
            $db->query($sql);
        }
        echo json_encode(['status' => 'ok', 'message' => 'Token revoked']);
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

/**
 * Validate PWA token and set up user context
 */
function validatePwaToken($token, $db, &$user) {
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    $tokenUser = eqmResolvePwaTokenUser($db, (string) $token, true);
    if ($tokenUser === null) {
        return false;
    }
    $user = $tokenUser;
    return true;
}

/**
 * Create PWA token table if it doesn't exist
 */
function createPwaTokenTableIfNeeded($db) {
    $sql = "CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."equipmentmanager_pwa_token (";
    $sql .= "rowid INT AUTO_INCREMENT PRIMARY KEY,";
    $sql .= "fk_user INT NOT NULL,";
    $sql .= "token VARCHAR(64) NOT NULL,";
    $sql .= "valid_until DATETIME NOT NULL,";
    $sql .= "date_creation DATETIME NOT NULL,";
    $sql .= "last_use DATETIME,";
    $sql .= "UNIQUE KEY uk_token (token),";
    $sql .= "KEY idx_user (fk_user)";
    $sql .= ") ENGINE=InnoDB";

    $db->query($sql);
}

/**
 * GET /checklist/{intervention_id}/{equipment_id} - Get checklist for equipment
 * POST /checklist/{intervention_id}/{equipment_id} - Create/update checklist
 * POST /checklist/{intervention_id}/{equipment_id}/complete - Complete checklist
 * DELETE /checklist/{checklist_id} - Delete checklist
 */
function handleChecklist($method, $parts, $input) {
    global $db, $user, $langs;

    $intervention_id = (int)($parts[1] ?? 0);
    $equipment_id = (int)($parts[2] ?? 0);

    // Handle DELETE by checklist_id
    if ($method === 'DELETE' && $intervention_id > 0 && $equipment_id == 0) {
        $checklist_id = $intervention_id; // In DELETE, first param is checklist_id
        $checklist = new ChecklistResult($db);
        if ($checklist->fetch($checklist_id) > 0) {
            eqmRequireWritable((int)$checklist->fk_intervention);
            $result = $checklist->delete($user);
            if ($result > 0) {
                echo json_encode(['status' => 'ok', 'message' => 'Checklist deleted']);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to delete checklist']);
            }
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Checklist not found']);
        }
        return;
    }

    if (!$intervention_id || !$equipment_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID and Equipment ID required']);
        return;
    }

    if (!userCanAccessIntervention($intervention_id)) denyAccess();

    // Get equipment intervention link ID
    $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " WHERE fk_intervention = ".(int)$intervention_id;
    $sql .= " AND fk_equipment = ".(int)$equipment_id;
    $resql = $db->query($sql);
    $eq_inter_id = 0;
    if ($resql && $db->num_rows($resql)) {
        $obj = $db->fetch_object($resql);
        $eq_inter_id = $obj->rowid;
    }

    if ($method === 'GET') {
        // Get existing checklist
        $checklist = new ChecklistResult($db);
        $hasChecklist = ($checklist->fetchByEquipmentIntervention($equipment_id, $eq_inter_id) > 0);

        if (!$hasChecklist) {
            // Return available template info
            $equipment = new Equipment($db);
            $equipment->fetch($equipment_id);

            $template = new ChecklistTemplate($db);
            $templates = [];

            // Equipment type mapping - some types share the same checklist template
            $type_mapping = array(
                'hold_open' => 'fire_door_fsa',  // Feststellanlage = FSA Template
            );
            $template_type = $equipment->equipment_type;
            if (isset($type_mapping[$template_type])) {
                $template_type = $type_mapping[$template_type];
            }

            // Check for standard template (or mapped template)
            if ($template->fetchByEquipmentType($template_type) > 0) {
                $template->fetchSectionsWithItems();
                $templates[] = formatTemplateForApi($template, $langs);
            }

            // For fire_door, also check FSA variant
            if ($equipment->equipment_type == 'fire_door') {
                $templateFsa = new ChecklistTemplate($db);
                if ($templateFsa->fetchByEquipmentType('fire_door_fsa') > 0) {
                    $templateFsa->fetchSectionsWithItems();
                    $templates[] = formatTemplateForApi($templateFsa, $langs);
                }
            }

            echo json_encode([
                'status' => 'ok',
                'has_checklist' => false,
                'available_templates' => $templates,
                'equipment_type' => $equipment->equipment_type
            ]);
            return;
        }

        // Load template and results
        $template = new ChecklistTemplate($db);
        $template->fetch($checklist->fk_template);
        $template->fetchSectionsWithItems();
        $checklist->fetchItemResults();

        echo json_encode([
            'status' => 'ok',
            'has_checklist' => true,
            'checklist' => [
                'id' => (int)$checklist->id,
                'ref' => $checklist->ref,
                'status' => (int)$checklist->status,
                'passed' => $checklist->passed,
                'work_date' => $checklist->work_date ? dol_print_date($checklist->work_date, 'dayrfc') : null,
                'date_completion' => $checklist->date_completion ? dol_print_date($checklist->date_completion, 'dayrfc') : null
            ],
            'template' => formatTemplateForApi($template, $langs),
            'results' => $checklist->item_results
        ]);

    } elseif ($method === 'POST') {
        eqmRequireWritable($intervention_id);
        if (!$eq_inter_id) denyAccess();
        // Check for complete action
        if (isset($parts[3]) && $parts[3] === 'complete') {
            $checklist_id = (int)($input['checklist_id'] ?? 0);
            $checklist = new ChecklistResult($db);

            if ($checklist->fetch($checklist_id) <= 0 || (int)$checklist->fk_intervention !== $intervention_id) {
                http_response_code(404);
                echo json_encode(['error' => 'Checklist not found']);
                return;
            }

            // Save all items first
            if (!empty($input['items'])) {
                foreach ($input['items'] as $item_id => $item_data) {
                    $answer = $item_data['answer'] ?? '';
                    $answer_text = $item_data['answer_text'] ?? '';
                    $note = $item_data['note'] ?? '';
                    $photo = $item_data['photo'] ?? '';
                    $checklist->saveItemResult($item_id, $answer, $answer_text, $note, $photo);
                }
            }

            // Complete checklist
            $result = $checklist->complete($user);

            if ($result > 0) {
                // Auto-generate PDF and link to intervention
                $pdf_generated = false;
                $pdf_error = '';

                try {
                    dol_include_once('/equipmentmanager/class/pdf_checklist.class.php');
                    dol_include_once('/fichinter/class/fichinter.class.php');

                    // Fetch equipment
                    $equipment_obj = new Equipment($db);
                    $equipment_obj->fetch($checklist->fk_equipment);

                    // Fetch template with sections
                    $template = new ChecklistTemplate($db);
                    $template->fetch($checklist->fk_template);
                    $template->fetchSectionsWithItems();

                    // Fetch intervention
                    $intervention = new Fichinter($db);
                    $intervention->fetch($checklist->fk_intervention);

                    // Generate PDF (not preview mode - save to documents)
                    $pdf = new pdf_checklist($db);
                    $pdf_result = $pdf->write_file($checklist, $equipment_obj, $template, $intervention, $user, $langs, false);

                    if ($pdf_result && $pdf_result !== 'preview') {
                        $pdf_generated = true;
                    } else {
                        $pdf_error = 'PDF generation returned no file';
                    }
                } catch (Exception $e) {
                    $pdf_error = $e->getMessage();
                }

                echo json_encode([
                    'status' => 'ok',
                    'message' => 'Checklist completed',
                    'passed' => $checklist->passed,
                    'pdf_generated' => $pdf_generated,
                    'pdf_error' => $pdf_error
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to complete checklist']);
            }
            return;
        }

        // Create new checklist or update existing
        $checklist = new ChecklistResult($db);
        $isNew = ($checklist->fetchByEquipmentIntervention($equipment_id, $eq_inter_id) <= 0);

        if ($isNew) {
            // Create new checklist
            $template_type = $input['template_type'] ?? '';

            if (empty($template_type)) {
                // Get default template for equipment type
                $equipment = new Equipment($db);
                $equipment->fetch($equipment_id);
                $template_type = $equipment->equipment_type;
            }

            // Equipment type mapping - some types share the same checklist template
            $type_mapping = array(
                'hold_open' => 'fire_door_fsa',  // Feststellanlage = FSA Template
            );
            if (isset($type_mapping[$template_type])) {
                $template_type = $type_mapping[$template_type];
            }

            $template = new ChecklistTemplate($db);
            if ($template->fetchByEquipmentType($template_type) <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Template not found for type: '.$template_type]);
                return;
            }

            $checklist->fk_template = $template->id;
            $checklist->fk_equipment = $equipment_id;
            $checklist->fk_intervention = $intervention_id;
            $checklist->fk_equipment_intervention = $eq_inter_id;
            $checklist->status = 0;
            $checklist->work_date = dol_now();

            $result = $checklist->create($user);

            if ($result <= 0) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to create checklist']);
                return;
            }
        }

        // Save item results
        if (!empty($input['items'])) {
            foreach ($input['items'] as $item_id => $item_data) {
                $answer = $item_data['answer'] ?? '';
                $answer_text = $item_data['answer_text'] ?? '';
                $note = $item_data['note'] ?? '';
                $photo = $item_data['photo'] ?? '';
                $checklist->saveItemResult($item_id, $answer, $answer_text, $note, $photo);
            }
        }

        echo json_encode([
            'status' => 'ok',
            'checklist_id' => (int)$checklist->id,
            'message' => $isNew ? 'Checklist created' : 'Checklist updated'
        ]);
    }
}

/**
 * Format template data for API response
 */
function formatTemplateForApi($template, $langs) {
    $sections = [];

    foreach ($template->sections as $section) {
        $items = [];
        foreach ($section->items as $item) {
            $items[] = [
                'id' => (int)$item->id,
                'code' => $item->code,
                'label' => html_entity_decode($langs->trans($item->label), ENT_QUOTES, 'UTF-8'),
                'label_key' => $item->label,
                'answer_type' => $item->answer_type,
                'threshold_max' => isset($item->threshold_max) ? $item->threshold_max : null,
                'required' => (int)$item->required
            ];
        }

        $sections[] = [
            'id' => (int)$section->id,
            'code' => $section->code,
            'label' => html_entity_decode($langs->trans($section->label), ENT_QUOTES, 'UTF-8'),
            'label_key' => $section->label,
            'items' => $items
        ];
    }

    return [
        'id' => (int)$template->id,
        'equipment_type_code' => $template->equipment_type_code,
        'label' => html_entity_decode($langs->trans($template->label), ENT_QUOTES, 'UTF-8'),
        'label_key' => $template->label,
        'norm_reference' => $template->norm_reference,
        'sections' => $sections
    ];
}

/**
 * GET /equipment/{id} - Get equipment details
 * PUT /equipment/{id} - Update equipment
 */
function handleEquipment($method, $parts, $input) {
    global $db, $user, $langs;

    $equipment_id = (int)($parts[1] ?? 0);

    if (!$equipment_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Equipment ID required']);
        return;
    }

    $equipment = new Equipment($db);
    if ($equipment->fetch($equipment_id) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Equipment not found']);
        return;
    }

    if ($method === 'GET') {
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (!eqmUserCanReadEquipment($db, $user, $equipment_id)) denyAccess();

        // Return equipment details
        // Get equipment type labels
        $type_labels = Equipment::getEquipmentTypesTranslated($db, $langs);

        echo json_encode([
            'status' => 'ok',
            'equipment' => [
                'id' => (int)$equipment->id,
                'ref' => $equipment->equipment_number,
                'label' => $equipment->label,
                'type' => $equipment->equipment_type,
                'type_label' => $type_labels[$equipment->equipment_type] ?? $equipment->equipment_type,
                'manufacturer' => $equipment->manufacturer ?: '',
                'serial_number' => $equipment->serial_number,
                'location' => $equipment->location_note ?: '',
                'door_wings' => $equipment->door_wings ?: '',
                'fk_soc' => (int)$equipment->fk_soc,
                'fk_address' => (int)$equipment->fk_address,
                'battery_install_month' => $equipment->battery_install_month !== null ? (int)$equipment->battery_install_month : null,
                'battery_install_year' => $equipment->battery_install_year !== null ? (int)$equipment->battery_install_year : null,
                'battery_replacement_cycle' => $equipment->battery_replacement_cycle !== null ? (int)$equipment->battery_replacement_cycle : null,
                'fire_protection' => $equipment->fire_protection !== null ? (int)$equipment->fire_protection : null,
                'smoke_detector_install_month' => $equipment->smoke_detector_install_month !== null ? (int)$equipment->smoke_detector_install_month : null,
                'smoke_detector_install_year' => $equipment->smoke_detector_install_year !== null ? (int)$equipment->smoke_detector_install_year : null,
                'smoke_detector_replacement_cycle' => $equipment->smoke_detector_replacement_cycle !== null ? (int)$equipment->smoke_detector_replacement_cycle : null
            ]
        ]);

    } elseif ($method === 'PUT' || $method === 'POST') {
        // Non-admins may only edit equipment linked to one of their own interventions
        if (!$user->admin) {
            dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
            $sqlEqOwn  = "SELECT f.rowid FROM ".MAIN_DB_PREFIX."fichinter f";
            $sqlEqOwn .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il ON il.fk_intervention = f.rowid";
            $sqlEqOwn .= " WHERE il.fk_equipment = ".(int)$equipment_id;
            $sqlEqOwn .= " AND ".eqmInterventionAccessSql($user, 'f');
            $sqlEqOwn .= " LIMIT 1";
            $resEqOwn = $db->query($sqlEqOwn);
            if (!$resEqOwn || $db->num_rows($resEqOwn) == 0) denyAccess();
        }

        // Update equipment - only specific fields allowed from PWA
        $allowed_fields = ['label', 'location_note', 'equipment_type', 'manufacturer', 'door_wings', 'serial_number',
            'battery_install_month', 'battery_install_year', 'battery_replacement_cycle',
            'fire_protection',
            'smoke_detector_install_month', 'smoke_detector_install_year', 'smoke_detector_replacement_cycle'];

        if (array_key_exists('equipment_type', $input) && !array_key_exists((string) $input['equipment_type'], Equipment::getEquipmentTypes($db))) {
            unset($input['equipment_type']);
        }

        foreach ($allowed_fields as $field) {
            if (array_key_exists($field, $input)) {
                $val = $input[$field];
                if (in_array($field, ['label', 'location_note', 'equipment_type', 'manufacturer', 'door_wings', 'serial_number'])) {
                    // Plain text only: these values end up in HTML lists of other users' PWAs
                    $equipment->$field = trim(strip_tags((string) $val));
                } else {
                    // Integer or null fields
                    $equipment->$field = ($val !== null && $val !== '') ? (int)$val : null;
                }
            }
        }

        $result = $equipment->update($user);

        if ($result > 0) {
            echo json_encode([
                'status' => 'ok',
                'message' => 'Equipment updated',
                'equipment_id' => (int)$equipment->id
            ]);
        } else {
            http_response_code(500);
            dol_syslog('API equipment update failed: '.$equipment->error, LOG_ERR);
            echo json_encode(['error' => 'Failed to update equipment']);
        }

    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

/**
 * Handle defect photo upload for checklist items
 * POST /defect-photo/{checklist_id}/{item_id} - Upload photo
 * GET /defect-photo/{checklist_id}/{item_id} - Get photo info
 * GET /defect-photo/{checklist_id}/file/{filename} - Serve photo file directly
 * DELETE /defect-photo/{checklist_id}/{item_id} - Delete photo
 */
function handleDefectPhoto($method, $parts, $input) {
    global $db, $user, $conf;

    $checklist_id = (int)($parts[1] ?? 0);

    // Check for file serving mode: /defect-photo/{checklist_id}/file/{filename}
    if (($parts[2] ?? '') === 'file' && $method === 'GET') {
        $filename = $parts[3] ?? '';
        if (!$checklist_id || !$filename) {
            http_response_code(400);
            echo json_encode(['error' => 'Checklist ID and filename required']);
            return;
        }

        // Sanitize filename
        $filename = basename($filename);

        // Get checklist to find intervention
        $checklist = new ChecklistResult($db);
        if ($checklist->fetch($checklist_id) <= 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Checklist not found']);
            return;
        }

        // Get intervention ref for folder path
        dol_include_once('/fichinter/class/fichinter.class.php');
        $fichinter = new Fichinter($db);

        $sql = "SELECT fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link WHERE rowid = ".(int)$checklist->fk_equipment_intervention;
        $resql = $db->query($sql);
        $intervention_id = 0;
        if ($resql && $db->num_rows($resql)) {
            $obj = $db->fetch_object($resql);
            $intervention_id = $obj->fk_intervention;
        }

        if (!$intervention_id || !userCanAccessIntervention($intervention_id)) denyAccess();
        $fichinter->fetch($intervention_id);

        $docDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($fichinter->ref) . '/defect_photos';
        $filepath = $docDir . '/' . $filename;

        if (file_exists($filepath)) {
            eqmSendPhoto($filepath);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'File not found']);
        }
        return;
    }

    $item_id = (int)($parts[2] ?? 0);

    if (!$checklist_id || !$item_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Checklist ID and Item ID required']);
        return;
    }

    // Get checklist to verify it exists and get intervention info
    $checklist = new ChecklistResult($db);
    if ($checklist->fetch($checklist_id) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Checklist not found']);
        return;
    }

    // Get intervention ref for folder path
    dol_include_once('/fichinter/class/fichinter.class.php');
    $fichinter = new Fichinter($db);

    // Get intervention ID from equipment link
    $sql = "SELECT fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link WHERE rowid = ".(int)$checklist->fk_equipment_intervention;
    $resql = $db->query($sql);
    $intervention_id = 0;
    if ($resql && $db->num_rows($resql)) {
        $obj = $db->fetch_object($resql);
        $intervention_id = $obj->fk_intervention;
    }

    if (!$intervention_id) denyAccess();
    if ($method === 'GET') {
        if (!userCanAccessIntervention($intervention_id)) denyAccess();
    } else {
        eqmRequireWritable($intervention_id);
    }
    $fichinter->fetch($intervention_id);

    // Photo directory: ficheinter/{ref}/defect_photos/
    $docDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($fichinter->ref) . '/defect_photos';

    if ($method === 'POST') {
        // Ensure directory exists
        if (!is_dir($docDir)) {
            dol_mkdir($docDir);
        }

        // Check for base64 image data
        if (!empty($input['image'])) {
            $imageData = $input['image'];

            // Remove data URL prefix if present
            if (strpos($imageData, 'base64,') !== false) {
                $imageData = explode('base64,', $imageData)[1];
            }

            $decoded = base64_decode($imageData);
            if (!$decoded || !eqmIsImage($decoded)) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid image data']);
                return;
            }

            // Detect image type
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->buffer($decoded);
            $extension = 'jpg';
            if ($mimeType === 'image/png') $extension = 'png';
            elseif ($mimeType === 'image/gif') $extension = 'gif';

            // Generate unique filename: defect_{checklist_id}_{item_id}_{timestamp}.jpg
            $timestamp = dol_print_date(dol_now(), "%Y%m%d%H%M%S");
            $filename = "defect_{$checklist_id}_{$item_id}_{$timestamp}.{$extension}";
            $filepath = $docDir . '/' . $filename;

            // Delete old photo if exists
            $pattern = $docDir . "/defect_{$checklist_id}_{$item_id}_*";
            foreach (glob($pattern) as $oldFile) {
                @unlink($oldFile);
            }

            // Save new photo
            if (file_put_contents($filepath, $decoded)) {
                // Update database with photo filename
                $sql = "UPDATE ".MAIN_DB_PREFIX."equipmentmanager_checklist_item_results";
                $sql .= " SET photo = '".$db->escape($filename)."'";
                $sql .= " WHERE fk_checklist_result = ".(int)$checklist_id;
                $sql .= " AND fk_checklist_item = ".(int)$item_id;
                $db->query($sql);

                echo json_encode([
                    'status' => 'ok',
                    'filename' => $filename,
                    'message' => 'Photo uploaded'
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to save photo']);
            }
            return;
        }

        http_response_code(400);
        echo json_encode(['error' => 'No image data received']);

    } elseif ($method === 'GET') {
        // Get photo info
        $sql = "SELECT photo FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_item_results";
        $sql .= " WHERE fk_checklist_result = ".(int)$checklist_id;
        $sql .= " AND fk_checklist_item = ".(int)$item_id;
        $resql = $db->query($sql);

        if ($resql && $db->num_rows($resql)) {
            $obj = $db->fetch_object($resql);
            if (!empty($obj->photo)) {
                $filepath = $docDir . '/' . basename($obj->photo);
                if (file_exists($filepath)) {
                    echo json_encode([
                        'status' => 'ok',
                        'filename' => $obj->photo,
                        'url' => DOL_URL_ROOT . '/document.php?modulepart=ficheinter&file=' . urlencode(dol_sanitizeFileName($fichinter->ref) . '/defect_photos/' . $obj->photo)
                    ]);
                    return;
                }
            }
        }

        echo json_encode([
            'status' => 'ok',
            'filename' => null,
            'url' => null
        ]);

    } elseif ($method === 'DELETE') {
        // Delete photo
        $sql = "SELECT photo FROM ".MAIN_DB_PREFIX."equipmentmanager_checklist_item_results";
        $sql .= " WHERE fk_checklist_result = ".(int)$checklist_id;
        $sql .= " AND fk_checklist_item = ".(int)$item_id;
        $resql = $db->query($sql);

        if ($resql && $db->num_rows($resql)) {
            $obj = $db->fetch_object($resql);
            if (!empty($obj->photo)) {
                $filepath = $docDir . '/' . basename($obj->photo);
                if (file_exists($filepath)) {
                    @unlink($filepath);
                }
            }
        }

        // Clear from database
        $sql = "UPDATE ".MAIN_DB_PREFIX."equipmentmanager_checklist_item_results";
        $sql .= " SET photo = NULL";
        $sql .= " WHERE fk_checklist_result = ".(int)$checklist_id;
        $sql .= " AND fk_checklist_item = ".(int)$item_id;
        $db->query($sql);

        echo json_encode([
            'status' => 'ok',
            'message' => 'Photo deleted'
        ]);

    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

/**
 * Handle entry photo upload and serving
 * POST /entry-photo/{intervention_id}/{entry_id} - Upload photo for entry
 * GET /entry-photo/{intervention_id}/file/{filename} - Serve photo file directly
 */
function handleEntryPhoto($method, $parts, $input) {
    global $db, $conf, $user;

    $intervention_id = (int)($parts[1] ?? 0);

    // POST: Upload photo for entry - /entry-photo/{intervention_id}/{entry_id}
    if ($method === 'POST') {
        $entry_id = (int)($parts[2] ?? 0);

        if (!$intervention_id || !$entry_id) {
            http_response_code(400);
            echo json_encode(['error' => 'Intervention ID and Entry ID required']);
            return;
        }

        // Check for base64 image data
        if (empty($input['image'])) {
            http_response_code(400);
            echo json_encode(['error' => 'No image data provided']);
            return;
        }

        // Get intervention ref for folder path
        dol_include_once('/fichinter/class/fichinter.class.php');
        $fichinter = new Fichinter($db);
        if ($fichinter->fetch($intervention_id) <= 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Intervention not found']);
            return;
        }

        eqmRequireWritable($intervention_id);
        if (eqmEntryOrderId($entry_id) !== $intervention_id) denyAccess();

        // Create directory if needed
        $docDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($fichinter->ref) . '';
        if (!is_dir($docDir)) {
            dol_mkdir($docDir);
        }

        // Decode base64 image
        $imageData = $input['image'];
        if (strpos($imageData, 'data:image') === 0) {
            $imageData = preg_replace('#^data:image/\w+;base64,#i', '', $imageData);
        }
        $imageData = base64_decode($imageData);

        if ($imageData === false || !eqmIsImage($imageData)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid base64 image data']);
            return;
        }

        // Load entry to check for old photo and get equipment
        dol_include_once('/custom/equipmentmanager/class/interventiondetail.class.php');
        dol_include_once('/custom/equipmentmanager/class/equipment.class.php');
        $entry = new InterventionDetail($db);
        $entryLoaded = ($entry->fetch($entry_id) > 0);

        // Delete old photo if exists
        if ($entryLoaded && !empty($entry->photo)) {
            $oldPath = $docDir . '/' . $entry->photo;
            if (file_exists($oldPath)) {
                unlink($oldPath);
            }
        }

        // Get equipment number for filename
        $equipmentNumber = 'unknown';
        if ($entryLoaded && !empty($entry->fk_equipment)) {
            $equipment = new Equipment($db);
            if ($equipment->fetch($entry->fk_equipment) > 0) {
                $equipmentNumber = $equipment->equipment_number ?: $equipment->id;
            }
        }

        // Generate filename: {Intervention_ref}_{Equipment_number}_{date}.jpg
        $timestamp = dol_print_date(dol_now(), '%Y%m%d_%H%M%S');
        $filename = dol_sanitizeFileName($fichinter->ref) . '_' . dol_sanitizeFileName($equipmentNumber) . '_' . $timestamp . '.jpg';
        $filepath = $docDir . '/' . $filename;

        // Save new photo
        if (file_put_contents($filepath, $imageData) === false) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save image']);
            return;
        }

        // Update entry with photo filename
        $sql = "UPDATE ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail";
        $sql .= " SET photo = '".$db->escape($filename)."'";
        $sql .= " WHERE rowid = ".$entry_id;
        $db->query($sql);

        // Add as linked document to the intervention
        require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
        addFileIntoDatabaseIndex($docDir, $filename, $filepath, 'uploaded', 0, $fichinter);

        echo json_encode([
            'success' => true,
            'photo' => $filename
        ]);
        return;
    }

    // GET: Only support file serving: /entry-photo/{intervention_id}/file/{filename}
    if (($parts[2] ?? '') !== 'file' || $method !== 'GET') {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request']);
        return;
    }

    $filename = $parts[3] ?? '';
    if (!$intervention_id || !$filename) {
        http_response_code(400);
        echo json_encode(['error' => 'Intervention ID and filename required']);
        return;
    }

    // Sanitize filename
    $filename = basename($filename);

    // Get intervention ref for folder path
    dol_include_once('/fichinter/class/fichinter.class.php');
    $fichinter = new Fichinter($db);
    if ($fichinter->fetch($intervention_id) <= 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Intervention not found']);
        return;
    }

    if (!userCanAccessIntervention($intervention_id)) denyAccess();

    $docDir = $conf->ficheinter->dir_output . '/' . dol_sanitizeFileName($fichinter->ref) . '';
    $filepath = $docDir . '/' . $filename;

    if (file_exists($filepath)) {
        eqmSendPhoto($filepath);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'File not found']);
    }
}

/**
 * Handle defect materials
 * GET /defect-material/{entry_id} - List materials for an entry
 * POST /defect-material/{entry_id} - Add material to entry (product OR freetext)
 * DELETE /defect-material/{material_id} - Delete material
 */
function handleDefectMaterial($method, $parts, $input) {
    global $db, $user;

    $id = (int)($parts[1] ?? 0);

    // GET - List materials for entry
    if ($method === 'GET' && $id > 0) {
        $order_id = eqmEntryOrderId($id);
        if (!$order_id || !userCanAccessIntervention($order_id)) denyAccess();
        $materials = DefectMaterial::fetchAllForEntry($db, $id);
        $result = array();
        foreach ($materials as $mat) {
            $result[] = array(
                'id' => $mat->id,
                'fk_product' => $mat->fk_product ?: 0,
                'freetext_label' => $mat->freetext_label ?: '',
                'product_ref' => $mat->product_ref,
                'product_label' => $mat->product_label,
                'qty' => intval($mat->qty)
            );
        }
        echo json_encode($result);
        return;
    }

    // POST - Add material (product OR freetext)
    if ($method === 'POST' && $id > 0) {
        $fk_product = (int)($input['fk_product'] ?? 0);
        $freetext_label = trim($input['freetext_label'] ?? '');
        $qty = (int)($input['qty'] ?? 1);

        // v4.3: Either product ID or freetext required
        if ($fk_product <= 0 && empty($freetext_label)) {
            http_response_code(400);
            echo json_encode(['error' => 'Product ID or freetext label required']);
            return;
        }

        $order_id = eqmEntryOrderId($id);
        if (!$order_id) denyAccess();
        eqmRequireWritable($order_id);

        $mat = new DefectMaterial($db);
        $mat->fk_intervention_detail = $id;
        $mat->fk_product = $fk_product > 0 ? $fk_product : 0;
        $mat->freetext_label = $freetext_label;
        $mat->qty = $qty;
        $result = $mat->create($user);

        if ($result > 0) {
            // Reload to get product info
            $mat->fetch($result);
            echo json_encode([
                'id' => $mat->id,
                'fk_product' => $mat->fk_product ?: 0,
                'freetext_label' => $mat->freetext_label ?: '',
                'product_ref' => $mat->product_ref,
                'product_label' => $mat->product_label,
                'qty' => intval($mat->qty)
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to add material']);
        }
        return;
    }

    // DELETE - Remove material
    if ($method === 'DELETE' && $id > 0) {
        $mat = new DefectMaterial($db);
        if ($mat->fetch($id) > 0) {
            // Resolve intervention for ownership check
            $sqlOwnDM = "SELECT d.fk_intervention FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail d WHERE d.rowid = ".(int)$mat->fk_intervention_detail;
            $resOwnDM = $db->query($sqlOwnDM);
            $objOwnDM = $resOwnDM ? $db->fetch_object($resOwnDM) : null;
            if (!$objOwnDM) denyAccess();
            eqmRequireWritable((int)$objOwnDM->fk_intervention);
            $mat->delete($user);
            echo json_encode(['success' => true]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Material not found']);
        }
        return;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
}

/**
 * GET /maintenance-overview - Equipment grouped by object address with maintenance status
 */
function handleMaintenanceOverview($method, $parts, $input) {
    global $db, $langs, $user;

    // Company-wide overview: not for technician accounts
    dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
    if (!eqmUserCanSeeMaintenance($user)) denyAccess();

    if ($method !== 'GET' && $method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Fetch active equipment with address + maintenance info.
    // maint_status: same rule as the backend maintenance overview (Equipment::sqlDueMonth/sqlMaintenanceDone):
    // done = closed order or last maintenance date from one month before to three months after the due month;
    // otherwise overdue/due/soon/future by the due month, which is in the next year for January seen from
    // December and last December seen from January.
    dol_include_once('/equipmentmanager/class/equipment.class.php');
    $cur_year = (int) date('Y');
    $cur_month = (int) date('n');
    $due = Equipment::sqlDueMonth('e', $cur_year, $cur_month, false);
    $first = "DATE('".sprintf('%04d-%02d-01', $cur_year, $cur_month)."')";
    $sql  = "SELECT e.rowid as equipment_id, e.equipment_number, e.label, e.equipment_type,";
    $sql .= " e.maintenance_month, e.last_maintenance_date, e.fk_soc, e.fk_address,";
    $sql .= " s.nom as customer_name, s.address as cust_addr, s.zip as cust_zip, s.town as cust_town,";
    $sql .= " addr_s.nom as addr_name, addr_s.address as addr_street, addr_s.zip as addr_zip, addr_s.town as addr_town,";
    $sql .= " YEAR(".$due.") as due_year,";
    $sql .= " CASE";
    $sql .= "  WHEN e.maintenance_month IS NULL THEN 'none'";
    $sql .= "  WHEN ".Equipment::sqlMaintenanceDone('e', $due)." THEN 'done'";
    $sql .= "  WHEN ".$due." < ".$first." THEN 'overdue'";
    $sql .= "  WHEN ".$due." = ".$first." THEN 'due'";
    $sql .= "  WHEN ".$due." = DATE_ADD(".$first.", INTERVAL 1 MONTH) THEN 'soon'";
    $sql .= "  ELSE 'future'";
    $sql .= " END as maint_status,";
    // Find open maintenance intervention for this equipment
    $sql .= " (SELECT f.rowid FROM ".MAIN_DB_PREFIX."fichinter f";
    $sql .= "  JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il ON il.fk_intervention = f.rowid";
    $sql .= "  WHERE il.fk_equipment = e.rowid AND il.link_type = 'maintenance' AND f.fk_statut IN (0, 1, 2)";
    $sql .= "  ORDER BY f.dateo DESC LIMIT 1) as open_intervention_id,";
    $sql .= " (SELECT f.ref FROM ".MAIN_DB_PREFIX."fichinter f";
    $sql .= "  JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il ON il.fk_intervention = f.rowid";
    $sql .= "  WHERE il.fk_equipment = e.rowid AND il.link_type = 'maintenance' AND f.fk_statut IN (0, 1, 2)";
    $sql .= "  ORDER BY f.dateo DESC LIMIT 1) as open_intervention_ref";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment e";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = e.fk_soc";
    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe addr_s ON addr_s.rowid = e.fk_address";
    $sql .= " WHERE e.status = 1";
    $sql .= " ORDER BY maint_status = 'none', maint_status = 'done',";
    $sql .= "  CASE maint_status WHEN 'overdue' THEN 1 WHEN 'due' THEN 2 WHEN 'soon' THEN 3 WHEN 'future' THEN 4 WHEN 'none' THEN 5 ELSE 6 END,";
    $sql .= "  e.maintenance_month ASC";

    $resql = $db->query($sql);
    if (!$resql) {
        http_response_code(500);
        dol_syslog('API error: '.$db->lasterror(), LOG_ERR); echo json_encode(['error' => 'Database error']);
        return;
    }

    // Group equipment by object address (fk_address) or fallback to customer (fk_soc)
    $groups = [];
    $groupOrder = []; // preserve insertion order with worst status first

    $statusRank = ['overdue' => 1, 'due' => 2, 'soon' => 3, 'future' => 4, 'none' => 5, 'done' => 6];

    while ($obj = $db->fetch_object($resql)) {
        // Build group key and label
        if ($obj->fk_address) {
            $groupKey = 'addr_' . (int)$obj->fk_address;
            $addrLine = trim(($obj->addr_zip ?: '') . ' ' . ($obj->addr_town ?: ''));
            $groupLabel = $obj->addr_name ?: $obj->customer_name;
            if ($addrLine) $groupLabel .= ' — ' . $addrLine;
            $groupAddress = trim(($obj->addr_street ?: '') . ', ' . ($obj->addr_zip ?: '') . ' ' . ($obj->addr_town ?: ''), ', ');
        } else {
            $groupKey = 'soc_' . (int)$obj->fk_soc;
            $groupLabel = $obj->customer_name;
            $addrLine = trim(($obj->cust_zip ?: '') . ' ' . ($obj->cust_town ?: ''));
            if ($addrLine) $groupLabel .= ' — ' . $addrLine;
            $groupAddress = trim(($obj->cust_addr ?: '') . ', ' . ($obj->cust_zip ?: '') . ' ' . ($obj->cust_town ?: ''), ', ');
        }

        if (!isset($groups[$groupKey])) {
            $groups[$groupKey] = [
                'key'       => $groupKey,
                'label'     => $groupLabel,
                'address'   => $groupAddress,
                'worst_status' => 'none',
                'equipment' => []
            ];
            $groupOrder[] = $groupKey;
        }

        // Update worst status for group
        $cur = $statusRank[$groups[$groupKey]['worst_status']] ?? 4;
        $new = $statusRank[$obj->maint_status] ?? 4;
        if ($new < $cur) {
            $groups[$groupKey]['worst_status'] = $obj->maint_status;
        }

        $groups[$groupKey]['equipment'][] = [
            'id'                    => (int)$obj->equipment_id,
            'ref'                   => $obj->equipment_number,
            'label'                 => $obj->label,
            'type'                  => $obj->equipment_type,
            'maint_status'          => $obj->maint_status,
            'maintenance_month'     => $obj->maintenance_month ? (int)$obj->maintenance_month : null,
            'due_year'              => $obj->due_year ? (int)$obj->due_year : null,
            'open_intervention_id'  => $obj->open_intervention_id ? (int)$obj->open_intervention_id : null,
            'open_intervention_ref' => $obj->open_intervention_ref ?: null
        ];
    }

    // Sort groups by worst status
    usort($groupOrder, function($a, $b) use ($groups, $statusRank) {
        $ra = $statusRank[$groups[$a]['worst_status']] ?? 4;
        $rb = $statusRank[$groups[$b]['worst_status']] ?? 4;
        return $ra - $rb;
    });

    $result = [];
    foreach ($groupOrder as $key) {
        $result[] = $groups[$key];
    }

    echo json_encode(['status' => 'ok', 'groups' => $result]);
}
