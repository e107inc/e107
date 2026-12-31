<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The dashboard asks once per session and version whether the database needs an update.
 */
class adminHomePageTest extends \Test\Unit
{
	const QUESTION = 'admin.php?mode=core&type=update';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	public function testAnAnswerForAnotherVersionIsAskedForAgain()
	{
		self::assertStringContainsString(self::QUESTION, $this->dashboardOfOneWhoAskedAt("'0.0.1'"));
	}

	public function testAnAnswerForThisVersionIsKept()
	{
		self::assertStringNotContainsString(self::QUESTION, $this->dashboardOfOneWhoAskedAt('e_VERSION'));
	}

	public function testAskingRecordsTheVersionItWasFor()
	{
		$page = $this->openAdminPage('e107_admin/admin.php', 'mode=core&type=update&e-token=1', '0',
			"register_shutdown_function(function() { echo PHP_EOL.'ASKED:'.json_encode(e107::getSession()->get('core-update-checked') === e_VERSION).PHP_EOL; }); ",
			array('e_AJAX_REQUEST' => true));

		self::assertTrue(self::reportedAfter(explode("\n", $page), 'ASKED:', 'the update check'));
	}

	/**
	 * @param string $version PHP for the version the session's last answer was for
	 * @return string the dashboard
	 */
	private function dashboardOfOneWhoAskedAt($version)
	{
		return $this->openAdminPage('e107_admin/admin.php', '', '0', "e107::getSession()->set('core-update-checked', $version); ");
	}
}
