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

/**
 * One line of the members-only exceptions, and what it opens to a visitor who is not signed in.
 */
final class MembersOnlyException
{
	/** @var string */
	private $text;

	/** @var string */
	private $host = '';

	/** @var bool */
	private $opensSite = false;

	/** @var bool */
	private $opensFrontPage = false;

	/** @var array[] pairs of a decoded path and whether it holds from the start only */
	private $paths = array();

	/**
	 * @param string $text
	 */
	public function __construct($text)
	{
		$this->text = trim((string) $text);

		if($this->text === '' || strpbrk($this->text, '?#*') !== false)
		{
			return;
		}

		$isAddress = preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//([^/]*)(.*)$#is', $this->text, $parts);

		if(!$isAddress && !(preg_match('#^([^/]*[.:][^/]*)(.*)$#s', $this->text, $parts) && self::isKnownHost($parts[1])))
		{
			$this->readPath($this->text);

			return;
		}

		$this->host = self::normaliseHost($parts[1]);

		if($this->host !== '')
		{
			$this->readPathOnHost($parts[2] === '' ? '/' : $parts[2]);
		}
	}

	/**
	 * @return MembersOnlyException[] one for each line in the site's preferences
	 */
	public static function configured()
	{
		$exceptions = array();

		foreach((array) \e107::getPref('membersonly_exceptions') as $text)
		{
			if(is_string($text) && trim($text) !== '')
			{
				$exceptions[] = new self(html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
			}
		}

		return $exceptions;
	}

	/**
	 * @param ServedPage $page
	 * @return bool
	 */
	public function covers(ServedPage $page)
	{
		if($this->host !== '' && $this->host !== self::normaliseHost($page->getOrigin()))
		{
			return false;
		}

		if($this->opensSite)
		{
			return strpos($page->getOrigin().e_HTTP, $this->text) !== false;
		}

		if($this->opensFrontPage && $page->getKind() === 'front')
		{
			return true;
		}

		foreach($this->paths as $path)
		{
			if(self::isNamedBy($page, $path[0], $path[1]))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * @return string
	 */
	public function getText()
	{
		return $this->text;
	}

	/**
	 * @return string the host name it is limited to, '' when it holds under every name of the site
	 */
	public function getHost()
	{
		return $this->host;
	}

	/**
	 * @return bool whether it opens every page under its host name, to a request that has the line in its address as it is written
	 */
	public function opensSite()
	{
		return $this->opensSite;
	}

	/**
	 * @return bool
	 */
	public function opensFrontPage()
	{
		return $this->opensFrontPage;
	}

	/**
	 * @return string the path it opens, from the site's folder, '' when it opens none
	 */
	public function getPath()
	{
		$last = end($this->paths);

		return $last ? ltrim($last[0], '/') : '';
	}

	/**
	 * @param string $text
	 * @return void
	 */
	private function readPath($text)
	{
		$this->addPath(rawurldecode($text), false);
		$below = ServedPage::pathBelow('/'.ltrim($text, '/'), e_HTTP);

		if($below !== null)
		{
			$this->addPath($below, true);
		}
	}

	/**
	 * @param string $path
	 * @return void
	 */
	private function readPathOnHost($path)
	{
		$below = ServedPage::pathBelow($path, e_HTTP);

		if($path === '/' || $below === '')
		{
			$this->opensSite = self::isKnownHost($this->host);
		}
		elseif($below !== null)
		{
			$this->addPath($below, true);
		}
	}

	/**
	 * @param string $path
	 * @param bool $fromStart
	 * @return void
	 */
	private function addPath($path, $fromStart)
	{
		$path = preg_replace('#^/?index\.php/(?=.)#i', '', $path);

		if(in_array(trim($path, '/'), array('', 'index.php'), true))
		{
			$this->opensFrontPage = true;
		}
		else
		{
			$this->paths[] = array($path, $fromStart);
		}
	}

	/**
	 * @param ServedPage $page
	 * @param string $path
	 * @param bool $fromStart
	 * @return bool
	 */
	private static function isNamedBy(ServedPage $page, $path, $fromStart)
	{
		$kind = $page->getKind();

		if($kind === 'script')
		{
			$at = strpos('/'.$page->getPath(), $fromStart ? '/'.ltrim($path, '/') : $path);

			return $fromStart ? $at === 0 : $at !== false;
		}

		if($kind !== 'address' && $kind !== 'item')
		{
			return false;
		}

		$start = $fromStart || $kind === 'address' ? '^' : '(?:^|/)';
		$end = strpbrk(substr($path, -1), '/.-_') === false ? '(?=[/.])' : '';

		return (bool) preg_match('#'.$start.preg_quote(ltrim($path, '/'), '#').$end.'#'.($kind === 'item' ? 'i' : ''), rtrim($page->getPath(), '/').'/');
	}

	/**
	 * @param string $host
	 * @return bool whether the site's own settings name it: the Site URL, the trusted hosts and the language domains
	 */
	private static function isKnownHost($host)
	{
		$host = self::normaliseHost($host);
		$parent = (string) substr((string) strstr($host, '.'), 1);
		$withLanguages = \e107::normaliseTrustedHostList((string) \e107::getPref('multilanguage_subdomain'));
		$ofLanguages = \e107::normaliseTrustedHostList((array) \e107::getPref('multilanguage_domain'));

		return $host !== '' && (\e107::getInstance()->isTrustedHost($host)
			|| in_array($host, array_merge($withLanguages, $ofLanguages), true) || in_array($parent, $withLanguages, true));
	}

	/**
	 * @param string $host
	 * @return string
	 */
	private static function normaliseHost($host)
	{
		$hosts = \e107::normaliseTrustedHostList(array($host));

		return $hosts ? $hosts[0] : '';
	}
}
