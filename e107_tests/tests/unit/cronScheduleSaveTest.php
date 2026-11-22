<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin > Schedule Tasks saves a schedule made of the values its lists offer, and refuses any other.
 *
 * @see e107_admin/cron.php  cron_admin_ui::beforeUpdate()
 */
class cronScheduleSaveTest extends \Test\Unit
{
	const STORED = '* * * * *';

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');
	}

	protected function _after()
	{
		putenv('QUERY_STRING');
		\Test\CoreTable::drop('admin_history');
	}

	public function testAScheduleChosenFromTheListsIsSaved()
	{
		self::assertSame('0,30 0,6,12,18 1,15 * 1,5', $this->scheduleAfterSaving(array(
			'minute'  => array('0', '30'),
			'hour'    => array('0,6,12,18'),
			'day'     => array('1', '15'),
			'month'   => array('*'),
			'weekday' => array('1', '5'),
		)));
	}

	public function testAScheduleHoldingAValueTheListsDoNotOfferIsRefused()
	{
		self::assertSame(self::STORED, $this->scheduleAfterSaving(array(
			'minute'  => array('0-99999999'),
			'hour'    => array('*'),
			'day'     => array('*'),
			'month'   => array('*'),
			'weekday' => array('*'),
		)));
	}

	/**
	 * Posts the task's edit form with $tab as the schedule's lists, as the main administrator.
	 *
	 * @param array<string, string[]> $tab what each of the schedule's five lists posts
	 * @return string cron_tab as stored afterwards
	 */
	private function scheduleAfterSaving(array $tab)
	{
		$db = e107::getDb();
		self::assertNotFalse($db->createQueryBuilder()->insert('cron')->values(array(
			'cron_name'        => 'cronScheduleSaveTest',
			'cron_category'    => 'log',
			'cron_description' => 'cronScheduleSaveTest',
			'cron_function'    => '_system::procBanRetrigger',
			'cron_tab'         => self::STORED,
			'cron_lastrun'     => 0,
			'cron_active'      => 0,
		))->execute(), 'the task was not stored');
		$id = (int) $db->lastInsertId();

		try
		{
			putenv('QUERY_STRING=mode=main&action=edit&id='.$id);

			$post = array(
				'cron_active'           => '0',
				'tab'                   => $tab,
				'etrigger_submit'       => 'update',
				'__after_submit_action' => 'edit',
			);

			$seed = "\$_GET = array('mode' => 'main', 'action' => 'edit', 'id' => ".$id."); ";
			$seed .= "e107::getUser()->setData(e107::user(1)); ";
			$seed .= "\$_POST = ".var_export($post, true)." + array('e-token' => defset('e_TOKEN')); ";

			$page = $this->renderInBootedCli('e107_admin/cron.php', $seed, self::BUFFERED);
			self::assertStringNotContainsString('Fatal error', $page, "the page died:\n".$page);

			$row = $db->createQueryBuilder()->select('cron_tab')->from('cron')->where('cron_id', $id)->fetchRow();
		}
		finally
		{
			$db->createQueryBuilder()->delete('cron')->where('cron_id', $id)->execute();
		}

		return $row['cron_tab'];
	}
}
