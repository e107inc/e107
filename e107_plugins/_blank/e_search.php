<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2014 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 * 
 * blank e_search addon 
 */
 

if (!defined('e107_INIT')) { exit; }

// v2.x e_search addon.


class _blank_search extends e_search // include plugin-folder in the name.
{
		
	function config()
	{	
		$search = array(
			'name'			=> "Blank Plugin",
			'table'			=> 'blank',

			'advanced' 		=> array(
								'date'	=> array('type'	=> 'date', 		'text' => LAN_DATE_POSTED),
								'author'=> array('type'	=> 'author',	'text' => LAN_SEARCH_61)
							),
							
			'return_fields'	=> array('blank_id', 'blank_name', 'blank_folder', 'blank_date'),
			'search_fields'	=> array('blank_name' => '1', 'blank_folder' => '1'), // fields and weights.
			
			'order'			=> array('blank_date' => 'DESC'),
			'refpage'		=> '_blank.php'
		);


		return $search;
	}



	/* Compile Database data for output */
	function compile($row)
	{
		$tp = e107::getParser();

		$res = array();
	
		$res['link'] 		= e_PLUGIN."_blank/_blank.php?".$row['blank_id'].".fs";
		$res['pre_title'] 	= "";
		$res['title'] 		= $row['blank_name'];
		$res['summary'] 	= $row['blank_folder'];
		$res['detail'] 		= $tp->toDate($row['blank_date'], "long");

		return $res;
		
	}



	/**
	 * Optional - Advanced Where
	 * @param $parm - data returned from $_GET (ie. advanced fields included. in this case 'date' and 'author' )
	 */
	function where($parm=null)
	{
		$tp = e107::getParser();

		$qry = "";
		
		if (vartrue($parm['time']) && is_numeric($parm['time'])) 
		{
			$qry .= " blank_date ".($parm['on'] == 'new' ? '>=' : '<=')." '".(time() - $parm['time'])."' AND";
		}

		if (vartrue($parm['author'])) 
		{
			$authorId = $this->authorId($parm['author']);
			$qry .= $authorId ? " blank_author = '".$authorId."' AND" : " blank_author IN (SELECT user_id FROM ".MPREFIX."user WHERE user_name LIKE '%".addcslashes((string) $tp -> toDB($parm['author']), '#')."%') AND";
		}
		
		return $qry;
	}
	

}

