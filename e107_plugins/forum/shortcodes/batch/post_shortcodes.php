<?php
/*
 * Copyright e107 Inc e107.org, Licensed under GNU GPL (http://www.gnu.org/licenses/gpl.txt)
 *
 * Forum plugin - post shortcodess
 *
*/

if (!defined('e107_INIT')) { exit; }

e107::plugLan('forum', 'front', true);

class plugin_forum_post_shortcodes extends e_shortcode
{
	protected $e107;
	public $threadInfo = array();
	//public $forum;

	function __construct()
	{
		parent::__construct();
		$this->e107 = e107::getInstance();
	}

	function sc_latestposts($parm=null) //TODO  move elsewhere?
	{
		$parm = !empty($parm) ? (int) $parm : 10;

		global $LATESTPOSTS_START, $LATESTPOSTS_END, $LATESTPOSTS_POST;

		if(empty($LATESTPOSTS_POST))
		{
			return null;
		}

		$tp = e107::getParser();

		$txt = $tp->parseTemplate($LATESTPOSTS_START, true);
		$start = isset($this->threadInfo['thread_total_replies']) ? max($this->threadInfo['thread_total_replies'] - $parm, 0) : 0;
		$num = isset($this->threadInfo['thread_total_replies']) ? min($this->threadInfo['thread_total_replies'], $parm) : 0;

		$tmp = $this->forum->postGet($this->threadInfo['thread_id'], $start, $num);

		$bach = e107::getScBatch('view', 'forum');
		for($i = count($tmp); $i > 0; $i--)
		{
			$bach->setScVar('postInfo', $tmp[$i-1]);
			$txt .= $tp->parseTemplate($LATESTPOSTS_POST, true);
		}
		$txt .= $tp->parseTemplate($LATESTPOSTS_END, true);
		return $txt;
	}

	function sc_threadtopic()
	{
		global $THREADTOPIC_REPLY;

		if(empty($THREADTOPIC_REPLY))
		{
			return null;
		}

		$tmp = $this->forum->postGet($this->threadInfo['thread_id'], 0, 1);
		e107::getScBatch('view', 'forum')->setScVar('postInfo', $tmp[0]);
		return e107::getParser()->parseTemplate($THREADTOPIC_REPLY, true);
	}

	function sc_forum_post_form_start()
	{
		return "<form class='form-horizontal' enctype='multipart/form-data' method='post' action='".e_REQUEST_URL."' id='dataform'>";
	}

	function sc_forum_post_form_end()
	{
		$frm = e107::getForm();
		return $frm->hidden('action', varset($this->var['action'])).$frm->close();
	}

	function sc_forumjump()
	{
		if(!is_object($this->forum))
		{
			return null;
		}

		$jumpList = $this->forum->forumGetAllowed('view');
		$text = "<form class='form-inline' method='post' action='".e_REQUEST_URI."'><div class='btn-group'><p>".LAN_FORUM_1017.": <select name='forumjump' class='tbox form-control'>";
		foreach($jumpList as $key => $val)
		{
			$text .= "\n<option value='".e107::url('forum','forum', $val)."'>".e107::getParser()->storedTextWithoutTags($val['forum_name'])."</option>";
		}
		$text .= "</select><input class='btn btn-default btn-secondary button' type='submit' name='fjsubmit' value='".LAN_GO."' /></p></div></form>";

		return $text;


		// return forumjump(); // FIXME - broken in v1 themes
	}

	/**
	 * @deprecated
	 * @return string
	 */
	function sc_userbox()
	{
		global $userbox;
		return (USER === false) ? e107::getParser()->parseTemplate($userbox, true, $this) : '';
	}

	function sc_forum_post_author($opts = array())
	{
		$opts['size'] = 'xlarge';

		$tp = e107::getParser();

		if(USER == false)
		{
			$val = $tp->post_toForm($_POST['anonname']);
		}
		else
		{
			$val = USERNAME;
			$opts['disabled'] = true;
		}

		return e107::getForm()->text('anonname',$val, 20, $opts);


		// <input class='tbox form-control' type='text' name='anonname' size='71' value='".vartrue($anonname)."' maxlength='20' style='width:95%' />


	}

	/**
	 * @deprecated
	 * @return string
	 */
	function sc_subjectbox()
	{
		global $subjectbox;
		return $this->sc_forum_post_subject(['return'=>'boolean']) ? e107::getParser()->parseTemplate($subjectbox, true, $this) : '';
	}

	function sc_forum_post_subject($parm=array())
	{
		$opts = empty($parm) ? array('size' => 'xlarge') : $parm;


		if($this->var['action'] =='rp' || $this->var['action'] =='quote')
		{
			$_POST['subject'] = "Re: ". $this->var['thread_name'];
			$opts['disabled'] = 1;
		}
		elseif($this->var['action'] == 'edit')
		{
			$_POST['subject'] = $this->var['thread_name'];
			if($this->var['thread_user'] != USERID && !deftrue('MODERATOR') || !$this->var['initial_post'])
			{
				$opts['disabled'] = 1;
			}
		}
		else
		{
			$opts['required'] = 1;
		}

		if(varset($parm['return']) === 'boolean')
		{
			return empty($opts['disabled']);
		}
	//	elseif($this->var['action'] == 'edit')
	//	{
	//		$_POST['subject'] = $this->varp;
	//	}
		$value = varset($_POST['subject']);
		$tp = e107::getParser();
		return e107::getForm()->text('subject',$tp->post_toForm($value), 100, $opts);


	//	<input class='tbox form-control' type='text' name='subject' size='71' value='".vartrue($subject)."' maxlength='100' style='width:95%' />

	}

	function sc_forum_post_textarea_label()
	{
		return ($this->var['action'] == 'nt' ? LAN_FORUM_2015 : LAN_FORUM_2006);
	}

	function sc_forum_post_textarea()
	{
		$tp = e107::getParser();

		// Define which tinymce4 template should be used, depending if the current user is registered or a guest
		if (!deftrue('e_TINYMCE_TEMPLATE'))
		{
			define('e_TINYMCE_TEMPLATE', (USER ? 'member' : 'public')); // allow images / videos.
		}
		
		
		if(empty($_POST['post']) && $this->var['action'] == 'edit')
		{
			return $this->storedPostArea();
		}

		$editorText = null;
		$authorPostsHtml = ($this->var['action'] !== 'edit') || $this->authorPostsHtml();

		if(!empty($_POST['post']))
		{
			$text = $tp->post_toForm(str_replace('&', '&amp;', (string) $_POST['post']));
			$editorText = (string) $_POST['post'];
		}
		elseif($this->var['action'] == 'quote')
		{
			$post = $this->quotablePost();
			$quoteName = $tp->attributeValue($this->var['user_name'] ? $this->var['user_name'] : $this->var['post_user_anon']);
			$quote = sprintf("[quote=%s]\n%s\n[/quote]\n", $quoteName, $post);
			$text = $tp->post_toForm(e107::getForm()->plainTextValue($quote))."\n\n";
			$editorText = str_replace(array('[html]', '[/html]'), array('&#91;html]', '&#91;/html]'), $quote)."\n\n";
			$this->var['action'] = 'rp';
		}
		else
		{
			$text = '';
		}

		return $this->postArea($text, $editorText, $authorPostsHtml, null);

	}

	/**
	 * Whether the save of the post's edit form keeps the stored post these shortcodes hold, where its author may post HTML.
	 *
	 * @internal
	 * @param array $posted the request the edit form was posted with
	 * @return bool true where the post's author may post HTML and {@see e_form::untouchedEditorAreas()} finds the box named post posted back untouched or listed
	 */
	public function keepsStoredPost(array $posted)
	{
		if(!$this->authorPostsHtml())
		{
			return false;
		}

		$stored = array('post' => $this->var['post_entry']);

		return (bool) e107::getForm()->untouchedEditorAreas(array_intersect_key($posted, $stored), $stored, function ()
		{
			$this->storedPostArea();
		});
	}

	/**
	 * @return string the editor area of the stored post these shortcodes hold, as the post's edit form shows it, saying that an untouched save keeps the post where its author may post HTML
	 */
	private function storedPostArea()
	{
		$stored = $this->var['post_entry'];
		$authorPostsHtml = $this->authorPostsHtml();

		return $this->postArea(e107::getForm()->plainTextValue($stored, true, (int) $this->var['post_user'], true), $this->asTheEditorReadsIt($stored), $authorPostsHtml, $authorPostsHtml ? $stored : null);
	}

	/**
	 * @return bool whether the author of the post these shortcodes hold may post HTML
	 */
	private function authorPostsHtml()
	{
		return e107::getSystemUser((int) $this->var['post_user'], false)->checkClass(e107::getPref('post_html', e_UC_MAINADMIN), false);
	}

	/**
	 * @param string $text what a plain text area is given
	 * @param string|null $editorText what the rich-text editor is given, where the box holds a text
	 * @param bool $authorPostsHtml whether the box may have an editor at all
	 * @param string|null $stored the stored post the box shows, which an untouched save keeps; null where it shows none
	 * @return string the post's editor area
	 */
	private function postArea($text, $editorText, $authorPostsHtml, $stored)
	{
		$editor = is_object($this->forum) ? $this->forum->prefs->get('editor') : null;

		//$wysiwyg = ($editor === 'bbcode') ? false : null;
		$wysiwyg = $authorPostsHtml ? (is_null($editor) ? 'default' : $editor) : false;

		if($editorText !== null && e107::wysiwyg($wysiwyg, true) === 'tinymce4' && check_class(e107::getPref('post_html')))
		{
			$text = htmlspecialchars($editorText, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}

		//return e107::getForm()->bbarea('post',$text,'forum','_common','large', array('wysiwyg' => $wysiwyg));
		return e107::getForm()->bbarea('post',$text,'forum','forum','large', array('wysiwyg' => $wysiwyg, 'keepsUntouched' => $stored));
	}

	/**
	 * The post as written, without its [html] markers, with each [hide] block sealed unless the quoter may see it.
	 *
	 * @return string
	 */
	private function quotablePost()
	{
		$post = trim($this->var['post_entry']);
		$blocks = e107::getBB()->hideBlocks($post);
		$forum = is_object($this->forum) ? $this->forum : new e107forum();

		if($blocks && !$forum->mayReadHidden($this->var['post_thread']))
		{
			$sealed = array();

			foreach(array_reverse($blocks, true) as $index => $block)
			{
				$sealed[$index] = $forum->sealHidden($this->var['post_thread'], $this->var['post_id'], $block['content']);
			}

			$parts = array();
			$at = 0;

			foreach($blocks as $index => $block)
			{
				$parts[] = (string) substr($post, $at, $block['start'] - $at);
				$parts[] = ($sealed[$index] === false) ? '' : '[hide]' . $sealed[$index] . '[/hide]';
				$at = $block['start'] + $block['length'];
			}

			$post = implode('', $parts) . (string) substr($post, $at);
		}

		return str_replace(array('[html]', '[/html]'), '', $post);
	}

	/**
	 * Give the rich-text editor the post's text as stored, with the quotes of a post stored as HTML decoded so that its attributes stay attributes.
	 *
	 * @param string $text
	 * @return string
	 */
	private function asTheEditorReadsIt($text)
	{
		if(strpos($text, '[html]') === false)
		{
			return $text;
		}

		return e107::getParser()->htmlAsWritten($text);
	}

	function sc_forum_post_buttons()
	{

		$ret = "<input class='btn btn-default btn-secondary button' type='submit' name='fpreview' value='".LAN_FORUM_3005."' /> ";

		if($this->var['action'] == 'edit')
		{
			if(!empty($this->var['initial_post']))
			{
				return $ret . "<input class='btn btn-primary button' type='submit' name='update_thread' value='".LAN_FORUM_3023."' />";
			}
			else // editing a reply.
			{
				return $ret . "<input class='btn btn-primary button' type='submit' name='update_reply' value='".LAN_FORUM_3024."' />";
			}
		}

		if ($this->var['action'] == 'nt') // new thread.
		{
			$ret .= "<input class='btn btn-primary button' type='submit' name='newthread' value='".LAN_FORUM_2005."' />";
		}
		else // new reply or quoted reply.
		{
			$ret .= "<input class='btn btn-primary button' type='submit' name='reply' value='".LAN_FORUM_2006."' />";
		}

		return $ret;
	}


	function sc_fileattach()
	{
		global $forum, $fileattach, $fileattach_alert;

		$uploadClass = e107::pref('core','upload_class');

		if (is_object($this->forum) && $this->forum->prefs->get('attach') && (check_class($uploadClass) || getperms('0')))
		{
			if (is_writable(e_PLUGIN.'forum/attachments'))
			{
				return $fileattach;
			}
			else
			{
				$FILEATTACH = '';
				if(ADMIN)
				{
					if(!$fileattach_alert)
					{
						$fileattach_alert = "<tr><td colspan='2' class='nforumcaption2'>".(e107::getPref('image_post') ? LAN_FORUM_3012 : LAN_FORUM_3013)."</td></tr><tr><td colspan='2' class='forumheader3'>".str_replace('[x]', e_FILE."public", LAN_FORUM_3021)."</td></tr>\n";
					}
					return $fileattach_alert;
				}
			}
		}
	}
	
	
	function sc_forumattachment()
	{
		$pref = e107::getPref();
		$tp = e107::getParser();

		global $forum;
		
		//. <div>".($pref['image_post'] ? "Attach file / image" : "Attach file")."</div>
		$allowedFileTypes = e107::getFile()->getAllowedFileTypes();

		$tooltip = LAN_FORUM_3016.": ".implode(', ',array_keys($allowedFileTypes))."\n".LAN_FORUM_3017."\n".LAN_FORUM_3018.": ".(vartrue($max_upload_size) ? $max_upload_size." ".LAN_FORUM_3019 : ini_get('upload_max_filesize'));

		$fileattach = "
			<div>	
				<div id='fiupsection'>
				<span id='fiupopt'>
					<input class='tbox e-tip' title=\"".$tp->toAttribute($tooltip)."\" name='file_userfile[]' type='file' size='47'  multiple='multiple' />
				</span>
				</div>

			</div>
		
		";	
		//<input class='btn btn-default button' type='button' name='addoption' value=".LAN_FORUM_3020."  />
		if(is_object($this->forum) &&  $this->forum->prefs->get('attach') && (check_class($pref['upload_class']) || getperms('0')))
		{
			return $fileattach;
		}
		
	}


	function sc_forum_post_options_label()
	{
		$type = $this->sc_postthreadas();
		$poll 	= $this->sc_forum_post_poll('front');
		$attach = $this->sc_forumattachment();

		if(empty($type) && empty($poll) && empty($attach))
		{
			return '';
		}

		return LAN_FORUM_8013; 
	}



	function sc_forum_post_options($parm='')
	{
		$type = $this->sc_postthreadas();
		$poll 	= $this->sc_forum_post_poll('front');
		$attach = $this->sc_forumattachment();

		$tabs = array();

		if(!empty($type))
		{
			$tabs['type'] = array('caption'=>LAN_FORUM_3025, 'text'=>$type);
		}

		if(!empty($poll))
		{
			$tabs['poll'] = array('caption'=>LAN_FORUM_1016, 'text'=>$poll);
		}

		if(!empty($attach))
		{
			$tabs['attach'] = array('caption'=>LAN_FORUM_3012, 'text'=>$attach);
		}

		if(!empty($tabs))
		{

			return e107::getForm()->tabs($tabs);
		}
		else
		{
			return false;
		}

/*
		$text = "
		<ul class='nav nav-tabs'>
		<li class='active'><a href='#type' data-toggle='tab' data-bs-toggle='tab'>".LAN_FORUM_3025."</a></li>";

		$text .= ($poll) ? "<li><a href='#poll' data-toggle='tab' data-bs-toggle='tab'>".LAN_FORUM_1016."</a></li>\n" : "";
		$text .= ($attach) ? "<li><a href='#attach' data-toggle='tab' data-bs-toggle='tab'>".LAN_FORUM_3012."</a></li>\n" : "";

		$text .= "
		</ul>
				<div class='tab-content text-left'>
					<div class='tab-pane active' id='type'>
						<div class='control-group'>
							<label class='control-label'>".LAN_FORUM_3026."</label>
							<div class='controls'>
								".$type."
							</div>
						</div>
					</div>
				";

		if($poll)
		{
			$text .= "<div class='tab-pane' id='poll'>
						".$poll."
					</div>";	

		}

		if($attach)
		{
			$text .= "
			<div class='tab-pane' id='attach'>
						".$attach."
					</div>";	
		}			

		$text .= "			
		</div>";


		return $text;*/
		
		
		
	}
	

	function sc_forum_post_poll($parm=null)
	{

		if(!is_object($this->forum) || !$this->forum->canAttachPoll())
		{
			return null;
		}

		require_once(e_PLUGIN."poll/poll_class.php");
		$pollo = new poll;
		$type = ($parm == 'front') ? 'front' : 'forum';
			
		$poll_form = $pollo -> renderPollForm($type);

		if ($this->var['action'] == 'nt' && strpos(e_QUERY, 'edit') === false)
		{
			if($parm == 'front')
			{
				return $poll_form;	
			}
			
			//BC Code below.
			return "<tr><td class='forumheader3' style='vertical-align:top'><a href='#pollform' class='e-expandit' >".LAN_FORUM_3028."</a></td>
			<td class='forumheader3'>
			<div id='pollform' style='display:none'>
			<table class='table table-striped' style='margin-left:0'>".$poll_form."</table></div></td></tr>";
		}

		return '';
	}


	function sc_postthreadas()
	{
		// Show when creating new topic or when editing the original starting post (make sure post is not a reply)
		if (deftrue('MODERATOR') && ($this->var['action'] == "nt" || !empty($this->var['initial_post'])))
		{
			$thread_sticky = (isset($_POST['threadtype']) ? $_POST['threadtype'] : vartrue($this->var['thread_sticky'], 0)); // no reference of 'head' $threadInfo['head']['thread_sticky']

			$opts = array(0 => LAN_FORUM_3038, 1 => LAN_FORUM_1011, 2 => LAN_FORUM_1013); 

			return "<div class='radio'>".e107::getForm()->radio('threadtype',$opts, $thread_sticky)."</div>";

		//	return "<br /><span class='defaulttext'>post thread as 
		//	<input name='threadtype' type='radio' value='0' ".(!$thread_sticky ? "checked='checked' " : "")." />".LAN_1."&nbsp;<input name='threadtype' type='radio' value='1' ".($thread_sticky == 1 ? "checked='checked' " : "")." />".LAN_2."&nbsp;<input name='threadtype' type='radio' value='2' ".($thread_sticky == 2 ? "checked='checked' " : "")." />".LAN_3."</span>";
		}
		return '';
	}

	function sc_forum_post_breadcrumb()
	{
		global $forum, $threadInfo, $eaction, $action,$forumInfo;

		$forumInfo = $this->var;

	//	return print_a($forumInfo,true);
//----		$_tmp = new e_vars();
      $_tmp = array();
		// no reference of 'head' $threadInfo['head']['thread_name']
		$eaction = ($this->var['action'] == 'edit');
		if(!is_object($this->forum))
		{
			return null;
		}

		$this->forum->set_crumb(true, ($this->var['action'] == 'nt' ? ($eaction ? LAN_FORUM_3023 : LAN_FORUM_1018) : ($eaction ? LAN_FORUM_3024 : $this->var['thread_name'])), $_tmp);
//----		return $_tmp->BREADCRUMB;
		return $_tmp['breadcrumb'];
	}

	function sc_forum_post_caption()
	{


		$tp = e107::getParser();
		$url = '';
		$name = '';
		$pre = '';
		$post = '';

		if($this->var['action'] == "rp")
		{
			$pre = LAN_FORUM_1003;
			$name = e107forum::threadNameHtml($this->var['thread_name'], $tp, e107::getBB());
			$url = e107::url('forum', 'topic', $this->var);
			$post = LAN_FORUM_2006;
		}
		if($this->var['action'] == "nt")
		{
			$pre = LAN_FORUM_1001;
			$name = $tp->toHTML($tp->storedHtmlWithoutScript($this->var['forum_name'], false), false, 'no_hook, emotes_off');
			$url = e107::url('forum', 'forum', $this->var);
			$post = LAN_FORUM_2005;
		}

		$title = ''; // todo?

		return $pre . ($url ? ": <a {$title} href='" . $url . "'>{$name}</a> - " : $name) . $post;
	}
	
	function sc_noemotes()
	{
		if(vartrue($eaction) == true) { return null; }
		return "<input type='checkbox' name='no_emote' value='1' />&nbsp;<span class='defaulttext'>".LAN_FORUM_3039.'</span>';
	}

	function sc_forum_post_email_notify()
	{
		global $threadInfo, $action, $eaction;

		$pref = e107::getPlugPref('forum');

		if($eaction == true) { return ; }

		if (vartrue($pref['notify']) && $this->var['action'] == 'nt' && USER)
		{
			if(isset($_POST['fpreview']))
			{
				$chk = ($_POST['notify'] ? "checked = 'checked'" : '');
			}
			else
			{
				if(isset($threadInfo))
				{
					// no reference of 'head' $threadInfo['head']['thread_active']
					$chk = ($threadInfo['thread_active'] == 99 ? "checked='checked'" : '');
				}
				else
				{
					$chk = ($pref['notify_on'] ? "checked='checked'" : '');
				}
			}
			return "<br /><input type='checkbox' name='email_notify' value='1' {$chk} />&nbsp;<span class='defaulttext'>".LAN_FORUM_3040."</span>";
		}

		return '';
	}



}

