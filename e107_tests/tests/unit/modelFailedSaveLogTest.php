<?php

/** A save the database refuses is logged by its table, record and error, not by the values it carried. */
class modelFailedSaveLogTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const TABLE = 'failed_save_log_missing';

	const VALUE = 'FailedSaveLogValue';

	public function testARefusedUpdateLogsNoValue()
	{
		$since = $this->lastLogId();

		$this->assertFalse($this->model(7)->save(true, true));
		$this->assertLoggedWithoutTheValue($since, '7');
	}

	public function testARefusedInsertLogsNoValue()
	{
		$since = $this->lastLogId();

		$this->assertFalse($this->model(null)->insert(true));
		$this->assertLoggedWithoutTheValue($since, '0');
	}

	public function testARefusedReplaceLogsNoValue()
	{
		$model = $this->model(9)->mergePostedData(false, true, true);
		$replace = new ReflectionMethod('e_admin_model', 'dbReplace');
		$replace->setAccessible(true);
		$since = $this->lastLogId();

		$this->assertFalse($replace->invoke($model, true));
		$this->assertLoggedWithoutTheValue($since, '9');
	}

	public function testARefusedBatchUpdateLogsNoValue()
	{
		$tree = new e_admin_tree_model();
		$tree->setModelTable(self::TABLE)->setFieldIdName('row_id');
		$since = $this->lastLogId();

		$this->assertFalse($tree->batchUpdate('row_value', self::VALUE, array(7, 8)));
		$this->assertLoggedWithoutTheValue($since, '7,8');
	}

	public function testARefusedUpdateLogsItsAddressWithoutTheToken()
	{
		$php = "\$model = new e_admin_model(); \$model->setModelTable('".self::TABLE."')->setFieldIdName('row_id')->setDataFields(array('row_value' => 'str'))";
		$php .= "->setData(array('row_id' => 7, 'row_value' => 'a'))->setPostedData(array('row_value' => 'b')); \$model->save(true, true); ";
		$php .= "\$entry = e107::getLog()->getLastLog(); fwrite(STDERR, '@@'.\$entry['dblog_remarks'].'@@'); ";
		putenv('REQUEST_URI=/e107_admin/plugin.php?mode=installed&e-token=TokenOfTheAddress');

		try
		{
			list($output) = $this->runInBootedCli($php, self::buffered());
		}
		finally
		{
			putenv('REQUEST_URI');
		}

		$this->assertSame(1, preg_match('/@@(.*)@@/s', implode("\n", $output), $remarks), implode("\n", $output));
		$this->assertStringContainsString('/e107_admin/plugin.php?mode=installed', $remarks[1]);
		$this->assertStringNotContainsString('TokenOfTheAddress', $remarks[1]);
	}

	/**
	 * @param int|null $id
	 * @return e_admin_model holding a record of a table the database does not have, with a new value posted for it
	 */
	private function model($id)
	{
		$model = new e_admin_model();
		$model->setModelTable(self::TABLE)
			->setFieldIdName('row_id')
			->setDataFields(array('row_value' => 'str'))
			->setData(array('row_id' => $id, 'row_value' => 'FailedSaveLogStored'))
			->setPostedData(array('row_value' => self::VALUE));

		return $model;
	}

	/**
	 * @return int the newest admin log entry's id
	 */
	private function lastLogId()
	{
		$entry = e107::getLog()->getLastLog();

		return is_array($entry) ? (int) $entry['dblog_id'] : 0;
	}

	/**
	 * @param int $since the newest entry's id before the save
	 * @param string $id the record the entry names
	 */
	private function assertLoggedWithoutTheValue($since, $id)
	{
		$entry = e107::getLog()->getLastLog();

		$this->assertGreaterThan($since, (int) $entry['dblog_id'], 'The refused save logged nothing.');
		$this->assertSame('ADMINUI_04', $entry['dblog_eventcode']);
		$this->assertStringNotContainsString(self::VALUE, $entry['dblog_remarks']);
		$this->assertStringContainsString('[TABLE] =&gt; '.self::TABLE.'[!br!]', $entry['dblog_remarks']);
		$this->assertStringContainsString('[id] =&gt; '.$id.'[!br!]', $entry['dblog_remarks']);
		$this->assertStringContainsString('[error_no] =&gt; 1146[!br!]', $entry['dblog_remarks']);
	}
}
