<?php

/**
 * The Import plugin offers its list when the address names a source it does not have.
 *
 * @see e107_plugins/import/admin_import.php import_main_ui::importPage()
 */
class ImportUnknownTypeCest
{
	const PAGE = '/e107_plugins/import/admin_import.php?mode=main&action=import&type';

	const MARKUP = "TYPE'><b>x</b>";

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('import');
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('import');
	}

	public function anUnknownSourceIsNotPrintedAndLeadsToTheList(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'='.rawurlencode(self::MARKUP));

		$I->dontSeeInSource("TYPE'><b>");
		$I->seeInSource("id='core-import-form'");
	}

	public function anUnknownSourceIsNotPrintedWhenAnImportIsStarted(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'=rss');
		$token = $I->grabValueFrom('input[name="e-token"]');

		$I->sendPostRequest(self::PAGE.'='.rawurlencode(self::MARKUP), array('e-token' => $token, 'runConversion' => 1, 'import_source' => 'db'));

		$I->dontSeeInSource("TYPE'><b>");
		$I->seeInSource("id='core-import-form'");
	}

	public function aSourceSentAsAListLeadsToTheList(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'%5B%5D=rss');

		$I->seeInSource("id='core-import-form'");
	}

	public function aKnownSourceStillShowsItsForm(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'=rss');

		$I->seeInSource('action=import&type=rss');
		$I->dontSeeInSource("id='core-import-form'");
	}
}
