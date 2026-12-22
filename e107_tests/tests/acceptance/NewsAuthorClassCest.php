<?php

/**
 * Who may credit a news item to someone else: the class in the news_editauthor preference.
 *
 * @see e107_admin/newspost.php  news_admin_ui::mayChooseAuthor()
 */
class NewsAuthorClassCest
{
	const CREATE = '/e107_admin/newspost.php?mode=main&action=create';

	const EDIT = '/e107_admin/newspost.php?mode=main&action=edit&id=';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->resetAllCookies();
	}

	public function anAdministratorOutsideTheClassIsTheAuthorOfWhatTheyCreate(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('news_editauthor', 250);
		$own = $I->loginAsDelegatedAdmin('p7newsout', 'H0.H1.');

		$this->saveItem($I, self::CREATE, 'p7 credited elsewhere', '1#admin');

		$I->assertSame($own, (int) $I->grabFromDatabase('e107_news', 'news_author', array('news_title' => 'p7 credited elsewhere')));
	}

	public function anAdministratorOutsideTheClassLeavesTheAuthorAsItIs(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('news_editauthor', 250);
		$own = $I->loginAsDelegatedAdmin('p7newsout', 'H0.H1.');
		$id = $this->haveItem($I, $own);

		$this->saveItem($I, self::EDIT.$id, 'p7 renamed', '1#admin');

		$I->seeInDatabase('e107_news', array('news_id' => $id, 'news_title' => 'p7 renamed', 'news_author' => $own));
	}

	public function aSubmittedItemKeepsTheMemberWhoSentIt(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('news_editauthor', 250);
		$member = $I->haveMember('p7newssent', 'p7newssent');
		$submitted = $I->haveInDatabase('e107_submitnews', array(
			'submitnews_name'  => 'p7newssent',
			'submitnews_title' => 'p7 submitted',
			'submitnews_item'  => 'p7 submitted',
			'submitnews_user'  => $member,
			'submitnews_file'  => '',
		));
		$own = $I->loginAsDelegatedAdmin('p7newsout', 'H0.H1.N.');

		$this->saveItem($I, str_replace('action=create', 'action=Create', self::CREATE).'&sub='.$submitted, 'p7 submitted', '1#admin');

		$I->assertSame($member, (int) $I->grabFromDatabase('e107_news', 'news_author', array('news_title' => 'p7 submitted')));

		$I->seeInDatabase('e107_submitnews', array('submitnews_id' => $submitted, 'submitnews_auth' => 1));
		$this->saveItem($I, self::CREATE.'&sub='.$submitted, 'p7 submitted before', '1#admin');

		$I->assertSame($own, (int) $I->grabFromDatabase('e107_news', 'news_author', array('news_title' => 'p7 submitted before')));
	}

	public function aCopyIsCreditedToTheAdministratorOutsideTheClass(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('news_editauthor', 250);
		$own = $I->loginAsDelegatedAdmin('p7newsout', 'H0.H1.');
		$first = $this->haveItem($I, 1);
		$id = $this->haveItem($I, 1);

		$I->sendPostRequest('/e107_admin/newspost.php?mode=main&action=list', array(
			'news_selected'  => array($first => $first, $id => $id),
			'etrigger_batch' => 'copy',
			'e-token'       => $I->grabFreshAdminToken(self::CREATE),
		));

		$I->seeInDatabase('e107_news', array('news_id' => $id, 'news_author' => 1));
		$I->seeNumRecords(2, 'e107_news', array('news_id >' => $id, 'news_title' => 'p7 own', 'news_author' => $own));
		$I->dontSeeInDatabase('e107_news', array('news_id >' => $id, 'news_title' => 'p7 own', 'news_author' => 1));
	}

	public function anAdministratorInTheClassChoosesTheAuthor(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('news_editauthor', 254);
		$id = $this->haveItem($I, $I->loginAsDelegatedAdmin('p7newsin', 'H0.H1.'));

		$this->saveItem($I, self::EDIT.$id, 'p7 handed over', '1#admin');

		$I->seeInDatabase('e107_news', array('news_id' => $id, 'news_title' => 'p7 handed over', 'news_author' => 1));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $author
	 * @return int news_id
	 */
	private function haveItem(AcceptanceTester $I, $author)
	{
		return $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'    => 'p7 own',
			'news_sef'      => 'p7-own',
			'news_author'   => $author,
			'news_category' => 1,
		)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $route
	 * @param string $title
	 * @param string $author the author field as the form posts it
	 * @return void
	 */
	private function saveItem(AcceptanceTester $I, $route, $title, $author)
	{
		$I->sendPostRequest($route, array(
			'news_title'            => $title,
			'news_sef'              => str_replace(' ', '-', $title),
			'news_body'             => array($title),
			'news_summary'          => '',
			'news_thumbnail'        => '',
			'news_meta_title'       => '',
			'news_meta_keywords'    => '',
			'news_meta_description' => '',
			'news_class'            => '0',
			'news_render_type'      => '0',
			'news_template'         => 'default',
			'news_datestamp'        => '',
			'news_start'            => '',
			'news_end'              => '',
			'news_sticky'           => '0',
			'news_allow_comments'   => '0',
			'news_meta_robots'      => '',
			'news_category'         => '1',
			'news_author'           => $author,
			'etrigger_submit'       => 'create',
			'e-token'               => $I->grabFreshAdminToken(self::CREATE),
		));
	}
}
