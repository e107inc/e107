<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2014 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Related configuration module - News
 *
 *
*/

if (!defined('e107_INIT')) { exit; }



class page_related // replace 'e_' with 'plugin-folder_' 
{

	public function compile($tags,$parm=array())
	{
		$sql = e107::getDb();
		$items = array();

		$keywords = array();
		foreach(explode(',', $tags) as $tag)
		{
			$keywords[] = "FIND_IN_SET('".$sql->escape($tag)."', page_metakeys)";
		}

		$query = "SELECT * FROM #page WHERE page_id != ".(int) $parm['current']." AND page_class REGEXP '".e_CLASS_REGEXP."' AND page_password LIKE '' AND (".implode(' OR ', $keywords).")  ORDER BY page_datestamp DESC LIMIT ".(int) $parm['limit'];
				
		if($sql->gen($query))
		{		
			while($row = $sql->fetch())
			{
				$row    = pageHelper::addSefFields($row);
				
				$route = !empty($row['page_chapter']) ? 'page/view/index' : 'page/view/other';

				$items[] = array(
					'title'			=> $row['page_title'],
					'url'			=> e107::getUrl()->create($route, $row), // '{e_BASE}news.php?extend.'.$row['news_id'],
					'summary'		=> $row['page_metadscr'],
					'author_id'		=> $row['page_author'],
					'image'			=> $row['menu_image']
				);
			}
			
			return $items;
	    }

	}
	
}



