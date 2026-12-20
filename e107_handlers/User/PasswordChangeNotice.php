<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use e107\Passkey\Passkeys;
use InvalidArgumentException;

/**
 * What a member whose password has just changed is told about the passkeys their account also has; it removes none.
 */
final class PasswordChangeNotice
{
	/** @var Passkeys */
	private $passkeys;

	/** @var string[] */
	private $template;

	/**
	 * @internal usersettings.php and fpw.php build it.
	 * @param Passkeys $passkeys
	 * @param array $template the 'password_changed' entry of passkey_template.php: 'one' and 'many', where [x] stands for how many and [y] for the link; 'link', the link's words; 'wrapper', the block around {---}
	 */
	public function __construct(Passkeys $passkeys, array $template)
	{
		foreach(array('one', 'many', 'link', 'wrapper') as $key)
		{
			if(!isset($template[$key]) || !is_string($template[$key]))
			{
				throw new InvalidArgumentException('The notice needs its texts for one, many and the link, and its wrapper.');
			}
		}

		$this->passkeys = $passkeys;
		$this->template = $template;
	}

	/**
	 * Call it on the page shown once a member's password has changed.
	 *
	 * @param int $userId the member's
	 * @param string $href where the member reviews their passkeys
	 * @return string the block of HTML; '' unless passkeys are switched on and the account has any
	 */
	public function render($userId, $href)
	{
		if(!is_int($userId) || !is_string($href))
		{
			throw new InvalidArgumentException('An account is named by its id and the address is a string.');
		}

		if(!$this->passkeys->isSwitchedOn())
		{
			return '';
		}

		$count = count($this->passkeys->getPasskeysOf($userId));

		if(0 === $count)
		{
			return '';
		}

		$link = "<a href='".htmlspecialchars($href, ENT_QUOTES, 'UTF-8')."'>".$this->template['link'].'</a>';
		$notice = str_replace(array('[x]', '[y]'), array((string) $count, $link), $this->template[1 === $count ? 'one' : 'many']);

		return str_replace('{---}', $notice, $this->template['wrapper']);
	}
}
