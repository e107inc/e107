<?php

/**
 * A connection on which every select() of the ban list fails, the way a
 * crashed table or a statement time limit makes a read fail, while every
 * other statement runs as it would.
 *
 * See AdminUiBatchProbeFixture for why the fixture lives in its own file.
 */
class BanlistImportFailingRead extends db
{
	public function select($table, $fields = '*', $arg = '', $noWhere = false, $debug = false, $log_type = '', $log_remark = '')
	{
		if($table === 'banlist')
		{
			return false;
		}

		return parent::select($table, $fields, $arg, $noWhere, $debug, $log_type, $log_remark);
	}
}
