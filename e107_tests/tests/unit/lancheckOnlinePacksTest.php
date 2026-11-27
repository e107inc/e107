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
 * The list of language packs e107.org offers: asked for through the outbound gate, not asked for at all in the Dark tier, and a failure named in the debug log by whoever knows why.
 */
class lancheckOnlinePacksTest extends \Test\Unit
{
	use \Test\GateDouble;

	/** @var lancheck */
	private $lan;

	/** @var mixed the debug handler as found, restored in _after() */
	private $savedDebug;

	/** @var string[] what the debug log was given */
	private $logged = array();

	protected function _before()
	{
		require_once(e_ADMIN.'lancheck.php');

		$this->lan = $this->make('lancheck');
		$this->savedDebug = e107::getRegistry('core/e107/singleton/e107_db_debug');
		$this->logged = array();
		$logged = &$this->logged;

		e107::setRegistry('core/e107/singleton/e107_db_debug', $this->make('e107_db_debug', array(
			'log' => function ($message) use (&$logged)
			{
				$logged[] = $message;

				return true;
			},
		)));
	}

	protected function _after()
	{
		e107::setRegistry('core/e107/singleton/e107_db_debug', $this->savedDebug);
		$this->removeGate();
	}

	/**
	 * @return string what e107.org answers with
	 */
	private static function packs()
	{
		return '<?xml version="1.0" encoding="utf-8"?><e107Language>'
			.'<language name="Spanish" author="Uno" infourl="https://github.com/e107translations/Spanish" tag="v2.3.1" version="2.3.1" date="2023-01-01" compatibility="2.3.1" url="https://github.com/e107translations/Spanish/archive/v2.3.1.zip" />'
			.'<language name="Dutch" author="Twee" infourl="https://github.com/e107translations/Dutch" tag="v2.3.0" version="2.3.0" date="2022-06-01" compatibility="2.3.0" url="https://github.com/e107translations/Dutch/archive/v2.3.0.zip" />'
			.'</e107Language>';
	}

	/**
	 * @return string the address the list was always asked for at: the version's digits and dots, up to its first hyphen
	 */
	private static function address()
	{
		$version = explode('-', e_VERSION);

		return 'https://e107.org/languagepacks.xml'.(e_VERSION ? '?ver='.preg_replace('/[^\d\.]/', '', $version[0]) : '');
	}

	public function testTheListIsAskedForThisVersionAndRead()
	{
		$this->inTier(null, $this->gateTransport(self::packs()), function ()
		{
			$packs = $this->lan->getOnlineLanguagePacks();

			self::assertSame(array('Spanish', 'Dutch'), array_keys($packs));
			self::assertSame(array(
				'name'          => 'Spanish',
				'author'        => 'Uno',
				'infoURL'       => 'https://github.com/e107translations/Spanish',
				'tag'           => 'v2.3.1',
				'version'       => '2.3.1',
				'date'          => '2023-01-01',
				'compatibility' => '2.3.1',
				'url'           => 'https://github.com/e107translations/Spanish/archive/v2.3.1.zip',
				'type'          => 'online',
			), $packs['Spanish']);
			self::assertSame(array(array(self::address(), array('timeout' => 10, 'cookies' => false))), $this->gateRequests);
			self::assertTrue($this->gateAttempts()->last('language-pack-list')['succeeded']);
		});
	}

	public function testTheListIsReadWhateverFilterTheSharedXmlHolds()
	{
		$this->withAFilterOnTheSharedXml(function ()
		{
			$this->inTier(null, $this->gateTransport(self::packs()), function ()
			{
				self::assertSame(array('Spanish', 'Dutch'), array_keys($this->lan->getOnlineLanguagePacks()));
			});
		});
	}

	public function testNothingIsAskedOrListedInDarkAndTheLogNamesTheTier()
	{
		$this->inTier('dark', $this->gateTransportNeverAsked(), function ()
		{
			$this->forbidFetchingThroughXml();

			self::assertSame(array(), $this->lan->getOnlineLanguagePacks());
			self::assertSame(array(), $this->gateRecordFiles());
			self::assertSame(array('Language Pack Feed Failed: tier'), $this->logged);
		});
	}

	/**
	 * @return array what the transport returns and reports after the request, then the reason recorded and the line the debug log gets
	 */
	public function failedRequests()
	{
		return array(
			'a refused connection'    => array(false, 7, 'Curl error: 7, Failed to connect', 'connect', 'Language Pack Feed Failed: Curl error: 7, Failed to connect'),
			'a missing list'          => array('Not Found', null, 'HTTP 404 answer from: https://e107.org/languagepacks.xml', 'http-404', 'Language Pack Feed Failed: HTTP 404 answer from: https://e107.org/languagepacks.xml'),
			'a failure with no words' => array(false, null, '', 'failed', 'Language Pack Feed Failed: failed'),
		);
	}

	/**
	 * @dataProvider failedRequests
	 * @param mixed $body
	 * @param int|null $code
	 * @param string $message
	 * @param string $reason
	 * @param string $line
	 */
	public function testARequestThatFailsListsNothingIsRecordedAndIsLoggedInTheTransportsWords($body, $code, $message, $reason, $line)
	{
		$this->inTier(null, $this->gateTransport($body, $code, $message), function () use ($reason, $line)
		{
			self::assertSame(array(), $this->lan->getOnlineLanguagePacks());
			self::assertCount(1, $this->gateRequests);
			self::assertSame($reason, $this->gateAttempts()->last('language-pack-list')['reason']);
			self::assertSame(array($line), $this->logged);
		});
	}

	public function testAnAnswerThatIsNotXmlListsNothingAndIsLoggedInTheParsersWords()
	{
		$answer = '<e107Language><language';

		$this->inTier(null, $this->gateTransport($answer), function () use ($answer)
		{
			self::assertSame(array(), $this->lan->getOnlineLanguagePacks());

			$parser = e107::getXml(false);
			$parser->parseXml($answer, true);

			self::assertSame(array('Language Pack Feed Failed: '.$parser->getLastErrorMessage()), $this->logged);
			self::assertNotSame('Language Pack Feed Failed: No reason was reported.', $this->logged[0]);
		});
	}

	public function testAnAnswerThatListsNoLanguageIsStillFalse()
	{
		$this->inTier(null, $this->gateTransport('<?xml version="1.0" encoding="utf-8"?><e107Language><notice>none</notice></e107Language>'), function ()
		{
			self::assertFalse($this->lan->getOnlineLanguagePacks());
		});
	}
}
