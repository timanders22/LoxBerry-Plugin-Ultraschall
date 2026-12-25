<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('us_config_read')) {
    $us_sbd = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $us_sbd . '/us_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('us_schaubild')) {

function us_schaubild_wert($s, $k)
{
    return is_array($s) && isset($s[$k]) && is_numeric($s[$k]) ? (float) $s[$k] : null;
}

/** Eine Kommazahl der Konfiguration; leer oder unlesbar ist null. */
function us_schaubild_roh($cfg, $k)
{
    $w = str_replace(',', '.', trim(us_roh($cfg, $k)));
    return is_numeric($w) ? (float) $w : null;
}

function us_schaubild()
{
    list($c) = us_config_read(false);
    $L = us_schaubild_linie();
    $s = us_status();
    $gut = us_schaubild_wert($s, 'entfernung') !== null;
    $cm = us_schaubild_wert($s, $gut ? 'entfernung' : 'entfernung_letzte');
    $alter = us_status_alter_roh();
    $frisch = $alter !== null && $alter >= 0 && $alter <= us_ok_grenze($c);
    list($proz, $liter) = us_fuellstand($c, $cm);
    $leer = us_schaubild_roh($c, 'leer_cm');
    $voll = us_schaubild_roh($c, 'voll_cm');
    $vol = us_schaubild_roh($c, 'volumen_liter');
    $min = us_schaubild_roh($c, 'min_cm');
    $max = us_schaubild_roh($c, 'max_cm');
    $min = $min === null ? 3.0 : $min;
    $max = $max === null ? 400.0 : $max;
    $geeicht = $leer !== null && $voll !== null && $leer - $voll >= 0.001;
    $formen = us_behaelterformen();
    $form = us_cfg($c, 'behaelter_form', 'linear');
    $teile = array();
    if ($geeicht) {
        $teile[] = array('art' => 'ring', 'id' => 'stand', 'titel' => us_t('BILD.T_STAND'), 'text' => us_t('BILD.X_STAND'), 'ringe' => array(array(
            'name' => us_t('BILD.STAND'), 'wert' => $proz, 'einheit' => '%', 'stellen' => 0, 'art' => $proz !== null && $proz < 10 ? 'schlecht' : ($proz !== null && $proz < 25 ? 'warn' : 'gut'),
            'unter' => $liter === null ? us_t('BILD.OHNE_LITER') : sprintf(us_t('BILD.LITER'), schaubild_zahl($liter, 0, $L), schaubild_zahl($vol, 0, $L)))));
        $p = array();
        $weite = $leer - $voll;
        for ($i = 0; $i <= 20; $i++) {
            $x = $voll + $weite * $i / 20;
            list($y) = us_fuellstand($c, $x);
            if ($y !== null) { $p[] = array(round($x, 2), $y); }
        }
        $teile[] = array('art' => 'plan', 'id' => 'kurve', 'titel' => us_t('BILD.T_KURVE'), 'text' => us_t('BILD.X_KURVE') . ' ' . sprintf(us_t('BILD.FORM'), isset($formen[$form]) ? $formen[$form] : $form),
            'x' => array('name' => us_t('BILD.ABSTAND'), 'einheit' => 'cm', 'stellen' => 0, 'min' => max(0, min($voll, $cm === null ? $voll : $cm) - $weite * 0.1), 'max' => max($leer, $cm === null ? $leer : $cm) + $weite * 0.1),
            'y' => array('name' => us_t('BILD.STAND'), 'einheit' => '%', 'stellen' => 0, 'min' => 0, 'max' => 100),
            'linien' => $p ? array(array('name' => '', 'punkte' => $p)) : array(),
            'punkte' => $cm === null || $proz === null ? array() : array(array('name' => us_t('BILD.JETZT'), 'x' => $cm, 'y' => $proz, 'art' => $frisch ? 'gut' : 'warn')),
            'leer' => us_t('BILD.LEER'));
    }
    $messung = array(array(us_t('BILD.ABSTAND'), $cm === null ? '–' : schaubild_zahl($cm, 1, $L) . ' cm'), array(us_t('BILD.BEREICH'), schaubild_zahl($min, 0, $L) . ' – ' . schaubild_zahl($max, 0, $L) . ' cm'));
    if ($alter !== null && $alter >= 0) { $messung[] = array(us_t('BILD.GEMESSEN'), sprintf(us_t('BILD.VOR'), schaubild_dauer($alter, $L))); }
    $pid = us_dienst_pid();
    $teile[] = array('art' => 'karten', 'id' => 'lage', 'titel' => us_t('BILD.T_LAGE'), 'karten' => array(
        array('name' => us_t('BILD.SENSOR'), 'text' => us_t($cm === null ? 'BILD.K_KEINER' : (!$gut ? 'BILD.K_UNGUELTIG' : ($frisch ? 'BILD.K_GUT' : 'BILD.K_ALT'))),
            'lage' => $cm === null ? 'weg' : (!$gut ? 'fehler' : ($frisch ? 'an' : 'warn')), 'anteil' => $cm === null || $max <= $min ? null : 100 * ($cm - $min) / ($max - $min), 'anteil_text' => us_t('BILD.IM_BEREICH'), 'werte' => $messung),
        array('name' => us_t('BILD.DIENST'), 'text' => us_t($pid ? 'BILD.D_LAEUFT' : 'BILD.D_STEHT'), 'lage' => $pid ? 'an' : 'aus',
            'werte' => array(array(us_t('BILD.TAKT'), us_cfg($c, 'intervall', '60') . ' s'), array(us_t('BILD.JE'), us_cfg($c, 'messungen', '5'))))));
    $regler = array(
        array('id' => 'leer_cm', 'name' => us_t('BILD.R_LEER'), 'einstellung' => true, 'art' => 'zahl', 'min' => $min, 'max' => $max, 'schritt' => 0.5, 'stellen' => 1, 'einheit' => 'cm', 'wert' => $leer, 'anfang' => $cm === null ? $max : $cm, 'hilfe' => us_t('BILD.H_LEER')),
        array('id' => 'voll_cm', 'name' => us_t('BILD.R_VOLL'), 'einstellung' => true, 'art' => 'zahl', 'min' => $min, 'max' => $max, 'schritt' => 0.5, 'stellen' => 1, 'einheit' => 'cm', 'wert' => $voll, 'anfang' => $min, 'hilfe' => us_t('BILD.H_VOLL')),
        array('id' => 'intervall', 'name' => us_t('BILD.R_TAKT'), 'einstellung' => true, 'art' => 'ganz', 'min' => 5, 'max' => 600, 'schritt' => 5, 'einheit' => 's', 'wert' => (int) us_cfg($c, 'intervall', '60')),
        array('id' => 'behaelter_form', 'name' => us_t('BILD.R_FORM'), 'einstellung' => true, 'art' => 'auswahl', 'werte' => $formen, 'wert' => $form, 'hilfe' => us_t('BILD.H_FORM')));
    return array('stand' => is_array($s) && !empty($s['zeit']) ? (int) $s['zeit'] : null, 'alt_ab' => us_ok_grenze($c), 'hinweis' => $geeicht ? '' : us_t('BILD.NICHT_GEEICHT'), 'teile' => $teile, 'regler' => $regler);
}

function us_schaubild_speichern($block)
{
    $c = us_ansage_cfg();
    $c['schaubild'] = $block;
    return us_ansage_cfg_schreiben($c) ? true : us_t('BILD.F_SPEICHERN');
}

/** Dieselbe Pruefung wie das Formular der Einstellungen; danach liest der Dienst neu. */
function us_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('leer_cm', 'voll_cm', 'intervall', 'behaelter_form'), true)) { return us_t('BILD.F_SPEICHERN'); }
    list($c) = us_config_read(false);
    $c[$id] = (string) $wert;
    list($neu, $maengel) = us_pruefen($c);
    if ($maengel) { return trim(html_entity_decode(strip_tags(implode(' ', $maengel)), ENT_QUOTES, 'UTF-8')); }
    if (!us_config_write($neu)) { return us_t('BILD.F_SPEICHERN'); }
    if (us_dienst_pid()) { us_dienst('restart'); }
    return true;
}

function us_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'us_t',
        'titel' => 'Ultraschall',
        'bild' => 'us_schaubild',
        'cfg' => 'us_ansage_cfg',
        'speichern' => 'us_schaubild_speichern',
        'einstellen' => 'us_schaubild_einstellen',
    );
    return $L;
}

}
return us_schaubild_linie();
