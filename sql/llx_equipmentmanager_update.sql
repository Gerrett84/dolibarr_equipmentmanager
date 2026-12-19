-- Update existing equipment table to new structure
-- Run this if you already installed the module

-- Add new field for equipment number mode
ALTER TABLE llx_equipmentmanager_equipment ADD COLUMN IF NOT EXISTS equipment_number_mode varchar(10) DEFAULT 'auto' AFTER equipment_number;

-- Rename installation_location to location_note
ALTER TABLE llx_equipmentmanager_equipment CHANGE COLUMN installation_location location_note text;

-- Add serial_number field
ALTER TABLE llx_equipmentmanager_equipment ADD COLUMN IF NOT EXISTS serial_number varchar(255) AFTER location_note;

-- Add manufacturer field
ALTER TABLE llx_equipmentmanager_equipment ADD COLUMN IF NOT EXISTS manufacturer varchar(255) AFTER equipment_type;

-- Add door_wings field (1-flüglig / 2-flüglig)
ALTER TABLE llx_equipmentmanager_equipment ADD COLUMN IF NOT EXISTS door_wings varchar(20) AFTER manufacturer;

-- Add object address (Lieferadresse) field
ALTER TABLE llx_equipmentmanager_equipment ADD COLUMN IF NOT EXISTS fk_address INT AFTER fk_soc;
ALTER TABLE llx_equipmentmanager_equipment ADD INDEX IF NOT EXISTS idx_equipment_fk_address (fk_address);

-- Remove description field (we use location_note instead)
ALTER TABLE llx_equipmentmanager_equipment DROP COLUMN IF EXISTS description;

-- Fix duplicate key issue - drop old unique constraint on ref
ALTER TABLE llx_equipmentmanager_equipment DROP INDEX IF EXISTS uk_equipment_ref;

-- Add new unique constraint on equipment_number instead
ALTER TABLE llx_equipmentmanager_equipment ADD UNIQUE INDEX IF NOT EXISTS uk_equipment_number (equipment_number, entity);

-- Fix any existing entries with 'auto' or 'manual' as ref
UPDATE llx_equipmentmanager_equipment
SET ref = CONCAT('EQU-', LPAD(rowid, 4, '0'))
WHERE ref IN ('auto', 'manual', 'auto-1', 'manual-1');

-- v2.5: Create equipment types table for dynamic type management
CREATE TABLE IF NOT EXISTS llx_equipmentmanager_equipment_types (
    rowid integer AUTO_INCREMENT PRIMARY KEY,
    code varchar(50) NOT NULL,
    label varchar(255) NOT NULL,
    description text,
    position integer DEFAULT 0,
    active integer DEFAULT 1,
    date_creation datetime NOT NULL,
    tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat integer,
    fk_user_modif integer,
    entity integer DEFAULT 1,
    UNIQUE KEY uk_equipment_type_code (code, entity)
) ENGINE=innodb;

-- v2.5: Insert default equipment types (only if table is empty)
INSERT IGNORE INTO llx_equipmentmanager_equipment_types (code, label, position, active, date_creation, entity) VALUES
('door_swing', 'DoorSwing', 10, 1, NOW(), 1),
('door_sliding', 'DoorSliding', 20, 1, NOW(), 1),
('fire_door', 'FireDoor', 30, 1, NOW(), 1),
('fire_gate', 'FireGate', 35, 1, NOW(), 1),
('door_closer', 'DoorCloser', 40, 1, NOW(), 1),
('hold_open', 'HoldOpen', 50, 1, NOW(), 1),
('rws', 'RWS', 60, 1, NOW(), 1),
('rwa', 'RWA', 70, 1, NOW(), 1),
('other', 'Other', 999, 1, NOW(), 1);

-- v4.2: Add Objektadresse (OBJ) contact type for proposals (same as for orders)
INSERT IGNORE INTO llx_c_type_contact (element, source, code, libelle, active, module, position)
VALUES ('propal', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50);

-- v5.7: Add Objektadresse (OBJ) contact type for the other element types the module
-- actually reads it from (fichinter: calendar.php, service_order_list.php,
-- actions_equipmentmanager.class.php pdf_build_address). These rows existed on the
-- long-running test/prod databases (added manually at some point) but were never
-- captured in this migration script, so a fresh install was missing the role entirely.
INSERT IGNORE INTO llx_c_type_contact (element, source, code, libelle, active, module, position)
VALUES
('fichinter', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50),
('commande', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50),
('facture', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50),
('contrat', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50),
('order_supplier', 'external', 'OBJ', 'Objektadresse', 1, NULL, 50);

-- v4.2: Add photo column to checklist item results for defect photos
ALTER TABLE llx_equipmentmanager_checklist_item_results
ADD COLUMN IF NOT EXISTS photo varchar(255) DEFAULT NULL AFTER note;

-- v4.2: Add photo column to intervention details for defect photos in service reports
ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS photo varchar(255) DEFAULT NULL AFTER notes;

-- v4.2: Allow entries without equipment (general work items)
ALTER TABLE llx_equipmentmanager_intervention_detail
MODIFY fk_equipment INT NULL;

-- v4.2: Also allow materials without equipment reference
ALTER TABLE llx_equipmentmanager_intervention_material
MODIFY fk_equipment INT NULL;

-- v4.2: Create table for materials needed to fix defects
CREATE TABLE IF NOT EXISTS llx_equipmentmanager_defect_material (
    rowid integer AUTO_INCREMENT PRIMARY KEY,
    fk_intervention_detail integer NOT NULL,
    fk_product integer NOT NULL,
    qty double(24,8) DEFAULT 1,
    description text,
    date_creation datetime NOT NULL,
    tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat integer,
    entity integer DEFAULT 1,
    INDEX idx_defect_material_detail (fk_intervention_detail),
    INDEX idx_defect_material_product (fk_product),
    CONSTRAINT fk_defect_material_detail FOREIGN KEY (fk_intervention_detail) REFERENCES llx_equipmentmanager_intervention_detail(rowid) ON DELETE CASCADE
) ENGINE=innodb;

-- v4.3: Allow freetext materials (no product reference required)
ALTER TABLE llx_equipmentmanager_defect_material
MODIFY fk_product integer NULL;

-- v4.3: Add freetext_label for materials without product reference
ALTER TABLE llx_equipmentmanager_defect_material
ADD COLUMN IF NOT EXISTS freetext_label varchar(255) DEFAULT NULL AFTER fk_product;

-- v4.4: Equipment links for Propal (Angebot) and Commande (Auftrag)
-- This allows linking equipment to proposals/orders before creating a service intervention
CREATE TABLE IF NOT EXISTS llx_equipmentmanager_propal_equipment (
    rowid integer AUTO_INCREMENT PRIMARY KEY,
    fk_propal integer NOT NULL,
    fk_equipment integer NOT NULL,
    link_type varchar(20) DEFAULT 'service',  -- 'maintenance', 'service' or 'montage'
    date_creation datetime NOT NULL,
    tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat integer,
    entity integer DEFAULT 1,
    INDEX idx_propal_equipment_propal (fk_propal),
    INDEX idx_propal_equipment_equipment (fk_equipment),
    UNIQUE KEY uk_propal_equipment (fk_propal, fk_equipment)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_equipmentmanager_commande_equipment (
    rowid integer AUTO_INCREMENT PRIMARY KEY,
    fk_commande integer NOT NULL,
    fk_equipment integer NOT NULL,
    link_type varchar(20) DEFAULT 'service',  -- 'maintenance', 'service' or 'montage'
    date_creation datetime NOT NULL,
    tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat integer,
    entity integer DEFAULT 1,
    INDEX idx_commande_equipment_commande (fk_commande),
    INDEX idx_commande_equipment_equipment (fk_equipment),
    UNIQUE KEY uk_commande_equipment (fk_commande, fk_equipment)
) ENGINE=innodb;

-- v4.5: Add commissioning (Inbetriebnahme) and acceptance (Abnahme) fields
ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS commissioning_done TINYINT(1) DEFAULT 0 AFTER photo;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS commissioning_date DATE DEFAULT NULL AFTER commissioning_done;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS commissioning_note TEXT DEFAULT NULL AFTER commissioning_date;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS acceptance_done TINYINT(1) DEFAULT 0 AFTER commissioning_note;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS acceptance_date DATE DEFAULT NULL AFTER acceptance_done;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS acceptance_defect_free TINYINT(1) DEFAULT 1 AFTER acceptance_date;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS acceptance_note TEXT DEFAULT NULL AFTER acceptance_defect_free;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS instruction_done TINYINT(1) DEFAULT 0 AFTER acceptance_note;

ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS testbook_handed TINYINT(1) DEFAULT 0 AFTER instruction_done;

-- v6.0: Add 'Ist Objektadresse' flag on Societe (standalone Objektadresse company
-- support). Equipment.fk_address will be repointed from Contact to this flagged
-- Thirdparty in a separate, guarded step (admin/objectaddress_migrate.php) - this
-- block only adds the schema, it does not touch fk_address or existing data.
-- Note: perms MUST be '1', not '' - dol_eval('') returns NULL (falsy), which
-- CommonObject::showOptionals() treats as "no permission" and hides the field
-- entirely on the create/edit form (found the hard way on container 104).
INSERT IGNORE INTO llx_extrafields
    (name, entity, elementtype, label, type, size, fieldunique, fieldrequired, perms, enabled, module, pos, alwayseditable, list, printable, fielddefault, fieldcomputed)
VALUES
    ('equipmentmanager_object_address', 1, 'societe', 'Objektadresse', 'boolean', '1', 0, 0, '1', '1', 'equipmentmanager', 10, 1, '1', 1, '0', '');

ALTER TABLE llx_societe_extrafields ADD COLUMN IF NOT EXISTS equipmentmanager_object_address TINYINT(1) DEFAULT 0;

-- v6.1: Deregister the OBJ contact role now that Objektadresse is fully handled
-- via Equipment.fk_address - keeps existing llx_element_contact rows readable
-- (nothing reads them anymore after this release, but nothing is deleted either),
-- just hides "Objektadresse" from the "linked contacts" role dropdown going forward.
UPDATE llx_c_type_contact SET active = 0
WHERE code = 'OBJ' AND element IN ('propal', 'fichinter', 'commande', 'facture', 'contrat', 'order_supplier');

-- v6.1.2: The PWA shows a service order to the users assigned as internal contact "Beteiligter am
-- Serviceauftrag" (INTERVENING). Fresh Dolibarr installs ship that role inactive, so it could not
-- be selected on the order - make sure it is active.
UPDATE llx_c_type_contact SET active = 1
WHERE element = 'fichinter' AND source = 'internal' AND code = 'INTERVENING';

-- v6.1.8: Objektadresse stored on the service order itself (no longer only derived from the
-- first linked equipment). Existing orders get the address of their first linked equipment.
CREATE TABLE IF NOT EXISTS llx_equipmentmanager_intervention_address (
    fk_intervention integer NOT NULL PRIMARY KEY,
    fk_address      integer NOT NULL,
    date_creation   datetime NOT NULL,
    fk_user_creat   integer,
    tms             timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;

INSERT IGNORE INTO llx_equipmentmanager_intervention_address (fk_intervention, fk_address, date_creation)
SELECT l.fk_intervention, e.fk_address, NOW()
FROM llx_equipmentmanager_intervention_link l
INNER JOIN llx_equipmentmanager_equipment e ON e.rowid = l.fk_equipment
WHERE e.fk_address > 0
  AND l.rowid = (SELECT MIN(l2.rowid) FROM llx_equipmentmanager_intervention_link l2
                 INNER JOIN llx_equipmentmanager_equipment e2 ON e2.rowid = l2.fk_equipment
                 WHERE l2.fk_intervention = l.fk_intervention AND e2.fk_address > 0);

-- v6.3.0: Completion notice (Fertigstellungsmitteilung) instead of an on-site acceptance, for Montage
-- entries where nobody on site may accept the work. Also added at runtime by
-- InterventionDetail::ensureSchema(), so existing installs need no module restart.
ALTER TABLE llx_equipmentmanager_intervention_detail
ADD COLUMN IF NOT EXISTS completion_notice TINYINT(1) NOT NULL DEFAULT 0 AFTER acceptance_note;

-- v6.3.4: Contact role "Ansprechpartner vor Ort" for service orders. Shown with phone numbers on the
-- service report, the acceptance protocol and in the PWA; also usable as default role on the contacts
-- of an Objektadresse (contact card, field "Roles"). See EqmOrderContacts.
INSERT IGNORE INTO llx_c_type_contact (element, source, code, libelle, active, module, position)
VALUES ('fichinter', 'external', 'EQMONSITE', 'Ansprechpartner vor Ort', 1, NULL, 60);
