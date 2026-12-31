<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Under the SEF user URLs a profile link carries the member's display name where the profile route can read that name back, and the member's id where it cannot.
 */
class core_user_rewrite_urlTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/**
	 * @dataProvider displayNamesAndTheirProfileAddresses
	 * @param string $format the url_sef_translate preference
	 * @param string $name the display name as stored
	 * @param string $address what the link ends in
	 */
	public function testAProfileLinkCarriesTheNameOnlyWhereTheRouteCanReadItBack($format, $name, $address)
	{
		list($link) = $this->profileLinkReadBack($format, $name);

		self::assertStringEndsWith('/'.$address, $link);
	}

	/**
	 * @return array
	 */
	public function displayNamesAndTheirProfileAddresses()
	{
		$names = array(
			'a plain name'                      => array('Jimako', 'user/Jimako', 'user/jimako'),
			'a name with a space'               => array('Two Words', 'user/Two%20Words', 'user/two-words'),
			'a name with letters outside ASCII' => array("Ji\xC5\x99\xC3\xAD", 'user/Ji%C5%99%C3%AD', 'user/ji%c5%99%c3%ad'),
			'a name with every other mark the route reads' => array('a.b-c_d|e', 'user/a.b-c_d%7Ce', 'user/a.b-c_d%7ce'),
			'a name holding an encoded ampersand, a slash and a percent sign' => array('test.&amp;/123%', 'user/5', 'user/5'),
			'a name holding percent signs'      => array('e107core%%%', 'user/5', 'user/5'),
			'a name holding an encoded apostrophe' => array('O&#039;Brien', 'user/5', 'user/5'),
		);

		$cases = array();

		foreach($names as $label => $name)
		{
			$cases[$label.', names kept as typed'] = array('none', $name[0], $name[1]);
			$cases[$label.', names in lower case with dashes'] = array('dashl', $name[0], $name[2]);
		}

		return $cases;
	}

	public function testALinkBuiltFromTheIdIsReadBackToThatMember()
	{
		list(, $routed, $request) = $this->profileLinkReadBack('dashl', 'test.&amp;/123%');

		self::assertTrue($routed);
		self::assertSame('user/profile/view', $request->getRoute());
		self::assertSame('5', (string) $request->getRequestParam('id'));
	}

	/**
	 * Builds the profile link of member 5 under the SEF user URLs, then routes that link on the same router.
	 *
	 * @param string $format the url_sef_translate preference
	 * @param string $name the member's display name as stored
	 * @return array the link, whether it routed, and the request it routed
	 */
	private function profileLinkReadBack($format, $name)
	{
		$restorePrefs = $this->withCorePrefs(array('url_sef_translate' => $format));

		try
		{
			list($routed, $request, , $link) = $this->routeWith(array('user' => 'core/rewrite'), array(), function (eRequest $request, eRouter $router) use ($name)
			{
				$link = $router->assemble('user/profile/view', array('user_id' => 5, 'user_name' => $name), array('amp' => '&'));
				$request->setPathInfo(rawurldecode((string) substr($link, strlen($request->getBasePath()))));

				return $link;
			});
		}
		finally
		{
			$restorePrefs();
		}

		return array($link, $routed, $request);
	}
}
