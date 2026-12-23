<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * e107 Core functions
 *
 * $Source: /cvs_backup/e107_0.8/e107_handlers/core_functions.php,v $
 * $Revision$
 * $Date$
 * $Author$
*/

// Loaded here, ahead of everything else, so that e_random is available to any
// consumer that runs before the composer autoloader: the session token and the
// installer both need it early.
require_once(__DIR__ . '/random_handler.php');

//

//

/**
 * Use these to combine isset() and use of the set value. or defined and use of a constant
 * i.e. to fix  if($pref['foo']) ==> if ( varset($pref['foo']) ) will use the pref, or ''.
 * Can set 2nd param to any other default value you like (e.g. false, 0, or whatever)
 * $testvalue adds additional test of the value (not just isset())
 * Examples:
 * <code>
 * $something = pref;  Bug if pref not set         ==> $something = varset(pref);
 * $something = isset(pref) ? pref : "";              ==> $something = varset(pref);
 * $something = isset(pref) ? pref : default;         ==> $something = varset(pref,default);
 * $something = isset(pref) && pref ? pref : default; ==> use varsettrue(pref,default)
 * </code>
 * 
 * @param mixed $val
 * @param mixed $default [optional]
 * @return mixed
 */
function varset(&$val, $default='')
{
	if (isset($val)) { return $val; }
	return $default;
}

/**
 * Check if the given string is defined (constant)
 * 
 * @param string $str
 * @param mixed $default [optional]
 * @return mixed 
 */
function defset($str, $default='')
{
	if(is_array($str))
	{
		return false;
	}

	if (defined($str)) { return constant($str); }
	return $default;
}

/**
 * Variant of {@link varset()}, but only return the value if both set AND 'true'
 * @deprecated - use vartrue();
 * @param mixed $val
 * @param mixed $default [optional]
 * @return mixed
 */
function varsettrue(&$val, $default='')
{
	trigger_error('<b>varsettrue() is deprecated.</b> Use vartrue() instead.', E_USER_DEPRECATED); // NO LAN
	return vartrue($val, $default);
}

/**
 * Alias of {@link varsettrue()}
 * 
 * @param mixed $val
 * @param mixed $default [optional]
 * @return mixed
 */
function vartrue(&$val, $default='')
{

	if (isset($val) && $val) { return $val; }
	return $default;
}

/**
 * Variant of {@link defset()}, but only return the value if both defined AND 'true'
 * @deprecated  - use deftrue()
 * @param string $str
 * @param mixed $default [optional]
 * @return mixed
 */
function defsettrue($str, $default='')
{
    trigger_error('<b>defsettrue() is deprecated.</b> Use deftrue() instead.', E_USER_DEPRECATED); // NO LAN
	if (defined($str) && constant($str)) { return constant($str); }
	return $default;
}

/**
 * Alias of {@link defsettrue()}
 * 
 * @param string $str
 * @param mixed $default [optional]
 * @return mixed
 */
function deftrue($str, $default='')
{
	if (defined($str) && constant($str)) { return constant($str); }
	return $default;
}

/**
 * @param $fname
 * @return mixed
 */
function e107_include($fname)
{
	global $_E107;
	$ret = (isset($_E107['debug']) || deftrue('e_DEBUG')) ? include($fname) : @include($fname);
	return $ret;
}

/**
 * @param $fname
 * @return mixed|string
 */
function e107_include_once($fname)
{
	global $_E107;
	if(is_readable($fname))
	{
		$ret = (isset($_E107['debug']) || deftrue('e_DEBUG')) ? include_once($fname) : @include_once($fname);
	}
	return (isset($ret)) ? $ret : '';
}

/**
 * @param $fname
 * @return mixed
 */
function e107_require_once($fname)
{
	global $_E107;
	
	$ret = ((isset($_E107['debug']) || deftrue('e_DEBUG')) ? require_once($fname) : @require_once($fname));
	
	return $ret;
}

/**
 * @param $fname
 * @return mixed
 */
function e107_require($fname)
{
	global $_E107;
	$ret = ((isset($_E107['debug']) || deftrue('e_DEBUG')) ? require($fname) : @require($fname));
	return $ret;
}


/**
 * @param $var
 * @param $return
 * @return bool|string
 */
function print_a($var, $return = FALSE)
{
	if( ! $return)
	{
		echo '<pre>'.htmlspecialchars(print_r($var, TRUE), ENT_QUOTES, 'utf-8').'</pre>';
		return TRUE;
	}

	return '<pre>'.htmlspecialchars(print_r($var, true), ENT_QUOTES, 'utf-8').'</pre>';

}

/**
 * @param $expr
 * @return void
 */
function e_print($expr = null)
{
	$args = func_get_args();
	if(!$args) return;
	foreach ($args as $arg) 
	{
		print_a($arg);
	}
}

/**
 * @param $expr
 * @return void
 */
function e_dump($expr = null)
{
	$args = func_get_args();
	if(!$args) return;
	
	echo '<pre>';
	call_user_func_array('var_dump', $args);
	echo '</pre>';
}

/**
 * Strips slashes from a var if magic_quotes_gqc is enabled
 * @deprecated
 * @param mixed $data
 * @return mixed
 */
function strip_if_magic($data)
{
	if (MAGIC_QUOTES_GPC === true)
	{
		return array_stripslashes($data);
	}

	return $data;

}

/**
 * Return an array with changes between 2 arrays. 
 */
function array_diff_recursive($array1, $array2) 
{
	$ret = array();

	foreach($array1 as $key => $val) 
	{
    	if(is_array($array2) && array_key_exists($key, $array2))
    	{
      		if(is_array($val)) 
      		{
        		$diff = array_diff_recursive($val, $array2[$key]);

				if(count($diff)) 
	        	{
	        	 	$ret[$key] = $diff; 
				}
			} 
			else 
			{
				if($val != $array2[$key]) 
	        	{
					$ret[$key] = $val;
				}
			}
		} 
    	else 
    	{
    	  $ret[$key] = $val;
		}
	}
	
  return $ret;
}


/**
 * Strips slashes from a string or an array
 *
 * @param $data
 * @return array|string
 */
function array_stripslashes($data)
{
	return is_array($data) ? array_map('array_stripslashes', $data) : stripslashes($data);
}

/**
 * @return void
 */
function echo_gzipped_page()
{

    if(headers_sent())
	{
        $encoding = false;
    }
	elseif( strpos($_SERVER["HTTP_ACCEPT_ENCODING"], 'x-gzip') !== false )
	{
        $encoding = 'x-gzip';
    }
	elseif( strpos($_SERVER["HTTP_ACCEPT_ENCODING"],'gzip') !== false )
	{
        $encoding = 'gzip';
    }
	else
	{
        $encoding = false;
    }

    if($encoding)
	{
        $contents = ob_get_clean();
		header('Content-Encoding: '.$encoding);
        print("\x1f\x8b\x08\x00\x00\x00\x00\x00");
        $size = strlen($contents);
        $contents = gzcompress($contents, 9);
        $contents = (string) substr($contents, 0, $size);
        print($contents);
        exit();
    }

    ob_end_flush();
    exit();

}

/**
 * @deprecated but necessary. BC Fix.
 * @return string
 */
function getip()
{
	trigger_error('<b>getip() is deprecated.</b> Use e107::getIPHandler()->ipDecode(USERIP) instead.', E_USER_DEPRECATED); // NO LAN

	return e107::getIPHandler()->ipDecode(USERIP);
}

/**
 * @deprecated - use e107::loadLanFiles();
 * @param $unitName
 * @param string $type
 * @return bool|string
 * Routine looks in standard paths for language files associated with a plugin or theme - primarily for core routines, which won't know
 * for sure where the author has put them.
 * $unitName is the name (directory path) of the plugin or theme
 * $type determines what is to be loaded:
 * 'runtime'	- the standard runtime language file for a plugin
 * 'admin'		- the standard admin language file for a plugin
 * 'theme'		- the standard language file for a plugin (these are usually pretty small, so one is enough)
 * Otherwise, $type is treated as part of a filename within the plugin's language directory, prefixed with the current language
 * Returns false on failure (not found).
 * Returns the include_once error return if there is one
 * Otherwise returns an empty string.
 *
 * Note - if the code knows precisely where the language file is located, use include_lan()
 *
 * $pref['noLanguageSubs'] can be set true to prevent searching for the English files if the files for the current site language don't exist.
 */
function loadLanFiles($unitName, $type='runtime')
{
	trigger_error('<b>loadLanFiles() is deprecated.</b> Use e107::loadLanFiles() instead.', E_USER_DEPRECATED); // NO LAN

	$info = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,2);
	e107::getMessage()->addDebug("Using deprecated function loanLanFiles(). Replace with e107::loadLanFiles().".print_a($info,true));
	return e107::loadLanFiles($unitName, $type);
}


/**
 * @deprecated Use ini_set() directly.
 * @param $var
 * @param $value
 * @return false|string
 */
function e107_ini_set($var, $value)
{
	trigger_error('<b>e107_ini_set() is deprecated.</b> Use ini_set() instead.', E_USER_DEPRECATED); // NO LAN

	if (function_exists('ini_set'))
	{
		return ini_set($var, $value);
	}

	return false;
}

/**
 * @deprecated - use e107::isInstalled();
 * @param $plugname
 * @return bool
 */
function plugInstalled($plugname)
{
	trigger_error('<b>plugInstalled() is deprecated.</b> Use <e107::isInstalled() instead.', E_USER_DEPRECATED); // NO LAN

	return e107::isInstalled($plugname);
	/*global $pref;
	// Could add more checks here later if appropriate
	return isset($pref['plug_installed'][$plugname]);*/
}

/*
// -----------------------------------------------------------------------------
function table_exists($check)
{
	if (!$GLOBALS['mySQLtablelist'])
	{
		$tablist=mysql_list_tables($GLOBALS['mySQLdefaultdb']);
		while (list($temp) = mysql_fetch_array($tablist))
		{
			$GLOBALS['mySQLtablelist'][] = $temp;
		}
	}

	$mltable=MPREFIX.strtolower($check);

	foreach ($GLOBALS['mySQLtablelist'] as $lang)
	{
		if (strpos($lang, $mltable) !== false)
		{
			return true;
		}
	}
}
*/




// Better Array-sort by key function by acecream (22-Apr-2003 11:02) http://php.net/manual/en/function.asort.php
if (!function_exists('asortbyindex')) 
{
	/**
	 * @param $array
	 * @param $key
	 * @return array
	 */
	function asortbyindex($array, $key)
    {
       foreach ($array as $i => $k)
       {
            $sort_values[$i] = $k[$key];
       }
       asort ($sort_values);
       reset ($sort_values);

       $sorted_arr = array();

       foreach($sort_values as $arr_key =>$arr_val)
       {
              $sorted_arr[] = $array[$arr_key];
       }

       return $sorted_arr;
    }
}

if (!function_exists('r_emote')) 
{
	/**
	 * Still in use.
	 */
	function r_emote()
	{

		$pack = e107::getPref('emotepack');

		$list = e107::getEmote()->getList();

		$str = '';
		foreach($list as $key => $value)		// filename => text code
		{
			$key = str_replace("!", ".", $key);					// Usually '.' was replaced by '!' when saving
			$key = preg_replace("#_(\w{3})$#", ".\\1", $key);	// '_' followed by exactly 3 chars is file extension
			$key = e_IMAGE_ABS."emotes/" . $pack . "/" .$key;		// Add in the file path
	
			$value2 = (string) substr($value, 0, strpos($value, " "));
			$value = ($value2 ? $value2 : $value);
			$value = ($value === '&|') ? ':((' : $value;
			$value = " ".$value." ";

		//	$str .= "\n<a class='addEmote' data-emote=\"".$value."\" href=\"javascript:addtext('$value',true)\"><img src='$key' alt='' /></a> ";
			$str .= "\n<a class='addEmote' data-emote=\"".$value."\" href=\"#\"><img src='$key' alt='' /></a> ";
		}

		$JS = "

		$('.addEmote').click(function(){

			var val = $(this).attr('data-emote');

			storeCaret(this);
			addtext(val,true);
			return false;
		});
		";

		e107::js('footer-inline',$JS);


		return "<div class='spacer'>".$str."</div>";
	}
}




if (!function_exists('multiarray_sort')) 
{
	
	
	/**
	 * Sort a Multi-Dimensional array
	 * @param $array
	 * @param $key
	 * @param $order
	 * @param $natsort
	 * @param $case
	 * @return array sorted array.
	 */
    function multiarray_sort(&$array, $key, $order = 'asc', $natsort = true, $case = true)
    {
        if(!is_array($array)) return $array;

        $order = strtolower($order);
        foreach ($array as $i => $arr)
        {
           $sort_values[$i] = varset($arr[$key]);
        }

        if(!$natsort) 
        {
            ($order==='asc')? asort($sort_values) : arsort($sort_values);
        }
        elseif(isset($sort_values))
        {
             $case ? natsort($sort_values) : natcasesort($sort_values);
             if($order !== 'asc') $sort_values = array_reverse($sort_values, true);
        }
        

        if(!isset($sort_values))
        {
            return $array;
        }
            
        reset ($sort_values);
/*
        while (list ($arr_key, $arr_val) = each ($sort_values))
        {
 			$key = is_numeric($arr_key) ? "" : $arr_key; // retain assoc-array keys. 
 			$sorted_arr[$key] = $array[$arr_key];
        }*/
		$sorted_arr = array();

        foreach($sort_values as $arr_key=>$arr_val)
        {
            $key = is_numeric($arr_key) ? "" : $arr_key; // retain assoc-array keys.
 			$sorted_arr[$key] = $array[$arr_key];
        }
        return $sorted_arr;
    }
}

/**
 * Array Storage Class. 
 */
class e_array {

    /** @var int how many lists may lie within one another in a packed text */
    private static $deepest = 100;

    /**
    * Returns an array from stored array data in php serialized, e107 var_export (with or without the slashes serialize($ArrayData, true) adds) and json-encoded data.
    *
    * @param string $sourceArrayData
    * @return array|bool stored data
    */
    public function unserialize($sourceArrayData)
    {
        $ArrayData = $sourceArrayData;


        if (empty($ArrayData))
        {
            return false;
        }

        if(is_array($ArrayData))
        {
            return $ArrayData;
        }
        
        // Saftety mechanism for 0.7 -> 0.8 transition.
        $first2Chars = substr($ArrayData,0,2);
        if($first2Chars === 'a:' || $first2Chars === 's:') // php serialize.
        {
            $whole = $this->holdsWhatItClaims($ArrayData);

            if(!$whole)
            {
                $this->logUnreadable($sourceArrayData);

                return $whole === null ? array() : false;
            }

            if(PHP_MAJOR_VERSION > 5)
            {
                 $dat = unserialize($ArrayData, ['allowed_classes' => false]);
            }
            else
            {
                $dat = unserialize($ArrayData);
            }

            $room = max(strlen($ArrayData), 25000);

            if(is_array($dat) && !$this->fitsInto($room, $dat, self::$deepest))
            {
                $this->logUnreadable($sourceArrayData);

                return array();
            }

            $ArrayData = (string) $this->serialize($dat,FALSE);
        }
		elseif(strpos($ArrayData,'{') === 0 || strpos($ArrayData,'[') === 0) // json
	    {
	        $dat = json_decode($ArrayData, true);

	     //   e107::getDebug()->log("Json data found");

	        if(deftrue('e_DEBUG') && json_last_error() !=  JSON_ERROR_NONE && !e107::isCli())
	        {
	            e107::getDebug()->log("e107::unserialize() Parser Error (json)");

				$dbg = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9);

				$fileName = e_LOG.'unserializeError_'.time().'.log';

	            file_put_contents($fileName, "input:". $sourceArrayData."\nbacktrace:\n".print_r($dbg,true));

				return null;
	        }

	        return $dat;
	    }

		// below is var_export() format using eval();

        $ArrayData = trim($ArrayData);

        if(strpos($ArrayData, "\$data = ") === 0) // Fix for buggy old value.
		{
			$ArrayData = (string) substr($ArrayData,8);
		}

        if(stripos($ArrayData, 'array') !== 0)
        {
            return false;
        }

	    if(trim($ArrayData) === 'Array') // Something went wrong with storage.
        {
            $debug = debug_backtrace(false);
            e107::getMessage()->addDebug("Bad Array Storage found: ". print_a($debug,true));

            return array();
        }

        $data = $this->parseStoredExport($ArrayData);

        if(!is_array($data))
        {
            $unslashed = stripslashes($ArrayData);

            if(addslashes($unslashed) === $ArrayData)
            {
                $data = $this->parseStoredExport($unslashed);
            }
        }

        if(is_array($data))
        {
            return $data;
        }

        $this->logUnreadable($sourceArrayData);

        return array();
    }

    /** Keeps a text that can't be read as a list in the log folder, in debug mode only. */
    private function logUnreadable($text)
    {
        if(deftrue('e_DEBUG'))
        {
            file_put_contents(e_LOG.'unserializeError_'.time().'.log', $text);
        }
    }

    /**
     * Whether a text packed by serialize() is long enough for the entries its lists claim, at six bytes for each.
     *
     * @param string $packed
     * @return bool|null null when it holds an object or nests too many lists
     */
    private function holdsWhatItClaims($packed)
    {
        $room = strlen($packed);
        $levels = 0;
        $at = 0;

        while(preg_match('/s:\+?(\d{1,9}):"|a:\+?(\d+):\{|([OCE]):\+?\d+:"|[So]:|s:\+?\d{10}|(\})/', $packed, $found, PREG_OFFSET_CAPTURE, $at))
        {
            $at = $found[0][1] + strlen($found[0][0]);

            if(isset($found[4]))
            {
                $levels--;

                continue;
            }

            if(isset($found[3]) || (isset($found[2]) && ++$levels > self::$deepest))
            {
                return null;
            }

            if(isset($found[2]))
            {
                $room -= 6 * $found[2][0];
            }
            elseif(isset($found[1]))
            {
                $at += (int) $found[1][0];

                if(!isset($packed[$at]) || $packed[$at] !== '"')
                {
                    return true;
                }

                $at++;
            }

            if($room < 0 || !isset($found[1]))
            {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a list needs no more than a number of bytes, at six for each entry and an eighth of the length of its key and text, in which a NUL byte counts whole.
     *
     * A list packed by serialize() needs no more than the length of its packed text, unless it holds references.
     *
     * @param float $room what is left of that number afterwards
     * @param array $list
     * @param int $levels how many lists may lie within one another, this one included
     * @return bool
     */
    private function fitsInto(&$room, array $list, $levels)
    {
        $room -= 6 * count($list);

        if($room < 0 || $levels === 0)
        {
            return false;
        }

        foreach($list as $key => $entry)
        {
            $text = is_string($entry) ? $key . $entry : (string) $key;
            $room -= (strlen($text) + 7 * substr_count($text, "\0")) / 8;

            if($room < 0 || (is_array($entry) && !$this->fitsInto($room, $entry, $levels - 1)))
            {
                return false;
            }
        }

        return true;
    }

    /** Parses stored var_export() text, repairing the "=&gt;" that PDO encoding of strings left in older rows. */
    private function parseStoredExport($text)
    {
        return $this->parseVarExport(str_replace('=&gt;', '=>', $text));
    }


    /**
     * Safely reconstruct a PHP array from e_array::serialize() (var_export) output
     * without eval().
     *
     * var_export() emits a restricted literal grammar: array(...) whose keys are int
     * or single-quoted string literals and whose values are strings, ints, floats,
     * booleans, NULL, or nested arrays. This tokenises the input and rebuilds that
     * structure, failing closed (returning null) on any token outside the grammar, so
     * a poisoned value such as array(0 => passthru($_GET['cmd'])) is never executed.
     * Replaces the former eval()-based reconstruction (CVE-2026-57859).
     *
     * @param string $input array literal as produced by e_array::serialize()
     * @return array|null the reconstructed array, or null when $input is not a pure
     *                    array literal
     */
    protected function parseVarExport($input)
    {
        if(!function_exists('token_get_all'))
        {
            return null;
        }

        $raw = @token_get_all('<?php ' . $input);
        $tokens = array();

        foreach($raw as $token)
        {
            if(is_array($token))
            {
                if($token[0] === T_OPEN_TAG || $token[0] === T_WHITESPACE || $token[0] === T_COMMENT
                    || (defined('T_DOC_COMMENT') && $token[0] === T_DOC_COMMENT))
                {
                    continue;
                }

                $tokens[] = array($token[0], $token[1]);
            }
            else
            {
                $tokens[] = array(null, $token);
            }
        }

        $pos = 0;

        try
        {
            $value = $this->parseVarExportValue($tokens, $pos);

            if($pos < count($tokens) && $tokens[$pos][1] === ';')
            {
                $pos++;
            }

            if($pos !== count($tokens))
            {
                throw new \RuntimeException('trailing tokens');
            }
        }
        catch(\Exception $e)
        {
            return null;
        }

        return is_array($value) ? $value : null;
    }

    /**
     * Parse one var_export value (a scalar or a nested array) from the token stream.
     *
     * @param array $tokens normalised list of array($id, $text) tokens
     * @param int   $pos    current offset, advanced in place
     * @return mixed
     * @throws \RuntimeException on any token outside the var_export grammar
     */
    protected function parseVarExportValue($tokens, &$pos)
    {
        $count = count($tokens);

        if($pos >= $count)
        {
            throw new \RuntimeException('unexpected end of input');
        }

        if($tokens[$pos][0] !== T_ARRAY)
        {
            return $this->parseVarExportScalar($tokens, $pos);
        }

        $pos++;

        if($pos >= $count || $tokens[$pos][1] !== '(')
        {
            throw new \RuntimeException("expected '('");
        }

        $pos++;
        $result = array();

        while(true)
        {
            if($pos >= $count)
            {
                throw new \RuntimeException('unterminated array');
            }

            if($tokens[$pos][1] === ')')
            {
                $pos++;
                break;
            }

            $key = $this->parseVarExportScalar($tokens, $pos);

            if($pos < $count && $tokens[$pos][0] === T_DOUBLE_ARROW)
            {
                $pos++;

                // var_export() renders PHP_INT_MIN in key position as an int-overflow
                // literal, which tokenises as a float. Coerce an integral float key back
                // to int exactly as PHP does when building the array.
                if(is_float($key) && is_finite($key) && (float) (int) $key === $key)
                {
                    $key = (int) $key;
                }

                if(!is_int($key) && !is_string($key))
                {
                    throw new \RuntimeException('invalid array key');
                }

                $result[$key] = $this->parseVarExportValue($tokens, $pos);
            }
            elseif(array_key_exists(PHP_INT_MAX, $result))
            {
                throw new \RuntimeException('no index left to append at');
            }
            else
            {
                $result[] = $key;
            }

            if($pos >= $count)
            {
                throw new \RuntimeException('unterminated array');
            }

            if($tokens[$pos][1] === ',')
            {
                $pos++;
                continue;
            }

            if($tokens[$pos][1] === ')')
            {
                $pos++;
                break;
            }

            throw new \RuntimeException("expected ',' or ')'");
        }

        return $result;
    }

    /**
     * Parse one scalar value, folding the two multi-token forms that var_export()
     * emits: string concatenation (used only to embed NUL bytes, e.g. 'a' . "\0" . 'b')
     * and the PHP_INT_MIN arithmetic expression (-9223372036854775807-1). Advances $pos.
     *
     * @param array $tokens
     * @param int   $pos
     * @return string|int|float|bool|null
     * @throws \RuntimeException on anything outside the var_export grammar
     */
    protected function parseVarExportScalar($tokens, &$pos)
    {
        $value = $this->parseVarExportPrimary($tokens, $pos);
        $count = count($tokens);

        // var_export() renders NUL bytes as a concatenation of string literals joined
        // by '.', e.g.  'a' . "\0" . 'b'. Fold the pieces back into one string.
        if(is_string($value))
        {
            while($pos < $count && $tokens[$pos][1] === '.')
            {
                $pos++;
                $next = $this->parseVarExportPrimary($tokens, $pos);

                if(!is_string($next))
                {
                    throw new \RuntimeException('non-string concatenation operand');
                }

                $value .= $next;
            }

            return $value;
        }

        // var_export() renders PHP_INT_MIN as the expression -9223372036854775807-1.
        if(is_int($value) && $pos < $count && ($tokens[$pos][1] === '-' || $tokens[$pos][1] === '+'))
        {
            $operator = $tokens[$pos][1];
            $pos++;
            $operand = $this->parseVarExportPrimary($tokens, $pos);

            if(!is_int($operand))
            {
                throw new \RuntimeException('non-integer arithmetic operand');
            }

            $value = ($operator === '-') ? $value - $operand : $value + $operand;
        }

        return $value;
    }

    /**
     * Parse one primary literal: a single-quoted string, the double-quoted "\0" chunk
     * var_export() uses for a NUL byte, an optionally negative int or float, the bare
     * float constants INF/-INF/NAN, or the bare words true/false/null. Advances $pos.
     *
     * @param array $tokens
     * @param int   $pos
     * @return string|int|float|bool|null
     * @throws \RuntimeException on anything else
     */
    protected function parseVarExportPrimary($tokens, &$pos)
    {
        $count = count($tokens);

        if($pos >= $count)
        {
            throw new \RuntimeException('unexpected end of input');
        }

        $negative = false;

        if($tokens[$pos][1] === '-')
        {
            $negative = true;
            $pos++;

            if($pos >= $count)
            {
                throw new \RuntimeException('dangling minus');
            }
        }

        $id   = $tokens[$pos][0];
        $text = $tokens[$pos][1];

        if($id === T_LNUMBER)
        {
            $pos++;
            $number = (int) $text;
            return $negative ? -$number : $number;
        }

        if($id === T_DNUMBER)
        {
            $pos++;
            $number = (float) $text;
            return $negative ? -$number : $number;
        }

        // Bare float constants that var_export() emits for non-finite floats.
        if($id === T_STRING)
        {
            $word = strtolower($text);

            if($word === 'inf')
            {
                $pos++;
                return $negative ? -INF : INF;
            }

            if($word === 'nan')
            {
                $pos++;
                return NAN;
            }
        }

        if($negative)
        {
            throw new \RuntimeException('minus not followed by a number');
        }

        if($id === T_CONSTANT_ENCAPSED_STRING)
        {
            // Normal single-quoted string literal (including the empty '' pieces that
            // border a NUL-byte concatenation).
            if($text !== '' && $text[0] === "'")
            {
                $pos++;
                return strtr((string) substr($text, 1, -1), array("\\'" => "'", "\\\\" => "\\"));
            }

            // var_export() emits a NUL byte only as the double-quoted chunk "\0".
            if($text === "\"\\0\"")
            {
                $pos++;
                return "\0";
            }

            throw new \RuntimeException('non single-quoted string');
        }

        if($id === T_STRING)
        {
            $word = strtolower($text);

            if($word === 'true')
            {
                $pos++;
                return true;
            }

            if($word === 'false')
            {
                $pos++;
                return false;
            }

            if($word === 'null')
            {
                $pos++;
                return null;
            }
        }

        throw new \RuntimeException('unexpected token in var_export literal');
    }
    
    
    /**
    * Return a string containg exported array data.
    *
    * @param array $ArrayData array to be stored
    * @param bool|string $mode true = var_export with addedslashes, false = var_export (default), 'json' = json encoded
    * @return null|string
    */
    public function serialize($ArrayData, $mode = false)
    {       
        if (!is_array($ArrayData) || empty($ArrayData))
        {
            return null;
        }

        if($mode === 'json')
        {
            //todo discuss - move to e_parse::toJSON() ?
            $encoded =  json_encode($ArrayData, JSON_PRETTY_PRINT);
            if(json_last_error() === JSON_ERROR_UTF8)
            {
                $ArrayData = e107::getParser()->toUTF8($ArrayData);
                $encoded = json_encode($ArrayData, JSON_PRETTY_PRINT);
                //todo log
            }

            return $encoded;
        }

        $Array = var_export($ArrayData, true);

        if ($mode === true)
        {
            $Array = addslashes($Array);
        }

        return $Array;        
    }




    /**
     * @deprecated - Backwards Compatible. Use e107::serialize() instead;
    * @param array $ArrayData array to be stored
    * @param bool $AddSlashes default true, add slashes for db storage, else false
    * @return string a string containg exported array data.
     */
    function WriteArray($ArrayData, $AddSlashes = true)
    {
        trigger_error('<b>'.__METHOD__.' is deprecated.</b> Use e107::serialize() instead.', E_USER_DEPRECATED); // no LAN
        return  $this->serialize($ArrayData, $AddSlashes);   

    }

	/**
	 * @param $ArrayData
	 * @param $AddSlashes
	 * @return string|null
	 */
	function write($ArrayData, $AddSlashes = true)
	{
        return  $this->serialize($ArrayData, $AddSlashes);
    }

    /**
    * @deprecated: Use e107::unserialize(); instead.
    * Returns an array from stored array data.
    * @deprecated
    * @param string $ArrayData
    * @return array stored data
    */
    function ReadArray($ArrayData) 
    {
        trigger_error('<b>'.__METHOD__.' is deprecated.</b> Use e107::unserialize() instead.', E_USER_DEPRECATED); // NO LAN
        return $this->unserialize($ArrayData);
    }

	/**
	 * @param $ArrayData
	 * @return array|bool|string|null
	 */
	function read($ArrayData)
    {
        return $this->unserialize($ArrayData);
    }
	
	/**
	 * Load and unserialize stored data from a local file inside SYSTEM folder
	 * @example e107::getArrayStorage()->load('import/somefile'); // -> e_SYSTEM/import/somefile.php
	 * @example e107::getArrayStorage()->load('somefile', 'weird'); // -> e_SYSTEM/somefile.weird
	 * 
	 * @param string $systemLocationFile relative to e_SYSTEM file path (without the extension)
	 * @param string $extension [optional] file extension, default is 'php'
	 * @return array|false false when file not found (or on error)
	 */
	public function load($systemLocationFile, $extension = 'php')
	{
		if($extension) $extension = '.'.$extension;
		$_f = e_SYSTEM.preg_replace('#[^\w/]#', '', trim($systemLocationFile, '/')).$extension;
		if(!file_exists($_f))
		{
			return false;
		}
		$content = file_get_contents($_f);

		return $this->read($content);
	}

    /**
     * Serialize and store data to a local file inside SYSTEM folder
     * @example e107::getArrayStorage()->store($arrayData, 'import/somefile'); // -> e_SYSTEM/import/somefile.php
     * @example e107::getArrayStorage()->store($arrayData, 'somefile', 'weird'); // -> e_SYSTEM/somefile.weird
     *
     * @param array $array
     * @param string $systemLocationFile relative to e_SYSTEM file path (without the extension)
     * @param string $extension [optional] file extension, default is 'php'
     * @return bool when file not found (or on error)
     */
	public function store($array, $systemLocationFile, $extension = 'php')
	{
		if($extension) $extension = '.'.$extension;
		$_f = e_SYSTEM.preg_replace('#[^\w/]#', '', trim($systemLocationFile, '/')).$extension;

		$content = $this->write($array, false);
		
		if(false !== $content)
		{
			return file_put_contents($_f, $content) ? true : false;
		}

		return false;
	}
}

