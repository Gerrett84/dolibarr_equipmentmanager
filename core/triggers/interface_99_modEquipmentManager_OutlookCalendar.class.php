<?php
/**
 * \file       core/triggers/interface_99_modEquipmentManager_OutlookCalendar.class.php
 * \ingroup    equipmentmanager
 * \brief      Queue service orders for the Outlook calendar sync when they or their technicians change.
 *             The sync itself runs at the end of the request (after commit), see EqmOutlookCalendar::queue().
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Trigger class for the Outlook calendar sync
 */
class InterfaceOutlookCalendar extends DolibarrTriggers
{
    /** @var string[] Events that can change date, technicians or content of the Outlook event */
    private static $actions = array(
        'FICHINTER_CREATE', 'FICHINTER_MODIFY', 'FICHINTER_VALIDATE', 'FICHINTER_UNVALIDATE',
        'FICHINTER_CLOSE', 'FICHINTER_REOPEN', 'FICHINTER_CLASSIFY_BILLED', 'FICHINTER_CLASSIFY_DONE',
        'FICHINTER_DELETE', 'FICHINTER_ADD_CONTACT', 'FICHINTER_DELETE_CONTACT',
    );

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
        $this->description = "Equipment Manager: service orders to the Outlook calendars of the technicians";
        $this->version = '1.0';
        $this->picto = 'equipmentmanager@equipmentmanager';
    }

    /**
     * Run trigger
     *
     * @param string       $action Event code
     * @param CommonObject $object Intervention
     * @param User         $user   User doing the action
     * @param Translate    $langs  Translations
     * @param Conf         $conf   Configuration
     * @return int 0 (never blocks the action)
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        if (!in_array($action, self::$actions, true) || empty($object->id)) {
            return 0;
        }
        dol_include_once('/equipmentmanager/class/outlookcalendar.class.php');
        if (class_exists('EqmOutlookCalendar')) {
            EqmOutlookCalendar::queue($this->db, (int) $object->id);
        }
        return 0;
    }
}
