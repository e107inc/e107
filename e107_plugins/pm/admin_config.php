<?php

// Generated e107 Plugin Admin Area 

require_once(__DIR__.'/../../class2.php');
if (!getperms('P')) 
{
	e107::redirect('admin');
	exit;
}

e107::lan('pm',true);
// e107::css('inline', "div.tab-content { margin-top:10px } ");

class pm_admin extends e_admin_dispatcher
{

	protected $modes = array(	

		'main'	=> array(
			'controller' 	=> 'private_msg_ui',
			'path' 			=> null,
			'ui' 			=> 'private_msg_form_ui',
			'uipath' 		=> null
		),
		'inbox'	=> array(
			'controller' 	=> 'private_msg_ui',
			'path' 			=> null,
			'ui' 			=> 'private_msg_form_ui',
			'uipath' 		=> null
		),
		'outbox'	=> array(
			'controller' 	=> 'private_msg_ui',
			'path' 			=> null,
			'ui' 			=> 'private_msg_form_ui',
			'uipath' 		=> null
		),

    /*
		'block'	=> array(
			'controller' 	=> 'private_msg_block_ui',
			'path' 			=> null,
			'ui' 			=> 'private_msg_block_form_ui',
			'uipath' 		=> null
		),
    */
	);	
	
	
	protected $adminMenu = array(

		'main/prefs' 		=> array('caption'=> 'LAN_PREFS', 'perm' => 'P'),
		'main/limits'		=> array('caption'=> 'ADLAN_PM_55', 'perm' => 'P', 'icon'=>'fa-lock'),


		'main/null'		    => array('divider'=> true),
		'inbox/list'		=> array('caption'=> 'LAN_PLUGIN_PM_INBOX', 'perm' => 'P', 'icon'=>'fa-inbox'),
		'outbox/list'		=> array('caption'=> 'LAN_PLUGIN_PM_OUTBOX', 'perm' => 'P', 'icon'=>'fa-arrow-up-from-bracket'),
		'outbox/create'		=> array('caption'=> 'LAN_PLUGIN_PM_NEW', 'perm' => 'P'),

	//	'block/list'			=> array('caption'=> LAN_MANAGE, 'perm' => 'P'),
	//	'block/create'		=> array('caption'=> LAN_CREATE, 'perm' => 'P'),
			




	);

	protected $adminMenuAliases = array(
		'main/edit'	=> 'main/list'				
	);	
	
	protected $perm = array(
		'main/prefs'		=> null,
		'main/limits'		=> null,
		'main/list'			=> '0',
		'main/edit'			=> '0',
		'inbox/list'		=> null,
		'inbox/create'		=> null,
		'inbox/edit'		=> '0',
		'inbox/delete'		=> null,
		'outbox/list'		=> null,
		'outbox/create'		=> null,
		'outbox/edit'		=> '0',
		'outbox/delete'		=> null,
	);

	protected $menuTitle = LAN_PLUGIN_PM_NAME;

	function init()
	{

		if(e_DEBUG == true)
		{
			$this->adminMenu['main/null2']	= array('divider'=> true);
			$this->adminMenu['main/list']   = array('caption'=> "Log", 'perm' => '0');
		}

	}
}




				
class private_msg_ui extends e_admin_ui
{

		protected $pluginTitle		= LAN_PLUGIN_PM_NAME;
		protected $pluginName		= 'pm';
		protected $table			= 'private_msg';
		protected $pid				= 'pm_id';
		protected $perPage 			= 7;
        protected $listQry          = '';
        protected $listOrder        = "p.pm_id DESC";

		protected $fields 		= array (  'checkboxes' =>   array ( 'title' => '', 'type' => null, 'data' => null, 'width' => '5%', 'thclass' => 'center', 'forced' => '1', 'class' => 'center', 'toggle' => 'e-multiselect',  ),
		  'pm_id'             => array ( 'title' => LAN_ID,       'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_from'           => array ( 'title' => LAN_PLUGIN_PM_FROM,       'type' => 'method', 'noedit'=>true, 'data' => 'int', 'filter'=>true, 'width' => '5%%', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_to'             => array ( 'title' => LAN_PLUGIN_PM_TO,         'type' => 'user', 'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_sent'           => array ( 'title' => LAN_DATE,     'type' => 'datestamp', 'data' => 'int', 'width' => '15%', 'help' => '', 'readParms' => array(), 'writeParms' => 'auto=1&readonly=1', 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_subject'        => array ( 'title' => LAN_PLUGIN_PM_SUB,    'type' => 'text', 'data' => 'str', 'width' => '15%', 'help' => '', 'readParms' => array(), 'writeParms' => array('size'=>'xlarge'), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_text'           => array ( 'title' => LAN_PLUGIN_PM_MESS,    'type' => 'bbarea', 'data' => 'str', 'width' => '40%', 'help' => '', 'readParms' => 'expand=1&truncate=50', 'writeParms' => 'rows=5&size=block&cols=80', 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_read'           => array ( 'title' => LAN_PLUGIN_PM_READ,       'type' => 'boolean', 'noedit'=>1, 'data' => 'int', 'batch'=>true, 'filter'=>true, 'width' => '5%', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),

          'pm_sent_del'       => array ( 'title' => LAN_PLUGIN_PM_DEL,        'type' => 'boolean', 'noedit'=>true, 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_read_del'       => array ( 'title' => LAN_PLUGIN_PM_DEL,        'type' => 'boolean', 'noedit'=>true, 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_attachments'    => array ( 'title' => LAN_PLUGIN_PM_ATTACHMENT, 'type' => 'text', 'noedit'=>true, 'data' => 'str', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_option'         => array ( 'title' => 'Option',     'type' => 'text', 'noedit'=>true, 'data' => 'str', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_size'           => array ( 'title' => LAN_PLUGIN_PM_SIZE,       'type' => 'boolean', 'noedit'=>true, 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'options'           => array ( 'title' => LAN_OPTIONS,    'type' => 'method', 'data' => null, 'width' => '10%', 'thclass' => 'center last', 'class' => 'center last', 'forced' => '1',  ),
		);		

		protected $fieldpref = array('pm_id', 'pm_from', 'pm_to', 'pm_sent', 'pm_read', 'pm_subject', 'pm_text');

		/** @var int a number that no member has, which leaves the recipient's box empty */
		private $noRecipient = 99999999;

		protected $preftabs = array(LAN_BASIC, LAN_ADVANCED);

		protected $prefs = array(
			'title'	        => array('title'=> ADLAN_PM_16,         'tab'=>0, 'type' => 'text', 'data' => 'str', 'help'=>''),
			'pm_class'	    => array('title'=> ADLAN_PM_23,      'tab'=>0, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'sendall_class'	=> array('title'=> ADLAN_PM_29,  'tab'=>1, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'send_to_class'	=> array('title'=> ADLAN_PM_83,  'tab'=>0, 'type' => 'method', 'data' => 'str', 'help'=>''),
			'vip_class'     =>  array('title'=> ADLAN_PM_86,  'tab'=>0, 'type' => 'userclass', 'data' => 'int', 'help'=>ADLAN_PM_87, 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,admin,classes')),
			'multi_class'   => array('title'=> ADLAN_PM_30,  'tab'=>0, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'opt_userclass' => array('title'=> ADLAN_PM_31,  'tab'=>0, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),

			'animate'	    => array('title'=> ADLAN_PM_17,     'tab'=>1, 'type' => 'boolean', 'data' => 'str', 'help'=>''),
		//	'dropdown'	    => array('title'=> ADLAN_PM_18,     'tab'=>0, 'type' => 'boolean', 'data' => 'str', 'help'=>''),
			'read_timeout'	=> array('title'=> ADLAN_PM_19, 'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>''),
			'unread_timeout'=> array('title'=> ADLAN_PM_20,         'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>''),
			'popup'	        => array('title'=> ADLAN_PM_21,  'tab'=>1, 'type' => 'boolean', 'data' => 'int', 'help'=>''),
			'popup_delay'	=> array('title'=> ADLAN_PM_22,  'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>'', 'writeParms'=>array('post'=>ADLAN_PM_44, 'tdClassRight'=>'form-inline')),
			'notify_class'  => array('title'=> ADLAN_PM_25,  'tab'=>1, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'receipt_class' => array('title'=> ADLAN_PM_26,  'tab'=>1, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'attach_class'  => array('title'=> ADLAN_PM_27,  'tab'=>0, 'type' => 'userclass', 'data' => 'int', 'help'=>'', 'writeParms'=>array('size'=>'xlarge', 'classlist'=>'nobody,main,member,admin,classes')),
			'attach_size'   => array('title'=> ADLAN_PM_28,  'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>'', 'writeParms'=>'tdClassRight=form-inline&post=Kb'),
			'pm_max_send'   => array('title'=> ADLAN_PM_81,  'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>ADLAN_PM_82),
			'perpage'	    => array('title'=> ADLAN_PM_24,  'tab'=>0, 'type' => 'number', 'data' => 'int', 'help'=>''),
			'maxlength'     => array('title'=> ADLAN_PM_84,  'tab'=>1, 'type' => 'number', 'data' => 'int', 'help'=>ADLAN_PM_85, 'writeParms'=>array('post'=>'chars.')),


		);







		private function limitsPageAdd()
		{
			$sql = e107::getDb();
			$mes = e107::getMessage();

			$id = intval($_POST['newlimit_class']);
			if($sql->createQueryBuilder()->select('gen_id')->from('generic')
				->where('gen_type', 'pm_limit')->where('gen_datestamp', $id)->fetchRow())
			{
				$mes->addInfo(ADLAN_PM_5); // 'Limit for selected user class already exists'
			}
			else
			{
				$limArray = array(			// Strange field names because we use the 'generic' table. But at least it documents the correlation
					'gen_type' => 'pm_limit',
					'gen_datestamp' => intval($_POST['newlimit_class']),
					'gen_user_id' => intval($_POST['new_inbox_count']),
					'gen_ip' => intval($_POST['new_outbox_count']),
					'gen_intdata' => intval($_POST['new_inbox_size']),
					'gen_chardata' => intval($_POST['new_outbox_size'])
					);

				if($sql->createQueryBuilder()->insert('generic')->valuesTyped($limArray)->execute())
				{
					e107::getLog()->addArray($limArray)->save('PM_ADM_05');
					$mes->addSuccess(ADLAN_PM_6);
				}
				else
				{
					e107::getLog()->add('PM_ADM_08', '');
					$mes->addError(ADLAN_PM_7);
				}
			}


		}


		private function limitsPageUpdate()
		{
			$sql = e107::getDb();
			$mes = e107::getMessage();
			$config = e107::getPlugConfig('pm');

			$limitVal = intval($_POST['pm_limits']);


			if($config->get('pm_limits') != $limitVal)
			{
				if($config->set('pm_limits', $limitVal)->save(false, true, false) !== false)
				{
					$mes->addSuccess(ADLAN_PM_8);
				}
				else
				{
					$mes->addError(ADLAN_PM_7);
				}
			}

			if(empty($_POST['inbox_count']) || !is_array($_POST['inbox_count']))
			{
				return;
			}

			foreach(array_keys($_POST['inbox_count']) as $id)
			{
				$id = intval($id);
				if($_POST['inbox_count'][$id] == '' && $_POST['outbox_count'][$id] == '' && $_POST['inbox_size'][$id] == '' && $_POST['outbox_size'][$id] == '')
				{
					//All entries empty - Remove record
					if($sql->createQueryBuilder()->delete('generic')->where('gen_type', 'pm_limit')->where('gen_id', (int) $id)->execute())
					{
						e107::getLog()->add('PM_ADM_07', 'ID: '.$id);
						$mes->addSuccess($id.' '.ADLAN_PM_9);
					}
					else
					{
						e107::getLog()->add('PM_ADM_10', '');
						$mes->addError($id.' '.ADLAN_PM_10);
					}
				}
				else
				{
					$limArray = array(			// Strange field names because we use the 'generic' table. But at least it documents the correlation
						'gen_user_id' => intval($_POST['inbox_count'][$id]),
						'gen_ip' => intval($_POST['outbox_count'][$id]),
						'gen_intdata' => intval($_POST['inbox_size'][$id]),
						'gen_chardata' => intval($_POST['outbox_size'][$id])
						);


					$updTypes = $sql->getFieldTypes('generic');
					$updQry = $sql->createQueryBuilder()->update('generic');
					foreach($limArray as $updCol => $updVal)
					{
						$updType = isset($updTypes[$updCol]) ? $updTypes[$updCol] : (isset($updTypes['_DEFAULT']) ? $updTypes['_DEFAULT'] : 'string');
						$updQry->setTyped($updCol, $updVal, $updType);
					}
					if ($updQry->where('gen_type', 'pm_limit')->where('gen_id', (int) $id)->execute())
					{
						e107::getLog()->addArray($limArray)->save('PM_ADM_06');
						$mes->addSuccess($id.' '.ADLAN_PM_11);
					}
					else
					{
						e107::getLog()->add('PM_ADM_09', '');
						$mes->addError($id.ADLAN_PM_7);
					}
				}
			}


		}


		/**
		 * Retrieve the configured PM limits from the 'generic' table, keyed by user class.
		 *
		 * @return array list of limit rows keyed by limit_classnum
		 */
		private function getPmLimits()
		{
			$limitList = array();

			$rows = e107::getDb()->createQueryBuilder()
				->selectAs('gen_id', 'limit_id')->selectAs('gen_datestamp', 'limit_classnum')->selectAs('gen_user_id', 'inbox_count')->selectAs('gen_ip', 'outbox_count')->selectAs('gen_intdata', 'inbox_size')->selectAs('gen_chardata', 'outbox_size')
				->from('generic')
				->where('gen_type', 'pm_limit')
				->fetchAll();

			foreach($rows as $row)
			{
				$limitList[$row['limit_classnum']] = $row;
			}

			return $limitList;
		}


		public function limitsPage()
		{

			if(isset($_POST['addlimit']))
			{
				$this->limitsPageAdd();
			}

			if(isset($_POST['updatelimits']))
			{
				$this->limitsPageUpdate();
			}

			// ---------------------


			$frm = e107::getForm();
			$pm_prefs = e107::pref('pm');

			if (!isset($pm_prefs['pm_limits'])) { $pm_prefs['pm_limits'] = 0; }

			$limitList = $this->getPmLimits();

			$txt = "
				<fieldset id='plugin-pm-showlimits'>
				<form method='post' action='".e_SELF.'?'.e_QUERY."'>
				<table class='table adminform'>
				<colgroup>
					<col class='col-label' />
					<col class='col-control' />
					<col class='col-control' />
				</colgroup>
				<thead>
					<tr>
					<th>".LAN_USERCLASS."</th>
					<th>".ADLAN_PM_37."</th>
					<th>".ADLAN_PM_38."</th>
				</tr>
				</thead>
				<tbody>
				<tr>
					<td colspan='3' style='text-align:left'>".ADLAN_PM_45."
					<select name='pm_limits' class='tbox'>
				";


				$sel = ($pm_prefs['pm_limits'] == 0 ? "selected='selected'" : "");
				$txt .= "<option value='0' {$sel}>".ADLAN_PM_33."</option>\n";

				$sel = ($pm_prefs['pm_limits'] == 1 ? "selected='selected'" : "");
				$txt .= "<option value='1' {$sel}>".ADLAN_PM_34."</option>\n";

				$sel = ($pm_prefs['pm_limits'] == 2 ? "selected='selected'" : "");
				$txt .= "<option value='2' {$sel}>".ADLAN_PM_35."</option>\n";

				$txt .= "</select>\n";

				$txt .= '&nbsp;&nbsp;'.ADLAN_PM_77."
					</td>
				</tr>

			";

			if (!empty($limitList))
			{
				foreach($limitList as $row)
				{
					$txt .= "
					<tr>
					<td>".e107::getUserClass()->getName($row['limit_classnum'])."</td>
					<td>
						<div class='row'>
							<div class='col-md-2'>".LAN_PLUGIN_PM_INBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='inbox_count[{$row['limit_id']}]' value='{$row['inbox_count']}' /></div>
							<div class='col-md-2'>".LAN_PLUGIN_PM_OUTBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='outbox_count[{$row['limit_id']}]' value='{$row['outbox_count']}' /></div>
						</div>
					</td>
					<td>
						<div class='row'>
							<div class='col-md-2'>".LAN_PLUGIN_PM_INBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='inbox_size[{$row['limit_id']}]' value='{$row['inbox_size']}' /></div>
							<div class='col-md-2'>".LAN_PLUGIN_PM_OUTBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='outbox_size[{$row['limit_id']}]' value='{$row['outbox_size']}' /></div>
						</div>
					</td>
					</tr>
					";
				}
			}
			else
			{
				$txt .= "
				<tr>
				<td colspan='3' style='text-align: center'>".ADLAN_PM_41."</td>
				</tr>
				";
			}

			$txt .= '
			</tbody>
			</table>
			<div class="buttons-bar center">
			'.$frm->admin_button('updatelimits','no-value','update', LAN_UPDATE).'
			</div>
			</form>
			</fieldset>';

			$tabs = array();
			$tabs[] = array('caption'=>ADLAN_PM_14, 'text'=>$txt);
			$tabs[] = array('caption'=>ADLAN_PM_15, 'text'=>$this->addLimitPage());

			return e107::getForm()->tabs($tabs);
		}



		function addLimitPage()
		{
			$frm = e107::getForm();
			$pm_prefs = e107::pref('pm');

			$limitList = $this->getPmLimits();

			$txt = "
				<fieldset id='plugin-pm-addlimit'>
				<form method='post' action='".e_SELF.'?'.e_QUERY."'>
				<table class='table adminform'>
				<colgroup>
					<col class='col-label' />
					<col class='col-control' />
					<col class='col-control' />
				</colgroup>
				<thead>
				<tr>
					<th>".LAN_USERCLASS."</th>
					<th>".ADLAN_PM_37."</th>
					<th>".ADLAN_PM_38."</th>
					</tr>
				</thead>
				<tbody>
			";

			$txt .= "
			<tr>
			<td>".e107::getUserClass()->uc_dropdown('newlimit_class', 0, 'guest,member,admin,classes')."</td>
			<td>
				<div class='row'>
				<div class='col-md-2'>".LAN_PLUGIN_PM_INBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='new_inbox_count' value='' /></div>
				<div class='col-md-2'>".LAN_PLUGIN_PM_OUTBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='new_outbox_count' value='' /></div>
				</div>
			</td>
			<td>
				<div class='row'>
				<div class='col-md-2'>".LAN_PLUGIN_PM_INBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='new_inbox_size' value='' /></div>
				<div class='col-md-2'>".LAN_PLUGIN_PM_OUTBOX.":</div><div class='col-md-10'><input type='text' class='tbox' size='5' name='new_outbox_size' value='' /></div>
				</div>
			</td>
			</tr>

			";

			$txt .= '
			</tbody>
			</table>
			<div class="buttons-bar center">
			'.$frm->admin_button('addlimit','no-value','update', LAN_ADD).'
			</div>
			</form>
			</fieldset>';
			return $txt;
		}


		function sendTestNotify()
		{
			e107::includeLan(e_PLUGIN.'pm/languages/'.e_LANGUAGE.'.php');
			require_once(e_PLUGIN."pm/pm_class.php");

			$pmInfo = array ( 'numsent' => '1', 'pm_to' => USERID, 'pm_sent'=>time(), 'pm_userclass' => false, 'pm_subject' => 'Test Subject Random:'.md5(time()), 'pm_message' => 'Test Message '.md5(time()), 'postpm' => 'Send Private Message', 'keyword' => NULL,
			'to_info' => array (
				'user_id'       => USERID,
				'user_name'     => USERNAME,
				'user_class'    => USERCLASS,
				'user_email'    => USEREMAIL,
			),
			'uploaded' => array ( ), 'from_id' => 1, 'options' => '', );

			$pm = new private_message;

			if($pm->pm_send_notify(null,$pmInfo, 1) === true)
			{
				e107::getMessage()->addSuccess(ADLAN_PM_92);
			}
			else
			{
				e107::getMessage()->addError(ADLAN_PM_93);
			}


		}


		/**
		 * @param string $field
		 * @return bool what the edit route gives, and the read mark to everyone who has the inbox
		 */
		public function hasListWriteAccess($field)
		{
			return ($field === 'pm_read' && $this->getRequest()->getModeName() === 'inbox') || parent::hasListWriteAccess($field);
		}


		public function getAfterSubmitOptions()
		{
			return $this->getAction() === 'create' ? array('list' => LAN_EFORM_013, 'create' => LAN_EFORM_014) : parent::getAfterSubmitOptions();
		}


        public function init()
        {
          //  $this->listQry = "SELECT p.*,u.user_name FROM #private_msg AS p LEFT JOIN #user AS u ON p.pm_from = u.user_id  ";

			if(deftrue('e_DEVELOPER') || deftrue('e_DEBUG'))
			{
	            $this->prefs['notify_class']['writeParms']['post']= e107::getForm()->button('testNotify', 1, 'primary', ADLAN_PM_91);

				if(!empty($_POST['testNotify']))
				{
					$this->sendTestNotify();
				}
			}

			$this->listQry = 'SELECT  p.*, u.user_name, f.user_name AS fromuser FROM #private_msg AS p LEFT JOIN  #user AS u ON u.user_id = p.pm_to
					LEFT JOIN #user as f on f.user_id = p.pm_from';
			$own = (int) e107::getUser()->getId();
			$mode = $this->getRequest()->getModeName();
			$this->listScope = "pm_to = '".$own."'";

			if($mode === 'inbox')
			{
				$this->fields['pm_to']['nolist'] = true;
				$this->fields['options']['readParms'] = 'editClass='.e_UC_NOBODY;
			}

			if($mode === 'outbox')
			{
				$this->listScope = 'pm_from = '.$own;
				$this->fields['pm_from']['nolist'] = true;
				$this->fields['options']['readParms'] = 'editClass='.e_UC_NOBODY;
			}

	        if($mode === 'main')
			{
				$this->listScope = '';
			//	$this->fields['pm_from']['nolist'] = true;
				$this->fields['options']['readParms'] = 'editClass='.e_UC_NOBODY;
				$this->perPage = 20;
			}

			if($this->getAction() == 'create')
			{
				$this->fields['pm_to']['writeParms']['default'] = $this->noRecipient;
				$this->fields['pm_to']['writeParms']['required'] = 1;
				$this->fields['pm_subject']['writeParms']['required'] = 1;

	            if(!empty($_GET['to']))
	            {
	                $this->fields['pm_to']['writeParms']['default'] = intval($_GET['to']);
	                $this->addTitle('Reply');
	            }

				if(!empty($_GET['subject']))
				{
					$this->fields['pm_subject']['writeParms']['default'] = "Re: ". e107::getForm()->plainTextValue(base64_decode($_GET['subject']));
				}


			}




        }

		public function beforeCreate($new_data, $old_data)
		{

			if(!$this->isMemberNumber(varset($new_data['pm_to'])))
			{
				e107::getMessage()->addError(ADLAN_PM_90);
				return false;
			}

			$new_data['pm_size'] = strlen($new_data['pm_text']);
			$new_data['pm_from'] = USERID;
			return $new_data;
		}

		/**
		 * @inheritdoc
		 */
		public function CreatePage()
		{
			$model = $this->getModel();

			if($model->isPosted('pm_to') && !$this->isMemberNumber($model->getPosted('pm_to')))
			{
				$model->setPosted('pm_to', $this->noRecipient);
			}

			return parent::CreatePage();
		}

		/**
		 * @param mixed $recipient what the To field posted
		 * @return bool
		 */
		private function isMemberNumber($recipient)
		{
			return !empty($recipient) && ctype_digit((string) $recipient);
		}


		/*
		protected  = array(
			'pref_type'	   				=> array('title'=> 'type', 'type'=>'text', 'data' => 'string', 'validate' => true),
			'pref_folder' 				=> array('title'=> 'folder', 'type' => 'boolean', 'data' => 'integer'),
			'pref_name' 				=> array('title'=> 'name', 'type' => 'text', 'data' => 'string', 'validate' => 'regex', 'rule' => '#^[\w]+$#i', 'help' => 'allowed characters are a-zA-Z and underscore')
		);





		public function customPage()
		{
			$ns = e107::getRender();
			$text = 'Hello World!';
			$ns->tablerender('Hello',$text);	

		}
		*/
			
}
				


class private_msg_form_ui extends e_admin_form_ui
{

	function send_to_class($value, $mode, $id)
	{
		$list = e107::getUserClass()->getClassList('main,admin,member,classes');
		$list['matchclass'] = ADLAN_PM_89; 

		return $this->select('send_to_class', $list, vartrue($value, e_UC_MEMBER), array('size'=>'xlarge'));

	}




	function options($parms, $value, $id, $attributes)
	{

	//	return $this->renderValue('options',$value,$att,$id);;
		$tp = e107::getParser();
		$mode = $this->getController()->getMode();

		if($mode == 'inbox')
		{
			$text = "";
			$pmData = $this->getController()->getListModel()->getData();

			if($pmData['pm_from'] != USERID)
			{
				$link = e_SELF."?";
				$link .= (!empty($_GET['iframe'])) ? 'mode=inbox&iframe=1' : 'mode=outbox';


				$link .= "&action=create&to=".intval($pmData['pm_from'])."&subject=".base64_encode($pmData['pm_subject']);



				$text .= "<a href='".$link."' class='btn' title='Reply'>".$tp->toGlyph('fa-reply', array('size'=>'1x'))."</a>";
			}

		//	$text .= $this->renderValue('options',$value,$attr,$id);

			return $text;
		}
	}

	function pm_from($curVal, $mode)
	{

		if($mode == 'read')
		{
			$pmData = $this->getController()->getListModel()->getData();
		}

		return e107::getParser()->attributeValue($pmData['fromuser']);
	}
}		
		
/*

				
class private_msg_block_ui extends e_admin_ui
{
			
		protected $pluginTitle		= 'Private Messaging';
		protected $pluginName		= 'pm';
		protected $table			= 'private_msg_block';
		protected $pid				= 'pm_block_id';
		protected $perPage 			= 10; 
			
		protected $fields 		= array (  'checkboxes' =>   array ( 'title' => '', 'type' => null, 'data' => null, 'width' => '5%', 'thclass' => 'center', 'forced' => '1', 'class' => 'center', 'toggle' => 'e-multiselect',  ),
		  'pm_block_id' =>   array ( 'title' => 'LAN_ID', 'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_block_from' =>   array ( 'title' => 'From', 'type' => 'boolean', 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_block_to' =>   array ( 'title' => 'To', 'type' => 'boolean', 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'pm_block_datestamp' =>   array ( 'title' => 'LAN_DATESTAMP', 'type' => 'datestamp', 'data' => 'int', 'width' => 'auto', 'filter' => true, 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'left', 'thclass' => 'left',  ),
		  'pm_block_count' =>   array ( 'title' => 'Count', 'type' => 'boolean', 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => array(), 'writeParms' => array(), 'class' => 'center', 'thclass' => 'center',  ),
		  'options' =>   array ( 'title' => 'Options', 'type' => null, 'data' => null, 'width' => '10%', 'thclass' => 'center last', 'class' => 'center last', 'forced' => '1',  ),
		);		
		
		protected $fieldpref = array('pm_block_datestamp');
		
		
		

	//	protected  = array(
	//		'pref_type'	   				=> array('title'=> 'type', 'type'=>'text', 'data' => 'string', 'validate' => true),
	//		'pref_folder' 				=> array('title'=> 'folder', 'type' => 'boolean', 'data' => 'integer'),
	//		'pref_name' 				=> array('title'=> 'name', 'type' => 'text', 'data' => 'string', 'validate' => 'regex', 'rule' => '#^[\w]+$#i', 'help' => 'allowed characters are a-zA-Z and underscore')
	//	);

		
		// optional
		public function init()
		{
			
		}
	
		
		public function customPage()
		{
			$ns = e107::getRender();
			$text = 'Hello World!';
			$ns->tablerender('Hello',$text);	
			
		}
		
			
}
				


class private_msg_block_form_ui extends e_admin_form_ui
{

}		
	*/
	
		
new pm_admin();

require_once(e_ADMIN."auth.php");
e107::getAdminUI()->runPage();

require_once(e_ADMIN."footer.php");



