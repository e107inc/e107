<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

use InvalidArgumentException;

/**
 * {@see Passkeys} would not do what it was asked.
 */
class Refusal extends \Exception
{
	/** @var string[] */
	private static $reasons = array('unavailable', 'account', 'ticket', 'name', 'cap', 'response', 'duplicate', 'storage');

	/** @var string */
	private $reason;

	/**
	 * @internal {@see Passkeys} and {@see Tickets} throw it.
	 * @param string $reason one of the tokens {@see Refusal::getReason()} lists
	 */
	public function __construct($reason)
	{
		if(!in_array($reason, self::$reasons, true))
		{
			throw new InvalidArgumentException('A refusal is named by one of its fixed tokens.');
		}

		parent::__construct($reason);

		$this->reason = $reason;
	}

	/**
	 * Never give 'duplicate' a message of its own: it would tell a member that someone has that passkey stored.
	 *
	 * @return string 'unavailable' (passkeys cannot be used now), 'account' (no such account), 'ticket' (the ticket does not open for this account and session, or was spent), 'name', 'cap' (the account holds the most passkeys it may), 'response' (the browser's answer does not hold), 'duplicate' (that passkey is stored already) or 'storage' (the database or the random number generator failed)
	 */
	public function getReason()
	{
		return $this->reason;
	}
}
