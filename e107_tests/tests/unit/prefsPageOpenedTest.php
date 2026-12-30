<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The Preferences page, which corrects the class that may post scripts when it's opened, leaves the other preferences as they are.
 */
class prefsPageOpenedTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const EXCEPTIONS = array('contact.php', 'page.php');

	const NO_SUCH_CLASS = 77;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	public function testThePageOpensAgainAfterItCorrectedTheClassThatMayPostScripts()
	{
		e107::getConfig()->set('membersonly_exceptions', self::EXCEPTIONS)->set('post_script', self::NO_SUCH_CLASS)->save(false, true, false);

		self::assertSame(self::EXCEPTIONS, $this->exceptionsShown());

		$stored = e107::getConfig()->clearPrefCache()->load('core', true)->getPref();
		self::assertEquals(e_UC_NOBODY, $stored['post_script']);
		self::assertSame(self::EXCEPTIONS, $stored['membersonly_exceptions']);

		self::assertSame(self::EXCEPTIONS, $this->exceptionsShown());
	}

	/**
	 * @dataProvider exceptionsStoredOtherwise
	 * @param string|null $stored
	 * @param string[] $shown
	 */
	public function testThePageOpensWhateverIsStoredForTheExceptions($stored, $shown)
	{
		$config = e107::getConfig()->removePref('membersonly_exceptions');

		if($stored !== null)
		{
			$config->set('membersonly_exceptions', $stored);
		}

		$config->save(false, true, false);

		self::assertSame($shown, $this->exceptionsShown());
	}

	/**
	 * @return array
	 */
	public function exceptionsStoredOtherwise()
	{
		return array(
			'nothing'                              => array(null, array('')),
			'the text an earlier visit had stored' => array(implode("\n", self::EXCEPTIONS), self::EXCEPTIONS),
		);
	}

	/**
	 * @return string[] the lines in the page's box for the exceptions
	 */
	private function exceptionsShown()
	{
		$page = $this->openAdminPage('e107_admin/prefs.php', '');

		self::assertSame(1, preg_match("#<textarea[^>]*name='membersonly_exceptions'[^>]*>(.*?)</textarea>#s", $page, $box), 'The page has no box for the exceptions.');

		return explode("\n", $box[1]);
	}
}
