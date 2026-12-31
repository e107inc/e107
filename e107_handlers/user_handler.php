<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Handler - user-related functions
 *
*/


/**
 *
 *	@package     e107
 *	@subpackage	e107_handlers
 *
 *	USER HANDLER CLASS - manages login and various user functions
 *
 */



if (!defined('e107_INIT')) { exit; }

// Codes for `user_ban` field (not all used ATM)
define('USER_VALIDATED',0);
define('USER_BANNED',1);
define('USER_REGISTERED_NOT_VALIDATED',2);
define('USER_EMAIL_BOUNCED', 3);
define('USER_BOUNCED_RESET', 4);
define('USER_TEMPORARY_ACCOUNT', 5);


define('PASSWORD_E107_MD5',0);
define('PASSWORD_E107_SALT',1);
define('PASSWORD_E107_PHP', 3); // PHP Default - Using the bcrypt algorithm (default as of PHP 5.5.0).

define('PASSWORD_E107_ID','$E$');			// E107 salted


define('PASSWORD_INVALID', false);
define('PASSWORD_VALID',TRUE);
define ('PASSWORD_DEFAULT_TYPE',PASSWORD_E107_MD5);
//define ('PASSWORD_DEFAULT_TYPE',PASSWORD_E107_SALT);

// Required language file - if not loaded elsewhere, uncomment next line
e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_user.php');


/**
 *
 */
class UserHandler
{
	var $userVettingInfo = array();
	var $preferred = PASSWORD_DEFAULT_TYPE;			// Preferred password format
	var $passwordOpts = 0;							// Copy of pref
	var $passwordEmail = false;						// True if can use email address to log in
	private $otherFields = array();
	private $passwordAPI = false;

	public $otherFieldTypes = array();

	// Constructor
	public function __construct()
	{
		$pref = e107::getPref();
		e107::lan('core','user');

		if(function_exists('password_verify'))
		{
			$this->passwordAPI = true;
		}

/**
	Table of vetting methods for user data - lists every field whose value could be set manually.
	Valid 'vetMethod' values (use comma separated list for multiple vetting):
		0 - Null method
		1 - Check for duplicates
		2 - Check against $pref['signup_disallow_text']
		3 - Check email address against remote server, only if option enabled

	Index is the destination field name. If the source index name is different, specify 'srcName' in the array.

	Possible processing options:
		'dbClean'		- 'sanitising' method for final value:
							- 'toDB' - passes final value through $tp->toDB()
							- 'intval' - converts to an integer
							- 'image'  - checks image for size
							- 'avatar' - checks an image in the avatars directory
		'stripTags'		- strips HTML tags from the value (not an error if there are some)
		'minLength'		- minimum length (in utf-8 characters) for the string
		'maxLength'		- minimum length (in utf-8 characters) for the string
		'longTrim'		- if set, and the string exceeds maxLength, its trimmed
		'enablePref'	- value is processed only if the named $pref evaluates to true; otherwise any input is discarded without error
*/
	$this->userVettingInfo = array(
		'user_name' => array('niceName'=> LAN_USER_01, 'fieldType' => 'string', 'vetMethod' => '1,2', 'vetParam' => 'signup_disallow_text', 'srcName' => 'username', 'stripTags' => TRUE, 'stripChars' => '/&nbsp;|\#|\=|\$/', 'fixedBlock' => 'anonymous', 'minLength' => 2, 'maxLength' => varset($pref['displayname_maxlength'],15)),				// Display name
		//'user_loginname' => array('niceName'=> LAN_USER_02, 'fieldType' => 'string', 'vetMethod' => '1', 'vetParam' => '', 'srcName' => 'loginname', 'stripTags' => TRUE, 'stripChars' => '#[^a-z0-9_\.]#i', 'minLength' => 2, 'maxLength' => varset($pref['loginname_maxlength'],30)),			// User name
		'user_loginname' => array('niceName'=> LAN_USER_02, 'fieldType' => 'string', 'vetMethod' => '1', 'vetParam' => '', 'srcName' => 'loginname', 'stripTags' => TRUE, 'stripChars' => '#[^\p{L}\p{M}a-z0-9_\.]#ui', 'minLength' => 2, 'maxLength' => varset($pref['loginname_maxlength'],30)),			// User name
		'user_login' => array('niceName'=> LAN_USER_03, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'realname', 'dbClean' => 'toDB', 'stripTags' => TRUE, 'stripChars' => '#<|>#i'),				// Real name (no real vetting)
		'user_customtitle' => array('niceName'=> LAN_USER_04, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'customtitle', 'dbClean' => 'toDB', 'enablePref' => 'signup_option_customtitle', 'stripTags' => TRUE, 'stripChars' => '#<|>#i'),		// No real vetting
		'user_password' => array('niceName'=> LAN_PASSWORD, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'password1', 'dataType' => 2, 'minLength' => varset($pref['signup_pass_len'],1)),
		'user_sess' => array('niceName'=> LAN_USER_06, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'stripChars' => "#\"|'|(|)#", 'dbClean' => 'image', 'imagePath' => e_AVATAR_UPLOAD, 'maxHeight' => varset($pref['im_height'], 100), 'maxWidth' => varset($pref['im_width'], 120)),				// Photo
		'user_image' => array('niceName'=> LAN_USER_07, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'image', 'stripChars' => "#\"|'|(|)#", 'dbClean' => 'avatar'),	//, 'maxHeight' => varset($pref['im_height'], 100), 'maxWidth' => varset($pref['im_width'], 120) resized on-the-fly			// Avatar
		'user_email' => array('niceName'=> LAN_EMAIL, 'fieldType' => 'string', 'vetMethod' => '1,3', 'vetParam' => '', 'fieldOptional' => varset($pref['disable_emailcheck'],0), 'srcName' => 'email', 'dbClean' => 'toDB'),
		'user_signature' => array('niceName'=> LAN_USER_09, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'signature', 'dbClean' => 'toDB'),
		'user_hideemail' => array('niceName'=> LAN_USER_10, 'fieldType' => 'int', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'hideemail', 'dbClean' => 'intval'),
		'user_class' => array('niceName'=> LAN_USER_12, 'fieldType' => 'string', 'vetMethod' => '0', 'vetParam' => '', 'srcName' => 'class', 'dataType' => '1')
	);

	$this->otherFields = array(
			'user_join'			=> LAN_USER_14,
			'user_lastvisit'	=> LAN_USER_15,
			'user_currentvisit'	=> LAN_USER_16,
			'user_comments'		=> LAN_COMMENTS,
			'user_ip'			=> LAN_USER_18,
			'user_ban'			=> LAN_USER_19,
			'user_prefs'		=> LAN_USER_20,
			'user_visits'		=> LAN_USER_21,
			'user_admin'		=> LAN_USER_22,
			'user_perms'		=> LAN_USER_23,
			'user_pwchange'		=> LAN_USER_24
//			user_chats int(10) unsigned NOT NULL default '0',
			);

	$this->otherFieldTypes = array(
			'user_join'			=> 'int',
			'user_lastvisit'	=> 'int',
			'user_currentvisit'	=> 'int',
			'user_comments'		=> 'int',
			'user_ip'			=> 'string',
			'user_ban'			=> 'int',
			'user_prefs'		=> 'string',
			'user_visits'		=> 'int',
			'user_admin'		=> 'int',
			'user_perms'		=> 'string',
			'user_pwchange'		=> 'int'
			);

	  $this->passwordOpts = varset($pref['passwordEncoding'], 0);
	  $this->passwordEmail = varset($pref['allowEmailLogin'], false);

		switch ($this->passwordOpts)
		{
			case 3 :
				$this->preferred = PASSWORD_E107_PHP;
		        break;

			case 1 :
			case 2 :
				$this->preferred = PASSWORD_E107_SALT;
			break;

			case 0 :
			default :
				$this->preferred = PASSWORD_E107_MD5;
				$this->passwordOpts = 0;		// In case it got set to some stupid value
			break;
		}
	}


	/**
	 * Return the code for the current default password hash-type
	 * @return int
	 */
	public function getDefaultHashType()
	{
		return $this->preferred;
	}


	/**
	 * Returns true if PHP5.5+ password API is found, otherwise return false.
	 * @return bool
	 */
	public function passwordAPIExists()
	{
		return $this->passwordAPI;
	}


	/**
	 * Check if a user posted field is readonly (should not be user-editable).
	 * @param array|Traversable $posted values keyed by field name, or a list of field names
	 * @return bool true if the set names a readonly field, or cannot be checked against the list
	 */
	public function hasReadonlyField($posted)
	{
		$restricted = array_keys($this->otherFields);

		if(empty($restricted) || (!is_array($posted) && !($posted instanceof Traversable)))
		{
			return true;
		}

		foreach($posted as $k=>$v)
		{
			if(in_array($k, $restricted, true) || (is_int($k) && in_array($v, $restricted, true)))
			{
				return true;
			}
		}

		return false;

	}



	/**
	 * 	Given plaintext password and login name, generate password string to store in DB
	 *
	 *	@param string $password - plaintext password as entered by user
	 *	@param string $login_name - string used to log in (could actually be email address)
	 *	@param string $force empty| PASSWORD_E107_MD 5| PASSWORD_E107_SALT | PASSWORD_E107_PHP $force - if non-empty, forces a particular type of password
	 *
	 *	@return string|boolean - false if invalid emcoding method, else encoded password to store in DB
	 */
	public function HashPassword($password, $login_name='', $force=false)
	{
		if($force === false)
		{
			$force = $this->preferred;
		}

		if(($force == PASSWORD_E107_PHP) && $this->passwordAPI === false)
		{
			$force = PASSWORD_E107_SALT; // fallback.
		}

		switch ($force)
		{
			case PASSWORD_E107_MD5 :
				return md5($password);

			case PASSWORD_E107_SALT :
		        return PASSWORD_E107_ID.md5(md5($password).$login_name);
		        break;

			case PASSWORD_E107_PHP :
	            return password_hash($password, PASSWORD_DEFAULT);
		        break;
		}

		return false;

	}


	/**
	 *	Verify existing plaintext password against a stored hash value (which defines the encoding format and any 'salt')
	 *
	 *	@param string $password - plaintext password as entered by user
	 *	@param string $login_name - string used to log in (could actually be email address)
	 *	@param string $stored_hash - required value for password to match
	 *
	 *	@return string|bool PASSWORD_INVALID|PASSWORD_VALID|string
	 *		PASSWORD_INVALID if no match
	 *		PASSWORD_VALID if valid password
	 *		Return a new hash to store if valid password but non-preferred encoding
	 */
	public function CheckPassword($password, $login_name, $stored_hash)
	{
		$password = trim($password);

		if(empty($password))
		{
			return PASSWORD_INVALID;
		}

		$type = $this->getHashType($stored_hash);

		switch($type)
		{
			case PASSWORD_E107_MD5://  &&
				if (md5($password) !== $stored_hash) return PASSWORD_INVALID;
				if ($this->preferred == PASSWORD_E107_MD5 && ($this->passwordOpts <= 1)) return PASSWORD_VALID;
				return $this->HashPassword($password);		// Valid password, but non-preferred encoding; return the new hash
				break;

			case PASSWORD_E107_SALT:
				$hash = $this->HashPassword($password, $login_name, PASSWORD_E107_SALT);
				if ($hash === false) return PASSWORD_INVALID;
				return hash_equals((string) $stored_hash, $hash) ? PASSWORD_VALID : PASSWORD_INVALID;
				break;

			case PASSWORD_E107_PHP: // PHP 5.5+ Blowfish+
				if($this->passwordAPI === true && password_verify($password,$stored_hash))
				{
					return PASSWORD_VALID;
				}
				break;

		}

		return PASSWORD_INVALID;
	}


	/**
	 * If necessary, rehash the user password to the currently set algorythm and updated database. .
	 * @param array $user - user fields. required: user_id, user_loginname, user_password
	 * @param string $password - plain text password.
	 * @return bool|string returns new password hash on success or false.
	 */
	public function rehashPassword($user, $password)
	{
		$type = $this->getHashType($user['user_password']);

		if($type == $this->preferred || empty($user['user_id']) || empty($user['user_password']) || empty($user['user_loginname']))
		{
			return false;
		}

		$sql = e107::getDb();

		$newPasswordHash = $this->HashPassword($password, $user['user_loginname']);

		$updated = $sql->createQueryBuilder()
			->update('user')
			->set('user_password', $newPasswordHash)
			->where('user_id', (int) $user['user_id'])
			->limit(1)
			->execute();

		if($updated !== false)
		{
			return $newPasswordHash;
		}

		return false;

	}






	/**
	 * Detect Password Hash Algorythm type
	 * @param string $hash - Password hash to analyse
	 * @param string $mode - (optional) set to 'text' for a plain-text description.
	 * @return bool|int|array
	 */
	public function getHashType($hash, $mode='constant')
	{
		if(empty($hash))
		{
			return false;
		}

		$num = false;
		$name = '';

		if((strlen($hash) === 32))
		{
			$num = PASSWORD_E107_MD5;
			$name = 'md5';
		}
		elseif ((strlen($hash) === 35) && (strpos($hash, PASSWORD_E107_ID) === 0))
		{
			$num = PASSWORD_E107_SALT;
			$name = 'md5-salt';
		}
		elseif($this->passwordAPI)
		{
			$info = password_get_info($hash);
			if(!empty($info['algo']))
			{
				$num = PASSWORD_E107_PHP;
				$name = $info['algoName'];
			}
		}

		if($mode == 'array' && !empty($name))
		{
			return array($num,$name);
		}

		return $num;



	}


	/**
	 * Reset the user's password with an auto-generated string.
	 * @param $uid
	 * @param string $loginName (optional)
	 * @param array $options
	 * @return bool|string|array rawPassword
	 * @throws Exception when no CSPRNG is available. {@see e_random::int()}
	 */
	public function resetPassword($uid, $loginName='', $options=array())
	{
		if(empty($uid))
		{
			return false;
		}

		$rawPassword    = $this->generateRandomString(str_repeat('*', e_random::int(8, 12)));
		$hash           = $this->HashPassword($rawPassword, $loginName);

		$updated = e107::getDb()->createQueryBuilder()
			->update('user')
			->set('user_password', $hash)
			->where('user_id', (int) $uid)
			->limit(1)
			->execute();

		if($updated)
		{
			if(!empty($options['return']) && $options['return'] == 'array')
			{
				return array('password'=>$rawPassword, 'hash'=>$hash);
			}


			return $rawPassword;
		}


		return false;

	}



	/**
	 *	Verifies a standard response to a CHAP challenge
	 *
	 *	@param string $challenge - the string sent to the user
	 *	@param string $response - the response returned by the user
	 *	@param string $login_name - user's login name
	 *	@param string $stored_hash - password hash as stored in DB
	 *
	 *	@return bool|string
	 *	@deprecated v2.3.13 CHAP login is discontinued (issue #6653) and core no longer calls this. Check the password as
	 *	            typed with {@see UserHandler::CheckPassword()} instead.
	 */
	public function CheckCHAP($challenge, $response, $login_name, $stored_hash )
	{
		if (!is_string($challenge) || strlen($challenge) != 40) return PASSWORD_INVALID;
		if (!is_string($response) || strlen($response) != 32) return PASSWORD_INVALID;
		$valid_ret = PASSWORD_VALID;
		if (strlen($stored_hash) == 32)
		{	// Its simple md5 password storage
			$stored_hash = PASSWORD_E107_ID.md5($stored_hash.$login_name);			// Convert to the salted format always used by CHAP
			if ($this->passwordOpts != PASSWORD_E107_MD5) $valid_ret = $stored_hash;
		}
		$testval = md5(substr($stored_hash,strlen(PASSWORD_E107_ID)).$challenge);
		if (hash_equals($testval, $response)) return $valid_ret;
		return PASSWORD_INVALID;
	}



	/**
	 *	Checks whether a member has to enter their current password to change a field of their account.
	 *
	 *	@param string $fieldName - name of field being changed
	 *
	 *	@return bool TRUE if the current password is required, false otherwise
	 */
	public function isPasswordRequired($fieldName)
	{
		return in_array($fieldName, array('user_password', 'user_loginname', 'user_email'), true);
	}



	/**
	 *	Determines whether its necessary to store a separate password for email address validation
	 *
	 *	@return bool TRUE if separate password
	 */
	public function needEmailPassword()
	{
		if ($this->preferred == PASSWORD_E107_MD5) return false;
		if ($this->passwordEmail) return TRUE;
		return false;
	}

	/**
	 * @param $userjoined
	 * @return bool
	 */
	public function newUserExpired($userjoined)
	{
		$new_user_period = (int) e107::getPref('user_new_period', 0);

		if(empty($new_user_period))
		{
			return true;
		}

		$userjoined = (int) $userjoined;

		return (time() > ($userjoined + ( $new_user_period)*86400));

	}




	/**
	 *	Checks whether the password value can be converted to the current default
	 *
	 *	@param string $password - hashed password
	 *	@return bool TRUE if conversion possible, false if not possible, or not needed.
	 */
	public function canConvert($password)
	{
		if ($this->preferred == PASSWORD_E107_MD5) return false;
		if (strlen($password) == 32) return TRUE;		// Can convert from md5 to salted
		return false;
	}



	/**
	 *	Given md5-encoded password and login name, generate password string to store in DB
	 *
	 *	@param string $password - MD5-hashed password
	 *	@param string $login_name - user's login name
	 *
	 *	@return string hashed password to store in DB, converted as necessary
	 */
	public function ConvertPassword($password, $login_name)
	{
		if ($this->canConvert($password) === false) return $password;
		return PASSWORD_E107_ID.md5($password.$login_name);
	}



	/**
	 *	Generates a random user login name according to some pattern.
	 *	Checked for uniqueness.
	 *
	 *	@param string $pattern - defines the format of the username
	 *	@param int $seed - may be used with the random pattern generator
	 *
	 *	@return string a user login name, guaranteed unique in the database.
	 */
	public function generateUserLogin($pattern, $seed='')
	{
		$ul_sql = new db;
		if (strlen($pattern) < 6) $pattern = '##....';
		do
		{
			$newname = $this->generateRandomString($pattern, $seed);
		} while ($ul_sql->createQueryBuilder()->from('user')->where('user_loginname', $newname)->count());
		return $newname;
	}



	/**
	 *	Generates a random string - for user login name, password etc, according to some pattern.
	 *	@param string $pattern - defines the output format:
	 *		# - an alpha character
	 *		. - a numeric character
	 *		* - an alphanumeric character
	 *      ! - symbol character
	 *      ? - alpha, numeric or symbol character.
	 *		^ - next character from seed
	 *		alphanumerics are included 'as is'
	 *	@param int $seed - may be used with the random pattern generator
	 *
	 *	@return string - the required random string
	 *	@throws Exception when no CSPRNG is available. {@see e_random::int()}
	 */
	public function generateRandomString($pattern='', $seed = '')
	{
		if (empty($pattern))
		{
			$pattern = '##....';
		}

		$newname = '';

		// Create alpha [A-Z][a-z]
		$alpha = 'AaBbCcDdEeFfGgHhIiJjKkLMmNnPpQqRrSsTtUuVvWwXxYyZz'; // O, o and l removed to avoid possible confusion with numbers.
		$alphaLength = strlen($alpha) - 1;

		// Create digit [0-9]
		$digit = '0123456789';
		$digitLength = strlen($digit) - 1;

		// Create alpha numeric [A-Z][a-z]
		$alphaNum = $alpha.$digit.chr(45).chr(95); // add support for - and _
		$alphaNumLength = strlen($alphaNum) - 1;

		$symbols = "~!@#$%^*-+?;:"; // avoid < > and quotes.
		$symbolsLength = strlen($symbols) - 1;

		$alphaNumSymbol = $alphaNum.$symbols;
		$alphaNumSymbolLength =  strlen($alphaNumSymbol) - 1;

		// Next character of seed (if used)
		$seed_ptr = 0;
		for ($i = 0, $patternLength = strlen($pattern); $i < $patternLength; $i++)
		{
			$c = $pattern[$i];
			switch ($c)
			{
				// Symbols only.
				case '!':
					$t = e_random::int(0, $symbolsLength);
					$newname .= $symbols[$t];
					break;

				// Alphanumeric + Symbols (most secure)
				case '?':
					$t = e_random::int(0, $alphaNumSymbolLength);
					$newname .= $alphaNumSymbol[$t];
					break;

				case '#' :
					$t = e_random::int(0, $alphaLength);
					$newname .= $alpha[$t];
					break;

				// Numeric only - [0-9]
				case '.' :
					$t = e_random::int(0, $digitLength);
					$newname .= $digit[$t];
					break;

				// Alphanumeric
				case '*' :
					$t = e_random::int(0, $alphaNumLength);
					$newname .= $alphaNum[$t];
					break;

				// Next character from seed
				case '^' :
					if ($seed_ptr < strlen($seed))
					{
						$newname .= $seed[$seed_ptr];
						$seed_ptr++;
					}
					break;

				// (else just ignore other characters in pattern)
				default :
					if (strrpos($alphaNum, $c) !== false)
					{
						$newname .= $c;
					}
			}
		}
		return $newname;
	}



	/**
	 *	Split up an email address to check for banned domains.
	 *	@param string $email - email address to process
	 *	@param string $fieldname - name of field being searched in DB
	 *
	 *	@return bool|string false if invalid address. Otherwise returns a set of values to check
	 *	Moved to IPHandler
	 */
	 /*
	public function make_email_query($email, $fieldname = 'banlist_ip')
	{
		return e107::getIPHandler()->makeEmailQuery($v, $fieldname);		// Valid 'stub' if required

		$tp = e107::getParser();
		$tmp = strtolower($tp -> toDB(trim(substr($email, strrpos($email, "@")+1))));	// Pull out the domain name
		if ($tmp == '') return false;
		if (strpos($tmp,'.') === false) return false;
		$em = array_reverse(explode('.',$tmp));
		$line = '';
		$out = array($fieldname."='*@{$tmp}'");		// First element looks for domain as email address
		foreach ($em as $e)
		{
			$line = '.'.$e.$line;
			$out[] = '`'.$fieldname."`='*{$line}'";
		}
		return implode(' OR ',$out);
	}
	*/



	/**
	 *	Create user cookie
	 *
	 *	Regenerates the session id first, so anything holding the old one has to
	 *	read it again. {@see e_session::regenerateId()} The token ends with the
	 *	handle of the session's record among the account's sessions, {@see \e107\User\AccountSessions}.
	 *
	 *	@param array $lode - user information from DB - 'user_id' and 'user_password' required
	 *	@param bool $autologin - ignored since v2.3.12; 'Remember Me' is discontinued
	 *
	 *	@return void|true
	 */
	public function makeUserCookie($lode,$autologin = false)
	{
		if(e107::isCli())
		{
			return true;
		}

		e107::getSession()->regenerateId();

		$key = e107::getPref('cookie_name');
		$previous = \e107\User\SignInToken::parse(isset($_SESSION[$key]) ? $_SESSION[$key] : '');
		$token = new \e107\User\SignInToken($lode['user_id'], md5($lode['user_password']));

		$_SESSION[$key] = (string) $token->withHandle($this->recordSignIn($previous, $token, isset($lode['user_name']) ? $lode['user_name'] : ''));
	}

	/**
	 * Keeps the record of a session that signs in again or changes its password, and begins one for any other sign-in.
	 *
	 * @param \e107\User\SignInToken $previous what the session held, empty for a guest
	 * @param \e107\User\SignInToken $token the sign-in
	 * @param string $userName for the rolling log
	 * @return string the handle of the session's record, '' when none could be stored
	 */
	private function recordSignIn(\e107\User\SignInToken $previous, \e107\User\SignInToken $token, $userName)
	{
		$sessions = e107::getSession()->getAccountSessions();
		$accountId = $token->accountId();
		$handle = $previous->accountId() === $accountId ? $previous->handle() : '';

		if('' === $handle && '' !== $previous->handle())
		{
			$sessions->end($previous->accountId(), $previous->handle());
		}

		if('' !== $handle && $previous->passwordDigest() !== $token->passwordDigest())
		{
			$sessions->endOthers($accountId, $handle);

			return $handle;
		}

		if('' === $handle)
		{
			$sessions->collect();
		}

		if(e107::getPref('disallowMultiLogin'))
		{
			$this->noteEndedSessions($accountId, $userName, $sessions->endOthers($accountId, $handle));
		}

		return '' === $handle ? $sessions->begin($accountId) : $handle;
	}

	/**
	 * @param int $accountId
	 * @param string $userName
	 * @param \e107\User\AccountSession[] $ended
	 * @return void
	 */
	private function noteEndedSessions($accountId, $userName, array $ended)
	{
		if(array() === $ended)
		{
			return;
		}

		$addresses = array_map(function (\e107\User\AccountSession $session) { return e107::getIPHandler()->ipDecode($session->ip()); }, $ended);

		e107::getLog()->addEvent(4, __METHOD__, 'LOGIN', 'LAN_ROLL_LOG_07', 'Dropped existing user session: #'.$accountId.' '.$userName.' ('.implode(', ', $addresses).')', false, LOG_TO_ROLLING);
	}


	/**
	 *	Generate an array of all the basic classes a user belongs to
	 *
	 *	Note that the passed data may relate to the currently logged in user, or if an admin is logged in, to a different user
	 *
	 *	@param array $userData - user's data record - must include the 'user_class' element
	 *	@param boolean $asArray if TRUE, returns results in an array; else as a comma-separated string
	 *	@param boolean $incInherited if TRUE, includes inherited classes
	 *	@param boolean $fromAdmin - if TRUE, adds e_UC_ADMIN and e_UC_MAINADMIN in if current user's entitlement permits
	 *
	 *	@return array|string of userclass information according to $asArray
	 */
	public function addCommonClasses($userData, $asArray = false, $incInherited = false, $fromAdmin = false)
	{
		if ($incInherited)
		{
			$classList = e107::getUserClass()->get_all_user_classes($userData['user_class']);
		}
		else
		{
			if (!empty($userData['user_class'])) $classList = explode(',',$userData['user_class']);
		}
		foreach (array(e_UC_MEMBER, e_UC_READONLY, e_UC_PUBLIC) as $c)
		{
			if (!in_array($c, vartrue($classList, array())))
			{
				$classList[] = $c;
			}
		}
		if (((varset($userData['user_admin'],0) == 1) && strlen($userData['user_perms'])) || ($fromAdmin && ADMIN))
		{
			$classList[] = e_UC_ADMIN;
			if ((strpos($userData['user_perms'],'0') === 0) || getperms('0'))
			{
				$classList[] = e_UC_MAINADMIN;
			}
		}
		if ($asArray) return $classList;
		return implode(',',$classList);
	}


	/**
	 * Return an array of descriptive names for each field in the user DB.
	 * @param bool $all if false, just returns modifiable fields. Else returns all
	 * @return array - key is field name, value is 'nice name' (descriptive name)
	 */
	public function getNiceNames($all = false)
	{
//		$ret = array('user_id' => LAN_USER_13);
		foreach ($this->userVettingInfo as $k => $v)
		{
			$ret[$k] = $v['niceName'];
		}
		if ($all)
		{
			$ret = array_merge($ret, $this->otherFields);
		}
		return $ret;
	}
//===================================================
//			User Field validation
//===================================================

/*	$_POST field names:

	DB				signup			usersettings	quick add		function
  ------------------------------------------------------------------------------
  user_id 			-				user_id			-				Unique user ID
  user_name 		name$			username		username		Display name
  user_loginname	loginname		loginname 		loginname		User name (login name)
  user_customtitle 	-				customtitle		-				Custom title
  user_password 	password1		password1		password1		Password (prior to encoding)
					password2		password2		password1		(Check password field)
  user_sess 						*				-				Photo (file on server)
  user_email		email			email			email			Email address
					email_confirm
  user_signature 	signature		signature		-				User signature
  user_image		image			image*			-				Avatar (may be external URL or file on server)
  user_hideemail	hideemail		hideemail		-				Flag to hide user's email address
  user_login		realname		realname		realname		User Real name
  user_class		class			class			userclass		User class (array on form)

user_loginname may be auto-generated
* avatar (user_image) and photo (user_sess) may be uploaded files
$changed to match the majority vote

Following fields auto-filled in code as required:
  user_join
  user_lastvisit
  user_currentvisit
  user_chats
  user_comments
  user_forums
  user_ip
  user_ban
  user_prefs
  user_viewed
  user_visits
  user_admin
  user_perms
  user_pwchange

*/


	/**
	 *	Function does validation specific to user data. Updates the $targetData array as appropriate.
	 *
	 *	@param array $targetData - user data generated from earlier vetting stages - only the data in $targetData['data'] is checked
	 *
	 *	@return bool TRUE if nothing updated; false if errors found
	 */
	public function userValidation(&$targetData)
	{
		$u_sql = e107::getDb('u');
		$ret = TRUE;
		$errMsg = '';
		if (isset($targetData['data']['user_email']))
		{
			$v = trim($targetData['data']['user_email']);		// Always check email address if its entered
			if ($v == '')
			{
				if (!e107::getPref('disable_emailcheck'))
				{
					$errMsg = ERR_MISSING_VALUE;
				}
			}
			elseif (!check_email($v))
			{
				$errMsg = ERR_INVALID_EMAIL;
			}
			elseif ($u_sql->createQueryBuilder()->from('user')->where('user_email', filter_var($v, FILTER_SANITIZE_EMAIL))->where('user_ban', 1)->count() > 0)
			{
				$errMsg = ERR_BANNED_USER;
			}
			else
			{	// See if email address banned
				$wc = e107::getIPHandler()->makeEmailQuery($v);		// Generate the query for the ban list
				if (($wc === false) || ($v !== deftrue('USEREMAIL') && !e107::getIPHandler()->checkBan($wc, false, TRUE)))
				{
//					echo "Email banned<br />";
					$errMsg = ERR_BANNED_EMAIL;
				}
			}
			if ($errMsg)
			{
				unset($targetData['data']['user_email']);			// Remove the valid entry
			}
		}
		else
		{
			if (!isset($targetData['errors']['user_email']) && !e107::getPref('disable_emailcheck'))
			{	// We may have already picked up an error on the email address - or it may be allowed to be empty
				$errMsg = ERR_MISSING_VALUE;
			}
		}
		if ($errMsg)
		{	// Update the error
			$targetData['errors']['user_email'] = $errMsg;
			$targetData['failed']['user_email'] = $v;
			$ret = false;
		}
		return $ret;
	}


	/**
	 * Whether the current user's settings form offers a display name: to the members displayname_class covers, or to everybody where people sign in by email address alone.
	 *
	 * @return bool
	 */
	public function mayChooseDisplayName()
	{
		return check_class(e107::getPref('displayname_class')) || (int) e107::getPref('allowEmailLogin') === 1;
	}


	/**
	 * Whether signature_access lets the current user have a signature.
	 *
	 * @return bool
	 */
	public function maySetSignature()
	{
		return check_class(e107::getPref('signature_access', e_UC_PUBLIC));
	}


	/**
	 * Whether signup offers a signature: signup_option_signature is on, and signature_access covers a new member's classes.
	 *
	 * @return bool
	 */
	public function maySetSignatureAtSignup()
	{
		$uc = e107::getUserClass();
		$classes = $uc->get_all_user_classes(e_UC_PUBLIC.','.e_UC_MEMBER.','.$uc->classesTakingMembers(e107::getPref('initial_user_classes')));

		return (bool) e107::getPref('signup_option_signature') && check_class(e107::getPref('signature_access', e_UC_PUBLIC), $classes);
	}



	/**
	 *	Given an array of user data intended to be written to the DB, adds empty strings (or other default value) for any field which doesn't have a default in the SQL definition.
	 *	(Avoids problems with MySQL in STRICT mode.).
	 *
	 *	@param array $userInfo - user data destined for the database
	 *
	 *	@return bool TRUE if additions made, false if no change.
	 *
	 *	@todo - may be unnecessary with auto-generation of _NOTNULL array in db handler
	 */
	public function addNonDefaulted(&$userInfo)
	{
//		$nonDefaulted = array('user_signature' => '', 'user_prefs' => '', 'user_class' => '', 'user_perms' => '');
		$nonDefaulted = array('user_signature' => '', 'user_prefs' => '', 'user_class' => '', 'user_perms' => '', 'user_realm' => '');	// Delete when McFly finished
		$ret = false;
		foreach ($nonDefaulted as $k => $v)
		{
			if (!isset($userInfo[$k]))
			{
				$userInfo[$k] = $v;
				$ret = TRUE;
			}
		}
		return $ret;
	}


	/**
	 * Whether an account is closed to its owner: deleted by the owner, or set to Deleted in the list of users.
	 *
	 * The status Deleted never closes the last main administrator who can sign in.
	 *
	 * @param array $user a row of the user table
	 * @param e_db $sql
	 * @return bool
	 */
	public static function isClosedAccount($user, $sql)
	{
		$status = (int) varset($user['user_ban']);

		return $status === USER_TEMPORARY_ACCOUNT || ($status === USER_BOUNCED_RESET && !self::isLastMainAdmin($user, $sql));
	}


	/**
	 * @param array $user a row of the user table
	 * @param e_db $sql
	 * @return bool whether no other main administrator can sign in
	 */
	private static function isLastMainAdmin($user, $sql)
	{
		if(empty($user['user_admin']) || !e_userperms::simulateHasAdminPerms('0', varset($user['user_perms'], '')))
		{
			return false;
		}

		return !$sql->createQueryBuilder()->from('user')
			->where('user_admin', 1)
			->where(function($perms) { $perms->where('user_perms', '0')->orWhere('user_perms', 'LIKE', '0.%'); })
			->whereIn('user_ban', array(USER_VALIDATED, USER_EMAIL_BOUNCED))
			->where('user_id', '!=', (int) varset($user['user_id']))
			->count();
	}


	/**
	 *	Delete time-expired partial registrations from the user DB, clean up user_extended table
	 *
	 *	@param bool $force - set TRUE to force check of user_extended table
	 *
	 *	@return int number of user records deleted
	 */
	public function deleteExpired($force = false)
	{
		$pref = e107::getPref();
		$sql = e107::getDb();

		$temp1 = 0;
		if (isset($pref['del_unv']) && $pref['del_unv'] && intval($pref['user_reg_veri']) != 2)
		{
			$threshold= intval(time() - ($pref['del_unv'] * 60));
			$temp1 = $sql->createQueryBuilder()
				->delete('user')
				->where('user_ban', 2)
				->where('user_join', '<', $threshold)
				->execute();
			if($temp1 > 0)
			{
				$force = true;
			}
		}

		if ($force) // Remove 'orphaned' extended user field records
		{
			// Boundary: builder delete() is single-table and cannot express a multi-table DELETE ... LEFT JOIN, so this stays on the sanctioned bound execute() (SQL fully static, no values, static identifiers - injection-proof).
			$sql->execute("DELETE `#user_extended` FROM `#user_extended` LEFT JOIN `#user` ON `#user_extended`.`user_extended_id` = `#user`.`user_id`
					WHERE `#user`.`user_id` IS NULL");
		}

		return $temp1;
	}



	/**
	 *	Called to update initial user classes, probationary user class etc after various user events
	 *
	 *	@param array $user - user data. 'user_class' must be present
	 *	@param string $event = userall|userfull|userpartial - defines event
	 *
	 *	@return string|false the class list to store, or false when the event adds none; $user is not changed
	 */
	public function userClassUpdate($user, $event='userfull')
	{
		$pref = e107::getPref();
		$tp = e107::getParser();

		$initClassStage = isset($pref['init_class_stage']) ? intval($pref['init_class_stage']) : 0;
		$initClasses = array();
		$doClasses = false;
		$doProbation = false;
		$ret = false;

		switch($event)
		{
			case 'userall':
				$doClasses = true;
				$doProbation = true;
				break;
			case 'userfull':
				if(!$pref['user_reg_veri'] || ($initClassStage == 2))
				{
					$doClasses = true;
				}
				$doProbation = true;
				break;
			case 'userpartial' :
				if($initClassStage === 1)
				{
					// Set initial classes if to be done on partial signup, or if selected to add them now
					$doClasses = true;
				}
				$doProbation = true;
				break;
		}

		if($doClasses)
		{
			if(isset($pref['initial_user_classes']))   // Any initial user classes to be set at some stage
			{
				$initClasses = e107::getUserClass()->classesTakingMembers(explode(',', $pref['initial_user_classes']));
			}

			if($doProbation && (varset($pref['user_new_period'], 0) > 0))
			{
				$initClasses[] = e_UC_NEWUSER;        // Probationary user class
			}

			if(count($initClasses))
			{    // Update the user classes
				if($user['user_class'])
				{
					$initClasses = array_unique(array_merge($initClasses, explode(',', $user['user_class'])));
				}
				$user['user_class'] = $tp->toDB(implode(',', $initClasses));
				//$ret = TRUE;
				$ret = $user['user_class'];
			}
		}

		return $ret;
	}



	/**
	 * Updates user status, primarily the user_ban field, to reflect outside events
	 *
	 * A bounce changes only a validated account; one with any other status, a ban included, keeps its status and address.
	 *
	 * @param string $action - 'ban', 'bounce'
	 * @param int $uid - internal user ID, zero if not known
	 * @param string $emailAddress - email address (optional)
	 *
	 * @return boolean | string - false if user found, error message if not
	 */
	public function userStatusUpdate($action, $uid, $emailAddress = '')
	{
		$db = e107::getDb('user');
		$error = false;				// Assume no error to start with
		$uid = intval($uid);		// Precautionary - should have already been done
		$replaces = null;
		switch ($action)
		{
			case 'ban' :
				$newVal = USER_BANNED;
				$logEvent = USER_AUDIT_BANNED;
				break;
			case 'bounce' :
				$newVal = USER_EMAIL_BOUNCED;
				$logEvent = USER_AUDIT_MAIL_BOUNCE;
				$replaces = array(USER_VALIDATED);
				break;
			case 'reset' :
				$newVal = USER_BOUNCED_RESET;
				$logEvent = USER_AUDIT_BOUNCE_RESET;
				break;
			case 'temp' :
				$newVal = USER_TEMPORARY_ACCOUNT;
				$logEvent = USER_AUDIT_TEMP_ACCOUNT;
				break;
			default :
				return 'Invalid action: '.$action;
		}
		$qb = $db->createQueryBuilder()->select('user_id', 'user_email', 'user_ban', 'user_loginname')->from('user');
		if ($uid) { $qb->where('user_id', (int) $uid); }
		if ($emailAddress) { $qb->orWhere('user_email', $emailAddress); }
		if (false === $qb->limit(1)->execute())
		{
			$error = 'User not found: '.$uid.'/'.$emailAddress;
		}
		else
		{
			$row = $db->fetch();
			if ($uid && ($uid != $row['user_id']))
			{
				$error = 'UID mismatch: '.$uid.'/'.$row['user_id'];
			}
			elseif ($emailAddress && ($emailAddress != $row['user_email']))
			{
				$error = 'User email mismatch: '.$emailAddress.'/'.$row['user_email'];
			}
			else
			{	// Valid user!
				$update = $db->createQueryBuilder()
					->update('user')
					->set('user_ban', $newVal)
					->set('user_email', '')
					->where('user_id', (int) $row['user_id'])
					->where('user_ban', '!=', $newVal);

				if ($replaces !== null)
				{
					$update->whereIn('user_ban', $replaces);
				}

				if ($update->limit(1)->execute())
				{
					// Add to user audit log		TODO: Should we log to admin log as well?
					$adminLog = e107::getLog();
					$adminLog->user_audit($logEvent, array('user_ban' => $newVal, 'user_email' => $row['user_email']), $row['user_id'], $row['user_loginname']);
				}
			}
		}
		return $error;
	}
}

/**
 * Social login provider
 */
class e_user_provider
{
	/**
	 * @var string
	 */
	protected $_provider;

	/**
	 * Hybridauth adapter
	 *
	 * @var \Hybridauth\Adapter\AdapterInterface|null
	 */
	public $adapter;

	/**
	 * Hybridauth object
	 *
	 * @var Hybridauth\Hybridauth|null null until {@see e_user_provider::getHybridauth()} first needs it
	 */
	protected $hybridauth;
	protected $_config = array();
	/**
	 * @var social_login_config|null
	 */
	protected $social_login_config_manager = null;

	/**
	 * @var string[] provider options only code may set, left out of the stored settings and the settings form
	 */
	private static $codeOnlyOptions = array(
		'adapter', 'debug_mode', 'debug_file', 'curl_options', 'tokens',
		'callback', 'endpoints', 'authorize_url_parameters',
	);

	/**
	 * Create a new Hybridauth-backed social login provider
	 *
	 * This constructor suppresses exceptions due to client usages not handling exceptions and instead sends error
	 * messages to logged in admins. To check if a Hybridauth configuration is valid, use
	 * {@link e107::getUserProvider()} with the provider name while logged in as an admin.
	 *
	 * @param string|null $provider            The name of the provider to use
	 * @param array       $config              An override Hybridauth configuration that takes precedence over the
	 *                                         database Hybridauth configuration for this provider. Leave blank to use
	 *                                         the database configuration.
	 * @param bool        $suppress_exceptions Set to false to propagate Hybridauth exceptions
	 * @throws \Hybridauth\Exception\UnexpectedValueException if the provider is disabled
	 * @throws \Hybridauth\Exception\InvalidArgumentException if the provider configuration validation failed
	 */
	public function __construct($provider = null, $config = array(), $suppress_exceptions = true)
	{
		// social is a non-core plugin and may not be installed. Bail out cleanly
		// before the include so it doesn't attempt (and log, despite the leading @)
		// a failed-to-open-stream warning on every instantiation. See e107inc/e107#5683.
		if (!e107::isInstalled('social')) return;
		if (!is_readable(e_PLUGIN . "social/includes/social_login_config.php")) return;

		@include_once(e_PLUGIN . "social/includes/social_login_config.php");
		if (!class_exists('social_login_config')) return;

		$this->social_login_config_manager = new social_login_config(e107::getConfig());

		if (!empty($config))
		{
			$this->_config = $config;
		}

		try
		{
			$this->setProvider($provider);

			$providerId = $this->getProvider();
			if ($providerId && $this->getHybridauth()->isConnectedWith($providerId))
			{
				$this->adapter = $this->getHybridauth()->getAdapter($providerId);
			}
		}
		catch (\Hybridauth\Exception\InvalidArgumentException $e)
		{
			if (!$suppress_exceptions) throw $e;
		}
		catch (\Hybridauth\Exception\UnexpectedValueException $e)
		{
			if (!$suppress_exceptions) throw $e;
		}
	}

	/**
	 * @throws \Hybridauth\Exception\InvalidArgumentException
	 */
	private function respawnHybridauth()
	{
		$this->hybridauth = new Hybridauth\Hybridauth($this->getConfig(), null, new \e107\SocialLogin\SessionStorage());
	}

	/**
	 * @return Hybridauth\Hybridauth built from {@see e_user_provider::getConfig()} on first use
	 * @throws \Hybridauth\Exception\InvalidArgumentException
	 */
	private function getHybridauth()
	{
		if ($this->hybridauth === null)
		{
			$this->respawnHybridauth();
		}

		return $this->hybridauth;
	}

	/**
	 * @param $provider
	 * @return void
	 */
	public function setProvider($provider)
	{
		$this->_provider = $provider;
	}

	/**
	 * @param $url
	 * @return void
	 * @throws \Hybridauth\Exception\InvalidArgumentException
	 */
	public function setBackUrl($url)
	{
		# system/xup/login by default
		$this->_config = array_merge($this->getConfig(), array('callback' => $this->generateCallbackUrl($url)));
		$this->respawnHybridauth();
	}

	/**
	 * @return string
	 */
	public function getProvider()
	{
		// $this->log(__CLASS__, __METHOD__, __LINE__);
		return $this->_provider;
	}

	/**
	 * @return array
	 */
	public function getConfig()
	{
		if (empty($this->_config) && $this->social_login_config_manager !== null)
		{
			$this->_config = array(
				"callback"   => $this->generateCallbackUrl(),
				"providers"  => $this->storedProviderConfigs(),
				"debug_mode" => 'error',
				"debug_file" => e_LOG . "hybridAuth.log"
			);
		}

		return $this->_config;
	}

	/**
	 * @return array {@see social_login_config::getSupportedConfiguredProviderConfigs()} without the options only code may choose, or a key file outside the server's own files, and with requests kept to the web
	 */
	private function storedProviderConfigs()
	{
		$codeOnlyOptions = array_flip(self::$codeOnlyOptions);
		$providerConfigs = $this->social_login_config_manager->getSupportedConfiguredProviderConfigs();

		foreach ($providerConfigs as $providerName => $providerConfig)
		{
			if (!is_array($providerConfig))
			{
				continue;
			}

			$providerConfig = array_diff_key($providerConfig, $codeOnlyOptions);

			if (isset($providerConfig['keys']['key_file']) && is_string($providerConfig['keys']['key_file'])
				&& strpos($providerConfig['keys']['key_file'], '://') !== false)
			{
				unset($providerConfig['keys']['key_file']);
			}

			$providerConfig['curl_options'] = e_file::webOnlyCurlOptions();
			$providerConfigs[$providerName] = $providerConfig;
		}

		return $providerConfigs;
	}

	/**
	 * @return \Hybridauth\User\Profile|null
	 */
	public function getUserProfile()
	{
		if ($this->adapter)
		{
			try
			{
				return $this->adapter->getUserProfile();
			}
			catch (\Hybridauth\Exception\Exception $e)
			{
				return null;
			}
		}
		return null;
	}

	/**
	 * @return string|null
	 */
	public function userId()
	{
		if ($profile = $this->getUserProfile())
		{
			return $this->getProvider() . '_' . $profile->identifier;
		}
		return null;
	}

	/**
	 * Get the social login providers for which we have adapters
	 *
	 * Despite this being a static method, it memoizes (caches) the slow reflection code in the {@link e107} registry
	 * after the first run, so subsequent calls to this method are fast.
	 *
	 * @return string[] String list of supported providers. Empty if Hybridauth is broken.
	 */
	public static function getSupportedProviders()
	{
		$regId = 'core/e107/user/provider';

		if($cached = e107::getRegistry($regId))
		{
			return $cached;
		}

		$providers = [];

		try
		{
			$reflector = new ReflectionClass('Hybridauth\Hybridauth');
		}
		catch (ReflectionException $e)
		{
			return $providers;
		}
		$hybridauth_path = $reflector->getFileName();
		$hybridauth_providers_path = dirname($hybridauth_path) . "/Provider/";
		$fs_iterator = new FilesystemIterator($hybridauth_providers_path);
		foreach ($fs_iterator as $file)
		{
			if (!$file->isFile()) continue;

			$provider_source_code = file_get_contents($file);
			$provider_source_tokens = token_get_all($provider_source_code);
			for ($token_index = 0; isset($provider_source_tokens[$token_index]); $token_index++)
			{
				if (!isset($provider_source_tokens[$token_index][0])) continue;

				if (T_CLASS === $provider_source_tokens[$token_index][0])
				{
					$token_index += 2;
					$providers[] = $provider_source_tokens[$token_index][1];
				}
			}
		}

		sort($providers);

		e107::setRegistry($regId, $providers);

		return $providers;
	}

	/**
	 * Get the type of provider from a provider name
	 * @param $providerName string Name of the supported social login provider
	 * @return string|bool "OAuth1", "OAuth2", or "OpenID". If false, the provider name is invalid.
	 *                     Other values are technically possible but not supported.
	 */
	public static function getTypeOf($providerName)
	{
		$class_name = "Hybridauth\Provider\\{$providerName}";
		$parent_class = eShims::get_parent_class($class_name);
		if (!$parent_class) return false;

		$parent_class_split = explode("\\", eShims::get_parent_class($class_name));
		$type = end($parent_class_split);
		if ($type == "AbstractAdapter") return $providerName;
		if (!in_array($type, ['OAuth1', 'OAuth2', 'OpenID'])) return self::getTypeOf($type);
		return $type;
	}

	/**
	 * Get standard and supplementary fields of the specified provider
	 * @param $providerName string Name of the supported social login provider
	 * @return array Multidimensional associative array where the keys are the known field names and the values are a
	 *               description of what their key is for.  Keys can be nested in parent keys.  Parent keys will not
	 *               have a description of the key.  All fields take a string value.  Return will be empty if the
	 *               specified provider does not have any known fields.
	 */
	public static function getFieldsOf($providerName)
	{
		$standardFields = self::getStandardFieldsOf($providerName);
		$supplementaryFields = self::getSupplementalFieldsOf($providerName);
		$fields = self::array_merge_recursive_distinct($standardFields, $supplementaryFields);

		return array_diff_key($fields, array_flip(self::$codeOnlyOptions));
	}

	/**
	 * Get the standard/common/parent fields of the specified provider
	 * @param $providerName string Name of the supported social login provider
	 * @return array Multidimensional associative array where the keys are the standard field names and the values are
	 *               a description of what each key is for.  Keys can be nested in parent keys.  Parent keys will not
	 *               have a description of the key.  All fields take a string value.  Return will be empty if the
	 *               specified provider does not have any known standard fields.
	 */
	public static function getStandardFieldsOf($providerName)
	{
		$providerType = self::getTypeOf($providerName);
		switch ($providerType)
		{
			case 'OAuth2':
				$fieldPart = [
					'keys' => [
						'id' => "Client ID given to you by $providerName",
						'secret' => "Client secret given to you by $providerName",
					],
					'scope' => "Permissions to request from $providerName. See the $providerName OAuth2 documentation for details.",
				];
				break;
			case 'OAuth1':
				$fieldPart = [
					'keys' => [
						'key' => "Consumer key given to you by $providerName",
						'secret' => "Consumer secret given to you by $providerName",
					]
				];
				break;
			case 'OpenID':
				$fieldPart = [
					'openid_identifier' => "OpenID endpoint URL"
				];
				break;
			default:
				$fieldPart = [];
		}

		return $fieldPart;
	}

	/**
	 * Get the supplemental fields specific to the specified provider
	 * @param $providerName string Name of the supported social login provider
	 * @return array Multidimensional associative array where the keys are the supplemental field names and the values
	 *               are a description of what each key is for.  Keys can be nested in parent keys.  Parent keys will
	 *               not have a description of the key.  All fields take a string value.  Return will be empty if the
	 *               specified provider does not have any known supplemental fields.
	 */
	public static function getSupplementalFieldsOf($providerName)
	{
		$supplementalFields = [];
		$className = "Hybridauth\Provider\\$providerName";
		try
		{
			$reflector = new ReflectionClass($className);
		}
		catch (ReflectionException $e)
		{
			return $supplementalFields;
		}

		$adapterPath = $reflector->getFileName();
		$adapterSourceCode = file_get_contents($adapterPath);
		$adapterTokens = token_get_all($adapterSourceCode);
		$rawDocumentation = null;
		for ($index = 0; isset($adapterTokens[$index]); $index ++)
		{
			if (!isset($adapterTokens[$index][1])) continue;

			if (T_DOC_COMMENT === $adapterTokens[$index][0] &&
				FALSE !== strpos($adapterTokens[$index][1], '$config'))
			{
				$rawDocumentation = $adapterTokens[$index][1];
			}

			if (T_VARIABLE == $adapterTokens[$index][0])
			{
				$supplementalFieldPathSplit = self::adapterTokenParseConfig($adapterTokens, $index, null);
				if (!empty($supplementalFieldPathSplit))
				{
					$value = $rawDocumentation;
					$level = [];
					foreach (array_reverse($supplementalFieldPathSplit) as $supplementalFieldPathItem)
					{
						$level[$supplementalFieldPathItem] = $value;
						$value = $level;
						$level = [];
					}
					$supplementalFields = self::array_merge_recursive_distinct($supplementalFields, $value);
				}
			}
		}

		return $supplementalFields;
	}

	/**
	 * @param $adapterTokens
	 * @param $index
	 * @param $carry
	 * @return mixed
	 */
	private static function adapterTokenParseConfig($adapterTokens, &$index, $carry)
	{
		if (!isset($adapterTokens[$index][1]))
		{
			if (in_array($adapterTokens[$index], [';', '.', ',', '?'])) return $carry;
			++$index;
			return self::adapterTokenParseConfig($adapterTokens, $index, $carry);
		}
		$token = $adapterTokens[$index];
		$tokenType = $token[0];
		$tokenValue = $token[1];

		switch ($tokenType)
		{
			case T_VARIABLE:
				if ($tokenValue == '$this') break;
				return $carry;
			case T_OBJECT_OPERATOR:
				break;
			case T_STRING:
				switch ($tokenValue)
				{
					case 'config':
						$carry = [];
						break;
					case 'filter':
					case 'get':
					case 'exists':
						break;
					default:
						return $carry;
				}
				break;
			case T_CONSTANT_ENCAPSED_STRING:
				$carry[] = trim($tokenValue, '\'"');
				break;
		}
		++$index;
		return self::adapterTokenParseConfig($adapterTokens, $index, $carry);
	}

	/**
	 * @param $array1
	 * @param $array2
	 * @return mixed
	 */
	private static function array_merge_recursive_distinct(&$array1, &$array2)
	{
		$merged = $array1;

		foreach ($array2 as $key => &$value)
		{
			if (is_array($value) && isset($merged[$key]) && is_array($merged[$key]))
			{
				$merged[$key] = self::array_merge_recursive_distinct($merged[$key], $value);
			}
			else
			{
				$merged[$key] = $value;
			}
		}

		return $merged;
	}

	/**
	 * Check if social logins are enabled site-wide
	 * @return bool TRUE if the site has social logins enabled; FALSE otherwise
	 */
	public function isSocialLoginEnabled()
	{
		if ($this->social_login_config_manager === null) return false;

		return $this->social_login_config_manager->isFlagActive(social_login_config::ENABLE_BIT_GLOBAL);
	}

	/**
	 * Whether a request naming this provider has to prove that it started here.
	 *
	 * The address that begins a social login is also the address the provider
	 * sends the visitor back to, so an ordinary token cannot be asked of
	 * everything that arrives at it: the provider has no way to carry one home.
	 * The two legs are told apart by the session instead. Hybridauth writes a
	 * record of the handshake under the provider's own name before it redirects
	 * the visitor away, in {@see \Hybridauth\Adapter\OAuth2::getAuthorizeUrl()}
	 * and {@see \Hybridauth\Adapter\OAuth1::requestAuthToken()}, and takes that
	 * record back out once the provider has answered. Its presence marks the
	 * returning leg; its absence marks a fresh outgoing one, which is the leg
	 * another site can forge and so the leg that has to carry a token.
	 *
	 * OpenID adapters store nothing at all before they redirect, see
	 * {@see \Hybridauth\Adapter\OpenID::authenticateBegin()}, so their two legs
	 * are indistinguishable from here and neither of them is asked for a token.
	 * What remains forgeable on those five is refused by the browser's own
	 * account of the request instead, see
	 * {@see core_system_xup_controller::askedForByAnotherSiteInTheBackground()}.
	 *
	 * @return bool
	 */
	public function loginNeedsToken()
	{
		$provider = $this->getProvider();

		if (empty($provider) || self::getTypeOf($provider) === 'OpenID')
		{
			return false;
		}

		$storage = new \e107\SocialLogin\SessionStorage();

		foreach (array('authorization_state', 'request_token') as $handshakeKey)
		{
			if ($storage->get($provider . '.' . $handshakeKey)) return false;
		}

		return true;
	}

	/**
	 * XUP Signup Method (falls-back to XUP login when existing user is detected).
	 * May be used as a simple XUP login link for existing and non-existing users.
	 */
	public function login($redirectUrl = true, $loginAfterSuccess = true, $emailAfterSuccess = true)
	{
		if (!$this->isSocialLoginEnabled())
		{
			throw new Exception("Login failed! This feature is disabled.", 100); // TODO lan
		}

		if (!$this->getProvider())
		{
			throw new Exception("Login failed! Wrong provider.", 2); // TODO lan
		}

		if ($redirectUrl)
		{
			if (true === $redirectUrl)
			{
				$redirectUrl = SITEURL;
			}
			elseif (strpos($redirectUrl, 'http://') !== 0 && strpos($redirectUrl, 'https://') !== 0)
			{
				$redirectUrl = e107::getUrl()->create($redirectUrl);
			}
		}


		if (e107::getUser()->isUser())
		{
			if ($redirectUrl)
			{
				$this->redirectAndForwardMessages($redirectUrl);
			}
			return false;
			//	throw new Exception( "Signup failed! User already signed in. ", 1); // TODO lan
		}

		$this->setBackUrl($redirectUrl);

		$this->adapter = $this->getHybridauth()->authenticate($this->getProvider());
		$profile = $this->adapter->getUserProfile();

		// returned back, if success...
		if ($profile->identifier)
		{

			$sql = e107::getDb();
			$userMethods = e107::getUserSession();

			$plainPwd = $userMethods->generateRandomString('************'); // auto plain passwords


			// TODO - auto login name, shouldn't be used if system set to user_email login...
			$userdata['user_loginname'] = $this->getProvider() . $userMethods->generateUserLogin(e107::getPref('predefinedLoginName', '_..#..#..#'));
			$email = $this->providerEmail($profile);
			$emailError = $this->emailError($email);
			$userdata['user_email'] = $emailError ? '' : $email;
			$userdata['user_name'] = $this->vetDisplayName($profile->displayName);
			$userdata['user_login'] = $userdata['user_name'];
			if ($userdata['user_name'] === '')
			{
				$userdata['user_name'] = $userdata['user_loginname'];
			}
			$userdata['user_customtitle'] = ''; // not used
			$userdata['user_password'] = $userMethods->HashPassword($plainPwd, $userdata['user_loginname']); // pwd
			$userdata['user_sess'] = ''; //
			$userdata['user_image'] = $profile->photoURL; // avatar
			$userdata['user_signature'] = ''; // not used
			$userdata['user_hideemail'] = 1; // hide it by default
			$userdata['user_xup'] = $this->userId();

			$pref = e107::pref('core');

			if (!empty($pref['initial_user_classes']))
			{
				$userdata['user_class'] = e107::getUserClass()->classesTakingMembers($pref['initial_user_classes']);
			}
			elseif (!empty($pref['user_new_period']))
			{
				$userdata['user_class'] = e_UC_NEWUSER;
			}
			else
			{
				$userdata['user_class'] = '';
			}

			//		print_a($userdata);


			// user_name, user_xup, user_email and user_loginname shouldn't match
			$linkedAccounts = new \e107\SocialLogin\LinkedAccounts($sql);
			$linked = $linkedAccounts->rowsFor($userdata['user_xup']);

			$uidQuery = $sql->createQueryBuilder()
				->select('user_id')
				->from('user')
				->where('user_loginname', $userdata['user_loginname'])
				->orWhere('user_name', $userdata['user_name']);
			if (!empty($userdata['user_email']))
			{
				$uidQuery->orWhere('user_email', $userdata['user_email']);
			}

			if ($linked || $uidQuery->fetchOne())
			{
				// $this->login($redirectUrl); // auto-login
				if (e107::getUser()->loginProvider($this->userId()))
				{
					$this->updateXupProfile($profile);
				}
				elseif (!$linked)
				{
					e107::getMessage()->addError("User already exists but is not connected through this social login provider");
				}

				if ($redirectUrl)
				{
					$this->redirectAndForwardMessages($redirectUrl);
				}

				return false;
				// throw new Exception( "Signup failed! User already exists. Please use 'login' instead.", 3);
			}

			if (in_array($emailError, array(ERR_BANNED_EMAIL, ERR_BANNED_USER), true))
			{
				e107::getMessage()->addError(constant('USER_ERR_'.$emailError));

				if ($redirectUrl)
				{
					$this->redirectAndForwardMessages($redirectUrl);
				}

				return false;
			}

			if (empty($userdata['user_email']) && e107::getPref('disable_emailcheck', 0) == 0) // Allow it if set-up that way.
			{
				// Twitter will not provide email addresses.
				//	throw new Exception( "Signup failed! Can't access user email - registration without an email is impossible.".print_a($userdata,true), 4); // TODO lan
			}

			// other fields
			$now = time();
			$userdata['user_id'] = null;
			$userdata['user_image'] = '';
			$userdata['user_join'] = $now;
			$userdata['user_lastvisit'] = 0;
			$userdata['user_currentvisit'] = 0;
			$userdata['user_comments'] = 0;
			$userdata['user_ip'] = e107::getIPHandler()->getIP(false);
			$userdata['user_ban'] = USER_VALIDATED;
			$userdata['user_prefs'] = '';
			$userdata['user_visits'] = 0;
			$userdata['user_admin'] = 0;
			$userdata['user_perms'] = '';
			$userdata['user_realm'] = '';
			$userdata['user_pwchange'] = $now;

			/** @var e_system_user' $user */
			$user = e107::getSystemUser(0, false);
			$user->setData($userdata);
			$user->getExtendedModel(); // init
			//$user->setEditor(e107::getSystemUser(1, false));
			$user->save(true);

			// user model error
			if ($user->hasError())
			{
				e107::getLog()->add('XUP Signup Failure', $userdata, E_LOG_WARNING, "XUP_SIGNUP");
				e107::getMessage()->addError($user->renderMessages(), 'default', true);
				throw new Exception('', 5);
			}


			### Successful signup!
			//$user->set('provider', $this->getProvider());
			$userdata = $user->getData();
			$userdata['provider'] = $this->getProvider();

			$userdata['callback_data'] = $profile;

			//	e107::getEvent()->trigger('userveri', $userdata);	 // Trigger New verified user.

			e107::getEvent()->trigger('user_xup_signup', $userdata);

			$ret = e107::getEvent()->trigger('usersupprov', $userdata);    // XXX - it's time to pass objects instead of array?

			if (true === $ret) return $this;

			// send email
			if ($emailAfterSuccess && !empty($userdata['user_email']))
			{
				$user->set('user_password', $plainPwd)->email('signup');
			}

			e107::getUser()->setProvider($this);

			// auto login
			if ($loginAfterSuccess)
			{
				e107::getUser()->loginProvider($this->userId()); // if not proper after-login, return true so user can see login screen
			}

			if ($redirectUrl)
			{
				$this->redirectAndForwardMessages($redirectUrl);
			}

			return true;
		}

		return false;
	}

	/**
	 * @return bool|string
	 * @throws \Hybridauth\Exception\InvalidArgumentException
	 * @throws \Hybridauth\Exception\UnexpectedValueException
	 */
	public function logout()
	{
		if (
			!$this->adapter ||
			!$this->getHybridauth()->isConnectedWith($this->getProvider())
		) return true;
		try
		{
			$this->adapter->disconnect();
			$this->adapter = null;
		}
		catch (Exception $e)
		{
			return $e->getMessage();
		}
		return true;
	}

	/**
	 * @param string $backUrl
	 * @return string
	 */
	public function generateCallbackUrl($backUrl = null)
	{
		return e107::getUrl()->create(
			"system/xup/login",
			array(
				'provider' => $this->getProvider(),
				'back' => $backUrl,
				),
			array('full' => true, 'encode' => false)
		);
	}

	/**
	 * Build the address a visitor follows to begin a social login here.
	 *
	 * The site's own token is added to it, and deliberately not to
	 * {@see e_user_provider::generateCallbackUrl()}: the callback is the
	 * redirect_uri every site has already filed with its provider, and a
	 * provider matches it exactly, so it has to keep the shape it has always
	 * had. Only the outgoing leg comes from a page e107 rendered, and only the
	 * outgoing leg is asked to prove it, see
	 * {@see e_user_provider::loginNeedsToken()}.
	 *
	 * @param string $backUrl
	 * @return string
	 */
	public function generateLoginUrl($backUrl = null)
	{
		$url = $this->generateCallbackUrl($backUrl);
		$token = defset('e_TOKEN');

		if (empty($token)) return $url;

		return $url . (strpos($url, '?') === false ? '?' : '&') . 'e-token=' . $token;
	}

	/**
	 * A provider's display name, refused when it has tags or, as a page would show it, is one the site disallows.
	 *
	 * @param string|null $name
	 * @return string the name, or '' when it is refused
	 */
	private function vetDisplayName($name)
	{
		$name = trim((string) $name);

		$vetted = array('data' => array('user_name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8')));
		$rules = array('user_name' => array('vetMethod' => '2', 'vetParam' => 'signup_disallow_text'));

		return strip_tags($name) === $name && validatorClass::dbValidateArray($vetted, $rules, 'user') ? $name : '';
	}

	/**
	 * @param \Hybridauth\User\Profile $profile
	 * @return string the email address the provider verified, else the one it did not, else ''
	 */
	private function providerEmail(\Hybridauth\User\Profile $profile)
	{
		return trim((string) ($profile->emailVerified ? $profile->emailVerified : $profile->email));
	}

	/**
	 * Why the signup form would refuse an email address.
	 *
	 * @param string $email
	 * @return string|int 0 when it would not, else one of the ERR_ codes {@see UserHandler::userValidation()} gives
	 */
	private function emailError($email)
	{
		require_once(e_HANDLER.'validator_class.php');

		$vetted = array('data' => array('user_email' => $email));

		if (!e107::getUserSession()->userValidation($vetted))
		{
			return $vetted['errors']['user_email'];
		}

		return strpbrk($email, '<>"') === false ? 0 : ERR_INVALID_EMAIL;
	}

	/**
	 * A provider's email address for an account that has none.
	 *
	 * @param string $email
	 * @return string as stored, or '' when the signup form would refuse it or another account has it
	 */
	private function vetEmail($email)
	{
		if ($this->emailError($email))
		{
			return '';
		}

		$vetted = array('data' => array('user_email' => e107::getParser()->toDB($email)));
		$rules = array('user_email' => array('vetMethod' => '1'));

		return validatorClass::dbValidateArray($vetted, $rules, 'user') ? $vetted['data']['user_email'] : '';
	}

	/**
	 * @param $redirectUrl
	 */
	private function redirectAndForwardMessages($redirectUrl)
	{
		$messages = e107::getMessage()->getAll('default', true, false);
		foreach ($messages as $type => $message_stack)
		{
			e107::getMessage()->addSessionStack($message_stack, 'default', $type);
		}
		e107::getRedirect()->redirect($redirectUrl);
	}

    /**
     * Synchronise the signed-in account's profile fields from the profile its provider returned
     *
     * @param \Hybridauth\User\Profile $profile
     */
    private function updateXupProfile(\Hybridauth\User\Profile $profile)
    {
        $sql = e107::getDb();

        $userdata = array(
            'user_name'  => $this->vetDisplayName($profile->displayName),
            'user_image' => $profile->photoURL,
            'user_email' => $this->providerEmail($profile),
        );

        $user = $sql->createQueryBuilder()
            ->select('user_id', 'user_name', 'user_email', 'user_image', 'user_password', 'user_xup')
            ->from('user')
            ->where('user_id', e107::getUser()->getId())
            ->fetchRow();
        if ($user)
        {
            if ($userdata['user_name'] === '')
            {
                $userdata['user_name'] = $user['user_name'];
            }
            if (empty($user['user_email']))
            {
                $userdata['user_email'] = $this->vetEmail($userdata['user_email']);
            }
            $spref = e107::pref('social');

            // Update display name or avatar image if they have changed.
            if (
                (empty($user['user_email']) && !empty($userdata['user_email'])) ||
                ($userdata['user_name'] != $user['user_name']) ||
                ($userdata['user_image'] != $user['user_image'])
            )
            {
                $updateQry = array();

                if (!empty($spref['xup_login_update_username']))
                {
                    $updateQry['user_name'] = $userdata['user_name'];
                }

                if (!empty($spref['xup_login_update_avatar']))
                {
                    $updateQry['user_image'] = $userdata['user_image'];
                }

                if (empty($user['user_email']))
                {
                    $updateQry['user_email'] = $userdata['user_email'];
                }

                $updateBuilder = $sql->createQueryBuilder()->update('user');
                foreach ($updateQry as $updateField => $updateValue)
                {
                    $updateBuilder->set($updateField, $updateValue);
                }
                $updated = empty($updateQry) ? false : $updateBuilder
                    ->where('user_id', (int) $user['user_id'])
                    ->limit(1)
                    ->execute();

                $updateQry['WHERE'] = "user_id=" . $user['user_id'] . " LIMIT 1";

                if ($updated !== false)
                {
                    $updatedProfile = array_replace($user, $userdata);
                    e107::getEvent()->trigger('user_xup_updated', $updatedProfile);
                    e107::getLog()->add('User Profile Updated', $userdata, E_LOG_INFORMATIVE, "XUP_LOGIN", LOG_TO_ADMIN, array('user_id' => $user['user_id'], 'user_name' => $user['user_name'], 'user_email' => $userdata['user_email']));
                }
                else
                {
                    e107::getLog()->add('User Profile Update Failed', $userdata, E_LOG_WARNING, "XUP_LOGIN", LOG_TO_ADMIN, $updateQry);
                }
            }

            unset($user['user_password']);
            e107::getLog()->user_audit(USER_AUDIT_LOGIN, null, $user['user_id'], $user['user_name']);
        }
    }
}


e107::coreLan('administrator', true);


/**
 *
 */
class e_userperms
{

	protected $core_perms = array();

	protected $plugin_perms = array();

	protected $language_perms = array();

	protected $main_perms = array();

	protected $full_perms = array();

	protected $permSectionDiz = array(
		'core'		=> LAN_GENERAL,
		'plugin'	=> ADLAN_CL_7,
		'language'	=> ADLAN_132,
		'main'		=> ADMSLAN_58
	 );




	function __construct()
	{

		$this->setCorePerms();

	//	$sql = e107::getDb('sql2');
	//	$tp = e107::getParser();

		$pg = e107::getPlug();
		$installed = $pg->getInstalled();
		foreach($installed as $plug=>$version)
		{
			$pg->load($plug);

			$arr = array(
				0 => $pg->getName(),
				1 => $pg->getIcon(16),
				2 => $pg->getIcon(32),
				3 => defset('LAN_PLUGIN_'.strtoupper($plug).'_PERMISSION', '')
			);

			$key = "P".$pg->getId();
			$this->plugin_perms[$key] = $arr;
		}


		asort($this->plugin_perms);

		$this->plugin_perms = array("Z"=> array('0'=>ADLAN_98)) + $this->plugin_perms;

		if(e107::getConfig()->getPref('multilanguage'))
		{
			$lanlist = explode(",",e_LANLIST);
			sort($lanlist);
			foreach($lanlist as $langs)
			{
				$this->language_perms[$langs] = array("0"=>$langs);
			}
		}

		if(getperms('0'))
		{
			$this->main_perms = array('0' => array('0'=>ADMSLAN_58));
		}

		// Note: Using array_merge or array_merge_recursive will corrupt the array. 
		$this->full_perms = $this->core_perms + $this->plugin_perms + $this->language_perms + $this->main_perms;

	}

	function setCorePerms()
	{

		// Define permissions with associative keys and a separator
		$perm_definitions = array(
			// Settings
			'C'   => [
				'title'   => 'ADLAN_74',              // Clear the system cache
				'icon_16' => 'E_16_CACHE',
				'icon_32' => 'E_32_CACHE',
			],
			'F'   => [
				'title'   => 'ADLAN_58',              // Emoticons
				'icon_16' => 'E_16_EMOTE',
				'icon_32' => 'E_32_EMOTE',
			],
			'G'   => [
				'title'   => 'ADLAN_60',              // Front-Page Configuration
				'description' => 'ADMSLAN_PERMISSION_FRONTPAGE',
				'icon_16' => 'E_16_FRONT',
				'icon_32' => 'E_32_FRONT',
			],
			'L'   => [
				'title'   => 'ADLAN_132',             // Language Packs
				'description' => 'ADMSLAN_PERMISSION_LANGUAGE',
				'icon_16' => 'E_16_LANGUAGE',
				'icon_32' => 'E_32_LANGUAGE',
			],
			'T'   => [
				'title'   => 'ADLAN_66',              // Meta tags
				'description' => 'ADMSLAN_PERMISSION_META',
				'icon_16' => 'E_16_META',
				'icon_32' => 'E_32_META',
			],
			'1'   => [
				'title'   => 'LAN_PREFS',             // Alter Site Preferences
				'description' => 'ADMSLAN_PERMISSION_PREFERENCES',
				'icon_16' => 'E_16_PREFS',
				'icon_32' => 'E_32_PREFS',
			],
			'X'   => [
				'title'   => 'LAN_SEARCH',            // Search
				'icon_16' => 'E_16_SEARCH',
				'icon_32' => 'E_32_SEARCH',
			],
			'I'   => [
				'title'   => 'LAN_NAVIGATION',        // Post SiteLinks
				'description' => 'ADMSLAN_PERMISSION_NAVIGATION',
				'icon_16' => 'E_16_LINKS',
				'icon_32' => 'E_32_LINKS',
			],
			'8'   => [
				'title'   => 'ADMSLAN_27',            // Oversee SiteLink Categories
				'icon_16' => 'E_16_LINKS',
				'icon_32' => 'E_32_LINKS',
			],
			'K'   => [
				'title'   => 'ADLAN_159',             // Configure URLs
				'icon_16' => 'E_16_EURL',
				'icon_32' => 'E_32_EURL',
			],

			// Users
			'3'   => [
				'title'   => 'ADLAN_8',               // Modify Admin perms
				'description' => 'ADMSLAN_PERMISSION_ADMINISTRATORS',
				'icon_16' => 'E_16_ADMIN',
				'icon_32' => 'E_32_ADMIN',
			],
			'4'   => [
				'title'   => 'LAN_USER_MANAGEALL',    // Manage all user access and settings etc
				'description' => 'ADMSLAN_PERMISSION_USERS',
				'icon_16' => 'E_16_USER',
				'icon_32' => 'E_32_USER',
			],
			'U0'  => [
				'title'   => 'ADLAN_34',              // moderate users/bans but not userclasses or extended fields
				'description' => 'ADMSLAN_PERMISSION_USER_MODERATION',
				'icon_16' => 'E_16_USER',
				'icon_32' => 'E_32_USER',
			],
			'U1'  => [
				'title'   => 'LAN_USER_QUICKADD',     // "User: Quick Add User"
				'description' => 'ADMSLAN_PERMISSION_USER_QUICKADD',
				'icon_16' => 'E_16_USER',
				'icon_32' => 'E_32_USER',
			],
			'U2'  => [
				'title'   => 'LAN_USER_OPTIONS',      // Manage only user-options
				'description' => 'ADMSLAN_PERMISSION_USER_OPTIONS',
				'icon_16' => 'E_16_USER',
				'icon_32' => 'E_32_USER',
			],
			'U3'  => [
				'title'   => 'LAN_USER_RANKS',        // Manage only user-ranks
				'description' => 'ADMSLAN_PERMISSION_USER_RANKS',
				'icon_16' => 'E_16_USER',
				'icon_32' => 'E_32_USER',
			],
			'W'   => [
				'title'   => 'ADLAN_136',             // Configure mail settings and mailout
				'description' => 'ADMSLAN_PERMISSION_MAIL',
				'icon_16' => 'E_16_MAIL',
				'icon_32' => 'E_32_MAIL',
			],

			// Content
			'5'   => [
				'title'   => 'ADLAN_42',              // create/edit custom PAGES
				'description' => 'ADMSLAN_PERMISSION_PAGES',
				'icon_16' => 'E_16_CUST',
				'icon_32' => 'E_32_CUST',
			],
			'J'   => [
				'title'   => 'ADLAN_42',              // create/edit custom MENUS
				'description' => 'ADMSLAN_PERMISSION_CUSTOM_MENUS',
				'icon_16' => 'E_16_CUST',
				'icon_32' => 'E_32_CUST',
			],
			'J1'  => [
				'title'     => ['ADLAN_42', 'LAN_DELETE'],
				'separator' => ' (',                // Delete Pages/Menus
				'icon_16'   => 'E_16_CUST',
				'icon_32'   => 'E_32_CUST',
			],
			'H'   => [
				'title'   => 'ADLAN_0',               // Post News - All Areas except settings
				'icon_16' => 'E_16_NEWS',
				'icon_32' => 'E_32_NEWS',
			],
			'H0'  => [
				'title'     => ['ADLAN_0', 'LAN_CREATE'],
				'separator' => ' (',                // Create News Items
				'icon_16'   => 'E_16_NEWS',
				'icon_32'   => 'E_32_NEWS',
			],
			'H1'  => [
				'title'     => ['ADLAN_0', 'LAN_EDIT'],
				'separator' => ' (',                // Edit News Items
				'icon_16'   => 'E_16_NEWS',
				'icon_32'   => 'E_32_NEWS',
			],
			'H2'  => [
				'title'     => ['ADLAN_0', 'LAN_DELETE'],
				'separator' => ' (',                // Delete News Items
				'icon_16'   => 'E_16_NEWS',
				'icon_32'   => 'E_32_NEWS',
			],
			'H3'  => [
				'title'         => ['ADLAN_0', 'LAN_CATEGORY', 'LAN_CREATE'],
				'separator'     => ' (',                // Create News Category
				'sub_separator' => ' - ',
				'icon_16'       => 'E_16_NEWS',
				'icon_32'       => 'E_32_NEWS',
			],
			'H4'  => [
				'title'         => ['ADLAN_0', 'LAN_CATEGORY', 'LAN_EDIT'],
				'separator'     => ' (',                // Edit News Category
				'sub_separator' => ' - ',
				'icon_16'       => 'E_16_NEWS',
				'icon_32'       => 'E_32_NEWS',
			],
			'H5'  => [
				'title'         => ['ADLAN_0', 'LAN_CATEGORY', 'LAN_DELETE'],
				'separator'     => ' (',                // Delete News Category
				'sub_separator' => ' - ',
				'icon_16'       => 'E_16_NEWS',
				'icon_32'       => 'E_32_NEWS',
			],
			'N'   => [
				'title'     => ['ADLAN_0', 'LAN_SUBMITTED'],
				'separator' => ' (',                // Moderate submitted news
				'icon_16'   => 'E_16_NEWS',
				'icon_32'   => 'E_32_NEWS',
			],
			'V'   => [
				'title'   => 'ADLAN_31',              // Configure public file uploads
				'description' => 'ADMSLAN_PERMISSION_UPLOADS',
				'icon_16' => 'E_16_UPLOADS',
				'icon_32' => 'E_32_UPLOADS',
			],
			'M'   => [
				'title'   => 'ADLAN_28',              // Welcome Messages
				'icon_16' => 'E_16_WELCOME',
				'icon_32' => 'E_32_WELCOME',
			],

			// Tools
			'Y'   => [
				'title'   => 'ADLAN_147',             // File inspector
				'icon_16' => 'E_16_INSPECT',
				'icon_32' => 'E_32_INSPECT',
			],
			'9'   => [
				'title'   => 'ADLAN_40',              // Take Down site for Maintenance
				'icon_16' => 'E_16_MAINTAIN',
				'icon_32' => 'E_32_MAINTAIN',
			],
			'O'   => [
				'title'   => 'ADLAN_149',             // Notify
				'icon_16' => 'E_16_NOTIFY',
				'icon_32' => 'E_32_NOTIFY',
			],
			'U'   => [
				'title'   => 'ADLAN_157',             // Schedule Tasks
				'description' => 'ADMSLAN_PERMISSION_CRON',
				'icon_16' => 'E_16_CRON',
				'icon_32' => 'E_32_CRON',
			],
			'S'   => [
				'title'   => 'ADLAN_155',             // System Logging
				'description' => 'ADMSLAN_PERMISSION_SYSTEM_LOGS',
				'icon_16' => 'E_16_ADMINLOG',
				'icon_32' => 'E_32_ADMINLOG',
			],

			// Manage
			'B'   => [
				'title'   => 'LAN_COMMENTMAN',        // Moderate Comments
				'description' => 'ADMSLAN_PERMISSION_COMMENTS',
				'icon_16' => 'E_16_COMMENT',
				'icon_32' => 'E_32_COMMENT',
			],
		/*	'6'   => [
				'title'   => 'LAN_MEDIAMANAGER',      // File-Manager - Upload /manage files
				'icon_16' => 'E_16_FILE',
				'icon_32' => 'E_32_FILE',
			],*/
			'A'   => [
				'title'     => ['LAN_MEDIAMANAGER', 'LAN_ALL'],
				'separator' => ' (',                // Media-Manager All Areas
				'description' => 'ADMSLAN_PERMISSION_MEDIA',
				'icon_16'   => 'E_16_IMAGES',
				'icon_32'   => 'E_32_IMAGES',
			],
			'A1'  => [
				'title'         => ['LAN_MEDIAMANAGER', 'LAN_UPLOAD', 'LAN_IMPORT'],
				'separator'     => ' (',                // Media-Manager (Media Upload/Add/Import)
				'sub_separator' => '/',
				'icon_16'       => 'E_16_IMAGES',
				'icon_32'       => 'E_32_IMAGES',
			],
			'A2'  => [
				'title'     => ['LAN_MEDIAMANAGER', 'LAN_CATEGORIES'],
				'separator' => ' (',                // Media-Manager (Media-Categories)
				'icon_16'   => 'E_16_IMAGES',
				'icon_32'   => 'E_32_IMAGES',
			],
			'TMP' => [
				'title'   => 'ADLAN_140',             // Theme Manager
				'icon_16' => 'E_16_THEMEMANAGER',
				'icon_32' => 'E_32_THEMEMANAGER',
			],
			'2'   => [
				'title'   => 'ADLAN_6',               // Alter Menus
				'description' => 'ADMSLAN_PERMISSION_MENUS',
				'icon_16' => 'E_16_MENUS',
				'icon_32' => 'E_32_MENUS',
			],

			// Commented-out items
			/*'D' => [
				'title' => 'ADMSLAN_29',            // Manage Banners (deprecated - now a plugin)
			],
			'E' => [
				'title' => 'ADMSLAN_30',            // News feed headlines (deprecated - now a plugin)
			],
			'Q' => [
				'title' => 'ADMSLAN_24',            // Manage download categories (deprecated - now a plugin)
			],
			'R' => [
				'title' => 'ADMSLAN_44',            // Post Downloads (deprecated)
			],
			'Z' => [
				'title' => 'ADMSLAN_62',            // Plugin Manager (included under Plugins category)
			],*/
		);

		// Process the array with defset()
		$this->core_perms = array();
		foreach($perm_definitions as $perm => $data)
		{
			if(is_array($data['title']))
			{
				$title_parts = array_map(function ($const) {
                    return defset($const, 'Untitled');
                }, $data['title']);
				$separator = isset($data['separator']) ? $data['separator'] : '';
				$sub_separator = isset($data['sub_separator']) ? $data['sub_separator'] : '';

				if(count($title_parts) > 2 && $sub_separator)
				{
					// For cases like 'News (Category - Edit)'
					$title = $title_parts[0] . $separator . $title_parts[1] . $sub_separator . $title_parts[2] . ')';
				}
				else
				{
					// For cases like 'News (Create)' or 'Media Manager (Upload/Import)'
					$title = implode($sub_separator ?: $separator, $title_parts) . ($separator ? ')' : '');
				}
			}
			else
			{
				$title = defset($data['title'], 'Untitled');
			}

			$this->core_perms[$perm] = array(
				0 => $title,
				1 => defset($data['icon_16'], 'e-' . strtolower(str_replace('E_16_', '', $data['icon_16'])) . '-16'),
				2 => defset($data['icon_32'], 'e-' . strtolower(str_replace('E_32_', '', $data['icon_32'])) . '-32')
			);

			if(isset($data['description']))
			{
				$this->core_perms[$perm][3] = defset($data['description'], '');
			}
		}
	}

	/**
	 * @param $key
	 * @return mixed
	 */
	function renderSectionDiz($key)
	{
		return $this->permSectionDiz[$key];
	}


	/**
	 * @param $type
	 * @return array|array[]
	 */
	function getPermList($type='all')
	{
		if($type == 'core')
		{
			return $this->core_perms;
		}
		if($type == 'plugin')
		{
			return $this->plugin_perms;
		}
		if($type == 'language')
		{
			return $this->language_perms;
		}
		if($type == 'main')
		{
			return $this->main_perms;
		}

		if($type == 'grouped')
		{
			$ret = array();
			$ret['core'] 		= $this->core_perms;
			$ret['plugin']		= $this->plugin_perms;

			if(!empty($this->language_perms))
			{
				$ret['language'] = $this->language_perms;
			}

			if(!empty($this->main_perms))
			{
				$ret['main'] = $this->main_perms;
			}

			return $ret;

		}

		return $this->full_perms;
	}

	/**
	 * The stored form of the posted admin permission codes that {@see e_userperms::getPermList()} defines, or of a posted `0` alone when the saver may grant it, leaving every other code out.
	 *
	 * @param array $permCodes eg. array('A', 'K', '1'), as posted
	 * @param bool $mayGrantMainAdmin whether the saver is a main admin; if not, a '0' is dropped
	 * @param e_parse $tp the parser that encodes each code
	 * @return string every code followed by a dot (`A.K.1.`), or `0` alone for a main admin
	 */
	public function serializeDefinedPerms(array $permCodes, $mayGrantMainAdmin, e_parse $tp)
	{
		$definedCodes = array_merge(array_keys($this->getPermList()), array('0'));

		return self::serializePerms(array_intersect($permCodes, $definedCodes), $mayGrantMainAdmin, $tp);
	}

	/**
	 * @param $arg
	 * @param $perms
	 * @param string|array<int, string> $info the label, or the permission's info array: label, 16px icon, 32px icon and an optional description printed under the label as text
	 * @return string
	 */
	function checkb($arg, $perms, $info='')
	{
		$frm = e107::getForm();
		$description = '';

		if(is_array($info))
		{
			$label		= $info[0];
			$icon_16	= varset($info[1]);
			$icon_32	= varset($info[2]);
			$description = (string) varset($info[3], '');
		}
		elseif($info)
		{
			$label		= $info;
			$icon_16	= "";
			$icon_32	= "";
		}

		$class = getperms($arg, $perms) ? 'active' : '';
		$hint = ($description === '') ? '' : "<br /><small class='text-muted'>".e107::getParser()->attributeValue($description)."</small>";

		$par = "<tr class='{$class}'>
			<td style='text-align:center'>".$icon_16."</td>
			<td style='text-align:center'>".$frm->checkbox('perms[]', $arg, getperms($arg, $perms))."</td>
			<td>".$frm->label($label,'perms[]', $arg).$hint."</td>
			</tr>";

		return $par;
	}

	/**
	 * @param $perms
	 * @param $uniqueID
	 * @return string
	 */
	function renderPerms($perms, $uniqueID='')
	{
		$tmp = explode(".",$perms);
		$tmp = array_filter($tmp);

		$permdiz = $this->getPermList();

		$ptext = array();

		foreach($tmp as $p)
		{
			// if(trim($p) == ""){ continue; }
			$val = vartrue($permdiz[$p],'missing '.$p);
			$ptext[] = is_array($permdiz[$p]) ? $permdiz[$p][0] : $val;
		}

		$id = "id_".$uniqueID;


		$text = "<div href='#id_{$id}' class='e-pointer e-expandit' title='".ADMSLAN_71."'>{$perms}</div>\n";

		if(varset($ptext))
		{
			$text .= "<div id='id_{$id}' class='e-hideme'><ul><li>".implode("</li>\n<li>",$ptext)."</li></ul></div>\n";
		}

		/*
		$text = "<a href='#".$id."' class='e-expandit' title='".ADMSLAN_71."'>{$perms}</a>";

		if(varset($ptext))
		{
			$text .= "<div class='e-hideme' id='".$id."' ><ul><li>".implode("</li><li>",$ptext)."</li></ul></div>";
		}
			*/
	    return $text;
	}

	/**
	 * Render edit admin perms form.
	 *
	 * @param array $row [optional] containing $row['user_id'], $row['user_name'], $row['user_perms'];
	 * @return void
	 */
	function edit_administrator($row = '')
	{
		$pref = e107::getPref();
		$lanlist = explode(",", e_LANLIST);
		require_once(e_HANDLER."user_handler.php");
		$prm = $this;
		$ns = e107::getRender();
		$sql = e107::getDb();
		$frm = e107::getForm();


		$a_id = $row['user_id'];
		$ad_name = e107::getParser()->attributeValue($row['user_name']);
		$a_perms = $row['user_perms'];
	/*
		$text = "
			<form method='post' action='".e_SELF."' id='myform'>
				<fieldset id='core-administrator-edit'>
					<legend class='e-hideme'>".ADMSLAN_52."</legend>
					<table class='adminform'>
						<colgroup>
							<col class='col-label' />
							<col class='col-control' />
						</colgroup>
						<tbody>
							<tr>
								<td class='control'>


		";
	*/

	$text = "<form method='post' action='".e_SELF."' id='myform'>
				<fieldset id='core-administrator-edit'>
					<legend class='e-hideme'>".ADMSLAN_52."</legend>";

	//XXX Bootstrap Tabs (as used below) should eventually be the default for all of the admin area.
	$text .= '
		 <ul class="nav nav-tabs">
		    <li class="nav-item active"><a class="nav-link active" href="#tab1" data-toggle="tab" data-bs-toggle="tab">'.$this->renderSectionDiz('core').'</a></li>
		    <li class="nav-item"><a class="nav-link" href="#tab2" data-toggle="tab" data-bs-toggle="tab">'.$this->renderSectionDiz('plugin').'</a></li>
		    <li class="nav-item"><a class="nav-link" href="#tab3" data-toggle="tab" data-bs-toggle="tab">'.$this->renderSectionDiz('language').'</a></li>
		     <li class="nav-item"><a class="nav-link" href="#tab4" data-toggle="tab" data-bs-toggle="tab">'.$this->renderSectionDiz('main').'</a></li>
		  </ul>
		  
		  <div class="tab-content">
		
			<div class="tab-pane active " id="tab1">
		      <div class="separator">
			'.$this->renderPermTable('core',$a_perms).'
		      </div>		
		    </div>
		
		    <div class="tab-pane" id="tab2">
		      <div class="separator">
		        '.$this->renderPermTable('plugin',$a_perms).'
		      </div>
			</div>
			
			<div class="tab-pane" id="tab3">
		      <div class="separator">
		        '.$this->renderPermTable('language',$a_perms).'
		      </div>
			</div>
			
			<div class="tab-pane" id="tab4">
		      <div class="separator">
		        '.$this->renderPermTable('main',$a_perms).'
		      </div>
			</div>
			
		  </div>';


	//	$text .= $this->renderPermTable('grouped',$a_perms);



		$text .= $this->renderCheckAllButtons();

	//	$text .= "</td></tr></tbody></table>";

					$text .= "
					".$this->renderSubmitButtons()."
					<input type='hidden' name='ad_name' value='{$ad_name}' />
					<input type='hidden' name='a_id' value='{$a_id}' />
				</fieldset>
			</form>
		";

	//	$text .= $this->renderPermTable('core',$a_perms);

		$ns->tablerender(ADMSLAN_52.SEP.$ad_name, $text);
	}

	/**
	 * @return string
	 */
	function renderCheckAllButtons()
	{
		$frm = e107::getForm();
		return "
			<div class='field-section'>
				".$frm->admin_button('check_all', 'jstarget:perms', 'action', LAN_CHECKALL)."
				".$frm->admin_button('uncheck_all', 'jstarget:perms', 'action', LAN_UNCHECKALL)."
			</div>
		";
	}

	/**
	 * @return string
	 */
	function renderSubmitButtons()
	{
		$frm = e107::getForm();
		return "
			<div class='buttons-bar center'>
				".$frm->admin_button('update_admin', LAN_UPDATE, 'update')."
				".$frm->admin_button('go_back', LAN_BACK, 'cancel')."
			</div>
		";
	}

	/**
	 * @param $type
	 * @param $a_perms
	 * @return string
	 */
	function renderPermTable($type, $a_perms='')
	{



		if($type == 'tabs')
		{
			$groupedList = $this->getPermList('grouped');
			$tab = array();
			foreach($groupedList as $section=>$list)
			{
				$text = '';
				//	$text .= "\t\t<div class='field-section'><h4>".$prm->renderSectionDiz($section)."</h4>"; //XXX Lan - General
				$text .= "\t\t<table class='table adminlist'>
				<colgroup>
					<col class='center' style='width:50px' />
					<col style='width:50px' />
					<col  />
				</colgroup>
				<tbody>";

				foreach($list as $key=>$diz)
				{
					$text .= $this->checkb($key, $a_perms, $diz);
				}

				$text .= "</tbody></table>";

				$tab[] = array('caption'=>$this->renderSectionDiz($section), 'text'=>$text);

			}

		//	return print_a($groupedList);
			return e107::getForm()->tabs($tab);
		}

		$groupedList = $this->getPermList($type);

		if($type != 'grouped')
		{
			$text = "\t\t<table class='table adminform'>
			<colgroup>
				<col class='center' style='width:50px' />
				<col style='width:50px' />
				<col  />
			</colgroup>
			<tbody>";
		//	$text .= "<tr><td class='field-section' colspan='3'><h4>".$this->renderSectionDiz($type)."</h4></td></tr>"; //XXX Lan - General
		//	$text .= "\t\t<div class='field-section'><h4>".$prm->renderSectionDiz($section)."</h4>"; //XXX Lan - General
			foreach($groupedList as $key=>$diz)
			{
				$text .= $this->checkb($key, $a_perms, $diz);
			}
			$text .= "</tbody>
			</table>";

			return $text;
		}

		$text = "";
		foreach($groupedList as $section=>$list)
		{
			$text .= "\t\t<table class='table adminlist'>
			<colgroup>
				<col class='center' style='width:50px' />
				<col style='width:50px' />
				<col  />
			</colgroup>
			<tbody><tr><td class='field-section' colspan='3'><h4>".$this->renderSectionDiz($section)."</h4></td></tr>"; //XXX Lan - General
		//	$text .= "\t\t<div class='field-section'><h4>".$prm->renderSectionDiz($section)."</h4>"; //XXX Lan - General
			foreach($list as $key=>$diz)
			{
				$text .= $this->checkb($key, $a_perms, $diz);
			}
			$text .= "</tbody>
			</table>";
		}

		return $text;
	}

	/**
	 * Update user (admin) permissions.
	 * NOTE: exit if $uid is not an integer or is 0.
	 *
	 * @param int $uid
	 * @param array $permArray eg. array('A', 'K', '1');
	 * @return void
	 */
	function updatePerms($uid, $permArray)
	{
		global $admin_log;

		$sql = e107::getDb();
		$tp = e107::getParser();

		$modID = intval($uid);
		$mes = e107::getMessage();
		if ($modID == 0)
		{
			$mes->addError("Malfunction at line ".__LINE__ ." of user_handler.php");
			return;
		}

		$sysuser = e107::getSystemUser($modID, false);
		$row = $sysuser->getData();
		$a_name = $row['user_name'];

		$perm = $this->serializeDefinedPerms((array) $permArray, getperms('0'), $tp);

		//$sql->db_Update("user", "user_perms='{$perm}' WHERE user_id='{$modID}' ") 
		if(!$sysuser->isAdmin())
		{
			$sysuser->set('user_admin', 1)->save();
			$vars = array('x'=>$sysuser->getId(), 'y'=> $sysuser->getName(), 'z'=>$sysuser->getValue('email'));
			$lan = e107::getParser()->lanVars( USRLAN_164, $vars);
			e107::getLog()->add('USET_08', $lan, E_LOG_INFORMATIVE);
		}

		e107::getMessage()->addAuto($sysuser->set('user_perms', $perm)->save(), 'update', sprintf(LAN_UPDATED, $tp->attributeValue($a_name)), false, false);
		$logMsg = str_replace(array('[x]', '[y]'),array($modID, $a_name),ADMSLAN_72).' '.$perm;
		e107::getLog()->add('ADMIN_01',$logMsg,E_LOG_INFORMATIVE,'');
	}

	/**
	 * Simulate whether a user has admin permissions based on the requested access code(s) and admin's permissions.
	 *
	 * @param string $requestedAccess  The serialized requested access code or codes which will match if any of the
	 *                                 codes are in the admin user's admin permissions.
	 *                                 This is a pipe-delimited (`|`) list of access codes.
	 *                                 Example: `C|4`
	 *                                 An empty code asks for no particular permission: any admin holding one passes.
	 * @param string $adminPermissions The serialized admin user's admin permissions.
	 *                                 This is a dot-delimited (`.`) list of access codes.
	 *                                 Example: `C.F.G.L.T.1.X.I.8.K.3.4.U0.U1.U2.U3.6.A.A1.A2.TMP.2.Z.P3.P4.English`
	 * @return bool true if the user has matching permissions, false otherwise.
	 */
	public static function simulateHasAdminPerms($requestedAccess, $adminPermissions)
	{
		if(trim($adminPermissions) === '')
		{
			return false;
		}

		if($requestedAccess === 0)
		{
			$requestedAccess = '0';
		}

		if($adminPermissions === '0' || $adminPermissions === '0.')
		{
			return true;
		}

		$adminPermissionsArray = array_diff(explode('.', $adminPermissions), array(''));

		foreach(explode('|', $requestedAccess) as $requestedAccessCode)
		{
			if($requestedAccessCode === '' ? !empty($adminPermissionsArray) : in_array($requestedAccessCode, $adminPermissionsArray))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * The stored form of admin permission codes, which {@see e_userperms::simulateHasAdminPerms()} reads.
	 *
	 * @param array $permCodes eg. array('A', 'K', '1'), as posted; each is encoded by {@see e_parse::toDB()}, dropped if encoding it again would change it, then split on the dot and trimmed, as the check reads it, before it is judged
	 * @param bool $mayGrantMainAdmin whether the saver is a main admin; if not, a '0' is dropped
	 * @param e_parse $tp the parser that encodes each code
	 * @return string every code followed by a dot (`A.K.1.`), or `0` alone for a main admin
	 */
	public static function serializePerms(array $permCodes, $mayGrantMainAdmin, e_parse $tp)
	{
		$perms = '';

		foreach($permCodes as $posted)
		{
			$encoded = $tp->toDB($posted);

			if($tp->toDB($encoded) !== $encoded)
			{
				continue;
			}

			foreach(explode('.', $encoded) as $code)
			{
				$code = trim($code);

				if($code == '0')
				{
					if($mayGrantMainAdmin)
					{
						return '0';
					}

					continue;
				}

				if($code)
				{
					$perms .= $code.'.';
				}
			}
		}

		return $perms;
	}

	/**
	 * Simulate whether a user has admin permissions to a plugin.
	 *
	 * @param e_db $db The database handle to query installed plugins.
	 * @param string $pluginName The plugin name, not the plugin path like in {@link getperms()}.
	 * @param string $adminPermissions The serialized admin user's admin permissions.
	 *                                 This is a dot-delimited (`.`) list of access codes.
	 *                                 Example: `C.F.G.L.T.1.X.I.8.K.3.4.U0.U1.U2.U3.6.A.A1.A2.TMP.2.Z.P3.P4.English`
	 * @return bool true if the user has matching permissions, false otherwise.
	 */
	public static function simulateHasPluginAdminPerms($db, $pluginName, $adminPermissions)
	{
		$arg = "0";
		$pluginId = $db->createQueryBuilder()
			->select('plugin_id')
			->from('plugin')
			->where('plugin_path', $pluginName)
			->limit(1)
			->fetchOne();
		if($pluginId !== null)
		{
			$arg = 'P' . $pluginId;
		}
		return self::simulateHasAdminPerms($arg, $adminPermissions);
	}
}
