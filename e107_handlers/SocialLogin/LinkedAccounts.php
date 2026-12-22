<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\SocialLogin;

/**
 * Finds the accounts linked to an identity that a social login provider vouched for.
 *
 * @internal
 */
class LinkedAccounts
{
	/** @var \e_db */
	private $db;

	/**
	 * @param \e_db $db
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param string $identity {@see \e_user_provider::userId()}: the provider's name, in any letter case, then an underscore and the provider's own identifier, which has to be the stored one exactly
	 * @return array[] the user row of each account linked to it
	 */
	public function rowsFor($identity)
	{
		$rows = $this->db->createQueryBuilder()->select('*')->from('user')->where('user_xup', $identity)->fetchAll();

		$linked = array();
		foreach ($rows as $row)
		{
			if (self::split($row['user_xup']) === self::split($identity))
			{
				$linked[] = $row;
			}
		}

		return $linked;
	}

	/**
	 * @param string $identity
	 * @return string[] the provider's name in lower case, and its identifier
	 */
	private static function split($identity)
	{
		list($provider, $identifier) = array_pad(explode('_', (string) $identity, 2), 2, '');

		return array(\eShims::strtolower($provider), $identifier);
	}
}
