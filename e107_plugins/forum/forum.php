<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2019 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Forum main page
 *
*/
if(!defined('e107_INIT'))
{
	require_once(__DIR__ . '/../../class2.php');
}
$e107 = e107::getInstance();
$tp = e107::getParser();
$sql = e107::getDb();

if(!$e107->isInstalled('forum'))
{
	e107::redirect();
	exit;
}

e107::lan('forum', "front", true);


class forum_front
{
	private $sc; 

	function __construct($forum)
	{
		$this->init($forum);
	}


	/**

	 */
	public function init($forum)
	{

		global $FORUM_TEMPLATE, $FORUM_MAIN_FORUM, $forumList ;

		$ns = e107::getRender();
		$tp = e107::getParser();
		$forumTitle = $tp->toHTML($forum->prefs->get('title'), false, 'TITLE,scparse_off,defs_off');

		$text = '';

		if(!deftrue('BOOTSTRAP'))
		{
			$bcDefs = array(
				'FORLAN_11' => 'LAN_FORUM_0039',
				'FORLAN_12' => 'LAN_FORUM_0040',
				'FORLAN_18' => 'LAN_FORUM_0041',
			);

			e107::getLanguage()->bcDefs($bcDefs);
		}




		if(e_AJAX_REQUEST)
		{
			if(varset($_POST['action']) == 'track')
			{
				$forum->ajaxTrack();
			}

		}

		/*
		if ($untrackId = varset($_REQUEST['untrack']))
		{
			$forum->track('del', USERID, $untrackId);
			header('location:'.$e107->url->create('forum/thread/track', array(), 'full=1&encode=0'));
			exit;
		}
		*/

		if(isset($_GET['f']))
		{

			$id = (isset($_GET['id'])) ? (int) $_GET['id'] : null;


			switch($_GET['f'])
			{
				case 'mfar':
					if(defined('e_TOKEN') && empty($_GET['e-token']))
					{
						e107::getMessage()->addError(defset('LAN_FORUM_REFUSED_TOKEN_MISSING', 'Invalid or missing security token.'));
						include_once(HEADERF);
						e107::getRender()->tablerender(LAN_PLUGIN_FORUM_NAME, e107::getMessage()->render(), 'forum');
						include_once(FOOTERF);
						exit;
					}

					$forum->forumMarkAsRead($id);
					header('location:' . e_SELF);
					exit;
					break;

				case 'rules':
					include_once(HEADERF);
					$this->forum_rules('show');
					include_once(FOOTERF);
					exit;
					break;

				case 'track':
					include_once(HEADERF);

					$this->forum_track();
					include_once(FOOTERF);
					exit;
					break;
			}
		}
		else
		{
			e107::canonical('forum');
		}


		/** @var forum_shortcodes $this->sc */
		$this->sc = e107::getScBatch('forum', true);


		if(empty($FORUM_TEMPLATE))
		{
			// Override with theme template
			if(THEME_LEGACY !== true) //v2.x
			{
				$FORUM_TEMPLATE = e107::getTemplate('forum', 'forum'); // required to use v2.x wrapper shortcode wrappers.
			}
			elseif(file_exists(THEME . 'forum_template.php')) //v1.x fallback.
			{
				include(e_PLUGIN . 'forum/templates/forum_template.php');
				include_once(THEME . 'forum_template.php');
			}
			elseif(file_exists(THEME . 'templates/forum/forum_template.php'))
			{
				//	$FORUM_TEMPLATE = e107::getTemplate('forum','forum');
				require_once(THEME . 'templates/forum/forum_template.php');
			}
			else
			{
				require_once(e_PLUGIN . 'forum/templates/forum_template.php');
			}
		}

		if(is_array($FORUM_TEMPLATE) && THEME_LEGACY !== true) // new v2.x format.
		{

			if(varset($FORUM_TEMPLATE['main-start'])) // correction of previous v2.x setup.
			{
				$FORUM_TEMPLATE['main']['start'] = $FORUM_TEMPLATE['main-start'];
				$FORUM_TEMPLATE['main']['parent'] = $FORUM_TEMPLATE['main-parent'];
				$FORUM_TEMPLATE['main']['forum'] = $FORUM_TEMPLATE['main-forum'];
				$FORUM_TEMPLATE['main']['end'] = $FORUM_TEMPLATE['main-end'];
			}

			$FORUM_MAIN_START = $FORUM_TEMPLATE['main']['start'];
			$FORUM_MAIN_PARENT = varset($FORUM_TEMPLATE['main']['parent']);
			$FORUM_MAIN_PARENT_END = varset($FORUM_TEMPLATE['main']['parent_end']);
			$FORUM_MAIN_FORUM = $FORUM_TEMPLATE['main']['forum'];
			$FORUM_MAIN_END = $FORUM_TEMPLATE['main']['end'];

			if(isset($FORUM_TEMPLATE['main']['parent_start']))
			{
				$FORUM_MAIN_PARENT = $FORUM_TEMPLATE['main']['parent_start'];
			}

			// The rows in the new-topics listing are threads, so they need the
			// thread template. This used to reach for the forum row template,
			// whose shortcodes resolve against a forum and against nothing on a
			// thread, so forum.php?new rendered an empty table under a v2 theme.
			//
			// Fetched with merge on and keyed to the section, so a theme that
			// predates it falls back to the plugin's, and one that overrides
			// only part of it keeps the rest.
			$FORUM_NEWPOSTS = e107::getTemplate('forum', 'forum', 'newposts', true, true);

			$FORUM_NEWPOSTS_START = varset($FORUM_NEWPOSTS['start'], $FORUM_TEMPLATE['main']['start']);
			$FORUM_NEWPOSTS_MAIN = varset($FORUM_NEWPOSTS['item'], $FORUM_TEMPLATE['main']['forum']);
			$FORUM_NEWPOSTS_END = varset($FORUM_NEWPOSTS['end'], $FORUM_TEMPLATE['main']['end']);
		}

		require_once(HEADERF);

		$forumList = $forum->forumGetForumList();
		$newflag_list = $forum->forumGetUnreadForums();

		$this->sc->newFlagList = $newflag_list;


		if(!$forumList)
		{
			$ns->tablerender(LAN_PLUGIN_FORUM_NAME, LAN_FORUM_0067, 'forum-empty');
			require_once(FOOTERF);
			return null;
		}

		$forum_string = '';

		foreach($forumList['parents'] as $parent)
		{

			$parent = (array) $parent;

			$this->sc->setVars($parent);
//	$this->sc->setScVar('forumParent', $parent);
			$this->sc->wrapper('forum/main/parent');

			$forum_string .= $tp->parseTemplate($FORUM_MAIN_PARENT, true, $this->sc);

			$fid = $parent['forum_id'];
			if(empty($forumList['forums'][$parent['forum_id']]))
			{
				$text .= "<td colspan='5' style='text-align:center' class='forumheader3'>" . LAN_FORUM_0068 . "</td>";
			}
			else
			{
				//TODO: Rework the restricted string
				foreach($forumList['forums'][$parent['forum_id']] as $f)
				{
					if($f['forum_class'] == e_UC_ADMIN && ADMIN)
					{
						$forum_string .= $this->parse_forum($f, LAN_FORUM_0005);
					}
					elseif($f['forum_class'] == e_UC_MEMBER && USER)
					{
						$forum_string .= $this->parse_forum($f, LAN_FORUM_0006);
					}
					elseif($f['forum_class'] == e_UC_READONLY)
					{
						$forum_string .= $this->parse_forum($f, LAN_FORUM_0007);
					}
					elseif($f['forum_class'] && check_class($f['forum_class']))
					{
						$forum_string .= $this->parse_forum($f, LAN_FORUM_0008);
					}
					elseif(!$f['forum_class'])
					{
						$forum_string .= $this->parse_forum($f);
					}
				}
				if(isset($FORUM_MAIN_PARENT_END))
				{
//--			$forum_string .= $tp->simpleParse($FORUM_MAIN_PARENT_END, $pVars);
					$forum_string .= $tp->parseTemplate($FORUM_MAIN_PARENT_END, true, $this->sc);
				}
			}
		}


//if (e_QUERY == 'track')
//{

//}

		if(e_QUERY == 'new')
		{
			$forum_newstring = '';
//--	$nVars = new e_vars;
			$newThreadList = $forum->threadGetNew(10);
			foreach($newThreadList as $thread)
			{
				$thread['thread_sef'] = $forum->getThreadSef($thread);
				$this->sc->setVars($thread);
				$forum_newstring .= $tp->parseTemplate($FORUM_NEWPOSTS_MAIN, true, $this->sc);
			}

			if(empty($newThreadList))
			{
				$forum_newstring = $tp->parseTemplate($FORUM_NEWPOSTS_MAIN, true, $this->sc);

			}

			$forum_new_start = $tp->parseTemplate($FORUM_NEWPOSTS_START, true, $this->sc);
			$forum_new_end = $tp->parseTemplate($FORUM_NEWPOSTS_END, true, $this->sc);

			if($forum->prefs->get('enclose'))
			{
				$ns->tablerender($forumTitle, $forum_new_start . $forum_newstring . $forum_new_end, 'forum');
			}
			else
			{
				echo $forum_new_start . $forum_newstring . $forum_new_end;
			}
		}


		$breadarray = array(
			array('text' => $forumTitle, 'url' => e107::url('forum', 'index'))
		);

		e107::breadcrumb($breadarray);

		$this->sc->wrapper('forum/main/start');
		$forum_main_start = $tp->parseTemplate($FORUM_MAIN_START, true, $this->sc);
//--  $forum_main_end = $tp->simpleParse($FORUM_MAIN_END, $fVars);

		$this->sc->wrapper('forum/main/end');
		$forum_main_end = $tp->parseTemplate($FORUM_MAIN_END, true, $this->sc);

		if($forum->prefs->get('enclose'))
		{
			$ns->tablerender($forumTitle, $forum_main_start . $forum_string . $forum_main_end, 'forum');
		}
		else
		{
			echo $forum_main_start . $forum_string . $forum_main_end;
		}


		require_once(FOOTERF);
	}


	function forum_rules($action = 'check')
	{

		if(ADMIN == true)
		{
			$type = 'forum_rules_admin';
		}
		elseif(USER == true)
		{
			$type = 'forum_rules_member';
		}
		else
		{
			$type = 'forum_rules_guest';
		}
		$result = e107::getDb()->createQueryBuilder()
			->select('gen_chardata')->from('generic')
			->where('gen_type', $type)->where('gen_intdata', 1)
			->fetchRow();
		if($action == 'check')
		{
			return $result;
		}

		if($result)
		{
			$row = $result;
			$rules_text = e107::getParser()->toHTML($row['gen_chardata'], true);
		}
		else
		{
			$rules_text = LAN_FORUM_0072;
		}

		$text = '';

		if(deftrue('BOOTSTRAP'))
		{
			$breadarray = array(
				array('text' => e107::getParser()->toHTML(e107::pref('forum', 'title', LAN_PLUGIN_FORUM_NAME), false, 'TITLE,scparse_off,defs_off'), 'url' => e107::url('forum', 'index')),
				array('text' => LAN_FORUM_0016, 'url' => null)
			);

			$text = e107::getForm()->breadcrumb($breadarray);
			e107::breadcrumb($breadarray); // assign to {---BREADCRUMB---}
		}

		$text .= "<div id='forum-rules'>" . $rules_text . "</div>";
		$text .= "<div class='center'>" . e107::getForm()->pagination(e107::url('forum', 'index'), LAN_BACK) . "</div>";

		e107::getRender()->tablerender(LAN_FORUM_0016, $text, 'forum-rules');
	}


	function forum_track()
	{

		global $forum;

		$trackPref = $forum->prefs->get('track');
		$trackEmailPref = $forum->prefs->get('trackemail', true);


		if(empty($trackPref))
		{
			echo "Disabled";

			return false;
		}


		$FORUM_TEMPLATE = null;

		include(e_PLUGIN . 'forum/templates/forum_template.php');

		// Override with theme template
		if(file_exists(THEME . 'forum_template.php'))
		{
			include(THEME . 'forum_template.php');
		}
		elseif(file_exists(THEME . 'templates/forum/forum_template.php'))
		{
			require(THEME . 'templates/forum/forum_template.php');
		}

		$IMAGE_nonew_small = IMAGE_nonew_small;
		$IMAGE_new_small = IMAGE_new_small;

		if(is_array($FORUM_TEMPLATE) && deftrue('BOOTSTRAP', false)) // new v2.x format.
		{
			$FORUM_TRACK_START = $FORUM_TEMPLATE['track']['start']; // $FORUM_TEMPLATE['track-start'];
			$FORUM_TRACK_MAIN = $FORUM_TEMPLATE['track']['item']; // $FORUM_TEMPLATE['track-main'];
			$FORUM_TRACK_END = $FORUM_TEMPLATE['track']['end']; // $FORUM_TEMPLATE['track-end'];

			$IMAGE_nonew_small = IMAGE_nonew;
			$IMAGE_new_small = IMAGE_new;

		}

		$sql = e107::getDb();
		$tp = e107::getParser();

		$trackDiz = ($trackEmailPref) ? LAN_FORUM_3040 : LAN_FORUM_3041;
		$tracktext = '';


		if($forum->getTrackedThreadList(USERID, 'list'))
		{

			$viewed = $forum->threadGetUserViewed();

			$qb = $sql->createQueryBuilder();
			$trackedRows = $qb
				->select('t.*', 'th.*', 'f.*', 'u.user_name')
				->from('forum_track', 't')
				->leftJoin('forum_thread', 'th', $qb->expr()->compareColumns('t.track_thread', 'th.thread_id'))
				->leftJoin('forum', 'f', $qb->expr()->compareColumns('th.thread_forum_id', 'f.forum_id'))
				->leftJoin('user', 'u', $qb->expr()->compareColumns('th.thread_lastuser', 'u.user_id'))
				->where('t.track_userid', (int) USERID)
				->orderBy('th.thread_lastpost', 'DESC')
				// Buffered, not streamed: the loop below reaches e107::url() and
				// e107::user() on the same handle, which overwrites the result
				// mid-stream and ends the listing after its first row.
				->fetchAll();

			$forum_trackstring = '';
			$data = array();
			{
				foreach($trackedRows as $row)
				{
					// A subscription is not a licence to keep reading. The row
					// carries the thread name, the forum name and who posted in
					// it last, none of which belongs to a caller the forum is
					// now closed to.
					if(!$forum->checkPerm($row['thread_forum_id'], 'view'))
					{
						continue;
					}

					//	e107::getDebug()->log($row);
					$row['thread_sef'] = eHelper::title2sef($row['thread_name'], 'dashl');

					$data['NEWIMAGE'] = $IMAGE_nonew_small;

					if($row['thread_datestamp'] > USERLV && !in_array($row['thread_id'], $viewed))
					{
						$data['NEWIMAGE'] = $IMAGE_new_small;
					}

					$data['LASTPOSTUSER'] = !empty($row['user_name']) ? "<a href='" . e107::url('user/profile/view', array('name' => $row['user_name'], 'id' => $row['thread_lastuser'])) . "'>" . e107::getParser()->attributeValue($row['user_name']) . "</a>" : LAN_ANONYMOUS;
					$data['LASTPOSTDATE'] = $tp->toDate($row['thread_lastpost'], 'relative');

					$data['LASTPOSTUSERAVATAR'] =  $tp->toAvatar(e107::user($row['thread_lastuser']));
					$data['VIEWS'] = $tp->toNumber($row['thread_views']);
					$data['REPLIES'] = $tp->toNumber($row['thread_total_replies']);
					
					$buttonId = "forum-track-button-" . intval($row['thread_id']);

					$forumUrl = e107::url('forum', 'forum', $row);
					$threadUrl = e107::url('forum', 'topic', $row, array('query' => array('last' => 1))); // ('forum/thread/view', $row); // configs will be able to map thread_* vars to the url
					$data['TRACKPOSTNAME'] = "<a href='" . $forumUrl . "'>" . $tp->storedHtmlWithoutScript($row['forum_name'], false) . "</a> / <a href='" . $threadUrl . "'>" . e107forum::threadNameHtml($row['thread_name'], $tp, e107::getBB()) . '</a>';
					//	$data['UNTRACK'] = "<a class='btn btn-default' href='".e_SELF."?untrack.".$row['thread_id']."'>".LAN_FORUM_0070."</a>";


					$data['UNTRACK'] = "<a id='" . $buttonId . "' href='#' title=\"" . $trackDiz . "\" data-token='" . e_TOKEN . "' data-forum-insert='" . $buttonId . "'  data-forum-post='" . $row['thread_forum_id'] . "' data-forum-thread='" . $row['thread_id'] . "' data-forum-action='track' name='track' class='btn btn-primary' >" . IMAGE_track . "</a>";

					$data['_WRAPPER_'] = 'forum/track/item';
					$forum_trackstring .= $tp->parseTemplate($FORUM_TRACK_MAIN, true, $data);
				}
			}
			//	print_a($FORUM_TRACK_START);


			if(deftrue('BOOTSTRAP'))
			{
				$breadarray = array(
					array('text' => e107::getParser()->toHTML(e107::pref('forum', 'title', LAN_PLUGIN_FORUM_NAME), false, 'TITLE,scparse_off,defs_off'), 'url' => e107::url('forum', 'index')),
					array('text' => LAN_FORUM_0030, 'url' => null)
				);

				e107::breadcrumb($breadarray); // assign to {---BREADCRUMB---}

				$data['FORUM_BREADCRUMB'] = e107::getForm()->breadcrumb($breadarray);
			}

			$data['_WRAPPER_'] = 'forum/track/start';
			$forum_track_start = $tp->parseTemplate($FORUM_TRACK_START, true, $data);

			$data['_WRAPPER_'] = 'forum/track/end';
			$forum_track_end = $tp->parseTemplate($FORUM_TRACK_END, true, $data);


			//	if ($forum->prefs->get('enclose'))
			{
				// $ns->tablerender($forum->prefs->get('title'), $forum_track_start.$forum_trackstring.$forum_track_end, array('forum', 'main1'));
			}
			//	else
			{
				$tracktext = $forum_track_start . $forum_trackstring . $forum_track_end;
			}
		}


		$text = '';


		$text .= $tracktext;
		$text .= "<div class='center'>" . e107::getForm()->pagination(e107::url('forum', 'index'), LAN_BACK) . "</div>";


		e107::getRender()->tablerender(LAN_FORUM_0030, $text, 'forum-track');

		return null;
	}


	private function parse_forum($f, $restricted_string = '')
	{

		global $FORUM_MAIN_FORUM, $forumList;

		$tp = e107::getParser();

		if(isset($forumList['subs'][$f['forum_id']]) && is_array($forumList['subs'][$f['forum_id']]))
		{
			$lastPost = explode('.', $f['forum_lastpost_info']);
			$lastpost_datestamp = reset($lastPost);
			$ret = $this->parse_subs($forumList, $f['forum_id'], $lastpost_datestamp);

			$f['forum_threads'] += $ret['threads'];
			$f['forum_replies'] += $ret['replies'];
			if(isset($ret['lastpost_info']))
			{
				$f['forum_lastpost_info'] = $ret['lastpost_info'];
				$f['forum_lastpost_user'] = $ret['lastpost_user'];
				$f['forum_lastpost_user_anon'] = $ret['lastpost_user_anon'];
				$f['user_name'] = $ret['user_name'];
			}

			$f['text'] = $ret['text'];
		}

		$this->sc->setVars($f);

		$this->sc->wrapper('forum/main/forum');

		return $tp->parseTemplate($FORUM_MAIN_FORUM, true, $this->sc);
	}


	function parse_subs($forumList, $id, $lastpost_datestamp)
	{

		$tp = e107::getParser();
		$ret = array();

		$subList = $forumList['subs'][$id];

		$ret['text'] = '';
		$ret['threads'] = 0;
		$ret['replies'] = 0;

		foreach($subList as $sub)
		{
			//	print_a($sub);

			$ret['text'] .= ($ret['text'] ? ', ' : '');

			$urlData = $sub;
			$urlData['parent_sef'] = $forumList['all'][$sub['forum_sub']]['forum_sef']; //   = array('parent_sef'=>
			$suburl = e107::url('forum', 'forum', $urlData);

			$ret['text'] .= "<a href='{$suburl}'>" . $tp->toHTML($tp->storedHtmlWithoutScript($sub['forum_name'], false)) . '</a>';
			$ret['threads'] += $sub['forum_threads'];
			$ret['replies'] += $sub['forum_replies'];
			$tmp = explode('.', $sub['forum_lastpost_info']);

			if($tmp[0] > $lastpost_datestamp)
			{
				$ret['lastpost_info'] = $sub['forum_lastpost_info'];
				$ret['lastpost_user'] = $sub['forum_lastpost_user'];
				$ret['lastpost_user_anon'] = $sub['forum_lastpost_user_anon'];
				$ret['user_name'] = $sub['user_name'];
				$lastpost_datestamp = $tmp[0];
			}
		}


		return $ret;
	}

}

require_once(e_PLUGIN . 'forum/forum_class.php');
/** @var e107forum $forum */
$forum = new e107forum;

new forum_front($forum);




