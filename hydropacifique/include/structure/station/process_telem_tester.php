<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_telem_tester.php
Purpose : AJAX endpoint — Test button of the Telemetry tab. Resolves
          every filled line against the remote system. Writes nothing.

Receives (JSON POST): id_station, id_connexion, lignes[{id_typedata, ref_1, ref_2}]
Response: { erreur, msg_info, resultats: [ {id_typedata, vide, ok, message, unite}, ... ] }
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

$connexion = telem_connexion($sql_link, $id_connexion, $id_service_owner);
if ($connexion === null) { telem_sortie(true, TEXT_TELEM_ST_MSG_NO_SYSTEM); }

$fn        = 'telem_' . $connexion['code'] . '_resoudre';
$resultats = [];

foreach ($lignes as $id_td => $l)
{
    if ($l['ref_1'] === '' && $l['ref_2'] === '')
    {
        $resultats[] = ['id_typedata' => $id_td, 'vide' => true, 'ok' => false, 'message' => ''];
        continue;
    }
    if ($l['ref_1'] === '' || $l['ref_2'] === '')
    {
        $resultats[] = ['id_typedata' => $id_td, 'vide' => false, 'ok' => false, 'message' => TEXT_TELEM_REF_ERR_INCOMPLETE];
        continue;
    }

    $res = $fn($connexion, $l['ref_1'], $l['ref_2']);
    $resultats[] = ['id_typedata' => $id_td, 'vide' => false, 'ok' => (bool) $res['ok'], 'message' => $res['message'],
                    'unite' => (string) ($res['unite'] ?? '')];
}

telem_sortie(false, '', ['resultats' => $resultats]);
?>
