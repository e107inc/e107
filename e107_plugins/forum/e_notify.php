<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Forum plugin notify configuration
 *
*/

if (!defined('e107_INIT')) { exit; }

e107::lan('forum','notify',true); 

// v2.x Standard 
class forum_notify extends notify
{		
	/** @var int[] the forums the notification is about */
	private $forumIds = array();

	/** @var bool[] keyed by event, whether the mail that stays was sent and the other event of its save has not asked yet */
	private static $mailed = array();

	function config()
	{
			
		$config = array();
	
		$config[] = array(
			'name'			=> LAN_FORUM_NT_NEWTOPIC,
			// 'function'		=> "forum_nt",
			'function'		=> "user_forum_topic_created",
			'category'		=> ''
		);	

		$config[] = array(
			'name'			=> LAN_FORUM_NT_NEWTOPIC_PROB,
			//'function'		=> "forum_ntp",
			'function'		=> "user_forum_topic_created_probationary",
			'category'		=> ''
		);

		$config[] = array(
			'name'			=> LAN_FORUM_NT_TOPIC_UPDATED,
			'function'		=> "user_forum_topic_updated",
			'category'		=> ''
		);	

		$config[] = array(
			'name'			=> LAN_FORUM_NT_TOPIC_DELETED,
			//'function'		=> "forum_topic_del",
			'function'		=> "user_forum_topic_deleted",
			'category'		=> ''
		);

		$config[] = array(
			'name'			=> LAN_FORUM_NT_TOPIC_MOVED,
			'function'		=> "user_forum_topic_moved",
			'category'		=> ''
		);
/*
	    // todo: implement thread split
		$config[] = array(
			'name'			=> LAN_FORUM_NT_TOPIC_SPLIT,
			//'function'		=> "forum_topic_split",
			'function'		=> "user_forum_topic_split",
			'category'		=> ''
		);	
*/
		$config[] = array(
			'name'			=> LAN_FORUM_NT_POST_CREATED,
			'function'		=> "user_forum_post_created",
			'category'		=> ''
		);	

		$config[] = array(
			'name'			=> LAN_FORUM_NT_POST_UPDATED,
			'function'		=> "user_forum_post_updated",
			'category'		=> ''
		);

		$config[] = array(
			'name'			=> LAN_FORUM_NT_POST_DELETED,
			//'function'		=> "forum_post_del",
			'function'		=> "user_forum_post_deleted",
			'category'		=> ''
		);

		$config[] = array(
			'name'			=> LAN_FORUM_NT_POST_REPORTED,
			//'function'		=> "forum_post_rep",
			'function'		=> "user_forum_post_report",
			'category'		=> ''
		);		

		return $config;
	}


	/**
	 * Leave out the members who may not view a forum the notification names.
	 *
	 * @param string $id
	 * @param array  $users
	 * @return array
	 */
	protected function filterRecipients($id, array $users)
	{
		if($this->forumIds === array())
		{
			return $users;
		}

		require_once(e_PLUGIN.'forum/forum_class.php');
		$readers = array_flip(e107forum::readersAmong(array_column($users, 'user_id'), $this->forumIds));

		return array_filter($users, function ($user) use ($readers)
		{
			return isset($readers[(int) $user['user_id']]);
		});
	}


	/**
	 * One save can fire two events; the one that gives way names the other in 'companion_event'.
	 *
	 * @param string $event
	 * @param array $data the event's data
	 * @return bool whether the notification for the companion event went to the recipients of $event, or for a new topic is the forum's own and set to follow
	 */
	private function companionTellsTheSame($event, $data)
	{
		if(empty($data['companion_event']))
		{
			return false;
		}

		$companion = $data['companion_event'];
		$told = ($event === 'user_forum_post_created') ? varset($this->notify_prefs['event'][$companion]['include']) === 'forum' : !empty(self::$mailed[$companion]);
		unset(self::$mailed[$companion]);

		return $told && $this->recipientsOf($companion) !== null && $this->recipientsOf($companion) === $this->recipientsOf($event);
	}

	/**
	 * Send the notification for an event that another one of the same save can give way to.
	 *
	 * @param string $event
	 * @param string $subject
	 * @param string $message
	 * @param bool   $stays whether it is $event that stays; false where $event itself names a companion
	 * @return void
	 */
	private function sendBesideCompanion($event, $subject, $message, $stays)
	{
		self::$mailed[$event] = $this->sendForAuthor(0, $event, $subject, $message) !== false && $stays;
	}

	private function getData($type, $id)
	{
		if (intval($id) < 1) return false;

		switch($type)
		{
			case 'post':
				$qb = e107::getDb()->createQueryBuilder();
				$row = $qb->select('t.thread_forum_id', 'f.forum_name', 'f.forum_sef', 't.thread_id', 't.thread_name', 'p.post_entry')
					->from('forum_post', 'p')
					->leftJoin('forum_thread', 't', $qb->expr()->compareColumns('t.thread_id', 'p.post_thread'))
					->leftJoin('forum', 'f', $qb->expr()->compareColumns('f.forum_id', 't.thread_forum_id'))
					->where('p.post_id', (int) $id)
					->fetchRow();
				break;

			case 'thread':
				$qb = e107::getDb()->createQueryBuilder();
				$row = $qb->select('t.thread_forum_id', 'f.forum_name', 'f.forum_sef', 't.thread_id', 't.thread_name')
					->from('forum_thread', 't')
					->leftJoin('forum', 'f', $qb->expr()->compareColumns('f.forum_id', 't.thread_forum_id'))
					->where('t.thread_id', (int) $id)
					->fetchRow();
				break;

			default:
				return false;
		}

		if(!$row)
		{
			return false;
		}

		$this->forumIds = array((int) $row['thread_forum_id']);
		$row['forum_name'] = e107::getParser()->storedHtmlWithoutScript($row['forum_name'], false);

		return $row;

	}
	
	//function forum_nt($data) 
	function user_forum_topic_created($data) 
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: New thread created';
		}
		else
		{
			$sef = $data['thread_sef'];

			$data = $this->getData('post', vartrue($data['post_id'], 0));
			if ($data === false) return false;

			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_NEWTOPIC_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name'])),
				'post' => e107::getParser()->toHTML($data['post_entry'], true, 'USER_BODY')
			));
		}
		$this->sendForAuthor(0, 'user_forum_topic_created', LAN_PLUGIN_FORUM_NAME, $message);
		return true;
	}

	//function forum_ntp($data)
	function user_forum_topic_created_probationary($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: New thread (probationary) created';
		}
		else
		{
			$sef = $data['thread_sef'];

			$data = $this->getData('post', vartrue($data['post_id'], 0));
			if ($data === false) return false;

			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_NEWTOPIC_PROB_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name'])),
				'post' => e107::getParser()->toHTML($data['post_entry'], true, 'USER_BODY')
			));
		}

		$this->sendForAuthor(0, 'user_forum_topic_created_probationary', LAN_FORUM_NT_7, $message);
		return true;
	}

	function user_forum_topic_moved($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Thread moved';
		}
		else
		{
			if(!isset($data['old_thread']) || !isset($data['new_thread']))
			{
				return false;
			}

			$this->forumIds = array((int) $data['old_thread']['forum_id'], (int) $data['new_thread']['forum_id']);

			$url = e107::url('forum', 'forum', array('forum_sef' => $data['new_thread']['forum_sef'], 'forum_id' => $data['new_thread']['forum_id']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_TOPIC_MOVED_MSG), array(
				'user' => USERNAME,
				'forum' => e107::getParser()->storedHtmlWithoutScript($data['old_thread']['forum_name'], false),
				'forum2' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->storedHtmlWithoutScript($data['new_thread']['forum_name'], false)),
				'thread' => e107::getParser()->attributeValue($data['new_thread']['thread_name'])
			));
		}

		$this->sendForAuthor(0, 'user_forum_topic_moved', LAN_FORUM_NT_13, $message);
		return true;
	}

	//function forum_topic_del($data)
	function user_forum_topic_deleted($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Thread deleted';
		}
		else
		{
			if(isset($data['thread_id']) && intval($data['thread_id']) < 1)
			{
				return false;
			}

			$this->forumIds = array((int) $data['forum_id']);

			$url = e107::url('forum', 'forum', array('forum_id' => $data['forum_id'], 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_TOPIC_DELETED_MSG), array(
				'user' => USERNAME,
				'forum' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->storedHtmlWithoutScript($data['forum_name'], false)),
				'thread' => e107::getParser()->attributeValue($data['thread_name'])
			));
		}

		$this->sendForAuthor(0, 'user_forum_topic_deleted', LAN_FORUM_NT_8, $message);
		return true;
	}

	function user_forum_topic_updated($data)
	{
		if($this->companionTellsTheSame('user_forum_topic_updated', $data))
		{
			return true;
		}

		$stays = empty($data['companion_event']);

		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Thread updated';
		}
		else
		{
			$data = $this->getData('thread', vartrue($data['thread_id'],0));
			if ($data === false) return false;

			$sef = eHelper::title2sef($data['thread_name'],'dashl');

			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_TOPIC_UPDATED_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name']))
			));
		}
		$this->sendBesideCompanion('user_forum_topic_updated', LAN_FORUM_NT_12, $message, $stays);
		return true;
	}

	//function forum_topic_split($data)
	function user_forum_topic_split($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Topic splitted';
		}
		else
		{
			$message = $data;
		}

		$this->sendForAuthor(0, 'forum_topic_split', LAN_FORUM_NT_9, $message);
	}

	function user_forum_post_created($data)
	{
		if($this->companionTellsTheSame('user_forum_post_created', $data))
		{
			return true;
		}

		$stays = empty($data['companion_event']);

		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Post created';
		}
		else
		{
			$data = $this->getData('post', vartrue($data['post_id'], 0));
			if ($data === false) return false;

			$sef = eHelper::title2sef($data['thread_name'],'dashl');
			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_POST_CREATED_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name'])),
				'post' => e107::getParser()->toHTML($data['post_entry'], true, 'USER_BODY')
			));
		}
		$this->sendBesideCompanion('user_forum_post_created', LAN_FORUM_NT_14, $message, $stays);
		return true;
	}

	function user_forum_post_updated($data)
	{
		if($this->companionTellsTheSame('user_forum_post_updated', $data))
		{
			return true;
		}

		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Post updated';
		}
		else
		{
			$data = $this->getData('post', vartrue($data['post_id'], 0));
			if ($data === false) return false;

			$sef = eHelper::title2sef($data['thread_name'],'dashl');
			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_POST_UPDATED_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name'])),
				'post' => e107::getParser()->toHTML($data['post_entry'], true, 'USER_BODY')
			));
		}
		$this->sendForAuthor(0, 'user_forum_post_updated', LAN_FORUM_NT_15, $message);
		return true;
	}

	//function forum_post_del($data)
	function user_forum_post_deleted($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Post deleted';
		}
		else
		{
			$entry = e107::getParser()->toHTML($data['post_entry'], true, 'USER_BODY');
			$postid = $data['post_id'];

			$data = $this->getData('thread', vartrue($data['post_thread'], 0));
			if ($data === false) return false;

			$sef = eHelper::title2sef($data['thread_name'],'dashl');
			$url = e107::url('forum', 'topic', array('thread_id' => $data['thread_id'], 'thread_sef' => $sef, 'forum_sef' => $data['forum_sef']), array('mode' => 'full'));
			$message = e107::getParser()->lanVars(nl2br(LAN_FORUM_NT_POST_DELETED_MSG), array(
				'user' => USERNAME,
				'forum' => $data['forum_name'],
				'thread' => sprintf('<a href="%s">%s</a>', $url, e107::getParser()->attributeValue($data['thread_name'])),
				'postid' => $postid,
				'post' => $entry
			));
		}
		$this->sendForAuthor(0, 'user_forum_post_deleted', LAN_FORUM_NT_10, $message);
		return true;
	}

	//function forum_post_rep($data)
	function user_forum_post_report($data)
	{
		if (isset($data['id']) && isset($data['data']))
		{
			$message = 'Notify test: Post reported';
		}
		else
		{
			$message = $data['notify_message'];
			$this->forumIds = array((int) e107::getDb()->createQueryBuilder()
				->select('thread_forum_id')->from('forum_thread')
				->where('thread_id', (int) varset($data['thread_id']))
				->fetchOne());
		}

		$this->sendForAuthor(0, 'user_forum_post_report', LAN_FORUM_NT_11, $message);
		return true;
	}
	
}