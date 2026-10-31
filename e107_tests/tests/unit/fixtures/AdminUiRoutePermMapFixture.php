<?php

/**
 * A dispatcher with one mode, served by {@see AdminUiDefaultActionProbeFixture} with 'list' as its default action, whose permission map the test sets.
 *
 * e_HANDLER.'admin_ui.php' and AdminUiDefaultActionProbeFixture.php must already be loaded when this file is included.
 */
class AdminUiRoutePermMapDispatcherFixture extends e_admin_dispatcher
{
	/**
	 * @param string|array|null $perm the page's $perm
	 * @param string $action the action requested
	 * @param array $access the page's $access
	 */
	public function __construct($perm, $action = 'list', array $access = array())
	{
		$this->perm = $perm;
		$this->access = $access;
		$this->modes = array('main' => array('controller' => 'AdminUiDefaultActionProbeFixture'));

		$request = new e_admin_request('mode=main&action='.$action);
		$this->setRequest($request->setDefaultAction('list'));
	}
}
