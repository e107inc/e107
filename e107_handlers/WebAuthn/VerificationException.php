<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\WebAuthn;

use InvalidArgumentException;

/**
 * A browser's passkey answer was refused.
 */
class VerificationException extends \Exception
{
	/** @var string */
	private $reason;

	/**
	 * @internal The classes of this namespace throw it.
	 * @param string $reason a short fixed token naming the rule that refused, never request data
	 */
	public function __construct($reason)
	{
		if(!is_string($reason) || $reason === '')
		{
			throw new InvalidArgumentException('A refusal is named by a non-empty token.');
		}

		parent::__construct($reason);

		$this->reason = $reason;
	}

	/**
	 * For logs only: show the visitor one generic message whatever the reason.
	 *
	 * @return string a short fixed token naming the rule that refused, such as 'origin' or 'signature'
	 */
	public function getReason()
	{
		return $this->reason;
	}
}
