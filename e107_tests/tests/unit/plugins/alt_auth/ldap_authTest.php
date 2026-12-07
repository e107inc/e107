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

		$rows = array();
		foreach($settings as $name => $value)
		{
			$rows[] = array('auth_type' => 'ldap', 'auth_parmname' => $name, 'auth_parmval' => base64_encode(base64_encode($value)));
		}

		self::assertNotFalse(e107::getDb()->createQueryBuilder()->insert('alt_auth')->values($rows)->execute());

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
}
