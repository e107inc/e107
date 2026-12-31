<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *
 *
 * $Source: /cvs_backup/e107_0.8/e107_languages/English/admin/help/banlist.php,v $
 * $Revision$
 * $Date$
 * $Author$
 */

if(!defined('e107_INIT'))
{
	exit;
}

$caption = "Banning users from your site";

$ui = e107::getAdminUI();

switch($ui ? $ui->getRequest()->getMode().'/'.$ui->getRequest()->getAction() : '')
{
	case 'main/transfer' :
		$text = 'This page allows you to transfer banlist data to and from this site as CSV (Comma Separated Variable) files.<br /><br />';
		$text .= "<b>Data Export</b><br />
  Select the types of ban to export. The fields will be delimited by the chosen separator, and optionally included within the selected quotation marks.<br /><br />";
		$text .= "<b>Data Import</b><br />
  You can choose whether the imported bans replace existing imported bans, or whether they add to the list. If the imported data includes an expiry date/time, you
  can select whether this is used, or whether the value for this site is used.<br /><br />";
		$text .= "<b>CSV Format</b><br />
  The format of each line in the file is: IP/email, date, expiry, type, reason, notes.<br />
  Date and expiry are in the format YYYYMMDD_HHMMSS, except that a zero value indicates 'unknown' or 'indefinite'<br />
  Only the IP or email address is essential; the other fields are imported if present.<br /><br />
  <b>Note:</b> You will need to modify filetypes.xml to allow admins to upload the 'CSV' file type.";
		break;
	case 'main/times' :
		$text = "This page sets the default behaviour for various types of ban.<br />
  If a message is specified, this will be shown to the user (where appropriate). If the message starts with 'http://' or 'https://' control is 
  passed to the specified URL. Otherwise the user will most likely get a blank screen.<br />
  The ban will be in force for the time specified; after which it will be cleared next time they access the site.";
		break;
	case 'main/options' :
		$text = "<b>Reverse DNS</b><br />
    If enabled, the user's IP address is looked up to obtain the associated domain name. This accesses an external server, so there may
	be a delay before the information is available - and if the server is off-line, there may be a very long delay.<br /><br />
	You can choose to look up server names on all site accesses, or only when adding a new ban.<br /><br />
	<b>Maximum Access Rate</b><br />
	This sets the maximum number of site accesses permitted from a single user or IP address in any five-minute period, and is intended
	to detect denial of service attacks. At 90% of the selected limit, the user receives a warning; on reaching the limit they are banned.
	Different thresholds may be set for guests and logged-in users.<br /><br />
	<b>Retrigger Ban Period</b><br />
	This option is only relevant if the option to ban users for a specified time, rather than indefinitely, has been used. If enabled, and
	the user attempts to access the site, the ban period is extended (as if the ban had just started).
	";
		break;
	case 'main/edit' :
	case 'main/create' :
		$text = "You can ban users from your site at this screen.<br />
Enter a full IP address, a range of addresses, an email address or a host name pattern. An entry that is none of these is refused, because nothing would enforce it.<br /><br />
<b>Banning by IP address:</b><br />
Entering the IP address 123.123.123.123 will stop the user with that address visiting your site.<br />
A range can be written in CIDR notation, such as 123.123.123.0/24 or 2001:db8::/32, as two addresses joined by a hyphen, such as 123.123.123.10-123.123.123.99, or with asterisks in the last groups, such as 123.123.123.* or 214.098.*.*.
The list shows the first and last address each range covers.<br /><br />
IPV6 format addresses are also supported, including '::' to represent a block of zero values.<br /><br />
<b>Banning by host name</b><br />
Entering *.example.com will stop anyone whose address resolves to a host under example.com, when the reverse DNS option is enabled. The same entry stands for email addresses too, see below.<br /><br />
<b>Banning by email address</b><br />
Entering the email address foo@bar.com will stop anyone using that email address from registering as a member on your site, and turn away the member who has it.<br />
Entering the email address *@bar.com will do so for every address at bar.com, and *.bar.com for every address at bar.com or below it, such as foo@mail.bar.com.<br />
A main administrator who is signed in is never turned away by these entries.<br /><br />
<b>Banning by user name</b><br />
This is done from the user administration page.<br /><br />";
		break;
	case 'white/create' :
	case 'white/edit' :
		$text = "You can specify IP addresses which you know to be 'friendly' here - generally those for the main site admins, to guarantee that they can
  always gain access to the site.<br />
  An address range is accepted in the same forms as on the ban screen, and every address in it is exempt from every ban, however narrow the ban. Enter ranges with care.<br />
  You are advised to keep the number of addresses in this list to an absolute minimum, for security.";
		break;
	case 'banlog' :
		$text = "This shows a list of all site accesses involving an address which is in the ban list or the white list. The 'reason' column shows the outcome.";
		break;
	case 'white/list' :
		$text = "This page shows a list of all IP addresses and email addresses which are explicitly permitted.<br />
    This list takes priority over the ban list - it should not be possible for an address from this list to be banned.<br />
	All addresses must be manually entered.";
		break;
	case 'main/list' :
	default :
		$text = 'This page shows a list of all IP addresses, hostnames and email addresses which are banned. 
(Banned users are shown on the user administration page)<br /><br />
<b>Automatic Bans</b><br />
e107 automatically bans individual IP addresses if they attempt to flood the site, as well as addresses with failed logins.<br />
These bans also appear in this list. You can select (on the options page) what to do for each type of ban.<br /><br />
<b>Removing a ban</b><br />
You can set an expiry period for each type of ban, in which case the entry is removed once the ban period expires. Otherwise the
 ban remains until you remove it.<br />
You can modify the ban period from this page - times are calculated from now.';
}
e107::getRender()->tablerender($caption, $text);
