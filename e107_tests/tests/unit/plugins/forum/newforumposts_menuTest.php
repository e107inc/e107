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
 * The New Forum Posts menu, rendered over a forum that has something to show.
 *
 * The menu file defines its class and renders on the spot, so it is driven in
 * a subprocess, the way forum_templateIconsTest drives the forum templates. That
 * also keeps the measurement to the diagnostics this render raises rather than
 * whatever else the shuffled suite has left in the parent process.
 */
class newforumposts_menuTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;
	use \Test\MemberRows;

	/** @var string */
	private $threadName;

	protected function _before()
	{
		$this->haveForumTables();

		$category = $this->haveForum('e107help menu probe category');
		$forumId = $this->haveForum('e107help menu probe forum', $category);

		$this->threadName = 'e107help menu probe thread '.time();
		$threadId = $this->haveForumThread($this->threadName, $forumId);
		$this->haveForumPost('e107help menu probe post', $threadId, $forumId);
	}

	protected function _after()
	{
		$this->dropForumRows();
		$this->dropMemberRows();
	}

	/**
	 * The three totals the menu hands its template are counted up from nothing:
	 * the first ++ and the first += in the loop are what creates them, so every
	 * render that had a post to show raised three warnings before doing so.
	 */
	public function testCountingTheTotalsRaisesNothing()
	{
		$printed = $this->renderMenus(array(array()));

		self::assertStringContainsString($this->threadName, $printed,
			"the menu rendered nothing, so nothing was measured:\n".$printed);

		self::assertReadNoUndefinedVariable('total_(?:topics|views|replies)', $printed,
			"the menu counts into variables it never declared:\n".$printed);
	}

	/**
	 * The main layout keeps no rule of its own: a sub-forum under a forum closed to the caller lists nothing.
	 */
	public function testTheMainLayoutListsNoThreadOfASubForumUnderAForumClosedToTheCaller()
	{
		$category = $this->haveForum('e107help menu sub category');
		$closed = $this->haveForum('e107help menu closed forum', $category, e_UC_NOBODY);
		$sub = $this->haveForum('e107help menu open sub-forum', $category, e_UC_PUBLIC, $closed);

		$hidden = 'e107help menu hidden thread '.time();
		$threadId = $this->haveForumThread($hidden, $sub);
		$this->haveForumPost('e107help menu hidden post', $threadId, $sub);

		$printed = $this->renderMenus(array(array('layout' => 'main')));

		self::assertStringContainsString($this->threadName, $printed,
			"the menu rendered nothing, so nothing was measured:\n".$printed);

		self::assertStringNotContainsString($hidden, $printed);
	}

	/**
	 * A theme's own layout lists topics, so its row names two members: the starter and the last poster. Issue #7579.
	 */
	public function testALayoutOfAThemesOwnShowsTheLastPostersAvatarBesideTheStarters()
	{
		$starter = $this->haveMemberPictured('e107help starter');
		$last = $this->haveMemberPictured('e107help last poster');

		$row = $this->renderOwnLayoutOverATopic($starter, $last);

		self::assertAvatarOf('e107help starter', 'starter', $row);
		self::assertAvatarOf('e107help last poster', 'author', $row);
	}

	/**
	 * A guest has no picture, and must not be shown under the starter's.
	 */
	public function testALayoutOfAThemesOwnShowsTheBlankAvatarForAGuestsLastPost()
	{
		$starter = $this->haveMemberPictured('e107help starter');

		$row = $this->renderOwnLayoutOverATopic($starter, 0);

		self::assertAvatarOf('e107help starter', 'starter', $row);
		self::assertSame(1, preg_match('#author\[<img [^>]* src=.[^ ]*blank_avatar#', $row), $row);
	}

	/**
	 * @param string $name
	 * @return int the id of a member whose picture is at an address of its own
	 */
	private function haveMemberPictured($name)
	{
		$loginName = str_replace(' ', '-', $name);
		$id = $this->haveMemberNamed($name, $loginName);
		e107::getDb()->update('user', "user_image = 'https://example.invalid/".$loginName.".png' WHERE user_id = ".$id);

		return $id;
	}

	/**
	 * @param int $starter
	 * @param int $last 0 for a guest
	 * @return string the topic's row of the menu, in a layout only a theme's template would define
	 */
	private function renderOwnLayoutOverATopic($starter, $last)
	{
		$forumId = $this->haveForum('e107help own layout forum', $this->haveForum('e107help own layout category'));
		$threadId = $this->haveForumThread('e107help own layout thread', $forumId, $starter);
		$this->haveForumPost('e107help own layout post', $threadId, $forumId, $starter);
		$this->haveForumPost('e107help own layout reply', $threadId, $forumId, $last);
		e107::getDb()->update('forum_thread', 'thread_lastuser = '.$last.', thread_total_replies = 1 WHERE thread_id = '.$threadId);

		$template = array('start' => '', 'item' => '{TOPIC_NAME} starter[{TOPIC_AUTHOR_AVATAR}] author[{POST_AUTHOR_AVATAR}]'."\n", 'end' => '');

		$printed = $this->renderMenus(array(array('layout' => 'own')),
			"e107::setRegistry('plugin/forum/templates/newforumposts_menu/ext', array('own' => ".var_export($template, true).")); ");

		self::assertSame(1, preg_match('#e107help own layout thread .*#', $printed, $row),
			"the menu rendered nothing, so nothing was measured:\n".$printed);

		return $row[0];
	}

	/**
	 * @param string $name a member {@see newforumposts_menuTest::haveMemberPictured()} made
	 * @param string $slot
	 * @param string $row
	 * @return void
	 */
	private static function assertAvatarOf($name, $slot, $row)
	{
		self::assertSame(1, preg_match('#'.$slot.'\[<img [^>]* src=.[^ ]*/'.str_replace(' ', '-', $name).'\.png#', $row), $row);
	}

	/**
	 * @param array[] $menus the settings of each New Forum Posts menu on the page, in order
	 * @param string $seed PHP run before the menus
	 * @return string what a page holding those menus prints, with none of them cached before it
	 */
	private function renderMenus(array $menus, $seed = '')
	{
		$php = "error_reporting(E_ALL); e107::getConfig()->setPref('plug_installed/forum', '2.0'); ";
		$php .= "e107::getCache()->clear('nfpCache'); ".$seed;
		$php .= "\$menu = e107::getMenu(); \$parms = new ReflectionProperty(\$menu, '_current_parms'); \$parms->setAccessible(true); ";
		$php .= "foreach(".var_export($menus, true)." as \$settings) { \$parms->setValue(\$menu, \$settings); ";
		$php .= "include('".addslashes(APP_PATH.'/e107_plugins/forum/newforumposts_menu.php')."'); } ";

		list($output, ) = $this->runInBootedCli($php);

		return implode("\n", $output);
	}
}
