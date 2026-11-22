<?php
namespace Test;

/**
 * Something that serves the prepared tree over plain HTTP, for a test whose fixture has to be fetched the way a real server is.
 *
 * Apache on 127.0.0.1 serves the tree where it is the tree under test. Where it is not, as in the harness's sandboxes,
 * PHP's built-in server is started over APP_PATH once per process and shared by every test that asks.
 *
 * Keep this class in PHP 5.6 syntax: the unit suite runs on 5.6.
 */
final class FixtureServer
{
	/** @var string|false|null the built-in server's authority, false once it could not be started, null before it was tried */
	private static $builtIn;

	/** @var resource|null the `php -S` child, when one had to be started */
	private static $server;

	/**
	 * Where the caller's fixture is served, starting PHP's own server when Apache is not serving this tree.
	 *
	 * @param callable $answers given an authority (host, with a port when it is not the default), whether the caller's fixture is what answers there
	 * @return string|false the authority, or false when nothing serves the tree and none could be started
	 */
	public static function authority(callable $answers)
	{
		if(call_user_func($answers, '127.0.0.1'))
		{
			return '127.0.0.1';
		}

		if(self::$builtIn === null)
		{
			self::$builtIn = self::startBuiltInServer($answers);
		}

		return self::$builtIn;
	}

	/**
	 * @param callable $answers
	 * @return string|false the authority the built-in server ended up on
	 */
	private static function startBuiltInServer(callable $answers)
	{
		if(!function_exists('proc_open'))
		{
			return false;
		}

		$php = (defined('PHP_BINARY') && is_executable(PHP_BINARY)) ? PHP_BINARY : 'php';

		foreach(array('[::]', '0.0.0.0') as $listen)
		{
			for($attempt = 0; $attempt < 2; $attempt++)
			{
				$port = self::freePort();
				if($port === false)
				{
					return false;
				}

				$command = 'exec ' . escapeshellarg($php) . ' -S ' . $listen . ':' . $port . ' -t ' . escapeshellarg(APP_PATH);
				$quiet   = array(
					0 => array('file', '/dev/null', 'r'),
					1 => array('file', '/dev/null', 'w'),
					2 => array('file', '/dev/null', 'w'),
				);

				$pipes  = array();
				$server = @proc_open($command, $quiet, $pipes);

				if(!is_resource($server))
				{
					return false;
				}

				self::$server = $server;
				register_shutdown_function(array(__CLASS__, 'stop'));

				$authority = '127.0.0.1:' . $port;
				$outcome = Poll::until(function () use ($authority, $server, $answers)
				{
					if(call_user_func($answers, $authority))
					{
						return 'answering';
					}

					$status = proc_get_status($server);

					return $status['running'] ? false : 'exited';
				}, 30);

				if($outcome === 'answering')
				{
					return $authority;
				}

				self::stop();
			}
		}

		return false;
	}

	/**
	 * @return int|false a port nothing was listening on a moment ago
	 */
	private static function freePort()
	{
		$errno  = 0;
		$errstr = '';
		$probe  = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

		if(!is_resource($probe))
		{
			return false;
		}

		$name = stream_socket_get_name($probe, false);
		fclose($probe);

		$port = (int) substr($name, strrpos($name, ':') + 1);

		return ($port > 0) ? $port : false;
	}

	/**
	 * @return void
	 */
	public static function stop()
	{
		if(is_resource(self::$server))
		{
			proc_terminate(self::$server);
			proc_close(self::$server);
		}

		self::$server = null;
	}
}
