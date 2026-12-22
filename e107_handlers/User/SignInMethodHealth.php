<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\User;

/**
 * Remembers whether this server could run each of Alternate Authentication's sign-in methods, and with that whether losing one may refuse sign-ins.
 *
 * @internal
 */
class SignInMethodHealth
{
	/** It has signed somebody in, and has not been lost since. */
	const WORKS = 'works';

	/** Lost after it had worked: sign-ins follow the "Failed connection action" setting. */
	const REFUSES = 'refuses';

	/** Lost, and never seen working: sign-ins go on with the passwords this site stored, as they did before this was remembered. */
	const ADMITS = 'admits';

	/** The auth_type of these rows of the alt_auth table, where a method's own settings carry its name. */
	const AUTH_TYPE = 'health';

	/** @var \e_db */
	private $db;

	/**
	 * @param \e_db $db a handle nothing else uses, because this takes it off the visitor's language: a method is lost in all of them
	 */
	public function __construct($db)
	{
		$db->mySQLlanguage = '';
		$this->db = $db;
	}

	/**
	 * @param string $method e.g. 'ldap'
	 * @return void
	 */
	public function worked($method)
	{
		$this->change($method, $this->stateOf($method), self::WORKS);
	}

	/**
	 * @param string $method
	 * @return bool whether the site relied on it, so that stored passwords may not take its place
	 */
	public function lost($method)
	{
		$state = $this->stateOf($method);
		$reliedOn = $state === self::WORKS || $state === self::REFUSES;
		$this->change($method, $state, $reliedOn ? self::REFUSES : self::ADMITS);

		return $reliedOn;
	}

	/**
	 * @param string $method
	 * @return string|null one of this class's states, null before the first sign-in that tells
	 */
	public function stateOf($method)
	{
		$row = $this->db->createQueryBuilder()->select('auth_parmval')->from('alt_auth')
			->where('auth_type', self::AUTH_TYPE)
			->where('auth_parmname', $method)
			->fetchRow();

		return isset($row['auth_parmval']) ? $row['auth_parmval'] : null;
	}

	/**
	 * @param string $method
	 * @param string|null $old
	 * @param string $new
	 * @return void
	 */
	private function change($method, $old, $new)
	{
		if($old === null)
		{
			$this->db->createQueryBuilder()->insert('alt_auth')
				->values(array('auth_type' => self::AUTH_TYPE, 'auth_parmname' => $method, 'auth_parmval' => $new))
				->execute();
		}
		elseif($old !== $new)
		{
			$this->db->createQueryBuilder()->update('alt_auth')
				->set('auth_parmval', $new)
				->where('auth_type', self::AUTH_TYPE)
				->where('auth_parmname', $method)
				->execute();
		}
	}
}
