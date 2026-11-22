<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The banner list's Client and Login columns and the client statistics page print a stored name as text, and a stored name already encoded prints as it was.
 *
 * @see e107_plugins/banner/admin_banner.php  banner_form_ui::banner_clientname() and banner_clientlogin()
 * @see e107_plugins/banner/banner.php  the client statistics page a client sees after signing in
 */
class BannerClientColumnCest
{
	const ROUTE_LIST = '/e107_plugins/banner/admin_banner.php?mode=main&action=list';

	const ROUTE_STATISTICS = '/e107_plugins/banner/banner.php';

	const PROBE_FILE = 'e107_tests_banner_theme_probe.php';

	/** Where banner.php looks first for the theme's own templates, which core's template leaves the statistics to. */
	const THEME_TEMPLATES = 'templates/banner';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('banner');
	}

	/** @var string|null the theme templates folder a test wrote, relative to the app root */
	private $themeTemplates;

	public function _after(AcceptanceTester $I)
	{
		if($this->themeTemplates !== null)
		{
			$I->removeAppPath($this->themeTemplates);
		}
		$I->dropPluginInstall('banner');
		$I->dropPluginProbe();
	}

	public function theClientColumnsPrintAStoredNameAsText(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bn <b>client</b>', 'p7bn <i>login</i>');

		$source = $this->listWithClientColumns($I);
		$outsideFilters = preg_replace('#<select\b.*?</select>#is', '', $source);

		$I->assertStringNotContainsString('<b>client</b>', $outsideFilters);
		$I->assertStringNotContainsString('<i>login</i>', $outsideFilters);
		$I->assertStringContainsString('p7bn &lt;b&gt;client&lt;/b&gt;', $outsideFilters);
		$I->assertStringContainsString('p7bn &lt;i&gt;login&lt;/i&gt;', $outsideFilters);
	}

	public function theClientColumnsPrintAnEncodedNameAsItWasStored(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bn Smith &amp; Sons', 'p7bn_login');

		$outsideFilters = preg_replace('#<select\b.*?</select>#is', '', $this->listWithClientColumns($I));

		$I->assertStringContainsString('p7bn Smith &amp; Sons', $outsideFilters);
		$I->assertStringNotContainsString('p7bn Smith &amp;amp; Sons', $outsideFilters);
		$I->assertStringContainsString('p7bn_login', $outsideFilters);
	}

	public function theClientStatisticsPagePrintsAStoredNameAsText(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bn <b>client</b>', 'p7bn_markup', 'p7bn_pass');

		$source = $this->statisticsFor($I, 'p7bn_markup', 'p7bn_pass');

		$I->assertStringContainsString("<td class='p7bn-client'>p7bn &lt;b&gt;client&lt;/b&gt;</td>", $source);
		$I->assertStringNotContainsString('<b>client</b>', $source);
	}

	public function theClientStatisticsPagePrintsAnEncodedNameAsItWasStored(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bn Smith &amp; Sons', 'p7bn_encoded', 'p7bn_pass');

		$source = $this->statisticsFor($I, 'p7bn_encoded', 'p7bn_pass');

		$I->assertStringContainsString("<td class='p7bn-client'>p7bn Smith &amp; Sons</td>", $source);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name banner_clientname as stored
	 * @param string $login banner_clientlogin as stored
	 * @param string $password banner_clientpassword as stored
	 * @return void
	 */
	private function haveBanner(AcceptanceTester $I, $name, $login, $password = '')
	{
		$I->haveInDatabase('e107_banner', array(
			'banner_clientname'     => $name,
			'banner_clientlogin'    => $login,
			'banner_clientpassword' => $password,
			'banner_image'          => 'e107_tests_banner.png',
			'banner_clickurl'       => 'https://e107help.test/',
			'banner_impurchased'    => 0,
			'banner_startdate'      => 0,
			'banner_enddate'        => 0,
			'banner_active'         => 0,
			'banner_clicks'         => 0,
			'banner_impressions'    => 0,
			'banner_ip'             => '',
			'banner_tooltip'        => '',
			'banner_description'    => '',
			'banner_campaign'       => 'p7bnclient',
			'banner_keywords'       => '',
		));
	}

	/**
	 * Sign in on the client statistics page as a banner client's browser does, posting its form from the page itself.
	 *
	 * @param AcceptanceTester $I
	 * @param string $login
	 * @param string $password
	 * @return string the statistics page's source
	 */
	private function statisticsFor(AcceptanceTester $I, $login, $password)
	{
		$this->themeTemplates = $this->themeTemplates($I);
		$I->writeAppFile($this->themeTemplates.'/banner_template.php', $this->themeTemplateSource());

		$I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
		$I->sendPostRequest(self::ROUTE_STATISTICS, array(
			'clientlogin'    => $login,
			'clientpassword' => $password,
			'clientsubmit'   => 1,
		));
		$I->deleteHeader('Sec-Fetch-Site');

		$I->seeResponseCodeIs(200);
		$I->dontSeeInSource('Fatal error');

		return $I->grabPageSource();
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the folder of the site theme's banner templates, relative to the app root
	 */
	private function themeTemplates(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, "<?php\n\$_E107['allow_guest'] = true;\nrequire_once(__DIR__.'/class2.php');\n{{E107_TEST_PROBE_GUARD}}\necho \"PROBE_OK\\n\".json_encode(e107::getPref('sitetheme'));\n");

		return 'e107_themes/'.$I->grabProbeJson().'/'.self::THEME_TEMPLATES;
	}

	/**
	 * @return string a theme's banner template, the shape of one that sets its layouts outright
	 */
	private function themeTemplateSource()
	{
		return <<<'PHP'
<?php
if (!defined('e107_INIT')) { exit; }
$BANNER_LOGIN_TABLE = "<form method='post' action='".e_SELF."'>{BANNER_LOGIN_TABLE_LOGIN} {BANNER_LOGIN_TABLE_PASSW} {BANNER_LOGIN_TABLE_SUBMIT}</form>";
$BANNER_TABLE_START = "<table class='p7bn-statistics'>";
$BANNER_TABLE = "<tr><td class='p7bn-client'>{BANNER_TABLE_CLIENTNAME}</td><td>{BANNER_TABLE_ACTIVE} {BANNER_TABLE_STARTDATE} {BANNER_TABLE_ENDDATE}</td></tr>";
$BANNER_TABLE_END = "</table>";
PHP;
	}

	/**
	 * Turn the Client and Login columns on for a fresh main administrator, as the list's column menu does, and load the list.
	 *
	 * @param AcceptanceTester $I
	 * @return string the list page's source
	 */
	private function listWithClientColumns(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7bnclient', '0');

		$I->sendPostRequest(self::ROUTE_LIST, array(
			'etrigger_ecolumns' => 'Save',
			'e-columns'         => array('banner_campaign', 'banner_clientname', 'banner_clientlogin', 'banner_image', 'options'),
			'e-token'           => $I->grabFreshAdminToken(self::ROUTE_LIST),
		));

		$I->amOnPage(self::ROUTE_LIST);

		return $I->grabPageSource();
	}
}
