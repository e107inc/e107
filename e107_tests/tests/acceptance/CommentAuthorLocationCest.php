<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The location beside a comment is the author's answer to the profile field of that name, printed as the profile prints it.
 */
class CommentAuthorLocationCest
{
	const MEMBER = 'k7lmember';

	/** @var int */
	private $news;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$dbh = $I->getDbModule()->_getDbh();

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE 'user_location'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN user_location');
		}
	}

	/**
	 * @example { "type": 1, "answer": "K7l town &amp; country &lt;3", "shown": "Location: K7l town &amp; country &lt;3" }
	 * @example { "type": 1, "answer": "[b]K7l[/b] &quot;town&quot;", "shown": "Location: <strong class='bbcode bold bbcode-b'>K7l</strong> \"town\"" }
	 * @example { "type": 3, "answer": "K7l <i>town</i>", "shown": "Location: K7l <i>town</i>" }
	 * @example { "type": 2, "choices": "K7l &amp; co,K7l&#039;s", "answer": "K7l &amp; co", "shown": "Location: K7l &amp; co" }
	 * @example { "type": 2, "choices": "K7l &amp; co,K7l&#039;s", "answer": "K7l&#039;s", "shown": "Location: K7l" }
	 * @example { "type": 2, "choices": "K7l[E_COMMA] France,Rome", "answer": "K7l, France", "shown": "Location: K7l, France" }
	 * @example { "type": 2, "choices": "1|K7l[E_COMMA] France,2|Rome", "answer": "1", "shown": "Location: K7l, France" }
	 * @example { "type": 10, "answer": "array ( 0 => 'K7l town', 1 => 'K7l village',)", "shown": "Location: K7l town, K7l village" }
	 */
	public function anOrdinaryLocationIsPrinted(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->haveCommentFrom($I, $example['type'], $example['answer'], isset($example['choices']) ? $example['choices'] : '');

		$I->amOnPage('/news.php?extend.'.$this->news);
		$I->see('k7l comment');
		$I->seeInSource($example['shown']);
	}

	/**
	 * @example { "type": 1, "answer": "K7l<script>go()</script><img src=/tea.png onload=go()>" }
	 * @example { "type": 1, "answer": "K7l<img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>" }
	 * @example { "type": 3, "answer": "K7l<script>go()</script><img src=/tea.png onload=go()>" }
	 * @example { "type": 10, "answer": "array ( 0 => 'K7l<script>go()</script><img src=/tea.png onload=go()>',)" }
	 * @example { "type": 12, "answer": "K7l<script>go()</script><img src=/tea.png onload=go()>" }
	 * @example { "type": 14, "answer": "K7l<script>go()</script><img src=/tea.png onload=go()>" }
	 * @example { "type": 14, "answer": "K7l[quote=&lt;b title=&quot;a&amp;#039; onload=go() b&quot;&gt;x&lt;/b&gt;]x[/quote]" }
	 */
	public function aLocationIsPrintedWithoutScript(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->haveCommentFrom($I, $example['type'], $example['answer']);

		foreach(array('/news.php?extend.', '/comment.php?comment.news.') as $page)
		{
			$I->amOnPage($page.$this->news);
			$I->see('Location: K7l');
			$I->dontSeeElement('[onload="go()"]');
			$I->dontSeeInSource('<script>go()');
		}
	}

	public function aLocationThatIsNoneOfTheChoicesIsLeftOut(AcceptanceTester $I)
	{
		$this->haveCommentFrom($I, 2, 'K7l', 'Rome,Paris');

		$I->amOnPage('/news.php?extend.'.$this->news);
		$I->see('k7l comment');
		$I->dontSee('Location');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int              $type   the field's EUF_* type
	 * @param string           $answer the author's answer, as stored
	 * @param string           $choices the answers that the field offers, as stored
	 */
	private function haveCommentFrom(AcceptanceTester $I, $type, $answer, $choices = '')
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD user_location TEXT');

		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name' => 'location',
			'user_extended_struct_text' => 'Location',
			'user_extended_struct_type' => $type,
			'user_extended_struct_values' => $choices,
		)));

		$member = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, 'user_location' => $answer));

		$this->news = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('k7l item', array('news_allow_comments' => 0)));
		$I->haveInDatabase('e107_comments', \Test\Rows::comment(array(
			'comment_item_id' => $this->news, 'comment_type' => '0', 'comment_comment' => 'k7l comment',
			'comment_author_id' => $member, 'comment_author_name' => self::MEMBER, 'comment_datestamp' => time() - 60,
		)));
	}
}
