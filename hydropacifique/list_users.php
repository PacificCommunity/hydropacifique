<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
File    : list_users.php
Purpose : Admin page — lists all non-admin accounts with their status.

Features:
  - Bulk active / inactive toggle via form submission (button_save)
  - Individual deletion via GET request (?del=id&csrf_token=...)
  - CSRF protection on both GET and POST actions
  - Input validation before any database operation
----------------------------------------
*/

require('include/application_top.php');

$action = false;

// Platform manager (admin = 1 or 2): accounts of every service.
// Service administrator (admin = 0, config = 1): accounts of his service.
$gestionnaire = in_array((int) $admin, [1, 2], true);

// -----------------------------------------------
// CSRF token — generated once per session and reused throughout.
// hash_equals() is used for comparison to prevent timing attacks.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];


// -----------------------------------------------
// Individual user deletion (GET request)
if (isset($_GET['del']) && tep_not_null($_GET['del']))
{
    // Reject the request if the CSRF token is missing or does not match
    if (empty($_GET['csrf_token']) || !hash_equals($csrf_token, $_GET['csrf_token'])) {
        die("Unauthorized action.");
    }

    // Accept only positive integers as a valid user id
    $del_id = filter_var($_GET['del'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($del_id === false) {
        die("Invalid identifier.");
    }

    require(DIR_WS_ADMIN . 'suppr_user.php');
}


// -----------------------------------------------
// Bulk active / inactive status update (POST form submission)
if (isset($_POST['button_save']))
{
    // Reject the request if the CSRF token is missing or does not match
    if (empty($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        die("Unauthorized action.");
    }

    require(DIR_WS_ADMIN . 'ctrl_user_active.php');

    // Recipients of the data-access requests (envelope column): saved with
    // the same button. Only accounts within the caller's scope, and only
    // those holding the Configuration right (they must be able to grant).
    $scope_q = tep_db_query($sql_link,
        "SELECT u.id, a.config FROM " . TABLE_USER . " u LEFT JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id
          WHERE u.admin <> 1" . ($gestionnaire ? "" : " AND u.id_service = " . (int) $id_service_user)
        . ((int) $admin === 2 ? " AND (u.admin = 0 OR u.id = " . (int) $id_user . ")" : ""));
    while ($sc = tep_db_fetch_array($scope_q))
    {
        $val = (isset($_POST['contact_' . (int) $sc['id']]) && (int) $sc['config'] === 1) ? 1 : 0;
        tep_db_query($sql_link, "UPDATE " . TABLE_USER . " SET contact_partage = " . $val . " WHERE id = " . (int) $sc['id']);
    }
}


// -----------------------------------------------
// Fetch all non-admin users from the database.
// Text fields are sanitized via post_secure() then decoded for display.

$sql_fromData   = "SELECT DISTINCT id_service, name, description
                   FROM " . TABLE_SERVICE . "
                   ORDER BY id_service ASC";
$fromData_query = tep_db_query($sql_link, $sql_fromData);
while ($fromData = tep_db_fetch_array($fromData_query))
{
    $fromData_array[$fromData['id_service']] = [
        'name'        => html_entity_decode($fromData['name']        ?? ''),
        'description' => html_entity_decode($fromData['description'] ?? ''),
    ];
}

// A service administrator (config = 1) manages the accounts of HIS service
// only. A platform manager (admin = 1 or 2) sees every account.
$where_service = $gestionnaire ? "" : " AND id_service = " . (int) $id_service_user;

$user_array = [];
$user_query = tep_db_query($sql_link,
    "SELECT DISTINCT u.id, u.id_service, u.admin, u.contact_partage, u.login, u.nom, u.prenom, u.email, u.info,
                     u.date_creation, u.last_log, u.nb_log, u.active,
                     a.gestion_data, a.parametre, a.config
     FROM " . TABLE_USER . " u
     LEFT JOIN " . TABLE_USER_ACCES . " a ON a.id = u.id
     WHERE u.admin <> 1" . str_replace('id_service', 'u.id_service', $where_service) . "
     ORDER BY u.id_service, u.login"
);

$nb_actifs = 0;
while ($user = tep_db_fetch_array($user_query))
{
    $name_service = $fromData_array[$user['id_service']]['name'] ?? '';
    if ((int) $user['active'] === 1) { $nb_actifs++; }

    $user_array[] = [
        'id'            => (int) $user['id'],
        'id_service'    => (int) $user['id_service'],
        'name_service'  => $name_service,
        'admin'         => (int) $user['admin'],
        'contact'       => (int) ($user['contact_partage'] ?? 0),
        'gestion_data'  => (int) ($user['gestion_data'] ?? 0),
        'parametre'     => (int) ($user['parametre']    ?? 0),
        'config'        => (int) ($user['config']       ?? 0),
        'login'         => html_entity_decode(post_secure($sql_link, $user['login'])),
        'nom'           => html_entity_decode(post_secure($sql_link, $user['nom'])),
        'prenom'        => html_entity_decode(post_secure($sql_link, $user['prenom'])),
        'email'         => html_entity_decode(post_secure($sql_link, $user['email'])),
        'info'          => html_entity_decode(post_secure($sql_link, $user['info'])),
        'date_creation' => post_secure($sql_link, $user['date_creation']),
        'last_log'      => post_secure($sql_link, $user['last_log']),
        'active'        => (int) post_secure($sql_link, $user['active']),
        'nb_log'        => (int) post_secure($sql_link, $user['nb_log']),
    ];
}




// -----------------------------------------------
// HTML output — page structure, action banner, and user table

require(DIR_WS_STRUCTURE . 'header_web.php');

// Row-link style — makes the <a> fill the entire cell so the whole cell is clickable
echo "<style>
    /* Compact rows: the theme pads p/span/a generously — every element here
       gets explicit line-height and zero margins. */
    #table_tri td   { padding:5px 6px; font-size:13px; line-height:16px; vertical-align:middle; }
    #table_tri td a.row-link { display:block; margin:0; padding:0; line-height:16px; color:inherit; text-decoration:none; }
    #table_tri td a.row-link:hover { color:#176B87; }
    .us-sub         { display:block; margin:0; padding:0; font-size:11px; line-height:14px; color:#777; font-weight:normal; }
    /* Right pills: filled when granted, hollow when not */
    .us-pill        { display:inline-block; min-width:30px; margin:0 1px; padding:0 6px; border-radius:9px; font-size:11px; line-height:17px; font-weight:bold; text-align:center; border:1px solid #cfd8dd; color:#b0b8bd; background:#fff; cursor:help; }
    .us-pill.on     { border-color:#176B87; background:#176B87; color:#fff; }
    .us-pill.on.exp { background:#0f4c60; border-color:#0f4c60; }
    /* Role badge next to the service */
    .us-role        { display:inline-block; margin:0 0 0 6px; padding:0 6px; border-radius:9px; font-size:10px; line-height:15px; font-weight:bold; vertical-align:middle; background:#fff3e0; color:#8a5a00; border:1px solid #e0a030; }
    .us-role.multi  { background:#e8f1f5; color:#176B87; border-color:#176B87; }
    .us-inactive td, .us-inactive td a.row-link { color:#999; }
    /* Envelope toggle: a hidden checkbox, the icon shows its state */
    .us-env input   { display:none; }
    .us-env svg     { width:18px; height:18px; stroke:#b0b8bd; fill:none; stroke-width:2; vertical-align:middle; cursor:pointer; }
    .us-env input:checked + svg { stroke:#2e9e5b; }
    .us-env.off svg { cursor:not-allowed; opacity:.35; }
    /* Delete: grey trash, red on hover */
    .us-del         { display:inline-block; width:16px; height:16px; color:#b0b8bd; vertical-align:middle; }
    .us-del:hover   { color:#c0392b; }
    .us-del svg     { width:16px; height:16px; stroke:currentColor; fill:none; stroke-width:2; }
    /* Bar */
    .us-bar         { display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin:0 0 10px; font-size:13px; }
    .us-bar input[type=text] { width:220px; }
    .us-count       { color:#666; }
    .us-new         { margin-left:auto; padding:6px 14px; border:1px solid #176B87; border-radius:4px; background:#176B87; color:#fff; font-weight:bold; font-size:13px; text-decoration:none; }
    .us-new:hover   { background:#0f4c60; color:#fff; }
</style>";
echo "<body>";

require(DIR_WS_STRUCTURE . 'header.php');
include(DIR_WS_BOX       . 'nav_accueil.php');

echo "<div id='contour_general'>";
    echo "<div id='contenu_centre'>";
        echo "<div id='contenu_box2'>";

            // Action feedback banner — green border on success, red on failure
            if ($action)
            {
                $border_info = $action_result
                    ? 'border:2px solid #09886d;'
                    : 'border:2px solid #930000;';
                echo "<div id='contenu_info' style='" . $border_info . "'>" . $message_action . "</div>";
            }

            $lien_form = tep_href_link('list_users.php');
            $name_form = 'user';

            // No file upload in this form — multipart/form-data is not needed
            echo "<form name='" . $name_form . "' action='" . $lien_form . "' method='post'>";

                // Embed CSRF token as a hidden field to protect the POST action
                echo "<input type='hidden' name='csrf_token' value='" . htmlspecialchars($csrf_token, ENT_QUOTES) . "'>";

                echo "<h1>";
                    echo "<span>" . TEXT_US_LIST_PAGE_TITLE . "</span>";      
                    
                    
                    echo "<input type='submit' class='button' name='button_save' value='" . TEXT_STATION_EDIT_SAVE . "'"
                        . " style='float:right;'/>";                

                echo "</h1>";

                echo "<div style='width:100%;min-height:32px;margin-bottom:6px;display:flex;align-items:center;gap:20px;'>";
                    echo button_return('gestion.php');
                    echo "<a class='us-new' style='margin:0;' href='modif_user.php'>+ " . TEXT_US_MENU_USER_NEW . "</a>";
                echo "</div>";

                // ---- Filter bar (client side: rows carry data-service / data-active) ----
                echo "<div class='us-bar'>";
                    echo "<input type='text' id='us_search' placeholder='" . TEXT_US_LIST_SEARCH . "' oninput='usFilter();'>";
                    if ($gestionnaire)
                    {
                        echo "<select id='us_service' onchange='usFilter();'>";
                            echo "<option value=''>" . TEXT_US_LIST_ALL_SERVICES . "</option>";
                            foreach ($fromData_array as $id_svc => $svc)
                            {
                                echo "<option value='" . (int) $id_svc . "'>" . htmlspecialchars($svc['name'], ENT_QUOTES) . "</option>";
                            }
                        echo "</select>";
                    }
                    echo "<label><input type='checkbox' id='us_actifs' onchange='usFilter();'> " . TEXT_US_LIST_ONLY_ACTIVE . "</label>";
                    echo "<span class='us-count'><span id='us_nb'>" . count($user_array) . "</span> " . TEXT_US_LIST_COUNT . " &middot; " . $nb_actifs . " " . TEXT_US_LIST_COUNT_ACTIVE . "</span>";
                echo "</div>";


                echo "<div style='max-width:95%;max-height:65vh;overflow-y:auto;'>";
                    // Percent widths, short labels, full wording in the tooltip
                    $th = function ($w, $label, $title = '', $style = '') {
                        return "<th style='width:" . $w . ";white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" . ($title ? "cursor:help;" : "") . $style . "'"
                             . ($title ? " title='" . htmlspecialchars($title, ENT_QUOTES) . "'" : "") . ">" . $label . "</th>";
                    };
                    echo "<table id='table_tri' cellspacing='0' style='width:100%;table-layout:fixed;'>";
                        echo "<thead>";
                            echo "<tr class='header-row'>";
                                echo $th('18%', TEXT_US_LIST_COL_ACCOUNT,  TEXT_US_LIST_COL_ACCOUNT_TITLE);
                                echo $th('18%', TEXT_US_LIST_COL_EMAIL);
                                echo $th('18%', TEXT_US_LIST_COL_FROM,     TEXT_US_LIST_COL_FROM_TITLE);
                                echo $th('18%', TEXT_US_LIST_COL_RIGHTS,   TEXT_US_LIST_COL_RIGHTS_TITLE, 'text-align:center;');
                                echo $th('11%', TEXT_US_LIST_COL_LAST_LOG, TEXT_US_LIST_COL_LAST_LOG_TITLE);
                                echo $th('5%',  TEXT_US_LIST_COL_NB_LOG,   '', 'text-align:center;');
                                echo $th('6%',  TEXT_US_LIST_COL_CONTACT,  TEXT_US_LIST_COL_CONTACT_TITLE, 'text-align:center;');
                                echo $th('6%',  TEXT_US_LIST_COL_ACTIVE,   TEXT_US_LIST_COL_ACTIVE_TITLE, 'text-align:center;');
                                echo $th('4%',  '&nbsp;', TEXT_US_LIST_BTN_DELETE, 'text-align:center;');
                            echo "</tr>";
                        echo "</thead>";
                        echo "<tbody>";

                        echo "<tr><td class='lignevide' colspan='9'></td></tr>";

                        if (!empty($user_array))
                        {
                            $row = 0;
                            foreach ($user_array as $u)
                            {
                                $row_class  = ($row % 2 === 0) ? 'row1' : 'row2';
                                $row_hover  = ($row % 2 === 0) ? 'row1hover' : 'row2hover';
                                $row_attr   = "class='" . $row_class . "'"
                                            . " onmouseover=\"this.className='" . $row_hover . "';\""
                                            . " onmouseout=\"this.className='"  . $row_class . "';\"";

                                $lien_modif = "modif_user.php?ref=" . $u['id'];

                                // Append the CSRF token to the deletion URL (GET-based action)
                                $lien_suppr = "list_users.php?del=" . $u['id']
                                            . "&csrf_token=" . urlencode($csrf_token);

                                // Build a unique id/name for each checkbox to avoid duplicates
                                $checkbox_id = 'active_' . $u['id'];
                                $checked     = ($u['active'] === 1) ? 'checked' : '';

                                $lien = function ($html) use ($lien_modif) {
                                    return "<a class='row-link' href='" . $lien_modif . "'>" . $html . "</a>";
                                };
                                $sec = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES); };

                                // A data manager sees the other data managers but cannot
                                // edit them: that level belongs to the super-admin.
                                $editable = !((int) $admin === 2 && $u['admin'] === 2 && $u['id'] !== (int) $id_user);
                                if (!$editable)
                                {
                                    $lien = function ($html) { return "<span class='row-link'>" . $html . "</span>"; };
                                }

                                echo "<tr " . $row_attr . ($u['active'] === 1 ? "" : " data-inactive='1'")
                                   . " data-service='" . $u['id_service'] . "' data-active='" . $u['active'] . "'"
                                   . " data-search='" . $sec(strtolower($u['login'] . ' ' . $u['nom'] . ' ' . $u['prenom'] . ' ' . $u['email'] . ' ' . $u['name_service'])) . "'>";

                                    // Account: login on top, name underneath
                                    echo "<td>" . $lien("<b>" . $sec($u['login']) . "</b><span class='us-sub'>" . $sec(trim($u['prenom'] . ' ' . $u['nom'])) . "</span>") . "</td>\n";

                                    // E-mail (+ free info as tooltip)
                                    echo "<td style='overflow:hidden;text-overflow:ellipsis;white-space:nowrap;' title='" . $sec($u['info']) . "'>"
                                       . $lien($sec($u['email'])) . "</td>\n";

                                    // Service + role badge
                                    $badge = '';
                                    if ($u['admin'] === 2)      { $badge = "<span class='us-role multi' title='" . TEXT_US_LIST_ROLE_MULTI_TITLE . "'>" . TEXT_US_LIST_ROLE_MULTI . "</span>"; }
                                    elseif ($u['config'] === 1) { $badge = "<span class='us-role' title='" . TEXT_US_LIST_ROLE_ADMIN_TITLE . "'>" . TEXT_US_LIST_ROLE_ADMIN . "</span>"; }

                                    echo "<td style='white-space:nowrap;overflow:hidden;text-overflow:ellipsis;'>" . $lien($sec($u['name_service']) . $badge) . "</td>\n";

                                    // Rights as pills: data / expert / settings / config
                                    $pill = function ($on, $label, $title, $extra = '') {
                                        return "<span class='us-pill" . ($on ? " on" . $extra : "") . "' title='" . htmlspecialchars($title, ENT_QUOTES) . "'>" . $label . "</span>";
                                    };
                                    echo "<td style='text-align:center;white-space:nowrap;'>"
                                       . $pill($u['gestion_data'] >= 1, TEXT_US_LIST_PILL_DATA,   TEXT_US_F2_RIGHT_DATA)
                                       . $pill($u['gestion_data'] >= 2, TEXT_US_LIST_PILL_EXPERT, TEXT_US_F2_RIGHT_DATA_EXPERT, ' exp')
                                       . $pill($u['parametre'] === 1,   TEXT_US_LIST_PILL_PARAM,  TEXT_US_F2_RIGHT_PARAM)
                                       . $pill($u['config'] === 1,      TEXT_US_LIST_PILL_CONFIG, TEXT_US_F2_RIGHT_CONFIG)
                                       . "</td>\n";

                                    // Last login (creation date as tooltip)
                                    echo "<td title='" . TEXT_US_LIST_COL_DATE_CREATE . " : " . $sec($u['date_creation']) . "'>"
                                       . $lien($sec($u['last_log'] !== '' ? $u['last_log'] : '—')) . "</td>\n";

                                    // Login count
                                    echo "<td style='text-align:center;'>" . $u['nb_log'] . "</td>\n";

                                    // Receives the data-access requests — envelope toggle (label wraps a
                                    // hidden checkbox), saved with the Save button. Disabled without the
                                    // Configuration right: such an account cannot grant.
                                    $peut_recevoir = ($u['config'] === 1);
                                    echo "<td style='text-align:center;'>";
                                        echo "<label class='us-env" . ($peut_recevoir ? "" : " off") . "' title='"
                                           . ($peut_recevoir ? TEXT_US_LIST_COL_CONTACT_TITLE : TEXT_US_LIST_CONTACT_NEED_CONFIG) . "'>";
                                        echo "<input type='checkbox' name='contact_" . $u['id'] . "'" . ($u['contact'] === 1 ? " checked" : "") . (($peut_recevoir && $editable) ? "" : " disabled") . ">";
                                        echo "<svg viewBox='0 0 24 24' stroke-linecap='round' stroke-linejoin='round'><rect x='2' y='4' width='20' height='16' rx='2'/><path d='m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7'/></svg>";
                                        echo "</label>";
                                    echo "</td>\n";

                                    // Active status — checkbox state reflects current db value;
                                    // all checkboxes are submitted together on button_save
                                    echo "<td class='t_cont' style='text-align:center;'>";
                                        // Read-only row: the current value travels in a hidden
                                        // field (a disabled box is not posted and would read as
                                        // "inactive" to the bulk save).
                                        echo "<input type='checkbox'"
                                           . " name='" . $checkbox_id . "'"
                                           . " id='"   . $checkbox_id . "'"
                                           . " " . $checked . ($editable ? "" : " disabled") . ">";
                                        if (!$editable && $u['active'] === 1)
                                        {
                                            echo "<input type='hidden' name='" . $checkbox_id . "' value='on'>";
                                        }
                                    echo "</td>\n";

                                    // Delete button — requires JS confirmation before following the link
                                    echo "<td class='t_icon' style='text-align:center;'>";
                                        if ($u['nb_log'] < 1 && $editable)
                                        {
                                            // Lucide "trash-2" — an account that never logged in can be removed
                                            echo "<a class='us-del' title='" . TEXT_US_LIST_BTN_DELETE . "' href='" . $lien_suppr . "'"
                                               . " onclick=\"return confirm('" . addslashes(TEXT_US_LIST_BTN_DELETE) . " : " . $sec($u['login']) . " ?');\">"
                                               . "<svg viewBox='0 0 24 24' stroke-linecap='round' stroke-linejoin='round'><path d='M3 6h18'/><path d='M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><line x1='10' y1='11' x2='10' y2='17'/><line x1='14' y1='11' x2='14' y2='17'/></svg>"
                                               . "</a>";
                                        }
                                        else { echo "<span style='color:#ccc;'>&ndash;</span>"; }
                                    echo "</td>\n";

                                echo "</tr>\n";
                                $row++;
                            }
                        }

                        echo "</tbody>";
                    echo "</table>";


                echo "</div>";

                

            echo "</form>";

        echo "</div>";
    echo "</div>";
echo "</div>";

// ---- Client-side filter: search text, service, active only ----
echo "<script>
    function usFilter()
    {
        var q   = (document.getElementById('us_search').value || '').toLowerCase();
        var svc = document.getElementById('us_service') ? document.getElementById('us_service').value : '';
        var act = document.getElementById('us_actifs').checked;
        var n   = 0;
        document.querySelectorAll('#table_tri tbody tr[data-search]').forEach(function (tr) {
            var ok = (!q || tr.getAttribute('data-search').indexOf(q) !== -1)
                  && (!svc || tr.getAttribute('data-service') === svc)
                  && (!act || tr.getAttribute('data-active') === '1');
            tr.style.display = ok ? '' : 'none';
            if (ok) { n++; }
        });
        document.getElementById('us_nb').textContent = n;
    }
    document.querySelectorAll('#table_tri tbody tr[data-inactive]').forEach(function (tr) { tr.classList.add('us-inactive'); });
</script>";

require('include/application_bottom.php');
echo "</body>";
echo "</html>";
?>