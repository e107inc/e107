<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Admin;

use e107\Http\MembersOnlyException;

/**
 * Members-only exceptions as an administrator reads them: each line with what it opens. Its phrases are in the admin's lan_prefs.php.
 */
final class MembersOnlyExceptionList
{
	/**
	 * @param MembersOnlyException[] $exceptions
	 * @return string an HTML list, '' when there are none
	 */
	public static function render(array $exceptions)
	{
		$items = '';

		foreach($exceptions as $exception)
		{
			$items .= '<li><code>'.self::escape($exception->getText()).'</code>: '.self::describe($exception).'</li>';
		}

		return $items === '' ? '' : '<ul>'.$items.'</ul>';
	}

	/**
	 * @param MembersOnlyException $exception
	 * @return string
	 */
	private static function describe(MembersOnlyException $exception)
	{
		$path = $exception->getPath();
		$isOnHost = $exception->getHost() !== '';
		$host = $exception->opensSite() ? $exception->getText() : $exception->getHost();
		$texts = array();

		if($exception->opensSite())
		{
			$texts[] = LAN_PREFS_MEMBERSONLY_OPENS_SITE;
		}

		if($exception->opensFrontPage())
		{
			$texts[] = $isOnHost ? LAN_PREFS_MEMBERSONLY_OPENS_FRONT_PAGE_ON_HOST : LAN_PREFS_MEMBERSONLY_OPENS_FRONT_PAGE;
		}

		if($path !== '' && $isOnHost)
		{
			$texts[] = LAN_PREFS_MEMBERSONLY_OPENS_ON_HOST;
		}
		elseif($path !== '')
		{
			$texts[] = substr($path, -4) === '.php' ? LAN_PREFS_MEMBERSONLY_OPENS_SCRIPT : LAN_PREFS_MEMBERSONLY_OPENS_ADDRESS;
		}

		return \e107::getParser()->lanVars($texts ? implode('; ', $texts) : LAN_PREFS_MEMBERSONLY_OPENS_NOTHING, array('x' => self::escape($path), 'y' => self::escape($host)));
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function escape($text)
	{
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}
