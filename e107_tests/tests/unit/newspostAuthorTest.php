<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A news item's author, in the news admin's lists and forms, prints a name stored with markup, a quote or link parameters as text.
 */
class newspostAuthorTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\MemberRows;

	/** @var int */
	private $authorId;

	/** @var int */
	private $newsId;

	/** @var int */
	private $submittedId;

	protected function _before()
	{
		$this->authorId = $this->haveMemberNamed(self::storedName(), 'e107tests_news_author');
		$this->newsId = (int) e107::getDb()->insert('news', \Test\Rows::news(array('news_title' => 'e107tests news author', 'news_author' => $this->authorId, 'news_datestamp' => time() - 60)));
		self::assertNotEmpty($this->newsId, 'Could not plant a news item.');
	}

	protected function _after()
	{
		e107::getDb()->delete('news', 'news_id = '.$this->newsId);

		if($this->submittedId)
		{
			e107::getDb()->delete('submitnews', 'submitnews_id = '.$this->submittedId);
		}

		$this->dropMemberRows();
	}

	public function testTheListsAuthorColumnPrintsAStoredNameAsText()
	{
		$php = "e107::getUser()->setPref('admin_cols_news', array('checkboxes', 'news_id', 'news_title', 'news_author', 'options')); ";
		$page = $this->page('action=list', $php);

		self::assertStringNotContainsString('<name-x>', $page);
		self::assertSame(1, preg_match('#<td[^>]*>\s*'.preg_quote(self::storedNameAsText(), '#').'\s*</td>#', $page), "The name does not print as text in its column:\n".$page);
	}

	public function testTheSubmittedNewsListsAuthorColumnPrintsANameCopiedOnSubmittingAsText()
	{
		$this->submittedId = (int) e107::getDb()->insert('submitnews', array(
			'submitnews_name'      => self::storedName(),
			'submitnews_email'     => 'e107tests_news_author@example.invalid',
			'submitnews_user'      => $this->authorId,
			'submitnews_title'     => 'e107tests submitted news author',
			'submitnews_category'  => 1,
			'submitnews_item'      => 'e107tests submitted news author',
			'submitnews_datestamp' => time(),
			'submitnews_ip'        => '127.0.0.1',
			'submitnews_auth'      => 0,
			'submitnews_file'      => '',
			'submitnews_keywords'  => '',
			'submitnews_description' => '',
			'submitnews_summary'   => '',
			'submitnews_media'     => '',
		));
		self::assertNotEmpty($this->submittedId, 'Could not plant a submitted news item.');

		$page = $this->openAdminPage('e107_admin/newspost.php', 'mode=sub&action=list');

		self::assertStringNotContainsString('<name-x>', $page);
		self::assertSame(1, preg_match('#<td[^>]*>\s*'.preg_quote(self::storedNameAsText(), '#').'\s*</td>#', $page), "The name does not print as text in its column:\n".$page);
	}

	public function testTheMainAdministratorsAuthorChoicePrintsAStoredNameAsText()
	{
		$page = $this->page('action=edit&id='.$this->newsId, '');

		self::assertStringNotContainsString('<name-x>', $page);
		self::assertStringContainsString("selected='selected'>".self::storedNameAsText().'</option>', $page);
	}

	public function testTheAuthorChoiceListsAMemberNamedAfterAConstantByTheirName()
	{
		$id = $this->haveMemberNamed('e_ROOT', 'e107tests_news_author_constant');

		$page = $this->page('action=edit&id='.$this->newsId, '');

		self::assertStringContainsString("<option value='".$id."#e_ROOT'>e_ROOT</option>", $page);
	}

	public function testTheFormOfAnAdministratorWhoMayNotChangeTheAuthorPrintsAStoredNameAsText()
	{
		$php = "e107::getConfig()->set('news_editauthor', ".e_UC_MAINADMIN."); \$GLOBALS['_E107']['phpunit'] = true; ";
		$page = $this->page('action=edit&id='.$this->newsId, $php, 'H', array('USERCLASS_LIST' => '253,254,0'));

		self::assertStringNotContainsString('<name-x>', $page);
		self::assertStringContainsString("value='".$this->authorId.'#'.self::storedNameAsText()."'", $page);
		self::assertStringContainsString("href='".e107::getUrl()->create('user/profile/view', array('id' => $this->authorId))."'>".self::storedNameAsText().'</a>', $page);
	}

	/**
	 * Renders a page of the news admin as the main admin, or as another administrator when $perms says so.
	 *
	 * @param string $query the page's query string less its mode
	 * @param string $php   more for the child to run before the page
	 * @param string $perms the administrator's user_perms
	 * @param array  $constants name => value, e.g. the administrator's USERCLASS_LIST where it is not the main admin's
	 * @return string everything the page wrote
	 */
	private function page($query, $php, $perms = '0', array $constants = array())
	{
		return $this->openAdminPage('e107_admin/newspost.php', 'mode=main&'.$query, $perms, $php, $constants);
	}
}
