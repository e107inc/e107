<?php
/** Fixture plugin library: defines its own copy of core's x-editable without the unminified variant. */

if(!defined('e107_INIT')) { exit; }

class e107_tests_cdnjs_editable_bare_library
{
	public function config()
	{
		$core = new core_library();
		$libraries = $core->config();
		$libraries['cdn.bootstrap.editable']['variants'] = array();

		return array('cdn.bootstrap.editable' => $libraries['cdn.bootstrap.editable']);
	}
}
