<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107\Passkey\Passkey;
use e107\Passkey\Passkeys;
use e107\Passkey\Refusal;

/**
 * The passkeys service with each call recorded, and a {@see Refusal} thrown where a test asks for one.
 */
final class RecordingPasskeys extends Passkeys
{
	/** @var Passkeys */
	private $inner;

	/** @var array[] */
	private $calls;

	/** @var array<string, Refusal> */
	private $refusals;

	/**
	 * @param Passkeys $inner
	 * @param array[] $calls
	 * @param array<string, Refusal> $refusals
	 */
	public function __construct(Passkeys $inner, array &$calls, array &$refusals)
	{
		$this->inner = $inner;
		$this->calls = &$calls;
		$this->refusals = &$refusals;
	}

	public function isSwitchedOn()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function isAvailable()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function isAvailableAtSiteUrl()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function getObstacles()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function getPasskeysOf($userId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function isForThisSite(Passkey $passkey)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function isRequiredFor($userId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function requireFor($userId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function stopRequiringFor($userId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function beginRegistration($userId, $loginName, $displayName, $sessionKey, $name)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function finishRegistration($ticket, $response, $userId, $sessionKey)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function beginSignIn()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function verifySignIn($ticket, $response)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function recordUse(Passkey $passkey)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function rename($userId, $passkeyId, $name)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function remove($userId, $passkeyId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function forgetAccount($userId)
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	public function forgetDeletedAccounts()
	{
		return $this->call(__FUNCTION__, func_get_args());
	}

	/**
	 * @param string $method
	 * @param array $arguments
	 * @return mixed
	 */
	private function call($method, array $arguments)
	{
		$this->calls[] = array_merge(array($method), $arguments);

		if(isset($this->refusals[$method]))
		{
			throw $this->refusals[$method];
		}

		return call_user_func_array(array($this->inner, $method), $arguments);
	}
}
