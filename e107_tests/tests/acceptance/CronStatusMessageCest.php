<?php

use Codeception\Example;

/**
 * Admin > Schedule Tasks shows its Status box once on each of its pages, the one Save or Cancel redirects to included, counting the tasks active as the page is drawn.
 */
class CronStatusMessageCest
{
	const FORM = '#core-cron-form';

	/** A line only the Status box prints. */
	const STATUS_LINE = '<b>Active Crons:</b>';

	/** @var int */
	private $cronId;

	public function _before(AcceptanceTester $I)
	{
		$this->cronId = $I->haveInDatabase('e107_cron', array(
			'cron_name'        => 'CronStatusMessageCest',
			'cron_category'    => 'log',
			'cron_description' => 'CronStatusMessageCest',
			'cron_function'    => '_system::cronStatusMessageCest',
			'cron_tab'         => '* * * * *',
			'cron_lastrun'     => 0,
			'cron_active'      => 0,
		));

		$I->loginAsAdmin();
	}

	/**
	 * @example {"trigger": "etrigger_submit", "fields": {"__after_submit_action": "list"}}
	 * @example {"trigger": "etrigger_cancel", "fields": {}}
	 */
	public function leavingTheEditFormShowsTheStatusBoxOnce(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('see the Status box once on the list that Save or Cancel returns me to');

		$I->amOnPage($this->editPage());
		$I->submitForm(self::FORM, $example['fields'], $example['trigger']);

		$I->seeInCurrentUrl('action=list');
		$this->seeTheStatusBoxOnce($I, 'after '.$example['trigger']);
	}

	public function eachTabShowsTheStatusBoxOnce(AcceptanceTester $I)
	{
		$I->wantTo('see the Status box once on the list, the edit form and the Setup tab');

		foreach(array('/e107_admin/cron.php', $this->editPage(), '/e107_admin/cron.php?mode=main&action=setup') as $page)
		{
			$I->amOnPage($page);
			$this->seeTheStatusBoxOnce($I, 'on '.$page);
		}
	}

	public function theStatusBoxCountsATaskSwitchedOnFromTheList(AcceptanceTester $I)
	{
		$I->wantTo('see the Active Crons count include the task I have just switched on with a batch action');

		$I->amOnPage('/e107_admin/cron.php?mode=main&action=list&searchquery=CronStatusMessageCest');
		$I->checkOption(array('css' => "input[name='multiselect[".$this->cronId."]']"));
		$I->selectOption('etrigger_batch', 'bool__cron_active__1');
		$I->click(array('css' => "button[name='e__execute_batch']"));

		$I->seeInDatabase('e107_cron', array('cron_id' => $this->cronId, 'cron_active' => 1));
		$I->assertSame(1, preg_match('#'.preg_quote(self::STATUS_LINE, '#')." <span class='badge'>(\\d+)</span>#", $I->grabPageSource(), $badge), 'the Status box after the batch');
		$I->assertSame($I->grabNumRecords('e107_cron', array('cron_active' => 1)), (int) $badge[1], 'the active tasks the Status box counts');
	}

	/**
	 * @return string the seeded task's edit form
	 */
	private function editPage()
	{
		return '/e107_admin/cron.php?mode=main&action=edit&id='.$this->cronId;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $where how the page was reached, for the failure message
	 * @return void
	 */
	private function seeTheStatusBoxOnce(AcceptanceTester $I, $where)
	{
		$I->assertSame(1, substr_count($I->grabPageSource(), self::STATUS_LINE), 'the Status box '.$where);
	}
}
