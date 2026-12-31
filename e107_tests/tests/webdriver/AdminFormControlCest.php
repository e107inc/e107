<?php

/**
 * The upload and image size fields carry form-control for Bootstrap 5, and look as they did without it under an older admin theme.
 */
class AdminFormControlCest
{
	const UPLOAD = "input[type='file'][name='file_userfile[]']";

	const SIZES = "input[name^='resize_dimensions']";

	const SIZES_PAGE = '/e107_admin/image.php?mode=main&action=prefs';

	const UPLOAD_PAGE = '/e107_admin/plugin.php?mode=avail&action=upload';

	const THEME = 'admin_form_control';

	public function _before(\WebDriverTester $I)
	{
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @example ["css/modern-dark-2.css"]
	 * @example ["css/modern-dark.css"]
	 * @example ["css/modern-light.css"]
	 * @example ["css/corporate.css"]
	 * @example ["css/kadmin.css"]
	 */
	public function theFieldsKeepTheirPlaceAndSize(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->expectOutboundRequest('fonts.gstatic.com');
		$I->haveSitePrefUntilAfter('admincss', $example[0]);

		$this->seeSameLook($I, '/e107_admin/db.php?mode=importForm', self::UPLOAD);
		$this->seeSameLook($I, self::UPLOAD_PAGE, self::UPLOAD);
		$this->seeSameLook($I, '/e107_admin/theme.php?mode=main&action=upload', self::UPLOAD);
		$this->seeSameLook($I, self::SIZES_PAGE, self::SIZES);
		$I->seeElement('body.bootstrap3');
	}

	/**
	 * @example ["adminside_class"]
	 * @example ["tpstate3_bstrue"]
	 */
	public function aThemeThatNamesNoBootstrapVersionKeepsThemToo(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->haveAdminTheme($I, 'adminside_bs_unversioned', $example[0]);

		$this->seeSameLook($I, self::UPLOAD_PAGE, self::UPLOAD);
		$this->seeSameLook($I, self::SIZES_PAGE, self::SIZES);
		$I->seeElement('body.bootstrap3');
	}

	public function aThemeWithoutBootstrapKeepsItsOwnFieldStyle(\WebDriverTester $I)
	{
		$this->haveAdminTheme($I, 'adminside_class');

		$this->seeSameLook($I, self::UPLOAD_PAGE, self::UPLOAD, '.tbox { border:3px solid red; padding:7px }');
		$this->seeSameLook($I, self::SIZES_PAGE, self::SIZES, '.input-small { width:90px }');
		$I->dontSeeElement("body[class*='bootstrap']");
	}

	public function aBootstrap5ThemeStylesTheFields(\WebDriverTester $I)
	{
		$this->haveAdminTheme($I, 'adminside_bs5');

		foreach(array(self::UPLOAD_PAGE => self::UPLOAD, self::SIZES_PAGE => self::SIZES) as $page => $field)
		{
			list($with, $without) = $this->looks($I, $page, $field);

			$I->seeElement('body.bootstrap5');
			$I->assertGreaterThan($without[0]['height'], $with[0]['height'], $page);
			$I->assertSame('solid', $with[0]['border'], $page);
		}
	}

	public function aDialogNamesTheBootstrapVersionToo(\WebDriverTester $I)
	{
		$I->amOnPage('/e107_admin/image.php?mode=main&action=dialog&for=news&tagid=k5&iframe=1');
		$I->assertSame('e-modal-content bootstrap3', $I->executeJS('return document.body.className;'));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $fixture the directory in tests/_data whose theme.xml the admin theme gets
	 * @param string $base the directory its theme.php comes from
	 * @return void
	 */
	private function haveAdminTheme(\WebDriverTester $I, $fixture, $base = 'adminside_class')
	{
		$I->haveThemeFixture($base, self::THEME);
		$I->haveThemeFixture($fixture, self::THEME);
		$I->haveSitePrefUntilAfter('admintheme', self::THEME);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $page
	 * @param string $field
	 * @param string $skin CSS the admin theme brings
	 * @return void
	 */
	private function seeSameLook(\WebDriverTester $I, $page, $field, $skin = '')
	{
		list($with, $without) = $this->looks($I, $page, $field, $skin);

		$I->assertSame($without, $with, $page);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $page
	 * @param string $field
	 * @param string $skin CSS the admin theme brings
	 * @return array[] how every such field looks with form-control, then without it
	 */
	private function looks(\WebDriverTester $I, $page, $field, $skin = '')
	{
		$I->amOnPage($page);
		$I->waitForElement($field.'.form-control', 10);

		$looks = $I->executeJS(
			'document.head.appendChild(document.createElement("style")).textContent = arguments[1];'
			.' var fields = Array.prototype.slice.call(document.querySelectorAll(arguments[0]));'
			.' var look = function (field) {'
			.'   var box = field.getBoundingClientRect(), style = window.getComputedStyle(field), border = style.borderTopStyle;'
			.'   field.focus({preventScroll: true}); var focus = [style.outlineStyle, field.type === "file" ? style.boxShadow : ""]; field.blur();'
			.'   return {left: Math.round(box.left), top: Math.round(box.top), width: Math.round(box.width), height: Math.round(box.height), border: border, focus: focus};'
			.' };'
			.' fields.forEach(function (field) { field.style.transition = "none"; });'
			.' var styled = fields.map(look); fields.forEach(function (field) { field.classList.remove("form-control"); });'
			.' return [styled, fields.map(look)];',
			array($field, $skin));

		$I->assertNotEmpty($looks[0], $page);
		$I->assertGreaterThan(0, $looks[0][0]['width'], $page);

		return $looks;
	}
}
