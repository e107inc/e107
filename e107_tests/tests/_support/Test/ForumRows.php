<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;

/**
 * The forum rows a unit test needs, planted and taken away again.
 *
 * A forum is only readable when its category is readable too, and nothing the
 * forum renders reaches a thread whose forum it cannot read, so the smallest
 * useful fixture is a category, a forum under it, and a thread in that forum.
 */
trait ForumRows
{
	/** @var array[] table and id of every row planted, newest first */
	private $forumRows = array();

	/** @var bool whether this test installed the forum plugin for its tables */
	private $forumRowsInstalledPlugin = false;

	/** @var string[] attachment files planted and the folders made for them, deepest first */
	private $forumAttachmentFiles = array();

	/**
	 * Makes sure the forum tables are there, installing the plugin if another test dropped them.
	 *
	 * @return void
	 */
	protected function haveForumTables()
	{
		if(!e107::getDb()->gen("SHOW TABLES LIKE '".MPREFIX."forum'"))
		{
			e107::getPlugin()->install('forum');
			$this->forumRowsInstalledPlugin = true;
		}
	}

	/**
	 * @param string $name
	 * @param int $parent 0 for a category, or the id one is returned under
	 * @param int $class the user class that may read it
	 * @param int $sub the forum a sub-forum sits in, with $parent its category; 0 for a forum
	 * @return int the new forum id
	 */
	protected function haveForum($name, $parent = 0, $class = e_UC_PUBLIC, $sub = 0)
	{
		return $this->haveForumRow('forum', 'forum_id', array(
			'forum_name'        => $name,
			'forum_sef'         => \eHelper::title2sef($name, 'dashl'),
			'forum_description' => '',
			'forum_parent'      => (int) $parent,
			'forum_sub'         => (int) $sub,
			'forum_datestamp'   => time(),
			'forum_class'       => (int) $class,
			'forum_postclass'   => (int) $class,
			'forum_threadclass' => (int) $class,
			'forum_order'       => 1,
			'forum_options'     => '',
		));
	}

	/**
	 * @param string $name
	 * @param int $forumId
	 * @param int $userId 0 for a guest, whose name is $anonName
	 * @param string $anonName
	 * @return int the new thread id
	 */
	protected function haveForumThread($name, $forumId, $userId = 1, $anonName = '')
	{
		return $this->haveForumRow('forum_thread', 'thread_id', array(
			'thread_name'          => $name,
			'thread_forum_id'      => (int) $forumId,
			'thread_active'        => 1,
			'thread_views'         => 3,
			'thread_datestamp'     => time(),
			'thread_lastpost'      => time(),
			'thread_user'          => (int) $userId,
			'thread_user_anon'     => $anonName,
			'thread_lastuser'      => (int) $userId,
			'thread_lastuser_anon' => $anonName,
			'thread_total_replies' => 0,
			'thread_options'       => '',
		));
	}

	/**
	 * @param string $entry
	 * @param int $threadId
	 * @param int $forumId
	 * @param int $userId
	 * @return int the new post id
	 */
	protected function haveForumPost($entry, $threadId, $forumId, $userId = 1)
	{
		return $this->haveForumRow('forum_post', 'post_id', array(
			'post_entry'     => $entry,
			'post_thread'    => (int) $threadId,
			'post_forum'     => (int) $forumId,
			'post_datestamp' => time(),
			'post_user'      => (int) $userId,
			'post_ip'        => '127.0.0.1',
		));
	}

	/**
	 * A thread holding its opening post and $replies replies by one author, its reply count as posting them leaves it.
	 *
	 * @param int $forumId
	 * @param int $replies
	 * @param int $userId 0 for a guest, whose name is $anonName
	 * @param string $anonName
	 * @return int[] the thread id, then each post id, the opening post first
	 */
	protected function haveForumThreadWithReplies($forumId, $replies, $userId = 1, $anonName = '')
	{
		$threadId = $this->haveForumThread('e107help probe thread', $forumId, $userId, $anonName);
		$ids = array($threadId);

		for($post = 0; $post <= $replies; $post++)
		{
			$ids[] = $this->haveForumPost('e107help probe post '.$post, $threadId, $forumId, $userId);
		}

		e107::getDb()->createQueryBuilder()->update('forum_thread')
			->set('thread_total_replies', $replies)
			->where('thread_id', $threadId)->execute();

		return $ids;
	}

	/**
	 * @param int $forumId
	 * @param int $threads
	 * @param int $replies
	 * @return void
	 */
	protected function haveForumCounts($forumId, $threads, $replies)
	{
		e107::getDb()->createQueryBuilder()->update('forum')
			->set('forum_threads', $threads)->set('forum_replies', $replies)
			->where('forum_id', $forumId)->execute();
	}

	/**
	 * @param int $forumId
	 * @return int[] forum_threads and forum_replies
	 */
	protected function forumCounts($forumId)
	{
		$row = e107::getDb()->createQueryBuilder()
			->select('forum_threads', 'forum_replies')->from('forum')
			->where('forum_id', $forumId)->fetchRow();

		return array((int) $row['forum_threads'], (int) $row['forum_replies']);
	}

	/**
	 * Attaches a new file to a post, in the folder the forum keeps its author's attachments in.
	 *
	 * @param int $postId
	 * @param int $userId the post's author
	 * @param string $kind the post_attachments key, 'img' or 'file'
	 * @return string the file's path
	 */
	protected function haveForumAttachment($postId, $userId, $kind = 'img')
	{
		require_once(e_PLUGIN.'forum/forum_class.php');

		$forum = new \e107forum(true);
		$dir = $forum->getAttachmentPath($userId);
		$missing = array();

		for($path = rtrim($dir, '/'); !is_dir($path); $path = dirname($path))
		{
			array_unshift($missing, $path);
		}

		foreach($missing as $path)
		{
			mkdir($path, 0755);
			array_unshift($this->forumAttachmentFiles, $path);
		}

		$name = 'e107help_probe_'.uniqid().'.png';
		file_put_contents($dir.$name, 'probe');
		array_unshift($this->forumAttachmentFiles, $dir.$name);

		e107::getDb()->createQueryBuilder()->update('forum_post')
			->set('post_attachments', e107::serialize(array($kind => array($name))))
			->where('post_id', (int) $postId)->execute();

		return $dir.$name;
	}

	/**
	 * Two threads in a forum anyone may read and two in a forum nobody may, so a visitor's count of threads comes to two.
	 *
	 * @return void
	 */
	protected function haveTwoReadableThreadsAndTwoHidden()
	{
		$category = $this->haveForum('e107help readable category');
		$readable = $this->haveForum('e107help readable forum', $category);
		$hidden = $this->haveForum('e107help hidden forum', $category, e_UC_NOBODY);

		foreach(array($readable, $readable, $hidden, $hidden) as $n => $forumId)
		{
			$this->haveForumThread('e107help thread '.$n, $forumId);
		}
	}

	/**
	 * Asserts that the most active topics shown one to a page, as '?<from>.active.forum.1', have page links for two threads and no more.
	 *
	 * @param string $printed
	 * @return void
	 */
	protected function assertActiveTopicsPagedOverTwoThreads($printed)
	{
		self::assertStringContainsString('?1.active.forum.1', $printed, "no page link reaches the second thread:\n".$printed);
		self::assertStringNotContainsString('?2.active.forum.1', $printed, "the page links count threads the visitor may not read:\n".$printed);
	}

	/**
	 * A thread name as an edit stored it before edits were converted.
	 *
	 * @return string
	 */
	protected function storedMarkupName()
	{
		return 'Stored <name-markup>as typed</name-markup>';
	}

	/**
	 * Asserts that $printed carries {@see ForumRows::storedMarkupName()} once, as text, and none of its tags as markup.
	 *
	 * @param string $printed
	 * @return void
	 */
	protected function assertNamePrintedAsText($printed)
	{
		self::assertSame(0, preg_match('#</?name-markup#', $printed), $printed);
		self::assertSame(1, substr_count($printed, '&lt;name-markup'), $printed);
	}

	/**
	 * Drops every row planted, and the tables again if this test installed the plugin for them.
	 *
	 * @return void
	 */
	protected function dropForumRows()
	{
		$sql = e107::getDb();

		foreach($this->forumRows as $row)
		{
			$sql->delete($row['table'], $row['key']." = ".$row['id']);
		}

		$this->forumRows = array();
		$this->forgetForumPerms();

		foreach($this->forumAttachmentFiles as $path)
		{
			if(is_file($path))
			{
				unlink($path);
			}
			elseif(is_dir($path) && count(scandir($path)) === 2)
			{
				rmdir($path);
			}
		}

		$this->forumAttachmentFiles = array();

		if($this->forumRowsInstalledPlugin)
		{
			e107::getPlugin()->uninstall('forum');
			$this->forumRowsInstalledPlugin = false;
		}
	}

	/**
	 * Takes the permission list off its cache, which was built before these rows existed.
	 *
	 * @return void
	 */
	protected function forgetForumPerms()
	{
		e107::getCache()->setMD5(e_LANGUAGE.USERCLASS_LIST)->clear('forum_perms');
	}

	/**
	 * A guest's name as one was stored before names were converted, short enough for the 30-character columns.
	 *
	 * @return string
	 */
	protected function guestNameAsTyped()
	{
		return '<guest-x>typed</guest-x>';
	}

	/**
	 * Asserts that $printed carries {@see ForumRows::guestNameAsTyped()} $times times, as text, and none of its tags as markup.
	 *
	 * @param string $printed
	 * @param int $times
	 * @return void
	 */
	protected function assertGuestNamePrintedAsText($printed, $times = 1)
	{
		self::assertSame(0, preg_match('#</?guest-x#', $printed), $printed);
		self::assertSame($times, substr_count($printed, '&lt;guest-x&gt;typed&lt;/guest-x&gt;'), $printed);
	}

	/**
	 * @param string $table
	 * @param string $key the table's primary key, for the tidy-up
	 * @param array $fields
	 * @return int the new row's id
	 */
	private function haveForumRow($table, $key, array $fields)
	{
		$id = e107::getDb()->insert($table, $fields);

		self::assertNotEmpty($id, "the fixture could not plant a ".$table." row");

		array_unshift($this->forumRows, array('table' => $table, 'key' => $key, 'id' => (int) $id));
		$this->forgetForumPerms();

		return (int) $id;
	}
}
