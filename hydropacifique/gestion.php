<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : gestion.php
Purpose : Settings hub — one page that gathers every administration and
          configuration entry the connected account may use, as cards.

Cards and who sees them (stations-by-service model, 09/2026):
  Accounts        config = 1        users of my service (every service for
                                    admin = 1 or 2), new account,
                                    data-access requests (pending badge)
  Organisation    admin = 1 or 2    services (visibility, sharing),
                                    modules by service
  Platform        admin = 1 or 2    platform parameters, measurement types

A service administrator (admin = 0, config = 1) manages the accounts of
his service and nothing else in this hub.
  Reference data  parametre = 1     geographical zones, series types,
                                    quality codes, gauging equipment,
                                    parameter transfer (NC)
  Telemetry       config = 1        telemetry systems of my service (every
                  + module TELEM    service for admin = 1 or 2)
  Tracking        everyone          imports, exports, corrections, actions
                                    (each page scopes its own rows)

The page shows nothing the account cannot open: a card with no entry is
not rendered. Icons: menu_icon() from nav_accueil.php (Lucide).
----------------------------------------
*/

require('include/application_top.php');

$row = 0;

// Platform manager: super-administrator (1) or data manager, every service (2)
$gestionnaire = in_array((int) $admin, [1, 2], true);

// -----------------------------------------------
// Context of the connected account (shown under the title)

$svc = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT name FROM " . TABLE_SERVICE . " WHERE id_service = " . (int) $id_service_user));
$nom_service_user = html_entity_decode($svc['name'] ?? '');

if ((int) $admin === 1)         { $role_user = TEXT_GS_ROLE_ADMIN1; }
elseif ((int) $admin === 2)     { $role_user = TEXT_GS_ROLE_ADMIN2; }
elseif ((int) $config === 1)    { $role_user = TEXT_GS_ROLE_CONFIG; }
elseif ((int) $parametre === 1) { $role_user = TEXT_GS_ROLE_PARAM; }
else                            { $role_user = TEXT_GS_ROLE_USER; }

// Figures for the badges
$nb_attente = ((int) $config === 1) ? demandes_en_attente($sql_link, $id_service_user, $admin) : 0;

$nb_comptes = 0;
if ((int) $config === 1)
{
    $r = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT COUNT(*) AS n FROM " . TABLE_USER . " WHERE admin <> 1"
        . ($gestionnaire ? "" : " AND id_service = " . (int) $id_service_user)));
    $nb_comptes = (int) ($r['n'] ?? 0);
}

$nb_services = 0;
if ($gestionnaire)
{
    $r = tep_db_fetch_array(tep_db_query($sql_link, "SELECT COUNT(*) AS n FROM " . TABLE_SERVICE . " WHERE type_service = 1"));
    $nb_services = (int) ($r['n'] ?? 0);
}


// -----------------------------------------------
// Cards: [icon, title, description, [ [href, label, badge], ... ]]

$cartes = [];

if ((int) $config === 1)
{
    $cartes[] = ['agents', TEXT_GS_CARD_ACCOUNTS,
                 sprintf(TEXT_GS_CARD_ACCOUNTS_DESC, $gestionnaire ? TEXT_GS_SCOPE_ALL : htmlspecialchars($nom_service_user, ENT_QUOTES)), [
        ['list_users.php',    TEXT_US_MENU_USER_RIGHTS, $nb_comptes > 0 ? $nb_comptes : ''],
        ['modif_user.php',    TEXT_US_MENU_USER_NEW,    ''],
        ['list_demandes.php', TEXT_US_MENU_DEMANDES,    $nb_attente > 0 ? $nb_attente : ''],
    ]];
}

if ($gestionnaire)
{
    $cartes[] = ['stations', TEXT_GS_CARD_ORGA, TEXT_GS_CARD_ORGA_DESC, [
        ['gestion_services.php', TEXT_US_MENU_SERVICE, $nb_services > 0 ? $nb_services : ''],
        ['gestion_modules.php',  TEXT_US_MENU_MODULES, ''],
    ]];

    $cartes[] = ['home', TEXT_GS_CARD_PLATFORM, TEXT_GS_CARD_PLATFORM_DESC, [
        ['gestion_plateform.php', TEXT_US_MENU_PLATEFORM,   ''],
        ['gestion_type.php',      TEXT_US_MENU_TYPE_MESURE, ''],
    ]];
}

if ((int) $parametre === 1)
{
    $ref = [
        ['gestion_geo.php',          TEXT_MENU_SET_GEO,   ''],
        ['gestion_type_data.php',    TEXT_MENU_SET_TYPEC, ''],
        ['gestion_quality_data.php', TEXT_MENU_SET_QUAL,  ''],
    ];
    if (module_actif('SG_GAUGING')) { $ref[] = ['gestion_eq_jaugeage.php', TEXT_MENU_SET_EQJGE,  '']; }
    if (INIT_T == 'NC')             { $ref[] = ['export_param.php',        TEXT_MENU_SET_TRANSF, '']; }
    $cartes[] = ['geo', TEXT_GS_CARD_REF, TEXT_GS_CARD_REF_DESC, $ref];
}

// Telemetry: remote systems of my service (every service for admin = 1 or 2).
// Shown only when the TELEM module is on for the account's service.
if ((int) $config === 1 && module_actif('TELEM'))
{
    $cartes[] = ['stations', TEXT_GS_CARD_TELEM, TEXT_GS_CARD_TELEM_DESC, [
        ['gestion_telem.php', TEXT_US_MENU_TELEM, ''],
    ]];
}

$cartes[] = ['actions', TEXT_GS_CARD_TRACK, TEXT_GS_CARD_TRACK_DESC, [
    ['list_imports.php', TEXT_MENU_HP_TRACKIMPORT,    ''],
    ['list_exports.php', TEXT_MENU_HP_TRACKEXPORT,    ''],
    ['corrections.php',  TEXT_MENU_DATA_TRACKCONNECT, ''],
    ['list_actions.php', TEXT_MENU_HP_ACTIONS,        ''],
]];


// -----------------------------------------------
// HTML

require(DIR_WS_STRUCTURE . 'header_web.php');
echo "<body>";

require(DIR_WS_STRUCTURE . 'header.php');
include(DIR_WS_BOX       . 'nav_accueil.php');

echo "<style>
    .gs-head        { display:flex; align-items:baseline; gap:18px; flex-wrap:wrap; margin:0 0 6px; }
    .gs-context     { font-size:12px; color:#666; }
    .gs-context b   { color:#176B87; }
    .gs-grid        { display:grid; grid-template-columns:repeat(auto-fill, minmax(290px, 1fr)); gap:18px; margin:14px 20px 30px 0; }
    .gs-card        { background:#fff; border:1px solid #d9e2e8; border-radius:8px; padding:16px 18px 12px; box-shadow:0 1px 3px rgba(0,0,0,.06); display:flex; flex-direction:column; }
    .gs-card-title  { display:flex; align-items:center; gap:10px; margin:0 0 4px; font-size:16px; font-weight:bold; color:#176B87; }
    .gs-card-title svg { width:22px; height:22px; stroke:#176B87; flex:none; }
    .gs-card-desc   { margin:0 0 10px; font-size:12px; color:#666; line-height:1.4; }
    .gs-card ul     { list-style:none; margin:0; padding:0; border-top:1px solid #eef2f5; }
    .gs-card li     { border-bottom:1px solid #eef2f5; }
    .gs-card li a   { display:flex; align-items:center; justify-content:space-between; padding:8px 4px; color:#222; text-decoration:none; font-size:13px; border-radius:4px; }
    .gs-card li a:hover { background:#f2f7f9; color:#176B87; }
    .gs-badge       { min-width:22px; padding:1px 7px; border-radius:11px; background:#eef2f5; color:#444; font-size:11px; font-weight:bold; text-align:center; }
    .gs-badge.hot   { background:#c0392b; color:#fff; }
</style>";

echo "<div id='contour_general'>";
    echo "<div id='contenu_centre'>";

        echo "<div class='gs-head'>";
            echo "<h1 style='margin:0;'><span>" . TEXT_US_APP_SETTINGS . "</span></h1>";
            echo "<span class='gs-context'>" . TEXT_GS_CONNECTED . " <b>" . htmlspecialchars($nom_service_user, ENT_QUOTES) . "</b> &middot; " . $role_user . "</span>";
        echo "</div>";

        echo "<div class='gs-grid'>";

        foreach ($cartes as $carte)
        {
            list($icone, $titre, $desc, $liens) = $carte;
            if (empty($liens)) { continue; }

            echo "<div class='gs-card'>";
                echo "<p class='gs-card-title'>" . menu_icon($icone) . "<span>" . $titre . "</span></p>";
                echo "<p class='gs-card-desc'>" . $desc . "</p>";
                echo "<ul>";
                foreach ($liens as $l)
                {
                    list($href, $label, $badge) = $l;
                    $hot = ($href === 'list_demandes.php' && $badge !== '');
                    echo "<li><a href='" . $href . "'>"
                       . "<span>" . $label . "</span>"
                       . ($badge !== '' ? "<span class='gs-badge" . ($hot ? " hot" : "") . "'>" . $badge . "</span>" : "")
                       . "</a></li>";
                }
                echo "</ul>";
            echo "</div>";
        }

        echo "</div>";

    echo "</div>";
echo "</div>";

require('include/application_bottom.php');
echo "</body>";
echo "</html>";
?>
