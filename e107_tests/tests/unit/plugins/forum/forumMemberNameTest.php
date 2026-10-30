<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * Each place in the forum that names a member prints a name stored with markup as text.
 */
class forumMemberNameTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;
	use \Test\MemberRows;

	protected function _before()
	{
		e107::lan('forum', 'front', true);

		require_once(e_PLUGIN.'forum/forum_class.php');
	}

	protected function _after()
	{
		unset($GLOBALS['forum'], $GLOBALS['forumId']);
		$this->dropForumRows();
		$this->dropMemberRows();
	}

	/** The forum index's last post column and a thread's starter, a member's and a guest's. */
	public function testTheForumIndexPrintsAMembersNameAsText()
	{
		require_once(e_PLUGIN.'forum/shortcodes/batch/forum_shortcodes.php');

		$GLOBALS['forum'] = $this->make('e107forum', array(
			'threadGetLastpost' => array('post_thread' => 1, 'post_id' => 2, 'thread_sef' => 'thread', 'thread_name' => 'Thread'),
		));

		$sc = new forum_shortcodes();
		$sc->setVars(array(
			'forum_sef'                => 'forum',
			'forum_lastpost_info'      => time().'.1',
			'forum_lastpost_user'      => 3,
			'forum_lastpost_user_anon' => '',
			'user_name'                => $this->guestNameAsTyped(),
			'thread_lastuser'          => 3,
			'thread_lastpost'          => time(),
		));

		$this->assertGuestNamePrintedAsText($sc->sc_lastpost());
		$this->assertGuestNamePrintedAsText($sc->sc_lastpost(array('type' => 'username')));
		$this->assertGuestNamePrintedAsText($sc->sc_startertitle());

		$sc->setVars(array('user_name' => '', 'lastuser_anon' => $this->guestNameAsTyped(), 'thread_lastuser' => 0, 'thread_lastpost' => time()));
		$this->assertGuestNamePrintedAsText($sc->sc_startertitle());
	}

	/** A thread list's starter and last poster, a subforum's last poster, and the members a forum is open to. */
	public function testTheThreadListPrintsAMembersNameAsText()
	{
		require_once(e_PLUGIN.'forum/shortcodes/batch/viewforum_shortcodes.php');

		$name = $this->guestNameAsTyped();
		$sc = new plugin_forum_viewforum_shortcodes();
		$sc->setVars($this->threadRow($name));

		$this->assertGuestNamePrintedAsText($sc->sc_poster());
		$this->assertGuestNamePrintedAsText($sc->sc_lastpost());
		$this->assertGuestNamePrintedAsText($sc->sc_lastpostuser());
		$this->assertGuestNamePrintedAsText($sc->sc_sub_lastpost());

		$GLOBALS['forum'] = $this->make('e107forum', array(
			'getForumClassMembers' => array(array('user_id' => 3, 'user_name' => $name)),
		));
		$GLOBALS['forumId'] = 1;
		$this->assertGuestNamePrintedAsText($sc->sc_viewable_by());
	}

	/** The thread list's last poster and a thread's last poster, each a link to the member's profile. */
	public function testALinkToAMembersProfileTakesNoParameterFromTheirName()
	{
		require_once(e_PLUGIN.'forum/shortcodes/batch/viewforum_shortcodes.php');
		require_once(e_PLUGIN.'forum/shortcodes/batch/view_shortcodes.php');

		$vars = $this->threadRow(self::storedName());
		$list = new plugin_forum_viewforum_shortcodes();
		$list->setVars($vars);
		$thread = $this->make('plugin_forum_view_shortcodes');
		$thread->setVars($vars);

		$link = "href='".e107::getUrl()->create('user/profile/view', array('id' => 3))."'>".self::storedNameAsText().'</a>';

		foreach(array('lastpost' => $list->sc_lastpost(), 'topic_lastpost_author' => $thread->sc_topic_lastpost_author()) as $shortcode => $printed)
		{
			self::assertStringNotContainsString('<name-x', $printed, $shortcode);
			self::assertStringContainsString($link, $printed, $shortcode);
		}
	}

	/** The forum index's statistics name the newest member. */
	public function testTheForumInfoPrintsTheNewestMembersNameAsText()
	{
		require_once(e_PLUGIN.'forum/shortcodes/batch/forum_shortcodes.php');
		$this->haveForumTables();

		$this->haveMemberNamed($this->guestNameAsTyped(), 'e107tests_newest_member', time() + 86400);

		$sc = new forum_shortcodes();

		$this->assertGuestNamePrintedAsText($sc->sc_foruminfo());
	}

	/** The print view's first post and its reply. */
	public function testThePrintViewPrintsAMembersNameAsText()
	{
		$threadId = $this->haveMembersThread('e107tests_print_member');

		require_once(e_PLUGIN.'forum/e_print.php');
		$print = new forum_print();

		$this->assertGuestNamePrintedAsText($print->render($threadId), 2);
	}

	/** The statistics page's lists of threads and of their authors. */
	public function testTheStatisticsPagePrintsAMembersNameAsText()
	{
		$this->haveMembersThread('e107tests_stats_member');

		$page = $this->renderInBootedCli('e107_plugins/forum/forum_stats.php', "e107::getConfig()->setPref('plug_installed/forum', '2.3.1'); ");

		self::assertSame(0, preg_match('#</?guest-x#', $page), $page);
		self::assertGreaterThanOrEqual(4, substr_count($page, '&lt;guest-x&gt;typed&lt;/guest-x&gt;'), $page);
	}

	/**
	 * @param string $loginName
	 * @return int the id of a thread a member named {@see ForumRows::guestNameAsTyped()} started and replied to, busier than any other
	 */
	private function haveMembersThread($loginName)
	{
		$this->haveForumTables();
		$memberId = $this->haveMemberNamed($this->guestNameAsTyped(), $loginName);
		$forumId = $this->haveForum($loginName.' forum', $this->haveForum($loginName.' category'));
		$threadId = $this->haveForumThread($loginName.' thread', $forumId, $memberId);
		$this->haveForumPost('First', $threadId, $forumId, $memberId);
		$this->haveForumPost('Reply', $threadId, $forumId, $memberId);
		e107::getDb()->update('forum_thread', 'thread_views = 999999, thread_total_replies = 999999 WHERE thread_id = '.$threadId);

		return $threadId;
	}

	/**
	 * @param string $name the thread's starter and last poster, both member 3
	 * @return array a thread list row as the forum's list shortcodes read it
	 */
	private function threadRow($name)
	{
		return array(
			'thread_id'                => 1,
			'thread_name'              => 'Thread',
			'thread_views'             => 1,
			'thread_total_replies'     => 1,
			'thread_lastpost'          => time(),
			'thread_user'              => 3,
			'thread_user_anon'         => '',
			'thread_lastuser'          => 3,
			'thread_lastuser_anon'     => '',
			'thread_lastuser_username' => $name,
			'lastpost_username'        => $name,
			'lastpost_id'              => 2,
			'user_name'                => $name,
			'forum_sef'                => 'forum',
			'forum_lastpost_user'      => 3,
			'forum_lastpost_user_anon' => '',
			'forum_lastpost_info'      => time().'.1',
		);
	}
}
