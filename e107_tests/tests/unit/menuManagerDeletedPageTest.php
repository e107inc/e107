<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What Menu Manager's scan does with the placements of a Custom Page that has been deleted.
 *
 * @see https://github.com/e107inc/e107/issues/4679
 */
class menuManagerDeletedPageTest extends \Test\Unit
{
	use \Test\KeptMenus;
	use \Test\PageRows;

	const PROBE = 'menuManagerDeletedPageTest';

	const PLUGIN = '9deletedpageprobe';

	/** @var callable */
	private $restoreMenus;

	protected function _before()
	{
		require_once(e_HANDLER . 'menumanager_class.php');

		$this->restoreMenus = $this->keepMenus();
	}

	protected function _after()
	{
		call_user_func($this->restoreMenus);
		$this->removePages();
	}

	public function testTheScanDropsOnlyThePlacementsOfAPageThatIsGone()
	{
		$this->writeAppFile(e107::getFolder('plugins') . self::PLUGIN . '/' . self::PLUGIN . '_menu.php', "<?php\n");
		$page = $this->havePage(self::PROBE, array('menu_name' => self::PROBE));

		$kept = array(
			$this->place($page, self::PROBE),
			$this->place(self::PLUGIN . '/', self::PLUGIN . '_menu'),
		);
		$gone = array(
			$this->place($page + 1, self::PROBE),
			$this->place($page + 1, 'renamed' . self::PROBE),
			$this->place($page + 1, '', 0),
		);
		$logged = count($this->loggedRemovals($page + 1));

		$this->scan();

		self::assertSame($kept, $this->stillPlaced(array_merge($kept, $gone)));
		self::assertCount($logged + 2, $this->loggedRemovals($page + 1), 'the admin log must name the page of each menu taken out of an area');
	}

	public function testTheScanForgetsTheCachedPlacementsOfAPageThatIsGone()
	{
		$this->place($this->havePage(self::PROBE) + 1, self::PROBE);
		e107::getCache()->set_sys('menus_' . self::PROBE, 'placements', true);

		$this->scan();

		self::assertFalse(e107::getCache()->retrieve_sys('menus_' . self::PROBE, false, true));
	}

	public function testTheScanKeepsEveryPagePlacementWhereALanguageHasPagesOfItsOwn()
	{
		$db = e107::getDb();
		$placed = $this->place($this->havePage(self::PROBE) + 1, self::PROBE);

		self::assertTrue((bool) $db->copyTable('page', 'lan_spanish_page', true, true));
		$db->resetTableList();

		try
		{
			$this->scan();
		}
		finally
		{
			$db->dropTable('lan_spanish_page');
			$db->resetTableList();
		}

		self::assertSame(array($placed), $this->stillPlaced(array($placed)));
	}

	public function testTheScanKeepsEveryPagePlacementWhenThePageTableIsNotListed()
	{
		$db = e107::getDb();
		$placed = $this->place($this->havePage(self::PROBE) + 1, self::PROBE);
		$db->mySQLtableList = array('menus');

		try
		{
			$this->scan();
		}
		finally
		{
			$db->resetTableList();
		}

		self::assertSame(array($placed), $this->stillPlaced(array($placed)));
	}

	/**
	 * @param int $page
	 * @return string[] the detail of each admin log entry for a menu of $page taken out of its area
	 */
	private function loggedRemovals($page)
	{
		$details = e107::getDb()->createQueryBuilder()->select('dblog_remarks')->from('admin_log')->where('dblog_eventcode', 'MENU_04')->fetchColumn('dblog_remarks');

		return array_filter($details, function ($detail) use ($page)
		{
			return in_array((string) $page, array_slice(explode('[!br!]', $detail), 4, 1), true);
		});
	}

	/**
	 * @param int|string $path
	 * @param string $name
	 * @param int $location
	 * @return int the new placement's menu_id
	 */
	private function place($path, $name, $location = 1)
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('menus')->insertGetId(\Test\Rows::menu(array(
			'menu_name'     => $name,
			'menu_location' => $location,
			'menu_path'     => (string) $path,
		)));
	}

	/**
	 * @return void
	 */
	private function scan()
	{
		(new ReflectionClass('e_menuManager'))->newInstanceWithoutConstructor()->menuScanMenus();
	}

	/**
	 * @param int[] $ids
	 * @return int[] those of $ids the menus table still holds, in menu_id order
	 */
	private function stillPlaced(array $ids)
	{
		return array_map('intval', e107::getDb()->createQueryBuilder()->select('menu_id')->from('menus')
			->where('menu_id', 'IN', $ids)->orderBy('menu_id')->fetchColumn('menu_id'));
	}
}
