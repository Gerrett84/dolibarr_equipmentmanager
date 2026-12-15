<?php
/* Copyright (C) 2024 Equipment Manager
 * Intervention Detail Class - v1.7
 * Equipment-spezifische Berichtstexte mit mehreren Einträgen
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

class InterventionDetail extends CommonObject
{
    public $element = 'interventiondetail';
    public $table_element = 'equipmentmanager_intervention_detail';
    public $picto = 'generic';

    public $fk_intervention;
    public $fk_equipment;
    public $entry_number;
    public $report_text;
    public $work_done;
    public $issues_found;
    public $recommendations;
    public $notes;
    public $work_date;
    public $work_start_time;
    public $work_end_time;
    public $work_duration;
    public $photo;
    // Commissioning and acceptance fields (v4.5)
    public $commissioning_done;
    public $commissioning_date;
    public $commissioning_note;
    public $acceptance_done;
    public $acceptance_date;
    public $acceptance_defect_free;
    public $acceptance_note;
    // Completion notice instead of an on-site acceptance (v6.3): nobody on site may accept
    public $completion_notice;
    public $instruction_done;
    public $testbook_handed;
    public $date_creation;
    public $fk_user_creat;
    public $fk_user_modif;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Add columns introduced after the module was activated (no module restart needed).
     * Must run outside a transaction: ALTER TABLE commits implicitly.
     *
     * @param DoliDB $db Database handler
     * @return void
     */
    public static function ensureSchema($db)
    {
        static $checked = false;
        if ($checked || getDolGlobalInt('EQUIPMENTMANAGER_DB_COMPLETION_NOTICE')) {
            return;
        }
        $checked = true;

        $table = MAIN_DB_PREFIX.'equipmentmanager_intervention_detail';
        $sqlCheck = "SHOW COLUMNS FROM ".$table." LIKE 'completion_notice'";
        $res = $db->query($sqlCheck);
        if ($res && $db->num_rows($res) == 0) {
            $db->query("ALTER TABLE ".$table." ADD COLUMN completion_notice TINYINT(1) NOT NULL DEFAULT 0 AFTER acceptance_note");
            $res = $db->query($sqlCheck);
        }
        if ($res && $db->num_rows($res) > 0) {
            require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
            dolibarr_set_const($db, 'EQUIPMENTMANAGER_DB_COMPLETION_NOTICE', '1', 'chaine', 0, '', 0);
        }
    }

    /**
     * Create intervention detail
     */
    public function create(User $user, $notrigger = 0)
    {
        $error = 0;
        $now = dol_now();

        // Get next entry number if not set
        if (empty($this->entry_number)) {
            $this->entry_number = $this->getNextEntryNumber($this->fk_intervention, $this->fk_equipment);
        }

        self::ensureSchema($this->db);

        $this->db->begin();

        $sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
        $sql .= "fk_intervention,";
        $sql .= "fk_equipment,";
        $sql .= "entry_number,";
        $sql .= "report_text,";
        $sql .= "work_done,";
        $sql .= "issues_found,";
        $sql .= "recommendations,";
        $sql .= "notes,";
        $sql .= "work_date,";
        $sql .= "work_start_time,";
        $sql .= "work_end_time,";
        $sql .= "work_duration,";
        $sql .= "photo,";
        $sql .= "commissioning_done,";
        $sql .= "commissioning_date,";
        $sql .= "commissioning_note,";
        $sql .= "acceptance_done,";
        $sql .= "acceptance_date,";
        $sql .= "acceptance_defect_free,";
        $sql .= "acceptance_note,";
        $sql .= "completion_notice,";
        $sql .= "instruction_done,";
        $sql .= "testbook_handed,";
        $sql .= "date_creation,";
        $sql .= "fk_user_creat";
        $sql .= ") VALUES (";
        $sql .= (int)$this->fk_intervention.",";
        $sql .= ($this->fk_equipment > 0 ? (int)$this->fk_equipment : "NULL").",";  // Allow NULL
        $sql .= (int)$this->entry_number.",";
        $sql .= ($this->report_text ? "'".$this->db->escape($this->report_text)."'" : "NULL").",";
        $sql .= ($this->work_done ? "'".$this->db->escape($this->work_done)."'" : "NULL").",";
        $sql .= ($this->issues_found ? "'".$this->db->escape($this->issues_found)."'" : "NULL").",";
        $sql .= ($this->recommendations ? "'".$this->db->escape($this->recommendations)."'" : "NULL").",";
        $sql .= ($this->notes ? "'".$this->db->escape($this->notes)."'" : "NULL").",";
        $sql .= ($this->work_date ? "'".$this->db->idate($this->work_date)."'" : "NULL").",";
        $sql .= ($this->work_start_time ? "'".$this->db->escape($this->work_start_time)."'" : "NULL").",";
        $sql .= ($this->work_end_time ? "'".$this->db->escape($this->work_end_time)."'" : "NULL").",";
        $sql .= ($this->work_duration ? (int)$this->work_duration : "0").",";
        $sql .= ($this->photo ? "'".$this->db->escape($this->photo)."'" : "NULL").",";
        $sql .= (int)$this->commissioning_done.",";
        $sql .= ($this->commissioning_date ? "'".$this->db->idate($this->commissioning_date)."'" : "NULL").",";
        $sql .= ($this->commissioning_note ? "'".$this->db->escape($this->commissioning_note)."'" : "NULL").",";
        $sql .= (int)$this->acceptance_done.",";
        $sql .= ($this->acceptance_date ? "'".$this->db->idate($this->acceptance_date)."'" : "NULL").",";
        $sql .= (int)$this->acceptance_defect_free.",";
        $sql .= ($this->acceptance_note ? "'".$this->db->escape($this->acceptance_note)."'" : "NULL").",";
        $sql .= (int)$this->completion_notice.",";
        $sql .= (int)$this->instruction_done.",";
        $sql .= (int)$this->testbook_handed.",";
        $sql .= "'".$this->db->idate($now)."',";
        $sql .= (int)$user->id;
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

    /**
     * Get next entry number for intervention + equipment
     * @param int $fk_intervention Intervention ID
     * @param int|null $fk_equipment Equipment ID (NULL for general entries)
     */
    public function getNextEntryNumber($fk_intervention, $fk_equipment = null)
    {
        $sql = "SELECT MAX(entry_number) as max_entry FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE fk_intervention = ".(int)$fk_intervention;
        if ($fk_equipment > 0) {
            $sql .= " AND fk_equipment = ".(int)$fk_equipment;
        } else {
            $sql .= " AND fk_equipment IS NULL";
        }

        $resql = $this->db->query($sql);
        if ($resql) {
            $obj = $this->db->fetch_object($resql);
            return ($obj->max_entry ? $obj->max_entry + 1 : 1);
        }
        return 1;
    }

    /**
     * Load detail by intervention + equipment + entry_number
     * If entry_number is 0 or not provided, loads the first entry
     */
    public function fetchByInterventionEquipment($fk_intervention, $fk_equipment, $entry_number = 0)
    {
        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE fk_intervention = ".(int)$fk_intervention;
        $sql .= " AND fk_equipment = ".(int)$fk_equipment;
        if ($entry_number > 0) {
            $sql .= " AND entry_number = ".(int)$entry_number;
        }
        $sql .= " ORDER BY entry_number ASC";
        $sql .= " LIMIT 1";

        dol_syslog(get_class($this)."::fetchByInterventionEquipment", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if ($resql) {
            if ($this->db->num_rows($resql)) {
                $obj = $this->db->fetch_object($resql);
                $this->setVarsFromFetchObj($obj);
                return 1;
            }
            return 0;
        } else {
            $this->errors[] = 'Error '.$this->db->lasterror();
            return -1;
        }
    }

    /**
     * Load detail by rowid
     */
    public function fetch($id)
    {
        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE rowid = ".(int)$id;

        dol_syslog(get_class($this)."::fetch", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if ($resql) {
            if ($this->db->num_rows($resql)) {
                $obj = $this->db->fetch_object($resql);
                $this->setVarsFromFetchObj($obj);
                return 1;
            }
            return 0;
        } else {
            $this->errors[] = 'Error '.$this->db->lasterror();
            return -1;
        }
    }

    /**
     * Set object properties from database row
     */
    public function setVarsFromFetchObj(&$obj)
    {
        $this->id = $obj->rowid;
        $this->fk_intervention = $obj->fk_intervention;
        $this->fk_equipment = $obj->fk_equipment;
        $this->entry_number = $obj->entry_number;
        $this->report_text = $obj->report_text;
        $this->work_done = $obj->work_done;
        $this->issues_found = $obj->issues_found;
        $this->recommendations = $obj->recommendations;
        $this->notes = $obj->notes;
        $this->work_date = $this->db->jdate($obj->work_date);
        $this->work_start_time = $obj->work_start_time ?? null;
        $this->work_end_time = $obj->work_end_time ?? null;
        $this->work_duration = $obj->work_duration;
        $this->photo = $obj->photo ?? null;
        // Commissioning and acceptance fields (v4.5)
        $this->commissioning_done = $obj->commissioning_done ?? 0;
        $this->commissioning_date = isset($obj->commissioning_date) ? $this->db->jdate($obj->commissioning_date) : null;
        $this->commissioning_note = $obj->commissioning_note ?? null;
        $this->acceptance_done = $obj->acceptance_done ?? 0;
        $this->acceptance_date = isset($obj->acceptance_date) ? $this->db->jdate($obj->acceptance_date) : null;
        $this->acceptance_defect_free = $obj->acceptance_defect_free ?? 1;
        $this->acceptance_note = $obj->acceptance_note ?? null;
        $this->completion_notice = $obj->completion_notice ?? 0;
        $this->instruction_done = $obj->instruction_done ?? 0;
        $this->testbook_handed = $obj->testbook_handed ?? 0;
        $this->date_creation = $this->db->jdate($obj->date_creation);
        $this->fk_user_creat = $obj->fk_user_creat;
        $this->fk_user_modif = $obj->fk_user_modif;
    }

    /**
     * Fetch all entries for intervention + equipment
     * @param int $fk_intervention Intervention ID
     * @param int|null $fk_equipment Equipment ID (NULL for general entries without equipment)
     * @return array Array of InterventionDetail objects
     */
    public function fetchAllByInterventionEquipment($fk_intervention, $fk_equipment = null)
    {
        $entries = array();

        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE fk_intervention = ".(int)$fk_intervention;
        if ($fk_equipment > 0) {
            $sql .= " AND fk_equipment = ".(int)$fk_equipment;
        } else {
            $sql .= " AND fk_equipment IS NULL";
        }
        $sql .= " ORDER BY entry_number DESC"; // Newest first

        dol_syslog(get_class($this)."::fetchAllByInterventionEquipment", LOG_DEBUG);
        $resql = $this->db->query($sql);

        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $entry = new InterventionDetail($this->db);
                $entry->setVarsFromFetchObj($obj);
                $entries[] = $entry;
            }
            $this->db->free($resql);
        }

        return $entries;
    }

    /**
     * Fetch all general entries for intervention (without equipment)
     * @param int $fk_intervention Intervention ID
     * @return array Array of InterventionDetail objects
     */
    public function fetchAllGeneralEntries($fk_intervention)
    {
        return $this->fetchAllByInterventionEquipment($fk_intervention, null);
    }

    /**
     * Get total duration of all entries for intervention + equipment
     * @param int $fk_intervention Intervention ID
     * @param int|null $fk_equipment Equipment ID (NULL for general entries)
     */
    public function getTotalDuration($fk_intervention, $fk_equipment = null)
    {
        $sql = "SELECT SUM(work_duration) as total FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE fk_intervention = ".(int)$fk_intervention;
        if ($fk_equipment > 0) {
            $sql .= " AND fk_equipment = ".(int)$fk_equipment;
        } else {
            $sql .= " AND fk_equipment IS NULL";
        }

        $resql = $this->db->query($sql);
        if ($resql) {
            $obj = $this->db->fetch_object($resql);
            return (int)$obj->total;
        }
        return 0;
    }

    /**
     * Update intervention detail
     */
    public function update(User $user, $notrigger = 0)
    {
        $error = 0;

        self::ensureSchema($this->db);

        $this->db->begin();

        $sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
        $sql .= " report_text = ".($this->report_text ? "'".$this->db->escape($this->report_text)."'" : "NULL").",";
        $sql .= " work_done = ".($this->work_done ? "'".$this->db->escape($this->work_done)."'" : "NULL").",";
        $sql .= " issues_found = ".($this->issues_found ? "'".$this->db->escape($this->issues_found)."'" : "NULL").",";
        $sql .= " recommendations = ".($this->recommendations ? "'".$this->db->escape($this->recommendations)."'" : "NULL").",";
        $sql .= " notes = ".($this->notes ? "'".$this->db->escape($this->notes)."'" : "NULL").",";
        $sql .= " work_date = ".($this->work_date ? "'".$this->db->idate($this->work_date)."'" : "NULL").",";
        $sql .= " work_start_time = ".($this->work_start_time ? "'".$this->db->escape($this->work_start_time)."'" : "NULL").",";
        $sql .= " work_end_time = ".($this->work_end_time ? "'".$this->db->escape($this->work_end_time)."'" : "NULL").",";
        $sql .= " work_duration = ".($this->work_duration ? (int)$this->work_duration : "0").",";
        $sql .= " photo = ".($this->photo ? "'".$this->db->escape($this->photo)."'" : "NULL").",";
        $sql .= " commissioning_done = ".(int)$this->commissioning_done.",";
        $sql .= " commissioning_date = ".($this->commissioning_date ? "'".$this->db->idate($this->commissioning_date)."'" : "NULL").",";
        $sql .= " commissioning_note = ".($this->commissioning_note ? "'".$this->db->escape($this->commissioning_note)."'" : "NULL").",";
        $sql .= " acceptance_done = ".(int)$this->acceptance_done.",";
        $sql .= " acceptance_date = ".($this->acceptance_date ? "'".$this->db->idate($this->acceptance_date)."'" : "NULL").",";
        $sql .= " acceptance_defect_free = ".(int)$this->acceptance_defect_free.",";
        $sql .= " acceptance_note = ".($this->acceptance_note ? "'".$this->db->escape($this->acceptance_note)."'" : "NULL").",";
        $sql .= " completion_notice = ".(int)$this->completion_notice.",";
        $sql .= " instruction_done = ".(int)$this->instruction_done.",";
        $sql .= " testbook_handed = ".(int)$this->testbook_handed.",";
        $sql .= " fk_user_modif = ".(int)$user->id;
        $sql .= " WHERE rowid = ".(int)$this->id;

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

    /**
     * Create or update (upsert) - for backwards compatibility
     * Updates if id is set, creates new entry otherwise
     */
    public function createOrUpdate(User $user)
    {
        if (!empty($this->id)) {
            return $this->update($user);
        } else {
            return $this->create($user);
        }
    }

    /**
     * Delete intervention detail
     */
    public function delete(User $user, $notrigger = 0)
    {
        $this->db->begin();

        $sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE rowid = ".(int)$this->id;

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
}
