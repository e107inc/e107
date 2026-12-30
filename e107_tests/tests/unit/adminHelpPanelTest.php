<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The help panel of an admin page describes the screen that is open.
 */
class adminHelpPanelTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const LIST_HELP = array(
		'banlist'    => 'This page shows a list of all IP addresses, hostnames and email addresses which are banned.',
		'admin_log'  => 'This page displays administrator activity.',
		'users'      => 'This page shows a list of your registered members.',
		'newspost'   => 'List of all news items.',
		'userclass2' => 'You can select classes for editing',
	);

	/**
	 * @dataProvider screens
	 * @param string $page
	 * @param string $mode
	 * @param string $action
	 * @param string $help
	 */
	public function testAScreenWithATextOfItsOwnShowsIt($page, $mode, $action, $help)
	{
		$html = $this->open($page.'.php', 'mode='.$mode.'&action='.$action.($action === 'edit' ? '&id=1' : ''));

		self::assertStringContainsString($help, $html);
		self::assertStringNotContainsString(self::LIST_HELP[$page], $html, 'the panel describes the list instead of the open screen');
	}

	/**
	 * @return string[][]
	 */
	public static function screens()
	{
		return array(
			'ban, add'              => array('banlist', 'main', 'create', 'You can ban users from your site at this screen.'),
			'ban, edit'             => array('banlist', 'main', 'edit', 'You can ban users from your site at this screen.'),
			'ban, transfer'         => array('banlist', 'main', 'transfer', 'This page allows you to transfer banlist data'),
			'ban, times'            => array('banlist', 'main', 'times', 'This page sets the default behaviour for various types of ban.'),
			'ban, options'          => array('banlist', 'main', 'options', '<b>Retrigger Ban Period</b>'),
			'whitelist'             => array('banlist', 'white', 'list', 'email addresses which are explicitly permitted'),
			'whitelist, add'        => array('banlist', 'white', 'create', "You can specify IP addresses which you know to be 'friendly' here"),
			'whitelist, edit'       => array('banlist', 'white', 'edit', "You can specify IP addresses which you know to be 'friendly' here"),
			'user audit log'        => array('admin_log', 'audit', 'list', 'This page displays that user activity which you have chosen to log.'),
			'rolling log'           => array('admin_log', 'rolling', 'list', 'The rolling log displays various abnormal events'),
			'logs, preferences'     => array('admin_log', 'main', 'prefs', 'This page configures various options for the system logs.'),
			'logs, maintenance'     => array('admin_log', 'main', 'maintenance', 'Here you can delete old events from the admin log and the user audit log.'),
			'users, quick add'      => array('users', 'main', 'add', 'This page allows you to create a user'),
			'users, options'        => array('users', 'main', 'prefs', 'Sets various options affecting all users.'),
			'news, create'          => array('newspost', 'main', 'create', '<b>Show title only</b>'),
			'news, edit'            => array('newspost', 'main', 'edit', '<b>Show title only</b>'),
			'news, preferences'     => array('newspost', 'main', 'settings', 'Set various news-related options'),
			'news categories'       => array('newspost', 'cat', 'list', 'You can separate your news items into different categories'),
			'news category, create' => array('newspost', 'cat', 'create', 'You can separate your news items into different categories'),
			'news category, edit'   => array('newspost', 'cat', 'edit', 'You can separate your news items into different categories'),
			'user class, create'    => array('userclass2', 'main', 'create', 'You can create classes, or edit existing classes from this page.'),
		);
	}

	/**
	 * @dataProvider lists
	 * @param string $page
	 */
	public function testAPageOpenedWithoutAQueryDescribesItsList($page)
	{
		self::assertStringContainsString(self::LIST_HELP[$page], $this->open($page.'.php', ''));
	}

	/**
	 * @return string[][]
	 */
	public static function lists()
	{
		return array_map(function ($page) { return array($page); }, array_keys(self::LIST_HELP));
	}

	/**
	 * An administrator who may not open the list lands on the first screen they may open.
	 *
	 * @dataProvider firstScreens
	 * @param string $page
	 * @param string $perms
	 * @param string $help
	 */
	public function testAPageOpenedWithoutAQueryDescribesTheScreenTheAdministratorLandsOn($page, $perms, $help)
	{
		$html = $this->open($page.'.php', '', $perms);

		self::assertStringContainsString($help, $html);
		self::assertStringNotContainsString(self::LIST_HELP[$page], $html, 'the panel describes a list this administrator may not open');
	}

	/**
	 * @return string[][]
	 */
	public static function firstScreens()
	{
		return array(
			'quick add only'       => array('users', 'U1.', 'This page allows you to create a user'),
			'user options only'    => array('users', 'U2.', 'Sets various options affecting all users.'),
			'news categories only' => array('newspost', 'H3.', 'You can separate your news items into different categories'),
		);
	}

	/**
	 * @param string $script file name under e107_admin/, which is what the panel finds its help file by
	 * @param string $query
	 * @param string $perms
	 * @return string the page
	 */
	private function open($script, $query, $perms = '0')
	{
		return $this->openAdminPage('e107_admin/'.$script, $query, $perms, '', array(
			'e_PAGE'        => $script,
			'e_SELF'        => 'https://example.test'.e_ADMIN_ABS.$script,
			'e_TOKEN'       => 'token',
			'ADMINPWCHANGE' => 0,
		));
	}
}
