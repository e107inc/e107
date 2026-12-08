<?php
/** Fixture theme library: points core's local Bootstrap 5 at the theme's own folder and declares that copy's version, as a theme that bundles its own copy does. */

if(!defined('e107_INIT')) { exit; }

class theme_library
{
	public function config_alter(&$libraries)
	{
		$libraries['bootstrap5']['library_path'] = '{THEME}';
		$libraries['bootstrap5']['path'] = '';
		$libraries['bootstrap5']['version'] = '5.0.0-librarypath';
	}
}
