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
 * The entries {@see \ecache} keeps for pages and menus, as a test empties them or ages them.
 */
final class ContentCache
{
	/**
	 * @param string $directory the content cache directory
	 * @return void
	 */
	public static function purge($directory)
	{
		foreach(self::entries($directory) as $file)
		{
			@unlink($file);
		}
	}

	/**
	 * Dates every entry back, as though each had been written $seconds ago.
	 *
	 * @param string $directory the content cache directory
	 * @param int $seconds
	 * @return void
	 */
	public static function backdate($directory, $seconds)
	{
		foreach(self::entries($directory) as $file)
		{
			touch($file, time() - $seconds);
		}
	}

	/**
	 * @param string $directory
	 * @return string[]
	 */
	private static function entries($directory)
	{
		return glob(rtrim($directory, '/').'/C_*.cache.php') ?: array();
	}
}
