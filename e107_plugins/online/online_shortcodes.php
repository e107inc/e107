<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Online shortcodes
 *
*/
if (!defined('e107_INIT')) { exit; }


//register_shortcode('online_shortcodes', true);
// $online_shortcodes = initShortcodeClass('online_shortcodes');

e107::plugLan('online', null);

class online_shortcodes extends e_shortcode
{
	protected $e107;
	public $memberInfo = array();				// Site stats
	public $currentMember = array('oid' => '0', 'oname' => '??', 'page' => 'lost');
	public $currentUser = array();				// Information about current user (for last seen)
	public $onlineMembersList = '';
	private $extendedMode;
	public $memberTemplate = '';
	protected $gen;
	private $menuPref = array();
	
	
	public function __construct()
	{
		// Need to set initial value for $scVars. Otherwise it results warning message.
		parent::__construct();

		$this->e107 = e107::getInstance();
		$this->memberInfo = e107::getConfig('history');
		$this->gen = e107::getDateConvert();
		$this->menuPref = e107::getConfig('menu')->getPref();

		$this->extendedMode = e107::getConfig('menu')->get('online_show_memberlist_extended');

	}


	function sc_online_style($parm=null)
	{
		if($this->extendedMode)
		{
			return 'list-unstyled online-menu-extended';
		}

	}

	// Last Seen Menu
	function sc_lastseen_userlink()
	{
		$uparams = array('id' => varset($this->currentUser['user_id']), 'name' => varset($this->currentUser['user_name']));
		$link = e107::getUrl()->create('user/profile/view', $uparams);
		return "<a href='".$link."'>".e107::getParser()->attributeValue(varset($this->currentUser['user_name']))."</a>";

	// $uparams = array('id' => $this->currentUser['user_id'], 'name' => $this->currentUser['user_name']);
	//	return "<a href='".e_BASE."user.php?id.".$this->currentUser['user_id']."'>".$this->currentUser['user_name']."</a>";
	}

	function sc_lastseen_date()
	{
		if(empty($this->currentUser['user_currentvisit']))
		{
			return null;
		}

		$seen_ago = $this->gen->computeLapse($this->currentUser['user_currentvisit'], false, false, true, 'short');

		return $seen_ago;
		// return ($seen_ago ? $seen_ago : '1 '.LANDT_09).' '.LANDT_AGO;
	}


	function sc_online_tracking_disabled()
	{
		$url = e_ADMIN_ABS."users.php?mode=main&amp;action=prefs";

		$srch = array("[","]");
		$repl = array("<a href='".$url."'>", "</a>");

		$message = str_replace($srch,$repl, LAN_ONLINE_TRACKING_MESSAGE);
		return e107::getParser()->toHTML($message, true);

	}

	
	// Online Menu
	function sc_online_guests()
	{
		//var_dump($this->menuPref['online_show_guests']);

		if(!isset($this->menuPref['online_show_guests']) || !empty($this->menuPref['online_show_guests']))
		{
			return GUESTS_ONLINE;
		}




	}

	function sc_online_members()
	{
		return MEMBERS_ONLINE;
	}

	function sc_online_members_list()
	{
		if(!empty($this->menuPref['online_show_memberlist']))
		{
			return (MEMBERS_ONLINE ? MEMBER_LIST : '');
		}
	}


	function sc_online_page()
	{
		return ON_PAGE;
	}


	function sc_online_members_total()
	{
		$total_members = e107::getCache()->retrieve("online_menu_member_total", 120);
		if($total_members == false) 
		{
			$total_members = e107::getDb()->createQueryBuilder()
				->from('user')->where('user_ban', '0')->count();
			e107::getCache()->set("online_menu_member_total", $total_members);
		}
		return $total_members;
	}


	function sc_online_member_newest($parm=null)
	{

		$sql = e107::getDb();
		$ret =e107::getCache()->retrieve('online_menu_member_newest', 120);
		if($ret == false) 
		{

			$row = $sql->createQueryBuilder()
				->select('user_id', 'user_name', 'user_image')->from('user')
				->where('user_ban', '0')
				->orderBy('user_join', 'DESC')->setMaxResults(1)
				->fetchRow();
			//$ret = "<a href='".e_HTTP."user.php?id.".$row['user_id']."'>".$row['user_name']."</a>";

			if(varset($parm['type']) == 'avatar')
			{
				$this->currentMember =  array('oid'	=> $row['user_id'], 'oname'=> $row['user_name'], 'page' => null, 'pinfo' => null,'oimage' => $row['user_image']	);
				$ret =  e107::getParser()->parseTemplate($this->newestTemplate, TRUE, $this);

			}
			else
			{
				$uparams = array('id' => $row['user_id'], 'name' => $row['user_name']);
				$link = e107::getUrl()->create('user/profile/view', $uparams);
				$ret = "<a href='".$link."'>".e107::getParser()->attributeValue($row['user_name'])."</a>";
			}



			e107::getCache()->set('online_menu_member_newest', $ret);
		}




		return $ret;
	}


	function sc_online_most()
	{
		return intval($this->memberInfo->get('most_members_online') + $this->memberInfo->get('most_guests_online'));
	}


	function sc_online_most_members()
	{
		return $this->memberInfo->get('most_members_online');
	}


	function sc_online_most_guests()
	{
		return $this->memberInfo->get('most_guests_online');
	}


	function sc_online_most_datestamp($parm=null)
	{
		if(empty($parm))
		{
			$parm = 'short';
		}

		return $this->gen->convert_date($this->memberInfo->get('most_online_datestamp'), $parm);
	}



	//##### ONLINE MEMBER LIST EXTENDED 
	function sc_online_members_list_extended()
	{
		//display list of 'member viewing page'
		if($this->extendedMode == false)
		{
			return null;
		}

		$text = '';

		if (MEMBERS_ONLINE)
		{
			//	global $listuserson;

				$listuserson = e107::getOnline()->userList();

				$ret='';
				foreach($listuserson as $uinfo => $row)
				{
					if($row['user_active'] != 1)
					{
						continue;
					}

					$pinfo = $row['user_location'];
					$friendly = e_online::getFriendlyPath($pinfo);
					$inForum = e_online::isForumPath($friendly);

					$online_location_page = str_replace('.php', '', (string) substr(strrchr($pinfo, '/'), 1));
					if ($pinfo == 'log.php' || $pinfo == 'error.php')
					{
						$pinfo = 'news.php';
						$online_location_page = 'news';
					}
					elseif ($online_location_page == 'request.php')
					{
						$pinfo = 'download.php';
						$online_location_page = 'download';
					}
					elseif ($friendly !== '' && !$inForum)
					{
						$online_location_page = '';
					}
					elseif (strpos($online_location_page, 'forum') !== false || $inForum)
					{
						$pinfo = e_PLUGIN.'forum/forum.php';
						$online_location_page = 'forum';
					}
					elseif (strpos($online_location_page, 'content') !== false)
					{
						$pinfo = 'content.php';
						$online_location_page = 'content';
					}
					elseif (strpos($online_location_page, 'comment') !== false)
					{
						$pinfo = 'comment.php';
						$online_location_page = 'comment';
					}

				//	list($oid, $oname) = explode('.', $uinfo, 2);

					$data = array(
						'oid' 	=> $row['user_id'],
						'oname' =>$row['user_name'],
						'page' 	=> $online_location_page,
						'pinfo' => $pinfo,
						'oimage' => $row['user_image']
					);

					$this->currentMember = $data;
					$text .= e107::getParser()->parseTemplate($this->memberTemplate, true, $this);

				}

			}


		return $text;

	}

	function sc_online_members_registered()
	{
		return e107::getDb()->createQueryBuilder()
			->from('user')->where('user_ban', 0)->count();

	}



	function sc_online_member_image($parm=null)
	{
		if(is_string($parm))
		{
			$parm= array('type'=> $parm);
		}

		if(isset($parm['type']) && ($parm['type'] === 'avatar'))
		{
			$userData = array(
				'user_image' => varset($this->currentMember['oimage']),
				'user_name'	=> varset($this->currentMember['oname'])
			);

			return e107::getParser()->toAvatar($userData, $parm);

		}
		
		return "<img src='".e_IMAGE_ABS."admin_images/users_16.png' alt='' style='vertical-align:middle' />";
	}


	function sc_online_member_user()
	{
		//return "<a href='".e_HTTP."user.php?id.{$this->currentMember['oid']}'>{$this->currentMember['oname']}</a>";



		$uparams = array('id' => $this->currentMember['oid'], 'name' => $this->currentMember['oname']);
		$link = e107::getUrl()->create('user/profile/view', $uparams);



		return "<a href='".$link."'>".e107::getParser()->attributeValue($this->currentMember['oname'])."</a>";
	}


	function sc_online_member_page()
	{
		$currentMember = $this->currentMember;
		if(empty($currentMember['page']))
		{
			return null;
		}

		$ADMIN_DIRECTORY = e107::getFolder('admin');
		$pinfo = (isset($currentMember['pinfo'])) ? $currentMember['pinfo'] : '';
		$page = htmlspecialchars($currentMember['page'], ENT_QUOTES, 'UTF-8');

		return strpos($pinfo, $ADMIN_DIRECTORY) === false ?
			"<a href='".e107::getParser()->toUrlAttribute($pinfo)."'>".$page."</a>" :
			$page;
	}
}

