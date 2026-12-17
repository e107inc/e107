<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Admin\Notices;
use e107\Outbound\Endpoints;

/**
 * Settings > Privacy, opened in a booted child over preferences stored for it: what its settings form shows and stores, who may open it, what its list says of each request e107 makes to the e107 project, what it says of the requests on record, and when it tests the connection to e107.org and what it says of the test.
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

	/** What the update check asks for on each release channel. */
	const STABLE_RELEASES = 'https://e107.org/releases.php';
	const PREVIEW_RELEASES = 'https://e107.org/releases.php?channel=preview';

	/** An answer the gate takes for a success, whatever is in it. */
	const ANSWER = '<e107Release />';

	/** @var callable */
	private $restorePrefs;

	/** @var callable[] one for each call of {@see privacyAdminPageTest::store()}, in the order they were made */
	private $restoreStored = array();

	protected function _before()
	{
		e107::getPlug()->clearCache();
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getCache()->set_sys(self::KEPT_UPDATE_ANSWER, '{"status":"not needed"}', true, true);
	}

	protected function _after()
	{
		e107::getCache()->clear_sys(self::KEPT_UPDATE_ANSWER);

		foreach(array_reverse($this->restoreStored) as $restore)
		{
			$restore();
		}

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
	 * Stores the page's own preferences, the update check's, the date formats and the time zone for the children this test opens, a null value removing one, until the test is over.
	 *
	 * @param array $prefs replacing those of a site that stored none of the page's own and has the update check on
	 * @return void
	 */
	private function store(array $prefs = array())
	{
		$this->restoreStored[] = $this->withCorePrefs($prefs + self::nothingStored() + array('check_updates' => 1, 'longdate' => self::LONG_DATE, 'shortdate' => self::SHORT_DATE, 'timezone' => 'UTC'));
		e107::getConfig()->save(false, true, false);
	}

	/**
	 * @return array the core preferences as the database holds them
	 */
	private static function stored()
	{
		return self::storedPrefsArray('SitePrefs');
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
		$seed = ($post === null) ? '' : self::posting($post + array('etrigger_save' => 'update'));

		return $this->openAdminPage(self::PAGE, $query, $perms, $seed.$gate, $constants);
	}

	/**
	 * @param string $gate as {@see privacyAdminPageTest::open()}
	 * @param string $perms the administrator's permissions
	 * @return string the page that answers Test Now
	 */
	private function pressTestNow($gate, $perms = '0')
	{
		return $this->openAdminPage(self::PAGE, self::SETTINGS, $perms, self::posting(array('etrigger_test' => 'test')).$gate);
	}

	/**
	 * @param array $post
	 * @return string PHP that makes the child's request a post of these fields and its token
	 */
	private static function posting(array $post)
	{
		return '$_POST = '.var_export($post, true)." + array('e-token' => defset('e_TOKEN')); ";
	}

	/**
	 * @return string PHP giving the child a gate that holds no record and whose every request fails at the name lookup
	 */
	private static function gateFailing()
	{
		return self::gateSeedAnswering(false, 6, 'Could not resolve host: e107.org');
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
	 * @param string $id the id of a panel's table, the connectivity panel's unless named
	 * @return string[] what each line of the panel says, by the line's label
	 */
	private static function panel($page, $id = 'privacy-connectivity')
	{
		$path = self::pageXPath($page);
		$lines = array();

		foreach($path->query("//table[@id='".$id."']/tbody/tr") as $line)
		{
			$lines[self::text($path->query('td[1]', $line)->item(0))] = self::text($path->query('td[2]', $line)->item(0));
		}

		return $lines;
	}

	/**
	 * @param string $page
	 * @return DOMNodeList the buttons that test the connection
	 */
	private static function testButtons($page)
	{
		return self::pageXPath($page)->query("//form[@id='privacy-connectivity-test'][@method='post']//button[@type='submit'][@name='etrigger_test']");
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
	 * @return string[] the five facts of the site as it is stored, each under the query parameter it travels as, in the order they are sent
	 */
	private static function factsOfTheStoredSite()
	{
		$stored = self::stored();
		preg_match('/^\d+\.\d+\.\d+/', PHP_VERSION, $php);

		return array(
			'version'     => $stored['version'],
			'php_version' => $php[0],
			'theme'       => $stored['sitetheme'],
			'plugins'     => (string) count($stored['plug_installed']),
			'language'    => $stored['sitelanguage'],
		);
	}

	/**
	 * @param string[] $facts by the query parameter each travels as
	 * @return string[] the same values, by the label the survey panel gives each
	 */
	private static function labelled(array $facts)
	{
		$phrases = self::phrases();
		$labelled = array();

		foreach($facts as $name => $value)
		{
			$labelled[$phrases['LAN_PRIVACY_SURVEY_'.strtoupper($name)]] = $value;
		}

		return $labelled;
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
			'Survey'                        => array(array('privacy_tier' => 'survey'), array('privacy_tier' => 'survey') + $everythingOn),
			'Survey in another case'        => array(array('privacy_tier' => 'Survey '), array('privacy_tier' => 'survey') + $everythingOn),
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

	public function testTheFormOffersFunctionalDarkAndSurveyEachWithItsSentenceAndSaysWhatTheTierGoverns()
	{
		$this->store(array('privacy_tier' => 'p7rp', 'admin_helptip' => 1));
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
			'survey'     => $phrases['LAN_PRIVACY_TIER_SURVEY'].$phrases['LAN_PRIVACY_TIER_SURVEY_HELP'],
		), $offered);
		self::assertSame(
			array('functional' => $phrases['LAN_PRIVACY_TIER_FUNCTIONAL'], 'dark' => $phrases['LAN_PRIVACY_TIER_DARK'], 'survey' => $phrases['LAN_PRIVACY_TIER_SURVEY']),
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
		self::assertStringContainsString($phrases['LAN_PRIVACY_TIER_SURVEY_HELP'], $page);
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
			'Survey in capitals'   => array('SURVEY'),
			'Survey and a space'   => array('Survey '),
			'Survey and a letter'  => array('surveys'),
			'Dark in another case' => array('Dark'),
			'both at once'         => array('dark,functional'),
			'all three at once'    => array('functional,dark,survey'),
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

	/**
	 * @return array[] what is stored
	 */
	public function everyTier()
	{
		return array(
			'nothing stored' => array(array()),
			'Functional'     => array(array('privacy_tier' => 'functional')),
			'Dark'           => array(array('privacy_tier' => 'dark')),
			'Survey'         => array(array('privacy_tier' => 'survey')),
		);
	}

	/**
	 * @dataProvider everyTier
	 * @param array $stored
	 */
	public function testTheSurveyPanelShowsTheFiveFactsOfThisSiteWhateverTheTierAndSendsNothing(array $stored)
	{
		$this->store($stored);
		$phrases = self::phrases();
		$facts = self::factsOfTheStoredSite();

		$page = $this->open(self::SETTINGS, null, '0', array(), self::gateSeedAnswering(self::ANSWER));

		self::assertNotContains('', $facts, 'the site this test runs on has to hold every fact for the panel to show it');
		self::assertSame(self::labelled($facts), self::panel($page, 'privacy-survey'));
		self::assertSame(1, substr_count($page, '<h4>'.$phrases['LAN_PRIVACY_SURVEY'].'</h4>'));
		self::assertSame(1, substr_count($page, '<p>'.$phrases['LAN_PRIVACY_SURVEY_INTRO'].'</p>'));
		self::assertSame(array(), self::gateSeedRequests($page), 'the panel shows what would be sent and sends nothing');
	}

	public function testTheSurveyPanelShowsExactlyWhatTestNowSendsFromASurveySite()
	{
		$this->store(array('privacy_tier' => 'survey', 'update_channel' => 'preview'));

		$page = $this->pressTestNow(self::gateSeedAnswering(self::ANSWER));
		$asked = self::gateSeedRequests($page);

		self::assertCount(1, $asked);
		self::assertStringStartsWith(self::PREVIEW_RELEASES.'&', $asked[0]);

		parse_str((string) substr($asked[0], strlen(self::PREVIEW_RELEASES.'&')), $sent);

		self::assertSame(array('version', 'php_version', 'theme', 'plugins', 'language'), array_keys($sent));
		self::assertSame(self::panel($page, 'privacy-survey'), self::labelled($sent), 'the page has to show the administrator the very values the request carried');
		self::assertSame(self::factsOfTheStoredSite(), $sent);
	}

	public function testTheSurveyPanelWritesAFactAsTextWhateverItHolds()
	{
		$this->store();
		$theme = "<script>p7rp</script> & 'co'";

		$page = $this->open(self::SETTINGS, null, '0', array(), self::gateSeedAnswering(self::ANSWER, 0, '', array('theme' => $theme)));

		self::assertSame(self::labelled(array('theme' => $theme)), self::panel($page, 'privacy-survey'));
		self::assertStringContainsString("<td>&lt;script&gt;p7rp&lt;/script&gt; &amp; 'co'</td>", $page);
		self::assertStringNotContainsString('<script>p7rp', $page);
	}

	/**
	 * @return array[] what is stored, then whether the survey panel says the facts go only with an update check somebody asks for
	 */
	public function whereTheSurveyIsSentOnlyWhenAsked()
	{
		return array(
			'Survey, the update check off'             => array(array('privacy_tier' => 'survey', 'check_updates' => 0), true),
			'Survey, the update check unstored'        => array(array('privacy_tier' => 'survey', 'check_updates' => null), true),
			'Survey in another case, the check off'    => array(array('privacy_tier' => ' Survey ', 'check_updates' => 0), true),
			'Survey, the update check on'              => array(array('privacy_tier' => 'survey', 'check_updates' => 1), false),
			'Functional, the update check off'         => array(array('privacy_tier' => 'functional', 'check_updates' => 0), false),
			'Dark, the update check off'               => array(array('privacy_tier' => 'dark', 'check_updates' => 0), false),
			'nothing stored but the update check, off' => array(array('check_updates' => 0), false),
		);
	}

	/**
	 * @dataProvider whereTheSurveyIsSentOnlyWhenAsked
	 * @param array $stored
	 * @param bool $said
	 */
	public function testTheSurveyPanelSaysSoWhereASurveySiteSendsOnlyWithAnUpdateCheckSomebodyAsksFor(array $stored, $said)
	{
		$this->store($stored);
		$phrases = self::phrases();

		$path = self::pageXPath($this->open(self::SETTINGS, null, '0', array(), self::gateSeedAnswering(self::ANSWER)));
		$paragraphs = $path->query("//p[contains(., ".var_export($phrases['LAN_PRIVACY_SURVEY_ONLY_WHEN_ASKED'], true).")]");

		self::assertSame($said ? 1 : 0, $paragraphs->length);
		self::assertSame(5, $path->query("//table[@id='privacy-survey']/tbody/tr")->length, 'the panel shows the facts whether or not it says this');

		if($said)
		{
			self::assertSame($phrases['LAN_PRIVACY_SURVEY_ONLY_WHEN_ASKED'].' '.str_replace(array('[', ']'), '', $phrases['LAN_PRIVACY_SET_IN_PREFERENCES']), self::text($paragraphs->item(0)));
			self::assertSame(e_ADMIN_ABS.'prefs.php#nav-core-prefs-advanced', $path->query('a', $paragraphs->item(0))->item(0)->getAttribute('href'));
		}
	}

	/**
	 * @return array[] what is stored, then whether the page offers to test the connection
	 */
	public function whereTestNowIsOffered()
	{
		return array(
			'nothing stored'                 => array(array(), true),
			'Functional'                     => array(array('privacy_tier' => 'functional'), true),
			'Survey'                         => array(array('privacy_tier' => 'survey'), true),
			'a tier nobody knows'            => array(array('privacy_tier' => 'p7rp'), true),
			'the update check switched off'  => array(array('check_updates' => 0), true),
			'Dark'                           => array(array('privacy_tier' => 'dark'), false),
			'Dark in another case'           => array(array('privacy_tier' => ' DARK '), false),
		);
	}

	/**
	 * @dataProvider whereTestNowIsOffered
	 * @param array $stored
	 * @param bool $offered
	 */
	public function testTestNowIsOfferedWhileTheTierPermitsTheUpdateCheck(array $stored, $offered)
	{
		$this->store($stored);
		$phrases = self::phrases();

		$page = $this->open(self::SETTINGS, null, '0', array(), self::gateHolding(array()));
		$buttons = self::testButtons($page);

		self::assertSame($offered ? 1 : 0, $buttons->length);
		self::assertSame($offered ? 1 : 0, substr_count($page, $phrases['LAN_PRIVACY_CONNECTIVITY_TEST_HELP']));
		self::assertCount(2, self::panel($page), 'the panel says what is on record whether or not it offers the test');

		if($offered)
		{
			self::assertSame($phrases['LAN_PRIVACY_CONNECTIVITY_TEST'], self::text($buttons->item(0)));
			self::assertSame($phrases['LAN_PRIVACY_CONNECTIVITY_TEST'].' '.$phrases['LAN_PRIVACY_CONNECTIVITY_TEST_HELP'], self::text($buttons->item(0)->parentNode));
		}
	}

	/**
	 * @return array[] what is stored, then the address Test Now asks for
	 */
	public function whatTestNowAsksFor()
	{
		return array(
			'the stable channel'            => array(array('update_channel' => 'stable'), self::STABLE_RELEASES),
			'the preview channel'           => array(array('update_channel' => 'preview'), self::PREVIEW_RELEASES),
			'the update check switched off' => array(array('update_channel' => 'stable', 'check_updates' => 0), self::STABLE_RELEASES),
		);
	}

	/**
	 * @dataProvider whatTestNowAsksFor
	 * @param array $stored
	 * @param string $address
	 */
	public function testTestNowAsksE107OrgForTheUpdateCheckOnceAndConfirmsTheConnection(array $stored, $address)
	{
		$this->store($stored);
		$phrases = self::phrases();

		$page = $this->pressTestNow(self::gateSeedAnswering(self::ANSWER));
		$panel = self::panel($page);

		self::assertSame(array($address), self::gateSeedRequests($page));
		self::assertSame(1, substr_count($page, $phrases['LAN_PRIVACY_CONNECTION_CONFIRMED']));
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_TEST_FAILED'], $page);
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_BLOCKED'], $page);
		self::assertNotSame($phrases['LAN_PRIVACY_NONE_RECORDED'], $panel[$phrases['LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS']]);
		self::assertStringStartsWith($phrases['LAN_PRIVACY_UPDATE_CHECK_LABEL'], $panel[$phrases['LAN_PRIVACY_LAST_ATTEMPT']]);
		self::assertStringEndsWith($phrases['LAN_PRIVACY_ATTEMPT_SUCCEEDED'], $panel[$phrases['LAN_PRIVACY_LAST_ATTEMPT']]);
	}

	/**
	 * @return array[] the cURL error number and the error text the transport reports, then the key of the phrase that words the failure and the status that phrase shows
	 */
	public function howARequestFails()
	{
		return array(
			'at the name lookup'       => array(6, 'Could not resolve host: e107.org', 'LAN_PRIVACY_REASON_DNS', ''),
			'at the connection'        => array(7, 'Failed to connect to e107.org port 443', 'LAN_PRIVACY_REASON_CONNECT', ''),
			'by running out of time'   => array(28, 'Operation timed out', 'LAN_PRIVACY_REASON_TIMEOUT', ''),
			'at the secure connection' => array(60, 'SSL certificate problem', 'LAN_PRIVACY_REASON_TLS', ''),
			'with a server error'      => array(0, 'HTTP 503 answer from: '.self::STABLE_RELEASES, 'LAN_PRIVACY_REASON_HTTP', '503'),
			'with an empty answer'     => array(0, 'Empty answer from: '.self::STABLE_RELEASES, 'LAN_PRIVACY_REASON_EMPTY', ''),
			'with nothing known of it' => array(0, 'p7rp', 'LAN_PRIVACY_REASON_FAILED', ''),
		);
	}

	/**
	 * @dataProvider howARequestFails
	 * @param int $code
	 * @param string $message
	 * @param string $reason
	 * @param string $status
	 */
	public function testTestNowSaysWhyTheRequestFailed($code, $message, $reason, $status)
	{
		$this->store(array('update_channel' => 'stable'));
		$phrases = self::phrases();
		$worded = str_replace('[x]', $status, $phrases[$reason]);

		$page = $this->pressTestNow(self::gateSeedAnswering(false, $code, $message));
		$panel = self::panel($page);

		self::assertSame(array(self::STABLE_RELEASES), self::gateSeedRequests($page));
		self::assertSame(1, substr_count($page, $phrases['LAN_PRIVACY_CONNECTION_TEST_FAILED'].' '.$worded));
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_CONFIRMED'], $page);
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_BLOCKED'], $page);
		self::assertSame($phrases['LAN_PRIVACY_NONE_RECORDED'], $panel[$phrases['LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS']]);
		self::assertStringStartsWith($phrases['LAN_PRIVACY_UPDATE_CHECK_LABEL'], $panel[$phrases['LAN_PRIVACY_LAST_ATTEMPT']]);
		self::assertStringEndsWith($phrases['LAN_PRIVACY_ATTEMPT_FAILED'].' '.$worded, $panel[$phrases['LAN_PRIVACY_LAST_ATTEMPT']]);
	}

	public function testInDarkTestNowIsRefusedAsksNothingAndRecordsNothing()
	{
		$this->store(array('privacy_tier' => 'dark'));
		$phrases = self::phrases();
		$refusal = self::englishPhrases('admin/lan_admin.php')['ADLAN_PRIVACY_TIER_DARK_NO_CONTACT'];

		$looked = $this->open(self::SETTINGS, null, '0', array(), self::gateSeedAnswering(self::ANSWER));
		$page = $this->pressTestNow(self::gateSeedAnswering(self::ANSWER));

		self::assertStringNotContainsString($refusal, $looked);
		self::assertSame(1, substr_count($page, $refusal));
		self::assertSame(array(), self::gateSeedRequests($page));
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_CONFIRMED'], $page);
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_TEST_FAILED'], $page);
		self::assertSame(array(
			$phrases['LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS'] => $phrases['LAN_PRIVACY_NONE_RECORDED'],
			$phrases['LAN_PRIVACY_LAST_ATTEMPT']              => $phrases['LAN_PRIVACY_NONE_RECORDED'],
		), self::panel($page));
	}

	/**
	 * @return array[] the tier stored before the save, then the seed of the child's gate, then what the save says of its test: the key of the sentence, the key of the reason that follows it (null for none) and the status that reason shows
	 */
	public function savesThatChangeTheTierToOneThatPermitsContact()
	{
		return array(
			'from Dark, e107.org answering'               => array('dark', self::gateSeedAnswering(self::ANSWER), 'LAN_PRIVACY_CONNECTION_CONFIRMED', null, ''),
			'from Dark, e107.org out of reach'            => array('dark', self::gateFailing(), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_DNS', ''),
			'from Dark, the request running out of time'  => array('dark', self::gateSeedAnswering(false, 28, 'Operation timed out'), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_TIMEOUT', ''),
			'from Dark, no connection opening'            => array('dark', self::gateSeedAnswering(false, 7, 'Failed to connect to e107.org port 443'), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_CONNECT', ''),
			'from Dark, the secure connection failing'    => array('dark', self::gateSeedAnswering(false, 60, 'SSL certificate problem'), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_TLS', ''),
			'from Dark, e107.org answering with an error' => array('dark', self::gateSeedAnswering(false, 0, 'HTTP 503 answer from: '.self::STABLE_RELEASES), 'LAN_PRIVACY_CONNECTION_TEST_FAILED', 'LAN_PRIVACY_REASON_HTTP', '503'),
			'from Dark, e107.org answering with nothing'  => array('dark', self::gateSeedAnswering(false, 0, 'Empty answer from: '.self::STABLE_RELEASES), 'LAN_PRIVACY_CONNECTION_TEST_FAILED', 'LAN_PRIVACY_REASON_EMPTY', ''),
			'from Dark, a failure nothing is known of'    => array('dark', self::gateSeedAnswering(false, 0, 'p7rp'), 'LAN_PRIVACY_CONNECTION_TEST_FAILED', 'LAN_PRIVACY_REASON_FAILED', ''),
			'from Survey, e107.org out of reach'          => array('survey', self::gateFailing(), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_DNS', ''),
		);
	}

	/**
	 * @dataProvider savesThatChangeTheTierToOneThatPermitsContact
	 * @param string $before
	 * @param string $gate
	 * @param string $said
	 * @param string|null $reason
	 * @param string $status
	 */
	public function testSavingATierThatPermitsContactInPlaceOfAnotherTestsTheConnectionAndKeepsTheChoice($before, $gate, $said, $reason, $status)
	{
		$this->store(array('privacy_tier' => $before, 'update_channel' => 'stable', 'check_updates' => 0));
		$phrases = self::phrases();
		$sentences = array('LAN_PRIVACY_CONNECTION_CONFIRMED', 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_CONNECTION_TEST_FAILED');

		$page = $this->open(self::SETTINGS, array('privacy_tier' => 'functional'), '0', array(), $gate);

		self::assertSame(array(self::STABLE_RELEASES), self::gateSeedRequests($page));
		self::assertSame(1, substr_count($page, $phrases[$said].(($reason === null) ? '' : ' '.str_replace('[x]', $status, $phrases[$reason]))));

		foreach(array_diff($sentences, array($said)) as $other)
		{
			self::assertStringNotContainsString($phrases[$other], $page, $other);
		}

		self::assertStringContainsString(self::englishPhrases('admin/lan_admin.php')['LAN_SETSAVED'], $page, 'whatever the test finds, the page says the settings are saved');
		self::assertSame('functional', self::stored()['privacy_tier']);
		self::assertSame(1, self::testButtons($page)->length, 'the page a save answers with offers the test the tier now permits');
	}

	/**
	 * @return array[] the tier stored before the save, null for none, then the seed of the child's gate, then the key of the sentence the save says of its test and the key of the reason that follows it, null for none
	 */
	public function savesOfSurveyInPlaceOfAnotherTier()
	{
		return array(
			'over Functional, e107.org answering'   => array('functional', self::gateSeedAnswering(self::ANSWER), 'LAN_PRIVACY_CONNECTION_CONFIRMED', null),
			'over nothing stored'                   => array(null, self::gateSeedAnswering(self::ANSWER), 'LAN_PRIVACY_CONNECTION_CONFIRMED', null),
			'over Dark, e107.org out of reach'      => array('dark', self::gateFailing(), 'LAN_PRIVACY_CONNECTION_BLOCKED', 'LAN_PRIVACY_REASON_DNS'),
		);
	}

	/**
	 * @dataProvider savesOfSurveyInPlaceOfAnotherTier
	 * @param string|null $before
	 * @param string $gate
	 * @param string $said
	 * @param string|null $reason
	 */
	public function testSavingSurveyInPlaceOfAnotherTierStoresItAndMakesOneUpdateCheckThatCarriesTheFacts($before, $gate, $said, $reason)
	{
		$this->store(array('privacy_tier' => $before, 'update_channel' => 'stable', 'check_updates' => 0));
		$phrases = self::phrases();

		$page = $this->open(self::SETTINGS, array('privacy_tier' => 'survey'), '0', array(), $gate);
		$asked = self::gateSeedRequests($page);

		self::assertSame(array('privacy_tier' => 'survey'), array_intersect_key(self::stored(), array('privacy_tier' => '')));
		self::assertSame(array(self::STABLE_RELEASES.'?'.http_build_query(self::factsOfTheStoredSite(), '', '&')), $asked);
		self::assertSame(1, substr_count($page, $phrases[$said].(($reason === null) ? '' : ' '.$phrases[$reason])));
		self::assertSame('survey', $this->untouchedSubmission($page, 'privacy_tier')['privacy_tier'], 'the page a save answers with has to show Survey chosen, so that saving it again keeps it');
	}

	/**
	 * @return array the record of a run of failed update checks eight days long
	 */
	private static function aWeekOfFailures()
	{
		return self::gateRecord(time() - 60, 'dns', 0, time() - 8 * 86400);
	}

	/**
	 * @param string $gate the seed of the child's gate
	 * @param array|null $record what is on record of the update check, null for {@see privacyAdminPageTest::aWeekOfFailures()}
	 * @return string PHP that also leaves the child the admin home's notice of a Survey outage and that record
	 */
	private static function withAnOutageNoticed($gate, $record = null)
	{
		return $gate
			.self::gateSeedHolding(array('update-check' => ($record === null) ? self::aWeekOfFailures() : $record))
			.'eHelper::addSystemNotification('.var_export(Notices::SURVEY_OUTAGE, true).', "p7rp-outage-noticed"); ';
	}

	/**
	 * @return array[] the stored tier, then what is on record of the update check, then whether the page still shows the notice once opened
	 */
	public function sitesWhoseOutageWasNoticedBeforeThePageIsOpened()
	{
		return array(
			'Survey, still failing'                  => array('survey', self::aWeekOfFailures(), true),
			'Survey, the update check has succeeded' => array('survey', self::gateRecord(time() - 60), false),
			'no longer Survey, still failing'        => array('functional', self::aWeekOfFailures(), false),
		);
	}

	/**
	 * @dataProvider sitesWhoseOutageWasNoticedBeforeThePageIsOpened
	 * @param string $tier
	 * @param array $record
	 * @param bool $shown
	 */
	public function testOpeningThePageTakesBackAnOutageNoticeThatIsNoLongerTrue($tier, $record, $shown)
	{
		$this->store(array('privacy_tier' => $tier));

		foreach(array(self::SETTINGS, self::CONTACTS) as $query)
		{
			$page = $this->open($query, null, '0', array(), self::withAnOutageNoticed(self::gateSeedAnswering(self::ANSWER), $record));

			self::assertSame($shown, strpos($page, 'p7rp-outage-noticed') !== false, $query);
			self::assertSame(array(), self::gateSeedRequests($page), 'opening the page asks e107.org nothing');
		}
	}

	/**
	 * @return array[] the tier the save posts, then the seed of the child's gate, then whether the page that answers still shows the notice
	 */
	public function savesOfASurveySiteWhoseOutageWasNoticed()
	{
		return array(
			'Dark'                                 => array('dark', self::gateSeedAnswering(self::ANSWER), false),
			'Functional, e107.org out of reach'    => array('functional', self::gateFailing(), false),
			'Functional, e107.org answering'       => array('functional', self::gateSeedAnswering(self::ANSWER), false),
			'Survey again, nothing changed'        => array('survey', self::gateSeedAnswering(self::ANSWER), true),
		);
	}

	/**
	 * @dataProvider savesOfASurveySiteWhoseOutageWasNoticed
	 * @param string $saved
	 * @param string $gate
	 * @param bool $shown
	 */
	public function testASaveThatLeavesSurveyTakesTheOutageNoticeBack($saved, $gate, $shown)
	{
		$this->store(array('privacy_tier' => 'survey'));

		$page = $this->open(self::SETTINGS, array('privacy_tier' => $saved), '0', array(), self::withAnOutageNoticed($gate));

		self::assertSame($saved, self::stored()['privacy_tier']);
		self::assertSame($shown, strpos($page, 'p7rp-outage-noticed') !== false);
	}

	/**
	 * @return array[] the seed of the child's gate, then whether the page that answers Test Now still shows the notice
	 */
	public function pressesOfTestNowOnASurveySiteWhoseOutageWasNoticed()
	{
		return array(
			'e107.org answering'    => array(self::gateSeedAnswering(self::ANSWER), false),
			'e107.org out of reach' => array(self::gateFailing(), true),
		);
	}

	/**
	 * @dataProvider pressesOfTestNowOnASurveySiteWhoseOutageWasNoticed
	 * @param string $gate
	 * @param bool $shown
	 */
	public function testATestNowThatSucceedsTakesTheOutageNoticeBack($gate, $shown)
	{
		$this->store(array('privacy_tier' => 'survey'));

		$page = $this->pressTestNow(self::withAnOutageNoticed($gate));

		self::assertSame($shown, strpos($page, 'p7rp-outage-noticed') !== false);
	}

	public function testAnUntouchedSaveOfASurveySiteKeepsSurvey()
	{
		$this->store(array('privacy_tier' => 'survey'));

		$form = $this->untouchedSubmission($this->open(self::SETTINGS), 'privacy_tier');
		$page = $this->open(self::SETTINGS, array_diff_key($form, array('e-token' => '')), '0', array(), self::gateSeedAnswering(self::ANSWER));

		self::assertSame('survey', $form['privacy_tier']);
		self::assertSame('survey', self::stored()['privacy_tier']);
		self::assertStringContainsString(self::englishPhrases('admin/lan_admin.php')['LAN_SETSAVED'], $page);
		self::assertSame(array(), self::gateSeedRequests($page), 'a save that leaves the tier as it was tests nothing');
	}

	/**
	 * @return array[] the tier stored before the save, null for none, then the tier the save posts
	 */
	public function savesThatTestNothing()
	{
		return array(
			'Functional over nothing stored'       => array(null, 'functional'),
			'Functional over Functional'           => array('functional', 'functional'),
			'Functional over a tier nobody knows'  => array('p7rp', 'functional'),
			'Dark over Functional'                 => array('functional', 'dark'),
			'Dark over nothing stored'             => array(null, 'dark'),
			'Dark over Dark'                       => array('dark', 'dark'),
			'Dark over Dark in another case'       => array(' DARK ', 'dark'),
			'Dark over Survey'                     => array('survey', 'dark'),
			'Survey over Survey'                   => array('survey', 'survey'),
			'Survey over Survey in another case'   => array('Survey ', 'survey'),
		);
	}

	/**
	 * @dataProvider savesThatTestNothing
	 * @param string|null $before
	 * @param string $saved
	 */
	public function testASaveThatLeavesTheTierOrSavesDarkTestsNothing($before, $saved)
	{
		$this->store(array('privacy_tier' => $before, 'privacy_news_feed' => 1));
		$phrases = self::phrases();

		$page = $this->open(self::SETTINGS, array('privacy_tier' => $saved, 'privacy_news_feed' => '0'), '0', array(), self::gateSeedAnswering(self::ANSWER));
		$after = self::stored();

		self::assertSame(array(), self::gateSeedRequests($page));
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_CONFIRMED'], $page);
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_BLOCKED'], $page);
		self::assertSame($saved, $after['privacy_tier']);
		self::assertEquals(0, $after['privacy_news_feed'], 'the save has to have stored what it posted for the test to say anything');
	}

	/**
	 * @dataProvider tiersThePageDoesNotOffer
	 * @param mixed $tier
	 */
	public function testARefusedSaveTestsNothing($tier)
	{
		$this->store(array('privacy_tier' => 'dark'));
		$phrases = self::phrases();

		$post = array('privacy_news_feed' => '0') + (($tier === null) ? array() : array('privacy_tier' => $tier));

		$page = $this->open(self::SETTINGS, $post, '0', array(), self::gateSeedAnswering(self::ANSWER));

		self::assertStringContainsString($phrases['LAN_PRIVACY_TIER_REFUSED'], $page);
		self::assertSame(array(), self::gateSeedRequests($page));
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_CONFIRMED'], $page);
		self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_BLOCKED'], $page);
		self::assertSame('dark', self::stored()['privacy_tier']);
	}

	public function testAnAdministratorWithoutThePreferencesPermissionTestsNothing()
	{
		$this->store(array('privacy_tier' => 'dark'));
		$phrases = self::phrases();

		include_once(e_HANDLER.'user_handler.php');
		$permissions = new e_userperms();
		$others = implode('.', array_diff(array_keys($permissions->getPermList('core')), array('1'))).'.';

		$saved = $this->open(self::SETTINGS, array('privacy_tier' => 'functional'), $others, array(), self::gateSeedAnswering(self::ANSWER));

		$this->store();
		$pressed = $this->pressTestNow(self::gateSeedAnswering(self::ANSWER), $others);

		foreach(array($saved, $pressed) as $page)
		{
			self::assertSame(array(), self::gateSeedRequests($page));
			self::assertStringNotContainsString($phrases['LAN_PRIVACY_CONNECTION_CONFIRMED'], $page);
		}
	}
}
