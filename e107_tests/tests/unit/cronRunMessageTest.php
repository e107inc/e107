<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin > Schedule Tasks names the task it ran in the message it shows after Run.
 */
class cronRunMessageTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const STORED = '<b title=&quot;a onmouseover=b c&quot;>t</b>';

	const PLAIN = 'Tom&#039;s task &amp; more';

	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testTheRunMessageShowsTheStoredNameAsText()
	{
		$message = $this->runMessage(self::STORED);
		self::assertSame(array(), $this->handlerAttributes($message), 'the stored name became markup in the message: '.$message);
		self::assertStringContainsString('<b>&lt;b title=&quot;a onmouseover=b c&quot;&gt;t&lt;/b&gt;</b>', $message);

		self::assertStringContainsString('<b>'.self::PLAIN.'</b>', $this->runMessage(self::PLAIN), 'a plain name must print as before');
	}

	/**
	 * @param string $name the task's cron_name as stored
	 * @return string the page's message naming the task it ran
	 */
	private function runMessage($name)
	{
		$db = e107::getDb();
		self::assertNotFalse($db->createQueryBuilder()->insert('cron')->values(array(
			'cron_name'        => $name,
			'cron_category'    => 'log',
			'cron_description' => 'cronRunMessageTest',
			'cron_function'    => '_system::procBanRetrigger',
			'cron_tab'         => '* * * * *',
			'cron_lastrun'     => 0,
			'cron_active'      => 0,
		))->execute(), 'the task was not stored');
		$id = (int) $db->lastInsertId();

		try
		{
			putenv('QUERY_STRING=mode=main&action=list');

			$seed = "\$_GET = array('mode' => 'main', 'action' => 'list'); ";
			$seed .= "e107::getUser()->setData(e107::user(1)); ";
			$seed .= "\$_POST = array('cron_execute' => array(".$id." => 1), 'e-token' => defset('e_TOKEN')); ";

			$page = $this->renderInBootedCli('e107_admin/cron.php', $seed, self::BUFFERED);
		}
		finally
		{
			$db->createQueryBuilder()->delete('cron')->where('cron_id', $id)->execute();
		}

		self::assertSame(1, preg_match('#Running:<b>.*?</b>#s', $page, $match), "the page did not say it ran the task:\n".$page);

		return $match[0];
	}
}
