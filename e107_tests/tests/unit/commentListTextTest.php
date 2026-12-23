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
		self::assertSame(array('cmtlist ' . str_repeat('[', 64000) . ']', 'cmtlist bold a [ b] c ] ['), $this->listed(array(self::CODES, 'cmtlist ' . str_repeat('[', 64000) . "\n]")));
	}

	public function testTheTextOfAHideBlockIsLeftOut()
	{
		self::assertSame(array('cmtlist open closing', 'cmtlist plain'), $this->listed(array('cmtlist open [hide]pelicanword [b]walrusword[/b][/hide] closing', 'cmtlist [HIDE=x]pelicanword[/HIDE]plain')));
	}

	public function testAHideTagWithoutABlockIsShownAsOnThePageOfTheComment()
	{
		$texts = array('cmtlist open [HIDE] pelicanword [h[/hide] closing', 'cmtlist use the [hide] tag [b]like[/b] that');
		$page = array();

		foreach ($texts as $text)
		{
			$page[] = trim(preg_replace('/\s+/', ' ', strip_tags(e107::getParser()->toHTML($text, true))));
		}

		self::assertStringNotContainsString('pelicanword', $page[0]);
		self::assertStringContainsString('tag like that', $page[1]);
		self::assertSame($page, $this->listed($texts));
	}

	public function testTheLinesOfACommentWithAHideTagStayApart()
	{
		self::assertSame(array('cmtlist one two the [hide] tag'), $this->listed(array("cmtlist one\ntwo the [hide] tag"), ' '));
	}

	public function testALongCommentIsListedUpToItsFirstHideTagWithoutABlock()
	{
		$texts = array(
			'cmtlist a before '.str_repeat('[/hide][hide ', 5000),
			'cmtlist b [hide]pelicanword[/hide]between '.str_repeat('[b]c[/b]', 600).' [hide]walrusword',
			'cmtlist c before [hide '.str_repeat('<', 60000),
		);

		self::assertSame(array('cmtlist a before', 'cmtlist b between '.str_repeat('c', 600), 'cmtlist c before'), $this->listed($texts));
	}

	/**
	 * @dataProvider longBlocks
	 */
	public function testALongCommentIsListedInStepWithItsLength($text)
	{
		$shown = $this->listed(array('cmtlist ' . $text));

		self::assertCount(1, $shown);
		self::assertStringNotContainsString('pelicanword', $shown[0]);
	}

	public function longBlocks()
	{
		return array(
			array(str_repeat('[hide]pelicanword[/hide]', 2600)),
			array(str_repeat('[hide]', 5000) . 'pelicanword' . str_repeat('[/hide]', 4800)),
			array(str_repeat('[hide', 12000)),
			array(str_repeat('[/hide', 10000)),
		);
	}

	/**
	 * @param string[] $texts comments on one news item, each beginning with cmtlist
	 * @return string[] what the list shows of each, sorted
	 */
	private function listed(array $texts, $lineBreak = '')
	{
		$db = e107::getDb();
		$news = (int) $db->insert('news', \Test\Rows::news(array('news_title' => 'cmtlist', 'news_datestamp' => time() - 60, 'news_start' => 0)));
		$comments = array();

		foreach ($texts as $text)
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
					$shown[] = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<br', $lineBreak.'<br', $entry['comment_comment'])), ENT_QUOTES, 'UTF-8')));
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
		self::assertLessThan(5, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
		sort($shown);

		return $shown;
	}
}
