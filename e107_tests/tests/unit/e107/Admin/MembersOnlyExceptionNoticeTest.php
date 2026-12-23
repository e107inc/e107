<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\Admin;

use e107\Http\MembersOnlyException;

class MembersOnlyExceptionNoticeTest extends \Test\Unit
{
	const DISMISSED = 'admin_notice_suppressions';

	/** @var callable */
	private $restorePrefs;

	/** @var MembersOnlyExceptionNotice */
	private $notice;

	protected function _before()
	{
		$this->restorePrefs = $this->withCorePrefs(array(
			'siteurl'             => 'http://example.org/',
			'e_url_list'          => array('contact' => 'contact'),
			'e_url_alias'         => array(e_LAN => array('contact' => array('index' => 'write-to-us'))),
			'membersonly_enabled' => 1,
		));
		\e107::getConfig()->set(self::DISMISSED, array('another-notice' => array('while' => 'x', 'until' => 0, 'by' => 1, 'at' => 1)))->save(false, true, false);
		$this->notice = new MembersOnlyExceptionNotice(\e107::getConfig(), new NoticeSuppression(\e107::getConfig(), \e107::getLog(), 1));
	}

	protected function _after()
	{
		\e107::getConfig()->remove(self::DISMISSED)->save(false, true, false);
		call_user_func($this->restorePrefs);
	}

	public function testItNamesTheLinesThatOpenLessOrNothing()
	{
		$this->haveLines(array("index.php\r", '/', 'index', 'privacy-policy', 'page.php?id=1', 'https://other.test'));

		self::assertSame(array('index.php', '/', 'index', 'privacy-policy', 'page.php?id=1', 'https://other.test'), $this->reported());
	}

	public function testItLeavesOutTheLinesThatNameAPartOfTheSite()
	{
		$this->haveLines(array('contact.php', '/contact.php', 'e107_plugins/forum/', 'news/fixture', 'https://example.org', 'https://example.org/guide', '', 'plugins/forum', 'userposts', 'write-to-us'));

		self::assertSame(array(), $this->reported());
	}

	public function testItIsSilentOnASiteThatIsOpenToEverybody()
	{
		$this->haveLines(array('index.php'));
		\e107::getConfig()->set('membersonly_enabled', 0);

		self::assertSame(array(), $this->reported());
	}

	public function testAConfirmedLineIsNotNamedAgainAndANewOneIs()
	{
		$this->haveLines(array('index.php', 'guide'));
		$this->notice->confirm();
		self::assertSame(array(), $this->reported());

		$this->haveLines(array("index.php\r", 'handbook'));
		self::assertSame(array('handbook'), $this->reported());
		self::assertSame('x', \e107::getConfig()->getPref(self::DISMISSED.'/another-notice/while'));
	}

	public function testConfirmingLeavesOutTheLinesItIsGiven()
	{
		$this->haveLines(array('index.php'));
		$stored = MembersOnlyException::configured();
		$this->haveLines(array('index.php', 'guide'));

		$this->notice->confirm($stored);

		self::assertSame(array('index.php'), $this->reported());
	}

	public function testAPreferenceThatHoldsNoRecordsIsReplaced()
	{
		\e107::getConfig()->set(self::DISMISSED, 'fixture');
		$this->haveLines(array('index.php'));

		$this->notice->confirm();

		self::assertSame(array(), $this->reported());
	}

	/**
	 * @param string[] $lines
	 * @return void
	 */
	private function haveLines(array $lines)
	{
		\e107::getConfig()->set('membersonly_exceptions', $lines);
	}

	/**
	 * @return string[]
	 */
	private function reported()
	{
		return array_map(function(MembersOnlyException $exception) { return $exception->getText(); }, $this->notice->toReport());
	}
}
