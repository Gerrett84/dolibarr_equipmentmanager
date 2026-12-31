<?php
/* Copyright (C) 2026 Equipment Manager
 * Order type (maintenance, service, installation) of quotes, orders and service orders.
 * The type belongs to the whole order; the link type of every linked equipment follows it.
 */

/** Field name on service orders, quotes and orders (same key: Dolibarr carries it over) */
define('EQM_ORDER_TYPE_FIELD', 'equipmentmanager_order_type');

/** @return array<string,string> type => translation key */
function eqmOrderTypes()
{
    return array(
        'maintenance' => 'EqmOrderTypeMaintenance',
        'service' => 'EqmOrderTypeService',
        'montage' => 'EqmOrderTypeMontage',
    );
}

/**
 * Tables of an element
 *
 * @param string $element 'fichinter', 'propal' or 'commande'
 * @return array{0:string,1:string,2:string} link table, its order column, extrafields table
 */
function eqmOrderTypeTables($element)
{
    $p = MAIN_DB_PREFIX;
    if ($element === 'propal') {
        return array($p.'equipmentmanager_propal_equipment', 'fk_propal', $p.'propal_extrafields');
    }
    if ($element === 'commande') {
        return array($p.'equipmentmanager_commande_equipment', 'fk_commande', $p.'commande_extrafields');
    }
    return array($p.'equipmentmanager_intervention_link', 'fk_intervention', $p.'fichinter_extrafields');
}

/**
 * The type set on the order itself
 *
 * @param DoliDB $db      Database handler
 * @param string $element Element
 * @param int    $id      Order id
 * @return string Type or ''
 */
function eqmStoredOrderType($db, $element, $id)
{
    list(, , $extra) = eqmOrderTypeTables($element);
    // No field yet (module not re-activated): the query fails, nothing is stored
    $res = $db->query("SELECT ".EQM_ORDER_TYPE_FIELD." as t FROM ".$extra." WHERE fk_object = ".(int) $id);
    $row = $res ? $db->fetch_object($res) : null;

    return $row && isset(eqmOrderTypes()[(string) $row->t]) ? (string) $row->t : '';
}

/**
 * Type of an order: the stored one, else the common type of its equipment
 *
 * @param DoliDB $db      Database handler
 * @param string $element Element
 * @param int    $id      Order id
 * @return string Type, '' (not chosen yet) or 'mixed' (older order with different types)
 */
function eqmOrderType($db, $element, $id)
{
    list($links, $col) = eqmOrderTypeTables($element);
    $types = array();
    $res = $db->query("SELECT DISTINCT link_type FROM ".$links." WHERE ".$col." = ".(int) $id);
    while ($res && ($row = $db->fetch_object($res))) {
        $types[] = $row->link_type;
    }
    if (count($types) > 1) {
        return 'mixed';
    }
    $stored = eqmStoredOrderType($db, $element, $id);

    return $stored !== '' ? $stored : (string) ($types[0] ?? '');
}

/**
 * Set the type of an order and of all its equipment
 *
 * @param DoliDB $db      Database handler
 * @param string $element Element
 * @param int    $id      Order id
 * @param string $type    Type
 * @return bool
 */
function eqmSetOrderType($db, $element, $id, $type)
{
    if ((int) $id <= 0) {
        return false;
    }
    list($links, $col, $extra) = eqmOrderTypeTables($element);
    if ($type === '' && eqmOrderLinkCount($db, $element, $id) === 0) {
        return (bool) $db->query("UPDATE ".$extra." SET ".EQM_ORDER_TYPE_FIELD." = NULL WHERE fk_object = ".(int) $id);
    }
    if (!isset(eqmOrderTypes()[$type])) {
        return false;
    }
    $res = $db->query("SELECT rowid FROM ".$extra." WHERE fk_object = ".(int) $id);
    if ($res && $db->num_rows($res)) {
        $db->query("UPDATE ".$extra." SET ".EQM_ORDER_TYPE_FIELD." = '".$db->escape($type)."' WHERE fk_object = ".(int) $id);
    } else {
        $db->query("INSERT INTO ".$extra." (fk_object, ".EQM_ORDER_TYPE_FIELD.") VALUES (".(int) $id.", '".$db->escape($type)."')");
    }

    return (bool) $db->query("UPDATE ".$links." SET link_type = '".$db->escape($type)."' WHERE ".$col." = ".(int) $id);
}

/**
 * May the order type still be changed? Drafts always, released documents while no equipment
 * is linked
 *
 * @param DoliDB       $db     Database handler
 * @param CommonObject $object Quote, order or service order
 * @return bool
 */
function eqmOrderTypeChangeable($db, $object)
{
    $status = isset($object->statut) ? (int) $object->statut : (int) ($object->status ?? 0);

    return $status === 0 || eqmOrderLinkCount($db, $object->element, $object->id) === 0;
}

/** @return int Number of equipment of an order */
function eqmOrderLinkCount($db, $element, $id)
{
    list($links, $col) = eqmOrderTypeTables($element);
    $res = $db->query("SELECT COUNT(*) AS nb FROM ".$links." WHERE ".$col." = ".(int) $id);

    return ($res && ($row = $db->fetch_object($res))) ? (int) $row->nb : 0;
}

/** @return string Select of the order type, with an empty entry while it may stay open */
function eqmOrderTypeSelect($db, $element, $id, $disabled = false)
{
    global $langs;

    $type = eqmOrderType($db, $element, $id);
    $out = '<select name="order_type" class="flat minwidth150"'.($disabled ? ' disabled' : '').'>';
    if ($type === '' || $type === 'mixed' || eqmOrderLinkCount($db, $element, $id) === 0) {
        $out .= '<option value="">'.$langs->trans($type === 'mixed' ? 'EqmOrderTypeMixed' : 'EqmOrderTypeNone').'</option>';
    }
    foreach (eqmOrderTypes() as $code => $key) {
        $out .= '<option value="'.$code.'"'.($type === $code ? ' selected' : '').'>'.$langs->trans($key).'</option>';
    }

    return $out.'</select>';
}

/**
 * Backend tab "Anlagen": choose the order type. Once chosen, only the link button of this
 * type is shown; older orders with different types keep all three.
 *
 * @param DoliDB $db      Database handler
 * @param string $element Element
 * @param int    $id      Order id
 * @param bool   $canEdit May the user change the order?
 * @return void
 */
function eqmPrintOrderTypeBar($db, $element, $id, $canEdit)
{
    global $langs;

    $langs->load('equipmentmanager@equipmentmanager');
    $type = eqmOrderType($db, $element, $id);

    dol_include_once('/equipmentmanager/lib/order_equipment.lib.php');
    print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'?id='.(int) $id.'" style="margin-bottom:10px;">';
    print '<input type="hidden" name="token" value="'.newToken().'">';
    print '<input type="hidden" name="action" value="set_order_type">';
    print '<strong>'.$langs->trans('EqmOrderType').':</strong> ';
    print eqmOrderTypeSelect($db, $element, $id, !$canEdit).' ';
    if ($canEdit) {
        print '<input type="submit" class="button smallpaddingimp" value="'.$langs->trans('Save').'">';
    }
    print ' &nbsp; '.eqmNewEquipmentButton($element, $id);
    if (!$canEdit) {
        print ' <span class="opacitymedium">'.$langs->trans('EqmOrderTypeLocked').'</span>';
    }
    print '</form>';

    if ($type !== '' && $type !== 'mixed') {
        $hide = array('a[href*="action=update_link_type"]');
        foreach (array_keys(eqmOrderTypes()) as $code) {
            if ($code !== $type) {
                $hide[] = 'a[href*="action=link&"][href*="link_type='.$code.'&"]';
                $hide[] = 'button[onclick*="bulkLinkAs(\'' .$code.'\')"]';
            }
        }
        $hide[] = 'select[name="link_type"]';
        print '<style>'.implode(',', $hide).'{display:none !important;}</style>';
    }
}

/**
 * Create the field "Auftragsart" of service orders, quotes and orders
 *
 * @param DoliDB $db Database handler
 * @return void
 */
function eqmEnsureOrderTypeField($db)
{
    require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
    foreach (array('fichinter', 'propal', 'commande') as $element) {
        $extrafields = new ExtraFields($db);
        $extrafields->fetch_name_optionals_label($element);
        if (isset($extrafields->attributes[$element]['label'][EQM_ORDER_TYPE_FIELD])) {
            continue;
        }
        $res = $extrafields->addExtraField(
            EQM_ORDER_TYPE_FIELD,
            'EqmOrderType',
            'select',
            99,
            '',
            $element,
            0,
            0,
            '',
            array('options' => eqmOrderTypes()),
            0,
            '',
            '-1',
            '',
            '',
            '',
            'equipmentmanager@equipmentmanager',
            'isModEnabled("equipmentmanager")',
            0,
            0
        );
        if ($res <= 0) {
            dol_syslog('eqmEnsureOrderTypeField '.$element.': '.$extrafields->error, LOG_WARNING);
        }
    }
}
