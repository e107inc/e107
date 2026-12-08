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
 * The marketplace behind the outbound gate: in the Dark tier neither adapter, the version list nor a download reaches for e107.org, and on the default tier each leaves a record of having tried.
 */
class e_marketplaceGateTest extends \Test\Unit
{
	use \Test\GateDouble;

	const REPORT = 'SOAP-ADAPTER ';

	/** @var mixed the cache as found, restored in _after() */
	private $savedCache;

	protected function _before()
	{
		require_once(e_HANDLER.'e_marketplace.php');

		$this->savedCache = e107::getRegistry('core/e107/singleton/ecache');
	}

	protected function _after()
	{
		e107::setRegistry('core/e107/singleton/ecache', $this->savedCache);
		e107::getMessage()->reset(false, false, true);
		$this->removeGate();
	}

	/**
	 * @return array what a caller hands an adapter to list plugins
	 */
	private static function listRequest()
	{
		return array('type' => 'plugin', 'params' => array('limit' => 1, 'search' => null, 'from' => 0));
	}

	/**
	 * @return string what e107.org's XML service answers a list request with
	 */
	private static function catalogue()
	{
		return '<?xml version="1.0" encoding="utf-8"?><e107>'
			.'<params><param name="count">2</param><param name="limit">1</param></params>'
			.'<data><item><name>First</name><folder>first</folder></item><item><name>Second</name><folder>second</folder></item></data>'
			.'</e107>';
	}

	public function testTheVersionListIsEmptyAndNothingIsReadOrKeptInDark()
	{
		e107::setRegistry('core/e107/singleton/ecache', $this->make('ecache', array(
			'retrieve' => \Codeception\Stub\Expected::never(),
			'set'      => \Codeception\Stub\Expected::never(),
		)));

		$this->inTier('dark', $this->gateTransportNeverAsked(), function ()
		{
			$marketplace = new e_marketplace();

			self::assertSame(array(), $marketplace->getVersionList('plugin'));
			self::assertSame(array(), $marketplace->getVersionList('theme'));
			self::assertSame(array(), $this->gateRecordFiles());
		});
	}

	public function testTheXmlAdapterAsksItsOwnAddressThroughTheGateWithoutCookiesAndReadsTheAnswer()
	{
		$this->inTier(null, $this->gateTransport(self::catalogue()), function ()
		{
			$adapter = new e_marketplace_adapter_xmlrpc();
			$result = $adapter->call('getList', self::listRequest());

			self::assertSame(array(array('https://e107.org/xservice?type=plugin&action=getList&limit=1&from=0', array('timeout' => 10, 'cookies' => false))), $this->gateRequests);
			self::assertSame('2', $result['params']['count']);
			self::assertSame(array(array('name' => 'First', 'folder' => 'first'), array('name' => 'Second', 'folder' => 'second')), $result['data']);
			self::assertTrue($this->gateAttempts()->last('addon-catalogue')['succeeded']);
		});
	}

	public function testTheXmlAdapterReadsARequestThatFailsAsAnExceptionAndItIsRecorded()
	{
		$this->inTier(null, $this->gateTransport(false, 28, 'Curl error: 28, Operation timed out'), function ()
		{
			$adapter = new e_marketplace_adapter_xmlrpc();
			$result = $adapter->call('getList', self::listRequest());

			self::assertArrayHasKey('exception', $result);
			self::assertSame('timeout', $this->gateAttempts()->last('addon-catalogue')['reason']);
		});
	}

	public function testTheXmlAdapterReadsTheServicesOwnErrorWhateverStatusItCameWith()
	{
		$refusal = '<?xml version="1.0" encoding="utf-8"?><e107><exception code="7">No such action</exception></e107>';

		$this->inTier(null, $this->gateTransport($refusal, null, 'HTTP 400 answer from: https://e107.org/xservice?action=getNothing'), function ()
		{
			$adapter = new e_marketplace_adapter_xmlrpc();
			$result = $adapter->call('getNothing', array('params' => array()));

			self::assertSame(array('message' => 'API Exception [call::getNothing]: (#7) No such action', 'code' => 'API_7'), $result['exception']);
			self::assertSame('http-400', $this->gateAttempts()->last('addon-catalogue')['reason']);
		});
	}

	public function testTheXmlAdapterAsksNothingInDark()
	{
		$this->inTier('dark', $this->gateTransportNeverAsked(), function ()
		{
			$adapter = $this->make('e_marketplace_adapter_xmlrpc', array('client' => $this->xmlNeverFetching()));
			$result = $adapter->call('getList', self::listRequest());

			self::assertArrayHasKey('exception', $result, 'a refusal reads as a request that brought nothing');
			self::assertSame(array(), $this->gateRecordFiles());
		});
	}

	public function testInAChildTheSoapAdapterBuildsItsClientOnTheDefaultTierAndNotInDark()
	{
		$php = 'if(!class_exists("SoapClient")) { ';
		$php .= 'class SoapClient { function __construct($wsdl, $options) {} function __setSoapHeaders($headers) {} function __call($method, $arguments) { return array("data" => array()); } } ';
		$php .= 'class SoapHeader { function __construct($namespace, $name, $data) {} } ';
		$php .= 'define("WSDL_CACHE_NONE", 0); } ';
		$php .= 'require_once(e_HANDLER."e_marketplace.php"); ';
		$php .= '$record = e_CACHE."outbound_addon_catalogue.php"; ';
		$php .= '$found = is_file($record) ? file_get_contents($record) : null; @unlink($record); ';
		$php .= '$request = '.var_export(self::listRequest(), true).'; ';
		$php .= 'e107::getConfig()->set("privacy_tier", "dark"); ';
		$php .= '$adapter = new e_marketplace_adapter_wsdl(); $answer = $adapter->call("getList", $request); ';
		$php .= '$dark = array(file_exists($record), $answer["exception"]["message"], empty(e107::getMessage()->get("info", "default", true, true))); ';
		$php .= 'e107::getConfig()->remove("privacy_tier"); ';
		$php .= '$adapter = new e_marketplace_adapter_wsdl(); $adapter->call("getList", $request); ';
		$php .= 'clearstatcache(); ';
		$php .= '$default = file_exists($record); ';
		$php .= '@unlink($record); if($found !== null) { file_put_contents($record, $found); } ';
		$php .= 'echo "'.self::REPORT.'".json_encode(array("dark" => $dark, "default" => $default))."\n";';

		list($output) = $this->runInBootedCli($php);

		self::assertSame(
			array('dark' => array(false, 'Unable to connect at this time.', true), 'default' => true),
			self::reportedAfter($output, self::REPORT, 'the child building the SOAP adapter'),
			'in Dark the client is never built, nothing is recorded and nothing claims a failed connection; on the default tier the gate writes down the attempt'
		);
	}

	public function testADownloadAsksOnTheDefaultTierAndNotInDark()
	{
		$this->inTier(null, $this->gateTransportNeverAsked(), function ()
		{
			$adapter = $this->make('e_marketplace_adapter_xmlrpc', array('getRemoteFile' => false));

			self::assertFalse($adapter->download(912, '', 'plugin'));
			self::assertSame('failed', $this->gateAttempts()->last('addon-download')['reason'], 'the control: on the default tier the download is tried');
		});

		$this->inTier('dark', $this->gateTransportNeverAsked(), function ()
		{
			$adapter = $this->make('e_marketplace_adapter_xmlrpc', array('getRemoteFile' => \Codeception\Stub\Expected::never()));

			self::assertFalse($adapter->download(912, '', 'plugin'));
			self::assertSame(array(), $this->gateRecordFiles());
		});
	}
}
