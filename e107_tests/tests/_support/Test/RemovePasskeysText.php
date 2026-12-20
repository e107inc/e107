<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The Users list's Remove passkeys action and what it says, as the Cests of both suites expect them.
 */
final class RemovePasskeysText
{
	/** The Users list, below the site's address. */
	const USERS_LIST = '/e107_admin/users.php?mode=main&action=list';

	/** What the member's mail says once an administrator has removed their passkeys. */
	const MAILED = 'an administrator removed passkeys from your account at';

	/** How the success message starts, before the count. */
	const REMOVED = 'Passkeys removed:';

	/**
	 * @param string $name the account's login name, as it stands where the question is read
	 * @return string the question put before another account's passkeys are removed
	 */
	public static function question($name)
	{
		return 'Remove every passkey from '.$name.'? This signs '.$name.' out everywhere, and cannot be undone.';
	}

	/**
	 * @param string $name the administrator's own login name, as it stands where the question is read
	 * @return string the question put before an administrator's own passkeys are removed
	 */
	public static function ownQuestion($name)
	{
		return 'Remove every passkey from your own account ('.$name.')? This signs you out everywhere except in this browser, and cannot be undone.';
	}

	/**
	 * @param int $count
	 * @return string the success message
	 */
	public static function removed($count)
	{
		return self::REMOVED.' '.$count.'.';
	}
}
