<?php
/* Copyright (C) 2024 Equipment Manager
 * Hook class for Equipment Manager module
 * Adds PWA link to Dolibarr top bar
 */

/**
 * Class ActionsEquipmentManager
 */
class ActionsEquipmentManager
{
    /**
     * @var DoliDB Database handler.
     */
    public $db;

    /**
     * @var string Error code (or message)
     */
    public $error = '';

    /**
     * @var array Errors
     */
    public $errors = array();

    /**
     * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
     */
    public $results = array();

    /**
     * @var string String displayed by executeHook() immediately after return
     */
    public $resprints;

    /**
     * @var string Leistungsdatum calculated in beforePDFCreation, consumed in pdf_getLinkedObjects
     */
    public $leistungsdatum = '';

    /**
     * @var string|null INVOICE_POINTOFTAX_DATE value while it is switched off for a PDF
     */
    private $pointoftaxOption = null;

    /** @var string|null public note of the document before the §13b sentence was added */
    private $notePublicBackup = null;

    /** @var CommonObject|null document that note belongs to */
    private $notePublicObject = null;

    /** VAT code (Dolibarr VAT dictionary) of the 0 % rate for reverse charge according to § 13b UStG */
    const VAT_CODE_13B = '13B';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
        // Installs updated by replacing the module folder: add the "Objektadresse" field
        // of quotes, orders and invoices once (no query after that, see the constant)
        if (!getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
            dol_include_once('/equipmentmanager/class/equipment.class.php');
            if (class_exists('Equipment')) {
                Equipment::ensureDocumentAddressFields($db);
            }
        }
    }

    /**
     * Overloading the getFormMail function
     * Automatically attach signed PDF and checklist PDF when sending email from intervention
     *
     * @param array $parameters Parameters
     * @param FormMail $object FormMail object
     * @param string $action Action triggered
     * @param HookManager $hookmanager Hook manager propagated to allow calling another hook
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function getFormMail($parameters, &$object, &$action, $hookmanager)
    {
        global $conf;

        // Only process for fichinter (intervention) emails
        if (empty($object->param['id'])) {
            return 0;
        }

        // Check if we're in fichinter context
        $returnurl = isset($object->param['returnurl']) ? $object->param['returnurl'] : '';
        if (strpos($returnurl, 'fichinter') === false) {
            return 0;
        }

        $fichinterId = (int)$object->param['id'];
        $ref = '';

        // Get intervention ref
        $sql = "SELECT ref, signed_status FROM ".MAIN_DB_PREFIX."fichinter WHERE rowid = ".$fichinterId;
        $resql = $this->db->query($sql);
        if ($resql && $this->db->num_rows($resql) > 0) {
            $row = $this->db->fetch_object($resql);
            $ref = $row->ref;
            $signedStatus = $row->signed_status;
        } else {
            return 0;
        }

        // Only auto-attach if intervention is signed (signed_status = 3)
        if ($signedStatus != 3) {
            return 0;
        }

        $objectref = dol_sanitizeFileName($ref);
        $dir = $conf->ficheinter->dir_output.'/'.$objectref;

        if (!is_dir($dir)) {
            return 0;
        }

        $filesToAttach = array();

        // Add signed PDF if exists
        $signedPdf = $dir.'/'.$objectref.'_signed.pdf';
        if (file_exists($signedPdf)) {
            $filesToAttach[] = $signedPdf;
        }

        // Add combined checklists PDF if exists
        $checklistsPdf = $dir.'/Checklisten_'.$objectref.'.pdf';
        if (file_exists($checklistsPdf)) {
            $filesToAttach[] = $checklistsPdf;
        }

        // Add Abnahmeprotokoll PDF if exists
        $abnahmeprotokoll = $dir.'/Abnahmeprotokoll_'.$objectref.'.pdf';
        if (file_exists($abnahmeprotokoll)) {
            $filesToAttach[] = $abnahmeprotokoll;
        }

        // Add Fertigstellungsmitteilung PDF if exists (completion notice, no on-site acceptance)
        $completionNotice = $dir.'/Fertigstellungsmitteilung_'.$objectref.'.pdf';
        if (file_exists($completionNotice)) {
            $filesToAttach[] = $completionNotice;
        }

        // Merge with existing fileinit (keep intervention PDF if already there)
        if (!empty($object->param['fileinit']) && is_array($object->param['fileinit'])) {
            foreach ($object->param['fileinit'] as $existingFile) {
                if (!empty($existingFile) && !in_array($existingFile, $filesToAttach)) {
                    // Put the original intervention PDF first
                    array_unshift($filesToAttach, $existingFile);
                }
            }
        }

        // Update fileinit with our files
        if (!empty($filesToAttach)) {
            $object->param['fileinit'] = $filesToAttach;
        }

        return 0;
    }

    /**
     * Overloading the printTopRightMenu function
     * Adds PWA icon to the top right menu
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object to modify
     * @param string $action Action triggered
     * @param HookManager $hookmanager Hook manager propagated to allow calling another hook
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function printTopRightMenu($parameters, &$object, &$action, $hookmanager)
    {
        global $conf, $user, $langs;

        // Only show for logged in users with intervention access
        if (empty($user->id)) {
            return 0;
        }

        // Check module is enabled
        if (empty($conf->ficheinter->enabled) && empty($conf->intervention->enabled)) {
            return 0;
        }

        $langs->load("equipmentmanager@equipmentmanager");

        // Build the PWA link
        $pwaUrl = dol_buildpath('/equipmentmanager/pwa/', 1);

        // Add the icon to the top right menu
        $this->resprints = '
        <div class="login_block_elem login_block_elem_pwa" style="padding: 0 8px;">
            <a href="' . $pwaUrl . '" target="_blank" title="' . $langs->trans("ServiceReportPWA") . '" class="atoploginpwa">
                <span class="fa fa-mobile fa-fw" style="font-size: 1.4em;"></span>
            </a>
        </div>';

        return 0;
    }

    /**
     * Hook for pdf_build_address - replaces entire address to include Objektadresse
     * Returns 1 to completely replace the address (not just prepend)
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object (Propal, Commande, etc.)
     * @param string $action Action triggered
     * @param HookManager $hookmanager Hook manager
     * @return int 0 = nothing done, 1 = replace address completely
     */
    public function pdf_build_address($parameters, &$object, &$action, $hookmanager)
    {
        global $langs, $conf;

        // Only process for 'target' mode (customer/recipient address)
        if (empty($parameters['mode']) || $parameters['mode'] != 'target') {
            return 0;
        }

        // Check if object is a Propal, Commande or Facture
        $className = is_object($object) ? get_class($object) : '';
        if (!in_array($className, array('Propal', 'Commande', 'Facture'))) {
            return 0;
        }

        // Get the Objektadresse of the document (field, linked equipment or source document)
        dol_include_once('/equipmentmanager/class/equipment.class.php');
        $addrCompany = Equipment::getObjectAddressForDocument($this->db, $object->element, $object->id);

        // If no Objektadresse found, let normal address building happen
        if ($addrCompany === null) {
            return 0;
        }

        // The customer address exactly as Dolibarr builds it (VAT number, country, details as set
        // up); without the object, so this hook leaves that call alone
        require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
        $outputlangs = $parameters['outputlangs'];
        $stringaddress = pdf_build_address($outputlangs, $parameters['sourcecompany'], $parameters['targetcompany'], $parameters['targetcontact'], $parameters['usecontact'], $parameters['mode']);
        $stringaddress = is_string($stringaddress) ? rtrim($stringaddress)."\n" : '';

        // Now append Objektadresse
        $outputlangs->load("equipmentmanager@equipmentmanager");

        dol_include_once('/equipmentmanager/class/pdf_blacktext.class.php');
        $stringaddress .= "\n".EqmPdfBlackText::addressHeading($outputlangs, 'ObjectAddress')."\n";

        // Name
        if ($addrCompany->name) {
            $stringaddress .= $addrCompany->name."\n";
        }

        // Address
        if ($addrCompany->address) {
            $stringaddress .= $addrCompany->address."\n";
        }

        // ZIP + City
        $cityLine = '';
        if ($addrCompany->zip) {
            $cityLine .= $addrCompany->zip;
        }
        if ($addrCompany->town) {
            $cityLine .= ($cityLine ? ' ' : '').$addrCompany->town;
        }
        if ($cityLine) {
            $stringaddress .= $cityLine;
        }

        // Set the complete address as hook output
        $this->resprints = $stringaddress;

        // Return 1 to completely replace the address (skip normal building)
        return 1;
    }

    /**
     * Hook defineColumnField — German column order on invoice, proposal and order PDFs (sponge, cyan, eratosthene):
     * Pos | Description | Qty | Unit | Unit price | Discount | VAT | Total.
     * Only the ranks change; Dolibarr still decides which columns are shown.
     */
    public function defineColumnField($parameters, &$object, &$action, $hookmanager)
    {
        $doc = $parameters['object'] ?? null;
        if (!is_object($doc) || !in_array($doc->element ?? '', array('facture', 'propal', 'commande'), true)
            || empty($object->cols) || !is_array($object->cols)) {
            return 0;
        }
        $ranks = array(
            'position' => 0, 'desc' => 10, 'photo' => 20, 'qty' => 30, 'unit' => 40, 'progress' => 45,
            'subprice' => 50, 'discount' => 60, 'vat' => 70, 'totalexcltax' => 80, 'totalincltax' => 90,
        );
        foreach ($ranks as $key => $rank) {
            if (isset($object->cols[$key])) {
                $object->cols[$key]['rank'] = $rank;
            }
        }
        // Position column (PDF_ADD_POSITION): "Pos." instead of "#"
        if (isset($object->cols['position']) && empty($object->cols['position']['title']['label'])) {
            $object->cols['position']['title']['label'] = 'Pos.';
        }
        return 0;
    }

    /**
     * Hook beforePDFCreation — adds the §13b sentence to offers, orders and invoices
     * and determines the Leistungsdatum of an invoice. A date entered on the invoice (date_pointoftax, needs INVOICE_POINTOFTAX_DATE)
     * wins; without it the work dates of the linked interventions are used.
     * Stores the result in $this->leistungsdatum to be consumed by pdf_getLinkedObjects.
     * No extrafield or DB write.
     */
    public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        // Never carry the value over to the next document (mass generation)
        $this->leistungsdatum = '';

        $this->addReverseChargeNote($parameters, $object);

        if (get_class($object) !== 'Facture') {
            return 0;
        }

        // The core template prints its own "Leistungsdatum" line, even without a date.
        // Switch it off while this PDF is built (restored in afterPDFCreation), so
        // there is exactly one line, coming from pdf_getLinkedObjects.
        if (getDolGlobalString('INVOICE_POINTOFTAX_DATE')) {
            global $conf;
            $this->pointoftaxOption = $conf->global->INVOICE_POINTOFTAX_DATE;
            $conf->global->INVOICE_POINTOFTAX_DATE = '';
        }

        if (!empty($object->date_pointoftax)) {
            global $langs;
            $this->leistungsdatum = dol_print_date($object->date_pointoftax, 'day', 'tzserver', $langs);
            return 0;
        }

        // Find linked fichinter(s) — link can be in either direction
        $fichinterIds = array();
        $sql = "SELECT fk_source AS fid FROM ".MAIN_DB_PREFIX."element_element"
             . " WHERE sourcetype = 'fichinter' AND targettype = 'facture' AND fk_target = ".(int)$object->id;
        $sql .= " UNION ";
        $sql .= "SELECT fk_target AS fid FROM ".MAIN_DB_PREFIX."element_element"
             . " WHERE targettype = 'fichinter' AND sourcetype = 'facture' AND fk_source = ".(int)$object->id;

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $fichinterIds[] = (int)$obj->fid;
            }
        }

        if (empty($fichinterIds)) {
            return 0;
        }

        // Get MIN/MAX work_date from intervention details
        $ids = implode(',', $fichinterIds);
        $sqlDates = "SELECT MIN(work_date) AS min_date, MAX(work_date) AS max_date"
                  . " FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_detail"
                  . " WHERE fk_intervention IN (".$ids.")"
                  . " AND work_date IS NOT NULL";

        $resDates = $this->db->query($sqlDates);
        if (!$resDates) {
            return 0;
        }
        $obj = $this->db->fetch_object($resDates);
        if (!$obj || empty($obj->min_date)) {
            return 0;
        }

        require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
        $langs->load('main');
        $minDate = dol_stringtotime($obj->min_date);
        $maxDate = dol_stringtotime($obj->max_date);

        if ($minDate === $maxDate) {
            $this->leistungsdatum = dol_print_date($minDate, 'day', 'tzserver', $langs);
        } else {
            $this->leistungsdatum = dol_print_date($minDate, 'day', 'tzserver', $langs)
                                  . ' - '
                                  . dol_print_date($maxDate, 'day', 'tzserver', $langs);
        }

        return 0;
    }

    /**
     * Hook afterPDFCreation — switches the core option back on, the invoice card
     * rendered after the generation still needs its input field.
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int 0
     */
    public function afterPDFCreation($parameters, &$object, &$action, $hookmanager)
    {
        global $conf;

        $this->restoreNotePublic();

        if ($this->pointoftaxOption !== null) {
            $conf->global->INVOICE_POINTOFTAX_DATE = $this->pointoftaxOption;
            $this->pointoftaxOption = null;
        }

        return 0;
    }

    /**
     * A line with the VAT code 13B needs the sentence required by § 14a (5) UStG.
     * The core templates print no such sentence for domestic reverse charge, so it
     * is added to the public note for the duration of the PDF build only (restored
     * in afterPDFCreation, nothing is written to the database).
     *
     * @param array $parameters Parameters ('outputlangs')
     * @param CommonObject $object Proposal, order or invoice
     * @return void
     */
    private function addReverseChargeNote($parameters, $object)
    {
        global $langs;

        $this->restoreNotePublic(); // left over if a previous PDF build failed

        if (!in_array(get_class($object), array('Propal', 'Commande', 'Facture')) || empty($object->lines)) {
            return;
        }

        foreach ($object->lines as $line) {
            if (isset($line->vat_src_code) && $line->vat_src_code === self::VAT_CODE_13B) {
                $outputlangs = empty($parameters['outputlangs']) ? $langs : $parameters['outputlangs'];
                $outputlangs->load('equipmentmanager@equipmentmanager');
                $this->notePublicObject = $object;
                $this->notePublicBackup = (string) $object->note_public;
                $object->note_public = dol_concatdesc($this->notePublicBackup, $outputlangs->transnoentities('ReverseCharge13bMention'));
                return;
            }
        }
    }

    /**
     * Puts the public note back. The object handed to afterPDFCreation is the PDF
     * template, not the document, so the document is remembered in beforePDFCreation.
     *
     * @return void
     */
    private function restoreNotePublic()
    {
        if ($this->notePublicObject !== null) {
            $this->notePublicObject->note_public = $this->notePublicBackup;
            $this->notePublicObject = null;
            $this->notePublicBackup = null;
        }
    }

    /**
     * Hook pdf_getLinkedObjects — adds the Leistungsdatum as one more line of the
     * invoice header's linked-objects block. Dolibarr positions and prints that block
     * itself (right-aligned, below the last linked object), so the line can never
     * overlap the other header lines. Value comes from $this->leistungsdatum set by
     * beforePDFCreation.
     *
     * @param array $parameters Parameters ('linkedobjects', 'outputlangs')
     * @param CommonObject $object Invoice
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int 0 (results are merged into the linked objects list)
     */
    public function pdf_getLinkedObjects($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        if (empty($this->leistungsdatum) || !is_object($object) || get_class($object) !== 'Facture') {
            return 0;
        }

        $langs->load('equipmentmanager@equipmentmanager');
        $outputlangs = isset($parameters['outputlangs']) ? $parameters['outputlangs'] : $langs;
        if (is_object($outputlangs) && method_exists($outputlangs, 'load')) {
            $outputlangs->load('equipmentmanager@equipmentmanager');
        }

        $this->results = array(
            'eqm_leistungsdatum' => array(
                'ref_title'  => $outputlangs->transnoentities('Leistungsdatum'),
                'ref_value'  => $this->leistungsdatum,
                'date_title' => '',
                'date_value' => ''
            )
        );

        return 0;
    }

    /**
     * Register a home dashboard group for equipment maintenance, so our
     * workboard line (see addOpenElementsDashboardLine) gets its own tile
     * instead of being silently ignored (Dolibarr only renders lines whose
     * key is listed in some group's 'stats' array).
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function addOpenElementsDashboardGroup($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        if (!isModEnabled('equipmentmanager')) {
            return 0;
        }

        $langs->load("equipmentmanager@equipmentmanager");

        $this->results['equipmentmanager'] = array(
            'groupName' => $langs->transnoentitiesnoconv('MaintenanceDashboard'),
            'stats' => array(
                'equipmentmanager_maintenance_pending',
                'equipmentmanager_maintenance_inprogress',
            ),
        );

        if ($this->isModEnabledFicheinter()) {
            $this->results['equipmentmanager_montage'] = array(
                'groupName' => $langs->transnoentitiesnoconv('MontageWork'),
                'stats' => array(
                    'equipmentmanager_montage_open',
                    'equipmentmanager_montage_validated',
                ),
            );
        }

        if ($this->isModEnabledFicheinter()) {
            $this->results['equipmentmanager_serviceorders'] = array(
                'groupName' => $langs->transnoentitiesnoconv('ServiceOrders'),
                'stats' => array(
                    'equipmentmanager_so_open',
                    'equipmentmanager_so_validated',
                ),
            );
        }

        return 0;
    }

    /**
     * Small wrapper so both dashboard hook methods share the same "is
     * Interventions module enabled" check without repeating isModEnabled('ficheinter').
     *
     * @return bool
     */
    private function isModEnabledFicheinter()
    {
        return isModEnabled('ficheinter') || isModEnabled('intervention');
    }

    /**
     * Add home dashboard tiles showing due equipment maintenance, split into
     * Pending / InProgress, both linking to maintenance_dashboard.php. Pending
     * uses Dolibarr's native todo+late badge pattern (like Invoices, Contracts,
     * etc.): nbtodo = pending count, nbtodolate = the overdue subset of it,
     * shown as a separate orange badge right next to the white one - so there
     * is no standalone "Overdue" line anymore. Counts reuse
     * Equipment::getMaintenanceDueCounts() so the tile and the page it links
     * to always agree.
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function addOpenElementsDashboardLine($parameters, &$object, &$action, $hookmanager)
    {
        global $langs, $user;

        if (!isModEnabled('equipmentmanager') || !$user->hasRight('equipmentmanager', 'equipment', 'read')) {
            return 0;
        }

        $langs->load("equipmentmanager@equipmentmanager");

        dol_include_once('/equipmentmanager/class/equipment.class.php');
        $counts = Equipment::getMaintenanceDueCounts($this->db);

        $url = dol_buildpath('/equipmentmanager/maintenance_dashboard.php', 1);

        $lines = array(
            'equipmentmanager_maintenance_pending' => array('Pending', $counts['pending'], $counts['pending_overdue']),
            'equipmentmanager_maintenance_inprogress' => array('InProgress', $counts['inprogress'], 0),
        );

        foreach ($lines as $key => $line) {
            list($labelKey, $nb, $nblate) = $line;

            $response = new WorkboardResponse();
            $response->warning_delay = 0;
            $response->label = $langs->transnoentitiesnoconv($labelKey);
            $response->labelShort = $langs->transnoentitiesnoconv($labelKey);
            $response->url = $url;
            $response->url_late = $url;
            $response->img = img_object('', 'equipmentmanager');
            $response->nbtodo = $nb;
            $response->nbtodolate = $nblate;

            $this->results[$key] = $response;
        }

        if ($this->isModEnabledFicheinter() && $user->hasRight('ficheinter', 'lire')) {
            $this->addServiceOrderDashboardLines($langs);
            $this->addMontageDashboardLines($langs);
        }

        return 0;
    }

    /**
     * Add home dashboard tiles for open (draft, fk_statut=0) and validated
     * (fk_statut=1) service orders (fichinter). Status meaning mirrors the
     * per-row labels in service_order_list.php (ServiceOrderStatusOpen /
     * ServiceOrderStatusValidated) - "validated" here deliberately excludes
     * signed (fk_statut=2), unlike that page's "Abrechnen" tab which groups both.
     *
     * @param Translate $langs Language object
     * @return void
     */
    private function addServiceOrderDashboardLines($langs)
    {
        $sql = "SELECT fk_statut, COUNT(*) as nb FROM ".MAIN_DB_PREFIX."fichinter";
        $sql .= " WHERE entity IN (".getEntity('fichinter').")";
        $sql .= " AND fk_statut IN (0, 1)";
        $sql .= " GROUP BY fk_statut";

        $counts = array(0 => 0, 1 => 0);
        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $counts[(int) $obj->fk_statut] = (int) $obj->nb;
            }
        }

        $urlBase = dol_buildpath('/custom/equipmentmanager/service_order_list.php', 1);

        $lines = array(
            'equipmentmanager_so_open' => array('ServiceOrderStatusOpen', $counts[0], $urlBase.'?status=1'),
            'equipmentmanager_so_validated' => array('ServiceOrderStatusValidated', $counts[1], $urlBase.'?status=2'),
        );

        foreach ($lines as $key => $line) {
            list($labelKey, $nb, $url) = $line;

            $response = new WorkboardResponse();
            $response->warning_delay = 0;
            $response->label = $langs->transnoentitiesnoconv($labelKey);
            $response->labelShort = $langs->transnoentitiesnoconv($labelKey);
            $response->url = $url;
            $response->img = img_object('', 'fichinter');
            $response->nbtodo = $nb;

            $this->results[$key] = $response;
        }
    }

    /**
     * Add home dashboard tiles for service orders that contain Montage work,
     * split like the service order tile into open (draft) and validated
     * (fk_statut 1), linking to the service order list filtered by type=montage.
     *
     * @param Translate $langs Language object
     * @return void
     */
    private function addMontageDashboardLines($langs)
    {
        $sql = "SELECT f.fk_statut, COUNT(DISTINCT f.rowid) as nb FROM ".MAIN_DB_PREFIX."fichinter as f";
        $sql .= " WHERE f.entity IN (".getEntity('fichinter').")";
        $sql .= " AND f.fk_statut IN (0, 1)";
        $sql .= " AND EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link as il";
        $sql .= "   WHERE il.fk_intervention = f.rowid AND il.link_type = 'montage')";
        $sql .= " GROUP BY f.fk_statut";

        $counts = array(0 => 0, 1 => 0);
        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $counts[(int) $obj->fk_statut] = (int) $obj->nb;
            }
        }

        $urlBase = dol_buildpath('/custom/equipmentmanager/service_order_list.php', 1);

        $lines = array(
            'equipmentmanager_montage_open' => array('ServiceOrderStatusOpen', $counts[0], $urlBase.'?status=1&type=montage'),
            'equipmentmanager_montage_validated' => array('ServiceOrderStatusValidated', $counts[1], $urlBase.'?status=2&type=montage'),
        );

        foreach ($lines as $key => $line) {
            list($labelKey, $nb, $url) = $line;

            $response = new WorkboardResponse();
            $response->warning_delay = 0;
            $response->label = $langs->transnoentitiesnoconv($labelKey);
            $response->labelShort = $langs->transnoentitiesnoconv($labelKey);
            $response->url = $url;
            $response->img = img_object('', 'fichinter');
            $response->nbtodo = $nb;

            $this->results[$key] = $response;
        }
    }

    /**
     * Injects module-wide CSS:
     * - Glyph + color for our home dashboard groups' icons
     *   (".fa-dol-equipmentmanager", ".fa-dol-equipmentmanager_serviceorders"),
     *   which Dolibarr's eldy/md theme only defines per-module in its own
     *   stylesheet (see theme/eldy/info-box.inc.php) — without this, the
     *   group's icon box on the home page renders empty.
     * The top main menu icon's color is set directly in modEquipmentManager.class.php's
     * menu 'prefix' (inline style), not here — Dolibarr prints that prefix verbatim
     * when it starts with "<span", bypassing the id/class it would otherwise generate.
     * Fires on every page (registered under the 'main' hook context, which
     * Dolibarr initializes early on all pages, unlike 'index' which is home-page-only).
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
    {
        $this->resprints = '<style>
            .fa-dol-equipmentmanager:before { content: "\f0ad"; }
            .fa-dol-equipmentmanager_serviceorders:before { content: "\f0f9"; }
            .bg-infobox-equipmentmanager { color: #e67e22 !important; }
            .bg-infobox-equipmentmanager_serviceorders { color: #3bbfa8 !important; }
            .fa-dol-equipmentmanager_montage:before { content: "\f6e3"; }
            .bg-infobox-equipmentmanager_montage { color: #f1c40f !important; }
        </style>';

        // "Back to where I came from" on documents, equipment and third parties
        global $user, $langs;
        if (!empty($user->id)) {
            $langs->loadLangs(array('equipmentmanager@equipmentmanager', 'interventions', 'propal', 'orders'));
            $names = array(
                'fichinter' => $langs->transnoentitiesnoconv('Intervention'),
                'propal' => $langs->transnoentitiesnoconv('Proposal'),
                'commande' => $langs->transnoentitiesnoconv('Order'),
                'equipment' => $langs->transnoentitiesnoconv('EqmBackEquipment'),
                'societe' => $langs->transnoentitiesnoconv('ThirdParty'),
                'contact' => $langs->transnoentitiesnoconv('Contact'),
                'list' => $langs->transnoentitiesnoconv('EqmBackList'),
                // Own list pages, by file name
                'service_order_list' => $langs->transnoentitiesnoconv('EqmBackServiceOrders'),
                'equipment_list' => $langs->transnoentitiesnoconv('EqmBackEquipments'),
                'equipment_by_address' => $langs->transnoentitiesnoconv('EqmBackByAddress'),
                'maintenance_dashboard' => $langs->transnoentitiesnoconv('EqmBackMaintenance'),
                'maintenance_map' => $langs->transnoentitiesnoconv('EqmBackMap'),
                'maintenance_calendar' => $langs->transnoentitiesnoconv('EqmBackCalendar'),
                'calendar' => $langs->transnoentitiesnoconv('EqmBackCalendar'),
            );
            $script = dol_buildpath('/equipmentmanager/js/backlink.js', 0);
            $this->resprints .= '<script nonce="'.getNonce().'" src="'.dol_buildpath('/equipmentmanager/js/backlink.js', 1).'?v='.((int) @filemtime($script)).'"';
            $this->resprints .= ' data-back="'.dol_escape_htmltag($langs->transnoentitiesnoconv('EqmBackTo')).'" data-names="'.dol_escape_htmltag(json_encode($names)).'"></script>';
        }

        // Technician accounts (PWA only) do not get the menu "Tools" (top bar and phone menu)
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (!empty($user->id) && eqmUserIsTechnicianOnly($user)) {
            $this->resprints .= '<style>
                #mainmenutd_tools, li:has(> a[href*="/core/tools.php"]), a[href*="/core/tools.php"] { display: none !important; }
            </style>';
        }

        return 0;
    }

    /**
     * On the Societe (company) create/edit card, pull the "Objektadresse"
     * extrafield row out of Dolibarr's collapsed "More fields" group (hidden by
     * default, see societe/card.php's toogleMoreFields()) and move it right
     * after the Prospect/Customer/Supplier checkboxes, so it's always visible
     * without an extra click. CSS class 'field_options_equipmentmanager_object_address'
     * is the stable selector CommonObject::showOptionals() always prints on this
     * row (works for both create, where $this->id is empty, and edit).
     *
     * @param array $parameters Parameters
     * @param CommonObject $object Object (Societe, or others - guarded below)
     * @param string $action Action
     * @param HookManager $hookmanager Hook manager
     * @return int <0 if error, 0 if nothing done, >0 if OK
     */
    public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
    {
        // The hook manager does not clear it: output of an earlier hook method would be printed again
        $this->resprints = '';
        if (!is_object($object)) {
            return 0;
        }
        if (in_array($object->element, array('propal', 'commande', 'facture'), true)) {
            $this->fillDocumentAddressField($object, $action);
            if ($object->element !== 'facture') {
                $this->printOrderFields($object, $action);
            }
            return 0;
        }
        if ($object->element === 'fichinter') {
            $this->printInterventionAddressRow($object, $action);
            $this->printOrderFields($object, $action);
            return 0;
        }
        if ($object->element !== 'societe') {
            return 0;
        }
        if (!in_array($action, array('create', 'edit'))) {
            return 0;
        }

        // setTimeout(...,0) defers to a new macrotask, guaranteed to run after every
        // $(document).ready() handler registered so far - including societe/card.php's
        // own toogleMoreFields(false), which otherwise re-hides this row regardless of
        // script tag order. Stripping the trextrafields/morefields classes also detaches
        // it from that toggle for good, so later clicks on "More" cannot re-hide it.
        $this->resprints = '<script nonce="'.getNonce().'">
        jQuery(document).ready(function() {
            setTimeout(function() {
                var row = jQuery(".field_options_equipmentmanager_object_address");
                if (!row.length) return;
                row.removeClass("trextrafields morefields").show();
                var anchor = jQuery("#prospectinput").closest("tr");
                if (anchor.length) {
                    row.insertAfter(anchor);
                }
            }, 0);
        });
        </script>';

        return 0;
    }

    /**
     * Card of a quote, order or invoice: an empty "Objektadresse" field shows the address the
     * document uses anyway (its equipment, or the quote/order/service order it was made from)
     * and keeps it from then on - the same address the Anlagen tab and the PDF show.
     *
     * @param CommonObject $object Quote, order or invoice
     * @param string       $action Action
     * @return int 0
     */
    private function fillDocumentAddressField($object, $action)
    {
        if (empty($object->id) || $action === 'create' || !getDolGlobalInt('EQUIPMENTMANAGER_DOC_ADDRESS_FIELD')) {
            return 0;
        }
        dol_include_once('/equipmentmanager/class/equipment.class.php');
        if (!class_exists('Equipment')) {
            return 0;
        }
        $key = 'options_'.Equipment::DOC_ADDRESS_FIELD;
        if (!empty($object->array_options[$key])) {
            return 0;
        }
        $addr = Equipment::getObjectAddressForDocument($this->db, $object->element, (int) $object->id);
        if ($addr !== null) {
            $object->array_options[$key] = (int) $addr->id;
        }
        return 0;
    }

    /**
     * Card of a service order: row "Objektadresse" (the address of the order, as in the Anlagen
     * tab), changeable with the pencil while no equipment is linked. Saving goes through the
     * set_address action of the Anlagen tab (same checks, Outlook update).
     *
     * @param Fichinter $object Service order
     * @param string    $action Action
     * @return int 0
     */
    private function printInterventionAddressRow($object, $action)
    {
        global $langs, $user;

        if (empty($object->id) || $action === 'create') {
            return 0;
        }
        dol_include_once('/equipmentmanager/class/equipment.class.php');
        if (!class_exists('Equipment') || !Equipment::isObjectAddressMigrated()) {
            return 0;
        }
        $langs->load('equipmentmanager@equipmentmanager');
        $id = (int) $object->id;
        $addressId = Equipment::getInterventionAddressId($this->db, $id);
        $canEdit = $user->hasRight('ficheinter', 'creer');
        $res = $this->db->query("SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."equipmentmanager_intervention_link WHERE fk_intervention = ".$id);
        $nbLinked = ($res && ($obj = $this->db->fetch_object($res))) ? (int) $obj->nb : 0;
        $editing = ($action === 'edit_eqm_address' && $canEdit && $nbLinked === 0);
        $cardUrl = DOL_URL_ROOT.'/fichinter/card.php?id='.$id;

        $out = '<tr class="field_eqm_object_address"><td>';
        $out .= '<table class="nobordernopadding centpercent"><tr><td>'.$langs->trans('ObjectAddress').'</td>';
        if ($canEdit && !$editing) {
            $out .= '<td class="right">';
            if ($nbLinked > 0) {
                $out .= img_picto($langs->trans('EquipmentAddressLockedHint'), 'lock', 'class="opacitymedium"');
            } else {
                $out .= '<a class="editfielda" href="'.$cardUrl.'&action=edit_eqm_address&token='.newToken().'">'.img_edit($langs->trans('Modify'), 1).'</a>';
            }
            $out .= '</td>';
        }
        $out .= '</tr></table></td><td>';
        if ($editing) {
            require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
            $out .= '<form method="POST" action="'.dol_buildpath('/equipmentmanager/intervention_equipment.php', 1).'">';
            $out .= '<input type="hidden" name="token" value="'.newToken().'">';
            $out .= '<input type="hidden" name="id" value="'.$id.'">';
            $out .= '<input type="hidden" name="action" value="set_address">';
            $out .= '<input type="hidden" name="backto" value="card">';
            $out .= '<select name="fk_address" id="eqm_card_address" class="flat minwidth300">';
            if ($addressId <= 0) {
                $out .= '<option value="">&nbsp;</option>';
            }
            $resAll = $this->db->query("SELECT s.rowid, s.nom, s.town FROM ".MAIN_DB_PREFIX."societe s"
                ." INNER JOIN ".MAIN_DB_PREFIX."societe_extrafields se ON se.fk_object = s.rowid AND se.equipmentmanager_object_address = 1"
                ." WHERE s.entity IN (".getEntity('societe').") ORDER BY s.town, s.nom");
            while ($resAll && ($oa = $this->db->fetch_object($resAll))) {
                $out .= '<option value="'.((int) $oa->rowid).'"'.((int) $oa->rowid === $addressId ? ' selected' : '').'>';
                $out .= dol_escape_htmltag($oa->nom.($oa->town ? ' - '.$oa->town : '')).'</option>';
            }
            $out .= '</select>';
            $out .= ajax_combobox('eqm_card_address');
            $out .= ' <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Modify')).'">';
            $out .= ' <a class="button button-cancel smallpaddingimp" href="'.$cardUrl.'">'.$langs->trans('Cancel').'</a>';
            $out .= '</form>';
        } elseif ($addressId > 0) {
            require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
            $soc = new Societe($this->db);
            if ($soc->fetch($addressId) > 0) {
                $out .= $soc->getNomUrl(1, '', 0, 0, -1, 1).($soc->town ? ' - '.dol_escape_htmltag($soc->town) : '');
            }
        }
        $out .= '</td></tr>';
        $this->resprints = $out;
        return 0;
    }

    /**
     * Own fields of quotes, orders and service orders: rows of the card and of the create form.
     * Service orders: the block for work lines (description, date, duration) is not used.
     *
     * @param CommonObject $object Document
     * @param string       $action Action
     * @return void
     */
    private function printOrderFields($object, $action)
    {
        global $langs;

        dol_include_once('/equipmentmanager/lib/order_contact_fields.lib.php');
        if ($action === 'create' || ($action === 'add' && empty($object->id))) {
            $this->resprints .= eqmCreateRows($this->db, $object->element);
            return;
        }
        if (empty($object->id)) {
            return;
        }
        $this->resprints .= eqmCardRows($this->db, $object, $action);

        if ($object->element !== 'fichinter') {
            return;
        }
        $this->printServiceReportFrame($object, $action);
        $res = $this->db->query("SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."fichinterdet WHERE fk_fichinter = ".((int) $object->id));
        $lines = ($res && ($row = $this->db->fetch_object($res))) ? (int) $row->nb : 0;
        if (!$lines) {
            $this->resprints .= '<script nonce="'.getNonce().'">
            jQuery(document).ready(function() {
                jQuery("form[name=addinter]").hide();
                var total = '.json_encode($langs->transnoentitiesnoconv('TotalDuration'), JSON_HEX_TAG | JSON_HEX_AMP).';
                jQuery(".fichehalfright table.tableforfield tr").filter(function() {
                    return jQuery(this).children("td").first().text().trim() === total;
                }).closest("table").hide();
            });
            </script>';
        } else {
            // Lines entered earlier stay visible, only the input for new ones is hidden
            $this->resprints .= '<script nonce="'.getNonce().'">
            jQuery(document).ready(function() {
                var input = jQuery("form[name=addinter] [name=np_desc]").closest("tr");
                input.prev("tr.liste_titre").has("a[name=add]").add(input).hide();
            });
            </script>';
        }
    }

    /**
     * The service report below the fields of the service order: the report page in a frame,
     * which hides its menus and header there (see intervention_equipment_details.php)
     *
     * @param Fichinter $object Service order
     * @param string    $action Action
     * @return void
     */
    private function printServiceReportFrame($object, $action)
    {
        global $langs, $user;

        if ($action === 'presend' || !$user->hasRight('equipmentmanager', 'equipment', 'read')) {
            return;
        }
        $url = dol_buildpath('/equipmentmanager/intervention_equipment_details.php', 1).'?id='.((int) $object->id);
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $this->resprints .= '<script nonce="'.getNonce().'">
        jQuery(document).ready(function() {
            var before = document.querySelector("div.tabsAction");
            if (!before) return;
            var title = jQuery("<div class=\"titre\" style=\"margin: 8px 0;\"></div>").text('.json_encode($langs->transnoentitiesnoconv('ServiceReport'), $flags).').attr("id", "eqm_report")[0];
            var frame = document.createElement("iframe");
            frame.style.cssText = "width:100%;border:0;min-height:200px;";
            frame.scrolling = "no";
            frame.addEventListener("load", function() {
                var doc = frame.contentDocument, page = doc && doc.getElementById("id-right");
                if (!page) return;
                function fit() { frame.style.height = (page.offsetHeight + 30) + "px"; }
                new ResizeObserver(fit).observe(page);
                fit();
            });
            frame.src = '.json_encode($url, $flags).';
            before.parentNode.insertBefore(title, before);
            before.parentNode.insertBefore(frame, before);
        });
        </script>';
    }

    /**
     * Card of a service order without work lines: Dolibarr offers "Freigeben" only with a
     * line, the input for lines is hidden, so the button is added here
     *
     * @return int 0 = keep the standard buttons
     */
    public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
    {
        global $langs, $user;

        $this->resprints = '';
        if (!is_object($object) || $object->element !== 'fichinter' || empty($object->id) || (int) $object->status !== 0
            || $action === 'presend' || $action === 'editline' || $user->socid > 0 || getDolGlobalString('FICHINTER_DISABLE_DETAILS') == '1') {
            return 0;
        }
        $allowed = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('ficheinter', 'ficheinter_advance', 'validate') : $user->hasRight('ficheinter', 'creer');
        $res = $this->db->query("SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."fichinterdet WHERE fk_fichinter = ".((int) $object->id));
        if ($allowed && $res && ($row = $this->db->fetch_object($res)) && !$row->nb) {
            print '<a class="butAction" href="'.DOL_URL_ROOT.'/fichinter/card.php?id='.((int) $object->id).'&action=validate&token='.newToken().'">'.$langs->trans('Validate').'</a>';
        }
        return 0;
    }

    /**
     * Tabs of quotes, orders and service orders: equipment directly after the card (with the
     * number of equipment), then notes, documents, contacts and the service report
     *
     * @return int 0 = keep, 1 = replace the list of tabs
     */
    public function completeTabsHead($parameters, &$object, &$action, $hookmanager)
    {
        $this->resprints = '';
        $this->results = array();
        $types = array('intervention' => 'fichinter', 'propal' => 'propal', 'order' => 'commande');
        $type = $parameters['type'] ?? '';
        // "remove" is the last call of the tab builders: all tabs are there
        if (($parameters['mode'] ?? '') !== 'remove' || !isset($types[$type]) || empty($object->id) || empty($parameters['head'])) {
            return 0;
        }

        dol_include_once('/equipmentmanager/lib/order_type.lib.php');
        list($table, $column) = eqmOrderTypeTables($types[$type]);
        $res = $this->db->query("SELECT COUNT(*) AS nb FROM ".$table." WHERE ".$column." = ".((int) $object->id));
        $nb = ($res && ($row = $this->db->fetch_object($res))) ? (int) $row->nb : 0;

        // The service report is part of the card
        $head = array_values(array_filter($parameters['head'], function ($tab) {
            return $tab[2] !== 'equipmentmanager_service_report';
        }));
        $first = array_shift($head);
        $order = array(
            array('equipmentmanager_equipment', 'equipmentmanager'),
            array('note'),
            array('documents', 'document'),
            array('contact'),
        );
        $sorted = array($first);
        foreach ($order as $names) {
            foreach ($head as $key => $tab) {
                if (in_array($tab[2], $names, true)) {
                    if ($nb > 0 && strpos($names[0], 'equipmentmanager_equipment') === 0 && strpos($tab[1], 'badge') === false) {
                        $tab[1] .= '<span class="badge marginleftonlyshort">'.$nb.'</span>';
                    }
                    $sorted[] = $tab;
                    unset($head[$key]);
                }
            }
        }
        $this->results = array_merge($sorted, array_values($head));

        return 1;
    }

    /**
     * Every backend page: accounts for the app only get nothing but a link to the app
     *
     * @return int 0
     */
    public function updateSession($parameters, &$object, &$action, $hookmanager)
    {
        global $user;

        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        // The executed file, not PHP_SELF: that one can be extended by the URL
        $isLogout = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(DOL_DOCUMENT_ROOT.'/user/logout.php');
        if (!eqmUserIsAppOnly($this->db, $user) || $isLogout) {
            return 0;
        }
        $app = dol_buildpath('/equipmentmanager/pwa/index.php', 1);
        $logout = DOL_URL_ROOT.'/user/logout.php?token='.newToken();
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        print '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Nur App</title></head>';
        print '<body style="font-family:sans-serif;text-align:center;padding:40px 16px;">';
        print '<h2>Dieses Konto ist nur für die App</h2>';
        print '<p><a href="'.dol_escape_htmltag($app).'">Zur App</a></p>';
        print '<p><a href="'.dol_escape_htmltag($logout).'">Abmelden</a></p>';
        print '</body></html>';
        exit;
    }

    /**
     * The page rendered by the login request itself does not run updateSession
     *
     * @return int 0
     */
    public function afterLogin($parameters, &$object, &$action, $hookmanager)
    {
        dol_include_once('/equipmentmanager/lib/pwa_access.lib.php');
        if (eqmUserIsAppOnly($this->db, $object)) {
            $this->db->commit();
            header('Location: '.DOL_URL_ROOT.'/index.php');
            exit;
        }
        return 0;
    }
}
