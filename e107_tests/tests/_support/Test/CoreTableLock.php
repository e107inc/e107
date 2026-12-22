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
 * A lock on the core table, held by a second connection of a booted child, under which the database refuses every write the child sends to that table and still answers its reads.
 */
class CoreTableLock
{
	const CONNECTION = 'coreTableLock';

	/**
	 * @return void
	 * @throws \RuntimeException where the database does not grant the lock
	 */
	public static function take()
	{
		$config = \e107::getMySQLConfig();
		$holder = \e107::getDb(self::CONNECTION);

		$locked = $holder->connect($config['mySQLserver'], $config['mySQLuser'], $config['mySQLpassword'], true)
			&& $holder->database($config['mySQLdefaultdb'], $config['mySQLprefix'])
			&& $holder->execute('LOCK TABLES `#core` READ')
			&& \e107::getDb()->execute('SET SESSION lock_wait_timeout = 1');

		if(!$locked)
		{
			throw new \RuntimeException('The core table is not locked: '.$holder->getLastErrorText().\e107::getDb()->getLastErrorText());
		}
	}

	/**
	 * @return void
	 */
	public static function release()
	{
		\e107::getDb(self::CONNECTION)->execute('UNLOCK TABLES');
	}
}
