<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2012 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *	LDAP authorisation for alt_auth plugin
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
 */

class auth_login_ldap extends alt_auth_base
{
	private	$server;		// The LDAP server (array of possible servers)
	private $dn;			// LDAP domain
	private $ou;			// LDAP OU
	private	$usr;			// User name to log on to server
	private $pwd;			// Password to log on to server
	private $serverType;	// Server type = LDAP/AD/eDirectory
	public	$ldapErrorCode;	// LDAP error code on exit
	public	$ldapErrorText;	// LDAP error string on exit
	public	$ErrorText;		// e107 error string on exit
	private	$connection;	// LDAP resource for connection
	private	$ldapVersion;	// Version of LDAP to use
	public	$Available = FALSE;		// Flag indicates whether DB connection available
	private	$filter;		// Filter for eDirectory search
	private	$copyAttribs; 	// Any attributes which are to be copied on successful login
	private	$result;
	public	$copyMethods;	// Methods which are to be used to copy attributes



	/**
	 *	Read configuration, initialise connection to LDAP database
	 *
	 *	{@see auth_login_ldap::$Available} says whether it worked.
	 */
	public function __construct()
	{
		$this->copyAttribs = array();
		$this->copyMethods = array();
		$ldap = $this->altAuthGetParams('ldap');

		foreach ($ldap as $name => $value)
		{
			if ((strpos($name, 'ldap_xf_') === 0) && $value)
			{
				$this->copyAttribs[substr($name, strlen('ldap_xf_'))] = strtolower($value);
			}
			elseif ((strpos($name, 'ldap_pm_') === 0) && $value && ($value != 'none'))
			{
				$this->copyMethods[substr($name, strlen('ldap_pm_'))] = $value;
			}
		}
		$this->server = explode(',', varset($ldap['ldap_server']));
		$this->serverType = varset($ldap['ldap_servertype']);
		$this->dn = varset($ldap['ldap_basedn']);
		$this->ou = varset($ldap['ldap_ou']);
		$this->usr = varset($ldap['ldap_user']);
		$this->pwd = varset($ldap['ldap_passwd']);
		$this->ldapVersion = varset($ldap['ldap_version']);
		$this->filter = varset($ldap['ldap_edirfilter']);

		if (!function_exists('ldap_connect'))
		{
			return;
		}

		if (!$this->connect())
		{
			return;
		}
		$this->Available = TRUE;
	}


	/**
	 *	Retrieve and construct error strings
	 */
	private function makeErrorText($extra = '')
	{
		$this->ldapErrorCode = ldap_errno($this->connection);
		$this->ldapErrorText = ldap_error($this->connection);
		$this->ErrorText = $extra . ' ' . $this->ldapErrorCode . ': ' . $this->ldapErrorText;
	}


	/**
	 *	Connect to the LDAP server
	 *
	 *	@return boolean TRUE for success, FALSE for failure
	 */
	public function connect()
	{
		foreach ($this->server as $key => $host)
		{
			$this->connection = ldap_connect($host);
			if ($this->connection)
			{
				if ($this->ldapVersion == 3 || $this->serverType == "ActiveDirectory")
				{
					@ldap_set_option($this->connection, LDAP_OPT_PROTOCOL_VERSION, 3);
				}
				return true;
			}
		}

		$this->ldapErrorCode = -1;
		$this->ldapErrorText = "Unable to connect to any server";
		$this->ErrorText = $this->ldapErrorCode . ': ' . $this->ldapErrorText;
		return false;
	}


	/**
	 *	Close the connection to the LDAP server
	 */
	public function close()
	{
		if (!@ldap_unbind($this->connection))
		{
			$this->makeErrorText(); // Read the error code and explanatory string
			return false;
		}
		else
		{
			return true;
		}
	}


	/**
	 *	Validate login credentials
	 *
	 *	@param string $uname - The user name requesting access
	 *	@param string $pass - Password to use (usually plain text)
	 *	@param pointer &$newvals - pointer to array to accept other data read from database
	 *	@param boolean $connect_only - TRUE to simply connect to the server
	 *
	 *	@return integer result (AUTH_xxxx)
	 *
	 *	On a successful login, &$newvals array is filled with the requested data from the server
	 */
	function login($uname, $pass, &$newvals, $connect_only = false)
	{
		/* Construct the full DN, eg:-
		** "uid=username, ou=People, dc=orgname,dc=com"
		*/
		// echo "Login to server type: {$this->serverType}<br />";
		$current_filter = "";
		$nameIsHidden = false;
		if ($this->serverType == "ActiveDirectory")
		{
			$checkDn = $uname . '@' . $this->dn;
			// added by Father Barry Keal
			// $current_filter = "(sAMAccountName={$uname})"; for pre windows 2000
			$current_filter = '(userprincipalname=' . ldap_escape($checkDn, '', LDAP_ESCAPE_FILTER) . ')'; // for 2000 +
			// end add by Father Barry Keal
		}
		else
		{
			if ($this->usr != '' && $this->pwd != '')
			{
				$this->result = ldap_bind($this->connection, $this->usr, $this->pwd);
			}
			else
			{
				$this->result = ldap_bind($this->connection);
			}
			if ($this->result === false)
			{
				// echo "LDAP bind failed<br />";
				$this->makeErrorText(); // Read the error code and explanatory string
				return AUTH_NOCONNECT;
			}
			// In ldap_auth.php, should look like this instead for eDirectory
			// $query = ldap_search($this -> connection, $this -> dn, "cn=".$uname);
			$nameAttribute = ($this->serverType == "eDirectory") ? 'cn' : 'uid';
			$current_filter = '(' . $nameAttribute . '=' . ldap_escape($uname, '', LDAP_ESCAPE_FILTER) . ')';
			if ($this->serverType == "eDirectory")
			{
				$current_filter = '(&' . $current_filter . $this->filter . ')';
			}
			// echo "LDAP search: {$this->dn}, {$current_filter}<br />";
			$query = ldap_search($this->connection, $this->dn, $current_filter);

			if ($query === false)
			{
				// Could not perform query to LDAP directory
				echo "LDAP - search for user failed<br />";
				$this->makeErrorText(); // Read the error code and explanatory string
				return AUTH_NOCONNECT;
			}
			else
			{
				$query_result = ldap_get_entries($this->connection, $query);

				if ($query_result["count"] != 1)
				{
					if ($connect_only) return AUTH_SUCCESS;
					else return AUTH_NOUSER;
				}
				elseif (!$connect_only && !$this->isNamed($query_result[0], $nameAttribute, $uname))
				{
					return AUTH_NOUSER;
				}
				else
				{
					$checkDn = $query_result[0]["dn"];
					$nameIsHidden = empty($query_result[0][$nameAttribute]);
					$this->close();
					$this->connect();
				}
			}
		}
		// Try and connect...
		$this->result = ldap_bind($this->connection, $checkDn, $pass);
		if ($this->result)
		{
			// Connected OK - login credentials are fine!
			// But bind can return success even if no password! Does reject an invalid password, however
			if ($connect_only) return AUTH_SUCCESS;
			if (trim($pass) == '') return AUTH_BADPASSWORD; // Pick up a blank password
			if ($nameIsHidden && !$this->isNamedInOwnEntry($checkDn, $nameAttribute, $uname)) return AUTH_NOUSER;
			if (count($this->copyAttribs) == 0) return AUTH_SUCCESS; // No attributes required - we're done
			$ldap_attributes = array_values(array_unique($this->copyAttribs));
			if ($this->serverType == "ActiveDirectory")
			{	// If we are using AD then build up the full string from the fqdn
				$checkDn = 'DC=' . implode(',DC=', explode('.', $this->dn));
				if ($this->ou != '')
				{
					$checkDn = $this->ou . ',' . $checkDn;
				}
			}
			$this->result = ldap_search($this->connection, $checkDn, $current_filter, $ldap_attributes);
			if ($this->result)
			{
				$entries = ldap_get_entries($this->connection, $this->result);
				if (is_array($entries) && $entries['count'] == 1)
				{
					for ($j = 0; $j < $entries[0]['count']; $j++)
					{
						$k = $entries[0][$j];			// LDAP attribute name
						$tlv = $entries[0][$k];			// Array of LDAP data
						if (is_array($tlv) && count($tempKeys = array_keys($this->copyAttribs,$k))) // This bit executed if we've successfully got some data. Key is the attribute name, then array of data
						{
							foreach ($tempKeys as $tk)		// Single LDAP attribute may be mapped to several fields
							{
//								$newvals[$tk] = $this->translate($tlv[0]); // Just grab the first value
								$newvals[$tk] = $tlv[0]; // Just grab the first value
							}
						}
					}
				}
			}

				return AUTH_SUCCESS;
		}
		else
		{
			/* Login failed. Return error code.
			** The common error codes and reasons are listed below :
			** (for iPlanet, other servers may differ)
			** 19 - Account locked out (too many invalid login attempts)
			** 32 - User does not exist
			** 49 - Wrong password
			** 53 - Account inactive (manually locked out by administrator)
			*/
			$this->makeErrorText(); // Read the error code and explanatory string

			switch ($this->ldapErrorCode)
			{
				case 32 :
					return AUTH_NOUSER;
				case 49 :
					return AUTH_BADPASSWORD;
			}
			// return error code as if it never connected, maybe change that in the future
			return AUTH_NOCONNECT;
		}
	}


	/**
	 * {@see auth_login_ldap::isNamed()} for the entry as the person signing in may read it, which often shows more than the search account sees.
	 *
	 * @param string $dn the entry the connection is bound as
	 * @param string $attribute in lower case
	 * @param string $name
	 * @return bool true too when the entry cannot be read
	 */
	private function isNamedInOwnEntry($dn, $attribute, $name)
	{
		$result = @ldap_read($this->connection, $dn, '(objectclass=*)', array($attribute));
		$entries = $result ? ldap_get_entries($this->connection, $result) : array('count' => 0);

		return $entries['count'] != 1 || $this->isNamed($entries[0], $attribute, $name);
	}


	/**
	 * Whether a directory entry has exactly the typed name, apart from capital letters, where the directory also matches one with other spaces or accents. When the entry does not show its name, any name without extra spaces counts.
	 *
	 * @param array $entry one entry of ldap_get_entries()
	 * @param string $attribute in lower case
	 * @param string $name
	 * @return bool
	 */
	private function isNamed(array $entry, $attribute, $name)
	{
		if (empty($entry[$attribute]))
		{
			return $name === trim(preg_replace('/ +/', ' ', $name));
		}

		$names = $entry[$attribute];
		unset($names['count']);

		foreach ($names as $known)
		{
			if ($this->isSameName($known, $name))
			{
				return true;
			}
		}

		return false;
	}
}
