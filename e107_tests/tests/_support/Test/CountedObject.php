<?php

namespace Test;

/**
 * Counts how often PHP builds one from its packed form.
 */
class CountedObject
{
	/** @var int */
	public static $built = 0;

	public function __wakeup()
	{
		self::$built++;
	}
}
