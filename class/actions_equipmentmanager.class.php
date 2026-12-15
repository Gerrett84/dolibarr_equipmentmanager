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
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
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

        // Get the Objektadresse via the document's linked equipment
        require_once DOL_DOCUMENT_ROOT.'/custom/equipmentmanager/class/equipment.class.php';
        $addrCompany = Equipment::getObjectAddressForDocument($this->db, $object->element, $object->id);

        // If no Objektadresse found, let normal address building happen
        if ($addrCompany === null) {
            return 0;
        }

        // Now we need to build the complete address ourselves
        // Get parameters from hook
        $outputlangs = $parameters['outputlangs'];
        $targetcompany = $parameters['targetcompany'];
        $targetcontact = $parameters['targetcontact'];
        $usecontact = $parameters['usecontact'];
        $sourcecompany = $parameters['sourcecompany'];

        $stringaddress = '';

        // Build target address (same logic as core pdf_build_address for mode='target')
        if ($usecontact && is_object($targetcontact)) {
            // Contact name
            $stringaddress .= $outputlangs->convToOutputCharset($targetcontact->getFullName($outputlangs, 1));

            // Contact or company address
            if (!empty($targetcontact->address)) {
                $stringaddress .= ($stringaddress ? "\n" : '').$outputlangs->convToOutputCharset(dol_format_address($targetcontact))."\n";
            } elseif (is_object($targetcompany)) {
                $companytouseforaddress = $targetcompany;
                if ($targetcontact->socid > 0 && $targetcontact->socid != $targetcompany->id) {
                    $targetcontact->fetch_thirdparty();
                    $companytouseforaddress = $targetcontact->thirdparty;
                }
                $stringaddress .= ($stringaddress ? "\n" : '').$outputlangs->convToOutputCharset(dol_format_address($companytouseforaddress))."\n";
            }

            // Country
            if (!empty($targetcontact->country_code) && $targetcontact->country_code != $sourcecompany->country_code) {
                $stringaddress .= ($stringaddress ? "\n" : '').$outputlangs->convToOutputCharset($outputlangs->transnoentitiesnoconv("Country".$targetcontact->country_code));
            } elseif (empty($targetcontact->country_code) && !empty($targetcompany->country_code) && ($targetcompany->country_code != $sourcecompany->country_code)) {
                $stringaddress .= ($stringaddress ? "\n" : '').$outputlangs->convToOutputCharset($outputlangs->transnoentitiesnoconv("Country".$targetcompany->country_code));
            }
        } else {
            // No contact, use company address
            if (is_object($targetcompany)) {
                $stringaddress .= $outputlangs->convToOutputCharset(dol_format_address($targetcompany))."\n";
                // Country
                if (!empty($targetcompany->country_code) && $targetcompany->country_code != $sourcecompany->country_code) {
                    $stringaddress .= ($stringaddress ? "\n" : '').$outputlangs->convToOutputCharset($outputlangs->transnoentitiesnoconv("Country".$targetcompany->country_code));
                }
            }
        }

        // Now append Objektadresse
        $langs->load("equipmentmanager@equipmentmanager");

        $stringaddress .= "\n".$outputlangs->transnoentities("ObjectAddress").":\n";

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
     * Hook beforePDFCreation — calculates Leistungsdatum from linked intervention work dates.
     * Stores result in $this->leistungsdatum to be consumed by pdf_getLinkedObjects.
     * No extrafield or DB write — completely invisible to Dolibarr UI.
     */
    public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        if (get_class($object) !== 'Facture') {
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
        if (!is_object($object) || $object->element !== 'societe') {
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

}
