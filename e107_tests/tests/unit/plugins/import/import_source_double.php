<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * Stands in for the source site's database: it hands out the given rows, and answers every query with the given error.
 */
class import_source_double
{
	/** @var array[] */
	private $rows;

	/** @var string */
	private $error;

	/**
	 * @param array[] $rows
	 * @param string  $error
	 */
	public function __construct(array $rows, $error = '')
	{
		$this->rows = $rows;
		$this->error = $error;
	}

	/** @return array|false */
	public function fetch()
	{
		return $this->rows ? array_shift($this->rows) : false;
	}

	/** @return false */
	public function execute()
	{
		return false;
	}

	/** @return false */
	public function gen()
	{
		return false;
	}

	/** @return string */
	public function getLastErrorText()
	{
		return $this->error;
	}
}
