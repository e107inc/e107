<?php

/**
 * The download settings keep what an administrator saves to what their classes allow, and show it back in its field.
 */
class DownloadSettingsSaveCest
{
	const SETTINGS = '/e107_plugins/download/admin_download.php?mode=main&action=settings';

	/** @var array the settings the form posts, as the test posts them */
	private $settings = array(
		'download_php' => '0', 'download_view' => '10', 'download_sort' => 'DESC', 'download_order' => 'download_datestamp',
		'mirror_order' => '0', 'recent_download_days' => '7', 'agree_flag' => '0', 'agree_text' => 'Agree dlsetq3',
		'download_denied' => 'Denied dlsetq3', 'download_reportbroken' => '254', 'download_subsub' => '1', 'download_incinfo' => '0',
		'download_security_mode' => 'none', 'download_security_expression' => 'dlsetq3', 'download_security_link_expiry' => '3600',
	);

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->haveSitePrefUntilAfter('post_html', 254);
		$I->haveSitePrefUntilAfter('post_script', 255);
		$I->haveSitePrefUntilAfter('download_security_mode', null);

		foreach($this->settings as $name => $value)
		{
			$I->haveSitePrefUntilAfter($name, $value);
		}
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aDenialMessageKeepsOnlyWhatItsAuthorMayPost(AcceptanceTester $I)
	{
		$this->saveAsADownloadsAdministrator($I, array('download_denied' => '<b onmouseover="dlsetq3()">Denied dlsetq3</b>'));

		$I->resetAllCookies();
		$I->amOnPage('/e107_plugins/download/download.php?action=error&id=1');
		$I->see('Denied dlsetq3', 'b');
		$I->dontSeeElement('[onmouseover]');
	}

	public function anAgreementTextKeepsOnlyWhatItsAuthorMayPost(AcceptanceTester $I)
	{
		$this->saveAsADownloadsAdministrator($I, array('agree_text' => '<b onmouseover="dlsetq3()">Agree dlsetq3</b>'));

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::SETTINGS);
		$shown = $I->grabTextFrom('textarea[name=agree_text]');

		$I->assertStringContainsString('<b>Agree dlsetq3</b>', $shown);
		$I->assertStringNotContainsString('onmouseover', $shown);
	}

	public function theRecentDaysSettingStaysInItsField(AcceptanceTester $I)
	{
		$days = "7' data-dlsetq3='1";
		$I->haveSitePrefUntilAfter('recent_download_days', $days);

		$I->loginAsAdmin();
		$I->amOnPage(self::SETTINGS);

		$I->dontSeeElement('input[data-dlsetq3]');
		$I->seeInField('input[name=recent_download_days]', $days);
	}

	public function theDownloadsPagesLeaveTheCoreUploadSettingsAlone(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('upload_enabled', 0);
		$I->haveSitePrefUntilAfter('upload_class', 255);
		$I->haveSitePrefUntilAfter('upload_maxfilesize', '2M');

		$this->saveAsADownloadsAdministrator($I, array(
			'updateuploadoptions' => 1, 'upload_enabled' => 1, 'upload_class' => 0, 'upload_maxfilesize' => '9M',
		));

		$I->assertSame('0', $I->haveSitePref('upload_enabled', 0));
		$I->assertSame('255', $I->haveSitePref('upload_class', 255));
		$I->assertSame('2M', $I->haveSitePref('upload_maxfilesize', '2M'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param array $changes the settings to post differently
	 */
	private function saveAsADownloadsAdministrator(AcceptanceTester $I, array $changes)
	{
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'download'));
		$I->loginAsDelegatedAdmin('dlsetq3', 'P'.$plugin);

		$I->sendPostRequest(self::SETTINGS, array_merge($this->settings, $changes, array(
			'updatedownlaodoptions' => 1,
			'e-token'               => $I->grabFreshAdminToken(self::SETTINGS),
		)));
	}
}
