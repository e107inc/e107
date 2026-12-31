<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2017 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Cron Administration - Scheduled Tasks 
 *
 */

require_once(__DIR__.'/../class2.php');

use e107\Admin\DismissRequest;
use e107\Admin\Notices;

if (!getperms('U'))
{
	e107::redirect('admin');
	exit;
}

e107::coreLan('cron', true);

class cron_admin extends e_admin_dispatcher
{

	protected $modes = array(
		'main'		=> array(
			'controller' 	=> 'cron_admin_ui',
			'path' 			=> null,
			'ui' 			=> 'cron_admin_form_ui',
			'uipath' 		=> null
		)				
	);	


	protected $adminMenu = array(
		'main/list'		=> array('caption'=> LAN_MANAGE, 'perm' => 'U'),
		'main/setup'	=> array('caption'=> LAN_CRON_M_SETUP, 'perm' => 'U', 'icon'=>'fa-wrench'),
		'main/refresh' 	=> array('caption'=> LAN_CRON_M_02, 'perm' => 'U','url'=>'cron.php', 'icon'=>'fa-refresh'),
	//	'main/prefs' 	=> array('caption'=> 'Settings', 'perm' => '0'),
	//	'main/custom'	=> array('caption'=> 'Custom Page', 'perm' => '0')		
	);

	protected $adminMenuAliases = array(
		'main/edit'	=> 'main/list'				
	);	
	
	protected $menuTitle = PAGE_NAME;

	protected $adminMenuIcon = 'e-cron-24';

}

class cron_admin_ui extends e_admin_ui
{
		
		protected $pluginTitle	= PAGE_NAME;
		protected $pluginName	= 'core';
		protected $table		= "cron";
		protected $pid			= "cron_id";
		protected $listOrder	= 'cron_category desc'; // Show 'upgrades' on first page. 
		protected $perPage		= 10;
		protected $batchDelete	= TRUE;
			   	
    	protected $fields = array(
			'checkboxes'		=> array('title'=> '',				'type' => null, 			'width' =>'5%', 	'forced'=> TRUE, 'thclass'=>'center', 'class'=>'center'),
			'cron_id'			=> array('title'=> LAN_ID,			'type' => 'number',			'width' =>'5%', 	'forced'=> FALSE, 'nolist'=>TRUE),
       		'cron_category'		=> array('title'=> LAN_CATEGORY, 	'type' => 'method', 		'data' => 'str',		'width'=>'auto','readonly' => 1,	'thclass' => '', 'batch' => TRUE, 'filter'=>TRUE),
       		'cron_name'			=> array('title'=> LAN_NAME,		'type' => 'text',			'data'=>'str', 'width' => 'auto',	'readonly' => 1),
         	'cron_description'	=> array('title'=> LAN_DESCRIPTION,	'type' => 'text',			'data'=>'str', 'width' => '35%',	'readonly' => 1),
         	'cron_function'		=> array('title'=> LAN_CRON_2,		'type' => 'text',			'data'=>'str', 'width' => 'auto', 	'thclass' => 'left first', 'readonly' => 1),
         	'cron_tab'			=> array('title'=> LAN_CRON_3,		'type' => 'method',			'width' => 'auto'), // Display name
		 	'cron_lastrun'		=> array('title'=> LAN_CRON_4,		'type' => 'datestamp',		'data' => 'int',	'width' => 'auto', 'readonly' => 2, 'readParms'=>['mask'=>'dd M yyyy hh:ii:ss']),
     		'cron_active' 		=> array('title'=> LAN_ACTIVE,		'type' => 'boolean',		'data'=> 'int', 'thclass' => 'center', 'class'=>'center', 'inline'=>true, 'filter' => true, 'batch' => true,	'width' => 'auto'),
			'options' 			=> array('title'=> LAN_OPTIONS,		'type' => 'method',			'data'=> null, 'noedit'=>TRUE, 'forced'=>TRUE, 'width' => '10%', 'thclass' => 'center last', 'class' => 'right')
		);
		
		
		// public function beforeCreate($new_data)
		// {
		
		// }
		private $curCrons = array();
		private $activeCrons = 0;
				
		function init()
		{
			$pref	= e107::getPref();
			$sql	= e107::getDb();
			
			if(vartrue($_POST['cron_execute']))
			{
				$executeID = key($_POST['cron_execute']);
				$this->cronExecute($executeID);
			}
	
			
			require_once(e_HANDLER.'cron_class.php');

			if(!empty($_POST['generate_pwd']))
			{
				$this->setCronPwd();
				e107::getMessage()->addSuccess(LAN_CRON_TOKEN_REGENERATED);
			}
			elseif(empty(e107::getPref('e_cron_pwd')))
			{
				$this->setCronPwd();
			}

			$request = new DismissRequest($_GET, defined('e_TOKEN'));

			if($request->act(cronScheduler::refusalDismissible()) === DismissRequest::REFUSED)
			{
				e107::getMessage()->addError(defset('ADLAN_REFUSED_TOKEN_MISSING', 'Invalid or missing security token.'));
			}
			
			$rows = $sql->createQueryBuilder()
				->select('cron_function', 'cron_active')->from('cron')
				->fetchAll();
			foreach($rows as $row)
			{
				$this->curCrons[] = $row['cron_function'];
				if($row['cron_active']==1)
				{
					$this->activeCrons++;
				}
			}
			
			$this->lastRefresh();
			// Import Core and Plugin e_cron data 
			
			$cronDefaults['_system'] = array(
				0 => array(
					'name' 			=> LAN_CRON_01_1,
					'function' 		=> 'sendEmail',
					'category'		=> 'mail',
					'description'   => str_replace("[eml]",$pref['siteadminemail'],LAN_CRON_01_2) ."<br />". LAN_CRON_01_3
					),
				1 => array(
					'name' 			=> LAN_CRON_02_1,
					'category'		=> 'mail',
					'function' 		=> 'procEmailQueue',
					'description' 	=> LAN_CRON_02_2
					),
				2 => array(
					'name' 			=> LAN_CRON_03_1,
					'category'		=> 'mail',
					'function' 		=> 'procEmailBounce',
					'description' 	=> LAN_CRON_03_2
				//	'available' 	=> vartrue($pref['mail_bounce_auto'])
				),
				3 => array(
					'name' 			=> LAN_CRON_04_1,
					'category'		=> 'user',
					'function' 		=> 'procBanRetrigger',
					'description' 	=> LAN_CRON_04_2 ."<br />". LAN_CRON_04_3,
					'available' 	=> e107::getPref('ban_retrigger')
				),
				4 => array(
					'name' 			=> LAN_CRON_05_1,
					'category'		=> 'backup',
					'function' 		=> 'dbBackup',
					'description' 	=> LAN_CRON_05_2 .' '.e_SYSTEM.'backups/'
				//	'available' 	=> e107::getPref('ban_retrigger')
				),
				5 => array(
					'name' 			=> LAN_CRON_06_1,
					'category'		=> 'user',
					'function' 		=> 'procBanRetrigger',
					'description' 	=> defset('LAN_CRON_06_2') ."<br />". defset('LAN_CRON_06_3'),
				//	'available' 	=> e107::getPref('ban_retrigger')
				),
				6 => array(
					'name' 			=> LAN_CRON_20_1,
					'category'		=> 'update',
					'function' 		=> 'checkCoreUpdate',
					'description' 	=> LAN_CRON_20_2 ."<br />". LAN_CRON_20_3,
				//	'available' 	=> e107::getPref('ban_retrigger')
				),
				
			);
			
			if(is_dir(e_BASE.".git"))
			{
				$cronDefaults['_system'][7] = array(
					'name' 			=> LAN_CRON_20_4,
					'category'		=> 'update',
					'function' 		=> 'gitrepo',
					'description' 	=> LAN_CRON_20_5."<br />".LAN_CRON_20_6."<br /><span class='label label-warning'>".LAN_WARNING."</span> ".LAN_CRON_20_8,
				//	'available' 	=> e107::getPref('ban_retrigger')
				);

			}


			if(is_dir(e_THEME.$pref['sitetheme']."/.git"))
			{
				$cronDefaults['_system'][8] = array(
					'name' 			=> LAN_CRON_65,
					'category'		=> 'update',
					'function' 		=> 'gitrepoTheme',
					'description' 	=> LAN_CRON_20_6."<br /><span class='label label-warning'>".LAN_WARNING."</span> ".LAN_CRON_20_8,
				//	'available' 	=> e107::getPref('ban_retrigger')
				);

			}
			
			
			
	
			if(!vartrue($_GET['action']) || $_GET['action'] == 'refresh')
			{

				$this->cronImport($cronDefaults);	// import Core Crons (if missing)
				$this->cronImport(e107::getAddonConfig('e_cron'));	// Import plugin Crons
				$this->cronImportLegacy(); // Import Legacy Cron Tab Settings	
			}

			$this->renderHelp();

		}
		
		

		/**
		 * Import Cron Settings into Database. 
		*/
		public function cronImport($new_cron = array())
		{
			if(empty($new_cron))
			{
				return null;
			}

			$tp = e107::getParser();

			foreach($new_cron as $class => $ecron)
			{
				foreach($ecron as $val)
				{
					$insert = array(
						'cron_id'			=> 0,
						'cron_name'			=> $val['name'],
						'cron_category'		=> $val['category'],
						'cron_description' 	=> $tp->toDB($val['description']),
						'cron_function'		=> $class."::".$val['function'],
						'cron_tab'			=> varset($val['tab'], '* * * * *'),
						'cron_active'		=> varset($val['active'], '0'),
					);	
					
					$this->cronInsert($insert);							
				}
			}	
		}
		
		
		
		/**
		 * Import Legacy e_cron_pref settings. 
		 */
		public function cronImportLegacy()
		{
			global $pref;
			
			$cronPref = e107::getPref('e_cron_pref');
			
			
			if(!is_array($cronPref))
			{
				return;
			}
									
			foreach($cronPref as $val)
			{
				$update = array(
					'cron_tab'		=> $val['tab'],
					'cron_active'	=> $val['active'],
					'cron_function' => $val['class']."::".$val['function'],
					'WHERE'			=> "cron_function = '".$val['class']."::".$val['function']."'"
				);	
				
				$this->cronUpdate($update);					
			}
			
			e107::getConfig()->remove('e_cron_pref')->save(); 
		}
		
		
		
		
		// Insert a Cron. 
		public function cronInsert($insert)
		{
			// print_a($insert);
			// return;
// 			
			$sql = e107::getDb();
			
			if(in_array($insert['cron_function'],$this->curCrons))
			{
				return;
			}

			$defs = $sql->getFieldDefs('cron');

			// Honour NOT NULL columns the legacy array insert auto-filled (e.g. cron_lastrun).
			if(isset($defs['_NOTNULL']) && is_array($defs['_NOTNULL']))
			{
				foreach($defs['_NOTNULL'] as $field => $default)
				{
					if(!isset($insert[$field]))
					{
						$insert[$field] = $default;
					}
				}
			}

			$result = $sql->createQueryBuilder()->insert('cron')
				->valuesTyped($insert)->execute();

			if($result === false)
			{
				e107::getMessage()->addDebug(LAN_CRON_6);
			}
			else
			{
				e107::getMessage()->add(LAN_CRON_8.": ".$insert['cron_function'], E_MESSAGE_INFO);
			}
		}
		
		
		
		/**
		 * Update cron timing - from legacy Pref. 
		 */
		public function cronUpdate($insert)
		{
			 // print_a($insert);
			 // return;
			
			$sql = e107::getDb();
			
			$cron_function = $insert['cron_function'];
			unset($insert['cron_function'], $insert['WHERE']);

			$fieldTypes = $sql->getFieldTypes('cron');

			$qb = $sql->createQueryBuilder()->update('cron');
			foreach($insert as $col => $val)
			{
				$type = isset($fieldTypes[$col]) ? $fieldTypes[$col] : (isset($fieldTypes['_DEFAULT']) ? $fieldTypes['_DEFAULT'] : 'string');
				$qb->setTyped($col, $val, $type);
			}

			if($qb->where('cron_function', $cron_function)->execute() === false)
			{
				e107::getMessage()->add(LAN_CRON_7, E_MESSAGE_ERROR);
			}
			else
			{
				e107::getMessage()->add(LAN_CRON_8.$cron_function, E_MESSAGE_INFO);
			}
		}
		
		
		
		
		
		// Process _POST before saving. 
		public function beforeUpdate($new_data, $old_data, $id)
		{

			$tab = [];
			foreach($new_data['tab'] as $t)
			{
				$tab[] = implode(",", $t);
			}

			$new_data['cron_tab'] = implode(" ", $tab);

			if(!preg_match('/^(?:\*|\d{1,2})(?:[ ,](?:\*|\d{1,2}))*$/', $new_data['cron_tab']))
			{
				e107::getMessage()->addError(LAN_CRON_SCHEDULE_REFUSED);
				return false;
			}

			e107::getMessage()->addDebug("Cron Tab: ".$new_data['cron_tab']);
			return $new_data;
		}
		
		
		function setCronPwd()
		{
			// 160 bits of CSPRNG output, in the same 40-hex shape the old
			// sha1(generateRandomString().time()) produced. The pattern
			// '*^*#.**^*' only ever yielded seven characters, because '^'
			// appends nothing once the (never supplied) seed is exhausted.
			$newpwd = e_random::hex(40);

			e107::getConfig()->set('e_cron_pwd', $newpwd)->save(false);

			return true;
	
		}
		
		
		
		function lastRefresh()
		{
			require_once(e_HANDLER.'cron_class.php');

			$mes = e107::getMessage();

			$run = cronScheduler::lastRun();
			$lastload = ($run === null) ? 0 : $run['time'];

			$ago = (time() - $lastload);

			$active = ($ago < 1200); // longer than 20 minutes, so lets assume it's inactive.
			$status = ($active) ? "<span class='label label-success'>".LAN_ENABLED."</span>" : "<span class='label label-danger'>".LAN_DISABLED."</span>";

			$mins = floor($ago / 60);
			$secs = $ago % 60;
			$lastRun = str_replace(array("[x]", "[y]"), array($mins, $secs), ($mins) ? LAN_CRON_9 : LAN_CRON_10);

			if($ago < 10000)
			{
				$detail = date('g:i A', $lastload);

				if($run['via'] === cronScheduler::VIA_HTTP)
				{
					$detail .= ', '.(($run['ip'] !== '') ? str_replace('[x]', $run['ip'], LAN_CRON_LASTRUN_HTTP_FROM) : LAN_CRON_LASTRUN_HTTP);
				}
				elseif($run['via'] === cronScheduler::VIA_CLI)
				{
					$detail .= ', '.LAN_CRON_LASTRUN_CLI;
				}

				$when = "<b>".$lastRun."</b> <small>(".$detail.")</small>";
			}
			else
			{
				$when = "<b>".LAN_NEVER."</b>";
			}

			$mes->setTitle(LAN_STATUS, E_MESSAGE_INFO);
			$mes->addInfo("<b>".LAN_STATUS.":</b> ".$status."<br />"
				."<b>".LAN_CRON_11.":</b> <span class='badge'>".$this->activeCrons."</span><br />"
				."<b>".LAN_CRON_12.":</b> ".$when);

			$notice = cronScheduler::refusalNotice();
			$refusal = $notice->toReport();
			$onSetup = (varset($_GET['action']) === 'setup');

			if($refusal !== null)
			{
				$warning = cronScheduler::refusalSummary($refusal);
				$warning .= ' '.str_replace('[x]', $this->setupLink($onSetup), LAN_CRON_REFUSED_COPY_AGAIN);
				$warning .= ' '.DismissRequest::link(Notices::CRON_REFUSED, e_SELF.'?mode=main&amp;action=list', defset('e_TOKEN'), LAN_DONT_SHOW_AGAIN);

				$mes->addWarning($warning);
			}

			if(!$active && $refusal === null && !$onSetup)
			{
				$mes->addWarning(str_replace('[x]', $this->setupLink(false), LAN_CRON_NEVER_REPORTED));
			}
		}

		/**
		 * @param bool $onSetup
		 *   True while the Setup tab is the one being read, so no link to it.
		 * @return string
		 */
		private function setupLink($onSetup)
		{
			if($onSetup)
			{
				return LAN_CRON_M_SETUP;
			}

			return "<a href='".e_SELF."?mode=main&action=setup'>".LAN_CRON_M_SETUP."</a>";
		}

		/**
		 * The Setup tab: what to give this server so that it calls cron.php every minute.
		 *
		 * @return string
		 */
		public function SetupPage()
		{
			require_once(e_HANDLER.'cron_class.php');

			$frm = e107::getForm();
			$tp  = e107::getParser();

			$env     = cronSetup::detectEnvironment();
			$options = cronSetup::options($env, e107::getPref('e_cron_pwd'));

			e107::css('inline', '.cron-setup-option{padding-top:15px}');

			$text = "<p>".$tp->toHTML(LAN_CRON_SETUP_INTRO, true)."</p>";
			$text .= $this->setupEnvironment($env);

			$tabs = array();
			$number = 0;

			foreach($options as $option)
			{
				$number++;
				$caption = $number.". ".$option['title'];

				if(!empty($option['recommended']))
				{
					$caption .= " <span class='label label-success'>".LAN_CRON_SETUP_RECOMMENDED."</span>";
				}

				$tabs[$option['id']] = array('caption' => $caption, 'text' => $this->setupOption($option, $env));
			}

			$text .= $frm->tabs($tabs);

			$text .= "<p>".$tp->toHTML(LAN_CRON_SETUP_REGENERATE_WARNING, true)."</p>";
			$text .= $frm->open('cron-token');
			$text .= $frm->admin_button('generate_pwd', 1, 'delete', LAN_CRON_61, array('confirm'=>LAN_CRON_SETUP_REGENERATE_WARNING));
			$text .= $frm->close();

			return $text;
		}

		/**
		 * @param array $env
		 * @return string
		 */
		private function setupEnvironment($env)
		{
			$panel = $this->panelName($env['panel']);
			$parts = array(($env['os'] === 'windows') ? 'Windows' : PHP_OS, 'PHP '.$env['php_version']);

			if($panel !== '')
			{
				$parts[] = $panel;
			}

			$text = "<p>".str_replace('[x]', implode(', ', $parts), LAN_CRON_SETUP_DETECTED_ENVIRONMENT);

			if(!empty($env['panel_url']))
			{
				$text .= " <a class='btn btn-default btn-sm' rel='external' target='_blank' href='".$env['panel_url']."'>".str_replace('[x]', $panel, LAN_CRON_SETUP_OPEN_PANEL)."</a>";
			}

			return $text."</p>";
		}

		/**
		 * @param string|null $panel
		 * @return string
		 *   Empty when no control panel was detected.
		 */
		private function panelName($panel)
		{
			if($panel === null)
			{
				return '';
			}

			$names = array('cpanel' => 'cPanel', 'directadmin' => 'DirectAdmin', 'plesk' => 'Plesk');

			return isset($names[$panel]) ? $names[$panel] : LAN_CRON_SETUP_CONTROL_PANEL;
		}

		/**
		 * @param array $option
		 *   One descriptor from {@see cronSetup::options()}.
		 * @param array $env
		 * @return string
		 */
		private function setupOption($option, $env)
		{
			$frm = e107::getForm();
			$tp  = e107::getParser();

			$commandLabel = ($env['os'] === 'windows') ? LAN_CRON_SETUP_WINDOWS_COMMAND_LABEL : LAN_CRON_SETUP_COMMAND_LABEL;
			$text = "<div class='cron-setup-option'><p>".$tp->toHTML($option['why'], true)."</p>";

			if(isset($option['status']))
			{
				$class = empty($env['cron_executable']) ? 'label-warning' : 'label-success';
				$text .= "<p><span class='label ".$class."'>".$option['status']."</span></p>";
			}

			if(isset($option['chmod']))
			{
				$text .= $frm->copyable($option['chmod']);
			}

			if(isset($option['url']))
			{
				$text .= $frm->copyable($option['url'], array('label' => LAN_CRON_SETUP_URL_LABEL));
			}

			if(isset($option['command']))
			{
				$text .= $frm->copyable($option['command'], array('label' => $commandLabel));
			}

			if(isset($option['crontab_line']))
			{
				$text .= $frm->copyable($option['crontab_line'], array('label' => LAN_CRON_SETUP_CRONTAB_LABEL));
			}

			if(isset($option['alt_command']))
			{
				$text .= $frm->copyable($option['alt_command'], array('label' => LAN_CRON_SETUP_WGET_LABEL));
			}

			if(isset($option['schtasks']))
			{
				$text .= $frm->copyable($option['schtasks'], array('label' => LAN_CRON_SETUP_SCHTASKS_LABEL));
			}

			if(!empty($option['notes']))
			{
				$text .= "<ul>";

				foreach($option['notes'] as $note)
				{
					$text .= "<li>".$tp->toHTML($note, true)."</li>";
				}

				$text .= "</ul>";
			}

			return $text."</div>";
		}

		function cronExecute($cron_id)
		{
			$sql = e107::getDb();
			$class_func = '';

			$row = $sql->createQueryBuilder()
				->select('cron_name', 'cron_function')->from('cron')
				->where('cron_id', (int) $cron_id)
				->fetchRow();
			if($row)
			{
				$class_func = $row['cron_function'];
				$cron_name = $row['cron_name'];
			}
			
			if(!$class_func)
			{
				return;
			}

			
			list($class_name, $method_name) = explode("::", $class_func);
			$mes = e107::getMessage();
			$tp = e107::getParser();

			require_once(e_HANDLER.'cron_class.php');

			if ($class_name != '_system')
			{
				require_once(e_PLUGIN.$class_name.'/e_cron.php');
			}

			$running = LAN_CRON_RUNNING.":<b>".$tp->attributeValue($cron_name)."</b>";
			$task = $this->cronTask($class_name.'_cron', $method_name);

			if ($task === null)
			{
				$mes->add($running, E_MESSAGE_ERROR);
				return;
			}

			$returned = cronScheduler::messageFromResult(call_user_func($task));

			if ($returned === null)
			{
				$mes->add($running, E_MESSAGE_SUCCESS);
				return;
			}

			$mes->add($running, E_MESSAGE_WARNING);
			$mes->add($tp->attributeValue($returned), E_MESSAGE_WARNING);
		}
		
		
		
		function cronExecuteMethod($class_name, $method_name, $return = 'boolean')
		{
			$task = $this->cronTask($class_name, $method_name);

			if ($task === null)
			{
				return FALSE;
			}

			$returned = call_user_func($task);

			return ($return == 'boolean') ? TRUE : $returned;
		}

		/**
		 * @param string $class_name
		 * @param string $method_name
		 * @return callable|null the task's method on a new instance of its class, or null when either is missing
		 */
		private function cronTask($class_name, $method_name)
		{
			$mes = e107::getMessage();

			if (!class_exists($class_name))
			{
				return null;
			}

			$obj = new $class_name;

			if (!method_exists($obj, $method_name))
			{
				$message = str_replace('[x]', $method_name."()", LAN_CRON_63);
				$mes->add(e107::getParser()->toHTML($message,true), E_MESSAGE_DEBUG);
				return null;
			}

			$message = str_replace('[x]', $class_name." : ".$method_name, LAN_CRON_62);
			$mes->add(e107::getParser()->toHTML($message,true), E_MESSAGE_DEBUG);

			return array($obj, $method_name);
		}

		function renderHelp()
		{
			return array('caption'=>LAN_HELP, 'text'=>e107::getParser()->toHTML(LAN_CRON_64, true));
		}
		
}

class cron_admin_form_ui extends e_admin_form_ui
{
	
	var $min_options = array(
						"*"																						 => LAN_CRON_30,
						"0,2,4,6,8,10,12,14,16,18,20,22,24,26,28,30,32,34,36,38,40,42,44,46,48,50,52,54,56,58"	 => LAN_CRON_31,
						"0,5,10,15,20,25,30,35,40,45,50,55"														 => LAN_CRON_32,
						"0,10,20,30,40,50"																		 => LAN_CRON_33,
						"0,15,30,45"																			 => LAN_CRON_34,
						"0,30"																					 => LAN_CRON_35
		);

	var	$hour_options = array(
						"*"								 => LAN_CRON_36,
						"0,2,4,6,8,10,12,14,16,18,20,22" => LAN_CRON_37,
						"0,3,6,9,12,15,18,21"			 => LAN_CRON_38,
						"0,6,12,18"						 => LAN_CRON_39
	);
	
	
	var $cronCategories = array(					
						'backup'	=> LAN_CRON_BACKUP,
						'content'	=> ADLAN_CL_3,
						'log'		=> LAN_CRON_LOGGING,
						'mail'		=> ADLAN_136,				
						'notify'	=> ADLAN_149, 
						'user'		=> LAN_USER,
						'plugin'	=> ADLAN_CL_7,
						'update'	=> LAN_UPDATE
	);
	
	/**
	 * Render cron_tab field
	 */
	function cron_tab($curVal,$mode)  
	{ 
		if($mode == 'read')
		{
			$sep = array();
			list($min, $hour, $day, $month, $weekday) = explode(" ", $curVal);
			$text = (isset($this->min_options[$min])) ? $this->min_options[$min] : LAN_CRON_50 ." ". $min;	// Minute(s)
			$text .= "<br />";
			$text .= (isset($this->hour_options[$hour])) ? $this->hour_options[$hour] : LAN_CRON_51 ." ". $hour;	// Hour(s)		
			$text .= "<br />";
			$text .= ($day != '*') ? LAN_CRON_52 ." ". $day : LAN_CRON_40;  // Day(s)
			$text .= "<br />";
			$text .= ($month != '*') ? LAN_CRON_53 ." ". eShims::strftime("%B", mktime(00, 00, 00, (int) $month, 1, 2000)) : LAN_CRON_41; // Month(s)
			$text .= "<br />";		 
			$text .= ($weekday != '*') ? LAN_CRON_54 ." ". eShims::strftime("%A", mktime(00, 00, 00, 5, (int) $weekday, 2000)) : LAN_CRON_42; // Weekday(s)
			
			
			return "<a class='e-tip' href=''>".defset('ADMIN_INFO_ICON')."</a>
			<div class='field-help'>".$text."</div>";

		}
		
		if($mode == 'write')
		{
			return $this->editTab($curVal);
		}
		
		if($mode == 'filter') // Custom Filter List 
		{		
			return;
		}
		
		if($mode == 'batch')
		{
			return;
		}
	}
	
	
	function cron_category($curVal,$mode)
	{
		if($mode == 'read')
		{
			return isset($this->cronCategories[$curVal]) ? 	$this->cronCategories[$curVal] : "";
		}
		
		if($mode == 'write')
		{
			return isset($this->cronCategories[$curVal]) ? 	$this->cronCategories[$curVal] : "";	
		}
		
		if($mode == 'filter')
		{
			return $this->cronCategories;	
		}
		if($mode == 'batch')
		{
			return;
		}
	}
	
	// Override the default Options field. 
	function options($parms, $value, $id, $attributes)
	{
		$att = $attributes;
		if($attributes['mode'] == 'read')
		{
			$func = $this->getController()->getFieldVar('cron_function');
		//
			if(substr($func,0,7) === '_system')
			{
				$att['readParms'] = array('disabled'=>'disabled');
			}

			$text = "<div class='btn-group pull-right float-right float-end'>";
			$text .= $this->renderValue('options',$value,$att,$id);
			$text .= $this->submit_image('cron_execute['.$id.']', 1, 'execute', LAN_RUN);
			$text .= "</div>";


			return $text;
		}
	}
	
	
	function editTab($curVal)
	{
		$sep = array();
		list($sep['minute'], $sep['hour'], $sep['day'], $sep['month'], $sep['weekday']) = explode(" ", $curVal);

		foreach ($sep as $key => $value)
		{
			if ($value == "")
			{
				$sep[$key] = "*";
			}
		}

		$minute = explode(",", $sep['minute']);
		$hour = explode(",", $sep['hour']);
		$day = explode(",", $sep['day']);
		$month = explode(",", $sep['month']);
		$weekday = explode(",", $sep['weekday']);

		

		$text = "
		<div class='d-grid d-md-flex gap-2'>
		<select class='form-select' style='height:140px' multiple='multiple' name='tab[minute][]'>
		\n";

		foreach ($this->min_options as $key => $val)
		{
			if ($sep['minute'] == $key)
			{
				$sel = "selected='selected'";
				$minute = array();
			}
			else
			{
				$sel = "";
			}
			
			$text .= "
			<option value='$key' $sel>".$val."</option>\n";
		}

		for ($i = 0; $i <= 59; $i++)
		{
			$sel = (in_array(strval($i), $minute)) ? "selected='selected'" : "";
			$text .= "
			<option value='$i' $sel>".$i."</option>\n";
		}
		
		$text .= "
		</select>
		<select class='form-select' style='height:140px' multiple='multiple' name='tab[hour][]'>
		\n";

		foreach ($this->hour_options as $key => $val)
		{
			if ($sep['hour'] == $key)
			{
			$sel = "selected='selected'";
			$hour = array();
			}
			else
			{
				$sel ="";
						}
						$text .= "<option value='$key' $sel>".$val."</option>\n";
					}

					for ($i = 0; $i <= 23; $i++)
					{
						$sel = (in_array(strval($i), $hour)) ? "selected='selected'" : "";
						$diz = mktime($i, 00, 00, 1, 1, 2000);
						$text .= "<option value='$i' $sel>".$i." - ".date("g A", $diz)."</option>\n";
					}
					$text .= "</select>
				
					<select class='form-select' style='height:140px' multiple='multiple' name='tab[day][]'>\n";

					$sel_day = ($day[0] == "*") ? "selected='selected'" : "";

					$text .= "<option value='*' {$sel_day}>".LAN_CRON_40."</option>\n"; // Every Day
					for ($i = 1; $i <= 31; $i++)
					{
						$sel = (in_array($i, $day)) ? "selected='selected'" : "";
						$text .= "<option value='$i' $sel>".$i."</option>\n";
					}
					$text .= "</select>
				
					<select class='form-select' style='height:140px' multiple='multiple' name='tab[month][]'>\n";

					$sel_month = ($month[0] == "*") ? "selected='selected'" : "";
					$text .= "<option value='*' $sel_month>".LAN_CRON_41."</option>\n"; // Every Month

					for ($i = 1; $i <= 12; $i++)
					{
						$sel = (in_array($i, $month)) ? "selected='selected'" : "";
						$diz = mktime(00, 00, 00, $i, 1, 2000);
						$text .= "<option value='$i' $sel>".eShims::strftime("%B", $diz)."</option>\n";
					}
					$text .= "</select>
				
					<select class='form-select' style='height:140px' multiple='multiple' name='tab[weekday][]'>\n";

					$sel_weekday = ($weekday[0] == "*") ? "selected='selected'" : "";
					$text .= "<option value='*' $sel_weekday>".LAN_CRON_42."</option>\n"; // Every Week Day.
				

					for ($i = 0; $i <= 6; $i++)
					{
						$sel = (in_array(strval($i), $weekday)) ? "selected='selected'" : "";
						$text .= "<option value='$i' $sel>".eShims::strftime("%A", mktime(00, 00, 00, 5, $i, 2000))."</option>\n";
					}
					$text .= "</select>
					</div>
				";
			
			return $text;
		
	}
	
	
	
	
}

new cron_admin();



$e_sub_cat = 'cron';

require_once('auth.php');

e107::getAdminUI()->runPage();
$frm = e107::getForm();
// $cron = new cron();

require_once(e_ADMIN.'footer.php');


