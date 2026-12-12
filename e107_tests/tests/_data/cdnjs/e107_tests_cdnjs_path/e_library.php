<?php
/** Fixture plugin library: keeps core's Bootstrap 5 address but moves dist/ from its file names into its path. */

if(!defined('e107_INIT')) { exit; }

class e107_tests_cdnjs_path_library
{
	public function config()
	{
		return array('e107_tests_cdnjs_path' => array('name' => 'cdnjs path fixture'));
	}

	public function config_alter(&$libraries)
	{
		$libraries['cdn.bootstrap5']['path'] = 'dist';
		$libraries['cdn.bootstrap5']['files'] = array('js' => array('js/bootstrap.bundle.min.js'), 'css' => array('css/bootstrap.min.css'));
	}
}
