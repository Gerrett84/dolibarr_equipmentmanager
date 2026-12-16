<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Setup: service orders as events in the Outlook (Microsoft 365) calendars of the technicians
 */

$res = 0;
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
dol_include_once('/equipmentmanager/lib/equipmentmanager.lib.php');
dol_include_once('/equipmentmanager/class/outlookcalendar.class.php');

$langs->loadLangs(array("admin", "equipmentmanager@equipmentmanager"));

if (!$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');
EqmOutlookCalendar::ensureTable($db);

// Active users with an e-mail address (candidates for the sync)
$candidates = array();
$resU = $db->query("SELECT rowid, login, firstname, lastname, email FROM ".MAIN_DB_PREFIX."user WHERE statut = 1 AND entity IN (0, ".((int) $conf->entity).") AND email <> '' ORDER BY lastname, firstname");
while ($resU && ($u = $db->fetch_object($resU))) {
    $candidates[(int) $u->rowid] = $u;
}
$oauthEntries = EqmOutlookCalendar::oauthEntries($db);

/*
 * Actions
 */

// Return from the Microsoft sign-in ("user" mode): this page is the registered redirect URI
$cbState = GETPOST('state', 'aZ09');
if ($cbState !== '' && (GETPOSTISSET('code') || GETPOSTISSET('error'))) {
    $expected = isset($_SESSION['eqm_outlook_oauth_state']) ? (string) $_SESSION['eqm_outlook_oauth_state'] : '';
    unset($_SESSION['eqm_outlook_oauth_state']);
    if ($expected === '' || !hash_equals($expected, $cbState)) {
        setEventMessages($langs->trans('OutlookSignInState'), null, 'errors');
    } elseif (GETPOSTISSET('error')) {
        setEventMessages($langs->trans('OutlookSignInFailed').': '.GETPOST('error', 'alphanohtml').' – '.dol_trunc(GETPOST('error_description', 'alphanohtml'), 300), null, 'errors');
    } else {
        $code = GETPOST('code', 'none');
        $sync = new EqmOutlookCalendar($db);
        if (!preg_match('/^[A-Za-z0-9._~*=\-]+$/', $code)) {
            setEventMessages($langs->trans('OutlookSignInFailed').': invalid code', null, 'errors');
        } elseif (!$sync->exchangeCode($code)) {
            setEventMessages($langs->trans('OutlookSignInFailed').': '.dol_escape_htmltag($sync->error), null, 'errors');
        } else {
            $acc = EqmOutlookCalendar::userToken();
            setEventMessages($langs->trans('OutlookSignInOk', $acc['upn'] ?: $acc['name']), null, 'mesgs');
        }
    }
    header('Location: '.$_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'login') {
    $sync = new EqmOutlookCalendar($db);
    $state = bin2hex(random_bytes(16));
    $url = EqmOutlookCalendar::authMode() === 'user' ? $sync->authorizeUrl($state) : false;
    if ($url) {
        $_SESSION['eqm_outlook_oauth_state'] = $state;
        header('Location: '.$url);
        exit;
    }
    setEventMessages($langs->trans('OutlookSignInNeedsSave').($sync->error ? ' ('.dol_escape_htmltag($sync->error).')' : ''), null, 'errors');
}

if ($action == 'logout') {
    EqmOutlookCalendar::saveUserToken($db, null);
    setEventMessages($langs->trans('OutlookSignedOut'), null, 'mesgs');
    header('Location: '.$_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'save') {
    $entry = GETPOST('oauth_entry', 'alphanohtml');
    if ($entry !== '' && !in_array($entry, $oauthEntries, true)) {
        $entry = '';
    }
    $users = array();
    foreach ((array) GETPOST('users', 'array') as $uid) {
        if (isset($candidates[(int) $uid])) {
            $users[] = (int) $uid;
        }
    }
    $enabled = GETPOSTINT('enabled') ? 1 : 0;
    dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_AUTH', GETPOST('auth', 'aZ09') === 'user' ? 'user' : 'app', 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_OAUTH', $entry, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_USERS', implode(',', $users), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_CATEGORY', dol_trunc(trim(GETPOST('category', 'alphanohtml')), 100, 'right', 'UTF-8', 1), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'EQUIPMENTMANAGER_OUTLOOK_ENABLED', $enabled, 'chaine', 0, '', $conf->entity);
    if ($enabled) {
        if (!EqmOutlookCalendar::ensureCronJob($db, $user)) {
            setEventMessages($langs->trans('OutlookCronJobError'), null, 'warnings');
        }
    }
    setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    $noMailbox = array();
    foreach ($users as $uid) {
        if (EqmOutlookCalendar::hasNoMailbox($candidates[$uid]->email)) {
            $noMailbox[] = trim($candidates[$uid]->firstname.' '.$candidates[$uid]->lastname) ?: $candidates[$uid]->login;
        }
    }
    if ($noMailbox) {
        setEventMessages($langs->trans('OutlookMailboxMissingSelected', implode(', ', $noMailbox)), null, 'warnings');
    }
    header('Location: '.$_SERVER['PHP_SELF']);
    exit;
}

$testResult = null;
if ($action == 'test') {
    $sync = new EqmOutlookCalendar($db);
    $testResult = array('token' => false, 'roles' => array(), 'scopes' => array(), 'error' => '', 'users' => array());
    $token = $sync->getToken();
    if (!$token) {
        $testResult['error'] = $sync->error;
    } else {
        $testResult['token'] = true;
        $testResult['roles'] = EqmOutlookCalendar::tokenRoles($token);
        $testResult['scopes'] = EqmOutlookCalendar::tokenScopes($token);
        // All users with an address, so the list shows who has a Microsoft 365 mailbox
        // before they are ticked (subcontractors usually have none)
        foreach ($candidates as $uid => $u) {
            $mail = strtolower(trim($u->email));
            if (isValidEmail($mail)) {
                $testResult['users'][$mail] = $sync->testMailbox($mail);
            }
        }
    }
}

$syncResult = null;
if ($action == 'syncnow' && EqmOutlookCalendar::isEnabled()) {
    $sync = new EqmOutlookCalendar($db);
    $syncResult = $sync->syncAll(false);
    $syncResult['messages'] = array_slice(array_unique($sync->errors), 0, 10);
}

/*
 * View
 */

llxHeader('', $langs->trans("OutlookCalendar"));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans("EquipmentManagerSetup"), $linkback, 'title_setup');
print dol_get_fiche_head(equipmentmanagerAdminPrepareHead(), 'outlook', '', -1);

print '<p class="opacitymedium">'.$langs->trans('OutlookCalendarHelp').'</p>';

// ─── Settings ────────────────────────────────────────────────────────────────
$curEntry = getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_OAUTH');
$curUsers = EqmOutlookCalendar::enabledUserIds();
$mailboxStates = EqmOutlookCalendar::mailboxStates();

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('OutlookEnabled').'</td><td>';
print '<input type="checkbox" name="enabled" value="1"'.(getDolGlobalInt('EQUIPMENTMANAGER_OUTLOOK_ENABLED') ? ' checked' : '').'> ';
print '<span class="opacitymedium">'.$langs->trans('OutlookEnabledHelp').'</span></td></tr>';

$curMode = EqmOutlookCalendar::authMode();
print '<tr class="oddeven"><td class="tdtop">'.$langs->trans('OutlookAuthMode').'</td><td>';
foreach (array('app' => 'OutlookAuthApp', 'user' => 'OutlookAuthUser') as $m => $label) {
    print '<label><input type="radio" name="auth" value="'.$m.'"'.($curMode === $m ? ' checked' : '').'> '.$langs->trans($label).'</label><br>';
    print '<div class="opacitymedium small" style="margin: 0 0 6px 22px">'.$langs->trans($label.'Help').'</div>';
}
print '</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('OutlookOAuthEntry').'</td><td>';
if (empty($oauthEntries)) {
    print '<span class="warning">'.$langs->trans('OutlookNoOAuthEntry').'</span>';
} else {
    print '<select name="oauth_entry" class="flat minwidth200">';
    print '<option value="">&nbsp;</option>';
    foreach ($oauthEntries as $e) {
        print '<option value="'.dol_escape_htmltag($e).'"'.($e === $curEntry ? ' selected' : '').'>'.dol_escape_htmltag($e).'</option>';
    }
    print '</select>';
    if ($curEntry !== '') {
        $cid = getDolGlobalString('OAUTH_'.$curEntry.'_ID');
        print ' <span class="opacitymedium">'.$langs->trans('OutlookClientId').': '.dol_escape_htmltag(substr($cid, 0, 8)).'…, Tenant: '.dol_escape_htmltag(getDolGlobalString('OAUTH_'.$curEntry.'_TENANT') ?: '-').'</span>';
    }
    print '<br><span class="opacitymedium">'.$langs->trans('OutlookOAuthEntryHelp').'</span>';
}
print '</td></tr>';

print '<tr class="oddeven"><td class="tdtop">'.$langs->trans('OutlookUsers').'</td><td>';
if (empty($candidates)) {
    print '<span class="opacitymedium">-</span>';
}
foreach ($candidates as $uid => $u) {
    // Nobody is pre-selected: subcontractors without Microsoft 365 must not be ticked
    $checked = in_array($uid, $curUsers, true);
    print '<label><input type="checkbox" name="users[]" value="'.$uid.'"'.($checked ? ' checked' : '').'> ';
    print dol_escape_htmltag(trim($u->firstname.' '.$u->lastname) ?: $u->login).' <span class="opacitymedium">&lt;'.dol_escape_htmltag($u->email).'&gt;</span></label>';
    $mail = strtolower(trim($u->email));
    if (isset($mailboxStates[$mail])) {
        $title = $langs->trans('OutlookMailboxChecked', dol_print_date($mailboxStates[$mail]['date'], 'dayhour', 'tzuserrel'));
        if (!empty($mailboxStates[$mail]['ok'])) {
            print ' <span class="opacitymedium classfortooltip" title="'.dol_escape_htmltag($title).'">'.img_picto('', 'tick').' '.$langs->trans('OutlookMailboxOk').'</span>';
        } else {
            print ' <span class="'.($checked ? 'warning' : 'opacitymedium').' classfortooltip" title="'.dol_escape_htmltag($title).'">'.img_warning('').' '.$langs->trans('OutlookMailboxMissing').'</span>';
        }
    }
    print '<br>';
}
print '<span class="opacitymedium">'.$langs->trans('OutlookUsersHelp').'</span>';
print '</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('OutlookCategory').'</td><td>';
print '<input type="text" name="category" class="flat minwidth200" maxlength="100" value="'.dol_escape_htmltag(getDolGlobalString('EQUIPMENTMANAGER_OUTLOOK_CATEGORY')).'"> ';
print '<span class="opacitymedium">'.$langs->trans('OutlookCategoryHelp').'</span></td></tr>';

print '</table>';
print '</div>';
print '<div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div>';
print '</form>';
print '<br>';

// ─── Microsoft account ("user" mode) ─────────────────────────────────────────
if ($curMode === 'user') {
    print load_fiche_titre($langs->trans('OutlookAccount'), '', '');
    $acc = EqmOutlookCalendar::userToken();
    print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
    print '<tr class="oddeven"><td>';
    if ($acc) {
        // transnoentitiesnoconv: the parameter is escaped here (trans() would escape it a second time)
        print img_picto('', 'tick').' '.$langs->transnoentitiesnoconv('OutlookSignedInAs', '<b>'.dol_escape_htmltag($acc['name'] ?: $acc['upn']).'</b>'.($acc['name'] && $acc['upn'] ? ' ('.dol_escape_htmltag($acc['upn']).')' : ''));
        print ' <span class="opacitymedium">'.$langs->trans('OutlookSignedInSince', dol_print_date((int) $acc['date'], 'dayhour', 'tzuserrel')).'</span>';
        if (!empty($acc['error'])) {
            print '<div class="warning">'.$langs->trans('OutlookSignInExpired').'<br><span class="small">'.dol_escape_htmltag(dol_trunc($acc['error'], 300)).'</span></div>';
        }
    } else {
        print img_warning().' '.$langs->trans('OutlookNotSignedIn');
    }
    print '</td><td class="right nowraponall">';
    if ($curEntry !== '') {
        print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" style="display:inline">';
        print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="login">';
        print '<input type="submit" class="butAction" value="'.dol_escape_htmltag($langs->trans($acc ? 'OutlookSignInAgain' : 'OutlookSignIn')).'">';
        print '</form>';
    } else {
        print '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans('OutlookSignInNeedsSave')).'">'.$langs->trans('OutlookSignIn').'</span>';
    }
    if ($acc) {
        print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" style="display:inline">';
        print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="logout">';
        print '<input type="submit" class="butActionDelete" value="'.dol_escape_htmltag($langs->trans('OutlookSignOut')).'">';
        print '</form>';
    }
    print '</td></tr>';
    print '<tr class="oddeven"><td colspan="2"><span class="opacitymedium">'.$langs->trans('OutlookRedirectUri').'</span><br>';
    print '<input type="text" class="flat quatrevingtpercent" readonly value="'.dol_escape_htmltag(EqmOutlookCalendar::redirectUri()).'" onclick="this.select()">';
    print '</td></tr>';
    print '</table></div>';
    print '<br>';
}

// ─── Test / sync ─────────────────────────────────────────────────────────────
print load_fiche_titre($langs->trans('OutlookConnection'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="oddeven"><td>'.$langs->trans('OutlookTestHelp').'</td><td class="right nowraponall">';
print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=test&token='.newToken().'">'.$langs->trans('OutlookTest').'</a>';
if (EqmOutlookCalendar::isEnabled()) {
    print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=syncnow&token='.newToken().'">'.$langs->trans('OutlookSyncNow').'</a>';
} else {
    print '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans('OutlookSyncNeedsEnabled')).'">'.$langs->trans('OutlookSyncNow').'</span>';
}
print '</td></tr>';

if ($testResult !== null) {
    print '<tr class="oddeven"><td colspan="2">';
    if (!$testResult['token']) {
        print '<div class="error">'.$langs->trans('OutlookTestTokenFailed').': '.dol_escape_htmltag($testResult['error']).'</div>';
    } else {
        $accUpn = '';
        if ($curMode === 'user') {
            $acc = EqmOutlookCalendar::userToken();
            $accUpn = $acc ? $acc['upn'] : '';
            $hasPerm = in_array('Calendars.ReadWrite', $testResult['scopes'], true);
            print '<div class="'.($hasPerm ? 'ok' : 'warning').'">'.$langs->trans('OutlookTestSignedIn', $accUpn).': ';
            print $hasPerm ? $langs->trans('OutlookTestScopeOk') : $langs->trans('OutlookTestScopeMissing', implode(', ', $testResult['scopes']) ?: '-');
        } else {
            $hasPerm = in_array('Calendars.ReadWrite', $testResult['roles'], true);
            print '<div class="'.($hasPerm ? 'ok' : 'warning').'">'.$langs->trans('OutlookTestToken').': ';
            print $hasPerm ? $langs->trans('OutlookTestRoleOk') : $langs->trans('OutlookTestRoleMissing', implode(', ', $testResult['roles']) ?: '-');
        }
        print '</div>';
        if (empty($testResult['users'])) {
            print '<div class="opacitymedium">'.$langs->trans('OutlookTestNoUsers').'</div>';
        }
        foreach ($testResult['users'] as $mail => $r) {
            print '<div>'.($r === true ? img_picto('', 'tick') : img_warning()).' '.dol_escape_htmltag($mail).': ';
            $text = '';
            if ($r === true) {
                $text = $langs->trans('OutlookTestCalendarOk');
            } elseif (EqmOutlookCalendar::isMissingMailboxError($r)) {
                $text = $langs->trans('OutlookMailboxMissing');
            } elseif ($curMode === 'user' && ($r === 'Calendar is read-only for the app' || preg_match('/^HTTP (403|404) (ErrorAccessDenied|ErrorItemNotFound)\b/', $r))) {
                // Colleague's calendar not shared with the signed-in account (or only with read access)
                $text = $langs->trans('OutlookTestNoAccess', $mail, $accUpn);
            } elseif ($r === 'Calendar is read-only for the app') {
                $text = $langs->trans('OutlookTestReadOnly');
            }
            if ($text !== '') {
                print $text;
                if ($r !== true && strpos($r, 'HTTP ') === 0) {
                    // Microsoft's answer as detail
                    print ' <span class="opacitymedium small">('.dol_escape_htmltag(dol_trunc($r, 120)).')</span>';
                }
            } else {
                print dol_escape_htmltag($r);
            }
            print '</div>';
        }
    }
    print '</td></tr>';
}

if ($syncResult !== null) {
    print '<tr class="oddeven"><td colspan="2"><div class="'.($syncResult['errors'] ? 'warning' : 'ok').'">';
    print $langs->trans('OutlookSyncResult', $syncResult['orders'], $syncResult['created'], $syncResult['updated'], $syncResult['deleted'], $syncResult['unchanged'], $syncResult['errors']);
    foreach ($syncResult['messages'] as $m) {
        print '<br>'.dol_escape_htmltag($m);
    }
    print '</div></td></tr>';
}

// Scheduled job
$resJ = $db->query("SELECT rowid, status, datelastrun, lastresult, lastoutput FROM ".MAIN_DB_PREFIX."cronjob WHERE label = 'EqmOutlookCalendarSync' AND entity = ".((int) $conf->entity));
$job = $resJ ? $db->fetch_object($resJ) : null;
print '<tr class="oddeven"><td>'.$langs->trans('OutlookCronJob').'</td><td class="right">';
if ($job) {
    print '<a href="'.DOL_URL_ROOT.'/cron/card.php?id='.((int) $job->rowid).'">'.($job->status ? $langs->trans('Enabled') : $langs->trans('Disabled')).'</a>';
    if ($job->datelastrun) {
        print ' <span class="opacitymedium">· '.$langs->trans('OutlookCronLastRun').' '.dol_print_date($db->jdate($job->datelastrun), 'dayhour', 'tzuserrel').'</span>';
    }
} else {
    print '<span class="opacitymedium">'.$langs->trans('OutlookCronJobMissing').'</span>';
}
print '</td></tr>';
print '</table></div>';
print '<br>';

// ─── Status of the events ────────────────────────────────────────────────────
print load_fiche_titre($langs->trans('OutlookEvents'), '', '');
$sql = "SELECT oe.fk_intervention, oe.mailbox, oe.event_id, oe.date_sync, oe.last_error, f.ref, f.dateo";
$sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_outlook_event AS oe";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."fichinter AS f ON f.rowid = oe.fk_intervention";
$sql .= " WHERE oe.entity = ".((int) $conf->entity);
$sql .= " ORDER BY (oe.last_error IS NULL), f.dateo DESC LIMIT 50";
$res = $db->query($sql);
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Ref').'</td><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('OutlookMailbox').'</td><td>'.$langs->trans('OutlookLastSync').'</td><td>'.$langs->trans('Status').'</td></tr>';
$n = 0;
while ($res && ($o = $db->fetch_object($res))) {
    $n++;
    print '<tr class="oddeven">';
    print '<td>'.($o->ref ? '<a href="'.DOL_URL_ROOT.'/fichinter/card.php?id='.((int) $o->fk_intervention).'">'.dol_escape_htmltag($o->ref).'</a>' : '#'.((int) $o->fk_intervention)).'</td>';
    print '<td>'.($o->dateo ? dol_print_date($db->jdate($o->dateo), 'dayhour') : '-').'</td>';
    print '<td>'.dol_escape_htmltag($o->mailbox).'</td>';
    print '<td>'.($o->date_sync ? dol_print_date($db->jdate($o->date_sync), 'dayhour', 'tzuserrel') : '-').'</td>';
    print '<td>';
    if ($o->last_error) {
        print img_warning().' <span class="small">'.dol_escape_htmltag(dol_trunc($o->last_error, 160)).'</span>';
    } elseif ($o->event_id) {
        print img_picto('', 'tick').' '.$langs->trans('OutlookInCalendar');
    } else {
        print '-';
    }
    print '</td></tr>';
}
if (!$n) {
    print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('OutlookNoEvents').'</td></tr>';
}
print '</table></div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
