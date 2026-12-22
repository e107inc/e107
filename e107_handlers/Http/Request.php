<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Http;

use InvalidArgumentException;

/**
 * The parts of an HTTP request core reads; it grows only by immutable with*() methods named as in PSR-7, never by constructor arguments.
 */
final class Request
{
	use HeaderLinesTrait;

	/** @var string */
	private $method;

	/** @var string */
	private $queryString;

	/** @var array name => value */
	private $attributes = array();

	/**
	 * @param string $method
	 * @param string $queryString
	 * @param array $headers header name => value
	 */
	public function __construct($method, $queryString, array $headers = array())
	{
		$this->method = strtoupper((string) $method);
		$this->queryString = (string) $queryString;
		$this->storeHeaders($headers);
	}

	/**
	 * Cookies and credentials are not request headers here; the session layer owns them.
	 *
	 * @param array $server normally $_SERVER
	 * @return Request
	 */
	public static function fromGlobals(array $server)
	{
		$headers = array();
		$excluded = array('HTTP_COOKIE', 'HTTP_AUTHORIZATION', 'HTTP_PROXY_AUTHORIZATION');
		$unprefixed = array('CONTENT_TYPE', 'CONTENT_LENGTH');

		foreach($server as $key => $value)
		{
			$key = (string) $key;
			$name = preg_replace('/^HTTP_/', '', $key, 1, $prefixed);

			if(($prefixed || in_array($key, $unprefixed, true)) && is_scalar($value) && !in_array($key, $excluded, true))
			{
				$headers[str_replace('_', '-', $name)] = $value;
			}
		}

		return new self(
			isset($server['REQUEST_METHOD']) ? $server['REQUEST_METHOD'] : 'GET',
			isset($server['QUERY_STRING']) ? $server['QUERY_STRING'] : '',
			$headers
		);
	}

	/**
	 * Reads a $_GET or $_POST parameter that the caller will use as a string, so a request that leaves it out or sends it as a list (name[]=...) gives '' rather than a warning or a TypeError.
	 * The value comes back as sent, neither trimmed, filtered nor escaped; a missing parameter reads the same as an empty one, so check isset() first where the two must differ.
	 *
	 * @param array $params normally $_GET or $_POST
	 * @param string $key
	 * @return string $params[$key] when it is a string; otherwise '', whether it is missing, a list, null or another type set by code
	 */
	public static function getStringParam(array $params, $key)
	{
		return isset($params[$key]) && is_string($params[$key]) ? $params[$key] : '';
	}

	/**
	 * For code that several scripts include and that acts for one of them only: tells whether this request is answered by the file at $path.
	 * $path is compared as given and never resolved, so it must already be a real path such as __DIR__.DIRECTORY_SEPARATOR.'admin.php'; a relative one such as e_ADMIN.'admin.php' never matches.
	 *
	 * @param array $server normally $_SERVER
	 * @param string $path the script's real path, as realpath() gives it
	 * @return bool whether the script that answers this request, $server's SCRIPT_FILENAME, is the file at $path
	 * @throws InvalidArgumentException when $path is not a string
	 */
	public static function isForScript(array $server, $path)
	{
		if(!is_string($path))
		{
			throw new InvalidArgumentException('The script\'s path is a string.');
		}

		return isset($server['SCRIPT_FILENAME']) && is_string($server['SCRIPT_FILENAME']) && realpath($server['SCRIPT_FILENAME']) === $path;
	}

	/**
	 * @return string upper case
	 */
	public function getMethod()
	{
		return $this->method;
	}

	/**
	 * @param string $word
	 * @return bool whether the query string is the bare word $word, alone or followed by parameters of its own
	 */
	public function hasLeadingQueryWord($word)
	{
		$word = (string) $word;

		return $word !== '' && ($this->queryString === $word || strpos($this->queryString, $word.'&') === 0);
	}

	/**
	 * @param string $name
	 * @param mixed $value
	 * @return Request a copy carrying the attribute
	 */
	public function withAttribute($name, $value)
	{
		$request = clone $this;
		$request->attributes[(string) $name] = $value;

		return $request;
	}

	/**
	 * @param string $name
	 * @param mixed $default
	 * @return mixed what the route captured under $name, or $default
	 */
	public function getAttribute($name, $default = null)
	{
		$name = (string) $name;

		return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
	}
}
