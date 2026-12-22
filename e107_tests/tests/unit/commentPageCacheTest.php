<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * comment.php's cached page of an item's comments, which everyone sharing the visitor's classes is served.
 */
class commentPageCacheTest extends \Test\Unit
{
	use \Test\ExtendedFieldViewers;

	const AUTHOR = 'cmtcacheauthor';

	const READER = 'cmtcachereader';

	const MEMBER_CLASSES = '253,247,251,0';

	const ADMIN_CLASSES = '253,254,251,0';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var int */
	private $news;

	/** @var int[] user ids by name */
	private $members = array();

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getConfig()->set('cachestatus', 1)->set('comments_sort', 'desc')->set('nested_comments', 1)->save(false, true, false);
		e107::getCache()->clear();

		$db = e107::getDb();
		$this->news = (int) $db->createQueryBuilder()->insert('news')->insertGetId(\Test\Rows::publishedNews('cmtcache'));
		foreach (array(self::AUTHOR, self::READER) as $name)
		{
			$this->members[$name] = (int) $db->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user(array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_email'     => $name.'@example.com',
			)));
		}

		$this->seed('cmtcache open to all', 1, 'admin', 1000, 0);
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->createQueryBuilder()->delete('comments')->where('comment_item_id', $this->news)->where('comment_type', '0')->execute();
		$db->createQueryBuilder()->delete('news')->where('news_id', $this->news)->execute();
		$db->createQueryBuilder()->delete('user')->whereIn('user_id', array_values($this->members))->execute();
		$this->dropExtendedFields($this->members[self::AUTHOR]);
		e107::getCache()->clear();
		call_user_func($this->restorePrefs);
	}

	public function testAMembersWaitingCommentOnALockedItemIsNotServedToTheMembersSharingTheirClasses()
	{
		$this->seed('cmtcache awaiting approval', $this->members[self::AUTHOR], self::AUTHOR, 2000, 2);
		$this->lock();

		$authorPage = $this->pageAs($this->member(self::AUTHOR));
		$readerPage = $this->pageAs($this->member(self::READER));
		$this->seed('cmtcache after the reader', 1, 'admin', 3000, 0);
		$this->lock();
		$readerAgain = $this->pageAs($this->member(self::READER));

		self::assertStringContainsString('cmtcache awaiting approval', $authorPage, 'the author was not shown their own comment awaiting approval');
		self::assertStringContainsString('cmtcache open to all', $readerPage, 'the reader was not shown the item\'s comments');
		self::assertStringNotContainsString('cmtcache awaiting approval', $readerPage,
			"a member was served the page of another member sharing their classes, with that member's comment awaiting approval");
		self::assertStringNotContainsString('cmtcache after the reader', $readerAgain,
			'a page that kept a waiting comment from its visitor was not cached for the visitors sharing their classes');
	}

	public function testWithoutSessionTokensAModeratorsViewIsNotServedToAnAdministratorWhoMayNotModerate()
	{
		$this->seed('cmtcache awaiting approval', $this->members[self::AUTHOR], self::AUTHOR, 2000, 2);
		$this->lock();

		$moderatorPage = $this->pageAs($this->visitor(1, 'admin', true, 'B.', self::ADMIN_CLASSES, ''));
		$adminPage = $this->pageAs($this->visitor($this->members[self::READER], self::READER, true, 'H.', self::ADMIN_CLASSES, ''));

		self::assertStringContainsString('cmtcache awaiting approval', $moderatorPage, 'the moderator was not shown the comment awaiting approval');
		self::assertStringNotContainsString('cmtcache awaiting approval', $adminPage,
			"an administrator without the right to moderate comments was served a moderator's page with a comment awaiting approval");
	}

	public function testWithoutSessionTokensTheEditFormOfAWaitingCommentIsNotServedToAnotherMember()
	{
		$waiting = $this->seed('cmtcache awaiting approval', $this->members[self::AUTHOR], self::AUTHOR, 500, 2);
		foreach (range(1, 5) as $newer)
		{
			$this->seed('cmtcache newer '.$newer, 1, 'admin', 1000 + $newer, 0);
		}
		$query = array('e_QUERY' => 'comment.news.'.$this->news.'.edit.'.$waiting);

		$authorPage = $this->pageAs(array_merge($this->visitor($this->members[self::AUTHOR], self::AUTHOR, false, '', self::MEMBER_CLASSES, ''), $query));
		$readerPage = $this->pageAs(array_merge($this->visitor($this->members[self::READER], self::READER, false, '', self::MEMBER_CLASSES, ''), $query));

		self::assertStringContainsString('cmtcache awaiting approval', $authorPage, 'the author was not given their waiting comment to edit');
		self::assertStringNotContainsString('cmtcache awaiting approval', $readerPage,
			"a member was served another member's form for editing a comment awaiting approval");
	}

	public function testAnAuthorsHiddenLocationOnALockedItemIsNotServedToTheMembersSharingTheirClasses()
	{
		$this->haveExtendedField('location', 'text', e_UC_MEMBER, self::$mayHide);
		$this->haveExtendedValue($this->members[self::AUTHOR], 'location', 'cmtcache hidden town', '^user_location^');
		$this->seed('cmtcache by the author', $this->members[self::AUTHOR], self::AUTHOR, 2000, 0);
		$this->lock();

		$authorPage = $this->pageAs($this->member(self::AUTHOR));
		$readerPage = $this->pageAs($this->member(self::READER));

		self::assertStringContainsString('cmtcache hidden town', $authorPage, 'the author was not shown their own location');
		self::assertStringContainsString('cmtcache by the author', $readerPage, 'the reader was not shown the item\'s comments');
		self::assertStringNotContainsString('cmtcache hidden town', $readerPage,
			"a member was served the author's own page, with the location the author hides");
	}

	public function testAPageWithNothingWithheldIsStillCached()
	{
		$this->lock();

		$this->pageAs($this->member(self::READER));
		$this->seed('cmtcache after the page was cached', 1, 'admin', 3000, 0);
		$this->lock();
		$page = $this->pageAs($this->member(self::AUTHOR));

		self::assertStringContainsString('cmtcache open to all', $page, 'the member was not shown the item\'s comments');
		self::assertStringNotContainsString('cmtcache after the page was cached', $page,
			'a page holding nothing withheld from the visitors sharing its classes was not cached for them');
	}

	/**
	 * @param string $text
	 * @param int $authorId
	 * @param string $authorName
	 * @param int $datestamp
	 * @param int $blocked 0 published, 1 blocked by a moderator, 2 awaiting approval
	 * @return int the comment's id
	 */
	private function seed($text, $authorId, $authorName, $datestamp, $blocked)
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('comments')->insertGetId(\Test\Rows::comment(array(
			'comment_item_id'     => $this->news,
			'comment_author_id'   => $authorId,
			'comment_author_name' => $authorName,
			'comment_datestamp'   => $datestamp,
			'comment_comment'     => $text,
			'comment_blocked'     => $blocked,
		)));
	}

	/**
	 * Locks every comment on the item, as Admin > Comments does, which takes the form off the item's page.
	 *
	 * @return void
	 */
	private function lock()
	{
		e107::getDb()->createQueryBuilder()->update('comments')->set('comment_lock', 1)
			->where('comment_item_id', $this->news)->where('comment_type', '0')->execute();
	}

	/**
	 * @param string $name
	 * @return array the constants of the member $name signed in, in the classes of a member who joined recently, with a session token of their own
	 */
	private function member($name)
	{
		return $this->visitor($this->members[$name], $name, false, '', self::MEMBER_CLASSES, 'cmtcache-token-'.$name);
	}

	/**
	 * @param int $id
	 * @param string $name
	 * @param bool $admin
	 * @param string $perms
	 * @param string $classes
	 * @param string $token the session token, '' as on a site whose session security level issues none
	 * @return array the constants of a signed-in visitor, defined before the child's boot could define the CLI's administrator
	 */
	private function visitor($id, $name, $admin, $perms, $classes, $token)
	{
		return array(
			'USER'           => true,
			'USERID'         => $id,
			'USERNAME'       => $name,
			'USEREMAIL'      => $name.'@example.com',
			'ADMIN'          => $admin,
			'ADMINPERMS'     => $perms,
			'GUEST'          => false,
			'USERCLASS_LIST' => $classes,
			'e_CLASS_REGEXP' => '(^|,)('.str_replace(',', '|', $classes).')(,|$)',
			'e_TOKEN'        => $token,
			'e_QUERY'        => 'comment.news.'.$this->news,
		);
	}

	/**
	 * @param array $constants the visitor's
	 * @return string comment.php's page as that visitor gets it
	 */
	private function pageAs(array $constants)
	{
		$signIn = "e107::getUser()->setData(array('user_admin' => ".(int) $constants['ADMIN'].') + e107::user('.$constants['USERID'].')); ';

		return $this->renderInBootedCli('comment.php', $signIn, self::BUFFERED, $constants);
	}
}
