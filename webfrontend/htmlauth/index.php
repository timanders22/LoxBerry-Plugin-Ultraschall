<?php
/**
 * Ultraschall Entfernung - Admin-Oberflaeche
 * Reiter: Einstellungen | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Loest die alte Perl-CGI-Oberflaeche ab (webfrontend/cgi/index.cgi mit
 * HTML::Template und je einer Sprachdatei fuer Deutsch und Englisch).
 *
 * KEINE FASSUNGSNUMMER IN DIESEM KOPF. Hier stand bis 1.2.1 "(v1.0.0)",
 * und die Reiterzeile nannte vier statt fuenf Reitern - der MQTT-Reiter
 * kam mit 1.1.12 dazu. Eine Nummer in einem Dateikopf ist eine weitere
 * Stelle, die jemand mitpflegen muss; sie steht in plugin.cfg, und dort
 * setzt sie Werkzeuge/fassung_setzen.py.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1,
    'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

/* Die Bibliothek liegt seit 1.2.0 in webfrontend/html/ - neben dem
 * Endpunkt, der sie braucht. Installiert liegen die beiden Baeume GETRENNT:
 *
 *     <home>/webfrontend/htmlauth/plugins/<ordner>/index.php
 *     <home>/webfrontend/html/plugins/<ordner>/us_lib.php
 *
 * Ein '../html/us_lib.php' von hier aus trifft deshalb nur im entpackten
 * Archiv; installiert zeigt es auf htmlauth/plugins/html/, das es nicht gibt,
 * und die Seite endet mit einem fatalen Fehler. Diese Klasse hat in diesem
 * Haus schon fuenf Linien erwischt. Die Kandidatenliste deckt beide Lagen ab
 * und kommt ohne LBPHTMLDIR aus - das gibt es erst, NACHDEM
 * loxberry_system.php geladen ist, und das ist hier noch nicht der Fall. */
$us_lib_gefunden = false;
foreach (array(
    dirname(dirname(__DIR__)) . '/html/plugins/' . basename(__DIR__) . '/us_lib.php',
    dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/us_lib.php',
    dirname(__DIR__) . '/html/us_lib.php',
) as $us_kandidat) {
    if (is_file($us_kandidat)) {
        require_once $us_kandidat;
        $us_lib_gefunden = true;
        break;
    }
}
if (!$us_lib_gefunden) {
    echo '<p><b>Fehler:</b> us_lib.php nicht gefunden. Das Plugin ist '
       . 'unvollstaendig installiert.</p>';
    exit;
}

$us_p = us_paths();
if ($us_p['home']) {
    $us_sdk = $us_p['home'] . '/libs/phplib/loxberry_system.php';
    if (file_exists($us_sdk)) {
        require_once $us_sdk;
        require_once $us_p['home'] . '/libs/phplib/loxberry_web.php';
    }
}

$us_saved = false;
$us_error = '';
$us_hinweis = '';
$us_warnung = '';

/* ============ PRG: jeder POST endet mit 303 (Durchgang 02.10.2026, O1) ============
 *
 * Bis 1.2.10 wurde nach jedem POST die Seite gerendert. F5 ("Formular
 * erneut senden") speicherte noch einmal, startete den Dienst noch einmal
 * neu, hielt ihn noch einmal an und meldete nach "Neues Token" einen
 * fremden Absender (gemessen, Oberflaechen-Pruefer 1). Jetzt reist das
 * Ergebnis als Einmalmeldung (us_flash_* in us_lib.php), und der Browser
 * holt die Seite mit GET. Downloads (Vorlage, Sicherung) liefern weiter
 * unmittelbar ihre Datei. */
function us_prg($tab, $daten)
{
    $daten['tab'] = $tab;
    us_flash_schreiben($daten);
    header('Location: index.php?tab=' . rawurlencode(substr((string) $tab, 4)), true, 303);
    exit;
}

/* ============ X-2: die eingetippten Werte kommen zurueck (O4) ============
 *
 * Nach einer Beanstandung zeigte das Formular bis 1.2.10 den gespeicherten
 * oder zurechtgebogenen Wert - die Eingabe war weg, und welches Feld
 * beanstandet war, war nicht zu erkennen (gemessen, Oberflaechen-Pruefer 4).
 * Mit der Einmalmeldung reisen die Eingaben des EINEN beanstandeten
 * Formulars; der GET fuellt die Felder daraus und markiert die falschen
 * (Regeln/04, "Nach einer Beanstandung"). Nie das Aktionstoken. */
$us_eing = array('formular' => '', 'werte' => array(), 'falsch' => array());

function us_eingabe($feld, $gespeichert)
{
    $e = $GLOBALS['us_eing'];
    return (isset($e['werte'][$feld]) && is_string($e['werte'][$feld]))
        ? $e['werte'][$feld] : (string) $gespeichert;
}

function us_haken_an($feld, $an)
{
    $e = $GLOBALS['us_eing'];
    if (isset($e['werte'][$feld]) && is_string($e['werte'][$feld])) {
        $an = ($e['werte'][$feld] === '1');
    }
    return $an ? ' checked' : '';
}

function us_mark($feld)
{
    return in_array((string) $feld, $GLOBALS['us_eing']['falsch'], true)
        ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

/** Zahl in der Schreibweise der Sprache (O10) - "55,5" bzw. "55.5". */
function us_zahl($w, $tausend = false)
{
    $de = (us_sprache() === 'de');
    return number_format((float) $w, 1, $de ? ',' : '.', $tausend ? ($de ? '.' : ',') : '');
}

/* Die Konfiguration wird beim Aufruf der OBERFLAECHE vervollstaendigt - und
 * nur hier. Der Endpunkt im unangemeldeten Bereich ruft us_config_read(false)
 * und legt nichts an; wer sich nicht ausweisen kann, hinterlaesst auch nichts
 * Harmloses. Beim ersten Mal entsteht dabei das Aktionstoken. */
list($us_cfg, $us_altformat, $us_lage) = us_config_read(true);

/* ============ WACHPOSTEN gegen fremde Absender ============
 *
 * htmlauth schuetzt gegen den unangemeldeten Aufruf - NICHT dagegen, dass der
 * Browser eines angemeldeten Bedieners ein Formular abschickt, das auf einer
 * fremden Seite steht. Der Browser schickt die hinterlegten Zugangsdaten bei
 * einer Anfrage von aussen mit. Ausloesbar waeren sonst: Dienst anhalten,
 * Dienst neu starten, einen Kalibrierpunkt schreiben, eine untergeschobene
 * Sicherung einspielen und das Aktionstoken neu wuerfeln - Letzteres macht
 * JEDE Adresse im Miniserver ungueltig.
 *
 * Geprueft wird an EINER Stelle vor allen Handlern, und bei Fehlschlag wird
 * $_POST bis auf den Reiter GELEERT. Das ist mit Absicht gruendlicher als
 * eine Abfrage vor jedem Handler: der naechste Handler, den jemand ergaenzt,
 * ist damit von selbst mitgeschuetzt. Ein Schutz, den man beim Erweitern
 * vergessen kann, ist keiner.
 *
 * Fail closed: ohne hinterlegtes Aktionstoken gibt es nichts zu vergleichen,
 * und hash_equals('', '') waere wahr. */
$us_ist_post = ($_SERVER['REQUEST_METHOD'] === 'POST');
if ($us_ist_post) {
    $us_fmt_soll = us_formtoken($us_cfg);
    $us_fmt_ist = (isset($_POST['formtoken']) && is_string($_POST['formtoken']))
        ? $_POST['formtoken'] : '';
    /* GENAU EINE AUSNAHME, und sie ist der Weg aus der Sackgasse
     * (seit 1.2.2).
     *
     * Das Merkmal wird aus dem Aktionstoken abgeleitet. Ist keines gesetzt,
     * gibt es keines - und dann weist der Wachposten jeden POST ab,
     * einschliesslich desjenigen, der ein neues Token erzeugen wuerde. Bis
     * 1.2.1 war der Knopf dafuer obendrein ausgeblendet. Ein Zustand, den
     * die Oberflaeche selbst vorsieht ("wurde es bewusst geleert, waechst
     * es nicht nach"), liess sich damit nur noch von Hand in der
     * Konfigurationsdatei verlassen.
     *
     * Zugelassen wird deshalb ohne Merkmal genau "token_neu", und zwar NUR
     * solange gar kein Token hinterlegt ist. Was ein fremdes Formular damit
     * ausloesen koennte, ist die Entstehung eines Tokens, das es nicht
     * kennt - es macht keine Adresse ungueltig (es gibt keine), es
     * verstellt nichts und es gibt nichts preis. Alles andere bleibt
     * abgewiesen. */
    $us_ohne_token_erlaubt = ($us_fmt_soll === '' && isset($_POST['token_neu'])
                              && count($_POST) <= 3);
    /* U6 (seit 1.2.18): im Ausnahmezweig zaehlte nur die ANZAHL der Felder, nicht
     * welche. "token_neu=1&kalibrieren=voll" oder "&test=stop" liefen durch die
     * Handler davor (Pruefbericht, Probe u6). Jetzt bleibt nur, was der Weg aus der
     * Sackgasse braucht. */
    if ($us_ohne_token_erlaubt) {
        $_POST = array_intersect_key($_POST, array('token_neu' => 1, 'activetab' => 1));
    }
    /* Seit 1.2.18 legt us_config_read(true) oben ein leeres Token selbst an; diese
     * Ausnahme greift damit nur noch, wenn die Konfigurationsdatei nicht schreibbar
     * ist - dann ist "Neues Token erzeugen" der einzige Weg, und er bleibt auf genau
     * diesen Knopf beschraenkt (U6). */
    if (!$us_ohne_token_erlaubt
        && ($us_fmt_soll === '' || !hash_equals($us_fmt_soll, $us_fmt_ist))) {
        $us_behalten = (isset($_POST['activetab']) && is_string($_POST['activetab']))
            ? $_POST['activetab'] : null;
        $_POST = array();
        if ($us_behalten !== null) {
            $_POST['activetab'] = $us_behalten;
        }
        $us_ist_post = false;
        // Ein Formular, das wortlos nichts tut, schickt den Anwender auf die
        // Suche nach einem Fehler, den es nicht gibt. Seit dem Durchgang
        // 02.10.2026 auch hier 303 (O1); der Reiter bleibt Einstellungen -
        // ein fremdes Formular schaltet nicht einmal den Reiter um.
        us_prg('tab-settings', array('fehler' => us_t('FEHLER.FORMULAR_FREMD')));
    }
}

/* Die Reiterwahl steht NACH dem Wachposten. Sonst uebernimmt sie das
 * activetab eines abgewiesenen POST, und ein fremdes Formular koennte
 * wenigstens noch den Reiter umschalten. */
$us_wunsch = (isset($_POST['activetab']) && is_string($_POST['activetab']))
    ? $_POST['activetab']
    : ((isset($_GET['tab']) && is_string($_GET['tab']))
        ? 'tab-' . $_GET['tab'] : '');
/* Die Positivliste steht AUSGESCHRIEBEN da, nicht gerechnet.
 *
 * hausstandard_pruefen.py sucht sie als Literal; eine mit implode()
 * zusammengesetzte Fassung steht im Quelltext in keiner der beiden Formen,
 * die es kennt, und die Spalte meldet dann "nicht gemessen". Ein Strich ist
 * ausdruecklich kein Haken.
 *
 * Dass die drei Stellen - diese Liste, die Leiste weiter unten und die id der
 * Flaechen - trotzdem nicht auseinanderlaufen koennen, misst der Reiter Test
 * nach. Ausgeschrieben UND nachgemessen, nicht ausgeschrieben und gehofft.
 *
 * Fehlt ein Name hier, ist der Reiter sichtbar und anklickbar - aber nach
 * jedem Absenden eines Formulars springt die Seite auf Einstellungen zurueck. */
$us_reiter_liste = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');
$us_tab = in_array($us_wunsch, $us_reiter_liste, true) ? $us_wunsch : $us_reiter_liste[0];

$us_sb = require __DIR__ . '/schaubild_linie.php';
$us_sb_felder = us_fmt($us_cfg) . '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { schaubild_abruf($us_sb, $us_sb_felder); }
if ($us_ist_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($us_sb_ok, $us_sb_satz) = schaubild_absenden($us_sb, $_POST);
    us_prg('tab-schaubild', $us_sb_ok ? array('gespeichert' => 1, 'hinweis' => us_e($us_sb_satz)) : array('fehler' => us_e($us_sb_satz)));
}

/* Die Einmalmeldung wird NUR beim GET gelesen und dabei geloescht (O1). */
if (!$us_ist_post && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $us_flash = us_flash_lesen();
    if (is_array($us_flash)) {
        $us_saved = !empty($us_flash['gespeichert']);
        foreach (array('fehler' => 'us_error', 'hinweis' => 'us_hinweis', 'warnung' => 'us_warnung',
                       'test_titel' => 'us_test_titel_f', 'test_text' => 'us_test_text_f') as $us_k => $us_v) {
            $$us_v = (isset($us_flash[$us_k]) && is_string($us_flash[$us_k])) ? $us_flash[$us_k] : '';
        }
        if (isset($us_flash['eingaben']) && is_array($us_flash['eingaben'])) {
            $us_e_f = isset($us_flash['eingaben']['formular']) && is_string($us_flash['eingaben']['formular'])
                ? $us_flash['eingaben']['formular'] : '';
            $us_e_satz = us_formularfelder($us_e_f);
            if ($us_e_satz !== null) {
                $us_e_erlaubt = array_merge($us_e_satz['haken'], $us_e_satz['werte']);
                $us_eing['formular'] = $us_e_f;
                foreach ((isset($us_flash['eingaben']['werte']) && is_array($us_flash['eingaben']['werte']))
                         ? $us_flash['eingaben']['werte'] : array() as $us_k => $us_v) {
                    if (is_string($us_k) && in_array($us_k, $us_e_erlaubt, true) && is_string($us_v)) {
                        $us_eing['werte'][$us_k] = $us_v;
                    }
                }
                foreach ((isset($us_flash['eingaben']['falsch']) && is_array($us_flash['eingaben']['falsch']))
                         ? $us_flash['eingaben']['falsch'] : array() as $us_v) {
                    if (is_string($us_v)) {
                        $us_eing['falsch'][] = $us_v;
                    }
                }
            }
        }
    }
}

/* ============ Loxone-Vorlage herunterladen ============ */
if ($us_ist_post && isset($_POST['download']) && is_string($_POST['download'])) {
    $art = (string) $_POST['download'];
    /* Weissliste (seit 1.2.2). Bis 1.2.1 lief JEDER unbekannte Wert in den
     * else-Zweig und bekam die MQTT-Vorlage - eine Antwort auf eine Frage,
     * die niemand gestellt hat. Was nicht ins Muster passt, wird abgewiesen
     * und gemeldet, nicht zurechtgebogen. */
    if ($art === 'mqtt_in') {
        // Seit 1.2.18 entfallen (E1) - die Namenstabelle steht im Reiter Einbindung.
        us_prg('tab-loxone', array('fehler' => us_t('FEHLER.VORLAGE_ENTFALLEN')));
    } elseif (!in_array($art, array('udp_in'), true)) {
        us_prg('tab-loxone', array('fehler' => us_t('FEHLER.VORLAGE_UNBEKANNT')));
    } elseif ($art === 'udp_in' && trim(us_roh($us_cfg, 'udp_port')) === '') {
        us_prg('tab-loxone', array('fehler' => us_t('FEHLER.UDP_VORLAGE_PORT')));
    } else {
        list($name, $inhalt) = us_vorlage($us_cfg, $art);
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        // Dateiname in Anfuehrungszeichen, wie es RFC 6266 vorsieht. Die
        // Namen sind hier fest vergeben und enthalten kein Leerzeichen - der
        // naechste Name muss es aber nicht auch nicht enthalten.
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($inhalt));
        echo $inhalt;
        exit;
    }
}

/* ============ Test-Aktionen ============ */
$us_test_titel = isset($us_test_titel_f) ? $us_test_titel_f : '';
$us_test_text = isset($us_test_text_f) ? $us_test_text_f : '';
if ($us_ist_post && isset($_POST['test'])) {
    require_once __DIR__ . '/us_test.php';
    list($us_t1, $us_t2) = us_test_ausfuehren(is_string($_POST['test']) ? $_POST['test'] : '');
    us_prg('tab-test', array('test_titel' => $us_t1, 'test_text' => $us_t2));
}

/* ============ Kalibrierpunkt uebernehmen ============ */
if ($us_ist_post && isset($_POST['kalibrieren'])) {
    require_once __DIR__ . '/us_test.php';
    $mess = us_einmal_messen();
    $us_fl = array();
    if (!isset($mess['entfernung']) || $mess['entfernung'] === null) {
        $us_fl['fehler'] = us_t('FEHLER.MESSUNG_UNBRAUCHBAR')
            . (!empty($mess['fehler']) ? ': ' . us_e($mess['fehler']) : '.');
    } else {
        $feld = $_POST['kalibrieren'] === 'voll' ? 'voll_cm' : 'leer_cm';
        /* DURCH DIESELBE PRUEFUNG WIE DAS FORMULAR (seit 1.2.2) - und
         * GESPEICHERT WIRD NUR EIN GUELTIGES ERGEBNIS (Durchgang 02.10.2026,
         * O2). Bis 1.2.10 wurde der Messwert trotz Beanstandung geschrieben:
         * "Gespeichert. Gemessen: 10 cm" stand neben "leer muss groesser
         * sein als voll", und der Fuellstand fiel aus (gemessen,
         * Oberflaechen-Pruefer 5). */
        $us_roh_kal = $us_cfg;
        $us_roh_kal[$feld] = (string) $mess['entfernung'];
        list($us_neu_kal, $us_maengel_kal) = us_pruefen($us_roh_kal);
        if ($us_maengel_kal) {
            $us_fl['fehler'] = sprintf(us_t('FEHLER.KALIBRIER_NICHT'), us_e($mess['entfernung']),
                $feld === 'voll_cm' ? us_t('TEXT.VOLL_Q') : us_t('TEXT.LEER_Q'))
                . ' ' . implode(' ', $us_maengel_kal);
        } elseif (us_config_write($us_neu_kal)) {
            $us_fl['gespeichert'] = 1;
            $us_fl['hinweis'] = sprintf(us_t('MELD.GEMESSEN'), us_e($mess['entfernung']),
                $feld === 'voll_cm' ? us_t('TEXT.VOLL_Q') : us_t('TEXT.LEER_Q'));
            /* UND WOHER DER WERT KAM: laeuft der Dienst, ist es der letzte
             * Stand aus der Zustandsdatei, nicht eine neue Messung. */
            if (isset($mess['alter']) && (int) $mess['alter'] > 0) {
                $us_fl['hinweis'] .= ' ' . sprintf(us_t('MELD.GEMESSEN_ALT'), (int) $mess['alter']);
            }
        } else {
            $us_fl['fehler'] = sprintf(us_t('FEHLER.CONFIG_SCHREIBEN'), us_e($us_p['config']));
        }
    }
    us_prg('tab-settings', $us_fl);
}



/* ============ Speichern ============
 *
 * JEDES Formular nennt sich selbst, und jeder Zweig fasst NUR seine eigenen
 * Schluessel an. Ohne das setzt ein Speichern der Einstellungen die
 * MQTT-Werte mit - ein nicht angehakter Haken steht ueberhaupt nicht im POST,
 * und aus "MQTT ein" wuerde beim Speichern der Einstellungen still "aus".
 * Genau diese Bauart hat in diesem Haus schon Konfigurationen geleert.
 *
 * Fehlt die Angabe oder ist sie unbekannt, wird ABGEWIESEN statt geraten. */
function us_formularfelder($name)
{
    $f = array(
        'einstellungen' => array(
            'haken' => array('enabled', 'udp'),
            'werte' => array('sensor', 'i2c_bus', 'i2c_adresse', 'gpio_trigger',
                             'gpio_echo', 'messungen', 'messabstand', 'min_cm',
                             'max_cm', 'offset_cm', 'leer_cm', 'voll_cm',
                             'volumen_liter', 'intervall', 'aktualisierung',
                             'udp_miniserver', 'udp_port', 'behaelter_form', 'temperatur_c'),
        ),
        'mqtt' => array(
            'haken' => array('mqtt'),
            'werte' => array('themenpraefix'),
        ),
        // Seit 1.2.18 (E6): der Haken fuer den HTTP-Endpunkt im Reiter Einbindung.
        'endpunkt' => array(
            'haken' => array('endpunkt_ein'),
            'werte' => array(),
        ),
    );
    return isset($f[$name]) ? $f[$name] : null;
}

if ($us_ist_post && isset($_POST['save'])) {
    $us_form = (isset($_POST['formular']) && is_string($_POST['formular']))
        ? $_POST['formular'] : '';
    $us_feldsatz = us_formularfelder($us_form);
    if ($us_feldsatz === null) {
        us_prg('tab-settings', array('fehler' => us_t('FEHLER.FORMULAR_UNBEKANNT')));
    }
    $us_tabziel = ($us_form === 'mqtt') ? 'tab-mqtt' : (($us_form === 'endpunkt') ? 'tab-loxone' : 'tab-settings');
    // Grundlage ist der GESPEICHERTE Stand; darueber kommen ausschliesslich
    // die Felder DIESES Formulars.
    $us_roh = $us_cfg;
    $us_eingaben = array();
    foreach ($us_feldsatz['haken'] as $us_h) {
        $us_roh[$us_h] = isset($_POST[$us_h]) ? '1' : '0';
        $us_eingaben[$us_h] = $us_roh[$us_h];
    }
    foreach ($us_feldsatz['werte'] as $us_w) {
        if (isset($_POST[$us_w]) && is_string($_POST[$us_w])) {
            $us_roh[$us_w] = $_POST[$us_w];
            $us_eingaben[$us_w] = $_POST[$us_w];
        }
    }
    list($us_neuwerte, $us_maengel, $us_falsch) = us_pruefen($us_roh);

    /* BEI EINER BEANSTANDUNG WIRD NICHTS GESPEICHERT (Durchgang 02.10.2026,
     * O2, Entscheidung Nr. 16) - auch nicht die uebrigen, richtigen Felder.
     * Bis 1.2.10 stand hier "Beanstandungen melden, nicht das ganze Speichern
     * verhindern": "messungen=30, intervall=90" speicherte das Intervall,
     * setzte messungen auf den WERKSWERT und meldete oben "Gespeichert"
     * (gemessen, Oberflaechen-Pruefer 2). Die eingetippten Werte reisen
     * zurueck und das falsche Feld ist markiert (X-2). */
    if ($us_maengel) {
        us_prg($us_tabziel, array(
            'fehler'   => us_t('FEHLER.NICHTS_GESPEICHERT') . ' ' . implode(' ', $us_maengel),
            'eingaben' => array('formular' => $us_form, 'werte' => $us_eingaben,
                                'falsch' => $us_falsch)));
    }
    $us_praefix_alt = us_roh($us_cfg, 'themenpraefix');
    if (!us_config_write($us_neuwerte)) {
        us_prg($us_tabziel, array('fehler' => sprintf(us_t('FEHLER.CONFIG_SCHREIBEN'), us_e($us_p['config']))));
    }
    /* Ein frueheres Praefix wird vorgemerkt (M3): laeuft der Dienst nicht
     * oder ist MQTT aus, raeumt er es ab, sobald er verbunden ist; die
     * Deinstallation leert es spaetestens. */
    if ($us_praefix_alt !== '' && $us_praefix_alt !== $us_neuwerte['themenpraefix']) {
        us_praefix_vormerken($us_praefix_alt);
    }
    if ($us_form === 'endpunkt') {
        /* Der Endpunkt liest die Konfiguration bei jedem Aufruf - kein Dienstneustart.
         * Der Zwischenspeicher der Endpunkt-Probe wird geloescht, sonst zeigte der
         * Reiter Test bis zu 300 s den alten Stand. */
        @unlink(us_endpunkt_speicher());
        us_prg($us_tabziel, array('gespeichert' => 1, 'hinweis' => us_t(
            $us_neuwerte['endpunkt_ein'] === '1' ? 'MELD.ENDPUNKT_AN' : 'MELD.ENDPUNKT_AUS')));
    }
    /* V2 (seit 1.2.18): eine GEAENDERTE Temperatur bei gesetzter Kalibrierung - die
     * per Knopf aufgenommenen Werte stammen aus der alten Einstellung. Kein stilles
     * Umrechnen: ob leer/voll per Knopf oder von Hand entstanden, weiss das Plugin nicht. */
    $us_fl_extra = array();
    if ($us_form === 'einstellungen' && us_roh($us_cfg, 'temperatur_c') !== $us_neuwerte['temperatur_c']
        && trim($us_neuwerte['leer_cm']) !== '' && trim($us_neuwerte['voll_cm']) !== '') {
        $us_fl_extra['warnung'] = us_t('HINWEIS.TEMP_KALIBRIERUNG');
    }
    us_dienst('restart');
    us_prg($us_tabziel, array('gespeichert' => 1,
        'hinweis' => us_dienst_sperre() ?: (us_dienst_pid() ? us_t('MELD.DIENST_NEUSTART') : us_t('MELD.DIENST_LAEUFT_NICHT'))) + $us_fl_extra);
}

/* ============ Neues Aktionstoken ============
 *
 * Oranger Knopf mit Rueckfrage: er liest nicht, er macht JEDE Adresse
 * ungueltig, die im Miniserver steht. Der Warnhinweis steht DANEBEN, nicht
 * erst in der Antwort nach dem Klick. Seit dem Durchgang 02.10.2026 mit 303:
 * F5 wuerfelt nicht noch einmal und meldet keinen fremden Absender. */
if ($us_ist_post && isset($_POST['token_neu'])) {
    $us_cfg['aktionstoken'] = us_token_neu();
    if (us_config_write($us_cfg)) {
        us_prg('tab-loxone', array('gespeichert' => 1, 'hinweis' => us_t('TEXT.TOKEN_NEU_OK')));
    }
    us_prg('tab-loxone', array('fehler' => sprintf(us_t('FEHLER.CONFIG_SCHREIBEN'), us_e($us_p['config']))));
}

$us_praefix = us_cfg($us_cfg, 'themenpraefix', 'ultraschall');
$us_sensor  = us_cfg($us_cfg, 'sensor', 'srf02');
$us_pid     = us_dienst_pid();
$us_status  = us_status();
$us_alter   = us_status_alter();
$us_broker  = us_mqtt_broker();
$us_ms      = us_miniservers();
$us_log     = us_log_file();
$us_zeilen  = us_log_tail($us_log);
$us_hat_kalibrierung = trim(us_roh($us_cfg, 'leer_cm')) !== '' && trim(us_roh($us_cfg, 'voll_cm')) !== '';

/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - JEDER Schluessel aus
 * us_defaults(), nicht nur die abweichenden.
 *
 * (Hier stand bis 1.2.1 "alle 21 Schluessel". Es sind 22, seit das
 * Aktionstoken mit 1.2.0 dazugekommen ist. Eine Zahl, die eine Menge
 * beschreibt, wird beim Erweitern der Menge mitgefuehrt oder gar nicht
 * erst geschrieben - hier gar nicht.) Ein Schluessel, der in der
 * Sicherung fehlt, kaeme beim Zurueckspielen aus der Vorgabe, und das ist
 * genau dann falsch, wenn jemand ihn bewusst auf den Vorgabewert gesetzt
 * hat und die Vorgabe sich spaeter aendert.
 *
 * ZWEIERLEI STAND BIS 1.1.11 FALSCH. Beides ist am 26.08.2026 am
 * ausgelieferten Tag-Archiv und an einem echten Webserver gemessen worden:
 *
 *   1. Die Lesefunktion fuer EINEN Konfigurationswert wurde hier ohne ihre
 *      beiden Pflichtargumente gerufen. Unter 7.4.33 wie unter 8.4.24 endete
 *      das mit einem ArgumentCountError, Rueckgabewert 255. Der Anwender bekam
 *      keine Datei, sondern eine halb aufgebaute Seite mit einer PHP-Meldung.
 *   2. Der ganze Block stand HINTER LBWeb::lbheader(). Dort ist
 *      headers_sent() bereits JA - die drei header()-Aufrufe unten greifen
 *      dann nicht ("Cannot modify header information"), der Inhaltstyp bleibt
 *      text/html, und dem JSON steht der Seitenkopf voran. Auch mit
 *      berichtigtem Aufruf war das Ergebnis kein gueltiges JSON; erst beide
 *      Korrekturen zusammen ergaben eine Datei.
 *
 * Deshalb steht der Block jetzt VOR jeder Ausgabe. Wer ihn wieder nach unten
 * schiebt, nimmt Punkt 2 zurueck.
 *
 * DAS AKTIONSTOKEN GEHOERT IN DIE DATEI - und der Warntext sagt es.
 *
 * Hier stand bis 1.2.1 das Gegenteil: "dieses Plugin hat keines, weil es
 * keinen Endpunkt im unangemeldeten Bereich gibt - den Ordner
 * webfrontend/html/ gibt es nicht". Beides ist seit 1.2.0 falsch. Der
 * Endpunkt liegt in webfrontend/html/index.php, das Token steht in der
 * Konfiguration, und der Warntext elf Zeilen weiter unten
 * (TEXT.SICH_WARNUNG) sagt richtig, dass die Datei es traegt.
 *
 * Ohne das Token waere die zurueckgespielte Sicherung wertlos: alle
 * Felder stuenden richtig, und jede Adresse im Miniserver antwortete mit
 * 403. Wer den Kommentar befolgt haette, haette den Warntext entfernt. */
/* Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 1.2.33: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ($us_ist_post && isset($_POST['meld_test'])) {
    list($us_at, $us_ag) = us_meld_test();
    us_prg('tab-settings', $us_at ? array() : array('fehler' => us_e($us_ag)));
}
if ($us_ist_post && isset($_POST['ansage_test'])) {
    list($us_at, $us_ag) = us_ansage_test();
    us_prg('tab-settings', $us_at ? array() : array('fehler' => us_e(us_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $us_ag)));
}
if ($us_ist_post && isset($_POST['ansage_speichern'])) {
    list($us_ao, $us_af, $us_ah) = us_ansage_post($_POST);
    if ($us_af) { us_prg('tab-settings', array('fehler' => us_e(implode(' ', $us_af)))); }
    if (!$us_ao) { us_prg('tab-settings', array('fehler' => us_e(us_t('ANSAGEPLUGIN.M_FEHL')))); }
    us_prg('tab-settings', array('gespeichert' => 1, 'hinweis' => us_e(implode(' ', $us_ah))));
}
if ($us_ist_post && isset($_POST['us_sichern'])) {
    /* 1.2.27: Kopf (_hinweis, _plugin, _fassung, _stand), alle Einstellungen samt Aktionstoken und die
     * Sprachansagen ohne Sprechtoken baut das gemeinsame Sicherungsmodul (us_sicherung_daten() ->
     * sicherung_bauen()). Wuerde das eigene Zurueckspielen einen gespeicherten Wert abweisen, sagt es der Kopf
     * _warnung - mit den NAMEN, nie den Werten (bis 1.2.26 mit eigenem Text, O5). Geliefert wird trotzdem. */
    $us_js = sicherung_json(us_sicherung_daten());
    if ($us_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ultraschall_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $us_js;
        exit;
    }
    us_prg('tab-settings', array('fehler' => us_t('TEXT.SICH_SCHREIBFEHLER')));
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 1.2.27: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang(), Modul 1.1.0, Entscheidung des
 * Hausherrn 12.11.2026) - in jeder Linie gleich: zuerst der Haken zurueck_ok (ohne ihn wird nichts gelesen und
 * nichts geaendert), dann is_uploaded_file() (sonst liesse sich jede Datei des Servers unterschieben) und die
 * Groessengrenze des Moduls; erst danach wird die Datei gelesen. */
if ($us_ist_post && isset($_POST['us_zurueck'])) {
    $us_fl = array();
    list($us_roh, $us_ab) = sicherung_eingang(us_sicherung_beschreibung(), $_POST, $_FILES, 'us_sicherung');
    if ($us_ab !== null) {
        $us_sm = sicherung_meldungen(us_sicherung_beschreibung(), $us_ab);
        $us_fl['fehler'] = implode(' ', $us_sm['fehler']);
    } else {
        /* Das Modul (sicherung_zurueckspielen(), Beschreibung us_sicherung_beschreibung()) liest, prueft, verwirft
         * Unbekanntes mit Namen, laesst leere Werte den bisherigen stehen und aendert bei einer Beanstandung GAR
         * NICHTS (alle Beanstandungen, nicht nur die erste). Danach Zweitschrift und Dienst.
         * VOR dem Schreiben feststellen, ob der Dienst lief - danach ist es nicht mehr zu unterscheiden. */
        $us_lief_vorher = us_dienst_pid() > 0;
        $us_praefix_alt = us_roh($us_cfg, 'themenpraefix');
        $us_b = us_sicherung_beschreibung();
        $us_b['speichern'] = 'us_sicherung_speichern';
        $us_b['zweitschrift'] = function () { return array(us_paths()['config'], us_zweitschrift_pfad()); };
        /* Punkt 7 der Hausregel: den Dienst nachziehen UND sagen, was mit ihm geschehen ist. Ein bewusst
         * angehaltener Dienst bleibt angehalten (wie bis 1.2.26). */
        $us_b['nachziehen'] = function ($neu) use ($us_lief_vorher, $us_praefix_alt) {
            if ($us_praefix_alt !== '' && $us_praefix_alt !== (string) $neu['themenpraefix']) {
                us_praefix_vormerken($us_praefix_alt);
            }
            if (!$us_lief_vorher) {
                return array(us_t('TEXT.SICH_DIENST_AUS'));
            }
            us_dienst('restart');
            return array(us_dienst_sperre() ?: us_t(us_dienst_pid() ? 'TEXT.SICH_DIENST_NEU' : 'TEXT.SICH_DIENST_FEHL'));
        };
        // Eine Zeile im Protokoll des Plugins ("Oberflaeche: ..."): Zahlen und Namen, nie Werte.
        $us_b['log'] = 'us_ansage_zeile';
        $us_r = sicherung_zurueckspielen($us_b, $us_roh);
        $us_sm = sicherung_meldungen($us_b, $us_r);
        if ($us_r['ok'] && $us_r['gespeichert']) {
            $us_fl['gespeichert'] = 1;
            $us_fl['hinweis'] = implode(' ', $us_sm['hinweise']);
            if ($us_sm['fehler']) {
                $us_fl['warnung'] = implode(' ', $us_sm['fehler']);
            }
        } else {
            $us_fl['fehler'] = implode(' ', $us_sm['fehler']);
        }
    }
    us_prg('tab-settings', $us_fl);
}

// WICHTIG: LBWeb::lbheader() setzt SDK-Globale - deshalb ueberall us_-Praefix.
$us_frame = class_exists('LBWeb', false);
if ($us_frame) {
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel(us_t('TEXT.TITEL'), __DIR__), 'https://wiki.loxberry.de/plugins/ultraschall_ng/start', 'help.html');
}


?>
<style>
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap label { display: block; font-weight: 600; font-size: 0.88em; color: #555; margin: 10px 0 4px; }
.sm-wrap input[type=text], .sm-wrap input[type=number], .sm-wrap select {
  width: 100%; padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.95em; box-sizing: border-box; }
.sm-wrap input[type=checkbox] { width: 17px; height: 17px; margin: 0 6px 0 0; vertical-align: middle; }
.sm-check { font-weight: 400 !important; font-size: 0.95em !important; color: #333 !important; }
.sm-row { display: flex; gap: 12px; flex-wrap: wrap; }
.sm-row > div { flex: 1; min-width: 180px; }
.sm-btn { background: #6dac20; color: #fff !important; border: 0; border-radius: 6px; padding: 10px 22px; font-size: 1em; cursor: pointer; margin-top: 18px; font-weight: 600; }
.sm-wrap .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button { box-shadow: none !important; }
.sm-wrap a.sm-btn, .sm-wrap a.sm-btn:visited, .sm-wrap a.sm-btn:hover { color: #fff !important; text-decoration: none; }
.sm-alert { border-radius: 8px; padding: 10px 14px; margin: 12px 0; }
.sm-ok { background: #e8f5e9; border: 1px solid #a5d6a7; }
.sm-err { background: #ffebee; border: 1px solid #ef9a9a; }
.sm-info { background: #e3f2fd; border: 1px solid #90caf9; font-size: 0.9em; }
.sm-mono { font-family: ui-monospace, monospace; background: #f5f5f5; padding: 2px 6px; border-radius: 4px; }
.sm-small { font-size: 0.82em; color: #666; margin-top: 3px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0; padding: 9px 18px; cursor: pointer; font-size: 0.95em; color: #444 !important;
  text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-pane { display: none; padding-top: 4px; }
.sm-pane.sm-active { display: block; }
.sm-log { background: #1e1e1e; color: #d4d4d4; font-family: ui-monospace, monospace; font-size: 0.82em; padding: 12px; border-radius: 8px; max-height: 480px; overflow: auto; white-space: pre-wrap; }
.sm-step { margin: 10px 0; padding: 10px 14px; background: #fafafa; border-left: 4px solid #6dac20; border-radius: 0 8px 8px 0; }
.sm-tbl { border-collapse: collapse; margin: 8px 0; width: 100%; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; font-size: 0.9em; vertical-align: middle; }
.sm-tbl th { background: #f0f0f0; }
.sm-gross { font-size: 1.6em; font-weight: 700; color: #4f7d17; }
.sm-tank { height: 16px; background: #eceff1; border-radius: 4px; overflow: hidden; margin: 6px 0 2px; }
.sm-tank i { display: block; height: 100%; background: #6dac20; }

/* --- Einheitliches Kachel-Raster im Reiter <?php echo us_t('TEXT.TEST'); ?> (Hausstandard) --- */
.sm-h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-knopfreihe .sm-btn { flex: 0 0 auto; min-width: 250px; text-align: center;
    display: inline-flex; align-items: center; justify-content: center; line-height: 1.25; margin-top: 0; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-btn.sm-b-lesen   { background: #6dac20; }
.sm-btn.sm-b-technik { background: #546e7a; }
.sm-btn.sm-b-aktion  { background: #e0620d; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }

/* Nachgetragene Definitionen (CSS-Luecken-Durchgang 13.08.2026):
   benutzt, aber nie definiert - wortgleich aus der Hausstandard-Vorlage
   bzw. der Referenzimplementierung uebernommen. */
.sm-warn { background: #fdf3e3; border: 1px solid #e0620d; }
/* Benutzt vom Sicherungsblock, bis 1.1.11 nirgends definiert -
   hausstandard_pruefen.py meldete beide als "benutzt, aber nirgends
   definiert". Der Warnhinweis zur Sicherungsdatei stand dadurch als
   grauer Fliesstext da. Wortgleich aus VORLAGE_hausstandard.css.html. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
.sm-feld { margin: 10px 0; }
.sm-feld > label:first-child { display: block; font-weight: 600; margin-bottom: 4px; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
              padding: 8px 12px; margin: 8px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
              padding: 8px 12px; margin: 8px 0; font-size: 0.9em; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. Nachgezogen am
   05.09.2026 nach Regeln/04; Wortlaut aus VORLAGE_hausstandard.css.html.

   Am Geraet gemessen (LoxBerry 4.0.0.15, components.css): die Rahmen-CSS
   zeichnet seit der neuen Oberflaeche selbst einen Pfeil - Regel
   ".lb-content select". Darauf kann sich eine Plugin-Oberflaeche nicht
   verlassen: die Regel gibt es erst seit dieser Fassung, und die eigene
   Feldregel loescht sie, sobald sie die Kurzform "background:" benutzt.
   Dann steht ein Auswahlfeld da, das aussieht wie ein Textfeld.

   Die Raute im SVG wird als %23 geschrieben: eine rohe Raute beendet in
   einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* X-2: das beanstandete Feld (Durchgang 02.10.2026, O4; Wortlaut Raumklima 0.11.13). */
.sm-wrap .sm-beanstandet { border: 2px solid #c62828 !important; background: #fff5f5 !important; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 12 VOLL (1.2.15): Abschnitt, Schritte und Hinweise der Baustein-Liste (wie Kodi-NG 1.2.19). */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
/* 1.2.18: Kopierknopf der Namenstabelle und der zugeklappte Abschnitt "Bestehende Anlagen". */
.sm-wrap .sm-btn.sm-kopie { margin: 0 0 0 6px; padding: 2px 8px; font-size: 0.78em; font-weight: 400; }
.sm-alt { margin: 18px 0; padding: 8px 12px; border: 1px solid #ddd; border-radius: 8px; background: #fafafa; }
.sm-alt summary { cursor: pointer; color: #4f7d17; }

</style>
<div class="sm-wrap">

<?php if ($us_saved) { ?>
<div class="sm-alert sm-ok"><b><?php echo us_t('TEXT.GESPEICHERT'); ?></b> <?= $us_hinweis ?></div>
<?php } ?>
<?php if ($us_error !== '') { ?><div class="sm-alert sm-err"><b><?php echo us_t('TEXT.HINWEIS'); ?></b> <?= $us_error ?></div><?php } ?>
<?php if ($us_warnung !== '') { ?><div class="sm-alert sm-warn"><b><?php echo us_t('TEXT.HINWEIS'); ?></b> <?= $us_warnung ?></div><?php } ?>
<?php if ($us_lage['quelle'] !== 'ok') { ?>
<div class="sm-alert sm-err"><b><?php echo us_t('TEXT.HINWEIS'); ?></b> <?php echo us_t('TEXT.KEINE_DATENQUELLE'); ?></div>
<?php } ?>
<?php if (!empty($us_lage['ergaenzt'])) { ?>
<div class="sm-alert sm-info"><?php printf(us_t('TEXT.LAGE_ERGAENZT'), us_e(implode(', ', $us_lage['ergaenzt']))); ?></div>
<?php } ?>
<?php if (!empty($us_lage['token_angelegt'])) { ?>
<div class="sm-alert sm-info"><?php echo us_t('TEXT.TOKEN_ANGELEGT'); ?></div>
<?php } ?>
<?php if (!empty($us_lage['fremd'])) { ?>
<div class="sm-alert sm-info"><?php printf(us_t('TEXT.LAGE_FREMD'), us_e(implode(', ', $us_lage['fremd']))); ?></div>
<?php } ?>
<?php if ($us_altformat) { ?>
<div class="sm-alert sm-info"><?php echo us_t('TEXT.DIE_KONFIGURATION_STAMMT_NOCH_AUS_'); ?></div>
<?php } ?>

<?php /* Kopf (Entscheidung Nr. 43, seit 1.2.12): Statusuebersicht ueber den
   Reitern, immer sichtbar. Bis 1.2.11 standen dieselben Werte als Fliesstext
   in einem blauen Meldungskasten an dieser Stelle. Keine eigene Abfrage. */ ?>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?php echo us_t('KOPF.EIGENSCHAFT'); ?></th><th><?php echo us_t('KOPF.WERT'); ?></th></tr>
<tr><td><?php echo us_t('KOPF.DIENST'); ?></td>
    <td><b><?php echo us_t($us_pid ? 'KOPF.LAEUFT' : 'KOPF.LAEUFT_NICHT'); ?></b><?= $us_pid ? ' (PID ' . $us_pid . ')' : '' ?></td></tr>
<tr><td><?php echo us_t('KOPF.PLUGIN'); ?></td>
    <td><b><?php echo us_t(us_cfg($us_cfg, 'enabled', '0') === '1' ? 'KOPF.EIN' : 'KOPF.AUS'); ?></b></td></tr>
<tr><td><?php echo us_t('KOPF.SENSOR'); ?></td>
    <td><span class="sm-mono"><?= $us_sensor === 'hcsr04' ? 'HC-SR04' : 'SRF02' ?></span></td></tr>
<tr><td><?php echo us_t('KOPF.MESSWERT'); ?></td>
    <td><?php if (is_array($us_status) && isset($us_status['entfernung'])
         && $us_status['entfernung'] !== null) { ?>
<b><?= us_e(us_zahl($us_status['entfernung'])) ?><?php echo us_t('TEXT.CM'); ?></b>
<?php if (isset($us_status['prozent']) && $us_status['prozent'] !== null) { ?>
(<?= us_e(us_zahl($us_status['prozent'])) ?>&nbsp;%)
<?php } ?>
<?php } else { ?>&ndash;<?php } ?>
<?php if ($us_alter >= 0) { ?><?php echo us_t('TEXT.STAND_VOR'); ?> <?= $us_alter ?> s<?php } ?></td></tr>
<tr><td><?php echo us_t('TEXT.MQTT_2'); ?></td>
    <td><b><?php echo us_t(us_cfg($us_cfg, 'mqtt', '1') === '1' ? 'KOPF.MQTT_EIN' : 'KOPF.MQTT_AUS'); ?></b></td></tr>
</table>

<?php
/*
 * Die Reiter sind echte Verweise, keine <div>. Vorher stand hier
 * <div class="sm-tab" data-pane="..."> - und weil alle Flaechen bis zum Lauf
 * des JavaScripts auf display:none stehen, war die Seite ohne JavaScript
 * vollstaendig leer. Jetzt setzt der Server die Klasse sm-active an Reiter
 * UND Flaeche; das JavaScript spart nur noch den Seitenaufbau.
 */
?>
<!-- Die Reiterleiste steht AUSGESCHRIEBEN. Eine foreach-Schleife waere
     sauberer Code und macht hausstandard_pruefen.py blind - es findet die
     Reiter dann nicht und meldet die Spalte als nicht messbar.
     Gegengeprueft wird die Uebereinstimmung mit der Positivliste oben und
     mit den ids der Flaechen im Reiter Test. -->
<div class="sm-tabs">
<a class="sm-tab<?php echo $us_tab === 'tab-settings' ? ' sm-active' : ''; ?>" data-pane="tab-settings" href="index.php?tab=settings"><?php echo us_t('REITER.EINSTELLUNGEN'); ?></a>
<a class="sm-tab<?php echo $us_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" data-pane="tab-schaubild" href="index.php?tab=schaubild"><?php echo us_t('SCHAUBILD.REITER'); ?></a>
<a class="sm-tab<?php echo $us_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" data-pane="tab-mqtt" href="index.php?tab=mqtt"><?php echo us_t('REITER.MQTT'); ?></a>
<a class="sm-tab<?php echo $us_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" data-pane="tab-loxone" href="index.php?tab=loxone"><?php echo us_t('REITER.LOXONE'); ?></a>
<a class="sm-tab<?php echo $us_tab === 'tab-test' ? ' sm-active' : ''; ?>" data-pane="tab-test" href="index.php?tab=test"><?php echo us_t('REITER.TEST'); ?></a>
<a class="sm-tab<?php echo $us_tab === 'tab-log' ? ' sm-active' : ''; ?>" data-pane="tab-log" href="index.php?tab=log"><?php echo us_t('REITER.LOG'); ?></a>
</div>

<!-- ================= Reiter: <?php echo us_t('TEXT.EINSTELLUNGEN'); ?> ================= -->
<div class="sm-pane<?php echo $us_tab === 'tab-settings' ? ' sm-active' : ''; ?>" id="tab-settings">
<div class="sm-hinweis"><?php echo us_t('KOPF.WAS_IST_DAS'); ?></div>
<!-- EINE Legende je Reiter, oben (Durchgang 02.10.2026, O11; Regeln/04,
     Beschluss 01.08.2026). Bis 1.2.10 standen hier drei, je eine ueber
     einer Knopfreihe. -->
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo us_t('LEGENDE.LESEN_SICHERN'); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo us_t('LEGENDE.AKTION'); ?></span>
</div>

<?php if (is_array($us_status) && isset($us_status['entfernung'])
         && $us_status['entfernung'] !== null) { ?>
<h2><?php echo us_t('TEXT.AKTUELLER_MESSWERT'); ?></h2>
<div class="sm-gross"><?= us_e(us_zahl($us_status['entfernung'])) ?> cm</div>
<?php if (isset($us_status['prozent']) && $us_status['prozent'] !== null) { ?>
<div class="sm-tank"><i style="width: <?= (float) $us_status['prozent'] ?>%;"></i></div>
<div class="sm-small"><?php echo us_t('TEXT.FLLSTAND'); ?> <?= us_e(us_zahl($us_status['prozent'])) ?>&nbsp;%<?php
if (isset($us_status['liter']) && $us_status['liter'] !== null) {
    echo ' &middot; ' . sprintf(us_t('TEXT.RUND_LITER'),
        us_e(us_zahl($us_status['liter'], true)));
} ?> &middot; <?php echo us_t('TEXT.STAND_VOR_3'); ?> <?= $us_alter ?> <?php echo us_t('TEXT.SEKUNDEN'); ?></div>
<?php } else { ?>
<div class="sm-small"><?php echo us_t('TEXT.STAND_VOR_3'); ?> <?= $us_alter ?> <?php echo us_t('TEXT.SEKUNDEN_EIN_FLLSTAND_WIRD_ERST_BE'); ?></div>
<?php } ?>
<?php } ?>

<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-settings"><?php echo us_fmt($us_cfg); ?>
<!-- Jedes Formular nennt sich selbst. Der Speicher-Zweig fasst dann NUR
     die Schluessel DIESES Formulars an - sonst setzt ein Speichern der
     Einstellungen die MQTT-Werte mit, weil ein nicht angehakter Haken
     ueberhaupt nicht im POST steht. -->
<input data-role="none" type="hidden" name="formular" value="einstellungen">

<h2><?php echo us_t('TEXT.BETRIEB'); ?></h2>
<label class="sm-check"><input data-role="none" type="checkbox" name="enabled"<?= us_mark('enabled') ?> value="1"<?= us_haken_an('enabled', us_cfg($us_cfg, 'enabled', '0') === '1') ?>> <b><?php echo us_t('TEXT.PLUGIN_EINGESCHALTET'); ?></b></label>
<div class="sm-small"><?php echo us_t('TEXT.SOLANGE_DAS_NICHT_ANGEHAKT_IST_LUF'); ?></div>

<h2><?php echo us_t('TEXT.SENSOR_2'); ?></h2>
<label><?php echo us_t('TEXT.BAUART'); ?></label>
<select data-role="none" name="sensor"<?= us_mark('sensor') ?> id="sm-sensorwahl">
<?php foreach (us_sensoren() as $k => $bez) { ?>
<option value="<?= us_e($k) ?>"<?= us_eingabe('sensor', $us_sensor) === $k ? ' selected' : '' ?>><?= us_e($bez) ?></option>
<?php } ?>
</select>

<div id="sm-srf02" class="sm-row" style="margin-top:8px;">
<div>
<label><?php echo us_t('TEXT.I2C_BUS'); ?></label>
<input data-role="none" type="number" name="i2c_bus"<?= us_mark('i2c_bus') ?> min="0" max="20" value="<?= us_e(us_eingabe('i2c_bus', us_cfg($us_cfg, 'i2c_bus', '1'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.AUF_DEM_RASPBERRY_PI_FAST_IMMER'); ?> <span class="sm-mono">1</span>.</div>
</div>
<div>
<label><?php echo us_t('TEXT.I2C_ADRESSE'); ?></label>
<input data-role="none" type="text" name="i2c_adresse"<?= us_mark('i2c_adresse') ?> value="<?= us_e(us_eingabe('i2c_adresse', us_cfg($us_cfg, 'i2c_adresse', '0x70'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.AB_WERK'); ?> <span class="sm-mono">0x70</span><?php echo us_t('TEXT.WELCHE_ADRESSEN_BELEGT_SIND_ZEIGT_'); ?> <i><?php echo us_t('TEXT.SENSOR_PRFEN'); ?></i>.</div>
</div>
</div>

<div id="sm-hcsr04" class="sm-row" style="margin-top:8px;">
<div>
<label><?php echo us_t('TEXT.GPIO_TRIGGER'); ?></label>
<input data-role="none" type="number" name="gpio_trigger"<?= us_mark('gpio_trigger') ?> min="0" max="27" value="<?= us_e(us_eingabe('gpio_trigger', us_cfg($us_cfg, 'gpio_trigger', '23'))) ?>">
</div>
<div>
<label><?php echo us_t('TEXT.GPIO_ECHO'); ?></label>
<input data-role="none" type="number" name="gpio_echo"<?= us_mark('gpio_echo') ?> min="0" max="27" value="<?= us_e(us_eingabe('gpio_echo', us_cfg($us_cfg, 'gpio_echo', '24'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.BCM_NUMMERN_NICHT_STECKERPLATZNUMM'); ?></div>
</div>
</div>
<div id="sm-hcsr04-warn" class="sm-alert sm-info" style="margin-top:6px;">
<b><?php echo us_t('TEXT.SPANNUNG_BEACHTEN'); ?></b> <?php echo us_t('TEXT.DER_HC_SR04_ARBEITET_MIT_5V_DER_EC'); ?>
</div>

<h2><?php echo us_t('TEXT.MESSUNG'); ?></h2>
<div class="sm-row">
<div>
<label><?php echo us_t('TEXT.WERTE_JE_DURCHGANG'); ?></label>
<input data-role="none" type="number" name="messungen"<?= us_mark('messungen') ?> min="1" max="25" value="<?= us_e(us_eingabe('messungen', us_cfg($us_cfg, 'messungen', '5'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.AUS_DIESEN_WERTEN_WIRD_DER'); ?> <b><?php echo us_t('TEXT.MEDIAN'); ?></b> <?php echo us_t('TEXT.GENOMMEN_NICHT_DER_MITTELWERT_EIN_'); ?></div>
</div>
<div>
<label><?php echo us_t('TEXT.ABSTAND_ZWISCHEN_DEN_WERTEN_S'); ?></label>
<input data-role="none" type="text" name="messabstand"<?= us_mark('messabstand') ?> value="<?= us_e(us_eingabe('messabstand', us_cfg($us_cfg, 'messabstand', '0.2'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.ZU_KURZ_GEWHLT_HRT_DER_SENSOR_NOCH'); ?></div>
</div>
</div>
<div class="sm-row">
<div>
<label><?php echo us_t('TEXT.KLEINSTER_PLAUSIBLER_WERT_CM'); ?></label>
<input data-role="none" type="text" name="min_cm"<?= us_mark('min_cm') ?> value="<?= us_e(us_eingabe('min_cm', us_cfg($us_cfg, 'min_cm', '3'))) ?>">
</div>
<div>
<label><?php echo us_t('TEXT.GRTER_PLAUSIBLER_WERT_CM'); ?></label>
<input data-role="none" type="text" name="max_cm"<?= us_mark('max_cm') ?> value="<?= us_e(us_eingabe('max_cm', us_cfg($us_cfg, 'max_cm', '400'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.WERTE_AUERHALB_DIESES_BEREICHS_WER'); ?></div>
</div>
<div>
<label><?php echo us_t('TEXT.KORREKTUR_CM'); ?></label>
<input data-role="none" type="text" name="offset_cm"<?= us_mark('offset_cm') ?> value="<?= us_e(us_eingabe('offset_cm', us_cfg($us_cfg, 'offset_cm', '0'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.WIRD_AUF_JEDEN_MESSWERT_ADDIERT_ET'); ?></div>
</div>
</div>

<h2><?php echo us_t('TEXT.FLLSTAND'); ?></h2>
<div class="sm-small" style="margin-bottom:6px;">
<?php echo us_t('TEXT.OPTIONAL_SIND_BEIDE_FELDER_GEFLLT_'); ?>
</div>
<div class="sm-row">
<div>
<label><?php echo us_t('TEXT.ABSTAND_BEI'); ?> <b><?php echo us_t('TEXT.LEER'); ?></b> (cm)</label>
<input data-role="none" type="text" name="leer_cm"<?= us_mark('leer_cm') ?> value="<?= us_e(us_eingabe('leer_cm', us_roh($us_cfg, 'leer_cm'))) ?>" placeholder="<?php echo us_e(us_t('TEXT.PLATZ_LEER')); ?>">
</div>
<div>
<label><?php echo us_t('TEXT.ABSTAND_BEI'); ?> <b><?php echo us_t('TEXT.VOLL'); ?></b> (cm)</label>
<input data-role="none" type="text" name="voll_cm"<?= us_mark('voll_cm') ?> value="<?= us_e(us_eingabe('voll_cm', us_roh($us_cfg, 'voll_cm'))) ?>" placeholder="<?php echo us_e(us_t('TEXT.PLATZ_LEER')); ?>">
</div>
<div>
<label><?php echo us_t('TEXT.GESAMTVOLUMEN_LITER'); ?></label>
<!-- Der Feldname wird AUSGESCHRIEBEN. Bis 1.1.11 wurde er zur Haelfte
     aus einem Sprachschluessel gebaut. Heute steht in beiden Dateien
     derselbe Wert, es ging also gut; wer uebersetzt und dort etwas anderes
     eintraegt, bekommt ein Feld unter anderem Namen - und das Gesamtvolumen
     waere bei jedem Speichern weg, ohne dass irgendwo etwas stuende. -->
<input data-role="none" type="text" name="volumen_liter"<?= us_mark('volumen_liter') ?> value="<?= us_e(us_eingabe('volumen_liter', us_roh($us_cfg, 'volumen_liter'))) ?>" placeholder="<?php echo us_e(us_t('TEXT.PLATZ_OPTIONAL')); ?>">
<div class="sm-small"><?php echo us_t('TEXT.NUR_BEI_SENKRECHTEN_WNDEN_VERLSSLI'); ?></div>
</div>
</div>
<!-- V1 Behaelterform und V2 feste Temperatur (seit 1.2.18) - beide ab Werk ohne Wirkung. -->
<div class="sm-row">
<div>
<label><?php echo us_t('EINST.BEHAELTER_FORM'); ?></label>
<select data-role="none" name="behaelter_form"<?= us_mark('behaelter_form') ?>>
<?php foreach (us_behaelterformen() as $k => $bez) { ?>
<option value="<?= us_e($k) ?>"<?= us_eingabe('behaelter_form', us_cfg($us_cfg, 'behaelter_form', 'linear')) === $k ? ' selected' : '' ?>><?= us_e($bez) ?></option>
<?php } ?>
</select>
<div class="sm-small"><?php echo us_t('EINST.FORM_HINWEIS'); ?></div>
</div>
<div>
<label><?php echo us_t('EINST.TEMPERATUR'); ?></label>
<input data-role="none" type="text" name="temperatur_c"<?= us_mark('temperatur_c') ?> value="<?= us_e(us_eingabe('temperatur_c', us_roh($us_cfg, 'temperatur_c'))) ?>" placeholder="<?php echo us_e(us_t('EINST.TEMP_PLATZ')); ?>">
<div class="sm-small"><?php echo us_t('EINST.TEMP_HINWEIS'); ?></div>
</div>
</div>

<h2><?php echo us_t('TEXT.ZEITEN'); ?></h2>
<div class="sm-row">
<div>
<label><?php echo us_t('TEXT.MESSEN_ALLE_SEKUNDEN'); ?></label>
<input data-role="none" type="number" name="intervall"<?= us_mark('intervall') ?> min="5" max="86400" value="<?= us_e(us_eingabe('intervall', us_cfg($us_cfg, 'intervall', '60'))) ?>">
</div>
<div>
<label><?php echo us_t('TEXT.ALLES_NEU_MELDEN_ALLE_SEKUNDEN'); ?></label>
<input data-role="none" type="number" name="aktualisierung"<?= us_mark('aktualisierung') ?> min="5" max="86400" value="<?= us_e(us_eingabe('aktualisierung', us_cfg($us_cfg, 'aktualisierung', '300'))) ?>">
<div class="sm-small"><?php echo us_t('TEXT.SONST_GEHT_NUR_HINAUS_WAS_SICH_GEN'); ?></div>
</div>
</div>

<h2><?php echo us_t('TEXT.WEG_ZUM_MINISERVER'); ?></h2>
<div class="sm-hinweis"><?php echo us_t('TEXT.MQTT_WOHNT_IM_REITER'); ?></div>
<label class="sm-check" style="margin-top:10px;"><input data-role="none" type="checkbox" name="udp"<?= us_mark('udp') ?> value="1"<?= us_haken_an('udp', us_cfg($us_cfg, 'udp', '0') === '1') ?>> <?php echo us_t('TEXT.ZUSTZLICH_PER_UDP_SENDEN'); ?></label>
<div class="sm-small"><?php echo us_t('TEXT.DER_WEG_DER_ORIGINALFASSUNG_DIE_EN'); ?></div>

<div class="sm-row" style="margin-top:12px;">
<div>
<label><?php echo us_t('TEXT.MINISERVER_FR_UDP'); ?></label>
<select data-role="none" name="udp_miniserver"<?= us_mark('udp_miniserver') ?>>
<?php if (!$us_ms) { ?>
<option value="1"><?php echo us_t('TEXT.MINISERVER_1'); ?></option>
<?php } foreach ($us_ms as $nr => $m) { ?>
<option value="<?= us_e($nr) ?>"<?= us_eingabe('udp_miniserver', us_cfg($us_cfg, 'udp_miniserver', '1')) === (string) $nr ? ' selected' : '' ?>><?= us_e($nr . ' - ' . $m['name'] . ' (' . $m['ip'] . ')') ?></option>
<?php } ?>
</select>
</div>
<div>
<label><?php echo us_t('TEXT.UDP_PORT'); ?></label>
<input data-role="none" type="text" name="udp_port"<?= us_mark('udp_port') ?> value="<?= us_e(us_eingabe('udp_port', us_roh($us_cfg, 'udp_port'))) ?>" placeholder="<?php echo us_t('TEXT.PLATZ_PORT'); ?>">
</div>
</div>

<!-- SPEICHERN IST ORANGE (berichtigt in 1.2.2).
     Hier stand class="sm-btn" ohne Farbklasse - und .sm-btn traegt denselben
     Gruenton wie sm-b-lesen. Der Knopf sah also aus wie "liest nur", waehrend
     er die Konfiguration schreibt und den Dienst neu startet. Im Reiter MQTT
     war derselbe Knopf seit jeher richtig orange. -->
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save" value="1"><?php echo us_t('TEXT.SPEICHERN'); ?></button>
<div class="sm-small"><?php echo us_t('TEXT.BEIM_SPEICHERN_WIRD_DER_DIENST_NEU'); ?></div>
</form>

<h2><?php echo us_t('TEXT.KALIBRIERPUNKT_MESSEN'); ?></h2>
<div class="sm-small" style="margin-bottom:4px;">
<?php echo us_t('TEXT.MISST_SOFORT_UND_TRGT_DAS_ERGEBNIS'); ?>
</div>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-settings"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="kalibrieren" value="leer"><?php echo us_t('TEXT.JETZT_MESSEN_LEER'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-settings"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="kalibrieren" value="voll"><?php echo us_t('TEXT.JETZT_MESSEN_VOLL'); ?></button></form>
</div>

<!-- Der Sicherungsblock stand bis 1.1.11 AUSSERHALB aller Reiter und
     erschien deshalb unter jedem, auch unter Logdateien und Test. Er
     gehoert in die Einstellungen - das versteckte activetab sagt das
     ohnehin. -->
<?= us_ansage_form_html('<input data-role="none" type="hidden" name="activetab" value="tab-settings">' . us_fmt($us_cfg)) ?>
<h2><?= us_t('TEXT.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= us_t('TEXT.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= us_t('TEXT.SICH_WARNUNG') ?></div>
<?php
/* "Sichern" warnt vorher, wenn der gespeicherte Stand Werte traegt, die das
 * Zurueckspielen abweisen wuerde (O5). Die Datei bekommt dann _warnung. Seit
 * 1.2.27 dieselbe Pruefung wie beim Zurueckspielen (us_rueckspiel_altwerte(),
 * Modul); nur Namen, nie Werte. */
$us_f_jetzt = us_rueckspiel_altwerte();
if ($us_f_jetzt) { ?>
<div class="sm-warnung"><?php printf(us_t('TEXT.SICH_NICHT_ZURUECK'), us_e(implode(', ', $us_f_jetzt))); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings"><?php echo us_fmt($us_cfg); ?>
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="us_sichern" value="1"><?= us_t('TEXT.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings"><?php echo us_fmt($us_cfg); ?>
    <input data-role="none" type="file" name="us_sicherung" accept=".json">
    <?= sicherung_haken_zeile(us_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="us_zurueck" value="1"><?= us_t('TEXT.K_ZURUECK') ?></button>
  </form>
</div>
</div>


<!-- ================= Reiter: MQTT =================
     MQTT wohnt VOLLSTAENDIG hier - Haken, Themenpraefix, Zustand des
     Gateways, das einzutragende Abo und die Tabelle der Themen. Mit EIGENEM
     Formular und EIGENEM Speicher-Handler: ein Sammel-Handler setzt Haken
     per isset() und wuerde beim Absenden des anderen Formulars die Werte
     dieses stillschweigend nullen. -->
<div class="sm-pane<?php echo $us_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" id="tab-schaubild">
<h2><?php echo us_t('SCHAUBILD.REITER'); ?></h2>
<?= schaubild_reiter_html($us_sb, $us_sb_felder) ?>
</div>

<div class="sm-pane<?php echo $us_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" id="tab-mqtt">
<div class="sm-legende"><span><i class="sm-punkt sm-b-aktion"></i> <?php echo us_t('LEGENDE.AKTION'); ?></span></div>

<h2><?php echo us_t('MQTT.H_WEG'); ?></h2>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt"><?php echo us_fmt($us_cfg); ?>
<input data-role="none" type="hidden" name="formular" value="mqtt">
<label class="sm-check"><input data-role="none" type="checkbox" name="mqtt"<?= us_mark('mqtt') ?> value="1"<?= us_haken_an('mqtt', us_cfg($us_cfg, 'mqtt', '1') === '1') ?>> <b>MQTT</b> <?php echo us_t('TEXT.EMPFOHLEN'); ?></label>
<div class="sm-small"><?php echo us_t('TEXT.WERTE_GEHEN_RETAINED_AN_DEN_BROKER'); ?></div>
<label style="margin-top:10px;"><?php echo us_t('TEXT.MQTT_THEMENPRFIX'); ?></label>
<input data-role="none" type="text" name="themenpraefix"<?= us_mark('themenpraefix') ?> value="<?= us_e(us_eingabe('themenpraefix', $us_praefix)) ?>">
<div class="sm-small"><?php echo us_t('MQTT.PRAEFIX_HINWEIS'); ?></div>
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save" value="1"><?php echo us_t('TEXT.SPEICHERN'); ?></button>
</form>

<h2><?php echo us_t('MQTT.H_ZUSTAND'); ?></h2>
<?php $us_gw = us_mqtt_gateway_info(); ?>
<?php if ($us_gw === null) { ?>
<div class="sm-warnung"><?php echo us_t('MQTT.KEIN_GATEWAY'); ?></div>
<?php } else { ?>
<?php if (!$us_gw['autostart']) { ?>
<div class="sm-warnung"><b>MQTT:</b> <?php echo us_t('TEXT.W_AUTOSTART'); ?></div>
<?php } ?>
<table class="sm-tbl">
<tr><td><?php echo us_t('MQTT.BROKER'); ?></td><td class="sm-mono"><?= $us_broker !== '' ? us_e($us_broker) : us_e(us_t('MQTT.NICHT_GEFUNDEN')) ?></td></tr>
<tr><td><?php echo us_t('MQTT.AUTOSTART'); ?></td><td><?= $us_gw['autostart'] ? us_e(us_t('PRUEF.JA')) : us_e(us_t('PRUEF.NEIN')) ?></td></tr>
<tr><td><?php echo us_t('MQTT.FASSUNG'); ?></td><td><?= $us_gw['fassung'] > 0 ? 'V' . (int) $us_gw['fassung'] : us_e(us_t('PRUEF.UNBEKANNT')) ?></td></tr>
<tr><td><?php echo us_t('TEXT.THEMENPRFIX'); ?></td><td class="sm-mono"><?= us_e($us_praefix) ?></td></tr>
</table>
<?php } ?>

<h2><?php echo us_t('MQTT.H_ABO'); ?></h2>
<div class="sm-step"><b><?php echo us_abo_text(); ?></b>
<div class="sm-mono" style="background:#f4f4f4;border:1px solid #ccc;padding:8px;margin-top:6px;"><?= us_e($us_praefix) ?>/#</div></div>

<h2><?php echo us_t('TEXT.WAS_VERFFENTLICHT_WIRD'); ?></h2>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:20%;"><?php echo us_t('TEXT.THEMA'); ?></th><th style="width:20%;"><?php echo us_t('LOX.N_NAME'); ?></th><th style="width:8%;"><?php echo us_t('TEXT.ART'); ?></th><th style="width:7%;"><?php echo us_t('MQTT.EINHEIT'); ?></th><th style="width:8%;"><?php echo us_t('LOX.N_FEHLWERT'); ?></th><th style="width:8%;"><?php echo us_t('TEXT.RETAINED'); ?></th><th><?php echo us_t('TEXT.BEDEUTUNG'); ?></th></tr>
<?php foreach (us_mqtt_namen($us_cfg) as $us_x) { ?>
<tr><td><span class="sm-mono"><?= us_e($us_x['thema']) ?></span></td>
    <td><span class="sm-mono"><?= us_e($us_x['name']) ?></span></td>
    <td><?= us_e($us_x['text'] ? 'text' : (us_felder()[$us_x['kurz']]['art'])) ?></td>
    <td><?= us_e($us_x['einheit']) ?></td>
    <td><?= $us_x['fehlwert'] === null ? '&ndash;' : '<span class="sm-mono">' . us_e($us_x['fehlwert']) . '</span>' ?></td>
    <td><?= $us_x['retain'] ? us_e(us_t('PRUEF.JA')) : us_e(us_t('PRUEF.NEIN')) ?></td>
    <td><?php echo us_thema_lang($us_x['kurz']); ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-small"><?php echo us_t('MQTT.RETAIN_ERKLAERT'); ?></div>
<div class="sm-hinweis"><?php echo us_t('MQTT.HERZSCHLAG'); ?></div>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-pane<?php echo $us_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" id="tab-loxone">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?php echo us_t('LEGENDE.TECHNIK_DATEI'); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo us_t('LEGENDE.AKTION'); ?></span>
</div>
<?php
/* SEIT 1.2.18 (Gruppe 17): Werte ueber das MQTT-Gateway in Virtuelle Eingaenge mit dem Namen, den das Gateway
 * vergibt (Namenstabelle, Entscheidung 2, E1). Die VirtualInHttp-Vorlage mit http://localhost ist entfallen (der
 * verbotene Kunstgriff, R2_078). Der HTTP-Endpunkt steht als "Bestehende Anlagen" zugeklappt darunter, mit dem
 * Haken endpunkt_ein (E6). Namen, Haken und Bausteinliste kommen aus us_mqtt_namen() - EINE Quelle. */
$us_namen = us_mqtt_namen($us_cfg);
$us_haken = us_v2_haken($us_cfg);
$us_nm = array();
foreach ($us_namen as $us_x) { $us_nm[$us_x['kurz']] = $us_x['name']; }
$us_bs_m = function ($s) { return '<span class="sm-mono">' . us_e($s) . '</span>'; };
$us_bs_i = function ($s) { return '<i>' . us_e($s) . '</i>'; };
?>
<h2><?php echo us_t('TEXT.EINBINDUNG_IN_LOXONE_SCHRITT_FR_SC'); ?></h2>
<div class="sm-small"><?php echo us_t('TEXT.DER_SENSOR_MISST_DEN_ABSTAND_ZUR_O'); ?></div>
<div class="sm-step"><b><?php echo us_t('TEXT.SCHRITT_1_SENSOR_EINRICHTEN'); ?></b><br><br>
<?php echo us_t('TEXT.IM_REITER'); ?> <i><?php echo us_t('REITER.EINSTELLUNGEN'); ?></i><?php echo us_t('TEXT.DANN_IM_REITER'); ?> <i><?php echo us_t('REITER.TEST'); ?></i> <?php echo us_t('TEXT.MIT'); ?> <i><?php echo us_t('TEXT.JETZT_MESSEN'); ?></i> <?php echo us_t('TEXT.PRFEN_OB_EIN_PLAUSIBLER_WERT_HERAU'); ?></div>
<div class="sm-step"><b><?php echo us_t('TEXT.SCHRITT_2_ABO_IM_MQTT_GATEWAY_EINT'); ?></b><br><br>
<?php $us_gw2 = us_mqtt_gateway_info(); if ($us_gw2 !== null && !$us_gw2['autostart']) { ?><div class="sm-alert sm-warn"><b>MQTT:</b> <?php echo us_t('TEXT.W_AUTOSTART'); ?></div><?php } ?>
<b><?php echo us_abo_text(); ?></b> <?php echo us_t('TEXT.EINZUTRAGEN_UNTER'); ?>&#32;
<i><?php echo us_t('TEXT.SYSTEM_EINSTELLUNGEN_MQTT_GATEWAY_'); ?></i>:
<div class="sm-mono" style="background:#f4f4f4;border:1px solid #ccc;padding:8px;margin-top:6px;"><?= us_e($us_praefix) ?>/#</div>
<div class="sm-small" style="margin-top:8px;"><?php printf(us_t('LOX.V2_HAKENLISTE'), count($us_haken)); ?></div>
<ul class="sm-schritte">
<?php foreach ($us_haken as $us_x) { ?>
<li><span class="sm-mono"><?= us_e($us_x['thema']) ?></span><?= $us_x['v2'] === 'haken_n' ? ' &mdash; ' . us_e(us_t('LOX.NONCACHED')) : '' ?></li>
<?php } ?>
</ul>
<div class="sm-small"><?php echo us_t('LOX.V2_RECONNECT'); ?></div></div>
<div class="sm-step"><b><?php echo us_t('LOX.S3_TITEL'); ?></b><br><br>
<?php echo us_t('LOX.S3_TEXT'); ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?php echo us_t('LOX.N_NAME'); ?></th><th><?php echo us_t('TEXT.THEMA'); ?></th><th><?php echo us_t('LOX.N_BAUFORM'); ?></th><th><?php echo us_t('MQTT.EINHEIT'); ?></th><th><?php echo us_t('LOX.GRENZEN'); ?></th><th><?php echo us_t('LOX.N_FEHLWERT'); ?></th><th><?php echo us_t('TEXT.RETAINED'); ?></th><th><?php echo us_t('LOX.N_V2'); ?></th><th><?php echo us_t('LOX.N_MUSTER'); ?></th><th><?php echo us_t('TEXT.BEDEUTUNG'); ?></th></tr>
<?php foreach ($us_namen as $us_x) { ?>
<tr><td><span class="sm-mono"><?= us_e($us_x['name']) ?></span> <button data-role="none" class="sm-btn sm-b-technik sm-kopie" type="button" data-name="<?= us_e($us_x['name']) ?>"><?php echo us_t('LOX.K_KOPIEREN'); ?></button></td>
    <td><span class="sm-mono"><?= us_e($us_x['thema']) ?></span></td>
    <td><?php echo us_t($us_x['text'] ? 'LOX.N_TEXTEINGANG' : 'LOX.N_EINGANG'); ?></td>
    <td><?= us_e($us_x['einheit']) ?></td>
    <td><?= $us_x['text'] ? '&ndash;' : us_e(sprintf(us_t('TEXT.VON_BIS'), $us_x['min'], $us_x['max'])) ?></td>
    <td><?= $us_x['fehlwert'] === null ? '&ndash;' : '<span class="sm-mono">' . us_e($us_x['fehlwert']) . '</span>' ?></td>
    <td><?= $us_x['retain'] ? us_e(us_t('PRUEF.JA')) : us_e(us_t('PRUEF.NEIN')) ?></td>
    <td><?php echo us_t('LOX.V2_' . strtoupper($us_x['v2'] === '' ? 'nein' : $us_x['v2'])); ?></td>
    <td><?= $us_x['muster'] > 0 ? '#' . (int) $us_x['muster'] : '&ndash;' ?></td>
    <td><?php echo us_thema_lang($us_x['kurz']); ?><?= $us_x['bestand'] ? ' <i>' . us_e(us_t('LOX.N_BESTAND')) . '</i>' : '' ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-small"><?php echo us_t('LOX.FEHLWERT_ERKL'); ?></div>
<div class="sm-small"><?php echo us_t('MQTT.RETAIN_ERKLAERT'); ?></div></div>
<div class="sm-step"><b><?php echo us_t('LOX.S4_TITEL'); ?></b><br><br>
<?php echo us_t('LOX.S4_TEXT'); ?></div>
<div class="sm-step"><b><?php echo us_t('LOX.S5_TITEL'); ?></b><br><br>
<?php printf(us_t('LOX.S5_TEXT'), $us_bs_m($us_nm['status/zaehler']), $us_bs_m($us_nm['valid']), $us_bs_m($us_nm['online'])); ?></div>

<div class="sm-small" style="margin-top:10px;">
<?php echo us_t('TEXT.BROKER'); ?> <span class="sm-mono"><?= $us_broker !== '' ? us_e($us_broker) : us_e(us_t('MQTT.GATEWAY_FEHLT')) ?></span>
<?php echo us_t('TEXT.THEMENPRFIX'); ?> <span class="sm-mono"><?= us_e($us_praefix) ?></span>
</div>

<?php if (us_cfg($us_cfg, 'mqtt', '1') !== '1') { ?>
<div class="sm-alert sm-err"><?php echo us_t('TEXT.MQTT_IST_IM_REITER_EINSTELLUNGEN_A'); ?></div>
<?php } ?>
<?php if (!$us_hat_kalibrierung) { ?>
<div class="sm-alert sm-info"><b><?php echo us_t('TEXT.HINWEIS'); ?></b> <?php echo us_t('LOX.OHNE_KALIBRIERUNG'); ?></div>
<?php } ?>

<h2><?php echo us_t('TEXT.SCHRITT_5_KOMPLETTE_BAUSTEIN_LISTE'); ?></h2>
<div class="sm-small"><?php echo us_t('TEXT.SO_SIEHT_DIE_VOLLSTNDIGE_LOGIK_AUF'); ?></div>
<?php
/* Die Seite "Ultraschall" aus dem LoxBerry-Plugins Musterprojekt (Musterprojekt/baustein_listen.txt, Abschnitt
 * "Ultraschall", 37 Zeilen seit Gruppe 17). Die Namen der Eingaenge kommen aus us_mqtt_namen() - der Name, den das
 * Gateway vergibt (Praefix + "_" + Thema, "/" wird "_"). Texte aus [BAUSTEIN]; Zellen sind fertiges HTML,
 * eingesetzte Namen maskiert. Zeile: array(Nr, Art, Thema) - vi = Virtueller Eingang, tx = Texteingang,
 * zl = Baustein. */
$us_bs_k = function ($schluessel) { return (string) us_t('BAUSTEIN.' . $schluessel); };
$us_bs_zeilen = array(
    array(1, 'vi', 'level'),
    array(2, 'vi', 'liter'),
    array(3, 'vi', 'valid'),
    array(4, 'vi', 'online'),
    array(5, 'zl', ''),
    array(6, 'zl', ''),
    array(7, 'zl', ''),
    array(8, 'zl', ''),
    array(9, 'zl', ''),
    array(10, 'zl', ''),
    array(11, 'zl', ''),
    array(12, 'zl', ''),
    array(13, 'zl', ''),
    array(14, 'zl', ''),
    array(15, 'zl', ''),
    array(16, 'vi', 'distance'),
    array(17, 'vi', 'status/zaehler'),
    array(18, 'zl', ''),
    array(19, 'zl', ''),
    array(20, 'zl', ''),
    array(21, 'tx', 'last_error'),
    array(22, 'zl', ''),
    array(23, 'zl', ''),
    array(24, 'zl', ''),
    array(25, 'zl', ''),
    array(26, 'zl', ''),
    array(27, 'zl', ''),
    array(28, 'zl', ''),
    array(29, 'zl', ''),
    array(30, 'zl', ''),
    array(31, 'zl', ''),
    array(32, 'zl', ''),
    array(33, 'zl', ''),
    array(34, 'zl', ''),
    array(35, 'zl', ''),
    array(36, 'zl', ''),
    array(37, 'zl', ''),
);
$us_bs_schritte = array(
    sprintf(us_t('BAUSTEIN.S1'), $us_bs_i(us_t('REITER.EINSTELLUNGEN')), $us_bs_i(us_t('TEXT.PLUGIN_EINGESCHALTET')), $us_bs_i(us_t('TEXT.JETZT_MESSEN_LEER')), $us_bs_i(us_t('TEXT.JETZT_MESSEN_VOLL')), $us_bs_i(us_t('TEXT.GESAMTVOLUMEN_LITER')), $us_bs_i(us_t('REITER.TEST')), $us_bs_i(us_t('TEXT.JETZT_MESSEN'))),
    sprintf(us_t('BAUSTEIN.S2'), $us_bs_m($us_praefix . '/#'), $us_bs_m($us_praefix)),
    sprintf(us_t('BAUSTEIN.S3'), $us_bs_m($us_nm['level']), $us_bs_m($us_nm['liter']), $us_bs_m($us_nm['valid']), $us_bs_m($us_nm['online']), $us_bs_m($us_nm['distance']), $us_bs_m($us_nm['status/zaehler'])),
    sprintf(us_t('BAUSTEIN.S4'), $us_bs_m($us_nm['last_error'])),
    sprintf(us_t('BAUSTEIN.S5'), $us_bs_m($us_nm['level']), $us_bs_m($us_nm['liter'])),
    us_t('BAUSTEIN.S6'),
    us_t('BAUSTEIN.S7'),
    us_t('BAUSTEIN.S8'),
    sprintf(us_t('BAUSTEIN.S9'), $us_bs_m($us_nm['status/zaehler']), $us_bs_i(us_t('REITER.TEST')), $us_bs_i(us_t('TEXT.LETZTER_MESSWERT'))),
);
$us_bs_hinweise = array(
    us_t('BAUSTEIN.H_ZU5'),
    us_t('BAUSTEIN.H_ZU6'),
    us_t('BAUSTEIN.H_ZU7_10'),
    us_t('BAUSTEIN.H_ZU8_11'),
    us_t('BAUSTEIN.H_SCHWELLEN'),
    us_t('BAUSTEIN.H_MINUS1'),
    us_t('BAUSTEIN.H_TAGESBEGINN'),
    us_t('BAUSTEIN.H_VERBRAUCH'),
    sprintf(us_t('BAUSTEIN.H_TAKT'), $us_bs_i(us_t('TEXT.MESSEN_ALLE_SEKUNDEN'))),
    us_t('BAUSTEIN.H_ZU19'),
    us_t('BAUSTEIN.H_AUSFALL'),
    us_t('BAUSTEIN.H_ENDPUNKT'),
);
?>
<h4 class="sm-h4"><?= us_e($us_bs_k('UE_TITEL')) ?></h4>
<div class="sm-hinweis"><b><?= us_e($us_bs_k('SCHRITTE_TITEL')) ?></b>
<ol class="sm-schritte">
<?php foreach ($us_bs_schritte as $us_bs_x) { ?>
<li><?= $us_bs_x ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?php echo us_t('TEXT.BAUSTEIN_TYP'); ?></th><th><?php echo us_t('TEXT.NAME_VORSCHLAG'); ?></th><th><?php echo us_t('TEXT.PARAMETER'); ?></th><th><?php echo us_t('TEXT.EINGNGE_VERBINDEN_MIT'); ?></th></tr>
<?php foreach ($us_bs_zeilen as $us_bs_z) { $us_bs_n = (int) $us_bs_z[0]; ?>
<tr><td><?= $us_bs_n ?></td><td><?= $us_bs_z[1] === 'vi' ? $us_bs_k('TYP_VI') : $us_bs_k('B' . $us_bs_n . '_TYP') ?></td><td><?= $us_bs_z[1] === 'zl' ? us_e($us_bs_k('B' . $us_bs_n . '_NAME')) : $us_bs_m($us_nm[$us_bs_z[2]]) ?></td>
    <td><?= $us_bs_k('B' . $us_bs_n . '_PARAM') ?></td><td><?= $us_bs_k('B' . $us_bs_n . '_VERB') ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?= us_e($us_bs_k('HINWEISE_TITEL')) ?></b>
<ul class="sm-schritte">
<?php foreach ($us_bs_hinweise as $us_bs_x) { ?>
<li><?= $us_bs_x ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="einbindung_loxone.png" alt="<?= us_e(us_t('LOX.BILD_ALT')) ?>" loading="lazy">
<figcaption><?= us_e(us_t('LOX.BILD_UNTERSCHRIFT')) ?></figcaption>
</figure>
<div class="sm-small"><?php echo us_t('LOX.S4_KACHEL'); ?></div>
<div class="sm-small"><?php echo us_t('LOX.MUSTERPROJEKT'); ?></div>

<h2><?php echo us_t('TEXT.WORAUF_MAN_SICH_NICHT_VERLASSEN_KA'); ?></h2>
<div class="sm-small">
<?php echo us_t('TEXT.ULTRASCHALL_MISST_DIE_LAUFZEIT_EIN'); ?>
<br><br>
<?php echo us_t('TEXT.DIE_SCHALLGESCHWINDIGKEIT_HNGT_VON'); ?>
</div>

<h2><?php echo us_t('TEXT.VORLAGEN'); ?></h2>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone"><?php echo us_fmt($us_cfg); ?>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="udp_in"><?php echo us_t('TEXT.VORLAGE_EINGANG_UDP'); ?></button>
</div>
</form>
<!-- Sichtbar im Reiter, nicht nur im Kommentar der XML-Datei (O11,
     Regeln/04): zweimal eingelesen ergibt doppelte Objekte. -->
<div class="sm-small"><?php echo us_t('LOX.VORLAGE_IMPORT'); ?></div>
<div class="sm-small"><?php echo us_t('LOX.UDP_VORLAGE'); ?></div>

<?php
/* BESTEHENDE ANLAGEN: DER HTTP-ENDPUNKT (seit 1.2.18 zugeklappt, E6). Er antwortet nur mit endpunkt_ein=1 - ab Werk
 * (Neuinstallation) aus; eine bestehende Anlage hat ihn nach dem Update an (Lese-Regel und postupgrade.sh). Eine
 * angezeigte Adresse traegt JEDEN Parameter, den der eigene Endpunkt verlangt, und wird aus DEMSELBEN Bauteil
 * gebildet wie die Adresse, die das Plugin selbst benutzt (us_endpunkt_pfad). */
$us_tok = us_roh($us_cfg, 'aktionstoken');
$us_host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'loxberry';
$us_ep_an = us_eingabe('endpunkt_ein', us_cfg($us_cfg, 'endpunkt_ein', '0')) === '1';
?>
<details class="sm-alt"<?= $us_ep_an || $us_eing['formular'] === 'endpunkt' ? ' open' : '' ?>>
<summary><b><?php echo us_t('LOX.ALT_TITEL'); ?></b></summary>
<div class="sm-small"><?php echo us_t('LOX.ENDPUNKT_ERKLAERT'); ?></div>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone"><?php echo us_fmt($us_cfg); ?>
<input data-role="none" type="hidden" name="formular" value="endpunkt">
<label class="sm-check" style="margin-top:10px;"><input data-role="none" type="checkbox" name="endpunkt_ein"<?= us_mark('endpunkt_ein') ?> value="1"<?= us_haken_an('endpunkt_ein', us_cfg($us_cfg, 'endpunkt_ein', '0') === '1') ?>> <b><?php echo us_t('LOX.ENDPUNKT_EIN'); ?></b></label>
<div class="sm-small"><?php echo us_t('LOX.ENDPUNKT_EIN_HINWEIS'); ?></div>
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save" value="1"><?php echo us_t('TEXT.SPEICHERN'); ?></button>
</form>
<?php if (!$us_ep_an) { ?>
<div class="sm-alert sm-info"><?php echo us_t('LOX.ENDPUNKT_AUS'); ?></div>
<?php } ?>

<h2><?php echo us_t('LOX.H_ENDPUNKT'); ?></h2>
<?php if ($us_tok === '') { ?>
<div class="sm-warnung"><?php echo us_t('LOX.KEIN_TOKEN'); ?></div>
<?php } else { ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:22%;"><?php echo us_t('LOX.WOFUER'); ?></th><th><?php echo us_t('LOX.ADRESSE'); ?></th></tr>
<tr><td><?php echo us_t('LOX.STATUSZEILE'); ?></td>
    <td><span class="sm-mono">http://<?= us_e($us_host) . us_e(us_endpunkt_pfad('status', $us_tok)) ?></span></td></tr>
<tr><td><?php echo us_t('LOX.SELBSTTEST'); ?></td>
    <td><span class="sm-mono">http://<?= us_e($us_host) . us_e(us_endpunkt_pfad('status', $us_tok)) ?>&amp;selftest=1</span></td></tr>
</table>
</div>
<div class="sm-small"><?php echo us_t('LOX.ZEILE_BEISPIEL'); ?>&#32;
<span class="sm-mono"><?= us_e(us_zeile_beispiel()) ?></span></div>

<h2><?php echo us_t('LOX.H_BEFEHLE'); ?></h2>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?php echo us_t('TEXT.THEMA'); ?></th><th><?php echo us_t('MQTT.EINHEIT'); ?></th><th><?php echo us_t('LOX.SUCHTEXT'); ?></th><th><?php echo us_t('LOX.GRENZEN'); ?></th></tr>
<?php
/* OK und ALTER stehen MIT in dieser Tabelle (seit 1.2.2) - sie rechnet erst der Endpunkt beim Abruf. */
foreach (array_merge(us_felder_zeile(), us_felder_endpunkt()) as $us_n => $us_f) { ?>
<tr><td class="sm-mono"><?= us_e(strtoupper($us_n)) ?></td>
    <td><?= us_e($us_f['einheit']) ?></td>
    <td class="sm-mono"><?= us_e(us_check($us_n)) ?></td>
    <td><?= us_e(sprintf(us_t('TEXT.VON_BIS'), $us_f['min'], $us_f['max'])) ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-small"><?php echo us_t('LOX.SUCHTEXT_ERKLAERT'); ?></div>
<!-- Die Schwelle fuer OK steht hier ausdruecklich (Durchgang 02.10.2026,
     C5, Entscheidung Nr. 4: "Hilfetext und Feldtabelle sagen es"). -->
<div class="sm-small"><?php printf(us_t('LOX.OK_GRENZE'), us_ok_grenze($us_cfg)); ?></div>
<?php } ?>

<?php
/* DER KNOPF STEHT AUSSERHALB DES else-ZWEIGES (seit 1.2.2): bei leerem Token ist er der einzige Weg zurueck. */
?>
<h2><?php echo us_t('LOX.H_TOKEN_NEU'); ?></h2>
<div class="sm-warnung"><?php echo us_t('LOX.TOKEN_NEU_WARNUNG'); ?></div>
<?php if ($us_tok === '') { ?>
<div class="sm-alert sm-info"><?php echo us_t('LOX.TOKEN_LEER_WEG'); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
<form method="post" action="index.php" onsubmit="return confirm(<?= us_e(json_encode(us_t('LOX.TOKEN_NEU_FRAGE'))) ?>);">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone"><?php echo us_fmt($us_cfg); ?>
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="token_neu" value="1"><?php echo us_t('LOX.K_TOKEN_NEU'); ?></button>
</form>
</div>
</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-pane<?php echo $us_tab === 'tab-test' ? ' sm-active' : ''; ?>" id="tab-test">

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo us_t('LEGENDE.LESEN'); ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?php echo us_t('LEGENDE.TECHNIK'); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo us_t('LEGENDE.AKTION'); ?></span>
</div>


<h2><?php echo us_t('PRUEF.H'); ?></h2>
<div class="sm-small"><?php echo us_t('PRUEF.ERKLAERT'); ?></div>
<?php
/* Die teuren Zeilen laufen NUR, wenn der Reiter Test serverseitig der offene
 * ist. Alle Reiter werden mitgerendert; sonst riefe sich der Webserver bei
 * jedem Klick selbst auf, und die Zeitschranke laege bei jedem Speichern im
 * Weg. */
$us_zeilen_pruef = us_pruefzeilen($us_cfg, $us_lage, $us_tab === 'tab-test');
list($us_sb_z, $us_sb_t) = schaubild_pruefzeile($us_sb);
$us_zeilen_pruef[] = array(us_t('SCHAUBILD.REITER'), $us_sb_z === 1 ? 'ja' : ($us_sb_z === 0 ? 'nein' : 'offen'), $us_sb_t);
$us_offen = 0;
?>
<div class="sm-breit">
<table class="sm-tbl">
<?php foreach ($us_zeilen_pruef as $us_pz) {
    $us_z = $us_pz[1];
    if ($us_z === 'offen') { $us_offen++; }
    $us_sym = ($us_z === 'ja') ? '&#10004;' : (($us_z === 'nein') ? '&#10008;' : '&ndash;');
    $us_far = ($us_z === 'ja') ? '#4f7d17' : (($us_z === 'nein') ? '#c62828' : '#888');
?>
<tr><td style="width:26px;color:<?= $us_far ?>;font-weight:700;"><?= $us_sym ?></td>
    <td style="width:34%;"><?= us_e($us_pz[0]) ?></td>
    <td><?= us_e($us_pz[2]) ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-small"><?php printf(us_t('PRUEF.BILANZ'), count($us_zeilen_pruef), $us_offen); ?></div>

<h3 class="sm-h3"><?php echo us_t('TEXT.ANSEHEN'); ?></h3>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="status"><?php echo us_t('TEXT.ZUSTAND_DES_DIENSTES'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="messwert"><?php echo us_t('TEXT.LETZTER_MESSWERT'); ?></button></form>
<!-- N6 (seit 1.2.18): "Jetzt messen" liest nur (Stand des Dienstes oder ein Einmallauf, nichts wird
     geschrieben) - gruen, in der Reihe Ansehen (Regeln/04). Bis 1.2.17 orange unter "Loest etwas aus". -->
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="messen"><?php echo us_t('TEXT.JETZT_MESSEN'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="mqttinfo"><?php echo us_t('TEXT.MQTT_GATEWAY'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="udpinfo"><?php echo us_t('TEXT.UDP_AN_DEN_MINISERVER'); ?></button></form>
</div>

<h3 class="sm-h3"><?php echo us_t('TEXT.TECHNISCHE_AUSKUNFT'); ?></h3>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="sensor"><?php echo us_t('TEXT.SENSOR_PRUEFEN'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="konfig"><?php echo us_t('TEXT.KONFIGURATION_ANZEIGEN'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="umgebung"><?php echo us_t('TEXT.UMGEBUNG_UND_MODULE'); ?></button></form>
</div>

<h3 class="sm-h3"><?php echo us_t('TEXT.LST_ETWAS_AUS'); ?></h3>
<div class="sm-small"><?php echo us_t('TEXT.WAECHTER_HINWEIS'); ?></div>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="udptest"><?php echo us_t('TEXT.UDP_TESTPAKET_SENDEN'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="restart"><?php echo us_t('TEXT.DIENST_NEU_STARTEN'); ?></button></form>
<form method="post" action="index.php"><input data-role="none" type="hidden" name="activetab" value="tab-test"><?php echo us_fmt($us_cfg); ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="stop"><?php echo us_t('TEXT.DIENST_ANHALTEN'); ?></button></form>
</div>

<?php if ($us_test_titel !== '') { ?>
<h2><?= us_e($us_test_titel) ?></h2>
<div class="sm-log"><?= us_e($us_test_text) ?></div>
<?php } else { ?>
<div class="sm-alert sm-info" style="margin-top:18px;"><?php echo us_t('TEXT.NOCH_NICHTS_ABGEFRAGT_DIE_AUSGABE_'); ?></div>
<?php } ?>
</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-pane<?php echo $us_tab === 'tab-log' ? ' sm-active' : ''; ?>" id="tab-log">
<h2><?php echo us_t('TEXT.PROTOKOLL'); ?></h2>
<div class="sm-hinweis"><?php echo us_t('TEXT.LOG_RAMDISK'); ?></div>
<div class="sm-small">
<?php if ($us_log !== '') { ?>
<?php echo us_t('TEXT.DATEI'); ?> <span class="sm-mono"><?= us_e($us_log) ?></span> &middot; <?php echo us_t('TEXT.NEUESTE_ZEILE'); ?>
<?php } else { ?>
<?php echo us_t('TEXT.KEIN_PROTOKOLL'); ?>
<?php } ?>
</div>
<?php if ($us_zeilen) { ?>
<div class="sm-log"><?php foreach ($us_zeilen as $z) { echo us_e($z) . "\n"; } ?></div>
<?php } ?>
</div>


</div>
<script>
(function () {
    var tabs = document.querySelectorAll('.sm-tab');
    var start = <?= json_encode($us_tab) ?>;
    function zeige(id) {
        var i;
        for (i = 0; i < tabs.length; i++) {
            tabs[i].classList.toggle('sm-active', tabs[i].getAttribute('data-pane') === id);
        }
        var panes = document.querySelectorAll('.sm-pane');
        for (i = 0; i < panes.length; i++) {
            panes[i].classList.toggle('sm-active', panes[i].id === id);
        }
    }
    for (var i = 0; i < tabs.length; i++) {
        (function (t) {
            /* U8 (seit 1.2.18): ohne Neuladen umschalten (Regeln/04) - nur der Reiter Test
             * laedt neu, seine Pruefzeilen entstehen serverseitig. Ohne Skript bleibt die
             * Seite ueber die Verweise bedienbar. */
            t.addEventListener('click', function (e) {
                var id = t.getAttribute('data-pane');
                if (id !== 'tab-test') {
                    e.preventDefault();
                    zeige(id);
                    if (window.history && history.replaceState) {
                        history.replaceState(null, '', t.getAttribute('href'));
                    }
                }
            });
        })(tabs[i]);
    }
    zeige(start);

    // Nur die Felder zeigen, die zur gewaehlten Bauart gehoeren.
    var wahl = document.getElementById('sm-sensorwahl');
    function sensorfelder() {
        var ist = wahl ? wahl.value : 'srf02';
        var an = { 'sm-srf02': ist === 'srf02',
                   'sm-hcsr04': ist === 'hcsr04',
                   'sm-hcsr04-warn': ist === 'hcsr04' };
        for (var id in an) {
            var el = document.getElementById(id);
            if (el) { el.style.display = an[id] ? '' : 'none'; }
        }
    }
    if (wahl) { wahl.addEventListener('change', sensorfelder); }
    sensorfelder();

    // Namenstabelle (seit 1.2.18): Name in die Zwischenablage; ohne Zwischenablage markieren.
    var kopie = document.querySelectorAll('.sm-kopie');
    for (var j = 0; j < kopie.length; j++) {
        (function (k) {
            k.addEventListener('click', function () {
                var n = k.getAttribute('data-name');
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(n);
                } else {
                    var f = document.createElement('textarea');
                    f.value = n; document.body.appendChild(f); f.select();
                    try { document.execCommand('copy'); } catch (x) { /* nichts */ }
                    document.body.removeChild(f);
                }
            });
        })(kopie[j]);
    }
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($us_frame) {
    LBWeb::lbfooter();
}
