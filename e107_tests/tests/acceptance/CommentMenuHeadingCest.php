<?php

/**
 * The Latest Comments menu prints each title as it was rendered for it, once, to a guest.
 */
class CommentMenuHeadingCest
{
	/** A page comment's subject holding a link, as the comment form stores it. */
	const LINK_SUBJECT = '[link=//x/&#039;/autofocus/onfocus=&#039;document.title=1&#039;/]Fixture linked subject[/link]';

	/** The menu area the default theme's news page renders. */
	const MENU_AREA = 1;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aSubjectsLinkKeepsItsAddressInsideTheAttribute(AcceptanceTester $I)
	{
		$this->haveComment($I, 'page', $this->havePage($I), array('comment_subject' => self::LINK_SUBJECT));

		$this->amOnTheMenuAsAGuest($I);

		$I->see('Fixture linked subject');
		$I->dontSeeInSource("onfocus='document.title=1");
		$I->dontSeeElement('[onfocus]');
	}

	public function anOrdinarySubjectReadsAsTyped(AcceptanceTester $I)
	{
		$this->haveComment($I, 'page', $this->havePage($I), array(
			'comment_subject' => 'Fixture &quot;quoted&quot; Q&amp;A &#039;subject&#039; 1 &lt; 2',
		));

		$this->amOnTheMenuAsAGuest($I);

		$I->see('Fixture "quoted" Q&A \'subject\' 1 < 2');
	}

	public function aProfileCommentIsTitledWithItsAuthorsNameAsTyped(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('profile_comments', 1);
		$I->haveSitePrefUntilAfter('memberlist_access', 0);
		$member = $I->haveForumMember('Fixture <i>heading</i> & author');
		$this->haveComment($I, 'profile', $member, array(
			'comment_author_id' => $member, 'comment_author_name' => 'Fixture <i>heading</i> & author',
		));

		$this->amOnTheMenuAsAGuest($I);

		$I->see('Fixture <i>heading</i> & author', '.comment-menu a');
	}

	/**
	 * @param AcceptanceTester $I
	 */
	private function amOnTheMenuAsAGuest(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array(
			'menu_name' => 'comment_menu', 'menu_path' => 'comment_menu/', 'menu_location' => self::MENU_AREA,
		)));

		$I->resetAllCookies();
		$I->amOnPage('/news.php');
		$I->seeElement('.comment-menu');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int id of a page open to comments
	 */
	private function havePage(AcceptanceTester $I)
	{
		return $I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title' => 'Fixture commented page', 'page_sef' => 'fixture-commented-page', 'page_text' => 'fixture',
			'page_author' => 1, 'page_datestamp' => time() - 3600, 'page_comment_flag' => 1,
		)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $type what was commented on
	 * @param int $item its id
	 * @param array $columns the other columns this comment is about
	 */
	private function haveComment(AcceptanceTester $I, $type, $item, array $columns)
	{
		$I->haveInDatabase('e107_comments', \Test\Rows::comment($columns + array(
			'comment_type' => $type, 'comment_item_id' => $item, 'comment_author_id' => 1, 'comment_author_name' => 'admin',
			'comment_datestamp' => time() - 60, 'comment_comment' => 'Fixture comment',
		)));
	}
}
