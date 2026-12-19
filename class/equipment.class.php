<?php
/* Copyright (C) 2024 Equipment Manager
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

class Equipment extends CommonObject
{
    public $element = 'equipment';
    public $table_element = 'equipmentmanager_equipment';
    public $picto = 'generic';
    
    public $fk_element = 'fk_equipment';
    
    public $fields = array(
        'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => -1, 'position' => 1, 'notnull' => 1, 'index' => 1),
        'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'position' => 10, 'notnull' => 1, 'index' => 1, 'searchall' => 1),
        'equipment_number' => array('type' => 'varchar(128)', 'label' => 'EquipmentNumber', 'enabled' => 1, 'visible' => 1, 'position' => 20, 'notnull' => 1, 'index' => 1, 'searchall' => 1),
        'equipment_number_mode' => array('type' => 'varchar(10)', 'label' => 'Mode', 'enabled' => 1, 'visible' => 0, 'position' => 21, 'default' => 'auto'),
        'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'visible' => 1, 'position' => 30, 'notnull' => 1, 'searchall' => 1),
        'fk_soc' => array('type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'ThirdParty', 'enabled' => 1, 'visible' => 1, 'position' => 40),
        'fk_address' => array('type' => 'integer', 'label' => 'ObjectAddress', 'enabled' => 1, 'visible' => 1, 'position' => 45),
        'location_note' => array('type' => 'text', 'label' => 'LocationNote', 'enabled' => 1, 'visible' => 1, 'position' => 50),
        'equipment_type' => array('type' => 'varchar(50)', 'label' => 'Type', 'enabled' => 1, 'visible' => 1, 'position' => 60, 'notnull' => 1, 'arrayofkeyval' => array(
            'door_swing' => 'DoorSwing',
            'door_sliding' => 'DoorSliding',
            'fire_door' => 'FireDoor',
            'door_closer' => 'DoorCloser',
            'hold_open' => 'HoldOpen',
            'rws' => 'RWS',
            'rwa' => 'RWA',
            'gate_swing' => 'GateSwing',
            'gate_sliding' => 'GateSliding',
            'gate_sectional' => 'GateSectional',
            'gate_upandover' => 'GateUpAndOver',
            'other' => 'Other'
        )),
        'serial_number' => array('type' => 'varchar(255)', 'label' => 'SerialNumber', 'enabled' => 1, 'visible' => 1, 'position' => 70),
        'installation_date' => array('type' => 'date', 'label' => 'InstallationDate', 'enabled' => 1, 'visible' => 1, 'position' => 80),
        'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'position' => 90, 'default' => '1', 'arrayofkeyval' => array('0' => 'Inactive', '1' => 'Active')),
        'maintenance_month' => array('type' => 'integer', 'label' => 'MaintenanceMonth', 'enabled' => 1, 'visible' => 1, 'position' => 91),
        'planned_duration' => array('type' => 'integer', 'label' => 'PlannedDuration', 'enabled' => 1, 'visible' => 1, 'position' => 92),
        'fk_contract' => array('type' => 'integer:Contrat:contrat/class/contrat.class.php', 'label' => 'Contract', 'enabled' => 1, 'visible' => 1, 'position' => 93),
        'maintenance_interval' => array('type' => 'varchar(20)', 'label' => 'MaintenanceInterval', 'enabled' => 1, 'visible' => 1, 'position' => 94, 'arrayofkeyval' => array('yearly' => 'IntervalYearly', 'semi_annual' => 'IntervalSemiAnnual')),
        'last_maintenance_date' => array('type' => 'date', 'label' => 'LastMaintenanceDate', 'enabled' => 1, 'visible' => -2, 'position' => 95),
        'next_maintenance_date' => array('type' => 'date', 'label' => 'NextMaintenanceDate', 'enabled' => 1, 'visible' => -2, 'position' => 95),
        'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'visible' => 0, 'position' => 100),
        'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'visible' => 0, 'position' => 110),
        'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'position' => 500),
        'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'position' => 501),
        'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'position' => 510),
        'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'position' => 511),
        'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'position' => 1000),
        'entity' => array('type' => 'integer', 'label' => 'Entity', 'enabled' => 1, 'visible' => 0, 'default' => '1', 'position' => 1000),
    );

    public $rowid;
    public $ref;
    public $equipment_number;
    public $equipment_number_mode;
    public $label;
    public $equipment_type;
    public $manufacturer;
    public $door_wings;
    public $fk_soc;
    public $fk_address;
    public $location_note;
    public $serial_number;
    public $installation_date;
    public $status;
    public $maintenance_month;
    public $planned_duration;
    public $fk_contract;
    public $maintenance_interval;
    public $battery_install_month;
    public $battery_install_year;
    public $battery_replacement_cycle;
    public $fire_protection;
    public $smoke_detector_install_month;
    public $smoke_detector_install_year;
    public $smoke_detector_replacement_cycle;
    public $last_maintenance_date;
    public $next_maintenance_date;
    public $note_public;
    public $note_private;
    public $date_creation;
    public $tms;
    public $fk_user_creat;
    public $fk_user_modif;
    public $import_key;
    public $entity;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        global $conf;

        $error = 0;

        $this->db->begin();

        if (empty($this->ref)) {
            $this->ref = $this->getNextNumRef();
        }

        // Generate equipment number if auto mode
        if ($this->equipment_number_mode == 'auto' || empty($this->equipment_number)) {
            $this->equipment_number = $this->getNextEquipmentNumber();
            $this->equipment_number_mode = 'auto';
        }

        $now = dol_now();

        $sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
        $sql .= "ref,";
        $sql .= "equipment_number,";
        $sql .= "equipment_number_mode,";
        $sql .= "label,";
        $sql .= "equipment_type,";
        $sql .= "manufacturer,";
        $sql .= "door_wings,";
        $sql .= "fk_soc,";
        $sql .= "fk_address,";
        $sql .= "location_note,";
        $sql .= "serial_number,";
        $sql .= "installation_date,";
        $sql .= "status,";
        $sql .= "maintenance_month,";
        $sql .= "planned_duration,";
        $sql .= "fk_contract,";
        $sql .= "maintenance_interval,";
        $sql .= "battery_install_month,";
        $sql .= "battery_install_year,";
        $sql .= "battery_replacement_cycle,";
        $sql .= "fire_protection,";
        $sql .= "smoke_detector_install_month,";
        $sql .= "smoke_detector_install_year,";
        $sql .= "smoke_detector_replacement_cycle,";
        $sql .= "note_public,";
        $sql .= "note_private,";
        $sql .= "date_creation,";
        $sql .= "fk_user_creat,";
        $sql .= "entity";
        $sql .= ") VALUES (";
        $sql .= "'".$this->db->escape($this->ref)."',";
        $sql .= "'".$this->db->escape($this->equipment_number)."',";
        $sql .= "'".$this->db->escape($this->equipment_number_mode)."',";
        $sql .= "'".$this->db->escape($this->label)."',";
        $sql .= "'".$this->db->escape($this->equipment_type)."',";
        $sql .= ($this->manufacturer ? "'".$this->db->escape($this->manufacturer)."'" : 'NULL').",";
        $sql .= ($this->door_wings ? "'".$this->db->escape($this->door_wings)."'" : 'NULL').",";
        $sql .= ($this->fk_soc > 0 ? $this->fk_soc : 'NULL').",";
        $sql .= ($this->fk_address > 0 ? $this->fk_address : 'NULL').",";
        $sql .= ($this->location_note ? "'".$this->db->escape($this->location_note)."'" : 'NULL').",";
        $sql .= ($this->serial_number ? "'".$this->db->escape($this->serial_number)."'" : 'NULL').",";
        $sql .= ($this->installation_date ? "'".$this->db->idate($this->installation_date)."'" : 'NULL').",";
        $sql .= (isset($this->status) ? $this->status : 1).",";
        $sql .= ($this->maintenance_month > 0 ? (int)$this->maintenance_month : 'NULL').",";
        $sql .= ($this->planned_duration > 0 ? (int)$this->planned_duration : 'NULL').",";
        $sql .= ($this->fk_contract > 0 ? (int)$this->fk_contract : 'NULL').",";
        $sql .= ($this->maintenance_interval ? "'".$this->db->escape($this->maintenance_interval)."'" : 'NULL').",";
        $sql .= ($this->battery_install_month > 0 ? (int)$this->battery_install_month : 'NULL').",";
        $sql .= ($this->battery_install_year > 0 ? (int)$this->battery_install_year : 'NULL').",";
        $sql .= ($this->battery_replacement_cycle > 0 ? (int)$this->battery_replacement_cycle : 'NULL').",";
        $sql .= (isset($this->fire_protection) && $this->fire_protection !== null ? (int)$this->fire_protection : 'NULL').",";
        $sql .= ($this->smoke_detector_install_month > 0 ? (int)$this->smoke_detector_install_month : 'NULL').",";
        $sql .= ($this->smoke_detector_install_year > 0 ? (int)$this->smoke_detector_install_year : 'NULL').",";
        $sql .= ($this->smoke_detector_replacement_cycle > 0 ? (int)$this->smoke_detector_replacement_cycle : 'NULL').",";
        $sql .= ($this->note_public ? "'".$this->db->escape($this->note_public)."'" : 'NULL').",";
        $sql .= ($this->note_private ? "'".$this->db->escape($this->note_private)."'" : 'NULL').",";
        $sql .= "'".$this->db->idate($now)."',";
        $sql .= ($user->id > 0 ? $user->id : 'NULL').",";
        $sql .= $conf->entity;
        $sql .= ")";

        dol_syslog(get_class($this)."::create", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if (!$resql) {
            $error++;
            $this->errors[] = "Error ".$this->db->lasterror();
        }

        if (!$error) {
            $this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
        }

        if (!$error) {
            $this->db->commit();
            return $this->id;
        } else {
            $this->db->rollback();
            return -1;
        }
    }

    public function fetch($id, $ref = null)
    {
        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.$this->table_element;
        if (!empty($ref)) {
            $sql .= " WHERE ref = '".$this->db->escape($ref)."'";
        } else {
            $sql .= " WHERE rowid = ".(int) $id;
        }

        dol_syslog(get_class($this)."::fetch", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if ($resql) {
            if ($this->db->num_rows($resql)) {
                $obj = $this->db->fetch_object($resql);

                $this->id = $obj->rowid;
                $this->ref = $obj->ref;
                $this->equipment_number = $obj->equipment_number;
                $this->equipment_number_mode = $obj->equipment_number_mode;
                $this->label = $obj->label;
                $this->equipment_type = $obj->equipment_type;
                $this->manufacturer = $obj->manufacturer;
                $this->door_wings = $obj->door_wings;
                $this->fk_soc = $obj->fk_soc;
                $this->fk_address = $obj->fk_address;
                $this->location_note = $obj->location_note;
                $this->serial_number = $obj->serial_number;
                $this->installation_date = $this->db->jdate($obj->installation_date);
                $this->status = $obj->status;
                $this->maintenance_month = $obj->maintenance_month;
                $this->planned_duration = $obj->planned_duration;
                $this->fk_contract = $obj->fk_contract;
                $this->maintenance_interval = $obj->maintenance_interval;
                $this->battery_install_month = $obj->battery_install_month;
                $this->battery_install_year = $obj->battery_install_year;
                $this->battery_replacement_cycle = $obj->battery_replacement_cycle;
                $this->fire_protection = $obj->fire_protection;
                $this->smoke_detector_install_month = $obj->smoke_detector_install_month;
                $this->smoke_detector_install_year = $obj->smoke_detector_install_year;
                $this->smoke_detector_replacement_cycle = $obj->smoke_detector_replacement_cycle;
                $this->last_maintenance_date = $this->db->jdate($obj->last_maintenance_date);
                $this->next_maintenance_date = $this->db->jdate($obj->next_maintenance_date);
                $this->note_public = $obj->note_public;
                $this->note_private = $obj->note_private;
                $this->date_creation = $this->db->jdate($obj->date_creation);
                $this->tms = $this->db->jdate($obj->tms);
                $this->fk_user_creat = $obj->fk_user_creat;
                $this->fk_user_modif = $obj->fk_user_modif;
                $this->import_key = $obj->import_key;
                $this->entity = $obj->entity;

                return 1;
            }
            return 0;
        } else {
            $this->errors[] = 'Error '.$this->db->lasterror();
            return -1;
        }
    }

    public function update(User $user, $notrigger = 0)
    {
        $error = 0;

        $this->db->begin();

        $sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
        $sql .= " equipment_number = '".$this->db->escape($this->equipment_number)."',";
        $sql .= " equipment_number_mode = '".$this->db->escape($this->equipment_number_mode)."',";
        $sql .= " label = '".$this->db->escape($this->label)."',";
        $sql .= " equipment_type = '".$this->db->escape($this->equipment_type)."',";
        $sql .= " manufacturer = ".($this->manufacturer ? "'".$this->db->escape($this->manufacturer)."'" : 'NULL').",";
        $sql .= " door_wings = ".($this->door_wings ? "'".$this->db->escape($this->door_wings)."'" : 'NULL').",";
        $sql .= " fk_soc = ".($this->fk_soc > 0 ? $this->fk_soc : 'NULL').",";
        $sql .= " fk_address = ".($this->fk_address > 0 ? $this->fk_address : 'NULL').",";
        $sql .= " location_note = ".($this->location_note ? "'".$this->db->escape($this->location_note)."'" : 'NULL').",";
        $sql .= " serial_number = ".($this->serial_number ? "'".$this->db->escape($this->serial_number)."'" : 'NULL').",";
        $sql .= " installation_date = ".($this->installation_date ? "'".$this->db->idate($this->installation_date)."'" : 'NULL').",";
        $sql .= " status = ".(isset($this->status) ? $this->status : 1).",";
        $sql .= " maintenance_month = ".($this->maintenance_month > 0 ? (int)$this->maintenance_month : 'NULL').",";
        $sql .= " planned_duration = ".($this->planned_duration > 0 ? (int)$this->planned_duration : 'NULL').",";
        $sql .= " fk_contract = ".($this->fk_contract > 0 ? (int)$this->fk_contract : 'NULL').",";
        $sql .= " maintenance_interval = ".($this->maintenance_interval ? "'".$this->db->escape($this->maintenance_interval)."'" : 'NULL').",";
        $sql .= " battery_install_month = ".($this->battery_install_month > 0 ? (int)$this->battery_install_month : 'NULL').",";
        $sql .= " battery_install_year = ".($this->battery_install_year > 0 ? (int)$this->battery_install_year : 'NULL').",";
        $sql .= " battery_replacement_cycle = ".($this->battery_replacement_cycle > 0 ? (int)$this->battery_replacement_cycle : 'NULL').",";
        $sql .= " fire_protection = ".(isset($this->fire_protection) && $this->fire_protection !== null ? (int)$this->fire_protection : 'NULL').",";
        $sql .= " smoke_detector_install_month = ".($this->smoke_detector_install_month > 0 ? (int)$this->smoke_detector_install_month : 'NULL').",";
        $sql .= " smoke_detector_install_year = ".($this->smoke_detector_install_year > 0 ? (int)$this->smoke_detector_install_year : 'NULL').",";
        $sql .= " smoke_detector_replacement_cycle = ".($this->smoke_detector_replacement_cycle > 0 ? (int)$this->smoke_detector_replacement_cycle : 'NULL').",";
        $sql .= " note_public = ".($this->note_public ? "'".$this->db->escape($this->note_public)."'" : 'NULL').",";
        $sql .= " note_private = ".($this->note_private ? "'".$this->db->escape($this->note_private)."'" : 'NULL').",";
        $sql .= " fk_user_modif = ".$user->id;
        $sql .= " WHERE rowid = ".(int) $this->id;

        dol_syslog(get_class($this)."::update", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if (!$resql) {
            $error++;
            $this->errors[] = "Error ".$this->db->lasterror();
        }

        if (!$error) {
            $this->db->commit();
            return 1;
        } else {
            $this->db->rollback();
            return -1;
        }
    }

    public function delete(User $user, $notrigger = 0)
    {
        $this->db->begin();

        $sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE rowid = ".(int) $this->id;

        dol_syslog(get_class($this)."::delete", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if (!$resql) {
            $this->errors[] = "Error ".$this->db->lasterror();
            $this->db->rollback();
            return -1;
        }

        $this->db->commit();
        return 1;
    }

    public function getNextNumRef()
    {
        global $conf, $db;

        $sql = "SELECT MAX(CAST(SUBSTRING(ref FROM 5) AS SIGNED)) as maxref";
        $sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE ref LIKE 'EQU-%'";
        $sql .= " AND entity = ".$conf->entity;

        $resql = $db->query($sql);
        if ($resql) {
            $obj = $db->fetch_object($resql);
            $max = intval($obj->maxref);
            $nextnum = $max + 1;
            return 'EQU-'.sprintf('%04d', $nextnum);
        }
        return 'EQU-0001';
    }

    public function getNextEquipmentNumber()
    {
        global $conf, $db;

        $sql = "SELECT MAX(CAST(SUBSTRING(equipment_number FROM 2) AS SIGNED)) as maxnum";
        $sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE equipment_number LIKE 'A%'";
        $sql .= " AND entity = ".$conf->entity;

        $resql = $db->query($sql);
        if ($resql) {
            $obj = $db->fetch_object($resql);
            $max = intval($obj->maxnum);
            $nextnum = $max + 1;
            return 'A'.sprintf('%06d', $nextnum);
        }
        return 'A000001';
    }

    /**
     * Return a link to the object card (with optionaly the picto)
     * GEÄNDERT: Verweist jetzt auf equipment_view.php
     */
    public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $maxlen = 24)
    {
        global $conf, $langs;

        $result = '';
        $url = DOL_URL_ROOT.'/custom/equipmentmanager/equipment_view.php?id='.$this->id;

        if ($withpicto) {
            $result .= '<a href="'.$url.'">';
            $result .= img_object(($notooltip ? '' : $langs->trans("ShowEquipment")), 'generic', ($notooltip ? '' : 'class="classfortooltip"'));
            $result .= '</a>';
        }

        $result .= '<a href="'.$url.'">';
        $result .= $this->ref;
        $result .= '</a>';

        return $result;
    }
    
    /**
     * Get equipment list for a third party (static method for use in other modules)
     *
     * @param DoliDB $db Database handler
     * @param int $socid Third party ID
     * @return array Array of Equipment objects
     */
    public static function fetchAllBySoc($db, $socid)
    {
        $equipments = array();
        
        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment";
        $sql .= " WHERE fk_soc = ".(int)$socid;
        $sql .= " AND status = 1";  // Nur aktive Equipments
        $sql .= " ORDER BY equipment_number ASC";
        
        dol_syslog("Equipment::fetchAllBySoc - socid=".$socid, LOG_DEBUG);
        
        $resql = $db->query($sql);
        if ($resql) {
            $num = $db->num_rows($resql);
            dol_syslog("Equipment::fetchAllBySoc - found ".$num." equipments", LOG_DEBUG);
            
            $i = 0;
            while ($i < $num) {
                $obj = $db->fetch_object($resql);
                $equipment = new Equipment($db);
                if ($equipment->fetch($obj->rowid) > 0) {
                    $equipments[] = $equipment;
                }
                $i++;
            }
            $db->free($resql);
        } else {
            dol_syslog("Equipment::fetchAllBySoc - SQL Error: ".$db->lasterror(), LOG_ERR);
        }

        return $equipments;
    }

    /**
     * Get all equipment types from database
     * Returns array with code => label (translation key)
     *
     * @param DoliDB $db Database handler
     * @param bool $activeOnly Only return active types (default true)
     * @return array Array of equipment types (code => label)
     */
    public static function getEquipmentTypes($db, $activeOnly = true)
    {
        global $conf;

        $types = array();

        $sql = "SELECT code, label FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment_types";
        $sql .= " WHERE entity = ".(int)$conf->entity;
        if ($activeOnly) {
            $sql .= " AND active = 1";
        }
        $sql .= " ORDER BY position ASC, code ASC";

        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $types[$obj->code] = $obj->label;
            }
            $db->free($resql);
        }

        // Fallback to hardcoded types if table is empty (backward compatibility)
        if (empty($types)) {
            $types = array(
                'door_swing' => 'DoorSwing',
                'door_sliding' => 'DoorSliding',
                'fire_door' => 'FireDoor',
                'fire_gate' => 'FireGate',
                'door_closer' => 'DoorCloser',
                'hold_open' => 'HoldOpen',
                'rws' => 'RWS',
                'rwa' => 'RWA',
                'gate_swing' => 'GateSwing',
                'gate_sliding' => 'GateSliding',
                'gate_sectional' => 'GateSectional',
                'gate_upandover' => 'GateUpAndOver',
                'other' => 'Other'
            );
        }

        return $types;
    }

    /**
     * Get translated equipment types for display
     *
     * @param DoliDB $db Database handler
     * @param Translate $langs Language object
     * @param bool $activeOnly Only return active types
     * @return array Array of equipment types (code => translated label)
     */
    public static function getEquipmentTypesTranslated($db, $langs, $activeOnly = true)
    {
        $types = self::getEquipmentTypes($db, $activeOnly);
        $translated = array();

        foreach ($types as $code => $label) {
            $trans = $langs->transnoentities($label);
            // If no translation found, use label as-is
            $translated[$code] = ($trans != $label) ? $trans : $label;
        }

        return $translated;
    }

    /**
     * SQL expression: first day of the month in which the maintenance of an equipment is due, seen
     * from a given month. Used by the maintenance overview, the home tile and the PWA, so that they
     * agree at the turn of the year:
     * - due this month or next month: that month, also when next month is in the next year
     *   (in December, January maintenance is due next January, not last January);
     * - in January, December maintenance is last December (overdue);
     * - otherwise the maintenance month of the same year (earlier months: overdue, later: planned).
     * For semi-annual equipment the second month (six months later) counts when it is this or next month.
     *
     * @param string $alias      Alias of the equipment table in the query
     * @param int    $year       Year of the month seen from
     * @param int    $month      Month seen from (1-12)
     * @param bool   $semiAnnual Take the second month of semi-annual equipment into account
     * @return string SQL date expression (NULL without maintenance month)
     */
    public static function sqlDueMonth($alias, $year, $month, $semiAnnual = true)
    {
        $year = (int) $year;
        $month = (int) $month;
        $m = $alias.'.maintenance_month';
        $first = "DATE('".sprintf('%04d-%02d-01', $year, $month)."')";
        $sql = "CASE";
        $sql .= " WHEN MOD(".$m." - ".$month." + 12, 12) <= 1 THEN DATE_ADD(".$first.", INTERVAL MOD(".$m." - ".$month." + 12, 12) MONTH)";
        if ($semiAnnual) {
            $sql .= " WHEN ".$alias.".maintenance_interval = 'semi_annual' AND MOD(".$m." - ".$month." + 18, 12) <= 1";
            $sql .= " THEN DATE_ADD(".$first.", INTERVAL MOD(".$m." - ".$month." + 18, 12) MONTH)";
        }
        if ($month == 1) {
            $sql .= " WHEN ".$m." = 12".($semiAnnual ? " OR (".$alias.".maintenance_interval = 'semi_annual' AND ".$m." = 6)" : "");
            $sql .= " THEN DATE('".sprintf('%04d', $year - 1)."-12-01')";
        }
        $sql .= " ELSE DATE_ADD(DATE('".sprintf('%04d', $year)."-01-01'), INTERVAL ".$m." - 1 MONTH)";
        $sql .= " END";
        return $sql;
    }

    /**
     * SQL condition: the maintenance due in a given month is done, i.e. a closed maintenance order
     * (released in that time) or the last maintenance date set by hand lies between one month before
     * and three months after that month (completed a little early or late). Same rule in the
     * maintenance overview, calendar, map, home tile and PWA.
     *
     * @param string $alias  Alias of the equipment table in the query
     * @param string $dueSql SQL date expression: first day of the month the maintenance is due
     * @return string SQL condition, never NULL
     */
    public static function sqlMaintenanceDone($alias, $dueSql)
    {
        $from = "DATE_SUB(".$dueSql.", INTERVAL 1 MONTH)";
        $to = "DATE_ADD(".$dueSql.", INTERVAL 4 MONTH)";
        $sql = "(EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link ild";
        $sql .= " INNER JOIN ".MAIN_DB_PREFIX."fichinter fid ON ild.fk_intervention = fid.rowid";
        $sql .= " WHERE ild.fk_equipment = ".$alias.".rowid AND ild.link_type = 'maintenance' AND fid.fk_statut = 3";
        $sql .= " AND fid.date_valid >= ".$from." AND fid.date_valid < ".$to.")";
        $sql .= " OR (".$alias.".last_maintenance_date IS NOT NULL AND (".$dueSql.") IS NOT NULL";
        $sql .= " AND ".$alias.".last_maintenance_date >= ".$from." AND ".$alias.".last_maintenance_date < ".$to."))";
        return $sql;
    }

    /**
     * Count equipment with due/overdue maintenance, using the same month-based
     * logic as maintenance_dashboard.php (kept in sync manually - both need the
     * same current/next-month + overdue-lookback rules to stay consistent for users).
     * 'pending' and 'inprogress' mirror the per-row Pending/InProgress badges shown
     * on that page (based on whether an open - fk_statut 0, 1 or 2 - maintenance
     * fichinter is already linked). 'pending_overdue' is the subset of 'pending'
     * that is already past due, meant to be used as a WorkboardResponse's
     * nbtodolate (Dolibarr's native todo+late badge pattern, see
     * ActionsEquipmentManager::addOpenElementsDashboardLine()).
     *
     * @param DoliDB $db Database handler
     * @return array{pending:int,pending_overdue:int,inprogress:int}
     */
    public static function getMaintenanceDueCounts($db)
    {
        $current_month = (int) date('n');
        $current_year = (int) date('Y');
        $next_month = $current_month + 1;
        if ($next_month > 12) {
            $next_month = 1;
        }

        $semi_current = $current_month > 6 ? $current_month - 6 : $current_month + 6;
        $semi_next = $next_month > 6 ? $next_month - 6 : $next_month + 6;
        $overdue_min = max(1, $current_month - 3);

        $sql = "SELECT t.rowid, t.maintenance_month";
        $sql .= ", (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link il";
        $sql .= "   INNER JOIN ".MAIN_DB_PREFIX."fichinter f ON il.fk_intervention = f.rowid";
        $sql .= "   WHERE il.fk_equipment = t.rowid";
        $sql .= "   AND il.link_type = 'maintenance'";
        $sql .= "   AND f.fk_statut IN (0, 1, 2)) as has_open_maintenance";
        $sql .= " FROM ".MAIN_DB_PREFIX."equipmentmanager_equipment as t";
        $sql .= " WHERE t.entity IN (".getEntity('equipmentmanager').")";
        $sql .= " AND t.status = 1";
        $sql .= " AND t.maintenance_month IS NOT NULL";
        $sql .= " AND (";
        $sql .= "   t.maintenance_month = ".$current_month;
        $sql .= "   OR t.maintenance_month = ".$next_month;
        $sql .= "   OR (t.maintenance_month < ".$current_month." AND t.maintenance_month >= ".$overdue_min.")";
        $sql .= "   OR (t.maintenance_interval = 'semi_annual' AND t.maintenance_month = ".$semi_current.")";
        $sql .= "   OR (t.maintenance_interval = 'semi_annual' AND t.maintenance_month = ".$semi_next.")";
        if ($current_month == 1) {
            $sql .= " OR t.maintenance_month = 12";
            $sql .= " OR (t.maintenance_interval = 'semi_annual' AND t.maintenance_month = 6)";
        }
        $sql .= " )";
        $sql .= " AND NOT ".self::sqlMaintenanceDone('t', self::sqlDueMonth('t', $current_year, $current_month));

        $pending = 0;
        $pending_overdue = 0;
        $inprogress = 0;

        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $month = (int) $obj->maintenance_month;
                $is_overdue = ($month != $current_month && $month != $next_month);

                if ($obj->has_open_maintenance > 0) {
                    $inprogress++;
                } else {
                    $pending++;
                    if ($is_overdue) {
                        $pending_overdue++;
                    }
                }
            }
        }

        return array('pending' => $pending, 'pending_overdue' => $pending_overdue, 'inprogress' => $inprogress);
    }

    /**
     * Whether the v6 Objektadresse migration (fk_address: Contact -> Thirdparty,
     * see admin/objectaddress_migrate.php) has been run on this installation.
     * Guards the Objektadresse picker (equipment_edit.php, equipment_bulk_create.php,
     * ajax/get_addresses.php) against querying the equipmentmanager_object_address
     * extrafield column before it exists - which would otherwise be a fatal SQL
     * error if someone installs the v6 files without running the SQL migration
     * first. Cheap check: reads the already-loaded const cache, no extra query.
     *
     * @return bool
     */
    /**
     * Make sure the intervention-address table exists (installs that were updated
     * by replacing the module folder without switching the module off and on).
     *
     * @param DoliDB $db
     * @return void
     */
    public static function ensureInterventionAddressTable($db)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        // Only when missing: CREATE TABLE commits an open transaction of the caller (implicit commit),
        // even with IF NOT EXISTS
        $res = $db->query("SHOW TABLES LIKE '".$db->escape(MAIN_DB_PREFIX."equipmentmanager_intervention_address")."'");
        if ($res && $db->num_rows($res) > 0) {
            return;
        }
        $db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."equipmentmanager_intervention_address ("
            ." fk_intervention integer NOT NULL PRIMARY KEY,"
            ." fk_address integer NOT NULL,"
            ." date_creation datetime NOT NULL,"
            ." fk_user_creat integer,"
            ." tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
            .") ENGINE=innodb");
    }

    /**
     * Objektadresse (societe id) of a service order. Stored on the order since v6.1.8;
     * orders from before that are resolved from their first linked equipment once and
     * the result is stored, so the address stays fixed even if all equipment is removed.
     *
     * @param DoliDB $db
     * @param int $interventionId
     * @return int 0 if the order has no Objektadresse yet
     */
    public static function getInterventionAddressId($db, $interventionId)
    {
        $interventionId = (int) $interventionId;
        if ($interventionId <= 0) {
            return 0;
        }
        self::ensureInterventionAddressTable($db);
        $res = $db->query("SELECT fk_address FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_address WHERE fk_intervention = ".$interventionId);
        if ($res && ($row = $db->fetch_object($res)) && (int) $row->fk_address > 0) {
            return (int) $row->fk_address;
        }
        $sql = "SELECT e.fk_address FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link l";
        $sql .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sql .= " WHERE l.fk_intervention = ".$interventionId." AND e.fk_address > 0";
        $sql .= " ORDER BY l.date_creation ASC, l.rowid ASC LIMIT 1";
        $fk = self::fetchFirstFkAddress($db, $sql);
        if ($fk <= 0) {
            // No equipment yet: the Objektadresse of the order or quote it was made from
            foreach (array('commande', 'propal') as $linkedElement) {
                foreach (self::getLinkedDocumentIds($db, 'fichinter', $interventionId, $linkedElement) as $linkedId) {
                    $addr = self::getObjectAddressForDocument($db, $linkedElement, $linkedId);
                    if ($addr !== null) {
                        $fk = (int) $addr->id;
                        break 2;
                    }
                }
            }
        }
        if ($fk > 0) {
            self::setInterventionAddressId($db, $interventionId, $fk, null);
        }
        return $fk;
    }

    /**
     * Store the Objektadresse of a service order (insert or replace).
     *
     * @param DoliDB $db
     * @param int $interventionId
     * @param int $addressId societe id; 0 removes the address
     * @param User|null $user
     * @return bool
     */
    public static function setInterventionAddressId($db, $interventionId, $addressId, $user = null)
    {
        self::ensureInterventionAddressTable($db);
        $interventionId = (int) $interventionId;
        $addressId = (int) $addressId;
        if ($addressId <= 0) {
            return (bool) $db->query("DELETE FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_address WHERE fk_intervention = ".$interventionId);
        }
        $sql = "INSERT INTO ".MAIN_DB_PREFIX."equipmentmanager_intervention_address (fk_intervention, fk_address, date_creation, fk_user_creat)";
        $sql .= " VALUES (".$interventionId.", ".$addressId.", '".$db->idate(dol_now())."', ".(is_object($user) ? (int) $user->id : "NULL").")";
        $sql .= " ON DUPLICATE KEY UPDATE fk_address = VALUES(fk_address)";
        return (bool) $db->query($sql);
    }

    public static function isObjectAddressMigrated()
    {
        return getDolGlobalString('EQUIPMENTMANAGER_FK_ADDRESS_MIGRATED') !== '';
    }

    /**
     * Resolve the Objektadresse (a Societe flagged equipmentmanager_object_address)
     * for a document:
     * - service order: its own Objektadresse (see getInterventionAddressId())
     * - quote, order, invoice: the "Objektadresse" field on the document (v6.3.2), else
     *   the first linked equipment (by the link table's own creation order) that has
     *   fk_address set; an order without either falls back to its linked quote, an
     *   invoice to its linked service order, order or quote.
     * Single source of truth for this lookup, replacing the module's former "OBJ"
     * external-contact-role mechanism (Dolibarr's native linked-contacts tab),
     * which required updating an object's address in two places whenever it changed.
     *
     * @param DoliDB $db Database handler
     * @param string $element 'fichinter'|'propal'|'commande'|'facture'
     * @param int $objectId Id of the document (fichinter/propal/commande/facture)
     * @return Societe|null
     */
    public static function getObjectAddressForDocument($db, $element, $objectId)
    {
        if (!self::isObjectAddressMigrated()) {
            return null;
        }

        $objectId = (int) $objectId;
        if ($objectId <= 0) {
            return null;
        }

        $fkAddress = 0;

        if ($element === 'fichinter') {
            $fkAddress = self::getInterventionAddressId($db, $objectId);
        } elseif (isset(self::DOC_ADDRESS_TABLES[$element])) {
            $fkAddress = self::getDocumentAddressId($db, $element, $objectId);
            if ($fkAddress <= 0) {
                if ($element !== 'facture') {
                    $fkAddress = self::getLinkedEquipmentAddressId($db, $element, $objectId);
                }
                if ($fkAddress <= 0) {
                    // Nothing on the document itself: take it from the documents it was made from
                    $sources = ($element === 'facture') ? array('fichinter', 'commande', 'propal') : (($element === 'commande') ? array('propal') : array());
                    foreach ($sources as $linkedElement) {
                        foreach (self::getLinkedDocumentIds($db, $element, $objectId, $linkedElement) as $linkedId) {
                            $addr = self::getObjectAddressForDocument($db, $linkedElement, $linkedId);
                            if ($addr !== null) {
                                $fkAddress = (int) $addr->id;
                                break 2;
                            }
                        }
                    }
                }
                if ($fkAddress > 0) {
                    // Store it in the field, so the card shows the address the PDF uses
                    self::setDocumentAddressId($db, $element, $objectId, $fkAddress);
                }
            }
        } else {
            return null;
        }

        if ($fkAddress <= 0) {
            return null;
        }

        require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
        $societe = new Societe($db);
        if ($societe->fetch($fkAddress) > 0) {
            return $societe;
        }
        return null;
    }

    /**
     * Objektadresse of the first equipment linked to a quote or order
     *
     * @param DoliDB $db
     * @param string $element 'propal'|'commande'
     * @param int    $objectId
     * @return int societe id, 0 if none
     */
    public static function getLinkedEquipmentAddressId($db, $element, $objectId)
    {
        if ($element === 'propal') {
            $table = 'equipmentmanager_propal_equipment';
            $fk = 'fk_propal';
        } elseif ($element === 'commande') {
            $table = 'equipmentmanager_commande_equipment';
            $fk = 'fk_commande';
        } else {
            return 0;
        }
        $sql = "SELECT e.fk_address FROM ".MAIN_DB_PREFIX.$table." l";
        $sql .= " INNER JOIN ".MAIN_DB_PREFIX."equipmentmanager_equipment e ON e.rowid = l.fk_equipment";
        $sql .= " WHERE l.".$fk." = ".((int) $objectId);
        $sql .= " AND e.fk_address IS NOT NULL AND e.fk_address > 0";
        $sql .= " ORDER BY l.date_creation ASC LIMIT 1";
        return self::fetchFirstFkAddress($db, $sql);
    }

    /**
     * @param DoliDB $db Database handler
     * @param string $sql Query returning a single row with an fk_address column
     * @return int
     */
    private static function fetchFirstFkAddress($db, $sql)
    {
        $resql = $db->query($sql);
        if ($resql && ($obj = $db->fetch_object($resql))) {
            return (int) $obj->fk_address;
        }
        return 0;
    }

    /** Extrafield on quotes, orders and invoices holding their Objektadresse (societe id) */
    const DOC_ADDRESS_FIELD = 'eqm_object_address';

    /** Elements with the Objektadresse field => their extrafields table */
    const DOC_ADDRESS_TABLES = array('propal' => 'propal_extrafields', 'commande' => 'commande_extrafields', 'facture' => 'facture_extrafields');

    /**
     * Make sure quotes, orders and invoices have the "Objektadresse" field (also for installs
     * that were updated by replacing the module folder without switching the module off and on).
     * It lists the thirdparties flagged as Objektadresse; Dolibarr copies it when a quote
     * becomes an order or an invoice. Its name differs from the flag on the thirdparty
     * (equipmentmanager_object_address), else Dolibarr would copy that flag into new orders
     * and invoices of that thirdparty as an address id.
     * Quotes and orders that already have equipment get the address of that equipment in the
     * field once (EQUIPMENTMANAGER_DOC_ADDRESS_FIELD = 2), so the card shows what the
     * Anlagen tab and the PDF use.
     *
     * @param DoliDB $db
     * @return void
     */
    public static function ensureDocumentAddressFields($db)
    {
        static $checked = false;
        if ($checked || getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD') >= 2 || !self::isObjectAddressMigrated()) {
            return;
        }
        $checked = true;

        require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
        require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
        $ok = true;
        foreach (array_keys(self::DOC_ADDRESS_TABLES) as $elementtype) {
            if (getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
                break;
            }
            $extrafields = new ExtraFields($db);
            $extrafields->fetch_name_optionals_label($elementtype);
            if (!empty($extrafields->attributes[$elementtype]['label'][self::DOC_ADDRESS_FIELD])) {
                continue;
            }
            $res = $extrafields->addExtraField(
                self::DOC_ADDRESS_FIELD,
                'ObjectAddress',
                'sellist',
                900,
                '',
                $elementtype,
                0,
                0,
                '',
                array('options' => array('societe:nom|town:rowid::(extra.equipmentmanager_object_address:=:1)' => null)),
                1,          // also editable on validated documents
                '',
                '-1',       // card; column in the lists, off by default
                'ObjectAddressFieldHelp',
                '',
                '',
                'equipmentmanager@equipmentmanager',
                'isModEnabled("equipmentmanager")',
                0,
                0           // not printed by the templates: pdf_build_address adds it below the customer
            );
            if ($res <= 0) {
                $ok = false;
                dol_syslog(__METHOD__.' '.$elementtype.': '.$extrafields->error, LOG_ERR);
            }
        }
        if (!$ok) {
            return;
        }
        if (!getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
            dolibarr_set_const($db, 'EQUIPMENTMANAGER_DOC_ADDRESS_FIELD', '1', 'chaine', 0, '', 0);
        }
        // Quotes and orders with equipment from before the field: address of that equipment
        foreach (array('propal' => 'fk_propal', 'commande' => 'fk_commande') as $element => $fkcol) {
            $res = $db->query("SELECT DISTINCT ".$fkcol." AS id FROM ".MAIN_DB_PREFIX."equipmentmanager_".$element."_equipment");
            while ($res && ($obj = $db->fetch_object($res))) {
                if (self::getDocumentAddressId($db, $element, (int) $obj->id) > 0) {
                    continue;
                }
                $fkAddress = self::getLinkedEquipmentAddressId($db, $element, (int) $obj->id);
                if ($fkAddress > 0) {
                    self::setDocumentAddressId($db, $element, (int) $obj->id, $fkAddress);
                }
            }
        }
        dolibarr_set_const($db, 'EQUIPMENTMANAGER_DOC_ADDRESS_FIELD', '2', 'chaine', 0, '', 0);
    }

    /**
     * Objektadresse chosen directly on a quote, order or invoice
     *
     * @param DoliDB $db
     * @param string $element 'propal'|'commande'|'facture'
     * @param int    $objectId
     * @return int societe id, 0 if none
     */
    public static function getDocumentAddressId($db, $element, $objectId)
    {
        if (!isset(self::DOC_ADDRESS_TABLES[$element]) || (int) $objectId <= 0) {
            return 0;
        }
        self::ensureDocumentAddressFields($db);
        if (!getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
            return 0;
        }
        $sql = "SELECT ".self::DOC_ADDRESS_FIELD." AS fk_address FROM ".MAIN_DB_PREFIX.self::DOC_ADDRESS_TABLES[$element];
        $sql .= " WHERE fk_object = ".((int) $objectId);
        return self::fetchFirstFkAddress($db, $sql);
    }

    /**
     * Store the Objektadresse of a quote, order or invoice
     *
     * @param DoliDB $db
     * @param string $element 'propal'|'commande'|'facture'
     * @param int    $objectId
     * @param int    $addressId societe id, 0 removes it
     * @return bool
     */
    public static function setDocumentAddressId($db, $element, $objectId, $addressId)
    {
        if (!isset(self::DOC_ADDRESS_TABLES[$element]) || (int) $objectId <= 0) {
            return false;
        }
        self::ensureDocumentAddressFields($db);
        if (!getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
            return false;
        }
        $value = ((int) $addressId > 0) ? (string) ((int) $addressId) : 'NULL';
        $sql = "INSERT INTO ".MAIN_DB_PREFIX.self::DOC_ADDRESS_TABLES[$element]." (fk_object, ".self::DOC_ADDRESS_FIELD.")";
        $sql .= " VALUES (".((int) $objectId).", ".$value.")";
        $sql .= " ON DUPLICATE KEY UPDATE ".self::DOC_ADDRESS_FIELD." = ".$value;
        return (bool) $db->query($sql);
    }

    /**
     * Ids of the documents of one type linked to a document (both directions of element_element)
     *
     * @param DoliDB $db
     * @param string $element    Document type, e.g. 'facture'
     * @param int    $objectId   Document id
     * @param string $linkedType Type of the linked documents, e.g. 'commande'
     * @return int[]
     */
    public static function getLinkedDocumentIds($db, $element, $objectId, $linkedType)
    {
        $ids = array();
        $sql = "SELECT fk_source AS lid FROM ".MAIN_DB_PREFIX."element_element";
        $sql .= " WHERE sourcetype = '".$db->escape($linkedType)."' AND targettype = '".$db->escape($element)."' AND fk_target = ".((int) $objectId);
        $sql .= " UNION ";
        $sql .= "SELECT fk_target AS lid FROM ".MAIN_DB_PREFIX."element_element";
        $sql .= " WHERE targettype = '".$db->escape($linkedType)."' AND sourcetype = '".$db->escape($element)."' AND fk_source = ".((int) $objectId);
        $res = $db->query($sql);
        while ($res && ($row = $db->fetch_object($res))) {
            $ids[] = (int) $row->lid;
        }
        return $ids;
    }

    /**
     * Resolve the effective brand color hex, checking EQUIPMENTMANAGER_PDF_COLOR
     * first (PDF-only override, see admin/setup.php "PDF color") then falling
     * back to the shared EQUIPMENTMANAGER_BRAND_COLOR (used by PWA too), then
     * to the caller-supplied default. Both settings are empty by default, so
     * this changes nothing until an admin picks a color.
     *
     * @param string $fallbackHex Fallback hex color (e.g. '#00003c')
     * @return string Effective hex color, always in '#rrggbb' format
     */
    public static function getPdfColorHex($fallbackHex)
    {
        foreach (array('EQUIPMENTMANAGER_PDF_COLOR', 'EQUIPMENTMANAGER_BRAND_COLOR') as $constName) {
            $hex = getDolGlobalString($constName);
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                return $hex;
            }
        }

        return $fallbackHex;
    }

    /**
     * Get the module's configurable PDF color (see getPdfColorHex()) as an
     * [r,g,b] triplet for use with TCPDF's SetTextColor()/SetFillColor(),
     * falling back to the given default when no color is configured.
     *
     * @param int $fallbackR Fallback red component (0-255)
     * @param int $fallbackG Fallback green component (0-255)
     * @param int $fallbackB Fallback blue component (0-255)
     * @return array{0:int,1:int,2:int} RGB triplet
     */
    public static function getBrandColorRgb($fallbackR, $fallbackG, $fallbackB)
    {
        $hex = self::getPdfColorHex(sprintf('#%02x%02x%02x', $fallbackR, $fallbackG, $fallbackB));

        return array(
            hexdec(substr($hex, 1, 2)),
            hexdec(substr($hex, 3, 2)),
            hexdec(substr($hex, 5, 2)),
        );
    }
}