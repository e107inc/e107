<?php

namespace Test;

/**
 * A subprocess with class2.php booted in CLI mode, for tests that need a process of their own.
 *
 * Several tests in this suite build this by hand. They can drop their copy and
 * name this trait instead; the signature carries what each of them needs.
 *
 * Keep this in PHP 5.6 syntax: it is part of the shipping-adjacent test tree
 * that the downgrade pipeline walks.
 */
trait BootedCli
{
	/**
	 * @return string a child's php arguments that hold its output back, so the notices its boot prints send no headers and its session settings stay changeable
	 */
	protected static function buffered()
	{
		return '-d output_buffering=On';
	}

	/**
	 * @return array the constants of a visitor who is not signed in, for $constants of {@see BootedCli::runInBootedCliDefining()}, defined before the child's boot could define the CLI's administrator
	 */
	protected static function visitor()
	{
		return array('USER' => false, 'USERID' => 0, 'ADMIN' => false, 'ADMINPERMS' => '', 'GUEST' => true, 'USERCLASS_LIST' => '252,251,0');
	}

	/**
	 * Runs $php in a subprocess that has booted class2.php in CLI mode; the child serves {@see Addresses::SERVER} and visits as {@see Addresses::nextVisitor()}, keeping an address its caller put in the environment.
	 *
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. '-d memory_limit=64M'
	 * @param array $e107 what $_E107 holds when class2.php boots
	 * @param int $timeout seconds
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInBootedCli($php, $ini = '', $e107 = array('cli' => true), $timeout = 60)
	{
		return $this->runInCli($this->cliBoot($e107).$php, $ini, $timeout);
	}

	/**
	 * Runs $php in a booted child and returns what it wrote between @@ marks, failing unless there are $count of them.
	 *
	 * @param string $php statements that write each value they report as '@@'.$value.'@@'
	 * @param int $count
	 * @return string[]
	 */
	protected function marksFromBootedCli($php, $count)
	{
		list($output) = $this->runInBootedCli($php, self::buffered());
		$printed = implode("\n", $output);
		$this->assertSame($count, preg_match_all('/@@([^@]*)@@/', $printed, $matches), $printed);

		return $matches[1];
	}

	/**
	 * Runs $php in a booted CLI child that defined $constants before class2.php could, so the boot keeps the values given here.
	 *
	 * @param array $constants name => value
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. {@see BootedCli::buffered()}
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInBootedCliDefining(array $constants, $php, $ini = '')
	{
		$defines = '';
		foreach($constants as $name => $value)
		{
			$defines .= 'define('.var_export($name, true).', '.var_export($value, true).'); ';
		}

		return $this->runInCli($defines.$this->cliBoot(array('cli' => true)).$php, $ini);
	}

	/**
	 * Loads an entry script in a booted CLI child once $seed has run, and returns everything it wrote; the page arrives on shutdown, because footer.php leaves its output buffer open.
	 *
	 * @param string $script path under the app root, e.g. 'e107_admin/db.php'
	 * @param string $seed PHP setting up preferences and request data before the script is loaded
	 * @param string $ini extra php command-line arguments, e.g. {@see BootedCli::buffered()}
	 * @param array $constants name => value, defined before class2.php could, as {@see BootedCli::runInBootedCliDefining()} does
	 * @return string
	 */
	protected function renderInBootedCli($script, $seed, $ini = '', array $constants = array())
	{
		return $this->outputOfBootedCli($seed."require_once('".addslashes(APP_PATH.'/'.$script)."'); ", $ini, $constants);
	}

	/**
	 * Runs $php in a booted CLI child and returns everything it wrote, failing unless the child booted and exited with status 0; output still buffered is written on shutdown.
	 *
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. {@see BootedCli::buffered()}
	 * @param array $constants name => value, defined before class2.php could, as {@see BootedCli::runInBootedCliDefining()} does
	 * @return string
	 */
	protected function outputOfBootedCli($php, $ini = '', array $constants = array())
	{
		$booted = 'E107-BOOTED';

		$php = "fwrite(STDERR, '".$booted."'); register_shutdown_function(function() { while(ob_get_level() > 0) { @ob_end_flush(); } }); ".$php;

		list($output, $status) = $this->runInBootedCliDefining($constants, $php, $ini);
		$page = implode("\n", $output);

		$this->assertStringContainsString($booted, $page,
			"The subprocess did not get as far as booting e107, so nothing below can be trusted.\n".$page);
		$this->assertSame(0, $status, "The subprocess died:\n".$page);

		return $page;
	}

	/**
	 * Runs each step in one booted CLI child that reports everything, failing if anything besides the answers is printed from the first step on.
	 *
	 * @param string[] $steps PHP statements, each leaving its answer in $answer
	 * @param array $constants name => value, defined before class2.php could, as {@see BootedCli::runInBootedCliDefining()} does
	 * @return array what each step left in $answer, as JSON carries it
	 */
	protected function answersFromQuietBootedCli(array $steps, array $constants = array())
	{
		$mark = '@@e107help-answer@@';
		$php = "echo '".$mark."'; ";

		foreach($steps as $step)
		{
			$php .= "error_reporting(E_ALL); \$answer = null; ".$step." echo json_encode(\$answer).'".$mark."'; ";
		}

		$printed = $this->outputOfBootedCli($php, '', $constants);
		$segments = explode($mark, $printed);

		$this->assertCount(count($steps) + 2, $segments, "The steps did not all run:\n".$printed);
		$this->assertSame('', trim(array_pop($segments)), "Something was printed after the last step:\n".$printed);

		$answers = array();
		foreach(array_slice($segments, 1) as $step => $segment)
		{
			$this->assertNotSame('', $segment, 'Step '.($step + 1).' left an answer JSON cannot carry.');
			$answers[] = json_decode($segment, true);
			$this->assertSame(JSON_ERROR_NONE, json_last_error(), 'Step '.($step + 1)." printed more than its answer:\n".$segment);
		}

		return $answers;
	}

	/**
	 * The constants and seed that make a booted child's current user an administrator holding $perms instead of the main admin; pass both, or getperms() and the user model disagree.
	 *
	 * @param string $perms user_perms, e.g. '4.3.'
	 * @return array the constants for {@see BootedCli::runInBootedCliDefining()} or {@see BootedCli::renderInBootedCli()}, then the PHP that goes in the seed
	 */
	protected function bootedAdminHolding($perms)
	{
		return array(
			array('ADMINPERMS' => $perms),
			"e107::getUser()->setData(array('user_perms' => ".var_export($perms, true).") + e107::user(USERID)); ",
		);
	}

	/**
	 * Opens an admin page in a booted child as an administrator holding $perms, with the query string in $_GET, and fails if the page died.
	 *
	 * @param string $script path under the app root, e.g. 'e107_admin/db.php'
	 * @param string $query the query string
	 * @param string $perms user_perms, e.g. '4.3.'
	 * @param string $seed PHP setting up request data before the script is loaded
	 * @param array $constants name => value, defined before the child boots; 'e_ADMIN_AREA' => false opens a page outside the admin area
	 * @return string the page
	 */
	protected function openAdminPage($script, $query, $perms = '0', $seed = '', array $constants = array())
	{
		list($holding, $administrator) = $this->bootedAdminHolding($perms);
		parse_str($query, $get);

		putenv('QUERY_STRING='.$query);

		try
		{
			return $this->renderInBootedCli($script, '$_GET = '.var_export($get, true).'; '.$administrator.$seed, self::buffered(), $holding + $constants + array('e_ADMIN_AREA' => true));
		}
		finally
		{
			putenv('QUERY_STRING');
		}
	}

	/**
	 * @param string $page a page a booted child printed
	 * @return string[][] each message box on the page in order, as its type (error, info, success...) then the markup of its messages
	 */
	protected static function messageBoxes($page)
	{
		preg_match_all("#<div class='s-message alert alert-block alert-dismissible fade in show (\\w+) .*?<div class='s-message-body'>(.*?)</div>\\s*</div>#s", $page, $boxes, PREG_SET_ORDER);

		return array_map(function ($box)
		{
			return array($box[1], $box[2]);
		}, $boxes);
	}

	/**
	 * @param string $page a page a booted child printed
	 * @param string $text what a message says
	 * @return string[] the type of each message box on the page that says it
	 */
	protected static function messageTypes($page, $text)
	{
		$types = array();

		foreach(self::messageBoxes($page) as $box)
		{
			if(strpos($box[1], $text) !== false)
			{
				$types[] = $box[0];
			}
		}

		return $types;
	}

	/**
	 * Runs $php in a booted CLI child holding one query string and one installed plugin, which is what a plugin's own front-end files need before they will run.
	 *
	 * e_QUERY is defined ahead of the boot, and this is why the child cannot be
	 * had from {@see BootedCli::runInBootedCli()}: e107::set_request() defines it
	 * from the query string of the process, which a CLI process does not have,
	 * and the first definition is the one the page then reads. The installed
	 * preference is set in the child alone, so a plugin whose tables the test does
	 * not need stays absent from the site.
	 *
	 * @param string $plugin plugin folder name, e.g. 'download'
	 * @param string $version the version plug_installed carries for it
	 * @param array $get the query string the child is opened with, as e_QUERY and as $_GET
	 * @param string $php statements to run once the plugin is installed
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function bootPluginInCli($plugin, $version, array $get, $php)
	{
		$seed = "error_reporting(E_ALL); \$_GET = ".var_export($get, true)."; ";
		$seed .= "e107::getConfig()->setPref('plug_installed/".$plugin."', '".$version."'); ";

		return $this->runInBootedCliDefining(array('e_QUERY' => http_build_query($get)), $seed.$php);
	}

	/**
	 * The statements that boot e107 in a child of this run, so every child boots the one way whatever it was started for.
	 *
	 * @param array $e107 what $_E107 holds when class2.php boots
	 * @return string
	 */
	private function cliBoot($e107)
	{
		$boot = "error_reporting(E_ALL); ini_set('display_errors', 1); ";
		$boot .= "\$_SERVER['SERVER_ADDR'] = '".Addresses::SERVER."'; ";
		$boot .= "if(empty(\$_SERVER['REMOTE_ADDR'])) { \$_SERVER['REMOTE_ADDR'] = '".Addresses::nextVisitor()."'; } ";
		$boot .= "\$_E107 = ".var_export($e107, true)."; ";
		$boot .= "require_once('".addslashes(APP_PATH.'/class2.php')."'); ";

		return $boot;
	}

	/**
	 * Runs $php in a subprocess booting nothing, for a test that has to define something before class2.php reads it.
	 *
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. '-d memory_limit=64M'
	 * @param int $timeout seconds
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInCli($php, $ini = '', $timeout = 60)
	{
		$output = array();
		$status = 0;
		exec(sprintf('timeout %d php %s -r %s 2>&1', $timeout, $ini, escapeshellarg($php)), $output, $status);

		if($status === 124)
		{
			$head = array_slice($output, 0, 20);

			self::fail(sprintf("the subprocess wedged, so nothing was measured. The first %d of its %d line(s):\n%s",
				count($head), count($output), implode("\n", $head)));
		}

		return array($output, $status);
	}

	/**
	 * Decodes the JSON a child printed after $marker on the one line of its output that starts with it, failing the test unless exactly one line does.
	 *
	 * @param array $output a child's output lines, as {@see BootedCli::runInCli()} returns them
	 * @param string $marker
	 * @param string $child the child as the failure message names it, e.g. "the child for /news.php"
	 * @return mixed objects decoded as arrays
	 */
	protected static function reportedAfter(array $output, $marker, $child)
	{
		$lines = preg_grep('/^'.preg_quote($marker, '/').'/', $output);
		self::assertCount(1, $lines, "$child printed no single line starting $marker:\n".implode("\n", $output));

		return json_decode((string) substr(reset($lines), strlen($marker)), true);
	}

	/**
	 * Seed PHP that prints the last error on one database handle as the child exits, for {@see BootedCli::assertLeftNoQueryError()} to read.
	 *
	 * @param string $instance the {@see e107::getDb()} instance, '' for the default handle
	 * @return string
	 */
	protected static function queryErrorProbe($instance = '')
	{
		return "register_shutdown_function(function() { echo \"\\n@@QUERY-ERROR=\", e107::getDb(".var_export($instance, true).")->getLastErrorText(), \"@@\\n\"; }); ";
	}

	/**
	 * Asserts that the last statement on the handle {@see BootedCli::queryErrorProbe()} watched did not fail.
	 *
	 * @param string $printed what the child wrote
	 * @param string $message
	 * @return void
	 */
	protected static function assertLeftNoQueryError($printed, $message)
	{
		self::assertStringContainsString('@@QUERY-ERROR=@@', $printed, $message);
	}

	/**
	 * Asserts that a child's output reports no read of a missing array key, in the wording of any PHP the suite runs on.
	 *
	 * @param string $keys the keys, as a regular expression alternation
	 * @param string $printed what the child wrote
	 * @param string $message
	 * @return void
	 */
	protected static function assertReadNoMissingKey($keys, $printed, $message)
	{
		self::assertSame(0, preg_match(self::missingKeyNotice($keys), $printed), $message);
	}

	/**
	 * The notice for a read of a missing key: PHP 8 prints `Undefined array key "name"` or `Undefined array key 0`, PHP 7 and 5.6 `Undefined index: name` or `Undefined offset: 0`.
	 *
	 * @param string $keys the keys, as a regular expression alternation
	 * @return string
	 */
	protected static function missingKeyNotice($keys)
	{
		return '/Undefined (?:array key (?:"(?:'.$keys.')"|(?:'.$keys.')(?!\w))|(?:index|offset): (?:'.$keys.')(?!\w))/i';
	}

	/**
	 * Asserts that a child's output reports no read of an undefined variable, in the wording of any PHP the suite runs on.
	 *
	 * @param string $names the variable names, as a regular expression alternation
	 * @param string $printed what the child wrote
	 * @param string $message
	 * @return void
	 */
	protected static function assertReadNoUndefinedVariable($names, $printed, $message)
	{
		self::assertSame(0, preg_match(self::undefinedVariableNotice($names), $printed), $message);
	}

	/**
	 * The notice for a read of an undefined variable: PHP 8 prints `Undefined variable $name`, PHP 7 and 5.6 `Undefined variable: name`.
	 *
	 * @param string $names the variable names, as a regular expression alternation
	 * @return string
	 */
	protected static function undefinedVariableNotice($names)
	{
		return '/Undefined variable:? \$?(?:'.$names.')(?!\w)/i';
	}

	/**
	 * Asserts that a child's output reports no read of an undefined constant, in the wording of any PHP the suite runs on.
	 *
	 * @param string $names the constant names, as a regular expression alternation
	 * @param string $printed what the child wrote
	 * @param string $message
	 * @return void
	 */
	protected static function assertReadNoUndefinedConstant($names, $printed, $message)
	{
		self::assertSame(0, preg_match(self::undefinedConstantNotice($names), $printed), $message);
	}

	/**
	 * The notice for a read of an undefined constant: PHP 8 prints `Undefined constant "NAME"`, PHP 7 and 5.6 `Use of undefined constant NAME - assumed 'NAME'`, and PHP 7 `Undefined constant 'NAME'` where a constant expression reads it.
	 *
	 * @param string $names the constant names, as a regular expression alternation
	 * @return string
	 */
	protected static function undefinedConstantNotice($names)
	{
		return '/undefined constant ["\']?(?:'.$names.')(?!\w)/i';
	}
}
