<?php
/*
* e107 website system
*
* Copyright (C) 2008-2012 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
* Extended user field handler
*
*/

use e107\Database\SqlFragment;

if (!defined('e107_INIT')) { exit; }

/**
 *	Extended user field handler
 *
 *	@todo: - change some routines to access the cached variables rather than DB
 *	@todo: Remove setting up of _FIELD_TYPES array (may be necessary, since UEF data structure not fixed)
 *	@todo: Consider changing field type constants to class constants
 *	@todo - cache field structure (already done in a different way in e107::user() in class2.php line 1387 or so)
 *	@todo - class variables - confirm whether public/protected assignments are correct
 *	@todo - consider whether to split system and non-system fields

Code uses two tables:
	user_extended_struct - individual field definitions, one record per field
	user_extended - actual field data, one record per user

@todo: Should user_extended_validate_entry() check DB for DB-type fields?

*/

e107::coreLan('user_extended');


/**
 *
 */
class e107_user_extended
{
	/** the parameters that a field's include text may hold, besides aria-* */
	const INCLUDE_PARAMETERS = array('accesskey', 'autocapitalize', 'autocomplete', 'autocorrect', 'class', 'col', 'cols', 'dir', 'disabled', 'inputmode', 'lang', 'max', 'maxlength', 'min', 'minlength', 'pattern', 'placeholder', 'readonly', 'required', 'rows', 'size', 'spellcheck', 'step', 'style', 'tabindex', 'title', 'wrap');

	public $user_extended_types;	// Text description corresponding to each field type
	private $extended_xml 		= FALSE;
	public $typeArray;				// Cross-reference between names of field types, and numeric ID (must be public)
	private $reserved_names;		// List of field names used in main user DB - not allowed in extended DB
	public $fieldDefinitions    = array();	// Array initialised from DB by constructor - currently all fields
	public $catDefinitions;			// Categories
	private $nameIndex          = array();	// Array for field name lookup - initialised by constructor
	public $systemCount         = 0;		// Count of system fields - always zero ATM
	public $userCount           = 0;			// Count of non-system fields
	private $fieldAttributes   	= array(); // Field Permissionss with field name as key.
	private $catAttributes      = array();
	private $lastError;

	/** @var array tables of core and the bundled plugins that hold what is not for everybody: true for the whole table, or the columns */
	private static $privateDbFields = array(
		'admin_history'     => true,
		'admin_log'         => true,
		'alt_auth'          => true,
		'audit_log'         => true,
		'banlist'           => true,
		'banner'            => array('banner_clientlogin', 'banner_description', 'banner_ip'),
		'chatbox'           => array('cb_ip', 'cb_message'),
		'comments'          => array('comment_author_email', 'comment_comment', 'comment_ip'),
		'core'              => true,
		'core_media'        => array('media_alt', 'media_caption', 'media_description', 'media_url'),
		'core_media_cat'    => array('media_cat_diz'),
		'dblog'             => true,
		'download'          => array('download_author_email', 'download_description', 'download_mirror', 'download_url'),
		'download_category' => array('download_category_description'),
		'download_requests' => true,
		'faqs'              => array('faq_answer', 'faq_author_ip'),
		'faqs_info'         => array('faq_info_about', 'faq_info_metad'),
		'featurebox'        => array('fb_fields', 'fb_text'),
		'forum'             => array('forum_description'),
		'forum_post'        => true,
		'forum_t'           => array('thread_thread', 'thread_user'),
		'generic'           => true,
		'hero'              => array('hero_bullets', 'hero_description'),
		'mail_content'      => true,
		'mail_recipients'   => true,
		'menus'             => array('menu_parms'),
		'news'              => array('news_body', 'news_extended', 'news_meta_description', 'news_summary'),
		'newsletter'        => array('newsletter_footer', 'newsletter_header', 'newsletter_subscribers', 'newsletter_text'),
		'online'            => true,
		'page'              => array('menu_text', 'page_fields', 'page_metadscr', 'page_text'),
		'page_chapters'     => array('chapter_fields', 'chapter_meta_description'),
		'polls'             => array('poll_ip'),
		'private_msg'       => true,
		'private_msg_block' => true,
		'rss'               => array('rss_text'),
		'session'           => true,
		'submitnews'        => true,
		'tmp'               => true,
		'upload'            => array('upload_description', 'upload_email', 'upload_file'),
		'user'              => array('user_email', 'user_ip', 'user_loginname', 'user_perms', 'user_prefs', 'user_xup'),
		'user_extended'     => true,
		'user_session'      => true,
		'userclass_classes' => array('userclass_description'),
	);

	/** @var string[][] tables whose every row is for everybody, with the columns that hold names */
	private static $publicDbFields = array(
		'news_category'         => array('category_id', 'category_name', 'category_order', 'category_sef'),
		'user'                  => array('user_id', 'user_name'),
		'user_extended_country' => array('country_code', 'country_continent', 'country_iso', 'country_name', 'country_region'),
	);

	public function __construct()
	{
		$constants = array(
			'EUF_CATEGORY'     => 0,
			'EUF_TEXT'         => 1,
			'EUF_RADIO'        => 2,
			'EUF_DROPDOWN'     => 3,
			'EUF_DB_FIELD'     => 4,
			'EUF_TEXTAREA'     => 5,
			'EUF_INTEGER'      => 6,
			'EUF_DATE'         => 7,
			'EUF_LANGUAGE'     => 8,
			'EUF_PREDEFINED'   => 9,    // should be EUF_LIST IMO
			'EUF_CHECKBOX'     => 10,
			'EUF_PREFIELD'     => 11,   // should be EUF_PREDEFINED               => useful when creating fields from e.g. plugin XML
			'EUF_ADDON'        => 12,   // defined within e_user.php addon @todo
			'EUF_COUNTRY'      => 13,   // $frm->country()
			'EUF_RICHTEXTAREA' => 14,   // $frm->bbarea()
		);
		
		foreach($constants as $def => $val)
		{
			if(!defined($def))
			{
				define($def, $val);
			}
		}
		

		$this->typeArray = array(
			'text'          => EUF_TEXT,
			'radio'         => EUF_RADIO,
			'dropdown'      => EUF_DROPDOWN,
			'db field'      => EUF_DB_FIELD,
			'textarea'      => EUF_TEXTAREA,
			'integer'       => EUF_INTEGER,
			'date'          => EUF_DATE,
			'language'      => EUF_LANGUAGE,
			'list'          => EUF_PREDEFINED,
			'checkbox'	    => EUF_CHECKBOX,
			'predefined'    => EUF_PREFIELD, // DON'T USE IT IN PREDEFINED FIELD XML!!! Used in plugin installation routine.
			'addon'         => EUF_ADDON,
			'country'       => EUF_COUNTRY,
			'richtextarea' 	=> EUF_RICHTEXTAREA, 
		);

		$this->user_extended_types = array(
			1 	=> UE_LAN_1,
			2 	=> UE_LAN_2,
			3 	=> UE_LAN_3,
			4 	=> UE_LAN_4,
			5 	=> UE_LAN_5,
			14 	=> UE_LAN_14,
			6 	=> UE_LAN_6,
			7 	=> LAN_DATE,
			8 	=> UE_LAN_8,
			9 	=> UE_LAN_9,
			10 	=> UE_LAN_10,
			13 	=> UE_LAN_13,
		//	12=> UE_LAN_10
			
		);

		//load array with field names from main user table, so we can disallow these
		// user_new, user_timezone deleted for 0.8
		$this->reserved_names = array (
		'id', 'name', 'loginname', 'customtitle', 'password',
		'sess', 'email', 'signature', 'image', 'hideemail',
		'join', 'lastvisit', 'currentvisit', 'chats',
		'comments', 'forums', 'ip', 'ban', 'prefs', 'viewed',
		'visits', 'admin', 'login', 'class', 'baseclasslist', 'perms', 'pwchange',
		'xup'
		);

		$this->init();

	}

	/**
	 * @return null
	 */
	public function init()
	{
		$sql = e107::getDb('ue');

		// Read in all the field and category fields
		// At present we load all fields into common array - may want to split system and non-system
		$this->catDefinitions = array();		// Categories array
		$this->nameIndex = array();				// Index of names => field IDs
		$this->systemCount = 0;
		$this->userCount = 0;

		$rows = $sql->createQueryBuilder()
			->select('*')->from('user_extended_struct')
			->where('user_extended_struct_text', '!=', '_system_')
			->orderBy('user_extended_struct_order', 'ASC')
			->fetchAll();

		foreach($rows as $row)
		{
			$row = $this->withPrintableLabel($row);

			if ($row['user_extended_struct_type'] == 0)
			{	// Its a category
				$id = $row['user_extended_struct_name'];
				$this->catDefinitions[$row['user_extended_struct_id']] = $row;
				$this->catAttributes[$id] = array(
					'read'          => (int) $row['user_extended_struct_read'],
					'write'         => (int) $row['user_extended_struct_write'],
					'applicable'    => (int) $row['user_extended_struct_applicable'],
				);
			}
			elseif(!$this->user_extended_reserved($row['user_extended_struct_name']))
			{	// Its a field definition
				$id = 'user_' . $row['user_extended_struct_name'];

				$row['user_extended_struct_parent'] = (int) $row['user_extended_struct_parent'];

				$this->fieldDefinitions[$row['user_extended_struct_id']] = $row;


				$this->fieldAttributes[$id] = array(
						'read'          => (int) $row['user_extended_struct_read'],
						'write'         => (int) $row['user_extended_struct_write'],
						'type'          => $row['user_extended_struct_type'],
						'values'        => $row['user_extended_struct_values'],
						'parms'         => $row['user_extended_struct_parms'],
						'applicable'    => (int) $row['user_extended_struct_applicable'],
						'required'      => (int) $row['user_extended_struct_required'],
				);

				$this->nameIndex['user_' . $row['user_extended_struct_name']] = $row['user_extended_struct_id'];            // Create name to ID index

				if($row['user_extended_struct_text'] == '_system_')
				{
					$this->systemCount++;
				}
				else
				{
					$this->userCount++;
				}
			}
		}

		return null;
	}





	/**
	 * @param array $row a row of user_extended_struct
	 * @return array the row with its label, and a category's name, as HTML that is ready to print
	 */
	private function withPrintableLabel($row)
	{
		$tp = e107::getParser();
		$row['user_extended_struct_text'] = $tp->storedHtmlWithoutScript($row['user_extended_struct_text'], false);

		if((int) $row['user_extended_struct_type'] === 0)
		{
			$row['user_extended_struct_name'] = $tp->storedHtmlWithoutScript($row['user_extended_struct_name'], false);
		}

		return $row;
	}


	/**
	 * Check read/write access on extended user-fields
	 * @param string $field eg. user_something
	 * @param string $type read|write|applicable
	 * @return boolean true if
	 */
	public function hasPermission($field, $type='read', $classList=null)
	{
		if($classList === null)
		{
			$classList = USERCLASS_LIST;
		}

		if(!isset($this->fieldAttributes[$field][$type]))
		{
			trigger_error('$this->fieldAttributes['.$field.']['.$type.'] was not set', E_USER_NOTICE);
		}

		$class = $this->fieldAttributes[$field][$type];
		return check_class($class, $classList);
	}


	/**
	 * Whether the field's "Allow user to hide" option is on.
	 *
	 * @param string $field eg. user_something
	 * @return bool
	 */
	public function canBeHidden($field)
	{
		$parms = explode('^,^', (string) $this->getFieldAttribute($field, 'parms'));

		return !empty($parms[3]);
	}

	/**
	 * Whether only the member and administrators may see that member's value in a field: the field is Read Only, or the member chose to hide the value.
	 *
	 * @param string $field eg. user_something
	 * @param array $owner that member's row, as {@see e107::user()} returns it
	 * @return bool
	 */
	public function isKeptPrivate($field, $owner)
	{
		return (int) $this->getFieldAttribute($field, 'read') === e_UC_READONLY
			|| ($this->canBeHidden($field) && strpos((string) varset($owner['user_hidden_fields']), '^'.$field.'^') !== false);
	}

	/**
	 * Whether the current viewer may see a member's value in a field; ask this before printing one.
	 *
	 * @param string $field eg. user_something
	 * @param array $owner that member's row, as {@see e107::user()} returns it
	 * @return bool
	 */
	public function isVisibleToViewer($field, $owner)
	{
		$viewer = e107::getUser();
		$isOwner = $viewer->getId() > 0 && $viewer->getId() === (int) varset($owner['user_id']);

		return check_class($this->getFieldAttribute($field, 'read')) && ($viewer->isAdmin() || $isOwner || !$this->isKeptPrivate($field, $owner));
	}



	/**
	 *	Check for reserved field names.
	 *	(Names which clash with the 'normal' user table aren't allowed)
	 *	@param array $name - name of field bweing checked (no 'user_' prefix)
	 *	@return boolean TRUE if disallowed name
	 */
	public function user_extended_reserved($name)
	{
		return (in_array($name, $this->reserved_names));
	}



	// Adds the _FIELD_TYPES array to the data, ready for saving in the DB.

	/**
	 * @param $target
	 * @return void
	 */
	function addFieldTypes(&$target)
	{
		$target['_FIELD_TYPES'] = array();		// We should always want to recreate the array, even if it exists
		foreach ($target['data'] as $k => $v)
		{

		//	if (isset($this->nameIndex[$k]))
		//	{
				if($type = $this->getDbFieldType($k))
				{
					$target['_FIELD_TYPES'][$k] = $type;
				}
		/*		switch ($this->fieldDefinitions[$this->nameIndex[$k]]['user_extended_struct_type'])
				{
					case EUF_TEXT :
					case EUF_DB_FIELD :
					case EUF_TEXTAREA :
					case EUF_RICHTEXTAREA :
					case EUF_DROPDOWN :
					case EUF_DATE :
					case EUF_LANGUAGE :
					case EUF_PREDEFINED :

					case EUF_RADIO :
						$target['_FIELD_TYPES'][$k] = 'todb';
						break;

					case EUF_CHECKBOX :
						$target['_FIELD_TYPES'][$k] = 'array';
						break;


					case EUF_INTEGER :
						$target['_FIELD_TYPES'][$k] = 'int';
						break;
				}*/
		//	}
		}
	}

	/**
	 * Given the field name, returns the database FIELD_TYPE
	 * @param $fieldname
	 * @return string|null
	 */
	public function getDBFieldType($fieldname)
	{
		if(strpos($fieldname, 'user_') !== 0)
		{
		//	$fieldname = 'user_'. $fieldname;
			var_dump($fieldname);
		}

		if (!isset($this->nameIndex[$fieldname]))
		{
			return null;
		}

		$ret = null;

		$index = $this->nameIndex[$fieldname];

		$type = $this->fieldDefinitions[$index]['user_extended_struct_type'];

		$ret = null;

		switch($type)
		{
			case EUF_TEXT :
			case EUF_DB_FIELD :
			case EUF_TEXTAREA :
			case EUF_RICHTEXTAREA :
			case EUF_DROPDOWN :
			case EUF_DATE :
			case EUF_LANGUAGE :
			case EUF_PREDEFINED :
			case EUF_PREFIELD :
			case EUF_COUNTRY :
			case EUF_RADIO :
				$ret = 'todb';
				break;

			case EUF_CHECKBOX :
				$ret = 'array';
				break;

			case EUF_INTEGER :
				$ret = 'int';
				break;

			// admin-ui format 'data' ie. 'str', 'int', 'array';
			case EUF_ADDON :
				$ret = 'JSON';

				if(!empty($this->fieldDefinitions[$index]['user_extended_struct_values']))
				{
					if($tmp = e107::unserialize($this->fieldDefinitions[$index]['user_extended_struct_values']))
					{
						if(isset($tmp['data']))
						{
							$ret = $tmp['data'];
						}

					}

				}

				break;
			}


		return $ret;

	}

	/**
	 * For all UEFs not in the target array, adds the default value
	 * Also updates the _FIELD_TYPES array, so call this last thing before writing to the DB
	 *
	 *	@param $target - pointer to data array
	 */
	public function addDefaultFields(&$target)
	{
		//$target['_FIELD_TYPES'] = array();		// We should always want to recreate the array, even if it exists
		foreach ($this->fieldDefinitions as $k => $defs)
		{
			$f = 'user_'.$defs['user_extended_struct_name'];
			if (!isset($target['data'][$f]) && $this->fieldDefinitions[$k]['user_extended_struct_default'])
			{
				switch ($this->fieldDefinitions[$k]['user_extended_struct_type'])
				{
					case EUF_TEXT :
					case EUF_DB_FIELD :
					case EUF_TEXTAREA :
					case EUF_RICHTEXTAREA :
					case EUF_DROPDOWN :
					case EUF_DATE :
					case EUF_LANGUAGE :
					case EUF_PREDEFINED :

						$target['data'][$f] = $this->fieldDefinitions[$k]['user_extended_struct_default'];
						$target['_FIELD_TYPES'][$f] = 'todb';
						break;
					case EUF_RADIO :
					case EUF_INTEGER :
						$target['data'][$f] = $this->fieldDefinitions[$k]['user_extended_struct_default'];
						$target['_FIELD_TYPES'][$f] = 'int';
						break;
					case EUF_CHECKBOX :
                    	$target['data'][$f] = $this->fieldDefinitions[$k]['user_extended_struct_default'];
						$target['_FIELD_TYPES'][$f] = 'array';
						break;
				}
			}
		}
	}



	// Validate a single extended user field
	// $val is whatever the user entered.
	// $params is the field definition
	// Return FALSE if acceptable, TRUE if fail , error message on regex fail if the message is defined
	/**
	 * @param $val
	 * @param $params
	 * @return array|bool|mixed|string|string[]
	 */
	function user_extended_validate_entry($val, $params)
	{
		$tp = e107::getParser();

		$parms = explode('^,^', $params['user_extended_struct_parms']);
		$requiredField = $params['user_extended_struct_required'] == 1
			&& !$this->isRefusedDbField($params);
		$regex = $tp->toText($parms[1]);
		$regexfail = $tp->toText($parms[2]);
		if(defined($regexfail))
		{
			$regexfail = constant($regexfail);
		}
		if($val == '' && $requiredField)
		{
			return true;
		}

		$type = $params['user_extended_struct_type'];

		switch($type)
		{
			case EUF_DATE :
				if($requiredField && ($val == '0000-00-00'))
				{
					return true;
				}
				break;
		}
		if($regex != "" && $val != "")
		{
			if(!preg_match($regex, $val))
			{
				return $regexfail ? $regexfail : true;
			}
		}

		return false;            // Pass by default here
	}



	/**
	 * Validate all user-modifable extended user fields which are presented.
	 *	Primarily intended to validate data entered by a user or admin
	 *
	 * @param array $inArray is the input data (usually from $_POST or $_POST['ue'], although doesn't have to be) - may have 'surplus' values
	 * @param array $hideArray is a set of possible 'hide' flags
	 * @param boolean $isSignup TRUE causes required fields to be specifically checked, else only data passed is checked
	 * @param string $hiddenBefore the member's stored user_hidden_fields; a field that $inArray leaves out, or that the user may not update, keeps its flag
	 *
	 *	@return array with three potential subkeys:
	 *		'data' - valid data values (key is field name)
	 *			['data']['user_hidden_fields'] is the hidden fields
	 *		'errors' - data values in error
	 *		'errortext' - error message corresponding to erroneous value
	 *
	 *	@todo - make sure admin can edit fields of other users
	 */
	public function userExtendedValidateAll($inArray, $hideArray, $isSignup=FALSE, $hiddenBefore='')
	{
		$tp = e107::getParser();
		
		$eufVals = array();		// 'Answer' array
		$hideFlags = array_fill_keys(array_filter(explode('^', (string) $hiddenBefore)), true);
		
		foreach ($this->fieldDefinitions as $k => $defs)
		{
			$category = $defs['user_extended_struct_parent'];
			if (($category == 0) || ($isSignup && (int) $this->catDefinitions[$category]['user_extended_struct_applicable'] === (int) e_UC_MEMBER && (int) $this->catDefinitions[$category]['user_extended_struct_write'] === (int) e_UC_MEMBER) || (check_class($this->catDefinitions[$category]['user_extended_struct_applicable']) && check_class($this->catDefinitions[$category]['user_extended_struct_write'])))
			{	// Category applicable to user
				
				if (($isSignup && (int) $defs['user_extended_struct_applicable'] === (int) e_UC_MEMBER && (int) $defs['user_extended_struct_write'] === (int) e_UC_MEMBER) || (check_class($defs['user_extended_struct_applicable']) && check_class($defs['user_extended_struct_write'])))
				{	// User can also update field
					$f = 'user_'.$defs['user_extended_struct_name'];
					if (isset($inArray[$f]) || ($isSignup && ($defs['user_extended_struct_required'] == 1)))
					{	// Only allow valid keys
						$val = varset($inArray[$f], FALSE);
						$err = $this->user_extended_validate_entry($val, $defs); 
						if ($err === true)
						{  // General error - usually empty field; could be unacceptable value, or regex fail and no error message defined
							$eufVals['errortext'][$f] = str_replace('[x]',$tp->toHTML(defset($defs['user_extended_struct_text'], $defs['user_extended_struct_text']),FALSE,'defs'),LAN_USER_75);
							$eufVals['errors'][$f] = ERR_GENERIC;
						}
						elseif ($err)
						{	// Specific error message returned - usually regex fail
							$eufVals['errortext'][$f] = $err;
							$eufVals['errors'][$f] = ERR_GENERIC;
						}
						elseif (!$err)
						{
							$eufVals['data'][$f] = $tp->toDB($val);
						}
						unset($hideFlags[$f]);
						if (isset($hideArray[$f]))
						{
							$hideFlags[$f] = true;
						}
					}
				}
			}
		}
		$hidden_fields = implode('^', array_keys($hideFlags));
		if ($hidden_fields != '')
		{
			$hidden_fields = '^'.$hidden_fields.'^';
		}
		$eufVals['data']['user_hidden_fields'] = $hidden_fields;

		return $eufVals;
	}


	/**
	 * Sanitize User submitted user-extended fields.
	 * @param $posted
	 * @return array
	 */
	function sanitizeAll($posted)
	{

		$arr = array();

		foreach($posted as $field => $value)
		{
			$type = $this->getFieldType($field);

			switch($type)
			{

				case EUF_INTEGER :  //integer
					$arr[$field] = (int) $value;
			    break;

				case EUF_TEXT :  //textbox
				case EUF_COUNTRY:
				case EUF_RADIO : //radio
				case EUF_DROPDOWN : //dropdown
				case EUF_PREDEFINED : // predefined list, shown in dropdown
				case EUF_DB_FIELD : //db_field
				case EUF_DATE : //date
				case EUF_LANGUAGE : // language
				case EUF_TEXTAREA : //textarea
				case EUF_PREFIELD:
				case EUF_ADDON:

					$arr[$field] = e107::getParser()->filter($value);
			    break;

				case EUF_CHECKBOX :
					$ticked = e107::getParser()->filter($value);

					if(is_array($ticked) || !preg_match('/^\s*a:\+?\d+:\{/', (string) e107::getParser()->toDB($ticked)))
					{
						$arr[$field] = $ticked;
					}
				break;

				case EUF_RICHTEXTAREA : // rich textarea (using WYSIWYG editor)
					$arr[$field] = e107::getParser()->cleanHtml($value);
				break;

				default:
					e107::getDebug()->log("User extended field: ".$field." is missing a valid field-type.");

			}


		}


		return $arr;


	}



	/**
	 * alias of user_extended_get_categories();
	 *
	 * @return array
	 */
	function getCategories()
	{
		return $this->catDefinitions;
	}

	/**
	 * Return a list of the user-extended categories.
	 * @deprecated Use getCategories() instead.
	 * @param bool $byID
	 * @return array
	 */
	function user_extended_get_categories($byID = TRUE)
	{

	   	$ret = array();
		$sql = e107::getDb('ue');
		
		$rows = $sql->createQueryBuilder()
			->select('*')->from('user_extended_struct')
			->where('user_extended_struct_type', 0)
			->orderBy('user_extended_struct_order', 'ASC')
			->fetchAll();

		$rows = array_map(array($this, 'withPrintableLabel'), $rows);

		if($rows)
		{
			if($byID == TRUE)
			{
				foreach($rows as $row)
				{
					$ret[$row['user_extended_struct_id']][] = $row;
				}
			}
			else
			{
				$ret = $rows;
			}
		}
		return $ret;
	}


	/**
	 * Returns an array of fields for the selected category.
	 * The keys are the field name, minus the 'user_'.
	 * @param string $cat
	 * @return array
	 */
	public function getFields($cat = null)
	{
		return $this->user_extended_get_fieldList($cat, 'user_extended_struct_name');
	}


	// Get the definition of all fields, or those in a specific category, grouped by category ID
	// Reads non-system fields only
	/**
	 * @param $cat
	 * @return array
	 */
	public function user_extended_get_fields($cat = "")
	{
		$list = $this->getFieldList($cat);
		$ret = array();
		foreach($list as $row)
		{
			$ret[$row['user_extended_struct_parent']][] = $row;
		}
		return $ret;
	}


	/**
	 * Get a list of fields in a particular category.
	 * @param string $cat
	 * @param string $indexField
	 * @return array
	 */
	function getFieldList($cat = null, $indexField = 'user_extended_struct_id')
	{
		return $this->user_extended_get_fieldList($cat, $indexField); 	
	}

	/**
	 * @param $listRoot
	 * @return extended_timezones|false
	 */
	private function getFieldTypeClass($listRoot)
	{

		$filename = e_CORE . 'sql/extended_' . $listRoot . '.php';

		if(!is_readable($filename))
		{
			return false;
		}

		require_once($filename);
		$className = 'extended_' . $listRoot;

		if(!class_exists($className))
		{
			return false;
		}

		/** @var extended_timezones $temp */
		$temp = new $className();

		if(!method_exists($className, 'getValue'))
		{
			return false;
		}


		return $temp;
	}
		

	/**
	 * Get the definition of all fields, or those in a specific category, indexed by field ID (or some other field by specifying $indexField)
	 * @param $cat
	 * @param $indexField;
	 * @param $system - include system fields.
	 * @return array
	 */
	function user_extended_get_fieldList($cat = null, $indexField = 'user_extended_struct_id', $system = false)
	{
		if(empty($indexField))
		{
			$indexField = 'user_extended_struct_id';
		}

		$ret = [];

		foreach($this->fieldDefinitions as $row)
		{
			if($cat !== null && ($row['user_extended_struct_parent'] !== (int) $cat))
			{
				continue;
			}

			if($system == false && ($row['user_extended_struct_text'] === '_system_'))
			{
				continue;
			}

			$id = $row[$indexField];
			$ret[$id] = $row;

		}

		return $ret;

		/*
		$sql = e107::getDb('ue');

		$ret = array();

		$more = ($cat != '') ? " AND user_extended_struct_parent = ".intval($cat)." " : "";
		$sys = ($system == false) ? " AND user_extended_struct_text != '_system_' " : "";

		if($sql->select("user_extended_struct", "*", "user_extended_struct_type > 0 {$sys} {$more} ORDER BY user_extended_struct_order ASC"))
		{
			while($row = $sql->fetch())
			{
				$ret[$row[$indexField]] = $row;
			}
		}

		return $ret;*/
	}


	/**
	 * Return the list of user_extended fields. 
	 * @return array
	 */
	function getFieldNames()
	{
		$ret = array();

		foreach($this->fieldDefinitions as $row)
		{
			$ret[] = 'user_'.$row['user_extended_struct_name'];

		}

		return $ret;
	}


	/**
	 * Get the field-type of a given field-name.
	 * @param $field
	 * @return bool|int
	 */
	public function getFieldType($field)
	{

		if(isset($this->fieldAttributes[$field]['type']))
		{
			return (int) $this->fieldAttributes[$field]['type'];
		}

		return false;
	}

	/**
	 * Get the field attributes of a given field-name.
	 * @param string $field
	 * @param string read|write|type|values|parms|applicable
	 * @return false|string
	 */
	public function getFieldAttribute($field, $att)
	{
		if(isset($this->fieldAttributes[$field][$att]))
		{
			return html_entity_decode($this->fieldAttributes[$field][$att]);
		}

		return false;
	}

	/**
	 * Get the category attributes of a given category-name.
	 * @param string $field
	 * @param string read|write|applicable
	 * @return bool|int
	 */
	public function getCategoryAttribute($field, $att)
	{
		if(isset($this->catAttributes[$field][$att]))
		{
			return (int) $this->catAttributes[$field][$att];
		}

		return false;
	}

		/**
	 * Get the field structure values of a given field-name.
	 * @param $field
	 * @return bool|string
	 */
	public function getFieldValues($field)
	{
		if(!empty($this->fieldAttributes[$field]['values']))
		{
			return html_entity_decode($this->fieldAttributes[$field]['values']);
		}

		return false;
	}


	/**
	 * Return a list of all field types.
	 * @return array
	 */
	public function getFieldTypes()
	{
		return $this->user_extended_types;

	}


	// Return the field creation text for a definition
	/**
	 * @param $type
	 * @param $default
	 * @return bool|string
	 */
	function user_extended_type_text($type, $default)
	{
	  $tp = e107::getParser();
	  
	  if(!is_numeric($type))
	  {
	  	return false;
	  }

	  switch ($type)
	  {
		  case EUF_COUNTRY :
		  $db_type = 'VARCHAR(2)';
		  break;

		case EUF_INTEGER :
		  $db_type = 'INT(11)';
		  break;

		case EUF_DATE :
		  $db_type = 'DATE';
		  break;

		case EUF_TEXTAREA:
		case EUF_RICHTEXTAREA :
		case EUF_CHECKBOX :
		  $db_type = 'TEXT';
		 break;

		case EUF_TEXT :
		case EUF_RADIO :
		case EUF_DROPDOWN :
		case EUF_DB_FIELD :
		case EUF_LANGUAGE :
		case EUF_PREDEFINED :


		  $db_type = 'VARCHAR(255)';
		 break;

		 case EUF_PREFIELD: // FIXME Predefined field - this should be assignable from XML typically.
		     $db_type = 'VARCHAR(255)';
		 break;
		 
		case EUF_CATEGORY:
			return '';
		 break;

		 case EUF_ADDON:
		    return 'JSON';
		 break;

		default:
			e107::getMessage()->addDebug("<strong>Unknown type '{$type}' for user extended field.</strong>"); 
			return false;
		break;

	  }
	  if($type != EUF_DB_FIELD && ($type != EUF_TEXTAREA) && ($type != EUF_RICHTEXTAREA) &&  ($type != EUF_CHECKBOX) && !empty($default))
	  {
		$default_text = " DEFAULT '".$tp -> toDB($default, true)."'";
	  }
	  else
	  {
		$default_text = '';
	  }


	  return $db_type.$default_text;
	}


	/**
	 * @param $name
	 * @return int
	 */
	function user_extended_field_exist($name)
	{
	  	$sql = e107::getDb('ue');
		$tp = e107::getParser();
		return $sql->createQueryBuilder()->from('user_extended_struct')
			->where('user_extended_struct_name', $tp -> toDB($name, true))
			->count();
	}

	/**
	 * @return void
	 */
	function clear_cache()
	{
		e107::getCache()->clear_sys('nomd5_extended_struct');
	}

	// For use by plugins to add extended user fields and won't be visible anywhere else

	/**
	 * @param $name
	 * @param $type
	 * @param $default
	 * @param $source
	 * @return bool
	 */
	function user_extended_add_system($name, $type, $default = '', $source = '_system_')
	{
	  return $this->user_extended_add($name, '_system_', $type, $source, '', $default, 0, 255, 255, 255, 0, 0);
	}


	/**
	 * @param $name
	 * @param $text
	 * @param $type
	 * @param $parms
	 * @param $values
	 * @param $default
	 * @param $required
	 * @param $read
	 * @param $write
	 * @param $applicable
	 * @param $order
	 * @param $parent
	 * @return bool
	 */
	function user_extended_add($name, $text='', $type='', $parms='', $values='', $default='', $required='', $read='', $write='', $applicable='', $order='', $parent='')
	{
		
		$sql = e107::getDb('ue');
		$tp = e107::getParser();
		
		$this->clear_cache();
		
		if(is_array($name))
	  	{
			extract($name);
		}

	 	if(!is_numeric($type))
	  	{
			$type = $this->typeArray[$type];
	  	}

		if($this->user_extended_field_exist($name) && $sql->field('user_extended', 'user_'.$name)!==false)
		{
			return true;
		}

		if ($this->user_extended_reserved($name))
		{
			e107::getMessage()->addDebug("Reserved Field");
			return false;
		}

		$field_info = $this->user_extended_type_text($type, $default);

		if($type === EUF_ADDON && !empty($fieldType))
		{
			$field_info = $fieldType;
		}
		
		// wrong type
		if(false === $field_info)
		{
			trigger_error('$field_info is false: '.__METHOD__, E_USER_NOTICE);
			e107::getMessage()->addDebug("\$field_info is false ".__METHOD__);
			return false;
		}
		
		if($order === '' && $field_info)
		{
		  $row = $sql->createQueryBuilder()
			->selectAggregate('MAX', 'user_extended_struct_order', 'maxorder')
			->from('user_extended_struct')
			->fetchRow();
		  if($row && is_numeric($row['maxorder']))
		  {
			  $order = $row['maxorder']+1;
		  }
		}
		// field of type category
		if($field_info)
		{
			// The dynamic column name (user_$name) is validated fail-closed by the
			// schema builder, replacing toDB() string-escaping of an identifier;
			// $field_info is a vouched type fragment derived from the numeric field
			// type. A hostile/invalid name is rejected without injection and the add
			// continues, matching the legacy DB-error path (gen() returned false).
			try
			{
				$schema = $sql->schema();
				$schema->addColumn('user_extended', 'user_'.$name, SqlFragment::raw($field_info));
			}
			catch(InvalidArgumentException $e)
			{
				e107::getMessage()->addDebug($e->getMessage());
			}
		}

			$extStructInsert = array(
		//	'user_extended_struct_id'           => null,
			'user_extended_struct_name'         => $tp -> toDB($name, true),
			'user_extended_struct_text'         => (string) $tp -> toDB($text, true),
			'user_extended_struct_type'         => (int) $type,
			'user_extended_struct_parms'        => (string) $tp -> toDB($parms, true),
			'user_extended_struct_values'       => ($type === EUF_ADDON) ? (string) $values : (string) $tp -> toDB($values, true),
			'user_extended_struct_default'      => (string) $tp -> toDB($default, true),
			'user_extended_struct_read'         => (int) $read,
			'user_extended_struct_write'        => (int) $write,
			'user_extended_struct_required'     => (int) $required,
			'user_extended_struct_signup'       => '0',
			'user_extended_struct_applicable'   => (int) $applicable,
			'user_extended_struct_order'        => (int) $order,
			'user_extended_struct_parent'       => (int) $parent
			);


		if(!$this->user_extended_field_exist($name))
		{

			$sql->createQueryBuilder()->insert('user_extended_struct')
				->valuesTyped($extStructInsert)->execute();
			$this->init(); // rebuild the list.

		//	$sql->insert('user_extended_struct',"null,'".$tp -> toDB($name, true)."','".$tp -> toDB($text, true)."','".intval($type)."','".$tp -> toDB($parms, true)."','".$tp -> toDB($values, true)."', '".$tp -> toDB($default, true)."', '".intval($read)."', '".intval($write)."', '".intval($required)."', '0', '".intval($applicable)."', '".intval($order)."', '".intval($parent)."'");
		}

		if($this->user_extended_field_exist($name))
		{
		    return true;
		}

		trigger_error("Extended User Field ".$name." doesn't exist", E_USER_NOTICE);

		return false;
	}


	/**
	 * @param $id
	 * @param $name
	 * @param $text
	 * @param $type
	 * @param $parms
	 * @param $values
	 * @param $default
	 * @param $required
	 * @param $read
	 * @param $write
	 * @param $applicable
	 * @param $parent
	 * @return false|int
	 */
	function user_extended_modify($id, $name, $text, $type, $parms, $values, $default, $required, $read, $write, $applicable, $parent)
	{
		$sql = e107::getDb('ue');
		$tp = e107::getParser();
		
		if ($this->user_extended_field_exist($name))
		{
			$field_info = $this->user_extended_type_text($type, $default);
			// wrong type
			if(false === $field_info) return false;
			
			// field of type category
			if($field_info)
			{
				// Dynamic column name validated fail-closed by the schema builder;
				// $field_info is a vouched type fragment from the numeric field type.
				// A hostile/invalid name is rejected without injection and the modify
				// continues, matching the legacy DB-error path.
				try
				{
					$schema = $sql->schema();
					$schema->modifyColumn('user_extended', 'user_'.$name, SqlFragment::raw($field_info));
				}
				catch(InvalidArgumentException $e)
				{
					e107::getMessage()->addDebug($e->getMessage());
				}
			}
			
			$structFieldTypes = $sql->getFieldTypes('user_extended_struct');
			return $sql->createQueryBuilder()->update('user_extended_struct')
				->setTyped('user_extended_struct_text', $tp -> toDB($text, true), $structFieldTypes['user_extended_struct_text'])
				->setTyped('user_extended_struct_type', (int) $type, $structFieldTypes['user_extended_struct_type'])
				->setTyped('user_extended_struct_parms', $tp -> toDB($parms, true), $structFieldTypes['user_extended_struct_parms'])
				->setTyped('user_extended_struct_values', $tp -> toDB($values, true), $structFieldTypes['user_extended_struct_values'])
				->setTyped('user_extended_struct_default', $tp -> toDB($default, true), $structFieldTypes['user_extended_struct_default'])
				->setTyped('user_extended_struct_required', (int) $required, $structFieldTypes['user_extended_struct_required'])
				->setTyped('user_extended_struct_read', (int) $read, $structFieldTypes['user_extended_struct_read'])
				->setTyped('user_extended_struct_write', (int) $write, $structFieldTypes['user_extended_struct_write'])
				->setTyped('user_extended_struct_applicable', (int) $applicable, $structFieldTypes['user_extended_struct_applicable'])
				->setTyped('user_extended_struct_parent', (int) $parent, $structFieldTypes['user_extended_struct_parent'])
				->where('user_extended_struct_id', (int) $id)
				->execute();
		}

		return false;
	}

	/**
	 * @param $id
	 * @param $name
	 * @return bool
	 */
	function user_extended_remove($id, $name)
	{
		$sql = e107::getDb('ue');
		$tp = e107::getParser();
		
		$this->clear_cache(); 
		if ($this->user_extended_field_exist($name))
		{
			// FIXME - no table structure changes for categories
			// but no good way to detect it right now - ignore the sql error for now, fix it asap
			// Dynamic column name validated fail-closed by the schema builder,
			// replacing toDB() string-escaping of an identifier. A hostile/invalid
			// name is rejected without injection; the struct row is still removed.
			try
			{
				$sql->schema()->dropColumn('user_extended', 'user_'.$name);
			}
			catch(InvalidArgumentException $e)
			{
				e107::getMessage()->addDebug($e->getMessage());
			}
			
			if(is_numeric($id))
			{
				$sql->createQueryBuilder()->delete('user_extended_struct')
					->where('user_extended_struct_id', (int) $id)->execute();
			}
			else
			{
				$sql->createQueryBuilder()->delete('user_extended_struct')
					->where('user_extended_struct_name', $tp -> toDB($id, true))->execute();
			}
			return !($this->user_extended_field_exist($name));
		}

		return false;
	}

	/**
	 * @param $struct
	 * @param $curval
	 * @return string
	 */
	function user_extended_hide($struct, $curval)
	{
		$chk = ($curval) ? " checked='checked' " : "";
		$name = "hide[user_".$struct['user_extended_struct_name']."]";
		return "<input type='checkbox' {$chk} value='1' name='{$name}' />&nbsp;".UE_LAN_HIDE;
	}


	/**
	 * BC alias of renderElement
	 *
	 * @param array $struct
	 * @param mixed $curval
	 * @return array|string
	 */
	function user_extended_edit($struct, $curval)
	{
		return $this->renderElement($struct, $curval);
	}


	/**
	 * Call it before a save writes the rich-text fields a form posted under ue, and leave out the stored texts it returns.
	 * @internal
	 * @param mixed    $posted what the form posted under ue, by column
	 * @param array    $stored the member's stored row, by column
	 * @param callable $draw   draws the fields of the columns it is handed, a list, as the form does and in its order
	 * @return array the stored text of each rich-text field whose element showed it and was posted back untouched, by column
	 */
	public function getUntouchedTexts($posted, array $stored, callable $draw)
	{
		$fields = $this->getFields();
		$columns = array();
		$texts = array();
		$shown = array();

		foreach((array) $posted as $column => $text)
		{
			$name = 'ue['.$column.']';
			$field = (string) substr($column, 5);

			if(isset($fields[$field], $stored[$column]) && $this->getFieldType($column) === EUF_RICHTEXTAREA && $this->isShownAsStored($fields[$field], $stored[$column]))
			{
				$columns[$name] = $column;
				$texts[$name] = $text;
				$shown[$name] = $stored[$column];
			}
		}

		$kept = e107::getForm()->untouchedEditorAreas($texts, $shown, function () use ($draw, $columns)
		{
			call_user_func($draw, array_values($columns));
		});

		$untouched = array();

		foreach($kept as $name => $text)
		{
			$untouched[$columns[$name]] = $text;
		}

		return $untouched;
	}

	/**
	 * @param array $struct the field's definition, as {@see e107_user_extended::getFields()} gives it
	 * @param mixed $curval the field's stored value
	 * @return bool whether {@see e107_user_extended::renderElement()} shows $curval itself, neither trimmed nor replaced by the field's default; false for a value that is not a string
	 */
	private function isShownAsStored($struct, $curval)
	{
		return is_string($curval) && $this->shownValue($struct, $curval) === $curval;
	}

	/**
	 * @param array $struct
	 * @param mixed $curval
	 * @return mixed $curval, trimmed where it is not an array, or the field's default where that leaves nothing
	 */
	private function shownValue($struct, $curval)
	{
		$curval = is_array($curval) ? $curval : trim($curval);

		if(empty($curval) && !empty($struct['user_extended_struct_default']))
		{
			$curval = $struct['user_extended_struct_default'];
		}

		return $curval;
	}

	/**
	 * @param array $struct
	 * @param mixed $curval
     * @param array $opts class and placeholder for the element; shown for a plugin's field, see {@see e_form::withShownValue()}; for a rich-text field keepsUntouched, internal to core and the bundled plugins: true where the form's save keeps the stored text of a field posted back untouched, as {@see e107_user_extended::getUntouchedTexts()} tells it, and {@see e_form::bbarea()} is then handed $curval where the element shows it itself
	 * @return array|string
	 */
	public function renderElement($struct, $curval, $opts=array())
	{
		$tp = e107::getParser();
		$frm = e107::getForm();
		$given = $curval;
		$curval = $this->shownValue($struct, $curval);

		$choices = explode(",",$struct['user_extended_struct_values']);
		
		foreach($choices as $k => $v)
		{
			$choices[$k] = str_replace("[E_COMMA]", ",", $v);
		}
		
		$parms 		= explode("^,^",$struct['user_extended_struct_parms']);
		$include 	= $this->includeText($parms[0]);
		// $regex 		= $tp->toText(varset($parms[1]));
		// $regexfail 	= $tp->toText(varset($parms[2]));
		$fname 		= "ue[user_".$struct['user_extended_struct_name']."]";
		$required	= vartrue($struct['user_extended_struct_required']) == 1 ? "required"  : "";
		$fid		= $frm->name2id($fname);
		$placeholder = (!empty($parms[4])) ? "placeholder=\"".$tp->toAttribute($parms[4])."\"" : "";

		$class = !empty($opts['class']) ? $opts['class'] : "form-control tbox";
		$placeholder = !empty($opts['placeholder']) ? "placeholder=\"".$tp->toAttribute($opts['placeholder'])."\"" : $placeholder;

		if(!empty($parms[5]))
		{
			$class .= " e-tip";
			$title = "title=\"".$tp->toAttribute($parms[5])."\"";
		}
		else
		{
			$title = '';
		}

		if(strpos($include, 'class') === FALSE)
		{
			$include .= " class='".$class."' ";
		}

		$ret = null;

		switch($struct['user_extended_struct_type'])
		{

			case EUF_ADDON:
				$attributes = e107::unserialize($struct['user_extended_struct_values']);

				$plug = $struct['user_extended_struct_parms'];
				if(!$form = e107::getAddon($plug,'e_user',$plug."_user_form")) // custom form.
				{
					$form = e107::getForm();
				}

		//		$method = str_replace('plugin_'.$plug.'_', '', $struct['user_extended_struct_name']);

				if(empty($attributes['type']))
				{
					trigger_error("'type' is missing from field definition", E_USER_NOTICE);
					return null;
				}

				$attributes['method'] = 'user_'.$struct['user_extended_struct_name'];

				$shown = isset($opts['shown']) ? $opts['shown'] : $curval;

				if(!empty($shown))
				{
					$attributes['shown'] = $this->shownAnswer($shown, $attributes);
				}

				return $form->renderElement($fname, $curval, $attributes);
			break;


			case EUF_COUNTRY:
				return e107::getForm()->country($fname,$curval, $opts);
			break;


			case EUF_TEXT :  //textbox
			case EUF_INTEGER :  //integer
		 		$ret = "<input id='{$fid}' type='text' name='{$fname}' {$title} value='".$tp->attributeValue($curval)."' {$include} {$required} {$placeholder} />";
			
		  		return $ret;
		  	break;

			case EUF_RADIO : //radio
			
				$ret = '';
			
				foreach($this->radioChoices($choices) as $pair)
				{
					list($val, $label) = $pair;
					$label = $this->withoutScript(deftrue($label, $label));
					
					if(deftrue('BOOTSTRAP'))
					{
						$ret .= $frm->radio($fname,$val,($curval == $val),array('label'=>$label, 'required'=> !empty($required)));
					}
					else 
					{
						$chk = ($curval == $val)? " checked='checked' " : "";
						$ret .= "<input id='{$fid}' {$include} type='radio' name='{$fname}' value='".$tp->attributeValue($val)."' {$chk} {$required} /> {$label}";	
					}
					
				}
			
				return $ret;
				
		    break;

	        case EUF_CHECKBOX : //checkboxes

				if(!is_array($curval))
				{
					$curval = e107::unserialize($curval);
				}

				$ticked = is_array($curval) ? $tp->toDB($curval) : explode(',', (string) $curval);
				$ret = '';

				foreach($choices as $choice)
				{
					$ret .= $frm->checkbox($fname.'[]', $choice, in_array($choice, $ticked), array('label' => $this->withoutScript($choice)));
				}

				return "<div id='".$frm->name2id($fname.'[]')."-container' class='checkboxes checkbox' style='display:inline-block'>".$ret."</div>";

			break;

			case EUF_DROPDOWN : //dropdown
			  $ret = "<select {$include} id='{$fid}' name='{$fname}' {$required} {$title} >\n";
			  $ret .= "<option value=''>&nbsp;</option>\n";  // ensures that the user chose it.
			  foreach($choices as $choice)
			  {
				$choice = trim($choice);
				$choice = deftrue($choice, $choice);
				$sel = ($curval == $choice) ? " selected='selected' " : "";
				$ret .= "<option value='".$tp->attributeValue($choice)."' {$sel}>".$this->optionText($choice)."</option>\n";
			  }
			  $ret .= "</select>\n";
			  return $ret;
			  break;

			case EUF_PREDEFINED : // predefined list, shown in dropdown
				$listRoot = trim($struct['user_extended_struct_values']);			// Base list name

				if(!$temp = $this->getFieldTypeClass($listRoot))
				{
					return "Missing Extended Class";
				}

				$temp->pointerReset();

				$ret = "<select id='{$fid}' {$include} name='{$fname}' {$required} >\n";
				$ret .= "<option value=''>&nbsp;</option>\n";  // ensures that the user chooses it.
				while (FALSE !== ($row = $temp->getValue(0, 'next')))
				{
					$val = key($row);
					$choice = $temp->getValue($val, 'display');
					$sel = ($curval == $val) ? " selected='selected' " : '';
					$ret .= "<option value='{$val}' {$sel}>{$choice}</option>\n";
				}
				$ret .= "</select>\n";
				return $ret;

			case EUF_DB_FIELD : //db_field

				if(empty($choices))
				{
					e107::getDebug()->log("DB Field Choices is empty");
					$error = true;
				}

				if(empty($choices[0]))
				{
					e107::getDebug()->log("DB Field Choices is missing a table");
					$error = true;
				}
				if(empty($choices[1]))
				{
					e107::getDebug()->log("DB Field Choices is missing an index field");
					$error = true;
				}
				if(empty($choices[2]))
				{
					e107::getDebug()->log("DB Field Choices is missing an value field");
					$error = true;
				}

				if(empty($error) && !$this->isReadableDbField($choices))
				{
					if(deftrue('e_ADMIN_AREA'))
					{
						return "<span class='text-danger'>".$this->getDbFieldRefusal()."</span>";
					}

					$error = true;
				}

				if(!empty($error))
				{
					return "<span class='label label-danger'>Failed to load (misconfigured. See debug for more info.)</span>";
				}


				$sql = e107::getDb('ue');

				// $choices[0..3] are table/column identifiers from the field config;
				// validate them fail-closed before using them as identifiers.
				if(!preg_match('/^[A-Za-z0-9_]+$/D', (string) $choices[0])
					|| !preg_match('/^[A-Za-z0-9_]+$/D', (string) $choices[1])
					|| !preg_match('/^[A-Za-z0-9_]+$/D', (string) $choices[2])
					|| (!empty($choices[3]) && !preg_match('/^[A-Za-z0-9_]+$/D', (string) $choices[3])))
				{
					return "<span class='label label-danger'>Failed to load</span>";
				}

				$qb = $sql->createQueryBuilder()
					->select($choices[1], $choices[2])->from($choices[0]);

				if(!empty($choices[3]))
				{
					$qb->orderBy($choices[3]);
				}

				$choiceList = $qb->fetchAll();

				$ret = "<select id='{$fid}' {$include} name='{$fname}' {$required}  {$title}>\n";
				$ret .= "<option value=''>&nbsp;</option>\n";  // ensures that the user chose it.

				foreach($choiceList as $cArray)
				{
					$cID = trim($cArray[$choices[1]]);
					$cText = trim($cArray[$choices[2]]);
					$sel = ($curval == $cID) ? " selected='selected' " : "";
					$ret .= "<option value='".$tp->attributeValue($cID)."' {$sel}>".$this->optionText($cText)."</option>\n";
				}

				$ret .= "</select>\n";

				return $ret;

				break;

			case EUF_TEXTAREA : //textarea
					return "<textarea id='{$fid}' {$include} name='{$fname}'  {$required} {$title}>".$tp->attributeValue($curval)."</textarea>";
					break;

			case EUF_RICHTEXTAREA : // rich textarea (using WYSIWYG editor)
					$frm = e107::getForm();
					$richText = $frm->richTextValue($curval, false);

					return $frm->bbarea($fname, ($richText === null) ? $tp->attributeValue($curval) : $richText, '', '_common', 'large', array('keepsUntouched' => (!empty($opts['keepsUntouched']) && $this->isShownAsStored($struct, $given)) ? $given : null));

			case EUF_DATE : //date

					if($curval == '0000-00-00') // Quick datepicker fix.
					{
						$curval = '';
					}

					if(THEME_LEGACY === true)
					{
					    if(empty($opts['placeholder']))
                        {
                            $opts['placeholder'] = 'yyyy-mm-dd';
                        }

						return e107::getForm()->text($fname,$curval,10,$opts);
					}

                    $opts['format'] = 'yyyy-mm-dd';
                    $opts['return'] = 'string';

                    if(!empty($required))
                    {
                        $opts['required'] = true;
                    }

					return e107::getForm()->datepicker($fname,$curval,$opts);
					break;

			case EUF_LANGUAGE : // language
					$lanlist = e107::getLanguage()->installed();
					sort($lanlist);

	                $ret = "<select {$include} id='{$fid}' name='{$fname}' {$required} >\n";
					$ret .= "<option value=''>&nbsp;</option>\n";  // ensures that the user chose it.
					foreach($lanlist as $choice)
					{
						$choice = trim($choice);
						$sel = ($curval == $choice || (!USER && $choice == e_LANGUAGE))? " selected='selected' " : "";
						$ret .= "<option value='{$choice}' {$sel}>{$choice}</option>\n";
					}
					$ret .= "</select>\n";

	            break;

		}

		return $ret;
	}


	/**
	 * BC Alias for getStructure()
	 * @param string $orderby
	 * @return mixed
	 */
	function user_extended_getStruct($orderby="user_extended_struct_order")
	{
		return $this->getStructure($orderby);
	}


	/**
	 * Return all extended-field structure information
	 * @param string $orderby
	 * @return array|mixed
	 */
	function getStructure($orderby="user_extended_struct_order")
	{

		$id = 'core/userextended/structure';

		if($ueStruct = e107::getRegistry($id))
		{
			return $ueStruct;
		}
		
		$sql_ue = e107::getDb('ue'); // new db;		// Use our own db to avoid interference with other objects

		$ret = array();

		$qb = $sql_ue->createQueryBuilder()->select('*')->from('user_extended_struct');

		// $orderby is a dynamic ORDER BY column name; validate fail-closed before use.
		if($orderby != "" && preg_match('/^[A-Za-z0-9_]+$/D', (string) $orderby))
		{
			$qb->orderBy($orderby);
		}

		foreach($qb->fetchAll() as $row)
		{
			$ret['user_'.$row['user_extended_struct_name']] = $row;
		}

		e107::setRegistry($id, $ret);

		return $ret;
	}


	/**
	 * @param bool|false $no_cache
	 * @return bool|array
	 */
	function parse_extended_xml($no_cache = false)
	{
		if($no_cache == FALSE && $this->extended_xml)
		{
			return $this->extended_xml;
		}

		$xml = e107::getXml();
		$data = $xml->loadXMLfile(e_CORE."xml/user_extended.xml", true);
		$ret['version'] = $data['@attributes']['version'];
		unset($info);
		foreach($data['item'] as $item)
		{
			if(isset($item['include_text']) && is_array($item['include_text']) && !count($item['include_text']))
			{
				$item['include_text'] = '';
			}

			$info = array(
						"name" 			=> $item['@attributes']['name'],
						"text" 			=> "UE_LAN_".strtoupper($item['@attributes']['name']),
						"type" 			=> varset($item['type']),
						"values" 		=> varset($item['values']),
						"default" 		=> varset($item['default']),
						"required" 		=> varset($item['required']),
						"read" 			=> varset($item['read']),
						"write"			=> varset($item['write']),
						"applicable" 	=> varset($item['applicable']),
						"include_text"	=> varset($item['include_text']),
						"parms"			=> varset($item['include_text']),
						"regex" 		=> varset($item['regex'])
					);
			if(is_array($item['default']) && $item['default'] == '')
			{
				$info['default'] = 0;
			}
			if($item['regex'])
			{
				$info['parms'] .= $item['include_text']."^,^".$item['regex']."^,^LAN_UE_FAIL_".strtoupper($item['@attributes']['name']);
			}
			$ret[$item['@attributes']['name']] = $info;
		}
		$this->extended_xml = $ret;
		return $this->extended_xml;
	}

	/**
	 * @param string $field
	 * @return false|mixed|null
	 */
	public function getFieldLabel($field)
	{
		if(strpos($field, 'user_') !== 0)
		{
			$field = 'user_' . $field;
		}

		if(!isset($this->nameIndex[$field]) || !isset($this->fieldDefinitions[$this->nameIndex[$field]]['user_extended_struct_text']))
		{
			return null;
		}

		$text = $this->fieldDefinitions[$this->nameIndex[$field]]['user_extended_struct_text'];

		return defset($text, $text);

	}

	/**
	 * Replacement Method for user_extended_getvalue(); Returns extended field data in the original posted format.
	 * @param int $uid
	 * @param string $field_name
	 * @param mixed $ifnotset [optional]
	 * @return mixed
	 */
	function get($uid, $field_name, $ifnotset=false)
	{

		$uid = (int) $uid;

		if(strpos($field_name, 'user_') !== 0)
		{
			$field_name = 'user_' . $field_name;
		}

		$uinfo = e107::user($uid);

		if(!isset($uinfo[$field_name]))
		{
			return $ifnotset;
		}

		$type = $this->getDbFieldType($field_name);

		switch($type)
		{
			case "int":
				$ret = (int) $uinfo[$field_name];
				break;

			case "array":
				$ret = e107::unserialize($uinfo[$field_name]); //  code
				break;

			default:
				$ret = $uinfo[$field_name];
		}

		return $ret;
	}



	/**
	 * Proxy method for setting the value of an extended field
	 * (inserts or updates)
	 *
	 * @param int $uid
	 * @param string $field_name eg. location
	 * @param string $newvalue eg. USA
	 * @param string $fieldType [optional] default 'todb' |
	 * @return boolean;
	 */
	function set($uid, $field_name, $newvalue, $fieldType = 'todb')
	{
		return $this->user_extended_setvalue($uid, $field_name, $newvalue, $fieldType);
	}


	/**
	 * Set the value of an extended field
	 *
	 *  $ue = new e107_user_extended;
	 *     $result = $ue->user_extended_setvalue(1, 'location', 'Pittsburgh');
	 *
	 * @param  int  $uid
	 * @param  string $field_name
	 * @param mixed $newvalue
	 * @param string $fieldType
	 * @return bool|int
	 */
	function user_extended_setvalue($uid, $field_name, $newvalue, $fieldType = 'todb')
	{
		$sql = e107::getDb('ue');
		$tp = e107::getParser();

		$uid = (int)$uid;

		$target = array('data' => array('user_'.$field_name => $newvalue));
		$this->addFieldTypes($target);

		$fieldType = isset($target['_FIELD_TYPES']['user_'.$field_name]) ? $target['_FIELD_TYPES']['user_'.$field_name] : $fieldType;

		switch($fieldType)
		{
			case 'int':
				$newvalue = (int)$newvalue;
				break;

			case 'escape':
				// value is bound; no manual escaping needed.
				break;

			case 'array':
				if(is_array($newvalue))
				{
					$newvalue = e107::serialize($newvalue, true);
				}
				else
				{
					$newvalue = (string) $newvalue;
				}
			break;

			default:
				$newvalue = $tp->toDB($newvalue);
				break;
		}

		if(strpos($field_name, 'user_') !== 0)
		{
			$field_name = 'user_'.$field_name;
		}

		// $field_name is used as a column identifier; reject anything that
		// is not a plain identifier to prevent SQL injection via the column name.
		if(!preg_match('/^[A-Za-z0-9_]+$/D', (string) $field_name))
		{
			return false;
		}

		$result = $sql->createQueryBuilder()->insert('user_extended')
			->upsert(
				array('user_extended_id' => $uid, $field_name => $newvalue),
				'user_extended_id',
				array($field_name)
			)->execute();

		if(!$result)
		{
		//	$this->lastError = $sql->getLastErrorText();
			echo (ADMIN) ? $this->lastError : '';
		}

		e107::setRegistry('core/e107/user/'.$uid); // reset the registry since the values changed.

		return $result;
	}


	/**
	 * Retrieve the value of an extended field
	 *
	 *  $ue = new e107_user_extended;
	 *  $value = $ue->user_extended_getvalue(2, 'location');
	 *
	 * @param int     $uid
	 * @param string    $field_name
	 * @param bool $ifnotset
	 * @return bool
	 */
	function user_extended_getvalue($uid, $field_name, $ifnotset=false)
	{

		$uid = (int) $uid;

		if(strpos($field_name, 'user_') !== 0)
		{
			$field_name = 'user_' . $field_name;
		}

		$uinfo = e107::user($uid);

		if(!isset($uinfo[$field_name]))
		{
			return $ifnotset;
		}

		return $uinfo[$field_name];
	}


	/**
	 *
	 * Given a predefined list field, returns the display text corresponding to the passed value
	 *
	 * TODO: consider whether to cache the class object@param $table
	 * @param $value
	 * @return mixed|string
	 */
	function user_extended_display_text($table, $value)
	{
		if(!$temp = $this->getFieldTypeClass($table))
		{
			"Couldn't find extended field class: ".$table;
			return null;
		}

		return $temp->getValue($value);
	}


	/**
	 * Whether a DB Table Field may show what it reads: not a credential, and not what e107 keeps for one person, for administrators or for a user class.
	 *
	 * @param string|string[] $values the field's user_extended_struct_values: its table, then the columns it reads
	 * @param bool $namesOnly true to accept only names that e107 shows to everybody
	 * @return bool
	 */
	public function isReadableDbField($values, $namesOnly = false)
	{
		$columns = array_slice(is_array($values) ? $values : explode(',', (string) $values), 0, 4);
		$columns = array_map('strtolower', array_map('trim', $columns));
		$table = (string) array_shift($columns);
		$columns = array_filter($columns, 'strlen');
		$names = array_merge(array($table), $columns);
		$valid = preg_grep('/^[a-z0-9_]{1,64}$/D', $names) === $names;
		$table = $valid ? $this->ownTableName($table) : '';

		if($namesOnly)
		{
			return isset(self::$publicDbFields[$table]) && !array_diff($columns, self::$publicDbFields[$table]);
		}

		$private = isset(self::$privateDbFields[$table]) ? self::$privateDbFields[$table] : array();
		$readable = $valid
			&& $private !== true
			&& !array_intersect($columns, $private)
			&& preg_grep('/^(?!.*(passw|pwd|salt|sess|token|secret))/', $columns) === $columns;

		if(!$readable)
		{
			e107::getDebug()->log("DB Field reads a table or column that not everybody may see, so it is not loaded");
		}

		return $readable;
	}


	/**
	 * @param array $struct a field's row of user_extended_struct
	 * @return bool true for a DB Table Field that has no box to fill in, because {@see e107_user_extended::isReadableDbField()} says no
	 */
	public function isRefusedDbField($struct)
	{
		return (int) $struct['user_extended_struct_type'] === EUF_DB_FIELD && !$this->isReadableDbField($struct['user_extended_struct_values']);
	}


	/**
	 * @return string what to tell an administrator when {@see e107_user_extended::isReadableDbField()} says no
	 */
	public function getDbFieldRefusal()
	{
		e107::coreLan('users_extended', true);

		return defset('EXTLAN_DB_FIELD_NOT_PUBLIC', "This table or column can't be shown in a field, because not everybody may see what is in it. Please choose a column with a name or a title. The answers that members have already given are kept.");
	}


	/**
	 * @param string $table
	 * @return string for a language's copy of a table in the lists above, the name of that table
	 */
	private function ownTableName($table)
	{
		$parts = explode('_', $table);

		if($parts[0] !== 'lan')
		{
			return $table;
		}

		for($i = 2; $i < count($parts); $i++)
		{
			$name = implode('_', array_slice($parts, $i));

			if(isset(self::$privateDbFields[$name]) || isset(self::$publicDbFields[$name]))
			{
				return $name;
			}
		}

		return $table;
	}


	/**
	 * A radio field's stored choices, each value with its entities converted back and each label as stored.
	 *
	 * @param string[] $choices the stored choices, one per element
	 * @return array[] array(value, label) for each choice, in order
	 */
	private function radioChoices(array $choices)
	{
		$pairs = array();

		foreach($choices as $choice)
		{
			$choice = str_replace(' =&gt; ', ' => ', trim($choice));

			if(strpos($choice, '|') !== false)
			{
				list($val, $label) = explode('|', $choice);
			}
			elseif(strpos($choice, ' => ') !== false)
			{
				list($val, $label) = explode(' => ', $choice);
			}
			else
			{
				$val = $choice;
				$label = $choice;
			}

			$pairs[] = array(html_entity_decode($val), $label);
		}

		return $pairs;
	}

	/**
	 * Render Extended User Field Data in a read-only fashion.
	 *
	 * A rich text value comes back as finished HTML, which must not go through {@see e_parse::toHTML()} again.
	 *
	 * @param $value
	 * @param int|string $type field type number or field name.
	 * @return array|string
	 */
	public function renderValue($value, $type=null)
	{

		if(!empty($type) && !is_numeric($type))
		{
			$fieldname = $type;
			$type = $this->getFieldType($type);
		}

		$ret = null;

		switch($type)
		{
			case EUF_RADIO:

				if(isset($fieldname))
				{
					$choices = str_replace('[E_COMMA]', ',', explode(',', (string) varset($this->fieldAttributes[$fieldname]['values'])));

					if(empty($choices))
					{
						trigger_error('User Extended RADIO field is missing configured selection values', E_USER_NOTICE);
						return null;
					}

					foreach($this->radioChoices($choices) as $pair)
					{
						list($val, $label) = $pair;

						if($val == $value || html_entity_decode($val, ENT_QUOTES, 'UTF-8') === html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8'))
						{
							$ret = defset($label, $label);
							break;
						}
					}
				}
			break;


			case EUF_COUNTRY:
				if(!empty($value))
				{
					$ret = e107::getForm()->getCountry($value);
				}
				break;

			case EUF_CHECKBOX:
				if(is_string($value))
				{
					$value = e107::unserialize($value);
				}

				if(!empty($value))
				{
					sort($value);
					$ret = e107::getParser()->attributeValue(implode(', ', $value));
				}

				break;

			case EUF_DATE :        //check for 0000-00-00 in date field
				if($value == '0000-00-00')
				{
					$value = '';
				}
				$ret = $value;
				break;

			case EUF_RICHTEXTAREA:
				$ret = e107::getParser()->toHTML($this->withoutScript($value), true);
				break;

			case EUF_DB_FIELD :        // check for db_lookup type
				if(!isset($fieldname))
				{
					return null;
				}

				$structValues = $this->getFieldValues($fieldname);
				$tmp = explode(',', $structValues);

				if(empty($tmp[1]) || empty($tmp[2]))
				{
					return null;
				}

				$sql_ue = e107::getDb('euf_db');            // Use our own DB object to avoid conflicts

				// $tmp[0..2] are table/column identifiers from the field config; validate
				// them fail-closed and bind $value so it cannot break out of the WHERE clause.
				if(preg_match('/^[A-Za-z0-9_]+$/D', (string) $tmp[0])
					&& preg_match('/^[A-Za-z0-9_]+$/D', (string) $tmp[1])
					&& preg_match('/^[A-Za-z0-9_]+$/D', (string) $tmp[2])
					&& $this->isReadableDbField(array($tmp[0], $tmp[1], $tmp[2])))
				{
					$row = $sql_ue->createQueryBuilder()
						->select($tmp[1], $tmp[2])->from($tmp[0])
						->where($tmp[1], $value)
						->fetchRow();
					$ret = varset($row[$tmp[2]]);
				}

				break;

			case EUF_PREDEFINED :    // Predefined field - have to look up display string in relevant file
				if(isset($fieldname))
				{
					$structValues = $this->getFieldValues($fieldname);
					$ret = $this->user_extended_display_text($structValues, $value);
				}
				break;

			default:
				$ret = $value;
			// code to be executed if n is different from all labels;
		}

		return ($type == EUF_RICHTEXTAREA) ? $ret : $this->withoutScript($ret);
	}

	/**
	 * @param mixed $value the answer as stored
	 * @param string $field the field's name, with user_
	 * @param string $modifiers for {@see e_parse::toHTML()}
	 * @param mixed $postID for {@see e_parse::toHTML()}
	 * @return mixed the answer as {@see e107_user_extended::renderValue()} gives it, its bbcodes parsed unless it is a rich text
	 */
	public function renderValueAsHtml($value, $field, $modifiers = '', $postID = '')
	{
		$html = $this->renderValue($value, $field);

		return (empty($html) || $this->getFieldType($field) === EUF_RICHTEXTAREA) ? $html : e107::getParser()->toHTML($html, true, $modifiers, $postID);
	}

	/**
	 * A field's include text as it goes into the field's tag: the parameters in {@see e107_user_extended::INCLUDE_PARAMETERS} and aria-*, up to a quote that stays open, without a title that holds a tag and without the classes that e107's own scripts act on.
	 *
	 * @param string $text the include text as stored
	 * @param bool   $new  true for a text that is being entered; a stored one also keeps its event handlers and data-* parameters, but for those that scripts look for by themselves
	 * @return string|false false when a new text holds anything else
	 */
	public function includeText($text, $new = false)
	{
		$text = str_replace("\n", ' ', (string) e107::getParser()->toHTML($text, false, 'defaults_off,nobreak,retain_nl'));
		$space = '[\t\n\f\r ]*+';
		$kept = array();
		$length = 0;
		$whole = true;

		preg_match_all('/\G[\t\n\f\r \/]*+([^\t\n\f\r "\'<>\/=]++)(?:'.$space.'='.$space.'("[^"]*+"|\'[^\']*+\'|[^\t\n\f\r "\'>][^\t\n\f\r >]*+)|(?!'.$space.'=))/', $text, $parameters, PREG_SET_ORDER);

		foreach($parameters as $parameter)
		{
			$length += strlen($parameter[0]);
			$name = eShims::strtolower($parameter[1]);
			$value = isset($parameter[2]) ? $parameter[2] : '';
			$allowed = in_array($name, self::INCLUDE_PARAMETERS, true) || strpos($name, 'aria-') === 0
				|| (!$new && preg_match('/^(?:on|data-(?!(?:bs-)?(?:toggle|target|dismiss|slide|slide-to|ride|spy)$|(?:loading-text|preset-fill|forum-action|comment-action|provides?|type)$))/', $name))
				|| (!$new && $name === 'data-provide' && trim($value, '"\'') === 'datepicker');

			if($name === 'title' && preg_match('/(?:<|&(?:lt|#0*60|#x0*3c);?)[a-zI\/!?&]/i', $value))
			{
				$allowed = false;
			}

			if($allowed && $name === 'class' && $value !== '')
			{
				$value = $this->withoutScriptClasses($value);
				$allowed = $value !== '';
				$whole = $whole && $value === $parameter[2];
			}

			if($allowed)
			{
				$kept[] = $parameter[1].($value === '' ? '' : '='.$value);
			}
			else
			{
				$whole = false;
			}
		}

		if($whole && trim((string) substr($text, $length), "\t\n\f\r /") === '')
		{
			return $text;
		}

		return $new ? false : implode(' ', $kept);
	}

	/**
	 * @param string $value the value of a class parameter, in its quotes if it has them
	 * @return string the same without the classes that e107's own scripts act on, empty when no other is left
	 */
	private function withoutScriptClasses($value)
	{
		$quote = ($value[0] === '"' || $value[0] === "'") ? $value[0] : '';
		$classes = preg_split('/[\t\n\f\r ]+/', $quote === '' ? $value : (string) substr($value, 1, -1));
		$acting = preg_grep('/&|^(?:e-(?!(?:t[iI]p|date|datet[iI]me|autohe[iI]ght)$)|(?:f[iI]lter|toggle-all|user-act[iI]on|sort-tr[iI]gger|delete|column|addemote|t[iI]ny[iI]nsert)$)/i', $classes);

		if(empty($acting))
		{
			return $value;
		}

		$others = trim(implode(' ', array_diff($classes, $acting)));

		return $others === '' ? '' : $quote.$others.$quote;
	}

	/**
	 * @param mixed $answer     to a plugin's field
	 * @param array $attributes the plugin's declaration of the field
	 * @return mixed the answer as {@see e_form::renderElement()} may show it without an input, an array where the declaration says that one is stored
	 */
	private function shownAnswer($answer, $attributes)
	{
		if(is_string($answer) && in_array(varset($attributes['data']), array('array', 'json'), true))
		{
			$answer = e107::unserialize($answer);
		}

		if(!is_array($answer))
		{
			return $this->withoutScript($answer);
		}

		array_walk_recursive($answer, function (&$text)
		{
			$text = $this->withoutScript($text);
		});

		return $answer;
	}

	/**
	 * @param mixed $value
	 * @return mixed as {@see e_parse::storedHtmlWithoutScript()} returns it
	 */
	private function withoutScript($value)
	{
		return e107::getParser()->storedHtmlWithoutScript($value);
	}

	/**
	 * @param string $value HTML as it is stored or typed
	 * @return string its text alone, ready for an <option>
	 */
	private function optionText($value)
	{
		return e107::getParser()->attributeValue(strip_tags(preg_replace('#<(?![a-zA-Z/!?])#', '&lt;', $this->withoutScript($value))));
	}



}


