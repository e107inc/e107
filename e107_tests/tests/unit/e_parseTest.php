<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2018 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Reflection\ReflectionMethod;

class e_parseTest extends \Test\Unit
{
	use \Test\PictureReferrerPolicy;
	use \Test\HtmlAttributes;

	/** @var e_parse */
	private $tp;

	protected function _before()
	{
		try
		{
			$this->tp = $this->make('e_parse');
		}
		catch (Exception $e)
		{
			self::assertTrue(false, "Couldn't load e_parser object");
		}

		$this->tp->__construct();
	}

	public function testInit()
	{
		$this->tp->init();
	}

	public function testInitPutsBackTheDefaultAttributesOfEveryTag()
	{
		$this->tp->setAllowedAttributes(array('default' => array()));
		$this->tp->init();

		self::assertSame((new e_parse())->getAllowedAttributes(), $this->tp->getAllowedAttributes());
	}

	public function testToRoute()
	{

		$posted = array(
			'myfield'  => array(
				'computer' => array(
					'apple' => array('imac' => '1')
				),
				'os'       => array(
					'microsoft' => array('windows' => 'xp')
				)
			),
			'myfield2' => array(
				'house' => array('car' => 'red')
			),
			'myfield3' => 'string',

		);

		$expected = array(
			'myfield/computer/apple/imac'  => 'myfield',
			'myfield/os/microsoft/windows' => 'myfield',
			'myfield2/house/car'           => 'myfield2',
			'myfield3'                     => 'myfield3',
		);

		$result = $this->tp->toRoute($posted);
		self::assertSame($expected, $result);

	}

	public function testSetGetImageAltCacheFile()
    {
        $path = '{e_THEME}basic/screenshot.png';
        $value = 'Test Alt Text';

        // Call setImageAltCacheFile to generate the cache file
        $this->tp->setImageAltCacheFile($path, $value);


        $retrievedValue = $this->tp->getImageAltCacheFile($path);
        self::assertSame($value, $retrievedValue, "Retrieved value does not match the expected value");

    }

	public function testStripBlockTags()
	{
		$tests = array(
			0 => array(
				'text'     => '<p>Paragraph 1</p><p><b>Paragraph 2<br >Line 3</b></p>',
				'expected' => "Paragraph 1<b>Paragraph 2<br >Line 3</b>",
			),


		);

		foreach ($tests as $var)
		{
			$result = $this->tp->stripBlockTags($var['text']);

			if (empty($var['expected']))
			{
				echo $result . "\n\n";
				continue;
			}

			self::assertEquals($var['expected'], $result);
		}


	}


	public function testToHTML()
	{
		$src = <<<TMP
[center]centered text[/center]

[color=#00ff00][size=22]Colored text[/size][/color]

[link=http://e107.org]Linked Text[/link]

[size=22]Sized Text[/size]

TMP;

		$expected = "<div class='bbcode-center' style='text-align:center'>centered text</div><br /><span class='bbcode-color' style='color:#00ff00;'><span class='bbcode-size' style='font-size:22px'>Colored text</span></span><br /><br /><a class='bbcode bbcode-link' href='http://e107.org' rel='external' >Linked Text</a><br /><br /><span class='bbcode-size' style='font-size:22px'>Sized Text</span><br />";

		$actual = $this->tp->toHTML($src, true);

		self::assertEquals($expected, $actual, "BBcode parsing failed");


		$src = "[center][img]{e_IMAGE}generic/blank_avatar.jpg[/img][/center]";

		$actual = $this->tp->toHTML($src, true);

		$expected = "<div class='bbcode-center' style='text-align:center'><img src='" . e_HTTP . "e107_images/generic/blank_avatar.jpg' alt='Blank Avatar' title='Blank Avatar' class='img-rounded rounded bbcode bbcode-img'  /></div>";

		self::assertEquals($expected, $actual, "BBcode parsing failed on [img]");


		$src = <<<SRC
[center]<script type=&quot;text/javascript&quot;><!--
google_ad_client = &quot;12345678&quot;;
/* vertical */
google_ad_slot = &quot;12345&quot;;
google_ad_width = 160;
google_ad_height = 600;
//-->
</script>
<script type=&quot;text/javascript&quot;
src=&quot;http://pagead2.googlesyndication.com/pagead/show_ads.js&quot;>
</script>[/center]
SRC;

		$expected = <<<EXPECTED
<div style='text-align:center'><script type="text/javascript"><!--
google_ad_client = "12345678";
/* vertical */
google_ad_slot = "12345";
google_ad_width = 160;
google_ad_height = 600;
//-->
</script>
<script type="text/javascript"
src="http://pagead2.googlesyndication.com/pagead/show_ads.js">
</script></div>
EXPECTED;

		$actual = $this->tp->toHTML($src, true);
		self::assertEquals($expected, $actual);

		/*
		$src = "[html]
		<pre>&#036;sql = e107::getDb();
		&#036;sql-&gt;select(&#039;tablename&#039;, &#039;field1, field2&#039;, &#039;field_id = 1&#039;);
		while(&#036;row = &#036;sql-&gt;fetch())
		&#123;
			echo &#036;row[&#039;field1&#039;];
		&#125;</pre>
		[/html]";

			$actual = $this->tp->toHTML($src,true);
			$expected = '';

				self::assertEquals($expected, $actual, "BBcode parsing failed on <pre>");*/


	}

	/**
	 * The text inside an iframe, which a browser never shows, cannot become markup, a script block or a bbcode.
	 */
	public function testIframeTextStaysText()
	{
		$storedAsWritten = array(
			'<iframe><script ></iframe><p>&lt;b id=&quot;inside&quot; onclick=&quot;x()&quot;&gt; after</p>',
			'<iframe><script ></iframe><p>&lt;b id=&quot;inside&quot; onclick=&quot;x()&quot;&gt; after</p><iframe></script></iframe>',
			'<iframe></iframex><script ></iframe><p>&lt;b id=&quot;inside&quot;&gt; after</p>',
			'<iframe>[html]<b id="inside">x</b>[/html]</iframe><p>after</p>',
		);

		foreach($storedAsWritten as $stored)
		{
			$html = $this->tp->toHTML($stored, true, 'BODY');

			$this->assertStringNotContainsString('<b id=', $html, $stored);
			$this->assertStringContainsString('after', $html, $stored);
		}

		$embed = '<iframe src="https://www.example.com/" width="560" height="315"></iframe>';
		$this->assertSame($embed, $this->tp->toHTML($embed, true, 'BODY'));
	}

	/**
	 * An HTML comment in stored text stays one comment, whatever its text holds.
	 */
	public function testAnHtmlCommentStaysOneComment()
	{
		$bodies = array(
			'<p>Before<!-- --&gt;<b id="inside">x</b> --> after</p>',
			'<p>Before<!-- --!&gt;<b id="inside">x</b> --> after</p>',
			'<p>Before<!-- [html]<b id="inside">x</b>[/html] --> after</p>',
			'<p>Before<!-- [block][/block]<b id="inside">x</b> --> after</p>',
			'<noscript><!-- </noscript><b id="inside">x</b> --></noscript><p>after</p>',
			'<iframe><!-- </iframe><b id="inside">x</b> --></iframe><p>after</p>',
			'<p>Before<!--><b id="inside">x</b>--> after</p>',
			'<p>Before<!---><b id="inside">x</b>--> after</p>',
		);

		foreach($bodies as $body)
		{
			foreach(array($this->tp->toDB($body), $body) as $stored)
			{
				$html = $this->tp->toHTML($stored, true, 'BODY');

				$this->assertStringNotContainsString('<b id=', $html, $stored);
				$this->assertStringContainsString('after', $html, $stored);
			}
		}

		$storedAsWritten = array(
			'<p>Before<!-- --!><b id="inside">x</b> --> after</p>',
			'<iframe><style ></iframe><p>Before<!-- [html]<b id="inside">x</b>[/html] --> after</p>',
			'<iframe></iframex><style ></iframe><p>Before<!-- [html]<b id="inside">x</b>[/html] --> after</p>',
			"<iframe></iframe\x0b><style ></iframe><p>Before<!-- [html]<b id=\"inside\">x</b>[/html] --> after</p>",
		);

		foreach($storedAsWritten as $stored)
		{
			$html = $this->tp->toHTML($stored, true, 'BODY');

			$this->assertStringNotContainsString('<b id=', $html, $stored);
			$this->assertStringNotContainsString('--!>', $html, $stored);
			$this->assertStringContainsString('after', $html, $stored);
		}

		$long = $this->tp->toHTML('<p>Before</p><!-- '.str_repeat('a', 1100000).' --><p>After</p>', true, 'BODY');
		$this->assertStringContainsString('<p>After</p>', $long);
	}

	/**
	 * Behaviour that must hold before and after the script/style split rewrite:
	 * well-formed <script>/<style> blocks are handled exactly as they always were.
	 */
	/**
	 * Markup written inside a processing instruction meets the cleaner like any other markup.
	 */
	public function testAProcessingInstructionCarriesNothingPastTheCleaner()
	{
		foreach(array('<?x', "<\r?x") as $start)
		{
			$html = $this->tp->toHTML($this->tp->toDB('<p>Before'.$start.' <a id="inside" href="javascript:x()">L</a>?> after</p>'), true, 'BODY');

			$this->assertStringNotContainsString('javascript:', $html, $start);
			$this->assertStringContainsString('after', $html, $start);
		}
	}

	public function testToHTMLPreservesScriptStyleHandling()
	{
		$tests = array(
			// A <script> with attributes is stripped when scripts are disabled.
			'attr script, scripts disabled'      => array(
				'input'     => 'before<script src="x.js">bad()</script>after',
				'modifiers' => 'scripts_off',
				'expected'  => 'beforeafter',
			),
			// ...and passed through when scripts are allowed.
			'attr script, scripts allowed'       => array(
				'input'     => 'before<script src="x.js">bad()</script>after',
				'modifiers' => '',
				'expected'  => 'before<script src="x.js">bad()</script>after',
			),
			// Entities inside an allowed script are decoded, as before.
			'entity script, scripts allowed'     => array(
				'input'     => 'before<script src=&quot;x.js&quot;>bad()</script>after',
				'modifiers' => '',
				'expected'  => 'before<script src="x.js">bad()</script>after',
			),
			// A bare <script> is left untouched when scripts are allowed: the fix
			// only changes the scripts-disabled path.
			'bare script, scripts allowed'       => array(
				'input'     => 'before<script>bad()</script>after',
				'modifiers' => '',
				'expected'  => 'before<script>bad()</script>after',
			),
			// Style blocks pass through unaltered.
			'style block'                        => array(
				'input'     => 'before<style type="text/css">.x{color:red}</style>after',
				'modifiers' => 'scripts_off',
				'expected'  => 'before<style type="text/css">.x{color:red}</style>after',
			),
			// Ordinary HTML is not disturbed.
			'plain html'                         => array(
				'input'     => 'before<div class="z">hi</div>after',
				'modifiers' => 'scripts_off',
				'expected'  => 'before<div class="z">hi</div>after',
			),
		);

		foreach ($tests as $name => $var)
		{
			$result = $this->tp->toHTML($var['input'], false, $var['modifiers']);
			self::assertSame($var['expected'], $result, "toHTML script/style: $name");
		}
	}

	/**
	 * Attribute-less and uppercase <script> tags must also be stripped when
	 * scripts are disabled (e.g. USER_TITLE/USER_BODY). The previous regex split
	 * (`<script[^>]+>`, with a case-sensitive downstream check) let a bare
	 * `<script>` or any `<SCRIPT>` leak through the normal-text path.
	 */
	public function testToHTMLStripsAttributelessAndUppercaseScriptsWhenDisabled()
	{
		$tests = array(
			'bare script'          => 'before<script>bad()</script>after',
			'uppercase bare script'=> 'before<SCRIPT>bad()</SCRIPT>after',
			'uppercase attr script'=> 'before<SCRIPT SRC="x.js">bad()</SCRIPT>after',
		);

		foreach ($tests as $name => $input)
		{
			$result = $this->tp->toHTML($input, false, 'scripts_off');
			self::assertSame('beforeafter', $result, "toHTML must strip $name when scripts are disabled");
		}
	}

	/**
	 * A comment, an iframe or a script begins only where a browser reads one, not in an attribute value.
	 */
	public function testToHTMLReadsNoCommentInsideATag()
	{
		$tests = array(
			'opened in a stored value'                 => array(
				'<p title=&quot;&{<!--}&quot;>a</p><!----><img title=&quot; onclick=bad() &quot;>',
				'<p title="&amp;{&lt;!--}">a</p><!----><img title=" onclick&#61;bad() ">',
				'<p title="&{<!--}">a</p><!----><img title=" onclick=bad() ">',
			),
			'opened in noscript text'                  => array(
				'<noscript><b title=&quot;&{<!--}&quot;>a</b></noscript><p>x</p><!----><b title=&quot; onclick=bad() &quot;>y</b>',
				'<noscript><b title="&amp;{&lt;!--}">a</b></noscript><p>x</p><!----><b title=" onclick&#61;bad() ">y</b>',
				'<noscript><b title="&{<!--}">a</b></noscript><p>x</p><!----><b title=" onclick=bad() ">y</b>',
			),
			'a style named in noscript text'           => array(
				'<noscript><b title=&quot;&{<style >}&quot;>a</b></noscript><!-- --&gt;<i lang=x>i</i> -->',
				'<noscript><b title="&amp;{&lt;style &#62;}">a</b></noscript><!-- --&amp;#62;&lt;i lang=x&#62;i&lt;/i&#62; -->',
				'<noscript><b title="&{&lt;style >}">a</b></noscript><!-- --&amp;gt;&lt;i lang=x&#62;i&lt;/i&#62; -->',
			),
			'noscript text with an end tag in a value' => array(
				'<noscript><b title=&quot;&{</noscript>}&quot; lang=&quot;&{<!--}&quot;>a</b></noscript><!----><b title=&quot; onclick=bad() &quot;>b</b>',
				'<noscript><b title="&amp;{&lt;/noscript&#62;}" lang="&amp;{&lt;!--}">a</b></noscript><!----><b title=" onclick&#61;bad() ">b</b>',
				'<noscript><b title="&{</noscript>}" lang="&{<!--}">a</b></noscript><!----><b title=" onclick=bad() ">b</b>',
			),
			'an iframe with a comment in its title'    => array(
				'<iframe src=&quot;/x&quot; title=&quot;<!---->&quot;>[b]a[/b]</iframe><img title=&quot; onclick=bad() &quot;>',
				'<iframe src="/x" title="&lt;!----&#62;">&amp;#91;b]a&amp;#91;/b]</iframe><img title=" onclick&#61;bad() ">',
			),
			'after an iframe with no text'             => array(
				'<iframe src=&quot;/x&quot;></iframe><p>a</p><b title=&quot;&{</iframe><img src=x onclick=bad()>}&quot;>b</b>',
				'<iframe src="/x"></iframe><p>a</p><b title="&amp;{&lt;/iframe&#62;&lt;img src&#61;x onclick&#61;bad()&#62;}">b</b>',
				'<iframe src="/x"></iframe><p>a</p><b title="&{</iframe><img src=x onclick=bad()>}">b</b>',
			),
			'an iframe with its end tag in a comment'  => array(
				'<iframe src=&quot;/x&quot;><!-- </iframe> --><b title=&quot;&{</iframe><img src=x onclick=bad()>}&quot;>b</b></iframe><p>a</p>',
				'<iframe src="/x"><!-- &lt;/iframe&#62; -->&lt;b title=&quot;&amp;&#123;&lt;/iframe&#62;&lt;img src=x onclick=bad()&#62;}&quot;&#62;b&lt;/b&#62;&lt;/iframe&#62;&lt;p&#62;a&lt;/p&#62;</iframe></noscript>',
			),
			'an iframe after a tag never closed'       => array(
				'<iframe><b title=&#039;&{&#039; a=&quot;}&#039;>x</b></iframe><iframe><!-- </iframe><img src=x onclick=bad()> --></iframe>',
				'<iframe>&lt;b title=&#039;&amp;&#123;&#039; a=&quot;}&#039;&#62;x&lt;/b&#62;&lt;/iframe&#62;&lt;iframe&#62;<!-- &lt;/iframe&#62;&lt;img src=x onclick=bad()&#62; -->&lt;/iframe&#62;</iframe></noscript>',
			),
			'an iframe and a comment never closed'     => array(
				'<p>a</p><iframe src=&quot;/x&quot;><!-- b',
				'<p>a</p><iframe src="/x"><!-- b--></iframe></noscript>',
			),
			'an iframe and a tag never closed'         => array(
				'<p>a</p><iframe src=&quot;/x&quot;><b title=&quot;x',
				'<p>a</p><iframe src="/x">&lt;b title=&quot;x</iframe></noscript>',
			),
			'a comment after a tag'                    => array(
				'<b title=&quot;x&quot;>b</b><!-- --&gt;<img src=x onclick=bad()> -->',
				'<b title="x">b</b><!-- --&amp;gt;&lt;img src=x onclick=bad()&#62; -->',
			),
		);

		foreach ($tests as $name => $test)
		{
			self::assertSame($test[1], $this->tp->toHTML($test[0], false, 'USER_BODY'), $name);

			if (isset($test[2]))
			{
				self::assertSame($this->elementsRead($test[2]), $this->elementsRead($test[1]), $name . ': the same to a reader in either spelling');
			}
		}
	}

	/**
	 * A stored text shows its own elements and attributes only, wherever a comment in one of its tags is taken to end.
	 */
	public function testToHTMLShowsATagHoldingACommentAsItIsSavedNow()
	{
		$tests = array(
			'an address'                    => array('<p><a href=&quot;#<!--&quot;><img src=&quot;a&quot; onload=bad()>-->&quot;>y</a></p>', array('p', 'a href', 'img src')),
			'an address, one tag'           => array('<p><a href=&quot;#<!--&quot;/onload=bad()/x=&quot;-->&quot;>y</a></p>', array('p', 'a href')),
			'an address, never closed'      => array('<p><a href=&quot;#<!--&quot;><img src=&quot;a&quot; onload=bad()>&quot;>y</a></p>', array('p', 'a href', 'img src')),
			'after the comment'             => array('<p><a href=&quot;#<!--&quot;>-->&{<i onload=bad()>}&quot;>y</a></p>', array('p', 'a href', 'i')),
			'an end tag of a template'      => array('<a href=&quot;<!--</template>&quot; onload=bad() x=&quot;-->&quot;>y</a>', array('a href'), array()),
			'a title in a noscript'         => array('<noscript><a title=&quot;<!--</noscript><svg/onload=bad()>-->&quot;>y</a></noscript><p>z</p>', array('noscript', 'p')),
			'a language in a noscript'      => array('<noscript><a xml:lang=&quot;<!--</noscript><svg/onload=bad()>-->&quot;>y</a></noscript><p>z</p>', array('noscript', 'p')),
			'a namespace in a noscript'     => array('<noscript><a xmlns=&quot;<!--</noscript><svg/onload=bad()>-->&quot;>y</a></noscript><p>z</p>', array('noscript', 'p')),
			'a frame address in a noscript' => array('<noscript><iframe src=&quot;</noscript><i/onload=bad()>&quot;>y</iframe></noscript><p>z</p>', array('noscript', 'p')),
			'a line break in a noscript'    => array("<noscript><iframe title=&quot;&{<\x02/noscript><i/onload=bad()>}&quot;>y</iframe></noscript><p>z</p>", array('noscript', 'p')),
			'a brace after an ampersand'    => array('<p><b title=&#039;&quot;&{&#039; onload=bad() x=}&#039;>y</b></p>', array('p', 'b title')),
			'the same, a namespace'         => array('<p><b xmlns=&#039;&quot;&{&#039; onload=bad() x=}&#039;>y</b></p>', array('p', 'b')),
			'the same, brace as a number'   => array('<p><b title=&#039;&quot;&&#123;&#039; onload=bad() x=}&#039;>y</b></p>', array('p', 'b title')),
			'the same, end as a number'     => array('<p><b title=&#039;&quot;&{&#039; onload=bad() x=&#125;&#039;>y</b></p>', array('p', 'b title')),
			'the same, both as numbers'     => array('<p><b title=&#039;&quot;&&#123;&#039;><i onload=bad()>&#125;&#039;>y</b></p>', array('p', 'b title', 'i')),
			'the same, no brace after it'   => array('<p><b title=&#039;&quot;&{&#039; onload=bad()>y</b></p>', array('p', 'b title')),
			'the same, cut off'             => array('<p><b title=&#039;&quot;&{&#039;><i onload=bad()>y', array('p', 'b title', 'i')),
			'the same, a brace before'      => array('<p><b title=&#039;&quot;&{}&#039; onload=bad() x=}&#039;>y</b></p>', array('p', 'b title')),
			'the same, two of them'         => array('<p><b title=&#039;&quot;&{x}&{x}&#039;><i onload=bad()>}&#039;>y</b></p>', array('p', 'b title', 'i')),
			'a constant in a noscript'      => array('<noscript><a title=&quot;&{</no{e_BASE}script><i/onload=bad()>}&quot;>y</a></noscript><p>z</p>', array('noscript', 'p')),
		);

		foreach ($tests as $name => $test)
		{
			foreach (array('', 'BODY', 'USER_BODY', 'TITLE', 'E_BODY') as $modifiers)
			{
				foreach (array(true, false) as $parseBB)
				{
					$html = $this->tp->toHTML($test[0], $parseBB, $modifiers);
					$read = array_keys($this->elementsRead(preg_replace('#<noscript>.*?</noscript#is', '<noscript></noscript', $html)));
					$expected = ($modifiers === 'TITLE') ? array_values(array_diff(isset($test[2]) ? $test[2] : $test[1], array('noscript'))) : $test[1];
					self::assertSame($expected, $read, $name . ', ' . $modifiers . ': ' . $html);
				}
			}
		}
	}

	/**
	 * What a text holds besides such a tag is shown as it always is.
	 */
	public function testToHTMLKeepsTheRestOfATextHoldingACommentInATag()
	{
		$tag = '<b title=&quot;<!-- it&#039;s &amp;quot;x&amp;quot; -->&quot;>t</b>';
		$rest = array(
			'a bbcode'          => '<p>[b]b[/b] [link=/x]y[/link]</p>',
			'a shortcode'       => '<p>{SITENAME} <a href=&quot;{e_BASE}x.php?a=1&amp;b=2&quot;>y</a></p>',
			'a code block'      => '[code]&lt;b title=&quot;x&quot;&gt;{SITENAME}[/code]',
			'preformatted text' => '<pre class=&quot;c&quot;>&#123;SITENAME&#125; &lt;b</pre>',
			'signs'             => '<p>&#036;5 &amp;lt; 6, it&#039;s a &#092;n &nbsp;&quot;q&quot;</p>',
			'a comment'         => '<!-- <i>x</i> --><p>c</p>',
			'an html block'     => '[html]<p title=&quot;x&quot;>[i]c[/i] {SITENAME}</p>[/html]',
			'written brackets'  => '<p title=&quot;&#123;SITENAME&#125; &#x7b;SITENAME&#x7D; &#91;b&#93;&quot;>&#123;SITENAME&#125; &#x7b;SITENAME&#x7D; &#0123;e_BASE&#0125; &lbrace;SITENAME&rbrace;</p>',
			'written bbcodes'   => '<p>&#91;b&#93;x&#91;/b&#93; &#x5B;b&#x5d;x&#x5B;/b&#x5d; &#91;html] &amp;#123;SITENAME&amp;#125; &amp;amp;#91;b]</p>',
			'a body'            => '<div><!-- <body class=&quot;x&quot;> --><p>c</p></div>',
			'written in code'   => '<code>&#123;SITENAME&#125; &#91;b]</code><pre>&#x7b;SITENAME&#x7d;</pre>',
		);

		foreach ($rest as $name => $text)
		{
			$expected = $this->tp->toHTML($text, true, 'BODY');
			self::assertNotEmpty($expected, $name);
			self::assertSame('<b title="&lt;!-- it\'s &#x22;x&#x22; --&#62;">t</b>' . $expected, $this->tp->toHTML($tag . $text, true, 'BODY'), $name);
		}
	}

	public function testToHTMLKeepsATextWithABraceAfterAnAmpersand()
	{
		$tests = array(
			'<p title="a &{x} b">t</p><input name=&quot;y&quot;>' => '<p title="a &amp;&#123;x} b">t</p><input name="y">',
			'<p>if (a &{b}) &quot;c&quot; }</p><input name=&quot;y&quot;>' => '<p>if (a &{b}) "c" }</p><input name="y">',
		);

		foreach ($tests as $text => $expected)
		{
			self::assertSame($expected, $this->tp->toHTML($text, true, 'BODY'));
			self::assertFalse($this->tp->isInDoubt($text));
		}
	}

	public function testIsInDoubtTellsWhetherATextIsShownAsItWouldBeSavedNow()
	{
		$rows = array(
			'<p title=&quot;a &{x} b&quot;>t</p>',
			'<p title=&quot;a &&#123;x&#125; b&quot;>t</p>',
			'<p title=&#039;a &quot;&{ b&#039;>t',
			'<p title=&quot;<!-- <b>x</b> -->&quot;>t</p>',
			'<iframe src=&quot;/x&quot;><!-- x</iframe><p>t</p>',
			'<iframe src=&quot;/x>y&quot;></iframe><p>t</p>',
			'<iframe title=&quot;<!-- x&quot;></iframe><p>t</p>',
			'<iframe title=&quot;x&quot;&gt;<!--> y</iframe><p>t</p>',
			'<a href=&quot;/x?<iframe>&quot;>y</a><p>t</p>',
			'<a href=&quot;/x?<IFRAME/&quot;>y</a><p>t</p>',
			'<a title=&quot;<iframe></iframes>&quot;>y</a><p>t</p>',
			'<b data-<iframe>y</b><p title=&quot;x&quot;>t</p>',
			'<a title=&quot;<iframe>[b]</iframe>&quot;>y</a><p>t</p>',
			'<a href=&quot;/x?<style>&quot;>y</a><p title=&quot;</style>&quot;>t</p>',
			'<a href=&quot;/x?<script>&quot;>y</a><p title=&quot;</script>&quot;>t</p>',
		);

		foreach ($rows as $row)
		{
			self::assertTrue($this->tp->isInDoubt($row), $row);
			self::assertFalse($this->tp->isInDoubt($this->tp->inOneReading($row)), $row);
		}

		foreach (array('', null, 'a &{x} &quot;b&quot;', '<p title=&quot;a &amp;{x} b&quot;>t</p>', '<!-- <b>x</b> --><p>t</p>', '<iframe src=&quot;/x&quot;><b>x</b></iframe>', '<iframe src=&quot;/x&quot;><!-- x --></iframe>', '<iframe title=&quot;x &gt; y&quot;><!-- z --></iframe>', '<a title=&quot;<style>&quot; onclick=&quot;z()&quot;>y</a>', '<a title=&quot;<iframe src=&#039;/x&#039;></iframe>&quot; onclick=&quot;z()&quot;>y</a>', '<iframe title=&quot;&lt;!-- x&quot;></iframe>', '<iframe title="x > y"></iframe>', '<a title=&quot;&lt;iframe&gt;&quot;>x</a>') as $text)
		{
			self::assertFalse($this->tp->isInDoubt($text));
		}
	}

	public function testInOneReadingMarksAnAddressWithABreakInItsScheme()
	{
		$marked = array(
			'a line feed'              => "<a href=&quot;%sjava\nscript:void(0)&quot;>notes</a>",
			'a tab'                    => "<a href=&quot;%sjava\tscript:void(0)&quot;>notes</a>",
			'a carriage return'        => "<a href=&quot;%sjava\r\nscript:void(0)&quot;>notes</a>",
			'a number'                 => '<a href=&quot;%sjava&#10;script:void(0)&quot;>notes</a>',
			'a number, no semicolon'   => '<a href=&quot;%sJava&#010Script:void(0)&quot;>notes</a>',
			'a hexadecimal number'     => '<a href=&quot;%sjava&#x0D;script:void(0)&quot;>notes</a>',
			'a name'                   => '<a href=&quot;%sjava&Tab;script:void(0)&quot;>notes</a>',
			'another name'             => '<a href=&quot;%svb&NewLine;script:void(0)&quot;>notes</a>',
			'a character toHTML drops' => "<a href=&quot;%sjava\x02script:void(0)&quot;>notes</a>",
			'before the colon'         => "<a href=&quot;%sjavascript\n:void(0)&quot;>notes</a>",
			'a break in front as well' => "<a href=&quot;%s\n java\nscript:void(0)&quot;>notes</a>",
			'a letter as a number'     => "<a href=&quot;%s&#106;ava\nscript:void(0)&quot;>notes</a>",
			'a colon as a name'        => "<a href=&quot;%sjava\nscript&colon;void(0)&quot;>notes</a>",
			'a frame'                  => "<iframe src=&#039;%sda\nta:text/html,x&#039;></iframe>",
			'a delete character'       => "<a href=&quot;%sjava\x7Fscript:void(0)&quot;>notes</a>",
			'a shorter quote'          => "<a href=&#39;%sjava\nscript:void(0)&#39;>notes</a>",
			'plain quotes'             => "<a title='x' href = \"%sjava\nscript:void(0)\">notes</a>",
			'the second address'       => "<a href=&quot;/a?b:c&quot;>a</a><img src=&quot;%sjava\nscript:void(0)&quot;>",
		);

		foreach ($marked as $name => $text)
		{
			self::assertSame(sprintf($text, '#'), $this->tp->inOneReading(sprintf($text, '')), $name);
			self::assertSame(sprintf($text, '#'), $this->tp->inOneReading(sprintf($text, ''), true), $name . ', for a mail');
		}

		$kept = array(
			'an ordinary address'     => "<a href=&quot;docs\n/a.php?b:c&quot;>notes</a>",
			'an address with an &'    => '<a href=&quot;view&amp;b:c&quot;>notes</a>',
			'an empty address'        => '<a href=&quot;&quot; title=&quot;java&quot;>notes</a>',
			'another attribute'       => "<a title=&quot;java\nscript: notes&quot;>notes</a>",
			'text'                    => "<p>java\nscript: notes</p>",
		);

		foreach ($kept as $name => $text)
		{
			self::assertSame($text, $this->tp->inOneReading($text), $name);
		}
	}

	public function testToHTMLMarksAnAddressWithABreakInItsScheme()
	{
		foreach (array('', 'BODY', 'USER_BODY', 'E_BODY') as $modifiers)
		{
			self::assertSame("<p><a href=\"#java\nscript:void(0)\">notes</a></p>", $this->tp->toHTML("<p><a href=&quot;java\nscript:void(0)&quot;>notes</a></p>", true, $modifiers), $modifiers);
		}

		self::assertSame('<p><a href="#---sanitized---#">notes</a></p>', $this->tp->toHTML("<p><a href=&quot;java\nscript:void(0)&quot;>notes</a></p>", true, 'TITLE'));
		self::assertStringContainsString("<a href=\"#java\nscript:void(0)\">notes</a>", $this->tp->toEmail("<p><a href=&quot;java\nscript:void(0)&quot;>notes</a></p>"));
	}

	/**
	 * @param string $html
	 * @return string[] the attribute values an HTML parser reads in $html, by element and attribute; an element without attributes by its name alone
	 */
	private function elementsRead($html)
	{
		$document = new DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$document->loadHTML('<html><body>' . $html . '</body></html>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);
		$read = array();

		foreach ($document->getElementsByTagName('body')->item(0)->getElementsByTagName('*') as $element)
		{
			$names = array();

			foreach ($element->attributes as $attribute)
			{
				$names[$element->nodeName . ' ' . $attribute->nodeName] = $attribute->nodeValue;
			}

			$read += $names ? $names : array($element->nodeName => '');
		}

		return $read;
	}

	/**
	 * Stripping a script must never join the markup on either side of it into a tag, nor move where an attribute value ends.
	 */
	public function testToHTMLNeverJoinsMarkupAcrossAScriptItStrips()
	{
		$tests = array(
			'start tag split by a script'               => array(
				'<scr<script x>y</script>ipt>bad()</script>',
				'yipt&#62;bad()',
			),
			'script opened in a quoted value'           => array(
				'<a href="<script x>">a</a><b </script>b</b><i title=" tabindex=1 autofocus onfocus=bad() ">z</i>',
				'<a href="&lt;script%20x&#62;">a</a><b>b</b><i title=" tabindex&#61;1 autofocus onfocus&#61;bad() ">z</i>',
			),
			'script opened in a value quoted as stored' => array(
				'<a href=&quot;<script x>&quot;>a</a><b </script>b</b><i title=&quot; tabindex=1 autofocus onfocus=bad() &quot;>z</i>',
				'<a href="&lt;script%20x&#62;">a</a><b>b</b><i title=" tabindex&#61;1 autofocus onfocus&#61;bad() ">z</i>',
			),
			'script opened in a stored value with a >'  => array(
				'<a title=&quot;a>b<script x>&quot;</script>&quot; onfocus=bad() y=&quot;>',
				'<a title="a&#62;b&lt;script x&#62;">" onfocus=bad() y="&#62;</a>',
			),
			'script opened in noscript text'            => array(
				'<noscript><script x>a</noscript><b title="</script>" class="c">q</b>',
				'<noscript>&lt;script x>a</noscript><b title="</script>" class="c">q</b>',
			),
			'style reaching past noscript text'         => array(
				'<noscript><style x>a</noscript><b title="</style>" class="c">q</b>',
				'<noscript>&lt;style x>a</noscript><b title="</style>" class="c">q</b>',
			),
			'text < right before a script'              => array(
				'a<<script x>y</script><script>z</script>img src=x ontoggle=bad()>',
				'a&lt;img src=x ontoggle=bad()>',
			),
		);

		foreach ($tests as $name => $test)
		{
			self::assertSame($test[1], $this->tp->toHTML($test[0], false, 'USER_BODY'), $name);
		}

		$table = $this->tp->toHTML('x [table]<tr><td><a href=&quot;<script x>&quot;>a</a><b </script>b</b><i title=&quot; onfocus=bad() &quot;>z</i></td></tr>[/table]', true, 'USER_BODY');

		self::assertStringContainsString('<td><a href="&lt;script%20x&#62;">a</a><b>b</b><i title=" onfocus&#61;bad() ">z</i></td>', $table, 'script opened in a value inside [table]');

		$html = $this->tp->toHTML('a [html]<p>x</p><script&gt;<script x><details open ontoggle=bad()></script>[/html] b', true, 'USER_BODY');

		self::assertStringContainsString('<p>x</p><!-- bbcode-html-end -->', $html, 'script whose start tag ends once restored, inside [html]');
	}

	/**
	 * A script or style block a browser reads is still taken out of the text, whatever markup comes before it.
	 */
	public function testToHTMLStillTakesOutTheBlocksABrowserReads()
	{
		$tests = array(
			'script after a stored quoted value'        => array('<p class=&quot;a b&quot;>x</p><script type=&quot;text/javascript&quot;>bad()</script>y', 'USER_BODY', '<p class="a b">x</p>y'),
			'script allowed after a stored value'       => array('<p class=&quot;a b&quot;>x</p><script type=&quot;text/javascript&quot;>bad()</script>y', 'BODY', '<p class="a b">x</p><script type="text/javascript">bad()</script>y'),
			'script after a value with a >'             => array('<img alt="a>b" src="c"><script x>bad()</script>d', 'USER_BODY', '<img alt="a>b" src="c">d'),
			'script after a textarea'                   => array('<textarea>a</textarea><script x>bad()</script>b', 'USER_BODY', '<textarea>a</textarea>b'),
			'script after a comment'                    => array('<!-- c --><script x>bad()</script>b', 'USER_BODY', '<!-- c -->b'),
			'style after a stored single quote'         => array('<b title=&#039;a&#039;>x</b><style type="text/css">.x{}</style>y', 'USER_BODY', "<b title='a'>x</b><style type=\"text/css\">.x{}</style>y"),
			'script after a value closed as stored'     => array('<b x="y&quot;><script x><img src=x></script>', 'USER_BODY', '<b x="y">'),
			'script after a CDATA section'              => array('<![CDATA[x><script x><img src=x></script>]]>', 'USER_BODY', '<![CDATA[x>]]>'),
			'script after a tag closed as stored'       => array('<b &quot;&gt;<script x>x<i onmouseover=bad()></script>y', 'USER_BODY', '<b ">y'),
			'style in noscript text'                    => array('<noscript><style type="text/css">p{}</style></noscript>x', 'BODY', '<noscript><style type="text/css">p{}</style></noscript>x'),
			'script with a > in a quoted value'         => array('<script x="a>b">bad()</script>y', 'USER_BODY', 'y'),
			'script whose start tag ends once restored' => array('a<script&gt;bad()</script>b', 'USER_BODY', 'ab'),
			'uppercase script ending once restored'     => array('a<SCRIPT&gt;bad()</SCRIPT>b', 'USER_BODY', 'ab'),
			'script whose end tag ends once restored'   => array('<script x><img src=x ontoggle=bad()></script&gt;</script>', 'USER_BODY', '</script>'),
			'style whose start tag ends once restored'  => array('x<style&gt;<details open ontoggle=bad()>', 'USER_BODY', 'x<style><details open ontoggle=bad()></style>'),
			'script whose end tag has a space'          => array('<p>a</p><script x>ok()</script><script y>bad()</script >', 'USER_BODY', '<p>a</p>'),
			'script with no end tag'                    => array('<script>bad()', 'USER_BODY', ''),
			'script allowed, end tag with a space'      => array('<script src="x.js"></script ><p>x</p>', 'BODY', '<script src="x.js"></script ><p>x</p>'),
		);

		foreach ($tests as $name => $test)
		{
			self::assertSame($test[2], $this->tp->toHTML($test[0], false, $test[1]), $name);
		}

		$quoted = $this->tp->toHTML('<p>x</p><script>var a = &#039;<a href=&quot;&#039;;</script><script src=&quot;w.js&quot;></script>', false, 'BODY');

		self::assertStringContainsString('<script src="w.js"></script>', $quoted, 'script after a script holding a quote');

		$ended = $this->tp->toHTML('<script x>a</script&gt;<textarea></script><i title="<script x>"><b></script>', false, 'USER_BODY');

		self::assertStringNotContainsString('<script', $ended, 'script ending once restored, then text');
		self::assertStringNotContainsString('a', strip_tags($ended), 'script ending once restored, then text');
	}

	public function testToHTMLStripsTheBlockBbcodesAStripListNames()
	{
		foreach (array('table', 'html', 'php', 'code', 'scode', 'hide') as $code)
		{
			self::assertSame('kept text', $this->tp->toHTML('['.$code.']kept text[/'.$code.']', $code), $code);
		}

		self::assertSame(1, preg_match('#^<pre [^>]*>kept text</pre>$#', $this->tp->toHTML('[code]kept text[/code]', 'table')));
		self::assertSame('after', $this->tp->toHTML('[php]echo 1;[/php] after', 'TITLE'));
	}

	public function testThumbUrlDecode()
	{
		$tests = array(
			0 => array(
				'input'    => '/media/img/a400xa500/myimage.jpg',
				'expected' => array(
					'src' => 'e_MEDIA_IMAGE/myimage.jpg',
					'aw'  => '400',
					'ah'  => '500',
				)
			),
			1 => array(
				'input'    => '/media/img/400x500/myimage2.jpg',
				'expected' => array(
					'src' => 'e_MEDIA_IMAGE/myimage2.jpg',
					'w'   => '400',
					'h'   => '500',
				)
			),
			2 => array(
				'input'    => '/theme/img/a400xa500/mytheme/myimage.jpg',
				'expected' => array(
					'src' => 'e_THEME/mytheme/myimage.jpg',
					'aw'  => '400',
					'ah'  => '500',
				)
			),
			3 => array(
				'input'    => '/theme/img/400x500/mytheme/myimage2.jpg',
				'expected' => array(
					'src' => 'e_THEME/mytheme/myimage2.jpg',
					'w'   => '400',
					'h'   => '500',
				)
			),

		);

		foreach ($tests as $var)
		{
			$result = $this->tp->thumbUrlDecode($var['input']);
			self::assertSame($var['expected'], $result);
		}


	}


	function testToHTMLModifiers()
	{
		//	e107::getConfig()->set('make_clickable', 0)->save(false, true);

		$list = $this->tp->getModifierList();

		$tests = array(
			'emotes_off'        =>
				array(
					'input'    => ":-)",
					'expected' => ':-)',
				),
			'emotes_on'         =>
				array(
					'input'    => ":-)",
					'expected' => '<img class=\'e-emoticon\' src=\'https://localhost/e107/e107_images/emotes/default/smile.png\' alt="smile"  />',
				),
			'no_hook'           =>
				array(
					'input'    => "",
					'expected' => '',
				),
			'do_hook'           =>
				array(
					'input'    => "",
					'expected' => '',
				),
			'scripts_off'       =>
				array(
					'input'    => "",
					'expected' => '',
				),
			'scripts_on'        =>
				array(
					'input'    => "",
					'expected' => '',
				),
			'no_make_clickable' =>
				array(
					'input'    => "www.somewhere.com mailto:myemail@somewhere.com",
					'expected' => 'www.somewhere.com mailto:myemail@somewhere.com',
				),
			'make_clickable'    =>
				array(
					'input'    => "www.somewhere.com mailto:myemail@somewhere.com",
					'expected' => '', // random obfiscation
				),
			'no_replace'        =>
				array(
					'input'    => "www.somewhere.com",
					'expected' => '',
				),
			'replace'           =>
				array(
					'input'    => "www.somewhere.com",
					'expected' => '',
				),
			'consts_off'        =>
				array(
					'input'    => "{e_PLUGIN}",
					'expected' => '{e_PLUGIN}',
				),
			'consts_rel'        =>
				array(
					'input'    => "{e_PLUGIN}",
					'expected' => 'e107_plugins/',
				),
			'consts_abs'        =>
				array(
					'input'    => "{e_PLUGIN}",
					'expected' => '/e107_plugins/',
				),
			'consts_full'       =>
				array(
					'input'    => "{e_PLUGIN}",
					'expected' => 'https://localhost/e107/e107_plugins/',
				),
			'scparse_off'       =>
				array(
					'input'    => "{SITENAME}",
					'expected' => '{SITENAME}',
				),
			'scparse_on'        =>
				array(
					'input'    => "{SITENAME}",
					'expected' => 'e107',
				),
			'no_tags'           =>
				array(
					'input'    => "<b>bold</b>",
					'expected' => 'bold',
				),
			'do_tags'           =>
				array(
					'input'    => "<b>bold</b>",
					'expected' => '<b>bold</b>',
				),
			'fromadmin'         =>
				array(
					'input'    => "My Text {SITENAME} {e_PLUGIN} www.somewhere.com \nNew line :-)",
					'expected' => '',
				),
			'notadmin'          =>
				array(
					'input'    => "My Text {SITENAME} {e_PLUGIN} www.somewhere.com \nNew line :-)",
					'expected' => '',
				),
			'er_off'            =>
				array(
					'input'    => "My Text {SITENAME} {e_PLUGIN} www.somewhere.com \nNew line :-)",
					'expected' => '',
				),
			'er_on'             =>
				array(
					'input'    => "My Text {SITENAME} {e_PLUGIN} www.somewhere.com \nNew line :-)",
					'expected' => '',
				),
			'defs_off'          =>
				array(
					'input'    => "LAN_THANK_YOU",
					'expected' => 'LAN_THANK_YOU',
				),
			'defs_on'           =>
				array(
					'input'    => "LAN_THANK_YOU",
					'expected' => 'Thank you',
				),
			'dobreak'           =>
				array(
					'input'    => "Line 1\nLine 2\nLine 3",
					'expected' => 'Line 1<br />Line 2<br />Line 3',
				),
			'nobreak'           =>
				array(
					'input'    => "Line 1\nLine 2\nLine 3",
					'expected' => "Line 1\nLine 2\nLine 3",
				),
			'lb_nl'             =>
				array(
					'input'    => "Line 1\nLine 2\nLine 3",
					'expected' => "Line 1\nLine 2\nLine 3",
				),
			'lb_br'             =>
				array(
					'input'    => "Line 1\nLine 2\nLine 3",
					'expected' => 'Line 1<br />Line 2<br />Line 3',
				),
			'retain_nl'         =>
				array(
					'input'    => "Line 1\nLine 2\nLine 3",
					'expected' => "Line 1\nLine 2\nLine 3",
				),
			'defs'              =>
				array(
					'input'    => "LAN_THANK_YOU",
					'expected' => 'Thank you',
				),
			'parse_sc'          =>
				array(
					'input'    => "{SITENAME}",
					'expected' => 'e107',
				),
			'constants'         =>
				array(
					'input'    => "{e_PLUGIN}",
					'expected' => 'e107_plugins/',
				),
			'value'             =>
				array(
					'input'    => "",
					'expected' => '',
				),
			'wysiwyg'           =>
				array(
					'input'    => "",
					'expected' => '',
				),
		);


		$ret = [];
		foreach ($list as $mod => $val)
		{
			if (empty($tests[$mod]['expected']))
			{
				continue;
			}

			$result = $this->tp->toHTML($tests[$mod]['input'], false, 'defaults_off,' . $mod);
			self::assertSame($tests[$mod]['expected'], $result, $mod . " didn't match the expected result.");
			//	$ret[$mod] = $result;

		}


		//	e107::getConfig()->set('make_clickable', 0)->save(false, true);
		//	var_export($ret);

	}


	public function testAWholeFieldPrintsOnlyALanguageTermItNames()
	{
		self::assertSame('e_ROOT', $this->tp->toHTML('e_ROOT', false, 'TITLE'), 'A title that names a server path constant printed its value');
		self::assertSame('e_SYSTEM', $this->tp->toHTML('e_SYSTEM', false, 'DESCRIPTION'));
		self::assertSame(LAN_EDIT, $this->tp->toHTML('LAN_EDIT', false, 'TITLE'));
	}

	function testToHTMLWithBBcode()
	{
		$tests = array(
			0 => array(
				'text'     => '[code]$something = "something";[/code]',
				'expected' => "<pre class='prettyprint linenums code_highlight code-box bbcode-code' style='unicode-bidi: embed; direction: ltr'>\$something = &quot;something&quot;;</pre>",
			),
			1 => array(
				'text'     => '[b]Title[/b][code]$something = "something"; [b]Not parsed[/b][/code]',
				'expected' => "<strong class='bbcode bold bbcode-b'>Title</strong><pre class='prettyprint linenums code_highlight code-box bbcode-code' style='unicode-bidi: embed; direction: ltr'>\$something = &quot;something&quot;; &#091;b]Not parsed&#091;/b]</pre>",
			),
			2 => array(
				'text'     => '[php]<?php $something = "something";[/php]', // legacy usage, now deprecated.
				'expected' => "",
			),
			3 => array(
				'text'     => "[table][tr]\n[td]cell[/td]\n[/tr][/table]",
				'expected' => "<table class='table table-striped table-bordered bbcode-table'><tr>\n<td>cell</td>\n</tr></table>",
			),

			4 => array(
				'text'     => "Test\n[b]first line[/b][b]\nsecond line[/b]",
				'expected' => "Test<br /><strong class='bbcode bold bbcode-b'>first line</strong><strong class='bbcode bold bbcode-b'><br />second line</strong>",
			),

			5 => array(
				'text'     => "Test\n[code]1st [b]line[/b] of code[/code]\n[code]2nd line of code[/code]",
				'expected' => "Test<br /><pre class='prettyprint linenums code_highlight code-box bbcode-code' style='unicode-bidi: embed; direction: ltr'>1st &#091;b]line&#091;/b] of code</pre><pre class='prettyprint linenums code_highlight code-box bbcode-code' style='unicode-bidi: embed; direction: ltr'>2nd line of code</pre>",
			),


		);

		foreach ($tests as $index => $var)
		{
			$result = $this->tp->toHTML($var['text'], true);

			if (!isset($var['expected']))
			{
				echo $result . "\n\n";
				continue;
			}

			self::assertEquals($var['expected'], $result, 'Test #' . $index . ' failed.');
		}


	}

	/**
	 * A quote a bbcode handler encodes inside a [table] block must not be decoded back into the markup the handler built.
	 */
	public function testToHTMLDoesNotDecodeHandlerQuotesInsideTable()
	{
		$stored = $this->tp->toDB("[table][img]x.png' tabindex='0' autofocus onfocus='window.probe=1[/img][/table]");

		foreach (array('', 'USER_BODY', 'USER_TITLE', 'BODY', 'TITLE', 'WYSIWYG') as $modifiers)
		{
			$result = $this->tp->toHTML($stored, true, $modifiers);
			$context = "modifiers '$modifiers'";

			self::assertStringNotContainsString("onfocus='window.probe=1", $result, "the handler quote must stay encoded with $context");
			self::assertStringContainsString("x.png&#039;", $result, "the encoded quote must survive rendering with $context");
		}
	}

	/**
	 * An [html] block whose tags differ from the exact lowercase pair toDB() strips must keep a handler's quote encoded.
	 */
	public function testToHTMLDoesNotDecodeHandlerQuotesInsideHtmlBlock()
	{
		$stored = '[html ][img]x.png&#039; tabindex=&#039;0&#039; autofocus onfocus=&#039;window.probe=1[/img][/HTML]';

		foreach (array('', 'USER_BODY') as $modifiers)
		{
			$result = $this->tp->toHTML($stored, true, $modifiers);
			$context = "modifiers '$modifiers'";

			self::assertStringNotContainsString("onfocus='window.probe=1", $result, "the handler quote must stay encoded with $context");
			self::assertStringContainsString("x.png&#039;", $result, "the encoded quote must survive rendering with $context");
		}
	}

	/**
	 * Bbcode inside a [table] still renders, a link and a [nobr] among it.
	 */
	public function testToHTMLStillRendersBbcodeInsideTable()
	{
		$result = $this->tp->toHTML($this->tp->toDB('[table][tr][td][b]bold[/b] [url=https://example.com/a?b=1]Read the notes[/url] [nobr]keep together[/nobr][/td][/tr][/table]'), true, 'USER_BODY');

		self::assertStringContainsString('<table', $result);
		self::assertStringContainsString('>bold</strong>', $result);
		self::assertStringContainsString('href="https://example.com/a?b=1"', $result);
		self::assertStringContainsString('keep together', $result);
		self::assertStringNotContainsString('[nobr]', $result);
	}

	/**
	 * A [code] block shows its source as typed, alone or inside a [table], so the entity table must not run over it.
	 */
	public function testToHTMLLeavesCodeBlockSourceUnrestored()
	{
		$standalone = $this->tp->toHTML($this->tp->toDB('[code]img.onerror = handler;[/code]'), true, 'USER_BODY');
		$nested = $this->tp->toHTML($this->tp->toDB('[table][tr][td][code]img.onerror = handler;[/code][/td][/tr][/table]'), true, 'USER_BODY');
		$mixed = $this->tp->toHTML($this->tp->toDB('[table][tr][td][code]write [scode]x[/scode] for img.onerror[/code][/td][/tr][/table]'), true, 'USER_BODY');

		self::assertStringContainsString('img.onerror = handler;', $standalone);
		self::assertStringNotContainsString('one&lt;i&gt;', $nested);
		self::assertStringNotContainsString('one&lt;i&gt;', $mixed);
	}

	/**
	 * An author's <script> inside an [html] or [table] block keeps its source, as it does outside one.
	 */
	public function testToHTMLLeavesScriptBlocksInsideBlocksUnrestored()
	{
		$script = '<script type=&quot;text/javascript&quot;>i.onerror = f;</script>';

		foreach (array('[html]<p>s</p>' . $script . '[/html]', '[table][tr][td]x[/td][/tr]' . $script . '[/table]') as $stored)
		{
			self::assertStringContainsString('i.onerror = f;', $this->tp->toHTML($stored, true, 'BODY'), $stored);
		}

		$bare = '[html]<script>var x = 1;</script><p><a href=&quot;/page.php&quot;>link</a></p>[/html]';

		self::assertStringContainsString('<a href="/page.php">', $this->tp->toHTML($bare, true, 'BODY'));

		$adjacent = '[html]<script type=&quot;a&quot;>var a = 1;</script><script>i.onerror = f;</script><p>t</p>[/html]';
		$upper = '[html]<SCRIPT LANGUAGE=&quot;JavaScript&quot;>var s = &quot;x&quot;;</SCRIPT>[/html]';

		self::assertStringContainsString('i.onerror = f;', $this->tp->toHTML($adjacent, true, 'BODY'));
		self::assertStringContainsString('var s = "x";', $this->tp->toHTML($upper, true, 'BODY'));
	}

	/**
	 * The same reorder must leave legible quotes in table cell text decoded for display.
	 */
	public function testToHTMLKeepsDecodedQuotesInTableCellText()
	{
		$stored = $this->tp->toDB('[table][tr][td]Tom\'s "weekly" notes[/td][/tr][/table]');

		$result = $this->tp->toHTML($stored, true);

		self::assertStringContainsString('<td>Tom\'s "weekly" notes</td>', $result);
	}

	/**
	 * A tag inside an [scode] block keeps the quotes around its attribute values, alone or inside a block.
	 *
	 * @dataProvider scodeWrapProvider
	 */
	public function testToHTMLRestoresQuotesInsideScodeBlock($wrap)
	{
		$tag = '<b title="x onfocus=print()//">B</b>';
		$stored = $this->tp->toDB(sprintf($wrap, '[scode]' . $tag . '[/scode]'));

		foreach (array('', 'USER_BODY', 'BODY', 'WYSIWYG') as $modifiers)
		{
			$shown = str_replace('&#61;', '=', $this->tp->toHTML($stored, true, $modifiers));

			self::assertStringContainsString($tag, $shown, "$stored with modifiers '$modifiers'");
		}
	}

	public function scodeWrapProvider()
	{
		return array(
			'alone'        => array('%s'),
			'inside html'  => array('[html]<p>%s</p>[/html]'),
			'inside table' => array('[table][tr][td]%s[/td][/tr][/table]'),
		);
	}

	/**
	 * A [code] block inside an [scode] block still shows its source as typed.
	 */
	public function testToHTMLLeavesCodeInsideScodeUnrestored()
	{
		$result = $this->tp->toHTML($this->tp->toDB('[scode]see [code]img.onerror = handler;[/code][/scode]'), true, 'USER_BODY');

		self::assertStringContainsString('img.onerror = handler;', $result);
		self::assertStringContainsString('&lt;b title=&quot;x&quot;&gt;B&lt;/b&gt;', $this->tp->toHTML($this->tp->toDB('[scode]see [code]<b title="x">B</b>[/code][/scode]'), true, 'USER_BODY'));
	}

	/**
	 * No tag leaves toHTML() with an attribute value quoted by an entity, which a browser reads as unquoted.
	 *
	 * @dataProvider entityQuotedTagProvider
	 */
	public function testToHTMLLeavesNoAttributeQuotedByAnEntity($typed)
	{
		$stored = $this->tp->toDB($typed);

		foreach (array('', 'USER_BODY', 'BODY', 'WYSIWYG') as $modifiers)
		{
			$result = $this->tp->toHTML($stored, true, $modifiers);

			self::assertSame(0, preg_match('#<[a-z][^<>]*=\s*&quot;#i', $result), "$stored with modifiers '$modifiers' gave $result");
		}
	}

	public function entityQuotedTagProvider()
	{
		$tag = '<b title="x onfocus=print()//">B</b>';

		return array(
			'scode'                                        => array("[scode]{$tag}[/scode]"),
			'scode inside html'                            => array("[html]<p>[scode]{$tag}[/scode]</p>[/html]"),
			'scode inside table'                           => array("[table][tr][td][scode]{$tag}[/scode][/td][/tr][/table]"),
			'code opener broken by a line'                 => array("[code\n]{$tag}[/code]"),
			'code opener broken by a line, in scode'       => array("[scode][code\n]{$tag}[/code][/scode]"),
			'code opener broken by a line, in table'       => array("[table][tr][td][code\n]{$tag}[/code][/td][/tr][/table]"),
			'code opener reaching its closer, in scode'    => array("[scode][code {$tag} [/code][/scode]"),
			'code opener reaching its closer, in html'     => array("[html]<p>[code {$tag} [/code]</p>[/html]"),
			'longer word than code'                        => array("[codex]{$tag}[/code]"),
			'numbered code closed without its number'      => array("[code2]{$tag}[/code]"),
			'code taken into an earlier bracket, in scode' => array("[scode][b [code]{$tag}[/code][/scode]"),
			'code taken into an earlier bracket, in html'  => array("[html]<p>[b [code]{$tag}[/code]</p>[/html]"),
		);
	}

	public function testParseTemplateWithEnabledCoreShortcodes()
	{
		$needle = '<ul class="nav navbar-nav nav-main ml-auto">';
		$result = $this->tp->parseTemplate('{NAVIGATION}', true);
		self::assertStringContainsString($needle, $result);
	}

	public function testParseTemplateWithDisabledCoreShortcodes()
	{
		$result = $this->tp->parseTemplate('{NAVIGATION}', false);
		self::assertEmpty($result);
	}

	public function testParseTemplateWithCoreAddonShortcodes()
	{
		$shortcodeObject = e107::getScBatch('online', true);

		$expected = "<a href=''>lost</a>";
		$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', false, $shortcodeObject);
		self::assertEquals($expected, $result);

		e107::getPlugin()->uninstall('online');
		$sc = e107::getScParser();
		$sc->__construct();
		//	$sc->resetscClass('online', null);

		$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', false);
		self::assertEmpty($result);

		$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', true);
		self::assertEmpty($result, "{ONLINE_MEMBER_PAGE} wasn't empty: " . $result);

		$shortcodeObject = e107::getScBatch('online', true);

		$expected = "<a href=''>lost</a>";
		$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', false, $shortcodeObject);
		self::assertEquals($expected, $result);

		$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', true);
		self::assertEmpty($result);

		//	$result = $this->tp->parseTemplate('{ONLINE_MEMBER_PAGE}', true);
		//	self::assertEquals($expected, $result);
	}

	public function testParseTemplateWithNonCoreShortcodes()
	{
		e107::getPlugin()->uninstall('download');
		e107::getScParser()->__construct();

		$result = $this->tp->parseTemplate('{DOWNLOAD_CAT_SEARCH}', false);
		self::assertEmpty($result);

		$result = $this->tp->parseTemplate('{DOWNLOAD_CAT_SEARCH}', true);
		self::assertEmpty($result);

		$shortcodeObject = e107::getScBatch('download', true);

		$needle = "<form class='form-search form-inline' ";
		$result = $this->tp->parseTemplate('{DOWNLOAD_CAT_SEARCH}', false, $shortcodeObject);
		self::assertStringContainsString($needle, $result);

		$result = $this->tp->parseTemplate('{DOWNLOAD_CAT_SEARCH}', false);
		self::assertEmpty($result);

		$result = $this->tp->parseTemplate('{DOWNLOAD_CAT_SEARCH}', true);
		self::assertEmpty($result);
	}

	public function testParseTemplateWithEvars()
	{
		$obj = new e_vars(array('ACTIVE' => "yes"));
		$result = $this->tp->parseTemplate('<div>something {ACTIVE}</div>', true, null, $obj);
		$expected = '<div>something yes</div>';

		self::assertEquals($expected, $result);

	}

	public function testParseSchemaTemplate()
	{
		// News Example..
		$news = [
			'news_id'   => 123,
			'news_title'   => 'Test',
			'news_text'   => 'Test',
			'news_datestamp'   => 1735732800, // January 1st, 2025, at 12:00 PM (noon)
			'news_author'   => 21,
			'news_meta_description' => "News item description",
			'news_start' => 0,
			'news_end' => 0,
			'news_modified' => 1735722000,
			'news_body' => 'Body of the news item',
			'news_extended' => '',
			'news_thumbnail'    => '{e_THEME}voux/install/gasmask.jpg,,,,',
		];

		$nsc = e107::getScBatch('news')->setScVar('news_item', $news);
		$tpl = e107::getTemplate('news', 'news_view','default');

		$result = $this->tp->parseSchemaTemplate($tpl['schema'], true, $nsc);
		$expected = '{
    "@context": "https://schema.org",
    "@type": "NewsArticle",
    "mainEntityOfPage": {
        "@type": "WebPage",
        "@id": "https://localhost/e107/news.php?extend.123"
    },
    "headline": "Test",
    "description": "News item description",
    "image": [
        "https://localhost/e107/thumb.php?src=e_THEME%2Fvoux%2Finstall%2Fgasmask.jpg&w=800&h=800"
    ],
    "author": {
        "@type": "Person",
        "name": "e107"
    },
    "publisher": {
        "@type": "Organization",
        "name": "e107",
        "logo": {
            "@type": "ImageObject",
            "url": "https://localhost/e107/e107_images/button.png"
        }
    },
    "datePublished": "2025-01-01T", 
    "dateModified": "2025-01-01T",
    "articleBody": "Body of the news item"
}';

		$expectedDecoded = json_decode($expected, true);
		$resultDecoded = json_decode($result, true);

		self::assertSame($expectedDecoded['headline'],$resultDecoded['headline']);
		self::assertSame($expectedDecoded['description'],$resultDecoded['description']);
		self::assertStringContainsString($expectedDecoded['datePublished'],$resultDecoded['datePublished']);
		self::assertStringContainsString($expectedDecoded['dateModified'],$resultDecoded['dateModified']);
		self::assertSame($expectedDecoded['articleBody'],$resultDecoded['articleBody']);
		self::assertSame($expectedDecoded['author']['name'],$resultDecoded['author']['name']);
		self::assertSame($expectedDecoded['publisher']['name'],$resultDecoded['publisher']['name']);

		// Faqs example

		$sc = e107::getScBatch('faqs', true);
		$fullTemplate =  '
{
      "@context": "https://schema.org",
      "@type": "FAQPage",
      "mainEntity": [
		{
		        "@type": "Question",
		        "name": "{FAQ_QUESTION}",
		        "acceptedAnswer": {
		          "@type": "Answer",
		          "text": "{FAQ_ANSWER}"
		        }
		}

	]
}
';

		$mainEntity = [
			1 => ['faq_id' => 1, 'faq_datestamp'=>1735732800, 'faq_question' => 'Question 1 &lt; 2001', 'faq_answer' => 'Answer 1', 'faq_order' => 1],
			2 => ['faq_id' => 2, 'faq_datestamp'=>1735732800, 'faq_question' => 'Question 2', 'faq_answer' => 'Answer 2', 'faq_order' => 2],

		];

		$expected = '
{
    "@context": "https://schema.org",
    "@type": "FAQPage",
    "mainEntity": [
        {
            "@type": "Question",
            "name": "Question 1 < 2001",
            "acceptedAnswer": {
                "@type": "Answer",
                "text": "Answer 1"
            }
        },
        {
            "@type": "Question",
            "name": "Question 2",
            "acceptedAnswer": {
                "@type": "Answer",
                "text": "Answer 2"
            }
        }
    ]
}';

		$json = $this->tp->parseSchemaTemplate($fullTemplate, true, $sc, $mainEntity);
		$decodedExpected = json_decode($expected, true);
		$decodedJson = json_decode($json, true);

		// Assert that the decoded objects are identical
		self::assertSame($decodedExpected, $decodedJson);


	}


			public function testCreateConstants()
			{
				$tests = [
					'rel'   => '/e107_themes/agency2/install/news/bike.jpg',
					'abs'   => '{e_THEME}agency2/install/news/bike.jpg',
					'full'  => '/e107_themes/agency2/install/news/bike.jpg',
					'mix'   => '{e_THEME}agency2/install/news/bike.jpg',
					'nice'  => 'e_THEME/agency2/install/news/bike.jpg'
				];
				foreach($tests as $mode => $expected)
				{
					$result = $this->tp->createConstants("/e107_themes/agency2/install/news/bike.jpg", $mode);
					self::assertEquals($expected, $result);

				}

			}
	public function testToFlatArray()
	{
		$input = [
			'a' => [
				'b' => [
					'c' => 'value',
				],
			],
		];
		$expected = [
			'prepend/xyza/b/c' => 'value'
		];

		$tp = $this->tp;
		$actual = $tp->toFlatArray($input, 'prepend/xyz');

		self::assertSame($expected, $actual);
	}

	public function testFromFlatArray()
	{
		$input = [
			'prepend/xyza/b/c' => 'value'
		];
		$expected = [
			'a' => [
				'b' => [
					'c' => 'value',
				],
			],
		];

		$tp = $this->tp;
		$actual = $tp->fromFlatArray($input, 'prepend/xyz');

		self::assertSame($expected, $actual);
	}

	public function testToForm()
	{

		$orig = "lr.src = window._lr.url + '/Scripts/api.js';";

		$db = $this->tp->toDB($orig);
		$expected = 'lr.src = window._lr.url + &#039;/Scripts/api.js&#039;;';

		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => true));

		try
		{
			e107::wysiwyg('default');
			self::assertTrue(e107::wysiwyg());
			self::assertSame(array($expected, array('1+1')), array($this->tp->toForm($db), $this->tp->toForm(array('1+1'))));

			e107::getConfig()->updatePref('wysiwyg', false);
			self::assertEquals($expected, $this->tp->toForm($db));


			$actual = $this->tp->toForm("[html]Something &quot;hi&quot;[/html]");
			self::assertSame('[html]Something "hi"[/html]', $actual);
		}
		finally
		{
			$restorePrefs();
		}

	}

	public function testToASCII()
	{

		$array = array(
			array('input' => 'ľ, ú, ŕ, ô, ť', 'expected' => 'l, u, r, o, t'),
		);

		foreach ($array as $arr)
		{
			$result = $this->tp->toASCII($arr['input']);
			self::assertEquals($arr['expected'], $result);
		}


	}

	public function testToNumber()
	{
		$result = $this->tp->toNumber('v2a');
		self::assertSame(2, $result);

		$result = $this->tp->toNumber('v1.5');
		self::assertSame(1.5, $result);


		$result = $this->tp->toNumber('v3.5');
		self::assertSame(3.5, $result);
	}
	
	public function testMultibyteOn()
	{

		// enable multibyte mode.
		$this->tp->setMultibyte(true);

		$input = "русские";

		// strtoupper
		$result = $this->tp->ustrtoupper($input);
		self::assertEquals('РУССКИЕ', $result);

		// strlen
		$result = $this->tp->ustrlen($input);
		self::assertEquals(7, $result);

		// strtolower
		$result = $this->tp->ustrtolower('РУССКИЕ');
		self::assertEquals($input, $result);

		// strpos
		$result = $this->tp->ustrpos($input, 'и');
		self::assertEquals(5, $result);

		// substr
		$result = $this->tp->usubstr($input, 0, 5);
		self::assertEquals('русск', $result);

		// stristr
		$result = $this->tp->ustristr($input, 'ские', true);
		self::assertEquals('рус', $result);

		// strrpos (last occurance of a string)
		$result = $this->tp->ustrrpos($input, 'с');
		self::assertEquals(3, $result);

		$this->tp->setMultibyte(false); // disable after test.

	}

	public function testMultibyteOff()
	{

		// enable multibyte mode.
		$this->tp->setMultibyte(false);

		$input = "an example of text";

		// strtoupper
		$result = $this->tp->ustrtoupper($input);
		self::assertEquals('AN EXAMPLE OF TEXT', $result);

		// strlen
		$result = $this->tp->ustrlen($input);
		self::assertEquals(18, $result);

		// strtolower
		$result = $this->tp->ustrtolower('AN EXAMPLE OF TEXT');
		self::assertEquals($input, $result);

		// strpos
		$result = $this->tp->ustrpos($input, 't');
		self::assertEquals(14, $result);

		// substr
		$result = $this->tp->usubstr($input, 0, 5);
		self::assertEquals('an ex', $result);

		// stristr
		$result = $this->tp->ustristr($input, 'of', true);
		self::assertEquals('an example ', $result);

		// strrpos (last occurance of a string)
		$result = $this->tp->ustrrpos($input, 'e');
		self::assertEquals(15, $result);


	}

	public function testUsubstrWithoutLengthReturnsRestOfString()
	{

		$this->inEachMultibyteMode(function ()
		{
			self::assertSame('world', $this->tp->usubstr('hello world', 6));
			self::assertSame('rld', $this->tp->usubstr('hello world', -3));
			self::assertSame('hello world', $this->tp->usubstr('hello world', 0));
		});

	}

	public function testUsubstrPastTheEndReturnsEmptyString()
	{

		$this->inEachMultibyteMode(function ()
		{
			self::assertSame('', $this->tp->usubstr('hello', 10));
			self::assertSame('', $this->tp->usubstr('hello', 10, 2));
		});

	}

	/**
	 * @param callable $check run once with multibyte handling off, then once with it on, given the mode as a bool
	 */
	private function inEachMultibyteMode($check)
	{
		foreach (array(false, true) as $multibyte)
		{
			$this->tp->setMultibyte($multibyte);
			$check($multibyte);
		}
	}

	/**
	 * cleanHtml() keeps data-* attributes only for a user with script access (the phpunit flag turns off check_class()'s command-line grant on v2.3.x).
	 */
	public function testCleanHtmlKeepsDataAttributesOnlyWithScriptAccess()
	{
		$phpunit = isset($GLOBALS['_E107']['phpunit']) ? $GLOBALS['_E107']['phpunit'] : null;
		$GLOBALS['_E107']['phpunit'] = true;
		$html = '<a class="e-modal" href="#" data-modal-caption="c">x</a>';

		try
		{
			$this->tp->setScriptAccess(e_UC_NOBODY);
			$without = $this->tp->cleanHtml($html);
			$this->tp->setScriptAccess(e_UC_PUBLIC);
			$with = $this->tp->cleanHtml($html);
		}
		finally
		{
			$GLOBALS['_E107']['phpunit'] = $phpunit;
		}

		self::assertStringNotContainsString('data-modal-caption', $without);
		self::assertStringContainsString('e-modal', $without);
		self::assertStringContainsString('data-modal-caption', $with);
	}

	/**
	 * A quote inside an attribute value stays inside it on its way through toDB() and toHTML().
	 */
	public function testAQuoteInsideAnAttributeValueStaysInIt()
	{
		$typed = array(
			'<b title="q&quot; x=&#039;y">T</b>'        => 'q" x=\'y',
			'<b title="&amp;quot; x=&amp;quot;y">T</b>' => '" x="y',
			'<b title=\'q" x\'>T</b>'                     => 'q" x',
			'<b title="it\'s">T</b>'                      => "it's",
			'[html]<p><b title="q&quot; x=&#039;y">T</b></p>[/html]'                  => 'q" x=\'y',
			'[table][tr][td]<b title="q&quot; x=&#039;y">T</b>[/td][/tr][/table]' => 'q" x=\'y',
		);

		foreach($typed as $html => $title)
		{
			$doc = new DOMDocument();
			$errors = libxml_use_internal_errors(true);
			$doc->loadHTML('<!DOCTYPE html><html><body>'.$this->tp->toHTML($this->tp->toDB($html), true, 'BODY').'</body></html>');
			libxml_clear_errors();
			libxml_use_internal_errors($errors);

			$b = $doc->getElementsByTagName('b')->item(0);
			$this->assertSame(1, $b->attributes->length, $html);
			$this->assertSame($title, $b->getAttribute('title'), $html);
		}
	}

	/**
	 * Given an author, toDB() keeps that author's HTML but no script they may not post, whatever the current user may.
	 */
	public function testToDBKeepsNoScriptAnAuthorMayNotPost()
	{
		$config = e107::getConfig();
		$prefs = array('post_html' => $config->get('post_html'), 'post_script' => $config->get('post_script'));
		$config->set('post_html', e_UC_ADMIN)->set('post_script', e_UC_MAINADMIN);
		$sql = e107::getDb();
		$sql->createQueryBuilder()->insert('user')->values(array(
			'user_name' => 'todb_author', 'user_loginname' => 'todb_author', 'user_password' => '', 'user_email' => 'todb_author@example.com',
			'user_join' => time(), 'user_class' => '', 'user_admin' => 1, 'user_perms' => '',
			'user_prefs' => '', 'user_signature' => '', 'user_realm' => '', 'user_xup' => '',
		))->execute();
		$author = (int) $sql->lastInsertId();
		$this->tp->setScriptAccess(e_UC_PUBLIC);

		try
		{
			$stored = $this->tp->toDB('<b onclick="x()">y</b>', false, false, false, $author);
		}
		finally
		{
			$sql->createQueryBuilder()->delete('user')->where('user_id', $author)->execute();
			$config->set('post_html', $prefs['post_html'])->set('post_script', $prefs['post_script']);
		}

		self::assertStringContainsString('<b>y</b>', $stored);
		self::assertStringNotContainsString('onclick', $stored);
	}

	public function testToDB()
	{

		$tests = array(
			0  => array(
				'input'    => "<svg/onload=prompt(1)//",
				'expected' => '&lt;svg/onload=prompt(1)//'
			),
			1  => array(
				'input'    => "some plain text with a\nline break",
				'expected' => "some plain text with a\nline break"
			),
			2  => array(
				'input'    => "some [b]text[/b] with bbcodes",
				'expected' => "some [b]text[/b] with bbcodes"
			),
			3  => array(
				'input'    => 'some "quoted text" with a $ sign',
				'expected' => "some &quot;quoted text&quot; with a &#036; sign"
			),
			4  => array(
				'input'    => 'some <div>simple html</div><a href="http://somewhere.com">link</a>',
				'expected' => 'some <div>simple html</div><a href=&quot;http://somewhere.com&quot;>link</a>'
			),
			5  => array(
				'input'    => "[img]http://something.com[/img]",
				'expected' => "[img]http://something.com[/img]"
			),
			6  => array(
				'input'    => "<p>日本語 简体中文</p>",
				'expected' => "<p>日本語 简体中文</p>"
			),
			7  => array(
				'input'    => "<frameset onload=alert(1) data-something=where>",
				'expected' => "" // stripped xss
			),
			8  => array(
				'input'    => '<table background="javascript:alert(1)"><tr><td><a href="something.php" onclick="alert(1)">Hi there</a></td></tr></table>',
				'expected' => '<table><tr><td><a href=&quot;something.php&quot; onclick=&quot;#---sanitized---#&quot;>Hi there</a></td></tr></table>'
			),
			9  => array(
				'input'    => '<!--<img src="--><img src=x onerror=alert(1)//">',
				'expected' => "<!--<img src=&quot;--><img src=&quot;x&quot;>"
			),
			10 => array(
				'input'    => '<div style=content:url(data:image/svg+xml,%3Csvg/%3E);visibility:hidden onload=alert(1)>',
				'expected' => '<div style=&quot;#---sanitized---#&quot; onload=&quot;#---sanitized---#&quot;></div>'),
			11 => array(
				'input'    => '<a href="{e_PLUGIN}myplugin/index.php">Test</a>',
				'expected' => '<a href=&quot;{e_PLUGIN}myplugin/index.php&quot;>Test</a>'
			),
			12 => array(
				'input'    => "From here > to there",
				'expected' => "From here &gt; to there"
			),
			13 => array(
				'input'    => "[html]<div style='text-align:center'>Hello World!</div>[/html]",
				'expected' => '[html]<div style=&quot;text-align:center&quot;>Hello World!</div>[/html]'
			),
			14 => array(
				'input'    => "Something & something",
				'expected' => 'Something &amp; something'
			),
			15 => array(
				'input'    => array('news_category', '2', '0'),
				'expected' => array('news_category', '2', '0')
			),
			16 => array(
				'input'    => array('my/customer/key' => 'news_category', 3 => '2', 'bla' => 5, 'true' => true, 'false' => false, 'empty' => ''),
				'expected' => array('my/customer/key' => 'news_category', 3 => '2', 'bla' => 5, 'true' => true, 'false' => false, 'empty' => ''),
			),
			17 => array(
				'input'    => array('Some long string & stuff' => 0, 'other' => null, 'extra' => 0.3, 'null' => null),
				'expected' => array('Some long string & stuff' => 0, 'other' => null, 'extra' => 0.3, 'null' => null),
			),
			/*	18 => array(
					'input'     => '"><script>alert(123)</script>',
					'expected'  => '',
					'mode'      => 'model',
					'parm'      => array('type'=>'text', 'field'=>'news_title')
				),*/
			19 => array( // admin log simulation
				'input'    => "Array[!br!]([!br!]    [0] => zero[!br!]    [1] => one[!br!]    [2] => two[!br!])[!br!]",
				'expected' => "Array[!br!]([!br!]    [0] =&gt; zero[!br!]    [1] =&gt; one[!br!]    [2] =&gt; two[!br!])[!br!]",
				'mode'     => 'no_html',
			),
			20 => array(
				'input'    => '\\',
				'expected' => '&#092;',
				'mode'     => 'no_html',
			),
			21 => array(
				'input'    => '<a href="">Hello</a>',
				'expected' => '&lt;a href=&quot;&quot;&gt;Hello&lt;/a&gt;',
				'mode'     => 'no_html',
			),
			22 => array(
				'input'    => '< 200',
				'expected' => '&lt; 200',
			),
			23 => array(
				'input'    => '[html]<pre>echo {e_BASE}."index.php";</pre>[/html]',
				'expected' => '[html]<pre>echo &#123;e_BASE&#125;.&quot;index.php&quot;;</pre>[/html]'
			),
			24 => array(
				'input'    => '[html]<code>echo {e_BASE}."index.php";</code>[/html]',
				'expected' => '[html]<code>echo &#123;e_BASE&#125;.&quot;index.php&quot;;</code>[/html]'
			),
			25 => array(
				'input'    => '[html]<img src="{e_BASE}image.jpg" alt="">[/html]',
				'expected' => '[html]<img src=&quot;{e_BASE}image.jpg&quot; alt=&quot;&quot;>[/html]'
			),
			26 => array(
				'input'    => "[html]<code>function sc_my_shortcode(){\nreturn \"Something\";}</code>[/html]",
				'expected' => "[html]<code>function sc_my_shortcode()&#123;\nreturn &quot;Something&quot;;&#125;</code>[/html]"
			),
			27 => array(
				'input'    => "[html]<pre class=\"whatever\">require_once(\"class2.php\");\nrequire_once(HEADERF);\necho \"test\";&lt;br&gt;\nrequire_once(FOOTERF);</pre>",
				'expected' => "[html]<pre class=&quot;whatever&quot;>require_once(&quot;class2.php&quot;);\nrequire_once(HEADERF);\necho &quot;test&quot;;&lt;br&gt;\nrequire_once(FOOTERF);</pre>",

			),
			28 => array(
				'html'     => "<pre>{THEME_PREF: code=header_width&default=container}</pre>",
				'expected' => "<pre>&#123;THEME_PREF: code=header_width&amp;default=container&#125;</pre>",
			),

			29 => array(
				'html'     => "<pre>/* {THEME_PREF: code=header_width&default=container} */</pre>",
				'expected' => "<pre>/* &#123;THEME_PREF: code=header_width&amp;default=container&#125; */</pre>",
			),

			30 => array(
				'html'     => "<hr />",
				'expected' => "<hr>",
			),

		);

		foreach ($tests as $k => $var)
		{
			if (empty($var['input']))
			{
				continue;
			}

			$mode = varset($var['mode']);
			$parm = varset($var['parm']);

			$result = $this->tp->toDB($var['input'], false, false, $mode, $parm);
			self::assertSame($var['expected'], $result, 'Test #' . $k . " failed." . print_r($this->tp->getRemoved(), true));

		}


	}

	public function testToDBEncodesTheAmpersandOfAnAuthorWithoutHtmlOnce()
	{
		$restore = $this->withCorePrefs(array('post_html' => e_UC_NOBODY));
		$inputs = array(
			'plain'             => 'Tom & Jerry',
			'typed entity'      => 'Tom &amp; Jerry',
			'code'              => '[code]if (a && b) {}[/code]',
			'code reference'    => '[code]it&#x27;s[/code]',
			'numeric reference' => 'x&amp;#38;y',
		);
		$stored = array();

		try
		{
			foreach ($inputs as $name => $input)
			{
				$saved = $this->tp->toDB($input);
				$stored[$name] = array($saved, $this->tp->toDB(html_entity_decode($this->tp->toForm($saved), ENT_QUOTES, 'UTF-8')));
			}
		}
		finally
		{
			$restore();
		}

		self::assertSame(array(
			'plain'             => array('Tom &amp; Jerry', 'Tom &amp; Jerry'),
			'typed entity'      => array('Tom &amp; Jerry', 'Tom &amp; Jerry'),
			'code'              => array('[code]if (a &amp;&amp; b) {}[/code]', '[code]if (a &amp;&amp; b) {}[/code]'),
			'code reference'    => array('[code]it&amp;#x27;s[/code]', '[code]it&amp;#x27;s[/code]'),
			'numeric reference' => array('x&amp;amp;#38;y', 'x&amp;amp;#38;y'),
		), $stored);
	}

	public function testPostToForm()
	{
		$text = "<div class='something'>My Test</div>";
		$expected = '&lt;div class=&#039;something&#039;&gt;My Test&lt;/div&gt;';
		$result = $this->tp->post_toForm($text);
		self::assertSame($expected, $result);

		$array = array($text);
		$arrayExp = array($expected);
		$result = $this->tp->post_toForm($array);
		self::assertSame($arrayExp, $result);


	}

	public function testHtml_truncate()
	{
		$this->tp->setMultibyte(true);

		$tests = array(
			0 => array(
				'input'    => '<p>Lorem ipsum dolor sit amet.</p>',
				'expected' => '<p>Lorem ipsum dolor...</p>',
			),
			1 => array(
				'input'    => '<p>Lorem ipsum <a href="">dolor</a> sit amet.</p>',
				'expected' => '<p>Lorem ipsum <a href="">dolor...</a></p>',
			),
			2 => array(
				'input'    => '<p>Lorem ipsum <img src="#" style="width:100px" /> dolor</img> sit amet.</p>',
				'expected' => '<p>Lorem ipsum <img src="#" style="width:100px" /> dolo...</p>',
			),
			3 => array(
				'input'    => '<p>Это <a href="#">предложение на русском</a> языке</p>',
				'expected' => '<p>Это <a href="#">предложение н...</a></p>',
			),
			4 => array(
				'input'    => '<p>Lorem ipsum &amp; dolor sit amet.</p>',
				'expected' => '<p>Lorem ipsum &amp; dol...</p>',
			),
			5 => array(
				'input'    => '<p>Это <a href="#">предложение на русском</a> языке</p>',
				'expected' => '<p>Это <a href="#">предложение...</a></p>',
				'exact'    => false,
			),
			/*	6   => array(
					'input'     => '<script>$();</script><!-- Start div --><div>Lorem</div><!-- End div --> ipsum dolor sit amet',
					'expected'  => '',
				),
				*/

		);

		foreach ($tests as $index => $var)
		{
			if (empty($var['input']))
			{
				continue;
			}

			$exact = isset($var['exact']) ? $var['exact'] : true;
			$result = $this->tp->html_truncate($var['input'], 17, '...', $exact);

			if (empty($var['expected']))
			{
				echo $result . "\n\n";
				continue;
			}

			self::assertSame($var['expected'], $result, "Failed on test #" . $index);
		}


	}

	/**
	 * An inexact cut walks back to the last space, which some strings have none of and others have only at the front ({@see e_parse::html_truncate()}).
	 */
	public function testHtmlTruncateKeepsAStringWithNoSpaceToWalkBackTo()
	{
		self::assertSame(
			str_repeat('a', 20) . '...',
			$this->tp->html_truncate(str_repeat('a', 50), 20, '...', false)
		);

		self::assertSame(
			'<b>' . str_repeat('a', 20) . '...</b>',
			$this->tp->html_truncate('<b>' . str_repeat('a', 50) . '</b>', 20, '...', false)
		);

		self::assertSame(
			' ' . str_repeat('a', 19) . '...',
			$this->tp->html_truncate(' ' . str_repeat('a', 50), 20, '...', false)
		);

		self::assertSame(
			'a...',
			$this->tp->html_truncate('a ' . str_repeat('b', 50), 20, '...', false)
		);
	}

	/**
	 * An inexact cut walks back to the last space in the text and closes the elements open there ({@see e_parse::html_truncate()}).
	 *
	 * @dataProvider htmlCutBackToASpace
	 */
	public function testHtmlTruncateClosesWhatTheKeptTextLeftOpen($input, $length, $expected)
	{
		$this->inEachMultibyteMode(function ($multibyte) use ($input, $length, $expected)
		{
			self::assertSame($expected, $this->tp->html_truncate($input, $length, '...', false), $multibyte ? 'multibyte' : 'single-byte');
		});
	}

	public function htmlCutBackToASpace()
	{
		return array(
			'element wholly in the dropped part'           => array('<p>Lorem ipsum <b>do</b>lorsitamet consectetur</p>', 17, '<p>Lorem ipsum...</p>'),
			'element opened in the dropped part'           => array('<p>Lorem ipsum <b>dolorsitamet</b> consectetur</p>', 17, '<p>Lorem ipsum...</p>'),
			'heading closed in the dropped part'           => array('<h2>Lorem ipsum</h2>dolorsitamet consectetur', 17, '<h2>Lorem...</h2>'),
			'heading closed in the dropped part, Cyrillic' => array('<h2>Это предложение</h2>нарусскомязыке', 17, '<h2>Это...</h2>'),
			'space only between attributes'                => array('<a href="x" title="y">Loremipsumdolorsitamet</a> consectetur', 10, '<a href="x" title="y">Loremipsum...</a>'),
			'element opened before the space'              => array('<p>Lorem <b>ipsum dolor</b>sitamet consectetur</p>', 17, '<p>Lorem <b>ipsum...</b></p>'),
			'element whose name holds a void name'         => array('<p>Lorem <abbr title="x">ipsum do</abbr>lorsitamet</p>', 17, '<p>Lorem <abbr title="x">ipsum...</abbr></p>'),
		);
	}

	/**
	 * An element is void only by its whole name, and a closing tag in another letter case still closes it ({@see e_parse::html_truncate()}).
	 *
	 * @dataProvider elementsCutInExactMode
	 */
	public function testHtmlTruncateReadsWholeElementNamesInAnyLetterCase($input, $length, $expected)
	{
		self::assertSame($expected, $this->tp->html_truncate($input, $length, '...'));
	}

	public function elementsCutInExactMode()
	{
		return array(
			'abbr is not br'                => array('<p><abbr title="t">Lorem ipsum</abbr> dolor</p>', 5, '<p><abbr title="t">Lorem...</abbr></p>'),
			'textarea is not area'          => array('<textarea>Lorem ipsum</textarea> dolor', 5, '<textarea>Lorem...</textarea>'),
			'wbr is void'                   => array('<p>Lorem<wbr>ipsum dolor</p>', 8, '<p>Lorem<wbr>ips...</p>'),
			'closer in another letter case' => array('<p><b>Lorem</B> ipsum dolor</p>', 8, '<p><b>Lorem</B> ip...</p>'),
			'opener in another letter case' => array('<P>Lorem ipsum</p> dolor sit amet', 14, '<P>Lorem ipsum</p> do...'),
		);
	}

	public function testReplaceConstants()
	{
		$tests = array(
			0 => array(
				'path'  => '{e_BASE}news',
				'type'  => 'abs',
				'match' => e_HTTP,
			),
			1 => array(
				'path'  => '{e_BASE}news.php',
				'type'  => 'full',
				'match' => 'https://localhost/e107/news.php',
			),
			2 => array(
				'path'  => '{e_PLUGIN}news/index.php',
				'type'  => null,
				'match' => 'e107_plugins/news/index.php',
			),
			3 => array(
				'path'  => '{e_DOWNLOAD}x.zip',
				'type'  => null,
				'match' => e_DOWNLOAD.'x.zip',
			),
			4 => array(
				'path'  => '{e_HANDLER}e_parse_class.php',
				'type'  => null,
				'match' => e_HANDLER.'e_parse_class.php',
			),
		);


		foreach ($tests as $var)
		{
			$actual = $this->tp->replaceConstants($var['path'], $var['type']);
			self::assertStringContainsString($var['match'], $actual);
		}

	}

	public function testHtmlwrapKeepsATagWhoseAttributeQuoteIsNeverClosed()
	{
		$tag = '<a href="' . str_repeat('a', 40) . '>';

		self::assertStringContainsString($tag, $this->tp->htmlwrap($tag . ' tail', 20),
			'htmlwrap() ends a tag at the first > and leaves it alone, where makeClickable() reads the '
			. 'quotes and keeps scanning. The two splitters cannot be shared: the stricter one makes this '
			. 'a run of text and writes a break character into the attribute.');
	}

	public function testToRss()
	{
		/*	if(PHP_VERSION_ID <  71000 )
			{
				$this->markTestSkipped("testToRSS() skipped. Requires a healthy libxml installation");
				return null;
			}*/

		$tests = array(
			'[html]<pre class=&quot;prettyprint linenums&quot; style=&quot;unicode-bidi: embed; direction: ltr;&quot;>&lt;/p&gt;&lt;p&gt;&lt;core name=&quot;e_jslib_plugin&quot;&gt;&lt;![CDATA[Array]]&gt;&lt;/core&gt;&lt;/p&gt;&lt;p&gt;&lt;core name=&quot;e_jslib_theme&quot;&gt;&lt;![CDATA[Array]]&gt;&lt;/core&gt;</pre>[/html]',
			'<div class="something">One & Two < and > " or \'</div>',
		);

		foreach ($tests as $html)
		{

			$result = $this->tp->toRss($html, true);
			$valid = $this->isValidXML($result);

			self::assertTrue($valid);
		}


		// Test with $tags = false;
		$html = '<div class="something">One & Two < and > " or \'</div>';
		$result = $this->tp->toRss($html);
		self::assertSame("One &amp; Two &lt; and &gt; \" or '", $result);
		$valid = $this->isValidXML('<tag>' . $result . '</tag>');
		self::assertTrue($valid);


	}

	/**
	 * With no WYSIWYG editor on the page, toForm() decodes a stored %3C, %3E or %27 to its entity, so it comes out as text, and leaves a stored ' as it is.
	 */
	public function testToFormKeepsPercentEscapedMarkupAsText()
	{
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$result = $this->tp->toForm('Look %3C/textarea%3E%3cimg src=x%3E %27q%27 it\'s <b> a+b');
		}
		finally
		{
			e107::wysiwyg($editor);
		}

		self::assertSame('Look &lt;/textarea&gt;&lt;img src=x&gt; &#039;q&#039; it\'s &lt;b&gt; a+b', $result);
	}

	/**
	 * With no WYSIWYG editor on the page, toForm() keeps the percent escapes of text stored as HTML, in its addresses and in its text.
	 */
	public function testToFormKeepsThePercentEscapesOfTextStoredAsHtml()
	{
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$result = $this->tp->toForm('[html]<p><a href=&quot;/a?b=%22c%22&amp;d=%26quot;&quot;>%3Cb%3E 100%25</a></p>[/html]');
		}
		finally
		{
			e107::wysiwyg($editor);
		}

		self::assertSame('[html]&lt;p&gt;&lt;a href="/a?b=%22c%22&amp;amp;d=%26quot;"&gt;%3Cb%3E 100%25&lt;/a&gt;&lt;/p&gt;[/html]', $result);
	}

	/**
	 * @return array[] HTML, and what a browser reads in it: a tag with its attributes, an end tag, a comment
	 */
	public function htmlWithMarkup()
	{
		return array(
			array('5 < 6 & 7 > 6', array()),
			array("<P Class=\"a > b\"\nhidden width=50 title='x'>Text</P >", array('p Class="a > b" hidden width=50 title=\'x\'', '/p')),
			array('<!-- a > b --!><b>x</b><!--><i>', array('<!-- a > b --!>', 'b', '/b', '<!-->', 'i')),
			array('<?x a><b></ c><br/>', array('<?x a>', 'b', '</ c>', 'br')),
			array('<noscript><p>x</p></noscript><img src="a.png', array('noscript', 'img src="a.png')),
		);
	}

	/**
	 * @dataProvider htmlWithMarkup
	 */
	public function testMarkupInReadsWhatABrowserReads($html, $expected)
	{
		$read = array();

		foreach($this->tp->markupIn($html) as $markup)
		{
			$text = $markup['tag'].$markup['comment'];

			foreach($markup['attributes'] as $attribute)
			{
				$text .= ' '.$attribute[0].($attribute[1] === '' ? '' : '='.$attribute[1]);
			}

			$read[] = $text;
			self::assertSame('<', $html[$markup['at']]);
			self::assertContains((string) substr($html, $markup['at'] + $markup['length'] - 1, 1), array('>', 'g'));
		}

		self::assertSame($expected, $read);
	}

	/**
	 * What toDB() stored as HTML reads back as its author wrote it, quotes, backslashes and a quote entity inside an attribute included.
	 */
	public function testHtmlAsWrittenReadsBackWhatToDbStoredAsHtml()
	{
		$written = '[html]<p><a href="/a" title="it\'s &quot;quoted&quot;">a\\b</a></p>[/html]';

		self::assertSame($written, $this->tp->htmlAsWritten($this->tp->toDBWithoutScript($written)));
	}

	/**
	 * parseBBCodes() expands a bbcode inside an attribute value encoded for that attribute, so the tag gains no attribute.
	 */
	public function testParseBBCodesKeepsABbcodeInsideAnAttributeValueInThatValue()
	{
		$html = new DOMDocument();
		$html->loadHTML('<body>'.$this->tp->parseBBCodes('<a href="#" title="[url=http://a.test/]x[/url] y">t</a>', '').'</body>');
		$names = array();

		foreach($html->getElementsByTagName('a')->item(0)->attributes as $attribute)
		{
			$names[] = $attribute->nodeName;
		}

		self::assertSame(array('href', 'title'), $names);
	}

	/**
	 * toDB() leaves no [html] marker in a member's text, however deeply nested.
	 */
	public function testToDBLeavesNoHtmlMarkerInAMembersText()
	{
		$config = e107::getConfig();
		$postHtml = $config->get('post_html');
		$config->set('post_html', e_UC_NOBODY);

		try
		{
			$stored = $this->tp->toDB('[[html]html]&lt;b&gt;bold&lt;/b&gt;[[/html]/html] and '.str_repeat('[', 300).str_repeat('html]', 300));
		}
		finally
		{
			$config->set('post_html', $postHtml);
		}

		self::assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $stored);
		self::assertStringNotContainsString('[html]', $stored);
		self::assertStringNotContainsString('[/html]', $stored);
	}

	/**
	 * toEmail() restores an administrator's stored attribute quotes but adds no element and no attribute to a member's text.
	 */
	public function testToEmailAddsNoElementOrAttribute()
	{
		$result = $this->tp->toEmail('[html]<!-- it\'s --><!--&#45;><b>x</b>--><p class=&quot;x&quot;>&lt;img src=x onerror=alert(1)&gt; &#60;b&#62; &#x3C;i&#x3E; &amp; &copy;</p><a href="http://x&quot; onmouseover=&quot;alert(1)">y</a>[/html]');

		self::assertSame('<!-- it\'s --><!--&#45;><b>x</b>--><p class="x">&lt;img src=x onerror=alert(1)&gt; &#60;b&#62; &#x3C;i&#x3E; & ©</p><a href="http://x&quot; onmouseover=&quot;alert(1)">y</a>', $result);
	}

	/**
	 * toEmail() restores both kinds of stored attribute quote, so a value keeps the delimiters it was cleaned with.
	 */
	public function testToEmailRestoresAnAttributeDelimitedByApostrophes()
	{
		$stored = '<p title=&#039;x&quot; data-x=1 y&#039; class=&quot;it&#039;s&quot;>it&#039;s</p>';

		self::assertSame('<p title=\'x" data-x=1 y\' class="it\'s">it\'s</p>', $this->tp->toEmail($stored));
		self::assertSame("<p title='it&#039;s'>x</p>", $this->tp->toEmail("<p title='it&#039;s'>x</p>"));
	}

	/**
	 * @return array
	 */
	public function markupHoldingAnHtmlMarker()
	{
		return array(
			'end of a comment'       => array('<!-- -%s-> <b>x</b> -->'),
			'end of a comment, >'    => array('<!-- --%s> <b>x</b> -->'),
			'end of a comment, !'    => array('<!-- --%s!> <b>x</b> -->'),
			'an address'             => array('<a href=&quot;java%sscript:x&quot;>s</a>'),
			'an address, after tab'  => array("<a href=&quot;java\t%s\nscript:x&quot;>s</a>"),
			'after a raw bracket'    => array('<a title=&quot;>&quot; href=&quot;java%sscript:x&quot;>s</a>'),
			'an end tag'             => array('<iframe></i%sframe><b>x</b></iframe>'),
			'an end tag, last'       => array('<iframe></iframe%s ><b>x</b></iframe>'),
			'an end tag, before <'   => array('<iframe></iframe%s <b>x</b></iframe>'),
			'a start tag'            => array('<p>x</p> <%sb>x'),
			'an attribute name'      => array('<b data%s-x=&quot;y&quot;>x</b>'),
			'a name after a value'   => array("<b title='a>b'da%sta-x='1'>x</b>"),
			'the same, an address'   => array("<a title='a>b'hr%sef='x'>x</a>"),
		);
	}

	/**
	 * @dataProvider markupHoldingAnHtmlMarker
	 * @param string $html
	 */
	public function testToEmailTakesNoHtmlMarkerOutOfMarkup($html)
	{
		foreach (array('[html]', '[/html]', '[html][/html]', '[[html]html]') as $marker)
		{
			$mailed = $this->tp->toEmail(sprintf($html, $marker), false, 'rawtext');
			$expected = str_replace('&quot;', '"', sprintf($html, $marker));

			self::assertSame($expected, $mailed);
			self::assertSame($expected, $this->tp->toEmail($mailed, false, 'rawtext'), 'mailed again, as a queued mail is');
		}
	}

	/**
	 * @return array
	 */
	public function mailsHoldingHtmlMarkers()
	{
		return array(
			'around markup'         => array('[html]<p>Hello</p>[/html]', '<p>Hello</p>'),
			'around text'           => array('[html]Hello[/html]', 'Hello'),
			'in a template'         => array("<html><body><div>[html]<p>Hello</p>[/html]</div>\n</body></html>", "<html><body><div><p>Hello</p></div>\n</body></html>"),
			'text in a template'    => array('<td>[html]Hello world[/html]</td>', '<td>Hello world</td>'),
			'on lines of their own' => array("<td>\n[html]Hello world[/html]\n</td>", "<td>\nHello world\n</td>"),
			'after a greeting'      => array('Hi John, [html]Hello[/html]<br />', 'Hi John, Hello<br />'),
			'before more text'      => array('Hi John,<br />[html]<p>Hello</p>[/html]To find out more', 'Hi John,<br /><p>Hello</p>To find out more'),
			'one after another'     => array('[html][html]<p>Hello</p>[/html][/html] ', '<p>Hello</p> '),
			'text before more text' => array('<div>Hi John, [html]It is here[/html]To find out more</div>', '<div>Hi John, It is hereTo find out more</div>'),
			'after an apostrophe'   => array("<div>Hi John, [html]It's here[/html]To find out more</div>", "<div>Hi John, It's here[/html]To find out more</div>"),
			'an apostrophe, a tag'  => array("<div>Hi John, [html]It's here[/html]<br />To find out more</div>", "<div>Hi John, It's here<br />To find out more</div>"),
			'two blocks'            => array("<p>a</p>[/html]\n[html]Hello[/html]\n\n[html]World[/html]", "<p>a</p>\nHello\n\nWorld"),
			'one word on its line'  => array("<td>[html]Hello![/html]\n</td>", "<td>Hello!\n</td>"),
			'after a quoted word'   => array("<td>[html]He said \"no\" to me[/html]\n</td>", "<td>He said \"no\" to me\n</td>"),
		);
	}

	/**
	 * @dataProvider mailsHoldingHtmlMarkers
	 * @param string $html
	 * @param string $mailed
	 */
	public function testToEmailTakesOutTheHtmlMarkersAroundAMail($html, $mailed)
	{
		self::assertSame($mailed, $this->tp->toEmail($html, false, 'rawtext'));
	}

	/**
	 * @return array
	 */
	public function commentsOfAMail()
	{
		return array(
			'for Outlook'            => array('<!--[if mso]><p>a</p><![endif]-->'),
			'for others, its start'  => array('<!--[if !mso]><!-->'),
			'for others, its end'    => array('<!--<![endif]-->'),
			'with a space at its end' => array('<!--[if mso]><p>a</p><![endif] -->'),
			'a tag at its end'       => array('<!-- a <b-->'),
			'only a tag'             => array('<!--<b-->'),
			'a second start'         => array('<!-- a <!--->'),
			'a marked start'         => array('<!--!> &#97; -->'),
			'a longer start'         => array('<!---!> &#97; -->'),
			'a value without its end' => array('<!-- <b title="a -->'),
			'a noscript in it'       => array('<!--[if mso]><noscript><xml></xml></noscript><![endif]-->'),
			'an iframe in it'        => array('<!-- <iframe src="/a"></iframe> -->'),
			'an end tag after its element' => array('<noscript><p>a</p></noscript><!-- </noscript> -->'),
			'a start tag in its element' => array('<noscript><!-- <noscript> --></noscript>'),
			'one in a noscript'      => array('<noscript><!-- <b>a</b> --></noscript>'),
			'one in a style'         => array('<style><!-- a { color: red } --></style>'),
			'text in an iframe'      => array('<iframe src="/a"><p>a</p></iframe>'),
			'a plain one'            => array('<!-- &#97; -->'),
			'an empty one'           => array('<!---->'),
		);
	}

	/**
	 * @dataProvider commentsOfAMail
	 * @param string $comment
	 */
	public function testToEmailRestoresTheEntitiesBehindAComment($comment)
	{
		$stored = '<p class=&quot;a&quot;>&quot;a&quot;</p>' . $comment . '<a href=&quot;/b&quot; title=&#039;c&#039;>&quot;d&quot; &#101;</a><x--f&#32;g>';
		$mailed = '<p class="a">"a"</p>' . $comment . '<a href="/b" title=\'c\'>"d" e</a><x--f&#32;g>';

		self::assertSame($mailed, $this->tp->toEmail($stored, false, 'rawtext'));
		self::assertSame($mailed, $this->tp->toEmail($stored));
	}

	/**
	 * @dataProvider commentsOfAMail
	 * @param string $comment
	 */
	public function testToRssRestoresTheQuotesOfAnAttributeBehindAComment($comment)
	{
		$stored = '<p>a</p>' . $comment . '<b title=&quot;c d&quot;>e</b><i title=&quot;f&#039;s&quot; class=&quot;g&quot;>h</i>';

		self::assertStringEndsWith('<b title="c d">e</b><i title="f\'s" class="g">h</i>]]>', $this->tp->toRss($stored, true));
	}

	public function testToEmailRestoresOnlyTheQuotesOfAComment()
	{
		$stored = '<b></b><!--[if mso]><a href=&quot;/?a&amp;b&quot; title=&#039;c&#039;>&#45;&#45;&gt; &lt;i&gt; &amp;amp; &quot;</a><![endif]-->';
		$mailed = '<b></b><!--[if mso]><a href="/?a&amp;b" title=\'c\'>&#45;&#45;&gt; &lt;i&gt; &amp;amp; "</a><![endif]-->';

		self::assertSame($mailed, $this->tp->toEmail($stored, false, 'rawtext'));
		self::assertSame('<b></b>', $this->tp->toEmail(substr($stored, 0, -3), false, 'rawtext'), 'a comment without an end');
	}

	public function testToEmailKeepsTheQuotesInAValueOfAComment()
	{
		$mailed = '<b></b><!--[if mso]><p style="font-family: &quot;a b&quot;, c" title=\'&#039;\'>d</p><![endif]--><i title="&quot;">e</i>';
		$stored = '<b></b><!--[if mso]><p style=&quot;font-family: &amp;quot;a b&amp;quot;, c&quot; title=&#039;&amp;#039;&#039;>d</p><![endif]--><i title=&quot;&amp;quot;&quot;>e</i>';

		self::assertSame($mailed, $this->tp->toEmail($mailed, false, 'rawtext'));
		self::assertSame($mailed, $this->tp->toEmail($stored, false, 'rawtext'));
	}

	/**
	 * @return array the first tag as stored, and as sent
	 */
	public function valuesWithAnAngleBracket()
	{
		return array(
			'a word at its end'          => array('<a href=&quot;/<b&quot;>c</a>', '<a href="/<b">c</a>'),
			'nothing behind it'          => array('<a title=&quot;<&quot;>c</a>', '<a title="<">c</a>'),
			'between apostrophes'        => array('<a href=&#039;/<b&#039;>c</a>', '<a href=\'/<b\'>c</a>'),
			'nothing, apostrophes'       => array('<a title=&#039;<&#039;>c</a>', '<a title=\'<\'>c</a>'),
			'an end tag'                 => array('<a href=&quot;/</b&quot;>c</a>', '<a href="/</b">c</a>'),
			'an exclamation mark'        => array('<a href=&quot;/<!&quot;>c</a>', '<a href="/<!">c</a>'),
			'another value behind it'    => array('<a href=&quot;/<b&quot; class=&quot;d e&quot;>c</a>', '<a href="/<b" class="d e">c</a>'),
			'as version 0.6 stored it'   => array('<a href=&#39;/a&#39; title=&#39;d e&#39;>c</a>', '<a href=\'/a\' title=\'d e\'>c</a>'),
			'other entities in the word' => array('<a href=&quot;/<b&#32;&amp;c&quot;>c</a>', '<a href="/<b&#32;&amp;c">c</a>'),
			'in a block for Outlook'     => array('<!--[if mso]><a href=&quot;/<b&quot;>c</a><![endif]-->', '<!--[if mso]><a href="/<b">c</a><![endif]-->'),
		);
	}

	/**
	 * @dataProvider valuesWithAnAngleBracket
	 * @param string $stored
	 * @param string $sent
	 */
	public function testAMailAndAFeedEndAValueAtItsQuote($stored, $sent)
	{
		$next = '<b title="f g" class=\'h\'>i</b>';
		$storedNext = '<b title=&quot;f g&quot; class=&#039;h&#039;>i</b>';

		self::assertSame('<p>a</p>' . $sent . $next, $this->tp->toEmail('<p>a</p>' . $stored . $storedNext, false, 'rawtext'));
		self::assertStringEndsWith($next . ']]>', $this->tp->toRss('<p>a</p>' . $stored . $storedNext, true));
	}

	public function testToEmailKeepsAQuoteThatBelongsToAValue()
	{
		$mailed = '<a title="<b&quot;c&#039;" class=\'<b&#039;\'>d</a>';

		self::assertSame($mailed, $this->tp->toEmail($mailed, false, 'rawtext'));
		self::assertSame('<b title="5&#34; &#x22; &#x27;">&#34;b&#x22;</b>', $this->tp->toEmail('<b title=&quot;5&#34; &#x22; &#x27;&quot;>&#34;b&#x22;</b>', false, 'rawtext'));
	}

	public function testToEmailMakesNoTagAndNoCommentOfAnEntity()
	{
		$mailed = '<p>a</p><&#98; title="b">c<!&#45;&#45;d>e';

		self::assertSame($mailed, $this->tp->toEmail($mailed, false, 'rawtext'));
	}

	/**
	 * @return array the text as stored, and as sent
	 */
	public function textsReadInTwoWays()
	{
		return array(
			'a comment in a value'            => array('<a href=&quot;<!--<&quot;><i title=b>-->&quot;>c</a>', '<a href="&lt;!--&lt;"><i title="b">--&#62;"&#62;c</i></a>'),
			'a comment with a word'           => array('<a href=&quot;<!--<b&quot;><i title=b>-->&quot;>c</a>', '<a href="&lt;!--&lt;b"><i title="b">--&#62;"&#62;c</i></a>'),
			'a noscript that ends in a value' => array('<noscript><a title=&quot;</noscript><i title=b>&quot;>c</a></noscript>', '<noscript><a title="&lt;/noscript&#62;&lt;i title=b&#62;">c</a></noscript>'),
			'a comment that ends at once'     => array('<!--><i title=&quot;b&quot;>c</i>', '<!--&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;-->'),
			'the same with another hyphen'    => array('<!---><i title=&quot;b&quot;>c</i>--><b>d</b>', '<!---&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;--><b>d</b>'),
			'a comment in a noscript'         => array('<noscript><!-- a </noscript><i title=&quot;b&quot;>c</i> --></noscript>', '<noscript><!-- a &lt;/noscript&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62; --></noscript>'),
			'the same with a space'           => array('<NoScript class=&quot;d&quot;><!-- a </noscript ><i title=&quot;b&quot;>c</i> --></NoScript>', '<NoScript class="d"><!-- a &lt;/noscript &#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62; --></NoScript>'),
			'a value in an iframe'            => array('<iframe><a title=&quot;</iframe><i title=b>&quot;>c</a></iframe>', '<iframe>&lt;a title=&quot;&lt;/iframe&#62;&lt;i title=b&#62;&quot;&#62;c&lt;/a&#62;&lt;/iframe&#62;</iframe></noscript>'),
			'behind a style'                  => array('<style>/* <!-- */</style><!--><i title=&quot;b&quot;>c</i>--><b>d</b>', '<style>/* <!-- */</style><!--&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;--><b>d</b>'),
			'a comment with a marked end'     => array('<!-- a --!><i title=&quot;b&quot;>c</i>--><b>d</b>', '<!-- a --!&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;--><b>d</b>'),
		);
	}

	/**
	 * @dataProvider textsReadInTwoWays
	 * @param string $stored
	 * @param string $sent
	 */
	public function testAMailAndAFeedReadATextAsThePageDoes($stored, $sent)
	{
		self::assertSame('<p>a</p>' . $sent, $this->tp->toEmail('<p>a</p>' . $stored));
		self::assertSame('<![CDATA[<p>a</p>' . $this->tp->ampEncode($sent) . ']]>', $this->tp->toRss('<p>a</p>' . $stored, true));
	}

	/**
	 * @dataProvider textsReadInTwoWays
	 * @param string $stored
	 */
	public function testAMailsTextReadTwiceIsTheSameAsReadOnce($stored)
	{
		$once = $this->tp->inOneReading($stored, true);

		self::assertNotSame($stored, $once);
		self::assertSame($once, $this->tp->inOneReading($once, true));

		$sent = $this->tp->toEmail($stored);

		self::assertSame($sent, $this->tp->inOneReading($sent, true));
	}

	/**
	 * @return array the text as stored, and as sent
	 */
	public function textsWithACodeInAnEnd()
	{
		$tail = '<i title=&quot;b&quot;>c</i>';
		$sent = '&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;';

		return array(
			'behind the start of a comment' => array('<!--{e_CORE}>' . $tail . '-->', '<!--&#123;e_CORE}&#62;' . $sent . '-->'),
			'behind one more hyphen'        => array('<!---{e_SYSTEM}>' . $tail . '-->', '<!---&#123;e_SYSTEM}&#62;' . $sent . '-->'),
			'in the end of a comment'       => array('<!-- a -{e_HANDLER}->' . $tail . '-->', '<!-- a -&#123;e_HANDLER}-&#62;' . $sent . '-->'),
			'in a marked end'               => array('<!-- a --{e_CORE}!>' . $tail . '-->', '<!-- a --&#123;e_CORE}!&#62;' . $sent . '-->'),
			'two in a row'                  => array('<!-- a -{e_CORE}{e_SYSTEM}->' . $tail . '-->', '<!-- a -&#123;e_CORE}&#123;e_SYSTEM}-&#62;' . $sent . '-->'),
			'one in another'                => array('<!-- a -{e_{e_CORE}CORE}->' . $tail . '-->', '<!-- a -&#123;e_&#123;e_CORE}CORE}-&#62;' . $sent . '-->'),
			'in the end of an iframe'       => array('<iframe><{e_CORE}/iframe>' . $tail . '</iframe>', '<iframe>&lt;{e_CORE}/iframe&#62;' . $sent . '</iframe>'),
			'in the end of a noscript'      => array('<noscript><!-- </no{e_CORE}script>' . $tail . ' --></noscript>', '<noscript><!-- &lt;/no&#123;e_CORE}script&#62;' . $sent . ' --></noscript>'),
			'a bbcode marker in an iframe'  => array('<iframe><<!-- bbcode-html-end -->/iframe>' . $tail . '</iframe>', '<iframe>&lt;<!-- bbcode-html-end -->/iframe&#62;' . $sent . '</iframe>'),
			'html before a bbcode marker'   => array('<iframe><[html]<!-- bbcode-html-end -->/iframe>' . $tail . '</iframe>', '<iframe>&lt;[html]<!-- bbcode-html-end -->/iframe&#62;' . $sent . '</iframe>'),
			'a bbcode marker in a comment'  => array('<!-- a <!-- bbcode-html-end --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!-- bbcode-html-end --><p title="b">c</p>'),
			'a marker with a constant in it' => array('<!-- a <!-- bbcode{e_CORE}-html-start --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!-- bbcode&#123;e_CORE}-html-start --><p title="b">c</p>'),
			'a constant in its start'       => array('<!-- a <!{e_CORE}-- bbcode-html-end --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!&#123;e_CORE}-- bbcode-html-end --><p title="b">c</p>'),
			'a constant in its name'        => array('<!-- a <!-- bb{e_CORE}code-html-end --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!-- bb&#123;e_CORE}code-html-end --><p title="b">c</p>'),
			'a code in its name'            => array('<!-- a <!-- bb|X|code-html-end --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!-- bb|X|code-html-end --><p title="b">c</p>'),
			'the other marker'              => array('<!-- a <!-- bbcode-html-start --><p title=&quot;b&quot;>c</p>', '<!-- a &lt;!-- bbcode-html-start --><p title="b">c</p>'),
		);
	}

	/**
	 * @dataProvider textsWithACodeInAnEnd
	 * @param string $stored
	 * @param string $sent
	 */
	public function testAMailAndAFeedShowACodeInAnEndAsThePageDoes($stored, $sent)
	{
		$feed = $this->tp->ampEncode(str_replace('<!-- bbcode-html-end -->', '', $sent));

		self::assertSame('<p>a</p>' . $sent, $this->tp->toEmail('<p>a</p>' . $stored));
		self::assertSame('<![CDATA[<p>a</p>' . $feed . ']]>', $this->tp->toRss('<p>a</p>' . $stored, true));
		self::assertSame($stored, $this->tp->inOneReading($stored, true));
	}

	public function testAMailKeepsTheCodesOfAComment()
	{
		foreach (array('<style>@media a { td { b: c } }</style><a href="|LINK|">{X: y=z} - |NAME|</a> -', '|NAME|', '<!-- ', '<td width="{X}">a < b', 'a << b <{X} c', '<img src="data:image/png;base64,' . str_repeat('a', 1200000) . '">') as $text)
		{
			$outlook = '<!--[if mso]>' . $text . '<![endif]-->';

			self::assertSame($outlook, $this->tp->inOneReading($outlook, true, true));
		}

		self::assertSame('<!--{X}-->', $this->tp->inOneReading('<!--{X}-->', true, true));
		self::assertSame('<!--[if mso]><img src="' . SITEURLBASE . e_IMAGE_ABS . 'a.png"><![endif]-->', $this->tp->toEmail('<!--[if mso]><img src="{e_IMAGE}a.png"><![endif]-->'));
	}

	public function testACommentInAMailEndsNoElementAroundIt()
	{
		foreach (array('noembed', 'noframes', 'noscript', 'textarea', 'title', 'xmp') as $name)
		{
			foreach (array('>', ' >', '/>', "\n>") as $end)
			{
				$comment = '<!-- a </' . $name . $end . '<b>c</b> -->';
				$inert = '<!-- a &lt;/' . $name . str_replace('>', '&#62;', $end) . '&lt;b&#62;c&lt;/b&#62; -->';

				self::assertSame("<$name>$inert</$name>", $this->tp->inOneReading("<$name>$comment</$name>", true));
				self::assertSame("<p>$comment</p>", $this->tp->inOneReading("<p>$comment</p>", true));
				self::assertSame("<$name></$name>$comment", $this->tp->inOneReading("<$name></$name>$comment", true));
			}

			self::assertSame("<$name><!-- </{$name}s> --></$name>", $this->tp->inOneReading("<$name><!-- </{$name}s> --></$name>", true));
			self::assertSame("<$name><iframe>&lt;/$name&#62;&lt;b&#62;c&lt;/b&#62;</iframe></$name>", $this->tp->inOneReading("<$name><iframe></$name><b>c</b></iframe></$name>", true));
		}
	}

	public function testATypedEndOfAnElementLeavesTheCommentsOfAMail()
	{
		foreach (array('<p><!-- a </> </ b> </x> --></p>', '<iframe><noscript></iframe><!-- </noscript><b>a</b> -->', '<XMP></xmp><!-- </xmp> -->') as $html)
		{
			self::assertSame($html, $this->tp->inOneReading($html, true));
		}

		self::assertSame('<XMP><!-- &lt;/xmp&#62; --></XMP>', $this->tp->inOneReading('<XMP><!-- </xmp> --></XMP>', true));
		self::assertSame('<xmp><!-- &lt;/XMP&#62; --></xmp>', $this->tp->inOneReading('<xmp><!-- </XMP> --></xmp>', true));

		$stored = '<noscript>a &lt;/noscript </noscript><!--[if mso]><p>a</p><![endif]-->--!&#62;';

		self::assertSame($stored, $this->tp->toEmail($stored));
	}

	public function testAnAngleBracketBeforeACodeInAValueMattersOnlyWhereCodesFollow()
	{
		foreach (array('|X|', '<!-- bbcode-html-end -->') as $code)
		{
			$html = '<noscript>a</noscript><p title="b <' . $code . ' c">d</p>';

			self::assertSame($html, $this->tp->inOneReading($html));
			self::assertSame($html, $this->tp->inOneReading($html, true));
			self::assertStringContainsString('&lt;', $this->tp->inOneReading($html, true, true));
		}
	}

	public function testATextWithALineBreakInTheEndTagOfAnIframeIsShownAsItIsSavedNow()
	{
		$iframe = '<p>a</p><iframe src=&quot;https://e107.org/&quot;>';
		$shown = '<p>a</p><iframe src="https://e107.org/"></iframe><p>b <b>c</b></p>';

		foreach (array("</iframe\n>", "</iframe\n\n>", "</IFRAME\n>") as $end)
		{
			foreach (array('', '</iframe>') as $last)
			{
				$stored = $iframe . $end . '<p>b <b d=&quot;e&quot;>c</b></p>' . $last;

				self::assertSame($shown, $this->tp->toHTML($stored, true, 'BODY'));
				self::assertSame($shown, $this->tp->toEmail($stored));
				self::assertSame('<![CDATA[' . $shown . ']]>', $this->tp->toRss($stored, true));
			}
		}

		$stored = $iframe . "</iframe ><p>b <b d=&quot;e&quot;>c</b>\n</p>";

		self::assertSame(str_replace('&quot;', '"', $stored), $this->tp->toEmail($stored));
	}

	public function testATextWithACommentLeftOpenInAnIframeIsShownAsItIsSavedNow()
	{
		$stored = '<p>a</p><iframe src=&quot;https://e107.org/&quot;><!-- %s</iframe><p>b <b d=&quot;e&quot;>c</b> <a href=&quot;/f&quot;>g</a></p>';
		$shown = '<p>a</p><iframe src="https://e107.org/"><!-- %s</iframe><p>b <b%s>c</b> <a href="/f">g</a></p>';
		$tests = array(
			'x'     => sprintf($shown, 'x-->', ''),
			'x -->' => sprintf($shown, 'x -->', ' d="e"'),
		);

		foreach ($tests as $comment => $expected)
		{
			$text = sprintf($stored, $comment);

			self::assertSame($expected, $this->tp->toHTML($text, true, 'BODY'));
			self::assertSame($expected, $this->tp->toEmail($text));
			self::assertSame('<![CDATA[' . $expected . ']]>', $this->tp->toRss($text, true));
		}
	}

	public function testAMailReadsATagWithAnEncodedBracketAsAMailProgramDoes()
	{
		$text = '<p title=&quot;a&quot;/b&quot;&gt;c=&quot;><!-- <b d=&quot;e&quot;>f</b> --></p><p>g</p>';

		self::assertSame('<p title="a"/b">c="><!-- &lt;b d=&quot;e&quot;&#62;f&lt;/b&#62; --></p><p>g</p>', $this->tp->toHTML($text, true, 'BODY'));

		foreach (array($text, str_replace('/b&quot;&gt;', '/onerror&quot;', $text)) as $stored)
		{
			foreach (array($this->tp->toEmail($stored), $this->tp->toRss($stored, true)) as $sent)
			{
				self::assertStringContainsString('<p>g</p>', $sent);
				self::assertStringNotContainsString('<b d=', $sent);
				self::assertStringNotContainsString('c=', $sent);
			}
		}

		$link = '<!-- a --><a href=?b=1&gt;2 title=c>d</a>';

		self::assertSame($link, $this->tp->toEmail($link));
	}

	public function testATagWithAnIframeInAValueIsShownAsItIsSavedNow()
	{
		$stored = '<p>a</p><a href=&quot;/b?<iframe>&quot; onclick=&quot;c()&quot;>d</a><p>e <a href=&quot;/f&quot;>g</a></p>';
		$shown = '<p>a</p><a href="/b?&lt;iframe&#62;">d</a><p>e <a href="/f">g</a></p>';

		self::assertSame($shown, $this->tp->toHTML($stored, true, 'BODY'));
		self::assertSame($shown, $this->tp->toEmail($stored));
		self::assertStringContainsString('<p>e <a href="/f">g</a></p>', $this->tp->toRss($stored, true));
	}

	public function testABracketInAValueStaysTheSameToAReader()
	{
		$tests = array(
			'<img src=&quot;/a?b=<iframe>&quot;><p>c</p>' => array('<img src="/a?b=<iframe>"><p>c</p>', 'c'),
			'<a data-b=&quot;<iframe src=&#039;/c&#039;></iframe>&quot; onclick=&quot;d()&quot;>e</a>' => array('<a data-b="<iframe src=\'/c\'></iframe>" onclick="d()">e</a>', 'e'),
			'<iframe src=&quot;/a?b=c>d&quot; title=&quot;e > f&quot;><!-- g --></iframe><p title=&quot;h&quot;>i &gt; &quot;j&quot;</p>' => array('<iframe src="/a?b=c>d" title="e > f"><!-- g --></iframe><p title="h">i > "j"</p>', 'i > "j"'),
		);

		foreach ($tests as $stored => $expected)
		{
			$sent = str_replace('i > "j"', 'i &gt; "j"', $expected[0]);

			self::assertSame($this->elementsRead($expected[0]), $this->elementsRead($this->tp->toHTML($stored, true, 'BODY')));
			self::assertSame($expected[1], $this->tp->toText($stored));
			self::assertSame($sent, $this->tp->toEmail($stored));
			self::assertSame('<![CDATA[' . str_replace('&gt;', '&amp;gt;', $sent) . ']]>', $this->tp->toRss($stored, true));
		}
	}

	public function testAnEndTagInCapitalsEndsAnIframeWhateverTheLocale()
	{
		$stored = "<p>a</p><iframe></IFRAME\n><b d=&quot;e&quot;>c</b></iframe>";
		$read = function() use ($stored)
		{
			return array($this->tp->toHTML($stored, true, 'BODY'), $this->tp->toEmail($stored), $this->tp->toRss($stored, true));
		};
		$read();
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$shown = $read();
		}
		finally
		{
			$restore();
		}

		foreach ($shown as $html)
		{
			self::assertStringContainsString('<p>a</p><iframe>', $html);
			self::assertStringNotContainsString('<b d=', $html);
		}
	}

	/**
	 * @return array[] stored texts with a name in capitals
	 */
	public function namesInCapitals()
	{
		return array(
			'entities in a tag'          => array('<p>a</p></B&#32;></I&#10;><I&#9;>b'),
			'an address over two lines'  => array("<a href=&quot;JAVASCRI\nPT:b&quot;>c</a>"),
			'the name of an address'     => array("<form ACTION=&quot;java\nscript:b&quot;>c</form>"),
			'an iframe'                  => array('<IFRAME><b>c</b></IFRAME>'),
			'an iframe over two lines'   => array("<iframe src=&quot;/b&quot;></IFRAME\n><p>c</p>"),
			'an iframe in a noscript'    => array('<noscript><IFRAME></noscript><b>c</b></IFRAME></noscript>'),
			'a comment in a noscript'    => array('<NOSCRIPT><!-- </NOSCRIPT><b>c</b> --></NOSCRIPT>'),
			'a noscript'                 => array('<NOSCRIPT><p title=&quot;</NOSCRIPT><b>c</b>&quot;>d</p></NOSCRIPT>'),
			'a comment in a title'       => array('<TITLE><!-- </TITLE><b>c</b> --></TITLE>'),
			'a comment in a value'       => array('<I title=&quot;<!-- b&quot;>c</I> -->'),
			'a bbcode in a value'        => array('<I title=&quot;[newpage][b]c[/b]&quot;>d</I>[newpage]'),
			'a bbcode in a tag'          => array('<I[b]'),
			'a bbcode in an open value'  => array('<I title=&quot;[newpage]>'),
			'a bbcode in a noscript'     => array('<NOSCRIPT><a href=&quot;/b[newpage]?<i lang=c&quot;>d</a></NOSCRIPT>'),
			'a marker in a name'         => array('<iframe></I<!-- bbcode-html-start -->FRAME><b>c</b></iframe>'),
			'a constant in a name'       => array('<iframe></IFR{e_CORE}AME><b>c</b></iframe>'),
			'an entity in capitals'      => array('<p>&Igrave;&amp;Iuml;</p>'),
			'a constant in a value'      => array('<I title=&quot;{e_CORE}&quot;>c</I>'),
			'a picture of the site'      => array('<P ALIGN="center"><IMG SRC="{e_MEDIA_IMAGE}b.png" /></P>'),
			'a title without an end'     => array('b <TITLE>c'),
			'a tag in a bbcode'          => array('[hide]<I<i title=b>c</i>&quot;><svg>[b<TITLE>[/hide]>'),
			'a block bbcode'             => array('b[HIDE]c[/HIDE]d'),
			'a block bbcode in a value'  => array('<b title=&quot;[HIDE]c[/HIDE]&quot;>d</b>[hide][HIDE]e[/HIDE][/hide]'),
			'a block bbcode in a broken one' => array('[/code][link=[HIDE][url=[/code][/HIDE]'),
			'a block bbcode begun twice' => array('[HIDE]b[HIDE]c[/HIDE]'),
			'a block bbcode ended in small letters' => array('[quote[HIDE]b[/hide]c'),
			'a picture as a bbcode'      => array('[IMG]{e_IMAGE}logo.png[/IMG]'),
			'a script and a style'       => array('<SCRIPT>b</SCRIPT>c<STYLE>d</STYLE>'),
		);
	}

	/**
	 * @dataProvider namesInCapitals
	 * @param string $text
	 */
	public function testANameInCapitalsIsReadTheSameWhateverTheLocale($text)
	{
		$read = function () use ($text)
		{
			return array($this->tp->toHTML($text, true, 'BODY'), $this->tp->toEmail($text), $this->tp->toRss($text, true), $this->tp->cleanHtml($text), $this->tp->readyToSplit($text, 'newpage'), $this->tp->storedHtmlWithoutScript($text, false), $this->tp->storedTextWithoutTags($text));
		};

		$expected = $read();
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$shown = $read();
		}
		finally
		{
			$restore();
		}

		self::assertSame($expected, $shown);
	}

	/**
	 * @param string $stored
	 * @param bool   $mayRead whether the reader may see what a hide block holds
	 * @return string the page, and after it the parts of the page with a break behind $stored
	 */
	private function shownTo($stored, $mayRead)
	{
		global $e_hide_allowed;
		$was = $e_hide_allowed;
		$e_hide_allowed = $mayRead;
		$html = $this->tp->toHTML($stored, true, 'BODY');

		foreach (explode('[newpage]', $this->tp->readyToSplit($stored . '[newpage]h', 'newpage')) as $part)
		{
			$html .= $this->tp->toHTML($part, true, 'BODY');
		}

		$e_hide_allowed = $was;

		return $html;
	}

	public function testAHideBlockStaysHiddenWhereAnIframeTakesInATagOfIt()
	{
		$texts = array(
			'<iframe src="/a">b <c</iframe> [hide]x9k[/hide] <iframe src="/d"></iframe>',
			'<iframe src="/a">b <c</iframe> <p>e</p> <iframe src="/d"></iframe> [HIDE=253]x9k[/HIDE] <iframe src="/d"></iframe>',
			'e [hide]f <iframe src="/a">b <c</iframe> x9k[/hide] g <iframe src="/d"></iframe>',
			'<iframe src="/a">[hide]x9k[/hide]</iframe> e',
			'e [hide]x9k <iframe src="/a">b[/hide]</iframe> f',
			'<iframe src="/a">[hide]</iframe>x9k[/hide] e',
			'[hide]<iframe>[/hide]</iframe>x9k[/hide]',
			'[hide]x9k <iframe src="/a">b [hide] c</iframe> x9k[/hide] <p>d</p>',
			'[hide]x9k <iframe src="/a">b [/hide] c</iframe> x9k[/hide] <p>d</p>',
			'[HIDE]a<iframe src="/f">[/hide]</iframe>x9k[/HIDE] b',
			'[hide=x]<iframe>x9k[hide]</iframe>[/hide]',
			'[hide]a<iframe>[/hide] <b</iframe>x9k[/hide]',
			"<iframe src=\"/a\">[hide]x9k[/hide]</iframe\n>e",
			'<p>e</p><iframe src=&quot;/a>f&quot;>b <c</iframe> [hide]<iframe src=&quot;/d>g&quot;>h</iframe>x9k[/hide]',
			'<p title=&quot;<!-- a &quot; --> c&quot;>d</p><iframe src="/a">b <c</iframe> [hide]x9k[/hide] <iframe src="/d"></iframe>',
		);

		foreach ($texts as $text)
		{
			$saved = $this->tp->toDB($text);
			self::assertStringContainsString('x9k', $saved);

			foreach (array($text, $saved) as $stored)
			{
				self::assertStringNotContainsString('x9k', $this->shownTo($stored, false), $stored);
			}

			self::assertStringContainsString('x9k', $this->tp->inOneReading($text), 'The box it is edited in keeps it.');
		}

		self::assertStringNotContainsString('x9k', $this->shownTo($this->tp->toDB($texts[0], false, false, 'no_html'), false));
	}

	public function testTheRichTextBoxKeepsAHideBlockThatAnIframeTakesIn()
	{
		foreach (array('<iframe src="/a">b <c</iframe> [hide]x9k[/hide] <iframe src="/d"></iframe>', '<iframe src="/a">[hide]x9k[/hide]</iframe> e') as $text)
		{
			self::assertStringContainsString('x9k', $this->tp->toHTML($text, true, 'WYSIWYG'));
			self::assertStringNotContainsString('x9k', $this->tp->toHTML($text, true, 'BODY'));
		}
	}

	public function testALongTextOfHideTagsAndIframesIsShownInTime()
	{
		$start = microtime(true);
		$html = $this->tp->toHTML('a' . str_repeat('[hide]<iframe>[/hide', 40000) . 'x9k[/hide] b', true, 'BODY');

		self::assertStringStartsWith('a', $html);
		self::assertStringNotContainsString('x9k', $html);
		self::assertLessThan(5, microtime(true) - $start);
	}

	public function testWhatAHideBlockLeavesBehindIsShownAsItWouldBeSaved()
	{
		$text = '[hide]<iframe src="/a">[/hide]<b onclick="c()">e</b></iframe> d';

		foreach (array($text, $this->tp->toDB($text)) as $stored)
		{
			$html = $this->shownTo($stored, false);

			self::assertStringContainsString('<b>e</b>', $html);
			self::assertStringNotContainsString('c()', $html);
		}
	}

	public function testAnIframeAndAHideBlockInOneTextAreShownAsBefore()
	{
		$frame = '<iframe src="/a">b 5 < 6</iframe>';

		foreach (array("$frame [hide]x9k[/hide] c", "c [hide]x9k[/hide] $frame", "$frame [hide]x9k[/hide] $frame", "[hide]x9k {$frame}[/hide] c") as $text)
		{
			foreach (array($text, $this->tp->toDB($text)) as $stored)
			{
				self::assertStringContainsString('x9k', $this->shownTo($stored, true), $stored);
				self::assertStringContainsString('<iframe src="/a">', $this->shownTo($stored, true), $stored);
				self::assertStringNotContainsString('x9k', $this->shownTo($stored, false), $stored);
			}
		}

		$form = '<!-- [hide]b[/hide] --><form action="/a"><input name="c"></form><iframe src="/d">e</iframe>';
		self::assertStringContainsString('<form action="/a">', $this->shownTo($form, false));
	}

	public function testAnAddressIsReadBehindAHideBlockWhateverTheLocale()
	{
		$stored = '<a href="[HIDE]b[/HIDE]java{e_CORE}script:c">d</a>';
		$this->tp->cleanHtml($stored);
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$html = $this->tp->cleanHtml($stored);
		}
		finally
		{
			$restore();
		}

		self::assertSame('<a href="#---sanitized---#">d</a>', $html);
	}

	public function testAMailWithManyCommentStartsInAStyleIsReadOnce()
	{
		$html = '<style>' . str_repeat('<!-- ', 40000) . '</style><!-- a -->';
		$start = microtime(true);

		self::assertSame($html, $this->tp->inOneReading($html, true, true));
		self::assertLessThan(2, microtime(true) - $start);
	}

	public function testAMailAndAFeedReadATextBeforeItsConstantsAreFilledIn()
	{
		$stored = '<a href=&quot;<!----{e_HANDLER}><i title=&quot;b&quot;>-->&quot;>c</a>';
		$mail = $this->tp->toEmail($stored);

		self::assertStringStartsWith('<a href="&lt;!----', $mail);
		self::assertStringNotContainsString('<!--', $mail);
		self::assertStringNotContainsString('<!--', $this->tp->toRss($stored, true));
	}

	public function testToEmailTakesATypedTextAsItIs()
	{
		foreach (array('5 <!--> 6 <i>7</i>', '<noscript><!-- </noscript> --></noscript>', 'a --!> <b>c</b>') as $typed)
		{
			self::assertSame($typed, $this->tp->toEmail($typed, true, 'RAWTEXT'));
		}
	}

	public function testATextThatEndsInsideATagIsFinished()
	{
		$tests = array(
			'in a value'                => array('<p>a</p><p title=&quot;b', '<p>a</p>'),
			'in a value, another quote' => array('<p>a</p><p title=&#039;&quot;', '<p>a</p>'),
			'in a tag name'             => array('<p>a</p><p', '<p>a</p>'),
			'in an end tag'             => array('<p>a</p', '<p>a'),
			'in a comment'              => array('<p>a</p><!b', '<p>a</p>'),
			'before a tag name'         => array('<p>a</p>b <', '<p>a</p>b &lt;'),
			'before an end tag name'    => array('<p>a</p>b </', '<p>a</p>b &lt;/'),
			'two of them'               => array('<p>a</p>b <<p title=&quot;c', '<p>a</p>b &lt;'),
			'in a noscript'             => array('<noscript>b', '<noscript>b</noscript>'),
			'in the end of a noscript'  => array('<noscript>b</noscript title=&quot;c', '<noscript>b</noscript>'),
			'in a textarea'             => array('<textarea>b <p title=&quot;c', '<textarea>b <p title="c</textarea>'),
			'in a script'               => array('a<script src=&quot;/b.js&quot; />', 'a<script src="/b.js" /></script>'),
			'in a plaintext'            => array('a<plaintext>b', 'a'),
		);

		foreach($tests as $name => $test)
		{
			self::assertSame($test[1], $this->tp->toHTML($test[0], true, 'BODY, scripts_on'), $name);
			self::assertSame($test[1], $this->tp->toEmail($test[0]), $name.', in a mail');
		}

		self::assertSame('<p>a</p>', $this->tp->toEmail('<p>a</p><!-- b'), 'in a long comment');
		self::assertSame('<iframe src="/x">b</iframe>', $this->tp->toEmail('<iframe src=&quot;/x&quot;>b'), 'in a frame');
	}

	public function testALongTextThatEndsInsideATagIsFinished()
	{
		foreach(array("<br />\n", "<P CLASS=b>c <d</P>\n", '<!-- b --><title>c</title>', '<p title="b">c</p> < ') as $piece)
		{
			$text = str_repeat($piece, 12000);

			self::assertSame($text, $this->tp->toEmail($text.'<p title=&quot;b'), $piece);
		}

		$long = '<p title="'.str_repeat('b ', 70000).'">c</p>';
		self::assertSame($long, $this->tp->toEmail($long.'<p'), 'a long value');
	}

	public function testAFinishedTextStaysAsItIs()
	{
		$tests = array(
			'<p title="a > b">a < b</p>',
			"<P TITLE='a \" b' class=c hidden>a</P><br /><hr/>",
			'<!-- a --><!----><iframe src="/x">b</iframe>',
			'<svg><path d="M0"/></svg>',
			'a <3 b, 5 < 6',
			'a',
			'',
		);

		foreach($tests as $test)
		{
			self::assertSame($test, $this->tp->toHTML($test, false, 'BODY, scripts_on'));
		}

		self::assertNull($this->tp->toHTML(null));
	}

	public function testToEmailLeavesAPostedLineAsItIs()
	{
		foreach(array('Where does <script> go in a theme?', 'How does <title> work?') as $line)
		{
			self::assertSame($line, $this->tp->toEmail($line, true, 'RAWTEXT'));
		}
	}

	public function testToEmailLeavesWhatIsNoText()
	{
		self::assertNull($this->tp->toEmail(null));
		self::assertSame(array('a'), $this->tp->toEmail(array('a')));
	}

	public function testToEmailEndsACommentWhereTheParserEndsIt()
	{
		$commentEnd = new ReflectionMethod('e_parse', 'commentEnd');
		$commentEnd->setAccessible(true);
		$decode = new ReflectionMethod('e_parse', 'decodeEntitiesKeepingMarkup');
		$decode->setAccessible(true);
		$rests = array('');

		for ($first = 0; count($rests) < 1365;)
		{
			$rest = $rests[$first++];
			array_push($rests, $rest . '!', $rest . '-', $rest . '>', $rest . 'a');
		}

		foreach ($rests as $rest)
		{
			foreach (array('<b></b><!--', '<b></b><!--a<!') as $start)
			{
				$html = $start . $rest . ' &#98;';
				$isOpen = $commentEnd->invoke($this->tp, $html, strlen('<b></b><!--'), false) === strlen($html);

				self::assertSame($start . $rest . ($isOpen ? ' &#98;' : ' b'), $decode->invoke($this->tp, $html));
			}
		}
	}

	public function testToEmailReadsALongRunOfHtmlMarkersOnce()
	{
		$html = '<p>x</p><' . str_repeat('[html]', 100000) . 'x';
		$start = microtime(true);

		self::assertSame($html, $this->tp->toEmail($html, false, 'rawtext'));
		self::assertLessThan(5, microtime(true) - $start);
	}

	/**
	 * @return array
	 */
	public function encodedAmpersandsInAttributes()
	{
		return array(
			'a named entity'       => array('<a href=&quot;x&amp;colon;y&quot;>s</a>', '<a href="x&amp;colon;y">s</a>'),
			'a decimal entity'     => array('<a href=&quot;x&amp;#58;y&quot;>s</a>', '<a href="x&amp;#58;y">s</a>'),
			'without a semicolon'  => array('<a href=&quot;x&amp;#58y&quot;>s</a>', '<a href="x&amp;#58y">s</a>'),
			'ampersand as number'  => array('<a href=&quot;x&#38;Tab;y&quot;>s</a>', '<a href="x&#38;Tab;y">s</a>'),
			'typed double quotes'  => array('<a href="x&amp;Tab;y">s</a>', '<a href="x&amp;Tab;y">s</a>'),
			'before a placeholder' => array('<a href=&quot;x&amp;{X}colon;y&quot;>s</a>', '<a href="x&amp;{X}colon;y">s</a>'),
			'around a placeholder' => array('<a href=&quot;x&amp;col{X}on;y&quot;>s</a>', '<a href="x&amp;col{X}on;y">s</a>'),
			'encoded twice'        => array('<a href=&quot;x&amp;amp;colon;y&quot;>s</a>', '<a href="x&amp;amp;colon;y">s</a>'),
			'a double quote'       => array('<b title=&quot;x&amp;quot; y=1&quot;>s</b>', '<b title="x&quot; y=1">s</b>'),
			'an apostrophe'        => array('<b title=&#039;x&amp;#039; y=1&#039;>s</b>', "<b title='x&#039; y=1'>s</b>"),
			'a query string'       => array('<a href=&quot;/a.php?b=1&amp;c=2&quot;>s</a>', '<a href="/a.php?b=1&c=2">s</a>'),
			'text'                 => array('<p>x&amp;colon;y &amp; z</p>', '<p>x&colon;y & z</p>'),
		);
	}

	/**
	 * @dataProvider encodedAmpersandsInAttributes
	 * @param string $html
	 * @param string $mailed
	 */
	public function testToEmailMakesNoEntityFromAnAttributesEncodedAmpersand($html, $mailed)
	{
		self::assertSame($mailed, $this->tp->toEmail($html, false, 'rawtext'));
		self::assertSame($mailed, $this->tp->toEmail($mailed, false, 'rawtext'), 'decoded again, as a queued mail is');
	}

	public function testAMembersLinkKeepsItsAddressInMail()
	{
		$post = $this->tp->toHTML($this->tp->toDB('[link=x&colon;y]s[/link]', false, false, false, 0), true, 'USER_BODY');

		self::assertStringContainsString('x&amp;colon;y', $post);
		self::assertStringContainsString('x&amp;colon;y', $this->tp->toEmail($post, false, 'no_make_clickable'));
	}

	/**
	 * toRss() prints no tag from a member's encoded text, whether its [html] marker was stored or rebuilt by rendering.
	 *
	 * @dataProvider membersEncodedTags
	 * @param string $stored a post as toDB() stores it for a member
	 * @param bool $tags true for RSS 2.0, whose description is HTML in CDATA
	 */
	public function testToRssKeepsAMembersEncodedTagAsText($stored, $tags)
	{
		$result = $this->tp->toRss($stored, $tags);
		$html = $tags ? $result : $this->escapedFeedHtml($result);

		self::assertStringContainsString('src=x', $html);
		self::assertStringNotContainsString('<img', $html);
	}

	/**
	 * @return array
	 */
	public function membersEncodedTags()
	{
		$tag = '&lt;img src=x onerror=alert(1)&gt;';

		return array(
			'a stored marker, RSS 2.0'                => array('[html]'.$tag.'[/html]', true),
			'an unpaired stored marker, RSS 2.0'      => array('lead [html] then '.$tag.' tail', true),
			'an unpaired stored marker, plain feeds'  => array('lead [html] then '.$tag.' tail', false),
			'a marker rendering rebuilds, plain feeds' => array('[ht[b][/b]ml] '.$tag, false),
		);
	}

	/**
	 * {@see e_parse::toRss()} keeps a member's apostrophe inside the bbcode attribute it was typed in, in RSS 2.0's HTML and in escaped HTML, as on the site.
	 *
	 * @dataProvider membersApostrophesInAttributes
	 * @param string $stored    a post as {@see e_parse::toDB()} stores it for a member
	 * @param string $tag       the element the bbcode writes
	 * @param string $attribute the attribute the apostrophe was typed in
	 */
	public function testToRssKeepsAMembersApostropheInItsAttribute($stored, $tag, $attribute)
	{
		foreach (array($this->rssHtml($this->tp->toRss($stored, true)), $this->escapedFeedHtml($this->tp->toRss($stored, 1))) as $html)
		{
			self::assertSame(array(), $this->attributesOf($html, '//@data-x'), $html);
			self::assertStringContainsString("'data-x='1", implode(' ', $this->attributesOf($html, '//'.$tag.'/@'.$attribute)), $html);
		}
	}

	/**
	 * @return array
	 */
	public function membersApostrophesInAttributes()
	{
		return array(
			'an image address'                => array('[img]http://example.test/a.png?&#039;data-x=&#039;1[/img]', 'img', 'src'),
			'an image alt'                    => array('[img alt=x&#039;data-x=&#039;1]http://example.test/a.png[/img]', 'img', 'alt'),
			'a link address'                  => array('[link=http://example.test/?&#039;data-x=&#039;1]x[/link]', 'a', 'href'),
			'a link address as its text'      => array('[link]http://example.test/?&#039;data-x=&#039;1[/link]', 'a', 'href'),
			'the entity with its & encoded'   => array('[link=http://example.test/?&amp;#039;data-x=&amp;#039;1]x[/link]', 'a', 'href'),
		);
	}

	/**
	 * {@see e_parse::toRss()} keeps the delimiters of an administrator's attribute value that holds a double quote.
	 */
	public function testToRssKeepsAnAttributeDelimitedByApostrophes()
	{
		$stored = '<p title=&#039;x&quot; data-x=1 y&#039;>hi</p>';

		foreach (array($this->rssHtml($this->tp->toRss($stored, true)), $this->escapedFeedHtml($this->tp->toRss($stored, 1))) as $html)
		{
			self::assertSame(array(), $this->attributesOf($html, '//@data-x'), $html);
			self::assertSame(array('x" data-x=1 y'), array_values($this->attributesOf($html, '//p/@title')), $html);
		}
	}

	/**
	 * {@see e_parse::toRss()} prints a member's bbcode that rendering rebuilds as text in the escaped feeds.
	 *
	 * @dataProvider membersRebuiltBbcodes
	 * @param string $stored a post as {@see e_parse::toDB()} stores it for a member
	 * @param string $text   what a reader reads
	 */
	public function testToRssPrintsARebuiltBbcodeAsTextInTheEscapedFeeds($stored, $text)
	{
		self::assertSame($text, $this->escapedFeedHtml($this->tp->toRss($stored)));
	}

	/**
	 * @return array
	 */
	public function membersRebuiltBbcodes()
	{
		return array(
			'a link'                     => array('[li[b][/b]nk=http://example.test/?&#039;data-x=&#039;1]x[/link] tail', 'x tail'),
			'a link address as its text' => array('[li[b][/b]nk]http://example.test/?&#039;data-x=&#039;1[/link] tail', "http://example.test/?'data-x='1 tail"),
			'an image'                   => array('[im[b][/b]g]http://example.test/a.png?&#039;data-x=&#039;1[/img] tail', ' tail'),
		);
	}

	/**
	 * {@see e_parse::toRss()} keeps each line break in the escaped feeds as rendering wrote it.
	 *
	 * @dataProvider lineBreaks
	 * @param string $stored a text as it reaches {@see e_parse::toRss()}
	 * @param string $text   what a reader reads
	 */
	public function testToRssKeepsALineBreakInTheEscapedFeeds($stored, $text)
	{
		self::assertSame($text, $this->escapedFeedHtml($this->tp->toRss($stored)));
	}

	/**
	 * @return array
	 */
	public function lineBreaks()
	{
		return array(
			'code'                       => array("[code]line one\nline two[/code]", 'line one<br />line two'),
			'html paragraphs'            => array("[html]<p>one</p>\n<p>two</p>[/html]", 'one<br />two'),
			'code beside an html code'   => array("[code]a\nb[/code] [html]", "a\nb "),
			'text after an html code'    => array("[html] x\ny", " x\ny"),
			'text after a markdown code' => array("[markdown]a\nb", "[markdown]a\nb"),
			'a bare < before a break'    => array("[html]<p>a <\nb</p>[/html]", 'a <<br />b'),
		);
	}

	/**
	 * {@see e_parse::toRss()} prints a member's apostrophe in text as an apostrophe, in RSS 2.0's HTML and in the escaped feeds.
	 */
	public function testToRssPrintsAMembersApostropheInTextAsOne()
	{
		$stored = 'It&#039;s [b]Bob&amp;#039;s[/b]';

		self::assertSame("It's Bob's", $this->tp->toRss($stored));
		self::assertSame("It's Bob's", html_entity_decode(strip_tags($this->rssHtml($this->tp->toRss($stored, true))), ENT_QUOTES, 'UTF-8'));
	}

	/**
	 * @param string $escaped {@see e_parse::toRss()} output with $tags other than true
	 * @return string what a reader reads from it
	 */
	private function escapedFeedHtml($escaped)
	{
		return html_entity_decode($escaped, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

	/**
	 * @param string $cdata {@see e_parse::toRss()} output with $tags true
	 * @return string the HTML it carries
	 */
	private function rssHtml($cdata)
	{
		self::assertTrue($this->isValidXML($cdata), $cdata);
		self::assertStringStartsWith('<![CDATA[', $cdata);

		return (string) substr($cdata, strlen('<![CDATA['), -strlen(']]>'));
	}

	private function isValidXML($xmlContent)
	{
		if (trim($xmlContent) == '')
		{
			return false;
		}

		$xmlContent = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<description>' . $xmlContent . '</description>';

		libxml_use_internal_errors(true);
		libxml_clear_errors();

		$doc = new DOMDocument('1.0', 'utf-8');
		$doc->loadXML($xmlContent);

		$errors = libxml_get_errors();

		if (!empty($errors))
		{
			codecept_debug($errors);
		}

		libxml_clear_errors();

		return empty($errors);
	}


	public function testThumbUrl()
	{
		$urls = array(
			0 => array(
				'path'     => '{e_PLUGIN}gallery/images/butterfly.jpg',
				'options'  => array('w' => 300, 'h' => 200),
				'expected' => '/thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=300&amp;h=200'
			),
			1 => array(
				'path'     => '{e_PLUGIN}dummy/Freesample.svg',
				'options'  => array('w' => 300, 'h' => 200),
				'expected' => '/e107_plugins/dummy/Freesample.svg'
			),
			2 => array(
				'path'     => '{e_PLUGIN}gallery/images/butterfly.jpg',
				'options'  => array('w' => 300, 'h' => 200, 'type' => 'webp'),
				'expected' => '/thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=300&amp;h=200&amp;type=webp'
			),
			3 => array(
				'path'     => '{e_PLUGIN}gallery/images/butterfly.jpg',
				'options'  => array('w' => 300, 'h' => 200, 'scale' => '2x'),
				'expected' => '/thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=600&amp;h=400'
			),
			4 => array(
				'path'     => '{e_PLUGIN}gallery/images/horse.jpg',
				'options'  => array('w' => 300, 'h' => 200, 'scale' => '2x', 'type' => 'webp'),
				'expected' => '/thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fhorse.jpg&amp;w=600&amp;h=400&amp;type=webp'
			),

		);

		foreach ($urls as $val)
		{

			$actual = $this->tp->thumbUrl($val['path'], $val['options']);

			self::assertStringContainsString($val['expected'], $actual);
			//echo $$actual."\n\n";
		}


	}

	public function testThumbUrlSEF()
	{
		$urls = array(
			0 => array(
				'path'     => '{e_MEDIA_IMAGE}butterfly.jpg',
				'options'  => array('w' => 300, 'h' => 200),
				'expected' => '/media/img/300x200/butterfly.jpg'
			),
			1 => array(
				'path'     => '{e_THEME}dummy/Freesample.svg',
				'options'  => array('w' => 300, 'h' => 200),
				'expected' => '/theme/img/300x200/dummy/Freesample.svg'
			),
			2 => array(
				'path'     => '{e_AVATAR}avatar.jpg',
				'options'  => array('w' => 100, 'h' => 100),
				'expected' => '/media/avatar/100x100/avatar.jpg'
			),

			/*2 => array(
				'path'      => '{e_MEDIA_IMAGE}gallery/images/butterfly.jpg',
				'options'   =>  array('w'=>300, 'h'=>200, 'type'=>'webp'),
				'expected'  =>'/media/img/300x200/gallery/images/butterfly.webp'
				),*/
			3 => array(
				'path'     => '{e_MEDIA_IMAGE}gallery/images/butterfly.jpg',
				'options'  => array('w' => 300, 'h' => 200, 'scale' => '2x'),
				'expected' => '/media/img/600x400/gallery/images/butterfly.jpg'
			),

		);

		foreach ($urls as $val)
		{
			$actual = $this->tp->thumbUrlSEF($val['path'], $val['options']);
			self::assertStringContainsString($val['expected'], $actual);
			//echo $$actual."\n\n";
		}


	}

	public function testToAttributeReplaceConstants()
	{
		$input = "This is e_THEME: {e_THEME}";
		$expected = "This is e_THEME: ./e107_themes/";

		$actual = $this->tp->toAttribute($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributeDoesNotReplaceConstantsWhenStringHasSingleQuote()
	{
		$input = "This isn't e_THEME: {e_THEME}";
		$expected = "This isn&#039;t e_THEME: {e_THEME}";

		$actual = $this->tp->toAttribute($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributeDoesReplaceConstantsWhenStringHasLeftAngleBracket()
	{
		$input = "{e_THEME} <-- e_THEME";
		$expected = "./e107_themes/ &lt;-- e_THEME";

		$actual = $this->tp->toAttribute($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributeEncodesWhatAConstantExpandsTo()
	{
		if (!defined('e_ATTRIBUTEPROBE'))
		{
			define('e_ATTRIBUTEPROBE', 'x" autofocus onfocus="alert(1)\' x');
		}

		$actual = $this->tp->toAttribute('Forum: {e_ATTRIBUTEPROBE}');

		self::assertStringNotContainsString('"', $actual, 'a constant must not end a double-quoted attribute');
		self::assertStringNotContainsString("'", $actual, 'a constant must not end a single-quoted attribute');
	}

	public function testToAttributeExplicitPure()
	{
		$input = "{e_THEME} <-- Not e_THEME";
		$expected = "{e_THEME} &lt;-- Not e_THEME";

		$actual = $this->tp->toAttribute($input, true);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributeImplicitPure()
	{
		$input = "\"It's a Wonderful Life (1946)\"";
		$expected = "&quot;It&#039;s a Wonderful Life (1946)&quot;";

		$actual = $this->tp->toAttribute($input);

		self::assertEquals($expected, $actual);
	}

	public function testAttributeValueEncodesMarkupAndLeavesAnEntityAlreadyThereAlone()
	{
		self::assertSame('&lt;b&gt; &amp; &quot;q&quot; &#039;s&#039;', $this->tp->attributeValue('<b> & "q" \'s\''));
		self::assertSame('O&#039;Brien &amp; Co', $this->tp->attributeValue('O&#039;Brien &amp; Co'));
		self::assertSame("\xEF\xBF\xBD", $this->tp->attributeValue("\xC3"));
		self::assertSame('12', $this->tp->attributeValue(12));
	}

	public function testToAttributesEmpty()
	{
		$input = [];
		$expected = "";

		$actual = $this->tp->toAttributes($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributesOne()
	{
		$input = ["href" => "https://e107.org"];
		$expected = " href='https://e107.org'";

		$actual = $this->tp->toAttributes($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributesKeepsMeaningfulEmptyValues()
	{
		$input = [
			"alt"   => "",
			"value" => "",
			"title" => "",
		];
		$expected = " alt='' value=''";

		$actual = $this->tp->toAttributes($input);

		self::assertEquals($expected, $actual);
	}

	public function testToAttributesMixedPureAndReplaceConstants()
	{
		$input = [
			"href"  => "{e_THEME}",
			"title" => "I would say, \"I'm the e_THEME folder!\"",
			"alt"   => "'{e_THEME}'",
		];
		$expected = " href='./e107_themes/'" .
			" title='I would say, &quot;I&#039;m the e_THEME folder!&quot;'" .
			" alt='&#039;{e_THEME}&#039;'";

		$actual = $this->tp->toAttributes($input);

		self::assertEquals($expected, $actual);
	}

	public function testBootstrapData()
	{
		$expected = [
			'data-toggle'    => 'collapse',
			'data-bs-toggle' => 'collapse',
			'data-target'    => '#sub-main-custom',
			'data-bs-target' => '#sub-main-custom',
		];

		$input = ['toggle' => 'collapse', 'target' => '#sub-main-custom'];

		foreach ([3, 4, 5] as $version)
		{
			$this->tp->setBootstrap($version);

			self::assertSame($expected, $this->tp->bootstrapData($input), 'Bootstrap ' . $version);
		}

		self::assertSame([], $this->tp->bootstrapData([]));
	}

	public function testBootstrapShowClass()
	{
		$expected = [3 => 'in', 4 => 'show', 5 => 'show'];

		foreach ($expected as $version => $class)
		{
			$this->tp->setBootstrap($version);

			self::assertSame($class, $this->tp->bootstrapShowClass(), 'Bootstrap ' . $version);
		}

		$undeclared = $this->make('e_parse');

		self::assertNull($undeclared->getBootstrap());
		self::assertSame('in', $undeclared->bootstrapShowClass());
	}

	public function testThumbCacheFile()
	{
		$tests = array(
			0 => array(
				'file'     => 'e107_plugins/gallery/images/butterfly.jpg',
				'options'  => array('w' => 222, 'h' => 272, 'aw' => 0, 'ah' => 0, 'c' => 0,),
				'expected' => array('prefix' => 'thumb_butterfly_', 'suffix' => '.jpg.cache.bin'),
			),
			1 => array(
				'file'     => 'e107_plugins/gallery/images/butterfly.jpg',
				'options'  => array('w' => 222, 'h' => 272, 'aw' => 0, 'ah' => 0, 'c' => 0, 'type' => 'webp'),
				'expected' => array('prefix' => 'thumb_butterfly_', 'suffix' => '.webp.cache.bin'),
			),
			2 => array(
				'file'     => 'e107_plugins/gallery/images/butterfly.jpg',
				'options'  => array('w' => 222, 'h' => 272,  'c' => 0, 'type' => 'webp'),
				'expected' => array('prefix' => 'thumb_butterfly_', 'suffix' => '.webp.cache.bin'),
			),

		);

		foreach ($tests as $var)
		{

			$result = $this->tp->thumbCacheFile($var['file'], $var['options']);

			self::assertStringStartsWith($var['expected']['prefix'], $result);
			self::assertStringEndsWith($var['expected']['suffix'], $result);

		}


	}

	public function testText_truncate()
	{
		$string = "This is a long string that will be truncated.";
		$result = $this->tp->text_truncate($string, 20);
		self::assertSame('This is a long  ... ', $result);

		$string = "This is has something &amp; something";
		$result = $this->tp->text_truncate($string, 29);
		self::assertSame('This is has something &amp;  ... ', $result);

		$string = "Can't fail me now [b]Bold[/b]";
		$result = $this->tp->text_truncate($string, 25);
		self::assertSame("Can't fail me now Bold", $result);

		$string = "Can't fail me now <strong class='bbcode bold bbcode-b'>Bold</strong>";
		$result = $this->tp->text_truncate($string, 25);
		self::assertSame("Can't fail me now Bold", $result);

	}

	public function testText_truncateKeepsHtmlEntitiesEncoded()
	{
		$string = '&lt;img src=x onerror=alert(1)&gt;' . str_repeat(' pad', 20);

		foreach (array(10, 25, 33, 34, 50, 200, 500) as $len)
		{
			$result = $this->tp->text_truncate($string, $len, '');
			self::assertStringNotContainsString('<img', $result, 'len=' . $len);
			self::assertStringNotContainsString('>', $result, 'len=' . $len);
		}

		$result = $this->tp->text_truncate('&amp;&amp;&amp;&amp;&amp;&amp;', 3, '');
		self::assertSame('&amp;&amp;&amp;', $result);
	}

	public function testTruncateKeepsHtmlEntitiesEncoded()
	{
		$string = '&lt;img src=x onerror=alert(1)&gt;' . str_repeat(' pad', 20);

		foreach (array(10, 25, 33, 34, 50, 200, 500) as $len)
		{
			$result = $this->tp->truncate($string, $len, '');
			self::assertStringNotContainsString('<img', $result, 'len=' . $len);
			self::assertStringNotContainsString('>', $result, 'len=' . $len);
		}
	}

	public function testText_truncateCutsCharactersNotBytes()
	{
		self::assertSame(str_repeat('é', 10), $this->tp->text_truncate(str_repeat('é', 40), 10, ''));
		self::assertSame('Café cr...', $this->tp->text_truncate('Café crème and more text here', 10, '...'));
		self::assertSame(str_repeat('😀', 5), $this->tp->text_truncate(str_repeat('😀', 20), 5, ''));
		self::assertSame('日本語のテキス ... ', $this->tp->text_truncate(str_repeat('日本語のテキスト', 5), 12, ' ... '));

		$result = $this->tp->html_truncate('<p>' . str_repeat('é', 40) . '</p>', 10, '');
		self::assertSame('<p>' . str_repeat('é', 10) . '</p>', $result);

		$fits = '<p>' . str_repeat('é', 8) . '</p>';
		self::assertSame($fits, $this->tp->html_truncate($fits, 10, '...'));
	}

	public function testText_truncateKeepsValidCharactersWholeBesideAnInvalidByte()
	{
		$result = $this->tp->text_truncate(str_repeat('é', 20) . "\xFF", 5, '');
		self::assertSame(str_repeat('é', 5), $result);

		$result = $this->tp->text_truncate(str_repeat('日', 20) . "\xFF", 5, '');
		self::assertSame(str_repeat('日', 5), $result);

		$result = $this->tp->html_truncate('<p>' . str_repeat('é', 20) . "\xFF" . '</p>', 5, '');
		self::assertSame('<p>' . str_repeat('é', 5) . '</p>', $result);

		$result = $this->tp->html_truncate('<p>' . str_repeat('日', 20) . "\xFF" . '</p>', 5, '');
		self::assertSame('<p>' . str_repeat('日', 5) . '</p>', $result);
	}

	/**
	 * @dataProvider multiLineTexts
	 */
	public function testText_truncateKeepsTheNewlinesOfAMultiLineText($text, $len, $expected)
	{
		self::assertSame($expected, $this->tp->text_truncate($text, $len, '...'));
		self::assertSame($expected, $this->tp->text_truncate($text . "\xFF", $len, '...'), 'the same text ending in an invalid byte');
	}

	public function multiLineTexts()
	{
		return array(
			'an entity in a multi-line text stays whole'      => array("line one\nline two &amp;copy and more", 22, "line one\nline two &amp;..."),
			'an entity directly behind a newline stays whole' => array("line one\n&amp;copy and more words", 13, "line one\n&amp;..."),
			'a newline kept last stays ahead of the ending'   => array("AT&T\nmore words here", 8, "AT&T\n..."),
		);
	}

	public function testTruncatorsCountAWholeEntityAsOneCharacterAndNothingMore()
	{
		$entities = str_repeat('&#1234567;', 20);

		self::assertSame(str_repeat('&#1234567;', 10), $this->tp->text_truncate($entities, 10, ''));
		self::assertSame('<p>' . str_repeat('&#1234567;', 10) . '</p>', $this->tp->html_truncate('<p>' . $entities . '</p>', 10, ''));
		self::assertSame("&\xC5\xBF", $this->tp->text_truncate(str_repeat("&\xC5\xBF\xC5\xBF;", 4) . 'tail', 2, ''));
		self::assertSame('x&Aacute;', $this->tp->text_truncate('x&Aacute;yz and more text here', 2, ''));
		self::assertSame('x&thetasym;', $this->tp->text_truncate('x&thetasym;yz and more text here', 2, ''));
		self::assertSame('ab...', $this->tp->text_truncate('abc&def ghijkl', 5, '...'));
		self::assertSame('Tom & J...', $this->tp->text_truncate('Tom & Jerry go far', 10, '...'));
	}

	public function testTruncatingAVeryLongTextStaysWithinASmallMemoryLimit()
	{
		$probe = 'define("e107_INIT", true);'
			. ' require ' . var_export(e_HANDLER . 'core_functions.php', true) . ';'
			. ' require ' . var_export(e_HANDLER . 'e_parse_class.php', true) . ';'
			. ' $tp = new e_parse();'
			. ' $text = str_repeat("a", 4 * 1024 * 1024);'
			. ' echo $tp->text_truncate($text, 200, "..."), "\n", $tp->html_truncate("<p>" . $text . "</p>", 200, "...");';

		list($output, $status) = $this->runInCli($probe, '-d memory_limit=48M');

		self::assertSame(0, $status, implode("\n", $output));
		self::assertSame(array(str_repeat('a', 197) . '...', '<p>' . str_repeat('a', 200) . '...</p>'), $output);
	}

	/**
	 * search_highlight is created by e107_admin/search.php and by nothing else, so
	 * a site whose administrator has never saved the search settings page reaches
	 * the highlighting test without it. Absent has to mean off, not a warning on
	 * every parsed string.
	 */
	public function testCheckHighlightingTreatsAMissingSearchHighlightPreferenceAsOff()
	{
		$restore = $this->overrideSitePrefs(array('sitename' => 'e107'), 'https://example.com/news.php?q=needle');

		try
		{
			self::assertFalse($this->tp->checkHighlighting());
		}
		finally
		{
			$restore();
		}
	}

	public function testCheckHighlightingIsOnWhenTheSearchHighlightPreferenceIsSet()
	{
		$restore = $this->overrideSitePrefs(array('search_highlight' => 1), 'https://example.com/news.php?q=needle');

		try
		{
			self::assertTrue($this->tp->checkHighlighting());
		}
		finally
		{
			$restore();
		}
	}

	public function testTextShownToAVisitorComingFromASearchKeepsItsTagsAsTheyWere()
	{
		$stored = array(
			'[link=http://example.com/?a=$1&b=\\1&c=$0]prices[/link]',
			'[img]http://example.com/$0.png[/img] costs $10, [b]not $0[/b] or \\0',
			'[link=java$1script:void(0)]a[/link][link=java\\1script:void(0)]b[/link]',
			'a needle [link=http://example.com/needle?a=$1]needle[/link] needle',
		);

		foreach ($stored as $post)
		{
			$expected = $this->tp->toHTML($post, true, 'USER_BODY');
			$restore = $this->overrideSitePrefs(array('search_highlight' => 1) + (array) e107::getPref(), 'https://example.com/search.php?q=needle');

			try
			{
				$parser = new e_parse();
				$shown = $parser->toHTML($post, true, 'USER_BODY');
				self::assertTrue($parser->checkHighlighting());
			}
			finally
			{
				$restore();
			}

			self::assertSame($expected, $shown);
		}
	}

	/**
	 * Swap in the legacy $pref global and the referrer that checkHighlighting()
	 * reads, and hand back the callable that puts both back as they were found.
	 *
	 * @param array  $prefs
	 * @param string $referer
	 * @return callable
	 */
	private function overrideSitePrefs(array $prefs, $referer)
	{
		$hadPref = array_key_exists('pref', $GLOBALS);
		$savedPref = $hadPref ? $GLOBALS['pref'] : null;
		$hadReferer = array_key_exists('HTTP_REFERER', $_SERVER);
		$savedReferer = $hadReferer ? $_SERVER['HTTP_REFERER'] : null;

		$GLOBALS['pref'] = $prefs;
		$_SERVER['HTTP_REFERER'] = $referer;

		return static function () use ($hadPref, $savedPref, $hadReferer, $savedReferer)
		{
			if($hadPref)
			{
				$GLOBALS['pref'] = $savedPref;
			}
			else
			{
				unset($GLOBALS['pref']);
			}

			if($hadReferer)
			{
				$_SERVER['HTTP_REFERER'] = $savedReferer;
			}
			else
			{
				unset($_SERVER['HTTP_REFERER']);
			}
		};
	}

	public function testTruncate()
	{
		// html
		$string = "Can't fail me now <strong class='bbcode bold bbcode-b'>Bold</strong>";
		$result = $this->tp->truncate($string, 25);
		self::assertSame("Can't fail me now <strong class='bbcode bold bbcode-b'>Bold</strong>", $result); // html ignored in char count.

		// bbcode - stripped.
		$string = "Can't fail me now [b]Bold[/b]";
		$result = $this->tp->truncate($string, 25);
		self::assertSame("Can't fail me now Bold", $result);

		// text
		$string = "This is a long string that will be truncated.";
		$result = $this->tp->truncate($string, 20);
		self::assertSame('This is a long st...', $result);
		self::assertSame($result, $this->tp->truncate($string, 20, '...', true), 'an explicit exact cut is the default one');

	}

	public function testTruncateCutsAtAWordBoundaryWhenNotExact()
	{
		$cases = array(
			'plain text'                         => array('This is a long string that will be truncated.', 'This is a long...'),
			'html'                               => array('<p>This is a long string that will be truncated.</p>', '<p>This is a long...</p>'),
			'bbcode'                             => array('[b]This is a long[/b] string that will be truncated.', 'This is a long...'),
			'a word with no space to go back to' => array('Supercalifragilisticexpialidocious', 'Supercalifragilis...'),
			'a text short enough to keep whole'  => array('Short and sweet...', 'Short and sweet...'),
		);

		foreach ($cases as $pins => $case)
		{
			list($text, $expected) = $case;

			self::assertSame($expected, $this->tp->truncate($text, 20, '...', false), $pins);
		}
	}

	/**
	 * A cut to a word boundary lands at the last space and keeps every byte before it, with multibyte handling on or off ({@see e_parse::truncate()}).
	 *
	 * @dataProvider textCutBackToASpace
	 */
	public function testTruncateCutsAtTheLastSpaceInEitherMultibyteMode($text, $expected)
	{
		$this->inEachMultibyteMode(function ($multibyte) use ($text, $expected)
		{
			self::assertSame($expected, $this->tp->truncate($text, 17, '...', false), $multibyte ? 'multibyte' : 'single-byte');
		});
	}

	public function textCutBackToASpace()
	{
		return array(
			'accented letters'         => array('café crème brûlée dessertdujour', 'café crème...'),
			'bytes that are not UTF-8' => array("caf\xE9 cr\xE8me br\xFBl\xE9e dessertdujour", "caf\xE9 cr\xE8me..."),
		);
	}

	public function testTruncateRefusesAFifthArgument()
	{
		$this->expectException('InvalidArgumentException');
		$this->expectExceptionMessage('5 given');

		$this->tp->truncate('This is a long string that will be truncated.', 20, '...', false, 'stray');
	}

	public function testTruncateStillRunsUnderAnOverrideWithTheThreeParameterSignature()
	{
		list($output, $status) = $this->truncateUnderOverride('public function truncate($text, $length = 100, $ending = "...") { return "[" . parent::truncate($text, $length, $ending) . "]"; }');

		self::assertSame(array('[This is a long st...]'), $output);
		self::assertSame(0, $status);
	}

	public function testTruncateKeepsATextTruncateOverrideAnswerThatDoesNotEndInTheEnding()
	{
		list($output, $status) = $this->truncateUnderOverride('public function text_truncate($text, $len = 200, $more = " ... ") { return "[" . parent::text_truncate($text, $len, $more) . "]"; }');

		self::assertSame(array('[This is a long st...]'), $output);
		self::assertSame(0, $status);
	}

	/**
	 * @param string $override the body of a class extending e_parse, declared in a child process that reports every notice, warning and fatal
	 * @return array the child's output lines from a word-safe truncate() of a 46-character sentence to 20, then its exit status
	 */
	private function truncateUnderOverride($override)
	{
		$probe = 'define("e107_INIT", true);'
			. ' require ' . var_export(e_HANDLER . 'core_functions.php', true) . ';'
			. ' require ' . var_export(e_HANDLER . 'e_parse_class.php', true) . ';'
			. ' class overriding_parse extends e_parse { ' . $override . ' }'
			. ' $tp = new overriding_parse();'
			. ' echo $tp->truncate("This is a long string that will be truncated.", 20, "...", false);';

		return $this->runInCli($probe, '-d error_reporting=-1 -d display_errors=1');
	}

	public function testSimpleParse()
	{
		$vars = array(
			'CONTACT_SUBJECT' => "My Subject",
			'CONTACT_PERSON'  => "My Name"
		);

		$template = "{CONTACT_SUBJECT} <b>{CONTACT_PERSON}</b>{MISSING_SHORTCODE}";

		$result = $this->tp->simpleParse($template, $vars);
		self::assertEquals("My Subject <b>My Name</b>", $result);

		$result = $this->tp->simpleParse($template, null);
		self::assertEquals(" <b></b>", $result);


		$vars = array(
			'aaBB_123' => "Simple Replacement"
		);

		$template = "-- {aaBB_123} --";
		$result = $this->tp->simpleParse($template, $vars);
		self::assertEquals('-- Simple Replacement --', $result);

	}

	public function testGetModifierList()
	{
		$expected = array(
			'TITLE'        =>
				array(
					'context'      => 'TITLE',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => false,
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'TITLE_PLAIN'  =>
				array(
					'context'      => 'TITLE_PLAIN',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => false,
					'hook'         => true,
					'scripts'      => true,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => true,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'USER_TITLE'   =>
				array(
					'context'      => 'USER_TITLE',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => false,
					'constants'    => false,
					'hook'         => false,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => false,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'E_TITLE'      =>
				array(
					'context'      => 'E_TITLE',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => false,
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'SUMMARY'      =>
				array(
					'context'      => 'SUMMARY',
					'fromadmin'    => false,
					'emotes'       => true,
					'defs'         => true,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => true,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => false,
				),
			'DESCRIPTION'  =>
				array(
					'context'      => 'DESCRIPTION',
					'fromadmin'    => false,
					'emotes'       => true,
					'defs'         => true,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => true,
					'link_click'   => true,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => false,
				),
			'BODY'         =>
				array(
					'context'      => 'BODY',
					'fromadmin'    => false,
					'emotes'       => true,
					'defs'         => true,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => true,
					'link_click'   => true,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => false,
				),
			'WYSIWYG'      =>
				array(
					'context'      => 'WYSIWYG',
					'fromadmin'    => false,
					'emotes'       => true,
					'defs'         => false,
					'constants'    => false,
					'hook'         => false,
					'scripts'      => true,
					'link_click'   => false,
					'link_replace' => false,
					'parse_sc'     => false,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => true,
				),
			'USER_BODY'    =>
				array(
					'context'      => 'USER_BODY',
					'fromadmin'    => false,
					'emotes'       => true,
					'defs'         => false,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => true,
					'link_replace' => true,
					'parse_sc'     => false,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => false,
					'nostrip'      => false,
				),
			'E_BODY'       =>
				array(
					'context'      => 'E_BODY',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => false,
				),
			'E_BODY_PLAIN' =>
				array(
					'context'      => 'E_BODY_PLAIN',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => 'full',
					'hook'         => true,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => true,
					'value'        => false,
					'nobreak'      => false,
					'retain_nl'    => true,
				),
			'LINKTEXT'     =>
				array(
					'context'      => 'LINKTEXT',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => true,
					'constants'    => false,
					'hook'         => false,
					'scripts'      => false,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => true,
					'no_tags'      => false,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'RAWTEXT'      =>
				array(
					'context'      => 'RAWTEXT',
					'fromadmin'    => false,
					'emotes'       => false,
					'defs'         => false,
					'constants'    => false,
					'hook'         => false,
					'scripts'      => true,
					'link_click'   => false,
					'link_replace' => true,
					'parse_sc'     => false,
					'no_tags'      => true,
					'value'        => false,
					'nobreak'      => true,
					'retain_nl'    => true,
				),
			'NODEFAULT'    => array(
				'context'      => 'NODEFAULT',
				'fromadmin'    => false,
				'emotes'       => false,
				'defs'         => false,
				'constants'    => false,
				'hook'         => false,
				'scripts'      => false,
				'link_click'   => false,
				'link_replace' => false,
				'parse_sc'     => false,
				'no_tags'      => false,
				'value'        => false,
				'nobreak'      => false,
				'retain_nl'    => false,
			)
		);

		$list = $this->tp->getModifierList('super');
		self::assertSame($expected, $list);


	}

	public function testToText()
	{
		$arr = array(
			// Basic Cases
			0  => array('html' => "<h1><a href='#'>My Caption</a></h1>", 'expected' => 'My Caption'),
			1  => array('html' => "<div><h1><a href='#'>My Caption</a></h1></div>", 'expected' => 'My Caption'),
			2  => array('html' => 'Line 1<br />Line 2<br />Line 3<br />', 'expected' => "Line 1\nLine 2\nLine 3\n"),
			3  => array('html' => "Line 1<br />\nLine 2<br />\nLine 3<br />", 'expected' => "Line 1\nLine 2\nLine 3\n"),

			// Special Characters
			/*
			4  => array('html' => 'Text &amp; More Text', 'expected' => 'Text & More Text'),
			5  => array('html' => 'Text &lt;b&gt;Bold&lt;/b&gt;', 'expected' => 'Text <b>Bold</b>'),
			6  => array('html' => '<b>Bold &amp; Italic</b>', 'expected' => 'Bold & Italic'),

			// HTML Entities
			7  => array('html' => '&lt;div&gt;Hello World&lt;/div&gt;', 'expected' => '<div>Hello World</div>'),
			8  => array('html' => 'Text with &copy; and &reg;', 'expected' => 'Text with © and ®'),

			// Empty and Plain Text
			9  => array('html' => '', 'expected' => ''),
			10 => array('html' => null, 'expected' => ''), // If null should be handled as empty string.
			11 => array('html' => 'Plain Text', 'expected' => 'Plain Text'),

			// Whitespace and Non-breaking Spaces
			12 => array('html' => '   Text surrounded by spaces   ', 'expected' => '   Text surrounded by spaces   '),
			13 => array('html' => 'Text&nbsp;with&nbsp;non-breaking&nbsp;spaces', 'expected' => 'Text with non-breaking spaces'),

			// Nested Tags
			14 => array('html' => '<div><span><b>Deeply Nested</b></span></div>', 'expected' => 'Deeply Nested'),
			15 => array('html' => '<ul><li>Item 1</li><li>Item 2</li><li>Item 3</li></ul>', 'expected' => "Item 1\nItem 2\nItem 3"),

			// Void Tags
			16 => array('html' => 'Text<img src="image.jpg" alt="My Image">More Text', 'expected' => 'TextMore Text'),
			17 => array('html' => '<hr />Line Break<hr />', 'expected' => "Line Break"),

			// Malformed/Invalid HTML
			18 => array('html' => '<div>Unclosed tag', 'expected' => 'Unclosed tag'), // Closes should be handled.
			19 => array('html' => 'Text<b>Bold Text<div>', 'expected' => "TextBold Text"), // Handle even broken tags.
			*/
		);


		foreach ($arr as $k=>$var)
		{
			$result = $this->tp->toText($var['html']);
			self::assertEquals($var['expected'], $result, "Test $k failed");
		}

	}

	public function testStaticUrl()
	{

		$tests = array(
			0 => array(
				'expected' => 'https://static.mydomain.com/',
				'input'    => null,
				'static'   => true,
			),
			1 => array(
				'expected' => 'https://static.mydomain.com/e107_web/lib/font-awesome/4.7.0/fonts/fontawesome-webfont.woff2?v=4.7.0',
				'input'    => e_WEB_ABS . 'lib/font-awesome/4.7.0/fonts/fontawesome-webfont.woff2?v=4.7.0',
				'static'   => true,
			),
			2 => array(
				'expected' => 'https://static.mydomain.com/e107_media/000000test/myimage.jpg',
				'input'    => e_MEDIA_ABS . 'myimage.jpg',
				'static'   => true,
			),
			3 => array(
				'expected' => 'https://static.mydomain.com/e107_themes/bootstrap3/images/myimage.jpg',
				'input'    => '{THEME}images/myimage.jpg',
				'static'   => true,
			),
			4 => array(
				'expected' => e_WEB_ABS . 'lib/font-awesome/4.7.0/fonts/fontawesome-webfont.woff2?v=4.7.0',
				'input'    => '{e_WEB}lib/font-awesome/4.7.0/fonts/fontawesome-webfont.woff2?v=4.7.0',
				'static'   => false,
			),
		);

		foreach ($tests as $val)
		{
			$static = !empty($val['static']) ? 'https://static.mydomain.com/' : null;
			$this->tp->setStaticUrl($static);
			$actual = $this->tp->staticUrl($val['input']);
			self::assertSame($val['expected'], $actual);
		}

		$this->tp->setStaticUrl(null);

		// Test with Static Array

		$static = [
			'https://static1.mydomain.com/',
			'https://static2.mydomain.com/',
			'https://static3.mydomain.com/',
		];

		$this->tp->setStaticUrl($static);
		$tests = [
			1 => array(
				'expected' => 'https://static1.mydomain.com/e107_themes/bootstrap3/images/myimage1.jpg',
				'input'    => '{THEME}images/myimage1.jpg',
				'static'   => true,
			),
			2 => array(
				'expected' => 'https://static2.mydomain.com/e107_themes/bootstrap3/images/myimage2.jpg',
				'input'    => '{THEME}images/myimage2.jpg',
				'static'   => true,
			),
			3 => array(
				'expected' => 'https://static3.mydomain.com/e107_themes/bootstrap3/images/myimage3.jpg',
				'input'    => '{THEME}images/myimage3.jpg',
				'static'   => true,
			),
			4 => array( // test that previously generated static URL retains the same static domain when called again.
				'expected' => 'https://static3.mydomain.com/e107_themes/bootstrap3/images/myimage3.jpg',
				'input'    => '{THEME}images/myimage3.jpg',
				'static'   => true,
			),
			5 => array( // test that previously generated static URL retains the same static domain when called again.
				'expected' => 'https://static2.mydomain.com/e107_themes/bootstrap3/images/myimage2.jpg',
				'input'    => '{THEME}images/myimage2.jpg',
				'static'   => true,
			),

		];

		foreach($tests as $val)
		{
			$actual = $this->tp->staticUrl($val['input']);
			self::assertSame($val['expected'], $actual);
		}

		$map = $this->tp->getStaticUrlMap();
		self::assertStringContainsString('https://static2.mydomain.com', $map['e107-themes/bootstrap3/images/myimage2.jpg'] );

		$this->tp->setStaticUrl(null);
	}

	public function testSetStaticUrlDiscardsThePreviousConfigurationsState()
	{
		$first = [
			'https://static1.mydomain.com/',
			'https://static2.mydomain.com/',
			'https://static3.mydomain.com/',
		];

		$this->tp->setStaticUrl($first);

		self::assertSame(
			'https://static1.mydomain.com/e107_themes/bootstrap3/images/one.jpg',
			$this->tp->staticUrl('{THEME}images/one.jpg')
		);
		self::assertSame(
			'https://static2.mydomain.com/e107_themes/bootstrap3/images/two.jpg',
			$this->tp->staticUrl('{THEME}images/two.jpg')
		);

		$this->tp->setStaticUrl(['https://cdn.othersite.com/']);

		self::assertSame(
			'https://cdn.othersite.com/e107_themes/bootstrap3/images/one.jpg',
			$this->tp->staticUrl('{THEME}images/one.jpg'),
			"A path already resolved kept the domain it was given under the previous configuration."
		);

		$this->tp->setStaticUrl($first);

		self::assertSame(
			'https://static1.mydomain.com/e107_themes/bootstrap3/images/three.jpg',
			$this->tp->staticUrl('{THEME}images/three.jpg'),
			"The round-robin resumed from the position the previous configuration left it at."
		);

		$this->tp->setStaticUrl(null);

		self::assertSame(
			e_THEME_ABS . 'bootstrap3/images/one.jpg',
			$this->tp->staticUrl('{THEME}images/one.jpg')
		);
	}

	public function testThumbUrlDoesNotAdvanceTheStaticDomainCounter()
	{
		$this->tp->setStaticUrl([
			'https://static1.mydomain.com/',
			'https://static2.mydomain.com/',
			'https://static3.mydomain.com/',
		]);

		self::assertStringStartsWith(
			'https://static1.mydomain.com/',
			$this->tp->thumbUrl('{e_MEDIA_IMAGE}myimage.jpg', ['w' => 100, 'h' => 0]),
			"The first thumbnail skipped the first configured static domain."
		);

		self::assertSame(
			'https://static2.mydomain.com/e107_themes/bootstrap3/images/myimage.jpg',
			$this->tp->staticUrl('{THEME}images/myimage.jpg'),
			"Generating a thumbnail moved the round-robin on by more than the one domain it consumed."
		);

		$this->tp->setStaticUrl(null);
	}

	public function testPost_toHTML()
	{
		$text = "<di style='width:100%'>Test</di>"; // invalid html.
		$result = $this->tp->post_toHTML($text);
		self::assertSame('Test', $result);

		$text = "<div style='width:100%'>Test</div>"; // valid html.
		$cleaned = '<div style="width:100%">Test</div>'; // valid and cleaned html.
		$result = $this->tp->post_toHTML($text);
		self::assertSame($cleaned, $result);

	}

	public function testSetScriptAccess()
	{
		$this->tp->setScriptAccess(e_UC_PUBLIC);
		$result = $this->tp->getScriptAccess();
		self::assertEquals(e_UC_PUBLIC, $result);
	}

	public function testGetScriptAccess()
	{
		$result = $this->tp->getScriptAccess();
		self::assertFalse($result);
	}

	public function testGetAllowedAttributes()
	{
		$expected = array(
			'default'  =>
				array(
					0 => 'id',
					1 => 'style',
					2 => 'class',
					3 => 'title',
					4 => 'lang',
					5 => 'accesskey',
				),
			'img'      =>
				array(
					0 => 'src',
					1 => 'alt',
					2 => 'width',
					3 => 'height',
					4 => 'id',
					5 => 'style',
					6 => 'class',
					7 => 'title',
					8 => 'lang',
					9 => 'accesskey',
				),
			'a'        =>
				array(
					0 => 'href',
					1 => 'target',
					2 => 'rel',
					3 => 'id',
					4 => 'style',
					5 => 'class',
					6 => 'title',
					7 => 'lang',
					8 => 'accesskey',
				),
			'script'   =>
				array(
					0 => 'type',
					1 => 'src',
					2 => 'language',
					3 => 'async',
					4 => 'id',
					5 => 'style',
					6 => 'class',
					7 => 'title',
					8 => 'lang',
					9 => 'accesskey',
				),
			'iframe'   =>
				array(
					'src',
					'frameborder',
					'width',
					'height',
					'allowfullscreen',
					'allow',
					'id',
					'style',
					'class',
					'title',
					'lang',
					'accesskey',
				),
			'input'    =>
				array(
					0 => 'type',
					1 => 'name',
					2 => 'value',
					3 => 'id',
					4 => 'style',
					5 => 'class',
					6 => 'title',
					7 => 'lang',
					8 => 'accesskey',
				),
			'form'     =>
				array(
					0 => 'action',
					1 => 'method',
					2 => 'target',
					3 => 'id',
					4 => 'style',
					5 => 'class',
					6 => 'title',
					7 => 'lang',
					8 => 'accesskey',
				),
			'audio'    =>
				array(
					0  => 'src',
					1  => 'controls',
					2  => 'autoplay',
					3  => 'loop',
					4  => 'muted',
					5  => 'preload',
					6  => 'id',
					7  => 'style',
					8  => 'class',
					9  => 'title',
					10 => 'lang',
					11 => 'accesskey',
				),
			'video'    =>
				array(
					0  => 'autoplay',
					1  => 'controls',
					2  => 'height',
					3  => 'loop',
					4  => 'muted',
					5  => 'poster',
					6  => 'preload',
					7  => 'src',
					8  => 'width',
					9  => 'id',
					10 => 'style',
					11 => 'class',
					12 => 'title',
					13 => 'lang',
					14 => 'accesskey',
				),
			'table'    => array(
				0 => 'border',
				1 => 'cellpadding',
				2 => 'cellspacing',
				3 => 'id',
				4 => 'style',
				5 => 'class',
				6 => 'title',
				7 => 'lang',
				8 => 'accesskey',
			),
			'td'       =>
				array(
					0 => 'colspan',
					1 => 'rowspan',
					2 => 'name',
					3 => 'bgcolor',
					4 => 'id',
					5 => 'style',
					6 => 'class',
					7 => 'title',
					8 => 'lang',
					9 => 'accesskey',
				),
			'th'       =>
				array(
					0 => 'colspan',
					1 => 'rowspan',
					2 => 'id',
					3 => 'style',
					4 => 'class',
					5 => 'title',
					6 => 'lang',
					7 => 'accesskey',
				),
			'col'      =>
				array(
					0 => 'span',
					1 => 'id',
					2 => 'style',
					3 => 'class',
					4 => 'title',
					5 => 'lang',
					6 => 'accesskey',
				),
			'embed'    =>
				array(
					0  => 'src',
					1  => 'wmode',
					2  => 'type',
					3  => 'width',
					4  => 'height',
					5  => 'id',
					6  => 'style',
					7  => 'class',
					8  => 'title',
					9  => 'lang',
					10 => 'accesskey',
				),
			'x-bbcode' =>
				array(
					0 => 'alt',
					1 => 'id',
					2 => 'style',
					3 => 'class',
					4 => 'title',
					5 => 'lang',
					6 => 'accesskey',
				),
			'label'    =>
				array(
					0 => 'for',
					1 => 'id',
					2 => 'style',
					3 => 'class',
					4 => 'title',
					5 => 'lang',
					6 => 'accesskey',
				),
			'source'   =>
				array(
					0  => 'media',
					1  => 'sizes',
					2  => 'src',
					3  => 'srcset',
					4  => 'type',
					5  => 'id',
					6  => 'style',
					7  => 'class',
					8  => 'title',
					9  => 'lang',
					10 => 'accesskey',
				),
		);


		$result = $this->tp->getAllowedAttributes();
		self::assertSame($expected, $result);


		//	var_export($result);
		//  $true = is_array($result) && in_array('style',$result['img']);

		//  self::assertTrue($true);
	}

	public function testGetTags()
	{
		$html = "<div><img src='#' alt='whatever' /></div>";
		$result = $this->tp->getTags($html, 'img');
		$expected = array(
			'img' =>
				array(
					0 =>
						array(
							'src'    => '#',
							'alt'    => 'whatever',
							'@value' => '<img alt="whatever" src="#"></img>',
						),
				),
		);

		if (empty($expected['img'][0]))
		{
			self::assertTrue(false, "getTags() didn't return the correct value");
		}

		self::assertSame($expected['img'][0]['src'], $result['img'][0]['src']);
		self::assertSame($expected['img'][0]['alt'], $result['img'][0]['alt']);
	}

	public function testToGlyph()
	{
		$this->tp->setFontAwesome(4);

		$result = $this->tp->toGlyph('fa-envelope.glyph');
		$expected = "<i class='fa fa-envelope' ></i> ";
		self::assertEquals($expected, $result);

		$this->tp->setFontAwesome(5);

		$result = $this->tp->toGlyph('fa-mailchimp');
		$expected = "<i class='fab fa-mailchimp' ></i> ";
		self::assertEquals($expected, $result);

		$this->tp->setFontAwesome(6);
		$result = $this->tp->toGlyph('fa-wine-glass-empty');
		$expected = "<i class='fas fa-wine-glass-empty' ></i> ";
		self::assertSame($expected, $result);

		$result = $this->tp->toGlyph('fa-virus-covid');
		self::assertSame("<i class='fas fa-virus-covid' ></i> ", $result);

		$this->tp->setFontAwesome(4);

		$result = $this->tp->toGlyph('fab-mailchimp'); // spefific call
		$expected = "<i class='fab fa-mailchimp' ></i> ";
		self::assertEquals($expected, $result);

		$result = $this->tp->toGlyph('fas-camera'); // spefific call
		self::assertSame("<i class='fas fa-camera' ></i> ", $result);

		// test core, shims and old identifiers with FontAwesome 5 installed.
		$this->tp->setFontAwesome(5);

		$tests = array(
			'e-database-16'  => "<i class='S16 e-database-16'></i>",
			'e-database-32'  => "<i class='S32 e-database-32'></i>",
			'fa-sun-o'       => "<i class='far fa-sun' ></i> ",
			'fa-comments-o'  => "<i class='far fa-comments' ></i> ",
			'fa-file-text-o' => "<i class='far fa-file-alt' ></i> ",
			'fa-bank'        => "<i class='fa fa-university' ></i> ",
			'fa-warning'     => "<i class='fa fa-exclamation-triangle' ></i> ",
			'glyphicon-star' => "<i class='fas fa-star' ></i> ",
			'icon-star'      => "<i class='fas fa-star' ></i> ",
			'floppy-disk'    => "<i class='glyphicon glyphicon-floppy-disk' ></i> ",
			'icon-user'      => "<i class='fas fa-user' ></i> ",
			'user'           => "<i class='fas fa-user' ></i> ",
			'flag'           => "<i class='fas fa-flag' ></i> ",
			'fa-'            => null,

		);

		foreach ($tests as $icon => $expected)
		{
			$result = $this->tp->toGlyph($icon);
			self::assertSame($expected, $result);
		}


		// test core, shims and old identifiers with FontAwesome 4 installed.
		$this->tp->setFontAwesome(4);

		$tests = array(
			'e-database-16'  => "<i class='S16 e-database-16'></i>",
			'e-database-32'  => "<i class='S32 e-database-32'></i>",
			'fa-sun-o'       => "<i class='fa fa-sun-o' ></i> ",
			'fa-comments-o'  => "<i class='fa fa-comments-o' ></i> ",
			'fa-file-text-o' => "<i class='fa fa-file-text-o' ></i> ",
			'fa-bank'        => "<i class='fa fa-bank' ></i> ",
			'fa-warning'     => "<i class='fa fa-warning' ></i> ",
			'glyphicon-star' => "<i class='fa fa-star' ></i> ",
			'icon-star'      => "<i class='fa fa-star' ></i> ",
			'floppy-disk'    => "<i class='glyphicon glyphicon-floppy-disk' ></i> ",
			'icon-user'      => "<i class='fa fa-user' ></i> ",
			'user'           => "<i class='glyphicon glyphicon-user' ></i> ",
			'flag'           => "<i class='glyphicon glyphicon-flag' ></i> ",
			'fa-'            => null,

		);

		foreach ($tests as $icon => $expected)
		{
			$result = $this->tp->toGlyph($icon);
			self::assertSame($expected, $result, 'Input was: ' . $icon);
		}


		// test options.
		$this->tp->setFontAwesome(5);
		$opts = array(
			0   => ['size'=>'3x',       'expected'  => "<i class='fas fa-camera fa-3x' ></i>"],
			1   => ['spin'=>1,          'expected'  => "<i class='fas fa-camera fa-spin' ></i>"],
			2   => ['rotate'=>180,      'expected'  => "<i class='fas fa-camera fa-rotate-180' ></i>"],
			3   => ['fw'=>1,            'expected'  => "<i class='fas fa-camera fa-fw' ></i>"],
		);

		foreach($opts as $parm)
		{
			$expected = $parm['expected'];
			unset($parm['expected']);
			$result = $this->tp->toGlyph('fa-camera', $parm);
			self::assertSame($expected, $result);
		}


			// test options.
		$this->tp->setFontAwesome(4);
		$opts = array(
			0   => ['size'=>'3x',       'expected'  => "<i class='fa fa-camera fa-3x' ></i>"],
			1   => ['spin'=>1,          'expected'  => "<i class='fa fa-camera fa-spin' ></i>"],
			2   => ['rotate'=>180,      'expected'  => "<i class='fa fa-camera fa-rotate-180' ></i>"],
			3   => ['fw'=>1,            'expected'  => "<i class='fa fa-camera fa-fw' ></i>"],
		);

		foreach($opts as $parm)
		{
			$expected = $parm['expected'];
			unset($parm['expected']);
			$result = $this->tp->toGlyph('fa-camera', $parm);
			self::assertSame($expected, $result);
		}


	}

	function testToGlyphFallback()
	{
		$this->tp->setFontAwesome(5);
		$result = $this->tp->toGlyph('fa-paypal.glyph');
		self::assertSame("<i class='fab fa-paypal' ></i> ", $result);

		$this->tp->setFontAwesome(6);
		$result = $this->tp->toGlyph('fa-paypal.glyph');
		self::assertSame("<i class='fab fa-paypal' ></i> ", $result);

		$result = $this->tp->toGlyph('fa-clock.glyph');
		self::assertSame("<i class='fas fa-clock' ></i> ", $result);

		$result = $this->tp->toGlyph('clock.glyph');
		self::assertSame("<i class='fas fa-clock' ></i> ", $result);


		$this->tp->setFontAwesome(5);
	}

	public function testToAvatar()
	{
		$icon = codecept_data_dir() . "icon_64.png";

		if (!is_dir(e_AVATAR_UPLOAD))
		{
			mkdir(e_AVATAR_UPLOAD, 0755, true);
		}

		if (!is_dir(e_AVATAR_DEFAULT))
		{
			mkdir(e_AVATAR_DEFAULT, 0755, true);
		}

		if (!copy($icon, e_AVATAR_UPLOAD . "avatartest.png"))
		{
			echo "Couldn't copy the avatar";
		}
		if (!copy($icon, e_AVATAR_DEFAULT . "avatartest.png"))
		{
			echo "Couldn't copy the avatar";
		}

		$tests = array(
			0 => array(
				'input'    => array('user_image' => '-upload-avatartest.png'),
				'parms'    => array('w' => 50, 'h' => 50, 'crop' => false),
				'expected' => array(
					"thumb.php?src=e_AVATAR%2Fupload%2Favatartest.png&amp;w=50&amp;h=50",
					"class='img-rounded rounded user-avatar'"
				)
			),
			1 => array(
				'input'    => array('user_image' => 'avatartest.png'),
				'parms'    => array('w' => 50, 'h' => 50, 'crop' => false),
				'expected' => array(
					"thumb.php?src=e_AVATAR%2Fdefault%2Favatartest.png&amp;w=50&amp;h=50",
					"class='img-rounded rounded user-avatar'"
				)
			),
			2 => array(
				'input'    => array('user_image' => ''),
				'parms'    => array('w' => 50, 'h' => 50, 'crop' => false),
				'expected' => array(
					"thumb.php?src=e_IMAGE%2Fgeneric%2Fblank_avatar.jpg&amp;w=50&amp;h=50",
					"class='img-rounded rounded user-avatar'",
					"alt=''"
				)
			),
			3 => array(
				'input'    => array('user_image' => 'https://mydomain.com/remoteavatar.jpg'),
				'parms'    => array('w' => 50, 'h' => 50, 'crop' => false,),
				'expected' => array(
					"src='https://mydomain.com/remoteavatar.jpg'",
					"class='img-rounded rounded user-avatar'",
					"width='50' height='50'",
				)
			),
			4 => array(
				'input'    => array('user_image' => '', 'user_id' => 1),
				'parms'    => array('w' => 50, 'h' => 50, 'crop' => false, 'link' => true),
				'expected' => array(
					"thumb.php?src=e_IMAGE%2Fgeneric%2Fblank_avatar.jpg&amp;w=50&amp;h=50",
					"class='img-rounded rounded user-avatar'",
					"<a class='e-tip' title=",
					e107::getUrl()->create('user/myprofile/edit')
				)
			),
			5 => array(
				'input'    => array('user_image' => 'avatartest.png'),
				'parms'    => array('w' => 30, 'h' => 20, 'crop' => true, 'shape' => 'rounded'),
				'expected' => array(
					"thumb.php?src=e_AVATAR%2Fdefault%2Favatartest.png&amp;aw=30&amp;ah=20",
					"class='img-rounded user-avatar'"
				)
			),
			6 => array(
				'input'    => array('user_image' => 'avatartest.png'),
				'parms'    => array('w' => 30, 'h' => 30, 'crop' => false, 'shape' => 'circle', 'alt' => 'mytitle'),
				'expected' => array(
					"thumb.php?src=e_AVATAR%2Fdefault%2Favatartest.png&amp;w=30&amp;h=30",
					"class='img-circle rounded-circle user-avatar'",
					"alt='mytitle'",
				)
			),

			7   => array(
				'input'     => array('user_image'=>'avatartest.png'),
				'parms'     => array('w'=>50, 'h'=>50, 'crop'=>true, 'base64'=>true, 'shape'=>'circle'),
				'expected'  => array(
								"src='data:image/png;base64,",
								"class='img-circle rounded-circle user-avatar'"
							)
			),

			8   => array(
				'input'     => array('user_image'=>'https://e107.org/e107_images/generic/blank_avatar.jpg'), // Test remote avatar
				'parms'     => array('w'=>50, 'h'=>50, 'crop'=>true, 'base64'=>true, 'shape'=>'circle'),
				'expected'  => array(
								"src='data:image/jpg;base64,",
								"class='img-circle rounded-circle user-avatar'"
							)
			),


		);

		// Stub the remote GET so the remote-avatar + base64 case (index #8) is
		// deterministic and offline. toAvatar() fetches remote images through
		// the e_file singleton; inject a double that returns fixed bytes.
		$registryId = 'core/e107/singleton/e_file';
		$originalFile = e107::getRegistry($registryId);
		$remoteBytes = file_get_contents($icon);
		$stubFile = $this->make('e_file', array(
			'getRemoteContent' => function () use ($remoteBytes) { return $remoteBytes; },
		));
		e107::setRegistry($registryId, $stubFile);

		try
		{
			foreach ($tests as $index => $var)
			{
				$result = $this->tp->toAvatar($var['input'], $var['parms']);
				foreach ($var['expected'] as $str)
				{
					self::assertStringContainsString($str, $result, "Failed on index #" . $index);
				}
			}
		}
		finally
		{
			// Restore the registry (null => removes our stub) so the shuffled
			// suite isn't polluted for later tests.
			e107::setRegistry($registryId, $originalFile);
		}


	}

	/**
	 * The avatar manager needs the file a user_image names rather than the url that
	 * renders it, and it must never be handed a path outside the avatar folders.
	 * @see https://github.com/e107inc/e107/issues/6023
	 */
	public function testToAvatarPath()
	{
		self::assertSame(e_AVATAR_DEFAULT . 'avatartest.png', $this->tp->toAvatarPath('avatartest.png'));
		self::assertSame(e_AVATAR_UPLOAD . 'avatartest.png', $this->tp->toAvatarPath('-upload-avatartest.png'));

		$rejected = array(
			'',
			'-upload-',
			'.',
			'..',
			'-upload-.',
			'-upload-..',
			'http://mydomain.com/remoteavatar.jpg',
			'https://mydomain.com/remoteavatar.jpg',
			'../../../class2.php',
			'-upload-../../../class2.php',
			'sub/avatartest.png',
			'sub\\avatartest.png',
			"avatartest.png\0.php",
			null,
			array('avatartest.png'),
		);

		foreach ($rejected as $image)
		{
			self::assertSame('', $this->tp->toAvatarPath($image), 'Resolved a path for ' . var_export($image, true));
		}
	}

	/**
	 * An administrator's alt text carries the stored name without its -upload-
	 * prefix, as it did when toAvatar() stripped the prefix itself.
	 */
	public function testToAvatarKeepsTheUploadedNameInTheAdminAltText()
	{
		if (!deftrue('ADMIN'))
		{
			self::markTestSkipped('toAvatar() only puts the raw user_image in alt for an administrator.');
		}

		if (!is_dir(e_AVATAR_UPLOAD))
		{
			mkdir(e_AVATAR_UPLOAD, 0755, true);
		}

		copy(codecept_data_dir() . 'icon_64.png', e_AVATAR_UPLOAD . 'avatartest.png');

		$parms = array('w' => 50, 'h' => 50, 'crop' => false);
		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => '-upload-avatartest.png'), $parms));

		self::assertEquals('avatartest.png', $img->getAttribute('alt'));
	}

	/**
	 * Parse an {@see e_parse::toAvatar()} result and return its img element.
	 * @param string $html
	 * @return DOMElement
	 */
	private function avatarTag($html)
	{
		$doc = new DOMDocument();
		$doc->loadHTML('<body>' . $html . '</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

		return $doc->getElementsByTagName('img')->item(0);
	}

	/**
	 * A remote avatar whose host has gone away must fall back to the generic
	 * avatar in the browser, without the server ever fetching the URL itself.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarRemoteImageCarriesAClientSideFallback()
	{
		$parms = array('w' => 50, 'h' => 50, 'crop' => false);

		$remote = $this->avatarTag($this->tp->toAvatar(array('user_image' => 'https://mydomain.com/remoteavatar.jpg'), $parms));

		self::assertEquals('https://mydomain.com/remoteavatar.jpg', $remote->getAttribute('src'));

		$onError = $remote->getAttribute('onerror');

		self::assertStringStartsWith("this.onerror=null;this.src='", $onError);
		self::assertStringEndsWith("';", $onError);
		self::assertStringContainsString('thumb.php?src=e_IMAGE%2Fgeneric%2Fblank_avatar.jpg&w=50&h=50', $onError);
		self::assertStringNotContainsString('&amp;', $onError);

		$local = $this->avatarTag($this->tp->toAvatar(array('user_image' => 'avatartest.png'), $parms));

		self::assertFalse($local->hasAttribute('onerror'));
	}

	/**
	 * A remote avatar URL is encoded as an attribute value, so a quote or an
	 * ampersand in it survives the round trip instead of ending the attribute.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarEncodesTheRemoteImageUrl()
	{
		$image = "https://mydomain.com/remoteavatar.jpg?x=1&y=2'";

		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => $image), array('w' => 50, 'h' => 50, 'crop' => false)));

		self::assertEquals($image, $img->getAttribute('src'));
	}

	/**
	 * A remote avatar URL is a URL and not template text, so an {e_...} token in
	 * one stays as it was typed instead of expanding into a local path.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarLeavesConstantsInTheRemoteImageUrlAlone()
	{
		$image = 'https://mydomain.com/{e_IMAGE}remoteavatar.jpg';

		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => $image), array('w' => 50, 'h' => 50, 'crop' => false)));

		self::assertEquals($image, $img->getAttribute('src'));
	}

	/**
	 * An administrator sees the raw user_image as the alt text, so it has to be
	 * encoded as an attribute value rather than dropped between quotes.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarEncodesTheAdminAltText()
	{
		if (!deftrue('ADMIN'))
		{
			self::markTestSkipped('toAvatar() only puts the raw user_image in alt for an administrator.');
		}

		$image = 'https://mydomain.com/remoteavatar.jpg?q="x';

		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => $image), array('w' => 50, 'h' => 50, 'crop' => false)));

		self::assertEquals($image, $img->getAttribute('alt'));
	}

	/**
	 * The caller's id and style reach the tag as attribute values, quotes and all.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarEncodesIdAndStyle()
	{
		$parms = array(
			'w'     => 50,
			'h'     => 50,
			'crop'  => false,
			'id'    => "av'1",
			'style' => "background:url('x.png')",
		);

		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => 'avatartest.png'), $parms));

		self::assertEquals("av'1", $img->getAttribute('id'));
		self::assertEquals("background:url('x.png')", $img->getAttribute('style'));
	}

	/**
	 * {USER_AVATAR=picture.png} reaches toAvatar() with a string where the
	 * options array is expected, so nothing may subscript $options by reference.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarAcceptsStringOptionsFromAShortcode()
	{
		$image = 'https://mydomain.com/remoteavatar.jpg';

		$img = $this->avatarTag($this->tp->toAvatar(array('user_image' => $image), $image));

		self::assertEquals($image, $img->getAttribute('src'));
	}

	/**
	 * A remote avatar embedded as base64 cannot fail to load, so it is left
	 * without the fallback attribute.
	 * @see https://github.com/e107inc/e107/pull/5311
	 */
	public function testToAvatarBase64RemoteImageCarriesNoFallback()
	{
		$registryId = 'core/e107/singleton/e_file';
		$originalFile = e107::getRegistry($registryId);
		$remoteBytes = file_get_contents(codecept_data_dir() . 'icon_64.png');
		$stubFile = $this->make('e_file', array(
			'getRemoteContent' => function () use ($remoteBytes) { return $remoteBytes; },
		));
		e107::setRegistry($registryId, $stubFile);

		try
		{
			$result = $this->tp->toAvatar(
				array('user_image' => 'https://mydomain.com/remoteavatar.jpg'),
				array('w' => 50, 'h' => 50, 'crop' => false, 'base64' => true)
			);
		}
		finally
		{
			e107::setRegistry($registryId, $originalFile);
		}

		$img = $this->avatarTag($result);

		self::assertStringStartsWith('data:image/jpg;base64,', $img->getAttribute('src'));
		self::assertFalse($img->hasAttribute('onerror'));
	}

	/**
	 * The hd option doubles an avatar's dimensions, a default height included.
	 * @see https://github.com/e107inc/e107/issues/6060
	 */
	public function testToAvatarHdWithoutAnExplicitHeight()
	{
		$found = $this->parserState();
		e107::getParser()->thumbHeight(0);

		try
		{
			$img = $this->avatarTag($this->tp->toAvatar(
				array('user_image' => 'https://mydomain.com/remoteavatar.jpg'),
				array('w' => 50, 'hd' => true)
			));

			self::assertEquals('50', $img->getAttribute('width'));
			self::assertFalse($img->hasAttribute('height'));
			self::assertStringContainsString('w=100&h=0', $img->getAttribute('onerror'));

			$sized = $this->avatarTag($this->tp->toAvatar(
				array('user_image' => 'https://mydomain.com/remoteavatar.jpg'),
				array('w' => 50, 'h' => 50, 'hd' => true)
			));

			self::assertEquals('50', $sized->getAttribute('width'));
			self::assertEquals('50', $sized->getAttribute('height'));
			self::assertStringContainsString('w=100&h=100', $sized->getAttribute('onerror'));
		}
		finally
		{
			$this->restoreParserState($found);
		}
	}

	public function testToIcon()
	{
		$icon = codecept_data_dir() . "icon_64.png";

		if (!copy($icon, e_MEDIA_IMAGE . "icon_64.png"))
		{
			echo "Couldn't copy the icon";
		}
		if (!copy($icon, e_MEDIA_ICON . "icon_64.png"))
		{
			echo "Couldn't copy the icon";
		}

		$tests = array(
			0 => array('input' => '{e_IMAGE}e107_icon_32.png', 'parms' => null, 'expected' => '/e107_images/e107_icon_32.png'),
			1 => array('input' => '{e_MEDIA_IMAGE}icon_64.png', 'parms' => null, 'expected' => 'thumb.php?src=e_MEDIA_IMAGE'),
			2 => array('input' => '{e_MEDIA_ICON}icon_64.png', 'parms' => null, 'expected' => '/e107_media/000000test/icons/icon_64.png'),
			3 => array('input' => '{e_PLUGIN}gallery/images/gallery_32.png', 'parms' => null, 'expected' => '/e107_plugins/gallery/images/gallery_32.png'),
			4 => array('input' => 'config_16.png', 'parms' => array('legacy' => "{e_IMAGE}icons/"), 'expected' => '/e107_images/icons/config_16.png'),
		);

		foreach ($tests as $var)
		{
			$result = $this->tp->toIcon($var['input'], $var['parms']);
			self::assertStringContainsString($var['expected'], $result);
		}
	}

	public function testToIconKeepsQuotesInAnAddress()
	{
		foreach(array("cups/tea' & \"milk\" <b>.png", 'cups/tea&#039; &amp; &quot;milk&quot; &lt;b&gt;.png') as $address)
		{
			self::assertSame("<img class='icon' src='cups/tea&#039; &amp; &quot;milk&quot; &lt;b&gt;.png' alt='tea&#039; &amp; &quot;milk&quot; &lt;b&gt;.png'  />", $this->tp->toIcon($address));
		}
	}

	public function testToImage()
	{
		$src = "{e_PLUGIN}gallery/images/butterfly.jpg";
		$this->tp->setThumbSize(80, 80); // set defaults.

		// test with defaults set above.
		$result = $this->tp->toImage($src);
		self::assertStringContainsString('butterfly.jpg&amp;w=80&amp;h=80', $result); // src
		self::assertStringContainsString('butterfly.jpg&amp;w=320&amp;h=320', $result); // srcset 4x the size on small images.

		// test overriding of defaults.
		$override = array('w' => 800, 'h' => 0);
		$result2 = $this->tp->toImage($src, $override);
		self::assertStringContainsString('butterfly.jpg&amp;w=800&amp;h=0', $result2); // src
		self::assertStringContainsString('Fbutterfly.jpg&amp;w=1600&amp;h=0', $result2); // srcset


		$override = array('w' => 0, 'h' => 0); // display image without resizing
		$result3 = $this->tp->toImage($src, $override);
		self::assertStringContainsString('Fbutterfly.jpg&amp;w=0&amp;h=0', $result3); // src

		$result4 = $this->tp->toImage($src, ['loading' => 'lazy']);
		self::assertStringContainsString('loading="lazy"', $result4); // src

		$result5 = $this->tp->toImage($src, ['type' => 'webp']);
		self::assertStringContainsString('&amp;type=webp', $result5); // src

		$result6 = $this->tp->toImage($src, ['return' => 'url']);
		self::assertStringContainsString('http', $result6); // src

		$tests = array(
			0 => array(
				'src'      => '{e_PLUGIN}gallery/images/butterfly.jpg',
				'parms'    => array('w' => 300, 'alt' => "Custom"),
				'expected' => '<img class="img-responsive img-fluid" src="thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=300&amp;h=0" alt="Custom" srcset="thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=600&amp;h=0 2x" width="300"  />'
			),

		);

		foreach ($tests as $index => $var)
		{
			$result = $this->tp->toImage($var['src'], $var['parms']);
			$result = preg_replace('/"([^"]*)thumb.php/', '"thumb.php', $result);
			self::assertSame($var['expected'], $result);

		}


		// news image scenario with empty value.
		$srcPath = '';
		$imgParms = array(
			'class'         => 'news-image',
			'alt'           => 'placeholder image',
			'style'         => 'display:block',
			'placeholder'   => 1,
			'legacy'        => '{e_IMAGE}newspost_images',
			'w'             => 400,
			'h'             => 325
		);

		$result = $this->tp->toImage($srcPath, $imgParms);
		$expected = '<img class="news-image" src="/thumb.php?src=&amp;w=400&amp;h=325" alt="placeholder image" width="400" height="325" style="display:block"  />';
		self::assertSame($expected, $result);
	}

	/**
	 * Every operand of the <img> statement is encoded where it is written, the src path and srcset included.
	 */
	public function testToImageAttributeInjection()
	{
		$src = '{e_PLUGIN}gallery/images/butterfly.jpg';
		$breakout = '" onload="alert(1)';

		$parm = array(
			'w'       => 0,
			'h'       => 0,
			'id'      => 'x'.$breakout,
			'class'   => 'x'.$breakout,
			'alt'     => 'x'.$breakout,
			'style'   => 'width:1px;'.$breakout,
			'title'   => 'x'.$breakout,
			'loading' => 'lazy'.$breakout,
			'referrerpolicy' => 'origin'.$breakout,
			'width'   => '1'.$breakout,
			'height'  => '1'.$breakout,
		);

		$result = $this->tp->toImage($src, $parm);
		$result = preg_replace('/"([^"]*)thumb.php/', '"thumb.php', $result);

		$expected = '<img id="x&quot; onload=&quot;alert(1)" class="x&quot; onload=&quot;alert(1)"'
			.' src="thumb.php?src=e_PLUGIN%2Fgallery%2Fimages%2Fbutterfly.jpg&amp;w=0&amp;h=0"'
			.' alt="x&quot; onload=&quot;alert(1)"'
			.' width="1&quot; onload=&quot;alert(1)" height="1&quot; onload=&quot;alert(1)"'
			.' style="width:1px;&quot; onload=&quot;alert(1)"'
			.' loading="lazy&quot; onload=&quot;alert(1)"'
			.' referrerpolicy="origin&quot; onload=&quot;alert(1)"'
			.' title="x&quot; onload=&quot;alert(1)"  />';

		self::assertSame($expected, $result);
		self::assertStringNotContainsString($breakout, $result);
	}

	/**
	 * The sink encodes what it is given; it does not validate it, and it does not encode it twice.
	 */
	public function testToImageKeepsLegacyAttributeValues()
	{
		$src = '{e_PLUGIN}gallery/images/butterfly.jpg';

		$parm = array(
			'w'      => 0,
			'h'      => 0,
			'class'  => 'salt &amp; pepper',
			'title'  => "Ben&#039;s",
			'width'  => '50%',
			'height' => 'auto',
		);

		$result = $this->tp->toImage($src, $parm);

		self::assertStringContainsString('class="salt &amp; pepper"', $result);
		self::assertStringContainsString('title="Ben&#039;s"', $result);
		self::assertStringContainsString('width="50%"', $result);
		self::assertStringContainsString('height="auto"', $result);
	}

	/**
	 * The src path and the srcset are operands like the rest, and a caller may hand either of them a quote.
	 */
	public function testToImageEncodesThePathAndSrcset()
	{
		$breakout = '" onwheel="alert(1)';

		$parm = array('srcset' => 'b' . $breakout . '.gif 2x');

		$result = $this->tp->toImage('http://example.com/a' . $breakout . '.gif', $parm);

		$expected = '<img class="img-responsive img-fluid"'
			. ' src="http://example.com/a&quot; onwheel=&quot;alert(1).gif"'
			. ' alt="a&quot; onwheel=&quot;alert(1).gif"'
			. ' srcset="b&quot; onwheel=&quot;alert(1).gif 2x"  />';

		self::assertSame($expected, $result);
		self::assertStringNotContainsString($breakout, $result);
	}

	/**
	 * thumbUrl() and thumbSrcSet() mint an &amp; of their own, and the encoder has to leave it as one.
	 */
	public function testToImageLeavesItsOwnThumbnailUrlsAlone()
	{
		$result = $this->tp->toImage('{e_MEDIA_IMAGE}2020-12/b.gif', array('w' => 100, 'h' => 100));
		$result = preg_replace('/"([^"]*)thumb.php/', '"thumb.php', $result);

		$expected = '<img class="img-responsive img-fluid"'
			. ' src="thumb.php?src=e_MEDIA_IMAGE%2F2020-12%2Fb.gif&amp;w=100&amp;h=100"'
			. ' alt="b.gif"'
			. ' srcset="thumb.php?src=e_MEDIA_IMAGE%2F2020-12%2Fb.gif&amp;w=200&amp;h=200 2x"'
			. ' width="100" height="100"  />';

		self::assertSame($expected, $result);
	}

	/**
	 * The route the advisory names: a member's file name appended raw to a SEF media URL by thumbUrlSEF().
	 */
	public function testToImageEncodesTheSefMediaPath()
	{
		$breakout = '" onwheel="alert(1)';

		$this->tp->setmodRewriteMedia(true);
		$result = $this->tp->toImage('{e_MEDIA_IMAGE}2020-12/a' . $breakout . '.gif', array('w' => 100, 'h' => 100));
		$this->tp->setmodRewriteMedia(false);

		self::assertStringContainsString('/100x100/2020-12/a&quot; onwheel=&quot;alert(1).gif"', $result);
		self::assertStringContainsString('/200x200/2020-12/a&quot; onwheel=&quot;alert(1).gif', $result);
		self::assertStringNotContainsString($breakout, $result);
	}

	/**
	 * @return array<string, array{string, string}> a file name, then the pattern of the encoded URL {@see e_parse::thumbUrl()} gives for it
	 */
	public function encodedThumbnailsUnderSefMediaUrls()
	{
		$sef = '#/media/img/[-A-Za-z0-9+/]*={0,3}\.%s$#';
		$plain = '#/thumb\.php\?id=[-A-Za-z0-9+/]*={0,3}$#';

		return array(
			'a png'                        => array('2_photo.png', sprintf($sef, 'png')),
			'a jpeg in capitals'           => array('2_photo.JPEG', sprintf($sef, 'jpg')),
			'no extension, as phpBB names' => array('2_5f1e0c9a', $plain),
			'an extension the rule skips'  => array('2_photo.webp', $plain),
			'markup after the last dot'    => array("2_photo.png' autofocus onfocus='alert(1)", $plain),
		);
	}

	/**
	 * @dataProvider encodedThumbnailsUnderSefMediaUrls
	 * @param string $file
	 * @param string $pattern
	 */
	public function testAnEncodedThumbnailUrlIsOneTheRewriteRuleServes($file, $pattern)
	{
		$this->tp->setmodRewriteMedia(true);

		$url = $this->tp->thumbUrl(e_MEDIA.'plugins/forum/attachments/user_000002/'.$file, 'w=0&x=1', true);

		self::assertMatchesRegularExpression($pattern, $url);
	}

	/**
	 * @return array[] the name of {@see e_parse::toImage()} or {@see e_parse::toIcon()}, then a file and the parameters to call it with
	 */
	public function picturesGivenAReferrerPolicy()
	{
		return array(
			'a remote image'        => array('toImage', 'https://e107.org/e107tests/preview.jpg', array('w' => 375, 'h' => 211, 'crop' => 1, 'class' => 'thumbnail e-thumb')),
			'an image of this site' => array('toImage', '{e_IMAGE}admin_images/nopreview.png', array('w' => 375, 'h' => 211, 'crop' => 1, 'class' => 'thumbnail e-thumb fallback')),
			'a remote icon'         => array('toIcon', 'https://e107.org/e107tests/icon_32.png', array()),
			'an icon of this site'  => array('toIcon', '{e_IMAGE}e107_icon_32.png', array()),
		);
	}

	/**
	 * @dataProvider picturesGivenAReferrerPolicy
	 * @param string $method
	 * @param string $file
	 * @param array $parm
	 */
	public function testAReferrerPolicyIsAddedToThePictureAndNothingElseChanges($method, $file, array $parm)
	{
		$base = $this->tp->$method($file, $parm);
		$html = $this->tp->$method($file, $parm + array('referrerpolicy' => 'no-referrer'));

		self::assertOnlyTheReferrerPolicyWasAdded(1, $base, $html);
	}

	public function testToIconEncodesTheReferrerPolicy()
	{
		$result = $this->tp->toIcon('https://e107.org/e107tests/icon_32.png', array('referrerpolicy' => "origin' onload='alert(1)"));

		self::assertStringContainsString(" referrerpolicy='origin&#039; onload=&#039;alert(1)' ", $result);
	}

	public function testThumbSrcSet()
	{
		$src = "{e_PLUGIN}gallery/images/butterfly.jpg";
		$parms = array('w' => 800, 'h' => 0, 'size' => '2x');

		$result = $this->tp->thumbSrcSet($src, $parms);
		self::assertStringContainsString('butterfly.jpg&amp;w=1600&amp;h=0', $result);

		$this->tp->setThumbSize(80, 80); // set defaults.

		$result2 = $this->tp->thumbSrcSet($src, $parms); // testing overrides
		self::assertStringContainsString('butterfly.jpg&amp;w=1600&amp;h=0', $result2);

		$result3 = $this->tp->thumbSrcSet($src, array('w' => 800, 'size' => '2x')); // testing overrides without 'h' being set.
		self::assertStringContainsString('butterfly.jpg&amp;w=1600&amp;h=0', $result3);

		$result4 = $this->tp->thumbSrcSet($src); // no overrides
		self::assertStringContainsString('butterfly.jpg&amp;w=160&amp;h=160', $result4);

	}

	public function testPreFilterRunsBbcodeSaveHandlersOnTextThatAlsoContainsHtml()
	{
		$payload = '[img height=bogus]{e_THEME}bootstrap3/images/logo.png[/img]';

		$filtered = $this->tp->preFilter($payload);
		self::assertSame('[img]{e_THEME}bootstrap3/images/logo.png[/img]', $filtered);

		self::assertSame('<b>hi</b>' . $filtered, $this->tp->preFilter('<b>hi</b>' . $payload));
	}

	public function testPreFilterRunsBbcodeSaveHandlersOnTextWhoseOnlyBbcodeIsNotOneOfTheNine()
	{
		$payload = '[youtube]https://www.youtube.com/watch?v=dQw4w9WgXcQ[/youtube]';

		self::assertSame('[youtube]dQw4w9WgXcQ[/youtube]', $this->tp->preFilter($payload));
	}

	public function testToTextConvertsBbcodeThatIsNotOneOfTheNine()
	{
		self::assertSame('See click here please', $this->tp->toText('See [url=https://example.com/p]click here[/url] please'));
	}

	public function testIsBBcode()
	{
		$tests = array(
			0 => array("My Simple Text", false), // input , expected result
			1 => array("<hr />", false),
			2 => array("[b]Bbcode[/b]", true),
			3 => array("<div class='something'>[code]something[/code]</div>", true),
			4 => array("[code]&lt;b&gt;someting&lt;/b&gt;[/code]", true),
			5 => array("[html]something[/html]", false),
			6 => array("http://something.com/index.php?what=ever", false),
			7 => array("<b>hi</b>[img height=1]{e_THEME}logo.png[/img]", true),
			8 => array("1<2>3 [b]Bbcode[/b]", true),
			9 => array("See [url=https://example.com/p]click here[/url] please", true),
			10 => array("Watch this [youtube]dQw4w9WgXcQ[/youtube] now", true),
			11 => array("He said [quote]something quoted[/quote] earlier", true),
			12 => array("[list][*]one[*]two[/list]", true),
			13 => array("[size2]bigger[/size2]", true),
			14 => array("[QUOTE]Shouting[/QUOTE]", true),
			15 => array("[notabbcode]something[/notabbcode]", false),
			16 => array("[php]echo 1;[/php]", false),
			17 => array("[b]never closed", false),
			18 => array("[youtube=600]dQw4w9WgXcQ[/youtube=600]", true), // the parser matches a parameter on a closing tag too
			19 => array("[//b]", false),
			20 => array("[/ b]", false),
			21 => array("[b]the log lives at [/var/log/syslog[/b] on that box", true),
			22 => array("[code]run cd [/home/user[/code] to get there", true),
			23 => array("[b]hello there[/zzz[/b]", true)
		);


		foreach ($tests as $val)
		{
			list($input, $expected) = $val;
			$actual = $this->tp->isBBcode($input);

			self::assertEquals($expected, $actual, $input);
		}

	}

	public function testIsHtml()
	{
		$tests = array(
			0 => array("My Simple Text", false), // input , expected result
			1 => array("<hr />", true),
			2 => array("[b]Bbcode[/b]", false),
			3 => array("<div class='something'>[code]something[/code]</div>", true),
			4 => array("[code]&lt;b&gt;someting&lt;/b&gt;[/code]", false),
			5 => array("[html]something[/html]", true),
			6 => array("http://something.com/index.php?what=ever", false),
			7 => array("< 200", false),
			8 => array("<200>", true),
		);


		foreach ($tests as $val)
		{
			list($input, $expected) = $val;
			$actual = $this->tp->isHtml($input);

			self::assertEquals($expected, $actual, $input);
		}


	}

	public function testIsImage()
	{
		self::assertTrue($this->tp->isImage('/path-to-file/myfile.jpg'));
		self::assertFalse($this->tp->isImage('/path-to-file/myfile.mov'));

	}

	public function testtoAudio()
	{
		$expected = '<audio controls style="max-width:100%" >
<source src="/e107_media/000000test/myfile.mp3" type="audio/mpeg">
Your browser does not support the audio tag.
</audio>';

		$result = $this->tp->toAudio('{e_MEDIA}myfile.mp3');
		self::assertEquals($expected, $result);

		$expected = '<audio controls style="max-width:100%" >
<source src="/e107_media/000000test/myfile.wav" type="audio/wav">
Your browser does not support the audio tag.
</audio>';

		$result = $this->tp->toAudio('{e_MEDIA}myfile.wav');
		self::assertEquals($expected, $result);

		// Override mime.
		$expected = '<audio controls style="max-width:100%" >
<source src="/e107_media/000000test/myfile.php" type="audio/wav">
Your browser does not support the audio tag.
</audio>';

		$result = $this->tp->toAudio('{e_MEDIA}myfile.php', ['mime' => 'audio/wav']);
		self::assertEquals($expected, $result);

	}


	public function testToVideo()
	{
		$tests = [
			0 => [
				'file'      => '{e_MEDIA}myfile.mp4',
				'parms'     =>[],
				'expected'  => '<video width="320" height="240" controls>'
				],

			1 => [
				'file'      => '{e_MEDIA}myfile.mp4',
				'parms'     =>['w'=>500],
				'expected'  => '<video width="500" height="240" controls>'
				],

			2 => [
				'file'      => '{e_MEDIA}myfile.mp4',
				'parms'     =>['w'=>300, 'h'=>0],
				'expected'  => '<video width="300" height="auto" controls>'
				],

			3 => [
				'file'      => '{e_MEDIA}myfile.mp4',
				'parms'     =>['w'=>300, 'h'=>'auto'],
				'expected'  => '<video width="300" height="auto" controls>'
				],
		];

		foreach ($tests as $index => $var)
		{
			$result = $this->tp->toVideo($var['file'], $var['parms']);
			self::assertStringContainsString($var['expected'], $result, 'Failed on index #'.$index);
		}


	}

	/**
	 * The file path is printed into a src, and a caller may hand it a quote or an entity it already encoded.
	 */
	public function testToVideoEncodesTheFilePath()
	{
		$breakout = '" onwheel="alert(1)';

		$result = $this->tp->toVideo('http://example.com/a' . $breakout . '.mp4');

		self::assertStringContainsString('src="http://example.com/a&quot; onwheel=&quot;alert(1).mp4"', $result);
		self::assertStringNotContainsString($breakout, $result);

		$result = $this->tp->toVideo('http://example.com/tom&amp;jerry.mp4');

		self::assertStringContainsString('src="http://example.com/tom&amp;jerry.mp4"', $result);
	}

	public function testMakeClickable()
	{
		$email = 'myemail@somewhere.com.tk';

		$tp = $this->tp;

		// ----

		$result = $tp->makeClickable($email, 'email', array('sub' => '[email]'));

		self::assertStringContainsString('[email]</a>', $result);

		// -----

		$result = $tp->makeClickable($email, 'email', array('sub' => 'fa-envelope.glyph'));
		self::assertStringContainsString("fa-envelope' ></i></a>", $result);

		// links standard.
		$tests = array(
			array("before www.somewhere.com after", 'before <a class="e-url" href="http://www.somewhere.com" >www.somewhere.com</a> after'),
			array("before http://something.com after", 'before <a class="e-url" href="http://something.com" >http://something.com</a> after'),
			array("before https://someplace.com after", 'before <a class="e-url" href="https://someplace.com" >https://someplace.com</a> after'),
			array("before (www.something.com) after", 'before (<a class="e-url" href="http://www.something.com" >www.something.com</a>) after'),
			array('', ''),
		);

		foreach ($tests as $row)
		{
			list($sample, $expected) = $row;
			$result = $tp->makeClickable($sample, 'url');
			self::assertEquals($expected, $result);
		}

		// links with substituion..
		$tests = array(
			array("before www.somewhere.com after", 'before <a class="e-url" href="http://www.somewhere.com" >[link]</a> after'),
			array("before http://something.com after", 'before <a class="e-url" href="http://something.com" >[link]</a> after'),
			array("before https://someplace.com after", 'before <a class="e-url" href="https://someplace.com" >[link]</a> after'),
			array("before (www.something.com) after", 'before (<a class="e-url" href="http://www.something.com" >[link]</a>) after'),
		);

		foreach ($tests as $row)
		{
			list($sample, $expected) = $row;
			$result = $tp->makeClickable($sample, 'url', array('sub' => '[link]'));
			self::assertEquals($expected, $result);
		}

		// links with substituion and target.
		$tests = array(
			array("before www.somewhere.com after", 'before <a class="e-url" href="http://www.somewhere.com" target="_blank">[link]</a> after'),
			array("before http://something.com after", 'before <a class="e-url" href="http://something.com" target="_blank">[link]</a> after'),
			array("before https://someplace.com after", 'before <a class="e-url" href="https://someplace.com" target="_blank">[link]</a> after'),
			array("before (www.something.com) after", 'before (<a class="e-url" href="http://www.something.com" target="_blank">[link]</a>) after'),
		);

		foreach ($tests as $row)
		{
			list($sample, $expected) = $row;
			$result = $tp->makeClickable($sample, 'url', array('sub' => '[link]', 'ext' => true));
			self::assertEquals($expected, $result);
		}


	}

	public function testMakeClickableLinksAnAddressFoundInsideAnotherOnlyOnce()
	{
		$html = html_entity_decode($this->tp->makeClickable('a@b.co, xa@b.com', 'email'), ENT_QUOTES, 'UTF-8');

		preg_match_all("#href='([^']*)'#", $html, $links);

		self::assertSame(array('mailto:a@b.co', 'mailto:xa@b.com'), $links[1]);
		self::assertSame('@, @', strip_tags($html));
	}

	public function testMakeClickableReadsTheTextOnceHoweverManyAddressesItHolds()
	{
		$texts = array(
			str_repeat('a@b.c ', 15000),
			str_repeat('a@a.' . str_repeat('.', 27) . '<br />', 3000),
		);

		foreach ($texts as $text)
		{
			$before = getrusage();

			$this->tp->makeClickable($text, 'email');

			$after = getrusage();
			self::assertLessThan(3, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
		}
	}
	public function testMakeClickableFindsALinkAfterALongWordThatIsNone()
	{
		$limit = ini_set('pcre.backtrack_limit', '1000');
		$html = $this->tp->makeClickable(str_repeat('a', 5000) . ':// https://e107.org', 'url');
		ini_set('pcre.backtrack_limit', $limit);

		self::assertStringContainsString('href="https://e107.org"', $html);
	}

	public function testMakeClickableKeepsATextThePatternEngineGivesUpOn()
	{
		$texts = array(
			'email' => 'see a@b.' . str_repeat('.', 3000) . ' end',
			'url'   => 'see ' . str_repeat('a', 3000) . ' www. end',
		);
		$limit = ini_set('pcre.backtrack_limit', '1');
		$shown = array();

		foreach ($texts as $type => $text)
		{
			$shown[$type] = $this->tp->makeClickable($text, $type);
		}

		ini_set('pcre.backtrack_limit', $limit);

		self::assertSame($texts, $shown);
	}


	public function testMakeClickableLeavesAnAddressThatCanExecuteAsText()
	{
		foreach (array('javascript://x%0Aalert(1)', 'JavaScript://x%0Aalert(1)', 'vbscript://x%0Amsgbox(1)') as $address)
		{
			$sample = 'before ' . $address . ' after';

			self::assertEquals($sample, $this->tp->makeClickable($sample, 'url'), 'Linked ' . $address);
			self::assertEquals($sample, $this->tp->makeClickable($sample, 'url', array('sub' => '[link]', 'ext' => true)), 'Linked ' . $address . ' with a substitute');
		}

		$expected = 'before <a class="e-url" href="ftps://example.com/x" >ftps://example.com/x</a> after';
		self::assertEquals($expected, $this->tp->makeClickable('before ftps://example.com/x after', 'url'), 'An ftps url stopped being linked');
	}

	public function testObfuscateEncodesEveryCharacterThatCouldEndAnAttributeOrOpenATag()
	{
		$reserved = str_repeat('\'"<>&', 100);

		$obfuscated = $this->tp->obfuscate($reserved);

		self::assertSame('', preg_replace('/&#(?:\d+|x[0-9a-f]+);/', '', $obfuscated));
		self::assertSame($reserved, html_entity_decode($obfuscated, ENT_QUOTES, 'UTF-8'));
	}

	/**
	 * @dataProvider storedApostrophes
	 * @param string $address as it is stored
	 */
	public function testEmailObfuscateKeepsAnAddressWithAnApostropheInItsLink($address)
	{
		$html = '';

		for ($i = 0; $i < 50; $i++)
		{
			$html .= $this->tp->emailObfuscate($address);
		}

		$document = new DOMDocument();
		$document->loadHTML($html);
		$links = $document->getElementsByTagName('a');

		self::assertSame(50, $links->length);

		foreach ($links as $link)
		{
			self::assertSame("mailto:o'neill@example.com", $link->getAttribute('href'));
			self::assertSame("o'neill", $link->getAttribute('data-user'));
		}
	}

	/**
	 * @return array
	 */
	public function storedApostrophes()
	{
		return array(
			'as it was typed' => array("o'neill@example.com"),
			'encoded'         => array('o&#039;neill@example.com'),
		);
	}

	public function testMakeClickablePrintsTheSubstituteLinkTextAsWritten()
	{
		$html = $this->tp->makeClickable('see http://x.example/p and www.y.example/q and ftp.z.example/r here', 'url', array('sub' => 'Price $5 \\1'));

		$expected = 'see <a class="e-url" href="http://x.example/p" >Price $5 \\1</a>'
			. ' and <a class="e-url" href="http://www.y.example/q" >Price $5 \\1</a>'
			. ' and <a class="e-url" href="ftp://ftp.z.example/r" >Price $5 \\1</a> here';

		self::assertSame($expected, $html);
	}

	public function testClickableLinksInPlaceNeverCarryAnAddressThatCanExecute()
	{
		$restore = $this->withCorePrefs(array('make_clickable' => 1, 'link_replace' => 1, 'links_new_window' => 0, 'link_text' => ''));

		try
		{
			$tp = $this->make('e_parse');
			$tp->__construct();

			$html = $tp->toHTML($tp->toDB('Notes at javascript://x%0Aalert(1) and at https://example.com/notes'), true, 'USER_BODY');

			self::assertStringNotContainsString('href="javascript', $html, 'A member\'s javascript: address was linked: ' . $html);
			self::assertStringContainsString('<a class="e-url" href="https://example.com/notes" >', $html, 'An ordinary address stopped being linked: ' . $html);
		}
		finally
		{
			$restore();
		}
	}

	public function testMakeClickableSkipsMarkup()
	{
		$tp = $this->tp;

		$untouched = array(
			'email' => array(
				"<a class='e-email' href='mailto:john@example.com'>john@example.com</a>" => 'an address between an <a> and its </a>',
				'<a href="#">john@example.com'                                          => 'an address after an <a> that is never closed',
				"<img src='x.png' alt='a > john@example.com' />"                         => 'an address inside a quoted attribute holding a >',
				'<img src="x.png" alt="john@example.com" />'                             => 'an address inside an attribute',
			),
			'url'   => array(
				'<a href="#">visit www.example.com</a>' => 'a url between an <a> and its </a>',
				'<b>bold</b>www.example.com'            => 'a url running straight on from a tag',
			),
		);

		foreach ($untouched as $type => $samples)
		{
			foreach ($samples as $sample => $why)
			{
				self::assertEquals($sample, $tp->makeClickable($sample, $type), 'Rewrote ' . $why);
			}
		}

		$result = $tp->makeClickable('<a href="#">click</a> john@example.com', 'email');
		self::assertStringContainsString("<a class='e-email' ", $result, 'An address after a closed link was left alone');

		$expected = 'first line' . E_NL . '<a class="e-url" href="http://www.example.com" >www.example.com</a>';
		self::assertEquals($expected, $tp->makeClickable('first line' . E_NL . 'www.example.com', 'url'), 'A url after a line break was left alone');

		$expected = '<a class="e-url" href="http://example.com" >http://example.com</a>' . E_NL . 'next';
		self::assertEquals($expected, $tp->makeClickable('http://example.com' . E_NL . 'next', 'url'), 'A line break was swallowed into the url');

		$expected = 'first line' . E_NL . '<a class="e-url" href="http://WWW.EXAMPLE.COM" >WWW.EXAMPLE.COM</a>';
		self::assertEquals($expected, $tp->makeClickable('first line' . E_NL . 'WWW.EXAMPLE.COM', 'url'), 'An upper case www. url stopped being linked');

		$expected = 'first line' . E_NL . '<a class="e-url" href="FTP://FTP.EXAMPLE.COM" >FTP.EXAMPLE.COM</a>';
		self::assertEquals($expected, $tp->makeClickable('first line' . E_NL . 'FTP.EXAMPLE.COM', 'url'), 'An upper case ftp. url stopped being linked');
	}

	public function testEmailBbcodesWithMakeClickableOn()
	{
		$restore = $this->withCorePrefs(array('make_clickable' => 1));

		try
		{
			$samples = array(
				'[email]john@example.com[/email]',
				'[email=john@example.com]Mail me[/email]',
				'[link=mailto:john@example.com]Mail me[/link]',
			);

			foreach ($samples as $sample)
			{
				$tp = $this->make('e_parse');
				$tp->__construct();

				$result = $tp->toHTML($sample, true);

				self::assertStringContainsString('"john"+"@"+"example.com"', $result, 'Address lost from ' . $sample);
				self::assertStringNotContainsString("class='e-email'", $result, 'Nested link produced by ' . $sample);
			}
		}
		finally
		{
			$restore();
		}
	}


	public function testToDate()
	{


		$class = $this->tp;

		$time = 1519512067; //  Saturday 24 February 2018 - 22:41:07

		$long = $class->toDate($time, 'long');
		self::assertStringContainsString('Saturday 24 February 2018', $long);

		$short = $class->toDate($time, 'short');
		self::assertStringContainsString('Feb 2018', $short);

		$rel = $class->toDate($time, 'relative');
		self::assertStringContainsString('ago', $rel);
		self::assertStringContainsString('data-livestamp="1519512067"', $rel);

		$custom = $class->toDate($time, 'dd-M-yy');
		self::assertStringContainsString('<span>24-Feb-18</span>', $custom);


	}

	public function testFilter()
	{
		$url = 'http://www.domain.com/folder/folder2//1234_1_0.jpg';

		// Filter tests.

		$tests = array(
			0 => array('input' => 'test123 xxx', 'mode' => 'w', 'expected' => 'test123xxx'),
			1 => array('input' => 'test123 xxx', 'mode' => 'd', 'expected' => '123'),
			2 => array('input' => 'test123 xxx', 'mode' => 'wd', 'expected' => 'test123xxx'),
			3 => array('input' => 'test123 xxx', 'mode' => 'wds', 'expected' => 'test123 xxx'),
			4 => array('input' => 'test123 xxx.jpg', 'mode' => 'file', 'expected' => 'test123-xxx.jpg'),
			5 => array('input' => '2.1.4 (test)', 'mode' => 'version', 'expected' => '2.1.4'),
			6 => array('input' => $url, 'mode' => 'url', 'expected' => $url),
			7 => array('input' => array('1', 'xxx'), 'mode' => 'str', 'expected' => array('1', 'xxx')),
			8 => array('input' => 'myemail@email.com', 'mode' => 'email', 'expected' => 'myemail@email.com'),
		);

		foreach ($tests as $index => $var)
		{
			$result = $this->tp->filter($var['input'], $var['mode']);
			self::assertEquals($var['expected'], $result, "Failed on index: " . $index);
		}

		// Validate.

		$tests2 = array(
			0 => array('input' => 'http://www.domain.com/folder/file.zip', 'mode' => 'url'), // good url
			1 => array('input' => 'http:/www.domain.com/folder/file.zip', 'mode' => 'url'), // bad url
			2 => array('input' => array('1', 'xxx'), 'mode' => 'int'), // good and bad integer
			3 => array('input' => 'myemail@email.com', 'mode' => 'email'), // good email
			4 => array('input' => 'bad-email.com', 'mode' => 'email'), // bad email
			5 => array('input' => '123.23.123.125', 'mode' => 'ip'), // good ip
			6 => array('input' => 'xx.23.123.125', 'mode' => 'ip'), // bad ip
		);

		$expected2 = array(
			0 => 'http://www.domain.com/folder/file.zip',
			1 => false,
			2 => array(1, false),
			3 => 'myemail@email.com',
			4 => false,
			5 => '123.23.123.125',
			6 => false,
		);

		//	$ret = [];
		foreach ($tests2 as $index => $var)
		{
			$result = $this->tp->filter($var['input'], $var['mode'], true);
			//	$ret[$index] = $result;
			self::assertSame($expected2[$index], $result);
		}

	}

	/**
	 * e107 v0.6.0 requires strings to be passed around with quotation marks escaped for HTML as a way to prevent
	 * both SQL injection and cross-site scripting. Although {@see e_parse::toDB()} is supposed to do that, some
	 * usages, specifically {@see e_front_model::sanitizeValue()} call {@see e_parse::filter()} instead.
	 *
	 * @version 2.3.1
	 */
	public function testFilterStr()
	{
		$input = "<strong>\"e107's\"</strong>";
		$expected = "&quot;e107&#039;s&quot;";

		$actual = $this->tp->filter($input, 'str');

		self::assertEquals($expected, $actual);
	}

	public function testCleanHtml()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		$tests = array(
			0  => array(
				'html'     => "<svg/onload=prompt(1)//",
				'expected' => '&lt;svg/onload=prompt(1)//'
			),
			//	1   => array('html' => '<script>alert(123)</script>', 'expected'=>''),
			//	2   => array('html' => '"><script>alert(123)</script>', 'expected'=>'"&gt;'),
			3  => array(
				'html'     => '< 200',
				'expected' => '&lt; 200'
			),
			4  => array(
				'html'     => "<code>function sc_my_shortcode(){\nreturn \"Something\";}</code>",
				'expected' => "<code>function sc_my_shortcode()&#123;\nreturn \"Something\";&#125;</code>"
			),
			5  => array(
				'html'     => "<pre class=\"prettyprint linenums\">function sc_my_shortcode(){\nreturn \"Something\";}</pre>",
				'expected' => "<pre class=\"prettyprint linenums\">function sc_my_shortcode()&#123;\nreturn \"Something\";&#125;</pre>"
			),
			6  => array(
				'html'     => '<img src="{e_BASE}image.jpg" alt="">',
				'expected' => '<img src="{e_BASE}image.jpg" alt="">'
			),
			7  => array( // with <br> inside <pre> ie. TinyMce
				'html'     => '<pre class="whatever">require_once("class2.php");<br>require_once(HEADERF);<br>echo "test";&lt;br&gt;<br>require_once(FOOTERF);</pre>',
				'expected' => "<pre class=\"whatever\">require_once(\"class2.php\");\nrequire_once(HEADERF);\necho \"test\";&lt;br&gt;\nrequire_once(FOOTERF);</pre>"
			),
			8  => array( // with \n
				'html'     => "<pre class=\"whatever\">require_once(\"class2.php\");\nrequire_once(HEADERF);\necho \"test\";&lt;br&gt;\nrequire_once(FOOTERF);</pre>",
				'expected' => "<pre class=\"whatever\">require_once(\"class2.php\");\nrequire_once(HEADERF);\necho \"test\";&lt;br&gt;\nrequire_once(FOOTERF);</pre>"
			),
			9  => array( // with \r\n (windows) line-breaks.
				'html'     => "<pre class=\"whatever\">require_once(\"class2.php\");\r\nrequire_once(HEADERF);\r\necho \"test\";&lt;br&gt;\r\nrequire_once(FOOTERF);</pre>",
				'expected' => "<pre class=\"whatever\">require_once(\"class2.php\");\nrequire_once(HEADERF);\necho \"test\";&lt;br&gt;\nrequire_once(FOOTERF);</pre>"
			),
			10 => array(
				'html'     => '<a href="#" onchange="whatever">Test</a>',
				'expected' => '<a href="#">Test</a>'
			),

			11 => array(
				'html'     => "<pre>{THEME_PREF: code=header_width&default=container}</pre>",
				'expected' => "<pre>&#123;THEME_PREF: code=header_width&amp;default=container&#125;</pre>",
			),

			12 => array(
				'html'     => "<pre>/* {THEME_PREF: code=header_width&default=container} */</pre>",
				'expected' => "<pre>/* &#123;THEME_PREF: code=header_width&amp;default=container&#125; */</pre>",
			),

			13 => array(
				// <source> is an HTML5 void element — no closing tag, and the
				// "Your browser does not support..." text is a sibling of
				// <source>, not its content.
				'html'     => '<div class="video-responsive"><div class="video-responsive"><video width="320" height="240" controls="controls"><source src="e107_media/xxxxx5/videos/2018-07/SampleVideo.mp4" type="video/mp4">Your browser does not support the video tag.</video></div></div>',
				'expected' => '<div class="video-responsive"><div class="video-responsive"><video width="320" height="240" controls="controls"><source src="e107_media/xxxxx5/videos/2018-07/SampleVideo.mp4" type="video/mp4">Your browser does not support the video tag.</video></div></div>'
			),
			14 => array(
				'html'     => '<script>alert(1)</script>', // test removal of 'script' tags
				'expected' => ''
			),

			15 => array(
				'html'     => '<iframe width="640" height="360" frameborder="0" allowfullscreen src="http://nowhere.com" this-attribute-should-be-removed="value1" this-attribute-should-also-be-removed="value2"></iframe>',
				'expected' => '<iframe width="640" height="360" frameborder="0" allowfullscreen="" src="http://nowhere.com"></iframe>'

			),
			// BC Compat.
			16 => array(
				'html'     => '<table border="1" cellpadding="5" cellspacing="7"><tr><td></td></tr></table>',
				'expected' => '<table border="1" cellpadding="5" cellspacing="7"><tr><td></td></tr></table>',
			),
			// BC Compat.
			17 => array(
				'html'     => '<td name="G" bgcolor="#660000">colored</td>',
				'expected' => '<td name="G" bgcolor="#660000">colored</td>',
			),

			18 => array(
				'html'     => 'Τη γλώσσα μου έδωσαν ελληνική 您好，世界 こんにちは、世界',
				'expected' => 'Τη γλώσσα μου έδωσαν ελληνική 您好，世界 こんにちは、世界',
			),


		);


		foreach ($tests as $var)
		{
			$result = $this->tp->cleanHtml($var['html']);
			self::assertEquals($var['expected'], $result);
		}

		// ----------- Test with Script access enabled --------------


		$this->tp->setScriptAccess(e_UC_PUBLIC);

		$scriptAccess = array(
			0 => array(
				'html'     => '<a href="#" onchange="whatever">Test</a>',
				'expected' => '<a href="#" onchange="whatever">Test</a>'
			),
			1 => array(
				'html'     => '<script>alert(1)</script>', // test support for 'script' tags
				'expected' => '<script>alert(1)</script>'
			)
		);

		foreach ($scriptAccess as $var)
		{
			$result = $this->tp->cleanHtml($var['html']);
			self::assertEquals($var['expected'], $result);
		}

		$this->tp->setScriptAccess(false);

	}

	/**
	 * The parser is a singleton and cleanHtml() reuses one DOMDocument, so the
	 * node lists it fills while walking a document have to be emptied before it
	 * walks the next one. A <pre> or <code> inside a tag that gets stripped is
	 * collected but never replaced, so it is still holding a node of the old
	 * document when the next call reparses over the top of it.
	 */
	public function testCleanHtmlDoesNotReuseNodesOfThePreviousDocument()
	{
		$first = $this->tp->cleanHtml('<svg><pre>kept</pre></svg>');
		self::assertSame('', $first, 'the removed element takes its <pre> child with it');

		self::assertSame('<p>plain</p>', $this->tp->cleanHtml('<p>plain</p>'), 'second call on a reused parser');
		self::assertSame('<pre>later</pre>', $this->tp->cleanHtml('<pre>later</pre>'), 'third call on a reused parser');
	}

	public function testCleanHtmlRefusesAScriptSchemeWhateverTheLocale()
	{
		$previous = setlocale(LC_CTYPE, 0);

		if (setlocale(LC_CTYPE, 'tr_TR.UTF-8', 'tr_TR.utf8') === false)
		{
			self::markTestSkipped('No Turkish locale is installed.');
		}

		try
		{
			$html = $this->tp->cleanHtml('<a href="JAVASCRIPT:document.title=1">notes</a>');
		}
		finally
		{
			setlocale(LC_CTYPE, $previous);
		}

		self::assertSame('<a href="#---sanitized---#">notes</a>', $html);
	}

	public function testAnAddressIsRefusedWhenAConstantHidesItsScriptScheme()
	{
		$refused = array(
			'java{e_CORE}script:void(0)',
			'java%7Be_HANDLER%7Dscript:void(0)',
			'java{e_HANDLER%7Dscript:void(0)',
			'java{e_{e_HANDLER}SYSTEM}script:void(0)',
			"java{e_CORE}\nscript:void(0)",
			'javascript&#38;{e_CORE}colon;void(0)',
			'&#38;{e_CORE}#106avascript:void(0)',
			"java{\x01e_CORE}script:void(0)",
			'java{THEME}script:void(0)',
		);

		foreach ($refused as $address)
		{
			$stored = $this->tp->toDB('<a href="' . $address . '">notes</a>');

			self::assertSame('<a href="#---sanitized---#">notes</a>', $this->tp->toHTML($stored, true, 'BODY'), $address);
		}
	}

	/**
	 * @return array[]
	 */
	public function addressesReadAsTheyAreShown()
	{
		return array(
			'a block first'               => array('[hide]x[/hide]java{e_CORE}script:void(0)'),
			'a block with a class'        => array('[hide=253]x[/hide]java{e_HANDLER}script:void(0)'),
			'two blocks'                  => array('[hide]x[/hide] [hide]y[/hide]java{e_SYSTEM}script:void(0)'),
			'a block in a block'          => array('[hide]x[hide]y[/hide][/hide]java{e_CORE}script:void(0)'),
			'an open brace in the block'  => array('[hide]{[/hide]java{e_CORE}script:void(0)//}'),
			'a constant in a constant'    => array('[hide]x[/hide]java{e_{e_HANDLER}CORE}script:void(0)'),
			'letters as references'       => array('[hide]x[/hide]&#106;ava{e_CORE}script:void(0)'),
			'a line break in the address' => array("[hide]x[/hide]java\n{e_CORE}script:void(0)"),
			'another scheme'              => array('[hide]x[/hide]da{e_CORE}ta:text/html,x'),
		);
	}

	/**
	 * @dataProvider addressesReadAsTheyAreShown
	 * @param string $address
	 */
	public function testAnAddressIsReadWithItsHideBlocksAndConstantsTakenOut($address)
	{
		self::assertSame('<a href="#---sanitized---#">notes</a>', $this->tp->cleanHtml('<a href="' . $address . '">notes</a>'));
	}

	/**
	 * @dataProvider addressesReadAsTheyAreShown
	 * @param string $address
	 */
	public function testAStoredAddressIsReadAsItIsShown($address)
	{
		foreach (array('BODY', 'USER_BODY', 'E_BODY') as $context)
		{
			self::assertStringStartsWith('<a href="#', $this->tp->toHTML('<a href=&quot;' . $address . '&quot;>notes</a>', true, $context), $context);
		}

		self::assertStringStartsWith('<iframe src="#', $this->tp->replaceConstants($this->tp->toHTML('<iframe src="' . $address . '"></iframe>', true), 'full'));
	}

	/**
	 * @return array[]
	 */
	public function markupWithConstants()
	{
		return array(
			'a constant with no address' => array('<a href="java{e_CORE}script:void(0)">notes</a>', '<a href="#javascript:void(0)">notes</a>'),
			'single quotes'              => array("<iframe src='java{e_HANDLER}script:void(0)'></iframe>", "<iframe src='#javascript:void(0)'></iframe>"),
			'quotes as entities'         => array('<a href=&quot;java{e_CORE}script:void(0)&quot;>notes</a>', '<a href=&quot;#javascript:void(0)&quot;>notes</a>'),
			'one address of two'         => array('<a href="java{e_CORE}script:void(0)">a</a><a href="a{e_CORE}.php">b</a>', '<a href="#javascript:void(0)">a</a><a href="a.php">b</a>'),
			'a script as typed'          => array('<a href="javascript:void(\'{e_CORE}\')">notes</a>', '<a href="javascript:void(\'\')">notes</a>'),
			'another attribute'          => array('<a title="java{e_CORE}script: notes">notes</a>', '<a title="javascript: notes">notes</a>'),
			'text'                       => array('<p>java{e_CORE}script: notes</p>', '<p>javascript: notes</p>'),
			'no markup'                  => array('java{e_CORE}script:', 'javascript:'),
			'a stray quote before it'    => array('<a title=&quot;&quot;&quot; href=&quot;java{e_CORE}script:void(0)&quot;>notes</a>', '<a title=&quot;&quot;&quot; href=&quot;#javascript:void(0)&quot;>notes</a>'),
			'an angle bracket in it'     => array('<a href=&quot;java{e_CORE}script:void(0)//>&quot;>notes</a>', '<a href=&quot;#javascript:void(0)//>&quot;>notes</a>'),
			'an address in a title'      => array('<b title="href=\'{e_CORE}data:1">a</b> it\'s <b title="b">c</b>', '<b title="href=\'#data:1">a</b> it\'s <b title="b">c</b>'),
			'an address in an address'   => array('<a href="/a;href=&quot;{e_CORE}data:1">a</a> &quot; <a href="b">c</a>', '<a href="/a;href=&quot;#data:1">a</a> &quot; <a href="b">c</a>'),
			'an address left open'       => array('<b title="href=\'{e_CORE}data:1">a</b><p>notes</p>', '<b title="href=\'#data:1">a</b><p>notes</p>'),
		);
	}

	/**
	 * @dataProvider markupWithConstants
	 * @param string $html
	 * @param string $expected
	 */
	public function testConstantsAreReplacedInMarkup($html, $expected)
	{
		self::assertSame($expected, $this->tp->replaceConstants($html, 'full'));
	}

	public function testNothingAroundAnAddressChanges()
	{
		$quotes = array('"', "'", '&quot;', '&#039;', '&#39;');

		foreach ($quotes as $outer)
		{
			foreach ($quotes as $inner)
			{
				foreach (array($inner, '') as $closing)
				{
					$html = '<b title=' . $outer . 'href=' . $inner . '{e_CORE}data:1' . $closing . $outer . '>a</b> ' . $inner . ' <a href=' . $outer . '/b' . $outer . '>c</a> ' . $outer;
					$shown = $this->tp->replaceConstants($html, 'full');

					self::assertStringContainsString('href=' . $inner . '#data:1', $shown);
					self::assertSame(str_replace('{e_CORE}', '', $html), str_replace('#data:1', 'data:1', $shown));
				}
			}
		}
	}

	public function testConstantsAreReplacedBesideAVeryLongValue()
	{
		foreach (array('"', '&quot;') as $quote)
		{
			$image = '<img src=' . $quote . 'data:image/png;base64,' . str_repeat('A', 1500000) . $quote . ' alt=' . $quote . 'a%s' . $quote . '>';

			self::assertTrue(sprintf($image, '') === $this->tp->replaceConstants(sprintf($image, '{e_CORE}'), 'full'), $quote);
		}
	}

	public function testAQueryStringWithABlockInItIsKept()
	{
		foreach (array('[hide]x[/hide]data:1', '[hide]data:1[/hide]') as $query)
		{
			self::assertStringStartsWith('<a href="{e_PLUGIN}notes.php?q=', $this->tp->cleanHtml('<a href="{e_PLUGIN}notes.php?q=' . $query . '">notes</a>'));
		}
	}

	public function testAUrlIsReadWithoutItsPlaceholders()
	{
		self::assertSame('#', $this->tp->toUrlAttribute('java{NO_SUCH}script:void(0)', '#'));
		self::assertSame('{e_PLUGIN}notes.php?a={B}', $this->tp->toUrlAttribute('{e_PLUGIN}notes.php?a={B}', '#'));
		self::assertSame('{e_PLUGIN}a:b', $this->tp->toUrlAttribute('{e_PLUGIN}a:b', '#'));
	}

	public function testAConstantOrAShortcodeInAnAttributeIsKept()
	{
		$kept = array(
			'<a href="{e_PLUGIN}forum/forum.php">notes</a>',
			'<a href="{e_MEDIA_FILE}notes}.pdf">notes</a>',
			'<a href="{notes.pdf">notes</a>',
			'<a title="JavaScript {VERSION}: what is new" href="#">notes</a>',
			'<a title="Survey data: {e_X} image of the year" href="#">notes</a>',
			'<a title="JavaScript {e_VERSION}: what is new" href="#">notes</a>',
		);

		foreach ($kept as $html)
		{
			self::assertSame($html, urldecode($this->tp->cleanHtml($html)));
		}
	}

	public function testAnAttributeFullOfBracesIsCheckedInOnePass()
	{
		$braces = '{e_CORE}' . str_repeat('{', 40000) . str_repeat('}', 40000);
		$before = getrusage();

		$this->tp->cleanHtml('<a href="' . $braces . '">notes</a>');

		$after = getrusage();
		self::assertLessThan(3, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
	}

	/**
	 * libxml < 2.13 mis-parsed <source> and other HTML5 void elements as
	 * non-void, making following text become the element's child content
	 * AND making the serializer emit a closing `</source>` tag. cleanHtml()
	 * compensates with a two-stage pass: a DOM normalization that promotes
	 * children to siblings, and a post-serialization strip of the empty
	 * closing tags libxml < 2.13 still emits. This test verifies both
	 * pieces working together end-to-end, regardless of the installed
	 * libxml version.
	 */
	public function testCleanHtmlNormalizesVoidElementsOnOldLibxml()
	{
		$normalize = new ReflectionMethod('e_parse', 'normalizeVoidElements');
		$strip = new ReflectionMethod('e_parse', 'stripVoidClosingTags');

		$doc = new DOMDocument();
		$video = $doc->appendChild($doc->createElement('body'))->appendChild($doc->createElement('video'));
		$source = $video->appendChild($doc->createElement('source'));
		$source->setAttribute('src', 'x.mp4');
		$source->setAttribute('type', 'video/mp4');
		$source->appendChild($doc->createTextNode('Your browser does not support the video tag.'));
		self::assertTrue($source->hasChildNodes(), 'precondition: simulated old-libxml placed content inside <source>');

		$normalize->invoke($this->tp, $doc);

		$source = $doc->getElementsByTagName('source')->item(0);
		self::assertFalse($source->hasChildNodes(), '<source> must be childless after normalization');

		$video = $doc->getElementsByTagName('video')->item(0);
		self::assertStringContainsString('Your browser does not support the video tag.', $video->textContent, 'promoted text must remain inside <video>');

		$serialized = $strip->invoke($this->tp, $doc->saveHTML($doc->documentElement));
		self::assertStringNotContainsString('</source>', $serialized, 'serialized output must not include a </source> closing tag');
		self::assertStringContainsString('Your browser does not support the video tag.', $serialized, 'promoted text must survive serialization');
	}

	public function testCleanHtmlKeepsABareLessThanBesideMarkup()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		self::assertSame('a &lt; b <b>c</b> d', $this->tp->cleanHtml('a < b <b>c</b> d'));
		self::assertSame('<p>1 &lt;2 and 3 &lt;= 4</p>', $this->tp->cleanHtml('<p>1 <2 and 3 <= 4</p>'));
		self::assertSame('<i>x</i> &lt;', $this->tp->cleanHtml('<i>x</i> <'));
		self::assertSame('a &lt; b <img src="x">', $this->tp->cleanHtml('a < b <img src="x" onerror="y">'));
		self::assertSame('<b>a</b><p title="1 &lt; 2">x &lt; y</p>', $this->tp->cleanHtml('<b>a</b><p title="1 < 2">x < y</p>'));
		self::assertSame('<p>x &lt; y &amp;#0000060; z</p>', $this->tp->cleanHtml('<p>x < y &#38;#0000060; z</p>'));
		self::assertSame('<p>x</p><!-- a < b -->', $this->tp->cleanHtml('<p>x</p><!-- a < b -->'));
	}

	public function testCleanHtmlWritesTheAmpersandsAndAngleBracketsOfAnAttributeValueAsEntitiesWhateverLibxmlDoes()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);
		$cases = array(
			'<a href="<!--<b>-->">x</a>'                                => '<a href="&lt;!--&lt;b&gt;--&gt;">x</a>',
			'<span title="<!--<b>-->">x</span>'                         => '<span title="&lt;!--&lt;b&gt;--&gt;">x</span>',
			'<noscript><a href="</noscript><b>">x</a></noscript>'       => '<noscript><a href="&lt;/noscript&gt;&lt;b&gt;">x</a></noscript>',
			'<img src="x<script/x>" alt="a<b>">'                       => '<img src="x&lt;script/x&gt;" alt="a&lt;b&gt;">',
			'<a href="/a.php?b=<i>" title="t">l</a>'                     => '<a href="/a.php?b=&lt;i&gt;" title="t">l</a>',
			'<span title="&amp;&#123;x&#125;">s</span>'                  => '<span title="&amp;{x}">s</span>',
			'<span title="&amp;&#123;&amp;#039;&#125; a&amp;b">s</span>' => '<span title="&amp;{&amp;#039;} a&amp;b">s</span>',
		);

		foreach ($cases as $html => $cleaned)
		{
			self::assertSame($cleaned, $this->tp->cleanHtml($html), $html);
		}

		self::assertStringNotContainsString('<b>', $this->tp->cleanHtml('<span title="&amp;&#123;<b>&#125;">x</span>'));
		self::assertStringNotContainsString('&#39;', $this->tp->cleanHtml('<a href="/a.php?b=1&amp;c=&amp;&#123;&amp;#39;&#125;">l</a>'));
		self::assertStringContainsString('&amp;{&#039;} class&#61;q', $this->tp->toHTML($this->tp->toDBWithoutScript('<span title=\'"&amp;&#123;&amp;#039;&#125; class=q\'>s</span>'), false, 'USER_BODY'));
	}

	/**
	 * The names of the attributes that get a value where a browser reads the first tag of $html.
	 *
	 * @param string $html
	 * @return string[]
	 */
	private function attributesGivenAValue($html)
	{
		preg_match('#<[a-z]+((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>#i', $html, $tag);
		preg_match_all('#([^\s/=]+)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\']\S*)#', $tag[1], $attributes);

		return $attributes[1];
	}

	/**
	 * @return array
	 */
	public function valuesNamingAnotherAttribute()
	{
		return array(
			'space'           => array('x onx=1 '),
			'leading space'   => array(' onx=1 '),
			'around equals'   => array('x onx = 1'),
			'tab'             => array("x\tonx=1\ty"),
			'line feed'       => array("x\nonx=1\ny"),
			'carriage return' => array('x&#13;onx=1&#13;y'),
			'line feed code'  => array('x&#10;onx=1&#10;y z=1'),
			'form feed'       => array("x\fonx=1\fy"),
			'braces'          => array('{X onx=1}'),
			'quote'           => array('x&quot; onx=1 y'),
			'line marker'     => array('x__E_PARSER_CLEAN_HTML_LINE_BREAK__onx=1'),
			'split marker'    => array('x__E_PARSER_CLEAN_HTML_LINE_&#10;BREAK__onx=1'),
			'no white space'  => array('x/onx=1/y'),
		);
	}

	/**
	 * @dataProvider valuesNamingAnotherAttribute
	 * @param string $value
	 */
	public function testToDBGivesNoOtherAttributeAValueWhereTheTextIsPrintedAsStored($value)
	{
		$stored = $this->tp->toDBWithoutScript('<b title="' . $value . '">s</b>');

		self::assertSame(array('title'), $this->attributesGivenAValue($stored), $stored);
	}

	public function testToDBWritesTheEqualsSignsOfPreAndCodeAttributesAsEntitiesToo()
	{
		foreach (array('pre', 'code') as $tag)
		{
			foreach (array('class', 'style') as $attribute)
			{
				$stored = $this->tp->toDBWithoutScript('<' . $tag . ' ' . $attribute . '="x onx=1 ">s</' . $tag . '>');

				self::assertSame(array($attribute), $this->attributesGivenAValue($stored), $stored);
			}
		}
	}

	public function testToDBGivesBackTheEqualsSignsOfAnAttributeValue()
	{
		$html = array(
			'<b title="E = mc2, a=b">s</b>',
			'<img src="/a.png?w=1&amp;h=2" alt="one two=three">',
			'<a href="/a.php?b=1&amp;c=2" title="x y=z">l</a>',
			'<p style="color: red; width: 10px" class="a b">s</p>',
		);

		foreach ($html as $written)
		{
			$stored = $this->tp->toDBWithoutScript($written);
			$shown = $this->tp->toHTML($stored, true, 'BODY');

			self::assertSame($written, str_replace('&#61;', '=', $shown));
			self::assertSame($stored, $this->tp->toDBWithoutScript($shown), 'saved again as shown');
			self::assertSame($stored, $this->tp->toDBWithoutScript($written), 'saved again as written');
		}

		self::assertStringContainsString('/a.php?b=1&amp;c=2', $this->tp->toDBWithoutScript($html[2]));
		self::assertStringContainsString('style=&quot;color: red; width: 10px&quot;', $this->tp->toDBWithoutScript($html[3]));
	}

	public function testToDBKeepsTheParametersOfAShortcodeInAnAttributeValue()
	{
		$stored = $this->tp->toDBWithoutScript('<b title="{SETIMAGE: w=123&amp;h=45}">s</b>');
		$tp = e107::getParser();
		$width = $tp->thumbWidth();
		$height = $tp->thumbHeight();

		try
		{
			$shown = $tp->toHTML($stored, true, 'BODY');

			self::assertSame('<b title="">s</b>', $shown);
			self::assertSame(array(123, 45), array($tp->thumbWidth(), $tp->thumbHeight()));
		}
		finally
		{
			$tp->setThumbSize($width, $height);
		}
	}

	public function testCleanHtmlRemovesAnAttributeOffItsListWhateverTheAttributeIsNamed()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);
		self::assertSame('<b title="t">x</b>', $this->tp->cleanHtml('<b xmlns="a" title="t" xmlns:x="b" xml:lang="c" x:y="d">x</b>'));

		$shown = $this->tp->toHTML($this->tp->toDBWithoutScript('<b xmlns=\'"&amp;&#123;&amp;#039; onclick=bad() x=&#125;\'>s</b>'), false, 'USER_BODY');

		self::assertSame('<b>s</b>', $shown);

		$this->tp->addAllowedAttribute('b', array('title', 'xml:lang'));
		$cleaned = $this->tp->cleanHtml('<b xml:lang="<!--<i>-->" title="t">s</b>');

		self::assertStringContainsString('xml:lang="&lt;!--&lt;i&gt;--&gt;"', $cleaned);
		self::assertSame(1, substr_count($cleaned, 'xml:lang'));
	}

	public function testCleanHtmlWritesTheAmpersandsAndAngleBracketsOfAPreOrCodeAttributeValueAsEntities()
	{
		self::assertStringStartsWith('<pre class="&lt;!--&lt;b&gt;--&gt;">', $this->tp->cleanHtml('<pre class="<!--<b>-->">x</pre>'));
		self::assertStringStartsWith('<p><code style="&lt;!--&lt;b&gt;--&gt;">', $this->tp->cleanHtml('<p><code style="<!--<b>-->">x</code></p>'));
		self::assertStringNotContainsString('<b>', $this->tp->cleanHtml('<pre class="&amp;&#123;<b>&#125;">x</pre>'));
		self::assertStringStartsWith('<pre class="&amp;{&amp;#039;}">', $this->tp->cleanHtml('<pre class="&amp;&#123;&amp;#039;&#125;">x</pre>'));
	}

	public function testCleanHtmlKeepsNoCommentOrRawTextThatWouldEndEarlyOnceStored()
	{
		foreach (array('<html>', '</html>', '</body>', '</br>', '</source>', "\x01", "\x0C") as $dropped)
		{
			foreach (array('<!-- -' . $dropped . '-><b zz="1">h</b> -->', '<iframe src="/x"></ifr' . $dropped . 'ame><b zz="1">h</b></iframe>') as $html)
			{
				$cleaned = $this->tp->cleanHtml('<p>a</p>' . $html . '<p>z</p>');

				self::assertStringNotContainsString('zz', preg_replace('#<!--.*?-->|<iframe[^>]*>.*?</iframe>#s', '', $cleaned), rawurlencode($html));
				self::assertStringEndsWith('<p>z</p>', $cleaned, rawurlencode($html));
			}
		}

		self::assertSame('<noscript><b>k</b></noscript>', $this->tp->cleanHtml('<noscript><!--</noscript><b zz="1">h</b>--><b>k</b></noscript>'));

		$comments = '<p>x</p><!-- a < b --><!----><!-- c ---><!--[if !IE]><!--><p>y</p><!--<![endif]-->';

		self::assertSame($comments, $this->tp->cleanHtml($comments));
		self::assertSame('<p>x</p><!-- a b -->', $this->tp->cleanHtml('<p>x</p><!-- <html>a</br> b</html> -->'));
	}

	public function testCleanHtmlReadsNoProcessingInstructionFromAByteThatIsNotUtf8()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		foreach (array('?', "\xFF", "\xC3") as $byte)
		{
			self::assertSame('<p>a</p>&lt;?x <b>h</b>', $this->tp->cleanHtml('<p>a</p><' . $byte . 'x <b zz="1">h</b>'), rawurlencode($byte));
		}
	}

	public function testCleanHtmlKeepsNoProcessingInstructionThatADeclaredCharsetSpells()
	{
		foreach (array('<meta charset="utf-7"><p>a</p>+ADw-?x <b zz="1">h</b>', "<meta charset=\"iso-2022-jp\"><p>&#0000060;</p><\x1b(J?x <b zz=\"1\">h</b>") as $html)
		{
			self::assertStringNotContainsString('zz', preg_replace('#<!--.*?-->#s', '', $this->tp->cleanHtml($html)), rawurlencode($html));
		}
	}

	public function testCleanHtmlNeverWritesADoctype()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		foreach (array('<!--<body-->', '<foo title="<body">a</foo>') as $html)
		{
			self::assertSame('', $this->tp->cleanHtml('<!DOCTYPE x SYSTEM "><b onclick=bad()>">' . $html), $html);
		}
	}

	public function testCleanHtmlWritesAllThatPreAndCodeHoldAsTextWhateverItsNamesHold()
	{
		foreach (array('<pre><b &><i class="c">y&amp;</i></b></pre>', '<code><b&<i class="c">y&amp;</b></code>', '<pre><b x&y="1"><i class="c">&lt;&quot;&amp;</i></b></pre>') as $html)
		{
			self::assertSame(2, substr_count($this->tp->cleanHtml($html), '<'), $html);
		}

		self::assertSame('<pre>a &amp; b &lt;i title="&amp;"&gt;c;&lt;/i&gt;</pre>', $this->tp->cleanHtml('<pre>a & b <i title="&">c;</i></pre>'));
	}

	public function testCleanHtmlEndsAnIframeAtAnEndTagWithALineBreak()
	{
		$iframe = '<p>a</p><iframe src="https://e107.org/">';
		$kept = '<p>b <b>c</b></p>';

		foreach (array('</iframe>', "</iframe\n>", "</iframe\r\n>", "</iframe\n\n	>", "</iframe \n>", "</IFRAME\n>") as $end)
		{
			self::assertSame($iframe . '</iframe>' . $kept, $this->tp->cleanHtml($iframe . $end . $kept));
		}

		$comment = "<p>a</p><!-- </iframe\nb -->";

		self::assertSame($comment, $this->tp->cleanHtml($comment));
	}

	public function testCleanHtmlSanitisesAScriptAddressSplitByALineBreak()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		self::assertSame('<iframe src="#---sanitized---#"></iframe>', $this->tp->cleanHtml("<iframe src=\"java\nscript:void(0)\"></iframe>"));
		self::assertSame('<a href="#---sanitized---#">x</a>', $this->tp->cleanHtml("<a href=\"java\tscript:void(0)\">x</a>"));
		self::assertSame('<a href="#---sanitized---#">x</a>', $this->tp->cleanHtml('<a href="java__E_PARSER_CLEAN_HTML_LINE_BREAK__script:void(0)">x</a>'));
		self::assertSame("<a href=\"https://e107help.test/a\nb\">x</a>", $this->tp->cleanHtml("<a href=\"https://e107help.test/a\nb\">x</a>"));
	}

	public function testCleanHtmlSanitisesAScriptAddressHoldingAControlCharacter()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		self::assertSame('<iframe src="#---sanitized---#"></iframe>', $this->tp->cleanHtml("<iframe src=\"java\x0Cscript:void(0)\"></iframe>"));
		self::assertSame('<a href="#---sanitized---#">x</a>', $this->tp->cleanHtml("<a href=\"java\x01script:void(0)\">x</a>"));
		self::assertSame('<iframe src="#---sanitized---#"></iframe>', $this->tp->cleanHtml("<iframe src=\"java__E_PARSER_CLEAN_HTML_LINE\x01_BREAK__script:void(0)\"></iframe>"));
	}

	public function testCleanHtmlWritesNoReferenceForALetterInANameInsidePreAndCode()
	{
		foreach (array('pre', 'code') as $tag)
		{
			$cleaned = $this->tp->cleanHtml('<' . $tag . '>List<Größe größe="ö"> x; &amp;#246;</' . $tag . '>');

			self::assertStringNotContainsString('gr&amp;#246;', $cleaned);
			self::assertStringEndsWith('</' . $tag . '>', $cleaned);
			self::assertStringContainsString(' x; &amp;#246;', $cleaned);
		}
	}

	/**
	 * PHP up to 8.1 ends the process when mb_decode_numericentity() reads such a number.
	 */
	public function testCleanHtmlReadsNoNumberThatFitsNoCharacterInsidePre()
	{
		$cleaned = $this->tp->cleanHtml('<meta charset="utf-7"><pre>+ADw?x &#xFFFFFFFF;?+AD4</pre>');

		self::assertStringEndsWith('</pre>', $cleaned);
	}

	public function testCleanHtmlLeavesALessThanReferenceTheAuthorTypedAlone()
	{
		self::assertStringContainsString('<!-- &#0000060; -->', $this->tp->cleanHtml('<p>x < y</p><!-- &#0000060; -->'));
		self::assertStringNotContainsString('a < b', $this->tp->cleanHtml("<p>x < y</p><!-- a &#000\x010060; b -->"));

		$this->tp->setScriptAccess(e_UC_PUBLIC);
		self::assertStringNotContainsString('a < b', $this->tp->cleanHtml("<p>x < y</p><script>a &#000\x010060; b</script>"));
	}

	public function testCleanHtmlKeepsACharacterBeyondTheBasicMultilingualPlane()
	{
		self::assertSame('<p title="😀">a 😀 b</p>', $this->tp->cleanHtml('<p title="😀">a 😀 b</p>'));
		self::assertSame('a 😀 b', $this->tp->toDB('a 😀 b'), 'toDB() cleans plain text through cleanHtml() too');
	}

	public function testCleanHtmlTreatsABareLessThanAfterTheBodyLikeALetter()
	{
		$this->tp->setScriptAccess(e_UC_NOBODY);

		foreach (array('<p>a</p></body> q<!-- c --> d', '<p>a</p></body> q<?x </body>b <i>c</i> d') as $letter)
		{
			self::assertSame(str_replace('q', '&lt;', $this->tp->cleanHtml($letter)), $this->tp->cleanHtml(str_replace('q', '<', $letter)));
		}
	}

	public function testToUTF8()
	{
		$converter = $this->tp;

		// Test simple string
		$this::assertEquals('Hello World',
			$converter->toUTF8('Hello World'),
			'Simple ASCII string should remain unchanged'
		);

		// Test special characters
		$this::assertEquals('café',
			$converter->toUTF8(mb_convert_encoding('café', 'ISO-8859-1', 'UTF-8')),
			'Latin-1 encoded string should be converted correctly'
		);

		// Test array with special characters
		$inputArray = [
			'name' => mb_convert_encoding('café', 'ISO-8859-1', 'UTF-8'),
			'city' => mb_convert_encoding('München', 'ISO-8859-1', 'UTF-8')
		];
		$expectedArray = [
			'name' => 'café',
			'city' => 'München'
		];
		$this::assertEquals($expectedArray,
			$converter->toUTF8($inputArray),
			'Array with special characters should be converted correctly'
		);

		// Test nested array
		$nestedArray = [
			'level1' => [
				'level2' => mb_convert_encoding('São Paulo', 'ISO-8859-1', 'UTF-8'),
				'array' => ['deep' => mb_convert_encoding('über', 'ISO-8859-1', 'UTF-8')]
			]
		];
		$expectedNested = [
			'level1' => [
				'level2' => 'São Paulo',
				'array' => ['deep' => 'über']
			]
		];
		$this::assertEquals($expectedNested,
			$converter->toUTF8($nestedArray),
			'Nested array should be converted correctly'
		);

		// Test object
		$testObject = new stdClass();
		$testObject->name = mb_convert_encoding('café', 'ISO-8859-1', 'UTF-8');
		$testObject->location = mb_convert_encoding('München', 'ISO-8859-1', 'UTF-8');

		$expectedObject = new stdClass();
		$expectedObject->name = 'café';
		$expectedObject->location = 'München';

		$this::assertEquals($expectedObject,
			$converter->toUTF8($testObject),
			'Object properties should be converted correctly'
		);

		// Test array with various Western European characters
		$inputArray = [
			'french' => mb_convert_encoding('café', 'ISO-8859-1', 'UTF-8'),
			'german' => mb_convert_encoding('Köln', 'ISO-8859-1', 'UTF-8'),
			'spanish' => mb_convert_encoding('año', 'ISO-8859-1', 'UTF-8'),
			'swedish' => mb_convert_encoding('björn', 'ISO-8859-1', 'UTF-8')
		];

		$expectedArray = [
			'french' => 'café',
			'german' => 'Köln',
			'spanish' => 'año',
			'swedish' => 'björn'
		];

		$this::assertEquals($expectedArray,
			$converter->toUTF8($inputArray),
			'Array with Western European characters should be converted correctly'
		);
	}

	}
