<?php

/**
 * What File Inspector shows of a PHP error log it finds in the site's folders.
 */
class FileInspectorErrorLogCest
{
	const INSPECTOR = '/e107_admin/fileinspector.php';
	const LOG = 'error_log';

	public function markupInTheErrorLogIsShownAsText(AcceptanceTester $I)
	{
		$I->writeAppFile(self::LOG, "[21-Dec-2026 00:00:00 UTC] refused 'https://example.org/<b id=\"r4log\">' &lt; \xB1 end-of-r4log\n");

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
		$link = 'viewerror='.md5(self::LOG);
		$I->seeInSource($link);

		$I->amOnPage(self::INSPECTOR.'?iframe=1&'.$link);

		$I->seeInSource('&lt;b id=&quot;r4log&quot;&gt;');
		$I->seeInSource('&amp;lt;');
		$I->seeInSource('end-of-r4log');
		$I->dontSeeElement('#r4log');
	}
}
