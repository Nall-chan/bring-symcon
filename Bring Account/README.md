[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-bring-einkauflisten-in-symcon/139030)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2Fbring-symcon%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/bring-symcon/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)
[![Run Tests](https://github.com/Nall-chan/bring-symcon/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/bring-symcon/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# Bring Konto  <!-- omit in toc -->

IO-Modul für einen Bring! Konto.  

## Inhaltsverzeichnis  <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Anmelden mit E-Mail-Adresse und Passwort bei Bring!
- Datenaustausch mit dem Online-Dienst für die [Bring! List](../Bring%20List/README.md)- und [Bring! Konfigurator](../Bring%20Configurator/README.md)-Instanzen
- Erneuert die Anmeldung automatisch vor ihrem Ablauf und meldet sich nach einem Verbindungsverlust oder ungültiger Anmeldung selbstständig mit den gespeicherten Zugangsdaten neu an

> [!NOTE]
> Das Passwort wird auf dem Symcon-System gespeichert, damit die automatische Anmeldung funktioniert. Es wird nicht im Konfigurationsdialog angezeigt und nicht im Debug ausgegeben. Beim Abmelden wird es gelöscht. Weitere Hinweise stehen in den [Vorbemerkungen der Library](../README.md#vorbemerkungen).

## 2. Voraussetzungen

- IP-Symcon ab Version 8.1
- Account bei Bring!
- Internetzugang des Symcon-Systems (HTTPS zu `api.getbring.com` und `web.getbring.com`)

## 3. Software-Installation

- Dieses Modul ist Bestandteil der [Bring!-Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Unter 'Instanz hinzufügen' kann das 'Bring! Konto'-Modul mithilfe des Schnellfilters gefunden werden.

![Instanzen](../imgs/inst.png)  

Allgemeine Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

__Konfigurationsseite:__

Sind keine Zugangsdaten für einen Login vorhanden, erfolgt eine Aufforderung zur Eingabe der Zugangsdaten.  
Über den Login/Logout Button ist jederzeit eine Änderung der Zugangsdaten möglich. Beim Abmelden werden die Sitzung und das gespeicherte Passwort gelöscht, die E-Mail-Adresse bleibt als Vorgabe für die nächste Anmeldung erhalten.  
![Instanzen](imgs/config1.png)  

Diese Instanz hat keine Eigenschaften, die per `IPS_SetProperty` gesetzt werden können. Die Zugangsdaten werden über den Dialog oder die Funktion [`BRING_SendLogin`](#7-php-befehlsreferenz) gesetzt.  

__Status der Instanz:__

| Status | Bedeutung                                                                                                            |
| :----: | :------------------------------------------------------------------------------------------------------------------- |
|  102   | Aktiv, angemeldet                                                                                                    |
|  104   | Inaktiv, es sind keine Zugangsdaten vorhanden (nicht angemeldet)                                                     |
|  201   | Fehler beim Login, die Zugangsdaten wurden von Bring! abgelehnt                                                      |
|  202   | Verbindungsfehler, drei Versuche in Folge sind fehlgeschlagen. Die Instanz versucht es alle 60 Sekunden erneut       |

Fehler werden zusätzlich im Meldungsfenster protokolliert.  

## 5. Statusvariablen

Dieses Modul erzeugt keine Statusvariablen.  

## 6. Visualisierung

Dieses Modul ist nicht zur Darstellung in einer Visualisierung gedacht.  

## 7. PHP-Befehlsreferenz

```php
string BRING_SendLogin(integer $InstanzID, string $Username, string $Password);
```

Meldet das Konto mit den übergebenen Zugangsdaten an und speichert sie. Damit können die Zugangsdaten per PHP-Script gesetzt werden.  

| Parameter     | Beschreibung                                    |
| :------------ | :---------------------------------------------- |
| `$InstanzID`  | Objekt-ID der Bring! Konto-Instanz              |
| `$Username`   | E-Mail-Adresse des Bring!-Kontos                |
| `$Password`   | Passwort des Bring!-Kontos                      |

Rückgabewert: Ein leerer String bei Erfolg, sonst der Fehlertext (z.B. `Ungültige Anfrage (400)` bei falschen Zugangsdaten). Bei falschen Zugangsdaten wird eine bestehende Anmeldung beendet und die Instanz zeigt den Status 201.  

Beispiel:  

```php
$Error = BRING_SendLogin(12345, 'meine@email.xyz', 'MeinTollesPassword');
if ($Error !== '') {
    echo 'Anmeldung fehlgeschlagen: ' . $Error;
}
```

> [!WARNING]
> Das Passwort steht dann im Klartext im Script. Besser ist die Eingabe im Konfigurationsdialog.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Die Library ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

IPS-Modul:  
[Custom NC-SA](../LICENSE)  
