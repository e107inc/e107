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
 * Whether a Survey site's core update checks, which carry its facts, have failed for long enough that its administrator should hear of it.
 */
class SurveyOutage
{
	/** @var int how far apart the first and the latest of a run of failed update checks are before the run is news, in seconds */
	private $threshold = 604800;

	/** @var Gate */
	private $gate;

	/**
	 * @param Gate $gate asked for the tier and for the record of the core update check
	 */
	public function __construct(Gate $gate)
	{
		$this->gate = $gate;
	}

	/**
	 * @return int[]|null 'first' and 'last', the times of the first and the latest of the run of failed update checks, where the tier is Survey and they are seven days or more apart; null otherwise
	 */
	public function run()
	{
		if(!$this->gate->tier()->sendsSurvey())
		{
			return null;
		}

		$record = $this->gate->lastAttempt(Endpoints::UPDATE_CHECK);

		if($record === null || $record['failing_since'] === 0 || $record['last_attempt'] - $record['failing_since'] < $this->threshold)
		{
			return null;
		}

		return array('first' => $record['failing_since'], 'last' => $record['last_attempt']);
	}
}
