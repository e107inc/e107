<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * The Import plugin's setup, working on the folder the test gives it.
 */
class import_setup_double extends import_setup
{
	/**
	 * @param string $folder with a trailing slash
	 */
	public function __construct($folder)
	{
		$this->folder = $folder;
	}
}
