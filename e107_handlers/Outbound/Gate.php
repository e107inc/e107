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
 * What every request to the e107 project's own services passes: it refuses them all when the site's privacy tier is Dark, records how each of the others went, and says which of them e107 may make without being asked.
 */
class Gate
{
	/** @var string[] failure reason by cURL error number */
	private $curlReasons = array(
		5  => 'dns',
		6  => 'dns',
		7  => 'connect',
		28 => 'timeout',
		35 => 'tls',
		51 => 'tls',
		53 => 'tls',
		54 => 'tls',
		58 => 'tls',
		59 => 'tls',
		60 => 'tls',
		64 => 'tls',
		66 => 'tls',
		77 => 'tls',
		80 => 'tls',
		82 => 'tls',
		83 => 'tls',
		90 => 'tls',
		91 => 'tls',
	);

	/** @var string the reason of a failure nothing better is known about */
	private $unexplained = 'failed';

	/** @var \e_pref */
	private $config;

	/** @var Endpoints */
	private $endpoints;

	/** @var \e_file */
	private $transport;

	/** @var Attempts */
	private $attempts;

	/** @var SurveyFacts */
	private $surveyFacts;

	/**
	 * @param \e_pref $config read for the tier and the switches at every call, so one saved during the request is honoured at once
	 * @param Endpoints $endpoints
	 * @param \e_file $transport
	 * @param Attempts $attempts
	 * @param SurveyFacts $surveyFacts asked only as a core update check is requested in the Survey tier, and by {@see Gate::surveyFacts()}
	 */
	public function __construct(\e_pref $config, Endpoints $endpoints, \e_file $transport, Attempts $attempts, SurveyFacts $surveyFacts)
	{
		$this->config = $config;
		$this->endpoints = $endpoints;
		$this->transport = $transport;
		$this->attempts = $attempts;
		$this->surveyFacts = $surveyFacts;
	}

	/**
	 * @param string $endpoint an {@see Endpoints} id
	 * @return bool whether the site's privacy tier lets e107 contact the endpoint
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	public function permits($endpoint)
	{
		$this->requireEndpoint($endpoint);

		return $this->tier()->permitsContact();
	}

	/**
	 * @return Tier the site's privacy tier as its pref reads now
	 */
	public function tier()
	{
		return new Tier($this->config->get(Tier::PREF));
	}

	/**
	 * @param string $endpoint an {@see Endpoints} id
	 * @return bool false when the tier, or the endpoint's switch if {@see Endpoints::rows()} names one, keeps e107 from contacting the endpoint without an administrator asking for it; true says nothing of whether e107 ever does
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	public function permitsUnprompted($endpoint)
	{
		if(!$this->permits($endpoint))
		{
			return false;
		}

		$rows = $this->catalogue();
		$switch = $rows[$endpoint]['switch'];

		if($switch === null)
		{
			return true;
		}

		$stored = $this->config->get($switch['pref']);

		return ($stored === null) ? $switch['default'] : !empty($stored);
	}

	/**
	 * @return array[] what an administrator is told about each endpoint, as {@see Endpoints::rows()} of the endpoints this gate was built over
	 */
	public function catalogue()
	{
		return $this->endpoints->rows();
	}

	/**
	 * @param string $endpoint an {@see Endpoints} id
	 * @return array|null how the last request this gate, or another over the same records, let through to the endpoint went, as {@see Attempts::last()}
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	public function lastAttempt($endpoint)
	{
		$this->requireEndpoint($endpoint);

		return $this->attempts->last($endpoint);
	}

	/**
	 * @return string[] what a core update check sends beside its own query while the tier is Survey, as {@see SurveyFacts::all()}; the same in every tier, whether or not anything is sent
	 */
	public function surveyFacts()
	{
		return $this->surveyFacts->all();
	}

	/**
	 * @param mixed $endpoint
	 * @return void
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	private function requireEndpoint($endpoint)
	{
		if(!in_array($endpoint, $this->endpoints->ids(), true))
		{
			throw new \InvalidArgumentException('No outbound endpoint is called '.var_export($endpoint, true));
		}
	}

	/**
	 * GET an endpoint at the address kept for it, without sending or keeping cookies, and record how it went.
	 *
	 * @param string $endpoint an {@see Endpoints} id that has an address
	 * @param array $query what the request sends; while the tier is Survey a core update check sends {@see Gate::surveyFacts()} after it, under the names $query does not use
	 * @param int $timeout seconds
	 * @return Answer refused, with no request made and nothing recorded, when the tier does not permit the endpoint
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint, or is one that has no address
	 */
	public function request($endpoint, array $query = array(), $timeout = 10)
	{
		if($endpoint === Endpoints::UPDATE_CHECK && $this->tier()->sendsSurvey())
		{
			$query += $this->surveyFacts();
		}

		return $this->get($endpoint, $this->endpoints->address($endpoint, $query), $timeout);
	}

	/**
	 * GET an address its caller built, as a request to an endpoint whose transport keeps its own address, without sending or keeping cookies, and record how it went.
	 *
	 * @param string $endpoint an {@see Endpoints} id that has no address
	 * @param string $address
	 * @param int $timeout seconds
	 * @return Answer as {@see Gate::request()}
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint, or is one that has an address
	 */
	public function requestAt($endpoint, $address, $timeout = 10)
	{
		if($this->endpoints->keepsAddress($endpoint))
		{
			throw new \InvalidArgumentException('The address of '.var_export($endpoint, true).' is kept for it and is not its caller\'s to give');
		}

		return $this->get($endpoint, $address, $timeout);
	}

	/**
	 * @param string $endpoint
	 * @param string $address
	 * @param int $timeout
	 * @return Answer
	 */
	private function get($endpoint, $address, $timeout)
	{
		if(!$this->permits($endpoint))
		{
			return new Answer(Answer::REFUSED);
		}

		$body = $this->transport->getRemoteContent($address, array('timeout' => $timeout, 'cookies' => false));
		$reason = $this->failure($body);

		$this->attempts->record($endpoint, $reason === '', $reason);

		return new Answer($reason, $body, $this->transport->getErrorMessage());
	}

	/**
	 * Run a request the gate cannot carry itself, and record how it went.
	 *
	 * @param string $endpoint an {@see Endpoints} id
	 * @param callable $carry makes the request; returning false or throwing is its failure, and anything else a success
	 * @return mixed what $carry returned; false, without calling it or recording anything, when the tier does not permit the endpoint
	 * @throws \InvalidArgumentException when $endpoint is not an endpoint
	 */
	public function attempt($endpoint, $carry)
	{
		if(!$this->permits($endpoint))
		{
			return false;
		}

		$succeeded = false;

		try
		{
			$result = call_user_func($carry);
			$succeeded = ($result !== false);

			return $result;
		}
		finally
		{
			$this->attempts->record($endpoint, $succeeded, $this->unexplained);
		}
	}

	/**
	 * @param mixed $body what the transport's last request returned
	 * @return string '' when the transport reports nothing wrong and $body is not empty, otherwise the reason code
	 */
	private function failure($body)
	{
		$code = (int) $this->transport->getErrorCode();

		if(isset($this->curlReasons[$code]))
		{
			return $this->curlReasons[$code];
		}

		$message = (string) $this->transport->getErrorMessage();

		if(preg_match('/^HTTP (\d+) answer from: /', $message, $status))
		{
			return 'http-'.$status[1];
		}

		if(strpos($message, 'Empty answer from: ') === 0)
		{
			return 'empty';
		}

		if(strpos($message, 'Refused to fetch URL ') === 0)
		{
			return 'unresolved';
		}

		return ($code === 0 && $message === '' && is_string($body) && $body !== '') ? '' : $this->unexplained;
	}
}
