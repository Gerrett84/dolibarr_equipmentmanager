<?php
/* Copyright (C) 2026 Equipment Manager
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Quote template "cyan" in its own dark blue, with "Objektadresse:" in bold and the address block
 * without "Von"/"An" and without a frame around the recipient (see pdf_cyan_black).
 */

dol_include_once('/equipmentmanager/core/modules/propale/doc/pdf_cyan_black.modules.php');

class pdf_cyan_blue extends pdf_cyan_black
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
        $this->name = 'cyan_blue';
        $this->description = $langs->trans('PdfBlueTemplateDescription', 'cyan');
    }
}
