<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2012 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *	e107 DB authorisation for alt_auth plugin
 *
 * $URL$
 * $Id$
 */

/**
 *	e107 Alternate authorisation plugin
 *
 *	@package	e107_plugins
 *	@subpackage	alt_auth
 *	@version 	$Id$;
 *
 *	This connects to a 'foreign' e107 user database to validate the user
 */

/* 
	return values
	AUTH_NOCONNECT 		= unable to connect to db
	AUTH_NOUSER			= user not found	
	AUTH_BADPASSWORD	= supplied password incorrect

	AUTH_SUCCESS 		= valid login
*/

class auth_login_e107db extends alt_auth_base
{
	public	$Available = FALSE;		// Flag indicates whether DB connection available
	public	$ErrorText;				// e107 error string on exit
	private $conf;					// Configuration parameters

	
	/**
	 *	Read configuration, initialise connection to remote e107 database
	 *
	 *	@return void result code
	 */
	public function __construct()
	{
		$this->ErrorText = '';
		$this->conf = $this->altAuthGetParams('e107db');
		$this->Available = TRUE;
	}



	/**
	 *	Retrieve and construct error strings
	 *
	 *	@todo - test whether reconnect to DB is required (shouldn't be)
	 */
	private function makeErrorText($extra = '')
	{
		$this->ErrorText = $extra;
		//global $mySQLserver, $mySQLuser, $mySQLpassword, $mySQLdefaultdb, $sql;
		//$sql->db_Connect($mySQLserver, $mySQLuser, $mySQLpassword, $mySQLdefaultdb);
	}


	/**
	 *	Validate login credentials
	 *
	 *	@param string $uname - The user name requesting access
	 *	@param string $pass - Password to use (usually plain text)
	 *	@param pointer &$newvals - pointer to array to accept other data read from database
	 *	@param boolean $connect_only - TRUE to simply connect to the database
	 *
	 *	@return int result (AUTH_xxxx)
	 *
	 *	On a successful login, &$newvals array is filled with the requested data from the server
	 */
	public function login($uname, $pword, &$newvals, $connect_only = FALSE)
	{
		//Attempt to open connection to sql database

	/*	if(!$res = mysql_connect($this->conf['e107db_server'], $this->conf['e107db_username'], $this->conf['e107db_password']))
		{
			$this->makeErrorText('Cannot connect to remote server');
			return AUTH_NOCONNECT;
		}


		if(!mysql_select_db($this->conf['e107db_database'], $res))
		{
			mysql_close($res);
			$this->makeErrorText('Cannot connect to remote DB');
			return AUTH_NOCONNECT;
		}
		if ($connect_only) return AUTH_SUCCESS;		// Test mode may just want to connect to the DB
	  */

		$server = $this->conf['e107db_server'].':'.varset($this->conf['e107db_port'], 3306);

		$db = e107::getDb('alt_auth_e107db');

		if(!$db->connect($server, $this->conf['e107db_username'], $this->conf['e107db_password'], true)
			|| !$db->database($this->conf['e107db_database'], '', false))
		{
			$this->makeErrorText('Cannot connect to remote DB; '.$db->getLastErrorText());
			return AUTH_NOCONNECT;
		}



		$sel_fields = array();
		// Make an array of the fields we want from the source DB
		foreach($this->conf as $k => $v)
		{
			if ($v && (strpos($k,'e107db_xf_') === 0))
			{
				$sel_fields[] = (string) substr($k,strlen('e107db_xf_'));
			}
		}

		$filterClass = intval(varset($this->conf['e107db_filter_class'], e_UC_PUBLIC));
		if (($filterClass != e_UC_PUBLIC) && (!in_array('user_class',$sel_fields)))
		{
			$sel_fields[] = 'user_class';
		}

		$sel_fields[] = 'user_password';
		$user_field = 'user_loginname';


		$columns = array();
		foreach($sel_fields as $field)
		{
			$column = $db->quoteIdentifier($field);
			if($column === false)
			{
				$this->makeErrorText('Invalid field name in alt_auth e107db configuration');
				return AUTH_NOCONNECT;
			}
			$columns[] = $column;
		}

		$table = $db->quoteIdentifier($this->conf['e107db_prefix']."user");
		$userColumn = $db->quoteIdentifier($user_field);

		if($table === false || $userColumn === false)
		{
			$this->makeErrorText('Invalid table prefix in alt_auth e107db configuration');
			return AUTH_NOCONNECT;
		}

		//Get record containing supplied login name
		$qry = "SELECT ".implode(',', $columns).", ".$userColumn." AS alt_auth_name FROM ".$table." WHERE ".$userColumn." = :uname AND `user_ban` = 0";

		// Permanent raw-SQL boundary: kept as bound execute() (sanctioned, non-deprecated API) - foreign-DB dynamic identifiers (prefix+'user' table, xf_ columns) validated fail-closed via quoteIdentifier(), :uname bound; the error-vs-no-row guard below distinguishes a query ERROR (AUTH_NOCONNECT) from an empty result (AUTH_NOUSER), which builder fetch (array() for both) cannot preserve.
		if($db->execute($qry, array('uname' => $uname)) === false)
		{
			$this->makeErrorText('Lookup query failed');
			return AUTH_NOCONNECT;
		}

		$rows = array();
		while ($found = $db->fetch('both'))
		{
			$rows[] = $found;
		}

		if (!$row = $this->rowNamed($rows, $uname))
		{
			$this->makeErrorText('User not found');
			return AUTH_NOUSER;
		}

	//	mysql_close($res);				// Finished with 'foreign' DB now

		// Got something from the DB - see whether password valid
		require_once(e_PLUGIN.'alt_auth/extended_password_handler.php');		// This auto-loads the 'standard' password handler as well
		$pass_check = new ExtendedPasswordHandler();

		$passMethod = $pass_check->passwordMapping($this->conf['e107db_password_method']);
		if ($passMethod === FALSE) 
		{
			$this->makeErrorText('Password error - invalid method');
			return AUTH_BADPASSWORD;
		}

		$pwFromDB = $row['user_password'];					// Password stored in DB

		if ($pass_check->checkPassword($pword, $uname, $pwFromDB, $passMethod) !== PASSWORD_VALID)
		{
			$this->makeErrorText('Password incorrect');
			return AUTH_BADPASSWORD;
		}

		// Valid user - check he's in an appropriate class
		if ($filterClass != e_UC_PUBLIC)
		{
			$tmp = explode(',', $row['user_class']);
			if (!in_array($filterClass, $tmp))
			{
				$this->makeErrorText('Userc not found');
				return AUTH_NOUSER;			// Treat as non-existent user
			}
			unset($tmp);
		}

		// Now copy across any values we have selected
		foreach($this->conf as $k => $v)
		{
			if ($v && (strpos($k,'e107db_xf_') === 0))
			{
				$f = (string) substr($k,strlen('e107db_xf_'));
				if (isset($row[$f])) $newvals[$f] = $row[$f];
			}
		}
		$this->makeErrorText('');		// Success - just reconnect to E107 DB if needed
		return AUTH_SUCCESS;
	}
}

