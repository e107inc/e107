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

	const RICH_TEXT = '<h2>Head</h2><p>Some <b>bold</b> and <a href="https://example.test/">linked</a> text.</p><ul><li>One</li><li>Two</li></ul>';

	/** For executeJS with HTML: shows it over the page and selects it. */
	const SHOW_SELECTED = 'var shown = document.createElement("div"); shown.style.cssText = "position: fixed; top: 0; left: 0; z-index: 99999; background: #fff;"; shown.innerHTML = arguments[0]; document.body.appendChild(shown); getSelection().selectAllChildren(shown);';

	const LINK = '<p>a <a href="https://example.test/">copied</a> link</p>';

	/** What Word puts on the clipboard for a paragraph and a list item, shortened. */
	const WORD_MARKUP = '<p class="MsoNormal" style="mso-margin-top-alt:auto; line-height: 107%;"><span lang="EN-GB" style="font-family: Calibri; mso-ansi-language: EN-GB;">Word text<o:p></o:p></span></p><p class="MsoListParagraph" style="text-indent:-18.0pt;mso-list:l0 level1 lfo1"><span style="mso-list:Ignore">&middot;<span style="font:7.0pt Arial">&nbsp;&nbsp; </span></span>Item</p>';

	/** For executeJS with a text: shows it over the page in a text area and selects it. */
	const SHOW_TEXT_SELECTED = 'var shown = document.createElement("textarea"); shown.id = "shown-text"; shown.style.cssText = "position: fixed; top: 0; left: 0; z-index: 99999;"; shown.value = arguments[0]; document.body.appendChild(shown); shown.focus(); shown.select();';

	const SELECT_TABLE = 'var editor = '.\Helper\Editor::ENGINE.'.get(arguments[0]); editor.focus(); editor.selection.select(editor.getBody().querySelector("table"));';

	/** @var string[] by engine, XPath to the field for the border in the Table properties dialog */
	private static $border = array(
		'tinymce4' => '//input[@id=//label[normalize-space(.)="Border"]/@for]',
		'hugerte'  => '//input[@id=//label[normalize-space(.)="Border width"]/@for]',
	);

	/** @var string[] by engine, XPath to the cell of the Table menu's grid that inserts two rows of two */
	private static $twoByTwo = array(
		'tinymce4' => '//a[@data-mce-x="1" and @data-mce-y="1"]',
		'hugerte'  => '(//div[contains(@class,"tox-insert-table-picker")]/div)[12]',
	);

	/** @var string[] by engine, the label of the button that submits a dialog of the engine's own */
	private static $submits = array(
		'tinymce4' => 'Ok',
		'hugerte'  => 'Save',
	);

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
			array('action' => 'bold', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'press' => 'Bold', 'took' => '<strong>Word</strong>'),
			array('action' => 'italic', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'press' => 'Italic', 'took' => '<em>Word</em>'),
			array('action' => 'underline', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'press' => 'Underline', 'took' => 'underline;">Word</span>'),
			array('action' => 'superscript', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'choose' => array('Format', 'Superscript'), 'took' => '<sup>Word</sup>'),
			array('action' => 'clear_formatting', 'stored' => '[html]<p><strong>Word</strong> here</p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'press' => 'Clear formatting', 'took' => '<p>Word here</p>'),
			array('action' => 'align_left', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Align left', 'took' => 'text-align: left;'),
			array('action' => 'align_center', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Align center', 'took' => 'text-align: center;'),
			array('action' => 'align_right', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Align right', 'took' => 'text-align: right;'),
			array('action' => 'justify', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Justify', 'took' => 'text-align: justify;'),
			array('action' => 'bullet_list', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Bullet list', 'took' => "<ul>\n<li>Word here</li>\n</ul>"),
			array('action' => 'numbered_list', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Numbered list', 'took' => "<ol>\n<li>Word here</li>\n</ol>"),
			array('action' => 'increase_indent', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Increase indent', 'took' => 'padding-left: 40px;'),
			array('action' => 'decrease_indent', 'stored' => '[html]<p style=&quot;padding-left: 40px;&quot;>Word here</p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Decrease indent', 'took' => '<p>Word here</p>'),
			array('action' => 'horizontal_line', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'choose' => array('Insert', 'Horizontal line'), 'took' => '<hr>'),
			array('action' => 'inserted_a_page_break', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'choose' => array('Insert', 'Page break'), 'took' => '[newpage]'),
			array('action' => 'heading_style', 'stored' => self::WORD, 'does' => 'chooseAStyle', 'style' => array('Headers', 'Heading 2'), 'took' => '<h2>Word here</h2>'),
			array('action' => 'label_style', 'stored' => self::WORD, 'does' => 'chooseAStyle', 'style' => array('Bootstrap Inline', 'Label (Primary)'), 'took' => '<span class="label label-primary">Word</span>'),
			array('action' => 'highlighted_code_style', 'stored' => self::WORD, 'does' => 'chooseAStyle', 'style' => array('Blocks', 'Code Highlighted'), 'took' => '<pre class="prettyprint linenums">'),
			array('action' => 'two_enters', 'stored' => self::WORD, 'does' => 'typeAtTheEnd', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::ENTER, \Facebook\WebDriver\WebDriverKeys::ENTER, 'Next'), 'took' => "<p></p>\n<p>Next</p>"),
			array('action' => 'typed_a_list_pattern', 'stored' => self::WORD, 'does' => 'typeAtTheEnd', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::ENTER, '1. item', \Facebook\WebDriver\WebDriverKeys::ENTER, 'next'), 'took' => '<p>1. item</p>'),
			array('action' => 'typed_a_heading_pattern', 'stored' => self::WORD, 'does' => 'typeAtTheEnd', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::ENTER, '# head', \Facebook\WebDriver\WebDriverKeys::ENTER, 'next'), 'took' => '<p># head</p>'),
			array('action' => 'pasted_rich_text', 'stored' => self::WORD, 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedRichText', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'took' => "<ul>\n<li>One</li>\n<li>Two</li>\n</ul>"),
			array('action' => 'linked_a_word', 'stored' => self::WORD, 'does' => 'completeADialog', 'keys' => self::firstWord(), 'press' => 'Insert/edit link', 'fill' => self::ADDRESS, 'took' => '<a href="'.self::ADDRESS.'">Word</a>'),
			array('action' => 'inserted_an_image', 'stored' => self::WORD, 'does' => 'completeADialog', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Insert/edit image', 'fill' => '/e107_images/logo.png', 'took' => '<img src="/e107_images/logo.png"'),
			array('action' => 'inserted_a_snippet', 'stored' => self::WORD, 'does' => 'completeADialog', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Insert template', 'took' => '<div class="mceTmpl">'),
			array('action' => 'two_enters_at_the_end_of_a_quote', 'stored' => "[html]<blockquote>\n<p>Quoted</p>\n</blockquote>[/html]", 'does' => 'typeAtTheEnd', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::ENTER, \Facebook\WebDriver\WebDriverKeys::ENTER, 'After'), 'took' => "<p>After</p>\n</blockquote>"),
			array('action' => 'typed_after_a_subscript', 'stored' => '[html]<p>H<sub>2</sub></p>[/html]', 'does' => 'typeAtTheEnd', 'keys' => array(self::TYPED), 'took' => '<sub>2'.self::TYPED.'</sub>'),
			array('action' => 'typed_before_an_rgb_colour', 'stored' => '[html]<p>Some <span style=&quot;color: rgb(255, 0, 0);&quot;>red</span> text.</p>[/html]', 'does' => 'typeAtTheStart', 'took' => '<p>'.self::TYPED.'Some <span style="color: #ff0000;">'),
			array('action' => 'strikethrough_on_a_word_in_an_s_element', 'stored' => '[html]<p><s>Word</s> here</p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'choose' => array('Format', array('tinymce4' => 'Strike-through', 'hugerte' => 'Strikethrough')), 'took' => 'line-through;">Word</span>'),
			array('action' => 'strikethrough', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'choose' => array('Format', array('tinymce4' => 'Strike-through', 'hugerte' => 'Strikethrough')), 'took' => 'line-through;">Word</span>'),
			array('action' => 'strikethrough_taken_off_an_old_strike', 'stored' => '[html]<p><strike>Word</strike> here</p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'choose' => array('Format', array('tinymce4' => 'Strike-through', 'hugerte' => 'Strikethrough')), 'took' => '<p>Word here</p>'),
			array('action' => 'clear_formatting_of_struck_and_small_text', 'stored' => '[html]<p><s>Word</s> <small>here</small> <strong>now</strong></p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => array(array('ctrl', 'a')), 'press' => 'Clear formatting', 'took' => '<small>here</small> now</p>'),
			array('action' => 'align_a_table_right', 'stored' => "[html]<table class=&quot;table&quot;>\n<tbody>\n<tr>\n<td>One</td>\n<td>Two</td>\n</tr>\n</tbody>\n</table>[/html]", 'does' => 'alignTheTableRight', 'took' => 'float: right;'),
			array('action' => 'inserted_a_table', 'stored' => self::WORD, 'does' => 'insertATable', 'took' => '<td style="width: 50%;">'),
			array('action' => 'inserted_a_no_break_space', 'stored' => self::WORD, 'does' => 'chooseAfterKeys', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'choose' => array('Insert', array('tinymce4' => 'Non-breaking space', 'hugerte' => 'Nonbreaking space')), 'took' => '<p>Word here</p>'),
			array('action' => 'aligned_preformatted_text', 'stored' => "[html]<p>Word here</p>\n<pre>Code here</pre>[/html]", 'does' => 'chooseAfterKeys', 'keys' => array(array('ctrl', 'a')), 'press' => 'Align center', 'took' => "center;\">Word here</p>\n<pre>Code here</pre>"),
			array('action' => 'pressed_the_colour_button_before_choosing_a_colour', 'stored' => '[html]<p><span style=&quot;color: #ff0000;&quot;>Word</span> here</p>[/html]', 'does' => 'chooseAfterKeys', 'keys' => self::firstWord(), 'press' => array('tinymce4' => 'Text color', 'hugerte' => 'Text color Black'), 'took' => '<p>Word here</p>'),
			array('action' => 'typed_at_the_end_of_a_link', 'stored' => '[html]<p>See <a href=&quot;/news.php&quot;>this</a></p>[/html]', 'does' => 'typeAtTheEnd', 'keys' => array(self::TYPED), 'took' => 'this'.self::TYPED.'</a>'),
			array('action' => 'linked_a_www_address', 'stored' => self::WORD, 'does' => 'completeADialog', 'keys' => self::firstWord(), 'press' => 'Insert/edit link', 'fill' => 'www.example.test', 'confirm' => array('tinymce4' => 'Ok', 'hugerte' => 'Yes'), 'took' => '<a href="http://www.example.test">Word</a>'),
			array('action' => 'inserted_a_video_address', 'stored' => self::WORD, 'does' => 'completeADialog', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'press' => 'Insert/edit media', 'fill' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'took' => 'src="//www.youtube.com/embed/dQw4w9WgXcQ"'),
			array('action' => 'changed_the_border_of_a_table', 'stored' => "[html]<table class=&quot;mytable&quot;>\n<tbody>\n<tr>\n<td>One</td>\n<td>Two</td>\n</tr>\n</tbody>\n</table>[/html]", 'does' => 'changeTheBorderOfTheTable', 'took' => '<table class="mytable" border="2">'),
			array('action' => 'pasted_text_with_tabs', 'stored' => self::WORD, 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedTextWithTabs', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'took' => '<p>a b</p>'),
			array('action' => 'pasted_word_markup', 'stored' => self::WORD, 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedWordMarkup', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'took' => '<li style="font-weight: 400;">Item</li>'),
			array('action' => 'pasted_a_link_and_a_paragraph_inside_a_link', 'stored' => '[html]<p>See <a href=&quot;#one&quot;>stored</a> now</p>[/html]', 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedALinkAndAParagraph', 'keys' => self::insideTheLink(), 'took' => '<p>a <a href="'.self::ADDRESS.'">copied</a> link</p>'),
			array('action' => 'pasted_a_link_and_a_paragraph_after_a_link', 'stored' => '[html]<p>See <a href=&quot;#one&quot;>stored</a> now</p>[/html]', 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedALinkAndAParagraph', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'took' => '<p>a <a href="'.self::ADDRESS.'">copied</a> link</p>'),
			array('action' => 'pasted_a_link_inside_a_link', 'stored' => '[html]<p>See <a href=&quot;#one&quot;>stored</a> now</p>[/html]', 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedALink', 'keys' => self::insideTheLink(), 'took' => '<a href="'.self::ADDRESS.'">copied</a>'),
			array('action' => 'pasted_a_link_at_the_end_of_a_link', 'stored' => '[html]<p>See <a href=&quot;#one&quot;>stored</a></p>[/html]', 'does' => 'pasteWhatWasCopied', 'given' => 'haveCopiedALink', 'keys' => array(\Facebook\WebDriver\WebDriverKeys::END), 'took' => '<a href="'.self::ADDRESS.'">copied</a>'),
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

	/**
	 * Press the case's keys in the first paragraph, then the toolbar button its press names or the menu item its choose names, by engine where they name it differently.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param \Codeception\Example $case
	 * @return void
	 */
	private function chooseAfterKeys(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$this->pressKeysInTheFirstParagraph($I, $id, $case['keys']);

		if (isset($case['press']))
		{
			$this->pressEditorButton($I, $engine, $id, self::labelFor($engine, $case['press']));
			return;
		}

		$this->chooseFromEditorMenu($I, $engine, $id, $case['choose'][0], self::labelFor($engine, $case['choose'][1]));
	}

	private function alignTheTableRight(\WebDriverTester $I, $engine, $id)
	{
		$I->executeJS(self::SELECT_TABLE, array($id));
		$this->pressEditorButton($I, $engine, $id, 'Align right');
	}

	private function insertATable(\WebDriverTester $I, $engine, $id)
	{
		$this->pressKeysInTheFirstParagraph($I, $id, array(\Facebook\WebDriver\WebDriverKeys::END));
		$this->openEditorMenu($I, $engine, $id, 'Table');
		$this->pointAtEditorMenuItem($I, $engine, 'Table');
		$I->waitForElementVisible(self::$twoByTwo[$engine], 10);
		$I->moveMouseOver(self::$twoByTwo[$engine]);
		$I->click(self::$twoByTwo[$engine]);
	}

	private function chooseAStyle(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$this->pressKeysInTheFirstParagraph($I, $id, self::firstWord());
		$this->chooseEditorStyle($I, $engine, $id, $case['style'][0], $case['style'][1]);
	}

	/**
	 * Open a dialog as {@see EditorEngineActionsCest::chooseAfterKeys()} does, type what the case's fill holds into its first field and submit it, answering with the button the case's confirm names what the engine asks next.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param \Codeception\Example $case
	 * @return void
	 */
	private function completeADialog(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$dialog = $this->editorDialog($engine);
		$submit = $this->dialogButton($engine, self::$submits[$engine]);

		$this->chooseAfterKeys($I, $engine, $id, $case);
		$I->waitForElementClickable($submit, 10);

		if (isset($case['fill']))
		{
			$I->pressKey($dialog.'//input', $case['fill']);
		}

		$I->click($submit);

		if (isset($case['confirm']))
		{
			$confirm = $this->dialogButton($engine, $case['confirm'][$engine]);
			$I->waitForElementClickable($confirm, 10);
			$I->click($confirm);
		}

		$I->waitForElementNotVisible($dialog, 10);
	}

	/**
	 * @param string $engine
	 * @param string $label
	 * @return string XPath to the button of the dialog the editor has open
	 */
	private function dialogButton($engine, $label)
	{
		return $this->editorDialog($engine).'//button[normalize-space(.)="'.$label.'"]';
	}

	private function changeTheBorderOfTheTable(\WebDriverTester $I, $engine, $id)
	{
		$dialog = $this->editorDialog($engine);

		$this->pressKeysInTheFirst($I, $id, 'td', array(\Facebook\WebDriver\WebDriverKeys::END));
		$this->chooseFromEditorMenu($I, $engine, $id, 'Table', 'Table properties');
		$I->waitForElementVisible($dialog.self::$border[$engine], 10);
		$I->fillField($dialog.self::$border[$engine], '2');
		$I->click($this->dialogButton($engine, self::$submits[$engine]));
		$I->waitForElementNotVisible($dialog, 10);
	}

	/**
	 * @param string $engine
	 * @param string|string[] $label one label, or one by engine
	 * @return string
	 */
	private static function labelFor($engine, $label)
	{
		return is_array($label) ? $label[$engine] : $label;
	}

	private function haveCopiedALink(\WebDriverTester $I)
	{
		$this->copyFromAPage($I, self::LINK);
	}

	private function haveCopiedALinkAndAParagraph(\WebDriverTester $I)
	{
		$this->copyFromAPage($I, self::LINK.'<p>Second</p>');
	}

	private function haveCopiedWordMarkup(\WebDriverTester $I)
	{
		$this->copyFromAPage($I, self::WORD_MARKUP);
	}

	private function haveCopiedTextWithTabs(\WebDriverTester $I)
	{
		$this->copyFromAPage($I, "a\tb\n\nc", self::SHOW_TEXT_SELECTED, '#shown-text');
	}

	private function haveCopiedRichText(\WebDriverTester $I)
	{
		$this->copyFromAPage($I, self::RICH_TEXT);
	}

	/**
	 * Copy from a page with Ctrl+C.
	 *
	 * @param \WebDriverTester $I
	 * @param string $content
	 * @param string $show the script that shows and selects it
	 * @param string $from CSS selector of the element that has the focus then
	 * @return void
	 */
	private function copyFromAPage(\WebDriverTester $I, $content, $show = self::SHOW_SELECTED, $from = 'body')
	{
		$I->amOnPage(\Helper\NewsForm::PAGE.'list');
		$I->executeJS($show, array($content));
		$I->pressKey($from, array('ctrl', 'c'));
	}

	private function pasteWhatWasCopied(\WebDriverTester $I, $engine, $id, \Codeception\Example $case)
	{
		$this->pressKeysInTheFirstParagraph($I, $id, $case['keys']);
		$this->paste($I, $id, array('ctrl', 'v'));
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
		$this->pressKeysInTheFirstParagraph($I, $id, self::firstWord());
		$this->paste($I, $id, $case['keys']);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $id the editor area's id
	 * @param array $chord the keys that paste, held together
	 * @return void
	 */
	private function paste(\WebDriverTester $I, $id, array $chord)
	{
		$before = $I->grabEditorContent($id);
		$I->switchToIFrame('#'.$id.\Helper\Editor::FRAME_SUFFIX);
		$I->pressKey('body', $chord);
		$I->switchToIFrame();
		$I->assertTrue(\Test\Poll::until(function () use ($I, $id, $before)
		{
			return $I->grabEditorContent($id) !== $before;
		}, 10), 'the paste reached the editor');
	}

	/**
	 * @return array the keys that put the caret behind the first letter of the link in "See stored", where both engines have it inside the link
	 */
	private static function insideTheLink()
	{
		return array_merge(array(\Facebook\WebDriver\WebDriverKeys::HOME), array_fill(0, 6, \Facebook\WebDriver\WebDriverKeys::ARROW_RIGHT));
	}

	/**
	 * @return array the keys that select the four letters a paragraph begins with
	 */
	private static function firstWord()
	{
		$letter = array('shift', \Facebook\WebDriver\WebDriverKeys::ARROW_RIGHT);

		return array(\Facebook\WebDriver\WebDriverKeys::HOME, $letter, $letter, $letter, $letter);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $id the editor area's id
	 * @param array $keys what {@see \Codeception\Module\WebDriver::pressKey()} takes after the element, one after the other
	 * @return void
	 */
	private function pressKeysInTheFirstParagraph(\WebDriverTester $I, $id, array $keys)
	{
		$this->pressKeysInTheFirst($I, $id, 'p', $keys);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $id the editor area's id
	 * @param string $element CSS selector of what to click first
	 * @param array $keys as {@see EditorEngineActionsCest::pressKeysInTheFirstParagraph()} takes them
	 * @return void
	 */
	private function pressKeysInTheFirst(\WebDriverTester $I, $id, $element, array $keys)
	{
		$I->switchToIFrame('#'.$id.\Helper\Editor::FRAME_SUFFIX);
		$I->click($element);
		call_user_func_array(array($I, 'pressKey'), array_merge(array('body'), $keys));
		$I->switchToIFrame();
	}
}
