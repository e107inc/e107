<?php
namespace Test;

/**
 * For the tests of the development tools under e107_tests/_tools.
 */
trait DevelopmentTools
{
	/**
	 * Loads the tool's classes a test needs, or skips the test on a PHP older than the 8.1 they are written for.
	 *
	 * @param string $directory relative to e107_tests/_tools
	 * @param string[] $classes files in it, without their .php
	 * @return void
	 */
	protected function loadDevelopmentTools($directory, array $classes)
	{
		if(PHP_VERSION_ID < 80100)
		{
			$this->markTestSkipped('e107_tests/_tools/'.$directory.' needs PHP 8.1.');
		}

		foreach($classes as $class)
		{
			require_once(e_BASE.'e107_tests/_tools/'.$directory.'/'.$class.'.php');
		}
	}
}
