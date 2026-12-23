<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2010 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Cache handler
 *
 * $URL$
 * $Id$
*/

use e107\Cache\Release;

if (!defined('e107_INIT')) { exit; }

define('CACHE_PREFIX','<?php exit; ?>');

/**
 * Class to cache data as files, improving site speed and throughput.
 * FIXME - pref independant cache handler, cache drivers
 *
 * @package     e107
 * @subpackage	e107_handlers
 * @version     $Id$
 * @author      e107 Inc
 */
class ecache {

	public $CachePageMD5;
	public $CachenqMD5;
	public $UserCacheActive;			// Checkable flag - TRUE if user cache enabled
	public $SystemCacheActive;			// Checkable flag - TRUE if system cache enabled
	private $lastError;
	private $lastFile;

	const CACHE_PREFIX = '<?php exit; ?>';

	function __construct()
	{
		//$this->UserCacheActive = e107::getPref('cachestatus');
		//$this->SystemCacheActive = e107::getPref('syscachestatus');
	}

	/**
	 * Set the MD5 hash later page entries are filed under: of the address the site was opened by, its release and $text, or $text itself when $hash is false.
	 */
	public function setMD5($text, $hash=true)
	{
		if($text === null)
		{
			$this->CachePageMD5 = $this->contentHash(defset('e_QUERY'));
			return $this;
		}

		$this->CachePageMD5 = ($hash === true) ? md5($this->hashBase().$text) : $text;
		return $this;
	}


	/**
	 * @return mixed
	 */
	public function getMD5()
	{
		return $this->CachePageMD5;
	}

	/**
	 * What tells apart the entries of two addresses or two releases of one site: scheme, host and port are missing while {@see e107::set_urls_deferred()} hasn't run.
	 *
	 * @return string
	 */
	private function hashBase()
	{
		return defset('SITEURLBASE').e_HTTP.Release::getFingerprint();
	}

	/**
	 * Hash of what a cached page or menu was built from, the address the site was opened by and its release among it.
	 *
	 * @param string $variant what sets apart entries of one tag: the query for a page, the admin flag for an nq_ entry
	 * @return string
	 */
	private function contentHash($variant)
	{
		return md5($this->hashBase().e_BASE.e_LANGUAGE.THEME.USERCLASS_LIST.$variant.filemtime(THEME.'theme.php'));
	}

	/**
	 * @param $CacheTag
	 * @param bool $syscache
	 * @return string
	 * @desc Internal class function that returns the filename of a cache file based on the query.
	 * @scope private
	 * If the tag begins 'menu_', e_QUERY is not included in the hash which creates the file name
	 */
	function cache_fname($CacheTag, $syscache = false)
	{
		if(strpos($CacheTag, "nomd5_") === 0) {
			// Add 'nomd5' to indicate we are not calculating an md5
			$CheckTag = '_nomd5';
		}
		elseif (isset($this) && $this instanceof ecache)
		{
			if (defined("THEME"))
			{
				if (strpos($CacheTag, "nq_") === 0)
				{
					// We do not care about e_QUERY, so don't use it in the md5 calculation
					if (!$this->CachenqMD5)
					{
						$this->CachenqMD5 = $this->contentHash(defined("ADMIN") && ADMIN == true ? "admin" : "");
					}
					// Add 'nq' to indicate we are not using e_QUERY
					$CheckTag = '_nq_'.$this->CachenqMD5;

				}
				else
				{
					// It's a page - need the query in the hash
					if (!$this->CachePageMD5)
					{
						$this->CachePageMD5 = $this->contentHash(defset('e_QUERY'));
					}
					$CheckTag = '_'.$this->CachePageMD5;
				}
			}
			else
			{
				// Check if a custom CachePageMD5 is in use in e_module.php.
				$CheckTag = ($this->CachePageMD5) ? "_".$this->CachePageMD5 : "";
			}
		}
		else
		{
			$CheckTag = '';
		}
		$q = ($syscache ? "S_" : "C_").preg_replace("#\W#", "_", $CacheTag);
		
		if($syscache === true)
		{
			$CheckTag = ''; // no MD5 on system cache. XXX To be Checked. 
		}

		$fname = e_CACHE_CONTENT.$q.$CheckTag.'.cache.php';
		//echo "cache f_name = $fname <br />";
		$this->lastFile = $fname;
		return $fname;
	}

	/**
	 * Retrieve Cache data.
	 * @param $CacheTag
	 * @param bool|int $MaximumAge the time in minutes before the cache file 'expires'
	 * @param bool $ForcedCheck check even if cache pref is disabled.
	 * @param bool $syscache set to true when checking sys cache.
	 * @return string
	 * @desc Returns the data from the cache file associated with $query, else it returns false if there is no cache for $query.
	 * @scope public
	 */
	public function retrieve($CacheTag, $MaximumAge = false, $ForcedCheck = false, $syscache = false)
	{
		if(($ForcedCheck != false ) || ($syscache == false && $this->UserCacheActive) || ($syscache == true && $this->SystemCacheActive) && !e107::getParser()->checkHighlighting())
		{
			$cache_file = (isset($this) && $this instanceof ecache ? $this->cache_fname($CacheTag, $syscache) : self::cache_fname($CacheTag, $syscache));

			$mtime = @filemtime($cache_file);

			if($mtime === false)
			{
				$this->lastError = "Cache file not found: ".$cache_file;
				return false;
			}

			if ($MaximumAge !== false && ($mtime + ($MaximumAge * 60)) < time())
			{
				@unlink($cache_file);
				return false;
			}

			$ret = @file_get_contents($cache_file);

			if($ret === false)
			{
				$this->lastError = "Couldn't read ".$cache_file;
				return false;
			}

			if (strpos($ret, self::CACHE_PREFIX) === 0)
			{
				$ret = (string) substr($ret, strlen(self::CACHE_PREFIX));
			}
			elseif(strpos($ret, '<?php exit;') === 0)
			{
				$ret = (string) substr($ret, 11);
			}
			elseif(strpos($ret,'<?php') === 0)
			{
				$ret = (string) substr($ret, 5);		// Handle the history for now
			}

			return $ret;
		}
		return false;
	}

	/**
	 * Return the last error encountered during cache processing.
	 * @return mixed
	 */
	public function getLastError()
	{
		return $this->lastError;
	}

	/**
	 * Return the last error encountered during cache processing.
	 * @return mixed
	 */
	public function getLastFile()
	{
		return $this->lastFile;
	}

	/**
	 * @param string $CacheTag
	 * @param bool $MaximumAge the time in minutes before the cache file 'expires'
	 * @param bool $ForcedCheck
	 * @return string
	 * @desc Returns the data from the cache file associated with $query, else it returns false if there is no cache for $query.
	 * @scope public
	 */
	function retrieve_sys($CacheTag, $MaximumAge = false, $ForcedCheck = false)
	{
		if(isset($this) && $this instanceof ecache)
		{
			return $this->retrieve($CacheTag, $MaximumAge, $ForcedCheck, true);
		}
		else
		{
			return self::retrieve($CacheTag, $MaximumAge, $ForcedCheck, true);
		}
	}


	/**
	 * Write data under a tag, unless it carries the session token an entry's key does not distinguish
	 *
	 * @param string $CacheTag - name of tag for future retrieval - should NOT contain an MD5. 
	 * @param string $Data - data to be cached
	 * @param boolean $ForceCache [optional] if TRUE, writes cache even when disabled in admin prefs. 
	 * @param boolean $bRaw [optional] if TRUE, writes data exactly as provided instead of prefacing with php leadin
	 * @param boolean $syscache [optional]
	 * @return void|null
	 */
	public function set($CacheTag, $Data, $ForceCache = false, $bRaw=0, $syscache = false)
	{
		if(defined('E107_INSTALL') && E107_INSTALL === true)
		{
			return null;
		}

		$token = defset('e_TOKEN');

		if($token !== '' && is_string($Data) && strpos($Data, $token) !== false)
		{
			return null;
		}

		if(($ForceCache != false ) || ($syscache == false && $this->UserCacheActive) || ($syscache == true && $this->SystemCacheActive) && !e107::getParser()->checkHighlighting())
		{
			$cache_file = (isset($this) && $this instanceof ecache ? $this->cache_fname($CacheTag, $syscache) : self::cache_fname($CacheTag, $syscache));
			e107::writeFileAtomic($cache_file, ($bRaw? $Data : self::CACHE_PREFIX.$Data), 0755);
		}
	}

	/**
	* @return void
	* @param string $CacheTag - name of tag for future retrieval - should NOT contain an MD5
	* @param string $Data - data to be cached
	* @param bool   $ForceCache (optional, default false) - if TRUE, writes cache even when disabled
	* @param bool   $bRaw (optional, default false) - if TRUE, writes data exactly as provided instead of prefacing with php leadin
	* @desc Creates / overwrites the cache file for $query, $text is the data to store for $query.
	* @scope public
	*/
	function set_sys($CacheTag, $Data, $ForceCache = false, $bRaw=0)
	{
		if(isset($this) && $this instanceof ecache)
		{
			$this->set($CacheTag, $Data, $ForceCache, $bRaw, true);
		}
		else
		{
			self::set($CacheTag, $Data, $ForceCache, $bRaw, true);			
		}
	}


	/**
	 * Delete cached entries whose tag begins with $CacheTag, or every entry when
	 * $CacheTag is empty.
	 *
	 * THE SECOND ARGUMENT IS $syscache, NOT $related. Getting that wrong is silent
	 * and total: content and system entries live in separate namespaces, spelled
	 * 'C_' and 'S_' by {@see ecache::delete()}, so clear($tag, true) looks like it
	 * worked while every entry {@see ecache::set()} wrote is still on disk and
	 * still being served. Nothing returns an error, because clearing a namespace
	 * that holds nothing succeeds.
	 *
	 * Pass $syscache TRUE only to clear what set_sys()/retrieve_sys() wrote. To
	 * clear ordinary content, which is what a plugin or an admin page almost
	 * always wants, leave it FALSE.
	 *
	 * @param string $CacheTag prefix to match. Non-word characters are replaced
	 *                         with underscores before matching, so the tag here
	 *                         must be spelled as {@see ecache::set()} spelled it.
	 *                         Empty clears the whole namespace.
	 * @param boolean $syscache TRUE clears the system namespace ('S_'), FALSE the
	 *                          content namespace ('C_'). Not a "related entries"
	 *                          flag; see above.
	 * @param boolean $related also clear 'nq_'.$CacheTag and 'nomd5_'.$CacheTag.
	 *                         Those prefixes are chosen by whoever cached the
	 *                         entry, and {@see ecache::cache_fname()} reads them to
	 *                         decide whether e_QUERY joins the filename hash, so
	 *                         the same content can be held under all three
	 *                         spellings at once
	 * @return bool TRUE when the cache directory was readable, whether or not any
	 *              entry actually matched. Not a report that anything was deleted.
	 * @see ecache::clear_sys() for the system namespace without the boolean
	 */
	public function clear($CacheTag = '', $syscache = false, $related = false)
	{

		$file = ($CacheTag) ? preg_replace("#\W#", "_", $CacheTag)."*.cache.php" : "*.cache.php";
		e107::getEvent()->triggerAdminEvent('cache_clear', "cachetag=$CacheTag&file=$file&syscache=$syscache");
		e107::getEvent()->trigger('cache_clear', ['tag'=>$CacheTag, 'file'=>$file, 'system'=>$syscache]);
		$ret = self::delete(e_CACHE_CONTENT, $file, $syscache);

		if($CacheTag && $related) //TODO - too dirty - add it to the $file pattern above
		{
			self::delete(e_CACHE_CONTENT, 'nq_'.$file, $syscache);
			self::delete(e_CACHE_CONTENT, 'nomd5_'.$file, $syscache);
			//ecache::delete(e_CACHE_CONTENT, 'nq_'.$file, $syscache);
			//ecache::delete(e_CACHE_CONTENT, 'nomd5_'.$file, $syscache);
		}
		return $ret;
	}

	/**
	* @return bool
	* @param string $CacheTag
	* @desc Deletes cache files. If $query is set, deletes files named {$CacheTag}*.cache.php, if not it deletes all cache files - (*.cache.php)
	*/
	function clear_sys($CacheTag = '', $related = false)
	{


		if(isset($this) && $this instanceof ecache)
		{
			return $this->clear($CacheTag, true, $related);
		}
		else
		{
			self::clear($CacheTag, true, $related);
		//	ecache::clear($CacheTag, true, $related);
		}
	}

	/**
	* @return bool
	* @param string $dir
	* @param string $pattern
	* @desc Internal class function to allow deletion of cache files using a pattern, default '*.*'
	* @scope private
	*/
	function delete($dir, $pattern = "*.*", $syscache = false) {
		$pattern = ($syscache ? "S_" : "C_").$pattern;
		$pattern = str_replace(array("\*", "\?"), array(".*", "."), preg_quote($pattern));
		if (substr($dir, -1) != "/") {
			$dir .= "/";
		}
		if (is_dir($dir))
		{
 			$d = opendir($dir);
			while ($file = readdir($d)) {
				if (is_file($dir.$file) && preg_match("/^{$pattern}$/", $file)) {
					// Another request clearing the same cache can take the file
					// between the is_file() above and here, and the intent is
					// only that it end up gone.
					@unlink($dir.$file);
				}
			}
			closedir($d);
			return true;
		} else {
			return false;
		}
	}
	
	
	/**
	 * Clear Full Cache
	 * 'source' empties its folder again when the request ends, so nothing the request's own code works out after the clear is kept.
	 * @param string $type: content | system| browser | db | image | js | css | library | source
	 * @example clearAll('db');
	 */
	 
	function clearAll($type,$mask = null)
	{		
		$path = null;

		$event = e107::getEvent();

		if($type =='content')
		{
			$this->clear();
			$event->trigger('cache_clear_all', ['type'=>$type,'mask'=>$mask]);
			return;
		}
			
		if($type === 'system')
		{
			$this->clear_sys();
			$event->trigger('cache_clear_all', ['type'=>$type,'mask'=>$mask]);
			return;	
		}

		if($type === 'browser')
		{
			e107::getConfig()->set('e_jslib_browser_cache', time())->save(false);
			$event->trigger('cache_clear_all', ['type'=>$type,'mask'=>$mask]);
			return;	
		}

		if($type === 'db')
		{
			$path = e_CACHE_DB;
			$mask = ($mask == null) ? '.*\.php' : $mask;
		}

		if($type === 'image')
		{
			$path = e_CACHE_IMAGE;
			$mask = ($mask == null) ? '.*(\.cache\.bin|\.jpg|\.jpeg|\.png|\.gif|\.webp)' : $mask;
		}

		if($type === 'js')
		{
			$path = e_WEB."cache/";
			$mask = ($mask == null) ? '.*\.js' : $mask;
		}

		if($type === 'css')
		{
			$path = e_WEB."cache/";
			$mask = ($mask == null) ? '.*\.css' : $mask;
		}

		if($type === 'library')
		{
			$path = e_CACHE_CONTENT;
			$mask = ($mask == null) ? 'S_Library_.*\.cache\.php' : $mask;
		}

		if($type === 'source')
		{
			$folder = e107::getInstance()->get_override_rel('CACHE_SOURCE');
			$parent = realpath(dirname($folder));
			$path = ($parent === false) ? null : $parent.'/'.basename($folder).'/';
			$mask = ($mask == null) ? '.*\.php' : $mask;
		}

		if((null == $path) || (null == $mask))
		{
			return;
		}

		$this->deleteMatching($path, $mask);

		if($type === 'source')
		{
			register_shutdown_function(function () use ($path, $mask)
			{
				$this->deleteMatching($path, $mask);
			});
		}

		$event->trigger('cache_clear_all', ['type'=>$type,'mask'=>$mask]);
	}

	/**
	 * Deletes the files in $path whose names match $mask, dropping OPcache's copy of each first.
	 *
	 * @param string $path
	 * @param string $mask
	 * @return void
	 */
	private function deleteMatching($path, $mask)
	{
		$fl = e107::getFile(false);
		$fl->mode = 'fname';
		$files = $fl->get_files($path, $mask);

		if($files)
		{
			foreach ($files as $file)
			{
				e107::invalidateOpcache($path.$file);
				@unlink($path.$file);
			}
		}
	}
	
}
