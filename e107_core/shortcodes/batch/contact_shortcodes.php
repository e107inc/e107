<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *
 *
 * $Source: /cvs_backup/e107_0.8/e107_files/shortcode/batch/contact_shortcodes.php,v $
 * $Revision$
 * $Date$
 * $Author$
 */

if (!defined('e107_INIT')) { exit; }

e107::coreLan('contact');

class contact_shortcodes extends e_shortcode
{

	/**
	 * Whether a shortcode has already put the CAPTCHA input on the form being rendered.
	 *
	 * @var bool
	 */
	protected $imagecodeRendered = false;


	function sc_contact_email_copy($parm='') 
	{
		global $pref;
		if(!isset($pref['contact_emailcopy']) || !$pref['contact_emailcopy'])
		{
			return '';
		}
		return "<input type='checkbox' name='email_copy'  value='1'  />";
	}
	

	/**
	 * The users the sitecontacts preference makes reachable through the contact
	 * form.
	 *
	 * The selector below offers a choice out of this set, and contact.php
	 * resolves a submitted contact_person out of the same set, so the two cannot
	 * drift apart into a selector that offers one list and a mailer that honours
	 * another.
	 *
	 * @return \e107\Database\QueryBuilder with the table and the predicates set
	 */
	public function recipientQuery()
	{
		$pref = e107::getPref();

		$qb = e107::getDb()->createQueryBuilder();
		$qb->from('user')->orderBy('user_name');

		if(varset($pref['sitecontacts']) == e_UC_ADMIN)
		{
			$qb->where('user_admin', 1)->where('user_ban', 0);
		}
		elseif(varset($pref['sitecontacts']) == e_UC_MAINADMIN)
		{
		    $qb->where('user_admin', 1)
		       ->where($qb->expr()->anyOf(
		           $qb->expr()->eq('user_perms', '0'),
		           $qb->expr()->eq('user_perms', '0.')
		       ));
		}
		else
		{
			$qb->where($qb->expr()->findInSet('user_class', (int) varset($pref['sitecontacts'])))
			   ->where('user_ban', 0);
		}

		return $qb;
	}

	/**
	 * Put the CAPTCHA into a rendered contact form that has none.
	 *
	 * contact.php refuses a submission whose code does not verify, so the fields
	 * that answer it cannot be left to the template: a theme that overrides
	 * contact_template.php without {CONTACT_IMAGECODE_INPUT} would otherwise
	 * have a form nobody can submit. Consumes the record of this render, so
	 * every form on the page is judged on its own markup, and still reads the
	 * markup for core's own field, which is the only evidence left when a
	 * plugin answers the shortcode without the batch being called.
	 *
	 * @param string $text rendered form markup
	 * @return string
	 */
	public function withImagecode($text)
	{
		$rendered = $this->imagecodeRendered;
		$this->imagecodeRendered = false;

		if($rendered || strpos($text, "name='code_verify'") !== false || strpos($text, 'name="code_verify"') !== false)
		{
			return $text;
		}

		$block = "<div class='control-group form-group'><label for='code-verify'>".$this->sc_contact_imagecode_label()."</label> "
			.$this->sc_contact_imagecode()."<span class='m-2'>".$this->imagecodeInput()."</span></div>";

		$close = strripos($text, '</form>');

		if($close === false)
		{
			return $text.$block;
		}

		return substr($text, 0, $close).$block.substr($text, $close);
	}

	function sc_contact_person($parm='')
	{
		$qb = $this->recipientQuery();
		$qb->select('user_id', 'user_name');

		$text = "<select name='contact_person' class='tbox contact_person form-control'>\n";

		$optionRows = "";
		$rowCount = 0;
		foreach($qb->fetchEach() as $row)
		{
			$rowCount++;
			$optionRows .= "<option value='".$row['user_id']."'>".e107::getParser()->attributeValue($row['user_name'])."</option>\n";
		}

		if($rowCount > 1)
		{
			$text .= $optionRows;
		}
		else
		{
			return '';
		}

		$text .= "</select>";
		return $text;
	}
	
	
	function sc_contact_imagecode($parm='') 
	{
		//return e107::getSecureImg()->r_image()."<div>".e107::getSecureImg()->renderInput()."</div>"; 
		//return "<input type='hidden' name='rand_num' value='".e107::getSecureImg()->random_number."' />".e107::getSecureImg()->r_image(); // See #3980
		return e107::getSecureImg()->renderImage(secure_image::FORM_CONTACT);
	}
	
	function sc_contact_imagecode_label($parm='')
	{
		return e107::getSecureImg()->renderLabel();
	}
	
	function sc_contact_imagecode_input($parm='') 
	{
		$this->imagecodeRendered = true;

		return $this->imagecodeInput();
	}

	/**
	 * The CAPTCHA input, for callers that are not the shortcode.
	 *
	 * @return string
	 */
	protected function imagecodeInput()
	{
		return e107::getSecureImg()->renderInput(secure_image::FORM_CONTACT);
	}
	
	
	/* example {CONTACT_NAME} */
	/* example {CONTACT_NAME: class=form-control} */
	/* example {CONTACT_NAME: class=col-md-12&placeholder=".LAN_CONTACT_03." *} */
		
	function sc_contact_name($parm=null)
	{
		$userName = deftrue('USERNAME');
		$class = (!empty($parm['class'])) ? $parm['class'] : 'tbox form-control';
		$placeholder = (!empty($parm['placeholder'])) ? " placeholder= '".$parm['placeholder']."'" : '';
		$value      = 	!empty($_POST['author_name']) ?  e107::getParser()->filter( $_POST['author_name']) : e107::getParser()->attributeValue($userName);
		return "<input type='text'   id='contactName' title='".LAN_CONTACT_17."' aria-label='".LAN_CONTACT_17."' aria-labelledby='contactName' name='author_name' required='required' size='30' ".$placeholder."  class='".$class."' value=\"".$value."\" />";
	}

	function sc_contact_map($parm=null)
	{
		$pref = e107::getPref('contact_info');

		if(empty($pref['address']) && empty($pref['coordinates']))
		{
			return null;
		}

		$address = !empty($pref['coordinates']) ? $pref['coordinates'] : $pref['address'];
		$address = trim($address);
		$address = str_replace("\n", " ", $address);

		$zoom = varset($parm['zoom'], 'street');

		$zoomOpts = [
			'street' => 17,
			'district'  => 14,
			'city'  => 12,

		];

		$zoom = (int) varset($zoomOpts[$zoom],$zoom);

// &z='.$zoom.'

		return '<iframe class="sc-contact-map" src="https://www.google.com/maps?q='.$address.'&output=embed&z='.$zoom.'"></iframe>';

	}

	function sc_contact_info($parm=null)
	{
		$ipref = e107::getPref('contact_info');
		$type = varset($parm['type']);

		if(empty($type) || empty($ipref[$type]))
		{
			return null;
		}

		$tp = e107::getParser();
		$ret = '';

		switch($type)
		{
			case "organization":
				$ret = $tp->toHTML($ipref[$type], true, 'TITLE');
				break;

			case 'email1':
			case 'email2':
			case 'phone1':
			case 'phone2':
			case 'phone3':
			case 'fax':
				$ret = $tp->obfuscate($ipref[$type]);
				break;

			default:
				$ret = $tp->toHTML($ipref[$type], true, 'BODY');
				// code to be executed if n is different from all labels;
		}

		return $ret;
	}




	/* example {CONTACT_EMAIL} */
	/* example {CONTACT_EMAIL: class=form-control} */
	/* example {CONTACT_EMAIL: class=col-md-12&placeholder=".LAN_CONTACT_04." *} */

	function sc_contact_email($parm=null)
	{
		$userEmail = deftrue('USEREMAIL');
		$disabled = (!empty($userEmail)) ? 'readonly' : ''; // don't allow change from a verified email address.

		$class = (!empty($parm['class'])) ? $parm['class'] : 'tbox form-control';
		$placeholder = (!empty($parm['placeholder'])) ? " placeholder= '".$parm['placeholder']."'" : '';
		$tp = e107::getParser();
		$value = !empty($_POST['email_send']) ? $tp->filter($_POST['email_send']) : $tp->attributeValue(USEREMAIL);
		return "<input type='email'   ".$disabled." id='contactEmail' title='".LAN_CONTACT_18."' aria-label='".LAN_CONTACT_18."'  aria-labelledby='contactEmail' name='email_send' required='required' size='30' ".$placeholder." class='".$class."' value='".$value."' />";
	}
	
	
	
	/* example {CONTACT_SUBJECT} */
	/* example {CONTACT_SUBJECT: class=form-control} */
	/* example {CONTACT_SUBJECT: class=col-md-12&placeholder=".LAN_CONTACT_05." *} */
	
	function sc_contact_subject($parm=null)
	{
		$class = (!empty($parm['class'])) ? $parm['class'] : 'tbox form-control';
		$placeholder = (!empty($parm['placeholder'])) ? " placeholder= '".$parm['placeholder']."'" : '';
		$value = !empty($_POST['subject']) ? e107::getParser()->filter($_POST['subject']) : '';
		return "<input type='text' id='contactSubject' title='".LAN_CONTACT_19."' aria-label='".LAN_CONTACT_19."' aria-labelledby='contactSubject' name='subject' required='required' size='30' ".$placeholder." class='".$class."' value=\"".$value."\" />";
	}
	
	
	function sc_contact_body($parm=null)
	{
		if(is_string($parm))
		{
			parse_str($parm, $parm);
		}

		$rows = vartrue($parm['rows'],10);
		$cols = vartrue($parm['cols'],70);
		$placeholder = !empty($parm['placeholder']) ? "placeholder=\"".$parm['placeholder']."\"" : "";
		
		$size = ($cols > 60) ? 'input-xxlarge' : '';

		$class = (!empty($parm['class'])) ? $parm['class'] : 'tbox '.$size.' form-control';


		$value = !empty($_POST['body']) ? e107::getParser()->post_toForm($_POST['body']) : '';
		
		return "<textarea cols='{$cols}'  id='contactBody' rows='{$rows}' title='".LAN_CONTACT_20."' aria-label='".LAN_CONTACT_20."' aria-labelledby='contactBody' name='body' ".$placeholder." required='required' class='".$class."'>".$value."</textarea>";
	}
	
	
	/* example {CONTACT_SUBMIT_BUTTON} */
	/* example {CONTACT_SUBMIT_BUTTON: class=contact submit btn btn-minimal} */
	function sc_contact_submit_button($parm=null)
	{
		$class = (!empty($parm['class'])) ? $parm['class'] : 'btn btn-primary button';
		
		return "<input type='submit' name='send-contactus' value=\"".LAN_CONTACT_08."\" class='".$class."' />";	
	}

	function sc_contact_gdpr_check($parm=null)
	{
		$parm['class'] = (!empty($parm['class'])) ? $parm['class'] : '';
		$parm = array_merge(array('required'=>1), $parm);
		return e107::getForm()->checkbox('gdpr', 1,false, $parm);
	}
     
	/* {CONTACT_GDPR_LINK} */
	function sc_contact_gdpr_link($parm=null)
	{
		$pp = e107::getPref('gdpr_privacypolicy', '');
		if (!$pp)
		{
			return '';
		}
		$pp = e107::getParser()->replaceConstants($pp, 'full'); 
		$class = (!empty($parm['class'])) ? $parm['class'] : '';
		$link = sprintf('<span class="%s"><a href="%s" target="_blank">%s</a></span>', $class, $pp, LAN_CONTACT_22);

		return e107::getParser()->lanVars(LAN_CONTACT_23, $link);

	}


}


