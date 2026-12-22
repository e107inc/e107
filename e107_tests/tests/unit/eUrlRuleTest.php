<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class eUrlRuleTest extends \Codeception\Test\Unit
{
	/**
	 * @dataProvider valuesForARuleThatMatchesThem
	 * @param string $pattern
	 * @param string $value
	 * @param string|false $expected
	 */
	public function testARuleThatMatchesValuesBuildsALinkOnlyFromAValueItsPatternReadsWhole($pattern, $value, $expected)
	{
		$urlRule = new eUrlRule(array('view/item', 'matchValue' => true), $pattern);

		self::assertSame($expected, $urlRule->createUrl(new eRouter(), 'view/item', array('code' => $value), array('amp' => '&amp;', 'encode' => true)));
	}

	public function valuesForARuleThatMatchesThem()
	{
		$letters = 'item/<code:[a-z]+>';

		return array(
			'a value the pattern reads whole' => array($letters, 'abc', 'item/abc'),
			'a value the pattern reads, in another case' => array($letters, 'ABC', 'item/ABC'),
			'a value that ends outside the pattern' => array($letters, 'abc1', false),
			'a value that starts outside the pattern' => array($letters, '1abc', false),
			'a value that ends in a line feed' => array($letters, "abc\n", false),
			'a value of letters outside ASCII under a letter class' => array('item/<code:[\pL]+>', "\xC4\x8Daj", 'item/%C4%8Daj'),
		);
	}
}
