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
	private static $reasons = array('unavailable', 'account', 'ticket', 'name', 'cap', 'response', 'duplicate', 'storage', 'required');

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
	 * @return string 'unavailable' (passkeys cannot be used now), 'account' (no such account, or not the one the passkey was made for), 'ticket' (the ticket does not open for this account and session, or was spent), 'name', 'cap' (the account holds the most passkeys it may), 'response' (the browser's answer does not hold), 'duplicate' (that passkey is stored already), 'storage' (the database, a stored passkey or the random number generator failed) or 'required' (always asking for a passkey needs one made for the site's address: the account has none, or would be left with none)
	 */
	public function getReason()
	{
		return $this->reason;
	}

	/**
	 * Call it to tell a form that only needs to be sent again from every other refusal.
	 *
	 * @return bool whether the ticket had expired, was spent already or was issued to another session or account
	 */
	public function isTicketFault()
	{
		return 'ticket' === $this->reason;
	}
}
