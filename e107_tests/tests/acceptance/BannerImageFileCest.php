<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A banner prints an .html or .js file only from the banners folder, prints no .php file, and still shows an image.
 *
 * @see e107_plugins/banner/e_shortcode.php  banner_shortcodes::renderBanner()
 */
class BannerImageFileCest
{
	const PROBE_FILE = 'e107_tests_banner_probe.php';

	const HTML_BANNER = 'e107_images/banners/e107_tests_banner.html';

	const PHP_BANNER = 'e107_images/banners/e107_tests_banner.php';

	const IMAGE_BANNER = 'e107_images/banners/e107_tests_banner.png';

	/** A one-pixel PNG. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	const OUTSIDE_HTML = 'e107_tests_banner_outside.html';

	const HTML_MARKER = 'p7bn html banner';

	const PHP_MARKER = 'p7bn php source';

	const OUTSIDE_MARKER = 'p7bn outside file';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('banner');
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$I->writeAppFile(self::HTML_BANNER, '<div>'.self::HTML_MARKER."</div>\n");
		$I->writeAppFile(self::PHP_BANNER, "<?php\n/* ".self::PHP_MARKER." */\n");
		$I->writeAppFile(self::OUTSIDE_HTML, '<div>'.self::OUTSIDE_MARKER."</div>\n");
		$I->writeAppFile(self::IMAGE_BANNER, base64_decode(self::PNG));
	}

	public function _after(AcceptanceTester $I)
	{
		foreach(array(self::HTML_BANNER, self::PHP_BANNER, self::OUTSIDE_HTML, self::IMAGE_BANNER) as $file)
		{
			$I->deleteAppFile($file);
		}

		$I->dropPluginInstall('banner');
		$I->dropPluginProbe();
	}

	public function anHtmlBannerInTheBannersFolderIsPrinted(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bnhtml', 'e107_tests_banner.html');

		$I->assertStringContainsString('<div>'.self::HTML_MARKER.'</div>', $this->renderCampaign($I, 'p7bnhtml'));
	}

	public function anImageBannerIsStillShown(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bnimage', 'e107_tests_banner.png');

		$banner = $this->renderCampaign($I, 'p7bnimage');

		$I->assertStringContainsString('<img', $banner);
		$I->assertStringContainsString('e107_tests_banner.png', $banner);
	}

	public function aPhpBannerDoesNotPrintItsSource(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bnphp', 'e107_tests_banner.php');

		$I->assertStringNotContainsString(self::PHP_MARKER, $this->renderCampaign($I, 'p7bnphp'));
	}

	public function aBannerDoesNotPrintAFileOutsideTheBannersFolder(AcceptanceTester $I)
	{
		$this->haveBanner($I, 'p7bnoutside', '../../'.self::OUTSIDE_HTML);

		$I->assertStringNotContainsString(self::OUTSIDE_MARKER, $this->renderCampaign($I, 'p7bnoutside'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $campaign
	 * @param string $image banner_image as the admin form stores it
	 * @return void
	 */
	private function haveBanner(AcceptanceTester $I, $campaign, $image)
	{
		$I->haveInDatabase('e107_banner', array(
			'banner_clientname'  => 'p7bn client',
			'banner_image'       => $image,
			'banner_clickurl'    => 'https://e107help.test/',
			'banner_impurchased' => 0,
			'banner_startdate'   => 0,
			'banner_enddate'     => 0,
			'banner_active'      => 0,
			'banner_clicks'      => 0,
			'banner_impressions' => 0,
			'banner_ip'          => '',
			'banner_tooltip'     => '',
			'banner_description' => '',
			'banner_campaign'    => $campaign,
			'banner_keywords'    => '',
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $campaign
	 * @return string what {BANNER} prints for the campaign
	 */
	private function renderCampaign(AcceptanceTester $I, $campaign)
	{
		return $I->probe('campaign='.$campaign);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$campaign = preg_replace('/[^a-z0-9]/', '', (string) $_GET['campaign']);
require_once(e_PLUGIN.'banner/e_shortcode.php');
$banner = new banner_shortcodes;
echo "PROBE_OK\n".$banner->sc_banner($campaign)."\n";
PHP;
	}
}
