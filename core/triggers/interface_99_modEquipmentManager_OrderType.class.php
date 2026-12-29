<?php
/* Copyright (C) 2026 Equipment Manager
 * Changing the order type on the card changes the type of all linked equipment.
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

class InterfaceOrderType extends DolibarrTriggers
{
    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;

        $this->name = preg_replace('/^Interface/i', '', get_class($this));
        $this->family = "equipmentmanager";
        $this->description = "Equipment Manager: equipment follows the order type";
        $this->version = '1.0';
        $this->picto = 'equipmentmanager@equipmentmanager';
    }

    /**
     * Run trigger
     *
     * @param string       $action Event code
     * @param CommonObject $object Object
     * @param User         $user   User doing the action
     * @param Translate    $langs  Translations
     * @param Conf         $conf   Configuration
     * @return int <0 if KO, 0 if nothing done, >0 if OK
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        $elements = array('FICHINTER_MODIFY' => 'fichinter', 'PROPAL_MODIFY' => 'propal', 'ORDER_MODIFY' => 'commande');
        if (!isset($elements[$action]) || empty($object->id)) {
            return 0;
        }
        // Released documents stay as they are
        $status = isset($object->statut) ? (int) $object->statut : (int) ($object->status ?? 0);
        if ($status !== 0) {
            return 0;
        }
        dol_include_once('/equipmentmanager/lib/order_type.lib.php');
        $type = eqmStoredOrderType($this->db, $elements[$action], (int) $object->id);
        if ($type === '') {
            return 0;
        }

        return eqmSetOrderType($this->db, $elements[$action], (int) $object->id, $type) ? 1 : -1;
    }
}
