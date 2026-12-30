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

use e107\Database\ConnectionInterface;
use e107\Security\SealedToken;

/**
 * The challenge of a passkey ceremony, carried by its page in a sealed ticket that can be spent once.
 *
 * @internal {@see Passkeys} issues and redeems them.
 */
final class Tickets
{
	/** @var int seconds a ticket opens for */
	const LIFETIME = 600;

	/** @var int milliseconds a browser is given to make the passkey */
	const TIMEOUT = 300000;

	/** @var ConnectionInterface */
	private $db;

	/** @var SealedToken */
	private $sealed;

	/**
	 * @param ConnectionInterface $db
	 * @param SealedToken $sealed
	 */
	public function __construct(ConnectionInterface $db, SealedToken $sealed)
	{
		$this->db = $db;
		$this->sealed = $sealed;
	}

	/**
	 * @param string $purpose the ceremony, such as 'register'
	 * @param string $challenge the base64url text the browser will sign
	 * @param array<string, mixed> $claims the ceremony's own, under names other than p and c
	 * @return string
	 * @throws Refusal 'unavailable' when the site has no key to seal it with
	 */
	public function issue($purpose, $challenge, array $claims)
	{
		$ticket = $this->sealed->seal(array('p' => $purpose, 'c' => $challenge) + $claims, self::LIFETIME);

		if(!is_string($ticket))
		{
			throw new Refusal('unavailable');
		}

		return $ticket;
	}

	/**
	 * @param string $ticket untrusted text
	 * @param string $purpose the ceremony it must have been issued for
	 * @return array<string, mixed> its claims; 'c' is the challenge
	 * @throws Refusal 'ticket' when it does not open, has expired or was issued for another ceremony
	 */
	public function open($ticket, $purpose)
	{
		$claims = $this->sealed->open($ticket);

		if(
			!is_array($claims)
			|| !isset($claims['p'], $claims['c'], $claims['jti'], $claims['exp'])
			|| $claims['p'] !== $purpose
			|| !is_string($claims['c'])
			|| !is_string($claims['jti'])
			|| !preg_match('/\A[0-9a-f]{32}\z/', $claims['jti'])
			|| !is_int($claims['exp'])
		)
		{
			throw new Refusal('ticket');
		}

		return $claims;
	}

	/**
	 * Of any number of redemptions of one ticket, simultaneous ones included, at most one gets past this.
	 * Run it under autocommit, outside any transaction: inside one, simultaneous redemptions all get past it.
	 *
	 * @param array<string, mixed> $claims what {@see Tickets::open()} returned
	 * @return void
	 * @throws Refusal 'ticket' when it was spent already, 'storage' when it could not be marked spent
	 */
	public function spend(array $claims)
	{
		$marker = 'pk'.$claims['jti'];

		if(0 !== $this->markers($marker))
		{
			throw new Refusal('ticket');
		}

		if(false === $this->db->createQueryBuilder()->insert('tmp')->values(array(
			'tmp_ip'   => $marker,
			'tmp_time' => $claims['exp'],
			'tmp_info' => '',
		))->execute())
		{
			throw new Refusal('storage');
		}

		if(1 !== $this->markers($marker))
		{
			throw new Refusal('ticket');
		}
	}

	/**
	 * @param string $marker
	 * @return int how many rows hold it
	 * @throws Refusal 'storage' when the database does not answer
	 */
	private function markers($marker)
	{
		$markers = $this->db->createQueryBuilder()->select('tmp_ip')->from('tmp')->where('tmp_ip', $marker)->execute();

		if(false === $markers)
		{
			throw new Refusal('storage');
		}

		return $markers;
	}
}
