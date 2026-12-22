<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\User;

class SignInMethodHealthTest extends \Codeception\Test\Unit
{
	use \Test\InstalledPlugins;

	/** @var SignInMethodHealth */
	private $health;

	protected function _before()
	{
		$this->installPluginFor('alt_auth', 'alt_auth');
		\e107::getDb()->delete('alt_auth');
		$this->health = new SignInMethodHealth(\e107::getDb('sign_in_method_health'));
	}

	protected function _after()
	{
		$this->uninstallInstalledPlugins();
	}

	public function testAMethodNeverSeenWorkingAdmitsHoweverOftenItIsLost()
	{
		self::assertNull($this->health->stateOf('ldap'));
		self::assertFalse($this->health->lost('ldap'));
		self::assertFalse($this->health->lost('ldap'));
		self::assertSame(SignInMethodHealth::ADMITS, $this->health->stateOf('ldap'));
	}

	public function testAMethodThatWorkedRefusesOnceLostUntilItWorksAgain()
	{
		$this->health->lost('ldap');
		$this->health->worked('ldap');
		self::assertSame(SignInMethodHealth::WORKS, $this->health->stateOf('ldap'));

		self::assertTrue($this->health->lost('ldap'));
		self::assertTrue($this->health->lost('ldap'));
		self::assertSame(SignInMethodHealth::REFUSES, $this->health->stateOf('ldap'));

		$this->health->worked('ldap');
		self::assertSame(SignInMethodHealth::WORKS, $this->health->stateOf('ldap'));
	}

	public function testAMethodIsLostInEveryLanguage()
	{
		$db = \e107::getDb('sign_in_method_health');
		$db->mySQLlanguage = 'French';
		$health = new SignInMethodHealth($db);
		$health->worked('ldap');

		self::assertSame('', $db->mySQLlanguage);
		self::assertSame(SignInMethodHealth::WORKS, $this->health->stateOf('ldap'));
	}

	public function testOneMethodSaysNothingAboutAnotherAndEachKeepsOneRow()
	{
		$this->health->worked('ldap');
		$this->health->worked('ldap');

		self::assertFalse($this->health->lost('radius'));
		self::assertSame(SignInMethodHealth::WORKS, $this->health->stateOf('ldap'));
		self::assertSame(2, (int) \e107::getDb()->count('alt_auth'));
	}
}
