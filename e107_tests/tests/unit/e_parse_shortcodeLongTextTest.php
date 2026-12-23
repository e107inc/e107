<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The braces {@see e_parse_shortcode::parseCodes()} takes for a shortcode.
 */
class e_parse_shortcodeLongTextTest extends \Codeception\Test\Unit
{
	public function testAShortcodeIsFoundBehindBracesThatNameNone()
	{
		$shown = array(
			'{LONGTEXT} b'                => 'x b',
			"{A {LONGTEXT \x02{LONGTEXT}" => "{A {LONGTEXT \x02x",
			'{a} { LONGTEXT} {LONGTEXT }' => '{a} { LONGTEXT} {LONGTEXT }',
			'{ {LONGTEXT}{LONGTEXT}'      => '{ xx',
			'{LONGTEXT'                   => '{LONGTEXT',
		);

		foreach ($shown as $text => $expected)
		{
			self::assertSame($expected, e107::getScParser()->parseCodes($text, false, array('LONGTEXT' => 'x')), $text);
		}
	}

	public function testATextIsReadInStepWithItsLength()
	{
		$text = str_repeat('{X', 32000) . ' }';
		$jit = ini_set('pcre.jit', '0');
		$before = getrusage();

		try
		{
			self::assertSame($text, e107::getScParser()->parseCodes($text, false));
		}
		finally
		{
			if ($jit !== false)
			{
				ini_set('pcre.jit', $jit);
			}
		}

		$after = getrusage();
		self::assertLessThan(5, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
	}
}
