<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2019 e107.org
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Database\QueryBuilder;
use e107\Http\Request;

if (!defined('e107_INIT')) { exit; }


/**
 * Class e_signup_class
 * @todo add all processing elements withing signup.php into this class.
 * @todo create unit tests for each of the methods.
 */
class e_signup
{
	const RESEND_FLOOD_KIND = 'signupresend';

	const MOVE_FLOOD_KIND = 'signupresendmove';

	const RESEND_WINDOW = 600;

	const IDENTIFIER_MAXLENGTH = 100;

	/** Session key holding the id of the account this browser signed up for. */
	const SIGNED_UP_HERE = 'signup_user_id';

	private $testMode = false;
	private $pref;

	function __construct()
	{
		$this->pref = e107::pref();

		$this->pref['user_reg_veri'] = intval($this->pref['user_reg_veri']);

		if(getperms('0'))
		{
			$this->testMode = true;
		}

	}


	/**
	 * @param $query
	 * @return void|null
	 */
	public function run($query='')
	{
		$ns = e107::getRender();

		if(strpos($query,'activate.') === 0)
		{
			$result = $this->processActivationLink($query);

			switch($result)
			{

				case "failed":
					$ns->tablerender(LAN_SIGNUP_75, LAN_SIGNUP_101);
					break;

				case "exists":
					$text = "<div class='alert alert-success'>".LAN_SIGNUP_41."</div>";
					$ns->tablerender(LAN_SIGNUP_75, $text);
					break;

				case "success":
					$text = "<div class='alert alert-success'>".LAN_SIGNUP_74." <a href='".e_LOGIN."'>".LAN_SIGNUP_22."</a> ".LAN_SIGNUP_23."<br />".LAN_SIGNUP_24." ".SITENAME."</div>";
					$ns->tablerender(LAN_SIGNUP_75, $text);
					break;

				default:
				case "invalid":
					echo e107::getMessage()->addError("Invalid URL")->render();
					break;
					// code to be executed if n is different from all labels;
			}

			return null;
		}

		if(($query === 'resend') && (!USER || $this->testMode) && ($this->pref['user_reg_veri'] === 1))
		{
			if(empty($_POST['submit_resend']))
			{
				$this->renderResendForm();
			}
			else
			{
				$this->resendEmail();
			}
		}

		if($this->testMode === true)
		{
			if($query === 'preview')
			{
				$this->renderEmailPreview();
			}

			if($query === "preview.aftersignup")
			{
				$this->renderAfterSignupPreview();
			}

			if($query === 'test')
			{
				if(defined('e_TOKEN') && empty($_GET['e-token']))
				{
					echo "<div class='alert alert-danger'>".defset('LAN_SIGNUP_REFUSED_TOKEN_MISSING', 'Test email refused.')."</div>";
				}
				else
				{
					$this->sendEmailPreview();
				}
			}
		}



	}

/*
	private function renderForm()
	{




	}
*/

	/**
	 * @return bool|int|string
	 */
	private function resendEmail()
	{
		global $userMethods;

		$ns = e107::getRender();
		$tp = e107::getParser();
		$sql = e107::getDb();
		// Action user's submitted information
		// 'resend_email' - user name or email address actually used to sign up
		// 'resend_newemail' - corrected email address
		// 'resend_password' - password (required if changing email address)

		$identifier = Request::getStringParam($_POST, 'resend_email');
		$password = Request::getStringParam($_POST, 'resend_password');

		$clean_email = $tp->toDB($identifier); // may also be username
		/*if(!check_email($clean_email))
		{
			$clean_email = "xxx";
		}*/

		$new_email = $tp->toDB(Request::getStringParam($_POST, 'resend_newemail'));
		if(!check_email($new_email ))
		{
			$new_email = FALSE;
		}

		$movesAddress = (trim($password) !== '') && ($new_email !== false);

		// (`user_loginname` = X OR `user_name` = X OR `user_email` = X) - the
		// caller-supplied identifier may be a login name, display name or email.
		$identifierGroup = function(QueryBuilder $q) use ($clean_email)
		{
			$q->where('user_loginname', $clean_email)
				->orWhere('user_name', $clean_email)
				->orWhere('user_email', $clean_email);
		};

		// Account already activated
		if($identifier && !$new_email && $clean_email && e107::getDb()->createQueryBuilder()
				->from('user')->where('user_ban', 0)->where('user_sess', '')->where($identifierGroup)->count())
		{
			$this->renderResendAnswer();
			return false;
		}


		// Start by looking up the user
		$row = e107::getDb()->createQueryBuilder()
			->select('*')->from('user')
			->where($identifierGroup)
			->where('user_ban', USER_REGISTERED_NOT_VALIDATED)
			->where('user_sess', '!=', '')
			->setMaxResults(1)
			->fetchRow();

		if(!$row || ($movesAddress && $userMethods->CheckPassword($password, $row['user_loginname'], $row['user_password']) === PASSWORD_INVALID))
		{
			if($movesAddress)
			{
				$this->noteFailedResend($identifier);
			}

			$this->renderResendAnswer();
			return false;
		}

		$resendGate = new \e107\Flood\SourceGate(e107::getDb(), !$this->testMode, self::RESEND_WINDOW);
		$gateKind = $movesAddress ? self::MOVE_FLOOD_KIND : self::RESEND_FLOOD_KIND;

		if($resendGate->isClosedTo($gateKind, $row['user_id']))
		{
			$this->renderResendAnswer();
			return false;
		}

		if($movesAddress)
		{
			if (e107::getDb()->createQueryBuilder()->from('user')->where('user_email', $new_email)->count())
			{	// Email address already used by someone
				message_handler("ALERT",LAN_SIGNUP_106); 	// Duplicate email
				return false;
			}

			$moved = array('data' => array('user_email' => $new_email));
			if(!$userMethods->userValidation($moved))
			{
				message_handler("ALERT", defset('USER_ERR_'.$moved['errors']['user_email']));
				return false;
			}

			if(e107::getDb()->createQueryBuilder()->update('user')
				->set('user_email', $new_email)
				->where('user_id', $row['user_id'])
				->setMaxResults(1)
				->execute())
			{
				$row['user_email'] = $new_email;
			}
		}

		$resendGate->record($gateKind, $row['user_id']);

		// Now send the email - got some valid info
		$row['user_password'] = 'xxxxxxx';		// Don't know the real one

		$row['activation_url'] = e_user_model::activationUrl(e107::primarySiteUrl(), $row['user_id'], $row['user_sess']);

		$eml = $this->renderEmail($row);
		$eml['e107_header'] = $row['user_id'];


		if($this->testMode == true) // Test Mode.
		{
			echo e107::getEmail()->preview($eml);

			e107::getMessage()->setTitle(LAN_SIGNUP_43,E_MESSAGE_SUCCESS)->addSuccess(LAN_SIGNUP_44." ".e107::getParser()->attributeValue($row['user_email'])." - ".LAN_SIGNUP_45);
			$ns->tablerender(null,e107::getMessage()->render());

			e107::getMessage()->setTitle(LAN_ERROR,E_MESSAGE_ERROR)->addError(LAN_SIGNUP_42);
			$ns->tablerender(null, e107::getMessage()->render());

			return true;
		}

		$result = e107::getEmail()->sendEmail($row['user_email'], $row['user_name'], $eml);

		if($result !== true)
		{
			if(!$movesAddress)
			{
				$resendGate->forget(self::RESEND_FLOOD_KIND, $row['user_id']);
			}
			error_log('signup.php: The activation email could not be re-sent to user #'.$row['user_id'].'. Check the mail settings in Admin → Preferences.');
			$do_log['signup_result'] = LAN_SIGNUP_62;
		}
		else
		{
			$do_log['signup_result'] = LAN_SIGNUP_61;
		}

		$this->renderResendAnswer();

		// Now log this (log will ignore if its disabled)
		$do_log['signup_action'] = LAN_SIGNUP_63;

		e107::getLog()->user_audit(USER_AUDIT_PW_RES,$do_log,$row['user_id'],$row['user_name']);


		return $result;
	}


	/**
	 * @param string $identifier what the visitor typed as their user name or email
	 * @return void
	 */
	private function noteFailedResend($identifier)
	{
		require_once(e_HANDLER.'login.php');
		$usr = new userlogin();
		$usr->noteFailedPassword(e107::getParser()->usubstr($identifier, 0, self::IDENTIFIER_MAXLENGTH));
	}


	/**
	 * The one answer every resend request gets, whatever became of it.
	 * @return void
	 */
	private function renderResendAnswer()
	{
		e107::getMessage()->reset()->addInfo(LAN_SIGNUP_RESEND_ANSWERED);
		e107::getRender()->tablerender(LAN_SIGNUP_47, e107::getMessage()->render());
	}


	/**
	 * @return void
	 */
	private function renderResendForm()
	{
		$ns = e107::getRender();
		$frm = e107::getForm();

		$text = "<div id='signup-resend-email'>
		<form method='post' class='form-horizontal' action='".e_SELF."?resend' id='resend_form' autocomplete='off'>
		<table style='".defset('USER_WIDTH')."' class='table fborder'>
		<tr>
			<td class='forumheader3' style='width:30%'>".LAN_SIGNUP_48."</td>
            <td class='forumheader3'>".$frm->text('resend_email')."
            <a class='e-expandit' href='#different'>".LAN_SIGNUP_121."</a></td>
		</tr>
		</table>

		<div  id='different' class='e-hideme'>
			<table  style='".defset('USER_WIDTH')."' class='table fborder'>
				<tr>
					<td class='forumheader3' colspan='2'>".LAN_SIGNUP_49."</td>
				</tr>
				<tr>
					<td class='forumheader3' style='width:30%'>".LAN_SIGNUP_50."</td>
					<td class='forumheader3'>".$frm->text('resend_newemail', '', 50)."</td>
				</tr>
				<tr>
					<td class='forumheader3'>".LAN_SIGNUP_51."</td>
					<td class='forumheader3'>".$frm->text('resend_password', '', 50)."</td>
				</tr>
			</table>
			</div>
		";

		$text .="<div class='center'>";
		$text .= "<input class='btn btn-primary button' type='submit' name='submit_resend' value=\"".LAN_SIGNUP_47."\" />";  // resend activation email.
		$text .= "</div>

		</form>
		</div>";

		$ns->tablerender(LAN_SIGNUP_47, $text);


	}


	/**
	 * @return void
	 */
	private function sendEmailPreview()
	{
		$temp = array();
		$eml = $this->renderEmail($temp, TRUE); // It ignores the data, anyway
		$mailer = e107::getEmail();

		if($mailer->sendEmail(USEREMAIL, USERNAME, $eml, FALSE) !== true)
		{
			echo "<div class='alert alert-danger'>".LAN_SIGNUP_42."</div>"; // there was a problem.
		}
		else
		{
			echo "<div class='alert alert-success'>".LAN_SIGNUP_43." [ ".e107::getParser()->attributeValue(USEREMAIL)." ] - ".LAN_SIGNUP_45."</div>";
		}

	}


	/**
	 * @return void
	 */
	function renderEmailPreview()
	{
		$ns = e107::getRender();
		$tp = e107::getParser();

		$temp = array();
		$eml = $this->renderEmail($temp, true); // It ignores the data, anyway
		$ns->tablerender('Email Preview', $tp->replaceConstants($eml['preview'],'abs'));

	}


	/**
	 * @return void
	 */
	private function renderAfterSignupPreview()
	{
		global $allData;
		$ns = e107::getRender();

	    $allData['data']['user_email'] = "example@email.com";
		$allData['data']['user_loginname'] = "user_loginname";

	  	$after_signup = self::renderAfterSignup(null);

		$ns->tablerender($after_signup['caption'], $after_signup['text']);
	}


	/**
	 * @param $queryString
	 * @return string invalid|failed|exists|success
	 */
	public function processActivationLink($queryString)
	{

		$userMethods = e107::getUserSession();
		$sql        = e107::getDb();
		$log        = e107::getLog();


		$qs = explode('.', $queryString); // ie.  activate.".$row['user_id'].".".$row['user_sess']

		if ($qs[0] == 'activate' && (count($qs) == 3 || count($qs) == 4) && $qs[2])
		{

			if(isset($qs[3]) && strlen($qs[3]) == 2 ) // language-code detected... return the message in the correct language.
			{
				$slng = e107::getLanguage();
				$the_language = $slng->convert($qs[3]);


				if(is_readable(e_LANGUAGEDIR.$the_language.'/lan_signup.php'))
				{
					e107::includeLan(e_LANGUAGEDIR.$the_language.'/lan_signup.php');
				}
				else
				{
					e107::coreLan('signup');
				}
			}
			else
			{
				e107::coreLan('signup');
			}

			$row = $sql->createQueryBuilder()
				->select('*')->from('user')->where('user_id', (int) $qs[1])->fetchRow();

			// When user clicks twice on the email activation link or admin manually activated the account already.
			if($row && (int) $row['user_ban'] === USER_VALIDATED && ((string) $row['user_sess'] === '' || hash_equals((string) $row['user_sess'], (string) $qs[2]))) //TODO XXX check within last 24 hours only?
			{
				return 'exists';
			}

			if ($row && (int) $row['user_ban'] === USER_REGISTERED_NOT_VALIDATED && (string) $row['user_sess'] !== '' && hash_equals((string) $row['user_sess'], (string) $qs[2]))
			{
				e107::getCache()->clear("online_menu_totals");

				$dbData = array();
				$dbData['data'] = array('user_ban'=>'0', 'user_sess'=>'');


				// Set initial classes, and any which the user can opt to join
				if ($init_class = $userMethods->userClassUpdate($row))
				{
					$dbData['data']['user_class'] = $init_class;
				}

				$userMethods->addNonDefaulted($dbData);
				validatorClass::addFieldTypes($userMethods->userVettingInfo,$dbData);

				// Field-typed array update -> per-column setTyped() applies the same
				// _FIELD_TYPES storage transform as the legacy array CRUD (byte-identical),
				// reusing the envelope's own _FIELD_TYPES (legacy skipped getFieldDefs() here);
				// only $dbData['data'] columns are written, matching _prepareUpdateArg().
				$qb = $sql->createQueryBuilder()->update('user');
				foreach($dbData['data'] as $col => $val)
				{
					$type = isset($dbData['_FIELD_TYPES'][$col]) ? $dbData['_FIELD_TYPES'][$col] : 'str';
					$qb->setTyped($col, $val, $type);
				}
				$newID = $qb->where('user_id', (int) $row['user_id'])->where('user_ban', USER_REGISTERED_NOT_VALIDATED)->where('user_sess', $row['user_sess'])->execute(); // affected rows (int) or false on error

				if($newID === false)
				{
					$log->addEvent(10,debug_backtrace(),'USER','Verification Fail', print_r($row,true),false, LOG_TO_ROLLING);
					return 'failed';
				}

				if($newID === 0)
				{
					return 'exists';
				}

				// Log to user audit log if enabled
				$log->user_audit(USER_AUDIT_EMAILACK,$row);

				e107::getEvent()->trigger('userveri', $row);			// Legacy event
				e107::getEvent()->trigger('user_signup_activated', $row);
				e107::getEvent()->trigger('userfull', $row);			// 'New' event

				if (!empty($this->pref['autologinpostsignup']) && !e107::isCli() && $this->signedUpHere($row['user_id']))
				{
					require_once(e_HANDLER.'login.php');
					$usr = new userlogin();
					$usr->login($row['user_loginname'], md5($row['user_name'].$row['user_password'].$row['user_join']), 'signup');
				}


				return 'success';
			}
			else
			{
				// Invalid activation code
				$log->addEvent(10,debug_backtrace(),'USER','Invalid Verification URL', print_r($qs,true),false, LOG_TO_ROLLING);
			}
		}


		return 'invalid';

	}


	/**
	 * @param int $userId
	 * @return bool whether this browser submitted the sign-up form for the account
	 */
	private function signedUpHere($userId)
	{
		return (int) e107::getSession()->get(self::SIGNED_UP_HERE) === (int) $userId;
	}


	/**
	 * Create email to send to user who just registered.
	 *
	 * @param array $userInfo is the array of user-related DB variables
	 * @param bool  $preview
	 * @return array of data for mailer - field names directly compatible
	 */
	function renderEmail($userInfo, $preview = FALSE)
	{

		if($preview == TRUE)
		{
			$userInfo['user_password'] = "test-password";
			$userInfo['user_loginname'] = "test-loginname";
			$userInfo['user_name'] = "test-username";
			$userInfo['user_email'] = "test-username@email.com";
			$userInfo['user_website'] = "www.test-site.com";		// This may not be defined
			$userInfo['user_id'] = 0;
			$userInfo['user_sess'] = "1234567890ABCDEFGHIJKLMNOP";
			$userInfo['activation_url'] = 'http://whereever.to.activate.com/';
		}

		return  e107::getSystemUser($userInfo['user_id'], false)->renderEmail('signup', $userInfo);


	}


	/**
	 * @param $error_message
	 * @return array
	 */
	static function renderAfterSignup($error_message='')
	{

		$ret = array();

		if(!empty($error_message))
		{
			$ret['text'] = "<div class='alert alert-danger'>".$error_message."</b></div>";	// Just display the error message
			$ret['caption'] = LAN_SIGNUP_99; // Problem Detected
			return $ret;
		}

		global $pref, $allData, $adviseLoginName, $tp;

		$srch = array("[sitename]","[email]","{NEWLOGINNAME}","{EMAIL}");
		$repl = array(SITENAME,"<b>".$allData['data']['user_email']."</b>",$allData['data']['user_loginname'],$allData['data']['user_email']);

		$text = "<div class='alert alert-warning'>";

		if (isset($pref['signup_text_after']) && (strlen($pref['signup_text_after']) > 2))
		{
			$text .= str_replace($srch, $repl, $tp->toHTML($pref['signup_text_after'], TRUE, 'parse_sc,defs'))."<br />";
			// keep str_replace() outside of toHTML to allow for search/replace of dynamic terms within 'defs'.
		}
		else
		{
			$text .= (intval($pref['user_reg_veri']) === 2) ?  LAN_SIGNUP_37 : str_replace($srch,$repl, LAN_SIGNUP_72);
			$text .= "<br /><br />".$adviseLoginName;
		}

		$text .= "</div>";

		$caption_arr = array();
		$caption_arr[0] = LAN_SIGNUP_73; // Thank you!  (No Approval).
		$caption_arr[1] = LAN_SIGNUP_98; // Confirm Email (Email Confirmation)
		$caption_arr[2] = LAN_SIGNUP_100; // Approval Pending (Admin Approval)

		$mode = (int) $pref['user_reg_veri'];

		$caption = $caption_arr[$mode];

		$ret['text']    = $text;
		$ret['caption'] = $caption;

		return $ret;

	}



}


