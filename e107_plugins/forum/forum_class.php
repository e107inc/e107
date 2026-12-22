<?php
/*
* e107 website system
*
* Copyright (c) 2008-2014 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
* Forum class
*
*/

use e107\System\ExecutionLimit;

// TODO LAN

/* Forum Header File */
if (!defined('e107_INIT')) { exit; }

e107::js('forum', 'js/forum.js', 'jquery', 5);
e107::css('forum','forum.css');

e107::lan('forum', "front", true);

if(!deftrue('BOOTSTRAP')) // test with 'jayya'
{
		$bcDefs = array(
			'FORLAN_11' => 'LAN_FORUM_0039',
			'FORLAN_12' => 'LAN_FORUM_0040',
			'FORLAN_13' => 'LAN_FORUM_0040',
			'FORLAN_14' => 'LAN_FORUM_0040',
			'FORLAN_15' => '',
			'FORLAN_16' => 'LAN_FORUM_1012',
			'FORLAN_17' => 'LAN_FORUM_1013',
			'FORLAN_18' => 'LAN_FORUM_1014',
			'LAN_435'   => 'LAN_DELETE',
			'LAN_401'   => 'LAN_FORUM_4011',
			'LAN_398'   => 'LAN_FORUM_4012',
			'LAN_399'   => 'LAN_FORUM_4013',
			'LAN_400'   => 'LAN_FORUM_4014',
			'LAN_402'   => 'LAN_FORUM_5019',
			'LAN_199'   => 'LAN_SEARCH',
			'LAN_397'   => 'LAN_FORUM_0030',
			'LAN_396'   => 'LAN_FORUM_1013',
			'LAN_392'   => 'LAN_FORUM_0070',
			'LAN_391'   => 'LAN_FORUM_4009',
			'LAN_400'   => 'LAN_EDIT',
			'LAN_401'   => 'LAN_FORUM_2041',
			'LAN_406'   => 'LAN_EDIT',
			'LAN_435'   => 'LAN_DELETE',
			'LAN_397'   => 'LAN_FORUM_2044',
			'LAN_398'   => 'LAN_FORUM_4007',
			'FORLAN_105'    => 'LAN_FORUM_3052',
			'LAN_408'   => 'LAN_FORUM_0007',
			'LAN_413'   => 'LAN_FORUM_2046',
			'FORLAN_10' => 'LAN_FORUM_1018',

		);

		e107::getLanguage()->bcDefs($bcDefs);
}

// include_lan(e_PLUGIN.'forum/languages/'.e_LANGUAGE.'/lan_forum.php');
foreach(array(
	THEME.'templates/forum/forum_icons_template.php', // Preferred v2.x location.
	THEME.'forum/forum_icons_template.php',
	THEME.'forum_icons_template.php',
) as $forumIconsTemplate)
{
	if(file_exists($forumIconsTemplate))
	{
		require_once($forumIconsTemplate);
		break;
	}
}

unset($forumIconsTemplate);

require_once(e_PLUGIN.'forum/templates/forum_icons_template.php');

class e107forum
{
//	var $fieldTypes = array();
	private $userViewed;
	private $permList = array();
	public $modArray, $prefs;
	public $e107;

	/** @var array moderator rows keyed by userclass */
	private $moderatorsByClass = array();
	private $forumData = array();

	/** @var bool whether the post being added opens a topic that {@see e107forum::threadAdd()} announces after it */
	private $opensTopic = false;

	/** @var string|null the event {@see e107forum::threadAdd()} fires for the topic being added, once {@see e107forum::topicCreatedEvent()} has decided it */
	private $topicCreatedEvent = null;

	/** @var bool[] keyed by id, the topics {@see e107forum::threadUpdate()} has announced and {@see e107forum::postUpdate()} has not followed yet */
	private $announcedUpdates = array();

	public function __construct($update= false)
	{

		if (!empty($_POST['fjsubmit']) && !empty($_POST['forumjump']))
		{
			// The dropdown posts back the URL of the forum the visitor picked, so
			// the destination arrives from the request and is validated before it
			// is followed.
			$url = e107::getRedirect()->verifyDestinationUrl($_POST['forumjump']);

			if($url === false)
			{
				$url = e107::url('forum', 'index', null, array('mode' => 'full'));
			}

			e107::getRedirect()->go($url);
			exit;
		}

		$this->e107 = e107::getInstance();
		$tp = e107::getParser();
		$this->userViewed = array();
		$this->modArray = array();

		if($update === false)
		{
			$this->loadPermList();
		}

		$this->prefs = e107::getPlugConfig('forum');
		if(!$this->prefs->get('postspage')) {
			$this->setDefaults();
		}

		$this->getForumData();
//		var_dump($this->prefs);

/*
		$this->fieldTypes['forum_post']['post_user'] 			= 'int';
		$this->fieldTypes['forum_post']['post_forum'] 			= 'int';
		$this->fieldTypes['forum_post']['post_datestamp'] 		= 'int';
		$this->fieldTypes['forum_post']['post_edit_datestamp']	= 'int';
		$this->fieldTypes['forum_post']['post_edit_user']		= 'int';
		$this->fieldTypes['forum_post']['post_thread'] 			= 'int';
		$this->fieldTypes['forum_post']['post_options'] 		= 'escape';
		$this->fieldTypes['forum_post']['post_attachments'] 	= 'escape';

		$this->fieldTypes['forum_thread']['thread_user'] 		= 'int';
		$this->fieldTypes['forum_thread']['thread_lastpost'] 	= 'int';
		$this->fieldTypes['forum_thread']['thread_lastuser'] 	= 'int';
		$this->fieldTypes['forum_thread']['thread_sticky'] 		= 'int';
		$this->fieldTypes['forum_thread']['thread_forum_id'] 	= 'int';
		$this->fieldTypes['forum_thread']['thread_active'] 		= 'int';
		$this->fieldTypes['forum_thread']['thread_datestamp']	= 'int';
		$this->fieldTypes['forum_thread']['thread_views'] 		= 'int';
		$this->fieldTypes['forum_thread']['thread_replies'] 	= 'int';
		$this->fieldTypes['forum_thread']['thread_options'] 	= 'escape';

		$this->fieldTypes['forum']['forum_lastpost_user']	 	= 'int';
*/
	}

	/**
	 * Grab the forum data up front to reduce LEFT JOIN usage.
	 */
	private function getForumData()
	{
		$data = e107::getDb()->retrieve("SELECT forum_id, forum_sef, forum_class, forum_parent, forum_name FROM `#forum`", true); // no ordering for better performance.

		$newData = array();
		foreach($data as $row)
		{
			$id = $row['forum_id'];
			$newData[$id ] = $row;
		}
		$this->forumData = $newData;
	}

	function getForumSef($threadInfo)
	{

		$forumId = !empty($threadInfo['post_forum']) ? $threadInfo['post_forum'] : $threadInfo['thread_forum_id'];

		if(!empty($this->forumData[$forumId]['forum_sef']))
		{
				$ret =  $this->forumData[$forumId]['forum_sef'];
		}
		else
		{
			$ret = null;
		}
	
		return $ret;

	}

	/**
	 * Get an array of the first alphabetical 50 usernames, user IDs, and the users' serialized user classes that match
	 * the forum's allowed viewers or a user class ID if the allowed viewers is a special user class except if the
	 * special user class is {@see e_UC_MAINADMIN} or {@see false} if the previous two possibilities are not encountered
	 *
	 * @deprecated v2.3.3 Due to the confusing usage, consider writing another method to get the list of members that
	 *                    can see the forum identified by its forum ID.
	 * @param $forumId int The ID from `e107_forum`.`forum_id`
	 * @param $type string Can only be "view"
	 * @return array|int|false When an array, the first 50 users, sorted alphabetically by username, that can view this
	 *                         forum, along with their user ID, username, and serialized user classes.
	 *                         When an int, the special user class ID as defined in {@see e107::set_constants()} except
	 *                         {@see e_UC_MAINADMIN}.
	 *                         When boolean false, this is an unhandled case probably due to the
	 *                         `e107_forum`.`forum_class` column missing from the table.
	 */
	function getForumClassMembers($forumId, $type='view')
	{

		$fieldTypes = array('view' => 'forum_class');
		$field = $fieldTypes[$type];

		if(isset($this->forumData[$forumId][$field]))
		{
			$class = $this->forumData[$forumId]['forum_class'];

			if($class == 0 || ($class > 250 && $class < 256))
			{
				return $class;
			}


			$qry = "SELECT user_id, user_name, user_class FROM `#user` WHERE FIND_IN_SET(".$class.", user_class) OR user_class = ".$class." ORDER by user_name LIMIT 50"; // FIND_IN_SET(user_class, ".$class.")
			return e107::getDb()->retrieve($qry, true);
		}

		return false;

	}


	/**
	 * @param $user integer userid (if empty "anon" will be used)
	 * @param $create boolean creates the attachment folder if set to true
	 * @return string forum attachment path for specific user
	 */
	function getAttachmentPath($user, $create = FALSE)
	{
		$user = intval($user);
		$tp = e107::getParser();
		require_once(e_PLUGIN.'forum/forum_attachments.php');
		$paths = forum_attachments::paths();
		$baseDir = $paths[0];
		$baseDir .= ($user) ? "user_". $tp->leadingZeros($user, 6) : "anon";
		
		if($create == TRUE && !is_dir($baseDir))
		{
			mkdir($baseDir, 0755, TRUE); // recursively	
		}
		
		$baseDir .= "/";

		return $baseDir;
	}

    function sendFile($data)
    {
        $sql 		= e107::getDb();
        $post_id  	= intval($data['id']); // forum (post) id
        $file_id 	= intval($data['dl']); // file id
        $forum_id 	= $sql->retrieve('forum_post','post_forum','post_id='.$post_id);

        // Check if user is allowed to download this file (has 'view' permissions to forum)
    	if(!$this->checkPerm($forum_id, 'view'))
		{
			if(E107_DEBUG_LEVEL > 0)
			{
				echo "You don't have 'view' access to forum-id: : ".$forum_id;
				print_a($this->permList);
				return;
			}

			$url = e107::url('forum','index','full');
			e107::getRedirect()->go($url);
		//	header('Location:'.e107::getUrl()->create('forum/forum/main')); // FIXME needs proper redirect and 403 header
			exit;
		}

        $array 	= $sql->retrieve('forum_post','post_user,post_attachments','post_id='.$post_id);
        require_once(e_PLUGIN.'forum/forum_attachments.php');

        $attach = forum_attachments::asServed(e107::unserialize($array['post_attachments']));
        $entry  = isset($attach['file'][$file_id]) ? $attach['file'][$file_id] : '';

        $filename = basename((string) forum_attachments::fileName($entry));

        $file 	= $this->getAttachmentPath($array['post_user']).$filename;

        // Check if file exists. Send file for download if it does, return 404 error code when file does not exist.
 		if($filename !== '' && is_file($file))
 		{
 		   e107::getFile()->send($file, array('roots' => forum_attachments::paths()));
 		}
 		else
 		{
 		    if(E107_DEBUG_LEVEL > 0)
	        {
	            echo "Couldn't find file: ".$file;
	            print_a($attach);
	            return;
	        }

		    $url = e107::url('forum','index','full');
		    e107::getRedirect()->go($url);
		//	header('Location:'.e107::getUrl()->create('forum/forum/main', TRUE, 404)); // FIXME needs proper redirect and 404 header
			exit;
 		}
    }


	/**
	 * Where a thread lives, and whether it is still open.
	 *
	 * The forum a reply belongs to is a property of the thread, so it is read
	 * back from the thread rather than taken from the request. The request used
	 * to carry both, unrelated to each other, which let a reply be authorised
	 * against one forum and written into a thread in another.
	 *
	 * @param int $threadId
	 * @return array|false thread_forum_id and thread_active, or false if there is no such thread
	 */
	private function threadContext($threadId)
	{
		if(empty($threadId))
		{
			return false;
		}

		$sql = e107::getDb();

		if(!$sql->select('forum_thread', 'thread_id, thread_forum_id, thread_active', 'thread_id='.(int) $threadId))
		{
			return false;
		}

		return $sql->fetch();
	}


	/**
	 * Handle the Ajax quick-reply.
	 */
	function ajaxQuickReply()
	{
		$tp = e107::getParser();

		// An absent token is deliberately left absent. Filling it in with an empty
		// string satisfies isset() and so lands on the invalid-token branch,
		// which refuses the reply outright rather than deferring to the mode the
		// operator chose.

		if(!e107::getSession()->check(false))
		{
			// Invalid token.
			exit;
		}

		// The thread decides the forum, and the forum decides the permission.
		//
		// This used to ask checkPerm() about $_POST['post'] and then write
		// $_POST['thread'] into post_thread, with nothing tying the two ids
		// together: naming a forum you may post in bought you a reply in any
		// thread on the site, including one in a forum you are redirected away
		// from. thread_active went unread as well, so a closed thread took
		// replies through this route while the ordinary form (forum_post.php,
		// checkPerms()) refused them.
		$thread = $this->threadContext(varset($_POST['thread']));

		if(!$thread || !$this->checkPerm($thread['thread_forum_id'], 'post'))
		{
			exit;
		}

		if(empty($thread['thread_active']) && !$this->canModerateThread($thread['thread_id']))
		{
			exit;
		}

		// Always an answer, and always one that matches what happened.
		//
		// The response used to be built only on the way through the success
		// path, so an empty reply produced neither status nor msg and the page
		// said nothing at all, and a duplicate produced 'ok' with postAdd()'s
		// -1 sentinel handed back as the post id: the reply slid into the page
		// and was gone on the next refresh. forum_post.php has reported the
		// duplicate properly since forever.
		$ret = array('status' => 'error', 'msg' => LAN_FORUM_8027, 'html' => false);

		if(varset($_POST['action']) == 'quickreply' && !vartrue($_POST['text']))
		{
			$ret['msg'] = LAN_FORUM_3007; // left required field(s) blank
		}
		elseif(varset($_POST['action']) == 'quickreply')
		{

			$postInfo = array();
			$postInfo['post_ip'] = e107::getIPHandler()->getIP(false);

			if(USER)
			{
				$postInfo['post_user'] = USERID;
			}
			else
			{
				$postInfo['post_user_anon'] = $tp->toDB(varset($_POST['anonname'], ''));
			}

			$postInfo['post_entry'] = $_POST['text'];
			$postInfo['post_forum'] = (int) $thread['thread_forum_id'];
			$postInfo['post_datestamp'] = time();
			$postInfo['post_thread'] = (int) $thread['thread_id'];

			$postId = $this->postAdd($postInfo); // save it.

			if($postId === -1)
			{
				$ret['msg'] = LAN_FORUM_3006; // duplicate post
			}
			elseif(empty($postId))
			{
				$ret['msg'] = LAN_FORUM_8018; // there was a problem
			}
			else
			{
				$postInfo['post_id'] = $postId;
				$postInfo['user_name'] = defset('USERNAME');
				$postInfo['user_email'] = defset('USEREMAIL');
				$postInfo['user_image'] = defset('USERIMAGE');
				$postInfo['user_signature'] = defset('USERSIGNATURE');

				if(varset($_POST['insert']) == 1)
				{
					$tmpl = e107::getTemplate('forum', 'forum_viewtopic', 'replies');
					$sc = e107::getScBatch('view', 'forum');
					$sc->setScVar('postInfo', $postInfo);
					$ret['html'] = $tp->parseTemplate($tmpl, true, $sc) . "\n";
				}

				$ret['status'] = 'ok';
				$ret['msg'] = LAN_FORUM_3047;
			}
		}

		// The token is deliberately not rotated here.
		//
		// e107::getSession()->reset() was added alongside this method in
		// 29f74508c2967f6e869dc01bb0bf0bf70a755657 ("Forum quick-reply fix.",
		// June 2013) with no stated reason, and e_core_session::reset() was
		// created in that same commit for this one call site. It has no other
		// caller in core to this day.
		//
		// It buys nothing. The form token is a session-lifetime secret shared by
		// every form on every page, not a one-time nonce, so rotating it after
		// one reply prevents no replay: the new value is just as valid for
		// everything else. Session fixation is answered by regenerating the
		// session id, which happens in shutdown() at the higher security levels.
		// Rotation policy lives there and is level-driven; at the default level
		// e107 deliberately keeps the token stable, so this was an outlier rather
		// than an application of any rule. It also bypassed e_TOKEN_FREEZE, the
		// documented way for other code to ask that regeneration not happen.
		//
		// What it cost is everything else on the page. The rotation invalidated
		// the <meta name="e-token">, every injected form, the track button and
		// the moderator links, none of which the reply's response can reach, so a
		// visitor who stayed on the topic page had every later write refused. A
		// write-back of the new token was added in 2016
		// (391f7c2148a5a19f38a51eec50728cd31ba434a3, "Fixed: bug when you use
		// Quick Reply twice") but it only ever updated the clicked button, and
		// only when a reply actually succeeded. An empty reply rotated the token
		// and returned nothing to write back, which bricked the page outright.
		//
		// $ret is now always an array and always carries the current token, so a
		// customised forum.js that reads e_token keeps working and simply writes
		// back the value it already had.
		$ret['e_token'] = e107::getSession()->getFormToken();

		echo $tp->toJSON($ret);
		exit;
	}


	/**
	* Process Tracking Enable/disable
	*/
	public function ajaxTrack()
	{
		$ret = array();
		$ret['status'] 	= 'error';

		$threadID = intval(varset($_POST['thread']));

		if(!USER || empty($threadID))
		{
			exit;
		}

		// Subscribing is a way of reading. trackEmail() posts every reply in the
		// thread out to whoever is in forum_track, and asks nothing about the
		// forum it came from, so the only check standing between a member and
		// the contents of a forum closed to them is this one.
		$thread = $this->threadContext($threadID);

		if(!$thread || !$this->checkPerm($thread['thread_forum_id'], 'view'))
		{
			exit;
		}

		$trackByEmail = (bool) $this->prefs->get('trackemail', true);

		$sql = e107::getDb();

		if($sql->select('forum_track', '*', "track_userid=".USERID." AND track_thread=".$threadID))
		{
			if($this->track('del', USERID, $threadID))
			{
				$ret['html'] = IMAGE_untrack;
				$ret['msg'] = ($trackByEmail) ? LAN_FORUM_8004 : LAN_FORUM_8006 ; // "Email notifications for this topic are now turned off. ";
				$ret['status'] = 'info';
			}
			else
			{
				$ret['msg'] = LAN_FORUM_8017;  
				$ret['status'] = 'error';
			}

		}
		else
		{
			if($this->track('add', USERID, $threadID))
			{
				$ret['msg'] = ($trackByEmail) ? LAN_FORUM_8003 : LAN_FORUM_8005; // "Email notifications for this topic are now turned on. ";
				$ret['html']  = IMAGE_track;
				$ret['status'] = 'ok';
			}
			else
			{
				$ret['html'] = IMAGE_untrack;
				$ret['msg'] = LAN_FORUM_8018;  
				$ret['status'] = 'error';
			}


		}

		echo json_encode($ret);

		exit;

	}


	/**
	 * Allow a user to delete their own post, if it is the last post in the thread.
	 */
	function usersLastPostDeletion()
	{
		$ret = array('hide' => false, 'msg' => LAN_FORUM_7008, 'status' => 'error');

		$postId = (isset($_POST['post']) && is_numeric($_POST['post'])) ? (int) $_POST['post'] : 0;
		$actionAllowed = $postId && varset($_POST['action']) === 'deletepost'
			&& $this->userMayDeleteOwnPost($postId);

		if ($actionAllowed)
		{
			if ($this->postDelete($postId))
			{
				$ret['msg'] 	= LAN_FORUM_8021.' #'.$postId;
				$ret['hide'] 	= true;
				$ret['status'] 	= 'ok';
			}
			else
			{
				$ret['msg'] 	= LAN_FORUM_8022." #".$postId;
				$ret['status'] 	= 'error';
			}
		}
		echo json_encode($ret);
		exit();
	}


	/**
	 * The rule this endpoint's name, its docblock and the control that offers it
	 * all describe: your own post, the last one in the thread, not the one that
	 * started it, and the thread still open.
	 *
	 * None of it was enforced. The whole ownership test was `USERID ==
	 * $row['post_user']`, and USERID is 0 for a caller with no account while an
	 * anonymous post stores post_user 0, so an unauthenticated visitor owned
	 * every anonymous post on the site and could delete any of them, in forums
	 * they could not even read. Carrying no cookie, such a request is not
	 * challenged for a token either. A member, meanwhile, could delete any post
	 * they had ever written, including one that opened a thread, which left the
	 * thread row behind with no first post.
	 *
	 * @param int $postId
	 * @return bool
	 */
	private function userMayDeleteOwnPost($postId)
	{
		if(!deftrue('USER'))
		{
			return false;
		}

		$sql = e107::getDb();
		$postId = (int) $postId;

		$query = "SELECT fp.post_user, fp.post_thread, ft.thread_active
                  FROM #forum_post AS fp
                  INNER JOIN #forum_thread AS ft ON fp.post_thread = ft.thread_id
                  WHERE fp.post_id = ".$postId;

		if($sql->gen($query) < 1)
		{
			return false;
		}

		$row = $sql->fetch();

		if(!$row || empty($row['post_user']) || (int) $row['post_user'] !== (int) USERID)
		{
			return false;
		}

		if(empty($row['thread_active']))
		{
			return false;
		}

		$threadId = (int) $row['post_thread'];

		$later = (int) $sql->count('forum_post', '(*)',
			'WHERE post_thread='.$threadId.' AND post_id > '.$postId);

		$earlier = (int) $sql->count('forum_post', '(*)',
			'WHERE post_thread='.$threadId.' AND post_id < '.$postId);

		return $later === 0 && $earlier > 0;
	}


	/**
	 * get user ids with moderator permissions for the given $postId
	 * @param $postId id of a forum post
	 * @return array an array with user ids how have moderator permissions for the $postId
	 */
	public function getModeratorUserIdsByPostId($postId)
	{
		$sql = e107::getDb();
		$query = "SELECT f.forum_moderators
                  FROM #forum AS f
                  INNER JOIN #forum_thread AS ft ON f.forum_id = ft.thread_forum_id
                  INNER JOIN #forum_post AS fp ON ft.thread_id = fp.post_thread
                  WHERE fp.post_id = ". $postId;
		if ($sql->gen($query) > 0)
		{
			$row = $sql->fetch();

			return array_keys($this->moderatorsOfClass($row['forum_moderators']));
		}
		return array();
	}


	/**
	 * Moderators of one userclass, memoised per class; permission checks read this, never $modArray.
	 *
	 * @param int|string $uclass value of forum.forum_moderators
	 * @return array moderator rows keyed by user id, none for a class a guest holds
	 */
	private function moderatorsOfClass($uclass)
	{
		$key = (string) $uclass;

		if(isset($this->moderatorsByClass[$key]))
		{
			return $this->moderatorsByClass[$key];
		}

		$mods = array();

		if($uclass == e_UC_ADMIN || trim((string) $uclass) === '')
		{
			$sql = e107::getDb();

			if($sql->select('user', 'user_id, user_name', 'user_admin=1 ORDER BY user_name ASC'))
			{
				while($row = $sql->fetch())
				{
					$mods[$row['user_id']] = $row;
				}
			}
		}
		elseif(!in_array((int) $uclass, array(e_UC_PUBLIC, e_UC_READONLY, e_UC_GUEST), true))
		{
			$sql = e107::getDb('sql_r');

			if($sql->gen("SELECT u.user_id, u.user_name FROM `#user` AS u WHERE ".self::trackClassHeld($uclass)." ORDER BY u.user_id ASC"))
			{
				while($row = $sql->fetch())
				{
					$row['user_id'] = (int) $row['user_id'];
					$mods[$row['user_id']] = $row;
				}
			}
		}

		return $this->moderatorsByClass[$key] = $mods;
	}


	/**
	 * @param array $moderatorUserIds
	 * @return bool
	 */
	private function actorModerates(array $moderatorUserIds)
	{
		if(deftrue('USER') && in_array(USERID, $moderatorUserIds))
		{
			return true;
		}

		return (bool) getperms('0');
	}


	/**
	 * @param int $threadId
	 * @return bool
	 */
	public function canModerateThread($threadId)
	{
		return $this->actorModerates($this->getModeratorUserIdsByThreadId($threadId));
	}


	/**
	 * @param int $postId
	 * @return bool
	 */
	public function canModeratePost($postId)
	{
		return $this->actorModerates($this->getModeratorUserIdsByPostId($postId));
	}


	/**
	 * @param int $forumId
	 * @return bool
	 */
	public function canModerateForum($forumId)
	{
		return $this->actorModerates($this->getModeratorUserIdsByForumId($forumId));
	}


	/**
	 * Whether the visitor may attach a poll to a thread they start.
	 *
	 * @return bool
	 */
	public function canAttachPoll()
	{
		return e107::isInstalled('poll') && check_class($this->prefs->get('poll'));
	}


	/**
	 * get user ids with moderator permissions for the given $threadId
	 * @param $threadId id of a forum thread
	 * @return array an array with user ids how have moderator permissions for the $threadId
	 */
	public function getModeratorUserIdsByThreadId($threadId)
	{
		// get moderator-class for the thread to check permissions of the user
		$sql = e107::getDb();
		$query = "SELECT f.forum_moderators
                  FROM #forum AS f
                  INNER JOIN #forum_thread AS ft ON f.forum_id = ft.thread_forum_id
                  WHERE ft.thread_id = ". $threadId;
		if ($sql->gen($query) > 0)
		{
			$row = $sql->fetch();

			return array_keys($this->moderatorsOfClass($row['forum_moderators']));
		}
		return array();
	}


	/**
	 * get user ids with moderator permissions for the given $forumId
	 * @param int $forumId id of a forum
	 * @return array with user ids how have moderator permissions for the $forumId
	 */
	public function getModeratorUserIdsByForumId($forumId)
	{
		// get moderator-class for the thread to check permissions of the user
		$sql = e107::getDb();
		$query = "SELECT f.forum_moderators
                  FROM #forum AS f
                  WHERE f.forum_id = ". $forumId;
		if ($sql->gen($query) > 0)
		{
			$row = $sql->fetch();

			return array_keys($this->moderatorsOfClass($row['forum_moderators']));
		}
		return array();
	}


	/**
	 * Whether an action posted to a forum page is one ajaxModerate() owns.
	 *
	 * The page used to call ajaxModerate() for any AJAX request at all as long
	 * as the viewer was a moderator, and ajaxModerate() always ends by printing
	 * JSON and exiting. So a moderator's poll vote, rating or plugin widget on a
	 * forum page was swallowed and answered with a forum error, while an
	 * ordinary member's went through: a fault that reads as a permissions
	 * problem and is not one.
	 *
	 * @param string $action
	 * @return bool
	 */
	public static function isModerationAction($action)
	{
		return in_array($action, array('delete', 'lock', 'unlock', 'stick', 'unstick', 'deletepost'), true);
	}


	public function ajaxModerate()
	{
		$ret = array('hide' => false, 'msg' => 'unknown', 'status' => 'error');

		$action   = varset($_POST['action'], '');
		$threadId = (isset($_POST['thread']) && is_numeric($_POST['thread'])) ? (int) $_POST['thread'] : 0;
		$postId   = (isset($_POST['post']) && is_numeric($_POST['post'])) ? (int) $_POST['post'] : 0;

		/* Authorise against the object the action changes, and nothing else.
		 * This used to derive permission from whichever of the two ids arrived
		 * last and then act on the thread regardless, so a request naming a post
		 * in a forum you moderate could delete, lock or stick a thread in one you
		 * do not. Requiring the id here also means the cases below can no longer
		 * be reached without one. */
		if(in_array($action, array('delete', 'lock', 'unlock', 'stick', 'unstick'), true))
		{
			$targetId = $threadId;
			$permitted = $threadId && $this->canModerateThread($threadId);
		}
		elseif($action === 'deletepost')
		{
			$targetId = $postId;
			$permitted = $postId && $this->canModeratePost($postId);
		}
		else
		{
			$ret['msg'] = LAN_FORUM_8027;

			echo json_encode($ret);

			exit();
		}

		if(!$targetId)
		{
			$ret['msg'] = LAN_FORUM_7008;

			echo json_encode($ret);

			exit();
		}

		if(!$permitted)
		{
			$ret['msg'] 	= LAN_FORUM_8030;
			$ret['hide'] 	= false;
			$ret['status'] 	= 'error';
		}
		else
		{
			switch ($action)
			{
				case 'delete':
					if($this->threadDelete($threadId))
					{
						$ret['msg'] 	= LAN_FORUM_8020.' #'.$threadId;
						$ret['hide'] 	= true; 
						$ret['status'] 	= 'ok';	
					}
					else
					{
						$ret['msg'] 	= LAN_FORUM_8019;
						$ret['status'] 	= 'error';	
					}
				break;
				
				case 'deletepost':
					if($this->postDelete($postId))
					{
						$ret['msg'] 	= LAN_FORUM_8021.' #'.$postId;
						$ret['hide'] 	= true; 
						$ret['status'] 	= 'ok';	
					}
					else
					{
						$ret['msg'] 	= LAN_FORUM_8022." #".$postId;
						$ret['status'] 	= 'error';	
					}
				break;
				
				case 'lock':
					if(e107::getDb()->update('forum_thread', 'thread_active=0 WHERE thread_id='.$threadId))
					{
						$ret['msg'] 	= LAN_FORUM_CLOSE; 
						$ret['status'] 	= 'ok';	
					}
					else
					{
						$ret['msg'] 	= LAN_FORUM_8023;
						$ret['status'] 	= 'error';	
					}
				break;

				case 'unlock':
					if(e107::getDb()->update('forum_thread', 'thread_active=1 WHERE thread_id='.$threadId))
					{
						$ret['msg'] = LAN_FORUM_OPEN; 
						$ret['status'] 	= 'ok';	
					}
					else
					{
						$ret['msg'] = LAN_FORUM_8024;
						$ret['status'] 	= 'error';	
					}
				break;

				case 'stick':
					if(e107::getDb()->update('forum_thread', 'thread_sticky=1 WHERE thread_id='.$threadId))
					{
						$ret['msg'] = LAN_FORUM_STICK; 
						$ret['status'] 	= 'ok';	
					}
					else
					{
						$ret['msg'] = LAN_FORUM_8025;
						$ret['status'] 	= 'error';	
					}
				break;

				case 'unstick':
					if(e107::getDb()->update('forum_thread', 'thread_sticky=0 WHERE thread_id='.$threadId))
					{
						$ret['msg'] = LAN_FORUM_UNSTICK; 
						$ret['status'] 	= 'ok';		
					}
					else
					{
						$ret['msg'] = LAN_FORUM_8026;
						$ret['status'] 	= 'error';	
					}
				break;	
				
				
				
						
				
				default:
					$ret['status'] 	= 'error';	
					$ret['msg'] 	= LAN_FORUM_8027;
				break;
			}
		}
		echo json_encode($ret);
			
		exit();
	}
				
				
			
			
		
		
		
	

	private function loadPermList()
	{
		$this->permList = self::permList();
	}


	/**
	 * The permission lists for whoever holds this request, keyed by type.
	 *
	 * Static, and so answerable without constructing the controller: a listing
	 * that only wants to know which forums it may name has no business entering
	 * the forum's request handling to find out.
	 *
	 * Cached under forum_perms, keyed on the language and the caller's
	 * userclass list. The forum admin's create, update and delete hooks clear
	 * it, and so does the plugin's upgrade; nothing else invalidates it.
	 *
	 * @return array permission type => forum ids, plus a "<type>_list" string
	 */
	public static function permList()
	{
		if($tmp = e107::getCache()->setMD5(e_LANGUAGE.USERCLASS_LIST)->retrieve('forum_perms'))
		{
			e107::getDebug()->log("Using Permlist cache: True");

			return e107::unserialize($tmp);
		}

		e107::getDebug()->log("Using Permlist cache: False");
		$permList = self::buildPermList();
		e107::getCache()->setMD5(e_LANGUAGE.USERCLASS_LIST)->set('forum_perms', e107::serialize($permList, false));

		return $permList;
	}


	/**
	 * The forum ids whose $type class column admits this caller.
	 *
	 * The list holds the id of every forum that
	 * forum_attachments::readableForumRows() admits the caller to, plus the id
	 * of the row each sits in, so a category containing at least one permitted
	 * forum is a member of the list in its own right.
	 *
	 * A sub-forum is in the view list only while its forum is, at any depth; its posting classes are its own.
	 *
	 * @param string $type view, post or thread
	 * @return int[]
	 */
	public static function visibleForumIds($type = 'view')
	{
		$permList = self::permList();

		return isset($permList[$type]) ? $permList[$type] : array();
	}

	/**
	 * Find the forums a friendly address leads to: the one it names and the one its topic is in.
	 *
	 * @param string $path from {@see e_online::getFriendlyPath()}
	 * @param e_db $sql
	 * @return int[] 0 for a forum or a topic that is not there
	 */
	public static function findForumsInPath($path, $sql)
	{
		$parts = explode('/', $path);
		$forums = array();

		if(isset($parts[1]) && $parts[1] !== '')
		{
			$forums[] = $sql->retrieve('forum', 'forum_id', "forum_sef = '".e107::getParser()->toDB(rawurldecode($parts[1]))."'");
		}

		if(isset($parts[2]))
		{
			$forums[] = $sql->retrieve('forum_thread', 'thread_forum_id', 'thread_id = '.(int) $parts[2]);
		}

		return array_map('intval', $forums);
	}

	/**
	 * A post's text without the [hide] blocks {@see e_bbcode::hideBlocks()} finds, each left as a space, for a rendering that cannot decide who may read one.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function withoutHiddenBlocks($text)
	{
		return e107::getBB()->withoutHideBlocks($text);
	}



	public function getForumPermList($what = null)
	{

		if(null !== $what)
		{
			return (isset($this->permList[$what]) ? $this->permList[$what] : array());
		}

		return $this->permList;
	}



	private function setDefaults()
	{
		$this->prefs->set('show_topics', '1');
		$this->prefs->set('postfix', '[more...]');
		$this->prefs->set('poll', '255');
		$this->prefs->set('popular', '10');
		$this->prefs->set('track', '1');
		$this->prefs->set('eprefix', '[forum]');
		$this->prefs->set('enclose', '1');
		$this->prefs->set('title', 'Forums');
		$this->prefs->set('postspage', '10');
		$this->prefs->set('threadspage', '25');
		$this->prefs->set('highlightsticky', '1');
	}



	/**
	 * @return array permission type => forum ids, plus a "<type>_list" string
	 */
	private static function buildPermList()
	{
		$permList = array();

		$classColumns = array(
			'view'   => 'forum_class',
			'post'   => 'forum_postclass',
			'thread' => 'forum_threadclass',
		);

		$classList = explode(',', USERCLASS_LIST);

		// The predicate itself lives in forum_attachments.php, which thumb.php
		// can load and this file cannot. One rule, asked from both sides.
		require_once(e_PLUGIN.'forum/forum_attachments.php');

		foreach($classColumns as $key => $col)
		{
			$rows = forum_attachments::readableForumRows($classList, $col);

			$tmp = array();
			foreach($rows as $row)
			{
				$tmp[$row['forum_id']] = 1;
				$tmp[$row['forum_parent']] = 1;
			}
			ksort($tmp);
			$permList[$key] = array_keys($tmp);
			$permList[$key.'_list'] = implode(',', array_keys($tmp));
		}

		return $permList;
	}

	
	
	/**
	 * Whether the caller holds $type in a forum; a forum the caller may not view grants nothing, and a thread also takes the posting class and a forum that lists threads.
	 *
	 * @param int $forumId
	 * @param string $type view, post or thread
	 * @return bool
	 */
	function checkPerm($forumId, $type='view')
	{
		if(empty($this->permList[$type]) || empty($this->permList['view']))
		{
			return false;
		}

		if($type === 'thread' && (!$this->listsThreads($forumId) || !$this->checkPerm($forumId, 'post')))
		{
			return false;
		}

		return in_array($forumId, $this->permList['view']) && in_array($forumId, $this->permList[$type]);
	}

	/**
	 * Whether a forum lists threads: a category, whose parent is 0, holds forums, and a forum named with a leading '*' holds only its sub-forums.
	 *
	 * @param int $forumId
	 * @return bool
	 */
	private function listsThreads($forumId)
	{
		if(empty($this->forumData[$forumId]['forum_parent']))
		{
			return false;
		}

		return strpos((string) $this->forumData[$forumId]['forum_name'], '*') !== 0;
	}


	/**
	 * "The thread sits in a forum the caller may read", as a WHERE fragment.
	 *
	 * For queries that are still built by concatenation. A query builder should
	 * pass visibleForumIds() to whereIn() instead, which binds the ids and
	 * compiles the same "nothing is readable" case to 1=0.
	 *
	 * @param string $alias the forum_thread alias in the query being built.
	 *                       Empty for a query with no alias to qualify, which is
	 *                       what e_db::count() builds; the rule is stated here
	 *                       once either way.
	 * @return string a WHERE fragment; "1=0" when the caller may read nothing
	 */
	public static function threadVisibleSql($alias = 't')
	{
		$visible = self::visibleForumIds('view');

		if(empty($visible))
		{
			return '1=0';
		}

		$column = ($alias === '' ? '' : $alias.'.').'thread_forum_id';

		return $column.' IN ('.implode(',', array_map('intval', $visible)).')';
	}

	/**
	 * A thread's stored name as HTML, with core's inline bbcode rendered, every other code stripped to its text, and nothing else in it taken as markup.
	 *
	 * @param string   $name
	 * @param e_parse  $tp
	 * @param e_bbcode $bb
	 * @return string
	 */
	public static function threadNameHtml($name, e_parse $tp, e_bbcode $bb)
	{
		$strip = array('html', 'php', 'scode');

		foreach ($bb->getRegistered() as $code => $location)
		{
			$word = ltrim($code, '_');

			if ($location !== 'core' || !in_array($word, array('b', 'i', 'u', 'color', 'size', 'spoiler', 'time', 'br', 'nobr', 'sanitised'), true))
			{
				$strip[] = $code;
				$strip[] = $word;
			}
		}

		return $tp->toHTML($tp->attributeValue($name), implode(',', array_unique($strip)), 'USER_TITLE');
	}


	function threadViewed($threadId)
	{
		$e107 = e107::getInstance();
		if(!$this->userViewed)
		{
			if(isset($e107->currentUser['user_plugin_forum_viewed']))
			{
				$this->userViewed = explode(',', $e107->currentUser['user_plugin_forum_viewed']);
			}
		}
		return (is_array($this->userViewed) && in_array($threadId, $this->userViewed));
	}

	
	
	function getTrackedThreadList($id, $retType = 'array')
	{
		$e107 = e107::getInstance();
		$sql = e107::getDb();

		$id = (int)$id;
		if($sql->select('forum_track', 'track_thread', 'track_userid = '.$id))
		{
			$ret = array();

			while($row = $sql->fetch())
			{
				$ret[] = $row['track_thread'];
			}

			return ($retType == 'array' ? $ret : implode(',', $ret));
		}
		return false;
	}


	function isDuplicatePost($postInfo)
	{

		$sql = e107::getDb();
		$tp = e107::getParser();

		$post = $tp->toDB($postInfo['post_entry']);

		if($sql->select('forum_post', 'post_id', "post_forum = ".intval($postInfo['post_forum'])." AND post_entry='".$post."' AND post_user = ".USERID." LIMIT 1"))
		{
			return true;
		}

		return false;

	}




	/*
	 * Add a post to the db.
	 *
	 * If threadinfo is given, then we're adding a new thread.
	 * We must get thread_id to provide to postInfo after insertion
	*/
	function postAdd($postInfo, $updateThread = true, $updateForum = true)
	{
//		var_dump($postInfo);

		if($this->isDuplicatePost($postInfo)==true)
		{
			return -1;
		}



		$addUserPostCount = true;
		$result = false;

		$sql = e107::getDb();
		$info = array();
		$tp = e107::getParser();

//		$info['_FIELD_TYPES'] = $this->fieldTypes['forum_post'];

		$postInfo['post_entry'] = $tp->toDB($postInfo['post_entry']);

		$info['data'] = $postInfo;
		$postId = $sql->insert('forum_post', $info);

		$info['data']['post_id'] = $postId; // Append last inserted ID to data array for passing it to event callbacks.


		$triggerData = $info['data'];
		if($this->opensTopic && !$updateThread)
		{
			$triggerData['companion_event'] = $this->topicCreatedEvent();
		}
	  	e107::getEvent()->trigger('user_forum_post_created', $triggerData);

	  	ob_start(); // precaution so json doesn't break.
		$this->trackEmail($info['data']);
		ob_end_clean();

		$forumInfo = array();

		if($postId && $updateThread)
		{
			$threadInfo = array();
			if(varset($postInfo['post_user']))
			{
				$threadInfo['thread_lastuser'] = $postInfo['post_user'];
				$threadInfo['thread_lastuser_anon'] = '_NULL_';
				$forumInfo['forum_lastpost_user'] = $postInfo['post_user'];
				$forumInfo['forum_lastpost_user_anon'] = '_NULL_';
			}
			else
			{
				$threadInfo['thread_lastuser'] = 0;
				$threadInfo['thread_lastuser_anon'] = $postInfo['post_user_anon'];
				$forumInfo['forum_lastpost_user'] = 0;
				$forumInfo['forum_lastpost_user_anon'] = $postInfo['post_user_anon'];
			}

			$threadInfo['thread_lastpost'] = !empty($postInfo['post_edit_datestamp']) ? $postInfo['post_edit_datestamp'] : $postInfo['post_datestamp'];

			if(!empty($postInfo['post_edit_user']))
			{
				$threadInfo['thread_lastuser'] = $postInfo['post_edit_user'];
			}


			$threadInfo['thread_total_replies'] = 'thread_total_replies + 1';

			$info = array();
			$info['data'] = $threadInfo;
			$info['WHERE'] = 'thread_id = '.$postInfo['post_thread'];
//			$info['_FIELD_TYPES'] = $this->fieldTypes['forum_thread'];
			$info['_FIELD_TYPES']['thread_total_replies'] = 'cmd';

			$result = $sql->update('forum_thread', $info);

			e107::getMessage()->addDebug("Updating Thread with: ".print_a($info,true));

			$triggerData = $info['data'];
			$triggerData['thread_id'] = $postInfo['post_thread'];
			$triggerData['companion_event'] = 'user_forum_post_created';
		  	e107::getEvent()->trigger('user_forum_topic_updated', $triggerData);
		}

		if(($result || !$updateThread) && $updateForum)
		{
			if(varset($postInfo['post_user']))
			{
				$forumInfo['forum_lastpost_user'] = $postInfo['post_user'];
				$forumInfo['forum_lastpost_user_anon'] = '_NULL_';
			}
			else
			{
				$forumInfo['forum_lastpost_user'] = 0;
				$forumInfo['forum_lastpost_user_anon'] = $postInfo['post_user_anon'];
			}

			$info = array();
			//If we update the thread, then we assume it was a reply, otherwise we've added a reply only.
//			$info['_FIELD_TYPES'] = $this->fieldTypes['forum'];
			if($updateThread)
			{
				$forumInfo['forum_replies'] = 'forum_replies+1';
				$info['_FIELD_TYPES']['forum_replies'] = 'cmd';
			}
			else
			{
				$forumInfo['forum_threads'] = 'forum_threads+1';
				$info['_FIELD_TYPES']['forum_threads'] = 'cmd';
			}
			$info['data'] = $forumInfo;
			$info['data']['forum_lastpost_info'] = $postInfo['post_datestamp'].'.'.$postInfo['post_thread'];
			$info['WHERE'] = 'forum_id = '.$postInfo['post_forum'];
			$result = $sql->update('forum', $info);
		}

		if($result && USER && $addUserPostCount)
		{
			$qry = '
			INSERT INTO `#user_extended` (user_extended_id, user_plugin_forum_posts)
			VALUES ('.USERID.', 1)
			ON DUPLICATE KEY UPDATE user_plugin_forum_posts = IFNULL(user_plugin_forum_posts, 0) + 1
			';
			$result = $sql->gen($qry);
		}


		$this->clearReadThreads($postInfo['post_thread']);

		return $postId;
	}

	/**
	 * Remove threadID from the 'viewed list' list of other users.
	 * @param $threadId
	 * @return false|void
	 */
	private function clearReadThreads($threadId)
	{
		if(empty($threadId))
		{
			return false;
		}

		$sql = e107::getDb();

		$threadId = intval($threadId);

		$query = "UPDATE `#user_extended`
			SET
			user_plugin_forum_viewed = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', user_plugin_forum_viewed, ','), ',".$threadId.",', ','))
			WHERE
			FIND_IN_SET(".$threadId.", user_plugin_forum_viewed)
		  ";

		$sql->gen($query);

	}



	function threadAdd($threadInfo, $postInfo)
	{

		$info = array();
//		$info['_FIELD_TYPES'] = $this->fieldTypes['forum_thread'];

	//	$threadInfo['thread_sef'] = eHelper::title2sef($threadInfo['thread_name'],'dashl');

		$info['data'] = $threadInfo;


		if($newThreadId = e107::getDb()->insert('forum_thread', $info))
		{
			$this->topicCreatedEvent = null;

			if($postInfo !== false)
			{
				$postInfo['post_thread'] = $newThreadId;

				$this->opensTopic = true;
				if(!$newPostId = $this->postAdd($postInfo, false))
				{
					e107::getMessage()->addDebug("There was a problem: ".print_a($postInfo,true));
				}
				$this->opensTopic = false;
			}
			else
			{
				$newPostId = 0;
			}

			$this->threadMarkAsRead($newThreadId);
			$threadInfo['thread_sef'] = $this->getThreadSef($threadInfo);

			$triggerData                = $info['data'];
			$triggerData['thread_id']   = $newThreadId;
			$triggerData['thread_sef']  = $threadInfo['thread_sef'];
			$triggerData['post_id']     = $newPostId;


			e107::getEvent()->trigger($this->topicCreatedEvent(), $triggerData);

			return array('postid' => $newPostId, 'threadid' => $newThreadId, 'threadsef'=>$threadInfo['thread_sef']);
		}
		return false;
	}


	/**
	 * @return string the event that announces the topic being added, decided once its opening post is stored
	 */
	private function topicCreatedEvent()
	{
		if($this->topicCreatedEvent === null)
		{
			$this->topicCreatedEvent = e107::getDb()->count('forum_post', '(post_id)', 'WHERE post_user = "'.USERID.'"') > 1 ? 'user_forum_topic_created' : 'user_forum_topic_created_probationary';
		}

		return $this->topicCreatedEvent;
	}


	function getThreadSef($threadInfo)
	{
		return eHelper::title2sef($threadInfo['thread_name'],'dashl');
	}



	function threadMove($threadId, $newForumId, $threadTitle= '', $titleType=0)
	{
		$sql = e107::getDb();
		$threadId   = (int) $threadId;
		$newForumId = (int) $newForumId;
		$threadInfo = $this->threadGet($threadId);
		$oldForumId = (int) $threadInfo['thread_forum_id'];

		//Move thread to new forum, changing thread title if needed
		if(!empty($threadTitle))
		{
			$threadTitle = $sql->escape($threadTitle);

			if($titleType == 0)
			{
				//prepend to existing title
				$threadTitle = ", thread_name = CONCAT('{$threadTitle} ', thread_name)";
			}
			else
			{
				//Replace title
				$threadTitle = ", thread_name = '{$threadTitle}' "; // , thread_sef='".eHelper::title2sef($threadTitle,'dashl')."' ";
			}
		}

		$sql->update('forum_thread', "thread_forum_id={$newForumId} {$threadTitle} WHERE thread_id={$threadId}");

		//Move all posts to new forum
		$posts = $sql->update('forum_post', "post_forum={$newForumId} WHERE post_thread={$threadId}");
		$replies = $posts-1;
		if($replies < 0) { $replies = 0; }

		//change thread counts accordingly
		$sql->update('forum', $this->decrementNotBelowZero('forum_threads').', '.$this->decrementNotBelowZero('forum_replies', $replies)." WHERE forum_id={$oldForumId}");
		$sql->update('forum', "forum_threads=forum_threads+1, forum_replies=forum_replies+$replies WHERE forum_id={$newForumId}");

		// update lastpost information for old and new forums
		$this->forumUpdateLastpost('forum', $oldForumId, false);
		$this->forumUpdateLastpost('forum', $newForumId, false);

		e107::getEvent()->trigger('user_forum_topic_moved', array(
			'old_thread' => $threadInfo,
			'new_thread' => $this->threadGet($threadId)
			));

	}


	function threadUpdate($threadId, $threadInfo)
	{
		$info = array();
	//	$threadInfo['thread_sef'] = eHelper::title2sef($threadInfo['thread_name'],'dashl');

		$info['data'] = $threadInfo;
//		$info['_FIELD_TYPES'] = $this->fieldTypes['forum_thread'];
		$info['WHERE'] = 'thread_id = '.(int)$threadId;

		if(e107::getDb()->update('forum_thread', $info)===false)
		{
			e107::getMessage()->addDebug("Thread Update Failed: ".print_a($info,true));
		}

		$triggerData = $threadInfo;
		$triggerData['thread_id'] = intval($threadId);
		$this->announcedUpdates[(int) $threadId] = true;
	  	e107::getEvent()->trigger('user_forum_topic_updated', $triggerData);
	}



	function postUpdate($postId, $postInfo)
	{
		if(isset($postInfo['post_entry']))
		{
			$author = (int) e107::getDb()->retrieve('forum_post', 'post_user', 'post_id = '.(int) $postId);
			$postInfo['post_entry'] = e107::getParser()->toDB($postInfo['post_entry'], false, false, false, $author);
		}

		$info = array();
		$info['data'] = $postInfo;
//		$info['_FIELD_TYPES'] = $this->fieldTypes['forum_post'];
		$info['WHERE'] = 'post_id = '.(int)$postId;

		if(e107::getDb()->update('forum_post', $info)===false)
		{
			e107::getMessage()->addDebug("Post Update Failed: ".print_a($info,true));
		}

		$triggerData = $postInfo;
		if($this->followsTopicUpdate($postId))
		{
			$triggerData['companion_event'] = 'user_forum_topic_updated';
		}
		$triggerData['post_id'] = intval($postId);
	  	e107::getEvent()->trigger('user_forum_post_updated', $triggerData);
	}


	/**
	 * @param int $postId
	 * @return bool whether this post opens a topic {@see e107forum::threadUpdate()} has just announced, which is answered once
	 */
	private function followsTopicUpdate($postId)
	{
		if(empty($this->announcedUpdates))
		{
			return false;
		}

		$threadId = (int) e107::getDb()->retrieve('forum_post', 'post_thread', 'post_id = '.(int) $postId);

		if(!isset($this->announcedUpdates[$threadId]) || !$this->threadDetermineInitialPost($postId))
		{
			return false;
		}

		unset($this->announcedUpdates[$threadId]);

		return true;
	}



	function threadGet($id, $joinForum = true, $uid = USERID)
	{
		$id = (int)$id;
		$uid = (int)$uid;
		$sql = e107::getDb();

		if($joinForum)
		{
			//TODO: Fix query to get only forum and parent info needed, with correct naming
			$qry = '
			SELECT t.*, f.*,
			fp.forum_id AS parent_id, fp.forum_name AS parent_name,
			sp.forum_id AS forum_sub, sp.forum_name AS sub_parent,
			fp.forum_sef AS parent_sef,
			sp.forum_sef AS sub_parent_sef,
			tr.track_userid
			FROM `#forum_thread` AS t
			LEFT JOIN `#forum` AS f ON t.thread_forum_id = f.forum_id
			LEFT JOIN `#forum` AS fp ON fp.forum_id = f.forum_parent
			LEFT JOIN `#forum` AS sp ON sp.forum_id = f.forum_sub
			LEFT JOIN `#forum_track` AS tr ON tr.track_thread = t.thread_id AND tr.track_userid = '.$uid.'
			WHERE thread_id = '.$id;
		}
		else
		{
			$qry = '
			SELECT *
			FROM `#forum_thread`
			WHERE thread_id = '.$id;
		}
		if($sql->gen($qry)!==false)
		{
			$tmp = $sql->fetch();
			if($tmp)
			{
				if(trim($tmp['thread_options']) != '')
				{
					$tmp['thread_options'] = e107::unserialize($tmp['thread_options']);
				}

				$tmp['thread_sef'] = eHelper::title2sef($tmp['thread_name'],'dashl');

				if($joinForum && empty($tmp['forum_sef']))
				{
					e107::getDebug()->log("Forum ".$tmp['forum_name']." is missing a SEF URL. Please add one via the admin area. ");
				}

				return $tmp;
			}
		}
		else
		{
			e107::getMessage()->addDebug('Query failed ('.__METHOD__.' ): '.str_replace('#', MPREFIX,$qry));
		}
		return false;
	}


	function postGet($id, $start, $num = NULL)
	{
		$id = (int)$id;
		$ret = false;
		$sql = e107::getDb();

		if('post' === $start)
		{
			$qry = '
			SELECT u.user_name, t.thread_active, t.thread_datestamp, t.thread_name, t.thread_user, t.thread_id, t.thread_sticky, p.* FROM `#forum_post` AS p
			LEFT JOIN `#forum_thread` AS t ON t.thread_id = p.post_thread
			LEFT JOIN `#user` AS u ON u.user_id = p.post_user
			WHERE p.post_id = '.$id;
		}
		else
		{
			$qry = "
				SELECT p.*,
				u.user_name, u.user_customtitle, u.user_hideemail, u.user_email, u.user_signature,
				u.user_admin, u.user_image, u.user_join, ue.user_plugin_forum_posts,
				eu.user_name AS edit_name,
				t.thread_name
				FROM `#forum_post` AS p
				LEFT JOIN `#user` AS u ON p.post_user = u.user_id
				LEFT JOIN `#user` AS eu ON p.post_edit_user IS NOT NULL AND p.post_edit_user = eu.user_id
				LEFT JOIN `#user_extended` AS ue ON ue.user_extended_id = p.post_user
				LEFT JOIN `#forum_thread` AS t ON t.thread_id = p.post_thread
				WHERE p.post_thread = {$id}
				ORDER BY p.post_datestamp ASC
				LIMIT {$start}, {$num}
			";
		}

		if($sql->gen($qry)!==false)
		{
			$ret = array();
			while($row = $sql->fetch())
			{

				$row['thread_sef'] = $this->getThreadSef($row); // eHelper::title2sef($row['thread_name'],'dashl');

				$ret[] = $row;
			}
		}
		else
		{
			e107::getMessage()->addDebug('Query failed ('.__METHOD__.' ): '.str_replace('#', MPREFIX,$qry));

		}

	//	print_a($ret);

		if($start === 'post')
		{
			$ret[0]['forum_sef']= $this->getForumSef($ret[0]);
			$ret[0]['thread_sef'] = $this->getThreadSef($ret[0]);

			return $ret[0];
		}


		return $ret;
	}

	/**
	 * Checks if post is the initial post which started the topic.
	 * Retrieves list of post_id's belonging to one post_thread. When lowest value is equal to input param, return true.
	 * Used to prevent deleting of the initial post (so topic shows empty does not get hidden accidently while posts remain in database)
	 *
	 * @param $postId
	 * @return bool true if post is the initial post of the topic (false, if not)
	 *
	 * @internal param int $postid
	 */
	function threadDetermineInitialPost($postId)
	{
		$sql = e107::getDb();
		$postId = (int)$postId;
		$threadId = $sql->retrieve('forum_post', 'post_thread', 'post_id = '.$postId);

		if($rows = $sql->retrieve('forum_post', 'post_id', 'post_thread = '.$threadId, TRUE))
		{
			$postids = array();

			foreach($rows as $row)
			{
				$postids[] = $row['post_id'];
			}

			if($postId == min($postids))
			{
				return true;
			}
		}
		return false;
	}



	function threadGetUserPostcount($threadId)
	{
		$threadId = (int)$threadId;
		$sql = e107::getDb();
		$ret = false;
		$qry = "
		SELECT post_user, count(post_user) AS post_count FROM `#forum_post`
		WHERE post_thread = {$threadId} AND post_user IS NOT NULL
		GROUP BY post_user
		";
		if($sql->gen($qry))
		{
			$ret = array();
			while($row = $sql->fetch())
			{
				$ret[$row['post_user']] = $row['post_count'];
			}
		}
		return $ret;
	}

	
	function threadGetUserViewed($uid = USERID)
	{
		$e107 = e107::getInstance();
		if($uid == USERID)
		{
			// A visitor with no account has no row and so no read state. Read
			// defensively rather than assuming the key: forum.php?new is public.
			$viewed = isset($e107->currentUser['user_plugin_forum_viewed'])
				? $e107->currentUser['user_plugin_forum_viewed'] : '';
		}
		else
		{
			$tmp = e107::user($uid);
			$viewed = isset($tmp['user_plugin_forum_viewed']) ? $tmp['user_plugin_forum_viewed'] : '';
			unset($tmp);
		}
		return explode(',', (string) $viewed);
	}


	/**
	 * Remove one attachment, refusing anything that is not a bare filename in
	 * the post owner's own attachment directory.
	 *
	 * post_attachments is written from $_POST['post_attachments_json'] with no
	 * validation of any kind, so an entry is whatever the poster sent. This
	 * concatenated it onto the attachment directory and unlinked the result, so
	 * a member could post with a relative path, delete their own post, and have
	 * e107 remove any file the web user could reach.
	 *
	 * The array form is the shape uploads actually store, and only sendFile()
	 * ever accounted for it. Here the array was concatenated onto the path, so
	 * every legitimate attachment was "deleted" as a file named Array while the
	 * real one was orphaned and its record then cleared.
	 *
	 * @param string $baseDir attachment directory of the post's owner
	 * @param mixed $entry stored attachment record
	 * @param string $kind 'file' or 'image', for the log
	 * @param object $log
	 * @return void
	 */
	private function unlinkAttachment($baseDir, $entry, $kind, $log)
	{
		$entry = (string) forum_attachments::fileName($entry);

		if($entry === '' || strpos($entry, "\0") !== false || $entry !== basename($entry)
			|| $entry === '.' || $entry === '..')
		{
			$log->addWarning("Refused to delete ".$kind." with an unacceptable name: ".$entry);

			return;
		}

		$path = $baseDir.$entry;

		@unlink($path);

		if(file_exists($path))
		{
			$log->addWarning("Could not delete ".$kind.": ".$path.". Please delete manually as this file is now no longer in use (orphaned).");
		}
	}


	function postDeleteAttachments($type = 'post', $id = '') // postDeleteAttachments($type = 'post', $id='', $f='')
	{
		$e107 = e107::getInstance();
		$sql  = e107::getDb();
		$log  = e107::getLog();

		$id = (int)$id;
		if(!$id) { return; }
		
		// Moc: Is the code below used at all? When deleting a thread, threadDelete() loops through each post separately to delete attachments (type=post)
		/*
		if($type == 'thread')
		{
			if(!$sql->select('forum_post', 'post_id', 'post_attachments IS NOT NULL'))
			{
				return true;
			}

			$postList = array();
			
			while($row = $sql->Fetch())
			{
				$postList[] = $row['post_id'];
			}

			foreach($postList as $postId)
			{
				$this->postDeleteAttachment('post', $postId);
			}
		}
		*/
		
		// if we are deleting just a single post
		if($type == 'post')
		{
			if(!$sql->select('forum_post', 'post_user, post_attachments', 'post_id = '.$id))
			{
				return true;
			}

			$tmp = $sql->fetch();

			$attachment_array = e107::unserialize($tmp['post_attachments']);
			$baseDir = $this->getAttachmentPath($tmp['post_user']);

			foreach(array('file' => 'file', 'img' => 'image') as $key => $kind)
			{
				if(empty($attachment_array[$key]) || !is_array($attachment_array[$key]))
				{
					continue;
				}

				foreach($attachment_array[$key] as $entry)
				{
					$this->unlinkAttachment($baseDir, $entry, $kind, $log);
				}
			}

	   		// At this point we assume that all attachments have been deleted from the post. The log file may prove otherwise (see above). 
	   		$log->toFile('forum_delete_attachments', 'Forum plugin - Delete attachments', TRUE);

	   		// Empty the post_attachments field for this post in the database (prevents loop when deleting entire thread)
	   		$sql->update("forum_post", "post_attachments = NULL WHERE post_id = ".$id);

		}
	}


	/**
	 * Given threadId and postId, determine which number of post in thread the postid is
	 *
	*/
	function postGetPostNum($threadId, $postId)
	{
		$threadId = (int)$threadId;
		$postId = (int)$postId;
		return e107::getDb()->count('forum_post', '(*)', "WHERE post_id <= {$postId} AND post_thread = {$threadId} ORDER BY post_id ASC");
	}


	function forumUpdateLastpost($type, $id, $updateThreads = false)
	{
		$sql = e107::getDb();
		$tp = e107::getParser();

		$sql2 = e107::getDb('sql2');


		if ($type == 'thread')
		{
			$id = (int)$id;
			$lpInfo = $this->threadGetLastpost($id);
			$tmp = array();
			if($lpInfo['user_name'])
			{
				$tmp['thread_lastuser'] = $lpInfo['post_user'];
				$tmp['thread_lastuser_anon'] = '_NULL_';
			}
			else
			{
				$tmp['thread_lastuser'] = 0;
				$tmp['thread_lastuser_anon'] = ($lpInfo['post_user_anon'] ? $lpInfo['post_user_anon'] : 'Anonymous');
			}

			$tmp['thread_lastpost'] = $lpInfo['post_datestamp'];
			$info = array();
			$info['data'] = $tmp;
//			$info['_FIELD_TYPES'] = $this->fieldTypes['forum_thread'];
			$info['WHERE'] = 'thread_id = '.$id;

			$sql->update('forum_thread', $info);

			return $lpInfo;
		}



		if ($type == 'forum')
		{
			if ($id == 'all')
			{
				if ($sql->select('forum', 'forum_id', 'forum_parent != 0'))
				{
					while ($row = $sql->fetch())
					{
						$parentList[] = $row['forum_id'];
					}
					foreach($parentList as $id)
					{
						ExecutionLimit::extend(60);
						$this->forumUpdateLastpost('forum', $id, $updateThreads);
					}
				}
			}
			else
			{
				$id = (int)$id;
				$lp_info = '';
				$lp_user = 'NULL';
				if($updateThreads == true)
				{
					//if ($sql2->select('forum_t', 'thread_id', "thread_forum_id = $id AND thread_parent = 0")) // forum_t used in forum_update
					//  issue #3337 fixed usage of old v1 table names
					if ($sql2->select('forum_thread', 'thread_id', "thread_forum_id = $id"))
					{
						while ($row = $sql2->fetch())
						{
							ExecutionLimit::extend(60);
							$this->forumUpdateLastpost('thread', $row['thread_id']);
						}
					}
				}
				// thread_lastpost, not thread_datestamp.
				//
				// forum_lastpost_info is "when the last post happened, and in
				// which thread": postAdd() writes post_datestamp into it. This
				// read the thread's *creation* time instead, and ordered by it,
				// so the forum's last post was really its newest thread, dated
				// when that thread began and credited to whoever posted in it
				// most recently. postDelete() and threadDelete() both call this,
				// so removing one spam post could point a busy forum at a thread
				// nobody had touched in years.
				$row = false;
				if ($sql->select('forum_thread', 'thread_id, thread_lastuser, thread_lastuser_anon, thread_lastpost', 'thread_forum_id='.$id.' ORDER BY thread_lastpost DESC LIMIT 1'))
				{
					$row = $sql->fetch();
					$lp_info = $row['thread_lastpost'].'.'.$row['thread_id'];
					$lp_user = $row['thread_lastuser'];
				}
				// $row is false when the forum has no threads left at all, which
				// is exactly what deleting the last one leaves behind.
				if(!empty($row['thread_lastuser_anon']))
				{
					$sql->update('forum', "forum_lastpost_user = 0, forum_lastpost_user_anon = '".$sql->escape($row['thread_lastuser_anon'])."', forum_lastpost_info = '{$lp_info}' WHERE forum_id=".$id);
				}
				else
				{
					$sql->update('forum', "forum_lastpost_user = {$lp_user}, forum_lastpost_user_anon = NULL, forum_lastpost_info = '{$lp_info}' WHERE forum_id=".$id);
				}
			}
		}
	}

	
	
	/**
	 * Mark threads read: one forum's worth, or the whole board when no forum is
	 * named.
	 *
	 * The identity test used to be against 0, but the caller that means "all of
	 * them" passes null (forum.php, where the id is only cast when it is
	 * present), so "mark all forums read" took the per-forum branch, built a
	 * list containing null, matched nothing and redirected having done nothing.
	 * Every shipped link carries an id, so only the board-wide one was affected.
	 *
	 * @param int|null $forum_id
	 */
	function forumMarkAsRead($forum_id)
	{
		if(!e107::getUser()->isUser() || (!empty($forum_id) && !$this->checkPerm((int) $forum_id, 'view')))
		{
			$this->goToIndex();
		}

		$sql = e107::getDb();
		$extra = '';
		$newIdList = array();
		if (!empty($forum_id))
		{
			$forum_id = (int)$forum_id;
			$flist = array();
			$flist[] = $forum_id;
			if($subList = $this->forumGetSubs($forum_id))
			{
				foreach($subList as $sub)
				{
					$flist[] = $sub['forum_id'];
				}
			}
			$forumList = implode(',', $flist);
			$extra = " AND thread_forum_id IN($forumList)";
		}
		$qry = 'thread_lastpost > '.USERLV.$extra;

		if ($sql->select('forum_thread', 'thread_id', $qry))
		{
			while ($row = $sql->fetch())
			{
		  		$newIdList[] = $row['thread_id'];
			}
			if(count($newIdList))
			{
				$this->threadMarkAsRead($newIdList);
			}
		}
		//header('location:'.e_SELF);
		// issue #3338: using e_SELF runs caused an infinite loop
		if (empty($forum_id))
		{
			$this->goToIndex();
		}
		else
		{
			$forum_sef = e107::getDb()->retrieve('forum', 'forum_sef', 'WHERE forum_id='.$forum_id);
			header('location: '.e107::url('forum', 'forum', array('forum_id' => $forum_id, 'forum_sef' => $forum_sef)));
		}
		exit;
	}


	/**
	 * @return void
	 */
	private function goToIndex()
	{
		header('location: '.e107::url('forum', 'index'));
		exit;
	}


	function threadMarkAsRead($threadId)
	{
		global $currentUser;

		$_tmp = array_map('intval', preg_split('#\,+#', $currentUser['user_plugin_forum_viewed'], -1, PREG_SPLIT_NO_EMPTY));
		if(!is_array($threadId)) { $threadId = array($threadId); }
		foreach($threadId as $tid)
		{
			$_tmp[] = (int)$tid;
		}
		$tmp = array_unique($_tmp);
		// issue #3338 fixed typo, that caused issue with not marking threads are read
		$viewed = trim(implode(',', $tmp), ',');
		$currentUser['user_plugin_forum_viewed'] =  $viewed;
		return e107::getDb()->update('user_extended', "user_plugin_forum_viewed = '{$viewed}' WHERE user_extended_id = ".USERID);
	}



	function forum_getparents()
	{
		if (e107::getDb()->select('forum', '*', 'forum_parent=0 ORDER BY forum_order ASC'))
		{
			$ret = [];
			while ($row = e107::getDb()->fetch())
			{
				$ret[] = $row;
			}
			return $ret;
		}
		return FALSE;
	}



	function forumGetMods($uclass = e_UC_ADMIN, $force=false)
	{
		if(count($this->modArray) && !$force)
		{
			return $this->modArray;
		}

		if($force)
		{
			unset($this->moderatorsByClass[(string) $uclass]);
		}

		$this->modArray = $this->moderatorsOfClass($uclass);

		return $this->modArray;
	}



	function isModerator($uid)
	{
		return ($uid && in_array($uid, array_keys($this->forumGetMods())));
	}



	/**
	 * The forum rows for the index, grouped by level: only those the caller may view unless $all, so a caller who may view no forum gets none.
	 *
	 * @param bool $all every row, whatever the caller may view
	 * @return array|false keyed parents, forums, subs and all; false when no row is listed
	 */
	function forumGetForumList($all=false)
	{
		$sql = e107::getDb();

		$where = '';
		if(!$all)
		{
			if(empty($this->permList['view_list']))
			{
				return false;
			}

			$where = " WHERE forum_id IN ({$this->permList['view_list']}) ";
		}

		$qry = 'SELECT f.*, u.user_name FROM `#forum` AS f
		LEFT JOIN `#user` AS u ON f.forum_lastpost_user IS NOT NULL AND u.user_id = f.forum_lastpost_user
		'.$where.'ORDER BY f.forum_order ASC';
		if ($sql->gen($qry))
		{
			$ret = array();
			while ($row = $sql->fetch())
			{

				if(!$row['forum_parent'])
				{
					$ret['parents'][] = $row;
				}
				elseif($row['forum_sub'])
				{
					$ret['subs'][$row['forum_sub']][] = $row;
				}
				else
				{
					$ret['forums'][$row['forum_parent']][] = $row;
				}

				$id = $row['forum_id'];
				$ret['all'][$id] = $row;
			}
			return $ret;
		}
		return false;
	}


	function forum_getforums($type = 'all')
	{
		$sql = e107::getDb();
		$qry = "
		SELECT f.*, u.user_name FROM #forum AS f
		LEFT JOIN #user AS u ON SUBSTRING_INDEX(f.forum_lastpost_user,'.',1) = u.user_id
		WHERE forum_parent != 0 AND forum_sub = 0
		ORDER BY f.forum_order ASC
		";
		if ($sql->gen($qry))
		{
			$ret = [];

			while ($row = $sql->fetch())
			{
				if($type == 'all')
				{
					$ret[$row['forum_parent']][] = $row;
				}
				else
				{
					$ret[] = $row;
				}
			}

			return $ret;
		}
		return FALSE;
	}


	function forumGetSubs($forum_id = '')
	{
		$sql = e107::getDb();
		$where = ($forum_id != '' && $forum_id != 'bysub' ? 'AND forum_sub = '.(int)$forum_id : '');
		$qry = "
		SELECT f.*, u.user_name FROM `#forum` AS f
		LEFT JOIN `#user` AS u ON f.forum_lastpost_user = u.user_id
		WHERE forum_sub != 0 {$where}
		ORDER BY f.forum_order ASC
		";
		if ($sql->gen($qry))
		{
			$ret = [];
			while ($row = $sql->fetch())
			{
				if($forum_id == '')
				{
					$ret[$row['forum_parent']][$row['forum_sub']][] = $row;
				}
				elseif($forum_id == 'bysub')
				{
					$ret[$row['forum_sub']][] = $row;
				}
				else
				{
					$ret[] = $row;
				}
			}
			return $ret;
		}
		return false;
	}

	
	/**
	* List of forums with unread threads
	*
	* Get a list of forum IDs that have unread threads.
	* If a forum is a subforum, also ensure the parent is in the list.
	*
	* @return 	array|bool	description
	* @access 	public
	*/
	function forumGetUnreadForums()
	{
		if (!USER) {return false; }		// Can't determine new threads for non-logged in users
		$e107 = e107::getInstance();
		$sql = e107::getDb();
		$viewed = '';

		$forumViewed = e107::getUserExt()->get(USERID, 'user_plugin_forum_viewed' );

		if($forumViewed)
		{
			$viewed = " AND thread_id NOT IN (".implode(',', array_map('intval', explode(',', $forumViewed))).")";
		}

		$_newqry = 	'
		SELECT DISTINCT f.forum_sub, ft.thread_forum_id FROM `#forum_thread` AS ft
		LEFT JOIN `#forum` AS f ON f.forum_id = ft.thread_forum_id
		WHERE ft.thread_lastpost > '.defset('USERLV', strtotime('1 month ago') ).' '.$viewed;

		$ret = array();

	//	e107::getDebug()->log(e107::getParser()->toDate(USERLV,'relative'));

		if($sql->gen($_newqry))
		{
			while($row = $sql->fetch())
			{
				$ret[] = $row['thread_forum_id'];
				if($row['forum_sub'])
				{
					$ret[] = $row['forum_sub'];
				}
			}
			return $ret;
		}
		else
		{
			return false;
		}
	}


	function thread_user($post_info)
	{
		if($post_info['user_name'])
		{
			return $post_info['user_name'];
		}
		else
		{
			$tmp = explode(".", $post_info['thread_user'], 2);
			return $tmp[1];
		}
	}



	/**
	 * Topic/Thread tracking add/remove
	 * @param $which
	 * @param $uid
	 * @param $threadId
	 * @param bool|false $force
	 * @return bool|int
	 */
	function track($which, $uid, $threadId, $force=false)
	{
		$sql = e107::getDb();

		if ($this->prefs->get('track') != 1 && !$force) { return false; }

		$threadId = (int)$threadId;
		$uid = (int)$uid;
		$result = false;
		switch($which)
		{
			case 'add':
				$tmp = array();
				$tmp['data']['track_userid'] = $uid;
				$tmp['data']['track_thread'] = $threadId;
				$result = $sql->insert('forum_track', $tmp);
				unset($tmp);
				break;

			case 'delete':
			case 'del':
			 	$result = $sql->delete('forum_track', "`track_userid` = {$uid} AND `track_thread` = {$threadId}");
			 	break;

			case 'check':
				$result = $sql->count('forum_track', '(*)', "WHERE `track_userid` = {$uid} AND `track_thread` = {$threadId}");
				break;
		}
		return $result;
	}


	/**
	 * The user classes a thread is read through: its forum's, and those of every forum and category above it.
	 *
	 * @param int $threadId
	 * @return int[]|false the classes, or false when the thread names no forum
	 *                     readable by anybody
	 */
	private function trackForumClasses($threadId)
	{
		$sql = e107::getDb('forum_track');

		return self::forumClasses($sql->gen("SELECT thread_forum_id FROM `#forum_thread` WHERE thread_id = ".intval($threadId))
			? $sql->fetch()['thread_forum_id'] : 0);
	}


	/**
	 * The user classes a forum is read through: its own, and those of every forum and category above it.
	 *
	 * @param int $forumId
	 * @return int[]|false the classes, or false when nobody may read the forum
	 */
	private static function forumClasses($forumId)
	{
		$sql = e107::getDb('forum_track');
		$forumId = (int) $forumId;
		$classes = array();
		$rows = array();
		$expanded = array();
		// Each entry: a forum or category id, and whether it has to sit in another row.
		$pending = ($forumId === 0) ? array() : array(array($forumId, true));

		while($pending !== array())
		{
			list($forumId, $inAnotherRow) = array_shift($pending);

			if(!isset($rows[$forumId]))
			{
				$rows[$forumId] = $sql->gen("SELECT forum_class, forum_parent, forum_sub FROM `#forum` WHERE forum_id = ".intval($forumId))
					? $sql->fetch() : array();
			}

			$row = $rows[$forumId];

			if(empty($row) || ($inAnotherRow && (int) $row['forum_parent'] === 0))
			{
				return false;
			}

			if(isset($expanded[$forumId]))
			{
				continue;
			}

			$expanded[$forumId] = true;
			$classes[] = (int) $row['forum_class'];

			if((int) $row['forum_parent'] !== 0)
			{
				$pending[] = array((int) $row['forum_parent'], false);

				if((int) $row['forum_sub'] !== 0)
				{
					$pending[] = array((int) $row['forum_sub'], true);
				}
			}
		}

		return ($classes === array()) ? false : array_values(array_unique($classes));
	}


	/**
	 * Which of these users a message about these forums may go to: those who may view every one of the forums, and those who may manage the forum, since its admin area lists every post.
	 *
	 * @param int[] $userIds
	 * @param int[] $forumIds
	 * @return int[]
	 */
	public static function readersAmong(array $userIds, array $forumIds)
	{
		if($userIds === array() || $forumIds === array())
		{
			return $userIds;
		}

		$ids = implode(',', array_map('intval', $userIds));
		$qry = 'SELECT u.user_id FROM `#user` AS u WHERE u.user_id IN ('.$ids.')';

		foreach($forumIds as $forumId)
		{
			foreach(self::forumClasses($forumId) ?: array(e_UC_NOBODY) as $classId)
			{
				$qry .= ' AND ('.self::trackClassHeld($classId).')';
			}
		}

		$readers = array_column((array) e107::getDb('forum_track')->retrieve($qry, true), 'user_id');

		return array_values(array_unique(array_merge(array_map('intval', $readers), self::managersAmong($userIds))));
	}


	/**
	 * Which of these users are administrators who may manage the forum.
	 *
	 * @param int[] $userIds
	 * @return int[]
	 */
	private static function managersAmong(array $userIds)
	{
		$sql = e107::getDb('forum_track');
		$ids = implode(',', array_map('intval', $userIds));
		$rows = (array) $sql->retrieve('user', 'user_id, user_perms', 'user_admin = 1 AND user_id IN ('.$ids.')', true);

		$managers = array_filter($rows, function ($row) use ($sql)
		{
			return e_userperms::simulateHasPluginAdminPerms($sql, 'forum', (string) $row['user_perms']);
		});

		return array_map('intval', array_column($managers, 'user_id'));
	}


	/**
	 * The subscribers to a thread who may still read the forum it sits in.
	 *
	 * The join to user is INNER: a subscription naming an account that no longer
	 * exists names nobody, and under the LEFT JOIN this replaced it arrived as a
	 * recipient with a NULL address.
	 *
	 * An account that is banned, not activated or deleted (user_ban 1, 2, 4 or 5) is left out.
	 *
	 * @param int $threadId
	 * @return array user rows, each with user_id, user_name, user_email and
	 *               user_lastvisit
	 */
	private function trackRecipients($threadId)
	{
		$classes = $this->trackForumClasses($threadId);

		if($classes === false)
		{
			return array();
		}

		$sql = e107::getDb('forum_track');

		$qry = "SELECT u.user_id, u.user_name, u.user_email, u.user_lastvisit
			FROM `#forum_track` AS t
			INNER JOIN `#user` AS u ON t.track_userid = u.user_id
			WHERE u.user_ban NOT IN (1, 2, 4, 5) AND t.track_thread = ".intval($threadId);

		foreach($classes as $classId)
		{
			$qry .= " AND (".self::trackClassHeld($classId).")";
		}

		if(!$sql->gen($qry))
		{
			return array();
		}

		$rows = array();

		while($row = $sql->fetch())
		{
			$rows[] = $row;
		}

		return $rows;
	}


	/**
	 * "The user, aliased u, holds user class $classId", as SQL.
	 *
	 * The rule being answered is e_user_model::_setClassList(): a signed-in user
	 * holds every class written in user_class along with everything those
	 * inherit, plus the fixed classes their own row answers for. So the
	 * predicate is a match against user_class, ORed with whichever property of
	 * the user row the class is a name for, shaped after
	 * user_class::getUsersInClass(). It answers holding and nothing else.
	 *
	 * e_UC_PUBLIC, e_UC_READONLY and e_UC_MEMBER are held by every account, so
	 * every row of user answers them.
	 *
	 * e_UC_GUEST and e_UC_NOBODY answer nobody rather than being matched against
	 * user_class, one being the absence of an account and the other the refusal
	 * of every one. That is narrower than checkPerm(), which would grant either
	 * to a row carrying the id literally, and deliberately so.
	 *
	 * @param int $classId
	 * @return string a predicate over the user aliased u, without the WHERE
	 */
	private static function trackClassHeld($classId)
	{
		$classId = (int) $classId;

		if($classId === e_UC_PUBLIC || $classId === e_UC_READONLY || $classId === e_UC_MEMBER)
		{
			return '1=1';
		}

		if($classId === e_UC_GUEST || $classId === e_UC_NOBODY)
		{
			return '1=0';
		}

		$terms = array("u.user_class REGEXP '(^|,)("
			.implode('|', self::trackClassHolders($classId)).")(,|$)'");

		switch($classId)
		{
			case e_UC_NEWUSER:
				$period = e107::getPref('user_new_period', 0);
				if(!empty($period))
				{
					$terms[] = 'u.user_join > '.(int) strtotime($period.' days ago');
				}
				break;

			case e_UC_ADMIN:
				$terms[] = 'u.user_admin = 1';
				break;

			case e_UC_MAINADMIN:
				// e_userperms::simulateHasAdminPerms('0', ...): one of the
				// dot-separated segments of user_perms is 0.
				$terms[] = "(u.user_admin = 1 AND CONCAT('.', u.user_perms, '.') LIKE '%.0.%')";
				break;
		}

		return implode(' OR ', $terms);
	}


	/**
	 * The classes whose members hold $classId.
	 *
	 * get_all_user_classes() answers the other direction, "what does a member of
	 * this class hold", and is what USERCLASS_LIST is built from; reversing it
	 * over the class tree is what recognises a member of a child class as
	 * holding its ancestors. FIND_IN_SET on user_class, the shorthand used by
	 * notify::send(), asks only about the classes a user was literally given and
	 * so misses every inherited one.
	 *
	 * $classId is always in the answer, including when the tree has no row for
	 * it: _setClassList() expands user_class literally, so a class deleted from
	 * userclass_classes while members still carry the id is still granted by
	 * checkPerm() and still has to be honoured here.
	 *
	 * @param int $classId
	 * @return int[]
	 */
	private static function trackClassHolders($classId)
	{
		$userClass = e107::getUserClass();
		$classId = (int) $classId;
		$holders = array($classId);

		foreach(array_keys($userClass->uc_get_classlist()) as $candidate)
		{
			$held = array_map('intval', $userClass->get_all_user_classes((string) $candidate, true));

			if(in_array($classId, $held, true))
			{
				$holders[] = (int) $candidate;
			}
		}

		return array_unique($holders);
	}


	/**
	 * Send an email to users who are tracking the topic/thread.
	* @param $post
	 * @return bool
	*/
	function trackEmail($post)
	{
		$tp = e107::getParser();

		$trackingPref = $this->prefs->get('track');
		$trackingEmailPref = $this->prefs->get('trackemail',true);

		if(empty($trackingPref) || empty($trackingEmailPref))
		{
			return false;
		}

		$data = $this->trackRecipients(intval($post['post_thread']));

		if(empty($data))
		{
			return false;
		}

		$threadData = $this->threadGet($post['post_thread']);

		$recipients = array();

		$thread_name = $tp->toText($threadData['thread_name']);
	//	$thread_name = str_replace('&quot;', '"', $thread_name);		// This not picked up by toText();
		$datestamp = $tp->toDate($post['post_datestamp']);
		$email_post = $tp->toHTML($post['post_entry'], true, 'USER_BODY');

	//	$mail_link = "<a href='".SITEURL.$PLUGINS_DIRECTORY."forum/forum_viewtopic.php?".$thread_parent.".last'>".SITEURL.$PLUGINS_DIRECTORY."forum/forum_viewtopic.php?".$thread_parent.".last</a>";

		$query = array('last'=>1);
		$mail_link = e107::url('forum','topic', $threadData, array('mode'=>'full','query'=>$query));
		$subject = $this->prefs->get('eprefix')." ".$thread_name;

		foreach($data as $row)
		{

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
						//		'UNSUBSCRIBE'	        => (!in_array($notifyTarget, $exclude)) ? $unsubUrl : '',
						//		'UNSUBSCRIBE_MESSAGE'   => (!in_array($notifyTarget, $exclude)) ? $unsubMessage : '',
						//		'USERCLASS'             => $notifyTarget,
								'DATE_SHORT'            => $tp->toDate(time(),'short'),
								'DATE_LONG'             => $tp->toDate(time(),'long'),


							)
						);
		}


		require_once(e_HANDLER.'mail_manager_class.php');

		$mailer = new e107MailManager;

		$vars = array('x'=>USERNAME, 'y'=>$thread_name, 'z'=>$datestamp);

		$message = "[html]".$tp->lanVars(LAN_FORUM_8001, $vars,true)."<br /><br /><blockquote>".$tp->toEmail($email_post, false, 'no_make_clickable')."</blockquote><br />".LAN_FORUM_8002."<br /><a href='".$mail_link."'>".$mail_link."</a>[/html]";


			// Create the mail body
		$mailData = array(
				'mail_total_count'      => count($recipients),
				'mail_content_status' 	=> MAIL_STATUS_TEMP,
				'mail_create_app' 		=> 'forum',
				'mail_title' 			=> 'FORUM TRACKING',
				'mail_subject' 			=> $subject,
				'mail_sender_email' 	=> e107::getPref('replyto_email',SITEADMINEMAIL),
				'mail_sender_name'		=> e107::getPref('replyto_name',SITEADMIN),
				'mail_notify_complete' 	=> 0,	// NEVER notify when this email sent!
				'mail_body' 			=> $message,
				'template'				=> 'default',
				'mail_send_style'       => 'default'
		);

		/*	if(!empty($media) && is_array($media))
			{
				foreach($media as $k=>$v)
				{
					$mailData['mail_media'][$k] = array('path'=>$v);
				}
			}*/


		$opts =  array(); // array('mail_force_queue'=>1);
		$mailer->sendEmails('default', $mailData, $recipients, $opts);


	}


	function forumGet($forum_id)
	{
		$sql = e107::getDb();
		$forum_id = (int)$forum_id;
		$qry = "
		SELECT f.*, fp.forum_class as parent_class, fp.forum_name as parent_name,
		fp.forum_id as parent_id, fp.forum_postclass as parent_postclass,
		sp.forum_name AS sub_parent, sp.forum_sef AS parent_sef
		FROM #forum AS f
		LEFT JOIN #forum AS fp ON fp.forum_id = f.forum_parent
		LEFT JOIN #forum AS sp ON f.forum_sub = sp.forum_id AND f.forum_sub > 0
		WHERE f.forum_id = {$forum_id}
		";
		if ($sql->gen($qry))
		{

			$row =  $sql->fetch();

			if(empty($row['forum_sef']))
			{
				e107::getDebug()->log("Forum ".$row['forum_name']." is missing a SEF URL. Please add one via the admin area. ");
			}

			return $row;
		}
		return FALSE;
	}


	function forumGetAllowed($type='view')
	{
		if(empty($this->permList[$type]))
		{
			return array();
		}

		$sql = e107::getDb();
		$forumList = implode(',', $this->permList[$type]);
		$qry = "
		SELECT forum_id, forum_name, forum_sef FROM `#forum`
		WHERE forum_id IN ({$forumList}) AND forum_parent != 0
		";

		$ret = [];
		if ($sql->gen($qry))
		{
			while($row = $sql->fetch())
			{
				$ret[$row['forum_id']] = $row;
			}

		}
		return $ret;
	}


	/**
	 * @param $forumId
	 * @param $from
	 * @param $view
	 * @param null $filter
	 * @return array
	 */
	function forumGetThreads($forumId, $from, $view, $filter = null)
	{
		$e107 = e107::getInstance();
		$sql = e107::getDb();
		$forumId = (int)$forumId;
		$qry = "
		SELECT t.*, f.forum_id, f.forum_sef,f.forum_name, u.user_name, lpu.user_name AS lastpost_username, MAX(p.post_id) AS lastpost_id FROM `#forum_thread` as t
		LEFT JOIN `#forum` AS f ON t.thread_forum_id = f.forum_id
		LEFT JOIN `#forum_post` AS p ON t.thread_id = p.post_thread
		LEFT JOIN `#user` AS u ON t.thread_user = u.user_id
		LEFT JOIN `#user` AS lpu ON t.thread_lastuser = lpu.user_id
		WHERE t.thread_forum_id = {$forumId}
		";

		if(!empty($filter))
		{
			$qry .= " AND ".$filter;
		}

		$qry .= "
		GROUP BY thread_id
		ORDER BY
		t.thread_sticky DESC,
		t.thread_lastpost DESC
		LIMIT ".(int)$from.','.(int)$view;

		$ret = array();
		if ($sql->gen($qry))
		{
			while ($row = $sql->fetch())
			{
				if(empty($row['forum_sef']))
				{
					e107::getDebug()->log("Forum ".$row['forum_name']." is missing a SEF URL. Please add one via the admin area. ");
				}

				$ret[] = $row;
			}
		}
		return $ret;
	}


	function threadGetLastpost($id)
	{
		$e107 = e107::getInstance();
		$sql = e107::getDb();
		$id = (int)$id;
		$qry = "
		SELECT p.post_user, p.post_id, p.post_user_anon, p.post_datestamp, p.post_thread, t.thread_name, u.user_name FROM `#forum_post` AS p
		LEFT JOIN `#forum_thread` AS t ON p.post_thread = t.thread_id
		LEFT JOIN `#user` AS u ON u.user_id = p.post_user
		WHERE p.post_thread = {$id}
		ORDER BY p.post_datestamp DESC LIMIT 0,1
		";
		if ($sql->gen($qry))
		{
			$row = $sql->fetch();
			$row['thread_sef'] = eHelper::title2sef($row['thread_name'],'dashl');
			return $row;
		}
		return false;
	}

//	function forum_get_topic_count($forum_id)
//	{
//		$e107 = e107::getInstance();
//		return $sql->count('forum_thread', '(*)', 'WHERE thread_forum_id='.(int)$forum_id);
//	}


	function threadGetNextPrev($which, $threadId, $forumId, $lastpost)
	{
		$sql = e107::getDb();
		
		$forumId = (int)$forumId;
		$lastpost = (int)$lastpost;

		$dir = ($which == 'next') ? '<' : '>';


		$qry = "
			SELECT t.thread_id, t.thread_name, f.forum_id, f.forum_sef FROM `#forum_thread` AS t
			LEFT JOIN `#forum` AS f ON t.thread_forum_id = f.forum_id
			WHERE t.thread_forum_id = $forumId
			AND t.thread_lastpost {$dir} $lastpost
			ORDER BY
			t.thread_sticky DESC,
			t.thread_lastpost ASC
			LIMIT 1";

	//		e107::getMessage()->addDebug(ucfirst($which)." Thread Qry: ".$qry);

			if ($sql->gen($qry))
			{
				$row = $sql->fetch();
				$row['thread_sef'] = eHelper::title2sef($row['thread_name'],'dashl');
		//		e107::getMessage()->addInfo(ucfirst($which).print_a($row,true));
				return $row;
			//	return $row['thread_id'];

			}
			//else
		//	{
			//	e107::getMessage()->addDebug(ucfirst($which)." Thread Qry Returned Nothing: ".$qry);
		//	}

			return false;
	}


	function threadIncView($id)
	{
		$id = (int)$id;
		return e107::getDb()->update('forum_thread', 'thread_views=thread_views+1 WHERE thread_id='.$id);
	}



	function _forum_lp_update($lp_type, $lp_user, $lp_info, $lp_forum_id, $lp_forum_sub)
	{
		$sql = e107::getDb();
		$sql->update('forum', "{$lp_type}={$lp_type}+1, forum_lastpost_user='{$lp_user}', forum_lastpost_info = '{$lp_info}' WHERE forum_id='".intval($lp_forum_id)."' ");
		if($lp_forum_sub)
		{
			$sql->update('forum', "forum_lastpost_user = '{$lp_user}', forum_lastpost_info = '{$lp_info}' WHERE forum_id='".intval($lp_forum_sub)."' ");
		}
	}




	/**
	 * Threads with activity the caller has not seen, for forum.php?new.
	 *
	 * Three things were wrong here, and the route is public, so all three were
	 * reachable without an account:
	 *
	 *  - the "already read" filter compared thread ids against
	 *    thread_forum_id, so reading one thread hid every thread in whatever
	 *    forum shared that id. forumGetUnreadForums() has always compared the
	 *    right column.
	 *  - no forum_class predicate, unlike every other listing this plugin
	 *    ships (e_search, e_rss, e_list), so the page offered thread names and
	 *    last posters out of forums the caller cannot open.
	 *  - USERLV is only defined for a signed-in visitor (class2.php), and it
	 *    was dereferenced bare, which on PHP 8 is a fatal rather than a notice.
	 *    A guest or a crawler asking for forum.php?new got a blank page.
	 *
	 * The permission list is the viewer's, not $uid's. The output goes to
	 * whoever asked, so theirs is the question worth answering.
	 *
	 * @param int $count
	 * @param bool $unread
	 * @param int $uid whose read-state to filter by
	 * @return array
	 */
	function threadGetNew($count = 50, $unread = true, $uid = USERID)
	{
		$sql = e107::getDb();
		$visible = $this->getForumPermList('view');

		if(empty($visible))
		{
			return array();
		}

		$viewed = '';
		if($unread)
		{
			// thread_id, not thread_forum_id: this compared thread ids against
			// the forum column, so reading one thread hid every thread in
			// whichever forum happened to carry that id.
			$viewedList = array_filter($this->threadGetUserViewed($uid), 'strlen');
			if(!empty($viewedList))
			{
				$viewed = ' AND t.thread_id NOT IN ('.implode(',', array_map('intval', $viewedList)).')';
			}
		}
		/*
		$qry = "
		SELECT ft.*, fp.thread_name as post_subject, fp.thread_total_replies as replies, u.user_id, u.user_name, f.forum_class
		FROM #forum_t AS ft
		LEFT JOIN #forum_thread as fp ON fp.thread_id = ft.thread_parent
		LEFT JOIN #user as u ON u.user_id = SUBSTRING_INDEX(ft.thread_user,'.',1)
		LEFT JOIN #forum as f ON f.forum_id = ft.thread_forum_id
		WHERE ft.thread_datestamp > ".USERLV. "
		AND f.forum_class IN (".USERCLASS_LIST.")
		{$viewed}
		ORDER BY ft.thread_datestamp DESC LIMIT 0, ".intval($count);

		$qry = "
		SELECT t.*, u.user_name FROM `#forum_thread` AS t
		LEFT JOIN `#user` AS u ON u.user_id = t.thread_lastuser
		WHERE t.thread_lastpost > ".USERLV. "
		{$viewed}
		ORDER BY t.thread_lastpost DESC LIMIT 0, ".(int)$count;
		*/

		//  issue #3337 fixed usage of old v1 table names
		$qry = "SELECT t.*, u.user_name
		FROM `#forum_thread` AS t
		LEFT JOIN `#user` AS u ON u.user_id = t.thread_lastuser
		WHERE t.thread_lastpost > ".(int) defset('USERLV', 0)."
		AND t.thread_forum_id IN (".implode(',', array_map('intval', $visible)).")
		{$viewed}
		ORDER BY t.thread_lastpost DESC LIMIT 0, ".(int)$count;

		$ret = array();
		if($sql->gen($qry))
		{
			$ret = $sql->db_getList();
		}
		return $ret;
	}


	function forumPrune($type, $days, $forumArray)
	{
		$e107 = e107::getInstance();
		$sql = e107::getDb();
		$tp = e107::getParser();

		$prunedate = time() - (int)$days * 86400;
		$forumList = implode(',', $tp->filter($forumArray,'int'));

		if($type == 'delete')
		{
			//Get list of threads to prune
			if ($sql->select('forum_thread', 'thread_id', "thread_lastpost < {$prunedate} AND thread_sticky != 1 AND thread_forum_id IN ({$forumList})"))
			{
				$threadList = $sql->db_getList();
				$thread_count = count($threadList);
				$reply_count = 0;
				foreach($threadList as $thread)
				{
					$reply_count += $sql->count('forum_post', '(*)', 'WHERE post_thread = '.$thread['thread_id']);
					$this->threadDelete($thread['thread_id'], false);
				}
				foreach($forumArray as $fid)
				{
					$this->forumUpdateLastpost('forum', $fid);
					$this->forumUpdateCounts($fid);
				}
				return FORLAN_8." ( ".$thread_count." ".FORLAN_92.", ".$reply_count." ".FORLAN_93." )";
			//	return FORLAN_8." ( ".count($threadList)." ".FORLAN_92.", ".$reply_count." ".FORLAN_93." )";
			}
			else
			{
				return FORLAN_9;
			}
		}
		if($type == 'make_inactive')
		{
			$pruned = $sql->update('forum_thread', "thread_active=0 WHERE thread_lastpost < {$prunedate} thread_forum_id IN ({$forumList})");
			return FORLAN_8.' '.$pruned.' '.FORLAN_91;
		}
	}


	function forumUpdateCounts($forumId, $recalcThreads = false)
	{
		$e107 = e107::getInstance();
		$sql = e107::getDb();
		if($forumId == 'all')
		{
			$sql->select('forum', 'forum_id', 'forum_parent != 0');
			$flist = $sql->db_getList();
			foreach($flist as $f)
			{
				ExecutionLimit::extend(60);
				$this->forumUpdateCounts($f['forum_id'], $recalcThreads);
			}
			return;
		}
		$forumId = (int)$forumId;
		$threads = $sql->count('forum_thread', '(*)', 'WHERE thread_forum_id='.$forumId);
		$replies = $sql->count('forum_post', '(*)', 'WHERE post_forum='.$forumId);
		$replies = $replies - $threads; 
		
		$sql->update('forum', "forum_threads={$threads}, forum_replies={$replies} WHERE forum_id={$forumId}");
		if($recalcThreads == true)
		{
			ExecutionLimit::extend(60);
			$sql->select('forum_post', 'post_thread, count(post_thread) AS replies', "post_forum={$forumId} GROUP BY post_thread");
			$tlist = $sql->db_getList();
			foreach($tlist as $t)
			{
				$tid = $t['post_thread'];
				$replies = (int)$t['replies'] - 1;
				$sql->update('forum_thread', "thread_total_replies={$replies} WHERE thread_id={$tid}");
			}
		}
	}


	/**
	 * @param $threadID
	 * @return int
	 */
	/**
	 * Recount a thread's replies, as splitting a topic requires.
	 *
	 * thread_total_replies excludes the opening post: postAdd() increments it
	 * once per reply and every reader adds one back for the first post. This
	 * stored the raw row count, so a split topic came out one reply heavy at
	 * both ends, which the page turns into a phantom extra page.
	 *
	 * @param int $threadID
	 * @return mixed
	 */
	function threadUpdateCounts($threadID)
	{
		$sql = e107::getDb();

		$posts = (int) $sql->count('forum_post', '(*)', 'WHERE post_thread='.(int) $threadID);
		$replies = max(0, $posts - 1);

		return $sql->update('forum_thread', "thread_total_replies={$replies} WHERE thread_id=".$threadID);

	}




	function getUserCounts()
	{
		$sql = e107::getDb();
		$qry = "
		SELECT post_user, count(post_user) AS cnt FROM `#forum_post`
		WHERE post_user > 0
		GROUP BY post_user
		";

		if($sql->gen($qry))
		{
			$ret = array();
			while($row = $sql->fetch())
			{
				$ret[$row['post_user']] = $row['cnt'];
			}
			return $ret;
		}
		return FALSE;
	}



// Function eventually to be reworked (move full function to shortcode file, or make a new breadcrumb function, like in downloads, maybe?)
	/*
	 * set bread crumb
	 * $forum_href override ONLY applies when template is missing FORUM_CRUMB
	 * $thread_title is needed for post-related breadcrumbs
	 */
	function set_crumb($forum_href=false, $thread_title='', &$templateVar=null)
	{

		$tp = e107::getParser();
		$frm = e107::getForm();

		$forumTitle = $tp->toHTML(e107::pref('forum','title', LAN_PLUGIN_FORUM_NAME), false, 'TITLE,scparse_off,defs_off');
		
//--		global $FORUM_CRUMB, $forumInfo, $threadInfo, $thread;
//--		global $BREADCRUMB,$BACKLINK;  // Eventually we should deprecate BACKLINK
		global $FORUM_CRUMB, $forumInfo, $threadInfo, $thread, $BREADCRUMB;

		if(!$forumInfo && $thread) { $forumInfo = $thread->threadInfo; }

		$forumName = $tp->storedHtmlWithoutScript(varset($forumInfo['forum_name']), false);
		$subParentName = $tp->storedHtmlWithoutScript(varset($forumInfo['sub_parent']), false);

		if(is_array($FORUM_CRUMB))
		{

			$search 	= array('{SITENAME}', '{SITENAME_HREF}');
			$replace 	= array(SITENAME, e107::getUrl()->create('/'));
			$FORUM_CRUMB['sitename']['value'] = str_replace($search, $replace, $FORUM_CRUMB['sitename']['value']);

			$search 	= array('{FORUMS_TITLE}', '{FORUMS_HREF}');
			$replace 	= array($forumTitle, e107::url('forum','index'));
			$FORUM_CRUMB['forums']['value'] = str_replace($search, $replace, $FORUM_CRUMB['forums']['value']);

			$search 	= array('{PARENT_TITLE}', '{PARENT_HREF}');
			$replace 	= array($tp->toHTML($tp->storedHtmlWithoutScript($forumInfo['parent_name'], false)), e107::url('forum','index')."#".$frm->name2id($forumInfo['parent_name']));
			$FORUM_CRUMB['parent']['value'] = str_replace($search, $replace, $FORUM_CRUMB['parent']['value']);


			if($forumInfo['forum_sub'])
			{
				$search 	= array('{SUBPARENT_TITLE}', '{SUBPARENT_HREF}');
				$replace 	= array(ltrim($subParentName, '*'), e107::url('forum', 'forum', array('forum_id'=>$forumInfo['forum_sub'],'forum_sef'=>$forumInfo['parent_sef'])));
				$FORUM_CRUMB['subparent']['value'] = str_replace($search, $replace, $FORUM_CRUMB['subparent']['value']);
			}
			else
			{
				$FORUM_CRUMB['subparent']['value'] = '';
			}

			$search 	= array('{FORUM_TITLE}', '{FORUM_HREF}');
			$replace 	= array(ltrim($forumName, '*'), e107::url('forum', 'forum', $forumInfo));
			$FORUM_CRUMB['forum']['value'] = str_replace($search, $replace, $FORUM_CRUMB['forum']['value']);

			if(isset($threadInfo['thread_id']))
			{
				$threadInfo['thread_id'] = intval($threadInfo['thread_id']);
			}
			$search 	= array('{THREAD_TITLE}', '{THREAD_HREF}');
			$replace 	= array($tp->attributeValue(vartrue($threadInfo['thread_name'])), ''); // $thread->threadInfo - no reference found


			$FORUM_CRUMB['thread']['value'] = str_replace($search, $replace, varset($FORUM_CRUMB['thread']['value']));


			$FORUM_CRUMB['fieldlist'] = 'sitename,forums,parent,subparent,forum,thread';

			$BREADCRUMB = $tp->parseTemplate('{BREADCRUMB=FORUM_CRUMB}', false); // must stay as 'false' to prevent sending to theme shortcodes.
		}
		else
		{



			$dfltsep = ' :: ';
			$BREADCRUMB = "<a class='forumlink' href='".e_HTTP."index.php'>".SITENAME."</a>".$dfltsep.
			"<a class='forumlink' href='". e107::url('forum','index')."'>".$forumTitle."</a>".$dfltsep;

			if($forumInfo['sub_parent'])
			{
				$forum_sub_parent = (substr($subParentName, 0, 1) == '*' ? (string) substr($subParentName, 1) : $subParentName);
				$BREADCRUMB .= "<a class='forumlink' href='".e_PLUGIN_ABS."forum/forum_viewforum.php?{$forumInfo['forum_sub']}'>{$forum_sub_parent}</a>".$dfltsep;
			}

			$tmpFname = $forumName;
			if(substr($tmpFname, 0, 1) == "*") { $tmpFname = (string) substr($tmpFname, 1); }

			if ($forum_href)
			{
				$BREADCRUMB .= "<a class='forumlink' href='".e107::url('forum', 'forum', $forumInfo)."'>".$tp->toHTML($tmpFname, TRUE, 'no_hook,emotes_off')."</a>";
			} else
			{
				$BREADCRUMB .= $tmpFname;
			}

			if(strlen($thread_title))
			{
				$BREADCRUMB .= $dfltsep.$tp->attributeValue($thread_title);
			}
		}



		// New v2.x Bootstrap Standardized Breadcrumb.

	//	print_a($forumInfo);
		// return;

		$breadcrumb = array();
		
		$breadcrumb[]	= array('text'=> $forumTitle	, 'url'=> e107::url('forum','index'));
		
		if($forumInfo['sub_parent'])
		{
				$forum_sub_parent = (substr($subParentName, 0, 1) == '*' ? (string) substr($subParentName, 1) : $subParentName);
		}
		
		$breadcrumb[]	= array('text'=>$tp->toHTML($tp->storedHtmlWithoutScript($forumInfo['parent_name'], false))		, 'url'=> e107::url('forum', 'index')."#".$frm->name2id($forumInfo['parent_name']));
	
		if($forumInfo['forum_sub'])
		{
			$breadcrumb[]	= array('text'=> ltrim($subParentName, '*')		, 'url'=> e107::url('forum','forum', array('forum_sef'=> $forumInfo['sub_parent_sef'])));
			$breadcrumb[]	= array('text'=>ltrim($forumName, '*')		, 'url'=> (defset('e_PAGE') !='forum_viewforum.php') ? e107::url('forum', 'forum', $forumInfo) : null);

		}
		else
		{
			$breadcrumb[]	= array('text'=>ltrim($forumName, '*')		, 'url'=> (defset('e_PAGE') !='forum_viewforum.php') ? e107::url('forum', 'forum', $forumInfo) : null);
		}

		if(vartrue($forumInfo['thread_name']))
		{
			$breadcrumb[]	= array('text'=> $tp->attributeValue($forumInfo['thread_name']) , 'url'=>null);
		}
		
		
		if(deftrue('BOOTSTRAP'))
		{
			$BREADCRUMB =  $frm->breadcrumb($breadcrumb);
			e107::breadcrumb($breadcrumb); // assign to {---BREADCRUMB---}
		}
		
		
		
/*
		$BACKLINK = $BREADCRUMB;

		$templateVar->BREADCRUMB = $BREADCRUMB;
	
	
		$templateVar->BACKLINK = $BACKLINK;
		$templateVar->FORUM_CRUMB = $FORUM_CRUMB;
*/
    // Backlink shortcode is defined inside shortcode file....
//---- var_dump ($templateVar);
//---- echo "<hr>";
		$templateVar['breadcrumb'] = $BREADCRUMB;
		$templateVar['forum_crumb'] = $FORUM_CRUMB;
	}


	/**
	 * Delete a Thread
	 * @param $threadId integer
	 * @param $updateForumLastPost boolean
	 * @return true on success or false on error. 
	 */
	function threadDelete($threadId, $updateForumLastpost = true)
	{
		$e107 = e107::getInstance();		
		$sql = e107::getDb();
		$status = false; 
		
		if ($threadInfo = $this->threadGet($threadId))
		{
			// delete poll if there is one
			if($sql->select('polls', '*', 'poll_datestamp='.$threadId))
			{
				$sql->delete('polls', 'poll_datestamp='.$threadId);
			} 

			// decrement user post counts
			if ($postCount = $this->threadGetUserPostcount($threadId))
			{
				foreach ($postCount as $k => $v)
				{
					$sql->update('user_extended', $this->decrementNotBelowZero('user_plugin_forum_posts', $v).' WHERE user_extended_id='.$k);
				}
			}

			// delete all posts
			if($sql->select('forum_post', 'post_id', 'post_thread = '.$threadId))
			{
				$postList = array();
				while($row = $sql->fetch())
				{
					$postList[] = $row['post_id'];
				}

				foreach($postList as $postId)
				{
					$this->postDelete($postId, false);
				}
			}

			// delete the thread itself
			if($sql->delete('forum_thread', 'thread_id='.$threadId))
			{
				$status = true;
			  	e107::getEvent()->trigger('user_forum_topic_deleted', $threadInfo);
			}

			//Delete any thread tracking
			if($sql->select('forum_track', '*', 'track_thread='.$threadId))
			{	
				$sql->delete('forum_track', 'track_thread='.$threadId);
			}

			// update forum with correct thread/reply counts
			$sql->update('forum', $this->decrementNotBelowZero('forum_threads').', '.$this->decrementNotBelowZero('forum_replies', $threadInfo['thread_total_replies']).' WHERE forum_id='.$threadInfo['thread_forum_id']);

			if($updateForumLastpost)
			{
				// update lastpost info
				$this->forumUpdateLastpost('forum', $threadInfo['thread_forum_id']);
			}
			return $status; // - XXX should return true/false $threadInfo['thread_total_replies'];
		}
	}

	/**
	 * Delete a Post
	 * @param $postId integer
	 * @param $updateCounts boolean
	 * @return "null" if this post does not exist, "true" if post could deleted, otherwise "false"
	 */
	function postDelete($postId, $updateCounts = true)
	{
		$postId 	= (int)$postId;

		$sql 		= e107::getDb();
		$deleted 	= false;

		$postInfo   = $sql->retrieve('forum_post', '*', 'post_id = '.$postId);

		if(!is_array($postInfo) || empty($postInfo))
		{
			return null;
		}

		//delete attachments if they exist
		if($postInfo['post_attachments'])
		{
			$this->postDeleteAttachments('post', $postId);
		}

		// delete post from database
		if($sql->delete('forum_post', 'post_id='.$postId))
		{
			$deleted = true;
		  	e107::getEvent()->trigger('user_forum_post_deleted', $postInfo);
		}

		// update statistics
		if($updateCounts)
		{
			// decrement user post counts
			if ($postInfo['post_user'])
			{
				$sql->update('user_extended', $this->decrementNotBelowZero('user_plugin_forum_posts').' WHERE user_extended_id='.$postInfo['post_user']);
			}

			// update thread with correct reply counts
			$sql->update('forum_thread', $this->decrementNotBelowZero('thread_total_replies').' WHERE thread_id='.$postInfo['post_thread']);

			// update forum with correct thread/reply counts
			$sql->update('forum', $this->decrementNotBelowZero('forum_replies').' WHERE forum_id='.$postInfo['post_forum']);

			// update thread lastpost info
			$this->forumUpdateLastpost('thread', $postInfo['post_thread']);

			// update forum lastpost info
			$this->forumUpdateLastpost('forum', $postInfo['post_forum']);
		}
		return $deleted;
	}

	/**
	 * @param string $column a counter column
	 * @param int $amount
	 * @return string the SET assignment that takes $amount off $column and stops at zero
	 */
	private function decrementNotBelowZero($column, $amount = 1)
	{
		return $column.' = CAST(GREATEST(CAST('.$column.' AS SIGNED) - '.(int) $amount.', 0) AS UNSIGNED)';
	}


	/**
	 *  Check for legacy Prefernces and upgrade if neccessary.
	 */
	public function upgradeLegacyPrefs()
	{

			$legacyMenuPrefs = array(
				'newforumposts_caption'     => 'caption',
				'newforumposts_display'     => 'display',
				'newforumposts_maxage'      => 'maxage',
				'newforumposts_characters'  => 'chars',
				'newforumposts_postfix'     => 'postfix',
				'newforumposts_title'       => 'title'
			);

			if($newPrefs = e107::getConfig('menu')->migrateData($legacyMenuPrefs, true)) // returns false if no match found.
			{
				if(e107::getMenu()->setParms('forum','newforumposts_menu', $newPrefs) !== false)
				{
					e107::getMessage()->addDebug("Successfully migrated newforumposts prefs from core to menu table.");
				}
				else
				{
					e107::getMessage()->addDebug("Legacy Forum menu pref detected. Upgrading...");
				}
			}

	}


	/**
	 * "The reader may see what the [hide] blocks of this post hold", as an SQL condition for posts of forums the reader may view: the reader has posted in the thread, as {@see e107forum::mayReadHidden()} asks, or may edit the post as a moderator.
	 *
	 * @param string $post   the forum_post alias in the query being built
	 * @param string $thread the forum_thread alias in it
	 * @return string '' where the reader may open none, as for a guest
	 */
	public function hideBlocksOpenSql($post = 'p', $thread = 't')
	{
		$reader = e107::getUser();

		if(!$reader->isUser())
		{
			return '';
		}

		$threads = array_filter(array_map('intval', array_column((array) e107::getDb()->retrieve('forum_post', 'DISTINCT post_thread', 'post_user = '.(int) $reader->getId(), true), 'post_thread')));
		$open = $threads ? array($post.'.post_thread IN ('.implode(',', $threads).')') : array();
		$moderated = array();

		foreach((array) e107::getDb()->retrieve('forum', 'forum_id, forum_moderators', '', true) as $forum)
		{
			if($this->actorModerates(array_keys($this->moderatorsOfClass($forum['forum_moderators']))))
			{
				$moderated[] = (int) $forum['forum_id'];
			}
		}

		if($moderated)
		{
			$open[] = $thread.'.thread_forum_id IN ('.implode(',', $moderated).')';
		}

		return $open ? '('.implode(' OR ', $open).')' : '';
	}


	/**
	 * Whether the current reader may see what a [hide] block in thread $threadId holds: a member who may view its forum and has posted in it.
	 *
	 * @param int $threadId
	 * @return bool
	 */
	public function mayReadHidden($threadId)
	{
		$reader = e107::getUser();

		if(!$reader->isUser())
		{
			return false;
		}

		$forumId = e107::getDb()->retrieve('forum_post', 'post_forum', 'post_thread='.(int) $threadId.' AND post_user='.(int) $reader->getId().' LIMIT 1');

		return !empty($forumId) && $this->checkPerm((int) $forumId, 'view');
	}

}


/**
* @return string path to and filename of forum icon image
*
* @param string $filename  filename of forum image

*
* @desc checks for the existence of a forum icon image in the themes forum folder and if it is found
*  returns the path and filename of that file, otherwise it returns the path and filename of the
*  default forum icon image in e_IMAGES. The additional  args if specfied switch the process
*  to the sister multi-language function 
*
* @access public
*/
function img_path($filename)
{

	$multilang = array('reply.png','newthread.png','moderator.png','main_admin.png','admin.png');
	$ML = in_array($filename,$multilang);

		if(file_exists(THEME.'forum/'.$filename) || is_readable(THEME.'forum/'.e_LANGUAGE.'_'.$filename))
		{
			$image = ($ML && is_readable(THEME.'forum/'.e_LANGUAGE.'_'.$filename)) ? THEME_ABS.'forum/'.e_LANGUAGE."_".$filename :  THEME_ABS.'forum/'.$filename;
		}
		// #3948 - added for consistency with plugin folder structure. Also check THEME/forum/images/icons/ folder 
		elseif(file_exists(THEME.'forum/images/icons/'.$filename) || is_readable(THEME.'forum/images/icons/'.e_LANGUAGE.'_'.$filename))
		{
			$image = ($ML && is_readable(THEME.'forum/images/icons/'.e_LANGUAGE.'_'.$filename)) ? THEME_ABS.'forum/images/icons/'.e_LANGUAGE."_".$filename :  THEME_ABS.'forum/images/icons/'.$filename;
		}
		else
		{
			if(defined('IMODE'))
			{
				if($ML)
				{
                	$image = (is_readable(e_PLUGIN.'forum/images/icons/'.e_LANGUAGE.'_'.$filename)) ? e_PLUGIN_ABS.'forum/images/icons/'.e_LANGUAGE.'_'.$filename : e_PLUGIN_ABS.'forum/images/icons/English_'.$filename;
				}
				else
				{
                	$image = e_PLUGIN_ABS.'forum/images/icons/'.$filename;
				}
			}
			else
			{
				if($ML)
				{
					$image = (is_readable(e_PLUGIN."forum/images/lite/".e_LANGUAGE.'_'.$filename)) ? e_PLUGIN_ABS.'forum/images/icons/'.e_LANGUAGE.'_'.$filename : e_PLUGIN_ABS.'forum/images/icons/English_'.$filename;
				}
				else
                {
           			$image = e_PLUGIN_ABS.'forum/images/icons/'.$filename;
				}

			}
		}

	return $image;
}
