<?php
/**
 * Loads the Sandbox classes from this directory, for the runner and for the tests of its parts.
 * Keep this file in PHP 5.6 syntax: the unit suite runs on 5.6.
 */

namespace Sandbox;

spl_autoload_register(function ($class)
{
	$file = __DIR__.'/'.substr($class, strlen(__NAMESPACE__) + 1).'.php';
	if (strpos($class, __NAMESPACE__.'\\') === 0 && is_file($file))
	{
		require $file;
	}
});
