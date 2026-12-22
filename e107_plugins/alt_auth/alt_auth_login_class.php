<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2011 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Alternate login
 *
 * $URL$
 * $Id$
 * 
 */

/**
 *	e107 Alternate authorisation plugin
 *
 *	@package	e107_plugins
 *	@subpackage	alt_auth
 *	@version 	$Id$;
 */

define('AA_DEBUG',FALSE);
define('AA_DEBUG1',FALSE);


//TODO convert to class constants (but may be more useful as globals, perhaps within a general login manager scheme)
$authConst = array(
	'AUTH_SUCCESS'       => -1,
	'AUTH_NOUSER'        => 1,
	'AUTH_BADPASSWORD'   => 2,
	'AUTH_NOCONNECT'     => 3,
	'AUTH_UNKNOWN'       => 4,
	'AUTH_NOT_AVAILABLE' => 5,
	'AUTH_NORESOURCE'    => 6,		// Used to indicate => for example => that a required PHP module isn't loaded
);

foreach($authConst as $def => $val)
{
	if(!defined($def))
	{
		define($def, $val);
	}
}

/**
 *	Methods used by a number of alt_auth classes.
 *	The login authorisation classes are descendants of this one.
 *	Admin functions also use it - a little extra overhead by including this file, but less of a problem for admin
 */
class alt_auth_base
{
	public function __construct()
	{
	}


	/**
	 *	Get configuration parameters for an authentication method
	 *
	 *	@param string $prefix - the method
	 *
	 *	@return array
	 */
	public function altAuthGetParams($prefix)
	{
		$sql = e107::getDb();

		$sql->select('alt_auth', '*', "auth_type = '".$sql->escape($prefix)."' ");
		$parm = array();
		while($row = $sql->fetch())
		{
			$parm[$row['auth_parmname']] = base64_decode(base64_decode($row['auth_parmval']));
		}
		return $parm;
	}

	/**
	 * Loads an authentication method's file and names the login class it declares: auth_login_<method>, or auth_login where the file declares only that.
	 *
	 * @param string $method e.g. 'ldap', the start of its _auth.php file's name
	 * @return string
	 */
	protected function authLoginClass($method)
	{
		require_once(e_PLUGIN.'alt_auth/'.$method.'_auth.php');

		$class = 'auth_login_'.$method;

		return class_exists($class, false) ? $class : 'auth_login';
	}

	/**
	 * Whether two names are the same, apart from capital letters.
	 *
	 * @param string $one
	 * @param string $other
	 * @return bool
	 */
	protected function isSameName($one, $other)
	{
		$tp = e107::getParser();

		return $tp->ustrtolower($one) === $tp->ustrtolower($other) && $tp->ustrtoupper($one) === $tp->ustrtoupper($other);
	}

	/**
	 * Picks the account a name belongs to from those another program's database matched, which can include names with other accents or trailing spaces.
	 *
	 * @param array[] $rows each with its account's name as alt_auth_name
	 * @param string $name
	 * @return array|null null when none has exactly this name, apart from capital letters
	 */
	protected function rowNamed(array $rows, $name)
	{
		foreach ($rows as $row)
		{
			if ($this->isSameName((string) $row['alt_auth_name'], $name))
			{
				return $row;
			}
		}

		return null;
	}
}


class alt_login extends alt_auth_base
{
	protected $e107;
	public $loginResult = false;

	public function __construct($method, &$username, &$userpass)
	{
		$this->e107 = e107::getInstance();
		$newvals=array();

		if ($method == 'none')
		{
			$this->loginResult = AUTH_NOCONNECT;
			return;
		}

		$class = $this->authLoginClass($method);
		$_login = new $class;

		if(isset($_login->Available) && ($_login->Available === FALSE))
		{	// Relevant auth method not available (e.g. PHP extension not loaded)
			$this->loginResult = AUTH_NOT_AVAILABLE;
			return;
		}

		$login_result = $_login->login($username, $userpass, $newvals, FALSE);

		if($login_result === AUTH_SUCCESS )
		{
			require_once (e_HANDLER.'user_handler.php');
			require_once(e_HANDLER.'validator_class.php');

			$acceptedName = $username;
			if (MAGIC_QUOTES_GPC == FALSE)
			{
				$username = e107::getParser()->toDB($username);
			}
			$username = preg_replace("/\sOR\s|\=|\#/", "", $username);
			$username = (string) substr($username, 0, e107::getPref('loginname_maxlength'));

			$aa_sql = e107::getDb('aa');
			$userMethods = new UserHandler;
			$db_vals = array('user_password' => $aa_sql->escape($userMethods->HashPassword($userpass,$username)));
			$xFields = array();					// Possible extended user fields
			
			// See if any of the fields need processing before save
			if (isset($_login->copyMethods) && count($_login->copyMethods))
			{
				foreach ($newvals as $k => $v)
				{
					if (isset($_login->copyMethods[$k]))
					{
						$newvals[$k] = $this->translate($_login->copyMethods[$k], $v);
						if (AA_DEBUG1) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth convert",$k.': '.$v.'=>'.$newvals[$k],FALSE,LOG_TO_ROLLING);
					}
				}
			}
			foreach ($newvals as $k => $v)
			{
				if (strpos($k,'x_') === 0)
				{	// Extended field
					$k = (string) substr($k,2);
					$xFields['user_'.$k] = $this->toStoredExtendedField('user_'.$k, $v);
				}
				else
				{	// Normal user table
					if (strpos($k,'user_' !== 0)) $k = 'user_'.$k;			// translate the field names (but latest handlers don't need translation)
					$k = strtolower(trim($k));
					if (preg_match('/^[a-z0-9_]+$/', $k) && !($k === 'user_name' && strip_tags((string) $v) !== (string) $v))
					{
						$db_vals[$k] = is_string($v) ? $this->toStoredText($v) : $v;
					}
				}
			}
			if (isset($db_vals['user_class']))
			{
				$db_vals['user_class'] = e107::getUserClass()->classesTakingMembers($db_vals['user_class']);
			}
			$ulogin = new userlogin();
			if (count($xFields))
			{	// We're going to have to do something with extended fields as well - make sure there's an object
				require_once (e_HANDLER.'user_extended_class.php');
				$ue = new e107_user_extended;
				$columns = array_unique(array_merge(array('user_loginname', 'user_email'), array_keys($db_vals)));
				$qry = "SELECT u.user_id,u.".implode(',u.',$columns).", ue.user_extended_id, ue.".implode(',ue.',array_keys($xFields))." FROM `#user` AS u
						LEFT JOIN `#user_extended` AS ue ON ue.user_extended_id = u.user_id
						WHERE ".$ulogin->getLookupQuery($username, FALSE, 'u.');
				if (AA_DEBUG) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","Query: {$qry}[!br!]".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
			}
			else
			{
				$qry = "SELECT * FROM `#user` WHERE ".$ulogin->getLookupQuery($username, FALSE);
			}
			if($aa_sql->gen($qry))
			{ // Existing user - get current data, see if any changes
				$row = $aa_sql->fetch();
				if (!$this->isTheirAccount($row, $acceptedName, isset($db_vals['user_email']) ? $db_vals['user_email'] : '', $userpass, $username))
				{
					e107::getLog()->add('AUTH_04', array('accepted' => $acceptedName, 'user_id' => $row['user_id'], 'user_loginname' => $row['user_loginname']), E_LOG_WARNING);
					$username = $acceptedName;
					$this->loginResult = LOGIN_ABORT;
					return;
				}
				foreach ($db_vals as $k => $v)
				{
					if ($row[$k] == $v) unset($db_vals[$k]);
				}
				if (count($db_vals)) 
				{
					$newUser = array();
					$newUser['data'] = $db_vals;
					validatorClass::addFieldTypes($userMethods->userVettingInfo,$newUser);
					$newUser['WHERE'] = '`user_id`='.$row['user_id'];
					$aa_sql->update('user',$newUser);
					if (AA_DEBUG1) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","User data update: ".print_r($newUser,TRUE),FALSE,LOG_TO_ROLLING);
				}
				foreach ($xFields as $k => $v)
				{
					if ($row[$k] == $v) unset($xFields[$k]);
				}
				if (AA_DEBUG1) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","User data read: ".print_r($row,TRUE)."[!br!]".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
				if (AA_DEBUG) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","User xtnd read: ".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
				if (count($xFields))
				{
					$xArray = array();
					$xArray['data'] = $xFields;
					if ($row['user_extended_id'])
					{
						$ue->addFieldTypes($xArray);		// Add in the data types for storage
						$xArray['_FIELD_TYPES'] = $this->withoutConversion($xArray['_FIELD_TYPES']);
						$xArray['WHERE'] = '`user_extended_id`='.intval($row['user_id']);
						if (AA_DEBUG) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","User xtnd update: ".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
						$aa_sql->update('user_extended',$xArray );
					}
					else
					{	// Never been an extended user fields record for this user
						$xArray['data']['user_extended_id'] = $row['user_id'];
						$ue->addDefaultFields($xArray);		// Add in the data types for storage, plus any default values
						if (AA_DEBUG) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","Write new extended record".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
						$aa_sql->insert('user_extended',$xArray);
					}
				}
			}
			else
			{  // Just add a new user
				
				if (AA_DEBUG) $this->e107->admin_log->addEvent(10,debug_backtrace(),"DEBUG","Alt auth login","Add new user: ".print_r($db_vals,TRUE)."[!br!]".print_r($xFields,TRUE),FALSE,LOG_TO_ROLLING);
				if (!isset($db_vals['user_name'])) $db_vals['user_name'] = $username;
				if (!isset($db_vals['user_loginname'])) $db_vals['user_loginname'] = $username;
				if (!isset($db_vals['user_join'])) $db_vals['user_join'] = time();
				$db_vals['user_class'] = e107::getUserClass()->classesTakingMembers(e107::getPref('initial_user_classes'));
				if (!isset($db_vals['user_signature'])) $db_vals['user_signature'] = '';
				if (!isset($db_vals['user_prefs'])) $db_vals['user_prefs'] = '';
				if (!isset($db_vals['user_perms'])) $db_vals['user_perms'] = '';
				$userMethods->userClassUpdate($db_vals, 'userall');
				$newUser = array();
				$newUser['data'] = $db_vals;
				$userMethods->addNonDefaulted($newUser['data']); 
				validatorClass::addFieldTypes($userMethods->userVettingInfo,$newUser);
				
				$newID = $aa_sql->insert('user',$newUser);
				
				if ($newID !== FALSE)
				{
					if (count($xFields))
					{
						$xFields['user_extended_id'] = $newID;
						$xArray = array();
						$xArray['data'] = $xFields;

						e107::getUserExt()->addDefaultFields($xArray);		// Add in the data types for storage, plus any default values
						$result = $aa_sql->insert('user_extended',$xArray);
						if (AA_DEBUG) e107::getLog()->addEvent(10,debug_backtrace(),'DEBUG','Alt auth login',"Add extended: UID={$newID}  result={$result}",FALSE,LOG_TO_ROLLING);
					}
				}
				else
				{	// Error adding user to database - possibly a conflict on unique fields
					$this->e107->admin_log->addEvent(10,__FILE__.'|'.__FUNCTION__.'@'.__LINE__,'ALT_AUTH','Alt auth login','Add user fail: DB Error '.$aa_sql->getLastErrorText()."[!br!]".print_r($db_vals,TRUE),FALSE,LOG_TO_ROLLING);
					$this->loginResult = LOGIN_DB_ERROR;
					return;
				}
			}
			$this->loginResult = LOGIN_CONTINUE;
			return;
		}
		else
		{	// Failure modes
			switch($login_result)
			{
				case AUTH_NOCONNECT:
					$noconn = e107::getPref('auth_noconn');
					if(varset($noconn, TRUE))
					{
						$this->loginResult = LOGIN_TRY_OTHER;
						return;
					}
					$username=md5('xx_noconn_xx');
					$this->loginResult = LOGIN_ABORT;
					return;
				case AUTH_BADPASSWORD:
				case AUTH_NOUSER:
					$badpass = e107::getPref('auth_badpassword');
					if(varset($badpass, TRUE))
					{
						$this->loginResult = LOGIN_TRY_OTHER;
						return;
					}
					$userpass=md5('xx_badpassword_xx');
					$this->loginResult = LOGIN_ABORT;					// Not going to magically be able to log in!
					return;
			}
		}
		$this->loginResult = LOGIN_ABORT;			// catch-all just in case
		return;
	}


	/**
	 * Converts a detail an external source gave to what e107's own forms would have stored for it from someone who may not post HTML. Text that another e107 site already converted is not converted twice.
	 *
	 * @param string $text
	 * @return string
	 */
	private function toStoredText($text)
	{
		return e107::getParser()->toDB(str_replace('&quot;', '"', $text), false, false, 'no_html');
	}


	/**
	 * {@see alt_login::toStoredText()} for an extended field. A list, in JSON or as e107 writes one, stays a list, and only the texts and names in it that have tags are converted.
	 *
	 * @param string $field its column, e.g. 'user_country'
	 * @param mixed $value
	 * @return mixed
	 */
	private function toStoredExtendedField($field, $value)
	{
		if (!is_string($value))
		{
			return $value;
		}

		$type = strtolower((string) e107::getUserExt()->getDBFieldType($field));

		$mayBeList = in_array($type, array('array', 'json'), true) && preg_match('/^(\[|\{|array\b)/i', $value);
		$list = $mayBeList ? e107::unserialize($value) : null;
		if (!is_array($list))
		{
			return $this->toStoredText($value);
		}

		$stored = $this->toStoredList($list);

		return ($stored === $list && strip_tags($value) === $value) ? $value : (string) json_encode($stored);
	}


	/**
	 * @param array $list
	 * @return array
	 */
	private function toStoredList(array $list)
	{
		$stored = array();
		foreach ($list as $name => $item)
		{
			$stored[$this->withTagsAsText($name)] = is_array($item) ? $this->toStoredList($item) : $this->withTagsAsText($item);
		}

		return $stored;
	}


	/**
	 * @param mixed $item
	 * @return mixed
	 */
	private function withTagsAsText($item)
	{
		return (is_string($item) && strip_tags($item) !== $item) ? $this->toStoredText($item) : $item;
	}


	/**
	 * @param array $types storage type by column, for values {@see alt_login::toStoredText()} has already converted
	 * @return array the same, with none that converts them a second time
	 */
	private function withoutConversion(array $types)
	{
		return array_replace($types, array_fill_keys(array_keys($types, 'todb', true), 'string'));
	}


	/**
	 * Whether the local account found for a name an external source accepted belongs to that person, rather than having a name or an address that only resembles theirs.
	 *
	 * @param array $account its user_loginname, user_email and user_password as stored
	 * @param string $name as the source accepted it
	 * @param string $email the address the source gave for that person, '' when it gave none
	 * @param string $password the one the source accepted
	 * @param string $lookedUp the name in the form the account was found by, which is also the one its salted password is stored under
	 * @return bool
	 */
	private function isTheirAccount(array $account, $name, $email, $password, $lookedUp)
	{
		if ($this->isStoredFormOf($account['user_loginname'], $name))
		{
			return true;
		}

		$ownsAddress = ($email === '') ? (int) e107::getPref('allowEmailLogin') === 1 : $this->isStoredFormOf($email, $name);
		if ($ownsAddress && $this->isStoredFormOf($account['user_email'], $name))
		{
			return true;
		}

		$userMethods = e107::getUserSession();

		return $userMethods->CheckPassword($password, $account['user_loginname'], $account['user_password']) !== PASSWORD_INVALID
			|| $userMethods->CheckPassword($password, $lookedUp, $account['user_password']) !== PASSWORD_INVALID;
	}


	/**
	 * Whether a stored name or address is the typed one, apart from capital letters.
	 *
	 * @param string $stored as {@see e_parse::toDB()} encoded it, or with the number sign of an entity taken out as login names have it
	 * @param string $typed
	 * @return bool
	 */
	private function isStoredFormOf($stored, $typed)
	{
		$decoded = html_entity_decode(preg_replace('/&(?=\d+;)/', '&#', (string) $stored), ENT_QUOTES, 'UTF-8');

		return $this->isSameName($decoded, $typed);
	}


	// Function to implement copy methods
	public function translate($method, $word)
	{
		$tp = e107::getParser();
		switch ($method)
		{
			case 'bool1' :
				switch ($tp->ustrtoupper($word))
				{
					case 'TRUE' : return TRUE;
					case 'FALSE' : return FALSE;
				}
				return $word;
			case 'ucase' :
				return $tp->ustrtoupper($word);
			case 'lcase' :
				return $tp->ustrtolower($word);
			case 'ucfirst' :
				return ucfirst($word);						// TODO: Needs changing to utf-8 function
			case 'ucwords' :
				return ucwords($word);						// TODO: Needs changing to utf-8 function
			case 'none' :
				return $word;
		}
	}

}

