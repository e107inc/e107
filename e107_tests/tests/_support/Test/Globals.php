<?php

namespace Test;

/**
 * Globals set for the length of one test; keep this in PHP 5.6 syntax.
 */
trait Globals
{
	/**
	 * Sets globals for one test, a null value removing one; call what it returns in a finally block.
	 *
	 * @param array $globals name => value
	 * @return callable puts every global named back as it was found, or removes it when there was none
	 */
	protected static function withGlobals(array $globals)
	{
		$put = static function ($name, $wrapped)
		{
			if($wrapped === null)
			{
				unset($GLOBALS[$name]);
			}
			else
			{
				$GLOBALS[$name] = $wrapped[0];
			}
		};

		$found = array();

		foreach($globals as $name => $value)
		{
			$found[$name] = array_key_exists($name, $GLOBALS) ? array($GLOBALS[$name]) : null;
			$put($name, $value === null ? null : array($value));
		}

		return static function () use ($found, $put)
		{
			foreach($found as $name => $was)
			{
				$put($name, $was);
			}
		};
	}
}
