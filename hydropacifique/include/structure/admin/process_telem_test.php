<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
AJAX endpoint — telemetry system connection test
Called by test_telem() in form_telem_1.php. Receives idTelem (JSON).

Loads the row (scope checked), decrypts the password, loads the driver
and calls telem_<code>_tester(). The outcome is written to the journal
so the table's "last run" column reflects it.

Returns JSON:
  ok      : bool
  message : string
----------------------------------------
*/

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/telem.php');

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die('Cannot connect to the database');
mysqli_query($sql_link, 'SET NAMES utf8mb4');

require('../ajax_bootstrap.php');
module_guard_ajax('TELEM');   // 403 if the module is off for this service

$gestionnaire_plateforme = in_array((int) $admin, [1, 2], true);

if (!$gestionnaire_plateforme && (int) $config !== 1)
{
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

$dataInfo = json_decode(file_get_contents('php://input'), true);
$idTelem  = (int) ($dataInfo['idTelem'] ?? 0);

$cx = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT c.id_connexion, c.id_service, c.url, c.login, c.mot_de_passe, c.parametres, p.code
       FROM " . TABLE_TELEM_CONNEXION . " c
       JOIN " . TABLE_TELEM_PILOTE . " p ON p.id_pilote = c.id_pilote
      WHERE c.id_connexion = " . $idTelem));

if (!$cx || (!$gestionnaire_plateforme && (int) $cx['id_service'] !== (int) $id_service_user))
{
    echo json_encode(['ok' => false, 'message' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

if (!telem_charge_pilote($cx['code']))
{
    echo json_encode(['ok' => false, 'message' => TEXT_TELEM_TEST_ERR_PILOTE]);
    exit;
}

$connexion = [
    'url'          => html_entity_decode($cx['url']),
    'login'        => html_entity_decode($cx['login']),
    'mot_de_passe' => telem_dechiffre($cx['mot_de_passe']),
    'parametres'   => $cx['parametres'] !== null ? json_decode($cx['parametres'], true) : [],
];

if ($connexion['mot_de_passe'] === '')
{
    // Stored password unreadable (key changed?) — say so rather than
    // sending an empty password to the remote system.
    $res = ['ok' => false, 'message' => TEXT_TELEM_TEST_ERR_KEY];
}
else
{
    $fn  = 'telem_' . $cx['code'] . '_tester';
    $res = $fn($connexion);
}

telem_journal($sql_link, $idTelem, $res['ok'] ? 'ok' : 'erreur', TEXT_TELEM_JOURNAL_TEST . ' — ' . $res['message']);

echo json_encode([
    'ok'      => (bool) $res['ok'],
    'message' => $res['message'],
]);
?>
