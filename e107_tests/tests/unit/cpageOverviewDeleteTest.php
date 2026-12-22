<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The delete button on each row of the Custom Pages Overview list, in e107_admin/cpage.php.
 *
 * @see https://github.com/e107inc/e107/issues/6434
 */
class cpageOverviewDeleteTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ScriptClassPages;

	const TITLE = 'cpageOverviewDeleteTest';

	const SCRIPT = 'e107_admin/cpage.php';

	const OVERVIEW = 'mode=overview&action=list';

	const LISTENER = "function cpageOverviewDeleteProbe(\$data, \$event) { echo '@@'.\$event.'@@'; } e107::getEvent()->register('admin_page_deleted', 'cpageOverviewDeleteProbe'); ";

	const FAILING_DELETE = "function cpageOverviewDeleteFailure(\$data, \$event) { e107::getAdminUI()->getController()->getTreeModel()->setModelTable('cpageOverviewDeleteTest_missing'); } e107::getEvent()->register('admin_page_delete', 'cpageOverviewDeleteFailure'); ";

	/** @var int */
	private $page = 0;

	protected function _before()
	{
		$this->page = (int) e107::getDb()->insert('page', array(
			'page_title' => self::TITLE,
			'page_sef'   => strtolower(self::TITLE),
			'page_text'  => 'The page body the delete takes.',
			'page_class' => '0',
			'menu_name'  => self::TITLE,
		));

		self::assertGreaterThan(0, $this->page, 'the page was not seeded');
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('page', "page_title = '".self::TITLE."'");
		$db->delete('menus', "menu_name = '".self::TITLE."'");
		e107::getCache()->clear_sys('menus_');
	}

	public function testTheOverviewDeleteButtonPostsTheListDeleteTrigger()
	{
		$page = $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::OVERVIEW);

		self::assertSame(1, preg_match("/<button[^>]*name=(['\"])etrigger_delete\[" . $this->page . "\]\\1[^>]*>/", $page, $button), "the row has no delete button posting the list delete trigger:\n" . $page);
		self::assertStringContainsString('action delete btn btn-default', $button[0]);
		self::assertStringNotContainsString('menu_delete[', $page);
	}

	public function testTheOverviewDeleteRemovesThePageAndItsPlacement()
	{
		$this->placeInAMenu();

		$out = $this->deleteThroughTheOverview(self::LISTENER);

		self::assertFalse($this->pageExists(), "the page is still there:\n" . $out);
		self::assertSame(0, $this->placements());
		self::assertStringContainsString('@@admin_page_deleted@@', $out);
	}

	public function testDeletingAPageWithNoMenuPlacementStillReportsTheDelete()
	{
		$out = $this->deleteThroughTheOverview(self::LISTENER);

		self::assertFalse($this->pageExists(), "the page is still there:\n" . $out);
		self::assertStringContainsString('@@admin_page_deleted@@', $out);
	}

	public function testTheOverviewDeleteForgetsThePagesCachedPlacement()
	{
		$this->placeInAMenu();
		e107::getCache()->set_sys('menus_' . self::TITLE, 'placements', true);

		$out = $this->deleteThroughTheOverview('');

		self::assertFalse($this->pageExists(), "the page is still there:\n" . $out);
		self::assertFalse(e107::getCache()->retrieve_sys('menus_' . self::TITLE, false, true));
	}

	public function testTheOverviewDeleteKeepsAPluginMenuWhoseFolderStartsWithThePagesNumber()
	{
		$plugin = $this->page . 'star_menu/';
		$this->placeInAMenu();
		$this->placeInAMenu($plugin);

		$out = $this->deleteThroughTheOverview('');

		self::assertFalse($this->pageExists(), "the page is still there:\n" . $out);
		self::assertSame(array(0, 1), array($this->placements(), $this->placements($plugin)));
	}

	public function testADeleteThatFailsLeavesThePageInItsMenu()
	{
		$this->placeInAMenu();

		$out = $this->deleteThroughTheOverview(self::FAILING_DELETE);

		self::assertTrue($this->pageExists(), "the delete did not fail:\n" . $out);
		self::assertSame(1, $this->placements());
		self::assertStringContainsString('SQL Delete Error', $out, 'the delete error is shown');
	}

	/**
	 * @return bool
	 */
	private function pageExists()
	{
		return (bool) e107::getDb()->count('page', '(*)', 'page_id = '.(int) $this->page);
	}

	/**
	 * @param string $seed PHP run before the page
	 * @return string the Overview list after its delete button for the seeded page was pressed
	 */
	private function deleteThroughTheOverview($seed)
	{
		return $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::OVERVIEW, array('etrigger_delete' => array($this->page => $this->page)), $seed);
	}

	/**
	 * @param string|null $path the seeded page's own menu_path when null
	 * @return void
	 */
	private function placeInAMenu($path = null)
	{
		e107::getDb()->insert('menus', array(
			'menu_name'     => self::TITLE,
			'menu_location' => 1,
			'menu_order'    => 1,
			'menu_class'    => '0',
			'menu_pages'    => '',
			'menu_path'     => $path === null ? (string) $this->page : $path,
			'menu_layout'   => '',
			'menu_parms'    => '',
		));
	}

	/**
	 * @param string|null $path the seeded page's own menu_path when null
	 * @return int how many placements have that menu_path
	 */
	private function placements($path = null)
	{
		return (int) e107::getDb()->count('menus', '(*)', "menu_path = '".($path === null ? (int) $this->page : $path)."'");
	}
}
