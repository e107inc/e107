<?php

/**
 * The report a test's cleanup relies on to fail when the database keeps the rows it planted.
 */
class plantedRowsTest extends \Codeception\Test\Unit
{
	public function testItTakesAwayTheRowsItNamesAndReportsNothing()
	{
		$db = e107::getDb();
		$id = $db->insert('generic', array('gen_type' => __CLASS__, 'gen_chardata' => ''));

		self::assertNotEmpty($id, 'could not plant the row this test deletes');
		self::assertSame('', \Test\PlantedRows::delete($db, 'generic', 'gen_id', array($id)));
		self::assertSame(0, (int) $db->select('generic', 'gen_id', 'gen_id = '.(int) $id));
	}

	public function testItReportsWhyTheDatabaseRefusedTheDelete()
	{
		self::assertStringContainsString('e107tests_planted_rows_missing', \Test\PlantedRows::delete(e107::getDb(), 'e107tests_planted_rows_missing', 'id', array(1)));
	}
}
