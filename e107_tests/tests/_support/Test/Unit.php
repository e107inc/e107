<?php

namespace Test;

/**
 * The base class every unit test in this suite extends.
 *
 * It exists so that cross-cell compatibility is inherited rather than opted
 * into. The matrix runs the same suite against two PHPUnit generations --
 * Codeception 5.x with PHPUnit 10+ on PHP 8.1 and later, Codeception 4.x with
 * PHPUnit 5.7 / 6.x on the PHP 5.6 and 7.0 cells -- and the assertion names
 * those generations agree on do not cover the whole suite. \Helper\PhpUnitCompat
 * bridges the gap, but a trait has to be named in every class that wants it,
 * and a test author has no way to notice the omission until a legacy cell
 * fails on a machine they are not looking at.
 *
 * Extending this class instead means a new test written the same way as its
 * neighbours is correct by default. unitTestConventionsTest fails the suite
 * if a test extends \Codeception\Test\Unit directly, so the omission is
 * reported on the first run rather than on the first legacy cell.
 *
 * Keep this class in PHP 5.6 syntax: it is part of the shipping-adjacent test
 * tree that the downgrade pipeline walks, and anything modern here would just
 * be rewritten by the next rector-downgrade run.
 */
class Unit extends \Codeception\Test\Unit
{
	use \Helper\PhpUnitCompat;
	use \Test\ExecutionTime;
	use \Test\Images;
	use \Test\ProcessorTime;

	/** TEST-NET-2 (RFC 5737): the range the suite's subprocesses present themselves from. */
	const VISITOR_ADDRESS_PREFIX = '198.51.100.';

	/** The hosts {@see Unit::VISITOR_ADDRESS_PREFIX} holds, so the cycle cannot walk out of the range it names. */
	const VISITOR_ADDRESS_HOSTS = 254;

	/** The address the site answers on: e107_handlers/mail.php reads SERVER_ADDR unguarded inside a block it gates on REMOTE_ADDR, so a child carrying one key needs the other. */
	const SERVER_ADDRESS = '127.0.0.1';

	/** A child's php arguments that hold its output back, so the notices its boot prints send no headers and its session settings stay changeable. */
	const BUFFERED = '-d output_buffering=On';

	/** MySQL's ER_BINLOG_CREATE_ROUTINE_NEED_SUPER: while binary logging is on, it refuses CREATE TRIGGER to an account without SUPER. */
	const ER_BINLOG_CREATE_ROUTINE_NEED_SUPER = 1419;

	/** The constants of a visitor who is not signed in, for $constants of {@see Unit::runInBootedCliDefining()}, defined before the child's boot could define the CLI's administrator. */
	const VISITOR = array('USER' => false, 'USERID' => 0, 'ADMIN' => false, 'ADMINPERMS' => '', 'GUEST' => true, 'USERCLASS_LIST' => '252,251,0');

	/** The names a Turkish locale goes by, for {@see Unit::withLocale()}. */
	const TURKISH_LOCALE = array('tr_TR.UTF-8', 'tr_TR.utf8');

	/** @var int addresses handed out so far, across every test in the run */
	private static $visitorsSeated = 0;

	/**
	 * Hands out the next child's own address, so e107's per-address flood control reads the run as many visitors rather than one.
	 *
	 * @return string
	 */
	protected static function nextVisitorAddress()
	{
		return self::VISITOR_ADDRESS_PREFIX.((self::$visitorsSeated++ % self::VISITOR_ADDRESS_HOSTS) + 1);
	}

	/**
	 * Settings of the one {@see \e107::getParser()} a unit process shares, which every test after this one inherits.
	 *
	 * @var string[]
	 */
	private static $parserSettings = array('staticUrl', 'modRewriteMedia', 'fontawesome', 'bootstrap', 'multibyte',
		'thumbWidth', 'thumbHeight', 'thumbCrop');

	/**
	 * Copies a fixture tree, e.g. a theme out of tests/_data into e_THEME, journaled so the run takes it back out.
	 *
	 * @param string $src
	 * @param string $dst absolute, inside APP_PATH
	 * @return bool false when there is nothing to copy or the destination is already there
	 */
	protected function copydir($src, $dst)
	{
		if(!is_dir($src) || is_dir($dst))
		{
			return false;
		}

		\Helper\AppFileRegistry::didWrite($this->appRelativePath($dst));
		self::copyTree($src, $dst);

		return true;
	}

	private static function copyTree($src, $dst)
	{
		mkdir($dst);

		foreach(scandir($src) as $file)
		{
			if($file === '.' || $file === '..')
			{
				continue;
			}

			if(is_dir($src.DIRECTORY_SEPARATOR.$file))
			{
				self::copyTree($src.DIRECTORY_SEPARATOR.$file, $dst.DIRECTORY_SEPARATOR.$file);
				continue;
			}

			copy($src.DIRECTORY_SEPARATOR.$file, $dst.DIRECTORY_SEPARATOR.$file);
		}
	}

	/**
	 * @param string $file a language file that returns its phrases, relative to the English directory
	 * @return array the phrases, by key
	 */
	protected static function englishPhrases($file)
	{
		return include(e_LANGUAGEDIR.'English/'.$file);
	}

	/**
	 * @param string $page
	 * @return \DOMXPath over the page as a browser builds it
	 */
	protected static function pageXPath($page)
	{
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="utf-8"?>'.$page);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		return new \DOMXPath($document);
	}

	/**
	 * What the form holding a control named $field posts when nobody touches it, parsed as PHP parses a request body.
	 *
	 * @param string $page
	 * @param string $field
	 * @return array|null null when no form on the page holds the control
	 */
	protected function untouchedSubmission($page, $field)
	{
		$path = self::pageXPath($page);
		$form = $path->query("//form[.//*[@name=".var_export((string) $field, true)."]]")->item(0);

		if($form === null)
		{
			return null;
		}

		$body = array();

		foreach($path->query('.//input[@name and not(@disabled)] | .//select[@name and not(@disabled)] | .//textarea[@name and not(@disabled)]', $form) as $control)
		{
			foreach(self::submittedValues($path, $control) as $value)
			{
				$body[] = rawurlencode($control->getAttribute('name')).'='.rawurlencode($value);
			}
		}

		parse_str(implode('&', $body), $posted);

		return $posted;
	}

	/**
	 * @param \DOMXPath $path
	 * @param \DOMElement $control an enabled input, select or text area
	 * @return string[] the values it submits
	 */
	private static function submittedValues(\DOMXPath $path, \DOMElement $control)
	{
		if($control->nodeName === 'textarea')
		{
			return array($control->textContent);
		}

		if($control->nodeName === 'select')
		{
			$selected = $path->query('.//option[@selected]', $control);
			$option = $selected->length ? $selected->item($selected->length - 1) : $path->query('.//option', $control)->item(0);

			return $option ? array($option->getAttribute('value')) : array();
		}

		$type = strtolower($control->getAttribute('type'));

		if(in_array($type, array('submit', 'button', 'image', 'reset', 'file'), true))
		{
			return array();
		}

		if(in_array($type, array('checkbox', 'radio'), true))
		{
			return $control->hasAttribute('checked') ? array($control->getAttribute('value')) : array();
		}

		return array($control->getAttribute('value'));
	}

	/**
	 * Writes $contents into the app through the deployer, journaled so the run takes it back out.
	 *
	 * @param string $path relative to the app root, or the absolute or ./ form e107's path constants give
	 * @param string $contents
	 * @return void
	 */
	protected function writeAppFile($path, $contents)
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->appPath($path), $contents);
	}

	/**
	 * Removes a file from the app through the deployer; one the run did not write is backed up first and comes back when the test ends.
	 *
	 * @param string $path relative to the app root, or the absolute or ./ form e107's path constants give
	 * @return void
	 */
	protected function deleteAppFile($path)
	{
		$this->getModule('\Helper\Unit')->deleteAppFile($this->appPath($path));
	}

	/**
	 * @param string $path relative to the app root, or the absolute or ./ form e107's path constants give
	 * @return string the same path relative to the app root
	 */
	private function appPath($path)
	{
		return strpos($path, '/') === 0 || strpos($path, './') === 0 ? $this->appRelativePath($path) : $path;
	}

	/**
	 * @param string $path under APP_PATH, absolute or relative to the working directory, which class2.php makes the app root; the last segment need not exist yet
	 * @return string the same path relative to the app root
	 */
	private function appRelativePath($path)
	{
		$root = realpath(APP_PATH);
		$parent = realpath(dirname(rtrim($path, '/')));

		if($root === false || $parent === false || strpos($parent.'/', $root.'/') !== 0)
		{
			self::fail("$path is not inside the app root ".APP_PATH);
		}

		return ltrim(substr($parent, strlen($root)).'/'.basename(rtrim($path, '/')), '/');
	}

	/**
	 * The tokens between the braces of one function or method of a source file, so a test can hold
	 * an entry point that cannot be included to its structural obligations.
	 *
	 * @param string $path absolute path to a PHP source file
	 * @param string $function the name declared after the function keyword, first declaration wins
	 * @return array token_get_all() tokens, the body braces themselves excluded
	 */
	protected function functionBodyTokens($path, $function)
	{
		$this->assertFileExists($path);

		$tokens = token_get_all(file_get_contents($path));
		$start = null;

		foreach($tokens as $i => $token)
		{
			if(!is_array($token) || $token[0] !== T_FUNCTION)
			{
				continue;
			}

			for($j = $i + 1, $n = count($tokens); $j < $n; $j++)
			{
				if(is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE)
				{
					continue;
				}

				if(is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $function)
				{
					$start = $j;
				}

				break;
			}

			if($start !== null)
			{
				break;
			}
		}

		$this->assertNotNull($start, $function.'() must be declared in '.$path.'.');

		$body = array();
		$depth = 0;

		for($i = $start, $n = count($tokens); $i < $n; $i++)
		{
			$token = $tokens[$i];

			if($token === '}')
			{
				$depth--;

				if($depth === 0)
				{
					break;
				}
			}

			if($depth > 0)
			{
				$body[] = $token;
			}

			if($token === '{' || (is_array($token)
				&& ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES)))
			{
				$depth++;
			}
		}

		return $body;
	}

	/**
	 * The names a function body mentions, in source order, one entry per occurrence.
	 *
	 * @param string $path absolute path to a PHP source file
	 * @param string $function
	 * @return array
	 */
	protected function namesIn($path, $function)
	{
		$names = array();

		foreach($this->functionBodyTokens($path, $function) as $token)
		{
			if(is_array($token) && $token[0] === T_STRING)
			{
				$names[] = $token[1];
			}
		}

		return $names;
	}

	/**
	 * Sets core preferences for one test, a null value removing one; call what it returns in a finally block.
	 *
	 * @param array $prefs preference name => value
	 * @return callable puts every preference named, and the legacy $pref global, back as they were found, in storage too when a save while they were set stored them
	 */
	protected function withCorePrefs(array $prefs)
	{
		$hadGlobalPref = array_key_exists('pref', $GLOBALS);
		$savedGlobalPref = $hadGlobalPref ? $GLOBALS['pref'] : null;
		$restorePrefs = $this->withConfigPrefs(\e107::getConfig(), $prefs);

		return static function () use ($restorePrefs, $hadGlobalPref, $savedGlobalPref)
		{
			$restorePrefs();

			if($hadGlobalPref)
			{
				$GLOBALS['pref'] = $savedGlobalPref;
			}
			else
			{
				unset($GLOBALS['pref']);
			}
		};
	}

	/**
	 * Sets the filter on the {@see \xmlClass} that {@see \e107::getXml()} shares, false for none, until what it returns is called.
	 *
	 * @param array|false $filter
	 * @return callable puts back the filter that {@see \xmlClass} held
	 */
	protected function withXmlFilter($filter)
	{
		$shared = \e107::getXml();
		$held = $shared->filter;
		$shared->filter = $filter;

		return static function () use ($shared, $held)
		{
			$shared->filter = $held;
		};
	}

	/**
	 * Runs $render, which renders a layout or includes a page script, and returns what it printed, with the style of the renderer {@see \e107::getRender()} shares put back as it was.
	 *
	 * @param callable $render
	 * @return string
	 */
	protected function renderKeepingStyle(callable $render)
	{
		$renderer = \e107::getRender();
		$held = $renderer->eSetStyle;
		ob_start();

		try
		{
			$render();
		}
		finally
		{
			$printed = ob_get_clean();
			$renderer->eSetStyle = $held;
		}

		return $printed;
	}

	/**
	 * Includes a page script for the classes it declares, once per process as require_once does, discarding both the page it prints and the render style its layout sets.
	 *
	 * @param string $file
	 * @return void
	 */
	protected function loadPageScript($file)
	{
		$this->renderKeepingStyle(function () use ($file)
		{
			require_once($file);
		});
	}

	/**
	 * Keeps the stored core preferences, which an admin page a booted child opens may save with whatever it set; call what it returns in _after().
	 *
	 * @return callable puts the stored row back as it was found, clears the preference cache and reads the row back into the core preferences
	 */
	protected function keepStoredCorePrefs()
	{
		return $this->keepStoredPrefs('SitePrefs', \e107::getConfig());
	}

	/**
	 * Keeps one stored preference row, which a booted child may save; call what it returns once the test is done.
	 *
	 * @param string $name the row's e107_name, e.g. 'plugin_pm'
	 * @param \e_pref $config the preference object that caches the row
	 * @return callable puts the row back as it was found, removes it when there was none, clears the preference cache and reads the row back into $config
	 */
	protected function keepStoredPrefs($name, $config)
	{
		$stored = self::storedPrefsValue($name);

		return static function () use ($name, $config, $stored)
		{
			if($stored === null)
			{
				\e107::getDb()->createQueryBuilder()->delete('core')->where('e107_name', $name)->execute();
			}
			else
			{
				\e107::getDb()->createQueryBuilder()->update('core')
					->set('e107_value', $stored)
					->where('e107_name', $name)
					->execute();
			}

			$config->clearPrefCache();
			$config->reset()->load(null, true);
		};
	}

	/**
	 * @param string $name the row's e107_name, e.g. 'plugin_pm'
	 * @return string|null the stored preferences as the database holds them, null when there is no row
	 */
	protected static function storedPrefsValue($name)
	{
		$row = \e107::getDb()->createQueryBuilder()->select('e107_value')->from('core')->where('e107_name', $name)->fetchRow();

		return empty($row) ? null : $row['e107_value'];
	}

	/**
	 * @param string $name the row's e107_name, e.g. 'plugin_pm'
	 * @return array the stored preferences as the database holds them, empty when there is no row
	 */
	protected static function storedPrefsArray($name)
	{
		return \e107::unserialize((string) self::storedPrefsValue($name));
	}

	/**
	 * Runs $run with the classes that may post HTML and script, and PHP unless $php is null, set as given.
	 *
	 * @param int $html
	 * @param int $script
	 * @param callable $run
	 * @param int|null $php
	 * @return mixed what $run returns, the parser reading its script access again before and after
	 */
	protected function withPostClasses($html, $script, $run, $php = null)
	{
		$prefs = array('post_html' => $html, 'post_script' => $script);

		if($php !== null)
		{
			$prefs['php_bbcode'] = $php;
		}

		$restore = $this->withCorePrefs($prefs);
		\e107::getParser()->setScriptAccess(false);

		try
		{
			return $run();
		}
		finally
		{
			$restore();
			\e107::getParser()->setScriptAccess(false);
		}
	}

	/**
	 * Routes URLs through the given url_config locations for one test; call what it returns in a finally block.
	 *
	 * @param array $locations module => config location, e.g. 'user' => 'core/rewrite'
	 * @return callable puts the preference and the router back, and drops the router cache file built from the locations
	 */
	protected function withUrlConfig(array $locations)
	{
		$front = \e107::getUrl()->front();
		$saved = $front->getRouter();
		$restorePrefs = $this->withCorePrefs(array('url_config' => array_merge((array) \e107::getPref('url_config'), $locations)));

		$router = new \eRouter();
		$router->loadConfig(true);
		$front->setRouter($router);

		return static function () use ($restorePrefs, $front, $saved)
		{
			$front->setRouter($saved);
			$restorePrefs();
			\eRouter::clearCache();
		};
	}

	/**
	 * Empties the default debug message stack, so {@see Unit::debugMessages()} reads only what follows.
	 *
	 * @return void
	 */
	protected function resetDebugMessages()
	{
		\e107::getMessage()->reset(E_MESSAGE_DEBUG, 'default', false);
	}

	/**
	 * @return string the default stack's debug lines since {@see Unit::resetDebugMessages()}, one per line; reading empties the stack
	 */
	protected function debugMessages()
	{
		return implode("\n", (array) \e107::getMessage()->get(E_MESSAGE_DEBUG, 'default', true, true));
	}

	/**
	 * The deprecations PHP raised while $run ran, which the suite's own handler never sees.
	 *
	 * @param callable $run
	 * @return string[] each deprecation's message, in the order raised
	 */
	protected static function deprecationsDuring(callable $run)
	{
		$deprecations = array();
		set_error_handler(function ($severity, $message) use (&$deprecations)
		{
			$deprecations[] = $message;
			return true;
		}, E_DEPRECATED);

		try
		{
			$run();
		}
		finally
		{
			restore_error_handler();
		}

		return $deprecations;
	}

	/**
	 * Adds user classes for one test and re-reads the shared class tree so they count; call what it returns in a finally block.
	 *
	 * @param array[] $classes userclass_classes rows, each with its userclass_id
	 * @return callable deletes the classes and puts back the class tree they were added to
	 */
	protected function withUserClasses(array $classes)
	{
		$userClass = \e107::getUserClass();
		$tree = $userClass->class_tree;
		$ids = array_map('intval', array_column($classes, 'userclass_id'));

		$restore = static function () use ($userClass, $tree, $ids)
		{
			\e107::getDb()->createQueryBuilder()->delete('userclass_classes')->where('userclass_id', 'IN', $ids)->execute();
			$userClass->clearCache();
			$userClass->class_tree = $tree;
		};

		$added = false;

		try
		{
			foreach($classes as $class)
			{
				self::assertNotFalse(\e107::getDb()->createQueryBuilder()->insert('userclass_classes')->values($class)->execute());
			}

			$userClass->clearCache();
			$userClass->readTree(true);
			$added = true;
		}
		finally
		{
			if(!$added)
			{
				$restore();
			}
		}

		return $restore;
	}

	/**
	 * Sets the preferences of one configuration, such as a plugin's, for one test, a null value removing one; call what it returns in a finally block.
	 *
	 * @param \e_pref $config
	 * @param array $prefs preference name => value
	 * @return callable puts every preference named back as it was found, and in storage too when a save while they were set stored them
	 */
	protected function withConfigPrefs($config, array $prefs)
	{
		$saved = array();

		foreach($prefs as $key => $value)
		{
			$saved[$key] = $config->get($key);
			self::putCorePref($config, $key, $value);
		}

		$replaced = $config->isJournalReplaced();
		$unsaved = $config->getJournal();

		return static function () use ($config, $saved, $replaced, $unsaved)
		{
			$aSaveStoredThem = ($replaced && !$config->isJournalReplaced())
				|| array_slice($config->getJournal(), 0, count($unsaved)) !== $unsaved;

			foreach($saved as $key => $value)
			{
				self::putCorePref($config, $key, $value);
			}

			if($aSaveStoredThem)
			{
				$config->saveWithoutLog(false, true, false);
			}
		};
	}

	/**
	 * Makes the given model the current user for one test; call what it returns in a finally block.
	 *
	 * @param \e_user_model $user who {@see \e107::getUser()} returns until the restore runs
	 * @return callable puts back the current user it replaced
	 */
	protected function withCurrentUser(\e_user_model $user)
	{
		$saved = \e107::getRegistry('core/e107/current_user');
		\e107::setRegistry('core/e107/current_user', $user);

		return static function () use ($saved)
		{
			\e107::setRegistry('core/e107/current_user', $saved);
		};
	}

	/**
	 * Sets one key of a superglobal for one test; call what it returns in a finally block.
	 *
	 * @param array|null $superglobal $_SERVER or $_SESSION
	 * @param string $key
	 * @param mixed $value
	 * @return callable puts back what the key held, or takes it out when it held nothing
	 */
	protected static function withSuperglobal(&$superglobal, $key, $value)
	{
		$had = is_array($superglobal) && array_key_exists($key, $superglobal);
		$saved = $had ? $superglobal[$key] : null;
		$superglobal[$key] = $value;

		return static function () use (&$superglobal, $key, $had, $saved)
		{
			if($had)
			{
				$superglobal[$key] = $saved;
			}
			else
			{
				unset($superglobal[$key]);
			}
		};
	}

	/**
	 * Switches one locale category for one test, skipping the test where none of $locales is installed; call what it returns in a finally block.
	 *
	 * @param int $category an LC_* constant
	 * @param string[] $locales the names to try, in order
	 * @return callable puts the category back as it was found
	 */
	protected function withLocale($category, array $locales)
	{
		$saved = setlocale($category, 0);

		if(false === setlocale($category, $locales))
		{
			$this->markTestSkipped('No '.implode(' or ', $locales).' locale is installed.');
		}

		return static function () use ($category, $saved)
		{
			setlocale($category, $saved);
		};
	}

	/**
	 * Sets one preference of $config, or removes it when $value is null.
	 *
	 * @param \e_pref $config
	 * @param string $key
	 * @param mixed $value
	 * @return void
	 */
	protected static function putCorePref($config, $key, $value)
	{
		if($value === null)
		{
			$config->remove($key);
		}
		else
		{
			$config->set($key, $value);
		}
	}

	/**
	 * Runs $php in a subprocess that has booted class2.php, in CLI mode unless $e107 says otherwise; the child serves {@see Unit::SERVER_ADDRESS} and visits as {@see Unit::nextVisitorAddress()}, keeping an address its caller put in the environment.
	 *
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. '-d memory_limit=64M'
	 * @param array $e107 what $_E107 holds when class2.php boots
	 * @param float $timeout seconds, to the millisecond
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInBootedCli($php, $ini = '', $e107 = array('cli' => true), $timeout = 60)
	{
		return $this->runInCli($this->cliBoot($e107).$php, $ini, array(), $timeout);
	}

	/**
	 * The constants and seed that make a booted child's current user an administrator holding $perms instead of the main admin; pass both, or getperms() and the user model disagree.
	 *
	 * @param string $perms user_perms, e.g. '4.3.'
	 * @return array the constants for {@see Unit::runInBootedCliDefining()} or {@see Unit::renderInBootedCli()}, then the PHP that goes in the seed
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
			return $this->renderInBootedCli($script, '$_GET = '.var_export($get, true).'; '.$administrator.$seed, self::BUFFERED, $holding + $constants + array('e_ADMIN_AREA' => true));
		}
		finally
		{
			putenv('QUERY_STRING');
		}
	}

	/**
	 * PHP for a booted child's seed, after which each redirect prints "REDIRECTED TO", the address and a newline instead of being sent.
	 *
	 * @return string
	 */
	protected static function printedRedirects()
	{
		return 'e107::getRedirect(); '
			.'class PrintedRedirect extends redirection { public function go($url = "", $replace = true, $http_response_code = null, $preventCache = true, $allowOffsite = false) { echo "REDIRECTED TO ".$url."\n"; } } '
			."e107::setRegistry('core/e107/singleton/redirection', new PrintedRedirect()); ";
	}

	/**
	 * PHP for a booted child's seed that makes the request a $method for ?$query posting $form, adding the session's own form token to a form that names none unless $withToken is false.
	 *
	 * @param string $method
	 * @param string $query
	 * @param array $form
	 * @param bool $withToken
	 * @return string
	 */
	protected static function seededRequest($method, $query, array $form, $withToken = true)
	{
		$seed = "\$_SERVER['REQUEST_METHOD'] = ".var_export($method, true)."; \$_SERVER['QUERY_STRING'] = ".var_export($query, true)."; ";
		$seed .= "\$_POST = ".var_export($form, true)."; ";

		if(array() !== $form && $withToken && !isset($form['e-token']))
		{
			$seed .= "\$_POST['e-token'] = e107::getSession()->getFormToken(); ";
		}

		return $seed;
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
	 * Runs $php in a booted CLI child that defined $constants before class2.php could, so the boot keeps the values given here.
	 *
	 * @param array $constants name => value
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. {@see Unit::BUFFERED}
	 * @param array $env name => value, added to the environment the child inherits, e.g. REQUEST_URI
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInBootedCliDefining(array $constants, $php, $ini = '', array $env = array())
	{
		$defines = '';
		foreach($constants as $name => $value)
		{
			$defines .= 'define('.var_export($name, true).', '.var_export($value, true).'); ';
		}

		return $this->runInCli($defines.$this->cliBoot(array('cli' => true)).$php, $ini, $env);
	}

	/**
	 * Loads an entry script in a booted CLI child once $seed has run, and returns everything it wrote; the page arrives on shutdown, because footer.php leaves its output buffer open.
	 *
	 * @param string $script path under the app root, e.g. 'e107_admin/db.php'
	 * @param string $seed PHP setting up preferences and request data before the script is loaded
	 * @param string $ini extra php command-line arguments, e.g. {@see Unit::BUFFERED}
	 * @param array $constants name => value, defined before class2.php could, as {@see Unit::runInBootedCliDefining()} does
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
	 * @param string $ini extra php command-line arguments, e.g. {@see Unit::BUFFERED}
	 * @param array $constants name => value, defined before class2.php could, as {@see Unit::runInBootedCliDefining()} does
	 * @param array $env name => value, added to the environment the child inherits, e.g. REQUEST_URI
	 * @return string
	 */
	protected function outputOfBootedCli($php, $ini = '', array $constants = array(), array $env = array())
	{
		$booted = 'E107-BOOTED';

		$php = "fwrite(STDERR, '".$booted."'); register_shutdown_function(function() { while(ob_get_level() > 0) { @ob_end_flush(); } }); ".$php;

		list($output, $status) = $this->runInBootedCliDefining($constants, $php, $ini, $env);
		$page = implode("\n", $output);

		$this->assertStringContainsString($booted, $page,
			"The subprocess did not get as far as booting e107, so nothing below can be trusted.\n".$page);
		$this->assertSame(0, $status, "The subprocess died:\n".$page);

		return $page;
	}

	/**
	 * Runs $php in a booted CLI child holding one query string and one installed plugin, which is what a plugin's own front-end files need before they will run.
	 *
	 * e_QUERY is defined ahead of the boot, and this is why the child cannot be
	 * had from {@see Unit::runInBootedCli()}: e107::set_request() defines it from
	 * the query string of the process, which a CLI process does not have, and the
	 * first definition is the one the page then reads. The installed preference is
	 * set in the child alone, so a plugin whose tables the test does not need
	 * stays absent from the site.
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
	 * Starts a session in a booted child under session.use_strict_mode, through the save handler $handler builds, for a request naming the session $id; skips on PHP 5.6, which never asks a save handler whether a session exists.
	 *
	 * @param string $handler PHP expression that constructs the save handler
	 * @param string $id
	 * @return string the id the session started under
	 */
	protected function idAfterStrictStart($handler, $id)
	{
		if(PHP_VERSION_ID < 70000)
		{
			$this->markTestSkipped('PHP 5.6 never asks a save handler whether a session exists');
		}

		$php = "session_write_close(); ini_set('session.use_strict_mode', '1'); session_id(".var_export($id, true)."); ";
		$php .= "session_set_save_handler(".$handler.", true); ";
		$php .= "session_start(); fwrite(STDERR, '@@'.session_id().'@@'); session_write_close();";

		list($started) = $this->marksFromBootedCli($php, 1);

		return $started;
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
		list($output) = $this->runInBootedCli($php, self::BUFFERED);
		$printed = implode("\n", $output);
		$this->assertSame($count, preg_match_all('/@@([^@]*)@@/', $printed, $matches), $printed);

		return $matches[1];
	}

	/**
	 * The statements that boot e107 in a child of this run, so every child boots the one way whatever it was started for.
	 *
	 * @param array $e107 what $_E107 holds when class2.php boots
	 * @return string
	 */
	protected function cliBoot($e107)
	{
		$boot = "error_reporting(E_ALL); ini_set('display_errors', 1); ";
		$boot .= "\$_SERVER['SERVER_ADDR'] = '".self::SERVER_ADDRESS."'; ";
		$boot .= "if(empty(\$_SERVER['REMOTE_ADDR'])) { \$_SERVER['REMOTE_ADDR'] = '".self::nextVisitorAddress()."'; } ";
		$boot .= "\$_E107 = ".var_export($e107, true)."; ";
		$boot .= "require_once('".addslashes(APP_PATH.'/class2.php')."'); ";

		return $boot;
	}

	/**
	 * Runs $php in a subprocess of the interpreter running the suite, booting nothing; {@see Unit::runInBootedCli()} boots e107 on top of this.
	 *
	 * @param string $php
	 * @param string $ini extra php command-line arguments, e.g. '-d memory_limit=64M'
	 * @param array $env environment variables to export to the child, e.g. array('HTTP_HOST' => 'example.com')
	 * @param float $timeout seconds, to the millisecond
	 * @return array the output lines, stdout and stderr interleaved, then the exit status
	 */
	protected function runInCli($php, $ini = '', $env = array(), $timeout = 60)
	{
		$exports = '';
		foreach($env as $name => $value)
		{
			if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name))
			{
				self::fail("'$name' is not a shell identifier, so the shell would run it as a command rather than export it");
			}

			$exports .= $name.'='.escapeshellarg($value).' ';
		}

		$duration = sprintf('%.3F', $timeout);
		if((float) $duration <= 0)
		{
			self::fail("a timeout of $timeout second(s) renders as $duration, and only a duration above zero bounds the child");
		}

		$output = array();
		$status = 0;
		exec(sprintf('%stimeout %s %s %s -r %s 2>&1',
			$exports, $duration, escapeshellarg(PHP_BINARY), $ini, escapeshellarg($php)), $output, $status);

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
	 * @param array $output a child's output lines, as {@see Unit::runInCli()} returns them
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
	 * What the shared parser is configured with right now, to hand back to {@see Unit::restoreParserState()} afterwards.
	 *
	 * @return array
	 */
	protected function parserState()
	{
		$parser = \e107::getParser();
		$state = array();

		foreach(self::$parserSettings as $setting)
		{
			$state[$setting] = $this->parserProperty($setting)->getValue($parser);
		}

		return $state;
	}

	/**
	 * Puts back the settings {@see Unit::parserState()} found, and the map and round-robin position the replaced static URL derived.
	 *
	 * @param array $state from {@see Unit::parserState()}
	 * @return void
	 */
	protected function restoreParserState($state)
	{
		$parser = \e107::getParser();

		foreach($state as $setting => $value)
		{
			$this->parserProperty($setting)->setValue($parser, $value);
		}

		$parser->setStaticUrl($state['staticUrl']);
	}

	/**
	 * @param string $setting a property of {@see \e_parse}, which writes these settings through casting setters and reads most of them back nowhere
	 * @return \e107\Reflection\ReflectionProperty
	 */
	private function parserProperty($setting)
	{
		return new \e107\Reflection\ReflectionProperty('e_parse', $setting);
	}

	/**
	 * Asserts that $object holds no property its class does not declare, which PHP 8.2 deprecates creating.
	 *
	 * @param object $object
	 * @return void
	 */
	protected static function assertHoldsOnlyDeclaredProperties($object)
	{
		$declared = array();

		foreach((new \ReflectionClass($object))->getProperties() as $property)
		{
			$declared[] = $property->getName();
		}

		self::assertSame(array(), array_values(array_diff(array_keys(get_object_vars($object)), $declared)),
			get_class($object).' holds a property its class does not declare');
	}

	/**
	 * Asserts that no row of $table has $key in $values, as after a page deleted them; $output goes in the message so a failure shows what the page printed.
	 *
	 * @param string $table without the prefix
	 * @param string $key
	 * @param array $values
	 * @param string $output
	 * @return void
	 */
	protected static function assertNoRowLeft($table, $key, array $values, $output)
	{
		self::assertSame(0, (int) \e107::getDb()->createQueryBuilder()->from($table)->whereIn($key, $values)->count(), 'a row of '.$table." was left:\n".$output);
	}

	/**
	 * Creates the trigger $ddl declares, or skips the test where the server refuses it with {@see Unit::ER_BINLOG_CREATE_ROUTINE_NEED_SUPER}; any other refusal fails the test. Drop the trigger in a finally block, and leave what the test seeded to _after(), which a skip still runs.
	 *
	 * @param string $ddl a CREATE TRIGGER statement
	 * @return void
	 */
	protected function createTriggerOrSkip($ddl)
	{
		$sql = \e107::getDb();

		if($sql->execute($ddl) === false)
		{
			self::assertSame(self::ER_BINLOG_CREATE_ROUTINE_NEED_SUPER, (int) $sql->getLastErrorNumber(), $sql->getLastErrorText());
			$this->markTestSkipped('MySQL refuses CREATE TRIGGER to an account without SUPER while binary logging is on.');
		}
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
