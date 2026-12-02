<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/admin/process_module_save.php
Purpose : AJAX endpoint — bulk save of the service/module assignments.

Response : JSON { erreur: bool, msg_info: string }

SECURITY — this endpoint changes what every user of every service can
see, so all four checks below are load-bearing:
  1. session + platform manager (admin = 1 or 2)
  2. CSRF token
  3. the accepted POST keys are rebuilt FROM THE DATABASE, never read
     from the request — an unknown or non-root id_module is therefore
     impossible to inject
  4. a module whose code is not deployed (disponible = 0) is forced to 0

Guarding only gestion_modules.php would leave this endpoint open to any
account that can reach the application.
----------------------------------------
*/

// -----------------------------------------------
// Core dependencies — same bootstrap as process_user_save.php, plus
// sessions.php (identity) and module.php.
//
// The session itself is started by config.php, exactly as it is for
// process_user_save.php.

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/gestion_erreur.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/sessions.php');
require('../../function/module.php');

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die(json_encode(['erreur' => true, 'msg_info' => 'Cannot connect to the database.']));

mysqli_query($sql_link, 'SET NAMES UTF8');


// -----------------------------------------------
// Guard : POST only

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_FORBIDDEN]);
    exit;
}


// -----------------------------------------------
// 1. Authentication — platform managers only (admin = 1 or 2).
//    A service administrator (config = 1) is refused.
//
// Identity comes from the SESSION, through the same two functions
// application_top.php uses. `id_user_agent` travels in the form and is
// only used for the audit column below — never to decide who is allowed
// in, since anything in the request is under the caller's control.
//
// A CSRF token alone is NOT authentication: every logged-in account has
// a valid one for its own session.

if (!suiviSession($sql_link))
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_FORBIDDEN]);
    exit;
}

$tab_session     = getAdminInfo($sql_link);
$id_user_session = isset($tab_session['admin_id']) ? (int) $tab_session['admin_id'] : 0;

if ($id_user_session < 1)
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_FORBIDDEN]);
    exit;
}

$admin_query = tep_db_query($sql_link,
    "SELECT admin FROM " . TABLE_USER . " WHERE id = " . (int) $id_user_session
);
$admin_row = tep_db_fetch_array($admin_query);

if (empty($admin_row) || !in_array((int) $admin_row['admin'], [1, 2], true))
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_FORBIDDEN]);
    exit;
}


// -----------------------------------------------
// 2. CSRF — same pattern as process_user_save.php

$csrf_token = $_SESSION['csrf_token'] ?? '';

if (empty($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token']))
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_FORBIDDEN]);
    exit;
}


// -----------------------------------------------
// 3. Rebuild the authoritative key list from the database.
//
// Every service x every assignable module of the catalogue — sub-modules
// included, headings (groupe = 1) excluded. Every accepted checkbox name is
// derived here; the POST is only ever tested with isset() against these
// names. Any extra field in the request is silently ignored.

$service_ids = [];
// Business services only: a virtual service (Visiteur) never holds a
// module, so no checkbox exists for it and no row must be written.
$service_query = tep_db_query($sql_link,
    "SELECT id_service FROM " . TABLE_SERVICE . " WHERE type_service = 1 ORDER BY id_service"
);
while ($service = tep_db_fetch_array($service_query))
{
    $service_ids[] = (int) $service['id_service'];
}

$catalogue = modules_catalogue($sql_link);

if (empty($service_ids) || empty($catalogue))
{
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_KO]);
    exit;
}


// -----------------------------------------------
// 4. Write

$erreur = false;
$date   = date('Y-m-d H:i:s');

mysqli_begin_transaction($sql_link);

foreach ($service_ids as $id_service)
{
    // ---- Pass 1: read the request ----
    // A module whose code is not deployed can never be switched on,
    // whatever the request says. Its checkbox is rendered disabled, so a
    // browser never posts it — but a forged request would.
    $desire = [];

    foreach ($catalogue as $id_module => $module)
    {
        // A heading is not assignable: no checkbox is rendered for it, and no
        // row is written. Skipping it here also keeps a forged POST from
        // creating one.
        if (!empty($module['groupe']))
        {
            continue;
        }

        $key = 'mod_' . $id_service . '_' . $id_module;
        $desire[$id_module] = ($module['disponible'] && isset($_POST[$key])) ? 1 : 0;
    }

    // ---- Pass 2: enforce the tree ----
    // A child under a switched-off parent is stored as 0. The read-time
    // resolution would ignore it anyway, but storing an incoherent state
    // makes the table lie about the configuration — and the next person
    // to read it straight in SQL would be misled.
    foreach ($desire as $id_module => $actif)
    {
        if ($actif === 1
            && module_ancetre_inactif($id_module, $catalogue, $desire))
        {
            $desire[$id_module] = 0;
        }
    }

    // ---- Pass 3: write ----
    foreach ($desire as $id_module => $actif)
    {
        $sql = "INSERT INTO " . TABLE_SERVICE_MODULE . "
                    (id_service, id_module, actif, date_maj, id_user_maj)
                VALUES (" . (int) $id_service . ",
                        " . (int) $id_module  . ",
                        " . (int) $actif      . ",
                        '" . $date . "',
                        " . (int) $id_user_session . ")
                ON DUPLICATE KEY UPDATE
                    actif       = VALUES(actif),
                    date_maj    = VALUES(date_maj),
                    id_user_maj = VALUES(id_user_maj)";

        if (!tep_db_query($sql_link, $sql))
        {
            $erreur = true;
            break 2;
        }
    }
}

if ($erreur)
{
    mysqli_rollback($sql_link);
    echo json_encode(['erreur' => true, 'msg_info' => TEXT_MOD_MSG_KO]);
    exit;
}

mysqli_commit($sql_link);

echo json_encode(['erreur' => false, 'msg_info' => TEXT_MOD_MSG_OK]);
?>
