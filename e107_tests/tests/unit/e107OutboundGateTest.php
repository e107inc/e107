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
 * e107's own outbound gate: built from the settings as they are when it is asked for, holding the feed addresses e107_config.php names.
 */
class e107OutboundGateTest extends \Test\Unit
{
	use \Test\GateDouble;

	const REPORT = 'GATE-ADDRESSES ';

	protected function _after()
	{
		$this->removeGate();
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
}
