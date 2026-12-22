<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Forum e_list Handler
 *
*/
if(!defined('e107_INIT'))
{
	exit;
}


//TODO: Investigate queries - needs some more sorting
class list_forum
{
	public $parent;

	function __construct($parent)
	{

		$this->parent = $parent;
	}

	function getListData()
	{
		$list_data = array();
		$list_caption = $this->parent->settings['caption'];
		$list_display = ($this->parent->settings['open'] ? "" : "none");

		$bullet = $this->parent->getBullet($this->parent->settings['icon']);

		require_once(e_PLUGIN.'forum/forum_class.php');
		$visible = e107forum::threadVisibleSql('t');

		if($this->parent->mode == 'new_page' || $this->parent->mode == 'new_menu')
		{    // New posts since last visit, up to limit
			$lvisit = $this->parent->getlvisit();
			$qry = "
			SELECT t.thread_name AS parent_name, t.thread_id as parent_id,
			f.forum_id, f.forum_name, f.forum_class, f.forum_sef,
			u.user_name, lp.user_name AS lp_name, 
			t.thread_id, t.thread_views, t.thread_name, t.thread_datestamp, t.thread_user, t.thread_user_anon,
			tp.post_thread, tp.post_user, t.thread_lastpost, t.thread_lastuser, t.thread_total_replies
			FROM #forum_thread AS t
			LEFT JOIN #forum_post AS tp ON t.thread_id = tp.post_thread
			LEFT JOIN #forum AS f ON f.forum_id = t.thread_forum_id
			LEFT JOIN #user AS u ON tp.post_user = u.user_id
			LEFT JOIN #user AS lp ON t.thread_lastuser = lp.user_id
			WHERE " . $visible . "
			AND t.thread_lastpost > {$lvisit}
			ORDER BY tp.post_datestamp DESC LIMIT 0," . intval($this->parent->settings['amount']);

		}
		else
		{    // Most recently updated threads up to limit
			$qry = "
			SELECT t.thread_id, t.thread_name AS parent_name, t.thread_datestamp, t.thread_user, t.thread_user_anon, t.thread_views, t.thread_lastpost,
			t.thread_lastuser, t.thread_total_replies, f.forum_id, f.forum_name, f.forum_class, f.forum_sef, u.user_name, lp.user_name AS lp_name
			FROM #forum_thread AS t
			LEFT JOIN #forum AS f ON f.forum_id = t.thread_forum_id
			LEFT JOIN #user AS u ON t.thread_user = u.user_id
			LEFT JOIN #user AS lp ON t.thread_lastuser = lp.user_id
			WHERE " . $visible . "
			ORDER BY t.thread_lastpost DESC LIMIT 0," . intval($this->parent->settings['amount']);
		}


		if(!$results = $this->parent->e107->sql->gen($qry))
		{
			$list_data = LIST_FORUM_2;
		}
		else
		{
			$forumArray = $this->parent->e107->sql->db_getList();
			$path = e_PLUGIN . "forum/";

			foreach($forumArray as $row)
			{
				$record = array();

				$r_datestamp = e107::getDate()->convert_date($row['thread_lastpost'], "short");

				if($row['thread_total_replies'])
				{
					$LASTPOST = "";
					if($row['lp_name'])
					{
						//$LASTPOST = "<a href='".e_HTTP."user.php ?id.{$thread_lastuser}'>$lp_name</a>";
						$uparams = array('id' => $row['thread_lastuser'], 'name' => $row['lp_name']);
						$link = e107::getUrl()->create('user/profile/view', $uparams);
						$LASTPOST = "<a href='" . $link . "'>" . e107::getParser()->attributeValue($row['lp_name']) . "</a>";
					}
					else
					{
						if($row['thread_lastuser'][0] == "0")
						{
							$LASTPOST = (string) substr($row['thread_lastuser'], 2);
						}
						//else
						//	{
						//$LASTPOST = NFPM_L16;
						//	}
					}

					$LASTPOST .= " " . LIST_FORUM_6 . " <span class='smalltext'>$r_datestamp</span>";
				}
				else
				{
					$LASTPOST = " - ";
					$LASTPOSTDATE = '';
				}

				if(empty($row['parent_name']))
				{
					$row['parent_name'] = $row['thread_name'];
				}

				$rowheading = e107::getParser()->attributeValue($this->parent->parse_heading($row['parent_name']));
				$record['heading'] = '<a href="' . e107::url('forum', 'topic', array('thread_id' => $row['thread_id'], 'thread_sef' => eHelper::title2sef($row['parent_name']), 'forum_sef' => $row['forum_sef'])) . '">' . $rowheading . '</a>';

				if(empty($row['thread_user_anon']))
				{
					$uparams = array('id' => $row['thread_user'], 'name' => $row['user_name']);
					$author = "<a href='" . e107::getUrl()->create('user/profile/view', $uparams) . "'>" . e107::getParser()->attributeValue($row['user_name']) . "</a>";
				}
				else
				{
					$author = e107::getParser()->attributeValue($row['thread_user_anon']);
				}

				$record['author'] = ($this->parent->settings['author'] ? $author : "");
				//$record['category'] = ($this->parent->settings['category'] ? "<a href='".$path."forum_viewforum.php?$forum_id'>$forum_name</a>" : "");
				$record['category'] = ($this->parent->settings['category'] ? '<a href="' . e107::url('forum', 'forum', array('forum_id' => $row['forum_id'], 'forum_sef' => $row['forum_sef'])) . '">' . e107::getParser()->storedHtmlWithoutScript($row['forum_name'], false) . '</a>' : "");
				$record['date'] = ($this->parent->settings['date'] ? $this->parent->getListDate($row['thread_datestamp']) : "");
				$record['icon'] = $bullet;
				$VIEWS = $row['thread_views'];
				$REPLIES = $row['thread_total_replies'];

				if($row['thread_total_replies'])
				{
					$record['info'] = "[ " . LIST_FORUM_3 . " " . $VIEWS . ", " . LIST_FORUM_4 . " " . $REPLIES . ", " . LIST_FORUM_5 . " " . $LASTPOST . " ]";
				}
				else
				{
					$record['info'] = "[ " . LIST_FORUM_3 . " " . intval($row['thread_views']) . " ]";
				}

				$list_data[] = $record;
			}
		}

		//return array with 'records', (global)'caption', 'display'
		return array(
			'records' => $list_data,
			'caption' => $list_caption,
			'display' => $list_display
		);
	}
}

