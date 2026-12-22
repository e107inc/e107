<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

require_once("class2.php");
e107::coreLan('upload');

$bcLans = ['LAN_417'=>'LAN_UL_040'];
e107::getLanguage()->bcDefs($bcLans);

if (empty($pref['upload_enabled']) || varset($pref['upload_class']) == 255)
{
	e107::redirect();
	exit;
}

if (!defined("USER_WIDTH") && defset('BOOTSTRAP')==false){ define("USER_WIDTH","width:97%"); }

require_once(e_HANDLER.'upload_handler.php');

class userUpload
{
	function __construct()
	{


		/*
		e107::css('inline', "
			input[type=file] {


			}
		"); 

		e107::js('inline', "

			function frmVerify()
			{
				var message = '';
				var spacer = '';
				var testObjects = new Array(\"download_category\", \"user_email\", \"file_name\", \"file_realpath\", \"file_description\");
				var errorMessages = new Array('".LAN_UL_032."', '".LAN_UL_033."', '".LAN_UL_034."', '".LAN_UL_036."', '".LAN_UL_035."');
				var temp;
				var i;
				for (i = 0; i < 5; i++)
				{
					temp = document.getElementById(testObjects[i]);
					if (temp && (temp.value == \"\"))
					{
						message = message + spacer + errorMessages[i];
						spacer = '\\n';
					}
				}
				if (message)
				{
					alert(message);
					return false;
				}
			}

		");
		*/
   		
		
		
		
	}
	
	
	public function init()
	{
		$ns = e107::getRender();
		
		if(!e107::getFile()->currentUserMayUsePublicUploads())
		{
			$text = "<div style='text-align:center'>".LAN_UL_002."</div>";
			$ns->tablerender(LAN_UL_020, $text);
			return; 
		}	
		
		
		if (isset($_POST['upload']))
		{							
			$this->processUpload();
			return; 			
		}	
		
		$this->renderForm(); 
		
	}
	
	
	function processUpload()
	{
		$ns = e107::getRender();
		$sql = e107::getDb();
		$mes = e107::getMessage();
		$tp = e107::getParser();
		
		$error              = false;
		$postemail          ='';
		$catID              = null;
		$catOwner           = null;
		$file               = null;
		$image              = '';
		$filesize           = 0;

						
	    if ((!empty($_POST['file_email']) || USER == true) && !empty($_POST['file_name']) && !empty($_POST['file_description']) && !empty($_POST['category']))
	    {

			foreach(array('file_website' => LAN_144, 'file_demo' => LAN_414) as $field => $label)
			{
				if(!$tp->maySaveLinkAddress(varset($_POST[$field])))
				{
					$error = true;
					$mes->addError(rtrim($label, ': ').': '.defset('LAN_LINK_SCRIPT_SCHEME_REFUSED', "Only members of the class that can post &lt;script&gt; and similar tags may save an address that starts with javascript:, vbscript: or data:."));
				}
			}

	    //	$uploaded = file_upload(e_FILE."public/", "unique");
	    	$fl = e107::getFile();
	    	$uploaded = $error ? array() : $fl->getUploaded(e_UPLOAD, "unique", array('max_file_count' => 2, 'extra_file_types' => TRUE));
	    
	   	 	// First, see what errors the upload handler picked up
	        if ($uploaded === false)
	        {
	            $error = true;
	            $mes->addError(LAN_UL_021);
	        }
	
	    	// Now see if we have a code file
	        if (count($uploaded) > 0)
	        {
	            if ($uploaded[0]['error'] == 0)
	            {
	              $file = $uploaded[0]['name'];
	              $filesize = $uploaded[0]['size'];
	            }
	            else
	            {
	              $error = true;
	              $mes->addError($uploaded[0]['message']);
	            }
	        }
	
	    	// Now see if we have an image file
	        if (count($uploaded) > 1)
	        {
	            if ($uploaded[1]['error'] == 0)
	            {
	                $image = $uploaded[1]['name'];
	            }
	            else
	            {
	                $error = true;
	                $mes->addError($uploaded[1]['message']);
	            }
	        }
	
	    	// The upload handler checks max file size

	    	if(!empty($_POST['category']))
		    {
		        list($catOwner, $catID) = array_pad(explode("__",$_POST['category'],2), 2, '');
		    }
		    else
		    {
		         $error = true;
	            $mes->addError(LAN_UL_037);
		    }

	   		 // an error - delete the files to keep things tidy
	        if ($error)
	        {
				$this->discardUploaded($uploaded);
	        }
	        else
	        {
	            if (USER)
	            {
	                $poster = USERID;
	                $row = e107::getUser()->toArray();
	                if ($row['user_hideemail'])
	                {
	     				$postemail = '-witheld-';
	                }
	                else
	                {
	       				$postemail = USEREMAIL;
	                }
	            }
	            else
	            {
	                $poster = "0";//.$tp -> toDB($_POST['file_poster']);
	                $postemail = $tp->toDB($_POST['file_email']);
	            }
	            if (($postemail != '-witheld-') && !check_email($postemail))
	            {
	                $error = true;
	                $mes->addError(LAN_UL_001);
	                $this->discardUploaded($uploaded);
	            }
	            else
	            {
	                if ($postemail == '-witheld-') $postemail = '';
					
	                $_POST['file_description'] = $tp->toDB($_POST['file_description']);
					
	                $file_time = time();
	                $noShortcodes = array('{' => '&#123;', '}' => '&#125;');

	                $insertQry = array(
		                'upload_id'             => 0,
		                'upload_poster'         => $poster,
		                'upload_email'          => strtr($tp->attributeValue($postemail), $noShortcodes),
		                'upload_website'        => strtr($tp->toDB(varset($_POST['file_website'])), $noShortcodes),
		                'upload_datestamp'      => $file_time,
		                'upload_name'           => strtr($tp->toDB($_POST['file_name']), $noShortcodes),
		                'upload_version'        => $tp->toDB(varset($_POST['file_version'])),
		                'upload_file'           => $file,
		                'upload_ss'             => $image,
		                'upload_description'    => strtr($tp->toDB($_POST['file_description']), $noShortcodes),
		                'upload_demo'           => $tp->toDB(varset($_POST['file_demo'])),
		                'upload_filesize'       => $filesize,
		                'upload_active'         => 0,
		                'upload_category'       => intval($catID),
		                'upload_owner'          => $catOwner
	                );


	                $sql->insert("upload", $insertQry);
	                
	                $edata_fu = $insertQry;
	                $edata_fu["upload_user"] = $poster;
	                $edata_fu["upload_time"] = $file_time;


					e107::getEvent()->trigger("fileupload", $edata_fu); // BC
					e107::getEvent()->trigger("user_file_upload", $edata_fu);
					
	                $mes->addSuccess(LAN_404);
	            }
	        }
	    }
	    else
	    {	// Error - missing data
			$mes->addError(LAN_REQUIRED_BLANK);
	    }
	
		echo e107::getMessage()->render(); 

	}

	/**
	 * Deletes the files the upload handler stored for a submission the page then refused.
	 *
	 * @param array|false $uploaded what e_file::getUploaded() returned
	 * @return void
	 */
	private function discardUploaded($uploaded)
	{
		foreach(is_array($uploaded) ? $uploaded : array() as $stored)
		{
			if(empty($stored['error']) && !empty($stored['fullpath']))
			{
				@unlink($stored['fullpath']);
			}
		}
	}
		
		
		
	
		
	
	function renderForm()
	{
		/*
		$template = "
		<div class='form-group'>
        <label for='firstname' class='col-sm-3 control-label'>First Name:**</label>
        <div class='col-sm-9'>
                <input id='firstname' class=\"form-control tbox\" type=\"text\" name=\"FIRSTNAME\" size=\"20\" maxlength=\"20\" value=\"". $_POST['FIRSTNAME']. "\" required />
        </div>
     	 </div>	";
		 */
		
		$ns = e107::getRender();
		$tp = e107::getParser();		 
				
		$text = "<div>
			<form enctype='multipart/form-data' method='post' onsubmit='return frmVerify()' action='".e_SELF."'>
			<table style='".defset('USER_WIDTH')."' class='table fborder'>
			<colgroup>
			<col style='width:30%' />
			<col style='width:70%' />
			</colgroup>
			<tr>
			<td class='forumheader3'>".LAN_CATEGORY.":</td>
			<td class='forumheader3'>";
		
		//	require_once(e_CORE."shortcodes/batch/download_shortcodes.php");
		//	$dlparm = (isset($download_category)) ? $download_category : "";
		//	$text .= $tp->parseTemplate("{DOWNLOAD_CATEGORY_SELECT={$dlparm}}",true,$download_shortcodes);

		$configs = e107::getAddonConfig('e_upload');

		$optArray = e107::getAddonConfig('e_upload','','category');

		$newArray = array();
		foreach($optArray as $plug=>$opts)
		{
			$name = $configs[$plug]['name'];
			$newArray[$name] = $opts;
		}

		$text .= e107::getForm()->select('category', $newArray, varset($_POST['category']), array('default'=>''));

		
		$text .= "</td>
			</tr>
		
			<tr>
			<td class='forumheader3'>".LAN_419."</td>
			<td class='forumheader3'>";
		
	//	$text .= "<b>".LAN_406."</b><br />".LAN_419.":";
		
		
		
		$a_filetypes = get_filetypes();
		
		if (count($a_filetypes) == 0)
		{
				$ns->tablerender(defset('LAN_UL_040', 'Upload File'), LAN_UL_025);
				return; 
		}
		
		$max_upload_size = calc_max_upload_size(-1);		// Find overriding maximum upload size
		$max_upload_size = set_max_size($a_filetypes, $max_upload_size);
		
		
		if (ADMIN)
		{
			$upper_limit = calc_max_upload_size();
			$allowed_filetypes = "<table class='table table-striped table-bordered'><tr><th class='text-center'>".LAN_UL_023."&nbsp;&nbsp;</th><th style='text-align:right'>".LAN_UL_024."</th></tr>";
			
			foreach ($a_filetypes as $type => $size)
			{
		    	$allowed_filetypes .= "<tr><td>".$type."</td><td style='text-align:right'>".eHelper::parseMemorySize($size,0)."</td></tr>";
		  	}
			
		  	$allowed_filetypes .= "</table>";
		}
		else
		{
			$a_filetypes = array_keys($a_filetypes);
			$allowed_filetypes = implode(' | ', $a_filetypes);
		}
		
		$text .= " ".$allowed_filetypes;
		
		$text .= "<div class='alert alert-block alert-danger'>".LAN_407."<br />".LAN_UL_041.eHelper::parseMemorySize($max_upload_size,0)." (".LAN_UL_022.")<br />";
		
		$text .= "<span style='text-decoration:underline'>".LAN_408."</span> ".LAN_420;
		
		$text .= "</div>";
		
		$text .= "</td></tr>"; 
		 
		$frm = e107::getForm();
				
		if (!USER) // Prompt for name, email
		{	
		  $text .= "<tr>
			<td class='forumheader3'>".LAN_61."</td>
			<td class='forumheader3'>".$frm->text('file_poster',varset($_POST['file_poster']),100, 'required=1')."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'><span style='text-decoration:underline'>".LAN_112."</span></td>
			<td class='forumheader3'>".$frm->text('file_email',varset($_POST['file_email']),100, 'required=1')."</td>
			</tr>";
		}

		$text .= "
			<tr>
			<td class='forumheader3'><span style='text-decoration:underline'>".LAN_409."</span></td>
			<td class='forumheader3'>".$frm->text('file_name', varset($_POST['file_name']), 100, 'required=1')."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'>".LAN_410."</td>
			<td class='forumheader3'>".$frm->text('file_version',varset($_POST['file_version']),10)."</td>
			</tr>
		
		
			<tr>
			<td class='forumheader3'><span style='text-decoration:underline'>".LAN_411."</span></td>
			<td class='forumheader3'>".$frm->file('file_userfile[]')."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'>".LAN_IMAGE."/".LAN_SCREENSHOT."</td>
			<td class='forumheader3'>".$frm->file('file_userfile[]')."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'><span style='text-decoration:underline'>".LAN_413."</span></td>
			<td class='forumheader3'>".$frm->textarea('file_description', $tp->post_toForm(varset($_POST['file_description'])), 6, 59, 'size=block-level&required=1')."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'>".LAN_144."</td>
			<td class='forumheader3'>".$frm->text('file_website', varset($_POST['file_website']), 100)."</td>
			</tr>
		
			<tr>
			<td class='forumheader3'>".LAN_414."<br /><span class='smalltext'>".LAN_415."</span></td>
			<td class='forumheader3'>".$frm->text('file_demo', varset($_POST['file_demo']), 100)."</td>
			</tr>
		
			<tr>
			<td style='text-align:center' colspan='2' class='forumheader'><input class='btn btn-primary button' type='submit' name='upload' value=\"".defset('LAN_UL_039', "Submit and Upload")."\" /></td>
			</tr>
			</table>
			</form>
			</div>";
				
		
		$ns->tablerender(defset('LAN_UL_040', 'Upload File'), $text);
		
	}
	
	
	//TODO Shortcodes for the form elements above. 
	function sc_author()
	{
		$poster = '';
		return "<input class='tbox' style='width:90%' name='file_poster' type='text' size='50' maxlength='100' value='".$poster."' />";
		
	}
	
}

$up = new userUpload(); 

require_once(HEADERF);

$up->init(); 

require_once(FOOTERF);



