<?php
	/*
	+ ----------------------------------------------------------------------------+
	|     e107 website system
	|
	|     Copyright (C) 2008-2009 e107 Inc 
	|     http://e107.org
	|
	|
	|     Released under the terms and conditions of the
	|     GNU General Public License (http://gnu.org).
	|
	|     $Source: /cvs_backup/e107_0.8/online.php,v $
	|     $Revision$
	|     $Date$
	|     $Author$
	+----------------------------------------------------------------------------+
	*/

	/**
	 * @package    e107
	 * @subpackage    user
	 * @version    $Id$;
	 *
	 *    Display list of online users, and the pages they're viewing
	 */

	require_once('class2.php');
	e107::coreLan('online');

	require_once(HEADERF);

	if(!isset($pref['track_online']))
	{
		$ns->tablerender(ONLINE_EL4, ONLINE_EL16);
		require_once(FOOTERF);
		return;
	}
	
	if(!defined('COMMENT'))
	{
		define('COMMENT', '');
	}
	

	if(file_exists(THEME . "online_template.php"))
	{
		require_once(THEME . "online_template.php");
	}
	else
	{
		require_once(e_CORE . "templates/online_template.php");
	}

	$ONLINE_TABLE = varset($ONLINE_TABLE, '');
	$ONLINE_TABLE_START = varset($ONLINE_TABLE_START, '');
	$ONLINE_TABLE_END = varset($ONLINE_TABLE_END, '');
	$ONLINE_TABLE_MISC = varset($ONLINE_TABLE_MISC, '');

	global $listuserson;

	foreach($listuserson as $uinfo => $pinfo)
	{
		$class_check = true;
		list($oid, $oname) = explode(".", $uinfo, 2);
		$online_location = $pinfo;
		$online_location_page = (string) substr(strrchr($online_location, "/"), 1);
		if(strpos($online_location, "forum_") === false || strpos($online_location, "content.php") === false || strpos($online_location, "comment.php") === false)
		{
			$online_location_page = str_replace(".php", "", (string) substr(strrchr($online_location, "/"), 1));
		}

		$friendly = e_online::getFriendlyPath($online_location);
		if($friendly !== '')
		{
			$online_location_page = strtok($friendly, '/');
		}

		switch($online_location_page)
		{
			case 'log' :
			case 'error' :
				$online_location = "news.php";
				$online_location_page = NEWS;
				break;
			case 'request' :
				$online_location = "download.php";
				break;
			case 'chat' :
				$online_location_page = CHAT;
				break;
			case 'content' :
				$online_location_page = CONTENT;
				break;
			case 'download' :
				$online_location_page = DOWNLOAD;
				break;
			case 'email' :
				$online_location_page = EMAIL;
				break;
			case 'forum' :
				$online_location_page = FORUM;
				break;
			case 'links' :
				$online_location_page = LINKS;
				break;
			case 'news' :
				$online_location_page = NEWS;
				break;
			case 'login' :
				$online_location_page = LOGIN;
				break;
			case 'search' :
				$online_location_page = SEARCH;
				break;
			case 'submitnews' :
				$online_location_page = SUBMITNEWS;
				break;
			case 'upload' :
				$online_location_page = UPLOAD;
				break;
			case 'user' :
				$online_location_page = USERPAGE;
				break;
			case 'usersettings' :
				$online_location_page = USERSETTINGS;
				break;
			case 'new' :
				$online_location_page = LISTNEW;
				break;
			case 'online' :
				$online_location_page = ONLINE;
				break;
			case 'userposts' :
				$online_location_page = USERPOSTS;
				break;
			case 'subcontent' :
				$online_location_page = SUBCONTENT;
				break;
			case 'top' :
				$online_location_page = TOP;
				break;
			case 'oldpolls' :
				$online_location_page = OLDPOLLS;
				break;
			//commonly used plugin pages
			case 'bugtracker' :
				$online_location_page = BUGTRACKER;
				break;
			case 'event' :
				$online_location_page = EVENT;
				break;
			case 'calendar' :
				$online_location_page = CALENDAR;
				break;
			case 'pm' :
				$online_location_page = PM;
				break;
			case 'survey' :
				$online_location_page = SURVEY;
				break;
			case 'faq' :
				$online_location_page = FAQ;
				break;
			default :
				$online_location_page = OTHER . ' ' . $tp->attributeValue($online_location_page);
		}

		$kind = $online_location_page;

		/*
		Think these are no longer used
			case 'article' :
			  $online_location_page = ARTICLEPAGE;
			  break;
			if ($online_location_page == "oldpolls") {
				$online_location_page = OLDPOLLS;
			}
			if ($online_location_page == "print") {
				$online_location_page = PRINTPAGE;
			}
			if ($online_location_page == "stats") {
				$online_location_page = STATS;
			}
		*/


		$scArray = array();


		if(strpos($online_location, "content.php") !== false)
		{
			$tmp = explode(".", (string) substr(strrchr($online_location, "php."), 2));
			if($tmp[0] == "article")
			{
				$content = $sql->createQueryBuilder()
					->select('content_heading', 'content_class')->from('content')
					->where('content_id', (int) $tmp[1])->fetchRow();
				$online_location_page = ARTICLE . ": " . $content['content_heading'];
				$online_location = str_replace("php.", "php?", $online_location);
				if(!check_class($content['content_class']))
				{
					$class_check = false;
					$online_location_page = ARTICLE . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
			elseif($tmp[0] == "review")
			{
				$content = $sql->createQueryBuilder()
					->select('content_heading', 'content_class')->from('content')
					->where('content_id', (int) $tmp[1])->fetchRow();
				$online_location_page = REVIEW . ": " . $content['content_heading'];
				$online_location = str_replace("php.", "php?", $online_location);
				if(!check_class($content['content_class']))
				{
					$class_check = false;
					$online_location_page = REVIEW . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
			elseif($tmp[0] == "content")
			{
				$content = $sql->createQueryBuilder()
					->select('content_heading', 'content_class')->from('content')
					->where('content_id', (int) $tmp[1])->fetchRow();
				$online_location_page = CONTENT . ": " . $content['content_heading'];
				$online_location = str_replace("php.", "php?", $online_location);
				if(!check_class($content['content_class']))
				{
					$class_check = false;
					$online_location_page = CONTENT . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
		}

		if(strpos($online_location, "comment.php") !== false)
		{
			$tmp = explode(".php.", $online_location);
			$tmp = explode(".", $tmp[1]);
			if($tmp[1] == "news")
			{
				$id = ($tmp[0] == "reply" ? $tmp[3] : $tmp[2]);
				$news = $sql->createQueryBuilder()
					->select('news_title')->from('news')
					->where('news_id', (int) $id)
					->where(e_news_item::visibleTo(\e107\Userclass\Membership::current(), ''))
					->fetchRow();
				$online_location = "comment.php?comment.news.$id";
				if($news)
				{
					$online_location_page = ($tmp[0] == "reply" ? COMMENT . ": " . ONLINE_EL12 . " > " . $news['news_title'] : COMMENT . ": " . $news['news_title']);
				}
				else
				{
					$class_check = false;
					$online_location_page = COMMENT . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
			elseif($tmp[1] == "poll")
			{
				$id = ($tmp[0] == "reply" ? $tmp[3] : $tmp[2]);
				$poll = $sql->createQueryBuilder()
					->select('poll_title')->from('poll')
					->where('poll_id', (int) $id)->fetchRow();
				$online_location_page = POLLCOMMENT . ": " . $poll['poll_title'];
				$online_location = "comment.php?comment.poll.$id";
			}
			else
			{
				$online_location_page = COMMENT;
				$class_check = false;
			}
		}

		$inForum = e_online::isForumPath($friendly);

		if($friendly !== '' && !$inForum)
		{
			$class_check = false;
			$online_location_page = (strpos($kind, OTHER) === 0) ? rtrim(OTHER, ': ') : $kind;
		}
		elseif(strpos($online_location, "forum") !== false)
		{
			// A forum is readable when its own class admits the caller AND the
			// category above it does, which is the pair forum_viewforum.php asks
			// through checkPerm(). forum_class alone names a forum that is public
			// in its own right inside a restricted category. An absent plugin
			// leaves the list empty, so every forum location reads as restricted.
			$visibleForums = array();
			if(is_readable(e_PLUGIN.'forum/forum_class.php'))
			{
				require_once(e_PLUGIN.'forum/forum_class.php');
				$visibleForums = e107forum::visibleForumIds();
			}

			$tmp = explode(".", (string) substr(strrchr($online_location, "php."), 2));
			if($inForum)
			{
				$forums = e107forum::findForumsInPath($friendly, $sql);

				if(in_array(0, $forums, true))
				{
					$online_location = e107::url('forum', 'index');
					$online_location_page = FORUM;
				}
				elseif(array_diff($forums, $visibleForums))
				{
					$class_check = false;
					$online_location_page = ONLINE_EL13 . ": \"" . CLASSRESTRICTED . "\"";
				}
				elseif($forums)
				{
					$online_location_page = ONLINE_EL13;
				}
			}
			elseif(strpos($online_location, "_viewtopic") !== false)
			{
				if($tmp[2])
				{
					$pref['forum_postspage'] = ($pref['forum_postspage'] ? $pref['forum_postspage'] : 10);
					$t_page = (int) $tmp[2] / $pref['forum_postspage'] + 1;
				}
				else
				{
					$t_page = 1;
				}
				$qb = $sql->createQueryBuilder();
				$forum = $qb
					->select('t.thread_name', 't.thread_forum_id', 'f.forum_name')
					->from('forum_thread', 't')
					->leftJoin('forum', 'f', $qb->expr()->compareColumns('f.forum_id', 't.thread_forum_id'))
					->where('t.thread_id', (int) $tmp[0])
					->fetchRow();
				$online_location_page = ONLINE_EL13 . " .:. " . $tp->storedHtmlWithoutScript($forum['forum_name'], false) . "->" . ONLINE_EL14 . " .:. " . $tp->attributeValue($forum['thread_name']) . "->" . ONLINE_EL15 . ": " . $t_page;
				$online_location = str_replace("php.", "php?", $online_location);
				if(!in_array((int) $forum['thread_forum_id'], $visibleForums))
				{
					$class_check = false;
					$online_location_page = ONLINE_EL13 . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
			elseif(strpos($online_location, "_viewforum") !== false)
			{
				$forum = $sql->createQueryBuilder()
					->select('forum_name')->from('forum')
					->where('forum_id', (int) $tmp[0])->fetchRow();
				$online_location_page = ONLINE_EL13 . " .:. " . $forum['forum_name'];
				$online_location = str_replace("php.", "php?", $online_location);
				if(!in_array((int) $tmp[0], $visibleForums))
				{
					$class_check = false;
					$online_location_page = ONLINE_EL13 . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
			elseif(strpos($online_location, "_post") !== false)
			{
				$forum_thread = $sql->createQueryBuilder()
					->select('thread_name', 'thread_forum_id')->from('forum_thread')
					->where('thread_forum_id', (int) $tmp[0])->where('thread_parent', 0)
					->fetchRow();
				$forum = $sql->createQueryBuilder()
					->select('forum_name')->from('forum')
					->where('forum_id', (int) $forum_thread['thread_forum_id'])->fetchRow();
				$online_location_page = ONLINE_EL12 . ": " . ONLINE_EL13 . " .:. " . $tp->storedHtmlWithoutScript($forum['forum_name'], false) . "->" . ONLINE_EL14 . " .:. " . $forum_thread['thread_name'];
				$online_location = e_PLUGIN . "forum/forum_viewtopic.php?$tmp[0].$tmp[1]";
				if(!in_array((int) $tmp[0], $visibleForums))
				{
					$class_check = false;
					$online_location_page = ONLINE_EL13 . ": \"" . CLASSRESTRICTED . "\"";
				}
			}
		}

		if(strpos($online_location, "admin") !== false)
		{
			$class_check = false;
			$online_location_page = ADMINAREA;
		}

		$online_location_page = $tp->storedHtmlWithoutScript($online_location_page, false);

		$uparams = array('id' => $oid, 'name' => $oname);
		$link = e107::getUrl()->create('user/profile/view', $uparams);

		$scArray['ONLINE_TABLE_ICON'] = (vartrue($pref['plug_installed']['pm']) && $oid != USERID ? $tp->parseTemplate("{SENDPM={$oid}}", 'sendpm.sc') : "<img src='" . e_PLUGIN . "online_extended_menu/images/user.png' alt='' style='vertical-align:middle' />");
		$scArray['ONLINE_TABLE_USERNAME'] = "<a href='" . $link . "'>" . e107::getParser()->attributeValue($oname) . "</a>";
		$scArray['ONLINE_TABLE_LOCATION'] = ($class_check ? "<a href='" . $tp->toUrlAttribute($online_location) . "'>{$online_location_page}</a>" : $online_location_page);


		$textstring .= $tp->parseTemplate($ONLINE_TABLE, true, $scArray); // preg_replace("/\{(.*?)\}/e", '$\1', $ONLINE_TABLE);
	}


	$scArray['ONLINE_TABLE_MEMBERS_ONLINE'] = ONLINE_EL2 . ' ' . MEMBERS_ONLINE;
	$scArray['ONLINE_TABLE_GUESTS_ONLINE'] = defset('ONLINE_EL1') . ' ' . GUESTS_ONLINE;

	if(!isset($gen) || !is_object($gen))
	{
		$gen = e107::getDate();
	}

	$siteHistory = e107::getConfig('history')->getPref('');

	$datestamp = $gen->convert_date($siteHistory['most_online_datestamp'], "short");

	$scArray['ONLINE_TABLE_MOST_EVER_ONLINE'] = ONLINE_EL8 . ' ' . ($siteHistory['most_members_online'] + $siteHistory['most_guests_online']);
	$scArray['ONLINE_TABLE_MOST_MEMBERS_ONLINE'] = ONLINE_EL2 . ' ' . $siteHistory['most_members_online'];
	$scArray['ONLINE_TABLE_MOST_GUESTS_ONLINE'] = ONLINE_EL1 . ' ' . $siteHistory['most_guests_online'];
	$scArray['ONLINE_TABLE_DATESTAMP'] = $datestamp;

	$sql = e107::getDb();
	$total_members = $sql->createQueryBuilder()->from('user')->where('user_ban', 0)->count();

	if($total_members > 1)
	{
		$row = $sql->createQueryBuilder()
			->select('user_id', 'user_name')->from('user')
			->where('user_ban', 0)
			->orderBy('user_join', 'DESC')->setFirstResult(0)->setMaxResults(1)
			->fetchRow();

		$uparams = array('id' => $row['user_id'], 'name' => $row['user_name']);

		$scArray['ONLINE_TABLE_MEMBERS_TOTAL'] = "<br />" . ONLINE_EL5 . ": " . $total_members;
		$newest = e107::getParser()->attributeValue($row['user_name']);
		$scArray['ONLINE_TABLE_MEMBERS_NEWEST'] = "<br />" . ONLINE_EL6 . ": " . (USER ? "<a href='" . e107::getUrl()->create('user/profile/view', $uparams) . "'>" . $newest . "</a>" : $newest);
	}


	$text = '';
	if(count($listuserson))
	{
		$textstart = $tp->parseTemplate($ONLINE_TABLE_START, true, $scArray);
		$textend = $tp->parseTemplate($ONLINE_TABLE_END, true, $scArray);
		$text = $textstart . $textstring . $textend;
	}
	$text .= $tp->parseTemplate($ONLINE_TABLE_MISC, true, $scArray);

	$ns->tablerender(ONLINE_EL4, $text);

	require_once(FOOTERF);
