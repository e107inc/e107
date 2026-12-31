<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * User settings modify
 *
 * $Source: /cvs_backup/e107_0.8/usersettings.php,v $
 * $Revision$
 * $Date$
 * $Author$
 *
*/

use e107\Database\QueryBuilder;
use e107\Database\SqlFragment;

/*
Notes:
Uses $udata initially, later curVal to hold current user data
*/

require_once ('class2.php');

define("US_DEBUG",FALSE);
//define('US_DEBUG', false);


if (!USER)
{	// Must be logged in to change settings
	e107::redirect();
	exit();
}

if (is_numeric(e_QUERY) && e107::getUser()->checkAdminPerms('4'))
{
	e107::redirect(e_ADMIN_ABS.'users.php?mode=main&action=edit&id='.(int) e_QUERY);
	exit();
}

if (e_QUERY && e_QUERY != "update" && substr(e_QUERY, 0, 4) !== 'del=')
{
	header('location:'.e_BASE.'usersettings.php');
	exit();
}

e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_user.php');		// Generic user-related language defines
e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_usersettings.php');

$ue = e107::getUserExt(); // needed by shortcodes for now.

require_once (e_HANDLER.'ren_help.php');
// require_once (e_HANDLER.'user_handler.php');
require_once(e_HANDLER.'validator_class.php');



class usersettings_front // Begin Usersettings rewrite.
{
	/** Session key holding a change awaiting confirmation of the current password. */
	const PENDING_CHANGE = 'usersettings_pending_change';

	/** Pattern of the code an account deletion confirmation link carries. */
	const DELETE_CODE_PATTERN = '#**************************************************************************#';


	private $template = array();
	private $sc = null;


	/**
	 * usersettings_front constructor.
	 */
	function __construct()
	{

		global $USERSETTINGS_EDIT, $USER_EXTENDED_CAT, $USEREXTENDED_FIELD, $REQUIRED_FIELD;

		$bcDefs = array(
			'LAN_418'   => 'LAN_USET_31',
			'LAN_7'     => 'LAN_USER_01',
			'LAN_8'     => 'LAN_USER_80',
			'LAN_9'     => 'LAN_USER_81',
			'LAN_10'    => 'LAN_USER_82',
			'LAN_112'   => 'LAN_USER_60',
			'LAN_113'   => 'LAN_USER_83',
			'LAN_114'   => 'LAN_USER_84',
			'LAN_120'   => 'LAN_USER_71', // Signature
			'LAN_152'   => 'LAN_USET_24',
			'LAN_153'   => 'LAN_USET_25',
			'LAN_154'   => 'LAN_USET_37',
			'LAN_308'   => 'LAN_USER_63',
			'LAN_401'   => 'LAN_USET_23',
			'LAN_404'   => 'LAN_USET_32',
			'LAN_414'   => 'LAN_USET_27',
			'LAN_415'   => 'LAN_USET_26',
			'LAN_420'   => 'LAN_USER_07', // Avatar
			'LAN_421'   => 'LAN_USET_33',
			'LAN_422'   => 'LAN_USET_34',
			'LAN_423'   => 'LAN_USET_35',
			'LAN_424'   => 'LAN_USET_36',
			'LAN_425'   => 'LAN_USER_06',
			'LAN_426'   => 'LAN_USET_28',
			'LAN_433'   => '',
			'LAN_434'   => '',
			'LAN_435'   => '',
			'LAN_122'   => 'UE_LAN_TIMEZONE',
			'LAN_CUSTOMTITLE'   => 'LAN_USER_04'

		);


		e107::getLanguage()->bcDefs($bcDefs);

		$template = e107::getCoreTemplate('usersettings', '', true, true);

		$legacyTemplate = array(
			'USERSETTINGS_EDIT'  => vartrue($USERSETTINGS_EDIT, varset($template['USERSETTINGS_EDIT'], '')),
			'USER_EXTENDED_CAT'  => vartrue($USER_EXTENDED_CAT, varset($template['USER_EXTENDED_CAT'], '')),
			'USEREXTENDED_FIELD' => vartrue($USEREXTENDED_FIELD, varset($template['USEREXTENDED_FIELD'], '')),
			'REQUIRED_FIELD'     => vartrue($REQUIRED_FIELD, varset($template['REQUIRED_FIELD'], '')),
		);

		$usersettings_shortcodes = e107::getScBatch('usersettings');
		$usersettings_shortcodes->wrapper('usersettings/edit');
		$usersettings_shortcodes->legacyTemplate = $legacyTemplate;

		$this->sc = $usersettings_shortcodes;
		$this->template = array(
			'message'           => "{MESSAGE}",
			'message_caption'   => LAN_OK,
			'edit_caption'      => LAN_USET_39,
			'edit'              => vartrue($legacyTemplate['USERSETTINGS_EDIT'], varset($template['edit'], '')),
		);




		e107::js('footer-inline',"
			function addtext_us(sc)
			{
				document.getElementById('dataform').image.value = sc;
			}
		");

	}

	/**
	 * @param $id
	 * @return mixed
	 */
	private function getTemplate($id)
	{
		return $this->template[$id];
	}
	
	
	
	private function sendDeleteConfirmationEmail()
	{
		$tp = e107::getParser();

		$message = defset('LAN_USET_52', "A confirmation email has been sent to [x]. Please click the link in the email to permanently delete your account."); // Load LAN with fall-back.
		$subject = defset("LAN_USET_53", "Account Removal Confirmation"); // Load LAN with fall-back.
		$caption = defset('LAN_USET_54', "Confirmation Email Sent"); // Load LAN with fall-back.

		$hash = e107::getUserSession()->generateRandomString(self::DELETE_CODE_PATTERN);

		$link = $this->deleteLink($hash);

		$text = LAN_USET_55; // "Please click the following link to complete the deletion of your account.";
		$text .= "<br /><br />";
		$text .= "<a href='".$link."' target='_blank'>".$link."</a>";


		$eml = array(
			'subject' 		=> $subject,
			'html'			=> true,
			'priority'      => 1,
			'template'		=> 'default',
			'body'			=> $text,
		);

		if(e107::getEmail()->sendEmail(USEREMAIL,USERNAME, $eml) === true)
		{
			e107::getDb()->createQueryBuilder()->update('user')
				->set('user_sess', $hash)
				->where('user_id', USERID)
				->execute();

			$alert = $tp->lanVars($message, $tp->attributeValue(USEREMAIL));
			return e107::getMessage()->setTitle($caption, E_MESSAGE_INFO)->addInfo($alert)->render();

		}

		return e107::getMessage()->addError(defset('LAN_USET_DELETE_EMAIL_UNSENT', "Your account has not been deleted, because the confirmation email could not be sent. Try again later, or contact the site administrator."))->render();



	}

/*
	private function processUserDeleteFields($vars)
	{
		$qry = array();

		foreach($vars as $field => $var)
		{



		}

		return $qry;
	}*/


	/**
	 * @param string $code a code {@see UserHandler::generateRandomString()} made from DELETE_CODE_PATTERN
	 * @return string the address that asks to delete the signed-in account with $code
	 */
	private function deleteLink($code)
	{
		return SITEURL.'usersettings.php?del='.$code;
	}

	/** Forget each uploaded file the site does not take from members, so that nothing stores it. */
	private function discardUploadsNotAllowed()
	{
		$allowed = array_filter(array('avatar' => e107::getPref('avatar_upload'), 'photo' => e107::getPref('photo_upload')));

		foreach (varset($_FILES['file_userfile'], array()) as $part => $values)
		{
			$_FILES['file_userfile'][$part] = array_intersect_key((array) $values, $allowed);
		}
	}

	/** Forget a posted display name or signature that the settings form does not offer this member, so that nothing saves it. */
	private function discardFieldsNotOffered()
	{
		$userMethods = e107::getUserSession();

		if (!$userMethods->mayChooseDisplayName())
		{
			unset($_POST['username']);
		}

		if (!$userMethods->maySetSignature())
		{
			unset($_POST['signature']);
		}
	}

	/** Whether the site lets members delete their own accounts. */
	private function removalAllowed()
	{
		return e107::getPref('del_accu') == 1;
	}

	/**
	 * @return string
	 */
	private function removalDisabled()
	{
		return e107::getMessage()->addError(defset('LAN_USET_DELETE_DISABLED', "Your account has not been deleted, because members cannot delete their own accounts on this site."))->render();
	}

	/**
	 * @param mixed $code the del value of a deletion link
	 * @return bool whether it is the code mailed to the signed-in account
	 */
	private function isOwnDeleteCode($code)
	{
		$account = e107::getDb()->createQueryBuilder()->select('user_sess')->from('user')
			->where('user_id', (int) e107::getUser()->getId())->fetchRow();

		return is_string($code) && strlen($code) === strlen(self::DELETE_CODE_PATTERN) && preg_match('/\A[\w-]+\z/', $code)
			&& !empty($account) && hash_equals((string) $account['user_sess'], $code);
	}

	/**
	 * Answer a deletion link: ask first, and delete only when the form that asks is posted back.
	 *
	 * @param mixed $code the link's del value
	 * @return string
	 */
	private function answerDeleteLink($code)
	{
		if(!$this->removalAllowed())
		{
			return $this->removalDisabled();
		}

		if(!$this->isOwnDeleteCode($code))
		{
			return e107::getMessage()->addError(defset('LAN_USET_DELETE_LINK_INVALID', "Your account has not been deleted, because that confirmation link is no longer valid. Ask for removal again below to receive a new one."))->render();
		}

		if(empty($_POST['delete_account_confirm']))
		{
			return $this->deleteConfirmation($code);
		}

		$deleted = $this->processUserDelete();
		e107::getUser()->logout();

		return $deleted;
	}

	/**
	 * @param string $code a code {@see usersettings_front::isOwnDeleteCode()} accepted
	 * @return string the question, in a form that posts back to the link with the session's e-token
	 */
	private function deleteConfirmation($code)
	{
		$text = "<form method='post' action='".$this->deleteLink($code)."' id='usersettings-delete-confirm'>
			<p>".defset('LAN_USET_51', "Are you sure? This procedure cannot be reversed! Once completed, your account and any personal data that you have entered on this site will be permanently lost and you will no longer be able to login.")."</p>
			".e107::getForm()->button('delete_account_confirm', 1, 'submit', defset('LAN_USET_50', "Delete Account"), array('class' => 'btn-danger'))."
			<a class='btn btn-default btn-secondary button' href='".SITEURL."usersettings.php'>".LAN_CANCEL."</a>
			<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />
		</form>";

		return e107::getRender()->tablerender(defset('LAN_USET_53', "Account Removal Confirmation"), $text, 'default', true);
	}

	/**
	 * Run every e_user delete() provider for the signed-in account.
	 *
	 * @return string the success message
	 */
	private function processUserDelete()
	{
		$arr = e107::getAddonConfig('e_user', '', 'delete', USERID);

		$sql = e107::getDb();

		foreach($arr as $plugin)
		{
			foreach($plugin as $table => $query)
			{
				$mode = $query['MODE'];
				unset($query['MODE']);

				// $query = $this->processUserDeleteFields($query); //optional pre-processing..

				$where = isset($query['WHERE']) ? $query['WHERE'] : null;
				unset($query['WHERE']);

				// e_user delete() providers may now express the WHERE as structured bound
				// predicates ('WHERE' => array('column' => $value)) or a vouched SqlFragment
				// fragment. Those run through the query builder, which binds every value and
				// validates the plugin-supplied $table identifier fail-closed. A raw WHERE
				// string is still honoured for one release for backward compatibility (the
				// e_user addon contract is third-party-extensible), with an E_USER_DEPRECATED
				// notice nudging providers to the structured form.
				$whereIsStructured = is_array($where) || ($where instanceof SqlFragment);

				if($mode === 'update')
				{
					if($whereIsStructured)
					{
						$qb = $sql->createQueryBuilder()->update($table);
						foreach($query as $column => $value)
						{
							$qb->set($column, $value);
						}
						$this->applyUserAddonWhere($qb, $where);
						$qb->execute(); // todo check query ran successfully.
					}
					else
					{
						if($where !== null)
						{
							$this->deprecateRawAddonWhere($table);
							$query['WHERE'] = $where;
						}
						$sql->update($table, $query); // BC: legacy raw update. todo check query ran successfully.
					}
				}
				elseif($mode === 'delete')
				{
					if($whereIsStructured)
					{
						$qb = $sql->createQueryBuilder()->delete($table);
						$this->applyUserAddonWhere($qb, $where);
						$qb->execute(); // todo check query ran successfully.
					}
					else
					{
						$this->deprecateRawAddonWhere($table);
						$sql->delete($table, $where); // BC: legacy raw delete. todo check query ran successfully.
					}
				}

			}


		}

		$alert = defset('LAN_USET_56', "Your account has been successfully deleted.");

		return e107::getMessage()->addSuccess($alert)->render();

	}

	/**
	 * Apply an e_user delete() provider's structured WHERE to a query builder: a
	 * map of column => value becomes one bound predicate per pair, while a vouched
	 * SqlFragment fragment is added as-is. Used by {@see processUserDelete()}.
	 *
	 * @param QueryBuilder $qb
	 * @param array|SqlFragment $where
	 * @return void
	 */
	private function applyUserAddonWhere($qb, $where)
	{
		if($where instanceof SqlFragment)
		{
			$qb->where($where);

			return;
		}

		foreach((array) $where as $column => $value)
		{
			$qb->where($column, $value);
		}
	}

	/**
	 * Emit the one-release deprecation notice for an e_user delete() provider that
	 * still supplies a raw WHERE string rather than a structured predicate.
	 *
	 * @param string $table
	 * @return void
	 */
	private function deprecateRawAddonWhere($table)
	{
		trigger_error(
			'e_user delete() provider for table "'.$table.'" supplies a raw WHERE string; '
			.'pass a structured predicate instead (\'WHERE\' => array(\'column\' => $value)). '
			.'Raw WHERE strings are deprecated and will be removed in a future release.',
			E_USER_DEPRECATED
		);
	}

	/**
	 * @return bool
	 */
	public function init()
	{
		$pref               = e107::getPref();
		$tp                 = e107::getParser();
		$ue                 = e107::getUserExt();
		$mes                = e107::getMessage();
		$sql                = e107::getDb();
		$ns                 = e107::getRender();
		$userMethods        = e107::getUserSession();

		$photo_to_delete    = '';
		$avatar_to_delete   = '';
	//	$ue_fields          = '';
		$caption            = '';
		$promptPassword     = false;
		$reauthenticated    = false;
		$pendingPassword    = array();
		$error              = FALSE;
		$extraErrors        = array();
		$eufVals            = array();
		$savePassword       = '';
		$changedUserData    = array();
		$udata              = array();
		$allData            = array();
		$message            = '';
		$changedEUFData     = array();
		$memberId           = (int) e107::getUser()->getId();



		if(!empty($_POST['delete_account'])) // button clicked.
		{
			echo $this->removalAllowed() ? $this->sendDeleteConfirmationEmail() : $this->removalDisabled();
		}

		if(!empty($_GET['del'])) // delete account via confirmation email link.
		{
			echo $this->answerDeleteLink($_GET['del']);
			return null;
		}

		// Save user settings (changes only)
		//-----------------------------------

		if (isset($_POST['updatesettings']) || isset($_POST['SaveValidatedInfo']))
		{

			$udata = e107::user($memberId);
			$udata['user_classlist'] = $userMethods->addCommonClasses($udata, FALSE);
		}


		if (!empty($_POST['updatesettings']))
		{
			$untouched = $this->untouchedEditorAreas($udata);

			// Do not filter these values (saving)
			$ueVals   	= $_POST['ue'];
			$passtemp1 	= $_POST['password1'];
			$passtemp2  = $_POST['password2'];
			
			// Filter the others
			$_POST = e107::getParser()->filter($_POST);
			
			// Pass the original values back (restoring)
			$_POST['ue'] 		= $ueVals;
			$_POST['password1']	= $passtemp1;
			$_POST['password2']	= $passtemp2; 

			// Unset temporary vars
			unset($ueVals);
			unset($passtemp1);
			unset($passtemp2);
			unset($_POST['user_sess']);

			if (!vartrue($pref['auth_method']))
			{
				$pref['auth_method'] = 'e107';
			}

			if ($pref['auth_method'] != 'e107')
			{
				$_POST['password1'] = '';
				$_POST['password2'] = '';
			}

			e107::getMessage()->addDebug("_FILES".print_a($_FILES,true));
			$this->discardUploadsNotAllowed();
			// Uploaded avatar and/or photo
			if (array_diff((array) varset($_FILES['file_userfile']['error'], array()), array(UPLOAD_ERR_NO_FILE)))
			{
				e107::getMessage()->addDebug("Uploaded File Detected");
				require_once (e_HANDLER.'resize_handler.php');

				$opts = array('overwrite' => TRUE, 'file_mask'=>'jpg,png,gif,jpeg', 'max_file_count' => 2);

				if ($uploaded = e107::getFile()->getUploaded(e_AVATAR_UPLOAD, 'prefix+ap_'.$tp->leadingZeros($udata['user_id'],7).'_', $opts))
				{

					e107::getMessage()->addDebug("Uploaded: ".print_a($uploaded,true));
					foreach ($uploaded as $upload)
					{
						if ($upload['name'] && ($upload['index'] == 'avatar') && $pref['avatar_upload'])
						{
							// avatar uploaded - give it a reference which identifies it as server-stored
							// Vetting routines will do resizing and so on
							$_POST['image'] = '-upload-'.$upload['name'];
						}
						elseif ($upload['name'] && ($upload['index'] == 'photo') && $pref['photo_upload'])
						{
							// photograph uploaded
							$_POST['user_sess'] = '-upload-'.$upload['name'];
						}
						elseif (isset($upload['error']) && isset($upload['message']))
						{
							$extraErrors[] = $upload['message'];
						}

					}
				}


			}


			$this->discardFieldsNotOffered();

			// Now validate everything - just check everything that's been entered
			$allData = validatorClass::validateFields($_POST,$userMethods->userVettingInfo, TRUE);		// Do basic validation
			validatorClass::dbValidateArray($allData, $userMethods->userVettingInfo, 'user', $memberId);
			$userMethods->userValidation($allData);														// Do user-specific DB checks

			$savePassword = '';

			if (($_POST['password1'] != '') || ($_POST['password2'] != ''))
			{	// Need to validate new password here
				if (!isset($allData['errors']['user_password']))
				{	// No errors in password yet - may be valid
					$savePassword = $allData['data']['user_password'];
					unset($allData['data']['user_password']);		// Delete the password value in the output array
				}
			}
			else
			{
				unset($allData['errors']['user_password']);		// Delete the error which an empty password field generates
			}

			unset($_POST['password1']);
			unset($_POST['password2']);


			$changedUserData = validatorClass::findChanges($allData['data'], $udata,FALSE);
			$changedUserData = array_diff_key($changedUserData, $untouched);


			e107::getMessage()->addDebug("<h5>Existing User Info</h5>".print_a($udata,true));
			e107::getMessage()->addDebug('<h5>$allData</h5>'.print_a($allData['data'],true));

			e107::getMessage()->addDebug("<h5>Posted Changes</h5>".print_a($changedUserData,true));

			// Login Name checks - only admin can change login name
			if (isset($changedUserData['user_loginname']))
			{
				if (ADMIN && getperms('4'))
				{
					if (!check_class($pref['displayname_class'], $udata['user_classlist']))
					{	// Display name and login name must be the same
						$changedUserData['user_name'] = $changedUserData['user_loginname'];
					}
				}
				else
				{
					unset($changedUserData['user_loginname']);		// Just doing this is probably being kind!
					$alldata['errors']['user_loginname'] = ERR_GENERIC;
					$alldata['errortext']['user_loginname'] = LAN_USER_85;
				}
			}


			// See if user just wants to delete existing photo
			if (isset($_POST['user_delete_photo']))
			{
				$photo_to_delete = $udata['user_sess'];
				$changedUserData['user_sess'] = '';
			}



			if ($udata['user_image'] && !isset($changedUserData['user_image']))
			{
				// $changedUserData['user_image'] = ''; // FIXME Deletes the user's image when no changes made.
				$avatar_to_delete = str_replace('-upload-', '', $udata['user_image']);
			}

		    // Validate Extended User Fields.



			if (isset($_POST['ue']))
			{
				$eufVals = $ue->sanitizeAll($_POST['ue']);
				$eufVals = $ue->userExtendedValidateAll($eufVals, varset($_POST['hide'],TRUE), false, varset($udata['user_hidden_fields']));		// Validate the extended user fields
				$changedEUFData['data'] = validatorClass::findChanges($eufVals['data'], $udata,FALSE);
				$changedEUFData['data'] = array_diff_key($changedEUFData['data'], $untouched);
			}

			e107::getMessage()->addDebug("<h4>Extended Data - post validation</h4>".print_a($changedEUFData['data'],true));



			// Determine whether we have an error
			$error = ((isset($allData['errors']) && count($allData['errors'])) || (isset($eufVals['errors']) && count($eufVals['errors'])) || count($extraErrors));


			if (isset($allData['data']['user_class']))
			{
				unset($changedUserData['user_class']);		// We always recalculate this

				$e_userclass = e107::getUserClass();
				$ucList = $e_userclass->get_editable_classes(USERCLASS_LIST,TRUE);
				if (count($ucList))
				{
					$given = array_filter(explode(',', $udata['user_baseclasslist']), 'strlen');
					$nid = $e_userclass->mergeClassLists($given, $ucList, $allData['data']['user_class'], TRUE);
					$nid = $e_userclass->stripFixedClasses($nid);
					$nid = implode(',',$nid);
					if ($nid != $udata['user_baseclasslist'])
					{
						if (US_DEBUG)
						{
							e107::getLog()->addEvent(10, debug_backtrace(), "DEBUG", "Usersettings test", "Write back classes; old list: {$udata['user_class']}; new list: ".$nid, false, LOG_TO_ROLLING);
						}
						$changedUserData['user_class'] = $nid;
					}
				}
			}



			e107::getMessage()->addDebug("<h4>Processed Posted Changes</h4>".print_a($changedUserData,true));

			// All key fields validated here
			// -----------------------------
			if (!$error && count($changedUserData) || count($changedEUFData))
			{
				$_POST['user_id'] = $memberId;
				$ret =e107::getEvent()->trigger('preuserset', $_POST);

				if ($ret == '')
				{

				// Only admins can update login name - do this just in case one of the event triggers has mucked it about
					if (!(ADMIN && getperms('4')))
					{
						unset($changedUserData['user_loginname']);
					}
				}
				else
				{	// Invalid data - from hooked in trigger event
					$message = "<div style='text-align:center'>".$ret."</div>";
					$caption = LAN_OK;
					$error = true;
				}
			}
		}  // End - update setttings
		elseif(isset($_POST['SaveValidatedInfo']))
		{
				$pendingChange = $this->pendingChange(isset($_POST['pending']) ? $_POST['pending'] : '');

				if (!$pendingChange || $memberId !== (int) $pendingChange['user_id'])
				{  // Nothing is waiting on this account, so this confirmation has nothing to apply

					$mes->addError("<p>".defset('LAN_USET_CHANGE_NOT_COMPLETED', "Your changes were not completed. Please try again.")."</p>");
					$mes->addError("<a class='btn btn-danger' href='".e107::getUrl()->create('user/myprofile/edit')."'>".LAN_BACK."</a>");

					echo $mes->render();
					return false;
				}

				if ($userMethods->CheckPassword($_POST['currentpassword'], $udata['user_loginname'], $udata['user_password']) === false) // Use old data to validate
				{  // Invalid password

					if(!empty($_POST['currentpassword']))
					{
						(new userlogin())->noteFailedPassword($udata['user_loginname']);
					}

					$mes->addError("<p>".LAN_INCORRECT_PASSWORD."</p>");
					$mes->addError("<a class='btn btn-danger' href='".e107::getUrl()->create('user/myprofile/edit')."'>".LAN_BACK."</a>");

					echo $mes->render();
					return false;
				}

				e107::getSession()->clear(self::PENDING_CHANGE);

				$reauthenticated = true;
				$changedUserData = $pendingChange['data'];
				$changedEUFData  = $pendingChange['extended'];

				if ($pendingChange['hashes'])
				{
					$changedUserData = $this->withPasswordHashes($changedUserData, $udata, $pendingChange['hashes']);
				}
				else
				{
					$savePassword = $_POST['currentpassword'];
				}

				if (isset($changedUserData['user_sess']))
				{
					$photo_to_delete = $udata['user_sess'];
				}
				if (isset($changedUserData['user_image']))
				{
					$avatar_to_delete = $udata['user_image'];
				}
		}
		unset($_POST['updatesettings']);
		unset($_POST['SaveValidatedInfo']);


		// At this point we know the error status.
		// $changedUserData has an array of core changed data, except password, which is in $savePassword if changed (or entered as confirmation).
		// $eufData has extended user field data
		// $changedEUFData has any changes in extended user field data
		$dataToSave = !$error && (isset($changedUserData) && count($changedUserData)) || (isset($changedEUFData['data']) && count($changedEUFData['data'])) || $savePassword;

		if ($dataToSave)
		{
			$newHashes   = array();
			$mustConfirm = array();

			if ($savePassword)
			{
				$loginname = $changedUserData['user_loginname'] ? $changedUserData['user_loginname'] : $udata['user_loginname'];
				$email = (isset($changedUserData['user_email']) && $changedUserData['user_email']) ? $changedUserData['user_email'] : $udata['user_email'];
				// $sql->escape() removed: this value is bound by the array-form update of 'user' below (see #user update). Binding makes pre-escaping redundant (it would double-escape).
				$newHashes = array(
					'user_password'  => $userMethods->HashPassword($savePassword, $loginname),
					'email_password' => varset($pref['allowEmailLogin'], FALSE) ? $userMethods->HashPassword($savePassword, $email) : null,
				);
			}

			$changedCredentials = array(
				'user_password'  => (bool) $savePassword,
				'user_loginname' => isset($changedUserData['user_loginname']),
				'user_email'     => isset($changedUserData['user_email']),
			);

			foreach ($changedCredentials as $field => $isChanged)
			{
				if ($isChanged && $userMethods->isPasswordRequired($field))
				{
					$mustConfirm[$field] = $field;
				}
			}

			$needsConfirmation = $mustConfirm && !$reauthenticated;

			if (!$needsConfirmation)
			{
				if ($savePassword)
				{
					$changedUserData = $this->withPasswordHashes($changedUserData, $udata, $newHashes);
				}
			}
			elseif ($error)
			{
				$changedUserData = array_diff_key($changedUserData, $mustConfirm);
			}
			else
			{
				$promptPassword  = true;
				$pendingPassword = $newHashes;
			}
		}

		if ($dataToSave && !$promptPassword)
		{


			// We can update the basic user record now - can just update fields from $changedUserData
			if (US_DEBUG) { e107::getLog()->addEvent(10, debug_backtrace(), "DEBUG", "Usersettings test", "Changed data:<br /> ".var_export($changedUserData, true), false, LOG_TO_ROLLING); }
			if (isset($changedUserData) && count($changedUserData))
			{
				$changedData['data'] = $changedUserData;
				$changedData['WHERE'] = 'user_id='.$memberId;
				validatorClass::addFieldTypes($userMethods->userVettingInfo,$changedData);

				// Field-typed array update: valuesTyped() applies the same per-column storage
				// coercion as the legacy array-form update (the _FIELD_TYPES envelope from
				// userVettingInfo) with every value bound and the WHERE decomposed to a bound predicate.
				// print_a($changedData);
				$updated = $sql->createQueryBuilder()->update('user')
					->valuesTyped($changedData['data'], $changedData['_FIELD_TYPES'])
					->where('user_id', $memberId)
					->execute();
				if (FALSE === $updated)
				{
					$extraErrors[] = LAN_USET_43;
					$error = true;
				}
				else
				{
					$message = LAN_USET_41;
					if (isset($changedUserData['user_password']))
					{
						//	echo "Make new cookie<br />";
						$userMethods->makeUserCookie(array('user_id' => $udata['user_id'],'user_password' => $changedUserData['user_password']), FALSE);		// Can't handle autologin ATM
					}
				}
			}


			// Save extended field values
			if (!empty($changedEUFData['data']))
			{

				$ue->addFieldTypes($changedEUFData);				// Add in the data types for storage

				$changedEUFData['data']['user_extended_id'] = $memberId;

				// Field-typed upsert: insert the extended-field values, refreshing them on a
				// user_extended_id collision. upsertTyped() applies the same per-column
				// _FIELD_TYPES storage coercion as the legacy _DUPLICATE_KEY_UPDATE array
				// write, so the stored bytes are identical.
				if (false === $sql->createQueryBuilder()
					->insert('user_extended')
					->upsertTyped($changedEUFData['data'], 'user_extended_id', null, $changedEUFData['_FIELD_TYPES'])
					->execute())
				{
					$message .= '<br />Error updating EUF';
				}
				
			}

			// Now see if we need to log anything. First check the options and class membership
			// (Normally we would leave logging decision to the log class. But this one's a bit more complicated)
			$user_logging_opts = e107::getConfig()->get('user_audit_opts') ?: array();
			$do_log = array();
			$log_action = '';
			if (!check_class(varset($pref['user_audit_class'], ''))) { $user_logging_opts = array(); }

			$triggerData = array();
			if (count($changedUserData))
			{
				$triggerData = $changedUserData;		// Create record for changed user data trigger
				$triggerData['user_id'] = $udata['user_id'];
				$triggerData['_CHANGED_BY_UID'] = USERID;
				$triggerData['_CHANGED_BY_UNAME'] = USERNAME;
				if (!isset($triggerData['user_name'])) { $triggerData['user_name'] = $udata['user_name']; }
			}

			if(count($changedEUFData)) {
				$triggerData['ue'] = $changedEUFData['data'];
			}

			// Now log changes if required
			if (count($user_logging_opts))
			{
				// Start with any specific fields we're changing
				if (isset($changedUserData['user_name']))
				{
					if (isset($user_logging_opts[USER_AUDIT_NEW_DN]))
					{
						$do_log['user_name'] = $changedUserData['user_name'];
						$log_action = USER_AUDIT_NEW_DN;
					}
					unset($changedUserData['user_name']);
				}

				if (isset($changedUserData['user_password']))
				{
					if (isset($user_logging_opts[USER_AUDIT_NEW_PW]))
					{
						$do_log['user_password'] = $changedUserData['user_password'];
						$log_action = USER_AUDIT_NEW_PW;
					}
					unset($changedUserData['user_password']);
				}

				if (isset($changedUserData['user_email']))
				{
					if (isset($user_logging_opts[USER_AUDIT_NEW_EML]))
					{
						$do_log['user_email'] = $changedUserData['user_email'];
						$log_action = USER_AUDIT_NEW_EML;
					}
					unset($changedUserData['user_email']);
				}

				if (count($changedUserData) && isset($user_logging_opts[USER_AUDIT_NEW_SET]))
				{
					$do_log = array_merge($do_log, $changedUserData);
					$log_action = USER_AUDIT_NEW_SET;
				}
				if (count($do_log))
				{  // Got some changes to audit
					//			echo "Adding to audit log<br />";
					if (count($do_log) > 1) { $log_action = USER_AUDIT_NEW_SET; }
					e107::getLog()->user_audit($log_action, $do_log);
				}
			}	// End of audit logging


			// Now tidy up
			if ($photo_to_delete)
			{	// Photo may be a flat file, or in the database
				$this->deleteFile($photo_to_delete);
			}
			if ($avatar_to_delete)
			{	// Avatar may be a flat file, or in the database
				$this->deleteFile($avatar_to_delete);
			}

				// If user has changed display name, update the record in the online table
			if (isset($changedUserData['user_name']))
			{
				e107::getDb()->createQueryBuilder()->update('online')
					->set('online_user_id', USERID.'.'.$changedUserData['user_name'])
					->where('online_user_id', USERID.'.'.USERNAME)
					->execute();
			}




			e107::getEvent()->trigger('postuserset', $_POST);
			if (count($triggerData))
			{
				e107::getEvent()->trigger('userdatachanged', $triggerData);
				e107::getEvent()->trigger('user_profile_edit', $triggerData);
			}

			if (e_QUERY == 'update')
			{
				e107::redirect();
			}

			$USERSETTINGS_MESSAGE =$this->getTemplate('message');
			$USERSETTINGS_MESSAGE_CAPTION = $this->getTemplate('message_caption');

			if(isset($USERSETTINGS_MESSAGE))
			{
				$message = str_replace("{MESSAGE}",$message,$USERSETTINGS_MESSAGE);
			}
			elseif(!deftrue('BOOTSTRAP')) // backwards compatible
			{
				$message = "<div style='text-align:center'>".$message.'</div>';

			}

			$caption = (isset($USERSETTINGS_MESSAGE_CAPTION)) ? $USERSETTINGS_MESSAGE_CAPTION : LAN_OK;

		}	// End - if (!$error)...


		if (!$error && !$promptPassword)
		{
			if(isset($_POST) && vartrue($changedUserData['user_name']))
			{
				$redirect = e107::getRedirect();
				$url = e107::getUrl();
				$to = $url->create('user/myprofile/edit');
				if($message) e107::getMessage()->addSuccess($message, 'default', true);
				$redirect->redirect($to);
			}
			unset($_POST);
		}


		if ($promptPassword) // User has to enter password to validate data
		{
			$this->renderPasswordForm($changedUserData,$changedEUFData,$pendingPassword);
			return false;
		}



		if ($error)
		{
			$message = $this->compileErrors($extraErrors, $allData, $eufVals);

		//	if(!empty($message))
			{
				if(deftrue('BOOTSTRAP'))
				{
					echo e107::getMessage()->addError($message)->render();
				}
				else
				{
					$ns->tablerender($caption, $message);
				}
			}
		}
		elseif($dataToSave === true) // --- User data has been updated here if appropriate ---
		{

			$testSessionMessage = e107::getMessage()->get(E_MESSAGE_SUCCESS, 'default', true); // only success in the session

			if($testSessionMessage) $message = implode('<br />', $testSessionMessage); // we got raw message - array

			if(empty($message))
			{
				$message = LAN_USET_41; // probably only extended fields updated.
			}

 			if(deftrue('BOOTSTRAP'))
			{
				echo e107::getMessage()->addSuccess($message)->render();
			}
			else
			{
				$ns->tablerender($caption, $message);
			}

		}



		$this->renderForm($changedUserData);

		return false;
	}


	/**
	 * @param array $udata the stored row of the member whose settings are being saved
	 * @return array the stored text of each editor area the settings form posted back untouched, by its column; asked of the request as it was posted, before the page filters it, and what was posted goes nowhere else
	 */
	private function untouchedEditorAreas(array $udata)
	{
		$sc = e107::getScBatch('usersettings');
		$vars = array('userclass_list' => $udata['user_classlist']) + $udata;
		$signature = array('signature' => varset($udata['user_signature']));
		$kept = e107::getForm()->untouchedEditorAreas(array_intersect_key($_POST, $signature), $signature, function () use ($sc, $vars)
		{
			$sc->setVars($vars)->reset();
			$sc->sc_signature();
		});

		$untouched = isset($kept['signature']) ? array('user_signature' => $kept['signature']) : array();

		return $untouched + e107::getUserExt()->getUntouchedTexts(varset($_POST['ue']), $udata, function (array $columns) use ($sc, $vars)
		{
			$sc->setVars($vars)->reset();

			foreach(array_keys($sc->loadUEFieldData('write')) as $field)
			{
				if(in_array('user_'.$field, $columns, true))
				{
					$sc->sc_userextended_field($field);
				}
			}
		});
	}

	/**
	 * @param $extraErrors
	 * @param $allData
	 * @param $eufVals
	 * @return string
	 */
	private function compileErrors($extraErrors, $allData, $eufVals)
	{
		$temp = array();
		$userMethods = e107::getUserSession();

		if (count($extraErrors))
		{
			$temp[] = implode('<br />', $extraErrors);
		}

		if (vartrue($allData['errors']))
		{
			$temp[] = validatorClass::makeErrorList($allData,'USER_ERR_','%n - %x - %t: %v', '<br />', $userMethods->userVettingInfo);
		}

		if (vartrue($eufVals['errors']))
		{
			$temp[] = '<br />'.validatorClass::makeErrorList($eufVals,'USER_ERR_','%n - %x - %t: %v', '<br />', NULL);
		}

		return implode('<br />', $temp);


	}


	/**
	 * The change {@see renderPasswordForm()} stashed under this handle, if it is still the one waiting.
	 * Reading it does not spend it; the caller clears it once the current password has been proven.
	 *
	 * Only the most recent confirmation is held, so a second one started in another tab displaces the
	 * first, and confirming the first is then refused rather than silently applying the second.
	 *
	 * @param string $handle the confirmation form's `pending` value
	 * @return array empty when this handle is not the change waiting on this account
	 */
	private function pendingChange($handle)
	{
		$pending = e107::getSession()->get(self::PENDING_CHANGE);

		if (empty($pending['handle']) || empty($pending['user_id']) || (int) $pending['user_id'] !== (int) USERID)
		{
			return array();
		}

		return hash_equals($pending['handle'], (string) $handle) ? $pending : array();
	}


	/**
	 * Fold a password change's hashes into a pending record. The email-login hash lives inside the
	 * user_prefs envelope, which is rebuilt from the record as it stands in this request.
	 *
	 * @param array $changedUserData
	 * @param array $udata the stored user record
	 * @param array $hashes user_password, and email_password or null when email login is off
	 * @return array
	 */
	private function withPasswordHashes($changedUserData, $udata, $hashes)
	{
		$changedUserData['user_password'] = $hashes['user_password'];

		if ($hashes['email_password'] !== null)
		{
			$user_prefs = e107::unserialize($udata['user_prefs']);
			$user_prefs['email_password'] = $hashes['email_password'];
			$changedUserData['user_prefs'] = e107::serialize($user_prefs);
		}

		return $changedUserData;
	}


	/**
	 * @param $changedUserData
	 * @param $changedEUFData
	 * @param array $pendingPassword password hashes to apply once the current password is confirmed
	 */
	private function renderPasswordForm($changedUserData, $changedEUFData, $pendingPassword = array() )
	{
		$ns         = e107::getRender();
		$tp         = e107::getParser();
		$formTarget = e107::getUrl()->create('user/myprofile/edit');
		$handle     = e_random::hex(32);

		e107::getSession()->set(self::PENDING_CHANGE, array(
			'handle'   => $handle,
			'user_id'  => (int) USERID,
			'data'     => $changedUserData,
			'extended' => $changedEUFData,
			'hashes'   => $pendingPassword,
		));

		$prompt = $pendingPassword ? defset('LAN_USET_CONFIRM_PASSWORD_CHANGE', LAN_USET_21) : LAN_USET_21;

		$text = "<form method='post' action='".$formTarget."'>
			<table><tr><td>";

				foreach ($_POST as $k => $v)
				{
					if (is_array($v))
					{
						foreach ($v as $sk => $sv)
						{
							$text .= "<input type='hidden' name='".$tp->toAttribute($k, true)."[".$tp->toAttribute($sk, true)."]' value='".$tp->toAttribute($sv, true)."' />\n";
						}
					}
					else
					{
						$text .= "<input type='hidden' name='".$tp->toAttribute($k, true)."' value='".$tp->toAttribute($v, true)."' />\n";
					}
				}

				$text .= $prompt."</td></tr>
				<tr><td>&nbsp;</td></tr>
				<tr><td>

				<input type='password' class='form-control' name='currentpassword' value='' size='30' />";

				$text .= "
				<input type='hidden' name='pending' value='{$handle}' />
				<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />
				</td></tr>
				<tr><td>&nbsp;</td></tr>
				<tr><td style='text-align:center'>
				".e107::getForm()->button('SaveValidatedInfo',1, 'submit', LAN_ENTER)."
				</td></tr>
			</table>
			</form>";




			$ns->tablerender(LAN_USET_39, $text);

	}


	/**
	 * @param $changedUserData
	 */
	private function renderForm($changedUserData)
	{
		$sql = e107::getDb();
		$ns = e107::getRender();
		$tp = e107::getParser();
		$userMethods = e107::getUserSession();
		$uuid = USERID;

		// Re-read the user data into curVal (ready for display)
		$qb = e107::getDb()->createQueryBuilder();
		$curVal = $qb->select('u.*', 'ue.*')
			->from('user', 'u')
			->leftJoin('user_extended', 'ue', $qb->expr()->compareColumns('ue.user_extended_id', 'u.user_id'))
			->where('u.user_id', (int) $uuid)
			->fetchRow();
		$curVal['user_class'] = varset($changedUserData['user_class'], $curVal['user_class']);
		$curVal['userclass_list'] = $userMethods->addCommonClasses($curVal, FALSE);

		if(!empty($_POST))
		{     // Fix for all the values being lost when there was an error in a field - restore from the latest $_POST values
			  // (Password fields have intentionally been cleared). If no error, there's an unset($_POST) to disable this block
			foreach ($_POST as $key => $val)
			{
				if ($key != 'class') { $curVal['user_'.$key] = $tp->post_toForm($val); }
			}
			foreach ($_POST['ue'] as $key => $val)
			{
				$curVal[$key] = $tp->post_toForm($val);
			}
		}

		$curVal['keepsUntouched'] = empty($_POST);

		$target = e107::getUrl()->create('user/myprofile/edit',array('id'=>USERID));

		$text = '<form method="post" action="'.$target.'" id="dataform" class="usersettings-form form-horizontal"  enctype="multipart/form-data" autocomplete="off">';

		if (e_QUERY == "update")
		{
			$text .= "<div class='fborder' style='text-align:center'><br />".str_replace("*", "<span class='required'>*</span>", LAN_USET_9)."<br />".LAN_USET_10."<br /><br /></div>";
		}

		// e107::scStyle($sc_style);
		e107::getScBatch('usersettings')->setVars($curVal)->reset();

		$USERSETTINGS_EDIT = $this->getTemplate('edit');
		$USERSETTINGS_EDIT_CAPTION = $this->getTemplate('edit_caption');

		$text .= $tp->parseTemplate($USERSETTINGS_EDIT, true, $this->sc); //ParseSC must be set to true so that custom plugin -shortcodes can be utilized.


		$text .= "<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />
		</form>
		";

		$caption = (isset($USERSETTINGS_EDIT_CAPTION)) ? $USERSETTINGS_EDIT_CAPTION : LAN_USET_39; // 'Update User Settings'

		$ns->tablerender($caption, $text);


	}




	//
	/**'
	 * todo review and remove method if deemed appropriate
	 * Delete a file from the public directories. Return TRUE on success, FALSE on failure.
	 * Also deletes from database if appropriate.
	 * @param $fname
	 */
	private function deleteFile($fname)
	{
		/*
		 $dir = 'avatars/';

		$sql = e107::getDb();
		$tp = e107::getParser();

		$fname = trim($fname);
		if (!$fname) return false;

		if (preg_match("#Binary (.*?)/#", $fname, $match))
		{
			return $sql -> db_Delete("rbinary", "binary_id='".$tp -> toDB($match[1])."'");
		}
		elseif (file_exists(e_UPLOAD.$dir.$fname))
		{
			unlink(e_UPLOAD.$dir.$fname);
			return true;
		}
		return false;
		*/
	}

}

$us = new usersettings_front;
require_once(HEADERF);
$us->init();
require_once (FOOTERF);



// If a field is required, returns a red asterisk
function req($field)
{
	$ret = "";
	if ($field == 2)
	{
		$ret = "<span class='required'><!-- empty --></span>";
	}
	return $ret;
}



