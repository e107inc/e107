<?php

namespace Test;

/**
 * Core preferences borrowed for the length of one test; keep this in PHP 5.6 syntax.
 */
trait CorePrefs
{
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
	 * Routes a request under $urlConfig and hands back what reached $_GET, with the request's own parameters copied in as index.php copies them.
	 *
	 * @param array $urlConfig module => config location
	 * @param array $query what $_GET holds when routing starts
	 * @param callable $prepare given the request and the router before routing
	 * @param callable|null $dispatch given the request once it is routed, before its parameters are copied into $_GET
	 * @return array whether it routed, the request, $_GET afterwards, and what $prepare returned
	 */
	protected function routeWith(array $urlConfig, array $query, $prepare, $dispatch = null)
	{
		$restoreUrlConfig = $this->withUrlConfig($urlConfig);
		$before = $_GET;
		$legacy = \eFront::isLegacy();
		$_GET = $query;

		try
		{
			$request = new \eRequest();
			$router = \e107::getUrl()->front()->getRouter();
			$prepared = $prepare($request, $router);
			$routed = $router->route($request);
			if($dispatch !== null)
			{
				$dispatch($request);
			}
			$request->populateRequestParams();
			$get = $_GET;
		}
		finally
		{
			$_GET = $before;
			\eFront::isLegacy($legacy);
			$restoreUrlConfig();
		}

		return array($routed, $request, $get, $prepared);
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
			$bind = array('name' => array('value' => $name, 'type' => \PDO::PARAM_STR));

			if($stored === null)
			{
				$query = array('PREPARE' => 'DELETE FROM `'.MPREFIX.'core` WHERE `e107_name` = :name', 'BIND' => $bind);
			}
			else
			{
				$bind['value'] = array('value' => $stored, 'type' => \PDO::PARAM_STR);
				$query = array('PREPARE' => 'UPDATE `'.MPREFIX.'core` SET `e107_value` = :value WHERE `e107_name` = :name', 'BIND' => $bind);
			}

			\e107::getDb()->db_Query($query, null, 'db_Update');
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
		$sql = \e107::getDb();
		$row = $sql->select('core', 'e107_value', 'e107_name = :name', array('name' => $name)) ? $sql->fetch() : array();

		return empty($row) ? null : $row['e107_value'];
	}

	/**
	 * @param string $name the row's e107_name, e.g. 'plugin_pm'
	 * @param string $key
	 * @return mixed one preference as the database holds it, null when the row or the preference is missing
	 */
	protected static function storedPref($name, $key)
	{
		$prefs = \e107::unserialize((string) self::storedPrefsValue($name));

		return isset($prefs[$key]) ? $prefs[$key] : null;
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
		$row = (new \e107\Reflection\ReflectionProperty('e_pref', 'prefid'))->getValue($config);
		$saved = array();
		$stored = array();

		foreach($prefs as $key => $value)
		{
			$saved[$key] = $config->get($key);
			$stored[$key] = self::storedPref($row, $key);
			self::putCorePref($config, $key, $value);
		}

		return static function () use ($config, $row, $saved, $stored)
		{
			$aSaveStoredThem = false;

			foreach($saved as $key => $value)
			{
				$aSaveStoredThem = $aSaveStoredThem || self::storedPref($row, $key) !== $stored[$key];
				self::putCorePref($config, $key, $value);
			}

			if($aSaveStoredThem)
			{
				$config->saveWithoutLog(false, true, false);
			}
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
}
