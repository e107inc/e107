<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * Every entry of tests/_data/editor/ledger.php says what it has to and belongs to a case that holds it: a fixture of the corpus, which EditorEngineLedgerCest loads, or an action EditorEngineActionsCest takes.
 */
class editorLedgerTest extends \Test\Unit
{
	public function testEveryEntryBelongsToAFixtureOrToAnAction()
	{
		$cases = array_merge(array_keys(\Test\EditorCorpus::fixtures()), self::actions());

		$this->assertSame(array_unique($cases), $cases, 'no two cases share a name');
		$this->assertSame(array(), array_values(array_diff(array_keys(\Test\EditorCorpus::ledger()), $cases)));
	}

	public function testEveryEntryHoldsTheOutputTheKindOfDifferenceAndItsReason()
	{
		foreach(\Test\EditorCorpus::ledger() as $name => $entry)
		{
			$this->assertSame(array('hugerte', 'serialisation_only', 'reason'), array_keys($entry), $name);
			$this->assertStringStartsWith('[html]', $entry['hugerte'], $name);
			$this->assertTrue(is_bool($entry['serialisation_only']), $name);
			$this->assertNotSame('', trim($entry['reason']), $name);
		}
	}

	/**
	 * @return string[] the name of every action EditorEngineActionsCest takes
	 */
	private static function actions()
	{
		require_once codecept_root_dir('tests/webdriver/EditorEngineActionsCest.php');

		$cest = new \EditorEngineActionsCest();

		return array_column($cest->_actions(), 'action');
	}
}
