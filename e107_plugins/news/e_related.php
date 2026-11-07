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



class news_related // include plugin-folder in the name.
{


	function compile($tags,$parm=array())
	{
		$items = array();
		$limit = (int) $parm['limit'];

		if($limit < 1)
		{
			return null;
		}

		$qb = e107::getDb()->createQueryBuilder();
		$keywords = array();
		foreach(explode(',', $tags) as $tag)
		{
			$keywords[] = $qb->expr()->findInSet('n.news_meta_keywords', $tag);
		}

		/** @var e_news_tree $tree */
		$tree = e107::getObject('e_news_tree');
		$tree->setParam('nocount', true);
		$rows = $tree->loadJoinActive(0, true, array(
			'db_where'  => 'n.news_id != '.(int) $parm['current'].' AND ('.$qb->expr()->anyOf(...$keywords)->getSql().')',
			'db_params' => $qb->getParameters(),
			'db_limit'  => $limit,
		))->toArray();

		if($rows)
		{
			foreach($rows as $row)
			{
				$thumbs = !empty($row['news_thumbnail']) ?  explode(",",$row['news_thumbnail']) : array();

				$items[] = array(
					'title'			=> varset($row['news_title']),
					'url'			=> e107::getUrl()->create('news/view/item',$row), // '{e_BASE}news.php?extend.'.$row['news_id'],
					'summary'		=> varset($row['news_summary']),
					'image'			=> varset($thumbs[0]),
					'date'			=> e107::getParser()->toDate(varset($row['news_datestamp']), 'short'),
				);
			}

			return $items;
	    }
		//elseif(ADMIN)
		//{
		//	return array(array('title'=>$query,'url'=>''));	
		//}
	}
	
}




