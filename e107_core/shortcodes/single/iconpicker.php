<?php
/*
 * Copyright e107 Inc e107.org, Licensed under GNU GPL (http://www.gnu.org/licenses/gpl.txt)
 * $Id$
 *
 * Image picker shortcode
 *
*/

function iconpicker_shortcode($parm)
{
		if(empty($parm))
		{
			return null;
		}

		$parms = array();

		parse_str($parm, $parms);

	
		$sql = e107::getDb();
		$frm = e107::getForm();
		$tp = e107::getParser();

		$name = $tp->attributeValue(varset($parms['id']));
		$jsText = function ($text) use ($tp)
		{
			return str_replace('\/', '/', trim($tp->toJsString($text), '"'));
		};
		$jsName = $jsText(varset($parms['id']));
		
	
		// $sc_parameters is currently being used to select the media-category.

		$qb = $sql->createQueryBuilder();
		$qb->select('*')->from('core_media')
			->where(\e107\Userclass\Membership::current()->predicateOrBlank('media_userclass'));
		if(vartrue($sc_parameters))
		{
			$qb->where('media_category', $sc_parameters);
		}
		else
		{
			$qb->where($qb->expr()->regexp('media_category', '_icon_16|_icon_32|_icon_48|_icon_64'));
		}
		$qb->orderBy('media_category')->addOrderBy('media_name');

		$str = "";
		$size_section = array();
		$lastsize = "16";

		$iconRows = $qb->fetchAll();
		if($iconRows)
		{
			foreach($iconRows as $row)
			{
				list($tmp,$tmp2,$size) = explode("_",$row['media_category']);
				
								
				if($str !='' && ($size != $lastsize))
				{
					$size_section[] = $str;
					$str = "";						
				}
				
				$jsUrl = $jsText(html_entity_decode($row['media_url'], ENT_QUOTES, 'UTF-8'));
				$str .= "<a href='#".$tp->attributeValue($row['media_url'])."'  onclick=\"e107Helper.insertText('{$jsUrl}','{$jsName}','{$jsName}-iconpicker'); return false; \"><img class='icon picker list%%size%%' src='".$tp->attributeValue($tp->replaceConstants($row['media_url'],'abs'))."' alt='".$tp->attributeValue($row['media_name'])."' /></a>";
								
				$lastsize = $size;
			
			}

			return '<div id="'.$name.'-iconpicker-ajax"><div class="field-spacer iconpicker">'.str_replace('%%size%%', '', implode('</div><div class="field-spacer iconpicker">', $size_section)).'</div></div>';
		}
	
	
}
