#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Ultraschall Entfernung - Messdienst

Misst in einstellbarem Abstand die Entfernung zur Oberflaeche, rechnet sie
auf Wunsch in Fuellstand und Liter um und meldet das Ergebnis per MQTT an
den Broker - fluechtig, bis auf online (Letzter Wille als Paar, siehe
Mqtt.start). Der UDP-Weg der Originalfassung bleibt abschaltbar erhalten.

Grundlage ist das Plugin von Dietmar Wimmer. Neu geschrieben fuer LoxBerry 4:

  * Die Miniserver-Adresse kommt aus general.json statt aus general.cfg.
    Letztere gibt es seit LoxBerry 2 nicht mehr; der Zugriff endete in
    einem NoSectionError, das Plugin lief dort also gar nicht.
  * `sys.exit(-1)` wurde aufgerufen, ohne dass `sys` eingebunden war - war
    das Plugin ausgeschaltet, gab es statt eines sauberen Endes einen
    NameError.
  * Statt einer Einzelmessung mehrere Messungen mit Median und einem
    Plausibilitaetsbereich.
  * SRF02 (I2C) und HC-SR04 (GPIO) statt nur SRF02.
"""

import json
import logging
import logging.handlers
import os
import signal
import socket
import subprocess
import sys
import threading
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import us_common as gem   # noqa: E402

# Ohne LoxBerry-Wurzel gibt es keinen Protokollordner (seit 1.2.8): dann
# kein relativer Dateiname, sondern stdout (siehe unten).
LOGDATEI = os.path.join(gem.LOG_DIR, "ultraschall.log") if gem.LOG_DIR else ""
LOG_GRENZE = 512000      # ab 500 kB wird gekappt
LOG_REST = 200           # so viele Zeilen bleiben stehen


_ANSAGE_STAND = {}     # Anlass|Name -> [gestoert, letzter Ruf, Abstand zum naechsten (None: keiner mehr noetig)]


def ansage_lage(anlass, gestoert, name="", frist=0, luecke=600):
    """Seit 1.2.20: den Zustand eines Anlasses an us_ansage.php geben. Ausgabeart, Nachtruhe, Sperre und Schalter prueft die gemeinsame Sprachausgabe.
    Die Flanke und den ersten Lauf merkt die Bruecke. name: nur fuer die Unterscheidung, nie eine Geraetekennung im Satz. Ein Fehler stoert den Dienst nicht.
    In jedem Takt rufen: Gestoert geht jede Minute hinaus, in Ordnung beim Wechsel und danach, bis die Bruecke geantwortet hat und nichts mehr wartet."""
    schluessel = anlass + "|" + name
    alt = _ANSAGE_STAND.get(schluessel)
    jetzt = time.monotonic()
    neu = alt is None or alt[0] != bool(gestoert)
    if not neu and (alt[2] is None or jetzt - alt[1] < alt[2]):
        return
    stand = _ANSAGE_STAND[schluessel] = [bool(gestoert), jetzt, 60 if neu or gestoert else min(900, 2 * alt[2])]
    pfad = os.path.dirname(os.path.abspath(__file__))
    aufruf = ["php", os.path.join(pfad, "us_ansage.php"), anlass, "1" if gestoert else "0", os.path.basename(pfad), name, str(int(frist)), str(int(luecke))]

    def laufen():
        try:
            antwort = subprocess.run(aufruf, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=15, check=False).stdout
        except (OSError, subprocess.SubprocessError):
            return
        if b"ANSAGE;STAND=1" in antwort and not neu and not gestoert:
            stand[2] = 60 if b";WARTET=1" in antwort else None

    threading.Thread(target=laufen, name="ansage", daemon=True).start()


def log_kappen(pfad=None):
    """Ab 500 kB bleiben die letzten 200 Zeilen stehen.

    log/plugins liegt auf einer Ramdisk. Eine unbegrenzt wachsende Datei
    frisst dort ARBEITSSPEICHER, nicht Plattenplatz - bei einem Messtakt
    von 60 s sind das 1440 Zeilen am Tag.

    SEIT 1.2.18 UEBER EINE NEBENDATEI (U23). Bis 1.2.17 wurde die Datei mit
    "w" geoeffnet und neu beschrieben - bei voller Ramdisk blieb sie dann LEER
    statt 200 Zeilen lang. Jetzt: lesen, die letzten Zeilen in
    "<datei>.kappen.<pid>" schreiben, os.replace. Scheitert das Schreiben,
    bleibt das Original unveraendert.

    Wer schreibt sonst noch hinein? Die Startausgabe geht seit 1.2.6 nach
    ultraschall_start.log; mit ">>" schreiben nur noch us_melden() im daemon
    und die Zeilen des Waechters - beide oeffnen die Datei jedes Mal neu und
    treffen damit die neue. Der WatchedFileHandler dieses Dienstes merkt den
    Inode-Wechsel und oeffnet selbst neu (dieselbe Eigenschaft, die ihn nach
    dem Leeren der Ramdisk rettet, siehe unten).
    """
    pfad = pfad or LOGDATEI
    if not pfad:
        return False
    try:
        if not os.path.isfile(pfad) or os.path.getsize(pfad) <= LOG_GRENZE:
            return False
        with open(pfad, "r", encoding="utf-8", errors="replace") as fh:
            rest = fh.readlines()[-LOG_REST:]
    except OSError:
        return False
    tmp = "{0}.kappen.{1}".format(pfad, os.getpid())
    try:
        with open(tmp, "w", encoding="utf-8") as fh:
            fh.writelines(rest)
        os.replace(tmp, pfad)
        return True
    except OSError:
        try:
            os.unlink(tmp)
        except OSError:
            pass
        return False


_handlers = []
try:
    if not LOGDATEI:
        raise OSError("keine LoxBerry-Wurzel, kein Protokollordner")
    os.makedirs(gem.LOG_DIR, exist_ok=True)
    log_kappen()
    # WatchedFileHandler, NICHT FileHandler.
    # Am Geraet gemessen (06.09.2026, LoxBerry 4.0.0.15): log/plugins liegt auf
    # einer Ramdisk (/dev/zram0). Wird sie geleert, ist die Protokolldatei fort -
    # und ein FileHandler, der sie beim Start EINMAL geoeffnet hat, schreibt bis
    # zum naechsten Neustart in einen geloeschten Inode. Sichtbar wird davon
    # nichts. Der WatchedFileHandler prueft bei jeder Zeile Geraetenummer und
    # Inode und oeffnet noetigenfalls neu; er steht in der Standardbibliothek.
    # Aufgefallen am Heimkino-Dienst, der sieben Stunden ohne Protokoll lief.
    _handlers.append(logging.handlers.WatchedFileHandler(LOGDATEI))
except OSError:
    pass
# KEIN zweiter Kanal auf stdout.
#
# Bis 1.1.11 leiteten die Startwege stdout mit ">>" in GENAU DIESE Datei
# um; jede Zeile stand deshalb zweimal darin. Seit 1.2.6 geht die
# Umleitung in eine eigene Datei (ultraschall_start.log) - weil ein von
# der Schale gehaltener Deskriptor einer geloeschten Datei nicht mehr
# nachzufassen ist. Der Umleitung bleibt, wofuer sie da ist: einen
# Absturz aufzufangen, bevor das Protokoll ueberhaupt steht.
#
# Nur wenn sich die Datei nicht anlegen laesst, ist stdout die letzte
# Zuflucht - sonst saehe niemand irgendetwas.
if not _handlers:
    _handlers.append(logging.StreamHandler(sys.stdout))

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)-7s %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
    handlers=_handlers,
)
log = logging.getLogger("ultraschall")
# Zweiter Name fuer DENSELBEN Logger, kein zweiter Logger.
#
# Werkzeuge/connack_klartext_pruefen.py haengt seine Protokoll-Attrappe
# unter dem Namen _LOGGER ein, wenn es einen Anmelde-Rueckruf aus dieser
# Datei schneidet und mit eigenen Attrappen ausfuehrt.
#
# Gemessen wird mqtt_angemeldet(), der Rueckruf, den der Dienst an
# self.client.on_connect bindet. Seit Werkzeug-C1 (02.10.2026) nimmt das
# Werkzeug den an ein Objekt namens client gebundenen Rueckruf, nicht mehr
# die erste Zuweisung an on_connect in der Datei (das ist seit 1.2.8 der
# verschachtelte Rueckruf in broker_leeren(), den es nicht schneiden kann).
# Gegen 1.2.11 gemessen: 15 von 15 Pruefungen wie erwartet. In 1.2.10
# stand hier, das Werkzeug messe diesen Rueckruf nicht - das galt nur bis
# Werkzeug-C1.
_LOGGER = log


# ---------------------------------------------------------------------------
# Was der Broker auf eine Anmeldung antwortet - im Klartext (seit 1.2.6)
# ---------------------------------------------------------------------------
#
# paho 1.x liefert die CONNACK-Codes aus MQTT 3.1.1 (1-5), paho 2.x bildet
# dieselben Faelle auf die Ursachencodes von MQTT 5 ab (132-136). Ein
# Rueckruf, der nur eine Reihe kennt, meldet unter der anderen Fassung nur
# die nackte Zahl - ausgerechnet bei falschen Zugangsdaten. Am Geraet
# gemessen (11.09.2026, andere Linie): die paho-Fassung haengt am Venv jeder
# Linie einzeln, im selben Haus liefen 1.6.1 und 2.1.0 nebeneinander. Beide
# Reihen stehen deshalb hier, und 4/134 wie 5/135 sagen dasselbe.
MQTT_GRUENDE = {
    0: "",
    1: "Der Broker lehnt die Protokollfassung ab.",
    2: "Der Broker lehnt die Client-Kennung ab.",
    3: "Der Broker ist nicht bereit (Dienst nicht verfuegbar).",
    4: "Benutzername oder Passwort sind falsch.",
    5: "Nicht autorisiert - der Broker weist diese Anmeldung zurueck.",
    132: "Der Broker lehnt die Protokollfassung ab.",
    133: "Der Broker lehnt die Client-Kennung ab.",
    134: "Benutzername oder Passwort sind falsch.",
    135: "Nicht autorisiert - der Broker weist diese Anmeldung zurueck.",
    136: "Der Broker ist nicht bereit (Dienst nicht verfuegbar).",
}


def mqtt_angemeldet(client, userdata, flags, rc, properties=None):
    """Rueckruf des Brokers auf die Anmeldung (seit 1.2.6).

    WARUM ES IHN GEBEN MUSS - am laufenden Broker gemessen (13.09.2026):
    mit falschen Zugangsdaten gibt client.connect() eine 0 zurueck und wirft
    nichts. Bis 1.2.5 schrieb der Dienst daraufhin "MQTT verbunden mit ..."
    und veroeffentlichte ins Leere; die Ablehnung kam asynchron danach und
    wurde von niemandem gelesen. Das ist der Unterschied zwischen
    "erreichbar" und "angemeldet" (Hausregeln, Abschnitt 2): der Broker LIEF,
    er wies nur ab.

    Die Aufrufform ist die von paho 2 (reason_code, properties); paho 1 ruft
    mit vier Argumenten auf - deshalb hat 'properties' eine Vorgabe. Der Code
    kommt bei paho 2 als Objekt; int() darauf ergibt die Zahl, und wo das
    nicht geht, steht sie in .value.

    Der Zustand reist ueber userdata zurueck in die Huelle - der von paho
    vorgesehene Weg. Das Pruefwerkzeug ruft ohne userdata auf; dann wird nur
    protokolliert, und genau das misst es.
    """
    try:
        code = int(rc)
    except (TypeError, ValueError):
        code = int(getattr(rc, "value", -1))
    if code == 0:
        _LOGGER.info("MQTT-Anmeldung angenommen")
        grund = ""
    else:
        grund = MQTT_GRUENDE.get(
            code, "Der Broker hat die Anmeldung abgelehnt.")
        # PROTOKOLLBREMSE (Durchgang 02.10.2026, M2): paho verbindet sich
        # selbst neu, und jeder abgewiesene Versuch kam hier an - gemessen
        # 29 Fehlerzeilen in 40 s. Mit der Huelle als userdata hoechstens
        # eine Zeile je Minute; ohne userdata (Pruefwerkzeug) wie bisher.
        melden = True
        if userdata is not None:
            jetzt = time.time()
            if jetzt - getattr(userdata, "ablehnung_gemeldet", 0.0) < 60:
                melden = False
            else:
                try:
                    userdata.ablehnung_gemeldet = jetzt
                except AttributeError:
                    pass
        if melden:
            _LOGGER.error("MQTT-Anmeldung abgelehnt: %s (Code %s)", grund, code)
    if userdata is not None:
        try:
            userdata.connack = code
            userdata.abgelehnt = grund
        except AttributeError:
            pass
        # ONLINE=1 BEI JEDER ANMELDUNG (Durchgang 02.10.2026, M1).
        #
        # Nach einem Abriss setzt der Broker den Letzten Willen online=0
        # retained. paho verbindet sich selbst neu - aber online=1 kam bis
        # 1.2.10 erst mit dem naechsten Durchgang, bei Takt 60 s also nach
        # bis zu einer Minute, ohne Sensor nie (gemessen, MQTT-Pruefer M1).
        # Jetzt geht es hier hinaus, und die Huelle merkt sich, dass alle
        # Werte einmal neu gesendet werden muessen (M8).
        nach = getattr(userdata, "nach_anmeldung", None)
        if code == 0 and callable(nach):
            try:
                nach(client)
            except Exception as fehler:  # noqa: BLE001
                _LOGGER.warning("MQTT: online=1 nach der Anmeldung nicht "
                                "gesendet: %s", fehler)


# ---------------------------------------------------------------------------
# Zurueckbehaltene Themen am Broker loeschen - UND NACHLESEN (seit 1.2.8)
# ---------------------------------------------------------------------------
#
# Drei Aufrufer: der Dienst raeumt einmal die Altlasten aus Vorfassungen ab
# (Mqtt.altlast_abraeumen), er raeumt bei einem Praefixwechsel das alte
# Praefix ab, und uninstall/uninstall ruft "ultraschall.py --mqtt-leeren".
#
# Die Loeschung ist eine leere Nutzlast mit Retain (MQTT 3.1.1, Kapitel
# PUBLISH, Retain-Kennzeichen).
# Sie geht mit QoS 1 hinaus, und hinterher wird NACHGELESEN: ein neues
# Abonnement bekommt vom Broker alles zugestellt, was noch zurueckbehalten
# ist. Erst wenn dabei nichts mehr kommt, gilt die Sache als erledigt - der
# Rueckgabewert von publish() sagt nur, dass etwas abging (Regeln/07,
# Beschattungswaechter 0.9.19 und BatterieBMS 0.9.22: Merker nach dem
# Senden, Altwert stand weiter im Broker). Vorbild: VolkswagenID 0.9.24,
# mqtt_altlast_abraeumen().
#
# Abonniert wird nur, was diese Linie selbst sendet - <praefix>/<thema> je
# Name aus der Feldtabelle, kein "#". Ein fremdes Thema unter demselben
# Praefix bleibt stehen.
#
# Rueckgabe (code, geleert, rest, grund):
#   code 0 = nichts mehr zurueckbehalten, 1 = es steht noch etwas,
#   2 = nicht moeglich (keine Bibliothek, kein Broker, Anmeldung abgewiesen).
ALTLAST_KENNUNG = "ultraschall-altlast-2"


def broker_leeren(praefix, namen, warten=2.0):
    praefix = str(praefix or "").strip("/")
    if not praefix or "#" in praefix or "+" in praefix:
        return 2, [], [], "Themenpraefix '{0}' ist nicht brauchbar".format(praefix)
    soll = set(praefix + "/" + n for n in namen)
    if not soll:
        return 0, [], [], ""
    try:
        import paho.mqtt.client as mqtt
    except ImportError:
        return 2, [], [], "paho-mqtt fehlt"
    zugang = gem.mqtt_zugangsdaten()
    if not zugang:
        return 2, [], [], "kein MQTT-Broker in general.json"

    gesehen = set()
    antwort = {"code": None, "suback": None}

    def bei_verbindung(_k, _d, _f, rc, *_rest):
        try:
            antwort["code"] = int(rc)
        except (TypeError, ValueError):
            antwort["code"] = int(getattr(rc, "value", -1))

    def bei_nachricht(_k, _d, n):
        if n.retain and n.payload and n.topic in soll:
            gesehen.add(n.topic)

    # U21 (seit 1.2.18): DAS ABONNEMENT MUSS BESTAETIGT SEIN. Bis 1.2.17 wurde fest
    # zwei Sekunden gewartet und ausgewertet, was ankam; ein abgewiesenes Abo (SUBACK
    # 0x80) oder ein langsamer Broker ergab "nichts zurueckbehalten", und ein frueheres
    # Praefix wurde vergessen, obwohl unter ihm noch online=0 stand. paho 1.x liefert
    # die gewaehrten QoS als Zahlen, paho 2.x als ReasonCode-Objekte.
    def bei_abo(_k, _d, _mid, *rest):
        werte = []
        for rc in (rest[0] if rest else []) or []:
            try:
                werte.append(int(rc))
            except (TypeError, ValueError):
                werte.append(int(getattr(rc, "value", 128)))
        antwort["suback"] = werte

    def abo_bestaetigt(filter_):
        antwort["suback"] = None
        k.subscribe(filter_)
        for _ in range(50):
            if antwort["suback"] is not None:
                break
            time.sleep(0.1)
        if antwort["suback"] is None:
            return "Broker bestaetigt das Abonnement nicht (SUBACK fehlt)"
        if not antwort["suback"] or any(q >= 0x80 for q in antwort["suback"]):
            return "Broker verweigert das Abonnement (SUBACK 0x80)"
        return ""

    # U26 (seit 1.2.18): eine Client-Kennung mit Ordner und PID, als SCHLUESSELWORT -
    # paho 1.x nimmt client_id positionsweise an erster Stelle. Ohne PID wuerfen sich
    # zwei Prozesse gegenseitig hinaus.
    kennung = "ultraschall-{0}-leeren-{1}".format(gem.PLUGIN_NAME, os.getpid())
    try:
        k = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2, client_id=kennung)
    except AttributeError:
        k = mqtt.Client(client_id=kennung)      # paho-mqtt 1.x
    except (TypeError, ValueError):
        k = mqtt.Client(mqtt.CallbackAPIVersion.VERSION1, client_id=kennung)
    if zugang["user"]:
        k.username_pw_set(zugang["user"], zugang["pass"] or "")
    k.on_connect = bei_verbindung
    k.on_message = bei_nachricht
    k.on_subscribe = bei_abo
    try:
        k.connect(zugang["host"], zugang["port"], keepalive=30)
    except OSError as fehler:
        return 2, [], [], "Broker {0}:{1} nicht erreichbar ({2})".format(
            zugang["host"], zugang["port"], fehler)
    k.loop_start()
    zu_leeren = []
    try:
        for _ in range(50):
            if antwort["code"] is not None:
                break
            time.sleep(0.1)
        if antwort["code"] != 0:
            grund = ("keine Antwort auf die Anmeldung" if antwort["code"] is None
                     else MQTT_GRUENDE.get(antwort["code"], "Anmeldung abgelehnt"))
            return 2, [], [], "Broker {0}:{1}: {2}".format(
                zugang["host"], zugang["port"], grund)
        filter_ = [(t, 0) for t in sorted(soll)]
        grund = abo_bestaetigt(filter_)
        if grund:
            return 2, [], [], grund
        time.sleep(warten)
        k.unsubscribe(sorted(soll))
        zu_leeren = sorted(gesehen)
        for thema in zu_leeren:
            info = k.publish(thema, b"", qos=1, retain=True)
            try:
                info.wait_for_publish(5)
            except TypeError:                   # paho 1.x vor 1.6: ohne Frist
                info.wait_for_publish()
        # NACHLESEN - ein neues Abonnement bekommt alles, was noch steht.
        gesehen.clear()
        grund = abo_bestaetigt(filter_)
        if grund:
            return 2, zu_leeren, [], grund + " (beim Nachlesen)"
        time.sleep(warten)
        rest = sorted(gesehen)
    except Exception as fehler:  # noqa: BLE001
        return 2, zu_leeren, [], "Abraeumen scheiterte: {0}".format(fehler)
    finally:
        k.loop_stop()
        try:
            k.disconnect()
        except Exception:  # noqa: BLE001
            pass
    return (1 if rest else 0), zu_leeren, rest, ""


_PORT_GEMELDET = False


class Mqtt:
    """Duenne Huelle um paho-mqtt. Faellt still aus, wenn Bibliothek oder
    Gateway fehlen - der UDP-Weg funktioniert dann weiter."""

    def __init__(self, praefix):
        self.praefix = praefix
        self.client = None
        # Was der Broker auf die Anmeldung geantwortet hat. None heisst
        # "noch keine Antwort" - siehe start().
        self.connack = None
        self.abgelehnt = ""
        # Stand des einmaligen Abraeumens (altlast_abraeumen): None = noch
        # nicht versucht, 0 = erledigt, 1/2 = offen. Der Dienst versucht es
        # bei offenem Stand stuendlich erneut (Dienst.altlast_nachfassen).
        self.altlast_stand = None
        self.altlast_zeit = 0.0
        # M1/M8: der Anmelde-Rueckruf setzt diesen Merker; die Dienstschleife
        # sendet dann alle zuletzt gesendeten Werte einmal neu.
        self.neu_verbunden = False
        # M2: Protokollbremse fuer abgewiesene Anmeldungen und Sendungen.
        self.ablehnung_gemeldet = 0.0
        self.sendefehler_gemeldet = 0.0
        self.sendefehler_still = 0

    def nach_anmeldung(self, client):
        """Aus dem Anmelde-Rueckruf (paho-Netzfaden): online=1 retained.

        Dasselbe Thema wie der Letzte Wille (Regeln/07, "als Paar"). Nicht
        ueber senden(): das liest self.client, und waehrend start() ist der
        Rueckruf schneller als die Zuweisung nicht garantiert."""
        client.publish(self.praefix + "/online", "1", qos=0, retain=True)
        self.neu_verbunden = True

    def verbunden(self):
        """Steht die Verbindung gerade (nicht nur: gibt es eine Huelle)?"""
        if self.client is None:
            return False
        try:
            return bool(self.client.is_connected())
        except Exception:  # noqa: BLE001
            return self.connack == 0

    def start(self):
        try:
            import paho.mqtt.client as mqtt
        except ImportError:
            log.error("paho-mqtt fehlt - MQTT bleibt aus. "
                      "Paket python3-paho-mqtt nachinstallieren.")
            return False
        zugang = gem.mqtt_zugangsdaten()
        if not zugang:
            log.warning("Kein MQTT-Broker in general.json gefunden")
            self.client = None
            return False
        global _PORT_GEMELDET
        if gem.MQTT_PORT_HINWEIS and not _PORT_GEMELDET:
            log.warning("MQTT: %s", gem.MQTT_PORT_HINWEIS)
            _PORT_GEMELDET = True
        # paho-mqtt 2.x verlangt eine Angabe, welche Rueckruf-Schnittstelle
        # gemeint ist; 1.x kennt den Parameter nicht.
        #
        # Genommen wird VERSION2, nicht VERSION1: VERSION1 gilt seit 2.0 als
        # veraltet und meldet das bei jedem Start. Das ist hier gefahrlos,
        # weil dieses Plugin GAR KEINE Rueckrufe anmeldet - es veroeffentlicht
        # nur. Die Unterschiede zwischen den beiden Schnittstellen betreffen
        # ausschliesslich die Aufrufform von on_connect, on_message und
        # Geschwistern.
        #
        # WER HIER SPAETER on_connect ERGAENZT, muss die Form von Fassung 2
        # verwenden:
        #     on_connect(client, userdata, flags, reason_code, properties)
        # U26 (seit 1.2.18): Client-Kennung mit Ordner und PID, als Schluesselwort.
        kennung = "ultraschall-{0}-{1}".format(gem.PLUGIN_NAME, os.getpid())
        try:
            self.client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2, client_id=kennung)
        except AttributeError:
            self.client = mqtt.Client(client_id=kennung)      # paho-mqtt 1.x
        except (TypeError, ValueError):
            # Sehr fruehe 2.0-Vorabfassungen kannten VERSION2 noch nicht.
            try:
                self.client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION1, client_id=kennung)
            except Exception:  # noqa: BLE001
                self.client = mqtt.Client(client_id=kennung)
        if zugang["user"]:
            self.client.username_pw_set(zugang["user"], zugang["pass"] or "")
        self.connack = None
        self.abgelehnt = ""
        # Der Rueckruf bekommt die Huelle als userdata mit; user_data_set()
        # gibt es in paho 1.x wie 2.x.
        try:
            self.client.user_data_set(self)
        except Exception:  # noqa: BLE001
            pass
        self.client.on_connect = mqtt_angemeldet
        # DER LETZTE WILLE IST RETAINED - ALS PAAR (seit 1.2.8).
        #
        # Entschieden am 18.09.2026 (Regeln/07, Abschnitt 3): der Letzte
        # Wille darf retained sein, wenn (a) online=1 beim Verbinden und
        # online=0 als Letzter Wille auf DEMSELBEN Thema stehen, (b) beide
        # retained gehen und (c) die Deinstallation das Thema abraeumt. Er
        # ist der eine Fall, in dem retained die Wahrheit sagt: die 0 setzt
        # der BROKER selbst, wenn die Verbindung abbricht, auch bei einem
        # Absturz. Loxone liest damit nach einem Neustart von Miniserver oder
        # Gateway "aus", wenn der Dienst tot ist - fluechtig stuende dort nur
        # der letzte Wert des virtuellen Eingangs.
        #
        # (a): will_set hier und senden("online", "1") in start() - dasselbe
        # Thema. (b): hier retain=True, und in bin/us_vorgaben.json steht
        # online auf retain true. (c): uninstall/uninstall ruft
        # "ultraschall.py --mqtt-leeren".
        #
        # Bis 1.2.7 stand hier retain=False. Am Geraet lag am 13.09.2026
        # "ultraschall/online 0" als EINZIGES zurueckbehaltenes Thema im
        # Broker, von einem Dienst, der lange vorher beendet worden war - das
        # war ein Fehler der fehlenden Deinstallation, nicht des Retain
        # (so berichtigt in Regeln/07 am 18.09.2026).
        self.client.will_set(self.praefix + "/online", "0", retain=True)
        try:
            self.client.connect(zugang["host"], zugang["port"], keepalive=60)
        except OSError as fehler:
            log.error("MQTT-Broker %s:%s nicht erreichbar: %s",
                      zugang["host"], zugang["port"], fehler)
            # DER CLIENT WIRD ZURUECKGENOMMEN (seit 1.2.2).
            #
            # Bis 1.2.1 blieb er hier stehen. Zwei Folgen, beide stumm:
            # senden() prueft nur "if not self.client" und veroeffentlichte
            # danach in einen nie verbundenen Client - bei qos 0 ist die
            # Nachricht fort. Und die Bedingung fuer einen Neuaufbau in
            # start() lautet "mqtt_an != (self.mqtt.client is not None)";
            # mit einem gesetzten Client war sie nie wahr. Nach einem
            # misslungenen ersten Verbindungsaufbau - dem Normalfall beim
            # Systemstart, wenn der Broker noch hochfaehrt - blieb MQTT
            # damit fuer die GANZE Laufzeit des Prozesses tot, und im
            # Broker standen weiter die zurueckbehaltenen Werte von vorher.
            try:
                self.client.loop_stop()
            except Exception:  # noqa: BLE001
                pass
            self.client = None
            return False
        self.client.loop_start()

        # ERST NACHSEHEN, DANN "verbunden" SAGEN (seit 1.2.6).
        #
        # connect() baut die Verbindung auf und schickt das CONNECT-Paket;
        # die Antwort des Brokers kommt asynchron im Netzlauf an. Bis 1.2.5
        # stand die Erfolgsmeldung unmittelbar hier - auch dann, wenn der
        # Broker gleich darauf ablehnte. Gewartet wird hoechstens drei
        # Sekunden; der Rueckruf oben hat den Grund dann schon ins Protokoll
        # geschrieben.
        for _ in range(30):
            if self.connack is not None:
                break
            time.sleep(0.1)
        if self.connack is None:
            log.error("Der Broker %s:%s antwortet nicht auf die Anmeldung. "
                      "MQTT bleibt aus.", zugang["host"], zugang["port"])
            self._abraeumen()
            return False
        if self.connack != 0:
            self._abraeumen()
            return False

        log.info("MQTT verbunden mit %s:%s, Themenpräfix %s",
                 zugang["host"], zugang["port"], self.praefix)
        self.senden("online", "1")
        self.altlast_abraeumen()
        return True

    def _abraeumen(self):
        """Den Client zuruecknehmen - dieselbe Reihenfolge wie im
        Fehlerzweig von connect(). Ein stehengelassener Client sieht fuer
        jede spaetere Pruefung wie eine bestehende Verbindung aus, und
        senden() veroeffentlichte hinein (der Befund von 1.2.2)."""
        for schritt in ("loop_stop", "disconnect"):
            try:
                getattr(self.client, schritt)()
            except Exception:  # noqa: BLE001
                pass
        self.client = None

    def altlast_abraeumen(self):
        """Altlasten aus Vorfassungen EINMAL abraeumen - mit Nachlesen und
        Merker (seit 1.2.8; ersetzt retained_aufraeumen() aus 1.2.6).

        Bis 1.2.5 ging jedes Thema retained hinaus, bis 1.2.7 noch valid und
        last_error. Seit 1.2.8 ist nur online retained (Letzter Wille, siehe
        start()). Alles andere, was aus einer Vorfassung noch im Broker
        steht, kaeme nach einem Neustart des Miniservers als frisch heraus -
        am schlimmsten last_error: der Fehlertext blieb stehen, waehrend der
        Dienst laengst wieder mass, weil die Loeschung (leerer Wert) nie
        retained hinausging (Pruefung-Ultraschall-1.2.8, Fall R5).

        1.2.6 raeumte bei JEDER Verbindung blind ab - ohne nachzusehen, ob
        etwas da ist, und ohne nachzulesen, ob es weg ist. Jetzt:
          * nur, was wirklich retained im Broker steht (broker_leeren liest
            es vorher und hinterher);
          * der Merker entsteht ERST nach dem Nachlesen, nie nach dem
            Senden;
          * er traegt Kennung, Praefix und Themenliste. Ein Merker einer
            anderen Fassung, eines anderen Praefixes oder mit anderer Liste
            zaehlt nicht - dann wird neu nachgesehen.
        Rueckgabe wie broker_leeren: 0 erledigt, 1 Reste, 2 nicht moeglich.
        """
        namen = sorted(n for n, f in gem.FELDER.items() if not f.get("retain"))
        soll = "{0}|{1}|{2}".format(ALTLAST_KENNUNG, self.praefix, ",".join(namen))
        merker = gem.ALTLAST_MERKER
        if merker:
            try:
                with open(merker, "r", encoding="utf-8") as fh:
                    if fh.read().strip() == soll:
                        self.altlast_stand = 0
                        return 0
            except OSError:
                pass
        code, geleert, rest, grund = broker_leeren(self.praefix, namen)
        self.altlast_stand = code
        self.altlast_zeit = time.time()
        if code == 2:
            log.warning("MQTT: Altlasten im Broker nicht geprueft (%s) - "
                        "neuer Versuch spaeter.", grund)
            return 2
        if rest:
            log.warning("MQTT: %d von %d zurueckbehaltenen Altwerten stehen "
                        "noch im Broker (%s) - neuer Versuch spaeter.",
                        len(rest), len(geleert), ", ".join(rest))
            return 1
        if merker:
            try:
                os.makedirs(os.path.dirname(merker), exist_ok=True)
                with open(merker, "w", encoding="utf-8") as fh:
                    fh.write(soll + "\n")
            except OSError as fehler:
                log.warning("MQTT: Merker %s nicht schreibbar (%s) - beim "
                            "naechsten Start wird erneut nachgesehen.",
                            merker, fehler)
        if geleert:
            log.info("MQTT: %d zurueckbehaltene Altwerte aus frueheren "
                     "Fassungen geloescht und nachgelesen (%s).",
                     len(geleert), ", ".join(geleert))
        return 0

    def senden(self, unterthema, wert):
        """Ein Thema veroeffentlichen - Retain aus der TABELLE (seit 1.2.6).

        Die Entscheidung haengt am Themenstamm, nicht am Aufruf. Wer sie an
        der Aufrufstelle trifft, macht bei einem Sammelaufruf entweder das
        Lebenszeichen retained (falsch) oder die Zustaende nicht (auch
        falsch) - so geschehen bei ACTiKamera 1.9.19. Die Tabelle steht in
        bin/us_vorgaben.json, derselben Datei, aus der die Oberflaeche die
        Spalte "zurueckbehalten" im Reiter "Einbindung in Loxone" fuellt.

        Zwei Ausnahmen, beide bewusst:
          * Ein Thema OHNE Tabelleneintrag geht fluechtig hinaus. Was
            niemand beschrieben hat, soll nicht auf Dauer im Broker stehen.
          * Ein LEERER Wert geht nie retained hinaus - eine leere Nutzlast
            LOESCHT das Thema im Broker, und last_error ist im Regelfall
            leer.
        """
        if not self.client:
            return
        text = "" if wert is None else str(wert)
        feld = gem.FELDER.get(unterthema) or {}
        behalten = bool(feld.get("retain")) and text != ""
        try:
            erg = self.client.publish(self.praefix + "/" + unterthema,
                                      text, qos=0, retain=behalten)
        except Exception as fehler:  # noqa: BLE001
            log.error("MQTT-Veröffentlichung fehlgeschlagen: %s", fehler)
            return
        # DEN RUECKGABEWERT ANSEHEN (seit 1.2.6).
        #
        # publish() wirft nicht, wenn die Verbindung fort ist - es gibt einen
        # Rueckgabewert ungleich 0 zurueck. Am laufenden Broker gemessen
        # (13.09.2026): nach einer abgelehnten Anmeldung scheitert jede
        # Veroeffentlichung still, und bis 1.2.5 sah das niemand.
        rc = getattr(erg, "rc", 0)
        if rc:
            # Hoechstens eine Zeile je Minute (M2): waehrend paho mit
            # abgewiesenen Zugangsdaten weiterprobiert, scheitert JEDE
            # Sendung - gemessen 29 Zeilen in 40 s, die das Protokoll
            # verdraengten.
            jetzt = time.time()
            if jetzt - self.sendefehler_gemeldet >= 60:
                log.error("MQTT-Veröffentlichung von %s abgewiesen (Code %s)%s",
                          unterthema, rc,
                          "" if not self.sendefehler_still else
                          " - dazu {0} weitere seit der letzten Meldung".format(
                              self.sendefehler_still))
                self.sendefehler_gemeldet = jetzt
                self.sendefehler_still = 0
            else:
                self.sendefehler_still += 1

    def stop(self):
        if not self.client:
            return
        try:
            # Geht retained hinaus (us_vorgaben.json) - bei einem sauberen
            # Ende sendet der Broker den Letzten Willen NICHT, also sagt es
            # der Dienst selbst. Sonst stuende nach einem Anhalten die 1 von
            # vorhin im Broker (Pruefung-Ultraschall-1.2.8, Fall R9).
            self.senden("online", "0")
            self.client.loop_stop()
            self.client.disconnect()
        except Exception:  # noqa: BLE001
            pass
        # Danach gibt es keinen Client mehr. Wer das weglaesst, laesst eine
        # Huelle stehen, an der "ist MQTT an?" spaeter falsch abgelesen wird.
        self.client = None


def udp_senden(cfg, wert):
    """Messwert per UDP an den Miniserver - der Weg der Originalfassung."""
    nummer = str(cfg.get("udp_miniserver", "1")).strip() or "1"
    ms = gem.miniserver_liste().get(nummer)
    if not ms or not ms["ip"]:
        return False, "Miniserver {0} nicht in general.json gefunden".format(nummer)
    try:
        port = int(str(cfg.get("udp_port", "")).strip())
    except (TypeError, ValueError):
        return False, "Kein gültiger UDP-Port eingetragen"
    try:
        sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        sock.sendto(str(wert).encode("utf-8"), (ms["ip"], port))
        sock.close()
        return True, "{0}:{1}".format(ms["ip"], port)
    except OSError as fehler:
        return False, str(fehler)


class Dienst:
    def __init__(self):
        self.cfg, alt = gem.konfiguration_lesen()
        if alt:
            log.info("Konfiguration im alten Format erkannt - wird übernommen "
                     "und beim nächsten Speichern neu geschrieben")
        self.praefix, falsch = gem.praefix_aus(self.cfg)
        if falsch:
            log.warning("Themenpraefix '%s' ist nicht brauchbar (erlaubt sind Buchstaben, "
                        "Ziffern, - und _) - gesendet wird unter 'ultraschall'.", falsch[:40])
        self.mqtt = Mqtt(self.praefix)
        self.sensor = None
        self.laeuft = True
        self.letzter_stand = {}
        self.config_mtime = self._mtime()
        self._gemeldet = {}
        # Umlaufender Zaehler, 0..999. -1 heisst "noch nie gelaufen";
        # 0 waere ein gueltiger Stand und damit nicht zu unterscheiden.
        #
        # Warum ein Zaehler UND ein Zeitstempel: ein Raspberry Pi hat
        # keine Echtzeituhr. Nach dem Hochfahren steht er in der
        # Vergangenheit, und sobald NTP greift, springt die Zeit. Springt
        # sie nach vorn, wird ein gerechnetes Alter negativ und meldet
        # nach max(0, ...) "gerade eben gemessen". Ein umlaufender Zaehler
        # ist davon unabhaengig - in Loxone genuegt ein Baustein, der auf
        # "unveraendert seit N Minuten" schaut.
        self.zaehler = -1
        # Wann zuletzt WIRKLICH gemessen wurde (Unix-Sekunden, 0 = noch nie).
        # Getrennt vom Herzschlag, siehe durchgang().
        #
        # Uebernommen wird der Stand aus einer vorhandenen Zustandsdatei: ein
        # Neustart des Dienstes ist kein Grund, eine gelungene Messung von
        # vorhin fuer nie geschehen zu erklaeren. Ist keine da oder ist sie
        # unlesbar, bleibt es bei 0 - dann meldet der Endpunkt ALTER und
        # OK=0, und das ist die richtige Richtung.
        self.letzte_messung = 0
        # DER LETZTE GUELTIGE WERT (Durchgang 02.10.2026, C1/M4). Faellt der
        # Sensor aus, meldet der Endpunkt ihn mit VALID=0 weiter - wie MQTT,
        # wo der Altwert im virtuellen Eingang stehen bleibt. Bis 1.2.10
        # kamen dort leere Felder, die Loxone als 0 liest ("Behaelter leer").
        self.letzte_gueltig = {"entfernung": None, "prozent": None, "liter": None}
        try:
            with open(gem.STATUS_FILE, "r", encoding="utf-8") as fh:
                alt_stand = json.load(fh)
            if isinstance(alt_stand, dict):
                self.letzte_messung = int(alt_stand.get("zeit") or 0)
                endung = "" if _zahl_oder_none(alt_stand.get("entfernung")) is not None \
                    else "_letzte"
                for k in self.letzte_gueltig:
                    self.letzte_gueltig[k] = _zahl_oder_none(alt_stand.get(k + endung))
        except (OSError, ValueError, TypeError):
            pass
        # C6: Messfaeden, deren Sensorzugriff die Frist ueberschritten hat.
        self._haengend = []
        # M2: zuletzt gemeldeter MQTT-Zustand fuer die Zustandsdatei.
        self.mqtt_grund = ""
        # M3: wann die vorgemerkten frueheren Praefixe zuletzt versucht wurden.
        self.praefixe_zeit = 0.0
        # Wann der naechste MQTT-Verbindungsversuch fruehestens ansteht, und
        # wie lange dann gewartet wird. Siehe mqtt_nachfassen().
        self.mqtt_naechster = 0.0
        self.mqtt_wartezeit = 60.0
        self.mqtt_soll = (self.cfg.get("mqtt", "1") == "1")
        # Lebenszeichen in Hausform (seit 1.2.18, E4): status/ok ist -1, bis der erste
        # Durchgang gelaufen ist; durchgang() setzt 1/0, _ausgeschaltet() 0.
        self._ok = -1
        # enabled != 1 wird EINMAL gemeldet (valid 0, last_error), danach nur Lebenszeichen.
        self._aus_gemeldet = False

    def _einmal(self, schluessel, text, stufe="error", wieder_nach=3600):
        """Dieselbe Meldung nicht bei jedem Durchgang wiederholen.

        Ein fehlender Sensor bleibt fehlend. Ohne diese Bremse schriebe der
        Dienst bei einem Messtakt von 60 Sekunden 1440 gleichlautende Zeilen
        am Tag ins Protokoll und verdraengte alles Uebrige.
        """
        jetzt = time.time()
        alt = self._gemeldet.get(schluessel)
        if alt and alt[0] == text and (jetzt - alt[1]) < wieder_nach:
            return False
        self._gemeldet[schluessel] = (text, jetzt)
        getattr(log, stufe)("%s", text)
        return True

    def _mtime(self):
        try:
            return os.path.getmtime(gem.CONFIG_FILE)
        except OSError:
            return 0

    def mqtt_nachfassen(self):
        """MQTT verbindet nicht EINMAL, sondern bis es klappt (seit 1.2.2).

        Beim Systemstart startet daemon/daemon diesen Dienst, waehrend das
        MQTT-Gateway und der Broker noch hochfahren. Der erste
        Verbindungsversuch scheitert dann - das ist der Normalfall, kein
        Ausnahmefall. Bis 1.2.1 wurde er genau einmal unternommen; danach
        blieb der Regelweg bis zum naechsten Dienstneustart aus, ohne dass
        nach der einen Fehlerzeile im Protokoll noch etwas darauf hinwies.

        Erst nach einer Minute, dann immer seltener, hoechstens alle fuenf
        Minuten. Und kommt die Verbindung zustande, wird ALLES neu gesendet:
        der Broker kennt die Werte nicht, und der Doppelt-senden-Filter
        haelt sie sonst zurueck.
        """
        if not self.mqtt_soll or self.mqtt.client is not None:
            return False
        jetzt = time.time()
        if jetzt < self.mqtt_naechster:
            return False
        if self.mqtt.start():
            self.mqtt_wartezeit = 60.0
            self.mqtt_naechster = 0.0
            # Der Doppelt-senden-Filter kennt den Broker nicht. Seit dem
            # Durchgang 02.10.2026 (M8) sendet nach_verbindung() die zuletzt
            # gesendeten Werte gleich nach der Anmeldung neu - nicht erst
            # mit dem naechsten Durchgang.
            log.info("MQTT-Verbindung nachgeholt - alle Werte werden neu gesendet")
            return True
        self.mqtt_naechster = jetzt + self.mqtt_wartezeit
        self.mqtt_wartezeit = min(300.0, self.mqtt_wartezeit * 2.0)
        return False

    def mqtt_ablehnung_pruefen(self):
        """M2: weist der Broker eine WIEDERverbindung ab, wird die Huelle
        zurueckgenommen. Das Nachfassen baut sie dann mit frisch gelesener
        general.json neu auf - paho selbst probiert nur mit den alten
        Zugangsdaten weiter (gemessen: 5 von 5 Versuchen mit dem alten
        Kennwort, keiner mit dem neuen)."""
        m = self.mqtt
        if m.client is None or m.connack in (None, 0):
            return False
        self.mqtt_grund = m.abgelehnt or "Code {0}".format(m.connack)
        self._einmal("mqtt_abgewiesen",
                     "MQTT: der Broker weist die Anmeldung ab ({0}) - die "
                     "Verbindung wird neu aufgebaut, die Zugangsdaten werden "
                     "aus general.json neu gelesen.".format(self.mqtt_grund),
                     "warning", 60)
        m._abraeumen()
        return True

    def nach_verbindung(self):
        """M1/M8: nach jeder Anmeldung die zuletzt gesendeten Werte einmal
        neu senden - der Broker kennt sie nicht, und der Doppelt-senden-
        Filter hielte sie zurueck. Dazu die vorgemerkten Praefixe."""
        m = self.mqtt
        if not m.neu_verbunden:
            return False
        m.neu_verbunden = False
        self.mqtt_grund = ""
        self._gemeldet.pop("mqtt_abgewiesen", None)
        stand = dict(self.letzter_stand)
        for thema in sorted(stand):
            m.senden(thema, stand[thema])
        if stand:
            log.info("MQTT angemeldet - %d zuletzt gesendete Werte erneut "
                     "gesendet.", len(stand))
        self.praefixe_nachfassen(sofort=True)
        return True

    def mqtt_zustand(self):
        """Fuer die Zustandsdatei und den Reiter Test (M2)."""
        if not self.mqtt_soll:
            return "aus"
        if self.mqtt.verbunden():
            return "verbunden"
        if self.mqtt_grund or self.mqtt.abgelehnt:
            return "abgewiesen"
        return "nicht_verbunden"

    def praefixe_nachfassen(self, sofort=False):
        """M3: vorgemerkte fruehere Praefixe abraeumen - bei jeder Anmeldung
        und stuendlich, nur bei stehender Verbindung."""
        if not self.mqtt.verbunden():
            return
        if not sofort and time.time() - self.praefixe_zeit < 3600:
            return
        liste = gem.praefixe_vorgemerkt()
        if not liste:
            return
        self.praefixe_zeit = time.time()
        for p in liste:
            if p == self.praefix:
                # Wieder das aktuelle Praefix - dort sendet der Dienst.
                gem.praefix_entfernen(p)
                continue
            code, geleert, rest, grund = broker_leeren(p, sorted(gem.FELDER))
            if code == 0:
                gem.praefix_entfernen(p)
                log.info("MQTT: frueheres Praefix %s abgeraeumt und nachgelesen "
                         "(%d Themen).", p, len(geleert))
            else:
                self._einmal("praefix_" + p,
                             "MQTT: frueheres Praefix {0} noch nicht abgeraeumt "
                             "({1}) - neuer Versuch spaeter.".format(
                                 p, grund or ", ".join(rest)), "warning")

    def messen_mit_frist(self):
        """C6: die Messung mit Frist - Messdauer plus 10 s.

        Im Dienst lief sensor.messen() bis 1.2.10 ohne Zeitgrenze im
        Hauptfaden. Haengt ein Zugriff (I2C-Takt festgehalten, gpiozero
        wartet), stand der Dienst: keine Zustandsdatei, kein Zaehler, und
        weil der paho-Netzfaden die Verbindung hielt, blieb online=1
        stehen. Jetzt misst ein eigener Faden; ueberschreitet er die Frist,
        bleibt er zurueck (ein Faden laesst sich nicht abbrechen), der
        Durchgang meldet valid=0 mit Grund, und der Sensor wird neu
        geoeffnet. Haengen schon drei, wird nicht weiter gestapelt."""
        self._haengend = [t for t in self._haengend if t.is_alive()]
        anzahl, abstand, _ = gem.messplan(self.cfg)
        frist = (anzahl - 1) * abstand + 10.0
        if len(self._haengend) >= 3:
            return {"entfernung": None, "roh": [], "verworfen": [],
                    "fehler": ("{0} fruehere Sensorzugriffe haengen noch - es "
                               "wird nicht erneut gemessen. Ein Neustart des "
                               "Dienstes gibt sie frei.").format(len(self._haengend)),
                    "sensorfehler": False, "haengt": True, "hinweise": []}
        ablage = {}
        sensor = self.sensor

        def lauf():
            try:
                ablage["e"] = gem.messen(self.cfg, sensor)
            except Exception as fehler:  # noqa: BLE001
                ablage["x"] = fehler

        faden = threading.Thread(target=lauf, name="messung", daemon=True)
        faden.start()
        faden.join(frist)
        if faden.is_alive():
            self._haengend.append(faden)
            return {"entfernung": None, "roh": [], "verworfen": [],
                    "fehler": ("Der Sensor hat nicht innerhalb von {0:.0f} s "
                               "geantwortet - der Zugriff haengt. Der Sensor "
                               "wird neu geoeffnet.").format(frist),
                    "sensorfehler": True, "haengt": True, "hinweise": []}
        if "x" in ablage:
            raise ablage["x"]
        return ablage["e"]

    def altlast_nachfassen(self):
        """Ist das einmalige Abraeumen offen geblieben (Broker verweigerte,
        Loeschung kam nicht an), wird es stuendlich erneut versucht - nicht
        in jedem Takt: ein Versuch kostet rund vier Sekunden (seit 1.2.8)."""
        m = self.mqtt
        if m.client is None or m.altlast_stand in (None, 0):
            return
        if time.time() - m.altlast_zeit >= 3600:
            m.altlast_abraeumen()

    def _senden(self, thema, wert, erzwingen=False):
        wert = "" if wert is None else str(wert)
        if not erzwingen and self.letzter_stand.get(thema) == wert:
            return False
        self.letzter_stand[thema] = wert
        self.mqtt.senden(thema, wert)
        return True

    def zustand_schreiben(self, daten):
        try:
            # Die Nebendatei traegt die PID (seit 1.2.2). Bis 1.2.1 hiess sie
            # fest "<status>.tmp", waehrend konfiguration_schreiben() in
            # us_common.py die PID schon anhaengte. Schreiben zwei Exemplare
            # des Dienstes gleichzeitig - ein Fall, den die PID-Datei nicht
            # ausschliesst, siehe pid_schreiben() -, dann ueberschreibt einer
            # die Nebendatei des anderen, und os.replace zieht eine Mischung
            # an ihren Platz.
            gem.ram_ordner_anlegen()
            temp = "{0}.tmp.{1}".format(gem.STATUS_FILE, os.getpid())
            with open(temp, "w", encoding="utf-8") as fh:
                json.dump(daten, fh, ensure_ascii=False)
            os.replace(temp, gem.STATUS_FILE)
            os.chmod(gem.STATUS_FILE, 0o644)
        except OSError as fehler:
            log.warning("Zustandsdatei nicht schreibbar: %s", fehler)

    def durchgang(self, erzwingen=False, ausfall=None, gezaehlt=False):
        # Seit 1.2.18 zaehlt schleifenlauf() den Zaehler je Lauf der Dienstschleife -
        # auch bei ausgeschaltetem Plugin (status/zaehler). Ein einzelner Aufruf ohne
        # schleifenlauf() zaehlt wie bisher selbst.
        if not gezaehlt:
            self.zaehler = 0 if self.zaehler < 0 else (self.zaehler + 1) % 1000
        if ausfall is not None:
            # DER SENSOR LIESS SICH NICHT OEFFNEN (Durchgang 02.10.2026, C1).
            #
            # Bis 1.2.10 lief in diesem Fall gar kein Durchgang: keine
            # Zustandsdatei, kein ts/zaehler/online ueber MQTT, der
            # Herzschlag stand - und der Endpunkt meldete weiter VALID=1 mit
            # dem alten Abstand, waehrend MQTT valid=0 sagte (gemessen,
            # Code-Pruefer C1, MQTT-Pruefer M7). Jetzt ist es ein Durchgang
            # ohne Messung: valid=0, der Grund in last_error, das
            # Lebenszeichen geht weiter, und im naechsten Takt wird der
            # Sensor erneut geoeffnet.
            ergebnis = {"entfernung": None, "roh": [], "verworfen": [],
                        "fehler": ausfall, "sensorfehler": True, "hinweise": []}
        else:
            ergebnis = self.messen_mit_frist()
        # Was an der Konfiguration nicht stimmt, wird gesagt - einmal je
        # Stunde und je Sache. Bis 1.2.1 fiel ein unlesbarer Wert still
        # auf die Vorgabe zurueck; gemessen wurde dann ohne Korrektur,
        # und im Protokoll stand nichts davon.
        # Seit 1.2.18 (E3) ist ein Hinweis ein Eintrag mit Schluessel, Werten und dem
        # deutschen Satz t fuer dieses Protokoll; die Oberflaeche uebersetzt den Schluessel.
        for nummer, eintrag in enumerate(ergebnis.get("hinweise") or []):
            if isinstance(eintrag, dict):
                self._einmal("cfg%d" % nummer, str(eintrag.get("t", "")),
                             str(eintrag.get("stufe", "warning")))
            else:
                self._einmal("cfg%d" % nummer, str(eintrag), "warning")
        entfernung = ergebnis["entfernung"]
        prozent, liter = gem.fuellstand(self.cfg, entfernung)

        if entfernung is None:
            if ausfall is None:
                self._einmal("messung", ergebnis["fehler"], "warning")
            self._senden("valid", "0", erzwingen)
            self._senden("last_error", ergebnis["fehler"], erzwingen)
            # DIE -1-REGEL MIT DER ENTSCHIEDENEN AUSNAHME (seit 1.2.18, Entscheidung 2
            # der Gruppe 17). Eine einzelne ungueltige Messung laesst den letzten
            # gueltigen Wert STEHEN, valid=0 sagt es: ein -1 bei jedem Aussetzer sperrte
            # im Musterprojekt ueber den Trockenlaufschutz (#30) die Pumpe und verfaelschte
            # die Verbrauchsrechnung (#13/#14/#32/#33). -1 geht nur dort hinaus, wo es
            # KEINE Aussage gibt: seit dem Dienststart (und laut Zustandsdatei) nie gueltig
            # gemessen, oder level/liter ohne Kalibrierung bzw. ohne Gesamtvolumen - das ist
            # eine feste Tatsache. Gefragt wird mit derselben Funktion, die rechnet.
            kal_p, kal_l = gem.fuellstand(self.cfg, 0.0)
            nie = self.letzte_gueltig["entfernung"] is None
            if nie:
                self._senden("distance", -1, erzwingen)
            if nie or kal_p is None:
                self._senden("level", -1, erzwingen)
            if nie or kal_l is None:
                self._senden("liter", -1, erzwingen)
            # NACH EINEM SENSORFEHLER WIRD DER SENSOR NEU AUFGEBAUT
            # (seit 1.2.2).
            #
            # gem.messen() faengt SensorFehler selbst ab und gibt ihn im
            # Ergebnis zurueck. Bis 1.2.1 blieb self.sensor danach stehen,
            # und der Wiederaufbau in start() laeuft nur bei
            # "self.sensor is None". Ein Wackler am I2C-Kabel oder ein kurz
            # stromloser Sensor hiess damit: das alte Busobjekt bleibt, jede
            # weitere Messung scheitert daran, die Meldung wird von _einmal()
            # auf eine je Stunde gedaempft - und die Zeile "Sensor wieder
            # ansprechbar" war auf diesem Weg unerreichbar. Der Fehler
            # ueberlebte bis zum naechsten Dienstneustart, obwohl gerade
            # hier ein Neuoeffnen hilft.
            #
            # NUR bei einem Sensorfehler. "Keine brauchbare Messung" heisst,
            # dass das Geraet antwortet und die Werte nur nicht passen - da
            # hilft kein Neuoeffnen, und wer es in jedem Takt versucht,
            # erzeugt Last ohne Gegenwert.
        else:
            self._gemeldet.pop("messung", None)
            log.info("Entfernung %.1f cm%s%s", entfernung,
                     "" if prozent is None else "  Füllstand {0:.1f} %".format(prozent),
                     "" if liter is None else "  {0:.1f} l".format(liter))
            self._senden("valid", "1", erzwingen)
            self._senden("distance", entfernung, erzwingen)
            # -1-Regel (seit 1.2.18): ohne Kalibrierung bzw. ohne Gesamtvolumen -1 -
            # bis 1.2.17 ging dann gar nichts hinaus, und der Eingang in Loxone zeigte 0,
            # also "Behaelter leer".
            self._senden("level", -1 if prozent is None else prozent, erzwingen)
            self._senden("liter", -1 if liter is None else liter, erzwingen)
            # Ein gueltiger Durchgang MIT Sensorfehlern (C2) traegt den Fehler
            # weiter in last_error - bis 1.2.10 ging hier immer "" hinaus,
            # waehrend die Zustandsdatei den Fehler trug.
            self._senden("last_error", ergebnis["fehler"], erzwingen)
            if ergebnis["fehler"]:
                self._einmal("teilfehler", ergebnis["fehler"], "warning")
            else:
                self._gemeldet.pop("teilfehler", None)
            self.letzte_gueltig = {"entfernung": entfernung, "prozent": prozent,
                                   "liter": liter}

            if self.cfg.get("udp", "0") == "1":
                ok, wohin = udp_senden(self.cfg, int(round(entfernung)))
                if ok:
                    log.info("Per UDP an %s gesendet: %d", wohin, round(entfernung))
                else:
                    log.warning("UDP fehlgeschlagen: %s", wohin)

        # NEU OEFFNEN NACH JEDEM SENSORFEHLER (Durchgang 02.10.2026, C2).
        # Bis 1.2.10 nur, wenn der Durchgang KEINEN Wert ergab - ein
        # Wackler, der jeden Durchgang ab der dritten Messung trifft, wurde
        # damit nie durch Neuoeffnen behoben. Haengt der Zugriff (C6), wird
        # das alte Objekt nicht geschlossen: das koennte selbst haengen.
        if ergebnis.get("sensorfehler") and self.sensor is not None:
            if not ergebnis.get("haengt"):
                try:
                    self.sensor.schliessen()
                except Exception:  # noqa: BLE001
                    pass
            self.sensor = None

        # DER HERZSCHLAG. Er geht in JEDEM Durchgang hinaus, auch wenn sich
        # sonst nichts geaendert hat - der Doppelt-senden-Filter wird fuer
        # diese Themen uebergangen. Sonst waere ausgerechnet der Zeitstempel
        # der aelteste Wert im Broker.
        #
        # Ohne ihn ist ein toter Dienst von einem ruhigen Behaelter nicht zu
        # unterscheiden: der virtuelle Eingang behaelt seinen letzten
        # Stand, und in der App sieht alles
        # normal aus. Das Last-Will traegt nur, wenn der Prozess STIRBT -
        # haengt er, bleibt die Verbindung stehen und online auf 1.
        #
        # ZWEI ZEITEN, UND SIE BEANTWORTEN VERSCHIEDENE FRAGEN (seit 1.2.2):
        #
        #   ts (= "zeit")   wann zuletzt WIRKLICH gemessen wurde
        #   herzschlag      wann der Dienst zuletzt einen Durchgang hatte
        #
        # Bis 1.2.1 war beides dasselbe: ts wurde in JEDEM Durchgang
        # aufgefrischt, auch nach einer gescheiterten Messung. Der Endpunkt
        # leitet ONLINE und OK aber ALLEIN aus dem Alter von ts ab
        # (webfrontend/html/index.php). Ein abgeklemmter Sensor meldete
        # damit
        #     ULTRA;OK=1;DISTANCE=;...;VALID=0;ONLINE=1;ALTER=12
        # also einen frischen Wert, den es nicht gab. Nur VALID verriet die
        # Wahrheit - und genau die beiden Felder, die eine Ausfallerkennung
        # in Loxone benutzt, sagten das Gegenteil.
        #
        # Die Hausregel lautet: ein Zeitstempel, auf den eine
        # Ausfallerkennung baut, wird nur nach einem ERFOLGREICHEN Abruf
        # fortgeschrieben.
        #
        # SEIT 1.2.18 GIBT ES DAZU DAS LEBENSZEICHEN IN HAUSFORM (E4):
        # status/zaehler, status/ts und status/ok je Lauf der Dienstschleife,
        # auch bei ausgeschaltetem Plugin (schleifenlauf(), _herzschlag()).
        # ts, zaehler und online gehen fuer Bestandsanlagen weiter hinaus.
        # "herzschlag" steht weiter nur in der Zustandsdatei - dort liest es
        # die Oberflaeche, um "laeuft, misst aber nicht" von "laeuft nicht"
        # zu trennen.
        jetzt = int(time.time())
        if entfernung is not None:
            self.letzte_messung = jetzt
        self._senden("ts", self.letzte_messung, True)
        self._senden("zaehler", self.zaehler, True)
        self._senden("online", "1", True)
        self._ok = 1 if entfernung is not None else 0

        self.zustand_schreiben({
            "zeit": self.letzte_messung,
            "herzschlag": jetzt,
            "zaehler": self.zaehler,
            "version": gem.VERSION,
            "sensor": self.cfg.get("sensor", "srf02"),
            "entfernung": entfernung,
            "prozent": prozent,
            "liter": liter,
            # Der letzte GUELTIGE Stand (M4) - der Endpunkt liefert ihn bei
            # einem Ausfall mit VALID=0 statt leerer Felder.
            "entfernung_letzte": self.letzte_gueltig["entfernung"],
            "prozent_letzte": self.letzte_gueltig["prozent"],
            "liter_letzte": self.letzte_gueltig["liter"],
            "roh": ergebnis["roh"],
            "verworfen": ergebnis["verworfen"],
            "fehler": ergebnis["fehler"],
            # Der MQTT-Zustand fuer den Reiter Test (M2).
            "mqtt": self.mqtt_zustand(),
            "mqtt_grund": ("" if self.mqtt.verbunden() or not self.mqtt_soll
                           else (self.mqtt_grund or self.mqtt.abgelehnt)),
        })

    def _herzschlag(self):
        """Das Lebenszeichen in Hausform (seit 1.2.18, E4; Regeln/07): je Lauf der
        Dienstschleife status/zaehler (derselbe Zaehler wie zaehler), status/ts und
        status/ok - mit erzwingen, also auch ohne Aenderung, und auch bei
        ausgeschaltetem Plugin, solange der Dienst laeuft. Fluechtig (Feldtabelle)."""
        self._senden("status/zaehler", self.zaehler, True)
        self._senden("status/ts", int(time.time()), True)
        self._senden("status/ok", self._ok, True)
        if self._ok in (0, 1) and not self._aus_gemeldet:     # ausgeschaltet ist kein Ausfall, -1 heisst noch keine Messung
            ansage_lage("ausfall", self._ok == 0, "", 1800, max(600, 3 * gem.zahl(self.cfg, "intervall", 60, int)))

    def _ausgeschaltet(self):
        """enabled != 1 bei laufendem Dienst (seit 1.2.18): EINMAL valid 0 und
        last_error "Plugin ausgeschaltet", status/ok 0; danach nur das Lebenszeichen.
        distance/level/liter bleiben stehen - ueber den Behaelter gibt es nichts Neues.
        Bis 1.2.17 kam in diesem Fall gar nichts, und Loxone meldete nach fuenf
        Minuten "kein Lebenszeichen" statt "Plugin ausgeschaltet"."""
        if not self._aus_gemeldet:
            self._senden("valid", "0", True)
            self._senden("last_error", "Plugin ausgeschaltet", True)
            self._aus_gemeldet = True
        self._ok = 0

    def schleifenlauf(self, erzwingen=False, ausfall=None):
        """Ein Lauf der Dienstschleife (seit 1.2.18): Zaehler weiter, dann ein
        Durchgang - oder bei ausgeschaltetem Plugin die einmalige Meldung -, dann
        das Lebenszeichen."""
        self.zaehler = 0 if self.zaehler < 0 else (self.zaehler + 1) % 1000
        if self.cfg.get("enabled", "0") == "1":
            self._aus_gemeldet = False
            self.durchgang(erzwingen=erzwingen, ausfall=ausfall, gezaehlt=True)
        else:
            self._ausgeschaltet()
        self._herzschlag()

    def start(self):
        log.info("Ultraschall Entfernung %s startet", gem.VERSION)
        log.info("Konfiguration: %s", gem.CONFIG_FILE)

        if self.cfg.get("enabled", "0") != "1":
            log.warning("Das Plugin ist ausgeschaltet. Im Reiter Einstellungen "
                        "einschalten und speichern.")
            # Kein harter Abbruch: die Konfiguration wird weiter beobachtet,
            # damit ein Einschalten ohne Neustart wirkt.

        if self.cfg.get("mqtt", "1") == "1":
            self.mqtt.start()
        else:
            log.info("MQTT ist ausgeschaltet")

        try:
            self.sensor = gem.sensor_aufbauen(self.cfg)
            self.sensor.oeffnen()
            log.info("Sensor %s bereit", self.cfg.get("sensor", "srf02"))
        except gem.SensorFehler as fehler:
            self._einmal("sensor", str(fehler))
            self.sensor = None

        intervall = max(5, gem.zahl(self.cfg, "intervall", 60, int))
        vollmeldung_alle = max(intervall, gem.zahl(self.cfg, "aktualisierung", 300, int))
        letzte_vollmeldung = 0

        while self.laeuft:
            ausfall = None
            if self.cfg.get("enabled", "0") == "1":
                if self.sensor is None:
                    try:
                        self.sensor = gem.sensor_aufbauen(self.cfg)
                        self.sensor.oeffnen()
                        if self._gemeldet.pop("sensor", None):
                            log.info("Sensor wieder ansprechbar")
                    except gem.SensorFehler as fehler:
                        self._einmal("sensor", str(fehler))
                        self.sensor = None
                        ausfall = str(fehler)
                # C1: auch ohne offenen Sensor ein Durchgang - mit valid=0,
                # Grund und Lebenszeichen; bei der Vollmeldung mit erzwingen
                # (M7: valid/last_error gingen bis 1.2.10 nur einmal hinaus).
            # Seit 1.2.18 laeuft das Lebenszeichen auch bei ausgeschaltetem Plugin
            # (schleifenlauf); der Durchgang nur bei enabled=1.
            erzwingen = (time.time() - letzte_vollmeldung) >= vollmeldung_alle
            self.schleifenlauf(erzwingen=erzwingen, ausfall=ausfall)
            if erzwingen:
                letzte_vollmeldung = time.time()

            # Einmal je Takt nachsehen, ob das Protokoll zu gross wird.
            log_kappen()

            # Und einmal je Takt nachfassen, falls MQTT beim Start nicht
            # zustande kam. Kostet nichts, solange die Verbindung steht.
            self.mqtt_ablehnung_pruefen()
            self.mqtt_nachfassen()
            self.nach_verbindung()
            self.altlast_nachfassen()
            self.praefixe_nachfassen()

            if self._mtime() != self.config_mtime:
                log.info("Konfiguration geändert - wird neu eingelesen")
                self.config_mtime = self._mtime()
                neu, _ = gem.konfiguration_lesen()
                # max_cm steht seit 1.2.2 mit in dieser Liste: beim HC-SR04
                # geht der Wert als DistanceSensor(max_distance=...) in das
                # Sensorobjekt ein (us_common.py, HcSr04). Wer den Messbereich
                # von 200 auf 400 cm hebt, behielt bis 1.2.1 bis zum naechsten
                # Dienstneustart die alte Zwei-Meter-Grenze - alles darueber
                # meldete gpiozero als "nichts gehoert", und nichts erklaerte,
                # warum die Aenderung wirkungslos blieb.
                sensorwechsel = (neu.get("sensor") != self.cfg.get("sensor")
                                 or neu.get("i2c_bus") != self.cfg.get("i2c_bus")
                                 or neu.get("i2c_adresse") != self.cfg.get("i2c_adresse")
                                 or neu.get("gpio_trigger") != self.cfg.get("gpio_trigger")
                                 or neu.get("gpio_echo") != self.cfg.get("gpio_echo")
                                 or neu.get("max_cm") != self.cfg.get("max_cm"))
                # Praefix und MQTT-Zustand MITZIEHEN.
                #
                # Bis 1.1.12 wurden hier nur cfg, Takt und Vollmeldung neu
                # gesetzt; self.praefix und self.mqtt blieben, wie sie beim
                # Start waren. Gemessen mit Attrappe: Praefix in der Datei
                # geaendert, Dienst liest neu ein, misst weiter - und
                # veroeffentlicht ueber den ganzen Lauf ausschliesslich unter
                # dem ALTEN Praefix. Sechs Sendungen, keine einzige unter dem
                # neuen. Wer eine Sicherung mit anderem Praefix zurueckspielt,
                # bekam damit ein Plugin, das ins Leere sendet.
                mqtt_neu, falsch = gem.praefix_aus(neu)
                if falsch:
                    log.warning("Themenpraefix '%s' ist nicht brauchbar - gesendet wird "
                                "unter 'ultraschall'.", falsch[:40])
                mqtt_an = neu.get("mqtt", "1") == "1"
                # Entschieden wird am WUNSCH des Anwenders, nicht am Zustand
                # des Clients (seit 1.2.2). Bis 1.2.1 stand hier
                # "mqtt_an != (self.mqtt.client is not None)". Solange die
                # Verbindung steht, sagen beide dasselbe; steht sie nicht,
                # sagte die alte Form bei JEDER Aenderung an der
                # Konfiguration "neu aufbauen" und warf die Wartezeit des
                # Nachfassens weg - oder, mit dem stehengebliebenen Client
                # von 1.2.1, nie.
                if mqtt_neu != self.praefix or mqtt_an != self.mqtt_soll:
                    log.info("MQTT wird neu aufgebaut (Praefix %s -> %s, MQTT %s)",
                             self.praefix, mqtt_neu, "ein" if mqtt_an else "aus")
                    self.mqtt.stop()
                    # DAS ALTE PRAEFIX WIRD ABGERAEUMT (seit 1.2.8).
                    #
                    # online ist jetzt retained (Letzter Wille als Paar).
                    # stop() hat eben "online 0" unter dem ALTEN Praefix
                    # abgelegt; ohne diesen Schritt stuende es dort fuer
                    # immer - uninstall kennt nur das Praefix, das zuletzt
                    # in der Konfiguration stand. Genau so lag am 13.09.2026
                    # "ultraschall/online 0" im Broker (Regeln/07). Nur wenn
                    # MQTT an war: wer es ausgeschaltet hatte, will nicht,
                    # dass der Dienst den Broker anspricht.
                    # MQTT AUS RAEUMT AB WIE DER PRAEFIXWECHSEL (Durchgang
                    # 02.10.2026, M3, Entscheidung Nr. 26). Bis 1.2.10 nur
                    # beim Praefixwechsel; nach "MQTT aus" blieb online=0
                    # retained stehen (gemessen, MQTT-Pruefer P2). Was sich
                    # nicht abraeumen laesst - oder wer das Praefix bei
                    # ausgeschaltetem MQTT wechselt -, wird vorgemerkt und
                    # spaeter abgeraeumt; die Deinstallation leert alle.
                    if (mqtt_neu != self.praefix or not mqtt_an) and self.mqtt_soll:
                        code, geleert, rest, grund = broker_leeren(
                            self.praefix, sorted(gem.FELDER))
                        if code == 2:
                            log.warning("MQTT: altes Praefix %s nicht abgeraeumt (%s)",
                                        self.praefix, grund)
                        elif rest:
                            log.warning("MQTT: unter dem alten Praefix %s stehen noch "
                                        "%s", self.praefix, ", ".join(rest))
                        else:
                            log.info("MQTT: altes Praefix %s abgeraeumt und "
                                     "nachgelesen (%d Themen).", self.praefix,
                                     len(geleert))
                        if code != 0 and mqtt_neu != self.praefix:
                            if gem.praefix_vormerken(self.praefix):
                                log.info("MQTT: Praefix %s vorgemerkt - neuer "
                                         "Versuch spaeter, die Deinstallation "
                                         "leert es.", self.praefix)
                    elif mqtt_neu != self.praefix:
                        # MQTT war aus: der Dienst spricht den Broker nicht an.
                        if gem.praefix_vormerken(self.praefix):
                            log.info("MQTT: Praefix %s vorgemerkt (MQTT war aus) "
                                     "- abgeraeumt wird, sobald MQTT verbunden "
                                     "ist, spaetestens bei der Deinstallation.",
                                     self.praefix)
                    self.praefix = mqtt_neu
                    self.mqtt = Mqtt(self.praefix)
                    self.mqtt_soll = mqtt_an
                    self.mqtt_wartezeit = 60.0
                    self.mqtt_naechster = 0.0
                    if mqtt_an:
                        self.mqtt.start()
                self.cfg = neu
                self.letzter_stand.clear()
                if sensorwechsel and self.sensor is not None:
                    self.sensor.schliessen()
                    self.sensor = None
                intervall = max(5, gem.zahl(self.cfg, "intervall", 60, int))
                vollmeldung_alle = max(intervall, gem.zahl(self.cfg, "aktualisierung", 300, int))

            # In kleinen Schritten warten, damit ein Signal sofort greift -
            # UND damit eine Aenderung der Konfiguration nicht bis zum Ende
            # des Taktes liegen bleibt.
            #
            # Bis 1.1.1 wurde die Konfiguration nur einmal je Durchgang
            # geprueft. Wer das Plugin einschaltete, wartete bis zu einem
            # vollen Takt - bei der Vorgabe 300 s also fuenf Minuten, in denen
            # nichts geschah und nichts erklaerte, warum.
            #
            # Der Vorschlag, bei ausgeschaltetem Plugin einfach kuerzer zu
            # schlafen, deckt nur die Haelfte ab: dasselbe Warten trifft, wer
            # den Takt von 300 auf 10 stellt. Ein stat() je Sekunde kostet
            # nichts und loest beide Faelle.
            ende = time.time() + intervall
            while self.laeuft and time.time() < ende:
                if self._mtime() != self.config_mtime:
                    break
                # M1/M8: nach einer Wiederverbindung durch paho nicht bis zum
                # naechsten Durchgang warten.
                self.mqtt_ablehnung_pruefen()
                self.nach_verbindung()
                time.sleep(min(1.0, max(0.05, ende - time.time())))

    def stop(self):
        self.laeuft = False
        if self.sensor:
            self.sensor.schliessen()
        self.mqtt.stop()


def _zahl_oder_none(w):
    """Eine endliche Zahl aus der Zustandsdatei, sonst None."""
    if isinstance(w, bool) or not isinstance(w, (int, float)):
        return None
    try:
        import math
        return w if math.isfinite(w) else None
    except (TypeError, ValueError):
        return None


_DIENSTSPERRE = None


def dienstsperre_nehmen():
    """I3 (Durchgang 02.10.2026): nur EIN Dienst je Installation.

    fcntl.flock auf gem.DIENST_SPERRE ohne Warten. Der Deskriptor ist
    O_CLOEXEC und bleibt offen, solange der Dienst laeuft; das
    Betriebssystem gibt die Sperre beim Prozessende frei. Ohne fcntl oder
    ohne anlegbare Datei faellt sie OFFEN aus - dann gilt die Startsperre
    der Startwege. Rueckgabe False: ein anderer Dienst haelt sie."""
    global _DIENSTSPERRE
    try:
        import fcntl
    except ImportError:
        return True
    gem.ram_ordner_anlegen()
    try:
        fd = os.open(gem.DIENST_SPERRE,
                     os.O_RDWR | os.O_CREAT | getattr(os, "O_CLOEXEC", 0), 0o644)
    except OSError as fehler:
        log.warning("Sperrdatei %s nicht anlegbar (%s) - es gilt nur die "
                    "Startsperre der Startwege.", gem.DIENST_SPERRE, fehler)
        return True
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        os.close(fd)
        return False
    _DIENSTSPERRE = fd
    return True


def pid_schreiben():
    """Eigene PID hinterlegen, damit Oberflaeche und uninstall den Dienst
    finden, ohne die Befehlszeile durchsuchen zu muessen."""
    gem.ram_ordner_anlegen()
    try:
        with open(gem.PID_FILE, "w", encoding="utf-8") as fh:
            fh.write(str(os.getpid()))
    except OSError as err:
        log.warning("PID-Datei %s nicht schreibbar: %s", gem.PID_FILE, err)


def pid_entfernen():
    """Nur die eigene PID-Datei loeschen - nicht die eines zweiten Exemplars,
    das inzwischen gestartet sein koennte."""
    try:
        with open(gem.PID_FILE, encoding="utf-8") as fh:
            if fh.read().strip() != str(os.getpid()):
                return
        os.unlink(gem.PID_FILE)
    except OSError:
        pass


def mqtt_leeren():
    """Fuer uninstall/uninstall: die zurueckbehaltenen Themen dieser Linie
    am Broker abraeumen und nachlesen (seit 1.2.8).

    Entschieden am 18.09.2026 (Regeln/07): ein retained Letzter Wille ist
    nur erlaubt, wenn die Deinstallation das Thema abraeumt - sonst bliebe
    die 0 eines entfernten Plugins fuer immer stehen (so gemessen an
    "ultraschall/online 0", 13.09.2026). Geraeumt werden ALLE Namen der
    Feldtabelle unter dem Praefix aus der Konfiguration, also auch Altlasten
    aus Vorfassungen (valid, last_error). Ein fremdes Thema unter demselben
    Praefix bleibt stehen.

    Ausgabe in der Form der Installationsmeldungen; Rueckgabe 0 erledigt,
    1 Reste, 2 nicht moeglich.
    """
    if not gem.FELDER:
        print("<INFO> MQTT: bin/us_vorgaben.json fehlt - zurueckbehaltene "
              "Themen wurden nicht geleert.")
        return 2
    cfg, _ = gem.konfiguration_lesen()
    # E16 (seit 1.2.18): auch das AKTUELLE Praefix muss brauchbar sein. Bis 1.2.17
    # wurde es ungeprueft genommen; eine von Hand verdorbene Konfiguration mit "a/b"
    # raeumte unter "a/b/..." ab.
    roh = str(cfg.get("themenpraefix") or "").strip() or "ultraschall"
    schlimmster = 0
    if gem.PRAEFIX_MUSTER.match(roh):
        praefix = roh
        alle = [praefix]
    else:
        praefix = ""
        alle = []
        schlimmster = 2
        print("<INFO> MQTT: Themenpraefix '{0}' ist nicht brauchbar - darunter wurde "
              "nichts geleert.".format(roh[:40]))
    # M3 (Durchgang 02.10.2026): auch die vorgemerkten frueheren Praefixe -
    # bis 1.2.10 blieb unter ihnen online=0 fuer immer stehen.
    alle += [p for p in gem.praefixe_vorgemerkt() if p != praefix]
    for p in alle:
        code, geleert, rest, grund = broker_leeren(p, sorted(gem.FELDER))
        if code == 2:
            print("<INFO> MQTT: zurueckbehaltene Themen unter {0}/ nicht geleert "
                  "- {1}. Sie sind von Hand zu loeschen (System -> MQTT "
                  "Gateway).".format(p, grund))
        elif rest:
            print("<WARNING> MQTT: {0} zurueckbehaltene Themen stehen nach dem "
                  "Loeschen noch im Broker: {1}".format(len(rest), ", ".join(rest)))
        elif geleert:
            print("<OK> MQTT: {0} zurueckbehaltene Themen unter {1}/ geloescht "
                  "und nachgelesen ({2}).".format(len(geleert), p,
                                                  ", ".join(geleert)))
        else:
            print("<OK> MQTT: unter {0}/ stand nichts zurueckbehalten "
                  "(nachgelesen).".format(p))
        if code == 0 and p != praefix:
            gem.praefix_entfernen(p)
        schlimmster = max(schlimmster, 1 if (rest and code != 2) else code)
    return schlimmster


def main():
    # Ein unbekannter Schalter darf nicht den Dienst starten.
    #
    # "ultraschall.py --selbstest" (mit Tippfehler) fiel bis 1.1.12 still
    # durch und landete in der Dienstschleife. Wer ein Werkzeug von Hand
    # aufruft, soll bei einem Vertipper eine Antwort sehen, keinen Prozess.
    #
    # "--einmal" GIBT ES SEIT 1.2.2 NICHT MEHR - und vorher gab es ihn auch
    # nicht wirklich. Der Schalter stand in der Positivliste, wurde
    # angenommen, und danach las KEINE Zeile sys.argv wieder: der Aufruf
    # landete in der Dienstschleife. Wer der eingebauten Hilfe folgte,
    # startete damit ein ZWEITES Exemplar neben dem laufenden Dienst - beide
    # am selben Sensor, beide schreiben dieselbe Zustandsdatei, und
    # dienst.pid zeigte danach auf das zweite. Der Stopp-Knopf und
    # preupgrade.sh trafen den falschen Prozess.
    #
    # Nachgebaut wurde er nicht: den Einmalabruf gibt es bereits, und zwar
    # als eigenes Werkzeug (bin/us_messen.py). Der Reiter Test ruft es auf
    # und weist dabei ausdruecklich aus, ob wirklich gemessen wurde oder ob
    # der Stand des laufenden Dienstes gezeigt wird. Ein zweiter Weg zum
    # selben Zweck waere die zweite Wahrheit.
    #
    # GENAU EIN SCHALTER (seit 1.2.8): "--mqtt-leeren" fuer die
    # Deinstallation. Er startet keinen Dienst - er raeumt die
    # zurueckbehaltenen Themen dieser Linie am Broker ab und liest nach. Mit
    # drei Argumenten gilt der Aufruf fuer jede Diensterkennung dieses
    # Plugins als Einmallauf, nicht als Dienst (argv[1] ist das Skript,
    # argv[2] der Schalter).
    if sys.argv[1:] == ["--mqtt-leeren"]:
        sys.exit(mqtt_leeren())
    for a in sys.argv[1:]:
        sys.stderr.write("Unbekannter Schalter: {0}\n".format(a))
        sys.stderr.write("Dieses Skript kennt keine Schalter - es ist der "
                         "Dauerdienst.\n")
        sys.stderr.write("Eine einzelne Messung macht bin/us_messen.py.\n")
        sys.exit(2)

    # Ohne die gemeinsame Datenquelle wird nicht geraten, sondern abgebrochen.
    if not gem.VORGABEN:
        log.error("Vorgaben nicht lesbar: %s", gem.DATEN_FEHLER)
        log.error("Das Plugin ist unvollstaendig installiert. bin/us_vorgaben.json fehlt.")
        sys.exit(1)

    # EIN DIENST JE INSTALLATION (Durchgang 02.10.2026, I3). Vor allem
    # anderen, auch vor der PID-Datei: ein zweiter Start darf die PID des
    # ersten nicht ueberschreiben (gemessen D4: danach fand "anhalten" den
    # ersten nicht mehr, und online=0 stand retained, waehrend er weiterlief).
    if not dienstsperre_nehmen():
        log.warning("Ein Messdienst dieser Installation laeuft bereits "
                    "(Sperre %s) - dieser zweite Start endet.", gem.DIENST_SPERRE)
        sys.exit(0)

    dienst = Dienst()

    def beenden(signum, rahmen):   # noqa: ARG001
        log.info("Signal %s empfangen - beende", signum)
        dienst.laeuft = False

    signal.signal(signal.SIGTERM, beenden)
    signal.signal(signal.SIGINT, beenden)

    pid_schreiben()
    try:
        dienst.start()
    except KeyboardInterrupt:
        pass
    finally:
        dienst.stop()
        pid_entfernen()
        log.info("Beendet")


if __name__ == "__main__":
    main()
