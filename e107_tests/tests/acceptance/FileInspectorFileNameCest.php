<?php

/**
 * What File Inspector's tree shows of the names of the files it finds.
 */
class FileInspectorFileNameCest
{
	const INSPECTOR = '/e107_admin/fileinspector.php';
	const FOLDER = "e107_media/fi'names";
	const FILE = "one<b id=fi4name>&lt;'\"two.txt";

	public function markupInAFileNameIsShownAsText(AcceptanceTester $I)
	{
		$I->writeAppFile(self::FOLDER.'/'.self::FILE, 'text');
		$I->writeAppFile(self::FOLDER.'/error_log', 'text');

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->sendPostRequest(self::INSPECTOR.'?mode=main&action=begin', array(
			'core'    => 'none',
			'type'    => 'tree',
			'missing' => '0',
			'noncore' => '1',
			'oldcore' => '0',
			'e-token' => $I->grabFreshAdminToken(self::INSPECTOR.'?mode=main&action=setup'),
		));

		$I->seeInSource('one&lt;b id=fi4name&gt;&amp;lt;&#039;&quot;two.txt</span>');
		$I->seeInSource("ec('e107_media/fi%27names')\">fi&#039;names</span>");
		$I->seeInSource("<img id='e_e107_media/fi%27names/one%3Cb%20id%3Dfi4name%3E%26lt%3B%27%22two.txt'");
		$I->seeInSource('data-modal-caption="e107_media/fi&#039;names/error_log"');
		$I->dontSeeInSource('<b id=fi4name');
		$I->dontSeeInSource("fi'names");
	}
}
