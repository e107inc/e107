<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;

/**
 * The pm plugin's private_msg table, for a test class.
 */
trait PrivateMsgTable
{
	/** @var bool */
	private $createdPrivateMsgTable = false;

	/**
	 * The unit install carries no plugin tables, so the table the pm plugin declares is built from its own schema file, for {@see PrivateMsgTable::dropPrivateMsgTable()} to drop again.
	 */
	private function requirePrivateMsgTable()
	{
		$db = e107::getDb();

		if($db->isTable('private_msg'))
		{
			return;
		}

		$catalogue = new \e107\Database\Schema\Declared\SqlFileCatalogue();
		$declared = $catalogue->parse(file_get_contents(e_PLUGIN . 'pm/pm_sql.php'), 'pm');

		self::assertArrayHasKey('private_msg', $declared, 'pm_sql.php no longer declares private_msg');

		$created = $db->schema()->createTableRaw('private_msg',
			$db->createQueryBuilder()->raw($declared['private_msg']->getBody()));

		self::assertNotEmpty($created, 'Could not create the private_msg table pm_sql.php declares');

		$this->createdPrivateMsgTable = true;
	}

	/**
	 * @return void
	 */
	private function dropPrivateMsgTable()
	{
		if($this->createdPrivateMsgTable)
		{
			e107::getDb()->schema()->dropTable('private_msg');
			$this->createdPrivateMsgTable = false;
		}
	}
}
