<?php

/**
 * The download limits form changes and removes download limits, and no other row of the table they share.
 */
class DownloadLimitsSaveCest
{
	const LIMITS = '/e107_plugins/download/admin_download.php?mode=main&action=limits';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->haveSitePrefUntilAfter('download_limits', 1);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aLimitIsChangedAndRemoved(AcceptanceTester $I)
	{
		$changed = $this->haveRow($I, 'download_limit');
		$removed = $this->haveRow($I, 'download_limit');

		$this->saveLimits($I, $changed, $removed);

		$I->seeInDatabase('e107_generic', array('gen_id' => $changed, 'gen_user_id' => 7, 'gen_ip' => '7', 'gen_intdata' => 7, 'gen_chardata' => '7'));
		$I->dontSeeInDatabase('e107_generic', array('gen_id' => $removed));
		$I->seeInDatabase('e107_admin_log', $this->changeLogged($changed));
	}

	public function anotherKindOfRowStaysAsItWas(AcceptanceTester $I)
	{
		$changed = $this->haveRow($I, 'dllimq4');
		$removed = $this->haveRow($I, 'dllimq4');

		$this->saveLimits($I, $changed, $removed);

		foreach(array($changed, $removed) as $id)
		{
			$I->seeInDatabase('e107_generic', array('gen_id' => $id, 'gen_user_id' => 1, 'gen_ip' => '2', 'gen_intdata' => 3, 'gen_chardata' => '4'));
		}

		$I->dontSeeInDatabase('e107_admin_log', $this->changeLogged($changed));
	}

	/**
	 * @param int $id
	 * @return array the log entry that says the limit was changed
	 */
	private function changeLogged($id)
	{
		return array('dblog_eventcode' => 'DOWNL_10', 'dblog_remarks like' => $id.', %');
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
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'download'));
		$I->loginAsDelegatedAdmin('dllimq4', 'P'.$plugin);

		$numbers = array($changed => '7', $removed => '');
		$I->sendPostRequest(self::LIMITS, array(
			'updatelimits' => 1,
			'download_limits' => 'on',
			'count_num'  => $numbers,
			'count_days' => $numbers,
			'bw_num'     => $numbers,
			'bw_days'    => $numbers,
			'e-token'    => $I->grabFreshAdminToken(self::LIMITS),
		));
	}
}
