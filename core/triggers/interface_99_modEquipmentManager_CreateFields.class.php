<?php
/* Copyright (C) 2026 Equipment Manager
 * Saves the contact persons, technician and Objektadresse chosen in the create form of a quote,
 * order or service order
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

class InterfaceCreateFields extends DolibarrTriggers
{
    public function __construct($db)
    {
        $this->db = $db;

        $this->name = preg_replace('/^Interface/i', '', get_class($this));
        $this->family = "equipmentmanager";
        $this->description = "Equipment Manager: fields of the create form of quotes, orders and service orders";
        $this->version = '1.0';
        $this->picto = 'equipmentmanager@equipmentmanager';
    }

    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        $events = array('FICHINTER_CREATE' => 'fichinter', 'PROPAL_CREATE' => 'propal', 'ORDER_CREATE' => 'commande');
        // Only documents created with the form in the backend
        if (!isset($events[$action]) || empty($object->id) || !GETPOSTINT('eqm_create_fields') || GETPOST('action', 'aZ09') !== 'add') {
            return 0;
        }
        dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');

        if ($events[$action] === 'fichinter' && GETPOSTINT('eqm_fk_address') > 0) {
            Equipment::setInterventionAddressId($this->db, $object->id, GETPOSTINT('eqm_fk_address'), $user);
        }
        foreach (eqmContactFields($events[$action]) as $which => $field) {
            $id = GETPOSTINT('eqm_contact_'.$which);
            if ($id > 0 && !eqmStoreContact($this->db, $object, $field[0], $field[1], $id)) {
                setEventMessages($object->error, $object->errors, 'warnings'); // never block the new document
            }
        }

        return 1;
    }
}
