<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * @group plugins
 *
 * News and pages read from another system's database are stored as the importing administrator's own would be, and look as they did there.
 */
class importedPostTest extends \Codeception\Test\Unit
{
	use \Test\Locales;
	use \Test\PostClasses;

	const SCRIPT = '<script>document.title="q7p"</script>';

	/** @var e_parse */
	private $parser;

	/** @var array */
	private $postBefore;

	protected function _before()
	{
		foreach (array('wordpress', 'PHPNuke', 'e107') as $provider)
		{
			require_once(e_PLUGIN.'import/providers/'.$provider.'_import_class.php');
		}

		require_once(e_PLUGIN.'import/import_links_class.php');
		require_once(__DIR__.'/import_source_double.php');

		$this->postBefore = $_POST;
		$this->parser = e107::getParser();
		$_POST = array('news_author' => '0', 'pcontent' => '1');
		e107::setRegistry('core/e107/singleton/e_parse', new e_parse());
	}

	protected function _after()
	{
		$_POST = $this->postBefore;
		e107::setRegistry('core/e107/singleton/e_parse', $this->parser);
	}

	public function testAWordpressPostIsStoredAsTheImportersOwn()
	{
		$post = $this->wordpressPost('<p class="a">Say "hi", it\'s <em>one</em> &amp; two</p>'.self::SCRIPT, 'Tom & "Jerry"'.self::SCRIPT, 'Short'.self::SCRIPT);
		$news = $this->imported(new wordpress_import(), 'news', $post, e_UC_NOBODY);
		$page = $this->imported(new wordpress_import(), 'page', $post, e_UC_NOBODY);
		$own = $this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($post)
		{
			return e107::getParser()->toDB(array($post['post_content'], $post['post_title'], $post['post_excerpt']));
		});

		self::assertSame(array('[html]'.$own[0].'[/html]', $own[1], $own[2]), array($news['news_body'], $news['news_title'], $news['news_summary']));
		self::assertSame(array('[html]'.$own[0].'[/html]', $own[1]), array($page['page_text'], $page['page_title']));
		self::assertStringNotContainsString('<script', implode($own));
	}

	public function testAnImporterWhoMayPostScriptGetsTheTextAsTheSourceHasIt()
	{
		$text = '<pre><code>a &lt; b</code></pre> <ins>"c"</ins> [code]d &lt; e[/code]'.self::SCRIPT;
		$post = $this->wordpressPost($text, $text);
		$item = $this->contentItem('Heading', $text);

		$news = $this->imported(new wordpress_import(), 'news', $post, e_UC_PUBLIC);
		$page = $this->imported(new e107_import(), 'page', $item, e_UC_PUBLIC);

		self::assertSame(array('[html]'.$text.'[/html]', $text, '[html]'.$text.'[/html]'), array($news['news_body'], $news['news_title'], $page['page_text']));
	}

	public function testAPhpNukeStoryIsStoredAsTheImportersOwn()
	{
		$story = array('sid' => '7', 'title' => 'Title'.self::SCRIPT, 'hometext' => '<p>Home</p>'.self::SCRIPT, 'bodytext' => '<p>More</p>'.self::SCRIPT, 'topic' => '1',
			'acomm' => '0', 'comments' => '0', 'datestamp' => '1700000000', '' => '1');
		$topic = array('topicid' => '7', 'topicname' => 'topic', 'topictext' => '<b>Topic</b>'.self::SCRIPT, 'topicimage' => 'topic.png');

		$news = $this->imported(new PHPNuke_import(), 'news', $story, e_UC_NOBODY);
		$category = $this->imported(new PHPNuke_import(), 'newscategory', $topic, e_UC_NOBODY);

		self::assertSame(array('Title', '[html]<p>Home</p>[/html]', '[html]<p>More</p>[/html]'), array($news['news_title'], $news['news_body'], $news['news_extended']));
		self::assertSame(array('<b>Topic</b>', 'topic.png'), array($category['category_name'], $category['category_icon']));
	}

	public function testAnItemOfTheContentPluginIsNotEncodedAgain()
	{
		$item = $this->contentItem('It&#039;s &quot;one&quot;', '<p class=&quot;a&quot;>Body, it&#039;s &amp; &lt;b&gt;</p>'.self::SCRIPT);

		$page = $this->imported(new e107_import(), 'page', $item, e_UC_NOBODY);
		$chapter = $this->imported(new e107_import(), 'pagechapter', $item, e_UC_NOBODY);

		self::assertSame('It&#039;s &quot;one&quot;', $page['page_title']);
		self::assertSame('It&#039;s &quot;one&quot;', $chapter['chapter_name']);
		self::assertSame('<p class="a">Body, it\'s &amp; &lt;b></p>', $this->shown($page['page_text']));
		self::assertStringNotContainsString('<script', $chapter['chapter_meta_description']);
	}

	public function testAQuoteWrittenAsAnEntityStaysInItsAttribute()
	{
		foreach (array("<b title='it&#039;s lang=q7 here'>t</b>", "<b title='it&#39;s lang=q7 here'>t</b>", '<b title="it&#039;s lang=q7 here">t</b>') as $typed)
		{
			$this->assertTitleOfShownTag("it's lang=q7 here", $this->imported(new wordpress_import(), 'news', $this->wordpressPost($typed), e_UC_NOBODY)['news_body']);
		}

		$this->assertTitleOfShownTag('5" lang=q7 6" wide', $this->imported(new wordpress_import(), 'news', $this->wordpressPost('<b title="5&quot; lang=q7 6&quot; wide">t</b>'), e_UC_NOBODY)['news_body']);
	}

	public function testCodeStaysReadable()
	{
		$post = $this->wordpressPost('<pre class="wp-block-code"><code>if (a &lt; b) echo "x";</code></pre>[code]if (c &lt; d) echo 5;[/code]');

		$shown = $this->shown($this->imported(new wordpress_import(), 'page', $post, e_UC_NOBODY)['page_text']);

		self::assertStringContainsString('<pre class="wp-block-code">if (a &lt; b) echo "x";</pre>', $shown);
		self::assertStringContainsString('>if (c &lt; d) echo 5;</pre>', $shown);
	}

	public function testACommentInATextWithoutTagsStaysHidden()
	{
		$post = $this->wordpressPost("First.\n\n<!--more-->\n\nSecond.");

		foreach (array($this->imported(new wordpress_import(), 'news', $post, e_UC_NOBODY), $this->importedFromFeed('news', $post, e_UC_NOBODY)) as $news)
		{
			self::assertSame("[html]First.\n\n<!--more-->\n\nSecond.[/html]", $news['news_body']);
		}
	}

	public function testATextKeepsWhatFollowsALessThanSign()
	{
		$news = $this->imported(new wordpress_import(), 'news', $this->wordpressPost('Range <[1..5]> and I <3 <b>you</b>'), e_UC_NOBODY);

		self::assertSame('Range &lt;[1..5]> and I &lt;3 <b>you</b>', $this->shown($news['news_body']));
	}

	public function testABbcodeThatBeginsInAnAttributeBringsNoScript()
	{
		foreach (array('[code]' => '[/code]', '[code=x]' => '[/code]', '[youtube]' => '[/youtube]') as $start => $end)
		{
			$text = '<i title="'.$start.'">x</i>'.$end.' <b title=" onmouseover=q7p() ">h</b>';

			foreach (array($this->imported(new wordpress_import(), 'news', $this->wordpressPost($text), e_UC_NOBODY), $this->importedFromFeed('news', $this->wordpressPost($text), e_UC_NOBODY)) as $news)
			{
				self::assertSame(0, preg_match('/<[^<>"]*(?:"[^"]*"[^<>"]*)*\son[a-z]+\s*=/i', $this->shown($news['news_body'])), $this->shown($news['news_body']));
			}
		}
	}

	public function testAnEncodedTagStaysTextWhateverStandsRoundIt()
	{
		$frame = '&lt;iframe src="https://example.test/q7p"&gt;&lt;/iframe&gt;&lt;script&gt;q7p()&lt;/script&gt;';

		foreach (array('[code]%s[/code]', "[code\n]%s[/code]", "[code\r\nx]%s[/code]", "[code]%s[/code\n]", '[code]%s', '<b title="[code]">%s[/code]</b>', '<pre><code>%s</code></pre>', "<b title='<pre><code '>hi ' id=q7p y='z'>%s</code></pre></b>") as $round)
		{
			$news = $this->imported(new wordpress_import(), 'news', $this->wordpressPost(sprintf($round, $frame), sprintf($round, $frame)), e_UC_NOBODY);
			$shown = $this->shown($news['news_body']).$this->shown($news['news_title']);

			if ($round[0] === '[')
			{
				self::assertStringContainsString('&lt;iframe', $shown, $round);
			}

			self::assertSame(0, preg_match('/<(?:iframe|script)|<[^<>]*\sid=["\']?q7p/', $shown), $shown);
		}
	}

	public function testInsertedTextStays()
	{
		$texts = array(
			'a <ins datetime="2020-01-01T00:00:00+00:00">text</ins> b' => 'a <u>text</u> b',
			"a <INS\n cite='x'>text</INS> b"                          => 'a <u>text</u> b',
			'a <ins>text'.self::SCRIPT.'</ins> b'                      => 'a <u>text</u> b',
			'a <inset>text</inset> b'                                  => 'a text b',
		);

		foreach ($texts as $typed => $stored)
		{
			$page = $this->imported(new wordpress_import(), 'page', $this->wordpressPost($typed), e_UC_NOBODY);
			$item = $this->imported(new e107_import(), 'page', $this->contentItem('Heading', $typed), e_UC_NOBODY);

			self::assertSame(array('[html]'.$stored.'[/html]', '[html]'.$stored.'[/html]'), array($page['page_text'], $item['page_text']), $typed);
		}
	}

	public function testInsertedTextInCapitalsStaysWhateverTheLocale()
	{
		$post = $this->wordpressPost('a <INS cite="x">text</INS> b');
		$expected = $this->imported(new wordpress_import(), 'page', $post, e_UC_NOBODY);
		$restore = $this->withTurkishLocale(LC_CTYPE);

		try
		{
			$page = $this->imported(new wordpress_import(), 'page', $post, e_UC_NOBODY);
		}
		finally
		{
			$restore();
		}

		self::assertSame('[html]a <u>text</u> b[/html]', $expected['page_text']);
		self::assertSame($expected['page_text'], $page['page_text']);
	}

	public function testATextWithABodyTagKeepsItsStart()
	{
		foreach (array('<body>Hello world, <b>this</b> is it.</body>', "<bo\rdy class='a'>Hello world, <b>this</b> is it.</BODY>") as $text)
		{
			foreach ($this->importedEverywhere($text) as $stored)
			{
				self::assertStringStartsWith('[html]<div', $stored);
				self::assertStringContainsString('>Hello world, <b>this</b> is it.</div>', $stored);
			}
		}
	}

	public function testABodyTagInACommentBringsNoScript()
	{
		foreach (array('<div>q<b><!--<body x>%s--></b></div>', '<iframe><</body>body x>%s</iframe>', '<b><!--<body x>%s--></b>') as $round)
		{
			foreach ($this->importedEverywhere(sprintf($round, self::SCRIPT)) as $stored)
			{
				self::assertStringNotContainsString('<script', preg_replace('/<!--.*?-->/s', '', $this->shown($stored)), $round);
			}
		}
	}

	/**
	 * @param string $text
	 * @return string[] how a WordPress post, a feed's item and an item of the Content plugin with $text are stored for an importer without the script right
	 */
	private function importedEverywhere($text)
	{
		$post = $this->wordpressPost($text);

		return array(
			$this->imported(new wordpress_import(), 'news', $post, e_UC_NOBODY)['news_body'],
			$this->importedFromFeed('news', $post, e_UC_NOBODY)['news_body'],
			$this->imported(new e107_import(), 'page', $this->contentItem('Heading', $text), e_UC_NOBODY)['page_text'],
		);
	}

	public function testATagLeftOpenDoesNotTakeTheEndOfTheHtmlWithIt()
	{
		$page = $this->imported(new wordpress_import(), 'page', $this->wordpressPost('Before <select><option>one'), e_UC_NOBODY);

		self::assertStringStartsWith('[html]Before', $page['page_text']);
		self::assertStringEndsWith('[/html]', $page['page_text']);
	}

	public function testAnImporterWhoMayNotPostHtmlImportsText()
	{
		$page = $this->imported(new wordpress_import(), 'page', $this->wordpressPost('<p>One</p>'), e_UC_NOBODY, e_UC_NOBODY);

		self::assertSame('One', $page['page_text']);
	}

	public function testAPageKeepsItsPassword()
	{
		$post = array('post_password' => 'it\'s "q7" & <b>') + $this->wordpressPost('Body');

		self::assertSame($post['post_password'], $this->imported(new wordpress_import(), 'page', $post, e_UC_NOBODY)['page_password']);
	}

	public function testALinkIsEncodedOnce()
	{
		$link = array('link_name' => '<b title="5&quot; x">q7p</b>', 'link_url' => 'https://example.test/q7p', 'link_description' => 'It\'s "one"', 'link_visible' => 'Y');
		$row = $this->imported(new wordpress_import(), 'links', $link, e_UC_NOBODY, e_UC_PUBLIC, (new links_import())->getDefaults());

		try
		{
			self::assertTrue($this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($row)
			{
				return (new links_import())->saveData($row);
			}));

			$stored = e107::getDb()->retrieve('links', 'link_name, link_description', "link_url = 'https://example.test/q7p'");

			$this->assertTitleOfShownTag('5" x', $stored['link_name']);
			self::assertSame('[html]It&#039;s &quot;one&quot;[/html]', $stored['link_description']);
		}
		finally
		{
			e107::getDb()->delete('links', "link_url = 'https://example.test/q7p'");
		}
	}

	public function testALinkOfAFeedIsLeftToTheTableToEncode()
	{
		$row = $this->importedFromFeed('links', array('link_name' => '<b title="5&quot; x">q7p</b>', 'link_url' => 'https://example.test/?a=1&b=2', 'link_description' => '', 'link_visible' => 'Y'), e_UC_NOBODY);

		self::assertSame(array('<b title="5&quot; x">q7p</b>', 'https://example.test/?a=1&b=2'), array($row['link_name'], $row['link_url']));
	}

	/**
	 * @param base_import_class $import
	 * @param string $task
	 * @param array $source a row of the other system
	 * @param int $script the class that may post script
	 * @param int $html the class that may post HTML
	 * @param array $defaults
	 * @return array the row for e107's table
	 */
	private function imported($import, $task, array $source, $script, $html = e_UC_PUBLIC, array $defaults = array())
	{
		$import->init();
		$import->ourDB = new import_source_double(array($source));
		$import->currentTask = $task;

		return $this->withPostClasses($html, $script, function () use ($import, $defaults)
		{
			return $import->getNext($defaults);
		});
	}

	/**
	 * @param string $task
	 * @param array $item of a feed, in WordPress's fields
	 * @param int $script the class that may post script
	 * @return array the row for e107's table
	 */
	private function importedFromFeed($task, array $item, $script)
	{
		$import = new wordpress_import();
		$import->init();
		$import->currentTask = $task;
		$read = Closure::bind(function ($item)
		{
			$this->arrayData = array($item);
		}, $import, 'base_import_class');
		$read($item);

		return $this->withPostClasses(e_UC_PUBLIC, $script, function () use ($import)
		{
			return $import->getNext(array(), 'xml');
		});
	}

	/**
	 * @param string $stored
	 * @return string as a page shows it, without the comments round an [html] block
	 */
	private function shown($stored)
	{
		return preg_replace('/<!-- bbcode-html-(?:start|end) -->/', '', e107::getParser()->toHTML($stored, true, 'BODY'));
	}

	/**
	 * @param string $title
	 * @param string $stored
	 * @return void
	 */
	private function assertTitleOfShownTag($title, $stored)
	{
		$document = new DOMDocument();
		$document->loadHTML('<html><body>'.$this->shown($stored).'</body></html>');
		$tag = $document->getElementsByTagName('b')->item(0);

		self::assertSame($title, $tag->getAttribute('title'), $stored);
		self::assertFalse($tag->hasAttribute('lang'), $stored);
	}

	/**
	 * @param string $content
	 * @param string $title
	 * @param string $excerpt
	 * @return array a published row of wp_posts
	 */
	private function wordpressPost($content, $title = 'Title', $excerpt = '')
	{
		return array('post_author' => '3', 'post_date' => '2012-01-25 04:11:22', 'post_content' => $content, 'post_title' => $title, 'post_excerpt' => $excerpt,
			'post_status' => 'publish', 'comment_status' => 'open', 'post_name' => 'title', 'post_password' => '', 'comment_count' => '0');
	}

	/**
	 * @param string $heading
	 * @param string $text
	 * @return array a row of pcontent that every visitor could read, at the top level
	 */
	private function contentItem($heading, $text)
	{
		return array('content_id' => '7', 'content_heading' => $heading, 'content_summary' => '', 'content_text' => $text, 'content_author' => '1', 'content_icon' => '',
			'content_parent' => '0', 'content_comment' => '0', 'content_rate' => '0', 'content_refer' => '', 'content_datestamp' => '1700000000', 'content_enddate' => '0',
			'content_class' => '0', 'content_order' => '1');
	}
}
