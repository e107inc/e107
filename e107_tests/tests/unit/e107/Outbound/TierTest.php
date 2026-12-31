<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * How a stored privacy tier reads: the three names in any spelling of case and space, and Functional for everything else.
 */
class TierTest extends \Test\Unit
{
	/**
	 * @return array
	 */
	public function storedValues()
	{
		return array(
			'dark'                   => array('dark', 'dark', false),
			'dark, hand-typed'       => array('Dark', 'dark', false),
			'dark, shouted'          => array('DARK', 'dark', false),
			'dark, with space'       => array(" dark\n", 'dark', false),
			'functional'             => array('functional', 'functional', true),
			'functional, hand-typed' => array('Functional ', 'functional', true),
			'survey'                 => array('survey', 'survey', true),
			'survey, hand-typed'     => array('Survey', 'survey', true),
			'absent'                 => array(null, 'functional', true),
			'empty'                  => array('', 'functional', true),
			'unknown'                => array('darkish', 'functional', true),
			'a name inside a word'   => array('not dark', 'functional', true),
			'a number'               => array(0, 'functional', true),
			'a flag'                 => array(false, 'functional', true),
			'a list'                 => array(array('dark'), 'functional', true),
		);
	}

	/**
	 * @dataProvider storedValues
	 * @param mixed $stored
	 * @param string $name
	 * @param bool $permitsContact
	 */
	public function testAStoredValueReadsAsItsTierAndAnythingElseAsFunctional($stored, $name, $permitsContact)
	{
		$tier = new Tier($stored);

		self::assertSame($name, $tier->name());
		self::assertSame($permitsContact, $tier->permitsContact());
	}

	/**
	 * @return array[] what is stored, then whether the update check also sends the survey's facts
	 */
	public function tiersThatSendTheSurvey()
	{
		return array(
			'survey'             => array('survey', true),
			'survey, hand-typed' => array(" Survey\n", true),
			'functional'         => array('functional', false),
			'dark'               => array('dark', false),
			'absent'             => array(null, false),
			'a longer word'      => array('surveys', false),
			'a flag'             => array(true, false),
		);
	}

	/**
	 * @dataProvider tiersThatSendTheSurvey
	 * @param mixed $stored
	 * @param bool $sendsSurvey
	 */
	public function testOnlySurveySendsTheSurvey($stored, $sendsSurvey)
	{
		$tier = new Tier($stored);

		self::assertSame($sendsSurvey, $tier->sendsSurvey());
	}

	public function testTheNamesAndThePrefAreWhatASiteStores()
	{
		self::assertSame('dark', Tier::DARK);
		self::assertSame('functional', Tier::FUNCTIONAL);
		self::assertSame('survey', Tier::SURVEY);
		self::assertSame('privacy_tier', Tier::PREF);
	}

	public function testTheTiersOfferedAreFunctionalThenDarkThenSurveyEachUnderTheNameItIsStoredAs()
	{
		self::assertSame('functional,dark,survey', Tier::OFFERED);

		foreach(explode(',', Tier::OFFERED) as $name)
		{
			$tier = new Tier($name);

			self::assertSame($name, $tier->name());
		}
	}
}
