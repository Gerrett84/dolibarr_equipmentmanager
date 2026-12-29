<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Pushes service orders with a date into the Outlook (Microsoft 365) calendar of each
 * assigned technician ("Beteiligter am Serviceauftrag", INTERVENING) via Microsoft Graph.
 *
 * One-way: Dolibarr is the source. Events are created, updated and deleted; changes made
 * in Outlook stay until the order changes in Dolibarr again.
 *
 * Authentication with the Entra app that is already configured in Dolibarr's OAuth module
 * (client id, secret, tenant), two ways:
 * - "app" (default): client credentials with the application permission Calendars.ReadWrite.
 *   Needs admin consent once, then reaches every mailbox without sharing and does not depend
 *   on any user account.
 * - "user" (fallback without administrator): one Microsoft account signs in once on the setup
 *   page and consents to the delegated permissions Calendars.ReadWrite(.Shared). Events are
 *   written as that account: into its own calendar and into the calendars of colleagues who
 *   shared theirs with it ("can edit"). The refresh token is kept (encrypted) in llx_const.
 *
 * Triggers and direct date updates call queue(); the queue runs at the end of the request,
 * after the database transaction has been committed. A scheduled job reconciles all orders
 * as a safety net (changes without trigger, Graph outages).
 */
class EqmOutlookCalendar
{
    /** Orders whose date lies further back are not created any more (only kept up to date) */
    const CREATE_DAYS_BACK = 30;

    /** Mapped orders older than this are no longer checked by the scheduled job */
    const RECHECK_DAYS_BACK = 365;

    /** After a failed attempt the scheduled job waits this long before trying again */
    const RETRY_MINUTES = 60;

    /** Marks events created by this module (MAPI named property) */
    const PROPERTY_ID = 'String {4f3c2a91-7b6e-4d0a-9e21-8c5d3b7a1f60} Name EquipmentManagerOrder';

    const GRAPH_URL = 'https://graph.microsoft.com/v1.0';

    /** Delegated permissions requested at sign-in (no admin consent required) */
    const USER_SCOPES = 'offline_access openid profile https://graph.microsoft.com/Calendars.ReadWrite https://graph.microsoft.com/Calendars.ReadWrite.Shared';

    /** Graph error codes meaning "this address has no Exchange Online mailbox in the tenant" */
    const MISSING_MAILBOX_CODES = 'ErrorInvalidUser|ErrorNonExistentMailbox|MailboxNotEnabledForRESTAPI|MailboxNotSupportedForRESTAPI|Request_ResourceNotFound';

    /** @var DoliDB */
    public $db;

    /** @var string Last error */
    public $error = '';

    /** @var string[] */
    public $errors = array();

    /** @var string Output for the scheduled job list */
    public $output = '';

    /** @var string|null Access token of this request */
    private $token = null;

    /** @var bool Token request failed in this request (not retried for every Graph call) */
    private $tokenFailed = false;

    /** @var string OAuth error code of the last token request (e.g. invalid_grant) */
    public $tokenErrorCode = '';

    /** @var int[] Orders waiting for the end of the request */
    private static $queue = array();

    /** @var bool */
    private static $shutdownRegistered = false;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    // ─── Configuration ──────────────────────────────────────────────────────────

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return isModEnabled('equipmentmanager') && getDolGlobalInt('EQUIPMENTMANAGER_OUTLOOK_ENABLED') > 0;
    }

    /**
     * @return string 'app' (application permission, default) or 'user' (sign-in as a Microsoft account)
     */
    public static function authMode()
    {
        return getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_AUTH') === 'user' ? 'user' : 'app';
    }

    /**
     * Redirect URI of the sign-in, to be registered in the Entra app ("Authentication → Web")
     *
     * @return string
     */
    public static function redirectUri()
    {
        return dol_buildpath('/equipmentmanager/admin/outlook.php', 3);
    }

    /**
     * Signed-in account ("user" mode). Stored as JSON in a constant ending in _TOKEN, which
     * Dolibarr encrypts in the database and decrypts when loading the configuration.
     *
     * @return array Keys rt, at, exp, upn, name, date, error (empty array when not signed in)
     */
    public static function userToken()
    {
        $t = json_decode(getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_USER_TOKEN'), true);
        return (is_array($t) && !empty($t['rt'])) ? $t : array();
    }

    /**
     * @param DoliDB     $db Database handler
     * @param array|null $t  Token data, null = sign out
     * @return void
     */
    public static function saveUserToken($db, $t)
    {
        global $conf;
        require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
        if ($t === null) {
            dolibarr_del_const($db, 'EQUIPMENTMANAGER_OUTLOOK_USER_TOKEN', $conf->entity);
            unset($conf->global->EQUIPMENTMANAGER_OUTLOOK_USER_TOKEN);
            return;
        }
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_USER_TOKEN', json_encode($t), 'chaine', 0, '', $conf->entity);
    }

    /**
     * Users whose orders are written to Outlook
     *
     * @return int[]
     */
    public static function enabledUserIds()
    {
        $ids = array();
        foreach (explode(',', getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_USERS')) as $id) {
            if ((int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    /**
     * Result of the last mailbox check per address (connection test or sync).
     * Addresses without a Microsoft 365 mailbox (e.g. subcontractors) are skipped by the sync
     * until the connection test finds a mailbox or the user's address changes.
     *
     * @return array mail => array('ok' => 0|1, 'date' => timestamp)
     */
    public static function mailboxStates()
    {
        $data = json_decode(getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_MAILBOXES'), true);
        return is_array($data) ? $data : array();
    }

    /**
     * @param string $mail E-mail address
     * @return bool true when the last check found no Microsoft 365 mailbox
     */
    public static function hasNoMailbox($mail)
    {
        $states = self::mailboxStates();
        $mail = strtolower(trim((string) $mail));
        return isset($states[$mail]) && empty($states[$mail]['ok']);
    }

    /**
     * Store mailbox check results
     *
     * @param DoliDB $db      Database handler
     * @param array  $results mail => bool (mailbox found)
     * @param bool   $touch   true = also refresh the date of unchanged entries (connection test)
     * @return void
     */
    public static function saveMailboxStates($db, array $results, $touch = false)
    {
        global $conf;
        $states = self::mailboxStates();
        $changed = false;
        foreach ($results as $mail => $ok) {
            $mail = strtolower(trim((string) $mail));
            $ok = $ok ? 1 : 0;
            if (!$touch && isset($states[$mail]) && (int) $states[$mail]['ok'] === $ok) {
                continue;
            }
            $states[$mail] = array('ok' => $ok, 'date' => dol_now());
            $changed = true;
        }
        if ($changed) {
            require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
            dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_MAILBOXES', json_encode($states), 'chaine', 0, '', $conf->entity);
        }
    }

    /**
     * @param string $err Error text of graph()
     * @return bool true when Microsoft says the address has no mailbox in the tenant
     */
    public static function isMissingMailboxError($err)
    {
        return (bool) preg_match('/^HTTP \d+ ('.self::MISSING_MAILBOX_CODES.')\b/', (string) $err);
    }

    /**
     * Microsoft entries of Dolibarr's OAuth module that have a client id
     * (e.g. "MICROSOFT3-M365" for the constants OAUTH_MICROSOFT3-M365_ID/_SECRET/_TENANT)
     *
     * @param DoliDB $db Database handler
     * @return string[]
     */
    public static function oauthEntries($db)
    {
        $entries = array();
        $sql = "SELECT name FROM ".MAIN_DB_PREFIX."const";
        $sql .= " WHERE name LIKE 'OAUTH\\_MICROSOFT%\\_ID' AND value <> '' AND entity IN (0, ".((int) $GLOBALS['conf']->entity).")";
        $sql .= " ORDER BY name";
        $res = $db->query($sql);
        while ($res && ($obj = $db->fetch_object($res))) {
            $entries[] = preg_replace('/^OAUTH_(.*)_ID$/', '$1', $obj->name);
        }
        return array_values(array_unique($entries));
    }

    /**
     * Client credentials of the configured OAuth entry
     *
     * @return array|false array(tenant, clientId, secret) or false with $this->error set
     */
    private function credentials()
    {
        $entry = getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_OAUTH');
        if ($entry === '') {
            $this->error = 'No OAuth entry selected';
            return false;
        }
        $tenant = getDolGlobalString('OAUTH_'.$entry.'_TENANT');
        $id = getDolGlobalString('OAUTH_'.$entry.'_ID');
        $secret = getDolGlobalString('OAUTH_'.$entry.'_SECRET');
        if ($id === '' || $secret === '') {
            $this->error = 'OAuth entry '.$entry.' has no client id or secret';
            return false;
        }
        if (self::authMode() === 'user') {
            return array($tenant !== '' ? $tenant : 'organizations', $id, $secret);
        }
        if ($tenant === '' || in_array(strtolower($tenant), array('common', 'organizations', 'consumers'))) {
            $this->error = 'OAuth entry '.$entry.' has no tenant id (needed for application access)';
            return false;
        }
        return array($tenant, $id, $secret);
    }

    /**
     * Table mapping (order, technician) to the Outlook event
     *
     * @param DoliDB $db Database handler
     * @return void
     */
    public static function ensureTable($db)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."equipmentmanager_outlook_event ("
            ." rowid integer AUTO_INCREMENT PRIMARY KEY,"
            ." entity integer DEFAULT 1 NOT NULL,"
            ." fk_intervention integer NOT NULL,"
            ." fk_user integer NOT NULL,"
            ." mailbox varchar(255) NOT NULL,"
            ." event_id varchar(512) NULL,"
            ." hash varchar(40) NULL,"
            ." date_sync datetime NULL,"
            ." last_error varchar(1000) NULL,"
            ." tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,"
            ." UNIQUE KEY uk_eqm_outlook_event (fk_intervention, fk_user)"
            .") ENGINE=innodb");
    }

    /**
     * Make sure the scheduled reconciliation job exists and is active.
     * Same definition as in the module descriptor, so re-activating the module does not duplicate it.
     *
     * @param DoliDB $db   Database handler
     * @param User   $user User
     * @return bool
     */
    public static function ensureCronJob($db, $user)
    {
        $def = self::cronJobDefinition();
        // llx_cronjob is unique on (label, entity)
        $sql = "SELECT rowid, status FROM ".MAIN_DB_PREFIX."cronjob";
        $sql .= " WHERE label = '".$db->escape($def['label'])."' AND entity = ".((int) $GLOBALS['conf']->entity);
        $res = $db->query($sql);
        if ($res && ($obj = $db->fetch_object($res))) {
            if ((int) $obj->status !== 1) {
                $db->query("UPDATE ".MAIN_DB_PREFIX."cronjob SET status = 1 WHERE rowid = ".((int) $obj->rowid));
            }
            return true;
        }

        require_once DOL_DOCUMENT_ROOT.'/cron/class/cronjob.class.php';
        $job = new Cronjob($db);
        $job->label = $def['label'];
        $job->jobtype = $def['jobtype'];
        $job->classesname = $def['class'];
        $job->objectname = $def['objectname'];
        $job->methodename = $def['method'];
        $job->params = $def['parameters'];
        $job->md5params = '';
        $job->module_name = 'equipmentmanager';
        $job->note_private = $def['comment'];
        $job->frequency = $def['frequency'];
        $job->unitfrequency = $def['unitfrequency'];
        $job->priority = $def['priority'];
        $job->status = 1;
        $job->test = $def['test'];
        $job->datestart = dol_now();
        $job->datenextrun = dol_now();
        $job->entity = $GLOBALS['conf']->entity;
        return $job->create($user) > 0;
    }

    /**
     * @return array Cron job definition (module descriptor format)
     */
    public static function cronJobDefinition()
    {
        return array(
            'label' => 'EqmOutlookCalendarSync',
            'jobtype' => 'method',
            'class' => '/equipmentmanager/class/outlookcalendar.class.php',
            'objectname' => 'EqmOutlookCalendar',
            'method' => 'cronSync',
            'parameters' => '',
            'comment' => 'Equipment Manager: service orders to the Outlook calendars of the technicians',
            'frequency' => 10,
            'unitfrequency' => 60,
            'priority' => 50,
            'status' => 1,
            'test' => 'isModEnabled("equipmentmanager")',
        );
    }

    // ─── Microsoft Graph ────────────────────────────────────────────────────────

    /**
     * Access token for Microsoft Graph, cached for this request.
     * "app": client credentials. "user": stored access token while valid, otherwise renewed
     * with the refresh token of the signed-in account (the new tokens are stored again).
     *
     * @return string|false
     */
    public function getToken()
    {
        if ($this->token !== null) {
            return $this->token;
        }
        if ($this->tokenFailed) {
            return false;
        }
        $cred = $this->credentials();
        if (!$cred) {
            $this->tokenFailed = true;
            return false;
        }
        list($tenant, $clientId, $secret) = $cred;

        if (self::authMode() === 'app') {
            $data = $this->tokenRequest($tenant, array(
                'client_id' => $clientId,
                'client_secret' => $secret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ));
            if (!$data) {
                $this->tokenFailed = true;
                return false;
            }
            $this->token = $data['access_token'];
            return $this->token;
        }

        $t = self::userToken();
        if (empty($t)) {
            $this->error = 'Not signed in with Microsoft (setup page "Outlook calendar")';
            $this->tokenFailed = true;
            return false;
        }
        if (!empty($t['at']) && (int) $t['exp'] > dol_now() + 120) {
            $this->token = $t['at'];
            return $this->token;
        }
        $data = $this->tokenRequest($tenant, array(
            'client_id' => $clientId,
            'client_secret' => $secret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $t['rt'],
            'scope' => self::USER_SCOPES,
        ));
        if (!$data) {
            if (in_array($this->tokenErrorCode, array('invalid_grant', 'interaction_required', 'consent_required'), true)) {
                // Sign-in expired or revoked: shown on the setup page until somebody signs in again
                $this->error = 'Microsoft sign-in of '.$t['upn'].' expired or revoked, please sign in again. '.$this->error;
                if (empty($t['error'])) {
                    $t['error'] = $this->error;
                    self::saveUserToken($this->db, $t);
                }
            }
            $this->tokenFailed = true;
            return false;
        }
        $t['at'] = $data['access_token'];
        if (!empty($data['refresh_token'])) {
            $t['rt'] = $data['refresh_token'];
        }
        $t['exp'] = dol_now() + (isset($data['expires_in']) ? (int) $data['expires_in'] : 3600);
        $t['error'] = '';
        self::saveUserToken($this->db, $t);
        $this->token = $t['at'];
        return $this->token;
    }

    /**
     * POST to the token endpoint of the tenant
     *
     * @param string $tenant Tenant id or "organizations"
     * @param array  $params Form parameters
     * @return array|false Decoded answer with access_token, or false with $this->error / $this->tokenErrorCode set
     */
    protected function tokenRequest($tenant, array $params)
    {
        $this->tokenErrorCode = '';
        $ch = curl_init('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code !== 200 || empty($data['access_token'])) {
            $this->tokenErrorCode = isset($data['error']) ? (string) $data['error'] : '';
            $this->error = 'Token: '.($curlError ?: 'HTTP '.$code.' '.(isset($data['error']) ? $data['error'].': ' : '').(isset($data['error_description']) ? strtok($data['error_description'], "\r\n") : ''));
            return false;
        }
        return $data;
    }

    /**
     * Microsoft sign-in page ("user" mode)
     *
     * @param string $state Random value, checked again in the callback
     * @return string|false
     */
    public function authorizeUrl($state)
    {
        $cred = $this->credentials();
        if (!$cred) {
            return false;
        }
        return 'https://login.microsoftonline.com/'.rawurlencode($cred[0]).'/oauth2/v2.0/authorize?'.http_build_query(array(
            'client_id' => $cred[1],
            'response_type' => 'code',
            'redirect_uri' => self::redirectUri(),
            'response_mode' => 'query',
            'scope' => self::USER_SCOPES,
            'state' => $state,
            'prompt' => 'select_account',
        ), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Callback of the sign-in: exchange the code for tokens and store them
     *
     * @param string $code Authorization code
     * @return bool
     */
    public function exchangeCode($code)
    {
        $cred = $this->credentials();
        if (!$cred) {
            return false;
        }
        $data = $this->tokenRequest($cred[0], array(
            'client_id' => $cred[1],
            'client_secret' => $cred[2],
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::redirectUri(),
            'scope' => self::USER_SCOPES,
        ));
        if (!$data) {
            return false;
        }
        if (empty($data['refresh_token'])) {
            $this->error = 'Microsoft returned no refresh token (offline_access missing)';
            return false;
        }
        $claims = self::jwtPayload(isset($data['id_token']) ? $data['id_token'] : '');
        $t = array(
            'rt' => $data['refresh_token'],
            'at' => $data['access_token'],
            'exp' => dol_now() + (isset($data['expires_in']) ? (int) $data['expires_in'] : 3600),
            'upn' => strtolower(isset($claims['preferred_username']) ? (string) $claims['preferred_username'] : ''),
            'name' => isset($claims['name']) ? (string) $claims['name'] : '',
            'date' => dol_now(),
            'error' => '',
        );
        self::saveUserToken($this->db, $t);
        $this->token = $t['at'];
        $this->tokenFailed = false;
        return true;
    }

    /**
     * Payload of a JWT (not verified - only used to display what Microsoft granted)
     *
     * @param string $jwt Token
     * @return array
     */
    public static function jwtPayload($jwt)
    {
        $parts = explode('.', (string) $jwt);
        if (count($parts) < 2) {
            return array();
        }
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        return is_array($payload) ? $payload : array();
    }

    /**
     * Application permissions contained in the token (claim "roles")
     *
     * @param string $token Access token
     * @return string[]
     */
    public static function tokenRoles($token)
    {
        $payload = self::jwtPayload($token);
        return (isset($payload['roles']) && is_array($payload['roles'])) ? $payload['roles'] : array();
    }

    /**
     * Delegated permissions contained in the token (claim "scp")
     *
     * @param string $token Access token
     * @return string[]
     */
    public static function tokenScopes($token)
    {
        $payload = self::jwtPayload($token);
        return isset($payload['scp']) ? array_values(array_filter(explode(' ', (string) $payload['scp']))) : array();
    }

    /**
     * Call Microsoft Graph
     *
     * @param string     $method GET, POST, PATCH or DELETE
     * @param string     $path   Path below /v1.0
     * @param array|null $body   JSON body
     * @return array array(httpCode, decodedJson|null, errorText)
     */
    public function graph($method, $path, $body = null)
    {
        $token = $this->getToken();
        if (!$token) {
            return array(0, null, $this->error);
        }
        $ch = curl_init(self::GRAPH_URL.$path);
        $headers = array(
            'Authorization: Bearer '.$token,
            'Accept: application/json',
            'Prefer: IdType="ImmutableId"',
        );
        $opts = array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        );
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $data = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
        $err = '';
        if ($code < 200 || $code >= 300) {
            if ($curlError) {
                $err = $curlError;
            } else {
                $err = 'HTTP '.$code;
                if (isset($data['error']['code'])) {
                    $err .= ' '.$data['error']['code'];
                }
                if (!empty($data['error']['message'])) {
                    $err .= ': '.$data['error']['message'];
                }
            }
        }
        return array($code, $data, $err);
    }

    /**
     * Check write access to the calendar of a mailbox (reads the default calendar only).
     * Stores the result for the sync when Microsoft answers clearly (mailbox found / no mailbox).
     *
     * @param string $mailbox E-mail address
     * @return true|string true or error text
     */
    public function testMailbox($mailbox)
    {
        list($code, $data, $err) = $this->graph('GET', '/users/'.rawurlencode($mailbox).'/calendar?$select=name,canEdit');
        if ($code === 200) {
            self::saveMailboxStates($this->db, array($mailbox => true), true);
        } elseif (self::isMissingMailboxError($err)) {
            self::saveMailboxStates($this->db, array($mailbox => false), true);
        }
        if ($code !== 200) {
            return $err;
        }
        if (isset($data['canEdit']) && !$data['canEdit']) {
            return 'Calendar is read-only for the app';
        }
        return true;
    }

    // ─── Building the event ─────────────────────────────────────────────────────

    /**
     * Load an order and build the Outlook event for it
     *
     * @param int $id Order id
     * @return array|null null if the order does not exist; otherwise
     *                    array('order' => object, 'techs' => array(userId => mailbox), 'event' => array|null)
     *                    'event' is null when the order has no date
     */
    public function buildForOrder($id)
    {
        global $conf, $dolibarr_main_url_root;

        $sql = "SELECT f.rowid, f.ref, f.entity, f.dateo, f.datee, f.description, f.note_public, f.fk_statut, s.nom AS customer";
        $sql .= " FROM ".MAIN_DB_PREFIX."fichinter AS f";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe AS s ON s.rowid = f.fk_soc";
        $sql .= " WHERE f.rowid = ".((int) $id)." AND f.entity IN (".getEntity('intervention').")";
        $res = $this->db->query($sql);
        $order = $res ? $this->db->fetch_object($res) : null;
        if (!$order) {
            return null;
        }

        // Technicians with a mailbox, limited to the users enabled in the setup
        $enabled = self::enabledUserIds();
        $techs = array();
        $techNames = array();
        $sql = "SELECT u.rowid, u.email, u.firstname, u.lastname, u.statut";
        $sql .= " FROM ".MAIN_DB_PREFIX."element_contact AS ec";
        $sql .= " JOIN ".MAIN_DB_PREFIX."c_type_contact AS tc ON tc.rowid = ec.fk_c_type_contact";
        $sql .= " JOIN ".MAIN_DB_PREFIX."user AS u ON u.rowid = ec.fk_socpeople";
        $sql .= " WHERE ec.element_id = ".((int) $id)." AND tc.element = 'fichinter' AND tc.source = 'internal' AND tc.code = 'INTERVENING'";
        $sql .= " ORDER BY u.lastname, u.firstname";
        $res = $this->db->query($sql);
        while ($res && ($u = $this->db->fetch_object($res))) {
            $techNames[] = trim($u->firstname.' '.$u->lastname);
            $mail = strtolower(trim((string) $u->email));
            if (in_array((int) $u->rowid, $enabled, true) && (int) $u->statut === 1 && isValidEmail($mail)) {
                $techs[(int) $u->rowid] = $mail;
            }
        }

        if (empty($order->dateo)) {
            return array('order' => $order, 'techs' => $techs, 'event' => null);
        }

        // Objektadresse
        dol_include_once('/equipmentmanager/class/equipment.class.php');
        $addr = null;
        $addrId = Equipment::getInterventionAddressId($this->db, (int) $id);
        if ($addrId > 0) {
            $res = $this->db->query("SELECT nom, address, zip, town, phone FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".((int) $addrId));
            $addr = $res ? $this->db->fetch_object($res) : null;
        }

        // Fixed language and base URL, so the event text (and its hash) does not depend on
        // who triggered the sync (web user vs. scheduled job)
        $out = self::outputLangs();
        $base = !empty($dolibarr_main_url_root) ? rtrim($dolibarr_main_url_root, '/') : DOL_MAIN_URL_ROOT;

        // Subject as in the iCal feed: "REF - Objekt" (fallback address, then customer)
        $subject = $order->ref;
        if ($addr && trim((string) $addr->nom) !== '') {
            $subject .= ' - '.trim($addr->nom);
        } elseif ($addr && trim((string) $addr->address) !== '') {
            $subject .= ' - '.trim($addr->address.($addr->town ? ', '.$addr->town : ''));
        } elseif (!empty($order->customer)) {
            $subject .= ' - '.$order->customer;
        }

        $street = $addr ? trim(str_replace(array("\r\n", "\n"), ', ', (string) $addr->address)) : '';
        $city = $addr ? trim($addr->zip.' '.$addr->town) : '';
        $locationText = implode(', ', array_filter(array($street, $city)));

        // Body
        $url = $base.'/fichinter/card.php?id='.((int) $order->rowid);
        $h = '<p><b>'.self::esc($out->transnoentities('OutlookEventOrder')).':</b> <a href="'.self::esc($url).'">'.self::esc($order->ref).'</a></p>';
        $lines = array();
        if (!empty($order->customer)) {
            $lines[] = '<b>'.self::esc($out->transnoentities('OutlookEventCustomer')).':</b> '.self::esc($order->customer);
        }
        if ($addr) {
            $objText = implode(', ', array_filter(array(trim((string) $addr->nom), $locationText)));
            $lines[] = '<b>'.self::esc($out->transnoentities('OutlookEventObject')).':</b> '.self::esc($objText);
            if (trim((string) $addr->phone) !== '') {
                $lines[] = '<b>'.self::esc($out->transnoentities('Phone')).':</b> '.self::esc(trim($addr->phone));
            }
        }
        if (count($techNames) > 1) {
            $lines[] = '<b>'.self::esc($out->transnoentities('OutlookEventTechnicians')).':</b> '.self::esc(implode(', ', $techNames));
        }
        if ($lines) {
            $h .= '<p>'.implode('<br>', $lines).'</p>';
        }
        // Short description, then the public note with the actual work text
        $shown = array();
        foreach (array($order->description, $order->note_public) as $text) {
            $text = trim(html_entity_decode(strip_tags(str_ireplace(array('<br>', '<br/>', '<br />', '</p>'), "\n", (string) $text)), ENT_QUOTES, 'UTF-8'));
            $key = preg_replace('/\s+/', ' ', $text);
            if ($text !== '' && !in_array($key, $shown, true)) {
                $shown[] = $key;
                $h .= '<p>'.nl2br(self::esc($text)).'</p>';
            }
        }
        $h .= '<p style="color:#888888;font-size:smaller">'.self::esc($out->transnoentities('OutlookEventFooter')).'</p>';

        $event = array(
            'subject' => $subject,
            'body' => array('contentType' => 'HTML', 'content' => $h),
            'showAs' => 'busy',
            'location' => array('displayName' => $locationText !== '' ? $locationText : ($addr ? (string) $addr->nom : '')),
            'singleValueExtendedProperties' => array(
                array('id' => self::PROPERTY_ID, 'value' => ((int) $order->entity).':'.((int) $order->rowid)),
            ),
        );
        if ($locationText !== '') {
            $event['location']['address'] = array('street' => $street, 'postalCode' => (string) $addr->zip, 'city' => (string) $addr->town);
        }
        $category = trim(getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_CATEGORY'));
        $event['categories'] = $category !== '' ? array($category) : array();

        $event = array_merge($event, $this->eventTimes((string) $order->dateo, (string) $order->datee));

        return array('order' => $order, 'techs' => $techs, 'event' => $event);
    }

    /**
     * Translations for the event text: default language of the instance ("auto" = German)
     *
     * @return Translate
     */
    private static function outputLangs()
    {
        global $conf;
        static $out = null;
        if ($out === null) {
            $lang = getDolGlobalString('MAIN_LANG_DEFAULT');
            if ($lang === '' || $lang === 'auto') {
                $lang = 'de_DE';
            }
            $out = new Translate('', $conf);
            $out->setDefaultLang($lang);
            $out->loadLangs(array('main', 'equipmentmanager@equipmentmanager'));
        }
        return $out;
    }

    /**
     * HTML escaping that keeps umlauts as UTF-8
     *
     * @param string $s Text
     * @return string
     */
    private static function esc($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Start/end for Graph. All-day detection as in the iCal feed: start 00:00 and
     * end empty, 00:00 or 23:59 (the backend stores 00:00, the PWA 23:59).
     *
     * dateo/datee hold the local wall-clock time as entered (backend and PWA store it
     * with the PHP time zone, which is usually UTC on the server), so they are sent
     * unchanged together with the company time zone - not converted from UTC.
     *
     * @param string $dateoRaw Start as stored
     * @param string $dateeRaw End as stored or ''
     * @return array
     */
    public function eventTimes($dateoRaw, $dateeRaw)
    {
        $tz = self::companyTimeZone();
        $timeStart = strlen($dateoRaw) >= 16 ? substr($dateoRaw, 11, 5) : '00:00';
        $timeEnd = strlen($dateeRaw) >= 16 ? substr($dateeRaw, 11, 5) : '';
        $allDay = $timeStart === '00:00' && ($dateeRaw === '' || $timeEnd === '00:00' || $timeEnd === '23:59');

        if ($allDay) {
            $startDay = substr($dateoRaw, 0, 10);
            $endDay = strlen($dateeRaw) >= 10 ? substr($dateeRaw, 0, 10) : $startDay;
            if ($endDay < $startDay) {
                $endDay = $startDay;
            }
            return array(
                'isAllDay' => true,
                'start' => array('dateTime' => $startDay.'T00:00:00', 'timeZone' => $tz),
                // Graph: end of an all-day event = midnight after the last day
                'end' => array('dateTime' => gmdate('Y-m-d', strtotime($endDay.' 12:00:00 UTC') + 86400).'T00:00:00', 'timeZone' => $tz),
            );
        }

        // Wall-clock arithmetic in UTC (no DST jumps)
        $start = strtotime(substr($dateoRaw, 0, 19).' UTC');
        $end = strlen($dateeRaw) >= 16 ? strtotime(substr($dateeRaw, 0, 19).' UTC') : 0;
        if (!$end || $end <= $start) {
            $end = $start + 3600;
        }
        return array(
            'isAllDay' => false,
            'start' => array('dateTime' => gmdate('Y-m-d\TH:i:s', $start), 'timeZone' => $tz),
            'end' => array('dateTime' => gmdate('Y-m-d\TH:i:s', $end), 'timeZone' => $tz),
        );
    }

    /**
     * Windows time zone name of the company (Graph). Taken from MAIN_SERVER_TZ when that is
     * set to a known zone, otherwise Central European time.
     *
     * @return string
     */
    public static function companyTimeZone()
    {
        $map = array(
            'Europe/Berlin' => 'W. Europe Standard Time', 'Europe/Vienna' => 'W. Europe Standard Time',
            'Europe/Zurich' => 'W. Europe Standard Time', 'Europe/Amsterdam' => 'W. Europe Standard Time',
            'Europe/Rome' => 'W. Europe Standard Time', 'Europe/Luxembourg' => 'W. Europe Standard Time',
            'Europe/Paris' => 'Romance Standard Time', 'Europe/Brussels' => 'Romance Standard Time',
            'Europe/Madrid' => 'Romance Standard Time', 'Europe/Copenhagen' => 'Romance Standard Time',
            'Europe/Warsaw' => 'Central European Standard Time', 'Europe/Prague' => 'Central Europe Standard Time',
            'Europe/London' => 'GMT Standard Time',
        );
        $tz = getDolGlobalString('MAIN_SERVER_TZ');
        return isset($map[$tz]) ? $map[$tz] : 'W. Europe Standard Time';
    }

    // ─── Synchronisation ────────────────────────────────────────────────────────

    /**
     * Bring the Outlook events of one order in line with Dolibarr
     *
     * @param int  $id       Order id
     * @param bool $fromCron true = scheduled job (respects the retry pause after errors)
     * @return array Counters created/updated/deleted/unchanged/errors
     */
    public function syncOrder($id, $fromCron = false)
    {
        global $conf;

        $stats = array('created' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'errors' => 0);
        $id = (int) $id;
        if ($id <= 0) {
            return $stats;
        }
        self::ensureTable($this->db);

        // Serialise per order (trigger at the end of a request vs. scheduled job)
        $lockName = 'eqm_outlook_'.((int) $conf->entity).'_'.$id;
        $res = $this->db->query("SELECT GET_LOCK('".$this->db->escape($lockName)."', 15) AS l");
        $lock = $res ? $this->db->fetch_object($res) : null;
        if (!$lock || (int) $lock->l !== 1) {
            $stats['errors']++;
            $this->errors[] = 'Lock '.$lockName;
            return $stats;
        }

        try {
            $built = $this->buildForOrder($id);
            $orderExists = ($built !== null);
            $desired = array();           // userId => mailbox
            if ($orderExists && $built['event'] !== null) {
                foreach ($built['techs'] as $uid => $mailbox) {
                    // No Microsoft 365 mailbox (e.g. subcontractor): skipped without calling Graph
                    if (!self::hasNoMailbox($mailbox)) {
                        $desired[$uid] = $mailbox;
                    }
                }
            }
            $enabled = self::enabledUserIds();

            // Existing mappings
            $rows = array();
            $res = $this->db->query("SELECT rowid, fk_user, mailbox, event_id, hash, date_sync, last_error FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event WHERE fk_intervention = ".$id." AND entity = ".((int) $conf->entity));
            while ($res && ($r = $this->db->fetch_object($res))) {
                $rows[(int) $r->fk_user] = $r;
            }

            // Remove events that are no longer wanted. A user taken out of the setup list is
            // left alone (events stay as they are) unless the order itself is gone.
            foreach ($rows as $uid => $r) {
                $wanted = isset($desired[$uid]) && $desired[$uid] === $r->mailbox;
                if ($wanted) {
                    continue;
                }
                if (empty($r->event_id)) {
                    // Only a failed attempt, nothing in Outlook: drop the row
                    $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event WHERE rowid = ".((int) $r->rowid));
                    unset($rows[$uid]);
                    continue;
                }
                if ($orderExists && !in_array($uid, $enabled, true)) {
                    continue;
                }
                if ($this->deleteEvent($r)) {
                    $stats['deleted']++;
                    unset($rows[$uid]);
                } else {
                    $stats['errors']++;
                }
            }

            if (empty($desired)) {
                return $stats;
            }

            // Only orders from CREATE_DAYS_BACK on are added; mapped ones are always kept up to date
            $createFrom = dol_now() - self::CREATE_DAYS_BACK * 86400;
            $mayCreate = $this->db->jdate($built['order']->dateo) >= $createFrom;
            $event = $built['event'];

            foreach ($desired as $uid => $mailbox) {
                $r = isset($rows[$uid]) ? $rows[$uid] : null;
                $hash = sha1($mailbox.'|'.json_encode($event));

                if ($r && $r->event_id && $r->hash === $hash) {
                    $stats['unchanged']++;
                    continue;
                }
                if (!$r && !$mayCreate) {
                    continue;
                }
                if ($fromCron && $r && !empty($r->last_error) && $r->date_sync
                    && $this->db->jdate($r->date_sync) > dol_now() - self::RETRY_MINUTES * 60) {
                    $stats['errors']++;
                    continue;
                }

                $path = '/users/'.rawurlencode($mailbox).'/events';
                $eventId = null;
                $err = '';
                if ($r && $r->event_id) {
                    list($code, $data, $err) = $this->graph('PATCH', $path.'/'.rawurlencode($r->event_id), $event);
                    if ($code === 200) {
                        $eventId = $r->event_id;
                        $stats['updated']++;
                    } elseif ($code === 404) {
                        // Deleted in Outlook: create it again
                        $err = '';
                        $r->event_id = null;
                    }
                }
                if ($eventId === null && $err === '') {
                    list($code, $data, $err) = $this->graph('POST', $path, $event);
                    if ($code === 201 && !empty($data['id'])) {
                        $eventId = $data['id'];
                        $stats['created']++;
                    }
                }

                if ($eventId !== null) {
                    $this->saveRow($r, $id, $uid, $mailbox, $eventId, $hash, '');
                    self::saveMailboxStates($this->db, array($mailbox => true));
                } elseif (self::isMissingMailboxError($err)) {
                    // No mailbox in the tenant (e.g. subcontractor): remember it and skip this
                    // address from now on instead of retrying every hour
                    self::saveMailboxStates($this->db, array($mailbox => false));
                    if ($r) {
                        $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event WHERE rowid = ".((int) $r->rowid));
                    }
                    $stats['errors']++;
                    $this->errors[] = $mailbox.': no Microsoft 365 mailbox, skipped until the connection test finds one ('.$err.')';
                    dol_syslog('EqmOutlookCalendar '.$built['order']->ref.' '.$mailbox.': no mailbox, skipped from now on: '.$err, LOG_WARNING);
                } else {
                    $stats['errors']++;
                    $this->errors[] = $built['order']->ref.' / '.$mailbox.': '.$err;
                    dol_syslog('EqmOutlookCalendar '.$built['order']->ref.' '.$mailbox.': '.$err, LOG_WARNING);
                    $this->saveRow($r, $id, $uid, $mailbox, $r ? $r->event_id : null, $r ? $r->hash : null, $err);
                }
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('".$this->db->escape($lockName)."')");
        }

        return $stats;
    }

    /**
     * Delete the Outlook event of a mapping row and the row itself
     *
     * @param object $r Row of llx_equipmentmanager_outlook_event
     * @return bool
     */
    private function deleteEvent($r)
    {
        if (!empty($r->event_id)) {
            list($code, , $err) = $this->graph('DELETE', '/users/'.rawurlencode($r->mailbox).'/events/'.rawurlencode($r->event_id));
            // 404 or mailbox gone: the event does not exist any more either
            if ($code !== 204 && $code !== 404 && !self::isMissingMailboxError($err)) {
                $this->errors[] = $r->mailbox.': '.$err;
                $this->db->query("UPDATE ".MAIN_DB_PREFIX."equipmentmanager_outlook_event SET last_error = '".$this->db->escape(dol_trunc($err, 990, 'right', 'UTF-8', 1))."', date_sync = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $r->rowid));
                return false;
            }
        }
        $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event WHERE rowid = ".((int) $r->rowid));
        return true;
    }

    /**
     * Insert or update a mapping row
     *
     * @param object|null $r       Existing row
     * @param int         $orderId Order id
     * @param int         $userId  Technician
     * @param string      $mailbox Mailbox
     * @param string|null $eventId Graph event id
     * @param string|null $hash    Hash of the event sent last
     * @param string      $error   Error text, '' when OK
     * @return void
     */
    private function saveRow($r, $orderId, $userId, $mailbox, $eventId, $hash, $error)
    {
        global $conf;
        $now = "'".$this->db->idate(dol_now())."'";
        $ev = $eventId ? "'".$this->db->escape($eventId)."'" : "NULL";
        $hs = $hash ? "'".$this->db->escape($hash)."'" : "NULL";
        $er = $error !== '' ? "'".$this->db->escape(dol_trunc($error, 990, 'right', 'UTF-8', 1))."'" : "NULL";
        if ($r) {
            $sql = "UPDATE ".MAIN_DB_PREFIX."equipmentmanager_outlook_event SET mailbox = '".$this->db->escape($mailbox)."', event_id = ".$ev.", hash = ".$hs.", date_sync = ".$now.", last_error = ".$er;
            $sql .= " WHERE rowid = ".((int) $r->rowid);
        } else {
            $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_outlook_event (entity, fk_intervention, fk_user, mailbox, event_id, hash, date_sync, last_error)";
            $sql .= " VALUES (".((int) $conf->entity).", ".((int) $orderId).", ".((int) $userId).", '".$this->db->escape($mailbox)."', ".$ev.", ".$hs.", ".$now.", ".$er.")";
        }
        if (!$this->db->query($sql)) {
            dol_syslog('EqmOutlookCalendar saveRow: '.$this->db->lasterror(), LOG_ERR);
        }
    }

    /**
     * Reconcile all relevant orders: dated from CREATE_DAYS_BACK on, plus all mapped ones
     * (mapped orders older than RECHECK_DAYS_BACK only if they were deleted)
     *
     * @param bool $fromCron true = scheduled job
     * @return array Counters
     */
    public function syncAll($fromCron = true)
    {
        global $conf;
        self::ensureTable($this->db);

        $total = array('orders' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'errors' => 0);
        if (!$this->getToken()) {
            $total['errors']++;
            $this->errors[] = $this->error;
            return $total;
        }

        $createFrom = "'".$this->db->idate(dol_now() - self::CREATE_DAYS_BACK * 86400)."'";
        $recheckFrom = "'".$this->db->idate(dol_now() - self::RECHECK_DAYS_BACK * 86400)."'";
        $sql = "SELECT f.rowid AS id FROM ".MAIN_DB_PREFIX."fichinter AS f";
        $sql .= " WHERE f.entity IN (".getEntity('intervention').") AND f.dateo >= ".$createFrom;
        $sql .= " UNION SELECT oe.fk_intervention AS id FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event AS oe";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."fichinter AS f2 ON f2.rowid = oe.fk_intervention";
        $sql .= " WHERE oe.entity = ".((int) $conf->entity)." AND (f2.rowid IS NULL OR f2.dateo IS NULL OR f2.dateo >= ".$recheckFrom.")";
        $res = $this->db->query($sql);
        $ids = array();
        while ($res && ($obj = $this->db->fetch_object($res))) {
            $ids[] = (int) $obj->id;
        }
        foreach (array_unique($ids) as $id) {
            $s = $this->syncOrder($id, $fromCron);
            $total['orders']++;
            foreach ($s as $k => $v) {
                $total[$k] += $v;
            }
        }
        return $total;
    }

    /**
     * Scheduled job
     *
     * @return int 0 = OK, <0 = error (shown in the job list)
     */
    public function cronSync()
    {
        if (!self::isEnabled()) {
            $this->output = 'Outlook calendar sync is switched off';
            return 0;
        }
        $t = $this->syncAll(true);
        $this->output = sprintf('%d orders: %d created, %d updated, %d deleted, %d unchanged, %d errors', $t['orders'], $t['created'], $t['updated'], $t['deleted'], $t['unchanged'], $t['errors']);
        if ($t['errors'] > 0) {
            $this->error = implode("\n", array_slice(array_unique($this->errors), 0, 10));
            $this->output .= "\n".$this->error;
            // Errors of single orders are retried later; only a missing token fails the job
            return ($t['orders'] === 0 && !$this->token) ? -1 : 0;
        }
        return 0;
    }

    // ─── Queue (end of request) ─────────────────────────────────────────────────

    /**
     * Sync an order at the end of the current request, i.e. after the transaction of the
     * trigger or date update has been committed (or rolled back).
     *
     * @param DoliDB $db Database handler (unused, kept for symmetry with the other helpers)
     * @param int    $id Order id
     * @return void
     */
    public static function queue($db, $id)
    {
        if (!self::isEnabled() || (int) $id <= 0) {
            return;
        }
        self::$queue[(int) $id] = (int) $id;
        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(array(__CLASS__, 'runQueue'));
        }
    }

    /**
     * Shutdown handler: process the queued orders. Pages close the database connection
     * at their end, so a new one is opened when needed.
     *
     * @return void
     */
    public static function runQueue()
    {
        global $db, $conf, $dolibarr_main_db_pass;

        if (empty(self::$queue)) {
            return;
        }
        $ids = self::$queue;
        self::$queue = array();
        ignore_user_abort(true);

        try {
            $dbh = $db;
            if (!is_object($dbh) || empty($dbh->connected)) {
                $dbh = getDoliDBInstance($conf->db->type, $conf->db->host, $conf->db->user, (string) $dolibarr_main_db_pass, $conf->db->name, (int) $conf->db->port);
                if (empty($dbh->connected)) {
                    dol_syslog('EqmOutlookCalendar: no database connection at end of request', LOG_ERR);
                    return;
                }
                // Core helpers (getEntity, hooks, ...) use the global handle, which the page closed
                $db = $dbh;
                $GLOBALS['db'] = $dbh;
                if (isset($GLOBALS['hookmanager']) && is_object($GLOBALS['hookmanager'])) {
                    $GLOBALS['hookmanager']->db = $dbh;
                }
            } elseif (!empty($dbh->transaction_opened)) {
                // Request ended inside an open transaction: leave it to the scheduled job
                return;
            }
            $sync = new self($dbh);
            foreach ($ids as $id) {
                $sync->syncOrder($id, false);
            }
        } catch (Throwable $e) {
            dol_syslog('EqmOutlookCalendar runQueue: '.$e->getMessage(), LOG_ERR);
        }
    }
}
