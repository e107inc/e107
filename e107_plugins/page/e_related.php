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

		$qb = $sql->createQueryBuilder();
		$keywords = array();
		foreach(explode(',', $tags) as $tag)
		{
			$keywords[] = $qb->expr()->findInSet('page_metakeys', $tag);
		}

		$rows = $qb->select('*')->from('page')
			->where('page_id', '!=', (int) $parm['current'])
			->where(\e107\Userclass\Membership::current()->predicate('page_class'))
			->where($qb->expr()->anyOf(...$keywords))
			->orderBy('page_datestamp', 'DESC')
			->setMaxResults((int) $parm['limit'])
			->fetchAll();

		if($rows)
		{
			foreach($rows as $row)
			{
				$row    = pageHelper::addSefFields($row);
				
				$route = !empty($row['page_chapter']) ? 'page/view/index' : 'page/view/other';

				$items[] = array(
					'title'			=> $row['page_title'],
					'url'			=> e107::getUrl()->create($route, $row), // '{e_BASE}news.php?extend.'.$row['news_id'],
					'summary'		=> $row['page_metadscr'],
					'image'			=> (!empty($row['menu_image']) && !e107::getParser()->isVideo($row['menu_image'])) ? $row['menu_image'] : $row['page_metaimage']
				);
			}
			
			return $items;
	    }

	}
	
}



