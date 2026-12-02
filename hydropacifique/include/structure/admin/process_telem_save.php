<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
AJAX endpoint — telemetry systems bulk save
Called by saveTelem() in gestion_telem.php (multipart POST of the form).

  1. Update every existing row in scope: label, URL, login, active flag;
     password only when a new one was typed (blank = keep).
  2. Insert a new row when new_tl_libelle is not empty.
  3. Log the action to TABLE_ACTIONS.

Rules:
  - label unique within a service, URL and login required;
  - a service administrator only writes rows of their own service;
  - the driver of an existing row never changes;
  - passwords are encrypted with telem_chiffre() (key: TELEM_CLE).

Returns JSON:
  erreur   : bool
  msg_info : string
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

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die('Cannot connect to the database');
mysqli_query($sql_link, 'SET NAMES utf8mb4');

require('../ajax_bootstrap.php');
module_guard_ajax('TELEM');   // 403 if the module is off for this service

$gestionnaire_plateforme = in_array((int) $admin, [1, 2], true);

if (!$gestionnaire_plateforme && (int) $config !== 1)
{
    http_response_code(403);
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

if (!defined('TELEM_CLE') || TELEM_CLE === '')
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_TELEM_MSG_NO_KEY]);
    exit;
}

$msg_info_send = '';
$erreur        = false;
$today_us      = date('Y-m-d H:i:s');

// Drivers available — the id posted for a new row must be one of them
$pilotes = [];
$q = tep_db_query($sql_link, "SELECT id_pilote FROM " . TABLE_TELEM_PILOTE . " WHERE disponible = 1");
while ($r = tep_db_fetch_array($q)) { $pilotes[] = (int) $r['id_pilote']; }

// Services the caller may write to
$services = [];
$q = tep_db_query($sql_link,
    "SELECT id_service FROM " . TABLE_SERVICE
    . ($gestionnaire_plateforme ? "" : " WHERE id_service = " . (int) $id_service_user));
while ($r = tep_db_fetch_array($q)) { $services[] = (int) $r['id_service']; }


// -----------------------------------------------
// Validation shared by update and insert
function telem_valide_ligne($sql_link, $libelle, $url, $login, $id_service, $id_exclu, &$msg)
{
    $ok = true;

    if ($libelle === '') { $ok = false; $msg .= TEXT_TELEM_SAVE_ERR_LIBELLE . "<br>"; }
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL))
    {
        $ok = false; $msg .= TEXT_TELEM_SAVE_ERR_URL . " : " . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "<br>";
    }
    if ($login === '')   { $ok = false; $msg .= TEXT_TELEM_SAVE_ERR_LOGIN . " : " . htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8') . "<br>"; }

    if ($libelle !== '')
    {
        $dup = tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT EXISTS (SELECT 1 FROM " . TABLE_TELEM_CONNEXION . "
                             WHERE libelle = '" . $libelle . "'
                               AND id_service = " . (int) $id_service . "
                               AND id_connexion != " . (int) $id_exclu . " LIMIT 1) AS e"));
        if ((int) $dup['e'] === 1)
        {
            $ok = false; $msg .= TEXT_TELEM_SAVE_ERR_DUP . " : " . htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8') . "<br>";
        }
    }
    return $ok;
}


tep_db_query($sql_link, "START TRANSACTION");

try
{
    // ---- 1. Update existing rows ----

    $cx_query = tep_db_query($sql_link,
        "SELECT id_connexion, id_service FROM " . TABLE_TELEM_CONNEXION);

    while ($cx = tep_db_fetch_array($cx_query))
    {
        $id         = (int) $cx['id_connexion'];
        $id_service = (int) $cx['id_service'];

        if (!isset($_POST['tl_libelle_' . $id]))      { continue; }   // not on screen
        if (!in_array($id_service, $services, true))  { continue; }   // out of scope

        $libelle  = post_secure($sql_link, $_POST['tl_libelle_' . $id]);
        $url      = post_secure($sql_link, trim($_POST['tl_url_'   . $id]));
        $login    = post_secure($sql_link, trim($_POST['tl_login_' . $id]));
        $actif    = isset($_POST['tl_actif_' . $id]) ? 1 : 0;
        $password = (string) ($_POST['tl_password_' . $id] ?? '');   // raw: encrypted, never put in SQL as is

        $msg_ligne = '';
        if (!telem_valide_ligne($sql_link, $libelle, $url, $login, $id_service, $id, $msg_ligne))
        {
            $erreur = true; $msg_info_send .= $msg_ligne;
            continue;
        }

        $set_mdp = ($password !== '')
            ? ", mot_de_passe = '" . mysqli_real_escape_string($sql_link, telem_chiffre($password)) . "'"
            : "";

        tep_db_query($sql_link,
            "UPDATE " . TABLE_TELEM_CONNEXION . "
                SET libelle = '" . $libelle . "',
                    url     = '" . $url     . "',
                    login   = '" . $login   . "',
                    actif   = "  . $actif   . $set_mdp . ",
                    date_maj    = '" . $today_us . "',
                    id_user_maj = "  . (int) $id_user . "
              WHERE id_connexion = " . $id);
    }


    // ---- 2. Insert a new row ----

    if (tep_not_null($_POST['new_tl_libelle'] ?? ''))
    {
        $libelle    = post_secure($sql_link, $_POST['new_tl_libelle']);
        $url        = post_secure($sql_link, trim($_POST['new_tl_url']   ?? ''));
        $login      = post_secure($sql_link, trim($_POST['new_tl_login'] ?? ''));
        $password   = (string) ($_POST['new_tl_password'] ?? '');
        $actif      = isset($_POST['new_tl_actif']) ? 1 : 0;
        $id_pilote  = (int) ($_POST['new_tl_pilote'] ?? 0);
        $id_service = $gestionnaire_plateforme
            ? (int) ($_POST['new_tl_service'] ?? $id_service_user)
            : (int) $id_service_user;

        $msg_ligne = '';
        $ok = telem_valide_ligne($sql_link, $libelle, $url, $login, $id_service, 0, $msg_ligne);

        if (!in_array($id_pilote, $pilotes, true))    { $ok = false; $msg_ligne .= TEXT_TELEM_SAVE_ERR_PILOTE  . "<br>"; }
        if (!in_array($id_service, $services, true))  { $ok = false; $msg_ligne .= TEXT_TELEM_SAVE_ERR_SERVICE . "<br>"; }
        if ($password === '')                         { $ok = false; $msg_ligne .= TEXT_TELEM_SAVE_ERR_PASSWORD . "<br>"; }

        if ($ok)
        {
            tep_db_query($sql_link,
                "INSERT INTO " . TABLE_TELEM_CONNEXION . "
                    (id_pilote, id_service, libelle, url, login, mot_de_passe, actif, date_maj, id_user_maj)
                 VALUES
                    (" . $id_pilote . ", " . $id_service . ", '" . $libelle . "', '" . $url . "', '" . $login . "', '"
                       . mysqli_real_escape_string($sql_link, telem_chiffre($password)) . "', "
                       . $actif . ", '" . $today_us . "', " . (int) $id_user . ")");
        }
        else
        {
            $erreur = true; $msg_info_send .= $msg_ligne;
        }
    }


    // ---- 3. Commit or rollback ----

    if ($erreur)
    {
        tep_db_query($sql_link, "ROLLBACK");
    }
    else
    {
        tep_db_query($sql_link,
            "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
             VALUES (" . (int) $id_user . ", " . telem_type_action($sql_link) . ", '" . TEXT_TELEM_SAVE_ACTION_LOG . "', '" . $today_us . "')");

        tep_db_query($sql_link, "COMMIT");
        $msg_info_send = TEXT_TELEM_SAVE_OK;
    }
}
catch (Exception $e)
{
    tep_db_query($sql_link, "ROLLBACK");
    $msg_info_send = TEXT_TELEM_SAVE_ERR_WRITE . "<br>" . $e->getMessage();
    $erreur        = true;
}


echo json_encode([
    'erreur'   => $erreur,
    'msg_info' => $msg_info_send,
]);
?>
