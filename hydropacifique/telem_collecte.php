<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : telem_collecte.php
Purpose : Telemetry collector — fetches the new values of every active
          link (telem_abonnement) from its remote system and stores them
          in the station's time series (data_all), exactly like a file
          import, without ever deleting anything.

Not a page: nobody opens it from the menu. It is run by a scheduled
task, either
  - from the command line (OVH scheduled task, Windows task):
        php /path/to/telem_collecte.php
  - or by URL, with the task key:
        https://<server>/telem_collecte.php?k=<TELEM_CLE_TACHE>
Both defined in config_plateform.php, outside Git.

A run:
  1. key checked (URL only) and lock taken — a run still in progress
     makes the new one stop at once;
  2. for every active system whose driver is available, every active
     link: telem_collecte_abonnement() (include/function/telem.php);
     a failing link never stops the others;
  3. journal purged beyond 90 days;
  4. one-line summary printed (shown in the scheduled task's report).
----------------------------------------
*/

$cli = (php_sapi_name() === 'cli');
if (!$cli) { header('Content-Type: text/plain; charset=utf-8'); }

require(__DIR__ . '/include/config.php');
require(__DIR__ . '/include/database_tables.php');

require(__DIR__ . '/include/function/date.php');
require(__DIR__ . '/include/function/database.php');
require(__DIR__ . '/include/function/html_output.php');
require(__DIR__ . '/include/function/general.php');
require(__DIR__ . '/include/function/telem.php');

require(__DIR__ . '/include/text_content_' . LANGUAGE . '.php');


// -----------------------------------------------
// 1. Key (URL only — the command line is already the server itself)

if (!$cli)
{
    $cle = (string) ($_GET['k'] ?? '');
    if (!defined('TELEM_CLE_TACHE') || TELEM_CLE_TACHE === '' || !hash_equals(TELEM_CLE_TACHE, $cle))
    {
        http_response_code(403);
        echo "403\n";
        exit;
    }
}

@set_time_limit(600);

// Lock: one run at a time, per database
$verrou = fopen(sys_get_temp_dir() . '/hp_telem_' . preg_replace('/[^A-Za-z0-9_]/', '', DB_DATABASE) . '.lock', 'c');
if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB))
{
    echo TEXT_TELEM_COL_LOCKED . "\n";
    exit;
}

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die("Cannot connect to the database\n");
mysqli_query($sql_link, 'SET NAMES utf8mb4');

$debut = microtime(true);
$bilan = ['abonnements' => 0, 'valeurs' => 0, 'ok' => 0, 'vide' => 0, 'erreur' => 0];


// -----------------------------------------------
// 2. Systems, then their links

$cx_query = tep_db_query($sql_link,
    "SELECT c.id_connexion FROM " . TABLE_TELEM_CONNEXION . " c
       JOIN " . TABLE_TELEM_PILOTE . " p ON p.id_pilote = c.id_pilote
      WHERE c.actif = 1 AND p.disponible = 1
      ORDER BY c.id_connexion");

$ids_cx = [];
while ($r = tep_db_fetch_array($cx_query)) { $ids_cx[] = (int) $r['id_connexion']; }

foreach ($ids_cx as $id_cx)
{
    // No service check here: the collector works for every service
    $connexion = telem_connexion($sql_link, $id_cx, null);
    if ($connexion === null)
    {
        telem_journal($sql_link, $id_cx, 'erreur', TEXT_TELEM_TEST_ERR_PILOTE);
        continue;
    }

    $abo_query = tep_db_query($sql_link,
        "SELECT * FROM " . TABLE_TELEM_ABONNEMENT . "
          WHERE id_connexion = " . $id_cx . " AND actif = 1
          ORDER BY id_station, id_typedata");

    $abos = [];
    while ($a = tep_db_fetch_array($abo_query)) { $abos[] = $a; }

    foreach ($abos as $abo)
    {
        $bilan['abonnements']++;
        try
        {
            $res = telem_collecte_abonnement($sql_link, $connexion, $abo);
        }
        catch (Throwable $e)
        {
            $res = ['statut' => 'erreur', 'nb' => 0, 'message' => $e->getMessage()];
            telem_journal($sql_link, $id_cx, 'erreur', $e->getMessage(), 0, (int) $abo['id_abonnement']);
        }
        $bilan[$res['statut']]++;
        $bilan['valeurs'] += (int) $res['nb'];
    }
}


// -----------------------------------------------
// 3. Journal purge

tep_db_query($sql_link, "DELETE FROM " . TABLE_TELEM_JOURNAL . " WHERE date_journal < NOW() - INTERVAL 90 DAY");


// -----------------------------------------------
// 4. Summary

echo date('Y-m-d H:i:s') . ' — ' . sprintf(TEXT_TELEM_COL_SUMMARY,
        $bilan['abonnements'], $bilan['valeurs'], $bilan['ok'], $bilan['vide'], $bilan['erreur'],
        number_format(microtime(true) - $debut, 1)) . "\n";

tep_db_close($sql_link);
flock($verrou, LOCK_UN);
fclose($verrou);
?>
