<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A news submission opens as a new item, and is marked as dealt with, only for an administrator who may handle submitted news.
 */
class newspostSubmissionPermissionTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\LaterColumns;

	const TITLE = 'newspostSubmissionPermissionTest';

	const WORDS = 'newspostSubmissionPermissionTestWords';

	/** @var int */
	private $submission = 0;

	protected function _before()
	{
		$this->haveLaterColumns('news', array('news_meta_title' => "varchar(255) NOT NULL default ''", 'news_modified' => "int(10) unsigned NOT NULL default '0'"));

		$this->submission = (int) e107::getDb()->insert('submitnews', \Test\Rows::submittedNews(array('submitnews_title' => self::TITLE, 'submitnews_item' => self::WORDS)));
		self::assertGreaterThan(0, $this->submission, 'the submission was not seeded');
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('submitnews', 'submitnews_id = '.$this->submission);
		$db->delete('news', "news_title = '".self::TITLE."'");

		$this->dropLaterColumns();
	}

	/**
	 * @return array user_perms, and whether they reach a submission
	 */
	public function permissions()
	{
		return array(
			'creating news'                       => array('H0', false),
			'all of news'                         => array('H', false),
			'creating news and submitted news'    => array('H0.N', true),
			'a main administrator'                => array('0', true),
		);
	}

	/**
	 * @dataProvider permissions
	 * @param string $perms
	 * @param bool $may
	 */
	public function testTheFormShowsASubmissionOnlyWithItsPermission($perms, $may)
	{
		$page = $this->open($perms, '');

		self::assertSame($may, strpos($page, self::WORDS) !== false, $page);
		self::assertSame($may, strpos($page, 'core-news-form') !== false, $page);
	}

	/**
	 * @dataProvider permissions
	 * @param string $perms
	 * @param bool $may
	 */
	public function testSavingTheFormDealsWithTheSubmissionOnlyWithItsPermission($perms, $may)
	{
		$page = $this->open($perms, '$_POST = '.var_export(array(
			'etrigger_submit'  => 'create',
			'news_title'       => self::TITLE,
			'news_sef'         => strtolower(self::TITLE),
			'news_body'        => 'words',
			'news_extended'    => '',
			'news_summary'     => '',
			'news_meta_description' => '',
			'news_meta_title'  => '',
			'news_meta_robots' => '',
			'news_category'    => 1,
			'news_author'      => '1#admin',
			'news_class'       => e_UC_PUBLIC,
			'news_render_type' => array(0),
			'news_thumbnail'   => array(''),
			'submitted_id'     => $this->submission,
		), true)." + array('e-token' => defset('e_TOKEN')); ");

		$handled = e107::getDb()->retrieve('submitnews', 'submitnews_auth', 'submitnews_id = '.$this->submission);

		self::assertSame($may ? 1 : 0, (int) $handled, $page);
	}

	public function testCreatingNewsNeedsNoPermissionForSubmissions()
	{
		$page = $this->openAdminPage('e107_admin/newspost.php', 'mode=main&action=create', 'H0');

		self::assertStringContainsString('core-news-form', $page);
	}

	/**
	 * @param string $perms user_perms
	 * @param string $seed PHP run before the page
	 * @return string the form opened from the submission
	 */
	private function open($perms, $seed)
	{
		return $this->openAdminPage('e107_admin/newspost.php', 'mode=main&action=create&sub='.$this->submission, $perms, $seed);
	}
}
