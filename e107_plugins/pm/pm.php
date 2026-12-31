<?php
	/*
	 * e107 website system
	 *
	 * Copyright (C) 2008-2013 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 *	PM plugin - main user interface
	 *
	 */


	/**
	 *    e107 Private messenger plugin
	 *
	 * @package    e107_plugins
	 * @subpackage    pm
	 */


	$retrieve_prefs[] = 'pm_prefs';
	if(!defined('e107_INIT'))
	{
		require_once(__DIR__.'/../../class2.php');
	}


	if(!e107::isInstalled('pm'))
	{
		e107::redirect();
		exit;
	}

	e107::css('pm', 'pm.css');
	require_once(e_PLUGIN . 'pm/pm_class.php');
	require_once(e_PLUGIN . 'pm/pm_func.php');
	e107::includeLan(e_PLUGIN . 'pm/languages/' . e_LANGUAGE . '.php');
	e107::getScParser();
	// require_once(e_PLUGIN.'pm/shortcodes/batch/pm_shortcodes.php');

	if(!defined('ATTACHMENT_ICON'))
	{
		if(deftrue('BOOTSTRAP') && deftrue('FONTAWESOME'))
		{
			define('ATTACHMENT_ICON', $tp->toGlyph('fa-paperclip'));
		}
		else
		{

			define('ATTACHMENT_ICON', "<img src='" . e_PLUGIN . "pm/images/attach.png' alt='' />");
		}
	}

	if(deftrue('BOOTSTRAP') && deftrue('FONTAWESOME'))
	{
		define('PM_DELETE_ICON', $tp->toGlyph('fa-trash', 'fw=1'));
	}
	else
	{
		define("PM_DELETE_ICON", "<img src='" . e_PLUGIN_ABS . "pm/images/mail_delete.png'  alt='" . LAN_DELETE . "' class='icon S16' />");
	}

	list($pmRoute) = explode('&', e_QUERY, 2);

	$qs = explode('.', $pmRoute);
	$action = varset($qs[0], 'inbox');
	if(!$action)
	{
		$action = 'inbox';
	}

	if(!empty($_GET['mode']))
	{
		$action = $tp->filter($_GET['mode']);
	}
	/*
	if($action == 'textarea' || $action == 'input')
	{
		if($qs[1] == 'pm_to') {
			require_once(e_HANDLER.'user_select_class.php');
			$us = new user_select;
			$us->popup();
			exit;
		}
	}*/

	$pm_proc_id = intval(varset($qs[1], 0));

	$pmIsPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST');

	if(!$pmIsPost && pm_actionNeedsToken($action) && defined('e_TOKEN') && empty($_GET['e-token']))
	{
		e107::getMessage()->addError(defset('LAN_PM_REFUSED_TOKEN_MISSING', 'Invalid or missing security token.'));
		$action = 'inbox';
		$pm_proc_id = 0;
	}

	//$pm_prefs = $sysprefs->getArray('pm_prefs');

	$pm_prefs = e107::getPlugPref('pm');


	$pm_prefs['perpage'] = (int) varset($pm_prefs['perpage'], 10);


	if(!isset($pm_prefs['pm_class']) || !check_class($pm_prefs['pm_class']))
	{
		require_once(HEADERF);
		$msg = e107::getMessage();
		$msg->addwarning(LAN_PM_12);
        $warning_text = $msg->render();
		$ns->tablerender(LAN_PM, $warning_text);
		require_once(FOOTERF);
		exit;
	}

	//setScVar('pm_handler_shortcodes','pmPrefs', $pm_prefs);
	$pmManager = new pmbox_manager($pm_prefs);


	//setScVar('pm_handler_shortcodes','pmManager', &$pmManager);


	class pm_extended extends private_message
	{

		protected $pmManager = null;

		/**
		 *    Constructor
		 *
		 * @param array $prefs - pref settings for PM plugin
		 * @return none
		 */
		public function __construct($prefs, $manager)
		{
			$this->pmManager = $manager;
			parent::__construct($prefs);
		}


		/**
		 *    Show the 'Send to' form
		 * @param array|int $to_uid - a PM block of message to reply to, or UID of user to send to
		 *
		 * @return string text for display
		 */
		function show_send($to_uid)
		{
		//	 trigger_error('Method ' . __METHOD__ . ' is deprecated. Use e107::serialize() instead.', E_USER_DEPRECATED);
			$pm_info = array();
			$pm_outbox = $this->pmManager->pm_getInfo('outbox');

			if(is_array($to_uid))
			{
				$pm_info = $to_uid;        // We've been passed a 'reply to' PM
				$to_uid = $pm_info['pm_from'];
			}


			if(!empty($to_uid))
			{

				if($this->canSendTo($to_uid) == false)
				{
					return "<div class='alert alert-danger'>" . LAN_PM_114 . "</div>";// sending to this user is not permitted.
				}

				$sql2 = e107::getDb('sql2');
				$row = $sql2->createQueryBuilder()
					->select('user_name')->from('user')
					->where('user_id', (int) $to_uid) //TODO add a check for userclass.
					->fetchRow();
				if($row)
				{
					$pm_info['from_name'] = $row['user_name'];
					$pm_info['pm_from'] = intval($to_uid);
				}
				else
				{
					return "<div class='alert alert-danger'>" . LAN_PM_115 . "</div>";
				}

			}

			//echo "Show_send: {$to_uid} from {$pm_info['from_name']} is happening<br />";

			if($pm_outbox['outbox']['filled'] >= 100)
			{
				return str_replace('{PERCENT}', $pm_outbox['outbox']['filled'], LAN_PM_13);
			}

			//		$tpl_file = THEME.'pm_template.php';
//		include_once(is_readable($tpl_file) ? $tpl_file : e_PLUGIN.'pm/pm_template.php');

			if(THEME_LEGACY === true)
			{
				include_once(THEME . 'pm_template.php');
				$PM_SEND_PM = $this->updateTemplate($PM_SEND_PM);
			}

			if(empty($PM_SEND_PM))
			{
				$PM_SEND_PM = e107::getTemplate('pm', 'pm', 'send');
			}

			$enc = (check_class($this->pmPrefs['attach_class']) ? "enctype='multipart/form-data'" : '');
			//	setScVar('pm_handler_shortcodes','pmInfo', $pm_info);

			$sc = e107::getScBatch('pm', true, 'pm');
			$sc->setVars($pm_info);
			$sc->wrapper('pm');

//		$PM_SEND_PM = $this->updateTemplate($PM_SEND_PM);

			$text = "<form {$enc} method='post' action='" . e_REQUEST_SELF . "' id='dataform'>
		<div><input type='hidden' name='numsent' value='{$pm_outbox['outbox']['total']}' />" .
				e107::getParser()->parseTemplate($PM_SEND_PM, true, $sc) .
				'</div></form>';

			return $text;
		}


		/**
		 *    Show inbox
		 * @param int $start - offset into list
		 *
		 * @return string text for display
		 */

		function show_inbox($start = 0)
		{
			$tp = e107::getParser();

//		$tpl_file = THEME.'pm_template.php';
//		include(is_readable($tpl_file) ? $tpl_file : e_PLUGIN.'pm/pm_template.php');
			if(THEME_LEGACY === true)
			{
				include_once(THEME . 'pm_template.php');

				// Is updateTemplate really necessary for v2.x templates?
				$PM_INBOX = array();
				$PM_INBOX['start'] = $this->updateTemplate($PM_INBOX_HEADER);
				$PM_INBOX['item'] = $this->updateTemplate($PM_INBOX_TABLE);
				$PM_INBOX['empty'] = $this->updateTemplate($PM_INBOX_EMPTY);
				$PM_INBOX['end'] = $this->updateTemplate($PM_INBOX_FOOTER);
			}



			if(empty($PM_INBOX['item']))
			{
				$PM_INBOX = e107::getTemplate('pm', 'pm', 'inbox');
			}

			$pm_blocks = $this->block_get();
			$pmlist = $this->pm_get_inbox(USERID, $start, $this->pmPrefs['perpage']);

			//	setScVar('pm_handler_shortcodes', 'pmNextPrev', array('start' => $start, 'total' => $pmlist['total_messages']));

			$sc = e107::getScBatch('pm', true, 'pm');
			$sc->pmNextPrev = array('start' => $start, 'total' => $pmlist['total_messages']);
			$sc->wrapper('pm');

// Is updateTemplate really necessary for v2.x templates?
			/*
					$PM_INBOX_HEADER = $this->updateTemplate($PM_INBOX['start']);
					$PM_INBOX_TABLE = $this->updateTemplate($PM_INBOX['item']);
					$PM_INBOX_EMPTY = $this->updateTemplate($PM_INBOX['empty']);
					$PM_INBOX_FOOTER = $this->updateTemplate($PM_INBOX['end']);
			*/
			$txt = "<form method='post' action='" . e_REQUEST_SELF . "?" . e_QUERY . "'>";
			$txt .= $tp->parseTemplate($PM_INBOX['start'], true, $sc);

			if($pmlist['total_messages'])
			{
				foreach($pmlist['messages'] as $rec)
				{
					if(trim($rec['pm_subject']) == '')
					{
						$rec['pm_subject'] = '[' . LAN_PM_61 . ']';
					}

					$sc->setVars($rec);
					$txt .= $tp->parseTemplate($PM_INBOX['item'], true, $sc);
				}
			}
			else
			{
				$txt .= $tp->parseTemplate($PM_INBOX['empty'], true, $sc);
			}

			$txt .= $tp->parseTemplate($PM_INBOX['end'], true, $sc);
			$txt .= "</form>";


			return $txt;
		}


		/**
		 *    Show outbox
		 * @param int $start - offset into list
		 *
		 * @return string text for display
		 */
		function show_outbox($start = 0)
		{
			$tp = e107::getParser();

//		$tpl_file = THEME.'pm_template.php';
//		include(is_readable($tpl_file) ? $tpl_file : e_PLUGIN.'pm/pm_template.php');
			if(THEME_LEGACY === true)
			{
				include_once(THEME . 'pm_template.php');

				// Is updateTemplate really necessary for v2.x templates?
				$PM_OUTBOX = array();
				$PM_OUTBOX['start'] = $this->updateTemplate($PM_OUTBOX_HEADER);
				$PM_OUTBOX['item'] = $this->updateTemplate($PM_OUTBOX_TABLE);
				$PM_OUTBOX['empty'] = $this->updateTemplate($PM_OUTBOX_EMPTY);
				$PM_OUTBOX['end'] = $this->updateTemplate($PM_OUTBOX_FOOTER);
			}

			if(empty($PM_OUTBOX['item']))
			{
				$PM_OUTBOX = e107::getTemplate('pm', 'pm', 'outbox');
			}

			$pmlist = $this->pm_get_outbox(USERID, $start, $this->pmPrefs['perpage']);
			//	setScVar('pm_handler_shortcodes', 'pmNextPrev', array('start' => $start, 'total' => $pmlist['total_messages']));

			$sc = e107::getScBatch('pm', true, 'pm');
			$sc->pmNextPrev = array('start' => $start, 'total' => $pmlist['total_messages']);
			$sc->wrapper('pm');

// Is updateTemplate really necessary for v2.x templates?
			/*
					$PM_OUTBOX_HEADER = $this->updateTemplate($PM_OUTBOX['start']);
					$PM_OUTBOX_TABLE = $this->updateTemplate($PM_OUTBOX['item']);
					$PM_OUTBOX_EMPTY = $this->updateTemplate($PM_OUTBOX['empty']);
					$PM_OUTBOX_FOOTER = $this->updateTemplate($PM_OUTBOX['end']);
			*/
			$txt = "<form method='post' action='" . e_REQUEST_SELF . "?" . e_QUERY . "'>";
			$txt .= $tp->parseTemplate($PM_OUTBOX['start'], true, $sc);

			if($pmlist['total_messages'])
			{
				foreach($pmlist['messages'] as $rec)
				{
					if(trim($rec['pm_subject']) == '')
					{
						$rec['pm_subject'] = '[' . LAN_PM_61 . ']';
					}
					//	setScVar('pm_handler_shortcodes','pmInfo', $rec);
					$sc->setVars($rec);
					$txt .= $tp->parseTemplate($PM_OUTBOX['item'], true, $sc);
				}
			}
			else
			{
				$txt .= $tp->parseTemplate($PM_OUTBOX['empty'], true, $sc);
			}
			$txt .= $tp->parseTemplate($PM_OUTBOX['end'], true, $sc);
			$txt .= '</form>';

			return $txt;
		}


		/**
		 *    Show details of a pm
		 * @param int $pmid - DB ID for PM
		 * @param string $comeFrom - inbox|outbox - determines whether inbox or outbox is shown after PM
		 *
		 * @return string text for display
		 */
		function show_pm($pmid, $comeFrom = '')
		{
			$ns = e107::getRender();

//		$tpl_file = THEME.'pm_template.php';
//		include_once(is_readable($tpl_file) ? $tpl_file : e_PLUGIN.'pm/pm_template.php');
			if(THEME_LEGACY === true)
			{
				$PM_SHOW = null;
				include_once(THEME . 'pm_template.php');
				$PM_SHOW = $this->updateTemplate($PM_SHOW);
			}

			if(empty($PM_SHOW))
			{
				$PM_SHOW = e107::getTemplate('pm', 'pm', 'show');
			}

			$pm_info = $this->pm_get($pmid);

			if(!$this->isParticipant($pm_info))
			{
				$ns->tablerender(LAN_PM, LAN_PM_60);
				return null;
			}

			$sc = e107::getScBatch('pm', true, 'pm');
			$sc->setVars($pm_info);
			$sc->wrapper('pm');

			if($pm_info['pm_read'] == 0 && $pm_info['pm_to'] == USERID)
			{    // Inbox
				$now = time();
				$pm_info['pm_read'] = $now;
				$this->pm_mark_read($pmid, $pm_info);
			}

			$sc->pmMode = $comeFrom;

//		$PM_SHOW = $this->updateTemplate($PM_SHOW);

//			$txt = e107::getParser()->parseTemplate($PM_SHOW, true, $sc);

			if($comeFrom == 'outbox')
			{
				$bread = array('text' => LAN_PLUGIN_PM_OUTBOX, 'url' => e107::url('pm', 'index') . '?mode=outbox');
			}
			else
			{
				$bread = array('text' => LAN_PLUGIN_PM_INBOX, 'url' => e107::url('pm', 'index') . '?mode=inbox');
			}

//			$ns->tablerender(LAN_PM, $this->breadcrumb($bread, '#' . $pmid) . $txt);
			$sc->bc_type = $bread;
			$sc->bc_other = '#' . $pmid;

			$txt = e107::getParser()->parseTemplate($PM_SHOW, true, $sc);

			$ns->tablerender(LAN_PM, $txt);

			if(!$comeFrom)
			{
				if($pm_info['pm_from'] == USERID)
				{
					$comeFrom = 'outbox';
				}
			}

			// Need to show inbox or outbox from start
			if($comeFrom == 'outbox')
			{    // Show Outbox

				$caption = '';
				if(!deftrue('BOOTSTRAP'))
				{
					$caption .= LAN_PM . " - " . LAN_PLUGIN_PM_OUTBOX;
				}

				$ns->tablerender($caption, $this->show_outbox(), 'PM');
			}
			else
			{    // Show Inbox
				$caption = '';
				if(!deftrue('BOOTSTRAP'))
				{
					$caption .= LAN_PM . " - " . LAN_PLUGIN_PM_INBOX;
				}

				$ns->tablerender($caption, $this->show_inbox(), 'PM');
			}
		}


		/**
		 *    Show list of blocked users
		 * @param int $start - not used at present; offset into list
		 *
		 * @return string text for display
		 */
		public function showBlocked($start = 0)
		{
			$tp = e107::getParser();
//		$tpl_file = THEME.'pm_template.php';
//		include(is_readable($tpl_file) ? $tpl_file : e_PLUGIN.'pm/pm_template.php');
			if(THEME_LEGACY === true)
			{
				include_once(THEME . 'pm_template.php');

				// Is updateTemplate really necessary for v2.x templates?
				$PM_BLOCKED = array();
				$PM_BLOCKED['start'] = $this->updateTemplate($PM_BLOCKED_HEADER);
				$PM_BLOCKED['item'] = $this->updateTemplate($PM_BLOCKED_TABLE);
				$PM_BLOCKED['empty'] = $this->updateTemplate($PM_BLOCKED_EMPTY);
				$PM_BLOCKED['end'] = $this->updateTemplate($PM_BLOCKED_FOOTER);
			}

			if(empty($PM_BLOCKED))
			{
				$PM_BLOCKED = e107::getTemplate('pm', 'pm', 'blocked');
			}

			$pmBlocks = $this->block_get_user();            // TODO - handle pagination, maybe (is it likely to be necessary?)

			$sc = e107::getScBatch('pm', true, 'pm');
			$sc->pmBlocks = $pmBlocks;
			$sc->wrapper('pm');

// Is updateTemplate really necessary for v2.x templates?
			/*
					$PM_BLOCKED_HEADER = $this->updateTemplate($PM_BLOCKED['start']);
					$PM_BLOCKED_TABLE  = $this->updateTemplate($PM_BLOCKED['item']);
					$PM_BLOCKED_EMPTY  = $this->updateTemplate($PM_BLOCKED['empty']);
					$PM_BLOCKED_FOOTER  = $this->updateTemplate($PM_BLOCKED['end']);
			*/

			$txt = "<form method='post' action='" . e_REQUEST_SELF . "?" . e_QUERY . "'>";
			$txt .= $tp->parseTemplate($PM_BLOCKED['start'], true, $sc);

			if($pmTotalBlocked = count($pmBlocks))
			{
				foreach($pmBlocks as $pmBlocked)
				{
					$sc->pmBlocked = $pmBlocked;
					//	setScVar('pm_handler_shortcodes','pmBlocked', $pmBlocked);
					$txt .= $tp->parseTemplate($PM_BLOCKED['item'], true, $sc);
				}
			}
			else
			{
				$txt .= $tp->parseTemplate($PM_BLOCKED['empty'], true, $sc);
			}
			$txt .= $tp->parseTemplate($PM_BLOCKED['end'], true, $sc);
			$txt .= '</form>';

			return $txt;
		}


		/**
		 * @param mixed $class as posted
		 * @return bool whether it is one of the classes the send form offers this user, never a list of them
		 */
		private function offersClass($class)
		{
			$offered = e107::getUserClass()->uc_required_class_list($this->classPickerOptions(), true);

			return is_string($class) && isset($offered[$class]);
		}


		/**
		 *    Send a PM based on $_POST parameters
		 *
		 * @return string text for display
		 */
		function post_pm()
		{
			// print_a($_POST);

			if(!check_class($this->pmPrefs['pm_class']))
			{
				return LAN_PM_12;
			}

			$pm_info = $this->pmManager->pm_getInfo('outbox');

			if($pm_info['outbox']['total'] != $_POST['numsent'])
			{
				return LAN_PM_14;
			}

			if(isset($_POST['pm_userclass']) && ($_POST['pm_userclass'] == e_UC_NOBODY))
			{
				$_POST['pm_userclass'] = false;
			}

			if(isset($_POST['user']))
			{
				$_POST['pm_to'] = $_POST['user'];
			}

			if(isset($_POST['pm_to']))
			{
				$msg = '';
				$sendVars = array();
				if(!empty($_POST['pm_userclass']))
				{
					if(!check_class($this->pmPrefs['opt_userclass']))
					{
						return LAN_PM_15;
					}
					elseif(!$this->offersClass($_POST['pm_userclass']) || (!check_class($this->pmPrefs['multi_class']) && !ADMIN))
					{
						return LAN_PM_16;
					}

					$sendVars['to_array'] = $this->permittedRecipients($this->get_users_inclass($_POST['pm_userclass']));
				}
				else
				{
					$recipients = $this->typedRecipients($_POST['pm_to']);

					if(!is_array($recipients))
					{
						return $recipients;
					}

					if(count($recipients) > 1)
					{
						$sendVars['to_array'] = $this->permittedRecipients($recipients);
					}
					else
					{
						$to_info = $sendVars['to_info'] = $recipients[0];

						if(!$this->classLimitsAllow($to_info['user_id']))
						{
							return LAN_PM_114;
						}

						if(!$this->withoutBlockers(array($to_info)))
						{
							return LAN_PM_18 . e107::getParser()->attributeValue($to_info['user_name']);
						}
					}
				}

				if(isset($sendVars['to_array']) && empty($sendVars['to_array']))
				{
					return LAN_PM_114;
				}

				if(isset($_POST['receipt']) && check_class($this->pmPrefs['receipt_class']))
				{
					$sendVars['receipt'] = $_POST['receipt'];
				}

				$totalsize = strlen(varset($_POST['pm_message'], ''));

				$maxsize = intval($this->pmPrefs['attach_size']) * 1024;

				$attached = array();

				if(isset($_FILES['file_userfile']['name']) && is_array($_FILES['file_userfile']['name']))
				{
					foreach($_FILES['file_userfile']['name'] as $fid => $name)
					{
						$size = $_FILES['file_userfile']['size'][$fid];

						if(strlen($name) && ($maxsize < 1 || $size <= $maxsize))
						{
							$attached[$fid] = $name;
							$totalsize += $size;

							continue;
						}

						if(strlen($name))
						{
							$msg .= str_replace("{FILENAME}", $name, LAN_PM_62) . "<br />";
						}

						foreach(array_keys($_FILES['file_userfile']) as $part)
						{
							unset($_FILES['file_userfile'][$part][$fid]);
						}
					}
				}

				if(intval($this->pmPrefs['pm_limits']) > 0 && !empty($pm_info['outbox']['limit']))
				{
					if($this->pmPrefs['pm_limits'] == '1')
					{
						if($pm_info['outbox']['total'] >= $pm_info['outbox']['limit'])
						{
							return LAN_PM_19;
						}
					}
					else
					{
						if($pm_info['outbox']['size'] + $totalsize / 1024 > $pm_info['outbox']['limit'])
						{
							return LAN_PM_21;
						}
					}
				}


				if(!empty($attached))
				{
					if(check_class($this->pmPrefs['attach_class']))
					{
						$uploaded = $this->processAttachments();

						if(is_array($uploaded))
						{
							$sendVars['uploaded'] = $uploaded;

							foreach($uploaded as $var)
							{
								if(!empty($var['message']))
								{
									$msg .= $var['message'] . "<br />";
								}
							}
						}
					}
					else
					{
						$msg .= LAN_PM_23 . '<br />';
					}
				}

				$sendVars['from_id'] = USERID;
				$sendVars['pm_subject'] = varset($_POST['pm_subject'], '');
				$sendVars['pm_message'] = varset($_POST['pm_message'], '');

				if(!empty($_POST['pm_userclass']))
				{
					$sendVars['pm_userclass'] = $_POST['pm_userclass'];
				}

				return $msg . $this->add($sendVars);
			}
		}


		/**
		 * These recipients less those who have blocked the current user, counting each refusal against its block.
		 *
		 * @param array $recipients user rows, each carrying its user_id
		 * @return array
		 */
		protected function withoutBlockers($recipients)
		{
			$db = e107::getDb();
			$ids = array_map('intval', array_column($recipients, 'user_id'));
			$blocks = $db->createQueryBuilder()->select('pm_block_to')->from('private_msg_block')
				->where('pm_block_from', USERID)
				->fetchColumn('pm_block_to');
			$blockers = array_values(array_intersect($ids, array_map('intval', $blocks ?: array())));

			if(empty($blockers))
			{
				return $recipients;
			}

			$db->createQueryBuilder()
				->update('private_msg_block')
				->increment('pm_block_count')
				->where('pm_block_from', USERID)
				->whereIn('pm_block_to', $blockers)
				->execute();

			$kept = array();

			foreach($recipients as $to_info)
			{
				if(!in_array((int) $to_info['user_id'], $blockers, true))
				{
					$kept[] = $to_info;
				}
			}

			return $kept;
		}


		/**
		 * The members a sender typed. A name may hold a comma itself, so a text that also reads as several names is left to the sender.
		 *
		 * @param string $typed names or numbers of members, separated by commas
		 * @return array|string user rows, or what to tell the sender when nothing is to be sent
		 */
		private function typedRecipients($typed)
		{
			$names = array_unique(array_filter(array_map('trim', explode(',', $typed)), 'strlen'));
			$several = check_class($this->pmPrefs['multi_class']);
			$found = ($several || count($names) === 1) ? array_filter(array_map(array($this, 'pm_getuid'), $names)) : array();
			$member = false;

			if(strpos($typed, ',') !== false && !($several && ctype_digit(implode('', $names))))
			{
				$member = $this->pm_getuid($typed);

				if(!$member && count($names) > 1)
				{
					$member = $this->pm_getuid(implode(', ', $names));
				}
			}

			if($member)
			{
				return $found ? LAN_PM_117 : array($member);
			}

			$unknown = array_diff_key($names, $found);

			if($unknown || !$found)
			{
				return LAN_PM_17 . ($unknown ? ': ' . e107::getParser()->attributeValue(implode(', ', $unknown)) : '');
			}

			return array_values(array_column($found, null, 'user_id'));
		}


		/**
		 * The recipients {@see private_message::classLimitsAllow()} lets the current user write to, less those who have blocked them; counts each such refusal against its block.
		 *
		 * @param array $recipients user rows, each carrying its user_id
		 * @return array
		 */
		protected function permittedRecipients($recipients)
		{
			$permitted = array();

			foreach($recipients as $to_info)
			{
				if($this->classLimitsAllow($to_info['user_id']))
				{
					$permitted[] = $to_info;
				}
			}

			return $this->withoutBlockers($permitted);
		}


		/**
		 *	Accept the attachments posted with a PM.
		 *
		 *	The random component lands in the stored name. Four decimal digits are
		 *	nine thousand guesses; sixteen hex characters are not. It carries no
		 *	underscore, so send_file()'s explode("_", $fname, 4) reads new and
		 *	already stored names alike.
		 *
		 *	The deny rules go down before the file does, so a directory is never
		 *	left holding an attachment it does not yet cover. They are read by
		 *	Apache alone; see e_file::protectDirectory().
		 *
		 *	@return array as returned by e_file::getUploaded()
		 */
		function processAttachments()
		{
			if(!$this->protectAttachmentPaths(USERID))
			{
				e107::getLog()->add('PM_ADM_12', $this->attachmentDir(USERID), E_LOG_WARNING);

				return array(array('error' => TRUE, 'message' => LAN_PM_116));
			}

			$randnum = e_random::hex(16);
			$type = 'attachment+' . $randnum . '_';

			return e107::getFile()->getUploaded("attachments", $type, array('max_file_count' => 3));
		}


/*--



		function breadcrumb($type = '', $other='')
		{
			if(!deftrue('BOOTSTRAP'))
			{
				return null;
			}

			$array = array();
			$array[0] = array('text' => LAN_PM, 'url' => e107::url('pm', 'index'));

			if(is_string($type))
			{
				$array[1] = array('text' => $type, 'url' => null);
			}
			elseif(is_array($type))
			{
				$array[1] = $type;
			}

			if(!empty($other))
			{
				$array[2] = array('text' => $other, 'url' => null);
			}

			e107::breadcrumb($array);

			return e107::getForm()->breadcrumb($array);

		}
*/
	}


	//$pm =& new private_message;
	$pm = new pm_extended($pm_prefs, $pmManager);

	$message = '';
	$pmSource = '';
	if(isset($_POST['pm_come_from']))
	{
		$pmSource = $tp->toDB($_POST['pm_come_from']);
	}
	elseif(isset($qs[2]))
	{
		$pmSource = $tp->toDB($qs[2]);
	}


	//Auto-delete message, if timeout set in admin
	$del_qry = array();
	$read_timeout = intval($pm_prefs['read_timeout']);
	$unread_timeout = intval($pm_prefs['unread_timeout']);
	if($read_timeout > 0)
	{
		$timeout = time() - ($read_timeout * 86400);
		$del_qry[] = array($timeout, '>');
	}
	if($unread_timeout > 0)
	{
		$timeout = time() - ($unread_timeout * 86400);
		$del_qry[] = array($timeout, '=');
	}
	if(count($del_qry) > 0)
	{
		// Preserve the legacy operator precedence: the original query was
		//   (cond1) OR (cond2) AND (pm_from = U OR pm_to = U)
		// where AND binds tighter than OR, i.e. only the LAST timeout condition
		// is ANDed with the ownership group; any earlier condition is ORed before it.
		$ownerCondition = $del_qry[count($del_qry) - 1];
		$priorConditions = array_slice($del_qry, 0, -1);

		$delQb = $sql->createQueryBuilder();
		$delQb->select('pm_id')->from('private_msg');

		foreach($priorConditions as $cond)
		{
			$delQb->orWhere(function($g) use ($cond) {
				$g->where('pm_sent', '<', $cond[0])
				  ->where('pm_read', $cond[1], 0);
			});
		}

		$delQb->orWhere(function($q) use ($ownerCondition) {
			$q->where('pm_sent', '<', $ownerCondition[0])
			  ->where('pm_read', $ownerCondition[1], 0)
			  ->where(function($owner) {
				  $owner->where('pm_from', USERID)->orWhere('pm_to', USERID);
			  });
		});

		$delList = $delQb->fetchAll();
		foreach($delList as $p)
		{
			$pm->del($p['pm_id'], true);
		}
	}


	if('del' == $action || isset($_POST['pm_delete_selected']))
	{
		if(isset($_POST['pm_delete_selected']))
		{
			foreach(array_keys($_POST['selected_pm']) as $id)
			{
				$message .= LAN_PM_24 . ": {$id} <br />";
				$message .= $pm->del($id);
			}
		}
		if('del' == $action)
		{
			$message = $pm->del($pm_proc_id);
		}
		if($pmSource)
		{
			$action = $pmSource;
		}
		else
		{
			if(substr($_SERVER['HTTP_REFERER'], -5) == 'inbox')
			{
				$action = 'inbox';
			}
			elseif(substr($_SERVER['HTTP_REFERER'], -6) == 'outbox')
			{
				$action = 'outbox';
			}
		}
		$pm_proc_id = 0;
		unset($qs);
	}


	if('delblocked' == $action || isset($_POST['pm_delete_blocked_selected']))
	{
		if(isset($_POST['pm_delete_blocked_selected']))
		{
			foreach(array_keys($_POST['selected_pm']) as $id)
			{
				$message .= LAN_PM_70 . ": {$id} <br />";
				$message .= $pm->block_del($id) . '<br />';
			}
		}
		elseif('delblocked' == $action)
		{
			$message = $pm->block_del($pm_proc_id);
		}
		$action = 'blocked';
		$pm_proc_id = 0;
		unset($qs);
	}


	if('block' == $action)
	{
		$message = $pm->block_add($pm_proc_id);
		$action = 'inbox';
		$pm_proc_id = 0;
	}


	if('unblock' == $action)
	{
		$message = $pm->block_del($pm_proc_id);
		$action = 'inbox';
		$pm_proc_id = 0;
	}


	if('get' == $action)
	{
		$pm->send_file($pm_proc_id, intval($qs[2]));
		exit;
	}


	require_once(HEADERF);

	if(isset($_POST['postpm']))
	{
		$message = $pm->post_pm();
		$action = 'outbox';
	}

	$mes = e107::getMessage();

	if($message != '')
	{
		$mes->add($message);
//	$ns->tablerender('', "<div class='alert alert-block'>". $message."</div>");
	}


	//-----------------------------------------
	//			DISPLAY TASKS
	//-----------------------------------------
	switch($action)
	{
		case 'send' :
//--			$ns->tablerender(LAN_PM, $pm->breadcrumb(LAN_PLUGIN_PM_NEW) . $mes->render() . $pm->show_send($pm_proc_id));
 			$sc->bc_type = LAN_PLUGIN_PM_NEW;
   			$sc->bc_other = NULL;
			$ns->tablerender(LAN_PM, $mes->render() . $pm->show_send($pm_proc_id));
			break;

		case 'reply' :
			$pmid = $pm_proc_id;
			
			if($pm_info = $pm->pm_get($pmid))
			{
				if($pm_info['pm_to'] != USERID)
				{
//--					$ns->tablerender(LAN_PM, $pm->breadcrumb(LAN_PM_55) . $mes->render() . LAN_PM_56);
    			$sc->bc_type = LAN_PM_55;
  	   		$sc->bc_other = NULL;
// To be reworked to use templates?
					$ns->tablerender(LAN_PM, $sc->sc_pm_breadcrumb() . $mes->render() . LAN_PM_56);
				}
				else
				{
//--					$ns->tablerender(LAN_PM, $pm->breadcrumb(LAN_PM_55) . $mes->render() . $pm->show_send($pm_info));
    			$sc->bc_type = LAN_PM_55;
  	   		$sc->bc_other = NULL;
// To be reworked to use templates?
					$ns->tablerender(LAN_PM, $sc->sc_pm_breadcrumb() . $mes->render() . $pm->show_send($pm_info));
				}
			}
			else
			{
//--				$ns->tablerender(LAN_PM, $pm->breadcrumb(LAN_PM_55) . $mes->render() . LAN_PM_57);
  			$sc->bc_type = LAN_PM_55;
	   		$sc->bc_other = NULL;
// To be reworked to use templates?
				$ns->tablerender(LAN_PM, $sc->sc_pm_breadcrumb() . $mes->render() . LAN_PM_57);
			}
			break;

		case 'inbox' :
			$caption = LAN_PM;

			if(THEME_LEGACY === true)
			{
				$caption .= ' - ' . LAN_PLUGIN_PM_INBOX;
			}

//--			$ns->tablerender($caption, $pm->breadcrumb(LAN_PLUGIN_PM_INBOX) . $mes->render() . $pm->show_inbox($pm_proc_id), 'PM');
			$sc->bc_type = LAN_PLUGIN_PM_INBOX;
			$sc->bc_other = NULL;
			$ns->tablerender($caption, $mes->render() . $pm->show_inbox($pm_proc_id), 'PM');
			break;

		case 'outbox' :
			$caption = LAN_PM;

			if(THEME_LEGACY === true)
			{
				$caption .= ' - ' . LAN_PLUGIN_PM_OUTBOX;
			}

//--			$ns->tablerender($caption, $pm->breadcrumb(LAN_PLUGIN_PM_OUTBOX) . $mes->render() . $pm->show_outbox($pm_proc_id), 'PM');
			$sc->bc_type = LAN_PLUGIN_PM_OUTBOX;
			$sc->bc_other = NULL;
			$ns->tablerender($caption, $mes->render() . $pm->show_outbox($pm_proc_id), 'PM');
			break;

		case 'show' :

			$pm->show_pm($pm_proc_id, $pmSource);
			break;

		case 'blocked' :
			$caption = LAN_PM;

			if(THEME_LEGACY === true)
			{
				$caption .= ' - ' . LAN_PM_66;
			}

//--			$ns->tablerender($caption, $pm->breadcrumb('blocked') . $mes->render() . $pm->showBlocked($pm_proc_id), 'PM');
			$sc->bc_type = 'blocked';
			$sc->bc_other = NULL;
			$ns->tablerender($caption, $mes->render() . $pm->showBlocked($pm_proc_id), 'PM');
			break;
	}


	require_once(FOOTERF);


