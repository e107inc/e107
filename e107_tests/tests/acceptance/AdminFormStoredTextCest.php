<?php

/**
 * Text another user stored with its markup encoded stays text in the admin edit form that loads it.
 */
class AdminFormStoredTextCest
{
	/** As toDB() stores the text, typed by an author, that closes an editor and adds an element. */
	const STORED = 'Look &lt;/textarea&gt;&lt;img id=n2q7c src=x onerror=alert(1)&gt; here';

	/** As the rich-text editor's box holds the start of STORED, encoded once more so that the editor reads it as text. */
	const EDITOR_BOX = 'Look &amp;lt;/textarea&amp;gt;&amp;lt;img id=n2q7c';

	/** As a plain box holds the start of STORED for somebody whose text is saved as HTML. */
	const PLAIN_BOX = 'Look &amp;lt;/textarea&gt;&amp;lt;img id=n2q7c';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aMembersCommentStaysTextInTheCommentsManager(AcceptanceTester $I)
	{
		$author = $I->haveMember('n2q7cmember', 'N2q7cMemberPass');
		$id = $I->haveInDatabase('e107_comments', \Test\Rows::comment(array(
			'comment_item_id' => 1, 'comment_subject' => 'Re: news', 'comment_author_id' => $author,
			'comment_author_name' => 'n2q7cmember', 'comment_author_email' => 'n2q7cmember@example.com',
			'comment_datestamp' => time() - 60, 'comment_comment' => self::STORED, 'comment_ip' => '127.0.0.1',
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/comment.php?mode=main&action=edit&id='.$id);
		$I->seeInSource(self::PLAIN_BOX);
		$I->dontSeeElement('#n2q7c');

		$I->submitForm('form[id$=-form]', array(), 'etrigger_submit');

		$I->seeInDatabase('e107_comments', array('comment_id' => $id, 'comment_comment' => self::STORED));
	}

	public function aNewsBodyStaysTextInTheNewsForm(AcceptanceTester $I)
	{
		$news = $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'     => 'Stored text n2q7c',
			'news_sef'       => 'stored-text-n2q7c',
			'news_body'      => self::STORED,
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=edit&id='.$news);
		$I->seeInSource(self::EDITOR_BOX);
		$I->dontSeeElement('#n2q7c');
	}

	public function aNewsItemSavedFromPlainBoxesKeepsItsTexts(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$texts = array('news_body' => 'Body '.self::STORED, 'news_extended' => 'More '.self::STORED);
		$news = $I->haveInDatabase('e107_news', \Test\Rows::news($texts + array(
			'news_title'     => 'Stored text n2q7c',
			'news_sef'       => 'stored-text-n2q7c',
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=edit&id='.$news);
		$I->seeInSource('More '.self::PLAIN_BOX);
		$I->submitForm('form[id$=-form]', array(), 'etrigger_submit');

		$I->seeInDatabase('e107_news', array('news_id' => $news) + $texts);
	}

	public function theMaintenanceTextStaysTextWhenItIsSaved(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$I->haveSitePrefUntilAfter('maintainance_text', self::STORED);

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/ugflag.php');
		$I->seeInSource(self::PLAIN_BOX);
		$I->click('updatesettings');

		$I->assertSame(self::STORED, $I->haveSitePref('maintainance_text'));
	}

	public function aPageBodyStaysTextInThePageForm(AcceptanceTester $I)
	{
		$page = $I->haveInDatabase('e107_page', array(
			'page_title'     => 'Stored text n2q7c',
			'page_sef'       => 'stored-text-n2q7c',
			'page_chapter'   => 0,
			'page_text'      => self::STORED,
			'page_author'    => 1,
			'page_datestamp' => time(),
			'page_class'     => 0,
			'page_password'  => '',
			'page_template'  => 'default',
			'page_order'     => 0,
			'page_fields'    => '',
		));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/cpage.php?mode=page&action=edit&id='.$page);
		$I->seeInSource(self::EDITOR_BOX);
		$I->dontSeeElement('#n2q7c');
	}
}
