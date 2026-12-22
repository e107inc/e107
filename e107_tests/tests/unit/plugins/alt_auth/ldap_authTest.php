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
 */
class ldap_authTest extends \Test\Unit
{
	use \Test\AltAuthSettings;

	protected function _before()
	{
		e107::getPlugin()->install('alt_auth');
	}

	protected function _after()
	{
		e107::getPlugin()->uninstall('alt_auth', array('delete_tables' => 1));
	}

	/**
	 * The settings arrive as one name => value map, and the directory attribute names are kept in the lower case ldap_get_entries() reports them in.
	 */
	public function testConstructorReadsEachSettingByNameAndValue()
	{
		$settings = array(
			'ldap_server'            => 'ldap://ldap.e107help.test',
			'ldap_servertype'        => 'LDAP',
			'ldap_basedn'            => 'dc=e107help,dc=test',
			'ldap_ou'                => '',
			'ldap_user'              => '',
			'ldap_passwd'            => '',
			'ldap_version'           => '3',
			'ldap_xf_user_email'     => 'mail',
			'ldap_xf_user_login'     => 'displayName',
			'ldap_xf_user_name'      => '',
			'ldap_pm_user_hideemail' => 'bool1',
			'ldap_pm_user_join'      => 'none',
		);

		$this->saveSettings('ldap', $settings);

		require_once(e_PLUGIN.'alt_auth/alt_auth_login_class.php');
		require_once(e_PLUGIN.'alt_auth/ldap_auth.php');

		$login = new auth_login_ldap();

		$attributes = new \e107\Reflection\ReflectionProperty($login, 'copyAttribs');
		$copied = array('attributes' => $attributes->getValue($login), 'methods' => $login->copyMethods);
		ksort($copied['attributes']);
		ksort($copied['methods']);

		self::assertSame(array('user_email' => 'mail', 'user_login' => 'displayname'), $copied['attributes']);
		self::assertSame(array('user_hideemail' => 'bool1'), $copied['methods']);
	}

	/**
	 * @return array<string, string[]>
	 */
	public function serverTypes()
	{
		return array(
			'LDAP'             => array('LDAP'),
			'eDirectory'       => array('eDirectory'),
			'Active Directory' => array('ActiveDirectory'),
		);
	}

	/**
	 * @dataProvider serverTypes
	 * @param string $serverType
	 */
	public function testAMemberOfTheDirectorySignsInAndTheirDetailsAreCopied($serverType)
	{
		self::assertSame(array(-1, array('user_email' => 'ann@e107help.test')), $this->signIn($serverType, 'Ann Example'));
		self::assertSame(array(-1, array('user_email' => 'ann@e107help.test')), $this->signIn($serverType, 'ANN EXAMPLE'));
	}

	/**
	 * @return array<string, string[]>
	 */
	public function namesTheDirectoryAlsoMatches()
	{
		return array(
			'a star, in LDAP'         => array('LDAP', 'ann*'),
			'a star, in eDirectory'   => array('eDirectory', 'ann*'),
			'two spaces'              => array('LDAP', 'ann  example'),
			'an accent'               => array('LDAP', "ann \xC3\xA9xample"),
			'an accent, in eDirectory' => array('eDirectory', "ann \xC3\xA9xample"),
		);
	}

	/**
	 * @dataProvider namesTheDirectoryAlsoMatches
	 * @param string $serverType
	 * @param string $name
	 */
	public function testAMemberDoesNotSignInUnderANameThatIsNotTheirs($serverType, $name)
	{
		self::assertSame(array(1, array()), $this->signIn($serverType, $name));
	}

	/**
	 * @return array<string, array{string, string, string, int}> who may read names, the server type, the typed name and the AUTH_ result
	 */
	public function namesTheSearchAccountMayNotRead()
	{
		return array(
			'read by the member, the name'                => array('the member', 'LDAP', 'Ann Example', -1),
			'read by the member, the name, in eDirectory' => array('the member', 'eDirectory', 'ANN EXAMPLE', -1),
			'read by the member, an accent'               => array('the member', 'LDAP', "ann \xC3\xA9xample", 1),
			'read by nobody, the name'                    => array('nobody', 'LDAP', 'Ann Example', -1),
			'read by nobody, the name, in eDirectory'     => array('nobody', 'eDirectory', 'ANN EXAMPLE', -1),
			'read by nobody, a star'                      => array('nobody', 'LDAP', 'ann*', 1),
			'read by nobody, two spaces'                  => array('nobody', 'LDAP', 'ann  example', 1),
			'read by nobody, a space after it'            => array('nobody', 'eDirectory', 'ann example ', 1),
		);
	}

	/**
	 * @dataProvider namesTheSearchAccountMayNotRead
	 * @param string $readers
	 * @param string $serverType
	 * @param string $name
	 * @param int $expected
	 */
	public function testANameTheSearchAccountMayNotReadShutsNobodyOut($readers, $serverType, $name, $expected)
	{
		list($result) = $this->signIn($serverType, $name, $searched, $readers);

		self::assertSame($expected, $result);
	}

	/**
	 * @return array<string, string[]> the server type, and the filter it is searched with for the name below
	 */
	public function filters()
	{
		return array(
			'LDAP'             => array('LDAP', '(uid=a\\2a\\28b\\29\\5cc)'),
			'eDirectory'       => array('eDirectory', '(&(cn=a\\2a\\28b\\29\\5cc)(objectclass=person))'),
			'Active Directory' => array('ActiveDirectory', '(userprincipalname=a\\2a\\28b\\29\\5cc@e107help.test)'),
		);
	}

	/**
	 * @dataProvider filters
	 * @param string $serverType
	 * @param string $filter
	 */
	public function testTheTypedNameCannotChangeTheFilter($serverType, $filter)
	{
		$this->signIn($serverType, 'a*(b)\\c', $searched);

		self::assertSame(array($filter), $searched);
	}

	/**
	 * Signs in to {@see FAKE_LDAP_NAME}'s directory with the member's own password.
	 *
	 * @param string $serverType
	 * @param string $name
	 * @param string[]|null $searched set to the filters the directory was searched with
	 * @param string $readers who may read a member's name: 'everyone', 'the member' or 'nobody'
	 * @return array the AUTH_ result, then the details to copy
	 */
	private function signIn($serverType, $name, &$searched = null, $readers = 'everyone')
	{
		if(extension_loaded('ldap'))
		{
			self::markTestSkipped('The directory of this test takes the place of the LDAP extension.');
		}

		e107::getDb()->createQueryBuilder()->delete('alt_auth')->where('auth_type', 'ldap')->execute();
		$this->saveSettings('ldap', array(
			'ldap_server'        => 'ldap://ldap.e107help.test',
			'ldap_servertype'    => $serverType,
			'ldap_basedn'        => $serverType === 'ActiveDirectory' ? 'e107help.test' : 'dc=e107help,dc=test',
			'ldap_edirfilter'    => $serverType === 'eDirectory' ? '(objectclass=person)' : '',
			'ldap_xf_user_email' => 'mail',
		));

		$php = <<<'PHP'
require_once(%s);
$fakeLdapNameReaders = %s;
require_once(e_PLUGIN.'alt_auth/alt_auth_login_class.php');
require_once(e_PLUGIN.'alt_auth/ldap_auth.php');
$copied = array();
$login = new auth_login_ldap();
$result = $login->login(%s, FAKE_LDAP_PASSWORD, $copied);
echo "\n@@", json_encode(array($result, $copied, $fakeLdapFilters)), "@@\n";
PHP;

		list($output) = $this->runInBootedCli(sprintf($php, var_export(__DIR__.'/fixtures/FakeLdapDirectory.php', true), var_export($readers, true), var_export($name, true)));
		$printed = implode("\n", $output);
		self::assertSame(1, preg_match('/@@(.*)@@/', $printed, $match), "the child reported nothing:\n".$printed);

		list($result, $copied, $searched) = json_decode($match[1], true);

		return array($result, $copied);
	}
}
