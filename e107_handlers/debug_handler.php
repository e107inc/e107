<?php
/*
+ ----------------------------------------------------------------------------+
|     e107 website system
|
|     Copyright (C) 2008-2009 e107 Inc (e107.org)
|     http://e107.org
|
|
|     Released under the terms and conditions of the
|     GNU General Public License (http://gnu.org).
|
|     $Source: /cvs_backup/e107_0.8/e107_handlers/debug_handler.php,v $
|     $Revision$
|     $Date$
|     $Author$
+----------------------------------------------------------------------------+
*/

//
// IMPORTANT Info for devs who want to add to and/or use debug definitions!
//
// MAKING NEW DEBUG DEFS
// The debug levels are Single Bit Binary Values. i.e, 1,2,4,8,16...
// In the table below, if you want to define a new value:
// - If it is debug info ALL devs will often want, then pick one of
//   the remaining "FILLIN" items and give it the name and definition you need
// - If it is a detail item not often used, simply add yours to the end of the
//   list, multiplying the previous value by 2 to get the the next 'bit' number
// - In either case, create one or more shortcut/abbreviations in $aDebugShortcuts
//   to make it easy for dev's to specify the new display item.
//


if (!defined('e107_INIT')) { exit; }

require_once(e_HANDLER.'session_handler.php');


/**
 *
 */
class e107_debug {

	private static $debug_level = 0;

	/** @var string|null the debug cookie the address asked for, '' to clear it, null for no change */
	private static $sticky = null;

	/** @var bool whether a token, before anything could judge it, was what let this request choose */
	private static $byToken = false;

    /* DEBUG shortcuts */
	private static $aDebugShortcuts = array(
		'all'		 	  => 255,     // all basics
		'basic'			=> 255,     // all basics
		'b'				  => 255,     // all basics
		'warn'			=> 1,       // just php warnings, parse errrors, debug log, etc
		'showsql'		=> 2,       // sql basics
		'counts'		=> 4,       // traffic counters

		'detail'		=> 16740351,   // (0+0xfffff-32768-4096) all details, except notice and inline sc
		'd' 			  => 16740351,   // all details, except notice and inline sc
		'time' 			=> 256,     // time details and php errors
		'sql' 			=> 512,     // sql details and php errors
		'paths' 		=> 1024,		// dump path strings
		'bbsc' 			=> 2048,		// show bb and sc details
		'sc'			  => 4096,   		// Shortcode paths dumped inline
		'backtrace' => 8192,		// show backtrace when PHP has errors
		'deprecated'	=> 16384,   // show if code is using deprecated functions
		'notice'		=> 32768,   // detailed notice error messages?
		'inc'       =>  65536,  // include files
		'everything'=> 16773119,   //(0+0xffffff-4096) 24 bits set, except shortcode paths 
														// removed: inline debug breaks pages!
	);

	function __construct()
	{

	}

	/**
	 * @return string[]
	 */
	public static function getAliases()
	{
		return array(
			'off'           => 'Off',
			'basic'         => 'Basic',
			'counts'        => 'Traffic Counters',
			'showsql'       => 'SQL Analysis',
			'time'          => 'Time Analysis',
			'notice'        => 'Notices (PHP)',
			'warn'          => 'Warnings (PHP)',
			'backtrace'     => 'Backtraces (PHP)',
			'deprecated'    => 'Deprecated Functions (PHP)',
			'inc'           => 'Included Files (PHP)',
			'paths' 		=> 'Paths + Variables',		// dump path strings
			'bbsc' 			=> 'BBCodes + Shortcodes',		// show bb and sc details
			'sc'			=> 'Shortcode Placement',   		// Shortcode paths dumped inline
			'sql' 			=> 'SQL Analysis (Detailed)',     // sql details and php errors
			'everything' 	=> 'All Details',
		);

	}

	/**
	 *  Returns the currently active debug mode as an alias. eg. 'basic'
	 *  @return string|null
	 */
	public static function getShortcut()
	{
		$menu = self::address();

		if(!empty($menu))
		{
			list($tmp,$alias) = explode('=', $menu);
			return str_replace(['!','+','-', '0', '1'],'',$alias);
		}

		$cookie = self::remembered();

		if(empty($cookie))
		{
			return null;
		}

		$a = self::$aDebugShortcuts;
		unset($a['all'], $a['b'], $a['d']); // remove duplicates.

		$keys = array_flip($a);

		list($tmp,$level) = explode('=',$cookie);

		$level = (int) $level;

		return isset($keys[$level]) ? $keys[$level] : null;
	}

	/**
	 * @return bool
	 */
	public static function activated()
    {
        if ((self::remembered() !== null) || deftrue('e_DEBUG') || (strpos(self::address(), "debug") === 0)) // ADMIN and getperms('0') are not available at this point.
        {
            return true;
        }

        return false;
    }

	/**
	 * Once class2.php's token check has run, set or clear the debug cookie the address asked for.
	 *
	 * @return bool false when only a token let this request choose a debug level and nothing judged it, so the request must be refused
	 */
	public static function remember()
	{
		if(self::$byToken && !self::tokenIsJudged())
		{
			return false;
		}

		if(self::$sticky !== null)
		{
			cookie('e107_debug_level', self::$sticky, (self::$sticky === '') ? time() - 3600 : time() + 86400);
			self::$sticky = null;
		}

		return true;
	}

	/**
	 * @return string the token a link choosing a debug level has to carry, or '' when the browser vouches for its own requests or no token would be judged
	 */
	public static function linkToken()
	{
		return (e_core_session::requestStartedHere() === null && self::tokenIsJudged()) ? (string) e_TOKEN : '';
	}

	/**
	 * @return bool whether the address asks for the showsql query listing and this request may choose to show it; a token decides only once class2.php's check has validated it, so the queries before that check go unlisted
	 */
	public static function listsQueries()
	{
		if(strpos((string) varset($_SERVER['QUERY_STRING']), 'showsql') === false)
		{
			return false;
		}

		$judged = self::judged();

		return ($judged === null) ? self::tokenIsJudged() : $judged;
	}

	/**
	 * May this request choose a debug level: a same-origin or typed request by the browser's word, or one carrying a token where the browser says nothing?
	 *
	 * @param bool $remembered whether the debug cookie is asking, rather than the address
	 * @return bool
	 */
	private static function mayChoose($remembered = false)
	{
		$judged = self::judged($remembered);

		if($judged === null)
		{
			self::$byToken = true;

			return true;
		}

		return $judged;
	}

	/**
	 * What the browser says about whether this request may choose, before any token is taken into account.
	 *
	 * @param bool $remembered whether the debug cookie is asking, rather than the address
	 * @return bool|null null when the browser says nothing and only the token the request carries could let it choose
	 */
	private static function judged($remembered = false)
	{
		$started = e_core_session::requestStartedHere(!$remembered);

		if($started !== null)
		{
			return $started;
		}

		if($remembered)
		{
			return true;
		}

		return e_core_session::hasSubmittedToken() ? null : false;
	}

	/**
	 * @return bool whether class2.php's check validated this request's token, which it does only where the token protection is on and reads tokens
	 */
	private static function tokenIsJudged()
	{
		return defined('e_TOKEN') && e_session::modeUsesToken(e_session::tokenCheckMode());
	}

	/**
	 * @return string e_MENU when it asks for a debug level, or '' when it does not or this request may not choose one
	 */
	private static function address()
	{
		$menu = defined('e_MENU') ? (string) e_MENU : '';

		return ((strpos($menu, 'debug') !== false) && self::mayChoose()) ? $menu : '';
	}

	/**
	 * @return string|null the debug cookie, or null when there is none or this request may not use it
	 */
	private static function remembered()
	{
		return (isset($_COOKIE['e107_debug_level']) && self::mayChoose(true)) ? (string) $_COOKIE['e107_debug_level'] : null;
	}


	/**
	 * @return bool
	 */
	public static function init()
    {
        global $error_handler;

        $pattern = '/debug(=?)(.*?),?(!|\+|stick|-|unstick|$)/';

        if(is_object($error_handler) && $error_handler->debug && !e107::getE107('debug') && !self::mayChoose(isset($_COOKIE['e107_debug_level'])))
        {
            $error_handler->debug = false;
            error_reporting(E_ERROR | E_PARSE);
        }

        if(defined('e_MENU') && preg_match($pattern, (string) e_MENU, $unstick) && in_array($unstick[3], array('-', 'unstick'), true))
        {
            self::$sticky = '';
        }

        if(!self::activated())
        {
            self::setConstants();
            return false;
        }

        $menu = self::address();
        $cookie = self::remembered();

        if (preg_match($pattern, $menu, $debug_param) || ($cookie !== null))
        {
            $dVals = '';
            if (!isset($debug_param[1]) || ($debug_param[1] == '')) $debug_param[1] = '=';
            if ($cookie !== null)
            {
                $dVals = (string) substr($cookie, 6);
            }

            if (preg_match($pattern, $menu))
            {
                $dVals = $debug_param[1] == '=' ? $debug_param[2] : 'everything';
            }

            $aDVal = explode('.', $dVals); // support multiple values, OR'd together
            $dVal = 0;


            foreach ($aDVal as $curDVal)
            {
                if (isset(self::$aDebugShortcuts[$curDVal]))
                {
                    $dVal |= self::$aDebugShortcuts[$curDVal];
                }
                else
                {
                    $dVal |= intval($curDVal);
                }
            }

            if (isset($debug_param[3]))
            {
                if ($debug_param[3] == '!' || $debug_param[3] == '+' || $debug_param[3] == 'stick')
                {
                    self::$sticky = 'level=' . $dVal;
                }
            }

            self::$debug_level = $dVal;
        }

        self::setConstants();

        return true;
    }


    /**
     * Define all debug constants -- each one will be zero or a value
     * USING DEBUG DEFINITIONS
     * Since these are Bit Values, **never** test using < or > comparisons. Always
     * test using boolean operations, such as
     * @example if (E107_DBG_PATH)
     * @example if (E107_DBG_SQLQUERIES | E107_DBG_SQLDETAILS)
     * Since constants are defined for all possible bits, you should never need to use a number value like
     * @example if (E107_DEBUG_LEVEL & 256)
     * And there's never a reason to use
     * if (E107_DEBUG_LEVEL > 254)
     */
	private static function setConstants()
    {

        if(!defined('E107_DEBUG_LEVEL'))
        {
            define('E107_DEBUG_LEVEL', self::getLevel());
        }

        // Basic levels
        define('E107_DBG_BASIC',		(E107_DEBUG_LEVEL & 1));       // basics: worst php errors, sql errors, log, etc
        define('E107_DBG_SQLQUERIES',	(E107_DEBUG_LEVEL & 2));       // display all sql queries
        define('E107_DBG_TRAFFIC',		(E107_DEBUG_LEVEL & 4));       // display traffic counters
        define('E107_DBG_FILLIN8',		(E107_DEBUG_LEVEL & 8));       // fill in what it is
        define('E107_DBG_FILLIN16',		(E107_DEBUG_LEVEL & 16));      // fill in what it is
        define('E107_DBG_FILLIN32',		(E107_DEBUG_LEVEL & 32));      // fill in what it is
        define('E107_DBG_FILLIN64',		(E107_DEBUG_LEVEL & 64));      // fill in what it is
        define('E107_DBG_FILLIN128',	(E107_DEBUG_LEVEL & 128));     // fill in what it is

        // Gory detail levels
        define('E107_DBG_TIMEDETAILS',(E107_DEBUG_LEVEL &   256));    // detailed time profile
        define('E107_DBG_SQLDETAILS',	(E107_DEBUG_LEVEL &   512));    // detailed sql analysis
        define('E107_DBG_PATH',     	(E107_DEBUG_LEVEL &  1024));    // show e107 predefined paths
        define('E107_DBG_BBSC',     	(E107_DEBUG_LEVEL &  2048));    // Show BBCode/ Shortcode usage in postings
        define('E107_DBG_SC',       	(E107_DEBUG_LEVEL &  4096));    // Dump (inline) SC filenames as used
        define('E107_DBG_ERRBACKTRACE',	(E107_DEBUG_LEVEL &  8192));    // show backtrace for php errors
        define('E107_DBG_DEPRECATED', (E107_DEBUG_LEVEL & 16384));    // Show use of deprecated functions
        define('E107_DBG_ALLERRORS',	(E107_DEBUG_LEVEL & 32768));    // show ALL php errors (including notices), not just fatal issues
        define('E107_DBG_INCLUDES',   (E107_DEBUG_LEVEL & 65536));    // show included file list
        define('E107_DBG_NOTICES',   (E107_DEBUG_LEVEL & 32768));    // show included file list

        if(!defined('e_DEBUG'))
        {
            $e_DEBUG = (E107_DEBUG_LEVEL > 0);
            define('e_DEBUG', $e_DEBUG);
        }

    }

	/**
	 * @return int
	 */
	public static function getLevel()
    {
        return self::$debug_level;
    }

	/**
	 * @param $level
	 * @return void
	 */
	public static function setLevel($level = 0)
    {
       self::$debug_level = $level;
    }


	/**
	 * @return void
	 */
	function set_error_reporting()
	{
	}
}

// Quick debug message logger
// Example: e7debug(__FILE__.__LINE__.": myVar is ".print_r($myVar,TRUE));
/*
function e7debug($message,$TraceLev=1)
{
  if (!E107_DEBUG_LEVEL) return;
	global $db_debug;
	if (is_object($db_debug))
	{
		$db_debug->log($message,$TraceLev);
	}
}
*/
