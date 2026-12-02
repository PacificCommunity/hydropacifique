<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
Telemetry systems configuration page — lists and edits telem_connexion
records (one remote account per service). Save, test and delete are
handled via AJAX endpoints:
  - process_telem_save.php : bulk save (triggered by the Save button)
  - process_telem_test.php : connection test on one saved row
  - process_deltelem.php   : single-row delete
  - process_tab_telem.php  : re-renders the table (on load and after
                             every successful save/test/delete)
Access: config = 1 (page declared in ad_autorisation with module TELEM).
A service administrator sees the systems of their own service; the
platform managers (admin = 1 or 2) see every service.
----------------------------------------
*/

require('include/application_top.php');

require(DIR_WS_STRUCTURE . 'header_web.php');

echo "<body>";

    echo "<div id='contenu_info' style='display:none;'></div>";

    require(DIR_WS_STRUCTURE . 'block_wait.php');

    require(DIR_WS_STRUCTURE . 'header.php');
    include(DIR_WS_BOX       . 'nav_accueil.php');

    echo "<div id='contour_general'>";
        echo "<div id='contenu_centre'>";
            echo "<div id='contenu_box2'>";

                echo "<form name='formTelem' id='formTelem'>";

                    echo "<h1>";

                        echo "<p style='float:left;margin-right:25px;'>";
                            echo "<span>" . TEXT_TELEM_PAGE_TITLE . "</span>";
                        echo "</p>";

                        echo button_return('gestion.php');

                        echo "<input class='button' name='button_save' id='button_save'"
                                . " style='float:right;margin-right:20px;'"
                                . " value='" . TEXT_TELEM_SAVE . "'"
                                . " onclick='saveTelem(event);' />";

                    echo "</h1>";

                    echo "<div id='onglet'>";
                        echo "<ul id='menu_onglet'>";
                            echo "<li id='onglet-0' class='actif'>" . TEXT_TELEM_TAB_LABEL . "</li>\n";
                        echo "</ul>";

                        echo "<div id='contenu-0' class='contenu'>";
                            require(DIR_WS_ADMIN . 'form_telem_1.php');
                        echo "</div>";
                    echo "</div>";

                echo "</form>\n";

            echo "<hr>";
            echo "</div>";
        echo "<hr>";
        echo "</div>";
    echo "<hr>";
    echo "</div>";

require('include/application_bottom.php');

echo "</body>";
echo "</html>";
?>

<script>

    var boxWait     = document.getElementById('box_wait');
    var contenuInfo = document.getElementById('contenu_info');

    // Shows the feedback bar — green on success, red on error
    function infoTelem(message, erreur)
    {
        contenuInfo.innerHTML     = message;
        contenuInfo.style.border  = erreur ? '2px solid #930000' : '2px solid #09886d';
        contenuInfo.style.display = 'block';
    }

    // -----------------------------------------------
    // saveTelem(event)
    // Submits the whole form to the bulk-save endpoint, then refreshes
    // the table.
    function saveTelem(event)
    {
        event.preventDefault();
        boxWait.style.display = 'block';

        var formTelem = new FormData(document.getElementById('formTelem'));

        var xhr = new XMLHttpRequest();
        xhr.open("POST", "include/structure/admin/process_telem_save.php", true);

        xhr.onreadystatechange = function()
        {
            if (xhr.readyState === 4)
            {
                boxWait.style.display = 'none';

                if (xhr.status === 200)
                {
                    var r = JSON.parse(xhr.responseText);
                    infoTelem(r['msg_info'], r['erreur']);
                    // On error the table is left as is, so what was typed
                    // (password included) does not have to be entered again
                    if (!r['erreur']) { affiche_telem(); }
                }
                else
                {
                    infoTelem('<?php echo TEXT_TELEM_MSG_FORBIDDEN; ?>', true);
                }
            }
        };

        xhr.send(formTelem);
    }

    document.getElementById('formTelem').addEventListener('submit', saveTelem);

</script>
