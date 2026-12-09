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



class _blank_related // include plugin-folder in the name.
{


	/**
	 * Each item gives 'title', 'url', 'summary', 'image' and 'author_id', the user id of the item's author.
	 * The related list expands shortcodes in the summary only when that author is an administrator; without an author_id they show as written.
	 *
	 * @param string $tags comma-separated keywords of the item being viewed
	 * @param array $parm 'current' (the id of the item being viewed) and 'limit'
	 * @return array|null
	 */
	function compile($tags,$parm=array())
	{
		$sql = e107::getDb();
		$items = array();

		$tag_regexp = "(^|,)(".str_replace(",", "|", $tags).")(,|$)";

		$qb = $sql->createQueryBuilder();
		$rows = $qb
			->select('*')->from('_blank')
			->where('_blank_id', '!=', (int) $parm['current'])
			->andWhere($qb->expr()->regexp('_blank_keywords', $tag_regexp))
			->orderBy('_blank_datestamp', 'DESC')
			->setMaxResults((int) $parm['limit'])
			->fetchAll();

		if($rows)
		{
			foreach($rows as $row)
			{

				$items[] = array(
					'title'			=> varset($row['blank_title']),
					'url'			=> e107::url('_blank', 'other', $row),
					'summary'		=> varset($row['blank_summary']),
					'image'			=> '{e_PLUGIN}_blank/images/image.png',
					'author_id'		=> (int) varset($row['blank_author_id'], 0),
				);
			}

			return $items;
	    }
	//	elseif(ADMIN)
	//	{
		//	return array(array('title'=>$query,'url'=>''));	
	//	}
	}
	
}



