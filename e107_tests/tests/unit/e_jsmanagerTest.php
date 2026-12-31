<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2019 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */


class e_jsmanagerTest extends \Test\Unit
{

	/** @var e_jsmanager */
	protected $js;

	/** @var array */
	private $foundParserState;

	protected function _before()
	{
		$this->foundParserState = $this->parserState();

		try
		{
			$this->js = $this->make('e_jsmanager');
		}
		catch(Exception $e)
		{
			$this->assertTrue(false, "Couldn't load e_jsmanager object");
		}

	}

	protected function _after()
	{
		$this->restoreParserState($this->foundParserState);
	}

	public function testTheCombinedFileIsNamedForTheRelease()
	{
		$files = array(
			array('path' => '{e_WEB}js/core/all.jquery.js', 'media' => 'all'),
			array('path' => '{e_WEB}js/rate/js/jquery.raty.js', 'media' => 'all'),
		);
		$named = e_HTTP.'{e_WEB}js/core/all.jquery.js all{e_WEB}js/rate/js/jquery.raty.js all';
		self::assertSame(md5($named.$this->privateMethod('cacheToken')->invoke($this->js)), $this->combinedFileId($files));
		self::assertNotSame(md5($named.$this->js->getCacheId()), $this->combinedFileId($files), 'the name would not change with the release');
	}

	public function testTheCombinedFileIsNamedForEachStylesheetsMedia()
	{
		self::assertNotSame(
			$this->combinedFileId(array(array('path' => '{e_WEB}css/e107.css', 'media' => 'all'))),
			$this->combinedFileId(array(array('path' => '{e_WEB}css/e107.css', 'media' => 'print')))
		);
	}

	public function testACombinedStylesheetKeepsItsMedia()
	{
		$js = $this->combiningJs();
		$js->otherCSS('{e_WEB}css/e107.css', 'print');
		$js->otherCSS('{e_WEB}js/bootstrap-notify/css/bootstrap-notify.css', 'screen and (max-width: 600px)');
		$js->otherCSS('{e_WEB}js/core/all.jquery.css');
		$js->renderJs('other_css', null, 'css', true);

		ob_start();
		$js->renderCached('css');
		$combined = $this->journalCombinedFile(ob_get_clean(), 'css');

		self::assertNotSame('', $combined, 'precondition: the page links a combined file');

		$bundle = file_get_contents(e_WEB.'cache/'.$combined);

		self::assertStringContainsString($this->combinedSection($js, '{e_WEB}css/e107.css', 'print'), $bundle);
		self::assertStringContainsString($this->combinedSection($js, '{e_WEB}js/bootstrap-notify/css/bootstrap-notify.css', 'screen and (max-width: 600px)'), $bundle);
		self::assertStringContainsString($this->combinedSection($js, '{e_WEB}js/core/all.jquery.css', 'all'), $bundle, 'control: a stylesheet for all media goes in as it is');
	}

	public function testAStylesheetInConditionalCommentsKeepsItsOwnLink()
	{
		$js = $this->combiningJs();
		$js->otherCSS('{e_WEB}css/e107.css', 'all', '<!--[if IE]>', '<![endif]-->');

		$result = $js->renderJs('other_css', null, 'css', true);

		self::assertMatchesRegularExpression('#<!--\[if IE\]>\s*<link [^>]*href="[^"]*/css/e107\.css[^"]*"[^>]*>\s*<!\[endif\]-->#', $result);
	}

	public function testAScriptInConditionalCommentsKeepsItsOwnTag()
	{
		$js = $this->combiningJs();
		$js->footerFile('{e_PLUGIN}forum/js/forum.js', 5, '<!--[if lt IE 9]>', '<![endif]-->');

		$result = $js->renderJs('footer', 5, true, true);

		self::assertMatchesRegularExpression('#<!--\[if lt IE 9\]>\s*<script src="[^"]*/forum/js/forum\.js[^"]*"></script>\s*<!\[endif\]-->#', $result);
	}

	/**
	 * @dataProvider mediaThatCouldBreakTheCombinedFile
	 * @param string $media
	 */
	public function testAMediaThatCouldBreakTheCombinedFileKeepsItsOwnLink($media)
	{
		$js = $this->combiningJs();
		$js->otherCSS('{e_WEB}css/e107.css', $media);

		$result = $js->renderJs('other_css', null, 'css', true);

		self::assertMatchesRegularExpression('#<link [^>]*href="[^"]*/css/e107\.css[^"]*"#', $result);
	}

	/**
	 * @return array[] what {@see e_jsmanagerTest::testAMediaThatCouldBreakTheCombinedFileKeepsItsOwnLink()} takes
	 */
	public function mediaThatCouldBreakTheCombinedFile()
	{
		return array(
			'a brace that ends the block'      => array('print{}body{display:none}'),
			'a comment that runs on'           => array('print/*'),
			'a bracket left open'              => array('print and (color'),
			'a bracket closed before it opens' => array('print and )(color'),
		);
	}

	/**
	 * @dataProvider whitespaceThatKeepsTwoTermsApart
	 * @param string $css
	 * @param string $combined
	 */
	public function testTheCombinedCssKeepsOneSpaceWhereNothingElseKeepsTwoTermsApart($css, $combined)
	{
		self::assertSame($combined, $this->compressedCss($css));
	}

	/**
	 * @return array[] what {@see e_jsmanagerTest::testTheCombinedCssKeepsOneSpaceWhereNothingElseKeepsTwoTermsApart()} takes
	 */
	public function whitespaceThatKeepsTwoTermsApart()
	{
		return array(
			'a double space in a value'               => array("a{padding:5px  10px}", 'a{padding:5px 10px} '),
			'a value over two lines'                  => array("a{border:1px\nsolid red}", 'a{border:1px solid red} '),
			'a selector over two lines'               => array(".menu\na{}", '.menu a{} '),
			'a media query broken before its bracket' => array("@media screen and\n(max-width:600px){}", '@media screen and (max-width:600px){} '),
			'a plus in calc()'                        => array("a{width:calc(1px\n+\n2px)}", 'a{width:calc(1px + 2px)} '),
			'a negative value after another'          => array("a{margin:0\n-1px}", 'a{margin:0 -1px} '),
			'a selector after a closing bracket'      => array(":not(.a)\n.b{}", ':not(.a) .b{} '),
			'a pseudo-class after a descendant space' => array(".a\n:hover{}", '.a :hover{} '),
		);
	}

	/**
	 * @dataProvider whitespaceBesideADelimiter
	 * @param string $css
	 * @param string $combined
	 */
	public function testTheCombinedCssDropsWhitespaceBesideADelimiterAsBefore($css, $combined)
	{
		self::assertSame($combined, $this->compressedCss($css));
	}

	/**
	 * @return array[] what {@see e_jsmanagerTest::testTheCombinedCssDropsWhitespaceBesideADelimiterAsBefore()} takes
	 */
	public function whitespaceBesideADelimiter()
	{
		return array(
			'beside braces, semicolons and commas' => array(".a\n,\n.b\n{\n\tcolor:red\n;\n\tmargin:0 auto\n}\n.c{}", '.a,.b{color:red;margin:0 auto} .c{} '),
			'around a child combinator'            => array("a\n>\nb{}", 'a>b{} '),
			'around a sibling combinator'          => array("a\n~\nb{}", 'a~b{} '),
			'after a colon and before !important'  => array("a{color:\nred\n!important}", 'a{color:red!important} '),
			'inside brackets'                      => array("a{width:calc(\n1px\n)}", 'a{width:calc(1px)} '),
		);
	}

	public function testTheCombinedCssPointsAQuotedPathWithASpaceOrBracketAtItsFolder()
	{
		$css = $this->combinedCssOf(".a { background: url('images/a b.png'); }\n.b { background: url(\"images/a(1).png\"); }\n.c { background: url('images/ab.png'); }\n");

		self::assertSame(1, preg_match('#url\(([^)]*)images/ab\.png\)#', $css, $folder), 'control: a quoted path without a space is pointed at its folder');
		self::assertStringEndsWith('/e107_web/css/', $folder[1]);
		self::assertStringContainsString("url('".$folder[1]."images/a b.png')", $css);
		self::assertStringContainsString('url("'.$folder[1].'images/a(1).png")', $css);
	}

	public function testTheCombinedCssLeavesAnAddressThatIsNotRelativeToItsFolderAsWritten()
	{
		$css = $this->combinedCssOf(".a { background: url(/images/a.png); }\n.b { filter: url(#grad); }\n.c { background: url(//cdn.example.com/a.png); }\n.d { background: url(HTTP://example.org/a.png); }\n.e { background: url(../../../a.png); }\n.f { background: url('/images/a b.png'); }\n.g { background: url('../../../a b.png'); }\n.h { background: url(data:image/gif;base64,R0lGODlhAQABAAAAACw=); }\n.i { background: url(' /images/a.png'); }\n.j { background: url(\n/images/b.png); }\n.k { background: url(images/a.png); }\n");

		foreach(array('url(/images/a.png)', 'url(#grad)', 'url(//cdn.example.com/a.png)', 'url(HTTP://example.org/a.png)', 'url(../../../a.png)', "url('/images/a b.png')", "url('../../../a b.png')", 'url(data:image/gif;base64,R0lGODlhAQABAAAAACw=)', "url(' /images/a.png')", 'url(/images/b.png)') as $url)
		{
			self::assertStringContainsString($url, $css);
		}

		self::assertSame(1, preg_match('#url\([^)\'"]*/e107_web/css/images/a\.png\)#', $css), 'control: a relative path is still pointed at its folder');
	}

	public function testIsInAdmin()
	{
		$result = $this->js->isInAdmin();
		$this->assertFalse($result);

	}

	public function testHeaderFile()
	{
		$load = array(
			0 => array(
				'file' => '{e_PLUGIN}forum/js/forum.js',
				'zone' => 5,
				'opts' => []
			),
			1 => array(
				'file' => 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js',
				'zone' => 1,
				'opts' => []
			),
			2 => array(
				'file' => '{e_WEB}js/bootstrap-notify/js/bootstrap-notify.js',
				'zone' => 2,
				'opts' => []

			),
			3 => array(
				'file' => 'https://somewhere/something.min.js',
				'zone' => 3,
				'opts' => array('defer' => true)
			),
			4 => array(
				'file' => 'https://somewhere/async.js',
				'zone' => 4,
				'opts' => array('defer', 'async')
			),


		);

		foreach($load as $t)
		{
			$this->js->headerFile($t['file'], $t['zone'], null, null, $t['opts']);
		}

		// Test loaded files.

		$result = $this->js->renderJs('header', 1, true, true);
		$this->assertStringContainsString('<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>', $result);
		$this->assertStringContainsString('zone #1', $result);

		$result = $this->js->renderJs('header', 3, true, true);
		$this->assertStringContainsString('<script src="https://somewhere/something.min.js" defer></script>', $result);
		$this->assertStringContainsString('zone #3', $result);

		$result = $this->js->renderJs('header', 4, true, true);
		$this->assertStringContainsString('<script src="https://somewhere/async.js" defer async></script>', $result);
		$this->assertStringContainsString('zone #4', $result);

	}

	public function testFooterFile()
	{
		$load = array(
			0 => array(
				'file' => '{e_PLUGIN}forum/js/forum.js',
				'zone' => 5,
				'opts' => []
			),
			1 => array(
				'file' => 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js',
				'zone' => 1,
				'opts' => []
			),
			2 => array(
				'file' => '{e_WEB}js/bootstrap-notify/js/bootstrap-notify.js',
				'zone' => 2,
				'opts' => []

			),
			3 => array(
				'file' => 'https://somewhere/something.min.js',
				'zone' => 3,
				'opts' => array('defer' => true)
			),

			4 => array(
				'file' => 'https://somewhere/async.js',
				'zone' => 4,
				'opts' => array('defer', 'async')
			),


		);

		foreach($load as $t)
		{
			$this->js->footerFile($t['file'], $t['zone'], null, null, $t['opts']);
		}

		// Test loaded files.

		$result = $this->js->renderJs('footer', 1, true, true);
		$this->assertStringContainsString('<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>', $result);
		$this->assertStringContainsString('priority #1', $result);

		$result = $this->js->renderJs('footer', 3, true, true);
		$this->assertStringContainsString('<script src="https://somewhere/something.min.js" defer></script>', $result);
		$this->assertStringContainsString('priority #3', $result);

		$result = $this->js->renderJs('footer', 4, true, true);
		$this->assertStringContainsString('<script src="https://somewhere/async.js" defer async></script>', $result);
		$this->assertStringContainsString('priority #4', $result);

	}

	public function testTheEditorEngineKeepsItsTagAheadOfItsConfigurationWhenScriptsAreCombined()
	{
		$js = $this->combiningJs();
		$js->footerFile('{e_PLUGIN}forum/js/forum.js', 5);
		$js->footerFile('{e_PLUGIN}tinymce4/engines/tinymce4/tinymce.min.js', 5, '<script>var before;</script>');
		$js->footerFile('{e_PLUGIN}tinymce4/wysiwyg.php', 5);

		$result = $js->renderJs('footer', 5, true, true);

		self::assertStringNotContainsString('forum.js', $result, 'control: a script that is combined leaves no tag of its own');
		self::assertMatchesRegularExpression(
			'#<script>var before;</script>\s*<script src="[^"]*/tinymce4/engines/tinymce4/tinymce\.min\.js[^"]*"></script>\s*<script src="[^"]*/tinymce4/wysiwyg\.php[^"]*"></script>#',
			$result
		);
	}

	public function testTheEditorEngineKeepsItsOwnTagWhenScriptsAreCombined()
	{
		$js = $this->combiningJs();
		$js->footerFile('{e_PLUGIN}tinymce4/engines/tinymce4/tinymce.min.js', 5);

		$result = $js->renderJs('footer', 5, true, true);

		self::assertMatchesRegularExpression('#<script src="[^"]*/tinymce4/engines/tinymce4/tinymce\.min\.js[^"]*"></script>#', $result);
	}

	public function testASiteThatStillDefinesJsDeferGetsOrdinaryScripts()
	{
		$php = "echo defined('e_JS_DEFER') ? 'e_JS_DEFER is defined' : '', \"\\n\"; "
			."\$js = e107::getJs(); "
			."\$cache = new ReflectionProperty('e_jsmanager', '_cache_enabled'); "
			."\$cache->setAccessible(true); "
			."\$cache->setValue(\$js, true); "
			."\$js->footerFile('{e_PLUGIN}forum/js/forum.js', 5); "
			."\$js->footerFile('https://cdn.example.test/plain.js', 5); "
			."\$js->footerInline('var e107help = 1;', 5); "
			."echo \$js->renderJs('settings', null, true, true); "
			."echo \$js->renderJs('footer', 5, true, true); "
			."\$js->renderFile(array('{e_PLUGIN}tinymce4/wysiwyg.php'), true); "
			."\$js->renderCached('js'); "
			."echo \$js->renderJs('footer_inline', 5, true, true); ";

		$page = $this->outputOfBootedCli($php, '', array('e_JS_DEFER' => true));

		$this->journalCombinedFile($page, 'js');

		self::assertStringContainsString('e_JS_DEFER is defined', $page, 'precondition: the site defines the constant');
		self::assertStringContainsString('jQuery.extend(e107.settings, ', $page);
		self::assertStringNotContainsString('settings.jquery.php', $page);
		self::assertStringContainsString('<script src="https://cdn.example.test/plain.js"></script>', $page);
		self::assertMatchesRegularExpression('#<script src="[^"]*/tinymce4/wysiwyg\.php[^"]*"></script>#', $page);
		self::assertMatchesRegularExpression("#<script src='[^']*/cache/[0-9a-f]{32}\.js[^']*'></script>#", $page);
		self::assertStringContainsString('var e107help = 1;', $page);
		self::assertStringNotContainsString('window.onload', $page);
	}

	public function testAddLink()
	{
		$tests = array(
			0 => array(
				'expected' => '<link rel="preload" href="https://fonts.googleapis.com/css?family=Nunito&display=swap" as="style" onload="this.onload=null;" />',
				'input'    => array('rel' => 'preload', 'href' => 'https://fonts.googleapis.com/css?family=Nunito&display=swap', 'as' => 'style', 'onload' => "this.onload=null;"),
				'cacheid'  => false,
			),
			1 => array(
				'expected' => '<link rel="preload" href="' . e_THEME_ABS . 'bootstrap3/assets/fonts/fontawesome-webfont.woff2?v=4.7.0" as="font" type="font/woff2" crossorigin />', // partial
				'input'    => 'rel="preload" href="{THEME}assets/fonts/fontawesome-webfont.woff2?v=4.7.0" as="font" type="font/woff2" crossorigin',
				'cacheid'  => false,
			),
			2 => array(
				'expected' => '<link rel="preload" href="' . e_WEB_ABS . 'script.js?0" as="script" />',
				'input'    => array('rel' => 'preload', 'href' => '{e_WEB}script.js', 'as' => 'script'),
				'cacheid'  => true,
			),

			/* Static URLs enabled from this point. */

			3 => array(
				'expected' => '<link rel="preload" href="https://static.mydomain.com/e107_web/script.js?0" as="script" />',
				'input'    => array('rel' => 'preload', 'href' => '{e_WEB}script.js', 'as' => 'script'),
				'cacheid'  => true,
				'static'   => true,
			),
		);

		$tp = e107::getParser();

		foreach($tests as $var)
		{
			$static = !empty($var['static']) ? 'https://static.mydomain.com/' : null;
			$tp->setStaticUrl($static);

			$this->js->addLink($var['input'], $var['cacheid']);
			//	$this->assertSame($var['expected'],$actual);
		}

		$actual = $this->js->renderLinks(true);

		foreach($tests as $var)
		{
			$result = (strpos($actual, $var['expected']) !== false);
			$this->assertTrue($result, $var['expected'] . " was not found in the rendered links. Render links result:" . $actual . "\n\n");
		}

		// -----------------
		$static = [
			'https://static.mydomain.com/',
			'https://static2.mydomain.com/',
			'https://static3.mydomain.com/',
		];

		$tp->setStaticUrl($static);

		$staticTests = [
			0 => array(
				'expected' => '<link rel="preload" href="https://static.mydomain.com/e107_web/script.js?0" as="script" />',
				'input'    => array('rel' => 'preload', 'href' => '{e_WEB}script.js', 'as' => 'script'),
				'cacheid'  => true,
				'static'   => true,
			),
			1 => array( // the second distinct path, so the second configured domain. Entries 2 and 3 repeat it and must not move off that domain.
				'expected' => '<link rel="preload" as="image" type="image/jpeg" href="https://static2.mydomain.com/e107_themes/bootstrap3/image/header.jpg" media="(max-width: 415px)" />',
				'input'    => ['rel'=>'preload', 'as'=>'image', 'type'=> "image/jpeg", 'href'=>THEME_ABS.'image/header.jpg', 'media'=>"(max-width: 415px)"],
				'cacheid'  => false,
				'static'   => true,
			),
			2 => array(
				'expected' => '<link rel="preload" as="image" type="image/jpeg" href="https://static2.mydomain.com/e107_themes/bootstrap3/image/header.jpg" media="(max-width: 415px)" />',
				'input'    => ['rel'=>'preload', 'as'=>'image', 'type'=> "image/jpeg", 'href'=>THEME_ABS.'image/header.jpg', 'media'=>"(max-width: 415px)"],
				'cacheid'  => false,
				'static'   => true,
			),
			3 => array(
				'expected' => '<link rel="preload" as="image" type="image/jpeg" href="https://static2.mydomain.com/e107_themes/bootstrap3/image/header.jpg" media="(max-width: 415px)" />',
				'input'    => ['rel'=>'preload', 'as'=>'image', 'type'=> "image/jpeg", 'href'=>THEME_ABS.'image/header.jpg', 'media'=>"(max-width: 415px)"],
				'cacheid'  => false,
				'static'   => true,
			),

		];

		foreach($staticTests as $var)
		{
			$this->js->addLink($var['input'], $var['cacheid']);
		}

		$actual = $this->js->renderLinks(true);


		foreach($staticTests as $var)
		{
			$result = (strpos($actual, $var['expected']) !== false);
			self::assertTrue($result, $var['expected'] . " was not found in the rendered links. Render links result:" . $actual . "\n\n");
		}

	}


	function testRenderFavicon()
	{
		$file = e_PLUGIN."gsitemap/images/icon.png";
		$result = $this->js->renderFavicon($file);
		self::assertNotEmpty($result);


	}

	public function testOtherCssUrlCannotEscapeTheHrefAttribute()
	{
		$this->js->otherCSS('https://cdn.example.com/x/bootstrap.min.css"><script>alert(1)</script><link href="');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringNotContainsString('<script', $result);
		self::assertStringContainsString('&quot;&gt;&lt;script&gt;', $result);
		self::assertSame(1, substr_count($result, '<link'));
	}

	public function testOtherCssUrlCannotShiftTheRecordFields()
	{
		$this->js->otherCSS('https://cdn.example.com/x.css#|#<script>alert(1)</script>');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringNotContainsString('<script', $result);
		self::assertStringContainsString('href="https://cdn.example.com/x.css&lt;script&gt;', $result);
		self::assertSame(1, substr_count($result, '<link'));
	}

	public function testOtherCssUrlCannotShiftTheRecordFieldsWithADoubledSeparator()
	{
		$this->js->otherCSS('https://cdn.example.com/x.css##|#|#<script>alert(1)</script>');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringNotContainsString('<script', $result);
		self::assertSame(1, substr_count($result, '<link'));
	}

	public function testOtherCssMediaCannotEscapeTheMediaAttribute()
	{
		$this->js->otherCSS('https://cdn.example.com/x.css', 'all" onload="alert(1)');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringNotContainsString('onload="', $result);
		self::assertStringContainsString('href="https://cdn.example.com/x.css"', $result);
	}

	public function testOtherCssMediaCannotShiftTheRecordFields()
	{
		$this->js->otherCSS('https://cdn.example.com/x.css', 'all#|#https://attacker.example.net/x.css');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringContainsString('href="https://cdn.example.com/x.css"', $result);
	}

	public function testOtherCssMediaCannotShiftTheRecordFieldsWithADoubledSeparator()
	{
		$this->js->otherCSS('https://cdn.example.com/x.css', 'all##|#|#https://attacker.example.net/x.css');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringContainsString('href="https://cdn.example.com/x.css"', $result);
		self::assertStringNotContainsString('href="https://attacker.example.net/x.css"', $result);
	}

	public function testOtherCssUrlKeepsOneAmpersandEntity()
	{
		$this->js->otherCSS('{e_WEB}css/x.css?v=1');

		$result = $this->js->renderJs('other_css', null, 'css', true);

		self::assertStringContainsString('css/x.css?v=1&amp;', $result);
		self::assertStringNotContainsString('&amp;amp;', $result);
	}

	public function testHeaderFileUrlCannotEscapeTheSrcAttribute()
	{
		$this->js->headerFile('https://cdn.example.com/x.js"></script><script>alert(1)</script><script src="', 1);

		$result = $this->js->renderJs('header', 1, true, true);

		self::assertSame(1, substr_count($result, '<script'));
	}

	public function testHeaderFileUrlCannotShiftTheRecordFields()
	{
		$this->js->headerFile('https://cdn.example.com/x.js#|#<script>alert(1)</script>', 1);

		$result = $this->js->renderJs('header', 1, true, true);

		self::assertSame(1, substr_count($result, '<script'));
	}

	/**
	 * @return e_jsmanager one that combines what it can, as on a site with JS/CSS Cache on
	 */
	private function combiningJs()
	{
		return $this->make('e_jsmanager', array('_cache_enabled' => true));
	}

	/**
	 * @param array<int, array{path: string, media: string}> $files
	 * @return string the name {@see e_jsmanager::getCacheFileId()} gives their combined file
	 */
	private function combinedFileId(array $files)
	{
		return $this->privateMethod('getCacheFileId')->invoke($this->js, $files);
	}

	/**
	 * Journal the combined file a page links, so the sandbox takes it back even when the test fails.
	 * @param string $page
	 * @param string $type css|js
	 * @return string the file's name, or '' when the page links none
	 */
	private function journalCombinedFile($page, $type)
	{
		if(!preg_match('#/cache/([0-9a-f]{32}\.'.$type.')#', $page, $combined))
		{
			return '';
		}

		\Helper\AppFileRegistry::didWrite(e107::getFolder('web').'cache/'.$combined[1]);

		return $combined[1];
	}

	/**
	 * @param string $name
	 * @return ReflectionMethod the e_jsmanager method of that name, callable from here though private
	 */
	private function privateMethod($name)
	{
		$method = new ReflectionMethod('e_jsmanager', $name);
		$method->setAccessible(true);

		return $method;
	}

	/**
	 * @param string $css
	 * @return string what {@see e_jsmanager::compress()} makes of it for the combined CSS
	 */
	private function compressedCss($css)
	{
		return $this->privateMethod('compress')->invoke($this->js, $css, 'css');
	}

	/**
	 * @param string $css a stylesheet's text
	 * @return string what the combined CSS holds for a stylesheet in e107_web/css/ with that text
	 */
	private function combinedCssOf($css)
	{
		$file = '{e_WEB}css/e107_tests_urls.css';
		$this->writeAppFile(e107::getParser()->replaceConstants($file), $css);

		return $this->combinedSection($this->js, $file, 'all');
	}

	/**
	 * @param e_jsmanager $js
	 * @param string $file
	 * @param string $media
	 * @return string what the combined CSS should hold for the file
	 */
	private function combinedSection($js, $file, $media)
	{
		$path = e107::getParser()->replaceConstants($file);
		$css = $this->privateMethod('getCacheFileContent')->invoke($js, $path, 'css');

		return "/* File: ".str_replace('../', '', $path)." */\n".($media === 'all' ? $css : '@media '.$media.'{'.$css.'}')."\n";
	}

}
