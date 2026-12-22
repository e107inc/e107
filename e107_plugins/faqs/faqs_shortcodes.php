<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */
 
if (!defined('e107_INIT')) { exit; }

e107::plugLan('faqs', 'front', true);

/**
 *
 * @package     e107
 * @subpackage  faqs
 * @version     $Id$
 * @author      e107inc
 *
 *	FAQ shortcodes
 */
 

class faqs_shortcodes extends e_shortcode
{
	public $counter = 1;
	public $item = false;
	private $share = false;
	private $datestamp = false;
	private $questionCharLimit = 255;
	private $questionCharMin = 20;
	public $pref;
	public $tag;
	public $category;


	public function __construct()
	{
		$pref = e107::pref('faqs');


		if(!empty($pref['display_social']) && e107::isInstalled('social')==true)
		{
			$this->share = true;
		}

		if(!empty($pref['display_datestamp']))
		{
			$this->datestamp = true;
		}

		if(!empty($pref['submit_question_char_limit']))
		{
			$this->questionCharLimit = intval($pref['submit_question_char_limit']);
		}

		if(!empty($pref['submit_question_char_min']))
		{
			$this->questionCharMin = intval($pref['submit_question_char_min']);
		}

	}
	
	// Simply FAQ count when needed. 
	function sc_faq_counter($parm='')
	{
		return $this->counter;	
	}

	function sc_faq_hide($parm=null)
	{
		if(empty($parm))
		{
			$parm = 'collapse';
		}

		return ($this->item != $this->var['faq_id']) ? $parm : '';
	}
	
	
	function sc_faq_question($parm=[])
	{
		$tp = e107::getParser();
		$parm = eHelper::scDualParams($parm) + array(1 => '', 2 => array());
		$param = $parm[1];
		$params = $parm[2];

		$new = e107::pref('faqs','new',3);

		$newDate = strtotime($new." days ago");

		$faqNew = ($this->var['faq_datestamp'] > $newDate) ? " faq-new" : "";

		if($param === 'expand' && !empty($this->var['faq_answer']))
		{

			$id         = "faq_".$this->var['faq_id'];
			$url        = e107::url('faqs','item', $this->var, 'full');
			$question   = $tp->toHTML($this->var['faq_question'],true,'USER_TITLE');
			$hide       = ($this->item != $this->var['faq_id']) ? 'e-hideme' : '';

			$text = "
			<a class='e-expandit faq-question{$faqNew}' href='#{$id}'>".$question."</a>
			<div id='{$id}' class='".$hide." faq-answer faq_answer clearfix {$faqNew}'>";

			$text .=  $tp->toHTML($this->var['faq_answer'],true,'BODY');

			$text .= "<div class='faq-extras'>";

			if(vartrue($params['tags']) && $this->var['faq_tags'])
			{
				$text .= "<div class='faq-tags'>".LAN_FAQS_001.": ".$this->sc_faq_tags()."</div>";
			}

			if($this->datestamp == true)
			{
				$text .= "<div class='faq-datestamp'>".$tp->toDate($this->var['faq_datestamp'])."</div>";
			}

			if($this->share == true)
			{
				$text .= "<div class='faq-share'>".$this->sc_faq_share()."</div>";
			}

			$text .= "</div></div>
			";

		}
		else
		{
			if(isset($parm['html']) && empty($parm['html']))
			{
				return e107::getParser()->toText($this->var['faq_question']);
			}

			$text = $tp->toHTML($this->var['faq_question'],true, 'USER_TITLE');
		}
		return $text;
	}


	function sc_faq_share($parm=null)
	{
		$tp = e107::getParser();

		$url        = e107::url('faqs','item', $this->var, 'full');
		$question   = $tp->toHTML($this->var['faq_question'],true,'USER_TITLE');

		return $tp->parseTemplate('{SOCIALSHARE: '.http_build_query(array('size' => 'sm', 'type' => 'basic', 'url' => $url, 'title' => $question, 'tags' => $this->var['faq_tags'])).'}', true);

	}

	
	function sc_faq_question_link($parm='')
	{
		$tp = e107::getParser();
		return "<a class='faq-question' href='". e107::url('faqs', 'item', $this->var)."' >".$tp -> toHTML($this->var['faq_question'],true,'USER_TITLE')."</a>";
	}
	
	function sc_faq_answer($parm=[])
	{
		if(isset($parm['html']) && empty($parm['html']))
		{
			return e107::getParser()->toText($this->var['faq_answer']);
		}

		return e107::getParser()->toHTML($this->var['faq_answer'],true,'BODY'); 
	}
	
	
	function sc_faq_tags($parm='')
	{
		$tags = $this->var['faq_tags'];
		if(!$tags) return '';
		
		if(!$parm) $parm = ' ';
		
		$ret = $urlparms = array();
		if($this->category) $urlparms['category'] = $this->category;
		$tags = array_map('trim', explode(',', $tags));
		foreach ($tags as $tag) 
		{
			$urlparms['tag'] = $tag;
		//	$url = e107::getUrl()->create('faqs/list/all', $urlparms);
			$url = e107::url('faqs', 'tag',$urlparms);
			$tag = htmlspecialchars($tag, ENT_QUOTES, 'utf-8');
			$ret[] = '<a href="'.$url.'" title="'.$tag.'"><span class="label label-info">'.$tag.'</span></a>';
		}
		
		return implode($parm, $ret);
	}
	
	function sc_faq_current_tag($parm='')
	{
		if(!$this->tag) return '';
		
		$tag = $this->tag;
		if($parm == 'raw') return $tag;
		
		$urlparms = array();
		if($this->category) $urlparms['category'] = $this->category;
		$urlparms['tag'] = $tag;
	//	$url = e107::getUrl()->create('faqs/list/all', $urlparms);
		$url = e107::url('faqs', 'tag', $urlparms);
		if($parm == 'url') return $url;
		
		return '<a href="'.$url.'" title="'.$tag.'">'.$tag.'</a>';
	}
	
	/** {FAQ_EDIT} renders nothing: the front-end edit route it was drafted for no longer exists. */
	function sc_faq_edit()
	{
	}
	
	/* {FAQ_CATEGORY_ID} */ 
	function sc_faq_category_id($parm = '')
	{
	  return $this->var['faq_parent'];
	}

	function sc_faq_category($parm = '')
	{
	//	$tp = e107::getParser();
	//	return $tp->toHTML($this->var['faq_info_title']);


		$tp = e107::getParser();
		$url = e107::url('faqs','category', $this->var); //@See faqs/e_url.php 
		return "<a href='".$url."'>".$tp->toHTML($tp->storedHtmlWithoutScript($this->var['faq_info_title'], false))."</a>";	
		/*

		return "<a href='".e107::getUrl()->create('faqs/list/all', array('category' => $this->var['faq_info_id']))."'>".$tp->toHTML($this->var['faq_info_title'])."</a>";	



		$tp = e107::getParser();
		if($parm == 'extend' && $this->tag)
		{
			return "<a href='".$this->sc_faq_current_tag('url')."'>".$tp->toHTML($this->var['faq_info_title'])." &raquo; ".$this->sc_faq_current_tag('raw')."</a>";
		}

		if($parm == 'raw')
		{
			return $tp->toHTML($this->var['faq_info_title']);	
		}

		return "<a href='".e107::getUrl()->create('faqs/list/all', array('category' => $this->var['faq_info_id']))."'>".$tp->toHTML($this->var['faq_info_title'])."</a>";	
	*/
	}
	
	function sc_faq_category_description($parm='')
	{
		$tp = e107::getParser();
		return $tp->toHTML($tp->storedLayoutWithoutScript($this->var['faq_info_about']),true, 'BODY');	
		
	}
	
	
	function sc_faq_caturl()
	{
		return e107::url('faqs', 'category', $this->var);
	}


	function sc_faq_datestamp($parm=null)
	{
		$type = vartrue($parm, 'relative');
		return e107::getParser()->toDate($this->var['faq_datestamp'], $type);
	}

	/**
	 * Caption a template section hands to {@see e_render::tablerender()}.
	 *
	 * Absent 'caption' falls back to $default; an empty one is honoured, so the
	 * wrapper renders with no heading. The caption resolves against the row this
	 * batch holds, so {@see faqs_shortcodes::setVars()} first where the section
	 * has one.
	 *
	 * @param array $tmpl $FAQS_TEMPLATE, from {@see e107::getTemplate()}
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

	function sc_faq_caption()
	{

		$customCaption = e107::pref('faqs', 'page_title');

		if(!empty($customCaption[e_LANGUAGE]))
		{
			return e107::getParser()->toHTML($customCaption[e_LANGUAGE],true);
		}

		return defset('LAN_PLUGIN_FAQS_FRONT_NAME');
	}


	function sc_faq_count()
	{
		$faqTotal = e107::pref('faqs', 'display_total');

		if(!empty($faqTotal))
		{
			return "<span class='faq-total'>(".($this->counter -1).")</span>";
		}

 		return isset($this->var['f_count']) ? $this->var['f_count'] : '';
	}
	
	function sc_faq_cat_diz()
	{
		$tp = e107::getParser();
		return $tp->toHTML($tp->storedLayoutWithoutScript($this->var['faq_info_about']), true);	
	}

	function sc_faq_icon()
	{
		return "<img src='".e_PLUGIN_ABS."faq/images/faq.png'  alt='' />";	
	}

	/**
	 * @return int|string the class that may ask a question, nobody while the plugin's pref was never saved
	 */
	private function submitQuestionClass()
	{
		$faqpref = e107::pref('faqs');

		return varset($faqpref['submit_question'], e_UC_NOBODY);
	}

	/**
	 * @return bool whether this caller may ask a question
	 */
	private function canSubmitQuestion()
	{
		return check_class($this->submitQuestionClass());
	}

	function sc_faq_submit_question($parms=null)
	{

		$faqpref = e107::pref('faqs');
		$submitQuestion = $this->submitQuestionClass();

		if(empty($faqpref['submit_question_language']) && e107::getPref('sitelanguage') != e_LANGUAGE)
		{
			return false;
		}


		if(!empty($parms['expand']) && $submitQuestion != e_UC_NOBODY)
		{
			$hide = 'e-hideme';
			$button = "<a class='btn btn-primary e-expandit faq-submit-question' href='#form-ask-a-question'>".LAN_FAQS_ASK_A_QUESTION."</a>";
		}
		else
		{
			$hide = "";
			$button = "";
		}

		if ($submitQuestion != e_UC_NOBODY)
		{
			$frm = e107::getForm();

			$text = $button;

			$text .= "<div id='form-ask-a-question' class='alert alert-info alert-block ".$hide." form-group faq-submit-question-form'>";

			if($this->canSubmitQuestion())
			{
				$text .= $frm->open('faq-ask-question','post');
				//TODO LAN ie. [x] character limit.
				$text .= "<div>".$frm->textarea('ask_a_question','',3, 80 ,array('required' => true, 'maxlength' => $this->questionCharLimit, 'minlength' => $this->questionCharMin, 'size' =>'xxlarge', 'placeholder' =>LAN_FAQS_012, 'wrap' =>'soft'))."
				<div class='faq-char-limit'><small>".$this->questionCharLimit." ".LAN_FAQS_013."</small></div>".$frm->submit('submit_a_question',LAN_SUBMIT)."</div>";

				$text .= $frm->close();
			}
			elseif($submitQuestion == e_UC_MEMBER)
			{
				$srp = array(
					'[' => "<a href='".e_SIGNUP."'>",
					']' => "</a>"
				);

				$text .= str_replace(array_keys($srp), array_values($srp), LAN_FAQS_014);
			}
			else
			{

			$text .= LAN_FAQS_015;
			}

			$text .= "</div>";

			return $text;
		}

	}


	function sc_faq_submit_question_list()
	{
		if ($this->canSubmitQuestion())
		{
			$tp = e107::getParser();

			$list = e107::getDb()->createQueryBuilder()
				->select('faq_question', 'faq_datestamp')->from('faqs')
				->where('faq_answer', '')
				->where('faq_author_ip', USERIP)
				->orderBy('faq_datestamp', 'DESC')
				->fetchAll();

			$text = "";

			if(!empty($list))
			{

				$text = "<div class='alert alert-warning alert-block faq-submit-question-list'>";
				$text .= "<h4>".LAN_FAQS_016."</h4>";
				$text .= "<ul>";

				foreach($list as $row)
				{
					$text .= "<li>".$tp->toHTML($tp->storedHtmlWithoutScript($row['faq_question'], false),true)."</li>";
				}

				$text .= "</ul>";
				$text .= "</div>";

			}

			return $text;
		}




	}

	
	function sc_faq_search($parm='')
	{
		
			$frm = e107::getForm();
			$tp = e107::getParser();

			$target = e107::url('faqs','search');
			
			$text = $frm->open('faq-search-form','get', $target);
			$text .= '<span class="input-group e-search">';
			$text .= $frm->text('srch', varset($_GET['srch']), 20,'class=search-query&placeholder='.LAN_SEARCH).'
   			 <span class="input-group-btn"><button class="btn btn-primary"  type="submit">'.$tp->toGlyph('fa-search').'</button>';
			$text .= '</span></span>';
			$text .= $frm->close();

			return $text;

	}

	
	/**
	 * Leads from the category in the shortcode's variables back to all the FAQs.
	 */
	public function breadcrumb()
	{
		e107::breadcrumb(array($this->allFaqsCrumb(), array('url'=> null, 'text'=>e107::getParser()->toHTML($this->var['faq_info_title']))));
	}

	private function allFaqsCrumb()
	{
		return array('url'=> e107::url('faqs','index'), 'text'=>defset('LAN_PLUGIN_FAQS_NAME'));
	}

	function sc_faq_breadcrumb() //TODO Category Detection. and proper SEF Urls with category names. 
	{
		$array = array($this->allFaqsCrumb());

		if(!empty($_GET['srch']))
		{
			$array[1] = array('url'=> null, 'text'=>LAN_FAQS_002 .": ".e107::getParser()->filter($_GET['srch'], 'w'));
		}

		return e107::getForm()->breadcrumb($array);
		
	}
	
	function sc_faq_id($parm=null)
	{
		return $this->var['faq_id'];
	}
	
}
