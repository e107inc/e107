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

use e107\Cache\Stamp;

/**
 * How each endpoint's last request went, kept as one record per endpoint.
 */
class Attempts
{
	/** @var Stamp */
	private $stamps;

	/**
	 * @param Stamp $stamps
	 */
	public function __construct(Stamp $stamps)
	{
		$this->stamps = $stamps;
	}

	/**
	 * @param string $endpoint
	 * @param bool $succeeded
	 * @param string $reason the failure's code, ignored on success
	 * @return void
	 */
	public function record($endpoint, $succeeded, $reason = '')
	{
		$now = time();
		$last = $this->last($endpoint);
		$failingSince = ($last === null || $last['failing_since'] === 0) ? $now : $last['failing_since'];

		$this->stamps->write($this->stampName($endpoint), array(
			'last_success'  => $succeeded ? $now : (($last === null) ? 0 : $last['last_success']),
			'last_attempt'  => $now,
			'succeeded'     => (bool) $succeeded,
			'reason'        => $succeeded ? '' : (string) $reason,
			'failing_since' => $succeeded ? 0 : $failingSince,
		));
	}

	/**
	 * @param string $endpoint
	 * @return array|null null when nothing is recorded; otherwise 'last_success' and 'last_attempt' (times, 0 for never), 'succeeded' (bool, of the last attempt), 'reason' (its failure code, '' on success) and 'failing_since' (when the run of failures began, 0 when the last attempt succeeded)
	 */
	public function last($endpoint)
	{
		$data = $this->stamps->read($this->stampName($endpoint));

		if($data === null || !isset($data['last_success'], $data['last_attempt'], $data['succeeded'], $data['reason'], $data['failing_since']))
		{
			return null;
		}

		return array(
			'last_success'  => (int) $data['last_success'],
			'last_attempt'  => (int) $data['last_attempt'],
			'succeeded'     => (bool) $data['succeeded'],
			'reason'        => (string) $data['reason'],
			'failing_since' => (int) $data['failing_since'],
		);
	}

	/**
	 * @param string $endpoint
	 * @return string
	 */
	private function stampName($endpoint)
	{
		return 'outbound_'.str_replace('-', '_', (string) $endpoint);
	}
}
