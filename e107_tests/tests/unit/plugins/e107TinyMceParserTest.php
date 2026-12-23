<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e107TinyMceParserTest extends \Test\Unit
	{

		/** @var e107TinyMceParser $tm */
		private $tm;

		protected function _before()
		{
			@define('TINYMCE_UNIT_TEST', true);
			require_once(e_PLUGIN."tinymce4/plugins/e107/parser.php");
			try
			{
				$this->tm = $this->make('e107TinyMceParser');
			}
			catch (Exception $e)
			{
				$this->fail("Couldn't load e107TinyMceParser object");
			}
		}

		protected function _after()
		{
			e107::getBB()->clearClass();
			parent::_after();
		}

		/**
		 * @return array[] a stored text with backslashes
		 */
		public function textsWithBackslashes()
		{
			return array(
				'a path'            => array('<p>C:&#092;dir&#092;new</p>'),
				'a pattern'         => array('<pre>&#092;d+&#092;&#092;</pre>'),
				'an old quote'      => array('<p>It&#092;&#039;s &#092;&quot;a&#092;&quot;</p>'),
				'in a value'        => array('<p title=&quot;C:&#092;dir&#092;&quot;>a</p>'),
				'before a sign'     => array('<p>a&#092;<b>b</b>&#092;&lt;c</p>'),
			);
		}

		/**
		 * @dataProvider textsWithBackslashes
		 */
		public function testBackslashesStayHoweverOftenATextIsOpenedAndSaved($text)
		{
			$this->tm->setHtmlClass(e_UC_PUBLIC);
			$tp = e107::getParser();
			$stored = '[html]'.$text.'[/html]';

			for ($i = 0; $i < 3; $i++)
			{
				$shown = $this->tm->toHTML($tp->htmlAsWritten($stored));
				$this->assertSame(substr_count($stored, '&#092;'), substr_count($shown, '\\'), $shown);
				$this->assertSame($stored, $stored = $tp->toDB($this->tm->toDB($shown)));
			}
		}

		public function testBackslashesStayInATextWithoutHtml()
		{
			$this->tm->setHtmlClass(e_UC_PUBLIC);
			$tp = e107::getParser();

			foreach (array('C:&#092;dir&#092;new', '[code]&#092;d+&#092;&#092; a[/code]', 'It&#092;&#039;s') as $stored)
			{
				$saved = $tp->toDB($this->tm->toDB($this->tm->toHTML($stored)));

				$this->assertSame(substr_count($stored, '&#092;'), substr_count($saved, '&#092;'), $saved);
				$this->assertSame($saved, $tp->toDB($this->tm->toDB($this->tm->toHTML($tp->htmlAsWritten($saved)))));
			}
		}

		public function testAPictureWithABackslashInItsAddressKeepsTheText()
		{
			$this->tm->setHtmlClass(e_UC_PUBLIC);
			$tp = e107::getParser();

			foreach (array('images&#092;logo.png', 'images&#092;1.png', 'pics&#092;promo&#092;.png') as $address)
			{
				$stored = '[html]<p>before</p><p><img src=&quot;http://example.test/'.$address.'&quot; alt=&quot;a&quot;></p><p>after</p>[/html]';
				$saved = $tp->toDB($this->tm->toDB($this->tm->toHTML($tp->htmlAsWritten($stored))));

				$this->assertSame('[html]<p>before</p><p>[img]http://example.test/'.$address.'[/img]</p><p>after</p>[/html]', $saved);
			}
		}

		public function testToHtmlOnPlain()
		{
			// parser's check_class is strict; set the post-HTML class to a
			// value that the test's default USERCLASS_LIST (public) satisfies,
			// so toHTML takes the raw-HTML branch and applies nl2br().
			$this->tm->setHtmlClass(e_UC_PUBLIC);

			$test = 'Plain text paragraph 1

Plain text &quot;paragraph&quot; 2

Plain text paragraph 3
';

			$actual = $this->tm->toHTML($test);
			$expected = 'Plain text paragraph 1<br />
<br />
Plain text "paragraph" 2<br />
<br />
Plain text paragraph 3<br />';

			$this->assertEquals($expected, $actual, "Plain text line-breaks to HTML failed in the TinyMce editor." );
		}



		public function testToHtmlOnBbcode()
		{
			$this->tm->setHtmlClass(e_UC_PUBLIC);

			$test = '[b]Bold text[/b]
			
			paragraph 2
			
			paragraph 3';

			$actual = $this->tm->toHTML($test);

			$expected = "<strong class='bbcode bold bbcode-b'>Bold text</strong><br />
			<br />
			paragraph 2<br />
			<br />
			paragraph 3";

			$this->assertEquals($expected, $actual, "Bbcode to HTML failed in the TinyMce editor." );

		}

		/**
		 * Test parsing of input from user via TinyMce.
		 */
		public function testToDB()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);


			$test_1 = '<ul>
<li>one<a class="bbcode bbcode-link" href="http://www.three.co.uk/"></a></li>
<li>two</li>
<li>three</li>
<li>four</li>
</ul>
<sup>2</sup>
';

			$actual_1 = $this->tm->toDB($test_1);
			$expected_1 = '[html]<ul>
<li>one<a class="bbcode bbcode-link" href="http://www.three.co.uk/"></a></li>
<li>two</li>
<li>three</li>
<li>four</li>
</ul>
<sup>2</sup>[/html]';

		//	echo $actual;

			$this->assertEquals($expected_1, $actual_1);



			$test_2 =
			'<p><img class="img-rounded rounded bbcode bbcode-img bbcode-img-right" src="'.e_HTTP.'media/img/300x0/2017-11/e107_about.png" alt="E107 About" srcset="'.e_HTTP.'media/img/600x0/2017-11/e107_about.png 600w" width="300">Some text</p>
<p><img class="img-rounded rounded bbcode bbcode-img bbcode-img-left" src="'.e_HTTP.'media/img/600x0/2017-11/e107_about.png" alt="E107 About" srcset="'.e_HTTP.'media/img/1200x0/2017-11/e107_about.png 1200w" width="600">Some other text</p>';




			$actual_2 = $this->tm->toDB($test_2);

			$expected_2 = '[html]<p>[img class=bbcode-img-right&width=300]{e_MEDIA_IMAGE}2017-11/e107_about.png[/img]Some text</p>
<p>[img class=bbcode-img-left&width=600]{e_MEDIA_IMAGE}2017-11/e107_about.png[/img]Some other text</p>[/html]';

			$this->assertEquals($expected_2, $actual_2);


			$test_3 = "<p>Nikdy nehovor, že niečo nejde, pretože sa vždy nájde blbec, čo to urobí.</p>";
			$actual_3 = $this->tm->toDB($test_3);
			$expected_3 = "[html]<p>Nikdy nehovor, že niečo nejde, pretože sa vždy nájde blbec, čo to urobí.</p>[/html]";
			$this->assertEquals($expected_3, $actual_3);


			$result3 = $this->tm->toHTML($actual_3);
			$this->assertEquals($test_3, $result3);

		}

		/**
		 * Simulate TinyMce usage by a user without access to post HTML.
		 */
		function testToDBUser()
		{
			$text = "An example,<br />
	<br />
	Thank you for your purchase.<br />
	Your order reference number is: #{ORDER_DATA: order_ref}<br />
	<br />
	<table class='table'>
	<colgroup>	
		<col style='width:50%' />
		<col style='width:50%' />
	</colgroup>
	<tr>
		<th>Merchant</th>
		<th>Customer</th>
	</tr>
	<tr>
		<td>{ORDER_MERCHANT_INFO}</td>
		<td>
			<h4>Billing address</h4>
			{ORDER_DATA: cust_firstname} {ORDER_DATA: cust_lastname}<br />
		</td>
	</tr>
	</table>
	<hr />";

		$this->tm->setHtmlClass(e_UC_NOBODY);
		$result = $this->tm->toDB($text);

		}




		/**
		 * Saving from the editor keeps text that the editor holds encoded as text, rather than decoding it into markup.
		 */
		public function testToDBKeepsEncodedTextAsText()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);

			$result = $this->tm->toDB('<p>Look &lt;details open ontoggle=x&gt;y&lt;/details&gt; a &amp; b &eacute;</p>');

			$this->assertSame('[html]<p>Look &lt;details open ontoggle=x&gt;y&lt;/details&gt; a &amp; b é</p>[/html]', $result);
		}

		/**
		 * Saving from the editor keeps a quote that is part of an attribute value inside that value, through storage, display and the next edit.
		 */
		public function testToDBKeepsAQuoteInsideAnAttributeValue()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$tp = e107::getParser();

			$saved = $this->tm->toDB('<p><cite title="x&quot; data-q=&quot;y\'s">n</cite></p>');
			$stored = $tp->toDB($saved);
			$shown = new DOMDocument();
			$shown->loadHTML('<body>'.$tp->toHTML($stored, true).'</body>');
			$cite = $shown->getElementsByTagName('cite')->item(0);
			$edited = new DOMDocument();
			$edited->loadHTML('<body>'.str_replace(array('[html]', '[/html]'), '', html_entity_decode($tp->toForm($stored), ENT_QUOTES | ENT_HTML5, 'UTF-8')).'</body>');

			$this->assertSame('[html]<p><cite title="x&quot; data-q=&quot;y\'s">n</cite></p>[/html]', $saved);
			$this->assertSame('x" data-q="y\'s', $cite->getAttribute('title'));
			$this->assertFalse($cite->hasAttribute('data-q'));
			$this->assertSame('x" data-q="y\'s', $edited->getElementsByTagName('cite')->item(0)->getAttribute('title'));
		}

		function testtoDBOnScriptTags()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			// test parsing of scripts.

			$string = '<p><script type="text/javascript" src="https://cdn.myscript.net/js/1.js" async></script></p>';
			$result = $this->tm->toDB($string);
			$this->assertSame('[html]'.$string.'[/html]', $result);


			$result = $this->tm->toHTML($string);
			$this->assertSame($string, $result);







		}


		/**
		 * Issue #5792 leg 3: the [newpage] pagination marker emitted by the
		 * TinyMce pagebreak button must survive the HTML->DB conversion intact,
		 * wrapped in [html] tags, and must not be doubled or rewritten to the
		 * old <!-- pagebreak --> / [newpage=] forms.
		 */
		public function testNewpageMarkerSurvivesToDb()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);

			$editorHtml = '<p>Page one ALPHA</p>[newpage]<p>Page two BRAVO</p>';
			$db = $this->tm->toDB($editorHtml);

			$this->assertStringContainsString('[newpage]', $db, 'The [newpage] marker was lost during HTML->DB conversion.');
			$this->assertSame(1, substr_count($db, '[newpage]'), 'The [newpage] marker was duplicated during HTML->DB conversion.');
			$this->assertStringNotContainsString('<!-- pagebreak -->', $db);
			$this->assertStringNotContainsString('[newpage=]', $db);
			$this->assertSame(0, strpos($db, '[html]'), 'WYSIWYG content should be wrapped in [html] before storage.');
			$this->assertStringEndsWith('[/html]', $db);
		}

		/**
		 * Issue #5792 leg 3: reopening stored content in the editor. The DB->HTML
		 * conversion must hand the bare [newpage] marker back so the pagebreak
		 * plugin can rebuild its placeholder; it must not be parsed away as bbcode.
		 */
		public function testNewpageMarkerSurvivesToHtml()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);

			$db = '[html]<p>Page one ALPHA</p>[newpage]<p>Page two BRAVO</p>[/html]';
			$html = $this->tm->toHTML($db);

			$this->assertStringContainsString('[newpage]', $html, 'The [newpage] marker was lost when reopening stored content in the editor.');
			$this->assertSame(1, substr_count($html, '[newpage]'), 'The [newpage] marker was duplicated when reopening stored content.');
			$this->assertStringNotContainsString('[/html]', $html);
		}

		/**
		 * Issue #5792 leg 3: a second save must not drift. Edit -> save -> reopen
		 * -> save again has to be idempotent, so the marker cannot accumulate or
		 * mutate across repeated round-trips through the editor.
		 */
		public function testNewpageRoundTripIsStable()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);

			$editorHtml = '<p>Page one ALPHA</p>[newpage]<p>Page two BRAVO</p>';

			$firstSave  = $this->tm->toDB($editorHtml);
			$reopened   = $this->tm->toHTML($firstSave);
			$secondSave = $this->tm->toDB($reopened);

			$this->assertSame($firstSave, $secondSave, 'Re-saving reopened WYSIWYG content changed the stored value.');
			$this->assertSame(1, substr_count($secondSave, '[newpage]'), 'The [newpage] marker count changed across a second save.');
		}


		public function testTheEditorIsGivenAnXBbcodeAltAsText()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$alt = 'PHUgdGFiaW5kZXg9MCBhdXRvZm9jdXMgb25mb2N1cz1wcmludCgpIGlkPT54PC91Pg==';

			$this->assertSame('<p><x-bbcode alt=&quot;'.$alt.'&quot;>&lt;u tabindex=0 autofocus onfocus=print() id=&gt;x&lt;/u&gt;</x-bbcode></p>',
				$this->tm->toHTML('[html]<p><x-bbcode alt=&quot;'.$alt.'&quot;>x</x-bbcode></p>[/html]'));
		}

		public function testTheEditorStillRendersAnInsertedBbcode()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$html = $this->tm->toHTML('[html]<p>Before <x-bbcode alt=&quot;W2JdYm9sZFsvYl0=&quot;>x</x-bbcode>   after</p>[/html]');

			$this->assertSame(1, preg_match("#^<p>Before <x-bbcode alt=&quot;W2JdYm9sZFsvYl0=&quot;><strong class='bbcode bold bbcode-b[^']*'>bold</strong></x-bbcode>   after</p>$#", $html), $html);
		}

		public function testTheEditorKeepsTwoBbcodesInsertedInOneParagraph()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$html = $this->tm->toHTML('[html]<p>Before <x-bbcode alt=&quot;W2Jdb25lWy9iXQ==&quot;>x</x-bbcode> middle <x-bbcode alt=&quot;W2lddHdvWy9pXQ==&quot;>x</x-bbcode>   after</p>[/html]');

			$this->assertSame(1, preg_match("#^<p>Before <x-bbcode alt=&quot;W2Jdb25lWy9iXQ==&quot;><strong class='bbcode bold bbcode-b[^']*'>one</strong></x-bbcode> middle <x-bbcode alt=&quot;W2lddHdvWy9pXQ==&quot;><em class='bbcode italic bbcode-i[^']*'>two</em></x-bbcode>   after</p>$#", $html), $html);
		}

		public function testTheEditorAddsNoEncodingToAnInsertedLink()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$html = $this->tm->toHTML('[html]<p><x-bbcode alt=&quot;W2xpbms9aHR0cHM6Ly9lMTA3Lm9yZy9uZXdzLnBocD9hPTEmYj0yXWUxMDdbL2xpbmtd&quot;>x</x-bbcode></p>[/html]');

			$this->assertSame(1, preg_match("#^<p><x-bbcode alt=&quot;W2xpbms9aHR0cHM6Ly9lMTA3Lm9yZy9uZXdzLnBocD9hPTEmYj0yXWUxMDdbL2xpbmtd&quot;><a class='bbcode bbcode-link[^']*' href='https://e107\.org/news\.php\?a=1&amp;b=2' [^>]*>e107</a></x-bbcode></p>$#", $html), $html);
		}

		public function testTheEditorEncodesALinkAddressOnce()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$html = $this->tm->toHTML('[html]<p>[link=https://e107.org/news.php?a=1&amp;b=2]e107[/link] [link=https://en.wikipedia.org/wiki/Ender&#039;s_Game]Book[/link]</p>[/html]');

			$this->assertSame(1, preg_match("#^<p><a class='bbcode bbcode-link[^']*' href='https://e107\.org/news\.php\?a=1&amp;b=2' [^>]*>e107</a> <a class='bbcode bbcode-link[^']*' href='https://en\.wikipedia\.org/wiki/Ender&\#039;s_Game' [^>]*>Book</a></p>$#", $html), $html);
		}


		/**
		 * A bbcode written inside an attribute value of stored HTML reaches the editor expanded inside that value, as the page shows it, so the tag gains no attribute.
		 */
		public function testTheEditorKeepsABbcodeInsideAnAttributeValueInThatValue()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$editor = new DOMDocument();
			$editor->loadHTML('<body>'.$this->tm->toHTML('[html]<p><a href="#" title="[url=http://a.test/]x[/url] y">t</a></p>[/html]').'</body>');
			$names = array();

			foreach($editor->getElementsByTagName('a')->item(0)->attributes as $attribute)
			{
				$names[] = $attribute->nodeName;
			}

			$this->assertSame(array('href', 'title'), $names);
		}

		/**
		 * HTML the editor inserts, such as a paste, keeps its entities, so a quote inside an attribute value stays in it, and its bbcodes are still expanded.
		 */
		public function testTheEditorKeepsTheEntitiesOfHtmlItInsertsAndExpandsItsBbcodes()
		{
			$this->tm->setHtmlClass(e_UC_ADMIN);
			$editor = new DOMDocument();
			$editor->loadHTML('<body>'.$this->tm->toHTML('<p><a href="#" title="a &quot; data-x=&quot;1">c</a> [b]bold[/b]</p>', true).'</body>');
			$link = $editor->getElementsByTagName('a')->item(0);

			$this->assertSame('a " data-x="1', $link->getAttribute('title'));
			$this->assertFalse($link->hasAttribute('data-x'));
			$this->assertSame('bold', $editor->getElementsByTagName('strong')->item(0)->textContent);
		}

		/**
		 * @return array[] what the editor hands over; the names of what is left out; the text it is answered with
		 */
		public function textsTheEditorHandsOver()
		{
			$plain = '<h2>Title</h2><p class="lead" style="color: red;">one <a href="/page?a=1&amp;b=2" title="t">two</a> &amp; <br>three</p><!-- note -->';
			$embeds = '<iframe src="https://example.com/map" width="600" height="450"></iframe><form action="https://example.com/pay" method="post"><input type="hidden" name="a" value="b"><button>Pay</button></form><video width="300" height="150" controls="controls"><source src="/a.mp4" type="video/mp4"></video>';
			$code = "<p>[code]if (\$a[1] &lt; \"b\")<br />{\xC2\xA0c('n', &amp;d); }[/code] \$5 &amp;quot;</p>";
			$email = "<a rel='external' href='/contact' onmouseover='window.status=\"mai\"+\"lto:\"+\"a\"+\"@\"+\"example.com\"; return true;' onmouseout='window.status=\"\";return true;'>a</a>";

			return array(
				'text'                  => array($plain, '', $plain),
				'forms and frames'      => array($embeds, '', $embeds),
				'an event attribute'    => array('<p onclick="a()" class="c">text</p>', 'onclick', '<p class="c">text</p>'),
				'a data attribute'      => array('<a href="#x" data-toggle="tab">text</a>', 'data-toggle', '<a href="#x">text</a>'),
				'a script element'      => array('<p>text</p><script>a();</script>', 'script', '<p>text</p>'),
				'all of them'           => array('<div onclick="a()"><b onclick="a()" data-a="1">text</b><script>b(1 < 2);</script></div>', 'onclick data-a script', '<div><b>text</b></div>'),
				'an email address'      => array($email, '', '<a rel="external" href="/contact">a</a>'),
				'more than a status'    => array('<a href="/a" onmouseover="window.status=a(); return true;">a</a>', 'onmouseover', '<a href="/a">a</a>'),
				'a code in a status'    => array("<a href=\"/a\" onmouseover='window.status=\"mai\"+\"lto:\"+\"[b]\"+\"@\"+\"a\"; return true;'>a</a>", 'onmouseover', '<a href="/a">a</a>'),
				'a shortcode in one'    => array("<a href=\"/a\" onmouseover='window.status=\"mai\"+\"lto:\"+\"{ICONPICKER__E_PARSER_CLEAN_HTML_EQUALS__id__E_PARSER_CLEAN_HTML_EQUALS__%2Ba%28%29%2F%2F}\"+\"@\"+\"a\"; return true;'>a</a>", '', '<a href="/a">a</a>'),
				'code samples'          => array('<pre>{A} $b &lt; c</pre>', '', '<pre>{A} $b &lt; c</pre>'),
				'a code block'          => array($code, '', $code),
				'the editor\'s objects' => array('<img src="/a.gif" data-mce-object="video" data-mce-fragment="1">', 'data-mce-object', '<img src="/a.gif" data-mce-fragment="1">'),
			);
		}

		/**
		 * @dataProvider textsTheEditorHandsOver
		 * @param string $content
		 * @param string $leftOut
		 * @param string $text
		 */
		public function testTheEditorIsAnsweredWithATextWithoutScript($content, $leftOut, $text)
		{
			$this->assertSame('e107-word='.$leftOut."\n".'[html]'.$text.'[/html]', $this->answerTo($content, e_UC_PUBLIC));
		}

		/**
		 * @dataProvider textsTheEditorHandsOver
		 * @param string $content
		 */
		public function testAnAuthorWhoMayNotPostScriptIsAnsweredWithTheTextAsItIs($content)
		{
			$this->assertSame("e107-word=\n".'[html]'.$content.'[/html]', $this->answerTo($content, e_UC_NOBODY));
		}

		/**
		 * The server gives back what it read, so a comment that only it reads as one isn't handed back.
		 */
		public function testTheEditorIsAnsweredWithTheTextAsTheServerReadsIt()
		{
			foreach(array('<!--&#45;&#62;%s -->', '<!--&#62;%s -->', '<!-- &#45;-!>%s -->') as $comment)
			{
				$answer = $this->answerTo('<p>one</p>'.sprintf($comment, '<script>a();</script><b onclick="a()">b</b>').'<p>two</p>', e_UC_PUBLIC);

				$this->assertStringContainsString('<p>one</p>', $answer);
				$this->assertStringContainsString('<p>two</p>', $answer);
				$this->assertStringNotContainsString('<script', $answer);
				$this->assertSame(0, preg_match('/<b[^>]*onclick/', $answer), $answer);
			}
		}

		/**
		 * A text that was handed over is handed over the same again.
		 */
		public function testATextHandedOverTwiceStaysTheSame()
		{
			foreach($this->textsTheEditorHandsOver() as $name => $given)
			{
				$text = '[html]'.$given[2].'[/html]';

				$this->assertSame("e107-word=\n".$text, $this->answerTo($given[2], e_UC_PUBLIC), $name);
			}
		}

		public function testAnEditorThatGivesNoWordIsAnsweredWithTheTextAlone()
		{
			$this->assertSame('[html]<p>text</p>[/html]', $this->answerTo('<p>text</p>', e_UC_PUBLIC, null));
			$this->assertSame('[html]<p>text</p>[/html]', $this->answerTo('<p>text</p>', e_UC_PUBLIC, "x\n<b>"));
		}

		public function testATextWithNothingInItIsAnAnswerToo()
		{
			$this->assertSame("e107-word=\n", $this->answerTo('<p>&nbsp;</p>', e_UC_PUBLIC));
		}

		/**
		 * The editor is told what it can't keep of a text it opens or that is put into it.
		 */
		public function testTheEditorIsToldWhatItCannotKeep()
		{
			$text = '<p onclick="a()">one</p><script>a();</script>';

			foreach(array('[html]'.$text.'[/html]' => array(), $text => array('html' => 1)) as $content => $more)
			{
				$this->assertSame("e107-word=onclick script\n".$text, $this->answerTo($content, e_UC_PUBLIC, 'e107-word', array('mode' => 'tohtml') + $more));
				$this->assertSame("e107-word=\n".$text, $this->answerTo($content, e_UC_NOBODY, 'e107-word', array('mode' => 'tohtml') + $more));
			}

			$this->assertSame("e107-word=\n<p>one</p>", $this->answerTo('[html]<p>one</p>[/html]', e_UC_PUBLIC, 'e107-word', array('mode' => 'tohtml')));
		}

		/**
		 * @param string      $content
		 * @param int         $mayPostScript user class
		 * @param string|null $word
		 * @param array       $more
		 * @return string what the editor is sent back
		 */
		private function answerTo($content, $mayPostScript, $word = 'e107-word', $more = array())
		{
			return $this->withPostClasses(e_UC_PUBLIC, $mayPostScript, function () use ($content, $word, $more)
			{
				$post = $_POST;
				$_POST = $more + array('content' => $content, 'mode' => 'tobbcode') + ($word === null ? array() : array('word' => $word));
				ob_start();

				try
				{
					new e107TinyMceParser();

					return ob_get_contents();
				}
				finally
				{
					ob_end_clean();
					$_POST = $post;
				}
			});
		}

		public function testParsingofTable()
		{
				// -----------

			$string = "Hello {ORDER_DATA: cust_firstname} {ORDER_DATA: cust_lastname},<br />
	<br />
	Thank you for your purchase.<br />
	Your order reference number is: #{ORDER_DATA: order_ref}<br />
	<br />
	<table class='table'>
	<colgroup>	
		<col style='width:50%' />
		<col style='width:50%' />
	</colgroup>
	<tr>
		<th>Merchant</th>
		<th>Customer</th>
	</tr>
	<tr>
		<td>{ORDER_MERCHANT_INFO}</td>
		<td>
			<h4>Billing address</h4>
			{ORDER_DATA: cust_firstname} {ORDER_DATA: cust_lastname}<br />
			{ORDER_DATA: cust_company}<br />
			{ORDER_DATA: cust_address}<br />
			{ORDER_DATA: cust_city} {ORDER_DATA: cust_state} {ORDER_DATA: cust_zip}<br />
			{ORDER_DATA: cust_country}
			<br />
			<h4>Shipping address</h4>
			{ORDER_DATA: ship_firstname} {ORDER_DATA: ship_lastname}<br />
			{ORDER_DATA: ship_company}<br />
			{ORDER_DATA: ship_address}<br />
			{ORDER_DATA: ship_city} {ORDER_DATA: ship_state} {ORDER_DATA: ship_zip}<br />
			{ORDER_DATA: ship_country}
		</td>
	</tr>
	</table>";

	$this->tm->setHtmlClass(254);
	$result = $this->tm->toDB($string);
	$this->assertSame('[html]'.$string.'[/html]', $result);

	$result = $this->tm->toHTML($string);
	$this->assertSame($string, $result);






		}







	}
