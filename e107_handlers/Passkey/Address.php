<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

use e107\WebAuthn\RelyingParty;
use InvalidArgumentException;

/**
 * The site's passkey address, which is its Site URL.
 *
 * @internal {@see \e107::getPasskeys()} derives it for each call.
 */
final class Address
{
	/** @var array<string, string> */
	private static $defaultPorts = array('http' => '80', 'https' => '443');

	/**
	 * The one origin accepted is the Site URL's scheme, host and port, its path ignored; the RP ID is its host without one leading "www." when a dot remains.
	 *
	 * @param string $siteUrl the siteurl preference
	 * @return RelyingParty|null null unless the Site URL is https (or http when its host is localhost), names a host of two or more labels that is not an IP, and carries no userinfo, query, fragment, space or control character
	 */
	public static function relyingParty($siteUrl)
	{
		$site = self::site($siteUrl);

		if($site === null)
		{
			return null;
		}

		return new RelyingParty((string) preg_replace('/\Awww\.(?=[^.]+\.)/', '', $site['host']), array($site['scheme'].'://'.$site['authority']));
	}

	/**
	 * @param string $host the request's Host header, with the port when it carries one
	 * @param string $siteUrl the siteurl preference
	 * @return bool whether the request is at the Site URL's host and port, once both are lower-cased and the Site URL scheme's default port is dropped; false when {@see Address::relyingParty()} is null
	 */
	public static function isRequestAt($host, $siteUrl)
	{
		if(!is_string($host))
		{
			throw new InvalidArgumentException('A Host header is a string.');
		}

		$site = self::site($siteUrl);

		if($site === null)
		{
			return false;
		}

		$host = \eShims::strtolower($host);

		if(isset(self::$defaultPorts[$site['scheme']]))
		{
			$host = (string) preg_replace('/:'.self::$defaultPorts[$site['scheme']].'\z/', '', $host);
		}

		return $host === $site['authority'];
	}

	/**
	 * @param string $siteUrl
	 * @return array{scheme: string, host: string, authority: string}|null lower-cased, the authority without the scheme's default port
	 */
	private static function site($siteUrl)
	{
		if(!is_string($siteUrl))
		{
			throw new InvalidArgumentException('A Site URL is a string.');
		}

		if(!preg_match('~\A(?<scheme>[a-z][a-z0-9+.-]*)://(?<host>[a-z0-9_-]+(?:\.[a-z0-9_-]+)*)(?::(?<port>[1-9][0-9]{0,4}))?(?:/[^?#\x00-\x20\x7f]*)?\z~', \eShims::strtolower($siteUrl), $parts)
			|| strlen($parts['host']) > 253
			|| (isset($parts['port']) && (int) $parts['port'] > 65535))
		{
			return null;
		}

		$labels = explode('.', $parts['host']);

		if($parts['host'] === 'localhost' ? !in_array($parts['scheme'], array('http', 'https'), true) : ($parts['scheme'] !== 'https' || count($labels) < 2 || preg_match('/\A(?:[0-9]+|0x[0-9a-f]*)\z/', end($labels))))
		{
			return null;
		}

		$port = isset($parts['port']) ? $parts['port'] : '';
		$default = isset(self::$defaultPorts[$parts['scheme']]) ? self::$defaultPorts[$parts['scheme']] : '';

		return array('scheme' => $parts['scheme'], 'host' => $parts['host'], 'authority' => $parts['host'].('' === $port || $default === $port ? '' : ':'.$port));
	}
}
