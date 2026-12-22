<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\Admin;

use e107\User\SignInMethodHealth;

/**
 * Tells the main administrator which of Alternate Authentication's chosen methods this server lost, what that does to sign-ins, and what to change.
 *
 * @internal
 */
class SignInMethodNotice
{
	/** @var SignInMethodHealth */
	private $health;

	/** @var string[] in the order a sign-in tries them */
	private $methods;

	/** @var bool */
	private $refusesWithoutConnection;

	/** @var bool */
	private $goesOnAfterRejection;

	/** @var \e_parse */
	private $parser;

	/**
	 * @param SignInMethodHealth $health
	 * @param array $pref the core preferences
	 * @param \e_parse $parser
	 */
	public function __construct(SignInMethodHealth $health, array $pref, $parser)
	{
		$this->health = $health;
		$this->methods = array(varset($pref['auth_method'], 'e107'), varset($pref['auth_method2'], 'none'));
		$this->refusesWithoutConnection = !varset($pref['auth_noconn'], true);
		$this->goesOnAfterRejection = (bool) varset($pref['auth_badpassword'], true);
		$this->parser = $parser;
	}

	/**
	 * @return string[] HTML, one warning a lost method
	 */
	public function messages()
	{
		$text = ADLAN_SIGN_IN_METHOD_LOST.' '.$this->effectOnSignIns().' '.ADLAN_SIGN_IN_METHOD_LOST_REMEDY;
		$messages = array();

		foreach(array_unique($this->methods) as $method)
		{
			if($this->isLost($this->health->stateOf($method)))
			{
				$messages[] = $this->parser->lanVars($text, array('x' => $method, 'y' => e_PLUGIN_ABS.'alt_auth/alt_auth_conf.php'));
			}
		}

		return $messages;
	}

	/**
	 * Follows {@see \userlogin::login()} through the chosen methods.
	 *
	 * @return string empty when a method that is not lost has the last word
	 */
	private function effectOnSignIns()
	{
		$last = count($this->methods) - 1;
		$oneWorks = false;

		foreach($this->methods as $position => $method)
		{
			$state = $this->health->stateOf($method);

			if($method === 'e107' && $position === 0)
			{
				return '';
			}

			if($state === SignInMethodHealth::REFUSES && ($this->refusesWithoutConnection || $position === $last))
			{
				return $oneWorks ? '' : ADLAN_SIGN_IN_METHOD_LOST_REFUSES;
			}

			if(!in_array($method, array('e107', 'none'), true) && !$this->isLost($state))
			{
				if($position === $last || !$this->goesOnAfterRejection)
				{
					return '';
				}

				$oneWorks = true;
			}
		}

		return ADLAN_SIGN_IN_METHOD_LOST_ADMITS;
	}

	/**
	 * @param string|null $state
	 * @return bool
	 */
	private function isLost($state)
	{
		return $state === SignInMethodHealth::REFUSES || $state === SignInMethodHealth::ADMITS;
	}
}
