<?php
/* Copyright (C) 2024-2025 Equipment Manager
 * WebCal / ICS calendar feed for service order appointments.
 * Subscribe via webcal:// URL in iOS Calendar or any calendar app.
 *
 * Authentication: ?token=EQUIPMENTMANAGER_CAL_SECRET constant value
 * Token is shown in Equipment Manager admin setup page.
 */

ob_start(); // catch any stray PHP output so it can't corrupt the ICS response
error_reporting(0);
ini_set('display_errors', 0);

// No Dolibarr session needed — token-based auth only
define('NOLOGIN', '1');
define('NOCSRFCHECK', '1');
define('NOREQUIREHTML', '1');
define('NOTOKENRENEWAL', '1');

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
if (!$res && file_exists("../main.inc.php")) {
    $res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Dolibarr not found');
}

// Token validation
dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');

// Personal token ("<userid>.<hmac>"): the feed only contains the orders of that user.
// The former shared token is no longer accepted - it exposed every order to everybody.
$token = isset($_GET['token']) ? trim($_GET['token']) : '';
$calUser = eqmCalendarUserFromToken($db, $token);

if ($calUser === null) {
    header('HTTP/1.1 403 Forbidden');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Access denied. Invalid, outdated or missing token - please subscribe again from your profile or the PWA settings.');
}

// Query service orders with dates: all open ones, finished ones of the last 12 months
dol_include_once('/equipmentmanager/class/equipment.class.php');
Equipment::ensureInterventionAddressTable($db);
$sql  = "SELECT f.rowid, f.ref, f.dateo, f.datee, f.description, f.fk_statut,";
$sql .= " s.nom as societe_name,";
$sql .= " u.firstname as tech_firstname, u.lastname as tech_lastname,";
$sql .= " MIN(addr_s.address) as obj_address,";
$sql .= " MIN(addr_s.zip) as obj_zip,";
$sql .= " MIN(addr_s.town) as obj_town,";
$sql .= " MIN(addr_s.nom) as obj_name";
$sql .= " FROM ".MAIN_DB_PREFIX."fichinter as f";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = f.fk_soc";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user as u ON u.rowid = f.fk_user_author";
// Objektadresse via linked equipment (equipmentmanager_intervention_link, set as soon as
// equipment is added to the order) - NOT via intervention_detail, which only has rows once
// actual work/checklist entries exist and would leave the address empty on a fresh order.
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_link as lnk ON lnk.fk_intervention = f.rowid";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment as eq ON eq.rowid = lnk.fk_equipment";
// Since v6.1.8 the order stores its own Objektadresse (also without equipment)
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."equipmentmanager_intervention_address as ia ON ia.fk_intervention = f.rowid";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as addr_s ON addr_s.rowid = COALESCE(ia.fk_address, eq.fk_address)";
$sql .= " WHERE f.entity IN (".getEntity('intervention').")";
$sql .= " AND ".eqmInterventionAccessSql($calUser, 'f');   // only orders the user is assigned to
// Finished orders (2 = billed, 3 = closed) stay in the calendar, otherwise the subscribed
// calendar removes the appointment as soon as the order is closed
$sql .= " AND (f.fk_statut IN (0, 1)";
$sql .= " OR (f.fk_statut IN (2, 3) AND f.dateo >= '".$db->idate(dol_time_plus_duree(dol_now(), -12, 'm'))."'))";
$sql .= " AND f.dateo IS NOT NULL";
$sql .= " GROUP BY f.rowid";
$sql .= " ORDER BY f.dateo ASC";

$resql = $db->query($sql);

// ICS helper: format timestamp as UTC
function icsDate($ts) {
    if (!$ts) {
        return null;
    }
    return gmdate('Ymd\THis\Z', $ts);
}

// ICS helper: fold long lines per RFC 5545 (max 75 octets)
function icsFold($str) {
    $out = '';
    $limit = 75;
    while (strlen($str) > $limit) {
        $part = mb_strcut($str, 0, $limit, 'UTF-8');
        $out .= $part."\r\n ";
        $str = substr($str, strlen($part));
        $limit = 74; // the leading space of a continuation line counts
    }
    $out .= $str;
    return $out;
}

// ICS helper: escape text values
function icsEscape($str) {
    $str = str_replace('\\', '\\\\', $str);
    $str = str_replace(';', '\;', $str);
    $str = str_replace(',', '\,', $str);
    $str = str_replace("\n", '\n', $str);
    $str = str_replace("\r", '', $str);
    return $str;
}

ob_end_clean(); // discard any stray output (PHP warnings etc.) before ICS headers
header('Content-Type: text/calendar; charset=UTF-8');
header('Content-Disposition: inline; filename="serviceorders.ics"');
header('Cache-Control: no-cache, no-store');

$prodId = '-//EquipmentManager//ServiceOrders//DE';
$calName = 'Serviceauftraege';

echo "BEGIN:VCALENDAR\r\n";
echo "VERSION:2.0\r\n";
echo icsFold("PRODID:".$prodId)."\r\n";
echo "CALSCALE:GREGORIAN\r\n";
echo "METHOD:PUBLISH\r\n";
echo icsFold("X-WR-CALNAME:".$calName)."\r\n";
echo "X-WR-TIMEZONE:Europe/Berlin\r\n";
echo "X-PUBLISHED-TTL:PT1H\r\n";
// Times are exported as local Europe/Berlin time (see below), so the zone is defined here
echo "BEGIN:VTIMEZONE\r\nTZID:Europe/Berlin\r\n";
echo "BEGIN:DAYLIGHT\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\nTZNAME:CEST\r\nDTSTART:19700329T020000\r\nRRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU\r\nEND:DAYLIGHT\r\n";
echo "BEGIN:STANDARD\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\nTZNAME:CET\r\nDTSTART:19701025T030000\r\nRRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU\r\nEND:STANDARD\r\n";
echo "END:VTIMEZONE\r\n";

if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        // Raw string extraction for TZ-independent all-day detection
        $dateoRaw = !empty($obj->dateo) ? (string)$obj->dateo : '';
        $dateeRaw = !empty($obj->datee) ? (string)$obj->datee : '';
        $timeStartVal = (strlen($dateoRaw) >= 16) ? substr($dateoRaw, 11, 5) : '';
        $timeEndVal   = (strlen($dateeRaw) >= 16) ? substr($dateeRaw, 11, 5) : '';
        $dateStartStr = (strlen($dateoRaw) >= 10) ? str_replace('-', '', substr($dateoRaw, 0, 10)) : '';
        $dateEndStr   = (strlen($dateeRaw) >= 10) ? str_replace('-', '', substr($dateeRaw, 0, 10)) : '';

        $isAllDay = !empty($dateStartStr) && $timeStartVal === '00:00'
                    && (empty($dateeRaw) || $timeEndVal === '00:00' || $timeEndVal === '23:59');

        // dateo/datee hold the local wall-clock time as entered (stored with the PHP time
        // zone, usually UTC on the server). Export it as Europe/Berlin local time - converting
        // it as UTC shifted every appointment by one hour (two in summer).
        $wallStart = strtotime(substr($dateoRaw, 0, 19).' UTC');
        $wallEnd   = (strlen($dateeRaw) >= 16) ? strtotime(substr($dateeRaw, 0, 19).' UTC') : 0;
        if (!$wallEnd || $wallEnd <= $wallStart) {
            $wallEnd = $wallStart + 3600;
        }

        // Summary: "INT-0001 – Objektname" (fallback: Adresse, then Kundenname)
        // Finished orders are marked with a check mark
        $summary = ((int) $obj->fk_statut >= 2 ? "\u{2713} " : '').$obj->ref;
        $objName = trim($obj->obj_name);
        if ($objName) {
            $summary .= ' - '.$objName;
        } elseif ($obj->obj_address) {
            $addrShort = trim($obj->obj_address.($obj->obj_town ? ', '.$obj->obj_town : ''));
            $summary .= ' - '.$addrShort;
        } elseif ($obj->societe_name) {
            $summary .= ' - '.$obj->societe_name;
        }

        // Location from address
        $locParts = array();
        if ($obj->obj_address) {
            $locParts[] = $obj->obj_address;
        }
        $cityPart = trim($obj->obj_zip.' '.$obj->obj_town);
        if ($cityPart) {
            $locParts[] = $cityPart;
        }
        $location = implode(', ', $locParts);

        // Description
        $description = $obj->description ? strip_tags($obj->description) : '';

        $uid = 'serviceorder-'.$obj->rowid.'@equipmentmanager';
        $dtStamp = icsDate(time());

        echo "BEGIN:VEVENT\r\n";
        echo icsFold("UID:".$uid)."\r\n";
        echo "DTSTAMP:".$dtStamp."\r\n";

        if ($isAllDay) {
            // RFC 5545: all-day events use VALUE=DATE (date only, no time)
            // DTEND is exclusive: must be the day AFTER the last day of the event
            // The stored end day is the last day of the event (backend 00:00, PWA 23:59)
            echo "DTSTART;VALUE=DATE:".$dateStartStr."\r\n";
            $lastDay = ($dateEndStr !== '' && $dateEndStr >= $dateStartStr) ? substr($dateeRaw, 0, 10) : substr($dateoRaw, 0, 10);
            $dtEndAllDay = gmdate('Ymd', strtotime($lastDay.' 12:00:00 UTC') + 86400);
            echo "DTEND;VALUE=DATE:".$dtEndAllDay."\r\n";
        } else {
            echo "DTSTART;TZID=Europe/Berlin:".gmdate('Ymd\THis', $wallStart)."\r\n";
            echo "DTEND;TZID=Europe/Berlin:".gmdate('Ymd\THis', $wallEnd)."\r\n";
        }

        echo icsFold("SUMMARY:".icsEscape($summary))."\r\n";
        if ($location) {
            echo icsFold("LOCATION:".icsEscape($location))."\r\n";
        }
        if ($description) {
            echo icsFold("DESCRIPTION:".icsEscape($description))."\r\n";
        }
        echo "STATUS:CONFIRMED\r\n";
        echo "END:VEVENT\r\n";
    }
}

echo "END:VCALENDAR\r\n";
$db->close();
