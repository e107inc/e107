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
 * A site's privacy tier, as its stored pref reads.
 */
class Tier
{
	const DARK = 'dark';
	const FUNCTIONAL = 'functional';
	const SURVEY = 'survey';

	const PREF = 'privacy_tier';

	/** The names of the tiers an administrator is offered, in the order they are shown, comma separated. */
	const OFFERED = self::FUNCTIONAL.','.self::DARK.','.self::SURVEY;

	/** @var string */
	private $name;

	/**
	 * @param mixed $stored the pref's value; a tier's name in any case, with or without surrounding space, reads as that tier and anything else as Functional
	 */
	public function __construct($stored)
	{
		$name = is_string($stored) ? strtolower(trim($stored)) : '';

		$this->name = in_array($name, array(self::DARK, self::FUNCTIONAL, self::SURVEY), true) ? $name : self::FUNCTIONAL;
	}

	/**
	 * @return string {@see Tier::DARK}, {@see Tier::FUNCTIONAL} or {@see Tier::SURVEY}
	 */
	public function name()
	{
		return $this->name;
	}

	/**
	 * @return bool false only in Dark
	 */
	public function permitsContact()
	{
		return $this->name !== self::DARK;
	}

	/**
	 * @return bool true only in Survey
	 */
	public function sendsSurvey()
	{
		return $this->name === self::SURVEY;
	}
}
