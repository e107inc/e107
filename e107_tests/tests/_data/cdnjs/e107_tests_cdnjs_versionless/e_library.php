<?php
/** Fixture plugin library: defines its own copies of core's Bootstrap 4 and 5 without a version, and Bootstrap 4's without a file to read it from. */

if(!defined('e107_INIT')) { exit; }

class e107_tests_cdnjs_versionless_library
{
	public function config()
	{
		$core = new core_library();
		$libraries = $core->config();
		unset($libraries['cdn.bootstrap4']['version'], $libraries['cdn.bootstrap4']['version_arguments'], $libraries['cdn.bootstrap5']['version']);

		return array('cdn.bootstrap4' => $libraries['cdn.bootstrap4'], 'cdn.bootstrap5' => $libraries['cdn.bootstrap5']);
	}
}
