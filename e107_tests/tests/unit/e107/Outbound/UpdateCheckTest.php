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
 * The update check as a request: the address each release channel asks, through the gate, once for every time it is asked.
 */
class UpdateCheckTest extends \Test\Unit
{
	use \Test\GateDouble;

	/** @var \e_pref */
	private $config;

	protected function _before()
	{
		$this->config = new \e_pref('e107_tests_update_check');
	}

	protected function _after()
	{
		$this->removeGate();
	}

	/**
	 * @return array[] the channel, then the address its check asks
	 */
	public function channels()
	{
		return array(
			'stable'              => array('stable', 'https://e107.org/releases.php'),
			'preview'             => array('preview', 'https://e107.org/releases.php?channel=preview'),
			'no channel'          => array('', 'https://e107.org/releases.php'),
			'a channel unknown'   => array('p7rp', 'https://e107.org/releases.php'),
			'preview in capitals' => array('PREVIEW', 'https://e107.org/releases.php'),
		);
	}

	/**
	 * @dataProvider channels
	 * @param string $channel
	 * @param string $address
	 */
	public function testAChannelAsksTheAddressTheUpdateCheckAlwaysAsked($channel, $address)
	{
		$check = new UpdateCheck($this->gate($this->config, $this->gateTransport('<e107Release />')), $channel);

		$answer = $check->ask();

		self::assertSame(array(array($address, array('timeout' => 10, 'cookies' => false))), $this->gateRequests);
		self::assertTrue($answer->succeeded());
		self::assertSame('<e107Release />', $answer->body());
		self::assertSame(array('outbound_update_check.php'), $this->gateRecordFiles());
	}

	public function testEveryAskIsARequestOfItsOwn()
	{
		$check = new UpdateCheck($this->gate($this->config, $this->gateTransport('<e107Release />')), 'stable');

		$check->ask();
		$check->ask();

		self::assertCount(2, $this->gateRequests);
	}

	public function testInDarkNothingIsAskedAndTheAnswerSaysRefused()
	{
		$this->config->set('privacy_tier', 'dark');
		$check = new UpdateCheck($this->gate($this->config, $this->gateTransportNeverAsked()), 'preview');

		$answer = $check->ask();

		self::assertTrue($answer->refused());
		self::assertSame(array(), $this->gateRecordFiles());
	}

	public function testAFailureComesBackWithTheGatesReason()
	{
		$check = new UpdateCheck($this->gate($this->config, $this->gateTransport(false, 28, 'Curl error: 28, Operation timed out')), 'stable');

		$answer = $check->ask();

		self::assertFalse($answer->succeeded());
		self::assertSame('timeout', $answer->reason());
	}
}
