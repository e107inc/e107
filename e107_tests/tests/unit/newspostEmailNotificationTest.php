<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The news form's email notification is sent only for an item everybody can read at that moment, and the form says so when it is not.
 */
class newspostEmailNotificationTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\LaterColumns;
	use \Test\NewsRows;
	use \Test\ScriptClassPages;

	const SENT = 'Email notification triggered!';

	const NOT_READABLE = 'No email notification was sent, because visitors cannot read this news item at the moment.';

	const NOT_PUBLIC = "News item visibility must include 'everyone' for email notifications to work.";

	protected function _before()
	{
		$this->haveLaterColumns('news', array('news_meta_title' => "varchar(255) NOT NULL default ''", 'news_modified' => "int(10) unsigned NOT NULL default '0'"));
	}

	protected function _after()
	{
		$this->removeNewsItems();
		$this->dropLaterColumns();
	}

	/**
	 * @return array the item's class, start date and end date relative to now with 0 for none, and what the form says
	 */
	public function items()
	{
		return array(
			'open to everybody'               => array('0', 0, 0, self::SENT),
			'open, with both dates'           => array('0', -86400, 86400, self::SENT),
			'not started'                     => array('0', 86400, 0, self::NOT_READABLE),
			'ended'                           => array('0', 0, -86400, self::NOT_READABLE),
			'No One among its classes'        => array('0,255', 0, 0, self::NOT_READABLE),
			'open to members'                 => array('253', 0, 0, self::NOT_PUBLIC),
		);
	}

	/**
	 * @dataProvider items
	 * @param string $class
	 * @param int $start
	 * @param int $end
	 * @param string $expected
	 */
	public function testTheFormSendsItOnlyForAnItemEverybodyCanRead($class, $start, $end, $expected)
	{
		$id = $this->haveNewsItem('e107help email notification', array('news_sef' => 'e107help-email-notification'));

		$page = html_entity_decode($this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/newspost.php', 'mode=main&action=edit&id='.$id, array(
			'etrigger_submit'       => 'update',
			'__after_submit_action' => 'edit',
			'news_email_notify'     => '1',
			'news_title'            => 'e107help email notification',
			'news_sef'              => 'e107help-email-notification',
			'news_body'             => 'words',
			'news_category'         => 1,
			'news_author'           => '1#admin',
			'news_class'            => $class,
			'news_start'            => $start ? time() + $start : '',
			'news_end'              => $end ? time() + $end : '',
			'news_render_type'      => array(0),
		)), ENT_QUOTES);

		self::assertSame(array($expected), array_values(array_filter(array(self::SENT, self::NOT_READABLE, self::NOT_PUBLIC), function ($message) use ($page)
		{
			return strpos($page, $message) !== false;
		})), $page);
	}
}
