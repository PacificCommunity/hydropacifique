<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_station_partage_save.php
Purpose : AJAX endpoint — saves which services may READ this station
          (ad_station_partage). Called by form_station_partage.php.

Receives (multipart POST): id_station, partage_<id_service> = 1 for every
checked service. Unchecked services are absent from the POST.

Response: JSON { erreur: bool, msg_info: string }

Security — all server side:
  1. valid session (suiviSession), identity from the session;
  2. caller is the super-admin, OR config = 1 in the OWNING service of
     the station (station_geree + config) — a service administrator
     shares his own stations only;
  3. the accepted keys are rebuilt from the database: business services
     other than the owner. Anything else in the POST is ignored, so a
     share can never target the owner itself, a virtual service, or an
     unknown id.
A removed share is stored as actif = 0 (history kept), never deleted.
----------------------------------------
*/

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

function partage_sortie($erreur, $msg, $code = 200)
{
    http_response_code($code);
    echo json_encode(['erreur' => $erreur, 'msg_info' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
{
    partage_sortie(true, TEXT_AC_ERR_REQUEST, 405);
}


// -----------------------------------------------
// 1. Identity

if (!suiviSession($sql_link))
{
    partage_sortie(true, TEXT_AC_ERR_REQUEST, 403);
}

$tab_session     = getAdminInfo($sql_link);
$id_user         = (int) ($tab_session['admin_id']  ?? 0);
$id_service_user = (int) ($tab_session['id_service'] ?? 0);

$row = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT u.admin, a.config FROM " . TABLE_USER . " u"
    . " LEFT JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id"
    . " WHERE u.id = " . $id_user));
$admin  = (int) ($row['admin']  ?? 0);
$config = (int) ($row['config'] ?? 0);


// -----------------------------------------------
// 2. Right on this station

$id_station = (int) ($_POST['id_station'] ?? 0);

$st = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_service FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));

if (!$st)
{
    partage_sortie(true, TEXT_AC_ERR_REQUEST, 404);
}

$id_service_owner = (int) $st['id_service'];

$autorise = ($admin === 1)
         || ($config === 1 && $id_service_owner === $id_service_user);

if (!$autorise)
{
    partage_sortie(true, TEXT_STATION_MSG_FORBIDDEN, 403);
}


// -----------------------------------------------
// 3. Accepted beneficiaries — rebuilt from the database

$candidats = [];
$q = tep_db_query($sql_link,
    "SELECT id_service FROM " . TABLE_SERVICE
    . " WHERE type_service = 1 AND id_service <> " . $id_service_owner);
while ($r = tep_db_fetch_array($q))
{
    $candidats[] = (int) $r['id_service'];
}


// -----------------------------------------------
// 4. Write — one upsert per candidate, inside a transaction

$date     = date('Y-m-d H:i:s');
$accordes = [];   // services newly granted → close their requests, notify
mysqli_begin_transaction($sql_link);

foreach ($candidats as $id_svc)
{
    $actif = isset($_POST['partage_' . $id_svc]) ? 1 : 0;

    if ($actif === 1)
    {
        $avant = tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT actif FROM " . TABLE_STATION_PARTAGE
            . " WHERE id_station = " . $id_station . " AND id_service = " . $id_svc));
        if (!$avant || (int) $avant['actif'] === 0) { $accordes[] = $id_svc; }
    }

    // No row yet and nothing to grant: leave the table clean
    if ($actif === 0)
    {
        $exist = tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT actif FROM " . TABLE_STATION_PARTAGE
            . " WHERE id_station = " . $id_station . " AND id_service = " . $id_svc));
        if (!$exist || (int) $exist['actif'] === 0) { continue; }
    }

    $ok = tep_db_query($sql_link,
        "INSERT INTO " . TABLE_STATION_PARTAGE . " (id_station, id_service, actif, date_maj, id_user_maj)
         VALUES (" . $id_station . ", " . $id_svc . ", " . $actif . ", '" . $date . "', " . $id_user . ")
         ON DUPLICATE KEY UPDATE actif = VALUES(actif), date_maj = VALUES(date_maj), id_user_maj = VALUES(id_user_maj)");

    if (!$ok)
    {
        mysqli_rollback($sql_link);
        partage_sortie(true, TEXT_STATION_SHARE_MSG_KO);
    }
}

// A share just granted closes the open requests of that service for this
// station and tells the requesters (station_demande.php).
foreach ($accordes as $id_svc)
{
    demande_accorder($sql_link, $id_station, $id_svc, $id_user);
}

mysqli_commit($sql_link);

// Audit trail
tep_db_query($sql_link,
    "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
     VALUES (" . $id_user . ", 13, 'Station sharing updated: id_station " . $id_station . "', '" . $date . "')");

partage_sortie(false, TEXT_STATION_SHARE_MSG_OK);
?>
