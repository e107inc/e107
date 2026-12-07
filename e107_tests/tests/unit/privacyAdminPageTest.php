<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Outbound\Endpoints;

/**
 * Settings > Privacy, opened in a booted child over preferences stored for it: what its settings form shows and stores, who may open it, what its list says of each request e107 makes to the e107 project, and what it says of the requests on record.
 */
class privacyAdminPageTest extends \Test\Unit
{
	use \Test\GateDouble;

	const PAGE = 'e107_admin/privacy.php';
	const SETTINGS = 'mode=main&action=prefs';
	const CONTACTS = 'mode=main&action=contacts';

	/** The answer the update check keeps, which the admin navigation reads instead of asking e107.org. */
	const KEPT_UPDATE_ANSWER = 'Update_core';

	/** A time the seeded records count back from, and the step between them. */
	const NOON = 1765108800;
	const HOUR = 3600;

	/** The date formats stored for the children, which tell the two apart and the long one an hour from the next. */
	const LONG_DATE = '%Y-%m-%d %H:%M';
	const SHORT_DATE = '%d/%m/%Y';

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getCache()->set_sys(self::KEPT_UPDATE_ANSWER, '{"status":"not needed"}', true, true);
	}

	protected function _after()
	{
		e107::getCache()->clear_sys(self::KEPT_UPDATE_ANSWER);
		call_user_func($this->restorePrefs);
	}

	/**
	 * @return array the page's own preferences, none of them stored
	 */
	private static function nothingStored()
	{
		return array(
			'privacy_tier'               => null,
			'privacy_news_feed'          => null,
			'privacy_plugin_feed'        => null,
			'privacy_theme_feed'         => null,
			'privacy_addon_update_check' => null,
		);
	}

	/**
	 * Stores the page's own preferences, the update check's, the date formats and the time zone for the children this test opens, a null value removing one.
	 *
	 * @param array $prefs replacing those of a site that stored none of the page's own and has the update check on
	 * @return void
	 */
	private function store(array $prefs = array())
	{
		$restore = $this->withCorePrefs($prefs + self::nothingStored() + array('check_updates' => 1, 'longdate' => self::LONG_DATE, 'shortdate' => self::SHORT_DATE, 'timezone' => 'UTC'));

		try
		{
			e107::getConfig()->save(false, true, false);
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @return array the core preferences as the database holds them
	 */
	private static function stored()
	{
		return e107::unserialize(self::storedPrefsValue('SitePrefs'));
	}

	/**
	 * @param string $query
	 * @param array|null $post what a save posts beside its token, null to only look
	 * @param string $perms the administrator's permissions
	 * @param array $constants name => value, defined before the child boots
	 * @param string $gate PHP giving the child a gate of its own, as {@see privacyAdminPageTest::gateHolding()} writes it
	 * @return string the page
	 */
	private function open($query, $post = null, $perms = '0', array $constants = array(), $gate = '')
	{
		$seed = ($post === null) ? '' : '$_POST = '.var_export($post + array('etrigger_save' => 'update'), true)." + array('e-token' => defset('e_TOKEN')); ";

		return $this->openAdminPage(self::PAGE, $query, $perms, $seed.$gate, $constants);
	}

	/**
	 * @param array[] $records by endpoint id, each the time of the endpoint's last request, then why it failed (null when it succeeded), then the time of its last success where that was earlier
	 * @return string PHP giving the child a gate that holds these records and no others, and answers every request with nothing
	 */
	private static function gateHolding(array $records)
	{
		$held = array();

		foreach($records as $endpoint => $record)
		{
			list($attempted, $reason, $succeeded) = $record + array(1 => null, 2 => 0);

			$held[$endpoint] = self::gateRecord($attempted, $reason, $succeeded);
		}

		return self::gateSeedAnswering('').self::gateSeedHolding($held);
	}

	/**
	 * @param int $time
	 * @return string the time as a child writes a long date, in the format and the time zone {@see privacyAdminPageTest::store()} stores for it
	 */
	private static function written($time)
	{
		return gmdate('Y-m-d H:i', $time);
	}

	/**
	 * @param string $page
	 * @return string[] what each line of the connectivity panel says, by the line's label
	 */
	private static function panel($page)
	{
		$path = self::pageXPath($page);
		$lines = array();

		foreach($path->query("//table[@id='privacy-connectivity']/tbody/tr") as $line)
		{
			$lines[self::text($path->query('td[1]', $line)->item(0))] = self::text($path->query('td[2]', $line)->item(0));
		}

		return $lines;
	}

	/**
	 * @param DOMNode $node
	 * @return string its text on one line
	 */
	private static function text(DOMNode $node)
	{
		return trim(preg_replace('/\s+/', ' ', $node->textContent));
	}

	/**
	 * @return array the phrases of the page's language file, by key
	 */
	private static function phrases()
	{
		return self::englishPhrases('admin/lan_privacy.php');
	}

	/**
	 * @return array[] what is stored, then the tier and the switches the untouched form posts
	 */
	public function whatASiteStored()
	{
		$everythingOn = array(
			'privacy_tier'               => 'functional',
			'privacy_news_feed'          => '1',
			'privacy_plugin_feed'        => '1',
			'privacy_theme_feed'         => '1',
			'privacy_addon_update_check' => '1',
		);

		return array(
			'nothing'                       => array(array(), $everythingOn),
			'Dark in another case'          => array(array('privacy_tier' => ' DARK '), array('privacy_tier' => 'dark') + $everythingOn),
			'a tier the page does not offer' => array(array('privacy_tier' => 'survey'), $everythingOn),
			'a tier nobody knows'           => array(array('privacy_tier' => 'p7rp'), $everythingOn),
			'two switches off'              => array(
				array('privacy_plugin_feed' => 0, 'privacy_addon_update_check' => ''),
				array('privacy_plugin_feed' => '0', 'privacy_addon_update_check' => '0') + $everythingOn,
			),
			'every switch off in Dark'      => array(
				array('privacy_tier' => 'dark', 'privacy_news_feed' => 0, 'privacy_plugin_feed' => 0, 'privacy_theme_feed' => 0, 'privacy_addon_update_check' => 0),
				array('privacy_tier' => 'dark', 'privacy_news_feed' => '0', 'privacy_plugin_feed' => '0', 'privacy_theme_feed' => '0', 'privacy_addon_update_check' => '0'),
			),
		);
	}

	/**
	 * @dataProvider whatASiteStored
	 * @param array $stored
	 * @param array $shown
	 */
	public function testTheFormShowsTheTierAndTheSwitchesAsE107ReadsThem(array $stored, array $shown)
	{
		$this->store($stored);

		$form = $this->untouchedSubmission($this->open(self::SETTINGS), 'privacy_tier');

		self::assertNotNull($form, 'the settings form is not on the page');
		self::assertEquals($shown, array_intersect_key($form, $shown));
		self::assertArrayNotHasKey('check_updates', $form, 'the update check is set in Preferences and has no second control here');
	}

	public function testTheFormOffersFunctionalAndDarkEachWithItsSentenceAndSaysWhatTheTierGoverns()
	{
		$this->store(array('privacy_tier' => 'survey', 'admin_helptip' => 1));
		$phrases = self::phrases();

		$path = self::pageXPath($this->open(self::SETTINGS));
		$offered = array();
		$dimmedWhenNotChosen = array();

		foreach($path->query("//input[@name='privacy_tier']") as $option)
		{
			$offered[$option->getAttribute('value')] = self::text($option->parentNode->parentNode);
			$dimmedWhenNotChosen[$option->getAttribute('value')] = self::text($path->query('following-sibling::span', $option)->item(0));
		}

		self::assertSame(array(
			'functional' => $phrases['LAN_PRIVACY_TIER_FUNCTIONAL'].$phrases['LAN_PRIVACY_TIER_FUNCTIONAL_HELP'],
			'dark'       => $phrases['LAN_PRIVACY_TIER_DARK'].$phrases['LAN_PRIVACY_TIER_DARK_HELP'],
		), $offered);
		self::assertSame(
			array('functional' => $phrases['LAN_PRIVACY_TIER_FUNCTIONAL'], 'dark' => $phrases['LAN_PRIVACY_TIER_DARK']),
			$dimmedWhenNotChosen,
			'the admin theme shows the span after a radio that is not chosen at half strength, so only the tier\'s name may be in it'
		);
		self::assertSame($phrases['LAN_PRIVACY_TIER_HELP'], self::text($path->query("//tr[.//input[@name='privacy_tier']]/td[1]/div[@class='field-help']")->item(0)));
	}

	public function testTheFormNamesItsTiersWhateverTheLocaleMakesOfCapitals()
	{
		$this->store();
		$phrases = self::phrases();

		call_user_func($this->withLocale(LC_CTYPE, self::TURKISH_LOCALE));

		$page = $this->openAdminPage(self::PAGE, self::SETTINGS, '0', 'setlocale(LC_CTYPE, '.var_export(self::TURKISH_LOCALE, true).'); ');

		self::assertStringContainsString($phrases['LAN_PRIVACY_TIER_FUNCTIONAL_HELP'], $page);
		self::assertStringContainsString($phrases['LAN_PRIVACY_TIER_DARK_HELP'], $page);
	}

	public function testEverySwitchHasARowSayingWhatItSwitchesOff()
	{
		$this->store();
		$phrases = self::phrases();
		$expected = array();

		foreach((new Endpoints())->rows() as $row)
		{
			if($row['switch'])
			{
				$expected[] = array($phrases[$row['switch']['label']], $phrases[$row['switch']['purpose']]);
			}
		}

		$path = self::pageXPath($this->open(self::SETTINGS));
		$shown = array();

		foreach($path->query("//form[.//input[@name='privacy_tier']]//tr[td[1]/div[@class='label-note']]/td[1]") as $cell)
		{
			$shown[] = array(self::text($path->query('span', $cell)->item(0)), self::text($path->query("div[@class='label-note']", $cell)->item(0)));
		}

		self::assertNotEmpty($expected);
		self::assertEqualsCanonicalizing($expected, $shown);
	}

	/**
	 * @return array[] what is stored, then the key of the phrase that says where that leaves the update check, then the class that phrase is drawn in
	 */
	public function whatGovernsTheUpdateCheck()
	{
		return array(
			'its switch on'       => array(array('check_updates' => 1), 'LAN_PRIVACY_STATE_ALLOWED', 'label label-success'),
			'its switch off'      => array(array('check_updates' => 0), 'LAN_PRIVACY_STATE_SWITCHED_OFF', 'label label-default'),
			'its switch unstored' => array(array('check_updates' => null), 'LAN_PRIVACY_STATE_SWITCHED_OFF', 'label label-default'),
			'Dark'                => array(array('check_updates' => 1, 'privacy_tier' => 'dark'), 'LAN_PRIVACY_STATE_DARK', 'label label-default'),
		);
	}

	/**
	 * @dataProvider whatGovernsTheUpdateCheck
	 * @param array $stored
	 * @param string $state
	 * @param string $class
	 */
	public function testTheFormSaysWhereTheUpdateCheckStandsAndWhereItIsSet(array $stored, $state, $class)
	{
		$this->store($stored);
		$phrases = self::phrases();

		$path = self::pageXPath($this->open(self::SETTINGS));
		$row = $path->query("//form//tr[td[1][contains(., ".var_export($phrases['LAN_PRIVACY_UPDATE_CHECK_SWITCH_LABEL'], true).")]]")->item(0);

		self::assertNotNull($row, 'the update check has no row in the settings form');
		self::assertSame($phrases[$state], self::text($path->query('td[2]/span', $row)->item(0)));
		self::assertSame($class, $path->query('td[2]/span', $row)->item(0)->getAttribute('class'));
		self::assertSame(e_ADMIN_ABS.'prefs.php#nav-core-prefs-advanced', $path->query('td[2]//a', $row)->item(0)->getAttribute('href'));
	}

	public function testASaveStoresTheTierAndTheSwitchesAndNoOtherPostedKey()
	{
		$this->store();
		$before = self::stored();

		$own = array(
			'privacy_tier'               => 'dark',
			'privacy_news_feed'          => '0',
			'privacy_plugin_feed'        => '1',
			'privacy_theme_feed'         => '0',
			'privacy_addon_update_check' => '0',
		);

		$page = $this->open(self::SETTINGS, $own + array(
			'check_updates'             => '0',
			Endpoints::UPDATE_CHECK     => '1',
			'sitename'                  => 'p7rp',
			'privacy_p7rp'              => '1',
		));

		$after = self::stored();

		self::assertEquals($own, array_intersect_key($after, $own));
		self::assertEquals($own, array_intersect_key($this->untouchedSubmission($page, 'privacy_tier'), $own), 'the page a save answers with has to show what the save stored');
		self::assertSame($before['check_updates'], $after['check_updates'], 'the update check is set in Preferences, never here');
		self::assertSame($before['sitename'], $after['sitename']);
		self::assertArrayNotHasKey(Endpoints::UPDATE_CHECK, $after);
		self::assertArrayNotHasKey('privacy_p7rp', $after);
	}

	/**
	 * @return array[] what a save posts as the tier, null for no tier at all
	 */
	public function tiersThePageDoesNotOffer()
	{
		return array(
			'Survey'               => array('survey'),
			'Dark in another case' => array('Dark'),
			'both at once'         => array('dark,functional'),
			'a list'               => array(array('dark')),
			'an empty tier'        => array(''),
			'no tier'              => array(null),
			'a tier nobody knows'  => array('p7rp'),
		);
	}

	/**
	 * @dataProvider tiersThePageDoesNotOffer
	 * @param mixed $tier
	 */
	public function testATierThePageDoesNotOfferIsRefusedAndWhatWasStoredStays($tier)
	{
		$kept = array('privacy_tier' => 'dark', 'privacy_news_feed' => 1);
		$this->store($kept);

		$post = array('privacy_news_feed' => '0', 'privacy_plugin_feed' => '0', 'privacy_theme_feed' => '0', 'privacy_addon_update_check' => '0');

		if($tier !== null)
		{
			$post['privacy_tier'] = $tier;
		}

		$page = $this->open(self::SETTINGS, $post);

		$after = self::stored();

		self::assertEquals($kept, array_intersect_key($after, $kept));
		self::assertArrayNotHasKey('privacy_plugin_feed', $after, 'a save that is refused stores none of what it posted');
		self::assertStringContainsString(self::phrases()['LAN_PRIVACY_TIER_REFUSED'], $page);
	}

	public function testAnAdministratorHoldingOnlyThePreferencesPermissionSaves()
	{
		$this->store();

		$this->open(self::SETTINGS, array('privacy_tier' => 'dark'), '1.');

		$after = self::stored();

		self::assertSame('dark', $after['privacy_tier']);
	}

	public function testAnAdministratorHoldingEveryPermissionButTheOneForPreferencesSeesNothingAndStoresNothing()
	{
		$this->store();
		$phrases = self::phrases();

		include_once(e_HANDLER.'user_handler.php');
		$permissions = new e_userperms();
		$others = array_diff(array_keys($permissions->getPermList('core')), array('1'));

		self::assertNotEmpty($others);

		foreach(array(self::SETTINGS, self::CONTACTS) as $query)
		{
			$page = $this->open($query, array('privacy_tier' => 'dark'), implode('.', $others).'.');

			self::assertNull($this->untouchedSubmission($page, 'privacy_tier'), $query.' showed the settings form');
			self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONTACTS_INTRO'], $page, $query.' showed the list');
		}

		self::assertArrayNotHasKey('privacy_tier', self::stored());
	}

	/**
	 * @param string $page
	 * @return array[] the text of each cell of each row of the list
	 */
	private static function listed($page)
	{
		$path = self::pageXPath($page);
		$rows = array();

		foreach($path->query("//table[contains(@class, 'adminlist')]/tbody/tr") as $row)
		{
			$cells = array();

			foreach($path->query('td', $row) as $cell)
			{
				$cells[] = self::text($cell);
			}

			$rows[] = $cells;
		}

		return $rows;
	}

	public function testTheListSaysOfEveryEndpointWhatTheCatalogueHolds()
	{
		$this->store();
		$phrases = self::phrases();
		$expected = array();

		foreach((new Endpoints())->rows() as $row)
		{
			$expected[] = array(
				$phrases[$row['label']].$phrases[$row['purpose']],
				implode('', $row['addresses']),
				$phrases[$row['sends']],
				$phrases[$row['trigger']],
				$phrases['LAN_PRIVACY_STATE_ALLOWED'],
				$phrases['LAN_PRIVACY_NONE_RECORDED'],
			);
		}

		$page = $this->open(self::CONTACTS, null, '0', array(), self::gateHolding(array()));

		self::assertSame($expected, self::listed($page));
		self::assertStringContainsString($phrases['LAN_PRIVACY_CONTACTS_INTRO'], $page);
		self::assertStringContainsString($phrases['LAN_PRIVACY_NOT_GOVERNED'], $page);
	}

	/**
	 * @return array[] what is stored, then the ids of the endpoints listed as switched off, then the key of the phrase every other endpoint is listed with
	 */
	public function whatTurnsAnEndpointOff()
	{
		return array(
			'nothing'                       => array(array(), array(), 'LAN_PRIVACY_STATE_ALLOWED'),
			'the update check never stored' => array(array('check_updates' => null), array('update-check'), 'LAN_PRIVACY_STATE_ALLOWED'),
			'two switches'                  => array(
				array('privacy_plugin_feed' => 0, 'privacy_addon_update_check' => 0),
				array('plugin-feed', 'addon-catalogue'),
				'LAN_PRIVACY_STATE_ALLOWED',
			),
			'Dark'                          => array(array('privacy_tier' => 'dark'), array(), 'LAN_PRIVACY_STATE_DARK'),
			'Dark with a switch off'        => array(array('privacy_tier' => 'dark', 'privacy_theme_feed' => 0), array(), 'LAN_PRIVACY_STATE_DARK'),
		);
	}

	/**
	 * @dataProvider whatTurnsAnEndpointOff
	 * @param array $stored
	 * @param string[] $switchedOff
	 * @param string $others
	 */
	public function testTheListSaysWhichEndpointsAreOffAndWhy(array $stored, array $switchedOff, $others)
	{
		$this->store($stored);
		$phrases = self::phrases();
		$expected = array();

		foreach((new Endpoints())->ids() as $id)
		{
			$expected[] = $phrases[in_array($id, $switchedOff, true) ? 'LAN_PRIVACY_STATE_SWITCHED_OFF' : $others];
		}

		self::assertSame($expected, array_column(self::listed($this->open(self::CONTACTS)), 4));
	}

	public function testTheListShowsTheAddressASiteMovedAFeedTo()
	{
		$this->store();

		$moved = 'https://mirror.example/adminfeed?a=1&b=<i>2</i>';

		$rows = self::listed($this->open(self::CONTACTS, null, '0', array('ADMINFEED' => $moved)));
		$addresses = array_combine((new Endpoints())->ids(), array_column($rows, 1));

		self::assertSame($moved, $addresses[Endpoints::NEWS_FEED]);
		self::assertSame('https://e107.org/releases.php', $addresses[Endpoints::UPDATE_CHECK]);
	}

	public function testTheListSaysOfEveryEndpointHowItsLastRequestWent()
	{
		$this->store();
		$phrases = self::phrases();

		$page = $this->open(self::CONTACTS, null, '0', array(), self::gateHolding(array(
			'update-check'    => array(self::NOON),
			'addon-catalogue' => array(self::NOON - self::HOUR, 'http-503', self::NOON - 2 * self::HOUR),
			'github-sync'     => array(self::NOON - 3 * self::HOUR, 'failed'),
		)));

		$path = self::pageXPath($page);

		$columns = 0;

		foreach($path->query("//table[contains(@class, 'adminlist')]/colgroup/col") as $column)
		{
			$columns += max(1, (int) $column->getAttribute('span'));
		}

		self::assertSame($path->query("//table[contains(@class, 'adminlist')]/thead/tr/th")->length, $columns, 'the width the list gives its last column has to land on the last column');
		self::assertSame($phrases['LAN_PRIVACY_LAST_ATTEMPT'], self::text($path->query("//table[contains(@class, 'adminlist')]/thead/tr/th[last()]")->item(0)));
		self::assertSame(array(
			'update-check'           => self::written(self::NOON).$phrases['LAN_PRIVACY_ATTEMPT_SUCCEEDED'],
			'news-feed'              => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'plugin-feed'            => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'theme-feed'             => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'addon-catalogue'        => self::written(self::NOON - self::HOUR).$phrases['LAN_PRIVACY_ATTEMPT_FAILED'].' '.str_replace('[x]', '503', $phrases['LAN_PRIVACY_REASON_HTTP']),
			'addon-download'         => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'language-pack-list'     => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'language-pack-download' => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			'github-sync'            => self::written(self::NOON - 3 * self::HOUR).$phrases['LAN_PRIVACY_ATTEMPT_FAILED'].' '.$phrases['LAN_PRIVACY_REASON_FAILED'],
		), array_combine((new Endpoints())->ids(), array_column(self::listed($page), 5)));
	}

	public function testThePanelSaysNothingIsOnRecordWhereNoRequestToE107OrgWasRecorded()
	{
		$this->store();
		$phrases = self::phrases();

		$page = $this->open(self::SETTINGS, null, '0', array(), self::gateHolding(array(
			'language-pack-download' => array(self::NOON),
			'github-sync'            => array(self::NOON, 'failed'),
		)));

		self::assertSame(array(
			$phrases['LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS'] => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			$phrases['LAN_PRIVACY_LAST_ATTEMPT']              => $phrases['LAN_PRIVACY_NONE_RECORDED'],
		), self::panel($page));
		self::assertStringContainsString('<h4>'.$phrases['LAN_PRIVACY_CONNECTIVITY'].'</h4>', $page);
	}

	/**
	 * @return array[] the records the gate holds, then the time of the last success the panel names, then the label, the time, the outcome and the reason of the last attempt it names
	 */
	public function whatIsOnRecord()
	{
		return array(
			'a failure after a success elsewhere' => array(
				array(
					'update-check' => array(self::NOON - 2 * self::HOUR),
					'news-feed'    => array(self::NOON - self::HOUR, 'dns', self::NOON - 3 * self::HOUR),
					'github-sync'  => array(self::NOON),
				),
				self::NOON - 2 * self::HOUR,
				array('LAN_PRIVACY_NEWS_FEED_LABEL', self::NOON - self::HOUR, 'LAN_PRIVACY_ATTEMPT_FAILED', 'LAN_PRIVACY_REASON_DNS'),
			),
			'a success after a failure elsewhere' => array(
				array(
					'update-check'           => array(self::NOON - self::HOUR),
					'theme-feed'             => array(self::NOON - 2 * self::HOUR, 'timeout', self::NOON - 3 * self::HOUR),
					'language-pack-download' => array(self::NOON, 'failed'),
				),
				self::NOON - self::HOUR,
				array('LAN_PRIVACY_UPDATE_CHECK_LABEL', self::NOON - self::HOUR, 'LAN_PRIVACY_ATTEMPT_SUCCEEDED', null),
			),
		);
	}

	/**
	 * @dataProvider whatIsOnRecord
	 * @param array[] $records
	 * @param int $lastSuccess
	 * @param array $lastAttempt
	 */
	public function testThePanelSaysWhenE107OrgLastAnsweredAndHowTheNewestRequestToItWent(array $records, $lastSuccess, array $lastAttempt)
	{
		$this->store();
		$phrases = self::phrases();
		list($label, $attempted, $outcome, $reason) = $lastAttempt;

		$page = $this->open(self::SETTINGS, null, '0', array(), self::gateHolding($records));

		self::assertSame(array(
			$phrases['LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS'] => self::written($lastSuccess),
			$phrases['LAN_PRIVACY_LAST_ATTEMPT']              => $phrases[$label].self::written($attempted).$phrases[$outcome].(($reason === null) ? '' : ' '.$phrases[$reason]),
		), self::panel($page));
		self::assertSame(array(), self::gateSeedRequests($page), 'the panel reads what is on record and asks nothing');
	}
}
