<?php
/**
 * Ultraschall Entfernung - Endpunkt fuer den Miniserver (seit 1.2.0)
 *
 * Diese Datei liegt im UNANGEMELDETEN Bereich, damit Loxone sie ohne
 * Zugangsdaten erreicht, und ist durch ein Token geschuetzt:
 *
 *     /plugins/<Ordner>/index.php?token=<TOKEN>&aktion=status
 *     -> ULTRA;OK=1;DISTANCE=123.4;LEVEL=42.1;LITER=2105;VALID=1;ONLINE=1;TS=…;ZAEHLER=418;ALTER=7
 *
 *     Ohne Zustandsdatei oder ohne je eine gueltige Messung (seit dem
 *     Durchgang 02.10.2026):
 *     -> HTTP 503  ULTRA;OK=0;GRUND=KEINE_ZUSTANDSDATEI
 *     -> HTTP 503  ULTRA;OK=0;GRUND=KEINE_GUELTIGE_MESSUNG
 *
 *     /plugins/<Ordner>/index.php?selftest=1&token=<TOKEN>
 *     -> SELFTEST;OK=1;TOKEN=OK
 *
 * WARUM ES DEN SELBSTTEST GIBT: ein Token muss sich pruefen lassen, ohne dass
 * etwas passiert. Ohne ihn gibt es nur zwei schlechte Moeglichkeiten - man
 * loest wirklich etwas aus, oder man erfaehrt nie, ob die Adresse im
 * Miniserver noch stimmt.
 *
 * DIESER ENDPUNKT LIEST NUR. Er schaltet nichts, er schreibt nichts, und er
 * legt nichts an: us_config_read(false). Wer sich nicht ausweisen kann, darf
 * auch nichts Harmloses hinterlassen - in diesem Haus hat ein einziger Aufruf
 * OHNE Token schon einmal eine Konfigurationsdatei samt frisch erzeugtem
 * Token zurueckgelassen.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen();
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

/* Die Bibliothek liegt NEBEN dieser Datei - installiert wie im Archiv.
 * Genau dafuer ist sie mit 1.2.0 aus htmlauth/ hierher gezogen: installiert
 * liegen die beiden Baeume getrennt, und ein '../htmlauth/us_lib.php' zeigt
 * dann auf html/plugins/htmlauth/, das es nicht gibt. Der Endpunkt endet in
 * diesem Fall mit HTTP 500 und LEEREM Rumpf, und in Loxone sieht das aus wie
 * "kein Wert" - die teuerste Fehlerklasse dieses Hauses. */
$us_lib = __DIR__ . '/us_lib.php';
if (!is_file($us_lib)) {
    // Die durchsuchten Pfade gehoeren ins Fehlerprotokoll des Webservers,
    // NICHT in die Antwort: an dieser Stelle hat sich der Aufrufer noch nicht
    // ausgewiesen.
    error_log('ultraschall: us_lib.php nicht gefunden, gesucht in ' . $us_lib);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "ULTRA;OK=0;ERR=BIBLIOTHEK_FEHLT\n";
    exit;
}
require_once $us_lib;

/**
 * Antwort abschicken und Schluss.
 *
 * Der Inhaltstyp ist text/plain: eine Befehlserkennung in Loxone liest
 * Zeichen, keine Auszeichnung.
 */
function us_ende($code, $zeile)
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $zeile . "\n";
    exit;
}

/* Parameter EINMAL zentral einsammeln.
 *
 * ?token[]=x macht aus dem Parameter ein Feld; ein trim() darauf ist unter
 * PHP 8 ein TypeError, und die Anfrage endet mit HTTP 500 und leerem Rumpf -
 * der Miniserver bekaeme statt einer Fehlermeldung gar nichts zu lesen.
 * Gelesen wird aus $_GET, nicht aus $_REQUEST: was dort steht, haengt von
 * request_order ab und schliesst ab Werk COOKIES ein. */
function us_par($name, $laenge = 64)
{
    if (!isset($_GET[$name]) || !is_string($_GET[$name])) {
        return '';
    }
    $w = trim($_GET[$name]);
    return (strlen($w) > $laenge) ? '' : $w;
}

$us_token_soll = '';
list($us_cfg, $us_alt, $us_lage) = us_config_read(false);
if (isset($us_cfg['aktionstoken'])) {
    $us_token_soll = (string) $us_cfg['aktionstoken'];
}
$us_token_ist = us_par('token');

/* DER ENDPUNKT IST ABSCHALTBAR (seit 1.2.18, E6; Muster Gruppen 9-16).
 *
 * Der Regelweg ist seit 1.2.18 das MQTT-Gateway; dieser Endpunkt bleibt fuer
 * bestehende Anlagen. Er antwortet nur mit endpunkt_ein=1 - geprueft VOR dem
 * Token und ohne die Zustandsdatei anzufassen: ein abgeschalteter Endpunkt soll
 * nicht erst das Token beurteilen, und der Schalter verraet nichts. Gilt fuer den
 * GANZEN Endpunkt, auch Selbsttest und json. Eine Konfiguration OHNE den
 * Schluessel (bis 1.2.17) liest us_config_read() als 1 (Lese-Regel), ohne Datei
 * gilt die Vorgabe 0. */
if (us_cfg($us_cfg, 'endpunkt_ein', '0') !== '1') {
    us_ende(403, ((us_par('selftest') === '1') ? 'SELFTEST' : 'ULTRA') . ';OK=0;ERR=ENDPUNKT_AUS');
}

/* Der Selbsttest steht VOR jeder Wirkung, aber HINTER derselben Tokenpruefung
 * wie alles andere - er darf keine Abkuerzung an der Sicherheit vorbei sein.
 *
 * Ein leeres Soll darf nicht auf ein leeres Ist passen: hash_equals('', '')
 * ist true, und dann stuende der Endpunkt genau auf der Anlage offen, auf der
 * nie jemand ein Token gesetzt hat. */
$us_selbsttest = (us_par('selftest') === '1');

if ($us_token_soll === '') {
    us_ende(403, ($us_selbsttest ? 'SELFTEST' : 'ULTRA')
                 . ';OK=0;ERR=KEIN_TOKEN_EINGERICHTET');
}
if ($us_token_ist === '' || !hash_equals($us_token_soll, $us_token_ist)) {
    us_ende(403, ($us_selbsttest ? 'SELFTEST' : 'ULTRA') . ';OK=0;ERR=TOKEN');
}
if ($us_selbsttest) {
    us_ende(200, 'SELFTEST;OK=1;TOKEN=OK');
}

/* Weissliste. Was nicht daraufsteht, wird abgewiesen und nicht geraten. */
$us_aktion = us_par('aktion', 16);
if ($us_aktion === '') {
    $us_aktion = 'status';
}
if (!in_array($us_aktion, array('status', 'json'), true)) {
    us_ende(400, 'ULTRA;OK=0;ERR=AKTION_UNBEKANNT');
}

/* Die Werte kommen aus der Zustandsdatei des Dienstes - dieser Endpunkt misst
 * NICHT selbst. Zwei Prozesse am selben Sensor vertragen sich nicht: bei I2C
 * serialisiert der Kern zwar einzelne Uebertragungen, aber nicht die Folge aus
 * Schreiben, Warten und Lesen; heraus kaeme ein Wert, der zu keiner der beiden
 * Anfragen gehoert. Still und falsch. */
$us_st = us_status();
$us_alter = us_status_alter();

/* OHNE ZUSTANDSDATEI KEINE ZEILE MIT LEEREN FELDERN (Durchgang 02.10.2026,
 * M5). Bis 1.2.10 kam vor der ersten Messung HTTP 200 mit
 * "DISTANCE=;LEVEL=;LITER=" - Loxone liest ein leeres Feld als 0, also
 * "Behaelter leer" (gemessen, MQTT-Pruefer M4/M5). Regeln/07, Abschnitt 6:
 * gibt es noch gar keine Daten, antwortet der Endpunkt mit 503 und nennt
 * den Grund; Loxone behaelt dann seine letzten Werte. */
if (!is_array($us_st)) {
    us_ende(503, 'ULTRA;OK=0;GRUND=KEINE_ZUSTANDSDATEI');
}

/* DER LETZTE GUELTIGE WERT MIT VALID=0 (Durchgang 02.10.2026, C1/M4).
 *
 * Faellt der Sensor aus, schreibt der Dienst seit diesem Durchgang in
 * JEDEM Takt eine ehrliche Zustandsdatei: entfernung=null und daneben den
 * letzten gueltigen Stand (*_letzte). Geliefert wird dieser mit VALID=0 -
 * wie ueber MQTT, wo der Altwert im virtuellen Eingang stehen bleibt. Bis
 * 1.2.10 kamen hier entweder leere Felder (Ausfall im Durchgang) oder der
 * Altwert mit VALID=1 (Sensor liess sich nicht oeffnen, die Datei blieb
 * stehen) - gemessen, Code-Pruefer C1, MQTT-Pruefer M4. Gab es nie einen
 * gueltigen Wert, gilt wie oben 503. */
$us_gueltig = isset($us_st['entfernung']) && is_numeric($us_st['entfernung']);
$us_zahl = function ($k) use ($us_st, $us_gueltig) {
    $w = $us_gueltig ? (isset($us_st[$k]) ? $us_st[$k] : null)
                     : (isset($us_st[$k . '_letzte']) ? $us_st[$k . '_letzte'] : null);
    return is_numeric($w) ? $w : null;
};
if ($us_zahl('entfernung') === null) {
    us_ende(503, 'ULTRA;OK=0;GRUND=KEINE_GUELTIGE_MESSUNG');
}

/* Das Alter wird zur LESEZEIT gerechnet, nicht beim Schreiben eingefroren -
 * sonst kann ein toter Dienst nicht von einer frischen Messung unterschieden
 * werden. ONLINE beantwortet die Frage, die der Anwender stellt ("ist dieser
 * Wert aktuell?").
 *
 * DIE GRENZE IST 3 x (TAKT + MESSDAUER) (Durchgang 02.10.2026, C5,
 * Entscheidung Nr. 4) - us_ok_grenze(). Bis 1.2.10 max(180, 3 x Takt): bei
 * Takt 5 s blieb ein Ausfall zweieinhalb Minuten lang OK=1. Und ein
 * Zeitstempel, der mehr als 5 s in der Zukunft liegt (Uhr nach dem Schreiben
 * zurueckgesprungen), ist kein frischer Wert: OK=0. ALTER bleibt daneben,
 * wie es war. */
$us_grenze = us_ok_grenze($us_cfg);
$us_roh_alter = us_status_alter_roh();
$us_frisch = ($us_roh_alter !== null && $us_roh_alter >= -5 && $us_alter >= 0
              && $us_alter <= $us_grenze);

$us_werte = array(
    'distance' => $us_zahl('entfernung'),
    // -1 STATT LEER (seit 1.2.18, F-E5): ein gueltiger Abstand ohne Kalibrierung bzw.
    // ohne Gesamtvolumen ergab bis 1.2.17 ein leeres Feld - Loxone liest es als 0,
    // also "Behaelter leer" (dieselbe Begruendung wie M5 oben). -1 = keine Aussage.
    'level'    => $us_zahl('prozent') !== null ? $us_zahl('prozent') : -1,
    'liter'    => $us_zahl('liter') !== null ? $us_zahl('liter') : -1,
    'valid'    => $us_gueltig ? 1 : 0,
    'online'   => $us_frisch ? 1 : 0,
    'ts'       => ($us_st && isset($us_st['zeit'])) ? (int) $us_st['zeit'] : 0,
    // -1 heisst "noch nie gelaufen". 0 waere ein gueltiger Stand des
    // umlaufenden Zaehlers und damit nicht zu unterscheiden.
    'zaehler'  => ($us_st && isset($us_st['zaehler'])) ? (int) $us_st['zaehler'] : -1,
);

if ($us_aktion === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $us_js = json_encode(array(
        'ok'      => $us_frisch ? 1 : 0,
        'alter'   => $us_alter,
        'grenze'  => $us_grenze,
        'werte'   => $us_werte,
        'fehler'  => ($us_st && isset($us_st['fehler'])) ? $us_st['fehler'] : '',
        'sensor'  => ($us_st && isset($us_st['sensor'])) ? $us_st['sensor'] : '',
        'version' => ($us_st && isset($us_st['version'])) ? $us_st['version'] : '',
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // Erst kodieren, dann den Rueckgabewert ansehen, dann schreiben: bei
    // ungueltigem UTF-8 liefert json_encode false, und daraus wuerde sonst
    // eine leere Antwort mit HTTP 200.
    if ($us_js === false) {
        us_ende(500, 'ULTRA;OK=0;ERR=JSON');
    }
    echo $us_js . "\n";
    exit;
}

/* Die Statuszeile - zusammengesetzt in us_zeile_voll(), also an derselben
 * Stelle wie das Beispiel, das die Oberflaeche zum Abschreiben anzeigt. Bis
 * 1.2.1 stand die Zusammensetzung hier, das Beispiel dort, und die beiden
 * unterschieden sich um OK und ALTER. */
us_ende(200, us_zeile_voll($us_werte, $us_frisch, $us_alter));
