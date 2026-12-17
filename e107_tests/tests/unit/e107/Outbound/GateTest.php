<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * The gate: nothing passes in Dark, the other tiers request the addresses e107 always requested, without cookies, each request leaves a record of how it went, and a switch stops what e107 would ask unprompted and nothing else.
 */
class GateTest extends \Test\Unit
{
	use \Test\GateDouble;

	/** @var \e_pref */
	private $config;

	protected function _before()
	{
		$this->config = new \e_pref('e107_tests_gate');
	}

	protected function _after()
	{
		$this->removeGate();
	}

	/**
	 * @return string[] the endpoints the catalogue keeps an address for
	 */
	private static function addressed()
	{
		$endpoints = new Endpoints();

		return array_values(array_filter($endpoints->ids(), array($endpoints, 'keepsAddress')));
	}

	/**
	 * @return string[] the endpoints whose transport keeps its own address
	 */
	private static function unaddressed()
	{
		$endpoints = new Endpoints();

		return array_values(array_diff($endpoints->ids(), self::addressed()));
	}

	/**
	 * @param Gate $gate
	 * @return string[] the endpoints the gate lets e107 contact unprompted
	 */
	private static function unprompted(Gate $gate)
	{
		$endpoints = new Endpoints();

		return array_values(array_filter($endpoints->ids(), array($gate, 'permitsUnprompted')));
	}

	/**
	 * @param string|null $tier null for a site that stores none
	 * @param \e_file $transport
	 * @return Gate
	 */
	private function gateIn($tier, \e_file $transport)
	{
		$this->config->set('privacy_tier', $tier);

		return $this->gate($this->config, $transport);
	}

	public function testTheGateGivesTheTierAsThePrefReadsAtEachCall()
	{
		$gate = $this->gate($this->config, $this->gateTransportNeverAsked());

		self::assertSame('functional', $gate->tier()->name(), 'a site that never stored a tier is Functional');

		foreach(array('dark', 'survey', 'functional') as $tier)
		{
			$this->config->set('privacy_tier', $tier);

			self::assertSame($tier, $gate->tier()->name());
		}
	}

	public function testAGateBuiltUnderFunctionalRefusesOnceThePrefSaysDarkAndPermitsAgainOnceItDoesNot()
	{
		$gate = $this->gate($this->config, $this->gateTransport('<e107/>'));

		self::assertTrue($gate->permits('update-check'), 'a site that never stored a tier is Functional');
		self::assertTrue($gate->request('update-check')->succeeded());
		self::assertCount(1, $this->gateRequests);

		$this->config->set('privacy_tier', 'dark');

		self::assertFalse($gate->permits('update-check'));
		self::assertTrue($gate->request('update-check')->refused());
		self::assertCount(1, $this->gateRequests, 'the same gate has to stop asking once the tier is saved as Dark');

		$this->config->set('privacy_tier', 'survey');

		self::assertTrue($gate->permits('update-check'));
		self::assertTrue($gate->request('update-check')->succeeded());
		self::assertCount(2, $this->gateRequests);
	}

	public function testDarkCallsNoTransportAndRecordsNothingForAnyEndpoint()
	{
		$gate = $this->gateIn('Dark', $this->gateTransport('<e107/>'));
		$carried = 0;

		foreach(array_merge(self::addressed(), self::unaddressed()) as $endpoint)
		{
			self::assertFalse($gate->permits($endpoint), $endpoint);

			$answer = in_array($endpoint, self::addressed(), true) ? $gate->request($endpoint) : $gate->requestAt($endpoint, 'https://e107.org/'.$endpoint);

			self::assertTrue($answer->refused(), $endpoint);
			self::assertFalse($answer->succeeded(), $endpoint);
			self::assertSame('', $answer->body(), $endpoint);
			self::assertSame('tier', $answer->reason(), $endpoint);
			self::assertSame('', $answer->detail(), $endpoint);

			self::assertFalse($gate->attempt($endpoint, function () use (&$carried)
			{
				$carried++;

				return true;
			}), $endpoint);
		}

		self::assertSame(array(), $this->gateRequests);
		self::assertSame(0, $carried);
		self::assertSame(array(), $this->gateRecordFiles());
	}

	/**
	 * @return array
	 */
	public function carriedRequests()
	{
		return array(
			'the stable update check'  => array('update-check', array(), 10, 'https://e107.org/releases.php'),
			'the preview update check' => array('update-check', array('channel' => 'preview'), 10, 'https://e107.org/releases.php?channel=preview'),
			'the news feed'            => array('news-feed', array(), 3, 'https://e107.org/adminfeed'),
			'the plugin feed'          => array('plugin-feed', array('limit' => 3, 'type' => 'plugin'), 3, 'https://e107.org/feed/?limit=3&type=plugin'),
			'the theme feed'           => array('theme-feed', array('limit' => 3, 'type' => 'theme'), 3, 'https://e107.org/feed/?limit=3&type=theme'),
			'the language pack list'   => array('language-pack-list', array('ver' => '2.4.0'), 10, 'https://e107.org/languagepacks.xml?ver=2.4.0'),
		);
	}

	/**
	 * @dataProvider carriedRequests
	 * @param string $endpoint
	 * @param array $query
	 * @param int $timeout
	 * @param string $address
	 */
	public function testFunctionalRequestsTheAddressE107AlwaysRequestedWithoutCookies($endpoint, array $query, $timeout, $address)
	{
		$gate = $this->gateIn('functional', $this->gateTransport('<e107/>'));

		$answer = $gate->request($endpoint, $query, $timeout);

		self::assertTrue($answer->succeeded());
		self::assertSame('<e107/>', $answer->body());
		self::assertSame(array(array($address, array('timeout' => $timeout, 'cookies' => false))), $this->gateRequests);
		self::assertTrue($this->gateAttempts()->last($endpoint)['succeeded']);
	}

	/**
	 * Stores what the five facts are read from, a checkout's version and a language of two words among them.
	 *
	 * @return void
	 */
	private function storeTheSurveysFacts()
	{
		$this->config->set('version', '2.4.0 (git)');
		$this->config->set('sitetheme', 'bootstrap5');
		$this->config->set('plug_installed', array('news' => '1.0', 'forum' => '2.1', 'p7rp' => '0.1'));
		$this->config->set('sitelanguage', 'Spanish Latin');
	}

	/**
	 * @return array[] the update check's own query, then the address it asks in Functional, then the one it asks in Survey on PHP 8.3.6
	 */
	public function updateChecks()
	{
		$facts = 'version=2.4.0+%28git%29&php_version=8.3.6&theme=bootstrap5&plugins=3&language=Spanish+Latin';

		return array(
			'the stable channel'      => array(array(), 'https://e107.org/releases.php', 'https://e107.org/releases.php?'.$facts),
			'the preview channel'     => array(array('channel' => 'preview'), 'https://e107.org/releases.php?channel=preview', 'https://e107.org/releases.php?channel=preview&'.$facts),
			'a key of the caller\'s' => array(array('theme' => 'p7rp'), 'https://e107.org/releases.php?theme=p7rp', 'https://e107.org/releases.php?theme=p7rp&version=2.4.0+%28git%29&php_version=8.3.6&plugins=3&language=Spanish+Latin'),
		);
	}

	/**
	 * @dataProvider updateChecks
	 * @param array $query
	 * @param string $plain
	 * @param string $withFacts
	 */
	public function testTheUpdateCheckCarriesTheFiveFactsAfterItsOwnQueryInSurveyAndInNoOtherTier(array $query, $plain, $withFacts)
	{
		$this->storeTheSurveysFacts();
		$gate = $this->gate($this->config, $this->gateTransport('<e107/>'), array(), new SurveyFacts($this->config, '8.3.6-1ubuntu1'));

		foreach(array('functional', 'survey', ' Survey ', null, 'survey', 'dark') as $tier)
		{
			$this->config->set('privacy_tier', $tier);
			$gate->request('update-check', $query);
		}

		self::assertSame(array($plain, $withFacts, $withFacts, $plain, $withFacts), array_column($this->gateRequests, 0), 'one gate has to follow the tier from request to request, and ask nothing in Dark');
	}

	public function testTheFactsSentAreThoseOfTheSiteAsItStandsAtTheRequest()
	{
		$this->storeTheSurveysFacts();
		$gate = $this->gateIn('survey', $this->gateTransport('<e107/>'));

		$gate->request('update-check');
		$this->config->set('sitetheme', 'voux');
		$gate->request('update-check');

		self::assertStringContainsString('&theme=bootstrap5&', $this->gateRequests[0][0]);
		self::assertStringContainsString('&theme=voux&', $this->gateRequests[1][0]);
	}

	public function testOnlyAnUpdateCheckInSurveyAsksForTheFacts()
	{
		$asked = 0;
		$facts = $this->make('e107\Outbound\SurveyFacts', array('all' => function () use (&$asked)
		{
			$asked++;

			return array('version' => 'p7rp');
		}));
		$gate = $this->gate($this->config, $this->gateTransport('<e107/>'), array(), $facts);
		$others = array_values(array_diff(self::addressed(), array('update-check')));

		foreach(array('survey', 'functional', 'dark') as $tier)
		{
			$this->config->set('privacy_tier', $tier);

			foreach($others as $endpoint)
			{
				$gate->request($endpoint, array('limit' => 3));
			}

			foreach(self::unaddressed() as $endpoint)
			{
				$gate->requestAt($endpoint, 'https://e107.org/xservice');
			}

			foreach(array_merge(self::addressed(), self::unaddressed()) as $endpoint)
			{
				$gate->attempt($endpoint, function ()
				{
					return true;
				});
			}
		}

		self::assertSame(0, $asked, 'no request but the update check, and no attempt, may ask for the facts');
		self::assertNotEmpty($this->gateRequests);

		self::assertStringNotContainsString('p7rp', implode(' ', array_column($this->gateRequests, 0)));

		$this->config->set('privacy_tier', 'functional');
		$gate->request('update-check');
		$this->config->set('privacy_tier', 'dark');
		$gate->request('update-check');

		self::assertSame(0, $asked, 'an update check outside Survey may not ask for the facts');

		$this->config->set('privacy_tier', 'survey');
		$gate->request('update-check');

		self::assertSame(1, $asked);
		self::assertSame('https://e107.org/releases.php?version=p7rp', $this->gateRequests[count($this->gateRequests) - 1][0], 'the gate sends what its facts object gives, whatever that is');
	}

	/**
	 * @dataProvider tiers
	 * @param string $tier
	 */
	public function testTheGateHandsOutTheFactsItWouldSendWhateverTheTierAndAsksNothing($tier)
	{
		$this->storeTheSurveysFacts();
		$facts = new SurveyFacts($this->config, '8.3.6');
		$gate = $this->gate($this->config, $this->gateTransportNeverAsked(), array(), $facts);
		$this->config->set('privacy_tier', $tier);

		self::assertSame($facts->all(), $gate->surveyFacts());
		self::assertSame('2.4.0 (git)', $gate->surveyFacts()['version']);
	}

	public function testTheTimeoutIsTenSecondsUnlessTheCallerNamesOne()
	{
		$gate = $this->gateIn('functional', $this->gateTransport('<e107/>'));

		$gate->request('update-check');
		$gate->requestAt('addon-catalogue', 'https://e107.org/xservice?action=getList');

		self::assertSame(10, $this->gateRequests[0][1]['timeout']);
		self::assertSame(10, $this->gateRequests[1][1]['timeout']);
	}

	public function testAnAddressTheCallerBuiltIsRequestedAsItStandsWithoutCookiesAndRecordedUnderItsEndpoint()
	{
		$gate = $this->gateIn('functional', $this->gateTransport('<e107/>'));

		$answer = $gate->requestAt('addon-catalogue', 'https://e107.org/xservice?type=plugin&action=getList&limit=200&from=0', 7);

		self::assertTrue($answer->succeeded());
		self::assertSame('<e107/>', $answer->body());
		self::assertSame(array(array('https://e107.org/xservice?type=plugin&action=getList&limit=200&from=0', array('timeout' => 7, 'cookies' => false))), $this->gateRequests);
		self::assertSame(array('outbound_addon_catalogue.php'), $this->gateRecordFiles());
		self::assertTrue($this->gateAttempts()->last('addon-catalogue')['succeeded']);
	}

	/**
	 * @return array
	 */
	public function transportStates()
	{
		return array(
			'an answer with a body'               => array('<e107/>', null, '', ''),
			'the proxy name did not resolve'      => array(false, 5, 'Curl error: 5, Could not resolve proxy', 'dns'),
			'cURL could not resolve the name'     => array(false, 6, 'Curl error: 6, Could not resolve host', 'dns'),
			'nothing accepted the connection'     => array(false, 7, 'Curl error: 7, Failed to connect', 'connect'),
			'the answer took too long'            => array(false, 28, 'Curl error: 28, Operation timed out', 'timeout'),
			'the handshake failed'                => array(false, 35, 'Curl error: 35, SSL connect error', 'tls'),
			'the certificate was not trusted'     => array(false, 60, 'Curl error: 60, SSL certificate problem', 'tls'),
			'the connection dropped'              => array(false, 56, 'Curl error: 56, Recv failure', 'failed'),
			'a failure nobody explained'          => array(false, null, '', 'failed'),
			'an empty answer nobody explained'    => array('', null, '', 'failed'),
			'a failure explained in other words'  => array(false, null, 'Unable to fetch remote file: https://e107.org/releases.php', 'failed'),
		);
	}

	/**
	 * @dataProvider transportStates
	 * @param mixed $body
	 * @param int|null $code
	 * @param string $message
	 * @param string $reason
	 */
	public function testTheReasonIsReadFromWhatTheTransportReports($body, $code, $message, $reason)
	{
		$gate = $this->gateIn('functional', $this->gateTransport($body, $code, $message));

		$answer = $gate->request('update-check');
		$last = $this->gateAttempts()->last('update-check');

		self::assertSame($reason, $answer->reason());
		self::assertSame(($reason === '') ? '' : $message, $answer->detail());
		self::assertSame($reason === '', $answer->succeeded());
		self::assertFalse($answer->refused());
		self::assertSame(is_string($body) ? $body : '', $answer->body());
		self::assertSame($reason === '', $last['succeeded']);
		self::assertSame($reason, $last['reason']);
	}

	/**
	 * @param int $status
	 * @param string $body
	 * @return \e_file one whose request ends as the real transport ends a final hop with that status and body
	 */
	private function transportAnswering($status, $body)
	{
		$transport = null;
		$report = \Closure::bind(static function ($transport, $address) use ($status, $body)
		{
			$transport->recordOutboundAnswer($address, $status, $body);
		}, null, 'e_file');

		$transport = $this->construct('e_file', array(), array(
			'getRemoteContent' => function ($address) use (&$transport, $report, $body)
			{
				$report($transport, $address);

				return $body;
			},
		));

		return $transport;
	}

	/**
	 * @return array
	 */
	public function finalHops()
	{
		return array(
			'not found'         => array(404, '<html>Not Found</html>', 'http-404'),
			'a server error'    => array(503, 'Service Unavailable', 'http-503'),
			'a status below 200' => array(101, 'Switching', 'http-101'),
			'nothing in a 200'  => array(200, '', 'empty'),
			'a body in a 200'   => array(200, '<e107/>', ''),
			'a body in a 204'   => array(204, '<e107/>', ''),
		);
	}

	/**
	 * @dataProvider finalHops
	 * @param int $status
	 * @param string $body
	 * @param string $reason
	 */
	public function testAStatusOrAnEmptyBodyIsNamedInTheTransportsOwnWords($status, $body, $reason)
	{
		$gate = $this->gateIn('functional', $this->transportAnswering($status, $body));

		$answer = $gate->request('update-check');

		self::assertSame($reason, $answer->reason());
		self::assertSame($body, $answer->body(), 'a caller is handed whatever came, as it was before there was a gate');
		self::assertSame($reason, $this->gateAttempts()->last('update-check')['reason']);

		if($reason !== '')
		{
			self::assertStringEndsWith(' answer from: https://e107.org/releases.php', $answer->detail());
		}
	}

	public function testAHostThatGivesNoAddressE107MayConnectToIsUnresolvedInTheTransportsOwnWords()
	{
		$this->config->set('privacy_tier', 'functional');
		$gate = $this->gate($this->config, new \e_file(), array('news-feed' => 'http://127.0.0.1/adminfeed'));

		$answer = $gate->request('news-feed');

		self::assertSame('unresolved', $answer->reason());
		self::assertStringEndsWith(': http://127.0.0.1/adminfeed', $answer->detail());
		self::assertSame('unresolved', $this->gateAttempts()->last('news-feed')['reason']);
	}

	public function testAnAttemptRecordsWhatItsTransportReturnedAndHandsItBack()
	{
		$gate = $this->gateIn('functional', $this->gateTransport());
		$catalogue = array('data' => array());

		self::assertSame($catalogue, $gate->attempt('addon-catalogue', function () use ($catalogue)
		{
			return $catalogue;
		}));
		self::assertTrue($this->gateAttempts()->last('addon-catalogue')['succeeded']);

		self::assertFalse($gate->attempt('addon-download', function ()
		{
			return false;
		}));
		self::assertFalse($this->gateAttempts()->last('addon-download')['succeeded']);
		self::assertSame('failed', $this->gateAttempts()->last('addon-download')['reason']);

		self::assertSame(array(), $this->gateRequests, 'an attempt is carried by its caller, never by the gate');
	}

	/**
	 * @return array
	 */
	public function emptyAnswers()
	{
		return array('an empty list' => array(array()), 'nothing' => array(null), 'an empty string' => array(''), 'zero' => array(0));
	}

	/**
	 * @dataProvider emptyAnswers
	 * @param mixed $nothing
	 */
	public function testAnAttemptThatComesBackEmptyButNotFalseSucceeded($nothing)
	{
		$gate = $this->gateIn('functional', $this->gateTransport());

		self::assertSame($nothing, $gate->attempt('addon-catalogue', function () use ($nothing)
		{
			return $nothing;
		}));
		self::assertTrue($this->gateAttempts()->last('addon-catalogue')['succeeded']);
	}

	public function testAnAttemptThatThrowsIsRecordedAsFailedAndStillThrows()
	{
		$gate = $this->gateIn('functional', $this->gateTransport());

		try
		{
			$gate->attempt('github-sync', function ()
			{
				throw new \RuntimeException('the archive would not open');
			});

			self::fail('The exception has to reach the caller.');
		}
		catch(\RuntimeException $e)
		{
			self::assertSame('the archive would not open', $e->getMessage());
		}

		self::assertSame('failed', $this->gateAttempts()->last('github-sync')['reason']);
	}

	/**
	 * @return array
	 */
	public function tiers()
	{
		return array('Dark' => array('dark'), 'Functional' => array('functional'), 'Survey' => array('survey'));
	}

	/**
	 * @dataProvider tiers
	 * @param string $tier
	 */
	public function testAnEndpointNobodyListedIsRefusedWhateverTheTier($tier)
	{
		$gate = $this->gateIn($tier, $this->gateTransport('<e107/>'));
		$carry = function ()
		{
			return true;
		};
		$calls = array(
			function () use ($gate)
			{
				$gate->permits('no-such-endpoint');
			},
			function () use ($gate)
			{
				$gate->request('no-such-endpoint');
			},
			function () use ($gate)
			{
				$gate->requestAt('no-such-endpoint', 'https://e107.org/');
			},
			function () use ($gate, $carry)
			{
				$gate->attempt('no-such-endpoint', $carry);
			},
			function () use ($gate)
			{
				$gate->permitsUnprompted('no-such-endpoint');
			},
			function () use ($gate)
			{
				$gate->lastAttempt('no-such-endpoint');
			},
		);
		$thrown = 0;

		foreach($calls as $call)
		{
			try
			{
				$call();
			}
			catch(\InvalidArgumentException $e)
			{
				$thrown++;
			}
		}

		self::assertSame(count($calls), $thrown);
		self::assertSame(array(), $this->gateRequests);
		self::assertSame(array(), $this->gateRecordFiles());
	}

	/**
	 * @dataProvider tiers
	 * @param string $tier
	 */
	public function testAnEndpointIsRequestedOnlyTheWayItsAddressIsKeptWhateverTheTier($tier)
	{
		$gate = $this->gateIn($tier, $this->gateTransport('<e107/>'));
		$thrown = array();

		foreach(self::unaddressed() as $endpoint)
		{
			try
			{
				$gate->request($endpoint);
			}
			catch(\InvalidArgumentException $e)
			{
				$thrown[] = $endpoint;
			}
		}

		foreach(self::addressed() as $endpoint)
		{
			try
			{
				$gate->requestAt($endpoint, 'https://elsewhere.example/'.$endpoint);
			}
			catch(\InvalidArgumentException $e)
			{
				$thrown[] = $endpoint;
			}
		}

		self::assertSame(array_merge(self::unaddressed(), self::addressed()), $thrown);
		self::assertSame(array(), $this->gateRequests);
		self::assertSame(array(), $this->gateRecordFiles());
	}

	/**
	 * @return array[] each endpoint e107 contacts unprompted, then the core pref that switches that off
	 */
	public function switches()
	{
		return array(
			'the update check'        => array('update-check', 'check_updates'),
			'the news feed'           => array('news-feed', 'privacy_news_feed'),
			'the plugin feed'         => array('plugin-feed', 'privacy_plugin_feed'),
			'the theme feed'          => array('theme-feed', 'privacy_theme_feed'),
			'the add-on update check' => array('addon-catalogue', 'privacy_addon_update_check'),
		);
	}

	/**
	 * @return array
	 */
	public function tiersThatPermitContact()
	{
		return array('a site that never stored a tier' => array(null), 'Functional' => array('functional'));
	}

	/**
	 * @dataProvider tiersThatPermitContact
	 * @param string|null $tier
	 */
	public function testASiteThatStoredNoSwitchPermitsEverythingUnpromptedButTheUpdateCheck($tier)
	{
		$gate = $this->gateIn($tier, $this->gateTransportNeverAsked());
		$endpoints = new Endpoints();

		self::assertSame(array_values(array_diff($endpoints->ids(), array('update-check'))), self::unprompted($gate));
	}

	/**
	 * @dataProvider switches
	 * @param string $endpoint
	 * @param string $pref
	 */
	public function testAStoredSwitchIsOnUnlessItIsEmpty($endpoint, $pref)
	{
		$gate = $this->gateIn('functional', $this->gateTransportNeverAsked());

		foreach(array(1, '1', true) as $on)
		{
			$this->config->set($pref, $on);

			self::assertTrue($gate->permitsUnprompted($endpoint), var_export($on, true));
		}

		foreach(array(0, '0', '', false) as $off)
		{
			$this->config->set($pref, $off);

			self::assertFalse($gate->permitsUnprompted($endpoint), var_export($off, true));
			self::assertTrue($gate->permits($endpoint), 'a switch stops what e107 asks unprompted, never what an administrator asks for');
		}
	}

	/**
	 * @dataProvider switches
	 * @param string $endpoint
	 * @param string $pref
	 */
	public function testASwitchReachesItsOwnEndpointAlone($endpoint, $pref)
	{
		$gate = $this->gateIn('functional', $this->gateTransportNeverAsked());
		$endpoints = new Endpoints();
		$this->config->set('check_updates', 1);

		self::assertSame($endpoints->ids(), self::unprompted($gate));

		$this->config->set($pref, 0);

		self::assertSame(array_values(array_diff($endpoints->ids(), array($endpoint))), self::unprompted($gate));
	}

	public function testAnEndpointWithoutASwitchIsPermittedUnpromptedWhateverTheSwitchesSay()
	{
		$gate = $this->gateIn('functional', $this->gateTransportNeverAsked());

		foreach($this->switches() as $switch)
		{
			$this->config->set($switch[1], 0);
		}

		self::assertSame(array('addon-download', 'language-pack-list', 'language-pack-download', 'github-sync'), self::unprompted($gate));
	}

	public function testNothingIsPermittedUnpromptedInDarkWhateverTheSwitchesSay()
	{
		$gate = $this->gateIn('dark', $this->gateTransportNeverAsked());

		foreach($this->switches() as $switch)
		{
			$this->config->set($switch[1], 1);
		}

		self::assertSame(array(), self::unprompted($gate));
	}

	public function testTheLastAttemptIsWhatWasRecordedOfTheEndpointsLastRequest()
	{
		$gate = $this->gateIn('functional', $this->gateTransport(false, 6, 'Curl error: 6, Could not resolve host'));

		self::assertNull($gate->lastAttempt('update-check'));

		$before = time();
		$gate->request('update-check');
		$last = $gate->lastAttempt('update-check');

		self::assertSame($this->gateAttempts()->last('update-check'), $last);
		self::assertGreaterThanOrEqual($before, $last['last_attempt']);
		self::assertFalse($last['succeeded']);
		self::assertSame('dns', $last['reason']);
		self::assertNull($gate->lastAttempt('news-feed'), 'a record is one endpoint\'s alone');
	}

	public function testARefusedRequestLeavesTheLastAttemptAsItWas()
	{
		$this->gateIn('functional', $this->gateTransport('answer'))->request('update-check');
		$recorded = $this->gateAttempts()->last('update-check');

		$dark = $this->gateIn('dark', $this->gateTransportNeverAsked());
		$dark->request('update-check');

		self::assertNotNull($recorded);
		self::assertSame($recorded, $dark->lastAttempt('update-check'));
	}

	public function testTheCatalogueIsThatOfTheEndpointsTheGateRequestsFrom()
	{
		$moved = array('news-feed' => 'https://mirror.example/adminfeed');
		$gate = $this->gate($this->config, $this->gateTransportNeverAsked(), $moved);

		self::assertSame((new Endpoints($moved))->rows(), $gate->catalogue());
		self::assertNotSame((new Endpoints())->rows(), $gate->catalogue());
	}
}
