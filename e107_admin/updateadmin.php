<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration Area - Update Admin
 *
 *
*/

require_once(__DIR__.'/../class2.php');

// include_lan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_'.e_PAGE);
e107::lan('core','updateadmin',true);

$e_sub_cat = 'admin_pass';

require_once(e_ADMIN.'auth.php');
// require_once(e_HANDLER.'user_handler.php'); //use e107::getUserSession() instead. 
require_once(e_HANDLER.'validator_class.php');
$userMethods = e107::getUserSession();
$mes = e107::getMessage();
$frm = e107::getForm();

if (isset($_POST['update_settings'])) 
{
	if (e107::getUser()->checkAdminPwchangeToken(varset($_POST['ac'])))
	{
		$userData = array();
		$userData['data'] = array();
		$password = varset($_POST['a_password'], '');
		if ($password !== '' && $password === varset($_POST['a_password2'], ''))
		{
			$userData['data']['user_password'] = $userMethods->HashPassword($password, $currentUser['user_loginname']);
			unset($_POST['a_password']);
			unset($_POST['a_password2']);

			if (vartrue($pref['allowEmailLogin']))
			{
				$user_prefs = e107::getArrayStorage()->unserialize($currentUser['user_prefs']);
				$user_prefs['email_password'] = $userMethods->HashPassword($password, USEREMAIL);
				$userData['data']['user_prefs'] = e107::getArrayStorage()->serialize($user_prefs);
			}

			$userData['data']['user_pwchange'] = time();
			$userData['WHERE'] = 'user_id='.USERID;
			validatorClass::addFieldTypes($userMethods->userVettingInfo,$userData, $userMethods->otherFieldTypes);
	
			$qb = $sql->createQueryBuilder();
			$qb->update('user');
			foreach ($userData['data'] as $col => $val)
			{
				$type = isset($userData['_FIELD_TYPES'][$col]) ? $userData['_FIELD_TYPES'][$col] : 'string';
				$qb->setTyped($col, $val, $type);
			}
			$check = $qb->where('user_id', (int) USERID)->execute();
			if ($check) 
			{
				e107::getLog()->add('ADMINPW_01', '');
				$userMethods->makeUserCookie(array('user_id' => USERID,'user_password' => $userData['data']['user_password']), FALSE);		// Can't handle autologin ATM
				$mes->addSuccess(UDALAN_3." ".e107::getParser()->attributeValue(ADMINNAME));
				
				e107::getEvent()->trigger('adpword'); //@deprecated
				
				$eventData = array('user_id'=> USERID, 'user_pwchange'=> $userData['data']['user_pwchange']); 
				e107::getEvent()->trigger('admin_password_update',$eventData ); 
				 
				$ns->tablerender(UDALAN_2, $mes->render());
			}
			else 
			{
				$mes->addError(UDALAN_1.' '.LAN_UPDATED_FAILED);
				$ns->tablerender(LAN_UPDATED_FAILED, $mes->render());
			}
		}
		else 
		{
			$mes->addError(UDALAN_1.' '.LAN_UPDATED_FAILED);
			$ns->tablerender(LAN_UPDATED_FAILED, $mes->render());
		}
	}
} 
else 
{
	$text = "
	<form method='post' action='".e_SELF."'>
		<fieldset id='core-updateadmin'>
			<legend class='e-hideme'>".UDALAN_8." ".e107::getParser()->attributeValue(ADMINNAME)."</legend>
			<table class='table adminform'>
				<colgroup>
					<col class='col-label' />
					<col class='col-control' />
				</colgroup>
				<tbody>
					<tr>
						<td>".UDALAN_4.":</td>
						<td>
							".e107::getParser()->attributeValue(ADMINNAME)."
						</td>
					</tr>
					<tr>
						<td>".LAN_PASSWORD.":</td>
						<td>".$frm->password('a_password','',20,'generate=1&strength=1')."
							
						</td>
					</tr>
					<tr>
						<td>".UDALAN_6.":</td>
						<td>
							<input class='tbox form-control input-text' type='password' name='a_password2' size='60' value='' maxlength='20' />
						</td>
					</tr>
				</tbody>
			</table>
			<div class='buttons-bar center'>
				<input type='hidden' name='ac' value='".md5(defset('ADMINPWCHANGE'))."' />".
				$frm->token().
				$frm->admin_button('update_settings','no-value','update',UDALAN_7)."
				
			</div>
		</fieldset>
	</form>
	
	";

	$ns->tablerender(UDALAN_8." ".e107::getParser()->attributeValue(ADMINNAME), $text);
}

require_once(e_ADMIN.'footer.php');


/**
 * Build the admin sidebar menu (auto-invoked by the {ADMIN_MENU} shortcode).
 * Provides the icon + caption shown in the left admin panel, consistent with
 * frontpage.php / docs.php and visible also when the sidebar is collapsed.
 */
function updateadmin_adminmenu()
{
	$var = array();
	$var['main']['text'] = UDALAN_7;
	$var['main']['link'] = e_SELF;

	$caption = "<span>".UDALAN_7."</span>";
	$var['_extras_']['icon'] = e107::getParser()->toIcon('e-adminpass-24');

	return e107::getNav()->admin($caption, 'main', $var);
}

