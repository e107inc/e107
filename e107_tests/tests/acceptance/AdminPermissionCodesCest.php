<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An administrator's permission codes are stored only as the permission list defines them, on each route that writes them.
 *
 * @see e107_handlers/user_handler.php  e_userperms::updatePerms(), which administrator.php saves through
 * @see e107_admin/users.php  users_admin_ui::beforeUpdate(), the user editor's permission table
 * @see e107_admin/users.php  users_admin_ui::AddSubmitTrigger(), the quick-add form's permission table
 */
class AdminPermissionCodesCest
{
	const ROUTE_ADMINISTRATORS = '/e107_admin/administrator.php';

	const ROUTE_EDIT = '/e107_admin/users.php?mode=main&action=edit&id=';

	const ROUTE_ADD = '/e107_admin/users.php?mode=main&action=add';

	const HOLDER = 'p7apcholder';

	const TARGET = 'p7apctarget';

	const CREATED = 'p7apccreated';

	/** Not a code: a defined code and the main administrator's, joined by the separator user_perms splits on. */
	const DOTTED = 'X.0';

	public function theAdministratorsPageStoresOnlyDefinedCodes(AcceptanceTester $I)
	{
		$targetId = $this->haveTargetAdministrator($I);
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.');

		$this->postAdministrator($I, $targetId, array('C', self::DOTTED, '0'));

		$I->assertSame('C.', $this->permsOf($I, $targetId), 'A code the permission list does not define was stored.');
	}

	public function theAdministratorsPageStillStoresRealCodes(AcceptanceTester $I)
	{
		$targetId = $this->haveTargetAdministrator($I);
		$plugin = $this->pluginCode($I);
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.');

		$this->postAdministrator($I, $targetId, array('C', '4', 'Z', $plugin));

		$I->assertSame('C.4.Z.'.$plugin.'.', $this->permsOf($I, $targetId), 'A real code was not stored.');
	}

	public function theAdministratorsPageOpensAnAdministratorByAddress(AcceptanceTester $I)
	{
		$targetId = $this->haveTargetAdministrator($I);
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.');

		$I->amOnPage(self::ROUTE_ADMINISTRATORS.'?edit.'.$targetId);

		$I->seeResponseCodeIs(200);
		$I->seeElement("input[name='a_id'][value='".$targetId."']");
	}

	public function theUserEditorStoresOnlyDefinedCodes(AcceptanceTester $I)
	{
		$targetId = $this->haveTargetAdministrator($I);
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.4.');

		$this->submitUsersForm($I, self::ROUTE_EDIT.$targetId, array('perms' => array('0', 'C', self::DOTTED)));

		$I->assertSame('C.', $this->permsOf($I, $targetId), 'A code the permission list does not define was stored.');
	}

	public function theUserEditorStillStoresRealCodes(AcceptanceTester $I)
	{
		$targetId = $this->haveTargetAdministrator($I);
		$plugin = $this->pluginCode($I);
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.4.');

		$this->submitUsersForm($I, self::ROUTE_EDIT.$targetId, array('perms' => array('C', '4', 'Z', $plugin)));

		$I->assertSame('C.4.Z.'.$plugin.'.', $this->permsOf($I, $targetId), 'A real code was not stored.');
	}

	public function theQuickAddFormStoresOnlyDefinedCodes(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin(self::HOLDER, '3.4.');

		$this->submitUsersForm($I, self::ROUTE_ADD, array(
			'username'  => self::CREATED,
			'loginname' => self::CREATED,
			'email'     => self::CREATED.'@example.com',
			'password'  => 'p7apc-Str0ng-Pass',
			'perms'     => array('0', 'C', self::DOTTED),
		));

		$createdId = (int) $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => self::CREATED));
		$I->assertSame('C.', $this->permsOf($I, $createdId), 'A code the permission list does not define was stored.');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int
	 */
	private function haveTargetAdministrator(AcceptanceTester $I)
	{
		return $I->haveMember(self::TARGET, self::TARGET, array('user_admin' => 1, 'user_perms' => 'C.'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the permission code of a plugin the site has installed
	 */
	private function pluginCode(AcceptanceTester $I)
	{
		return 'P'.(int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_installflag' => 1));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $targetId
	 * @param string[] $perms
	 * @return void
	 */
	private function postAdministrator(AcceptanceTester $I, $targetId, array $perms)
	{
		$I->sendPostRequest(self::ROUTE_ADMINISTRATORS, array(
			'update_admin' => '1',
			'a_id'         => $targetId,
			'ad_name'      => self::TARGET,
			'perms'        => $perms,
			'e-token'      => $I->grabFreshAdminToken(self::ROUTE_ADMINISTRATORS),
		));
	}

	/**
	 * Submit the form $route renders around its permission table, with $fields over the values the page fills in.
	 *
	 * @param AcceptanceTester $I
	 * @param string $route
	 * @param array $fields
	 * @return void
	 */
	private function submitUsersForm(AcceptanceTester $I, $route, array $fields)
	{
		$I->amOnPage($route);
		$I->submitForm(array('xpath' => "//form[.//input[@name='perms[]']]"), $fields, 'etrigger_submit');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $userId
	 * @return string
	 */
	private function permsOf(AcceptanceTester $I, $userId)
	{
		return (string) $I->grabFromDatabase('e107_user', 'user_perms', array('user_id' => $userId));
	}
}
