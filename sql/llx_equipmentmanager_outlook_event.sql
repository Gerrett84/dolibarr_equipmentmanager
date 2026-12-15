-- Outlook calendar sync (v6.3.0): one row per service order and technician,
-- pointing to the event created in that technician's Microsoft 365 calendar.
CREATE TABLE llx_equipmentmanager_outlook_event (
    rowid           integer AUTO_INCREMENT PRIMARY KEY,
    entity          integer DEFAULT 1 NOT NULL,
    fk_intervention integer NOT NULL,
    fk_user         integer NOT NULL,
    mailbox         varchar(255) NOT NULL,
    event_id        varchar(512) NULL,
    hash            varchar(40) NULL,
    date_sync       datetime NULL,
    last_error      varchar(1000) NULL,
    tms             timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_eqm_outlook_event (fk_intervention, fk_user)
) ENGINE=innodb;
