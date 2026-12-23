<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration - Newsletter archive
 *
*/

require_once(__DIR__.'/../../class2.php');
if (!e107::isInstalled('newsletter') || !ADMIN)
{
	e107::redirect();
	exit(); 
}

e107::plugLan('newsletter', null);
require_once(HEADERF);

$sql = e107::getDb();

$action				= '';
$action_parent_id	= 0;
$action_nl_id		= 0;
if(e_QUERY)
{
	$tmp = explode('.', e_QUERY);
	$action				= $tmp[0];
	$parID              = intval(varset($tmp[1], 0), 0);
	$nlID               = intval(varset($tmp[2], 0), 0);
	$action_parent_id	= varset($parID);
	$action_nl_id		= varset($nlID);
	unset($tmp);
}

$page_size = 10; // Might become a preference setting later on
$text = "<div style='text-align: center; margin-left: auto; margin-right: auto; width: 100%;'>";

if (($action <> 'show' && $action <> 'showp') || ($action_parent_id == 0))
{ 	// Action 'show' displays initial page, 'showp' displays following pages
	$text .= NLLAN_68; // Invalid parameter defined
} 
else
{
	if(!isset($_POST['limit_start']))
	{
		$limit_start = 0;
	}
	else
	{
		$limit_start = intval($_POST['limit_start']);
	}
	$nl_count = $sql->createQueryBuilder()->from('newsletter')
		->where('newsletter_parent', $action_parent_id)->where('newsletter_flag', '1')
		->count();
	if ($nl_count > 0)
	{
		// Retrieve parent info
		$row = $sql->createQueryBuilder()->select('*')->from('newsletter')
			->where('newsletter_id', $action_parent_id)->fetchRow();
		if ($row)
		{
			$parent_newsletter_title  = $tp->toHTML($tp->storedHtmlWithoutScript($row['newsletter_title'], false),true);
			$parent_newsletter_text   = $tp->toHTML($tp->storedLayoutWithoutScript($row['newsletter_text']),true);
			$parent_newsletter_header = $tp->toHTML($tp->storedLayoutWithoutScript($row['newsletter_header']),true);
			$parent_newsletter_footer = $tp->toHTML($tp->storedLayoutWithoutScript($row['newsletter_footer']),true);
		}
		if ($action_nl_id == '' || $action_nl_id == 0) //Show list of sent newsletters
		{
			// Display parent name
			$text .= "{$parent_newsletter_title}<br />
					  <div style='text-align: left;'>{$parent_newsletter_text}</div><br /><br />
					  <table>";
					  
			// Display list of sent newsletters titles
			if ($action == 'showp')
			{	// This should only be done when action is 'showp'
				$limit_start = $limit_start + $page_size;
			}
			$rows = $sql->createQueryBuilder()->select('*')->from('newsletter')
				->where('newsletter_parent', $action_parent_id)->where('newsletter_flag', '1')
				->orderBy('newsletter_datestamp', 'DESC')
				->setFirstResult((int) $limit_start)->setMaxResults((int) $page_size)
				->fetchAll();
			foreach ($rows as $row)
			{
				$ga = new convert();
				$newsletter_datestamp = $ga->convert_date($row['newsletter_datestamp'], 'long');
				$text .= "<tr>
							<td>
								".$tp->attributeValue($row['newsletter_issue'])."
							</td>
							<td>
								<a href='".e_PLUGIN."newsletter/nl_archive.php?show.".$action_parent_id.".".$row['newsletter_id']."'>".$tp->toHTML($tp->storedHtmlWithoutScript($row['newsletter_title'], false),true)."</a>
							</td>
							<td>
								".$newsletter_datestamp."
							</td>
						  </tr>";
			}
			$text .= "</table>";
			if($limit_start + $page_size < $nl_count)
			{
				$text .= "<form id='nl' method='post' action='".e_PLUGIN."newsletter/nl_archive.php?showp.".$action_parent_id."'>
				<br /><input class='btn btn-default btn-secondary button' name='submit' type='submit' value='View older newsletters in archive'/>
				<input type='hidden' name='limit_start' value='".$limit_start."'/></form>";
			}
		}
		else // Show requested newsletter
		{
			$row = $sql->createQueryBuilder()->select('*')->from('newsletter')
				->where('newsletter_parent', $action_parent_id)
				->where('newsletter_id', $action_nl_id)
				->where('newsletter_flag', '1')
				->fetchRow();
			if ($row)
			{
				// Display parent header
				$text .= "$parent_newsletter_title<br />
						  <div style='text-align: left;'>$parent_newsletter_text</div><br /><br />
						  $parent_newsletter_header<br /><br />";
				// Display newsletter text
				$ga = new convert();
				$newsletter_datestamp = $ga->convert_date($row['newsletter_datestamp'], "long");		
				$text .= $newsletter_datestamp."<br />". 
						 $tp->toHTML($tp->storedHtmlWithoutScript($row['newsletter_title'], false),true)."<br />
						 <div style='text-align: left;'>".$tp->toHTML($tp->storedLayoutWithoutScript($row['newsletter_text']),true)."</div><br /><br />"; 
				// Display parent footer
				$text .= "$parent_newsletter_footer<br />";
				// Display back to newsletter overview button
				$text .= "<br /><a href='javascript:history.go(-1);'><input class='btn btn-default btn-secondary button' type='submit' value='".defset('LAN_BACK', 'Back')."'</a>";
			}
			else
			{
				$text .= NLLAN_70; //Selected newsletter does not exist
			}
		}
	} 
	else
	{
		$text .= NLLAN_69; // No send newsletters available for selected parent
	}
}

$text .= "</div>";

$ns -> tablerender(NLLAN_67, $text);
require_once(FOOTERF);
