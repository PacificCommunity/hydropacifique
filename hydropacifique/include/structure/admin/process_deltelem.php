<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
AJAX endpoint — telemetry system deletion
Called by delete_telem() in form_telem_1.php. Receives idTelem (JSON).
The journal lines of the system go with it. A system with linked
stations (telem_abonnement) is refused: unlink them first.

Returns JSON:
  del_telem    : bool
  message_info : string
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
    echo json_encode(['del_telem' => false, 'message_info' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

$dataInfo = json_decode(file_get_contents('php://input'), true);
$idTelem  = (int) ($dataInfo['idTelem'] ?? 0);

$cx = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT id_connexion, id_service, libelle FROM " . TABLE_TELEM_CONNEXION . " WHERE id_connexion = " . $idTelem));

if (!$cx || (!$gestionnaire_plateforme && (int) $cx['id_service'] !== (int) $id_service_user))
{
    echo json_encode(['del_telem' => false, 'message_info' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}

$libelle = html_entity_decode($cx['libelle']);

// Refused while stations are linked to it — unlink them first (station form, Telemetry tab)
$abo = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT COUNT(*) AS n FROM " . TABLE_TELEM_ABONNEMENT . " WHERE id_connexion = " . $idTelem));
if ((int) $abo['n'] > 0)
{
    echo json_encode(['del_telem' => false, 'message_info' => sprintf(TEXT_TELEM_DEL_ERR_LINKED, htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8'), (int) $abo['n'])]);
    exit;
}

tep_db_query($sql_link, "DELETE FROM " . TABLE_TELEM_JOURNAL   . " WHERE id_connexion = " . $idTelem);
tep_db_query($sql_link, "DELETE FROM " . TABLE_TELEM_CONNEXION . " WHERE id_connexion = " . $idTelem);

tep_db_query($sql_link,
    "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
     VALUES (" . (int) $id_user . ", " . telem_type_action($sql_link) . ", '" . mysqli_real_escape_string($sql_link, TEXT_TELEM_DEL_ACTION_LOG . ' ' . $libelle) . "', '" . date('Y-m-d H:i:s') . "')");

echo json_encode([
    'del_telem'    => true,
    'message_info' => sprintf(TEXT_TELEM_DEL_OK, htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8')),
]);
?>
