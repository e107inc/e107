<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Database\Schema\Index;
use e107\Database\SqlFragment;

/**
 *
 *	Update routines from older e107 versions to current.
 *
 *	Also links to plugin update routines.
 *
 *	2-stage process - routines identify whether update is required, and then execute as instructed.
 */

// [debug=8] shows the operations on major table update

require_once(__DIR__.'/../class2.php');
if (!getperms('0'))
{
	e107::redirect('admin');
	exit;
}
require_once(e_HANDLER.'db_table_admin_class.php');
e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_e107_update.php');
// Modified update routine - combines checking and update code into one block per function
//		- reduces code size typically 30%.
//		- keeping check and update code together should improve clarity/reduce mis-types etc


// @todo: how do we handle update of multi-language tables?

// If following line uncommented, enables a test routine
// define('TEST_UPDATE',TRUE);
$update_debug = TRUE;			// TRUE gives extra messages in places
//$update_debug = TRUE;			// TRUE gives extra messages in places
if (defined('TEST_UPDATE')) $update_debug = TRUE;


//if (!defined('LAN_UPDATE_8')) { define('LAN_UPDATE_8', ''); }
//if (!defined('LAN_UPDATE_9')) { define('LAN_UPDATE_9', ''); }


// Determine which installed plugins have an update file - save the path and the installed version in an array
$dbupdateplugs = array();		// Array of paths to installed plugins which have a checking routine
$dbupdatep = array();			// Array of plugin upgrade actions (similar to $dbupdate)
$dbupdate = array();			// Array of core upgrade actions

global $e107cache;
$e107info = [];
if(is_readable(e_ADMIN.'ver.php'))
{
  include(e_ADMIN.'ver.php');
}

$mes = e107::getMessage();

$dont_check_update = false;

if (!$dont_check_update)
{

	if($dbupdateplugs = e107::getConfig()->get('plug_installed'))
	{
		// Read in each update file - this will add an entry to the $dbupdatep array if a potential update exists
		foreach ($dbupdateplugs as $path => $ver)
		{
			if(!is_file(e_PLUGIN.$path."/plugin.xml")) 
			{		
				$fname = e_PLUGIN.$path.'/'.$path.'_update_check.php';  // DEPRECATED - left for BC only. 
				if (is_readable($fname))
				{
					try
					{
						include_once($fname);
					}
					catch(\Error $e)
					{
						$mes->addDebugStopped($fname, $e);
					}
				}
			}

			$fname = e_PLUGIN.$path.'/'.$path.'_setup.php';
			if (is_readable($fname))
			{
				$dbupdatep[$path] =  $path ; // ' 0.7.x forums '.LAN_UPDATE_9.' 0.8 forums';
				include_once($fname);
			} 
		}
	}


	// List of potential updates
	if (defined('TEST_UPDATE'))
	{
		$dbupdate['test_code'] = 'Test update routine';
	}

	// set 'master' to true to prevent other upgrades from running before it is complete.

	$LAN_UPDATE_4 = deftrue('LAN_UPDATE_4',"Update from [x] to [y]"); // in case language-pack hasn't been upgraded.
	$LAN_UPDATE_5 = deftrue('LAN_UPDATE_5', "Core database structure");

//	$dbupdate['218_to_219'] = array('master'=>false, 'title'=> e107::getParser()->lanVars($LAN_UPDATE_4, array('2.1.8','2.1.9')), 'message'=> null, 'hide_when_complete'=>true);

//	$dbupdate['217_to_218'] = array('master'=>false, 'title'=> e107::getParser()->lanVars($LAN_UPDATE_4, array('2.1.7','2.1.8')), 'message'=> null, 'hide_when_complete'=>true);
	$dbupdate['706_to_800'] = array('master'=>true, 'title'=> e107::getParser()->lanVars($LAN_UPDATE_4, array('1.x','2.0')), 'message'=> LAN_UPDATE_29, 'hide_when_complete'=>true);

	$dbupdate['20x_to_latest'] = array('master'=>true, 'title'=> e107::getParser()->lanVars($LAN_UPDATE_4, array('2.x', $e107info['e107_version'])), 'message'=> null, 'hide_when_complete'=>false);



	// always run these last.
	$dbupdate['core_database'] = array('master'=>false, 'title'=> $LAN_UPDATE_5);
	$dbupdate['core_prefs'] = array('master'=>true, 'title'=> LAN_UPDATE_13);						// Prefs check



//	$dbupdate['70x_to_706'] = LAN_UPDATE_8.' .70x '.LAN_UPDATE_9.' .706';
}		// End if (!$dont_check_update)



// New in v2.x  ------------------------------------------------

class e107Update
{
	var $core = array();
	var $updates = 0;
	var $disabled = 0;
	
	
	function __construct($core=null)
	{
		e107::getCache()->clear_sys();

		$mes = e107::getMessage();
		
		$this->core = $core;

		// CSRF: the core/plugin update routines below are state-changing and
		// write to the database, so a forged cross-site POST must not be able
		// to trigger them. Re-checking here turns what class2.php answers with a
		// bare die() into an error an admin can read, and catches a token that
		// expired between rendering the form and submitting it.
		if((varset($_POST['update_core']) && is_array($_POST['update_core']))
			|| (varset($_POST['update']) && is_array($_POST['update'])))
		{
			if(!e107::getSession()->check(false))
			{
				$mes->addError('Unauthorized access - invalid or missing security token.');
				$this->renderForm();
				return;
			}
		}

		if(varset($_POST['update_core']) && is_array($_POST['update_core']))
		{
			$func = key($_POST['update_core']);
			$this->updateCore($func);
		}
		
		if(varset($_POST['update']) && is_array($_POST['update'])) // Do plugin updates
		{ 
			$func = key($_POST['update']);
			$this->updatePlugin($func);
		}	

			//	$dbv =  e107::getSingleton('db_verify', e_HANDLER."db_verify_class.php");

	//	$dbv->clearCache();

		
		$this->renderForm();	
	}
	
	
	
	
	function updateCore($func='')
	{
		$mes = e107::getMessage();
		$tp = e107::getParser();
		$sql = e107::getDb();

			if(function_exists('update_'.$func)) // Legacy Method.
			{
				$installed = call_user_func("update_".$func);
				//?! (LAN_UPDATE == $_POST[$func])
				if(vartrue($_POST['update_core'][$func]) && !$installed)
				{
					if(function_exists("update_".$func))
					{
						// $message = LAN_UPDATE_7." ".$func;
						$message = $tp->lanVars(LAN_UPDATE_7, $this->core[$func]['title']);
						$error = call_user_func("update_".$func, "do");
						
						if($error != '')
						{
							$mes->add($message, E_MESSAGE_ERROR);
							$mes->add($error, E_MESSAGE_ERROR);
						}
						else
						{
							 $mes->add($message, E_MESSAGE_SUCCESS);
							 e107::getCache()->clear_sys('Update_core');
							 $search = ['[',']'];
							 $replace = ["<a class='alert-link' href='".e_ADMIN."fileinspector.php'>", "</a>"];
							 $fileInspectorMessage = LAN_UPDATE_58; // running file-inspector is recommended..
							 $mes->addInfo(str_replace($search,$replace, $fileInspectorMessage));
						}
					}
				}	
			}
			else 
			{
				$mes->addDebug("could not run 'update_".$func);
			}


		
	}
	
	
	
	function updatePlugin($path)
	{
		if(!e107::getPlug()->isDetected($path))
		{
			e107::getMessage()->addError(LAN_PLUGIN_FOLDER_NOT_FOUND);
			return;
		}

		e107::getPlugin()->install_plugin_xml($path, 'upgrade');
		// e107::getPlugin()->save_addon_prefs(); // Rebuild addon prefs.
		e107::getMessage()->reset(E_MESSAGE_INFO); 
		e107::getMessage()->addSuccess(LAN_UPDATED." : ".e107::getParser()->attributeValue($path));
		
	}
	
	
	
	function plugins()
	{
		if(!$list = e107::getPlugin()->updateRequired())
		{
			return false;
		}

		$frm = e107::getForm();

		$tp = e107::getParser();

		$text = "";

		uksort($list, "strnatcasecmp");

		foreach($list as $path=>$val)
		{
			$name = !empty($val['@attributes']['lan']) ? $tp->toHTML($val['@attributes']['lan'],false,'TITLE') : $val['@attributes']['name'];

			$text .= "<tr>
					<td>".$name."</td>
					<td>".$frm->admin_button('update['.$path.']', LAN_UPDATE, 'warning', '', 'disabled='.$this->disabled)."</td>
					</tr>";			
		}
		
		return $text;	
	}
	
	
	
	
	function core()
	{
		$frm = e107::getForm();
		$mes = e107::getMessage();
		$sql = e107::getDb();
		
		$text = "";

		
		
		foreach($this->core as $func => $data)
		{
			$text2 = '';

			if(function_exists("update_".$func))
			{

				if(call_user_func("update_".$func))
				{
					if(empty($data['hide_when_complete']))
					{
						$text2 .= "<td>".$data['title']."</td>";
						$text2 .= "<td>".defset('ADMIN_TRUE_ICON')."</td>";
					}
				}
				else
				{
					$text2 .= "<td>".$data['title']."</td>";

					if(vartrue($data['message']))
					{
						$mes->addInfo($data['message']);	
					}
					
					$this->updates ++;
					
					$text2 .= "<td>".$frm->admin_button('update_core['.$func.']', LAN_UPDATE, 'warning', '', "id=e-$func&disabled=".$this->disabled)."</td>";

					if($data['master'])
					{
						$this->disabled = 1;	
					}
				}

				if(!empty($text2))
				{
					$text .= "<tr>".$text2."</tr>\n";
				}

			}	
		}
		
		return $text;
	}
	
	
	
	function renderForm()
	{
		$ns = e107::getRender();
		$mes = e107::getMessage();

		if(!e_random::isAvailable())
		{
			$mes->addError(e_random::UNAVAILABLE);
		}

		$caption = LAN_UPDATE;
		$text = "
		<form method='post' action='".e_ADMIN."e107_update.php'>
			<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />
			<fieldset id='core-e107-update'>
			<legend>$caption</legend>
				<table class='table adminlist'>
					<colgroup>
						<col style='width: 60%' />
						<col style='width: 40%' />
					</colgroup>
					<thead>
						<tr>
							<th>".LAN_UPDATE_55."</th>
							<th class='last'>".LAN_UPDATE_2."</th>
						</tr>
					</thead>
					<tbody>
		";
	
		$text .= $this->core();
		$text .= $this->plugins();
	
		$text .= "
					</tbody>
				</table>
			</fieldset>
		</form>
			";
	
	
		$ns->tablerender(LAN_UPDATES,$mes->render() . $text);
	
	}
	

}

/**
 *	Master routine to call to check for updates
 */
function update_check()
{
	
	$ns = e107::getRender();
	$e107cache = e107::getCache();
	$sql = e107::getDb();
	$mes = e107::getMessage();

	global $dont_check_update, $e107info;
	global $dbupdate, $dbupdatep, $e107cache;

	$update_needed = FALSE;



	if ($dont_check_update === FALSE)
	{
		$skip = e107::getPref('db_updates');
		$version = varset($e107info['e107_version'], '');

		if(!is_array($skip) || e107::getPref('db_updates_version') !== $version || $version === '')
		{
			// A record of which checks have already passed belongs to the version
			// that produced it. Any other version may have given those routines
			// something to do again, so check the lot.
			$skip = array();
		}

		// Carry forward what earlier runs settled. Rebuilding this empty made the
		// preference alternate between the full list and nothing on every run,
		// rewriting the row each time and leaving it useless as the skip list it
		// is meant to be.
		$dbUpdatesPref = $skip;

		foreach($dbupdate as $func => $rmks) // See which core functions need update
		{

			if(!empty($skip[$func]) && (!deftrue('e_DEBUG') || E107_DBG_TIMEDETAILS)) // skip version checking when debug is off and check already done.
			{
				continue;
			}

			if(function_exists('update_' . $func))
			{

				e107::getDebug()->logTime('Check Core Update_' . $func . ' ');
				if(!call_user_func('update_' . $func, false))
				{
					$dbUpdatesPref[$func] = 0;
					$update_needed = true;
					break;
				}
				elseif(strpos($func, 'core_') !==0) // skip the pref and table check.
				{
					$dbUpdatesPref[$func] = 1;

				}
			}

		}

		// Not forced. Once the list settles there is nothing to write, and a check
		// that found nothing has no business rewriting site preferences at all.
		e107::getConfig()
			->set('db_updates', $dbUpdatesPref)
			->set('db_updates_version', $version)
			->save(false,false,false);


		// Now check plugins - XXX DEPRECATED 
		foreach($dbupdatep as $func => $rmks)
		{
			if(function_exists('update_' . $func))
			{
				//	$sql->db_Mark_Time('Check Core Update_'.$func.' ');
				if(!call_user_func('update_' . $func, false))
				{
					$update_needed = true;
					break;
				}
			}
		}

		// New in v2.x
		if(e107::getPlugin()->updateRequired('boolean'))
		{
			 $update_needed = TRUE;
		}


	//	$e107cache->set_sys('nq_admin_updatecheck', time().','.($update_needed ? '2,' : '1,').$e107info['e107_version'], TRUE);
	}
	else
	{
		$update_needed = ($dont_check_update == '2');
	}

	return $update_needed;
}

	
/**
 * Core preferences a site holds in a shape nothing can read back, and what to
 * store instead.
 *
 * update_core_prefs() otherwise only fills in keys a site is missing, so a value
 * that was poisoned when the site was installed is never repaired. sitecontacts
 * is the one that costs a site owner something: default_install.xml declared it
 * twice for years and the declaration that won was the string "sitecontactinfo".
 * uc_dropdown() preselects no option for a value that is not a userclass, and
 * prefs.php stores every field on the page whether or not the admin touched it,
 * so the next save of the preferences form writes e_UC_NOBODY and contact.php
 * then stops rendering the contact form at all.
 *
 * @param array $pref
 * @return array preference name => replacement value
 */
function get_unusable_core_prefs($pref)
{
	$repairs = array();

	if (!empty($pref['sitecontacts']) && !is_numeric($pref['sitecontacts']))
	{
		$repairs['sitecontacts'] = (string) e_UC_MAINADMIN;
	}

	return $repairs;
}


function update_core_prefs($type='')
{
	global $e107info; // $pref,  $pref must be kept as global 
	
	$pref = e107::getConfig('core', true, true)->getPref();
	$admin_log = e107::getLog();
	$do_save = FALSE;
	$should = get_default_prefs();

	$just_check = !($type == 'do');		// TRUE if we're just seeing if an update is needed

    $missing = [];

	foreach ($should as $k => $v)
	{
		if ($k && !array_key_exists($k,$pref))
		{
			$missing[$k] = $v;
		}
	}

	$repairs = get_unusable_core_prefs($pref);

	if ($just_check)
	{
		// Nothing is applied while only checking. Setting the defaults here would
		// leave them on the shared config object for whoever saves it next, and
		// update_check() saves it moments later, so the check used to quietly
		// apply itself and the UPDATE_03 record below never ran.
		if (!empty($missing) || !empty($repairs))
		{
			$message = '';

			if (!empty($missing))
			{
				$message .= '<br>Missing prefs: <ul><li>'.implode('</li><li>',array_keys($missing)).'</li></ul>';
			}

			if (!empty($repairs))
			{
				$message .= '<br>Unusable prefs: <ul><li>'.implode('</li><li>',array_keys($repairs)).'</li></ul>';
			}

			return update_needed($message);
		}

		return $just_check;
	}

	foreach (array_merge($missing, $repairs) as $k => $v)
	{
		e107::getConfig()->set($k,$v);
		$admin_log->logMessage($k.' => '.$v, E_MESSAGE_NODISPLAY, E_MESSAGE_INFO);
		$do_save = TRUE;
	}

	if ($do_save)
	{
		//save_prefs();
		e107::getConfig()->save(false,true);
		$admin_log->logMessage(LAN_UPDATE_14.' '.$e107info['e107_version'], E_MESSAGE_NODISPLAY, E_MESSAGE_INFO);
		$admin_log->flushMessages('UPDATE_03');
		//e107::getLog()->add('UPDATE_03',LAN_UPDATE_14.$e107info['e107_version'].'[!br!]'.implode(', ',$accum),E_LOG_INFORMATIVE,'');	// Log result of actual update
	}
	return $just_check;
}



if (defined('TEST_UPDATE'))
{
//--------------------------------------------
//	Test routine - to activate, define TEST_UPDATE
//--------------------------------------------
	function update_test_code($type='')
	{
		global $sql,$ns, $pref;
		// TRUE if we're just seeing whether an update is needed
		//--------------**************---------------
		// Add your test code in here
		//--------------**************---------------

		//--------------**************---------------
		// End of test code
		//--------------**************---------------
		return !($type == 'do');
	}
}  // End of test routine

// generic database structure update.
function update_core_database($type = '')
{
	$just_check = !($type == 'do');
//	require_once(e_HANDLER."db_verify_class.php");
//	$dbv = new db_verify;

	/** @var db_verify $dbv */
	$dbv =  e107::getSingleton('db_verify', e_HANDLER."db_verify_class.php");

	$log = e107::getLog();

	if($plugUpgradeReq = e107::getPlugin()->updateRequired())
	{
		$exclude =  array_keys($plugUpgradeReq); // search xxxxx_setup.php and check for 'upgrade_required()' == true.
		asort($exclude);
	}
	else
	{
		$exclude = false;
	}

	$dbv->compareAll($exclude); // core & plugins, but not plugins calling for an update with xxxxx_setup.php


	if($dbv->errors())
	{
		if ($just_check)
		{
			$mes = e107::getMessage();
		//	$mes->addDebug(print_a($dbv->errors,true));
			$log->addDebug(print_a($dbv->errors,true));
			$tables = implode(", ", array_keys($dbv->errors));
			return update_needed("Database Tables require updating: <b>".$tables."</b>");
		}

		$dbv->compileResults();
		$dbv->runFix(); // Fix entire core database structure and plugins too.


	}


	return $just_check;
}





	/**
	 * @param string $type
	 * @return bool true = no update required, and false if update required.
	 */



	/**
	 * @param string $type
	 * @return bool true = no update required, and false if update required.
	 */
	 function update_20x_to_latest($type='')
	{

		$sql = e107::getDb();
		$log = e107::getLog();
		$just_check = !($type == 'do');
		$pref = e107::getPref();

		$genericIndexes = array();
		if($sql->gen("SHOW INDEX FROM `".MPREFIX."generic`"))
		{
			while($row = $sql->fetch())
			{
				$genericIndexes[$row['Key_name']] = true;
			}
		}

		if(!isset($genericIndexes['gen_type_ip']) || !isset($genericIndexes['gen_type_ts']))
		{
			if($just_check)
			{
				return update_needed("The failed-login table is missing the indexes the auto-ban counter reads.");
			}

			if(!isset($genericIndexes['gen_type_ip']))
			{
				$sql->gen("ALTER TABLE `".MPREFIX."generic` ADD INDEX `gen_type_ip` (`gen_type`,`gen_ip`);");
			}
			if(!isset($genericIndexes['gen_type_ts']))
			{
				$sql->gen("ALTER TABLE `".MPREFIX."generic` ADD INDEX `gen_type_ts` (`gen_type`,`gen_datestamp`);");
			}
		}

		$banlistKey = array();
		$banlistKeyUnique = false;
		foreach($sql->schema()->getIndexes('banlist') as $part)
		{
			if($part['Key_name'] === 'banlist_ip')
			{
				$banlistKey[(int) $part['Seq_in_index']] = $part['Column_name'];
				$banlistKeyUnique = ((int) $part['Non_unique'] === 0);
			}
		}
		ksort($banlistKey);

		if(!$banlistKeyUnique || array_values($banlistKey) !== array('banlist_ip', 'banlist_bantype'))
		{
			if($just_check)
			{
				return update_needed("The ban list can hold the same entry twice, which lets parallel requests ban one address several times.");
			}

			$now = time();
			$duplicates = array();
			$groups = $sql->createQueryBuilder()->select('banlist_ip', 'banlist_bantype')->from('banlist')
				->groupBy(array('banlist_ip', 'banlist_bantype'))->havingCount('>', 1)
				->fetchAll();

			foreach($groups as $group)
			{
				$rows = $sql->createQueryBuilder()->select('banlist_id', 'banlist_banexpires')->from('banlist')
					->where('banlist_ip', $group['banlist_ip'])->where('banlist_bantype', (int) $group['banlist_bantype'])
					->orderBy('banlist_id')
					->fetchAll();

				$keep = (int) $rows[0]['banlist_id'];
				foreach($rows as $row)
				{
					if((int) $row['banlist_banexpires'] === 0 || (int) $row['banlist_banexpires'] > $now)
					{
						$keep = (int) $row['banlist_id'];
						break;
					}
				}

				foreach($rows as $row)
				{
					if((int) $row['banlist_id'] !== $keep)
					{
						$duplicates[] = (int) $row['banlist_id'];
					}
				}
			}

			foreach(array_chunk($duplicates, 500) as $chunk)
			{
				$sql->createQueryBuilder()->delete('banlist')->whereIn('banlist_id', $chunk)->execute();
			}

			$alter = $sql->schema()->table('banlist');
			if(!empty($banlistKey))
			{
				$alter->dropIndex('banlist_ip');
			}
			if($alter->addIndex(Index::unique('banlist_ip', array('banlist_ip', 'banlist_bantype')))->execute() === false)
			{
				e107::getMessage()->addError("The ban list could not be given its one-entry-per-address-and-type key, so this update is still due.");
			}

			if(!empty($duplicates))
			{
				e107::getIPHandler()->regenerateFiles();
				$log->addEvent(4, __FILE__, "UPDATE", 'LAN_UPDATE',
					"Removed ".count($duplicates)." duplicate ban list entries, keeping the first live entry of each address and type.", false, LOG_TO_ROLLING);
			}
		}

		if(empty($pref['ban_durations_login_default_applied']))
		{
			if(empty($pref['ban_durations'][eIPHandler::BAN_TYPE_LOGINS]))
			{
				if($just_check)
				{
					return update_needed("Failed-login bans never expire on this site.");
				}

				$durations = varset($pref['ban_durations'], array());
				foreach(banlistManager::getValidReasonList() as $banType)
				{
					if(!isset($durations[$banType])) { $durations[$banType] = 0; }
				}
				$durations[eIPHandler::BAN_TYPE_LOGINS] = 1;

				e107::getConfig()->set('ban_durations', $durations);
				e107::getLog()->addEvent(4, __FILE__, "UPDATE", 'LAN_UPDATE',
					"Failed-login bans were set to never expire; given a one-hour duration.", false, LOG_TO_ROLLING);
			}

			if(!$just_check)
			{
				e107::getConfig()->set('ban_durations_login_default_applied', 1)->save(false, true, false);
			}
		}

		if(!empty($pref['password_CHAP']))
		{
			if($just_check)
			{
				return update_needed("The login templates are still told to use CHAP, which is discontinued.");
			}

			e107::getConfig()->set('password_CHAP', 0)->save(false, true, false);
			e107::getLog()->addEvent(4, __FILE__, "UPDATE", 'LAN_UPDATE',
				"CHAP login is discontinued; password_CHAP reset to plaintext.", false, LOG_TO_ROLLING);
		}

		if(!isset($pref['admin_navbar_debug']))
		{
			if($just_check)
			{
				return update_needed("Upgrade to 2.4 required (install skin).");
			}

			e107::getConfig()->set('admin_navbar_debug',255)->save(false,true,false);

		}

		if(!$sql->createQueryBuilder()->select('media_cat_id')->from('core_media_cat')->where('media_cat_category', '_icon_svg')->setMaxResults(1)->fetchRow())
		{
			if($just_check)
			{
				return update_needed("Missing Media-category for SVG");
			}

			$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
				'media_cat_owner'    => '_icon',
				'media_cat_category' => '_icon_svg',
				'media_cat_title'    => 'Icons SVG',
				'media_cat_sef'      => '',
				'media_cat_diz'      => 'Available where icons are used in admin.',
				'media_cat_class'    => '253',
				'media_cat_image'    => '',
				'media_cat_order'    => '0',
			))->execute();

		}



		if(isset($pref['e_header_list']['social']))
		{
			if($just_check)
			{
				return update_needed("Social Plugin Needs to be refreshed. ");
			}
			
			e107::getPlugin()->refresh('social');
		}


		if(empty($pref['themecss'])) // FIX
		{
			if($just_check)
			{
				return update_needed("Theme CSS pref value is blank.");
			}

			e107::getConfig()->set('themecss','style.css')->save(false,true,false);
		}


		if(isset($pref['flood_protect']))
		{
			if ($just_check)
			{
		        return update_needed("Old flood protection pref needs to be removed.");
			}

			e107::getConfig()->remove('flood_protect')->save(false,true,false);
		}


		if(isset($pref['lan_global_list']))
		{
			if ($just_check)
			{
				return update_needed("The global language list is now derived, so its old pref needs to be removed.");
			}

			e107::getConfig()->remove('lan_global_list')->save(false,true,false);
		}


		$searchPref = e107::getConfig('search');
		$pluginToRefreshOnRemoval = array('news' => '', 'downloads' => '', 'pages' => 'page', 'users' => '');

		foreach($pluginToRefreshOnRemoval as $handler => $plugin)
		{
			if(!$searchPref->getPref('core_handlers/'.$handler))
			{
				continue;
			}

			if($just_check)
			{
				return update_needed('Core search handlers need to be updated.');
			}

			$searchPref->removePref('core_handlers/'.$handler)->save(false,true,false);

			if($plugin)
			{
				e107::getSingleton('e107plugin')->refresh($plugin);
			}
		}


		// Sealed tokens provision their own key on first use. Doing it here
		// means an upgraded site is never the one paying for that, and an
		// operator finds out now if the preference cannot be written.
		$tokenSecret = varset($pref[e_sealed_token::PREF_SECRET], '');

		if(!is_string($tokenSecret) || strlen($tokenSecret) !== e_sealed_token::SECRET_LENGTH || !ctype_xdigit($tokenSecret))
		{
			if ($just_check)
			{
				return update_needed("A sealed token secret needs to be generated.");
			}

			try
			{
				e_sealed_token::provision();
				$log->addDebug('Sealed token secret provisioned.');
			}
			catch(e_sealed_token_exception $e)
			{
				$log->addError($e->getMessage());
			}
		}


		// The CAPTCHA policy preferences have to exist before the preferences
		// page can change them: its generic loop uses e_pref::update(), which
		// silently does nothing for a key the site does not already hold. A
		// fresh install gets them from default_install.xml, an upgraded one
		// from here, and both are seeded with the values secure_image would
		// have assumed anyway, so seeding changes no behaviour.
		$captchaDefaults = array(
			secure_image::PREF_CAPTCHA_TTL       => secure_image::DEFAULT_TTL,
			secure_image::PREF_CAPTCHA_VERIFY_IP => 1,
		);

		$captchaMissing = array();

		foreach($captchaDefaults as $captchaKey => $captchaValue)
		{
			if(!isset($pref[$captchaKey]))
			{
				$captchaMissing[$captchaKey] = $captchaValue;
			}
		}

		if(!empty($captchaMissing))
		{
			if ($just_check)
			{
				return update_needed("The CAPTCHA preferences need to be added.");
			}

			$captchaConfig = e107::getConfig();

			foreach($captchaMissing as $captchaKey => $captchaValue)
			{
				$captchaConfig->set($captchaKey, $captchaValue);
			}

			$captchaConfig->save(false, false, false);
			$log->addDebug('CAPTCHA preferences added.');
		}


		// Live session rows still keyed by the raw session id.
		require_once(e_HANDLER.'session_handler.php');

		$sessionHashed = 0;
		$sessionRemoved = 0;
		$sessionSeen = 0;
		$sessionSkipped = 0;

		while($sessionLegacy = $sql->createQueryBuilder()
			->select('session_id')->from('session')
			->whereNotLike('session_id', e_session_db::KEY_ALGO.'$%')
			->where('session_expires', '>', time())
			->orderBy('session_id')
			->setFirstResult($sessionSkipped)
			->setMaxResults($just_check ? 1 : 200)
			->fetchAll())
		{
			if($just_check)
			{
				return update_needed('Stored session ids need to be hashed.');
			}

			foreach($sessionLegacy as $sessionRow)
			{
				$sessionSeen++;
				$sessionKey = e_session_db::storageKey($sessionRow['session_id']);

				$sql->createQueryBuilder()->delete('session')
					->where('session_id', $sessionKey)
					->where('session_expires', '<=', time())
					->execute();

				if($sql->createQueryBuilder()->update('session')
					->set('session_id', $sessionKey)
					->where('session_id', $sessionRow['session_id'])
					->execute())
				{
					$sessionHashed++;
				}
				elseif($sql->createQueryBuilder()->delete('session')
					->where('session_id', $sessionRow['session_id'])
					->execute())
				{
					$sessionRemoved++;
				}
				else
				{
					$sessionSkipped++;
				}
			}
		}

		if($sessionSeen)
		{
			$log->addDebug('Stored session ids hashed: '.$sessionHashed.', removed as unmovable: '.$sessionRemoved.', of '.$sessionSeen);
		}


		// User is marked as not installed.
		if($sql->createQueryBuilder()->select('plugin_id')->from('plugin')->where('plugin_path', 'user')->where('plugin_installflag', '!=', 1)->setMaxResults(1)->fetchRow())
		{
			if($just_check)
			{
				return update_needed("Plugin table 'user' value needs to be reset.");
			}

			$sql->createQueryBuilder()->delete('plugin')->where('plugin_path', 'user')->execute();

			//e107::getPlug()->clearCache();
		}


		// Make sure, that the pref "post_script" contains one of the allowed userclasses
		// Close possible security hole
		if (!array_key_exists(e107::getPref('post_script'), e107::getUserClass()->uc_required_class_list('nobody,admin,main,classes,no-excludes', true)))
		{
			if ($just_check)
			{
				return update_needed("Pref 'Class which can post < script > and similar tags' contains an invalid value"); // NO LAN.
			}
			else
			{
				e107::getConfig()->setPref('post_script', 255)->save(false, true);
			}
		}


		// Accounts holding a class no account may hold, stored before such classes were refused.
		$userClass = e107::getUserClass();
		$heldByNobody = array();

		foreach(range(e_UC_SPECIAL_BASE, e_UC_SPECIAL_END) as $classId)
		{
			if(!$userClass->takesMembers($classId))
			{
				$heldByNobody[] = $classId;
			}
		}

		$classHoldersCleared = 0;
		$classHoldersSkipped = 0;

		do
		{
			$holderQuery = $sql->createQueryBuilder();
			$classHolders = $holderQuery->select('user_id', 'user_class')->from('user')
				->where($holderQuery->expr()->regexp('user_class', '(^|,)('.implode('|', $heldByNobody).')(,|$)'))
				->orderBy('user_id')
				->setFirstResult($classHoldersSkipped)
				->setMaxResults($just_check ? 1 : 200)
				->fetchAll();

			if($classHolders && $just_check)
			{
				return update_needed('Some accounts hold a user class that no account may hold.');
			}

			foreach($classHolders as $classHolder)
			{
				if($sql->createQueryBuilder()->update('user')
					->set('user_class', $userClass->classesTakingMembers($classHolder['user_class']))
					->where('user_id', (int) $classHolder['user_id'])
					->where('user_class', $classHolder['user_class'])
					->execute())
				{
					$classHoldersCleared++;
				}
				else
				{
					$classHoldersSkipped++;
				}
			}
		}
		while($classHolders);

		if($classHoldersCleared)
		{
			$log->addDebug('Accounts no longer holding a class no account may hold: '.$classHoldersCleared);
		}


		// add common video and audio media categories if missing.
		$count = $sql->createQueryBuilder()->from('core_media_cat')->where('media_cat_category', '_common_video')->count();

		if(!$count)
		{
			if ($just_check) return update_needed('Media-Manager is missing the video and audio categories and needs to be updated.');

			$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
				'media_cat_owner'    => '_common',
				'media_cat_category' => '_common_video',
				'media_cat_title'    => '(Common Videos)',
				'media_cat_sef'      => '',
				'media_cat_diz'      => 'Media in this category will be available in all areas of admin. ',
				'media_cat_class'    => 253,
				'media_cat_image'    => '',
				'media_cat_order'    => 0,
			))->execute();
			$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
				'media_cat_owner'    => '_common',
				'media_cat_category' => '_common_audio',
				'media_cat_title'    => '(Common Audio)',
				'media_cat_sef'      => '',
				'media_cat_diz'      => 'Media in this category will be available in all areas of admin. ',
				'media_cat_class'    => 253,
				'media_cat_image'    => '',
				'media_cat_order'    => 0,
			))->execute();
		}






		return $just_check;





	}


//--------------------------------------------
//	Upgrade later versions of 0.7.x to 0.8
//--------------------------------------------
function update_706_to_800($type='')
{

	global $pref, $e107info;
	global $sysprefs, $eArrayStorage;

	//$mes = new messageLog;		// Combined logging and message displaying handler
	//$mes = e107::getMessage();
	$log 	= e107::getLog();		// Used for combined logging and message displaying
	$sql 	= e107::getDb();
	$sql2 	= e107::getDb('sql2');
	$tp 	= e107::getParser();
	$ns 	= e107::getRender();

	e107::getCache()->clearAll('db');
	e107::getCache()->clear_sys('Config');

	e107::getMessage()->setUnique();

	// List of unwanted $pref values which can go
	$obs_prefs = array('frontpage_type','rss_feeds', 'log_lvcount', 'zone', 'upload_allowedfiletype', 'real', 'forum_user_customtitle',
						'utf-compatmode','frontpage_method','standards_mode','image_owner','im_quality', 'signup_option_timezone',
						'modules', 'plug_sc', 'plug_bb', 'plug_status', 'plug_latest', 'subnews_hide_news', 'upload_storagetype',
						'signup_remote_emailcheck', 'jwt_secret'

				);

	// List of DB tables not required (includes a few from 0.6xx)
	$obs_tables = array('flood',  'stat_info', 'stat_counter', 'stat_last',  'preset', 'tinymce');


	// List of DB tables newly required  (defined in core_sql.php) (The existing dblog table gets renamed)
	// No Longer required. - automatically checked against core_sql.php. 
//	$new_tables = array('audit_log', 'dblog', 'news_rewrite', 'core_media', 'core_media_cat','cron', 'mail_recipients', 'mail_content');

	// List of core prefs that need to be converted from serialized to e107ArrayStorage.
	$serialized_prefs = array("'emote'", "'menu_pref'", "'search_prefs'", "'emote_default'", "'pm_prefs'");








	$do_save = TRUE;


	// List of changed menu locations.
	$changeMenuPaths = array(
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'sitebutton_menu'),
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'compliance_menu'),
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'powered_by_menu'),
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'sitebutton_menu'),
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'counter_menu'),
		array('oldpath'	=> 'siteinfo_menu',		'newpath' => 'siteinfo',	'menu' => 'latestnews_menu'),
		array('oldpath'	=> 'compliance_menu',	'newpath' => 'siteinfo',	'menu' => 'compliance_menu'),
		array('oldpath'	=> 'powered_by_menu',	'newpath' => 'siteinfo',	'menu' => 'powered_by_menu'),
		array('oldpath'	=> 'sitebutton_menu',	'newpath' => 'siteinfo',	'menu' => 'sitebutton_menu'),
		array('oldpath'	=> 'counter_menu',		'newpath' => 'siteinfo',	'menu' => 'counter_menu'),
		array('oldpath'	=> 'usertheme_menu',	'newpath' => 'user',		'menu' => 'usertheme_menu'),
		array('oldpath'	=> 'userlanguage_menu',	'newpath' => 'user',		'menu' => 'userlanguage_menu'),
		array('oldpath'	=> 'lastseen_menu',		'newpath' => 'online',		'menu' => 'lastseen_menu'),
		array('oldpath'	=> 'other_news_menu',	'newpath' => 'news',		'menu' => 'other_news_menu'),
		array('oldpath'	=> 'other_news_menu',	'newpath' => 'news',		'menu' => 'other_news2_menu'),
		array('oldpath'	=> 'user_menu',			'newpath' => 'user',		'menu' => 'usertheme_menu'),
		array('oldpath'	=> 'user_menu',			'newpath' => 'user',		'menu' => 'userlanguage_menu'),
		array('oldpath'	=> 'poll_menu',			'newpath' => 'poll',		'menu' => 'poll_menu'),
		array('oldpath'	=> 'banner_menu',		'newpath' => 'banner',		'menu' => 'banner_menu'),
		array('oldpath'	=> 'online_menu',		'newpath' => 'online',		'menu' => 'online_menu'),
	);


	// List of DB tables (key) and field (value) which need changing to accommodate IPV6 addresses
	$ip_upgrade = array('download_requests' => 'download_request_ip',
						'submitnews' 		=> 'submitnews_ip',
						'tmp' 				=> 'tmp_ip',
						'chatbox' 			=> 'cb_ip'
						);

	$db_parser = new db_table_admin;				// Class to read table defs and process them
	$do_save = FALSE;								// Set TRUE to update prefs when update complete
	$updateMessages = array();						// Used to log actions for the admin log - TODO: will go once all converted to new class

	$just_check = !(($type == 'do'));		// TRUE if we're just seeing whether an update is needed

//	if (!$just_check)
//	{
	//	foreach(vartrue($setCorePrefs) as $k=>$v)
	//	{
	//		$pref[$k] = $v;
	//	}
//	}

	if (!$just_check)
	{
		$log->logMessage(LAN_UPDATE_14.' '.$e107info['e107_version'], E_MESSAGE_NODISPLAY);
	}




	if($pref['admintheme'] == 'bootstrap')//TODO Force an admin theme update or not?
	{
		if ($just_check) return update_needed('pref: Admin theme upgrade to bootstrap3 ');

		$pref['admintheme'] = 'bootstrap3';
		$pref['admincss']    = 'css/bootstrap-dark.min.css';

		$do_save = true;
	}
	
	// convert all serialized core prefs to e107 ArrayStorage;
	$serialz_names = array_map(static function($v){ return trim($v, "'"); }, $serialized_prefs);
	$serialz_qb = $sql->createQueryBuilder();
	$serialz_rows = $serialz_qb->select('*')->from('core')
		->where($serialz_qb->raw("SUBSTRING(e107_value,1,5) != ".$serialz_qb->createNamedParameter('array')))
		->where('e107_value', '!=', '')
		->whereIn('e107_name', $serialz_names)
		->fetchAll();
	if($serialz_rows)
	{
		if($just_check) return update_needed('Convert serialized core prefs');
		foreach ($serialz_rows as $row)
		{

			$status = e107::getDb('sql2')->createQueryBuilder()->update('core')
				->set('e107_value', convert_serialized($row['e107_value']))
				->where('e107_name', $row['e107_name'])->execute() ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;

			$log->addDebug(LAN_UPDATE_22.' '.$row['e107_name'].": ". $status);
		}
	}


	if($sql->createQueryBuilder()->select('*')->from('core')->where('e107_name', 'pm_prefs')->setMaxResults(1)->fetchRow())
	{
		if ($just_check) return update_needed('Rename the pm prefs');
		$sql->createQueryBuilder()->update('core')->set('e107_name', 'plugin_pm')->where('e107_name', 'pm_prefs')->execute();
	}
	
	
	//@TODO de-serialize the user_prefs also. 
	
	
	// Banlist
	
	if(!$sql->field('banlist','banlist_id'))
	{
		if ($just_check) return update_needed('Banlist table requires updating.');	
		// Two changes, one per ALTER as before: drop the old PRIMARY KEY, then add
		// the new auto-increment id. The schema builder owns the table identifier;
		// the second clause keeps its exact text via addRaw(), as an inline PRIMARY
		// KEY at the FIRST position is outside the structured verbs.
		$sql->schema()->dropPrimaryKey('banlist');
		$sql->schema()->table('banlist')
			->addRaw(SqlFragment::raw("ADD `banlist_id` INT( 11 ) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST"))
			->execute();
	}
	
	
	
	


	// Move the maximum online counts from menu prefs to a separate pref - 'history'
	e107::getCache()->clear_sys('Config');
	$menuConfig = e107::getConfig('menu',true,true); 
	
	if ($menuConfig->get('most_members_online') || $menuConfig->get('most_guests_online') || $menuConfig->get('most_online_datestamp'))
	{
		$status = E_MESSAGE_DEBUG;
		if ($just_check) return update_needed('Move online counts from menupref');
		$newPrefs = e107::getConfig('history');
		foreach (array('most_members_online', 'most_guests_online', 'most_online_datestamp') as $v)
		{
			if (FALSE === $newPrefs->get($v, FALSE))
			{
				if (FALSE !== $menuConfig->get($v, FALSE))
				{
					$newPrefs->set($v,$menuConfig->get($v));
				}
				else
				{
					$newPrefs->set($v, 0);
				}
			}
			$menuConfig->remove($v);
		}
		$result = $newPrefs->save(false, true, false);
		if ($result === TRUE)
		{
			$resultMessage = 'Historic member counts updated';
			$result = $menuConfig->save(false, true, false); // Only re-save if successul. 	
		}
		elseif ($result === FALSE)
		{
			$resultMessage = 'moving historic member counts';
			$status = E_MESSAGE_ERROR;
		}
		else
		{	// No change
			$resultMessage = 'Historic member counts already updated';
			$status = E_MESSAGE_INFO;
		}
		// $result = $menuConfig->save(false, true, false);	// Save updated menuprefs - without the counts - don't delete them if it fails. 
		//$updateMessages[] = $statusTexts[$status].': '.$resultMessage;		// Admin log message
		$log->logMessage($resultMessage,$status);									// User message
	}

	 

	// ++++++++ Modify Menu Paths +++++++. 
	if(varset($changeMenuPaths))
	{		
		foreach($changeMenuPaths as $val)
		{
			$oldpath = $val['oldpath'];
			if($sql->createQueryBuilder()->select('menu_path')->from('menus')
				->where('menu_name', $val['menu'])
				->where(function($q) use ($oldpath) {
					$q->where('menu_path', $oldpath)->orWhere('menu_path', $oldpath.'/');
				})
				->setMaxResults(1)->fetchRow())
			{
				if ($just_check) return update_needed('Menu path changed required:  '.$val['menu'].' ');
				$status = $sql->createQueryBuilder()->update('menus')
					->set('menu_path', $val['newpath'].'/')
					->where('menu_name', $val['menu'])
					->where(function($q) use ($oldpath) {
						$q->where('menu_path', $oldpath)->orWhere('menu_path', $oldpath.'/');
					})
					->execute() ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
				$log->logMessage(LAN_UPDATE_23.' <b>'.$val['menu'].'</b> : '.$val['oldpath'].' => '.$val['newpath'], $status); // LAN_UPDATE_25;
				// catch_error($sql);
			}
		}
	}

	// Leave this one here.. just in case.. 
	//delete record for online_extended_menu (now only using one online menu)
	$onlineExtRow = $sql->createQueryBuilder()->select('*')->from('menus')
		->where('menu_path', 'online_extended_menu')->orWhere('menu_path', 'online_extended_menu/')
		->fetchRow();
	if($onlineExtRow)
	{
		if ($just_check) return update_needed("The Menu table needs to have some paths corrected in its data.");

		$row = $onlineExtRow;

		//if online_extended is activated, we need to activate the new 'online' menu, and delete this record
		if($row['menu_location']!=0)
		{
			$status = $sql->createQueryBuilder()->update('menus')
				->set('menu_name', 'online_menu')->set('menu_path', 'online/')
				->where('menu_path', 'online_extended_menu')->orWhere('menu_path', 'online_extended_menu/')
				->execute() ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
			$log->logMessage(LAN_UPDATE_23." <b>online_menu</b> : online/", $status);
		}
		else
		{	//else if the menu is not active
			//we need to delete the online_extended menu row, and change the online_menu to online
			$sql->createQueryBuilder()->delete('menus')
				->where('menu_path', 'online_extended_menu')->orWhere('menu_path', 'online_extended_menu/')
				->execute();
			$log->logMessage(LAN_UPDATE_23, E_MESSAGE_DEBUG);
		}
		catch_error($sql);
	}

	//change menu_path for online_menu (if it still exists)
	if($sql->createQueryBuilder()->select('menu_path')->from('menus')
		->where('menu_path', 'online_menu')->orWhere('menu_path', 'online_menu/')
		->fetchRow())
	{
		if ($just_check) return update_needed('change menu_path for online menu');

		$status = $sql->createQueryBuilder()->update('menus')
			->set('menu_path', 'online/')
			->where('menu_path', 'online_menu')->orWhere('menu_path', 'online_menu/')
			->execute() ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
		$log->logMessage(LAN_UPDATE_23." <b>online_menu</b> : online/", $status);
		catch_error($sql);
	}

	if (!$just_check)
	{	
		// Alert Admin to delete deprecated menu folders. 
		$chgPath = array();
		foreach($changeMenuPaths as $cgpArray)
		{
			if(is_dir(e_PLUGIN.$cgpArray['oldpath']))
			{
				if(!in_array($cgpArray['oldpath'],$chgPath))
				{
					$chgPath[] = $cgpArray['oldpath'];	
				}
			}
		}

		if(count($chgPath))
		{
			$log->addWarning(LAN_UPDATE_57.' ');
			array_unique($chgPath);
			asort($chgPath);
			foreach($chgPath as $cgp)
			{
				$log->addWarning(e_PLUGIN_ABS."<b>".$cgp."</b>");			
			}	
		}
		
	}

	

//---------------------------------------------------------
//			Comments - split user field
//---------------------------------------------------------
	if($sql->db_Field('comments','comment_author'))
	{
		if ($just_check) return update_needed('Comment table author field update');

		// Add the two replacement columns in one ALTER via the schema builder; the
		// type fragments keep their exact legacy text as vouched fragments.
		if ((!$sql->db_Field('comments','comment_author_id'))		// Check to see whether new fields already added - maybe data copy failed part way through
			&& (!$sql->schema()->table('comments')
				->addColumn('comment_author_id', SqlFragment::raw("int(10) unsigned NOT NULL default '0'"), 'comment_author')
				->addColumn('comment_author_name', SqlFragment::raw("varchar(100) NOT NULL default ''"), 'comment_author_id')
				->execute()))
		{
			// Flag error
			// $commentMessage = LAN_UPDAXXTE_34;
			$log->logMessage(LAN_UPDATE_21." comments", E_MESSAGE_ERROR);
		}
		else
		{
			if (FALSE === $sql->createQueryBuilder()->update('comments')
				->setExpression('comment_author_id', SqlFragment::raw("SUBSTRING_INDEX(`comment_author`,'.',1)"))
				->setExpression('comment_author_name', SqlFragment::raw("SUBSTRING(`comment_author` FROM POSITION('.' IN `comment_author`)+1)"))
				->execute())
			{
				// Flag error
				$log->logMessage(LAN_UPDATE_21.' comments', E_MESSAGE_ERROR);
			}
			else
			{	// Delete superceded field - comment_author
				if (!$sql->schema()->dropColumn('comments', 'comment_author'))
				{
					// Flag error
					$log->logMessage(LAN_UPDATE_24.' comments - comment_author', E_MESSAGE_ERROR);
				}
			}
		}

		$log->logMessage(LAN_UPDATE_21.' comments', E_MESSAGE_DEBUG);
	}

	 

	if (!isset($pref['frontpage_force'])) // Just set basic options; no real method of converting the existing
	{	
		if ($just_check) return update_needed('Change front page prefs');
		$pref['frontpage_force'] = array(e_UC_PUBLIC => '');
		
		$fpdef = vartrue($pref['frontpage']['all']) == 'index.php' ? 'index.php' : 'news.php';
		
		$pref['frontpage'] = array(e_UC_PUBLIC => $fpdef);
		// $_pdateMessages[] = LAN_UPDATE_38; //FIXME
		$log->logMessage(LAN_UPDATE_20." frontpage",E_MESSAGE_DEBUG);

		e107::getConfig()->add('frontpage_force', $pref['frontpage_force']);
		e107::getConfig()->add('frontpage', $pref['frontpage']);
		unset($pref['frontpage_force'], $pref['frontpage']);
		$do_save = TRUE;
	}

	// Check need for user timezone before we delete the field
//	if (vartrue($pref['signup_option_timezone']))
	{
		if ($sql->field('user', 'user_timezone')===true && $sql->field('user_extended','user_timezone')===false)
		{
			if ($just_check) return update_needed('Move user timezone info');
			if (!copy_user_timezone())
			{  // Error doing the transfer
				//$updateMessages[] = LAN_UPDATE_42; 
				$log->logMessage(LAN_UPDATE_42, E_MESSAGE_ERROR);
				return FALSE;
			}
			//$updateMessages[] = LAN_UPDATE_41;
			$log->logMessage(LAN_UPDATE_41, E_MESSAGE_DEBUG);
		}
	}


	// Tables defined in core_sql.php to be RENAMED. 
	
	
	// Next bit will be needed only by the brave souls who used an early CVS - probably delete before release
	if ($sql->isTable('rl_history') && !$sql->isTable('dblog'))
	{
		if ($just_check) return update_needed('Rename rl_history to dblog');
		$sql->schema()->renameTable('rl_history', 'dblog');
		//$updateMessages[] = LAN_UPDATE_44; 
		$log->logMessage(LAN_UPDATE_44, E_MESSAGE_DEBUG);
		catch_error($sql);
	}	
	
	
	
	//---------------------------------
	if ($sql->isTable('dblog') && !$sql->isTable('admin_log'))
	{
		if ($just_check) return update_needed('Rename dblog to admin_log');
		$sql->schema()->renameTable('dblog', 'admin_log');
		catch_error($sql);
		//$updateMessages[] = LAN_UPDATE_43; 
		$log->logMessage(LAN_UPDATE_43, E_MESSAGE_DEBUG);
	}


	if($sql->isTable('forum_t') && $sql->isEmpty('forum') && $sql->isEmpty('forum_t'))
	{
		if ($just_check) return update_needed('Empty forum tables need to be removed.');
		$obs_tables[] = 'forum_t';
		$obs_tables[] = 'forum';

	}
	  

	// Obsolete tables (list at top)
	$sql->mySQLtableList = false; // clear the cached table list. 
	foreach ($obs_tables as $ot)
	{
		if ($sql->isTable($ot))
		{
			if ($just_check) return update_needed("Delete table: ".$ot);
			
			$status = $sql->dropTable($ot) ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
			$log->logMessage(LAN_UPDATE_25.' '.$ot, $status);
		}
	}

	
	// Tables where IP address field needs updating to accommodate IPV6
	// Set to varchar(45) - just in case something uses the IPV4 subnet (see http://en.wikipedia.org/wiki/IPV6#Notation)
	foreach ($ip_upgrade as $t => $f)
	{
	  if ($sql->isTable($t))
	  {		// Check for table - might add some core plugin tables in here
	    if ($field_info = ($sql->db_Field($t, $f, '', TRUE)))
	    {
		  if (strtolower($field_info['Type']) != 'varchar(45)')
		  {
            if ($just_check) return update_needed('Update IP address field '.$f.' in table '.$t);
			if($sql->quoteIdentifier($t) === false || $sql->quoteIdentifier($f) === false)
			{
				$log->logMessage(LAN_UPDATE_26.' '.$t.' - '.$f, E_MESSAGE_ERROR);
			}
			else
			{
				// The schema builder validates the dynamic table and column
				// identifiers fail-closed; the VARCHAR(45) type keeps its exact text.
				$status = $sql->schema()->modifyColumn($t, $f, SqlFragment::raw("VARCHAR(45) NOT NULL DEFAULT ''")) ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
				$log->logMessage(LAN_UPDATE_26.' '.$t.' - '.$f, $status);
			}
			// catch_error($sql);
		  }
	    }
	//    else
	//	{
			// Got a strange error here
	//	}
	  }
	}







	// Obsolete prefs (list at top)
	// Intentionally do this last - we may check some of them during the update
	$accum = array();
	foreach ($obs_prefs as $p)
	{
	  if (isset($pref[$p]))
	  {
	    if ($just_check) return update_needed('Remove obsolete prefs');
		unset($pref[$p]);
		e107::getConfig()->remove($p);
		$do_save = true;
		$log->addDebug('Removed obsolete pref: '.$p);
	//	$accum[] = $p;
	  }
	}





	/* -------------- Upgrade Entire Table Structure - Multi-Language Supported ----------------- */
	// ONLY ever add fields, never deletes. 
	
//	require_once(e_HANDLER."db_verify_class.php");
//	$dbv = new db_verify;
	$dbv = e107::getSingleton('db_verify', e_HANDLER."db_verify_class.php");
	
	if($plugUpgradeReq = e107::getPlugin()->updateRequired())
	{
		$exclude =  array_keys($plugUpgradeReq); // search xxxxx_setup.php and check for 'upgrade_required()' == true. 
		asort($exclude);
	}
	else 
	{
		$exclude = false;	
	}
	
	$dbv->compareAll($exclude); // core & plugins, but not plugins calling for an update with xxxxx_setup.php 	
	
	if(count($dbv->errors))
	{
		if ($just_check)
		{
			$mes = e107::getMessage();
		//	$mes->addDebug(print_a($dbv->errors,true));
			$log->addDebug(print_a($dbv->errors,true));
		//	return update_needed("Database Tables require updating."); //
		}
		else
		{
			$dbv->compileResults();
			$dbv->runFix(); // Fix entire core database structure and plugins too.
		}
	}
	
	// print_a($dbv->results);
	// print_a($dbv->fixList);	


	//TODO - send notification messages to Log. 


	if($sql->field('page','page_theme') && $sql->createQueryBuilder()->select('*')->from('page')->where('page_theme', '!=', '')->where('menu_title', '')->setMaxResults(1)->fetchRow())
	{
		if ($just_check)
		{
			return update_needed("Pages/Menus Table requires updating.");
		}

		if($sql->createQueryBuilder()->update('page')
			->setColumn('menu_name', 'page_theme')
			->setColumn('menu_title', 'page_title')
			->setColumn('menu_text', 'page_text')
			->set('menu_template', 'default')
			->set('page_title', '')
			->set('page_text', '')
			->where('page_theme', '!=', '')->where('menu_title', '')->whereNull('menu_text')
			->execute())
		{
			$sql->schema()->dropColumn('page', 'page_theme');
			$mes = e107::getMessage();
			$log->addDebug("Successfully updated pages/menus table to new format. ");
		}
		else
		{
			$log->addDebug("FAILED to update pages/menus table to new format. ");
			//$sql->gen("ALTER TABLE `#page` DROP page_theme ");
		}

	}

	if($sql->field('plugin','plugin_releaseUrl'))
	{
		if ($just_check) return update_needed('plugin_releaseUrl is deprecated and needs to be removed. ');
		if($sql->schema()->dropColumn('plugin', 'plugin_releaseUrl'))
		{
			$log->addDebug("Successfully removed plugin_releaseUrl. ");
		}

	}
	

	// --- Notify Prefs
	
//	$notify_prefs = $sysprefs -> get('notify_prefs');
//	$notify_prefs = $eArrayStorage -> ReadArray($notify_prefs);
	e107::getCache()->clear_sys('Config');

	$notify_prefs = e107::getConfig('notify',true,true)->getPref();

	$nt_changed = 0;
	if(vartrue($notify_prefs['event']))
	{
		foreach ($notify_prefs['event'] as $e => $d)
		{
			if (isset($d['type']))
			{
				if ($just_check) return update_needed('Notify pref: '.$e.' outdated');
				switch ($d['type'])
				{
					case 'main' :
						$notify_prefs['event'][$e]['class'] = e_UC_MAINADMIN;
						break;
					case 'class' :		// Should already have class defined
						break;
					case 'email' :
						$notify_prefs['event'][$e]['class'] = 'email';
						break;
					case 'off' :		// Need to disable
					default :
						$notify_prefs['event'][$e]['class'] = e_UC_NOBODY;		// Just disable if we don't know what else to do
				}
				$nt_changed++;
				$notify_prefs['event'][$e]['legacy'] = 1;
				unset($notify_prefs['event'][$e]['type']);
			}
		}
	}
	
	if ($nt_changed)
	{
		$s_prefs = $tp -> toDB($notify_prefs);
		$s_prefs = e107::serialize($s_prefs, true);
		// Could we use $sysprefs->set($s_prefs,'notify_prefs') instead - avoids caching problems  ????
		$status = ($sql->createQueryBuilder()->update('core')->set('e107_value', $s_prefs)->where('e107_name', 'notify_prefs')->execute() !== FALSE) ? E_MESSAGE_DEBUG : E_MESSAGE_ERROR;
		$message = str_replace('[x]',$nt_changed,LAN_UPDATE_20);
		$log->logMessage($message, $status);
	}




	if (isset($pref['forum_user_customtitle']) && !isset($pref['signup_option_customtitle']))
	{
		if ($just_check) return update_needed('pref: forum_user_customtitle needs to be renamed');
		//	$pref['signup_option_customtitle'] = $pref['forum_user_customtitle'];
		e107::getConfig()->add('signup_option_customtitle', $pref['forum_user_customtitle']);
		e107::getConfig()->remove('forum_user_customtitle');

		$log->logMessage(LAN_UPDATE_20.' customtitle', E_MESSAGE_SUCCESS);
		$do_save = true;
	}
	
		
	// ---------------  Saved emails - copy across
	
	$massmailRows = (!$just_check) ? $sql->createQueryBuilder()->select('*')->from('generic')->where('gen_type', 'massmail')->fetchAll() : array();
	if (!$just_check && $massmailRows)
	{
		if ($just_check) return update_needed('Copy across saved emails');
		require_once(e_HANDLER.'mail_manager_class.php');
		$mailHandler = new e107MailManager;
		$i = 0;
		foreach ($massmailRows as $row)
		{
			$mailRecord = array(
				'mail_create_date' => $row['gen_datestamp'],
				'mail_creator' => $row['gen_user_id'],
				'mail_title' => $row['gen_ip'],
				'mail_subject' => $row['gen_ip'],
				'mail_body' => $row['gen_chardata'],
				'mail_content_status' => MAIL_STATUS_SAVED
			);
			$mailHandler->mailToDb($mailRecord, TRUE);
			$mailHandler->saveEmail($mailRecord, TRUE);
			$sql2->createQueryBuilder()->delete('generic')->where('gen_id', (int) $row['gen_id'])->execute();		// Delete as we go in case operation fails part way through
			$i++;
		}
		unset($mailHandler);
		$log->logMessage(str_replace('[x]', $i, LAN_UPDATE_28));
	}
	
	
	 	

	// -------------------  Populate Plugin Table With Changes ------------------ 
	
	if (!isset($pref['shortcode_legacy_list']))
	{
	  	if ($just_check) return update_needed('Legacy shortcode conversion');
	 	// Reset, legacy and new shortcode list will be generated in plugin update routine
	 // 	$pref['shortcode_legacy_list'] = array();
	// 	$pref['shortcode_list'] = array();

	 	e107::getConfig()->add('shortcode_legacy_list', array());
		e107::getConfig()->set('shortcode_list', array());
		e107::getConfig()->save(false,true,false);

	  	$ep = e107::getPlugin();
		$ep->update_plugins_table(); // scan for e_xxx changes and save to plugin table.
		$ep->save_addon_prefs(); // generate global e_xxx_list prefs from plugin table.
	}
	
	 	
	
	// This has to be done after the table is upgraded
	if($sql->createQueryBuilder()->select('plugin_category')->from('plugin')->where('plugin_category', '')->fetchRow())
	{
		if ($just_check) return update_needed('Update plugin table');
		require_once(e_HANDLER.'plugin_class.php');
		$ep = new e107plugin;
		$ep->update_plugins_table('update');
	//	$_pdateMessages[] = LAN_UPDATE_XX24; 
	 //	catch_error($sql);
	}
	

	//-- Media-manger import --------------------------------------------------
	
	 
	
	// Autogenerate filetypes.xml if not found. 
	if(!is_readable(e_SYSTEM."filetypes.xml"))
	{
		$data = '<?xml version="1.0" encoding="utf-8"?>
<e107Filetypes>
	<class name="253" type="zip,gz,jpg,jpeg,png,gif,xml,pdf" maxupload="2M" />
</e107Filetypes>';	
					
		file_put_contents(e_SYSTEM."filetypes.xml",$data);
	}
			

	
	$root_media = str_replace(basename(e_MEDIA)."/","",e_MEDIA);
	$user_media_dirs = array("images","avatars", "avatars/default", "avatars/upload", "files","temp","videos","icons");
	
	// check for old paths and rename. 
	if(is_dir($root_media."images") || is_dir($root_media."temp"))
	{
		foreach($user_media_dirs as $md)
		{
			@rename($root_media.$md,e_MEDIA.$md);	
		}				
	}
	
	// create sub-directories if they do not exist. 
	if(!is_dir(e_MEDIA."images") || !is_dir(e_MEDIA."temp") || !is_dir(e_AVATAR_UPLOAD) || !is_dir(e_AVATAR_DEFAULT) )
	{
		foreach($user_media_dirs as $md)
		{
			if(!is_dir(e_MEDIA.$md))
			{
				if(mkdir(e_MEDIA.$md)===false)
				{
					e107::getMessage()->addWarning("Unable to create ".e_MEDIA.$md.".");
				}
			}			
		}	
	}
	
	// Move Avatars to new location 
	$av1 = e107::getFile()->get_files(e_FILE.'public/avatars','.jpg|.gif|.png|.GIF|.jpeg|.JPG|.PNG');
	$av2 = e107::getFile()->get_files(e_IMAGE.'avatars','.jpg|.gif|.png|.GIF|.jpeg|.JPG|.PNG');
	
	$avatar_images = array_merge($av1,$av2);
	
	if(count($avatar_images))
	{
		if ($just_check) return update_needed('Avatar paths require updating.');
		foreach($avatar_images as $av)
		{
			$apath = (strpos($av['path'], 'public/') !== false) ? e_AVATAR_UPLOAD : e_AVATAR_DEFAULT;
			
			if(rename($av['path'].$av['fname'], $apath. $av['fname'])===false)
			{
				e107::getMessage()->addWarning("Unable to more ".$av['path'].$av['fname']." to ".$apath. $av['fname'].". Please move manually.");
			}
		}	
	}
	
	// -------------------------------

	if (!e107::isInstalled('download') && $sql->createQueryBuilder()->select('*')->from('links')->whereLike('link_url', 'download.php%')->where('link_class', '!=', e_UC_NOBODY)->setMaxResults(1)->fetchRow())
	{
		if ($just_check) return update_needed('Download Plugin needs to be installed.');
	//	e107::getSingleton('e107plugin')->install('download',array('nolinks'=>true));
		e107::getSingleton('e107plugin')->refresh('download');
	}



	if (!e107::isInstalled('banner') && $sql->isTable('banner'))
	{
		if ($just_check) return update_needed('Banner Table found, but plugin not installed. Needs to be refreshed.');	
		e107::getSingleton('e107plugin')->refresh('banner');
	}
	
	// ---------------------------------
	
		
	$med = e107::getMedia();
	
	// Media Category Update
	if($sql->db_Field("core_media_cat","media_cat_nick"))
	{
		$count = $sql->createQueryBuilder()->from('core_media_cat')->where('media_cat_nick', '_common')->count();
		if($count ==1)
		{
			if ($just_check) return update_needed('Media-Manager Categories needs to be updated.');
			$qb = $sql->createQueryBuilder();
			$qb->update('core_media_cat')
				->setColumn('media_cat_owner', 'media_cat_nick')
				->setColumn('media_cat_category', 'media_cat_nick')
				->where($qb->expr()->regexp('media_cat_nick', '_common|news|page|_icon_16|_icon_32|_icon_48|_icon_64'))
				->execute();
			$qb = $sql->createQueryBuilder();
			$qb->update('core_media_cat')
				->set('media_cat_owner', '_icon')
				->setColumn('media_cat_category', 'media_cat_nick')
				->where($qb->expr()->regexp('media_cat_nick', '_icon_16|_icon_32|_icon_48|_icon_64'))
				->execute();
			$sql->createQueryBuilder()->update('core_media_cat')
				->set('media_cat_owner', 'download')->set('media_cat_category', 'download_image')
				->where('media_cat_nick', 'download')->execute();
			$sql->createQueryBuilder()->update('core_media_cat')
				->set('media_cat_owner', 'download')->set('media_cat_category', 'download_thumb')
				->where('media_cat_nick', 'downloadthumb')->execute();
			$sql->createQueryBuilder()->update('core_media_cat')
				->set('media_cat_owner', 'news')->set('media_cat_category', 'news_thumb')
				->where('media_cat_nick', 'newsthumb')->execute();
			$log->addDebug("core-media-cat Categories and Ownership updated");
			if($sql->schema()->dropColumn('core_media_cat', 'media_cat_nick'))
			{
				$log->addDebug("core-media-cat `media_cat_nick` field removed.");
			}

	//		$query = "INSERT INTO `".MPREFIX."core_media_cat` (`media_cat_id`, `media_cat_owner`, `media_cat_category`, `media_cat_title`, `media_cat_diz`, `media_cat_class`, `media_cat_image`, `media_cat_order`) VALUES
	//		(0, 'gallery', 'gallery_1', 'Gallery 1', 'Visible to the public at /gallery.php', 0, '', 0);
	///		";
	//		
	//		if(mysql_query($query))
	//		{
	//			$log->addDebug("Added core-media-cat Gallery.");	
	//		}
		}
	}
	 	
	
	// Media Update
	$count = $sql->createQueryBuilder()->select('*')->from('core_media')->where('media_category', 'newsthumb')->orWhere('media_category', 'downloadthumb')->setMaxResults(1)->fetchRow() ? 1 : 0;
	if($count ==1)
	{
		if ($just_check) return update_needed('Media-Manager Data needs to be updated.');
		$sql->createQueryBuilder()->update('core_media')->set('media_category', 'download_image')->where('media_category', 'download')->execute();
		$sql->createQueryBuilder()->update('core_media')->set('media_category', 'download_thumb')->where('media_category', 'downloadthumb')->execute();
		$sql->createQueryBuilder()->update('core_media')->set('media_category', 'news_thumb')->where('media_category', 'newsthumb')->execute();
		$log->addDebug("core-media Category names updated");
	}


	$count = $sql->createQueryBuilder()->select('*')->from('core_media_cat')->where('media_cat_category', '_common')->setMaxResults(1)->fetchRow() ? 1 : 0;
	if($count ==1)
	{
		if ($just_check) return update_needed('Media-Manager Category Data needs to be updated.');
		$sql->createQueryBuilder()->update('core_media_cat')->set('media_cat_category', '_common_image')->where('media_cat_category', '_common')->execute();
		// Legacy positional VALUES omitted the media_cat_sef column (8 values for a 9-column table); mapped to schema with media_cat_sef = ''.
		$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
			'media_cat_owner'    => '_common',
			'media_cat_category' => '_common_file',
			'media_cat_title'    => '(Common Area)',
			'media_cat_sef'      => '',
			'media_cat_diz'      => 'Media in this category will be available in all areas of admin. ',
			'media_cat_class'    => 253,
			'media_cat_image'    => '',
			'media_cat_order'    => 0,
		))->execute();
		$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
			'media_cat_owner'    => 'download',
			'media_cat_category' => 'download_file',
			'media_cat_title'    => 'Download Files',
			'media_cat_sef'      => '',
			'media_cat_diz'      => '',
			'media_cat_class'    => 253,
			'media_cat_image'    => '',
			'media_cat_order'    => 0,
		))->execute();
		$log->addDebug("core-media-cat _common Category updated");
	}

	$count = $sql->createQueryBuilder()->select('*')->from('core_media_cat')->where('media_cat_owner', '_common')->setMaxResults(1)->fetchRow() ? 1 : 0;

	if($count != 1)
	{
		if ($just_check) return update_needed('Add Media-Manager Categories and Import existing images.');
		
		$e107_core_media_cat = array(
		  	array('media_cat_id'=>0,'media_cat_owner'=>'_common','media_cat_category'=>'_common_image','media_cat_title'=>'(Common Images)','media_cat_sef'=>'','media_cat_diz'=>'Media in this category will be available in all areas of admin.','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		  	array('media_cat_id'=>0,'media_cat_owner'=>'_common','media_cat_category'=>'_common_file','media_cat_title'=>'(Common Files)','media_cat_sef'=>'','media_cat_diz'=>'Media in this category will be available in all areas of admin.','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		 	array('media_cat_id'=>0,'media_cat_owner'=>'news','media_cat_category'=>'news','media_cat_title'=>'News','media_cat_sef'=>'','media_cat_diz'=>'Will be available in the news area.','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'1'),
		 	array('media_cat_id'=>0,'media_cat_owner'=>'page','media_cat_category'=>'page','media_cat_title'=>'Custom Pages','media_cat_sef'=>'','media_cat_diz'=>'Will be available in the custom pages area of admin.','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		  	array('media_cat_id'=>0,'media_cat_owner'=>'download','media_cat_category'=>'download_image','media_cat_title'=>'Download Images','media_cat_sef'=>'','media_cat_diz'=>'','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		  	array('media_cat_id'=>0,'media_cat_owner'=>'download','media_cat_category'=>'download_thumb','media_cat_title'=>'Download Thumbnails','media_cat_sef'=>'','media_cat_diz'=>'','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		  	array('media_cat_id'=>0,'media_cat_owner'=>'download','media_cat_category'=>'download_file','media_cat_title'=>'Download Files','media_cat_sef'=>'','media_cat_diz'=>'','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'0'),
		  	array('media_cat_id'=>0,'media_cat_owner'=>'news','media_cat_category'=>'news_thumb','media_cat_title'=>'News Thumbnails (Legacy)','media_cat_sef'=>'','media_cat_diz'=>'Legacy news thumbnails.','media_cat_class'=>'253','media_cat_image'=>'','media_cat_order'=>'1'),
		);
		
		
		foreach($e107_core_media_cat as $insert)
		{
			$sql->createQueryBuilder()->insert('core_media_cat')->valuesTyped($insert)->execute();
		}
		
		
		
		
		
		$med->import('news_thumb', e_IMAGE.'newspost_images',"^thumb_");
		$med->import('news',e_IMAGE.'newspost_images');
		$med->import('page',e_IMAGE.'custom');
		
	}
//	else
//	{
//		$log->addDebug("Media COUNT was ".$count. " LINE: ".__LINE__);
//	}
	
	// Check for Legacy Download Images. 

	$fl = e107::getFile();
	$dl_images = $fl->get_files(e_FILE.'downloadimages');

	if(count($dl_images) && !$sql->createQueryBuilder()->select('*')->from('core_media')->where('media_category', 'download_image')->fetchRow())
	{
		if ($just_check) return update_needed('Import Download Images into Media Manager');
		$med->import('download_image',e_FILE.'downloadimages');
		$med->import('download_thumb',e_FILE.'downloadthumbs');	
	}
	
	$dl_files = $fl->get_files(e_FILE.'downloads', "","standard",5); // don't use e_DOWNLOAD or a loop may occur.

	
	$publicFilter = array('_FT', '^thumbs\.db$','^Thumbs\.db$','.*\._$','^\.htaccess$','^\.cvsignore$','^\.ftpquota$','^index\.html$','^null\.txt$','\.bak$','^\.tmp'); // Default file filter (regex format)
//	$publicFilter = array(1);
	$public_files = $fl->get_files(e_FILE.'public','',$publicFilter);
	
	if((count($dl_files) || count($public_files)) && !$sql->createQueryBuilder()->select('*')->from('core_media')->where('media_category', 'download_file')->orWhere('media_category', '_common_file')->fetchRow())
	{
		if ($just_check) return update_needed('Import '.count($dl_files).' Download File(s) and '.count($public_files).' Public File(s) into Media Manager');

		$downloadRows = $sql->createQueryBuilder()->select('download_url')->from('download')->fetchEach();
		$allowed_types = array();
		$hasDownloads = false;

		foreach($downloadRows as $row)
		{
			$hasDownloads = true;
			$ext = strrchr($row['download_url'], ".");
			$suffix = ltrim($ext,".");

			if(!isset($allowed_types[$suffix]))
			{
				$allowed_types[$suffix] = $suffix;
			}

		}

		if($hasDownloads)
		{
			$allowed_types = array_unique($allowed_types);
		}
		else
		{
			$allowed_types = array('zip','gz','pdf');
		}
		
		$fmask = '[a-zA-Z0-9_.-]+\.('.implode('|',$allowed_types).')$';

		$med->import('download_file',e_DOWNLOAD, $fmask);

		// add found Public file-types.
		foreach($public_files as $v)
		{
			$ext = strrchr($v['fname'], ".");
			$suffix = ltrim($ext,".");
			if(!isset($allowed_types[$suffix]))
			{
				$allowed_types[$suffix] = $suffix;
			}
		}

		$publicFmask = '[a-zA-Z0-9_.-]+\.('.implode('|',$allowed_types).')$';
		$med->import('_common_file', e_FILE.'public', $publicFmask);
	}


	 
			
	$count = $sql->createQueryBuilder()->select('*')->from('core_media_cat')->where('media_cat_owner', '_icon')->fetchRow() ? 1 : 0;

	if(!$count)
	{
		if ($just_check) return update_needed('Add icons to media-manager');

		// Legacy multi-row INSERT named 8 of 9 columns (omitting media_cat_sef); preserved via the same column list.
		$sql->createQueryBuilder()->insert('core_media_cat')->values(array(
			array('media_cat_id' => 0, 'media_cat_owner' => '_icon', 'media_cat_category' => '_icon_16', 'media_cat_title' => 'Icons 16px', 'media_cat_diz' => 'Available where icons are used in admin. ', 'media_cat_class' => 253, 'media_cat_image' => '', 'media_cat_order' => 0),
			array('media_cat_id' => 0, 'media_cat_owner' => '_icon', 'media_cat_category' => '_icon_32', 'media_cat_title' => 'Icons 32px', 'media_cat_diz' => 'Available where icons are used in admin. ', 'media_cat_class' => 253, 'media_cat_image' => '', 'media_cat_order' => 0),
			array('media_cat_id' => 0, 'media_cat_owner' => '_icon', 'media_cat_category' => '_icon_48', 'media_cat_title' => 'Icons 48px', 'media_cat_diz' => 'Available where icons are used in admin. ', 'media_cat_class' => 253, 'media_cat_image' => '', 'media_cat_order' => 0),
			array('media_cat_id' => 0, 'media_cat_owner' => '_icon', 'media_cat_category' => '_icon_64', 'media_cat_title' => 'Icons 64px', 'media_cat_diz' => 'Available where icons are used in admin. ', 'media_cat_class' => 253, 'media_cat_image' => '', 'media_cat_order' => 0),
		))->execute();

	//	if(!$sql->gen($query))
	//	{
			// echo "mysyql error";
		 	// error or already exists.	
	//	}
		
		$med->importIcons(e_PLUGIN);
		$med->importIcons(e_IMAGE."icons/");
		$med->importIcons(e_THEME.$pref['sitetheme']."/images/");
		$log->addDebug("Icon category added");
	}
	
	// Clean up news keywords. - remove spaces between commas.
	if($sql->createQueryBuilder()->select('news_id')->from('news')->whereLike('news_meta_keywords', '%, %')->setMaxResults(1)->fetchRow())
	{
		if ($just_check) return update_needed('News keywords contain spaces between commas and needs to be updated. ');
		$sql->createQueryBuilder()->update('news')->setExpression('news_meta_keywords', SqlFragment::raw("REPLACE(news_meta_keywords, ', ', ',')"))->execute();
	}
	
	
	
	
	// Any other images should be imported manually via Media Manager batch-import.

	// ------------------------------------------------------------------

	// Check that custompages have been imported from current theme.php file

	
	
	if (!$just_check)  // Running the Upgrade Process. 
	{

		if(!is_array($pref['sitetheme_layouts']) || !vartrue($pref['sitetheme_deflayout']))
		{
			$th = e107::getSingleton('themeHandler');
			$tmp = $th->getThemeInfo($pref['sitetheme']);
			if($th->setTheme($pref['sitetheme'], false))
			{
				$log->addDebug("Updated SiteTheme prefs");
			}
			else
			{
				$log->addDebug("Couldn't update SiteTheme prefs");	
			}
		}

		$log->toFile('upgrade_v1_to_v2'); 


		if ($do_save)
		{
		//	save_prefs();
			e107::getConfig()->setPref($pref)->save(false,true,false);
		//	$log->logMessage(LAN_UPDATE_50);
		//	$log->logMessage(implode(', ', $accum), E_MESSAGE_NODISPLAY);
			//$updateMessages[] = LAN_UPDATE_50.implode(', ',$accum); 	// Note for admin log
		}

		$log->flushMessages('UPDATE_01');		// Write admin log entry, update message handler
		
	}
	else 
	{
		$log->toFile('upgrade_v1_to_v2_check'); 
		
	}
	

	


	
	
	//FIXME grab message-stack from $log for the log. 

	//if ($just_check) return TRUE;

	
	
	
	
	//e107::getLog()->add('UPDATE_01',LAN_UPDATE_14.$e107info['e107_version'].'[!br!]'.implode('[!br!]',$updateMessages),E_LOG_INFORMATIVE,'');	// Log result of actual update
	return $just_check;
}


function update_70x_to_706($type='')
{

	global $sql,$ns, $pref, $e107info, $admin_log, $emessage;

	$just_check = !($type == 'do');
	if(!$sql->db_Field("plugin",5))  // not plugin_rss so just add the new one.
	{
	  if ($just_check) return update_needed();
      $sql->schema()->addColumn('plugin', 'plugin_addons', SqlFragment::raw("TEXT NOT NULL"));
	  catch_error($sql);
	}

	//rename plugin_rss field
	if($sql->db_Field("plugin",5) == "plugin_rss")
	{
	  if ($just_check) return update_needed();
	  $sql->schema()->changeColumn('plugin', 'plugin_rss', 'plugin_addons', SqlFragment::raw("TEXT NOT NULL"));
	  catch_error($sql);
	}


	if($sql->db_Field("dblog",5) == "dblog_query")
	{
      if ($just_check) return update_needed();
	  $sql->schema()->changeColumn('dblog', 'dblog_query', 'dblog_title', SqlFragment::raw("VARCHAR( 255 ) NOT NULL DEFAULT ''"));
	  catch_error($sql);
	  $sql->schema()->changeColumn('dblog', 'dblog_remarks', 'dblog_remarks', SqlFragment::raw("TEXT NOT NULL"));
	  catch_error($sql);
	}

	if(!$sql->db_Field("plugin","plugin_path","UNIQUE"))
	{
      if ($just_check) return update_needed();
      // ADD UNIQUE without a name (MySQL auto-names it after the column); kept as
      // a vouched index fragment so the emitted key stays exactly as before.
      if(!$sql->schema()->addIndex('plugin', Index::raw(SqlFragment::raw("UNIQUE (`plugin_path`)"))))
	  {
		$mesg = LAN_UPDATE_12." : <a href='".e_ADMIN."db.php?mode=plugin_scan&amp;e-token=".defset('e_TOKEN')."'>".ADLAN_145."</a>.";
        //$ns -> tablerender(LAN_ERROR,$mes);
        e107::getMessage()->add($mesg, E_MESSAGE_ERROR);
       	catch_error($sql);
	  }
	}

	if(!$sql->db_Field("online",6)) // online_active field
	{
	  if ($just_check) return update_needed();
	  $sql->schema()->addColumn('online', 'online_active', SqlFragment::raw("INT(10) UNSIGNED NOT NULL DEFAULT '0'"));
	  catch_error($sql);
	}

	// Schema introspection through the DDL builder: scan the tmp table's index rows
	// (getIndexes returns every SHOW INDEX row) for the tmp_ip key, guarding on
	// isTable() so a missing table stays a no-op as with the former execute() guard.
	if ($sql->isTable('tmp'))
	{
	  $hasTmpIp = FALSE;
	  foreach ($sql->schema()->getIndexes('tmp') as $indexRow)
	  {
		if (in_array('tmp_ip', $indexRow, true)) { $hasTmpIp = TRUE; break; }
	  }
	  if (!$hasTmpIp)
	  {
		if ($just_check) return update_needed();
		$sql->schema()->addIndex('tmp', Index::index('tmp_ip', 'tmp_ip'));
		$sql->schema()->addIndex('upload', Index::index('upload_active', 'upload_active'));
		$sql->schema()->addIndex('generic', Index::index('gen_type', 'gen_type'));
	  }
	}

	if (!$just_check)
	{
		// update new fields
        require_once(e_HANDLER."plugin_class.php");
		$ep = new e107plugin;
		$ep->update_plugins_table('update');
		$ep->save_addon_prefs('update');
	}

	if (!isset($pref['displayname_maxlength']))
	{
	  if ($just_check) return update_needed();
	  $pref['displayname_maxlength'] = 15;
	  save_prefs();
	}


	// If we get to here, in checking mode no updates are required. In update mode, all done.
	if ($just_check) return TRUE;
	e107::getLog()->add('UPDATE_02',LAN_UPDATE_14.' '.$e107info['e107_version']);	// Log result of actual update
	return $just_check;		// TRUE if no updates needed, FALSE if updates needed and completed

}



/**
 *	Carries out the copy of timezone data from the user record to an extended user field
 *	@return boolean TRUE on success, FALSE on failure
 */
function copy_user_timezone()
{
	$sql = e107::getDb();
	$sql2 = e107::getDb('sql2');
	$tp = e107::getParser();

	// require_once(e_HANDLER.'user_extended_class.php');
	$ue = e107::getUserExt();
	$tmp = $ue->parse_extended_xml('getfile');

	$tmp['timezone']['parms'] = $tp->toDB($tmp['timezone']['parms']);

	if(!$ue->user_extended_add($tmp['timezone']))
	{
		e107::getMessage()->addError("Unable to add user_timezone field to user_extended table.");
		return false;
	}

	if($sql->field('user_extended', 'user_timezone')===false)
	{
		e107::getMessage()->addError("user_timezone field missing from user_extended table.");
		return false;
	}

	e107::getMessage()->addDebug("Line:".__LINE__);
	// Created the field - now copy existing data
	$userRows = $sql->createQueryBuilder()->select('user_id', 'user_timezone')->from('user')->fetchEach();
	if ($userRows)
	{
		foreach ($userRows as $row)
		{
			$sql2->createQueryBuilder()->update('user_extended')->set('user_timezone', $row['user_timezone'])->where('user_extended_id', (int) $row['user_id'])->execute();
		}
	}
	return true;		// All done!
}




function update_needed($message='')
{

	if(E107_DEBUG_LEVEL)
	{
		$tmp = debug_backtrace();
		//$ns->tablerender("", "<div style='text-align:center'>Update required in ".basename(__FILE__)." on line ".$tmp[0]['line']."</div>");
		e107::getMessage()->add("Update required in ".basename(__FILE__)." on line ".$tmp[0]['line']." (".$message.")", E_MESSAGE_DEBUG);
	}
	return FALSE;
}




/**
 *	Add index to a table. Returns FALSE if not required. Returns a message if required and just checking
 *
 *	@todo - get rid of $updateMessages parameter once log/message display method finalised, call the relevant method
 */
function addIndexToTable($target, $indexSpec, $just_check, &$updateMessages, $optionalTable=FALSE)
{
	global $sql;
	if (!$sql->isTable($target))
	{
		if ($optionalTable)
		{
			return !$just_check;		// Nothing to do it table is optional and not there
		}
		$updateMessages[] = str_replace(array('[y]','[x]'),array($target,$indexSpec),LAN_UPDATE_54);
		return !$just_check;		// No point carrying on - return 'nothing to do'
	}
	// Dynamic identifiers: validate fail-closed before use (cannot be bound).
	$safeTarget = $sql->quoteIdentifier($target);
	$safeIndex  = $sql->quoteIdentifier($indexSpec);
	if ($safeTarget === false || $safeIndex === false)
	{
		return FALSE;
	}
	// Schema introspection through the DDL builder: getIndexes() returns every
	// SHOW INDEX row for $target (confirmed to exist by the isTable() guard above),
	// so scan them for the index/column named $indexSpec.
	foreach ($sql->schema()->getIndexes($target) as $row)
	{		// One index per field
		if (in_array($indexSpec, $row))
		{
			return !$just_check;		// Found - nothing to do
		}
	}
	// Index not found here
	if ($just_check)
	{
		return 'Required to add index to '.$target;
	}
	// The schema builder validates the dynamic table and index identifiers
	// fail-closed; the index is named after its single column, as before.
	$sql->schema()->addIndex($target, Index::index($indexSpec, $indexSpec));
	$updateMessages[] = str_replace(array('[y]','[x]'),array($target,$indexSpec),LAN_UPDATE_37);
	return FALSE;
}


/**	Check for database access errors
 *	@param object $target e_db $target - pointer to db object
 *	@return null
 */
function catch_error($target)
{
	if (vartrue($target->getLastErrorText()) && defset('E107_DEBUG_LEVEL') != 0)
	{
		$tmp2 = debug_backtrace();
		$tmp = $target->getLastErrorText();
		echo $tmp." [ ".basename(__FILE__)." on line ".$tmp2[0]['line']."] <br />";
	}
	return null;
}


function get_default_prefs()
{
	e107::getDebug()->log("Retrieving default prefs from xml file");
	$xmlArray = e107::getSingleton('xmlClass')->loadXMLfile(e_CORE."xml/default_install.xml",'advanced');

	return e107::getSingleton('xmlClass')->e107ImportPrefs($xmlArray,'core');
}

function convert_serialized($serializedData, $type='')
{
	$arrayData = e107::unserialize($serializedData);

	return e107::serialize($arrayData);
}

?>
