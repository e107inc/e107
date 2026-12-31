<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2026 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */

	class e_menuManagerTest extends \Test\Unit
	{
		use \Test\HtmlAttributes;
		use \Test\PageRows;

		const PROBE = 'menuscanprobe_menu';

		/** @var array[] the menus table as it stood before the test */
		private $menus = array();

		protected function _before()
		{
			$this->menus = e107::getDb()->createQueryBuilder()->select('*')->from('menus')->fetchAll();
		}

		protected function _after()
		{
			$this->removePages();

			$db = e107::getDb();
			$db->createQueryBuilder()->delete('menus')->where('menu_id', '>', 0)->execute();

			foreach($this->menus as $row)
			{
				$db->createQueryBuilder()->insert('menus')->values($row)->execute();
			}
		}

		public function testChecklayoutPreviewsFeatureboxWithoutThePluginLanguageFile()
		{
			list($out, $exitCode) = $this->previewInBareBootstrap('{FEATUREBOX}');

			self::assertReadNoUndefinedConstant('\w+', $out,
				"checklayout() must not print a constant only the featurebox plugin defines (#5956).\n" . $out);
			$this->assertSame(0, $exitCode, "Previewing a {FEATUREBOX} layout area must not fatal.\n" . $out);
			$this->assertStringContainsString('[Feature Box]', $out,
				"The preview should fall back to the plugin's English name.\n" . $out);
		}

		public function testAMenuWhoseFileIsGoneIsRemovedWhenAnotherMenuFileNameContainsItsName()
		{
			$this->placeProbe('menuscan_a/');
			$this->writeMenuFile('menuscan_b/c' . self::PROBE . '.php');

			$this->scanMenus();

			self::assertSame(array(), $this->pathsOf(self::PROBE), 'every row of a menu whose file is gone must be removed');
			self::assertSame(array('menuscan_b/'), $this->pathsOf('c' . self::PROBE));
		}

		public function testAMenuFileNamedLikeAnotherFoldersMenuIsAddedAndOfferedBesideIt()
		{
			$this->writeMenuFile('menuscan_a/' . self::PROBE . '.php');
			$this->writeMenuFile('menuscan_b/' . self::PROBE . '.php');
			$this->placeProbe('menuscan_a/');

			$this->scanMenus();

			self::assertSame(array('menuscan_a/', 'menuscan_a/', 'menuscan_b/'), $this->pathsOf(self::PROBE));

			$paths = e107::getDb()->createQueryBuilder()->select('menu_id', 'menu_path')->from('menus')->where('menu_name', self::PROBE)->fetchPairs('menu_id', 'menu_path');
			$offered = array();
			foreach(array_intersect($this->offeredIds(), array_keys($paths)) as $id)
			{
				$offered[] = $paths[$id];
			}
			sort($offered);

			self::assertSame(array('menuscan_a/', 'menuscan_b/'), $offered, 'the Menu Manager must offer each folder\'s menu once');
		}

		public function testAMenuWhoseFileIsGoneIsRemovedFromAFolderWhoseNameHasADigit()
		{
			$this->store('menuscan9/', self::PROBE, 0);

			$this->scanMenus();

			self::assertSame(array(), $this->pathsOf(self::PROBE));
		}

		public function testAMenuStoredWithoutItsTrailingSlashOrInAnotherCaseIsKept()
		{
			$this->writeMenuFile('menuscan_a/' . self::PROBE . '.php');
			$kept = array(
				$this->store('menuscan_a', self::PROBE, 1),
				$this->store('MenuScan_A/', 'MenuScanProbe_menu', 2),
			);

			$this->scanMenus();

			$probes = array();
			foreach(e107::getDb()->createQueryBuilder()->select('menu_id', 'menu_name')->from('menus')->orderBy('menu_id', 'ASC')->fetchAll() as $row)
			{
				if(strtolower($row['menu_name']) === self::PROBE)
				{
					$probes[] = (int) $row['menu_id'];
				}
			}

			self::assertSame($kept, $probes, 'a placed menu whose file is there must keep its rows, and its file must not be added a second time');
		}

		public function testAPlacedMenuDeeperThanTheScanLooksIsKeptWhileItsFileIsThere()
		{
			$this->writeMenuFile('menuscan_a/menus/more/' . self::PROBE . '.php');
			$this->placeProbe('menuscan_a/menus/more/');
			$this->placeProbe('menuscan_b/menus/more/');

			$this->scanMenus();

			self::assertSame(array('menuscan_a/menus/more/'), $this->pathsOf(self::PROBE), 'only the placed row whose file is there stays');
		}

		public function testAMenuOfAPluginThatIsNotInstalledIsRemovedHoweverDeepItsFileIs()
		{
			$this->writeAppFile(e107::getFolder('plugins') . 'menuscan_a/plugin.xml', '<e107Plugin name="Menu scan probe" />');
			foreach(array('menuscan_a/', 'menuscan_a/menus/more/') as $path)
			{
				$this->writeMenuFile($path . self::PROBE . '.php');
				$this->placeProbe($path);
			}

			$this->scanMenus();

			self::assertSame(array(), $this->pathsOf(self::PROBE));
		}

		public function testEachPageMenuIsAddedOnceAndKept()
		{
			$stored = $this->havePage('menuscanstored', array('menu_name' => 'menuscan-page'));
			$this->store($stored, 'menuscan-page', 0);
			$added = $this->havePage('menuscanadded', array('menu_name' => 'menuscan-page'));
			$pages = array((string) $stored, (string) $added);
			sort($pages);

			$this->scanMenus();
			$this->scanMenus();

			self::assertSame($pages, $this->pathsOf('menuscan-page'), 'each page must have one menu row, however many pages share its menu name');
		}

		public function testAPageWithoutAMenuNameIsNotOffered()
		{
			$blank = array(
				$this->store($this->havePage('menuscanblank1'), '', 0),
				$this->store($this->havePage('menuscanblank2'), '', 0),
			);

			self::assertSame(array(), array_values(array_intersect($blank, $this->offeredIds())));
		}

		/**
		 * @param string $path
		 * @param string $name
		 * @param int $location
		 * @return int the new row's menu_id
		 */
		private function store($path, $name, $location)
		{
			$id = e107::getDb()->createQueryBuilder()->insert('menus')->insertGetId(array(
				'menu_name'     => $name,
				'menu_location' => $location,
				'menu_order'    => 0,
				'menu_class'    => '0',
				'menu_pages'    => '',
				'menu_path'     => (string) $path,
				'menu_layout'   => '',
				'menu_parms'    => '',
			));
			self::assertNotEmpty($id, 'the menu row was not stored');

			return (int) $id;
		}

		/**
		 * Stores the probe menu as the scan lists it and as placed in the first area.
		 *
		 * @param string $path
		 */
		private function placeProbe($path)
		{
			$this->store($path, self::PROBE, 0);
			$this->store($path, self::PROBE, 1);
		}

		/**
		 * @param string $path relative to the plugins folder
		 */
		private function writeMenuFile($path)
		{
			$this->writeAppFile(e107::getFolder('plugins') . $path, "<?php\n");
		}

		private function scanMenus()
		{
			require_once(e_HANDLER . 'menumanager_class.php');
			(new ReflectionClass('e_menuManager'))->newInstanceWithoutConstructor()->menuScanMenus();
		}

		/**
		 * @return int[] the menu_id of every menu the Menu Manager's selector offers
		 */
		private function offeredIds()
		{
			require_once(e_HANDLER . 'menumanager_class.php');
			$selector = e_mm_layout::menuSelector();

			return array_map('intval', $this->attributesOf($selector['text'], '//input[@name="menuselect[]"]/@value'));
		}

		/**
		 * @param string $name
		 * @return string[] the menu_path of every row named $name, sorted
		 */
		private function pathsOf($name)
		{
			$paths = e107::getDb()->createQueryBuilder()->select('menu_path')->from('menus')->where('menu_name', $name)->fetchColumn('menu_path');
			sort($paths);

			return $paths;
		}

		/**
		 * Runs one theme-layout shortcode through {@see e_menuManager::checklayout()}
		 * in a child process whose bootstrap defines no global plugin language
		 * constants, the state of a site that has not installed the plugin.
		 *
		 * @param string $fragment
		 * @return array output and exit code
		 */
		private function previewInBareBootstrap($fragment)
		{
			$code  = "error_reporting(E_ALL); ";
			$code .= "require_once('" . addslashes(APP_PATH . '/e107_handlers/menumanager_class.php') . "'); ";
			$code .= "\$reflection = new ReflectionClass('e_menuManager'); ";
			$code .= "\$reflection->newInstanceWithoutConstructor()->checklayout('" . $fragment . "');";

			list($output, $exitCode) = $this->runInBootedCli($code, '', array('cli' => true, 'no_lan' => true));

			return array(implode("\n", $output), $exitCode);
		}
	}
