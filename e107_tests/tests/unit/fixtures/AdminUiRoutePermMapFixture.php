<?php

/**
 * A dispatcher with one mode, served by {@see AdminUiDefaultActionProbeFixture} with 'list' as its default action, whose permission map the test sets, answering for an administrator who holds the perm codes it is given.
 *
 * e_HANDLER.'admin_ui.php' and AdminUiDefaultActionProbeFixture.php must already be loaded when this file is included.
 */
class AdminUiRoutePermMapDispatcherFixture extends e_admin_dispatcher
{
	/** @var string[] */
	private $held;

	/**
	 * @param string|array|null $perm the page's $perm
	 * @param string[] $held perm codes the administrator holds, '0' for a main administrator
	 * @param string $action the action requested
	 * @param array $access the page's $access
	 */
	public function __construct($perm, array $held, $action = 'list', array $access = array())
	{
		$this->perm = $perm;
		$this->held = $held;
		$this->access = $access;
		$this->modes = array('main' => array('controller' => 'AdminUiDefaultActionProbeFixture'));

		$request = new e_admin_request('mode=main&action='.$action);
		$this->setRequest($request->setDefaultAction('list'));
	}

	/**
	 * @param string $perm
	 * @return bool
	 */
	protected function checkAdminPermCode($perm)
	{
		return in_array('0', $this->held, true) || array_intersect(explode('|', (string) $perm), $this->held) !== array();
	}
}
