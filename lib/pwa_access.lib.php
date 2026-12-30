<?php
/**
 * \file       lib/pwa_access.lib.php
 * \ingroup    equipmentmanager
 * \brief      Who may see/edit which service order (fichinter) in the PWA and its PDF endpoints.
 *
 * Full access (read + write): admin, or an internal contact with the role
 * "Beteiligter am Serviceauftrag" (INTERVENING). Being the author of an order does NOT
 * grant PWA access - whoever creates orders in the backend only sees in the PWA those
 * he is assigned to. The PWA order list is limited to assigned orders for everybody,
 * admins included.
 * Read-only access (history): orders sharing the Objektadresse with an order the user has full access to.
 */

/**
 * SQL condition: user is internal contact with the role INTERVENING ("Beteiligter am
 * Serviceauftrag") of the order.
 *
 * @param User   $user  User
 * @param string $alias Alias of the fichinter table in the query
 * @return string SQL condition in parentheses
 */
function eqmInterventionAccessSql($user, $alias = 'f')
{
    $uid = (int) $user->id;
    $sql = "(EXISTS (";
    $sql .= "SELECT 1 FROM ".MAIN_DB_PREFIX."element_contact ec_acc";
    $sql .= " JOIN ".MAIN_DB_PREFIX."c_type_contact tc_acc ON tc_acc.rowid = ec_acc.fk_c_type_contact";
    $sql .= " WHERE ec_acc.element_id = ".$alias.".rowid AND ec_acc.fk_socpeople = ".$uid;
    $sql .= " AND tc_acc.element = 'fichinter' AND tc_acc.source = 'internal' AND tc_acc.code = 'INTERVENING'";
    $sql .= "))";
    return $sql;
}

/**
 * Full access (read + write) to an order.
 *
 * @param DoliDB $db            Database handler
 * @param User   $user          User
 * @param int    $interventionId Order id
 * @return bool
 */
function eqmUserCanAccessIntervention($db, $user, $interventionId)
{
    if (!empty($user->admin)) {
        return true;
    }
    $sql = "SELECT f.rowid FROM ".MAIN_DB_PREFIX."fichinter f";
    $sql .= " WHERE f.rowid = ".(int) $interventionId." AND ".eqmInterventionAccessSql($user, 'f');
    $res = $db->query($sql);
    return ($res && $db->num_rows($res) > 0);
}

/**
 * Read access: full access, or the order shares its Objektadresse with an order the user
 * has full access to (this is what the PWA history shows).
 *
 * @param DoliDB $db            Database handler
 * @param User   $user          User
 * @param int    $interventionId Order id
 * @return bool
 */
function eqmUserCanReadIntervention($db, $user, $interventionId)
{
    if (eqmUserCanAccessIntervention($db, $user, $interventionId)) {
        return true;
    }

    $sql = "SELECT 1";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l1";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e1 ON e1.rowid = l1.fk_equipment AND e1.fk_address > 0";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e2 ON e2.fk_address = e1.fk_address";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l2 ON l2.fk_equipment = e2.rowid AND l2.fk_intervention = ".(int) $interventionId;
    $sql .= " JOIN ".MAIN_DB_PREFIX."fichinter fm ON fm.rowid = l1.fk_intervention";
    $sql .= " WHERE ".eqmInterventionAccessSql($user, 'fm');
    $sql .= " LIMIT 1";
    $res = $db->query($sql);
    return ($res && $db->num_rows($res) > 0);
}

/**
 * May the user use the PWA-side PDF/document endpoints at all (permission, not per order)?
 * Technician accounts only need the module right "pwa use", not the Dolibarr backend right.
 *
 * @param User $user User (rights loaded)
 * @return bool
 */
function eqmUserHasPwaPermission($user)
{
    return !empty($user->admin) || $user->hasRight('ficheinter', 'lire') || $user->hasRight('equipmentmanager', 'pwa', 'use');
}

/**
 * May the user view (read) this order through the PWA-side PDF/document endpoints?
 * Admins and users with the regular Dolibarr right "ficheinter read" keep their previous
 * access; technician accounts (module right "pwa use" only) are limited to their own
 * orders and the history of the same Objektadresse.
 *
 * @param DoliDB $db            Database handler
 * @param User   $user          User (rights loaded)
 * @param int    $interventionId Order id
 * @return bool
 */
function eqmUserMayViewIntervention($db, $user, $interventionId)
{
    if (!empty($user->admin) || $user->hasRight('ficheinter', 'lire')) {
        return true;
    }
    return $user->hasRight('equipmentmanager', 'pwa', 'use') && eqmUserCanReadIntervention($db, $user, $interventionId);
}

/**
 * Resolve a PWA token to its (active) user. Single implementation for the API and the
 * PDF/document endpoints.
 *
 * A token is rejected (and removed) when it is expired, older than the absolute maximum
 * age (EQUIPMENTMANAGER_PWA_TOKEN_MAX_DAYS, default 365, regardless of rolling renewal),
 * or its user is no longer active (disabled, or outside the validity date range).
 *
 * @param DoliDB $db    Database handler
 * @param string $token Plain token as sent by the client
 * @param bool   $touch Renew the rolling 90-day validity and update last use
 * @return User|null User with rights loaded, or null
 */
function eqmResolvePwaTokenUser($db, $token, $touch = false)
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $hash = hash('sha256', $token);
    $sql = "SELECT fk_user, date_creation FROM ".MAIN_DB_PREFIX."equipmentmanager_pwa_token";
    $sql .= " WHERE token = '".$db->escape($hash)."' AND valid_until > '".$db->idate(dol_now())."'";
    $res = $db->query($sql);
    if (!$res || $db->num_rows($res) == 0) {
        return null;
    }
    $row = $db->fetch_object($res);

    $maxDays = max(1, getDolGlobalInt('EQUIPMENTMANAGER_PWA_TOKEN_MAX_DAYS', 365));
    $created = $db->jdate($row->date_creation);
    $reject = ($created && $created < dol_now() - $maxDays * 86400);

    require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
    $tokenUser = new User($db);
    if (!$reject) {
        $reject = ($tokenUser->fetch((int) $row->fk_user) <= 0 || (int) $tokenUser->statut !== 1 || $tokenUser->isNotIntoValidityDateRange());
    }
    if ($reject) {
        $db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_pwa_token WHERE token = '".$db->escape($hash)."'");
        return null;
    }

    if ($touch) {
        $db->query("UPDATE ".MAIN_DB_PREFIX."equipmentmanager_pwa_token SET last_use = '".$db->idate(dol_now())."', valid_until = '".$db->idate(dol_now() + 90 * 86400)."' WHERE token = '".$db->escape($hash)."'");
    }

    $tokenUser->getrights();
    return $tokenUser;
}

/**
 * Secret used to sign short-lived view tickets.
 *
 * @return string
 */
function eqmViewTicketSecret()
{
    global $conf;
    $base = !empty($conf->file->instance_unique_id) ? $conf->file->instance_unique_id : DOL_DOCUMENT_ROOT;
    return hash('sha256', 'eqm-view-ticket|'.$base);
}

/**
 * Create a short-lived ticket that lets the browser open a PDF/document URL
 * (iframe, new tab) without putting the long-lived PWA token into the URL and
 * from there into access logs and the browser history.
 *
 * @param int $userId User id
 * @param int $ttl    Lifetime in seconds
 * @return string URL-safe ticket
 */
function eqmCreateViewTicket($userId, $ttl = 300)
{
    $payload = ((int) $userId).'.'.(time() + (int) $ttl);
    return $payload.'.'.hash_hmac('sha256', $payload, eqmViewTicketSecret());
}

/**
 * Resolve a view ticket to an active user.
 *
 * @param DoliDB $db     Database handler
 * @param string $ticket Ticket from eqmCreateViewTicket()
 * @return User|null
 */
function eqmResolveViewTicket($db, $ticket)
{
    if (!is_string($ticket) || !preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', $ticket, $m)) {
        return null;
    }
    $payload = $m[1].'.'.$m[2];
    if (!hash_equals(hash_hmac('sha256', $payload, eqmViewTicketSecret()), $m[3]) || (int) $m[2] < time()) {
        return null;
    }

    require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
    $ticketUser = new User($db);
    if ($ticketUser->fetch((int) $m[1]) <= 0 || (int) $ticketUser->statut !== 1 || $ticketUser->isNotIntoValidityDateRange()) {
        return null;
    }
    $ticketUser->getrights();
    return $ticketUser;
}

/**
 * Authenticate a PDF/document request: the X-PWA-Token header, or a short-lived
 * view ticket in the "t" parameter. The long-lived token is deliberately not
 * accepted in the URL.
 *
 * @param DoliDB $db Database handler
 * @return User|null
 */
function eqmResolveViewRequestUser($db)
{
    $header = isset($_SERVER['HTTP_X_PWA_TOKEN']) ? (string) $_SERVER['HTTP_X_PWA_TOKEN'] : '';
    if ($header !== '') {
        $resolved = eqmResolvePwaTokenUser($db, $header, false);
    } else {
        $ticket = isset($_GET['t']) ? (string) $_GET['t'] : '';
        $resolved = $ticket !== '' ? eqmResolveViewTicket($db, $ticket) : null;
    }
    // Mandatory 2FA not set up in time: no documents either
    if ($resolved !== null && !empty(eqmTwoFactorState($db, $resolved->id)['overdue'])) {
        return null;
    }
    return $resolved;
}

/**
 * Obligation to set up 2FA (module totp2fa >= 1.6), null = nothing to do
 *
 * @param DoliDB $db     Database handler
 * @param int    $userId User id
 * @return array{deadline:int,days_left:int,overdue:bool}|null
 */
function eqmTwoFactorState($db, $userId)
{
    if (!isModEnabled('totp2fa') || !dol_include_once('/totp2fa/lib/totp2fa_enforce.lib.php')) {
        return null;
    }
    return totp2fa_enforce_state($db, (int) $userId);
}

/**
 * Account for the app only (module setup: groups without backend access). Never admins.
 *
 * @param DoliDB $db   Database handler
 * @param User   $user User
 * @return bool
 */
function eqmUserIsAppOnly($db, $user)
{
    $groups = array_filter(array_map('intval', explode(',', getDolGlobalString('EQUIPMENTMANAGER_APP_ONLY_GROUPS'))));
    if (!empty($user->admin) || empty($user->id) || !$groups) {
        return false;
    }
    $sql = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."usergroup_user";
    $sql .= " WHERE fk_user = ".(int) $user->id." AND fk_usergroup IN (".implode(',', $groups).")";
    $res = $db->query($sql);
    return $res && $db->fetch_object($res)->nb > 0;
}

/**
 * May the user see the company-wide maintenance overview (all equipment with due dates)?
 * Technician accounts (module right "pwa use" only) may not.
 *
 * @param User $user User (rights loaded)
 * @return bool
 */
function eqmUserCanSeeMaintenance($user)
{
    return !empty($user->admin) || $user->hasRight('equipmentmanager', 'equipment', 'read');
}

/**
 * May the user read this equipment? Yes if it is linked to one of the user's orders, or sits
 * at an Objektadresse of equipment linked to one of the user's orders (the equipment list the
 * PWA offers for an order and the history of that address).
 *
 * @param DoliDB $db          Database handler
 * @param User   $user        User
 * @param int    $equipmentId Equipment id
 * @return bool
 */
function eqmUserCanReadEquipment($db, $user, $equipmentId)
{
    if (!empty($user->admin) || $user->hasRight('equipmentmanager', 'equipment', 'read')) {
        return true;
    }
    $sql = "SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment e";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e2 ON (e2.rowid = e.rowid OR (e.fk_address > 0 AND e2.fk_address = e.fk_address))";
    $sql .= " JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l ON l.fk_equipment = e2.rowid";
    $sql .= " JOIN ".MAIN_DB_PREFIX."fichinter f ON f.rowid = l.fk_intervention";
    $sql .= " WHERE e.rowid = ".(int) $equipmentId." AND ".eqmInterventionAccessSql($user, 'f')." LIMIT 1";
    $res = $db->query($sql);
    return ($res && $db->num_rows($res) > 0);
}

/**
 * Secret behind the calendar feed tokens (created on demand). Rotating it (admin action)
 * invalidates every feed link.
 *
 * @param DoliDB $db Database handler
 * @return string
 */
function eqmCalendarSecret($db)
{
    global $conf;
    $secret = getDolGlobalString('EQUIPMENTMANAGER_CAL_SECRET');
    if ($secret === '') {
        require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
        $secret = bin2hex(random_bytes(24));
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_CAL_SECRET', $secret, 'chaine', 0, '', $conf->entity);
    }
    return $secret;
}

/**
 * Personal calendar feed token of a user: "<userid>.<hmac>". The feed only contains the
 * orders this user is assigned to as "Beteiligter am Serviceauftrag".
 *
 * @param DoliDB $db     Database handler
 * @param int    $userId User id
 * @return string
 */
function eqmCalendarToken($db, $userId)
{
    return ((int) $userId).'.'.hash_hmac('sha256', 'calendar-user-'.((int) $userId), eqmCalendarSecret($db));
}

/**
 * Resolve a personal calendar token to its (active) user.
 *
 * @param DoliDB $db    Database handler
 * @param string $token Token from the feed URL
 * @return User|null
 */
function eqmCalendarUserFromToken($db, $token)
{
    if (!is_string($token) || !preg_match('/^(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
        return null;
    }
    $secret = getDolGlobalString('EQUIPMENTMANAGER_CAL_SECRET');
    if ($secret === '' || !hash_equals(hash_hmac('sha256', 'calendar-user-'.((int) $m[1]), $secret), $m[2])) {
        return null;
    }
    require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
    $calUser = new User($db);
    if ($calUser->fetch((int) $m[1]) <= 0 || (int) $calUser->statut !== 1 || $calUser->isNotIntoValidityDateRange()) {
        return null;
    }
    return $calUser;
}

/**
 * Location of the PWA user guide (PDF uploaded in Setup > PWA & PDF).
 * It lives in the documents directory of this installation, never in the code repository.
 *
 * @return string Absolute file path (the file may not exist)
 */
function eqmManualFile()
{
    global $conf;
    $dir = !empty($conf->equipmentmanager->dir_output) ? $conf->equipmentmanager->dir_output : DOL_DATA_ROOT.'/equipmentmanager';
    return $dir.'/manual/anleitung.pdf';
}

/**
 * User guide for the office (menu Equipment > Anleitung), uploaded in the module setup (PDF)
 *
 * @return string Full path (the file may not exist)
 */
function eqmBackendManualFile()
{
    return dirname(eqmManualFile()).'/anleitung_backend.pdf';
}

/**
 * Technician account: uses the PWA only, without the backend list of service orders.
 * Such accounts send no e-mails and do not see the backend menu "Tools".
 *
 * @param User $user User
 * @return bool
 */
function eqmUserIsTechnicianOnly($user)
{
    return empty($user->admin)
        && $user->hasRight('equipmentmanager', 'pwa', 'use')
        && !$user->hasRight('ficheinter', 'lire');
}

/**
 * May the user create a follow-up service order in the PWA? Admins and users with the right
 * (own technicians); subcontractors ask the office.
 *
 * @param User $user User (rights loaded)
 * @return bool
 */
function eqmUserMayCreateFollowUp($user)
{
    return !empty($user->admin) || $user->hasRight('equipmentmanager', 'pwa', 'followup');
}

/**
 * How the PWA records working time (module setup): 'duration' (hours), 'range' (from - to) or 'both'
 *
 * @return string
 */
function eqmPwaTimeMode()
{
    $mode = getDolGlobalString('EQUIPMENTMANAGER_PWA_TIME_MODE', 'both');

    return in_array($mode, array('duration', 'range'), true) ? $mode : 'both';
}

/**
 * Is the whole order without working times? Flat rate orders (check mark) and orders that
 * consist of maintenance only - maintenance is always flat rate.
 *
 * @param DoliDB $db      Database handler
 * @param int    $orderId Order id
 * @return bool
 */
function eqmOrderIsFlatRate($db, $orderId)
{
    // No field yet (module not re-activated): the query fails, no check mark set
    $res = $db->query("SELECT equipmentmanager_flat_rate as flat FROM ".MAIN_DB_PREFIX."fichinter_extrafields WHERE fk_object = ".(int) $orderId);
    $row = $res ? $db->fetch_object($res) : null;
    if (!empty($row->flat)) {
        return true;
    }
    $sql = "SELECT COUNT(*) as nb, SUM(CASE WHEN link_type = 'maintenance' THEN 1 ELSE 0 END) as maintenance";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link WHERE fk_intervention = ".(int) $orderId;
    $res = $db->query($sql);
    $row = $res ? $db->fetch_object($res) : null;

    return $row && (int) $row->nb > 0 && (int) $row->nb === (int) $row->maintenance;
}

/**
 * Is an entry without working time? On flat rate orders and on maintenance equipment.
 *
 * @param DoliDB $db          Database handler
 * @param int    $orderId     Order id
 * @param int    $equipmentId Equipment of the entry (0 = general work)
 * @return bool
 */
function eqmEntryIsFlatRate($db, $orderId, $equipmentId)
{
    if (eqmOrderIsFlatRate($db, $orderId)) {
        return true;
    }
    $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
    $sql .= " WHERE fk_intervention = ".(int) $orderId." AND fk_equipment = ".(int) $equipmentId." AND link_type = 'maintenance'";
    $res = $db->query($sql);

    return (int) $equipmentId > 0 && $res && $db->num_rows($res) > 0;
}

/**
 * Are working times missing to finish the order? Never on flat rate orders, else at least
 * one entry needs a time and no entry with work done may be without (maintenance equipment
 * does not count).
 *
 * @param DoliDB $db      Database handler
 * @param int    $orderId Order id
 * @return bool
 */
function eqmOrderTimesMissing($db, $orderId)
{
    if (eqmOrderIsFlatRate($db, $orderId)) {
        return false;
    }
    $sql = "SELECT SUM(COALESCE(d.work_duration, 0)) as total,";
    $sql .= " SUM(CASE WHEN TRIM(COALESCE(d.work_done, '')) <> '' AND COALESCE(d.work_duration, 0) <= 0 THEN 1 ELSE 0 END) as without_time";
    $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail d";
    $sql .= " WHERE d.fk_intervention = ".(int) $orderId;
    $sql .= " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
    $sql .= " WHERE l.fk_intervention = d.fk_intervention AND l.fk_equipment = d.fk_equipment AND l.link_type = 'maintenance')";
    $res = $db->query($sql);
    $row = $res ? $db->fetch_object($res) : null;

    return !$row || (int) $row->total <= 0 || (int) $row->without_time > 0;
}

/**
 * Create the field "Pauschalauftrag" of service orders
 *
 * @param DoliDB $db Database handler
 * @return void
 */
function eqmEnsureFlatRateField($db)
{
    require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
    $extrafields = new ExtraFields($db);
    $extrafields->fetch_name_optionals_label('fichinter');
    if (isset($extrafields->attributes['fichinter']['label']['equipmentmanager_flat_rate'])) {
        return;
    }
    $res = $extrafields->addExtraField(
        'equipmentmanager_flat_rate',
        'EqmFlatRate',
        'boolean',
        100,
        '',
        'fichinter',
        0,
        0,
        '',
        '',
        1,          // also editable on validated orders
        '',
        '-1',       // card; column in the list, off by default
        'EqmFlatRateHelp',
        '',
        '',
        'equipmentmanager@equipmentmanager',
        'isModEnabled("equipmentmanager")',
        0,
        0
    );
    if ($res <= 0) {
        dol_syslog(__FUNCTION__.': '.$extrafields->error, LOG_ERR);
    }
}

/**
 * Drop the times a PWA entry may not have: all on flat rate entries, from - to in the mode "hours"
 *
 * @param DoliDB $db      Database handler
 * @param int    $orderId Order id
 * @param array  $data    Entry as sent by the PWA
 * @return array
 */
function eqmApplyTimeRules($db, $orderId, $data)
{
    if (eqmEntryIsFlatRate($db, $orderId, (int) ($data['equipment_id'] ?? 0))) {
        $data['work_start_time'] = $data['work_end_time'] = null;
        $data['work_duration'] = 0;
    } elseif (eqmPwaTimeMode() === 'duration') {
        $data['work_start_time'] = $data['work_end_time'] = null;
    }

    return $data;
}

/**
 * Client address for the login throttle (proxy headers only from trusted proxies)
 *
 * @return string
 */
function eqmClientIp()
{
    if (dol_include_once('/totp2fa/lib/totp2fa.lib.php') && function_exists('totp2fa_get_client_ip')) {
        return (string) totp2fa_get_client_ip();
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * Too many wrong passwords for this login? 5 in 5 minutes from one address,
 * 30 in 15 minutes from anywhere.
 *
 * @param DoliDB $db    Database handler
 * @param string $login Login as typed
 * @return bool
 */
function eqmLoginThrottled($db, $login)
{
    $db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."equipmentmanager_login_fail ("
        ."rowid INT AUTO_INCREMENT PRIMARY KEY,"
        ."login VARCHAR(128) NOT NULL,"
        ."ip VARCHAR(45) NOT NULL,"
        ."datec DATETIME NOT NULL,"
        ."KEY idx_login (login, datec)"
        .") ENGINE=InnoDB");
    $base = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."equipmentmanager_login_fail";
    $base .= " WHERE login = '".$db->escape(dol_strtolower(dol_substr($login, 0, 128)))."'";

    $res = $db->query($base." AND ip = '".$db->escape(eqmClientIp())."' AND datec > '".$db->idate(dol_now() - 300)."'");
    if ($res && $db->fetch_object($res)->nb >= 5) {
        return true;
    }
    $res = $db->query($base." AND datec > '".$db->idate(dol_now() - 900)."'");
    return $res && $db->fetch_object($res)->nb >= 30;
}

/**
 * Count a wrong password or code
 *
 * @param DoliDB $db    Database handler
 * @param string $login Login as typed
 * @return void
 */
function eqmLoginFailed($db, $login)
{
    $db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_login_fail WHERE datec < '".$db->idate(dol_now() - 86400)."'");
    $db->query("INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_login_fail (login, ip, datec) VALUES ('"
        .$db->escape(dol_strtolower(dol_substr($login, 0, 128)))."', '".$db->escape(eqmClientIp())."', '".$db->idate(dol_now())."')");
}

/**
 * Successful login from this address: start counting again
 *
 * @param DoliDB $db    Database handler
 * @param string $login Login as typed
 * @return void
 */
function eqmLoginSucceeded($db, $login)
{
    $db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_login_fail WHERE login = '"
        .$db->escape(dol_strtolower(dol_substr($login, 0, 128)))."' AND ip = '".$db->escape(eqmClientIp())."'");
}

/**
 * Is this browser a trusted device of module totp2fa (secret cookie)?
 *
 * @param DoliDB $db     Database handler
 * @param int    $userId User id
 * @return bool
 */
function eqmIsTrustedDevice($db, $userId)
{
    return getDolGlobalInt('TOTP2FA_TRUSTED_DEVICE_ENABLED') && dol_include_once('/totp2fa/lib/totp2fa.lib.php')
        && function_exists('totp2fa_is_device_trusted') && totp2fa_is_device_trusted($db, (int) $userId);
}

/**
 * Stored hash of this browser's trusted-device cookie, '' if it has none
 *
 * @param int $userId User id
 * @return string
 */
function eqmTrustedDeviceHash($userId)
{
    if (!dol_include_once('/totp2fa/lib/totp2fa.lib.php') || !function_exists('totp2fa_device_cookie_name')) {
        return '';
    }
    $token = (string) ($_COOKIE[totp2fa_device_cookie_name((int) $userId)] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : '';
}

/**
 * User of a Dolibarr session, checked like main.inc.php does it on backend pages (the app
 * runs with NOLOGIN): account enabled, inside its validity dates, session not ended by a
 * password change.
 *
 * @param DoliDB $db     Database handler
 * @param string $login  Login stored in the session
 * @param int    $entity Entity, -1 = any
 * @return User|null
 */
function eqmSessionUser($db, $login, $entity = -1)
{
    require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
    $user = new User($db);
    if ($user->fetch(0, $login, '', 1, $entity) <= 0 || (int) $user->statut !== 1 || $user->isNotIntoValidityDateRange()) {
        return null;
    }
    if ($user->flagdelsessionsbefore && !empty($_SESSION['dol_logindate']) && $user->flagdelsessionsbefore > $_SESSION['dol_logindate']) {
        return null;
    }
    return $user;
}

/**
 * Is the address of this request on the block list of module totp2fa?
 *
 * @param DoliDB $db Database handler
 * @return bool
 */
function eqmIpBlocked($db)
{
    return isModEnabled('totp2fa') && dol_include_once('/totp2fa/lib/totp2fa.lib.php')
        && function_exists('totp2fa_is_ip_blocked') && totp2fa_is_ip_blocked($db, eqmClientIp());
}

