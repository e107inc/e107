<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The engines a browser test of the editor runs its cases under.
 */
trait EditorEngineCases
{
	/**
	 * @return array[] every engine, each a folder name under the plugin's engines/, as a case
	 */
	protected function engines()
	{
		return array(array('engine' => 'tinymce4'), array('engine' => 'hugerte'));
	}

	/**
	 * Has the site run the engine the running case names until {@see \Helper\ForumFixture::restoreSitePrefs()}; call it from a Cest's _before(), before a page loads.
	 *
	 * @param \WebDriverTester|\AcceptanceTester $I
	 * @param \Codeception\Scenario $scenario
	 * @return void
	 */
	protected function haveTheCasesEngine($I, \Codeception\Scenario $scenario)
	{
		$case = $scenario->current('example');
		$I->assertTrue(isset($case['engine']), 'every case of this Cest names its engine');
		$this->haveEngine($I, $case['engine']);
	}

	/**
	 * Has the site run $engine from the next page on, until {@see \Helper\ForumFixture::restoreSitePrefs()}.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine a folder name under the plugin's engines/
	 * @return void
	 */
	protected function haveEngine(\WebDriverTester $I, $engine)
	{
		$I->havePluginPrefUntilAfter('tinymce4', 'engine', $engine);
	}
}
