<?php
/*
* e107 website system
*
* Copyright (C) 2008-2017 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
* Administration Area - Users
*
*/

if (!defined('e107_INIT'))
{
	require_once(__DIR__.'/../class2.php');
}

$stopsEmulation = varset($_GET['action']) === 'emulatestop' && null !== e107::getUser()->getEmulatedUser();

if ($stopsEmulation)
{
	$_E107['no_language_perm_check'] = true;
}

if (!$stopsEmulation && !getperms('4|U0|U1|U2|U3'))
{
	// Permission-emulation escape hatch (#5745): the real main admin must
	// always be able to reach the emulation-stop route, even when the
	// emulated permissions deny access to this page. getEmulatedUser() is
	// non-null only if this request's re-verification confirmed the real
	// user is a main admin.
	e107::redirect('admin');
	exit;
}

e107::coreLan('user');
e107::coreLan('users', true);
e107::coreLan('date');

e107::css('inline', "

 .label-status, .label-password { width:100%; display:block; padding-bottom:5px; padding-top:5px }
");

class users_admin extends e_admin_dispatcher
{
	protected $modes = array(
		'main'		=> array(
			'controller' 	=> 'users_admin_ui',
			'path' 			=> null,
			'ui' 			=> 'users_admin_form_ui',
			'uipath' 		=> null,
			//'perm'			=> '0',
		),
		'ranks'		=> array(
			'controller' 	=> 'users_ranks_ui',
			'path' 			=> null,
			'ui' 			=> 'users_ranks_ui_form',
			'uipath' 		=> null,
			'perm'			=> '4|U3',
		)
	);


	// Route access. (equivalent of getperms() for each mode/action )
	protected $perm = array(
		'main/list'         => '4|U0',
		'main/grid'         => '4|U0',
		'main/filter'       => '4|U0',
		'main/inline'       => '4|U0',
		'main/delete'       => '4|U0',
		'main/userclass'    => '4',
		'main/test'         => '4|U0',
		'main/edit'         => '4',
		'main/admin'        => '3',
		'main/add'          => '4|U1|U0',
		'main/prefs'        => '4|U2',
		'main/maintenance'  => '4',
		'main/ranks'        => '4|U3',
		'main/emulatestop'  => null,
		'main/create'       => '0',
		'main/copyperms'    => '0',
		'main/pasteperms'   => '0',
		'main/emulate'      => '0',
		'main/logoutas'     => '0',
		'main/sort'         => '0',
		'ranks/list'        => '4|U3',
		'ranks/grid'        => '4|U3',
		'ranks/create'      => '4|U3',
		'ranks/edit'        => '4|U3',
		'ranks/inline'      => '4|U3',
		'ranks/delete'      => '4|U3',
		'ranks/filter'      => '4|U3',
		'ranks/prefs'       => '0',
		'ranks/sort'        => '0',
	);


	protected $adminMenu = array(
		'main/list'		=> array('caption'=> LAN_MANAGE, 'perm' => '0|4'),
		'main/add' 		=> array('caption'=> LAN_USER_QUICKADD, 'perm' => '4|U0|U1', 'icon'=>'fas-user-plus'),
		'main/prefs' 	=> array('caption'=> LAN_OPTIONS, 'perm' => '4|U2'),
		'ranks/list'	=> array('caption'=> LAN_USER_RANKS, 'perm' => '4|U3', 'icon'=>'fas-user-tie'),
		'main/maintenance'  => array('caption'=> LAN_MAINTENANCE, 'perm' => '4', 'icon'=>'fas-toolbox')
	//	'ranks/list'	=> array('caption'=> LAN_USER_RANKS, 'perm' => '4|U3')
	);
	
	/*
		FIXME - move user prune to Schedule tasks (cron)
		$var ['prune']['text'] = LAN_USER_PRUNE;
		$var ['prune']['link'] = e_ADMIN.'users.php?action=prune';// Will be moved to "Schedule tasks"
		$var ['prune']['perm'] = '4';

*/
	protected $adminMenuAliases = array(
		'main/edit'		=> 'main/list',
		'main/admin'	=> 'main/list',
		'main/userclass'=> 'main/list',					
		'main/test'		=> 'main/list',					
	);	
	
	protected $menuTitle = ADLAN_36;  // 'Users'

	protected $adminMenuIcon = 'e-users-24';


	function init()
	{

		$JS = <<<JS

			//	$('#user-action-indicator-'+user).html('<i class="fa fa-cog"></i>'); //

			$(document).on('click', ".user-action", function(e){
				// e.stopPropagation();

				var action = $(this).attr('data-action-type');
				var user = $(this).attr('data-action-user');

			//	$('#user-action-indicator-'+user).html('<i class="fa fa-spin fa-spinner"></i>'); //

				$('.user-action-hidden').val(''); // clear all, incase of back-button or auto-fill.
				$('#user-action-'+ user).val(action);
				$('#core-user-list-form').submit();


				});
JS;

		e107::js('footer-inline', $JS);
		e107::css('inline', '
			.user-action { cursor: pointer }
			.btn-user-action { margin-right:15px}

		');

	}
	
	/**
	 * Run observers/headers override
	 *
	 * @return users_admin
	 */
	public function runObservers($run_header = true)
	{
		// Catch useraction
		if (isset($_POST['useraction']))
		{
			$route = $this->getRequest()->getMode().'/'.$this->getRequest()->getAction();

			if(is_array($_POST['useraction']))
			{
				foreach ($_POST['useraction'] as $key => $val)
				{
					if ($val)
					{
						$_POST['useraction'] = $val;
						$_POST['userip'] = $_POST['userip'][$key];
						$_POST['userid'] = (int) $key;
						break;
					}
				}
			}
			
			// FIXME IMPORTANT - permissions per action/trigger
			
			// map useraction to UI trigger
			switch ($_POST['useraction']) 
			{
				### etrigger_delete
				case 'deluser':
					if($_POST['userid'])
					{
						$id = (int) $_POST['userid'];
						$_POST['etrigger_delete'] = array($id => $id);
						$user = e107::getDb()->createQueryBuilder()
							->select('user_email', 'user_name')->from('user')
							->where('user_id', $id)
							->fetchRow();
						$rplc_from = array('[x]', '[y]', '[z]');
						$rplc_to = array(e107::getParser()->attributeValue($user['user_name']), e107::getParser()->attributeValue($user['user_email']), $id);
						$message = str_replace($rplc_from, $rplc_to, USRLAN_222);
						$this->getController()->deleteConfirmMessage = $message;
					}
				break;
				
				// map to List{USERACTION}Trigger()
				case 'unban':
				case 'ban':
				case 'verify':
				case 'reqverify':
				case 'resend':
				case 'loginas':
				case 'unadmin':
				case 'removepasskeys':
					$_POST['etrigger_'.$_POST['useraction']] = intval($_POST['userid']);
				break;


				case 'logoutas':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('logoutas');
				break;

				case 'emulate':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('emulate');
				break;

				case 'copyperms':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('copyperms');
				break;

				case 'pasteperms':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('pasteperms');
				break;
				
				// redirect to AdminObserver/AdminPage()
				case 'admin':
				case 'adminperms':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('admin')
						->setId($_POST['userid']);
						
					$this->getController()->redirect();
				break;
				
				// redirect to UserclassObserver/UserclassPage()
				case 'userclass':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('userclass')
						->setId($_POST['userid']);
						
					$this->getController()->redirect();
				break;
				
				// redirect to TestObserver/TestPage
				case 'test':
					$this->getRequest()
						->setQuery(array('e-token' => defset('e_TOKEN', '')))
						->setMode('main')
						->setAction('test')
						->setId($_POST['userid']);
						
					$this->getController()->redirect();
				break;
				
				// redirect to TestObserver/TestPage
				case 'usersettings':
					$this->getRequest()
						->setQuery(array())
						->setMode('main')
						->setAction('edit')
						->setId($_POST['userid']);
					$this->getController()->redirect();
				break;
			}
			
			if($this->getRequest()->getMode().'/'.$this->getRequest()->getAction() !== $route)
			{
				$this->checkAccess();
			}
		}
		
		return parent::runObservers($run_header);
	}
}


class users_admin_ui extends e_admin_ui
{
	/**
	 * The classes the Set user class and Create User trees offer, read back by
	 * {@see users_admin_ui::manageUserclass()} to tell a cleared box from a class it never rendered.
	 */
	const USERCLASS_TREE_OPTIONS = 'classes, member, no-excludes';

	protected $pluginTitle = ADLAN_36;
	protected $pluginName = 'core';
	protected $eventName = 'user';
	protected $table = "user";
		
//	protected $listQry = "SELECT SQL_CALC_FOUND_ROWS * FROM #users"; // without any Order or Limit. 
	protected $listQry = "SELECT SQL_CALC_FOUND_ROWS u.*,ue.* from #user AS u LEFT JOIN #user_extended AS ue ON u.user_id = ue.user_extended_id  "; // without any Order or Limit.
			
	protected $editQry = "SELECT u.*,ue.* FROM #user AS u left join #user_extended AS ue ON u.user_id = ue.user_extended_id  WHERE user_id = {ID}";
	
	protected $pid 			= "user_id";
	protected $perPage 		= 10;
	protected $batchDelete 	= true;
	protected $batchExport	= true; 
	protected $listOrder 	= 'user_id DESC'; 
	
	/**
	 * Show confirm screen before (batch/single) delete
	 * @var boolean
	 */
	public $deleteConfirmScreen = true;
	
	/**
	 * @var boolean
	 */
	protected $batchCopy = false;
	
	/**
	 * List (numerical array) of only disallowed for this controller actions
	 */
	protected $disallow = array('create');

	protected $tabs		= array(LAN_BASIC, LAN_EXTENDED);

	  protected $url          = array(
    	'route'=>'user/profile/view',
    	'name' => 'user_name',
    	'description' => 'user_name',
    	'vars'=> array('user_id' => true, 'user_name' => true)
	);
	
	//TODO - finish 'user' type, set 'data' to all editable fields, set 'noedit' for all non-editable fields
	protected $fields = array(
		'checkboxes'		=> array('title'=> '',				'type' => null, 'width' =>'50px', 'forced'=> TRUE, 'thclass'=>'center', 'class'=>'center'),
	
		'user_id' 			=> array('title' => LAN_ID,			'tab'=>0, 'type' =>'text',	'data'=>'int',	'width' => '3%','forced' => true,'thclass'=>'center', 'class'=>'center', 'readParms'=>'link=sef&target=blank'),
//		'user_status' 		=> array('title' => LAN_STATUS,		'type' => 'method',	'alias'=>'user_status', 'width' => 'auto','forced' => true, 'nosort'=>TRUE),
		'user_ban' 			=> array('title' => LAN_STATUS,		'tab'=>0, 'type' => 'method', 'width' => 'auto', 'filter'=>true, 'batch'=>true,'thclass'=>'center', 'class'=>'center'),
	
		'user_name' 		=> array('title' => LAN_USER_01,	'tab'=>0, 'type' => 'text',	'inline'=>true, 'data'=>'safestr', 'width' => 'auto','thclass' => 'left first'), // Display name
 		'user_loginname' 	=> array('title' => LAN_USER_02,	'tab'=>0, 'type' => 'text',	'data'=>'safestr', 'width' => 'auto'), // User name
 		'user_login' 		=> array('title' => LAN_USER_03,	'tab'=>0, 'type' => 'text',	'inline'=>true, 'data'=>'safestr', 'width' => 'auto'), // Real name (no real vetting)
 		'user_customtitle' 	=> array('title' => LAN_USER_04,	'tab'=>0, 'type' => 'text',	'inline'=>true, 'data'=>'safestr', 'width' => 'auto'), // No real vetting
 		'user_password' 	=> array('title' => LAN_PASSWORD,	'tab'=>0, 'type' => 'method',	'data'=>'safestr', 'search'=>false, 'width' => 'auto'), //TODO add md5 option to form handler?
		'user_sess' 		=> array('title' => LAN_SESSION,	'tab'=>0, 'noedit'=>true, 'nolist'=>true, 'search'=>false, 'type' => 'text',	'width' => 'auto'), // Photo
 		'user_image' 		=> array('title' => LAN_USER_07,	'tab'=>0, 'type' => 'method',	'data'=>'str', 'width' => 'auto','thclass'=>'center','class'=>'center'), // Avatar
 		'user_email' 		=> array('title' => LAN_EMAIL,		'tab'=>0, 'type' => 'text', 'inline'=>true, 'data'=>'safestr',	'width' => 'auto', 'writeParms'=>array('size'=>'xxlarge')),
		'user_hideemail' 	=> array('title' => LAN_USER_10,	'tab'=>0, 'type' => 'boolean', 'data'=>'int',	'width' => 'auto', 'thclass'=>'center', 'class'=>'center', 'filter'=>true, 'batch'=>true, 'readParms'=>'trueonly=1'),
		'user_xup' 			=> array('title' => 'Xup',			'tab'=>0, 'noedit'=>true, 'type' => 'text', 'data'=>'str',	'width' => 'auto'),
		'user_class' 		=> array('title' => LAN_USER_12,	'tab'=>0, 'type' => 'userclasses' , 'data'=>'safestr', 'inline'=>true, 'writeParms' => 'classlist=classes,new,member', 'readParms'=>'classlist=classes,new,member&defaultLabel=--', 'filter'=>true, 'batch'=>true),
		'user_join' 		=> array('title' => LAN_USER_14,	'tab'=>0, 'noedit'=>true, 'type' => 'datestamp', 	'width' => 'auto', 'writeParms'=>'readonly=1'),
		'user_lastvisit' 	=> array('title' => LAN_USER_15,	'tab'=>0, 'noedit'=>true, 'type' => 'datestamp', 	'width' => 'auto'),
		'user_currentvisit' => array('title' => LAN_USER_16,	'tab'=>0, 'noedit'=>true, 'type' => 'datestamp', 	'width' => 'auto'),
		'user_comments' 	=> array('title' => LAN_COMMENTS,	'tab'=>0, 'noedit'=>true, 'type' => 'int', 	'width' => 'auto','thclass'=>'right','class'=>'right'),
		'user_lastpost' 	=> array('title' => USRLAN_195,	'tab'=>0, 'noedit'=>true, 'type' => 'datestamp', 	'width' => 'auto'),
		'user_ip' 			=> array('title' => LAN_USER_18,	'tab'=>0, 'noedit'=>true, 'type' => 'ip',	'data'=>'str',	'width' => 'auto'),
		//	'user_prefs' 		=> array('title' => LAN_USER_20,	'type' => 'text', 	'width' => 'auto'),
		'user_visits' 		=> array('title' => LAN_USER_21,	'tab'=>0, 'noedit'=>true, 'type' => 'int', 'width' => 'auto','thclass'=>'right','class'=>'right'),
		'user_admin' 		=> array('title' => LAN_USER_22,	'tab'=>0, 'type' => 'method', 'width' => 'auto', 'thclass'=>'center', 'class'=>'center', 'filter'=>true, 'batch'=>true, 'readParms'=>'trueonly=1'),
		'user_perms' 		=> array('title' => LAN_USER_23,	'tab'=>0, 'type' => 'method', 'data'=>'str',	'width' => 'auto'),
		'user_pwchange'		=> array('title' => LAN_USER_24,	'tab'=>0, 'noedit'=>true, 'type'=>'datestamp' , 'width' => 'auto'),
		'user_signature'    => array('title' => LAN_USER_09,	'type' => 'textarea', 'data'=>'str',	'width' => 'auto', 'writeParms'=>array('size'=>'xxlarge'))
	);
	
	protected $fieldpref = array('user_ban','user_name','user_loginname','user_login','user_email','user_class','user_admin');
			
	protected $prefs = array(
	//	'anon_post'				=> array('title'=>PRFLAN_32, 	'type'=>'boolean'),
		'avatar_upload'				=> array('title' => USRLAN_44,  'type' => 'boolean', 'writeParms' => 'label=yesno', 'data' => 'int',),
		'photo_upload'				=> array('title' => USRLAN_53,  'type' => 'boolean', 'writeParms' => 'label=yesno', 'data' => 'int',),
		'im_width'					=> array('title' => USRLAN_47,  'type' => 'number',  'writeParms' => array('maxlength' => 4), 'help' => USRLAN_48, 'data' => 'int', ),
		'im_height'					=> array('title' => USRLAN_49,  'type' => 'number',  'writeParms' => array('maxlength' => 4), 'help' => USRLAN_50, 'data' => 'int', ),
		'profile_rate'				=> array('title' => USRLAN_126, 'type' => 'boolean', 'writeParms' => 'label=yesno', 'data' => 'int',),
		'profile_comments'			=> array('title' => USRLAN_127, 'type' => 'boolean', 'writeParms' => 'label=yesno', 'data' => 'int',),
		'force_userupdate'			=> array('title' => USRLAN_133, 'type' => 'boolean', 'writeParms' => 'label=yesno', 'help' => USRLAN_134, 'data' => 'int',),
		'del_unv'					=> array('title' => USRLAN_93,  'type' => 'number',  'writeParms' => array('maxlength' => 5, 'post' => USRLAN_95), 'help' => USRLAN_94, 'data' => 'int',),
		'del_accu'					=> array('title' => USRLAN_257, 'type' => 'boolean', 'writeParms' => 'label=yesno', 'data' => 'int',),
		'track_online'				=> array('title' => USRLAN_130, 'type' => 'boolean', 'writeParms' => 'label=yesno', 'help' => USRLAN_131, 'data' => 'int',),
		'memberlist_access'			=> array('title' => USRLAN_146, 'type' => 'userclass', 'writeParms' => 'classlist=public,member,guest,admin,main,classes,nobody', 'data' => 'int',),
		'signature_access'			=> array('title' => USRLAN_194, 'type' => 'userclass', 'writeParms' => 'classlist=member,admin,main,classes,nobody', 'data' => 'int',),
		'user_new_period'			=> array('title' => USRLAN_190,  'type' => 'number',  'writeParms' => array('maxlength' => 3, 'post' => LANDT_04s), 'help' => USRLAN_191, 'data' => 'int',),
	);
	
	public $extended = array();
	public $extendedData = array();



	function getExtended()
	{
		return $this->extendedData;
	}

	/**
	 * Turn a legacy array-form payload (array('data' => ..., '_FIELD_TYPES' => ...))
	 * into a flat column => array('value', 'type') map, applying the same value
	 * coercion and bind type the legacy bound insert/update path used. This keeps
	 * the storage format (int casts, toDB, NULL handling) identical while moving
	 * every value onto a bound query-builder parameter.
	 *
	 * @param array $arg legacy payload with a 'data' map and optional '_FIELD_TYPES'.
	 * @return array column => array('value' => mixed, 'type' => e_db::PARAM_*)
	 */
	public static function boundFieldsFromArrayForm(array $arg)
	{
		$data  = isset($arg['data']) ? $arg['data'] : array();
		$types = isset($arg['_FIELD_TYPES']) ? $arg['_FIELD_TYPES'] : array();
		$default = isset($types['_DEFAULT']) ? $types['_DEFAULT'] : 'string';

		$out = array();

		foreach($data as $field => $value)
		{
			$type = isset($types[$field]) ? $types[$field] : $default;

			$bound = array('value' => e107::getDb()->applyFieldType($type, $value));
			$bound['type'] = self::pdoBoundType($type, $bound['value']);

			$out[$field] = $bound;
		}

		return $out;
	}

	/**
	 * Bind-parameter type for a field, mirroring
	 * ConnectionTrait::_getPDOType (the original field type drives the bind
	 * type; a 'null' type emits PARAM_NULL only when the coerced value is null).
	 *
	 * @param string $type original field type.
	 * @param mixed $value coerced value from {@see \e107\Database\ConnectionInterface::applyFieldType()}.
	 * @return int e_db::PARAM_*
	 */
	private static function pdoBoundType($type, $value)
	{
		switch($type)
		{
			case 'int':
			case 'integer':
				return e_db::PARAM_INT;

			case 'null':
				return ($value === null) ? e_db::PARAM_NULL : e_db::PARAM_STR;

			default:
				return e_db::PARAM_STR;
		}
	}

	/**
	 * Insert a legacy array-form payload through the query builder, preserving the
	 * field-type coercion the legacy bound insert applied.
	 *
	 * @param e_db $db connection instance.
	 * @param string $table logical table name.
	 * @param array $arg legacy array-form payload.
	 * @return int|string|bool last insert id, true, or false on error (legacy shape).
	 */
	public static function builderInsertArrayForm($db, $table, array $arg)
	{
		$qb = $db->createQueryBuilder()->insert($table);

		foreach(self::boundFieldsFromArrayForm($arg) as $col => $bind)
		{
			$qb->set($col, $bind['value'], $bind['type']);
		}

		if($qb->execute() === false)
		{
			return false;
		}

		$id = $db->lastInsertId();

		return $id ? $id : true;
	}

	/**
	 * Update with a legacy array-form payload through the query builder, preserving
	 * the field-type coercion. The legacy 'WHERE' key (raw "user_extended_id=NN
	 * [LIMIT 1]") is reduced to bound predicates here.
	 *
	 * @param e_db $db connection instance.
	 * @param string $table logical table name.
	 * @param array $arg legacy array-form payload including a 'WHERE' element.
	 * @param int $whereId value for the (single-column) equality WHERE.
	 * @param string $whereCol column used in the WHERE equality.
	 * @param int|null $limit optional LIMIT carried by the legacy WHERE string.
	 * @return int|bool affected rows / true, or false on error.
	 */
	public static function builderUpdateArrayForm($db, $table, array $arg, $whereCol, $whereId, $limit = null)
	{
		$qb = $db->createQueryBuilder()->update($table);

		foreach(self::boundFieldsFromArrayForm($arg) as $col => $bind)
		{
			$qb->set($col, $bind['value'], $bind['type']);
		}

		$qb->where($whereCol, (int) $whereId);

		if($limit !== null)
		{
			$qb->setMaxResults((int) $limit);
		}

		return $qb->execute();
	}

	function ListObserver()
	{
		parent::ListObserver(); 

		$this->fields['user_image']['width'] = '80px';

		if (isset($this->fields['user_image']))  // Move avatar to 2nd column
		{
	        $item = $this->fields['user_image'];
	        unset($this->fields['user_image']);

	        $firstPart = array_slice($this->fields, 0, 2, true);
	        $secondPart = array_slice($this->fields, 2, null, true);

	        $this->fields = $firstPart + ['user_image' => $item] + $secondPart;
        } 
	}

	function init()
	{
	
		$sql = e107::getDb();
		$tp = e107::getParser();


		// init() runs whatever the route, including one the dispatcher has already
		// rewritten to e403, so main/maintenance is enforced here as well.
		if(!empty($_POST['resendToAll']) && getperms('4'))
		{
			$resetPasswords = !empty($_POST['resetPasswords']);
			$age = vartrue($_POST['resendAge'], 24);
			$class = vartrue($_POST['resendClass'], false);
			$this->resend_to_all($resetPasswords, $age, $class);
		}

		
		if($this->getAction() == 'edit' && !empty($_GET['readonly']))
		{
			$this->fields['user_class']['noedit'] = true;
		}
		elseif($this->getAction() == 'edit')
		{
			$this->fields['user_class']['type'] = 'method';
			$this->fields['user_sess']['type'] = 'method';
			$this->fields['user_sess']['noedit'] = false;
			$this->fields['user_sess']['title'] = LAN_USER_06;
		}






		
		// Extended fields - FIXME - better field types
		
		$categories = array();

		if($rows = $sql->createQueryBuilder()
			->select('*')->from('user_extended_struct')
			->where('user_extended_struct_text', '!=', '_system_')
			->orderBy('user_extended_struct_parent', 'ASC')
			->addOrderBy('user_extended_struct_order', 'ASC')
			->fetchAll())
		{
			// TODO FIXME use the handler to build fields and field attributes
			// FIXME a way to load 3rd party language files for extended user fields
			e107::coreLan('user_extended');

			$dataMode = ($this->getAction() === 'list') ? 'str' : false;  // allow for search of extended fields.

			foreach ($rows as $row)
			{
				if((int) $row['user_extended_struct_type'] === 0)
				{
					$categories[(int) $row['user_extended_struct_id']] = $row;
					continue;
				}

				if((int) $row['user_extended_struct_type'] === 12) // EUF_ADDON
				{
					$attrib = e107::unserialize($row['user_extended_struct_values']);
					if(!empty($attrib['nolist']))
					{
						continue;
					}
				}

				if(e107::getUserExt()->user_extended_reserved($row['user_extended_struct_name']))
				{
					continue;
				}

				$field = "user_".$row['user_extended_struct_name'];
				// $title = ucfirst(str_replace("user_","",$field));
				$label = $this->extendedLabel($row['user_extended_struct_text']);
				$this->fields[$field] = array('__tableField'=>'ue.'.$field, 'title' => $label,'width' => 'auto', 'type'=>'method', 'readParms'=>array('ueType'=>$row['user_extended_struct_type']), 'method'=>'user_extended', 'data'=>$dataMode, 'tab'=>1, 'noedit'=>false);
			
				$this->extended[] = $field;
				$this->extendedData[$field] = $row;
			}
		}


		if(empty($this->extended))
		{
			$this->tabs = false;
		}
		else
		{
			$heldCategories = array();

			foreach($this->extended as $field)
			{
				$parent = (int) $this->extendedData[$field]['user_extended_struct_parent'];

				if(isset($categories[$parent]))
				{
					$this->fields[$field]['tab'] = 'category'.$parent;
					$heldCategories[$parent] = true;
				}
			}

			$this->tabs = $this->extendedFieldTabs(array_intersect_key($categories, $heldCategories));
		}


	//	$this->fields['user_signature'] = array('title' => LAN_USER_09,	'type' => 'textarea', 'data'=>'str',	'width' => 'auto', 'writeParms'=>array('size'=>'xxlarge'));
//		$this->fields['user_signature']['writeParms']['data'] = e107::getUserClass()->uc_required_class_list("classes");
		$this->fields['options'] = array('title'=> LAN_OPTIONS."&nbsp;",	'type' => 'method',	'forced'=>TRUE, 'width' => '10%', 'thclass' => 'right last', 'class' => 'left');

				
		if(!getperms('4|U0')) // Quick Add User Access Only. 
		{
			unset($this->fields['checkboxes']);
			unset($this->fields['options']);
			foreach($this->fields as $fld=>$val)
			{
				 $this->fields[$fld]['inline'] = false;
			}

		}	
		
		if(!empty($_GET['readonly']))
		{
			$this->setTriggersEnabled(false);
			$this->setDefaultTrigger(false);

			foreach($this->fields as $key=>$v)
			{
				if($key == 'options' || $key == 'checkboxes')
				{
					continue;
				}

				$this->fields[$key]['readonly'] = 3;

			}
		}
	//	print_a($this->fields);
		if(!empty($_GET['iframe']))
		{
			define('e_IFRAME', true);
		}



	}



	public function getAvatarList()
	{
		$avs = array(''=>LAN_NONE);
		$upload = array();
		$sys = array();
		$uploaded = e107::getFile()->get_files(e_AVATAR_UPLOAD);
		foreach($uploaded as $f)
		{
			$id = '-upload-'.$f['fname'];
			$upload[$id] = $f['fname'];	
		}
		$system = e107::getFile()->get_files(e_AVATAR_DEFAULT);
		foreach($system as $f)
		{
			$id = $f['fname'];
			$sys[$id] = $f['fname'];	
		}
		
		$avs['uploaded'] = $upload;
		$avs['system'] = $sys;	
		
		return $avs;
	}


	public function afterDelete($deleted_data, $id, $deleted_check)
	{
		if(!empty($id))
		{
			$sql = e107::getDb();
			$sql->createQueryBuilder()->delete('user_extended')
				->where('user_extended_id', (int) $id)
				->execute();

			if($deleted_check && (int) $id > 0)
			{
				e107::getPasskeys()->forgetAccount((int) $id);
			}

			e107::getCache()->clear('online_menu_member_newest');
			e107::getCache()->clear('online_menu_member_total');

			// Trigger admin_user_delete
			e107::getEvent()->trigger('admin_user_delete', $deleted_data);
		}

	}




	/**
	 * A user moderator, who holds U0 and not the editor, writes a member's status, display name, real name and custom title from the list, and no other field.
	 */
	public function hasListWriteAccess($field)
	{
		return parent::hasListWriteAccess($field)
			|| (in_array($field, array('user_ban', 'user_name', 'user_login', 'user_customtitle'), true)
				&& e107::getUser()->checkAdminPerms('U0'));
	}

	/**
	 * Whether the caller may grant or revoke administrator status. '3' is
	 * "Modify Admin perms", which is what ListUnadminTrigger() and
	 * AdminObserver() already require, and what the permission widgets already
	 * render against.
	 *
	 * Routed through the user model rather than getperms() so the permission
	 * emulation overlay is honoured.
	 *
	 * @return bool
	 */
	private function canGrantAdmin()
	{
		return e107::getUser()->checkAdminPerms('3');
	}

	/**
	 * Record the refusal of a privileged action the way the rest of this file
	 * records it, so an administrator sees why nothing happened and the attempt
	 * is in the admin log.
	 *
	 * @param string $detail what was refused
	 * @return void
	 */
	private function refuseAdminAction($detail)
	{
		$user = e107::getUser();

		e107::getMessage()->addError(USRLAN_226);
		e107::getLog()->add('USET_08', $detail.' ('.$user->getId().' '.$user->getName().')', E_LOG_INFORMATIVE);
	}

	/**
	 * @param array $new_data posted data, merged over the record on return
	 * @param array $old_data the record as it stands
	 * @param int $id
	 * @return array|false false refuses the save outright
	 */
	public function beforeUpdate($new_data, $old_data, $id)
	{
		$tp = e107::getParser();

		// An account this caller may not unadmin is an account this caller may
		// not rewrite: user_password and user_email are on the same form, and
		// either of them is a takeover of the administrator being edited.
		if(!$this->canGrantAdmin() && !empty($old_data['user_admin']) && (int) $id !== (int) USERID)
		{
			$this->refuseAdminAction('Refused an edit of administrator '.(int) $id);
			return false;
		}

		if(array_key_exists('user_class', $new_data) && $new_data['user_class'] === null)
		{
			$new_data['user_class'] = '';
		}

		if(isset($new_data['user_class']) && is_array($new_data['user_class']))
		{
			$new_data['user_class'] = implode(',', $this->classesAfterTree(varset($old_data['user_class'], ''), $new_data['user_class']));
		}

		if(isset($new_data['user_class'])
			&& (!$this->isClassList($new_data['user_class'])
				|| $this->refusesClassChange($new_data['user_class'], varset($old_data['user_class'], ''))))
		{
			$this->refuseAdminAction('Refused a user class change on user '.(int) $id);
			return false;
		}

		$pwdField = 'user_password_'.$id;

		if(!empty($new_data[$pwdField]))
		{
			$new_data['user_password'] = $new_data[$pwdField];
			unset($new_data[$pwdField]);
		}

	//	e107::getMessage()->addInfo(print_a($new_data,true));

		if(empty($new_data['user_password']))
		{
			$new_data['user_password'] = $old_data['user_password'];
		}
		else 
		{

			// issues #3126, #3143: Login not working after admin set a new password using the backend
			// Backend used user_login instead of user_loginname (used in usersettings) and did't escape the password.
			$savePassword = $new_data['user_password'];
			$loginname = $new_data['user_loginname'] ? $new_data['user_loginname'] : $old_data['user_loginname'];
			$email = (isset($new_data['user_email']) && $new_data['user_email']) ? $new_data['user_email'] : $old_data['user_email'];
			$new_data['user_password'] = e107::getUserSession()->HashPassword($savePassword, $loginname);

			if(e107::getUser()->isMainAdmin())
			{
				e107::getMessage()->addDebug("Password Hash: ".$new_data['user_password']);
			}
		}
		
		if(!$this->canGrantAdmin())
		{
			$new_data['user_admin'] = varset($old_data['user_admin'], 0);
		}

		$new_data['user_perms'] = $this->canGrantAdmin() && !empty($new_data['perms'])
			? e107::getUserPerms()->serializeDefinedPerms((array) $new_data['perms'], e107::getUser()->isMainAdmin(), e107::getParser())
			: varset($old_data['user_perms'], '');

		if($this->getAction() === 'edit')
		{
			$keepsPhoto = empty($new_data['user_delete_photo']) || pathinfo(varset($old_data['user_sess'], ''), PATHINFO_EXTENSION) === '';
			$new_data['user_sess'] = $keepsPhoto ? varset($old_data['user_sess'], '') : '';
			if(!empty($this->extended))
			{
				$new_data['user_hidden_fields'] = $this->hiddenFieldsAfterForm(varset($old_data['user_hidden_fields'], ''), (array) varset($new_data['hide'], array()));
			}

			$this->writeExtended($new_data, $id);
		}

		return $new_data;
	}
	

	/** Store the extended field values in $new_data on the account $new_data['submit_value'] names, which must be an id the caller chose, never a posted one. */
	function saveExtended($new_data)
	{
		$this->writeExtended($new_data, varset($new_data['submit_value'], 0));
	}

	/** Store the extended field values and hidden-field flags in $new_data on the account $id. */
	private function writeExtended($new_data, $id)
	{
		$update = array();
		$fieldtype = array();
		foreach($this->extended as $key) // Grab Extended field data.
		{
			if(!isset($new_data['ue'][$key]) && e107::getUserExt()->isRefusedDbField($this->extendedData[$key]))
			{
				continue;
			}

			$update['data'][$key] = vartrue($new_data['ue'][$key],'_NULL_');
		}

		if(isset($new_data['user_hidden_fields']))
		{
			$update['data']['user_hidden_fields'] = $new_data['user_hidden_fields'];
		}

		e107::getMessage()->addDebug(print_a($update,true));

		if(!empty($update))
		{
			e107::getUserExt()->addFieldTypes($update);

			$extCount = e107::getDb()->createQueryBuilder()->from('user_extended')
				->where('user_extended_id', (int) $id)
				->count('user_extended_id');

			if(!$extCount)
			{
				$update['data']['user_extended_id'] = (int) $id;
				if(self::builderInsertArrayForm(e107::getDb(), 'user_extended', $update))
				{
					// e107::getMessage()->addSuccess(LAN_UPDATED.': '.ADLAN_78); // not needed see pull/1816
					e107::getMessage()->addDebug(LAN_UPDATED.': '.ADLAN_78); // let's put it in debug instead
				}
				else
				{
					e107::getMessage()->addError(LAN_UPDATED_FAILED.': '.ADLAN_78);
					$error = e107::getDb()->getLastErrorText();
					e107::getMessage()->addDebug($error);
					e107::getMessage()->addDebug(print_a($update,true));


					e107::getDb()->getLastErrorText();
				}
			}
			else
			{
				if(self::builderUpdateArrayForm(e107::getDb(), 'user_extended', $update, 'user_extended_id', (int) $id)===false)
				{
					e107::getMessage()->addError(LAN_UPDATED_FAILED.': '.ADLAN_78);
					$error = e107::getDb()->getLastErrorText();
					e107::getMessage()->addDebug($error);
					e107::getMessage()->addDebug(print_a($update,true));

				}
				else
				{
					 e107::getMessage()->reset(E_MESSAGE_SUCCESS)->addSuccess(LAN_UPDATED); 
					e107::getMessage()->addDebug(LAN_UPDATED.': '.ADLAN_78); // let's put it in debug instead
				}
			}
		}


	}


	/**
	 * Unban user trigger
	 * @param int $userid
	 * @return void
	 */
	public function ListUnbanTrigger($userid)
	{
		if($this->refusesRowTrigger('unban', $userid))
		{
			return;
		}

		$userid = intval($userid);
		$sql = e107::getDb();
		$tp = e107::getParser();
		$sysuser = e107::getSystemUser($userid, false);
		
		if(!$sysuser->getId())
		{
			e107::getMessage()->addError(USRLAN_223);
			return;
		}

		$row = e107::user($userid);

		$sysuser->set('user_ban', 2)
		->set('user_sess', e_user_model::randomKey())
		->save();
		
		$sql->createQueryBuilder()->delete('banlist')
			->where('banlist_ip', $row['user_ip'])
			->execute();
		e107::getIPHandler()->regenerateFiles();

		$vars = array('x'=>$sysuser->getId(), 'y'=> $sysuser->getName(), 'z'=> $sysuser->getValue('email'));

		e107::getLog()->add('USET_06', $tp->lanVars( USRLAN_162, $vars), E_LOG_INFORMATIVE);
		e107::getMessage()->addSuccess(self::accountLabel($sysuser).' '.USRLAN_9);
		
		// List data reload
		$this->getTreeModel()->loadBatch(true);
	}
	
	/**
	 * Ban user trigger
	 * @param int $userid
	 * @return void
	 */
	public function ListBanTrigger($userid)
	{
		if($this->refusesRowTrigger('ban', $userid))
		{
			return;
		}

		$userid = intval($userid);
		$sql = e107::getDb();
		$mes = e107::getMessage();
		$admin_log = e107::getLog();
		$iph = e107::getIPHandler();
		$tp = e107::getParser();
		
		$sysuser = e107::getSystemUser($userid, false);
		if(!$sysuser->getId())
		{
			$mes->addError(USRLAN_223);
			return;
		}
		$row = $sysuser->getData();
		
		if (($row['user_perms'] == "0") || ($row['user_perms'] == "0."))
		{
			$mes->addWarning(USRLAN_7);
		}
		else
		{
			if ($sql->createQueryBuilder()->update('user')
				->set('user_ban', '1')
				->where('user_id', (int) $userid)
				->execute())
			{
				$vars = array('x'=>$row['user_id'], 'y'=> $row['user_name']);
				e107::getLog()->add('USET_05',$tp->lanVars(USRLAN_161, $vars), E_LOG_INFORMATIVE);
				$mes->addSuccess("(".$userid.".".$tp->attributeValue($row['user_name'])." - ".$tp->attributeValue($row['user_email']).") ".USRLAN_8);
			}
			if (trim($row['user_ip']) == "")
			{
				$mes->addInfo(USRLAN_135);
			}
			else
			{
				if($sql->createQueryBuilder()->from('user')
					->where('user_ip', $row['user_ip'])
					->where('user_ban', 0)
					->where('user_id', '<>', (int) $userid)
					->count() > 0)
				{
					// Other unbanned users have same IP address
					$mes->addWarning(str_replace("{IP}", $iph->ipDecode($row['user_ip']), USRLAN_136));
				}
				else
				{
					if ($iph->add_ban(eIPHandler::BAN_TYPE_USER, USRLAN_149.$row['user_name'].'/'.$row['user_loginname'], $row['user_ip'], USERID))
					{
						// Successful IP ban
						$mes->addSuccess(str_replace("{IP}", $iph->ipDecode($row['user_ip']), USRLAN_137));
					}
					else
					{
						// IP address on whitelist
						$mes->addWarning(str_replace("{IP}", $iph->ipDecode($row['user_ip']), USRLAN_150));
					}
				}
			}
		}
		
		// List data reload
		$this->getTreeModel()->loadBatch(true);
	}

	/**
	 * Activate user trigger
	 */
	public function ListVerifyTrigger($userid)
	{
		if($this->refusesRowTrigger('verify', $userid))
		{
			return;
		}

		$userid = intval($userid);
		$e_event = e107::getEvent();
		$admin_log = e107::getLog();
		$sysuser = e107::getSystemUser($userid, false);
		$userMethods = e107::getUserSession();
		$mes = e107::getMessage();
		$tp = e107::getParser();
		
		$uid = intval($userid);
		if ($sysuser->getId())
		{
			$sysuser->set('user_ban', '0')
				->set('user_sess', '');
				
			$row = $sysuser->getData();
			
			if ($initUserclasses = $userMethods->userClassUpdate($row, 'userall'))
			{
				$row['user_class'] = $initUserclasses;
			}

			$userMethods->addNonDefaulted($row);
			$sysuser->setData($row);

		//	$res = $sysuser->getData();
		//	e107::getDebug()->log($res);

			$sysuser->save();

			$vars = array(
				'x' => $sysuser->getId(),
				'y' => $sysuser->getName(),
				'z' => $sysuser->getValue('email')
			);

			e107::getLog()->add('USET_10', $tp->lanVars( USRLAN_166, $vars), E_LOG_INFORMATIVE);
			e107::getEvent()->trigger('userfull', $row); //BC
			e107::getEvent()->trigger('admin_user_activated', $row);
			
			$mes->addSuccess(USRLAN_86." (#".$sysuser->getId()." : ".e107::getParser()->attributeValue($sysuser->getName()).' - '.e107::getParser()->attributeValue($sysuser->getValue('email')).")");
			
			$this->getTreeModel()->loadBatch(true);

			if ((int) e107::pref('core', 'user_reg_veri') == 2)
			{
				if($sysuser->email('activated', array('mail_subject' => USRLAN_113.' '.SITENAME)) === true)
				{
					$mes->addSuccess(USRLAN_224." ".e107::getParser()->attributeValue($sysuser->getName()).' ('.e107::getParser()->attributeValue($sysuser->getValue('email')).')');
				}
				else 
				{
					$mes->addError(USRLAN_225." ".e107::getParser()->attributeValue($sysuser->getName()).' ('.e107::getParser()->attributeValue($sysuser->getValue('email')).')');
				}
			}
		}
		else
		{
			$mes->addError(USRLAN_223);
			return;
		}
	}

	/**
	 * Main admin login as system user trigger
	 */
	public function ListLoginasTrigger($userid)
	{
		$mes = e107::getMessage();

		if(e107::getUser()->getSessionDataAs())
		{
			$mes->addWarning(USRLAN_AS_3);
		}
	  	elseif(e107::getUser()->loginAs($userid))
	  	{ 
	  		$sysuser = e107::getSystemUser($userid);
			$user = e107::getUser();
			
			// TODO - lan
			$mes->addSuccess('Successfully logged in as '.e107::getParser()->attributeValue($sysuser->getName()).' <a href="'.e_ADMIN_ABS.'users.php?mode=main&amp;action=logoutas&amp;e-token='.defset('e_TOKEN').'">[logout]</a>')
				->addSuccess('Please, <a href="'.SITEURL.'" rel="external">Leave Admin</a> to browse the system as this user. Use &quot;Logout&quot; option in Administration to end front-end session');
			
			$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');
			$replace = array($sysuser->getId(), $sysuser->getName(), $sysuser->getValue('email'), $user->getId(), $user->getName(), $user->getValue('email'));
			
			 // TODO - lan
			$lan = 'Administrator --ADMIN_EMAIL-- (#--ADMIN_UID--, --ADMIN_NAME--) has logged in as the user --EMAIL-- (#--UID--, --NAME--)';
			
			e107::getLog()->add('USET_100', str_replace($search, $replace, $lan), E_LOG_INFORMATIVE);
			
			$eventData = array('user_id' => $sysuser->getId(), 'admin_id' => $user->getId());
			e107::getEvent()->trigger('loginas', $eventData); // BC
			e107::getEvent()->trigger('admin_user_loginas', $eventData); 
			
	  	}
	}

	/**
	 * Main admin logout as a system user trigger.
	 *
	 * Ending the impersonated session is a state change, so a GET has to carry
	 * the e-token core's own links publish and {@see e_core_session::attest()}
	 * decides whether it is the right one. The user list posts this action
	 * instead, and a POST is policed by attest() already.
	 */
	public function LogoutasObserver()
	{
		if($this->refuseTokenlessGet())
		{
			$this->redirect('list', 'main', true);
			return;
		}

		$user = e107::getUser();
		$sysuser = e107::getSystemUser($user->getSessionDataAs(), false);

	  	if(e107::getUser()->logoutAs() && $sysuser && $sysuser->getId())
	  	{
	  		 // TODO - lan
			e107::getMessage()->addSuccess('Successfully logged out from '.e107::getParser()->attributeValue($sysuser->getName()).' ('.e107::getParser()->attributeValue($sysuser->getValue('email')).') account', 'default', true);
			
			$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');
			$replace = array($sysuser->getId(), $sysuser->getName(), $sysuser->getValue('email'), $user->getId(), $user->getName(), $user->getValue('email'));
			
			 // TODO - lan
			$lan = 'Administrator --ADMIN_EMAIL-- (#--ADMIN_UID--, --ADMIN_NAME--) has logged out as the user --EMAIL-- (#--UID--, --NAME--)';
			
			e107::getLog()->add('USET_101', str_replace($search, $replace, $lan), E_LOG_INFORMATIVE);
			
			$eventData = array('user_id' => $sysuser->getId(), 'admin_id' => $user->getId());
			e107::getEvent()->trigger('logoutas', $eventData); //BC 
			e107::getEvent()->trigger('admin_user_logoutas', $eventData); 
			$this->redirect('list', 'main', true);
	  	}
		

  		 if(!$sysuser->getId()) e107::getMessage()->addError(LAN_USER_NOT_FOUND);
	}

	public function LogoutasPage()
	{
		// System Message only on non-successful logout as another user 
	}


	/**
	 * Start admin permission emulation of the posted user id (#5745).
	 * POST + e-token are enforced (see the top of this file and the session
	 * check in class2.php). The user model applies all rules: the real user
	 * must be a main admin and the target must exist, must not be the
	 * current user and must not be a main admin.
	 *
	 * @return void
	 */
	public function emulatePage()
	{
		$user = e107::getUser();
		$mes = e107::getMessage();
		$uid = !empty($_POST['userid']) ? (int) $_POST['userid'] : 0;

		if($uid && $user->emulateAs($uid))
		{
			$target = $user->getEmulatedUser();

			// TODO - lan
			$mes->addSuccess('Now emulating the permissions of <strong>'.e107::getParser()->attributeValue($target->getName()).'</strong>. Your identity is unchanged.', 'default', true);

			$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');
			$replace = array($target->getId(), $target->getName(), $target->get('user_email'), $user->getId(), $user->getName(), $user->get('user_email'));

			// TODO - lan
			$lan = 'Administrator --ADMIN_EMAIL-- (#--ADMIN_UID--, --ADMIN_NAME--) started emulating the permissions of user --EMAIL-- (#--UID--, --NAME--)';

			e107::getLog()->add('USET_102', str_replace($search, $replace, $lan), E_LOG_INFORMATIVE);

			$eventData = array('user_id' => $target->getId(), 'admin_id' => $user->getId());
			e107::getEvent()->trigger('admin_user_emulate', $eventData);
		}
		elseif($uid)
		{
			$mes->addError(LAN_NO_PERMISSIONS, 'default', true);
		}

		$this->redirect('list', 'main', true);
	}

	/**
	 * Stop admin permission emulation (#5745). POST only; e-token is
	 * enforced like every other admin POST. getEmulatedUser() is non-null
	 * only if this request's loadEmulation() re-verification confirmed the
	 * real user is a main admin.
	 */
	public function EmulatestopObserver()
	{
		$user = e107::getUser();
		$target = $user->getEmulatedUser();

		if($_SERVER['REQUEST_METHOD'] !== 'POST' || null === $target)
		{
			$this->redirect('list', 'main', true);
			return;
		}

		if($user->stopEmulation())
		{
			// TODO - lan
			e107::getMessage()->addSuccess('Stopped emulating the permissions of <strong>'.e107::getParser()->attributeValue($target->getName()).'</strong>.', 'default', true);

			$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');
			$replace = array($target->getId(), $target->getName(), $target->get('user_email'), $user->getId(), $user->getName(), $user->get('user_email'));

			// TODO - lan
			$lan = 'Administrator --ADMIN_EMAIL-- (#--ADMIN_UID--, --ADMIN_NAME--) stopped emulating the permissions of user --EMAIL-- (#--UID--, --NAME--)';

			e107::getLog()->add('USET_103', str_replace($search, $replace, $lan), E_LOG_INFORMATIVE);

			$eventData = array('user_id' => $target->getId(), 'admin_id' => $user->getId());
			e107::getEvent()->trigger('admin_user_emulate_stop', $eventData);
		}

		$this->redirect('list', 'main', true);
	}

	public function EmulatestopPage()
	{
		// Work done in EmulatestopObserver(); required so _preDispatch() keeps the action.
	}

	public function copypermsPage()
	{
		if(getperms('0') && !empty($_POST['userid']))
		{
			$uid = (int) $_POST['userid'];
			e107::getSession()->set('copyperms',$uid);
			$user = e107::user($uid);
			e107::getMessage()->addSuccess("Copied permissions of <strong>".e107::getParser()->attributeValue($user['user_name'])."</strong> to clipboard.", 'default', true);;
		}

		$this->redirect('list', 'main', false);

	}

	public function pastepermsPage()
	{
		$originUser = (int) e107::getSession()->get('copyperms', true);

		if(getperms('0') && !empty($_POST['userid']) && $originUser)
		{
			if(!$user = e107::getDb()->createQueryBuilder()
				->select('user_name', 'user_admin', 'user_class', 'user_perms')->from('user')
				->where('user_id', (int) $originUser)
				->fetchRow())
			{
				e107::getMessage()->addError("Failed to retrieve user permissions.", 'default', true);
				return;
			}

			$destUser = (int) $_POST['userid'];

			$sysuser = e107::getSystemUser($destUser, false);

			 $result =	$sysuser->set('user_perms', $user['user_perms'])
				->set('user_class', $user['user_class'])
				->save();

				$name = $sysuser->getName();

			e107::getMessage()->addSuccess("Copied permissions from <strong>".e107::getParser()->attributeValue($user['user_name'])."</strong> to <strong>".e107::getParser()->attributeValue($name)."</strong>.", 'default', true);;
		}

		$this->redirect('list', 'main', false);

	}


	/**
	 * Column names a batch may address on this page.
	 *
	 * e_admin_ui::handleListBatch() takes the target column straight out of the
	 * posted trigger string and hands it to the tree model, which writes it
	 * without passing through beforeUpdate() and without consulting the field
	 * declaration. The rendered batch menu is therefore not the limit of what
	 * can be posted: user_password and user_email are as reachable as
	 * user_admin. Confine a batch to the columns this page declares batchable.
	 *
	 * @param string $batch_trigger
	 * @return bool true when the batch must not run
	 */
	private function refusesBatch($batch_trigger)
	{
		$batch_trigger = (string) $batch_trigger;

		// The dispatcher returns on a posted cancel, so nothing runs to refuse.
		if($this->getPosted('etrigger_cancel'))
		{
			return false;
		}

		// A plugin batch addon, dispatched by e_admin_ui rather than written to
		// a column of this table.
		if(strpos($batch_trigger, 'batch_') === 0)
		{
			return false;
		}

		$trigger = $this->batchTriggerSegments($batch_trigger);
		$type = $trigger[0];

		// The export batch reads.
		if($type === 'export')
		{
			return false;
		}

		if($this->batchSelectsProtectedAdmin())
		{
			return true;
		}

		// handleListDeleteBatch() has its own confirm screen and names no column.
		if($type === 'delete')
		{
			return false;
		}

		$isTyped = $this->isTypedBatchTrigger($type);
		$field = $this->batchTriggerField($trigger);

		if(!$this->isBatchField($field))
		{
			return true;
		}

		if($field === 'user_class')
		{
			return $this->refusesClassBatch($type, varset($trigger[$isTyped ? 2 : 1], ''));
		}

		if($field === 'user_ban')
		{
			return $this->refusesStatusBatch($trigger);
		}

		return ($field === 'user_admin' || $field === 'user_perms') && !$this->canGrantAdmin();
	}

	/**
	 * Whether a user moderator, who writes the status without the editor, posted a status batch the batch menu does not offer.
	 *
	 * @param array $trigger segments of the posted batch trigger
	 * @return bool true when the batch must not run
	 */
	private function refusesStatusBatch(array $trigger)
	{
		if(parent::hasListWriteAccess('user_ban'))
		{
			return false;
		}

		$offered = array_map('strval', array_keys($this->getUI()->user_ban('', 'batch')));

		return count($trigger) !== 2 || $trigger[0] !== 'user_ban' || !in_array($trigger[1], $offered, true);
	}

	/**
	 * Whether a user_class batch writes a class {@see users_admin_ui::refusesAddedClasses()} refuses, or withdraws one {@see users_admin_ui::checkAllowed()} bars, or writes anything but the class list it names.
	 *
	 * @param string $type the batch command, as {@see e_admin_controller_ui::batchTriggerSegments()} gives it
	 * @param string $named the segment of the trigger that names a class, as stored, if it has one
	 * @return bool true when the batch must not run
	 */
	private function refusesClassBatch($type, $named)
	{
		if($type === 'ucdelall')
		{
			return false;
		}

		if(in_array($type, array('bool', 'boolreverse', 'sefgen'), true) || !$this->isClassList($named))
		{
			return true;
		}

		$named = $this->classIdsIn($named);
		$withdraws = in_array($type, array('deattach', 'ucremove'), true);

		if($withdraws ? $this->refusesClasses($named) : $this->refusesAddedClasses($named))
		{
			return true;
		}

		$attaches = array('attach', 'deattach', 'ucadd', 'ucremove');

		return !in_array($type, $attaches, true) && $this->refusesClasses($this->selectedClassIds());
	}

	/**
	 * Whether a value is a comma-separated list of class ids, or empty: the one shape user_class is stored in.
	 *
	 * @param mixed $value
	 * @return bool
	 */
	private function isClassList($value)
	{
		return is_scalar($value) && preg_match('/\A(\d+(,\d+)*)?\z/', (string) $value) === 1;
	}

	/**
	 * The classes the selected accounts hold, which a wholesale batch takes away from them.
	 *
	 * @return array class id => class id
	 */
	private function selectedClassIds()
	{
		$classes = array();

		foreach($this->batchSelection() as $id)
		{
			$id = (int) $id;

			if($id < 1)
			{
				continue;
			}

			$classes += $this->classIdsIn(e107::getSystemUser($id, false)->get('user_class'));
		}

		return $classes;
	}

	/**
	 * Whether the posted list adds a class {@see users_admin_ui::refusesAddedClasses()} refuses, or drops one {@see users_admin_ui::checkAllowed()} bars.
	 *
	 * @param string|array $posted
	 * @param string|array $stored
	 * @return bool true when the change must not be saved
	 */
	private function refusesClassChange($posted, $stored)
	{
		$posted = $this->classIdsIn($posted);
		$stored = $this->classIdsIn($stored);

		return $this->refusesAddedClasses(array_diff($posted, $stored)) || $this->refusesClasses(array_diff($stored, $posted));
	}

	/**
	 * Whether any of these classes, given to an account, is one no account may hold or the caller may not assign.
	 *
	 * @param array $classes class ids
	 * @return bool
	 */
	private function refusesAddedClasses($classes)
	{
		return $classes !== e107::getUserClass()->classesTakingMembers($classes) || $this->refusesClasses($classes);
	}

	/**
	 * Whether any of these classes is one the caller may not assign or withdraw.
	 *
	 * @param array $classes class ids
	 * @return bool
	 */
	private function refusesClasses($classes)
	{
		foreach($classes as $class)
		{
			if(!$this->checkAllowed($class))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * The class ids in a stored or posted class list, keyed by id so one class counts once.
	 *
	 * @param string|array $value comma-separated list, or an array of ids
	 * @return array class id => class id
	 */
	private function classIdsIn($value)
	{
		$ids = array();

		foreach(is_array($value) ? $value : explode(',', (string) $value) as $id)
		{
			$id = trim((string) $id);

			if($id !== '')
			{
				$ids[(int) $id] = (int) $id;
			}
		}

		return $ids;
	}

	/**
	 * The administrator rule against the rows a posted batch acts on, which writes through
	 * {@see e_admin_tree_model::batchUpdate()} and so never reaches
	 * {@see users_admin_ui::beforeUpdate()}.
	 *
	 * @return bool
	 */
	private function batchSelectsProtectedAdmin()
	{
		return $this->holdsProtectedAdmin($this->batchSelection());
	}

	/**
	 * Whether any of these rows is an administrator this caller may not rewrite, which is the
	 * rule {@see users_admin_ui::beforeUpdate()} applies on the edit route.
	 *
	 * @param array $ids rows the request acts on
	 * @return bool
	 */
	private function holdsProtectedAdmin(array $ids)
	{
		if($this->canGrantAdmin())
		{
			return false;
		}

		$self = (int) e107::getUser()->getId();

		foreach(array_unique($ids) as $id)
		{
			$id = (int) $id;

			if($id < 1 || $id === $self)
			{
				continue;
			}

			$target = e107::getSystemUser($id, false);

			if($target->getId() && $target->get('user_admin'))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * The administrator rule on a single-row trigger, with the refusal recorded when it bites.
	 *
	 * @param string $trigger posted trigger name, as the admin log records it
	 * @param int $userid row the trigger acts on
	 * @return bool true when the trigger must not write
	 */
	private function refusesRowTrigger($trigger, $userid)
	{
		if(!$this->holdsProtectedAdmin(array($userid)))
		{
			return false;
		}

		$this->refuseAdminAction('Refused the '.$trigger.' of administrator '.(int) $userid);

		return true;
	}

	/**
	 * Every row a posted batch acts on: the ticked selection, and the ids a confirmed delete
	 * carries in delete_confirm_value instead of it.
	 *
	 * @return array
	 */
	private function batchSelection()
	{
		$selected = (array) $this->getPosted($this->getFieldAttr('checkboxes', 'toggle', 'multiselect'), array());

		return array_merge($selected, $this->confirmedSelection());
	}

	/**
	 * The ids a confirmed delete carries in delete_confirm_value, which is where the confirm
	 * screen's second round trip puts them instead of the checkbox column.
	 *
	 * @return array
	 */
	private function confirmedSelection()
	{
		$confirmed = $this->getPosted('delete_confirm_value', '');

		return is_scalar($confirmed) ? explode(',', (string) $confirmed) : array();
	}

	/**
	 * @param string $batch_trigger
	 * @return void
	 */
	public function ListBatchTrigger($batch_trigger)
	{
		if($this->refusesBatch($batch_trigger))
		{
			$this->refuseSubmission($batch_trigger);
			return;
		}

		parent::ListBatchTrigger($batch_trigger);
	}

	/**
	 * The grid route reaches the same handler through its own trigger, so it
	 * needs the same guard.
	 *
	 * @param string $batch_trigger
	 * @return void
	 */
	public function GridBatchTrigger($batch_trigger)
	{
		if($this->refusesBatch($batch_trigger))
		{
			$this->refuseSubmission($batch_trigger);
			return;
		}

		parent::GridBatchTrigger($batch_trigger);
	}

	/**
	 * The single-row delete route, which carries no rule of its own.
	 *
	 * @param array $posted rows the delete acts on, keyed by id
	 * @return void
	 */
	public function ListDeleteTrigger($posted)
	{
		if(!$this->getPosted('etrigger_cancel')
			&& $this->holdsProtectedAdmin(array_merge(array_keys((array) $posted), $this->confirmedSelection())))
		{
			$this->refuseSubmission('delete');
			return;
		}

		parent::ListDeleteTrigger($posted);
	}

	/**
	 * Refuse a trigger and drop the whole submission, so no later trigger in the same request
	 * reads the selection this one turned down.
	 *
	 * @param string $trigger posted trigger name, as the admin log records it
	 * @return void
	 */
	private function refuseSubmission($trigger)
	{
		$this->refuseAdminAction('Refused the trigger '.e107::getParser()->toDB($trigger));
		$this->setPosted(array());
	}

	/**
	 * The export batch reads rather than writes, so the administrator rule stands aside for it;
	 * what it writes out is narrowed instead, because {@see xmlClass::e107Export()} otherwise streams
	 * every column of the row, the password hashes and the session key included.
	 *
	 * @param array $selected
	 * @return void
	 */
	protected function handleListExportBatch($selected)
	{
		$this->getTreeModel()->setParam('export_exclude', array('user_password', 'user_sess', 'user_prefs' => array('email_password')));

		parent::handleListExportBatch($selected);
	}

	/**
	 * Remove admin status trigger
	 */
	public function ListUnadminTrigger($userid)
	{
		$user = e107::getUser();
		$sysuser = e107::getSystemUser($userid, false);
		$mes = e107::getMessage();
		$tp = e107::getParser();
		
		if(!$user->checkAdminPerms('3'))
		{
			$mes->addError(USRLAN_226, 'default', true);
			
			//$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');
			$vars = array(
				'u' => $sysuser->getId(),
				'v' => $sysuser->getName(),
				'w' => $sysuser->getValue('email'),
				'x' => $user->getId(),
				'y' => $user->getName(),
				'z' => $user->getValue('email')
			);
			
			e107::getLog()->add('USET_08', $tp->lanVars(USRLAN_244,$vars), E_LOG_INFORMATIVE);
			$this->redirect('list', 'main', true);
		}

		if ($sysuser->isMainAdmin())
		{
			$mes->addError(USRLAN_5);
		}
		else
		{
			if($sysuser->set('user_admin', '0')->set('user_perms', '')->save())
			{
				$vars = array('x'=>$sysuser->getId(), 'y'=>$sysuser->getName(), 'z'=>$sysuser->getValue('email'));

				e107::getLog()->add('USET_09',$tp->lanVars(USRLAN_165, $vars), E_LOG_INFORMATIVE);
				$mes->addSuccess(e107::getParser()->attributeValue($sysuser->getName())." (".e107::getParser()->attributeValue($sysuser->getValue('email')).") ".USRLAN_6);
				$this->getTreeModel()->loadBatch(true);
			}
			else
			{
				$mes->addError(USRLAN_227);
			}
		}
	}

	/**
	 * Admin manage observer
	 * @return void
	 */
	public function AdminObserver()
	{
		if($this->getPosted('go_back'))
		{
			$this->redirect('list', 'main', true);
		}
		
		$userid = $this->getId();
		$sql = e107::getDb();
		$user = e107::getUser();
		$sysuser = e107::getSystemUser($userid, false);
		$admin_log = e107::getLog();
		$mes = e107::getMessage();
		$tp = e107::getParser();
		
		if(!$user->checkAdminPerms('3'))
		{
			$mes->addError(USRLAN_226, 'default', true);
		//	$search = array('--UID--', '--NAME--', '--EMAIL--', '--ADMIN_UID--', '--ADMIN_NAME--', '--ADMIN_EMAIL--');

			$vars = array(
				'u' => $sysuser->getId(),
				'v' => $sysuser->getName(),
				'w' => $sysuser->getValue('email'),
				'x' => $user->getId(),
				'y' => $user->getName(),
				'z' => $user->getValue('email')
			);

		//	$replace = array($sysuser->getId(), $sysuser->getName(), $sysuser->getValue('email'), $user->getId(), $user->getName(), $user->getValue('email'));
			
			e107::getLog()->add('USET_08', $tp->lanVars( USRLAN_245,$vars), E_LOG_INFORMATIVE);
			
			$this->redirect('list', 'main', true);
		}
		
		if(!$sysuser->getId())
		{
			$mes->addError(USRLAN_223, 'default', true);
			$this->redirect('list', 'main', true);
		}
		
	
		if($this->getPosted('update_admin'))
		{
			 e107::getUserPerms()->updatePerms($userid, $_POST['perms']);
			 $this->redirect('list', 'main', true);
		}
		
		if(!$sysuser->isAdmin()) // Security Check Only. Admin status check is added during 'updatePerms'. 
		{
		//	$sysuser->set('user_admin', 1)->save(); //"user","user_admin='1' WHERE user_id={$userid}"
		//	$lan = str_replace(array('--UID--', '--NAME--', '--EMAIL--'), array($sysuser->getId(), $sysuser->getName(), $sysuser->getValue('email')), USRLAN_164);
		//	e107::getLog()->add('USET_08', $lan, E_LOG_INFORMATIVE);
		//	$mes->addSuccess($lan);
			$rplc_from = array('[x]', '[y]', '[z]');
			$rplc_to = array($sysuser->getId(), e107::getParser()->attributeValue($sysuser->getName()), e107::getParser()->attributeValue($sysuser->getValue('email')));
			$message = str_replace($rplc_from, $rplc_to, USRLAN_228);
			$message = e107::getParser()->toHTML($message,true);
			$mes->addWarning($message);
			$mes->addWarning(e107::getParser()->toHTML(USRLAN_229,true));
		}
		
	}
	
	/**
	 * Admin manage page
	 */
	public function AdminPage()
	{
		$request = $this->getRequest();
		$response = $this->getResponse();
		$sysuser = e107::getSystemUser($request->getId(), false);
		//$sysuser->load($request->getId(), true);
		$prm = e107::getUserPerms();
		$frm = e107::getForm();
		
		$response->appendBody($frm->open('adminperms'))
			->appendBody($prm->renderPermTable('grouped', $sysuser->getValue('perms')))
			->appendBody($prm->renderCheckAllButtons())
			->appendBody($prm->renderSubmitButtons())
			->appendBody($frm->close());
		
		$this->addTitle(str_replace(array('[x]', '[y]'), array(e107::getParser()->attributeValue($sysuser->getName()), e107::getParser()->attributeValue($sysuser->getValue('email'))), USRLAN_230));
	}
	
	protected function checkAllowed($class_id) // check userclass change is permitted.
	{
		$e_userclass = e107::getUserClass();
		if (!isset ($e_userclass->class_tree[$class_id]))
		{
			return false;
		}
		if (!getperms("0") && !check_class($e_userclass->class_tree[$class_id]['userclass_editclass']))
		{
			return false;
		}
		return true;
	}
	
	/**
	 * The classes a user holds once a {@see users_admin_ui::USERCLASS_TREE_OPTIONS} tree is posted: each class the tree does not offer stays as stored, and the ticked ones are added.
	 *
	 * @param string $stored user_class as stored.
	 * @param array|null $posted the class ids the tree posted; 0 is ignored.
	 * @return array
	 */
	private function classesAfterTree($stored, $posted)
	{
		$classes = array_diff_key($this->classIdsIn($stored), e107::getUserClass()->uc_required_class_list(self::USERCLASS_TREE_OPTIONS, true));

		foreach((array) $posted as $id)
		{
			if((int) $id !== 0)
			{
				$classes[] = (int) $id;
			}
		}

		return array_unique($classes);
	}

	/**
	 * user_hidden_fields once the edit form is posted: the form decides the flag of every extended field it shows, and the rest stay as stored.
	 *
	 * @param string $stored user_hidden_fields as stored, '^user_a^user_b^'.
	 * @param array $posted the form's hide boxes, keyed by field.
	 * @return string
	 */
	private function hiddenFieldsAfterForm($stored, array $posted)
	{
		$flags = array_diff(array_filter(explode('^', (string) $stored)), $this->extended);

		foreach($this->extended as $field)
		{
			if(!empty($posted[$field]))
			{
				$flags[] = $field;
			}
		}

		return empty($flags) ? '' : '^'.implode('^', $flags).'^';
	}

	/**
	 * @param string $label the label or name of an extended field or a category, as stored
	 * @return string HTML that is ready to print, with a language term as its text
	 */
	private function extendedLabel($label)
	{
		$tp = e107::getParser();

		return $tp->toHTML($tp->storedHtmlWithoutScript($label, false), false, 'defs');
	}

	/**
	 * @param array[] $categories struct rows of the extended field categories that hold a field, in order, keyed by id.
	 * @return array the edit form's tabs: Basic, one per category, then each declared tab a field still uses.
	 */
	private function extendedFieldTabs(array $categories)
	{
		$tabs = array(0 => $this->tabs[0]);

		foreach($categories as $id => $category)
		{
			$tabs['category'.$id] = $this->extendedLabel(vartrue($category['user_extended_struct_text'], $category['user_extended_struct_name']));
		}

		$used = array();

		foreach($this->fields as $field)
		{
			$used[varset($field['tab'], 0)] = true;
		}

		return $tabs + array_intersect_key($this->tabs, $used);
	}

	protected function manageUserclass($userid, $uclass, $mode = false)
	{
		$request = $this->getRequest();
		$response = $this->getResponse();
		$sysuser = e107::getSystemUser($userid, false);
		
		$admin_log = e107::getLog();
		$e_userclass = e107::getUserClass();
		$sql = e107::getDb();

		$remuser = true;
        $mes = e107::getMessage();
		
		if(!$sysuser->getId())
		{
			$mes->addError(USRLAN_223);
			return false;
		}

		$stored = $sysuser->getValue('class');

		if($mode === 'update')
		{
			$curClass = $this->classesAfterTree($stored, $uclass);
		}
		else
		{
			$curClass = $stored ? explode(',', $stored) : array();

			foreach ((array) $uclass as $a)
			{
				$a = intval($a);

				if($a != 0)
				{
					$curClass[] = $a;
				}
			}
		}

		if($mode == "remove") // remove selected classes
		{
			$curClass = array_diff($curClass, $uclass);
		}
		elseif($mode == "clear") // clear all classes
		{
			$curClass = array();
		}

        $curClass = array_unique($curClass);

		if($this->refusesClassChange($curClass, $stored))
		{
			$mes->addError(USRLAN_231);
			return false;
		}

        $svar = is_array($curClass) ? implode(",", $curClass) : "";
		$check = $sysuser->set('user_class', $svar)->save();
		
		if($check)
		{
			$message = UCSLAN_9;
			if ($this->getPosted('notifyuser'))
			{
				$options = array();
				$message .= "<br />".UCSLAN_1.":</b> ".$sysuser->getName()."<br />";

				$messaccess = '';
				foreach ($curClass as $a)
				{
					if (!isset ($e_userclass->fixed_classes[$a]))
					{
						$messaccess .= $e_userclass->getName($a)." - ".$e_userclass->getDescription($a)."\n";
					}
				}
				if ($messaccess == '') $messaccess = UCSLAN_12."\n";

				$message = USRLAN_256." ".e107::getParser()->attributeValue($sysuser->getName()).",\n\n".UCSLAN_4." ".SITENAME."\n( ".SITEURL." )\n\n".UCSLAN_5.": \n\n".$messaccess."\n".UCSLAN_10."\n".SITEADMIN;
				//    $admin_log->addEvent(4,__FILE__."|".__FUNCTION__."@".__LINE__,"DBG","User class change",str_replace("\n","<br />",$message),FALSE,LOG_TO_ROLLING);

				$options['mail_subject'] = UCSLAN_2;
				$options['mail_body'] = nl2br($message);

				$sysuser->email('email', $options);
				//sendemail($send_to,$subject,$message);
			}
			e107::getLog()->add('USET_14', str_replace(array('[x]','[y]'), array($userid, $svar), UCSLAN_11), E_LOG_INFORMATIVE);

            $mes->addSuccess(nl2br(e107::getParser()->attributeValue($message)));
		}
		else
		{
           	//	$mes->add("Update Failed", E_MESSAGE_ERROR);
        	if($check === false)
			{
				$sysuser->setMessages(); // move messages to the default stack
			}
			else
			{
				$mes->addInfo(LAN_NO_CHANGE);
			}
		}
	}

	/**
	 * Update user class trigger
	 */
	public function UserclassUpdateclassTrigger()
	{
		$this->manageUserclass($this->getId(), $this->getPosted('userclass'), 'update');
	}
	
	/**
	 * Back to user list trigger (userclass page)
	 */
	public function UserclassBackTrigger()
	{
		$this->redirect('list', 'main', true);
	}
	
	/**
	 * Manage userclasses page
	 */
	public function UserclassPage()
	{
		$request = $this->getRequest();
		$response = $this->getResponse();
		$sysuser = e107::getSystemUser($request->getId(), false);
		$e_userclass = e107::getUserClass();
		$userid = $this->getId();
		$frm = e107::getForm();
		
		$caption = UCSLAN_6." <b>".e107::getParser()->attributeValue($sysuser->getName()).' - '.e107::getParser()->attributeValue($sysuser->getValue('email'))."</b> (".$sysuser->getClassList(true).")";
		$this->addTitle($caption);
		
		$text = "	<div>
					<form method='post' action='".e_REQUEST_URI."'>
					<fieldset id='core-user-userclass'>
					
                    <table class='table adminform'>
					<colgroup>
						<col class='col-label' />
						<col class='col-control' />
					</colgroup>
					<tbody>
					<tr>
						<td>";
		$text .= $e_userclass->vetted_tree('userclass', array($e_userclass,'checkbox_desc'), $sysuser->getValue('class'), self::USERCLASS_TREE_OPTIONS);
		$text .= '
						</td>
					</tr>
					</tbody>
					</table>
		';

		$text .= "	<div class='buttons-bar center'>
	 					".$frm->hidden('userid', $userid)."
						".$frm->checkbox_label(USRLAN_255.'&nbsp;&nbsp;', 'notifyuser', 1)."
						".$frm->admin_button('etrigger_updateclass', LAN_NO_RECORDS_FOUND, 'update')."
						".$frm->admin_button('etrigger_back', LAN_BACK, 'cancel')."
					</div>
					</fieldset>
					</form>
					</div>";

		$response->appendBody($text);
	}
	
	/**
	 * Resend user activation email trigger 
	 */
	public function ListResendTrigger($userid)
	{
		if($this->refusesRowTrigger('resend', $userid))
		{
			return;
		}

		$this->resendActivation($userid);
	}
	
	/**
	 * Resend user activation email helper
	 * FIXME - better Subject/Content for the activation email when user is bounced/deactivated.
	 */
	protected function resendActivation($id, $lfile = '')
	{
		$id = intval($id);
		$sysuser = e107::getSystemUser($id, false);
		$key = $sysuser->getValue('sess');
		$mes = e107::getMessage();
		
		if(!$sysuser->getId())
		{
			$mes->addError(USRLAN_223);
			return false;
		}

		$pending = $this->awaitsActivation($sysuser);

		if(!$key || !$pending)
		{
			$mes->addError($pending ? USRLAN_232 : defset('USRLAN_RESEND_NOT_PENDING', "No activation email was sent, because this account is not awaiting activation."));
			$mes->addDebug((e107::getUser()->isMainAdmin() ? "key: ".$key." " : '')."ban: ".$sysuser->getValue('ban'));
			return false;
		}
		
		// Check for a Language field, and if present, send the email in the user's language.
		// FIXME - make all system emails to be created from HTML email templates, this should fix the multi-lingual issue when sending multiple emails
		if ($lfile == "")
		{
			$lan = $sysuser->getValue('language');
			if (!in_array($lan, e107::getLanguage()->installed(), true))
			{
				$lan = '';
			}
			if ($lan)
			{
				$lfile = e_LANGUAGEDIR.$lan.'/lan_signup.php';
			}
		}
		if ($lfile && is_readable($lfile))
		{
			e107::includeLan($lfile);
		}
		else
		{
			//@FIXME use email templates by Language
			e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/lan_signup.php");
		}
		if(!$lan) $lan = e_LANGUAGE;
		
		

		$userInfo = array(
			'user_id'       =>  $sysuser->getId(),
			'user_name'     => $sysuser->getName(),
			'user_email'    =>  $sysuser->getValue('email'),
			'user_sess'     =>  $key,
			'user_loginname' =>  $sysuser->getValue('loginname'),
			);


		$passwordInput = e107::getPref('signup_option_password', 2);

		if(empty($passwordInput)) // auto-generated password at signup.
		{
			$newPwd = e107::getUserSession()->resetPassword($userInfo['user_id']);
		}
		else
		{
			$newPwd = '**********';
		}

		$message = 'null';
		
		$check = $sysuser->email('signup', array(
			'mail_subject' => LAN_SIGNUP_98,
			'mail_body' => nl2br($message),
			'user_password' => $newPwd
		), $userInfo);
		
		if ($check === true)
		{
			$vars = array('x'=> $sysuser->getId(), 'y'=>$sysuser->getName(), 'z'=> $sysuser->getValue('email'));
			$message = e107::getParser()->lanVars(USRLAN_167,$vars);
			e107::getLog()->add('USET_11', $message, E_LOG_INFORMATIVE);
			$mes->addSuccess(USRLAN_140.": <a href='mailto:".e107::getParser()->attributeValue($sysuser->getValue('email'))."' title=\"".LAN_USER_60."\" >".e107::getParser()->attributeValue($sysuser->getName())." (".e107::getParser()->attributeValue($sysuser->getValue('email')).")</a> (".e107::getParser()->attributeValue($lan).") ");
		}
		else
		{
			$mes->addError(USRLAN_141.": ".e107::getParser()->attributeValue($sysuser->getName()).' ('.e107::getParser()->attributeValue($sysuser->getValue('email')).')');
		}
		return $check;
	}

	/**
	 * @param e_system_user $sysuser
	 * @return bool whether the account awaits activation, the one state an activation link can complete
	 */
	private function awaitsActivation($sysuser)
	{
		return (int) $sysuser->getValue('ban') === 2;
	}

	/**
	 * An action that acts on a GET must carry an e-token; whether the value is
	 * the right one is {@see e_core_session::check()}'s half.
	 *
	 * A POST is left to that check alone rather than guarded again here. The
	 * site's {@see e_session::tokenCheckMode()} decides what a tokenless POST
	 * costs, and in a mode that reads no token
	 * {@see e_token_injector::process()} publishes none either, so the request
	 * this refused would be the administrator's own submission. The same
	 * reasoning already governs {@see e_admin_ui::checkTriggerToken()}.
	 *
	 * @return bool true when the request brought no proof and must not act
	 */
	protected function refuseTokenlessGet()
	{
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST');

		if($isPost || !defined('e_TOKEN') || !empty($_GET['e-token']))
		{
			return false;
		}

		e107::getMessage()->addError(defset('USRLAN_REFUSED_TOKEN_MISSING', 'Invalid or missing security token.'));

		return true;
	}

	/**
	 * Test user email observer
	 */
	public function TestObserver()
	{
		if($this->refuseTokenlessGet())
		{
			$this->redirect('list', 'main', true);
		}

		$sysuser = e107::getSystemUser($this->getId(), false);
		$mes = e107::getMessage();
		$email = $sysuser->getValue('email');
		
		if(!$sysuser->getId())
		{
			$mes->addError(USRLAN_223, 'default', true);
			$this->redirect('list', 'main', true);
		}
		
		$result = $this->testEmail($email);
		if($result)
		{
			$this->setParam('testSucces', $result);
			$mes->addSuccess(e107::getParser()->attributeValue($email).' - '.USRLAN_233);
		}
		else
		{
			$mes->addError(e107::getParser()->attributeValue($email).' - '.USRLAN_234, 'default', true); // Invalid.
			$this->redirect('list', 'main', true);
		}

	}
	
	public function TestCancelTrigger()
	{
		$this->redirect('list', 'main', true);
	}
	
	/**
	 * Resend activation email page - only if tested email is valid
	 */
	public function TestPage()
	{
		$response = $this->getResponse();
		$sysuser = e107::getSystemUser($this->getId(), false);
		$userid = $this->getId();
		$email = $sysuser->getValue('email');
		$frm = e107::getForm();
		
		$caption = str_replace('[x]', e107::getParser()->attributeValue($email), USRLAN_119);
		$this->addTitle($caption);
		
		$text = "<a href='".e_REQUEST_HTTP."?mode=main&amp;action=list'>".LAN_BACK."</a>";
		$text .= '<pre>'.htmlspecialchars($this->getParam('testSucces')).'</pre>';
		if($this->awaitsActivation($sysuser))
		{
			$text .= "	<div>
					<form method='post' action='".e_REQUEST_HTTP."?mode=main&amp;action=list'>
					<fieldset id='core-user-testemail'>
						<div class='buttons-bar center'>
		 					".$frm->hidden('useraction', 'resend')."
							".$frm->hidden('userid', $userid)."
							".$frm->hidden('userip', $sysuser->getValue('ip'))."
							".$frm->admin_button('resend', USRLAN_112, 'update')."
						</div>
					</fieldset>
					</form>
					</div>";
		}

		$response->appendBody($text);
	}

	/**
	 * Test user email helper
	 */
	protected function testEmail($email)
	{
		list($adminuser,$adminhost) = explode('@',SITEADMINEMAIL, 2);
		
		$validator = new email_validation_class;
		$validator->localuser = $adminuser;
		$validator->localhost = $adminhost;
		$validator->timeout = 5;
		$validator->debug = 1;
		$validator->html_debug = 0;
		
		ob_start();
		$email_status = $validator->ValidateEmailBox($email);
		$text = ob_get_contents();
		ob_end_clean();
		
		if ($email_status == 1)
		{
			return $text;
		}
		
		return false;
	}
	
	/**
	 * Set user status to require verification - available for bounced users
	 */
	public function ListReqverifyTrigger($userid)
	{
		if($this->refusesRowTrigger('reqverify', $userid))
		{
			return;
		}

		$userid = intval($userid);
		$sysuser = e107::getSystemUser($userid, false);
		
		if(!$sysuser->getId())
		{
			e107::getMessage()->addError(USRLAN_223, 'default', true);
			return;
		}
		
		$sysuser->set('user_ban', 2)
			->set('user_sess', e_user_model::randomKey());
		
		if($sysuser->save())
		{
			e107::getMessage()->addSuccess(USRLAN_235);
			
			// TODO - auto-send email or not - discuss
			$this->resendActivation($userid);
			
			//FIXME admin log
			
			// Reload tree
			$this->getTreeModel()->loadBatch(true);
			return;
		}
		
		e107::getMessage()->addError(USRLAN_236);
	}

	/**
	 * Remove passkeys trigger: whoever may edit the account may remove its passkeys.
	 * @param int $userid
	 * @return void
	 */
	public function ListRemovepasskeysTrigger($userid)
	{
		if($this->refusesRowTrigger('removepasskeys', $userid))
		{
			return;
		}

		if(!$this->getDispatcher()->hasRouteAccess('main/edit'))
		{
			e107::getMessage()->addError(LAN_NO_PERMISSIONS);
			return;
		}

		$sysuser = e107::getSystemUser((int) $userid, false);

		if(!$sysuser->getId())
		{
			e107::getMessage()->addError(USRLAN_223);
			return;
		}

		$passkeys = e107::getPasskeys();
		$removed = $passkeys->removeAllByAdmin((int) $sysuser->getId());

		if(array() === $removed)
		{
			e107::getMessage()->addError(USRLAN_PASSKEYS_NOT_REMOVED);
		}
		else
		{
			$detail = 'ACCOUNT: '.$sysuser->getId();

			foreach($removed as $passkey)
			{
				$detail .= "\nPASSKEY: ".$passkey->getId();
			}

			e107::getLog()->add('LAN_AL_USET_PASSKEYS_REMOVED', $detail, E_LOG_INFORMATIVE, 'USET_16');
			e107::getMessage()->addSuccess(self::accountLabel($sysuser).' '.e107::getParser()->lanVars(USRLAN_PASSKEYS_REMOVED, count($removed)));

			if(array() !== $passkeys->getAccountsWithPasskeys(array((int) $sysuser->getId())))
			{
				e107::getMessage()->addWarning(e107::getParser()->lanVars(USRLAN_PASSKEYS_SOME_LEFT, USRLAN_REMOVE_PASSKEYS));
			}
		}

		$this->getTreeModel()->loadBatch(true);
	}

	/**
	 * @param e_system_user $sysuser
	 * @return string "(id.name - email)", the account as a row action's message names it
	 */
	private static function accountLabel($sysuser)
	{
		$tp = e107::getParser();

		return '('.$sysuser->getId().'.'.$tp->attributeValue($sysuser->getName()).' - '.$tp->attributeValue($sysuser->getValue('email')).')';
	}

	public function EditSubmitTrigger()
	{
		$this->_manageSubmit('beforeUpdate', 'afterUpdate', 'onUpdateError', 'edit', true); // force update.
	}



	/**
	 * Quick Add user submit trigger
	 */
	public function AddSubmitTrigger()
	{
		$e107cache 		= e107::getCache();
		$userMethods 	= e107::getUserSession();
		$mes 			= e107::getMessage();
		$sql 			= e107::getDb();
		$e_event 		= e107::getEvent();
		$admin_log		= e107::getLog();
		$pref = e107::getPref();
		
		if (!e107::getUser()->checkAdminPwchangeToken(varset($_POST['ac'])))
		{
			exit;
		}
		
		$e107cache->clear('online_menu_member_total');
		$e107cache->clear('online_menu_member_newest');
		$error = false;
		
		if (isset ($_POST['generateloginname']))
		{
			$_POST['loginname'] = $userMethods->generateUserLogin($pref['predefinedLoginName']);
		}
		
		$_POST['password2'] = $_POST['password1'] = $_POST['password'];

		$_POST['class'] = (array) varset($_POST['class'], array());

		if(!$this->checkAllowed(e_UC_MEMBER))
		{
			$_POST['class'][] = e_UC_MEMBER;
		}

		if($this->refusesClassChange($_POST['class'], e_UC_MEMBER))
		{
			$this->refuseAdminAction('Refused a user class grant on the quick-add route');
			$error = true;
		}

		// Now validate everything
		$allData = validatorClass::validateFields($_POST, $userMethods->userVettingInfo, true);

		// Fix Display and user name
		if (!check_class($pref['displayname_class'], $allData['data']['user_class']))
		{
			if ($allData['data']['user_name'] != $allData['data']['user_loginname'])
			{
				$allData['data']['user_name'] = $allData['data']['user_loginname'];
				$message = str_replace('[x]', $allData['data']['user_loginname'], USRLAN_237);
				$message = e107::getParser()->toHTML($message,true);
				$mes->addWarning($message);
				//$allData['errors']['user_name'] = ERR_FIELDS_DIFFERENT;
			}
		}
		
		// Do basic validation
		validatorClass::checkMandatory('user_name, user_loginname', $allData);
		
		// Check for missing fields (email done in userValidation() )
		validatorClass::dbValidateArray($allData, $userMethods->userVettingInfo, 'user', 0);
		
		// Do basic DB-related checks
		$userMethods->userValidation($allData);
		
		// Do user-specific DB checks
		if (!isset($allData['errors']['user_password']))
		{
			// No errors in password - keep it outside the main data array
			$savePassword = $allData['data']['user_password'];
			// Delete the password value in the output array
			unset ($allData['data']['user_password']);
		}

		// Restrict the scope of this
		unset($_POST['password2'], $_POST['password1']);
		
		if (count($allData['errors']))
		{
			$temp = validatorClass::makeErrorList($allData, 'USER_ERR_','%n - %x - %t: %v', '<br />', $userMethods->userVettingInfo);
			$mes->addError($temp);
			$error = true;
		}
		
		// Always save some of the entered data - then we can redisplay on error
		$user_data = & $allData['data'];
		
		if($error)
		{
			$this->setParam('user_data', $user_data);
			return;
		}
		
		if(varset($_POST['perms']))
		{
			if($this->canGrantAdmin())
			{
				$allData['data']['user_admin'] = 1;
				$allData['data']['user_perms'] = e107::getUserPerms()->serializeDefinedPerms((array) $_POST['perms'], e107::getUser()->isMainAdmin(), e107::getParser());
			}
			else
			{
				$this->refuseAdminAction('Refused an administrator grant on the quick-add route');
			}
		}



		$user_data['user_password'] = $userMethods->HashPassword($savePassword, $user_data['user_loginname']);
		$user_data['user_join'] = time();

		if(e107::getUser()->isMainAdmin())
		{
			e107::getMessage()->addDebug("Password Hash: ".$user_data['user_password']);
		}
		
		if ($userMethods->needEmailPassword())
		{
			// Save separate password encryption for use with email address
            $user_prefs = e107::getArrayStorage()->unserialize($user_data['user_prefs']);
            $user_prefs['email_password'] = $userMethods->HashPassword($savePassword, $user_data['user_email']);
			$user_data['user_prefs'] = e107::getArrayStorage()->serialize($user_prefs);
            unset($user_prefs);
		}
		
		$userMethods->userClassUpdate($allData['data'], 'userall');
		
		//FIXME - (SecretR) there is a better way to fix this (missing default value, sql error in strict mode - user_realm is to be deleted from DB later)
		$allData['data']['user_realm'] = '';
		
		// Set any initial classes
		$userMethods->addNonDefaulted($user_data);
		validatorClass::addFieldTypes($userMethods->userVettingInfo, $allData);
		
		$userid = self::builderInsertArrayForm($sql, 'user', $allData);
		if ($userid)
		{
			$this->saveExtended(array('submit_value'=>$userid));

			$sysuser = e107::getSystemUser(false, false);
			$sysuser->setData($allData['data']);
			$sysuser->setId($userid);
			$user_data['user_id'] = $userid;
			
			// Add to admin log
			e107::getLog()->add('USET_02',"UName: {$user_data['user_name']}; Email: {$user_data['user_email']}", E_LOG_INFORMATIVE);
			
			// Add to user audit trail
			e107::getLog()->user_audit(USER_AUDIT_ADD_ADMIN, $user_data, 0, $user_data['user_loginname']);
			e107::getEvent()->trigger('userfull', $user_data);
			e107::getEvent()->trigger('admin_user_created', $user_data); 
			
			// send everything available for user data - bit sparse compared with user-generated signup
			if(isset($_POST['sendconfemail']))
			{
				$check = false;
				
				// Send confirmation email to user
				switch ((int) $_POST['sendconfemail']) 
				{
					case 0:
						// activate, don't notify
						$check = -1;
					break;
					
					case 1:
						// activate and send password
						$check = $sysuser->email('quickadd', array(
							'user_password' => $savePassword, 
							'mail_subject' => USRLAN_187,
							'activation_url' => USRLAN_246,
						));
					break;
					
					case 2:
						// require activation and send password and activation link
						$sysuser->set('user_ban', 2)
							->set('user_sess', e_user_model::randomKey())
							->save();
							
						$check = $sysuser->email('quickadd', array(
							'user_password' => $savePassword, 
							'mail_subject' => USRLAN_187,
							'activation_url' => e_user_model::activationUrl(e107::primarySiteUrl(), $sysuser->getId(), $sysuser->getValue('sess')),
						));
					break;
				}

				if($check === true)
				{
					$mes->addSuccess(USRLAN_188);
				}
				elseif($check !== -1)
				{
					$mes->addError(USRLAN_189);
				}
			}
			
		//	$message = str_replace('--NAME--', htmlspecialchars($user_data['user_name'], ENT_QUOTES, CHARSET), USRLAN_174);
			$message = USRLAN_172; // "User account has been created with the following:" ie. keep it simple so it can easily be copied and pasted. 
			
			// Always show Login name and password
			//if (isset($_POST['generateloginname']))
			{
				$mes->addSuccess($message)
					->addSuccess(USRLAN_128.': <strong>'.htmlspecialchars($user_data['user_loginname'], ENT_QUOTES, CHARSET).'</strong>');	
			}
				
			//if (isset($_POST['generatepassword']))
			{
				$mes->addSuccess(LAN_PASSWORD.': <strong>'.htmlspecialchars($savePassword, ENT_QUOTES, CHARSET).'</strong>');	
			}
			return;
		}
		else
		{
			$mes->addError(LAN_CREATED_FAILED);
			$mes->addError($sql->getLastErrorText());
		}
	}
	
	/**
	 * Quick add user page
	 */
	function AddPage()
	{
		$prm = e107::getUserPerms();
		//$list = $prm->getPermList();
		$frm = e107::getForm();
		$e_userclass = e107::getUserClass();
		$pref = e107::getPref();
		$user_data = $this->getParam('user_data');

	// 	$this->addTitle(LAN_USER_QUICKADD);

		$text = "<div>".$frm->open("core-user-adduser-form",null,null,'autocomplete=0')."
		<div style='display:none'><input type='password' id='_no_autocomplete_' /></div>
		<fieldset id='core-user-adduser'>
        <table class='table adminform'>
		<colgroup>
		<col class='col-label' />
		<col class='col-control' />
		</colgroup>
		<tr>
			<td>".USRLAN_61."</td>
			<td>
			".$frm->text('username', varset($user_data['user_name']), varset($pref['displayname_maxlength'], 15), array('size'=>'xlarge'))."
			</td>
		</tr>

		<tr>
			<td>".USRLAN_128."</td>
			<td ><div class='form-inline'>
			".$frm->text('loginname', varset($user_data['user_loginname']), varset($pref['loginname_maxlength'], 30), array('size'=>'xlarge', 'required'=>1))."&nbsp;&nbsp;
			".$frm->checkbox_label(USRLAN_170, 'generateloginname', 1, varset($pref['predefinedLoginName'], false))."
			</div></td>
		</tr>

		<tr>
			<td>".USRLAN_129."</td>
			<td>
			".$frm->text('realname', varset($user_data['user_login']), 30, array('size'=>'xlarge'))."
			</td>
		</tr>

		<tr>
			<td>".LAN_PASSWORD."</td>
			<td>".$frm->password('password', '', 128, array('size' => 'xlarge', 'class' => 'tbox e-password', 'generate' => 1, 'strength' => 1, 'autocomplete' => 'new-password'))."
 			</td>
		</tr>";



		$text .= "
			<tr>
				<td>".USRLAN_64."</td>
				<td>
				".$frm->text('email', varset($user_data['user_email']), 100, array('size'=>'xlarge'))."
				</td>
			</tr>

			<tr>
				<td>".USRLAN_239."</td>
				<td>
					".$frm->select('sendconfemail', array('0' => USRLAN_240, '1' => USRLAN_241, '2' => USRLAN_242), (int) varset($_POST['sendconfemail'], 0), array('size'=>'xlarge'))."
				</td>
			</tr>";

		if (!isset ($user_data['user_class']))
		{
			$initial = $this->classIdsIn(e107::getUserClass()->classesTakingMembers(varset($pref['initial_user_classes']))) + array(e_UC_MEMBER => e_UC_MEMBER);
			$user_data['user_class'] = implode(',', $initial);
		}

		$temp = $e_userclass->vetted_tree('class', array($e_userclass, 'checkbox_desc'), $user_data['user_class'], self::USERCLASS_TREE_OPTIONS);

		if ($temp)
		{
			$text .= "<tr style='vertical-align:top'>
			<td>
				".USRLAN_120."
			</td>
			<td>
				<a href='#set_class' class='btn btn-default btn-secondary e-expandit'>".USRLAN_120."</a>
				<div class='e-hideme' id='set_class'>
				{$temp}
				</div>
			</td>
			</tr>\n";
		}

		// Make Admin. '3' is "Modify Admin perms", which is what AddSubmitTrigger() honours.
		if($this->canGrantAdmin())
		{
			$text .= "
			<tr>
				<td>".USRLAN_35."</td>
				<td>
					<a href='#set_perms' class='btn btn-default btn-secondary e-expandit'>".USRLAN_243."</a>
					<div class='e-hideme' id='set_perms'>
			";

			$text .= $prm->renderPermTable('grouped');

			$text .= "
					</div>
				</td>
			</tr>
			";
		}

		$text .= "

		</table>
		<div class='buttons-bar center'>
			".$frm->admin_trigger('submit', USRLAN_60, 'create')."
			<input type='hidden' name='ac' value='".md5(ADMINPWCHANGE)."' />
		</div>
		</fieldset>
		</form>
		</div>
		";


		return $text;
		//$ns->tablerender(USRLAN_59,$mes->render().$text);
	}	

	public function RanksUpdateTrigger()
	{
		$fg = array();
		$ranks_calc = '';
		$ranks_flist = '';
		$config = e107::getConfig();
		foreach ($_POST['op'] as $f => $o)
		{
			$cfg[$f]['op'] = $o;
			$cfg[$f]['val'] = varset($_POST['val'][$f],'');
			if ($_POST['val'][$f])
			{
				$ranks_calc .= ($ranks_calc ? ' + ' : '').'({'.$f.'} '." $o {$_POST['val'][$f]}".' )';
				$ranks_flist .= ($ranks_flist ? ',' : '').$f;
			}
		}

		//Delete existing rank config
		e107::getDb()->createQueryBuilder()->delete('generic')
			->where('gen_type', 'user_rank_config')
			->execute();

		$tmp = array();
		$tmp['data']['gen_type'] = 'user_rank_config';
		$tmp['data']['gen_chardata'] = serialize($cfg);
		$tmp['_FIELD_TYPES']['gen_type'] = 'string';
		$tmp['_FIELD_TYPES']['gen_chardata'] = 'escape';

		//Add the new rank config
		self::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);
		
		// save prefs
		$config->set('ranks_calc', $ranks_calc);
		$config->set('ranks_flist', $ranks_flist);
		$config->save();
		$config->resetMessages();

		//Delete existing rank data
		e107::getDb()->createQueryBuilder()->delete('generic')
			->where('gen_type', 'user_rank_data')
			->execute();

		//Add main site admin info
		$tmp = array();
		$tmp['_FIELD_TYPES']['gen_datestamp'] = 'int';
		$tmp['_FIELD_TYPES']['gen_ip'] = 'todb';
		$tmp['_FIELD_TYPES']['gen_user_id'] = 'int';
		$tmp['_FIELD_TYPES']['gen_chardata'] = 'todb';
		$tmp['_FIELD_TYPES']['gen_intdata'] = 'int';
		$tmp['data']['gen_datestamp'] = 1;
		$tmp['data']['gen_type'] = 'user_rank_data';
		$tmp['data']['gen_ip'] = $_POST['calc_name']['main_admin'];
		$tmp['data']['gen_user_id'] = varset($_POST['calc_pfx']['main_admin'],0);
		$tmp['data']['gen_chardata'] = $_POST['calc_img']['main_admin'];
		self::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);

		//Add site admin info
		unset ($tmp['data']);
		$tmp['data']['gen_type'] = 'user_rank_data';
		$tmp['data']['gen_datestamp'] = 2;
		$tmp['data']['gen_ip'] = $_POST['calc_name']['admin'];
		$tmp['data']['gen_user_id'] = varset($_POST['calc_pfx']['admin'],0);
		$tmp['data']['gen_chardata'] = $_POST['calc_img']['admin'];
		self::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);

		//Add all current site defined ranks
		if (isset ($_POST['field_id']))
		{
			foreach ($_POST['field_id'] as $fid => $x)
			{
				unset ($tmp['data']);
				$tmp['data']['gen_type'] = 'user_rank_data';
				$tmp['data']['gen_ip'] = varset($_POST['calc_name'][$fid],'');
				$tmp['data']['gen_user_id'] = varset($_POST['calc_pfx'][$fid],0);
				$tmp['data']['gen_chardata'] = varset($_POST['calc_img'][$fid],'');
				$tmp['data']['gen_intdata'] = varset($_POST['calc_lower'][$fid],'_NULL_');
				self::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);
			}
		}
		
		//Add new rank, if posted
		if (varset($_POST['new_calc_lower']))
		{
			unset ($tmp['data']);
			$tmp['data']['gen_type'] = 'user_rank_data';
			$tmp['data']['gen_datestamp'] = 0;
			$tmp['data']['gen_ip'] = varset($_POST['new_calc_name']);
			$tmp['data']['gen_user_id'] = varset($_POST['new_calc_pfx'],0);
			$tmp['data']['gen_chardata'] = varset($_POST['new_calc_img']);
			$tmp['data']['gen_intdata'] = varset($_POST['new_calc_lower']);
			self::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);
		}

		e107::getMessage()->addSuccess(LAN_UPDATED); //XXX maybe not needed see pull/1816
		e107::getCache()->clear_sys('nomd5_user_ranks');
	}

	function RanksDeleteTrigger($posted)
	{
		$rankId = (int) key($posted);
		
		e107::getCache()->clear_sys('nomd5_user_ranks');
		if (e107::getDb()->createQueryBuilder()->delete('generic')
			->where('gen_id', (int) $rankId)
			->where('gen_type', 'user_rank_data')
			->execute())
		{
			e107::getMessage()->addSuccess(LAN_DELETED);
		}
		else
		{
			e107::getMessage()->addError(LAN_DELETED_FAILED);
		}
	}

	function RanksPage()
	{
		$frm = e107::getForm();
		$e107 = e107::getInstance();
		$pref = e107::getPref();
		$mes = e107::getMessage();
		/** @var users_admin_form_ui $ui */
		$ui = $this->getUI();
		$tp = e107::getParser();

		$ranks = e107::getRank()->getRankData();
		$tmp = e107::getFile()->get_files(e_IMAGE.'ranks', '.*?\.(png|gif|jpg)');
		
	//	$this->addTitle(LAN_USER_RANKS);
		
		foreach($tmp as $k => $v)
		{
			$imageList[] = $v['fname'];
		}
		unset($tmp);
		natsort($imageList);
	
		$text = $frm->open('core-user-ranks-form');

		
		$fields = array(
			'type' => array('title' => USRLAN_207, 'type' => 'text', 'width' => 'auto', 'thclass' => 'left', 'class' => 'left'),
			'rankName' => array('title' => USRLAN_208, 'type' => 'text', 'width' => 'auto', 'thclass' => 'left', 'class' => 'left'),
			'lowThresh' => array('title' => USRLAN_209, 'type' => 'text', 'width' => 'auto', 'thclass' => 'left', 'class' => 'left'),
			'langPrefix' => array('title' => USRLAN_210, 'type' => 'text', 'width' => 'auto', 'thclass' => 'left', 'class' => 'left'),
			'rankImage' => array('title' => USRLAN_211, 'type' => 'text', 'width' => 'auto', 'thclass' => 'left', 'class' => 'left'),
		);
	
	
		$text .= "
		<table class='table adminlist'>".
		$frm->colGroup($fields, array_keys($fields)).
		$frm->thead($fields, array_keys($fields));
	
		$info = $ranks['special'][1];
		$val = $tp->toForm($info['name']);
		$text .= "
		<tr>
			<td>".LAN_MAINADMIN."</td>
			<td>
				".$frm->text('calc_name[main_admin]', $val)."
			</td>
			<td>N/A</td>
			<td>".$frm->checkbox('calc_pfx[main_admin]', 1, $info['lan_pfx'] ? true : false)."</td>
			<td>".$ui->RankImageDropdown($imageList,'calc_img[main_admin]',$info['image'])."</td>
		</tr>
		";
		$info = $ranks['special'][2];
		$val = $tp->toForm($info['name']);
		$text .= "
		<tr>
			<td>".LAN_ADMIN."</td>
			<td>
				".$frm->text('calc_name[admin]', $val)."
			</td>
			<td>N/A</td>
			<td>".$frm->checkbox('calc_pfx[admin]', 1, $info['lan_pfx'] ? true : false)."</td>
			<td>".$ui->RankImageDropdown($imageList, 'calc_img[admin]', $info['image'])."</td>
		</tr>
		<tr>
			<td colspan='5'>&nbsp;</td>
		</tr>
		";
		
		foreach ($ranks['data'] as $k => $r)
		{
			$pfx_checked = ($r['lan_pfx'] ? "checked='checked'" : '');
			$text .= "
			<tr>
				<td>".USRLAN_212."</td>
				<td>
					<input type='hidden' name='field_id[{$k}]' value='1' />
					<input class='tbox' type='text' name='calc_name[$k]' value='".$tp->attributeValue($frm->plainTextValue($r['name']))."' />
				</td>
				<td>".$frm->number("calc_lower[{$k}]", $r['thresh'])."</td>
				<td>".$frm->checkbox("calc_pfx[{$k}]", 1, $r['lan_pfx'] ? true : false)."</td>
				<td>".$ui->RankImageDropdown($imageList, "calc_img[$k]", $r['image'])."&nbsp;".
				$frm->submit_image("etrigger_delete[{$r['id']}]", LAN_DELETE, 'delete', LAN_CONFIRMDEL.": [{$r['name']}]?")."
				</td>
			</tr>
			";
		}
		
		$text .= "
	
		<tr>
			<td colspan='5'>&nbsp;</td>
		</tr>
		<tr>
			<td>".USRLAN_214."</td>
			<td>".$frm->text('new_calc_name', '')."</td>
			<td>".$frm->number('new_calc_lower', '')."</td>
			<td>".$frm->checkbox('new_calc_pfx', 1, false)."</td>
			<td>".$ui->RankImageDropdown($imageList, 'new_calc_img')."</td>
		</tr>";
		
		$text .= '</table>
		<div class="buttons-bar center">
		'.$frm->admin_trigger('update', 'no-value', 'update', LAN_UPDATE).'
		</div>
		</form>';
		
		return $text;		
	}
	
	// ================== OLD CODE backup =============>
	
	// It might be rewritten with user info option (ui trigger)
	// Old trigger code
	// if ((isset ($_POST['useraction']) && $_POST['useraction'] == "userinfo") || $_GET['userinfo'])
	// {
		// $ip = ($_POST['userip']) ? $_POST['userip'] : $_GET['userinfo'];
		// $user->user_info($ip);
	// }
	function user_info($ipd)
	{
		global $ns, $sql, $e107;

		if (isset($ipd))
		{
			$bullet = '';
			if(defined('BULLET'))
			{
				$bullet = '<img src="'.THEME.'images/'.BULLET.'" alt="" class="icon" />';
			}
			elseif(file_exists(THEME.'images/bullet2.gif'))
			{
				$bullet = '<img src="'.THEME.'images/bullet2.gif" alt="" class="icon" />';
			}
            // TODO - move to e_userinfo.php
			$obj = new convert;
			$chatRows = $sql->createQueryBuilder()->select('*')->from('chatbox')
				->where('cb_ip', $ipd)
				->setFirstResult(0)->setMaxResults(20)
				->fetchAll();
			$host = $e107->get_host_name($ipd);
			$text = USFLAN_3." <b>".$ipd."</b> [ ".USFLAN_4.": $host ]<br />
				<i><a href=\"banlist.php?".$ipd."\">".USFLAN_5."</a></i>

				<br /><br />";
			foreach ($chatRows as $cbRow)
			{
				list($cb_id, $cb_nick, $cb_message, $cb_datestamp, $cb_blocked, $cb_ip ) = $cbRow;
				$datestamp = $obj->convert_date($cb_datestamp, "short");
				$post_author_id = (string) substr($cb_nick, 0, strpos($cb_nick, "."));
				$post_author_name = (string) substr($cb_nick, (strpos($cb_nick, ".")+1));
				$text .= $bullet."
					<span class=\"defaulttext\"><i>".$post_author_name." (".USFLAN_6.": ".$post_author_id.")</i></span>
					<div class=\"mediumtext\">
					".$datestamp."
					<br />
					". $cb_message."
					</div>
					<br />";
			}

			$text .= "<hr />";

			$commentRows = $sql->createQueryBuilder()->select('*')->from('comments')
				->where('comment_ip', $ipd)
				->setFirstResult(0)->setMaxResults(20)
				->fetchAll();
			foreach ($commentRows as $commentRow)
			{
				list($comment_id, $comment_item_id, $comment_author, $comment_author_email, $comment_datestamp, $comment_comment, $comment_blocked, $comment_ip) = $commentRow;
				$datestamp = $obj->convert_date($comment_datestamp, "short");
				$post_author_id = (string) substr($comment_author, 0, strpos($comment_author, "."));
				$post_author_name = (string) substr($comment_author, (strpos($comment_author, ".")+1));
				$text .= $bullet."
					<span class=\"defaulttext\"><i>".$post_author_name." (".USFLAN_6.": ".$post_author_id.")</i></span>
					<div class=\"mediumtext\">
					".$datestamp."
					<br />". $comment_comment."
					</div>
					<br />";
			}

		}

		$ns->tablerender(USFLAN_7, $text);
	}




	function maintenancePage()
	{
		$frm = e107::getForm();
		$ns = e107::getRender();
		$sql = e107::getDb();
		$tp = e107::getParser();

		$age = array(
			1=> LAN_UI_1_HOUR, 3=> LAN_UI_3_HOURS, 6=> LAN_UI_6_HOURS, 12=> LAN_UI_12_HOURS, 24 => LAN_UI_24_HOURS, 48 => LAN_UI_48_HOURS, 72 => LAN_UI_3_DAYS);

		$count = $sql->createQueryBuilder()->from('user')
			->where('user_ban', 2)
			->count();
		$caption = $tp->lanVars(USRLAN_252,$count);

		$text = $frm->open('userMaintenance','post');

		$text .= "
        <table class='table adminform'>
		<colgroup>
		<col class='col-label' />
		<col class='col-control' />
		</colgroup>
		<tr><td>".$caption."<td>
		<td>
		<div class='form-inline'>".USRLAN_253." ".$frm->select('resendAge', $age, 24).$frm->checkbox('resetPasswords',1,false,USRLAN_254).
		" <div class='input-group'>".$frm->userclass('resendClass',false, null )."<span class='input-group-btn'>".
		$frm->button('resendToAll', 1, 'warning', LAN_GO)."


		</span></div></div></td></tr>
		</table>";

		$text .= $frm->close();

		return $text;




	}


	/**
	 * Send an activation email to all unactivated users older than so many hours.
	 * @param bool $resetPasswords
	 * @param int $age in hours. ie. older than 24 hours will be sent an email.
	 */
	function resend_to_all($resetPasswords=false, $age=24, $class='')
	{
		global $sql,$pref;
		$tp = e107::getParser();
		$sql = e107::getDb();
		$sql2 = e107::getDb('toall');

		$emailLogin = e107::getPref('allowEmailLogin');

		e107::lan('core','signup');

		$ageOpt = intval($age)." hours ago";
		$age = strtotime($ageOpt);

	//	$query = "SELECT u.*, ue.* FROM `#user` AS u LEFT JOIN `#user_extended` AS ue ON ue.user_extended_id = u.user_id WHERE u.user_ban = 2 AND u.user_email != '' AND u.user_join < ".$age." ORDER BY u.user_id DESC";


		$qb = $sql->createQueryBuilder();
		$qb->select('u.*')->from('user', 'u')
			->where('u.user_ban', 2)
			->where('u.user_email', '!=', '')
			->where('u.user_join', '<', (int) $age);

		if(!empty($class))
		{
			$qb->where($qb->expr()->findInSet('u.user_class', (int) $class));
		}

		$rows = $qb->orderBy('u.user_id', 'DESC')->fetchAll();

		$recipients = array();

		$usr = e107::getUserSession();

		foreach ($rows as $row)
		{

			if($resetPasswords === true)
			{
				$rawPassword    = $usr->generateRandomString('********');
				$sessKey        = e_user_model::randomKey();

				$updateQry = array(
					'data' => array(
						'user_sess'     => $sessKey,
						'user_password' => $usr->HashPassword($rawPassword, $row['user_loginname']),
					),
				);

				if(!self::builderUpdateArrayForm($sql2, 'user', $updateQry, 'user_id', (int) $row['user_id'], 1))
				{

					e107::getMessage()->addError("Error updating user's password. #".$row['user_id']." : ".e107::getParser()->attributeValue($row['user_email']));
					e107::getMessage()->addDebug(print_a($updateQry,true));

				//	break;
				}
				else
				{
					e107::getMessage()->addInfo("Updated ".$row['user_id']." : ".e107::getParser()->attributeValue($row['user_email']));
				}


				$row['user_sess'] = $sessKey;

			}
			else
			{
				$rawPassword = '(*** hidden ***)';
			}

			$activationUrl = e_user_model::activationUrl(e107::primarySiteUrl(), $row['user_id'], $row['user_sess']);



			$recipients[] = array(
				'mail_recipient_id'     => $row['user_id'],
				'mail_recipient_name'   => $row['user_name'],		// Should this use realname?
				'mail_recipient_email'  => $row['user_email'],
				'mail_target_info'		=> array(
					'USERID'		        => $row['user_id'],
					'LOGINNAME'             => (intval($emailLogin) === 1) ? $row['user_email'] : $row['user_loginname'],
					'PASSWORD'              => $rawPassword,
					'DISPLAYNAME' 	        => $tp->toDB($row['user_name']),
					'SUBJECT'               => LAN_SIGNUP_98,
					'USERNAME' 		        => $row['user_name'],
					'USERLASTVISIT'         => $row['user_lastvisit'],
					'ACTIVATION_LINK'       => '<a href="'.$activationUrl.'">'.$activationUrl.'</a>', // Warning: switching the quotes on this will break the template.
					'ACTIVATION_URL'        => $activationUrl,
					'DATE_SHORT'            => $tp->toDate(time(),'short'),
					'DATE_LONG'             => $tp->toDate(time(),'long'),
					'SITEURL'               => SITEURL
				)
			);

		//	echo $row['user_id']." ".$row['user_sess']." ".$row['user_name']." ".$row['user_email']."<br />";

		}

		$siteadminemail = e107::getPref('siteadminemail');
		$siteadmin = e107::getPref('siteadmin');

		$mailer = e107::getBulkEmail();

		// Create the mail body
		$mailData = array(
			'mail_total_count'      => count($recipients),
			'mail_content_status' 	=> MAIL_STATUS_TEMP,
			'mail_create_app' 		=> 'core',
			'mail_title' 			=> 'RESEND ACTIVATION',
			'mail_subject' 			=> LAN_SIGNUP_98,
			'mail_sender_email' 	=> e107::getPref('replyto_email',$siteadminemail),
			'mail_sender_name'		=> e107::getPref('replyto_name',$siteadmin),
			'mail_notify_complete' 	=> 0,			// NEVER notify when this email sent!!!!!
			'mail_body' 			=> 'null',
			'template'				=> 'signup',
			'mail_send_style'       => 'signup'
		);


		$mailer->sendEmails('signup', $mailData, $recipients, array('mail_force_queue'=>1));
		$totalMails = count($recipients);

		$url = e_ADMIN."mailout.php?mode=pending&action=list";

		e107::getMessage()->addSuccess("Total emails added to <a href='".$url."'>mail queue</a>: ".$totalMails);

	}

}


class users_admin_form_ui extends e_admin_form_ui
{
	/** @var int[]|null */
	private $passkeyHolders;

	/**
	 * {@inheritdoc}
	 *
	 * Tags in it stay text here: members, and the services they sign in with, wrote what this list shows.
	 */
	protected function storedTextAsHtml($value)
	{
		return is_string($value) ? e107::getParser()->attributeValue($value) : parent::storedTextAsHtml($value);
	}

	function user_image($curval,$mode, $att)
	{
		if($mode === 'read')
		{
			return empty($curval) ? '' : e107::getParser()->toAvatar(['user_image'=>$curval],['w'=>40, 'h'=>40,'crop'=>1, 'shape'=>'circle']);

		}
		elseif($mode === 'write')
		{
			$list = $this->getController()->getAvatarList();

			return $this->select('user_image', $list, $curval);

		}


	}

	/**
	 * The edit form's user class tree, the one Set user class renders; 0 posts the tree when nothing is ticked.
	 *
	 * @param string|array $curval user_class as stored, or the ids the tree posted when a save was refused.
	 * @param string $mode
	 * @return string|null
	 */
	function user_class($curval, $mode)
	{
		if($mode !== 'write')
		{
			return null;
		}

		$userclass = e107::getUserClass();
		$current = is_array($curval) ? implode(',', array_filter(array_map('intval', $curval))) : $curval;

		return $this->hidden('user_class[]', 0).$userclass->vetted_tree('user_class', array($userclass, 'checkbox_desc'), $current, users_admin_ui::USERCLASS_TREE_OPTIONS);
	}

	/**
	 * The member's photo on the edit form, with the box that removes it; a user_sess with no file extension is an activation key or deletion hash, not a photo.
	 *
	 * @param string $curval user_sess as stored.
	 * @param string $mode
	 * @return string|null
	 */
	function user_sess($curval, $mode)
	{
		if($mode !== 'write')
		{
			return null;
		}

		if(pathinfo((string) $curval, PATHINFO_EXTENSION) === '')
		{
			return LAN_USER_42;
		}

		return e107::getParser()->toAvatar(array('user_image' => $curval), array('w' => 100, 'h' => 100, 'crop' => 1))
			.$this->checkbox('user_delete_photo', 1, false, LAN_USER_43);
	}

	function user_admin($curval,$mode, $att)
	{
		$att['type'] = 'boolean';

//		$uid = $this->getController()->getModel()->get('user_id');
		$perms = (string) $this->getController()->getModel()->get('user_perms');

		if($mode == 'filter' && getperms('3'))
		{
			return array(0=>LAN_NO, '1'=>LAN_YES);
		}

		if($mode == 'read'  || (str_replace(".","",$perms) == '0') || !getperms('3'))
		{
			return $this->renderValue('user_admin',$curval,$att);
		}

		if($mode == 'write')
		{
			return $this->renderElement('user_admin',$curval,$att);
		}



	}


	function user_extended($curval,$mode, $att)
	{
		if($mode == 'read')
		{
			$field = $att['field'];

			if($this->getController()->getAction() == 'list')
			{
				$data =  $this->getController()->getListModel()->get($field); // ($att['field']);
			}
			else
			{
				$data =  $this->getController()->getModel()->get($field); // ($att['field']);
			}



			$extended = e107::getUserExt();
			$formattedTypes = array(EUF_RADIO, EUF_DB_FIELD, EUF_DATE, EUF_PREDEFINED, EUF_CHECKBOX, EUF_COUNTRY, EUF_RICHTEXTAREA);

			$isPlainInList = $this->getController()->getAction() == 'list' && !in_array((int) $att['ueType'], $formattedTypes, true);

			return $isPlainInList ? $this->storedTextAsHtml($data) : $extended->renderValue($data, $att['ueType']);


		}
		if($mode == 'write')
		{
			// e107::getUserExt()->user_extended_edit
		//	return 'hello';
			$field = $att['field'];
			/** @var users_admin_ui $controller */
			$controller = $this->getController();
			$extData = $controller->getExtended();
			$extData[$field]['user_extended_struct_required'] = 0;
			$parms = explode('^,^', $extData[$field]['user_extended_struct_parms']);
			$hide = '';

			if(!empty($parms[3]))
			{
				$posted = $controller->getPosted();
				$hidden = (string) $controller->getModel()->get('user_hidden_fields');
				$ticked = empty($posted) ? strpos($hidden, '^'.$field.'^') !== false : !empty($posted['hide'][$field]);
				$hide = $this->checkbox('hide['.$field.']', 1, $ticked, UE_LAN_HIDE);
			}

			$userExt = e107::getUserExt();
			$model = $controller->getModel();
			$type = (int) $extData[$field]['user_extended_struct_type'];
			$value = $curval;
			$opts = array();

			if(in_array($type, array(EUF_TEXT, EUF_TEXTAREA, EUF_RICHTEXTAREA), true))
			{
				$value = $model->get($field, '');

				if($type !== EUF_RICHTEXTAREA || $this->richTextValue($value) === null)
				{
					$value = $this->plainTextValue($value);
				}
			}
			elseif($type === EUF_ADDON)
			{
				$attributes = (array) e107::unserialize($extData[$field]['user_extended_struct_values']);
				$value = $this->createFieldValue($model, $field, array('savedAsPosted' => true) + $attributes);
				$opts = array_intersect_key($this->withShownValue($model, $field, $attributes), array('shown' => true));
			}

			return $userExt->renderElement($extData[$field], $value, $opts).$hide;

		//	return print_a($att,true);
		}


	}





	function user_perms($curval,$mode)
	{
		$perms = $this->getController()->getModel()->get('user_perms');
		$uid = $this->getController()->getModel()->get('user_id');

		if($mode == 'read' || (str_replace(".","",$perms) == '0' && $uid == USERID) || !getperms('3'))
		{
			return e107::getUserPerms()->renderPerms($curval,$uid);
		}
		if($mode == 'write')
		{
			$prm = e107::getUserPerms();
			$text = "<a class='e-expandit' href='#perms'>".USRLAN_221."</a>";
			$text .= "<div id='perms' style='display:none'>". $prm->renderPermTable('grouped',$curval).'</div>';				
			return $text;
		}
			
		
	}
	
	function user_password($curval,$mode)
	{
		if($mode == 'read')
		{
			if(empty($curval))
			{
				return "No password!";	
			}

			// if(getperms('0'))
			{

				$type = e107::getUserSession()->getHashType($curval, 'array');
				$num = $type[0];

				$styles= array(0=>'label-danger',1=>'label-warning', 3=>'label-success');

				return "<span class='label label-password ".$styles[$num]."'>".$type[1]."</span>";
			}
		}
		if($mode == 'write')
		{
			$fieldName = 'user_password_'. $this->getController()->getId();

			return $this->password($fieldName, '', 128, array('size' => 50, 'class' => 'tbox e-password', 'placeholder' => USRLAN_251, 'generate' => 1, 'strength' => 1, 'required'=>0, 'autocomplete'=>'new-password'));
		}
			
		
	}
	
	
	
	
	
	
	function user_ban($curval,$mode)
	{
		$bo = array(
			'<span class="label label-success label-status">'.LAN_ACTIVE.'</span>',
			"<span class='label label-important label-danger label-status'>".LAN_BANNED."</span>",
			"<span class='label label-default label-status'>".LAN_NOTVERIFIED."</span>",
			"<span class='label label-info label-status'>".LAN_BOUNCED."</span>",
			"<span class='label label-important label-danger label-status'>".USRLAN_56."</span>", // Deleted
		);
		$choices = array_map('strip_tags', $bo);

		if($mode == 'filter' || $mode == 'batch')
		{
			return $choices;
		}

		$perms = $this->getController()->getModel()->get('user_perms');

		if($mode == 'write')
		{

			if(str_replace(".","",$perms) == '0')
			{
				return "<div style='width:120px'>".vartrue($bo[$curval],' ')."</div>";
			}

			return $this->select('user_ban', $choices, $curval);
		}	

		return vartrue($bo[$curval],' '); // ($curval == 1) ? ADMIN_TRUE_ICON : '';	
	}	
	
	
	function options($val, $mode) // old drop-down options. 
	{
		$controller = $this->getController();

		if($controller->getMode() != 'main' || $controller->getAction() != 'list') return;
		$row = $controller->getListModel()->getData();




	//	extract($row);

		$user_id = intval($row['user_id']);
		$user_ip = $row['user_ip'];
		$user_admin = $row['user_admin'];

		$head = "<div>

				<input type='hidden' name='userid[{$user_id}]' value='{$user_id}' />
				<input type='hidden' name='userip[{$user_id}]' value='{$user_ip}' />
				<input type='hidden'  class='user-action-hidden' id='user-action-".$user_id."' name='useraction[{$user_id}]' value='' />
				";

		//		<select name='useraction[{$user_id}]' onchange='this.form.submit()' class='e-select tbox' data-placement='left' title='Modify' style='text-align:left;width:75%'>
		//		<option selected='selected' value=''>&nbsp;</option>";


		$opts = array();
		$mayEdit = $this->getController()->getDispatcher()->hasRouteAccess('main/edit');



		if ($row['user_perms'] != "0")
		{
			// disabled user info <option value='userinfo'>".USRLAN_80."</option>
		//	$text .= "<option value='usersettings'>".LAN_EDIT."</option>";
			if($mayEdit)
			{
				$opts['usersettings'] = LAN_EDIT;
			}



			// login/logout As
			if(getperms('0') && !($row['user_admin'] && getperms('0', $row['user_perms'])))
			{


				if(e107::getUser()->getSessionDataAs() == $row['user_id'])
				{
		//		    $text .= "<option value='logoutas'>".sprintf(USRLAN_AS_2, $row['user_name'])."</option>";
				    $opts['logoutas'] = e107::getParser()->lanVars(USRLAN_AS_2, e107::getParser()->attributeValue($row['user_name']));
				}
				else
				{
		//		    $text .= "<option value='loginas'>".sprintf(USRLAN_AS_1, $row['user_name'])."</option>";
				    $opts['loginas'] = e107::getParser()->lanVars(USRLAN_AS_1, e107::getParser()->attributeValue($row['user_name']));
				}
			}
			switch ($row['user_ban'])
			{
				case 0 :
		//			$text .= "<option value='ban'>".USRLAN_30."</option>\n";
					$opts['ban'] = USRLAN_30;
					break;
				case 1 :
					// Banned user
			//		$text .= "<option value='unban'>".USRLAN_33."</option>\n";
					$opts['unban'] = USRLAN_33;
					break;
				case 2 :
					// Unverified
			/*		$text .= "<option value='ban'>".USRLAN_30."</option>
						<option value='verify'>".USRLAN_32."</option>
						<option value='resend'>".USRLAN_112."</option>
						<option value='test'>".USRLAN_118."</option>";*/

						$opts['ban'] = USRLAN_30;
						$opts['verify'] = USRLAN_32;
						$opts['resend'] = USRLAN_112;
						$opts['test'] = USRLAN_118;
					break;
				case 3 :
					// Bounced
					// FIXME wrong lan for 'reqverify' - USRLAN_181, wrong lan for 'verify' (USRLAN_182), changed to USRLAN_32
				/*	$text .= "<option value='ban'>".USRLAN_30."</option>
						<option value='reqverify'>Make not verified</option>
						<option value='verify'>".USRLAN_32."</option>
						<option value='test'>".USRLAN_118."</option>";
						*/

						$opts['ban']        = USRLAN_30;
						$opts['reqverify'] = "Make not verified";
						$opts['verify']     = USRLAN_32;
						$opts['test']       = USRLAN_118;


					break;
				default :
			}
			if (!$user_admin && !$row['user_ban'] && $row['user_ban'] != 2 && getperms('3'))
			{
		//		$text .= "<option value='admin'>".USRLAN_35."</option>\n";
				$opts['admin'] = USRLAN_35;
			}
			else
				if ($user_admin && $row['user_perms'] != "0" && getperms('3'))
				{
			//		$text .= "<option value='adminperms'>".USRLAN_221."</option>\n";
			//		$text .= "<option value='unadmin'>".USRLAN_34."</option>\n";

					if(getperms('0'))
					{
						// To offer emulation of non-admin users too, also add
						// $opts['emulate'] in the !$user_admin branch above and
						// remove the isAdmin() check in e_user::_getEmulationTarget().
						$opts['emulate'] = e107::getParser()->lanVars(USRLAN_EMU_1, e107::getParser()->attributeValue($row['user_name']));

						if(e107::getSession()->get('copyperms'))
						{
							$opts['pasteperms'] = 'Paste permissions';
						}
						else
						{
							$opts['copyperms'] = 'Copy permissions';
						}

					}

					$opts['adminperms'] = USRLAN_221;
					$opts['unadmin']     = USRLAN_34;
				}
		}
		elseif($mayEdit && (USERID ===  $user_id ||  $user_id > USERID))
		{
			$opts['usersettings'] = LAN_EDIT;
		}

		$questions = array();

		if(isset($opts['usersettings']) && in_array($user_id, $this->passkeyHolders(), true))
		{
			$opts['removepasskeys'] = USRLAN_REMOVE_PASSKEYS;
			$questions['removepasskeys'] = e107::getParser()->lanVars(USERID === $user_id ? USRLAN_REMOVE_PASSKEYS_CONFIRM_OWN : USRLAN_REMOVE_PASSKEYS_CONFIRM, $row['user_loginname']);
		}

	//	if ($row['user_perms'] == "0" && !getperms("0"))
	//	{
		//	$text .= "";
	//	}
	//	elseif ($user_id != USERID || getperms("0"))
	//	{
		//	$text .= "<option value='userclass'>".USRLAN_36."</option>\n"; // DEPRECATED. inline & batch should be enough. 
	//	}
		if ($row['user_perms'] != "0")
		{
		//	$text .= "<option value='deluser'>".LAN_DELETE."</option>\n";
			$opts['deldiv'] = 'divider';
			$opts['deluser'] = LAN_DELETE;
		}

	//	$foot = "</select>";
	//	$foot = "</div>";

		$btn =  '<div class="btn-group pull-right float-right float-end">

		<button aria-expanded="false" class="btn btn-default btn-secondary btn-user-action dropdown-toggle" data-toggle="dropdown" data-bs-toggle="dropdown">
		<span class="user-action-indicators" id="user-action-indicator-'.$user_id.'">'.e107::getParser()->toGlyph('fa-cog').'</span>
		<span class="caret"></span>
		</button>
		<ul class="dropdown-menu">

		<!-- dropdown menu links -->
		';
		//<li class="dropdown-header text-right"><strong>'.$row['user_name'].'</strong></li>
		foreach($opts as $k=>$v)
		{
			if($v == 'divider')
			{
				$btn .= '<li class="divider" ></li>';
			}
			else
			{
				$question = isset($questions[$k]) ? ' data-confirm="'.e107::getParser()->attributeValue($questions[$k]).'"' : '';
				$btn .= '<li class="user-action-'.$k.'"><a class="user-action text-right"  data-action-user="'.$user_id.'" data-action-type="'.$k.'"'.$question.' >'.$v.'</a></li>';
			}
		}



		$btn .= '
		</ul></div>';

		if(!empty($opts))
		{
			return $head.$btn;
		}
		else
		{
			return '';
		}

		// return ($text) ? $head.$text.$foot . $btn : "";
	}

	/**
	 * @return int[] the listed accounts that hold a passkey, asked of the service once for the list
	 */
	private function passkeyHolders()
	{
		if($this->passkeyHolders === null)
		{
			$listed = array_filter(array_map('intval', array_keys($this->getController()->getTreeModel()->getTree())), function ($id)
			{
				return $id > 0;
			});

			$this->passkeyHolders = e107::getPasskeys()->getAccountsWithPasskeys(array_values($listed));
		}

		return $this->passkeyHolders;
	}

	
	function RankImageDropdown(&$imgList, $field, $curVal = '')
	{
		$ret = "
		<select class='tbox' name='{$field}'>
		<option value=''>".USRLAN_216."</option>
		";
		foreach ($imgList as $img)
		{
			$sel = ($img == $curVal ? "selected='selected'" : '');
			$ret .= "\n<option {$sel}>{$img}</option>";
		}
		$ret .= '</select>';
		return $ret;
	}
	
	
}


	class users_ranks_ui extends e_admin_ui
	{
		protected $pluginTitle		= ADLAN_36;
		protected $pluginName		= 'user_ranks';
		protected $table			= 'generic';
		protected $pid				= 'gen_id';
		protected $perPage 			= 15;
		protected $listQry			= "SELECT * FROM `#generic`";
		protected $listScope		= array('gen_type' => 'user_rank_data');
		protected $listOrder     = " CASE gen_datestamp WHEN 1 THEN 1 WHEN 2 THEN 2 WHEN 3 THEN 3  WHEN 0 THEN 4 END, gen_intdata ";

		protected $fields 		= array (
		    'checkboxes'        =>   array ( 'title' => '', 'type' => null, 'data' => null, 'width' => '5%', 'thclass' => 'center', 'forced' => '1', 'class' => 'center', 'toggle' => 'e-multiselect',  ),
		    'gen_id' 			=> array ( 'title' => LAN_ID,	 'nolist'=>true,	'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		    'gen_type' 			=> array ( 'title' => LAN_BAN, 	'type' => 'hidden', 'data' => 'str', 'width' => 'auto', 'batch' => true, 'filter' => true, 'inline' => true, 'help' => '', 'readParms' => '', 'writeParms' => 'value=user_rank_data', 'class' => 'left', 'thclass' => 'left',  ),
		    'gen_ip' 			=> array ( 'title' => USRLAN_208, 'type' => 'text', 'data' => 'str', 'inline'=>true, 'width' => 'auto', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		    'gen_intdata' 		=> array ( 'title' => USRLAN_209, 'type' => 'text', 'batch'=>false, 'data' => 'int', 'inline'=>true, 'width' => 'auto', 'help' => '', 'readParms' => 'default=-', 'writeParms' => '', 'class' => 'center', 'thclass' => 'center',  ),

		    'gen_datestamp' 	=> array ( 'title' => 'Special', 'type' => 'hidden', 'nolist'=>true, 'data' => 'int', 'width' => 'auto', 'filter' => true, 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		    'gen_user_id' 		=> array ( 'title' => USRLAN_210, 'type' => 'boolean', 'batch'=>true, 'data' => 'int', 'inline'=>true, 'width' => '15%', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'center', 'thclass' => 'center',  ),
		    //'gen_chardata' 		=> array ( 'title' => LAN_ICON, 'type' => 'dropdown', 'data' => 'str', 'inline'=>true, 'width' => 'auto', 'help' => '', 'readParms' => '', 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		    'gen_chardata' 		=> array ( 'title' => LAN_ICON, 'type' => 'method', 'data' => 'str', 'inline'=>true, 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),


		    'options'			=> array ( 'title' => LAN_OPTIONS, 'type' =>'method', 'data' => null, 'width' => '10%', 'thclass' => 'center last', 'class' => 'right last', 'forced' => '1'  ),
		);

		protected $fieldpref = array('gen_datestamp', 'gen_type', 'gen_ip', 'gen_intdata', 'gen_user_id', 'gen_chardata');


		// optional
		public function init()
		{
			$tmp = e107::getFile()->get_files(e_IMAGE.'ranks', '.*?\.(png|gif|jpg)');

			$mode = $this->getMode();
			$action = $this->getAction();

			$existing = e107::getDb()->createQueryBuilder()
				->select('gen_id')->from('generic')
				->where('gen_type', 'user_rank_data')
				->setMaxResults(1)
				->fetchOne();

			if($mode == 'ranks' && ($action == 'list') && !$existing)
			{
				$this->createDefaultRecords();
			}

			//	$this->addTitle(LAN_USER_RANKS);

			foreach($tmp as $k => $v)
			{
				$id = $v['fname'];
				$this->fields['gen_chardata']['writeParms']['optArray'][$id] = $v['fname'];
			}

			unset($tmp);
		//	natsort($imageList);
		}

		public function afterDelete($deleted_data, $id, $deleted_check)
		{
			e107::getCache()->clear_sys('nomd5_user_ranks');

			return true;
		}

		public function afterUpdate($new_data, $old_data, $id)
		{
			e107::getCache()->clear_sys('nomd5_user_ranks');
		}

		private function createDefaultRecords()
		{

			$tmp = array();
			$tmp['_FIELD_TYPES']['gen_datestamp'] = 'int';
			$tmp['_FIELD_TYPES']['gen_ip'] = 'todb';
			$tmp['_FIELD_TYPES']['gen_user_id'] = 'int';
			$tmp['_FIELD_TYPES']['gen_chardata'] = 'todb';
			$tmp['_FIELD_TYPES']['gen_intdata'] = 'int';


			//Add main site admin info
			$tmp['data']['gen_datestamp']   = 1;
			$tmp['data']['gen_type']        = 'user_rank_data';
			$tmp['data']['gen_ip']          = LAN_MAINADMIN;
			$tmp['data']['gen_user_id']     = 1;
			$tmp['data']['gen_chardata']    = 'English_main_admin.png';
			$tmp['data']['gen_intdata']     = 0;
			users_admin_ui::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);
			unset ($tmp['data']);


			//Add site admin info
			$tmp['data']['gen_type']        = 'user_rank_data';
			$tmp['data']['gen_datestamp']   = 2;
			$tmp['data']['gen_ip']          = LAN_ADMIN;
			$tmp['data']['gen_user_id']     = 1;
			$tmp['data']['gen_chardata']    = 'English_admin.png';
			$tmp['data']['gen_intdata']     = 0;


			users_admin_ui::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);

			for($i=1; $i < 11; $i++)
			{
				unset ($tmp['data']);
				$tmp['data']['gen_type']        = 'user_rank_data';
				$tmp['data']['gen_datestamp']   = 0;
				$tmp['data']['gen_ip']          = "Level ".$i;
				$tmp['data']['gen_user_id']     = 0;
				$tmp['data']['gen_chardata']    = "lev".$i.".png";
				$tmp['data']['gen_intdata']     = ($i * 150);

				users_admin_ui::builderInsertArrayForm(e107::getDb(), 'generic', $tmp);
			}



		}

	}



	class users_ranks_ui_form extends e_admin_form_ui
	{
		// Override the default Options field.
		function options($parms, $value, $id, $attributes)
		{

			if($attributes['mode'] == 'read')
			{
				if($this->getController()->getListModel()->get('gen_datestamp') != 0)
				{
					$attributes['readParms']['deleteClass'] = e_UC_NOBODY;
				}

				return $this->renderValue('options', $value, $attributes, $id);
			}
		}

		function gen_chardata($curVal, $mode, $parms=null)
		{
			switch($mode)
			{
				case 'read':
					return '<img src="'.e_IMAGE.'ranks/'.$this->tp->attributeValue($curVal).'"/><br/>'.$this->tp->attributeValue($curVal);
					break;

				case 'write':
					$opts = $this->getController()->getFields()['gen_chardata']['writeParms']['optArray'];
					return e107::getForm()->select('gen_chardata', $opts, $curVal);

				case 'filter':
				case 'batch':
					return null;
					break;

			}
		}


	}



new users_admin();
require_once ('auth.php');

e107::getAdminUI()->runPage();
 
require_once ("footer.php");
