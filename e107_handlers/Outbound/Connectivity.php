<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * What a gate's records say of the site's requests to the e107 project, worded for an administrator: times in the site's long date format, phrases from the admin language file lan_privacy.php, which whoever prints them has loaded.
 */
class Connectivity
{
	/** @var string[] the language key that says what went wrong, by failure reason */
	private $reasons = array(
		'dns'        => 'LAN_PRIVACY_REASON_DNS',
		'connect'    => 'LAN_PRIVACY_REASON_CONNECT',
		'timeout'    => 'LAN_PRIVACY_REASON_TIMEOUT',
		'tls'        => 'LAN_PRIVACY_REASON_TLS',
		'empty'      => 'LAN_PRIVACY_REASON_EMPTY',
		'unresolved' => 'LAN_PRIVACY_REASON_UNRESOLVED',
	);

	/** @var string[] the failure reasons that mean no answer came back from the server */
	private $unanswered = array('dns', 'connect', 'timeout', 'tls', 'unresolved');

	/** @var Gate */
	private $gate;

	/** @var \e_date */
	private $dates;

	/** @var \e_parse */
	private $phrases;

	/**
	 * @param Gate $gate
	 * @param \e_date $dates
	 * @param \e_parse $phrases
	 */
	public function __construct(Gate $gate, \e_date $dates, \e_parse $phrases)
	{
		$this->gate = $gate;
		$this->dates = $dates;
		$this->phrases = $phrases;
	}

	/**
	 * @return string|null when a request to e107.org last succeeded, null when no record tells
	 */
	public function lastSuccess()
	{
		$newest = 0;

		foreach($this->recordsOfE107Org() as $record)
		{
			$newest = max($newest, $record['last_success']);
		}

		return ($newest > 0) ? $this->written($newest) : null;
	}

	/**
	 * @return array|null the newest request to e107.org on record, as {@see Connectivity::lastAttemptAt()} with 'request' (string, what the request is called); null when there is none
	 */
	public function lastAttempt()
	{
		$records = $this->recordsOfE107Org();
		$newest = null;

		foreach($records as $id => $record)
		{
			if($newest === null || $record['last_attempt'] > $records[$newest]['last_attempt'])
			{
				$newest = $id;
			}
		}

		if($newest === null)
		{
			return null;
		}

		$rows = $this->gate->catalogue();

		return array('request' => $this->phrases->lanVars($rows[$newest]['label'], array())) + $this->worded($records[$newest]);
	}

	/**
	 * @param string $endpoint an {@see Endpoints} id
	 * @return array|null null when no request to the endpoint is on record; otherwise 'when' (string), 'succeeded' (bool) and 'reason' (string, what went wrong, '' when it succeeded)
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	public function lastAttemptAt($endpoint)
	{
		$record = $this->gate->lastAttempt($endpoint);

		return ($record === null) ? null : $this->worded($record);
	}

	/**
	 * @param string $code why a request failed, as {@see Answer::reason()} gives it
	 * @return string what went wrong, in words; a code nothing is known about reads as an unexplained failure
	 */
	public function reason($code)
	{
		$code = (string) $code;

		if(preg_match('/^http-(\d+)$/D', $code, $status))
		{
			return $this->phrases->lanVars('LAN_PRIVACY_REASON_HTTP', array('x' => $status[1]));
		}

		return $this->phrases->lanVars(isset($this->reasons[$code]) ? $this->reasons[$code] : 'LAN_PRIVACY_REASON_FAILED', array());
	}

	/**
	 * @param string $code why a request failed, as {@see Answer::reason()} gives it
	 * @return bool whether no answer came back from the server; false where it answered, and where nothing is known of the failure
	 */
	public function unanswered($code)
	{
		return in_array((string) $code, $this->unanswered, true);
	}

	/**
	 * @return array[] the record of each endpoint whose requests are contact with e107.org and that has one, as {@see Gate::lastAttempt()}, by endpoint id in the catalogue's order
	 */
	private function recordsOfE107Org()
	{
		$records = array();

		foreach($this->gate->catalogue() as $id => $row)
		{
			$record = $row['e107_org'] ? $this->gate->lastAttempt($id) : null;

			if($record !== null)
			{
				$records[$id] = $record;
			}
		}

		return $records;
	}

	/**
	 * @param array $record as {@see Gate::lastAttempt()}
	 * @return array
	 */
	private function worded(array $record)
	{
		return array(
			'when'      => $this->written($record['last_attempt']),
			'succeeded' => $record['succeeded'],
			'reason'    => $record['succeeded'] ? '' : $this->reason($record['reason']),
		);
	}

	/**
	 * @param int $time
	 * @return string
	 */
	private function written($time)
	{
		return $this->dates->convert_date($time, 'long');
	}
}
