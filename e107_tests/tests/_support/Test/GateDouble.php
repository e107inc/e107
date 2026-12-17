<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace Test;

use e107\Cache\Stamp;
use e107\Outbound\Attempts;
use e107\Outbound\Endpoints;
use e107\Outbound\Gate;
use e107\Outbound\SurveyFacts;

/**
 * An outbound gate over a transport that answers from the test and writes down what it was asked, with its records in a directory of their own.
 *
 * Keep this trait in PHP 5.6 syntax: the unit suite runs on 5.6.
 */
trait GateDouble
{
	/** @var array[] the address and the options of each request the transport was given, in order */
	protected $gateRequests = array();

	/** @var string */
	private $gateRecords = '';

	/** @var array the {@see \xmlClass} the registry held before {@see GateDouble::forbidFetchingThroughXml()}, in a list of one; empty when it was not called */
	private $gateSavedXml = array();

	/**
	 * @param mixed $body what every request returns
	 * @param int|null $code the cURL error number the transport reports afterwards
	 * @param string $message the error text it reports afterwards
	 * @return \e_file
	 */
	protected function gateTransport($body = '', $code = null, $message = '')
	{
		$requests = &$this->gateRequests;

		return $this->make('e_file', array(
			'getRemoteContent' => function ($address, $options = array()) use (&$requests, $body)
			{
				$requests[] = array($address, $options);

				return $body;
			},
			'getErrorCode'     => function () use ($code)
			{
				return $code;
			},
			'getErrorMessage'  => function () use ($message)
			{
				return $message;
			},
		));
	}

	/**
	 * @return \e_file one that fails the test when a request is made through it
	 */
	protected function gateTransportNeverAsked()
	{
		return $this->make('e_file', array('getRemoteContent' => \Codeception\Stub\Expected::never()));
	}

	/**
	 * Puts an {@see \xmlClass} that fails the test when it is asked to fetch where {@see \e107::getXml()} finds it; {@see GateDouble::removeGate()} puts back what was there.
	 *
	 * @return void
	 */
	protected function forbidFetchingThroughXml()
	{
		$this->gateSavedXml = array(\e107::getRegistry(self::xmlRegistryId()));

		\e107::setRegistry(self::xmlRegistryId(), $this->xmlNeverFetching());
	}

	/**
	 * Runs $run while the {@see \xmlClass} that {@see \e107::getXml()} shares holds a filter, as two admin shortcodes leave it, and puts back the one it held.
	 *
	 * @param callable $run
	 * @return void
	 */
	protected function withAFilterOnTheSharedXml($run)
	{
		$restore = $this->withXmlFilter(array('folder' => false, 'administration' => false));

		try
		{
			$run();
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @return \xmlClass one that fails the test when it is asked to fetch
	 */
	protected function xmlNeverFetching()
	{
		return $this->make('xmlClass', array(
			'loadXMLfile'   => \Codeception\Stub\Expected::never(),
			'getRemoteFile' => \Codeception\Stub\Expected::never(),
		));
	}

	/**
	 * @return Attempts over the directory {@see GateDouble::removeGate()} removes
	 */
	protected function gateAttempts()
	{
		if($this->gateRecords === '')
		{
			$this->gateRecords = e_TEMP.'e107_tests_gate_'.uniqid('', true).'/';
			mkdir($this->gateRecords, 0755);
		}

		return new Attempts(new Stamp($this->gateRecords));
	}

	/**
	 * @param int $attempted when the endpoint was last asked
	 * @param string|null $reason why that failed, null when it succeeded
	 * @param int $succeeded when the endpoint last succeeded, where that was before a failure
	 * @param int|null $began when the run of failures that ends in this one began, null where this failure is the run's first
	 * @return array what {@see Attempts::last()} returns of such an endpoint
	 */
	protected static function gateRecord($attempted, $reason = null, $succeeded = 0, $began = null)
	{
		return array(
			'last_success'  => ($reason === null) ? $attempted : $succeeded,
			'last_attempt'  => $attempted,
			'succeeded'     => $reason === null,
			'reason'        => (string) $reason,
			'failing_since' => ($reason === null) ? 0 : (($began === null) ? $attempted : $began),
		);
	}

	/**
	 * Puts records where {@see GateDouble::gateAttempts()}, and so {@see GateDouble::gate()}, reads them.
	 *
	 * @param array[] $records by endpoint id, each as {@see GateDouble::gateRecord()} returns one
	 * @return void
	 */
	protected function gateHolds(array $records)
	{
		$this->gateAttempts();
		$stamps = new Stamp($this->gateRecords);

		foreach($records as $endpoint => $record)
		{
			$stamps->write(self::gateRecordName($endpoint), $record);
		}
	}

	/**
	 * @return string[] the names of the record files written so far
	 */
	protected function gateRecordFiles()
	{
		return ($this->gateRecords === '') ? array() : array_map('basename', glob($this->gateRecords.'*.php'));
	}

	/**
	 * @param \e_pref $config
	 * @param \e_file $transport
	 * @param array $addresses as {@see Endpoints::__construct()}
	 * @param SurveyFacts|null $surveyFacts null for the facts of $config and the running PHP
	 * @return Gate
	 */
	protected function gate(\e_pref $config, \e_file $transport, array $addresses = array(), $surveyFacts = null)
	{
		return new Gate($config, new Endpoints($addresses), $transport, $this->gateAttempts(), ($surveyFacts === null) ? new SurveyFacts($config, PHP_VERSION) : $surveyFacts);
	}

	/**
	 * Registers a gate over $transport, which {@see \e107::getOutboundGate()} then hands out in place of its own, reading the tier from the core preferences as they are now; {@see GateDouble::removeGate()} takes it out again.
	 *
	 * @param \e_file $transport
	 * @return void
	 */
	protected function installGate(\e_file $transport)
	{
		\e107::setRegistry(self::gateRegistryId(), $this->gate(\e107::getConfig(), $transport));
	}

	/**
	 * Runs $run on a site that stores $tier, with a gate over $transport registered; the stored preferences and e107's own gates are back afterwards.
	 *
	 * @param string|null $tier null for a site that stores none
	 * @param \e_file $transport what the gate asks through
	 * @param callable $run
	 * @param array $prefs other core preferences to store meanwhile
	 * @return void
	 */
	protected function inTier($tier, \e_file $transport, $run, array $prefs = array())
	{
		$restore = $this->withCorePrefs(array('privacy_tier' => $tier) + $prefs);

		try
		{
			$this->installGate($transport);
			$run();
		}
		finally
		{
			$restore();
			$this->removeGate();
		}
	}

	/**
	 * Call it from _after(): {@see \e107::getOutboundGate()} hands out its own gates again.
	 *
	 * @return void
	 */
	protected function removeGate()
	{
		\e107::setRegistry(self::gateRegistryId(), null);

		if($this->gateSavedXml)
		{
			\e107::setRegistry(self::xmlRegistryId(), $this->gateSavedXml[0]);
			$this->gateSavedXml = array();
		}

		if($this->gateRecords !== '')
		{
			array_map('unlink', glob($this->gateRecords.'*.php'));
			rmdir($this->gateRecords);
			$this->gateRecords = '';
		}

		$this->gateRequests = array();
	}

	/**
	 * @return string
	 */
	private static function gateRegistryId()
	{
		return 'core/e107/singleton/e107\Outbound\Gate';
	}

	/**
	 * @return string
	 */
	private static function xmlRegistryId()
	{
		return 'core/e107/singleton/xmlClass';
	}

	/**
	 * @param string|false $answer what the transport returns for every request, false as a request that failed returns
	 * @param int $code the cURL error number it reports afterwards
	 * @param string $message the error text it reports afterwards
	 * @param string[]|null $surveyFacts what the gate gives as the survey's facts, null for those of the child's own site
	 * @return string PHP for the seed of a booted child, where {@see \e107::getOutboundGate()} then hands out a gate over that transport, its records in a directory removed as the child ends; {@see GateDouble::gateSeedRequests()} reads what the transport was asked for
	 */
	protected static function gateSeedAnswering($answer, $code = 0, $message = '', $surveyFacts = null)
	{
		$facts = ($surveyFacts === null)
			? '$e107TestsGateFacts = new e107\Outbound\SurveyFacts(e107::getConfig(), PHP_VERSION); '
			: 'class e107_tests_gate_survey_facts extends e107\Outbound\SurveyFacts { public $facts; public function all() { return $this->facts; } } '
				.'$e107TestsGateFacts = new e107_tests_gate_survey_facts(e107::getConfig(), PHP_VERSION); $e107TestsGateFacts->facts = '.var_export($surveyFacts, true).'; ';

		return 'e107::getFile(); '.$facts
			.'class e107_tests_gate_transport extends e_file { public $answers; '
			.'public function getRemoteContent($address, $options = array()) { fwrite(STDERR, "\n'.self::gateSeedAsked().'".$address."\n"); return $this->answers[0]; } '
			.'public function getErrorCode() { return $this->answers[1]; } public function getErrorMessage() { return $this->answers[2]; } } '
			.'$e107TestsGateTransport = new e107_tests_gate_transport(); $e107TestsGateTransport->answers = '.var_export(array($answer, $code, $message), true).'; '
			.'$e107TestsGateRecords = realpath(e_TEMP)."/".uniqid("e107_tests_gate_", true)."/"; mkdir($e107TestsGateRecords, 0755); '
			.'register_shutdown_function(function() use ($e107TestsGateRecords) { array_map("unlink", glob($e107TestsGateRecords."*.php")); rmdir($e107TestsGateRecords); }); '
			.'e107::setRegistry('.var_export(self::gateRegistryId(), true).', new e107\Outbound\Gate(e107::getConfig(), new e107\Outbound\Endpoints(), $e107TestsGateTransport, new e107\Outbound\Attempts(new e107\Cache\Stamp($e107TestsGateRecords)), $e107TestsGateFacts)); ';
	}

	/**
	 * @param array[] $records by endpoint id, each as {@see GateDouble::gateRecord()} returns one
	 * @return string PHP that follows {@see GateDouble::gateSeedAnswering()} in a seed: the child's gate then holds these records
	 */
	protected static function gateSeedHolding(array $records)
	{
		$php = '';

		foreach($records as $endpoint => $record)
		{
			$php .= '(new e107\Cache\Stamp($e107TestsGateRecords))->write('.var_export(self::gateRecordName($endpoint), true).', '.var_export($record, true).'); ';
		}

		return $php;
	}

	/**
	 * @param string $output everything a child seeded by {@see GateDouble::gateSeedAnswering()} wrote
	 * @return string[] the addresses its gate's transport was asked for, in order
	 */
	protected static function gateSeedRequests($output)
	{
		preg_match_all('/^'.preg_quote(self::gateSeedAsked(), '/').'(.*)$/m', $output, $asked);

		return $asked[1];
	}

	/**
	 * @param string $endpoint
	 * @return string the name {@see Attempts} keeps the endpoint's record under
	 */
	private static function gateRecordName($endpoint)
	{
		return 'outbound_'.str_replace('-', '_', $endpoint);
	}

	/**
	 * @return string what the transport of a seeded child writes before each address it is asked for
	 */
	private static function gateSeedAsked()
	{
		return 'E107-TESTS-GATE-ASKED ';
	}
}
