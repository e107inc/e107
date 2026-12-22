<?php

/**
 * What an author's action leaves each engine to save, taken through the e107 plugin's conversion without saving, is the same under both from the same starting text, or HugeRTE's is exactly what tests/_data/editor/ledger.php keeps under the action's name (#5689). The actions are driven with key events and clicks on the engine's own buttons.
 */
class EditorEngineActionsCest
{
	use \Test\EditorEngineCases;

	const TYPED = 'x';

	const TITLE = '#news-title';

	const ADDRESS = 'https://example.test/';

	const RED_TEXT = '[html]<p>A paragraph with <strong>red text</strong> in it.</p>[/html]';

	const WORD = '[html]<p>Word here</p>[/html]';

	const BLOCK_BBCODE = '[center]x[/center]';

	public function _before(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->haveCurrentDatabaseStructure();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	/**
	 * @dataProvider _actions
	 */
	public function anActionLeavesBothEnginesTheSameToSaveOrHugerteWhatTheLedgerKeeps(\WebDriverTester $I, \Codeception\Example $case)
	{
		if (isset($case['given']))
		{
			$this->{$case['given']}($I);
		}

		list($address, $id) = isset($case['page']) ? $this->{$case['page']}($I, $case) : array(\Helper\NewsForm::EDIT.$this->haveNewsItem($I, $case['stored']), \Helper\NewsForm::BODY);
		$saved = array();

		foreach ($this->engines() as $engine)
		{
			$this->openEditorUnder($I, $engine['engine'], $address, $id);

			if (isset($case['does']))
			{
				$this->{$case['does']}($I, $engine['engine'], $id, $case);
			}

			$saved[$engine['engine']] = $I->grabEditorContent($id);
		}

		$I->assertStringContainsString($case['took'], $saved['tinymce4'], 'TinyMCE 4 would save what the action did: '.$case['action']);
		$this->seeTheEnginesSaveAlikeOrAsTheLedgerSays($I, isset($case['as']) ? $case['as'] : $case['action'], $saved);
	}

	/**
	 * Every action a case of this Cest takes. editorLedgerTest reads the names, so that the ledger keeps no entry without its case.
	 *
	 * action: its name, as the ledger knows it.
	 * stored: the body of the news item it starts from.
	 * page: in place of stored, the method that gives the address of the page and the id of its editor area.
	 * quotes: the forum post that page quotes.
	 * given: optional; the method that sets up what the page needs.
	 * does: the method that acts in the open editor; none where opening the page is the action.
	 * as: optional; the action whose ledger entry it is held to, where it ends as that one does.
	 * took: what TinyMCE 4 would save only once the action has taken; the whole text where the action changes nothing under TinyMCE 4.
	 * Anything else is what the method in does asks for.
	 *
	 * @return array[]
	 */
	public function _actions()
	{
		return array(
			array('action' => 'typed_before_a_one_letter_word', 'stored' => self::RED_TEXT, 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED.'A paragraph'),
			array('action' => 'typed_before_a_longer_word', 'stored' => '[html]<p>Click this <strong>bold</strong> word.</p>[/html]', 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED.'Click this'),
			array('action' => 'typed_at_the_end_of_a_paragraph', 'stored' => self::RED_TEXT, 'does' => 'typeAtTheEnd', 'keys' => array(self::TYPED), 'took' => 'in it.'.self::TYPED.'</p>'),
			array('action' => 'quoted_reply', 'page' => 'aReplyQuotingAPost', 'quotes' => \Test\EditorCorpus::stored('font'), 'took' => '<blockquote>'),
			array('action' => 'quoted_reply_answered', 'page' => 'aReplyQuotingAPost', 'quotes' => self::RED_TEXT, 'does' => 'typeAtTheEnd', 'keys' => array(array('ctrl', \Facebook\WebDriver\WebDriverKeys::END), 'Answer'), 'took' => 'Answer'),
			array('action' => 'quoted_reply_edited_inside', 'page' => 'aReplyQuotingAPost', 'quotes' => self::RED_TEXT, 'does' => 'typeAtTheEnd', 'keys' => array(self::TYPED), 'took' => 'in it.'.self::TYPED.'</p>'),
			array('action' => 'quoted_reply_of_several_blocks', 'page' => 'aReplyQuotingAPost', 'quotes' => "[html]<p>See <a href=&quot;https://example.test/&quot;>this</a>.</p>\n<ul>\n<li>One</li>\n<li>Two</li>\n</ul>\n<p>Three.</p>[/html]", 'took' => '<li>Two</li>'),
			array('action' => 'quoted_reply_of_a_quoted_reply', 'page' => 'aReplyQuotingAPost', 'quotes' => "[html]<blockquote>\n<p>Asked.</p>\n<small><cite title=&quot;admin&quot;>admin</cite></small></blockquote>\n<p>Answered.</p>[/html]", 'took' => "<blockquote>\n<blockquote>"),
			array('action' => 'quoted_reply_of_a_post_with_a_no_break_space_line', 'page' => 'aReplyQuotingAPost', 'quotes' => "[html]<p>One.</p>\n<p>&nbsp;</p>\n<p>Two.</p>[/html]", 'took' => "<p>\xC2\xA0</p>"),
			array('action' => 'quoted_reply_of_a_post_with_an_empty_paragraph', 'page' => 'aReplyQuotingAPost', 'quotes' => "[html]<p>One.</p>\n<p></p>\n<p>Two.</p>[/html]", 'took' => "<p>One.</p>\n<p></p>\n<p>Two.</p>"),
			array('action' => 'quoted_reply_of_a_post_with_a_line_break_paragraph', 'as' => 'quoted_reply_of_a_post_with_an_empty_paragraph', 'page' => 'aReplyQuotingAPost', 'quotes' => "[html]<p>One.</p>\n<p><br></p>\n<p>Two.</p>[/html]", 'took' => "<p>One.</p>\n<p></p>\n<p>Two.</p>"),
			array('action' => 'typed_before_a_self_closed_paragraph_in_a_quote', 'stored' => "[html]<blockquote>\n<p>One.</p>\n<p />\n<p>Two.</p>\n</blockquote>[/html]", 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED."One.</p>\n<p></p>"),
			array('action' => 'typed_before_a_form_in_a_quote', 'stored' => "[html]<blockquote><p><p>One.</p>\n<form><p><input type=&quot;text&quot; name=&quot;name&quot;></p></form></p></blockquote>[/html]", 'does' => 'typeAtTheStart', 'took' => ' name="name"'),
			array('action' => 'typed_before_empty_paragraphs_of_the_authors_own', 'stored' => "[html]<p>One.</p>\n<p></p>\n<p>Two.</p>\n<blockquote>\n<p>Three.</p>\n<p></p>\n<p>Four.</p>\n<p><br></p>\n<p>Five.</p>\n</blockquote>[/html]", 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED."One.</p>\n<p></p>"),
			array('action' => 'media_manager_video', 'stored' => \Test\EditorFixtures::PARAGRAPH, 'given' => 'haveVideoInTheMediaManager', 'does' => 'pickAVideo', 'took' => '<video '),
			array('action' => 'pasted_an_address_over_a_word', 'stored' => self::WORD, 'does' => 'pasteAnAddressOverTheFirstWord', 'keys' => array('ctrl', 'v'), 'took' => '<a href="'.self::ADDRESS.'">Word</a>'),
			array('action' => 'pasted_an_address_over_a_word_as_text', 'stored' => self::WORD, 'given' => 'haveEveryPasteTakenAsText', 'does' => 'pasteAnAddressOverTheFirstWord', 'keys' => array('ctrl', 'v'), 'took' => '<a href="'.self::ADDRESS.'">Word</a>'),
			array('action' => 'pasted_an_address_over_a_word_with_ctrl_shift_v', 'as' => 'pasted_an_address_over_a_word_as_text', 'stored' => self::WORD, 'does' => 'pasteAnAddressOverTheFirstWord', 'keys' => array('ctrl', \Facebook\WebDriver\WebDriverKeys::SHIFT.'v'), 'took' => '<a href="'.self::ADDRESS.'">Word</a>'),
			array('action' => 'inserted_a_bbcode_that_renders_as_a_block', 'stored' => \Test\EditorFixtures::PARAGRAPH, 'does' => 'insertABlockBbcode', 'took' => '<x-bbcode alt="'.base64_encode(self::BLOCK_BBCODE).'">'),
			array('action' => 'typed_beside_a_bbcode_that_renders_as_a_block', 'stored' => "[html]<p>Elsewhere.</p>\n<p>Before ".self::blockBbcode().' after.</p>[/html]', 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED.'Elsewhere.'),
			array('action' => 'typed_beside_a_top_level_bbcode_that_renders_as_a_block', 'stored' => "[html]<p>Elsewhere.</p>\n".self::blockBbcode().'[/html]', 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED.'Elsewhere.'),
			array('action' => 'typed_a_heading_pattern_where_textpattern_is_loaded', 'stored' => '[html]<p>Start</p>[/html]', 'given' => 'haveATemplateThatLoadsTextpattern', 'does' => 'typeAtTheEnd', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::ENTER, '# Heading'), 'took' => '<p># Heading</p>'),
		);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param \Codeception\Example $case
	 * @return string[] the address of a forum reply that quotes a post, and the id of its editor area
	 */
	private function aReplyQuotingAPost(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$post = $I->haveForumPost($case['quotes'], $ids['threadA'], $ids['forumA'], 1);
		$I->purgeForumPermCache();

		return array(\Helper\ForumFixture::POST_FORM.'quote&id='.$ids['threadA'].'&post='.$post, 'post');
	}

	private function haveEveryPasteTakenAsText(\WebDriverTester $I)
	{
		$I->havePluginPrefUntilAfter('tinymce4', 'paste_as_text', 1);
	}

	private function haveATemplateThatLoadsTextpattern(\WebDriverTester $I)
	{
		$this->haveThemeEditorTemplate($I, '<plugins>lists link textpattern</plugins><toolbar1>undo redo bold</toolbar1><external_plugins>e107</external_plugins>');
	}

	private function typeAtTheStart(\WebDriverTester $I, $engine, $id)
	{
		$I->typeInEditor($id, self::TYPED);
	}

	private function typeAtTheEnd(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$this->pressKeysInTheFirstParagraph($I, $id, array_merge(array(\Facebook\WebDriver\WebDriverKeys::END), $case['keys']));
	}

	private function insertABlockBbcode(\WebDriverTester $I, $engine, $id)
	{
		$this->insertBbcode($I, $engine, $id, self::BLOCK_BBCODE);
	}

	/**
	 * @return string the element a bbcode inserted from the menu is stored as
	 */
	private static function blockBbcode()
	{
		return '<x-bbcode alt=&quot;'.base64_encode(self::BLOCK_BBCODE).'&quot;></x-bbcode>';
	}

	private function pickAVideo(\WebDriverTester $I, $engine, $id)
	{
		$this->pickFromMediaManager($I, $engine, $id, 'Insert Media-Manager Video');
	}

	private function pasteAnAddressOverTheFirstWord(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$I->fillField(self::TITLE, self::ADDRESS);
		$I->pressKey(self::TITLE, array('ctrl', 'a'));
		$I->pressKey(self::TITLE, array('ctrl', 'c'));
		$this->selectTheFirstWord($I, $id);
		$before = $I->grabEditorContent($id);
		$I->switchToIFrame('#'.$id.\Helper\Editor::FRAME_SUFFIX);
		$I->pressKey('body', $case['keys']);
		$I->switchToIFrame();
		$I->assertTrue(\Test\Poll::until(function () use ($I, $id, $before)
		{
			return $I->grabEditorContent($id) !== $before;
		}, 10), 'the paste reached the editor');
	}

	/**
	 * Select the four letters the editor's first paragraph begins with.
	 *
	 * @param \WebDriverTester $I
	 * @param string $id the editor area's id
	 * @return void
	 */
	private function selectTheFirstWord(\WebDriverTester $I, $id)
	{
		$letter = array('shift', \Facebook\WebDriver\WebDriverKeys::ARROW_RIGHT);

		$this->pressKeysInTheFirstParagraph($I, $id, array(\Facebook\WebDriver\WebDriverKeys::HOME, $letter, $letter, $letter, $letter));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $id the editor area's id
	 * @param array $keys what {@see \Codeception\Module\WebDriver::pressKey()} takes after the element, one after the other
	 * @return void
	 */
	private function pressKeysInTheFirstParagraph(\WebDriverTester $I, $id, array $keys)
	{
		$I->switchToIFrame('#'.$id.\Helper\Editor::FRAME_SUFFIX);
		$I->click('p');
		call_user_func_array(array($I, 'pressKey'), array_merge(array('body'), $keys));
		$I->switchToIFrame();
	}
}
