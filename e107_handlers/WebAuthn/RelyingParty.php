<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\WebAuthn;

use InvalidArgumentException;

/**
 * The site as a WebAuthn relying party: its RP ID and the origins a ceremony may come from.
 */
final class RelyingParty
{
	/** @var string */
	private $id;

	/** @var list<string> */
	private $origins;

	/**
	 * @param string $id the RP ID, a host name such as 'example.org'
	 * @param list<string> $origins each origin accepted, written exactly as a browser reports it, such as 'https://example.org'
	 */
	public function __construct($id, array $origins)
	{
		if(!is_string($id) || $id === '')
		{
			throw new InvalidArgumentException('An RP ID is a non-empty string.');
		}

		if($origins === array())
		{
			throw new InvalidArgumentException('A relying party accepts at least one origin.');
		}

		foreach($origins as $origin)
		{
			if(!is_string($origin) || $origin === '')
			{
				throw new InvalidArgumentException('An origin is a non-empty string.');
			}
		}

		$this->id = $id;
		$this->origins = array_values($origins);
	}

	/**
	 * @return string
	 */
	public function getId()
	{
		return $this->id;
	}

	/**
	 * Exact and case-sensitive: no normalising of case, port or trailing slash.
	 *
	 * @param string $origin
	 * @return bool
	 */
	public function hasOrigin($origin)
	{
		if(!is_string($origin))
		{
			throw new InvalidArgumentException('An origin is a string.');
		}

		return in_array($origin, $this->origins, true);
	}
}
