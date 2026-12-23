<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

require_once(__DIR__.'/import_source_tables.php');

/**
 * Whether an imported member's address is hidden, for source sites that store whether it may be shown.
 */
class importHiddenAddressTest extends \Codeception\Test\Unit
{
	use import_source_tables;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/import_user_class.php');
		require_once(e_PLUGIN.'import/providers/phpbb3_import_class.php');
		require_once(e_PLUGIN.'import/providers/xoops_import_class.php');
		require_once(e_PLUGIN.'import/providers/PHPNuke_import_class.php');
	}

	protected function _after()
	{
		$this->dropSource();
	}

	/** @return array[] phpBB's settings, user_hideemail of a member who allows the address, and the role of all members: 6 lets them mail each other, 7 doesn't */
	public function settingsOfPhpbb()
	{
		return array(
			'as installed'                       => array(array('board_email_form' => 0, 'board_hide_emails' => 1, 'email_enable' => 1), 1),
			'addresses are shown'                => array(array('board_email_form' => 0, 'board_hide_emails' => 0, 'email_enable' => 1), 0),
			'members may not mail each other'    => array(array('board_email_form' => 0, 'board_hide_emails' => 0, 'email_enable' => 1), 1, 7),
			'a form stands in for the address'   => array(array('board_email_form' => 1, 'board_hide_emails' => 0, 'email_enable' => 1), 1),
			'the form is chosen but mail is off' => array(array('board_email_form' => 1, 'board_hide_emails' => 0, 'email_enable' => 0), 0),
			'a setting is missing'               => array(array('board_email_form' => 0, 'email_enable' => 1), 1),
		);
	}

	/**
	 * @dataProvider settingsOfPhpbb
	 * @param int[] $settings
	 * @param int $hidden
	 * @param int $role
	 */
	public function testAnAddressIsShownOnlyWhenPhpbbShowedIt(array $settings, $hidden, $role = 6)
	{
		$this->haveSource('acl_options', 'auth_option_id auth_option', array(array(3, 'u_sendemail'), array(4, 'u_viewprofile')));
		$this->haveSource('acl_roles_data', 'role_id auth_option_id auth_setting', array(array(6, 3, 1), array(6, 4, 1), array(7, 4, 1)));
		$this->haveSource('groups', 'group_id group_type group_name', array(array(2, 3, 'REGISTERED')));
		$this->haveSource('acl_groups', 'group_id forum_id auth_option_id auth_role_id auth_setting', array(array(2, 0, 0, $role, 0)));
		$this->haveSource('config', 'config_name config_value', array_map(null, array_keys($settings), array_values($settings)));
		$this->haveSource('users', 'user_id user_allow_viewemail username user_password user_email user_sig user_avatar user_regdate user_lastvisit user_lastpost_time user_ip user_type group_id user_passchg user_posts user_timezone user_lang user_from user_icq user_aim user_yim user_msnm user_website user_birthday user_occ user_interests',
			array(array(2, 1), array(3, 0)));

		self::assertSame(array($hidden, 1), $this->hiddenAddresses(new phpbb3_import()));
	}

	public function testAnAddressIsShownOnlyWhenTheMemberOfXoopsAllowedIt()
	{
		$this->haveSource('groups_users_link', 'uid groupid');
		$this->haveSource('users', 'uid user_viewemail uname pass email user_regdate last_login user_sig user_avatar user_aim user_icq user_yim user_msnm url', array(array(1, 1), array(2, 0)));

		self::assertSame(array(0, 1), $this->hiddenAddresses(new xoops_import()));
	}

	public function testAnAddressIsShownOnlyWhenTheMemberOfPhpNukeAllowedIt()
	{
		$this->haveSource('users', 'user_id user_viewemail user_active name username user_password user_regdate user_email user_avatar user_sig user_posts user_lastvisit user_timezone user_lang user_from user_icq user_aim user_yim user_msnm user_website last_ip', array(array(1, 1, 1), array(2, 0, 1)));

		self::assertSame(array(0, 1), $this->hiddenAddresses(new PHPNuke_import()));
	}

	/**
	 * @param base_import_class $provider
	 * @return int[] user_hideemail of each member the import would save
	 */
	private function hiddenAddresses($provider)
	{
		return array_map('intval', array_column($this->import($provider, 'users', new user_import()), 'user_hideemail'));
	}
}
