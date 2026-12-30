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
 * One stored passkey, as its owner may see it.
 */
final class Passkey
{
	/** @var int */
	private $id;

	/** @var int */
	private $userId;

	/** @var string */
	private $name;

	/** @var int */
	private $created;

	/** @var int */
	private $lastUsed;

	/** @var string */
	private $relyingPartyId;

	/**
	 * @internal {@see Passkeys} makes these from what it stores.
	 * @param int $id
	 * @param int $userId
	 * @param string $name
	 * @param int $created
	 * @param int $lastUsed
	 * @param string $relyingPartyId
	 */
	public function __construct($id, $userId, $name, $created, $lastUsed, $relyingPartyId)
	{
		foreach(array($id, $userId, $created, $lastUsed) as $number)
		{
			if(!is_int($number))
			{
				throw new InvalidArgumentException('A passkey\'s id, account and times are integers.');
			}
		}

		if(!is_string($name) || !is_string($relyingPartyId))
		{
			throw new InvalidArgumentException('A passkey\'s name and address are strings.');
		}

		$this->id = $id;
		$this->userId = $userId;
		$this->name = $name;
		$this->created = $created;
		$this->lastUsed = $lastUsed;
		$this->relyingPartyId = $relyingPartyId;
	}

	/**
	 * @return int
	 */
	public function getId()
	{
		return $this->id;
	}

	/**
	 * @return int the account it belongs to
	 */
	public function getUserId()
	{
		return $this->userId;
	}

	/**
	 * Plain text as its owner typed it: escape it wherever it is printed.
	 *
	 * @return string
	 */
	public function getName()
	{
		return $this->name;
	}

	/**
	 * @return int unix time
	 */
	public function getCreated()
	{
		return $this->created;
	}

	/**
	 * @return int unix time, 0 for never
	 */
	public function getLastUsed()
	{
		return $this->lastUsed;
	}

	/**
	 * A passkey signs in only at an address whose relying party has this ID.
	 *
	 * @return string the host it was made for, such as 'example.org'
	 */
	public function getRelyingPartyId()
	{
		return $this->relyingPartyId;
	}
}
