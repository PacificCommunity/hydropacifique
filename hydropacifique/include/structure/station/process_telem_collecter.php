<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_telem_collecter.php
Purpose : AJAX endpoint — "Collect now" button of the Telemetry tab. Runs
          the collection of this station's SAVED links, exactly as the
          scheduled collector does (telem_collecte_abonnement).

Receives (JSON POST): id_station
Response: { erreur, msg_info,
            resultats: [ {id_typedata, statut, nb, message, derniere}, ... ] }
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

$dataJson   = json_decode(file_get_contents('php://input'), true) ?: [];
$id_station = (int) ($dataJson['id_station'] ?? 0);

// Same rights as the other buttons of the tab
require('../ajax_bootstrap.php');
module_guard_ajax('TELEM');
station_guard_ajax($sql_link, $id_station, true);
if ((int) $gestion_data < 1) { telem_sortie(true, TEXT_STATION_MSG_FORBIDDEN, [], 403); }

$st = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_service FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
if (!$st) { telem_sortie(true, TEXT_AC_ERR_REQUEST, [], 404); }

@set_time_limit(300);

$abo_query = tep_db_query($sql_link,
    "SELECT * FROM " . TABLE_TELEM_ABONNEMENT . "
      WHERE id_station = " . $id_station . " AND actif = 1
      ORDER BY id_typedata");

$abos = [];
while ($a = tep_db_fetch_array($abo_query)) { $abos[] = $a; }

if (empty($abos)) { telem_sortie(true, TEXT_TELEM_ST_MSG_NOTHING_SAVED); }

$connexions = [];
$resultats  = [];
$total      = 0;
$nb_ko      = 0;

foreach ($abos as $abo)
{
    $id_cx = (int) $abo['id_connexion'];
    if (!array_key_exists($id_cx, $connexions))
    {
        $connexions[$id_cx] = telem_connexion($sql_link, $id_cx, (int) $st['id_service']);
    }

    if ($connexions[$id_cx] === null)
    {
        $res = ['statut' => 'erreur', 'nb' => 0, 'message' => TEXT_TELEM_ST_MSG_NO_SYSTEM, 'date_derniere_valeur' => null];
    }
    else
    {
        try { $res = telem_collecte_abonnement($sql_link, $connexions[$id_cx], $abo); }
        catch (Throwable $e) { $res = ['statut' => 'erreur', 'nb' => 0, 'message' => $e->getMessage(), 'date_derniere_valeur' => null]; }
    }

    if ($res['statut'] === 'erreur') { $nb_ko++; }
    $total += (int) $res['nb'];

    $resultats[] = [
        'id_typedata' => (int) $abo['id_typedata'],
        'statut'      => $res['statut'],
        'nb'          => (int) $res['nb'],
        'message'     => $res['message'],
        'derniere'    => $res['date_derniere_valeur'] !== null ? date('d/m/Y H:i', strtotime($res['date_derniere_valeur'])) : '',
    ];
}

telem_sortie($nb_ko > 0, sprintf($nb_ko > 0 ? TEXT_TELEM_ST_MSG_COLLECT_KO : TEXT_TELEM_ST_MSG_COLLECT_OK, $total),
             ['resultats' => $resultats]);
?>
