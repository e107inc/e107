<?php
/*
* e107 website system
*
* Copyright (C) 2008-2013 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
*/

/**
 *	@package    e107
 *	@subpackage	e107_handlers
 *
 *	Handler for 'notify' events - sends email notifications to the appropriate user groups
 */

if (!defined('e107_INIT')) { exit; }


/**
 *
 */
class notify
{
	public $notify_prefs;

	/** @var array[] the versions of a news item the notification shows, each with news_class, news_start, news_end and news_author */
	private $newsVersions = array();

	function __construct()
	{
		e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_notify.php');

		if(empty($this->notify_prefs))
		{
			$this->notify_prefs = (array) e107::getConfig('notify')->getPref();
		}

	}


	/**
	 * Register core and plugin notification events; a core entry is skipped unless {@see e107_event::isCoreEvent()} knows it, a plugin entry unless its event id is a plain word and {@see notify::providesNotifications()} accepts its folder.
	 */
	public function registerEvents()
	{
		$active = e107::getConfig()->get('notify');

		if(empty($active) && defset('e_PAGE') == 'notify.php')
		{
			e107::getMessage()->addDebug('All notifications are inactive!');
			return false;
		}

		$e_event = e107::getEvent();
		$tp = e107::getParser();

		if(varset($this->notify_prefs['event']))
		{
			foreach ($this->notify_prefs['event'] as $id => $status)
			{
				$include = null;

				if (varset($status['class']) != e_UC_NOBODY) // 255;
				{
					if(varset($status['include'])) // Plugin
					{
						if($tp->filter($id, 'w') !== $id || !$this->providesNotifications($status['include']))
						{
							continue;
						}

						$include 	= e_PLUGIN.$status['include']."/e_notify.php";

						if(varset($status['legacy']) != 1)
						{
							$class 		= $status['include']."_notify";
							$method 	= $id;
							$e_event->register($id, array($class, $method), $include);
						}
						else
						{
							$e_event->register($id, 'notify_'.$id, $include);
						}
					}
					else // core
					{
						if(method_exists($this, 'notify_'.$id)) // as found below.
						{
							$e_event->register($id, array('notify', 'notify_'.$id));
						}
						elseif($e_event->isCoreEvent($id))
						{
							$e_event->register($id, array('notify', 'generic')); // use generic notification.
						}
					}


				}
			}
		}

		return null;
	//	e107::getEvent()->debug();
	}


	/**
	 * True for a plugin folder in e_notify_list, or for an installed plugin whose folder has an e_notify.php.
	 *
	 * @param mixed $folder
	 * @return bool
	 */
	private function providesNotifications($folder)
	{
		if(!is_string($folder))
		{
			return false;
		}

		$listed = (array) e107::getPref('e_notify_list');
		$installed = (array) e107::getPref('plug_installed');

		return isset($listed[$folder]) || (array_key_exists($folder, $installed) && is_readable(e_PLUGIN.$folder.'/e_notify.php'));
	}


	/**
	 * Generic Notification method when none defined.
	 *
	 * @param $data
	 * @param $id
	 */
	function generic($data,$id)
	{
		$message = print_a($this->withoutCredentials($data),true); 
		$this->newsVersions = $this->newsVersionsIn($data);
		$this->sendForAuthor(0, $id, 'Event Triggered: '.$id, $message);	
	}

	/**
	 * @param mixed $data what an event was triggered with
	 * @return mixed the same, less the password, key and settings an account record holds
	 */
	private function withoutCredentials($data)
	{
		if(is_array($data))
		{
			unset($data['user_password'], $data['user_sess'], $data['user_prefs']);
		}

		return $data;
	}


	/**
	 * Send an email notification following an event.
	 *
	 * The email is sent via a common interface, which will send immediately for small numbers of recipients, and queue for larger.
	 *
	 * @param string $id      - identifies event actions
	 * @param string $subject - subject for email
	 * @param string $message - email message body
	 * @param array  $media
	 * @return array|bool
	 * @see notify::sendForAuthor() for a subject and message a user wrote
	 *
	 * @todo handle 'everyone except' clauses (email address filter done)
	 * @todo set up pref to not notify originator of event which caused notify (see $blockOriginator)
	 */
	function send($id, $subject, $message, $media=array())
	{
		$tp = e107::getParser();

		return $this->deliver($id, $tp->toEmail($subject), $message, $media, 0, true);
	}


	/**
	 * Send an email notification whose subject and message a user wrote; they expand shortcodes only if that user is an administrator.
	 *
	 * @param int    $author  user ID of whoever wrote the subject and message, 0 for none
	 * @param string $id      identifies event actions
	 * @param string $subject subject for email
	 * @param string $message email message body
	 * @param array  $media
	 * @return array|bool
	 */
	public function sendForAuthor($author, $id, $subject, $message, $media = array())
	{
		$tp = e107::getParser();

		return $this->deliver($id, $tp->toEmail($subject, '', $tp->shortcodeModifiersForAuthor('parse_sc, no_make_clickable', $author)), $message, $media, (int) $author);
	}


	/**
	 * Which members of the class an event is configured for are sent it: for a news item, those who may read every version shown, and the administrators whose news list shows it; a plugin's e_notify.php overrides this to leave out those who may not see what the event is about.
	 *
	 * @param string $id    event ID
	 * @param array  $users user rows, each with user_id, user_name, user_email, user_join, user_lastvisit, user_class, user_admin and user_perms
	 * @return array the rows to send to
	 */
	protected function filterRecipients($id, array $users)
	{
		$versions = $this->newsVersions;

		if(!$versions)
		{
			return $users;
		}

		return array_filter($users, function ($row) use ($versions)
		{
			$user = new e_system_user($row);

			foreach($versions as $version)
			{
				if(!e_news_item::isVisibleTo($version, $user->getClassList()) && !$this->isListedFor($user, $version))
				{
					return false;
				}
			}

			return true;
		});
	}


	/**
	 * @param e_user_model $user
	 * @param array $version a version of a news item
	 * @return bool whether the news list of the admin area shows it to this user
	 */
	private function isListedFor($user, array $version)
	{
		$author = e107::getObject('news')->limitedToAuthor($user);

		return $user->checkAdminPerms('H|H0|H1|H2') && ($author === 0 || $author === (int) $version['news_author']);
	}


	/**
	 * The versions of a news item an event's data holds: the stored item, and the one it replaced.
	 *
	 * @param mixed $data what the event passes: the item itself, or the newData, oldData, id and table of an admin page
	 * @return array[] none when the data is not about a news item
	 */
	private function newsVersionsIn($data)
	{
		$fields = array('news_class', 'news_start', 'news_end', 'news_author');
		$old = array();

		if(isset($data['table'], $data['id']) && $data['table'] === 'news')
		{
			$old = (array) $data['oldData'];
			$data = array('news_id' => $data['id']);
		}

		if(empty($data['news_id']))
		{
			return array();
		}

		$stored = e107::getDb()->createQueryBuilder()
			->select($fields)->from('news')
			->where('news_id', (int) $data['news_id'])
			->fetchRow();

		return array_values(array_filter(array($stored, array_intersect_key($old, array_flip($fields)))));
	}


	/**
	 * Who {@see notify::deliver()} mails for an event, in a form two events can be compared by.
	 *
	 * @param string $id
	 * @return array|null the class $id is set to notify, with the address or recipient that class reads, or null for nobody
	 */
	protected function recipientsOf($id)
	{
		$set = varset($this->notify_prefs['event'][$id]);
		$class = isset($set['class']) ? (string) $set['class'] : '';

		if($class === '' || $class === (string) e_UC_NOBODY)
		{
			return null;
		}

		if($class === 'email')
		{
			return array($class, varset($set['email']));
		}

		return array($class, strpos($class, '::') === false ? null : varset($set['recipient']));
	}


	/**
	 * @param string $id
	 * @param string $subject rendered subject
	 * @param string $message message body, expanded for each recipient only if $author is an administrator
	 * @param array  $media
	 * @param int    $author  user ID recorded as the message's author, 0 for none
	 * @param bool   $parseBody expand the message's shortcodes for each recipient whoever wrote it, as send() always has
	 * @return array|bool
	 */
	private function deliver($id, $subject, $message, $media, $author, $parseBody = false)
	{

		$tp = e107::getParser();
		$sql = e107::getDb();

		$message = $tp->replaceConstants($tp->inOneReading($message, true, true), "full");
	//	$message = $tp->toEmail($message);
		$emailFilter = '';
		$notifyTarget = $this->notify_prefs['event'][$id]['class'];
		$qry = '';

		if ($notifyTarget == '-email')
		{
			$emailFilter = $this->notify_prefs['event'][$id]['email'];
		}

		$blockOriginator = FALSE;		// TODO: set this using a pref
		$recipients = array();

		if(strpos($notifyTarget, '::') !== false) // custom router @see e107_plugins/_blank/e_notify.php
		{
			list($class,$method) = explode('::', $notifyTarget);

			if($cls = e107::getAddon($class,'e_notify'))
			{
				$evData = [
					'id'            => $id,
					'subject'       => $subject,
					'message'       => $message,
					'recipient'     => varset($this->notify_prefs['event'][$id]['recipient'])
				];

				return e107::callMethod($cls, $method, $evData);
			}

			return false;
		}
		elseif ($notifyTarget == 'email') // Single email address - that can always go immediately
		{
			if (!$blockOriginator || ($this->notify_prefs['event'][$id]['email'] != USEREMAIL))
			{
				$recipients[] = array(
					'mail_recipient_email' => $this->notify_prefs['event'][$id]['email'],
					'mail_target_info'		=> array(
						'SUBJECT'               => $subject,
						'DATE_SHORT'            => $tp->toDate(time(),'short'),
						'DATE_LONG'             => $tp->toDate(time(),'long'),
					)
				 );
			}
		}
		elseif (is_numeric($notifyTarget))
		{
			$qb = $sql->createQueryBuilder();
			$qb->select('user_id', 'user_name', 'user_email', 'user_join', 'user_lastvisit', 'user_class', 'user_admin', 'user_perms')->from('user');

			switch ($notifyTarget)
			{
				case e_UC_MAINADMIN :
					$qb->where('user_admin', 1)->where('user_perms', '0')->where('user_ban', 0);
					break;
				case e_UC_ADMIN :
					$qb->where('user_admin', 1)->where('user_ban', 0);
					break;
				case e_UC_MEMBER :
					$qb->where('user_ban', 0);
					break;
				default :
					$qb->where('user_ban', 0)
						->where($qb->expr()->regexp('user_class', '(^|,)('.$notifyTarget.')(,|$)'));
					break;
			}

			if ($blockOriginator)
			{
				$qb->where('user_id', '!=', USERID);
			}

			// Now add email addresses to the list
			foreach ($this->filterRecipients($id, $qb->fetchAll()) as $row)
			{
					if ($row['user_email'] != $emailFilter)
					{

						$unsubscribe = array('date'=>$row['user_join'],'email'=>$row['user_email'],'id'=>$row['user_id'], 'plugin'=>'user', 'userclass'=>$notifyTarget);
						$signature = e107::getEmail()->unsubscribeSignature($unsubscribe);
						$urlQuery = http_build_query($unsubscribe + array('sig' => $signature),'','&');
						$exclude  = array(e_UC_MEMBER,e_UC_ADMIN, e_UC_MAINADMIN); // no unsubscribing from these classes.
						$offerUnsubscribe = ($signature !== false) && !in_array($notifyTarget, $exclude);
						$unsubUrl   = SITEURL."unsubscribe.php?id=".base64_encode($urlQuery);
						$unsubMessage =  "This message was sent to ".e107::getParser()->attributeValue($row['user_email']).". If you don't want to receive these emails in the future, please <a href='".$unsubUrl."'>unsubscribe</a>.";


						$recipients[] = array(
							'mail_recipient_id'     => $row['user_id'],
							'mail_recipient_name'   => $row['user_name'],		// Should this use realname?
							'mail_recipient_email'  => $row['user_email'],
							'mail_target_info'		=> array(
								'USERID'		        => $row['user_id'],
								'DISPLAYNAME' 	        => $row['user_name'],
								'SUBJECT'               => $subject,
								'USERNAME' 		        => $row['user_name'],
								'USERLASTVISIT'         => $row['user_lastvisit'],
								'UNSUBSCRIBE'	        => $offerUnsubscribe ? $unsubUrl : '',
								'UNSUBSCRIBE_MESSAGE'   => $offerUnsubscribe ? $unsubMessage : '',
								'USERCLASS'             => $notifyTarget,
								'DATE_SHORT'            => $tp->toDate(time(),'short'),
								'DATE_LONG'             => $tp->toDate(time(),'long'),


							)
						);
					}
				}

		}

		$devMode =  e107::getPref('developer', false);

		if((deftrue('ADMIN') || $devMode) && E107_DEBUG_LEVEL > 0 || deftrue('e_DEBUG_NOTIFY'))
		{
			$data = array('id'=>$id, 'subject'=>$subject, 'recipients'=> $recipients, 'prefs'=>$this->notify_prefs['event'][$id], 'message'=>$message);

			e107::getMessage()->addDebug("<b>Mailing is simulated only while in DEBUG mode.</b>");
			e107::getMessage()->addDebug(print_a($data,true));
			e107::getLog()->add('Notify Debug', $data, E_LOG_INFORMATIVE, "NOTIFY_DBG");
			return;
		}

		$siteadminemail = e107::getPref('siteadminemail');
		$siteadmin = e107::getPref('siteadmin');

		if (count($recipients))
		{
			require_once(e_HANDLER.'mail_manager_class.php');
			$mailer = new e107MailManager;

			// Create the mail body
			$mailData = array(
				'mail_total_count'      => count($recipients),
				'mail_content_status' 	=> MAIL_STATUS_TEMP,
				'mail_create_app' 		=> 'core',
				'mail_title' 			=> 'NOTIFY',
				'mail_subject' 			=> $subject,
				'mail_sender_email' 	=> e107::getPref('replyto_email',$siteadminemail),
				'mail_sender_name'		=> e107::getPref('replyto_name',$siteadmin),
				'mail_notify_complete' 	=> 0,			// NEVER notify when this email sent!!!!!
				'mail_body' 			=> $message,
				'mail_body_author'      => (int) $author,
				'mail_body_parse'       => $parseBody ? 1 : 0,
				'template'				=> 'notify',
				'mail_send_style'       => 'notify'
			);

			if(!empty($media) && is_array($media))
			{
				foreach($media as $k=>$v)
				{
					$mailData['mail_media'][$k] = array('path'=>$v);
				}
			}

			$mailer->sendEmails('notify', $mailData, $recipients);

			e107::getLog()->addEvent(10,-1,'NOTIFY',$subject,$message,FALSE,LOG_TO_ROLLING);
		}
		else
		{
			$data = array('qry'=>$qry, 'error'=>'No recipients');
			e107::getLog()->add('Notify Debug', $data,  E_LOG_WARNING, "NOTIFY_DBG");
		}
	}





	// ---------------------------------------


	/**
	 * @param $data
	 */
	public function notify_usersup($data)
	{
		$message = "";
		foreach ($this->withoutCredentials($data) as $key => $value)
		{
			if($key != "password1" && $key != "password2" && $key != "email_confirm" && $key != "register")
			{
				if(is_array($value))  // show user-extended values.
				{
					foreach($value as $k => $v)
					{
						$message .= $this->line(str_replace("user_","",$k), $v);
					}
				}
				else
				{
					$message .= $this->line($key, $value);
				}
			}
		}

		$this->sendForAuthor(0, 'usersup', defset('NT_LAN_US_1'), $message);
	}

	/**
	 * @param string $name
	 * @param string $value text as it was posted
	 * @return string both as text on a line of an HTML mail
	 */
	private function line($name, $value)
	{
		return htmlspecialchars($name.': '.$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'<br />';
	}

	/**
	 * @param $data
	 */
	function notify_userveri($data)
	{
		$msgtext = NT_LAN_UV_2.' '.$data['user_id']."\n";
		$msgtext .= NT_LAN_UV_3.' '.$data['user_loginname']."\n";
		$msgtext .= NT_LAN_UV_4.' '.e107::getIPHandler()->getIP(FALSE);

		$this->sendForAuthor(varset($data['user_id'], 0), 'userveri', NT_LAN_UV_1, $msgtext);
	}


	/**
	 * @param $data
	 * @return void
	 */
	function notify_login($data)
	{
		$message = "";
		foreach ($data as $key => $value)
		{
			$message .= $key.': '.e107::getParser()->attributeValue($value).'<br />';
		}

		$user = !empty($data['user_name']) ? " (".$data['user_name'].")" : "";

		if($ip = e107::getIPHandler()->getIP(true))
		{
			$message .= 'user_ip: '.$ip.'<br />';
		}

		$this->sendForAuthor(varset($data['user_id'], 0), 'login', defset('NT_LAN_LI_1') . $user, $message);
	}

	/**
	 * @return void
	 */
	function notify_logout()
	{
		$this->sendForAuthor(0, 'logout', NT_LAN_LO_1, USERID.'. '.USERNAME.' '.NT_LAN_LO_2);
	}

	/**
	 * @param $data
	 * @return void
	 */
	function notify_flood($data)
	{
		$this->sendForAuthor(0, 'flood', NT_LAN_FL_1, NT_LAN_FL_2.': '.e107::getIPHandler()->ipDecode($data, TRUE));
	}

	/**
	 * @param $data
	 * @return void
	 */
	function notify_subnews($data)
	{
		$message = "";
		foreach ($data as $key => $value)
		{
			$message .= $key.': '.$value.'<br />';
		}

		$this->sendForAuthor(varset($data['submitnews_user'], 0), 'subnews', NT_LAN_SN_1, $message);
	}

	/**
	 * @param $data
	 * @return void
	 */
	function notify_newspost($data)
	{
		$this->newsVersions = $this->newsVersionsIn($data);
		$message = '<b>'.$data['news_title'].'</b>';
		if (vartrue($data['news_summary'])) $message .= '<br /><br />'.$data['news_summary'];
		if (vartrue($data['news_body'])) $message .= '<br /><br />'.$data['news_body'];
		if (vartrue($data['news_extended'])) $message.= '<br /><br />'.$data['news_extended'];
		$this->sendForAuthor(varset($data['news_author'], 0), 'newspost', $data['news_title'], e107::getParser()->text_truncate(e107::getParser()->toDB($message), 400, '...'));
	}

	/**
	 * @param $data
	 * @return void
	 */
	function notify_newsupd($data)
	{
		$this->newsVersions = $this->newsVersionsIn($data);
		$message = '<b>'.$data['news_title'].'</b>';
		if (vartrue($data['news_summary'])) $message .= '<br /><br />'.$data['news_summary'];
		if (vartrue($data['news_body'])) $message .= '<br /><br />'.$data['news_body'];
		if (vartrue($data['news_extended'])) $message.= '<br /><br />'.$data['news_extended'];
		$this->sendForAuthor(varset($data['news_author'], 0), 'newsupd', NT_LAN_NU_1.': '.$data['news_title'], e107::getParser()->text_truncate(e107::getParser()->toDB($message), 400, '...'));
	}

	/**
	 * @param $data
	 * @return void
	 */
	function notify_newsdel($data)
	{
		$this->sendForAuthor(0, 'newsdel', NT_LAN_ND_1, NT_LAN_ND_2.': '.$data);
	}


	/**
	 * @param $data
	 * @return void
	 */
	function notify_maildone($data)
	{
		$message = '<b>'.$data['mail_subject'].'</b><br /><br />'.$data['mail_body'];
		$this->sendForAuthor(varset($data['mail_creator'], 0), 'maildone', NT_LAN_ML_1.': '.$data['mail_subject'], $message);
	}


	/**
	 * @param $data
	 * @return void
	 */
	function notify_fileupload($data)
	{
		$message = '<b>'.$data['upload_name'].'</b><br /><br />'.$data['upload_description'].'<br /><br />'.$data['upload_size'].'<br /><br />'.$data['upload_user'];
		$this->sendForAuthor(varset($data['upload_user'], 0), 'fileupload', $data['upload_name'], $message);
	}


	/**
	 * @param $data
	 * @return void
	 */
	function notify_admin_news_created($data)
	{
		$this->notify_newspost($data);
	}


	/**
	 * @param $data
	 * @return void
	 */
	function notify_admin_news_notify($data)
	{
		$this->newsVersions = $this->newsVersionsIn($data);
		$tp = e107::getParser();
		$sql = e107::getDb();

		$author = $sql->createQueryBuilder()
			->select('user_name')->from('user')
			->where('user_id', (int) $data['news_author'])
			->setMaxResults(1)
			->fetchOne();


		$template = "<h4><a href='{NEWS_URL}'>{NEWS_TITLE}</a></h4>
					<div class='summary'>{NEWS_SUMMARY}</div>
					<div class='author'>".LAN_POSTED_BY.": {NEWS_AUTHOR}</div>
					<div><a class='btn btn-primary' href='{NEWS_URL}'>".LAN_CLICK_TO_VIEW."</a></div>
					";

		$shortcodes = array(
			'NEWS_URL'      => e107::getUrl()->create('news/view/item', $data,'full=1&encode=0'),
			'NEWS_TITLE'    => $tp->toHTML($data['news_title']),
			'NEWS_SUMMARY'  => $tp->toEmail($data['news_summary'], '', 'no_make_clickable'),
			'NEWS_AUTHOR'   => $tp->toHTML($author)
		);

		$img = explode(",",$data['news_thumbnail']);

		$message = $tp->simpleParse($template, $shortcodes);

		$this->sendForAuthor($data['news_author'], 'admin_news_notify', $data['news_title'], $message, $img);


	}




}

	/*
	if (isset($nt->notify_prefs['plugins']) && e_PAGE != 'notify.php')
	{
	foreach ($nt->notify_prefs['plugins'] as $plugin_id => $plugin_settings)
	{
	if(is_readable(e_PLUGIN.$plugin_id.'/e_notify.php'))
	{
	require_once(e_PLUGIN.$plugin_id.'/e_notify.php');
	}
		}
		}

	*/

