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
 * Core sets PHP's execution limit only through {@see \e107\System\ExecutionLimit}, which never shortens it and does nothing where the host disabled set_time_limit().
 */
class executionLimitConventionTest extends \Test\Unit
{
	/** The files that may still set the limit themselves, and how many times each may make each call: the shared class's one, and file_class.php's ten minutes at startup. */
	private static $sanctioned = array(
		'e107_handlers/System/ExecutionLimit.php' => array('set_time_limit()' => 1),
		'e107_handlers/file_class.php'            => array("ini_set('max_execution_time')" => 1),
	);

	public function testNothingElseInCoreSetsTheExecutionLimit()
	{
		$offenders = array();

		foreach(\Test\Tree::allShippedPhpFiles() as $file)
		{
			$path = (string) substr($file, strlen(e_ROOT));
			$allowed = isset(self::$sanctioned[$path]) ? self::$sanctioned[$path] : array();

			foreach(self::limitSettersIn(file_get_contents($file)) as $found)
			{
				if(!empty($allowed[$found[1]]))
				{
					$allowed[$found[1]]--;
				}
				else
				{
					$offenders[] = $path.':'.$found[0].' '.$found[1];
				}
			}
		}

		self::assertSame(array(), $offenders,
			"These calls set PHP's execution limit directly. That can cut a longer limit short, and where the host\n"
			. "disabled set_time_limit() it is a fatal error on PHP 8, which @ does not stop.\n"
			. "Call \\e107\\System\\ExecutionLimit::extend(\$seconds) to ask for time, or ::remove() to lift the limit."
		);
	}

	/**
	 * @return array[] a source, and what the scan finds in it
	 */
	public function sources()
	{
		return array(
			'a plain call'                          => array('set_time_limit(60);', array(array(2, 'set_time_limit()'))),
			'a fully qualified call'                => array('\set_time_limit(0);', array(array(2, 'set_time_limit()'))),
			'a silenced call'                       => array('@set_time_limit(600);', array(array(2, 'set_time_limit()'))),
			'a call in another case'                => array('Set_Time_Limit(0);', array(array(2, 'set_time_limit()'))),
			'the setting in capitals'               => array("INI_SET('MAX_EXECUTION_TIME', 30);", array(array(2, "ini_set('max_execution_time')"))),
			'the setting through ini_set'           => array("ini_set('max_execution_time', 30);", array(array(2, "ini_set('max_execution_time')"))),
			'the setting in double quotes'          => array('@ini_set("max_execution_time", 600);', array(array(2, "ini_set('max_execution_time')"))),
			'the setting through ini_alter'         => array("ini_alter('max_execution_time', 30);", array(array(2, "ini_alter('max_execution_time')"))),
			'another setting'                       => array("ini_set('memory_limit', '256M');", array()),
			'reading the setting'                   => array("ini_get('max_execution_time');", array()),
			'a call in a comment'                   => array("/*\nset_time_limit(0);\n*/", array()),
			'a call in a string'                    => array("\$php = 'set_time_limit(0);';", array()),
			'a method of the same name'             => array('$this->set_time_limit(0);', array()),
			'a function declared with the name'     => array('function set_time_limit($seconds) {}', array()),
			'a function of another namespace'       => array('Shim\set_time_limit(0);', array()),
			'the shared class'                      => array('\e107\System\ExecutionLimit::extend(600);', array()),
		);
	}

	/**
	 * @dataProvider sources
	 * @param string $source
	 * @param array $expected
	 */
	public function testTheScanReadsCallsAndNotStringsOrComments($source, array $expected)
	{
		self::assertSame($expected, self::limitSettersIn("<?php\n".$source));
	}

	/**
	 * @param string $source
	 * @return array[] the line and the call, for each call in $source that sets the execution limit
	 */
	private static function limitSettersIn($source)
	{
		$found = array();
		$tokens = token_get_all($source);

		foreach($tokens as $i => $token)
		{
			$function = \Test\Tokens::calledFunction($tokens, $i);

			if($function === 'set_time_limit')
			{
				$found[] = array($token[2], 'set_time_limit()');
			}
			elseif(($function === 'ini_set' || $function === 'ini_alter') && self::firstArgument($tokens, $i) === 'max_execution_time')
			{
				$found[] = array($token[2], $function."('max_execution_time')");
			}
		}

		return $found;
	}

	/**
	 * @param array $tokens
	 * @param int $i the called name
	 * @return string|null the call's first argument when it is a literal string, lower-cased
	 */
	private static function firstArgument(array $tokens, $i)
	{
		$argument = \Test\Tokens::neighbour($tokens, \Test\Tokens::neighbourIndex($tokens, $i, 1), 1);

		return is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING ? strtolower((string) substr($argument[1], 1, -1)) : null;
	}
}
