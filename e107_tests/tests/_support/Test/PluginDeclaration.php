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
 * The plugin.xml of a fixture plugin, for unit tests and Cests alike; keep this in PHP 5.6 syntax.
 */
class PluginDeclaration
{
	/**
	 * @param string $folder the plugin's folder, also its name
	 * @param bool $installRequired false makes the plugin scan store it as installed
	 * @param string $inner further elements inside e107Plugin, such as commentID
	 * @param string $version
	 * @return string
	 */
	public static function xml($folder, $installRequired = true, $inner = '', $version = '1.0')
	{
		return '<?xml version="1.0" encoding="utf-8"?>'."\n"
			.'<e107Plugin name="'.$folder.'" version="'.$version.'" date="2026-10-12" compatibility="2.0" installRequired="'.($installRequired ? 'true' : 'false').'">'
			.'<author name="e107 Inc." url="https://e107.org" /><description>Fixture</description><category>misc</category>'
			.$inner.'</e107Plugin>'."\n";
	}
}
