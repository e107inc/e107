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

	public function aRanksNameStaysTextWhenTheRanksAreSaved(AcceptanceTester $I)
	{
		$name = 'Use &lt;b id=n2q7c&gt; here, it%ss new';
		$I->haveInDatabase('e107_generic', array(
			'gen_type' => 'user_rank_data', 'gen_datestamp' => 0, 'gen_user_id' => 0, 'gen_ip' => sprintf($name, "'"), 'gen_intdata' => 1, 'gen_chardata' => 'lev1.png',
		));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=ranks');
		$I->seeInField('input[name="calc_name[1]"]', 'Use &lt;b id=n2q7c> here, it\'s new');
		$I->fillField('input[name="calc_lower[1]"]', '7');
		$I->click('etrigger_update');

		$I->seeInDatabase('e107_generic', array('gen_type' => 'user_rank_data', 'gen_intdata' => 7, 'gen_ip' => sprintf($name, '&#039;')));
	}

	public function aProfileFieldsChoicesAndNotesStayTextWhenItIsSaved(AcceptanceTester $I)
	{
		$text = 'Use &lt;b id=n2q7c&gt; here';
		$stored = array(
			'user_extended_struct_values' => 'One,'.$text,
			'user_extended_struct_parms'  => 'title=&quot;'.$text.'&quot;^,^/^(?!.*&lt;style&gt;).+/^,^Fail '.$text.'^,^0^,^Hint '.$text.'^,^Tip '.$text,
		);
		$field = $I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct($stored + array(
			'user_extended_struct_name' => 'n2q7c', 'user_extended_struct_text' => 'Field n2q7c', 'user_extended_struct_type' => 2,
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users_extended.php?mode=main&action=edit&id='.$field);
		$I->seeInField('field_regexfail', 'Fail Use &lt;b id=n2q7c> here');
		$I->submitForm('form[id$=-form]', array('user_extended_struct_text' => 'Field n2q7c again'), 'etrigger_submit');

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $field, 'user_extended_struct_text' => 'Field n2q7c again') + $stored);
	}

	public function textsAProfileFieldKeepsInOneColumnStayTextsEachOnItsOwn(AcceptanceTester $I)
	{
		$text = '&lt;b id=n2q7c&gt;x&lt;/b&gt;';
		$field = $I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name' => 'n2q7c', 'user_extended_struct_text' => 'Field n2q7c', 'user_extended_struct_type' => 2,
			'user_extended_struct_values' => 'One [b,[code]'.$text.'[/code]',
			'user_extended_struct_parms'  => '^,^One [b^,^[code]'.$text.'[/code]^,^0^,^One [b^,^[code]'.$text.'[/code]',
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users_extended.php?mode=main&action=edit&id='.$field);
		$I->submitForm('form[id$=-form]', array('user_extended_struct_text' => 'Field n2q7c again'), 'etrigger_submit');

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $field, 'user_extended_struct_text' => 'Field n2q7c again'));

		foreach(array('user_extended_struct_values', 'user_extended_struct_parms') as $column)
		{
			$saved = $I->grabFromDatabase('e107_user_extended_struct', $column, array('user_extended_struct_id' => $field));
			$I->assertStringContainsString('b id=n2q7c', $saved);
			$I->assertStringNotContainsString('<', $saved);
		}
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
