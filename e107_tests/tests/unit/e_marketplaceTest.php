<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_marketplaceTest extends \Test\Unit
	{
		/** @var e_marketplace */
		private $mp;

		/** Downloaded into e_PLUGIN by testDownload(), removed again in _after(). */
		const DOWNLOADED_PLUGIN = 'thing';

		protected function _after()
		{
			foreach(array(e_PLUGIN, e_TEMP) as $dir)
			{
				if(is_dir($dir.self::DOWNLOADED_PLUGIN))
				{
					e107::getFile()->removeDir($dir.self::DOWNLOADED_PLUGIN);
				}
			}
		}

		protected function _before()
		{
			require_once(e_HANDLER."e_marketplace.php");

			try
			{
				$mock_adapter = $this->make('e_marketplace_adapter_wsdl',
					[
						'getRemoteFile' => function($remote_url, $local_file, $type='temp')
						{
							file_put_contents(e_TEMP.$local_file,
								/**
								 * Zip file containing:
								 *   thing/
								 *   thing/plugin.php
								 *   thing/theme.php
								 *   thing/index.php
								 *   thing/README.md
								 */
								base64_decode(
									<<<DATA
UEsDBAoAAAAAAHaVYU0AAAAAAAAAAAAAAAAGABwAdGhpbmcvVVQJAAOvj9tbuI/bW3V4CwABBOgD
AAAE6AMAAFBLAwQKAAAAAABxlWFNAAAAAAAAAAAAAAAAEAAcAHRoaW5nL3BsdWdpbi5waHBVVAkA
A6aP21umj9tbdXgLAAEE6AMAAAToAwAAUEsDBAoAAAAAAHOVYU0AAAAAAAAAAAAAAAAPABwAdGhp
bmcvdGhlbWUucGhwVVQJAAOpj9tbqY/bW3V4CwABBOgDAAAE6AMAAFBLAwQKAAAAAAB0lWFNAAAA
AAAAAAAAAAAADwAcAHRoaW5nL2luZGV4LnBocFVUCQADrI/bW6yP21t1eAsAAQToAwAABOgDAABQ
SwMECgAAAAAAdpVhTQAAAAAAAAAAAAAAAA8AHAB0aGluZy9SRUFETUUubWRVVAkAA6+P21uvj9tb
dXgLAAEE6AMAAAToAwAAUEsBAh4DCgAAAAAAdpVhTQAAAAAAAAAAAAAAAAYAGAAAAAAAAAAQAP1B
AAAAAHRoaW5nL1VUBQADr4/bW3V4CwABBOgDAAAE6AMAAFBLAQIeAwoAAAAAAHGVYU0AAAAAAAAA
AAAAAAAQABgAAAAAAAAAAAC0gUAAAAB0aGluZy9wbHVnaW4ucGhwVVQFAAOmj9tbdXgLAAEE6AMA
AAToAwAAUEsBAh4DCgAAAAAAc5VhTQAAAAAAAAAAAAAAAA8AGAAAAAAAAAAAALSBigAAAHRoaW5n
L3RoZW1lLnBocFVUBQADqY/bW3V4CwABBOgDAAAE6AMAAFBLAQIeAwoAAAAAAHSVYU0AAAAAAAAA
AAAAAAAPABgAAAAAAAAAAAC0gdMAAAB0aGluZy9pbmRleC5waHBVVAUAA6yP21t1eAsAAQToAwAA
BOgDAABQSwECHgMKAAAAAAB2lWFNAAAAAAAAAAAAAAAADwAYAAAAAAAAAAAAtIEcAQAAdGhpbmcv
UkVBRE1FLm1kVVQFAAOvj9tbdXgLAAEE6AMAAAToAwAAUEsFBgAAAAAFAAUAoQEAAGUBAAAAAA==
DATA
								));
							return true;
						}
					]);
				$this->mp = $this->make('e_marketplace',
					[
						'adapter' => $mock_adapter
					]);
				$this->mp->__construct();
			}
			catch (Exception $e)
			{
				$this->assertTrue(false, "Couldn't load e_marketplace object");
			}
		}

		public function testDownload()
		{
			$path = e_PLUGIN."thing";
			$tempPath = e_TEMP."thing";
			$id = 912;

			if(is_dir($path))
			{
				e107::getFile()->removeDir($path);
			//	rename($path, $path."_old_".time());
			}

			if(is_dir($tempPath))
			{
				e107::getFile()->removeDir($tempPath);
				// rename($tempPath, $tempPath."_old_".time());
			}

			$status = $this->mp->download($id,'','plugin' );

			$this->assertTrue($status,"Couldn't download plugin or move to plugin folder.");

			$exists = (is_dir($path) && count(scandir($path)) > 4);

			$this->assertTrue($exists,"plugin folder is missing files.");

		}

		public function testTheSoapAdapterCallsTheServiceOverHttps()
		{
			$this->assertStringStartsWith('https://', $this->soapOption('location'));
		}

		public function testTheSoapAdapterDoesNotTellTheServiceThePhpVersion()
		{
			$this->assertSame('e107', $this->soapOption('user_agent'));
		}

		/**
		 * @param string $name
		 * @return string the option the adapter builds its SOAP client with, '' for none
		 */
		private function soapOption($name)
		{
			if(class_exists('SoapClient', false))
			{
				$this->markTestSkipped('ext/soap is loaded, so the client the adapter builds cannot be stood in for');
			}

			list($value) = $this->marksFromBootedCli(
				'require_once('.var_export(codecept_data_dir().'SoapClientRecorder.php', true).'); '.
				'require_once(e_HANDLER."e_marketplace.php"); '.
				'new e_marketplace_adapter_wsdl(); '.
				'$options = SoapClient::$built[0][1]; $name = '.var_export($name, true).'; '.
				'echo "@@".(isset($options[$name]) ? $options[$name] : "")."@@";',
				1
			);

			return $value;
		}
	}
