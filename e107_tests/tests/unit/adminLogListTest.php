<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin > System Logs lists each entry's title and remarks as the log stored them.
 */
class adminLogListTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testAnEntryPrintsItsTitleAndRemarksLinkWithoutAddingMarkup()
	{
		$table = $this->listTable(array(
			array('dblog_title' => '<b title=&quot;x onmouseover=alogtitle y&quot;>t</b>', 'dblog_remarks' => '[!link=javascript:alogscheme()!]'),
			array('dblog_title' => 'alog-quoted', 'dblog_remarks' => '[!link=https://example.test/&#039; onmouseover=&#039;alogquote()!]'),
			array('dblog_title' => 'Tom&#039;s title &amp; co', 'dblog_remarks' => 'plain [!link=https://example.test/?a=1&amp;b=2!]'),
		));

		self::assertSame(array(), $this->handlerAttributes($table), 'a stored title or remark became markup of the list: '.$table);

		foreach($this->attributesOf($table, '//a/@href') as $href)
		{
			self::assertStringStartsNotWith('javascript:', strtolower(trim($href)), 'a remark linked a script address: '.$table);
		}

		self::assertStringContainsString('Tom&#039;s title &amp; co', $table, 'a plain title must print as before');
		self::assertStringContainsString("<a href='https://example.test/?a=1&amp;b=2'>https://example.test/?a=1&amp;b=2</a>", $table, 'a plain link must print as before');
	}

	public function testARemarkPrintsItsShortcodesAsWritten()
	{
		$table = $this->listTable(array(
			array('dblog_title' => 'alog-shortcode', 'dblog_remarks' => 'Referer x{SITENAME}y'),
		));

		self::assertStringContainsString('Referer x{SITENAME}y', $table);
	}

	/**
	 * @param array[] $entries admin_log columns of each entry to list
	 * @return string the list's table, its newest entries first
	 */
	private function listTable(array $entries)
	{
		$db = e107::getDb();
		$ids = array();

		try
		{
			foreach($entries as $entry)
			{
				self::assertNotFalse($db->createQueryBuilder()->insert('admin_log')->values($entry + array(
					'dblog_datestamp' => time(),
					'dblog_microtime' => 0,
					'dblog_type'      => 0,
					'dblog_eventcode' => 'ALOGTEST',
					'dblog_user_id'   => 0,
					'dblog_ip'        => '',
				))->execute(), 'the entry was not stored');
				$ids[] = (int) $db->lastInsertId();
			}

			putenv('QUERY_STRING=mode=main&action=list');

			$seed = "\$_GET = array('mode' => 'main', 'action' => 'list'); ";
			$seed .= "e107::getUser()->setData(e107::user(1)); ";

			$page = $this->renderInBootedCli('e107_admin/admin_log.php', $seed, self::BUFFERED);
		}
		finally
		{
			$db->createQueryBuilder()->delete('admin_log')->where('dblog_id', 'IN', $ids)->execute();
		}

		self::assertSame(1, preg_match('#<table[^>]*adminlist.*?</table>#s', $page, $match), "the page drew no list:\n".$page);
		self::assertStringContainsString('alog-', $match[0], "the list does not show the entries:\n".$match[0]);

		return $match[0];
	}
}
