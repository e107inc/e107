<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A comment's author name, which the Comments Manager can set for a comment with no member behind it.
 */
class commentAuthorNameTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const STORED = '<b title=&quot;x onmouseover=cmtauthor y&quot;>n</b>';

	const PLAIN = 'Tom&#039;s &amp; co';

	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testTheAuthorNameIsPrintedAsText()
	{
		require_once(e_CORE.'shortcodes/batch/comment_shortcodes.php');

		$guest = $this->username(array('comment_author_id' => 0, 'comment_author_name' => self::STORED));
		self::assertSame(array(), $this->handlerAttributes($guest), '{USERNAME} printed a guest name as markup: '.$guest);
		self::assertSame(self::PLAIN, $this->username(array('comment_author_id' => 0, 'comment_author_name' => self::PLAIN)), 'a plain guest name must print as before');

		$member = $this->username(array('comment_author_id' => 1, 'comment_author_name' => self::STORED));
		self::assertSame(array(), $this->handlerAttributes($member), '{USERNAME} printed a member name as markup: '.$member);

		$db = e107::getDb();
		self::assertNotFalse($db->createQueryBuilder()->insert('news')->values(\Test\Rows::news(array('news_title' => 'cmtauthor', 'news_datestamp' => time() - 60, 'news_start' => 0)))->execute());
		$news = (int) $db->lastInsertId();
		self::assertNotFalse($db->createQueryBuilder()->insert('comments')->values(\Test\Rows::comment(array('comment_item_id' => $news, 'comment_author_name' => self::STORED, 'comment_comment' => 'cmtauthor', 'comment_datestamp' => time())))->execute());
		$comment = (int) $db->lastInsertId();

		try
		{
			$menu = '';
			foreach((array) e107::getComment()->getCommentData(10) as $entry)
			{
				if(strpos((string) $entry['comment_comment'], 'cmtauthor') !== false)
				{
					$menu = $entry['comment_author'];
				}
			}
			self::assertNotSame('', $menu, 'the comments menu data does not hold the comment');
			self::assertSame(array(), $this->handlerAttributes($menu), 'the comments menu data holds the name as markup: '.$menu);

			putenv('QUERY_STRING=mode=main&action=list');
			$seed = "\$_GET = array('mode' => 'main', 'action' => 'list'); e107::getUser()->setData(e107::user(1)); ";
			$page = $this->renderInBootedCli('e107_admin/comment.php', $seed, self::BUFFERED);
			self::assertSame(1, preg_match('#<table[^>]*adminlist.*?</table>#s', $page, $list), "the page drew no list:\n".$page);
			self::assertStringContainsString('cmtauthor', $list[0], "the list does not show the comment:\n".$list[0]);
			self::assertSame(array(), $this->handlerAttributes($list[0]), 'the comments list printed the name as markup: '.$list[0]);
		}
		finally
		{
			$db->createQueryBuilder()->delete('comments')->where('comment_id', $comment)->execute();
			$db->createQueryBuilder()->delete('news')->where('news_id', $news)->execute();
		}
	}

	/**
	 * @param array $comment the comment's author columns
	 * @return string what {USERNAME} prints for it
	 */
	private function username(array $comment)
	{
		$sc = new comment_shortcodes();
		$sc->setVars($comment);

		return trim($sc->sc_username());
	}
}
