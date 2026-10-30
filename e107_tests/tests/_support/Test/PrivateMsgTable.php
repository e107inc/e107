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
		if(e107::getDb()->isTable('private_msg'))
		{
			return;
		}

		require_once(e_HANDLER . 'db_table_admin_class.php');

		$admin = new \db_table_admin();

		self::assertNotEmpty($admin->createTable(e_PLUGIN . 'pm/pm_sql.php', 'private_msg'),
			'Could not create the private_msg table pm_sql.php declares');

		$this->createdPrivateMsgTable = true;
	}

	/**
	 * @return void
	 */
	private function dropPrivateMsgTable()
	{
		if($this->createdPrivateMsgTable)
		{
			e107::getDb()->gen('DROP TABLE ' . MPREFIX . 'private_msg');
			$this->createdPrivateMsgTable = false;
		}
	}
}
