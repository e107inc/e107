<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class eUrlRuleTest extends \Test\Unit
{
	/**
	 * @dataProvider linksGivenASpareParameter
	 * @param array $rule
	 * @param string $pattern
	 * @param array $params
	 * @param string $expected
	 * @param array $options
	 * @param string|null $route the route to build when the rule's own names a part of the pattern
	 */
	public function testASpareParameterGoesAfterTheAddressOnlyOnARuleEndingInAnAsteriskWithAPlainNameAndAValueOfOneSegment(array $rule, $pattern, array $params, $expected, array $options = array('amp' => '&amp;', 'encode' => true), $route = null)
	{
		$urlRule = new eUrlRule($rule, $pattern);
		$router = new eRouter();
		$route = $route === null ? $rule[0] : $route;

		$first = $urlRule->createUrl($router, $route, $params, $options);
		$second = $urlRule->createUrl($router, $route, $params, $options);

		self::assertSame(array($expected, $expected), array($first, $second));
	}

	public function linksGivenASpareParameter()
	{
		$item = array('view/item');
		$pattern = 'item/<id:[\d]+>/*';

		return array(
			'one spare parameter' => array($item, $pattern, array('id' => 5, 'colour' => 'red'), 'item/5/colour/red'),
			'two, in the order given' => array($item, $pattern, array('size' => 'big', 'id' => 5, 'colour' => 'red'), 'item/5/size/big/colour/red'),
			'a rule without the asterisk keeps them in the query string' => array($item, 'item/<id:[\d]+>', array('id' => 5, 'colour' => 'red'), 'item/5?colour=red'),
			'a value of zero' => array($item, $pattern, array('id' => 5, 'page' => 0), 'item/5/page/0'),
			'a name of letters, digits and underscores' => array($item, $pattern, array('id' => 5, 'Page_2' => 'x'), 'item/5/Page_2/x'),
			'a value that needs encoding' => array($item, $pattern, array('id' => 5, 'colour' => 'a b&c?d#e%f'), 'item/5/colour/a%20b%26c%3Fd%23e%25f'),
			'the same with the encode option off' => array($item, $pattern, array('id' => 5, 'colour' => 'a b&c'), 'item/5/colour/a%20b%26c', array('amp' => '&', 'encode' => false)),
			'an empty value stays in the query string' => array($item, $pattern, array('id' => 5, 'colour' => '', 'size' => 'big'), 'item/5/size/big?colour='),
			'a null value stays in the query string' => array($item, $pattern, array('id' => 5, 'colour' => null, 'size' => 'big'), 'item/5/size/big?colour'),
			'a false value stays in the query string' => array($item, $pattern, array('id' => 5, 'colour' => false, 'size' => 'big'), 'item/5/size/big?colour='),
			'a value holding a slash stays in the query string' => array($item, $pattern, array('id' => 5, 'path' => 'a/b', 'size' => 'big'), 'item/5/size/big?path=a%2Fb'),
			'a value holding a backslash stays in the query string' => array($item, $pattern, array('id' => 5, 'path' => 'a\\b', 'size' => 'big'), 'item/5/size/big?path=a%5Cb'),
			'a value holding a dot stays in the query string' => array($item, $pattern, array('id' => 5, 'up' => '..', 'file' => 'app.js', 'ratio' => 1.5, 'size' => 'big'), 'item/5/size/big?up=..&amp;file=app.js&amp;ratio=1.5'),
			'a value holding a NUL byte stays in the query string' => array($item, $pattern, array('id' => 5, 'colour' => "a\0b", 'size' => 'big'), 'item/5/size/big?colour=a%00b'),
			'an array stays in the query string' => array($item, $pattern, array('id' => 5, 'colour' => array('a' => 'red'), 'size' => 'big'), 'item/5/size/big?colour[a]=red'),
			'a name with a hyphen stays in the query string' => array($item, $pattern, array('id' => 5, 'sort-by' => 'date', 'size' => 'big'), 'item/5/size/big?sort-by=date'),
			'a name with a space stays in the query string' => array($item, $pattern, array('id' => 5, 'two words' => 'red', 'size' => 'big'), 'item/5/size/big?two%20words=red'),
			'a name with a dot stays in the query string' => array($item, $pattern, array('id' => 5, 'a.b' => 'red', 'size' => 'big'), 'item/5/size/big?a.b=red'),
			'a name holding a slash stays in the query string' => array($item, $pattern, array('id' => 5, 'a/b' => 'red', 'size' => 'big'), 'item/5/size/big?a%2Fb=red'),
			'a name with a letter outside ASCII stays in the query string' => array($item, $pattern, array('id' => 5, "f\xC3\xA4rbe" => 'red', 'size' => 'big'), 'item/5/size/big?f%C3%A4rbe=red'),
			'a name that starts with an underscore stays in the query string' => array($item, $pattern, array('id' => 5, '_colour' => 'red', 'size' => 'big'), 'item/5/size/big?_colour=red'),
			'a name that starts with a digit stays in the query string' => array($item, $pattern, array('id' => 5, '2nd' => 'red', 'size' => 'big'), 'item/5/size/big?2nd=red'),
			'a name that is a number stays in the query string' => array($item, $pattern, array('id' => 5, 7 => 'red', 'size' => 'big'), 'item/5/size/big?7=red'),
			'a name that ends in a line feed stays in the query string' => array($item, $pattern, array('id' => 5, "colour\n" => 'red', 'size' => 'big'), 'item/5/size/big?colour%0A=red'),
			'a name the rule\'s route is built from stays in the query string' => array(array('show/<kind>'), 'kind/<kind:[a-z]+>/*', array('kind' => 'small', 'colour' => 'red'), 'kind/big/colour/red?kind=small', array('amp' => '&amp;', 'encode' => true), 'show/big'),
			'the name of the form token stays in the query string' => array($item, $pattern, array('id' => 5, 'e-token' => 'abc', 'size' => 'big'), 'item/5/size/big?e-token=abc'),
			'the name the router reads an address from stays in the query string' => array($item, $pattern, array('id' => 5, 'route' => 'news', 'size' => 'big'), 'item/5/size/big?route=news'),
			'nothing that fits the address' => array($item, $pattern, array('id' => 5, 'colour' => '', 'shape' => array('round')), 'item/5?colour=&amp;shape[0]=round'),
			'the suffix follows the parameters' => array(array('view/item', 'urlSuffix' => '.html'), $pattern, array('id' => 5, 'colour' => 'red'), 'item/5/colour/red.html'),
			'the suffix comes before the query string' => array(array('view/item', 'urlSuffix' => '.html'), $pattern, array('id' => 5, 'colour' => 'red', 'size' => ''), 'item/5/colour/red.html?size='),
			'only the names the rule allows' => array(array('view/item', 'allowVars' => array('colour')), $pattern, array('id' => 5, 'colour' => 'red', 'size' => 'big'), 'item/5/colour/red'),
			'no name allowed beside the pattern\'s own' => array(array('view/item', 'allowVars' => false), $pattern, array('id' => 5, 'colour' => 'red'), 'item/5'),
			'no name allowed on a rule with no parameter of its own' => array(array('view/item', 'allowVars' => false), 'list/*', array('colour' => 'red'), 'list?colour=red'),
			'a pattern that is the asterisk alone' => array($item, '*', array('colour' => 'red'), 'colour/red'),
		);
	}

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
