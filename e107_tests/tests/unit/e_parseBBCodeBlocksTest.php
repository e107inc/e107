<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The bbcodes whose content {@see e_parse::toHTML()} takes as one block: [table], [html], [php], [code], [scode] and [hide].
 */
class e_parseBBCodeBlocksTest extends \Codeception\Test\Unit
{
	/**
	 * @dataProvider textProvider
	 */
	public function testABlockEndsAtTheFirstClosingTagOfItsName($text, $shown)
	{
		self::assertSame($shown, strip_tags(e107::getParser()->toHTML($text, true, 'BODY')));
	}

	public function textProvider()
	{
		return array(
			'a block and an opening tag'          => array('[code]a[/code] [code]b', 'a [code]b'),
			'an opening tag inside a block'       => array('[code]a [code]b[/code] c[/code]', 'a &#091;code]b c[/code]'),
			'a numbered block'                    => array('[code]a[/code5]b[/code] c', 'a&#091;/code5]b c'),
			'a numbered tag without its closing'  => array('[code5]a [code]b[/code] c', '[code5]a [code]b[/code] c'),
			'a block after an open one'           => array('[table]a [html]b[/html] c', '[table]a b c'),
			'a closing tag inside another block'  => array('[code]a [table]b[/code] c[/table]', 'a &#091;table]b c[/table]'),
			'another code with the same beginning' => array('[codex]a[/codex] [code]b[/code]', '[codex]a[/codex] b'),
			'an unfinished closing tag'           => array('[code]a[/code', '[code]a[/code'),
			'an opening tag alone'                => array('a [table]', 'a [table]'),
			'an empty block'                      => array('[code][/code]b', 'b'),
			'an unfinished opening tag'           => array('[b]a[/b] [b c [i', 'a [b c [i'),
			'a bracket before a tag'              => array('[ [b]a[/b] [-] [/', '[ a [-] [/'),
		);
	}

	public function testAVeryLongBlockLeavesNothingBehindIt()
	{
		$long = str_repeat('a', 1000100);

		foreach (array('table' => $long, 'code' => $long, 'php' => '') as $name => $shown)
		{
			$html = strip_tags(e107::getParser()->toHTML("b [$name]{$long}[/$name] c", true, 'BODY'));

			self::assertTrue($html === "b $shown c", $name . ': ' . strlen($html) . ' bytes, ending ' . substr($html, -20));
		}
	}

	public function testATextIsSplitWhereAPatternReadingBlockAfterBlockSplitsIt()
	{
		$split = new ReflectionMethod('e_parse', 'splitAtBBCodeBlocks');
		$split->setAccessible(true);
		$readings = array(
			array('(code|scode|hide)', false, '#(\[(code|scode|hide).*?\[/\2\])#is'),
			array('code(?![a-z_])(\d*)(?!\d)', true, '#(\[code(?![a-z_])(\d*)(?!\d)[^\]\n]*\].*?\[/code(?![a-z_])\2(?!\d)[^\]\n]*\])#is'),
		);
		$texts = array('');
		$differing = array();

		for ($length = 1; $length <= 4; $length++)
		{
			$longer = array();

			foreach ($texts as $text)
			{
				foreach (array('[code]', '[/code]', '[CODE', '[/Code', '[code5]', '[/code5]', '[scode]', '[/scode]', '[hide]', '[/hide]', ']', "\n", 'x') as $piece)
				{
					$longer[] = $text . $piece;
				}
			}

			$texts = $longer;

			foreach ($texts as $text)
			{
				foreach ($readings as $reading)
				{
					if ($split->invoke(null, $text, $reading[0], $reading[1]) !== preg_split($reading[2], $text, -1, PREG_SPLIT_DELIM_CAPTURE))
					{
						$differing[] = $text;
					}
				}
			}
		}

		self::assertSame(array(), $differing);
	}

	/**
	 * @dataProvider lengthProvider
	 */
	public function testAPageIsReadInStepWithItsLength($piece, $length)
	{
		$text = str_repeat($piece, (int) ($length / strlen($piece)));
		$before = getrusage();

		$html = e107::getParser()->toHTML($text, true, 'BODY');

		$after = getrusage();
		self::assertSame(substr_count($text, '[table]'), substr_count($html, '[table]'));
		self::assertLessThan(4, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec'] + ($after['ru_utime.tv_usec'] - $before['ru_utime.tv_usec']) / 1e6);
	}

	public function lengthProvider()
	{
		return array(
			'[code]'           => array('[code]', 409600),
			'[table]'          => array('[table]', 409600),
			'[code] and a tag' => array('[code]<b>', 409600),
			'[b'               => array('[b', 102400),
		);
	}
}
