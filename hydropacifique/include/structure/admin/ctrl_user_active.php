<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Bulk user active/inactive toggle — included by list_users.php on POST.
Iterates over the non-admin users IN THE CALLER'S PERIMETER and sets
active=1 or active=0 based on whether the matching checkbox was submitted.

The perimeter matters: list_users.php only renders the accounts the caller
manages, so an account outside it has no checkbox in the POST — looping
over every account would switch it off. A service administrator touches
his service only; a platform manager (admin = 1 or 2) every account.
----------------------------------------
*/

$action        = true;
$action_result = true;
$message_action = '';

$user_query = tep_db_query($sql_link,
    "SELECT DISTINCT id FROM " . TABLE_USER . " WHERE admin = 0"
    . (in_array((int) ($admin ?? 0), [1, 2], true)
        ? ""
        : " AND id_service = " . (int) ($id_service_user ?? 0))
    . " ORDER BY login");
while ($user = tep_db_fetch_array($user_query))
{
    $active = isset($_POST['active_' . $user['id']]) ? 1 : 0;
    tep_db_query($sql_link,
        "UPDATE " . TABLE_USER . " SET active='" . $active . "' WHERE id=" . $user['id']);
}

$message_action = TEXT_US_ACTIVE_MSG_OK;

// Log the action
$today_us   = date('Y-m-d H:i:s');
$type_action = 31;
$info_action = "User access settings updated";
tep_db_query($sql_link,
    "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure)
     VALUES (" . $id_user . ",'" . $type_action . "','" . $info_action . "','" . $today_us . "')");
