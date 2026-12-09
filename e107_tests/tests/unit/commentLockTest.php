<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A moderator's lock on an item's comments, or on one comment, against a member who posts without the form.
 */
class commentLockTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const MEMBER = 'cmtlockmember';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var int */
	private $news;

	/** @var int */
	private $otherNews;

	/** @var int */
	private $member;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getConfig()->set('comments_sort', 'desc')->set('nested_comments', 1)->save(false, true, false);

		$db = e107::getDb();
		$this->news = (int) $db->insert('news', \Test\Rows::publishedNews('cmtlock'));
		$this->otherNews = (int) $db->insert('news', \Test\Rows::publishedNews('cmtlock other'));
		$this->member = (int) $db->insert('user', \Test\Rows::user(array(
			'user_name'      => self::MEMBER,
			'user_loginname' => self::MEMBER,
			'user_email'     => self::MEMBER.'@example.com',
		)));

		self::assertGreaterThan(0, $this->news);
		self::assertGreaterThan(0, $this->otherNews);
		self::assertGreaterThan(0, $this->member);
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('comments', "comment_type = '0' AND comment_item_id IN (".(int) $this->news.", ".(int) $this->otherNews.")");
		$db->delete('news', 'news_id IN ('.(int) $this->news.', '.(int) $this->otherNews.')');
		$db->delete('user', 'user_id = '.(int) $this->member);
		call_user_func($this->restorePrefs);
	}

	public function testAMemberCannotCommentWhereTheLockWithholdsTheForm()
	{
		$this->seed('cmtlock locked', 1000, 1);

		$this->enterAs($this->memberConstants(), 'cmtlock past the lock', 0);

		self::assertSame(0, $this->countSaying('cmtlock past the lock'),
			'a member commented on an item whose page withholds the form because its comments are locked');
	}

	public function testAMemberCannotReplyToALockedComment()
	{
		$this->seed('cmtlock open', 1000, 0);
		$locked = $this->seed('cmtlock locked', 2000, 1);

		$this->enterAs($this->memberConstants(), 'cmtlock reply to locked', $locked);
		$this->enterAs($this->memberConstants(), 'cmtlock beside locked', 0);

		self::assertSame(0, $this->countSaying('cmtlock reply to locked'), 'a member replied to a locked comment');
		self::assertSame(1, $this->countSaying('cmtlock beside locked'),
			'a member could not comment on an item whose page offers the form beside a locked comment');
	}

	public function testAReplyToNoCommentOfTheItemDoesNotOpenALockedItem()
	{
		$this->seed('cmtlock locked', 1000, 1);
		$elsewhere = $this->seed('cmtlock elsewhere', 1000, 0, $this->otherNews);

		$this->enterAs($this->memberConstants(), 'cmtlock reply elsewhere', $elsewhere);
		$this->enterAs($this->memberConstants(), 'cmtlock reply to nothing', 2147483647);

		self::assertSame(0, $this->countSaying('cmtlock reply elsewhere'),
			"a member commented on a locked item as a reply to another item's comment");
		self::assertSame(0, $this->countSaying('cmtlock reply to nothing'),
			'a member commented on a locked item as a reply to a comment that does not exist');
	}

	public function testWithoutNestedCommentsAReplyDoesNotOpenALockedItem()
	{
		e107::getConfig()->set('nested_comments', 0)->save(false, true, false);
		$open = $this->seed('cmtlock open', 2000, 0);
		$this->seed('cmtlock locked', 1000, 1);

		$this->enterAs($this->memberConstants(), 'cmtlock flat reply', $open);

		self::assertSame(0, $this->countSaying('cmtlock flat reply'),
			'a member commented on a locked item without nested comments by replying to one of its comments');
	}

	public function testAModeratorMayStillCommentOnALockedItem()
	{
		$locked = $this->seed('cmtlock locked', 1000, 1);

		$this->enterAs(array(), 'cmtlock moderator comment', 0);
		$this->enterAs(array(), 'cmtlock moderator reply', $locked);

		self::assertSame(1, $this->countSaying('cmtlock moderator comment'), "the lock refused a moderator's comment");
		self::assertSame(1, $this->countSaying('cmtlock moderator reply'), "the lock refused a moderator's reply");
	}

	/**
	 * @param string $text
	 * @param int $datestamp
	 * @param int $lock
	 * @param int|null $news the news item it is on, {@see self::$news} when null
	 * @return int the comment's id
	 */
	private function seed($text, $datestamp, $lock, $news = null)
	{
		$id = (int) e107::getDb()->insert('comments', \Test\Rows::comment(array(
			'comment_item_id'     => $news === null ? $this->news : $news,
			'comment_author_id'   => 1,
			'comment_author_name' => 'admin',
			'comment_datestamp'   => $datestamp,
			'comment_comment'     => $text,
			'comment_lock'        => $lock,
		)));

		self::assertGreaterThan(0, $id);

		return $id;
	}

	/**
	 * @return array the constants of {@see self::MEMBER} signed in, defined before the child's boot could define the CLI's administrator
	 */
	private function memberConstants()
	{
		return array(
			'USER'           => true,
			'USERID'         => $this->member,
			'USERNAME'       => self::MEMBER,
			'USEREMAIL'      => self::MEMBER.'@example.com',
			'ADMIN'          => false,
			'ADMINPERMS'     => '',
			'GUEST'          => false,
			'USERCLASS_LIST' => '253,251,0',
			'e_CLASS_REGEXP' => '(^|,)(253|251|0)(,|$)',
		);
	}

	/**
	 * Enters a comment as news.php does, in a child signed in with $constants, or as the CLI's administrator when empty.
	 *
	 * @param array $constants
	 * @param string $text
	 * @param int $pid the comment replied to, 0 for none
	 * @return void
	 */
	private function enterAs(array $constants, $text, $pid)
	{
		$php = "\$_POST = ".var_export(array('commentsubmit' => 'Submit', 'author_name' => '', 'comment' => $text, 'subject' => 'cmtlock'), true)."; ";
		$php .= "fwrite(STDERR, '@@USERID-'.USERID.'@@'); ";
		$php .= "e107::getComment()->enter_comment(\$_POST['author_name'], \$_POST['comment'], 'news', ".$this->news.", ".(int) $pid.", \$_POST['subject']); ";

		list($output, $status) = $this->runInBootedCliDefining($constants, $php, self::buffered());
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the child did not return:\n".$printed);
		self::assertStringContainsString('@@USERID-'.(empty($constants) ? 1 : $this->member).'@@', $printed, "the child was someone else:\n".$printed);
	}

	/**
	 * @param string $text
	 * @return int how many comments on the item hold this text
	 */
	private function countSaying($text)
	{
		return (int) e107::getDb()->count('comments', '(*)',
			"comment_item_id = ".(int) $this->news." AND comment_comment = '".e107::getParser()->toDB($text)."'");
	}
}
