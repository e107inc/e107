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
 * Checks for tests whose work should, or should not, leave a row in the admin log.
 */
trait AdminLogRows
{
	/**
	 * @param callable $act
	 * @return bool whether $act wrote an admin log row
	 */
	protected function writesAnAdminLogRow($act)
	{
		$log = \e107::getLog();
		$before = $log->getLastLog();

		$act();

		return $before !== $log->getLastLog();
	}
}
