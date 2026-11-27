<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * e107's own outbound gate: built from the settings as they are when it is asked for, holding the feed addresses e107_config.php names, and the core update check asking through it.
 */
class e107OutboundGateTest extends \Test\Unit
{
	use \Test\GateDouble;

	const REPORT = 'GATE-ADDRESSES ';

	protected function _after()
	{
		$this->removeGate();
	}

	/**
	 * @param string $version the newest release the answer names
	 * @return string what e107.org answers the update check with
	 */
	private static function releases($version)
	{
		return '<?xml version="1.0" encoding="utf-8"?><e107Release>'
			.'<core name="e107 v'.$version.'" url="https://example.com/e107.zip" date="2026-11-01" version="'.$version.'" infourl="https://example.com/notes"><description>Newest</description></core>'
			.'<core name="e107 v0.0.1" url="https://example.com/old.zip" date="2020-01-01" version="0.0.1" infourl="https://example.com/old"><description>Older</description></core>'
			.'</e107Release>';
	}

	public function testAGateFollowsTheStoredTierThroughAReloadOfTheConfiguration()
	{
		$restore = $this->withCorePrefs(array('privacy_tier' => 'dark'));

		try
		{
			self::assertFalse(\e107::getOutboundGate()->permits('update-check'));

			\e107::getConfig('core', true, true);

			self::assertTrue(\e107::getOutboundGate()->permits('update-check'), 'the reloaded configuration stores no tier, which is Functional');
		}
		finally
		{
			$restore();
		}
	}

	public function testARegisteredGateIsHandedOutInPlaceOfE107sOwn()
	{
		$this->installGate($this->gateTransport());

		$registered = \e107::getOutboundGate();

		self::assertInstanceOf('e107\Outbound\Gate', $registered);
		self::assertSame($registered, \e107::getOutboundGate());

		$this->removeGate();

		self::assertInstanceOf('e107\Outbound\Gate', \e107::getOutboundGate());
		self::assertNotSame($registered, \e107::getOutboundGate());
	}

	/**
	 * @return array the constants e107_config.php defined, then the addresses of the news, plugin and theme feeds and of the update check
	 */
	public function configuredAddresses()
	{
		return array(
			'nothing configured' => array(
				array(),
				array('https://e107.org/adminfeed', 'https://e107.org/feed/', 'https://e107.org/feed/', 'https://e107.org/releases.php'),
			),
			'both feeds moved'   => array(
				array('ADMINFEED' => 'https://feed.invalid/adminfeed', 'ADDONFEED' => 'https://feed.invalid/feed/'),
				array('https://feed.invalid/adminfeed', 'https://feed.invalid/feed/', 'https://feed.invalid/feed/', 'https://e107.org/releases.php'),
			),
		);
	}

	/**
	 * @dataProvider configuredAddresses
	 * @param array $constants
	 * @param array $addresses
	 */
	public function testTheGateHoldsTheFeedAddressesTheConfigurationNames(array $constants, array $addresses)
	{
		$php = '$endpoints = Closure::bind(function () { return $this->endpoints; }, e107::getOutboundGate(), "e107\\\\Outbound\\\\Gate"); ';
		$php .= '$endpoints = $endpoints(); ';
		$php .= 'echo "'.self::REPORT.'".json_encode(array($endpoints->address("news-feed"), $endpoints->address("plugin-feed"), $endpoints->address("theme-feed"), $endpoints->address("update-check")))."\n";';

		list($output) = $this->runInBootedCliDefining($constants, $php);

		self::assertSame($addresses, self::reportedAfter($output, self::REPORT, 'the child asking the gate for its addresses'));
	}

	/**
	 * @return array
	 */
	public function channels()
	{
		return array(
			'stable'  => array('stable', 'https://e107.org/releases.php'),
			'preview' => array('preview', 'https://e107.org/releases.php?channel=preview'),
		);
	}

	/**
	 * @dataProvider channels
	 * @param string $channel
	 * @param string $address
	 */
	public function testTheUpdateCheckAsksTheAddressOfItsChannelAndReadsTheAnswer($channel, $address)
	{
		$this->inTier(null, $this->gateTransport(self::releases('99.0.0')), function () use ($address)
		{
			$update = \e107::coreUpdateAvailable();

			self::assertSame(array(
				'name'        => 'e107 v99.0.0',
				'url'         => 'https://example.com/e107.zip',
				'date'        => '2026-11-01',
				'version'     => '99.0.0',
				'infourl'     => 'https://example.com/notes',
				'description' => 'Newest',
			), $update);
			self::assertSame(array(array($address, array('timeout' => 10, 'cookies' => false))), $this->gateRequests);
			self::assertTrue($this->gateAttempts()->last('update-check')['succeeded']);
		}, array('update_channel' => $channel));
	}

	public function testTheUpdateCheckReadsTheAnswerWhateverFilterTheSharedXmlHolds()
	{
		$this->withAFilterOnTheSharedXml(function ()
		{
			$this->inTier(null, $this->gateTransport(self::releases('99.0.0')), function ()
			{
				self::assertNotFalse(\e107::coreUpdateAvailable());
			});
		});
	}

	public function testTheUpdateCheckAsksNothingInDark()
	{
		$this->inTier('dark', $this->gateTransportNeverAsked(), function ()
		{
			$this->forbidFetchingThroughXml();

			self::assertFalse(\e107::coreUpdateAvailable());
			self::assertSame(array(), $this->gateRecordFiles());
		});
	}

	public function testARequestThatFailsFindsNoUpdateAndIsRecorded()
	{
		$this->inTier(null, $this->gateTransport(false, 28, 'Curl error: 28, Operation timed out'), function ()
		{
			self::assertFalse(\e107::coreUpdateAvailable());
			self::assertCount(1, $this->gateRequests);
			self::assertSame('timeout', $this->gateAttempts()->last('update-check')['reason']);
		});
	}

	public function testAnAnswerNamingNoNewerReleaseFindsNoUpdate()
	{
		$this->inTier(null, $this->gateTransport(self::releases('0.0.2')), function ()
		{
			self::assertFalse(\e107::coreUpdateAvailable());
			self::assertCount(1, $this->gateRequests);
		});
	}
}
