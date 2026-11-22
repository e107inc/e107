<?php

/**
 * The Media Manager's upload tab keeps the stored upload size limit inside its attribute.
 */
class MediaUploadLimitAttributeCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theUploadLimitStaysInsideItsAttribute(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('upload_maxfilesize', '2M" data-limitq5="1');

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/image.php?mode=main&action=import');

		$I->dontSeeElement('#uploader[data-limitq5]');
		$I->seeElement('#uploader[data-max-size=\'2mb" data-limitq5="1\']');
	}
}
