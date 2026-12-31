<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

dol_include_once('/equipmentmanager/class/equipment.class.php');

/**
 * Contact persons of a service order, shown on the service report, the acceptance protocol and
 * in the PWA. Only read here: the contacts are kept with the standard contact tabs of Dolibarr.
 *
 * - Client contact ("Ansprechpartner Auftraggeber"): the contact with the role "Kundenkontakt"
 *   (CUSTOMER) on the service order, else on the linked order, else on the linked quote.
 * - On-site contact ("Ansprechpartner vor Ort"): the contact with the role "Ansprechpartner vor
 *   Ort" on the service order (exception for one order), else the contact of the Objektadresse
 *   with that role as default role (contact card, field "Roles"), else the only contact of the
 *   Objektadresse. With several contacts and none of them marked nothing is shown, so the report
 *   never names the wrong person.
 */
class EqmOrderContacts
{
    /** Code of the contact role "Ansprechpartner vor Ort" (service orders, external contacts) */
    const ONSITE_CODE = 'EQMONSITE';

    /**
     * Create the contact role "Ansprechpartner vor Ort" for service orders if missing (module
     * init and update); also active again if it was switched off
     *
     * @param DoliDB $db Database handler
     * @return int Rowid of the role, <= 0 on error
     */
    public static function ensureOnsiteRole($db)
    {
        foreach (array('propal', 'commande', 'fichinter') as $element) {
            $sql = "INSERT IGNORE INTO ".MAIN_DB_PREFIX."c_type_contact (element, source, code, libelle, active, module, position)";
            $sql .= " VALUES ('".$element."', 'external', '".self::ONSITE_CODE."', 'Ansprechpartner vor Ort', 1, NULL, 60)";
            if (!$db->query($sql)) {
                return -1;
            }
        }
        return self::onsiteRoleId($db, false);
    }

    /**
     * Rowid of the role "Ansprechpartner vor Ort"
     *
     * @param DoliDB $db         Database handler
     * @param bool   $activeOnly Only if the role is active
     * @return int 0 if missing
     */
    public static function onsiteRoleId($db, $activeOnly = true)
    {
        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."c_type_contact";
        $sql .= " WHERE element = 'fichinter' AND source = 'external' AND code = '".self::ONSITE_CODE."'";
        if ($activeOnly) {
            $sql .= " AND active = 1";
        }
        $res = $db->query($sql);
        if ($res && ($obj = $db->fetch_object($res))) {
            return (int) $obj->rowid;
        }
        return 0;
    }

    /**
     * Both contact persons of a service order
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @return array{client: Contact|null, onsite: Contact|null} The same person only once (on site)
     */
    public static function forServiceOrder($db, $fichinterId)
    {
        $client = self::clientContact($db, $fichinterId);
        $onsite = self::onsiteContact($db, $fichinterId);
        if ($client && $onsite && (int) $client->id === (int) $onsite->id) {
            $client = null;
        }
        return array('client' => $client, 'onsite' => $onsite);
    }

    /**
     * Client contact: role "Kundenkontakt" on the service order, the linked order or the linked quote
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @return Contact|null
     */
    public static function clientContact($db, $fichinterId)
    {
        $fichinterId = (int) $fichinterId;
        if ($fichinterId <= 0) {
            return null;
        }
        $contact = self::contactWithRole($db, 'fichinter', array($fichinterId), 'CUSTOMER');
        if ($contact) {
            return $contact;
        }
        $orders = Equipment::getLinkedDocumentIds($db, 'fichinter', $fichinterId, 'commande');
        $contact = self::contactWithRole($db, 'commande', $orders, 'CUSTOMER');
        if ($contact) {
            return $contact;
        }
        $quotes = Equipment::getLinkedDocumentIds($db, 'fichinter', $fichinterId, 'propal');
        foreach ($orders as $orderId) {
            $quotes = array_merge($quotes, Equipment::getLinkedDocumentIds($db, 'commande', $orderId, 'propal'));
        }
        return self::contactWithRole($db, 'propal', $quotes, 'CUSTOMER');
    }

    /**
     * On-site contact: role on the service order, default role at the Objektadresse, or its only contact
     *
     * @param DoliDB $db          Database handler
     * @param int    $fichinterId Service order id
     * @return Contact|null
     */
    public static function onsiteContact($db, $fichinterId)
    {
        $fichinterId = (int) $fichinterId;
        if ($fichinterId <= 0) {
            return null;
        }
        $contact = self::contactWithRole($db, 'fichinter', array($fichinterId), self::ONSITE_CODE);
        if (!$contact) {
            $contact = self::inheritedContact($db, 'fichinter', $fichinterId, self::ONSITE_CODE);
        }
        return $contact ?: self::addressContact($db, Equipment::getInterventionAddressId($db, $fichinterId));
    }

    /**
     * Contact of a role on the documents a document was made from (service order: order and
     * quote, order: quote)
     *
     * @param DoliDB $db      Database handler
     * @param string $element Element of the document
     * @param int    $id      Document id
     * @param string $code    Contact role
     * @return Contact|null
     */
    public static function inheritedContact($db, $element, $id, $code)
    {
        if ($element === 'commande') {
            return self::contactWithRole($db, 'propal', Equipment::getLinkedDocumentIds($db, 'commande', $id, 'propal'), $code);
        }
        if ($element !== 'fichinter') {
            return null;
        }
        $orders = Equipment::getLinkedDocumentIds($db, 'fichinter', $id, 'commande');
        $contact = self::contactWithRole($db, 'commande', $orders, $code);
        if ($contact) {
            return $contact;
        }
        $quotes = Equipment::getLinkedDocumentIds($db, 'fichinter', $id, 'propal');
        foreach ($orders as $orderId) {
            $quotes = array_merge($quotes, Equipment::getLinkedDocumentIds($db, 'commande', $orderId, 'propal'));
        }
        return self::contactWithRole($db, 'propal', $quotes, $code);
    }

    /**
     * On-site contact of an Objektadresse: its contact with that default role, else its only contact
     *
     * @param DoliDB $db        Database handler
     * @param int    $addressId Company id
     * @return Contact|null
     */
    public static function addressContact($db, $addressId)
    {
        if ($addressId <= 0) {
            return null;
        }
        $roleId = self::onsiteRoleId($db);
        if ($roleId > 0) {
            $sql = "SELECT sc.fk_socpeople AS id FROM ".MAIN_DB_PREFIX."societe_contacts sc";
            $sql .= " JOIN ".MAIN_DB_PREFIX."socpeople sp ON sp.rowid = sc.fk_socpeople AND sp.statut = 1";
            $sql .= " WHERE sc.fk_soc = ".((int) $addressId)." AND sc.fk_c_type_contact = ".((int) $roleId);
            $sql .= " ORDER BY sc.rowid LIMIT 1";
            $contact = self::fetchFirst($db, $sql);
            if ($contact) {
                return $contact;
            }
        }

        $sql = "SELECT rowid AS id FROM ".MAIN_DB_PREFIX."socpeople";
        $sql .= " WHERE fk_soc = ".((int) $addressId)." AND statut = 1 LIMIT 2";
        $res = $db->query($sql);
        if ($res && $db->num_rows($res) == 1) {
            return self::fetchContact($db, (int) $db->fetch_object($res)->id);
        }
        return null;
    }

    /**
     * Name and phone numbers of a contact, e.g. for the PWA
     *
     * @param Contact   $contact     Contact
     * @param Translate $outputlangs Language (salutation)
     * @return array{id: int, name: string, phone: string, mobile: string}
     */
    public static function summary($contact, $outputlangs)
    {
        $outputlangs->load('dict');
        return array(
            'id' => (int) $contact->id,
            'name' => trim((string) $contact->getFullName($outputlangs, 1)),
            'phone' => trim((string) $contact->phone_pro),
            'mobile' => trim((string) $contact->phone_mobile),
        );
    }

    /**
     * One line for documents: "Herr Max Mustermann  ·  Tel.: 02508 123456  ·  Mobil: 0171 1234567"
     *
     * @param Contact   $contact     Contact
     * @param Translate $outputlangs Output language
     * @return string
     */
    public static function documentLine($contact, $outputlangs)
    {
        $outputlangs->load('equipmentmanager@equipmentmanager');
        $c = self::summary($contact, $outputlangs);
        $parts = array($c['name']);
        if ($c['phone'] !== '') {
            $parts[] = $outputlangs->transnoentities('PdfContactPhone').' '.$c['phone'];
        }
        if ($c['mobile'] !== '') {
            $parts[] = $outputlangs->transnoentities('PdfContactMobile').' '.$c['mobile'];
        }
        return implode('  ·  ', array_filter($parts, 'strlen'));
    }

    /**
     * First active contact linked with a role to one of the documents
     *
     * @param DoliDB $db      Database handler
     * @param string $element Element of the documents (fichinter, commande, propal)
     * @param int[]  $ids     Document ids
     * @param string $code    Role code
     * @return Contact|null
     */
    protected static function contactWithRole($db, $element, $ids, $code)
    {
        $ids = array_filter(array_map('intval', (array) $ids));
        if (empty($ids)) {
            return null;
        }
        $sql = "SELECT ec.fk_socpeople AS id FROM ".MAIN_DB_PREFIX."element_contact ec";
        $sql .= " JOIN ".MAIN_DB_PREFIX."c_type_contact tc ON tc.rowid = ec.fk_c_type_contact";
        $sql .= " AND tc.element = '".$db->escape($element)."' AND tc.source = 'external' AND tc.code = '".$db->escape($code)."'";
        $sql .= " JOIN ".MAIN_DB_PREFIX."socpeople sp ON sp.rowid = ec.fk_socpeople AND sp.statut = 1";
        $sql .= " WHERE ec.element_id IN (".implode(',', $ids).")";
        $sql .= " ORDER BY ec.rowid LIMIT 1";
        return self::fetchFirst($db, $sql);
    }

    /**
     * Contact of the first row of a query with the column "id"
     *
     * @param DoliDB $db  Database handler
     * @param string $sql Query
     * @return Contact|null
     */
    protected static function fetchFirst($db, $sql)
    {
        $res = $db->query($sql);
        if ($res && ($obj = $db->fetch_object($res))) {
            return self::fetchContact($db, (int) $obj->id);
        }
        return null;
    }

    /**
     * @param DoliDB $db Database handler
     * @param int    $id Contact id
     * @return Contact|null
     */
    protected static function fetchContact($db, $id)
    {
        if ($id <= 0) {
            return null;
        }
        require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
        $contact = new Contact($db);
        return $contact->fetch($id) > 0 ? $contact : null;
    }
}
