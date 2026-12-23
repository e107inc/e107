<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2017 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

if (!defined('e107_INIT')) { exit; }

e107::includeLan(e_PLUGIN.'poll/languages/'.e_LANGUAGE.'.php');
e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_admin.php');
define('POLLCLASS', TRUE);
define('POLL_MODE_COOKIE', 0);
define('POLL_MODE_IP', 1);
define('POLL_MODE_USERID', 2);

class poll
{
	var $pollRow;
	var $pollmode;
	var $barl = null;
	var $barr = null;
	var $bar = null;


	function __construct()
	{
		$this->barl = (file_exists(THEME.'images/barl.png') ? THEME_ABS.'images/barl.png' : e_PLUGIN_ABS.'poll/images/barl.png');
		$this->barr = (file_exists(THEME.'images/barr.png') ? THEME_ABS.'images/barr.png' : e_PLUGIN_ABS.'poll/images/barr.png');
		$this->bar = (file_exists(THEME.'images/bar.png') ? THEME_ABS.'images/bar.png' : e_PLUGIN_ABS.'poll/images/bar.png');	
	}


	/*
	function remove_poll_cookies
	Remove unused poll cookies. See: http://krijnhoetmer.nl/stuff/javascript/maximum-cookies/ Thanks Fanat1k - bugtracker #4983
	no parameters
	*/	
	function remove_poll_cookies()
	{ 
		$arr_polls_cookies = array();
		if(!empty($_COOKIE))
		{
			foreach($_COOKIE as $cookie_name => $cookie_val)
			{	// Collect poll cookies

				if(strpos($cookie_name,'poll_') === 0)
				{
					// e107::getDebug()->log("Poll: ".$cookie_name);
					list($str, $int) = explode('_', $cookie_name, 2);
					if (($str == 'poll') && is_numeric($int))
					{	// Yes, its poll's cookie
						$arr_polls_cookies[] = $int;
					}
				}
			}
		}

		if (count($arr_polls_cookies) > 1) 
		{	// Remove all except first (assumption: there is always only one active poll)
			rsort($arr_polls_cookies);
			for($i = 1, $iMax = count($arr_polls_cookies); $i < $iMax; $i++)
			{
				cookie("poll_{$arr_polls_cookies[$i]}", "", (time() - 2592000));
			}
		}
	}	

	/*
	function delete_poll
	parameter in: $existing - existing poll id to be deleted
	parameter out: language text string on succesful delete, nothing on failed deletion
	*/
	function delete_poll($existing)
	{
		global $admin_log;
		$sql = e107::getDb();

		if ($sql->createQueryBuilder()->delete("polls")->where('poll_id', (int) $existing)->execute())
		{
			if (function_exists("admin_purge_related"))
			{
				admin_purge_related("poll", $existing);
			}
			e107::getLog()->add('POLL_01',POLLAN_3.': '.LAN_DELETED.': '.$existing,'');
			//return POLL_ADLAN08;
		}
	}



	/* 
	function clean_poll_array
	parameter in: original array with poll answers as entered in the forums
	parameter out: cleaned array which trims the poll answers (to avoid 'falsely' empty answers) but allows to have '0' as an option

	Note: Used instead of array_filter because array_filter($array, 'trim') would also ignore the value '0' (as that returns FALSE)
	http://www.bubjavier.com/common-problems-php-arrayfilter-no-callback
	*/

	function clean_poll_array($val) 
	{
 		$val = trim($val); // trims the array to remove poll answers which are (seemingly) empty but which may contain spaces
  		$allowed_vals = array("0"); // Allows for '0' to be a poll answer option. Possible to add more allowed values. 

 		return in_array($val, $allowed_vals, true) ? true : ( $val ? true : false );
	}

	/*
	function submit_poll
	$mode = 1 :: poll is main poll
	$mode = 2 :: poll is forum poll
	returns message
	*/
	function submit_poll($mode=1)
	{
		if($mode == 1 && !e107::getUser()->checkPluginAdminPerms('poll'))
		{
			return false;
		}

		$tp = e107::getParser();
		$sql = e107::getDb();
		$admin_log = e107::getLog();

		$pollID         = ($mode == 1) ? (int) varset($_POST['poll_id']) : 0;
		$poll_title		= $tp->toDB($_POST['poll_title']);
		$poll_comment	= $tp->toDB($_POST['poll_comment']);
		$multipleChoice	= intval($_POST['multipleChoice']);
		$showResults	= intval($_POST['showResults']);
		$pollUserclass	= intval($_POST['pollUserclass']);
		$storageMethod	= intval($_POST['storageMethod']);
		$active_start	= (!$_POST['startmonth'] || !$_POST['startday'] || !$_POST['startyear'] ? 0 : mktime (0, 0, 0, $_POST['startmonth'], $_POST['startday'], $_POST['startyear']));
		$active_end		= (!$_POST['endmonth'] || !$_POST['endday'] || !$_POST['endyear'] ? 0 : mktime (0, 0, 0, $_POST['endmonth'], $_POST['endday'], $_POST['endyear']));

		$pollOption = $this->keptOptions($_POST['poll_option']);
		$poll_options = $this->storedOptions($pollOption);

		if (defset('POLLACTION') === 'edit' || !empty($pollID))
		{
			$sql->createQueryBuilder()->update("polls")
				->set('poll_title', $poll_title)
				->set('poll_options', $poll_options)
				->set('poll_comment', $poll_comment)
				->set('poll_type', $mode)
				->set('poll_allow_multiple', $multipleChoice)
				->set('poll_result_type', $showResults)
				->set('poll_vote_userclass', $pollUserclass)
				->set('poll_storage_method', $storageMethod)
				->where('poll_id', $pollID)
				->execute();

			/* update poll results - bugtracker #1124 .... */
			$foo = $sql->createQueryBuilder()->select('poll_votes')->from("polls")
				->where('poll_id', $pollID)->fetchRow();
			$voteA = explode(chr(1), $foo['poll_votes']);

		//	$poll_option = varset($poll_options, 0);
			$opt = count($pollOption) - count($voteA);

			if ($opt)
			{
				for($a=0; $a<=$opt; $a++)
				{
					$foo['poll_votes'] .= '0'.chr(1);
				}
				$sql->createQueryBuilder()->update("polls")
					->set('poll_votes', $foo['poll_votes'])
					->where('poll_id', $pollID)->execute();
			}

			e107::getLog()->add('POLL_02','ID: '.$pollID.' - '.$poll_title,'');
			//$message = POLLAN_45;
		} 
		else 
		{
			$votes = '';
			for($a=1, $aMax = count($_POST['poll_option']); $a<= $aMax; $a++)
			{
				$votes .= '0'.chr(1);
			}

			if ($mode == 1)
			{
				/* deactivate other polls */
				$deacArray = $sql->createQueryBuilder()->select("*")->from("polls")
					->where('poll_type', 1)->where('poll_vote_userclass', '!=', 255)
					->fetchAll();
				foreach ($deacArray as $deacpoll)
				{
					$sql->createQueryBuilder()->update("polls")
						->set('poll_end_datestamp', time())
						->set('poll_vote_userclass', 255)
						->where('poll_id', $deacpoll['poll_id'])->execute();
				}
				$ret = $this->insertPoll(array(
					'poll_datestamp'       => time(),
					'poll_start_datestamp' => (int) $active_start,
					'poll_end_datestamp'   => (int) $active_end,
					'poll_admin_id'        => ADMINID,
					'poll_title'           => $poll_title,
					'poll_options'         => $poll_options,
					'poll_votes'           => $votes,
					'poll_ip'              => '',
					'poll_type'            => 1,
					'poll_comment'         => $tp->toDB($poll_comment),
					'poll_allow_multiple'  => (int) $multipleChoice,
					'poll_result_type'     => (int) $showResults,
					'poll_vote_userclass'  => (int) $pollUserclass,
					'poll_storage_method'  => (int) $storageMethod,
				));
				e107::getLog()->add('POLL_03','ID: '.$ret.' - '.$poll_title,'');		// Intentionally only log admin-entered polls
			}
			else
			{
				$this->insertPoll(array(
					'poll_datestamp'       => (int) $_POST['iid'],
					'poll_start_datestamp' => 0,
					'poll_end_datestamp'   => 0,
					'poll_admin_id'        => USERID,
					'poll_title'           => $poll_title,
					'poll_options'         => $poll_options,
					'poll_votes'           => $votes,
					'poll_ip'              => '',
					'poll_type'            => 2,
					'poll_comment'         => 0,
					'poll_allow_multiple'  => (int) $multipleChoice,
					'poll_result_type'     => 0,
					'poll_vote_userclass'  => 0,
					'poll_storage_method'  => (int) $storageMethod,
				));
			}
		}
		return varset($message);
	}

	/**
	 * Insert a poll row and return its new id.
	 *
	 * @param array $row column => value for the polls table (poll_id is auto-assigned)
	 * @return int|string|bool new poll id, or false on error
	 */
	private function insertPoll(array $row)
	{
		return e107::getDb()->createQueryBuilder()->insert("polls")->insertGetId($row);
	}

	function get_poll($query)
	{
		global $e107;		
		$sql = e107::getDb();

		// Permanent raw-SQL boundary: $query is a full pre-built SQL string assembled by the caller (poll_menu.php / forum_viewtopic.php, out of scope) - not constructible here; sanctioned execute()+fetch() keeps the error-vs-empty guard (cookbook pitfall #7 / Error-vs-no-row).
		if ($sql->execute($query))
		{
			$pollArray = $sql->fetch();
			if (!check_class($pollArray['poll_vote_userclass']))
			{
				$POLLMODE = 'disallowed';
			}
			else
			{
				switch($pollArray['poll_storage_method'])
				{
					case POLL_MODE_COOKIE:
						$userid = '';
						$cookiename = 'poll_'.$pollArray['poll_id'];
						if (isset($_COOKIE[$cookiename]))
						{
							$POLLMODE = 'voted';
						}
						else
						{
							$POLLMODE = 'notvoted';
						}
					break;

					case POLL_MODE_IP:
						$userid = e107::getIPHandler()->getIP(FALSE);
						$voted_ids = explode('^', (string) substr($pollArray['poll_ip'], 0, -1));
						if (in_array($userid, $voted_ids))
						{
							$POLLMODE = 'voted';
						}
						else
						{
							$POLLMODE = 'notvoted';
						}
					break;

					case POLL_MODE_USERID:
						if (!USER)
						{
							$POLLMODE = 'disallowed';
						}
						else
						{
							$userid = USERID;
							$voted_ids = explode('^', (string) substr($pollArray['poll_ip'], 0, -1));
							if (in_array($userid, $voted_ids))
							{
								$POLLMODE = 'voted';
							}
							else
							{
								$POLLMODE = 'notvoted';
							}
						}
					break;
				}
			}
		}
		else
		{
			return FALSE;
		}
		if (isset($_POST['pollvote']) && isset($POLLMODE) && $POLLMODE == 'notvoted' && ($POLLMODE != 'disallowed'))
		{
			$optionArray = explode(chr(1), $pollArray['poll_options']);
			$optionArray = array_slice($optionArray, 0, -1);

			$choices = $this->ballot(varset($_POST['votea']), count($optionArray), !empty($pollArray['poll_allow_multiple']));

			if ($choices)
			{
				$row = $pollArray;
				extract($row);
				$poll_votes = varset($poll_votes);
				$votes = explode(chr(1), $poll_votes);

				// Every reader sums the whole array, so a tally left longer than
				// the ballot keeps the totals wrong until it is shortened.
				$votes = array_slice($votes, 0, count($optionArray));

				foreach ($choices as $vote)
				{
					$votes[($vote-1)] ++;
				}

				foreach ($optionArray as $k=>$v)
				{
					if (empty($votes[$k]))
					{
						$votes[$k] = 0;
					}
				}
				$votep = implode(chr(1), $votes) . chr(1);
				$pollArray['poll_votes'] = $votep;
				$poll_ip = varset($poll_ip) . varset($userid);
				$voteQry = $sql->createQueryBuilder()->update("polls")
					->set('poll_votes', $votep);
				if ($pollArray['poll_storage_method'] != POLL_MODE_COOKIE)
				{
					$voteQry->set('poll_ip', $poll_ip.'^');
				}
				$voteQry->where('poll_id', varset($poll_id))->execute();
				/*echo "
				<script>
				<!--
				setcook({$poll_id});
				//-->
				</script>
				";
				*/
				$poll_cookie_expire = time() + (3600 * 24 * 356 * 15); // FIXME cannot be used after 2023 (this year is the maxium unixstamp on 32 bit system)
			 	cookie('poll_'.$poll_id.'', $poll_id, $poll_cookie_expire);
				$POLLMODE = 'voted';
			}
		}
		$this->pollRow = $pollArray;
		$this->pollmode = varset($POLLMODE);
	}

	/**
	 * The distinct options a submitted ballot chooses.
	 *
	 * A ballot the poll's own form could not have produced is not counted at all,
	 * rather than counted in part.
	 *
	 * @param mixed $posted value of votea
	 * @param int $optionCount how many options are on the ballot
	 * @param bool $allowMultiple whether this poll accepts more than one answer
	 * @return array 1-based option numbers, empty when the ballot is unusable
	 */
	private function ballot($posted, $optionCount, $allowMultiple)
	{
		if (!is_array($posted))
		{
			$posted = array($posted);
		}

		$choices = array();

		foreach ($posted as $vote)
		{
			if (!is_numeric($vote))
			{
				continue;
			}

			$vote = (int) $vote;

			if ($vote >= 1 && $vote <= $optionCount)
			{
				$choices[$vote] = $vote;
			}
		}

		if (!$allowMultiple && count($choices) > 1)
		{
			return array();
		}

		return $choices;
	}








	/**
	 * @param array $typed the choices of a posted form
	 * @return string[] those that a poll keeps, without tags
	 */
	private function keptOptions($typed)
	{
		$options = e107::getParser()->filter(array_filter((array) $typed, 'is_string'));

		return array_filter($options, array($this, 'clean_poll_array'));
	}

	/**
	 * @param string[] $options from {@see poll::keptOptions()}
	 * @return string them as the polls table holds them
	 */
	private function storedOptions(array $options)
	{
		$stored = '';

		foreach ($options as $option)
		{
			$stored .= e107::getParser()->toDB($option).chr(1);
		}

		return $stored;
	}

	/**
	 * The row a posted poll would be stored as, its title with the rights of its author if the form's token is valid and with a guest's otherwise.
	 *
	 * @param array $posted the form's fields, and the author in poll_admin_id
	 * @param string $type 'forum', whose polls have no comments, or 'preview'
	 * @return array
	 */
	private function previewRow(array $posted, $type)
	{
		$tp = e107::getParser();
		$author = e107::getSession()->checkFormToken(varset($posted['e-token'], '')) ? (int) varset($posted['poll_admin_id']) : 0;

		return array(
			'poll_id'             => ($type == 'forum') ? 0 : (int) varset($posted['poll_id']),
			'poll_admin_id'       => $author,
			'poll_title'          => $tp->toDBWithoutWarning(varset($posted['poll_title'], ''), $author),
			'poll_options'        => $this->storedOptions($this->keptOptions(varset($posted['poll_option']))),
			'poll_votes'          => '',
			'poll_comment'        => ($type == 'forum') ? 0 : (int) varset($posted['poll_comment']),
			'poll_allow_multiple' => (int) varset($posted['multipleChoice']),
			'user_name'           => '',
		);
	}

	function render_poll($pollArray = "", $type = "menu", $POLLMODE = "", $returnMethod=FALSE)
	{
		$ns = e107::getRender();
		$tp = e107::getParser();
		$sql = e107::getDb();

		$sc = e107::getScBatch('poll');

		global $POLLSTYLE;

		if ($type == 'preview')
		{
			$POLLMODE = 'notvoted';
			$sc->pollType = $type;
		}
		elseif ($type == 'forum')
		{
			$sc->pollPreview = true;
		}

		switch ($POLLMODE)
		{
			case 'query' :	// Show poll, register any vote

				if ($this->get_poll($pollArray) === FALSE)
				{
					return '';		// No display if no poll
				}
				$pollArray = $this->pollRow;
				$POLLMODE = $this->pollmode;
				break;

			case 'results' :
				// Permanent raw-SQL boundary: $pollArray is a full pre-built SQL string passed in by the caller (poll_menu.php, out of scope) - not constructible here; sanctioned execute()+fetch() keeps the error-vs-empty guard (cookbook pitfall #7 / Error-vs-no-row).
				if ($sql->execute($pollArray))
				{
					$pollArray = $sql->fetch();
				}
				break;

			case 'oldpolls':
				$POLLMODE = 'results';
			break;

			case 'notvoted':
				if ($type == 'preview' || ($type == 'forum' && isset($_POST['fpreview'])))
				{
					$pollArray = $this->previewRow($pollArray, $type);
				}
				break;

			default:
			if(ADMIN)
			{
				return "<div class='alert alert-danger'>No \$POLLMODE set</div>";
			}

		}



		$optionArray = explode(chr(1), $pollArray['poll_options']);
		$optionArray = array_slice($optionArray, 0, -1);
		$voteArray = explode(chr(1), $pollArray['poll_votes']);

		$voteArray = array_map('intval', array_slice($voteArray, 0, count((array) $optionArray)));
		$voteTotal = array_sum($voteArray);
		$percentage = array();

		if (count($voteArray))
		{
			foreach ($voteArray as $votes)
			{
				$votes = intval($votes);

				if ($voteTotal > 0)
				{
					$percentage[] = round(($votes/$voteTotal) * 100, 2);
				}
				else
				{
					$percentage[] = 0;
				}
			}
		}




		$template = array();

		if(deftrue('BOOTSTRAP'))
		{
			$template = ($type == 'forum') ? e107::getTemplate('forum','forum_poll') : e107::getTemplate('poll');
		}
		else
		{
				/* get template */
			if (file_exists(THEME.'poll_template.php'))
			{
				require(THEME.'poll_template.php');
			}
			else if (!isset($POLL_NOTVOTED_START))
			{
			    require(e_PLUGIN.'poll/templates/poll_template.php');
			}

			$template['form']['start'] = $POLL_NOTVOTED_START ;
			$template['form']['item'] = $POLL_NOTVOTED_LOOP;
			$template['form']['end'] = 	$POLL_NOTVOTED_END;
			$template['results']['start'] = $POLL_VOTED_START;
			$template['results']['item'] = $POLL_VOTED_LOOP;
			$template['results']['end'] = $POLL_VOTED_END;
			$template['denied']['start'] = $POLL_DISALLOWED_START;
			$template['denied']['item'] = $POLL_DISALLOWED_LOOP ;
			$template['denied']['end'] = $POLL_DISALLOWED_END ;
		}


		$sc->setVars($pollArray);

		if ($pollArray['poll_comment']) // Only get comments if they're allowed on poll. And we only need the count ATM
		{
			$sc->pollCommentTotal = $sql->createQueryBuilder()->from("comments")
				->where('comment_item_id', (int) $pollArray['poll_id'])
				->where('comment_type', '4')
				->where('comment_blocked', 0)->count();
		}

		$sc->pollCount 	    = $sql->createQueryBuilder()->from("polls")
			->where('poll_id', '<=', $pollArray['poll_id'])->count();
		$sc->pollRenderMode = $type;
		$sc->pollVoteTotal  = $voteTotal;
		$sc->pollRenderType = $type;





		$text = '';

		switch ($POLLMODE)
		{

			case 'notvoted':

				$text = "<form method='post' action='".e_SELF.(e_QUERY ? "?".e_QUERY : "")."'>\n";
				$text .= $tp->parseTemplate($template['form']['start'],true, $sc);
				$count = 1;
				$sc->answerCount = 1;

				foreach ($optionArray as $option)
				{
					$sc->answerOption = $option; 
					$text .= $tp->parseTemplate($template['form']['item'], true, $sc);

					$count ++;
					$sc->answerCount++;
				}

				$text .= $tp->parseTemplate($template['form']['end'], true, $sc);

				$text .= "</form>";
				break;





			case 'voted':
			case 'results' :

				if ($pollArray['poll_result_type'] && strpos(e_SELF, "comment.php") === false)
				{
					$text = "<div style='text-align: center;'><br /><br />".LAN_THANK_YOU."<br /><br /><a href='".e_HTTP."comment.php?comment.poll.".$pollArray['poll_id']."'>".POLLAN_40."</a></div><br /><br />";
				}
				else
				{

					$text = $tp->parseTemplate( $template['results']['start'], true, $sc);
					$count = 0;
					$sc->answerCount = 0;

					foreach ($optionArray as $option)
					{
						$sc->pollPercentage = $percentage[$count];
						$sc->answerOption   = $option;
						$sc->pollVotes      = $voteArray[$count];

						$text .= $tp->parseTemplate($template['results']['item'], true, $sc);

						$count ++;
						$sc->answerCount++;
					}

					$text .= $tp->parseTemplate($template['results']['end'], true, $sc);
				}

				break;





			case 'disallowed':

				$text = $tp->parseTemplate($template['denied']['start'], true, $sc);
				$count = 0;

				foreach ($optionArray as $option)
				{
					$sc->pollPercentage = $percentage[$count];
					$sc->answerOption   = $option;
					$sc->pollVotes      = $voteArray[$count];

					$text .= $tp->parseTemplate($template['denied']['item'], true, $sc);
					$count ++;
				}

				$text .= $tp->parseTemplate($template['denied']['end'], true, $sc);

				break;
		}


		if (!defined("POLLRENDERED")) define("POLLRENDERED", TRUE);

		$caption = (file_exists(THEME."images/poll_menu.png") ? "<img src='".THEME_ABS."images/poll_menu.png' alt='' /> ".LAN_PLUGIN_POLL_NAME : LAN_PLUGIN_POLL_NAME);

		if ($type == 'preview')
		{
			$caption = LAN_CREATE.SEP.LAN_PREVIEW; // "Preview"; // TODO not sure this is used. 
			$text = "<div class='clearfix'>\n<div class='well span3'>".$text."</div></div>";
		}
		elseif ($type == 'forum')
		{
			$caption = defset('POLLAN_POST_POLL', 'Post Poll');
		}

		if ($returnMethod)
		{
			return $text;
		}
		else
		{
			$ns->tablerender($caption, $text, 'poll');
		}
	}



	function generateBar($perc)
	{
		if(deftrue('BOOTSTRAP',false))
		{
			$val = intval($perc);
			 return '
			 <div class="progress">
			 <div class="bar progress-bar" role="progressbar" aria-valuenow="'.$val.'" aria-valuemin="0" aria-valuemax="100" style="width: '.$val.'%;">
			   <span class="sr-only visually-hidden">'.$val.'%</span>
			 </div>
			 </div>';	

		}
		else
		{
			$barl = $this->barl;
			$barr = $this->barr;
			$bar = $this->bar;
			return ($perc ? "<div style='width: 100%'><div style='background-image: url($barl); width: 5px; height: 14px; float: left;'></div><div style='background-image: url($bar); width: ".min(intval($perc), 90)."%; height: 14px; float: left;'></div><div style='background-image: url($barr); width: 5px; height: 14px; float: left;'></div></div>" : "");	
		}	
	}





	/*
	function renderPollForm
	$mode = "admin" :: called from admin_config.php
	$mode = "forum" :: called from forum_post.php
	*/	
	/**
	 * Render a Poll creation Form
	 * @param $mode string - admin | forum | front 
	 */
	function renderPollForm($mode='admin')
	{
		$tp = e107::getParser();
		$frm = e107::getForm();
	//	echo "MODE=".$mode;

		//XXX New v2.x default for front-end. Currently used by forum-post in bootstrap mode. 
		// TODO LAN - Needs a more generic LAN rewrite when used on another area than forum


		if ($mode == 'front')
		{				

			$text = "

			<div class='alert alert-info'>
				<small >".LAN_FORUM_3029."</small>
			</div>";


		//		$text .= "<form>";


			$text .= "

				<div class='form-group'>
					<label for='poll_title'>".POLLAN_3."</label>
					".$frm->text('poll_title', $tp->post_toForm(vartrue($_POST['poll_title'])), '200', array('placeholder' => POLLAN_3, 'id' => 'poll_title'))." 
				</div>";

			$option_count = vartrue($_POST['poll_option']) ? count($_POST['poll_option']) : 2;
			$text .= "		
				<div id='pollsection'>
					<label for='pollopt'>".POLLAN_4."</label>";

				for($count = 1; $count <= $option_count; $count++)
				{
					// if ($count != 1 && $_POST['poll_option'][($count-1)] =="")
					// {
					// //	break;
					// }

					$opt = ($count==1) ? "poll_answer" : "";

					$text .= "<div class='form-group' id='".$opt."'>
								".$frm->text('poll_option[]', varset($_POST['poll_option'][($count-1)]), '200', array('placeholder' => POLLAN_4, 'id' => $opt))."
							  </div>";
				}

				$text .= "</div>"; // end pollsection div

				$text .= "<div  class='form-group control-group'>
							<input class='btn btn-default' type='button' id='addoption' name='addoption' value='".LAN_ADD_MORE."' />
						</div>

				";

			//FIXME - get this looking good with Bootstrap CSS only. 

			$opts = array(1 => LAN_YES, 0=> LAN_NO);

			// Set to IP address.. Can add a pref to Poll admin for 'default front-end storage method' if demand is there for it. 

		$text .= "<br />
			 <div class='form-horizontal control-group'>
				<label class='control-label'>".LAN_MULTIPLE_CHOICE."</label>
				<div class='radio controls'>
					". $frm->radio('multipleChoice',$opts, vartrue($_POST['multipleChoice'], 0) ).$frm->hidden('storageMethod', 1)."
				</div>
			</div>			
		";

	//	$text .= "</form>";

		return $text;


	/*
			$text .= "
				<div class='controls controls-row'>".POLL_506."

				<input type='radio' name='multi/pleChoice' value='1'".(vartrue($_POST['multipleChoice']) ? " checked='checked'" : "")." /> ".POLL_507."&nbsp;&nbsp;
				<input type='radio' name='multi/pleChoice' value='0'".(!$_POST['multipleChoice'] ? " checked='checked'" : "")." /> ".POLL_508."

				</div>";
			*/

			//XXX Should NOT be decided by USER 
			/*
			$text .= "

			<div>
			".POLLAN_16."

			<input type='radio' name='storageMethod' value='0'".(!vartrue($_POST['storageMethod']) ? " checked='checked'" : "")." /> ".POLLAN_17."<br />
			<input type='radio' name='storageMethod' value='1'".($_POST['storageMethod'] == 1 ? " checked='checked'" : "")." /> ".LAN_IP_ADDRESS."<br />
			<input type='radio' name='storageMethod' value='2'".($_POST['storageMethod'] ==2 ? " checked='checked'" : "")." /> ".POLLAN_19."
			</div>
			";
			*/


		}


		//TODO Hardcoded FORUM code needs to be moved somewhere. 
		if ($mode == 'forum') // legacy code.
		{
			$text = "
			<tr>
				<td class='forumheader3' colspan='2'><span class='smalltext'>".LAN_FORUM_3029."</span></td>
			</tr>
			<tr>
				<td class='forumheader3' style='width:20%'><div class='normaltext'>".POLLAN_3.": </div></td>
				<td class='forumheader3' style='width:80%' class='forumheader3'><input class='tbox' type='text' name='poll_title' size='70' value='".$tp->post_toForm(vartrue($_POST['poll_title']))."' maxlength='200' /></td>
			</tr>";

			$option_count = !empty($_POST['poll_option']) ? count($_POST['poll_option']) : 1;
			$text .= "
			<tr>
				<td class='forumheader3' style='width:20%'>".POLLAN_4."</td>
				<td class='forumheader3' style='width:80%'>
				<div id='pollsection'>";

				for($count = 1; $count <= $option_count; $count++)
				{
					if ($count != 1 && $_POST['poll_option'][($count-1)] =="")
					{
						break;
					}

					$opt = ($count==1) ? "id='pollopt'" : "";
					$text .="<span {$opt}><input  class='tbox' type='text' name='poll_option[]' size='40' value=\"".$tp->post_toForm($_POST['poll_option'][($count-1)])."\" maxlength='200' />";
					$text .= "</span><br />";
				}

				$text .="
				</div>
				<input class='btn btn-default btn-secondary button' type='button' name='addoption' value='".LAN_ADD_MORE."' onclick=\"duplicateHTML('pollopt','pollsection')\" /><br />
				</td>
			</tr>
			<tr>
				<td class='forumheader3' style='width:20%'>".LAN_MULTIPLE_CHOICE."</td>
				<td class='forumheader3' style='width:80%'>
				<input type='radio' name='multipleChoice' value='1'".(vartrue($_POST['multipleChoice']) ? " checked='checked'" : "")." /> ".LAN_YES."&nbsp;&nbsp;
				<input type='radio' name='multipleChoice' value='0'".(!$_POST['multipleChoice'] ? " checked='checked'" : "")." /> ".LAN_NO."
			</td>
			</tr>
			<tr>
				<td class='forumheader3'style='width:30%'>".POLLAN_16."</td>
				<td class='forumheader3'>
					<input type='radio' name='storageMethod' value='0'".(!vartrue($_POST['storageMethod']) ? " checked='checked'" : "")." /> ".POLLAN_17."<br />
					<input type='radio' name='storageMethod' value='1'".($_POST['storageMethod'] == 1 ? " checked='checked'" : "")." /> ".LAN_IP_ADDRESS."<br />
					<input type='radio' name='storageMethod' value='2'".($_POST['storageMethod'] ==2 ? " checked='checked'" : "")." /> ".POLLAN_19."
				</td>
			</tr>
			";


			return $text;
		}

		$formgo = e_SELF.(e_QUERY && !defined("RESET") && strpos(e_QUERY, 'delete') === FALSE ? "?".e_QUERY : "");

		$text = "<div>
		<form method='post' action='{$formgo}'>
		<table class='table adminform'>
        <colgroup>
			<col class='col-label' />
			<col class='col-control' />
		</colgroup>
		<tr>
		<td style='width:30%'><div class='normaltext'>".POLLAN_3.":</div></td>
		<td style='width:70%'>
		<input class='tbox input-xxlarge form-control' type='text' name='poll_title' size='70' value='".$tp->post_toForm(varset($_POST['poll_title']))."' maxlength='200' />";

		$option_count = (varset($_POST['poll_option']) && count($_POST['poll_option']) ? count($_POST['poll_option']) : 2);

		$text .= "</td></tr><tr>
		<td style='width:30%;vertical-align:top'>".LAN_OPTIONS." :</td>
		<td style='width:70%'>
		<div id='pollsection'>";

		for($count = 1; $count <= $option_count; $count++)
		{
			$opt = ($count==1) ? "id='pollopt'" : "";
			$text .="<span class='form-inline' style='display:inline-block; padding-bottom:5px' {$opt}><input  class='tbox input-large form-control' type='text' name='poll_option[]' size='40' value=\"".$tp->post_toForm($_POST['poll_option'][($count-1)])."\" maxlength='200' />";
			$text .= "</span><br />";
		}

		$text .="</div><input class='btn btn-default' type='button' name='addoption' value='".LAN_ADD_MORE."' onclick=\"duplicateHTML('pollopt','pollsection')\" /><br />
		</td></tr>

		<tr>
		<td style='width:30%'>".LAN_MULTIPLE_CHOICE."</td>
		<td style='width:70%'>
		<input type='radio' name='multipleChoice' value='1'".(varset($_POST['multipleChoice']) ? " checked='checked'" : "")." /> ".LAN_YES."&nbsp;&nbsp;
		<input type='radio' name='multipleChoice' value='0'".(!varset($_POST['multipleChoice']) ? " checked='checked'" : "")." /> ".LAN_NO."
		</td>
		</tr>

		<tr>
		<td style='width:30%'>".POLLAN_12."</td>
		<td style='width:70%'>
		<input type='radio' name='showResults' value='0'".(!varset($_POST['showResults']) ? " checked='checked'" : "")." /> ".POLLAN_13."<br />
		<input type='radio' name='showResults' value='1'".(varset($_POST['showResults']) ? " checked='checked'" : "")." /> ".POLLAN_14."
		</td>
		</tr>

		<tr>
		<td style='width:30%'>".POLLAN_15."</td>";

		$uclass = (ADMIN) ? "" : "public,member,admin,classes,matchclass";


		$text .= "
		<td>".r_userclass("pollUserclass", vartrue($_POST['pollUserclass']), 'off', $uclass)."</td>
		</tr>

		<tr>
		<td style='width:30%'>".POLLAN_16."</td>
		<td>
		<input type='radio' name='storageMethod' value='0'".(!varset($_POST['storageMethod']) ? " checked='checked'" : "")." /> ".POLLAN_17."<br />
		<input type='radio' name='storageMethod' value='1'".(varset($_POST['storageMethod']) ==1 ? " checked='checked'" : "")." /> ".LAN_IP_ADDRESS."<br />
		<input type='radio' name='storageMethod' value='2'".(varset($_POST['storageMethod']) ==2 ? " checked='checked'" : "")." /> ".POLLAN_19."
		</td></tr>

		<tr>
		<td>".LAN_COMMENTS_ALLOWED.": </td><td>
		<input type='radio' name='poll_comment' value='1'".(varset($_POST['poll_comment']) ? " checked='checked'" : "")." /> ".LAN_YES."
		<input type='radio' name='poll_comment' value='0'".(!varset($_POST['poll_comment']) ? " checked='checked'" : "")." /> ".LAN_NO."
		</td>
		</tr>
		</table>
		<div class='buttons-bar center'>";

		if (isset($_POST['preview']) || varset($_POST['edit']))
		{
			// $text .= "<input  type='submit' name='preview' value='".LAN_PREVIEW."' /> ";
			$text .= $frm->admin_button('preview',LAN_PREVIEW,'other');

			if (defset('POLLACTION') === 'edit')
			{
				$text .= $frm->admin_button('submit', LAN_UPDATE, 'update')."

				<input type='hidden' name='poll_id' value='".intval($_POST['poll_id'])."' /> ";
			}
			else
			{
				$text .= $frm->admin_button('submit','no-value','submit', LAN_CREATE);
			//	$text .= "<input type='submit' name='submit' value='".POLLAN_23."' /> ";
			}
		} 
		else 
		{
			$text .= $frm->admin_button('preview','no-value','other',LAN_PREVIEW);
		//	$text .= "<input  type='submit' name='preview' value='".LAN_PREVIEW."' /> ";
		}

		if (defset('POLLID')) 
		{
			$text .= $frm->admin_button('reset','no-value','reset',LAN_CLEAR);
		//	$text .= "<input  type='submit' name='reset' value='".LAN_CLEAR."' /> ";
		}

		$text .= "</div>
		</form>
		</div>";

		return $text;
	}
}




class poll_shortcodes extends e_shortcode
{
	public $answerOption    = array();
	public $answerCount     = 0;
	public $pollRenderType  = null; // type
	public $pollRenderMode  = null;
	public $pollPreview     = false;
	public $pollVoteTotal   = 0;
	public $pollCommentTotal = 0;
	public $pollPercentage  = 0;
	public $pollVotes       = 0;
	public $pollCount       = 0; // total polls in the system
	public $pollType;

	private $barl = null;
	private $barr = null;
	private $bar = null;

	public function __construct()
	{
		$this->barl = (file_exists(THEME.'images/barl.png') ? THEME_ABS.'images/barl.png' : e_PLUGIN_ABS.'poll/images/barl.png');
		$this->barr = (file_exists(THEME.'images/barr.png') ? THEME_ABS.'images/barr.png' : e_PLUGIN_ABS.'poll/images/barr.png');
		$this->bar = (file_exists(THEME.'images/bar.png') ? THEME_ABS.'images/bar.png' : e_PLUGIN_ABS.'poll/images/bar.png');
	}

	/**
	 * The choice in {@see poll_shortcodes::$answerOption} as every page prints it; of its tags, those that format text stay.
	 */
	function sc_option($parm='')
	{
		if(!empty($this->answerOption))
		{
			if(strpos($this->answerOption, '<') === false)
			{
				return $this->answerOption;
			}

			$tp = e107::getParser();
			$tags = array('a', 'b', 'br', 'code', 'em', 'i', 'img', 'small', 'span', 'strong', 'sub', 'sup', 'u');
			$allowed = $tp->getAllowedTags();
			$tp->setAllowedTags(array_merge(array('html', 'body'), $tags));

			try
			{
				return strip_tags($tp->cleanHtmlWithoutScript($this->answerOption, true), '<'.implode('><', $tags).'>');
			}
			finally
			{
				$tp->setAllowedTags($allowed);
			}
		}

	}


	function sc_percentage($parm=null)
	{
		return $this->pollPercentage."%";
	}


	function sc_author($parm=null)
	{
		$uparams = array('id' => $this->var['poll_admin_id'], 'name' => $this->var['user_name']);
		$link = e107::getUrl()->create('user/profile/view', $uparams);
		$userlink = "<a href='".$link."'>".$this->var['user_name']."</a>";

	//	return print_a($this->var,true);
		return LAN_POSTED_BY." ".(($this->pollType == 'preview' || $this->pollType == 'forum') ? USERNAME : $userlink);
	}


	function sc_oldpolls($parm=null)
	{
		// return 'type: '.$this->pollCount;

		if (intval($this->pollCount) > 1 && ($this->pollRenderType == 'menu'))
		{
			return "<a href='".e_PLUGIN_ABS."poll/oldpolls.php'>".POLLAN_28."</a>" ;
		}

	}


	function sc_disallowmessage($parm=null)
	{
		if ($this->var['poll_vote_userclass'] == 253)
		{
			return POLLAN_41;
		}
		elseif ($this->var['poll_vote_userclass'] == 254)
		{
			return POLLAN_42;
		}
		else
		{
			return POLLAN_43;
		}

	}


	function sc_votes($parm=null)
	{
		return POLLAN_31.": ".$this->pollVotes;
	}


	function sc_bar($parm=null)
	{

		$perc = $this->pollPercentage;

		if(deftrue('BOOTSTRAP',false))
		{

		//	return "<span class='label label-danger'>".$perc."</span>";
			$val = intval($perc);
			 return '
			 <div class="progress">
			 <div class="bar progress-bar" role="progressbar" aria-valuenow="'.$val.'" aria-valuemin="0" aria-valuemax="100" style="width: '.$val.'%;">
			   <span class="sr-only visually-hidden">'.$val.'%</span>
			 </div>
			 </div>';

		}
		else
		{
			$barl = $this->barl;
			$barr = $this->barr;
			$bar = $this->bar;
			return ($perc ? "<div style='width: 100%'><div style='background-image: url($barl); width: 5px; height: 14px; float: left;'></div><div style='background-image: url($bar); width: ".min(intval($perc), 90)."%; height: 14px; float: left;'></div><div style='background-image: url($barr); width: 5px; height: 14px; float: left;'></div></div>" : "");
		}
	}


	function sc_optionbutton($parm='')
	{
		return ($this->var['poll_allow_multiple'] ? "<input type='checkbox' name='votea[]' value='$this->answerCount' />" : "<input type='radio' name='votea' value='".$this->answerCount."' />");
	}


	/**
	 * Caption a template section hands to {@see e_render::tablerender()}.
	 *
	 * Absent 'caption' falls back to $default; an empty one is honoured, so the
	 * wrapper renders with no heading. The caption resolves against the poll
	 * this batch currently holds, so {@see poll_shortcodes::setVars()} first.
	 *
	 * @param array $tmpl $POLL_TEMPLATE, from {@see e107::getTemplate()}
	 * @param string $key section of $tmpl the caption belongs to
	 * @param string $default caption rendered before the section could set its own
	 * @return string
	 */
	public function caption($tmpl, $key, $default)
	{
		if(!isset($tmpl[$key]['caption']))
		{
			return $default;
		}

		return e107::getParser()->parseTemplate($tmpl[$key]['caption'], true, $this);
	}


	function sc_question($parm = "")
	{
		$tp = e107::getParser();
		return $tp->toHTML($this->var['poll_title'], true, $tp->shortcodeModifiersForAuthor('TITLE', varset($this->var['poll_admin_id'], 0)));
	}


	function sc_answer($parm='')
	{
		$frm = e107::getForm();
		$opt = array('label'=> $this->sc_option());

		if(empty($this->var['poll_allow_multiple']))
		{
			return $frm->radio('votea', $this->answerCount,false, $opt);
		}
		else
		{
			return $frm->checkbox('votea[]', $this->answerCount,false, $opt);
		}

	}


	function sc_submitbutton($parm=null)
	{

		if (('preview' == $this->pollType || $this->pollPreview == true) && strpos(e_REQUEST_SELF, "forum") === false)
		{
			return "<input class='button btn btn-default btn-secondary e-tip' type='button' name='null' title='".LAN_SUBMIT."' value='".LAN_SUBMIT."' />";
		}

		return "<input class='button btn btn-primary' type='submit' name='pollvote' value='".LAN_SUBMIT."' />";
				// disable submit when previewing the poll or when NOT viewing the poll in the forum
	}


	function sc_vote_total($parm=null)
	{

		return POLLAN_31.": ".intval($this->pollVoteTotal);
	}


	function sc_comments($parm=null)
	{
		return ($this->var['poll_comment'] ? " <a href='".e_HTTP."comment.php?comment.poll.".$this->var['poll_id']."'>".LAN_COMMENTS.": ".$this->pollCommentTotal."</a>" : "");

	}
}



/*
e107::js('inline', '

	function setcook(pollid){
		var name = "poll_"+pollid;
		var date = new Date();
		var value = pollid;
		date.setTime(date.getTime()+(365*24*60*60*1000));
		var expires = "; expires="+date.toGMTString();
		document.cookie = name+"="+value+expires+"; path=/";
	}
		');*/



