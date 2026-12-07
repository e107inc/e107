<?php
/**
 * Fails the suite on a wait for a duration anywhere in the test tree (#6262).
 */
class noBlindWaitsTest extends \Test\Unit
{
	const SANCTIONED = 'tests/_support/Test/Poll.php';

	/** @var array functions that sleep for a duration */
	private static $functions = array('sleep', 'usleep', 'time_nanosleep', 'time_sleep_until');

	/** @var array methods that sleep for a duration, whatever the object */
	private static $methods = array('wait');

	/** @var array directories under tests/ that hold no test code */
	private static $skippedDirectories = array('_data', '_generated', '_output');

	public function testTheTestTreeWaitsOnConditionsNotDurations()
	{
		$findings = array();

		foreach (\Test\Tree::phpFiles('tests', self::$skippedDirectories) as $file)
		{
			$path = \Test\Tree::relativePath($file);

			if ($path === self::SANCTIONED)
			{
				continue;
			}

			foreach ($this->blindWaitsIn(file_get_contents($file)) as $finding)
			{
				$findings[] = $path . ':' . $finding;
			}
		}

		$this->assertSame(array(), $findings,
			"These calls wait for a duration, which is too short on a slow runner and too long everywhere else.\n"
			. "Wait on the condition instead: \\Test\\Poll::until() with a callback that reports success,\n"
			. "or WebDriver's waitForElement(), waitForText() and waitForJS() for what a browser can see.");
	}

	/**
	 * @dataProvider sources
	 * @param string $source
	 * @param array $expected
	 */
	public function testTheDetectorReadsTokensNotText($source, array $expected)
	{
		$this->assertSame($expected, $this->blindWaitsIn("<?php\n" . $source));
	}

	public function sources()
	{
		return array(
			'a plain sleep' => array('sleep(1);', array('2 sleep()')),
			'a fully qualified sleep' => array('\usleep(5);', array('2 usleep()')),
			'a sleep relative to the current namespace' => array('namespace\sleep(1);', array('2 sleep()')),
			'the nanosecond spelling' => array('time_nanosleep(0, 5);', array('2 time_nanosleep()')),
			'a sleep until a timestamp' => array('time_sleep_until(microtime(true) + 1);', array('2 time_sleep_until()')),
			'the actor asked to wait' => array('$I->wait(3);', array('2 wait()')),
			'a static wait' => array('Clock::wait(3);', array('2 wait()')),
			'a wait with spacing around the arrow' => array("\$I\n\t->wait( 3 );", array('3 wait()')),
			'a wait through the nullsafe operator' => array('$I?->wait(3);', array('2 wait()')),
			'one finding per call' => array("sleep(1);\nusleep(1);", array('2 sleep()', '3 usleep()')),
			'a sleep in a comment' => array('// sleep(1)', array()),
			'a sleep in a string' => array("\$sql = 'SELECT sleep(5)';", array()),
			'a function declared with the name' => array('function sleep($seconds) {}', array()),
			'a function in another namespace' => array('Clock\sleep(1);', array()),
			'a fully qualified function in another namespace' => array('\Clock\sleep(1);', array()),
			'a function declared by reference' => array('function &sleep($seconds) {}', array()),
			'a method whose name starts the same way' => array('$this->waitForTheDueWindow();', array()),
			'a property called wait' => array('$this->wait = 3;', array()),
			'a method called sleep, through the nullsafe operator' => array('$clock?->sleep(1);', array()),
			'a php-webdriver wait that polls a condition' => array('$driver->wait(10)->until($ready);', array()),
			'a wait whose arguments hold parentheses, then a poll' => array('$driver->wait(max(1, $t))->until($ready);', array()),
			'a poll chained on the next line' => array("\$driver->wait(10)\n\t->until(\$ready);", array()),
		);
	}

	/**
	 * @param string $source
	 * @return array one "<line> <name>()" per call that waits for a duration
	 */
	private function blindWaitsIn($source)
	{
		$found = array();
		$tokens = token_get_all($source);
		$count = count($tokens);

		for ($i = 0; $i < $count; $i++)
		{
			$name = $this->sleepingCallee($tokens, $i);

			if ($name !== null)
			{
				$found[] = $tokens[$i][2] . ' ' . $name . '()';
			}
		}

		return $found;
	}

	/**
	 * @param array $tokens
	 * @param int $i
	 * @return string|null the name $tokens[$i] calls, when the call is one that sleeps
	 */
	private function sleepingCallee(array $tokens, $i)
	{
		$function = \Test\Tokens::calledFunction($tokens, $i);

		if ($function !== null)
		{
			return in_array($function, self::$functions, true) ? $function : null;
		}

		$method = \Test\Tokens::calledMethod($tokens, $i);

		if ($method === null || !in_array($method, self::$methods, true))
		{
			return null;
		}

		return $this->isFollowedByUntil($tokens, \Test\Tokens::neighbourIndex($tokens, $i, 1)) ? null : $method;
	}

	/**
	 * @param array $tokens
	 * @param int $open index of the call's opening parenthesis
	 * @return bool whether the call's result is asked to poll, as php-webdriver's wait()->until() does
	 */
	private function isFollowedByUntil(array $tokens, $open)
	{
		$depth = 0;

		for ($j = $open; isset($tokens[$j]); $j++)
		{
			if ($tokens[$j] === '(')
			{
				$depth++;
			}
			elseif ($tokens[$j] === ')' && --$depth === 0)
			{
				$arrow = \Test\Tokens::neighbourIndex($tokens, $j, 1);
				$method = $arrow === null ? null : \Test\Tokens::neighbourIndex($tokens, $arrow, 1);

				return $method !== null && \Test\Tokens::calledMethod($tokens, $method) === 'until';
			}
		}

		return false;
	}
}
