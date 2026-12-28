# LoxBerry-Plugin Ultraschall Entfernung

Misst mit einem Ultraschallsensor den Abstand zu einer Fläche und meldet ihn dem
Loxone Miniserver — auf Wunsch umgerechnet in Füllstand (%) und Inhalt (Liter).
Typischer Einsatz: Zisterne, Regenwassertank, Heizöltank, Futtersilo.

## Neu in 1.2.38

- **Meldung „Sensor antwortet nicht“ berichtigt:** Die halbe Stunde bis zur Meldung zählt nur noch Zeit, in der das Plugin wirklich gemessen hat. Bisher zählte eine Pause des LoxBerry oder eine Aktualisierung mit; nach einer längeren Pause genügte dann eine einzige misslungene Messung.
- **Plugin ausgeschaltet:** Wurde der Haken „Plugin eingeschaltet“ herausgenommen, während „Der Ultraschallsensor liefert keine Messwerte mehr“ gemeldet war, blieb ein weiter stummer Sensor nach dem Einschalten unerwähnt, und nach einem behobenen Fehler kam Tage später noch „misst wieder“. Mit dem Ausschalten ist die Meldung jetzt erledigt: Ein stummer Sensor wird nach einer halben Stunde neu gemeldet, eine Entwarnung kommt nicht mehr.
- **Behoben – Entwarnung ging verloren:** Ließ sich „misst wieder“ in dem Augenblick nicht weitergeben, etwa weil der LoxBerry überlastet war, blieb die Entwarnung aus und der nächste Ausfall ebenfalls. Jetzt versucht es das Plugin erneut, erst nach einer Minute, dann in wachsendem Abstand bis zu einer Viertelstunde.
- **Ansagen und SignalBot:** Hat sich eine Störung schon erledigt, bevor die Meldung hinausgeht, wird sie nicht mehr gesendet. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Wer die Ansage ausschaltet, während eine Meldung noch auf das Ende der Sperre wartet, bekommt sie über SignalBot, sofern das eingeschaltet ist.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist, auch die Entwarnung. Bisher ging sie verloren.

## Neu in 1.2.37

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: Dienst, Alter der letzten gültigen Messung, Kalibrierung, Verbindung zum MQTT-Broker und MQTT-Gateway. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Gehen die Einstellungen verloren oder sind sie beschädigt, holt das Öffnen der Seite oder das nächste Update sie samt Aktionstoken aus der Zweitschrift zurück. Bisher legte es Vorgaben mit einem neuen Aktionstoken an und überschrieb damit auch die Zweitschrift. Diese wird jetzt bei jedem Speichern mitgeschrieben.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.2.36

- Die Knöpfe der Sprachausgabe und der Statusmeldungen antworten jetzt wie alle anderen mit einer Weiterleitung. Wird die Seite danach neu geladen, wird die Ansage nicht noch einmal ausgelöst.
- **Berichtigt – Entfernen eines anderen Plugins:** LoxBerry ruft beim Entfernen eines Plugins auch die Entfernungsskripte der Plugins auf, deren Name gleich beginnt. Dieses Plugin prüft jetzt, ob es selbst gemeint ist, und tut sonst nichts.
- **Neu – Reiter „Schaubild“:** Er zeigt die wichtigsten Werte als Bild, hell und dunkel und auch auf dem Telefon. Lässt sich dort etwas schalten, ist das ab Werk aus; bis dahin zeigt ein Probelauf, was gesendet würde. Darunter stehen die letzten 20 Befehle mit Quelle und Ergebnis.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.2.35

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 1.2.33

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` (in diesem Plugin lässt das Muster keinen Schrägstrich zu, ein solches Präfix ist also schon bisher weder einzugeben noch zu senden).
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 1.2.32

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 1.2.31

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 1.2.30

- **Geändert – gemeinsame Abfrage der Upgrade-Marke:** Der Takt alle fünf Minuten ruht während einer Aktualisierung jetzt mit dem gemeinsamen Block statt mit der eigenen Abfrage. Eine Marke bis 300 s in der Zukunft galt bisher; jetzt gilt sie nicht. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.2.29

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.2.28

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 1.2.27 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 1.2.27 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 1.2.27

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe „Einstellungen sichern“ und „Einstellungen zurückspielen“ arbeiten jetzt mit demselben Sicherungsmodul (1.2.2) wie die übrigen Plugins dieser Reihe.
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen des Plugins (`_plugin` = `LoxBerry-Plugin-Ultraschall`) und die Fassung (`_fassung`). Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen. Sicherungen von 1.2.10 bis 1.2.26 werden an ihrem Kopf `_hinweis` erkannt, deutsch wie englisch, und weiter angenommen; die Meldung sagt das. Sicherungen von 1.2.0 bis 1.2.9 hatten keinen Kopf und werden abgewiesen (bis 1.2.26 angenommen).
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und in den Blöcken der Sprachansagen. Die übrigen Einstellungen werden zurückgespielt. Bisher wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken. Das betrifft auch die Felder, die leer bleiben dürfen: Steht in der Sicherung keine Kalibrierung (`leer_cm`, `voll_cm`), kein Gesamtvolumen, kein UDP-Port oder keine feste Temperatur, bleibt der eingestellte Wert stehen. Gelöscht wird ein solcher Wert im Reiter Einstellungen.
  - Fehlt einer Sicherung eine Einstellung, die ihre Fassung noch nicht kannte (Endpunkt-Haken, Behälterform und feste Temperatur vor 1.2.18, die Sprachansagen vor 1.2.20), behält diese ihren geltenden Wert, und die Meldung nennt sie – jetzt auch die Sprachansagen, die bisher still den geltenden Wert behielten. Fehlt eine Einstellung, die jede Fassung mit Kopf geschrieben hat, wird die Datei abgewiesen, und die Meldung nennt sie mit Namen.
  - Nach dem Zurückspielen wird die Zweitschrift neben dem Konfigurationsordner geschrieben, auch wenn es noch keine gab; bisher entstand sie nur beim Update.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul und sind in allen Plugins dieser Reihe gleich.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, alle Beanstandungen werden genannt; geprüft wird wie beim Speichern im Formular, samt der Zusammenhänge (Trigger und Echo verschieden, kleinster unter größtem Wert, leer über voll, UDP nur mit Port). Das Aktionstoken gehört in die Datei, die Sprechtoken nicht; eine Datei mit Sprechtoken wird abgewiesen. Ein laufender Messdienst wird neu gestartet, ein angehaltener bleibt angehalten, und die Meldung sagt es.
- Am Gerät nicht gemessen. Gemessen wurde mit einem Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen aller 27 Vorfassungen von 1.2.0 bis 1.2.26.

## Neu in 1.2.26

- **Sprachansagen bleiben beim Speichern erhalten:** Von 1.2.20 bis 1.2.25 leerte jedes Speichern der Einstellungen, des Reiters MQTT und des Endpunkt-Hakens sowie jede Kalibrierung („leer“/„voll“ messen) die gespeicherten Sprachansagen. Danach galten wieder die Werksvorgaben der Ansagen; wer die Ansagen ausgeschaltet oder eigene Ziele eingetragen hatte, verlor das ohne Meldung. Jetzt geht das Feld der Sprachansagen beim Speichern unverändert durch. Wer mit einer dieser Fassungen Einstellungen gespeichert hat, sollte im Reiter Einstellungen die Sprachansagen einmal ansehen und, falls nötig, neu speichern.
- **Reiter Test:** Neue Zeile „Behält das Speichern der Einstellungen die Sprachansagen?“.

## Neu in 1.2.25

- **Ansage-Brücke des Dienstes:** `bin/us_ansage.php` nimmt eine LoxBerry-Wurzel nur noch an, wenn `config/plugins`, `data/plugins` und `config/system/general.json` vorhanden sind; sonst antwortet es mit `KENNUNG=WURZEL` und Rückgabewert 1.
- **Gemeinsames Sprachmodul 1.4.3:** Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.2.24

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.2.23

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Messung:** Ein Durchgang gilt nur noch, wenn mehr als die Hälfte der eingestellten Messungen brauchbar war. Ein einzelnes Rest-Echo ergibt nicht mehr `valid=1` mit 0 %; der letzte gültige Wert bleibt stehen, und `last_error` nennt den Grund.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 1.2.22

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Vorlage oder Sicherung.

## Neu in 1.2.21

- Die Oberfläche zeigt PHP-Fehler nicht mehr im Browser an: Sie verrieten Serverpfade und hätten heruntergeladene Dateien beschädigt.

## Neu in 1.2.20

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** bei eingeschaltetem Plugin: Der Sensor liefert seit 30 Minuten keine Messwerte, und wieder da (nur nach einer angesagten Störung); nachts schweigt das. Nichts ist dringend: Das Plugin kennt keine Schwellen für den Füllstand.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Dienst wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.


## Neu in 1.2.19

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung an Messung, MQTT oder UDP:

* **Selbsttest MQTT-Gateway V2:** Reiter *Test*, „Zustand des Dienstes“ und „MQTT-Gateway“, zeigen eine neue Zeile
  „V2-Haken“. Sie liest `config/system/subscriptions.json` und nennt jedes Thema der Hakenliste (Reiter
  *Einbindung in Loxone*, Schritt 2), das im Gateway nicht angehakt ist, und jedes, dem „Noncached“ fehlt
  (`valid`, `online`; `status/ok`, wenn es angehakt ist). Unter Gateway V1 oder bei ausgeschaltetem MQTT „trifft nicht
  zu“. Hakenliste und Prüfung kommen aus derselben Feldtabelle (`bin/us_vorgaben.json`).
* Unverändert: kein Befehlsweg (Entscheidung Gruppe 17), kein Sprachmodul.

## Neu in 1.2.18

Werte über das **MQTT-Gateway in einfache Virtuelle Eingänge** (Gruppe 17, Entscheidungen vom 25.10.2026), ein
neues `postroot.sh` für I2C, dazu Behälterform und feste Temperatur – beide ab Werk ohne Wirkung.

* **Namenstabelle statt Vorlage:** Die Vorlage „Eingänge (MQTT)“ (ein Virtueller HTTP-Eingang mit
  `http://localhost`) ist entfallen. Im Reiter „Einbindung in Loxone“ steht je Thema der Name, den das
  MQTT-Gateway vergibt (`ultraschall_level` usw.), mit Kopierknopf, Fehlwert, Retain und Haken für Gateway V2
  (sieben Haken, `valid` und `online` mit „Noncached“). Die UDP-Vorlage bleibt.
* **−1 = keine Aussage:** `level`/`liter` ohne Kalibrierung bzw. ohne Gesamtvolumen sind künftig −1 statt nicht
  gesendet; `distance`/`level`/`liter` −1, solange seit dem Start nie gültig gemessen wurde. Bei einer einzelnen
  ungültigen Messung bleibt der letzte gültige Wert stehen, `valid=0` sagt es (Trockenlaufschutz und
  Verbrauchsrechnung im Musterprojekt). Der Endpunkt meldet `LEVEL=-1`/`LITER=-1` statt leerer Felder.
* **Lebenszeichen in Hausform:** neu `status/zaehler`, `status/ok`, `status/ts` je Lauf des Plugins – auch bei
  ausgeschaltetem Plugin, solange der Dienst läuft; dann einmal `valid=0` und `last_error` „Plugin
  ausgeschaltet“. `zaehler`, `ts` und `online` gehen für bestehende Anlagen weiter hinaus.
* **Endpunkt abschaltbar:** Haken `endpunkt_ein` (Reiter Einbindung, zugeklappt „Bestehende Anlagen“).
  Neuinstallation aus; nach dem Update bleibt er bei bestehenden Anlagen an (Lese-Regel und `postupgrade.sh`).
* **`postroot.sh` (neu, als root):** I2C in `config.txt` (eine ausdrückliche Abschaltung bleibt), `i2c-dev`
  nur, wenn es nirgends eingetragen ist (`/etc/modules` wird nie angefasst), Modul laden, Gruppen `i2c`/`gpio`;
  nur was fehlt, mit ehrlichem Neustarthinweis. `postinstall.sh` prüft nur noch. Die Deinstallation lässt I2C
  und die Gruppen stehen und sagt es.
* **Behälterform** (linear / liegender Zylinder / Kugel) und **feste Temperatur** im Reiter Einstellungen.
* **Korrekturen:** Start auch nach dem Zurückspielen (`bin/us_start.sh`), atomares Kopieren und Ordnerschutz
  in allen Haken, Token-Ausnahme nur noch für „Neues Token“, Reiterklick ohne Neuladen, Token in „Konfiguration
  anzeigen“ maskiert, Hilfelink auf die eigene Wiki-Seite, Wächter mit Neustart- und Meldungsbremse, −300-Toleranz
  der Upgrade-Marke, Prüfzeilen (Leiste, Themen mit „/“), SUBACK beim Abräumen, Client-Kennung, Brokerport ohne
  Absturz, Protokoll kappen über eine Nebendatei, Hinweise des Messlaufs übersetzt, SRF02-Totzone, Präfixschutz
  beim Abräumen. „Jetzt messen“ im Reiter Test ist grün (liest nur).
* Gerendert unter PHP 7.4, 8.4 und 8.5 (deutsch und englisch), nicht am Gerät angesehen.

## Neu in 1.2.17

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild); ohne diese
Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei ‚En‘ entfernen.

## Neu in 1.2.16

Nur Texte im Reiter „Einbindung in Loxone“, in der Hilfe und hier; kein Verhalten geändert.

* **Ein Importweg überall:** Schritt 3 sagte „Rechtsklick auf den Miniserver → Vorlage einfügen“,
  der Kasten in Schritt 5 „Peripherie → Virtuelle Eingänge → Vorlage importieren“, die Hilfe
  „Vorlage einfügen“. Jetzt steht an allen drei Stellen (deutsch und englisch) der in Loxone Config
  gemessene Weg: im Baum links **Virtuelle Eingänge** wählen, dann im Menüband
  **Vordefinierte HTTP-Geräte → Vorlage Importieren…**.
* **Einleitung des Reiters:** Sie nennt jetzt den ganzen Umfang der Seite – Kachel mit Füllstand und
  Inhalt, Verbrauch von heute und gestern, Reichweite in Tagen, Trockenlaufschutz für die Pumpe und
  die Meldungen (Stand niedrig oder hoch, bald nachfüllen, Sensor ausgefallen oder misst nicht).
  Bisher hieß es nur „eine Kachel und, wenn man will, eine Warnung bei niedrigem Stand“.
* Gerendert unter PHP 7.4, 8.4 und 8.5 (deutsch und englisch), nicht am Gerät angesehen.

## Neu in 1.2.15

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): Der Reiter „Einbindung in
Loxone“ zeigt in Schritt 5 die Seite „Füllstand, Verbrauch und Meldungen“ mit einem Bild und
Schritt-für-Schritt-Anleitung – 36 statt 15 Zeilen, dazu Abstand und Lebenszeichen, Ausfallerkennung
über den Zähler, der Fehlertext als Virtueller Texteingang, Meldungen „misst nicht“, „Füllstand hoch“
und „bald nachfüllen“, ein Trockenlaufschutz für die eigene Pumpe und der Verbrauch von gestern mit
Reichweite in Tagen.

* **UDP-Vorlage mit eigenem Titel:** Die Vorlage des Knopfs „Vorlage: Eingang (UDP)“ heißt jetzt
  „Ultraschall Entfernung UDP“. Bis 1.2.14 trug sie denselben Gerätetitel wie die MQTT-Vorlage
  („Ultraschall Entfernung“); wer beide einlas, hatte zwei Geräte gleichen Namens in Loxone Config.
  Der Befehl `Ultraschall_Entfernung` bleibt, der Titel ist fest und in beiden Sprachen gleich.
* „Ultraschall ausgefallen“ (#11) hängt jetzt über ein ODER (#20) auch am Lebenszeichen: Es meldet
  auch einen Dienst, der läuft, aber nicht mehr misst.
* Textberichtigungen im Reiter: `last_error` kommt nicht über die Vorlage, sondern wird von Hand als
  Virtueller Texteingang angelegt; Schritt 4 verweist auf den Status „Behälter“ (#12) der Liste.
* Kein anderes Verhalten geändert. Gerendert unter PHP 7.4, 8.4 und 8.5 (deutsch und englisch), nicht
  am Gerät angesehen.

## Neu in 1.2.14

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei; die Baustein-Liste ist die dort in Loxone Config gebaute.

* Unter der Baustein-Liste (Schritt 5) steht das Bild der Seite „Ultraschall“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste neu (15 statt 14 Zeilen):** eine Zeile = ein Baustein, nur die Hauptvariante,
  so wie im Musterprojekt gebaut und verbunden. Die vier Eingänge `<Präfix>_level`, `_liter`,
  `_valid` und `_online` kommen aus der Vorlage „Ultraschall Entfernung“ (`_distance` steht nicht
  mehr in der Liste, die Vorlage legt ihn weiter an). Neu als eigene Zeilen: die Benachrichtigung
  „Ultraschall ausgefallen“ (#11, bisher „→ Benachrichtigung“ an der Einschaltverzögerung), der
  Analogspeicher „Stand bei Tagesbeginn (l)“ (#13, bisher „Merker (optional)“) und der Impuls um
  0:00 (#15), der ihn setzt. Unter der Tabelle zwei neue Hinweise: die Schwellen (Ein 18 %, Aus 25 %)
  nach dem eigenen Behälter wählen, und wie Impuls, Analogspeicher und Formel den Verbrauch seit
  Mitternacht rechnen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.13

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone, Schritt 5):** Die Spalte „Eingänge verbinden mit“
  nennt die Quellen in fester Form: `Ausgang von #8` statt „← #8“ (#9), `Ausgang von #3` statt „← #3“ (#13).
  Bei #11 steht der Folgebaustein jetzt in der Spalte „Baustein (Typ)“
  (`Einschaltverzögerung → Benachrichtigung`), die Spalte daneben nennt nur `Eingang = #10`.
  Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.12

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern** als Tabelle: Messdienst (mit PID), Plugin ein/aus, Sensor, letzter
  Messwert mit Alter und MQTT. Dieselben Werte standen bisher als Fließtext in einem blauen Kasten an dieser
  Stelle; der Kasten entfällt. Keine eigene Abfrage.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

**In Loxone:** Nichts zu ändern.

## Neu in 1.2.11

Kommentar zum Anmelde-Rückruf berichtigt (Verbesserungsliste Ultraschall-k1).
Gemessen mit
`Werkzeuge/connack_klartext_pruefen.py` gegen den Bau (15 von 15) und mit `ast.parse` (Programm gleich dem Original);
nicht am Gerät.

* **Für den Nutzer ändert sich nichts.** Berichtigt ist ein Kommentar in `bin/ultraschall.py`: Er sagte, das
  Prüfwerkzeug messe den Anmelde-Rückruf des Dienstes nicht. Seit dem Werkzeugstand vom 02.10.2026 misst es ihn
  (`mqtt_angemeldet()`, 15 von 15 Prüfungen). Der Programmtext ist unverändert.

**In Loxone:** Nichts zu ändern.

## Neu in 1.2.10

Durchgang mit vier Prüfern (Befunde: `Pruefung-Durchgang-2026-09-29/Ultraschall_BEFUNDE_UND_VERBESSERUNGEN.md`, Entscheidungen 1, 4, 8, 16, 19, 26).
Gemessen mit Sensor-Attrappen (SRF02, HC-SR04), eigenem Broker mit Retain und Letztem Willen und echtem paho 1.6.1 unter PHP 7.4, 8.3 und 8.5 sowie im Installer-Prüfstand; nicht am Gerät, nicht an einem echten Sensor.

* **Ehrlicher Messwert:**
  * Lässt sich der Sensor nicht öffnen, meldet der Endpunkt den letzten gültigen Wert mit `VALID=0`. Bisher kam der Altwert mit `VALID=1`.
  * Das Lebenszeichen läuft weiter, und der Sensor wird im Takt neu geöffnet.
  * Ein Durchgang mit Sensorfehlern gilt nur mit mehr als der Hälfte gültiger Messungen.
  * Ein Rohwert 0 ist nie gültig; `min_cm` ist mindestens 1.
  * Nur endliche Werte; Gesamtvolumen größer 0.
* **Ausfall erkennen:**
  * `OK=0` ab 3 × (Takt + Messdauer) und bei einem Zeitstempel aus der Zukunft.
  * Die Messung läuft mit Zeitgrenze; der Wächter startet einen hängenden Dienst neu.
  * Ohne Daten antwortet der Endpunkt mit 503 und Grund.
* **MQTT:**
  * `online=1` gleich nach jeder Wiederverbindung, danach alle Werte. Bisher stand `online` nach einem Abriss bis zum nächsten Durchgang auf 0.
  * Eine abgewiesene Anmeldung baut mit neu gelesenen Zugangsdaten neu auf.
  * „MQTT aus“ räumt ab; frühere Präfixe werden vorgemerkt und bei der Deinstallation geleert.
* **Nie zwei Dienste:** eine gemeinsame Startsperre für Wächter, Systemstart, Installer und Knopf, dazu eine Sperre im Dienst. Bisher liefen bei gleichzeitigem Start zwei Messdienste am selben Sensor.
* **Speichern:**
  * PRG; bei einer Beanstandung wird nichts gespeichert, auch nicht über den Kalibrierknopf.
  * Nichts wird still berichtigt; die Eingaben kommen markiert zurück.
  * Die eigene Sicherung lässt sich zurückspielen; „Sichern“ warnt; ein leeres Token behält das geltende.
  * Wer aus 1.2.10 Werte mitbringt, die jetzt beanstandet werden, berichtigt sie einmal; ein Kasten nennt die Felder.
* **Oberfläche:**
  * Die englische Oberfläche ist vollständig englisch.
  * Neue Prüfzeilen für den MQTT-Schalter und die Anmeldung am Broker.
  * „Dienst anhalten“ meldet ehrlich.
* **Installer:** Eine Neuinstallation spielt keine alte Zweitschrift ein (`.alt` und Warnung, `preinstall.sh`), ein Update keine aus einem früheren Vorgang.

## Neu in 1.2.9

Sammelnachzug vom 30.09.2026, sonst keine Änderung: `curl_close()` wird nur
noch unter PHP 7 aufgerufen. Ab PHP 8.0 wirkt der Aufruf nicht mehr, und
PHP 8.5 meldet ihn zur Laufzeit als veraltet. Bei eingeschalteter
Fehleranzeige konnte diese Meldung vor einer Antwort an Loxone landen. Am
LoxBerry mit PHP 7.4 ändert sich nichts.

## Neu in 1.2.8

Alle Punkte in WSL/Ubuntu gemessen (24.09.2026), der MQTT-Teil **am
empfangenen Paket**: der echte Dienst mit echtem paho 1.6.1 gegen einen
eigenen Broker mit Retain-Speicher und Letztem Willen. **Am Gerät und am
Broker der Anlage ist nichts davon nachgemessen**, der Sensor war eine
Attrappe. Prüfstände und Protokolle: `Pruefung-Ultraschall-1.2.8/` im
Arbeitsordner.

### Die alte Fehlermeldung blieb für immer stehen

`last_error` ging zurückbehalten hinaus, seine Löschung aber nicht: ein leerer
Wert wird nie retained gesendet, und ein flüchtiges Leer ändert am Broker
nichts. Gemessen: Sensor erst gestört, dann wieder gut — der Dienst misst
150 cm, und im Broker steht weiter „Sensor auf Adresse 0x70 antwortet
nicht". Nach jedem Neustart von Miniserver oder Gateway kam dieser Text
wieder als aktuell heraus.

Seit 1.2.8 gilt die Entscheidung vom 19.09.2026: **was der Dienst über sich
selbst sagt, ist nie retained** — `last_error` (sein Fehlertext) und `valid`
(ob sein eigenes Lesen des Sensors gelang). Beide gehen flüchtig. Der Preis:
nach einem Neustart fehlen sie bis zum nächsten Messtakt.

### Der Letzte Wille als Paar — und die Deinstallation räumt ab

`online` ist jetzt das **einzige** zurückbehaltene Thema: `1` beim Verbinden
und in jedem Durchgang, `0` als Letzter Wille, den der **Broker** setzt,
wenn die Verbindung abbricht (auch bei einem Absturz), und `0` vom Dienst
selbst beim Anhalten. Loxone sieht damit auch nach einem Neustart, dass der
Dienst fehlt. Das ist nach Regeln/07 nur erlaubt, wenn beides auf demselben
Thema retained geht **und** die Deinstallation das Thema abräumt — genau
das fehlte: am 13.09.2026 stand `ultraschall/online 0` eines längst
entfernten Dienstes im Broker.

* `uninstall` ruft `ultraschall.py --mqtt-leeren`: alle Themen der Linie
  unter dem eingestellten Präfix werden am Broker gelöscht und
  **nachgelesen**; die Meldung sagt, was wirklich geschah. Ein fremdes Thema
  unter demselben Präfix bleibt stehen.
* Wird das Präfix im Lauf geändert, räumt der Dienst das alte ab.

### Altlasten aus Vorfassungen: einmal, nachgelesen, mit Merker

1.2.6 und 1.2.7 schickten bei **jeder** Verbindung blind leere Nutzlasten
auf alle flüchtigen Themen, ohne nachzusehen, ob dort etwas steht, und ohne
nachzulesen. `valid` und `last_error` aus 1.2.6/1.2.7 räumte das nie ab.
Jetzt sieht der Dienst beim Verbinden nach, was von seinen flüchtigen
Themen noch retained im Broker steht, löscht genau das, liest nach und setzt
**erst dann** den Merker `data/plugins/<ordner>/retain_altlast` (Kennung,
Präfix und Themenliste — ein Merker einer anderen Fassung zählt nicht).
Bleibt etwas stehen, gibt es keinen Merker, eine Zeile im Protokoll und
stündlich einen neuen Versuch.

### Prozesse: argumentweise erkannt, vor jedem Signal geprüft

Ein Prozess gilt nur noch als Messdienst, wenn er **genau** zwei Argumente
hat: einen Python-Interpreter und den vollen Pfad dieser Installation.
Bis 1.2.7 genügte in Oberfläche, `uninstall`, `preupgrade.sh` und Wächter,
dass eines der ersten beiden Argumente der Skriptpfad war. Gemessen:

* `uninstall` (als root), `preupgrade.sh` und der Knopf „Dienst anhalten"
  beendeten `tail <skript> -f` und einen Prozess mit dem Skriptpfad als
  Namen;
* `uninstall` und `preupgrade.sh` schickten nach „kill" ein „kill -9" auf
  dieselbe Nummer, nur weil es sie noch gab — auch wenn sie inzwischen einem
  anderen Prozess gehörte; jetzt wird vor dem harten Signal neu gesucht;
* `preupgrade.sh` und der Knopf „Dienst anhalten" hielten nur **einen**
  Dienst an; ein zweiter lief weiter;
* `postinstall.sh` meldete mit `pgrep -f` einen Köder als gestarteten
  Dienst und startete einen zweiten neben einem laufenden;
* der Wächter (`cron.05min`) hielt `tail <skript> -f` für den Dienst und
  startete den echten nicht.

### Keine Wurzel, kein Pfad ab „/"

Wurzel ist jetzt überall nur, was `config/plugins`, `data/plugins` **und**
`config/system/general.json` trägt — in `us_common.py`, `us_lib.php` und
allen vier Hakenskripten samt `uninstall`, für `$5`, `LBHOMEDIR` und die
Suche aufwärts. Ohne Wurzel wird gewarnt statt vollzogen. Gemessen in einem
fremden Baum ohne `general.json`: `uninstall` löschte dort Zweitschrift,
Marke und Cron-Eintrag, `preupgrade.sh` legte die Marke an (ohne `$5` sogar
unter `/data/plugins`), `postinstall.sh` spielte eine Zweitschrift zurück,
`postupgrade.sh` löschte eine Marke; `us_common.py` rechnete ohne Wurzel
`/config/plugins/…`, `us_t()` griff nach einem fest eingetragenen
Heimverzeichnis des Benutzers `loxberry` und nach `/templates/…`. Außerdem:

* der bloße Import von `us_common.py` legte `/run/shm/ultraschall` an — den
  Ordner einer laufenden Installation, auch aus einem ausgepackten Archiv;
  jetzt erst, wenn der Dienst schreibt;
* „Dienst starten/anhalten" läuft nur noch aus der Installation; aus einem
  Archiv startete der Knopf den Archivcode mit der PID-Datei der Anlage.

### Was nicht geändert wurde

* Der Test-Reiter reiht keine Aufträge ein: seine Knöpfe messen direkt
  (`us_messen.py`) oder zeigen an; kein Befund.
* `daemon/daemon` erkannte den Dienst schon seit 1.2.7 argumentweise.
* paho 2.x ist hier nicht gemessen (in WSL keines); der Anmelderückruf ist
  seit 1.2.6 für beide Reihen gebaut.

## Neu in 1.2.7

Vier Punkte, alle in WSL/Ubuntu gemessen (18.09.2026). **Am Gerät ist nichts
davon nachgemessen**, und der Messdienst war bei allen Läufen eine Attrappe:
diese Fassung hat keinen Sensor und kein Netz gesehen. Gemessen wurde der
Startweg, nicht das Messprogramm.

### `daemon/daemon` startete blind

Das Startskript, das beim Systemstart als root läuft, stellte keine einzige
Frage. Gemessen (Prozesse nach dem Aufruf, argumentweise über `/proc` gezählt,
nicht mit einer Teilzeichenkettensuche):

| Fall | 1.2.6 | erwartet | 1.2.7 |
|---|---|---|---|
| `enabled = 0` gesetzt, dann `daemon start` | 1 Prozess | 0 | 0 |
| Konfigurationsdatei fehlt ganz | 1 Prozess | 0 | 0 |
| ein Dienst läuft, dann erneut `daemon start` | 2 Prozesse | 1 | 1 |
| derselbe Fall, Dienst unter einem anderen Benutzer | 2 Prozesse | 1 | 1 |

Ein bewusst angehaltenes Plugin lief also nach jedem Neustart wieder an, und
zwei Dienste schrieben dieselbe Zustandsdatei und dieselben MQTT-Themen.
`cron/cron.05min` desselben Plugins stellt beide Fragen seit 1.2.0 — nur
dieser Startweg tat es nicht.

Erkannt wird ein laufender Dienst jetzt **argumentweise**: `argv[0]` ist ein
Python-Interpreter, `argv[1]` ist Zeichen für Zeichen der volle Pfad *dieser*
Installation, und mehr als zwei Argumente hat ein Dienst nicht. Ein Editor mit
offener Datei, ein Einmallauf mit Zusatzargument und das zweite Exemplar
`ultraschall_01` treffen damit nicht.

Bewusst **ohne** Prüfung des Benutzers, abweichend von der Vorlage
Chromecast4lox 1.3.11: hier wird niemand beendet, hier wird nur entschieden,
ob ein *zweiter* Dienst dazukommt. Ein Dienst unter einem anderen Benutzer ist
trotzdem ein zweiter Dienst, und ein Schutz fällt geschlossen aus. Das ist die
Zeile „Dienst unter einem anderen Benutzer" in der Tabelle oben.

Die Nachschau nach dem Start las bis 1.2.6 `pgrep -u loxberry -f
"$pluginbindir/ultraschall.py"` — eine Teilzeichenkettensuche über die ganze
Befehlszeile, eingeschränkt auf einen Benutzer. Sie hätte einen Editor mit
offener Datei als gelungenen Start gemeldet. Jetzt sieht sie argumentweise
nach. Der alte Wortlaut steht hier und nicht im Quelltext: ein Kommentar darf
nicht die Zeichenfolge enthalten, nach der ein Prüfwerkzeug sucht.

### Die Upgrade-Marke nachgerüstet — überwiegend Vorsorge

Zwischen `preupgrade.sh` und dem letzten Hakenskript liegt eine Lücke, in der
der Installer `config/plugins/<ordner>/` und `data/plugins/<ordner>/` abräumt
und die Cron-Datei neu einbaut. `preupgrade.sh` legt jetzt als **Erstes**
`data/plugins/<ordner>.upgrade_laeuft` mit der Unixzeit an — neben dem
Datenordner, sonst nähme `purge_installation` sie mit. `postupgrade.sh` entfernt
sie **nach** dem Start (danach läuft seit 1.2.18 nur noch `postroot.sh` als
root; es startet nichts und braucht die Marke nicht); `uninstall` räumt sie weg.

Solange die Marke gilt, startet keiner der drei Startwege: `daemon/daemon`,
`cron/cron.05min` und der Knopf „Dienst neu starten" in der Oberfläche. Sie
gilt nur, solange sie jünger als 3600 Sekunden ist; älter, unlesbar oder aus
der Zukunft gilt sie nicht — eine abgebrochene Installation darf den Dienst
nicht für immer stilllegen. **Ohne lesbare Uhr fällt die Prüfung geschlossen
aus:** liefert `date` nichts, gilt die Marke. Gemessen als eigener Fall.

**Was hier Vorsorge ist und was nicht — gemessen, nicht behauptet.** In der
Lücke selbst startet in dieser Linie zunächst nichts: `cron/cron.05min` steigt
an der fehlenden `config/plugins/<ordner>/ultraschall.cfg` aus. Offen ist die
Spanne **nach** `postinstall.sh` — das Skript spielt die Konfiguration aus der
Zweitschrift zurück, und ab da fehlt dem Wächter nichts mehr —, dazu ein
Systemstart mitten in der Aktualisierung und der Knopf in der Oberfläche.
Genau diese drei Wege deckt die Marke ab. Eine Wirkung in der Lücke selbst
wird hier **nicht** behauptet.

Die Oberfläche wird bei liegender Marke **nicht** gesperrt: dafür gibt es in
dieser Linie keinen gemessenen Schaden. Der Reiter Test zeigt die Marke jetzt
an (Zeile „Aktualisierung") — zu jeder Regel gehört das Werkzeug, das sie
findet.

### Die Oberfläche startete einen zweiten Dienst

`us_dienst('start')` startete bedingungslos. Gemessen: lief bereits ein
Dienst, standen nach dem Aufruf **2 Prozesse** da (erwartet 1). Jetzt wird
vorher nachgesehen, und der Knopf meldet „nicht gestartet: der Dienst läuft
bereits (PID …)". Der Weg dorthin führt über „Dienst neu starten", das vorher
anhält — der Fall trat deshalb nur auf, wenn das Anhalten nicht griff oder ein
zweiter Dienst ohne PID-Datei lief.

### Was nicht geändert wurde

`postinstall.sh` startet den Dienst weiterhin, während die Marke liegt: das
ist der Start der Installation selbst, und `postupgrade.sh` räumt die Marke
erst danach weg. Die umgekehrte Reihenfolge — Marke weg, dann starten — hat an
der Vorlage Chromecast4lox 1.3.10 in WSL vier Dienste erzeugt, weil ein
Wächterlauf dazwischen weder Marke noch Dienst sieht.

Die Erkennung in `cron/cron.05min`, `preupgrade.sh` und `uninstall/uninstall`
vergleicht das Argument weiterhin vollständig (`grep -qxF` über die ersten
zwei Argumente), prüft aber `argv[0]` nicht auf den Interpreter. Das ist keine
Teilzeichenkettensuche und damit kein Befund; es bleibt als Vorschlag stehen.
Ebenso die Anzeige-Zeile in `postinstall.sh`, die nach dem Start mit einer
Teilzeichenkettensuche nachsieht — sie schickt kein Signal und entscheidet nur
eine Meldung.

## Neu in 1.2.6

Sechs Punkte, alle am laufenden Gerät gemessen (13.09.2026, LoxBerry über
SSH und am Broker).

### Die Fassungsnummer wird gelesen, nicht eingetragen

`bin/us_common.py` trug sie als Konstante — und sie ist **dreimal**
weggelaufen: bis 1.1.1 auf 1.0.0, von 1.1.2 bis 1.1.11 auf 1.1.2, und von
1.2.3 bis 1.2.5 auf 1.2.2. Am Gerät gemessen: die Plugindatenbank nannte
1.2.5, das Modul 1.2.2 — und dieser Wert geht in die Zustandsdatei und über
`aktion=json` bis in den Miniserver.

Der Grund ist die Stelle, nicht die Sorgfalt: `fassung_setzen.py` kennt die
drei `.cfg` und die Kopfzeile der README; eine Konstante in einer
Programmdatei sieht kein Werkzeug. Gelesen wird jetzt aus
`data/system/plugindatabase.json` über den **Ordnernamen** — die einzige
Quelle, die auf einer Installation vorliegt, denn der Installer liest die
`plugin.cfg` und löscht sie danach. Ersatzweise aus `plugin.cfg` (das ist
der Fall im Prüfstand), sonst leer: eine erfundene Nummer wäre schlimmer
als keine.

### Retain je Thema statt für alle

Hausstandard seit 03.09.2026: **Zustände** zurückbehalten, **Messwerte mit
Zeitbezug** nicht, das **Lebenszeichen nie**. Bis 1.2.5 ging jedes Thema
retained hinaus. Am Broker gemessen lag genau ein Thema zurückbehalten:
`ultraschall/online 0` — das Lebenszeichen, vom Last-Will eines längst
beendeten Dienstes.

Die Entscheidung steht jetzt **je Thema** in `bin/us_vorgaben.json`, der
gemeinsamen Datei von Dienst und Oberfläche:

| Thema | zurückbehalten | warum |
|---|---|---|
| `valid`, `last_error` | ja | Zustände |
| `distance`, `level`, `liter` | nein | Messwerte mit Zeitbezug |
| `ts`, `zaehler`, `online` | nein | Lebenszeichen |

Zwei Ausnahmen: ein Thema ohne Tabelleneintrag geht flüchtig hinaus, und
ein **leerer** Wert nie zurückbehalten — eine leere Nutzlast löscht das
Thema im Broker, und `last_error` ist im Regelfall leer.

**Was sich für den Anwender ändert:** nach einem Neustart des Miniservers
steht die Entfernung erst mit der nächsten Messung wieder da statt sofort.
Dafür ist nie ein alter Wert zu sehen, der wie ein frischer aussieht. Der
Reiter *Einbindung in Loxone* zeigt die Spalte **retained** je Thema — aus
derselben Datei, aus der der Dienst sie liest.

Beim ersten Verbinden nach dem Update setzt der Dienst die nicht mehr
zurückbehaltenen Themen im Broker **einmal zurück** (leere Nutzlast). Ohne
das lägen die alten Werte weiter dort und würden nach einem Neustart als
frisch ausgeliefert — genau das, was der Hausstandard verhindern soll.

### Das Startprotokoll steht nicht mehr im Protokoll

1.2.4 hat den `WatchedFileHandler` gebracht; die **zweite Hälfte** blieb
offen. Alle vier Startwege hängten die Ausgabe des Dienstes an dieselbe
`ultraschall.log`, und diesen Deskriptor hält die Schale — kein Handler kann
ihn nachfassen. Am Gerät gemessen (PID 1868, seit 10.09.): **drei**
Deskriptoren zeigten auf eine gelöschte Datei, zwei davon von der Schale.

Die Umleitung geht jetzt in eine eigene `ultraschall_start.log`, die bei
jedem Start geleert wird. Sie fängt auf, was passiert, **bevor** das
Protokoll steht.

### Eine abgelehnte MQTT-Anmeldung fällt auf

Am laufenden Broker gemessen: mit falschen Zugangsdaten gibt
`client.connect()` eine **0** zurück und wirft nichts. Bis 1.2.5 schrieb der
Dienst daraufhin „MQTT verbunden mit …" und veröffentlichte ins Leere; die
Ablehnung kam asynchron danach und wurde von niemandem gelesen — der Broker
lief, er wies nur ab.

Jetzt hängt ein Rückruf an der Anmeldung, der den Grund im **Klartext**
nennt — unter paho 1.x (Codes 1–5) wie unter paho 2.x (132–136), denn die
paho-Fassung hängt am Venv jeder Linie einzeln. `start()` wartet die Antwort
ab, bevor es „verbunden" sagt, und lässt bei einer Ablehnung keinen halben
Client stehen. Außerdem wird der Rückgabewert von `publish()` angesehen: er
ist ungleich 0, wenn die Verbindung fort ist, und wirft nichts.

### Die Konfiguration steht auf 0600

Sie trägt das Aktionstoken — wer es lesen kann, kann den Endpunkt abfragen
und, weil das Formularmerkmal daraus abgeleitet wird, jedes Formular dieser
Oberfläche absenden. Hausstandard seit 03.09.2026. Am Gerät gemessen stand
sie auf `-rw-r--r--`, während die Zweitschrift daneben mit 0600 richtig lag:
die Kopie war geschützt, das Original nicht. Geändert an drei Stellen —
beide Schreibwege und der Installer, denn aus dem Archiv kommt sie mit 0644
an.

### Geprüft

`Pruefung-Ultraschall-1.2.6/`: `messen.py` **30 Prüfungen** an der laufenden
Seite unter PHP 7.4.33 **und** 8.4.24, je 0 Beanstandungen; `kern.py`
**33 Prüfungen** am Python-Teil, 0 Beanstandungen. Gegen 1.2.5 werden alle
neuen Eichfälle rot (2 von 2 bzw. 10 von 10). Der Klartext zu allen zehn
CONNACK-Codes ist zusätzlich mit `Werkzeuge/connack_klartext_pruefen.py`
gemessen: 15 von 15.

**Ungemessen und nicht behauptet:** der Betrieb an einem echten Sensor (es
gibt keinen), das Mithören fremder Themen am Broker und der Aufruf des
Endpunkts aus einem echten Miniserver.

## Neu in 1.2.5

**Gemeldet wird, was nachher dasteht.** `postinstall.sh` läuft als
`loxberry` und darf `/etc/modules` nicht schreiben — bis 1.2.4 stand die
Erfolgsmeldung „Modul i2c-dev eingetragen" trotzdem da. Jetzt wird nach dem
Schreiben nachgelesen; gelingt es nicht, steht die Anweisung zum Nachtragen
im Installationsprotokoll. Der Zweig greift nur auf sehr alten Systemen ohne
`/etc/modules-load.d` — deshalb ist es nie aufgefallen. Dasselbe gilt für
das Entfernen alter Einträge eine Zeile darüber.

Sonst ist an dieser Fassung nichts geändert.

## Neu in 1.2.4

**Der Dienst konnte sein Protokoll verlieren, ohne dass es auffiel.**

Am 06.09.2026 an einem laufenden LoxBerry gemessen — aufgefallen am
Heimkino-Plugin, das sieben Stunden lief und keine Protokolldatei hatte:
`log/plugins` liegt auf einer **Ramdisk** (`/dev/zram0`). Wird sie geleert,
ist die Datei fort — und ein `logging.FileHandler`, der sie beim Start
**einmal** geöffnet hat, schreibt bis zum nächsten Neustart in einen
gelöschten Inode. Es gibt keine Fehlermeldung; es gibt gar nichts.

Diese Fassung benutzt deshalb `logging.handlers.WatchedFileHandler`. Der
prüft bei jeder Zeile Gerätenummer und Inode und öffnet nötigenfalls neu; er
steht in der Standardbibliothek und ist für genau diesen Fall gebaut.

Auf dem Gerät geeicht, in beide Richtungen: mit dem alten Handler ist die
Zeile nach dem Löschen verloren, mit dem neuen steht sie in der wieder
angelegten Datei. Auf einem Windows-Arbeitsplatz lässt sich das nicht
messen — dort kann eine offene Datei gar nicht gelöscht werden.

Dieselbe Bauart hatten APC-UPS NG, BLE-Scanner NG, Heimkino und Ultraschall
Entfernung; alle vier sind am selben Tag nachgezogen worden. Über alle
Plugin-Ordner gezählt (06.09.2026) benutzen jetzt genau diese vier den
`WatchedFileHandler`.

**Eine fünfte Stelle ist offen und soll hier benannt sein, statt zu fehlen:**
Skoda Connect NG stand hier zunächst als Ausnahme mit der Begründung, ein Cron
starte das Programm bei jedem Lauf neu. Nachgemessen trifft das nicht zu: der
Cron ruft dort nur `waechter` und `wachzeichen`; der eigentliche Dienst läuft
dauerhaft (`bin/dienst.sh`, `nohup … &`). In diesem Zweig steht ein
`RotatingFileHandler` — der hält ebenfalls einen offenen Deskriptor und öffnet
nur bei seiner **eigenen** Größenrotation neu, nicht wenn die Datei unter ihm
verschwindet. Die Bauart ist dort also dieselbe, nur in anderem Gewand, und
noch nicht behoben.

**Weiter:** ein umgeschriebenes Wort im deutschen Hilfetext
berichtigt (`haelt` → `hält`).


## Neu in 1.2.3

- **Das Auswahlfeld zeichnet seinen Pfeil selbst.** Bis 1.2.2 kam er von der
  Oberfläche des LoxBerry. Am 05.09.2026 am Gerät gemessen (LoxBerry 4.0.0.15,
  `system/css/components.css`): deren Regel `.lb-content select`
  gibt es erst seit der neuen Oberfläche, und jede eigene Feldregel mit der
  Kurzform `background:` löscht sie wieder. Darauf soll sich eine
  Plugin-Oberfläche nicht verlassen (`Regeln/04`). Sonst ist an dieser
  Fassung nichts geändert.

## Herkunft und Pflege

Grundlage ist das Plugin **Ultraschall Entfernung** von **Dietmar Wimmer**,
Version 0.30 aus dem Jahr 2015
([LoxBerry-Wiki](https://wiki.loxberry.de/plugins/ultraschall_entfernung/start)).
Wiki-Seite dieser Fassung: [plugins/ultraschall_ng/start](https://wiki.loxberry.de/plugins/ultraschall_ng/start).

**Die Urheberschaft bleibt bei ihm** — genannt in dieser README und in den
Quelltexten. Die Autorenangabe in `plugin.cfg` ist dagegen bewusst eine eigene:
LoxBerry unterscheidet Plugins über die Felder `NAME` und `EMAIL` im Abschnitt
`[AUTHOR]`; mit dem fremden Namen wäre diese Abspaltung für LoxBerry dasselbe
Plugin wie das Original. Nach der ersten Veröffentlichung bleibt sie, sonst
schlägt jedes Update fehl.

> **Zur Lizenz — bitte lesen.** Die Originalfassung enthält **keine
> Lizenzdatei**, nur den Vermerk `#C Dietmar Wimmer 2015` in den Quelltexten.
> Ohne ausdrückliche Lizenz ist fremder Code streng genommen nicht frei
> weiterverwendbar. Diese Fassung nennt den Autor unverändert und versteht sich
> als Weiterpflege eines seit 2015 nicht mehr aktualisierten Plugins.
>
> **Dietmar Wimmer wurde dazu nicht gefragt.** Wer hier etwas beanstandet —
> insbesondere er selbst — melde sich über ein Issue in diesem Repository; die
> Fassung wird dann zurückgezogen oder angepasst.
>
> Für alles, was gegenüber der Originalfassung neu geschrieben wurde, gilt die
> MIT-Lizenz (siehe `LICENSE`). Auf den ursprünglichen Bestand kann sich diese
> Freigabe naturgemäß nicht erstrecken.

## Version 1.2.2 — was still bediente, meldet jetzt

Ein Durchgang Zeile für Zeile durch alle 32 Dateien. Was dabei gefunden
wurde, hat eine gemeinsame Gestalt: **das Plugin hat bedient, wo es hätte
melden müssen** — es lieferte eine plausible Zahl statt einer Fehlanzeige.

### Zahlen, die keine sind

- **Eine negative Entfernung war ein Messwert.** Bis 1.2.1 wurde ein nach
  der Korrektur negatives Ergebnis auf `0.0` gesetzt. Gemessen mit
  `offset_cm = -50` und einem Sensorwert von 30 cm: Ergebnis 0,0 cm, daraus
  mit `leer_cm=100`/`voll_cm=20` ein Füllstand von **100 %** und der volle
  Behälterinhalt in Litern — mit `valid=1`. In Loxone stand „randvoll", wo
  in Wahrheit eine unmögliche Zahl herauskam. Jetzt gibt es keinen Wert,
  und der Grund steht dabei.
- **Vertauschte Kalibrierung lief rückwärts.** Abgefangen war nur
  `leer == voll`. Gemessen mit `leer_cm=20`/`voll_cm=100`: 25 cm ergaben
  6,2 %, 95 cm ergaben 93,8 % — je weiter der Wasserspiegel weg, desto
  voller. Beide Felder sind in der Oberfläche unabhängig voneinander
  geprüft; es gab nichts, was widersprochen hätte. Jetzt wird `leer <= voll`
  als Widerspruch gemeldet (`FEHLER.LEER_VOLL`) und kein Füllstand
  gerechnet.
- **Ein unlesbarer Zahlenwert fiel lautlos auf die Vorgabe zurück.** Die
  Oberfläche nimmt das deutsche Komma an und schreibt einen Punkt in die
  Datei — eine von Hand bearbeitete Datei mit `offset_cm=1,5` wurde aber
  ohne ein Wort zu `0`. Jetzt steht es im Protokoll und im Reiter *Test*.
- **Die Messschleife hatte keine Obergrenze.** `messungen=100000` in der
  Textdatei ließ den Dienst nicht mehr aus dem Durchgang heraus: keine
  Zustandsdatei, kein MQTT, kein Herzschlag — und der Wächter startet ihn
  nicht neu, weil der Prozess ja läuft. Jetzt bei 180 s gekappt, laut. Was
  das Formular zulässt (25 Messungen à 5 s = 120 s), bleibt unangetastet.

### MQTT

- **Ein misslungener erster Verbindungsversuch war endgültig.** Beim
  Systemstart fahren Broker und Gateway noch hoch, der erste Versuch
  scheitert — das ist der Normalfall. Bis 1.2.1 blieb ein halb aufgebauter
  Client stehen; `senden()` prüfte nur `if not $client` und veröffentlichte
  danach in eine nie verbundene Verbindung. MQTT war für die ganze Laufzeit
  des Prozesses tot, und im Broker standen weiter die zurückbehaltenen
  Werte von vorher. Jetzt wird nachgefasst: nach einer Minute, dann immer
  seltener, höchstens alle fünf Minuten — und nach geglückter Verbindung
  wird **alles** neu gesendet, weil der Broker die Werte nicht kennt.

### Der Zeitstempel sagt wieder die Wahrheit

- **`TS` wurde auch ohne Messung aufgefrischt.** Damit meldete der Endpunkt
  `OK=1`, während seit Stunden nichts gemessen wurde. Jetzt wandert `TS` nur
  bei einer **gelungenen** Messung; dass der Dienst lebt, sagt der neue
  Schlüssel `herzschlag` in der Zustandsdatei (kein neues MQTT-Thema — dafür
  gibt es `zaehler`). Ein Dienstneustart übernimmt den letzten Zeitstempel
  aus der Zustandsdatei, statt eine gelungene Messung von vorhin für nie
  geschehen zu erklären.
- **Nach einem Sensorfehler wurde der Sensor nie neu geöffnet.** Ein Wackler
  am I2C-Kabel hieß: das alte Busobjekt bleibt, jede weitere Messung
  scheitert daran, die Meldung wird auf eine je Stunde gedämpft — und der
  Fehler überlebte bis zum nächsten Dienstneustart. Jetzt wird der Sensor
  bei einem **Sensor**fehler geschlossen und neu aufgebaut; bei bloß
  unplausiblen Werten nicht, denn da hilft es nicht.

### Oberfläche

- **Ohne Aktionstoken war die Seite eine Sackgasse.** Fehlte die
  Konfigurationsdatei, gab es kein Token; ohne Token wies der Wachposten
  jeden POST ab — auch den, der ein Token erzeugt hätte. Jetzt legt der
  erste Seitenaufruf die Datei an, der Knopf *Neues Token erzeugen* ist
  immer sichtbar, und er ist die **einzige** Ausnahme, die ohne Token
  angenommen wird.
- **Ein geleertes Themenpräfix fiel still auf `ultraschall` zurück** — der
  Dienst veröffentlichte ab da unter einem anderen Präfix, im Miniserver kam
  nichts mehr an. Jetzt bleibt der bisherige Wert stehen, und es wird
  beanstandet.
- **Eine Sicherung aus 1.1.x löschte das Aktionstoken**, weil sie keines
  enthält. Jetzt bleibt das vorhandene stehen.
- **Die Seite nannte acht virtuelle Eingänge, die Vorlage legt sieben an.**
- Der Speichern-Knopf trägt jetzt `sm-b-aktion`; die Beispielzeile und die
  Befehle-Tabelle nennen `OK` und `ALTER` mit; vier neue Sprachschlüssel in
  **beiden** Dateien (jetzt je 349, deckungsgleich).

### Installation, Dienst, Wächter

- `uninstall/uninstall` suchte die LoxBerry-Wurzel über vier feste `..`
  und löschte `/tmp/ultraschall.SAVE` — bei einer Zweitinstallation traf das
  die Sicherung der **ersten**. Jetzt Aufwärtssuche und nur der eigene
  Ordner.
- `daemon/daemon` legte den Protokollordner unter Umständen als `root` an;
  der Dienst startete beim Systemstart dann gar nicht. Jetzt mit
  Eigentumsübergabe und Nachschau, ob er wirklich läuft.
- `cron/cron.05min` startet den Dienst als `loxberry`, wenn der Lauf selbst
  `root` ist. Unter welchem Benutzer LoxBerry `system/cron/cron.05min`
  ausführt, ist **nicht gemessen** — deshalb wird gefragt (`id -u`), nicht
  angenommen.
- `postinstall.sh` verglich die Konfiguration gegen eine fest eingetragene
  SHA-256-Summe; jetzt gegen die mitgelieferte Datei selbst. Schlägt das
  Eintragen von I2C in `config.txt` fehl, steht es als Warnung da, statt
  still zu bleiben.
- `postupgrade.sh` behauptete die Rücksicherung; jetzt wird sie nachgemessen.
- `--einmal` gibt es nicht mehr. Der Schalter stand in der Positivliste,
  wurde angenommen — und danach las keine Zeile `sys.argv` wieder: der
  Aufruf landete in der Dienstschleife. Wer der eingebauten Hilfe folgte,
  startete ein **zweites** Exemplar neben dem laufenden Dienst, beide am
  selben Sensor. Den Einmalabruf macht `bin/us_messen.py`.
- `ARCHITECTURE=false` statt leer; `bin/us_common.py` trägt wieder die
  richtige Fassungsnummer (sie stand seit 1.2.0 auf `1.2.0`).

### Zeilenenden

`plugin.cfg`, `release.cfg`, `prerelease.cfg` und beide `language_*.ini`
liegen jetzt auch im Arbeitsordner als LF — so, wie der Anwender sie seit
v1.1.11 aus jedem Tag-Archiv bekommt (`.gitattributes` normalisiert beim
Einchecken). Für bestehende Installationen ändert das kein Byte.

### Geprüft

Ein eigener Prüfstand, `Pruefung-Ultraschall-1.2.2/`:

* `messen.py` — **28 Prüfungen an der laufenden Seite** über HTTP gegen
  `php -S` mit **getrennten Bäumen**, unter PHP 7.4.33 **und** 8.4.24: beide
  0 Beanstandungen. Gegen 1.2.1 werden **12 von 12** Eichfällen rot (unter
  7.4 zehn — zwei Fälle prüfen PHP-8-Warnungen, die unter 7.4 Notices sind
  und vom `error_reporting` des Hausstandards unterdrückt werden).
* `kern.py` — **23 Prüfungen am Python-Teil** mit einem Sensor-Stellvertreter:
  0 Beanstandungen, gegen 1.2.1 **15 von 15** Eichfällen rot.

**Ungemessen und nicht behauptet:** der Betrieb an einem echten Sensor (es
gibt keinen), `retain` am laufenden MQTT-Gateway, das Mithören fremder
Themen am Broker, der Cron-Wächter unter einem echten `crond` und der
Endpunkt aus einem echten Miniserver.

## Version 1.2.1 — die Überschrift für Gateway V2

Gemessen am Tag-Archiv (v1.2.0 gegen v1.2.1, Datei für Datei): 1.2.1 hat
**einen** Sprachschlüssel geändert, in beiden Sprachdateien —
`SCHRITT_2_ABO_IM_MQTT_GATEWAY_EINT` von „Schritt 2: Abo im MQTT-Gateway
eintragen" auf „Schritt 2: Das Abo im MQTT-Gateway" (englisch entsprechend).
Dazu die Fassungsnummer in `plugin.cfg`. `release.cfg` und `prerelease.cfg`
tragen im Tag-Archiv v1.2.1 noch die Nummer 1.2.0 — der bekannte Nachlauf:
die beiden Dateien werden erst nach dem Tag gezogen.

Sonst ist keine Datei angefasst worden.

## Version 1.2.0 — Endpunkt, Aktionstoken, Lebenszeichen

### Ein eigener Endpunkt für den Miniserver

Bis 1.1.12 gab es genau einen Weg zum Miniserver: das MQTT-Gateway. Wer es
nicht betreibt oder wer einen Wert **abfragen** statt zugeschickt bekommen
will, stand vor nichts. 1.2.0 hat einen eigenen Endpunkt:

```
http://<loxberry>/plugins/ultraschall/index.php?token=<TOKEN>&aktion=status
-> ULTRA;OK=1;DISTANCE=123.4;LEVEL=42.1;LITER=2105;VALID=1;ONLINE=1;TS=…;ZAEHLER=418;ALTER=7
```

Er liegt in `webfrontend/html/` — dem Baum **ohne** Anmeldung; anders wäre er
für den Miniserver nicht erreichbar. Deshalb ist er durch ein **Aktionstoken**
geschützt, das beim ersten Anlegen der Konfiguration entsteht und im Reiter
*Einbindung in Loxone* steht. Ohne gültiges Token antwortet er mit HTTP 403 und
`ERR=TOKEN`; ist überhaupt keines eingerichtet, mit `ERR=KEIN_TOKEN_EINGERICHTET`
statt wahllos zu antworten. `?selftest=1&token=…` ist die stille Probe: sie
sagt nur, ob das Token stimmt.

Die Suchtexte für die virtuellen Eingänge stehen im Reiter *Einbindung in
Loxone* und tragen alle das führende Semikolon (`\i;DISTANCE=\i\v`). Ohne das
läse ein Eingang mit kurzem Namen den erstbesten längeren mit — der Fehler
meldet sich nie, er zeigt nur die falsche Zahl.

### Lebenszeichen: `ts`, `zaehler`, `online`

Ein Plugin, das schweigt, sieht in Loxone aus wie ein Plugin, dessen Wert sich
nicht ändert. Der Dienst sendet deshalb **in jedem Durchgang** drei Werte, und
zwar an der Doppelmeldungssperre vorbei:

* `ts` — der Zeitpunkt der Messung,
* `zaehler` — 0…999 und wieder von vorn; **-1 heißt: noch kein Durchgang**,
* `online` — 1, solange der Dienst läuft.

Der Endpunkt rechnet daraus `ALTER` in Sekunden und setzt `OK=0`, sobald die
Werte älter sind als `3 × (Takt + Messdauer)` mit Messdauer
`(Werte je Durchgang − 1) × Abstand` (bis 1.2.10: `max(180, 3 × Takt)`), oder
wenn der Zeitstempel mehr als 5 s in der Zukunft liegt. Die Schwelle mit den
gespeicherten Einstellungen steht im Reiter *Einbindung in Loxone*. In Loxone
genügt damit ein Blick auf `ONLINE`, um zwischen "steht still" und "misst
denselben Wert" zu unterscheiden.

### Ein Wachposten vor jedem Formular

Jedes Formular trägt ein Merkmal, das aus dem Aktionstoken abgeleitet, aber
nirgends gespeichert wird. Fehlt es oder stimmt es nicht, wird `$_POST` geleert
und die Seite meldet, dass das Formular nicht von ihr kam. Gemessen: ein
untergeschobenes "Dienst anhalten" und ein untergeschobenes "neues Token"
bewirken beide nichts, dieselben Formulare mit Merkmal wirken.

### Cron-Wächter alle fünf Minuten

`cron/cron.05min` sieht nach, ob der Dienst läuft, während er laufen soll —
Sollmerker ist `enabled=1` in der Konfiguration, nicht eine Datei nebenher. Er
sucht den Prozess **argumentweise** statt über einen Namensschnipsel, damit
eine Zweitinstallation nicht die erste erwischt. Läuft alles, schweigt er.

### Ein eigener Reiter für MQTT

MQTT-Haken und Themenpräfix standen bisher zwischen den Sensoreinstellungen.
Jetzt hat MQTT einen eigenen Reiter, und jedes Formular fasst **ausschließlich
seine eigenen Schlüssel** an. Das ist kein Schönheitsgrund: Ein nicht
angehakter Haken steht überhaupt nicht im Formularinhalt. Läse der
Einstellungszweig alle Felder, würde aus "MQTT ein" beim Speichern der
Sensorwerte still ein "MQTT aus".

### Eine Quelle für Vorgaben und Felder

`bin/us_vorgaben.json` nennt die 22 Vorgabewerte und die 8 Felder mit Art,
Einheit und Bereich. Python und PHP lesen dieselbe Datei. Vorher standen die
Grenzen an drei Stellen, und die Loxone-Vorlage trug `MinVal="-2147483647"` —
eine Zahl, die nichts über den Wertebereich aussagt und in Loxone Config jede
Plausibilitätsprüfung aushebelt. Findet Python die Datei nicht, startet der
Dienst **nicht**; er rät nicht.

### Behoben beim Nachmessen

* **Das Aktionstoken überlebte kein Speichern.** `us_pruefen()` beginnt bei den
  Vorgaben und füllt nur die Schlüssel, die sie selbst prüft — das Token war
  keiner davon, also stand nach jedem Speichern die Vorgabe darin, und die ist
  leer. Wirkung: jede Adresse im Miniserver wäre tot gewesen und die
  Sicherungsdatei wertlos. Gefunden hat es keine Syntaxprüfung, sondern eine
  Messung, die nach dem Speichern **in die Konfigurationsdatei sah**.

## Version 1.1.12 — zwei tödliche Fehler

Kleine Korrekturfassung auf 1.1.11, ohne neue Funktionen.

* **`us_cfg()` ohne Argumente.** Die Oberfläche rief die Funktion an einer
  Stelle ohne ihre Parameter auf. Unter PHP 7.4 wie unter 8.4 gemessen:
  Rückgabewert 255, Seite leer. Der Reiter *Einstellungen* war damit in der
  ausgelieferten Fassung nicht benutzbar.
* **Der Sicherungsblock lief nach dem Seitenkopf.** Ein `header()` nach der
  ersten Ausgabe wirkt nicht; die Sicherungsdatei kam als Text mitten in der
  Seite an. Der Block steht jetzt vor `LBWeb::lbheader()`.
* Eine gemeinsame Prüfung `us_pruefen()` für Formular **und** Sicherungsdatei,
  damit beide Wege nicht auseinanderlaufen.
* Die Logdatei des Dienstes wird bei 500 kB gekappt.
* Der Reiter *Test* behauptete, das MQTT-Gateway sei ein eigenes Plugin. Es ist
  seit LoxBerry 3 Bestandteil des Systems.

## Version 1.1.2 — nachgemessen und korrigiert

### Der Ramdisk-Ordner trägt jetzt den Plugin-Namen

1.1.2 hatte `status.json` und `dienst.pid` aus dem Wurzelverzeichnis der
Ramdisk in einen eigenen Unterordner geholt — mit der Begründung, dort
kollidierten gleichnamige Dateien mit jedem anderen Plugin. Das Argument
stimmt, war aber eine Ebene zu kurz gedacht: Der Ordner hieß fest
`/run/shm/ultraschall`, unabhängig davon, wie die Installation heißt.

Hängt LoxBerry bei einer Zweitinstallation einen Zähler an (`ultraschall_01`),
teilten sich **beide** Installationen dieselben zwei Dateien:

* `status.json` — die Oberfläche der zweiten zeigte den Messwert der ersten.
  Zwei Sensoren, ein angezeigter Wert, und nichts deutet darauf hin, dass er
  vom falschen Behälter stammt.
* `dienst.pid` — die zweite überschriebe die PID der ersten. Ein Stopp träfe
  dann den falschen Dienst, und der Wächter hielte einen abgestürzten Dienst
  für laufend.

Betroffen waren vier Stellen, die zusammenpassen müssen: `bin/us_common.py`
(schreibt), `webfrontend/htmlauth/us_lib.php` (liest), `preupgrade.sh` (hält
den Dienst an) und `uninstall/uninstall` (räumt auf). Alle vier bilden den
Pfad jetzt aus dem Plugin-Ordner. **Bei einer einzelnen Installation ändert
sich nichts** — der Ordner heißt dann weiterhin `ultraschall`.

Dabei fiel auf, dass die Ordner-Ermittlung in `us_lib.php` ohnehin nie
funktionierte: Installiert liegt die Datei unter
`webfrontend/htmlauth/plugins/<ordner>/`, die beiden Rückfälle ergaben also
`htmlauth` und `plugins` — nie einen Plugin-Ordner. Übrig blieb immer der
feste Name. Jetzt hat `LBPPLUGINDIR` Vorrang, danach der eigene Ablageort.


Siebzehn Punkte aus einer Durchsicht. Elf trafen zu, drei teilweise, drei
nicht. Alles wurde nachgestellt, bevor etwas geändert wurde.

### Der vorgeschlagene HC-SR04-Fix hätte den Sensor blind gemacht

Beanstandet war die Zeile `if wert >= self.max_m * 100.0 - 0.5:` — sie
verwerfe alle Messwerte ab 399,5 cm. Das stimmt, und der Abzug ist auch weg.
Die vorgeschlagene Ersetzung durch `if wert > self.max_m * 100.0:` wäre
allerdings ein schwerer Fehler gewesen. gpiozero begrenzt in
`DistanceSensor._read`:

```python
return min(1.0, distance / self._max_distance)
```

Bei einer Zeitüberschreitung ist der Wert also **exakt** der Maximalwert —
nachgerechnet für `max_m` 0,5 / 2,0 / 4,0 / 4,5 stimmt die Gleichheit auf die
letzte Stelle:

| Bedingung | bei Zeitüberschreitung |
|---|---|
| `>= grenze - 0.5` (bisher) | greift — verwirft zusätzlich 5 mm Messbereich |
| `> grenze` (Vorschlag) | **greift nie** — „nichts gehört" wird zu „Gegenstand in 4 m" |
| `>= grenze` (jetzt) | greift |

### Weitere zutreffende Punkte

**`VERSION = "1.0.0"`** in `us_common.py`, während überall sonst 1.1.1 stand.
Jede MQTT-Meldung und die Zustandsdatei nannten damit eine Fassung, die es
nicht mehr gab. Jetzt 1.1.2, wie in den drei cfg-Dateien.

**Testmessung und Dienst griffen gleichzeitig auf die Hardware.** Läuft der
Dienst, wird jetzt nicht mehr selbst gemessen, sondern sein letzter Stand
gelesen — mit Angabe, wie alt er ist, und dem Hinweis, dass man den Dienst
anhalten kann. Der Grund steht im Code: bei I2C serialisiert der Kern zwar
einzelne Übertragungen, aber nicht die Folge aus Schreiben, Warten und Lesen —
heraus kommt ein Wert, der zu keiner der beiden Anfragen gehört, still und
falsch. Bei GPIO belegt lgpio die Leitung ausschließlich, da scheitert der
zweite Zugriff wenigstens laut.

**`timeout 40`** aus dem Webfrontend: jetzt 12 Sekunden, mit eigener Meldung
bei Rückgabewert 124. Ein Sensor, der 40 Sekunden nicht antwortet, antwortet
auch nach zwölf nicht — der Webserver bricht vorher ab.

**Konfiguration nicht atomar geschrieben**, auf beiden Seiten. Der Dienst
prüft die Datei im Sekundentakt auf Änderungen; trifft er das Fenster
zwischen Kürzen und Füllen, liest er eine halbe Konfiguration. Jetzt
`temp + rename` in PHP und `os.replace` in Python.

**Träges Ansprechen bei ausgeschaltetem Plugin.** Die Konfiguration wurde nur
einmal je Durchgang geprüft — bei einem Takt von 300 s also alle fünf
Minuten. Gemessen: Änderung nach 0,5 s ausgelöst, bisher noch nach 3 s in der
Ruhephase (echt bis zu 300 s), jetzt nach 0,50 s erkannt. Der Vorschlag, bei
ausgeschaltetem Plugin kürzer zu schlafen, deckt nur die Hälfte ab: dasselbe
Warten trifft, wer den Takt von 300 auf 10 stellt. Ein `stat()` je Sekunde
löst beide Fälle.

**Dateien frei auf der Ramdisk**, **`Content-Disposition` ohne
Anführungszeichen**, **`su` ohne ausdrückliche Shell**, **`/tmp` als
Sicherungsort beim Upgrade**, **Reste im Uninstall** — alles umgesetzt.

Zum Upgrade noch eine Berichtigung: der übliche Zusatz, man solle `$1`
verwenden, das sei der Pfad des Installers, trifft nicht zu. `$1` ist eine
zehnstellige Zufallskennung (`&generate(10)` in `plugininstall.pl`); der
absolute Arbeitsordner kommt als **sechstes** Argument. Dorthin wird jetzt
gesichert, mit Rückfall auf den alten Weg. Beide Wege nachgestellt: Sensortyp,
Pins, Behältermaße und Takt überstehen das Upgrade, es bleiben keine Reste.

### `paho-mqtt`: umgestellt, weil es hier gefahrlos ist

`CallbackAPIVersion.VERSION1` gilt seit paho 2.0 als veraltet. Die Umstellung
auf VERSION2 ist hier **deshalb** unbedenklich, weil dieses Plugin gar keine
Rückrufe anmeldet — es veröffentlicht nur. Die Unterschiede zwischen den
Schnittstellen betreffen ausschließlich die Aufrufform von `on_connect`,
`on_message` und Geschwistern. Wer hier später einen Rückruf ergänzt, findet
den Hinweis auf die neue Form im Code.

### Was nicht zutraf

**Der Daemon starte nach einem Neustart nicht**, weil `REPLACELBPBINDIR`
nicht ersetzt werde. Es wird ersetzt. In `plugininstall.pl`:

```
s#REPLACELBPBINDIR#$lbhomedir/bin/plugins/$pfolder#g;
```

Die Ersetzung läuft über **alle** Textdateien des Pakets, bevor irgendetwas
kopiert wird. Die vorgeschlagene Abhilfe wäre die Verschlechterung gewesen:
`REPLACEBYBASEFOLDER` und `REPLACEBYSUBFOLDER` stehen **nicht** in der Liste
des Installers — sie wären wörtlich stehen geblieben, und dann hätte der
Daemon tatsächlich nicht mehr gestartet.

**`/etc/modules` werde mit Duplikaten geflutet.** Nachgestellt mit je zehn
Läufen und fünf Ausgangslagen — leer, Eintrag vorhanden, Eintrag mit
Leerraum, auskommentiert, Teilwort `i2c-dev-alt` — blieb es in **jedem** Fall
bei genau einem Eintrag. Der Ausdruck trägt.

Umgestellt wurde trotzdem auf `/etc/modules-load.d/ultraschall.conf`, weil
eine eigene Datei unteilbar richtig ist: sie wird geschrieben, nicht
angehängt, und beim Deinstallieren lässt sie sich entfernen, ohne in einer
fremden Systemdatei zu schneiden. Dabei ist `i2c-bcm2708` entfallen — der
Treiber heißt seit Jahren `i2c-bcm2835` und wird ohnehin über den Gerätebaum
geladen; ein Modul einzutragen, das es nicht gibt, erzeugt bei jedem Start
eine Fehlermeldung im Systemprotokoll.

**`python3-gpiozero` und `python3-lgpio` fehlten in `dpkg/apt`.** Sie stehen
dort, mit Begründung, seit 1.1.0.

**`tail` statt `file_get_contents` beim Protokoll.** Der Speicherhinweis war
berechtigt, `tail` ist aber der langsamste der drei Wege — 1,9 ms gegen
0,05 ms beim Rückwärtslesen mit `fseek`, bei knapp doppeltem Speicherbedarf
gegenüber `tail` und einem Zwanzigstel gegenüber dem bisherigen Weg.

### Nebenbefund: doppelte Installationslogik

`postupgrade.sh` enthielt eine wortgetreue Kopie des halben `postinstall.sh` —
I2C einschalten, Module eintragen, Gruppen zuordnen, Rechte setzen. Der
Installer führt `postinstall` ohne Bedingung aus und `postupgrade` erst
danach; alles war bereits erledigt. Schlimmer als die verlorene Zeit ist die
Verdopplung selbst: zwei Kopien derselben Logik laufen auseinander, und dann
verhält sich das Plugin nach einem Upgrade anders als nach einer
Neuinstallation. `postupgrade.sh` enthält jetzt nur noch das Zurückspielen
der Konfiguration.

## Version 1.1.1 — Abspaltung, Prozesssuche, Hausstandard

### Eigene Kennung als Abspaltung

`plugin.cfg` trug noch **Name und Adresse des ursprünglichen Autors**. LoxBerry
bildet aus Autorname, E-Mail und Plugin-Name den Schlüssel, unter dem es ein
Plugin führt — mit dem fremden Namen wäre diese Abspaltung für LoxBerry
dasselbe Plugin wie das Original gewesen. Der ursprüngliche Autor steht
weiterhin oben unter *Herkunft* und im Kopf der Quelldateien.

**Die Fassungsnummer stand an drei Stellen verschieden:** Ordnername 1.0.0,
`plugin.cfg` und `release.cfg` 1.1.0, `prerelease.cfg` 1.0.0. Wer Vorabfassungen
eingeschaltet hat, wäre damit auf einen Tag `v1.0.0` verwiesen worden. Jetzt
überall 1.1.1.

### Ein neues Symbol

Bis 1.1.0 zeigte das Symbol den Sensor allein — Platine, zwei Kapseln, Wellen
darunter. Das ist das übliche Bild für einen HC-SR04 und sagt nichts darüber,
wofür man ihn hier benutzt. Das neue Symbol zeigt einen Behälter im Schnitt mit
Füllstand und den Sensor darüber: genau das, was das Plugin aus `leer_cm`,
`voll_cm` und dem Behälterinhalt rechnet. Zwei ähnliche Symbole nebeneinander
in der Pluginverwaltung sind eine Falle, keine Verwandtschaftsangabe.

### Den Dienst richtig finden

Der Dienst wurde über `pgrep -o -f ultraschall.py` gesucht und mit
`pkill -f ultraschall.py` beendet — an vier Stellen (Oberfläche, `preupgrade.sh`,
`uninstall`). Beides durchsucht die **ganze Befehlszeile** jedes Prozesses und
trifft damit auch einen Editor, in dem die Datei offen ist, oder ein zweites
Exemplar des Plugins. `ps -C` und `killall` wären keine Alternative: die
vergleichen den *comm*-Namen, der bei einem Skript mit Shebang `python3` lautet
— die finden gar nichts.

Der Dienst schreibt jetzt eine **PID-Datei** (`/run/shm/ultraschall.pid`, auf
der Ramdisk, und er räumt sie beim Beenden selbst weg — aber nur, wenn die
Nummer darin noch seine eigene ist). Gefunden wird er über diese Datei; fehlt
sie, wird `/proc` durchgesehen und das **erste beziehungsweise zweite Argument**
gegen den vollen Skriptpfad verglichen. Gegenprobe mit vier laufenden
Prozessen: das eigene Exemplar wird gefunden, ein zweites unter
`…/ultraschall01/` und ein offenes `tail` nicht — `pgrep -f` lieferte im selben
Test acht Treffer.

### Hausstandard

- **Die Reiter waren `<div>`, keine Verweise**, und der Reiterwunsch kam nur per
  POST. Alle Flächen stehen bis zum Lauf des JavaScripts auf `display:none` —
  ohne JavaScript war die Seite leer, und auf einen Reiter verlinken ging nicht.
  Jetzt echte Links mit `?tab=…`; der Server setzt `sm-active` an Reiter und
  Fläche.
- **Rund 30 sichtbare Texte** liefen noch nicht über `us_t()`: die Meldungen
  nach dem Speichern und Kalibrieren, die Spaltenköpfe der Baustein-Tabelle,
  der Seitentitel. Beide Sprachdateien waren mit 1.1.1 **deckungsgleich**;
  jeder Schlüssel wird benutzt, keiner fehlt. (Die damals genannte Zahl
  221 gilt für 1.1.1; nachgemessen sind es mit 1.2.2 je **349**.)
- **Sieben tote Schlüssel entfernt.** Drei davon (`TEXT.MQTT`,
  `TEXT.STAND_VOR_2`, `TEXT.NEUESTE_ZEILE_ZUERST_NOCH_KEINE_PR`) waren
  Bruchstücke aus einem automatischen Übersetzungslauf, der über eine
  PHP-Grenze hinweg zusammengeklebt hatte — zwei unzusammenhängende Sätze in
  einem Wert. Sie waren nicht einsetzbar und wurden nirgends benutzt.

## Version 1.0.0 — LoxBerry 4 und Hausstandard

**Zur Versionsnummer:** Das Original stand auf `0.30`. `1.0.0` ist für
`LoxBerry::System::plugin_version_compare` echt größer — anders als bei den
datumsbasierten Plugins gibt es hier also keinen Rückschritt. Wer 0.30
installiert hat, bekommt diese Fassung als Update angeboten.

### Warum die Originalfassung auf LoxBerry 3 und 4 nicht läuft

Der erste Grund allein genügt schon:

- **`INTERFACE=1.0` in `plugin.cfg`.** `sbin/plugininstall.pl` lehnt
  Schnittstelle 1.0 seit LoxBerry 2 rundheraus ab
  (`ERR_INTERFACENOTSUPPORTED`). Das Plugin ließ sich gar nicht erst
  installieren — alles Weitere kam nie zum Tragen.

Danach kommen die Fehler in `data/ultraschall.py`. Sie stehen alle im obersten
Abschnitt des Skripts, das Plugin scheitert also schon vor der ersten Messung.
Nachgeprüft in dieser Reihenfolge:

- **Die mitgelieferte Konfigurationsdatei ist leer.** `config/ultraschall.cfg`
  enthält nur die Zeile `[ultraschall]` und zwei Leerzeilen. Der erste Zugriff
  `pluginconfig.get('ultraschall', 'ENABLED')` wirft
  `NoOptionError: No option 'enabled' in section: 'ultraschall'`. Wer das Plugin
  installiert und laufen lässt, ohne vorher zu speichern, kommt keinen Schritt
  weit.
- **`general.cfg` gibt es nicht mehr.** Danach liest das Skript die
  Miniserver-Adresse mit `configparser` aus
  `<LoxBerry-Wurzel>/config/system/general.cfg` und greift auf
  `loxberryconfig.get(miniservername, 'IPADDRESS')` zu. Seit LoxBerry 2 heißt
  die Datei `general.json` und ist JSON; die alte gibt es nicht mehr.
  `configparser` liest eine fehlende Datei kommentarlos als leer — der Zugriff
  endet in `NoSectionError: No section: 'MINISERVER1'`.
- **`sys.exit(-1)` ohne `import sys`.** War das Plugin ausgeschaltet, sollte das
  Skript sauber aussteigen. Eingebunden sind aber nur `smbus`, `socket`,
  `configparser`, `urllib.parse` und `time`. Statt eines geordneten Endes gäbe
  es einen `NameError` — erreichbar wird die Zeile allerdings ohnehin nur, wenn
  die beiden Fehler davor behoben sind.
- **`main()` wird nie aufgerufen.** Die Funktion ist in Zeile 15 definiert, ihr
  Rumpf besteht aus einer einzigen Zuweisung (`separator = ";"`), und ein Aufruf
  steht nirgends. Die eigentliche Arbeit liegt auf Modulebene.
- **Die `while True:`-Schleife läuft genau einmal.** Ihre letzte Anweisung ist
  ein nacktes `exit()`. Die Schleife täuscht Dauerbetrieb vor, den es nicht gibt.
- **`apt` lag in der Wurzel des Pakets.** Seit Schnittstelle 2.0 sucht
  `plugininstall.pl` dort nicht mehr, sondern unter `dpkg/apt`. Die
  Abhängigkeiten wurden also nie installiert.
- **`cron.01min` mitgeliefert, `cron.05min` verlinkt.** Das Paket bringt
  `cron/cron.01min` mit; `postinstall.sh` und `postupgrade.sh` bearbeiten aber
  dreimal `$ARGV5/system/cron/cron.05min/$ARGV2`.
- **`/boot/config.txt`** heißt seit Debian Bookworm `/boot/firmware/config.txt`.
  Der Daemon schrieb ins Leere. Er rief außerdem `apt-get install -y i2c-tools`
  und `adduser loxberry i2c` beim Systemstart auf — beides gehört nicht in ein
  Startskript.
- **Nur ein Messwert je Durchgang**, ohne jede Prüfung. Ein einzelnes Fehlecho
  ging unverändert an den Miniserver.
- **Kleinigkeiten:** die Kommentare in `ultraschall.py` sind Latin-1-Bytes in
  einer Datei, die `# encoding=utf-8` deklariert (`M�chte`, `H�he`). Das ist
  kosmetisch — CPython überliest ungültige Bytes in Kommentaren, in einer
  Zeichenkette wäre es ein `SyntaxError`. Dazu kommen mitgelieferte
  `icons/Thumbs.db` und `templates/.DS_Store`.

### Was diese Fassung anders macht

**Messung**

- Zwei Sensorarten statt einer: **SRF02** am I2C-Bus (auch SRF08, SRF10) und
  **HC-SR04** an zwei GPIO-Pins. Der HC-SR04 läuft über `gpiozero.DistanceSensor`,
  das die Zeitmessung selbst erledigt; angesteuert wird über `lgpio`, weil
  `RPi.GPIO` auf Bookworm und Trixie abgekündigt ist.
- **Mehrfachmessung mit Median.** Aus fünf Werten (einstellbar 1–25) wird der
  mittlere genommen. Anders als beim Mittelwert zieht ein Ausreißer das Ergebnis
  nicht mit.
- **Plausibilitätsbereich.** Werte außerhalb der eingestellten Grenzen werden
  verworfen. Bleibt nichts übrig, meldet das Plugin `valid = 0` statt einer
  erfundenen Zahl.
- **Korrekturwert** für den Abstand zwischen Sensorgehäuse und Bezugspunkt.
- **Dienst statt Cron.** Ein durchlaufender Prozess mit einstellbarem Takt; er
  liest die Konfiguration im Betrieb neu ein, ein Neustart ist nur beim Speichern
  nötig.

**Füllstand**

- Aus zwei Kalibrierpunkten — Abstand bei leer, Abstand bei voll — wird der
  Füllstand in Prozent berechnet, mit angegebenem Gesamtvolumen auch der Inhalt
  in Litern. Beide Punkte lassen sich direkt aus der Oberfläche heraus messen.
- Ohne Kalibrierung verhält sich das Plugin wie das Original und liefert nur die
  Entfernung.

**Weg zum Miniserver**

- **MQTT retained** über das LoxBerry-MQTT-Gateway ist der Regelweg. Nach einem
  Neustart des Miniservers steht der Wert sofort wieder da.
- Der **UDP-Weg der Originalfassung** bleibt erhalten, ist aber abgeschaltet
  voreingestellt. Er überträgt nur die Entfernung als blanke Zahl.

**Oberfläche**

- Neu als `webfrontend/htmlauth/index.php` im Hausstandard, vier Reiter:
  *Einstellungen*, *Einbindung in Loxone*, *Test*, *Logdateien*. Vollständig
  auf Deutsch.
- Die alte Perl-CGI-Oberfläche (`index.cgi` mit `HTML::Template` und je einer
  Sprachdatei) ist entfallen.
- Der Reiter *Test* misst auf Knopfdruck, prüft den I2C-Bus mit `i2cdetect`,
  zeigt die vorhandenen Python-Module und kann ein UDP-Testpaket senden.
- Loxone-Vorlagen werden in PHP erzeugt — Attributreihenfolge, CRLF und
  Tabulatoren entsprechen `LoxBerry::LoxoneTemplateBuilder`, das es nur in Perl
  gibt.

**Installation**

- `INTERFACE=2.0`, Abhängigkeiten in `dpkg/apt`.
- `postinstall.sh` schaltet I2C in `/boot/firmware/config.txt` ein (mit Rückfall
  auf `/boot/config.txt`), trägt die Module in `/etc/modules` ein und nimmt
  `loxberry` in die Gruppen `i2c` und `gpio` auf.
- Der Dienst läuft als `loxberry`, nicht als `root`.

## MQTT-Themen

| Thema | Bedeutung |
|---|---|
| `<Präfix>/distance` | Entfernung in cm |
| `<Präfix>/level` | Füllstand in Prozent (nur mit Kalibrierung) |
| `<Präfix>/liter` | Inhalt in Litern (nur mit Gesamtvolumen) |
| `<Präfix>/valid` | 1 = die letzte Messung war brauchbar |
| `<Präfix>/online` | 1 = der Dienst läuft |
| `<Präfix>/ts` | Zeitpunkt der Messung (Sekunden seit 1970) |
| `<Präfix>/zaehler` | zählt je Durchgang 0…999 und beginnt von vorn; **-1 = noch kein Durchgang** |
| `<Präfix>/last_error` | letzte Fehlermeldung, sonst leer |

Voreingestelltes Präfix: `ultraschall`. **Retained ist seit 1.2.8 nur
`online`** — 1 beim Verbinden, 0 als Letzter Wille, den der Broker selbst
setzt, wenn der Dienst ausfällt; die Deinstallation räumt es ab. Alle anderen
Themen gehen flüchtig hinaus (hier stand bis 1.2.7 „Alle Themen sind
retained" — das war seit 1.2.6 falsch).

`ts`, `zaehler` und `online` gehen in **jedem** Durchgang hinaus, auch wenn sich
der Messwert nicht geändert hat — sonst ließe sich ein stehengebliebener Dienst
nicht von einem gleichbleibenden Füllstand unterscheiden.

Die Bausteine der Baustein-Liste aus dem Reiter *Einbindung in Loxone* stehen fertig verbunden auf
der Seite „Ultraschall“ im [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Anschluss

| Sensor | Anschluss | Messbereich | Achtung |
|---|---|---|---|
| SRF02 / SRF08 / SRF10 | I2C, Adresse ab Werk `0x70` | ca. 16 cm – 6 m | 3,3 V-tauglich, direkt anschließbar |
| HC-SR04 | GPIO Trigger + Echo (BCM) | ca. 2 cm – 4 m | **5 V** — Echo-Pin über Spannungsteiler auf 3,3 V |

## Grenzen des Verfahrens

Ultraschall braucht eine ebene, möglichst harte, waagrechte Fläche. Schaum,
Textilien und schräg liegendes Schüttgut streuen den Schall. Sitzt der Sensor in
einem engen Rohr, kommen Echos von der Rohrwand mit.

Die Schallgeschwindigkeit hängt von der Temperatur ab: rund 0,17 % je Grad.
Zwischen Winternacht und Sommertag sind das leicht 5 % — bei 200 cm also etwa
10 cm. Weder der SRF02 noch der HC-SR04 gleichen das aus. Wer es genau braucht,
kalibriert bei der Temperatur, die im Betrieb üblich ist.

Das Feld *Gesamtvolumen* ist nur bei senkrechten Wänden verlässlich. Bei einem
liegenden Zylinder oder einer Kugel ist der Zusammenhang zwischen Füllhöhe und
Inhalt nicht linear.

## Stand der Prüfung

Geprüft wurden: Syntax aller Python- und PHP-Dateien, ein vollständiger
Dienstlauf gegen eine SRF02-Attrappe und eine HC-SR04-Attrappe (Messung, Median,
Verwerfen unplausibler Werte, MQTT-Veröffentlichung, Zustandsdatei), das Rendern
der Oberfläche, das Speichern mit ungültigen Eingaben (Kommazahlen, vertauschte
Grenzen, doppelt belegter GPIO-Pin), das Einlesen einer Konfiguration im alten
Format auf beiden Seiten und die erzeugten Loxone-Vorlagen.

Für 1.2.0 kamen hinzu, jeweils am laufenden Aufbau mit **getrennten Bäumen**
(`webfrontend/htmlauth/plugins/…` und `webfrontend/html/plugins/…`) gemessen,
unter PHP 7.4 **und** 8.4:

* der Endpunkt mit richtigem, falschem, fehlendem und gar nicht eingerichtetem
  Token, mit unbekannter Aktion und mit einem Token, das als Feld statt als
  Zeichenkette ankommt — sowie der unmittelbare Aufruf der Bibliothek, der mit
  403 endet statt mit einer Seite;
* der Wachposten in beide Richtungen: ohne Merkmal wirkt kein Formular und die
  Konfiguration bleibt unverändert, mit Merkmal wirkt dasselbe Formular;
* dass der MQTT-Reiter keinen Sensorschlüssel anfasst und der
  Einstellungsreiter keinen MQTT-Schlüssel;
* Sichern und Zurückspielen gegen alle sieben Hausregeln: unveränderte Datei,
  geänderte Datei, halb gültige Datei (ändert nichts und nennt **alle**
  Beanstandungen), unbekannter Schlüssel, kein JSON, leere Datei, keine Datei,
  zu große Datei — und dass die Datei das Aktionstoken trägt;
* dass das Aktionstoken drei Speichervorgänge hintereinander übersteht.

**Nicht geprüft: der Betrieb an einem echten Sensor.** Weder SRF02 noch HC-SR04
standen zur Verfügung. Ebenso ungemessen: das Verhalten am echten MQTT-Gateway
und der Cron-Wächter unter einem echten crond.

## Installation

Über *Plugin-Verwaltung → Plugin installieren* das ZIP oder die Release-Adresse
angeben. Danach im Reiter *Einstellungen* die Bauart wählen, das Plugin
einschalten und speichern. Wurde I2C dabei erst eingeschaltet, ist ein Neustart
nötig.
