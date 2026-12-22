<?php

/**
 * The private message limits form changes and removes message limits, and no other row of the table they share.
 */
class PmLimitsSaveCest
{
	const LIMITS = '/e107_plugins/pm/admin_config.php?mode=main&action=limits';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('pm');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('pm');
		$I->dropPluginProbe();
	}

	public function aLimitIsChangedAndRemoved(AcceptanceTester $I)
	{
		$changed = $this->haveRow($I, 'pm_limit');
		$removed = $this->haveRow($I, 'pm_limit');

		$this->saveLimits($I, $changed, $removed);

		$I->seeInDatabase('e107_generic', array('gen_id' => $changed, 'gen_user_id' => 7, 'gen_ip' => '7', 'gen_intdata' => 7, 'gen_chardata' => '7'));
		$I->dontSeeInDatabase('e107_generic', array('gen_id' => $removed));
	}

	public function anotherKindOfRowStaysAsItWas(AcceptanceTester $I)
	{
		$changed = $this->haveRow($I, 'fixture_other');
		$removed = $this->haveRow($I, 'fixture_other');

		$this->saveLimits($I, $changed, $removed);

		foreach(array($changed, $removed) as $id)
		{
			$I->seeInDatabase('e107_generic', array('gen_id' => $id, 'gen_user_id' => 1, 'gen_ip' => '2', 'gen_intdata' => 3, 'gen_chardata' => '4'));
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $type
	 * @return int
	 */
	private function haveRow(AcceptanceTester $I, $type)
	{
		return (int) $I->haveInDatabase('e107_generic', array(
			'gen_type' => $type, 'gen_datestamp' => 253, 'gen_user_id' => 1, 'gen_ip' => '2', 'gen_intdata' => 3, 'gen_chardata' => '4',
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $changed the row whose four numbers are posted as 7
	 * @param int $removed the row whose four numbers are posted blank
	 */
	private function saveLimits(AcceptanceTester $I, $changed, $removed)
	{
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'pm'));
		$I->loginAsDelegatedAdmin('pmlimits', 'P'.$plugin);

		$numbers = array($changed => '7', $removed => '');
		$I->sendPostRequest(self::LIMITS, array(
			'updatelimits' => 1,
			'pm_limits'    => 1,
			'inbox_count'  => $numbers,
			'outbox_count' => $numbers,
			'inbox_size'   => $numbers,
			'outbox_size'  => $numbers,
			'e-token'      => $I->grabFreshAdminToken(self::LIMITS),
		));
	}
}
