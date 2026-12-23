<?php
/*
 * e107 website system
 *
 * Copyright (C) 2002-2010 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Comment handler class - This class handles all comment-related functions.
 *
 */

use e107\Http\Request;

if (!defined('e107_INIT'))
{
	exit;
}

e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE."/lan_comment.php");
global $comment_shortcodes;
require_once (e_CORE."shortcodes/batch/comment_shortcodes.php");


/**
 *
 */
class comment
{
	public $known_types = array(
			0	=> "news",
			1	=> 'content',
			2	=> 'download',
			3	=> 'faq',
			4	=> 'poll',
			5	=> 'docs',
			6	=> 'bugtrack'
	);

	private $template;

	private $totalComments = 0;

	private $moderator = false;

	private $commentsPerPage = 5;

	private $table = null;

	private $engine;

	private $nestedComments = array();

	private $withheldShown = false;

	function __construct()
	{

		if(getperms('B') && e107::getUser()->checkLanguageAdminPerms(e_LANGUAGE)) // moderator perms. 
		{
			$this->moderator = true;	
		}

		$this->engine = e107::pref('core', 'comments_engine', 'e107');




		//TODO - add a pref for comments per page. 
		// $this->commentsPerPage = pref; 

		global $COMMENTSTYLE;

		if (empty($COMMENTSTYLE) || !deftrue('THEME_LEGACY')) // v2.x
		{		
			//require(e107::coreTemplatePath('comment'));	 // using require_once() could cause an empty template if the template is already loaded, for example, by the comment-menu al
			$COMMENT_TEMPLATE = e107::getCoreTemplate('comment');
		}
		elseif(!vartrue($COMMENT_TEMPLATE)) // BC template. 
		{
			global $sc_style;
			/*
			$COMMENTSTYLE = "
				<table class='fborder' style='".USER_WIDTH."'>
				<tr>
					<td colspan='2' class='forumheader'>
						{SUBJECT} {USERNAME} {TIMEDATE} {REPLY} {COMMENTEDIT}
					</td>
				</tr>
				<tr>
					<td style='width:30%; vertical-align:top;'>
						{AVATAR}<span class='smalltext'>{COMMENTS}{JOINED}</span>
					</td>
					<td style='width:70%; vertical-align:top;'>
						{COMMENT}
						{RATING}
						{IPADDRESS}
						{LEVEL}
						{LOCATION}
						{SIGNATURE}
					</td>
				</tr>
				</table>
				<br />";
			*/	

			$COMMENT_TEMPLATE['ITEM'] 		= $COMMENTSTYLE;	

			$COMMENT_TEMPLATE['LAYOUT'] 	= "{COMMENTS}{COMMENTFORM}{MODERATE}{COMMENTNAV}";
			$COMMENT_TEMPLATE['FORM']			= "<table style='width:100%'>
													{SUBJECT_INPUT}
													{AUTHOR_INPUT}
													{RATE_INPUT}
													{COMMENT_INPUT}
													{COMMENT_BUTTON}
												</table>";

			$sc_style['SUBJECT_INPUT']['pre']		= "<tr><td style='width:20%'>".COMLAN_324."</td><td style='width:80%'>";
			$sc_style['SUBJECT_INPUT']['post']		= "</td></tr>";

			$sc_style['AUTHOR_INPUT']['pre']		= "<tr><td style='width:20%; vertical-align:top;'>".COMLAN_16."</td><td style='width:80%'>";
			$sc_style['AUTHOR_INPUT']['post']		= "</td></tr>";

			$sc_style['RATE_INPUT']['pre']			= "<tr><td style='width:20%; vertical-align:top;'>".LAN_RATING.":</td><td style='width:80%;'>";
			$sc_style['RATE_INPUT']['post']			= "</td></tr>";

			$sc_style['COMMENT_INPUT']['pre']		= "<tr><td style='width:20%; vertical-align:top;'>".COMLAN_8.":</td><td id='commentform' style='width:80%;'>";
			$sc_style['COMMENT_INPUT']['post']		= "</td></tr>";

			$sc_style['COMMENT_BUTTON']['pre']		= "<tr style='vertical-align:top'><td style='width:20%; vertical-align:top;'>&nbsp;</td><td id='commentformbutton' style='width:80%;'>";
			$sc_style['COMMENT_BUTTON']['post']		= "</td></tr>";

		}	

		$this->template = array_change_key_case($COMMENT_TEMPLATE);


	}


	/**
	 * @param $id
	 * @return string|void|null
	 */
	function replyComment($id) // Ajax Reply.
	{
		if($this->engine != 'e107')
		{
			return null;
		}

		$sql = e107::getDb();
		if($sql->select("comments","*","comment_id= ".intval($id)." AND comment_blocked = 0 LIMIT 1"))
		{
			$row = $sql->fetch();
			// [comment_id] =&gt; 65

			if($this->canReadComments($row['comment_type'], $row['comment_item_id']))
			{
				return $this->form_comment('reply', $row['comment_type'], $row['comment_item_id'], $row['comment_subject'], false, true,false,false,(int) $id);
			}

		}			
	}



	/**
	 * Display the comment editing form
	 *
	 * @param string $action
	 * @param string $table
	 * @param int $id
	 * @param string $subject
	 * @param mixed $content_type
	 * @param bool $return
	 * @param bool $rating
	 * @return string
	 */
	function form_comment($action, $table, $id, $subject, $content_type, $return = FALSE, $rating = FALSE, $tablerender = TRUE,$pid = false)
	{
		//rating	: boolean, to show rating system in comment

		$pref	= e107::getPref();
		$sql	= e107::getDb();
		$tp	= e107::getParser();

		if(!empty($pref['comments_disabled']) || $this->engine != 'e107')
		{
			return null;
		}

		if ($user_func = e107::getOverride()->check($this,'form_comment'))
		{
			return call_user_func($user_func, array('action'=>$action, 'table'=>$table, 'id'=>$id, 'subject'=>$subject, 'content_type'=>$content_type, 'return'=>$return, 'rating'=>$rating, 'tablerender'=>$tablerender, 'pid'=>$pid));
		}

	// 	require_once(e_HANDLER."ren_help.php");


		if ($this->getCommentPermissions() == 'rw')
		{
			$itemid = $id;

			if ($action == "reply" && strpos($subject, "Re: ") !== 0)
			{
				$subject = COMLAN_325.' '.$subject;
			}
			//FIXME - e_REQUEST_URI?
			//e_SELF."?".e_QUERY

			if (vartrue($_GET['comment']) == 'edit')
			{
				$eaction = 'edit';
				$id = $_GET['comment_id'];
			}
			elseif (strpos(e_QUERY, 'edit.') !== FALSE)
			{
				$eaction = 'edit';
				$tmp = explode(".", e_QUERY);
				$count = 0;

				foreach ($tmp as $t)
				{
					if ($t == "edit")
					{
						$id = $tmp[($count + 1)];
						break;
					}
					$count++;
				}
			}
			if (isset($eaction) && $eaction == "edit")
			{ // Get existing comment
				$id = intval($id);
				$sql->select("comments", "*", "comment_id='{$id}' ");
				$ecom = $sql->fetch();
				if (isset($ecom['comment_author']))
				{ // Old comment DB format
					list($prid, $pname) = explode(".", $ecom['comment_author'], 2);
				}
				else
				{
					$prid = $ecom['comment_author_id'];
					$pname = $ecom['comment_author_name'];
				}
				if ($prid != USERID || !USER || $this->isPending($ecom))
				{ // Editing not allowed
					echo "<div style='text-align: center;'>".COMLAN_329."</div>";
					require_once(FOOTERF);
					exit;
				}
				$caption = COMLAN_318;
				$comval = $tp->toForm($ecom['comment_comment']);
				$comval = preg_replace("#\[ ".COMLAN_319.".*\]#si", "", $comval);
			}
			else
			{ // New comment - blank form
				$caption = COMLAN_9;
				$comval = "";
			}

			//add the rating select box/result ?
			/*
			$rate = "";
			if ($rating == TRUE && !(ANON == TRUE && USER == FALSE))
			{
				global $rater;
				require_once(e_HANDLER."rate_class.php");
				if (!is_object($rater))
				{
					$rater = new rater;
				}
				$rate = $rater->composerating($table, $itemid, $enter = TRUE, USERID, TRUE);


			} //end rating area
			*/

			// -------------------------------------------------------------

			$indent = ($action == 'reply') ? " class='media offset-md-1 col-md-offset-1 offset1' " : " class='media' ";
			$formid = ($action == 'reply') ? "e-comment-form-reply" : "e-comment-form";

			$text = "\n<div{$indent}>\n".e107::getMessage()->render('postcomment', true, false);//temporary here

		//	$text .= "Indent = ".$indent;
			$text .= "<form id='{$formid}' method='post' action='".str_replace('http:', '', e_REQUEST_URI)."'  >";

			$data = array(
				'action'	=> $action,
				'subject' 	=> $subject,
				'table'		=> $table,
				'comval'	=> strip_tags(trim($comval)),
				'itemid'	=> $itemid,
				'pid'		=> $pid,
				'eaction'	=> varset($eaction),
				'rate'		=> $rating
			);

			$sc = e107::getScBatch('comment');
			$sc->setVars($data);
			$sc->setMode('edit');
			$sc->wrapper('comment/form');

			$text .= $tp->parseTemplate($this->template['form'], true, $sc);

			$text .= "\n<div>\n"; // All Hidden Elements. 

			$text .= (varset($action) == "reply" && $pid ? "<input type='hidden' name='pid' value='{$pid}' />" : '');
			$text .=(isset($eaction) && $eaction == "edit" ? "<input type='hidden' name='editpid' value='{$id}' />" : "");
			$text .=(isset($content_type) && $content_type ? "<input type='hidden' name='content_type' value='{$content_type}' />" : '');
		//	$text .= (!$pref['nested_comments']) ? "<input type='hidden' name='subject' value='".$tp->toForm($subject)."'  />\n" : "";

			$text .= "
			<input type='hidden' name='subject' value='".str_replace("'", '&#039;', (string) e107::getForm()->plainTextValue($subject, true))."'  />
			<input type='hidden' name='e-token' value='".defset('e_TOKEN')."' />
			<input type='hidden' name='table' value='".$table."' />
			<input type='hidden' name='itemid' value='".$itemid."' />

			</div>
			</form>\n";

			$text .= "</div>";

			if ($tablerender)
			{
				$text = e107::getRender()->tablerender($caption, $text, '', TRUE);
			}
		}
		else
		{ // Comment entry not allowed - point to signup link
			$userReg = intval(e107::pref('core','user_reg'));
			$socialLogin = e107::getUserProvider()->isSocialLoginEnabled();

			$text = "<div class='comments-form-login'>";

			$srch = array("[","]");

			if(!empty($userReg) || !empty($socialLogin))
			{

				$COMLAN_500 = COMLAN_500; // Please [sign in] to leave a comment.

				$repl = array("<a href='".e_LOGIN."'>","</a>");

				$text .= "<div>".str_replace($srch,$repl,$COMLAN_500)."</div>";


				if(!empty($socialLogin))
				{
					$text .= $tp->parseTemplate("{SOCIAL_LOGIN}");
				//	$text .= "<br />";
				}
			}

			if($userReg === 1)
			{
				$COMLAN_501 = COMLAN_501; // If you are not yet registered, you may [click here to register].

				$repl = array("<a href='".e_SIGNUP."'>","</a>");

				$text .= "<div>".str_replace($srch,$repl,$COMLAN_501)."</div>";
			}

			$text .= "</div>";


		//	$text = "<br /><div style='text-align:center'><b>".COMLAN_6." <a href='".e_SIGNUP."'>".COMLAN_321."</a> ".COMLAN_322."</b></div>";
		}


		if ($return)
		{
			return $text;
		}
		else
		{
			echo $text;
		}
	}

	/**
	 * Check if comment is pending approval, and kept from this visitor; one let through is noted for {@see comment::canCachePage()}.
	 * @param array - a row from the comments table. 
	 * @return boolean True/False
	 */
	private function isPending($row)
	{
		if($row['comment_blocked'] <= 0)
		{
			return false;
		}

		if(($row['comment_author_id'] != USERID || ($row['comment_author_id']==0 && !in_array((int) $row['comment_id'], $this->enteredAsGuest(), true))) && $this->moderator == false)
		{
			$this->totalComments = $this->totalComments - 1;
			return true;
		}

		$this->withheldShown = true;

		return false;		
	}

	/**
	 * Call once the comments are drawn and before the page goes into the content cache.
	 *
	 * @return bool false when this instance showed the visitor a comment, or an author's location, kept from others in their classes, true otherwise
	 */
	public function canCachePage()
	{
		return !$this->withheldShown;
	}


	/**
	 * The ids of the comments this session entered without an account, $id added first when given.
	 *
	 * @param int|null $id
	 * @return int[]
	 */
	private function enteredAsGuest($id = null)
	{
		$session = e107::getSession();
		$entered = (array) $session->get('comment-entered');

		if ($id !== null)
		{
			$entered[] = (int) $id;
			$session->set('comment-entered', $entered);
		}

		return $entered;
	}



	/**
	 * Render a single comment and any nested comments it may have. 
	 *
	 * @param array $row
	 * @param string $table
	 * @param string $action
	 * @param integer $id
	 * @param integer $width
	 * @param string $subject
	 * @param integer $addrating
	 * @return string|null html
	 */
	function render_comment($row, $table, $action, $id, $width=0, $subject='', $addrating = FALSE)
	{

		if($this->engine != 'e107')
		{
			return null;
		}

		if ($user_func = e107::getOverride()->check($this,'render_comment'))
		{
			return call_user_func($user_func, array('row'=>$row, 'table'=>$table, 'action'=>$action, 'id'=>$id, 'width'=>$width, 'subject'=>$subject, 'addrating'=>$addrating));
		}

		//addrating	: boolean, to show rating system in rendered comment
		global $sc_style, $gen;

		$tp 	= e107::getParser();
		$sql 	= e107::getDb();
		$pref 	= e107::getPref();

		if (!empty($pref['comments_disabled']))
		{
			return null;
		}

		global $NEWIMAGE, $USERNAME, $RATING, $datestamp;
		global $thisaction,$thistable,$thisid,$e107;

		$comrow 		= $row;			
		$thistable 		= $table;
		$thisid 		= $id;
		$thisaction 	= $action;

		//FIXME - new level handler, currently commented to avoid parse errors
		//require_once (e_HANDLER."level_handler.php");

		if (!defined("IMAGE_nonew_comments"))
		{
			define("IMAGE_nonew_comments", (file_exists(THEME."images/nonew_comments.png") ? "<img src='".THEME_ABS."images/nonew_comments.png' alt=''  /> " : "<img src='".e_IMAGE_ABS."generic/nonew_comments.png' alt=''  />"));
		}
		if (!defined("IMAGE_new_comments"))
		{
			define("IMAGE_new_comments", (file_exists(THEME."images/new_comments.png") ? "<img src='".THEME_ABS."images/new_comments.png' alt=''  /> " : "<img src='".e_IMAGE_ABS."generic/new_comments.png' alt=''  /> "));
		}

//		$ns = new e107table;

		if (!$gen || !is_object($gen))
		{
			$gen = new convert;
		}	

		$row['rating_enabled'] = true; // Toggles rating shortcode. //TODO add pref

		$comment_shortcodes = e107::getScBatch('comment');
		$comment_shortcodes->setVars($row);
		$comment_shortcodes->wrapper('comment/item');

		$fields = e107::getUserExt();
		if(!empty($row['user_location']) && $fields->isKeptPrivate('user_location', $row) && $fields->isVisibleToViewer('user_location', $row))
		{
			$this->withheldShown = true;
		}


		$COMMENT_TEMPLATE 					= $this->template; 

	//	$COMMENT_TEMPLATE['ITEM_START'] 	= "\n\n<div id='{COMMENT_ITEMID}' class='comment-box clearfix'>\n";
	//	$COMMENT_TEMPLATE['ITEM_END']		= "\n</div><div class='clear_b'><!-- --></div>\n";

		//XXX Do NOT add to template - too important to allow for modification. 
		$COMMENT_TEMPLATE['item_start'] 	= "\n\n<li id='{COMMENT_ITEMID}' class='media comment-box d-flex clearfix'>\n";
		$COMMENT_TEMPLATE['item_end']		= "\n</li>\n";

		if(defset('BOOTSTRAP') === 2 || defset('BOOTSTRAP') === true) // Convert Bootstrap3 to Bootstrap 2 when detected. 
		{
			$COMMENT_TEMPLATE['item'] = str_replace("row", "row-fluid", $COMMENT_TEMPLATE['item']);
		}


		e107::getParser()->setThumbSize(100,100); // BC FIx.  Set a default image size, in case the template doesn't have one.

		if (!empty($pref['nested_comments']))
		{
		//	$width2 = 100 - $width;
		//	$total_width = "95%";
			if ($width)
			{
				$renderstyle = $COMMENT_TEMPLATE['item_start'];
				$renderstyle .= "<div class='row media offset".$width." col-md-".(12 - (int) $width)." offset-md-".$width." col-md-offset-".$width."' >".$COMMENT_TEMPLATE['item']."</div>";
				$renderstyle .= $COMMENT_TEMPLATE['item_end'];					
			}
			else
			{

				$renderstyle = $COMMENT_TEMPLATE['item_start'].$COMMENT_TEMPLATE['item'].$COMMENT_TEMPLATE['item_end'];

			}
			if ($pref['comments_icon'])
			{
				if (defined('USERLV') && $comrow['comment_datestamp'] > USERLV)
				{
					$NEWIMAGE = IMAGE_new_comments;
				}
				else
				{
					$NEWIMAGE = IMAGE_nonew_comments;
				}
			}
			else
			{
				$NEWIMAGE = "";
			}
		}
		else
		{
			$renderstyle = $COMMENT_TEMPLATE['item'];
		}
		$highlight_search = FALSE;


		if (isset($_POST['highlight_search']))
		{
			$highlight_search = TRUE;
		}

		if (!defined("IMAGE_rank_main_admin_image"))
		{
			define("IMAGE_rank_main_admin_image", (isset($pref['rank_main_admin_image']) && $pref['rank_main_admin_image'] && file_exists(THEME."forum/".$pref['rank_main_admin_image']) ? "<img src='".THEME_ABS."forum/".$pref['rank_main_admin_image']."' alt='' />" : "<img src='".e_PLUGIN_ABS."forum/images/lite/main_admin.png' alt='' />"));
		}
		if (!defined("IMAGE_rank_moderator_image"))
		{
			define("IMAGE_rank_moderator_image", (isset($pref['rank_moderator_image']) && $pref['rank_moderator_image'] && file_exists(THEME."forum/".$pref['rank_moderator_image']) ? "<img src='".THEME_ABS."forum/".$pref['rank_moderator_image']."' alt='' />" : "<img src='".e_PLUGIN_ABS."forum/images/lite/admin.png' alt='' />"));
		}
		if (!defined("IMAGE_rank_admin_image"))
		{
			define("IMAGE_rank_admin_image", (isset($pref['rank_admin_image']) && $pref['rank_admin_image'] && file_exists(THEME."forum/".$pref['rank_admin_image']) ? "<img src='".THEME_ABS."forum/".$pref['rank_admin_image']."' alt='' />" : "<img src='".e_PLUGIN_ABS."forum/images/lite/admin.png' alt='' />"));
		}

	//	$RATING = ($addrating == TRUE && $comrow['user_id'] ? $rater->composerating($thistable, $thisid, FALSE, $comrow['user_id']) : "");



		$text = $tp->parseTemplate($renderstyle, TRUE, $comment_shortcodes);

		if ($action == "comment" && !empty($pref['nested_comments']))
		{
			$type = $this->getCommentType($thistable);

			if ($nested = $this->getNested($comrow['comment_id'], $type))
			{
				foreach ($nested as $row1)
				{
					$text .= $this->render_comment($row1, $table, $action, $id, $width + 1, $subject, $addrating);
				}

				$this->totalComments += count($nested);
			}


		} // End (nested comment handling)

		return $text;
	}


	/**
	 * @param $id - comment_id to delete
	 * @param string $table - comment belongs to this table eg. 'news'
	 * @param string $itemid - corresponding item from the table. eg. news_id
	 * @return int|null
	 */
	function deleteComment($id, $table='', $itemid='') // delete a single comment by comment id.
	{

		if($this->engine != 'e107')
		{
			return null;
		}

		if(!$this->moderator)
		{
			return null;
		}

		$table = e107::getParser()->filter($table,'w');

		$status = e107::getDb()->update("comments","comment_blocked=1 WHERE comment_id = ".intval($id)."");

		$data = array('comment_id'=>intval($id), 'comment_type'=>$table, 'comment_item_id'=> intval($itemid));
		e107::getEvent()->trigger('user_comment_deleted', $data);


		return $status;
	}

	/**
	 * @param $id
	 * @return int|void
	 */
	function approveComment($id) // appropve a single comment by comment id.
	{
		if(!$this->moderator)
		{
			return;	
		}

		return e107::getDb()->update("comments","comment_blocked=0 WHERE comment_id = ".intval($id)."");
	}


	/**
	 * Rewrite the text of one comment, restricted to the rows this caller may
	 * rewrite. Deciding and writing are one call so that no route can reach the
	 * update without the rule having been applied: updateComment() serves
	 * comment.php's AJAX endpoint, and enter_comment() carries an update of its
	 * own for the editsubmit route that predates it.
	 *
	 * A moderator holds 'B', the permission deleteComment() and approveComment()
	 * ask for and the one the admin comment manager rewrites comment text under.
	 * Anybody else edits their own comment, while the site allows comment
	 * editing and while no moderator has locked or blocked that comment, the rule
	 * {@see comment_shortcodes::sc_comment_edit()} renders the control by. Where
	 * the site approves their comments first, the rewritten one waits for approval
	 * again.
	 *
	 * USERID is 0 for a caller with no account and an anonymous comment stores
	 * comment_author_id 0, so an author predicate on its own would match every
	 * anonymous comment on the site.
	 *
	 * @param int $id
	 * @param string $comment text already escaped for storage by the caller,
	 *                        which is the convention both routes followed
	 * @return bool true when a row was rewritten
	 */
	private function updateCommentText($id, $comment)
	{
		$set = "comment_comment='".$comment."'";
		$where = 'comment_id = '.(int) $id;

		if(!$this->moderator)
		{
			if(!USERID || !e107::getPref('allowCommentEdit'))
			{
				return false;
			}

			$where .= ' AND comment_author_id = '.(int) USERID.' AND comment_lock < 1 AND comment_blocked != 1';

			if($this->moderateComment(e107::getPref('comments_moderate')))
			{
				$set .= ', comment_blocked=2';
			}
		}

		return (bool) e107::getDb()->update('comments', $set.' WHERE '.$where);
	}

	/**
	 * @param $id
	 * @param $comment
	 * @return string|void|null
	 */
	function updateComment($id, $comment)
	{
		if($this->engine != 'e107')
		{
			return null;
		}

		$tp = e107::getParser();

	//	if(THEME_LEGACY !== true) // old themes might still use bbcodes.
		{
			$comment = $tp->toText($comment);
		}

		$comment = trim($comment);

		if(!$this->updateCommentText($id, $tp->toDB($comment)))
		{
			return "Update Failed"; // trigger ajax error message. 
		}		
	}


	/**
	 * @param $var
	 * @return bool
	 */
	function moderateComment($var)
	{	
		if ($var == e_UC_MEMBER) // different behavior to check_class();
		{
			return (USER == true && ADMIN == false);
		}

		return check_class($var);
	}






	/**
	 * Whether the visitor may read the comments on an item, asked as the item's own page asks before it shows them.
	 *
	 * @param string|int $table comment type, or the core table name it maps to
	 * @param int        $id    id of the item in that table
	 * @return bool false for a comment type core does not model
	 */
	public function canReadComments($table, $id)
	{
		$sql = e107::getDb();
		$id = (int) $id;
		$type = $this->getCommentType($table);

		switch ($this->getTable(is_numeric($type) ? (int) $type : $type))
		{
			case 'news':
				return (bool) $sql->select('news', 'news_id', "`news_id` = ".$id
					." AND ".e_news_item::visibleToClasses(USERCLASS_LIST, '')
					." AND `news_allow_comments` = 0");

			case 'download':
				$classes = implode(',', array_map('intval', explode(',', USERCLASS_LIST)));
				return e107::isInstalled('download') && (bool) $sql->gen("SELECT d.download_id FROM #download AS d
					INNER JOIN #download_category AS dc ON d.download_category = dc.download_category_id
					WHERE d.download_id = ".$id."
					AND dc.download_category_class IN (".$classes.")
					AND d.download_visible IN (".$classes.")
					AND d.download_active > 0
					AND d.download_comment > 0");

			case 'poll':
				return e107::isInstalled('poll')
					&& (bool) $sql->select('polls', 'poll_id', "`poll_id` = ".$id." AND `poll_type` = 1");

			case 'page':
				if (!$sql->select('page', 'page_class, page_password', "`page_id` = ".$id." AND `page_comment_flag` > 0"))
				{
					return false;
				}
				$page = $sql->fetch();
				return check_class($page['page_class']) && $this->pageUnlocked($id, $page['page_password']);

			case 'user':
			case 'profile':
				$user = e107::getUser();
				return !empty(e107::pref('core', 'profile_comments'))
					&& ($user->getId() === $id || $user->checkClass(e107::pref('core', 'memberlist_access', 253)))
					&& (bool) $sql->select('user', 'user_id', "`user_id` = ".$id);
		}

		return false;
	}

	/**
	 * Whether a page's password, if it has one, has been given, as page.php records it in a cookie.
	 *
	 * @param int    $id
	 * @param string $password page_password
	 * @return bool
	 */
	private function pageUnlocked($id, $password)
	{
		if (empty($password))
		{
			return true;
		}

		$cookie = e_COOKIE.'_page_'.$id;

		return hash_equals(md5($password.e107::getUser()->getId()), Request::getStringParam($_COOKIE, $cookie));
	}

	/**
	 * Whether the item accepts comments; a comment type core models no switch for passes.
	 *
	 * @param string|int $table comment type, or the core table name it maps to
	 * @param int        $id    id of the item in that table
	 * @return bool
	 */
	private function itemAcceptsComments($table, $id)
	{
		$sql = e107::getDb();
		$id = (int) $id;
		$type = $this->getCommentType($table);
		$table = $this->getTable(is_numeric($type) ? (int) $type : $type);

		switch ($table)
		{
			case 'news':
				return (bool) $sql->select('news', 'news_id', "`news_id` = ".$id." AND `news_allow_comments` = 0");

			case 'poll':
				return (bool) $sql->select('polls', 'poll_id', "`poll_id` = ".$id." AND `poll_comment` = 1");

			case 'page':
				return (bool) $sql->select('page', 'page_id', "`page_id` = ".$id." AND `page_comment_flag` = 1");

			case 'download':
				return (bool) $sql->select('download', 'download_id', "`download_id` = ".$id." AND `download_comment` = 1");

			case 'user':
			case 'profile':
				return !empty(e107::pref('core', 'profile_comments'))
					&& (bool) $sql->select('user', 'user_id', "`user_id` = ".$id);
		}

		return true;
	}

	/**
	 * Add a comment to an item
	 * e-token POST value should be always valid when using this method.
	 *
	 * @param string|array $data - $author_name or array of all values.
	 * @param unknown_type $comment
	 * @param unknown_type $table
	 * @param integer $id - reference of item in source table to which comment is linked
	 * @param unknown_type $pid - parent comment id when it's a reply to a specific comment. t
	 * @param unknown_type $subject
	 * @param unknown_type $rateindex
	 */


	function enter_comment($data, $comment='', $table='', $id='', $pid='', $subject='', $rateindex = FALSE)
	{
		//rateindex	: the posted value from the rateselect box (without the urljump) (see function rateselect())
		if($this->engine != 'e107')
		{
			return;
		}


		if(is_array($data))
		{
			$table 				= $data['comment_type'];
			$id					= intval($data['comment_item_id']);
			$pid				= intval($data['comment_pid']);
			$subject			= $data['comment_subject'];
			$comment			= $data['comment_comment'];
			$author_name		= $data['comment_author_name'];
			$comment_share		= intval($data['comment_share']);
			$comment_datestamp	= $data['comment_datestamp'];	
		}
		else
		{
			$author_name = $data; //BC Fix.
			$comment_share = 0; //BC Fix.
		}



		global $e107,$rater;

		$sql 		= e107::getDb();
		$sql2 		= e107::getDb('sql2');
		$tp 		= e107::getParser();
		$pref 		= e107::getPref();

	//	if(THEME_LEGACY !== true) // old themes might still use bbcodes.
		{
			$comment = $tp->toText($comment);
		}

		if ($this->getCommentPermissions() != 'rw') return;

		if (!$this->itemAcceptsComments($table, $id)) return false;

		if (!$this->canReadComments($table, $id)) return false;

		if ($user_func = e107::getOverride()->check($this,'enter_comment'))
		{
			return call_user_func($user_func, array('data'=>$data, 'comment'=>$comment, 'table'=>$table, 'id'=>$id, 'pid'=>$pid, 'subject'=>$subject, 'rateindex'=>$rateindex));
		}


		// Do not manufacture an empty token for a request that sent none. isset()
		// is true of an empty string, so it lands on the invalid-token branch,
		// which no mode relaxes, and a tokenless POST is refused even where the
		// operator asked for it to be allowed or merely logged.
		if(!e107::getSession()->check(false)) return false;			// This will return false on error

		$editpid = null;
		if (isset($_GET['comment']) && $_GET['comment'] == 'edit')
		{
			$eaction = 'edit';
			$editpid = $_GET['comment_id'];
		}
		elseif (strpos(e_QUERY, "edit") !== false)
		{
			$eaction = "edit";
			$tmp = explode(".", e_QUERY);
			$count = 0;
			foreach ($tmp as $t)
			{
				if ($t == "edit")
				{
					$editpid = $tmp[($count + 1)];
					break;
				}
				$count++;
			}
		}
		$type = $this->getCommentType($table);
		$comment = $tp->toDB($comment);
		$subject = $tp->toDB($subject);
		$cuser_id = 0;
		$cuser_name = 'Anonymous'; // Preset as an anonymous comment
		$cuser_mail = '';

		if (!$sql->select("comments", "*", "comment_comment='".$comment."' AND comment_item_id='".intval($id)."' AND comment_type='".$tp->toDB($type, true)."' "))
		{
			if ($_POST['comment'])
			{
				if (USER == TRUE)
				{
					$cuser_id = USERID;
					$cuser_name = USERNAME;
					$cuser_mail = USEREMAIL;
				}
				elseif ($_POST['author_name'] != '' && is_string($author_name))
				{
					$cuser_name = $tp->toDB($author_name);

					if ($sql2->select('user', 'user_id', 'user_name IN (:typed, :stored) LIMIT 1', array('typed' => $author_name, 'stored' => $cuser_name)))
					{
						define("emessage", COMLAN_310);
					}
				}
				if (!defined("emessage"))
				{
					$ip = $e107->getip(); // Store IP 'in the raw' - could be IPv4 or IPv6. Its always returned in a normalised form
					$_t = time();

					if ($editpid)
					{
						$comment .= "\n[ ".COMLAN_319." [time=short]".time()."[/time] ]";

						if($this->updateCommentText($editpid, $comment))
						{
							e107::getCache()->clear("comment");
						}
						else
						{
							e107::getMessage()->addStack(COMLAN_329, 'postcomment', E_MESSAGE_ERROR, true);
						}

						return;
					}

					if (!$this->moderator && $this->isLocked($table, $id, $pid))
					{
						return false;
					}

					//FIXME - don't sanitize, pass raw data to e_event, use DB array (inner db sanitize)
					$edata_li = array(
						// comment_id - auto-assigned
						'comment_pid'			=> intval($pid),
						'comment_item_id'		=> $id,
						'comment_subject'		=> $subject,
						'comment_author_id'		=> $cuser_id,
						'comment_author_name'	=> $cuser_name,
						'comment_author_email'	=> $tp->toDB($cuser_mail),
						'comment_datestamp'		=> $_t,
						'comment_comment'		=> $comment,
						'comment_blocked'		=> ($this->moderateComment($pref['comments_moderate']) ? 2 : 0), 
						'comment_ip'			=> $ip,
						'comment_type'			=> $tp->toDB($type, true),
						'comment_lock'			=> 0,//Not locked by default
						'comment_share'			=> $comment_share
					);

					//SecretR: new event 'prepostcomment' - allow plugin hooks - e.g. Spam Check
					$edata_li_hook = array_merge($edata_li, array('comment_nick' => $cuser_id.'.'.$cuser_name, 'comment_time' => $_t));
					if(e107::getEvent()->trigger("prepostcomment", $edata_li_hook))
					{
						return false; //3rd party code interception
					}

					//allow 3rd party code to modify insert data
					if(is_array($edata_li_hook))
					{
						foreach (array_keys($edata_li) as $k)
						{
							if(isset($edata_li_hook[$k]))
							{
								$edata_li[$k] = $edata_li_hook[$k]; //sanitize?
								continue;
							}
							if($k === 'break')
							{
								$break = $edata_li_hook[$k];
							}
						}
					}
					unset($edata_li_hook);

					if (!($inserted_id = $sql->insert("comments", $edata_li)))
					{
						//echo "<b>".COMLAN_323."</b> ".COMLAN_11;
						if(e_AJAX_REQUEST)
						{
							return "Error";	
						}

						e107::getMessage()->addStack(COMLAN_11, 'postcomment', E_MESSAGE_ERROR);

					}
					else
					{
						if (USER == true)
						{
							$sql->update("user", "user_comments=user_comments+1, user_lastpost='".time()."' WHERE user_id='".USERID."' ");
						}
						else
						{
							$this->enteredAsGuest($inserted_id);
						}
						// Next item for backward compatibility
						$edata_li["comment_nick"] = $cuser_id.'.'.$cuser_name;
						$edata_li["comment_time"] = $_t;
						$edata_li["comment_id"] = $inserted_id;

						//Why?
						/*unset($edata_li['comment_pid']);
						unset($edata_li['comment_author_email']);
						unset($edata_li['comment_ip']);*/

						e107::getEvent()->trigger("postcomment", $edata_li);
						e107::getEvent()->trigger('user_comment_posted', $edata_li);
						e107::getCache()->clear("comment");

						// Moved to e107_plugins/news/e_event.php
/*

						if ((empty($table) || $table == "news") && !$this->moderateComment($pref['comments_moderate']))
						{
							$sql->update("news", "news_comment_total=news_comment_total+1 WHERE news_id=".intval($id));
						}*/

						//if rateindex is posted, enter the rating from this user
					//	if ($rateindex)
					//	{
					//		$rater->enterrating($rateindex);
					//	}
						return $inserted_id; // return the ID number so it can be used. true;
					}
				}
			}
		}
		else
		{
			define("emessage", COMLAN_312);
		}

		if (defined("emessage"))
		{
			if(e_AJAX_REQUEST)
			{
				return emessage;	
			}


			e107::getMessage()->addStack(emessage, 'postcomment', E_MESSAGE_ERROR);
		}
		return false;
	}

	/**
	 * Enter description here...
	 *
	 * @param string $table
	 * @return string|int
	 */
	function getCommentType($table)
	{
		if (is_numeric($table))
		{
			return $table;
		}

		switch ($table)
		{
			case "news":
				$type = 0;
				break;
			case "content":
				$type = 1;
				break;
			case "download":
				$type = 2;
				break;
			case "faq":
				$type = 3;
				break;
			case "poll":
				$type = 4;
				break;
			case "docs":
				$type = 5;
				break;
			case "bugtrack":
				$type = 6;
				break;
			default :
				$type = e107::getParser()->toDB($table, true);
				break;
				/****************************************
				Add your comment type here in same format as above, ie ...
				case "your_comment_type"; $type = your_type_id; break;
				****************************************/
		}
		return $type;
	}

	/**
	 * Convert type number to (core) table string
	 * @param integer|string $type
	 * @return string
	 */
	public function getTable($type)
	{
		if (!is_numeric($type))
		{
			return $type;
		}
		else
		{
			if(varset($this->known_types[$type]))
			{
				return $this->known_types[$type];
			}
		}
	}

	/**
	 * Enter description here...
	 *
	 * @param unknown_type $table
	 * @param unknown_type $id
	 * @return int
	 */
	function count_comments($table, $id)
	{
		$sql = e107::getDb();
		$tp = e107::getParser();

		$type = $this->getCommentType($table);
		$count_comments = $sql->count("comments", "(*)", "WHERE comment_item_id='".intval($id)."' AND comment_type='".$tp->toDB($type, true)."' ");

		return (int) $count_comments;
	}

	/**
	 *	Get comment permissions; may be:
	 *		- FALSE - no permission
	 *		- 'ro' - read-only (Can't create)
	 *		- 'rw' - can create and see
	 *
	 *	This is an embryonic routine which is expected to evolve
	 */
	function getCommentPermissions()
	{

		$pref = e107::pref();

		if(isset($pref['comments_disabled']) && $pref['comments_disabled'] == TRUE)
		{

        	return FALSE;
		}
		if (isset($pref['comments_class']))
		{
			if (!check_class($pref['comments_class']))
			{
				return FALSE;
			}
			return 'rw';
		}
		else
		{
			if (USER) return 'rw';			// Only allow anonymous comments if specifically enabled.
			if (ANON) return 'rw';
		}
		return 'ro';
	}


	/**
	 * Returns a rendered commenting area. (html) v2.x
	 * This is the only method a plugin developer should require in order to include user comments.
	 * @param string $plugin - directory of the plugin that will own these comments.
	 * @param int $id - unique id for this page/item. Usually the primary ID of your plugin's database table.
	 * @param string $subject
	 * @param bool|false $rate true = will rendered rating buttons, false will not.
	 * @return null|string
	 */
	public function render($plugin, $id, $subject, $rate=false)
	{
		return $this->compose_comment($plugin, 'comment', $id, 0, $subject, $rate, 'html');
	}


	/**
	 * Displays existing comments, and a comment entry form
	 *
	 * @param string  $table - the source table for the associated item
	 * @param string  $action - usually 'comment' or 'reply'
	 * @param integer $id - ID of item associated with comments (e.g. news ID)
	 * @param int     $width - appears to not be used
	 * @param string  $subject
	 * @param boolean $rate
	 * @param boolean|string $return true, false or 'html'
	 * @param boolean $tablerender
	 * @return array|null|string|void
	 */
	function compose_comment($table, $action, $id, $width, $subject, $rate = FALSE, $return = FALSE, $tablerender = TRUE)
	{
		//compose comment	: single call function will render the existing comments and show the form_comment
		//rate				: boolean, to show/hide rating system in comment, default FALSE
		global  $totcc;


		$tp = e107::getParser();
		$ns = e107::getRender();
		$pref = e107::getPref();
		$frm = e107::getForm();

		if ($this->getCommentPermissions() === FALSE) return;

		$params = array('method'=>'compose_comment', 'table'=>$table, 'action'=>$action, 'id'=>$id, 'width'=>$width, 'subject'=>$subject, 'rate'=>$rate, 'return'=>$return, 'tablerender'=>$tablerender);

		if($this->engine != 'e107')
		{
			list($plugin,$method) = explode("::", $this->engine);
			$obj = e107::getAddon($plugin,'e_comment');
			$text = e107::callMethod($obj, $method, $params);

			if(!$return)
			{
				if ($tablerender)
				{
					echo $ns->tablerender(null, $text, 'comment', true);
				}
				else
				{
					echo $text;
				}
			}
			elseif($return === 'html')
			{
				return $ns->tablerender(null, $text, 'comment', true);
			}
			else
			{
				$ret['comment'] = $text;
				$ret['comment_form'] = '';
				$ret['caption'] = '';

				return $ret;
			}

			return '';
		}


		if ($user_func = e107::getOverride()->check($this,'compose_comment'))
		{
			return call_user_func($user_func, $params);
		}

// ------------- TODO move the 'listing' into separate function so that ajax can access it easily. 

		$options = array(
			'action'	=> $action,
			'subject'	=> $subject,
			'rate'		=> $rate
		);
		$text = $lock = $modcomment ='';

		if($action != 'reply')
		{
			$tmp = $this->getComments($table,$id,0,$options); // render all comments;
			$text = $tmp['comments'];
			$lock = $tmp['lock'];
			unset($tmp);
		}
		// -------------------------------------------------------

		if($text)
		{
			$modcomment = "<div class='comment-options'>";		
			if($this->totalComments && getperms("B"))
			{

				//	$modcomment .= "<a href='".e_ADMIN_ABS."modcomment.php?$table.$id'>".COMLAN_314."</a>";
					$modcomment .= "<a class='btn btn-default btn-secondary btn-mini btn-sm' href='".e_ADMIN_ABS."comment.php?searchquery={$id}&filter_options=comment_type__".$this->getCommentType($table)."'>".COMLAN_314."</a>";


			}

			$from = 0;
			$modcomment .= 	$this->nextprev($table,$id,$from);
			$modcomment .= "</div>";
		}	
	// ---------------------------

		if ($lock != '1')
		{
			$comment = $this->form_comment($action, $table, $id, $subject, "", TRUE, $rate, false); // tablerender turned off. 
		}
		else
		{
			if(defined('BOOTSTRAP') && BOOTSTRAP)
			{
				$comment = e107::getMessage()->addInfo(COMLAN_328)->render(); 
			}
			else
			{
				$comment = "<br /><div style='text-align:center'><b>".COMLAN_328."</b></div>";
			}
		}

		$containerTarget = "comments-container-".$frm->name2id($table);

		if($text)
		{
			//XXX Do NOT add to template - too important to allow for modification. 
			$text = "<ul class='comments-container media-list' id='".$containerTarget."'>\n".$text."\n</ul>";
		}
		else
		{
			$text = "<ul class='comments-container media-list' id='".$containerTarget."'><li><!-- --></li></ul>";
		}


		$TEMPL = $this->parseLayout($text,$comment,$modcomment);


	//	$return = null;
	//	$tablerender = true;

		if(!$return)
		{		
			if ($tablerender)
			{

					echo $ns->tablerender("<span id='e-comment-total'>".$this->totalComments."</span> ".LAN_COMMENTS, $TEMPL, 'comment', TRUE);
			}
			else
			{
				echo $TEMPL;	
			}
		}
		elseif($return === 'html')
		{
			return $ns->tablerender("<span id='e-comment-total'>".$this->totalComments."</span> ".LAN_COMMENTS, $TEMPL, 'comment', true);
		}
			//echo $modcomment.$comment;
			//echo $text;

		if(!deftrue('BOOTSTRAP')) //v1.x
		{
			$comment = $ns->tablerender(COMLAN_9, $comment, 'comment', true );
		}



		$ret = array();
		$ret['comment'] = $text;
		$ret['moderate'] = $modcomment;
		$ret['comment_form'] = $comment;
		$ret['caption'] = "<span id='e-comment-total'>".$this->totalComments."</span> ".LAN_COMMENTS;

		return (!$return) ? "" : $ret;
	}

	/**
	 * Parse the Comment Layout template
	 * @param $comment
	 * @param $form
	 * @param $modcomment
	 * @return array|string|string[]
	 */
	public function parseLayout($comment, $form, $modcomment)
	{
		$search = array("{MODERATE}","{COMMENTS}","{COMMENTFORM}","{COMMENTNAV}");
		$pagination = '';
		$replace = array($modcomment,$comment,$form,$pagination);

		return str_replace($search,$replace,$this->template['layout']);

	}


	/**
	 * @param $table
	 * @param $id
	 * @param $from
	 * @param $att
	 * @return array
	 */
	public function getComments($table, $id, $from=0, $att=null)
	{
		$tp 		= e107::getParser();

		$action 	= varset($att['action']);
		$subject 	= varset($att['subject']);
		$rate		= varset($att['rate']);

		$page = $this->commentPage($table, $id, $from);

		$text 			= "";
		$width = 0;

		foreach ($page['rows'] as $row)
		{
			$text .= $this->render_comment($row, $table, $action, $id, $width, $tp->toHTML($tp->storedHtmlWithoutScript($subject, false)), $rate);
		}

		return array('comments'=> $text,'lock'=> $page['lock']);
	}


	/**
	 * One page of an item's comments as the visitor sees them, and the lock of the last one, which withholds the comment form.
	 *
	 * @param string|int $table
	 * @param int $id
	 * @param int $from
	 * @return array{rows: array<int, array<string, mixed>>, lock: string|int}
	 */
	private function commentPage($table, $id, $from)
	{
		$sql 		= e107::getDb();
		$tp 		= e107::getParser();
		$pref 		= e107::getPref();

		$type = $this->getCommentType($table);
		$sort = (strtolower(vartrue($pref['comments_sort'],'desc')) === 'asc') ? 'asc' : 'desc'; // ORDER BY direction only

		if(!empty($pref['nested_comments']))
		{
			$query = "SELECT c.*, u.*, ue.*, r.* FROM #comments AS c
			LEFT JOIN #user AS u ON c.comment_author_id = u.user_id
			LEFT JOIN #user_extended AS ue ON c.comment_author_id = ue.user_extended_id 
			LEFT JOIN #rate AS r ON c.comment_id = r.rate_itemid AND r.rate_table = 'comments' 

			WHERE c.comment_item_id='".intval($id)."' AND c.comment_type='".$tp->toDB($type, true)."' AND c.comment_pid='0' 
			ORDER BY c.comment_datestamp ".$sort;
		}
		else
		{
			$query = "SELECT c.*, u.*, ue.*, r.* FROM #comments AS c
			LEFT JOIN #user AS u ON c.comment_author_id = u.user_id
			LEFT JOIN #user_extended AS ue ON c.comment_author_id = ue.user_extended_id 		
			LEFT JOIN #rate AS r ON c.comment_id = r.rate_itemid AND r.rate_table = 'comments' 	";			
			$query .= "WHERE c.comment_item_id='".intval($id)."' AND c.comment_type='".$tp->toDB($type, true)."' 		
			ORDER BY c.comment_datestamp ".$sort;
		}

		$this->totalComments = $sql->gen($query);

		$query .= " LIMIT ".$from.",".$this->commentsPerPage;

		$shown 			= array();
		$lock 			= '';

		if ($rows = $sql->retrieve($query,true))
		{
			if($pref['nested_comments'])
			{
				$this->loadNested($id, $type, $sort);
			}

			foreach ($rows as $row)
			{
				if($this->isPending($row))
				{
					continue;
				}

				$lock = $row['comment_lock'];
				$shown[] = $row;
			}
		}

		return array('rows' => $shown, 'lock' => $lock);
	}


	/**
	 * Whether a moderator's lock refuses this comment: a reply to a locked comment of the item, or anything else where the item's page withholds the form.
	 *
	 * @param string|int $table
	 * @param int $id
	 * @param int $pid
	 * @return bool
	 */
	private function isLocked($table, $id, $pid)
	{
		if ($pid && e107::getPref('nested_comments'))
		{
			$type = e107::getParser()->toDB($this->getCommentType($table), true);
			$parentLock = e107::getDb()->retrieve('comments', 'comment_lock', 'comment_id = '.(int) $pid.' AND comment_item_id = '.(int) $id." AND comment_type = '".$type."'");

			if ($parentLock !== null)
			{
				return $parentLock == '1';
			}
		}

		$page = $this->commentPage($table, $id, 0);

		return $page['lock'] == '1';
	}


	/**
	 * @param $table
	 * @param $id
	 * @param $from
	 * @return string|void
	 */
	function nextprev($table, $id, $from=0)
	{
		//return "table=".$table."  id=".$id."  from=".$from;
		//$from = $from + $this->commentsPerPage;

		$target = "comments-container-".e107::getForm()->name2id($table);

		$navid = 'comments-nav-'.e107::getForm()->name2id($table);

		// from calculations are done by eNav() js.
		if($this->totalComments > $this->commentsPerPage)
		{
			$prev = e_HTTP . 'comment.php?mode=list&amp;type=' . $table . '&amp;id=' . $id . '&amp;from=0';
			$next = e_HTTP . 'comment.php?mode=list&amp;type=' . $table . '&amp;id=' . $id . '&amp;from=0';

			return "<a class='e-ajax btn btn-default btn-secondary btn-mini btn-sm {$navid}' href='#' data-nav-id='{$navid}' data-nav-total='{$this->totalComments}' data-nav-dir='down' data-nav-inc='{$this->commentsPerPage}' data-target='{$target}' data-src='{$prev}'>" . LAN_PREVIOUS . "</a>
			<a class='e-ajax btn btn-default btn-secondary btn-mini btn-sm {$navid}' href='#' data-nav-id='{$navid}' data-nav-total='{$this->totalComments}' data-nav-dir='up' data-nav-inc='{$this->commentsPerPage}' data-target='{$target}' data-src='{$next}'>" . LAN_NEXT . "</a>";
		}

	}


	/**
	 * @param $id
	 * @return void
	 */
	function recalc_user_comments($id)
	{
		$sql = e107::getDb(); 

			if (is_array($id))
			{
				foreach ($id as $_id)
				{
					$this->recalc_user_comments($_id);
				}
				return;
			}
			$id = (int) $id; // comment_author_id / user_id is numeric
			$qry = "
		SELECT COUNT(*) AS count
		FROM #comments
		WHERE comment_author_id = '{$id}'
		";
			if ($sql->gen($qry))
			{
				$row = $sql->fetch();
				$sql->update("user", "user_comments = '".(int) $row['count']."' WHERE user_id = '{$id}'");
			}
		}


	/**
	 * @param $id
	 * @param $comment_type
	 * @return array
	 */
	function get_author_list($id, $comment_type)
		{
			$sql = e107::getDb();

			$authors = array();
			$qry = "
		SELECT DISTINCT(comment_author_id) AS author
		FROM #comments
		WHERE comment_item_id='{$id}' AND comment_type='{$comment_type}'
		GROUP BY author
		";
			if ($sql->gen($qry))
			{
				while ($row = $sql->fetch())
				{
					$authors[] = $row['author'];
				}
			}
			return $authors;
		}


	/**
	 * @param $table
	 * @param $id
	 * @return int
	 */
	function delete_comments($table, $id)
		{
			$sql 	= e107::getDb(); 
			$tp 	= e107::getParser(); 

			$type 	= $this->getCommentType($table);
			$type 	= $tp->toDB($type, true);
			$id 	= intval($id);

			$author_list = $this->get_author_list($id, $type);
			$num_deleted = $sql->delete("comments", "comment_item_id='{$id}' AND comment_type='{$type}'");

			$this->recalc_user_comments($author_list);

			return $num_deleted;
		}

		//1) call function getCommentData(); from file
		//2) function-> get number of records from comments db
		//3) get all e_comment.php files and collect the variables
		//4) interchange the db rows and the e_ vars
		//5) return the interchanged data in array
		//6) from file: render the returned data
		//get all e_comment.php files and collect the variables


	/**
	 * @return array|false|mixed|void|null
	 */
	function get_e_comment()
		{

			if($this->engine != 'e107')
			{
				return null;
			}

			$data = e107::getRegistry('e_comment');
			if ($data !== FALSE)
			{
				return $data;
			}

			if($files = e107::getPref('e_comment_list'))
			{

				foreach ($files as $file=>$perms)
				{
					unset($e_comment, $key);
					include_once (e_PLUGIN.$file."/e_comment.php");
					if (!empty($e_comment) && is_array($e_comment))
					{
						$key = $e_comment['eplug_comment_ids'];
						if (isset($key) && $key != '')
						{
							$data[$key] = $e_comment;
						}
					}
					else
					{
						//convert old method variables into the same array method

						if (isset($e_plug_table) && $e_plug_table != '')
						{
							$key = $e_plug_table;
							$e_comment['eplug_comment_ids'] = $e_plug_table;
							$e_comment['plugin_name'] = $plugin_name;
							$e_comment['plugin_path'] = $plugin_path;
							$e_comment['reply_location'] = $reply_location;
							$e_comment['db_title'] = $link_name;
							$e_comment['db_id'] = $db_id;
							$e_comment['db_table'] = $db_table;
							$e_comment['qry'] = '';
							$data[$key] = $e_comment;
						}
					}
				}

				e107::setRegistry('e_comment', $data);
				return $data;
			}
		}
		/*
		 * get number of records from comments db
		 * interchange the db rows and the e_comment vars
		 * return the interchanged data in array
		 *
		 * @param int $amount : holds numeric value for number of comments to ge
		 * @param int $from : holds numeric value from where to start retrieving
		 * @param string $qry : holds custom query to add in the comment retrieval
		 * next two parms are only used in iterating loop if less valid records are found
		 * @param int $cdvalid : number of valid records found
		 * @param array $cdreta : current data set
		 */


	/**
	 * @param $amount
	 * @param $from
	 * @param $qry
	 * @param $cdvalid
	 * @param $cdreta
	 * @return array|mixed|null
	 */
	function getCommentData($amount = '', $from = 0, $qry = '', $cdvalid = FALSE, $cdreta = FALSE)
		{

			if($this->engine != 'e107')
			{
				return null;
			}

			$sql = e107::getDb();
			$tp = e107::getParser();
			$sql2 = e107::getDb('sql2');
			$pref = e107::getPref();


			$from1 = ($from ? $from : '0');
			$amount1 = ($amount ? $amount : '10');
			$valid = ($cdvalid ? $cdvalid : '0');
			$reta = ($cdreta ? $cdreta : array());
			//get all e_comment data
			$e_comment = $this->get_e_comment();
			$qry1 = ($qry ? " AND ".$qry : "");
			//get 'amount' of records from comment db
			/*
			 $query = $pref['nested_comments'] ?
			 "SELECT c.*, u.*, ue.* FROM #comments AS c
			 LEFT JOIN #user AS u ON c.comment_author = u.user_id
			 LEFT JOIN #user_extended AS ue ON c.comment_author = ue.user_extended_id
			 WHERE c.comment_pid='0' ".$qry1." ORDER BY c.comment_datestamp DESC LIMIT ".intval($from1).",".intval($amount1)." "
			 :
			 "SELECT c.*, u.*, ue.* FROM #comments AS c
			 LEFT JOIN #user AS u ON c.comment_author = u.user_id
			 LEFT JOIN #user_extended AS ue ON c.comment_author = ue.user_extended_id
			 WHERE c.comment_id!='' ".$qry1." ORDER BY c.comment_datestamp DESC LIMIT ".intval($from1).",".intval($amount1)." ";
			 */
			$query = "
		SELECT c.*, u.*, ue.* FROM #comments AS c
		LEFT JOIN #user AS u ON c.comment_author_id = u.user_id
		LEFT JOIN #user_extended AS ue ON c.comment_author_id = ue.user_extended_id
		WHERE c.comment_id!='' AND c.comment_blocked = 0 ".$qry1." ORDER BY c.comment_datestamp DESC LIMIT ".intval($from1).",".intval($amount1)." ";
			if ($comment_total = $sql->gen($query))
			{
				$width = 0;
				foreach ($sql->rows() as $row)
				{
					$ret = array();
					//date
					$ret['comment_datestamp'] = $row['comment_datestamp'];
					//author - no ned to split now
					$comment_author_id = $row['comment_author_id'];
					$ret['comment_author_id'] = $comment_author_id ;
					$ret['comment_author_image'] = $row['user_image'];
					$comment_author_name = $row['comment_author_name'];
					$ret['comment_author'] = (USERID ? "<a href='".e107::getUrl()->create('user/profile/view', array('id' => $comment_author_id, 'name' => $comment_author_name))."'>".$tp->attributeValue($comment_author_name)."</a>" : $tp->attributeValue($comment_author_name));
					//comment text
					$comment = e107::getBB()->withoutHideBlocks($row['comment_comment']);
					$open = stripos($comment, '[hide');

					if($open !== false && strlen($row['comment_comment']) > 4000)
					{
						$comment = (string) substr($comment, 0, $open);
						$open = false;
					}

					$comment = strip_tags($open === false ? preg_replace('/\[[^\]\n]*+(?:\]|(*SKIP)(*F))/', '', $comment) : preg_replace('~<br\s*/?>\n?~i', "\n", $tp->toHTML($row['comment_comment'], true))); // remove bbcode - but leave text in between
					$ret['comment_comment'] = $tp->toHTML($comment, FALSE, "", "", $pref['main_wordwrap']);
					//subject
					$ret['comment_subject'] = $tp->toHTML($tp->storedHtmlWithoutScript($row['comment_subject'], false), TRUE);
					switch ($row['comment_type'])
					{
						case '0': // news
							$qryn = "SELECT * FROM `#news`
								WHERE news_id=".intval($row['comment_item_id'])."
								AND ".e_news_item::visibleToClasses(USERCLASS_LIST, '')."
								AND news_allow_comments = 0";

							if ($sql2->gen($qryn))
							{
								$row2 = $sql2->fetch();
								require_once(e_HANDLER.'news_class.php');
								$ret['comment_type'] = COMLAN_TYPE_1;
								$ret['comment_title'] = $tp->toHTML($tp->storedHtmlWithoutScript($row2['news_title'], false), TRUE, 'emotes_off, no_make_clickable');
								$ret['comment_url'] = e107::getUrl()->create('news/view/item', $row2);//e_HTTP."comment.php?comment.news.".$row['comment_item_id'];
								$ret['comment_category_heading'] = COMLAN_TYPE_1;
								$ret['comment_category_url'] = e107::getUrl()->create('news');//e_HTTP."news.php";
							}
							break;
						case '1': //	article, review or content page - defunct category, but filter them out
							break;
						case '2': //	downloads
							if (!e107::isInstalled('download'))
							{
								break;
							}
							// An inner join, so a download whose category has gone
							// stops answering rather than answering with a null
							// category and no class to test. The item's own
							// download_visible and download_active are asked for
							// as well, which is what the download page applies.
							$classList = implode(',', array_map('intval', explode(',', USERCLASS_LIST)));
							$qryd = "SELECT d.download_name, dc.download_category_class, dc.download_category_id, dc.download_category_name
								FROM #download AS d
								INNER JOIN #download_category AS dc ON d.download_category=dc.download_category_id
								WHERE d.download_id=".intval($row['comment_item_id'])."
								AND dc.download_category_class REGEXP '".e_CLASS_REGEXP."'
								AND d.download_visible IN (".$classList.")
								AND d.download_active > 0
								AND d.download_comment > 0";

							if ($sql2->gen($qryd))
							{
								$row2 = $sql2->fetch();
								$ret['comment_type'] = COMLAN_TYPE_2;
								$ret['comment_title'] = $tp->toHTML($tp->storedHtmlWithoutScript($row2['download_name'], false), TRUE, 'emotes_off, no_make_clickable');
								$ret['comment_url'] = e_HTTP."download.php?view.".$row['comment_item_id'];
								$ret['comment_category_heading'] = $tp->storedHtmlWithoutScript($row2['download_category_name'], false);
								$ret['comment_category_url'] = e_HTTP."download.php?list.".$row2['download_category_id'];
							}
							break;
						// '3' was FAQ
						case '4': //	poll
							if (!e107::isInstalled('poll'))
							{
								break;
							}
							if ($sql2->select("polls", "*", "poll_id='".$row['comment_item_id']."' AND poll_type=1 "))
							{
								$row2 = $sql2->fetch();
								$ret['comment_type'] = COMLAN_TYPE_4;
								$ret['comment_title'] = $tp->toHTML($tp->storedHtmlWithoutScript($row2['poll_title'], false), TRUE, 'emotes_off, no_make_clickable');
								$ret['comment_url'] = e_HTTP."comment.php?comment.poll.".$row['comment_item_id'];
								$ret['comment_category_url'] = e_PLUGIN_ABS.'poll/poll.php';
							}
							break;
						// '5' was docs
						// '6' was bugtracker
						// 'ideas' was implemented
						case 'profile': //	userprofile
							if ($this->canReadComments('profile', $row['comment_item_id']))
							{
								$ret['comment_type'] = COMLAN_TYPE_8;
								$ret['comment_title'] = $tp->attributeValue($comment_author_name);
								$ret['comment_url'] = e107::getUrl()->create('user/profile/view', array('id' => $row['user_id'], 'name' => $row['user_name']));//e_HTTP."user.php?id.".$row['comment_item_id'];
							}
							break;
						case 'page': //	Custom Page
							if ($sql2->select("page", "*", "page_id='".$row['comment_item_id']."' AND page_class REGEXP '".e_CLASS_REGEXP."' AND page_password LIKE '' AND page_comment_flag > 0 "))
							{
								$row2 = $sql2->fetch();

								$row2 = pageHelper::addSefFields($row2);

								$route = empty($row2['page_chapter']) ? "page/view/other" : "page/view/index"; // Determine if page belongs to book/chapter.

								$ret['comment_type'] = COMLAN_TYPE_PAGE;
								$ret['comment_title'] = $ret['comment_subject'] ? $ret['comment_subject']:
								$ret['comment_comment'];
								$ret['comment_url'] = e107::getUrl()->create($route, $row2);  // e_HTTP."page.php?".$row['comment_item_id'];
							}
							break;
						default:
							if (isset($e_comment[$row['comment_type']]) && is_array($e_comment[$row['comment_type']]))
							{
								$var = $e_comment[$row['comment_type']];
								$qryp = '';
								//new method must use the 'qry' variable
								if (isset($var) && $var['qry'] != '')
								{
									if ($installed = isset($pref['plug_installed'][$var['plugin_path']]))
									{
										$qryp = str_replace("{NID}", $row['comment_item_id'], $var['qry']);
										if ($sql2->gen($qryp))
										{
											$row2 = $sql2->fetch();
											$ret['comment_type'] = $var['plugin_name'];
											$ret['comment_title'] = $tp->toHTML($tp->storedHtmlWithoutScript($row2[$var['db_title']], false), TRUE, 'emotes_off, no_make_clickable');
											$ret['comment_url'] = str_replace("{NID}", $row['comment_item_id'], $var['reply_location']);
											$ret['comment_category_heading'] = $var['plugin_name'];
											$ret['comment_category_url'] = e_PLUGIN_ABS.$var['plugin_name'].'/'.$var['plugin_name'].'.php';
										}
									}
									//old method
								}
								else
								{
									if ($sql2->select($var['db_table'], $var['db_title'], $var['db_id']." = '".$row['comment_item_id']."' "))
									{
										$row2 = $sql2->fetch();
										$ret['comment_type'] = $var['plugin_name'];
										$ret['comment_title'] = $tp->toHTML($tp->storedHtmlWithoutScript($row2[$var['db_title']], false), TRUE, 'emotes_off, no_make_clickable');
										$ret['comment_url'] = str_replace("{NID}", $row['comment_item_id'], $var['reply_location']);
										$ret['comment_category_heading'] = $var['plugin_name'];
										$ret['comment_category_url'] = e_PLUGIN_ABS.$var['plugin_name'].'/'.$var['plugin_name'].'.php';
									}
								}
							}
					} // End Switch
				if (varset($ret['comment_title']))
				{
					$reta[] = $ret;
					$valid++;
				}
				if ($amount && $valid >= $amount)
				{
					return $reta;
				}
			}
			//loop if less records found than given $amount - probably because we discarded some
			if ($amount && ($valid < $amount))
			{
				$reta = $this->getCommentData($amount, $from + $amount, $qry, $valid, $reta);
			}
		}
		return $reta;
	}

	/**
	 * Returns all nested comment data for the selected parent id.
	 * @param int $pid comment_pid
	 * @param int|str $type comment_type
	 * @return array|false
	 */
	public function getNested($pid, $type)
	{
		if(!empty($this->nestedComments[$type][$pid]))
		{
			return $this->nestedComments[$type][$pid];
		}

		return false;
	}

	/**
	 * @param int $id comment_item_id
	 * @param int|string $type plugin name. eg. 'news'
	 * @param string $sort ASC | DESC
	 * @return array
	 */
	public function loadNested($id, $type, $sort)
	{
		$tp = e107::getParser();
		$this->nestedComments = array();

		$query = "SELECT c.*, u.*, ue.*, r.* FROM #comments AS c
					LEFT JOIN #user AS u ON c.comment_author_id = u.user_id
					LEFT JOIN #user_extended AS ue ON c.comment_author_id = ue.user_extended_id 
					LEFT JOIN #rate AS r ON c.comment_id = r.rate_itemid AND r.rate_table = 'comments' 

					WHERE c.comment_item_id='" . intval($id) . "' AND c.comment_type='" . $tp->toDB($type, true) . "' AND c.comment_pid > 0 
					ORDER BY c.comment_datestamp " . $sort;

		if($nested = e107::getDb()->retrieve($query, true))
		{
			foreach($nested as $row)
			{
				if($this->isPending($row))
				{
					continue;
				}

				$pid = (int) $row['comment_pid'];
				$this->nestedComments[$type][$pid][] = $row;
			}
		}


		return $this->nestedComments;
	}
} //end class
