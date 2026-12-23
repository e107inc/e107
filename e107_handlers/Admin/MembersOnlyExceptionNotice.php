<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Admin;

use e107\Http\MembersOnlyException;

/**
 * Names the members-only exceptions that open less than they did before e107 2.3.15, until each is changed or confirmed.
 */
final class MembersOnlyExceptionNotice
{
	/** The core preference e107 2.4 keeps an administrator's dismissed notices in, by id. */
	const PREF = 'admin_notice_suppressions';

	/** @var \e_pref */
	private $config;

	/**
	 * @param \e_pref $config the core preferences
	 */
	public function __construct(\e_pref $config)
	{
		$this->config = $config;
	}

	/**
	 * @return MembersOnlyException[] empty on a site that is open to everybody
	 */
	public function toReport()
	{
		return $this->config->get('membersonly_enabled') ? $this->unconfirmed() : array();
	}

	/**
	 * Confirms every exception in the preferences, or all but some. The caller saves the preferences: {@see \e_pref::save()}.
	 *
	 * @param MembersOnlyException[] $except
	 * @return void
	 */
	public function confirm(array $except = array())
	{
		if(!is_array($this->config->get(self::PREF, array())))
		{
			$this->config->set(self::PREF, array());
		}

		foreach(array_diff(array_map(array(__CLASS__, 'idOf'), $this->unconfirmed()), array_map(array(__CLASS__, 'idOf'), $except)) as $id)
		{
			$this->config->setPref(self::PREF.'/'.$id, array('while' => '', 'until' => 0, 'by' => (int) USERID, 'at' => time()));
		}
	}

	/**
	 * @return MembersOnlyException[]
	 */
	private function unconfirmed()
	{
		$confirmed = (array) $this->config->get(self::PREF);

		return array_values(array_filter(MembersOnlyException::configured(), function(MembersOnlyException $exception) use ($confirmed)
		{
			return self::opensLess($exception) && !isset($confirmed[self::idOf($exception)]);
		}));
	}

	/**
	 * @param MembersOnlyException $exception
	 * @return string
	 */
	private static function idOf(MembersOnlyException $exception)
	{
		return 'members-only-exception-'.md5($exception->getText());
	}

	/**
	 * @param MembersOnlyException $exception
	 * @return bool false for one that names a script, a folder, a full address, a whole name, or addresses that a part of the site answers
	 */
	private static function opensLess(MembersOnlyException $exception)
	{
		$path = $exception->getPath();

		if($exception->opensSite() || $exception->opensFrontPage() || $path === '')
		{
			return !$exception->opensSite();
		}

		if($exception->getHost() !== '' || substr($path, -4) === '.php' || file_exists(e_BASE.$path) || self::isPartOfAScript($path))
		{
			return false;
		}

		list($name) = explode('/', $path);

		return $name === 'index' || (\e107::getUrl()->router()->retrieveModule($name) === null && !in_array($name, self::namesOfPluginAddresses(), true));
	}

	/**
	 * @param string $path
	 * @return bool whether a script or a plugin's folder has it as whole words, index.php aside: that only opens by its full name
	 */
	private static function isPartOfAScript($path)
	{
		$scripts = array_diff(array_map('basename', (array) glob(e_BASE.'*.php')), array('index.php'));

		foreach((array) glob(e_PLUGIN.'*', GLOB_ONLYDIR) as $folder)
		{
			$scripts[] = \e107::getFolder('plugins').basename($folder).'/';
		}

		return (bool) preg_grep('#(?:^|[/_])'.preg_quote(trim($path, '/'), '#').'(?:[/.]|$)#', $scripts);
	}

	/**
	 * @return string[] the first words of the friendly addresses that the plugins answer, by the names an administrator gave them
	 */
	private static function namesOfPluginAddresses()
	{
		$chosen = \e107::getPref('e_url_alias');
		$chosen = isset($chosen[e_LAN]) && is_array($chosen[e_LAN]) ? $chosen[e_LAN] : array();
		$names = array();

		foreach(array_intersect_key((array) \e107::getUrlConfig(), array_filter((array) \e107::getPref('e_url_list'))) as $plugin => $routes)
		{
			foreach($routes as $key => $route)
			{
				if(!empty($route['sef']))
				{
					$alias = !empty($chosen[$plugin][$key]) ? $chosen[$plugin][$key] : (isset($route['alias']) ? $route['alias'] : '');
					list($names[]) = explode('/', str_replace('{alias}', $alias, $route['sef']));
				}
			}
		}

		return $names;
	}
}
