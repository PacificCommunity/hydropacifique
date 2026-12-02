<?php
/*  
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
*/

// Verification que l'IP qui tente de se connecté n'est pas blacklisté : ip_out
function ip_out($sql_link)
{	
	$ip_out_query = tep_db_query($sql_link,"SELECT * FROM ".TABLE_IP_OUT." WHERE ip='".getIP()."'");
	$ip_out_array = tep_db_fetch_array($ip_out_query);
	
	if(isset($ip_out_array) && tep_not_null($ip_out_array['id'])){return true;}
	else{return false;}
}



// Vérification d'un changement d'IP en cours de session : ip_suspect
function ip_suspect($sql_link)
{	
	//info de session, on vérifie que c'est bien le premier accès du moment
	$session_info = getAdminInfo($sql_link);

	if(!tep_not_null($session_info))
	{
	  	$ip_suspect_query = tep_db_query($sql_link,"SELECT * FROM ".TABLE_IP_SUSPECT." WHERE ip='".getIP().
								   "' AND dns='".gethostbyaddr(getIP())."'");
 	 	$ip_suspect_array = tep_db_fetch_array($ip_suspect_query);

	  	if(tep_not_null($ip_suspect_array['id']) && ($ip_suspect_array['last_access'] != date("Y/m/d H:i")))
	  	{
			  tep_db_query($sql_link,"UPDATE ".TABLE_IP_SUSPECT." SET last_access='" . date("Y/m/d H:i") . 
									"' WHERE id='" . $ip_suspect_array['id'] . "'");				
		  	return true;
	  	}
	  	else{return false;}
	}
	else{return false;}
}


// Enregistrement d'un IP suspect
function save_ip_suspect($sql_link,$type)
{
	if(tep_not_null(getIP()))
	{
		$ctrl_last_access = date("Y/m/d H:i");
		
		tep_db_query($sql_link,"INSERT INTO ".TABLE_IP_SUSPECT."(ip,dns,browser,type,date,heure,last_access) " . 
						  "VALUES ('" . getIP() .
						           "', '" . gethostbyaddr(getIP()) .
						           "', '" . getUser_agent() .
						           "', '" . $type .
					        	   "', now()" .
					           	   ", current_time()" .
					           	   ",'" . $ctrl_last_access . "')");
	}
}



// Stopper une tentative de connexion par robot, pas plus de 5 tentatives d'accès consécutives sont autorisées.

function ip_login_enforce($sql_link)
{
	$compteur_essai_log = 0;
	$date_connect = date("Y/m/d H:i");
	
	// Supression des ip contrôlés dont la date ne correspond plus
	tep_db_query($sql_link,"DELETE FROM ".TABLE_IP_LOGIN." WHERE date_connect <> '".$date_connect."'");
	
	// Récupération puis contrôle des ip qui se sont connectés dans la minute
	$ip_ctrl_query = tep_db_query($sql_link,"SELECT * FROM ".TABLE_IP_LOGIN." WHERE ip='".getIP()."'");
	$ip_ctrl_array = tep_db_fetch_array($ip_ctrl_query);	
	if(isset($ip_ctrl_array) && tep_not_null($ip_ctrl_array['ip']))
	{
		$compteur_essai_log = $ip_ctrl_array['nb_tentatives'] + 1;
		tep_db_query($sql_link,"UPDATE ".TABLE_IP_LOGIN." SET nb_tentatives=" . $compteur_essai_log . 
							   " WHERE ip='" . $ip_ctrl_array['ip'] . "'");	
	}
	else
	{
		$compteur_essai_log = 1;
		tep_db_query($sql_link,"INSERT INTO ".TABLE_IP_LOGIN."(ip,date_connect,nb_tentatives) " . 
						     "VALUES ('" . getIP() .
						       	      "', '" . $date_connect .
						       	      "', 1)");	
	}
	
	
	// Si on a plus de 10 pages édités par minutes alors on rempli la table ip_out
	if($compteur_essai_log > 5)
	{
		save_ip_suspect($sql_link,'auto_login_force');			           
		return true;				           
	}
	else{return false;}
}



/* Information IP de l'utilisateur */
function getIP()
{
	if(getenv('HTTP_X_FORWARDED_FOR'))
	{
		return getenv('HTTP_X_FORWARDED_FOR');
	}
	elseif(getenv('HTTP_CLIENT_IP'))
	{
		return getenv('HTTP_CLIENT_IP');
	}
	else
	{
		return getenv('REMOTE_ADDR');
	}
}

/* Information Navigateur de l'utilisateur */
function getUser_agent()
{
	return getenv('HTTP_USER_AGENT');
}



?>