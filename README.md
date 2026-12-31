# Dolibarr Equipment Manager

**Version 6.4.0** | Professionelle Anlagenverwaltung mit PWA, Checklisten & Wartungsplanung

[![Dolibarr](https://img.shields.io/badge/Dolibarr-16.0%2B-blue.svg)](https://www.dolibarr.org)
[![License](https://img.shields.io/badge/license-GPL--3.0-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-purple.svg)](https://www.php.net)

> **Hinweis:** Die Installation und Nutzung dieses Moduls erfolgt auf eigene Verantwortung. Es wird empfohlen, vor der Installation ein Backup der Datenbank und des Dolibarr-Verzeichnisses zu erstellen.

-----

## Features

### NEU in v6.4.0: Alles Wichtige auf der ersten Seite

- **Angebot, Auftrag und Serviceauftrag gleich aufgebaut:** Auftragsart, Objektadresse, Ansprechpartner und (beim Serviceauftrag) Techniker direkt beim Anlegen und auf der ersten Seite wählbar
- **Servicebericht auf der Karte** des Serviceauftrags; der eigene Reiter entfällt
- **Reiter „Anlagen“** mit Anzahl, neue Reiter-Reihenfolge und Knopf „Neue Anlage“ direkt aus dem Beleg
- **Auftragsart** als Spalte in der Serviceauftragsübersicht und änderbar, solange der Beleg Entwurf ist oder keine Anlagen hat
- **„Zurück zu …“** führt dorthin, wo man hergekommen ist

### NEU in v6.3.10: Sicherheitsupdate

- **Bitte aktualisieren:** Rechteprüfungen der App-Schnittstelle, Prüfung hochgeladener Fotos und Maskierung der Ausgaben im Backend
- Freigegebene Aufträge sind auch für Material, Fotos und Checklisten gesperrt

### NEU in v6.3.9: Erledigte Aufträge bleiben im Kalender & Sicherheitsfix

- **Kalender-Abo** – abgerechnete und abgeschlossene Aufträge der letzten 12 Monate bleiben als Termin erhalten, mit ✓ vor der Nummer
- **Sicherheitsfix – bitte aktualisieren:** App-Sitzungen gesperrter oder abgelaufener Konten werden abgewiesen, ebenso nach einer Passwortänderung; die IP-Sperrliste von TOTP 2FA (ab 1.7.0) gilt auch für die App-Anmeldung

### NEU in v6.3.8: 2FA-Pflicht, Konten nur für die App & Anmeldesperre

- **2FA verpflichtend** (mit TOTP 2FA ab 1.6.0) – nach Ablauf der Frist geht in App und Backend nur noch die Einrichtung; die Einrichtung ist direkt in der PWA möglich
- **Konten nur für die App** – für wählbare Gruppen (z. B. Subunternehmer) ist das Backend gesperrt
- **Sperre nach Fehlversuchen** – 5 falsche Anmeldungen in 5 Minuten sperren weitere Versuche
- **Sicherheit** – neue Sitzungs-ID bei der App-Anmeldung, „Vertrautes Gerät“ nur noch über das geheime Cookie

### NEU in v6.3.7: Zusatzauftrag, Auftragsart je Auftrag & Beschreibung aus der Anmerkung

- **Beschreibung = öffentliche Anmerkung** – die öffentliche Anmerkung ist der Text „Beschreibung“ im Servicebericht und in der PWA; das Feld „Beschreibung“ ist die Kurzbeschreibung (in der PWA-Auftragsliste unter der Nummer). Ohne Anmerkung wird wie bisher die Beschreibung gedruckt
- **Auftragsart je Auftrag** – Wartung, Service oder Montage gilt für das ganze Angebot, den Auftrag bzw. Serviceauftrag; Anlagen werden mit einem Klick zugeordnet. In der PWA ist die Art nicht änderbar
- **Zusatzauftrag in der PWA** – für nicht beauftragte Arbeiten entstehen ein Auftrag und daraus ein Serviceauftrag, beide nummeriert und im Entwurf; eigenes Recht für eigene Techniker
- **Passwortwechsel** – „Passwort beim nächsten Login ändern“ greift jetzt auch in der PWA

### NEU in v6.3.6: Zeiterfassung, Pauschalauftrag & neue Anlagen in der PWA

- **Zeiterfassung einstellbar** – nur Stunden, nur Uhrzeit (von – bis) oder beides; ohne Zeit lässt sich ein Eintrag nicht speichern und der Auftrag nicht freigeben
- **Pauschalauftrag** – Häkchen am Serviceauftrag, dann fragt die PWA keine Zeiten ab; Wartungen sind immer pauschal
- **Neue Anlagen in der PWA anlegen** – im Auftrag mit Objektadresse, Nummer automatisch oder selbst vergeben, danach direkt als Service, Wartung oder Montage hinzufügen
- **Interne Liste fürs Büro** – `Intern_Neue_Anlagen.pdf` bei den Dokumenten des Serviceauftrags
- **Subunternehmer-Zugänge** – Passwort und 2FA in der PWA, kein Mail-Versand, kein Menü „Tools“
- **PWA-Mailversand** – Abnahmeprotokoll und Fertigstellungsmitteilung sind nicht mehr vorausgewählt
- **Angebot, Auftrag, Rechnung (PDF)** – Menge und Preis stehen oben bei der Position, mehr Abstand zur Fußzeile, keine leeren Tabellenseiten

### NEU in v6.3.5: Karte nur mit offenen Aufträgen, §13b-Hinweis & Leistungsdatum

- **PWA-Karte** – unterschriebene und freigegebene Aufträge gelten wie in der Liste als erledigt und erscheinen nicht mehr auf der Karte
- **Hinweis nach § 13b UStG** – Angebote, Aufträge und Rechnungen mit einer Position mit dem Steuercode `13B` erhalten den Satz zur Steuerschuldnerschaft des Leistungsempfängers
- **Leistungsdatum auf Rechnungen von Hand** – ein an der Rechnung eingetragenes Leistungsdatum hat Vorrang vor den Arbeitstagen des verknüpften Serviceauftrags

### NEU in v6.3.4: Ansprechpartner, Bankverbindung, GiroCode & Anleitung im Backend

- **Ansprechpartner auf Servicebericht, Abnahmeprotokoll und in der PWA** – zwischen Kopf und Beschreibung stehen „Ansprechpartner Auftraggeber“ und „Ansprechpartner vor Ort“ mit Telefon und Mobilnummer; die PWA zeigt beide im Infokasten der Auftragsseite mit Anruf-Links, zugeklappt steht dort schon die Nummer des Ansprechpartners vor Ort. Auftraggeber = Kontakt mit der Rolle „Kundenkontakt“ am Serviceauftrag, sonst am verknüpften Auftrag oder Angebot. Vor Ort = Kontakt mit der neuen Rolle „Ansprechpartner vor Ort“ am Serviceauftrag, sonst der Kontakt der Objektadresse mit dieser Standardrolle, sonst ihr einziger Kontakt. Gepflegt wird alles in den Dolibarr-Reitern „Kontakte/Adressen“
- **Kopf ohne Doppelpunkt** – über den Adressen stehen fett „Auftraggeber“ und „Objektadresse“, der Kundenname ist nicht mehr fett
- **Bankverbindung in der Fußzeile** – wählbares Bankkonto als vierte Fußzeile (Bank, IBAN in Vierergruppen, BIC) auf allen Dokumenten des Moduls und den Vorlagen `_black`/`_blue`
- **GiroCode auf Rechnungen** – neben dem Zahlungsblock ein EPC-QR-Code zum Scannen mit der Banking-App (Empfänger, IBAN, Betrag, Rechnungsnummer), solange noch etwas offen ist
- **Backend-Anleitung in Dolibarr** – neuer Menüpunkt **EQ → Anleitung** öffnet die hinterlegte PDF in einem neuen Tab; hochgeladen wird sie neben der PWA-Anleitung unter *Moduleinstellungen → PDF & Design → Anleitungen (PDF)*

### NEU in v6.3.3: Wartungsstatus am Jahreswechsel & einheitliches „Erledigt“

- **Januar-Wartungen im Dezember sichtbar** – im Dezember gelten die Januar-Wartungen wieder als „nächster Monat“. Bisher wurden sie durch die Wartung vom letzten Januar als erledigt gewertet und fehlten in Wartungsübersicht, Startseiten-Kachel und PWA. Im Januar stehen Dezember-Wartungen, die im November vorgezogen oder im Januar nachgeholt wurden, nicht mehr als überfällig da
- **Eine Regel für „Erledigt“** – Wartungsübersicht, Kachel „Erledigt“, Startseiten-Kachel, Wartungskalender, Wartungskarte und PWA zählen dasselbe: ein abgeschlossener Wartungsauftrag oder das Datum der letzten Wartung von einem Monat vor bis drei Monate nach dem Fälligkeitsmonat. Der Kalender zählt jetzt auch etwas früher oder später erledigte Wartungen und das von Hand eingetragene Datum
- **„In Bearbeitung“ überall gleich** – eine Anlage ist in Bearbeitung, sobald sie einem noch nicht abgeschlossenen Serviceauftrag zugeordnet ist, auch einem Entwurf

### NEU in v6.3.2: Objektadresse ohne Anlage, Pflichtfeld & neue Dokumentvorlagen

- **Objektadresse ohne Anlage** – Angebot, Auftrag und Rechnung haben auf der Karte ein eigenes Feld „Objektadresse“; im Anlagen-Reiter von Angebot und Auftrag lässt sie sich auch ohne Anlage festlegen oder ändern. Das Feld wandert beim Umwandeln Angebot → Auftrag → Rechnung mit; ist es leer, wird es aus den verknüpften Anlagen bzw. dem Vorgängerbeleg gefüllt. Rechnungen zeigen die Objektadresse jetzt ebenfalls
- **Serviceauftrag: Objektadresse auf der Karte** – neue Zeile, ohne Anlagen mit Stift zum Ändern, mit Anlagen gesperrt (Schloss)
- **„Durchgeführte Arbeiten“ ist Pflicht** – in PWA, Backend und API lässt sich kein Anlagen-Eintrag ohne Text speichern (Mängel bleiben optional). Im Servicebericht erscheinen nur noch Anlagen mit Eintrag
- **Neue Dokumentvorlagen für Angebot, Auftrag und Rechnung** – `cyan_black`, `eratosthene_black`, `sponge_black` mit schwarzer Schrift wie die Dokumente des Moduls und `cyan_blue`, `eratosthene_blue`, `sponge_blue` im Dolibarr-Blau. Beide mit „Objektadresse:“ fett und ohne „Von“/„An“ und Empfängerrahmen (die Dokumente gehen per E-Mail raus); Servicebericht, Checklisten, Abnahmeprotokoll und Fertigstellungsmitteilung haben denselben Adressblock

### NEU in v6.3.1: Einheitliche Dokumente & Techniker in der Auftragsliste

- **Alle PDFs mit demselben Kopf und derselben Fußzeile** – Servicebericht, Checklisten, Abnahmeprotokoll und Fertigstellungsmitteilung haben jetzt den Briefkopf der Dolibarr-Dokumente (Logo, Titelblock mit Serviceauftrag, Auftragsnummer, Ihr Zeichen, Datum und Kundennummer, auf Seite 1 Absender und Auftraggeber mit Objektadresse) und die Dolibarr-Fußzeile mit den Firmendaten wie auf Rechnungen (Geschäftsführer, Rechtsform, Registergericht, Handelsregister, USt-IdNr.) und Seitenzahl. Kopf auf jeder Folgeseite
- **Checklisten übersichtlicher** – lange Notizen brechen in der Zeile um statt abgeschnitten zu werden, Abschnitte laufen auf der nächsten Seite mit „(Fortsetzung)“ weiter
- **Auftragsliste: richtiger Techniker** – die Spalte „Techniker“ zeigt den zugewiesenen Techniker („Beteiligter am Serviceauftrag“) statt des Erstellers und lässt sich sortieren; die Beschreibung ist standardmäßig eingeblendet. Auch die Historie in der PWA zeigt jetzt den Techniker

### NEU in v6.3.0: Outlook-Kalender, Fertigstellungsmitteilung & Anhänge wählbar

- **Outlook-Kalender** – Serviceaufträge mit Termin landen als echte Termine im Outlook-Kalender des zugewiesenen Technikers (Microsoft 365, Microsoft Graph) und werden bei Änderungen von Termin, Techniker, Objektadresse oder Status nachgezogen; für Kollegen mit Kalenderfreigabe sichtbar. Neuer Reiter „Outlook-Kalender“ in den Moduleinstellungen
- **Fertigstellungsmitteilung** – bei Montage, wenn vor Ort niemand abnahmeberechtigt ist: statt der Abnahme wird ein Schreiben an den Auftraggeber erzeugt (Fertigstellung, Nachfrist zur Abnahme, fiktive Abnahme). Briefkopf wie die Dolibarr-Dokumente, Text in den Moduleinstellungen änderbar, Vorschau in der PWA über „Fertigstellung“ 🏁
- **Abnahmeprotokoll neu gestaltet** – gleicher Briefkopf wie Angebot, Auftrag und Rechnung (Logo, Absender, Auftraggeber mit Objektadresse, Fußzeile), je Anlage ein übersichtlicher Block
- **PWA: übersichtlichere Abnahme** – oben nur „Fertigstellungsmitteilung“ oder „Abnahme durchführen“; erst mit „Abnahme durchführen“ erscheinen Inbetriebnahme, Ergebnis, Einweisung und Prüfbuch
- **E-Mail-Anhänge wählbar** – der Servicebericht ist immer dabei, Abnahmeprotokoll, Fertigstellungsmitteilung und Checklisten sind vorgewählt, hochgeladene Fotos und Videos lassen sich zusätzlich anhaken. Die interne Mängelliste wird nie angeboten
- **Videos** – in der PWA lassen sich Videos zum Auftrag hochladen und direkt in der App abspielen (auch auf dem iPhone)
- **Fix Kalender-Abo:** Termine im iPhone-Kalender waren um 1–2 Stunden verschoben, mehrtägige ganztägige Aufträge einen Tag zu kurz

### NEU in v6.2.2: Übersichtliche PWA-Einstellungen, Versionsanzeige & Anleitung in der App

- **Einstellungen in vier Bereichen** – ein Menü mit *Konto & Profil*, *Ansicht & Hinweise*, *App & Version* und *Daten* statt einer langen Seite; Zurück-Pfeil und Zurück-Geste führen zum Menü
- **Version und Updates** – App-Version, Offline-Speicher (Service Worker), Cache-Version und Version auf dem Server auf einen Blick, dazu „Nach Updates suchen“ und „Jetzt aktualisieren“ (lädt die App-Dateien neu, Aufträge und nicht synchronisierte Einträge bleiben erhalten). Gibt es eine neue Version, zeigt die Auftragsübersicht beim Öffnen einige Sekunden einen Hinweis
- **Anleitung in der App** – eine PDF-Anleitung für Techniker wird in den Moduleinstellungen (Reiter „PDF & Design“) hochgeladen und erscheint in der PWA unter *App & Version*; nach dem ersten Öffnen auch offline lesbar. Die Datei liegt nur auf dem eigenen Server, nicht im Modul

### NEU in v6.2.1: Einheitliche Spalten auf Rechnung, Angebot und Auftrag

- **Gleiche Spaltenreihenfolge** auf Rechnungs-, Angebots- und Auftrags-PDF (Vorlagen sponge, cyan, eratosthene): **Pos. | Beschreibung | Anz. | Einheit | Einzelpreis | Rabatt | USt. | Nettosumme** – Dolibarr entscheidet weiter, welche Spalten erscheinen, das Modul legt nur die Reihenfolge fest
- **Positionsspalte „Pos.“** statt „#“ (einschalten mit der Dolibarr-Einstellung `PDF_ADD_POSITION = 1`)
- **PWA:** Anlagen können bei freigegebenen oder unterschriebenen Aufträgen nicht mehr hinzugefügt oder entfernt werden; Knöpfe ohne Hintergrund im dunklen Modus behoben

### NEU in v6.2.0: Feste Objektadresse, große Wartungsaufträge & PWA-Überarbeitung

- **Objektadresse fest am Serviceauftrag** – Im Backend wird zuerst die Objektadresse festgelegt, danach können Anlagen dieser Adresse gewählt werden (auch erst später vor Ort). In der PWA ist die Adresse nicht änderbar, es werden nur Anlagen dieser Adresse angeboten – auch wenn alle Anlagen entfernt wurden, sind keine anderen Objektadressen des Auftraggebers sichtbar (wichtig für Subunternehmer)
- **Große Wartungsaufträge** (getestet mit 120 Anlagen) – Freigabe ohne Abbruch und ohne „Offline“, Fortschrittsanzeige, schnellerer Offline-Abgleich
- **Checkliste auf eigener Seite**, Checklisten-Status als Farbbalken in der Anlagenliste
- **Freigabe/Ändern** konsistent mit dem Backend, unterschriebene Aufträge können nicht wieder geöffnet werden
- **Nur ein Techniker pro Serviceauftrag** (bis mehrere Techniker unterstützt werden)

### NEU in v6.1.0: Montage, Techniker-Konten & Sicherheit

- **Montage (gelb)** als dritter Verknüpfungstyp neben Wartung und Service – eigene Buttons, Badges, Kartenmarker, Abschnitt im Serviceauftrag, Startseiten-Kachel (zwischen Wartung und Serviceaufträge) und Serviceauftrags-Liste mit Typfilter. **Inbetriebnahme/Abnahme/Abnahmeprotokoll nur noch bei Montage** (bestehende Protokolle bleiben erhalten)
- **Techniker-Konten:** Benutzergruppe „Techniker (PWA)“ per Knopf; Backend nur Kalender und Einstellungen, in der PWA nur die Aufträge, bei denen man „Beteiligter am Serviceauftrag“ ist (auch für Admins: Autor sein genügt nicht); Historie derselben Objektadresse nur lesend. Eigene 2FA über das neue totp2fa-Recht
- **Persönliches Kalender-Abo** pro Benutzer (nur zugewiesene Aufträge)
- **PWA:** Firmenname und -logo, eigene Farbe für den dunklen Modus, „Abmelden & alles zurücksetzen“, Preise nur für Admins, Wartungsübersicht nur für Konten mit Anlagen-Leserecht, „Zum Backend“-Knopf nur für Admins, Karte im dunklen Modus wieder funktionsfähig (kein CARTO-Schlüssel mehr nötig)
- **Sicherheits-Audit umgesetzt:** PWA-Token nur für aktive Benutzer, absolute Höchstdauer, Widerruf bei Passwortänderung; kurzlebige Tickets statt Token in PDF-URLs; gespeichertes XSS und Pfad-Traversal behoben; Lesezugriffe pro Auftrag/Anlage; `.htaccess`-Härtung (kein Listing, keine Downloads von Doku/SQL) und Security-Header

### NEU in v6.0.0: Objektadresse als eigenständiger Geschäftspartner

- **Objektadresse von Auftraggeber entkoppelt** – War bisher an einen Kontakt des jeweiligen Auftraggebers gebunden; ist jetzt ein eigenständiger, als "Objektadresse" geflaggter Geschäftspartner. Ein Wechsel des Auftraggebers (z.B. Metallbauer → Hausverwaltung) erfordert keine erneute Adresseingabe mehr, und dieselbe Adresse kann für mehrere Anlagen am selben Standort wiederverwendet werden
- **Standard-Auftraggeber pro Anlage** – Bleibt weiterhin an der Anlage hinterlegt und steuert den Vorschlag beim Ablegen von Angebot/Auftrag/Rechnung
- **Objektadresse-Auswahl mit Suchfunktion** – Standardmäßig nur die mit dem Auftraggeber verknüpften Objektadressen; Haken „Alle Objektadressen anzeigen" zeigt alle; gilt jetzt einheitlich in Serviceauftrag, Angebot und Auftrag (vorher nur beim Serviceauftrag vorhanden)
- **Eine Objektadresse pro Dokument** – Sobald einem Serviceauftrag/Angebot/Auftrag eine Anlage einer Objektadresse zugeordnet ist, lässt sich keine Anlage einer anderen Objektadresse mehr hinzufügen (Backend und PWA, inkl. serverseitiger Prüfung)
- **Geführte Datenmigration** – Analysebericht (`admin/objectaddress_migrate.php`) prüft vor der Migration auf Auffälligkeiten (z.B. Anlagen mit mehreren Objektadressen desselben Kontakts); einmalige, transaktionale Migration mit Sentinel-Flag
- **Alter "Objektadresse"-Kontakttyp (OBJ) vollständig abgelöst** – Bisher musste die Objektadresse teils doppelt gepflegt werden (Geschäftspartner-Stammdaten und der OBJ-Kontakt am Dokument); jetzt einzige Quelle für Servicebericht, Checkliste, Abnahmeprotokoll, Angebot/Auftrag/Rechnung-PDF, E-Mail-Textbausteine, iOS-Kalenderfeed und Serviceauftragsliste. Bestehende OBJ-Kontaktverknüpfungen bleiben in der Datenbank erhalten, werden aber nirgends mehr angeboten oder gelesen
- **PWA-Einstellungen für Techniker** – Passwort ändern (mit der tatsächlichen Dolibarr-Passwortrichtlinie als Hinweis und Mindestlänge), eigene Unterschrift hinterlegen und iOS-Kalender-Abo abrufen; bisher nur im Backend (Admin-Rechte) möglich
- **2FA direkt in der PWA einrichten** – Wenn das Modul *totp2fa* aktiv ist, können Techniker Zwei-Faktor-Authentifizierung selbst aktivieren (lokal erzeugter QR-Code ohne externen Dienst, Backup-Codes) und mit Passwort + Code wieder deaktivieren; PWA-Login fragt den Code ab
- **Neu geordnetes Backend-Menü** – Moduleinstellungen in Reiter gegliedert (Allgemein / PDF & Design / Anlagentypen / Checklisten); Serviceauftragsliste-Spalten, Mein Profil und Kalender-Abo unter eigenem Menüpunkt „Einstellungen“ (Profil und Kalender für alle Benutzer, Rest nur Admin)
- **Fix: Objektadresse in Angeboten doppelt gedruckt** – Eigene PDF-Vorlagen (`azur_objektadresse`, `cyan_objektadresse`) entfernt; Angebote nutzen jetzt wie Auftrag/Rechnung die Standardvorlage mit generischem Adress-Hook
- **Fix: Objektadresse fehlte in frischen Serviceaufträgen** – Serviceauftragsliste und Kalenderfeed lasen die Adresse über eine Tabelle, die erst bei geloggten Arbeitszeiten befüllt wird, statt über die beim Anlagen-Hinzufügen sofort gesetzte Verknüpfung
- **Fix: PWA-Checkliste PDF (403 Forbidden)** – Fehlendes `NOLOGIN`/CSRF-Ausnahme für PWA-Token-Zugriff ergänzt
- **Fix: Checkliste zeigte falsche Objektadresse** – Nutzte bisher immer den Auftraggeber statt der tatsächlichen Objektadresse der Anlage

### NEU in v5.7.0: Startseiten-Kacheln & konfigurierbare Markenfarbe

- **Wartungs-Kachel auf der Dolibarr-Startseite** – Zeigt „Offen" (fällige Wartungen, überfällige davon als oranges Badge daneben – Dolibarrs Standard-Darstellung für z.B. Rechnungen/Verträge) und „In Bearbeitung" (bereits einem laufenden Serviceauftrag zugeordnet); Klick führt direkt zur Wartungsübersicht
- **Serviceaufträge-Kachel** – Separate Kachel mit „Offen" (Entwurf) und „Freigegeben"; verlinkt auf die Serviceauftrags-Liste
- **Konfigurierbare Markenfarbe** – Eine zentrale Einstellung (Modul-Konfiguration) steuert die Primärfarbe der PWA und die Titelfarbe im Servicebericht-PDF
- **Separate PDF-Farbe (optional)** – Überschreibt die Markenfarbe nur für PDF-Titel und Anlagennummer, unabhängig von der PWA-Farbe; je ein „Zurücksetzen"-Button pro Einstellung
- **Fix: EQ-Icon-Überlappung im Hauptmenü** – Modul-PNG wurde zusätzlich zum FontAwesome-Icon als Hintergrund angezeigt (zwei überlappende Icons); behoben durch Registrierung eines reinen FontAwesome-Icons für das Hauptmenü
- Icons der neuen Kacheln sowie das Hauptmenü-Icon sind farblich abgestimmt (Orange für Equipment Manager, Türkis für Serviceaufträge – passend zu Dolibarrs eigener Farbkonvention für Interventionen)

### NEU in v5.6.1: Objektadresse-Kontakttyp fehlte bei Neuinstallation

- **Fix: Rolle „Objektadresse" fehlte bei Neuinstallation** – War bisher nur für Angebote (`propal`) in der Migrationsdatei erfasst; die Einträge für Serviceauftrag/Intervention, Auftrag, Rechnung, Vertrag und Lieferantenbestellung existierten nur auf lange laufenden Bestandsinstallationen (manuell nachgetragen), nicht aber in `sql/llx_equipmentmanager_update.sql`. Eine frische Installation hatte die Rolle daher komplett gefehlt.

### NEU in v5.6.0: PDF-Qualität & Auftragssperre

- **Dynamische Unterschrift-Position** – Unterschrift-Felder werden jetzt direkt unterhalb des letzten Eintrags platziert statt immer am Seitenende; spart Leerraum auf der letzten Seite; tatsächliche Y-Position wird als Sidecar-JSON gespeichert, damit die Kunden-Unterschrift beim Signieren exakt an der richtigen Stelle eingefügt wird
- **Fix: Servicebericht-Seitenumbruch** – Letzte Anlage sprang unnötig auf eine neue Seite wenn der Inhalt nahe der Unterschriften-Zone endete; `signatureSpace`-Reserve korrigiert (60 → 52 mm, passend zum echten Kollisions-Schwellwert bei 220 mm)
- **Fix: PDF-Vorschau immer aktuell** – PDF-Vorschau in der PWA zeigte nach Änderungen den alten Stand; Service Worker cachte `pdf_preview.php` (cache-first für `/pwa/`-Pfade); Fix: SW-Bypass für dynamische PDF-Endpunkte, PDF-Laden via `fetch()` mit `cache: 'no-store'` + Blob-URL (umgeht iOS WebKit PDF-Cache)
- **Einträge sperren bei freigegebenem Auftrag** – Ist ein Auftrag „Freigegeben" (`fk_statut ≥ 1`), sind in der PWA alle Eingabefelder deaktiviert, „Neuer Eintrag"- und „Speichern"-Buttons ausgeblendet; ein gelber Banner weist auf den gesperrten Zustand hin; API lehnt Schreibzugriffe zusätzlich mit HTTP 403 ab

### NEU in v5.5.1: PWA Stabilitäts-Hotfix & PDF-Viewer Mehrseiten-Fix

- **Fix: PDF-Viewer zeigt nur erste Seite** – iOS Safari beschränkt `<iframe>` grundsätzlich auf Seite 1 eines mehrseitigen PDFs; PDF-Viewer injiziert jetzt `<object type="application/pdf">` direkt in den Overlay (kein iframe-Nesting); Servicebericht, Checkliste, Abnahmeprotokoll und Dokument-Vorschau zeigen jetzt alle Seiten scrollbar; sw.js v27 erzwingt Cache-Neuladen
- **Fix: PWA dauerhaft offline / Spinner eingefroren** – `offlineDB.init()` konnte lautlos hängen wenn IndexedDB blockiert war oder nicht antwortete; `checkAuth()` konnte bei null-DB einen TypeError werfen der die gesamte App-Initialisierung lautlos abbrach; `tryAutoLogin()` hatte keinen Timeout und konnte bei Netzwerkproblemen ewig hängen
- **db.js: IDB-Init mit 8s Timeout** – `Promise.race()` verhindert ewiges Hängen; nach 8s wird ein `IDB_TIMEOUT`-Fehler geworfen
- **db.js: `onblocked`-Handler** – IDB-Upgrade-Blockierung durch andere Tabs wirft `IDB_BLOCKED` statt stumm zu hängen
- **db.js: `onversionchange`-Handler** – bestehende Verbindung schließt sich automatisch wenn ein anderer Tab eine neuere DB-Version öffnet (verhindert gegenseitiges Blockieren)
- **db.js: Null-Guards** – alle CRUD-Methoden prüfen `this.db !== null` und geben sichere Standardwerte zurück statt TypeError zu werfen
- **app.js: try-catch um `checkAuth()`** – stille Einfrierung wird als Fehlermeldung mit Reload-Button angezeigt
- **app.js: AbortController in `tryAutoLogin()`** – 10s Timeout verhindert ewiges Warten bei Netzwerkproblemen
- **sw.js: v26** – frische Caches für neue Fixes

### NEU in v5.5.0: HTTPS-Fixes & PDF-Viewer

- **Fix: PWA permanent offline via HTTPS** – der Reverse Proxy cachte `sw.js` mit `max-age` und ignorierte `Cache-Control`-Header von Apache; Proxy-Caching deaktiviert; `sw.js` wird jetzt korrekt mit `no-cache, no-store, must-revalidate` ausgeliefert
- **Fix: Font Awesome Icons fehlen auf HTTPS** – NPM-Cache filterte CORS-Header (`Access-Control-Allow-Origin: *`) für Webfonts heraus; behoben zusammen mit dem Proxy-Caching-Fix
- **Fix: PDF-Viewer Skalierung auf iOS 26** – `<embed>` wird unter iOS 26 nicht mehr unterstützt; iOS PDF-Viewer rendert PDFs immer in natürlicher Breite (A4 = 595px) unabhängig von der iframe-Breite; PDF-Embed-Wrapper setzt inneren iframe auf 595px und skaliert per `transform: scale(deviceWidth/595)` auf Gerätebreite
- **Fix: TOTP-Feld fehlt auf HTTPS** – Login-Injektion via jQuery `.clone()` kopierte eingebetteten `<script nonce="...">` des Passwort-Toggles; auf HTTPS schlug die DOM-Injektion lautlos fehl; auf Vanilla-JS `createElement` umgeschrieben (TOTP-Modul v1.4.4)
- **Fix: mod_headers** – Apache-Modul `mod_headers` auf CT 100 und CT 104 aktiviert für `.htaccess`-Header-Direktiven
- **Fix: PDF-Dokumente „File not found"** – `pdf_proxy.php` suchte Dateien direkt unter `DOL_DATA_ROOT` ohne `ficheinter/`-Unterverzeichnis; `modulepart`-zu-Verzeichnis-Mapping ergänzt, `ficheinter/` als Standard-Subverzeichnis gesetzt
- **Fix: PDF-Viewer verlangt Dolibarr-Login** – `pdf_preview.php` und `acceptance_protocol.php` fehlte `NOLOGIN`; Dolibarr leitete auf Login-Seite um; `define('NOLOGIN', '1')` ergänzt + `$user->getrights()` nach Token-Authentifizierung damit Berechtigungsprüfung korrekt funktioniert

### NEU in v5.4.2: PWA Auto-Login & Session-Fix

- **Multi-Device-Token** – Login auf Desktop/neuem Browser löscht nicht mehr den Token anderer Geräte; jedes Gerät behält seinen eigenen gültigen Token
- **Rolling Token-Erneuerung** – Token-Gültigkeit wird bei jeder Nutzung automatisch um 90 Tage verlängert; läuft nur noch ab nach 90 Tagen kompletter Inaktivität
- **Auth-Expired-Banner** – Sitzungs-Ablauf wird jetzt sichtbar angezeigt (roter Banner mit Anmelde-Link); bisher wurde „Online" ohne Sync angezeigt ohne Hinweis
- **Foreground-Sync** – Beim Wechsel in den Vordergrund nach >5 Minuten Pause wird automatisch ein Sync ausgelöst (auch wenn App bereits „Online" war)

### NEU in v5.4.1: Wartungsübersicht-Fix

- **Wartungsübersicht PWA** – Anlagen die in diesem Jahr gewartet wurden erscheinen bei 12-Monaten-Filter korrekt als „Fällig 2027"; SW-Cache-Bypass über Query-Param (`?v=5.4.2`) verhindert Ausliefern alter JS-Versionen

### NEU in v5.4.0: PWA-Verbesserungen & E-Mail

- **Karte Dark Mode** – Automatischer Wechsel auf CartoDB Dark Matter Kacheln; Popup zeigt Objektname statt Kundenname
- **Auftragsliste** – Kompakteres Kartendesign: Objektname oben, Adresse + Kunde/Datum klein darunter; kein Abschneiden langer Namen mehr
- **Info-Header** – Auftraggeber als erster Abschnitt; Reihenfolge überarbeitet; „Interne Anmerkung" statt „Private"
- **Einstellungen** – Kopfleiste mit Zurück-Pfeil und Home-Button; kompakteres Layout; Backend-Button nur noch hier
- **Sync per Badge** – Klick auf Online/Offline-Badge löst Synchronisation aus; separater Reload-Button entfernt
- **E-Mail – Anhänge wählbar** – Servicebericht, Checkliste und Abnahmeprotokoll als einzeln abwählbare Checkboxen im E-Mail-Modal
- **E-Mail – HTML-Bearbeitung** – E-Mail-Body in `contenteditable`-Div; Formatierung bleibt beim Bearbeiten erhalten
- **Bugfixes** – Wartungsübersicht Januar/März-Fehler behoben; Abnahmeprotokoll-Anhang im E-Mail-Versand ergänzt

### NEU in v5.3.0: Preislisten

- **Zwei konfigurierbare Preislisten** – „Verrechnungssätze" (Stundensatz, Anfahrt etc.) und „Wartungspreise" als eigenständige Untermenüpunkte in der Seitenleiste
- **Positionen aus Produktkatalog** – Leistungen direkt aus dem Dolibarr-Produktkatalog auswählen; Bezeichnung, Beschreibung und Einheit werden automatisch übernommen (AJAX)
- **Dauerhaft gespeichert** – Positionen werden in der Datenbank gespeichert und sind jederzeit bearbeitbar; Reihenfolge per Pfeil-Buttons änderbar
- **PDF Vorschau** – Preisliste als PDF im Browser öffnen (Titelbalken mit Monat/Jahr, AGB-Text aus Dolibarr-Konstante `INVOICE_FREE_TEXT` im Footer)
- **PDF erstellen & speichern** – Aktuelle Preisliste archivieren; gespeicherte Versionen mit Datum und Ersteller jederzeit abrufbar (Vorschau + Download)
- **Kunden-Preisliste** – Individuelle PDF mit Kundenauswahl und Rabatt in Prozent; klassisches Brieflayout mit Kundenadresse links, Firmenadresse rechts; Sonderkonditionen farbig hervorgehoben
- **Kunden-PDFs archivierbar** – Auch kundenspezifische Preislisten können gespeichert werden; Archivtabelle zeigt Kunde, Rabatt, Ersteller und Datum
- **DB-Migration** – Neue Tabellen `llx_equipmentmanager_pricelist_item` und `llx_equipmentmanager_pricelist_archive` (SQL: `sql/llx_equipmentmanager_v5.3.0_pricelist.sql`, `sql/llx_equipmentmanager_v5.3.0_pricelist_archive.sql`)

### NEU in v5.2.4: Zeitraum-Eingabe für Arbeitseinträge

- **Von/Bis-Uhrzeit** – Arbeitseinträge können statt einer Dauer (Stunden/Minuten) alternativ als Zeitraum eingegeben werden (z.B. „Von 12:00 bis 14:00 Uhr")
- **Toggle Dauer/Zeitraum** – Umschalter zwischen beiden Eingabemodi in PWA und Backend
- **Automatische Berechnung** – Dauer wird automatisch aus Start- und Endzeit berechnet; Mitternachtsüberschreitung wird korrekt behandelt
- **Live-Vorschau** – In der PWA wird die berechnete Dauer sofort beim Eingeben angezeigt
- **PDF-Anzeige** – Zeitraum-Einträge erscheinen im Servicebericht-PDF als „12:00 – 14:00 Uhr (2 Std.)" statt nur „2 Std."
- **DB-Migration** – Neue Spalten `work_start_time` und `work_end_time` in `llx_equipmentmanager_intervention_detail` (SQL: `sql/llx_equipmentmanager_v5.2.4_work_time_range.sql`)

### NEU in v5.2.3: Servicebericht-PDF-Header

- **Ihr Zeichen** – Kundenreferenz (`ref_client`) wird im Servicebericht-PDF oben rechts angezeigt (nur wenn gesetzt)
- **Auftragsnummer** – Verknüpfte Auftragsnummer wird ebenfalls im PDF-Header oben rechts angezeigt (nur wenn verknüpft)

### NEU in v5.2.2: Zeitzone & Kalender-Bugfixes

- **Ganztägige Einträge im iPhone-Kalender** – ICS-Feed gibt jetzt korrektes RFC-5545-Format aus (`DTSTART;VALUE=DATE:YYYYMMDD`); iPhone zeigt „Ganztägig" statt „0:00 – 23:59"
- **Zeitzone-Fix** – Alle Kalendereinträge zeigten +2 Stunden Versatz; Serverzeit (Europe/Berlin) wird nun korrekt gesetzt (`MAIN_SERVER_TZ`)
- **Ganztägige Einträge in Serviceauftragsliste** – Zeigten fälschlicherweise „02:00 – 01:59 (2 Tage)"; Erkennung jetzt zeitzonenunabhängig über Rohstring-Auswertung
- **Kraftmessung in Serviceauftragsliste** – Schließ-/Öffnungskraft mit Grenzwert-Indikator (400 N, DIN EN 12453) auch in der Übersichtsliste sichtbar
- **Freigegebene Aufträge im Tab „Abrechnen"** – Aufträge mit Status „Freigegeben" (fk_statut=1) werden jetzt korrekt im Abrechnungs-Tab angezeigt
- **Überfällige Wartungen** – Vorschau auf maximal 3 Monate begrenzt; „Erledigt"-Prüfung ebenfalls auf 3 Monate erweitert

### NEU in v5.2: Terminplanung & iOS-Kalender

- **Termin bearbeiten** – Start- und Enddatum/-uhrzeit eines Serviceauftrags direkt in der Übersichtsliste und in der PWA bearbeitbar; funktioniert auch nach Dolibarr-Freigabe (Direkt-SQL-Update)
- **Ganztägig-Option** – Termin als ganztägig markieren; setzt automatisch 00:00–23:59
- **Termin-Spalte konfigurierbar** – Spalte „Termin" in der Serviceauftragsliste kann in den Admin-Einstellungen ein-/ausgeblendet werden
- **PWA Terminanzeige** – Termin wird im Info-Header des Auftrags angezeigt (Start & Ende, Ganztägig-Erkennung)
- **PWA Termin bearbeiten** – Neues Modal in der PWA zum Bearbeiten des Termins mit Datum/Uhrzeit und Ganztägig-Toggle
- **iOS-Kalender-Feed** – Neuer ICS/WebCal-Feed (`calendar.php`) zum Abonnieren offener Serviceaufträge im iOS-Kalender oder jeder anderen Kalender-App
- **Kalender-Authentifizierung** – Token-basierter Zugriff (`EQUIPMENTMANAGER_CAL_SECRET`); Token wird in der Admin-Einrichtungsseite generiert und angezeigt
- **Kalender-Inhalt** – Zusammenfassung: Auftragsnummer + Objektadresse-Name (Fallback: Adresse, dann Kundenname); Ort aus Objektadresse; Notiz aus Auftragsbeschreibung

### NEU in v5.1: Tortypen, Abnahmeprotokoll-Verbesserungen & Bugfixes

- **4 neue Tortypen** – Schwenkflügeltor, Schiebetor, Sektionaltor, Schwingtor (gate_swing/sliding/sectional/upandover) mit vollständigen Wartungschecklisten (DIN EN 12453)
- **Kraftmessung** – Schließ- und Öffnungskraftmessung als numerischer Eingabetyp in Checkliste und PDF
- **Abnahme mit Mängeln** – Neue dritte Abnahme-Variante: Abnahme erfolgt, aber mit dokumentierten Mängeln; Datum + Mängelliste im Protokoll
- **Abnahmeprotokoll Textwrapping** – Lange Bemerkungen/Mängeltexte brechen nun korrekt um (MultiCell, dynamische Boxhöhe)
- **Kraftmessung in Checklisten-PDF** – Numerische Prüfwerte werden jetzt korrekt im PDF dargestellt
- **Mängel-Fotos** – Fotos bleiben beim Bearbeiten eines Eintrags erhalten (saveItemResult schreibt Photo nur wenn explizit übergeben)
- **Serviceauftragsliste** – Standardmäßig Tab "Offen" beim Öffnen; "Alle" an letzter Position
- **Leistungsdatum-Fix** – Position auf Rechnungen mit mehreren verlinkten Objekten korrekt berechnet

### NEU in v5.0: E-Mail-Versand, Checklisten-PDF & Anlagetyp-Felder

- **E-Mail nach Unterschrift** – Nach der Kundenunterschrift öffnet sich automatisch ein E-Mail-Modal; Servicebericht und kombinierte Checklisten-PDF werden automatisch angehängt
- **E-Mail CC/BCC** – CC-Feld im Modal, BCC automatisch mit Techniker-E-Mail vorausgefüllt
- **Body-Vorschau** – E-Mail-Text aus Dolibarr-Vorlage mit Substitutionsvariablen vorschaubar und editierbar (Beta)
- **Neue Substitutionsvariablen** – `__FICHINTER_DATE__` (Freigabedatum), `__ORDER_DATE__` (Auftragsdatum) für E-Mail-Vorlagen
- **Typ-spezifische Anlagefelder** – Eigene Felder pro Anlagentyp: Akku-Info für Brandschutztüren/RWA/RWS, Rauchmelder-Anzahl, Brandschutz Ja/Nein für Drehtüranlagen
- **Anlagenfelder in PWA** – Akku und Rauchmelder-Felder direkt in der PWA sichtbar und editierbar
- **Anlage aus Serviceauftrag entfernen** – Anlagen können in der PWA aus dem Auftrag entfernt werden; Entfernung wird gesperrt solange Einträge existieren
- **Bulk-Anlagenerstellung** – Neue Seite zur Massenanlage von Geräten für einen Kunden inkl. Wartungsvertrag-Pflichtfeld
- **Checklisten-PDF überarbeitet** – 2-Spalten-Layout, Objektadresse im Header, kompakte Equipment-Box (Anlage/Standort, Hersteller/Bezeichnung, optionale Akku/Rauchmelder-Zeilen)
- **Serviceauftragsliste** – Neue deduplizierte Liste unter eigenem Menüpunkt; konfigurierbare Spalten, Objektadresse-Spalte, Status-Sortierung
- **Statistik** – Neuer Statistik-Link im Serviceaufträge-Menü
- **Dark Mode** – Anlagentyp-Badges korrekt im Dark Mode dargestellt

### NEU in v4.8: PWA PDF-Viewer & Offline-Stabilität

- **In-App PDF-Viewer** - PDFs (Servicebericht, Checkliste, Abnahmeprotokoll, Dokumente) öffnen direkt in der PWA mit Zurück-Button — kein Verlassen der App mehr nötig
- **Fit-to-Width** - PDFs werden automatisch auf Displaybreite skaliert (besonders iOS)
- **Dark Mode im PDF-Viewer** - Viewer-Header und Hintergrund folgen dem App-Theme
- **Offline-Recovery** - Zuverlässige Erkennung von Service Worker Fake-200 Antworten; automatischer Session-Refresh bei abgelaufener PHP-Session (401)
- **Manueller Sync** - Sync-Button versucht erst Verbindungsaufbau bevor Sync gestartet wird
- **Cache leeren** - Neuer Button in Einstellungen löscht alle Offline-Daten (Login-Daten bleiben erhalten), auch für iOS nutzbar
- **Login-Redirect** - Nach Cache-Leerung führt der Login zur PWA-Einstellungsseite statt ins Backend
- **Abnahmeprotokoll-Filter** - Protokoll zeigt nur die ausgewählte Anlage (nicht alle); Filter auf `commissioning_done = 1 OR acceptance_done = 1`
- **PROV-Datei-Bereinigung** - Alte `PROV*.pdf` Abnahmeprotokolle werden nach Auftragsfreigabe automatisch gelöscht
- **PDF: Öffentliche Anmerkung entfernt** - `note_public` wird nicht mehr im Servicebericht-PDF gerendert (verhinderte Layout-Fehler)
- **Objektadresse:** - Label mit Doppelpunkt in allen PDF-Dokumenten (Servicebericht, Angebot, Rechnung, Auftrag)

### NEU in v4.5: Inbetriebnahme- & Abnahmeprotokoll

- **Abnahmeprotokoll PDF** - Professionelles Protokoll für Inbetriebnahme und Abnahme
- **Zwei-Spalten-Layout** - IBN und Abnahme nebeneinander pro Anlage
- **Automatische Generierung** - PDF wird beim Unterschreiben automatisch erstellt
- **Email-Anhang** - Protokoll wird automatisch an Emails angehängt
- **Checklisten-PDF** - Wird ebenfalls automatisch beim Abschluss generiert
- **Einheitliches Design** - Logo, Header und Adressen-Box wie Checklisten
- **Unterschriften** - Techniker- und Kundenunterschrift im Protokoll
- **Signer-Name** - Name des Unterschreibenden wird gespeichert und angezeigt

### NEU in v4.4: Anlagen in Angeboten & Aufträgen

- **Equipment-Tab in Angeboten** - Anlagen direkt im Angebot verknüpfen
- **Equipment-Tab in Aufträgen** - Anlagen im Auftrag verwalten
- **Automatische Übernahme** - Anlagen werden von Angebot → Auftrag → Serviceauftrag übernommen
- **Copy-Button** - Anlageninfos mit einem Klick in die Zwischenablage kopieren
- **Wartung/Service-Unterscheidung** - Separate Kennzeichnung der Arbeitsart

### NEU in v4.3: Freitext-Material

- **Freitext für Mängel-Material** - Material ohne Produktauswahl erfassen
- **Toggle Produkt/Freitext** - Umschalten zwischen Produktsuche und Freitext
- **Offline-Support** - Freitext-Material wird lokal gespeichert und später synchronisiert
- **Backend & PWA** - In beiden Oberflächen verfügbar

### NEU in v4.2: Mängel-Fotos & Dokumentation

- **Mängel-Fotos** - Fotos für Checklisten-Punkte und Service-Einträge
- **Interner Mängelbericht** - Neues PDF mit Objektadresse, Anlagennummer und Fotos
- **Mängel-Materialien** - Material für Mängelbeseitigung erfassen
- **Allgemeine Arbeiten** - Service-Einträge ohne Anlagenbezug
- **Clickable Adressen** - Adressen in PWA öffnen Maps-App
- **Foto-Zuschnitt** - Bilder in PWA zuschneiden

### NEU in v3.0: Checklisten-System

- **Wartungs-Checklisten** - Vordefinierte Checklisten pro Anlagentyp
- **Abschnitte & Prüfpunkte** - Strukturierte Prüflisten mit OK/Mangel/N/A Bewertung
- **Kommentare** - Anmerkungen pro Prüfpunkt
- **PDF-Export** - Checklisten-Ergebnisse im Servicebericht-PDF
- **PWA-Integration** - Checklisten mobil ausfüllen (offline-fähig)
- **Wartung/Service Unterscheidung** - Checklisten nur bei Wartung, nicht bei Service

### NEU in v4.0: Gesamt-PDF & Checklisten-Editor

- **Gesamt-PDF** - Alle Serviceberichte in einem PDF exportieren
- **Checklisten-Editor** - Vorlagen direkt im Admin-Bereich bearbeiten
- **E-Mail-Anhänge** - Signierte PDFs & Checklisten automatisch an E-Mails anhängen
- **Verbesserte PDF-Ausgabe** - Besseres Layout für Checklisten und Signaturen

### NEU in v4.1.1: Objektadresse in Angeboten

- **Objektadresse im PDF** - Angebote zeigen die Objektadresse unterhalb der Kundenadresse
- **Kontakttyp OBJ** - Nutzt den bestehenden "Objektadresse" Kontakttyp
- **Automatische Integration** - Funktioniert mit allen Standard-PDF-Templates (Cyan, Azur, etc.)
- **Keine Template-Änderung nötig** - Hook-basierte Lösung für maximale Kompatibilität

### v4.1: PWA-Statusfilter & Offline-Verbesserungen

- **Status-Tabs** - Auftragsübersicht mit Offen/Freigegeben/Erledigt Filtern
- **Zeitraum-Auswahl** - Erledigte Aufträge nach Zeitraum filtern (30 Tage, 3/6/12 Monate)
- **Besseres Offline-Caching** - Alle Anlagen für alle Aufträge offline verfügbar
- **Auto Re-Login** - Verbesserte Session-Wiederherstellung bei Ablauf
- **Foto-Komprimierung** - Automatische Bildkomprimierung vor Upload
- **Duplikat-Bereinigung** - Admin-Funktion zur Bereinigung doppelter Checklisten-Einträge

### v3.1: PWA-Verbesserungen & Dark Mode

- **Multi-Select Equipment** - Mehrere Anlagen gleichzeitig verknüpfen
- **Wartung/Service Badge** - Klare visuelle Unterscheidung
- **Dark Mode Fixes** - Vollständige Dark Mode Kompatibilität im Backend
- **Admin Cleanup** - Debug-Code entfernt, optimierte Setup-Seite

### Progressive Web App (PWA)

- **Mobile Offline-App** - Serviceberichte direkt vor Ort erfassen
- **Checklisten mobil** - Wartungschecklisten auf dem Smartphone ausfüllen
- **Installierbar** - Als App auf Smartphone/Tablet installieren
- **Offline-fähig** - Arbeiten ohne Internetverbindung, automatische Synchronisation
- **Multiple Einträge** - Mehrere Arbeitseinträge pro Anlage
- **Dark Mode** - Hell/Dunkel/Auto-Modus

### Kernfunktionen

- **Wartungs-Dashboard** - Fällige Wartungen auf einen Blick, gruppiert nach Standort
- **Automatische Nummerierung** - Equipment-Nummern (A000001, A000002, ...) automatisch oder manuell
- **Objektadressen** - Separate Lieferadressen pro Anlage für optimale Tourenplanung
- **Serviceauftrag-Integration** - Zweistufig: Wartung/Service mit automatischer Status-Synchronisation
- **Wartungs-Historie** - Vollständige Dokumentation aller Arbeiten mit Link zu Serviceaufträgen
- **PDF-Export** - Professionelle Serviceberichte mit Equipment-Details, Checklisten und Signaturen

### Equipment-Typen

Drehtürantrieb | Schiebetürantrieb | Brandschutztür | Türschließer | Feststellanlage | RWS | RWA | Schwenkflügeltor | Schiebetor | Sektionaltor | Schwingtor | Sonstige

-----

## Installation

```bash
# 1. Download
cd /var/www/dolibarr/htdocs/custom
git clone https://github.com/Gerrett84/dolibarr_equipmentmanager.git equipmentmanager

# 2. Berechtigungen
chown -R www-data:www-data equipmentmanager
chmod -R 755 equipmentmanager

# 3. In Dolibarr aktivieren
# Setup -> Modules -> Equipment Manager -> Activate
```

**Voraussetzungen:** Dolibarr 16.0+, PHP 7.4+, MySQL/MariaDB

-----

## PWA (Mobile App)

### Zugriff

- **In Dolibarr:** Klick auf Home-Icon in der Top-Bar -> "Service Report PWA"
- **Direkt:** `https://ihr-dolibarr.de/custom/equipmentmanager/pwa/`

### Installation als App

1. PWA im Browser öffnen
2. **iOS:** Teilen -> "Zum Home-Bildschirm"
3. **Android:** Menü -> "App installieren"

### Funktionen

- Serviceaufträge anzeigen und bearbeiten
- Equipment mit Arbeitseinträgen dokumentieren
- Wartungs-Checklisten ausfüllen
- Material erfassen
- Kundenunterschrift vor Ort
- Dokumente hochladen (Fotos)
- Offline arbeiten

-----

## Schnellstart

### Equipment anlegen

1. **Equipment Manager -> Neue Anlage**
2. Ausfüllen: Nummer (auto), Typ, Kunde, Objektadresse, Wartungsmonat
3. Erstellen

### Wartung planen

1. **Wartungs-Übersicht** zeigt fällige Wartungen (1 Monat Vorlauf)
2. **Serviceauftrag** erstellen -> Tab "Equipment" -> Als "Wartung" verknüpfen
3. Nach Erledigung: Equipment verschwindet automatisch

### Checkliste ausfüllen

1. Serviceauftrag -> Tab "Servicebericht"
2. Equipment auswählen (nur bei Wartung wird Checkliste angezeigt)
3. Prüfpunkte bewerten: OK / Mangel / N/A
4. Bei Mängeln: Kommentar hinzufügen
5. Speichern

### Servicebericht mit PWA

1. Serviceauftrag in PWA öffnen
2. Equipment auswählen
3. Checkliste ausfüllen (bei Wartung)
4. Arbeitseinträge hinzufügen
5. Material erfassen
6. Kundenunterschrift holen
7. Speichern & Freigeben

-----

## Changelog

### v6.4.0 (2027-01-01)

> **Update-Hinweis:** Modulordner ersetzen, das Modul **einmal aus- und wieder einschalten** (neuer Trigger und Reiter) und auf den Geräten die PWA einmal online öffnen.

- Angebot, Auftrag, Serviceauftrag: gleiche Felder in gleicher Reihenfolge (Auftragsart, Objektadresse, Ansprechpartner Auftraggeber und vor Ort, Techniker, Pauschalauftrag), auch im Anlegeformular
- Serviceauftrag: Servicebericht auf der ersten Seite, Eingabeblock für Arbeitszeilen ausgeblendet, „Freigeben“ auch ohne Zeilen
- Reiter „Anlagen“ mit Anzahl, neue Reihenfolge, „Neue Anlage“ aus Beleg und Servicebericht
- Auftragsart änderbar bei Entwurf oder ohne Anlagen; Spalte in der Serviceauftragsübersicht (abschaltbar)
- „Zurück zu …“-Link; Wartungsübersicht und Karte öffnen im selben Tab

### v6.3.10 (2026-12-30)

> **Update-Hinweis:** Modulordner ersetzen und auf den Geräten die PWA einmal online öffnen (Cache v101). Das Modul muss nicht neu eingeschaltet werden.

- Sicherheit: Zugriff auf Einträge, Material, Fotos und Checklisten nur noch für zugewiesene Aufträge
- Sicherheit: als Foto werden nur noch Bilddateien angenommen und angezeigt
- Sicherheit: Ausgaben im Backend maskiert; Dateien des Moduls und die Liste der Objektadressen nur noch für Berechtigte
- Freigegebene Aufträge: Material, Fotos, Checklisten und Dokumente lassen sich in der App nicht mehr ändern oder löschen; unterschriebene nicht erneut unterschreiben

### v6.3.9 (2026-12-30)

> **Update-Hinweis:** Modulordner ersetzen und auf den Geräten die PWA einmal online öffnen (Cache v100). Das Modul muss nicht neu eingeschaltet werden.

- Kalender-Feed: erledigte Aufträge (12 Monate) mit ✓; lange Zeilen trennen keine Umlaute mehr
- Sicherheit: Sitzungen der App prüfen Kontostatus, Gültigkeitszeitraum und Sitzungsende nach Passwortänderung wie das Backend

### v6.3.8 (2026-12-29)

> **Update-Hinweis:** Modulordner ersetzen, das Modul einmal aus- und wieder einschalten (registriert die neuen Hooks) und auf den Geräten die PWA einmal online öffnen (Cache v99). 2FA-Pflicht und Nur-App-Konten sind nach dem Update **aus** und werden in den Einrichtungsseiten eingeschaltet.

- Einstellung `EQUIPMENTMANAGER_APP_ONLY_GROUPS`, Hooks `updateSession`/`afterLogin`; Admins sind nie gesperrt
- API antwortet nach Ablauf der 2FA-Frist mit `totp2fa_required`; Dokumentseiten ebenso gesperrt
- Tabelle `equipmentmanager_login_fail` (wird bei Bedarf angelegt); gilt für Anmeldung, Passwortwechsel und 2FA-Abschalten in der PWA

### v6.3.7 (2026-12-29)

> **Update-Hinweis:** Modulordner ersetzen, das Modul einmal aus- und wieder einschalten (legt das Feld „Auftragsart“ und das neue Recht an) und auf den Geräten die PWA einmal online öffnen (Cache v98). Das Recht „Zusatzaufträge in der PWA anlegen“ den eigenen Technikern geben; Admins haben es immer.

- Extrafeld `equipmentmanager_order_type` (Angebot, Auftrag, Serviceauftrag), `lib/order_type.lib.php`, Trigger `OrderType`; ältere Aufträge mit gemischten Arten bleiben unverändert
- API `followup-order`; Recht `equipmentmanager pwa followup`
- API-Sperre bei `force_pass_change`
- Outlook-Termin zeigt Kurzbeschreibung und öffentliche Anmerkung

### v6.3.6 (2026-12-28)

> **Update-Hinweis:** Modulordner ersetzen, das Modul einmal aus- und wieder einschalten (legt das Feld „Pauschalauftrag“ an) und auf den Geräten die PWA einmal online öffnen (Cache v97). Bestehende offene Aufträge gelten nicht als pauschal und verlangen Zeiten.

- Einstellung `EQUIPMENTMANAGER_PWA_TIME_MODE` (`both`/`duration`/`range`), Extrafeld `equipmentmanager_flat_rate` am Serviceauftrag
- API `new-equipment`; Tabelle `llx_equipmentmanager_new_equipment` entsteht beim ersten Anlegen; neue Anlagen stehen auf „Kein Vertrag“
- Reine PWA-Konten (`eqmUserIsTechnicianOnly`): kein Mail-Versand, Token nach Dolibarr-Anmeldung; Rechte werden auch bei Session-Anmeldung geladen
- `EqmPdfLayout` für die Vorlagen `_black`/`_blue`

### v6.3.5 (2026-12-27)

> **Update-Hinweis:** Modulordner ersetzen und auf den Geräten die PWA einmal online öffnen (Cache v87). Das Modul muss nicht aus- und wieder eingeschaltet werden. Der §13b-Hinweis braucht im Dolibarr-Wörterbuch „MwSt.-Sätze“ einen Satz mit 0 % und dem Code `13B`; das Leistungsdatum von Hand braucht die Dolibarr-Konstante `INVOICE_POINTOFTAX_DATE`.

- PWA: die Kartenansicht filtert mit `getInterventionStatus()` wie die Liste statt nur nach dem Dolibarr-Status
- PDF: der Satz nach § 14a Abs. 5 UStG wird nur beim Erzeugen an die öffentliche Notiz angehängt, in der Datenbank ändert sich nichts
- Rechnungs-PDF: manuelles Leistungsdatum gewinnt, es bleibt genau eine Zeile; der Wert wird bei der Sammelerzeugung je Dokument zurückgesetzt

### v6.3.4 (2026-12-19)

> **Update-Hinweis:** Modulordner ersetzen und auf den Geräten die PWA einmal online öffnen (Cache v86). Für den neuen Menüpunkt **EQ → Anleitung** und die Kontaktrolle **„Ansprechpartner vor Ort“** das Modul einmal aus- und wieder einschalten. Ohne das funktionieren Fußzeile, GiroCode und Ansprechpartner trotzdem; der Ansprechpartner vor Ort kommt dann nur aus dem einzigen Kontakt der Objektadresse. Bankzeile und GiroCode unter *Moduleinstellungen → PDF & Design* einschalten. Für den Zahlungsblock auf Rechnungen in *Einstellungen → Module → Rechnungen* das Standard-Bankkonto wählen; die Dolibarr-eigene Option für den EPC-QR-Code bleibt aus, sonst erscheint er doppelt.

- `EqmOrderContacts` (neu): `forServiceOrder()` liefert Auftraggeber- und Vor-Ort-Kontakt (dieselbe Person nur einmal, als Vor-Ort-Kontakt); nur aktive Kontakte. Rolle `EQMONSITE` (`c_type_contact`, fichinter/external) per `ensureOnsiteRole()` in `init()` und `llx_equipmentmanager_update.sql`
- `EqmPdfHead::drawContacts()` zeichnet die Zeilen unter dem Kopf (Servicebericht, Abnahmeprotokoll; nicht die Fertigstellungsmitteilung)
- API: Serviceauftragsliste mit Feld `contacts` (`client`/`onsite`: Name, Telefon, Mobil)
- `EqmPdfFooter::bankLine()`/`drawBankLine()` (Konstante `EQUIPMENTMANAGER_PDF_FOOTER_BANK` = Bankkonto-ID; geschlossene Konten und Konten ohne IBAN werden übergangen)
- `pdf_sponge_black::drawInfoTable()`: GiroCode aus `buildEPCQrCodeString()` (IBAN/BIC ohne Leerzeichen) rechts neben „Zahlung per Überweisung“, Konstante `EQUIPMENTMANAGER_PDF_EPC_QR`
- `manual.php` + `eqmBackendManualFile()`: Ablage `documents/equipmentmanager/manual/anleitung_backend.pdf` (nicht im Repository); Menüeintrag mit Leserecht Serviceaufträge oder Anlagen
- `Equipment::ensureInterventionAddressTable()` prüft zuerst per `SHOW TABLES`: das `CREATE TABLE IF NOT EXISTS` beendete offene Transaktionen

### v6.3.3 (2026-12-18)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig – und auf den Geräten die PWA einmal online öffnen (Cache v85). Keine Datenbankänderung.

- `Equipment::sqlDueMonth()` liefert den Fälligkeitsmonat im richtigen Jahr: diesen oder nächsten Monat (im Dezember also Januar des Folgejahres), im Januar den Dezember des Vorjahres, sonst den Wartungsmonat im selben Jahr; bei halbjährlichen Anlagen zählt der zweite Monat, wenn er dieser oder der nächste ist
- `Equipment::sqlMaintenanceDone()`: erledigt = abgeschlossener Wartungsauftrag (Freigabedatum) oder Datum der letzten Wartung von einem Monat vor bis drei Monate nach dem Fälligkeitsmonat, mit echten Daten statt Jahr und Monat. Genutzt von Wartungsübersicht (Liste und Kachel „Erledigt“, die vorher nur Monat und Vormonat zählte), Startseiten-Kachel, Kalender (vorher: nur Aufträge, die genau im angezeigten Monat freigegeben wurden), Karte (vorher: irgendein Auftrag im Jahr) und PWA-API
- PWA-Wartungsansicht: Status und „Fällig <Jahr>“ nach dem Fälligkeitsjahr aus der API (neues Feld `due_year`)
- Offener Wartungsauftrag einheitlich `fk_statut IN (0, 1, 2)` (Entwurf, freigegeben, unterschrieben)

### v6.3.2 (2026-12-17)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig – und auf den Geräten die PWA einmal online öffnen (Cache v84). Das Feld „Objektadresse“ wird beim ersten Seitenaufruf nach dem Update angelegt; bestehende Angebote und Aufträge mit Anlagen bekommen dabei die Adresse ihrer Anlage eingetragen. Die neuen Vorlagen unter *Einstellungen → Module → Angebote / Aufträge / Rechnungen* aktivieren und als Standard setzen. Ob die USt-IdNr. des Kunden in der Adresse steht, regelt die Dolibarr-Option „Umsatzsteuer-ID ausblenden“ (*Einstellungen → PDF*) – jetzt auch bei Belegen mit Objektadresse.

**Objektadresse**
- Neues Extrafield `eqm_object_address` (Auswahl der als Objektadresse markierten Partner) auf Angebot, Auftrag und Rechnung, auch nach der Freigabe änderbar; Dolibarr übernimmt es beim Umwandeln. Angelegt per `Equipment::ensureDocumentAddressFields()` beim Einschalten des Moduls und einmalig beim ersten Seitenaufruf (`EQUIPMENTMANAGER_DOC_ADDRESS_FIELD`)
- Ermittlung: Feld → verknüpfte Anlagen → Vorgängerbeleg (Auftrag: Angebot; Rechnung: Serviceauftrag, Auftrag, Angebot). Was gefunden wird, landet im Feld, damit Karte, Anlagen-Reiter und PDF dasselbe zeigen
- Anlagen-Reiter von Angebot und Auftrag: „Als Objektadresse festlegen“ / „Ändern“ ohne Anlage; Anlagen einer anderen Objektadresse werden abgelehnt
- Serviceauftrag-Karte: Zeile „Objektadresse“ (Stift ohne Anlagen, Schloss mit Anlagen), speichert über denselben Weg wie der Anlagen-Reiter
- PDF-Hook `pdf_build_address`: die Kundenadresse baut jetzt Dolibarr selbst (USt-IdNr., Land, Zusatzangaben nach Einstellung), das Modul hängt nur die Objektadresse an. Vorher fehlte die USt-IdNr., sobald eine Objektadresse gedruckt wurde

**Einträge und Servicebericht**
- „Durchgeführte Arbeiten“ ist Pflicht: PWA (Stern, rote Markierung, Hinweis; nur Leerzeichen gelten als leer), Backend-Formular (Browser- und Serverprüfung) und API (HTTP 400)
- Servicebericht-PDF: Anlagen ohne Eintrag werden nicht mehr gedruckt

**Dokumentvorlagen**
- `pdf_cyan_black`, `pdf_eratosthene_black`, `pdf_sponge_black` und die `_blue`-Varianten erben von den Dolibarr-Vorlagen und geben in `_pagehead`/`drawTotalTable` einen Stellvertreter des PDF-Objekts weiter (`EqmPdfBlackText`): Dunkelblau wird Schwarz (nur `_black`), „Objektadresse:“ fett, „Von“/„An“ und der Rahmen um den Empfänger entfallen. Ist die Adresse länger, rückt die Tabelle auf Seite 1 nach unten (auf Rechnungen mit Abstand zum Girocode). Alles andere bleibt die Dolibarr-Vorlage, auch deren künftige Änderungen
- Modul-PDFs (`EqmPdfHead`): ebenfalls ohne „Von“/„An“ und Empfängerrahmen, „Objektadresse:“ fett

### v6.3.1 (2026-12-17)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig – und auf den Geräten die PWA einmal online öffnen (Cache v83). Die Fußzeile nimmt die Firmendaten aus *Einstellungen → Firma/Organisation*; die Geschäftsführer werden ohne Beschriftung gedruckt, wer „Geschäftsführer:“ davor möchte, schreibt es mit ins Feld. Bereits erzeugte PDFs bleiben unverändert, neu erzeugte haben das neue Layout.

**PDFs**
- Neue gemeinsame Klassen `EqmPdfHead` (Kopf) und `EqmPdfFooter` (Fußzeile über `pdf_pagefoot` mit der eigenen Firma) für Servicebericht, Checklisten, Abnahmeprotokoll und Fertigstellungsmitteilung. Der Platz über der Fußzeile wird aus ihrer tatsächlichen Höhe berechnet; die Titelfarbe folgt der PDF-Farbe des Moduls
- Servicebericht: Kopf auch auf Folgeseiten (auch nach automatischem Seitenumbruch), Fußzeile auf jeder Seite statt nur der letzten. Ohne geplanten Termin steht das Freigabe- bzw. Erstelldatum im Feld „Datum“ (war leer). Logo in Standardgröße wie auf Rechnungen (größer mit `MAIN_PDF_USE_LARGE_LOGO`); Telefon und E-Mail des Kunden stehen nicht mehr im Empfängerfeld. Die interne Mängelliste bleibt ohne Fußzeile
- Checklisten: Kopf wie die anderen Dokumente (Titel = Vorlage, Zusatzzeile „Anlage“, Datum = Abschluss der Prüfung) statt grauer Titelleiste, Fußzeile mit Seitenzahl (optional Freitext über `EQUIPMENTMANAGER_CHECKLIST_FREE_TEXT`). Durchgehende Tabelle, Zeilen wachsen mit langen Notizen, Umbruch in allen Spalten; Abschnitte und Spaltenköpfe werden auf der Folgeseite mit „(Fortsetzung)“ wiederholt

**Serviceauftragsliste (Backend)**
- Spalte „Techniker“ zeigt den „Beteiligten am Serviceauftrag“ (wie PWA und Outlook-Kalender) statt des Erstellers, mehrere alphabetisch; Aufträge ohne Techniker zeigen „—“
- Sortierbar nach Techniker (Aufträge ohne Techniker stehen am Ende, bei Gleichstand der neueste Termin zuerst); Sortierung nimmt nur noch die sortierbaren Spalten an
- Spalte „Beschreibung“ standardmäßig eingeblendet (gilt, solange die Spaltenauswahl nicht gespeichert wurde)

**PWA**
- Historie einer Objektadresse: Techniker statt Ersteller des Auftrags, Schreibweise „Vorname Nachname“

### v6.3.0 (2026-12-16)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig (neue Tabelle, neue Spalte und der geplante Job für Outlook werden bei Bedarf selbst angelegt) – und auf den Geräten die PWA einmal online öffnen (neuer Service Worker, Cache v82). Für Video-Uploads muss PHP genügend große Uploads erlauben, z. B. `upload_max_filesize = 100M` und `post_max_size = 110M` (Debian-Standard: 2M/8M). Der Outlook-Kalender ist optional, siehe unten.

**Outlook-Kalender (Microsoft 365)**
- Serviceaufträge mit Termin werden als Termine in den Outlook-Kalender jedes zugewiesenen Technikers („Beteiligter am Serviceauftrag“) geschrieben und bei Änderungen von Termin, Technikern, Objektadresse oder Status angepasst; nur in eine Richtung (Dolibarr → Outlook). Entfernte Termine oder Techniker löschen den Termin, in Outlook gelöschte Termine werden neu angelegt; erledigte Aufträge bleiben stehen
- Zugriff über Microsoft Graph mit der Anwendungsberechtigung `Calendars.ReadWrite` (Standard, braucht einmal die Zustimmung eines Administrators) oder ersatzweise über die Anmeldung eines Kontos, dem die Kollegen ihren Kalender freigeben. Client-ID, Geheimnis und Mandant kommen aus dem Microsoft-Eintrag des Dolibarr-Moduls OAuth
- Abgleich direkt nach dem Speichern (Trigger und Terminänderungen über Kalender, PWA und API) und zusätzlich alle 10 Minuten als geplanter Job `EqmOutlookCalendarSync`, den die Einstellungsseite anlegt
- Neuer Reiter „Outlook-Kalender“: Zugriffsart, Benutzer (keiner vorgewählt, Postfach-Status je Benutzer), Kategorie, „Verbindung testen“, „Jetzt abgleichen“. Adressen ohne Microsoft-365-Postfach (z. B. Subunternehmer) werden gemerkt und übersprungen; sie nutzen weiter das Kalender-Abo
- Zeiten gehen als Ortszeit mit der Zeitzone der Firma an Outlook. Neue Tabelle `llx_equipmentmanager_outlook_event` (Zuordnung Auftrag/Techniker → Termin)

**Fertigstellungsmitteilung**
- Montage-Einträge können statt „Abnahme durchführen“ die Fertigstellungsmitteilung wählen (niemand vor Ort abnahmeberechtigt); beides schließt sich aus
- Neue PDF `Fertigstellungsmitteilung_<REF>.pdf` mit dem Briefkopf der Dolibarr-Dokumente: Objektadresse im Empfängerfeld, rechts Serviceauftrag und Auftragsnummer, Tabelle „Seriennummern der <Firma>“ mit Bezeichnung und Standort, danach der Brieftext. Wird bei der Freigabe und über „Erzeugen“ im Backend geschrieben und an E-Mails (PWA und Backend) angehängt
- Brieftext unter *Moduleinstellungen → PDF & Design* änderbar (`{company}` = eigener Firmenname), „Zurücksetzen“ stellt die Vorlage wieder her
- PWA-Knopf „Fertigstellung“ 🏁 zeigt die Mitteilung als Vorschau, auch vor der Freigabe (es wird nichts gespeichert)
- Neue Spalte `intervention_detail.completion_notice`, wird beim ersten Aufruf automatisch angelegt

**Abnahmeprotokoll**
- Neu aufgebaut auf demselben Briefkopf (gemeinsame Basisklasse `pdf_emletter`): je Anlage ein gerahmter Block mit Nummer und Bezeichnung, Details, Spalten Inbetriebnahme | Abnahme (neu: „Ergebnis: mangelfrei“), Kästchen für Einweisung und Prüfbuch; Unterschriften unten auf der Seite
- Freigabe und PWA-Vorschau nutzen dieselbe Klasse
- Fix: Die Vorschau einer einzelnen Anlage überschrieb das gespeicherte Protokoll, das an E-Mails angehängt wird

**PWA**
- Abschnitt „Inbetriebnahme & Abnahme“: oben „Fertigstellungsmitteilung“ und „Abnahme durchführen“, alle weiteren Felder erst bei „Abnahme durchführen“. Ältere Einträge mit Inbetriebnahme, Einweisung oder Prüfbuch öffnen mit angehakter Abnahme, es geht nichts verloren
- E-Mail: Servicebericht fest (unterschriebene Fassung bevorzugt), vorgewählt Abnahmeprotokoll, Fertigstellungsmitteilung und Checklisten-PDF; wählbar nur hochgeladene Fotos und Videos. Interne Mängelliste, einzelne Checklisten, sonstige PDFs und die Mangel-Fotos aus dem Servicebericht werden nie angeboten und auch serverseitig nicht verschickt. Hinweis ab 20 MB Anhängen. `email-info` liefert zusätzlich `report` und `documents`, ältere App-Stände funktionieren weiter
- Upload nimmt auch Videos (mp4, mov, m4v); Abspielen in der App, auch per Tipp auf den Dateinamen. `pdf_proxy.php` beantwortet dafür Range-Anfragen (206), die Safari braucht
- Dokumentliste: lange Dateinamen werden nach zwei Zeilen gekürzt, Vorschau- und Löschknopf bleiben sichtbar; Upload-Fehler zeigen den Grund vom Server

**Kalender-Abo (iCal)**
- Termine werden als Ortszeit mit `TZID=Europe/Berlin` und `VTIMEZONE` exportiert statt als UTC (waren im iPhone-Kalender um 1–2 Stunden verschoben); mehrtägige ganztägige Aufträge enden jetzt am richtigen Tag

### v6.2.2 (2026-12-11)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig – und auf den Geräten die PWA einmal online öffnen (neuer Service Worker, Cache v71). Ab dieser Version meldet die PWA neue Versionen selbst. Optional die Techniker-Anleitung unter *Moduleinstellungen → PDF & Design → Anleitung in der PWA (PDF)* hochladen.

**PWA – Einstellungen**
- Menü mit vier Bereichen (Konto & Profil, Ansicht & Hinweise, App & Version, Daten); jeder Bereich als eigene Ansicht, zurück über den Pfeil oder die Zurück-Geste des Browsers; Bereiche ohne sichtbare Karten werden ausgeblendet; unter dem Menü steht die laufende Version
- Neue Karte **Version**: Version der geladenen Seite, Version des aktiven Service Workers (neue Nachricht `GET_VERSION`), Cache-Namen und Version auf dem Server (gelesen aus `sw.js`, das der Service Worker dafür nie aus dem Cache beantwortet). „Jetzt aktualisieren“ löscht nur die App-Caches, aktiviert den neuen Service Worker und lädt neu – IndexedDB (Aufträge, ausstehende Änderungen) bleibt unberührt; ohne Verbindung wird nichts geändert. Über http (ohne Service Worker) erscheint ein Hinweis statt der Worker-Version
- **Update-Hinweis** auf der Auftragsübersicht: kurz nach dem Laden (nur online) Versionsvergleich; bei neuer Version 8 Sekunden lang „Neue Version verfügbar – jetzt aktualisieren“ (antippbar), im Einstellungsmenü ein Abzeichen „Update“
- Gemeinsame Logik in `pwa/update.js`. `pwa/sw.js` hat die neue Konstante `APP_VERSION`, die bei jedem Release der Modulversion entsprechen muss (sonst meldet die PWA dauerhaft ein Update)

**Anleitung in der App**
- Neuer Abschnitt *Anleitung in der PWA (PDF)* im Reiter „PDF & Design“: PDF hochladen (Prüfung auf PDF-Dateikopf), aktuelle Datei anzeigen, löschen. Ablage im Dokumentenverzeichnis unter `equipmentmanager/manual/anleitung.pdf`
- PWA: Karte „Anleitung“ unter App & Version (nur sichtbar, wenn eine Datei hinterlegt ist), Vollbild-Ansicht mit Download-Knopf; die PDF wird auf dem Gerät gespeichert und bei einer neuen Fassung automatisch neu geladen. Neue API-Routen `manual` und `manual/info` (nur mit PWA-Token)

### v6.2.1 (2026-12-01)

> **Update-Hinweis:** Modulordner ersetzen – kein Aus- und Einschalten nötig (der PDF-Hook nutzt den schon registrierten Kontext `pdfgeneration`) – und auf den Geräten die PWA einmal online öffnen und schließen (neuer Service Worker, Cache v69). Für die Positionsspalte in *Einstellungen → Sonstiges* `PDF_ADD_POSITION` = `1` anlegen.

**PDF (Rechnung, Angebot, Auftrag)**
- Einheitliche Spaltenreihenfolge **Pos. | Beschreibung | Anz. | Einheit | Einzelpreis | Rabatt | USt. | Nettosumme** über den Dolibarr-Hook `defineColumnField` (Vorlagen sponge, cyan, eratosthene) – kein Eingriff in Dolibarr selbst
- Positionsspalte heißt „Pos.“ statt „#“

**PWA**
- **Gesperrte Aufträge:** Bei freigegebenen und unterschriebenen Aufträgen sind „Anlage hinzufügen“ und Entfernen ausgeblendet; die API lehnt Änderungen der Anlagenverknüpfung ab (Entfernen hätte auch Checklisten, Material und Berichtseinträge gelöscht)
- **Fix:** Mehrere Knöpfe (Dauer-Auswahl, Foto zuschneiden, Foto-Auswahl) hatten keinen Hintergrund (weiße Schrift auf Weiß); einige Dialoge waren im dunklen Modus hell

### v6.2.0 (2026-11-02)

> **Update-Hinweis:** Modulordner ersetzen und das Modul **einmal aus- und wieder einschalten** (legt die neue Tabelle `llx_equipmentmanager_intervention_address` an, übernimmt die Objektadresse bestehender Aufträge von ihrer ersten verknüpften Anlage und registriert zwei neue Trigger). Auf den Geräten die PWA einmal online öffnen und schließen (neuer Service Worker, Cache v67). Für Aufträge mit sehr vielen Anlagen setzt die API das PHP-Zeitlimit für Freigabe/Unterschrift/Sync selbst auf 5 Minuten.

**Objektadresse**
- **Objektadresse wird am Serviceauftrag gespeichert** statt aus der ersten Anlage abgeleitet. Backend-Reiter „Anlagen“: Adresse wählen → „Als Objektadresse festlegen“; ändern nur, solange keine Anlage einer anderen Adresse verknüpft ist. Das Verknüpfen einer Anlage legt die Adresse weiterhin fest, falls noch keine gesetzt ist
- **PWA/API:** Es werden nur Anlagen der festgelegten Objektadresse angeboten und angenommen (auch für Admins); ohne Objektadresse nichts, mit Hinweis auf das Backend. Servicebericht, Kalender-Abo, Auftragsliste, Historie und Auftragskarte nutzen die gespeicherte Adresse – auch bei Aufträgen ohne Anlagen

**Große Aufträge & Sync**
- **Freigabe:** Wartezeit bis 3 Minuten mit Einblendung „Wird freigegeben …“ und Sekundenzähler (vorher Abbruch nach 10 s); die API gibt die PHP-Sitzung sofort frei, damit die Verbindungsprüfung während langer Vorgänge nicht in „Offline“ läuft
- **Offline-Abgleich:** Offene und freigegebene Aufträge immer, erledigte nur im gewählten Zeitraum (Standard 15 Tage); Erweitern des Zeitraums lädt die zusätzlichen Aufträge im Hintergrund nach. Anlagendetails werden parallel geladen
- **Auftragsübersicht aktualisiert sich selbst** – beim Zurückkehren in die App, beim Tippen auf „Aufträge“, jede Minute solange sie offen ist und direkt nach dem Online-Gehen; nur bei Änderungen, ohne Sprung der Scroll-Position. Gelöschte bzw. nicht mehr zugewiesene Aufträge verschwinden auch aus dem Offline-Speicher
- **Fix:** „Failed to execute 'transaction' on 'IDBDatabase': The database connection is closing“ – die PWA öffnet den Offline-Speicher automatisch neu, wenn iOS die Verbindung geschlossen hat

**Anlagen & Checklisten**
- **Neuer Aufbau der Anlagen-Seite:** Anlage mit Berichtseinträgen, darunter die Zeile „Checkliste“ (Status-Chip, öffnet die Checkliste auf eigener Seite), dann Material, ganz unten Empfehlungen & Notizen
- **Wartungsanlagen in der Liste:** linker Farbbalken grün = Bericht + Checkliste abgeschlossen, rot = Bericht ohne Checkliste, orange = Checkliste offen bzw. ohne Bericht; Zusammenfassung „x/y Berichte · x/y Checklisten abgeschlossen“ mit Legende
- **Entwürfe** gehen nicht mehr verloren (aus 6.1.4, weiter verbessert): Freigabe gesperrt, solange ein ungespeicherter Eintrag existiert
- **Fix:** Beim Entfernen einer Anlage in der PWA blieben deren Checklisten-Ergebnisse in der Datenbank zurück

**Freigabe / Ändern / Erledigt**
- **Zustand aus dem Backend:** „Ändern“ im Backend zeigt den Auftrag in der PWA sofort wieder als offen, Validieren im Backend als freigegeben (neuer Trigger hält den Freigabe-Status synchron); „Freigeben“ funktioniert auch bei bereits im Backend validierten Aufträgen
- **Unterschriebene Aufträge** können in der PWA nicht mehr wieder geöffnet werden (Button ausgeblendet, API lehnt ab)
- **„Erledigt“ nach Unterschriftsdatum** gefiltert und sortiert (vorher wirkte der Zeitraum-Filter nicht; Safari konnte das Datumsformat nicht lesen). Offene/freigegebene Aufträge kommen in der Liste immer zuerst, Grenze 200 Einträge

**Weitere Änderungen**
- **Nur ein „Beteiligter am Serviceauftrag“** pro Auftrag – ein zweiter Techniker wird beim Hinzufügen abgewiesen (mehrere Techniker folgen in einer späteren Version)
- **Fotos:** Vorschau in „Dokumente“ zeigt Fotos als Bild (vorher leere Seite); Berichts- und Mangelfotos laden auch ohne aktive Browser-Sitzung (kurzlebige Freigabe nur für Foto-Dateien)
- „Empfehlungen speichern“ lag auf dem iPhone hinter der unteren Leiste; Einblendungen im dunklen Modus lesbar

### v6.1.7 (2026-10-22)

> **Update-Hinweis:** Modulordner ersetzen. Ein Aus-/Einschalten des Moduls ist nicht nötig. Auf den Geräten die PWA einmal online öffnen und schließen (neuer Service Worker, Cache v56).

- **Fix: PWA meldete „Sitzung abgelaufen“ und ging offline** – Seit 6.1.4 schlug das automatische Erneuern der Anmeldung über das gespeicherte Geräte-Token immer fehl; „Anmelden“ im roten Banner lud nur die Seite neu. Die Erneuerung funktioniert wieder; die 60-Sekunden-Zeitgrenze für Versand, Unterschrift und Sync ist jetzt tatsächlich aktiv.
- **PWA: „Anmelden“ im Banner** versucht das Token erneut und öffnet sonst direkt das Anmeldeformular (mit 2FA-Feld und Hinweis „2FA-Code erforderlich“).
- **PWA: Anmeldung über die Dolibarr-Loginseite wird übernommen** – Nach einem normalen Login (z. B. im privaten Browserfenster) legt die PWA automatisch ein Geräte-Token an, so als wären die Login-Daten in den Einstellungen gespeichert.
- **PWA: andere Geräte bleiben angemeldet** – Das Speichern der Login-Daten in den Einstellungen löschte bisher die Tokens aller Geräte des Benutzers; jetzt werden nur abgelaufene entfernt.

### v6.1.6 (2026-10-22)

> **Update-Hinweis:** Modulordner ersetzen. Ein Aus-/Einschalten des Moduls ist nicht nötig. Auf den Geräten die PWA einmal online öffnen und schließen. Bereits erzeugte Rechnungs-PDFs bleiben unverändert – bei Bedarf die Rechnung einmal neu erzeugen.

- **Fix: Leistungsdatum überlagerte Zeilen auf der Rechnung** – Das Leistungsdatum/der Leistungszeitraum wurde an eine nachgerechnete Position gezeichnet und konnte über „Auftragsnr.“/„Serviceauftrag Ref.“ liegen. Es wird jetzt als weitere Zeile im Block der verknüpften Dokumente ausgegeben und von Dolibarr selbst positioniert.
- **Fix: Anlage erschien in der PWA mehrfach** – Hatte eine Anlage mehrere Berichtseinträge, wurde sie in der Anlagenliste des Serviceauftrags entsprechend oft aufgeführt. Jede Anlage erscheint jetzt einmal; alle Einträge bleiben erhalten.

### v6.1.5 (2026-10-13)

> **Update-Hinweis:** Modulordner ersetzen. Ein Aus-/Einschalten des Moduls ist nicht nötig.

- **Fix: Servicebericht zur Anlage im Backend (Dolibarr 24)** – Die Links „Neuer Eintrag“ und „Bearbeiten“ sowie die Weiterleitung nach dem Speichern trugen kein CSRF-Token und wurden von Dolibarr 24 mit „Access to this page this way … is refused by CSRF protection“ abgewiesen. Ebenso die Vorschau-Verknüpfung in den PDF-Einstellungen.

### v6.1.4 (2026-10-13)

> **Update-Hinweis:** Modulordner ersetzen. Ein Aus-/Einschalten des Moduls ist nicht nötig. Auf den Geräten die PWA einmal online öffnen und schließen (neuer Service Worker, Cache v55).

- **PWA: Eintragsentwürfe gegen Datenverlust** – Was im Eintragsformular getippt wird, wird als Entwurf auf dem Gerät gespeichert und beim erneuten Öffnen wiederhergestellt. Beim Verlassen mit ungespeicherten Eingaben erscheint eine Rückfrage. Solange ein Entwurf existiert, lässt sich der Auftrag nicht freigeben; bei verknüpften Anlagen ohne Eintrag kommt vor der Freigabe eine Rückfrage.
- **PWA: E-Mail wird nicht mehr doppelt verschickt** – Versand, Unterschrift und Sync haben ein Timeout von 60 s statt 10 s (vorher brach die App ab, während der Server weiterarbeitete, und ein zweiter Versuch sendete erneut). Der Server verschickt dieselbe Mail innerhalb von 2 Minuten nicht ein zweites Mal; der Senden-Button bleibt bis zur Antwort gesperrt.
- **PWA: BCC an den Techniker nur noch, wenn nötig** – Die Adresse des Technikers wird nur vorbelegt, wenn sie nicht schon über die Dolibarr-Autokopie (`MAIN_MAIL_AUTOCOPY_TO`), die Absenderadresse oder die optionale Konstante `EQUIPMENTMANAGER_PWA_SAME_MAILBOX` (kommagetrennte Adressen desselben Postfachs) abgedeckt ist. Eine BCC-Adresse, die der Autokopie entspricht, wird serverseitig entfernt.

### v6.1.3 (2026-10-10)

> **Update-Hinweis:** Modulordner ersetzen. Ein Aus-/Einschalten des Moduls ist für dieses Release nicht nötig. Auf den Geräten die PWA einmal online öffnen und schließen (neuer Service Worker); für neuen **App-Namen** und **Symbol** die App vom Startbildschirm entfernen und neu hinzufügen.

- **App-Name der PWA einstellbar** – Neue Einstellung „App-Name (PWA)“ unter Moduleinstellungen → PDF & Design (max. 30 Zeichen, HTML wird entfernt, leer/Zurücksetzen = „Service“). Sie bestimmt den Namen unter dem Symbol auf dem Startbildschirm (Manifest `name`/`short_name`, `apple-mobile-web-app-title`, Seitentitel). Bereits installierte Apps behalten den alten Namen, bis sie neu hinzugefügt werden. Manifest und Symbole werden vom Service Worker jetzt „Netzwerk zuerst“ geladen (und nicht mehr aus dem Cache), damit Änderungen am Namen oder Logo sofort ankommen; der Browser-Cache des Manifests ist abgeschaltet (vorher 1 Tag)
- **PWA: „Auf den Startbildschirm“ mit Firmenlogo als App-Symbol** – Neue Karte „App“ in den PWA-Einstellungen. **Android/Chrome/Edge:** ein Klick auf „Zum Startbildschirm hinzufügen“ öffnet den Installationsdialog des Browsers. **iPhone/iPad:** Apple bietet keine Installationsfunktion für Webseiten; der Knopf führt zur Startseite und zeigt eine 3-Schritte-Anleitung (Teilen → „Zum Home-Bildschirm“ → „Hinzufügen“), mit Hinweis, falls nicht Safari benutzt wird. Das **App-Symbol wird aus dem Firmenlogo erzeugt** (`pwa/icon.php`: quadratisch, passender Hintergrund – eigene Logo-Farbe, Markenfarbe hinter hellen Logos, weiß hinter dunklen; zusätzlich „maskable“-Varianten für Android) und gilt für Manifest und `apple-touch-icon`; ohne Logo bleibt das bisherige Symbol. Bereits installierte Apps behalten ihr altes Symbol, bis sie neu hinzugefügt werden
- **PWA: Kopfzeile „Auftragsübersicht“** statt „Serviceberichte“ (der App-Name auf dem Home-Bildschirm ist separat einstellbar, s. o.)

### v6.1.2 (2026-10-08)

- **Fix: Rolle „Beteiligter am Serviceauftrag“ fehlte** – In frischen Dolibarr-Installationen ist der interne Kontakttyp *Beteiligter am Serviceauftrag* (`INTERVENING`) deaktiviert, wodurch sich Techniker nicht am Auftrag eintragen ließen (und damit keine Aufträge in der PWA sahen). Das Modul aktiviert die Rolle beim Einschalten jetzt selbst (Modul einmal aus-/einschalten)
- **Fix: Logo mit eigenem Hintergrund** – Logos mit deckendem Hintergrund (z. B. weiß auf schwarz) werden unverändert angezeigt, ohne weiße Fläche drumherum

### v6.1.1 (2026-10-08)

- **Fix: Firmenlogo in der PWA** – Logos im Format AVIF (und andere von Browsern darstellbare Formate) werden jetzt ausgeliefert (vorher 404, wenn die Datei kein PNG/JPG/GIF/WebP war). **Helle/weiße Logos** werden automatisch erkannt und nicht mehr auf eine weiße Fläche gesetzt (Kopfzeile ohne Fläche, Anmeldeseite auf dunkler Fläche)

### v6.1.0 (2026-10-08)

> **Update-Hinweis:** Modulordner ersetzen, dann das Modul **einmal aus- und wieder einschalten** (neue Berechtigung „PWA nutzen“, neuer Trigger, geänderte Menüsichtbarkeit). Im Reiter „Allgemein“ der Moduleinstellungen die Gruppe „Techniker (PWA)“ anlegen bzw. aktualisieren (benötigt totp2fa ≥ 1.5.1 für die 2FA-Berechtigung). **Kalender-Abos müssen einmal neu eingerichtet werden** (persönliche Links). In den Apache-vhost gehört zusätzlich `Options -Indexes`.

- **Fix: Karte im dunklen Modus zeigte „API KEY REQUIRED“** – Der kostenlose dunkle CARTO-Kartenstil liefert für jede Kachel ein Platzhalterbild mit dieser Meldung. Der dunkle Modus nutzt jetzt dieselben OpenStreetMap-Kacheln, per CSS-Filter abgedunkelt (kein Schlüssel nötig). Betrifft auch ältere, bereits ausgelieferte Versionen
- **Kalender-Abo ist jetzt persönlich:** Jeder Benutzer hat seine eigene Abo-URL (`calendar.php?token=<Benutzer-ID>.<Signatur>`), der Feed enthält nur die offenen Serviceaufträge, bei denen er „Beteiligter am Serviceauftrag“ ist (vorher: ein gemeinsames Token für alle Aufträge, das jedes PWA-Konto abrufen konnte). Das alte gemeinsame Token wird nicht mehr akzeptiert – **bestehende Abos müssen einmal neu eingerichtet werden** (PWA-Einstellungen oder Backend → Einstellungen → Kalender). Deaktivierte Benutzer verlieren den Feed; „Token neu erzeugen“ (Admin) macht alle Links ungültig
- **PWA: „Zum Backend“-Knopf nur für Admins** (Einstellungen)
- **Sicherheit (Audit-Befund 4) & Preise:** Lesezugriffe sind jetzt pro Auftrag/Anlage abgesichert. Die Anlagenliste zum Hinzufügen zeigt einem Nicht-Admin nur Anlagen **des Kunden und der Objektadresse, die mit dem Auftrag verknüpft ist** (ohne verknüpfte Anlage noch keine Vorschläge) und wird nur für Aufträge geliefert, auf die er vollen Zugriff hat. Anlagen-Details sind nur für Anlagen lesbar, die zu seinen Aufträgen oder deren Objektadresse gehören. Die **Wartungsübersicht** (firmenweit) ist für Konten ohne Anlagen-Leserecht gesperrt und in der PWA ausgeblendet (Fähigkeit kommt über `ping`). **Preise nur für Administratoren:** Die Artikelsuche der API liefert Preis und MwSt. nur an Admins; Einzelpreis-Feld und Preisanzeige beim Material erscheinen nur für Admins (Fähigkeit `prices` über `ping`). Nicht-Admins speichern Material immer ohne Preis (serverseitig erzwungen)
- **Sicherheit (Audit-Befunde 5–8):** (5) **Kein PWA-Token mehr in URLs:** PDFs und Dokumente werden über **kurzlebige, signierte Tickets** (5 Minuten, `?t=`) statt über das Dauer-Token in der URL geöffnet; es landet nicht mehr in Zugriffslogs und Browser-Verlauf. Die Endpunkte akzeptieren nur noch Ticket oder den Header `X-PWA-Token` (neue API-Route `view-ticket`). (6) **Kein Verzeichnislisting, keine Dokumente per Download:** neue `.htaccess`-Dateien sperren `sql/`, `class/`, `lib/`, `langs/` sowie `*.md`, `*.sql`, `*.log` u. Ä. Zusätzlich empfohlen: `Options -Indexes` im Apache-vhost (sonst bleibt `/custom/` auflistbar). (7) **Security-Header** `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options: SAMEORIGIN` für das Modul (per `.htaccess`, benötigt `mod_headers`). (8) Der Backend-Knopf in den PWA-Einstellungen führt zur Haupt-URL von Dolibarr (`dolibarr_main_url_root`), damit eine eigene PWA-Domain nur die PWA-Pfade freigeben muss
- **Sicherheit (Audit-Befunde 1–3):** (1) PWA-Token werden nur noch für **aktive** Benutzer akzeptiert (deaktivierte oder abgelaufene Konten verlieren den Zugriff sofort; das Token wird entfernt), haben eine **absolute Höchstdauer** von 365 Tagen (`EQUIPMENTMANAGER_PWA_TOKEN_MAX_DAYS`, unabhängig von der rollierenden 90-Tage-Verlängerung) und werden bei einer **Passwortänderung** des Benutzers widerrufen (das Gerät, das sein Passwort über die PWA ändert, bleibt angemeldet; neuer Trigger, daher Modul einmal aus-/einschalten). Die Token-Prüfung ist jetzt an einer Stelle (`lib/pwa_access.lib.php`) für API und alle PDF-/Dokument-Endpunkte. (2) **Gespeichertes XSS in der PWA behoben:** alle Daten (Anlagen, Produkte, Material, Dokumente, Adressen, Fehlermeldungen) werden escaped ausgegeben, Inline-Klick-Handler mit Daten wurden durch Event-Listener ersetzt, `escapeHtml` maskiert jetzt auch Anführungszeichen; die API entfernt HTML-Tags aus den von der PWA bearbeitbaren Anlagenfeldern. (3) **Pfad-Traversal in `pdf_proxy.php`:** Dateien müssen im Modulordner (`ficheinter/` bzw. `equipmentmanager/`) liegen, nicht nur irgendwo im Datenverzeichnis. Außerdem keine DB-Fehlerdetails mehr in der Anlagen-API
- **2FA-Einrichtung in PWA und Backend für Technikergruppe** – Die PWA und der 2FA-Reiter des Benutzerprofils verlangen für die eigene 2FA nicht mehr das weitreichende Dolibarr-Recht „Eigenen Benutzer ändern“, sondern akzeptieren das neue totp2fa-Recht „Eigene 2FA verwalten“ (das alte Recht gilt weiterhin). Die Techniker-Gruppe bekommt statt „Eigenen Benutzer ändern“ nun dieses Recht (Gruppe aktualisieren; totp2fa dafür einmal aus-/einschalten)
- **Techniker-Konten (PWA-Zugang ohne Backend-Zugriff)** – Neue Berechtigung „PWA nutzen“ (`equipmentmanager → pwa → use`) und eine per Knopf anlegbare Benutzergruppe „Techniker (PWA)“ (Einstellungen → Allgemein → Techniker-Zugang) mit PWA-Recht, eigenem Passwort, eigener 2FA (neues Recht „Eigene 2FA verwalten“ des Moduls totp2fa) und eigenen Agenda-Terminen. Ein solches Konto sieht im Backend nur Kalender (Agenda) sowie Einstellungen (Profil, Kalender-Abo); die übrigen Equipment-Manager-Menüpunkte sind für Konten ohne Interventions- bzw. Anlagen-Leserecht ausgeblendet, der Klick auf das Hauptmenü führt zum Profil. In der PWA sieht der Techniker nur die Serviceaufträge, bei denen er intern **„Beteiligter am Serviceauftrag“** ist (Autor sein genügt bewusst nicht, das gilt auch für Administratoren: wer Aufträge im Backend anlegt, sieht in der PWA nur die, die ihm zugewiesen sind – Aufträge ohne zugewiesenen Beteiligten erscheinen in keiner PWA), und kann dort alles (Einträge, Material, Checklisten, Unterschrift, PDFs, Dokumente hinzufügen/ansehen, E-Mail-Versand, Historie). Die Historie zeigt weiterhin frühere Aufträge derselben Objektadresse und öffnet sie **nur lesend** inkl. PDFs und Dokumenten; Schreibzugriffe und fremde Aufträge werden serverseitig mit 403 abgelehnt. Die PDF-Endpunkte (`pdf_proxy.php`, `pdf_preview.php`, `acceptance_protocol.php`, `intervention_equipment_details.php`) prüfen jetzt ebenfalls pro Auftrag. Korrigiert wurde dabei auch die Zugriffsprüfung der PWA: Sie suchte bisher nach einem nicht vorhandenen Kontakttyp „TECH“ (nur Autoren und Administratoren hatten Zugriff) und beim Bearbeiten von Anlagen griff die Bedingung durch eine fehlende Klammer zu weit. **Nach dem Update das Modul einmal aus- und wieder einschalten** (neue Berechtigung, geänderte Menüsichtbarkeit) und im Reiter „Allgemein“ die Gruppe anlegen
- **PWA: „Abmelden & alles zurücksetzen“** – Neuer Knopf unter Einstellungen → Daten (zusätzlich zu „Cache leeren“): meldet auf dem Server ab (Session wird zerstört, nur das Token dieses Geräts wird widerrufen, andere Geräte bleiben angemeldet) und löscht lokal alles – Service Worker, Cache-Speicher, alle IndexedDB-Datenbanken (inkl. Login-Daten und Offline-Daten), localStorage/sessionStorage und Cookies. Danach lädt die PWA neu auf der Anmeldeseite. Vor dem Löschen warnt eine Abfrage mit der Anzahl noch nicht synchronisierter Änderungen; ist der Server nicht erreichbar, wird nachgefragt (die Server-Sitzung bliebe dann bestehen). Neuer API-Endpunkt `POST ?route=pwa-logout`
- **PWA: Firmenname und Logo** – Die Kopfzeile zeigt das Firmenlogo (kleine weiße Fläche, damit es auch im dunklen Modus lesbar bleibt) und darunter den Firmennamen; die Login-Ansicht zeigt Logo und Name groß. Quelle sind die Dolibarr-Stammdaten (Einstellungen → Firma/Organisation), es gibt keine eigene Einstellung. Das Logo liefert der neue öffentliche Endpunkt `pwa/logo.php` (nur das Firmenlogo, sonst nichts)
- **Startseiten-Kachel „Montage“ (gelb)** – Steht auf der Startseite zwischen „Wartung“ und „Serviceaufträge“. Wie bei den Serviceaufträgen: „Offen“ (Entwurf) und „Freigegeben“, gezählt werden Serviceaufträge mit mindestens einer Montage-Anlage. Klick öffnet die Serviceauftragsliste gefiltert auf Montage (`service_order_list.php?type=montage`; der Typfilter funktioniert auch für `service` und `maintenance`, bleibt in Tabs, Sortierung und Suche erhalten und lässt sich über „Filter entfernen“ aufheben)
- **Neuer Verknüpfungstyp „Montage“ (gelb)** – Neben „Wartung“ (grün) und „Service“ können Anlagen jetzt auch als „Montage“ an Serviceauftrag, Angebot und Auftrag verknüpft werden (Backend und PWA, auch Sammelverknüpfung). Montage verhält sich wie Service (Arbeitseinträge, Zeiten, Inbetriebnahme/Abnahme, Servicebericht), erscheint aber mit eigenem gelbem Badge, eigenem Abschnitt im Serviceauftrag und gelber Markierung auf der PWA-Karte. Bestehende Daten bleiben unverändert
- **Abnahmeprotokoll nur noch bei Montage** – Inbetriebnahme, Abnahme, Einweisung und Prüfbuch werden nur noch bei Montage-Einträgen angeboten (PWA); bei Service entfällt der Bereich. **Bereits erstellte Abnahmeprotokolle bleiben unverändert in den Dokumenten erhalten**, und Protokolle zu bestehenden Service-Einträgen mit gespeicherten Abnahme-Daten lassen sich weiterhin ansehen und neu erzeugen
- **PWA: eigene Farbe für den dunklen Modus** – Neue Einstellung „Markenfarbe (dunkler Modus)“ unter Moduleinstellungen → PDF & Design. Sie bestimmt die Kopfzeile der PWA im dunklen Modus (auch `theme-color` der Statusleiste); die Akzentfarbe für Links/Buttons wird bei Bedarf automatisch aufgehellt (Farbton bleibt), damit sie auf dunklem Grund lesbar ist. Leer/Zurücksetzen = bisheriges Blau

### v6.0.2 (2026-10-02)

- **Fix: Objektadresse-Migration** – Die Migration stellte Anlagen bisher nur auf die *Firma* des alten Kontakts um, wodurch der Auftraggeber zur Objektadresse wurde und Name/Adresse des Kontakts verloren gingen. Jetzt entsteht aus jedem genutzten Kontakt eine eigene Objektadresse (Geschäftspartner mit Name und Adresse des Kontakts, bei fehlender Kontaktadresse mit der Firmenadresse); identische Kontakte/Adressen werden zusammengefasst, bereits vorhandene gleiche Objektadressen wiederverwendet. Vorschau zeigt „wird neu angelegt“ / „vorhanden“. Der Bericht `objectaddress_migration_report.php` und das „Erzwingen“-Feld entfallen (ein zweiter Lauf würde bereits migrierte IDs falsch deuten und ist jetzt gesperrt)
- **Hinweis:** Wer mit v6.0.0/v6.0.1 bereits migriert hat, muss die Objektadressen der betroffenen Anlagen manuell prüfen

### v6.0.1 (2026-10-02)

- **Fix: PWA startete nicht (`SyntaxError: Cannot declare a const variable twice: 'nextYear'`)** – Beim Merge von v5-dev entstand in `pwa/app.js` eine doppelte Deklaration; behoben. Service-Worker-Cache auf v36 angehoben, damit installierte PWAs die defekte Datei verwerfen

### v6.0.0 (2026-09-30)

- **Objektadresse als eigenständiger Geschäftspartner** – `Equipment.fk_address` zeigt jetzt auf einen als "Objektadresse" geflaggten Geschäftspartner statt auf einen Kontakt des Auftraggebers; entkoppelt die Objektadresse vollständig vom aktuellen Auftraggeber
- **Neuer Standard-Auftraggeber + Objektadresse-Auswahl** – Beide Felder mit Suchfunktion; Objektadresse-Dropdown standardmäßig nach Auftraggeber gefiltert, mit Haken „Alle anzeigen"; einheitlich in Serviceauftrag, Angebot und Auftrag verfügbar (letztere hatten zuvor gar keine Objektadresse-Auswahl)
- **Ein Objektadresse pro Dokument erzwungen** – Anlagen-Picker (Backend und PWA) sperren sich auf die bereits verwendete Objektadresse, sobald eine Anlage verknüpft ist; zusätzliche serverseitige Prüfung in `DocumentEquipmentLink::create()` und den Fichinter-Verknüpfungs-Endpunkten
- **Geführte Migration** – `admin/objectaddress_migrate.php` (Vorschau, einmalig und transaktional, Sentinel-Flag `EQUIPMENTMANAGER_FK_ADDRESS_MIGRATED`); ab v6.0.2 wird aus jedem bisherigen Objektadresse-Kontakt eine eigene Objektadresse erzeugt
- **OBJ-Kontakttyp vollständig abgelöst** – Neuer zentraler Helfer `Equipment::getObjectAddressForDocument()` ersetzt sämtliche Stellen, die bisher den Dolibarr-Kontakttyp „OBJ" auslasen (Servicebericht-PDF, `pdf_build_address`-Hook für Angebot/Auftrag/Rechnung, E-Mail-Textbausteine, PWA-Abnahmeprotokoll und -Checkliste, Kalenderfeed, Serviceauftragsliste, PWA-Historie); Kontaktrolle in `llx_c_type_contact` deaktiviert (Daten bleiben erhalten)
- **PWA-Einstellungen** – Passwort ändern, Unterschrift und Kalender-Abo (`/change-password`, `/technician-signature`, `/calendar-subscription`); Passwort-Hinweis und Mindestlänge folgen der Dolibarr-Richtlinie (Standard 12 Zeichen / Perso-Muster)
- **PWA: 2FA einrichten** – Endpunkt `/totp2fa` (Status, Start, Bestätigen, Deaktivieren) bei aktivem Modul totp2fa; QR-Code serverseitig als SVG
- **Backend-Menü & Einstellungen neu gegliedert** – Reiter in `admin/setup.php`, neuer Menüblock „Einstellungen“
- **Dolibarr 23/24-Kompatibilität** – `isModEnabled()`/`hasRight()` statt veralteter `$conf->modul->enabled`-Zugriffe
- **Fix: Objektadresse in Angeboten doppelt** – `azur_objektadresse`/`cyan_objektadresse`-PDF-Vorlagen entfernt; Angebote nutzen jetzt die Standardvorlage + generischen Hook wie Auftrag/Rechnung
- **Fix: Objektadresse fehlte in frischen Serviceaufträgen/Kalenderfeed** – Join lief über die Arbeitszeit-Tabelle statt über die sofort beim Anlagen-Hinzufügen gesetzte Verknüpfungstabelle
- **Fix: Angebote/Aufträge – Objektadresse nicht wählbar** – `propal_equipment.php`/`commande_equipment.php` hatten weder eine Objektadresse-Auswahl noch den korrigierten Datenbank-Join
- **Fix: PWA-Checkliste PDF (403 Forbidden)** – `intervention_equipment_details.php` fehlte `NOLOGIN` und CSRF-Ausnahme für PWA-Token-Zugriff
- **Fix: Checkliste zeigte falschen Objektadresse-Namen** – Nutzte den Auftraggeber statt der tatsächlichen Objektadresse der Anlage; zusätzlich Abstand zwischen Label und Wert korrigiert
- **Fix: `global $conf` fehlte** – In `handleDetail()` (Foto-Upload bei Arbeitseinträgen) führte das zu einem stillen Fehler beim Ermitteln des Dokumentverzeichnisses

### v5.6.0 (2026-07-30)

- **Dynamische Unterschrift-Position** – Unterschrift-Felder folgen dem Inhalt der letzten Seite (10 mm Abstand zum letzten Eintrag) statt fest 67 mm vom Seitenende; tatsächliche Y-Position wird als `{ref}.sigpos.json` neben dem PDF gespeichert; `processSignature` liest diese Datei und platziert die Kunden-Unterschrift korrekt (Fallback: `page_height - 67`)
- **Fix: Servicebericht-Seitenumbruch** – `signatureSpace`-Reserve von 60 mm auf 52 mm korrigiert (= `page_bottom − (page_hauteur − 77)`); verhindert unnötigen Seitenumbruch bei der letzten Anlage
- **Fix: PDF-Vorschau veraltet** – SW cachte `pdf_preview.php` mit cache-first-Strategie; Fix: SW-Bypass (kein `respondWith`) für `pdf_preview.php`, `pdf_proxy.php`, `acceptance_protocol.php`; PWA lädt PDF via `fetch({ cache: 'no-store', credentials: 'same-origin' })` und zeigt es als Blob-URL im Viewer an (umgeht iOS WKWebView PDF-Cache); SW-Version auf v29
- **Auftragssperre in der PWA** – `fk_statut ≥ 1` (Freigegeben): Eintragsformular read-only (Banner + alle Felder `disabled`), „Neuer Eintrag" und „Empfehlungen speichern" ausgeblendet; API gibt HTTP 403 zurück bei POST-Versuchen auf gesperrte Interventionen

### v5.5.0 (2026-07-12)

- **Fix: PWA permanent offline via HTTPS** – NPM/OpenResty cachte `sw.js` mit `max-age` und ignorierte `no-cache`-Header von Apache; Proxy-Caching deaktiviert
- **Fix: Icons fehlen auf HTTPS** – NPM-Cache filterte CORS-Header für Webfonts heraus; durch Proxy-Caching-Fix behoben
- **Fix: PDF-Viewer Skalierung iOS 26** – iOS PDF-Viewer rendert PDFs in natürlicher Breite; `pdf_embed.php` skaliert inneren iframe per `transform: scale()` auf Gerätebreite
- **Fix: TOTP-Feld auf HTTPS** – jQuery `.clone()` kopierte `<script nonce>` → DOM-Injektion fehlschlug; auf Vanilla-JS `createElement` umgeschrieben
- **Fix: mod_headers** – Apache `mod_headers` auf CT 100 & CT 104 aktiviert
- **Fix: PDF-Dokumente „File not found"** – `pdf_proxy.php` baute Dateipfad ohne `ficheinter/`-Unterverzeichnis; `modulepart`-Mapping + Fallback auf `ficheinter/` ergänzt; auch `modulepart` wird jetzt von `app.js` an den Proxy weitergegeben
- **Fix: PDF-Viewer verlangt Dolibarr-Login** – `define('NOLOGIN', '1')` in `pdf_preview.php` und `acceptance_protocol.php` ergänzt; `$user->getrights()` nach Token-Authentifizierung für korrekte `hasRight()`-Prüfung

### v5.4.2 (2026-06-29)

- **Fix: Multi-Device PWA-Token** – Neuer Login löscht nur noch abgelaufene Tokens, nicht alle; verhindert Invalidierung anderer Geräte
- **Fix: Rolling Token-Renewal** – `valid_until` wird bei jeder Nutzung um 90 Tage verlängert (statt festes Ablaufdatum)
- **Fix: Auth-Expired-Banner** – Sichtbarer roter Banner mit Anmelde-Link wenn Token-Erneuerung fehlschlägt (statt stilles „Online" ohne Sync)
- **Fix: Foreground-Sync** – Automatischer Sync beim App-Vordergrund-Wechsel wenn letzter Sync >5 Minuten her

### v5.4.1 (2026-06-23)

- **Fix: Wartungsübersicht** – Anlagen mit `maint_status = done` erscheinen bei 12-Monaten-Filter korrekt als „Fällig 2027" (nächster Jahres-Termin); wirklich überfällige Anlagen bleiben weiterhin dauerhaft als „Überfällig" sichtbar
- **Fix: SW-Cache** – Query-Param `?v=5.4.2` in `index.php` verhindert dass der Service Worker veraltetes `app.js` aus dem Cache ausliefert

### v5.4.0 (2026-06-23)

- **PWA: Karte – Dark Mode** – Kartenansicht wechselt automatisch auf CartoDB Dark Matter Kacheln im Dunkelmodus; Wechsel auch bei Theme-Änderung ohne Neustart
- **PWA: Karte – Popup** – Popup zeigt Objektname (statt Kundenname) + Adresse; Popup-Wrapper mit runden Ecken und Dark-Mode-Styling
- **PWA: Auftragsliste – kompakteres Design** – Objektname prominent oben (2-zeilig, kein harter Abschnitt), Adresse einzeilig, Kunde + Datum klein darunter; keine Kürzung durch ellipsis mehr
- **PWA: Info-Header** – Auftraggeber (Name + Adresse) als erster Abschnitt; Reihenfolge: Auftraggeber → Objektadresse → Termin → Beschreibung → Interne Anmerkung → Öffentliche Anmerkung; „Private" umbenannt in „Interne Anmerkung"
- **PWA: Einstellungen – Header** – Einstellungsseite erhält dieselbe Kopfleiste wie die Hauptapp (Zurück-Pfeil, Titel, Home-Button zum Dolibarr-Backend)
- **PWA: Home-Button** – Backend-Button nur noch in den Einstellungen; aus dem Haupt-Header entfernt
- **PWA: Titel** – „Serviceberichte" → „Serviceaufträge"
- **PWA: Sync per Badge** – Klick auf das Online/Offline-Badge löst Synchronisation aus; separater Reload-Button entfernt
- **PWA: Einstellungen – kompakter** – Statusbereich, Theme-Optionen und „Gespeicherte Daten" platzsparender dargestellt
- **PWA: E-Mail – Anhänge wählbar** – Jeder PDF-Anhang (Servicebericht, Checkliste, Abnahmeprotokoll) wird als Checkbox angezeigt; standardmäßig alle aktiv, einzeln abwählbar vor dem Versand
- **PWA: E-Mail – vorhandene Anhänge** – Modal zeigt nur Dateien, die tatsächlich existieren; Dateinamen statt generischem Hinweistext
- **PWA: E-Mail – Beta-Label entfernt** – „Beta"-Badge und Formatierungshinweis aus Einstellungen und Modal entfernt
- **Fix: E-Mail – Abnahmeprotokoll nicht angehängt** – `send-email`-Endpunkt hat Abnahmeprotokoll-PDF nie angehängt; nachgezogen
- **Fix: Wartungsübersicht Januar/März** – SQL-Bug: `MONTH >= maintenance_month - 1` für Januar ergab `>= 0` (immer wahr) → alle Anlagen als erledigt markiert; behoben mit exaktem Monatsvergleich inkl. Jahresübergang-Wrap
- **Fix: E-Mail-Formatierung** – E-Mail-Body wechselt von `<textarea>` (Plaintext) auf `contenteditable`-Div; Formatierung bleibt beim Bearbeiten vollständig erhalten; API liefert `body_html` (HTML) zusätzlich zu `body` (Plaintext)

### v5.3.1 (2026-06-11)

- **Sicherheit: PWA-Token-Authentifizierung** – Passwörter werden nicht mehr im Browser gespeichert; Login generiert einen sicheren Token, der für alle API-Anfragen und Auto-Login verwendet wird
- **Sicherheit: CSRF-Schutz** – AJAX-Endpunkt `ajax/update_schedule.php` prüft jetzt Session-Token (kein `NOCSRFCHECK` mehr)
- **Sicherheit: XSS-Schutz** – Formularwerte in HTML-Attributen korrekt mit `dol_escape_htmltag()` escaped
- **Sicherheit: CORS** – `Access-Control-Allow-Origin` wird aus `MAIN_URL_ROOT` gesetzt statt Wildcard; OPTIONS-Preflight früh beantwortet
- **Sicherheit: Keine DB-Fehlerdetails in API-Antworten** – Fehler werden nur noch in `dol_syslog` geschrieben, nicht an den Client gesendet
- **Sicherheit: Path-Traversal-Schutz** – `CONTEXT_DOCUMENT_ROOT`-Include-Pfade aus allen PHP-Dateien entfernt
- **Bugfix: PWA dauerhaft online** – CORS-Fix hatte einen Fatal Error verursacht (`getDolGlobalString` vor `main.inc.php`); korrekt behoben

### v5.2.4 (2026-06-03)

- **Zeitraum-Eingabe** – Arbeitseinträge können alternativ mit Von/Bis-Uhrzeit erfasst werden statt mit einer reinen Dauer (Stunden/Minuten)
- **Toggle Dauer/Zeitraum** – Umschalter in PWA und Backend; Dauer wird automatisch berechnet; Mitternachtsüberschreitung korrekt behandelt
- **PDF-Darstellung** – Zeitraum-Einträge werden als „HH:MM – HH:MM Uhr (X Std. Y min.)" im Servicebericht-PDF angezeigt; nur bei `link_type='service'` (nicht bei Wartung)
- **DB-Migration** – `work_start_time TIME NULL` und `work_end_time TIME NULL` in `llx_equipmentmanager_intervention_detail` (SQL: `sql/llx_equipmentmanager_v5.2.4_work_time_range.sql`)

### v5.2.3 (2026-05-29)

- **Servicebericht-PDF: Ihr Zeichen** – Kundenreferenz (`ref_client`) wird im Header oben rechts angezeigt (nur wenn gesetzt)
- **Servicebericht-PDF: Auftragsnummer** – Verknüpfte Auftragsnummer (`Auftragsnr.`) wird im Header oben rechts angezeigt (nur wenn verknüpft)

### v5.2.2 (2026-05-28)

- **Ganztägige Einträge im iPhone-Kalender** – ICS-Feed gibt jetzt korrektes RFC-5545-Format aus (`DTSTART;VALUE=DATE:YYYYMMDD`); iPhone zeigt „Ganztägig" statt „0:00 – 23:59"
- **Zeitzone-Fix** – Alle Kalendereinträge zeigten +2 Stunden Versatz; Serverzeit (Europe/Berlin) wird nun korrekt gesetzt (`MAIN_SERVER_TZ`)
- **Ganztägige Einträge in Serviceauftragsliste** – Zeigten fälschlicherweise „02:00 – 01:59 (2 Tage)"; Erkennung jetzt zeitzonenunabhängig über Rohstring-Auswertung
- **Kraftmessung: Grenzwert-Indikator** – Schließ-/Öffnungskraft (400 N, DIN EN 12453) wird in PWA, Backend und PDF grün/rot hervorgehoben; `threshold_max`-Spalte in Datenbank (SQL-Migration: `sql/llx_equipmentmanager_v5.3.0_checklist_threshold.sql`)
- **Freigegebene Aufträge im Tab „Abrechnen"** – Aufträge mit Status „Freigegeben" (fk_statut=1) werden korrekt im Abrechnungs-Tab angezeigt
- **Überfällige Wartungen** – Vorschau auf maximal 3 Monate begrenzt; „Erledigt"-Prüfung ebenfalls auf 3 Monate erweitert

### v5.2.1 (2026-05-05)

- **Hotfix: Termin-Uhrzeit wird nicht gespeichert** – `llx_fichinter.dateo`/`datee` waren `DATE`-Spalten; MySQL verwarf die Uhrzeit beim Speichern lautlos → immer 00:00 UTC gespeichert → 02:00 CEST angezeigt. Fix: Spalten auf `DATETIME` geändert, Anzeige auf `'tzserver'` umgestellt (SQL-Migration: `sql/llx_equipmentmanager_v5.2.1_fichinter_datetime.sql`)

### v5.2.0 (2026-05-05)

- **Termin bearbeiten** – Start-/Enddatum und Uhrzeit direkt in der Serviceauftragsliste und der PWA editierbar; Direkt-SQL-Update umgeht Dolibarr-Freigabesperre
- **Ganztägig** – Termin als ganztägig markieren (00:00–23:59); Anzeige angepasst in Liste und PWA
- **Termin-Spalte konfigurierbar** – Spalte in der Serviceauftragsliste via Admin-Einstellungen ein-/ausblendbar
- **PWA: Termin im Info-Header** – Start, Ende und Ganztägig-Status im aufklappbaren Auftragsheader
- **PWA: Termin bearbeiten** – Neues Bottom-Sheet-Modal mit Datum/Uhrzeit-Feldern, Ganztägig-Toggle und automatischer Anpassung des Enddatums
- **iOS-Kalender-Feed** – ICS/WebCal-Endpoint `calendar.php`; abonnierbar in iOS-Kalender, Google Calendar etc.
- **Kalender-Token** – Sicherer Token-Zugriff via `EQUIPMENTMANAGER_CAL_SECRET`; Generierung und Subscribe-Link in der Admin-Einrichtungsseite
- **Fix: HTTP 403 in PWA** – PWA-Token-Auth lädt keine Benutzerrechte; `hasRight()`-Prüfung im Schedule-API-Endpunkt entfernt

### v5.1.0 (2026-04-30)

- **4 neue Tortypen** – Schwenkflügeltor, Schiebetor, Sektionaltor, Schwingtor mit vollständigen Wartungschecklisten nach DIN EN 12453; Sections: Toranlage, Federn, Sicherheit, Antrieb/Funktion
- **Numerischer Antworttyp** – `number` answer_type für Messwerte (z.B. Schließ-/Öffnungskraft in N); Darstellung als Zahleneingabe in PWA und Wert in Checklisten-PDF
- **Abnahme mit Mängeln** – Neue dritte Abnahme-Variante neben "erfolgreich" und "nicht erfolgt": `acceptance_done=1, acceptance_defect_free=0`; zeigt Datum + Mängelliste im Protokoll
- **Abnahmeprotokoll Textwrapping** – Bemerkung/Mängeltext werden via MultiCell umgebrochen; Boxhöhe passt sich dynamisch dem Textinhalt an (beide Spalten synchron)
- **Mängel-Foto-Persistenz** – `saveItemResult()` überschreibt Photo nur wenn explizit übergeben (null-Sentinel); verhindert Verlust von Mängelfotos beim Bearbeiten
- **Serviceauftragsliste** – Standardmäßig Tab "Offen" aktiv beim Öffnen; "Alle" als letzter Tab
- **Wartungsübersicht** – Anlagen ohne `fk_contract` werden jetzt korrekt in der PWA-Wartungsübersicht angezeigt (Matching mit Backend-Kalender)
- **Leistungsdatum-Fix** – Y-Position auf Rechnungen wird korrekt berechnet wenn mehrere Objekte (Serviceauftrag + Kundenauftrag) verknüpft sind

### v5.0.0 (2026-04-09)

- **E-Mail nach Unterschrift** – Nach Kundenunterschrift öffnet sich automatisch das E-Mail-Modal; Servicebericht-PDF und kombinierte Checklisten-PDF (`Checklisten_{ref}.pdf`) werden automatisch angehängt
- **E-Mail CC/BCC** – CC-Feld frei editierbar; BCC wird automatisch mit der E-Mail-Adresse des eingeloggten Technikers vorausgefüllt
- **E-Mail Body-Vorschau** – Text aus Dolibarr-Vorlage `fichinter_send` inkl. Substitutionsvariablen vorschaubar und direkt im Modal editierbar (Beta)
- **Neue Substitutionsvariablen** – `__FICHINTER_DATE__` (Freigabedatum via `date_valid`), `__ORDER_DATE__` (Auftragsdatum) für Dolibarr E-Mail-Vorlagen
- **Typ-spezifische Anlagefelder** – Akku-Typ/Kapazität für Brandschutztüren, RWA, RWS; Rauchmelder-Anzahl für RWA/RWS; Brandschutz Ja/Nein für Drehtüranlagen
- **Anlagefelder in PWA** – Akku- und Rauchmelder-Felder in der Anlagendetailansicht der PWA anzeigbar und editierbar
- **Anlage entfernen in PWA** – Anlagen können aus Serviceaufträgen entfernt werden; Entfernung gesperrt wenn noch Arbeitseinträge vorhanden
- **Bulk-Anlagenerstellung** – Neue Seite `/equipment_bulk_create.php` zur Massenanlage; Wartungsvertrag als Pflichtfeld; einzelne Firmenauswahl mit AJAX-Adressfeld
- **Checklisten-PDF** – Komplettes Redesign: 2-Spalten-Layout, Objektadresse im Seitenkopf (unter Serviceauftrag/Datum), keine Firmenname-Zeile; Equipment-Box kompakt (Anlage | Standort / Hersteller | Bezeichnung / Akku & Rauchmelder optional)
- **Serviceauftragsliste** – Neue deduplizierte Liste (`service_order_list.php`) als eigener Menüpunkt; konfigurierbare Spalten; Objektadresse-Spalte; Sortierung nach Status-Priorität dann Datum; Entwurf und Offen zusammengefasst
- **Menü-Struktur** – Serviceaufträge an erster Position; Untermenü mit Liste, Statistik und neuem Serviceauftrags-Menüpunkt
- **Dark Mode Fix** – Anlagentyp-Badges mit dunklem Hintergrund und weißem Text auch im Dark Mode korrekt dargestellt

### v4.8.1 (2026-03-30)

- **Leistungszeitraum auf Rechnungen** - Wird automatisch aus den Arbeitsterminen des verknüpften Serviceberichts berechnet (MIN/MAX `work_date`) und direkt im rechten Info-Block der Rechnung unterhalb von „Serviceauftrag Ref." angezeigt — ohne Extrafeld, komplett Hook-basiert

### v4.8.0 (2026-03-29)

- **PWA: In-App PDF-Viewer** – PDFs öffnen in einem Vollbild-Overlay mit Zurück-Button; kein Tab-Wechsel mehr nötig
- **PWA: PDF fit-to-width** – `pdf_embed.php` Wrapper sorgt dafür, dass PDFs auf Displaybreite skaliert werden (iOS Safari)
- **PWA: Dark Mode im PDF-Viewer** – Header und Hintergrund des PDF-Viewers folgen dem App-Theme
- **PWA: Offline-Recovery** – Service Worker Fake-200 Erkennung; Session-Refresh bei 401 ohne Nutzerinteraktion
- **PWA: Sync-Button** – Versucht bei Offline-Zustand zuerst Verbindung herzustellen
- **PWA: Cache leeren** – Neuer Button in Einstellungen (funktioniert auch auf iOS)
- **PWA: Login-Redirect** – Nach Cache-Leerung → PWA-Einstellungen statt Dolibarr-Backend
- **Abnahmeprotokoll** – Nur Anlagen mit `commissioning_done=1` oder `acceptance_done=1` erscheinen im Protokoll
- **Abnahmeprotokoll** – Einzelanlage-Filter per `equipment_id` Parameter (Klick auf eine Anlage)
- **Abnahmeprotokoll** – PROV-benannte PDFs werden nach Auftragsfreigabe automatisch gelöscht
- **PDF Servicebericht** – `note_public` (öffentliche Anmerkung) entfernt; verhinderte Layout-Fehler
- **PDF alle Dokumente** – `Objektadresse:` Label mit Doppelpunkt in Servicebericht, Angebot, Rechnung und Auftrag

### v4.7.1 (2026-03-18)

- **Fix: Wartungsübersicht Monatsüberschriften** – Anlagen werden nach Wartungsmonat gruppiert mit Monatsüberschriften angezeigt; nur Monate mit Anlagen werden gezeigt, aufsteigend sortiert (überfällige zuerst)
- **Fix: Wartungsstatus-Logik** – `maintenance_month` ist nun der einzige Bezugspunkt (nicht mehr `next_maintenance_date`); abgeschlossene Serviceaufträge (`fk_statut=3`) des laufenden Jahres werden als "Erledigt" gewertet
- **Fix: Verlinkung aus Karte & Wartungsübersicht** – "Fehler beim Laden des Equipments" beim Öffnen eines Auftrags aus der Karten- oder Wartungsansicht behoben

### v4.7.0 (2026-03-17)

- **NEU: Wartungsübersicht in PWA** – Neue "Wartung 📅" Ansicht zeigt alle Anlagen mit aktivem Vertrag, gruppiert nach Objektadresse; Farbkodierung (rot/orange/grün) nach Fälligkeit; Zeitraum-Filter (3/6/9/12 Monate zusätzlich zu Überfällig+Bald); verlinkter Auftrag direkt aufrufbar
- **NEU: Kartenansicht in PWA** – "Karte 🗺️" Ansicht zeigt offene Aufträge via Leaflet/OpenStreetMap; farbige Marker nach Typ (Service=blau, Wartung=Wartungsfarbe); Geocaching in IndexedDB
- **NEU: Info-Header in Aufträgen** – Klappbarer Header mit Objektname, Adresse, Telefon (klickbar), E-Mail und Anmerkung aus der Objektadresse; ersetzt den Info-Button in der Navigationsleiste
- **NEU: Typ-Badge auf Auftragskarten** – "Service" oder "Wartung" Badge mit passender Farbe unterhalb des Titels
- **NEU: Dynamische Objektadresse** – Beim Anlegen einer neuen Anlage werden Objektadressen direkt nach Kundenauswahl geladen, ohne erst zu speichern
- **Fix: Bottom-Navigation** – Karte- und Wartungs-Buttons werden innerhalb eines Auftrags ausgeblendet; mehr Platz für Auftrag-spezifische Aktionen
- **Fix: equipmentTypeLabels** – Typenbezeichnungen (z.B. "Feststellanlage") stehen jetzt beim App-Start zur Verfügung, nicht erst nach Öffnen eines Auftrags

### v4.6.1 (2026-03-08)

- **Fix: PWA Offline-Recovery** – Zuverlässige Verbindungsprüfung via echtem API-Ping statt unzuverlässigem Browser-`online`-Event; automatischer Retry alle 30 Sekunden
- **Fix: PWA Statusanzeige** – Statusänderungen (Freigeben) werden sofort beim Zurücknavigieren sichtbar, kein Neustart der PWA mehr nötig
- **Fix: Umlaute im PDF** – Anlagentypen (z.B. Drehtürantrieb) und Produktbezeichnungen wurden ohne `convToOutputCharset()` in die PDF geschrieben
- **Fix: Fehlende DB-Spalten** – `maintenance_month`, `last_maintenance_date`, `next_maintenance_date` fehlten in den SQL-Migrationsdateien; SQL-Migration v4.6.1 ergänzt
- **Fix: Admin-Seiten** – `../../../main.inc.php` Fallback für alternative Dolibarr-Installationsstrukturen ergänzt; dreifaches Duplikat in setup.php bereinigt

### v4.6.0 (2026-03-01)

- **Fix: Allgemeine Arbeiten (PHP 8)** - `equipment_id` wird jetzt korrekt zu int gecastet; in PHP 8 ist `"" >= 0` false (String-Vergleich), wodurch Speichern lautlos fehlschlug
- **Fix: Objektadresse – Kontaktrolle OBJ** - Kontakt mit Rolle „Objektadresse" (Code `OBJ`) ist jetzt primäre Quelle für Objektadresse in PDF und PWA; Anlagen-`fk_address` dient als Fallback
- **Fix: Objektadresse auch ohne Anlage** - Interventionen ohne verknüpfte Anlage (Service/Wartung) zeigen Objektadresse korrekt an
- **Fix: `elementtype` → `element`** - Falscher Spaltenname in PDF-Fallback-Abfragen korrigiert; alte Fallbacks schlugen immer lautlos fehl
- **Fix: Allgemeine Arbeiten Offline-Sync** - PWA holt General-Einträge korrekt vor (detail/X/0)
- **Fix: API-Authentifizierung** - NOLOGIN-Flag verhindert HTML-Login-Seite vor PWA-Token-Check

### v4.5.0 (2025-02-22)

- **Abnahmeprotokoll PDF** - Neues Protokoll für Inbetriebnahme und Abnahme
- **Zwei-Spalten-Layout** - IBN-Daten und Abnahme-Daten nebeneinander pro Anlage
- **Automatische PDF-Generierung** - Checklisten- und Abnahmeprotokoll-PDF beim Unterschreiben
- **Email-Anhänge** - Alle PDFs (Signiert, Checklisten, Abnahmeprotokoll) automatisch anhängen
- **Einheitliches PDF-Design** - Logo, Firmenname, grauer Titel-Header, Adressen-Box
- **Signer-Name Fix** - Name des Unterschreibenden wird korrekt gespeichert
- **Serviceauftrag im PDF** - Referenz links, Datum rechts (wie Checkliste)
- **Seriennummer in PDF** - Equipment-Seriennummer wird angezeigt

### v4.4.0 (2025-02-12)

- **Equipment in Angeboten** - Neuer Tab "Anlagen" in Angeboten (Propal)
- **Equipment in Aufträgen** - Neuer Tab "Anlagen" in Aufträgen (Commande)
- **Automatische Übernahme** - Equipment wird von Angebot → Auftrag → Serviceauftrag übernommen
- **Copy-Button** - Anlageninfo in Zwischenablage kopieren für schnelles Einfügen
- **Bulk-Verknüpfung** - Mehrere Anlagen gleichzeitig verknüpfen
- **Wartung/Service-Toggle** - Arbeitsart direkt umschalten

### v4.3.0 (2025-02-11)

- **Freitext-Material** - Material für Mängelbeseitigung als Freitext eingeben
- **Toggle Produkt/Freitext** - Umschalten zwischen Produktsuche und Freitext-Eingabe
- **Offline-Support** - Freitext-Material wird offline gespeichert und später synchronisiert
- **Backend-Integration** - Toggle-Buttons im Dolibarr Backend
- **CSS-Variablen** - Bessere Theme-Unterstützung in PWA

### v4.2.0 (2025-02-11)

- **Mängel-Fotos** - Fotos für Checklisten-Punkte und Service-Einträge
- **Interner Mängelbericht PDF** - Neues PDF mit Objektadresse, Anlagennummer, Kontakt und Fotos
- **Mängel-Materialien** - Material für Mängelbeseitigung erfassen (Produkt oder Freitext)
- **Allgemeine Arbeiten** - Service-Einträge ohne Anlagenbezug (Montage, Anfahrt, etc.)
- **Clickable Adressen** - Adressen in PWA öffnen Maps-App
- **Foto-Upload** - Backend und PWA mit Kamera/Galerie Auswahl
- **Foto-Zuschnitt** - Bilder in PWA zuschneiden vor Upload
- **PDF-Layout** - Beschreibung als separate Box, Foto im Mängel-Bereich

### v4.1.1 (2025-01-30)

- **Objektadresse in Angeboten** - Objektadresse wird im PDF unter der Kundenadresse angezeigt
- **Hook-basierte Integration** - Funktioniert mit allen Standard-PDF-Templates (Cyan, Azur, etc.)
- **OBJ Kontakttyp für Propal** - Kontakttyp "Objektadresse" jetzt auch für Angebote verfügbar
- **Custom PDF Templates** - Optionale spezielle Templates (cyan_objektadresse, azur_objektadresse)

### v4.1.0 (2025-01-24)

- **PWA Status-Filter** - Aufträge nach Offen/Freigegeben/Erledigt filtern
- **Zeitraum-Auswahl** - Erledigte Aufträge nach 30 Tage, 3/6/12 Monate oder alle filtern
- **Offline-Caching Fix** - Equipment-Store mit Composite Key für korrekte Offline-Speicherung
- **Status-Logik Fix** - Signierte Entwürfe werden korrekt als "Offen" angezeigt
- **Auto Re-Login** - Verbesserte Session-Wiederherstellung bei Ablauf
- **Foto-Upload** - Automatische Bildkomprimierung (max 1920px, JPEG 80%)
- **Upload-Fehlermeldungen** - Bessere Fehlerhinweise mit PHP-Limits
- **Duplikat-Bereinigung** - Admin-Funktion für doppelte Checklisten-Einträge

### v4.0.0 (2025-01-23)

- **Gesamt-PDF Export** - Alle Serviceberichte eines Auftrags in einem PDF
- **Checklisten-Editor** - Vorlagen direkt im Admin-Bereich bearbeiten
- **E-Mail-Anhänge** - Signierte PDFs und Checklisten automatisch an E-Mails anhängen
- **Verbesserte Checklisten-PDF** - Besseres Layout mit Kommentaren
- **formmail Hook** - Integration für automatische E-Mail-Anhänge

### v3.1.10 (2025-01-16)

- **Admin Cleanup** - Debug-Code aus PDF-Template-Bereich entfernt
- **Dark Mode Fix** - Signatur-Vorschau und Pad mit CSS-Variablen
- **Version Update** - Modulversion auf 3.1.10 aktualisiert

### v3.1.9 (2025-01-16)

- **Dark Mode** - Fixes für equipment_by_address.php
- **Badge-Styles** - Dolibarr Standard-Badge-Klassen verwendet

### v3.1.8 (2025-01-16)

- **Dark Mode Fixes** - Backend-weite Korrekturen für Dark Mode
- **Debug Cleanup** - Debug-Einträge aus API und PWA entfernt

### v3.1.7 (2025-01-15)

- **Wartung/Service Badge** - Anzeige im PWA nach rechts verschoben
- **Backend Badge** - Verknüpfungsart im Backend-Servicebericht angezeigt

### v3.1.0-3.1.6 (2025-01)

- **PWA Checklisten** - Vollständige Offline-Unterstützung
- **Multi-Select** - Mehrfachauswahl für Equipment-Verknüpfung
- **PDF-Verbesserungen** - Checklisten im PDF-Export
- **Workflow-Optimierungen** - Bessere Benutzerführung

### v3.0.0 (2025-01)

- **Checklisten-System** - Komplettes Wartungschecklisten-Management
- **Abschnitte & Items** - Strukturierte Prüflisten
- **Ergebnis-Tracking** - OK/Mangel/N/A mit Kommentaren
- **Anlagentyp-spezifisch** - Unterschiedliche Checklisten je Typ
- **PWA-Integration** - Mobile Checklisten-Erfassung

### v2.x (2024-2025)

- **v2.4** - Adressbasierte Anlagenfilterung
- **v2.3** - Mehrfachauswahl & Workflow-Verbesserungen
- **v2.2** - Wartungs-Dashboard Verbesserungen
- **v2.1** - Dark Mode & Auto-Login
- **v2.0** - Progressive Web App (PWA)

### v1.x (2024)

- **v1.6** - PDF-Export, Techniker-Unterschrift
- **v1.5** - Wartungs-Dashboard, Serviceauftrag-Integration
- **v1.0-1.4** - Grundfunktionen, Equipment-Verwaltung

-----

## Konfiguration

### Wartungsmonat-Logik

```
Equipment: Wartungsmonat Oktober (10)
Dashboard-Anzeige:
  - September (9): Vorlauf beginnt
  - Oktober (10): Hauptmonat
  - Nach Erledigung: Verschwindet

Jahreswechsel: Januar-Wartung zeigt ab Dezember
```

### Status-Bedeutung

- **Ausstehend** - Noch nicht begonnen
- **In Bearbeitung** - Serviceauftrag zugeordnet (Status 1-2)
- **Erledigt** - Serviceauftrag abgeschlossen (Status 3)

### Techniker-Benutzer einrichten (Multi-User)

Damit ein Techniker nur seine eigenen Serviceaufträge in der PWA sieht und zugewiesene Aufträge korrekt angezeigt bekommt, sind diese Schritte erforderlich:

**1. Benutzer anlegen**
In Dolibarr: *Benutzer & Gruppen → Neuer Benutzer*

**2. Kontakt/Person anlegen (oder vorhandenen nutzen)**
In Dolibarr: *Drittes → Kontakte/Adressen → Neuer Kontakt*

**3. Benutzer mit Kontakt verknüpfen** *(Pflicht!)*
Im Benutzerprofil unter *„Weitere Informationen"* → *„Verlinkter Kontakt"* → Kontakt aus Schritt 2 auswählen und speichern.

**4. Techniker einem Serviceauftrag zuweisen**
Im Serviceauftrag: Tab *„Kontakte/Adressen"* → Kontakt hinzufügen → Typ **„Techniker (TECH)"** wählen.

Ab diesem Zeitpunkt sieht der Techniker diesen Serviceauftrag in der PWA — inklusive aller Details, Dateien, Fotos und Checklisten.

> **Hinweis:** Fehlt die Verknüpfung in Schritt 3 (`llx_user.contact_id`), sieht der Techniker nur Aufträge, bei denen er selbst der Ersteller ist. Zur Prüfung:
> ```sql
> SELECT login, contact_id FROM llx_user WHERE login = 'techniker_login';
> ```

---

### Checklisten-Admin

Setup -> Equipment Manager -> Checklisten

- Vorlagen anzeigen und bearbeiten
- Abschnitte und Prüfpunkte verwalten
- Anlagentyp-Zuordnung

-----

## Update

### Backup vor dem Update

```bash
# Datenbank sichern
mysqldump -u root -p dolibarr \
  llx_equipmentmanager_equipment \
  llx_equipmentmanager_intervention_equipment \
  llx_equipmentmanager_equipment_socpeople \
  llx_equipmentmanager_checklist_templates \
  llx_equipmentmanager_checklist_sections \
  llx_equipmentmanager_checklist_items \
  llx_equipmentmanager_checklist_results \
  llx_equipmentmanager_checklist_item_results \
  > equipmentmanager_backup_$(date +%Y%m%d).sql
```

### Update durchführen

```bash
cd /var/www/dolibarr/htdocs/custom/equipmentmanager
git pull

# In Dolibarr:
# 1. Modul deaktivieren
# 2. Modul aktivieren (führt SQL-Updates aus)
# 3. Browser-Cache leeren
```

### Update auf v3.0

```bash
# SQL-Migration für Checklisten ausführen:
mysql -u dolibarr -p dolibarr < sql/llx_equipmentmanager_v3.0.sql
mysql -u dolibarr -p dolibarr < sql/llx_equipmentmanager_checklist.data.sql
```

-----

## Troubleshooting

**Equipment erscheint nicht im Dashboard?**

- Wartungsvertrag = Aktiv?
- Wartungsmonat gesetzt?
- Aktueller oder nächster Monat?

**Checkliste wird nicht angezeigt?**

- Equipment als "Wartung" (nicht "Service") verknüpft?
- Checklisten-Template für Anlagentyp vorhanden?

**PWA funktioniert nicht?**

- HTTPS erforderlich (außer localhost)
- Browser-Cache leeren
- Service Worker neu registrieren

-----

## Contributing

Pull Requests sind willkommen!

```bash
git checkout -b feature/NeuesFeature
git commit -m 'Add: Tolles Feature'
git push origin feature/NeuesFeature
# -> Pull Request erstellen
```

-----

## Lizenz

GPL v3 oder höher

-----

## Autor

**Gerrett84** - [GitHub](https://github.com/Gerrett84)

-----

**Feedback?** -> [GitHub Issues](https://github.com/Gerrett84/dolibarr_equipmentmanager/issues)

-----

**Current Version:** 6.4.0
**Released:** Januar 2027
**Compatibility:** Dolibarr 16.0+ (getestet mit 22.x bis 24.0)
