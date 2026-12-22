<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class e_parse_cleanHtmlAttributeCountTest extends \Codeception\Test\Unit
{
	use \Test\ProcessorTime;

	protected function _before()
	{
		\Test\CommandLineClasses::judge();
	}

	protected function _after()
	{
		\Test\CommandLineClasses::restore();
	}

	/**
	 * @return e_parse a parser cleaning as it does for an author without script access
	 */
	private function parserWithoutScriptAccess()
	{
		$tp = new e_parse();
		$tp->setScriptAccess(e_UC_NOBODY);

		return $tp;
	}

	/**
	 * @param int $count
	 * @return string $count attributes, each with another name
	 */
	private static function attributes($count)
	{
		return ' a' . implode(' a', range(1, $count));
	}

	public static function tagsWithTooManyAttributes()
	{
		$many = self::attributes(1100);

		return array(
			'plain' => array('<b' . $many . '>x</b>'),
			'after a value holding the end of a tag' => array('<b title=">"' . $many . '>x</b>'),
			'after an equals sign and a quote' => array('<b =y="' . $many . '">x</b>'),
			'after an equals sign and a whole value' => array('<b =y=">"' . $many . '>x</b>'),
			'after a name holding another tag' => array('<b<i' . $many . '>x</b>'),
			'inside another tag' => array('<b a <b' . $many . '>x</b>'),
			'never ended' => array('<b' . $many),
		);
	}

	/**
	 * @dataProvider tagsWithTooManyAttributes
	 */
	public function testATagWithTooManyAttributesIsKeptAsText($posted)
	{
		$stored = $this->parserWithoutScriptAccess()->cleanHtml('<p>before</p>' . $posted);

		$this->assertStringContainsString('<p>before</p>', $stored);
		$this->assertStringContainsString('&lt;b', $stored);
		$this->assertStringNotContainsString('<b', $stored);
	}

	public function testATagInAnEncodingTheTextDeclaresIsNoTag()
	{
		$many = self::attributes(1100);

		$this->assertStringContainsString('+ADw-b' . $many, $this->parserWithoutScriptAccess()->cleanHtml('<meta charset="utf-7">+ADw-b' . $many . ' +AD4-x'));
	}

	public function testTheReferencesWrittenWithoutMbstringAreTheSame()
	{
		$text = "<b>a\xC2\x80 \xC3\xB6 \xE2\x82\xAC \xEF\xBF\xBD \xF0\x9F\x98\x80 \xF4\x8F\xBF\xBF</b>";
		$encode = new ReflectionMethod('e_parse', 'encodeNumericReferences');
		$encode->setAccessible(true);

		$this->assertSame('<b>a&#128; &#246; &#8364; &#65533; &#128512; &#1114111;</b>', $encode->invoke(null, $text));
		$this->assertSame('L??', $encode->invoke(null, "L\xE9\x82"));
	}

	public static function textAfterATagWithTooManyAttributes()
	{
		$many = self::attributes(1100);

		return array(
			'after a style' => array('<p>one</p><style>/* a <b' . $many . ' */</style><p>two</p>', '<p>two</p>'),
			'in the next item' => array('<ul><li>a <b' . $many . '</li><li>two</li></ul>', '</li><li>two</li></ul>'),
			'in a comment' => array('<p>one</p><!-- a <b' . $many . ' -->', '<!-- a <b' . $many . ' -->'),
		);
	}

	/**
	 * @dataProvider textAfterATagWithTooManyAttributes
	 */
	public function testTheTextAfterATagWithTooManyAttributesStays($posted, $end)
	{
		$this->assertStringEndsWith($end, $this->parserWithoutScriptAccess()->cleanHtml($posted));
	}

	public function testATagWithManyAttributesIsCleanedAsAnyOther()
	{
		$this->assertSame('<b class="c">x</b>', $this->parserWithoutScriptAccess()->cleanHtml('<b class="c" onclick="x()"' . self::attributes(900) . '>x</b>'));
	}

	public function testAnInlineScriptOfAnAuthorWhoMayPostOneStaysAsTyped()
	{
		$tp = new e_parse();
		$tp->setScriptAccess(e_UC_PUBLIC);

		$this->assertStringContainsString('a <b)', $tp->cleanHtml('<p>before</p><script>if (a <b) { c = "' . self::attributes(1100) . '"; }</script>'));
	}

	public function testCleaningTakesTimeInStepWithTheNumberOfAttributes()
	{
		$tag = '<b' . self::attributes(90000) . '>x</b>';
		$texts = array(
			'one tag' => $tag,
			'in a declared encoding' => '<meta charset="utf-7">' . strtr($tag, array('<' => '+ADw-', '>' => '+AD4-')),
			'in UTF-16' => implode("\0", str_split('<?x>' . $tag)) . "\0<body>",
			'tags inside one another' => str_repeat('<b', 200000),
			'tags inside values' => str_repeat('<b/a=', 90000),
		);

		foreach (self::leastProcessorTimesOver(array($this->parserWithoutScriptAccess(), 'cleanHtml'), $texts, 1) as $name => $seconds)
		{
			$this->assertLessThan(3, $seconds, $name);
		}
	}
}
