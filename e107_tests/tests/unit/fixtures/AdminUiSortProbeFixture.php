<?php

/**
 * A list over a scratch table, put in order by dragging its rows, for a caller every check lets through.
 *
 * e_HANDLER.'admin_ui.php' must already be loaded when this file is included.
 */
class AdminUiSortProbeFixture extends e_admin_ui
{
	protected $table = 'admin_ui_sort_probe';

	protected $pid = 'probe_id';

	protected $sortField = 'probe_order';

	protected $fields = array(
		'probe_id'    => array('title' => 'ID', 'type' => 'number', 'data' => 'int'),
		'probe_order' => array('title' => 'Order', 'type' => 'number', 'data' => 'int'),
	);

	public function __construct()
	{
		$this->setRequest(new e_admin_request('mode=main&action=sort'));
	}

	protected function hasModeRouteAccess($action)
	{
		return true;
	}

	protected function checkRequestToken()
	{
		return true;
	}
}
