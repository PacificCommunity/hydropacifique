<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_station_telem_save.php
Purpose : AJAX endpoint — Save button of the Telemetry tab. Writes
          telem_abonnement for this station: one row per filled line,
          removal of the rows no longer filled. id_connexion = 0 (system
          "none") removes every link of the station.

A changed reference clears the cached technical id: the collector will
resolve it again. The coefficient (unit conversion) is stored per line.
Values already collected are never recomputed when it changes. Collection state (last value, status) is untouched
when the references do not change.

Receives (JSON POST): id_station, id_connexion, lignes[{id_typedata, ref_1, ref_2}]
Response: { erreur, msg_info }
----------------------------------------
*/

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/gestion_erreur.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/telem.php');

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die(json_encode(['erreur' => true, 'msg_info' => 'Cannot connect to the database.']));
mysqli_query($sql_link, 'SET NAMES utf8mb4');

function telem_sortie($erreur, $msg, $extra = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(array_merge(['erreur' => $erreur, 'msg_info' => $msg], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { telem_sortie(true, TEXT_AC_ERR_REQUEST, [], 405); }

$dataJson     = json_decode(file_get_contents('php://input'), true) ?: [];
$id_station   = (int) ($dataJson['id_station']   ?? 0);
$id_connexion = (int) ($dataJson['id_connexion'] ?? 0);

// Identity and rights, server side: session, module on for the service,
// level 2 on the station (its owning service, data manager).
require('../ajax_bootstrap.php');
module_guard_ajax('TELEM');
station_guard_ajax($sql_link, $id_station, true);
if ((int) $gestion_data < 1) { telem_sortie(true, TEXT_STATION_MSG_FORBIDDEN, [], 403); }

$st = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_service, station_type FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
if (!$st) { telem_sortie(true, TEXT_AC_ERR_REQUEST, [], 404); }
$id_service_owner = (int) $st['id_service'];
$id_eq_type       = (int) $st['station_type'];

// Data types applicable to this station type — the only accepted keys
$types_ok = [];
$q = tep_db_query($sql_link, "SELECT id_data_type FROM " . TABLE_TYPE_DATA . " WHERE id_eq_type_data = " . $id_eq_type);
while ($r = tep_db_fetch_array($q)) { $types_ok[] = (int) $r['id_data_type']; }

// Lines posted: [{id_typedata, ref_1, ref_2}], filtered to the accepted types
$lignes = [];
foreach ((array) ($dataJson['lignes'] ?? []) as $l)
{
    $id_td = (int) ($l['id_typedata'] ?? 0);
    if (!in_array($id_td, $types_ok, true)) { continue; }
    $lignes[$id_td] = [
        'ref_1' => trim((string) ($l['ref_1'] ?? '')),
        'ref_2' => trim((string) ($l['ref_2'] ?? '')),
        'coef'  => str_replace(',', '.', trim((string) ($l['coef'] ?? '1'))),
    ];
}

$date = date('Y-m-d H:i:s');

// System "none": drop every link of the station
if ($id_connexion === 0)
{
    tep_db_query($sql_link, "DELETE FROM " . TABLE_TELEM_ABONNEMENT . " WHERE id_station = " . $id_station);
    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
         VALUES (" . (int) $id_user . ", " . telem_type_action($sql_link) . ", 'Telemetry links removed: id_station " . $id_station . "', '" . $date . "')");
    telem_sortie(false, TEXT_TELEM_ST_MSG_SAVE_OK);
}

$connexion = telem_connexion($sql_link, $id_connexion, $id_service_owner);
if ($connexion === null) { telem_sortie(true, TEXT_TELEM_ST_MSG_NO_SYSTEM); }

// A line is kept when both references are given; half-filled = error
foreach ($lignes as $id_td => $l)
{
    if (($l['ref_1'] === '') !== ($l['ref_2'] === ''))
    {
        telem_sortie(true, TEXT_TELEM_REF_ERR_INCOMPLETE);
    }
    // Coefficient: a strictly positive number (1 = values taken as they come)
    if ($l['ref_1'] !== '' && (!is_numeric($l['coef']) || (float) $l['coef'] <= 0))
    {
        telem_sortie(true, TEXT_TELEM_ST_MSG_COEF);
    }
}

// Existing rows, to detect reference changes
$avant = [];
$q = tep_db_query($sql_link,
    "SELECT id_typedata, id_connexion, ref_source_1, ref_source_2 FROM " . TABLE_TELEM_ABONNEMENT
    . " WHERE id_station = " . $id_station);
while ($r = tep_db_fetch_array($q)) { $avant[(int) $r['id_typedata']] = $r; }

mysqli_begin_transaction($sql_link);

$nb = 0;
foreach ($lignes as $id_td => $l)
{
    if ($l['ref_1'] === '')
    {
        tep_db_query($sql_link, "DELETE FROM " . TABLE_TELEM_ABONNEMENT
            . " WHERE id_station = " . $id_station . " AND id_typedata = " . $id_td);
        continue;
    }

    $ref_1 = mysqli_real_escape_string($sql_link, $l['ref_1']);
    $ref_2 = mysqli_real_escape_string($sql_link, $l['ref_2']);
    $coef  = (float) $l['coef'];

    $change = !isset($avant[$id_td])
            || (int) $avant[$id_td]['id_connexion'] !== $id_connexion
            || $avant[$id_td]['ref_source_1'] !== $l['ref_1']
            || $avant[$id_td]['ref_source_2'] !== $l['ref_2'];

    // On a changed reference the cache and the collection state restart
    // A new source is a new series: fresh data_meta, first-collection window
    $reset = $change ? ", id_source_cache = NULL, unite_source = NULL, dernier_statut = NULL,
                          id_meta = NULL, date_derniere_valeur = NULL, date_derniere_collecte = NULL" : "";

    $ok = tep_db_query($sql_link,
        "INSERT INTO " . TABLE_TELEM_ABONNEMENT . "
            (id_connexion, id_station, id_typedata, ref_source_1, ref_source_2, coefficient, actif, date_maj, id_user_maj)
         VALUES (" . $id_connexion . ", " . $id_station . ", " . $id_td . ", '" . $ref_1 . "', '" . $ref_2 . "', " . $coef . ", 1, '" . $date . "', " . (int) $id_user . ")
         ON DUPLICATE KEY UPDATE
            id_connexion = VALUES(id_connexion), ref_source_1 = VALUES(ref_source_1), ref_source_2 = VALUES(ref_source_2),
            coefficient = VALUES(coefficient),
            actif = 1, date_maj = VALUES(date_maj), id_user_maj = VALUES(id_user_maj)" . $reset);

    if (!$ok) { mysqli_rollback($sql_link); telem_sortie(true, TEXT_TELEM_ST_MSG_SAVE_KO); }
    $nb++;
}

mysqli_commit($sql_link);

tep_db_query($sql_link,
    "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
     VALUES (" . (int) $id_user . ", " . telem_type_action($sql_link) . ", 'Telemetry links updated: id_station " . $id_station . " (" . $nb . " series)', '" . $date . "')");

telem_sortie(false, sprintf(TEXT_TELEM_ST_MSG_SAVE_OK_N, $nb));
?>
