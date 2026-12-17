<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Invoice template "sponge" in its own dark blue, with "Objektadresse:" in bold and the address block
 * without "Von"/"An" and without a frame around the recipient (see pdf_sponge_black).
 */

dol_include_once('/equipmentmanager/core/modules/facture/doc/pdf_sponge_black.modules.php');

class pdf_sponge_blue extends pdf_sponge_black
{
    /** @var bool Dark blue text stays */
    protected $eqmBlackText = false;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs;

        parent::__construct($db);
        $this->name = 'sponge_blue';
        $this->description = $langs->trans('PdfBlueTemplateDescription', 'sponge');
    }
}
