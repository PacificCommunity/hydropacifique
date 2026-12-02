<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/function/chron_sql.php
Purpose : ONE place that builds the data query of a series
          (station × series key × period), for data_chron.php (graphs,
          calculations) and for process_export_csv.php (CSV files).

Until 09/2026 data_chron.php built these queries and handed them to the
browser, which posted them back to the export endpoint — any logged-in
user could therefore run any SQL through the export. The endpoint now
receives the station, the series key and the dates, checks the access
(station_lisible / serie_lisible) and rebuilds the query here.

Series key ($id_typedata): a data_type id (time series), or one of
'ra', 'jge', 'etl', 'rep', 'cte', 'diac', '55' (LAB), '58' (TOT).
Dates are dd-mm-yyyy (form format) and are validated.

Returns the SQL string, or '' for an unknown key or an invalid date.
----------------------------------------
*/

function sql_chron_serie($id_typedata, $id_station, $date_1, $date_2)
{
    $id_station = (int) $id_station;
    $cle        = strtolower((string) $id_typedata);

    // dd-mm-yyyy only: the dates are injected in the SQL below
    foreach ([$date_1, $date_2] as $d)
    {
        if (!preg_match('/^\d{2}-\d{2}-\d{4}$/', (string) $d)) { return ''; }
    }

    switch ($cle)
    {
        case '55':   // LAB (NC)
            return "SELECT DISTINCT lab.id, lab.date_heure as dateheure, lab.cumul as valeur, lab.total, lab.id_data_qualite as id_codequal, lab.obs
            FROM ".TABLE_DATA_LAB." lab
            WHERE lab.id_station=".$id_station."
            AND lab.date_heure >= '".datefr_us($date_1)." 00:00:00'
            AND lab.date_heure <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY lab.date_heure ASC";
        case '58':   // TOT (NC)
            return "SELECT DISTINCT tot.id, tot.date_heure as dateheure, tot.valeurDebut, tot.valeurFin, tot.ecartPrecedent as valeur, tot.id_data_qualite as id_codequal, tot.obs
            FROM ".TABLE_DATA_TOT." tot
            WHERE tot.id_station=".$id_station."
            AND tot.date_heure >= '".datefr_us($date_1)." 00:00:00'
            AND tot.date_heure <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY tot.date_heure ASC";
        case 'ra':
            return "SELECT DISTINCT ra.id_ra, ra.date_heure_ra, ra.id_eq_type,
            ra.type_appareil, ra.num_appareil, ra.heure_appareil, ra.plu_taille_auget, ra.etat_ra,
            ra.hydro_heure_cote, ra.hydro_h_sonde, ra.hydro_h_echelle_1, ra.hydro_h_echelle_2, ra.hydro_num_sonde,
            ra.plu_tot_type, ra.plu_tot_first, ra.plu_tot_last, ra.plu_tot_heure_basc,
            ra.plu_cumul_tot, ra.plu_cumul_plu, ra.plu_diff_tot_plu, ra.plu_recalage_heure_plu, ra.plu_test_auget, ra.plu_nb_basculement,
            ra.nb_octet, ra.num_batterie, ra.tension_batterie, ra.num_cassette, ra.heure_init_cassette,
            ra.hydro_h_sonde_cassette, ra.plu_heure_bascul1_cassette,
            ra.hydro_recalage_sonde, ra.hydro_recalage_heure_sonde, ra.hydro_purge_sonde,
            ra.hydro_ra_jaugeage, ra.plu_ra_bouchage, ra.plu_ra_huile_tot, ra.ra_debroussaillage, ra.ra_eau_batterie, ra.ra_transfert_data, ra.ra_delete_memory,
            ra.piezo_conductivite, ra.piezo_temperature, ra.piezo_recalage_diff, ra.piezo_nature_repere,
            ra.piezo_instrument, ra.piezo_num_instrument, ra.piezo_prof_toitnappe, ra.piezo_prof_totale, ra.piezo_x_terrain, ra.piezo_y_terrain, ra.piezo_gps_precision,
            ra.piezo_systeme_coord, ra.piezo_pompage_encours, ra.piezo_pompage_proche, ra.piezo_pluie_crue, ra.piezo_temps_sec, ra.piezo_photos,
            ra.ra_obs, ra.ra_futur, ra.name_file_data, ra.obs_file_data, ra.pre_marquant, ra.fait_marquant, ra.agents_complement
            FROM ".TABLE_DATA_RA." ra
            WHERE ra.id_station=".$id_station."
            AND ra.date_heure_ra >= '".datefr_us($date_1)." 00:00:00'
            AND ra.date_heure_ra <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY ra.date_heure_ra DESC";
        case 'jge':
            return "SELECT DISTINCT jge.id, jge.id_station, jge.datetime, jge.x_gps, jge.y_gps,
            jge.nb_bras, jge.dist_site, jge.dist_site, jge.id_methode, jge.id_typejge,
            jge.depouil_hmoy, jge.depouil_q, jge.depouil_sect, jge.depouil_vmoy, jge.depouil_vsurf,
            jge.depouil_rh, jge.depouil_profmoy, jge.depouil_nbvert,
            jge.code_qualite, jge.obs, jge.fichier,
            b.heure_first, b.h_ech_first, b.heure_end, b.h_ech_end,
            b.id_moulinet, b.id_helice
            FROM ".TABLE_DATA_JGE." jge
            JOIN ".TABLE_DATA_JGE_BRAS." b ON b.id_jge=jge.id
            WHERE jge.id_station=".$id_station."
            AND jge.datetime >= '".datefr_us($date_1)." 00:00:00'
            AND jge.datetime <= '".datefr_us($date_2)." 23:59:59'
            AND b.num_bras=1
            ORDER BY jge.datetime DESC";
        case 'etl':
            return "SELECT DISTINCT etl.id, etl.id_station, etl.datetime_first, etl.datetime_end
            FROM ".TABLE_DATA_ETL." etl
            WHERE etl.id_station=".$id_station."
            AND etl.datetime_end >= '".datefr_us($date_1)." 00:00:00'
            AND etl.datetime_first <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY etl.datetime_first DESC";
        case 'rep':
            return "SELECT DISTINCT rep.id, rep.id_station, rep.nature_repere, rep.code_repere, rep.z_repere,
            rep.precision_repere, rep.date_debut_valid, rep.date_fin_valid,
            rep.nature_repere_1, rep.z_repere_g1, rep.nature_repere_2, rep.z_repere_g2,
            rep.obs
            FROM ".TABLE_STATION_PIEZO_REPERE." rep
            WHERE rep.id_station=".$id_station."
            AND rep.date_debut_valid >= '".datefr_us($date_1)." 00:00:00'
            AND rep.date_debut_valid <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY rep.date_debut_valid DESC";
        case 'cte':
            return "SELECT DISTINCT cte.id, cte.id_station, cte.date, cte.prof,
            cte.materiaux_tete, cte.dim_tete_ext, cte.materiaux_tub_inter, cte.diam_tub_inter,
            cte.materiaux_dalle, cte.dim_dalle,
            cte.dist_capto_tube, cte.dist_tube_dalle, cte.dist_dalle_sol,
            cte.presence_capot, cte.etat, cte.activite, cte.utilisation, cte.equipement_exploitation,
            cte.schema_tete, cte.schema_protect,
            cte.obs
            FROM ".TABLE_STATION_PIEZO_CARACTERISTIQUE." cte
            WHERE cte.id_station=".$id_station."
            AND cte.date >= '".datefr_us($date_1)." 00:00:00'
            AND cte.date <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY cte.date DESC";
        case 'diac':
            return "SELECT ra.date_heure_ra, pp.profondeur, pp.conductivite, pp.temperature, pp.obs
            FROM ".TABLE_DATA_RA_PIEZO_PROFIL." pp
            JOIN ".TABLE_DATA_RA." ra ON pp.id_ra=ra.id_ra
            WHERE ra.id_station = ".$id_station."
            AND ra.date_heure_ra >= '".datefr_us($date_1)." 00:00:00'
            AND ra.date_heure_ra <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY ra.date_heure_ra DESC";
    }

    // A time series: numeric data_type id
    if (!ctype_digit($cle)) { return ''; }
    $id_typedata = (int) $cle;
    return "SELECT da.dateheure, da.valeur, dm.id_station, dm.id, dm.id_typedata, dm.id_codequal, dm.obs, dm.obs_user
            FROM ".TABLE_DATA_ALL." da
            JOIN ".TABLE_DATA_META." dm ON da.id_meta=dm.id
            WHERE dm.id_typedata = ".$id_typedata."
            AND dm.id_station = ".$id_station."
            AND da.dateheure >= '".datefr_us($date_1)." 00:00:00'
            AND da.dateheure <= '".datefr_us($date_2)." 23:59:59'
            ORDER BY da.dateheure ASC";
}
?>
