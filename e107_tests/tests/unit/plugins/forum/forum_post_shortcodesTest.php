<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * Quoting a post fills the reply box with the post as its author wrote it,
 * bbcode included, inside a [quote] block naming the author. A [hide] block
 * goes into the box sealed, unless the quoter may see it.
 */
class forum_post_shortcodesTest extends \Test\Unit
{
	use \Test\HideGlobals;

	/** A link whose title holds both kinds of quote, as e107 stores it in a post. */
	const QUOTED_LINK = '<p><a href=&quot;#&quot; title=&quot;a &#039; &amp;quot; data-x=1 b=&amp;quot;&quot;>t</a></p>';

	/** A class the user of these tests is not in. */
	const HTML_CLASS = 77;

	protected function _before()
	{
		e107::lan('forum', 'front', true);

		require_once(e_PLUGIN.'forum/forum_class.php');
		require_once(e_PLUGIN.'forum/shortcodes/batch/post_shortcodes.php');
	}

	public function testQuotingAPostKeepsItsBbcodeInsideAQuoteBlock()
	{
		self::assertStringContainsString("[quote=admin]\nA [b]plain[/b] reply to quote\n[/quote]",
			$this->quoteBox('A [b]plain[/b] reply to quote'));
	}

	public function testAQuoteNamesAnAuthorWhoseNameHoldsAPercentSign()
	{
		self::assertStringContainsString("[quote=100%s]\nA reply\n[/quote]", $this->quoteBox('A reply', false, '100%s'));
	}

	public function testAPostStoredAsHtmlIsQuotedAsItsSource()
	{
		self::assertStringContainsString("[quote=admin]\n&lt;p&gt;An &lt;b&gt;HTML&lt;/b&gt; reply&lt;/p&gt;\n[/quote]",
			$this->quoteBox('[html]<p>An <b>HTML</b> reply</p>[/html]'));
	}

	public function testAPostThatNamesATagStaysATextWhenAnHtmlPosterQuotesOrEditsIt()
	{
		foreach(array(array(e_UC_PUBLIC, '&amp;lt;', '[code]&amp;lt;b&gt;[/code]'), array(e_UC_NOBODY, '&lt;', '[code]&lt;b&gt;[/code]')) as $case)
		{
			$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => $case[0]));
			$editor = e107::wysiwyg(null, true);

			try
			{
				self::assertStringContainsString("[quote=admin]\nUse ".$case[1].'b&gt;, 5 '.$case[1]." 6\n[/quote]", $this->quoteBox('Use &lt;b&gt;, 5 &lt; 6'));
				self::assertStringContainsString("[quote=admin]\n".$case[2]."\n[/quote]", $this->quoteBox('[code]&lt;b&gt;[/code]'), 'a quoted sample');
				self::assertStringContainsString('>Use '.$case[1].'b&gt;, 5 &lt; 6 [code]&lt;b&gt;[/code]</textarea>', $this->postBox('edit', 'Use &lt;b&gt;, 5 &lt; 6 [code]&lt;b&gt;[/code]'));
			}
			finally
			{
				e107::wysiwyg($editor);
				$restorePrefs();
			}
		}
	}

	public function testAPostComesBackFromAPreviewAsItWasTyped()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false));
		$editor = e107::wysiwyg(null, true);
		$posted = $_POST;
		$typed = "Use &lt;b>, &amp;lt; and <i>, it's 5 & \"6\"";
		$_POST['post'] = $typed;

		try
		{
			self::assertSame(1, preg_match('#<textarea[^>]*>(.*?)</textarea>#s', $this->postBox('rp', ''), $box));
			self::assertSame($typed, html_entity_decode($box[1], ENT_QUOTES, 'UTF-8'));
		}
		finally
		{
			$_POST = $posted;
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * An edited post is saved with its author's rights, whoever edits it.
	 */
	public function testAnEditedPostThatNamesATagStaysATextWhereItsAuthorMayPostHtml()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => self::HTML_CLASS));
		$editor = e107::wysiwyg(null, true);
		$loaded = e107::getRegistry('core/e107/user/1');
		$author = e107::getObject('e_system_user');
		$author->setData(array('user_id' => 1, 'user_class' => (string) self::HTML_CLASS));
		e107::setRegistry('core/e107/user/1', $author);

		try
		{
			self::assertStringContainsString("[quote=admin]\nUse &lt;b&gt;\n[/quote]", $this->quoteBox('Use &lt;b&gt;'), 'the user of this test may not post HTML');
			self::assertStringContainsString('>Use &amp;lt;b&gt;</textarea>', $this->postBox('edit', 'Use &lt;b&gt;'));
		}
		finally
		{
			e107::setRegistry('core/e107/user/1', $loaded);
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * The rich-text editor reads a post holding the [html] marker anywhere as HTML, so its edit box hands the editor that HTML as its author wrote it.
	 */
	public function testTheEditBoxGivesTheRichTextEditorAPostHoldingTheHtmlMarkerAnywhereAsWritten()
	{
		foreach(array('[html]<p><a href=&quot;#&quot; title=&quot;a data-x=1 b&quot;>t</a></p>[/html]', 'Intro [html]<p><a href=&quot;#&quot; title=&quot;a data-x=1 b&quot;>t</a></p>[/html]') as $entry)
		{
			self::assertSame(str_replace('&quot;', '"', $entry), $this->richTextBox('edit', $entry), $entry);
		}
	}

	/**
	 * The rich-text editor's converter decodes the quotes of a quote's text itself, so the quote box hands it the post as stored.
	 */
	public function testTheRichTextEditorDecodesAQuotedPostOnce()
	{
		$this->assertTheEditorGetsTheQuotedLinkAsWritten('[html]'.self::QUOTED_LINK.'[/html]', 'admin');
	}

	/**
	 * Nothing in a quoted post or its author's name makes the [html] marker, which would have the editor's converter skip its decoding.
	 *
	 * @dataProvider markerMakers
	 */
	public function testNothingInAQuotedPostOrItsAuthorsNameMakesTheHtmlMarker($entry, $author)
	{
		$this->assertTheEditorGetsTheQuotedLinkAsWritten($entry, $author);
	}

	/**
	 * A reply that is sent before the rich-text editor runs quotes the post as it is.
	 */
	public function testAReplySentAsItsBoxStandsKeepsTheQuotedPost()
	{
		$stored = $this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function ()
		{
			return e107::getParser()->toDB($this->richTextBox('quote', self::QUOTED_LINK));
		});

		self::assertSame("[quote=admin]\n".self::QUOTED_LINK."\n[/quote]", trim(str_replace('&#61;', '=', $stored)));
	}

	/** @return array[] a post as stored and its author's name */
	public function markerMakers()
	{
		return array(
			'a nested marker, in a post stored as text' => array('x[ht[/html]ml]'.self::QUOTED_LINK, 'admin'),
			'a name ending in [html, on a post stored as text' => array(self::QUOTED_LINK, 'admin[html'),
			'a nested marker, in a post stored as HTML' => array('[html]x[ht[/html]ml]'.self::QUOTED_LINK.'[/html]', 'admin'),
			'a name ending in [html, on a post stored as HTML' => array('[html]'.self::QUOTED_LINK.'[/html]', 'admin[html'),
		);
	}

	public function testHiddenBlocksAreSealedAndTheRestIsQuotedAsWritten()
	{
		$box = $this->quoteBox('Before [hide]FIRST[/hide] between [b]bold[/b] [hide=x]SECOND[/hide] after');

		self::assertSame(1, preg_match('#\[quote=admin\]\nBefore \[hide\]([\w.-]+)\[/hide\] between \[b\]bold\[/b\] \[hide\]([\w.-]+)\[/hide\] after\n\[/quote\]#', $box, $sealed), $box);
		self::assertSame('FIRST', $this->forum(true)->unsealHidden($sealed[1]));
		self::assertSame('SECOND', $this->forum(true)->unsealHidden($sealed[2]));
	}

	public function testABlockTooLongToSealIsLeftOut()
	{
		self::assertStringContainsString("[quote=admin]\nBefore  after\n[/quote]", $this->quoteBox('Before [hide]' . str_repeat('a', 7000) . '[/hide] after'));
	}

	public function testAQuoterWhoMaySeeAHiddenBlockQuotesItAsWritten()
	{
		self::assertStringContainsString("[quote=admin]\nBefore [hide=x]SECRET[/hide] after\n[/quote]",
			$this->quoteBox('Before [hide=x]SECRET[/hide] after', true));
	}

	/**
	 * @dataProvider hiddenBlocks
	 * @param string $entry
	 */
	public function testHiddenContentIsNotQuoted($entry)
	{
		$box = $this->quoteBox($entry);

		self::assertStringContainsString('[quote=admin]', $box);
		self::assertStringContainsString('Before', $box);
		self::assertStringNotContainsString('SECRET', $box);
	}

	/**
	 * @return array
	 */
	public function hiddenBlocks()
	{
		return array(
			'plain'                      => array('Before [hide]SECRET[/hide] after'),
			'upper case'                 => array('Before [HIDE]SECRET[/HIDE] after'),
			'mixed case and a parameter' => array('Before [Hide=foo]SECRET[/hIDE] after'),
			'numbered, across lines'     => array("Before\n[hide2]\nSECRET\n[/hide2]\nafter"),
			'a longer word'              => array('Before [hideme]SECRET[/hide] after'),
			'nested'                     => array('Before [hide][hide]a[/hide] SECRET[/hide] after'),
			'inside a table'             => array('Before [table][tr][td][hide]SECRET[/hide][/td][/tr][/table] after'),
			'stored as HTML'             => array('[html]<p>Before [hide]SECRET[/hide] after</p>[/html]'),
			'a code block never closed'  => array('Before [hide]SECRET [code]x[/hide] after'),
		);
	}

	/**
	 * Nothing the topic page hides is quoted, for posts put together at random from hide tags spelled every way the parser reads them.
	 */
	public function testNothingTheTopicPageHidesIsQuoted()
	{
		$tp = e107::getParser();
		$pieces = array('[html]', '[/html]', '[b][/b]', '[i]', '[/i]', '[code]', '[/code]');
		$containers = array(array('', ''), array('[html]<p>', '</p>[/html]'), array('', ' [html]<p>c</p>[/html]'), array('[table]', '[/table]'), array('[hidex]', '[/hide]'), array('[hide]o ', ' [/hide]'));
		$spell = function ($close) use ($pieces)
		{
			$tag = '[' . ($close ? '/' : '');

			foreach(array('h', 'i', 'd', 'e') as $letter)
			{
				$tag .= (mt_rand(0, 4) === 0 ? $pieces[mt_rand(0, count($pieces) - 1)] : '') . (mt_rand(0, 3) === 0 ? strtoupper($letter) : $letter);
			}

			$suffixes = array('', '', '2', '=a', ' x', 'me', '02');

			return $tag . $suffixes[mt_rand(0, count($suffixes) - 1)] . ']';
		};

		mt_srand(6573);
		$this->holdHideGlobals();

		try
		{
			for($i = 0; $i < 120; $i++)
			{
				$container = $containers[$i % count($containers)];
				$post = $container[0] . 'Before ' . $spell(false) . ' SECRET ' . $spell(true) . ' after' . $container[1];

				$this->allowHiddenContent(false);
				$hidden = $tp->toHTML($post, true);
				$this->allowHiddenContent(true);
				$shown = $tp->toHTML($post, true);
				$this->allowHiddenContent(false);

				if((strpos($hidden, 'SECRET') === false) && (strpos($shown, 'SECRET') !== false))
				{
					self::assertStringNotContainsString('SECRET', $this->quoteBox($post), $post);
				}
			}
		}
		finally
		{
			mt_srand();
			$this->restoreHideGlobals();
		}
	}

	/**
	 * @param bool $mayReadHidden
	 * @return e107forum
	 */
	private function forum($mayReadHidden)
	{
		return $this->make('e107forum', array('mayReadHidden' => $mayReadHidden, 'prefs' => e107::getPlugConfig('forum')));
	}

	/**
	 * @param string $entry
	 * @param bool   $mayReadHidden whether the quoter may see the post's [hide] blocks
	 * @param string $author
	 * @return string
	 */
	private function quoteBox($entry, $mayReadHidden = false, $author = 'admin')
	{
		return $this->postBox('quote', $entry, $mayReadHidden, $author);
	}

	/**
	 * @param string $action        the posting form's action
	 * @param string $entry         the post as stored
	 * @param bool   $mayReadHidden whether the quoter may see the post's [hide] blocks
	 * @param string $author        the post's author's name
	 * @return string the posting form's text box
	 */
	private function postBox($action, $entry, $mayReadHidden = false, $author = 'admin')
	{
		$sc = new plugin_forum_post_shortcodes();
		$sc->setScVar('forum', $this->forum($mayReadHidden));
		$sc->setVars(array(
			'action'         => $action,
			'post_entry'     => $entry,
			'post_thread'    => 7,
			'post_id'        => 11,
			'post_user'      => 1,
			'user_name'      => $author,
			'post_user_anon' => '',
		));

		return $sc->sc_forum_post_textarea();
	}

	/**
	 * @param string $entry  the post as stored, holding {@see self::QUOTED_LINK}
	 * @param string $author the post's author's name
	 * @return void
	 */
	private function assertTheEditorGetsTheQuotedLinkAsWritten($entry, $author)
	{
		@define('TINYMCE_UNIT_TEST', true);
		require_once(e_PLUGIN.'tinymce4/plugins/e107/parser.php');
		$converter = $this->make('e107TinyMceParser');
		$converter->setHtmlClass(e_UC_PUBLIC);
		$editor = new DOMDocument();
		$editor->loadHTML('<body>'.$converter->toHTML($this->richTextBox('quote', $entry, $author)).'</body>');
		$quoted = $editor->getElementsByTagName('a')->item(0);

		self::assertSame('a \' " data-x=1 b="', $quoted->getAttribute('title'), $entry);
		self::assertFalse($quoted->hasAttribute('data-x'), $entry);
	}

	/**
	 * @param string $action edit or quote
	 * @param string $entry  the post as stored, written by the main admin
	 * @param string $author the post's author's name
	 * @return string the text the browser hands the rich-text editor from the box the action fills
	 */
	private function richTextBox($action, $entry, $author = 'admin')
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4'), 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);

		try
		{
			$box = $this->postBox($action, $entry, false, $author);
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}

		self::assertSame(1, preg_match('#<textarea[^>]*>(.*?)</textarea>#s', $box, $match), $box);

		return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	/**
	 * {LATESTPOSTS}, which prints for a theme that sets $LATESTPOSTS_POST as a global, lists the thread that {@see forum_post_handler} hands over with setScVar().
	 */
	public function testTheLatestPostsAreReadFromTheThreadBeingAnswered()
	{
		$asked = array();
		$forum = $this->make('e107forum', array('postGet' => function ($id, $start, $num) use (&$asked)
		{
			$asked = array($id, $start, $num);

			return array();
		}));

		$sc = new plugin_forum_post_shortcodes();
		$sc->setScVar('forum', $forum)->setScVar('threadInfo', array('thread_id' => 7, 'thread_total_replies' => 12));

		$GLOBALS['LATESTPOSTS_POST'] = '{POST}';

		try
		{
			$sc->sc_latestposts();
		}
		finally
		{
			unset($GLOBALS['LATESTPOSTS_POST']);
		}

		self::assertSame(array(7, 2, 10), $asked);
	}
}
