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
 * Has check_class() judge the command-line user by its own classes, through the phpunit flag, and puts the flag back; keep this in PHP 5.6 syntax.
 */
final class CommandLineClasses
{
	/** @var array[] the phpunit flag as each unfinished {@see CommandLineClasses::judge()} found it, empty when it was not set */
	private static $found = array();

	/**
	 * Sets the phpunit flag, which stops check_class() granting every class on the command line; calls nest.
	 *
	 * @return void
	 */
	public static function judge()
	{
		self::$found[] = isset($GLOBALS['_E107']['phpunit']) ? array($GLOBALS['_E107']['phpunit']) : array();
		$GLOBALS['_E107']['phpunit'] = true;
	}

	/**
	 * Puts the phpunit flag back as the matching {@see CommandLineClasses::judge()} found it.
	 *
	 * @return void
	 */
	public static function restore()
	{
		$found = array_pop(self::$found);

		if(empty($found))
		{
			unset($GLOBALS['_E107']['phpunit']);
		}
		else
		{
			$GLOBALS['_E107']['phpunit'] = $found[0];
		}
	}
}
