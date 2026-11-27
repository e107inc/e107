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
 * Issue #6093: Database check gives an existing site the custom field columns featurebox_sql.php declares.
 */
class featurebox_sqlFieldsTest extends \Test\Unit
{
	/** @var string[] table => the column it lacked before the test */
	private $lacked = array();

	protected function _before()
	{
		require_once(e_HANDLER.'db_verify_class.php');

		foreach(self::columns() as $table => $column)
		{
			if(!e107::getDb()->field($table, $column))
			{
				$this->lacked[$table] = $column;
			}
		}
	}

	protected function _after()
	{
		foreach($this->lacked as $table => $column)
		{
			\Test\CoreTable::dropColumns($table, array($column));
		}
	}

	public function testDatabaseVerifyReportsBothColumnsAsMissingAndAddsThem()
	{
		foreach(array_diff_key(self::columns(), $this->lacked) as $table => $column)
		{
			e107::getDb()->schema()->dropColumn($table, $column);
		}

		$dbv = new db_verify();
		$dbv->compare('featurebox');
		$dbv->compileResults();

		$fix = array();

		foreach(self::columns() as $table => $column)
		{
			self::assertArrayHasKey($column, isset($dbv->fixList['featurebox'][$table]) ? $dbv->fixList['featurebox'][$table] : array(), $column.' is declared, so its absence is a missing field');
			self::assertContains('insert', $dbv->fixList['featurebox'][$table][$column]);
			$fix[$table] = array($column => array('insert'));
		}

		$dbv->runFix(array('featurebox' => $fix));

		foreach(self::columns() as $table => $column)
		{
			self::assertTrue(e107::getDb()->field($table, $column), $column.' was added');
		}
	}

	/**
	 * @return array table => the custom fields column it gains
	 */
	private static function columns()
	{
		return array('featurebox' => 'fb_fields', 'featurebox_category' => 'fb_category_fields');
	}
}
