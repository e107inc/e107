<?php
/** Fixture plugin library: gives core's Bootstrap 5 an unminified variant under npm's dist/ file names. */

if(!defined('e107_INIT')) { exit; }

class e107_tests_cdnjs_variant_library
{
	public function config()
	{
		return array('e107_tests_cdnjs_variant' => array('name' => 'cdnjs variant fixture'));
	}

	public function config_alter(&$libraries)
	{
		$libraries['cdn.bootstrap5']['variants']['dev']['files'] = array('js' => array('dist/js/bootstrap.bundle.js'), 'css' => array('dist/css/bootstrap.css'));
	}
}
