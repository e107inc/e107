<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * PHP that a booted child runs to seed a news item and to remove it again, for the tests that search for one.
 */
final class NewsSeed
{
	/**
	 * @param string $title
	 * @param string $category the news_category value, as PHP the child evaluates
	 * @return string PHP that inserts the item and leaves its id in $news
	 */
	public static function php($title, $category)
	{
		$title = var_export((string) $title, true);

		return "\$news = e107::getDb()->insert('news', array('news_title' => ".$title.", 'news_body' => '', "
			. "'news_extended' => '', 'news_summary' => '', 'news_meta_description' => '', "
			. "'news_thumbnail' => '', 'news_category' => ".$category.", 'news_datestamp' => time() - 60, "
			. "'news_start' => 0, 'news_end' => 0, 'news_class' => 0, 'news_render_type' => 0)); ";
	}

	/**
	 * @param string $title the title the item was seeded under
	 * @param string[] $deletes PHP expressions deleting the case's other rows, each false when its delete fails
	 * @return string PHP that deletes the item and those rows, then exits non-zero with the database's reasons if any delete failed
	 */
	public static function removal($title, array $deletes = array())
	{
		$title = var_export((string) $title, true);

		array_unshift($deletes, "e107::getDb()->delete('news', \"news_title = '\".e107::getDb()->escape(".$title.").\"'\")");

		$php = "\$failed = array(); ";

		foreach($deletes as $delete)
		{
			$php .= "if((".$delete.") === false) { \$failed[] = e107::getDb()->getLastErrorText(); } ";
		}

		return $php."if(\$failed) { echo 'The case left rows behind: '.implode('; ', \$failed); exit(1); } ";
	}
}
