<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Cache;

/**
 * Tells copies made by one release of e107 from those of another.
 */
class Release
{
	/** @var string|null */
	private static $ofFiles;

	/**
	 * Put this in the name or address of anything one release made and the next must not reuse.
	 *
	 * @return string changes with ver.php, and once more when a main administrator opens the start page of the admin area, which stores the new version
	 */
	public static function getFingerprint()
	{
		if(self::$ofFiles === null)
		{
			$file = e_ADMIN.'ver.php';
			self::$ofFiles = is_readable($file) ? (string) md5_file($file) : '';
		}

		return self::$ofFiles.defset('e_VERSION', '');
	}
}
