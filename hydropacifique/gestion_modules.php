<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : gestion_modules.php
Purpose : Assign functional modules to services.

Every node of the tree is assignable, except those flagged groupe = 1,
which are headings: they name a group and carry no checkbox.
Availability (ad_module.disponible = "the code is deployed") applies on
top, and is never bypassed.

Reserved to the platform managers: super-administrator (admin = 1) and
data manager, every service (admin = 2). A service administrator
(admin = 0, config = 1) has no access.

Access control is handled by the EXISTING mechanism: this file is
declared in TABLE_AUTORISATION with var = 'admin', so application_top.php
redirects to noaccess.html before this page runs. The explicit test below
is defence in depth — it costs nothing and keeps the rule readable here
rather than only in a database row.

Save is handled via an AJAX endpoint:
  - include/structure/admin/process_module_save.php
----------------------------------------
*/

require('include/application_top.php');


// -----------------------------------------------
// Access control — platform managers only (admin = 1 or 2).
// $admin is set by application_top.php (see PATCHES.md §3.2).
// Do NOT weaken this to $config: service administrators have config = 1.
if (!in_array((int) ($admin ?? 0), [1, 2], true))
{
    tep_redirect('noaccess.html');
    tep_db_close($sql_link);
    die();
}


// -----------------------------------------------
// CSRF token — generated once per session, reused throughout.
if (empty($_SESSION['csrf_token']))
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];


require(DIR_WS_STRUCTURE . 'header_web.php');

echo "<body>";

    // Info/feedback bar — hidden by default, shown after the AJAX save
    echo "<div id='contenu_info' style='display:none;'></div>";

    // Full-page loading overlay — shown during the Save operation
    require(DIR_WS_STRUCTURE . 'block_wait.php');

    require(DIR_WS_STRUCTURE . 'header.php');
    include(DIR_WS_BOX       . 'nav_accueil.php');

    echo "<div id='contour_general'>";
        echo "<div id='contenu_centre'>";
            echo "<div id='contenu_box2'>";

                echo "<form name='formModule' id='formModule'>";

                    echo "<input type='hidden' value='" . (int) $id_user . "' name='id_user_agent'>";
                    echo "<input type='hidden' name='csrf_token' value='"
                       . htmlspecialchars($csrf_token, ENT_QUOTES) . "'>";

                    echo "<h1>";

                        echo "<p style='float:left;margin-right:25px;'>";
                            echo "<span>" . TEXT_MOD_PAGE_TITLE . "</span>";
                        echo "</p>";

                        echo button_return('gestion.php');

                        echo "<input class='button' name='button_save' id='button_save'"
                                . " style='float:right;margin-right:20px;'"
                                . " value='" . TEXT_MOD_SAVE . "'"
                                . " onclick='saveModule(event);' />";

                    echo "</h1>";


                    echo "<div id='onglet'>";
                        echo "<ul id='menu_onglet'>";
                            echo "<li id='onglet-0' class='actif'>" . TEXT_MOD_TAB_LABEL . "</li>\n";
                        echo "</ul>";

                        // Padding applied here rather than on the shared .contenu
                        // class, which is also used by gestion_type.php,
                        // gestion_services.php and modif_user.php.
                        echo "<div id='contenu-0' class='contenu' style='padding:20px 24px 24px;'>";
                            require(DIR_WS_ADMIN . 'form_module_1.php');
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

    // -----------------------------------------------
    // Page-level DOM references
    var boxWait     = document.getElementById('box_wait');     // Full-page loading overlay
    var contenuInfo = document.getElementById('contenu_info'); // Feedback bar


    // -----------------------------------------------
    // Module tree helpers.
    // MOD_ENFANTS, MOD_DISPO, MOD_GROUPE, MOD_RACINES, MOD_COLONNES and
    // MOD_SERVICES are emitted by form_module_1.php.

    function modCheckbox(idService, idModule)
    {
        return document.getElementById('mod_' + idService + '_' + idModule);
    }

    // Every descendant of a node, depth first.
    function modDescendants(idModule)
    {
        var out = [];
        var kids = MOD_ENFANTS[idModule] || [];

        for (var i = 0; i < kids.length; i++)
        {
            out.push(kids[i]);
            out = out.concat(modDescendants(kids[i]));
        }
        return out;
    }


    // -----------------------------------------------
    // cascadeModule(idService, idModule)
    // A node switched off switches off its whole branch: descendants are
    // unchecked and disabled, so no incoherent state can be submitted.
    // Switching it back on re-enables them WITHOUT re-checking — the admin
    // chooses what comes back, rather than having the previous state
    // silently restored.
    //
    // An unavailable module (disponible = 0) is never re-enabled.
    function cascadeModule(idService, idModule)
    {
        // A heading owns no state: it neither switches its branch off nor on.
        // Traverse it so a switched-off ancestor still reaches the modules
        // underneath.
        if (MOD_GROUPE[idModule] == 1)
        {
            var sousNoeuds = MOD_ENFANTS[idModule] || [];
            for (var g = 0; g < sousNoeuds.length; g++)
            {
                cascadeModule(idService, sousNoeuds[g]);
            }
            refreshRecap();
            return;
        }

        var cb = modCheckbox(idService, idModule);
        if (!cb) { return; }

        var descendants = modDescendants(idModule);

        for (var i = 0; i < descendants.length; i++)
        {
            var id  = descendants[i];
            var box = modCheckbox(idService, id);
            if (!box) { continue; }

            if (!cb.checked)
            {
                box.checked  = false;
                box.disabled = true;
            }
            else if (MOD_DISPO[id] == 1)
            {
                // Only lift the disabling that comes from THIS node: a deeper
                // parent may still be off, so re-apply its own cascade.
                box.disabled = false;
            }

            var ligne = box.parentNode;
            if (ligne) { ligne.style.opacity = box.disabled ? '0.45' : '1'; }
        }

        // Re-apply the cascade downwards so an intermediate node that is
        // still unchecked keeps its own branch disabled.
        if (cb.checked)
        {
            var kids = MOD_ENFANTS[idModule] || [];
            for (var k = 0; k < kids.length; k++)
            {
                cascadeModule(idService, kids[k]);
            }
        }

        refreshRecap();
    }


    // -----------------------------------------------
    // refreshRecap()
    // Rebuilds the summary table from the checkboxes — they are the single
    // source of truth, so the table can never contradict the blocks.
    //
    // One column per GRANTABLE module (MOD_COLONNES), so a cell mirrors
    // exactly one checkbox: green check when on, grey dash when off. There
    // is no aggregate state to represent, hence no third symbol.
    function refreshRecap()
    {
        for (var s = 0; s < MOD_SERVICES.length; s++)
        {
            var idService = MOD_SERVICES[s];

            for (var c = 0; c < MOD_COLONNES.length; c++)
            {
                var idModule = MOD_COLONNES[c];
                var cell     = document.getElementById('recap_' + idService + '_' + idModule);
                var box      = modCheckbox(idService, idModule);

                if (!cell) { continue; }

                var actif = (box && box.checked);

                cell.innerHTML   = actif ? '&#10003;' : '&ndash;';
                cell.style.color = actif ? '#09886d'  : '#999';
            }
        }
    }


    // Initial pass: draws the recap and applies the cascade to branches
    // whose parent is already off in the database.
    document.addEventListener('DOMContentLoaded', function()
    {
        for (var s = 0; s < MOD_SERVICES.length; s++)
        {
            for (var r = 0; r < MOD_RACINES.length; r++)
            {
                cascadeModule(MOD_SERVICES[s], MOD_RACINES[r]);
            }
        }
        refreshRecap();
    });


    // -----------------------------------------------
    // saveModule(event)
    // Submits the full form to the bulk-save endpoint via AJAX.
    // Prevents the native submit (no page reload), shows the loading
    // overlay, then displays the feedback bar once the response arrives.
    function saveModule(event)
    {
        event.preventDefault();
        boxWait.style.display = 'block';

        var formModule = new FormData(document.getElementById('formModule'));

        var xhr = new XMLHttpRequest();
        xhr.open("POST", "include/structure/admin/process_module_save.php", true);

        xhr.onreadystatechange = function()
        {
            if (xhr.readyState === 4)
            {
                boxWait.style.display = 'none';

                if (xhr.status === 200)
                {
                    try
                    {
                        var r = JSON.parse(xhr.responseText);

                        contenuInfo.innerHTML    = r['msg_info'];
                        contenuInfo.style.border = r['erreur']
                            ? '2px solid #930000'
                            : '2px solid #09886d';
                        contenuInfo.style.display = 'block';
                    }
                    catch (e)
                    {
                        // Server returned a non-JSON response (e.g. PHP error)
                        contenuInfo.innerHTML     = 'Unexpected server error. Please try again.';
                        contenuInfo.style.border  = '2px solid #930000';
                        contenuInfo.style.display = 'block';
                    }
                }
                else
                {
                    contenuInfo.innerHTML     = 'Server error ' + xhr.status + '. Please try again.';
                    contenuInfo.style.border  = '2px solid #930000';
                    contenuInfo.style.display = 'block';
                }
            }
        };

        xhr.send(formModule);
    }

    // Bind the submit handler — using addEventListener rather than an
    // inline onsubmit keeps the HTML clean and avoids double-binding.
    document.getElementById('formModule').addEventListener('submit', saveModule);

</script>