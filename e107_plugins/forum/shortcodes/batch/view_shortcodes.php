<?php
/*
 * Copyright e107 Inc e107.org, Licensed under GNU GPL (http://www.gnu.org/licenses/gpl.txt)
 *
 * Forum plugin - view shortcodess
 *
*/

if(!defined('e107_INIT'))
{
	exit;
}


class plugin_forum_view_shortcodes extends e_shortcode
{

	protected $e107;
	protected $defaultImgAttachSize = false;
	public $pref;
	public $param;


	// $param is sent from nfp menu.

	function __construct()
	{

		parent::__construct();
		$this->e107 = e107::getInstance();
		require_once(e_PLUGIN . "forum/forum_class.php");
		$this->forum = new e107forum();

		$this->pref = (array) e107::pref('forum');

		$this->defaultImgAttachSize = e107::pref('forum', 'maxwidth', false); // don't resize here if set to 0.
	}


	/**
	 * v2.1.5 - Start of Shortcode rewrite rewrite for use throughout all of the forum plugin..
	 * return 1 piece of data. (ie. no combining of titles and urls unless absolutely required)
	 * @param $this- >var - table data.
	 * @param $this- >param - dynamic control of shortcode via menu configuration.
	 * Only by nfp menu at this time.
	 */

	// @todo new post shortcodes

	function sc_post_url($parm = null)
	{

		$url = e107::url('forum', 'topic', $this->var, array(
			'query' => array(
				'f'  => 'post',
				'id' => intval($this->var['post_id']) // proper page number
			),
		));

		return $url;
	}

	function sc_post_datestamp($parm = null)
	{

		return $this->sc_threaddatestamp('relative');
	}

	function sc_post_topic($parm = null)
	{

		return $this->sc_threadname($parm);
	}

	function sc_post_content($parm = null)
	{

		$tp = e107::getParser();
		$pref = e107::getPref();
		$post = strip_tags($tp->toHTML(e107forum::withoutHiddenBlocks($this->var['post_entry']), true, 'emotes_off, no_make_clickable', '', $pref['menu_wordwrap']));

		// A template parm wins over the menu preference, which newforumposts_menu
		// always fills in, so testing the preference first would never reach it.
		$length = !empty($parm['truncate']) ? (int) $parm['truncate'] : (int) varset($this->param['nfp_characters'], 120);
		$postfix = !empty($parm['postfix']) ? $parm['postfix'] : varset($this->param['nfp_postfix'], '...');

		return $tp->truncate($post, $length, $postfix);
	}

	function sc_post_author_name($parm = null)
	{

		return $this->sc_poster();
	}

	/**
	 * The post's author, or the last poster where the row is a topic, as in a New Forum Posts layout of a theme's own.
	 *
	 * @example {POST_AUTHOR_AVATAR: shape=circle}
	 */
	function sc_post_author_avatar($parm = null)
	{
		$isTopicRow = array_key_exists('thread_lastuser_userimage', (array) $this->postInfo);

		return e107::getParser()->toAvatar($isTopicRow ? $this->topicMember('thread_lastuser') : $this->postInfo, $parm);
		//	return $this->sc_avatar($parm);
	}

	// @todo new thread/topic shortcodes

	function sc_topic_name($parm = null)
	{

		return $this->sc_threadname($parm);
	}


	function sc_topic_author_name($parm = null)
	{

		if(!empty($this->var['thread_user_username']))
		{
			return "<a href='" . e107::getUrl()->create('user/profile/view', array('name' => $this->postInfo['thread_user_username'], 'id' => $this->postInfo['thread_user'])) . "'>" . e107::getParser()->attributeValue($this->postInfo['thread_user_username']) . "</a>";
		}
		elseif(!empty($this->postInfo['thread_user_anon']))
		{
			return '<b>' . e107::getParser()->attributeValue($this->postInfo['thread_user_anon']) . '</b>';
		}
	}


	function sc_topic_author_url($parm = null)
	{

		if(empty($this->var['thread_user_username']) || empty($this->var['thread_user']))
		{
			return '';
		}

		return e107::getUrl()->create('user/profile/view', array('name' => $this->var['thread_user_username'], 'id' => $this->var['thread_user']));
	}


	function sc_topic_author_avatar($parm = null)
	{

		return e107::getParser()->toAvatar($this->topicMember('thread_user'), $parm);
		//	return $this->sc_avatar($parm);
	}


	/**
	 * @param string $field thread_user for the topic's starter, thread_lastuser for its last poster
	 * @return array the member under the user table's field names
	 */
	private function topicMember($field)
	{
		return array(
			'user_id'           => $this->var[$field],
			'user_name'         => varset($this->var[$field . '_username']),
			'user_image'        => varset($this->var[$field . '_userimage']),
			'user_currentvisit' => varset($this->var[$field . '_usercurrentvisit'])
		);
	}


	function sc_topic_url($parm = null)
	{

		return e107::url('forum', 'topic', $this->var);
	}

	function sc_topic_views($parm = null)
	{
		$val = ($this->var['thread_views']) ? $this->var['thread_views'] : '0';
		
		if(!empty($parm['raw']))
		{
			return $val;
		}
		
		return e107::getParser()->toBadge($val);
	}


	function sc_topic_replies($parm = null)
	{
		$val = ($this->var['thread_total_replies']) ? $this->var['thread_total_replies'] : '0';

		if(!empty($parm['raw']))
		{
			return $val;
		}

		return e107::getParser()->toBadge($val);
	}

	/**
	 * @param string $parm ['format'] short|long|forum|relative
	 * @return string HTML
	 * @example {TOPIC_DATESTAMP: format=relative}
	 */
	function sc_topic_datestamp($parm = null)
	{

		$mode = empty($parm['format']) ? 'forum' : $parm['format'];

		return e107::getParser()->toDate($this->var['thread_datestamp'], $mode);
	}


	/**
	 * @param string $parm ['format'] short|long|forum|relative
	 * @return string
	 * @example {TOPIC_LASTPOST_DATE: format=relative}
	 */
	function sc_topic_lastpost_date($parm = null)
	{

		if(empty($this->var['thread_total_replies']))
		{
			return '';
		}


		$mode = empty($parm['format']) ? 'forum' : $parm['format'];

		return e107::getParser()->toDate($this->var['thread_lastpost'], $mode);
	}


	function sc_topic_lastpost_author($parm = null)
	{

		if($this->var['thread_views'] && !empty($this->var['thread_total_replies']))
		{

			if(!empty($this->var['thread_lastuser_username']))
			{
				$url = e107::getUrl()->create('user/profile/view', array('id' => $this->var['thread_lastuser'], 'name' => $this->var['thread_lastuser_username']));

				return "<a href='{$url}'>" . e107::getParser()->attributeValue($this->var['thread_lastuser_username']) . "</a>";
			}
			elseif($this->var['thread_lastuser_anon'])
			{
				return e107::getParser()->attributeValue($this->var['thread_lastuser_anon']);
			}
			else
			{
				return LAN_FORUM_1015;

			}
		}

		return ' - ';

	}


	function sc_topic_icon($parm = null)
	{

		$newflag = (USER && defined('USERLV') && ($this->var['thread_lastpost'] > USERLV) && !in_array($this->var['thread_id'], $this->forum->threadGetUserViewed()));

		$ICON = ($newflag ? defset('IMAGE_new') : defset('IMAGE_nonew'));

		if($this->var['thread_total_replies'] >= vartrue($this->pref['popular'], 10))
		{
			$ICON = ($newflag ? defset('IMAGE_new_popular') : defset('IMAGE_nonew_popular'));
		}
		elseif(empty($this->var['thread_total_replies']) && defined('IMAGE_noreplies'))
		{
			$ICON = defset('IMAGE_noreplies');
		}

		if($this->var['thread_sticky'] == 1)
		{
			$ICON = ($this->var['thread_active'] ? defset('IMAGE_sticky') : defset('IMAGE_stickyclosed'));
		}
		elseif($this->var['thread_sticky'] == 2)
		{
			$ICON = defset('IMAGE_announce');
		}
		elseif(!$this->var['thread_active'])
		{
			$ICON = defset('IMAGE_closed');
		}

		return $ICON;
	}


	// @todo new forum shortcodes

	function sc_forum_name($parm = null)
	{

		if(substr($this->var['forum_name'], 0, 1) === '*')
		{
			$this->var['forum_name'] = (string) substr($this->var['forum_name'], 1);
		}

		$this->var['forum_name'] = e107::getParser()->toHTML(e107::getParser()->storedHtmlWithoutScript($this->var['forum_name'], false), true, 'no_hook');

		return $this->var['forum_name'];
	}

	function sc_forum_url($parm = null)
	{

		return e107::url('forum', 'forum', $this->var);
	}


	// More sc_topic_xxxxx and sc_forum_xxxx in the same format.

	// ---------------------------------------


	function sc_breadcrumb()
	{
		// No $force: e_form::breadcrumb() returns null on THEME_VERSION 2.3 so that
		// the theme's own {---BREADCRUMB---} stays the only trail on the page.
		return e107::getForm()->breadcrumb(e107::breadcrumb());
	}

	function sc_backlink()
	{
		// No $force: e_form::breadcrumb() returns null on THEME_VERSION 2.3 so that
		// the theme's own {---BREADCRUMB---} stays the only trail on the page.
		return e107::getForm()->breadcrumb(e107::breadcrumb());
	}

	function sc_top($parm = '')
	{

		$text = ($parm === 'caret') ? "<span class='caret'></span>" : LAN_FORUM_2030;

		return "<a href='" . e_SELF . '?' . e_QUERY . "#top' onclick=\"window.scrollTo(0,0);\">" . $text . '</a>';
	}


	/**
	 * @example {JOINED: dateformat=relative} - long|short|relative
	 */
	function sc_joined($parm = null)
	{

		$gen = e107::getDate();
		if(!empty($this->postInfo['post_user']))
		{

			if(empty($parm['dateformat']))
			{
				return LAN_FORUM_2031 . ': ' . $gen->convert_date($this->postInfo['user_join'], 'forum') . '<br />';
			}
			else
			{
				return LAN_FORUM_2031 . ': ' . $gen->convert_date($this->postInfo['user_join'], $parm['dateformat']) . '<br />';
			}
		}
	}


	function sc_threaddatestamp($parm = '')
	{


		if(empty($this->postInfo['post_datestamp']))
		{
			return null;
		}

		$gen = e107::getDate();

		if($parm === 'relative')
		{
			return $gen->computeLapse($this->postInfo['post_datestamp'], time(), false, true, 'short');
		}

		// XXX what is this line meant to do?
		// $text = "<a id='post_{$this->postInfo['post_id']}' href='".$this->e107->url->create('forum/thread/post', array('name' => $this->postInfo['thread_name'], 'thread' => $this->postInfo['post_thread'], 'id' => $this->postInfo['post_id']))."'>".IMAGE_post."</a> ";
		return $gen->convert_date($this->postInfo['post_datestamp'], 'forum');
	}

	function sc_postid()
	{

		return !empty($this->postInfo['post_id']) ? $this->postInfo['post_id'] : null;
	}

	/* Preferred - as {POST} may conflict with other shortcodes */
	function sc_thread_text($parm = null)
	{

		return $this->sc_post($parm = null);
	}

	/**
	 * @deprecated - use {THREAD_TEXT}
	 */
	function sc_post($parm = null)
	{

		if(empty($this->postInfo['post_entry']))
		{
			return null;
		}

		//	return print_a($this->postInfo['post_entry'],true);
		$emote = (isset($this->postInfo['post_options']['no_emote']) ? ',emotes_off' : '');

		$uclass = (!empty($this->postInfo['user_class'])) ? $this->postInfo['user_class'] : 0;

		return e107::getParser()->toHTML($this->postInfo['post_entry'], true, 'USER_BODY' . $emote, 'class:' . $uclass);
	}

	function sc_postdeleted()
	{

		if(!empty($this->postInfo['post_status']))
		{
			$info = e107::unserialize($this->postInfo['post_options']);

			return "
			" . LAN_FORUM_2037 . ": {$info['deldate']}<br />
			" . LAN_FORUM_2038 . ": {$info['delreason']}
			";
			//	$ret = '<pre>'.print_r($info, true).'</pre>';
		}
	}


	function sc_attachments($parm = array())
	{

		$tp = e107::getParser();

		if(!empty($this->postInfo['post_attachments']))
		{
			require_once(e_PLUGIN . 'forum/forum_attachments.php');

			$baseDir = $this->forum->getAttachmentPath($this->postInfo['post_user']);

			$images = array();
			$txt = '';

			$attachArray = forum_attachments::asServed(e107::unserialize($this->postInfo['post_attachments']));

			$thumbAtt = (!empty($this->defaultImgAttachSize)) ? array('w' => $this->defaultImgAttachSize, 'x' => 1) : null;

			//print_a($attachArray);

			foreach($attachArray as $type => $vals)
			{
				foreach($vals as $key => $file)
				{
					$name = forum_attachments::label($file, $tp);

					$file = forum_attachments::fileName($file);

					switch($type)
					{
						case "file":

							$url = e_REQUEST_SELF . "?id=" . $this->postInfo['post_id'] . "&amp;dl=" . rawurlencode((string) $key);

							$saveicon = (deftrue('FONTAWESOME')) ? 'fa-save' : 'icon-save.glyph';
							$saveicon = e107::getParser()->toGlyph($saveicon, false);

							if(defset("BOOTSTRAP"))
							{
								$txt .= "<a class='forum-attachment-file btn btn-sm btn-default btn-secondary' href='" . $url . "'>" . $saveicon . " {$name}</a><br />";
							}
							else
							{
								$txt .= IMAGE_attachment . " <a href='" . $url . "'>{$name}</a><br />";
							}

							break;

						case 'img': //Always use thumb to hide the hash.


							//	return $baseDir.$file;
							if(file_exists($baseDir . $file))
							{
								$thumb = $tp->attributeValue($tp->thumbUrl($baseDir . $file, $thumbAtt, true));
								$full = $tp->attributeValue($tp->thumbUrl($baseDir . $file, 'w=0&x=1', true));

								//TODO Use jQuery zoom instead.

								$inc = (vartrue($parm['modal'])) ? "data-modal-caption=\"" . $name . "\" data-target='#uiModal' data-bs-target='#uiModal' " : "";
								$images[] = "<a  {$inc} rel='external' href='{$full}' data-bs-toggle='modal' class='forum-attachment-image e-modal' ><img class='thumbnail' src='{$thumb}' alt='' /></a>";
							}
							elseif(ADMIN)
							{
								$images[] = "Missing File: " . $tp->toAttribute($baseDir . $file, true);
							}


							break;
					}

				}

			}

			if(count($images))
			{
				if(deftrue('BOOTSTRAP'))
				{

					return "<ul class='thumbnails list-unstyled list-inline'><li>" . implode("</li><li>", $images) . "</li></ul>" . vartrue($txt);
				}
				else
				{
					return implode("<br />", $images) . "<br />" . vartrue($txt);
				}
			}

			return $txt;
		}

	}

	function sc_privmessage()
	{

		if(e107::isInstalled('pm') && ($this->postInfo['post_user'] > 0))
		{
			return e107::getParser()->parseTemplate("{SENDPM={$this->postInfo['post_user']}}");
		}
	}

	function sc_avatar($opts = null)
	{

		return e107::getParser()->toAvatar($this->postInfo, $opts);
		// return $tp->parseTemplate("{USER_AVATAR=".$this->postInfo['user_image']."}", true);
	}

	function sc_anon_ip()
	{

		if(!empty($this->postInfo['post_user_anon']) && (ADMIN || deftrue('MODERATOR')))
		{
			return e107::getIPHandler()->ipDecode($this->postInfo['post_ip']);
		}
	}

	function sc_ip()
	{

		if((ADMIN || deftrue('MODERATOR')) && empty($this->postInfo['user_admin']) && !empty($this->postInfo['post_ip']))
		{
			return e107::getIPHandler()->ipDecode($this->postInfo['post_ip']);
		}

	}

	function sc_poster()
	{

		if(!empty($this->postInfo['user_name']))
		{
			return "<a href='" . e107::getUrl()->create('user/profile/view', array('name' => $this->postInfo['user_name'], 'id' => $this->postInfo['post_user'])) . "'>" . e107::getParser()->attributeValue($this->postInfo['user_name']) . "</a>";
		}
		elseif(!empty($this->postInfo['post_user_anon']))
		{
			return '<b>' . e107::getParser()->attributeValue($this->postInfo['post_user_anon']) . '</b>';
		}

	}

	function sc_emailimg()
	{

		if(!USER || empty($this->postInfo['user_name']) || empty($this->postInfo['user_email']) || $this->postInfo['user_hideemail'])
		{
			return '';
		}

		return "<a href='mailto:" . e107::getParser()->attributeValue($this->postInfo['user_email']) . "'>" . defset('IMAGE_email') . "</a>";

	}

	function sc_emailitem()
	{

		if(!empty($this->postInfo['thread_start']))
		{
			return e107::getParser()->parseTemplate("{EMAIL_ITEM=" . LAN_FORUM_2044 . "^plugin:forum.{$this->postInfo['post_thread']}}");
		}
	}

	function sc_printitem()
	{

		if(!empty($this->postInfo['thread_start']))
		{
			return e107::getParser()->parseTemplate("{PRINT_ITEM=" . LAN_FORUM_2045 . "^plugin:forum.{$this->postInfo['post_thread']}}");
		}
	}

	function sc_signature($parm = '')
	{

		if(!USER)
		{
			return '';
		}

		static $forum_sig_shown;
		if(!empty($this->pref['sig_once']))
		{
			$_tmp = 'forum_sig_shown_' . $this->postInfo['post_user'];
			if(e107::getRegistry($_tmp))
			{
				return '';
			}
			e107::setRegistry($_tmp, 1);
		}

		$tp = e107::getParser();

		if($parm == 'clean')
		{
			return ($this->postInfo['user_signature'] ? trim($tp->toHTML($this->postInfo['user_signature'], true)) : "");
		}


		return (!empty($this->postInfo['user_signature']) ? "<br /><hr style='width:15%; text-align:left' /><span class='smalltext'>" . trim($tp->toHTML($this->postInfo['user_signature'], true)) . '</span>' : '');
	}

	function sc_profileimg()
	{

		if(USER && !empty($this->postInfo['user_name']))
		{
			return e107::getParser()->parseTemplate("{PROFILE={$this->postInfo['post_user']}}");
		}
	}

	function sc_posts()
	{

		if(!empty($this->postInfo['post_user']))
		{
			return LAN_FORUM_2032 . ': ' . (int) $this->postInfo['user_plugin_forum_posts'] . '<br />';
		}
	}

	function sc_visits()
	{

		if(!empty($this->postInfo['user_name']) && isset($this->postInfo['user_visits']))
		{
			return LAN_FORUM_2033 . ': ' . ($this->postInfo['user_visits']) . '<br />';
		}
	}

	function sc_customtitle()
	{

		if(!empty($this->postInfo['user_customtitle']))
		{
			return e107::getParser()->toHTML(e107::getParser()->storedHtmlWithoutScript($this->postInfo['user_customtitle'], false)) . '<br />';
		}
	}

	function sc_website()
	{

		if(!empty($this->postInfo['user_homepage']))
		{
			return LAN_FORUM_2034 . ': ' . $this->postInfo['user_homepage'] . '<br />';
		}
	}

	function sc_websiteimg()
	{

		if(!empty($this->postInfo['user_homepage']) && $this->postInfo['user_homepage'] !== 'http://')
		{
			return "<a href='{$this->postInfo['user_homepage']}'>" . defset('IMAGE_website') . '</a>';
		}
	}

	function sc_editimg()
	{

		if(USER && !empty($this->postInfo['post_user']) && $this->postInfo['post_user'] == USERID && $this->var['thread_active'])
		{
			$page= (varset($_GET['p']) ? (int)$_GET['p'] : 1);
			$qry = array('f' => 'edit', 'id' => $this->postInfo['post_thread'], 'post' => $this->postInfo['post_id'], 'p' => $page);
			$editURL = e107::url('forum', 'post', null, array('query' => $qry));

			return "<a class='e-tip' href='" . $editURL . "' title=\"" . LAN_EDIT . "\">" . IMAGE_edit . '</a> ';
		}
	}

	function sc_quoteimg()
	{

		if(isset($this->postInfo['post_forum']) && $this->forum->checkperm($this->postInfo['post_forum'], 'post'))
		{
			$qry = array('f' => 'quote', 'id' => $this->postInfo['post_thread'], 'post' => $this->postInfo['post_id']);
			$quoteURL = e107::url('forum', 'post', null, array('query' => $qry));

			return "<a class='e-tip' href='" . $quoteURL . "' title=\"" . LAN_FORUM_2041 . "\">" . IMAGE_quote . '</a> ';
		}
	}

	function sc_reportimg()
	{

		if(USER && !empty($this->postInfo['post_thread']))
		{
			$qry = array('f' => 'report', 'id' => $this->postInfo['post_thread'], 'post' => $this->postInfo['post_id']);
			$reportURL = e107::url('forum', 'post', null, array('query' => $qry));

			return "<a class='e-tip' href='" . $reportURL . "' title=\"" . LAN_FORUM_2046 . "\">" . IMAGE_report . '</a> ';
		}
	}

	function sc_rpg()
	{

		if(!function_exists('rpg'))
		{
			return null;
		}

		return rpg($this->postInfo['user_join'], $this->postInfo['user_plugin_forum_posts']);
	}

	function sc_memberid()
	{

		if(empty($this->postInfo['post_user']))
		{
			return false;
		}

		return "<span class='smalltext'>" . LAN_FORUM_2035 . ' #' . $this->postInfo['post_user'] . '</span>';
	}

	function sc_level($parm = null)
	{

		if(isset($this->pref['ranks']) && empty($this->pref['ranks']))
		{
			return false;
		}


		if(empty($this->postInfo['post_user']))
		{
			return '';
		}

		$rankInfo = e107::getRank()->getRanks($this->postInfo['post_user']);
		// FIXME - level handler!!!

		//	print_a($rankInfo);


		if($parm == 'badge')
		{
			if(!empty($rankInfo['name']))
			{
				return "<span class='label label-info'>" . $rankInfo['name'] . "</span>";
			}
		}

		if(!$parm)
		{
			$parm = 'name';
		}


		switch($parm)
		{

			case 'userid' :
				return $this->sc_memberid();
				break;

			case 'special':
				if(isset($rankInfo['special']))
				{
					return $rankInfo['special'];
				}
				if($this->forum->isModerator($this->postInfo['post_user']))
				{
					return "<div class='spacer'>" . IMAGE_rank_moderator_image . '</div>';
				}

				return '';
				break;

			case 'glyph':
				$text = "";
				$tp = e107::getParser();
				for($i = 0; $i < $rankInfo['value']; $i++)
				{
					$text .= $tp->toGlyph('fa-star');
				}

				return $text;
				break;

			default:
				return varset($rankInfo[$parm], '');
				break;
		}
	}

	function sc_modoptions()
	{

		if(deftrue('MODERATOR'))
		{
			return showmodoptions();
		}
	}

	function sc_lastedit()
	{

		if(!empty($this->postInfo['post_edit_datestamp']))
		{
			return e107::getDate()->convert_date($this->postInfo['post_edit_datestamp'], 'forum');
		}
	}

	function sc_lasteditby($parm = '')
	{

		if(isset($this->postInfo['edit_name']))
		{
			$name = e107::getParser()->attributeValue($this->postInfo['edit_name']);

			if($parm == 'link')
			{
				$url = e107::getUrl()->create('user/profile/view', array('name' => $this->postInfo['edit_name'], 'id' => $this->postInfo['post_edit_user']));

				return "<a href='{$url}'>{$name}</a>";
			}

			return $name;
		}
	}

	function sc_poll()
	{

		if(isset($this->postInfo['thread_start']) && ($this->postInfo['thread_start'] == 1))
		{
			global $pollstr;

			return $pollstr;
		}
	}

	function sc_newflag()
	{

		// Defined in case an indicator is required
		return '';
	}

	function sc_usercombo()
	{

		$tp = e107::getParser();

		//	$text2 = $this->sc_level('special');
		//	$text .= $this->sc_level('pic');
		$uid = (int) $this->postInfo['post_user'];
		$ue = $tp->parseTemplate("{USER_EXTENDED=location.text_value".$uid."}", true);
		$username = (empty($this->postInfo['user_name'])) ? LAN_ANONYMOUS : $this->postInfo['user_name'];

		$userUrl = empty($this->postInfo['post_user']) ? '#' : e107::getUrl()->create('user/profile/view', array('user_id' => $this->postInfo['post_user'], 'user_name' => $username));
		// e_HTTP.'user.php?id.'.$this->postInfo['post_user']
		$text = '<div class="btn-group ">

    <a class="btn btn-default btn-secondary btn-sm btn-small" href="' . $userUrl . '">' . $tp->attributeValue($username) . '</a>
    <button class="btn btn-default btn-secondary btn-sm btn-small dropdown-toggle" data-toggle="dropdown" data-bs-toggle="dropdown">
    <span class="caret"></span>
    </button>
    <ul class="dropdown-menu left">
    ';

		$text .= "<li><a class='dropdown-item' href='#'>" . $this->sc_level('userid') . "</a></li>";
		$text .= "<li><a class='dropdown-item' href='#'>" . $this->sc_joined() . "</a></li>";
		if($ue)
		{
			$text .= "<li><a class='dropdown-item' hre='#'>" . $ue . "</a></li>";
		}
		$text .= "<li><a class='dropdown-item' href='#'>" . $this->sc_posts() . "</a></li>";


		if(e107::isInstalled('pm') && ($this->postInfo['post_user'] > 0))
		{
			if($pmButton = $tp->parseTemplate("{SENDPM: user=" . $this->postInfo['post_user'] . "&glyph=envelope&class=pm-send}", true))
			{
				$text .= "<li class='divider'><hr class='dropdown-divider'></li>";
				$text .= "<li class='dropdown-item'>" . $pmButton . "</li>";
			}

			// $text .= "<li><a href='".e_PLUGIN_ABS."pm/pm.php?send.{$this->postInfo['post_user']}'>".$tp->toGlyph('envelope')." ".LAN_FORUM_2036." </a></li>";
		}

		if($website = $this->sc_website())
		{
			$text .= "<li class='dropdown-item'>" . $website . "</li>";
		}

//	{EMAILIMG}
//	{WEBSITEIMG}

		$text .= "</ul>
	</div>";


		return $text;
	}


	function sc_postoptions()
	{

		$tp = e107::getParser();
		$threadID = !empty($this->postInfo['post_thread']) ? $this->postInfo['post_thread'] : 0;
		$postID = !empty($this->postInfo['post_id']) ? $this->postInfo['post_id'] : 0;
		$page= (varset($_GET['p']) ? (int)$_GET['p'] : 1);
		// {EMAILITEM} {PRINTITEM} {REPORTIMG}{EDITIMG}{QUOTEIMG}

		$text = '<div class="btn-group pull-right float-right float-end">
    		<button class="btn btn-default btn-secondary btn-sm btn-small dropdown-toggle" data-toggle="dropdown" data-bs-toggle="dropdown">
    		' . LAN_FORUM_8013 . '
    	    ';

		if(defined('BOOTSTRAP') && BOOTSTRAP !== 4)
		{
			$text .= '<span class="caret"></span>';
		}

		$text .= '
    		</button>
    		<ul class="dropdown-menu dropdown-menu-right dropdown-menu-end text-right text-end">';


		$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . e_HTTP . "email.php?plugin:forum." . $threadID . "'>" . LAN_FORUM_2044 . " " . $tp->toGlyph('fa-envelope') . "</a></li>";
		$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . e_HTTP . "print.php?plugin:forum." . $threadID . "'>" . LAN_FORUM_2045 . " " . $tp->toGlyph('fa-print') . "</a></li>"; // FIXME

		if(USER) // Report
		{
			$urlReport = e107::url('forum', 'post') . "?f=report&amp;id=" . $threadID . "&amp;post=" . $postID;
			//	$urlReport = $this->e107->url->create('forum/thread/report', "id={$threadID}&post={$postID}");
			$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . $urlReport . "'>" . LAN_FORUM_2046 . " " . $tp->toGlyph('fa-flag') . "</a></li>";
		}

		// Edit
		if((USER && isset($this->postInfo['post_user']) && $this->postInfo['post_user'] == USERID && $this->var['thread_active']))
		{


			//$url = e107::url('forum', 'post') . "?f=edit&amp;id=" . $threadID . "&amp;post=" . $postID;
			$url = e107::url('forum', 'post') . "?f=edit&amp;id=" . $threadID . "&amp;post=" . $postID . "&amp;p=".$page;
			//$url = e107::getUrl()->create('forum/thread/edit', array('id' => $threadID, 'post'=>$postID));
			$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . $url . "'>" . LAN_EDIT . " " . $tp->toGlyph('fa-edit') . "</a></li>";

		}

		/* Delete own post: only when it is the last post in the thread, is not the
		 * opening post, and the thread is still active. Moderators get their own
		 * delete entry further down, so skip this one for them to avoid a duplicate. */
		if($this->thisIsTheLastPost && USER && $this->thread->threadInfo['thread_lastuser'] == USERID && !defset('MODERATOR') && $this->var['thread_active'] && empty($this->postInfo['thread_start']))
		{
			$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . e_REQUEST_URI . "' data-forum-action='deletepost'  data-confirm='" . LAN_JSCONFIRM . "' data-forum-post='" . $postID . "'>" . LAN_DELETE . " " . $tp->toGlyph('fa-trash') . "</a></li>";
		}

		if(isset($this->postInfo['post_forum']) && $this->forum->checkperm($this->postInfo['post_forum'], 'post'))
		{
			$url = e107::url('forum', 'post') . "?f=quote&amp;id=" . $threadID . "&amp;post=" . $postID;
			//$url = e107::getUrl()->create('forum/thread/quote', array('id' => $threadID, 'post'=>$postID));
			$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . $url . "'>" . LAN_FORUM_2041 . " " . $tp->toGlyph('fa-share-alt') . "</a></li>";

			//	$text .= "<li class='text-right float-right'><a href='".e107::getUrl()->create('forum/thread/quote', array('id' => $postID))."'>".LAN_FORUM_2041." ".$tp->toGlyph('share-alt')."</a></li>";
		}


		if(defset('MODERATOR'))
		{
			$text .= "<li role='presentation' class='divider'><hr class='dropdown-divider'></li>";
			$type = ($this->postInfo['thread_start']) ? 'thread' : 'Post';

			//	print_a($this->postInfo);

			if((USER && isset($this->postInfo['post_user']) && $this->postInfo['post_user'] != USERID && $this->var['thread_active']))
			{

				//$url = e107::url('forum', 'post') . "?f=edit&amp;id=" . $threadID . "&amp;post=" . $postID;
				$url = e107::url('forum', 'post') . "?f=edit&amp;id=" . $threadID . "&amp;post=" . $postID . "&amp;p=".$page;
				// $url = e107::getUrl()->create('forum/thread/edit', array('id' => $threadID, 'post'=>$postID));

				$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . $url . "'>" . LAN_EDIT . " " . $tp->toGlyph('fa-edit') . "</a></li>";
			}

			// only show delete button when post is not the initial post of the topic
			//	if(!$this->forum->threadDetermineInitialPost($postID))
			if(empty($this->postInfo['thread_start']))
			{
				$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . e_REQUEST_URI . "' data-forum-action='deletepost' data-confirm='" . LAN_JSCONFIRM . "'  data-forum-post='" . $postID . "'>" . LAN_DELETE . " " . $tp->toGlyph('fa-trash') . "</a></li>";
			}

			if($type == 'thread')
			{
				$url = e107::url('forum', 'move', array('thread_id' => $threadID));
				$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . $url . "'>" . LAN_FORUM_2042 . " " . $tp->toGlyph('fa-arrows') . "</a></li>";
			}
			elseif(e_DEVELOPER === true) //TODO
			{
				$text .= "<li class='text-right text-end'><a class='dropdown-item' href='" . e107::url('forum', 'split', array('thread_id' => $threadID, 'post_id' => $postID)) . "'>" . LAN_FORUM_2043 . " " . $tp->toGlyph('fa-cut') . "</a></li>";

			}
		}


		$text .= '
		</ul>
		</div>';

		return $text;


	}

//---- SHORTCODES CONVERTED FROM $tVars....
	function sc_threadname($parm = null)
	{

		return e107forum::threadNameHtml($this->var['thread_name'], e107::getParser(), e107::getBB());
	}

	function sc_nextprev()
	{

		global $thread;

		if(!is_object($thread))
		{
			return null;
		}

		$prev = $this->forum->threadGetNextPrev('prev', $thread->threadId, $this->var['forum_id'], $this->var['thread_lastpost']);
		$next = $this->forum->threadGetNextPrev('next', $thread->threadId, $this->var['forum_id'], $this->var['thread_lastpost']);

		$options = array();

		if($prev !== false)
		{
			$options[] = "<a class='btn btn-default btn-secondary btn-sm btn-small' href='" . e107::url('forum', 'topic', $prev) . "'>&laquo; " . LAN_FORUM_2001 . "</a>";
		}
		if($next !== false)
		{
			$options[] = "<a class='btn btn-default btn-secondary btn-sm btn-small' href='" . e107::url('forum', 'topic', $next) . "'>" . LAN_FORUM_2002 . " &raquo;</a>";
		}

//----	$tVars->NEXTPREV = implode(" | ", $options);
		return implode(" | ", $options);
	}


	function sc_track()
	{

		if(!empty($this->pref['track']) && USER)
		{
			// BC Fix for old template.
			if(!defined('IMAGE_track'))
			{
				define('IMAGE_track', '<img src="' . img_path('track.png') . '" alt="' . LAN_FORUM_4009 . '" title="' . LAN_FORUM_4009 . '" class="icon S16 action" />');
			}

			if(!defined('IMAGE_untrack'))
			{
				define('IMAGE_untrack', '<img src="' . img_path('untrack.png') . '" alt="' . LAN_FORUM_4010 . '" title="' . LAN_FORUM_4010 . '" class="icon S16 action" />');
			}


			$img = (!empty($this->var['track_userid']) ? defset('IMAGE_track') : defset('IMAGE_untrack'));


			/*
				$url = $e107->url->create('forum/thread/view', array('id' => $thread->threadId), 'encode=0'); // encoding could break AJAX call

				$url = e107::url('forum','index');

				$tVars->TRACK .= "
						<span id='forum-track-trigger-container'>
						<a class='btn btn-default btn-sm btn-small e-ajax' data-target='forum-track-trigger' href='{$url}' id='forum-track-trigger'>{$img}</a>
						</span>
						<script>
						e107.runOnLoad(function(){
							$('forum-track-trigger').observe('click', function(e) {
								e.stop();
								new e107Ajax.Updater('forum-track-trigger-container', '{$url}', {
									method: 'post',
									parameters: { //send query parameters here
										'track_toggle': 1
									},
									overlayPage: $(document.body)
								});
							});
						}, document, true);
						</script>
				";*/


			$trackDiz = (varset($this->pref['track'], true)) ? LAN_FORUM_3040 : LAN_FORUM_3041;

//	$tVars->TRACK = "<a id='forum-track-button' href='#' title=\"".$trackDiz."\" data-token='".deftrue('e_TOKEN','')."' data-forum-insert='forum-track-button'  data-forum-post='".$thread->threadInfo['thread_forum_id']."' data-forum-thread='".$thread->threadInfo['thread_id']."' data-forum-action='track' name='track' class='e-tip btn btn-default' >".$img."</a>";
			return "<a id='forum-track-button' href='#' title=\"" . $trackDiz . "\" data-token='" . deftrue('e_TOKEN', '') . "' data-forum-insert='forum-track-button'  data-forum-post='" . $this->var['thread_forum_id'] . "' data-forum-thread='" . $this->var['thread_id'] . "' data-forum-action='track' name='track' class='e-tip btn btn-default btn-secondary' >" . $img . "</a>";

		}

		return '';
	}

	function sc_moderators()
	{

		$modUser = array();
		foreach($this->forum->modArray as $user)
		{
			$modUser[] = "<a href='" . e107::getUrl()->create('user/profile/view', $user) . "'>" . e107::getParser()->attributeValue($user['user_name']) . "</a>";
		}


		return LAN_FORUM_2003 . ": " . implode(', ', $modUser);

	}

	function sc_threadstatus()
	{

		return (!$this->var['thread_active'] ? LAN_FORUM_2004 : '');
	}


	function sc_gotopages()
	{

		global $thread;

		if(!is_object($thread))
		{
			e107::getDebug()->log('$thread was empty');

			return null;
		}


		if($thread->pages > 1)
		{
			if(!$thread->page)
			{
				$thread->page = 1;
			}

			// issue #3171 old method produced an invalid url: /forum/subforum/35/forum-topic/&p=2
			// moved additional parameter p= to the options/query array
			$url = e107::url('forum', 'topic', $this->var, array('query' => array('p' => '--FROM--'))); // . "&amp;p=[FROM]";

			$parms = "total={$thread->pages}&type=page&current={$thread->page}&url=" . urlencode($url) . "&caption=off&tmpl=default&navcount=4&glyphs=1";

			return e107::getParser()->parseTemplate("{NEXTPREV={$parms}}");
		}
	}


	function sc_buttons()
	{

		global $thread;
//----$tVars->BUTTONS = '';
		if($this->forum->checkPerm($this->var['thread_forum_id'], 'post') && $this->var['thread_active'])
		{
			// print_a($thread->threadInfo);
			$url = e107::url('forum', 'post') . "?f=rp&amp;id=" . $this->var['thread_id'] . "&amp;post=" . $thread->threadId;

//	$url = $e107->url->create('forum/thread/reply', array('id' => $thread->threadId));
			return "<a href='" . $url . "'>" . IMAGE_reply . "</a>";
		}
		if($this->forum->checkPerm($this->var['thread_forum_id'], 'thread'))
		{
			$ntUrl = e107::url('forum', 'post') . "?f=nt&amp;id=" . $this->var['thread_forum_id'];

//	$ntUrl = $e107->url->create('forum/thread/new', array('id' => $thread->threadInfo['thread_forum_id']));
			return "<a href='" . $ntUrl . "'>" . IMAGE_newthread . "</a>";
		}

		return '';
	}

//$tVars->BUTTONSX = forumbuttons($thread);

	function sc_buttonsx()
	{

		global $thread;

		if(!is_object($thread))
		{
			e107::getDebug()->log('$thread object is missing');
			return null;
		}

		$url = '';
		$options = array();

		if($this->forum->checkPerm($this->var['thread_forum_id'], 'post') && $this->var['thread_active'])
		{
			$url = e107::url('forum', 'post') . "?f=rp&amp;id=" . $this->var['thread_id'] . "&amp;post=" . $thread->threadId;
		}

		$replyUrl = "<a class='btn btn-primary" . ($url ? "" : " disabled") . "' "
			. ($url ? " data-forum-action='postreply'" : " data-toggle='tooltip' data-bs-toggle='tooltip' title='" . LAN_FORUM_0046 . "'
	style='cursor: not-allowed; pointer-events: all !important;'") . " href='" . ($url ?: "#") . "'>" . LAN_FORUM_2006 . "</a>" . ($url ? "" : "<span>&nbsp;</span>");

		if($this->forum->checkPerm($this->var['thread_forum_id'], 'thread'))
		{
			$ntUrl = e107::url('forum', 'post') . "?f=nt&amp;id=" . $this->var['thread_forum_id'];
			//	$ntUrl = e107::getUrl()->create('forum/thread/new', array('id' => $thread->threadInfo['thread_forum_id']));
			$options[] = " <a class='dropdown-item' href='" . $ntUrl . "'>" . LAN_FORUM_2005 . "</a>";
		}

//	$options[] = "<a href='" . e107::getUrl()->create('forum/thread/prev', array('id' => $thread->threadId)) . "'>".LAN_FORUM_1017." ".LAN_FORUM_2001."</a>";
//	$options[] = "<a href='" . e107::getUrl()->create('forum/thread/prev', array('id' => $thread->threadId)) . "'>".LAN_FORUM_1017." ".LAN_FORUM_2002."</a>";

//---- SIMILAR CODE AS SC_NEXTPREV!!!!!!!
		$prev = $this->forum->threadGetNextPrev('prev', $thread->threadId, $this->var['forum_id'], $this->var['thread_lastpost']);
		$next = $this->forum->threadGetNextPrev('next', $thread->threadId, $this->var['forum_id'], $this->var['thread_lastpost']);

		if($prev !== false)
		{
			$options[] = "<a class='dropdown-item' href='" . e107::url('forum', 'topic', $prev) . "'>" . LAN_FORUM_1017 . " " . LAN_FORUM_2001 . "</a>";
		}
		if($next !== false)
		{
			$options[] = "<a class='dropdown-item' href='" . e107::url('forum', 'topic', $next) . "'>" . LAN_FORUM_1017 . " " . LAN_FORUM_2002 . "</a>";
		}


		$text = '<div class="btn-group">
	   	' . $replyUrl . '
	    <button class="btn btn-primary dropdown-toggle" data-toggle="dropdown" data-bs-toggle="dropdown">
	    ';

		if(defined('BOOTSTRAP') && BOOTSTRAP !== 4)
		{
			$text .= '<span class="caret"></span>';
		}

		$text .= '
    	<span class="sr-only">Toggle Dropdown</span>
    	</button>
    	<ul class="dropdown-menu dropdown-menu-right dropdown-menu-end">
    	';

		foreach($options as $key => $val)
		{
			$text .= '<li>' . $val . '</li>';
		}

		$jumpList = $this->forum->forumGetAllowed();

		$text .= "<li class='divider'><hr class='dropdown-divider'></li>";

		foreach($jumpList as $key => $val)
		{
			$text .= '<li><a class="dropdown-item" href ="' . e107::url('forum', 'forum', $val) . '">' . LAN_FORUM_1017 . " " . e107::getParser()->storedHtmlWithoutScript($val['forum_name'], false) . '</a></li>';
		}

		$text .= '
    </ul>
    </div>';


		return $text;
	}

	/*---- Function redeclared, this one came directly from forum_viewtopic.php.....
	function sc_poll()
	{
		global $pollstr;
	return vartrue($pollstr);
	}
	----*/
	function sc_forumjump()
	{
		$jumpList = $this->forum->forumGetAllowed();
		$text = "<form method='post' action='" . e_SELF . "'><p>" . LAN_FORUM_1017 . ": <select name='forumjump' class='tbox'>";
//--	foreach ($jumpList as $key => $val)
		foreach($jumpList as $val)
		{
			$text .= "\n<option value='" . e107::url('forum', 'forum', $val) . "'>" . e107::getParser()->storedTextWithoutTags($val['forum_name']) . "</option>";
		}
		$text .= "</select> <input class='btn btn-default btn-secondary button' type='submit' name='fjsubmit' value='" . LAN_GO . "' /></p></form>";

		return $text;
	}

	function sc_message()
	{

		global $thread;

		if(!is_object($thread))
		{
			return null;
		}

		return $thread->message;
	}

	function sc_quickreply()
	{
		global $forum_quickreply;

		// Define which tinymce4 template should be used, depending if the current user is registered or a guest
		if(!deftrue('e_TINYMCE_TEMPLATE'))
		{
			define('e_TINYMCE_TEMPLATE', (USER ? 'member' : 'public')); // allow images / videos.
		}

		if($this->forum->checkPerm($this->var['thread_forum_id'], 'post') && $this->var['thread_active'])
		{
			//XXX Show only on the last page??
			if(!vartrue($forum_quickreply))
			{
				$urlParms = array('f' => 'rp', 'id' => $this->var['thread_id'], 'post' => $this->var['thread_id']);

				// Merged, so a theme that overrides forum_viewtopic_template.php without
				// declaring 'quickreply' still gets the core block instead of nothing.
				$template = e107::getTemplate('forum', 'forum_viewtopic', 'quickreply', true, true);

				if(empty($template))
				{
					$template = e107::getTemplate('forum', 'forum_viewtopic', 'quickreply', false);
				}

				// The form cannot be submitted without the thread id, so put it back if
				// the template author dropped it.
				if(strpos($template, '{QR_HIDDEN}') === false)
				{
					$template .= '{QR_HIDDEN}';
				}

				$url = e107::url('forum', 'post', null, array('query' => $urlParms));

				return "<form action='" . $url . "' method='post'>" . e107::getParser()->parseTemplate($template, true, $this) . "</form>";
				// Preview should be reserved for the full 'Post reply' page. <input type='submit' name='fpreview' value='" . Preview . "' /> &nbsp;
			}

			return $forum_quickreply;
		}
	}


	function sc_qr_textarea($parms = null)
	{
		if(e107::getPlugPref('forum', 'quickreply', 'default') === 'default')
		{
			$placeholder = isset($parms['placeholder']) ? $parms['placeholder'] : LAN_FORUM_2007;

			return "<textarea cols='80' placeholder='" . $placeholder . "' rows='4' id='forum-quickreply-text' class='tbox input-xxlarge form-control' name='post' onselect='storeCaret(this);' onclick='storeCaret(this);' onkeyup='storeCaret(this);'></textarea>";
		}

		$editor = varset($this->pref['editor'], null);
		$editor = is_null($editor) ? 'default' : $editor;

		return e107::getForm()->bbarea('post', '', 'forum', 'forum', 'medium', array('id' => 'forum-quickreply-text', 'wysiwyg' => $editor));
	}


	function sc_qr_sbutton($parms = null)
	{
		global $thread;

		// The reply is inserted into the page only when the reader is on the last page.
		$ajaxInsert = (is_object($thread) && $thread->pages != $thread->page && $thread->pages != 0) ? 0 : 1;

		if(isset($parms['value']))
		{
			$value = $parms['value'];
		}
		else
		{
			$value = LAN_FORUM_2007;
		}

		return "<input type='submit' data-token='" . defset('e_TOKEN') . "' data-forum-insert='" . $ajaxInsert . "' data-forum-post='" . $this->var['thread_forum_id'] . "' data-forum-thread='" . $this->var['thread_id'] . "' data-forum-action='quickreply' name='reply' value='" . $value . "' class='btn btn-success button' />";
	}


	function sc_qr_hidden($parms = null)
	{
		return "<input type='hidden' name='thread_id' value='".$this->var['thread_id']."' />";
	}
}
