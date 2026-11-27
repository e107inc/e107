<?php
/*
 * e107 website system
 *
 * Copyright (C) 2009-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */


if (!defined('e107_INIT'))
{ 
	require_once(__DIR__.'/../../class2.php');
}

if (!e107::isInstalled('banner'))
{
	e107::redirect();
	exit;
}

// e107::includeLan(e_PLUGIN."banner/languages/".e_LANGUAGE."_banner.php"); // TODO
e107::lan('banner');



$sql = e107::getDb();
$mes = e107::getMessage();
$frm = e107::getForm();

// When a banner is clicked 
if(e_QUERY) 
{
	$query_string = intval(e_QUERY);
	$row = $sql->createQueryBuilder()->select('*')->from('banner')
		->where('banner_id', $query_string)
		->fetchRow(); // select the banner
	$ip = e107::getIPHandler()->getIP();
	$newip = (strpos($row['banner_ip'], "{$ip}^") !== FALSE) ? $row['banner_ip'] : "{$row['banner_ip']}{$ip}^"; // what does this do?
	$sql->createQueryBuilder()->update('banner')->setExpression('banner_clicks', 'banner_clicks + 1')->set('banner_ip', $newip)->where('banner_id', (int) $query_string)->execute();
//	header("Location: {$row['banner_clickurl']}");
	e107::redirect($row['banner_clickurl'], 301, true);
	exit;
}

if (empty($BANNER_LOGIN_TABLE) || empty($BANNER_TABLE) || empty($BANNER_TABLE_START) || empty($BANNER_TABLE_END))
{
	$BANNER_TABLE_START = '';
	$BANNER_TABLE_END = '';
	$BANNER_TABLE = '';
	$BANNER_LOGIN_TABLE = '';

	if(file_exists(THEME.'templates/banner/banner_template.php')) // v2.x location.
	{
		require_once (THEME.'templates/banner/banner_template.php');
	}
	elseif(file_exists(THEME."banner_template.php")) 
	{
		require_once(THEME."banner_template.php");
	} 
	else 
	{
		require_once("banner_template.php");
	}
}

	
require_once(HEADERF);
	
if (isset($_POST['clientsubmit'])) 
{
	e107::coreLan('admin', true);
	
	$clean_login 	= $tp->toDB($_POST['clientlogin']);
	$clean_password = $tp->toDB($_POST['clientpassword']);
	$row = false;
	
	// check login
	// TODO: massive clean-up (integrate e107 users, proper login handling, password encryption for new and existing records)
	if (is_string($clean_login) && is_string($clean_password))
	{
		$row = $sql->createQueryBuilder()->select('*')->from('banner')
			->where('banner_clientlogin', $clean_login)
			->where('banner_clientpassword', $clean_password)
			->where('banner_clientlogin', '!=', '')
			->where('banner_clientpassword', '!=', '')
			->fetchRow();
	}

	if (!$row) {
		$mes->addError(BANNERLAN_20);
		$ns->tablerender(LAN_PLUGIN_BANNER_NAME, $mes->render());
		require_once(FOOTERF);
		exit;
	}

	$banner_total = $sql->createQueryBuilder()->select('*')->from('banner')->where('banner_clientname', $row['banner_clientname'])->execute();
	
	// check 
	if(!$banner_total) 
	{	
		$mes->addInfo(LAN_NO_RECORDS_FOUND.": ".LAN_PLUGIN_BANNER_NAME); 
		$ns->tablerender(LAN_PLUGIN_BANNER_NAME, $mes->render());
		require_once(FOOTERF);
		exit;
	} 
	else 
	{
		$textstring = '';
		while ($row = $sql->fetch()) 
		{			 
			$start_date = ($row['banner_startdate'] ? $tp->toDate($row['banner_startdate'], "%d %B %Y") : BANNERLAN_31);
			$end_date 	= ($row['banner_enddate'] ? $tp->toDate($row['banner_enddate'], "%d %B %Y") : BANNERLAN_31);

			$scArray = array();
			$scArray['BANNER_TABLE_CLICKPERCENTAGE'] 		= ($row['banner_clicks'] && $row['banner_impressions'] ? round(($row['banner_clicks'] / $row['banner_impressions']) * 100)."%" : "-");
			$scArray['BANNER_TABLE_IMPRESSIONS_LEFT']		= ($row['banner_impurchased'] ? $row['banner_impurchased'] - $row['banner_impressions'] : BANNERLAN_30);
			$scArray['BANNER_TABLE_IMPRESSIONS_PURCHASED']  = ($row['banner_impurchased'] ? $row['banner_impurchased'] : BANNERLAN_30);
			$scArray['BANNER_TABLE_CLIENTNAME'] 			= $tp->attributeValue($row['banner_clientname']);
			$scArray['BANNER_TABLE_BANNER_ID']			    = $row['banner_id'];
			$scArray['BANNER_TABLE_BANNER_CLICKS'] 		    = $row['banner_clicks'];
			$scArray['BANNER_TABLE_BANNER_IMPRESSIONS'] 	= $row['banner_impressions'];
			$scArray['BANNER_TABLE_ACTIVE'] 				= BANNERLAN_STATS_VISIBILITY." ".($row['banner_active'] != "255" ? LAN_YES : "<b>".LAN_NO."</b>");
			$scArray['BANNER_TABLE_STARTDATE']				= BANNERLAN_STATS_START." ".$start_date;
			$scArray['BANNER_TABLE_ENDDATE']				= BANNERLAN_STATS_END." ".$end_date;
			
			if ($row['banner_ip']) 
			{
				$tmp = explode("^", $row['banner_ip']);
				$scArray['BANNER_TABLE_IP_LAN'] = (count($tmp)-1);
				$scArray['BANNER_TABLE_IP'] = '';
				
				for($a = 0; $a <= (count($tmp)-2); $a++) {
					$scArray['BANNER_TABLE_IP'] .= $tmp[$a]."<br />";
				}
			}

			$textstring .= $tp->parseTemplate($BANNER_TABLE, true, $scArray);
		}
	}
	

	$textstart = $tp->parseTemplate($BANNER_TABLE_START, true, $scArray);
	$textend = $tp->parseTemplate($BANNER_TABLE_END, true, $scArray);
	$text = $textstart.$textstring.$textend;
	 
	$ns->tablerender(LAN_PLUGIN_BANNER_NAME, $text);
	 
	require_once(FOOTERF);
	exit;
}
	
$scArray = array();
$scArray['BANNER_LOGIN_TABLE_LOGIN'] 	= $frm->text("clientlogin");
$scArray['BANNER_LOGIN_TABLE_PASSW'] 	= $frm->password("clientpassword", '');
$scArray['BANNER_LOGIN_TABLE_SUBMIT'] 	= $frm->button("clientsubmit", LAN_CONTINUE, "submit");

$text = $tp->parseTemplate($BANNER_LOGIN_TABLE, true, $scArray);

$ns->tablerender(BANNERLAN_19, $text);
	
require_once(FOOTERF);



