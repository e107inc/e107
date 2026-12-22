<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The order column after an administrator drags a row of an admin list to a new place.
 */
class adminUiSortTest extends \Codeception\Test\Unit
{
	/** @var string prefixed scratch table */
	private $table;

	/** @var array */
	private $request;

	protected function _before()
	{
		$this->table = MPREFIX . 'admin_ui_sort_probe';
		$this->request = array($_GET, $_POST);

		require_once(e_HANDLER . 'admin_ui.php');
		require_once(__DIR__ . '/fixtures/AdminUiSortProbeFixture.php');

		$sql = e107::getDb();
		$sql->gen('DROP TEMPORARY TABLE IF EXISTS `' . $this->table . '`');
		$sql->gen('CREATE TEMPORARY TABLE `' . $this->table . '` (probe_id INT NOT NULL, probe_order INT NOT NULL)');
		$sql->gen('INSERT INTO `' . $this->table . '` (probe_id, probe_order) VALUES (1, 1), (2, 2), (3, 3)');
	}

	protected function _after()
	{
		list($_GET, $_POST) = $this->request;

		e107::getDb()->gen('DROP TEMPORARY TABLE IF EXISTS `' . $this->table . '`');
	}

	/**
	 * @return array what the list's address holds as from
	 */
	public function offsetsOfTheFirstPage()
	{
		return array(
			'the first row'       => array('0'),
			'below the first row' => array('-10'),
		);
	}

	/**
	 * @dataProvider offsetsOfTheFirstPage
	 * @param string $from
	 */
	public function testTheFirstPagesRowsAreNumberedFromOne($from)
	{
		$_GET['from'] = $from;
		$_POST['all'] = array('row-3', 'row-1', 'row-2');

		ob_start();

		try
		{
			(new AdminUiSortProbeFixture())->SortAjaxPage();
		}
		finally
		{
			ob_end_clean();
		}

		$rows = e107::getDb()->retrieve('SELECT probe_id, probe_order FROM `' . $this->table . '` ORDER BY probe_order', true);

		$this->assertSame(array(3 => 1, 1 => 2, 2 => 3), array_map('intval', array_column($rows, 'probe_order', 'probe_id')));
	}
}
