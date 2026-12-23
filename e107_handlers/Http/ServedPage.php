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
 * The page a request gets, named by what the server runs or shows for it.
 */
final class ServedPage
{
	/** @var string */
	private $origin;

	/** @var string */
	private $kind;

	/** @var string */
	private $path;

	/**
	 * @param string $origin the scheme, host name and port of the request
	 * @param 'script'|'address'|'item'|'front'|'other' $kind a script that runs, a friendly address as it was asked for, a news item, news category, custom page, chapter, book, forum board or topic at the address e107 writes for it, the front page, or a page no address names
	 * @param string $path decoded, from the site's folder, '' for a page no address names, and for the front page unless it stands for the return from a social sign-in
	 */
	public function __construct($origin, $kind, $path = '')
	{
		$this->origin = (string) $origin;
		$this->kind = $kind;
		$this->path = (string) $path;
	}

	/**
	 * @return string
	 */
	public function getOrigin()
	{
		return $this->origin;
	}

	/**
	 * @return string
	 */
	public function getKind()
	{
		return $this->kind;
	}

	/**
	 * @return string
	 */
	public function getPath()
	{
		return $this->path;
	}

	/**
	 * @return ServedPage
	 */
	public static function ofThisRequest()
	{
		$origin = implode('/', array_slice(explode('/', e_SELF), 0, 3));

		if(!deftrue('e_SINGLE_ENTRY'))
		{
			$script = self::pathBelow($_SERVER['PHP_SELF'], e_HTTP);

			return new self($origin, 'script', $script === null ? ltrim($_SERVER['PHP_SELF'], '/') : $script);
		}

		$isFrontPage = in_array(self::pathBelow(e_REQUEST_HTTP, e_HTTP), array('', 'index.php', 'index.php/'), true);

		$isNamedRoute = isset($_GET['route']);

		if($isFrontPage && !$isNamedRoute)
		{
			return new self($origin, \eHelper::removeTrackers(self::askedVariables()) ? 'other' : 'front');
		}

		$plugins = new \e_url();
		$route = $plugins->matchRoute();
		$socialReturn = 'system/xup/login';

		if($isNamedRoute)
		{
			return new self($origin, $isFrontPage && $route === null && $_GET['route'] === $socialReturn ? 'front' : 'other');
		}

		if($route === null && e_REQUEST_HTTP === e_HTTP.'index.php/'.$socialReturn)
		{
			return new self($origin, 'front', $socialReturn);
		}

		return $route === null ? self::ofModuleAddress($origin) : self::ofPluginAddress($origin, $route);
	}

	/**
	 * @param string $path
	 * @param string $folder a web path that ends in a slash
	 * @return string|null the decoded rest of a path in that folder, whatever the letter case of the folder, '' for the folder itself, null for a path outside it
	 */
	public static function pathBelow($path, $folder)
	{
		$path = rawurldecode($path);
		$folder = rawurldecode($folder);

		if(strcasecmp($path.'/', $folder) === 0)
		{
			return '';
		}

		return strncasecmp($path, $folder, strlen($folder)) === 0 ? (string) substr($path, strlen($folder)) : null;
	}

	/**
	 * @param string $origin
	 * @param array $route as {@see \e_url::matchRoute()} returns it
	 * @return ServedPage
	 */
	private static function ofPluginAddress($origin, array $route)
	{
		$asked = self::askedBelow(e_HTTP);
		$own = $route['plug'] === 'forum' ? ItemAddress::ofForum(basename($route['file']), $route['get'] + $_GET) : null;

		if($asked === '' || $own === '')
		{
			return new self($origin, 'other');
		}

		if($own !== null)
		{
			return new self($origin, 'item', $own);
		}

		if(strpos($asked, '&') !== false)
		{
			return new self($origin, 'other');
		}

		$hasTakenQuery = strpos(http_build_query($route['get'], '', '&'), '%3F') !== false && \eHelper::removeTrackers(self::askedVariables());

		if(self::isSortedDownloadCategory($route) || (!self::isPickedByQuery() && !$hasTakenQuery))
		{
			return new self($origin, 'address', $asked);
		}

		list($name) = explode('/', $asked);

		return $route['plug'] === \e107::getPref('url_main_module') ? new self($origin, 'other') : new self($origin, 'address', $name);
	}

	/**
	 * @param string $origin
	 * @return ServedPage
	 */
	private static function ofModuleAddress($origin)
	{
		$request = new RehearsedRequest();
		$folder = $request->getBasePath();
		$asked = self::askedBelow($folder);
		list($name) = explode('/', $asked);

		if($name === '' || $name === 'index.php' || strpos($asked, '&') !== false)
		{
			return new self($origin, 'other');
		}

		$router = \e107::getUrl()->router();
		$named = $router->retrieveModule($name);
		$module = $named === null ? $router->getMainModule() : $named;

		if($module === 'news' || $module === 'page')
		{
			$router->route($request, true);
			\eFront::isLegacy('');
		}

		if($module && (self::isPickedByQuery() || $router->getConfigValue($module, 'noSingleEntry')))
		{
			return $named === null ? new self($origin, 'other') : new self($origin, 'address', $name);
		}

		$own = $module === 'news' || $module === 'page' ? ItemAddress::ofModule($module, $request->getLegacyQuery(), $folder) : null;

		if($own === null)
		{
			return new self($origin, 'address', $asked);
		}

		if($own !== '' && $named !== null)
		{
			$own = $name.'/'.($router->isMainModule($module) ? $own : (string) substr((string) strstr($own, '/'), 1));
		}

		return new self($origin, $own === '' ? 'other' : 'item', $own);
	}

	/**
	 * @param array $route as {@see \e_url::matchRoute()} returns it
	 * @return bool whether this is the address of a download category with the query its own sort links have
	 */
	private static function isSortedDownloadCategory(array $route)
	{
		if($route['plug'] !== 'download' || $route['key'] !== 'category' || !isset($route['get']['id']) || !ctype_digit($route['get']['id']))
		{
			return false;
		}

		$query = self::askedQuery();
		parse_str($query, $asked);

		return $asked === $_GET && (bool) preg_match('#^action=list&order=\w+&sort=(?:asc|desc)&view=\d+&from=\d+&id='.$route['get']['id'].'$#D', $query);
	}

	/**
	 * @return bool whether the query names what a page's script shows, ahead of the address
	 */
	private static function isPickedByQuery()
	{
		return (bool) array_intersect_key(self::askedVariables(), array_flip(array('id', 'bk', 'ch', 'cat', 'catsef', 'sef', 'tag', 'author', 'mode', 'action', 'f', 'plug', 'func', 'index')));
	}

	/**
	 * @return array the variables in the query of the asked address, which a server may rewrite, and those PHP read
	 */
	private static function askedVariables()
	{
		parse_str(self::askedQuery(), $asked);

		return $asked + $_GET;
	}

	/**
	 * @return string the query of the asked address
	 */
	private static function askedQuery()
	{
		$parts = explode('?', str_replace('&amp;', '&', e_REQUEST_URI), 2);

		return isset($parts[1]) ? $parts[1] : '';
	}

	/**
	 * @param string $folder
	 * @return string the asked address, '' when it is outside the folder, spells a plain character or a slash in percent-encoding, or has a dot segment
	 */
	private static function askedBelow($folder)
	{
		$path = (string) self::pathBelow(e_REQUEST_HTTP, $folder);
		$isEncodedNeedlessly = preg_match('#%(?:2[DEF]|3[0-9]|[46][1-9A-F]|[57][0-9A]|5[CF]|7E)#i', e_REQUEST_HTTP);

		return $isEncodedNeedlessly || preg_match('#(?:^|/)\.\.?(?:/|$)#', $path) ? '' : $path;
	}
}
