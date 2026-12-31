<?php


	class languageTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;

		/** @var language */
		protected $lan;

		protected function _before()
		{

			try
			{
				$this->lan = $this->make('language');
			}

			catch(Exception $e)
			{
				$this->fail( $e->getMessage());
			}

		}


		public function testTheMemberPageGivesAV1TemplateItsRatingLabel()
		{
			self::assertStringContainsString('PHRASE=Rating.',
				$this->renderInBootedCli('user.php', "register_shutdown_function(function() { echo 'PHRASE=', defset('LAN_406', 'undefined'), '.'; }); "));
		}

		public function testLanguageHelpFiles()
		{
			$list = scandir(e_LANGUAGEDIR."English/admin/help");
			$ns = e107::getRender();
			$pref = e107::getPref();
			e107::getMessage()->addInfo("Dummy Info");


			foreach($list as $file)
			{
				if(strpos($file, ".php") === false)
				{
					continue;
				}


				ob_start();
				$path = e_LANGUAGEDIR.'English/admin/help/'.$file;
				require_once($path);
				$result = ob_get_clean();

				$this->assertNotEmpty($result, $path. " was empty." );
			}

		}

		/**
		 * The guard reads $_select_array before anything writes it, so the class must declare it.
		 */
		public function testGetLanSelectArrayReadsADeclaredProperty()
		{
			$this->assertTrue(defined('e_LANLIST'), 'e_LANLIST never reached the constant table.');

			$errors = array();
			set_error_handler(function ($no, $str) use (&$errors) {
				$errors[] = $str;

				return true;
			});

			$language = new language();
			$select = $language->getLanSelectArray();

			restore_error_handler();

			$this->assertSame(array(), $errors, 'getLanSelectArray() complained on its first call.');
			$this->assertNotEmpty($select, 'getLanSelectArray() returned no languages.');
		}

	}
