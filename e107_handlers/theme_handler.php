<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * e107 Admin Theme Handler
 *
 */

if(!defined('e107_INIT'))
{
	exit;
}


// new in v.2.1.4
/**
 * Retrieve info about themes on the system. - optimized for speed.
 * Class e_theme
 */
class e_theme
{

	private static $allowedCategories = array(
		'generic'    => 'generic',
		'adult'      => 'adult',
		'blog'       => 'blog',
		'clan'       => 'clan',
		'children'   => 'children',
		'corporate'  => 'corporate',
		'forum'      => 'forum',
		'gaming'     => 'gaming',
		'gallery'    => 'gallery',
		'news'       => 'news',
		'social'     => 'social',
		'video'      => 'video',
		'multimedia' => 'multimedia'
	);

	private $_data = array();

	private $_current = null;

	private $_frontcss = null;

	private $_admincss = null;

	private $_legacy_themes = array();


	const CACHETIME = 120; // 2 hours
	const CACHETAG  = "Meta_theme";


	/**
	 * @param $options
	 */
	function __construct($options=array())
	{
		$options['force'] = isset($options['force']) ? $options['force'] : false;

		if(!empty($options['themedir']))
		{
			$this->_current = $options['themedir'];
		}

		if(!defined('E107_INSTALL'))
		{
			$this->_frontcss = e107::getPref('themecss');
			$this->_admincss = e107::getPref('admincss');
		}

		if(empty($this->_data) || $options['force'] === true)
		{
			$this->load($options['force']);
		}

		$adminCss = $this->getAdminCss();

		if($adminCss !== null)
		{
			$this->_admincss = $adminCss;
		}


	}

	/**
	 * @return string[]
	 */
	function getCategoryList()
	{
		return self::$allowedCategories;
	}

	/**
	 * Load theme layout from html files
	 * Requires theme.html file in the theme root directory.
	 * @param string $key layout name
	 * @return array|bool
	 */
	public static function loadLayout($key=null, $theme = null)
	{
		if($theme === null)
		{
			$theme = deftrue('USERTHEME', e107::pref('core','sitetheme'));

			if(defined('PREVIEWTHEME'))
			{
				$theme = PREVIEWTHEME;
			}

		}



		if(!is_readable(e_THEME.$theme."/layouts/".$key."_layout.html") || !is_readable(e_THEME.$theme."/theme.html"))
		{
			return false;
		}

		e107::getDebug()->log("Using HTML layout: ".$key.".html");

		$tmp = file_get_contents(e_THEME.$theme."/theme.html");
		$LAYOUT = array();

		list($LAYOUT['_header_'], $LAYOUT['_footer_']) = explode("{---LAYOUT---}", $tmp, 2);

		$tp = e107::getParser();
		e107::getScParser()->loadThemeShortcodes($theme);

		if(strpos($LAYOUT['_header_'], '{---HEADER---}')!==false)
		{
			$LAYOUT['_header_'] = str_replace('{---HEADER---}', $tp->parseTemplate('{HEADER}'), $LAYOUT['_header_']);
		}

		if(strpos($LAYOUT['_footer_'], '{---FOOTER---}')!==false)
		{
			$LAYOUT['_footer_'] = str_replace('{---FOOTER---}', $tp->parseTemplate('{FOOTER}'), $LAYOUT['_footer_']);
		}

		$LAYOUT[$key] = file_get_contents(e_THEME.$theme."/layouts/".$key."_layout.html");

		return $LAYOUT;
	}

	/**
	 * @return void
	 */
	public static function showPreview()
	{

		/*
				e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/admin/lan_theme.php");
				$text = "<br /><div class='indent'>".TPVLAN_1.".</div><br />";

				$srch = array(
					'{PREVIEWTHEMENAME}' => PREVIEWTHEME,
					'{e_ADMIN}' => e_ADMIN
				);*/

		//	$text = str_replace(array_keys($srch),$srch,$text);
		echo "<div class='alert alert-warning alert-block'>Theme Preview Mode: <b>" . e107::getParser()->attributeValue(PREVIEWTHEME) . "</b></div>";

		//	global $ns;
		//	$ns->tablerender(TPVLAN_2, $text);
	}

	/**
	 * Return an array of theme library or stylesheet values (as defined in theme.xml) that match the desired scope.
	 * @note New in v2.3.1+
	 * @param string $type library | css
	 * @param string $scope  front | admin | all | auto (as defined in theme.xml)
	 * @return array
	 */
	public function getScope($type, $scope)
	{
		$validScopes = array('auto', 'all', 'front', 'admin', 'wysiwyg');

		if($scope === 'auto')
		{
			$scope = 'front';

			if(deftrue('e_ADMIN_AREA', false))
			{
				$scope = 'admin';
			}
		}
		elseif(!in_array($scope, $validScopes))
		{
			return false;
		}


		if($type === 'library')
		{
			$themeXMLData = $this->get('library');
		}
		elseif($type === 'css')
		{
			$themeXMLData = $this->get('css');
		}

		return self::inScope($themeXMLData, $scope);

	}

	/**
	 * @param array|false $themeXMLData library or css entries as parsed from theme.xml
	 * @param string $scope front | admin | all | wysiwyg
	 * @return array the entries in that scope, keyed by name, without their scope
	 */
	private static function inScope($themeXMLData, $scope)
	{
		$ret = [];

		if(empty($themeXMLData))
		{
			return $ret;
		}

		foreach($themeXMLData as $info)
		{
			if(!isset($info['scope']))
			{
				continue;
			}

			$tmp = explode(',', $info['scope']);
			$name = $info['name'];

			foreach($tmp as $scp)
			{
				$scp = trim($scp);

				if($scp === $scope || $scp === 'all' || $scope === 'all')
				{
					unset($info['scope']);

					$ret[$name] = $info;
				}

			}
		}

		return $ret;

	}

	/**
	 * Whether a theme can be the admin theme: installed, named with A-Z, a-z, 0-9, _ and - only, and declaring an admin-scope stylesheet in its theme.xml or shipping an admin_theme.php.
	 *
	 * @param string $folder theme folder name
	 * @return bool
	 */
	public function hasAdminSide($folder)
	{
		if(!is_string($folder) || !preg_match('/^[A-Za-z0-9_-]+$/D', $folder) || empty($this->_data[$folder]) || !is_readable(e_THEME.$folder.'/theme.php'))
		{
			return false;
		}

		$css = isset($this->_data[$folder]['css']) ? $this->_data[$folder]['css'] : false;

		return !empty(self::inScope($css, 'admin')) || is_readable(e_THEME.$folder.'/admin_theme.php');
	}

	/**
	 * The admin skin this theme renders with: the stored admincss when the theme declares it as an admin-scope stylesheet, otherwise the first one it declares.
	 *
	 * @return string|null null when the theme declares no admin-scope stylesheet
	 */
	public function getAdminCss()
	{
		$declared = $this->getScope('css', 'admin');

		if(empty($declared))
		{
			return null;
		}

		if(is_string($this->_admincss) && isset($declared[$this->_admincss]))
		{
			return $this->_admincss;
		}

		reset($declared);

		return (string) key($declared);
	}

	/**
	 * Returns an array of all files defined in theme.xml based on the specified scope.
	 * @param $type
	 * @param $scope
	 * @return array
	 */
	function getThemeFiles($type, $scope)
	{
		$data = $this->getScope($type, $scope);

		$ret = [];

		if($type === 'library')
		{
			foreach($data as $name => $var)
			{
				$files = !empty($var['files']) ? array($var['files']) : null;

				if(strpos($name,'fontawesome')!==false && ($files === null))
				{
					$files = array('css');
				}

				if($name === 'bootstrap' && ((int) $var['version'] > 3)) // quick fix.
				{
					$name .= (string) $var['version'];
				}
				elseif($name === 'fontawesome' && ((int) $var['version'] > 4)) // quick fix.
				{
					$name .= (string) $var['version'];
				}


				$ret[] = e107::library('files', $name, null, $files);
			}
		}
		elseif($type === 'css')
		{
			$ret['css'] = array();
			foreach($data as $file => $var)
			{
				$ret['css'][] = '{e_THEME}'.$this->get('path').'/'.$file;
			}

		}

		return $ret;
	}



	/**
	 * Load library dependencies.
	 *
	 * @param string $scope  front | admin | all | auto
	 */
	public function loadLibrary($scope = 'auto')
	{

		$libraries = $this->getScope('library', $scope);

		if(empty($libraries))
		{
			return;
		}

		$loaded = [];

		$excludeCSS = (string) $this->cssAttribute('auto', 'exclude'); // current theme style

		foreach($libraries as $name => $library)
		{

			if(empty($name))
			{
				continue;
			}

			if($name === $excludeCSS)
			{
				$library['files'] = 'js'; // load only JS, but not CSS since the style excluded it.
			}

			if($name === 'bootstrap' && !empty($library['version']))
			{
				if((int) $library['version'] > 3) // quick fix.
				{
					$name .= (string) $library['version'];
				}

				e107::getParser()->setBootstrap($library['version']);

				if(!defined('BOOTSTRAP'))
				{
					define('BOOTSTRAP', (int) $library['version']);
				}
			}
			elseif($name === 'fontawesome' && !empty($library['version']))
			{
				if((int) $library['version'] > 4) // quick fix.
				{
					$name .= (string) $library['version'];
				}

				e107::getParser()->setFontAwesome($library['version']);

				if(!defined('FONTAWESOME'))
				{
					define('FONTAWESOME', (int) $library['version']);
				}

				if(empty($library['files'])) // force CSS only for backward compatibility.
				{
					$library['files'] = 'css';
				}
			}

			// support for 'files' attribute in theme.xml library tag. Specific which part of library to load. js || css or leave empty for both.
			/* @see theme.xml <library name="fontawesome" version="5" scope="front" files=XXX />  */

			$files = !empty($library['files']) ? array($library['files']) : ['js', 'css'];

			e107::library('load', $name, null, $files);
			e107::library('preload', $name);

			$loaded[] = $name;

		}

		return $loaded;
	}

	/**
	 * Get info on the current front or admin theme and selected style.
	 * (ie. as found in theme.xml <stylesheets>)
	 *
	 * @param string $mode
	 *  front | admin | auto
	 * @param string $var
	 *  file | name | scope | exclude
	 *
	 * @return mixed
	 */
	public function cssAttribute($mode = 'front', $var = null)
	{
		$css = $this->get('css');

		if(empty($css))
		{
			return false;
		}

		if($mode === 'auto')
		{
			$mode = 'front';

			if(deftrue('e_ADMIN_AREA', false))
			{
				$mode = 'admin';
			}
		}

		foreach($css as $k => $v)
		{
			if($mode === 'front' && $v['name'] === $this->_frontcss)
			{
				return !empty($var) ? varset($v[$var], null) : $v;
			}

			if($mode === 'admin' && $v['name'] === $this->_admincss)
			{
				return !empty($var) ? varset($v[$var], null) : $v;
			}
		}

		return false;
	}


	/**
	 * @return $this
	 */
	public function clearCache()
	{
		e107::getCache()->clear(self::CACHETAG, true);
		return $this;
	}


	/**
	 * @param $text
	 * @return array|string|string[]
	 */
	public function upgradeThemeCode($text)
	{
		$search = array();
		$replace = array();

		$search[0] 	= '$HEADER ';
		$replace[0]	= '$HEADER["default"] ';

		$search[1] 	= '$FOOTER ';
		$replace[1]	= '$FOOTER["default"] ';

			// Early 0.6 and 0.7 Themes

		$search[2] 	= '$CUSTOMHEADER ';
		$replace[2]	= '$HEADER["custom"] ';

		$search[3] 	= '$CUSTOMFOOTER ';
		$replace[3]	= '$FOOTER["custom"] ';

		//TODO Handle v1.x style themes. eg. $CUSTOMHEADER['something'];

		$text = str_replace($_SESSION['themebulder-remove'],"",$text);
		$text = str_replace($search, $replace, $text);

		return $text;


	}


	/**
	 * Load data for all themes in theme directory.
	 * @param bool|false $force
	 * @return $this
	 */
	private function load($force=false)
	{
		$themeArray = array();



		$cacheTag = self::CACHETAG;
		$cache = e107::getCache();

		if($force === false && ($tmp = $cache->retrieve($cacheTag, self::CACHETIME, true, true)) && !$this->currentThemeXmlChangedSince(@filemtime($cache->getLastFile())))
		{
			$this->_data = e107::unserialize($tmp);
			return $this;
		}

	//	$array = scandir(e_THEME);
		$array = e107::getFile()->get_dirs(e_THEME);
		$tloop = 1;

		foreach($array as $file)
		{
			if($file != "CVS" && $file != "templates" && is_readable(e_THEME.$file."/theme.php"))
			{

				$themeArray[$file] = self::getThemeInfo($file);
				$themeArray[$file]['id'] = $tloop;

				$tloop++;
			}
		}


		$cacheSet = e107::serialize($themeArray,'json');

		$cache->set($cacheTag,$cacheSet,true,true,true);

		$this->_data = $themeArray;


	}

	/**
	 * Whether the current theme's theme.xml changed at or after $time; a file dated in the future counts only once its time has come.
	 *
	 * @param int|false $time when the cached theme data was written; false, where that could not be read, counts as changed
	 * @return bool
	 */
	private function currentThemeXmlChangedSince($time)
	{
		if(empty($this->_current))
		{
			return false;
		}

		$modified = @filemtime(e_THEME.$this->_current.'/theme.xml');

		return $modified !== false && $modified >= $time && $modified <= time();
	}


	/**
	 * Return a var from the current theme or all vars if $var is empty.
	 * @param string|null $var
	 * @param null $key
	 * @return array|bool
	 */
	public function get($var=null, $key=null)
	{
		if(empty($var) && isset($this->_data[$this->_current]))
		{
			return $this->_data[$this->_current];
		}

		return isset($this->_data[$this->_current][$var]) ? $this->_data[$this->_current][$var] : false;
	}

	/**
	 * Returns the fontawesome version of the currently loaded theme.
	 * @return int|false
	 */
	public function getFontAwesome()
	{
		return $this->getLibVersion('fontawesome');
	}

	/**
	 * Returns the libarie's version of the currently loaded theme.
	 * @param string $name eg. 'fontawesome' or 'bootstrap'
	 * @return false|int
	 */
	public function getLibVersion($name)
	{
		$lib = $this->get('library');
		foreach($lib as $var)
		{
			if($var['name'] === $name && !empty($var['version']) )
			{
				return (int) $var['version'];
			}
		}

		return false;

	}

	/**
	 * Rebuild URL without trackers, for matching against theme_layout prefs.
	 * @param string $url
	 * @return string
	 */
	private static function filterTrackers($url)
	{
		if(strpos($url,'?') === false || empty($url))
		{
			return $url;
		}

		list($site,$query) = explode('?',$url);

		parse_str($query,$get);

		$get = eHelper::removeTrackers($get);

		return empty($get) ? $site : $site.'?'.http_build_query($get);
	}


	/**
	 * Calculate THEME_LAYOUT constant based on theme preferences and current request. (url, script, route)
	 *
	 * @param array $cusPagePref
	 * @param string $defaultLayout
	 * @param array $request url =>  (optional) defaults to e_REQUEST_URL, 'script'=> $_SERVER['SCRIPT_FILENAME'], 'route' => e_ROUTE
	 * @return int|string
	 */
	public static function getThemeLayout($cusPagePref, $defaultLayout, $request)
	{
		$request_url = isset($request['url']) ? $request['url'] : null;
		$request_script = isset($request['script']) ? $request['script'] : null;

		if($request_url === null)
		{
			$request_url = e_REQUEST_URL;
		}

		$def = "";   // no custom pages found yet.
		$matches = array();

		if(is_array($cusPagePref) && count($cusPagePref)>0)  // check if we match a page in layout custompages.
		{
		    //e_SELF.(e_QUERY ? '?'.e_QUERY : '');
			$c_url = str_replace(array('&amp;'), array('&'), $request_url);//.(e_QUERY ? '?'.e_QUERY : '');// mod_rewrite support
			// FIX - check against urldecoded strings
			$c_url = rtrim(rawurldecode($c_url), '?');

			$c_url = self::filterTrackers($c_url);



	        foreach($cusPagePref as $lyout=>$cusPageArray)
			{

				if(!is_array($cusPageArray)) { continue; }

				// NEW - Front page template check - early
				if(in_array('FRONTPAGE', $cusPageArray) && ($c_url == SITEURL || rtrim($c_url, '/') === SITEURL.'index.php'))
				{
					return $lyout;
				}

	            foreach($cusPageArray as $kpage)
				{
					// e_ROUTE
					if(!empty($request['route']) && (strpos(':'.$request['route'], $kpage) === 0))
					{
						return $lyout;
					}

					$kpage = str_replace('&#036;', '$', $kpage); // convert database encoding.

					$lastChar = substr($kpage, -1);

					if($lastChar === '$') // script name match.
					{
						$kpage = rtrim($kpage, '$');
						if(!empty($request_script) && strpos($request_script, '/'.$kpage) !== false)
						{
							return $lyout;
						}
					}

					if($lastChar === '!')
					{

						$kpage = rtrim($kpage, '!');

						if(basename($request_url) === $kpage) // exact match specified by '!', skip other processing.
						{
							return $lyout;
						}
						elseif((string) substr($c_url, - strlen($kpage)) === $kpage)
						{
							$def = $lyout;
						}

						continue;
					}


					if (!empty($kpage) && (strpos($c_url, $kpage) !== false)) // partial URL match
					{
						similar_text($c_url,$kpage,$perc);
						$matches[$lyout] = round($perc,2); // rank the match
					//	echo $c_url." : ".$kpage."  --- ".$perc."\n";
					}

				}
			}
		}

		if(!empty($matches)) // return the highest ranking match.
		{
			$top = array_keys($matches, max($matches));
			$def = $top[0];
			//print_r($matches);
		}

	    if($def) // custom-page layout.
		{
			$layout = $def;
		}
		else // default layout.
		{
	      $layout = $defaultLayout;
		}

		return $layout;

	}






	/**
	 * Return a list of all local themes in various formats.
	 * Replaces getThemeList
	 * @param null|string $mode  null, 'version' | 'id' | 'xml'
	 * @return array|bool a list or false if no results
	 */
	public function getList($mode=null)
	{
		$arr = array();

		switch ($mode)
		{
			case "version":
				foreach($this->_data as $dir=>$v)
				{
					$arr[$dir] = array('version'=>$v['version'], 'author'=>$v['author']);
				}
				break;

			case "id":
				$count = 1;
				foreach($this->_data as $dir=>$v)
				{
					$arr[$count] = $dir;
					$count++;
				}
				break;
			case 'xml':
				$count = 1;
				foreach($this->_data as $dir=>$v)
				{
					if($v['legacy'] === true)
					{
						continue;
					}

					$v['id'] = $count; // reset the counter.
					$arr[$dir] = $v;

					$count++;
				}
			break;

			default:
				$arr = $this->_data;
		}


		return !empty($arr) ? $arr : false;

	}



	/**
	 * Get a list of all themes in theme folder and its data.
	 * @deprecated Use getList($mode) instead
	 * @see load();
	 * @param bool|false xml|false
	 * @param bool|false $force force a refresh ie. ignore cached list.
	 * @return array
	 *//*

	/**
	 * Internal Use. Heavy CPU usage.
	 * Use e107::getTheme($themeDir,$force)->get() instead.
	 * @param string $file theme directory name.
	 * @return mixed
	 */
	public static function getThemeInfo($file)
	{
		$reject = array('e_.*');

		$handle2 = e107::getFile()->get_files(e_THEME.$file."/", "\.php|\.css|\.xml|preview\.jpg|preview\.png", $reject, 1);

		$themeArray = array();
		$themeArray[$file] = array();

		foreach ($handle2 as $fln)
		{
			$file2 = str_replace(e_THEME.$file."/", "", $fln['path']).$fln['fname'];

			$themeArray[$file]['files'][] = $file2;

			if(strpos($file2, "preview.") !== false)
			{
				$themeArray[$file]['preview'] = e_THEME.$file."/".$file2;
			}

			// ----------------  get information string for css file - Legacy mode (no theme.xml)

			if(strpos($file2, ".css") !== false && strpos($file2, "menu.css") === false && strpos($file2, "e_") !== 0)
			{
				if($cssContents = file_get_contents(e_THEME.$file."/".$file2))
				{
					$nonadmin = preg_match('/\* Non-Admin(.*?)\*\//', $cssContents) ? true : false;
					preg_match('/\* info:(.*?)\*\//', $cssContents, $match);
					$match[1] = varset($match[1]);
					$scope = ($nonadmin == true) ? 'front' : '';


					$themeArray[$file]['css'][] = array("name"=>$file2,	 "info"=>$match[1], "scope"=>$scope, "nonadmin"=>$nonadmin);

				}
				//else
				//{
 				//	$mes->addDebug("Couldn't read file: ".e_THEME.$file."/".$file2);
			//	}
			}


		} // end foreach



		// Load Theme information and merge with existing array. theme.xml (v2.x theme) is given priority over theme.php (v1.x).

		if(!empty($themeArray[$file]['files']))
		{
			if(in_array("theme.xml", $themeArray[$file]['files']))
			{
				$themeArray[$file] = array_merge($themeArray[$file], self::parse_theme_xml($file));
			}
			elseif(in_array("theme.php", $themeArray[$file]['files']))
			{
				$themeArray[$file] = array_merge($themeArray[$file], self::parse_theme_php($file));
			}
		}

		if(!empty($themeArray[$file]['css']) && count($themeArray[$file]['css']) > 1)
		{
			$themeArray[$file]['multipleStylesheets'] = true;
				}



		return $themeArray[$file];


	}


	/**
	 * Legacy Plugin theme.php meta data parser.
	 * @param string $path theme folder name
	 * @return array
	 */
	public static function parse_theme_php($path)
	{
		$CUSTOMPAGES = null;

		$tp = e107::getParser(); // could be used by a theme file.
		$sql = e107::getDb(); // could be used by a theme file.

		$fp = fopen(e_THEME.$path."/theme.php", "r");
		$themeContents = fread($fp, filesize(e_THEME.$path."/theme.php"));
		fclose($fp);


		preg_match('/themename(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['name'] = varset($match[3]);
		preg_match('/themeversion(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['version'] = varset($match[3]);
		preg_match('/themeauthor(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['author'] = varset($match[3]);
		preg_match('/themeemail(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['email'] = varset($match[3]);
		preg_match('/themewebsite(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['website'] = varset($match[3]);
		preg_match('/themedate(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['date'] = varset($match[3]);
		preg_match('/themeinfo(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		$themeArray['info'] = varset($match[3]);
		preg_match('/xhtmlcompliant(\s*?=\s*?)(\S*?);/si', $themeContents, $match);

		$xhtml = !empty($match[2]) ? strtolower($match[2]) : '';
		$themeArray['xhtmlcompliant'] = ($xhtml == "true" ? "1.1" : false);

		preg_match('/csscompliant(\s*?=\s*?)(\S*?);/si', $themeContents, $match);

		$css = !empty($match[2]) ? strtolower($match[2]) : '';
		$themeArray['csscompliant'] = ($css == "true" ? "2.1" : false);

		if(!empty($themeArray['version']))
		{
			$themeArray['version'] = str_replace(array('<br />','<br>','<br/>'),' ', $themeArray['version']);
		}

		/*        preg_match('/CUSTOMPAGES(\s*?=\s*?)("|\')(.*?)("|\');/si', $themeContents, $match);
		 $themeArray['custompages'] = array_filter(explode(" ",$match[3]));*/

		$themeContentsArray = explode("\n", $themeContents);

		preg_match_all("#\\$"."CUSTOMHEADER\[(\"|')(.*?)('|\")\].*?#",$themeContents,$match);
		$customHeaderArray = $match[2];

		preg_match_all("#\\$"."CUSTOMFOOTER\[(\"|')(.*?)('|\")\].*?#",$themeContents,$match);
		$customFooterArray = $match[2];

		if(!$themeArray['name'])
		{
			unset($themeArray);
		}


		$lays['legacyDefault']['@attributes'] = array('title'=>'Default',
			 'plugins'=>'',
			 'default'=>'true');

		// load custompages from theme.php only when theme.xml doesn't exist.
		if(!file_exists(e_THEME.$path."theme.xml"))
		{
			foreach ($themeContentsArray as $line)
			{
				if(strpos($line, "CUSTOMPAGES") !== false)
				{
					try
					{
					    @eval(str_replace("$", "\$", $line)); // detect arrays also.
					}
					catch (ParseError $e)
					{


					}

				}
			}

			if(is_array($CUSTOMPAGES))
			{
				foreach ($CUSTOMPAGES as $key=>$val)
				{
					$themeArray['custompages'][$key] = explode(" ", trim($val));
					$lays[$key]['custompages'] = trim($val);
				}
			}
			elseif($CUSTOMPAGES)
			{
				$themeArray['custompages']['legacyCustom'] = explode(" ", $CUSTOMPAGES);
				$lays['legacyCustom']['@attributes'] = array('title'=>'Custom',
					 'plugins'=>'');
			}


			foreach($customHeaderArray as $tm)
			{
				$lays[$tm]['@attributes'] = array('title'=>str_replace("_"," ",$tm),
						 'plugins'=>'');
			}

			foreach($customFooterArray as $tm)
			{
				$lays[$tm]['@attributes'] = array('title'=>str_replace("_"," ",$tm),
						 'plugins'=>'');
			}
		}

		$themeArray['path'] = $path;
		$themeArray['layouts'] = $lays;
		$themeArray['description'] = varset($themeArray['info']);

		if(file_exists(e_THEME.$path."/preview.jpg"))
		{
			$themeArray['preview'] = array("preview.jpg");
			$themeArray['thumbnail'] = "preview.jpg";
		}

		if(file_exists(e_THEME.$path."/preview.png"))
		{
			$themeArray['preview'] = array("preview.png");
			$themeArray['thumbnail'] = "preview.png";
		}
	//	 echo "<h2>".$themeArray['name']."</h2>";
	//	 print_a($lays);
		$themeArray['legacy'] = true;
		$themeArray['html'] = false;
		$themeArray['compatibility'] = '1';

		return $themeArray;
	}

	/**
	 * Reads theme.xml and returns an array of data from it.
	 * @param string $path theme folder name
	 * @return array
	 */
	public static function parse_theme_xml($path)
	{
		$tp = e107::getParser();
		$xml = e107::getXml();

				//	loadLanFiles($path, 'admin');     // Look for LAN files on default paths
		// layout should always be an array.
		$xml->setOptArrayTags('layout,screenshots/image,plugins/plugin');
		$xml->setOptStringTags('menuPresets,customPages,custompages');

//
	//	$vars = $xml->loadXMLfile(e_THEME.$path.'/theme.xml', true, true);
	//	$oldvars =
		$vars = $xml->loadXMLfile(e_THEME.$path.'/theme.xml', 'advanced', true); // must be 'advanced'

		//if($path == "bootstrap3" )
	//	{
	//		echo "<table class='table table-bordered'>
	//		<tr><th>old</th><th>new parser</th></tr>
	//	<tr><td>".print_a($oldvars,true)."</td><td>".print_a($vars,true)."</td></tr></table>";
	//	}


		$vars['name'] 			= varset($vars['@attributes']['name']);
		$vars['version'] 		= varset($vars['@attributes']['version']);
		$vars['date'] 			= varset($vars['@attributes']['date']);
		$vars['compatibility'] 	= !empty($vars['@attributes']['compatibility']) ? $tp->filter($vars['@attributes']['compatibility'], 'version') : '';
		$vars['releaseUrl'] 	= varset($vars['@attributes']['releaseUrl']);
		$vars['email'] 			= varset($vars['author']['@attributes']['email']);
		$vars['website'] 		= varset($vars['author']['@attributes']['url']);
		$vars['author'] 		= varset($vars['author']['@attributes']['name']);
		$vars['info'] 			= !empty($vars['description']['@value']) ? $vars['description']['@value'] : varset($vars['description']);
		$vars['category'] 		= self::getThemeCategory(varset($vars['category']));
		$vars['xhtmlcompliant'] = varset($vars['compliance']['@attributes']['xhtml']);
		$vars['csscompliant'] 	= varset($vars['compliance']['@attributes']['css']);
		$vars['@attributes']['default'] = (varset($vars['@attributes']['default']) && strtolower($vars['@attributes']['default']) == 'true') ? 1 : 0;
		$vars['preview'] 		= varset($vars['screenshots']['image']);
		$vars['thumbnail'] 		= isset($vars['preview'][0]) && file_exists(e_THEME.$path.'/'.$vars['preview'][0]) ?  $vars['preview'][0] : '';
		$vars['html']           = (file_exists(e_THEME . $path . '/theme.html') && is_dir(e_THEME . $path . '/layouts'));


		if(!empty($vars['themePrefs']))
		{

			foreach($vars['themePrefs']['pref'] as $k=>$val)
			{
				$name = $val['@attributes']['name'];
				$vars['preferences'][$name] = $val['@value'];
			}
		}


		unset($vars['authorEmail'], $vars['authorUrl'], $vars['xhtmlCompliant'], $vars['cssCompliant'], $vars['screenshots']);

		// Compile layout information into a more usable format.


		$custom = array();

		$lays = array();

		foreach(varset($vars['layouts']['layout'], array()) as $k=>$val)
		{
			$name = $val['@attributes']['name'];
			unset($val['@attributes']['name']);
			$lays[$name] = $val;


			if(isset($val['custompages']))
			{
				if(is_string($val['custompages']))
				{
					$custom[$name] = array_filter(explode(" ", $val['custompages']));
				}
				elseif(is_array($val['custompages']))
				{
					$custom[$name] = $val['custompages'];
				}
			}
		}


		$vars['layouts'] = $lays;
		$vars['path'] = $path;
		$vars['custompages'] = $custom;
		$vars['legacy'] = false;
		$vars['library'] = array();

		if(!empty($vars['libraries']['library']))
		{
			$vars['css'] = array();

			foreach($vars['libraries']['library'] as $c=>$val)
			{
				foreach($val['@attributes'] as $k=>$v)
				{
					$vars['library'][$c][$k] = $v;
				}
			/*	$vars['library'][] = array(
					'name'  => $val['@attributes']['name'],
					'version' => varset($val['@attributes']['version']),
					'scope' => varset($val['@attributes']['scope'], 'front'),
				);*/
			}

			unset($vars['libraries']);
		}
		else // detect defined constants in legacy theme.php file.
		{
			if($data = self::getLegacyBSFA($path))
			{
				$vars['library'] = $data;
			}


		}

		if(!empty($vars['stylesheets']['css']))
		{
			$vars['css'] = array();

			foreach($vars['stylesheets']['css'] as $val)
			{
			//	$notadmin = vartrue($val['@attributes']['admin']) ? false : true;
				$notadmin = varset($val['@attributes']['scope']) !== 'admin';

				$vars['css'][] = array(
					"name"          => $val['@attributes']['file'],
					"info"          => $val['@attributes']['name'],
					"nonadmin"      => $notadmin,
					'default'       => vartrue($val['@attributes']['default'], false),
					'scope'         => vartrue($val['@attributes']['scope'], 'front'),
					'exclude'       => vartrue($val['@attributes']['exclude']),
					'description'   => vartrue($val['@attributes']['description']),
					'thumbnail'     => vartrue($val['@attributes']['thumbnail'])
				);
			}

			unset($vars['stylesheets']);
		}

		$vars['glyphs'] = array();
		if(!empty($vars['glyphicons']['glyph']))
		{
			foreach($vars['glyphicons']['glyph'] as $val)
			{
				$vars['glyphs'][] = array(
					'name'    => isset($val['@attributes']['name']) ? $val['@attributes']['name'] : '',
					'pattern' => isset($val['@attributes']['pattern']) ? $val['@attributes']['pattern'] : '',
					'path'    => isset($val['@attributes']['path']) ? $val['@attributes']['path'] : '',
					'class'   => isset($val['@attributes']['class']) ? $val['@attributes']['class'] : '',
					'prefix'  => isset($val['@attributes']['prefix']) ? $val['@attributes']['prefix'] : '',
					'tag'     => isset($val['@attributes']['tag']) ? $val['@attributes']['tag'] : '',
				);
			}

			unset($vars['glyphicons']);
		}


		//if($path == "bootstrap3" )
	//	{
            //	e107::getMessage()->addDebug("<h2>".$path."</h2>");
            //	e107::getMessage()->addDebug(print_a($vars,true));
            //	print_a($vars);
            //	echo "<table class='table'><tr><td>".print_a($vars,true)."</td><td>".print_a($adv,true)."</td></tr></table>";
	//	}


		return $vars;
	}

	/**
	 * Read legacy bootstrap/fontawesome constants from theme.php
	 * @param string $path theme directory
	 */
	public static function getLegacyBSFA($path)
	{
		$file = e_THEME.$path.'/theme.php';

		if(!is_readable($file))
		{
			return false;
		}

		if(!$content = file_get_contents($file))
		{
			return false;
		}

		$ret = [];

		if(preg_match('/define[ ]*?\([\'|"]BOOTSTRAP[\'|"],[ \t]*(\d)\);/', $content, $m) && strpos($content,'bootstrap.min.css') === false && strpos($content,'bootstrap.min.js') === false)
		{
			$ret[] = array('name'  => 'bootstrap',
					'version' => $m[1],
					'scope' => 'front,wysiwyg',
			);
		}

		if(preg_match('/define[ ]*?\([\'|"]FONTAWESOME[\'|"],[ \t]*(\d)\);/', $content, $m) && strpos($content, 'font-awesome.min.css') === false)
		{
			$ret[] = array('name'  => 'fontawesome',
					'version' => $m[1],
					'scope' => 'front,wysiwyg',
			);
		}

	//	e107::getDebug()->log($ret);

		return $ret;
	}

		/**
	 * Validate and return the name of the categories.
	 *
	 * @param string [optional] $categoryfromXML
	 * @return string
	 */
	private static function getThemeCategory($categoryfromXML = '')
	{
		if(!$categoryfromXML)
		{
			return 'generic';
		}

		$tmp = explode(",", $categoryfromXML);
		$category = array();
		foreach ($tmp as $cat)
		{
			$cat = trim($cat);
			if(in_array($cat, self::$allowedCategories))
			{
				$category[] = $cat;
			}
			else
			{
				$category[] = 'generic';
			}
		}

		return implode(', ', $category);

	}

	/**
	 * @param $themeDir
	 * @param $layout
	 * @return void
	 */
	private static function initThemePreview($themeDir, $layout=null)
	{
		$themeDir = filter_var($themeDir);
		$themeDir = basename($themeDir);

		$themeobj = new themeHandler;
		$layouts = e107::getTheme($themeDir)->get('layouts');
		$defLayout = is_string($layout) && isset($layouts[$layout]) ? $layout : $themeobj->findDefault($themeDir);

		define('THEME_LAYOUT', $defLayout);
		define('PREVIEWTHEME', $themeDir);

		define('THEME', e_THEME . $themeDir . '/');
		define('THEME_ABS', e_THEME_ABS . $themeDir . '/');

		$legacy = (file_exists(e_THEME . $themeDir . '/theme.xml') === false);

		if($legacy === true)
		{
			$version = 1.0;
		}
		else
		{
			$version = (file_exists(e_THEME . $themeDir . '/theme.html')) ? 2.3 : 2.0;
		}

		define('THEME_VERSION', $version);
		define('THEME_LEGACY', $legacy);

	}

	/**
	 * Define the THEME_STYLE constant
	 * @param $pref
	 */
	public static function initThemeStyle($pref)
	{

		e107::getDebug()->logTime('Find/Load Theme-Layout'); // needs to run after checkvalidtheme() (for theme previewing).

		if(deftrue('e_ADMIN_AREA'))
		{
			$adminCss = e107::getTheme('current')->getAdminCss();
			define('THEME_STYLE', ($adminCss !== null) ? $adminCss : varset($pref['admincss']));
			self::initThemeLayout();  // the equivalent for frontend is in header_default.php
		}
		elseif(!empty($pref['themecss']) && (file_exists(THEME.$pref['themecss']) || strpos($pref['themecss'],'https') === 0))
		{
			define('THEME_STYLE', $pref['themecss']);
		}
		else
		{
			define('THEME_STYLE', 'style.css');
		}


	}

	/**
	 * define the THEME_LAYOUT constant.
	 * @return null
	 */
	public static function initThemeLayout()
	{
		if(defined('THEME_LAYOUT'))
		{
			return null;
		}

		$sitetheme_custompages  = e107::getPref('sitetheme_custompages', array());
		$sitetheme_deflayout    = e107::getPref('sitetheme_deflayout');

		$user_pref      = e107::getUser()->getPref();
		$cusPagePref    = !empty($user_pref['sitetheme_custompages']) ? $user_pref['sitetheme_custompages'] : $sitetheme_custompages;
		$cusPageDef     = !empty($user_pref['sitetheme_deflayout']) ? $user_pref['sitetheme_deflayout'] : $sitetheme_deflayout;

		$request = [
			'url'       => e_REQUEST_URL,
			'script'    => varset($_SERVER['SCRIPT_FILENAME'],null),
			'route'     => e107::route(),
		];

		$deflayout      = self::getThemeLayout($cusPagePref, $cusPageDef, $request);

		define('THEME_LAYOUT',$deflayout);


	}


	/**
	 * Replacement of checkvalidtheme()
	 * @param string $themeDir
	 */
	public static function initTheme($themeDir)
	{
		$sql = e107::getDb();
		$e107 = e107::getInstance();
		$tp = e107::getParser();
		$pref = e107::getPref();

		e107::getDebug()->logTime('Theme Check');

		// e_QUERY not set when in single entry mod
		if (getperms('0') && !empty($_GET['themepreview']))
		{
			$layout = !empty($_GET['layout']) ? $_GET['layout'] : null;
			self::initThemePreview($_GET['themepreview'], $layout);
			self::initThemeStyle($pref);
			return;
		}

		// check for valid theme.
		if (@fopen(e_THEME . $themeDir . '/theme.php', 'r'))
		{
			define('THEME', e_THEME . $themeDir . '/');
			define('THEME_ABS', e_THEME_ABS . $themeDir . '/');

			$legacy = (file_exists(e_THEME . $themeDir . '/theme.xml') === false);
			define('THEME_LEGACY', $legacy);

			if($legacy === true)
			{
				$version = 1.0;
			}
			else
			{
				$version = (file_exists(e_THEME . $themeDir . '/theme.html')) ? 2.3 : 2.0;
			}

			define('THEME_VERSION', $version);

			$e107->site_theme = $themeDir;
			e107::getDebug()->logTime('Theme Check End');

			self::initThemeStyle($pref);
			return;
		}

		// fallback in case selected theme failed.

		$ADMIN_DIRECTORY = e107::getFolder('admin');
		$e107tmp_theme = 'bootstrap3'; // set to bootstrap3 by default.
		define('THEME', e_THEME . $e107tmp_theme . '/');
		define('THEME_ABS', e_THEME_ABS . $e107tmp_theme . '/');
		define('THEME_VERSION', 2.3);
		define('THEME_LEGACY', false);
		define('USERTHEME', 'bootstrap3');
		define('BOOTSTRAP', 3);
		define('FONTAWESOME', 5);

		if (ADMIN && (e_ADMIN_AREA !== true))
		{
			echo "<div class='alert alert-danger'><b>".$themeDir."</b> ".str_replace('\n','<br />',CORE_LAN1)."</div>";
		}

		e107::getDebug()->logTime('Theme Check End');
		self::initThemeStyle($pref);

	}


}


/**
 *
 */
class themeHandler
{

	var $themeArray;
	var $action;
	var $id;
	var $frm;
	var $fl;
	var $themeConfigObj = null;
	var $themeConfigFormObj= null;
	var $noLog = FALSE;
	private $curTheme = null;


	/**
	 * Marketplace handler instance
	 * @var e_marketplace
	 */
	protected $mp;

//	const RENDER_THUMBNAIL = 0;
	const RENDER_SITEPREFS = 1;
	const RENDER_ADMINPREFS = 2;

	/**
	 * The dashboard style admin.php renders for a stored adminstyle: that style, or infopanel when it is retired or has no file in e107_admin/includes/.
	 *
	 * @param string|null $style the stored adminstyle
	 * @return string
	 */
	public static function getAdminStyle($style)
	{
		$style = (string) $style;

		if(in_array($style, array('cascade', 'beginner'), true) || !is_readable(e_ADMIN.'includes/'.$style.'.php'))
		{
			return 'infopanel';
		}

		return $style;
	}


	/* constructor */

	function __construct()
	{

		global $e107cache,$pref;
		$mes = e107::getMessage();


		require_once (e_HANDLER."form_handler.php");


		//enable inner tabindex counter
		if(!deftrue("E107_INSTALL"))
		{
			 $this->frm = new e_form();
		}


		$this->fl = e107::getFile();

		$this->postObserver();


	}

	/**
	 * @return void
	 */
	public function postObserver()
	{

		$mes = e107::getMessage();
		$pref = e107::getPref();

		// The constructor calls this unconditionally, and class2.php constructs a
		// themeHandler on the front end for any member the allow_theme_select
		// pref admits. Everything below writes to the site, so it belongs to the
		// caller who may manage themes, not to whoever asked for a new one.
		if(!deftrue('E107_INSTALL') && !getperms('1|TMP'))
		{
			$this->themeArray = e107::getTheme()->getList();
			return;
		}

		if(!empty($_POST['upload']))
		{
			$unzippedTheme = $this->themeUpload();
		}

		if(!empty($_POST['curTheme']))
		{
			$this->curTheme = e107::getParser()->filter($_POST['curTheme'],'file');
		}

		if(!empty($_POST['setUploadTheme']) && !empty($unzippedTheme))
		{
			$this->themeArray = e107::getTheme($unzippedTheme, true)->getList();

			if(isset($this->themeArray[$unzippedTheme]) && $this->setTheme($unzippedTheme))
			{

				$mes->addSuccess(TPVLAN_3);
			}
			else
			{
				$mes->addError(TPVLAN_86);
			}

		}

		if(!empty($_POST['installContent']))
		{
			$this->installContent($_POST['installContent']);
		}


		$this->themeArray = (defined('E107_INSTALL')) ?e107::getTheme()->getList('xml') : e107::getTheme()->getList();

		//     print_a($this -> themeArray);


		foreach ($_POST as $key=>$post)
		{
			if(strpos($key, "preview") !== false)
			{
				//	$this -> id = str_replace("preview_", "", $key);
				$this->id = key($post);
				$this->themePreview();
			}

		}


		if(isset($_POST['submit_adminstyle']))
		{
			$this->id = $this->curTheme;
			$this->setAdminStyle(); // this redirects.
			/*if($this->setAdminStyle())
			{
				eMessage::getInstance()->add(TPVLAN_43, E_MESSAGE_SUCCESS);
			}
			e107::getConfig()->save(true);*/
		}

		if(isset($_POST['submit_style']))
		{
			$siteTheme = e107::getConfig()->get('sitetheme');
			$postedLayouts = isset($_POST['custompages']) && is_array($_POST['custompages']) ? array_keys($_POST['custompages']) : array();

			if(!empty($_POST['layout_default']))
			{
				$postedLayouts[] = $_POST['layout_default'];
			}

			if(varset($_POST['curTheme']) !== $siteTheme)
			{
				$mes->addError(defset('TPVLAN_REFUSED_NOT_SITE_THEME', 'Not the site theme'));
			}
			elseif(!$this->declaresLayouts($siteTheme, $postedLayouts))
			{
				$mes->addError(TPVLAN_REFUSED_LAYOUT_NOT_DECLARED);
			}
			else
			{
				$this->id = $siteTheme;

				$this->setLayouts(); // Update the layouts in case they have been manually changed.
				$this->SetCustomPages(varset($_POST['custompages']));
				$this->setStyle();

				e107::getConfig()->save();
			}

		}

		if(!empty($_POST['git_pull']))
		{
			$gitTheme = e107::getParser()->filter($_POST['git_pull'],'w');
			$return = e107::getFile()->gitPull($gitTheme, 'theme');
			$mes->addSuccess($return);
		}

		if(isset($_POST['installplugin']))
		{
			$key = key($_POST['installplugin']);

			e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/admin/lan_plugin.php");
			require_once (e_HANDLER."plugin_class.php");

			$eplug = new e107plugin;
			$message = $eplug->install_plugin($key);
			$mes->add($message, E_MESSAGE_SUCCESS);
		}

		if(isset($_POST['setMenuPreset']))
		{
			$key = key($_POST['setMenuPreset']);
			e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/admin/lan_menus.php");
			require_once (e_HANDLER."menumanager_class.php");
			$men = new e_menuManager();
			$men->curLayout = $key;
			//menu_layout is left blank when it's default.
			$men->dbLayout = ($men->curLayout != $pref['sitetheme_deflayout']) ? $men->curLayout : "";


			if($areas = $men->menuSetPreset())
			{
				$message = '';
				foreach ($areas as $val)
				{
					$ar[$val['menu_location']][] = $val['menu_name'];
				}
				foreach ($ar as $k=>$v)
				{
					$message .= MENLAN_14." ".$k." : ".implode(", ", $v)."<br />";
				}

				$mes->add(MENLAN_43." : ".$key."<br />".$message, E_MESSAGE_SUCCESS);
			}

		}


	}

	/**
	 * Returns a list of themes and their information.
	 * @deprecated
	 * @param false $mode
	 * @return array|bool
	 */
	public function getThemes($mode = FALSE)
	{
		trigger_error('<b>'.__METHOD__.' is deprecated.</b> Use e107::getTheme()->getList($mode); instead. ', E_USER_DEPRECATED);

		return e107::getTheme()->getList($mode);

	}

	/**
	 * @param string $file - theme folder name.
	 * @return array|bool
	 *@deprecated Use e107::getTheme($file)->get(); instead.
	 */
	function getThemeInfo($file)
	{
		trigger_error('<b>'.__METHOD__.'</b> is deprecated. Use e107::getTheme($themedir)->get(); instead. ', E_USER_DEPRECATED);
		return e107::getTheme($file)->get();
	}

	/**
	 * Validate and return the name of the categories.
	 *
	 * @param string [optional] $categoryfromXML
	 * @return string
	 */
	function themeUpload()
	{
		if(!e107::getUser()->checkAdminPwchangeToken(varset($_POST['ac'])))
		{
			exit;
		}

		$mes = e107::getMessage();
		$ns = e107::getRender();

	//	extract($_FILES);
		//print_a($_FILES);

		if(!is_writable(e_TEMP))
		{
			$mes->addInfo(TPVLAN_20);
			return FALSE;
		}


		$fl = e107::getFile();
		$mp = $this->getMarketplace(); 
		$status = $fl->getUploaded(e_TEMP); 

		if(!empty($status[0]['error']))
		{
			$mes->addError($status[0]['message']);
			return; 	
		}

		$mes->addSuccess($status[0]['message']); 

		return $fl->unzipArchive($status[0]['name'],'theme');


	}


	/**
	 * @param $name
	 * @param $searchVal
	 * @param $submitName
	 * @param $filterName
	 * @param $filterArray
	 * @param $filterVal
	 * @return string
	 */
	private function search($name, $searchVal, $submitName, $filterName='', $filterArray=false, $filterVal=false)
	{
		$frm = e107::getForm();

		return $frm->search($name, $searchVal, $submitName, $filterName, $filterArray, $filterVal);
		/*
		$text = '<span class="input-append e-search"><i class="icon-search"></i>
    		'.$frm->text($name, $searchVal,20,'class=search-query').'
   			 <button class="btn btn-primary" name="'.$submitName.'" type="submit">'.LAN_GO.'</button>
    	</span>';

	//	$text .= $this->admin_button($submitName,LAN_SEARCH,'search');

		return $text;
		*/
	}

	/**
	 * Temporary, e107::getMarketplace() coming soon
	 * @return e_marketplace
	 */
	public function getMarketplace()
	{
		if(null === $this->mp)
		{
			require_once(e_HANDLER.'e_marketplace.php');
			$this->mp = new e_marketplace(); // autodetect the best method
		}
		return $this->mp;
	}


	/**
	 * @param $theme
	 * @return string|null
	 */
	function renderThemeInfo($theme)
	{

		if(empty($theme))
		{
			return null;
		}

		if(!empty($theme['compatibility']) && $theme['compatibility'] == 2)
		{
			$theme['compatibility'] = '2.0';
		}

		$version = e107::getParser()->filter(e_VERSION,'version');

		$compatLabel = TPVLAN_77;
		$compatLabelType = 'warning';

		if(version_compare($theme['compatibility'],$version, '<=') === false)
		{
			$compatLabelType = 'danger';
			$compatLabel = defset('TPVLAN_97', "This theme requires a newer version of e107.");
		}

		global $pref;
		$author 		= !empty($theme['email']) ? "<a href='mailto:".$theme['email']."' title='".$theme['email']."'>".$theme['author']."</a>" : $theme['author'];
		$website 		= !empty($theme['website']) ? "<a href='".$theme['website']."' rel='external'>".$theme['website']."</a>" : "";
//		$preview 		= "<a href='".SITEURL."news.php?themepreview.".$theme['id']."' title='".TPVLAN_9."' >".($theme['preview'] ? "<img src='".$theme['preview']."' style='border: 1px solid #000;width:200px' alt='' />" : "<img src='".e_IMAGE_ABS."admin_images/nopreview.png' title='".TPVLAN_12."' alt='' />")."</a>";
		$description 	= vartrue($theme['description']);
		$compat			= (version_compare('1.9',$theme['compatibility'],'<')) ? "<span class='label label-".$compatLabelType."'>".$theme['compatibility']."</span><span class='text-".$compatLabelType."'> ".$compatLabel."</span>": vartrue($theme['compatibility'],'1.0');
		$price 			= (!empty($theme['price'])) ? "<span class='label label-primary'><i class='fa fa-shopping-cart icon-white'></i> ".$theme['price']."</span>" : "<span class='label label-success'>".TPVLAN_76."</span>";

		$text = e107::getForm()->open('theme-info','post');
		$text .= "<table class='table table-striped'>";



	//	$text .= "<tr><th colspan='2'><h3>".$theme['name']." ".$theme['version']."</h3></th></tr>";
		$text .=  "<tr><td style='vertical-align:top; width:24%'><b>".TPVLAN_75."</b>:</td><td style='vertical-align:top'>".$price."</td></tr>";

		$text .= ($author) ? "<tr><td style='vertical-align:top; width:24%'><b>".LAN_AUTHOR."</b>:</td><td style='vertical-align:top'>".$author."</td></tr>" : "";
		$text .= ($website) ? "<tr><td style='vertical-align:top; width:24%'><b>".TPVLAN_5."</b>:</td><td style='vertical-align:top'>".$website."</td></tr>" : "";
		$text .= !empty($theme['date']) ? "<tr><td style='vertical-align:top; width:24%'><b>".TPVLAN_6."</b>:</td><td style='vertical-align:top'>".$theme['date']."</td></tr>" : "";
		$text .= $compat ? "<tr><td style='vertical-align:top; width:24%'><b>".TPVLAN_57."</b>:</td><td style='vertical-align:top'>".$compat."</td></tr>" : "";

		$text .= !empty($description) ? "<tr><td style='vertical-align:top; width:24%'><b>".LAN_DESCRIPTION."</b>:</td><td style='vertical-align:top'>".$description."</td></tr>" : "";


	//	$text .= "<tr><td style='vertical-align:top; width:24%'><b>".TPVLAN_49."</b>:</td>
	//		<td style='vertical-align:top'>XHTML ";
	//	$text .= ($theme['xhtmlcompliant']) ? ADMIN_TRUE_ICON : ADMIN_FALSE_ICON;
	//	$text .= "  &nbsp;&nbsp;  CSS ";
	//	$text .= ($theme['csscompliant']) ? ADMIN_TRUE_ICON : ADMIN_FALSE_ICON;
	//	$text .= "</td></tr>";

		if(!empty($theme['category']))
		{
			$text .= "<tr><td><b>".LAN_CATEGORY."</b></td><td>".$theme['category']."</td></tr>";			
		}

		if(!empty($theme['path']) && is_dir(e_THEME.$theme['path']."/.git"))
		{
			$text .= "<tr><td><b>Developer</b></td>
				<td >".$this->frm->admin_button('git_pull', $theme['path'], 'primary', e107::getParser()->toGlyph('fa-refresh'). "Git Sync")."</td></tr>";
		}

		$itext = '';

		if(!empty($theme['layouts']))
		{
			$itext .= "<tr>
					<td style='vertical-align:top; width:24%'><b>".TPVLAN_50."</b>:</td>
					<td class='well' style='vertical-align:top'>
					<table class='table table-striped table-bordered' style='margin-left:0px;margin-right:auto' >
						<tr>";
		//	$itext .= ($mode == 1) ? "<td class='fcaption' style='text-align:center;vertical-align:top;'>".TPVLAN_55."</td>" : "";
			$itext .= "
							<th class='fcaption'>".LAN_TITLE."</th>
							<th class='fcaption'>".TPVLAN_78."</th>
							<th class='fcaption' style='text-align:center;width:100px'>".TPVLAN_54."</th>
						</tr>\n";

			foreach ($theme['layouts'] as $key=>$val)
			{
				$itext .= "
				<tr>";

				$itext .= "<td style='vertical-align:top'>";
				$itext .= !empty($val['@attributes']['previewFull']) ? "<a href='".e_THEME_ABS.$theme['path']."/".$val['@attributes']['previewFull']."' >" : "";
				$itext .= $val['@attributes']['title'];
				$itext .= !empty($val['@attributes']['previewFull']) ? "</a>" : "";
				$itext .= ($pref['sitetheme_deflayout'] == $key) ? " (default)" : "";
				$itext .= "</td>
					<td style='vertical-align:top'>".varset($val['@attributes']['plugins'])."&nbsp;</td>
                    <td style='vertical-align:top;text-align:center'>";
				$itext .= !empty($val['menuPresets']) ? ADMIN_TRUE_ICON : "&nbsp;";
				$itext .= "</td>
				</tr>";
			}






			$itext .= "</table></td></tr>";
		}



	//	$text .= "<tr><td><b>".TPVLAN_22.": </b></td><td colspan='2'>";
	//	foreach ($theme['css'] as $val)
	//	{
	//		$text .= $val['name']."<br />";
	//	}
	//	$text .= "</td></tr>";

		$text .= $itext."</table>";

		$text .= e107::getForm()->close();

		if(count($theme['preview']))
			{
				$text .= "<div class='clearfix'>";
				foreach($theme['preview'] as $pic)
				{

					$remote = (strpos($pic, 'http') === 0);
					$picFull = $remote ? $pic : e_THEME.$theme['path']."/".$pic;
					$policy = $remote ? " referrerpolicy='".e107\Outbound\Endpoints::PICTURE_REFERRER_POLICY."'" : '';


					$text .= "<div class='col-md-6'>
						<img class='img-responsive img-fluid' src='".$picFull."'".$policy." alt=\"".$theme['name']."\" />
						</div>";	

				}

				$text .= "</div>";
			//	$text .= "</td>
				// 		</tr>";	


		}


	//	$text .= "<div class='right'><a href='#themeInfo_".$theme['id']."' class='e-expandit'>Close</a></div>";

		//if(E107_DEBUG_LEVEL > 0)
	//	{
		//	$text .= print_a($theme, true);
	//	}


		return $text;
	}

	/**
	 * Includes the theme's theme_config.php once its admin language file, languages/[Language]/admin.php or languages/[Language]_admin.php, is loaded.
	 *
	 * @return void
	 */
	function loadThemeConfig()
	{
		$mes = e107::getMessage();

		$newConfile = e_THEME.$this->id."/theme_config.php";

		$legacyConfile = e_THEME.$this->id."/".$this->id."_config.php"; // @Deprecated

		if(is_readable($newConfile))
		{
			$confile = $newConfile;
		}
		elseif(is_readable($legacyConfile))// TODO Eventually remove it. 
		{
			// NOTE:  this is debug info.. do not translate. 
			e107::getMessage()->addDebug("Deprecated Theme Config File found! Rename <b>".$this->id."_config.php.</b> to <b>theme_config.php</b> to correct this issue. .");
			$confile = $legacyConfile;		
		}
		else
		{
			return;
		}

		if(($this->themeConfigObj === null) )
		{
			e107::getDebug()->log("Loading : ".$confile);
			e107::themeLan('admin', $this->id);
			e107::themeLan('admin', $this->id, true);
			include ($confile);
			$className = 'theme_'.$this->id;

			if(class_exists('theme_config')) // new v2.1.4 theme_config is the class name.
			{
				$this->themeConfigObj = new theme_config();

				if(!$this->themeConfigObj instanceof e_theme_config)
				{
				    // debug - no need to translate.
                    e107::getMessage()->addWarning("class <b>theme_config</b> is missing 'implements e_theme_config'");
                }

				if(class_exists('theme_config_form')) // new v2.1.7
				{
					$this->themeConfigFormObj = new theme_config_form();
				}
			}
			elseif(class_exists($className)) // old way.
			{
				$this->themeConfigObj = new $className();
			}
			else
			{
				$this->themeConfigObj = false;
			}
		}

	}

	// TODO process custom theme configuration - .

	/**
	 * @return string|void
	 */
	function renderThemeConfig()
	{

		$mes = e107::getMessage();

		$frm = ($this->themeConfigFormObj !== null) ?  $this->themeConfigFormObj : e107::getForm();

		$pref = e107::getConfig()->getPref();
		e107::getDebug()->log("Rendering Theme Config");

		$this->loadThemeConfig();

		$value = e107::getThemeConfig($this->id)->getPref();

		if(empty($value) && !empty($pref['sitetheme_pref']))
		{
			$value = $pref['sitetheme_pref'];
		}

		if($this->themeConfigObj)
		{
			$var = call_user_func(array(&$this->themeConfigObj, 'config'));
			$text = ''; // avoid notice

			foreach ($var as $field=>$val)
			{
				if(self::isThemeConfigMarkupRow($field))
				{
					$text .= "<tr><td><b>".(isset($val['caption']) ? $val['caption'] : '')."</b>:</td><td colspan='2'>".(isset($val['html']) ? $val['html'] : '')."<div class='field-help'>".(isset($val['help']) ? $val['help'] : '')."</div></td></tr>";
				}
				else
				{
					if(!empty($val['multilan']) && isset($value[$field][e_LANGUAGE]))
					{
						$value[$field] = varset($value[$field][e_LANGUAGE]);
					}

					$tdClass = !empty($val['writeParms']['post']) ? 'form-inline' : '';
					$text .= "<tr><td><b>".(isset($val['title']) ? $val['title'] : '')."</b>:</td><td class='".$tdClass."' colspan='2'>".$frm->renderElement($field, varset($value[$field]), $val)."<div class='field-help'>".varset($val['help'])."</div></td></tr>";
				}
			}

			return $text;
		}

	}


	/**
	 * @return false|mixed|void
	 */
	function renderThemeHelp()
	{
		if($this->themeConfigObj)
		{
			return call_user_func(array(&$this->themeConfigObj, 'help'));
		}
	}


	/**
	 * Stores the theme's own configuration preferences, reporting what {@see e_pref::save()} reported: false when the write failed, 0 when there was nothing to write; a pre-v2.1.4 theme's process() has no failure contract, so the false it is entitled to return is reported as 0.
	 *
	 * @return bool|int|mixed|void
	 */
	function setThemeConfig()
	{
		$this->loadThemeConfig();

		if($this->themeConfigObj)
		{
			$name = get_class($this->themeConfigObj);

			if($name === 'theme_config') // v2.1.4 - don't use process() method.
			{
				$pref = e107::getThemeConfig($this->id);
				$values = $pref->getPref();

				$fields = call_user_func(array(&$this->themeConfigObj, 'config'));

				foreach($fields as $field=>$data)
				{
					if(self::isThemeConfigMarkupRow($field))
					{
						continue;
					}

					if(!empty($data['multilan']))
					{
						if(!isset($values[$field]) || !is_array($values[$field]))
						{
							$values[$field] = array();
						}

						$values[$field][e_LANGUAGE] = isset($_POST[$field][e_LANGUAGE]) ? $_POST[$field][e_LANGUAGE] : '';
					} else {
						$values[$field] = isset($_POST[$field]) ? $_POST[$field] : self::themeConfigEmptyValue($data);
					}
				}

				$saved = $pref->setPref($values)->save(true,false,false);

				if($saved !== false && $pref->hasData())
				{
					$siteThemePref = e107::getConfig()->get('sitetheme_pref');
					if(!empty($siteThemePref) && $pref === e107::getThemeConfig())
					{
						e107::getConfig()->set('sitetheme_pref')->save(false,true,false); // remove old theme pref
					}
				}

				e107::getCache()->clearAll('library'); // Need to clear cache in order to refresh library information.

				return $saved;
			}

			e107::getCache()->clearAll('library');

			$processed = call_user_func(array(&$this->themeConfigObj, 'process')); //pre v2.1.4

			return $processed === false ? 0 : $processed;
		}
	}

	/**
	 * Whether a row of a theme's theme_config::config() is raw markup rather than a field declaration: {@see themeHandler::renderThemeConfig()} writes out the row's caption, html and help without rendering a form element, and {@see themeHandler::setThemeConfig()} stores nothing for it.
	 *
	 * @param int|string $field key of the row in a theme's theme_config::config()
	 * @return bool
	 */
	private static function isThemeConfigMarkupRow($field)
	{
		return is_numeric($field);
	}

	/**
	 * The value stored for a theme configuration field absent from the POST; the types {@see e_form::renderElement()} posts as name[] get an empty array and every other type ''. A type whose picker always emits a hidden input (media) never goes absent, so it stays scalar.
	 *
	 * @param array $data field declaration from a theme's theme_config::config()
	 * @return array|string
	 */
	private static function themeConfigEmptyValue($data)
	{
		$type = varset($data['type']);

		if($type === 'checkboxes' || $type === 'comma' || $type === 'userclasses')
		{
			return array();
		}

		if(!in_array($type, array('dropdown', 'lanlist', 'language', 'country', 'userclass', 'layouts'), true))
		{
			return '';
		}

		$parms = varset($data['writeParms'], array());

		if($json = e107::getParser()->isJSON($parms))
		{
			$parms = $json;
		}

		if(is_string($parms))
		{
			parse_str($parms, $parms);
		}

		if($type === 'country' || $type === 'userclass' || $type === 'layouts' || ($type === 'dropdown' && isset($parms['optArray'])))
		{
			$options = $parms;
		}
		else
		{
			$options = varset($parms['__options'], array());
		}

		if(is_string($options))
		{
			parse_str($options, $options);
		}

		return empty($options['multiple']) ? '' : array();
	}

	/**
		 mode = 0 :: normal
		 mode = 1 :: selected site theme
		 mode = 2 :: selected admin theme
	*/
	function renderTheme($mode = 0, $theme = array())
	{
		$ns = e107::getRender();
		$pref = e107::getPref();

		if($mode === self::RENDER_ADMINPREFS && ($adminCss = e107::getTheme('admin')->getAdminCss()) !== null)
		{
			$pref['admincss'] = $adminCss;
		}

		$frm = e107::getForm();
		$tp = e107::getParser();

		$author 		= ($theme['email'] ? "<a href='mailto:".$theme['email']."' title='".$theme['email']."'>".$theme['author']."</a>" : $theme['author']);
		$website 		= ($theme['website'] ? "<a href='".$theme['website']."' rel='external'>".$theme['website']."</a>" : "");
	//	$preview 		= "<a href='".e_BASE."news.php?themepreview.".$theme['id']."' title='".TPVLAN_9."' >".($theme['preview'] ? "<img src='".$theme['preview']."' style='border: 1px solid #000;width:200px' alt='' />" : "<img src='".e_IMAGE_ABS."admin_images/nopreview.png' title='".TPVLAN_12."' alt='' />")."</a>";
	//	$main_icon 		= ($pref['sitetheme'] != $theme['path']) ? "<button class='btn btn-default btn-secondary btn-small btn-sm btn-inverse' type='submit'   name='selectmain[".$theme['id']."]' alt=\"".TPVLAN_10."\" title=\"".TPVLAN_10."\" >".$tp->toGlyph('fa-home',array('size'=>'2x'))."</button>" : "<button class='btn btn-small btn-default btn-secondary btn-sm btn-inverse' type='button'>".$tp->toGlyph('fa-check',array('size'=>'2x'))."</button>";
	//	$info_icon 		= "<a data-toggle='modal' data-bs-toggle='modal' data-target='".e_SELF."' href='#themeInfo_".$theme['id']."' class='e-tip' title='".TPVLAN_7."'><img src='".e_IMAGE_ABS."admin_images/info_32.png' alt='' class='icon S32' /></a>";
	//	$info_icon 		= "<a class='btn btn-default btn-secondary btn-small btn-sm btn-inverse e-modal'  data-modal-caption=\"".$theme['name']." ".$theme['version']."\" href='".e_SELF."?mode=".varset($_GET['mode'])."&id=".$theme['path']."&action=info'  title='".TPVLAN_7."'>".$tp->toGlyph('fa-info-circle',array('size'=>'2x'))."</a>";
//		$preview_icon 	= "<a title='Preview : ".$theme['name']."' rel='external' class='e-dialog' href='".e_BASE."index.php?themepreview.".$theme['id']."'>".E_32_SEARCH."</a>";
	//	$admin_icon 	= ($pref['admintheme'] != $theme['path'] ) ? "<button class='btn btn-default btn-secondary btn-small btn-sm btn-inverse' type='submit'   name='selectadmin[".$theme['id']."]' alt=\"".TPVLAN_32."\" title=\"".TPVLAN_32."\" >".$tp->toGlyph('fa-gears',array('size'=>'2x'))."</button>" : "<button class='btn btn-small btn-default btn-secondary btn-sm btn-inverse' type='button'>".$tp->toGlyph('fa-check',array('size'=>'2x'))."</button>";





		$theme['css'] = $this->filterStylesheets($mode, $theme);
		$price 			= '';


		if(strpos($theme['thumbnail'],'http') === 0)
		{
			$thumbPath = $theme['thumbnail'];	
			$previewPath = $theme['preview'][0];	
		}
		elseif(!empty($theme['thumbnail']))
		{
			$thumbPath = e_THEME.$theme['path'] ."/".$theme['thumbnail'];
			$previewPath = e_THEME.$theme['path'] ."/".$theme['thumbnail'];
			$class = 'admin-theme-preview';
		}
		else 
		{
			$thumbPath = e_IMAGE_ABS."admin_images/nopreview.png";
			$previewPath = e_BASE."index.php?themepreview.".$theme['id'];
			$class = 'admin-theme-nopreview';
		}

		if($mode === self::RENDER_ADMINPREFS)
		{
			foreach($theme['css'] as $val)
			{
				if(($pref['admincss'] === $val['name']) && !empty($val['thumbnail']) )
				{
					$thumbPath = e_THEME.$theme['path'] ."/".$val['thumbnail'];
					$previewPath = $thumbPath;
					$class = 'admin-theme-preview';
					break;
				}

			}

		}

		$thumbnail = "<img class='".$class."' src='".$thumbPath."' style='max-width:100%'  alt='' />";



		$preview_icon 	= "<a class='e-modal btn btn-default btn-secondary btn-sm btn-small btn-inverse' title=' ".TPVLAN_70." ".$theme['name']."' data-modal-caption=\"".$theme['name']." ".$theme['version']."\" rel='external'  href='".$previewPath."'>".$tp->toGlyph('fa-search',array('size'=>'2x'))."</a>";




		// Choose a Theme to Install.

		$this->id = $theme['path'];

		// load customn theme configuration fields.
		$this->loadThemeConfig();

		$text = '<div style="padding-bottom:100px">';

		$text .= "

        <ul class='nav nav-tabs'>
        <li class='nav-item active'><a class='nav-link active' data-toggle='tab' data-bs-toggle='tab' href='#core-thememanager-configure'>".LAN_CONFIGURE."</a></li>";


		if($this->themeConfigObj && call_user_func(array(&$this->themeConfigObj, 'config')) && $mode == self::RENDER_SITEPREFS)
		{
			$text .= "<li class='nav-item'><a class='nav-link' data-toggle='tab' data-bs-toggle='tab' href='#core-thememanager-customconfig'>".LAN_PREFS."</a></li>\n";
		}

		if($this->themeConfigObj && call_user_func(array(&$this->themeConfigObj, 'help')))
		{
			$text .= "<li class='nav-item'><a class='nav-link' data-toggle='tab' data-bs-toggle='tab' href='#core-thememanager-help'>".LAN_HELP."</a></li>\n";
		}

		$text .= "</ul>
		<div class='tab-content'>
			<div class='tab-pane active'  id='core-thememanager-configure'>
		        <table class='table adminform'>
		        	<colgroup>
		        		<col class='col-label' />
		        		<col class='col-control' />
						<col class='col-control' />
		        	</colgroup>
					<tr>
						<td><b>".TPVLAN_11."</b></td>
						<td>".$theme['version']."</td>
						<td class='well center middle' rowspan='9' style='text-align:center; vertical-align:middle;width:25%'>".$thumbnail."</td>
					</tr>";

					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".LAN_AUTHOR."</b>:</td><td style='vertical-align:top'>".$author."</td></tr>";
					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".TPVLAN_5."</b>:</td><td style='vertical-align:top'>".$website."</td></tr>";
					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".TPVLAN_6."</b>:</td><td style='vertical-align:top'>".$theme['date']."</td></tr>";

					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".TPVLAN_7."</b>:</td><td style='vertical-align:top'>".strip_tags($theme['info'],'b')."</td></tr>";
					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".LAN_CATEGORY."</b>:</td><td style='vertical-align:top'>".$theme['category']."</td></tr>";
					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".LAN_FOLDER."</b>:</td><td style='vertical-align:top'>".$theme['path']."</td></tr>";

				//		$text .= "<tr><td style='vertical-align:top; width:25%'><b>Price</b>:</td><td style='vertical-align:top'>".$price."</td></tr>";
					$text .= "<tr><td style='vertical-align:top; width:25%'><b>".TPVLAN_49."</b>:</td><td style='vertical-align:top'>";
					$text .= ($theme['xhtmlcompliant']) ? "W3C XHTML ".$theme['xhtmlcompliant'] : TPVLAN_71;
					$text .= ($theme['csscompliant']) ? " &amp; CSS ".$theme['csscompliant'] : "";
					$text .= "</td></tr>";


					if(is_dir(e_THEME.$this->id."/.git"))
					{
						$text .= "<tr><td><b>Developer</b></td>
							<td >".$this->frm->admin_button('git_pull', $this->id, 'primary', $tp->toGlyph('fa-refresh'). "Git Sync")."</td></tr>";
					}


					// site theme..
					if($mode == self::RENDER_SITEPREFS)
					{

						$text .= "
							<tr>
			                    <td style='vertical-align:top; width:24%;'><b>".TPVLAN_53."</b></td>
								<td style='vertical-align:top width:auto;'>";

							if(!empty($theme['plugins']['plugin']))
							{
								$text .= $this->renderPlugins($theme['plugins']['plugin']);
							}

						$text .= "&nbsp;</td>
							</tr>";

						/*$text .= "
							<tr>
			                    <td style='vertical-align:top; width:24%;'><b>".TPVLAN_30."</b></td>
								<td colspan='2' style='vertical-align:top width:auto;'>
								<input type='radio' name='image_preload' value='1'".($pref['image_preload'] ? " checked='checked'" : "")." /> ".TPVLAN_28."&nbsp;&nbsp;
								<input type='radio' name='image_preload' value='0'".(!$pref['image_preload'] ? " checked='checked'" : "")." /> ".TPVLAN_29."
								</td>
							</tr>";*/


						$itext = "<tr>
								<td style='vertical-align:top; width:24%'><b>".TPVLAN_50."</b>:</td>
								<td colspan='2' style='vertical-align:top'>
			                    <table class='table table-bordered table-striped'>
			                      	<colgroup>
			                      		<col class='col-tm-layout-default' style='width:10%' />
			                      		<col class='col-tm-layout-name' style='width:40%' />
										<col class='col-tm-layout-visibility' style='width:30%' />
										<col class='col-tm-layout-preset' style='width:20%' />
			                      	</colgroup>
									<tr>";
						$itext .=  "<th class='center top'>".TPVLAN_55."</th>";
						$itext .= "
										<th>".TPVLAN_52."</th>
										<th>".TPVLAN_56."&nbsp;<a href='#' class='e-tip' title=\"".TPVLAN_96."\">".ADMIN_INFO_ICON."</a></th>
										<th class='text-right' style='text-align:right'>".TPVLAN_54."</th>

									</tr>\n";


						foreach ($theme['layouts'] as $key=>$val)
						{
							$itext .= "
										<tr>";
							if($mode == self::RENDER_SITEPREFS)
							{
								if(!$pref['sitetheme_deflayout'])
								{
									$pref['sitetheme_deflayout'] = ($val['@attributes']['default'] == 'true') ? $key : "";
								}
								$itext .= "<td class='center'>\n";

								$itext .= "<input id='".$frm->name2id($key)."' type='radio' name='layout_default' value='{$key}' ".($pref['sitetheme_deflayout'] == $key ? " checked='checked'" : "")." />
											</td>";
							}

							$itext .= "<td style='vertical-align:top'><label for='".$frm->name2id($key)."'>";
						//	$itext .= ($val['@attributes']['previewFull']) ? "<a href='".e_THEME_ABS.$theme['path']."/".$val['@attributes']['previewFull']."' >" : "";
							$itext .= $val['@attributes']['title']."</label><div class='field-help'>".$key."</div>"; 
						//	$itext .= ($val['@attributes']['previewFull']) ? "</a>" : "";

							$custompage_count = (isset($pref['sitetheme_custompages'][$key])) ? " [".count($pref['sitetheme_custompages'][$key])."]" : "";
							$custompage_diz = "";
							$count = 1;
							if(isset($pref['sitetheme_custompages'][$key]) && count($pref['sitetheme_custompages'][$key]) > 0)
							{
								foreach ($pref['sitetheme_custompages'][$key] as $cp)
								{
									$custompage_diz .= "<a href='#element-to-be-shown-{$key}' class='btn btn-default btn-secondary btn-xs btn-mini e-expandit'>".trim($cp)."</a>&nbsp;";
									if($count > 4)
									{
										$custompage_diz .= "...";
									break;
									}
									$count++;
								}
							}
							else
							{
								$custompage_diz = "<a href='#element-to-be-shown-{$key}' class='e-tip btn btn-xs btn-default btn-secondary btn-mini e-expandit'>".LAN_NONE."</a> ";
							}


							$itext .= "</td>
											<td style='vertical-align:top'>";
							// Default

							// issue #3663: 1. custompages are "deleted" for the current selected layout
							// issue #3663: 2. custompages of the selected layout are not editable

							//if($pref['sitetheme_deflayout'] != $key)
							//if(isset($pref['sitetheme_custompages'][$key]))
							//{
								$itext .= $custompage_diz."<div class='e-hideme' id='element-to-be-shown-{$key}'>
										<textarea class='input-custompages' style='width:97%' rows='6' placeholder='usersettings.php' cols='20' name='custompages[".$key."]' >".(isset($pref['sitetheme_custompages'][$key]) ? implode("\n", $pref['sitetheme_custompages'][$key]) : "")."</textarea>";



								//TODO Later.
								if(e_DEBUG === true)
								{
									$itext .= "<small>(Not functional yet)</small>";
									$itext .= e107::getForm()->userclass('layoutUserclass['.$key.']',null, null, array('options'=>'public,member,admin,classes,no-excludes','size'=>'xxlarge'));
								}

								$itext .= "
								</div>\n";
							//}
							//else
							//{
							//	$itext .= TPVLAN_55;
							//}



							$itext .= "</td>";



							$itext .= "<td>";

							if(varset($val['menuPresets'])) 
							{
								$itext .= $this->renderPresets($key);
							}


							$itext .= "</td>

										</tr>";
						}




						$itext .= "</table></td></tr>";
					}


		//		$itext .= !$mode ? "<tr><td style='vertical-align:top;width:24%'><b>".TPVLAN_8."</b>:</td><td style='vertical-align:top'>".$previewbutton.$selectmainbutton.$selectadminbutton."</td></tr>" : "";

					if($mode == self::RENDER_ADMINPREFS)
					{

						$astext = "";
						$file = e107::getFile();

						$adminstyles = $file->get_files(e_ADMIN."includes");
						$adminstyle = self::getAdminStyle(varset($pref['adminstyle']));

						$astext = "\n<select id='mode2' name='adminstyle' class='form-control input-medium'>\n";

						foreach ($adminstyles as $as)
						{
							$style = str_replace(".php", "", $as['fname']);
							$astext .= "<option value='{$style}' ".($adminstyle == $style ? " selected='selected'" : "").">".$style."</option>\n";
						}
						$astext .= "</select>";

						$text .= "
						<tr>
							<td><b>".TPVLAN_41.":</b></td>
							<td>".$astext."</td>
						</tr>
						\n";

						$text .= "
						<tr>
							<td><b>" . TPVLAN_89 . "</b></td>
							<td colspan='2'>
								<div class='checkbox'>
								<label class='checkbox'>
									" . $frm->checkbox('adminpref', 1, (varset($pref['adminpref'], 0) == 1)) . "
								</label>
								</div>
							</td>
						</tr>
						\n";
					}


					$text .= varset($itext);

					// Render skin previews.
					if($skinText = self::renderSkin($theme, $mode, $pref))
					{
						$text .= $skinText;
					}
					elseif(!empty($theme['multipleStylesheets']) && $mode && !empty($theme['css']) && self::RENDER_SITEPREFS === $mode)
					{
						$pLabel =  TPVLAN_22;

						$text .= "
							<tr><td style='vertical-align:top;'><b>".$pLabel.":</b></td>
							<td colspan='2' style='vertical-align:top'>
							<table class='table table-bordered table-striped' >
							<tr>
			                	<td class='center' style='width:10%'>".TPVLAN_93."</td>
						  		<td style='width:20%'>".TPVLAN_52."</td>
								<td class='left'>".TPVLAN_7."</td>
							</tr>";

						foreach ($theme['css'] as $css)
						{

							$text2 = "";

							$text2 = "
								<td class='center'>
								<input id='".$frm->name2id($css['name'])."' type='radio' name='themecss' value='".$css['name']."' ".($pref['themecss'] == $css['name'] || (!$pref['themecss'] && $css['name'] == "style.css") ? " checked='checked'" : "")." />
								</td>
								<td><label for='".$frm->name2id($css['name'])."' >".$css['name']."</lable></td>
								<td>".($css['info'] ? $css['info'] : ($css['name'] == "style.css" ? TPVLAN_23 : TPVLAN_24))."</td>\n";

							$text .= ($text2) ? "<tr>".$text2."</tr>" : "";

						}

						$text .= "</table></td></tr>";
					}


					$text .= "</table>


			   		<div class='center buttons-bar'>";

					if($mode == self::RENDER_ADMINPREFS) // admin
					{
						$mainid = "selectmain[".$theme['id']."]";
						$text .= $this->frm->admin_button('submit_adminstyle', TPVLAN_35, 'update');
						//$text .= $this->frm->admin_button($mainid, TPVLAN_10, 'other');

					}
					else // main
					{
						$adminid = "selectadmin[".$theme['id']."]";
						$text .= $this->frm->admin_button('submit_style', TPVLAN_35, 'update');
						//$text .= $this->frm->admin_button($adminid, TPVLAN_32, 'other');
					}

					$text .= "<input type='hidden' name='curTheme' value='".$theme['path']."' />";

					$text .= "</div>
			</div>

			 <div class='tab-pane' id='core-thememanager-help'>".$this->renderThemeHelp()."</div>

			 <div class='tab-pane' id='core-thememanager-customconfig'>
			 	<table class='table adminform'>
		        	<colgroup>
		        		<col class='col-label' />
		        		<col class='col-control' />
						<col class='col-control' />
		        	</colgroup>

					".$this->renderThemeConfig()."

				</table>

				<div class='center buttons-bar'>";

				if($mode == self::RENDER_ADMINPREFS) // admin
				{
					$mainid = "selectmain[".$theme['id']."]";
					$text .= $this->frm->admin_button('submit_adminstyle', TPVLAN_35, 'update');
					//$text .= $this->frm->admin_button($mainid, TPVLAN_10, 'other');

				}
				else // main
				{
					$adminid = "selectadmin[".$theme['id']."]";
					$text .= $this->frm->admin_button('submit_style', TPVLAN_35, 'update');
					//$text .= $this->frm->admin_button($adminid, TPVLAN_32, 'other');
				}

				$text .= "<input type='hidden' name='curTheme' value='".$theme['path']."' />";

				$text .= "</div>
			</div>
        </div>
        </div>
		\n";

		return $text;
	}


	/**
	 * @param $mode
	 * @param $theme
	 * @return array|false
	 */
	private function filterStylesheets($mode, $theme)
	{

		$detected = array();

		if($mode == self::RENDER_SITEPREFS)
		{
			$detected = e107::getTheme()->getScope('css', 'front');
			$all = e107::getTheme()->getScope('css', 'all');

			foreach($theme['css'] as $k=>$v) // check if wildcard is present.
			{
				if($v['name'] == '*')
				{
					foreach($theme['files'] as $val) // get wildcard list of css files.
					{
						if(isset($detected[$val]) || isset($all[$val]))
						{
							continue;
						}

						if(substr($val,-4) === '.css' && strpos($val, "admin_") !== 0)
						{
							$detected[$val] = array('name'=>$val, 'info'=>'User-added Stylesheet', 'nonadmin'=>1);
						}
					}
					break;
				}
			}

		}
		elseif($mode === self::RENDER_ADMINPREFS)
		{
			$detected = e107::getTheme('admin')->getScope('css', 'admin');
		}

		return $detected;

	}


	/**
	 * @param $key
	 * @return string
	 */
	function renderPresets($key)
	{
		require_once (e_HANDLER."menumanager_class.php");
		$frm = e107::getForm();


		$men = new e_menuManager();
		$men->curLayout = $key;
		$preset = $men->getMenuPreset();

// 		print_a($preset); 
		//TODO LAN
		$text = "<div class='btn-group pull-right float-right float-end'>".$frm->admin_button("setMenuPreset[".$key."]", TPVLAN_73,'other');
		$text .= '<button class="btn btn-primary dropdown-toggle" data-toggle="dropdown" data-bs-toggle="dropdown">
		<span class="caret"></span>
		</button>
		<ul class="dropdown-menu dropdown-menu-right dropdown-menu-end col-selection">
		<!-- dropdown menu links -->
		<li class="dropdown-header">'.TPVLAN_74.'</li>
		';

		foreach($preset as $val)
		{
			$text .= "<li><a title='".$val['menu_name']."'>".str_replace("_menu","",$val['menu_name'])."</a></li>";	

		}					

		$text .= "</ul></div>";
		return $text;

	}


	/**
	 * @param $pluginOpts
	 * @return string
	 */
	function renderPlugins($pluginOpts)
	{

		// if there is 1 entry, then it's not the same array.
	//	$tmp = (varset($pluginOpts['plugin'][1])) ? $pluginOpts['plugin'] : $pluginOpts;
		$text = "";
		$frm = e107::getForm();
		$sql = e107::getDb();

		foreach ($pluginOpts as $p)
		{
			$plug = trim($p['@attributes']['name']);

			if(e107::isInstalled($plug))
			{
				$text .= $plug." ".ADMIN_TRUE_ICON;
			}
			else
			{
				//	echo $plug;
				if($sql->createQueryBuilder()->select('plugin_id')->from('plugin')->where('plugin_path', $plug)->limit(1)->execute())
				{
					$row = $sql->fetch();
					$name = "installplugin[".$row['plugin_id']."]";
					$text .= $this->frm->admin_button($name, ADLAN_121." ".$plug."", 'delete');
				}
				else
				{
					$text .= (varset($p['@attributes']['url']) && ($p['@attributes']['url'] != 'core')) ? "<a rel='external' href='".$p['@attributes']['url']."'>".$plug."</a> " : "<i>".$plug."</i>";
					$text .= ADMIN_FALSE_ICON;
				}

			}
			$text .= "&nbsp;&nbsp;&nbsp;";
		}

		return $text;
	}

	/**
	 * @param $page
	 * @return void
	 */
	function refreshPage($page = e_QUERY )
	{
		header("Location: ".e_SELF."?".$page);
		exit;
	}

	/**
	 * @return void
	 */
	function themePreview()
	{
		echo "<script>document.location.href='".e_BASE."index.php?themepreview.".$this->id."'</script>\n";
		exit;
	}


	/**
	 * Set Theme as Main Theme.
	 *
	 * @param string $name [optional] name (folder) of the theme to set.
	 * @return boolean TRUE on success, FALSE otherwise
	 */
	function setTheme($name = '', $contentCheck = true)
	{
		$core = e107::getConfig();
		$sql = e107::getDb();
		$mes = e107::getMessage();

		$themeArray = e107::getTheme()->getList("id");

		$name        = ($name) ? $name : vartrue($themeArray[$this->id]);
		$layout      = $pref['sitetheme_layouts'] = is_array($this->themeArray[$name]['layouts']) ? $this->themeArray[$name]['layouts'] : array();
		$deflayout   = $this->findDefault($name);
		$customPages = $this->themeArray[$name]['custompages'];
		$version     = $this->themeArray[$name]['version'];
		$glyphs      = $this->themeArray[$name]['glyphs'];
		$style       = $this->findDefaultCSS($name);

		$core->set('sitetheme', $name);
		$core->set('themecss', $style);
		$core->set('sitetheme_layouts', $layout);
		$core->set('sitetheme_deflayout', $deflayout);
		$core->set('sitetheme_custompages', $customPages);
		$core->set('sitetheme_glyphicons', $glyphs);

		$core->set('sitetheme_version', $version);

		if(!empty($this->themeArray[$name]['preferences']))
		{
			$themePrefs = $this->themeArray[$name]['preferences'];

			e107::getMessage()->addDebug("ThemePrefs found in theme.xml");

			$this->id = $name;
			$this->loadThemeConfig();

			$className = '';

			if(!empty($this->themeConfigObj))
			{
				$className = get_class($this->themeConfigObj);
			}
			if($className === 'theme_config') // new way.  2.1.4
			{
				$themeConfig = e107::getThemeConfig($name);

				e107::getMessage()->addDebug("Saving theme prefs to their own row: ".print_r($themePrefs,true));

				foreach($themePrefs as $key=>$val)
				{
					$themeConfig->add($key,$val);
				}

				$themeConfig->save(false,true,false);


			}
			else // old way.
			{
				e107::getMessage()->addDebug("Saving theme prefs to sitetheme_ref");
				 $core->set('sitetheme_pref', $this->themeArray[$name]['preferences']);
			}



		}

		if($contentCheck === true)
		{
			$sql->createQueryBuilder()->delete('menus')->where('menu_layout', '!=', '')->execute();
			$this->installContentCheck($name);
		}


		e107::getCache()->clear();
		e107::getCache()->clearAll('js');
		e107::getCache()->clearAll('css');
		e107::getCache()->clearAll('library');
		e107::getCache()->clearAll('browser');

		if($core->save(true,false,false))
		{
			$mes->addDebug("Default Layout: ".$deflayout);
			$mes->addDebug("Custom Pages: ".print_a($customPages,true));

			$med = e107::getMedia();
			$med->import('_common_image', e_THEME.$name, "^.*?logo.*?(\.png|\.jpeg|\.jpg|\.JPG|\.GIF|\.PNG)$");	
			$med->import('_common_image', e_THEME.$name, '', 'min-size=20000');



			$this->theme_adminlog('01', $name.', style.css');

			return true;
		}
		else
		{
		//	$mes->add(TPVLAN_3." <b>'".$name."'</b>", E_MESSAGE_ERROR);
			return true;
		}

	}


	/**
	 * @param $name
	 * @return false|void
	 */
	function installContentCheck($name)
	{
		$file = e_THEME.$name."/install/install.xml";
		$frm = e107::getForm();
		$tp = e107::getParser();

		if(!is_readable($file))
		{
			return false;
		}

		$mes = e107::getMessage();

		$xmlArray = e107::getXml()->loadXMLfile($file, 'advanced');

		$text = "
		<form action='".e_SELF."' method='post'>
		<div>
		<p>".TPVLAN_58."<br />
		".$tp->toHTML(TPVLAN_59, true).":<br />
		</p>

		<ul>";

		$lng = e107::getLanguage();

		foreach($xmlArray['database']['dbTable'] as $key=>$val)
		{
			$count = count($val['item']);
			$data = array('x'=> $count, 'y' => $val['@attributes']['name']);
			$text .= "<li>".$tp->lanVars(TPVLAN_60, $data)."</li>";
		}

		$text .= "</ul>";

		if(!empty($xmlArray['prefs']['core']))
		{
			$text .= "<p>".LAN_PREFS.":</p><ul>";
			foreach($xmlArray['prefs']['core'] as $key=>$val)
			{
				$text .= "<li>".$val['@attributes']['name']."</li>";
			}
			$text .= "</ul>";
		}

		$text .= "

		<p>".$tp->toHTML(TPVLAN_61, true)."</p>

		".$frm->admin_button('installContent',$name, 'warning', LAN_YES)."
		".$frm->admin_button('dismiss',0, 'cancel', LAN_NO)."
		</div>
		</form>
		";
	//	$text .= print_a($xmlArray, true);
		$mes->addInfo($text);
	}


	/**
	 * @param $name
	 * @return void
	 */
	function installContent($name)
	{
		$mes = e107::getMessage();
		$file = e_THEME.$name."/install/install.xml";
		e107::getXml()->e107Import($file, 'replace', true, false); // Overwrite specific core pref and tables entries. 
		$mes->addSuccess(LAN_UPDATED);
	}


	/**
	 * Find the default layout: the posted one where the theme declares it, else the one marked in theme.xml.
	 * @param $theme
	 * @return int|string|null null where the theme declares layouts and marks none of them default
	 */
	function findDefault($theme)
	{
		if(!empty($_POST['layout_default']))
		{
			$posted = e107::getParser()->filter($_POST['layout_default'], 'w');

			if($this->declaresLayouts($theme, array($posted)))
			{
				return $posted;
			}
		}

	//	$l = $this->themeArray[$theme];

	//	if(!$l)
		{
			$l = e107::getTheme($theme)->get(); // $this->getThemeInfo($theme);
		}


		if(!empty($l['layouts']))
		{
			foreach ($l['layouts'] as $key=>$val)
			{
				if(isset($val['@attributes']['default']) && ($val['@attributes']['default'] == "true"))
				{
					return $key;
				}
			}
		}
		else
		{
			return "";
		}

		return null;
	}

	/**
	 * @param string $theme theme folder
	 * @param array $layouts layout names as posted
	 * @return bool whether $theme declares every one of $layouts
	 */
	private function declaresLayouts($theme, $layouts)
	{
		$declared = e107::getTheme($theme)->get('layouts');

		foreach($layouts as $layout)
		{
			if(is_array($layout) || !isset($declared[$layout]))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Find the default css style as defined in theme.xml.  When not found, use 'style.css'.
	 * @param string $theme theme-folder name.
	 * @return string
	 */
	function findDefaultCSS($theme)
	{
		$l = e107::getTheme($theme)->get();

		if(empty($l['css']))
		{
			return 'style.css';
		}

		foreach($l['css'] as $item)
		{
			if(!empty($item['default']) && $item['default'] === 'true')
			{
				return $item['name'];
			}

		}

		return 'style.css';
	}

	/**
	 * @todo add admin log
	 */
	function setStyle()
	{
		global $pref,$e107cache;
		$sql            = e107::getDb();
		$ns             = e107::getRender();
		$mes            = e107::getMessage();

		$themeCSS       = vartrue($_POST['themecss'],'style.css');
		$themeLayout    = !empty($_POST['layout_default']) ? $_POST['layout_default'] : $this->findDefault($this->id);

		e107::getConfig()->setPosted('themecss',$themeCSS)->setPosted('sitetheme_deflayout', vartrue($themeLayout, 'default'));

		$msg = $this->setThemeConfig();

		if($msg === false)
		{
			$mes->addError(LAN_THEME_OPTIONS_NOT_SAVED);
		}
		elseif($msg)
		{
			$mes->add(TPVLAN_37, E_MESSAGE_SUCCESS);
			if(is_array($msg))
				$mes->add($msg[0], $msg[1]);
		}


	}

	/**
	 * @return void
	 */
	function setAdminStyle()
	{
		//TODO adminlog

		$config =  e107::getConfig();

		if(!empty($_POST['admincss']))
		{
			$config->setPosted('admincss', $_POST['admincss']);
		}

		$config->setPosted('adminstyle', $_POST['adminstyle'])
			->setPosted('adminpref', varset($_POST['adminpref'], 0))->save(true,true);


		e107::redirect(e_REQUEST_URI);

		/*return (e107::getConfig()->dataHasChangedFor('admincss')
			|| e107::getConfig()->dataHasChangedFor('adminstyle')
			|| e107::getConfig()->dataHasChangedFor('adminpref'));*/
	}

	/**
	 * @param $array
	 * @return void
	 */
	function SetCustomPages($array)
	{
		if(!is_array($array))
		{
			return;
		}
		$newprefs = array();
		foreach ($array as $key => $newpref)
		{
			$newpref = trim(str_replace("\r\n", "\n", $newpref));
			$newprefs[$key] = array_filter(explode("\n", $newpref));
			$newprefs[$key] = array_unique($newprefs[$key]);

		}

		if(e107::getPref('sitetheme_deflayout') == 'legacyCustom')
		{
			$newprefs['legacyCustom'] = array();
		}

		//setPosted couldn't be used here - sitetheme_custompages structure is not defined
		e107::getConfig()->set('sitetheme_custompages', e107::getParser()->toDB($newprefs));
	}

	/**
	 * Set the Theme layouts, as found in theme.xml
	 */
	function setLayouts()
	{
		$name = $this->id;
		$layout = is_array($this->themeArray[$name]['layouts']) ? $this->themeArray[$name]['layouts'] : array();	

		e107::getConfig()->set('sitetheme_layouts', $layout);

	}




	// Log event to admin log

	/**
	 * @param $msg_num
	 * @param $woffle
	 * @return void
	 */
	function theme_adminlog($msg_num = '00', $woffle = '')
	{
		if($this->noLog)
		{
			return;
		}
		global $pref,$admin_log;
		//  if (!varset($pref['admin_log_log']['admin_banlist'],0)) return;
		e107::getLog()->add('THEME_'.$msg_num, $woffle);
	}
	/**
	 * @param array $theme
	 * @param string $mode
	 * @param mixed $value
	 * @return array
	 */
	private static function renderSkin($theme, $mode, $pref)
	{

		$parms = [];
		$parms['path'] = e_THEME . $theme['path'] . '/';
		$parms['block-class'] = 'admin-css-selector col-md-3';
		$parms['placeholder'] = true;

		foreach($theme['css'] as $val)
		{
			if(empty($val['thumbnail']) && $mode !== self::RENDER_ADMINPREFS)
			{
				continue;
			}

			$kid = $val['name'];
			// $val['description'];
			$parms['optArray'][$kid] = array(
				'thumbnail' => $val['thumbnail'],
				'label'     => $val['info'] . "<br /><small>" . $val['description'] . "</small>",
			);
		}

		if(empty($parms['optArray']))
		{
			return '';
		}

		$text = "<tr><td style='vertical-align:top;'><b>" . TPVLAN_95 . ":</b></td>
								<td colspan='2' style='vertical-align:top'>
								";
		$css = ($mode === self::RENDER_ADMINPREFS) ? 'admincss' : 'themecss';
		$text .= e107::getForm()->radioImage($css, vartrue($pref[$css]), $parms);
		$text .= "</td></tr>";

		return $text;
	}


}


/**
 *
 */
interface e_theme_config
{
	/**
	 * Triggered on theme settings submit
	 * Catch and save theme configuration
	 */
//	public function process();

	/**
	 * Theme configuration user interface
	 * Print out config fields
	 */
	public function config(); // only config() is absolutely required.

	/**
	 * Theme help tab
	 * Print out theme help content
	 */
//	public function help();
}


/**
 * Interface e_theme_render
 * @see e107_themes/bootstrap3/theme.php
 * @see e107_themes/bootstrap3/admin_theme.php
 */
interface e_theme_render
{

	/**
	 * @return mixed
	 */
	public function init();

	/**
	 * @param $caption
	 * @param $text
	 * @param $mode
	 * @param $data
	 * @return mixed
	 */
	public function tablestyle($caption, $text, $mode='', $data=array());

}


/**
* Interface e_theme_library
*//*
interface e_theme_library
{
	public function config();
}*/
