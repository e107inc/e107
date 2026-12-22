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
 * The engines a browser test of the editor runs its cases under.
 */
trait EditorEngineCases
{
	/**
	 * @return array[] every engine, each a folder name under the plugin's engines/, as a case
	 */
	protected function engines()
	{
		return array(array('engine' => 'tinymce4'));
	}
}
