<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

if (!defined('e107_INIT')) { exit; }

/**
 *
 * @package     e107
 * @category	e107_handlers
 * @author      e107inc
 *
 *	Plugin administration handler
 */


e107::coreLan('plugin', true);


// new in v2.1.5 - optimized for speed.


/**
 *
 */
class e_plugin
{


	protected $_data         = array();
	protected $_ids          = array();
	protected $_installed    = array();
	protected $_addons       = array();
	protected $_plugdir      = null; // the currently loaded plugin

	const CACHETIME  = 120; // 2 hours
	const CACHETAG   = "Meta_plugin";

	/** How many characters of a version the plugin table keeps. */
	const STORED_VERSION_LENGTH = 10;


	protected $_addon_types = array(
		'e_admin',
		'e_bb',
		'e_cron',
		'e_notify',
		'e_linkgen',
		'e_list',

		'e_meta', // @deprecated
		'e_emailprint', /* @deprecated - see e_print */
		'e_print', // new v2.2
		'e_frontpage',
		'e_latest', /* @deprecated  - see e_dashboard */
		'e_status', /* @deprecated  - see e_dashboard */
		'e_menu',
		'e_search',
		'e_shortcode',
		'e_module',
		'e_event',
		'e_comment',
		'e_sql',
		'e_dashboard', // Admin Front-Page addon.
	//	'e_userprofile', @deprecated @see e_user
		'e_header', // loaded in header prior to javascript manager.
		'e_footer', // Loaded in footer prior to javascript manager.
	//	'e_userinfo', @deprecated @see e_user
		'e_tagwords',
		'e_url', // simple mod-rewrite.
		'e_mailout',
		'e_sitelink', // sitelinks generator.
		'e_tohtml', /* @deprecated  - use e_parse */
		'e_featurebox',
		'e_parse',
		'e_print',  // new v2.3.1
		'e_related',
		'e_rss',
		'e_upload',
		'e_user',
		'e_library', // For third-party libraries are defined by plugins/themes.
		'e_gsitemap',
		'e_output', //hook into all pages at the end (after closing </html>)
	);

	/**
	 * Folder names of every plugin in the repository; what a release package leaves out does not change it.
	 * Single source of truth, also used by e107plugin::$core_plugins.
	 */
	const CORE_PLUGINS = array(
		"_blank","admin_menu","alt_auth","banner","blogcalendar_menu",
		"chatbox_menu", "comment_menu",
		"contact", "download", "faqs", "featurebox", "forum","gallery",
		"gsitemap", "hero", "import", "linkwords", "list_new",  "login_menu",
		"navigation", "newforumposts_main", "news", "newsfeed",
		"newsletter","online", "page", "pm","poll",
		"rss_menu","search_menu","signin","siteinfo", "social", "tagcloud", "tinymce4",
		"user"
	);

	protected $_core_plugins = self::CORE_PLUGINS;



	private $_accepted_categories = array('settings'=>EPL_ADLAN_147, 'users'=>EPL_ADLAN_148, 'content'=>EPL_ADLAN_149,'tools'=> EPL_ADLAN_150, 'manage'=>EPL_ADLAN_151,'misc'=> EPL_ADLAN_152, 'menu'=>EPL_ADLAN_153, 'about'=> EPL_ADLAN_154);

	function __construct()
	{

		$this->_init();

		if(empty($this->_ids) )
		{
		//	e107::getDebug()->log("Running e_plugin::_initIDs()");
		//	e107::getDebug()->log(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
			$this->_initIDs();
		}

	}

		/**
	 * Load specified plugin data.
	 * @param string $plugdir
	 * @return e_plugin
	 */
	public function load($plugdir)
	{
		$this->_plugdir = (string) $plugdir;

		return $this;
	}

	/**
	 * @return array
	 */
	public function getCategoryList()
	{
		return $this->_accepted_categories;
	}

	/**
	 * @return int[]|string[]
	 */
	public function getDetected()
	{
		if(empty($this->_data))
		{

		}
		return array_keys($this->_data);
	}

	/**
	 * @param mixed $folder
	 * @return bool whether the last scan of the plugin directory found a plugin in the folder of this name
	 */
	public function isDetected($folder)
	{
		return is_scalar($folder) && in_array((string) $folder, array_map('strval', $this->getDetected()), true);
	}

	/**
	 * @return string[]
	 */
	public function getCorePluginList()
	{
		return $this->_core_plugins;
	}

	/**
	 * @return $this
	 */
	public function clearCache()
	{
		$this->_installed = array();
		$this->_addons = array();
		e107::setRegistry('core/e107/addons/e_url');
		e107\Language\GlobalLanguageList::invalidate();

		$this->_init(true);
		$this->_initIDs();
		return $this;
	}

	/**
	 * @return array|false[]|string[]
	 */
	public function getInstalledWysiwygEditors()
	{
		$result = array();

		foreach(array_keys($this->_installed) as $k)
		{
			$pl = new e_plugin();
			$pl->load($k);
			$keys = $pl->getKeywords();
			// check the keywords
			if (is_array($keys) && in_array('wysiwyg', $keys['word']))
			{
				if (in_array('default', $keys['word']))
				{
					// add "default" editor to the beginning of the array
					$result = array_merge(array($k => $pl->getName()), $result);
				}
				else
				{
					// add all "wysiwyg" editors to the array
					$result[$k] = $pl->getName();
				}
			}

		}
		return $result;
	}

	/**
	 * @return array
	 */
	public function getInstalled()
	{
		return $this->_installed;
	}

	/**
	 * @return false|mixed
	 */
	public function getId()
	{
		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
		}

		if(isset($this->_ids[$this->_plugdir]))
		{
			return $this->_ids[$this->_plugdir];
		}

		return false;
	}


	/**
	 * @return false|mixed
	 */
	public function getCompat()
	{

		if(isset($this->_data[$this->_plugdir]['@attributes']['compatibility']))
		{
			return $this->_data[$this->_plugdir]['@attributes']['compatibility'];
		}

		return false;
	}

	/**
	 * @return bool
	 */
	public function getInstallRequired()
	{

		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
		}

		return self::isInstallRequired(varset($this->_data[$this->_plugdir], array()));
	}

	/**
	 * Whether plugin metadata, as parsed from a plugin.xml or plugin.php, asks for the plugin to be installed before it is used.
	 *
	 * @param array $meta the parsed metadata, with the root element's attributes under '@attributes'
	 * @return bool
	 */
	public static function isInstallRequired(array $meta)
	{
		return isset($meta['@attributes']['installRequired']) && $meta['@attributes']['installRequired'] !== 'false';
	}


	/**
	 * @return false|mixed
	 */
	public function getVersion()
	{
		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
		}

		if(isset($this->_data[$this->_plugdir]['@attributes']['version']))
		{
			return $this->_data[$this->_plugdir]['@attributes']['version'];
		}

		return false;
	}

	/**
	 * Asks about the plugin last passed to {@see e_plugin::load()}.
	 *
	 * @param string $installed the version the site has stored for the plugin
	 * @return bool whether the plugin's files have a higher one, or the same number with another suffix
	 */
	public function isUpdateFor($installed)
	{
		list($installedNumber, $installedSuffix) = $this->splitVersion($installed);
		list($number, $suffix) = $this->splitVersion($this->getVersion());

		$order = version_compare($installedNumber, $number);

		return $order < 0 || ($order === 0 && $installedSuffix !== $suffix);
	}

	/**
	 * @param string $version
	 * @return string[] the number and what follows it, e.g. 1.0 and -beta
	 */
	private function splitVersion($version)
	{
		$version = $this->_fixVersion($version);
		$length = strspn($version, '0123456789.');

		return array(rtrim((string) substr($version, 0, $length), '.'), trim((string) substr($version, $length)));
	}

	/**
	 * @param string $path
	 * @param string $version from the plugin table, which keeps the first {@see e_plugin::STORED_VERSION_LENGTH} characters
	 * @param string $setting the same plugin's entry in plug_installed, which keeps them all
	 * @return string the installed version, read like the one in the plugin's files
	 */
	private function storedVersion($path, $version, $setting)
	{
		if(strlen($version) === self::STORED_VERSION_LENGTH && strpos((string) $setting, $version) === 0)
		{
			$version = $setting;
		}

		return $this->_fixVersion($version, !empty($this->_data[$path]['legacy']));
	}

	/**
	 * @return false|mixed
	 */
	public function getDate()
	{
		if(isset($this->_data[$this->_plugdir]['@attributes']['date']))
		{
			return $this->_data[$this->_plugdir]['@attributes']['date'];
		}

		return false;
	}


	/**
	 * @param $type
	 * @return false|mixed
	 */
	public function getAuthor($type='name')
	{
		if(!isset($this->_data[$this->_plugdir]['author']['@attributes'][$type]))
		{
			return false;
		}

		return $this->_data[$this->_plugdir]['author']['@attributes'][$type];

	}


	/**
	 * @return false|string
	 */
	public function getCategory()
	{
		if(!isset($this->_data[$this->_plugdir]['category']))
		{
			return false;
		}

		return (string) $this->_data[$this->_plugdir]['category'];

	}

	/**
	 * @return false|mixed
	 */
	public function getKeywords()
	{
		if(!isset($this->_data[$this->_plugdir]['keywords']))
		{
			return false;
		}

		return $this->_data[$this->_plugdir]['keywords'];

	}


	/**
	 * @return false|mixed
	 */
	public function getDescription()
	{
		if(!isset($this->_data[$this->_plugdir]['description']['@value']))
		{
			return false;
		}

		return $this->_data[$this->_plugdir]['description']['@value'];

	}


	/**
	 * @param $size
	 * @param $opt
	 * @return mixed|string|null
	 */
	public function getIcon($size = 16, $opt='')
	{
		if(!isset($this->_data[$this->_plugdir]))
		{
			return null;
		}

		$link = varset($this->_data[$this->_plugdir]['adminLinks']['link'][0]['@attributes']);

		$k = array(16 => 'iconSmall', 24 => 'icon', 32 => 'icon', 128=>'icon128');
		$def = array(16 => defset('E_16_PLUGIN'), 24 => defset('E_24_PLUGIN'), 32 => defset('E_32_PLUGIN'));

		$key = $k[$size];

		if(empty($link[$key]))
		{
			return $def[$size];
		}

		$caption = $this->getName();

		if($opt === 'path')
		{
			return e107::getParser()->createConstants(e_PLUGIN_ABS.$this->_plugdir.'/'.$link[$key], 2);
		}

		return "<img src='".e_PLUGIN.$this->_plugdir.'/'.$link[$key] ."' alt=\"".$caption."\"  class='icon S".$size."'  />";
	}


	/**
	 * @return array|false|string|string[]
	 */
	public function getAdminCaption()
	{
		$att = $this->_data[$this->_plugdir]['adminLinks']['link'][0]['@attributes'];

		if(empty($att['description']))
		{
			return false;
		}

		return str_replace("'", '', e107::getParser()->toHTML($att['description'], FALSE, 'defs, emotes_off'));

	}


	/**
	 * @return false|string
	 */
	public function getAdminUrl()
	{
		if(!empty($this->_data[$this->_plugdir]['administration']['configFile']))
		{
			return e_PLUGIN_ABS.$this->_plugdir.'/'.$this->_data[$this->_plugdir]['administration']['configFile'];
		}

		return false;

	}


	/**
	 * Check if the current plugin is a legacy plugin which doesn't use plugin.xml
	 * @return mixed
	 */
	public function isLegacy()
	{
		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
		}

		return varset($this->_data[$this->_plugdir]['legacy']);
	}


	/**
	 * Check if the current plugin has a global lan file
	 * @return mixed
	 */
	public function hasLanGlobal()
	{
		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
			return null;
		}

		return isset($this->_data[$this->_plugdir]['lan']) ? $this->_data[$this->_plugdir]['lan'] : false;
	}


	/**
	 * @param $plug
	 * @param $version
	 * @return $this
	 */
	function setInstalled($plug, $version)
	{
		$this->_installed[$plug] = $this->_fixVersion($version);

		return $this;
	}





	/**
	 * Check if the currently loaded plugin is installed
	 * @return bool
	 */
	public function isInstalled()
	{
		if(empty($this->_plugdir))
		{
			e107::getDebug()->log("\$this->_plugdir is empty ".__FILE__." ". __CLASS__ ."::".__METHOD__);
		}

		return array_key_exists($this->_plugdir, $this->_installed);
	}


	/**
	 * Check if the currently loaded plugin's addon has errors.
	 * @param string e_xxxx addon
	 * @return int|array
	 */
	public function getAddonErrors($e_xxx)
	{

		if(substr($e_xxx, -3) === '.sc')
		{
			$filename =  $e_xxx;
			$sc = true;
		}
		else
		{
			$filename =   $e_xxx.".php";
			$sc = false;
		}

		if (is_readable(e_PLUGIN.$this->_plugdir."/".$filename))
		{
			$content = file_get_contents(e_PLUGIN.$this->_plugdir."/".$filename);
		}
		else
		{
			return 2;
		}

		if(substr($e_xxx, - 4, 4) == '_sql')
		{

			if(strpos($content,'INSERT INTO')!==false)
			{
				return array('type'=> 'error', 'msg'=>"INSERT sql commands are not permitted here. Use a ".$this->_plugdir."_setup.php file instead.");
			}
			else
			{
				return 0;
			}
		}

		// Generic markup check
		if ($sc === false && !$this->isValidAddonMarkup($content))
		{
			return 1;
		}


		if($e_xxx == 'e_meta' && strpos($content,'<script')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Contains script tags. Use e_header.php with the e107::js() function instead.");
		}


		if($e_xxx == 'e_latest' && strpos($content,'<div')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Using deprecated method. See e_latest.php in the forum plugin for an example.");
		}

		if($e_xxx == 'e_status' && strpos($content,'<div')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Using deprecated method. See e_status.php in the forum plugin for an example.");
		}


		return 0;


	}

	/**
	 * @param $content
	 * @return bool
	 */
	public function isValidAddonMarkup($content='')
    {
       if ((strpos($content, '<' . '?php') !== 0))
       {
            return false;
       }

      if ((substr($content, -2, 2) != '?'.'>') && (strrpos(substr($content, -20, 20), '?'.'>') !== false))
      {
			return false;
      }


      return true;

    }


	/**
	 * @return array|false
	 */
	public function getUpgradableList()
	{
		$needed = array();

		foreach($this->_installed as $path=>$curVal)
		{

			$version = $this->load($path)->getVersion();

			if($this->isUpdateFor($curVal)) // check pref version against file version.
			{
			    e107::getDebug()->log($curVal."  vs  ".$version);
				$needed[$path] = $version;
			}

		}

		return !empty($needed) ? $needed : false;
	}


	/**
	 * @return void|null
	 */
	private function _initIDs()
	{
		$sql = e107::getDb();
		$cfg = e107::getConfig();

		$pref = $cfg->get('plug_installed');
		$detected = $this->getDetected();

		$toRemove = array();

		$save = false;
		$rows = $sql->createQueryBuilder()
			->select('*')->from('plugin')
			->where('plugin_id', '!=', 0)
			->orderBy('plugin_path')
			->fetchAll();
		if ($rows)
		{

			foreach($rows as $row)
			{

				$path = $row['plugin_path'];

				if(!empty($detected) && !in_array($path,$detected))
				{
					$toRemove[] = (int) $row['plugin_id'];
					continue;
				}


				$this->_ids[$path] = (int) $row['plugin_id'];

				if(!empty($row['plugin_installflag']) )
				{
					$this->_installed[$path] = $this->storedVersion($path, $row['plugin_version'], varset($pref[$path], ''));

					if(!isset($pref[$path]))
					{
						$cfg->setPref('plug_installed/'.$path, $row['plugin_version']);
						e107::getLog()->addDebug($path)->save("plug_installed pref updated");
						$save = true;
					}
				}

				$this->_addons[$path] = !empty($row['plugin_addons']) ? explode(',',$row['plugin_addons']) : null;// $path;
			}

			if($save)
			{
				$cfg->save(false,true,false);
			}
		}


		$runUpdate = false;

		if(!empty($toRemove))
		{
			$runUpdate = true;
			$delList = implode(",", $toRemove);

			if($sql->createQueryBuilder()->delete('plugin')->whereIn('plugin_id', $toRemove)->execute())
			{
				e107::getLog()->addDebug("Deleted missing plugins with id(s): ".$delList)->save("Plugin Table Updated");
				// e107::getDebug()->log("Deleted missing plugins with id(s): ".$delList);
			}
		}


        if(defset('e_PAGE') == 'e107_update.php')
        {
            return null;
        }


		foreach($detected as $path) // add a missing plugin to the database table.
		{

			if(!isset($this->_ids[$path]) && !empty($this->_data[$path]['@attributes']))
			{
				$this->load($path);
				$row = $this->getFields();

//var_dump($row);
				if(!$id = $sql->createQueryBuilder()->insert('plugin')->insertGetId($row))
				{
					e107::getDebug()->log("Unable to insert plugin data into table".print_a($row,true));
					e107::getLog()->addDebug("Unable to insert plugin data into table".print_a($row,true))->save("plug_installed pref updated");
				}
				else
				{
					$this->_ids[$path] = (int) $id;
					$this->_addons[$path] = !empty($row['plugin_addons']) ? explode(',',$row['plugin_addons']) : null;
					$runUpdate = true;

					e107::getDebug()->log("Inserting plugin data into table".print_a($row,true));
					e107::getLog()->addArray($row)->save("Plugin Table Entry Added");

					if($row['plugin_installflag'] == 1)
					{
						e107::getConfig()->setPref('plug_installed/'.$path, $row['plugin_version'])->save(false,true,false);
					}

				}

			}

		}

		if($runUpdate === true) // clearCache
		{
			$this->_init(true);

		}


	}

	/**
	 * @param $currentStatus
	 * @return array
	 */
	public function getFields($currentStatus = false)
	{
		/*if(!isset($this->_data[$this->_plugdir]['@attributes']['name']))
		{
			return false;
		}*/


		$ret = array(
			 'plugin_name'          => $this->getName('db'),
			 'plugin_version'       => $this->getVersion(),
			 'plugin_path'          => $this->_plugdir,
			 'plugin_installflag'   => ($this->getInstallRequired() === true) ? 0 : 1,
			 'plugin_addons'        => $this->getAddons(),
			 'plugin_category'      => $this->getCategory()
		);

		if($currentStatus)
		{
			$ret['plugin_installflag'] = (int) $this->isInstalled();
			$ret['plugin_id'] = $this->getId();
		}

		return $ret;

	}


	/**
	 *Returns a list of addons available for the currently loaded plugin.
	 * @return string  (comma separated)
	 */
	public function getAddons()
	{

		$allFiles = isset($this->_data[$this->_plugdir]) ? $this->_data[$this->_plugdir]['files']: array();

		$addons = array();

		foreach($this->_addon_types as $ad)
		{
			$file = $ad.".php";

			if(in_array($file,$allFiles))
			{
				$addons[] = $ad;
			}

		}

		foreach($allFiles as $file)
		{

			if(substr($file, -8) === "_sql.php")
			{
				$addons[] = str_replace(".php", '', $file);
			}

			if(substr($file, -3) === ".bb")
			{
				$addons[] = $file;
			}


			if(substr($file, -3) === ".sc")
			{
				$addons[] = $file;
			}

			if(preg_match('/^bb_(.*)\.php$/',$file))
			{
				$addons[] = $file;
			}

		}

		if(!empty($this->_data[$this->_plugdir]['shortcodes']))
		{
			foreach($this->_data[$this->_plugdir]['shortcodes'] as $val)
			{
				$addons[] = 'sc_'.$val;
			}

		}



		return implode(',', $addons);


	}


	/**
	 * @param $force
	 * @return bool|null
	 */
	private function _init($force=false)
	{

		$cacheTag = self::CACHETAG;

		if(($force === false) && $tmp = e107::getCache()->retrieve($cacheTag, self::CACHETIME, true, true))
		{
			$this->_data = e107::unserialize($tmp);

			if(empty($this->_data))
			{
				trigger_error(__FILE__.' '.__METHOD__.' plugin cache failed to load.', E_USER_WARNING);
			}
			else
			{
				return true;
			}
		}

		$dirs = scandir(e_PLUGIN);

		$arr = array();

		foreach($dirs as $plugName)
		{
			$ret = null;

			if((htmlentities($plugName) != $plugName) || empty($plugName) || $plugName === '.' || $plugName === '..' || !is_dir(e_PLUGIN.$plugName))
			{
				continue;
			}

			if (file_exists(e_PLUGIN.$plugName.'/plugin.xml'))
			{
				$ret = $this->parse_plugin_xml($plugName);
			}
			elseif (file_exists(e_PLUGIN.$plugName.'/plugin.php'))
			{
				$ret = $this->parse_plugin_php($plugName);
			}

			if(!empty($ret['@attributes']['name'])) // make sure it's a valid plugin.
			{
				$arr[$plugName] = $ret;
			}
		}

		if(empty($arr))
		{
			return false;
		}

		$cacheSet = e107::serialize($arr,'json');

		if(empty($cacheSet))
		{
			$error = json_last_error_msg();
			e107::getMessage()->addDebug("Plugin Cache JSON encoding is failing! (".__METHOD__.") Line: ".__LINE__);
			e107::getMessage()->addDebug("JSON Error: ".$error);
		}

		e107::getCache()->set($cacheTag,$cacheSet,true,true,true);

		$this->_data = $arr;

		return null;
	}


	/**
	 * @return false|mixed
	 */
	public function getMeta()
	{

		if(isset($this->_data[$this->_plugdir]))
		{
			return $this->_data[$this->_plugdir];
		}

		return false;
	}


	/**
	 * @param $mode
	 * @return false|mixed|string
	 */
	public function getName($mode=null)
	{
		if(!empty($this->_data[$this->_plugdir]['@attributes']['lan']))
		{
			if($mode === 'db')
			{
				return $this->_data[$this->_plugdir]['@attributes']['lan'];
			}
			elseif(defined(	$this->_data[$this->_plugdir]['@attributes']['lan']))
			{
				return constant($this->_data[$this->_plugdir]['@attributes']['lan']);
			}
		}

		if(isset($this->_data[$this->_plugdir]['@attributes']['name']))
		{
			return ($mode === 'db') ? $this->_data[$this->_plugdir]['@attributes']['name'] : e107::getParser()->toHTML($this->_data[$this->_plugdir]['@attributes']['name'],FALSE,"defs, emotes_off");
		}

		return false;

	}


	/**
	 * @param string $plugName plugin folder name
	 * @return array|false
	 */
	private function parse_plugin_xml($plugName)
	{
		// $tp = e107::getParser();
		//	loadLanFiles($plugName, 'admin');					// Look for LAN files on default paths
		$xml = e107::getXml();
		$mes = e107::getMessage();




		//	$xml->setOptArrayTags('extendedField,userclass,menuLink,commentID'); // always arrays for these tags.
		//	$xml->setOptStringTags('install,uninstall,upgrade');
	//	if(null === $where) $where = 'plugin.xml';

		$where = 'plugin.xml';
		$ret = $xml->loadXMLfile(e_PLUGIN.$plugName.'/'.$where, 'advanced');

		if ($ret === FALSE)
		{
			$mes->addError("Error reading {$plugName}/plugin.xml");
			return FALSE;
		}



		$ret['folder'] = $plugName; // remove the need for <folder> tag in plugin.xml.
		$ret['category'] = (isset($ret['category'])) ? $this->checkCategory($ret['category']) : "misc";
		$ret['files'] = preg_grep('/^([^.])/', scandir(e_PLUGIN.$plugName,SCANDIR_SORT_ASCENDING));
		$ret['lan'] = $this->_detectLanGlobal($plugName);


		$ret['@attributes']['version'] = $this->_fixVersion($ret['@attributes']['version']);
		$ret['@attributes']['compatibility'] = $this->_fixCompat($ret['@attributes']['compatibility']);

		if(varset($ret['description']))
		{
			if (is_array($ret['description']))
			{
				if (isset($ret['description']['@attributes']['lan']) && defined($ret['description']['@attributes']['lan']))
				{
					// Pick up the language-specific description if it exists.
					$ret['description']['@value'] = constant($ret['description']['@attributes']['lan']);
				}
			}
			else
			{
				$diz = $ret['description'];
				unset($ret['description']);

				$ret['description']['@value'] = $diz;
			}
		}


		 // Very useful debug code.to compare plugin.php vs plugin.xml
		/*
		 $testplug = 'forum';
		 if($plugName == $testplug)
		 {
		 $plug_vars1 = $ret;
		 $this->parse_plugin_php($testplug);
		 $plug_vars2 = $ret;
		 ksort($plug_vars2);
		 ksort($plug_vars1);
		 echo "<table>
		 <tr><td><h1>PHP</h1></td><td><h1>XML</h1></td></tr>
		 <tr><td style='border-right:1px solid black'>";
		 print_a($plug_vars2);
		 echo "</td><td>";
		 print_a($plug_vars1);
		 echo "</table>";
		 }
		*/


		// TODO search for $ret['adminLinks']['link'][0]['@attributes']['primary']==true.
		$ret['administration']['icon'] = varset($ret['adminLinks']['link'][0]['@attributes']['icon']);
		$ret['administration']['caption'] = varset($ret['adminLinks']['link'][0]['@attributes']['description']);
		$ret['administration']['iconSmall'] = varset($ret['adminLinks']['link'][0]['@attributes']['iconSmall']);
		$ret['administration']['configFile'] = varset($ret['adminLinks']['link'][0]['@attributes']['url']);
		$ret['legacy'] = false;

		if (is_dir(e_PLUGIN.$plugName."/shortcodes/single/"))
		{
			$ret['shortcodes'] = preg_grep('/^([^.])/', scandir(e_PLUGIN.$plugName,SCANDIR_SORT_ASCENDING));
		}


		return $ret;

	}


	/**
	 * @param $plugName
	 * @return array
	 */
	private function parse_plugin_php($plugName)
	{
		$tp = e107::getParser();
		$sql = e107::getDb(); // in case it is used inside plugin.php

		$PLUGINS_FOLDER = '{e_PLUGIN}'; // Could be used in plugin.php file.

		$eplug_conffile     = null;
		$eplug_table_names  = null;
		$eplug_prefs        = null;
		$eplug_module       = null;
		$eplug_userclass    = null;
		$eplug_status       = null;
		$eplug_latest       = null;
		$eplug_icon         = null;
		$eplug_icon_small   = null;
		$eplug_compatible   = null;
		$eplug_version      = null;


		ob_start();
		include(e_PLUGIN.$plugName.'/plugin.php');
		ob_end_clean();
		$ret = array();

		unset($sql);
		unset($PLUGINS_FOLDER);

		$ret['@attributes']['name'] = varset($eplug_name);
		$ret['@attributes']['lan'] = varset($eplug_name);
		$ret['@attributes']['version'] =  $this->_fixVersion($eplug_version, true);
		$ret['@attributes']['date'] = varset($eplug_date);
		$ret['@attributes']['compatibility'] = $this->_fixCompat($eplug_compatible);
		$ret['@attributes']['installRequired'] = ($eplug_conffile || is_array($eplug_table_names) || is_array($eplug_prefs) || $eplug_module || $eplug_userclass || $eplug_status || $eplug_latest) ? 'true' : '';
		$ret['@attributes']['xhtmlcompliant'] = vartrue($eplug_compliant) ? 'true' : '';
		$ret['folder'] = $plugName; // (varset($eplug_folder)) ? $eplug_folder : $plugName;

		$ret['author']['@attributes']['name'] = varset($eplug_author);
		$ret['author']['@attributes']['url'] = varset($eplug_url);
		$ret['author']['@attributes']['email'] = varset($eplug_email);
		$ret['description']['@value'] = varset($eplug_description);
		$ret['description']['@attributes']['lan'] = varset($eplug_description);

		$ret['category'] = !empty($eplug_category) ? $this->checkCategory($eplug_category) : "misc";
		$ret['readme'] = !empty($eplug_readme);

		$ret['menuName'] = varset($eplug_menu_name);


		if (!empty($eplug_prefs) && is_array($eplug_prefs))
		{
			$c = 0;
			foreach($eplug_prefs as $name => $value)
			{
				$ret['mainPrefs']['pref'][$c]['@attributes']['name'] = $name;
				$ret['mainPrefs']['pref'][$c]['@value'] = $value;
				$c++;
			}
		}



		// For BC.
		$ret['administration']['icon'] = $this->_fixPath($eplug_icon,$plugName);
		$ret['administration']['caption'] = varset($eplug_caption);
		$ret['administration']['iconSmall'] = $this->_fixPath($eplug_icon_small,$plugName);
		$ret['administration']['configFile'] = varset($eplug_conffile);



		if(isset($eplug_conffile))
		{
			$ret['adminLinks']['link'][0]['@attributes']['url'] = varset($eplug_conffile);
			$ret['adminLinks']['link'][0]['@attributes']['description'] = LAN_CONFIGURE;
			$ret['adminLinks']['link'][0]['@attributes']['icon'] = $this->_fixPath($eplug_icon,$plugName); // str_replace($plugName."/","",$eplug_icon);
			$ret['adminLinks']['link'][0]['@attributes']['iconSmall'] = $this->_fixPath($eplug_icon_small,$plugName);
			$ret['adminLinks']['link'][0]['@attributes']['primary'] = 'true';
		}
		if(!empty($eplug_link) && isset($eplug_link_name) && isset($eplug_link_url))
		{
			$ret['siteLinks']['link'][0]['@attributes']['url'] = $tp->createConstants($eplug_link_url, 1);
			$ret['siteLinks']['link'][0]['@attributes']['perm'] = varset($eplug_link_perms);
			$ret['siteLinks']['link'][0]['@value'] = varset($eplug_link_name);
		}

		if(!empty($eplug_userclass) && !empty($eplug_userclass_description))
		{
			$ret['userClasses']['class'][0]['@attributes']['name'] = $eplug_userclass;
			$ret['userClasses']['class'][0]['@attributes']['description'] = $eplug_userclass_description;
		}

		$ret['files'] = preg_grep('/^([^.])/', scandir(e_PLUGIN.$plugName,SCANDIR_SORT_ASCENDING));
		$ret['lan'] = $this->_detectLanGlobal($plugName);
		$ret['legacy'] = true;

		return $ret;

	}

	/**
	 * @param $pluginDir
	 * @return false|mixed
	 */
	private function _detectLanGlobal($pluginDir)
	{
		$path_a = e_PLUGIN.$pluginDir."/languages/English_global.php"; // always check for English so we have a fall-back
		$path_b = e_PLUGIN.$pluginDir."/languages/English/English_global.php";

		if(file_exists($path_a) || file_exists($path_b))
		{
			return $pluginDir;
		}

		return false;
	}


	/**
	 * @param $ver
	 * @param $legacy
	 * @return array|string|string[]|null
	 */
	private function _fixVersion($ver, $legacy=false)
	{

		if(empty($ver))
		{
			return '';
		}

		$ver = str_replace('e107','',$ver);

        $regex = ($legacy === true) ? '/([^\d\.ab])/' : '/^[^\d.]+/';

		return preg_replace($regex,'',$ver); // eg. 2.0.1b okay for BC plugin.


	}

	/**
	 * @param $ver
	 * @return array|string|string[]
	 */
	private function _fixCompat($ver)
	{
		$ver = preg_replace('/[^\d.]/', '', $this->_fixVersion($ver));
		$ver = str_replace('0.8','2.0',$ver);
		if($ver == 7 || intval($ver) < 1)
		{
			$ver = "1.0";
		}

		return $ver;
	}


	/**
	 * @param $path
	 * @param $plugName
	 * @return array|string|string[]
	 */
	private function _fixPath($path, $plugName)
	{
		$pathFilter = array(
			e_PLUGIN.$plugName.'/',
			$plugName."/"

		);

		return str_replace($pathFilter,'', (string) $path);
	}


	/**
	 * @param $cat
	 * @return mixed|string
	 */
	private function checkCategory($cat)
	{
		$okayCats = array_keys($this->_accepted_categories);

		if (!empty($cat) && in_array($cat, $okayCats))
		{
			return $cat;
		}
		else
		{
			return 'misc';
		}
	}


	/**
	 * @return void
	 */
	public function buildAddonPrefLists()
	{
		$core = e107::getConfig('core');

		$urlsBefore = $core->get('e_url_list', array()); // get URL settings to be restored after.

		foreach ($this->_addon_types as $var) // clear all existing prefs.
		{
			$core->update($var.'_list', "");
		}

		// reset
		$core->set('bbcode_list', array())
			 ->set('shortcode_legacy_list', array())
			 ->set('shortcode_list', array())
			 ->set('wysiwyg_list', array());

		$paths = $this->getDetected();

		/**
		 * Prevent this method from wiping out the variable that is tracking
		 * the currently loaded plugin by moving the currently loaded plugin to
		 * the end of the iterated array.
		 * @see https://github.com/e107inc/e107/issues/3531
		 * @see https://github.com/e107inc/e107-test/issues/9
		 */
		$paths = array_diff($paths, [$this->_plugdir]);
		$paths[] = $this->_plugdir;

		foreach($paths as $path)
		{

			$this->load($path);

			$is_installed = $this->isInstalled();
			$tmp = explode(",", $this->getAddons());


			if ($is_installed)
			{
				foreach ($tmp as $val)
				{
					if (strpos($val, 'e_') === 0)
					{
						$core->setPref($val.'_list/'.$path, $path);
					}
				}
			}

				// search for .bb and .sc files.
			$scl_array = array();
			$sc_array = array();
			$bb_array = array();
		//	$sql_array = array();

			foreach ($tmp as $adds)
			{
				// legacy shortcodes - plugin root *.sc files
				if (substr($adds, -3) === ".sc")
				{
					$sc_name = (string) substr($adds, 0, -3); // remove the .sc
					if ($is_installed)
					{
						$scl_array[$sc_name] = "0"; // default userclass = e_UC_PUBLIC
					}
					else
					{
						$scl_array[$sc_name] = e_UC_NOBODY; // register shortcode, but disable it
					}
				}
				// new shortcodes location - shortcodes/single/*.php
				elseif (strpos($adds, "sc_") === 0)
				{
					$sc_name = (string) substr((string) substr($adds, 3), 0, -4); // remove the sc_ and .php

					if ($is_installed)
					{
						$sc_array[$sc_name] = "0"; // default userclass = e_UC_PUBLIC
					}
					else
					{
						$sc_array[$sc_name] = e_UC_NOBODY; // register shortcode, but disable it
					}
				}

				if($is_installed)
				{
					// simple bbcode
					if(substr($adds,-3) == ".bb")
					{
						$bb_name = (string) substr($adds, 0,-3); // remove the .bb
                    	$bb_array[$bb_name] = "0"; // default userclass.
					}
					// bbcode class
					elseif(strpos($adds, "bb_") === 0 && substr($adds, -4) == ".php")
					{
						$bb_name = (string) substr($adds, 0,-4); // remove the .php
						$bb_name = (string) substr($bb_name, 3);
                    	$bb_array[$bb_name] = "0"; // TODO - instance and getPermissions() method
					}
				}

					if ($is_installed && (substr($adds, -4) == "_sql"))
					{
						$core->setPref('e_sql_list/'.$path, $adds);
					}
				}

				// Build Bbcode list (will be empty if plugin not installed)
				if (count($bb_array) > 0)
				{
					ksort($bb_array);
					$core->setPref('bbcode_list/'.$path, $bb_array);
				}

				// Build shortcode list - do if uninstalled as well
				if (count($scl_array) > 0)
				{
					ksort($scl_array);
					$core->setPref('shortcode_legacy_list/'.$path, $scl_array);
				}

				if (count($sc_array) > 0)
				{
					ksort($sc_array);
					$core->setPref('shortcode_list/'.$path, $sc_array);
				}
			}

		// Restore e_url settings
		$urlsAfter = $core->get('e_url_list', array());
		foreach($urlsAfter as $k=>$v)
		{
			if(isset($urlsBefore[$k]))
			{
				$core->setPref('e_url_list/'.$k, $urlsBefore[$k]);
			}
		}

		$editors = $this->getInstalledWysiwygEditors();
		$core->setPref('wysiwyg_list',$editors);

		$core->save(false, true, false);

	}





}



/**
 * @outdated in part. To eventually be replaced with e_plugin above.
 */
class e107plugin
{
	// Reserved Addon names.
	var $plugin_addons = array(
		'e_admin',
		'e_bb',
		'e_cron',
		'e_notify',
		'e_linkgen',
		'e_list',
		
		'e_meta', // @Deprecated 
		'e_emailprint',
		'e_print', // new v2.2
		'e_frontpage',
		'e_latest', /* @deprecated  - see e_dashboard */
		'e_status', /* @deprecated  - see e_dashboard */
		'e_menu',
		'e_search',
		'e_shortcode',
		'e_module',
		'e_event',
		'e_comment',
		'e_sql',
		'e_dashboard', // Admin Front-Page addon. 
	//	'e_userprofile', @deprecated @see e_user
		'e_header', // loaded in header prior to javascript manager. 
		'e_footer', // Loaded in footer prior to javascript manager. 
	//	'e_userinfo', @deprecated @see e_user
		'e_tagwords',
		'e_url', // simple mod-rewrite. 
		'e_mailout',
		'e_sitelink', // sitelinks generator. 
		'e_tohtml', /* @deprecated  - use e_parse */
		'e_featurebox',
		'e_parse',
		'e_related',
		'e_rss',
		'e_upload',
		'e_user',
		'e_library', // For third-party libraries are defined by plugins/themes.
		'e_gsitemap',
		'e_output', //hook into all pages at the end (after closing </html>)
	);


	/** Deprecated or non-v2.x standards */
	private $plugin_addons_deprecated = array(
		'e_bb',     // @deprecated
		'e_list',
		'e_meta',   // @deprecated
		'e_latest', // @deprecated
		'e_status', // @deprecated
		'e_tagwords',
		'e_sql.php',
		'e_linkgen',
		'e_frontpage',
		'e_tohtml', // @deprecated rename to e_parser ?
		'e_sql',
		'e_emailprint',
	);



	private $plugin_addons_diz = array(
		'e_admin'       => "Add form elements to existing core admin areas.",
		'e_cron'        => "Include your plugin's cron in the 'Scheduled Tasks' admin area.",
		'e_notify'      => "Include your plugin's notification to the Notify admin area.",
		'e_linkgen'     => "Add link generation into the sitelinks area.",
		'e_frontpage'   => "Add your plugin as a frontpage option.",
		'e_menu'        => "Gives your plugin's menu(s) configuration options in the Menu Manager.",
		'e_featurebox'  => "Allow your plugin to generate content for the featurebox plugin.",
		'e_search'      => "Add your plugin to the search page.",
		'e_shortcode'   => "Add a global shortcode which can be used site-wide. (use sparingly)",
		'e_module'      => "Include a file within class2.php (every page of the site).",
		'e_event'       => "Hook into core events and process them with custom functions.",
		'e_comment'     => "Override the core commenting system.",
		'e_dashboard'   => "Add something to the default admin dashboard panel.", // Admin Front-Page addon.
		'e_header'      => "Have your plugin include code in the head of every page of the site. eg. css", // loaded in header prior to javascript manager.
		'e_footer'      => "Have your plugin include code in the foot of every page of the site. eg. javascript", // Loaded in footer prior to javascript manager.
		'e_url'         => "Give your plugin search-engine-friendly URLs", // simple mod-rewrite.
		'e_mailout'     => "Allow the mailing engine to use data from your plugin's database tables.",
		'e_sitelink'    => "Create dynamic navigation links for your plugin.", // sitelinks generator.
		'e_related'     => "Allow your plugin to be included in the 'related' links.",
		'e_rss'         => "Give your plugin an rss feed.",
		'e_upload'      => "Use data from your plugin in the user upload form.",
		'e_user'        => "Have your plugin include data on the user-profile page.",
		'e_library'     => "Include a third-party library",
		'e_parse'       => "Hook into e107's text/html parser",
		'e_output'      => "Hook into all pages at the end (after closing </html>)"
	);


	var $disAllowed = array(
		'theme',
		'core'
	);


	protected $core_plugins = e_plugin::CORE_PLUGINS;


	// List of all plugin variables which need to be checked - install required if one or more set and non-empty
	// Deprecated in 0.8 (used in plugin.php only). Probably delete in 0.9
	var $all_eplug_install_variables = array(
		'eplug_link_url',
		'eplug_link',
		'eplug_prefs',
		'eplug_array_pref',
		'eplug_table_names',
		//	'eplug_sc',				// Not used in 0.8 (or later 0.7)
		'eplug_userclass',
		'eplug_module',
		//	'eplug_bb',				// Not used in 0.8 (or later 0.7)
		'eplug_latest',
		'eplug_status',
		'eplug_comment_ids',
		'eplug_conffile',
		'eplug_menu_name'
	);

	// List of all plugin variables involved in an update (not used ATM, but worth 'documenting')
	// Deprecated in 0.8 (used in plugin.php only). Probably delete in 0.9
	var $all_eplug_update_variables = array(
		'upgrade_alter_tables',
		//	'upgrade_add_eplug_sc',				// Not used in 0.8 (or later 0.7)
		//	'upgrade_remove_eplug_sc',			// Not used in 0.8 (or later 0.7)
		//	'upgrade_add_eplug_bb',				// Not used in 0.8 (or later 0.7)
		//	'upgrade_remove_eplug_bb',			// Not used in 0.8 (or later 0.7)
		'upgrade_add_prefs',
		'upgrade_remove_prefs',
		'upgrade_add_array_pref',
		'upgrade_remove_array_pref'
	);

	// List of all 'editable' DB fields ('plugin_id' is an arbitrary reference which is never edited)
	var $all_editable_db_fields = array(
		'plugin_name', // Name of the plugin - language dependent
		'plugin_version', // Version - arbitrary text field
		'plugin_path', // Name of the directory off e_PLUGIN - unique
		'plugin_installflag', // '0' = not installed, '1' = installed
		'plugin_addons', // List of any extras associated with plugin - bbcodes, e_XXX files...
		'plugin_category' // Plugin Category: settings, users, content, management, tools, misc, about
		);

	var $accepted_categories = array('settings', 'users', 'content', 'tools', 'manage', 'misc', 'menu', 'about');

	var $plug_vars;
	var $current_plug;
	var $parsed_plugin  = array();
	var $plugFolder;
	var $plugConfigFile;
	var $unInstallOpts;
	var $module = array();
	private $options = array();
	private $log = array();






	function __construct()
	{
		//$parsed_plugin = array();
	}



	/**
	* Return a list of core plugins. 
	*/
	public function getCorePlugins()
	{
		return $this->core_plugins;	
	}

	/**
	* Return a list of non-core plugins
	*/
	public function getOtherPlugins()
	{
		$allplugs = e107::getFile()->get_dirs(e_PLUGIN);
		
		return array_diff($allplugs,$this->core_plugins);		
	}

	
	/**
	 * Returns an array containing details of all plugins in the plugin table - should normally use e107plugin::update_plugins_table() first to
	 * make sure the table is up to date. (Primarily called from plugin manager to get lists of installed and uninstalled plugins.
	 * @param string $path
	 * @return int|false
	 */
	private function getId($path)
	{
		$sql = e107::getDb();

		$row = $sql->createQueryBuilder()
			->select('plugin_id')->from('plugin')
			->where('plugin_path', (string) $path)
			->setMaxResults(1)
			->fetchRow();
		if ($row)
		{
			return intval($row['plugin_id']);
		}

		return false;
	}
	
	/**
	 * Checks all installed plugins and returns an array of those needing an update. 
	 * @param string $mode  'boolean' for a quick true/false or null for full array returned. 
	 * @return array|bool
	 */
	public function updateRequired($mode=null)
	{
	//	$xml 			= e107::getXml();
		$mes 			= e107::getMessage();	
		$needed 		= array();
		$log 			= e107::getLog();

		if(!$plugVersions = e107::getConfig('core')->get('plug_installed'))
		{
			return FALSE;
		}

		$dbv = e107::getObject('db_verify', null, e_HANDLER."db_verify_class.php");
		$plg = e107::getPlug();

		foreach($plugVersions as $path=>$version)
		{

			$data = $plg->load($path)->getMeta();

			if($plg->isLegacy() === true)
			{
				continue;
			}

			if(!in_array($path, $this->core_plugins)) // check non-core plugins for sql file changes.
			{
				$dbv->errors = array();
				$dbv->compare($path);
					
				if($dbv->errors())
				{
					$mes->addDebug("Plugin Update(s) Required - db structure change [".$path."]");
					$needed[$path] = $data;
				}
			}

			$curVal = $version;
			$fileVal = $plg->getVersion();

			if($ret = $this->execute_function($path, 'upgrade', 'required', array($this, $curVal, $fileVal))) // Check {plugin}_setup.php and run a 'required' method, if true, then update is required.
			{
				$mes->addDebug("Plugin Update(s) Required in ".$path."_setup.php [".$path."]");

				if($mode === 'boolean')
				{
					return TRUE;
				}

				$needed[$path] = $data;
			}

			if($plg->load($path)->isUpdateFor($curVal)) // check pref version against file version.
			{
				$mes->addDebug("Plugin Update(s) Required - different version [".$path."]");

				if($mode === 'boolean')
				{
					return TRUE;
				}

			//	$mes->addDebug("Plugin: <strong>{$path}</strong> requires an update.");

			//	$log->flushMessages();
				$needed[$path] = $data;
			}

		}

		// Display debug and log to file. 
		foreach($needed as $path=>$tmp)
		{
			$log->addDebug("Plugin: <strong>{$path}</strong> requires an update.");
		}	


		if($mode === 'boolean')
		{
			return count($needed) ? true : FALSE;
		}


		return count($needed) ? $needed : FALSE;		
	}



	/**
	 * Check for new plugins, create entry in plugin table and remove deleted plugins
	 * @deprecated by e_plugin::init() some parts might still need to be integrated into the new method.
	 *	@param string $mode = install|upgrade|refresh|uninstall - defines the intent of the call
	 *
	 *	'upgrade' and 'refresh' are very similar in intent, and often take the same actions:
	 *		'upgrade' signals a possible change to the installed list of plugins
	 *		'refresh' validates the stored data for existing plugins, recreating any that has gone missing
	 */
	function update_plugins_table($mode = 'upgrade')
	{
		
		$sql 	= e107::getDb();
		$sql2 	= e107::getDb('sql2');
		$tp 	= e107::getParser();
		$fl 	= e107::getFile();
		$mes 	= e107::getMessage();
		
		$mes->addDebug("Updating plugins Table");
		
		$log = e107::getLog();

		global $mySQLprefix, $menu_pref;
		$pref = e107::getPref();
		

		$sp = FALSE;

		$pluginDBList = array();
		// Read all the plugin DB info into an array to save lots of accesses
		foreach ($sql->createQueryBuilder()->select('*')->from('plugin')->fetchAll() as $row)
		{
			$pluginDBList[$row['plugin_path']] = $row;
			$pluginDBList[$row['plugin_path']]['status'] = 'read';
			//	echo "Found plugin: ".$row['plugin_path']." in DB<br />";
		}
		e107::getDebug()->logTime('Start Scanning Plugin Files');
		$plugList = $fl->get_files(e_PLUGIN, "^plugin\.(php|xml)$", "standard", 1);
		$pluginList = [];

		foreach ($plugList as $num => $val) // Remove Duplicates caused by having both plugin.php AND plugin.xml.
		{
			$key = basename($val['path']);
			$pluginList[$key] = $val;
		}

		e107::getDebug()->logTime('After Scanning Plugin Files');
		$p_installed = e107::getPref('plug_installed', array()); // load preference;
		$mes = e107::getMessage();

		foreach ($pluginList as $p)
		{
			$p['path'] = (string) substr(str_replace(e_PLUGIN, "", $p['path']), 0, -1);
			$plugin_path = $p['path'];

			if (strpos($plugin_path, 'e107_') !== FALSE)
			{
				$mes->addWarning("Folder error: <i>{$p['path']}</i>.  'e107_' is not permitted within plugin folder names.");
				continue;
			}

			if(in_array($plugin_path, $this->disAllowed))
			{
				$mes->addWarning("Folder error: <i>{$p['path']}</i> is not permitted as an acceptable folder name.");
				continue;	
			}


			$plug['plug_action'] = 'scan'; // Make sure plugin.php knows what we're up to

			if (!$this->parse_plugin($p['path']))
			{
				//parsing of plugin.php/plugin.xml failed.
				$mes->addError("Parsing failed - file format error: {$p['path']}");
				continue; // Carry on and do any others that are OK
			}

			$plug_info = $this->plug_vars;
			$eplug_addons = $this->getAddons($plugin_path);

			//Ensure the plugin path lives in the same folder as is configured in the plugin.php/plugin.xml - no longer relevant. 
			if ($plugin_path == $plug_info['folder'])
			{
				if (array_key_exists($plugin_path, $pluginDBList))
				{ // Update the addons needed by the plugin
					$pluginDBList[$plugin_path]['status'] = 'exists';

						// Check for name (lan) changes
					if (vartrue($plug_info['@attributes']['lan']) && $pluginDBList[$plugin_path]['plugin_name'] != $plug_info['@attributes']['lan'])
					{
						// print_a($plug_info);
						$pluginDBList[$plugin_path]['status'] = 'update';
						$pluginDBList[$plugin_path]['plugin_name'] = $plug_info['@attributes']['lan'];
						$this->plugFolder = $plugin_path;
						$this->XmlLanguageFiles('upgrade');
					}

					// Reconcile the log language-file list on a folder scan too, not just 'refresh'.
					// XmlLanguageFileCheck() forces an 'uninstall' (removePref) when the plugin is not
					// installed, so a stale lan_log_list entry for an uninstalled plugin is cleared
					// instead of surviving every scan. See https://github.com/e107inc/e107/issues/5709
					if ($mode == 'refresh' || $mode == 'update')
					{
						if ($this->XmlLanguageFileCheck('_log', 'lan_log_list', 'refresh', $pluginDBList[$plugin_path]['plugin_installflag'], FALSE, $plugin_path)) $sp = TRUE;
					}

					// Check for missing plugin_category in plugin table.
					if ($pluginDBList[$plugin_path]['plugin_category'] == '' || $pluginDBList[$plugin_path]['plugin_category'] != $plug_info['category'])
					{
						// print_a($plug_info);
						$pluginDBList[$plugin_path]['status'] = 'update';
						$pluginDBList[$plugin_path]['plugin_category'] = (vartrue($plug_info['category'])) ? $plug_info['category'] : "misc";
					}

					// If plugin not installed, and version number of files changed, update version as well
					if (($pluginDBList[$plugin_path]['plugin_installflag'] == 0) && ($pluginDBList[$plugin_path]['plugin_version'] != $plug_info['@attributes']['version']))
					{ // Update stored version
						$pluginDBList[$plugin_path]['plugin_version'] = $plug_info['@attributes']['version'];
						$pluginDBList[$plugin_path]['status'] = 'update';
					}
					if ($pluginDBList[$plugin_path]['plugin_addons'] != $eplug_addons)
					{ // Update stored addons list
						$pluginDBList[$plugin_path]['plugin_addons'] = $eplug_addons;
						$pluginDBList[$plugin_path]['status'] = 'update';
					}

					if ($pluginDBList[$plugin_path]['plugin_installflag'] == 0) // Plugin not installed - make sure $pref not set

					{
						if (isset($p_installed[$plugin_path]))
						{
							unset($p_installed[$plugin_path]);
							$sp = TRUE;
						}
					}
					else
					{ // Plugin installed - make sure $pref is set
						if (!isset($p_installed[$plugin_path]) || (substr((string) $p_installed[$plugin_path], 0, e_plugin::STORED_VERSION_LENGTH) !== (string) $pluginDBList[$plugin_path]['plugin_version']))
						{ // Update prefs array of installed plugins
							$p_installed[$plugin_path] = $pluginDBList[$plugin_path]['plugin_version'];
							//				  echo "Add: ".$plugin_path."->".$ep_row['plugin_version']."<br />";
							$sp = TRUE;
						}
					}
				}
				else // New plugin - not in table yet, so add it. If no install needed, mark it as 'installed'
				{
					if ($plug_info['@attributes']['name'])
					{					
						$pName = vartrue($plug_info['@attributes']['lan']) ? $plug_info['@attributes']['lan'] : $plug_info['@attributes']['name'] ;

						$_installed = ($plug_info['@attributes']['installRequired'] == 'true' || $plug_info['@attributes']['installRequired'] == 1 ? 0 : 1);


						$pInsert = array(
							'plugin_id' 			=> 0,
							'plugin_name'			=> $tp->toDB($pName, true),
							'plugin_version'		=> $tp->toDB($plug_info['@attributes']['version'], true),
							'plugin_path'			=> $tp->toDB($plugin_path, true),
							'plugin_installflag'	=> $_installed,
							'plugin_addons'			=> $eplug_addons,
							'plugin_category'		=> $this->manage_category($plug_info['category'])
						);

							if (e107::getDb()->createQueryBuilder()->insert('plugin')->insertGetId($pInsert))
							{
								$log->addDebug("Added <b>".$tp->toHTML($pName,false,"defs")."</b> to the plugin table.");
							}
							else
							{
								$log->addDebug("Failed to add ".$tp->toHTML($pName,false,"defs")." to the plugin table.");
							}

							$log->flushMessages("Updated Plugins table");
						}
					}
			}
		//	else
			{ // May be useful that we ignore what will usually be copies/backups of plugins - but don't normally say anything
				//						    echo "Plugin copied to wrong directory. Is in: {$plugin_path} Should be: {$plug_info['folder']}<br /><br />";
			}

			// print_a($plug_info);
		}

		// Now scan the table, updating the DB where needed
		foreach ($pluginDBList as $plug_path => $plug_info)
		{
			if ($plug_info['status'] == 'read')
			{ // In table, not on server - delete it
				$sql->createQueryBuilder()->delete('plugin')->where('plugin_id', (int) $plug_info['plugin_id'])->execute();
				//			echo "Deleted: ".$plug_path."<br />";
				}
			if ($plug_info['status'] == 'update')
			{
				$qb = $sql->createQueryBuilder()->update('plugin');
				foreach ($this->all_editable_db_fields as $p_f)
				{
					// $p_f is from a fixed internal column list (safe identifier);
					// bind the value to prevent injection from parsed plugin data.
					$qb->set($p_f, $plug_info[$p_f]);
				}
				$qb->where('plugin_id', (int) $plug_info['plugin_id'])->execute();
				//			echo "Updated: ".$plug_path."<br />";
				}
		}
		if ($sp/* && vartrue($p_installed)*/)
		{
			e107::getConfig('core')->setPref('plug_installed', $p_installed);
			$this->rebuildUrlConfig();
			e107::getConfig('core')->save(true,false,false);
		}

		e107::getPlug()->clearCache();

		// Triggering system (post) event.
		e107::getEvent()->trigger('system_plugins_table_updated', array(
			'mode' => $mode,
		));
	}

	/**
	 * @param $cat
	 * @return mixed|string
	 */
	private function manage_category($cat)
	{
		$this->log("Running ".__FUNCTION__);
		if (vartrue($cat) && in_array($cat, $this->accepted_categories))
		{
			return $cat;
		}
		else
		{
			return 'misc';
		}
	}

	/**
	 * @param $plugin
	 * @param $function
	 * @return void|null
	 */
	private function manage_icons($plugin = '', $function = '')
	{
		$this->log("Running ".__FUNCTION__);
		if ($plugin == '')
		{
			return null;
		}

		$mes = e107::getMessage();
		$sql = e107::getDb();
		$tp = e107::getParser();
		$med = e107::getMedia();

		if ($function == 'install' || $function == 'upgrade')
		{
			$med->importIcons(e_PLUGIN.$plugin);
			return null;
		}

		if ($function == 'uninstall')
		{
			if (vartrue($this->unInstallOpts['delete_ipool'], FALSE))
			{
				$status = ($med->removePath(e_PLUGIN.$plugin, 'icon')) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
				$mes->add(IMALAN_164, $status);
				$this->log("Deleted Icons from Media-Manager "); // No LANS
			}
			return null;
		}

	}

	/**
	 * @TODO @see https://github.com/e107inc/e107/issues/5295
	 * @param $function
	 * @param $folder
	 * @param $tag
	 * @return array
	 */
	public function XmlAdminIcons($function, $folder, $tag)
	{
		$this->log("Running ".__FUNCTION__);

		$iconTypes = ['icon', 'iconSmall', 'icon128'];
		$ret = [];

		if($function === 'install' || $function === 'update')
		{
			foreach ($tag['link'] as $link)
			{
				$attrib = $link['@attributes'];

				foreach($iconTypes as $key)
				{
					if(!empty($attrib[$key]) && substr_compare($attrib[$key], '.png', -strlen('.png')) === 0)
					{
						$path = e_PLUGIN.$folder."/".$attrib[$key];
						$file = basename($path);

					}

				}

			}
		}

		return $ret;

	}

	/**
	 * Returns details of a plugin from the plugin table from it's ID
	 * @deprecated
	 * @param int|string $id
	 * @return array plugin info
	 */
	static function getPluginRecord($id)
	{

		$path = (!is_numeric($id)) ? $id : false;
		$id = (int)$id;

		if(!empty($path))
		{
		//	$bla = e107::getPlug()->load($path);
			if($tmp = e107::getPlug()->load($path)->getFields(true))
			{
				return $tmp;
			}
		}
		else // log all deprecated calls made using an integer so they can be removed in future.
		{
			$dbgArr = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,3);
			unset($dbgArr[0]);
			trigger_error("Deprecated call to getPluginRecord() using integer.".print_r($dbgArr,true), E_USER_DEPRECATED);
			e107::getLog()->addDebug("Deprecated call to getPluginRecord() using integer.".print_a($dbgArr,true));

		}

		$sql = e107::getDb();
		$getinfo_results = array();


		$qb = $sql->createQueryBuilder()->select('*')->from('plugin')->where('plugin_id', $id);
		if ($path != false)
		{
			$qb->orWhere('plugin_path', $path);
		}

		if ($row = $qb->fetchRow()) {
			$getinfo_results[$id] = $row;
		}

		return $getinfo_results[$id];
	}

	/**
	 * @return void
	 */
	private function setUe()
	{
		if (!isset($this->module['ue']))
		{
			include_once(e_HANDLER.'user_extended_class.php');
			$this->module['ue'] = new e107_user_extended;
		}
	}
	
	/**
	 * User field name, based on its type
	 * @param string $folder plugin folder
	 * @param int $type normalized field type
	 * @param string $name field name
	 * @return string  field name
	 */
	private function ue_field_name($folder, $type, $name)
	{
		if($type == defset('EUF_PREFIELD') || $type == defset('EUF_CATEGORY'))
		{
			return $name; // no plugin_plugname_ prefix
		}
		return 'plugin_'.$folder.'_'.$name;
	}
	
	/**
	 * Normalize type
	 * @param array $attrib parsed from XML user field definitions
	 * @return int type ID
	 */
	private function ue_field_type($attrib)
	{
		$field_type = $attrib['type'];
		$type = defined($field_type) ? constant($field_type) : $field_type;
		if(!is_numeric($type))
		{
			// normalize further
			$this->setUe();
			$type = $this->module['ue']->typeArray[$type];
		}
		return $type;
	}
	
	/**
	 * Type number to type name
	 * @param int $typeId
	 * @return string|int type name
	 */
	private function ue_field_type_name($typeId)
	{
		if(is_numeric($typeId))
		{
			$this->setUe();
			return array_search($typeId, $this->module['ue']->typeArray);
		}
		return $typeId;
	}
	
	/**
	 * Field attributes ($field_attrib array) as they have to be defined in plugin.xml:
	 * name - REQUIRED string
	 * text -  (string|constant name) field label 
	 * type - REQUIRED (constant name) see EUF_* constants in e107_user_extended class
	 * regex - regex validation string
	 * required - 0-not requried, don't show on signup; 1 - required, show on signup; 2-not required, show on signup
	 * allow_hide (0|1) - allow user to hide this field on profile page
	 * read, write, applicable - classes, see e_UC_* defines
	 * values - comma separated values (if required)
	 * default - default value
	 * order - (number)
	 * parent - (string) category name for this field
	 * system - (0|1) - field wont be shown if it's system, NOTE - default value if system is not set is 1!
	 * 
	 * @param string $action - add|remove
	 * @param string $field_name normalized field name (see self::ue_field_name())
	 * @param array $field_attrib
	 * @param string $field_source used for system user fields 
	 *
	 * @return boolean success
	 */
	private function manage_extended_field($action, $field_name, $field_attrib, $field_source = '')
	{
		$this->log("Running ".__FUNCTION__);
		$mes = e107::getMessage();
		$this->setUe();

		$type = $this->ue_field_type($field_attrib);
		$type_name = $this->ue_field_type_name($type);
		
		$mes->addDebug("Extended Field: ".$action.": ".$field_name." : ".$type_name);

		// predefined
		if($type == defset('EUF_PREFIELD'))
		{
			
			$preList = $this->module['ue']->parse_extended_xml(''); // passed value currently not used at all, could be file path in the near future
			if($preList && isset($preList[$field_name]))
			{
				$preField = $preList[$field_name];
				if($preField)
				{
					$field_attrib = array_merge($preField, $field_attrib); // merge
					// predefined type - numeric value, constant or as defined in user_extended_class::typeArray
					$field_attrib['type'] = $type = $this->ue_field_type($preField); // override type
				}
				else 
				{
					return false;
				}
			}
			
		}
		// not allowed for categories
		elseif($type == defset('EUF_CATEGORY'))
		{
			$field_attrib['parent'] = 0;
		}

		if ($action == 'add')
		{
			// system field
			if($field_attrib['system'])
			{
				return $this->module['ue']->user_extended_add_system($field_name, $type, varset($field_attrib['default'], ''), $field_source);
			}
			
			// new - add non-system extended field

			// classes
			$field_attrib['read'] = varset($field_attrib['read'], 'e_UC_MEMBER');
			$field_attrib['write'] = varset($field_attrib['write'], 'e_UC_MEMBER');
			$field_attrib['applicable'] = varset($field_attrib['applicable'], 'e_UC_MEMBER');
			
			// manage parent
			if(!empty($field_attrib['parent']))
			{
				foreach ($this->module['ue']->catDefinitions as $key => $value) 
				{
					if($value['user_extended_struct_name'] == $field_attrib['parent'])
					{
						$field_attrib['parent'] = $key;
						break;
					}
				}
				if(!is_numeric($field_attrib['parent'])) $field_attrib['parent'] = 0;
			} 
			else $field_attrib['parent'] = 0;

			
			// manage required (0, 1, 2)
			if(!isset($field_attrib['required']))
			{
				$field_attrib['required'] = 0;
			}
			
			// manage params
			$field_attrib['parms'] = varset($field_attrib['parms'], '');
			
			// validation and parms
			$include = varset($field_attrib['include_text']);
			$regex = varset($field_attrib['regex']);
			$hide = vartrue($field_attrib['allow_hide']) ? 1 : 0;
			$failmsg = '';
			if($regex || $hide)
			{
				// failmsg only when required
				if($field_attrib['required'] == 1 || $regex)
					$failmsg = vartrue($field_attrib['error']) ? $field_attrib['error'] : 'LAN_UE_FAIL_'.strtoupper($field_name);
				
				$field_attrib['parms'] = $include."^,^".$regex."^,^".$failmsg.'^,^'.$hide;
			}
			
			//var_dump($field_attrib, $field_name, $type);
			$mes->addDebug("Extended Field: ".print_a($field_attrib,true));
			
			$status = $this->module['ue']->user_extended_add(
				$field_name, 
				varset($field_attrib['text'], "LAN_UE_".strtoupper($field_name)), 
				$type, 
				$field_attrib['parms'], 
				varset($field_attrib['values'], ''), 
				varset($field_attrib['default'], ''),
				$field_attrib['required'],
				varset($field_attrib['read'], e_UC_MEMBER),
				varset($field_attrib['write'], e_UC_MEMBER),
				varset($field_attrib['applicable'], e_UC_MEMBER),
				varset($field_attrib['order'], ''),
				$field_attrib['parent']
			);
			
			// db fields handling
			if($status && $type == defset('EUF_DB_FIELD'))
			{
				// handle DB, use original non-modified name value
				$status = !$this->manage_extended_field_sql('add', $field_attrib['name']); // reverse logic - sql method do a error check
			}
			
			// refresh categories - sadly the best way so far... need improvement (inside ue class)
			if($status && $type == defset('EUF_CATEGORY'))
			{
				$cats = $this->module['ue']->user_extended_get_categories(false);
				foreach ($cats as $cat) 
				{
					$this->module['ue']->catDefinitions[$cat['user_extended_struct_id']] = $cat;
				}
			}
			
			return $status;
		}

		if ($action == 'remove')
		{
			//var_dump($field_attrib, $field_name, $type);
			$status = $this->module['ue']->user_extended_remove($field_name, $field_name);
			if($status && $type == defset('EUF_DB_FIELD') && strpos($field_name, 'plugin_') != 0)
			{
				$status = $this->manage_extended_field_sql('remove', $field_attrib['name']);
			}
			
			return $status;
		}

		return false;
	}

	/**
	 * @param $action
	 * @param $field_name
	 * @return bool|void
	 */
	private function manage_extended_field_sql($action, $field_name)
	{
		$this->log("Running ".__FUNCTION__);
		$f = e_CORE.'sql/extended_'.preg_replace('/[^\w]/', '', $field_name).'.php'; // quick security, always good idea
		
		if(!is_readable($f)) return false;
		
		// TODO - taken from user_extended Administration, need to be refined :/
		// FIXME - use sql parse handler
		$error = FALSE;
		$count = 0;

		$sql = e107::getDb();


		if($action == 'add')
		{
			$sql_data = file_get_contents($f);
	
			$search[0] = "CREATE TABLE ";	$replace[0] = "CREATE TABLE ".MPREFIX;
			$search[1] = "INSERT INTO ";	$replace[1] = "INSERT INTO ".MPREFIX;
	
		    preg_match_all("/create(.*?)myisam;/si", $sql_data, $creation);
		    foreach($creation[0] as $tab)
		    {
				// Whole-statement CREATE TABLE DDL read from a trusted core SQL
				// file; no separable values to bind. execute() runs raw SQL.
				$query = str_replace($search,$replace,$tab);
		      	if(!$sql->execute($query))
		      	{
		        	$error = TRUE;
				}
				$count++;
			}

		    preg_match_all("/insert(.*?);/si", $sql_data, $inserts);
			foreach($inserts[0] as $ins)
			{
				// Whole-statement INSERT DDL read from a trusted core SQL file;
				// no separable values to bind. execute() runs raw SQL.
				$qry = str_replace($search,$replace,$ins);
				if(!$sql->execute($qry))
				{
				  	$error = TRUE;
				}
				$count++;
		    }
			
			if(!$count) $error = TRUE;
			
			return $error;
		}
		
		//remove
		if($action == 'remove')
		{
			// executed only if the sql file exists!
			// dropTable() validates the dynamic table name fail-closed and resolves the prefix.
			return $sql->dropTable("user_extended_".$field_name) ? true : false;
		}
	}

	/**
	 * @param $action
	 * @param $class_name
	 * @param $class_description
	 * @return bool|null
	 */
	private function manage_userclass($action, $class_name, $class_description='')
	{
		$this->log("Running ".__FUNCTION__);
		$tp = e107::getParser();
		$sql = e107::getDb();
		$mes = e107::getMessage();
		$userClass = e107::getSingleton('user_class_admin');

		$mes->addDebug("Userclass: ".$action.": ".$class_name." : ".$class_description);

		$class_name = strip_tags(strtoupper($class_name));
		if ($action == 'add')
		{
			if ($userClass->ucGetClassIDFromName($class_name) !== FALSE)
			{ // Class already exists.
				return TRUE; // That's probably OK
			}
			$i = $userClass->findNewClassID();
			if ($i !== FALSE)
			{
				$tmp = array();
				$tmp['userclass_id'] = $i;
				$tmp['userclass_name'] = $class_name;
				$tmp['userclass_description'] = $class_description;
				$tmp['userclass_editclass'] = e_UC_ADMIN;
				$tmp['userclass_visibility'] = e_UC_ADMIN;
				$tmp['userclass_type'] = UC_TYPE_STD;
				$tmp['userclass_parent'] = e_UC_NOBODY;
				$tmp['_FIELD_TYPES']['userclass_editclass'] = 'int';
				$tmp['_FIELD_TYPES']['userclass_visibility'] = 'int';
				$tmp['_FIELD_TYPES']['userclass_id'] = 'int';
				$tmp['_FIELD_TYPES']['_DEFAULT'] = 'todb';
				return $userClass->add_new_class($tmp);
			}
			else
			{
				return NULL;
			}
		}
		if ($action == 'remove')
		{
			$classID = $userClass->ucGetClassIDFromName($class_name);
			if (($classID !== FALSE) && ($userClass->deleteClassAndUsers($classID) === TRUE))
			{
				return TRUE;
			}
			else
			{
				return FALSE;
			}
		}

		return null;
	}

	/**
	 * @param $action
	 * @param $link_url
	 * @param $link_name
	 * @param $link_class
	 * @param $options
	 * @return int|void|null
	 */
	private function manage_link($action, $link_url, $link_name, $link_class = 0, $options=array())
	{

		$sql = e107::getDb();
		$tp = e107::getParser();
		
		if (!is_numeric($link_class))
		{
			$link_class = strtolower($link_class);
			$plug_perm['everyone'] = e_UC_PUBLIC;
			$plug_perm['guest'] = e_UC_GUEST;
			$plug_perm['member'] = e_UC_MEMBER;
			$plug_perm['mainadmin'] = e_UC_MAINADMIN;
			$plug_perm['admin'] = e_UC_ADMIN;
			$plug_perm['nobody'] = e_UC_NOBODY;
			$link_class = ($plug_perm[$link_class]) ? intval($plug_perm[$link_class]) : e_UC_PUBLIC;
		}


		$link_url = $tp->toDB($link_url, true);
		$link_name = $tp->toDB($link_name, true);
		$path = str_replace("../", "", $link_url); // This should clean up 'non-standard' links
		$path = $tp->createConstants($path); // Add in standard {e_XXXX} directory constants if we can	
		
		if ($action == 'add')
		{
			$link_t = $sql->createQueryBuilder()->from('links')->count();

			$countQb = $sql->createQueryBuilder()->from('links');
			if (!empty($options['link_owner']))
			{
				$countQb->where('link_owner', $options['link_owner'])->where('link_url', $path);

				// Sitelinks are dispatched by link_function, so links sharing a url
				// under one owner are still distinct when their functions differ. #5788
				if (!empty($options['link_function']))
				{
					$countQb->where('link_function', $options['link_function']);
				}
			}
			else
			{
				$countQb->where('link_url', $path)->orWhere('link_name', $link_name);
			}

			if (!$countQb->count())
			{
					$linkData = array(
						'link_name'			 => $link_name,
						'link_url'			 => $path,
						'link_description'	 => vartrue($options['link_description']),
						'link_button'		 => vartrue($options['link_icon']),
						'link_category'		 => vartrue($options['link_category'],'1'),
						'link_order'		 => $link_t + 1,
						'link_parent'		 => '0',
						'link_open'			 => '0',
						'link_class'		 => vartrue($link_class,'0'),
						'link_function'		 => vartrue($options['link_function']),
						'link_sefurl'		 => vartrue($options['link_sef']),
						'link_owner'		 => vartrue($options['link_owner'])
					);
					return $sql->createQueryBuilder()->insert('links')->insertGetId($linkData);
			}
			else
			{
				e107::getMessage()->addDebug("Skipped inserting of sitelink. Count Qry: ".$countQb->getSQL()." Params: ".json_encode($countQb->getParameters()));
				return null;
			}
		}
		if ($action == 'remove')
		{
			//v2.x
			if(!empty($options['link_owner']) && $sql->createQueryBuilder()->from('links')->where('link_owner', $options['link_owner'])->count())
			{
				return $sql->createQueryBuilder()->delete('links')->where('link_owner', $options['link_owner'])->execute();
			}

			// Look up by URL if we can - should be more reliable. Otherwise try looking up by name (as previously)
			$row = array();
			if ($path)
			{
				$row = $sql->createQueryBuilder()->select('link_id', 'link_order')->from('links')->where('link_url', $path)->fetchRow();
			}
			if (!$row)
			{
				$row = $sql->createQueryBuilder()->select('link_id', 'link_order')->from('links')->where('link_name', $link_name)->fetchRow();
			}
			if ($row)
			{
					$sql->createQueryBuilder()->update('links')->decrement('link_order')->where('link_order', '>', $row['link_order'])->execute();
					return $sql->createQueryBuilder()->delete('links')->where('link_id', $row['link_id'])->execute();
			}
		}
	}

	// DEPRECATED in 0.8 -
	// Update prefs array according to $action
	// $prefType specifies the storage type - may be 'pref', 'listPref' or 'arrayPref'
	/**
	 * @outdated See XmlPrefs(); Left for BC.
	 * @param        $action
	 * @param        $var
	 * @param string $prefType
	 * @param string $path
	 * @param bool   $unEscape
	 * @return null|void
	 */
	function manage_prefs($action, $var, $prefType = 'pref', $path = '', $unEscape = FALSE)
	{
		$this->log("Running ".__FUNCTION__);
		global $pref;
		if (!is_array($var))
			return null;
		if (($prefType == 'arrayPref') && ($path == ''))
			return null;
		foreach ($var as $k => $v)
		{
			if ($unEscape)
			{
				$v = str_replace(array('\{', '\}'), array('{', '}'), $v);
			}
			switch ($prefType)
			{
				case 'pref':
					switch ($action)
					{
						case 'add':
							$pref[$k] = $v;
							break;

						case 'update' :
						case 'upgrade' :
						case 'refresh':
							// Only update if $pref doesn't exist
							if (!isset($pref[$k]))
								$pref[$k] = $v;
							break;

						case 'remove':
							if (is_numeric($k))
							{ // Sometimes arrays specified with value being the name of the key to delete
								unset($pref[$var[$k]]);
							}
							else
							{ // This is how the array should be specified - key is the name of the pref
								unset($pref[$k]);
							}
							break;
					}
					break;
				case 'listPref':
					$tmp = array();
					if (isset($pref[$k]))
						$tmp = explode(',', $pref[$k]);
					switch ($action)
					{
						case 'add':
						case 'update' :
						case 'upgrade' :
						case 'refresh':
							if (!in_array($v, $tmp))
								$tmp[] = $v;
							break;
						case 'remove':
							if (($tkey = array_search($v, $tmp)) !== FALSE)
								unset($tmp[$tkey]);
							break;
					}
					$pref[$k] = implode(',', $tmp); // Leaves an empty element if no values - probably acceptable or even preferable
					break;
				case 'arrayPref':
					switch ($action)
					{
						case 'add':
							$pref[$k][$path] = $v;
							break;
						case 'update' :
						case 'upgrade' :
						case 'refresh':
							if (!isset($pref[$k][$path]))
								$pref[$k][$path] = $v;
							break;
						case 'remove':
							if (isset($pref[$k][$path]))
								unset($pref[$k][$path]); // Leaves an empty element if no values - probably acceptable or even preferable
							break;
					}
					break;
			}
		}

		e107::getConfig('core')->setPref($pref)->save(true,false,false);

		return null;

	}

	/**
	 * @param $action
	 * @param string|string[] $comment_id the comment types to act on; 'remove' refuses an empty list
	 * @return int|false|void
	 */
	function manage_comments($action, $comment_id)
	{
		$this->log("Running ".__FUNCTION__);
		$sql = e107::getDb();
		$tp = e107::getParser();

		$tmp = array();
		if ($action == 'remove')
		{
			foreach ((array) $comment_id as $com)
			{
				if (is_scalar($com) && (string) $com !== '')
				{
					$tmp[] = $tp->toDB($com, true);
				}
			}

			if (empty($tmp))
			{
				return false;
			}

			return $sql->createQueryBuilder()->delete('comments')->whereIn('comment_type', $tmp)->execute();
		}
	}

	// Handle table updates - passed an array of actions.
	// $var array:
	//   For 'add' - its a query to create the table
	//	 For 'upgrade' - its a query to modify the table (not called from the plugin.xml handler)
	//	 For 'remove' - its a table name
	//  'upgrade' and 'remove' operate on all language variants of the same table
	/**
	 * @param $action
	 * @param $var
	 * @return bool|string
	 */
	function manage_tables($action, $var)
	{
		$this->log("Running ".__FUNCTION__);
		$sql = e107::getDb();
		$mes = e107::getMessage();
		
		if (!is_array($var))
			return FALSE; // Return if nothing to do
		$error = false;
		$error_data = array();
		switch ($action)
		{
			case 'add':
				foreach ($var as $tab)
				{
					
					$tab = str_replace("TYPE=MyISAM","ENGINE=MyISAM",$tab);
					$tab = str_replace("IF NOT EXISTS", "", $tab);
										
					if(!preg_match("/MyISAM.*CHARSET ?= ?utf8/i",$tab))
					{
						$tab = str_replace("MyISAM", "MyISAM DEFAULT CHARSET=utf8", $tab);		
					}
					
					
					$mes->addDebug($tab);
					if (false === $sql->db_Query($tab))
					{
						$error = true;
						$error_data[] = $tab;
					}
				}
				break;
			case 'upgrade':
				foreach ($var as $tab)
				{
					// $tab is a raw statement from a legacy plugin.php
					// ($upgrade_alter_tables); it may carry '#' markers or a
					// hard-coded prefix, so db_Query_all()'s token scan stays
					// the compatibility contract here.
					if (false === $sql->db_Query_all($tab))
					{
						$error = true;
						$error_data[] = $tab;
					}
				}
				break;
			case 'remove':
				foreach ($var as $tab)
				{
					if (!$sql->executeAllLanguages('DROP TABLE `#'.$tab.'`'))
					{
						$error = true;
						$error_data[] = $tab;
					}
				}
				break;
		}
		// doesn't exit the loop now, returns true on success
		// or error queries (string)
		return (!$error ? true : (!empty($$error_data) ? implode('<br />', $error_data) : false));
	}

	// DEPRECATED for 0.8 xml files - See XmlPrefs();
	// Handle prefs from arrays (mostly 0.7 stuff, possibly apart from the special cases)
	/**
	 * @param $action
	 * @param $prefname
	 * @param $plugin_folder
	 * @param $varArray
	 * @return void
	 */
	function manage_plugin_prefs($action, $prefname, $plugin_folder, $varArray = '')
	{ // These prefs are 'cumulative' - several plugins may contribute an array element
		//	global $pref;
		/*
		 if ($prefname == 'plug_sc' || $prefname == 'plug_bb')
		 {  // Special cases - shortcodes and bbcodes - each plugin may contribute several elements
		 foreach($varArray as $code)
		 {
		 $prefvals[] = "$code:$plugin_folder";
		 }
		 }
		 else
		 {
		 */
		$pref = e107::getPref();

		$newvals = [];

		$prefvals[] = $varArray;
		//			$prefvals[] = $plugin_folder;
		//		}
		$curvals = explode(',', $pref[$prefname]);

		if ($action == 'add')
		{
			$newvals = array_merge($curvals, $prefvals);
		}
		if ($action == 'remove')
		{
			foreach ($prefvals as $v)
			{
				if (($i = array_search($v, $curvals)) !== FALSE)
				{
					unset($curvals[$i]);
				}
			}
			$newvals = $curvals;
		}
		$newvals = array_unique($newvals);
		$pref[$prefname] = implode(',', $newvals);

		if (strpos($pref[$prefname], ",") === 0)
		{
			$pref[$prefname] = (string) substr($pref[$prefname], 1);
		}

		e107::getConfig('core')->setPref($pref);
		e107::getConfig('core')->save(true,false,false);

	}

	/**
	 * Register for Everyone each search area a plugin ships that the search prefs lack, as it is installed, upgraded or refreshed and as Admin > Search opens; an area already registered, an uninstall included, keeps its settings.
	 *
	 * @param 'add'|'install'|'upgrade'|'refresh'|'remove'|'uninstall' $action
	 * @param string $eplug_folder
	 * @return void
	 */
	function manage_search($action, $eplug_folder)
	{
		if (!in_array($action, array('add', 'install', 'upgrade', 'refresh'), true))
		{
			return;
		}

		$config = e107::getConfig('search');
		$areas = $this->unregisteredSearchAreas($eplug_folder, $config->getPref());

		foreach ($areas as $type => $area)
		{
			$config->setPref($type.'/'.$eplug_folder, $area);
		}

		if ($areas)
		{
			$config->save(false, false, false);
		}
	}

	/**
	 * The registration each search area of a plugin gets while the search prefs lack it; none for a plugin without an e_search.php.
	 *
	 * @param string $eplug_folder
	 * @param array $search_prefs as {@see e_pref::getPref()} returns them
	 * @return array{plug_handlers?: array{class: int, pre_title: int, pre_title_alt: string, chars: int, results: int}, comments_handlers?: array{id: int|string, class: string, dir: string}}
	 */
	private function unregisteredSearchAreas($eplug_folder, $search_prefs)
	{
		$areas = array();

		if (!is_readable(e_PLUGIN.$eplug_folder.'/e_search.php'))
		{
			return $areas;
		}

		if (!isset($search_prefs['plug_handlers'][$eplug_folder]))
		{
			$areas['plug_handlers'] = array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10);
		}

		if (is_readable(e_PLUGIN.$eplug_folder.'/search/search_comments.php') && !isset($search_prefs['comments_handlers'][$eplug_folder]))
		{
			$comments_type_id = '';
			include_once(e_PLUGIN.$eplug_folder.'/search/search_comments.php');
			$areas['comments_handlers'] = array('id' => $comments_type_id, 'class' => '0', 'dir' => $eplug_folder);
		}

		return $areas;
	}

	/**
	 * @param $action
	 * @param $eplug_folder
	 * @return void
	 */
	function manage_notify($action, $eplug_folder)
	{
		$this->log("Running ".__FUNCTION__);
		$tp = e107::getParser();
		//	$notify_prefs = $sysprefs -> get('notify_prefs');
		//	$notify_prefs = $eArrayStorage -> ReadArray($notify_prefs);

		$notify_prefs = e107::getConfig('notify');
		$e_notify = file_exists(e_PLUGIN.$eplug_folder.'/e_notify.php') ? TRUE : FALSE;
		if ($action == 'add')
		{
			$install_notify = $e_notify ? TRUE : FALSE;
		}
		else
			if ($action == 'remove')
			{
				$uninstall_notify = $notify_prefs->isData('plugins/'.$eplug_folder); //isset($notify_prefs['plugins'][$eplug_folder]) ? TRUE : FALSE;
				}
			else
				if ($action == 'upgrade')
				{
					if ($notify_prefs->isData('plugins/'.$eplug_folder))
					{
						$uninstall_notify = $e_notify ? FALSE : TRUE;
					}
					else
					{
						$install_notify = $e_notify ? TRUE : FALSE;
					}
				}

		$config_events = array(); // Notice removal
		if (vartrue($install_notify))
		{
			$notify_prefs->setPref('plugins/'.$eplug_folder, 1); //$notify_prefs['plugins'][$eplug_folder] = TRUE;

			require_once(e_PLUGIN.$eplug_folder.'/e_notify.php');
			foreach ($config_events as $event_id => $event_text)
			{
				$notify_prefs->setPref('event/'.$event_id.'/class', e_UC_NOBODY)
					->setPref('event/'.$event_id.'/email', '');
				//$notify_prefs['event'][$event_id] = array('class' => e_UC_NOBODY, 'email' => '');
				}
		}
		else
			if (vartrue($uninstall_notify))
			{
				$notify_prefs->removePref('plugins/'.$eplug_folder);
				//unset($notify_prefs['plugins'][$eplug_folder]);
				require_once(e_PLUGIN.$eplug_folder.'/e_notify.php');
				foreach ($config_events as $event_id => $event_text)
				{
					$notify_prefs->removePref('event/'.$event_id);
					//unset($notify_prefs['event'][$event_id]);
					}
			}
		//$s_prefs = $tp -> toDB($notify_prefs);
		//$s_prefs = e107::getArrayStorage()->WriteArray($s_prefs);
		//e107::getDb() -> db_Update("core", "e107_value='".$s_prefs."' WHERE e107_name='notify_prefs'");
		$notify_prefs->save(false,false,false);
	}

	/**
	 * Rebuild URL configuration values
	 * Note - new core system pref values will be set, but not saved
	 * e107::getConfig()->save() is required outside after execution of this method 
	 * @return void
	 */
	public function rebuildUrlConfig()
	{
		$this->log("Running ".__FUNCTION__);
		$modules = eRouter::adminReadModules(); // get all available locations, non installed plugins will be ignored
		$config = eRouter::adminBuildConfig(e107::getPref('url_config'), $modules); // merge with current config
		$locations = eRouter::adminBuildLocations($modules); // rebuild locations pref
		$aliases = eRouter::adminSyncAliases(e107::getPref('url_aliases'), $config); // rebuild aliases

		e107::getConfig()
			->set('url_aliases', $aliases)
			->set('url_config', $config)
			->set('url_modules', $modules)
			->set('url_locations', $locations);

		eRouter::clearCache();
	}

	/**
	 * @param $array
	 * @param $msg
	 * @return string
	 */
	function displayArray(&$array, $msg = '')
	{
		$txt = ($msg ? $msg.'<br />' : '');
		foreach ($array as $_k => $_v)
		{
			$txt .= "{$_k} -> {$_v}<br />";
		}
		$txt .= '<br />';
		return $txt;
	}


	/**
	 * @param $message
	 * @return void
	 */
	private function log($message)
	{
		$this->log[] = $message;
	}

	/**
	 * @return array
	 */
	public function getLog()
	{
		$text = $this->log;

		$this->log = array();

		return $text;

	}

	/**
	 * Install routine for XML file
	 * @param mixed $id (the number of the plugin in the DB) or the path to the plugin folder. eg. 'forum'
	 * @param string $function install|upgrade|uninstall|refresh (adds things that are missing, but doesn't change any existing settings)
	 * @param array $options [optional] an array of possible options - ATM used only for uninstall:
	 * 			'delete_userclasses' - to delete userclasses created
	 * 			'delete_tables' - to delete DB tables
	 * 			'delete_xfields' - to delete extended fields
	 * 			'delete_ipool' - to delete icon pool entry
	 * 			+ any defined in <pluginname>_setup.php in the uninstall_options() method.
	 * @return bool|null
	 */
	function install_plugin_xml($id, $function = '', $options = null)
	{	
			
		$pref = e107::getPref();
		$sql = e107::getDb();
		$mes = e107::getMessage();
	  	$event = e107::getEvent();

	  	$this->log("Running Plugin: ".$function);

		$error = array(); // Array of error messages
		$canContinue = TRUE; // Clear flag if must abort part way through

		if(is_array($id)) // plugin info array
		{
			$plug = $id;	
			$id = (int) $plug['plugin_id'];
		}
		elseif(is_numeric($id)) // plugin database id
		{
			$id = (int) $id;
			$plug = e107plugin::getPluginRecord($id); // Get plugin info from DB
		}
		else // Plugin Path.
		{
			$id = $this->getId($id);
			$plug = e107plugin::getPluginRecord($id); // Get plugin info from DB
		}
				
		$this->current_plug = $plug;
		
		$txt = '';
		$path = e_PLUGIN.$plug['plugin_path'].'/';

		$this->plugFolder = $plug['plugin_path'];
		
	
		
		$this->unInstallOpts = $options;

		$addons = explode(',', $plug['plugin_addons']);
		$sql_list = array();
		foreach ($addons as $addon)
		{
			if (substr($addon, -4) == '_sql')
			{
				$sql_list[] = $addon.'.php';
			}
		}

		if (!file_exists($path.'plugin.xml') || $function == '')
		{
			$error[] = EPL_ADLAN_77;
			$this->log("Cannot find plugin.xml"); // Do NOT LAN. Debug Only.
			$canContinue = false;
		}

		if ($canContinue && $this->parse_plugin_xml($plug['plugin_path']))
		{
			$plug_vars = $this->plug_vars;
			$this->log("Vars: ".print_r($plug_vars,true));
		}
		else
		{
			$error[] = EPL_ADLAN_76;
			$this->log("Error in plugin.xml");
			$canContinue = FALSE;
		}
			
		// Load install language file and set lan_global pref. 
		$this->XmlLanguageFiles($function, varset($plug_vars['languageFiles']), 'pre'); // First of all, see if there's a language file specific to install

		// Next most important, if installing or upgrading, check that any dependencies are met
		if($canContinue && ($function != 'uninstall') && isset($plug_vars['dependencies']))
		{
			$canContinue = $this->XmlDependencies($plug_vars['dependencies']);
		}

		if ($canContinue === false)
		{
			$this->log("Cannot Continue. Line:".__LINE__); // Do NOT LAN. Debug Only.
			return false;
		}

		// All the dependencies are OK - can start the install now
		
		// Run custom {plugin}_setup install/upgrade etc. for INSERT, ALTER etc. etc. etc. 
		$ret = $this->execute_function($plug['plugin_path'], $function, 'pre'); 
		if (!is_bool($ret))
		{
			$txt .= $ret;
		}
		
		// Handle tables. A null return means there was nothing to do (no
		// {plugin}_sql.php), which is normal; false means a table could not be
		// created, and a plugin whose tables are missing is not installed, so
		// stop before the rest of this registers it as though it were.
		if($this->XmlTables($function, $plug, $options) === false)
		{
			e107::getMessage()->addError("Aborted ".$function." of ".$plug['plugin_path'].": its tables could not be created.");
			$this->log("Aborted ".$function." of ".$plug['plugin_path'].": table creation failed");

			return false;
		}

		if (varset($plug_vars['adminLinks']))
		{
			$this->XmlAdminLinks($function, $plug_vars['adminLinks']);
			// $this->XmlAdminIcons($function, $plug_vars['adminLinks']); // @TODO
		}

		if (!empty($plug_vars['siteLinks']))
		{
			$this->XmlSiteLinks($function, $plug_vars);
		}

		if (varset($plug_vars['mainPrefs'])) //Core pref items <mainPrefs>
		{
			$this->XmlPrefs('core', $function, $plug_vars['mainPrefs']);
		}

		if (varset($plug_vars['pluginPrefs'])) //Plugin pref items <pluginPrefs>
		{
			$this->XmlPrefs($plug['plugin_path'], $function, $plug_vars['pluginPrefs']);
		}

		if (varset($plug_vars['userClasses']))
		{
			$this->XmlUserClasses($function, $plug_vars['userClasses']);
		}

		if (varset($plug_vars['extendedFields']))
		{
			$this->XmlExtendedFields($function, $plug_vars['extendedFields']);
		}

		if (varset($plug_vars['languageFiles']))
		{
			$this->XmlLanguageFiles($function, $plug_vars['languageFiles']);
		}
		
		if (varset($plug_vars['bbcodes']))
		{
			$this->XmlBBcodes($function, $plug_vars);
		}
		
		if (varset($plug_vars['mediaCategories']))
		{
			$this->XmlMediaCategories($function, $plug_vars);
		}

		$this->addonMenu($this->plugFolder, $function, $plug_vars['files']);
		$this->addonUser($this->plugFolder, $function);

		$this->manage_icons($this->plugFolder, $function);

		if ($function == 'uninstall' && !empty($options['delete_tables']) && !empty($plug_vars['commentID']))
		{
			$commentIds = (array) $plug_vars['commentID'];
			$txt .= 'Removing all plugin comments: ('.implode(', ', $commentIds).')<br />';
			$this->manage_comments('remove', $commentIds);
		}

		$this->manage_search($function, $plug_vars['folder']);
		$this->manage_notify($function, $plug_vars['folder']);

		$eplug_addons = $this->getAddons($plug['plugin_path']);

		$p_installed = e107::getPref('plug_installed', array()); // load preference;

		if ($function == 'install' || $function == 'upgrade' || $function == 'refresh')
		{
			$sql->createQueryBuilder()->update('plugin')->set('plugin_installflag', 1)->set('plugin_addons', $eplug_addons)->set('plugin_version', $plug_vars['@attributes']['version'])->set('plugin_category', $this->manage_category($plug_vars['category']))->where('plugin_id', (int) $id)->execute();
			$p_installed[$plug['plugin_path']] = $plug_vars['@attributes']['version'];

			e107::getConfig('core')->setPref('plug_installed', $p_installed);
			//e107::getConfig('core')->save(); - save triggered below
		}

		if ($function == 'uninstall')
		{
			$sql->createQueryBuilder()->update('plugin')->set('plugin_installflag', 0)->set('plugin_addons', $eplug_addons)->set('plugin_version', $plug_vars['@attributes']['version'])->set('plugin_category', $this->manage_category($plug_vars['category']))->where('plugin_id', (int) $id)->execute();
			unset($p_installed[$plug['plugin_path']]);
			
			e107::getConfig('core')->setPref('plug_installed', $p_installed);


			$this->removeCrons($plug_vars);

		}
		

		
		
		$this->rebuildUrlConfig();

		$this->log("Updated 'plug_installed' core pref. ");

		e107::getConfig('core')->save(true, false, false);
/*
		e107::getPlug()->clearCache()->buildAddonPrefLists();

		if($function === 'install')
		{
			e107::getPlug()->setInstalled($plug_vars['folder'],$plug_vars['@attributes']['version']);
		}
*/

	//	e107::getPlug()->setInstalled($plug_vars['folder'],$plug_vars['@attributes']['version'])->buildAddonPrefLists();

	//	e107::getPlug()->clearCache()->setInstalled($plug_vars['folder'],$plug_vars['@attributes']['version'])->buildAddonPrefLists();

	//	$this->save_addon_prefs('update'); // to be replaced with buildAddonPrefLists(); once working correctly.
		e107::getPlug()->clearCache()->buildAddonPrefLists();

		// Create FULLTEXT indexes derived from e_search configurations for newly installed plugins
		if($function == 'install')
		{
			$this->createSearchIndexes($plug['plugin_path']);
		}

		 $xmlInstallStatus = $this->XmlInstallXml($function, $plug_vars['folder']);

		 if($xmlInstallStatus)
		 {
		    e107::getMessage()->addDebug("Default content added to table(s).");
		 }
		 elseif($xmlInstallStatus === false)
		 {
			 e107::getMessage()->addDebug("Failed to add content to table(s).");
		 }

		// Run custom {plugin}_setup install/upgrade etc. for INSERT, ALTER etc. etc. etc. 
		// Call any custom post functions defined in <plugin>_setup.php or the deprecated <management> section
		if (!$this->execute_function($plug['plugin_path'], $function, 'post')) 
		{
			if ($function == 'install')
			{
				$text = EPL_ADLAN_238;

				if ($this->plugConfigFile)
				{
					$text .= "<br /><a class='btn btn-primary' href='".$this->plugConfigFile."'>".LAN_CONFIGURE."</a>";
				}

				$mes->addSuccess($text);
			}

		}

		$event->trigger('admin_plugin_'.$function, $plug);


		return null;

	}

	/**
	 * Check for /xml/install.xml file and import database content only.
	 * @param string $function
	 * @param string $folder
	 * @return bool|null
	 */
	function XmlInstallXml($function, $folder)
	{

		if($function !== 'install')
		{
			return null;
		}

		$this->log("Running ".__FUNCTION__);

		$path = e_PLUGIN.$folder.'/xml/install.xml';

		if(!file_exists($path))
		{
			$this->log("No xml/install.xml file found.");
			return null;
		}

		$ret = e107::getXml()->e107Import($path, 'install');

		if(!empty($ret['success']))
		{
			return true;
		}

		return false;

	}


	/**
	 * @param $plug_vars
	 * @return false
	 */
	private function removeCrons($plug_vars)
	{
		$this->log("Running ".__METHOD__);

		if(!file_exists(e_PLUGIN. $plug_vars['folder']."/e_cron.php"))
		{
			return false;
		}

		$qb = e107::getDb()->createQueryBuilder();
		if($qb->delete('cron')->where($qb->expr()->startsWith('cron_function', $plug_vars['folder'].'::'))->execute())
		{
			$this->log($plug_vars['folder']." crons removed successfully."); // no LANs.
			e107::getMessage()->addDebug($plug_vars['folder']." crons removed successfully."); // No LAN necessary
		}

		return false;

	}


	/**
	 * Manager e_user extended fields
	 * @param string $plug
	 * @param string $function
	 * @param array $opts
	 * @return null
	 */
	private function addonUser($plug, $function, $opts=array())
	{
		$this->log("Running ".__FUNCTION__);
		$path = e_PLUGIN.$plug.'/e_user.php';

		if(!file_exists(e_PLUGIN.$plug.'/e_user.php'))
		{
			$this->log("No e_user.php addon found.");
			return null;
		}

		require_once($path);

		if(!$list = e107::callMethod($plug.'_user', 'settings'))
		{
			$this->log("Settings method NOT found");
			return null;
		}

		$this->log("Settings method found: ".print_r($list, true));

		$ue = e107::getUserExt();

		foreach($list as $field=>$attrib)
		{
			$read = varset($attrib['read'], e_UC_MEMBER);
			$write = varset($attrib['write'], e_UC_MEMBER);
			$applic = varset($attrib['applicable'], e_UC_MEMBER);
			$req   = varset($attrib['required'], 0);
			$type  = varset($attrib['fieldType'], 'VARCHAR(255)');

			unset($attrib['read'], $attrib['write'], $attrib['applicable'], $attrib['required'], $attrib['fieldType']);

			$name = $this->ue_field_name($plug, defset('EUF_ADDON'), $field);

			$insert = array(
					'name'      => $name,
					'text'      => varset($attrib['title'], "None Specified"),
					'type'      => defset('EUF_ADDON'),
					'parms'     => $plug,
					'values'    => e107::serialize($attrib, 'json'),
					'default'   => null,
					'parent'    => 0,
					'required'  => $req,
					'read'      => $read,
					'write'     => $write,
					'applicable' => $applic,
					'fieldType' => $type,
			);

			switch($function)
			{
				case "install":
					if($ue->user_extended_add($insert))
					{
						$this->log("User Ext. field added. (".$field.")");
						e107::getMessage()->addSuccess(EPL_ADLAN_249 .' '.$name.' ... ');
					}
					else
					{
						e107::getMessage()->addError(EPL_ADLAN_249 .' '.$name.' ... ');
						$this->log("ERROR: User Ext. field couldn't be added. ".print_r($insert,true));
					}
					break;

				case "uninstall":
					if($ue->user_extended_remove($name, $name))
					{
						e107::getMessage()->addSuccess(EPL_ADLAN_250 .' '.$name.' ... ');
						$this->log("User Ext. field removed. (".$field.")");
					}
					else
					{
						e107::getMessage()->addError(EPL_ADLAN_250 .' '.$name.' ... ');
						$this->log("ERROR: User Ext. field couldn't be removed. (".$field.")");
					}
					break;

				default:
					// code to be executed if n is different from all labels;
			}


		}

	}



	/**
	 * Manage xxxxx_menu files.
	 * @param string $plug
	 * @param string $function
	 * @param $files
	 * @return false|null
	 */
	private function addonMenu($plug, $function, $files)
	{
		$this->log("Running ".__FUNCTION__);

		$menuFiles = array();



		foreach($files as $file)
		{
			if($file === 'e_menu.php')
			{
				continue;
			}

			if(substr($file,-9) === '_menu.php')
			{
				$menuFiles[] = basename($file, '.php');
			}


		}

		$this->log("Scanning for _menu.php files - ". count($menuFiles)." found."); // Debug info, no LAN


		if(empty($menuFiles))
		{
			return false;
		}


		switch($function)
		{
			case "install":
			case "refresh":

				$this->log("Adding menus to menus table."); // NO LANS - debug info!

				foreach($menuFiles as $menu)
				{
					if(!e107::getMenu()->add($plug, $menu))
					{
						$this->log("Couldn't add ".$menu." to menus table."); // NO LAN
					}
				}

				break;

			case "uninstall":

				$this->log("Removing menus from menus table."); // No Lan

				if(!e107::getMenu()->remove($plug))
				{
					$this->log("Couldn't remove menus for plugin: ".$plug); // NO LAN
				}

				break;

		}

		return null;
	}

	/**
	 * Create FULLTEXT indexes derived from e_search configurations for a plugin.
	 *
	 * This should be called after plugin installation when:
	 * 1. Plugin tables have been created
	 * 2. buildAddonPrefLists() has been called (so e_search_list is updated)
	 *
	 * @param string $pluginPath The plugin folder name
	 */
	protected function createSearchIndexes($pluginPath)
	{
		$this->log("Running " . __METHOD__ . " for plugin: " . $pluginPath);

		// Check if this plugin has an e_search addon
		$searchFile = e_PLUGIN . $pluginPath . '/e_search.php';
		if(!is_readable($searchFile))
		{
			return;
		}

		// Use db_verify to detect and create missing FULLTEXT indexes
		// The e_search_fulltext_indexer (used by db_verify) will derive
		// the required indexes from the plugin's e_search configuration
		require_once(e_HANDLER . 'db_verify_class.php');

		$dbv = new db_verify();
		// Reinitialize with fresh state - clears table list cache, reloads prefs,
		// and refreshes db_verify's own cache to include this newly installed plugin
		$dbv->init(true);
		$dbv->compare($pluginPath);

		if($dbv->errors())
		{
			$dbv->compileResults();

			// Filter to only index fixes
			$fixList = $dbv->fixList;
			$indexFixes = array();
			foreach($fixList as $file => $tables)
			{
				foreach($tables as $table => $fields)
				{
					foreach($fields as $field => $modes)
					{
						if(in_array('index', $modes))
						{
							$indexFixes[$file][$table][$field] = $modes;
						}
					}
				}
			}

			if(!empty($indexFixes))
			{
				$dbv->runFix($indexFixes);
				$this->log("Created FULLTEXT indexes for plugin: " . $pluginPath);
			}
		}

		e107::getMessage()->reset(false, false, true);
	}

	/**
	 * Parse {plugin}_sql.php file and install/upgrade/uninstall tables.
	 * @param $function string install|upgrade|uninstall
	 * @param $plug - array of plugin data - mostly $plug['plugin_path']
	 * @param array $options
	 */
	function XmlTables($function, $plug, $options = array())
	{
		$txt = '';
		$this->log("Running ".__METHOD__);

		$sqlFile = e_PLUGIN.$plug['plugin_path'].'/'.str_replace("_menu","", $plug['plugin_path'])."_sql.php";

		if(!file_exists($sqlFile)) // No File, so return;
		{
			$this->log("No SQL File Found at: ".$sqlFile);
			return null;
		}

		if(!is_readable($sqlFile)) // File Can't be read.
		{
			e107::getMessage()->addError("Can't read SQL definition: ".$sqlFile);
			$this->log("Can't read SQL definition: ".$sqlFile);
			return null;
		}

		/** @var db_verify $dbv */
		$dbv = e107::getSingleton('db_verify', e_HANDLER."db_verify_class.php");
		$sql = e107::getDb();

		// Add or Remove Table --------------
		if($function == 'install' || $function == 'uninstall')
		{
			$contents = file_get_contents($sqlFile);

			if(empty($contents))
			{
				e107::getMessage()->addError("Can't read SQL definition: ".$sqlFile);
				$this->log("Can't read SQL definition: ".$sqlFile);
				return null;
			}

			$tableData = $dbv->getSqlFileTables($contents);

			$query = '';
			$status = E_MESSAGE_INFO;

			foreach($tableData['tables'] as $k=>$v)
			{
				// Settle the engine before the character set: how wide an index
				// may be depends on the engine that ends up holding it, so a
				// table pushed onto MyISAM for its FULLTEXT index is measured
				// against MyISAM's limit and not InnoDB's.
				$requirements = $dbv->deriveTableRequirements(
					$dbv->getFields($tableData['data'][$k]),
					$dbv->getIndex($tableData['data'][$k])
				);

				$engine = $dbv->getIntendedStorageEngine($tableData['engine'][$k], $requirements);

				$requirements['engine'] = $engine;

				$charset = $dbv->getIntendedCharset($tableData['charset'][$k], $requirements);

				switch($function)
				{
					case "install":
						$query = "CREATE TABLE  `".MPREFIX.$v."` (\n";
						$query .= $tableData['data'][$k];
						$query .= "\n) ENGINE=$engine DEFAULT CHARSET=$charset ";

						$txt = EPL_ADLAN_239." <b>{$v}</b> ";

						if(!$sql->db_Query($query))
						{
							$errno = $sql->getLastErrorNumber();
							$error = $sql->getLastErrorText();

							// "Table already exists" is normal rather than a
							// failure: uninstalling a plugin leaves its tables in
							// place unless delete_tables was asked for, so every
							// reinstall meets them again, and the table being
							// there is all this step wanted.
							if((int) $errno === 1050)
							{
								$txt = "Table {$v} already present.";
								$status = E_MESSAGE_INFO;
								break;
							}

							// Anything else means the table is not there. Carrying
							// on is what let a plugin report itself installed with
							// one table out of four, so that the first query
							// against a missing one died with "table doesn't
							// exist" long after anything named the cause.
							e107::getMessage()->addError("Could not create table `".MPREFIX.$v."`: ".$error);
							e107::getMessage()->addDebug($query);
							$this->log("Failed to create table ".MPREFIX.$v." (".$errno."): ".$error);

							return false;
						}

						$status = E_MESSAGE_SUCCESS;
						break;

					case "uninstall":
						if (!empty($options['delete_tables']))
						{
							$txt = EPL_ADLAN_240." <b> {$v} </b><br />";
							$status = $sql->executeAllLanguages('DROP TABLE `#'.$v.'`') ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;

						}
						else
						{
							$status = E_MESSAGE_SUCCESS;
							$txt = "Table {$v} left in place.";
						}
						break;
				}



				e107::getMessage()->add($txt, $status);
				e107::getMessage()->addDebug($query);
			}

		}

		// Upgrade Table --------------
		if($function == 'upgrade')
		{
			$dbv->errors = array();
			$dbv->compare($plug['plugin_path']);
			if($dbv->errors())
			{
				$dbv->compileResults();
				$dbv->runFix(); 
			}
			
		}
				
			

	}


	/**
	 * Fetch every row in the plugin table, ordered by plugin_path ASC.
	 *
	 * @return array list of plugin rows
	 */
	private function allPluginRows()
	{
		return e107::getDb()->createQueryBuilder()
			->select('*')->from('plugin')
			->where('plugin_id', '!=', '')
			->orderBy('plugin_path', 'ASC')
			->fetchAll();
	}


	/**
	 * Check if plugin is being used by another plugin before uninstalling it.
	 *
	 * @param array $plugin
	 *  Plugin name.
	 *
	 * @return boolean
	 *  TRUE if plugin is used, otherwise FALSE.
	 */
	function isUsedByAnotherPlugin($plugin)
	{
		$this->log("Running ".__FUNCTION__);
		$db = e107::getDb();
		$tp = e107::getParser();
		$mes = e107::getMessage();
		$xml = e107::getXml();

		$pluginIsUsed = false;
		$enPlugs = array();
		$usedBy = array();

		// Get list of enabled plugins.
		foreach($this->allPluginRows() as $row)
		{
			if($row['plugin_installflag'] == 1)
			{
				$enPlugs[] = $row['plugin_path'];
			}
		}

		foreach($enPlugs as $enPlug)
		{
			if(!file_exists(e_PLUGIN . $enPlug . '/plugin.xml'))
			{
				continue;
			}

			$plugInfo = $xml->loadXMLfile(e_PLUGIN . $enPlug . '/plugin.xml', 'advanced');

			if($plugInfo === false)
			{
				continue;
			}

			if (!isset($plugInfo['dependencies']))
			{
				continue;
			}

			// FIXME too many nested foreach, need refactoring.
			foreach($plugInfo['dependencies'] as $dt => $da)
			{
				foreach($da as $dv)
				{
					if(isset($dv['@attributes']) && isset($dv['@attributes']['name']))
					{
						switch($dt)
						{
							case 'plugin':
								if ($dv['@attributes']['name'] == $plugin)
								{
									$usedBy[] = $enPlug;
								}
								break;
						}
					}
				}
			}
		}

		if(count($usedBy))
		{
			$pluginIsUsed = true;
			$text = '<b>' . LAN_UNINSTALL_FAIL . '</b><br />';
			$text .= $tp->lanVars(LAN_PLUGIN_IS_USED, array('x' => $plugin), true) . ' ';
			$text .= implode(', ', $usedBy);
			$mes->addError($text);
		}

		return $pluginIsUsed;
	}

	/**
	 * Process XML Tag <dependencies> (deprecated 'depend' which is a brand of adult diapers)
	 *
	 * @param array $tags
	 *  Tags (in <dependencies> tag) from XML file.
	 *
	 * @return boolean
	 */
	function XmlDependencies($tags)
	{
		$this->log("Running ".__METHOD__);
		$db = e107::getDb();
		$mes = e107::getMessage();

		$canContinue = true;
		$enabledPlugins = array();
		$error = array();

		// Get list of enabled plugins.
		foreach($this->allPluginRows() as $row)
		{
			if($row['plugin_installflag'] == 1)
			{
				$enabledPlugins[$row['plugin_path']] = $row['plugin_version'];
			}
		}

		// FIXME too many nested foreach, need refactoring.
		foreach($tags as $dt => $da)
		{
			foreach($da as $dv)
			{
				if(isset($dv['@attributes']) && isset($dv['@attributes']['name']))
				{
					switch($dt)
					{
						case 'plugin':
							if(!isset($enabledPlugins[$dv['@attributes']['name']]))
							{ // Plugin not installed
								$canContinue = false;
								$error[] = EPL_ADLAN_70 . ' ' . $dv['@attributes']['name'];
							}
							elseif(isset($dv['@attributes']['min_version']) && (version_compare($dv['@attributes']['min_version'], $enabledPlugins[$dv['@attributes']['name']], '<=') === false))
							{
								$error[] = EPL_ADLAN_71 . ' ' . $dv['@attributes']['name'] . ' ' . EPL_ADLAN_72 . ' ' . $dv['@attributes']['min_version'];
								$canContinue = false;
							}
							break;
						case 'extension':
							if(!extension_loaded($dv['@attributes']['name']))
							{
								$canContinue = false;
								$error[] = EPL_ADLAN_73 . ' ' . $dv['@attributes']['name'];
							}
							elseif(isset($dv['@attributes']['min_version']) && (version_compare($dv['@attributes']['min_version'], phpversion($dv['@attributes']['name']), '<=') === false))
							{
								$error[] = EPL_ADLAN_71 . ' ' . $dv['@attributes']['name'] . ' ' . EPL_ADLAN_72 . ' ' . $dv['@attributes']['min_version'];
								$canContinue = false;
							}
							break;
						case 'php': // all should be lowercase
							if(isset($dv['@attributes']['min_version']) && (version_compare($dv['@attributes']['min_version'], phpversion(), '<=') === false))
							{
								$error[] = EPL_ADLAN_74 . ' ' . $dv['@attributes']['min_version'];
								$canContinue = false;
							}
							break;
						case 'mysql': // all should be lowercase
							if(isset($dv['@attributes']['min_version']) && (version_compare($dv['@attributes']['min_version'], $db->getServerInfo(), '<=') === false)
							)
							{
								$error[] = EPL_ADLAN_75 . ' ' . $dv['@attributes']['min_version'];
								$canContinue = false;
							}
							break;
						default:
							// TODO lan
							echo "Unknown dependency: {$dt}<br />";
					}
				}
			}
		}

		if(count($error))
		{
			$text = '<b>' . LAN_INSTALL_FAIL . '</b><br />' . implode('<br />', $error);
			$mes->addError($text);
		}

		return $canContinue;
	}



	/**
	 *	Look for a language file in the two acceptable places.
	 *	If found, update the appropriate pref 
	 *
	 *	@param string $fileEnd - the suffix of the file name (e.g. '_global')
	 *	@param string $prefName - the name of the pref to be updated
	 *	@param string $when = install|upgrade|refresh|uninstall ('update' also supported as alias for 'upgrade')
	 *	@param string $isInstalled - flag indicates whether plugin installed
	 *			- if false, any preference is removed.
	 *			- if TRUE, any preference is added
	 *			- so set TRUE to add value to pref regardless
	 *	@param boolean $justPath 
	 *		- if TRUE, plugin name is written to pref, as a generic string which requires a search to locate the file. 
	 *		- if FALSE, a precise path within the plugin folder, which includes '--LAN--' strings to substitute for language, is written
	 *	@param string $plugin - name of plugin folder. If empty string, $this->plugFolder is used (may not always exist).
	 *
	 *	@return boolean TRUE if pref changed
	 */
	public function XmlLanguageFileCheck($fileEnd, $prefName, $when, $isInstalled, $justPath = FALSE, $plugin = '')
	{
		$core = e107::getConfig('core');
		$mes = e107::getMessage();
		
		if (trim($plugin) == '') $plugin = $this->plugFolder;
		if (!$plugin) return FALSE;			// No plugin name - error

		if (!$isInstalled) $when = 'uninstall';
	
		$updated = false;

		$path_a = e_PLUGIN.$plugin.'/languages/English'.$fileEnd.'.php';  // always check for English so we have a fall-back
		$path_b = e_PLUGIN.$plugin.'/languages/English/English'.$fileEnd.'.php';
		$pathEntry = '';

		if (file_exists($path_a))
		{
			$pathEntry = $justPath ? $plugin : '--LAN--'.$fileEnd.'.php';
		}
		elseif (file_exists($path_b))
		{
			$pathEntry = $justPath ? $plugin : '--LAN--/--LAN--'.$fileEnd.'.php';
		}

		$currentPref = $core->getPref($prefName.'/'.$plugin);
		//echo 'Path: '.$plugin.' Pref: '.$prefName.' Current: '.$currentPref.'  New: '.$pathEntry.'<br />';
		switch ($when)
		{
			case 'install':
			case 'upgrade':
			case 'update' :
			case 'refresh':
				if ($currentPref != $pathEntry)
				{
					$mes->addDebug('Adding '.$plugin.' to '.$prefName);
					$core->setPref($prefName.'/'.$plugin, $pathEntry);
					$updated = true;
				}
				break;
			case 'uninstall':
				if ($currentPref)
				{
					$mes->addDebug('Removing '.$plugin.' from '.$prefName);
					$core->removePref($prefName.'/'.$plugin);
					$updated = true;
				}
			break;
		}	
		return $updated;
	}



	/**
	 * Process XML Tag <LanguageFiles> // Tag is DEPRECATED - using _install _log and _global
	 * @param string $function install|uninstall|upgrade|refresh- should $when have been used?
	 * @param object $tag (not used?)
	 * @param string $when = install|upgrade|refresh|uninstall
	 * @return null
	 */
	function XmlLanguageFiles($function, $tag='', $when = '')
	{
		$this->log("Running ".__FUNCTION__);
		$core = e107::getConfig('core');
	
		$updated = false;
		
		$path_a = e_PLUGIN.$this->plugFolder."/languages/English_install.php"; // always check for English so we have a fall-back
		$path_b = e_PLUGIN.$this->plugFolder."/languages/English/English_install.php";		
		
		if(file_exists($path_a) || file_exists($path_b))
		{
			e107::lan($this->plugFolder,'install',true);	
		}
			
		$path_a = e_PLUGIN.$this->plugFolder."/languages/English_global.php"; // always check for English so we have a fall-back
		$path_b = e_PLUGIN.$this->plugFolder."/languages/English/English_global.php";		
		
		if(file_exists($path_a) || file_exists($path_b))
		{
			switch ($function)
			{
				case 'install':
				case 'upgrade':
				case 'refresh':
					e107::lan($this->plugFolder,'global',true);
					break;
			}	
		}
			
	
		$path_a = e_PLUGIN.$this->plugFolder."/languages/English_log.php";  // always check for English so we have a fall-back
		$path_b = e_PLUGIN.$this->plugFolder."/languages/English/English_log.php";
		
		if(file_exists($path_a) || file_exists($path_b))
		{
			switch ($function)
			{
				case 'install':
				case 'upgrade':
				case 'refresh':
					$core->setPref('lan_log_list/'.$this->plugFolder, $this->plugFolder);
					$updated = true;
					break;
				case 'uninstall':
					$core->removePref('lan_log_list/'.$this->plugFolder);
					$updated = true;
				break;
			}	
		}
				
	
		if($updated === true)
		{
			$this->log("Prefs saved");
			$core->save(true,false,false);	//FIXME do this quietly without an s-message
		}

		return null;
	}

	/**
	 * Process XML Tag <siteLinks>
	 * @param string $function install|upgrade|refresh|uninstall
	 * @param array $plug_vars
	 * @return null
	 */
	function XmlSiteLinks($function, $plug_vars)
	{

		$this->log("Running ".__FUNCTION__);

		$status = false;

		$mes = e107::getMessage();
		
		if(!empty($this->options['nolinks']))
		{
			return null;
		}



		if($function == 'refresh')
		{
			$mes->addDebug("Checking Plugin Site-links");
			$mes->addDebug(print_a($plug_vars['siteLinks'],true));
		}

		
		$array = $plug_vars['siteLinks'];



		foreach ($array['link'] as $link)
		{
			$attrib 	= $link['@attributes'];
			$linkName 	= (defset($link['@value'])) ? constant($link['@value']) : vartrue($link['@value'],'');
			$remove 	= varset($attrib['deprecate']) == 'true';
			$url 		= vartrue($attrib['url']);
			$perm 		= vartrue($attrib['perm'],'everyone'); 
			$sef		= vartrue($attrib['sef']);
			
			$options 	= array(
				'link_function'	=>	!empty($attrib['function']) ? $plug_vars['folder'].'::'.$attrib['function'] : null,
				'link_owner'	=> 	vartrue($plug_vars['folder']),
				'link_sef'		=> $sef,
				'link_icon'     => vartrue($attrib['icon']),
				'link_description'  => vartrue($attrib['description'])
			);

			if(isset($attrib['category']))
			{
				$options['link_category'] = (int) $attrib['category'];
			}

			switch ($function)
			{
				case 'upgrade':
				case 'install':
				case 'refresh':

					if (!$remove) // Add any non-deprecated link
					{

						if($function == 'refresh')
						{
							$perm = 'nobody';

						}

						$result = $this->manage_link('add', $url, $linkName, $perm, $options);
						if($result !== NULL)
						{
							$status = ($result) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
							$mes->add(EPL_ADLAN_233." {$linkName} URL: [{$url}] ".EPL_ADLAN_252." {$perm} ", $status);
						}					
					}

					if ($function == 'upgrade' && $remove) //remove inactive links on upgrade
					{
						$status = ($this->manage_link('remove', $url, $linkName,false, $options)) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add(EPL_ADLAN_234." {$linkName} URL: [{$url}]", $status);
					}
					break;


				case 'uninstall': //remove all links

					$status = ($this->manage_link('remove', $url, $linkName, $perm, $options)) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
					$mes->add(EPL_ADLAN_234." {$linkName} URL: [{$url}]", $status);
					break;
			}
		}

		return $status === E_MESSAGE_SUCCESS;
	}

	/**
	 * Process XML Tag <adminLinks>
	 * @return null
	 */
	function XmlAdminLinks($function, $tag)
	{
		$this->log("Running ".__FUNCTION__);
		foreach ($tag['link'] as $link)
		{
			$attrib = $link['@attributes'];
			$url = e_PLUGIN_ABS.$this->plugFolder."/".$attrib['url'];
			if (isset($attrib['primary']) && $attrib['primary'] == 'true')
			{
				$this->plugConfigFile = $url;
			}
		}

		return null;
	}


	/**
	 * @param $type
	 * @param $default
	 * @return int|mixed
	 */
	function getPerm($type, $default = 'member')
	{
		
		if(empty($type))
		{
			$type = $default; 	
		}
		
		$plug_perm = array(); 
		$plug_perm['everyone'] 	= e_UC_PUBLIC;
		$plug_perm['guest'] 	= e_UC_GUEST;
		$plug_perm['member'] 	= e_UC_MEMBER;
		$plug_perm['mainadmin'] = e_UC_MAINADMIN;
		$plug_perm['admin'] 	= e_UC_ADMIN;
		$plug_perm['nobody'] 	= e_UC_NOBODY;	
		
		if(isset($plug_perm[$type]))
		{
			return $plug_perm[$type]; 	
		}
		
		return $plug_perm[$default]; 
	}


	// Only 1 category per file-type allowed. ie. 1 for images, 1 for files. 

	/**
	 * @param $function
	 * @param $tag
	 * @return null
	 */
	function XmlMediaCategories($function, $tag)
	{
		$this->log("Running ".__FUNCTION__);
		$mes = e107::getMessage();
	//	print_a($tag);
		
		$folder = $tag['folder'];
		$prevType = "";
	
		
		//print_a($tag);
		switch ($function)
		{
			case 'install':
			case 'refresh':
				$c = 1;
				$i = array('file'=>1, 'image'=>1, 'video'=>1);

				foreach($tag['mediaCategories']['category'] as $v)
				{
					$type = $v['@attributes']['type'];
					
					if(strpos($type, 'image') !== 0 && strpos($type, 'file') !== 0 && strpos($type, 'video') !== 0)
					{
						continue; 	
					}
					
					if($c == 4)
					{
						$mes->addDebug(EPL_ADLAN_244);
						break;
					}
					
				//	$prevType = $type;
									
					$data['owner'] 		= $folder;
					$data['image']		= vartrue($v['@attributes']['image']);
					$data['category'] 	= $folder."_".$type;

					if($i[$type] > 1)
					{
						$data['category'] 	.= "_".$i[$type];
					}

					$data['title'] 		= $v['@value'];
					$data['sef'] 		= vartrue($v['@attributes']['sef']);
				//	$data['type'] = $v['@attributes']['type']; //TODO
					$data['class'] 		= $this->getPerm(varset($v['@attributes']['perm']), 'member');
					
					$status = e107::getMedia()->createCategory($data) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
					$message = e107::getParser()->lanVars(EPL_ADLAN_245,$data['category'],true);
				//	$message = str_replace('[x]', $data['category'], EPL_ADLAN_245);
					$mes->add($message, $status); 				
					e107::getMedia()->import($data['category'],e_PLUGIN.$folder, false,'min-size=20000'); 
					$c++;
					$i[$type]++;
				}	
			
			break;
			
			case 'uninstall': // Probably best to leave well alone
				$status = e107::getMedia()->deleteAllCategories($folder)? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
			//	$message = str_replace('[x]', $folder, EPL_ADLAN_246);
				$message = e107::getParser()->lanVars(EPL_ADLAN_246,$folder,true);
				$mes->add($message, $status);	
			break;
		
		
		}	
		
		return null;
	}


	
	/**
	 * Process XML Tag <bbcodes>
	 * @return null
	 */
	function XmlBBcodes($function, $tag)
	{
		$this->log("Running ".__FUNCTION__);

		switch ($function)
		{
			case 'install': // Probably best to leave well alone
				if(!empty($tag['bbcodes']['@attributes']['imgResize']))
				{
					e107::getConfig('core')->setPref('resize_dimensions/'.$this->plugFolder."-bbcode", array('w'=>300,'h'=>300));
					$this->log('Adding imageResize for: '.$this->plugFolder);
				}		
			break;
			
			case 'uninstall': // Probably best to leave well alone
				if(!empty($tag['bbcodes']['@attributes']['imgResize']))
				{
					//e107::getConfig('core')->removePref('resize_dimensions/'.$this->plugFolder);
					//e107::getConfig('core')->removePref('e_imageresize/'.$this->plugFolder);
					e107::getConfig('core')->removePref('resize_dimensions/'.$this->plugFolder."-bbcode");
					$this->log('Removing imageResize for: '.$this->plugFolder."-bbcode");
				}
			
			break;	
		}
		
             
		return null;

	}

	/**
	 * Process XML Tag <userClasses>
	 * @param string $function install|upgrade|refresh|uninstall
	 * @param array $array
	 * @return null
	 */
	function XmlUserClasses($function, $array)
	{
		$mes = e107::getMessage();
		$this->log("Running ".__FUNCTION__);

		foreach ($array['class'] as $uclass)
		{
			$attrib = $uclass['@attributes'];
			$name = $attrib['name'];
			$description = $attrib['description'];
			$remove = varset($attrib['deprecate']) == 'true';

			switch ($function)
			{
				case 'install':
				case 'upgrade':
				case 'refresh':

					if (!$remove) // Add all active userclasses (code checks for already installed)
					{
						$result = $this->manage_userclass('add', $name, $description);
						if($result !== NULL)
						{
							$status = ($result) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
							$mes->add('Adding Userclass: '.$name, $status);	
						}						
					}

					if ($function == 'upgrade' && $remove) //If upgrading, removing any inactive userclass

					{
						$status = $this->manage_userclass('remove', $name, $description) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add('Removing Userclass: '.$name, $status);
					}

					break;

				case 'uninstall': //If uninstalling, remove all userclasses (active or inactive)

					if (vartrue($this->unInstallOpts['delete_userclasses'], FALSE))
					{
						$status = $this->manage_userclass('remove', $name, $description) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add('Removing Userclass: '.$name, $status);
					}
					else
					{
						$mes->add('Userclass: '.$name.' left in place', E_MESSAGE_DEBUG);
					}

					break;
			}
		}

		return null;
	}


	/**
	 * Process XML Tag <extendedFields>
	 * @param string $function install|upgrade|refresh|uninstall
	 * @param array $array
	 * @return null
	 */
	function XmlExtendedFields($function, $array)
	{
		$this->log("Running ".__FUNCTION__);
		$mes = e107::getMessage();
		$this->setUe();

		$ret = array();

		foreach ($array['field'] as $efield)
		{
			$attrib = $efield['@attributes'];
			$attrib['default'] = varset($attrib['default']);
			
			$type = $this->ue_field_type($attrib);
			$name = $this->ue_field_name($this->plugFolder, $type, $attrib['name']);
			
			//$name = 'plugin_'.$this->plugFolder.'_'.$attrib['name'];
			$source = 'plugin_'.$this->plugFolder;
			$remove = varset($attrib['deprecate']) == 'true';

			if(!isset($attrib['system']))
			{
				 $attrib['system'] = true; // default true
			}
			else
			{
				$attrib['system'] = $attrib['system'] === 'true';
			}

			switch ($function)
			{
				case 'install': // Add all active extended fields
				case 'upgrade':
				case 'refresh':

					if (!$remove)
					{
						//$status = $this->manage_extended_field('add', $name, $type, $attrib['default'], $source) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;

						$status = $this->manage_extended_field('add', $name, $attrib, $source) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add(EPL_ADLAN_249 .' '.$name.' ... ', $status);
					}

					if ($function == 'upgrade' && $remove) //If upgrading, removing any inactive extended fields

					{
						$status = $this->manage_extended_field('remove', $name, $attrib, $source) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add(EPL_ADLAN_250 .' '.$name.' ... ', $status);
					}
					break;

				case 'uninstall': //If uninstalling, remove all extended fields (active or inactive)

					if (vartrue($this->unInstallOpts['delete_xfields'], FALSE))
					{
						$status = ($this->manage_extended_field('remove', $name, $attrib, $source)) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
						$mes->add(EPL_ADLAN_250 .' '.$name.' ... ', $status);
					}
					else
					{
						$mes->add(EPL_ADLAN_251 .' '.$name, E_MESSAGE_SUCCESS);
					}
					break;

				case 'test': // phpunit
					$ret[] = array('name' => $name, 'attrib' => $attrib, 'source' => $source);
				break;
			}
		}

		if(!empty($ret))
		{
			return $ret;
		}

		return null;
	}


	/**
	 * Process XML tags <mainPrefs> and <pluginPrefs>
	 * @param string $mode 'core' or the folder name of the plugin.
	 * @param string $function install|uninstall|upgrade|refresh
	 * @param array $prefArray XML array of prefs. eg. mainPref() or pluginPref();
	 * @return null
	 */
	function XmlPrefs($mode = 'core', $function='', $prefArray=array())
	{
		$this->log("Running ".__FUNCTION__);

		$mes = e107::getMessage();

		if(empty($prefArray))
		{
			return null;
		}

		$config = ($mode === 'core') ? e107::getConfig('core') : e107::getPlugConfig($mode);

		foreach ($prefArray['pref'] as $tag)
		{
			$key = varset($tag['@attributes']['name']);
			$value = varset($tag['@value']);

		//	$this->log("&nbsp;   Pref:  ".$key." => ".$value);
			
			if(strpos($value,"e_UC_") === 0) // Convert Userclass constants.
			{
				$value = constant($value);	
			}
			elseif($tmp = e107::unserialize($value)) // check for array data and convert when required. .
			{
				$value = $tmp;
			}
			
			$remove = varset($tag['@attributes']['deprecate']) == 'true';

			if (varset($tag['@attributes']['value']))
			{
				$mes->addError("Deprecated plugin.xml spec. found. Use the following format: ".htmlentities("<pref name='name'>value</pref>"));
			}

			switch ($function)
			{
				case 'install':
				case 'upgrade':
					$ret = $config->add($key, $value);
					if($ret->isModified())
					{
						$mes->addSuccess(EPL_ADLAN_241, $key);	
					}								
					break;

				
				case 'refresh':
					if ($remove) // remove active='false' prefs.

					{
						$config->remove($key);
						$mes->addSuccess(EPL_ADLAN_242, $key);
					}
					else
					{
						$config->update($key, $value);
						$mes->addSuccess(EPL_ADLAN_243, $key);
					}

					break;

				case 'uninstall':
					$config->remove($key);
					$mes->addSuccess(EPL_ADLAN_242, $key);
					$this->log("Removing Pref: ".$key);
					break;
			}
		}

		if ($mode != "core") // Do only one core pref save during install/uninstall etc.
		{
			$config->save(true, false, false);
		}

		return null;
	}

	/**
	 *
	 * @param object $path [unused]
	 * @param object $what install|uninstall|upgrade
	 * @param object $when pre|post
	 * @param array $callbackData callback method arguments
	 * @return boolean FALSE
	 */
	function execute_function($path = null, $what = '', $when = '', $callbackData = null)
	{
		$mes = e107::getMessage();

		if($path == null)
		{
			$path = $this->plugFolder;	
		}

		$class_name = $path."_setup"; // was using $this->pluginFolder; 
		$method_name = $what."_".$when;


			// {PLUGIN}_setup.php should ALWAYS be the name of the file.. 


	//	if (varset($this->plug_vars['@attributes']['setupFile']))
	//	{
	//		$setup_file = e_PLUGIN.$this->plugFolder.'/'.$this->plug_vars['@attributes']['setupFile'];
	//	}
	//	else
	//	{
			$setup_file = e_PLUGIN.$path.'/'.$path.'_setup.php';
	//	}



		if(!is_readable($setup_file) && substr($path,-5) == "_menu")
		{
			$setup_file = e_PLUGIN.$path.'/'.str_replace("_menu","",$path).'_setup.php';
		}

		if(deftrue('E107_DBG_INCLUDES'))
		{
			e107::getMessage()->addDebug("Checking for SetUp File: ".$setup_file);
		}

		if (is_readable($setup_file))
		{
			if(e_PAGE == 'e107_update.php' && E107_DBG_INCLUDES)
			{
				$mes->addDebug("Found setup file <b>".$path."_setup.php</b> ");
			}

			include_once($setup_file);


			if (class_exists($class_name))
			{
				$obj = new $class_name;
			//	$obj->version_from = $this; // Not used?

				if (method_exists($obj, $method_name))
				{
					if(e_PAGE == 'e107_update.php' && E107_DBG_INCLUDES)
					{
						$mes->addDebug("Executing setup function <b>".$class_name." :: ".$method_name."()</b>");
					}
					if(null !== $callbackData) return call_user_func_array(array($obj, $method_name), $callbackData);
					return call_user_func(array($obj, $method_name), $this);
				}
				else
				{
					if(e_PAGE == 'e107_update.php' && E107_DBG_INCLUDES)
					{
						$mes->addDebug("Setup function ".$class_name." :: ".$method_name."() NOT found.");
					}
					return FALSE;
				}
			}
			else
			{
			//	$mes->add("Setup Class ".$class_name." NOT found.", E_MESSAGE_DEBUG);
				return FALSE;
			}
		}
	//	else
	//	{
			//$mes->add("Optional Setup File NOT Found ".$path."_setup.php ", E_MESSAGE_DEBUG);
	//	}

		return FALSE; // IMPORTANT.
	}

/* @deprecated
	// @deprecated - See XMLPrefs();
	function parse_prefs($pref_array, $mode = 'simple')
	{
		$ret = array();
		if (!isset($pref_array[0]))
		{
			$pref_array = array($pref_array);
		}
		if (is_array($pref_array))
		{
			foreach ($pref_array as $k => $p)
			{
				$attrib = $p['@attributes'];
				if (isset($attrib['type']) && $attrib['type'] == 'array')
				{
					$name = $attrib['name'];
					$tmp = $this->parse_prefs($pref_array[$k]['key']);
					$ret['all'][$name] = $tmp['all'];
					$ret['active'][$name] = $tmp['active'];
					$ret['inactive'][$name] = $tmp['inactive'];
				}
				else
				{
					$ret['all'][$attrib['name']] = $attrib['value'];
					if (!isset($attrib['active']) || $attrib['active'] == 'true')
					{
						$ret['active'][$attrib['name']] = $attrib['value'];
					}
					else
					{
						$ret['inactive'][$attrib['name']] = $attrib['value'];
					}
				}
			}
		}
		return $ret;
	}

*/

	function install_plugin_php($id)
	{
		$function = 'install';
		$sql = e107::getDb();
		$mes = e107::getMessage();
		$mySQLprefix = MPREFIX; // Fix for some plugin.php files.

		$this->log("Running Legacy Plugin: ".$function);

		if(is_array($id))
		{
			$plug = $id;	
			$id = $plug['plugin_id'];
		}
		else
		{	
			$plug = e107plugin::getPluginRecord($id);
		}
		
		$_path = e_PLUGIN.$plug['plugin_path'].'/';

		$plug['plug_action'] = 'install';

		$this->parse_plugin_php($plug['plugin_path']);
		$plug_vars = $this->plug_vars;

		$eplug_folder = '';
		$text = '';

		include($_path.'plugin.php');

		$func = $eplug_folder.'_install';
		if (function_exists($func))
		{
			$text .= call_user_func($func);
		}

		if(!empty($eplug_tables) && is_array($eplug_tables))
		{
			$result = $this->manage_tables('add', $eplug_tables);
			if ($result === true)
			{
				$text .= EPL_ADLAN_19.'<br />';
				$this->log("Tables added");
				$mes->addSuccess(EPL_ADLAN_19);
			}
			else
			{
				$this->log("Unable to create tables for this plugin."); // NO LANS - debug info!
				$mes->addError(EPL_ADLAN_18);

			}
		}

		/*		if (is_array($eplug_prefs))
		 {
		 $this->manage_prefs('add', $eplug_prefs);
		 $text .= EPL_ADLAN_8.'<br />';
		 }*/

		if (varset($plug_vars['mainPrefs'])) //Core pref items <mainPrefs>
		{
			$this->XmlPrefs('core', $function, $plug_vars['mainPrefs']);
			$this->log("Prefs added");
			//$text .= EPL_ADLAN_8.'<br />';
		}

		if (!empty($eplug_array_pref) && is_array($eplug_array_pref))
		{
			foreach ($eplug_array_pref as $key => $val)
			{
				$this->manage_plugin_prefs('add', $key, $eplug_folder, $val);
			}
			$this->log("Adding Prefs: ". print_r($eplug_array_pref, true));
		}

		if (varset($plug_vars['siteLinks']))
		{
			$this->XmlSiteLinks($function, $plug_vars);
		}

		if (varset($plug_vars['userClasses']))
		{
			$this->XmlUserClasses($function, $plug_vars['userClasses']);
		}

		$this->manage_search('add', $eplug_folder);

		$this->manage_notify('add', $eplug_folder);

		$this->addonMenu($plug_vars['folder'], $function, $plug_vars['files']);

		$eplug_addons = $this->getAddons($eplug_folder);

		$sql->createQueryBuilder()->update('plugin')->set('plugin_installflag', 1)->set('plugin_addons', $eplug_addons)->where('plugin_id', (int) $id)->execute();

		$p_installed = e107::getPref('plug_installed', array()); // load preference;
		$p_installed[$plug['plugin_path']] = $plug['plugin_version'];

		e107::getConfig('core')->setPref('plug_installed', $p_installed);
		
		$this->rebuildUrlConfig();
		
		e107::getConfig('core')->save();

	//	$this->save_addon_prefs('update');
		e107::getPlug()->clearCache()->buildAddonPrefLists();

		$text .= (isset($eplug_done) ? "<br />{$eplug_done}" : "<br />".LAN_INSTALL_SUCCESSFUL);

		if (!empty($eplug_conffile))
		{
			$text .= "<br /><a class='btn btn-primary' href='".e_PLUGIN.$eplug_folder."/".$eplug_conffile."'>".LAN_CONFIGURE."</a>";
		}

		// Event triggering after plugin installation.
		$event = e107::getEvent();
		$event->trigger('admin_plugin_install', $plug);

		return $text;
	}

	/**
	 * BC Alias for install();
	 */
	public function install_plugin($id)
	{
		global $sysprefs, $mySQLprefix;
		return $this->install($id);	
		
	}

	/**
	 * Refresh Plugin Info, Install flag, e_xxx, ignore existing tables. etc. 
	 *
	 * @param int $dir - plugin folder. 
	 */
	function refresh($dir)
	{
		if(empty($dir))
		{
			return null;
		}	
		
		global $sysprefs, $mySQLprefix;

		$text = '';
		
		$ns = e107::getRender();
		$sql = e107::getDb();
		$tp = e107::getParser();		
		
		$plug = e107plugin::getPluginRecord($dir);
		
	//	$this->options = array('nolinks'=>true);
		
		if(!is_array($plug))
		{
			return "'{$dir}' is missing from the plugin db table";
		}
		
		$_path = e_PLUGIN.$plug['plugin_path'].'/';
		
		if (file_exists($_path.'plugin.xml'))
		{
			$this->install_plugin_xml($plug, 'refresh');
		}
		else
		{
			e107::getMessage()->addDebug("Missing xml file at : ".$_path."plugin.xml");
			$text = EPL_ADLAN_21;
			
		}

		e107::getMessage()->addDebug("Running Refresh of ".$_path);

	//	$this->save_addon_prefs();
		e107::getPlug()->clearCache()->buildAddonPrefLists();

		e107::getPlug()->clearCache();

		return $text;
	}


	/**
	 * Installs a plugin by ID or folder name
	 *
	 * @param int|string $id
	 * @param array $options (currently only 'nolinks' - set to true to prevent sitelink creation during install)
	 */
	function install($id, $options = array())
	{
		global $sysprefs, $mySQLprefix;
		$this->log("Running ".__METHOD__);

		$ns = e107::getRender();
		$sql = e107::getDb();
		$tp = e107::getParser();
		
		$this->options = $options;
		

		$text = '';

		e107::getPlug()->clearCache();

		// install plugin ...
		$plug = e107plugin::getPluginRecord($id);

		// XXX: The code below does not actually check if the plugin is in the database table.
		if(!is_array($plug))
		{
			$message = $id." is missing from the plugin db table";
			$this->log($message);
			return $message;
		}
		// XXX: The code above does not actually check if the plugin is in the database table.
		
		$plug['plug_action'] = !empty($options['function']) ? $options['function'] : 'install';

		if (!vartrue($plug['plugin_installflag']))
		{
			$_path = e_PLUGIN.$plug['plugin_path'].'/';

			$this->log("Installing: ".$plug['plugin_path']);
			
			if (file_exists($_path.'plugin.xml'))
			{
				
				$text = $this->install_plugin_xml($plug, 'install');
			}
			elseif (file_exists($_path.'plugin.php'))
			{
				$text = $this->install_plugin_php($plug);
			}
		}
		else
		{
			$text = EPL_ADLAN_21;
			
		}

		$this->log("Installation completed"); // no LANs

		e107::getPlug()->clearCache();

		return $text;
	}


	/**
	 * @param $id
	 * @param $options
	 * @return false|string
	 */
	public function uninstall($id, $options = array())
	{
		$pref = e107::getPref();
		$admin_log = e107::getLog();
		$plugin = e107::getPlugin();
		$tp = e107::getParser();

		$sql = e107::getDb();
		$plug = e107plugin::getPluginRecord($id);

		$this->log("Uninstalling :" . $plug['plugin_path'] . " with options: " . print_r($options, true));

		$this->log("e107plugin::getPluginRecord() returned: " . print_r($plug, true));

		// Check if plugin is being used by another plugin before uninstalling it.
		if (isset($plug['plugin_path']))
		{
			if ($this->isUsedByAnotherPlugin($plug['plugin_path']))
			{
				$this->action = 'installed'; // Render plugin list.
				return false;
			}
		}

		$text = '';
		//Uninstall Plugin
		$eplug_folder = $plug['plugin_path'];
		if ($plug['plugin_installflag'] == true)
		{
			$this->log("plugin_installflag = true, proceeding to uninstall");

			$_path = e_PLUGIN . $plug['plugin_path'] . '/';

			if (file_exists($_path . 'plugin.xml'))
			{
				if(isset($_POST['uninstall_confirm']))
				{
					unset($_POST['uninstall_confirm']);
				}
				$this->install_plugin_xml($plug, 'uninstall', $options); //$_POST must be used.
			}
			else
			{    // Deprecated - plugin uses plugin.php
				$eplug_table_names = null;
				$eplug_prefs = null;
				$eplug_comment_ids = null;
				$eplug_array_pref = null;
				$eplug_menu_name = null;
				$eplug_link = null;
				$eplug_link_url = null;
				$eplug_link_name = null;
				$eplug_userclass = null;
				$eplug_version = null;

				include(e_PLUGIN . $plug['plugin_path'] . '/plugin.php');

				$func = $eplug_folder . '_uninstall';
				if (function_exists($func))
				{
					$text .= call_user_func($func);
				}

				if (!empty($options['delete_tables']))
				{

					if (is_array($eplug_table_names))
					{
						$result = $this->manage_tables('remove', $eplug_table_names);
						if ($result !== TRUE)
						{
							$text .= EPL_ADLAN_27 . ' <b>' . MPREFIX . $result . '</b> - ' . EPL_ADLAN_30 . '<br />';
							$this->log("Unable to delete table."); // No LANS
						}
						else
						{
							$text .= EPL_ADLAN_28 . "<br />";
							$this->log("Deleting tables."); // NO LANS
						}
					}
				}
				else
				{
					$text .= EPL_ADLAN_49 . "<br />";
					$this->log("Tables left intact by request."); // No LANS
				}

				if (is_array($eplug_prefs))
				{
					$this->manage_prefs('remove', $eplug_prefs);
					$text .= EPL_ADLAN_29 . "<br />";
				}

				if (is_array($eplug_comment_ids))
				{
					$text .= ($this->manage_comments('remove', $eplug_comment_ids)) ? EPL_ADLAN_50 . "<br />" : "";
				}

				if (is_array($eplug_array_pref))
				{
					foreach ($eplug_array_pref as $key => $val)
					{
						$this->manage_plugin_prefs('remove', $key, $eplug_folder, $val);
					}
				}
				/*
									if ($eplug_menu_name)
									{
										$sql->delete('menus', "menu_name='{$eplug_menu_name}' ");
									}*/
				$folderFiles = scandir(e_PLUGIN . $plug['plugin_path']);
				$this->addonMenu($eplug_folder, 'uninstall', $folderFiles);

				if ($eplug_link)
				{
					$this->manage_link('remove', $eplug_link_url, $eplug_link_name);
				}

				if ($eplug_userclass)
				{
					$this->manage_userclass('remove', $eplug_userclass);
				}

				$sql->createQueryBuilder()->update('plugin')->set('plugin_installflag', 0)->set('plugin_version', (string) $eplug_version)->where('plugin_path', (string) $eplug_folder)->execute();
				$this->manage_search('remove', $eplug_folder);

				$this->manage_notify('remove', $eplug_folder);

				// it's done inside install_plugin_xml(), required only here
				if (isset($pref['plug_installed'][$plug['plugin_path']]))
				{
					unset($pref['plug_installed'][$plug['plugin_path']]);
				}
				e107::getConfig('core')->setPref($pref);
				$this->rebuildUrlConfig();
				e107::getConfig('core')->save(false, true, false);

				e107::getPlug()->clearCache()->buildAddonPrefLists();
				e107::getEvent()->trigger('admin_plugin_uninstall', $plug);
			}

			$logInfo = deftrue($plug['plugin_name'], $plug['plugin_name']) . " v" . $plug['plugin_version'] . " ({e_PLUGIN}" . $plug['plugin_path'] . ")";
			e107::getLog()->add('PLUGMAN_03', $logInfo, E_LOG_INFORMATIVE, '');
		}
		else
		{
			$this->log("plugin_installflag = false, uninstall skipped.");
		}

		if (!empty($options['delete_files']) && ($plug['plugin_installflag'] == true))
		{
			if (!empty($eplug_folder))
			{
				$result = e107::getFile()->rmtree(e_PLUGIN . $eplug_folder);
				e107::getDb()->createQueryBuilder()->delete('plugin')->where('plugin_path', $eplug_folder)->execute();
				$text .= ($result ? '<br />' . EPL_ADLAN_86 . ' ' . e_PLUGIN . $eplug_folder : '<br />' . EPL_ADLAN_87 . '<br />' . EPL_ADLAN_31 . ' <b>' . e_PLUGIN . $eplug_folder . '</b> ' . EPL_ADLAN_32);
			}
		}
		else
		{
			$text .= '<br />' . EPL_ADLAN_31 . ' <b>' . e_PLUGIN . $eplug_folder . '</b> ' . EPL_ADLAN_32;
		}

		e107::getPlug()->clearCache()->buildAddonPrefLists();
		(new e107\Admin\AddonUpdateStatus(e107::getCache(), e107::getSession()))->clear();

		//	$this->save_addon_prefs('update');

		$this->log("Uninstall completed");


		return $text;
	}





	/**
	 *	scan the plugin table and create path-array-prefs for each addon.
	 *  @deprecated Replaced by e107::getPlug()->clearCache()->buildAddonPrefLists()
	 *	@param string $mode = install|upgrade|refresh|uninstall - defines the intent of the call
	 *
	 *	'upgrade' and 'refresh' are very similar in intent, and often take the same actions:
	 *		'upgrade' signals a possible change to the installed list of plugins - usually an upgrade
	 *		'refresh' validates the stored data for existing plugins, recreating any that has gone missing
	 */
	function save_addon_prefs($mode = 'upgrade') 
	{
		$this->log('Running save_addon_prefs('.$mode.')');


		
		$sql = e107::getDb();
		$core = e107::getConfig('core');

		foreach ($this->plugin_addons as $var) // clear all existing prefs.

		{
			$core->update($var.'_list', "");
		}
		
		// reset
		$core->set('bbcode_list', array())
			 ->set('shortcode_legacy_list', array())
			 ->set('shortcode_list', array());
		
		$rows = $sql->createQueryBuilder()
			->select('*')->from('plugin')
			->where('plugin_addons', '!=', '')
			->orderBy('plugin_path', 'ASC')
			->fetchAll();

			foreach ($rows as $row)
			{
				$is_installed = ($row['plugin_installflag'] == 1);
				$tmp = explode(",", $row['plugin_addons']);
				$path = $row['plugin_path'];
				
				if ($is_installed)
				{
					foreach ($tmp as $val)
					{
						if (strpos($val, 'e_') === 0)
						{
							// $addpref[$val."_list"][$path] = $path;
							$core->setPref($val.'_list/'.$path, $path);
						}
					}
				}

				// search for .bb and .sc files.
				$scl_array = array();
				$sc_array = array();
				$bb_array = array();
				$sql_array = array();

				foreach ($tmp as $adds)
				{
					// legacy shortcodes - plugin root *.sc files
					if (substr($adds, -3) === ".sc")
					{
						$sc_name = (string) substr($adds, 0, -3); // remove the .sc
						if ($is_installed)
						{
							$scl_array[$sc_name] = "0"; // default userclass = e_UC_PUBLIC
						}
						else
						{
							$scl_array[$sc_name] = e_UC_NOBODY; // register shortcode, but disable it
						}
					}
					// new shortcodes location - shortcodes/single/*.php
					elseif (strpos($adds, "sc_") === 0)
					{
						$sc_name = (string) substr((string) substr($adds, 3), 0, -4); // remove the sc_ and .php
						
						if ($is_installed)
						{
							$sc_array[$sc_name] = "0"; // default userclass = e_UC_PUBLIC
						}
						else
						{
							$sc_array[$sc_name] = e_UC_NOBODY; // register shortcode, but disable it
						}
					}
					
					if($is_installed)
					{
						// simple bbcode
						if(substr($adds,-3) == ".bb")
						{
							$bb_name = (string) substr($adds, 0,-3); // remove the .bb
	                    	$bb_array[$bb_name] = "0"; // default userclass.
						}
						// bbcode class
						elseif(strpos($adds, "bb_") === 0 && substr($adds, -4) == ".php")
						{
							$bb_name = (string) substr($adds, 0,-4); // remove the .php
							$bb_name = (string) substr($bb_name, 3);
	                    	$bb_array[$bb_name] = "0"; // TODO - instance and getPermissions() method
						}
					}

					if ($is_installed && (substr($adds, -4) == "_sql"))
					{
						$core->setPref('e_sql_list/'.$path, $adds);
					}
				}
				
				// Build Bbcode list (will be empty if plugin not installed)
				if (count($bb_array) > 0)
				{
					ksort($bb_array);
					$core->setPref('bbcode_list/'.$path, $bb_array);
				}

				// Build shortcode list - do if uninstalled as well
				if (count($scl_array) > 0)
				{
					ksort($scl_array);
					$core->setPref('shortcode_legacy_list/'.$path, $scl_array);
				}
				
				if (count($sc_array) > 0)
				{
					ksort($sc_array);
					$core->setPref('shortcode_list/'.$path, $sc_array);
				}
			}

		$core->save(FALSE, false, false);
/*
		if ($this->manage_icons())
		{
			// 	echo 'IT WORKED';
			}
		else
		{
			// echo "didn't work!";
			}*/

		return null;
	}

	/**
	 * @return array
	 */
	public function getAddonsList()
	{
		$list = array_diff($this->plugin_addons,$this->plugin_addons_deprecated);
		sort($list);

		return $list;
	}

	/**
	 * @param $v
	 * @return mixed|string|null
	 */
	public function getAddonsDiz($v)
	{
		if(!empty($this->plugin_addons_diz[$v]))
		{
			return $this->plugin_addons_diz[$v];
		}

		return null;

	}


	// return a list of available plugin addons for the specified plugin. e_xxx etc.
	// $debug = TRUE - prints diagnostics
	// $debug = 'check' - checks each file found for php tags - prints 'pass' or 'fail'
	/**
	 * @param $plugin_path
	 * @param $debug
	 * @return string
	 */
	function getAddons($plugin_path, $debug = FALSE)
	{
		$fl = e107::getFile();
		$mes = e107::getMessage();

		$p_addons = array();


		foreach ($this->plugin_addons as $addon) //Find exact matches only.
		{
			//	if(preg_match("#^(e_.*)\.php$#", $f['fname'], $matches))

			$addonPHP = $addon.".php";

			if (is_readable(e_PLUGIN.$plugin_path."/".$addonPHP))
			{
				if ($debug === 'check')
				{
					$passfail = '';
					$file_text = file_get_contents(e_PLUGIN.$plugin_path."/".$addonPHP);
					if ((strpos($file_text, '<' . '?php') !== 0) || ((substr($file_text, -2, 2) != '?'.'>') && (strrpos($file_text, '?'.'>') !== FALSE)))
					{
						$passfail = '<b>fail</b>';
					}
					else
					{
						$passfail = 'pass';
					}
					echo $plugin_path."/".$addon.".php - ".$passfail."<br />";
				}
				// $mes->add('Detected addon: <b>'.$addon.'</b>', E_MESSAGE_DEBUG);

				$p_addons[] = $addon;
			}
		}

		// Grab List of Shortcodes & BBcodes
		$shortcodeLegacyList = $fl->get_files(e_PLUGIN.$plugin_path, '\.sc$', "standard", 1);
		$shortcodeList = $fl->get_files(e_PLUGIN.$plugin_path.'/shortcodes/single', '\.php$', "standard", 1);
		
		$bbcodeList		= $fl->get_files(e_PLUGIN.$plugin_path, '\.bb$', "standard", 1);
		$bbcodeClassList= $fl->get_files(e_PLUGIN.$plugin_path, '^bb_(.*)\.php$', "standard", 1);
		$bbcodeList = array_merge($bbcodeList, $bbcodeClassList);
		
		$sqlList = $fl->get_files(e_PLUGIN.$plugin_path, '_sql\.php$', "standard", 1);
		
		// Search Shortcodes
		foreach ($shortcodeLegacyList as $sc)
		{
			if (is_readable(e_PLUGIN.$plugin_path."/".$sc['fname']))
			{
				$p_addons[] = $sc['fname'];
			}
		}
		foreach ($shortcodeList as $sc)
		{
			if (is_readable(e_PLUGIN.$plugin_path."/shortcodes/single/".$sc['fname']))
			{
				$p_addons[] = 'sc_'.$sc['fname'];
			}
		}

		// Search Bbcodes.
		foreach ($bbcodeList as $bb)
		{
			if (is_readable(e_PLUGIN.$plugin_path."/".$bb['fname']))
			{
				$p_addons[] = $bb['fname'];
			}
		}

		// Search _sql files.
		foreach ($sqlList as $esql)
		{
			if (is_readable(e_PLUGIN.$plugin_path."/".$esql['fname']))
			{
				$fname = str_replace(".php", "", $esql['fname']);
				if (!in_array($fname, $p_addons))
					$p_addons[] = $fname; // Probably already found - avoid duplication
				}
		}

		if ($debug == true)
		{
			echo $plugin_path." = ".implode(",", $p_addons)."<br />";
		}

		$this->log("Detected Addons: ".print_r($p_addons,true));

		return implode(",", $p_addons);
	}


	/**
	 * Check Plugin Addon for errors. 
	 * @return array|int array or numeric. 0 = OK, 1 = Fail, 2 = inaccessible
	 */
	function checkAddon($plugin_path, $e_xxx) 
	{ 
	
		if (is_readable(e_PLUGIN.$plugin_path."/".$e_xxx.".php"))
		{
			$content = file_get_contents(e_PLUGIN.$plugin_path."/".$e_xxx.".php");	
		}
		else 
		{
			return 2;
		}
	
		if(substr($e_xxx, - 4, 4) == '_sql')
		{
			
			if(strpos($content,'INSERT INTO')!==false)
			{
				return array('type'=> 'error', 'msg'=>"INSERT sql commands are not permitted here. Use a ".$plugin_path."_setup.php file instead.");	
			}
			else 
			{
				return 0;	
			}
		}

		// Generic markup check
		if ((strpos($content, '<' . '?php') !== 0) || ((substr($content, -2, 2) != '?'.'>') && (strrpos($content, '?'.'>') !== FALSE)))
		{
			return 1;
		}

		
		if($e_xxx == 'e_meta' && strpos($content,'<script')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Contains script tags. Use e_header.php with the e107::js() function instead.");		
		}
		
				
		if($e_xxx == 'e_latest' && strpos($content,'<div')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Using deprecated method. See e_latest.php in the forum plugin for an example.");	
		}

		if($e_xxx == 'e_status' && strpos($content,'<div')!==false)
		{
			return array('type'=> 'warning', 'msg'=>"Using deprecated method. See e_status.php in the forum plugin for an example.");	
		}
					
		
		return 0;
	}

	// Entry point to read plugin configuration data

	/**
	 * @param $plugName
	 * @param $force
	 * @return bool|string
	 */
	function parse_plugin($plugName, $force = false)
	{
		$ret = "";

		if (isset($this->parsed_plugin[$plugName]) && $force != true)
		{
			$this->plug_vars = $this->parsed_plugin[$plugName];
			return true;
		}
		unset($this->parsed_plugin[$plugName]); // In case forced parsing which fails
		if (file_exists(e_PLUGIN.$plugName.'/plugin.xml'))
		{
			$ret = $this->parse_plugin_xml($plugName);
		}
		elseif (file_exists(e_PLUGIN.$plugName.'/plugin.php'))
		{
			$ret = $this->parse_plugin_php($plugName);
		}
		if ($ret == true)
		{
			$this->parsed_plugin[$plugName] = $this->plug_vars;
		}

		return $ret;
	}
	
	// return the Icon of the 

	/**
	 * @param $plugName
	 * @param $size
	 * @param $defaultOverride
	 * @return false|mixed|string|null
	 */
	function getIcon($plugName='', $size=32, $defaultOverride=false)
	{
		if(!$plugName) return false;
		
		$tp = e107::getParser();
		
		if(!isset($this->parsed_plugin[$plugName]))
		{
			 $this->parse_plugin($plugName,true);

		}

		$plug_vars = $this->parsed_plugin[$plugName];

			
		//return print_r($plug_vars,TRUE);

			
		$sizeArray = array(32=>'icon', 16=>'iconSmall');
		$default = ($size == 32) ? $tp->toGlyph('e-cat_plugins-32') : "<img class='icon S16' src='".defset('E_16_CAT_PLUG')."' alt='' />";
		$sz = $sizeArray[$size];
		
		$icon_src = e_PLUGIN.$plugName."/".$plug_vars['administration'][$sz];
		$plugin_icon = $plug_vars['administration'][$sz] ? "<img src='{$icon_src}' alt='' class='icon S".intval($size)."' />" : $default;

     	if($defaultOverride !== false && $default === $plugin_icon)
        {
            return $defaultOverride;
        }


		
     	return $plugin_icon;
	}
	
	

	// Called to parse the (deprecated) plugin.php file

	/**
	 * @param $plugName
	 * @return bool
	 */
	function parse_plugin_php($plugName)
	{
		$tp = e107::getParser();
		$sql = e107::getDb(); // in case it is used inside plugin.php

		$PLUGINS_FOLDER = '{e_PLUGIN}'; // Could be used in plugin.php file.

		$eplug_conffile     = null;
		$eplug_table_names  = null;
		$eplug_prefs        = null;
		$eplug_module       = null;
		$eplug_userclass    = null;
		$eplug_status       = null;
		$eplug_latest       = null;
		$eplug_icon         = null;
		$eplug_icon_small   = null;

		e107::getDebug()->log("Legacy Plugin Parse (php): ".$plugName);

		ob_start();
		include(e_PLUGIN.$plugName.'/plugin.php');
	//	if (include(e_PLUGIN.$plugName.'/plugin.php'))
	//	{
			//$mes->add("Loading ".e_PLUGIN.$plugName.'/plugin.php', E_MESSAGE_DEBUG);
	//	}
		ob_end_clean();
		$ret = array();

		//		$ret['installRequired'] = ($eplug_conffile || is_array($eplug_table_names) || is_array($eplug_prefs) || is_array($eplug_sc) || is_array($eplug_bb) || $eplug_module || $eplug_userclass || $eplug_status || $eplug_latest);

		$ret['@attributes']['name'] = varset($eplug_name);
		$ret['@attributes']['lang'] = varset($eplug_name);
		$ret['@attributes']['version'] = varset($eplug_version);
		$ret['@attributes']['date'] = varset($eplug_date);
		$ret['@attributes']['compatibility'] = varset($eplug_compatible);
		$ret['@attributes']['installRequired'] = ($eplug_conffile || is_array($eplug_table_names) || is_array($eplug_prefs) || $eplug_module || $eplug_userclass || $eplug_status || $eplug_latest) ? 'true' : '';
		$ret['@attributes']['xhtmlcompliant'] = vartrue($eplug_compliant) ? 'true' : '';
		$ret['folder'] = (varset($eplug_folder)) ? $eplug_folder : $plugName;

		$ret['author']['@attributes']['name'] = varset($eplug_author);
		$ret['author']['@attributes']['url'] = varset($eplug_url);
		$ret['author']['@attributes']['email'] = varset($eplug_email);
		$ret['description']['@value'] = varset($eplug_description);
		$ret['description']['@attributes']['lang'] = varset($eplug_description);

		$ret['category'] = varset($eplug_category) ? $this->manage_category($eplug_category) : "misc";
		$ret['readme'] = varset($eplug_readme);

		$ret['menuName'] = varset($eplug_menu_name);


		if (!empty($eplug_prefs) && is_array($eplug_prefs))
		{
			$c = 0;
			foreach($eplug_prefs as $name => $value)
			{
				$ret['mainPrefs']['pref'][$c]['@attributes']['name'] = $name;
				$ret['mainPrefs']['pref'][$c]['@value'] = $value;
				$c++;
			}
		}

		// For BC.
		$ret['administration']['icon'] = str_replace($plugName."/","",varset($eplug_icon));
		$ret['administration']['caption'] = varset($eplug_caption);
		$ret['administration']['iconSmall'] = str_replace($plugName."/","",varset($eplug_icon_small));
		$ret['administration']['configFile'] = varset($eplug_conffile);

		if(varset($eplug_conffile))
		{
			$ret['adminLinks']['link'][0]['@attributes']['url'] = varset($eplug_conffile);
			$ret['adminLinks']['link'][0]['@attributes']['description'] = LAN_CONFIGURE;
			$ret['adminLinks']['link'][0]['@attributes']['icon'] = str_replace($plugName."/","",$eplug_icon);
			$ret['adminLinks']['link'][0]['@attributes']['iconSmall'] = str_replace($plugName."/","",$eplug_icon_small);
			$ret['adminLinks']['link'][0]['@attributes']['primary'] = 'true';
		}
		if(!empty($eplug_link) && varset($eplug_link_name) && varset($eplug_link_url))
		{
			$ret['siteLinks']['link'][0]['@attributes']['url'] = $tp->createConstants($eplug_link_url, 1);
			$ret['siteLinks']['link'][0]['@attributes']['perm'] = varset($eplug_link_perms);
			$ret['siteLinks']['link'][0]['@value'] = varset($eplug_link_name);
		}

		if(!empty($eplug_userclass) && !empty($eplug_userclass_description))
		{
			$ret['userClasses']['class'][0]['@attributes']['name'] = $eplug_userclass;
			$ret['userClasses']['class'][0]['@attributes']['description'] = $eplug_userclass_description;
		}

		$ret['files'] = preg_grep('/^([^.])/', scandir(e_PLUGIN.$plugName,SCANDIR_SORT_ASCENDING));


		// Set this key so we know the vars came from a plugin.php file
		// $ret['plugin_php'] = true; // Should no longer be needed. 
		$this->plug_vars = $ret;


		return true;
	}

	// Called to parse the plugin.xml file if it exists

	/**
	 * @deprecated To eventually be replaced by e_plugin::parse_plugin_xml.
	 * @param      $plugName
	 * @param null $where
	 * @return bool
	 */
	function parse_plugin_xml($plugName, $where = null)
	{

		$tp = e107::getParser();
		//	loadLanFiles($plugName, 'admin');					// Look for LAN files on default paths
		$xml = e107::getXml();
		$mes = e107::getMessage();

		if(E107_DEBUG_LEVEL > 0)
		{
			$dbgArr = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,3);
			unset($dbgArr[0]);
			e107::getDebug()->log("Legacy Plugin Parse (xml): ".$plugName. print_a($dbgArr,true));
		}



		//	$xml->setOptArrayTags('extendedField,userclass,menuLink,commentID'); // always arrays for these tags.
		//	$xml->setOptStringTags('install,uninstall,upgrade');
		if(null === $where) $where = 'plugin.xml';

		$this->plug_vars = $xml->loadXMLfile(e_PLUGIN.$plugName.'/'.$where, 'advanced');
		
		if ($this->plug_vars === FALSE)
		{
			$mes->addError("Error reading {$plugName}/plugin.xml");
			return FALSE;
	}

		$this->plug_vars['folder'] = $plugName; // remove the need for <folder> tag in plugin.xml.
		$this->plug_vars['category'] = (isset($this->plug_vars['category'])) ? $this->manage_category($this->plug_vars['category']) : "misc";
		$this->plug_vars['files'] = preg_grep('/^([^.])/', scandir(e_PLUGIN.$plugName,SCANDIR_SORT_ASCENDING));


		if(varset($this->plug_vars['description']))
		{
			if (is_array($this->plug_vars['description']))
			{
				if (isset($this->plug_vars['description']['@attributes']['lan']) && defined($this->plug_vars['description']['@attributes']['lan']))
				{
					// Pick up the language-specific description if it exists.
					$this->plug_vars['description']['@value'] = constant($this->plug_vars['description']['@attributes']['lan']);
}
			}
			else
			{
				$diz = $this->plug_vars['description'];
				unset($this->plug_vars['description']);
				
				$this->plug_vars['description']['@value'] = $diz;		
			}
		}
		
	
		 // Very useful debug code.to compare plugin.php vs plugin.xml
		/*
		 $testplug = 'forum';
		 if($plugName == $testplug)
		 {
		 $plug_vars1 = $this->plug_vars;
		 $this->parse_plugin_php($testplug);
		 $plug_vars2 = $this->plug_vars;
		 ksort($plug_vars2);
		 ksort($plug_vars1);
		 echo "<table>
		 <tr><td><h1>PHP</h1></td><td><h1>XML</h1></td></tr>
		 <tr><td style='border-right:1px solid black'>";
		 print_a($plug_vars2);
		 echo "</td><td>";
		 print_a($plug_vars1);
		 echo "</table>";
		 }
		*/
		

		// TODO search for $this->plug_vars['adminLinks']['link'][0]['@attributes']['primary']==true.
		$this->plug_vars['administration']['icon'] = varset($this->plug_vars['adminLinks']['link'][0]['@attributes']['icon']);
		$this->plug_vars['administration']['caption'] = varset($this->plug_vars['adminLinks']['link'][0]['@attributes']['description']);
		$this->plug_vars['administration']['iconSmall'] = varset($this->plug_vars['adminLinks']['link'][0]['@attributes']['iconSmall']);
		$this->plug_vars['administration']['configFile'] = varset($this->plug_vars['adminLinks']['link'][0]['@attributes']['url']);

		return TRUE;
	}

}


