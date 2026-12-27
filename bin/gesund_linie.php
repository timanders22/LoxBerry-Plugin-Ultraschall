<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Ultraschall Entfernung',
    'bibliothek' => 'html/us_lib.php',
    'lage' => 'us_gesund_lage',
    'takt' => array('cron.05min'),
    'konfig' => array('ultraschall.cfg' => '.backup.ultraschall.cfg'),
);
