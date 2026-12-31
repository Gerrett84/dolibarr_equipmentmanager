<?php
/* Copyright (C) 2026 Equipment Manager
 * New equipment created from a quote, order or service order, and the buttons other modules
 * add to the equipment of an order.
 */

dol_include_once('/equipmentmanager/lib/order_type.lib.php');
dol_include_once('/equipmentmanager/class/equipment.class.php');

/** @return array<string,array{0:string,1:string,2:string,3:string}> element => class file, class, module right, equipment tab */
function eqmOrderElements()
{
    return array(
        'fichinter' => array('/fichinter/class/fichinter.class.php', 'Fichinter', 'ficheinter', '/equipmentmanager/intervention_equipment.php'),
        'propal' => array('/comm/propal/class/propal.class.php', 'Propal', 'propal', '/equipmentmanager/propal_equipment.php'),
        'commande' => array('/commande/class/commande.class.php', 'Commande', 'commande', '/equipmentmanager/commande_equipment.php'),
    );
}

/**
 * The order equipment is created for
 *
 * @param DoliDB $db      Database handler
 * @param User   $user    User
 * @param string $element 'fichinter', 'propal' or 'commande'
 * @param int    $id      Order id
 * @return array{element:string,order:CommonObject,addressid:int,type:string,url:string}|null null without right or order
 */
function eqmOrderContext($db, $user, $element, $id)
{
    $elements = eqmOrderElements();
    if (!isset($elements[$element]) || (int) $id <= 0 || $user->socid > 0 || !$user->hasRight($elements[$element][2], 'creer')) {
        return null;
    }
    list($file, $class, , $tab) = $elements[$element];
    require_once DOL_DOCUMENT_ROOT.$file;
    $order = new $class($db);
    if ($order->fetch((int) $id) <= 0 || !in_array((int) $order->entity, array_map('intval', explode(',', getEntity($order->element))), true)) {
        return null;
    }
    $address = Equipment::getObjectAddressForDocument($db, $element, (int) $order->id);
    $type = eqmOrderType($db, $element, (int) $order->id);

    return array(
        'element' => $element,
        'order' => $order,
        'addressid' => $address ? (int) $address->id : 0,
        'type' => $type === 'mixed' ? '' : $type,
        'url' => dol_buildpath($tab, 1).'?id='.((int) $order->id),
    );
}

/**
 * Link a new equipment to the order it was created from
 *
 * @param DoliDB $db          Database handler
 * @param User   $user        User
 * @param array  $context     Result of eqmOrderContext()
 * @param int    $equipmentId Equipment id
 * @param string $type        Link type
 * @return bool
 */
function eqmLinkNewEquipment($db, $user, $context, $equipmentId, $type)
{
    $element = $context['element'];
    $orderId = (int) $context['order']->id;
    if (!isset(eqmOrderTypes()[$type])) {
        return false;
    }
    $typeBefore = eqmOrderType($db, $element, $orderId);
    if ($element === 'fichinter') {
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_link";
        $sql .= " (fk_intervention, fk_equipment, link_type, date_creation, fk_user_creat)";
        $sql .= " VALUES (".$orderId.", ".((int) $equipmentId).", '".$db->escape($type)."', '".$db->idate(dol_now())."', ".((int) $user->id).")";
        if (!$db->query($sql)) {
            return false;
        }
        Equipment::getInterventionAddressId($db, $orderId); // first equipment anchors the Objektadresse
    } else {
        dol_include_once('/equipmentmanager/class/documentequipmentlink.class.php');
        $link = new DocumentEquipmentLink($db, $element);
        $link->fk_document = $orderId;
        $link->fk_equipment = (int) $equipmentId;
        $link->link_type = $type;
        if ($link->create($user) <= 0) {
            return false;
        }
    }
    if ($typeBefore !== 'mixed') {
        eqmSetOrderType($db, $element, $orderId, $type);
    }

    return true;
}

/**
 * Button "Neue Anlage" of an order
 *
 * @param string $element Element
 * @param int    $id      Order id
 * @param string $back    '' = equipment tab, 'report' = service report
 * @return string HTML, '' without right
 */
function eqmNewEquipmentButton($element, $id, $back = '')
{
    global $user, $langs;

    $elements = eqmOrderElements();
    if (!isset($elements[$element]) || !$user->hasRight($elements[$element][2], 'creer') || !$user->hasRight('equipmentmanager', 'equipment', 'write')) {
        return '';
    }
    $langs->load('equipmentmanager@equipmentmanager');
    $url = dol_buildpath('/equipmentmanager/equipment_edit.php', 1).'?action=create&linkto='.$element.'&linkid='.((int) $id).($back ? '&back='.$back : '');

    return '<a class="button small smallpaddingimp" href="'.$url.'"><span class="fa fa-plus paddingright"></span>'.$langs->trans('NewEquipment').'</a>';
}

/**
 * Buttons of other modules for one equipment of an order (hook "eqmEquipmentRowActions")
 *
 * @param CommonObject $order       Quote, order or service order
 * @param int          $equipmentId Equipment id
 * @param string       $linkType    Link type
 * @return string HTML
 */
function eqmEquipmentRowActions($order, $equipmentId, $linkType)
{
    global $hookmanager;

    $action = '';
    $parameters = array('equipmentid' => (int) $equipmentId, 'linktype' => (string) $linkType);
    $hookmanager->executeHooks('eqmEquipmentRowActions', $parameters, $order, $action);

    return (string) $hookmanager->resPrint;
}
