<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_demande_traite.php
Purpose : AJAX endpoint — grants or refuses a data-access request from
          list_demandes.php.

Receives (multipart POST): id_demande, action = accorder | refuser,
commentaire (refuser only, optional)
Response: JSON { erreur: bool, msg_info: string }

Rights: super-admin, or config = 1 in the OWNING service of the request
(id_service_prop) — a service administrator handles his own stations'
requests only. Everything is re-read from the database.
----------------------------------------
*/

ini_set('display_errors', 0);

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/gestion_erreur.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/sessions.php');
require('../../function/station_acces.php');
require('../../function/mail_hp.php');
require('../../function/station_demande.php');

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die(json_encode(['erreur' => true, 'msg_info' => 'Cannot connect to the database.']));
mysqli_query($sql_link, 'SET NAMES UTF8');

function traite_sortie($erreur, $msg, $code = 200)
{
    http_response_code($code);
    echo json_encode(['erreur' => $erreur, 'msg_info' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { traite_sortie(true, TEXT_AC_ERR_REQUEST, 405); }
if (!suiviSession($sql_link))               { traite_sortie(true, TEXT_AC_ERR_REQUEST, 403); }

$tab_session     = getAdminInfo($sql_link);
$id_user         = (int) ($tab_session['admin_id']  ?? 0);
$id_service_user = (int) ($tab_session['id_service'] ?? 0);

$u = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT u.admin, a.config FROM " . TABLE_USER . " u LEFT JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id WHERE u.id = " . $id_user));
$admin  = (int) ($u['admin']  ?? 0);
$config = (int) ($u['config'] ?? 0);


// -----------------------------------------------
// Revoke a share (no request involved): super-admin, or config = 1 in the
// OWNING service of the station.

$action = $_POST['action'] ?? '';

if ($action === 'revoquer')
{
    $id_station = (int) ($_POST['id_station'] ?? 0);
    $id_service = (int) ($_POST['id_service'] ?? 0);

    $st = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT id_service FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
    if (!$st) { traite_sortie(true, TEXT_AC_ERR_REQUEST, 404); }

    if (!($admin === 1 || ($config === 1 && (int) $st['id_service'] === $id_service_user)))
    {
        traite_sortie(true, TEXT_AJAX_FORBIDDEN, 403);
    }

    tep_db_query($sql_link,
        "UPDATE " . TABLE_STATION_PARTAGE . " SET actif = 0, date_maj = '" . date('Y-m-d H:i:s') . "', id_user_maj = " . $id_user
        . " WHERE id_station = " . $id_station . " AND id_service = " . $id_service);
    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
         VALUES (" . $id_user . ", 13, 'Station sharing revoked: id_station " . $id_station . " / id_service " . $id_service . "', '" . date('Y-m-d H:i:s') . "')");

    traite_sortie(false, TEXT_DEM_MSG_REVOKED);
}


// -----------------------------------------------
// The request, and the right to handle it

$id_demande = (int) ($_POST['id_demande'] ?? 0);

$d = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_station, id_service_prop, id_service_dem, statut FROM " . TABLE_STATION_DEMANDE . " WHERE id_demande = " . $id_demande));

if (!$d)                          { traite_sortie(true, TEXT_AC_ERR_REQUEST, 404); }
if ((int) $d['statut'] !== 0)     { traite_sortie(true, TEXT_DEM_ERR_CLOSED); }

$autorise = ($admin === 1) || ($config === 1 && (int) $d['id_service_prop'] === $id_service_user);
if (!$autorise)                   { traite_sortie(true, TEXT_STATION_MSG_FORBIDDEN, 403); }


// -----------------------------------------------
// Act

$date = date('Y-m-d H:i:s');

if ($action === 'accorder')
{
    demande_accorder($sql_link, (int) $d['id_station'], (int) $d['id_service_dem'], $id_user);
    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
         VALUES (" . $id_user . ", 13, 'Data access granted: demande " . $id_demande . "', '" . $date . "')");
    traite_sortie(false, TEXT_DEM_MSG_GRANTED);
}
elseif ($action === 'refuser')
{
    demande_refuser($sql_link, $id_demande, $_POST['commentaire'] ?? '', $id_user);
    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
         VALUES (" . $id_user . ", 13, 'Data access refused: demande " . $id_demande . "', '" . $date . "')");
    traite_sortie(false, TEXT_DEM_MSG_REFUSED);
}

traite_sortie(true, TEXT_AC_ERR_REQUEST);
?>
