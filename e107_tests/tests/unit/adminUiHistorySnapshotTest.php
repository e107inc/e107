<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin History records what the table held, not what the edit form's model held.
 *
 * @group core
 */
class adminUiHistorySnapshotTest extends \Test\Unit
{
	const SECRET = 'ArchivedPasswordHashThatMustNotBePrinted';

	/** @var string prefixed scratch table */
	private $table;

	/** @var string prefixed archive table, shadowed by a temporary one where the insert has to fail */
	private $archive;

	protected function _before()
	{
		$this->table = MPREFIX . 'admin_ui_history_probe';
		$this->archive = MPREFIX . 'admin_history';

		$this->forgetArchiveFieldDefinition();

		require_once(e_HANDLER . 'admin_ui.php');
		require_once(__DIR__ . '/fixtures/AdminUiHistoryProbeFixture.php');
		e107::coreLan('admin', true);

		$sql = e107::getDb();
		$sql->gen('DROP TEMPORARY TABLE IF EXISTS `' . $this->table . '`');
		$sql->gen('CREATE TEMPORARY TABLE `' . $this->table
			. '` (probe_id INT NOT NULL, probe_fields VARCHAR(255) NULL, probe_menu VARCHAR(255) NULL)');
		$sql->gen('INSERT INTO `' . $this->table
			. '` (probe_id, probe_fields, probe_menu) VALUES (1, \'{"colour":"red"}\', \'left\')');
	}

	protected function _after()
	{
		$sql = e107::getDb();
		$sql->gen('DROP TEMPORARY TABLE IF EXISTS `' . $this->table . '`');
		$sql->gen('DROP TEMPORARY TABLE IF EXISTS `' . $this->archive . '`');

		$this->forgetArchiveFieldDefinition();
	}

	/**
	 * A typed write asks the connection what admin_history looks like and caches the answer to
	 * disk, so the one-column shadow below would describe the real table until somebody deleted it.
	 */
	private function forgetArchiveFieldDefinition()
	{
		@unlink(e_CACHE_DB . 'admin_history.php');
	}

	/**
	 * The error stack as the administrator reads it, drained so it does not carry into the next test.
	 */
	private function reportedErrors()
	{
		return strip_tags(implode("\n", (array) e107::getMessage()->get(E_MESSAGE_ERROR, 'default', true)));
	}

	private function probe(array $inModel, array $written)
	{
		$model = new AdminUiHistorySpyModel('admin_ui_history_probe', 'probe_id', 1, $inModel, $written);

		return new AdminUiHistoryProbeFixture('admin_ui_history_probe', 'probe_id', $model);
	}

	/**
	 * e_customfields::setAdminUIData() nulls the real column in the model so the per-key
	 * pseudo-fields can carry the values into the form, and the observer that calls it runs
	 * before the submit trigger. The snapshot must not see that null.
	 */
	public function testUpdateRecordsTheStoredValueWhereAnObserverNulledTheModel()
	{
		$probe = $this->probe(
			array('probe_id' => 1, 'probe_fields' => null, 'probe_menu' => 'left'),
			array('probe_fields' => '{"colour":"blue"}')
		);

		$probe->probeSubmit();

		$this->assertCount(1, $probe->backups, 'one history record for the one column that changed');
		$this->assertSame('update', $probe->backups[0]['action']);
		$this->assertSame(
			array('probe_fields' => '{"colour":"red"}'),
			$probe->backups[0]['data'],
			'the value the table held, not the null the observer left in the model'
		);
	}

	/**
	 * The snapshot is read before the write, so a column whose new value equals the stored one
	 * is not recorded as a change at all.
	 */
	public function testUpdateRecordsNothingWhenTheStoredValueIsUnchanged()
	{
		$probe = $this->probe(
			array('probe_id' => 1, 'probe_fields' => null, 'probe_menu' => 'left'),
			array('probe_fields' => '{"colour":"red"}')
		);

		$probe->probeSubmit();

		$this->assertSame(array(), $probe->backups);
	}

	/**
	 * A row read back from the table carries every real column, so nothing is left for
	 * backupToHistory()'s field filter to drop and the restore of a delete is whole.
	 */
	public function testSnapshotCarriesEveryStoredColumn()
	{
		$probe = $this->probe(array(), array());

		$this->assertEquals(
			array('probe_id' => 1, 'probe_fields' => '{"colour":"red"}', 'probe_menu' => 'left'),
			$probe->probeSnapshot(1)
		);
	}

	public function testSnapshotOfAMissingRowIsEmpty()
	{
		$probe = $this->probe(array(), array());

		$this->assertSame(array(), $probe->probeSnapshot(99));
	}

	/**
	 * The filter that drops a column whose field definition carries no 'data' attribute is
	 * what loses the Menu tab on a delete restore, so the snapshot must not be filtered.
	 */
	public function testTheStoredSnapshotIsNotFilteredByTheFieldDefinitions()
	{
		$probe = $this->probe(
			array('probe_id' => 1, 'probe_fields' => null, 'probe_menu' => 'left'),
			array('probe_fields' => '{"colour":"blue"}')
		);

		$probe->probeSubmit();

		$this->assertFalse($probe->backups[0]['posted']);
	}

	/** A row the list did not select is neither deleted nor archived. */
	public function testDeleteWithoutATreeNodeDeletesAndArchivesNothing()
	{
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id');

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(), $probe->treeStub->deleted);
		$this->assertSame(array(), $probe->backups);
	}

	public function testDeleteOfARowThatIsNotThereArchivesNothing()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 99));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);

		$probe->ListDeleteTrigger(array(99 => 'delete'));

		$this->assertSame(array(), $probe->backups);
	}

	/**
	 * What is archived is the stored row rather than the node's: the node carries the observer's
	 * null, and a column the field definitions do not declare survives only because the filter
	 * is off.
	 */
	public function testDeleteArchivesTheStoredRowRatherThanTheTreeNodesData()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(1), $probe->treeStub->deleted);
		$this->assertCount(1, $probe->backups);
		$this->assertFalse($probe->backups[0]['posted']);
		$this->assertEquals(
			array('probe_id' => 1, 'probe_fields' => '{"colour":"red"}', 'probe_menu' => 'left'),
			$probe->backups[0]['data']
		);
	}

	public function testBatchDeleteArchivesTheStoredRow()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->treeStub->deleteReturns = false;

		$probe->probeBatchDelete(array(1));

		$this->assertCount(1, $probe->backups);
		$this->assertSame('delete', $probe->backups[0]['action']);
		$this->assertEquals(
			array('probe_id' => 1, 'probe_fields' => '{"colour":"red"}', 'probe_menu' => 'left'),
			$probe->backups[0]['data']
		);
	}

	/**
	 * The History area deletes its own rows, and those are not archived. The exclusion has to be
	 * tested before the snapshot, or a batch delete there reads every row it is about to drop.
	 */
	public function testTheHistoryTableIsNotSnapshotForItsOwnDeletes()
	{
		$node = new AdminUiHistoryNodeStub(array('history_id' => 1));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_history', 'history_id', $node);

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(), $probe->snapshotReads, 'the row about to be dropped is not read first');
		$this->assertSame(array(), $probe->backups);
		$this->assertSame(array(1), $probe->treeStub->deleted);
	}

	/**
	 * The archive is the only copy of the row once it is gone, so a delete whose archive write
	 * failed does not happen at all and the administrator is told why.
	 */
	public function testAFailedArchiveRefusesTheSingleDelete()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->archiveFailsFor = array(1);
		e107::getMessage()->reset();

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(), $probe->treeStub->deleted, 'the row stays until it can be archived');
		$this->assertStringContainsString('Record 1 was not deleted', $this->reportedErrors(),
			'the administrator is told which record was kept');
	}

	/**
	 * The batch trigger resurrects the confirmed ids out of a posted string, so what reaches the
	 * loop, the archive and the refusal is always a string.
	 */
	public function testAFailedArchiveRefusesTheBatchDelete()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->archiveFailsFor = array(1);
		e107::getMessage()->reset();

		$probe->probeBatchDelete(array('1'));

		$this->assertSame(array(), $probe->treeStub->deleted);
		$this->assertStringContainsString('Record 1 was not deleted', $this->reportedErrors());
	}

	/**
	 * A refused row is neither deleted nor missing, so it must count towards neither total: the
	 * batch reports what it removed and names what it kept.
	 */
	public function testABatchDeletesTheRowsItCouldArchiveAndKeepsTheRest()
	{
		e107::getDb()->gen('INSERT INTO `' . $this->table
			. '` (probe_id, probe_fields, probe_menu) VALUES (2, \'{"colour":"green"}\', \'right\')');

		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->archiveFailsFor = array('2');
		e107::getMessage()->reset();

		$probe->probeBatchDelete(array('1', '2'));

		$this->assertSame(array('1'), $probe->treeStub->deleted, 'the row that archived is the row that goes');

		$errors = $this->reportedErrors();
		$this->assertStringContainsString('Record 2 was not deleted', $errors);
		$this->assertStringNotContainsString('not found', $errors, 'a refused row is not a missing one');
		$this->assertStringContainsString('1 record(s) successfully deleted',
			strip_tags(implode("\n", (array) e107::getMessage()->get(E_MESSAGE_SUCCESS, 'default', true))));
	}

	/**
	 * A delete the page refuses leaves its record in the table, so Admin History must not offer to
	 * restore it.
	 */
	public function testADeleteBeforeDeleteRefusesIsNotArchived()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->beforeDeleteAgrees = false;

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(), $probe->treeStub->deleted);
		$this->assertSame(array(), $probe->backups);
	}

	public function testABatchDeleteBeforeDeleteRefusesIsNotArchived()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->beforeDeleteAgrees = false;

		$probe->probeBatchDelete(array('1'));

		$this->assertSame(array(), $probe->treeStub->deleted);
		$this->assertSame(array(), $probe->backups);
	}

	public function testADeleteTheBeforeDeleteEventHaltsIsNotArchived()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->haltBeforeDeleteWith('halted by a listener');

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(), $probe->treeStub->deleted);
		$this->assertSame(array(), $probe->backups);
	}

	public function testADeleteThePageAndItsListenersAgreeToIsArchivedAndCarriedOut()
	{
		$node = new AdminUiHistoryNodeStub(array('probe_id' => 1, 'probe_fields' => null));
		$probe = new AdminUiHistoryDeleteProbeFixture('admin_ui_history_probe', 'probe_id', $node);
		$probe->haltBeforeDeleteWith(false);

		$probe->ListDeleteTrigger(array(1 => 'delete'));

		$this->assertSame(array(1), $probe->treeStub->deleted);
		$this->assertCount(1, $probe->backups);
		$this->assertSame('delete', $probe->backups[0]['action']);
	}

	/**
	 * The archive insert fails on a site whose in-place upgrade has not created admin_history yet,
	 * and what it was archiving is the whole stored row. The report names the record, never its
	 * contents, which on a user delete carry the password hash.
	 */
	public function testAFailedArchiveInsertReportsTheRecordAndNotItsContents()
	{
		e107::getDb()->gen('CREATE TEMPORARY TABLE `' . $this->archive . '` (history_id INT NOT NULL)');
		e107::getMessage()->reset();

		$probe = new AdminUiHistoryInsertProbeFixture('admin_ui_history_probe', 'probe_id');

		$this->assertFalse($probe->probeBackup(1, array('user_password' => self::SECRET)));

		$reported = $this->reportedErrors();

		$this->assertStringContainsString('admin_ui_history_probe', $reported,
			'the administrator is told which record could not be archived');
		$this->assertStringNotContainsString(self::SECRET, $reported,
			'the row being archived must not be printed to whoever triggered the delete');
	}
}
