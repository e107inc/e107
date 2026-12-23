<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Sitelinks configuration module - News
 *
 * $URL: https://e107.svn.sourceforge.net/svnroot/e107/trunk/e107_0.8/e107_plugins/news/e_sitelink.php $
 * $Id: e_sitelink.php 12401 2011-11-25 17:53:20Z secretr $
 *
*/

if (!defined('e107_INIT')) { exit; }

//TODO Lans

class news_featurebox // include plugin-folder in the name.
{
	function config()
	{	
		$links = array();
			
		$links[] = array( // render_type 
			'name'			=> "Featurebox",
			'function'		=> "process",
			'description' 	=> ""
		);	
		
		return $links;
	}
	
	

	function process() 
	{
		$fbox = array();

		$qb = e107::getDb()->createQueryBuilder();
		$rows = $qb->select('*')->from('news')
			->where(e_news_item::visibleTo(\e107\Userclass\Membership::current(), ''))
			->where($qb->expr()->findInSet('news_render_type', 5))
			->orderBy('news_datestamp', 'DESC')
			->setMaxResults(10)
			->fetchAll();

		if($rows)
		{
			$news = e107::getScBatch('news');
			$shown = $news->getScVar('news_item');
			foreach($rows as $row)
			{
				$news->setScVar('news_item', $row);
				$image = $news->handleMultiple(array());
				$fbox[] = array(
					'title'			=> $row['news_title'],
					'url'			=> '{e_BASE}news.php?extend.'.$row['news_id'],
					'body'			=> e107::getParser()->storedHtmlWithoutScript($row['news_summary'], false),
					'image'			=> varset($image['file']),
					'class'			=> $row['news_class']
				);
			}
			$news->setScVar('news_item', $shown);

			return $fbox;
	    };
	}
	
}



