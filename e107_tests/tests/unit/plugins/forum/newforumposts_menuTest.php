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
	 * @return array the settings a site saved for the menu, and how the menu then prints a post of 200 letters
	 */
	public function menuSettings()
	{
		return array(
			'its own characters and postfix' => array(array('characters' => '20', 'postfix' => ' [more]'), str_repeat('x', 13).' [more]'),
			'the defaults'                   => array(array(), str_repeat('x', 117).'...'),
		);
	}

	/**
	 * @dataProvider menuSettings
	 * @param array $settings
	 * @param string $printedAs
	 */
	public function testAPostIsCutAtTheMenusOwnCharactersAndPostfix($settings, $printedAs)
	{
		$this->haveAPostOf200Letters();

		self::assertSame(array($printedAs), $this->excerpts($this->renderMenus(array($settings))));
	}

	public function testEachMenuOnAPageKeepsItsOwnSettings()
	{
		$this->haveAPostOf200Letters();

		$printed = $this->renderMenus(array(array('characters' => '20'), array('characters' => '40'), array('characters' => '20')));

		self::assertSame(array(str_repeat('x', 17).'...', str_repeat('x', 37).'...', str_repeat('x', 17).'...'), $this->excerpts($printed));
	}

	private function haveAPostOf200Letters()
	{
		$category = $this->haveForum('e107help menu excerpt category');
		$forumId = $this->haveForum('e107help menu excerpt forum', $category);
		$threadId = $this->haveForumThread('e107help menu excerpt thread', $forumId);
		$this->haveForumPost(str_repeat('x', 200), $threadId, $forumId);
	}

	/**
	 * @param string $printed
	 * @return string[] the post of 200 letters as each menu printed it
	 */
	private function excerpts($printed)
	{
		self::assertNotSame(0, preg_match_all('/x{10,}[^<]*/', $printed, $excerpts),
			"no menu printed the post, so nothing was measured:\n".$printed);

		return $excerpts[0];
	}

	/**
	 * @param array[] $menus the settings of each New Forum Posts menu on the page, in order
	 * @return string what a page holding those menus prints, with none of them cached before it
	 */
	private function renderMenus(array $menus)
	{
		$php = "error_reporting(E_ALL); e107::getConfig()->setPref('plug_installed/forum', '2.0'); ";
		$php .= "e107::getCache()->clear('nfpCache'); ";
		$php .= "\$menu = e107::getMenu(); \$parms = new ReflectionProperty(\$menu, '_current_parms'); \$parms->setAccessible(true); ";
		$php .= "foreach(".var_export($menus, true)." as \$settings) { \$parms->setValue(\$menu, \$settings); ";
		$php .= "include('".addslashes(APP_PATH.'/e107_plugins/forum/newforumposts_menu.php')."'); } ";

		list($output, ) = $this->runInBootedCli($php);

		return implode("\n", $output);
	}
}
