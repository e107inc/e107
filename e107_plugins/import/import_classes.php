<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *
 *
 * $Source: /cvs_backup/e107_0.8/e107_plugins/import/import_classes.php,v $
 * $Revision$
 * $Date$
 * $Author$
 */

/*
Root classes for import and saving of data. Application-specific classes build on these
*/

class base_import_class
{
	var $ourDB          = null;
	var $DBPrefix       = '';
	var $currentTask    = '';
	var $copyUserInfo   = true;
	protected $arrayData = array();

	/** @var string[] tasks whose rows are the source site's own posts and headings, as opposed to what its members wrote */
	private static $postTasks = array('news', 'newscategory', 'page', 'pagechapter', 'links');

	/** @var string[] fields of those rows that are taken as they are */
	private static $takenAsGiven = array('page_password', 'link_name', 'link_url');

	/** @var int forums of the current task that {@see base_import_class::readerClass()} left to the main administrators */
	private $closedForums = 0;

	/** @var int rows of the current task that {@see base_import_class::leaveOut()} counted */
	private $leftOut = 0;

	/**
	 * Connect to the external DB if not already connected
	 */
	function database($database, $prefix)
	{		
		if ($this->ourDB == NULL)
		{
	  		$this->ourDB = e107::getDb('ourDB');
	  		$result = $this->ourDB->database($database,$prefix,true);
	  		// SQL identifiers cannot be bound; sanitise both components before they
	  		// are spliced into table references (e.g. `db`.prefixtable) by callers.
	  		$safeDatabase = "`".str_replace("`", "``", $database)."`";
	  		$safePrefix   = preg_replace('/[^A-Za-z0-9_]/', '', $prefix);
	  		$this->DBPrefix = $safeDatabase.".".$safePrefix;
	  		if ($result)
	  		{
	  	 		return $result;
	  		}

		}
		
		return TRUE;
	}

	/**
	 * Encode text from the source site the way e107 stores what a visitor without the right to post HTML types.
	 *
	 * @param string $text as the source site stored it, encoded or not
	 * @return string
	 */
	private static function sourceText($text)
	{
		$text = preg_replace('#<br\s*/?>\r?\n?#i', "\n", str_replace(array('&quot;', '&nbsp;'), array('"', "\xC2\xA0"), $text));
		$parts = preg_split('#(?=\[/code\b[^\]]*+\])#i', $text);

		for ($i = 0; $i < count($parts) - 1; $i++)
		{
			$block = preg_split('#(\[code\b[^\]]*+\])#i', $parts[$i], 2, PREG_SPLIT_DELIM_CAPTURE);
			$code = isset($block[2]) ? html_entity_decode($block[2], ENT_QUOTES, 'UTF-8') : '';

			if ($code !== '' && stripos($code, '[/code') === false)
			{
				$parts[$i] = $block[0].$block[1].$code;
			}
		}

		return e107::getParser()->toDB(implode('', $parts), true, false, 'no_php', 0);
	}

	/**
	 * @param array    $row
	 * @param string[] $asGiven names of the fields that are not text
	 * @return array $row with {@see base_import_class::sourceText()} applied to every other string that is not a number
	 */
	public static function sourceRow($row, $asGiven = array())
	{
		foreach ($row as $field => $value)
		{
			if (self::isText($field, $value, $asGiven))
			{
				$row[$field] = self::sourceText($value);
			}
		}

		return $row;
	}

	/**
	 * @param string   $field
	 * @param mixed    $value
	 * @param string[] $asGiven names of the fields that are not text
	 * @return bool
	 */
	private static function isText($field, $value, $asGiven)
	{
		return is_string($value) && !is_numeric($value) && !in_array($field, $asGiven);
	}

	/**
	 * @param array $row for e107's table, of {@see base_import_class::$postTasks} or of a feed
	 * @return array $row with {@see base_import_class::storedText()} applied to its text, except {@see base_import_class::$takenAsGiven}
	 */
	private function storedRow($row)
	{
		foreach ($row as $field => $value)
		{
			if (!self::isText($field, $value, self::$takenAsGiven))
			{
				continue;
			}

			$inHtml = preg_match('#^\[html\](.*)\[/html\]$#sD', $value, $match) === 1;
			$text = $this->storedText($inHtml ? $match[1] : $value);
			$row[$field] = ($inHtml && check_class(e107::getPref('post_html'))) ? '[html]'.$text.'[/html]' : $text;
		}

		return $row;
	}

	/**
	 * Text of a post or heading as an importer who may not post script stores it. A provider whose source keeps its text as e107 does overrides this.
	 *
	 * @param string $text as it was typed on the source site
	 * @return string as the importing administrator's own post would be stored
	 */
	protected function storedText($text)
	{
		$tp = e107::getParser();

		if (!check_class(e107::getPref('post_html')))
		{
			return $tp->toDB($text);
		}

		$text = preg_replace(array('#(<pre\b[^<>]*+>)\s*+<code\b[^<>]*+>#i', '#</code\s*+>\s*+(?=</pre\b)#i'), array('$1', ''), $text);

		$stored = $tp->toDB('[html]'.self::withoutBodyTag(self::withInsertedTextUnderlined($text)));

		return self::withoutScript(self::withCodeEncodedOnce(preg_replace('#^\[html\]#', '', $stored)));
	}

	/**
	 * @param string $stored
	 * @return string $stored without the second encoding that {@see e_parse::toDB()} gives the entities in a [code] block
	 */
	private static function withCodeEncodedOnce($stored)
	{
		$parts = preg_split('#(\[/?code\b[^\[\]]*+\])#i', $stored, -1, PREG_SPLIT_DELIM_CAPTURE);

		for ($i = 1; $i < count($parts); $i += 2)
		{
			if ($parts[$i][1] !== '/')
			{
				$parts[$i + 1] = preg_replace('#&amp;(?=(?:lt|gt|amp);)#', '&', $parts[$i + 1]);
			}
		}

		return implode('', $parts);
	}

	/**
	 * @param string $text
	 * @return string $text without "\r" and with <div> for <body>, so that {@see e_parse::cleanHtml()} leaves its start in place
	 */
	private static function withoutBodyTag($text)
	{
		return preg_replace('#<(/?)body#i', '<$1div', str_replace("\r", '', $text));
	}

	/**
	 * @param string $text
	 * @return string $text with <u> for <ins>
	 */
	protected static function withInsertedTextUnderlined($text)
	{
		return preg_replace('#<(/?)[iI]ns(?:[\s/][^<>]*+)?>#i', '<$1u>', $text);
	}

	/**
	 * @param string $stored as {@see e_parse::toDB()} returns it
	 * @return string $stored without script, its quotes entities again
	 */
	protected static function withoutScript($stored)
	{
		$clean = e107::getParser()->storedHtmlWithoutScript('[html]'.self::withoutBodyTag($stored));

		return str_replace(array('"', "'"), array('&quot;', '&#039;'), preg_replace('#^\[html\]#', '', $clean));
	}

	/**
	 * Set up a query for the specified task.  If $blank_user is TRUE, user ID Data in source data is ignored
	 * @return boolean TRUE on success. FALSE on error
	*/
	function setupQuery($task, $blank_user=FALSE)
	{
		return FALSE;
	}


	function saveData($dataRecord)
	{
		switch($this->currentTask)
		{
	  		case 'users' :
	    		return $this->saveUserData($dataRecord);
	    	break;

	  		case 'userclass' :
	    		return $this->saveUserClassData($dataRecord);
	    	break;

			case 'news' :
				return $this->saveNewsData($dataRecord);
			break;

			case 'newscategory' :
				return $this->saveNewsCategoryData($dataRecord);
			break;
			
			case 'page' :
				return $this->savePageData($dataRecord);
			break;

			case 'pagechapter' :
				return $this->savePageChapterData($dataRecord);
			break;

			case 'links' :
				return $this->saveLinksData($dataRecord);
			break;
			
			case 'media' :
				return $this->saveMediaData($dataRecord);
			break;
			
	  		case 'forum' :
	    		return $this->saveForumData($dataRecord);
	    	break;
			
		  	case 'forumthread' :
	    		return $this->saveForumThreadData($dataRecord);
	    	break;		
			
	  		case 'forumpost' :
	    		return $this->saveForumPostData($dataRecord);
	    	break;
	
		  	case 'forumtrack' :
	    		return $this->saveForumTrackData($dataRecord);
	    	break;			
			
	  		case 'polls' :
	    	break;
		}
		
		return FALSE;
  }


  // Return the next record as an array. All data has been converted to the appropriate E107 formats
  // Return FALSE if no more data
  // Its passed a record initialised with the default values
	function getNext($initial,$mode='db')
	{
		if($mode == 'db')
		{
			$result = $this->ourDB->fetch();
		}
		else
		{
			$result = current($this->arrayData);
			next($this->arrayData);
		}
		
		
		if (!$result) return FALSE;
		$target = FALSE;
		switch($this->currentTask)
		{
	  		case 'users' :
				$target = $this->copyUserData($initial, $result);
			break;

	  		case 'userclass' :
				$target = $this->copyUserClassData($initial, $result);
			break;

			case 'news' :
				$target = $this->copyNewsData($initial, $result);
	  		break;

			case 'newscategory' :
				$target = $this->copyNewsCategoryData($initial, $result);
	  		break;

			case 'page' :
				$target = $this->copyPageData($initial, $result);
	  		break;

			case 'pagechapter' :
				$target = $this->copyPageChapterData($initial, $result);
	  		break;

			case 'links' :
				$target = $this->copyLinksData($initial, $result);
	  		break;

			case 'media' :
				$target = $this->copyMediaData($initial, $result);
	  		break;
						
	  		case 'forum' :
				$target = $this->copyForumData($initial, $result);
	  		break; 
			
			case 'forumthread' :
				$target = $this->copyForumThreadData($initial, $result);
	  		break;
				
	  		case 'forumpost' :
				$target = $this->copyForumPostData($initial, $result);
	  		break;
			
			case 'forumtrack' :
				$target = $this->copyForumTrackData($initial, $result);
	  		break;
		  
	  		case 'polls' :
	  		break;
		  
	  		
		}

		$byDatabase = $mode == 'db';

		if (!is_array($target) || ($byDatabase && !in_array($this->currentTask, self::$postTasks)))
		{
			return $target;
		}

		if (!check_class(e107::getPref('post_script', e_UC_NOBODY)))
		{
			return $this->storedRow($target);
		}

		return $byDatabase ? $target : e107::getParser()->toDB($target);
	}


	// Called to signal that current task is complete; tidy up as required
	function endQuery()
	{
		if ($this->closedForums)
		{
			e107::getMessage()->addWarning(str_replace('[x]', $this->closedForums, LAN_CONVERT_75));
		}

		if ($this->leftOut)
		{
			e107::getMessage()->addWarning(str_replace(array('[x]', '[y]'), array($this->leftOut, $this->currentTask), LAN_CONVERT_76));
		}

		$this->closedForums = 0;
		$this->leftOut = 0;
		$this->currentTask = '';
	}

	/**
	 * The class that may read an imported forum; one that is for neither is counted for the message at the end of the task.
	 *
	 * @param bool $everyone whether the source site shows the forum to its visitors
	 * @param bool $members  whether it shows it to every member
	 * @return int
	 */
	protected function readerClass($everyone, $members)
	{
		if ($everyone || $members)
		{
			return $everyone ? e_UC_PUBLIC : e_UC_MEMBER;
		}

		$this->closedForums++;

		return e_UC_MAINADMIN;
	}

	/**
	 * Count the rows that the query of the current task passes over, for the message at the end of the task.
	 *
	 * @param string $from the source tables and the condition, as they follow FROM
	 * @return void
	 */
	protected function leaveOut($from)
	{
		if ($this->ourDB->execute("SELECT COUNT(*) AS left_out FROM {$from}") && ($row = $this->ourDB->fetch()))
		{
			$this->leftOut = (int) $row['left_out'];
		}
	}


	// Empty functions which descendants can inherit from

	function init()
	{
		return;
	}
	
		
	function copyUserData(&$target, &$source)
	{
		return $target;
	}

	function copyUserClassData(&$target, &$source)
	{
		return $target;
	}
	
	function copyNewsData(&$target, &$source)
	{
		return $target;
	}

	function copyNewsCategoryData(&$target, &$source)
	{
		return $target;
	}
	
	function copyPageData(&$target, &$source)
	{
		return $target;
	}

	function copyPageChapterData(&$target, &$source)
	{
		return $target;
	}

	function copyLinksData(&$target, &$source)
	{
		return $target;
	}
	
	function copyMediaData(&$target, &$source)
	{
		return $target;
	}
	
	function copyForumData(&$target, &$source)
	{
		return $target;
	}
	
	function copyForumPostData(&$target, &$source)
	{
		return $target;
	}
	
	function copyForumThreadData(&$target, &$source)
	{
		return $target;
	}
	
	function copyForumTrackData(&$target, &$source)
	{
		return $target;
	}

	/**
	 * Extensions this importer is willing to write, keyed by the constant
	 * getimagesize() reports. Anything else is refused rather than stored under
	 * a name nobody verified.
	 *
	 * WEBP is only reported from PHP 7.1, and SVG is never reported at all
	 * because getimagesize() cannot read it. An SVG carries script, so a format
	 * that cannot be verified is a format this does not import.
	 *
	 * BMP and ICO are here because e107's own media tables carry them and
	 * getimagesize() reports both: refusing a format the site already accepts
	 * would narrow the importer for no gain.
	 *
	 * @return array
	 */
	protected function importableImageTypes()
	{
		$types = array(
			IMAGETYPE_GIF  => 'gif',
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_PNG  => 'png',
			IMAGETYPE_BMP  => 'bmp',
			IMAGETYPE_ICO  => 'ico',
		);

		if(defined('IMAGETYPE_WEBP'))
		{
			$types[IMAGETYPE_WEBP] = 'webp';
		}

		return $types;
	}

	/**
	 * The extension a file's own bytes call for.
	 *
	 * @param string $path absolute path of a downloaded file
	 * @return string|false extension without a dot, or false when the bytes are
	 *                      not an image this importer stores
	 */
	protected function verifiedImageExtension($path)
	{
		if(!is_file($path) || filesize($path) < 1)
		{
			return false;
		}

		$info = @getimagesize($path);
		$types = $this->importableImageTypes();

		if(empty($info[2]) || !isset($types[$info[2]]))
		{
			return false;
		}

		return $types[$info[2]];
	}

	/**
	 * The stored name without its extension.
	 *
	 * Everything the remote host chose is dropped except the stem of the path,
	 * which is kept only so an administrator can recognise the file later. A
	 * digest of the whole address follows it, because a stem is not unique: one
	 * feed carrying 2020/01/header.jpg and 2021/05/header.jpg has two images and
	 * has to end up with two files.
	 *
	 * The same address always gives the same answer, which is what lets a second
	 * run of a feed recognise what it already holds.
	 *
	 * @param string $url    address the image came from
	 * @param string $prefix caller's own leader, e.g. the member id an avatar
	 *                       belongs to; sanitised as well, since a name assembled
	 *                       from two sources is only as safe as the looser one
	 * @return string
	 */
	protected function localImageBase($url, $prefix = '')
	{
		$path = parse_url($url, PHP_URL_PATH);
		$name = empty($path) ? '' : basename($path);
		$name = preg_replace('/\.[^.]*$/', '', $name);
		$name = trim(preg_replace('/[^A-Za-z0-9_-]/', '_', $name), '_');
		// The cast keeps the empty-name check honest on PHP 5.6, where
		// substr('' , 0, 60) is false rather than the '' every later PHP
		// returns; false would slip the === '' test and lose the fallback.
		$name = (string) substr($name, 0, 60);

		if($name === '')
		{
			$name = 'image';
		}

		return preg_replace('/[^A-Za-z0-9_-]/', '', $prefix).$name.'_'.substr(md5($url), 0, 10);
	}

	/**
	 * The name a downloaded image is stored under. The extension is the
	 * caller's, taken from the bytes.
	 *
	 * @param string $url    address the image came from
	 * @param string $ext    verified extension, without a dot
	 * @param string $prefix caller's own leader
	 * @return string
	 */
	protected function localImageName($url, $ext, $prefix = '')
	{
		return $this->localImageBase($url, $prefix).'.'.$ext;
	}

	/**
	 * The name this address is already stored under, if it is.
	 *
	 * Asked before the download, so a feed read twice does not fetch every
	 * image it already holds a second time. The extension is not known until
	 * the bytes arrive, so each one this importer writes is tried in turn.
	 *
	 * @param string $dir    absolute directory, with a trailing slash
	 * @param string $url    address the image came from
	 * @param string $prefix caller's own leader
	 * @return string|false
	 */
	protected function storedImageName($dir, $url, $prefix = '')
	{
		$base = $this->localImageBase($url, $prefix);

		foreach($this->importableImageTypes() as $ext)
		{
			if(is_file($dir.$base.'.'.$ext))
			{
				return $base.'.'.$ext;
			}
		}

		return false;
	}

	/**
	 * Download a remote file into the temporary directory.
	 *
	 * Its own method so a test can put bytes in place without a network, and so
	 * every importer fetches through the one call that {@see e_file::isUrlSafe()}
	 * guards.
	 *
	 * @param string $url
	 * @param string $localName file name relative to e_TEMP
	 * @return boolean
	 */
	protected function fetchRemoteFile($url, $localName)
	{
		return (bool) e107::getFile()->getRemoteFile($url, $localName, 'temp');
	}

	/**
	 * Fetch an image named by a feed and store it, under a name and an extension
	 * this side decided.
	 *
	 * The remote host chooses the URL, the Content-Type header and the payload.
	 * None of the three names the file: an extension a feed asks for is an
	 * extension the web server may hand to an interpreter, and e_MEDIA is inside
	 * the document root. The bytes are staged in e_TEMP, which is not served,
	 * and moved into place only once getimagesize() has said what they are.
	 *
	 * @param string $url    image address taken from the feed
	 * @param string $dir    absolute directory to store into, with a trailing slash
	 * @param string $prefix leader for the stored name, chosen by the caller
	 * @return string|false the stored file name, or false when nothing was stored
	 */
	protected function importRemoteImage($url, $dir, $prefix = '')
	{
		$stored = $this->storedImageName($dir, $url, $prefix);

		if($stored !== false)
		{
			return $stored;
		}

		$staged = 'import_'.md5($url.'.'.microtime()).'.tmp';

		if(!$this->fetchRemoteFile($url, $staged))
		{
			@unlink(e_TEMP.$staged);

			return false;
		}

		$ext = $this->verifiedImageExtension(e_TEMP.$staged);

		if($ext === false)
		{
			@unlink(e_TEMP.$staged);

			return false;
		}

		$name = $this->localImageName($url, $ext, $prefix);

		if(file_exists($dir.$name))
		{
			@unlink(e_TEMP.$staged);

			return $name;
		}

		if(!rename(e_TEMP.$staged, $dir.$name))
		{
			@unlink(e_TEMP.$staged);

			return false;
		}

		return $name;
	}

	/**
	 * @param $source
	 * @param $target
	 */
	public function debug($source,$target)
	{
		echo "<table style='width:100%'>
			<tr><th>Source CMS</th><th>Target e107</th></tr>
				<tr>
				<td style='vertical-align:top'>".$this->renderTable($source)."</td>
				<td style='vertical-align:top'>".$this->renderTable($target)."</td>
				</tr>
			</table>";

	}

	private function renderTable($source)
	{
		$text = "<table class='table table-striped table-bordered'>
			<tr><th>Field</th><th>Data</th></tr>";

		foreach($source as $k=>$v)
		{
				$text .= "<tr>
					<td style='width:50%;'>".htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8')."</td>
					<td>".htmlentities($v)."</td>
				</tr>";


		}

		$text .= "
			</table>
		";

		return $text;

	}
	
	//===========================================================
	//				UTILITY ROUTINES
	//===========================================================
	
	// Process all bbcodes in the passed value; return the processed string.
	// Works recursively
	// Start by assembling matched pairs. Then map and otherwise process as required.
	// Divide the value into five bits:
	//      Preamble - up to the identified bbcode (won't contain bbcode)
	//		BBCode start code
	//		Inner - text between the two bbcodes (may contain another bbcode)
	//		BBCode end code
	//		Trailer - remaining unprocessed text (may contain more bbcodes)
	// (Note: preg_split might seem obvious, but doesn't pick out the actual codes
	function proc_bb($value, $options = "", $maptable = null)
	{
	  $bblower = (strpos($options,'bblower') !== FALSE) ? TRUE : FALSE;		// Convert bbcode to lower case
	  $bbphpbb = (strpos($options,'phpbb') !== FALSE) ? TRUE : FALSE;		// Strip values as phpbb
	  $nextchar = 0;
	  $loopcount = 0;

	  while ($nextchar < strlen($value))
	  {
	    $firstbit = '';
	    $middlebit = '';
	    $lastbit = '';
	    $loopcount++;
		if ($loopcount > 10) return 'Max depth exceeded';
	    unset($bbword);
	    $firstcode = strpos($value,'[',$nextchar);
	    if ($firstcode === FALSE) return $value;   	// Done if no square brackets
	    $firstend = strpos($value,']',$firstcode);
	    if ($firstend === FALSE) return $value;		// Done if no closing bracket
	    $bbword = (string) substr($value,$firstcode+1,$firstend - $firstcode - 1);	// May need to process this more if parameter follows
		$bbparam = '';
		$temp = strpos($bbword,'=');
		if ($temp !== FALSE)
		{
		  $bbparam = (string) substr($bbword,$temp);
		  $bbword  = (string) substr($bbword,0,-strlen($bbparam));
		}
	    if (($bbword) && ($bbword == trim($bbword)))
	    {
	      $laststart = strpos($value,'[/'.$bbword,$firstend);    // Find matching end
		  $lastend   = strpos($value,']',$laststart);
		  if (($laststart === FALSE) || ($lastend === FALSE))
		  {   //  No matching end character
		    $nextchar = $firstend;	// Just move scan pointer along 
		  }
		  else
		  {  // Got a valid bbcode pair here
		    $firstbit = '';
		    if ($firstcode > 0) $firstbit = (string) substr($value,0,$firstcode);
		    $middlebit = (string) substr($value,$firstend+1,$laststart - $firstend-1);
		    $lastbit = (string) substr($value,$lastend+1,strlen($value) - $lastend);
		    // Process bbcodes here
			if ($bblower) $bbword = strtolower($bbword);
			if ($bbphpbb && (strpos($bbword,':') !== FALSE)) $bbword = (string) substr($bbword,0,strpos($bbword,':'));
			if ($maptable)
			{   // Do mapping
			  if (array_key_exists($bbword,$maptable)) $bbword = $maptable[$bbword];
			}
		    $bbbegin = '['.$bbword.$bbparam.']';
		    $bbend   = '[/'.$bbword.']';
		    return $firstbit.$bbbegin.$this->proc_bb($middlebit,$options,$maptable).$bbend.$this->proc_bb($lastbit,$options,$maptable);
		  }
	    }
		else
		{
		  $nextchar = $firstend+1;
		}
	  }  //endwhile;
	  
	}

}


