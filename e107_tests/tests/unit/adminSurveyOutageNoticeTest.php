<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Admin\NoticeSuppression;

/**
 * The admin home, opened in a booted child as the main administrator of a site whose update checks have been failing: whether it says that Survey's facts are not arriving, since when, and for how long a dismissal holds.
 */
class adminSurveyOutageNoticeTest extends \Test\Unit
{
	use \Test\GateDouble;

	const HOME = 'e107_admin/admin.php';
	const DAY = 86400;

	/** The answer the update check keeps, which the admin navigation reads instead of asking e107.org. */
	const KEPT_UPDATE_ANSWER = 'Update_core';

	/** @var callable */
	private $restorePrefs;

	/** @var callable */
	private $restoreStored;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getCache()->set_sys(self::KEPT_UPDATE_ANSWER, '{"status":"not needed"}', true, true);
	}

	protected function _after()
	{
		e107::getCache()->clear_sys(self::KEPT_UPDATE_ANSWER);

		if($this->restoreStored !== null)
		{
			call_user_func($this->restoreStored);
		}

		call_user_func($this->restorePrefs);
	}

	/**
	 * Stores the tier, with no dismissal on record and a short date the children write in UTC, until the test is over.
	 *
	 * @param string|null $tier
	 * @param string $shortDate the site's short date format
	 * @return void
	 */
	private function store($tier, $shortDate = '%Y-%m-%d')
	{
		$this->restoreStored = $this->withCorePrefs(array('privacy_tier' => $tier, NoticeSuppression::PREF => null, 'shortdate' => $shortDate, 'timezone' => 'UTC'));
		e107::getConfig()->save(false, true, false);
	}

	/**
	 * @param int $began when the run of failed update checks on record, whose latest failure is now, began
	 * @param string $query
	 * @return \DOMXPath over the admin home
	 */
	private function home($began, $query = '')
	{
		$seed = self::gateSeedAnswering('').self::gateSeedHolding(array('update-check' => self::gateRecord(time(), 'dns', 0, $began)));

		return self::pageXPath($this->openAdminPage(self::HOME, $query, '0', $seed));
	}

	/**
	 * @param \DOMXPath $home
	 * @return \DOMNodeList the notices that link to the Privacy page, in the first of the lists of notices the admin theme draws
	 */
	private static function notices(\DOMXPath $home)
	{
		return $home->query("(//ul[@id='admin-notifications'])[1]//li[a[@href=".var_export(e_ADMIN_ABS.'privacy.php', true)."]]");
	}

	/**
	 * @param int $began
	 * @return string what the notice says of a run that began then, without its markup
	 */
	private static function sentence($began)
	{
		$phrase = self::englishPhrases('admin/lan_privacy.php')['LAN_PRIVACY_SURVEY_OUTAGE'];

		return str_replace(array('[x]', '[', ']'), array(gmdate('Y-m-d', $began), '', ''), $phrase);
	}

	/**
	 * @return array[] the stored tier, then how many days ago the run of failed update checks began, then whether the admin home says so
	 */
	public function failingRuns()
	{
		return array(
			'Survey, eight days'     => array('survey', 8, true),
			'Survey, six days'       => array('survey', 6, false),
			'Functional, eight days' => array('functional', 8, false),
			'Dark, eight days'       => array('dark', 8, false),
			'no tier, eight days'    => array(null, 8, false),
		);
	}

	/**
	 * @dataProvider failingRuns
	 * @param string|null $tier
	 * @param int $days
	 * @param bool $told
	 */
	public function testTheAdminHomeSaysSoOnlyOnASurveySiteWhoseUpdateChecksHaveFailedForAWeek($tier, $days, $told)
	{
		$this->store($tier);
		$began = time() - $days * self::DAY;

		$home = $this->home($began);
		$notices = self::notices($home);

		self::assertSame($told ? 1 : 0, $notices->length);

		if($told)
		{
			$dismiss = $home->query("a[contains(@href, 'dismiss=')]", $notices->item(0))->item(0);

			self::assertNotNull($dismiss, 'the notice has to offer its own dismissal');
			self::assertStringContainsString('admin.php?dismiss=survey-outage&e-token=', $dismiss->getAttribute('href'));
			self::assertSame(self::sentence($began).' '.$dismiss->textContent, trim($notices->item(0)->textContent));
			self::assertSame('Admin -> Settings -> Privacy', $home->query("a[@href=".var_export(e_ADMIN_ABS.'privacy.php', true)."]", $notices->item(0))->item(0)->textContent);
		}
	}

	public function testADateFormatWithBracketsInItIsWrittenAsADateAndNotAsALink()
	{
		$this->store('survey', '[%Y-%m-%d]');
		$began = time() - 8 * self::DAY;

		$home = $this->home($began);
		$notice = self::notices($home)->item(0);

		self::assertNotNull($notice, 'there has to be a notice to read the date in');
		self::assertStringContainsString('['.gmdate('Y-m-d', $began).']', $notice->textContent);
		self::assertSame(2, $home->query('a', $notice)->length, 'the notice links to the Privacy page and to its own dismissal, and to nothing else');
	}

	public function testADismissalHoldsForTheRunItAnsweredAndALaterRunAsksAgain()
	{
		$this->store('survey');
		$first = time() - 9 * self::DAY;
		$second = time() - 8 * self::DAY;

		self::assertSame(1, self::notices($this->home($first))->length, 'there has to be a notice to dismiss');

		$dismissed = $this->home($first, 'dismiss=survey-outage&e-token=p7rp');

		self::assertSame(0, self::notices($dismissed)->length, 'the page that takes the dismissal no longer shows the notice');
		self::assertSame(0, self::notices($this->home($first))->length, 'the same run stays dismissed');
		self::assertSame(1, self::notices($this->home($second))->length, 'a run that began later was never answered');
	}
}
