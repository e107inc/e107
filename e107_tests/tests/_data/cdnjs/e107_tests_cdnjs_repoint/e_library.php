<?php
/** Fixture plugin library: re-points core's Bootstrap 5 at another jsDelivr copy and gives Bootstrap 4's script as a plain list. */

if(!defined('e107_INIT')) { exit; }

class e107_tests_cdnjs_repoint_library
{
	public function config()
	{
		return array('e107_tests_cdnjs_repoint' => array('name' => 'cdnjs re-point fixture'));
	}

	public function config_alter(&$libraries)
	{
		$libraries['cdn.bootstrap5']['library_path'] = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.2';
		$libraries['cdn.bootstrap4']['files']['js'] = array('dist/js/bootstrap.min.js');
	}
}
