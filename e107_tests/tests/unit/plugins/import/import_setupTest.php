<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * @group plugins
 */
class import_setupTest extends \Test\Unit
{
	use \Test\ScratchFiles;

	/** @var string */
	private $folder;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/import_setup.php');
		require_once(__DIR__.'/import_setup_double.php');

		$this->folder = $this->makeScratchDir('import_setup');
		e107::getMessage()->reset();
	}

	protected function _after()
	{
		$this->removeScratch();
		e107::getMessage()->reset();
	}

	public function testAnUpgradeDeletesTheRetiredHtmlProviderAndItsIcon()
	{
		$provider = $this->writeScratchFile($this->folder.'providers/html_import_class.php', "<?php\n");
		$icon = $this->writeScratchFile($this->folder.'images/html.png', '');
		$kept = $this->writeScratchFile($this->folder.'providers/rss_import_class.php', "<?php\n");

		$this->importSetup()->upgrade_post(e107::getPlugin());

		self::assertFileDoesNotExist($provider, 'the Import tool would still offer HTML');
		self::assertFileDoesNotExist($icon);
		self::assertFileExists($kept, 'the upgrade deleted a provider the plugin still has');
		self::assertSame('', $this->warnings());
	}

	public function testInstallingOnASiteThatKeptTheProviderDeletesItToo()
	{
		$provider = $this->writeScratchFile($this->folder.'providers/html_import_class.php', "<?php\n");

		$this->importSetup()->install_post(e107::getPlugin());

		self::assertFileDoesNotExist($provider);
	}

	public function testAnUpgradeWhereTheProviderIsAlreadyGoneLeavesTheRestAndSaysNothing()
	{
		$kept = $this->writeScratchFile($this->folder.'providers/rss_import_class.php', "<?php\n");

		$this->importSetup()->upgrade_post(e107::getPlugin());

		self::assertFileExists($kept);
		self::assertSame('', $this->warnings());
	}

	public function testAnUpgradeThatCannotDeleteTheProviderTellsTheAdminWhichFile()
	{
		$provider = $this->folder.'providers/html_import_class.php';
		mkdir($provider, 0777, true);

		$this->importSetup()->upgrade_post(e107::getPlugin());

		$warnings = $this->warnings();

		self::assertStringContainsString($provider, $warnings);
		self::assertStringNotContainsString('LAN_', $warnings, 'the warning went out without its words');
	}

	public function testTheUpgradeIsAskedForOnlyWhileTheProviderIsOnDisk()
	{
		self::assertFalse($this->importSetup()->upgrade_required(), 'a site without the provider was asked to upgrade');

		$this->writeScratchFile($this->folder.'providers/html_import_class.php', "<?php\n");

		self::assertTrue($this->importSetup()->upgrade_required());
	}

	/**
	 * @return import_setup_double
	 */
	private function importSetup()
	{
		return new import_setup_double($this->folder);
	}

	/**
	 * @return string every warning queued, one per line
	 */
	private function warnings()
	{
		return implode("\n", (array) e107::getMessage()->get(E_MESSAGE_WARNING, 'default', true));
	}
}
