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
 * Which account alt_auth signs in against another database, and the classes it stores for it: the e107db and otherdb methods read this site's own database under another table prefix, and copy the account's classes from it.
 * Every alt_auth method file declares a class named auth_login, so the sign-in runs in a child process of its own.
 */
class alt_auth_loginTest extends \Test\Unit
{
	use \Test\AltAuthSettings;

	const PREFIX = 'p7aa_';

	const LOGIN = 'p7aamember';

	const PASSWORD = 'p7aa-secret';

	const LOCAL_PASSWORD = 'p7aa-local';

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

	/**
	 * A name the other database accepted, and the local account the lookup finds for it, as array(name, login name, email address).
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function namesThatOnlyResembleAnAccounts()
	{
		$longest = str_pad(self::LOGIN, 30, 'x');

		return array(
			'an equals sign more'          => array('p7aa=member', self::LOGIN, 'p7aa@example.com'),
			'a number sign more'           => array('p7aamember#', self::LOGIN, 'p7aa@example.com'),
			'the word OR more'             => array('p7aa OR member', self::LOGIN, 'p7aa@example.com'),
			'an accent more'               => array("p7a\xC3\xA1member", self::LOGIN, 'p7aa@example.com'),
			'longer than a login name'     => array($longest.'y', $longest, 'p7aa@example.com'),
			'longer, by spaces and a word' => array(str_pad(self::LOGIN, 30).'y', self::LOGIN, 'p7aa@example.com'),
			'an entity spelt out'          => array('p7aa&#039;member', 'p7aa&039;member', 'p7aa@example.com'),
			'the email address'            => array('p7aa@example.com', self::LOGIN, 'p7aa@example.com'),
		);
	}

	/**
	 * @dataProvider namesThatOnlyResembleAnAccounts
	 * @param string $name
	 * @param string $loginName
	 * @param string $email
	 */
	public function testANameThatOnlyResemblesAnAccountsIsRefusedAndChangesNothing($name, $loginName, $email)
	{
		$this->renameRemoteAccount($name);
		$id = $this->addLocalAccount(array('user_loginname' => $loginName, 'user_email' => $email));

		self::assertSame('-1', $this->signInAs($name, 'otherdb', array()));
		self::assertSame(md5(self::LOCAL_PASSWORD), $this->storedPassword($id));
	}

	/**
	 * @return array<string, string[]>
	 */
	public function databaseMethods()
	{
		return array('otherdb' => array('otherdb'), 'e107db' => array('e107db'));
	}

	/**
	 * @dataProvider databaseMethods
	 * @param string $method
	 */
	public function testANameTheOtherDatabaseOnlyMatchedToAnotherIsRefusedAndChangesNothing($method)
	{
		$this->renameRemoteAccount("p7a\xC3\xA1member");
		$id = $this->addLocalAccount();

		self::assertNotSame('accepted', $this->signInAs(self::LOGIN, $method, array()));
		self::assertSame(md5(self::LOCAL_PASSWORD), $this->storedPassword($id));
	}

	public function testAnAddressTheOtherDatabaseContradictsIsRefusedAndLogged()
	{
		$this->renameRemoteAccount('p7aa@example.com', 'p7aa-theirs@example.com');
		$id = $this->addLocalAccount(array('user_email' => 'p7aa@example.com'));
		$logged = $this->refusalsLogged();

		self::assertSame('-1', $this->signInAs('p7aa@example.com', 'otherdb', array('otherdb_xf_user_email' => 'user_email'), 1));
		self::assertSame(md5(self::LOCAL_PASSWORD), $this->storedPassword($id));
		self::assertSame($logged + 1, $this->refusalsLogged());
	}

	/**
	 * @return int
	 */
	private function refusalsLogged()
	{
		return (int) e107::getDb()->createQueryBuilder()->from('admin_log')->where('dblog_title', 'LAN_AL_AUTH_04')->where('dblog_eventcode', 'AUTH_04')->count();
	}

	/**
	 * As array(name, login name, email address, extra otherdb settings, the way members sign in).
	 *
	 * @return array<string, array{string, string, string, string[], int}>
	 */
	public function namesThatAreAnAccounts()
	{
		$copyEmail = array('otherdb_xf_user_email' => 'user_email');

		return array(
			'the login name'                            => array(self::LOGIN, self::LOGIN, 'p7aa@example.com', array(), 2),
			'in capital letters'                        => array('P7AAMEMBER', self::LOGIN, 'p7aa@example.com', array(), 2),
			'with an apostrophe'                        => array("p7aa'member", 'p7aa&039;member', 'p7aa@example.com', array(), 2),
			'the address the other database also gives' => array('p7aa@example.com', self::LOGIN, 'p7aa@example.com', $copyEmail, 2),
			'the address, where nothing else signs in'  => array('p7aa@example.com', self::LOGIN, 'p7aa@example.com', array(), 1),
		);
	}

	/**
	 * @dataProvider namesThatAreAnAccounts
	 * @param string $name
	 * @param string $loginName
	 * @param string $email
	 * @param string[] $settings
	 * @param int $signInWith allowEmailLogin
	 */
	public function testANameThatIsAnAccountsSignsItInWithTheNewPassword($name, $loginName, $email, array $settings, $signInWith)
	{
		$this->renameRemoteAccount($name, $email);
		$id = $this->addLocalAccount(array('user_loginname' => $loginName, 'user_email' => $email));

		self::assertSame('accepted', $this->signInAs($name, 'otherdb', $settings, $signInWith));
		self::assertNotSame(md5(self::LOCAL_PASSWORD), $this->storedPassword($id));
	}

	public function testAShortenedNameStillSignsInWithThePasswordTheAccountAlreadyHas()
	{
		$name = str_pad(self::LOGIN, 40, 'x');
		$this->renameRemoteAccount($name);
		$this->addLocalAccount(array('user_loginname' => substr($name, 0, 30), 'user_password' => md5(self::PASSWORD)));

		self::assertSame('accepted', $this->signInAs($name, 'otherdb', array()));
	}

	/**
	 * A site that salts its passwords stored this one under the name as typed, which was the address in other capitals than the account has it.
	 */
	public function testAnAddressInOtherCapitalsStillSignsInWithTheSaltedPasswordStoredUnderIt()
	{
		$typed = 'P7AA@example.com';
		$this->renameRemoteAccount($typed);
		$salted = e107::getUserSession()->HashPassword(self::PASSWORD, $typed, PASSWORD_E107_SALT);
		$this->addLocalAccount(array('user_email' => 'p7aa@example.com', 'user_password' => $salted));

		self::assertSame('accepted', $this->signInAs($typed, 'otherdb', array()));
	}

	/**
	 * With an extended field to copy, the account is read through a different query.
	 */
	public function testTheCheckHoldsWhenAnExtendedFieldIsCopied()
	{
		self::assertNotFalse(e107::getDb()->gen("ALTER TABLE `".MPREFIX."user_extended` ADD `user_p7aaraw` varchar(20) NOT NULL default ''"));
		$this->renameRemoteAccount('p7aa=member');
		$id = $this->addLocalAccount();

		$result = $this->signInAs('p7aa=member', 'otherdb', array('otherdb_xf_x_p7aaraw' => 'user_name'));
		e107::getDb()->gen("ALTER TABLE `".MPREFIX."user_extended` DROP `user_p7aaraw`");

		self::assertSame('-1', $result);
		self::assertSame(md5(self::LOCAL_PASSWORD), $this->storedPassword($id));
	}

	/**
	 * The child process of a sign-in here is the main administrator, who may post HTML, so nothing but the copying itself can take it out.
	 *
	 * @return array<string, string[]> the other database's text, and what is stored for it here
	 */
	public function copiedText()
	{
		return array(
			'plain'                          => array('Ann Example', 'Ann Example'),
			'an accent'                      => array("Zo\xC3\xAB Example", "Zo\xC3\xAB Example"),
			'an ampersand'                   => array('Ann & Bob', 'Ann &amp; Bob'),
			'quotes'                         => array('Ann "O\'Neil"', 'Ann &quot;O&#039;Neil&quot;'),
			'tags'                           => array('<b title="x">Ann</b> Example', '&lt;b title=&quot;x&quot;&gt;Ann&lt;/b&gt; Example'),
			'less than'                      => array('Ann &lt;3', 'Ann &lt;3'),
			'converted by another e107 site' => array('Ann &amp; &quot;O&#039;Neil&quot;', 'Ann &amp; &quot;O&#039;Neil&quot;'),
		);
	}

	/**
	 * @dataProvider copiedText
	 * @param string $theirs
	 * @param string $stored
	 */
	public function testCopiedTextIsStoredAsAFormWouldStoreIt($theirs, $stored)
	{
		$this->setRemote('user_login', $theirs);
		$id = $this->addLocalAccount();

		self::assertSame('accepted', $this->signInAs(self::LOGIN, 'otherdb', array('otherdb_xf_user_login' => 'user_login')));
		self::assertSame($stored, $this->stored('user_login', $id));
	}

	public function testCopiedTextIsConvertedForANewAccountToo()
	{
		$this->setRemote('user_login', '<b title="x">Ann</b> "Example"');

		self::assertSame('accepted', $this->signInAs(self::LOGIN, 'otherdb', array('otherdb_xf_user_login' => 'user_login')));

		$id = e107::getDb()->createQueryBuilder()->select('user_id')->from('user')->where('user_loginname', self::LOGIN)->fetchOne();
		self::assertSame('&lt;b title=&quot;x&quot;&gt;Ann&lt;/b&gt; &quot;Example&quot;', $this->stored('user_login', $id));
	}

	public function testADisplayNameIsCopied()
	{
		$this->setRemote('user_name', 'Ann Example');
		$id = $this->addLocalAccount();

		self::assertSame('accepted', $this->signInAs(self::LOGIN, 'otherdb', array('otherdb_xf_user_name' => 'user_name')));
		self::assertSame('Ann Example', $this->stored('user_name', $id));
	}

	public function testADisplayNameWithTagsIsNotCopied()
	{
		$this->setRemote('user_name', '<b title="x">Ann</b>');
		$id = $this->addLocalAccount();

		self::assertSame('accepted', $this->signInAs(self::LOGIN, 'otherdb', array('otherdb_xf_user_name' => 'user_name')));
		self::assertSame(self::LOGIN, $this->stored('user_name', $id));
	}

	/**
	 * @return array<string, array{bool, bool}> whether the account is already here, and whether it has an extended record
	 */
	public function accountsToCopyAnExtendedFieldTo()
	{
		return array(
			'a new account'                 => array(false, false),
			'one with no extended record'   => array(true, false),
			'one with an extended record'   => array(true, true),
		);
	}

	/**
	 * @dataProvider accountsToCopyAnExtendedFieldTo
	 * @param bool $isHere
	 * @param bool $hasRecord
	 */
	public function testTextCopiedIntoAnExtendedFieldIsStoredAsAFormWouldStoreIt($isHere, $hasRecord)
	{
		$stored = $this->copiedToAnExtendedField(EUF_TEXT, '<b title="x">Ann</b> "Example"', $isHere, $hasRecord);

		self::assertSame('&lt;b title=&quot;x&quot;&gt;Ann&lt;/b&gt; &quot;Example&quot;', $stored);
	}

	/**
	 * @return array<string, array{string, array}> what the other database has, and the list e107 should read back
	 */
	public function listsToCopy()
	{
		return array(
			'without tags'              => array('["A & B","C"]', array('A & B', 'C')),
			'with text like a tag'      => array('["a<b","c"]', array('a&lt;b', 'c')),
			'with tags spelt in codes'  => array('["\\u003ci\\u003ea\\u003c/i\\u003e"]', array('&lt;i&gt;a&lt;/i&gt;')),
			'with tags in a name'       => array('{"<i>a</i>":"b"}', array('&lt;i&gt;a&lt;/i&gt;' => 'b')),
			'with tags in a lost value' => array('{"a":"<i>b</i>","a":"c"}', array('a' => 'c')),
			'as e107 stores one'        => array("array (\n  0 => '<i>a</i>',\n)", array('&lt;i&gt;a&lt;/i&gt;')),
		);
	}

	/**
	 * @dataProvider listsToCopy
	 * @param string $theirs
	 * @param array $list
	 */
	public function testAListCopiedIntoAnExtendedFieldStaysOneWithItsTagsAsText($theirs, array $list)
	{
		$stored = $this->copiedToAnExtendedField(EUF_CHECKBOX, $theirs);

		self::assertSame($list, e107::unserialize($stored));
		self::assertSame(strip_tags($stored), $stored);
	}

	/**
	 * @param int $type an EUF_ type
	 * @param string $theirs what the other database has for it
	 * @param bool $isHere whether the account is already here
	 * @param bool $hasRecord whether it has an extended record
	 * @return string what is stored after a sign-in
	 */
	private function copiedToAnExtendedField($type, $theirs, $isHere = false, $hasRecord = false)
	{
		e107::getUserExt()->user_extended_add('p7aafield', 'Probe', $type, '', '', '', 0, e_UC_PUBLIC, e_UC_PUBLIC, e_UC_MEMBER);
		$this->setRemote('user_login', $theirs);
		$id = $isHere ? $this->addLocalAccount() : 0;
		if($hasRecord)
		{
			e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array('user_extended_id' => $id, 'user_p7aafield' => $theirs))->execute();
		}

		$result = $this->signInAs(self::LOGIN, 'otherdb', array('otherdb_xf_x_p7aafield' => 'user_login'));
		$id = $isHere ? $id : (int) e107::getDb()->createQueryBuilder()->select('user_id')->from('user')->where('user_loginname', self::LOGIN)->fetchOne();
		$stored = e107::getDb()->createQueryBuilder()->select('user_p7aafield')->from('user_extended')->where('user_extended_id', $id)->fetchOne();
		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $id)->execute();
		self::assertSame('accepted', $result);

		return $stored;
	}

	/**
	 * @param string $column
	 * @param string $value the other database's value for {@see alt_auth_loginTest::LOGIN}
	 */
	private function setRemote($column, $value)
	{
		$sql = e107::getDb();
		self::assertNotFalse($sql->gen("UPDATE `".self::PREFIX."user` SET `".$column."` = '".$sql->escape($value)."'"));
	}

	/**
	 * @param string $name
	 * @param string $email
	 */
	private function renameRemoteAccount($name, $email = 'p7aa-elsewhere@example.com')
	{
		$sql = e107::getDb();
		self::assertNotFalse($sql->gen("UPDATE `".self::PREFIX."user` SET `user_loginname` = '".$sql->escape($name)."', `user_email` = '".$sql->escape($email)."'"));
	}

	/**
	 * @param int $id
	 * @return string
	 */
	private function storedPassword($id)
	{
		return $this->stored('user_password', $id);
	}

	/**
	 * @param string $column
	 * @param int $id
	 * @return string
	 */
	private function stored($column, $id)
	{
		return e107::getDb()->createQueryBuilder()->select($column)->from('user')->where('user_id', $id)->fetchOne();
	}

	/**
	 * @param array $fields columns that differ from {@see alt_auth_loginTest::LOGIN}'s usual account
	 * @return int user_id
	 */
	private function addLocalAccount(array $fields = array())
	{
		$id = e107::getDb()->createQueryBuilder()->insert('user')->insertGetId($fields + array(
			'user_name'      => self::LOGIN,
			'user_loginname' => self::LOGIN,
			'user_email'     => self::LOGIN.'@example.com',
			'user_password'  => md5(self::LOCAL_PASSWORD),
			'user_join'      => time(),
			'user_ban'       => 0,
			'user_class'     => '',
		));
		self::assertNotEmpty($id);

		return (int) $id;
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
		self::assertSame('accepted', $this->signInAs(self::LOGIN, $method, $settings, 2, $classes));

		return $classes;
	}

	/**
	 * @param string $name as typed, with {@see alt_auth_loginTest::PASSWORD}
	 * @param string $method
	 * @param string[] $settings setting value by setting name
	 * @param int $signInWith allowEmailLogin: 0 for the login name, 1 for the email address, 2 for either
	 * @param string|null $classes set to the user_class stored afterwards, as var_export() prints it
	 * @return string 'accepted', or the refusal as var_export() prints it
	 */
	private function signInAs($name, $method, array $settings, $signInWith = 2, &$classes = null)
	{
		$this->saveSettings($method, $settings);

		$php = <<<'PHP'
e107::getConfig()->set('initial_user_classes', '%s')->set('allowEmailLogin', %d);
require_once(e_HANDLER.'login.php');
require_once(e_PLUGIN.'alt_auth/alt_auth_login_class.php');
$username = %s;
$password = '%s';
$login = new alt_login('%s', $username, $password);
$stored = e107::getDb()->createQueryBuilder()->select('user_class')->from('user')->where('user_loginname', $username)->fetchOne();
echo "\n@@RESULT=", ($login->loginResult === LOGIN_CONTINUE ? 'accepted' : var_export($login->loginResult, true)), "@@CLASSES=", var_export($stored, true), "@@\n";
PHP;

		list($output, $status) = $this->runInBootedCli(sprintf($php, self::INITIAL_CLASSES, $signInWith, var_export($name, true), self::PASSWORD, $method));
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the sign-in never returned:\n".$printed);
		self::assertSame(1, preg_match('/@@RESULT=(.*)@@CLASSES=(.*)@@/', $printed, $match), "the child reported nothing:\n".$printed);
		$classes = $match[2];

		return $match[1];
	}

	private function forget()
	{
		e107::getUserExt()->user_extended_remove('p7aafield', 'p7aafield');
		e107::getDb()->gen('DROP TABLE IF EXISTS `'.self::PREFIX.'user`');
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_name', self::LOGIN)->orWhere('user_loginname', self::LOGIN)->execute();
	}
}
