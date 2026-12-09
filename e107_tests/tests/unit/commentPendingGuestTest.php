<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Which comments awaiting approval a visitor who is not signed in is shown.
 */
class commentPendingGuestTest extends \Test\Unit
{
	const NAME = 'cmtpendwalter';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var int */
	private $news;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getConfig()->set('anon_post', 1)->set('comments_moderate', e_UC_GUEST)->save(false, true, false);

		$this->news = (int) e107::getDb()->createQueryBuilder()->insert('news')->insertGetId(\Test\Rows::publishedNews('cmtpend'));
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->createQueryBuilder()->delete('comments')->where('comment_item_id', $this->news)->where('comment_type', '0')->execute();
		$db->createQueryBuilder()->delete('news')->where('news_id', $this->news)->execute();
		call_user_func($this->restorePrefs);
	}

	public function testAVisitorGivingAnotherVisitorsNameIsNotShownTheirPendingComment()
	{
		e107::getDb()->createQueryBuilder()->insert('comments')->insertGetId(\Test\Rows::comment(array(
			'comment_item_id'     => $this->news,
			'comment_author_name' => self::NAME,
			'comment_datestamp'   => 1000,
			'comment_comment'     => 'cmtpend someone else',
			'comment_blocked'     => 2,
		)));

		$shown = $this->shownToVisitor(self::NAME, '', 'cmtpend someone else');

		self::assertFalse($shown, "a visitor whose session holds another visitor's name was shown that visitor's comment awaiting approval");
	}

	public function testAVisitorGivingTheDefaultNameIsNotShownTheWaitingCommentsLeftWithoutOne()
	{
		$this->runAsVisitor($this->entering('', 'cmtpend left unnamed'));

		$shown = $this->shownToVisitor('Anonymous', '', 'cmtpend left unnamed');

		self::assertSame(array(array(0, 'Anonymous', 2)), $this->commentsSaying('cmtpend left unnamed'),
			'a comment left without a name was not entered as an anonymous one awaiting approval');
		self::assertFalse($shown, "a visitor whose session holds the default name was shown another visitor's comment left without one");
	}

	public function testAVisitorIsShownTheCommentTheyEnteredWhileItAwaitsApproval()
	{
		$shown = $this->shownToVisitor(self::NAME, 'cmtpend my own', 'cmtpend my own');

		self::assertSame(array(array(0, self::NAME, 2)), $this->commentsSaying('cmtpend my own'),
			'the visitor\'s comment was not entered as awaiting approval');
		self::assertTrue($shown, 'a visitor was not shown the comment they entered while it awaits approval');
	}

	/**
	 * Renders the item's comments in a child not signed in whose session holds $name, as comment.php leaves it, having first entered $text under that name when given.
	 *
	 * @param string $name
	 * @param string $text a comment the child enters as news.php does, or '' for none
	 * @param string $sought
	 * @return bool whether the rendered comments hold $sought
	 */
	private function shownToVisitor($name, $text, $sought)
	{
		$php = "\$_SESSION['comment_author_name'] = ".var_export($name, true)."; ";
		if ($text !== '')
		{
			$php .= $this->entering($name, $text);
		}
		$php .= "\$page = e107::getComment()->getComments('news', ".$this->news."); ";
		$php .= "fwrite(STDERR, strpos(\$page['comments'], ".var_export($sought, true).") !== false ? '@@SHOWN@@' : '@@HIDDEN@@'); ";

		return strpos($this->runAsVisitor($php), '@@SHOWN@@') !== false;
	}

	/**
	 * @param string $name what the form's author_name field carries
	 * @param string $text
	 * @return string PHP entering $text on the item as news.php does
	 */
	private function entering($name, $text)
	{
		$php = "\$_POST = ".var_export(array('commentsubmit' => 'Submit', 'author_name' => $name, 'comment' => $text, 'subject' => 'cmtpend'), true)."; ";

		return $php."e107::getComment()->enter_comment(\$_POST['author_name'], \$_POST['comment'], 'news', ".$this->news.", 0, \$_POST['subject']); ";
	}

	/**
	 * @param string $php
	 * @return string everything a child not signed in printed while running $php
	 */
	private function runAsVisitor($php)
	{
		list($output, $status) = $this->runInBootedCliDefining(self::VISITOR, "fwrite(STDERR, USER ? '@@SIGNED-IN@@' : '@@VISITOR@@'); ".$php, self::BUFFERED);
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the child did not return:\n".$printed);
		self::assertStringContainsString('@@VISITOR@@', $printed, "the child was signed in:\n".$printed);

		return $printed;
	}

	/**
	 * @param string $text
	 * @return array the author id, name and blocked state of each comment on the item holding this text
	 */
	private function commentsSaying($text)
	{
		$rows = e107::getDb()->createQueryBuilder()
			->select('comment_author_id', 'comment_author_name', 'comment_blocked')->from('comments')
			->where('comment_item_id', $this->news)
			->where('comment_comment', $text)
			->fetchAll();

		return array_map(function ($row)
		{
			return array((int) $row['comment_author_id'], $row['comment_author_name'], (int) $row['comment_blocked']);
		}, $rows);
	}
}
