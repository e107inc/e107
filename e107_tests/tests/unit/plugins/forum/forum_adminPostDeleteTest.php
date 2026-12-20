<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Deleting posts from the forum admin's Latest posts list, in e107_plugins/forum/forum_admin.php.
 *
 * @see https://github.com/e107inc/e107/issues/5549
 * @group plugins
 */
class forum_adminPostDeleteTest extends \Test\Unit
{
	use \Test\ForumRows;
	use \Test\MemberRows;
	use \Test\ScriptClassPages;

	const SCRIPT = 'e107_plugins/forum/forum_admin.php';

	const LATEST_POSTS = 'mode=post&action=list';

	const POST_COUNT = 'plugin_forum_posts';

	const LISTENER = "function forumAdminPostDeleteProbe(\$data, \$event) { echo '@@'.\$event.' '.\$data['post_id'].'@@'; } e107::getEvent()->register('user_forum_post_deleted', 'forumAdminPostDeleteProbe'); ";

	/** @var bool whether this test added the member post count, which the suite's database lacks */
	private $addedPostCount = false;

	/** @var int */
	private $forumId = 0;

	/** @var int */
	private $member = 0;

	protected function _before()
	{
		$this->haveForumTables();

		if(e107::getDb()->field('user_extended', 'user_'.self::POST_COUNT) === false)
		{
			self::assertNotEmpty(e107::getUserExt()->user_extended_add_system(self::POST_COUNT, EUF_INTEGER, '0', 'plugin_forum'));
			$this->addedPostCount = true;
		}

		$this->forumId = $this->haveForum('e107help probe forum', $this->haveForum('e107help probe category'));
		$this->member = $this->haveMemberNamed('e107help probe poster', 'e107help_forum_admin_poster');
	}

	protected function _after()
	{
		e107::getDb()->delete('user_extended', 'user_extended_id = '.$this->member);
		$this->dropMemberRows();
		$this->dropForumRows();

		if($this->addedPostCount)
		{
			e107::getUserExt()->user_extended_remove(self::POST_COUNT, self::POST_COUNT);
			$this->addedPostCount = false;
		}
	}

	public function testDeletingAReplyCountsItOffTheThreadTheForumAndThePoster()
	{
		list($threadId, , $reply) = $this->haveCountedThread(1);

		$out = $this->deleteThroughLatestPosts(\Test\AdminListPost::rowDelete($reply));

		self::assertFalse($this->postExists($reply), "the reply is still there:\n".$out);
		self::assertTrue($this->threadExists($threadId), 'the thread went while a post was still in it');
		self::assertSame(0, $this->threadReplies($threadId));
		self::assertSame(array(1, 0), $this->forumCounts($this->forumId));
		self::assertSame(1, $this->memberPosts());
		self::assertStringContainsString('@@user_forum_post_deleted '.$reply.'@@', $out);
	}

	public function testDeletingAThreadsLastPostDeletesTheThread()
	{
		list($threadId, $opening) = $this->haveCountedThread(0);

		$out = $this->deleteThroughLatestPosts(\Test\AdminListPost::rowDelete($opening));

		self::assertFalse($this->postExists($opening), "the post is still there:\n".$out);
		self::assertFalse($this->threadExists($threadId), "the thread is left with no posts in it:\n".$out);
		self::assertSame(array(0, 0), $this->forumCounts($this->forumId));
		self::assertSame(0, $this->memberPosts());
	}

	public function testABatchDeleteOfEveryPostInAThreadDeletesTheThreadAndSaysSo()
	{
		list($threadId, $opening, $reply) = $this->haveCountedThread(1);

		$out = $this->deleteThroughLatestPosts(\Test\AdminListPost::confirmedBatchDelete($opening.','.$reply));

		self::assertFalse($this->postExists($opening) || $this->postExists($reply), "a post is still there:\n".$out);
		self::assertFalse($this->threadExists($threadId), "the thread is left with no posts in it:\n".$out);
		self::assertSame(array(0, 0), $this->forumCounts($this->forumId));
		self::assertSame(0, $this->memberPosts());
		self::assertSame(array('success'), self::messageTypes($out, 'record(s) successfully deleted'), $out);
	}

	public function testDeletingAPostDeletesItsAttachment()
	{
		list(, , $reply) = $this->haveCountedThread(1);
		$file = $this->haveForumAttachment($reply, $this->member, 'file');

		$out = $this->deleteThroughLatestPosts(\Test\AdminListPost::rowDelete($reply));

		self::assertFalse($this->postExists($reply), "the reply is still there:\n".$out);
		self::assertFalse(file_exists($file), 'the attachment is left behind');
	}

	public function testADeleteTheArchiveRefusesKeepsThePostAndItsAttachment()
	{
		list(, , $reply) = $this->haveCountedThread(1);
		$file = $this->haveForumAttachment($reply, $this->member, 'file');
		$stored = e107::getDb()->retrieve('forum_post', 'post_attachments', 'post_id = '.$reply);

		self::assertFalse(e107::getDb()->isTable('admin_history'), 'the suite database already has an archive table');
		\Test\CoreTable::createArchiveTheWriteCannotFit(false);

		try
		{
			$out = $this->deleteThroughLatestPosts(\Test\AdminListPost::rowDelete($reply));
		}
		finally
		{
			\Test\CoreTable::drop('admin_history');
		}

		self::assertTrue($this->postExists($reply), "the archive did not refuse the delete:\n".$out);
		self::assertFileExists($file, 'the refused delete took the attachment');
		self::assertSame($stored, e107::getDb()->retrieve('forum_post', 'post_attachments', 'post_id = '.$reply));
	}

	/**
	 * A thread of the member's in the forum, counted in the forum and the member's total as posting it would have.
	 *
	 * @param int $replies
	 * @return int[] the thread id, then each post id, the opening post first
	 */
	private function haveCountedThread($replies)
	{
		$ids = $this->haveForumThreadWithReplies($this->forumId, $replies, $this->member);
		$this->haveForumCounts($this->forumId, 1, $replies);
		self::assertNotFalse(e107::getDb()->insert('user_extended', array('user_extended_id' => $this->member, 'user_'.self::POST_COUNT => $replies + 1)));

		return $ids;
	}

	/**
	 * @param array $post what the Latest posts list posts
	 * @return string the page the delete returns
	 */
	private function deleteThroughLatestPosts(array $post)
	{
		return $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::LATEST_POSTS, $post, self::LISTENER);
	}

	/**
	 * @param int $postId
	 * @return bool
	 */
	private function postExists($postId)
	{
		return (bool) e107::getDb()->createQueryBuilder()->from('forum_post')->where('post_id', $postId)->count();
	}

	/**
	 * @param int $threadId
	 * @return bool
	 */
	private function threadExists($threadId)
	{
		return (bool) e107::getDb()->createQueryBuilder()->from('forum_thread')->where('thread_id', $threadId)->count();
	}

	/**
	 * @param int $threadId
	 * @return int
	 */
	private function threadReplies($threadId)
	{
		return (int) e107::getDb()->retrieve('forum_thread', 'thread_total_replies', 'thread_id = '.(int) $threadId);
	}

	/**
	 * @return int
	 */
	private function memberPosts()
	{
		return (int) e107::getDb()->retrieve('user_extended', 'user_'.self::POST_COUNT, 'user_extended_id = '.$this->member);
	}
}
