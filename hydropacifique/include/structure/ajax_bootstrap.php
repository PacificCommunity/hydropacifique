<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/ajax_bootstrap.php
Purpose : Identity and rights for the AJAX endpoints (process_*.php),
          which do not load application_top.php.

Gives every endpoint the same variables the pages get:
    $id_user, $id_service_user, $admin,
    $gestion_data, $parametre, $config, $visual_data,
    $modules_actif
all read SERVER SIDE. An endpoint must never take a right or an identity
from its payload.

Usage — in the endpoint, after $sql_link is open and the language file
is loaded:
    require('../ajax_bootstrap.php');
Then, as needed:
    station_guard_ajax($sql_link, $id_station);          // read
    station_guard_ajax($sql_link, $id_station, true);    // write
    module_guard_ajax('SG_GAUGING');

No session, or unknown user → HTTP 403 with the JSON error envelope, and
stop. No redirect: a redirect inside an XHR response means nothing.

Paths are relative to include/structure/<dir>/ — where every process_*.php
lives.
----------------------------------------
*/

if (!function_exists('suiviSession'))   { require(__DIR__ . '/../function/sessions.php'); }
if (!function_exists('charge_modules')) { require(__DIR__ . '/../function/module.php'); }
if (!function_exists('station_niveau')) { require(__DIR__ . '/../function/station_acces.php'); }

if (!function_exists('ajax_bootstrap_refus'))
{
    function ajax_bootstrap_refus($sql_link)
    {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'erreur'   => true,
            'msg_info' => defined('TEXT_AC_ERR_REQUEST') ? TEXT_AC_ERR_REQUEST : 'Not authenticated.',
        ]);
        tep_db_close($sql_link);
        exit;
    }
}

if (!suiviSession($sql_link))
{
    ajax_bootstrap_refus($sql_link);
}

$tab_session     = getAdminInfo($sql_link);
$id_user         = (int) ($tab_session['admin_id']  ?? 0);
$id_service_user = (int) ($tab_session['id_service'] ?? 0);

if ($id_user < 1)
{
    ajax_bootstrap_refus($sql_link);
}

$row = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT u.admin, a.gestion_data, a.parametre, a.config
       FROM " . TABLE_USER . " u
       LEFT JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id
      WHERE u.id = " . $id_user));

$admin        = (int) ($row['admin']        ?? 0);
$gestion_data = (int) ($row['gestion_data'] ?? 0);
$parametre    = (int) ($row['parametre']    ?? 0);
$config       = (int) ($row['config']       ?? 0);
$visual_data  = 1;

// The super-administrator holds every right whatever ad_user_acces says —
// same rule as the pages (application_top.php).
if ($admin === 1)
{
    $gestion_data = 2;
    $parametre    = 1;
    $config       = 1;
}

$modules_actif = charge_modules($sql_link, $id_service_user, $admin);
?>
