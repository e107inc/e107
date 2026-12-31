<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration - Database Utilities
 *
*/

require_once (__DIR__."/../class2.php");
$theme = e107::getPref('sitetheme');
define("EXPORT_PATH","{e_THEME}".$theme."/install/");

if(!getperms('0'))
{
	e107::redirect('admin');
	exit();
}

if(isset($_POST['back']))
{
	e107::redirect(e_SELF);
	exit();
}

e107::coreLan('db', true);

$e_sub_cat = 'database';

$frm = e107::getForm();
$mes = e107::getMessage();

if(isset($_GET['mode']))
{
    $_GET['mode'] = preg_replace('/[^\w\-]/', '', $_GET['mode']);
}

if(isset($_GET['type']))
{
    $_GET['type'] = preg_replace('/[^\w\-]/', '', $_GET['type']);
}

if(e_QUERY === 'plugin')
{
	$_GET['mode'] = 'plugin_scan';
}

$dbIsPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST');

$dbTokenRefused = (!$dbIsPost && isset($_GET['mode']) && db_modeNeedsToken($_GET['mode'])
	&& defined('e_TOKEN') && empty($_GET['e-token']));
$dbTokenMessage = defset('DBLAN_REFUSED_TOKEN_MISSING', 'Invalid or missing security token.');

if($dbTokenRefused)
{
	$_GET['mode'] = '';
	$mes->addError($dbTokenMessage);
}

/*
 * Execute trigger
 */
if(isset($_POST['db_execute']))
{
	$type = key($_POST['db_execute']);
	
	if(!varset($_POST['db_execute']))
	{
		$mes->add(DBLAN_53, E_MESSAGE_WARNING);
	}
	else
	{
		$_POST[$type] = true;
	}
}





if(isset($_POST['exportXmlFile']))
{


	if(exportXmlFile($_POST['xml_prefs'],$_POST['xml_tables'],$_POST['xml_plugprefs'],$_POST['xml_themeprefs'], $_POST['package_images'], false))
	{
		$mes = e107::getMessage();
		$mes->add(LAN_CREATED, E_MESSAGE_SUCCESS);
	}

}

if(e_AJAX_REQUEST )
{

	session_write_close();
	while (ob_get_length() !== false)  // destroy all ouput buffering
	{
        ob_end_clean();
	}

	if($dbTokenRefused)
	{
		echo $dbTokenMessage;
	}
	elseif(varset($_GET['mode']) == 'backup') //FIXME - not displaying progress until complete. Use e-progress?
	{
		echo "".DBLAN_120."<br />";
		
		$data = array();
		$data[] = e_MEDIA;
		$data[] = e_LOG;
		$data[] = e_IMPORT;
		$data[] = e_TEMP;
		$data[] = e_SYSTEM."filetypes.xml";
		$data[] = e_THEME.e107::getPref('sitetheme');
		
		$plugins = e107::getPlugin()->getOtherPlugins();
		foreach($plugins as $dir)
		{
			$data[] = e_PLUGIN.$dir;
		}
		
		$newFile = eHelper::title2sef(SITENAME)."_".date("Y-m-d-H-i-s");
			
		$zip = e107::getFile()->zip($data, e_BACKUP.$newFile.".zip");	
			
		echo DBLAN_60." <small>(".$zip.")</small><br />";
		
		echo DBLAN_61."<br />";

		$dbfile = e107::getDb()->backup('*', $newFile.".sql", array('nologs'=>1, 'droptable'=>1));
		
		echo DBLAN_62." <small>(".$dbfile.")</small>";

		e107::getLog()->addSuccess($zip." ".$dbfile, false)->save(DBLAN_63);
		
	}
	
	exit;
	
}

require_once ("auth.php");

$st = new system_tools;


/* No longer needed after XML feature added.

if(isset($_POST['backup_core']) || $_GET['mode']=='backup_core')
{
	backup_core();
	//message_handler("MESSAGE", DBLAN_1);
	$mes->add(DBLAN_1, E_MESSAGE_SUCCESS);
}

*/











require_once ("footer.php");

class system_tools
{

	public $_options = array();
	
	private $_utf8_exclude = array();

	/** @var db_verify|null */
	private $dbv;

	/** @var array<string, string[]> the columns of stored content that can spell out an address, by table */
	private static $contentColumns = array(
		'news' => array('news_body', 'news_extended'),
		'page' => array('page_text'),
		'comments' => array('comment_comment'),
		'core' => array('e107_value'),
		'forum_post' => array('post_entry'),
		'private_msg' => array('pm_text'),
		'generic' => array('gen_chardata'),
		'user' => array('user_signature'),
	);


	function __construct()
	{
		$this->_utf8_exclude = array(MPREFIX."core");

		$this->_options = array(
			"db_update"				=> array('diz'=>DBLAN_15, 'label'=>DBLAN_16, 'icon'=>'fas-angle-double-up.glyph'),
			"verify_sql"			=> array('diz'=>DBLAN_4, 'label'=>DBLAN_5, 'icon'=>'fas-database.glyph'),
			'optimize_sql'			=> array('diz'=>DBLAN_6, 'label'=> DBLAN_7, 'icon'=>'fas-wrench.glyph'),
			'plugin_scan'			=> array('diz'=>DBLAN_28, 'label'=> DBLAN_29, 'icon'=>'fas-plug.glyph'),
			'pref_editor'			=> array('diz'=>DBLAN_19, 'label'=> DBLAN_20, 'icon'=>'fas-edit.glyph'),
		//	'backup_core'			=> array('diz'=>DBLAN_8, 'label'=> DBLAN_9),
		//	'verify_sql_record'		=> array('diz'=>DBLAN_35, 'label'=> DBLAN_36),
			'importForm'			=> array('diz'=>DBLAN_59, 'label'=> DBLAN_59, 'icon'=>'fas-file-import.glyph'),
			'exportForm'			=> array('diz'=>DBLAN_58, 'label'=> DBLAN_58, 'icon'=>'fas-file-export.glyph'),
			'sc_override_scan'		=> array('diz'=>DBLAN_55, 'label'=> DBLAN_56, 'icon'=>'fas-search.glyph'),
			'http_content'			=> array('diz'=>DBLAN_HTTP_CONTENT_HELP, 'label'=> DBLAN_HTTP_CONTENT, 'icon'=>'fas-unlock.glyph'),
			'convert_to_utf8'		=> array('diz'=>DBLAN_64,'label'=>DBLAN_65, 'icon'=>'fas-language.glyph'),
			'correct_perms'			=> array('diz'=>DBLAN_66,'label'=>DBLAN_67, 'icon'=>'fas-folder.glyph'),
			'backup'				=> array('diz'=>DBLAN_68,'label'=>DBLAN_69, 'icon'=>'fas-archive.glyph')
		);
		
		$this->_options['multisite'] = array(
			'diz' => defset('DBLAN_MULTISITE_HELP', "The site folders under e107_media/ and e107_system/: this site's own, and any left behind or shared with another site."),
			'label' => defset('DBLAN_MULTISITE', "Multi-Site"),
			'icon' => 'fas-clone.glyph',
		);

		if(deftrue('e_DEVELOPER') && $this->githubSyncPermitted())
		{
			$this->_options['github'] = array('diz'=>"<span class='label label-warning'>".DBLAN_114."</span> ".DBLAN_115."", 'label'=> DBLAN_112, 'icon'=>'fab-github.glyph' );
		}



		$this->_options = multiarray_sort($this->_options, 'label');
				
		if(isset($_POST['delplug']))
		{
			$this->delete_plugin_entry(); // $_POST['pref_type']
		}

		if(isset($_POST['upload']))
		{
			$this->importXmlFile();
		}

		if(isset($_POST['delpref']) || (isset($_POST['delpref_checked']) && isset($_POST['delpref2'])))
		{
			$this->del_pref_val($_POST['pref_type']);
		}
		
		if(isset($_POST['verify_sql']) || !empty($_POST['verify_table']) || varset($_GET['mode']) =='verify_sql')
		{
			e107::css('inline', "
				td.darker { background-color: rgba(0,0,0,0.5) } 
				label.form-check { cursor: pointer }
			");
			e107::js('footer-inline', "
			
				$('#core-db-verify-sql-tables input[type=\"checkbox\"]').click(function(evt){
					
				if(this.checked)
				{
					$(this).closest('td').addClass('darker',  50 );	
	            }
				else
				{
					$(this).closest('td').removeClass('darker', 300 );	
				}	
			
		});
			
			
			");


			e107::getCache()->clear('Dbverify',true);
			require_once(e_HANDLER."db_verify_class.php");
			$dbv = new db_verify;
			$dbv->backUrl = db_modeUrl('verify_sql', '&amp;');
			$dbv->verify();

			//echo e107::getMessage()->render();
			return;
		}
		
		// ----------------- Processes ------------------
		
	//	if(isset($_POST['verify_sql_record']) || varset($_GET['mode'])=='verify_sql_record' || isset($_POST['check_verify_sql_record']) || isset($_POST['delete_verify_sql_record']))
	//	{
		
			 //$this->verify_sql_record(); // - currently performed in db_verify_class.php
	//	}

		if(isset($_POST['importForm']) ||  $_GET['mode']=='importForm')
		{
			$this->importForm();
		}
		
		if(isset($_POST['db_update']) || varset($_GET['mode'])=='db_update') // Requires further testing. 
		{
		//	header("location: ".e_ADMIN."e107_update.php");
			$dbupdate = null;
			require_once(e_ADMIN."update_routines.php");
			new e107Update($dbupdate);
			return;
		}
		
		if(isset($_POST['convert_to_utf8']) ||  $_GET['mode'] =='convert_to_utf8')
		{
			$this->convertUTF8Form();
		}

		if(isset($_POST['exportForm']) ||  $_GET['mode']=='exportForm')
		{
			$this->exportXmlForm();
		}

		if(isset($_POST['optimize_sql']) || $_GET['mode']=='optimize_sql')
		{
			$this->optimizesql();
		}

		if(isset($_POST['pref_editor']) || $_GET['mode']=='pref_editor' || isset($_POST['delpref']) || isset($_POST['delpref_checked']))
		{
			$type = isset($_GET['type']) ? $_GET['type'] : "core";
			$this->pref_editor($type);
		}

		if(isset($_POST['sc_override_scan']) || $_GET['mode']=='sc_override_scan')
		{
			$this->scan_override();
		}

		if(isset($_POST['plugin_scan']) || isset($_POST['delplug']) || $_GET['mode']=='plugin_scan')
		{
			$this->plugin_viewscan('refresh');
		}
		
		if(!empty($_POST['create_multisite']))
		{
			$this->multiSiteProcess();
		}

		$mergeFolder = \e107\Http\Request::getStringParam($_POST, 'merge_site_folder');

		if(!empty($mergeFolder))
		{
			$this->mergeSiteFolder($mergeFolder);
		}

		$removeFolder = \e107\Http\Request::getStringParam($_POST, 'remove_site_folder');

		if(!empty($removeFolder))
		{
			$this->removeSiteFolder($removeFolder);
		}

		if(!empty($_POST['perform_utf8_convert']))
		{
			$this->perform_utf8_convert();
			return;
		}

		if(!empty($_POST['githubSyncProcess']))
		{
			$this->githubSyncProcess();
			return;
		}



		// --------------------- Modes --------------------------------.


		if(varset($_GET['mode'])=='correct_perms')
		{
			$this->correct_perms();	
			return;
		}
		
		if(varset($_GET['mode'])=='multisite')
		{
			$this->multiSite();	
			return;
		}

		if(varset($_GET['mode']) == 'http_content')
		{
			$this->httpContent();
			return;
		}

		if(varset($_GET['mode']) == 'github')
		{
			$this->githubSync();
		}
		
		if(varset($_GET['mode']) == 'backup')
		{
			$this->backup();
			return;
		}

		if(!vartrue($_GET['mode']) && !isset($_POST['db_execute']))
		{
			$this->render_options();
		}



	}


	/**
	 * @return bool false when the site's privacy tier keeps e107 from the project's GitHub downloads
	 */
	private function githubSyncPermitted()
	{
		return e107::getOutboundGate()->permits(e107\Outbound\Endpoints::GITHUB_SYNC);
	}

	/**
	 * @return bool
	 *   False when developer mode is off or the privacy tier does not permit the download, after answering the administrator with the reason.
	 */
	private function githubSyncAllowed()
	{
		$pref = e107::pref();
		$permitted = $this->githubSyncPermitted();

		if(!empty($pref['developer']) && $permitted)
		{
			return true;
		}

		if($permitted)
		{
			e107::getMessage()->addError("Developer mode has to be enabled in order to use this functionality!");
		}
		else
		{
			e107::getMessage()->addWarning(ADLAN_PRIVACY_TIER_DARK_NO_CONTACT);
		}

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_112, e107::getMessage()->render());

		return false;
	}


	// Developer Mode ONly.. No LANS required.
	private function githubSync()
	{
		$frm = e107::getForm();
		$mes = e107::getMessage();

		if(!$this->githubSyncAllowed())
		{
			return;
		}

		// Check for minimum required PHP version, and display warning instead of sync button to avoid broken functionality after syncing
		// MIN_PHP_VERSION constant only defined in install.php, thus hardcoded here
		$min_php_version = '5.6'; 
		
		if(version_compare(PHP_VERSION, $min_php_version, "<"))
		{
			$mes->addWarning("The minimum required PHP version is <strong>".$min_php_version."</strong>. You are using PHP version <strong>".PHP_VERSION."</strong>. <br /> Syncing with Github has been disabled to avoid broken fuctionality."); // No need to translate, developer mode only
		}
		else 
		{
			$message = $frm->open('githubSync');
			$message .= "<p>".DBLAN_116." <b>".e_SYSTEM."temp</b> ".DBLAN_117." </p>";
			$message .= $frm->button('githubSyncProcess',1,'delete', DBLAN_113);
			$message .= $frm->close();
			
			$mes->addInfo($message);
		} 
		

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_112, $mes->render());
	}



	// Developer Mode ONly.. No LANS.
	private function githubSyncProcess()
	{
		if(!$this->githubSyncAllowed())
		{
			return null;
		}

		$fl = e107::getFile();
		$result = e107::getOutboundGate()->attempt(e107\Outbound\Endpoints::GITHUB_SYNC, function() use ($fl)
		{
			return $fl->unzipGithubArchive('core');
		});

		if($result === false)
		{
			$reason = $fl->getErrorMessage();

			// Queuing the message without rendering it answers the administrator
			// with the admin furniture and an empty content area.
			e107::getMessage()->addError(DBLAN_118 . (!empty($reason) ? '<br />' . e107::getParser()->toHTML($reason) : ''));
			e107::getRender()->tablerender(DBLAN_10 . SEP . DBLAN_112, e107::getMessage()->render());

			return null;
		}

		$success = $result['success'];
		$error = $result['error'];
		$skipped = $result['skipped'];

	//		$message = e107::getParser()->lanVars(DBLAN_121, array('x'=>$oldPath, 'y'=>$newPath));

		if(!empty($success))
		{
			e107::getMessage()->addSuccess(print_a($success,true));
		}

		if(!empty($skipped))
		{
			e107::getMessage()->setTitle("Skipped",E_MESSAGE_INFO)->addInfo(print_a($skipped,true));
		}

		if(!empty($error))
		{
			//e107::getMessage()->addError(print_a($error,true));
			e107::getMessage()->setTitle("Ignored",E_MESSAGE_WARNING)->addWarning(print_a($error,true));
		}

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_112, e107::getMessage()->render());

		e107::getLog()->add(DBLAN_112, 'Updated: '.count($success).', skipped: '.count($skipped).', ignored: '.count($error), empty($error) ? E_LOG_INFORMATIVE : E_LOG_WARNING, 'DB_SYNC');

		e107::getCache()->clearAll('system');
		e107::getCache()->clearAll('source');
		e107::getSession()->clear('core-update-status'); // true when the update alert should be displayed.
		e107::getSession()->clear('core-update-checked'); // if the update check has been performed already or not.

	}





	private function backup()
	{
			
		$mes = e107::getMessage();
		
		$message = DBLAN_70;
		$message .= "<br /><a class='e-ajax btn btn-success' data-loading-text='".DBLAN_71."' href='#backupstatus' data-src='".e_SELF."?mode=backup&amp;e-token=".defset('e_TOKEN')."' >".LAN_CREATE."</a>";
		
		
		$mes->addInfo($message);
		
		$text = "<div id='backupstatus' style='margin-top:20px'></div>";
		
		
		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_119, $mes->render().$text);		
	}



	/**
	 * Correct Folder and File permissions. 
	 */
	function correct_perms()
	{
		$mes = e107::getMessage();
		$fl = e107::getFile();
		ob_start();
		$fl->chmod(e_BASE);
		$fl->chmod(e_BASE."cron.php",0755);
		$errors = ob_get_clean();
		
		if($errors !='')
		{
			$mes->addError($errors);		
		}
		else
		{
			$mes->addSuccess(DBLAN_72);
		}
		
		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_73, $mes->render());
		
	}
	
	private function multiSiteProcess()
	{	
		$sql 		= e107::getDb('new');
		$mes 		= e107::getMessage();

		$user 		= $_POST['name'];
		$pass 		= $_POST['password'];
		$server 	= e107::getMySQLConfig('server'); // $_POST['server'];
		$database 	= $_POST['db'];
		$prefix		= $_POST['prefix'];

		// These values are used as raw SQL identifiers in DDL (CREATE DATABASE,
		// GRANT, CREATE TABLE prefix) and cannot be parameter-bound. Validate them
		// server-side against a strict grammar and reject anything else. The
		// browser-side pattern attributes are not a security control.
		if(!preg_match('/^[A-Za-z0-9_]+$/', (string) $database)
			|| !preg_match('/^[A-Za-z0-9_]+$/', (string) $user)
			|| !preg_match('/^[a-z0-9]+_$/', (string) $prefix))
		{
			$mes->addError(DBLAN_77);
			return;
		}

		if($connect = $sql->connect($server,$user, $pass, true))
		{
			$mes->addSuccess(DBLAN_74);

			if(vartrue($_POST['createdb']))
			{
				// CREATE DATABASE / GRANT / FLUSH PRIVILEGES through the schema
				// builder: DDL identifiers cannot be parameter-bound, so it
				// validates the database, user and host fail-closed against their
				// grammars ($database/$user were grammar-checked above; the builder
				// re-validates) and spells the MySQL-only statements itself.
				$schema = $sql->schema();

				if($schema->createDatabase($database, 'utf8mb4'))
				{
					$mes->addSuccess(DBLAN_75);

				//	$sql->gen("CREATE USER ".$user."@'".$server."' IDENTIFIED BY '".$pass."';");
					$schema->grant($database, $user, $server);
					$schema->flushPrivileges();
				}
				else
				{
					$mes->addError(DBLAN_75);
					return;
				}
			}

			if(!$sql->database($database))
			{
				$mes->addError(DBLAN_76);
			}

			$mes->addSuccess(DBLAN_76);

			if($this->multiSiteCreateTables($sql, $prefix))
			{
				$coreConfig = e_CORE. "xml/default_install.xml";		
				$ret = e107::getXml()->e107Import($coreConfig, 'add', true, false, $sql); // Add core pref values
				$mes->addInfo(print_a($ret,true));
			}	

		}
		else
		{
			$mes->addSuccess(DBLAN_74);
		}

		if($error = $sql->getLastErrorText())
		{
			$mes->addError($error);
		}

		//	print_a($_POST);

		
	}

	/**
	 * @param object $sql
	 * @param $prefix
	 * @return bool
	 */
	private function multiSiteCreateTables($sql, $prefix)
	{
		$mes = e107::getMessage();

		// $prefix is injected verbatim into every CREATE TABLE statement, so it
		// must be a strict table-prefix identifier. Fail closed otherwise.
		if(!preg_match('/^[a-z0-9]+_$/', (string) $prefix))
		{
			$mes->addError(DBLAN_77);
			return false;
		}

		$sql_data = file_get_contents(e_CORE."sql/core_sql.php");
		$sql_data = preg_replace("#\/\*.*?\*\/#mis", '', $sql_data);		// Strip comments

		if (!$sql_data)
		{
			$mes->addError(DBLAN_77);
		}

		preg_match_all("/create(.*?)(?:myisam|innodb);/si", $sql_data, $result );


		$sql->execute('SET NAMES `utf8mb4`');

		foreach ($result[0] as $sql_table)
		{
			$sql_table = preg_replace("/create table\s/si", "CREATE TABLE ".$prefix, $sql_table);

			// T4: CREATE TABLE DDL whose table name embeds the dynamic $prefix
			// identifier (validated fail-closed above); table/DDL identifiers
			// cannot be bound and the builder has no CREATE TABLE for raw schema.
			if (!$sql->gen($sql_table))
			{
				$mes->addError($sql->getLastErrorText());
				return false;
			}
/*			else
			{
				// $mes->addDebug($sql_table);
			}
*/
		}	
		
		return true;
	}


	/**
	 * @deprecated
	 * @return false
	 */
	private function multiSite()
	{
		$text = $this->siteFoldersForm();

		if(deftrue('e_DEVELOPER'))
		{
			$text .= $this->multiSiteCreateForm();
		}

		e107::getRender()->tablerender(DBLAN_10.SEP.defset('DBLAN_MULTISITE', "Multi-Site"), e107::getMessage()->render().$text);
	}

	/**
	 * @return string this site's folder pair and every other pair beside it, each with a merge or remove action
	 */
	private function siteFoldersForm()
	{
		$scan = \e107\Storage\SiteFolderScan::ofThisSite();

		if($scan === null)
		{
			return "<div class='alert alert-info'>".defset('DBLAN_SITE_FOLDER_CUSTOM_LAYOUT', "This site keeps its media outside the hashed folder layout, so there are no site folders to compare.")."</div>";
		}

		$frm = e107::getForm();
		$active = $scan->active();
		$candidates = $scan->candidates();

		$text = "<h4>".defset('DBLAN_SITE_FOLDERS', "Site folders")."</h4>";
		$text .= "<p>".defset('DBLAN_SITE_FOLDERS_HELP', "e107 keeps each site's uploads and runtime files in a folder named by a hash of its database name and table prefix, so several sites can share one copy of e107. The folders below sit beside this site's own.")."</p>";
		$text .= $frm->open('siteFolders', 'post', e_SELF.'?mode=multisite');
		$text .= "<table class='table table-striped'>
			<thead><tr>
				<th>".defset('DBLAN_SITE_FOLDER_COLUMN_FOLDER', "Folder")."</th>
				<th>".defset('DBLAN_SITE_FOLDER_COLUMN_STATUS', "Status")."</th>
				<th class='text-right'>".defset('DBLAN_SITE_FOLDER_COLUMN_FILES', "Files")."</th>
				<th>".defset('DBLAN_SITE_FOLDER_COLUMN_NEWEST', "Newest file")."</th>
				<th class='text-right'>".defset('DBLAN_SITE_FOLDER_COLUMN_SIZE', "Size")."</th>
				<th>&nbsp;</th>
			</tr></thead>
			<tbody>";
		$text .= $this->siteFolderRow($active, $active);

		foreach($candidates as $folder)
		{
			$text .= $this->siteFolderRow($folder, $active);
		}

		$text .= "</tbody></table>";

		if(!empty($candidates))
		{
			$text .= "<p>".defset('DBLAN_SITE_FOLDER_MULTISITE_CAVEAT', "If several sites share this copy of e107, a folder listed here may belong to one of them. Leave it alone in that case.")."</p>";
		}

		$text .= $frm->close();

		return $text;
	}

	/**
	 * @param \e107\Storage\SiteFolder $folder
	 * @param \e107\Storage\SiteFolder $active
	 * @return string
	 */
	private function siteFolderRow(\e107\Storage\SiteFolder $folder, \e107\Storage\SiteFolder $active)
	{
		$frm = e107::getForm();
		$tp = e107::getParser();
		$summary = $folder->summary();
		$help = '';
		$action = '';

		if($folder->hash() === $active->hash())
		{
			$badge = "<span class='label label-success'>".defset('DBLAN_SITE_FOLDER_ACTIVE', "In use by this site")."</span>";
		}
		elseif($folder->isKnownBad())
		{
			$badge = "<span class='label label-danger'>".defset('DBLAN_SITE_FOLDER_KNOWN_BAD', "Known bad")."</span>";
			$help = defset('DBLAN_SITE_FOLDER_KNOWN_BAD_HELP', "e107 v2.3.4 to v2.3.12 saved files here when the configuration carried no site_path. No site uses this folder on purpose.");
		}
		else
		{
			$badge = "<span class='label label-default'>".defset('DBLAN_SITE_FOLDER_STRAY', "Not used by this site")."</span>";
			$help = defset('DBLAN_SITE_FOLDER_STRAY_HELP', "Left behind by a database name or prefix change, a restore or an edited site_path, or in use by another site that shares this copy of e107.");
		}

		if($folder->hash() !== $active->hash())
		{
			$action = ($summary['files'] > 0)
				? $frm->admin_button('merge_site_folder', $folder->hash(), 'submit', $tp->lanVars(defset('DBLAN_SITE_FOLDER_MERGE', "Merge into [x]"), array('x' => $active->hash())))
				: $frm->admin_button('remove_site_folder', $folder->hash(), 'delete', defset('DBLAN_SITE_FOLDER_REMOVE', "Remove empty folder"));
		}

		return "<tr>
			<td><code>".$folder->hash()."</code></td>
			<td>".$badge.($help !== '' ? "<div class='field-help'>".$help."</div>" : '')."</td>
			<td class='text-right'>".$summary['files']."</td>
			<td>".($summary['newest'] > 0 ? e107::getDate()->convert_date($summary['newest'], 'short') : '')."</td>
			<td class='text-right'>".e107::getFile()->file_size_encode($summary['bytes'])."</td>
			<td>".$action."</td>
		</tr>";
	}

	/**
	 * @param string $hash a candidate the scan listed; anything else does nothing
	 * @return void
	 */
	private function mergeSiteFolder($hash)
	{
		$scan = \e107\Storage\SiteFolderScan::ofThisSite();
		$candidates = ($scan === null) ? array() : $scan->candidates();

		if(!isset($candidates[$hash]))
		{
			return;
		}

		$mes = e107::getMessage();
		$tp = e107::getParser();
		$active = $scan->active();

		\e107\System\ExecutionLimit::remove();

		$merge = new \e107\Storage\SiteFolderMerge($candidates[$hash], $active);
		$result = $merge->apply();

		e107::getCache()->clearAll('content');
		eRouter::clearCache();
		e107::getIPHandler()->regenerateFiles();

		$mes->addSuccess($tp->lanVars(defset('DBLAN_SITE_FOLDER_MERGED', "[x] file(s) moved from [y] into [z]."), array('x' => count($result['moved']), 'y' => $hash, 'z' => $active->hash())));

		if(!empty($result['collisions']))
		{
			$mes->addWarning($tp->lanVars(defset('DBLAN_SITE_FOLDER_COLLISIONS', "These files stayed in [x] because [y] already holds a file of the same name:"), array('x' => $hash, 'y' => $active->hash()))
				."<ul><li>".implode("</li><li>", array_map(array($tp, 'toHTML'), $result['collisions']))."</li></ul>");
		}

		if(!empty($result['failed']))
		{
			$failed = array();
			foreach($result['failed'] as $relative => $reason)
			{
				$failed[] = $tp->toHTML($relative.': '.$reason);
			}

			$mes->addError(defset('DBLAN_SITE_FOLDER_FAILED', "These files could not be moved:")."<ul><li>".implode("</li><li>", $failed)."</li></ul>");
		}

		$references = self::tablesWithRows($this->contentRowsContaining(array(e107::getFolder('media_base').$hash.'/', e107::getFolder('system_base').$hash.'/')));

		if(!empty($references))
		{
			$mes->addWarning($tp->lanVars(defset('DBLAN_SITE_FOLDER_CONTENT_REFERENCES', "Content still refers to the old folder by its full path in: [x]. Those entries need editing by hand."), array('x' => implode(', ', $references))));
		}
	}

	/**
	 * @param string $hash a candidate the scan listed; anything else does nothing
	 * @return void
	 */
	private function removeSiteFolder($hash)
	{
		$scan = \e107\Storage\SiteFolderScan::ofThisSite();
		$candidates = ($scan === null) ? array() : $scan->candidates();

		if(!isset($candidates[$hash]))
		{
			return;
		}

		$mes = e107::getMessage();
		$tp = e107::getParser();

		if($candidates[$hash]->tidy())
		{
			$mes->addSuccess($tp->lanVars(defset('DBLAN_SITE_FOLDER_REMOVED', "The folder [x] was removed."), array('x' => $hash)));
		}
		else
		{
			$mes->addError($tp->lanVars(defset('DBLAN_SITE_FOLDER_REMOVE_FAILED', "The folder [x] still holds files and was not removed."), array('x' => $hash)));
		}
	}

	/**
	 * Lists the content tables that still embed this site's own address over http://; it changes nothing.
	 *
	 * @return void
	 */
	private function httpContent()
	{
		$mes = e107::getMessage();
		$tp = e107::getParser();
		$needles = array();

		foreach(e107::normaliseTrustedHostList(array_merge(array(SITEURL, (string) e107::getPref('siteurl')), e107::normaliseTrustedHostList(e107::getPref('trusted_hosts')))) as $host)
		{
			$needles[] = 'http://'.$host.'/';
			$needles[] = 'http://www.'.$host.'/';
		}

		$rows = $this->contentRowsContaining($needles);
		$found = self::tablesWithRows($rows);

		if(empty($found))
		{
			$mes->addSuccess($tp->lanVars(DBLAN_HTTP_CONTENT_NONE, array('x' => implode(', ', array_keys($rows)))));
		}
		else
		{
			$mes->addWarning($tp->lanVars(DBLAN_HTTP_CONTENT_FOUND, array('x' => implode(', ', $found), 'y' => implode(', ', $needles))));
		}

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_HTTP_CONTENT, $mes->render());
	}

	/**
	 * @param array<string, int> $rows matching rows by table
	 * @return string[] 'table (rows)' for every table with a matching row
	 */
	private static function tablesWithRows(array $rows)
	{
		$found = array();

		foreach($rows as $table => $count)
		{
			if($count > 0)
			{
				$found[] = $table.' ('.$count.')';
			}
		}

		return $found;
	}

	/**
	 * Leaves out the core preferences' backup rows.
	 *
	 * @param string[] $needles
	 * @return array<string, int> how many rows of each content table this site has hold any of the needles, none when there are no needles
	 */
	private function contentRowsContaining(array $needles)
	{
		$sql = e107::getDb();
		$rows = array();

		foreach(self::$contentColumns as $table => $names)
		{
			if(!$sql->isTable($table))
			{
				continue;
			}

			$query = $sql->createQueryBuilder()->from($table);
			$expr = $query->expr();
			$matches = array();

			foreach($names as $column)
			{
				foreach($needles as $needle)
				{
					$matches[] = $expr->contains($column, $needle);
				}
			}

			if(empty($matches))
			{
				$rows[$table] = 0;
				continue;
			}

			$query->where($expr->anyOf(...$matches));

			if($table === 'core')
			{
				$query->andWhere($expr->not($expr->endsWith('e107_name', '_Backup')));
			}

			$rows[$table] = (int) $query->count();
		}

		return $rows;
	}

	/**
	 * @return string the developer-only form that creates a new site's tables under another prefix
	 */
	private function multiSiteCreateForm()
	{
		$mes = e107::getMessage();
		$frm = e107::getForm();

		e107::lan('core','installer');

		// Leave here until no longer experimental. - Should be placed inside lan_db.php and LANS renamed.
		define('LANINS_130', "Parked Domain");
		define('LANINS_131', "The parked domain which will become a new e107 website.");
		define('LANINS_132', "mydomain.com");
		define('LANINS_133', "This will create a fresh installation of e107 at the domain you specify. Using your server administration software (e.g. cPanel) - park your other domain on top of [x]");


		$config = e107::getMySQLConfig(); // prefix|server|user|password|defaultdb
		
		if(!isset($POST['create_multisite']))
		{
			$info = str_replace('[x]', e_DOMAIN, LANINS_133);
			$mes->addInfo($info);
		}
		
		$text = $frm->open('multisite')."
			<table class='table table-striped' >
			<tr>
					<td><label for='server'>".LANINS_130."</label></td>
					<td>
						<input class='tbox' type='text' placeholder='".LANINS_132."' id='domain' name='domain' autofocus size='40' value='' maxlength='100' required='required' />
						<span class='field-help'>".LANINS_131."</span>
					</td>
				</tr>
				";
			/*		
				$text .= "
				<tr>
					<td><label for='server'>".LANINS_024."</label></td>
					<td>
						<input class='tbox' type='text' id='server' name='server' autofocus size='40' value='localhost' maxlength='100' required='required' />
						<span class='field-help'>".LANINS_030."</span>
					</td>
				</tr>";
			*/
				$text .= "
				
				<tr>
					<td><label for='name'>".LANINS_025."</label></td>
					<td>
						<input class='tbox' type='text' name='name' id='name' size='40' value='".e107::getMySQLConfig('user')."' maxlength='100' required='required' />
						<span class='field-help'>".LANINS_031."</span>
					</td>
				</tr>
				
				<tr>
					<td><label for='password'>".LANINS_026."</label></td>
					<td>
						<input class='tbox' type='password' name='password' size='40' id='password' value='".e107::getMySQLConfig('password')."' maxlength='100'  />
						<span class='field-help'>".LANINS_032."</span>
					</td>
				</tr>
				";
			
				$text .= "
				<tr>
					<td><label for='db'>".LANINS_027."</label></td>
					<td class='input-inline'>
						<input type='text' name='db' size='20' id='db' value='' maxlength='100' required='required' />
						<label class='checkbox inline'><input type='checkbox' name='createdb' value='1' />".LANINS_028."</label>
						<span class='field-help'>".LANINS_033."</span>
					</td>
				</tr>";

			
				
				$text .= "
				
				<tr>
					<td><label for='prefix'>".LANINS_029."</label></td>
					<td>
						<input type='text' name='prefix' size='20' id='prefix' value='e107_'  pattern='[a-z0-9]*_$' maxlength='100' required='required' />
						<span class='field-help'>".LANINS_034."</span>
					</td>
				</tr>
	
	
			\n";	
		
		$text .= "
			
				<tr>
					<td><label for='u_name'>".LANINS_072."</label></td>
					<td>
						<input class='tbox' type='text' autofocus name='u_name' id='u_name' placeholder='admin' size='30' required='required' value='".e107::getParser()->attributeValue(USERNAME)."' maxlength='60' />
						<span class='field-help'>".LANINS_073."</span>
					</td>
				</tr>
				
				<tr>
					<td><label for='d_name'>".LANINS_074."</label></td>
					<td>
						<input class='tbox' type='text' name='d_name' id='d_name' size='30' placeholder='Administrator'  value='".e107::getParser()->attributeValue(USERNAME)."' maxlength='60' />
						<span class='field-help'>".LANINS_123."</span>
					</td>
				</tr>
				
				<tr>
					<td><label for='pass1'>".LANINS_076."</label></td>
					<td>
						<input type='password' name='pass1' size='30' id='pass1' value='' maxlength='60' required='required' />
						<span class='field-help'>".LANINS_124."</span>
					</td>
				</tr>
				
				<tr>
					<td><label for='pass2'>".LANINS_078."</label></td>
					<td>
						<input type='password' name='pass2' size='30' id='pass2' value='' maxlength='60' required='required' />
						<span class='field-help'>".LANINS_079."</span>
					</td>
				</tr>
				
				<tr>
					<td><label for='email'>".LANINS_080."</label></td>
					<td>
						<input type='text' name='email' size='30' id='email' required='required' placeholder='admin@mysite.com' value='".e107::getParser()->attributeValue(USEREMAIL)."' maxlength='100' />
					<span class='field-help'>".LANINS_081."</span>
					</td>
				</tr>
			</table>
			<div class='buttons-bar text-center'>
			".$frm->admin_button('create_multisite',1,'submit','Create New Site')."
			</div>
			\n";
		
		$text .= $frm->close();

		return "<h4>".defset('DBLAN_MULTISITE_CREATE', "Create a new site")." <span class='label label-warning'>".DBLAN_114."</span> <small>".$config['mySQLdefaultdb']."</small></h4>".$text;
	}


	/**
	 * @return db_verify
	 */
	private function dbVerify()
	{
		if($this->dbv === null)
		{
			require_once(e_HANDLER."db_verify_class.php");
			$this->dbv = new db_verify;
		}

		return $this->dbv;
	}

	/**
	 * SHOW TABLE STATUS rows for the tables under the connection's prefix, matched as {@see e_db::tables()} matches them; another install whose prefix begins with this one's is matched too.
	 *
	 * @param e_db $sql
	 * @return array[]
	 */
	private function ownTableStatus($sql)
	{
		$sql->execute('SHOW TABLE STATUS LIKE :prefix', array('prefix' => addcslashes($sql->mySQLPrefix, '\\%_').'%'));

		return $sql->rows();
	}

	/**
	 * The character set each table should carry, as db_verify settles it for this server, keyed by physical table name; a table db_verify does not know, and the `lan_` copy of one it does, take the base table's answer or utf8mb4.
	 *
	 * @param string[] $tables physical table names
	 * @return array physical table name => character set
	 * @throws Exception when the live schema cannot be read
	 */
	private function intendedCharsets(array $tables)
	{
		$intended = $this->dbVerify()->resolveAll();
		$charsets = array();

		foreach($tables as $table)
		{
			$logical = (string) substr($table, strlen(MPREFIX));
			$base = preg_replace('/^lan_[A-Za-z]+_/', '', $logical);

			$charsets[$table] = isset($intended[$base]) ? $intended[$base] : 'utf8mb4';
		}

		return $charsets;
	}

	/**
	 * @param string $collation as SHOW TABLE STATUS reports it
	 * @param string $charset
	 * @return bool whether the collation belongs to the character set, `utf8mb3` and `utf8` being one
	 */
	private static function sameCharset($collation, $charset)
	{
		$of = (string) substr((string) $collation, 0, (int) strpos((string) $collation . '_', '_'));

		return preg_replace('/^utf8mb3$/', 'utf8', $of) === preg_replace('/^utf8mb3$/', 'utf8', (string) $charset);
	}

	/**
	 * @param string $collation as SHOW TABLE STATUS reports it
	 * @param string $charset the one db_verify settled on
	 * @return bool
	 */
	private static function collationIsIntended($collation, $charset)
	{
		$intended = e107::getDb()->getPlatform()->getDefaultCollation($charset);

		return ($intended !== null) ? ($collation === $intended) : self::sameCharset($collation, $charset);
	}

	private function convertUTF8Form()
	{
		$mes 	= e107::getMessage();
		$frm 	= e107::getForm();
		$config = e107::getMySQLConfig();
		$sql 	= e107::getDb();
		$tp = e107::getParser();
		
		$rows = $this->ownTableStatus($sql);

		try
		{
			$intended = $this->intendedCharsets(array_column($rows, 'Name'));
		}
		catch(Exception $e)
		{
			$mes->addError($e->getMessage());
			e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_65.SEP.$config['mySQLdefaultdb'], $mes->render());

			return;
		}
		
		
		$text = "<table class='table adminlist'>
							<colgroup>
								<col style='width: auto' />
								<col style='width: auto' />
								<col style='width: auto' />
								<col style='width: auto' />
							</colgroup>
							<thead>
								<tr>
									
									<th>".DBLAN_78."</th>
									<th>".DBLAN_79."</th>
									<th>".DBLAN_80."</th>
									<th>".DBLAN_81."</th>
								</tr>
							</thead>
							<tbody>";
		
		
		
		$invalidCollations = false;	
		foreach($rows as $row)
		{
				if(in_array($row['Name'],$this->_utf8_exclude))
				{
					continue;
				}

				$valid = self::collationIsIntended($row['Collation'], $intended[$row['Name']]);

				$text .= "<tr>
					<td>".$row['Name']."</td>
					<td>".$row['Engine']."</td>
					<td>".$row['Collation']."</td>
					<td>".($valid ? defset('ADMIN_TRUE_ICON') : defset('ADMIN_FALSE_ICON'))."</td>
					</tr>";

				if(!$valid)
				{
					$invalidCollations = true;	
				}

		}
		
		$text .= "</tbody></table>";


		if($invalidCollations == true)
		{
			$message = str_replace('[database]', $config['mySQLdefaultdb'], DBLAN_82);
			$message .= '<br/>';
			$message .= DBLAN_83;
			$message .= '<br/>';
			$message .= '<br/>';
			$message .= DBLAN_84;
			$message .= '<ul>';
			$message .= '<li>'.DBLAN_85.'</li>';
			$message .= '<li>'.DBLAN_86.'</li>';
			$message .= '<li>'.DBLAN_87.'</li>';
			$message .= '<li>'.DBLAN_88.'</li>';
			$message .= '</ul>';

			$mes->add($tp->toHTML($message,true), E_MESSAGE_WARNING);
	
			$text .= "
				<form method='post' action='".e_SELF."' id='linkform'>
					<fieldset id='core-db-utf8-convert'>
						<legend class='e-hideme'>".DBLAN_89."</legend>
						<div class='buttons-bar center'>
							".$frm->admin_button('perform_utf8_convert', DBLAN_90,false,DBLAN_90,'class=btn-success&data-loading-text='.DBLAN_91)."
						</div>
					</fieldset>
				</form>";
			
		}
		else 
		{
			$mes->addSuccess(DBLAN_92);
		}


		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_65.SEP.$config['mySQLdefaultdb'], $mes->render().$text);

	}

	/**
	 * Converts the text columns of the site's tables to utf8mb4, and the default of the tables that have none to convert. Run it in strict mode: every statement can rebuild a table, and otherwise the server cuts text it no longer accepts.
	 *
	 * @param e_db $sql
	 * @param array[] $columns the columns to convert, by table name
	 * @return bool whether every table was converted
	 */
	private function convertTables($sql, array $columns)
	{
		$mes = e107::getMessage();
		$platform = $sql->getPlatform();
		$converted = true;

		foreach($columns as $table => $names)
		{
			try
			{
				$statements = $this->dbVerify()->utf8ConversionStatements($table, $names);
			}
			catch(InvalidArgumentException $e)
			{
				$mes->addError($e->getMessage());
				$converted = false;
				continue;
			}

			if(!$statements)
			{
				$mes->addError($table.' was not converted: the server does not state its definition.');
				$converted = false;
				continue;
			}

			$converted = $this->convertTable($sql, $statements) && $converted;
		}

		foreach($this->ownTableStatus($sql) as $row)
		{
			$table = $row['Name'];

			if($row['Collation'] === null || $row['Collation'] === $platform->getDefaultCollation('utf8mb4') || isset($columns[$table]) || in_array($table, $this->_utf8_exclude))
			{
				continue;
			}

			$query = "ALTER TABLE `".str_replace('`', '``', $table)."` DEFAULT CHARACTER SET ".$platform->compileCharsetAndCollation('utf8mb4');
			$converted = $this->runConversion($sql, $query) && $converted;
		}

		return $converted;
	}

	/**
	 * Converts one table's text columns. When the server refuses, the columns that went through binary get their definitions back; should it refuse that as well, they stay binary with every byte in place, and the page shows both errors.
	 *
	 * @param e_db $sql
	 * @param string[] $statements as {@see db_verify::utf8ConversionStatements()} returns them
	 * @return bool
	 */
	private function convertTable($sql, array $statements)
	{
		if($statements['binary'] !== '' && !$this->runConversion($sql, $statements['binary']))
		{
			return false;
		}

		$converted = $this->runConversion($sql, $statements['restore']);

		if(!$converted && $statements['undo'] !== '')
		{
			$this->runConversion($sql, $statements['undo']);
		}

		return $converted;
	}

	/**
	 * Runs one ALTER TABLE that changes columns or a default, and nothing else; a refusal is shown with the server's reason.
	 *
	 * @param e_db $sql
	 * @param string $query
	 * @return bool
	 */
	private function runConversion($sql, $query)
	{
		$mes = e107::getMessage();

		if(!preg_match('/^ALTER TABLE (?:`[A-Za-z0-9_]+` MODIFY|`[^`]+` DEFAULT CHARACTER SET) /', $query))
		{
			$mes->addError($query);

			return false;
		}

		if(!$sql->db_Query($query))
		{
			$mes->addError($query.'<br />'.htmlspecialchars($sql->getLastErrorText(), ENT_QUOTES, 'UTF-8'));

			return false;
		}

		$mes->addDebug($query);

		return true;
	}

	private function perform_utf8_convert()
	{
		$config = e107::getMySQLConfig();
		$dbtable = $config['mySQLdefaultdb'];

		//TODO Add a check to be sure the database is not already utf-8.
		// yep, needs more methods - possibly a class in e107_handler

		$sql = e107::getDb('utf8-convert');
		$mes = e107::getMessage();
		$collation = $sql->getPlatform()->getDefaultCollation('utf8mb4');
		$utf8mb4 = $sql->getPlatform()->compileCharsetAndCollation('utf8mb4');

		$ERROR = FALSE;

	//	if(!$sql->gen("USE information_schema;"))
	//	{
	//		$mes->add("Couldn't read information_schema", E_MESSAGE_ERROR);
	//		return;
	//	}
		
	
		$tables = array_column($this->ownTableStatus($sql), 'Name');

		try
		{
			$intended = $this->intendedCharsets($tables);
		}
		catch(Exception $e)
		{
			$mes->addError($e->getMessage());
			echo $mes->render();

			return;
		}

		$held = array_keys(array_diff($intended, array('utf8mb4')));
		$this->_utf8_exclude = array_merge($this->_utf8_exclude, $held);

		$columns = array();

		if($sql->execute("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE != 'VIEW' WHERE c.TABLE_SCHEMA = :schema AND c.COLLATION_NAME != :collation AND (c.DATA_TYPE LIKE '%char%' OR c.DATA_TYPE LIKE '%text%') ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION", array('schema' => $dbtable, 'collation' => $collation)))
		{
			while($row = $sql->fetch())
			{
				if(in_array($row['TABLE_NAME'], $tables, true) && !in_array($row['TABLE_NAME'], $this->_utf8_exclude))
				{
					$columns[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
				}
			}
		}
		else
		{
			$mes->addError($sql->getLastErrorText());
			$ERROR = TRUE;
		}

		$converted = $this->dbVerify()->inStrictMode($sql, function() use ($sql, $columns)
		{
			return $this->convertTables($sql, $columns);
		});

		if(!$converted)
		{
			$ERROR = TRUE;
		}

		//------------

		$lastQry = "ALTER DATABASE `".$dbtable."` DEFAULT CHARACTER SET ".$utf8mb4.";";

		if(!$sql->db_Query($lastQry))
		{
			$mes->add($lastQry, E_MESSAGE_ERROR);
		}
		elseif($ERROR != TRUE)
		{
			$message = DBLAN_93;

			$mes->add($message, E_MESSAGE_SUCCESS);
			$mes->addSuccess(DBLAN_94);
			$mes->addSuccess('$mySQLcharset   = "utf8mb4";');
			
		}

		echo $mes->render();
	}



	/**
	 * Delete selected preferences.
	 * @return null
	 */
	private function del_pref_val($mode='core')
	{
		$mes = e107::getMessage();

		$deleted_list = "";

		$config = $this->getPrefConfig($mode);

		// Single Pref Deletion	using button
		if(varset($_POST['delpref']))
		{
			$delpref = key($_POST['delpref']);
			if($config->remove($delpref))
			{
				$deleted_list .= "<li>".$delpref."</li>";
			}
		}

		// Multiple Pref deletion using checkboxes
		if(varset($_POST['delpref2']))
		{
			foreach($_POST['delpref2'] as $k => $v)
			{
				if($config->remove($k))
				{
					$deleted_list .= "<li>".$k."</li>";
				}
			}
		}

		if($deleted_list && $config->save())
		{
			$mes->add(LAN_DELETED."<ul>".$deleted_list."</ul>");
			e107::getCache()->clear();
		}

		return null;

	}

	private function delete_plugin_entry()
	{

		$mes = e107::getMessage();
		$sql = e107::getDb();

		$del = array_keys($_POST['delplug']);
		if($sql->createQueryBuilder()->delete('plugin')
			->where('plugin_id', (int) $del[0])->execute())
		{
			$mes->add(LAN_DELETED, E_MESSAGE_SUCCESS);
		}
		else
		{
			$mes->add(LAN_DELETED_FAILED, E_MESSAGE_WARNING);
		}

	}


	/**
	 * Render Options
	 * @return null
	 */
	private function render_options()
	{

		$mes = e107::getMessage();
		$tp = e107::getParser();
		
		$text = "
		<form method='post' action='".e_SELF."' id='core-db-main-form'>
			<fieldset id='core-db-plugin-scan'>
			<legend class='e-hideme'>".DBLAN_10."</legend>
				<table class='table table-striped adminlist'>
				<colgroup>
					<col style='width: 60%' />
					<col style='width: 40%' />
				</colgroup>
				<tbody>";
				
		$text = "<div class='row'>";


		foreach($this->_options as $key=>$val)
		{
			$url = db_modeUrl($key, '&amp;');

			$text .= "<div class='col-md-6 col-lg-4' style='height:80px; padding-bottom:10px'>
			<a class='btn btn-default btn-secondary btn-lg btn-large pull-left' style='margin-right:10px' href='".$url."' title=\"".$val['label']."\">".$tp->toGlyph($val['icon'], ['fw'=>true, 'size'=>'2x'])."</a>
			<h4 style='margin-bottom:3px'><a href='".$url."' title=\"".$val['label']."\">".$val['label']."</a></h4><small>".$val['diz']."</small>
			</div>";
		
		}
/*
		$text .= "

				</tbody>
				</table>";
		// $text .= "<div class='buttons-bar center'>
					// ".$frm->admin_button('trigger_db_execute', DBLAN_51, 'execute')."
				// </div>";
		$text .= "
			</fieldset>
		</form>
		";
*/
		e107::getRender()->tablerender(DBLAN_10, $mes->render().$text);

		return null;
	}


	/**
	 * Import XML Form
	 * @return null
	 */
	private function importForm()
	{
		 // Get largest allowable file upload

		$frm = e107::getSingleton('e_form');
		$mes = e107::getMessage();

				require_once(e_HANDLER.'upload_handler.php');
				  $max_file_size = get_user_max_upload();

				  $text = "
					<form enctype='multipart/form-data' method='post' action='".e_SELF."?mode=".$_GET['mode']."'>
	                <table class='table adminform'>
	                	<colgroup>
	                		<col class='col-label' />
	                		<col class='col-control' />
	                	</colgroup>


					<tbody>
					<tr>
					<td>".LAN_UPLOAD."</td>
					<td>
						<input type='hidden' name='MAX_FILE_SIZE' value='{$max_file_size}' />
						<input class='tbox' type='file' name='file_userfile[]' accept='text/xml' size='50' />
					</td>
					</tr>
					</tbody>
					</table>

					<div class='center buttons-bar'>";
	                $text .= $frm->admin_button('upload', LAN_UPLOAD, 'submit', LAN_UPLOAD);

					$text .= "
					</div>

					</form>\n";


		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_59, $mes->render().$text);

		return null;
	}

	/**
	 * Export XML Dump
	 * @return null
	 */
	private function exportXmlForm()
	{
		$mes = e107::getMessage();
		$frm = e107::getSingleton('e_form');

		$text = "<form method='post' action='".e_SELF."?".e_QUERY."' id='core-db-export-form'>
			<fieldset id='core-db-export'>
			<legend class='e-hideme'>".DBLAN_95."</legend>
				<table class='table adminlist'>
				<colgroup>
					<col style='width: 80%' />
					<col style='width: 20%' />
				</colgroup>
				<thead>
				<tr>
					<th class='form-inline'>".$frm->checkbox_toggle('check-all-verify', 'xml_prefs')." &nbsp;".LAN_PREFS."</th>
					<th class='right'>".DBLAN_98."</th>

				</tr>
				</thead>
				<tbody>

				";

					$pref_types  = e107::getConfig()->aliases;
					unset($pref_types['core_old'], $pref_types['core_backup']);
			//		$exclusions = array('core_old'=>1,'core_backup'=>1);
				//	$filteredprefs = array_diff($pref_types,$exclusions);

					foreach($pref_types as $key=>$description)
					{
						$data = e107::getConfig($key)->getPref();

						$rows = count($data);

						$checked = (vartrue($_POST['xml_prefs'][$key]) == $key) ? 1: 0;

						$text .= "<tr>
							<td>
								".$frm->checkbox("xml_prefs[".$key."]", $key, $checked, array('label'=>LAN_PREFS.": ".$key))."
							</td>
							<td class='text-right'>".intval($rows)."</td>

							</tr>";

					}


					// Plugin Preferences ----------------------------
					$pluglist = e107::pref('core','plug_installed');

					$text .= "</tbody><thead><tr>
					<th class='form-inline'>".$frm->checkbox_toggle('check-all-verify', 'xml_plugprefs')." &nbsp;Plugin ".LAN_PREFS."</th>
					<th class='right'>".DBLAN_98."</th>

					</tr></thead><tbody>";

					ksort($pluglist);

					foreach($pluglist as $plug=>$ver)
					{
						$data = e107::getPlugConfig($plug)->getPref();

						$key = $plug;

						$checked = false;

						if(!empty($data))
						{
							$rows = count($data);

							$text .= "<tr>
							<td>
								".$frm->checkbox("xml_plugprefs[".$key."]",$key, $checked, array('label'=>LAN_PREFS.": ".$key))."
							</td>
							<td class='text-right'>".$rows."</td>

							</tr>";
						}
					}


				// theme preferences
					$sitetheme = e107::pref('core','sitetheme'); // currently just sitetheme, but could easily be expanded.
					$themelist = array($sitetheme);

					$text .= "</tbody><thead><tr>
					<th class='form-inline'>".$frm->checkbox_toggle('check-all-verify', 'xml_plugprefs')." &nbsp;Theme ".LAN_PREFS."</th>
					<th class='right'>".DBLAN_98."</th>

					</tr></thead><tbody>";

				//	ksort($themelist);

					foreach($themelist as $plug)
					{
						$data = e107::getThemeConfig($plug)->getPref();

						$key = $plug;

						$checked = false;

						if(!empty($data))
						{
							$rows = count($data);

							$text .= "<tr>
							<td>
								".$frm->checkbox("xml_themeprefs[".$key."]",$key, $checked, array('label'=>LAN_PREFS.": ".$key))."
							</td>
							<td class='text-right'>".$rows."</td>

							</tr>";
						}
					}




					$text .= "</tbody>
				</table>
				<table class='table adminlist'>
				<colgroup>
					<col style='width: 80%' />
					<col style='width: 20%' />
				</colgroup>
				<thead>
				<tr>
					<th class='form-inline'>".$frm->checkbox_toggle('check-all-verify', 'xml_tables')." &nbsp;".DBLAN_97."</th>
					<th class='right'>".DBLAN_98."</th>

				</tr>
				</thead>
				<tbody>\n";

					$tables = table_list();

					foreach($tables as $name=>$count)
					{
						$checked = (vartrue($_POST['xml_tables'][$name]) == $name) ? 1: 0;
						$text .= "<tr>
							<td>
								".$frm->checkbox("xml_tables[".$name."]", $name, $checked, array('label'=>DBLAN_99." ".$name)).
							"</td>
							<td class='right'>".$count."</td>
						</tr>";
					}

					$text .="

					</tbody>
				</table>

				<table class='table adminlist'>
				<colgroup>
					<col style='width: 80%' />
					<col style='width: 20%' />
				</colgroup>
				<thead>
				<tr>
					<th colspan='2'>".LAN_OPTIONS."</th>
				</tr>
				</thead>
				<tbody>
				<tr>
						<td colspan='2'>";
						$checked = (vartrue($_POST['package_images'])) ? 1: 0;
						$text .= $frm->checkbox("package_images",'package_images', $checked)." ".DBLAN_100." <i>".e107::getParser()->replaceConstants(EXPORT_PATH)."</i>

						</td>
					</tr>
				</tbody>
				</table>

				<div class='buttons-bar center'>
					".$frm->admin_button('exportXmlFile', DBLAN_101, 'other')."
				</div>
			</fieldset>
		</form>	";


		// display differences between default and core prefs.
/*
		$corePrefs = e107::pref('core');

		$defaultArray = e107::getXml()->loadXMLfile(e_CORE."xml/default_install.xml", 'advanced');
		$defaultPrefs = e107::getXml()->e107ImportPrefs($defaultArray);

		$text .= "<table class='table'>";
		foreach($defaultPrefs as $k=> $val)
		{
			if($val ==  $corePrefs[$k] || substr($k,-5) === '_list' || substr($k,0,9) == 'sitetheme')
			{
				continue;
			}


			$text .= "<tr>
				<td>".$k."</td>
				<td>".print_a($val,true)."<td><td>".print_a($corePrefs[$k],true)."</td>
				</tr>";

		}
		$text .= "</table>";
*/


		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_102,$mes->render(). $text);

		return null;
	}

	/**
	 * Import XML Dump
	 * @return null
	 */
	private function importXmlFile()
	{
		$ret = e107::getSingleton('xmlClass')->e107Import($_FILES['file_userfile']['tmp_name'][0]);

		foreach($ret['success'] as $table)
		{
			e107::getMessage()->addSuccess(DBLAN_103." $table");
		}

		foreach($ret['failed'] as $table)
		{
			e107::getMessage()->addError(DBLAN_104." $table");
		}

		return null;
	}

	/**
	 * Optimize SQL
	 * @return null
	 */
	private function optimizesql()
	{
		$mes = e107::getMessage();
		$tp = e107::getParser();
		$optimized = true;

		foreach(e107::getDb()->tables() as $table)
		{
			if(($reason = $this->optimizeOne($table)) !== null)
			{
				$mes->addError($tp->lanVars(defset('DBLAN_OPTIMIZE_TABLE_FAILED', 'Table [x] was not optimized: [y]'),
					array('x' => htmlspecialchars(MPREFIX.$table, ENT_QUOTES, 'UTF-8'), 'y' => htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'))));
				$optimized = false;
			}
		}

		if($optimized)
		{
			$mes->addSuccess($tp->lanVars(DBLAN_11, e107::getMySQLConfig('defaultdb')));
		}

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_7, $mes->render());

		return null;
	}

	/**
	 * @param string $table logical table name, as {@see \e107\Database\ConnectionInterface::tables()} lists it
	 * @return string|null why the table was not optimized, or null when it was
	 */
	private function optimizeOne($table)
	{
		$sql = e107::getDb();

		try
		{
			$result = $sql->schema()->optimizeTable($table);
		}
		catch(InvalidArgumentException $e)
		{
			return $e->getMessage();
		}

		if($result === false)
		{
			return $sql->getLastErrorText();
		}

		foreach($sql->rows() as $row)
		{
			if(strcasecmp($row['Msg_type'], 'error') === 0)
			{
				return $row['Msg_text'];
			}
		}

		return null;
	}

	private function getPrefConfig($type)
	{
		if(strpos($type,'plugin_') === 0)
		{
			$config = e107::getPlugConfig((string) substr($type,7));
		}
		elseif(strpos($type,'theme_') === 0)
		{
			$config = e107::getThemeConfig((string) substr($type,6));
		}
		else
		{
			$config = e107::getConfig($type);
		}

		return $config;

	}

	/**
	 * Fetch core config rows whose e107_name starts with the given LIKE prefix.
	 * The prefix is a trusted, static caller-supplied pattern (e.g. 'plugin_'),
	 * bound verbatim as a LIKE pattern.
	 *
	 * @param string $prefix LIKE pattern prefix, '%' is appended.
	 * @return array list of rows, each with an 'e107_name' key.
	 */
	private function getConfigNamesByPrefix($prefix)
	{
		$qb = e107::getDb()->createQueryBuilder();

		return $qb->select('e107_name')->from('core')
			->where($qb->expr()->like('e107_name', $prefix.'%'))
			->orderBy('e107_name')
			->fetchAll();
	}

	/**
	 * Preferences Editor
	 * @param string $type
	 * @return string text for display
	 */
	private function pref_editor($type='core')
	{

		global $e107;
		$frm = e107::getForm();
		$mes = e107::getMessage();
		$tp = e107::getParser();
		$pref = e107::getPref();


		$config = $this->getPrefConfig($type);

		$spref = $config->getPref();

		ksort($spref);

		$text = "
				<form method='post' action='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=".$type."' id='pref_edit'>
					<fieldset id='core-db-pref-edit'>
						<legend class='e-hideme'>".DBLAN_20."</legend>";

		$text .= "<select class='tbox form-control input-large' name='type_select' onchange='urljump(this.options[selectedIndex].value)' >
		<option value='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=core'>Core</option>\n
		<option value='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=search'>Search</option>
		<option value='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=notify'>Notify</option>\n";

	//	e107::getConfig($type)->aliases
		$text .= '<optgroup label="'.LAN_PLUGIN.'">';
		foreach($this->getConfigNamesByPrefix('plugin_') as $row)
		{
			$label = str_replace("plugin_","",$row['e107_name']);
			$key = $row['e107_name'];
			$selected = (varset($_GET['type'])==$key) ? "selected='selected'" : "";
			$text .= "<option value='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=".$key."' {$selected}>".ucwords($label)."</option>\n";
		}
		$text .= '</optgroup>';

		$text .= '<optgroup label="'.LAN_THEME.'">';
		foreach($this->getConfigNamesByPrefix('theme_') as $row)
		{
			$label = str_replace("theme_","",$row['e107_name']);
			$key = $row['e107_name'];
			$selected = (varset($_GET['type'])==$key) ? "selected='selected'" : "";
			$text .= "<option value='".e_ADMIN."db.php?mode=".$_GET['mode']."&amp;type=".$key."' {$selected}>".ucwords($label)."</option>\n";
		}
		$text .= '</optgroup>';

		$text .= "</select></div>
						<table class='table adminlist'>
							<colgroup>
								<col style='width: 5%' />
								<col style='width: 20%' />
								<col style='width: 70%' />
								<col style='width: 5%' />
							</colgroup>
							<thead>
								<tr>
									<th class='center'>".LAN_DELETE."</th>
									<th>".DBLAN_17."</th>
									<th>".DBLAN_18."</th>
									<th class='center last'>".LAN_OPTIONS."</th>
								</tr>
							</thead>
							<tbody>
			";

		foreach($spref as $key => $val)
		{
			if(is_array($val))
			{
				$varView = deftrue('e_DEBUG') ? var_export($val, true): print_r($val, true);
				$ptext = "<pre>".htmlentities($varView)."</pre>" ;
			}
			else
			{
				$ptext = htmlspecialchars($val, ENT_QUOTES, 'utf-8');
			}

			$ptext = $tp->textclean($ptext, 80);

			$text .= "
				<tr>
					<td class='center autocheck e-pointer'>".$frm->checkbox("delpref2[$key]", 1)."</td>
					<td>{$key}</td>
					<td>{$ptext}</td>
					<td class='center'>".$frm->submit_image("delpref[$key]", LAN_DELETE, 'delete', LAN_CONFIRMDEL." [$key]")."</td>
				</tr>
				";
		}

		$text .= "
							</tbody>
						</table>
						<div class='buttons-bar center'>
							".$frm->admin_button('delpref_checked', LAN_DELCHECKED, 'delete')."
							".$frm->admin_button('back', LAN_BACK, 'back')."
							<input type='hidden' name='pref_type' value='".$type."' />
						</div>
					</fieldset>
				</form>\n\n";

		if(strpos($type,'plugin_') === 0)
		{
			$caption = LAN_PLUGIN . SEP . ucfirst((string) substr($type,7));
		}
		elseif(strpos($type,'theme_') === 0)
		{
			$caption = LAN_THEME . SEP . ucfirst((string) substr($type,6));
		}
		else
		{
			$caption = ucwords($type);
		}


		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_20.SEP.$caption, $mes->render().$text);

		return $text;
	}

	/**
	 * Preferences Editor
	 * @return null
	 */
	private function scan_override()
	{
		$pref = e107::getPref();		
		$mes = e107::getMessage();
		$f = e107::getFile();
		$config = e107::getConfig();


		$fList = $f->get_files(e_CORE.'override/shortcodes/single', '\.php$');
		$scList = array();
		if(count($fList))
		{
			foreach($fList as $file)
			{
				$scList[] = strtoupper((string) substr($file['fname'], 0, -4));
			}
			$scList = implode(',', $scList);
		}
		$config->set('sc_override', $scList)->save(false);
		
		// core batch overrides
		$fList = $f->get_files(e_CORE.'override/shortcodes/batch', '\.php$');
		$scList = array();
		if(count($fList))
		{
			foreach($fList as $file)
			{
				$scList[] = (string) substr($file['fname'], 0, -4);
			}
			$scList = implode(',', $scList);
		}
		
		$config->set('sc_batch_override', $scList)->save(false);
		//$pref['sc_override'] = $scList;
		//save_prefs();
	//	$mes->add(DBLAN_57.':<br />'.$pref['sc_override'], E_MESSAGE_SUCCESS);
		e107::getRender()->tablerender(
			'<strong>'.DBLAN_56, DBLAN_57.':</strong> '
			.($config->get('sc_override') ? '<br />'.$config->get('sc_override') : DBLAN_106)
			.'<br /><br /><strong>'.DBLAN_105.'</strong>'
			.($config->get('sc_batch_override') ? '<br />'.$config->get('sc_batch_override') : DBLAN_106)
		);
	}



	/**
	 * Plugin Folder Scanner
	 * @return null
	 */
	private function plugin_viewscan($mode = 'update')
	{
		$error_messages = array(0 => DBLAN_31, 1 => LAN_ERROR, 2 => DBLAN_33, 3 => DBLAN_34);
	//	$error_image = array("integrity_pass.png", "integrity_fail.png", "warning.png", "blank.png");
		$error_glyph = array(ADMIN_TRUE_ICON, ADMIN_FALSE_ICON, ADMIN_WARNING_ICON,"<i style='display:inline-block;width:17px;height:16px;'> </i>");
		$error_type = array('warning'=>2, 'error'=>1);


		global $e107;
		$sql = e107::getDb();
		$tp = e107::getParser();
		$frm = e107::getForm();
		$mes = e107::getMessage();

	//	require_once (e_HANDLER."plugin_class.php");
	//	$ep = new e107plugin();
	//	$ep->update_plugins_table($mode); // scan for e_xxx changes and save to plugin table.
	//	$ep->save_addon_prefs($mode); // generate global e_xxx_list prefs from plugin table.

		$mes->add(DBLAN_23, E_MESSAGE_SUCCESS);
		$mes->add("<a href='".e_SELF."'>".LAN_BACK."</a>", E_MESSAGE_SUCCESS);
		$mes->add(DBLAN_30);

		$text = "
				<form method='post' action='".e_ADMIN."db.php?mode=".$_GET['mode']."' id='plug_edit'>
					<fieldset id='core-db-plugin-scan'>
						<legend class='e-hideme'>".ADLAN_CL_7."</legend>
						<table class='table adminlist'>
							<colgroup>
								<col style='width: 20%' />
								<col style='width: 20%' />
								<col style='width: 35%' />
								<col style='width: 25%' />
							</colgroup>
							<thead>
								<tr>
									<th>".LAN_NAME."</th>
									<th>".DBLAN_25."</th>
									<th>".DBLAN_26."</th>
									<th class='center last'>".DBLAN_27."</th>
								</tr>
							</thead>
							<tbody>
			";


		$plg = e107::getPlug()->clearCache();

		$plg->buildAddonPrefLists();

		$plgClass = e107::getPlugin();


		foreach($plg->getDetected() as $folder)
		{
			$plg->load($folder);
			$plgClass->plugFolder = $folder;
			// Uninstalled plugins take the 'uninstall' branch so no stale lan_log_list entry
			// survives the scan. https://github.com/e107inc/e107/issues/5709
			$plgClass->XmlLanguageFiles($plg->isInstalled() ? 'refresh' : 'uninstall');

			$name   = $plg->getName();
			$addons = $plg->getAddons();

				$text .= "
								<tr>
									<td>".$name."</td>
	               					<td>".$folder."</td>
									<td>";

				if(!empty($addons))
				{

					foreach(explode(',', $addons) as $this_addon)
					{
						$ret_code = 3; // Default to 'not checked
						if((strpos($this_addon, 'e_') === 0) || (substr($this_addon, - 4, 4) == '_sql'))
						{
							$ret_code = $plg->getAddonErrors($this_addon); // See whether spaces before opening tag or after closing tag
						}
						elseif(strpos($this_addon, 'sc_') === 0)
						{
							$this_addon = substr($this_addon, 3). ' (sc)';
						}

						if(!is_numeric($ret_code))
						{
							$errorMessage = $ret_code['msg'];
							$ret_code = $error_type[$ret_code['type']];
						}
						else
						{
							$errorMessage  = $error_messages[$ret_code];
						}

						$text .= "<span class='clear e-tip' style='cursor:pointer' title='".$errorMessage."'>";
						$text .= $error_glyph[$ret_code]."&nbsp;";

						$text .= trim($this_addon); // $ret_code - 0=OK, 1=content error, 2=access error
						$text .= "</span><br />";
					}
				}


				$text .= "	</td>
								<td class='center'>";

				$text .= ($plg->isInstalled() === true) ? "<span class='label label-warning'>".DBLAN_27."</span>" : " ";


				$text .= " </td>
							</tr>
				";


		}



		$text .= "
							</tbody>
						</table>
					</fieldset>
				</form>
			";

		e107::getRender()->tablerender(DBLAN_10.SEP.DBLAN_22, $mes->render().$text);

		return null; 
	}




}

//XXX - what is this for (backup core)? <input type='hidden' name='sqltext' value='{$sqltext}' />

/**
 * @param string $mode value of $_GET['mode']
 * @return bool whether the mode acts on this request and so must present an e-token
 */
function db_modeNeedsToken($mode)
{
	$acting = array('correct_perms', 'db_update', 'optimize_sql', 'plugin_scan', 'sc_override_scan');

	if(e_AJAX_REQUEST)
	{
		$acting[] = 'backup';
	}

	return in_array($mode, $acting, true);
}

/**
 * @param string $mode value for $_GET['mode']
 * @param string $sep query-string separator, '&amp;' where the result lands in markup
 * @return string
 */
function db_modeUrl($mode, $sep)
{
	$url = e_SELF."?mode=".$mode;

	return db_modeNeedsToken($mode) ? $url.$sep."e-token=".defset('e_TOKEN') : $url;
}

function db_adminmenu() //FIXME - has problems when navigation is on the LEFT instead of the right. 
{
	global $st;

	$var = array();

	foreach($st->_options as $key=>$val)
	{
		$var[$key]['text'] = $val['label'];
		$var[$key]['link'] = db_modeUrl($key, '&');
		$var[$key]['image_src'] = $val['icon'];
	}

	$caption = "<span>".DBLAN_10."</span>";

	$var['_extras_']['icon'] = e107::getParser()->toIcon('e-database-24');

	e107::getNav()->admin($caption, $_GET['mode'], $var);
}


/**
 * Export XML File and Copy Images.
 * @param object $prefs
 * @param object $tables
 * @param object $debug [optional]
 * @return bool|null
 */
function exportXmlFile($prefs,$tables=array(),$plugPrefs=array(), $themePrefs=array(), $package=FALSE,$debug=FALSE)
{
	$xml = e107::getXml();
	$tp = e107::getParser();
	$mes = e107::getMessage();

	$desinationFolder = null;

	if(vartrue($package))
	{

		$xml->convertFilePaths = TRUE;
		$xml->modifiedPrefsOnly = true;
		$xml->filePathDestination = EXPORT_PATH;
		$xml->filePathPrepend = array(
			'news_thumbnail'	=> "{e_IMAGE}newspost_images/"
		);


		$desinationFolder = $tp->replaceConstants($xml->filePathDestination);

		if(!is_writable($desinationFolder))
		{
			$message = str_replace('[folder]', $desinationFolder, DBLAN_107);
			$mes->add($message, E_MESSAGE_ERROR);
			return false ;
		}
	}

	$mode = ($debug === true) ? array( "debug" =>1) : null;

	if($xml->e107Export($prefs,$tables,$plugPrefs, $themePrefs, $mode))
	{
		$mes->add(DBLAN_108." ".$desinationFolder."install.xml", E_MESSAGE_SUCCESS);
		if(varset($xml->fileConvertLog))
		{
			foreach($xml->fileConvertLog as $oldfile)
			{
				$file = basename($oldfile);
				$newfile = $desinationFolder.$file;
				if($oldfile == $newfile || (copy($oldfile,$newfile)))
				{
					$mes->add(DBLAN_109." ".$newfile, E_MESSAGE_SUCCESS);
				}
				elseif(!file_exists($newfile))
				{
					$mes->add(DBLAN_110." ".$newfile, E_MESSAGE_ERROR);
				}
			}
		}

	}

	return null;
}



function table_list()
{
	// grab default language lists.
	//TODO - a similar function is in db_verify.php. Should probably all be moved to mysql_class.php.

	$exclude = array();
	$exclude[] = "core";
	$exclude[] = "rbinary";
	$exclude[] = "parser";
	$exclude[] = "tmp";
	$exclude[] = "online";
	$exclude[] = "upload";
	$exclude[] = "user_extended_country";
//	$exclude[] = "plugin";

	$coreTables = e107::getDb()->tables('nolan');

	$tables = array_diff($coreTables,$exclude);

	$tabs = array();

	foreach($tables as $e107tab)
	{
		$count = (int) e107::getDb()->createQueryBuilder()->from($e107tab)->count();

		if(!empty($count))
		{
			$tabs[$e107tab] = $count;
		}
	}

	return $tabs;
}




?>
