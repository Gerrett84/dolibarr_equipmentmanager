<?php
/* Copyright (C) 2026 Equipment Manager
 * Order type, contact persons and technician on the card and in the create form of quotes,
 * orders and service orders. The same order of fields everywhere: order type, Objektadresse,
 * client contact, on-site contact, technician (service orders only).
 */

dol_include_once('/equipmentmanager/class/ordercontacts.class.php');
dol_include_once('/equipmentmanager/lib/order_type.lib.php');

/**
 * @param string $element 'fichinter', 'propal' or 'commande'
 * @return array<string,array{0:string,1:string,2:string}> field => source, contact role, translation key
 */
function eqmContactFields($element)
{
    $fields = array(
        'client' => array('external', 'CUSTOMER', 'EqmFieldContactClient'),
        'onsite' => array('external', EqmOrderContacts::ONSITE_CODE, 'EqmFieldContactOnsite'),
    );
    if ($element === 'fichinter') {
        $fields['technician'] = array('internal', 'INTERVENING', 'EqmFieldTechnician');
    }
    return $fields;
}

/** Card of a document */
function eqmOrderCardUrl($element, $id)
{
    $pages = array('fichinter' => '/fichinter/card.php', 'propal' => '/comm/propal/card.php', 'commande' => '/commande/card.php');
    return DOL_URL_ROOT.$pages[$element].'?id='.((int) $id);
}

/** Page that saves the fields (the equipment tab of the document) */
function eqmOrderSaveUrl($element)
{
    $pages = array('fichinter' => 'intervention_equipment', 'propal' => 'propal_equipment', 'commande' => 'commande_equipment');
    return dol_buildpath('/equipmentmanager/'.$pages[$element].'.php', 1);
}

/** Ids set on the document itself */
function eqmContactFieldIds($object, $which)
{
    list($source, $code) = eqmContactFields($object->element === 'fichinter' ? 'fichinter' : $object->element)[$which];
    $list = $object->liste_contact(-1, $source, 0, $code);

    return is_array($list) ? array_map(function ($c) {
        return (int) $c['id'];
    }, $list) : array();
}

/**
 * Active contacts of the client and of an Objektadresse
 *
 * @return array<string,array<int,string>> group label => id => name
 */
function eqmContactChoices($db, $socid, $addressId)
{
    global $langs;

    $socids = array();
    if ($addressId > 0) {
        $socids[$langs->transnoentitiesnoconv('ObjectAddress')] = (int) $addressId;
    }
    if ($socid > 0 && !in_array((int) $socid, $socids, true)) {
        $socids[$langs->transnoentitiesnoconv('ThirdParty')] = (int) $socid;
    }
    $groups = array();
    foreach ($socids as $label => $id) {
        $res = $db->query("SELECT rowid AS id, firstname, lastname FROM ".MAIN_DB_PREFIX."socpeople"
            ." WHERE fk_soc = ".((int) $id)." AND statut = 1 ORDER BY lastname, firstname");
        while ($res && ($c = $db->fetch_object($res))) {
            $groups[$label][(int) $c->id] = trim($c->firstname.' '.$c->lastname);
        }
    }
    return $groups;
}

/** @return array<int,string> Users that can be chosen as technician */
function eqmTechnicianChoices($db)
{
    global $conf;

    $users = array();
    $res = $db->query("SELECT rowid AS id, firstname, lastname, login FROM ".MAIN_DB_PREFIX."user"
        ." WHERE statut = 1 AND (fk_soc IS NULL OR fk_soc = 0) AND entity IN (0, ".((int) $conf->entity).") ORDER BY lastname, firstname");
    while ($res && ($u = $db->fetch_object($res))) {
        $users[(int) $u->id] = trim($u->firstname.' '.$u->lastname) ?: $u->login;
    }
    return $users;
}

/** @return array<string,array<int,string>> Choices of a field of an existing document */
function eqmContactFieldChoices($db, $object, $which)
{
    if ($which === 'technician') {
        return array('' => eqmTechnicianChoices($db));
    }
    $address = 0;
    if ($which === 'onsite') {
        $soc = Equipment::getObjectAddressForDocument($db, $object->element, (int) $object->id);
        $address = $soc ? (int) $soc->id : 0;
    }
    return eqmContactChoices($db, (int) $object->socid, $address);
}

/** <option> list, optionally grouped */
function eqmContactOptions($groups, $selected)
{
    $out = '<option value="0">&nbsp;</option>';
    foreach ($groups as $label => $choices) {
        $out .= $label !== '' ? '<optgroup label="'.dol_escape_htmltag($label).'">' : '';
        foreach ($choices as $id => $name) {
            $out .= '<option value="'.$id.'"'.(in_array($id, $selected, true) ? ' selected' : '').'>'.dol_escape_htmltag($name).'</option>';
        }
        $out .= $label !== '' ? '</optgroup>' : '';
    }
    return $out;
}

/** Shown value: the persons set on the document, else the one that applies anyway */
function eqmContactFieldValue($db, $object, $which)
{
    global $langs;

    $out = array();
    if ($which === 'technician') {
        require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
        foreach (eqmContactFieldIds($object, $which) as $id) {
            $u = new User($db);
            if ($u->fetch($id) > 0) {
                $out[] = $u->getNomUrl(1);
            }
        }
        return implode('<br>', $out);
    }

    require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
    $hint = '';
    $contacts = array();
    foreach (eqmContactFieldIds($object, $which) as $id) {
        $c = new Contact($db);
        if ($c->fetch($id) > 0) {
            $contacts[] = $c;
        }
    }
    if (!$contacts) {
        $code = eqmContactFields($object->element)[$which][1];
        $c = EqmOrderContacts::inheritedContact($db, $object->element, (int) $object->id, $code);
        $key = 'EqmContactFromOrder';
        if (!$c && $which === 'onsite') {
            $soc = Equipment::getObjectAddressForDocument($db, $object->element, (int) $object->id);
            $c = $soc ? EqmOrderContacts::addressContact($db, (int) $soc->id) : null;
            $key = 'EqmContactFromAddress';
        }
        if ($c) {
            $contacts[] = $c;
            $hint = ' <span class="opacitymedium">('.$langs->trans($key).')</span>';
        }
    }
    foreach ($contacts as $c) {
        $phone = trim($c->phone_mobile ?: $c->phone_pro);
        $out[] = $c->getNomUrl(1).($phone !== '' ? ' &nbsp; '.dol_print_phone($phone, '', 0, 0, 'AC_TEL') : '').$hint;
    }

    return implode('<br>', $out);
}

/** Start and end of a small save form on a card */
function eqmCardForm($element, $id, $action, $inner)
{
    global $langs;

    $out = '<form method="POST" action="'.eqmOrderSaveUrl($element).'">';
    $out .= '<input type="hidden" name="token" value="'.newToken().'">';
    $out .= '<input type="hidden" name="id" value="'.((int) $id).'">';
    $out .= '<input type="hidden" name="action" value="'.$action.'">';
    $out .= '<input type="hidden" name="backto" value="card">'.$inner;
    $out .= ' <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
    $out .= ' <a class="button button-cancel smallpaddingimp" href="'.eqmOrderCardUrl($element, $id).'">'.$langs->trans('Cancel').'</a>';
    return $out.'</form>';
}

/** One row of the card with label and pencil */
function eqmCardRow($class, $label, $editUrl, $value)
{
    global $langs;

    $out = '<tr class="field_eqm '.$class.'"><td><table class="nobordernopadding centpercent"><tr><td>'.$label.'</td>';
    if ($editUrl !== '') {
        $out .= '<td class="right"><a class="editfielda reposition" href="'.$editUrl.'">'.img_edit($langs->trans('Modify'), 1).'</a></td>';
    }
    return $out.'</tr></table></td><td class="valuefield">'.$value.'</td></tr>';
}

/**
 * Rows of the card: order type, client contact, on-site contact, technician - moved to the top
 * of the card with the Objektadresse after the order type
 *
 * @return string
 */
function eqmCardRows($db, $object, $action)
{
    global $user, $langs;

    $element = $object->element;
    $id = (int) $object->id;
    $rights = array('fichinter' => 'ficheinter', 'propal' => 'propal', 'commande' => 'commande');
    $canEdit = $user->hasRight($rights[$element], 'creer');
    $langs->load('equipmentmanager@equipmentmanager');
    $card = eqmOrderCardUrl($element, $id);

    // Order type
    $type = eqmOrderType($db, $element, $id);
    $label = $type === 'mixed' ? 'EqmOrderTypeMixed' : ($type === '' ? '' : eqmOrderTypes()[$type]);
    $value = $label === '' ? '' : $langs->trans($label);
    $url = '';
    if ($canEdit && eqmOrderTypeChangeable($db, $object)) {
        if ($action === 'edit_eqm_type') {
            $value = eqmCardForm($element, $id, 'set_order_type', eqmOrderTypeSelect($db, $element, $id));
        } else {
            $url = $card.'&action=edit_eqm_type&token='.newToken();
        }
    }
    $out = eqmCardRow('field_eqm_type', $langs->trans('EqmOrderType'), $url, $value);

    $editing = ($action === 'edit_eqm_contact' && $canEdit) ? GETPOST('which', 'aZ09') : '';
    foreach (eqmContactFields($element) as $which => $field) {
        $url = '';
        if ($editing === $which) {
            require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
            $select = '<input type="hidden" name="which" value="'.$which.'">';
            $select .= '<select name="contact_id" id="eqm_contact_'.$which.'" class="flat minwidth300">';
            $select .= eqmContactOptions(eqmContactFieldChoices($db, $object, $which), eqmContactFieldIds($object, $which));
            $select .= '</select>'.ajax_combobox('eqm_contact_'.$which);
            $value = eqmCardForm($element, $id, 'set_contact', $select);
        } else {
            $value = eqmContactFieldValue($db, $object, $which);
            if ($canEdit) {
                $url = $card.'&action=edit_eqm_contact&which='.$which.'&token='.newToken();
            }
        }
        $out .= eqmCardRow('field_eqm_'.$which, $langs->trans($field[2]), $url, $value);
    }

    // Native DOM moves: jQuery would run the scripts inside the rows a second time
    $out .= '<script nonce="'.getNonce().'">
    jQuery(document).ready(function() {
        var type = document.querySelector("tr.field_eqm_type"), body = type.parentNode;
        var cell = body.querySelector("td.'.$element.'_extras_eqm_object_address");
        var address = body.querySelector("tr.field_eqm_object_address") || (cell && cell.closest("tr"));
        var rows = [type, address].concat(["client", "onsite", "technician"].map(function(w) { return body.querySelector("tr.field_eqm_" + w); }));
        rows.reverse().forEach(function(row) { if (row) body.insertBefore(row, body.firstChild); });
        var extra = body.querySelector("td.'.$element.'_extras_equipmentmanager_order_type");
        if (extra) extra.closest("tr").style.display = "none";
    });
    </script>';

    return $out;
}

/**
 * Additional rows of the create form and the common order of its fields
 *
 * @return string
 */
function eqmCreateRows($db, $element)
{
    global $langs;

    require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
    $langs->load('equipmentmanager@equipmentmanager');
    $socid = GETPOSTINT('socid');
    $out = '';

    // Companies flagged as Objektadresse with their contacts
    $sites = array();
    $sql = "SELECT s.rowid, s.nom, s.town FROM ".MAIN_DB_PREFIX."societe s";
    $sql .= " INNER JOIN ".MAIN_DB_PREFIX."societe_extrafields se ON se.fk_object = s.rowid AND se.equipmentmanager_object_address = 1";
    $sql .= " WHERE s.entity IN (".getEntity('societe').") ORDER BY s.town, s.nom";
    $res = $db->query($sql);
    while ($res && ($s = $db->fetch_object($res))) {
        $sites[(int) $s->rowid] = $s->nom.($s->town ? ' - '.$s->town : '');
    }

    // Quotes and orders have the Objektadresse as extrafield, service orders get the same field here
    if ($element === 'fichinter') {
        $current = GETPOSTINT('eqm_fk_address');
        $out .= '<tr class="field_eqm_create_address"><td>'.$langs->trans('ObjectAddress').'</td><td>';
        $out .= '<select name="eqm_fk_address" id="eqm_fk_address" class="flat minwidth300"><option value="0">&nbsp;</option>';
        foreach ($sites as $id => $name) {
            $out .= '<option value="'.$id.'"'.($id === $current ? ' selected' : '').'>'.dol_escape_htmltag($name).'</option>';
        }
        $out .= '</select>'.ajax_combobox('eqm_fk_address').'</td></tr>';
    }

    $contacts = array(); // company id => contacts, for the on-site list of the chosen address
    foreach (array_keys($sites + array($socid => '')) as $id) {
        foreach (eqmContactChoices($db, $id, 0) as $choices) {
            foreach ($choices as $cid => $name) {
                $contacts[$id][] = array($cid, $name);
            }
        }
    }

    foreach (eqmContactFields($element) as $which => $field) {
        $name = 'eqm_contact_'.$which;
        $groups = $which === 'technician' ? array('' => eqmTechnicianChoices($db)) : eqmContactChoices($db, $socid, 0);
        $out .= '<tr class="field_eqm_create_'.$which.'"><td>'.$langs->trans($field[2]).'</td><td>';
        $out .= '<select name="'.$name.'" id="'.$name.'" class="flat minwidth300">';
        $out .= eqmContactOptions($groups, array(GETPOSTINT($name))).'</select>'.ajax_combobox($name);
        if ($which === 'client') {
            $out .= '<input type="hidden" name="eqm_create_fields" value="1">';
        }
        $out .= '</td></tr>';
    }

    $labels = array(
        'address' => $langs->transnoentitiesnoconv('ObjectAddress'),
        'client' => $langs->transnoentitiesnoconv('ThirdParty'),
    );
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $out .= '<script nonce="'.getNonce().'">
    jQuery(document).ready(function() {
        var own = document.querySelector("tr.field_eqm_create_client"), body = own.parentNode;
        function row(selector) { var el = body.querySelector(selector); return el && el.closest("tr"); }
        function after(target, rows) {
            rows.forEach(function(r) { if (target && r) { body.insertBefore(r, target.nextSibling); target = r; } });
        }

        // Quotes and orders: same order of the standard fields, "Standardkontakt" replaced by the two fields
        var standard = row("[name=contactid]");
        if (standard) standard.style.display = "none";
        if ('.json_encode($element === 'commande').') {
            after(row("[name=demand_reason_id]"), [row("[name=availability_id]"), row("[name^=liv_], [name^=date_livraison], [name^=delivery_date]")]);
            var model = row("[name=model]"), tags = row("[name=\'categories[]\']");
            if (model && tags) body.insertBefore(tags, model);
        }

        // Own fields directly after the client
        var fields = [row("tr.field_options_equipmentmanager_order_type td"), row("tr.field_eqm_create_address td") || row("tr.field_options_eqm_object_address td"),
            own, row("tr.field_eqm_create_onsite td"), row("tr.field_eqm_create_technician td"), row("tr.field_options_equipmentmanager_flat_rate td")];
        var before = standard || row("[name=description]");
        fields.forEach(function(r) { if (r && before) body.insertBefore(r, before); });

        // On-site contact: contacts of the chosen Objektadresse and of the client
        var contacts = '.json_encode($contacts, $flags).', labels = '.json_encode($labels, $flags).', client = '.((int) $socid).';
        var address = jQuery("#eqm_fk_address, [name=options_eqm_object_address]");
        var onsite = jQuery("#eqm_contact_onsite");
        function fill() {
            var chosen = onsite.val(), id = parseInt(address.val(), 10) || 0;
            onsite.empty().append(new Option("", "0"));
            [[id, labels.address], [client === id ? 0 : client, labels.client]].forEach(function(g) {
                if (!g[0] || !contacts[g[0]]) return;
                var group = jQuery("<optgroup>").attr("label", g[1]);
                contacts[g[0]].forEach(function(c) { group.append(new Option(c[1], c[0])); });
                onsite.append(group);
            });
            onsite.val(chosen);
            if (!onsite.val()) onsite.val("0");
            onsite.trigger("change.select2");
        }
        address.on("change", fill);
        fill();
    });
    </script>';

    return $out;
}

/**
 * Replace the person of a field (0 = nobody)
 *
 * @return bool
 */
function eqmSetContactField($db, $object, $which, $id, $user)
{
    $fields = eqmContactFields($object->element);
    if (!isset($fields[$which])) {
        return false;
    }
    $allowed = array();
    foreach (eqmContactFieldChoices($db, $object, $which) as $choices) {
        $allowed += $choices;
    }
    if ($id !== 0 && !isset($allowed[$id])) {
        return false;
    }
    return eqmStoreContact($db, $object, $fields[$which][0], $fields[$which][1], $id);
}

/** @return bool Replace the contacts of one role on a document */
function eqmStoreContact($db, $object, $source, $code, $id)
{
    $db->begin();
    $list = $object->liste_contact(-1, $source, 0, $code);
    foreach (is_array($list) ? $list : array() as $c) {
        if ($object->delete_contact($c['rowid']) < 0) {
            $db->rollback();
            return false;
        }
    }
    if ($id > 0 && $object->add_contact($id, $code, $source) < 0) {
        $db->rollback();
        return false;
    }
    $db->commit();

    return true;
}
