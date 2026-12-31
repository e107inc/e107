<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {@see e107::getFrontpage()} runs on every page load, so it answers whatever the frontpage pref holds, for every kind of viewer.
 */
class e107GetFrontpageGuardedReadsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * @return array the constants the child defines before booting, then its answer to each pref in {@see e107GetFrontpageGuardedReadsTest::prefs()}
	 */
	public function viewers()
	{
		return array(
			'member' => array(
				array('USER' => true, 'ADMIN' => false, 'GUEST' => false, 'USERCLASS_LIST' => '253,251,0', 'e_CLASS_REGEXP' => '(^|,)(253|251|0)(,|$)'),
				array('url:/news', 'url:/news', 'url:/news', 'url:/news', 'page.php?everyone'),
			),
			'guest'  => array(
				array('USER' => false, 'ADMIN' => false, 'GUEST' => true, 'USERCLASS_LIST' => '252,251,0', 'e_CLASS_REGEXP' => '(^|,)(252|251|0)(,|$)'),
				array('url:/news', 'url:/news', 'url:/news', 'page.php?everyone', 'page.php?everyone'),
			),
			'admin'  => array(
				array(),
				array('url:/news', 'url:/news', 'page.php?admins', 'url:/news', 'page.php?everyone'),
			),
		);
	}

	/**
	 * @return string[] PHP expressions for the pre-v2 string, no pref, a list without the viewer's rule, a list whose first rule for members is empty, and a public rule
	 */
	private static function prefs()
	{
		return array(
			"'news.php'",
			'null',
			"array(e_UC_ADMIN => 'page.php?admins')",
			"array(e_UC_MEMBER => '', e_UC_PUBLIC => 'page.php?everyone')",
			"array(e_UC_PUBLIC => 'page.php?everyone')",
		);
	}

	/**
	 * @dataProvider viewers
	 * @param array $constants
	 * @param string[] $expected
	 */
	public function testEveryViewerGetsAnAnswerWhateverThePrefHolds(array $constants, array $expected)
	{
		$steps = array();
		foreach(self::prefs() as $pref)
		{
			$steps[] = "e107::getConfig()->setPref('frontpage', ".$pref."); \$answer = e107::getFrontpage();";
		}

		self::assertSame($expected, $this->answersFromQuietBootedCli($steps, $constants));
	}
}
