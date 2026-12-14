<?php

/**
 * The report a test's cleanup relies on to fail when the database keeps the rows it planted.
 */
class plantedRowsTest extends \Test\Unit
{
	public function testItTakesAwayTheRowsItNamesAndReportsNothing()
	{
		$db = e107::getDb();
		$id = $db->createQueryBuilder()->insert('generic')->insertGetId(array('gen_type' => __CLASS__, 'gen_chardata' => ''));

		self::assertNotEmpty($id, 'could not plant the row this test deletes');
		self::assertSame('', \Test\PlantedRows::delete($db, 'generic', 'gen_id', array($id)));
		self::assertSame(0, $db->createQueryBuilder()->select('gen_id')->from('generic')->where('gen_id', $id)->count());
	}

	public function testADeleteThatMatchedNothingIsNotARefusal()
	{
		$db = e107::getDb();

		self::assertNotSame('', \Test\PlantedRows::delete($db, 'e107tests_planted_rows_missing', 'id', array(1)), 'could not leave a refusal behind for this test to ignore');
		self::assertSame('', \Test\PlantedRows::refusal($db, 0));
	}

	public function testItReportsWhyTheDatabaseRefusedTheDelete()
	{
		self::assertStringContainsString('e107tests_planted_rows_missing', \Test\PlantedRows::delete(e107::getDb(), 'e107tests_planted_rows_missing', 'id', array(1)));
	}
}
