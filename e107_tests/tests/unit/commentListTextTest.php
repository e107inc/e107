<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The text of a comment in a list of comments, as {@see comment::getCommentData()} returns it.
 */
class commentListTextTest extends \Codeception\Test\Unit
{
	const CODES = "cmtlist [b]bold[/b] a[0] [ b\n] c ] [";

	public function testTheCodesAreLeftOutAndTheTextStays()
	{
		$db = e107::getDb();
		$news = (int) $db->insert('news', \Test\Rows::news(array('news_title' => 'cmtlist', 'news_datestamp' => time() - 60, 'news_start' => 0)));
		$comments = array();

		foreach (array(self::CODES, 'cmtlist ' . str_repeat('[', 64000) . "\n]") as $text)
		{
			$comments[] = (int) $db->insert('comments', \Test\Rows::comment(array('comment_item_id' => $news, 'comment_comment' => $text, 'comment_datestamp' => time())));
		}

		$jit = ini_set('pcre.jit', '0');
		$before = getrusage();

		try
		{
			$shown = array();

			foreach ((array) e107::getComment()->getCommentData(10) as $entry)
			{
				if (strpos((string) $entry['comment_comment'], 'cmtlist') !== false)
				{
					$shown[] = trim(html_entity_decode(strip_tags($entry['comment_comment']), ENT_QUOTES, 'UTF-8'));
				}
			}
		}
		finally
		{
			if ($jit !== false)
			{
				ini_set('pcre.jit', $jit);
			}

			$db->delete('comments', 'comment_id IN (' . implode(',', $comments) . ')');
			$db->delete('news', 'news_id = ' . $news);
		}

		$after = getrusage();
		sort($shown);
		self::assertSame(array('cmtlist ' . str_repeat('[', 64000) . ']', 'cmtlist bold a [ b] c ] ['), $shown);
		self::assertLessThan(5, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
	}
}
