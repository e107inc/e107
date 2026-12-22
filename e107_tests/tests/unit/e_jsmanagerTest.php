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
		$paths = array('{e_WEB}js/core/all.jquery.js', '{e_WEB}js/rate/js/jquery.raty.js');
		$token = new ReflectionMethod('e_jsmanager', 'cacheToken');
		$token->setAccessible(true);
		$fileId = new ReflectionMethod('e_jsmanager', 'getCacheFileId');
		$fileId->setAccessible(true);

		self::assertSame(md5(e_HTTP.implode('', $paths).$token->invoke($this->js)), $fileId->invoke($this->js, $paths));
		self::assertNotSame(md5(e_HTTP.implode('', $paths).$this->js->getCacheId()), $fileId->invoke($this->js, $paths), 'the name would not change with the release');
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
		$js = $this->make('e_jsmanager', array('_cache_enabled' => true));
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

		if(preg_match("#/cache/([0-9a-f]{32}\.js)#", $page, $combined))
		{
			\Helper\AppFileRegistry::didWrite(e107::getFolder('web').'cache/'.$combined[1]);
		}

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


	public function testLoadOptionsReachTheLibraryFileTheyAreGivenWithAndNoOther()
	{
		$header = $this->outputOfBootedCli("e107::js('core', 'e107help/deferred.js', array('defer' => true)); e107::js('core', 'e107help/plain.js'); "
			."e107::getJs()->requireCoreLib('e107help/direct.js'); echo e107::getJs()->renderJs('header', 2, true, true);");

		self::assertMatchesRegularExpression('#<script src="[^"]*e107help/deferred\.js[^"]*" defer></script>#', $header);
		self::assertMatchesRegularExpression('#<script src="[^"]*e107help/plain\.js[^"]*"></script>#', $header);
		self::assertMatchesRegularExpression('#<script src="[^"]*e107help/direct\.js[^"]*"></script>#', $header);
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

}
