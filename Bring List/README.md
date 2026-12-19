[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-bring-einkauflisten-in-symcon/139030)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/bring-symcon/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)
[![Run Tests](https://github.com/Nall-chan/bring-symcon/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# Bring List  <!-- omit in toc -->

Abbilden einer Einkaufliste in Symcon.  

## Inhaltsverzeichnis<!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Abbilden einer Bring!-Liste in Symcon (Artikel unter `Kaufen` und `Zuletzt verwendet`)
- Artikel hinzufügen, abhaken (nach `Zuletzt verwendet` verschieben) und mit einer Spezifikation versehen, per Textbox, Kachel oder PHP-Funktion
- Eigene Kachel für die Kachel-Visualisierung mit Artikelbildern, Suche und Benachrichtigungen an die Mitglieder der Liste
- Senden von Bring! Benachrichtigungen, auf Wunsch automatisch nach Änderungen aus Symcon
- Automatische Aktualisierung der Liste in einstellbarem Intervall

## 2. Voraussetzungen

- IP-Symcon ab Version 8.1
- Eine [Bring! Konto-Instanz](../Bring%20Account/README.md), bei der ein Konto angemeldet ist

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [Bring!-Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Die Instanzen für die Listen eines Kontos werden am einfachsten über den [Bring! Konfigurator](../Bring%20Configurator/README.md) angelegt.  

__Konfigurationsseite:__  

![Instanzen](imgs/config.png)  

| Eigenschaft                                                 | Name                              | Typ    | Standardwert | Beschreibung                                                                                                                                                  |
| ----------------------------------------------------------- | --------------------------------- | ------ | ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Liste                                                       | listUuid                          | string | (leer)       | UUID der gewünschten Liste, die Auswahl zeigt die Namen der Listen des Kontos                                                                                 |
| Aktualisierungsintervall                                    | RefreshInterval                   | int    | 0            | Intervall in Sekunden für den Download der Liste (0 = keine automatische Aktualisierung, empfohlen sind 60 Sekunden oder mehr)                                |
| Textbox-Variable erstellen                                  | EnableTextboxVariable             | bool   | true         | Textbox mit den Artikeln unter `Kaufen`                                                                                                                       |
| Schaltfläche zum Aktualisieren erstellen                    | EnableRefreshIntegerVariable      | bool   | true         | Für manuellen Download der Liste                                                                                                                              |
| Schaltfläche zum Senden von Benachrichtigung erstellen      | EnableNotificationIntegerVariable | bool   | true         | Versendet eine Bring! Benachrichtigung                                                                                                                        |
| Textfeld zum Senden einer Artikelbenachrichtigung erstellen | EnableNotificationStringVariable  | bool   | true         | Textfeld, dessen Inhalt als Benachrichtigung `dringend benötigt` gesendet wird                                                                                |
| Automatische Benachrichtigung senden                        | AutomaticallySendNotification     | int    | 0            | Zeit in Sekunden, nach der eine Änderung der Liste aus Symcon eine Bring! Benachrichtigung `CHANGED_LIST` sendet. Zulässig sind `0` (nie), `1`, `15`, `30`, `60` |

Beispiel zum Setzen der Eigenschaften per Script:  

```php
IPS_SetProperty(12345, 'listUuid', '527a5b13-88b9-4743-a693-3de79cabe093');
IPS_SetProperty(12345, 'RefreshInterval', 300);
IPS_SetProperty(12345, 'AutomaticallySendNotification', 0);
IPS_ApplyChanges(12345);
```

> [!NOTE]
> Wird eine Variable abgewählt, wird sie beim Übernehmen gelöscht. Die Namen der Variablen werden vom Modul nie verändert.

__Status der Instanz:__

| Status | Bedeutung                                                                                         |
| :----: | :------------------------------------------------------------------------------------------------ |
|  102   | Aktiv                                                                                             |
|  104   | Inaktiv, die [Bring! Konto-Instanz](../Bring%20Account/README.md) ist nicht aktiv                 |
|  201   | Es ist keine Liste ausgewählt oder die Listen-ID ist ungültig                                     |
|  202   | Die Anfrage an Bring! ist fehlgeschlagen, die Liste konnte nicht geladen werden                   |

## 5. Statusvariablen

Die Statusvariablen/Kategorien werden automatisch angelegt. Das Löschen einzelner kann zu Fehlfunktionen führen.

### Statusvariablen <!-- omit in toc -->

| Ident      | Name                                    | Typ    | Beschreibung                                                                                                    |
| ---------- | --------------------------------------- | ------ | --------------------------------------------------------------------------------------------------------------- |
| TextBox    | Kaufen                                  | string | TextBox mit allen Artikeln der Liste unter `Kaufen`, ein Artikel je Zeile im Format `Artikel (Spezifikation)`.  |
| Reload     | Liste neu laden                         | int    | Aktions-Variable für neu laden der Liste.                                                                       |
| Notify     | Sende Benachrichtigung                  | string | Senden von einer Bring! Benachrichtigung (`SHOPPING_DONE`, `GOING_SHOPPING`, `CHANGED_LIST`)                    |
| UrgentItem | Sende dringende Artikelbenachrichtigung | string | Text wird als dringende Artikelbenachrichtigung versendet                                                       |

__Bearbeiten der Textbox `Kaufen`:__  

Wird der Text der Variable geändert, werden die Unterschiede zur Liste an Bring! gesendet:  

- Eine neue Zeile fügt den Artikel der Liste hinzu.
- Eine entfernte Zeile verschiebt den Artikel nach `Zuletzt verwendet`.
- Ändert sich der Text in der Klammer, wird die Spezifikation des Artikels geändert.
- Leere Zeilen werden ignoriert, ein mehrfach eingetragener Artikel zählt einmal.

## 6. Visualisierung

### Kachel Visualisierung

![Kachel 1 × 1](imgs/tile_instance_1x1.png)  

![Kachel 3 × 2](imgs/tile_instance_3x2.png)  

![Kachel 7 × 4](imgs/tile_instance_7x4.png)  

![Kachel maximiert](imgs/tile_instance_max.png)  

Die Kachel folgt den Farben der Visualisierung (auch im dunklen Design) und passt ihren Inhalt an die Größe an:  

- 1 × 1: Anzahl der Artikel, die zu kaufen sind.  
- 3 × 2: Eingabefeld und die Artikel, die zu kaufen sind.  
- 7 × 4 und maximiert: links die Anzahl, die Benachrichtigungen und der Zeitpunkt der letzten Aktualisierung, rechts die Liste mit der Auswahl `Kaufen` / `Zuletzt verwendet` und dem Suchfeld. Ab etwa 900 Pixel Breite ist die Liste zweispaltig.  

Bedienung:  

- Ein Klick auf einen Artikel unter `Kaufen` hakt ihn ab (er wandert nach `Zuletzt verwendet`). Der Hinweis am unteren Rand bietet dafür einige Sekunden lang `Rückgängig` an.  
- Ein Klick auf einen Artikel unter `Zuletzt verwendet` setzt ihn wieder auf die Liste.  
- Der Stift klappt einen Artikel auf: Dort können der Name (z. B. bei einem Schreibfehler) und die Angabe (z. B. die Menge) geändert und der Artikel als dringend an die Mitglieder der Liste gemeldet werden. Bring! kennt kein Umbenennen, bei einem geänderten Namen wird der Artikel deshalb durch einen neuen ersetzt.  
- Der Papierkorb an einem Artikel unter `Zuletzt verwendet` entfernt ihn nach einer Sicherheitsabfrage ganz aus der Liste.  
- Das Eingabefeld sucht in beiden Listen und im Artikelkatalog von Bring!. Ein Klick auf einen Treffer oder die Eingabetaste (auf Smartphones und Tablets die Senden-Taste der Bildschirmtastatur) fügt den Artikel hinzu.  
- Die farbigen Schaltflächen senden eine Benachrichtigung an die Mitglieder der Liste, nach einer Sicherheitsabfrage. Beschriftung und Farbe stammen aus der Darstellung der Variable `Sende Benachrichtigung`.  
- `Stand <Uhrzeit>` lädt die Liste sofort neu.  

Die Schaltflächen für Benachrichtigungen und `Dringend melden` erscheinen nur, wenn die zugehörige Statusvariable in der Konfiguration aktiviert ist und ihre Aktion nicht deaktiviert wurde.  
Wer statt der eigenen Kachel die Liste der Statusvariablen sehen möchte, stellt das in der Visualisierung an der Kachel um.  
Artikel, die in der Bring!-App geändert werden, erscheinen nach der nächsten Aktualisierung der Liste auch in der Kachel.  
Ab Symcon 9.1 nutzt die Instanz den Visualisierungstyp `Vollbild`, damit die eigene Kachel auch maximiert angezeigt wird.  

### WebFront Visualisierung

![WebFront](imgs/webfront.png)  

> [!NOTE]
> Das klassische WebFront zeigt die Symbole der Variablen (Font Awesome) nicht an. Die Kachel-Visualisierung zeigt sie an.

## 7. PHP-Befehlsreferenz

Alle Funktionen geben im Fehlerfall `false` zurück und melden die Ursache als Fehlermeldung an den Aufrufer. `$InstanzID` ist in allen Funktionen die Objekt-ID der Bring! List-Instanz.  

```php
boolean BRING_UpdateList(integer $InstanzID);
```

Lädt die Liste neu, aktualisiert die Statusvariablen und die Kachel. Gibt `true` zurück, wenn die Liste geladen wurde.  

Beispiel:  

```php
BRING_UpdateList(12345);
```

-------

```php
array|false BRING_GetList(integer $InstanzID);
```

Lädt die Liste von Bring! und liefert sie als Array, ohne die Statusvariablen zu ändern. Die Schlüssel `purchase` (Artikel unter `Kaufen`) und `recently` (Artikel unter `Zuletzt verwendet`) enthalten je eine Liste von Artikeln mit `name` und `specification`. Weitere Schlüssel sind `status` und `uuid` der Liste.  

Beispiel:  

```php
$List = BRING_GetList(12345);
foreach ($List['purchase'] as $Item) {
    echo $Item['name'] . ' ' . $Item['specification'] . PHP_EOL;
}
```

-------

```php
boolean BRING_SendNotify(integer $InstanzID, string $NotificationType);
```

Sendet eine Bring! Benachrichtigung an die Mitglieder der Liste. Zulässige Werte für `NotificationType` sind `CHANGED_LIST` (Liste wurde geändert), `GOING_SHOPPING` (Einkauf beginnt) und `SHOPPING_DONE` (Einkauf erledigt). Andere Werte werden abgelehnt.  

Beispiel:  

```php
BRING_SendNotify(12345, 'SHOPPING_DONE');
```

-------

```php
boolean BRING_SendUrgentItemNotify(integer $InstanzID, string $ItemName);
```

Sendet eine Bring! Benachrichtigung vom Typ "dringend benötigt", mit dem Artikel aus `ItemName`. Der Artikelname darf nicht leer sein.  

Beispiel:  

```php
BRING_SendUrgentItemNotify(12345, 'Butter');
```

-------

```php
boolean BRING_AddItem(integer $InstanzID, string $ItemName, string $Specification);
```

Fügt einen Artikel der Liste unter `Kaufen` hinzu. Ist der Artikel bereits vorhanden, wird die Spezifikation geändert. `ItemName` ist der Name des Artikels und darf nicht leer sein, `Specification` ist eine freie Angabe (z.B. Menge oder Sorte) und darf leer sein. Die Funktion aktualisiert die Statusvariablen nicht, dazu `BRING_UpdateList` aufrufen.  

Beispiel:  

```php
BRING_AddItem(12345, 'Gouda', 'Scheiben');
```

-------

```php
boolean BRING_AddToRecentlyItem(integer $InstanzID, string $ItemName, string $Specification);
```

Verschiebt einen Artikel von `Kaufen` nach `Zuletzt verwendet` (Artikel abhaken). Aus der Liste gelöscht wird der Artikel dadurch nicht. Die Parameter entsprechen `BRING_AddItem`.  

Beispiel:  

```php
BRING_AddToRecentlyItem(12345, 'Gouda', 'Scheiben');
```

-------

```php
boolean BRING_RemoveItem(integer $InstanzID, string $ItemName);
```

Entfernt einen Artikel ganz aus der Liste, also aus `Kaufen` und aus `Zuletzt verwendet`. `$ItemName` ist der Name des Artikels, wie er in der Liste steht. Gibt `true` zurück, wenn Bring! die Anfrage angenommen hat, auch wenn es den Artikel in der Liste nicht gab.  

Beispiel:  

```php
BRING_RemoveItem(12345, 'Gouda');
```

--------

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

IPS-Modul:  
[Custom NC-SA](../LICENSE)  
