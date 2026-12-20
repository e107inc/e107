<?php

/**
 * A connection that runs a callback once, the first time a read hands back no row, which is where a rewrite of the ban files has read the whole ban list.
 *
 * {@see AdminUiBatchProbeFixture} says why the fixture lives in its own file.
 */
class BanlistRewriteOvertaken extends db
{
	/** @var callable|null run once, then cleared */
	public $onLastRow;

	public function fetch($type = null)
	{
		$row = parent::fetch($type);

		if($row === false && $this->onLastRow !== null)
		{
			$run = $this->onLastRow;
			$this->onLastRow = null;
			call_user_func($run);
		}

		return $row;
	}
}

/**
 * A connection whose every query throws, so a rewrite of the ban files stops at its read, as a request the server suspends there does.
 */
class BanlistRewriteStalled extends db
{
	public function gen($query, $debug = false, $log_type = '', $log_remark = '')
	{
		throw new RuntimeException('stalled at its read');
	}

	public function select($table, $fields = '*', $arg = '', $noWhere = false, $debug = false, $log_type = '', $log_remark = '')
	{
		throw new RuntimeException('stalled at its read');
	}
}
