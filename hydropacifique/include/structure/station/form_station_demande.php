<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/form_station_demande.php
Purpose : "Request data access" block, shown under the read-only sheet of
          a station the user can only SEE (level 0). Posts to
          process_station_demande.php, which stores the request and mails
          the owning service's administrators.

Expects: $sql_link, $id_station, $id_service (owner), $id_service_user,
$from_name (owner service name).
----------------------------------------
*/

// Pending request of my service for this station?
$dem = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT date_demande FROM " . TABLE_STATION_DEMANDE
    . " WHERE id_station = " . (int) $id_station . " AND id_service_dem = " . (int) $id_service_user . " AND statut = 0 LIMIT 1"));

// Does the owning service have an administrator to receive it?
$adm = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT COUNT(*) AS n FROM " . TABLE_USER . " u JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id
      WHERE u.id_service = " . (int) $id_service . " AND a.config = 1 AND u.active = 1 AND u.admin <> 1"));

// Folded by default; shown by the link of the Links box, or straight away
// when a request is already pending (the user should see its status).
// ...or when the page was opened with ?demande=1 (link from the map popup).
$demande_ouverte = $dem || (isset($_GET['demande']) && (int) $_GET['demande'] === 1);

echo "<div id='bloc_demande' style='clear:both;position:relative;width:700px;margin:10px 0 16px;padding:15px;border:1px solid #176B87;border-radius:4px;background:#fff;"
   . ($demande_ouverte ? "" : "display:none;") . "'>";
    // Close: folds the block; the link in the Links box reopens it
    echo "<a href='#' onclick=\"document.getElementById('bloc_demande').style.display='none'; return false;\""
       . " title='" . TEXT_STATION_REQ_CLOSE . "'"
       . " style='position:absolute;top:8px;right:12px;font-size:18px;line-height:1;color:#888;text-decoration:none;'>&times;</a>";
    echo "<h2 style='margin:0 0 8px;color:#176B87;'>" . TEXT_STATION_REQ_TITLE . "</h2>";
    echo "<p style='margin:0 0 12px;font-size:12px;color:#555;'>"
       . sprintf(TEXT_STATION_REQ_NOTE, htmlspecialchars($from_name, ENT_QUOTES)) . "</p>";

    if ($dem)
    {
        echo "<p style='margin:0;font-size:13px;color:#09886d;'>"
           . sprintf(TEXT_STATION_REQ_PENDING, substr($dem['date_demande'], 0, 10)) . "</p>";
    }
    elseif ((int) $adm['n'] < 1)
    {
        echo "<p style='margin:0;font-size:13px;color:#930000;'>" . TEXT_STATION_REQ_NO_ADMIN . "</p>";
    }
    else
    {
        echo "<textarea id='demande_motif' style='width:100%;height:70px;box-sizing:border-box;' placeholder='" . TEXT_STATION_REQ_MOTIF_PH . "'></textarea>";
        echo "<p style='margin:10px 0 0;'>";
            echo "<input type='button' class='button' id='button_demande' value='" . TEXT_STATION_REQ_SEND . "'"
               . " onclick='envoyerDemande(" . (int) $id_station . ");'>";
            echo "<span id='demande_info' style='margin-left:16px;font-size:12px;'></span>";
        echo "</p>";
    }
echo "</div>";
?>
<script>
    function afficherDemande()
    {
        var b = document.getElementById('bloc_demande');
        b.style.display = 'block';
        b.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        var m = document.getElementById('demande_motif');
        if (m) { m.focus(); }
    }

    function envoyerDemande(idStation)
    {
        var info  = document.getElementById('demande_info');
        var motif = document.getElementById('demande_motif');
        var btn   = document.getElementById('button_demande');
        var fd    = new FormData();
        fd.append('id_station', idStation);
        fd.append('motif', motif.value);

        info.style.color = '#666'; info.textContent = '...';
        btn.disabled = true;

        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'include/structure/station/process_station_demande.php', true);
        xhr.onreadystatechange = function ()
        {
            if (xhr.readyState !== 4) { return; }
            try
            {
                var r = JSON.parse(xhr.responseText);
                info.style.color = r.erreur ? '#930000' : '#09886d';
                info.textContent = r.msg_info;
                if (r.erreur) { btn.disabled = false; }
            }
            catch (e) { info.style.color = '#930000'; info.textContent = 'Server error ' + xhr.status; btn.disabled = false; }
        };
        xhr.send(fd);
    }
</script>
