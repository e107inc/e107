<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The Update button that e107_admin/plugin.php shows once it has downloaded a newer version of an installed plugin.
 */
class pluginUpdateAfterDownloadTest extends \Test\Unit
{
	use \Test\GateDouble;

	const FOLDER = 'aaa_plugin_update_after_download_test';

	const DECLARATION = 'e107_plugins/'.self::FOLDER.'/plugin.xml';

	protected function _before()
	{
		$this->writeAppFile(self::DECLARATION, \Test\PluginDeclaration::xml(self::FOLDER));

		e107::getPlug()->clearCache();
		e107::getPlugin()->update_plugins_table('update');
		e107::getPlugin()->install(self::FOLDER);
	}

	protected function _after()
	{
		e107::getPlugin()->uninstall(self::FOLDER);
		$this->deleteAppFile(self::DECLARATION);

		e107::getDb()->createQueryBuilder()->delete('plugin')->where('plugin_path', self::FOLDER)->execute();
		e107::getPlug()->clearCache();
	}

	public function testTheButtonUpdatesThePluginThatWasDownloaded()
	{
		if(class_exists('SoapClient'))
		{
			$this->markTestSkipped('With the SOAP extension loaded the download page asks e107.org through SoapClient, which nothing here answers for.');
		}

		self::assertSame('1.0', $this->storedVersion());

		$address = parse_url($this->updateButtonAfterTheDownload());
		self::assertStringEndsWith('/plugin.php', $address['path']);
		self::assertSame('1.0', $this->storedVersion(), 'the download alone was not meant to update the plugin');

		$this->openPluginManager($address['query']);

		self::assertSame('2.0', $this->storedVersion());
	}

	/**
	 * @return string where the button on the page of a finished download leads
	 */
	private function updateButtonAfterTheDownload()
	{
		$download = base64_encode(http_build_query(array('plugin_id' => 1, 'plugin_folder' => self::FOLDER, 'plugin_mode' => 'addon')));
		$page = $this->openPluginManager(
			http_build_query(array('mode' => 'online', 'action' => 'download', 'src' => $download, 'e-token' => 'e107tests')),
			self::seedDownloadOfVersion('2.0')
		);

		$buttons = self::pageXPath($page)->query('//a[normalize-space()="'.LAN_UPDATE.'"]');
		self::assertSame(1, $buttons->length, "the page of the download has no single Update button:\n".$page);

		return $buttons->item(0)->getAttribute('href');
	}

	/**
	 * @param string $query
	 * @param string $seed PHP to run before the page
	 * @return string the plugin manager's page
	 */
	private function openPluginManager($query, $seed = '')
	{
		return $this->openAdminPage('e107_admin/plugin.php', $query, '0', "defined('e_TOKEN') || define('e_TOKEN', 'e107tests'); ".self::gateSeedAnswering('').$seed);
	}

	/**
	 * @param string $version
	 * @return string PHP that has the child's downloads succeed and unpack $version of the plugin
	 */
	private static function seedDownloadOfVersion($version)
	{
		return 'e107::getFile(); class e_file_downloading extends e_file {'
			.' function getRemoteFile($remote_url, $local_file, $type = "temp", $timeout = 40) { return (bool) file_put_contents($this->remoteFilePath($type).$local_file, str_repeat("0", 400)); }'
			.' public function unzipArchive($localfile, $type, $overwrite = false) { unlink(e_TEMP.$localfile); return (bool) file_put_contents('.var_export(APP_PATH.'/'.self::DECLARATION, true).', '.var_export(\Test\PluginDeclaration::xml(self::FOLDER, true, '', $version), true).'); }'
			.' } call_user_func(Closure::bind(function() { unset(self::$_known_handlers["e_file"]); self::$_overload_handlers["e_file"] = array("e_file_downloading", ""); }, null, "e107")); ';
	}

	/**
	 * @return string the version the site has for the plugin
	 */
	private function storedVersion()
	{
		return (string) e107::getDb()->createQueryBuilder()->select('plugin_version')->from('plugin')->where('plugin_path', self::FOLDER)->fetchOne();
	}
}
