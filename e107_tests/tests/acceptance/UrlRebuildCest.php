<?php

/**
 * Regression test for discussion #5793: rebuilding SEF URLs for a core module
 * (Custom Pages) from Admin > Site URLs must not fail with "Invalid Generator
 * identifier" / "Missing Generator data".
 *
 * The identifier allowlist added by the SQL-injection hardening was built only
 * from e107::getUrlConfig('generate'), which reads plugin e_url.php $generate
 * properties. Only the download plugin defines one, so every core module's
 * generator identifiers (page, news, ...) were rejected and the Rebuild button
 * errored out.
 */
class UrlRebuildCest
{
	const SENTINEL = 'sentinel-unchanged-5793';

	const ROUTE = '/e107_admin/eurl.php?mode=main&action=config';

	const DELEGATE = 'urgcdelegate';

	const TITLE = 'Url Rebuild Generators Page';

	const SEF = 'urgc-address-before';

	public function rebuildRegeneratesCustomPageSef(AcceptanceTester $I)
	{
		$I->wantTo('Rebuild SEF URLs for Custom Pages without a generator-config error');

		$I->loginAsAdmin();
		$pageId = $I->haveInDatabase('e107_page', array(
			'page_title' => 'My Test Custom Page',
			'page_sef'   => self::SENTINEL,
			'page_text'  => 'regression seed for #5793',
		));

		$I->amOnPage('/e107_admin/eurl.php?mode=main&action=config');
		$I->seeElement("button[name='rebuild[page]']");
		$I->click("button[name='rebuild[page]']");

		$I->dontSee('Invalid Generator identifier');
		$I->dontSee('Missing Generator data');

		// The Rebuild must actually run: page_sef is regenerated from page_title,
		// so the seeded sentinel is gone.
		$I->dontSeeInDatabase('e107_page', array(
			'page_id'  => $pageId,
			'page_sef' => self::SENTINEL,
		));
	}

	public function aPluginsButtonRebuildsTheTablesItsConfigLists(AcceptanceTester $I)
	{
		$I->wantTo('rebuild the friendly addresses of download categories');

		$I->havePluginInstalled('download');
		$categoryId = $I->haveInDatabase('e107_download_category', array(
			'download_category_name'        => 'Url Rebuild Generators Category',
			'download_category_description' => '',
			'download_category_sef'         => self::SEF,
		));
		$I->loginAsDelegatedAdmin(self::DELEGATE, 'K.');

		$I->amOnPage(self::ROUTE);
		$I->click("button[name='generate[download]']");

		$I->seeInDatabase('e107_download_category', array('download_category_id' => $categoryId, 'download_category_sef' => 'url-rebuild-generators-category'));
	}

	public function namedColumnsInAnotherOrderAreRefused(AcceptanceTester $I)
	{
		$I->wantTo('keep page titles as they are when the title is named as the column to write');

		$pageId = $this->haveAPage($I);
		$I->loginAsDelegatedAdmin(self::DELEGATE, 'K.');

		$this->rebuild($I, 'page', 'page_id::page_sef::page_title');

		$I->seeInDatabase('e107_page', array('page_id' => $pageId, 'page_title' => self::TITLE, 'page_sef' => self::SEF));
	}

	public function aTableNoGeneratorNamesIsRefused(AcceptanceTester $I)
	{
		$I->wantTo('keep a table that has no friendly addresses as it is');

		$I->loginAsDelegatedAdmin(self::DELEGATE, 'K.');
		$delegate = array('user_loginname' => self::DELEGATE);
		$before = $I->grabFromDatabase('e107_user', 'user_customtitle', $delegate);

		$this->rebuild($I, 'user', 'user_id::user_loginname::user_customtitle');

		$I->assertSame($before, $I->grabFromDatabase('e107_user', 'user_customtitle', $delegate));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int page_id
	 */
	private function haveAPage(AcceptanceTester $I)
	{
		return $I->haveInDatabase('e107_page', array(
			'page_title' => self::TITLE,
			'page_sef'   => self::SEF,
			'page_text'  => 'A page to rebuild the address of.',
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $table
	 * @param string $columns what the Rebuild button posts: primary, input and output
	 * @return void
	 */
	private function rebuild(AcceptanceTester $I, $table, $columns)
	{
		$I->sendPostRequest(self::ROUTE, array(
			'e-token' => $I->grabFreshAdminToken(self::ROUTE),
			'rebuild' => array($table => $columns),
		));
	}
}
