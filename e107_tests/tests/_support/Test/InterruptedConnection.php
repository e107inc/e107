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
 * A database connection that runs a callable once, straight after the first statement whose SQL holds a given text, as another request would run between two of this one's statements.
 */
final class InterruptedConnection extends \e_db_pdo
{
	/** @var string */
	private $text;

	/** @var callable|null */
	private $interruption;

	/**
	 * @param string $text
	 * @param callable $interruption
	 */
	public function __construct($text, callable $interruption)
	{
		parent::__construct();

		$this->text = $text;
		$this->interruption = $interruption;
	}

	public function execute($sql, $params = array())
	{
		$result = parent::execute($sql, $params);

		if(null !== $this->interruption && false !== strpos($sql, $this->text))
		{
			$interruption = $this->interruption;
			$this->interruption = null;
			$interruption();
		}

		return $result;
	}
}
