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
 * The classes alt_auth stores for an account it signs in against another database: the e107db and otherdb methods read this site's own database under another table prefix, and copy the account's classes from it.
 * Every alt_auth method file declares a class named auth_login, so the sign-in runs in a child process of its own.
 */
class alt_auth_loginTest extends \Test\Unit
{
	const PREFIX = 'p7aa_';

	const LOGIN = 'p7aamember';

	const PASSWORD = 'p7aa-secret';

	/** The initial classes a site set before No One, Admin and Main Admin were refused. */
	const INITIAL_CLASSES = '3,250,254,255';

	/** The classes the other database holds for the account, as a site that still accepted No One, Admin and Main Admin stored them. */
	const REMOTE_CLASSES = '5,250,254,255';

	protected function _before()
	{
		e107::getPlugin()->install('alt_auth');
		$this->forget();

		$sql = e107::getDb();
		self::assertNotFalse($sql->gen('CREATE TABLE `'.self::PREFIX.'user` LIKE `'.MPREFIX.'user`'));
		self::assertNotFalse($sql->gen("INSERT INTO `".self::PREFIX."user` (`user_name`, `user_loginname`, `user_password`, `user_email`, `user_ban`, `user_class`, `user_join`)
			VALUES ('".self::LOGIN."', '".self::LOGIN."', '".md5(self::PASSWORD)."', '".self::LOGIN."@e107help.test', 0, '".self::REMOTE_CLASSES."', ".time().")"));

		list($host, $port) = array_pad(explode(':', e107::getMySQLConfig('server'), 2), 2, '3306');
		$settings = array(
			'e107db' => array(
				'prefix' => self::PREFIX,
			),
			'otherdb' => array(
				'table'          => self::PREFIX.'user',
				'user_field'     => 'user_loginname',
				'password_field' => 'user_password',
			),
		);

		foreach($settings as $method => $own)
		{
			$own += array(
				'server'          => $host,
				'port'            => $port,
				'username'        => e107::getMySQLConfig('user'),
				'password'        => e107::getMySQLConfig('password'),
				'database'        => e107::getMySQLConfig('defaultdb'),
				'password_method' => 'md5',
			);

			$named = array();
			foreach($own as $name => $value)
			{
				$named[$method.'_'.$name] = $value;
			}

			$this->saveSettings($method, $named);
		}
	}

	protected function _after()
	{
		$this->forget();
		e107::getPlugin()->uninstall('alt_auth', array('delete_tables' => 1));
	}

	/**
	 * The method, and the setting that has it copy the account's classes.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function classSettings()
	{
		return array(
			'e107db, as its page saves it'    => array('e107db', 'e107db_xf_user_class', '1'),
			'e107db, in other letter case'    => array('e107db', 'e107db_xf_USER_CLASS', '1'),
			'otherdb, as its page saves it'   => array('otherdb', 'otherdb_xf_user_class', 'user_class'),
			'otherdb, padded with whitespace' => array('otherdb', "otherdb_xf_user_class\t", 'user_class'),
		);
	}

	public function testANewAccountTakesOnlyTheInitialClassesItMayHold()
	{
		self::assertSame("'3'", $this->signIn('e107db', array('e107db_xf_user_class' => '1')));
	}

	public function testAFirstSignInCreatesTheAccountWhenTheClassFieldIsNamedInOtherLetterCase()
	{
		self::assertSame("'3'", $this->signIn('e107db', array('e107db_xf_USER_CLASS' => '1')));
	}

	/**
	 * @dataProvider classSettings
	 * @param string $method
	 * @param string $name
	 * @param string $value
	 */
	public function testAnExistingAccountTakesOnlyTheCopiedClassesItMayHold($method, $name, $value)
	{
		$this->addLocalAccount();

		self::assertSame("'5'", $this->signIn($method, array($name => $value)));
	}

	/**
	 * The settings column is widened as on a site whose short table prefix leaves room for such a name.
	 */
	public function testAClassFieldNamedWithItsTableDoesNotGetPastTheCheck()
	{
		self::assertNotFalse(e107::getDb()->gen("ALTER TABLE `".MPREFIX."alt_auth` MODIFY `auth_parmname` varchar(60) NOT NULL default ''"));
		$this->addLocalAccount();

		self::assertSame("'5'", $this->signIn('otherdb', array(
			'otherdb_xf_user_class'                 => 'user_class',
			'otherdb_xf_'.MPREFIX.'user.user_class' => 'user_class',
		)));
	}

	private function addLocalAccount()
	{
		self::assertNotEmpty(e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::LOGIN,
			'user_loginname' => self::LOGIN,
			'user_email'     => self::LOGIN.'@example.com',
			'user_password'  => md5('p7aa-local'),
			'user_join'      => time(),
			'user_ban'       => 0,
			'user_class'     => '',
		)));
	}

	/**
	 * Sign {@see alt_auth_loginTest::LOGIN} in through $method with the extra $settings, saved in their order, with {@see alt_auth_loginTest::INITIAL_CLASSES} as the initial classes.
	 *
	 * @param string $method
	 * @param string[] $settings setting value by setting name
	 * @return string the account's stored user_class afterwards, as var_export() prints it
	 */
	private function signIn($method, array $settings)
	{
		$this->saveSettings($method, $settings);

		$php = <<<'PHP'
e107::getConfig()->set('initial_user_classes', '%s');
require_once(e_HANDLER.'login.php');
require_once(e_PLUGIN.'alt_auth/alt_auth_login_class.php');
$username = '%s';
$password = '%s';
$login = new alt_login('%s', $username, $password);
$stored = e107::getDb()->createQueryBuilder()->select('user_class')->from('user')->where('user_loginname', $username)->fetchOne();
echo "\n@@RESULT=", ($login->loginResult === LOGIN_CONTINUE ? 'accepted' : var_export($login->loginResult, true)), "@@CLASSES=", var_export($stored, true), "@@\n";
PHP;

		list($output, $status) = $this->runInBootedCli(sprintf($php, self::INITIAL_CLASSES, self::LOGIN, self::PASSWORD, $method));
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the sign-in never returned:\n".$printed);
		self::assertSame(1, preg_match('/@@RESULT=(.*)@@CLASSES=(.*)@@/', $printed, $match), "the child reported nothing:\n".$printed);
		self::assertSame('accepted', $match[1], "alt_auth did not accept the account:\n".$printed);

		return $match[2];
	}

	/**
	 * Save $settings for $method in their order, which is the order the method reads them back in.
	 *
	 * @param string $method
	 * @param string[] $settings setting value by setting name
	 */
	private function saveSettings($method, array $settings)
	{
		foreach($settings as $name => $value)
		{
			self::assertNotFalse(e107::getDb()->createQueryBuilder()->insert('alt_auth')
				->values(array('auth_type' => $method, 'auth_parmname' => $name, 'auth_parmval' => base64_encode(base64_encode($value))))->execute());
		}
	}

	private function forget()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `'.self::PREFIX.'user`');
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_loginname', self::LOGIN)->execute();
	}
}
