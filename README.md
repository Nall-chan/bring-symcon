[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-bring-einkauflisten-in-symcon/139030)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/bring-symcon/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)
[![Run Tests](https://github.com/Nall-chan/bring-symcon/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# Bring-Symcon  <!-- omit in toc -->

Einbinden von `Bring!` Einkauflisten in IPS.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Library](#zur-library)
  - [Zur Integration von Geräten](#zur-integration-von-geräten)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltende Module](#4-enthaltende-module)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

----------

## 1. Funktionsumfang

- Anmelden mit dem Konto bei Bring! (E-Mail-Adresse und Passwort).
- Anlegen der Einkaufslisten des Kontos als Instanzen in Symcon (über einen Konfigurator).
- Anzeigen der Artikel einer Liste (Kaufen / Zuletzt verwendet) als Textbox-Variable und in der Kachel-Visualisierung.
- Artikel hinzufügen, entfernen und mit einer Spezifikation versehen (Textbox, Kachel, PHP-Funktionen).
- Senden von Bring! Benachrichtigungen an die Mitglieder einer Liste, auch automatisch nach Änderungen aus Symcon.

## Vorbemerkungen

### Zur Library

- Bring! bietet keine offizielle, dokumentierte Schnittstelle für Privatanwender. Die Library nutzt die Schnittstelle der Bring! Web-App (`web.getbring.com`). Diese Schnittstelle wurde aus dem Datenverkehr der Web-App analysiert (Grundlage für die Endpunkte war [helvete003/bring-api](https://github.com/helvete003/bring-api), das Repository enthält keine Lizenzangabe, Code wurde nicht übernommen).
- Ändert Bring! die Schnittstelle, kann die Library ohne Vorankündigung nicht mehr funktionieren.
- Die Library ist nicht von Bring! (Bring! Labs AG) autorisiert oder unterstützt. Bring!-Bilder (Artikel-Icons) und der Artikelkatalog werden von den Servern von Bring! geladen und in einem Cache-Ordner im Temp-Verzeichnis des Systems zwischengespeichert.
- Nicht umgesetzt sind u.a. das Anlegen eigener Artikel mit eigenen Icons sowie das Verwalten von Listen und deren Mitgliedern.

### Zur Integration von Geräten

- Für die Anmeldung werden die Zugangsdaten (E-Mail-Adresse und Passwort) des Bring!-Kontos benötigt.
- Das Passwort wird auf dem Symcon-System gespeichert, damit sich das Konto nach einem Verbindungsverlust oder einem abgelaufenen Token automatisch wieder anmelden kann. Es wird weder im Debug ausgegeben noch in der Konfiguration angezeigt. Beim Abmelden wird es gelöscht.
- Die Zugangsdaten werden nur an Bring! gesendet. Wer Zugriff auf die Konsole oder das Dateisystem des Symcon-Systems hat, kann die gespeicherten Daten jedoch lesen. Ein eigenes Konto nur für Symcon, das die Listen teilt, ist daher empfehlenswert.

## 2. Voraussetzungen

- IP-Symcon ab Version 8.1
- Account bei Bring!

## 3. Software-Installation
  
Über den 'Module-Store' in IPS das Modul `Bring!` hinzufügen.  

![Module-Store](imgs/install.png)  

Nach der Installation über den Store, wird abgefragt ob ein ([Konfigurator](Bring%20Configurator/README.md)) von diesem Modul automatisch angelegt werden soll.  

![Module-Store](imgs/install2.png)  
![Module-Store](imgs/install3.png)  

Dadurch wird automatisch die benötigte [Bring! Account-Instanz (IO)](Bring%20Account/README.md) erstellt.  

![Module-Store](imgs/install4.png)  

Die weitere Konfiguration ist in der [Konfigurator-Instanz](Bring%20Configurator/README.md#4-einrichten-der-instanzen-in-ip-symcon) beschrieben.  

Allgemeine Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

## 4. Enthaltende Module

- **Bring Konto** ([Dokumentation](Bring%20Account/README.md))  
  IO-Modul für einen Bring! Konto.  

- **Bring Konfigurator** ([Dokumentation](Bring%20Configurator/README.md))  
  Konfigurator um alle Listen eines Accounts in Symcon anzulegen.  

- **Bring List** ([Dokumentation](Bring%20List/README.md))  
  Eine Einkaufliste des Accounts als Instanz in Symcon.  

## 5. Anhang

### 1. GUID der Module

| Modul               | Typ          | Prefix |                  GUID                  |
| :------------------ | :----------- | :----: | :------------------------------------: |
| Bring! Account      | IO           | BRING  | {C6D2590B-D9DB-113F-5EF1-9323E7B9DBDA} |
| Bring! Konfigurator | Configurator | BRING  | {8D4CE681-3632-57A4-AE9D-7265B716B913} |
| Bring! List         | Gerät        | BRING  | {44D63530-0E14-8B8F-3E1A-A79728240524} |

----------

### 2. Changelog

**Version 1.41:**  

**Fehlerbehebungen:**  

- Bring List: Bei vielen eigenen Artikeln meldete Symcon seit Version 1.40 bei jeder Aktualisierung der Liste `Buffer 'UserDefinedItems' ist über 256 kB`. Die Instanz speichert von den eigenen Artikeln jetzt nur noch Name und zugeordnetes Bild  

**Version 1.40:**  

> [!IMPORTANT]
> Bring List: Die Eigenschaft `Kachel Visualisierung aktivieren` entfällt. Ob die eigene Kachel oder die Liste der Statusvariablen erscheint, wird in der Visualisierung an der Kachel eingestellt.  

**Neue Funktionen und Aktionen:**  

- Bring List: Neue Funktion `BRING_RemoveItem` entfernt einen Artikel ganz aus der Liste  
- Bring List (Kachel): Namen eines Artikels ändern (z. B. Schreibfehler) und Einträge unter `Zuletzt verwendet` ganz entfernen  
- Bring List (Kachel): Benachrichtigungen an die Mitglieder der Liste senden und einen Artikel als dringend melden, jeweils mit Sicherheitsabfrage  
- Bring List (Kachel): Abhaken lässt sich einige Sekunden lang rückgängig machen  
- Bring List (Kachel): Die Suche zeigt Treffer aus der Liste, aus `Zuletzt verwendet` und aus dem Artikelkatalog zum Antippen  

**Geändertes Verhalten:**  

- Alle Instanzen zeigen den angemeldeten Benutzer (E-Mail-Adresse des Bring! Kontos) als Zusammenfassung im Objektbaum  
- Bring Account: Meldet Bring! zu viele Anfragen (HTTP 429), sendet das Konto für die von Bring! genannte Wartezeit (höchstens 15 Minuten, ohne Angabe 5 Sekunden) keine Anfragen mehr und lehnt sie mit einer Meldung ab  
- Bring List: Die Kachel wurde neu gestaltet. Sie nutzt die Farben der Visualisierung (auch im dunklen Design) und zeigt je nach Größe die Anzahl der Artikel (1 × 1), die Einkaufsliste mit Eingabefeld (3 × 2) oder den vollständigen Aufbau mit Auswahl `Kaufen` / `Zuletzt verwendet`  
- Bring List (Kachel): Die Angabe zu einem Artikel wird über den Stift in der Zeile geändert, die Liste wird über `Stand <Uhrzeit>` neu geladen  

**Fehlerbehebungen:**  

- Bring List: Ein in der Bring!-App geändertes Bild eines eigenen Artikels erschien erst nach dem Übernehmen der Konfiguration, jetzt mit der nächsten Aktualisierung der Liste  

**Version 1.30:**  

> [!IMPORTANT]
> Beim Abmelden in der Bring! Konto-Instanz wird jetzt auch das gespeicherte Passwort gelöscht, nach dem Abmelden erfolgt keine automatische Anmeldung mehr. Für eine erneute Anmeldung müssen die Zugangsdaten wieder eingegeben werden.  
> Der Konfigurationsdialog der Bring! Konto-Instanz zeigt das gespeicherte Passwort nicht mehr an, beim Anmelden muss es neu eingegeben werden.  

**Geändertes Verhalten:**  

- Bring! Konto: Nach einem Verbindungsverlust oder abgelaufener Anmeldung wird die Anmeldung automatisch wiederhergestellt. Bei vorübergehenden Fehlern wird nach 60 Sekunden erneut versucht, nach drei Fehlversuchen in Folge zeigt die Instanz den neuen Status `Verbindungsfehler` (202)  
- Bring List: Neue Statuscodes (aktiv, inaktiv ohne aktives Konto, keine Liste ausgewählt, Anfrage an Bring! fehlgeschlagen)  
- Fehlermeldungen werden an den Aufrufer ausgegeben (Aktion, Skript, Formular) und sind übersetzt; die PHP-Funktionen prüfen ihre Parameter (leerer Artikelname, ungültiger Benachrichtigungstyp)  
- Textbox-Variable: Leere Zeilen werden ignoriert, mehrfach eingetragene Artikel zählen einmal  
- Der Artikelkatalog wird mindestens alle 7 Tage neu geladen  
- Die Kachel entfernt Artikel, die in der Bring!-App gelöscht wurden  
- Das Debug enthält keine Passwörter, Tokens und Cookies mehr  
- Hinweis zum Aktualisierungsintervall im Konfigurationsdialog der Liste  
- Bring List: Ab Symcon 9.1 wird die eigene Kachel auch maximiert (Visualisierungstyp `Vollbild`) angezeigt  
- Bring List: Die Kachel hat einen Knopf zum Neuladen der Liste (z. B. nach Änderungen in der Bring!-App)  

**Fehlerbehebungen:**  

- Anmeldung schlug mit einem Fehler fehl, wenn Bring! das Profilbild als `image/jpeg;charset=UTF-8` auslieferte  
- Artikel mit Sonderzeichen (z.B. `'`) im Namen konnten die Kachel zerstören  
- Beim Abhaken der Artikel ohne Verbindung zu Bring! erschien keine Fehlermeldung  
- Artikel mit dem Namen `search`, `container` oder `purchase` störten die Kachel  
- Spezifikation eines Artikels an erster Stelle von `Zuletzt verwendet` wurde nicht korrekt übernommen  
- Fehlgeschlagene Downloads von Artikelbildern führten dauerhaft zu leeren Bildern  
- `BRING_SendNotify` und `BRING_SendUrgentItemNotify` brachen nach dem Senden mit einem Fehler ab  
- Variable `Liste neu laden` verursachte beim Anlegen der Instanz eine Warnung  
- Bring List: In der Kachel konnten in der Symcon App (Android und iOS) Artikel nicht zuverlässig hinzugefügt und Spezifikationen nicht zuverlässig geändert werden  

**Version 1.20:**  

- Version für Symcon 8.1 und neuer  
- Durchgängige Nutzung von Darstellungen anstatt von Profilen  

**Version 1.10:**  

- Details konnten im WebFront nicht bearbeitet werden  

**Version 1.00:**  

- Beta Release für Symcon 7.1  

----------

### 3. Spenden  
  
Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share) 

## 6. Lizenz

IPS-Modul:  
[Custom NC-SA](LICENSE)  
