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
 * How an authentication method's login class is found and built: by a login, which may try a second method in the same request, and by the admin page's connection test.
 */
class alt_auth_login_classTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\InstalledPlugins;

	protected function _before()
	{
		$this->installPluginFor('alt_auth', 'alt_auth');
	}

	protected function _after()
	{
		$this->uninstallInstalledPlugins();
	}

	public function testASecondExternalMethodLoadsInTheRequestThatTriedTheFirst()
	{
		$php = <<<'PHP'
foreach(array('importdb', 'radius') as $method)
{
	$login = new alt_login($method, $username, $userpass);
	echo "\n@@", $method, '=', $login->loginResult, "@@\n";
}
PHP;

		$printed = $this->printedByALoginChild($php);

		self::assertSame(0, preg_match('/Cannot (re)?declare class/', $printed), "two method files declared one class:\n".$printed);
		self::assertSame(2, preg_match_all('/@@(importdb|radius)=-?\d+@@/', $printed), "a method gave no answer:\n".$printed);
	}

	/**
	 * @return array
	 */
	public function methodsReadingSettingsInTheirConstructorProvider()
	{
		return array(
			'LDAP'   => array('ldap'),
			'RADIUS' => array('radius'),
		);
	}

	/**
	 * @dataProvider methodsReadingSettingsInTheirConstructorProvider
	 */
	public function testAMethodIsBuiltBeforeItsSettingsAreSavedWithoutAnError($method)
	{
		$php = <<<'PHP'
class alt_auth_login_classTest_builder extends alt_auth_base
{
	public function build($method)
	{
		$class = $this->authLoginClass($method);
		return new $class;
	}
}
$builder = new alt_auth_login_classTest_builder;
$raised = array();
set_error_handler(function ($level, $message, $file, $line) use (&$raised)
{
	$raised[] = basename($file).':'.$line.' '.$message;
	return true;
}, E_ALL);
$builder->build('@@METHOD@@');
restore_error_handler();
echo "\n@@raised=", json_encode($raised), "@@\n";
PHP;

		$printed = $this->printedByALoginChild(str_replace('@@METHOD@@', $method, $php));

		self::assertSame(1, preg_match('/@@raised=(.*)@@/', $printed, $raised), "the method was not built:\n".$printed);
		self::assertSame(array(), json_decode($raised[1], true));
	}

	public function testTheConnectionTestOnAMethodsPageBuildsItsLoginClass()
	{
		$seed = "e107::getUser()->setData(e107::user(1)); ";
		$seed .= "e107::getConfig()->setPref('plug_installed/alt_auth', '0.4.1'); ";
		$seed .= "\$_POST = array('testauth' => '1', 'nametovalidate' => '', 'passtovalidate' => ''); ";

		$page = $this->renderInBootedCli('e107_plugins/alt_auth/radius_conf.php', $seed, self::buffered(), array('e_ADMIN_AREA' => true));

		self::assertStringNotContainsString('Fatal error', $page, "the page died:\n".$page);
		self::assertStringContainsString('Previous validation', $page, "the connection test reported nothing:\n".$page);
	}

	/**
	 * @param string $php run in a booted child once login.php and alt_login are loaded, with $username and $userpass set
	 * @return string what the child printed
	 */
	private function printedByALoginChild($php)
	{
		$prelude = <<<'PHP'
require_once(e_HANDLER.'login.php');
require_once(e_PLUGIN.'alt_auth/alt_auth_login_class.php');
$username = 'e107help-nobody';
$userpass = 'not-a-password';

PHP;

		list($output) = $this->runInBootedCli($prelude.$php, self::buffered());

		return implode("\n", $output);
	}
}
