<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2010 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * User information
 *
 * $URL$
 * $Id$
 *
 */
//HCL define('PAGE_NAME', 'Members');

use e107\Http\Request;

require_once("class2.php");
e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_'.e_PAGE);

// Next bit is to fool PM plugin into doing things
global $user;
$user['user_id'] = USERID;

// BC for v1.x template
$bcList = array(
	'LAN_112'   => 'LAN_USER_60',// Email Address
	'LAN_138'   => 'LAN_USER_52', // Registered members
	'LAN_139'   => 'LAN_USER_57', // Order
	"LAN_142"   => "LAN_USER_58", // Member
	"LAN_145"   => "LAN_USER_59", // Joined
	"LAN_146"   => "LAN_USER_66", // Visits since...
	"LAN_147"   => "LAN_USER_67", // Chatbox posts
	"LAN_148"   => "LAN_USER_68", // Comments posted
	"LAN_149"   => "LAN_USER_69", // Forum posts
	"LAN_308"   => "LAN_USER_63", // Real Name
	"LAN_403"   => "LAN_USER_64", // Site Stats
	"LAN_404"   => "LAN_USER_65", // Last visit
	"LAN_406"   => "LAN_RATING", // Rating
	"LAN_419"   => "LAN_SHOW", // Show
	"LAN_425"   => "LAN_USER_62" // Send Private Message
);

e107::getLanguage()->bcDefs($bcList);



$full_perms = getperms("0") || check_class(varset($pref['memberlist_access'], 253));		// Controls display of info from other users
$user_list_max = 50;

if(e_AJAX_REQUEST)
{
	$q = $full_perms ? e107::getParser()->filter(Request::getStringParam($_POST, 'q')) : '';

	if($q !== '')
	{
		$l = vartrue($_POST['l']) ? intval($_POST['l']) : 10;

		//TODO FIXME Filter by userclass.  - see $frm->userlist().

		$qb = e107::getDb()->createQueryBuilder();
		$rows = $qb->select('user_id', 'user_name')->from('user')
			->where($qb->expr()->startsWith('user_name', $q))
			->andWhere('user_ban', 0)
			->orderBy('user_name', 'ASC')->setMaxResults(max(1, min($user_list_max, $l)))
			->fetchAll();

		if($rows)
		{
			$data = array();
			foreach($rows as $row)
			{
				$data[] = array(
					'value' => $row['user_id'],
					'label' => $row['user_name'],
				);
			}

			if(count($data))
			{
				$ajax = e107::getAjax();
				$ajax->response($data);
			}
		}
	}
	exit;
}


// require_once(e_CORE."shortcodes/batch/user_shortcodes.php");
require_once(e_HANDLER."form_handler.php");

if (isset($_POST['delp']))
{
	$currentUser = e107::getUser();
	$tmp = explode(".", e_QUERY);
	$photoOwner = ($tmp[0] == "self") ? $currentUser->getId() : (int) varset($tmp[1], 0);

	if ($photoOwner > 0 && ($photoOwner === $currentUser->getId() || $currentUser->checkAdminPerms('4')))
	{
		$sql->createQueryBuilder()->update('user')
			->set('user_sess', '')->where('user_id', $photoOwner)->execute();
		e107::redirect(e_SELF."?id.".$photoOwner);
		exit;
	}
}

$qs = explode(".", e_QUERY);

if (!defined("USER_WIDTH")){ define("USER_WIDTH","width:95%"); }

$USER_TEMPLATE  = e107::getCoreTemplate('user');
$USER_LIST      = varset($USER_TEMPLATE['list'], array());

$USER_FULL_TEMPLATE         = vartrue($USER_TEMPLATE['USER_FULL_TEMPLATE'], varset($USER_TEMPLATE['view'], ''));
$USER_SHORT_TEMPLATE_START  = vartrue($USER_TEMPLATE['USER_SHORT_TEMPLATE_START'], varset($USER_LIST['start'], ''));
$USER_SHORT_TEMPLATE        = vartrue($USER_TEMPLATE['USER_SHORT_TEMPLATE'], varset($USER_LIST['item'], ''));
$USER_SHORT_TEMPLATE_END    = vartrue($USER_TEMPLATE['USER_SHORT_TEMPLATE_END'], varset($USER_LIST['end'], ''));

$USER_FULL_TEMPLATE = str_replace('{USER_EMBED_USERPROFILE}','{USER_ADDONS}', $USER_FULL_TEMPLATE); // BC Fix

$user_shortcodes = e107::getScBatch('user');
$user_shortcodes->wrapper('user/view');
$user_shortcodes->legacyTemplate = array(
	'EXTENDED_CATEGORY_START'         => varset($USER_TEMPLATE['EXTENDED_CATEGORY_START'], ''),
	'EXTENDED_CATEGORY_TABLE'         => varset($USER_TEMPLATE['EXTENDED_CATEGORY_TABLE'], ''),
	'EXTENDED_CATEGORY_END'           => varset($USER_TEMPLATE['EXTENDED_CATEGORY_END'], ''),
	'USER_EMBED_USERPROFILE_TEMPLATE' => varset($USER_TEMPLATE['USER_EMBED_USERPROFILE_TEMPLATE'], '')
);


$user_frm = new form;
require_once(HEADERF);

if (isset($_POST['records']))
{
	$records = intval($_POST['records']);
	$order = ($_POST['order'] == 'ASC' ? 'ASC' : 'DESC');
	$from = max(0, intval(varset($_POST['from'], 0)));
}
else if(!e_QUERY)
{
	$records = 20;
	$from = 0;
	$order = "DESC";
}
else
{
	if ($qs[0] == "self")
	{
		$id = USERID;
	}
	else
	{
		if ($qs[0] == "id")
		{
			$id = intval($qs[1]);
		}
		else
		{
			$from = max(0, intval($qs[0]));
			$records = isset($qs[1]) ? intval($qs[1]) : 0;
			$order = (varset($qs[2]) === 'ASC' ? 'ASC' : 'DESC');
		}
	}
}
$records = (int) vartrue($records, 20);

if ($records < 1)
{
	$records = 20;
}
elseif ($records > $user_list_max)
{
	$records = $user_list_max;
}

if (isset($_POST['records']))
{
	$from -= $from % $records;
}

$self_page = isset($id) && $id > 0 && $id === e107::getUser()->getId();

if (!$full_perms && !$self_page)
{
	$ns->tablerender(LAN_ERROR, "<div style='text-align:center'>".LAN_USER_55."</div>");
	require_once(FOOTERF);
	exit;
}

if (isset($id))
{
	$user_exists = $sql->createQueryBuilder()->from('user')
		->where('user_id', (int) $id)->count();
	if($id == 0 || $user_exists == false)
	{
		$text = "<div style='text-align:center'>".LAN_USER_49." ".SITENAME."</div>";
		$ns->tablerender(LAN_ERROR, $text);
		require_once(FOOTERF);
		exit;
	}

	$loop_uid = $id;

	$ret = e107::getEvent()->trigger("showuser", $id);
	$ret2 = e107::getEvent()->trigger('user_profile_display',$id);

	if (!empty($ret) || !empty($ret2))
	{
		$text = "<div style='text-align:center'>".$ret."</div>";
		$ns->tablerender(LAN_ERROR, $text);
		require_once(FOOTERF);
		exit;
	}

	if(vartrue($pref['profile_comments']))
	{
		require_once(e_HANDLER."comment_class.php");
		$comment_edit_query = 'comment.user.'.$id;
	}

	if (isset($_POST['commentsubmit']) && $pref['profile_comments'])
	{
		$cobj = new comment;
		$cobj->enter_comment($_POST['author_name'], $_POST['comment'], 'profile', $id, null, $_POST['subject']);
	}

	if($text = renderuser($id))
	{
		$ns->tablerender(LAN_USER_50, e107::getMessage()->render(). $text, 'user');
	}
	else
	{
		$text = "<div style='text-align:center'>".LAN_USER_51."</div>";
		$ns->tablerender(LAN_ERROR,  e107::getMessage()->render().$text);
	}
	unset($text);
	require_once(FOOTERF);
	exit;
}

// $users_total = $sql->count("user","(*)", "WHERE user_ban = 0");



	// --------------------- List Users ------------------------  //TODO Put all of this into a class.

	$users_total = $sql->createQueryBuilder()->from('user')
		->where('user_ban', 0)->count();

	$qb = $sql->createQueryBuilder();
	$data = $qb->select('u.*', 'ue.*')->from('user', 'u')
		->leftJoin('user_extended', 'ue', $qb->expr()->compareColumns('u.user_id', 'ue.user_extended_id'))
		->where('u.user_ban', 0)
		->orderBy('u.user_id', $order)
		->setFirstResult((int) $from)->setMaxResults((int) $records)
		->fetchAll();

	if (!$data)

	// if (!$sql->select("user", "*", "user_ban = 0 ORDER BY user_id $order LIMIT $from,$records"))
	{
		echo "<div style='text-align:center'><b>".LAN_USER_53."</b></div>";
	}
	else
	{
		// $userList = $sql->db_getList();
		$sc = e107::getScBatch('user');
		$text = $tp->parseTemplate($USER_SHORT_TEMPLATE_START, TRUE, $sc);

		foreach ($data as $row)
		{
			$loop_uid = $row['user_id'];

		//	$text .= renderuser($row, "short");
			$sc->setVars($row);
			$sc->wrapper('user/list');

			$text .= $tp->parseTemplate($USER_SHORT_TEMPLATE, TRUE, $sc);
		}

		$text .= $tp->parseTemplate($USER_SHORT_TEMPLATE_END, TRUE, $sc);
	}

	$ns->tablerender(LAN_USER_52, $text, 'user-list');

	$listUrl = e107::getUrl()->create('user/profile/list', array('page' => '--FROM--', 'records' => $records, 'order' => $order), array('full' => 1));
	$parms = $users_total.",".$records.",".$from.",".str_replace('--FROM--', '[FROM]', $listUrl);
	echo "<div class='nextprev form-inline'>&nbsp;".$tp->parseTemplate("{NEXTPREV={$parms}}")."</div>";











function renderuser($uid, $mode = "verbose")
{
	global $pref, $sc_style, $user_shortcodes;
	global $EXTENDED_START, $EXTENDED_TABLE, $EXTENDED_END, $USER_SHORT_TEMPLATE, $USER_FULL_TEMPLATE, $USER_TEMPLATE;
	global $user;

	$tp = e107::getParser();

	if(is_array($uid))
	{
		$user = $uid;
	}
	else
	{
		if(!$user = e107::user($uid))
		{
			return FALSE;
		}
	}

	$user_shortcodes->setVars($user);
	$user_shortcodes->setScVar('userProfile', $user);

	e107::setRegistry('core/user/profile', $user);

	if($mode == 'verbose')
	{
		return $tp->parseTemplate( $USER_FULL_TEMPLATE, TRUE, $user_shortcodes);
	}
	else
	{
		return $tp->parseTemplate($USER_SHORT_TEMPLATE, TRUE, $user_shortcodes);
	}
}

require_once(FOOTERF);

