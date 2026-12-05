<?php

/**
 * Which themes the Theme Manager offers as the admin theme, what the admin area renders with when the stored admin theme, skin or dashboard style cannot be used, and which admin template files the admin theme overrides core's with.
 *
 * @see e_theme::hasAdminSide()
 * @see e_theme::getAdminCss()
 * @see themeHandler::getAdminStyle()
 * @see e107::coreTemplatePath()
 */
class AdminThemeSelectionCest
{
	const CHOOSE_PATH = '/e107_admin/theme.php?mode=main&action=choose';

	/** An admin page that names no theme folder but the admin theme's own. */
	const ADMIN_PAGE = '/e107_admin/ugflag.php';

	/** Shipped with no admin-scope stylesheet and no admin_theme.php. */
	const NO_ADMIN_SIDE = 'bootstrap5';

	const MISSING = 'e107_tests_no_such_theme';

	/** An adminstyle with no file in e107_admin/includes/, as an admin theme switched away from can leave behind. */
	const MISSING_STYLE = 'e107_tests_no_such_style';

	/** A retired dashboard style's file, as an upgrade over an old install can leave it behind. */
	const RETIRED_STYLE_FILE = 'e107_admin/includes/cascade.php';

	/** Printed by {@see self::RETIRED_STYLE_FILE} when anything loads it. */
	const RETIRED_STYLE_MARKER = 'e107-tests-retired-style';

	/** flexpanel.php adds it for an administrator who may rearrange the dashboard; infopanel never does. */
	const FLEXPANEL_SCRIPT = 'admin.flexpanel.js';

	const CLASS_FIXTURE = 'adminside_class';

	const LEGACY_FIXTURE = 'adminside_legacy';

	/** Where LEGACY_FIXTURE goes when only its folder name stands between it and the button. */
	const DOTTED = 'adminside_legacy.old';

	const SKIN_TAB = '/e107_admin/theme.php?mode=main&action=admin';

	/** ADMIN_REPAIRPLUGIN_ICON as loadAdminIcons() sets it for the K-Admin skin, printed by the Plugin Manager. */
	const KADMIN_ICON = "<i class='fa fa-wrench fa-2x fa-fw'></i>";

	/** The start of TPVLAN_REFUSED_NOT_AN_ADMIN_THEME. */
	const REFUSED = 'The admin theme was not changed';

	/** Prints ADMIN_REPAIRPLUGIN_ICON for each installed plugin. */
	const PLUGIN_PAGE = '/e107_admin/plugin.php';

	/** ADMIN_REPAIRPLUGIN_ICON from core's admin_icons_template.php. */
	const CORE_ICON = "<i class='admin-ui-option fa fa-wrench fa-2x fa-fw'></i>";

	const FOLDER_FILES = 'admintemplates_folder';

	const ROOT_FILES = 'admintemplates_root';

	const DEFINE_FILES = 'admintemplates_define';

	/** A front-end page that builds a form and prints ADMIN_REPAIRPLUGIN_ICON. */
	const ICON_PROBE = 'e107_tests_admin_icon_probe.php';

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->haveSitePrefUntilAfter('admintheme', 'bootstrap3');
		$I->haveSitePrefUntilAfter('admincss', 'css/modern-light.css');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	public function theThemeManagerOffersOnlyThemesWithAnAdminSide(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::CLASS_FIXTURE);

		$I->amOnPage(self::CHOOSE_PATH);

		$I->seeElement("button[name='selectadmin[".self::CLASS_FIXTURE."]']");
		$I->dontSeeElement("button[name='selectadmin[".self::NO_ADMIN_SIDE."]']");
	}

	public function aStoredThemeWithoutAnAdminSideRendersAsBootstrap3AndStaysStored(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admintheme', self::NO_ADMIN_SIDE);

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/bootstrap3/css/modern-light.css');
		$I->dontSeeInSource('e107_themes/'.self::NO_ADMIN_SIDE.'/');
		$this->seeStored($I, 'admintheme', self::NO_ADMIN_SIDE);
	}

	public function aStoredThemeWhoseFolderIsGoneRendersAsBootstrap3AndStaysStored(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admintheme', self::MISSING);

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/bootstrap3/css/modern-light.css');
		$this->seeStored($I, 'admintheme', self::MISSING);

		$I->amOnPage(self::CHOOSE_PATH);

		$I->seeElement("button[name='selectadmin[bootstrap3]']");
	}

	public function aSiteThemeFolderNamedCurrentLeavesTheAdminAreaRendering(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::CLASS_FIXTURE, 'current');
		$I->haveSiteTheme('current');

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeResponseCodeIs(200);
		$I->seeInSource('e107_themes/bootstrap3/css/modern-light.css');
	}

	public function anAdminSkinTheThemeDoesNotDeclareRendersWithItsFirstAdminStylesheet(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admincss', 'style.css');

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/bootstrap3/css/modern-light.css');
		$I->dontSeeInSource('e107_themes/bootstrap3/style.css');
		$this->seeStored($I, 'admincss', 'style.css');
	}

	public function aMissingAdminSkinRendersWithTheFirstAdminStylesheetAndIsNotWritten(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admincss', null);

		$I->stopFollowingRedirects();
		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeResponseCodeIs(200);
		$I->seeInSource('e107_themes/bootstrap3/css/modern-light.css');
		$this->seeStored($I, 'admincss', null);
	}

	public function aStoredAdminStyleWithNoFileRendersTheDashboardAsInfopanelAndStaysStored(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('adminstyle', self::MISSING_STYLE);

		$I->amOnPage('/e107_admin/admin.php');

		$I->seeResponseCodeIs(200);
		$this->seeInfopanel($I);
		$this->seeStored($I, 'adminstyle', self::MISSING_STYLE);
	}

	public function aRetiredAdminStyleRendersAsInfopanelWithItsOldFileStillThere(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->writeAppFile(self::RETIRED_STYLE_FILE, "<?php\necho \"<div id='".self::RETIRED_STYLE_MARKER."'></div>\";\n");
		$I->haveSitePrefUntilAfter('adminstyle', 'cascade');

		$I->amOnPage('/e107_admin/admin.php');

		$this->seeInfopanel($I);
		$I->dontSeeElement('#'.self::RETIRED_STYLE_MARKER);
	}

	public function theDashboardStylePickerSelectsTheStyleTheDashboardRendersWith(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('adminstyle', self::MISSING_STYLE);

		$I->amOnPage(self::SKIN_TAB);

		$this->seeStyleSelected($I, 'infopanel');
		$this->seeStored($I, 'adminstyle', self::MISSING_STYLE);
	}

	public function aStoredAdminStyleWithAFileIsTheDashboardAndTheStyleSelected(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('adminstyle', 'flexpanel');

		$I->amOnPage('/e107_admin/admin.php');
		$I->seeInSource(self::FLEXPANEL_SCRIPT);

		$I->amOnPage(self::SKIN_TAB);
		$this->seeStyleSelected($I, 'flexpanel');
	}

	public function aDeclaredAdminSkinOfAThemeWithoutAdminThemePhpIsTheOneLoaded(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I);
		$I->haveSitePrefUntilAfter('admincss', 'css/second-admin.css');

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/'.self::CLASS_FIXTURE.'/css/second-admin.css');
		$I->dontSeeInSource('e107_themes/'.self::CLASS_FIXTURE.'/css/first-admin.css');
		$I->dontSeeInSource('e107_themes/bootstrap3/css/');
		$I->seeElement('.adminside-class-block');
		$I->dontSee("COULDN'T FIND");
	}

	public function everyAdminSkinTheThemeDeclaresIsOfferedWithOrWithoutAThumbnail(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I);

		$I->amOnPage(self::SKIN_TAB);

		$I->seeCheckboxIsChecked("input[name='admincss'][value='css/first-admin.css']");
		$I->seeElement("label input[name='admincss'][value='css/second-admin.css'] ~ div img");
	}

	public function theKAdminIconsFollowTheSkinThatRenders(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::CLASS_FIXTURE);
		$I->haveSitePrefUntilAfter('admincss', 'css/kadmin.css');

		$I->amOnPage(self::PLUGIN_PAGE);
		$I->seeInSource(self::KADMIN_ICON);

		$I->haveSitePrefUntilAfter('admintheme', self::CLASS_FIXTURE);

		$I->amOnPage(self::PLUGIN_PAGE);
		$I->dontSeeInSource(self::KADMIN_ICON);
	}

	public function anotherThemesAdminSkinFallsBackToTheAdminThemesFirstOne(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I);
		$I->haveSitePrefUntilAfter('admincss', 'css/modern-dark.css');

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/'.self::CLASS_FIXTURE.'/css/first-admin.css');
		$I->dontSeeInSource('css/modern-dark.css');
		$this->seeStored($I, 'admincss', 'css/modern-dark.css');
	}

	public function theAdminThemesTemplatesFolderOverridesTheAdminChrome(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I, self::FOLDER_FILES);

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeElement('#admintemplates-folder-header');
		$I->seeElement('#admintemplates-folder-footer');
		$I->seeElement('#admintemplates-folder-modal');
		$I->dontSeeElement('img.admin-logo');
	}

	public function theAdminThemesTemplatesFolderOverridesTheIconsItNames(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I, self::FOLDER_FILES);

		$I->amOnPage(self::PLUGIN_PAGE);

		$I->seeInSource("<i class='admintemplates-folder-icon'></i>");
		$I->dontSeeInSource(self::CORE_ICON);
	}

	public function anIconsFileThatDefinesTheConstantsItselfIsNotDefinedOver(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I, self::DEFINE_FILES);

		$I->amOnPage(self::PLUGIN_PAGE.'?[debug=basic.notice+]');

		$I->seeInSource("<i class='admintemplates-define-icon'></i>");
		$I->dontSeeInSource('already defined');
	}

	public function theAdminThemesRootFilesNeverReachTheAdminArea(AcceptanceTester $I)
	{
		$this->haveAdminThemeFixture($I, self::ROOT_FILES);

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeElement('img.admin-logo');
		$I->dontSeeElement('#admintemplates-root-header');

		$I->amOnPage(self::PLUGIN_PAGE);

		$I->seeInSource(self::CORE_ICON);
		$I->dontSeeInSource('admintemplates-root-icon');
	}

	public function theSiteThemesAdminTemplatesAreNeverRead(AcceptanceTester $I)
	{
		$this->deployClassFixture($I, self::FOLDER_FILES);
		$I->haveSiteTheme(self::CLASS_FIXTURE);
		$I->haveProbe(self::ICON_PROBE, $this->iconProbeSource());

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeElement('img.admin-logo');
		$I->dontSeeElement('#admintemplates-folder-header');

		$I->amOnPage(self::PLUGIN_PAGE);

		$I->seeInSource(self::CORE_ICON);
		$I->dontSeeInSource('admintemplates-folder-icon');

		$I->assertSame(self::CORE_ICON, $I->grabProbe(), 'a front-end form has to define the admin icons from the admin theme');
	}

	public function aThemeWithOnlyAGlobalTablestyleRendersTheAdminArea(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::LEGACY_FIXTURE);
		$I->haveSitePrefUntilAfter('admintheme', self::LEGACY_FIXTURE);

		$I->amOnPage(self::ADMIN_PAGE);

		$I->seeInSource('e107_themes/'.self::LEGACY_FIXTURE.'/css/legacy-admin.css');
		$I->seeElement('.adminside-legacy-block');
		$I->dontSee("COULDN'T FIND");
	}

	public function choosingAThemeWithAnAdminSideStoresIt(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::CLASS_FIXTURE);
		$I->amOnPage(self::CHOOSE_PATH);

		$I->expectOutboundRequest('e107.org');
		$this->selectAdmin($I, self::CLASS_FIXTURE, $I->grabToken());

		$I->dontSee(self::REFUSED);
		$this->seeStored($I, 'admintheme', self::CLASS_FIXTURE);
	}

	public function choosingAThemeWithoutAnAdminSideIsRefused(AcceptanceTester $I)
	{
		$I->amOnPage(self::CHOOSE_PATH);

		$this->selectAdmin($I, self::NO_ADMIN_SIDE, $I->grabToken());

		$I->see(self::REFUSED);
		$this->seeStored($I, 'admintheme', 'bootstrap3');
	}

	public function aFolderNameCoreCannotUseIsNeitherOfferedNorStored(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::LEGACY_FIXTURE, self::DOTTED);

		$I->amOnPage(self::CHOOSE_PATH);
		$I->seeElement("button[name='selectmain[".self::DOTTED."]']");
		$I->dontSeeElement("button[name='selectadmin[".self::DOTTED."]']");

		$this->selectAdmin($I, self::DOTTED, $I->grabToken());

		$I->see(self::REFUSED);
		$this->seeStored($I, 'admintheme', 'bootstrap3');
	}

	/**
	 * Deploy CLASS_FIXTURE and make it the admin theme.
	 *
	 * @param AcceptanceTester $I
	 * @param string|null $templates see {@see AdminThemeSelectionCest::deployClassFixture()}
	 */
	private function haveAdminThemeFixture(AcceptanceTester $I, $templates = null)
	{
		$this->deployClassFixture($I, $templates);
		$I->haveSitePrefUntilAfter('admintheme', self::CLASS_FIXTURE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string|null $templates a fixture directory whose template files go into CLASS_FIXTURE as well
	 */
	private function deployClassFixture(AcceptanceTester $I, $templates = null)
	{
		$I->haveThemeFixture(self::CLASS_FIXTURE);

		if($templates !== null)
		{
			$I->haveThemeFixture($templates, self::CLASS_FIXTURE);
		}
	}

	/**
	 * @return string
	 */
	private function iconProbeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

e107::getForm();

echo ADMIN_REPAIRPLUGIN_ICON;
PHP;
	}

	/**
	 * @param string $folder
	 * @param string $token
	 */
	private function selectAdmin(AcceptanceTester $I, $folder, $token)
	{
		$I->sendPostRequest(self::CHOOSE_PATH, array(
			'selectadmin['.$folder.']' => 1,
			'e-token'                  => $token,
		));
	}

	/**
	 * Assert the dashboard rendered as infopanel rather than flexpanel, which prints the same panel.
	 */
	private function seeInfopanel(AcceptanceTester $I)
	{
		$I->seeElement('#core-infopanel_mye107');
		$I->dontSeeInSource(self::FLEXPANEL_SCRIPT);
	}

	/**
	 * Assert the style picker marks $style as selected, which a browser would otherwise take to be the first option listed.
	 */
	private function seeStyleSelected(AcceptanceTester $I, $style)
	{
		$I->seeElement("select[name='adminstyle'] option[value='".$style."'][selected]");
	}

	/**
	 * Assert what a core preference holds, writing back the same value.
	 *
	 * @param string $name
	 * @param string|null $expected null for a preference that is not set
	 */
	private function seeStored(AcceptanceTester $I, $name, $expected)
	{
		$I->assertSame((string) $expected, (string) $I->haveSitePref($name, $expected));
	}
}
