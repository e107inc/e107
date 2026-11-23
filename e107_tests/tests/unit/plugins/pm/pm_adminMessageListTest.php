<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

require_once(__DIR__.'/pm_fixture.php');

/**
 * @group plugins
 *
 * The private messages admin's list of messages prints a sender's name stored with markup or a quote as text.
 */
class pm_adminMessageListTest extends pm_fixture
{
	use \Test\MemberRows;

	/** @var int */
	private $messageId;

	protected function _before()
	{
		parent::_before();
		$this->requireTable('private_msg');

		$this->messageId = (int) e107::getDb()->insert('private_msg', array(
			'pm_from'        => $this->haveMemberNamed(self::storedName(), 'e107tests_pm_sender'),
			'pm_to'          => '1',
			'pm_sent'        => time(),
			'pm_read'        => 0,
			'pm_subject'     => 'e107tests sender name',
			'pm_text'        => 'e107tests sender name',
			'pm_sent_del'    => 0,
			'pm_read_del'    => 0,
			'pm_attachments' => '',
			'pm_option'      => '',
			'pm_size'        => 0,
		));
		self::assertNotEmpty($this->messageId, 'Could not plant a private message.');
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('private_msg')->where('pm_id', $this->messageId)->execute();
		$this->dropMemberRows();
		putenv('QUERY_STRING');
		parent::_after();
	}

	public function testTheSenderColumnPrintsAStoredNameAsText()
	{
		putenv('QUERY_STRING=mode=main&action=list');

		$seed = self::AS_MAIN_ADMIN;
		$seed .= "e107::includeLan(e_PLUGIN.'pm/languages/'.e_LANGUAGE.'_global.php'); ";
		$page = $this->renderInBootedCli('e107_plugins/pm/admin_config.php', $seed, self::BUFFERED, array('e_ADMIN_AREA' => true));

		self::assertStringNotContainsString('Fatal error', $page, "The page died:\n".$page);
		self::assertStringNotContainsString('<name-x>', $page);
		self::assertSame(1, preg_match('#<td[^>]*>\s*'.preg_quote(self::storedNameAsText(), '#').'\s*</td>#', $page), "The name does not print as text in its column:\n".$page);
	}
}
