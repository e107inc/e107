<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin > Schedule Tasks names the task it ran in the message it shows after Run, beside any message the task returned.
 */
class cronRunMessageTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const STORED = '<b title=&quot;a onmouseover=b c&quot;>t</b>';

	const PLAIN = 'Tom&#039;s task &amp; more';

	const PLUGIN = 'cronrunmessagetest';

	const REPORT = 'The <mailbox> refused us & closed';

	public function testTheRunMessageShowsTheStoredNameAsText()
	{
		$message = $this->runMessage(self::STORED);
		self::assertSame(array(), $this->handlerAttributes($message), 'the stored name became markup in the message: '.$message);
		self::assertStringContainsString('<b>&lt;b title=&quot;a onmouseover=b c&quot;&gt;t&lt;/b&gt;</b>', $message);

		self::assertStringContainsString('<b>'.self::PLAIN.'</b>', $this->runMessage(self::PLAIN), 'a plain name must print as before');
	}

	public function testARunShowsTheMessageTheTaskReturnedAsTextInAWarning()
	{
		self::assertSame(
			array('warning', 'Running:<b>'.self::PLAIN.'</b>', 'The &lt;mailbox&gt; refused us &amp; closed'),
			array_slice($this->runBox('reports'), 0, 3)
		);
	}

	/**
	 * @return array
	 */
	public function reportsNothing()
	{
		return array(
			'no return'    => array('returnsNothing'),
			'null'         => array('returnsNull'),
			'true'         => array('returnsTrue'),
			'false'        => array('returnsFalse'),
			'empty string' => array('returnsEmpty'),
			'zero'         => array('returnsZero'),
			'an array'     => array('returnsArray'),
			'an object'    => array('returnsObject'),
		);
	}

	/**
	 * @dataProvider reportsNothing
	 * @param string $method
	 */
	public function testARunWhoseTaskReportsNothingSucceedsAsBefore($method)
	{
		self::assertSame(array('success', 'Running:<b>'.self::PLAIN.'</b>'), array_slice($this->runBox($method), 0, 2));
	}

	public function testARunOfAMissingMethodFailsAsBefore()
	{
		self::assertSame(array('error', 'Running:<b>'.self::PLAIN.'</b>'), array_slice($this->runBox('gone'), 0, 2));
	}

	public function testARunOfAMissingClassFailsAsBefore()
	{
		$this->writeAppFile('e107_plugins/'.self::PLUGIN.'_noclass/e_cron.php', "<?php\n");

		self::assertSame(array('error', 'Running:<b>'.self::PLAIN.'</b>'), array_slice($this->runBox('reports', self::PLUGIN.'_noclass'), 0, 2));
	}

	/**
	 * @param string $method a method of the test plugin's task class
	 * @param string $plugin the plugin whose task the row names
	 * @return string[] the type of the message box the run opens, then each message in it, the run's own first
	 */
	private function runBox($method, $plugin = self::PLUGIN)
	{
		$this->writeAppFile('e107_plugins/'.self::PLUGIN.'/e_cron.php', '<?php
class '.self::PLUGIN.'_cron
{
	public function reports() { return '.var_export(self::REPORT, true).'; }
	public function returnsNothing() { }
	public function returnsNull() { return null; }
	public function returnsTrue() { return true; }
	public function returnsFalse() { return false; }
	public function returnsEmpty() { return \'\'; }
	public function returnsZero() { return 0; }
	public function returnsArray() { return array(\'a report\'); }
	public function returnsObject() { return new stdClass; }
}
');
		$page = $this->runPage(self::PLAIN, $plugin.'::'.$method);

		foreach(self::messageBoxes($page) as $box)
		{
			$items = preg_split("#\s*<div class='s-message-item'>#", trim($box[1]), -1, PREG_SPLIT_NO_EMPTY);

			if(strpos($items[0], 'Running:') === 0)
			{
				return array_merge(array($box[0]), preg_replace('#</div>\s*$#', '', $items));
			}
		}

		self::fail("the page did not say it ran the task:\n".$page);
	}

	/**
	 * @param string $name the task's cron_name as stored
	 * @return string the page's message naming the task it ran
	 */
	private function runMessage($name)
	{
		$page = $this->runPage($name, '_system::myfunction');

		self::assertSame(1, preg_match('#Running:<b>.*?</b>#s', $page, $match), "the page did not say it ran the task:\n".$page);

		return $match[0];
	}

	/**
	 * @param string $name the task's cron_name as stored
	 * @param string $function the task's cron_function as stored
	 * @return string the page after Run on the task
	 */
	private function runPage($name, $function)
	{
		$db = e107::getDb();
		self::assertNotFalse($db->createQueryBuilder()->insert('cron')->values(array(
			'cron_name'        => $name,
			'cron_category'    => 'log',
			'cron_description' => 'cronRunMessageTest',
			'cron_function'    => $function,
			'cron_tab'         => '* * * * *',
			'cron_lastrun'     => 0,
			'cron_active'      => 0,
		))->execute(), 'the task was not stored');
		$id = (int) $db->lastInsertId();

		try
		{
			return $this->openAdminPage('e107_admin/cron.php', 'mode=main&action=list', '0', "\$_POST = array('cron_execute' => array(".$id." => 1), 'e-token' => defset('e_TOKEN')); ");
		}
		finally
		{
			$db->createQueryBuilder()->delete('cron')->where('cron_id', $id)->execute();
		}
	}
}
