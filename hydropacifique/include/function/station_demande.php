<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/function/station_demande.php
Purpose : Granting / refusing data-access requests (ad_station_demande),
          shared by process_station_partage_save.php (a share ticked in
          the station sheet) and process_demande_traite.php (the
          "Demandes d'accès" page). Both paths end here, so a request is
          always closed the same way and the requester always gets the
          same mail.

Requires: database, station_acces.php, mail_hp.php, the language file.
----------------------------------------
*/

// Grants read access on $id_station to $id_service_dem: writes the share,
// closes every open request of that service for the station, mails the
// requesters. $id_user = who grants. Returns the number of requests closed.
function demande_accorder($sql_link, $id_station, $id_service_dem, $id_user)
{
    $id_station     = (int) $id_station;
    $id_service_dem = (int) $id_service_dem;
    $id_user        = (int) $id_user;
    $date           = date('Y-m-d H:i:s');

    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_STATION_PARTAGE . " (id_station, id_service, actif, date_maj, id_user_maj)
         VALUES (" . $id_station . ", " . $id_service_dem . ", 1, '" . $date . "', " . $id_user . ")
         ON DUPLICATE KEY UPDATE actif = 1, date_maj = VALUES(date_maj), id_user_maj = VALUES(id_user_maj)");

    $mails = [];
    $q = tep_db_query($sql_link,
        "SELECT u.email FROM " . TABLE_STATION_DEMANDE . " d JOIN " . TABLE_USER . " u ON u.id = d.id_user_dem
          WHERE d.id_station = " . $id_station . " AND d.id_service_dem = " . $id_service_dem . " AND d.statut = 0");
    while ($r = tep_db_fetch_array($q)) { $mails[] = $r['email']; }

    tep_db_query($sql_link,
        "UPDATE " . TABLE_STATION_DEMANDE . " SET statut = 1, id_user_trait = " . $id_user . ", date_trait = '" . $date . "'
          WHERE id_station = " . $id_station . " AND id_service_dem = " . $id_service_dem . " AND statut = 0");

    if (!empty($mails))
    {
        $lib   = demande_station_lib($sql_link, $id_station);
        $corps = "<p style='margin:0 0 16px;'>" . TEXT_MAIL_HP_HELLO . "</p>"
               . "<p style='margin:0;'>" . sprintf(TEXT_STATION_REQ_MAIL_GRANTED_BODY, "<b>" . $lib['html'] . "</b>") . "</p>";
        mail_hp_envoi($mails,
            sprintf(TEXT_STATION_REQ_MAIL_GRANTED_SUBJECT, TITRE_SITE, $lib['code']),
            mail_hp_gabarit(TEXT_STATION_REQ_MAIL_GRANTED_TITLE, $lib['html'], $corps,
                            HTTP_SERVER . 'modif_station.php?ref=' . $id_station, TEXT_STATION_REQ_MAIL_GRANTED_LINK));
    }

    return count($mails);
}


// Refuses ONE request, with an optional comment sent to the requester.
function demande_refuser($sql_link, $id_demande, $commentaire, $id_user)
{
    $id_demande = (int) $id_demande;
    $date       = date('Y-m-d H:i:s');
    $com        = trim(strip_tags($commentaire));

    $d = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT d.id_station, u.email FROM " . TABLE_STATION_DEMANDE . " d JOIN " . TABLE_USER . " u ON u.id = d.id_user_dem
          WHERE d.id_demande = " . $id_demande . " AND d.statut = 0"));
    if (!$d) { return false; }

    tep_db_query($sql_link,
        "UPDATE " . TABLE_STATION_DEMANDE
        . " SET statut = 2, commentaire = " . ($com !== '' ? "'" . mysqli_real_escape_string($sql_link, $com) . "'" : "NULL")
        . ", id_user_trait = " . (int) $id_user . ", date_trait = '" . $date . "'
          WHERE id_demande = " . $id_demande);

    $lib   = demande_station_lib($sql_link, (int) $d['id_station']);
    $corps = "<p style='margin:0 0 16px;'>" . TEXT_MAIL_HP_HELLO . "</p>"
           . "<p style='margin:0;'>" . sprintf(TEXT_STATION_REQ_MAIL_REFUSED_BODY, "<b>" . $lib['html'] . "</b>") . "</p>"
           . ($com !== '' ? "<p style='margin:16px auto 0;max-width:600px;padding:12px;background:#f5f5f5;border-left:3px solid #999;font-size:16px;text-align:left;'>"
                            . nl2br(htmlspecialchars($com, ENT_QUOTES)) . "</p>" : "");
    mail_hp_envoi([$d['email']],
        sprintf(TEXT_STATION_REQ_MAIL_REFUSED_SUBJECT, TITRE_SITE, $lib['code']),
        mail_hp_gabarit(TEXT_STATION_REQ_MAIL_REFUSED_TITLE, $lib['html'], $corps));

    return true;
}


function demande_station_lib($sql_link, $id_station)
{
    $st = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT code_station, nom_station FROM " . TABLE_STATION . " WHERE id_station = " . (int) $id_station));
    return [
        'code' => $st['code_station'] ?? '',
        'html' => htmlspecialchars(($st['code_station'] ?? '') . ' - ' . ($st['nom_station'] ?? ''), ENT_QUOTES),
    ];
}


// Open requests received by a service (or every service for the super-admin).
function demandes_en_attente($sql_link, $id_service, $admin)
{
    $where = ((int) $admin === 1) ? "" : " AND id_service_prop = " . (int) $id_service;
    $r = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT COUNT(*) AS n FROM " . TABLE_STATION_DEMANDE . " WHERE statut = 0" . $where));
    return (int) ($r['n'] ?? 0);
}
?>
