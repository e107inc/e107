<?php

namespace e107\Theme;

class PagePlaceholdersTest extends \Codeception\Test\Unit
{
	use \Test\Locales;

	const TURKISH_LOCALE = array('tr_TR.UTF-8', 'tr_TR.utf8');
	const CAPTION = 'Tag: "x\' data-added=1 >y"';
	const CAPTION_IN_ATTRIBUTE = 'Tag: &quot;x&#039; data-added=1 &gt;y&quot;';
	const CAPTION_UNQUOTED = 'Tag:&#32;&quot;x&#039;&#32;data-added=1&#32;&gt;y&quot;';
	const CAPTION_IN_SCRIPT = 'Tag: \u0022x\u0027 data-added=1 \u003Ey\u0022';
	const BREADCRUMB = '<ul class="breadcrumb"><li>Home</li></ul>';
	const BREADCRUMB_IN_ATTRIBUTE = '&lt;ul class=&quot;breadcrumb&quot;&gt;&lt;li&gt;Home&lt;/li&gt;&lt;/ul&gt;';

	/**
	 * @dataProvider provideMarkup
	 */
	public function testAValueIsEncodedForThePlaceItsPlaceholderStandsIn($markup, $expected)
	{
		$this->assertSame($expected, $this->placeholders()->fill($markup));
	}

	public static function provideMarkup()
	{
		return array(
			'text keeps the markup'          => array('<h1>{---CAPTION---}</h1>{---BREADCRUMB---}', '<h1>'.self::CAPTION.'</h1>'.self::BREADCRUMB),
			'after an opening bracket'       => array('<{---CAPTION---}> <{---TITLE---}img data-added=1>', '&lt;'.self::CAPTION.'> &lt;img data-added=1>'),
			'after a bracket in raw text'    => array('<title><{---TITLE---}/title><i title="x"></title>', '<title><{---TITLE---}/title><i title="x"></title>'),
			'picture given partly as data'   => array('<img src="data:image/png;base64,A+/{---TITLE---}A==">', '<img src="data:image/png;base64,A+/A==">'),
			'after a bracket, no such name'  => array('<{---NOSUCH---}>', '<{---NOSUCH---}>'),
			'double-quoted attribute'        => array('<meta content="{---CAPTION---}" />', '<meta content="'.self::CAPTION_IN_ATTRIBUTE.'" />'),
			'single-quoted attribute'        => array("<input value='{---CAPTION---} z' name='q'>", "<input value='".self::CAPTION_IN_ATTRIBUTE." z' name='q'>"),
			'unquoted attribute'             => array('<i data-a={---CAPTION---}>', '<i data-a='.self::CAPTION_UNQUOTED.'>'),
			'empty value'                    => array('<a href="{---TITLE---}">', '<a href="">'),
			'empty unquoted value'           => array('<a rel={---TITLE---} title="x data-added=1">', '<a rel="" title="x data-added=1">'),
			'name starting with an equals sign' => array('<a ="{---CAPTION---}">', '<a ="{---CAPTION---}">'),
			'event handler'                  => array('<a onclick="go(\'{---CAPTION---}\')">', '<a onclick="go(\''.self::CAPTION_IN_SCRIPT.'\')">'),
			'empty unquoted event handler'   => array('<a onclick={---TITLE---} title="x data-added=1">', '<a onclick="" title="x data-added=1">'),
			'unquoted event handler'         => array('<a onclick=go(\'{---CAPTION---}\')>', '<a onclick=go(\''.str_replace(' ', '&#32;', self::CAPTION_IN_SCRIPT).'\')>'),
			'script'                         => array('<script>var a = "{---CAPTION---}";</script>', '<script>var a = "'.self::CAPTION_IN_SCRIPT.'";</script>'),
			'style'                          => array('<style>i{content:"{---CAPTION---}"}</style>', '<style>i{content:"Tag: \22 x\27  data-added=1 \3E y\22 "}</style>'),
			'title'                          => array('<title>{---CAPTION---}</title>', '<title>'.self::CAPTION_IN_ATTRIBUTE.'</title>'),
			'textarea'                       => array('<textarea>{---BREADCRUMB---}</textarea>', '<textarea>'.self::BREADCRUMB_IN_ATTRIBUTE.'</textarea>'),
			'comment'                        => array('<!-- {---CAPTION---} --><p>{---TITLE---}z</p>', '<!-- {---CAPTION---} --><p>z</p>'),
			'attribute holding a >'          => array('<a title="a > b" rel="{---TITLE---}">z</a>', '<a title="a > b" rel="">z</a>'),
			'after a drawing with a self-closed title' => array('<svg><title/><path/></svg><h1>{---CAPTION---}</h1>', '<svg><title/><path/></svg><h1>'.self::CAPTION.'</h1>'),
			'title of a drawing'             => array('<svg><title>{---CAPTION---}</title></svg>', '<svg><title>'.self::CAPTION_IN_ATTRIBUTE.'</title></svg>'),
			'braces typed on both sides of a tag' => array('<h1>{---</h1><input value="} {---CAPTION---}">', '<h1>{---</h1><input value="} '.self::CAPTION_IN_ATTRIBUTE.'">'),
			'no such placeholder'            => array('<p title="{---OTHER---}">{---OTHER---}</p>', '<p title="{---OTHER---}">{---OTHER---}</p>'),
		);
	}

	public function testTextAndPicturesThatStartLikeAScriptAddressAreFilled()
	{
		$placeholders = new PagePlaceholders(\e107::getParser(), array('{---CAPTION---}' => 'Data: what we keep', '{---IMAGE---}' => 'data:image/png;base64,AA=='));

		$this->assertSame(
			'<meta content="Data: what we keep"><img alt="Data: what we keep" src="data:image/png;base64,AA=="><a title="Data: what we keep">z</a>',
			$placeholders->fill('<meta content="{---CAPTION---}"><img alt="{---CAPTION---}" src="{---IMAGE---}"><a title="{---CAPTION---}">z</a>')
		);
		$this->assertSame('<iframe src="{---IMAGE---}">', $placeholders->fill('<iframe src="{---IMAGE---}">'));
	}

	/**
	 * @dataProvider provideAddressesWithAScriptSchemeOnceFilled
	 */
	public function testAnAddressThatWouldBecomeAScriptIsLeftAsWritten($address)
	{
		$link = '<a href="'.$address.'">z</a>';

		$this->assertSame($link, $this->placeholders()->fill($link));
	}

	public static function provideAddressesWithAScriptSchemeOnceFilled()
	{
		return array(
			'plain'                           => array('java{---TITLE---}script:x'),
			'encoded letter'                  => array('java&#115;{---TITLE---}cript:x'),
			'leading control character'       => array('&#1;java{---TITLE---}script:x'),
			'line break inside'               => array('ja&#13;va{---TITLE---}script:x'),
			'reference without a semicolon'   => array('&#106ava{---TITLE---}script:x'),
			'encoded colon without semicolon' => array('java{---TITLE---}script&#58x'),
		);
	}

	public function testTagsAndAddressesAreReadWithoutRegardToTheLocale()
	{
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$placeholders = $this->placeholders();

			$this->assertSame('<INPUT VALUE="'.self::CAPTION_IN_ATTRIBUTE.'">', $placeholders->fill('<INPUT VALUE="{---CAPTION---}">'));
			$this->assertSame('<SCRIPT>"'.self::CAPTION_IN_SCRIPT.'"</script>', $placeholders->fill('<SCRIPT>"{---CAPTION---}"</script>'));
			$this->assertSame('<TITLE>'.self::CAPTION_IN_ATTRIBUTE.'</title>', $placeholders->fill('<TITLE>{---CAPTION---}</title>'));
			$this->assertSame('<a href="JAVA{---TITLE---}SCRIPT:x">', $placeholders->fill('<a href="JAVA{---TITLE---}SCRIPT:x">'));
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @dataProvider provideLongElements
	 */
	public function testAPlaceholderAfterALongElementIsFilled($start, $end)
	{
		$long = $start.str_repeat('x', 1500000).$end;

		$this->assertSame($long.'<h1>'.self::CAPTION.'</h1>', $this->placeholders()->fill($long.'<h1>{---CAPTION---}</h1>'));
	}

	public static function provideLongElements()
	{
		return array(
			'textarea' => array('<textarea>', '</textarea>'),
			'style'    => array('<style>', '</style>'),
			'script'   => array('<script>', '</script>'),
			'comment'  => array('<!--', '-->'),
		);
	}

	public function testAValueMayNameThePlaceholdersAfterIt()
	{
		$placeholders = new PagePlaceholders(\e107::getParser(), array(
			'{---CAPTION---}'    => '<b title="{---BREADCRUMB---}">News</b> {---BREADCRUMB---}',
			'{---BREADCRUMB---}' => self::BREADCRUMB.'{---CAPTION---}',
		));

		$this->assertSame(
			'<b title="'.self::BREADCRUMB_IN_ATTRIBUTE.'{---CAPTION---}">News</b> '.self::BREADCRUMB.'{---CAPTION---}',
			$placeholders->fill('{---CAPTION---}')
		);
	}

	public function testTextNamingAPlaceholderManyTimesDoesNotGrowThePageWithoutLimit()
	{
		$typed = str_repeat('{---CAPTION---}{---BREADCRUMB---}', 200);
		$placeholders = new PagePlaceholders(\e107::getParser(), array('{---CAPTION---}' => $typed, '{---BREADCRUMB---}' => '<li>'.$typed.'</li>'));

		$page = '<h1>{---CAPTION---}</h1><p>'.$typed.'</p><p>'.$typed.'</p>';

		$this->assertLessThanOrEqual(strlen($page) + PagePlaceholders::ROOM_IN_PAGE, strlen($placeholders->fill($page)));
	}

	public function testTheLayoutsHeadingIsFilledAfterTextNamingItManyTimes()
	{
		$typed = '<p>'.str_repeat('{---CAPTION---}', 500).'</p>';

		$this->assertStringEndsWith('<h1>'.self::CAPTION.'</h1>', $this->placeholders()->fill($typed.'<h1>{---CAPTION---}</h1>'));
	}

	private function placeholders()
	{
		return new PagePlaceholders(\e107::getParser(), array('{---CAPTION---}' => self::CAPTION, '{---TITLE---}' => null, '{---BREADCRUMB---}' => self::BREADCRUMB));
	}
}
