<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/process_station_demande.php
Purpose : AJAX endpoint — a user asks the owning service for read access
          to a station he can only see (level 0: service VISIBLE).

Receives (multipart POST): id_station, motif
Response: JSON { erreur: bool, msg_info: string }

Rules (spec v5):
  - valid session; the caller must be at level 0 on the station — not
    his own, not already readable, not hidden;
  - motif required;
  - one open request per (station, requesting service) at a time;
  - the request is stored (ad_station_demande, statut 0), then mailed to
    the administrators (config = 1) of the owning service, copy to the
    requester, with a link to the station sheet where the Share tab is.
    Reply-To is the requester's address. If the mail fails, the request
    stays in base and the user is told.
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

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die(json_encode(['erreur' => true, 'msg_info' => 'Cannot connect to the database.']));
mysqli_query($sql_link, 'SET NAMES UTF8');

function demande_sortie($erreur, $msg, $code = 200)
{
    http_response_code($code);
    echo json_encode(['erreur' => $erreur, 'msg_info' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')      { demande_sortie(true, TEXT_AC_ERR_REQUEST, 405); }
if (!suiviSession($sql_link))                    { demande_sortie(true, TEXT_AC_ERR_REQUEST, 403); }

$tab_session     = getAdminInfo($sql_link);
$id_user         = (int) ($tab_session['admin_id']  ?? 0);
$id_service_user = (int) ($tab_session['id_service'] ?? 0);

$u = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT login, nom, prenom, email, admin FROM " . TABLE_USER . " WHERE id = " . $id_user));
if (!$u) { demande_sortie(true, TEXT_AC_ERR_REQUEST, 403); }
$admin = (int) $u['admin'];


// -----------------------------------------------
// Station and level

$id_station = (int) ($_POST['id_station'] ?? 0);
$motif      = trim(strip_tags($_POST['motif'] ?? ''));

if ($motif === '')
{
    demande_sortie(true, TEXT_STATION_REQ_ERR_MOTIF);
}

if (station_niveau($sql_link, $id_station) !== 0)
{
    // Own station, already readable, or hidden: nothing to ask for
    demande_sortie(true, TEXT_STATION_REQ_ERR_LEVEL, 403);
}

$st = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT s.id_service, s.nom_station, s.code_station, sv.name AS service_name
       FROM " . TABLE_STATION . " s JOIN " . TABLE_SERVICE . " sv ON sv.id_service = s.id_service
      WHERE s.id_station = " . $id_station));
$id_service_prop = (int) $st['id_service'];


// -----------------------------------------------
// One open request per (station, requesting service)

$ouverte = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_demande FROM " . TABLE_STATION_DEMANDE
    . " WHERE id_station = " . $id_station . " AND id_service_dem = " . $id_service_user . " AND statut = 0 LIMIT 1"));
if ($ouverte)
{
    demande_sortie(true, TEXT_STATION_REQ_ERR_DUP);
}


// -----------------------------------------------
// Recipients: the accounts of the owning service flagged contact_partage
// (config = 1); none flagged → every config = 1 account of the service.

$dest = [];
foreach ([" AND u.contact_partage = 1", ""] as $flag)
{
    $q = tep_db_query($sql_link,
        "SELECT u.email FROM " . TABLE_USER . " u
           JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id
          WHERE u.id_service = " . $id_service_prop . " AND a.config = 1 AND u.active = 1 AND u.admin <> 1" . $flag);
    while ($r = tep_db_fetch_array($q))
    {
        if (filter_var($r['email'], FILTER_VALIDATE_EMAIL)) { $dest[] = $r['email']; }
    }
    if (!empty($dest)) { break; }
}
if (empty($dest))
{
    demande_sortie(true, TEXT_STATION_REQ_ERR_NO_ADMIN);
}


// -----------------------------------------------
// Store

$date       = date('Y-m-d H:i:s');
$motif_sql  = mysqli_real_escape_string($sql_link, $motif);
$sv_dem     = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT name FROM " . TABLE_SERVICE . " WHERE id_service = " . $id_service_user));

tep_db_query($sql_link,
    "INSERT INTO " . TABLE_STATION_DEMANDE
    . " (id_station, id_service_prop, id_service_dem, id_user_dem, motif, statut, date_demande)
       VALUES (" . $id_station . ", " . $id_service_prop . ", " . $id_service_user . ", " . $id_user . ", '" . $motif_sql . "', 0, '" . $date . "')");

tep_db_query($sql_link,
    "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
     VALUES (" . $id_user . ", 13, 'Data access requested: id_station " . $id_station . "', '" . $date . "')");


// -----------------------------------------------
// Mail

$station_lib = htmlspecialchars($st['code_station'] . ' - ' . $st['nom_station'], ENT_QUOTES);
$demandeur   = htmlspecialchars(trim($u['prenom'] . ' ' . $u['nom']) . ' (' . $u['login'] . ')', ENT_QUOTES);
$lien        = HTTP_SERVER . 'modif_station.php?ref=' . $id_station;

$corps = "<p style='margin:0 0 16px;'>" . TEXT_MAIL_HP_HELLO . "</p>"
       . "<p style='margin:0 0 6px;'>" . sprintf(TEXT_STATION_REQ_MAIL_BODY,
              "<b>" . $demandeur . "</b>",
              "<b>" . htmlspecialchars($sv_dem['name'] ?? '', ENT_QUOTES) . "</b>",
              "<b>" . $station_lib . "</b>") . "</p>"
       . "<p style='margin:0 0 6px;'><a href='mailto:" . htmlspecialchars($u['email'], ENT_QUOTES) . "'>" . htmlspecialchars($u['email'], ENT_QUOTES) . "</a></p>"
       . "<p style='margin:16px auto 0;max-width:600px;padding:12px;background:#f5f5f5;border-left:3px solid #999;font-size:16px;text-align:left;'>"
       . nl2br(htmlspecialchars($motif, ENT_QUOTES)) . "</p>"
       . "<p style='margin:16px 0 0;font-size:16px;color:#666;'>" . TEXT_STATION_REQ_MAIL_HOWTO . "</p>";

$html  = mail_hp_gabarit(TEXT_STATION_REQ_MAIL_TITLE, $station_lib, $corps, $lien, TEXT_STATION_REQ_MAIL_LINK);
$sujet = sprintf(TEXT_STATION_REQ_MAIL_SUBJECT, TITRE_SITE, $st['code_station']);

$ok = mail_hp_envoi($dest, $sujet, $html, [$u['email']], $u['email']);

demande_sortie(false, $ok ? TEXT_STATION_REQ_MSG_OK : TEXT_STATION_REQ_MSG_OK_NOMAIL);
?>
