<?php
/*
* e107 website system
*
* Copyright 2008-2013 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
* IP Address related routines, including banning-related code
*
* $URL$
* $Revision$
* $Id$
*
*/


/**
* @package e107
* @subpackage e107_handlers
* @version $Id$;
*
* Routines to manage IP addresses and banning.
*/



/**
 *	Class to handle ban-related checks, and provide some utility functions related to IP addresses
 *	There are two parts to the class:
 *
 *	Part 1
 *	------
 *	This part intentionally does NO database access, and requires an absolute minimum of file paths to be set up
 *	(this is to minimise processing load in the event of an access from a banned IP address)
 *	It works only with the user's IP address, and potentially browser 'signature'
 *	The objective of this part is to do only those things which can be done without the database open, and without complicating things later on
 *	(If DB access is required to handle a ban, it should only need to be done occasionally)
 *
 *	Part 2
 *	------
 *	This part handles those functions which require DB access.
 *	The intention is that Part 1 will catch most existing bans, to reduce the incidence of abortive DB opens
 *	If part 1 signals that a ban has expired, part 2 removes it from the database
 *
 *	Elsewhere
 *	---------
 *	if ban retriggering is enabled, cron task needs to scan the ban log periodically to update the expiry times. (Can't do on every access, since it would
 *		eliminate the benefits of this handler - a DB access would be needed on every access from a banned IP address).
 *	@todo	Implement the ban retriggering cron job (elsewhere)
 *				- do we have a separate text file for the accesses in need of retriggering? Could then delete it once actioned; keeps it small
 *	@todo	Implement flood bans - needs db access - maybe leave to the second part of this file or the online handler
 *
 *	Single IP addresses are stored in 'normal' form - a fixed length IPV6 format with separator colons. Ranges are
 *	stored as written; {@see \e107\Banlist\Entry} tells the forms apart and {@see \e107\Ip\RangeSet} is the compiled
 *	table the address check searches.
 *
 *	To use:
 *		include this file, early on (before DB accesses started), and instantiate class ipHandler.
 *
 */

use e107\Banlist\Entry;
use e107\Ip\Address;
use e107\Ip\Range;
use e107\Ip\RangeFile;
use e107\Ip\RangeLookup;
use e107\Ip\RangeSet;
use e107\System\ExecutionLimit;

class eIPHandler
{
	/**
	 * IPV6 string for localhost - as stored in DB
	 */
//	const LOCALHOST_IP = '0000:0000:0000:0000:0000:ffff:7f00:0001';


	const BAN_REASON_COUNT =	7;				// Update as more ban reasons added (max 10 supported)

	const BAN_TYPE_LEGACY = 	0;				// Shouldn't get these unless update process not run
	const BAN_TYPE_MANUAL = 	-1;				/// Manually entered bans
	const BAN_TYPE_FLOOD  = 	-2;				/// Flood ban
	const BAN_TYPE_HITS = 		-3;
	const BAN_TYPE_LOGINS = 	-4;
	const BAN_TYPE_IMPORTED = 	-5;				/// Imported bans
	const BAN_TYPE_USER = 		-6;				/// User is banned
												// Spare value
	const BAN_TYPE_UNKNOWN = 	-8;
	const BAN_TYPE_TEMPORARY =	-9;				/// Left behind by a v2.3.0 or earlier CSV import that died mid-run; shown on the banlist screen, enforced by nothing

	const BAN_TYPE_WHITELIST = 	100;			/// Entry for whitelist - actually not a ban at all! Keep at this value for BC


	const BAN_FILE_DIRECTORY 	= 'cache/';				/// Directory containing the text files (within e_SYSTEM)
	const BAN_LOG_DIRECTORY 	= 'logs/';				/// Directory containing the log file (within e_SYSTEM)

	const BAN_FILE_LOG_NAME 	= 'banlog.log';			/// Logs bans etc
	// Note for the following file names - the code appends the extension
	const BAN_FILE_IP_NAME 		= 'banlist';			/// Saves list of banned and whitelisted IP addresses
	const BAN_FILE_ACTION_NAME	= 'banactions';			/// Details of actions for different ban types
	const BAN_FILE_HTACCESS 	= 'banhtaccess';		/// File in format for direct paste into .htaccess
	const BAN_FILE_CSV_NAME 	= 'banlistcsv';			/// Output file in CSV format
	const BAN_FILE_RETRIGGER_NAME = 'banretrigger';		/// Any bans needing retriggering
	const BAN_FILE_RANGES_NAME	= 'banranges';			/// Compiled table of whitelisted and banned address ranges
	const BAN_FILE_EXTENSION 	= '.php';				/// File extension to use

	/**
	 *	IP address of current user, in 'normal' form
	 */
	private $ourIP = '';

	private $serverIP = '';

	private $debug = false;
	/**
	 *	Host name of current user
	 *	Initialised when requested
	 */
	private $_host_name_cache = array();


	/**
	 *	Token for current user, calculated from browser settings.
	 *	Supplements IP address (Can be spoofed, but helps differentiate among honest users at the same IP address)
	 */
	private $accessID = '';

	/**
	 *	Path to directory containing current config file(s)
	 */
	private	$ourConfigDir = '';

	/**
	 *	Current user's IP address status. Usually zero (neutral); may be one of the BAN_TYPE_xxx constants
	 */
	private $ipAddressStatus = 0;


	/**
	 *	The expired ban-list row the current IP matched, as {@see RangeSet::entry()} gives it, or FALSE
	 */
	private $clearBan = FALSE;


	/**
	 *	Stored address of the ban-list row which matched
	 */
	private $matchAddress = '';

	/**
	 *	banlist_id of the ban-list row which matched
	 */
	private $matchId = 0;

	/**
	 *	Number of ban-list rows in force: address ranges plus email and host patterns
	 */
	private $actionCount = 0;

	/**
	 *	@var RangeLookup the compiled address ranges
	 */
	private $rangeSet;

	/**
	 *	Whether a compiled range table was read at construction
	 */
	private $rangeSetLoaded = false;

	/**
	 *	Constructor
	 *
	 *	Only one instance of this class is ever loaded, very early on in the initialisation sequence
	 *
	 *	@param	string	$configDir	Path to the directory containing the files used by this class
	 *								If not set, defaults to BAN_FILE_DIRECTORY constant
	 *
	 *	On load it gets the user's IP address, and checks it against whitelist and blacklist files
	 *	If the address is blacklisted, displays an appropriate message (as configured) and aborts
	 *	Otherwise sets up
	 */
	public function __construct($configDir = '')
	{
		$configDir = trim((string) $configDir);

		if ($configDir)
		{
			$real = realpath($configDir);
			$this->ourConfigDir = rtrim($real === false ? $configDir : $real, '/\\').'/';
		}
		else
		{
			$this->ourConfigDir = e_SYSTEM.eIPHandler::BAN_FILE_DIRECTORY;
		}

		$this->ourIP = $this->ipEncode($this->getCurrentIP());

		$this->serverIP = $this->ipEncode(isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : 'x.x.x.x');

		$this->makeUserToken();
		$this->loadRangeSet();

		$ipStatus = $this->checkIP($this->ourIP);

		if ($ipStatus < 0) // Blacklisted
		{
			$this->logBanItem($ipStatus, 'result --> '.$ipStatus); // only log blacklist
			$this->banAction($ipStatus);		// This will abort if appropriate
		}

	}

	/**
	 * @param $ip
	 * @return void
	 */
	public function setIP($ip)
	{
		$this->ourIP = $this->ipEncode($ip);
	}


	/**
	 * @param $value
	 * @return void
	 */
	public function debug($value)
	{
		$this->debug = $value === true;
	}


	/**
	 *	Add an entry to the banlist log file (which is a simple text file)
	 *	A date/time string is prepended to the line
	 *
	 *	@param int    $reason - numeric reason code, usually in range -10..+10
	 *	@param string $message - additional text as required (length not checked, but should be less than 100 characters or so
	 *
	 *	@return void
	 */
	private function logBanItem($reason, $message)
	{
		if ($tmp = fopen(e_SYSTEM.eIPHandler::BAN_LOG_DIRECTORY.eIPHandler::BAN_FILE_LOG_NAME, 'a'))
		{
			$logLine = time().' '.$this->ourIP.' '.$reason.' '.$message."\n";
			fwrite($tmp,$logLine);
			fclose($tmp);
		}
	}


	/**
	 *	Generate relatively unique user token from browser info
	 *		(but don't believe that the browser info is accurate - can readily be spoofed)
	 *
	 *	This supplements use of the IP address in some places; both to improve user identification, and to help deal with dynamic IP allocations
	 *
	 *	May be replaced by a 'global' e107 token at some point
	 */
	private function makeUserToken()
	{
		$tmpStr = '';
		foreach (array('HTTP_USER_AGENT', 'HTTP_ACCEPT', 'HTTP_ACCEPT_CHARSET', 'HTTP_ACCEPT_LANGUAGE', 'HTTP_ACCEPT_ENCODING') as $v)
		{
			if (isset($_SERVER[$v]))
			{
				$tmpStr .= $_SERVER[$v];
			}
			else
			{
				$tmpStr .= 'dummy'.$v;
			}
		}
		$this->accessID = md5($tmpStr);
	}



	/**
	 *	Return browser-characteristics token
	 */
	public function getUserToken()
	{
		return $this->accessID;				// Should always be defined at this point
	}


	/**
	 * Check whether an IP address is routable
	 *
	 * @param string $ip IPV4 or IPV6 numeric address.
	 * @return bool TRUE if routable, FALSE if not
	 */
	public function isAddressRoutable($ip)
	{

		$isRoutable = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

		if(!$isRoutable)
		{
			return false;
		}

		// Explicitly block IPv4 multicast: 224.0.0.0 - 239.255.255.255
		if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
		{
			$long = ip2long($ip);
			if($long !== false && $long >= ip2long('224.0.0.0') && $long <= ip2long('239.255.255.255'))
			{
				return false;
			}
		}

		// Explicitly block IPv6 multicast: ff00::/8
		if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))
		{
			if(stripos($ip, 'ff') === 0 || stripos($ip, 'ff00:') === 0)
			{
				return false;
			}
		}

		return true;
	}


  /**
     * Get current user's IP address in 'normal' form.
     * Likely to be very similar to existing e107::getIP() function
     * May log X-FORWARDED-FOR cases - or could generate a special IPV6 address, maybe?
     *
     * @param array|null $server Array simulating $_SERVER (e.g., ['REMOTE_ADDR' => '1.2.3.4']). Defaults to global $_SERVER.
     * @return string Normalized IP address.
     */
    protected function getCurrentIP($server = null)
    {
        if(!$this->ourIP)
        {
            $server = isset($server) ? $server : $_SERVER;
            $ip = isset($server['REMOTE_ADDR']) ? $server['REMOTE_ADDR'] : 'x.x.x.x';

            if ($ip4 = getenv('HTTP_X_FORWARDED_FOR'))
            {
                if (!$this->isAddressRoutable($ip))
                {
                    $ip3    = explode(',', $ip4);				// May only be one address; could be several, comma separated, if multiple proxies used
                    $ip     = trim($ip3[count($ip3) - 1]);		// If IP address is unroutable, replace with any forwarded_for address
                    $this->logBanItem(0, 'X_Forward  '.$ip4.' --> '.$ip);		// Just log for interest ATM
                }
            }

            $this->ourIP = $this->ipEncode($ip); 				// Normalise for storage
        }

        return $this->ourIP;
    }



	/**
	 *	Return the user's IP address, in normal or display-friendly form as requested
	 *
	 *	@param boolean $forDisplay - TRUE for minimum-length display-friendly format. FALSE for 'normal' form (to be used when storing into DB etc)
	 *
	 *	@return string IP address
	 *
	 *	Note: if we define USER_IP (and maybe USER_DISPLAY_IP) constant, this function is strictly unnecessary. But we still need a format conversion routine
	 */
	public function getIP($forDisplay = FALSE)
	{
		if (!$forDisplay) return $this->ourIP;
		return $this->ipDecode($this->ourIP);
	}



	/**
	 *	Takes appropriate action for a blacklisted IP address
	 *
	 *	@param int $code - int value < 0 specifying the ban reason.
	 *
	 *	@return void (may not even return)
	 *
	 *	Looks up the reason code, and extracts the corresponding text.
	 *	If this text begins with 'http://' or 'https://', assumed to be a link to a web page, and redirects.
	 *	Otherwise displays an error message to the user (if configured) then aborts.
	 */
	private function banAction($code)
	{
		$search = '['.$code.']';
		$fileName = $this->ourConfigDir.eIPHandler::BAN_FILE_ACTION_NAME.eIPHandler::BAN_FILE_EXTENSION;

		if(!is_readable($fileName)) // Note readable, but the IP is still banned, so half further script execution.
		{
			$this->refuseRequest(403, ($this->debug === true || defset('e_DEBUG') === true) ? 'Your IP is banned!' : '');
		}

		$vals  = file($fileName);
		if ($vals === FALSE || count($vals) == 0) return;
		if (strpos($vals[0], '<?php') !== 0)
		{
			$this->refuseRequest(403, 'Invalid message file');
		}
		unset($vals[0]);
		foreach ($vals as $line)
		{
			if (strpos($line, ';') === 0) continue;
			if (strpos($line, $search) === 0)
			{	// Found the action line
				if (e107::getPref('ban_retrigger'))
				{
					if ($tmp = fopen($this->ourConfigDir.eIPHandler::BAN_FILE_RETRIGGER_NAME.eIPHandler::BAN_FILE_EXTENSION, 'a'))
					{
						$logLine = time().' '.$this->matchId.' '.$code.' Retrigger: '.$this->ourIP."\n";
						fwrite($tmp,$logLine);
						fclose($tmp);
					}
				}
				$line = trim((string) substr($line, strlen($search)));
				if ((strpos($line, 'http://') === 0) || (strpos($line, 'https://') === 0))
				{	// Display a specific web page
					if (strpos($line, '?') === FALSE)
					{
						$line .= '?'.$search;			// Add on the ban reason - may be useful in the page
					}
					e107::redirect($line, 301, true);
					exit();
				}
				// Otherwise just display any message and die
				if($this->debug)
				{
					print_a("User Banned");
				}

				$this->refuseRequest(403, $line);
			}
		}

		$this->logBanItem($code, 'Unmatched action: '.$search.' - no block implemented');
	}

	/**
	 * End the request with HTTP status $status and $body: 403 for a banned address, 429 for a flooding one.
	 *
	 * @internal the ban and flood exits of core, not part of the IP handler's API
	 * @param int    $status
	 * @param string $body
	 * @return void
	 */
	public function refuseRequest($status, $body)
	{
		http_response_code($status);
		echo $body;
		die();
	}



	/**
	 *	Open the compiled range table {@see banlistManager::writeBanListFiles()} wrote.
	 *
	 *	A missing, unreadable or foreign file leaves the table empty and is logged; it never stops the request.
	 *	{@see eIPHandler::ban()} regenerates the file once the database is open.
	 *
	 *	@return void
	 */
	private function loadRangeSet()
	{
		$fileName = $this->ourConfigDir.eIPHandler::BAN_FILE_RANGES_NAME.eIPHandler::BAN_FILE_EXTENSION;
		$set = RangeFile::open($fileName);

		if ($set === null && file_exists($fileName))
		{
			$this->logBanItem(0, 'Unreadable range table: '.$fileName);
		}

		$this->rangeSetLoaded = $set !== null;
		$this->rangeSet = $set === null ? new RangeSet() : $set;
		$this->actionCount = $this->rangeSet->entryCount() + $this->rangeSet->others();
	}



	/**
	 *	The ban-list rows covering an address: the first still in force, and the first found expired.
	 *
	 *	Whitelist rows come first, then the narrowest range, so the live row is the one that decides.
	 *
	 *	@param string $hex address as {@see Address::toHex()} gives it
	 *	@return array 'live' and 'expired', each a row as {@see RangeSet::entry()} gives it or null
	 */
	private function matchEntries($hex)
	{
		$found = array('live' => null, 'expired' => null);
		$segment = $this->rangeSet->find($hex);

		if ($segment < 0)
		{
			return $found;
		}

		$now = time();

		foreach ($this->rangeSet->hits($segment) as $index)
		{
			$entry = $this->rangeSet->entry($index);

			if ($entry === null)
			{
				continue;
			}

			$expired = $entry['expires'] > 0 && $entry['expires'] <= $now;
			$slot = $expired ? 'expired' : 'live';

			if ($found[$slot] === null)
			{
				$found[$slot] = $entry;
			}
		}

		return $found;
	}



	/**
	 *	Checks whether IP address is in the whitelist or blacklist.
	 *
	 *	@param string $addr - IP address in 'normal' form
	 *
	 *	@return int - >0 = whitelisted, 0 = not listed (= 'OK'), <0 is 'reason code' for ban
	 */
	private function checkIP($addr)
	{
		$hex = Address::toHex($addr);

		if ($hex === null)
		{
			return 0;
		}

		$found = $this->matchEntries($hex);

		if ($found['expired'] !== null)
		{
			$this->clearBan = $found['expired'];
		}

		if ($found['live'] === null)
		{
			return 0;
		}

		$this->matchAddress = $found['live']['ip'];
		$this->matchId = $found['live']['id'];

		if ($this->debug)
		{
			print_a('Ban list match for '.$addr.': '.$this->matchAddress.' (type '.$found['live']['type'].')');
		}

		return (int) $found['live']['type'];
	}



	/**
	 *	Whether a whitelist row still in force covers an address.
	 *
	 *	@param string $address in any form {@see Range::fromString()} reads
	 *	@return bool
	 */
	private function isWhitelisted($address)
	{
		$range = Range::fromString($address);

		if ($range === null)
		{
			return false;
		}

		$found = $this->matchEntries($range->start());

		return $found['live'] !== null && $found['live']['type'] >= eIPHandler::BAN_TYPE_WHITELIST;
	}


	/**
	 *    Encode an IPv4 address into IPv6
	 *    Similar functionality to ipEncode
	 *
	 * @param $ip
	 * @param bool $wildCards
	 * @param string $div
	 * @return string - the 'ip4' bit of an IPv6 address (i.e. last 32 bits)
	 */
	private function ip4Encode($ip, $wildCards = FALSE, $div = ':')
	{
		$ipa = explode('.', $ip);
		$temp = '';
		for ($s = 0; $s < 4; $s++)
		{
			if (!isset($ipa[$s])) $ipa[$s] = '*';
			if ((($ipa[$s] == '*') || (strpos($ipa[$s], 'x') !== FALSE)) && $wildCards)
			{
				$temp .= 'xx';
			}
			else
			{	// Put a zero in if wildcards not allowed
				$temp .= sprintf('%02x', $ipa[$s]);
			}
			if ($s == 1) $temp .= $div;
		}
		return $temp;
	}


	/**
	 * Encode an IP address to internal representation. Returns string if successful; FALSE on error
	 * Default separates fields with ':'; set $div='' to produce a 32-char packed hex string
	 *
	 *	@param string $ip - 'raw' IP address. May be IPv4, IPv6
	 *	@param boolean $wildCards - if TRUE, wildcard characters allowed at the end of an address:
	 *				'*' replaces 2 hex characters (primarily for 8-bit subnets of IPv4 addresses)
	 *				'x' replaces a single hex character
	 *	@param string $div separator between 4-character blocks of the IPv6 address
	 *
	 * @return bool|string encoded IP. Always exactly 32 characters plus separators if conversion successful
	 *				FALSE if conversion unsuccessful
	 */
	public function ipEncode($ip, $wildCards = FALSE, $div = ':')
	{
		if(empty($ip))
		{
			return false;
		}

		$ret = '';
		$divider = '';
		if(strpos($ip, ':')!==FALSE)
		{ // Its IPV6 (could have an IP4 'tail')
			if(strpos($ip, '.')!==FALSE)
			{ // IPV4 'tail' to deal with
				$temp = strrpos($ip, ':')+1;
				$ip = substr($ip, 0, $temp).$this->ip4Encode(substr($ip, $temp), $wildCards, $div);
			}
			// Now 'normalise' the address
			$temp = explode(':', $ip);
			$s = 8-count($temp); // One element will of course be the blank
			foreach($temp as $f)
			{
				if($f=='')
				{
					$ret .= $divider.'0000'; // Always put in one set of zeros for the blank
					$divider = $div;
					if($s>0)
					{
						$ret .= str_repeat($div.'0000', $s);
						$s = 0;
					}
				}
				else
				{
					$ret .= $divider.sprintf('%04x', hexdec($f));
					$divider = $div;
				}
			}
			return $ret;
		}
		if(strpos($ip, '.')!==FALSE)
		{ // Its IPV4
			return str_repeat('0000'.$div, 5).'ffff'.$div.$this->ip4Encode($ip, $wildCards, $div);
		}
		return FALSE; // Unknown
	}


	/**
	 *    Given a potentially truncated IPV6 address as used in the ban list files, adds 'x' characters etc to create
	 *    a normalised IPV6 address as stored in the DB. Returned length is exactly 39 characters
	 *
	 * @deprecated v2.4.0 Avoid in new code and migrate existing call sites when refactoring: the ban files no longer
	 *             hold truncated addresses, and {@see \e107\Ip\Range::fromString()} reads the wildcard form directly.
	 *             This method remains supported and tested, with no removal planned.
	 * @param string $address
	 * @return string
	 */
	public function ip6AddWildcards($address)
	{
		while (($togo = (39 - strlen($address))) > 0)
		{
			if (($togo % 5) == 0)
			{
				$address .= ':';
			}
			else
			{
				$address .= 'x';
			}
		}
		return $address;
	}


	/**
	 * Takes an encoded IP address - returns a displayable one
	 * Set $IP4Legacy TRUE to display 'old' (IPv4) addresses in the familiar dotted format,
	 * FALSE to display in standard IPV6 format
	 * Should handle most things that can be thrown at it.
	 *	If wildcard characters ('x' found, incorporated 'as is'
	 *
	 * @param string $ip encoded IP
	 * @param boolean $IP4Legacy
	 * @return string|false decoded IP
	 */
	public function ipDecode($ip, $IP4Legacy = TRUE)
	{
		if (strpos($ip, '.') !== false)
		{
			if ($IP4Legacy) return $ip;			// Assume its unencoded IPV4
			$ipa = explode('.', $ip);
			$ip = '0:0:0:0:0:ffff:'.sprintf('%02x%02x:%02x%02x', $ipa[0], $ipa[1], $ipa[2], $ipa[3]);
			$ip = str_repeat('0000'.':', 5).'ffff:'.$this->ip4Encode($ip, TRUE, ':');
		}
		if (strpos($ip, '::') !== false) return $ip;			// Assume its a compressed IPV6 address already
		if ((strlen($ip) == 8) && strpos($ip, ':') === false)
		{	// Assume a 'legacy' IPV4 encoding
			$ip = '0:0:0:0:0:ffff:'.implode(':',str_split($ip,4));		// Turn it into standard IPV6
		}
		elseif ((strlen($ip) == 32) && strpos($ip, ':') === false)
		{  // Assume a compressed hex IPV6
			$ip = implode(':',str_split($ip,4));
		}
		if (strpos($ip, ':') === false) return FALSE;			// Return on problem - no ':'!
		$temp = explode(':',$ip);
		$z = 0;		// State of the 'zero manager' - 0 = not started, 1 = running, 2 = done
		$ret = '';
		$zc = 0;			// Count zero fields (not always required)
		foreach ($temp as $t)
		{
			$v = hexdec($t);
			if (($v != 0) || ($z == 2) || (strpos($t, 'x') !== FALSE))
			{
				if ($z == 1)
				{ // Just finished a run of zeros
					$z++;
					$ret .= ':';
				}
				if ($ret) $ret .= ':';
				if (strpos($t, 'x') !== FALSE)
				{
					$ret .= $t;
				}
				else
				{
					$ret .= sprintf('%x',$v);				// Drop leading zeros
				}
			}
			else
			{  // Zero field
				$z = 1;
				$zc++;
			}
		}
		if ($z == 1)
		{  // Need to add trailing zeros, or double colon
			if ($zc > 1) $ret .= '::'; else $ret .= ':0';
		}
		if ($IP4Legacy && (strpos($ret, '::ffff:') === 0))
		{
			$temp = str_replace(':', '', substr($ip,-9, 9));
			$tmp = str_split($temp, 2);			// Four 2-character hex values
			$z = array();
			foreach ($tmp as $t)
			{
				if ($t == 'xx')
				{
					$z[] = '*';
				}
				else
				{
					$z[] = hexdec($t);
				}
			}
			$ret = implode('.',$z);
		}
		return $ret;
	}



	/**
	 * Given a string which may be IP address, email address etc, tries to work out what it is
	 * Uses a fairly simplistic (but quick) approach - does NOT check formatting etc
	 *
	 * @deprecated v2.4.0 Avoid in new code and migrate existing call sites when refactoring: this calls anything made of
	 *             hex digits, dots and asterisks an address, so *.de is an address to it. {@see \e107\Banlist\Entry::fromText()}
	 *             checks the format and says what is stored. This method remains supported and tested, with no removal planned.
	 * @param string $string
	 * @return string ip|email|url|ftp|unknown
	 */
	public function whatIsThis($string)
	{
		$string = trim($string);
		if (strpos($string, '@') !== FALSE) return 'email';		// Email address
		if (strpos($string, 'http://') === 0) return 'url';
		if (strpos($string, 'https://') === 0) return 'url';
		if (strpos($string, 'ftp://') === 0) return 'ftp';
		if (strpos($string, ':') !== FALSE) return 'ip';	// Identify ipv6
		$string = strtolower($string);
		if (str_replace(' ', '', strtr($string,'0123456789abcdef.*', '                   ')) == '')	// Delete all characters found in ipv4 addresses, plus wildcards
		{
			return 'ip';
		}
		return 'unknown';
	}


	/**
	 * Retrieve & cache host name
	 *
	 * @param string $ip_address
	 * @return string host name, the address itself when it has none, or '' when it is malformed
	 */
	public function get_host_name($ip_address)
	{
		if(!isset($this->_host_name_cache[$ip_address]))
		{
			$host = (string) $this->askForHostName($ip_address);
			$this->_host_name_cache[$ip_address] = preg_match('/^[a-zI0-9._:-]*$/iD', $host) ? $host : $ip_address;
		}
		return $this->_host_name_cache[$ip_address];
	}


	/**
	 * What the resolver answers for an address, unchecked: the owner of the address writes the text.
	 *
	 * @param string $ip_address
	 * @return string|false the address itself when it has no name, false when it is malformed
	 */
	protected function askForHostName($ip_address)
	{
		return gethostbyaddr($ip_address);
	}


	/**
	 *    Generate DB query for domain name-related checks
	 *
	 *
	 * @param string $email - an email address or domain name string
	 * @param string $fieldName
	 * @return array|bool false if invalid domain name format
	 * false if invalid domain name format
	 * array of values to compare
	 * @internal param string $fieldname - if non-empty, each array entry is a comparison with this field
	 *
	 */
	/**
	 * Generate DB query for network-level domain bans
	 *
	 * @param string $domain - a domain name string (e.g., mydomain.co.uk)
	 * @param string $fieldName - if non-empty, each array entry is a comparison with this field
	 * @return array|bool - array of network ban patterns, or false if invalid domain
	 */
	function makeDomainQuery($domain, $fieldName = 'banlist_ip')
	{

		$domain = trim($domain);

		if(strpos($domain, '@') !== false) // this function not intended for email addresses.
		{
			return false;
		}

		if($domain === '' || strpos($domain, '.') === false)
		{
			return false;
		}


		// $domain may originate from attacker-controlled reverse-DNS (PTR) data and is
		// later interpolated into SQL by callers (e.g. ban()). Restrict it to valid
		// hostname characters so no SQL metacharacter can survive into the query.
		$sanitized_domain = preg_replace('/[^a-z0-9.\-]/', '', eShims::strtolower($domain));

		if($sanitized_domain === '' || strpos($sanitized_domain, '.') === false)
		{
			return $fieldName ? false : [];
		}

		$parts = array_reverse(explode('.', $sanitized_domain));

		$line = '';
		$out = [];

		foreach($parts as $part)
		{
			$line = '.' . $part . $line;
			$out[] = '*' . $line;
		}

		if($fieldName)
		{
			foreach($out as $k => $v)
			{
				$out[$k] = "(`$fieldName`='$v')";
			}
		}

		return $out;
	}



	/**
	 *	Split up an email address to check for banned domains.
	 *	@param string $email - email address to process
	 *	@param string $fieldname - name of field being searched in DB
	 *
	 *	@return bool|string|array false if invalid address. Otherwise returns a set of values to check
	 *	(Moved in from user_handler.php)
	 */
	public function makeEmailQuery($email, $fieldname = 'banlist_ip')
	{

		$email = trim($email);
		if(!filter_var(eShims::strtolower($email), FILTER_VALIDATE_EMAIL))
		{
			return $fieldname ? false : [];
		}

		$sanitized_email = addslashes($email);

		$domain = eShims::strtolower((string) substr($email, strrpos($email, '@') + 1));

		if($domain === '' || strpos($domain, '.') === false)
		{
			return $fieldname ? false : [];
		}

		$out = array_merge(
			[
				"$sanitized_email", // Specific email (e.g., user@mydomain.co.uk)
				"*@$domain"         // Domain ban (e.g., *@mydomain.co.uk)
			],
			$this->makeDomainQuery($domain, '') ?: [] // Domains the address lies under (e.g., *.co.uk)
		);

		if($fieldname)
		{
			return "`$fieldname`='".implode("' OR `$fieldname`='", $out)."'";
		}

		return $out;
	}


/**
 *	Routines beyond here are to handle banlist-related tasks which involve the DB
 *	note: Most of these routines already existed; moved in from e107_class.php
 */


	/**
	 * Check if current user is banned
	 *
	 *	This is called soon after the DB is opened, to do checks which require it.
	 *	Previous checks have already done IP-based bans.
	 *
	 *	Starts by removing expired bans if $this->clearBan is set
	 *
	 * 	Generates the queries to interrogate the ban list, then calls $this->check_ban().
	 *	If the user is banned, $check_ban() never returns - so a return from this routine indicates a non-banned user.
	 *
	 *	@return void
	 *
	 *	@todo should be possible to simplify, since IP addresses already checked earlier
	 */
	public function ban()
	{
		$sql = e107::getDb();

		if ($this->clearBan !== FALSE)
		{
			if ($this->clearBanRow($this->clearBan['id']))
			{
				$this->actionCount--;
				$this->logBanItem(0, 'Ban cleared: '.$this->clearBan['ip']);
			}
			$this->regenerateFiles();
		}
		elseif (!$this->rangeSetLoaded && is_writable($this->ourConfigDir))
		{
			$manager = new banlistManager(0);
			$manager->writeBanListFiles('ip,htaccess');
		}


		// do other checks - main IP check is in _construct()
		$listIsEmpty = $this->rangeSetLoaded && !$this->actionCount;
		if ($listIsEmpty || $this->isBanExempt())
		{
			return;
		}

		$vals = [];
		$ip = $this->getIP(); // This will be in normalised IPV6 form

		if ($this->actionCount && $ip !== e107::LOCALHOST_IP && ($ip !== e107::LOCALHOST_IP2) && ($ip !== $this->serverIP) && e107::getPref('enable_rdns')) // Check host name to see if banned
		{
			$vals = $this->makeDomainQuery($this->get_host_name($ip), '') ?: [];
		}

		if (deftrue('USEREMAIL'))
		{
			$vals = array_merge($vals, [USEREMAIL], $this->entriesCoveringEmail(USEREMAIL));
		}

		$banIds = $this->findBanIds(array_unique($vals));

		if ($banIds && !$this->isVisitorWhitelisted())
		{
			$this->checkBan('`banlist_id` IN ('.implode(',', $banIds).')');
		}
	}


	/**
	 * Whether the ban list is kept from the current user: a main administrator, also while looking at the site as somebody else or with somebody else's permissions.
	 *
	 * @return bool
	 */
	private function isBanExempt()
	{
		$user = e107::getUser();

		return $user->isRealMainAdmin() || $user->getParentId();
	}


	/**
	 * Whether the whitelist covers the visitor's network address; the table knows it also while there is no ban file.
	 *
	 * @return bool
	 */
	private function isVisitorWhitelisted()
	{
		$address = Address::toHex($this->ourIP);
		$rows = e107::getDb()->createQueryBuilder()
			->select('banlist_ip', 'banlist_banexpires')->from('banlist')
			->where('banlist_bantype', '>=', eIPHandler::BAN_TYPE_WHITELIST)
			->fetchAll();

		foreach ($rows as $row)
		{
			$range = Entry::fromText($row['banlist_ip'])->range();
			$isOver = $row['banlist_banexpires'] > 0 && $row['banlist_banexpires'] < time();

			if ($address !== null && $range !== null && !$isOver && $range->contains($address))
			{
				return true;
			}
		}

		return false;
	}


	/**
	 * What the ban list can hold to cover an email address: the address, *@ with its domain, and *. with that domain or one above it.
	 *
	 * @param string $email as the user table holds it
	 * @return string[] empty for a text without a domain
	 */
	private function entriesCoveringEmail($email)
	{
		$email = $this->plainEntry($email);
		$at = strrpos($email, '@');
		$domain = $at === false ? '' : trim((string) substr($email, $at + 1), '.');

		if ($domain === '')
		{
			return array();
		}

		$entries = array($email, '*@'.$domain);
		for ($labels = explode('.', $domain); $labels; array_shift($labels))
		{
			$entries[] = '*.'.implode('.', $labels);
		}

		return $entries;
	}


	/**
	 * @param string $text an entry or an address, as typed or as stored
	 * @return string decoded, with A to Z in lower case
	 */
	private function plainEntry($text)
	{
		return eShims::strtolower(trim(html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8')));
	}


	/**
	 * The ban list rows that hold one of these entries letter for letter; the database alone takes u for ü.
	 *
	 * @param string[] $entries
	 * @return int[] banlist_id
	 */
	private function findBanIds($entries)
	{
		$ids = [];

		if (!$entries)
		{
			return $ids;
		}

		$plain = array_map([$this, 'plainEntry'], $entries);
		$rows = e107::getDb()->createQueryBuilder()
			->select('banlist_id', 'banlist_ip')->from('banlist')
			->whereIn('banlist_ip', array_values($entries))
			->where('banlist_bantype', '!=', eIPHandler::BAN_TYPE_TEMPORARY)
			->fetchAll();

		foreach ($rows as $row)
		{
			if (in_array($this->plainEntry($row['banlist_ip']), $plain, true))
			{
				$ids[] = (int) $row['banlist_id'];
			}
		}

		return $ids;
	}


	/**
	 * Check the banlist table. $query is used to determine the match.
	 * If $do_return, will always return with ban status - TRUE for OK, FALSE for banned.
	 * If return permitted, will never display a message for a banned user; otherwise will display any message then exit
	 *
	 * @param string $query - the 'WHERE' part of the DB query to be executed
	 * @param boolean $show_error - if true, adds a '403 Forbidden' header for a banned user
	 * @param boolean $do_return - if TRUE, returns regardless without displaying anything. if FALSE, for a banned user displays any message and exits
	 * @return boolean TRUE for OK, FALSE for banned.
	 */
	public function checkBan($query, $show_error = true, $do_return = false)
	{
		$call_id = uniqid();
		$session_key = 'ban_check_' . md5($query);
		$session = e107::getSession('eIPHandler');

		// Long-term cache (360 seconds)
		if($session->has($session_key))
		{
			$cached = $session->get($session_key);
			if(isset($cached['timestamp']) && (time() - $cached['timestamp'] <= 360))
			{
				return $cached['result'];
			}
		}

		// Short-term in-memory cache (1 second) using registry
		$cache_key = md5($query);
		$current_time = microtime(true);
		$recent_checks = e107::getRegistry('core/eIPHandler/checkBan', []);

		if(isset($recent_checks[$cache_key]) && ($current_time - $recent_checks[$cache_key]['time'] <= 1))
		{
		//	e107::getLog()->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Using registry cache (Call: $call_id)", "Result: " . ($recent_checks[$cache_key]['result'] ? 'true' : 'false'), false, LOG_TO_ROLLING);

			return $recent_checks[$cache_key]['result'];
		}

		$sql = e107::getDb();
		$pref = e107::getPref();
		$tp = e107::getParser();
		$log = e107::getLog();

		$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
		$caller = isset($trace[1]) ? $trace[1] : array();

		$callerFunction = (isset($caller['function']) ? $caller['function'].'()' : 'main')
			.(isset($caller['file']) ? ' in '.basename($caller['file']) : '');
		$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Check for Ban ", $query."\nCall: $call_id\nCaller: $callerFunction", false, LOG_TO_ROLLING);

		$full_query = "SELECT * FROM banlist WHERE $query ORDER BY `banlist_bantype` DESC";

		$result = true;
		// $query is a caller-supplied WHERE clause (the value IS the whole predicate);
		// it cannot be bound locally. Callers must hand over already-safe SQL.
		$sqlResult = $sql->execute('SELECT * FROM `#banlist` WHERE ' . $query . ' ORDER BY `banlist_bantype` DESC');
	//	$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "SQL Select Result (Call: $call_id)", "Query: $query, Result: " . ($sqlResult !== false ? 'Found' : 'Not Found'), false, LOG_TO_ROLLING);

		if($sqlResult)
		{
			$row = $sql->fetch();
			if($row['banlist_bantype'] >= eIPHandler::BAN_TYPE_WHITELIST)
			{

				$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Whitelist hit\nCall: $call_id", $query, false, LOG_TO_ROLLING);

			}
			elseif(($row['banlist_banexpires'] > 0) && ($row['banlist_banexpires'] < time()))
			{
				$cleared = $this->clearBanRow($row['banlist_id']);

				if ($cleared)
				{
					$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Ban Expired ", $row['banlist_ip']."\nCall: $call_id", false, LOG_TO_ROLLING);

					$this->regenerateFiles();
				}

				if ($cleared !== false)
				{
					return $this->checkBan($query, $show_error, $do_return);
				}
			}
			else
			{
				if(!empty($pref['ban_retrigger']) && !empty($pref['ban_durations'][$row['banlist_bantype']]))
				{
					$dur = (int) $pref['ban_durations'][$row['banlist_bantype']];
					$sql->createQueryBuilder()->update('banlist')
						->setTyped('banlist_banexpires', time() + ($dur * 60 * 60), 'int')
						->where('banlist_id', (int) $row['banlist_id'])
						->execute();

					if(Entry::fromText($row['banlist_ip'])->range() !== null)
					{
						$this->regenerateFiles();
					}

					$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Retrigger Ban ", $row['banlist_ip']."\nCall: $call_id", false, LOG_TO_ROLLING);

				}

				$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "Active Ban ", $query."\nCall: $call_id", false, LOG_TO_ROLLING);

				if($show_error)
				{
					header('HTTP/1.1 403 Forbidden', true);
				}
				if(!empty($pref['ban_messages']))
				{
					if($do_return)
					{
						$result = false;
					}
					else
					{
						echo $tp->toHTML(varset($pref['ban_messages'][$row['banlist_bantype']]));
					}
				}

				$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, 'BAN_03', 'LAN_AUDIT_LOG_003', $query, false, LOG_TO_ROLLING);

				if($do_return)
				{
					$result = false;
				}
				else
				{
					exit();
				}
			}
		}

		$log->addEvent(4, __FILE__ . "|" . __FUNCTION__ . "@" . __LINE__, "DBG", "No ban found ", $query."\nCall: $call_id\nCaller: $callerFunction", false, LOG_TO_ROLLING);

		// Store in short-term in-memory cache (1 second) using registry
		$recent_checks[$cache_key] = [
			'result' => $result,
			'time'   => $current_time
		];

		e107::setRegistry('core/eIPHandler/checkBan', $recent_checks);

		// Store in long-term session cache (10 seconds)
		$session->set($session_key, [
			'result'    => $result,
			'timestamp' => time()
		]);

		return $result;
	}


	/**
	 * Remove one banlist row, whatever lookup found it.
	 *
	 * @param int $id banlist_id
	 * @return bool|int rows removed, FALSE on failure
	 */
	private function clearBanRow($id)
	{
		return e107::getDb()->createQueryBuilder()->delete('banlist')->where('banlist_id', (int) $id)->execute();
	}


	/**
	 * Add an entry to the banlist. $bantype = 1 for manual, 2 for flooding, 4 for multiple logins
	 * Returns TRUE if ban accepted.
	 * Returns FALSE if ban not accepted (e.g. because on whitelist, or invalid IP specified)
	 *
	 * @param int    $bantype - either one of the BAN_TYPE_xxx constants, or a legacy value as above
	 * @param string $ban_message
	 * @param string $ban_ip
	 * @param int    $ban_user
	 * @param string $ban_notes
	 *
	 * @return boolean|int check result - FALSE if ban rejected. TRUE if ban added. 1 if IP address already banned
	 */
	public function add_ban($bantype, $ban_message = '', $ban_ip = '', $ban_user = 0, $ban_notes = '')
	{

		if ($ban_ip == e107::LOCALHOST_IP || $ban_ip == e107::LOCALHOST_IP2)
		{
			return false;
		}


		$sql = e107::getDb();
		$pref = e107::getPref();

		switch ($bantype)		// Convert from 'internal' ban types to those used in the DB
		{
			case 1 : $bantype = eIPHandler::BAN_TYPE_MANUAL; break;
			case 2 : $bantype = eIPHandler::BAN_TYPE_FLOOD; break;
			case 4 : $bantype = eIPHandler::BAN_TYPE_LOGINS; break;
			case 6 : $bantype = eIPHandler::BAN_TYPE_USER; break;
		}
		if (!$ban_message)
		{
			$ban_message = 'No explanation given';
		}
		if (!$ban_ip)
		{
			$ban_ip = $this->getIP();
		}
		$ban_ip = preg_replace('/[^\w@\.:\/\-\*]/', '', urldecode($ban_ip));
		if (!$ban_ip || $this->isPartOfAnAddress($ban_ip))
		{
			return FALSE;
		}
		$listed = $this->listedAnswer($ban_ip);
		if ($listed !== null)
		{
			return $listed;
		}
		if(!empty($pref['enable_rdns_on_ban']))
		{
			$ban_message .= 'Host: '.$this->get_host_name($ban_ip);
		}
		// Add using an array - handles DB changes better. valuesTyped() applies the same
		// per-column storage transform as the legacy array insert, so writes stay byte-identical.
		if(!$sql->createQueryBuilder()->insert('banlist')->valuesTyped(
			array(
				'banlist_id'			=> 0,
				'banlist_ip' 			=> $ban_ip ,
				'banlist_bantype' 		=> $bantype ,
				'banlist_datestamp' 	=> time() ,
				'banlist_banexpires' 	=> (vartrue($pref['ban_durations'][$bantype]) ? time()+($pref['ban_durations'][$bantype]*60*60) : 0) ,
				'banlist_admin' 		=> $ban_user ,
				'banlist_reason' 		=> $ban_message ,
				'banlist_notes' 		=> $ban_notes
			))->execute())
		{
			$listed = $this->listedAnswer($ban_ip);
			if ($listed !== null)
			{
				return $listed;
			}
			trigger_error("Error adding ban to banlist table", E_USER_WARNING);;
			// dbg("Error adding ban to banlist table");
		}

		$this->regenerateFiles();
		return TRUE;
	}


	/**
	 * Whether a text looks like an IPv6 address but is neither a whole one nor a range, so it names no visitor.
	 *
	 * @param string $text
	 * @return bool
	 */
	private function isPartOfAnAddress($text)
	{
		return strpos($text, ':') !== false && strpos($text, '@') === false && Entry::fromText($text)->range() === null;
	}


	/**
	 * What {@see eIPHandler::add_ban()} answers for an address the ban list already holds or whitelists.
	 *
	 * @param string $ban_ip as add_ban() stores it
	 * @return bool|int|null 1 where a ban holds it, FALSE where a whitelist entry does, null where nothing does
	 */
	private function listedAnswer($ban_ip)
	{
		$banRow = e107::getDb()->createQueryBuilder()
			->select('banlist_bantype')->from('banlist')
			->where('banlist_ip', $ban_ip)
			->orderByDesc('banlist_bantype')
			->fetchRow();
		if ($banRow && $banRow['banlist_bantype'] < eIPHandler::BAN_TYPE_WHITELIST)
		{
			return 1;
		}
		if ($banRow || $this->isWhitelisted($ban_ip))
		{
			e107::getLog()->addEvent(4, __FILE__."|".__FUNCTION__."@".__LINE__, "BANLIST_11", 'LAN_AL_BANLIST_11', $ban_ip, FALSE, LOG_TO_ROLLING);
			return FALSE;
		}

		return null;
	}


	/**
	 *	Regenerate the text-based banlist files (called after a banlist table mod)
	 */
	public function regenerateFiles()
	{
		// Now regenerate the text files - so accesses of this IP address don't use the DB
		$ipAdministrator = new banlistManager;
		$ipAdministrator->writeBanListFiles('ip,htaccess');
	}


	/**
	 * @return false|string
	 */
	public function getConfigDir()
	{
		return $this->ourConfigDir;
	}



	/**
	 *	Routine checks whether a file or directory has sufficient permissions
	 *
	 *	********** @todo this is in the wrong place! Move it to a more appropriate class! *************
	 *
	 *	@param string $name - file with path (if ends in anything other than '/' or '\') or directory (if ends in '/' or '\')
	 *	@param string(?) $perms - required permissions as standard *nix 3-digit string
	 *	@param boolean $message - if TRUE, and insufficient rights, a message is output (in 0.8, to the message handler)
	 *
	 *	@return boolean TRUE if sufficient permissions, FALSE if not (or error)
	 *
	 *	For each mode character:
	 *		1 - execute
	 *		2 - writable
	 *		4 - readable
	 */
	public function checkFilePerms($name, $perms, $message = TRUE)
	{
		$isDir = ((substr($name, -1,1) == '\\') || (substr($name, -1,1) == '/'));
		$result = FALSE;
		$msg = '';
		$dest = $isDir ? 'Directory' : 'File';
		$reqPerms = intval('0'.$perms) & 511;				// We want an integer value to match the return from fileperms()
		if (!file_exists($name))
		{
			$msg = $dest.': '.$name.' does not exist';
		}
		if ($msg == '')
		{
			$realPerms = fileperms($name);
			$mgs = $name.' is not a '.$dest;		// Assume an error to start; clear messsage if all OK
			switch ($realPerms & 0xf000)
			{
				case 0x8000 :
					if (!$isDir)
					{
						$msg = '';
					}
					break;
				case 0x4000 :
					if ($isDir)
					{
						$msg = '';
					}
					break;
			}
		}
		if ($msg == '')
		{
			if (($reqPerms & $realPerms) == $reqPerms)
			{
				$result = TRUE;
			}
			else
			{
				$msg = $name.': Insufficient permissions. Required: '.$this->permsToString($reqPerms).'  Actual: '.$this->permsToString($realPerms);
			}
		}
		//if ($message && $msg)
	//	{	// Do something with the error message
	//	}
		return $result;
	}


	/**
	 *	Decode file/directory permissions into human-readable characters
	 *
	 *	@param int $val representing permissions (LS 9 bits used)
	 *
	 *	@return string exactly 9 characters, with blocks of 3 representing user, group and world permissions
	 */
	public function permsToString($val)
	{
		$perms = 'rwxrwxrwx';
		$mask = 0x100;

		for ($i = 0; $i < 9; $i++)
		{
			if (($mask & $val) == 0) $perms[$i] = '-';
			$mask = $mask >> 1;
		}
		return $perms;
	}


	/**
	 *	Function to see whether a user is already logged as being online
	 *
	 *	@todo - this is possibly in the wrong place!
	 *
	 *	@param string $ip - in 'normalised' IPV6 form
	 *	@param string $browser - browser token as logged
	 *
	 *	@return boolean|array  FALSE if DB error or not found. Best match table row if found
	 */
	public function isUserLogged($ip, $browser)
	{
		$ourDB = e107::getDb('olcheckDB');			// @todo is this OK, or should an existing one be used?

		$rows = $ourDB->createQueryBuilder()->select('*')->from('online')
			->where('user_ip', $ip)->orWhere('user_token', $browser)
			->fetchAll();
		$gotIP = FALSE;
		$gotBrowser = FALSE;
		$bestRow = FALSE;
		foreach ($rows as $row)
		{
			if ($row['user_token'] == $browser)
			{
				if ($row['user_ip'] == $ip)
				{	// Perfect match
					return $row;
				}
				// Just browser token match here
				if ($bestRow === FALSE)
				{
					$bestRow = $row;
					$gotBrowser = TRUE;
				}
			//	else
			//	{	// Problem - two or more rows with same browser token. What to do?
			//	}
			}
			elseif ($row['user_ip'] == $ip)
				{	// Just IP match here
					if ($bestRow === FALSE)
					{
						$bestRow = $row;
						$gotIP = TRUE;
					}
					//else
					//{	// Problem - two or more rows with same IP address. Hopefully better offer later!
					//}
				}
		}
		return $bestRow;
	}
}






/**
 *	Routines involved with the management of the ban list and associated files
 */
class banlistManager
{
	const CSV_IMPORT_MAX_BYTES = 2097152;
	const CSV_IMPORT_DELETE_CHUNK = 500;
	const BAN_ENTRY_MAX_BYTES = 100;
	const DELETE_GUARD_IMPORTED = 'imported';
	const DELETE_GUARD_LAPSED = 'lapsed';

	/** Seconds to wait for another request that is writing the ban files. */
	const FILE_LOCK_WAIT = 3;

	private $ourConfigDir = '';
	private $importLockHeld = false;
	private $fileLockWait;
	public $banTypes = array();

	/**
	 *	@param int $fileLockWait seconds to wait for another request that is writing the ban files; 0 leaves the files to that request
	 */
	public function __construct($fileLockWait = self::FILE_LOCK_WAIT)
	{
		$this->fileLockWait = $fileLockWait;
		e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/admin/lan_banlist.php");
		$this->ourConfigDir = e107::getIPHandler()->getConfigDir();
		$this->banTypes = array( // Used in Admin-ui.
			'-1' 				=> BANLAN_101, // manual
			'-2'				=> BANLAN_102, // Flood
			'-3'				=> BANLAN_103, // Hits
			'-4'				=> BANLAN_104, // Logins
			'-5'				=> BANLAN_105, // Imported
			'-6'				=> BANLAN_106, // Users
			'-8'				=> BANLAN_107, // Imported
			'100'				=> BANLAN_120 // Whitelist
		);


	}

	/**
	 *	Return an array of valid ban types (for use as indices into array, generally)
	 */
	public static function getValidReasonList()
	{
		return array(
			eIPHandler::BAN_TYPE_LEGACY,
			eIPHandler::BAN_TYPE_MANUAL,
			eIPHandler::BAN_TYPE_FLOOD,
			eIPHandler::BAN_TYPE_HITS,
			eIPHandler::BAN_TYPE_LOGINS,
			eIPHandler::BAN_TYPE_IMPORTED,
			eIPHandler::BAN_TYPE_USER,
														// Spare value
			eIPHandler::BAN_TYPE_UNKNOWN
			);
	}


	/**
	 *	Create banlist-related files as requested:
	 *		Compiled table of whitelisted and banned address ranges, searched by {@see eIPHandler}
	 *		file for easy import into .htaccess file  (allow from...., deny from....)
	 *		Generic CSV-format export file
	 *
	 *	@param string $options {ip|htaccess|csv} - comma separated list (no spaces) to select which files to write; ip is the
	 *				table {@see RangeFile} reads
	 *	@param string $typeList - optional comma-separated list of ban types required (default is all)
	 *	@return bool whether every requested file was written
	 *	Uses constants:
	 *		BAN_FILE_RANGES_NAME	Compiled address ranges
	 *		BAN_FILE_HTACCESS		File in format for direct paste into .htaccess
	 *		BAN_FILE_CSV_NAME
	 *		BAN_FILE_EXTENSION		File extension to append
	 *
	 */
	public function writeBanListFiles($options = 'ip', $typeList = '')
	{
		$locked = $this->takeLock($this->fileLockName(), $this->fileLockWait);

		if ($locked === false && !$this->fileLockWait)
		{
			return false;
		}

		try
		{
			return $this->writeFilesFromTable($options, $typeList);
		}
		finally
		{
			if ($locked)
			{
				$this->releaseLock($this->fileLockName());
			}
		}
	}


	/**
	 *	The work of {@see banlistManager::writeBanListFiles()}, which holds the file lock while it runs.
	 *
	 *	@param string $options
	 *	@param string $typeList
	 *	@return bool
	 */
	private function writeFilesFromTable($options, $typeList)
	{
		e107::getMessage()->addDebug("Writing new Banlist files.");
		$sql = e107::getDb();

		$fileNameList = array('ip' => eIPHandler::BAN_FILE_RANGES_NAME, 'htaccess' => eIPHandler::BAN_FILE_HTACCESS, 'csv' => eIPHandler::BAN_FILE_CSV_NAME);
		$optList = array_intersect(explode(',', $options), array_keys($fileNameList));

		if (empty($optList))
		{
			return false;
		}

		$qb = $sql->createQueryBuilder()->select('*')->from('banlist');
		if ($typeList != '')
		{
			$qb->whereIn('banlist_bantype', array_map('intval', explode(',', $typeList)));
		}
		$qb->orderBy('banlist_id', 'ASC');

		$set = new RangeSet();
		$text = array('htaccess' => '', 'csv' => '');

		foreach ($qb->fetchEach() as $row)
		{
			$range = Entry::fromText($row['banlist_ip'])->range();

			if ($range === null)
			{
				$set->addOther();
				continue;
			}

			$type = $this->enforcedType($row['banlist_bantype']);
			$set->add($range, $row['banlist_id'], $type, $row['banlist_banexpires'], $row['banlist_ip']);
			$text['htaccess'] .= $this->htaccessLines($range, $type);
			$text['csv'] .= $row['banlist_ip'].','.$this->dateFormat($row['banlist_datestamp']).','.$this->dateFormat($row['banlist_banexpires']).',';
			$text['csv'] .= $type.',"'.$row['banlist_reason'].'","'.$row['banlist_notes'].'"'."\n";
		}

		$set->compile();
		$written = true;

		foreach ($optList as $opt)
		{
			$fileName = $this->ourConfigDir.$fileNameList[$opt].eIPHandler::BAN_FILE_EXTENSION;
			$content = $opt === 'ip' ? RangeFile::render($set) : "<?php\n; die();\n".$text[$opt];
			$written = e107::writeFileAtomic($fileName, $content) && $written;
		}

		if ($written && in_array('ip', $optList))
		{
			$this->removeLegacyFiles();
		}

		return $written;
	}


	/**
	 *	Import ban list entries from a CSV file in the format written by e107_admin/banlist_export.php.
	 *
	 *	@param string $filename Path to the CSV file to ingest.
	 *	@param array $options replaceImported (bool), useFileExpiry (bool), separator (string), quote (string), adminId (int).
	 *	@return array imported (int), duplicates (int), errors (line number => reason), fatal (string, empty on success), warnings (array, empty where every row went as asked).
	 */
	public function importBanlistCsv($filename, $options = array())
	{
		$result = array('imported' => 0, 'duplicates' => 0, 'errors' => array(), 'fatal' => '', 'warnings' => array());

		$replaceImported = !empty($options['replaceImported']);
		$useFileExpiry = !empty($options['useFileExpiry']);
		$separator = (string) varset($options['separator'], ',');
		$quote = (string) varset($options['quote'], '"');
		$adminId = (int) varset($options['adminId'], 0);

		if(strlen($separator) !== 1)
		{
			$separator = ',';
		}

		if($quote !== '' && strlen($quote) !== 1)
		{
			$quote = '"';
		}

		if(!is_file($filename) || !is_readable($filename))
		{
			$result['fatal'] = BANLAN_IMPORT_UNREADABLE;
			return $result;
		}

		if(filesize($filename) > self::CSV_IMPORT_MAX_BYTES)
		{
			$result['fatal'] = str_replace('[x]', self::CSV_IMPORT_MAX_BYTES, BANLAN_IMPORT_TOO_LARGE);
			return $result;
		}

		if(($fh = fopen($filename, 'rb')) === false)
		{
			$result['fatal'] = BANLAN_IMPORT_UNREADABLE;
			return $result;
		}

		if(fread($fh, 3) !== "\xEF\xBB\xBF")
		{
			rewind($fh);
		}

		$sql = e107::getDb();
		$ipHandler = e107::getIPHandler();

		$durations = e107::getPref('ban_durations');
		$defaultHours = is_array($durations) && isset($durations[eIPHandler::BAN_TYPE_IMPORTED]) ? (int) $durations[eIPHandler::BAN_TYPE_IMPORTED] : 0;
		$defaultExpiry = ($defaultHours > 0) ? time() + ($defaultHours * 3600) : 0;

		$lock = $this->takeImportLock();

		if($lock !== true)
		{
			fclose($fh);
			$result['fatal'] = ($lock === null) ? BANLAN_IMPORT_LOCK_FAILED : BANLAN_IMPORT_BUSY;

			return $result;
		}

		try
		{
			$snapshot = $this->readImportSnapshot($replaceImported);

			if($snapshot === false)
			{
				fclose($fh);
				$result['fatal'] = BANLAN_IMPORT_READ_FAILED;

				return $result;
			}

			$replacedIds = $snapshot['replaced'];
			$known = $snapshot['known'];
			$lapsedIds = $snapshot['lapsed'];
			$supersededIds = array();
			$insertedIds = array();
			$overwritten = array();
			$enclosure = ($quote === '') ? "\0" : $quote;
			$line = 0;

			ExecutionLimit::remove();

			while(($fields = fgetcsv($fh, 0, $separator, $enclosure, '\\')) !== false)
			{
				$line++;

				if($fields === array(null) || trim(implode('', $fields)) === '')
				{
					continue;
				}

				foreach($fields as $field)
				{
					if(strpos((string) $field, "\n") !== false || strpos((string) $field, "\r") !== false)
					{
						fclose($fh);
						return $this->abortImport($result, $insertedIds, $overwritten, BANLAN_49.' '.$line);
					}
				}

				if(count($fields) > 6)
				{
					$result['errors'][$line] = BANLAN_IMPORT_FIELDS_INVALID;
					continue;
				}

				$entry = Entry::fromText(varset($fields[0], ''))->stored();

				if($entry === null || strlen($entry) > self::BAN_ENTRY_MAX_BYTES)
				{
					$result['errors'][$line] = BANLAN_IMPORT_ENTRY_INVALID;
					continue;
				}

				$datestamp = $this->parseImportDate(varset($fields[1], ''), time());
				$expiry = $useFileExpiry ? $this->parseImportDate(varset($fields[2], ''), 0) : $defaultExpiry;
				if($datestamp === false || $expiry === false)
				{
					$result['errors'][$line] = BANLAN_IMPORT_DATE_INVALID;
					continue;
				}

				if(isset($known[$entry]))
				{
					$result['duplicates']++;
					continue;
				}
				$known[$entry] = true;

				if(isset($lapsedIds[$entry]))
				{
					$supersededIds = array_merge($supersededIds, $lapsedIds[$entry]);
					unset($lapsedIds[$entry]);
				}

				$row = array(
					'banlist_ip'         => $entry,
					'banlist_bantype'    => eIPHandler::BAN_TYPE_IMPORTED,
					'banlist_datestamp'  => $datestamp,
					'banlist_banexpires' => $expiry,
					'banlist_admin'      => $adminId,
					'banlist_reason'     => $this->filterImportText(varset($fields[4], '')),
					'banlist_notes'      => $this->filterImportText(varset($fields[5], '')),
				);
				$id = $sql->createQueryBuilder()->insert('banlist')->insertGetId($row);

				if($id !== false)
				{
					$insertedIds[] = (int) $id;
					$result['imported']++;
					continue;
				}

				$holder = $this->importedHolder($entry, $replacedIds, array_merge($insertedIds, array_keys($overwritten)));

				if($holder === null)
				{
					$result['duplicates']++;
					continue;
				}

				if($holder === false || !$this->writeBanRow($holder['banlist_id'], $row))
				{
					fclose($fh);
					return $this->abortImport($result, $insertedIds, $overwritten, BANLAN_50.' '.$line);
				}

				$id = (int) $holder['banlist_id'];
				$overwritten[$id] = $holder;
				unset($replacedIds[$id]);
				$supersededIds = array_diff($supersededIds, array($id));
				$result['imported']++;
			}

			fclose($fh);

			if($replaceImported && !empty($result['errors']))
			{
				return $this->abortImport($result, $insertedIds, $overwritten,
					str_replace('[x]', count($result['errors']), BANLAN_IMPORT_REPLACE_INCOMPLETE));
			}

			$lapsedKept = $this->deleteBanRows($supersededIds, self::DELETE_GUARD_LAPSED);

			if($lapsedKept > 0)
			{
				$result['warnings'][] = str_replace('[x]', $lapsedKept, BANLAN_IMPORT_LAPSED_KEPT);
			}

			if($replaceImported && !empty($replacedIds))
			{
				if($result['imported'] === 0)
				{
					$result['warnings'][] = BANLAN_IMPORT_REPLACE_NOTHING;
				}
				else
				{
					$replacedKept = $this->deleteBanRows(array_keys($replacedIds), self::DELETE_GUARD_IMPORTED);

					if($replacedKept > 0)
					{
						$result['warnings'][] = str_replace('[x]', $replacedKept, BANLAN_IMPORT_REPLACE_KEPT);
					}
				}
			}

			if($result['imported'] > 0)
			{
				$ipHandler->regenerateFiles();
			}

			return $result;
		}
		finally
		{
			$this->releaseImportLock();
		}
	}

	/**
	 *	Read what the ban list holds before an import writes to it.
	 *
	 *	@param bool $replaceImported whether the run swaps out the imported rows, which then count as replaced rather than known or lapsed.
	 *	@return array|false replaced (banlist_id => true), known (stored entry => true), lapsed (stored entry => banlist_id list); false where the read failed.
	 */
	private function readImportSnapshot($replaceImported)
	{
		$sql = e107::getDb();
		$snapshot = array('replaced' => array(), 'known' => array(), 'lapsed' => array());

		$read = $sql->createQueryBuilder()->select('banlist_id', 'banlist_ip', 'banlist_banexpires', 'banlist_bantype')->from('banlist')
			->where('banlist_bantype', '<', eIPHandler::BAN_TYPE_WHITELIST)
			->where('banlist_bantype', '!=', eIPHandler::BAN_TYPE_TEMPORARY)
			->execute();

		if($read === false)
		{
			return false;
		}

		$now = time();

		while($row = $sql->fetch())
		{
			if($replaceImported && (int) $row['banlist_bantype'] === eIPHandler::BAN_TYPE_IMPORTED)
			{
				$snapshot['replaced'][(int) $row['banlist_id']] = true;
				continue;
			}

			$stored = Entry::fromText($row['banlist_ip'])->stored();
			$stored = ($stored === null) ? $row['banlist_ip'] : $stored;

			if(!self::hasLapsed((int) $row['banlist_banexpires'], $now))
			{
				$snapshot['known'][$stored] = true;
				continue;
			}

			$snapshot['lapsed'][$stored][] = (int) $row['banlist_id'];
		}

		return $snapshot;
	}

	/**
	 *	Take the lock that keeps one ban-list import running at a time, without waiting for a run that already has it.
	 *
	 *	@return bool|null true where this run has the lock, false where another run holds it, null where the server did not say.
	 */
	private function takeImportLock()
	{
		$locked = $this->takeLock($this->importLockName(), 0);
		$this->importLockHeld = ($locked === true);

		return $locked;
	}

	/**
	 *	Release the import lock where this run took it.
	 */
	private function releaseImportLock()
	{
		if(!$this->importLockHeld)
		{
			return;
		}

		$this->importLockHeld = false;
		$this->releaseLock($this->importLockName());
	}

	/**
	 *	Take a named lock of the database server.
	 *
	 *	@param string $name
	 *	@param int $wait seconds to wait for another run that has it
	 *	@return bool|null true where this run has the lock, false where another run kept it, null where the server did not say.
	 */
	private function takeLock($name, $wait)
	{
		$sql = e107::getDb();
		$sql->execute('SELECT GET_LOCK(:name, :wait) AS locked', array('name' => $name, 'wait' => $wait));
		$row = $sql->fetch();

		return (is_array($row) && isset($row['locked'])) ? (string) $row['locked'] === '1' : null;
	}

	/**
	 *	Release a lock that {@see banlistManager::takeLock()} gave.
	 *
	 *	@param string $name
	 */
	private function releaseLock($name)
	{
		e107::getDb()->execute('SELECT RELEASE_LOCK(:name)', array('name' => $name));
	}

	/**
	 *	@return string the name of the file lock, made as {@see banlistManager::importLockName()} makes its own
	 */
	private function fileLockName()
	{
		return str_replace('_import_', '_files_', $this->importLockName());
	}

	/**
	 *	The name of the import lock, which is this install's database and table prefix hashed.
	 *
	 *	@return string 52 bytes, inside the server's 64-byte limit.
	 */
	private function importLockName()
	{
		return 'e107_banlist_import_'
			. md5(e107::getMySQLConfig('defaultdb').'/'.e107::getMySQLConfig('prefix'));
	}

	/**
	 *	Delete ban rows by id in chunks, each only while it is still the row the run decided to remove.
	 *
	 *	@param array $ids banlist_id values.
	 *	@param string $guard DELETE_GUARD_IMPORTED or DELETE_GUARD_LAPSED to hold each row to what it was when the run decided about it; '' for rows the run wrote itself, which answer to nothing else.
	 *	@return int how many of $ids are still in the table, counting the rows of a failed chunk and the rows a guard spared alike.
	 */
	private function deleteBanRows($ids, $guard = '')
	{
		$sql = e107::getDb();
		$left = 0;

		foreach(array_chunk(array_values($ids), self::CSV_IMPORT_DELETE_CHUNK) as $chunk)
		{
			$qb = $sql->createQueryBuilder()->delete('banlist')->whereIn('banlist_id', $chunk);

			if($guard === self::DELETE_GUARD_IMPORTED)
			{
				$qb->where('banlist_bantype', eIPHandler::BAN_TYPE_IMPORTED);
			}
			elseif($guard === self::DELETE_GUARD_LAPSED)
			{
				$qb->where('banlist_banexpires', '>', 0)->where('banlist_banexpires', '<=', time());
			}

			$removed = $qb->execute();
			$left += ($removed === false) ? count($chunk) : count($chunk) - $removed;
		}

		return $left;
	}

	/**
	 *	The imported row holding an entry whose insert the table refused, where the run may write over it: one it is replacing, or one that has lapsed.
	 *
	 *	@param string $entry banlist_ip as the run stores it.
	 *	@param array $replacedIds banlist_id => true for the rows a replace run is swapping out.
	 *	@param array $writtenIds banlist_id values this run has written.
	 *	@return array|false|null the row; null where a live entry or one this run wrote holds the address; false where no imported row does.
	 */
	private function importedHolder($entry, $replacedIds, $writtenIds)
	{
		$holder = e107::getDb()->createQueryBuilder()->select('*')->from('banlist')
			->where('banlist_ip', $entry)
			->where('banlist_bantype', eIPHandler::BAN_TYPE_IMPORTED)
			->fetchRow();

		if(!$holder)
		{
			return false;
		}

		$id = (int) $holder['banlist_id'];

		if(in_array($id, $writtenIds, true) || (!isset($replacedIds[$id]) && !self::hasLapsed((int) $holder['banlist_banexpires'], time())))
		{
			return null;
		}

		return $holder;
	}

	/**
	 *	Overwrite one ban row's columns in place.
	 *
	 *	@param int $id banlist_id
	 *	@param array $values column => value
	 *	@return bool whether the statement ran.
	 */
	private function writeBanRow($id, $values)
	{
		unset($values['banlist_id']);

		return e107::getDb()->createQueryBuilder()->update('banlist')->values($values)
			->where('banlist_id', (int) $id)
			->execute() !== false;
	}

	/**
	 *	Abandon a run that cannot finish: undo its inserts and overwrites and say why, naming the rows left behind where the undo itself failed.
	 *
	 *	@param array $result Counts and per-line errors accumulated by the run.
	 *	@param array $insertedIds banlist_id values inserted so far.
	 *	@param array $overwritten rows written over so far, by banlist_id, as they were before.
	 *	@param string $reason LAN string naming the line that stopped the run.
	 *	@return array
	 */
	private function abortImport($result, $insertedIds, $overwritten, $reason)
	{
		$result['imported'] = 0;
		$result['duplicates'] = 0;
		$left = $this->deleteBanRows($insertedIds);
		$unrestored = 0;

		foreach($overwritten as $id => $row)
		{
			$unrestored += $this->writeBanRow($id, $row) ? 0 : 1;
		}

		$result['fatal'] = $reason;

		if($left > 0)
		{
			$result['fatal'] .= ' '.str_replace('[x]', $left, BANLAN_IMPORT_ROLLBACK_FAILED);
		}

		if($unrestored > 0)
		{
			$result['fatal'] .= ' '.str_replace('[x]', $unrestored, BANLAN_IMPORT_RESTORE_FAILED);
		}

		return $result;
	}

	/**
	 *	@param int $expires banlist_banexpires, 0 for a ban that never ends
	 *	@param int $now
	 *	@return bool
	 */
	private static function hasLapsed($expires, $now)
	{
		return $expires > 0 && $expires <= $now;
	}

	/**
	 *	Parse the YYYYMMDD_HHMMSS stamp used by the CSV transfer format, {@see banlistManager::dateFormat()}.
	 *
	 *	e107_admin/banlist_export.php renders both stamps through {@see e_parse::toDate()}, which wraps its output in a span, so the field arrives with markup around it.
	 *
	 *	@param string $text Field content from the file.
	 *	@param int $emptyDefault Timestamp to substitute for an empty field.
	 *	@return int|false Unix timestamp, 0 for '0', or false when malformed.
	 */
	private function parseImportDate($text, $emptyDefault = 0)
	{
		$text = trim(strip_tags((string) $text));

		if($text === '')
		{
			return $emptyDefault;
		}

		if($text === '0')
		{
			return 0;
		}

		if(!preg_match('/^(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})(\d{2})$/', $text, $parts))
		{
			return false;
		}

		if(!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || (int) $parts[4] > 23 || (int) $parts[5] > 59 || (int) $parts[6] > 59)
		{
			return false;
		}

		$stamp = mktime((int) $parts[4], (int) $parts[5], (int) $parts[6], (int) $parts[2], (int) $parts[3], (int) $parts[1]);

		if($stamp === false || $stamp < 0 || $stamp > 4294967295)
		{
			return false;
		}

		return $stamp;
	}

	/**
	 *	Reduce an imported reason or notes field to text that stores safely and survives the next export.
	 *
	 *	@param string $text Field content from the file.
	 *	@return string
	 */
	private function filterImportText($text)
	{
		$text = trim((string) $text);

		if($text === '')
		{
			return '';
		}

		if(preg_match('//u', $text) !== 1)
		{
			$text = (string) e107::getParser()->toUTF8($text);
		}

		$text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
		$text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text);
		$text = e107::getParser()->filter($text, 'str');
		$text = str_replace('\\', '&#092;', $text);

		if(strlen($text) > 255)
		{
			$text = (string) substr($text, 0, 255);
			while($text !== '' && preg_match('//u', $text) !== 1)
			{
				$text = (string) substr($text, 0, -1);
			}
			$text = (string) preg_replace('/&[^&;]{0,7}$/', '', $text);
		}

		return $text;
	}

	/**
	 *	The ban type a row is enforced as: 0.7-era rows carry 0, or a positive code where the negative one is meant,
	 *	and a code with no ban message of its own is enforced as an unknown ban rather than left unmatched.
	 *
	 *	@param int $type as stored
	 *	@return int
	 */
	private function enforcedType($type)
	{
		$type = (int) $type;

		if ($type >= eIPHandler::BAN_TYPE_WHITELIST)
		{
			return $type;
		}

		if ($type > 0)
		{
			$type = -$type;
		}

		if ($type == eIPHandler::BAN_TYPE_LEGACY || !in_array($type, self::getValidReasonList(), true))
		{
			return eIPHandler::BAN_TYPE_UNKNOWN;
		}

		return $type;
	}


	/**
	 *	@param Range $range
	 *	@param int $type
	 *	@return string one allow or deny line per CIDR block, in dotted or compressed notation
	 */
	private function htaccessLines(Range $range, $type)
	{
		$directive = ($type >= eIPHandler::BAN_TYPE_WHITELIST) ? 'allow from ' : 'deny from ';

		if ($range->isSingle())
		{
			return $directive.$range->toDisplay()."\n";
		}

		$lines = '';

		foreach ($range->toCidr() as $block)
		{
			$lines .= $directive.$block."\n";
		}

		return $lines;
	}


	/**
	 *	Remove the prefix-token ban file earlier versions wrote, and the temporary files their copy-then-delete publish left behind.
	 *
	 *	@return void
	 */
	private function removeLegacyFiles()
	{
		$names = array(
			eIPHandler::BAN_FILE_IP_NAME,
			eIPHandler::BAN_FILE_IP_NAME.'_tmp',
			eIPHandler::BAN_FILE_HTACCESS.'_tmp',
			eIPHandler::BAN_FILE_CSV_NAME.'_tmp',
		);

		foreach ($names as $name)
		{
			$file = $this->ourConfigDir.$name.eIPHandler::BAN_FILE_EXTENSION;

			if (file_exists($file))
			{
				unlink($file);
			}
		}
	}


	/**
	 *	Format date and time for export into a text file.
	 *
	 *	@param int $date - standard Unix time stamp
	 *
	 *	@return string. '0' if date is zero, else formatted in consistent way.
	 */
	private function dateFormat($date)
	{
		if ($date == 0) return '0';
		return eShims::strftime('%Y%m%d_%H%M%S',$date);
	}



	/**
	 *	Return string corresponding to a ban type
	 *	@param int  $banType - constant representing the ban type
	 *	@param bool $forMouseover - if true, its the (usually longer) explanatory string for a mouseover
	 *
	 *	@return string
	 */
	public function getBanTypeString($banType, $forMouseover = FALSE)
	{
		switch ($banType)
		{
			case eIPHandler::BAN_TYPE_LEGACY :	$listOffset = 0; break;
			case eIPHandler::BAN_TYPE_MANUAL :	$listOffset = 1; break;
			case eIPHandler::BAN_TYPE_FLOOD :	$listOffset = 2; break;
			case eIPHandler::BAN_TYPE_HITS :	$listOffset = 3; break;
			case eIPHandler::BAN_TYPE_LOGINS :	$listOffset = 4; break;
			case eIPHandler::BAN_TYPE_IMPORTED :	$listOffset = 5; break;
			case eIPHandler::BAN_TYPE_USER :	$listOffset = 6; break;
			case eIPHandler::BAN_TYPE_TEMPORARY :	$listOffset = 9; break;

			case eIPHandler::BAN_TYPE_WHITELIST :
				return BANLAN_120;		// Special case - may never occur
			case eIPHandler::BAN_TYPE_UNKNOWN :
			default :
				if (($banType > 0) && ($banType < 9))
				{
					$listOffset = $banType;			// BC conversions
				}
				else
				{
					$listOffset = 8;
				}
		}
		if ($forMouseover) return constant('BANLAN_11'.$listOffset);
		return constant('BANLAN_10'.$listOffset);
	}



	/**
	 *	Write a text file containing the ban messages related to each ban reason
	 */
	public function writeBanMessageFile()
	{
		$messages = e107::getPref('ban_messages');
		$content = "<?php\n; die();\n";

		foreach ($this->getValidReasonList() as $type)
		{
			$content .= '['.$type.']'.varset($messages[$type], '')."\n";
		}

		e107::writeFileAtomic($this->ourConfigDir.eIPHandler::BAN_FILE_ACTION_NAME.eIPHandler::BAN_FILE_EXTENSION, $content);
	}



	/**
	 *	Check whether the message file (containing responses to ban types) exists
	 *
	 *	@return boolean TRUE if exists, FALSE if doesn't exist
	 */
	public function doesMessageFileExist()
	{
		return is_readable($this->ourConfigDir.eIPHandler::BAN_FILE_ACTION_NAME.eIPHandler::BAN_FILE_EXTENSION);
	}



	/**
	 *	Get entries from the ban action log
	 *
	 *	@param int $start - offset into list (zero is first entry)
	 *	@param int $count - number of entries to return - zero is a special case
	 *	@param int $numEntry - filled in on return with the total number of entries in the log file
	 *
	 *	@return array of strings; each string is a single log entry, newest first.
	 *
	 *	Returns an empty array if an error occurs (or if no entries)
	 *	If $count is zero, all entries are returned, in ascending order.
	 */
	public function getLogEntries($start, $count, &$numEntry)
	{
		$ret = array();
		$numEntry = 0;
		$fileName = e_SYSTEM.eIPHandler::BAN_LOG_DIRECTORY.eIPHandler::BAN_FILE_LOG_NAME;
		if (!is_readable($fileName)) return $ret;

		$vals  = file($fileName);
		if ($vals === FALSE) return $ret;
		if (strpos($vals[0], '<?php') === 0)
		{
			unset($vals[0]);
		}
		if (strpos($vals[0], ';') === 0) unset($vals[0]);
		$numEntry = count($vals);
		if ($start > $numEntry) return $ret;		// Empty return if beyond the end
		if ($count == 0) return $vals;				// Special case - return the lot in ascending date order
		// Array is built up with newest last - but we want newest first. And we don't want to duplicate the array!
		if (($start + $count) > $numEntry) $count = $numEntry - $start;		// Last segment might not have enough entries
		$ret = array_slice($vals, -$start - $count, $count);
		return array_reverse($ret);
	}


	/**
	 *	Converts one of the strings returned in a getLogEntries string into an array of values
	 *
	 *	@param string $string - a text line, possibly including a 'newline' at the end
	 *
	 *	@return array of up to $count entries
	 *		['banDate'] - time/date stamp
	 *		['banIP'] - IP address involved
	 *		['banReason'] - Numeric reason code for entry
	 *		['banNotes'] = any text appended
	 */
	public function splitLogEntry($string)
	{
		$temp = explode(' ',$string, 4);
		while (count($temp) < 4) $temp[] = '';
		$ret['banDate'] = $temp[0];
		$ret['banIP'] = $temp[1];
		$ret['banReason'] = $temp[2];
		$ret['banNotes'] = str_replace("\n", '', $temp[3]);
		return $ret;
	}


	/**
	 *	Delete ban Log file
	 *
	 *	@return boolean TRUE on success, FALSE on failure
	 */
	public function deleteLogFile()
	{
		$fileName = e_SYSTEM.eIPHandler::BAN_LOG_DIRECTORY.eIPHandler::BAN_FILE_LOG_NAME;
		return unlink($fileName);
	}


	/**
	 *	Update expiry time for bans that were hit while in force.
	 *	Processes the entries in the 'ban retrigger' action file, and deletes the file. Each line carries the
	 *	banlist_id of the row that matched, since a stored range need not equal any single address. A line
	 *	carrying anything else came from a release that queued the address instead, and is discarded.
	 *
	 *	Needs to be called from a cron job, at least once per hour, and ideally every few minutes. Otherwise banned users who access
	 *	the site in the period since the last call to this routine may be able to get in because their ban has expired. (Unlikely to be
	 *	an issue in practice)
	 *
	 *	@return int number of bans updated
	 */
	public function banRetriggerAction()
	{
		$banIds = array();
		$fileName = $this->ourConfigDir.eIPHandler::BAN_FILE_RETRIGGER_NAME.eIPHandler::BAN_FILE_EXTENSION;
		if (!is_readable($fileName))
		{
			return 0;			// Nothing queued for retriggering
		}
		$entries = file($fileName);
		if (!is_array($entries))
		{
			return 0;			// Probably no retrigger actions
		}
		@unlink($fileName);				// Delete the action file now we've read it in.

		while (count($entries) > 0)
		{
			$line = array_shift($entries);
			$info = $this->splitLogEntry($line);
			if ($info['banReason'] < 0 && ctype_digit($info['banIP']))
			{
				$banIds[(int) $info['banIP']] = true;
			}
		}

		if (count($banIds) == 0) return 0;

		// Now run through the database updating times
		$numRet = 0;
		$pref['ban_durations'] = e107::getPref('ban_durations');
		$ourDb = e107::getDb();		// Should be able to use $sql, $sql2 at this point
		$writeDb = e107::getDb('sql2');

		foreach (array_keys($banIds) as $banId)
		{
			if ($ourDb->createQueryBuilder()->select('*')->from('banlist')->where('banlist_id', $banId)->execute() === 1)
			{
				if ($row = $ourDb->fetch())
				{
					if (empty($pref['ban_durations'][$row['banlist_bantype']]))
					{
						continue;
					}

					$dur = (int) $pref['ban_durations'][$row['banlist_bantype']];
					$writeDb->createQueryBuilder()->update('banlist')
						->setTyped('banlist_banexpires', time() + ($dur * 60 * 60), 'int')
						->where('banlist_id', (int) $row['banlist_id'])
						->execute();
					$numRet++;
				}
			}
		}
		if ($numRet)
		{
			$this->writeBanListFiles('ip');		// Just rewrite the ban list - the actual IP addresses won't have changed
		}
		return $numRet;
	}
}


