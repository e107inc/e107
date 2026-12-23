<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A title or a name as {@see e_parse::toDB()} stored it, printed by toHTML()'s title contexts, by the admin lists and by what prints it as it is stored.
 */
class storedTitleTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs, \Test\HtmlAttributes, \Test\NewsRows;

	const PICTURE = '<img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>';

	const HANDLER = 'Which <em class=&quot;kept&quot; onclick=&quot;go()&quot;>tea</em>?<script>go()</script><iframe src="/tea.html"></iframe>';

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->withCorePrefs(array('post_script' => e_UC_PUBLIC, 'nested_comments' => 1));
	}

	protected function _after()
	{
		$this->removeNewsItems();
		call_user_func($this->restorePrefs);
	}

	/**
	 * @return array
	 */
	public function ordinaryTitles()
	{
		return array(
			'text'                      => array('Which tea?', 'Which tea?'),
			'entities'                  => array('Tom&#039;s &quot;5 &lt; 6&quot; &amp; more', 'Tom\'s "5 &lt; 6" &amp; more'),
			'signs that begin no tag'   => array('Tea < 3 cups, <5 minutes, > 80 degrees', 'Tea < 3 cups, <5 minutes, > 80 degrees'),
			'tags'                      => array('<b>Which</b> <big>tea</big><br /> now', '<b>Which</b> <big>tea</big><br /> now'),
			'more tags'                 => array('<p align="center"><del>5</del> <ins>4</ins> <nobr>cups</nobr></p><hr /><!-- tea -->', '<p align="center"><del>5</del> <ins>4</ins> <nobr>cups</nobr></p><hr /><!-- tea -->'),
			'attributes without quotes' => array('<font color=red size=+1>Tea</font> <font color=#ff0000>now</font>', '<font color=red size=+1>Tea</font> <font color=#ff0000>now</font>'),
			'a style'                   => array('<SPAN STYLE="color:red;">Tea</SPAN>', '<SPAN STYLE="color:red;">Tea</SPAN>'),
			'quotes as entities'        => array('<span class=&quot;big&quot; title=&#039;Tea&#039;>Tea</span>', '<span class="big" title=\'Tea\'>Tea</span>'),
			'a link'                    => array('<a href="https://e107.org/tea?a=1&amp;b=2" target="_blank">Tea</a>', '<a href="https://e107.org/tea?a=1&amp;b=2" target="_blank">Tea</a>'),
			'a picture'                 => array('<img src="/tea.png" alt="Tea" border="0"> Tea', '<img src="/tea.png" alt="Tea" border="0"> Tea'),
		);
	}

	/**
	 * @dataProvider ordinaryTitles
	 * @param string $stored
	 * @param string $printed
	 */
	public function testAnOrdinaryTitlePrintsAsItIsStored($stored, $printed)
	{
		foreach($this->titleContexts() as $context)
		{
			self::assertSame($printed, e107::getParser()->toHTML($stored, true, $context), $context);
		}
	}

	/**
	 * @dataProvider ordinaryTitles
	 * @param string $stored
	 * @param string $printed
	 */
	public function testAnOrdinaryNamePrintsAsItIsStoredWithoutAContextToo($stored, $printed)
	{
		$html = e107::getParser()->storedHtmlWithoutScript($stored, false);

		self::assertSame($stored, str_replace(array('"big"', "'Tea'"), array('&quot;big&quot;', '&#039;Tea&#039;'), $html));
		self::assertSame($printed, e107::getParser()->toHTML($html));
	}

	/**
	 * @return array
	 */
	public function titlesWithMore()
	{
		return array(
			'a handler'                      => array('Which <em class=&quot;kept&quot; onclick=&quot;go()&quot;>tea</em>?', 'Which <em class="kept">tea</em>?'),
			'a script'                       => array('Which <b>tea</b>?<script>go()</script>', 'Which <b>tea</b>?'),
			'a frame'                        => array('Which <b>tea</b>?<iframe src="/tea.html"></iframe>', 'Which <b>tea</b>?'),
			'a handler without quotes'       => array('<img src=/tea.png onload=go()> Tea', '<img src="/tea.png"> Tea'),
			'a handler after a slash'        => array('<b/onclick=go()>Tea</b>', '<b>Tea</b>'),
			'a bracket as an entity'         => array('&#91;b]Which&#91;/b] <b onclick=go()>tea</b>?', '&#91;b]Which&#91;/b] <b>tea</b>?'),
			'a closing bracket as an entity' => array('[b&#93;Which[/b&#93; <b onclick=go()>tea</b>?', '[b&#93;Which[/b&#93; <b>tea</b>?'),
			'a bracket by its name'          => array('&lsqb;b&rsqb;Which&lbrack;/b&rbrack; <b onclick=go()>tea</b>?', '&lsqb;b&rsqb;Which&lbrack;/b&rbrack; <b>tea</b>?'),
			'a brace by its name'            => array('&lcub;SITENAME&rbrace; <b onclick=go()>tea</b>?', '&lcub;SITENAME&rbrace; <b>tea</b>?'),
			'a brace in hexadecimal'         => array('&#x7b;SITENAME&#X007D; <b onclick=go()>tea</b>?', '&#x7b;SITENAME&#X007D; <b>tea</b>?'),
			'a brace with a zero in front'   => array('&#0123;SITENAME&#0125; <b onclick=go()>tea</b>?', '&#0123;SITENAME&#0125; <b>tea</b>?'),
			'a brace in an attribute'        => array('<b class="&#x7b;e_BASE&#x7d;tea">Which</b> <b onclick=go()>tea</b>?', '<b class="&#x7b;e_BASE&#x7d;tea">Which</b> <b>tea</b>?'),
			'a brace\'s code as text'        => array('&amp;#123;SITENAME&amp;#125; <b onclick=go()>tea</b>?', '&amp;#123;SITENAME&amp;#125; <b>tea</b>?'),
			'a script as an address'         => array('<a href="javascript:go()">Tea</a>', '<a href="#---sanitized---#">Tea</a>'),
		);
	}

	/**
	 * @dataProvider titlesWithMore
	 * @param string $stored
	 * @param string $printed
	 */
	public function testATitleKeepsItsMarkupButNoScriptOrFrames($stored, $printed)
	{
		$tp = e107::getParser();

		foreach($this->titleContexts() as $context)
		{
			self::assertSame($printed, $tp->toHTML($stored, true, $context), $context);
		}

		self::assertSame($printed, $tp->storedHtmlWithoutScript($stored, false));
		self::assertSame($printed, $this->inAdminList($stored));
	}

	public function testATagWithoutAnEndTakesNothingFromWhatFollows()
	{
		$tp = e107::getParser();
		$stored = 'Tea <img src=/tea.png onload=go() ';

		self::assertSame(array(), $this->handlerAttributes($tp->storedHtmlWithoutScript($stored, false).'><b>now</b>'));

		foreach($this->titleContexts() as $context)
		{
			self::assertSame(array(), $this->handlerAttributes($tp->toHTML($stored, true, $context).'><b>now</b>'), $context);
		}
	}

	public function testAQuotedAttributeStaysOneAttribute()
	{
		$tp = e107::getParser();
		$printed = array('stored' => $tp->storedHtmlWithoutScript(self::PICTURE, false), 'admin list' => $this->inAdminList(self::PICTURE));

		foreach($this->titleContexts() as $context)
		{
			$printed[$context] = $tp->toHTML(self::PICTURE, true, $context);
		}

		foreach($printed as $where => $html)
		{
			self::assertSame('<img src="/tea.png" title="x onload=go() y">', $html, $where);
		}
	}

	public function testATitlePrintsItsScriptForACallerThatAsksForIt()
	{
		$tp = e107::getParser();

		foreach($this->titleContexts() as $context)
		{
			self::assertStringContainsString('<script>go()</script>', $tp->toHTML('Tea <script>go()</script>', false, $context.',scripts_on'), $context);
		}

		self::assertStringContainsString('<script>go()</script>', $tp->toHTML('Tea <script>go()</script>', false, 'BODY'));
	}

	public function testATitleWrittenForAnAttributeHoldsNoTag()
	{
		foreach($this->titleContexts() as $context)
		{
			self::assertSame('Tea &lt;b title=&quot;x onmouseover=go() y&quot;&gt;now&lt;/b&gt; < 5', e107::getParser()->toHTML('Tea <b title=&quot;x onmouseover=go() y&quot;>now</b> < 5', false, $context.',er_on'), $context);
		}
	}

	public function testATitleOfAnySizeIsReadInOneStep()
	{
		$long = str_repeat('<b class="a">Tea</b> < 5, ', 5000).'now';

		self::assertSame($long, e107::getParser()->toHTML($long, false, 'TITLE'));
	}

	public function testWhatPrintsAStoredTitleAsItIsLeavesScriptAndFramesOut()
	{
		foreach(array(self::HANDLER => 'Which <em class="kept">tea</em>?', self::PICTURE => '<img src="/tea.png" title="x onload=go() y">') as $stored => $expected)
		{
			foreach($this->printedBy($stored) as $where => $html)
			{
				self::assertStringContainsString($expected, $html, $where);
				self::assertSame(array(), $this->handlerAttributes($html), $where);
				self::assertStringNotContainsString('<script', $html, $where);
				self::assertStringNotContainsString('<iframe', $html, $where);
			}
		}
	}

	/**
	 * @return string[] toHTML()'s contexts for a title or a summary
	 */
	private function titleContexts()
	{
		return array('TITLE', 'USER_TITLE', 'LINKTEXT', 'SUMMARY', 'E_TITLE');
	}

	/**
	 * @param string $stored
	 * @return string what a column of an admin list prints
	 */
	private function inAdminList($stored)
	{
		return e107::getForm()->renderValue('tea_title', $stored, array('type' => 'text', 'title' => 'Title'), 5);
	}

	/**
	 * @param string $stored
	 * @return string[] the HTML of each shortcode that is given $stored, by its name
	 */
	private function printedBy($stored)
	{
		require_once(e_PLUGIN.'forum/shortcodes/batch/view_shortcodes.php');

		$news = e107::getScBatch('news');
		$shown = $news->getScVar('news_item');
		$news->setScVar('news_item', array('news_summary' => $stored));
		$settings = $news->getScVar('param');
		$news->setScVar('param', array());

		$user = e107::getScBatch('user');
		$comment = e107::getScBatch('comment');
		$user->setVars(array('user_customtitle' => $stored));
		$comment->setVars(array('comment_subject' => $stored));

		$post = (new ReflectionClass('plugin_forum_view_shortcodes'))->newInstanceWithoutConstructor();
		$post->postInfo = array('user_customtitle' => $stored);

		$printed = array(
			'news summary'              => $news->sc_news_summary(),
			'a title of a member'         => $user->sc_user_customtitle(),
			'a title of an author'        => $post->sc_customtitle(),
			'the subject of a comment'  => $comment->sc_subject(),
		);

		$news->setScVar('news_item', $shown);
		$news->setScVar('param', $settings);

		return $printed + $this->printedFromNews($stored);
	}

	/**
	 * @param string $stored
	 * @return string[] the HTML of what a published news item with $stored for its title and its summary gives a menu, the featurebox and the related list
	 */
	private function printedFromNews($stored)
	{
		require_once(e_PLUGIN.'news/e_sitelink.php');
		require_once(e_PLUGIN.'news/e_featurebox.php');
		require_once(e_PLUGIN.'download/e_tagwords.php');

		$this->removeNewsItems();
		$marker = uniqid('storedtitle', false);
		$id = $this->haveNewsItem($stored, array('news_summary' => $stored, 'news_meta_keywords' => $marker, 'news_render_type' => '5', 'news_datestamp' => time() + 3600));

		$links = new news_sitelink();
		$boxes = new news_featurebox();
		$tag = new e_tagwords_download();
		$link = current($links->last_ten());
		$box = array_column((array) $boxes->process(), 'body', 'url');
		$tag->row = array('download_id' => 5, 'download_name' => $stored);

		return array(
			'a menu of news'           => $link['link_name'],
			'its description'          => $link['link_description'],
			'the featurebox'           => $box['{e_BASE}news.php?extend.'.$id],
			'the related list'         => (string) e107::getForm()->renderRelated(array('types' => 'news'), $marker, array('news' => 0)),
			'the tag words'            => $tag->getLink(5),
		);
	}
}
